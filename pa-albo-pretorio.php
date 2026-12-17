<?php
/**
 * Plugin Name: PA – Albo Pretorio on line
 * Description: Albo Pretorio per enti pubblici su tabelle TablePress: stato della pubblicazione, data di ritiro calcolata (giorni ordinari e regole per tipologia), atti non più scaricabili a fine pubblicazione, relata di pubblicazione stampabile (solo area riservata), contatori di visite e download, impaginazione e stampa delle tabelle. Shortcode: [albo_pretorio tabella="ID" titolo="Albo Pretorio 2027"].
 * Version: 2.4.0
 * Author: Gaetano D'Andrea
 * Requires Plugins: tablepress
 * Text Domain: pa-albo
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

final class PA_Albo_Pretorio {

	const OPT = 'pa_albo_settings';

	// Colonne della tabella (0 = prima colonna).
	const COL_NUM   = 0;
	const COL_DELIB = 1;
	const COL_START = 2;
	const COL_END   = 3;
	const COL_OGG   = 4;

	/** Colonne della tabella in uso, riconosciute dai titoli della prima riga. */
	/**
	 * Passaggio dalla prima versione del plugin (IPAB – Albo Pretorio): copia una sola volta
	 * impostazioni, contatori dei download e delle visite. I dati vecchi restano dove sono.
	 */
	public static function importa_da_ipab() {
		if ( get_option( 'pa_albo_importato_ipab' ) || false === get_option( 'ipab_albo_settings', false ) ) { return; }
		$old = (array) get_option( 'ipab_albo_settings', array() );
		if ( false === get_option( self::OPT, false ) ) {
			$old['tipo_atto'] = 'Deliberazione del Commissario Straordinario';
			$old['visite']    = 1;
			update_option( self::OPT, $old );
		}
		$dl_old = (array) get_option( 'ipab_albo_download', array() );
		$dl_new = (array) get_option( 'pa_albo_download', array() );
		foreach ( $dl_old as $k => $v ) { $dl_new[ $k ] = intval( $dl_new[ $k ] ?? 0 ) + intval( $v ); }
		update_option( 'pa_albo_download', $dl_new, false );
		global $wpdb;
		$righe = $wpdb->get_results( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = 'ipab_visite'" );
		foreach ( $righe as $r ) {
			update_post_meta( $r->post_id, 'pa_visite', intval( get_post_meta( $r->post_id, 'pa_visite', true ) ) + intval( $r->meta_value ) );
		}
		update_option( 'pa_albo_importato_ipab', current_time( 'mysql' ), false );
	}

	public static $stili = array();

	public static function stili_tabelle() {
		if ( self::$stili ) { echo '<style id="pa-albo-colonne">' . implode( '', self::$stili ) . '</style>'; }
	}

	public static $c = array( 'num' => 0, 'delib' => 1, 'start' => 2, 'end' => 3, 'ogg' => 4 );

	/**
	 * Riconosce le colonne dai titoli: numero, data dell'atto, data di pubblicazione,
	 * data di ritiro, oggetto. Così le tabelle possono avere le colonne in qualsiasi ordine
	 * (es. "N° | TITOLO | DATA | PUBBLICAZIONE | RITIRO | ATTO"). L'allegato è sempre l'ultima colonna.
	 */
	public static function usa( $header ) {
		$h = array_map( function ( $x ) { return strtolower( trim( wp_strip_all_tags( (string) $x ) ) ); }, (array) $header );
		$c = array();
		foreach ( $h as $i => $t ) {
			if ( ! isset( $c['end'] ) && preg_match( '/ritiro|scadenza|defissione|fine pubbl/', $t ) ) { $c['end'] = $i; continue; }
			if ( ! isset( $c['start'] ) && preg_match( '/pubb?licaz|affissione|inizio/', $t ) ) { $c['start'] = $i; continue; }
			if ( ! isset( $c['ogg'] ) && preg_match( '/oggetto|titolo|descrizione/', $t ) ) { $c['ogg'] = $i; continue; }
			if ( ! isset( $c['num'] ) && preg_match( '/^(n\b|n\.|n°|nr|num|numero|registro)/u', $t ) ) { $c['num'] = $i; continue; }
		}
		foreach ( $h as $i => $t ) {
			if ( ! isset( $c['delib'] ) && ! in_array( $i, $c, true ) && preg_match( '/data|del\b|adozione/', $t ) ) { $c['delib'] = $i; }
		}
		self::$c = array_merge( array( 'num' => 0, 'delib' => 1, 'start' => 2, 'end' => 3, 'ogg' => 4 ), $c );
		return self::$c;
	}

	public static function init() {
		add_filter( 'tablepress_table_render_options', array( __CLASS__, 'render_options' ), 10, 2 );
		add_filter( 'tablepress_table_render_data', array( __CLASS__, 'render_data' ), 10, 3 );
		add_action( 'template_redirect', array( __CLASS__, 'relata' ) );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'register' ) );
		add_action( 'wp_head', array( __CLASS__, 'css' ) );
		add_action( 'tablepress_event_saved_table', array( __CLASS__, 'compila_ritiro' ) );
		add_action( 'template_redirect', array( __CLASS__, 'download' ), 1 );
		add_action( 'rest_api_init', array( __CLASS__, 'rest' ) );
		add_action( 'wp_footer', array( __CLASS__, 'beacon' ) );
		add_filter( 'the_content', array( __CLASS__, 'mostra_visite' ), 20 );
		add_shortcode( 'albo_pretorio', array( __CLASS__, 'shortcode' ) );
		add_action( 'template_redirect', array( __CLASS__, 'vecchi_indirizzi' ), 0 );
		add_action( 'wp_footer', array( __CLASS__, 'stili_tabelle' ), 5 );
		add_action( 'admin_init', array( __CLASS__, 'importa_da_ipab' ) );
	}

	/** Reindirizza (301) i vecchi indirizzi dell'Albo indicati nelle impostazioni, una riga "vecchio = nuovo". */
	public static function vecchi_indirizzi() {
		$regole = trim( (string) self::settings()['redirect'] );
		if ( '' === $regole ) { return; }
		$path = trim( (string) wp_parse_url( $_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH ), '/' );
		foreach ( preg_split( '/\r?\n/', $regole ) as $riga ) {
			if ( ! strpos( $riga, '=' ) ) { continue; }
			list( $da, $a ) = array_map( 'trim', explode( '=', $riga, 2 ) );
			if ( '' !== $da && trim( $da, '/' ) === $path && '' !== $a ) {
				wp_safe_redirect( home_url( '/' . ltrim( $a, '/' ) ), 301 );
				exit;
			}
		}
	}

	/**
	 * [albo_pretorio tabella="7" titolo="Albo Pretorio 2027" sottotitolo="Delibere 2027"]
	 * Pulsante di stampa, intestazione visibile solo in stampa e tabella TablePress dell'Albo.
	 */
	public static function shortcode( $atts ) {
		$a = shortcode_atts( array( 'tabella' => '', 'titolo' => '', 'sottotitolo' => '' ), $atts, 'albo_pretorio' );
		$tid = intval( $a['tabella'] );
		if ( ! $tid ) { return ''; }
		$titolo = $a['titolo'] ? $a['titolo'] : get_the_title();
		$out  = '<p class="pa-albo-azioni"><button type="button" class="btn btn-primary pa-albo-stampa" onclick="window.print()">Stampa l\'elenco</button></p>';
		$out .= '<div id="albo-stampa" class="pa-albo"><h2 class="solo-stampa">' . esc_html( get_bloginfo( 'name' ) ) . ' – ' . esc_html( $titolo );
		if ( $a['sottotitolo'] ) { $out .= '<br><small>' . esc_html( $a['sottotitolo'] ) . '</small>'; }
		$out .= '</h2>' . do_shortcode( '[table id=' . $tid . ' /]' ) . '</div>';
		return $out;
	}

	/* ---------- Contatori (nessun dato personale: solo conteggi, niente cookie né IP) ---------- */

	const OPT_DL = 'pa_albo_download';

	public static function is_bot() {
		$ua = strtolower( (string) ( $_SERVER['HTTP_USER_AGENT'] ?? '' ) );
		return '' === $ua || (bool) preg_match( '/bot|crawl|spider|slurp|facebookexternalhit|preview|monitor|curl|wget|python/', $ua );
	}

	public static function conta_visite( $post ) {
		$post = get_post( $post );
		return $post ? intval( get_post_meta( $post->ID, 'pa_visite', true ) ) : 0;
	}

	public static function rest() {
		register_rest_route( 'pa-albo/v1', '/visita', array(
			'methods'             => 'POST',
			'permission_callback' => '__return_true',
			'args'                => array( 'id' => array( 'type' => 'integer', 'required' => true ) ),
			'callback'            => function ( WP_REST_Request $req ) {
				$id = intval( $req['id'] );
				$p  = get_post( $id );
				if ( ! $p || 'publish' !== $p->post_status || ! in_array( $p->post_type, array( 'post', 'page', 'amm-trasparente' ), true ) ) { return new WP_Error( 'no', 'non valido', array( 'status' => 400 ) ); }
				if ( self::is_bot() || current_user_can( 'edit_posts' ) ) { return array( 'ok' => true, 'contata' => false ); }
				update_post_meta( $id, 'pa_visite', self::conta_visite( $id ) + 1 );
				return array( 'ok' => true );
			},
		) );
	}

	/** Conteggio via richiesta asincrona: funziona anche con la cache delle pagine attiva sul server. */
	public static function beacon() {
		if ( ! is_singular( array( 'post', 'page', 'amm-trasparente' ) ) || is_user_logged_in() ) { return; }
		$url = esc_url_raw( rest_url( 'pa-albo/v1/visita' ) );
		echo '<script>(function(){try{var d=new FormData();d.append("id","' . intval( get_queried_object_id() ) . '");if(navigator.sendBeacon){navigator.sendBeacon("' . esc_js( $url ) . '",d);}else{fetch("' . esc_js( $url ) . '",{method:"POST",body:d,keepalive:true});}}catch(e){}})();</script>';
	}

	public static function mostra_visite( $content ) {
		if ( empty( self::settings()['visite'] ) ) { return $content; }
		if ( ! is_singular( array( 'post', 'amm-trasparente' ) ) || ! in_the_loop() || ! is_main_query() ) { return $content; }
		$n = self::conta_visite( get_the_ID() );
		return $content . '<p class="pa-visite"><span aria-hidden="true">&#128065;</span> Visite: <strong>' . number_format_i18n( $n ) . '</strong></p>';
	}

	public static function dl_key( $tid, $num ) { return intval( $tid ) . '|' . $num; }

	public static function conta_download( $tid, $num ) {
		$all = get_option( self::OPT_DL, array() );
		return intval( $all[ self::dl_key( $tid, $num ) ] ?? 0 );
	}

	public static function dl_url( $tid, $num ) {
		return add_query_arg( array( 'pa_dl' => 1, 't' => intval( $tid ), 'n' => rawurlencode( $num ) ), home_url( '/' ) );
	}

	/** Scarica l'allegato di un atto contando il download; solo durante la pubblicazione. */
	public static function download() {
		if ( empty( $_GET['pa_dl'] ) ) { return; }
		$tid = intval( $_GET['t'] ?? 0 );
		$num = sanitize_text_field( rawurldecode( wp_unslash( $_GET['n'] ?? '' ) ) );
		$row = self::trova( $tid, $num );
		$p   = $row ? self::periodo( $row ) : null;
		$href = $row ? ( preg_match( '/href="([^"]+)"/', (string) end( $row ), $m ) ? html_entity_decode( $m[1] ) : '' ) : '';
		$ok_host = $href && wp_parse_url( $href, PHP_URL_HOST ) === wp_parse_url( home_url(), PHP_URL_HOST );
		if ( ! $row || ! $p || ! $ok_host || ! in_array( $p['stato'], array( 'corso' ), true ) ) {
			wp_die( 'Il documento non è più disponibile: il periodo di pubblicazione all\'Albo Pretorio è concluso.', 'Albo Pretorio', array( 'response' => 410 ) );
		}
		if ( ! self::is_bot() && ! current_user_can( 'edit_posts' ) ) {
			$all = get_option( self::OPT_DL, array() );
			$k   = self::dl_key( $tid, $num );
			$all[ $k ] = intval( $all[ $k ] ?? 0 ) + 1;
			update_option( self::OPT_DL, $all, false );
		}
		nocache_headers();
		wp_safe_redirect( $href, 302 );
		exit;
	}

	public static function settings() {
		return wp_parse_args( get_option( self::OPT, array() ), array(
			'tabelle'       => '',
			'giorni'        => 15,
			'regole'        => "conto consuntivo = 30",
			'responsabile'  => '',
			'qualifica'     => 'Il Responsabile della pubblicazione',
			'luogo'         => '',
			'tipo_atto'     => 'Deliberazione',
			'intestazione'  => '',
			'visite'        => 1,
			'redirect'      => '',
		) );
	}

	public static function tabelle() {
		return array_filter( array_map( 'trim', explode( ',', (string) self::settings()['tabelle'] ) ) );
	}

	public static function is_albo( $id ) {
		return in_array( (string) $id, self::tabelle(), true );
	}

	/* ---------- Date ---------- */

	public static function parse_date( $s ) {
		$s = trim( wp_strip_all_tags( (string) $s ) );
		if ( preg_match( '#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2,4})$#', $s, $m ) ) {
			$y = strlen( $m[3] ) === 2 ? 2000 + intval( $m[3] ) : intval( $m[3] );
			$d = DateTimeImmutable::createFromFormat( '!Y-n-j', $y . '-' . intval( $m[2] ) . '-' . intval( $m[1] ), wp_timezone() );
			return $d ?: null;
		}
		return null;
	}

	public static function fmt( $d ) { return $d ? $d->format( 'd/m/Y' ) : ''; }

	/** Regole per tipologia: righe "testo nell'oggetto = giorni". */
	public static function regole() {
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) self::settings()['regole'] ) as $line ) {
			if ( preg_match( '/^\s*(.+?)\s*=\s*(\d+)\s*$/u', $line, $m ) ) { $out[] = array( $m[1], intval( $m[2] ) ); }
		}
		return $out;
	}

	/** Durata prevista: la prima regola il cui testo compare nell'oggetto, altrimenti i giorni ordinari. */
	public static function durata( $oggetto ) {
		$norm = function ( $x ) { return preg_replace( '/[\s\-_]+/u', ' ', $x ); }; // "Conti-consuntivi" = "conti consuntivi"
		$o = $norm( wp_strip_all_tags( (string) $oggetto ) );
		foreach ( self::regole() as $r ) {
			if ( false !== mb_stripos( $o, $norm( $r[0] ) ) ) { return $r[1]; }
		}
		return intval( self::settings()['giorni'] );
	}

	/**
	 * Calcola il periodo di un atto.
	 * Fine = inizio + (giorni - 1): N giorni consecutivi, inizio compreso.
	 * Se nella tabella è già indicata una data di ritiro, per gli atti passati vale quella (dato storico).
	 */
	public static function periodo( $row ) {
		$start = self::parse_date( $row[ self::$c['start'] ] ?? '' );
		if ( ! $start ) { return null; }
		$giorni   = self::durata( $row[ self::$c['ogg'] ] ?? '' );
		$calc_end = $start->modify( '+' . ( $giorni - 1 ) . ' days' );
		$stored   = self::parse_date( $row[ self::$c['end'] ] ?? '' );
		$end      = $stored ?: $calc_end;
		$effettivi = $end >= $start ? intval( $start->diff( $end )->days ) + 1 : 0;
		$today    = new DateTimeImmutable( 'today', wp_timezone() );
		$short = $stored && $end >= $start && ( intval( $start->diff( $end )->days ) + 1 ) < $giorni;
		if ( $end < $start || ( $short && $today > $end ) ) { $stato = 'verifica'; }
		elseif ( $today < $start ) { $stato = 'futuro'; }
		elseif ( $today <= $end ) { $stato = 'corso'; }
		else { $stato = 'concluso'; }
		return array(
			'start' => $start, 'end' => $end, 'calc_end' => $calc_end, 'stored' => (bool) $stored,
			'giorni' => $giorni, 'effettivi' => $effettivi, 'stato' => $stato,
			'anomalia' => $stored && ( $end < $start || $effettivi < $giorni ), // più lungo del minimo è ammesso
		);
	}

	/* ---------- Compilazione automatica della data di ritiro ---------- */

	/**
	 * Al salvataggio di una tabella dell'Albo, per ogni riga con data di pubblicazione:
	 * - data di ritiro vuota  -> calcolata secondo la tipologia (15 / 30 giorni…);
	 * - data di ritiro scritta come numero di giorni (es. "30" o "30 gg") -> calcolata con quei giorni.
	 * Le date già scritte per esteso non vengono toccate.
	 */
	public static function compila_ritiro( $table_id ) {
		static $running = false;
		if ( $running || ! self::is_albo( $table_id ) ) { return; }
		$t = TablePress::$model_table->load( $table_id, true, true );
		if ( is_wp_error( $t ) ) { return; }
		self::usa( $t['data'][0] ?? array() );
		$changed = false;
		foreach ( $t['data'] as $i => $row ) {
			if ( 0 === $i ) { continue; }
			$start = self::parse_date( $row[ self::$c['start'] ] ?? '' );
			if ( ! $start ) { continue; }
			$cell = trim( wp_strip_all_tags( (string) ( $row[ self::$c['end'] ] ?? '' ) ) );
			if ( '' === $cell ) {
				$giorni = self::durata( $row[ self::$c['ogg'] ] ?? '' );
			} elseif ( preg_match( '/^(\d{1,3})\s*(gg|giorni)?\.?$/i', $cell, $m ) ) {
				$giorni = max( 1, intval( $m[1] ) );
			} else {
				continue;
			}
			$t['data'][ $i ][ self::$c['end'] ] = self::fmt( $start->modify( '+' . ( $giorni - 1 ) . ' days' ) );
			$changed = true;
		}
		if ( $changed ) {
			$running = true;
			TablePress::$model_table->save( $t );
			$running = false;
		}
	}

	/* ---------- Tabella ---------- */

	public static function render_options( $opts, $table ) {
		if ( self::is_albo( $table['id'] ?? '' ) ) { $opts['cache_table_output'] = false; }
		return $opts;
	}

	public static function render_data( $table, $orig, $opts ) {
		if ( ! self::is_albo( $table['id'] ?? '' ) || empty( $table['data'] ) ) { return $table; }
		$c = self::usa( $table['data'][0] );
		$col_all = count( $table['data'][0] ) - 1; // ultima colonna = allegato
		// Larghezze delle colonne in base al loro significato (non alla posizione).
		$sel = '#tablepress-' . intval( $table['id'] );
		$nowrap = array();
		foreach ( array( 'num', 'delib', 'start', 'end' ) as $k ) { $nowrap[] = $sel . ' .column-' . ( $c[ $k ] + 1 ); }
		$nowrap[] = $sel . ' .column-' . ( $col_all + 1 );
		$nowrap[] = $sel . ' .column-' . ( $col_all + 2 );
		self::$stili[ $table['id'] ] = implode( ',', $nowrap ) . '{white-space:nowrap}' . $sel . ' .column-' . ( $c['ogg'] + 1 ) . '{white-space:normal;width:auto;min-width:260px}';
		foreach ( $table['data'] as $i => $row ) {
			if ( 0 === $i ) { $table['data'][ $i ][] = 'STATO'; continue; }
			$p = self::periodo( $row );
			if ( ! $p ) { $table['data'][ $i ][] = ''; continue; }
			if ( ! $p['stored'] ) { $table['data'][ $i ][ self::$c['end'] ] = self::fmt( $p['end'] ); }
			switch ( $p['stato'] ) {
				case 'corso':
					$stato = '<span class="pa-stato pa-stato-corso">In pubblicazione<br><small>fino al ' . esc_html( self::fmt( $p['end'] ) ) . '</small></span>';
					break;
				case 'verifica':
					$stato = '<span class="pa-stato pa-stato-verifica">Date da verificare</span>';
					break;
				case 'futuro':
					$stato = '<span class="pa-stato pa-stato-futuro">Dal ' . esc_html( self::fmt( $p['start'] ) ) . '</span>';
					break;
				default:
					$stato = '<span class="pa-stato pa-stato-concluso">Pubblicazione conclusa</span>';
			}
			// Durante la pubblicazione il link passa dal contatore dei download.
			if ( 'corso' === $p['stato'] && preg_match( '/href="[^"]+"/', (string) $table['data'][ $i ][ $col_all ] ) ) {
				$num = trim( wp_strip_all_tags( $row[ self::$c['num'] ] ) );
				$table['data'][ $i ][ $col_all ] = preg_replace( '/href="[^"]+"/', 'href="' . esc_url( self::dl_url( $table['id'], $num ) ) . '"', $table['data'][ $i ][ $col_all ], 1 );
			}
			// Concluso il periodo, l'atto non è più scaricabile: resta solo l'oggetto in tabella.
			if ( 'corso' !== $p['stato'] && 'futuro' !== $p['stato'] ) {
				$table['data'][ $i ][ $col_all ] = '<span class="pa-non-disp" title="Periodo di pubblicazione concluso">—</span>';
			}
			$table['data'][ $i ][] = $stato;
		}
		return $table;
	}

	public static function css() {
		echo '<style id="pa-albo-css">'
			. '.pa-stato{display:inline-block;font-size:13px;font-weight:600;line-height:1.3;padding:3px 8px;border-radius:4px;white-space:nowrap}'
			. '.pa-stato small{font-weight:400}'
			. '.pa-stato-corso{background:#e3f4ea;color:#0b5d2a;border:1px solid #0b5d2a}'
			. '.pa-stato-futuro{background:#fff4e0;color:#7a4a00;border:1px solid #7a4a00}'
			. '.pa-stato-verifica{background:#fdecea;color:#8a1c12;border:1px solid #8a1c12}'
			. '.pa-stato-concluso{background:#eef1f4;color:#3d4a57;border:1px solid #8a99a8}'
			. '.pa-non-disp{color:#5c6f82}'
			. '.pa-visite{margin-top:24px;font-size:14px;color:#455a64}'
			// Impaginazione dell'Albo: tabella a tutta larghezza (selettori del tema ItaliaWP3, innocui con altri temi).
			// Pagina dell'Albo a tutta larghezza con qualsiasi tema a griglia Bootstrap (ItaliaWP2, ItaliaWP3…).
			. '.row:has(#albo-stampa)>[class*="col-"]:not(:has(#albo-stampa)){display:none!important}'
			. '.row:has(#albo-stampa)>[class*="col-"]:has(#albo-stampa){flex:0 0 100%;max-width:100%;margin-left:0}'
			. '#albo-stampa .tablepress{width:100%!important;font-size:14px}'
			. '#albo-stampa .tablepress thead th{vertical-align:bottom;white-space:normal}'
			. '#albo-stampa .tablepress td{vertical-align:top}'
			. '.solo-stampa{display:none}.pa-albo-azioni{margin-bottom:16px}'
			. '@media print{.solo-stampa{display:block!important;font-size:18pt;margin:0 0 12pt}.solo-stampa small{display:block;font-size:12pt;font-weight:normal}'
			. '.pa-albo-azioni,#albo-stampa .dt-layout-row:not(.dt-layout-table){display:none!important}'
			. '#albo-stampa .tablepress{font-size:9.5pt;border-collapse:collapse}#albo-stampa .tablepress th,#albo-stampa .tablepress td{border:1px solid #999;padding:4pt 5pt}'
			. '#albo-stampa .tablepress thead{display:table-header-group}#albo-stampa .tablepress tr{page-break-inside:avoid}'
			. '#albo-stampa .tablepress .dt-column-order{display:none}#albo-stampa .tablepress a{color:#000;text-decoration:none}}'
			. '</style>';
	}

	/* ---------- Attestato ---------- */

	public static function trova( $tid, $num ) {
		if ( ! self::is_albo( $tid ) || ! class_exists( 'TablePress' ) ) { return null; }
		$t = TablePress::$model_table->load( intval( $tid ), true, false );
		if ( is_wp_error( $t ) ) { return null; }
		self::usa( $t['data'][0] ?? array() );
		foreach ( $t['data'] as $i => $row ) {
			if ( $i > 0 && trim( wp_strip_all_tags( $row[ self::$c['num'] ] ) ) === $num ) { return $row; }
		}
		return null;
	}

	public static function relata() {
		if ( empty( $_GET['pa_relata'] ) ) { return; }
		if ( ! current_user_can( 'edit_posts' ) ) { auth_redirect(); }
		$tid = sanitize_text_field( wp_unslash( $_GET['t'] ?? '' ) );
		$num = sanitize_text_field( rawurldecode( wp_unslash( $_GET['n'] ?? '' ) ) );
		$row = self::trova( $tid, $num );
		$p   = $row ? self::periodo( $row ) : null;
		if ( ! $row || ! $p ) { wp_die( 'Atto non trovato nell\'Albo Pretorio.', 'Relata di pubblicazione', array( 'response' => 404 ) ); }
		if ( $p['anomalia'] ) { wp_die( 'Le date di pubblicazione di questo atto sono da verificare: la relata sarà disponibile dopo la correzione.', 'Relata di pubblicazione', array( 'response' => 409 ) ); }
		if ( ! in_array( $p['stato'], array( 'concluso', 'corso' ), true ) ) { wp_die( 'La relata di pubblicazione è disponibile dal primo giorno di pubblicazione dell\'atto.', 'Relata di pubblicazione', array( 'response' => 403 ) ); }
		$in_corso = ( 'corso' === $p['stato'] ); // durante la pubblicazione: periodo previsto

		$s        = self::settings();
		$ente     = get_bloginfo( 'name' );
		$ind      = $s['intestazione'] ? $s['intestazione'] : trim( get_option( 'dettagli-indirizzo' ) . ' – ' . get_option( 'dettagli-cap' ) . ' ' . get_option( 'dettagli-citta' ), ' –' );
		$cf       = $s['intestazione'] ? '' : get_option( 'dettagli-cfpiva' );
		$pec      = $s['intestazione'] ? '' : get_option( 'dettagli-pec' );
		$logo_id  = get_theme_mod( 'custom_logo' );
		$logo     = $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
		$numero   = trim( wp_strip_all_tags( $row[ self::$c['num'] ] ) );
		$data_del = trim( wp_strip_all_tags( $row[ self::$c['delib'] ] ) );
		$oggetto  = trim( wp_strip_all_tags( $row[ self::$c['ogg'] ] ) );
		$oggi     = new DateTimeImmutable( 'today', wp_timezone() );
		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		?><!DOCTYPE html>
<html lang="it"><head><meta charset="utf-8"><meta name="robots" content="noindex">
<title>Relata di pubblicazione – Atto n. <?php echo esc_html( $numero ); ?></title>
<style>
@page{size:A4;margin:22mm 20mm}
body{font-family:"Titillium Web",Arial,sans-serif;color:#1a1a1a;max-width:760px;margin:24px auto;padding:0 24px;font-size:16px;line-height:1.55}
header{display:flex;align-items:center;gap:16px;border-bottom:2px solid #003a75;padding-bottom:12px;margin-bottom:28px}
header img{height:64px;width:auto}
header .ente{font-size:20px;font-weight:700;color:#003a75;line-height:1.2}
header .dati{font-size:12px;color:#444}
h1{text-align:center;font-size:20px;letter-spacing:.06em;margin:24px 0 6px}
.sub{text-align:center;font-size:13px;color:#444;margin-bottom:28px}
table{width:100%;border-collapse:collapse;margin:16px 0 22px;font-size:15px}
th,td{border:1px solid #9aa5b1;padding:8px 10px;text-align:left;vertical-align:top}
th{background:#eef2f6;width:34%}
.firma{margin-top:48px;display:flex;justify-content:space-between;align-items:flex-end}
.firma .r{text-align:center;min-width:280px}
.firma .linea{border-top:1px solid #333;margin-top:56px;padding-top:4px;font-size:13px;color:#444}
.note{font-size:12px;color:#555;margin-top:36px;border-top:1px solid #ccc;padding-top:8px}
.azioni{text-align:center;margin:28px 0}
.azioni button{background:#0066cc;color:#fff;border:0;border-radius:4px;padding:10px 22px;font-size:15px;font-weight:600;cursor:pointer}
@media print{.azioni{display:none}body{margin:0}}
</style></head><body>
<div class="azioni"><button type="button" onclick="window.print()">Stampa / Salva in PDF</button></div>
<header>
	<?php if ( $logo ) : ?><img src="<?php echo esc_url( $logo ); ?>" alt=""><?php endif; ?>
	<div><div class="ente"><?php echo esc_html( $ente ); ?></div>
	<div class="dati"><?php echo esc_html( $ind ); ?><?php echo $cf ? ' · C.F. ' . esc_html( $cf ) : ''; ?><?php echo $pec ? ' · PEC ' . esc_html( $pec ) : ''; ?></div></div>
</header>
<h1>RELATA DI PUBBLICAZIONE</h1>
<div class="sub">Albo Pretorio on line – art. 32 della Legge 18 giugno 2009, n. 69</div>
<p><?php
	$femm  = preg_match( '/^(dott\.?ssa|sig\.?ra|avv\.?ta|prof\.?ssa|rag\.?\s*ssa|ing\.?\s*ssa)/i', trim( $s['responsabile'] ) );
	$ruolo = trim( preg_replace( "/^(il|la|lo|l')\s*/iu", '', (string) $s['qualifica'] ) );
	echo ( $femm ? 'La sottoscritta' : 'Il sottoscritto' ) . ( $s['responsabile'] ? ' ' . esc_html( $s['responsabile'] ) : '' ) . ', in qualità di ' . esc_html( $ruolo ? $ruolo : 'Responsabile della pubblicazione' ) . ',';
?> <strong>attesta</strong> che l'atto di seguito indicato <?php if ( $in_corso ) : ?>è pubblicato all'Albo Pretorio on line dell'Ente, accessibile all'indirizzo <strong><?php echo esc_html( preg_replace( '#^https?://#', '', home_url() ) ); ?></strong>, dal <strong><?php echo esc_html( self::fmt( $p['start'] ) ); ?></strong> e vi resterà pubblicato fino al <strong><?php echo esc_html( self::fmt( $p['end'] ) ); ?></strong>, per <strong><?php echo intval( $p['effettivi'] ); ?> giorni consecutivi</strong>:<?php else : ?>è stato pubblicato all'Albo Pretorio on line dell'Ente, accessibile all'indirizzo <strong><?php echo esc_html( preg_replace( '#^https?://#', '', home_url() ) ); ?></strong>, per <strong><?php echo intval( $p['effettivi'] ); ?> giorni consecutivi</strong>:<?php endif; ?></p>
<table>
	<tr><th>Atto</th><td><?php echo esc_html( $s['tipo_atto'] ); ?> n. <?php echo esc_html( $numero ); ?></td></tr>
	<?php if ( $data_del ) : ?><tr><th>Data dell'atto</th><td><?php echo esc_html( $data_del ); ?></td></tr><?php endif; ?>
	<tr><th>Oggetto</th><td><?php echo esc_html( $oggetto ); ?></td></tr>
	<tr><th>Periodo di pubblicazione<?php echo $in_corso ? ' previsto' : ''; ?></th><td>dal <strong><?php echo esc_html( self::fmt( $p['start'] ) ); ?></strong> al <strong><?php echo esc_html( self::fmt( $p['end'] ) ); ?></strong></td></tr>
	<tr><th>Durata</th><td><?php echo intval( $p['effettivi'] ); ?> giorni (durata prevista: <?php echo intval( $p['giorni'] ); ?> giorni)</td></tr>
</table>
<div class="firma">
	<div><?php echo esc_html( $s['luogo'] ); ?>, <?php echo esc_html( self::fmt( $oggi ) ); ?></div>
	<div class="r"><?php echo esc_html( $s['qualifica'] ); ?><br><strong><?php echo esc_html( $s['responsabile'] ); ?></strong>
	<div class="linea">(firma)</div></div>
</div>
<div class="note"><?php if ( $in_corso ) : ?>Attestazione rilasciata durante il periodo di pubblicazione, con indicazione del periodo previsto. Al termine della pubblicazione è disponibile la relata definitiva. <?php endif; ?>Documento generato dal sistema di gestione dell'Albo Pretorio on line il <?php echo esc_html( self::fmt( $oggi ) ); ?>.</div>
</body></html>
		<?php
		exit;
	}

	public static function relata_url( $tid, $num ) {
		return add_query_arg( array( 'pa_relata' => 1, 't' => $tid, 'n' => rawurlencode( $num ) ), home_url( '/' ) );
	}

	public static function post_della_tabella( $tid ) {
		global $wpdb;
		return intval( $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status='publish' AND post_type IN ('post','page') AND post_content LIKE %s LIMIT 1", '%[table id=' . intval( $tid ) . ' %' ) ) );
	}

	/* ---------- Pagina di back-end: relate ---------- */

	public static function page_relate() {
		if ( ! current_user_can( 'edit_posts' ) ) { return; }
		echo '<div class="wrap"><h1>Relate di pubblicazione</h1><p>Elenco degli atti pubblicati all\'Albo Pretorio. La relata è disponibile al termine del periodo di pubblicazione; gli atti con date da verificare vanno prima corretti nella tabella.</p>';
		foreach ( self::tabelle() as $tid ) {
			$t = TablePress::$model_table->load( intval( $tid ), true, false );
			if ( is_wp_error( $t ) ) { continue; }
			self::usa( $t['data'][0] ?? array() );
			$pid = self::post_della_tabella( $tid );
			echo '<h2>' . esc_html( $t['name'] ) . '</h2>' . ( $pid ? '<p>Pagina <a href="' . esc_url( get_permalink( $pid ) ) . '" target="_blank">' . esc_html( get_the_title( $pid ) ) . '</a> – visite: <strong>' . number_format_i18n( self::conta_visite( $pid ) ) . '</strong></p>' : '' ) . '<table class="widefat striped"><thead><tr><th style="width:90px">Numero</th><th>Oggetto</th><th style="width:210px">Pubblicazione</th><th style="width:170px">Stato</th><th style="width:90px">Download</th><th style="width:150px">Relata</th></tr></thead><tbody>';
			foreach ( $t['data'] as $i => $row ) {
				if ( 0 === $i ) { continue; }
				$num = trim( wp_strip_all_tags( $row[ self::$c['num'] ] ) );
				$p   = self::periodo( $row );
				$per = $p ? 'dal ' . self::fmt( $p['start'] ) . ' al ' . self::fmt( $p['end'] ) : '—';
				$st  = ! $p ? 'Data di pubblicazione mancante' : array( 'corso' => 'In pubblicazione', 'futuro' => 'Non ancora pubblicato', 'verifica' => 'Date da verificare', 'concluso' => 'Conclusa' )[ $p['stato'] ];
				$btn = '—';
				if ( $p && ! $p['anomalia'] && 'concluso' === $p['stato'] ) { $btn = '<a class="button button-small" target="_blank" href="' . esc_url( self::relata_url( $tid, $num ) ) . '">Stampa relata</a>'; }
				if ( $p && ! $p['anomalia'] && 'corso' === $p['stato'] ) { $btn = '<a class="button button-small" target="_blank" href="' . esc_url( self::relata_url( $tid, $num ) ) . '" title="Relata con il periodo di pubblicazione previsto">Stampa relata (periodo previsto)</a>'; }
				echo '<tr><td>' . esc_html( $num ) . '</td><td>' . esc_html( wp_strip_all_tags( $row[ self::$c['ogg'] ] ) ) . '</td><td>' . esc_html( $per ) . '</td><td>' . esc_html( $st ) . '</td><td>' . number_format_i18n( self::conta_download( $tid, $num ) ) . '</td><td>' . $btn . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	/* ---------- Impostazioni ---------- */

	public static function menu() {
		add_menu_page( 'Albo Pretorio', 'Albo Pretorio', 'edit_posts', 'pa-albo-relate', array( __CLASS__, 'page_relate' ), 'dashicons-clipboard', 26 );
		add_submenu_page( 'pa-albo-relate', 'Relate di pubblicazione', 'Relate di pubblicazione', 'edit_posts', 'pa-albo-relate', array( __CLASS__, 'page_relate' ) );
		add_submenu_page( 'pa-albo-relate', 'Impostazioni Albo Pretorio', 'Impostazioni', 'manage_options', 'pa-albo', array( __CLASS__, 'page' ) );
	}

	public static function register() {
		register_setting( 'pa_albo', self::OPT, array( 'sanitize_callback' => function ( $v ) {
			return array(
				'tabelle'       => preg_replace( '/[^0-9,]/', '', (string) ( $v['tabelle'] ?? '' ) ),
				'giorni'        => max( 1, intval( $v['giorni'] ?? 15 ) ),
				'regole'        => sanitize_textarea_field( $v['regole'] ?? '' ),
				'responsabile'  => sanitize_text_field( $v['responsabile'] ?? '' ),
				'qualifica'     => sanitize_text_field( $v['qualifica'] ?? '' ),
				'luogo'         => sanitize_text_field( $v['luogo'] ?? '' ),
				'tipo_atto'     => sanitize_text_field( $v['tipo_atto'] ?? 'Deliberazione' ),
				'intestazione'  => sanitize_text_field( $v['intestazione'] ?? '' ),
				'visite'        => empty( $v['visite'] ) ? 0 : 1,
				'redirect'      => sanitize_textarea_field( $v['redirect'] ?? '' ),
			);
		} ) );
	}

	public static function page() {
		$s = self::settings();
		?>
		<div class="wrap"><h1>Albo Pretorio – periodi di pubblicazione e relate</h1>
		<form method="post" action="options.php"><?php settings_fields( 'pa_albo' ); ?>
		<table class="form-table">
			<tr><th><label for="t">Tabelle TablePress dell'Albo (ID separati da virgola)</label></th><td><input id="t" name="<?php echo self::OPT; ?>[tabelle]" value="<?php echo esc_attr( $s['tabelle'] ); ?>" class="regular-text"></td></tr>
			<tr><th><label for="g">Giorni di pubblicazione ordinari</label></th><td><input id="g" type="number" min="1" name="<?php echo self::OPT; ?>[giorni]" value="<?php echo esc_attr( $s['giorni'] ); ?>"></td></tr>
			<tr><th><label for="rg">Durata per tipologia di atto</label></th><td><textarea id="rg" rows="6" cols="60" name="<?php echo self::OPT; ?>[regole]"><?php echo esc_textarea( $s['regole'] ); ?></textarea><p class="description">Una regola per riga, nella forma <code>testo contenuto nell'oggetto = giorni</code>. Esempi: <code>conto consuntivo = 30</code>, <code>bilancio di previsione = 15</code>, <code>avviso d'asta = 30</code>. Vale la prima regola che corrisponde; se nessuna corrisponde si usano i giorni ordinari. Per un singolo atto si può sempre scrivere a mano la data di ritiro nella tabella.</p></td></tr>
			<tr><th><label for="q">Qualifica del firmatario</label></th><td><input id="q" name="<?php echo self::OPT; ?>[qualifica]" value="<?php echo esc_attr( $s['qualifica'] ); ?>" class="regular-text"></td></tr>
			<tr><th><label for="r">Nome del Responsabile della pubblicazione</label></th><td><input id="r" name="<?php echo self::OPT; ?>[responsabile]" value="<?php echo esc_attr( $s['responsabile'] ); ?>" class="regular-text"></td></tr>
			<tr><th><label for="l">Luogo</label></th><td><input id="l" name="<?php echo self::OPT; ?>[luogo]" value="<?php echo esc_attr( $s['luogo'] ); ?>"></td></tr>
			<tr><th><label for="ta">Tipo di atto nella relata</label></th><td><input id="ta" name="<?php echo self::OPT; ?>[tipo_atto]" value="<?php echo esc_attr( $s['tipo_atto'] ); ?>" class="regular-text"><p class="description">Es. <code>Deliberazione del Commissario Straordinario</code>, <code>Determinazione</code>, <code>Deliberazione del Consiglio di Amministrazione</code>. Nella relata diventa "… n. 12-2027".</p></td></tr>
			<tr><th><label for="in">Dati dell'Ente nell'intestazione della relata</label></th><td><input id="in" name="<?php echo self::OPT; ?>[intestazione]" value="<?php echo esc_attr( $s['intestazione'] ); ?>" class="large-text"><p class="description">Indirizzo, C.F., PEC su una riga. Se vuoto si usano i dati del tema ItaliaWP3 (Dettagli), se presenti.</p></td></tr>
			<tr><th>Contatore visite</th><td><label><input type="checkbox" name="<?php echo self::OPT; ?>[visite]" value="1" <?php checked( $s['visite'] ); ?>> Mostra "Visite: N" in fondo ad articoli e schede di Amministrazione Trasparente</label></td></tr>
			<tr><th><label for="rd">Vecchi indirizzi dell'Albo</label></th><td><textarea id="rd" rows="3" cols="60" name="<?php echo self::OPT; ?>[redirect]"><?php echo esc_textarea( $s['redirect'] ); ?></textarea><p class="description">Una riga per indirizzo, nella forma <code>/vecchio-indirizzo/ = /nuovo-indirizzo/</code>: chi apre il vecchio indirizzo viene portato su quello nuovo.</p></td></tr>
		</table><?php submit_button(); ?></form>
		<h2>Come funziona</h2>
		<ul style="list-style:disc;margin-left:20px">
			<li>Nella tabella basta inserire la <strong>data di pubblicazione</strong> e lasciare vuota la <strong>data di ritiro</strong>: viene calcolata da sola in base alla tipologia dell'atto (regole qui sopra; <?php echo intval( $s['giorni'] ); ?> giorni consecutivi negli altri casi, giorno di inizio compreso).</li>
			<li>Al <strong>salvataggio della tabella</strong> la data di ritiro viene scritta automaticamente nella cella. Per una durata diversa basta scrivere nella cella il numero di giorni (es. <code>30</code> oppure <code>45 gg</code>): al salvataggio diventa la data corrispondente.</li>
			<li>Se la data di ritiro è già scritta per esteso, vale quella (dato storico) e non viene modificata.</li>
			<li>Nel sito pubblico la tabella mostra la colonna "Stato"; al termine del periodo l'allegato non è più scaricabile e resta solo l'oggetto dell'atto.</li>
			<li>Le relate di pubblicazione si stampano dal menu <strong>Albo Pretorio › Relate di pubblicazione</strong>, visibile solo a chi accede al pannello.</li>
		</ul>
		<h2>Date da verificare</h2><p>Atti con data di ritiro precedente alla pubblicazione o con un periodo più breve di quello previsto. Per questi atti la relata non viene generata finché la data non è corretta.</p>
		<?php self::anomalie(); ?>
		</div>
		<?php
	}

	public static function anomalie() {
		if ( ! class_exists( 'TablePress' ) ) { echo '<p>TablePress non attivo.</p>'; return; }
		$righe = array();
		foreach ( self::tabelle() as $tid ) {
			$t = TablePress::$model_table->load( intval( $tid ), true, false );
			if ( is_wp_error( $t ) ) { continue; }
			self::usa( $t['data'][0] ?? array() );
			foreach ( $t['data'] as $i => $row ) {
				if ( 0 === $i ) { continue; }
				$p = self::periodo( $row );
				if ( ! $p ) {
					if ( trim( wp_strip_all_tags( $row[ self::$c['start'] ] ?? '' ) ) === '' ) { $righe[] = array( $tid, $row[0], 'manca la data di pubblicazione', '' ); }
					continue;
				}
				if ( $p['anomalia'] ) {
					$righe[] = array( $tid, $row[0], 'dal ' . self::fmt( $p['start'] ) . ' al ' . self::fmt( $p['end'] ) . ( $p['end'] < $p['start'] ? ' – il ritiro è precedente alla pubblicazione' : ' = ' . $p['effettivi'] . ' giorni, meno dei ' . $p['giorni'] . ' previsti' ), 'ritiro minimo: ' . self::fmt( $p['calc_end'] ) );
				}
			}
		}
		if ( ! $righe ) { echo '<p>Nessuna anomalia.</p>'; return; }
		echo '<table class="widefat striped"><thead><tr><th>Tabella</th><th>Atto</th><th>Periodo registrato</th><th>Secondo la regola</th></tr></thead><tbody>';
		foreach ( $righe as $r ) { echo '<tr><td>' . esc_html( $r[0] ) . '</td><td>' . esc_html( wp_strip_all_tags( $r[1] ) ) . '</td><td>' . esc_html( $r[2] ) . '</td><td>' . esc_html( $r[3] ) . '</td></tr>'; }
		echo '</tbody></table>';
	}
}
PA_Albo_Pretorio::init();

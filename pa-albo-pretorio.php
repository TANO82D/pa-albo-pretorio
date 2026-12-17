<?php
/**
 * Plugin Name: PA – Albo Pretorio on line
 * Description: Albo Pretorio per enti pubblici su tabelle TablePress: stato della pubblicazione, data di ritiro calcolata (giorni ordinari e regole per tipologia), proroga automatica per interruzione del servizio, annullamento degli atti, atti non più scaricabili a fine pubblicazione, relata e avviso di pubblicazione stampabili (solo area riservata) con impronta SHA-256 degli allegati, caricamento degli atti con pubblicazione programmata, albo corrente e storico, contatori di visite e download, impaginazione e stampa delle tabelle. Shortcode: [albo_pretorio tabella="ID" titolo="Albo Pretorio 2027" mostra="tutti|corso|storico"].
 * Version: 2.6.1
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
		update_option( 'pa_albo_importato_ipab', self::adesso()->format( 'Y-m-d H:i:s' ), false );
	}

	public static $stili = array();

	public static function stili_tabelle() {
		if ( self::$stili ) { echo '<style id="pa-albo-colonne">' . implode( '', self::$stili ) . '</style>'; }
	}

	public static $c = array( 'num' => 0, 'delib' => 1, 'start' => 2, 'end' => 3, 'ogg' => 4, 'ann' => -1 );

	/** Quali atti mostra lo shortcode in corso di rendering: tutti, corso (albo corrente) o storico. */
	public static $mostra = 'tutti';

	/**
	 * Riconosce le colonne dai titoli: numero, data dell'atto, data di pubblicazione,
	 * data di ritiro, oggetto. Così le tabelle possono avere le colonne in qualsiasi ordine
	 * (es. "N° | TITOLO | DATA | PUBBLICAZIONE | RITIRO | ATTO"). L'allegato è sempre l'ultima colonna.
	 */
	public static function usa( $header ) {
		$h = array_map( function ( $x ) { return strtolower( trim( wp_strip_all_tags( (string) $x ) ) ); }, (array) $header );
		$c = array();
		foreach ( $h as $i => $t ) {
			if ( ! isset( $c['ann'] ) && preg_match( '/annull/', $t ) ) { $c['ann'] = $i; continue; }
			if ( ! isset( $c['end'] ) && preg_match( '/ritiro|scadenza|defissione|fine pubbl/', $t ) ) { $c['end'] = $i; continue; }
			if ( ! isset( $c['start'] ) && preg_match( '/pubb?licaz|affissione|inizio/', $t ) ) { $c['start'] = $i; continue; }
			if ( ! isset( $c['ogg'] ) && preg_match( '/oggetto|titolo|descrizione/', $t ) ) { $c['ogg'] = $i; continue; }
			if ( ! isset( $c['num'] ) && preg_match( '/^(n\b|n\.|n°|nr|num|numero|registro)/u', $t ) ) { $c['num'] = $i; continue; }
		}
		foreach ( $h as $i => $t ) {
			if ( ! isset( $c['delib'] ) && ! in_array( $i, $c, true ) && preg_match( '/data|del\b|adozione/', $t ) ) { $c['delib'] = $i; }
		}
		self::$c = array_merge( array( 'num' => 0, 'delib' => 1, 'start' => 2, 'end' => 3, 'ogg' => 4, 'ann' => -1 ), $c );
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
		add_action( 'admin_post_pa_albo_nuovo', array( __CLASS__, 'salva_nuovo' ) );
		add_action( 'pa_albo_verifica_orologio', array( __CLASS__, 'verifica_orologio' ) );
		add_action( 'admin_init', array( __CLASS__, 'pianifica_orologio' ) );
		add_action( 'update_option_' . self::OPT, array( __CLASS__, 'dopo_salvataggio' ), 10, 2 );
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
		$a = shortcode_atts( array( 'tabella' => '', 'titolo' => '', 'sottotitolo' => '', 'mostra' => 'tutti' ), $atts, 'albo_pretorio' );
		$tid = intval( $a['tabella'] );
		if ( ! $tid ) { return ''; }
		$titolo = $a['titolo'] ? $a['titolo'] : get_the_title();
		$out  = '<p class="pa-albo-azioni"><button type="button" class="btn btn-primary pa-albo-stampa" onclick="window.print()">Stampa l\'elenco</button></p>';
		$out .= '<div id="albo-stampa" class="pa-albo"><h2 class="solo-stampa">' . esc_html( get_bloginfo( 'name' ) ) . ' – ' . esc_html( $titolo );
		if ( $a['sottotitolo'] ) { $out .= '<br><small>' . esc_html( $a['sottotitolo'] ) . '</small>'; }
		$out .= '</h2>';
		$mostra = strtolower( trim( (string) $a['mostra'] ) );
		self::$mostra = in_array( $mostra, array( 'corso', 'storico' ), true ) ? $mostra : 'tutti';
		$out .= do_shortcode( '[table id=' . $tid . ' /]' ) . '</div>';
		self::$mostra = 'tutti';
		return $out;
	}

	/* ---------- Data e ora italiana ---------- */

	const OPT_OROLOGIO = 'pa_albo_orologio';

	/** Sito di riferimento predefinito per l'ora esatta: INRIM, che realizza l'ora legale italiana UTC(IT). */
	const FONTE_ORA = 'https://www.inrim.it/';
	const FONTE_ORA_RISERVA = 'https://www.google.com/';

	/**
	 * Fuso orario dell'Albo: sempre Europe/Rome (ora legale compresa),
	 * qualunque sia il fuso impostato in WordPress o sul server.
	 */
	public static function tz() {
		static $tz = null;
		if ( null === $tz ) { $tz = new DateTimeZone( 'Europe/Rome' ); }
		return $tz;
	}

	/** Scarto in secondi tra l'orologio del server e l'ora esatta (0 se non verificato). */
	public static function scarto() {
		$o = get_option( self::OPT_OROLOGIO, array() );
		return intval( $o['scarto'] ?? 0 );
	}

	/** Data e ora italiana corrette, anche se l'orologio del server è sfasato. */
	public static function adesso() {
		return ( new DateTimeImmutable( '@' . ( time() + self::scarto() ) ) )->setTimezone( self::tz() );
	}

	/** Data di oggi in Italia, a mezzanotte. */
	public static function oggi() {
		return self::adesso()->setTime( 0, 0, 0 );
	}

	/**
	 * Fonti dell'ora esatta: si legge l'intestazione HTTP "Date" del sito di riferimento
	 * (predefinito INRIM, l'Istituto che diffonde l'ora legale italiana) e, se non risponde, del sito di riserva.
	 * Entrambi si impostano in Albo Pretorio › Impostazioni.
	 */
	public static function fonti_orario() {
		$s = self::settings();
		$fonti = array_values( array_unique( array_filter( array( $s['fonte_ora'] ? $s['fonte_ora'] : self::FONTE_ORA, $s['fonte_ora_riserva'] ) ) ) );
		return apply_filters( 'pa_albo_fonti_orario', $fonti );
	}

	/**
	 * Confronta l'orologio del server con l'ora esatta e salva lo scarto.
	 * Gira ogni ora con WP-Cron e quando si apre la pagina delle impostazioni.
	 */
	public static function verifica_orologio() {
		$esito = array( 'verificato' => self::adesso()->format( 'Y-m-d H:i:s' ), 'fonte' => '', 'scarto' => self::scarto(), 'ok' => false );
		foreach ( self::fonti_orario() as $n => $url ) {
			$t0  = microtime( true );
			$res = wp_remote_head( $url, array( 'timeout' => 5, 'redirection' => 0, 'sslverify' => true ) );
			$t1  = microtime( true );
			if ( is_wp_error( $res ) ) { continue; }
			$date = wp_remote_retrieve_header( $res, 'date' );
			$ts   = $date ? strtotime( $date ) : false;
			if ( ! $ts || $ts < 1700000000 ) { continue; }
			// L'ora della fonte corrisponde a metà della richiesta.
			$scarto = (int) round( $ts + 0.5 - ( $t0 + $t1 ) / 2 );
			$esito  = array( 'scarto' => abs( $scarto ) <= 2 ? 0 : $scarto, 'fonte' => wp_parse_url( $url, PHP_URL_HOST ), 'riserva' => $n > 0 ? 1 : 0, 'ok' => true );
			update_option( self::OPT_OROLOGIO, $esito, false );
			$esito['verificato'] = self::adesso()->format( 'Y-m-d H:i:s' );
			$esito['ts'] = time();
			update_option( self::OPT_OROLOGIO, $esito, false );
			return $esito;
		}
		// Nessuna fonte raggiungibile: si tiene l'ultimo scarto noto.
		$vecchio = get_option( self::OPT_OROLOGIO, array() );
		$vecchio['ultimo_tentativo'] = time();
		$vecchio['errore'] = 1;
		update_option( self::OPT_OROLOGIO, $vecchio, false );
		return $vecchio;
	}

	public static function pianifica_orologio() {
		if ( ! wp_next_scheduled( 'pa_albo_verifica_orologio' ) ) { wp_schedule_event( time() + 60, 'hourly', 'pa_albo_verifica_orologio' ); }
	}

	/** Indirizzo di un sito per l'ora: solo http/https; vuoto -> valore predefinito. */
	public static function url_fonte( $url, $predefinito ) {
		$url = trim( (string) $url );
		if ( '' === $url ) { return $predefinito; }
		if ( preg_match( '#^[a-z][a-z0-9+.\-]*:#i', $url ) && ! preg_match( '#^https?://#i', $url ) ) { return $predefinito; } // solo http/https
		if ( ! preg_match( '#^https?://#i', $url ) ) { $url = 'https://' . $url; }
		$url  = esc_url_raw( $url, array( 'http', 'https' ) );
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		// Serve un indirizzo web con un nome di dominio valido (es. www.inrim.it).
		if ( ! $url || ! preg_match( '/^[a-z0-9]([a-z0-9\-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9\-]*[a-z0-9])?)*$/i', $host ) ) { return $predefinito; }
		return $url;
	}

	/** Dopo aver cambiato i siti di riferimento si riverifica subito l'ora. */
	public static function dopo_salvataggio( $old, $new ) {
		if ( ( $old['fonte_ora'] ?? '' ) !== ( $new['fonte_ora'] ?? '' ) || ( $old['fonte_ora_riserva'] ?? '' ) !== ( $new['fonte_ora_riserva'] ?? '' ) ) {
			$o = get_option( self::OPT_OROLOGIO, array() );
			$o['ts'] = 0;
			update_option( self::OPT_OROLOGIO, $o, false ); // la verifica parte all'apertura della pagina
		}
	}

	/** Riquadro "Data e ora" nella pagina delle impostazioni. */
	public static function box_orologio() {
		$o = get_option( self::OPT_OROLOGIO, array() );
		if ( empty( $o['ts'] ) || time() - intval( $o['ts'] ) > HOUR_IN_SECONDS || isset( $_GET['pa_verifica_ora'] ) ) { $o = self::verifica_orologio(); }
		$sc  = intval( $o['scarto'] ?? 0 );
		$srv = ( new DateTimeImmutable( '@' . time() ) )->setTimezone( self::tz() );
		$wp  = function_exists( 'wp_timezone_string' ) ? wp_timezone_string() : '';
		echo '<h2>Data e ora</h2><table class="widefat striped" style="max-width:820px"><tbody>';
		echo '<tr><td style="width:300px">Data e ora usate dall\'Albo</td><td><strong>' . esc_html( self::adesso()->format( 'd/m/Y H:i:s' ) ) . '</strong> – ora italiana (Europe/Rome), con ora legale automatica</td></tr>';
		echo '<tr><td>Orologio del server</td><td>' . esc_html( $srv->format( 'd/m/Y H:i:s' ) );
		if ( ! empty( $o['ok'] ) || ! empty( $o['fonte'] ) ) {
			echo $sc ? ' – <strong style="color:#8a1c12">sfasato di ' . esc_html( self::durata_leggibile( $sc ) ) . '</strong>: l\'Albo corregge da solo l\'ora' : ' – <span style="color:#0b5d2a">corretto</span>';
		}
		echo '</td></tr>';
		echo '<tr><td>Ultima verifica dell\'ora esatta</td><td>';
		if ( ! empty( $o['ts'] ) ) {
			echo esc_html( ( new DateTimeImmutable( '@' . ( intval( $o['ts'] ) + $sc ) ) )->setTimezone( self::tz() )->format( 'd/m/Y H:i' ) ) . ( ! empty( $o['fonte'] ) ? ' con <strong>' . esc_html( $o['fonte'] ) . '</strong>' . ( ! empty( $o['riserva'] ) ? ' (sito di riserva: il sito di riferimento non ha risposto)' : '' ) : '' );
		} else {
			echo 'non ancora riuscita';
		}
		if ( ! empty( $o['errore'] ) && ( empty( $o['ts'] ) || intval( $o['ultimo_tentativo'] ?? 0 ) > intval( $o['ts'] ) ) ) {
			echo '<br><span style="color:#8a1c12">L\'ultimo tentativo non è riuscito (il server non raggiunge le fonti dell\'ora esatta): si usa ' . ( $sc ? 'l\'ultimo scarto noto' : 'l\'orologio del server' ) . '.</span>';
		}
		echo ' <a class="button button-small" href="' . esc_url( add_query_arg( 'pa_verifica_ora', 1, admin_url( 'admin.php?page=pa-albo' ) ) ) . '">Verifica ora</a></td></tr>';
		$s = self::settings();
		echo '<tr><td>Siti di riferimento per l\'ora</td><td>Riferimento: <a href="' . esc_url( $s['fonte_ora'] ) . '" target="_blank" rel="noopener">' . esc_html( wp_parse_url( $s['fonte_ora'], PHP_URL_HOST ) ) . '</a>'
			. ( $s['fonte_ora_riserva'] ? ' · Riserva: <a href="' . esc_url( $s['fonte_ora_riserva'] ) . '" target="_blank" rel="noopener">' . esc_html( wp_parse_url( $s['fonte_ora_riserva'], PHP_URL_HOST ) ) . '</a>' : ' · nessun sito di riserva' )
			. '<br><small>Si cambiano nei campi qui sopra. Apri il sito di riferimento per un confronto a colpo d\'occhio.</small></td></tr>';
		if ( $wp && 'Europe/Rome' !== $wp ) {
			echo '<tr><td>Fuso orario di WordPress</td><td>' . esc_html( $wp ) . ' – non influisce sull\'Albo, che usa sempre l\'ora italiana. Per il resto del sito conviene impostare <em>Roma</em> in <a href="' . esc_url( admin_url( 'options-general.php' ) ) . '">Impostazioni › Generali</a>.</td></tr>';
		}
		echo '</tbody></table>';
	}

	public static function durata_leggibile( $sec ) {
		$a = abs( $sec );
		$t = $a >= 86400 ? round( $a / 86400, 1 ) . ' giorni' : ( $a >= 3600 ? round( $a / 3600, 1 ) . ' ore' : ( $a >= 60 ? round( $a / 60 ) . ' minuti' : $a . ' secondi' ) );
		return $t . ( $sec > 0 ? ' indietro' : ' avanti' );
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
			'interruzioni'  => '',
			'programmati'   => 0,
			'fonte_ora'     => self::FONTE_ORA,
			'fonte_ora_riserva' => self::FONTE_ORA_RISERVA,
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
			$d = DateTimeImmutable::createFromFormat( '!Y-n-j', $y . '-' . intval( $m[2] ) . '-' . intval( $m[1] ), self::tz() );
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

	/* ---------- Interruzioni del servizio di pubblicazione ---------- */

	/**
	 * Interruzioni indicate nelle impostazioni, una per riga:
	 * "gg/mm/aaaa" oppure "gg/mm/aaaa - gg/mm/aaaa", con una nota facoltativa dopo "=".
	 * Es. "03/02/2027 - 04/02/2027 = guasto del server".
	 */
	public static function interruzioni() {
		static $cache = null;
		if ( null !== $cache ) { return $cache; }
		$cache = array();
		foreach ( preg_split( '/\r\n|\r|\n/', (string) self::settings()['interruzioni'] ) as $riga ) {
			$nota = '';
			if ( strpos( $riga, '=' ) !== false ) { list( $riga, $nota ) = array_map( 'trim', explode( '=', $riga, 2 ) ); }
			if ( ! preg_match( '#^\s*(\d{1,2}[/.\-]\d{1,2}[/.\-]\d{2,4})\s*(?:(?:-|–|al|a)\s*(\d{1,2}[/.\-]\d{1,2}[/.\-]\d{2,4}))?\s*$#u', $riga, $m ) ) { continue; }
			$dal = self::parse_date( $m[1] );
			$al  = ! empty( $m[2] ) ? self::parse_date( $m[2] ) : $dal;
			if ( ! $dal || ! $al ) { continue; }
			if ( $al < $dal ) { list( $dal, $al ) = array( $al, $dal ); }
			$cache[] = array( 'dal' => $dal, 'al' => $al, 'nota' => sanitize_text_field( $nota ) );
		}
		return $cache;
	}

	/** Giorni di interruzione come elenco "Y-m-d" => indice dell'interruzione. */
	public static function giorni_interruzione() {
		static $cache = null;
		if ( null !== $cache ) { return $cache; }
		$cache = array();
		foreach ( self::interruzioni() as $i => $int ) {
			for ( $d = $int['dal']; $d <= $int['al']; $d = $d->modify( '+1 day' ) ) { $cache[ $d->format( 'Y-m-d' ) ] = $i; }
		}
		return $cache;
	}

	/* ---------- Annullamento ---------- */

	/**
	 * Annullamento dell'atto: colonna facoltativa il cui titolo contiene "annull".
	 * Contenuto: "gg/mm/aaaa – motivo" (la data viene aggiunta da sola al salvataggio se manca).
	 */
	public static function annullamento( $row ) {
		if ( self::$c['ann'] < 0 ) { return null; }
		$testo = trim( wp_strip_all_tags( (string) ( $row[ self::$c['ann'] ] ?? '' ) ) );
		if ( '' === $testo ) { return null; }
		$data = null; $motivo = $testo;
		if ( preg_match( '#^(\d{1,2}[/.\-]\d{1,2}[/.\-]\d{2,4})\s*[-–:,]?\s*(.*)$#su', $testo, $m ) ) {
			$data   = self::parse_date( $m[1] );
			$motivo = trim( $m[2] );
		}
		return array( 'data' => $data, 'motivo' => $motivo );
	}

	/**
	 * Calcola il periodo di un atto.
	 * Fine = inizio + (giorni - 1): N giorni consecutivi, inizio compreso.
	 * Se nella tabella è già indicata una data di ritiro, per gli atti passati vale quella (dato storico).
	 * I giorni di interruzione del servizio che cadono nel periodo lo prorogano di altrettanti giorni.
	 */
	public static function periodo( $row ) {
		$start = self::parse_date( $row[ self::$c['start'] ] ?? '' );
		if ( ! $start ) { return null; }
		$giorni   = self::durata( $row[ self::$c['ogg'] ] ?? '' );
		$calc_end = $start->modify( '+' . ( $giorni - 1 ) . ' days' );
		$stored   = self::parse_date( $row[ self::$c['end'] ] ?? '' );
		$base_end = $stored ?: $calc_end;
		$effettivi = $base_end >= $start ? intval( $start->diff( $base_end )->days ) + 1 : 0;

		// Proroga per interruzione del servizio: si ripete finché la proroga non cade su altre interruzioni.
		$proroga = 0; $usate = array();
		$gi = self::giorni_interruzione();
		if ( $gi && $base_end >= $start ) {
			do {
				$prima = $proroga; $proroga = 0; $usate = array();
				$a = $start->format( 'Y-m-d' );
				$b = $base_end->modify( '+' . $prima . ' days' )->format( 'Y-m-d' );
				foreach ( $gi as $giorno => $i ) {
					if ( $giorno >= $a && $giorno <= $b ) { $proroga++; $usate[ $i ] = true; }
				}
			} while ( $proroga !== $prima );
		}
		$end      = $proroga ? $base_end->modify( '+' . $proroga . ' days' ) : $base_end;
		$totali   = $end >= $start ? intval( $start->diff( $end )->days ) + 1 : 0;
		$ann      = self::annullamento( $row );
		$today    = self::oggi();
		$short    = $stored && $base_end >= $start && $effettivi < $giorni;
		if ( $base_end < $start || ( $short && $today > $end ) ) { $stato = 'verifica'; }
		elseif ( $ann ) { $stato = 'annullato'; }
		elseif ( $today < $start ) { $stato = 'futuro'; }
		elseif ( $today <= $end ) { $stato = 'corso'; }
		else { $stato = 'concluso'; }
		$int = array();
		foreach ( array_keys( $usate ) as $i ) { $int[] = self::interruzioni()[ $i ]; }
		return array(
			'start' => $start, 'end' => $end, 'base_end' => $base_end, 'calc_end' => $calc_end, 'stored' => (bool) $stored,
			'giorni' => $giorni, 'effettivi' => $effettivi, 'totali' => $totali, 'proroga' => $proroga, 'interruzioni' => $int,
			'annullamento' => $ann, 'stato' => $stato,
			'anomalia' => $stored && ( $base_end < $start || $effettivi < $giorni ), // più lungo del minimo è ammesso
		);
	}

	/* ---------- Impronta SHA-256 degli allegati ---------- */

	const OPT_HASH = 'pa_albo_impronte';

	/** Link dell'allegato (ultima colonna). */
	public static function allegato_url( $row ) {
		return preg_match( '/href="([^"]+)"/', (string) end( $row ), $m ) ? html_entity_decode( $m[1] ) : '';
	}

	/** Percorso sul server di un allegato caricato nel sito; '' se esterno o inesistente. */
	public static function percorso_file( $url ) {
		if ( ! $url ) { return ''; }
		$path = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( $host && $host !== wp_parse_url( home_url(), PHP_URL_HOST ) ) { return ''; }
		$up    = wp_upload_dir();
		$upath = rtrim( (string) wp_parse_url( $up['baseurl'], PHP_URL_PATH ), '/' );
		if ( $upath && 0 === strpos( $path, $upath . '/' ) ) {
			$file = $up['basedir'] . substr( $path, strlen( $upath ) );
		} else {
			$hpath = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
			$file  = untrailingslashit( ABSPATH ) . ( $hpath && 0 === strpos( $path, $hpath ) ? substr( $path, strlen( $hpath ) ) : $path );
		}
		$real = realpath( $file );
		$base = realpath( ABSPATH );
		return ( $real && $base && 0 === strpos( $real, $base ) && is_file( $real ) ) ? $real : '';
	}

	/**
	 * Impronta registrata alla pubblicazione (al primo salvataggio della tabella con quell'allegato)
	 * e impronta del file com'è adesso, per verificare che non sia stato sostituito.
	 */
	public static function impronta( $tid, $num, $row, $registra = true ) {
		$url = self::allegato_url( $row );
		if ( ! $url ) { return null; }
		$all  = get_option( self::OPT_HASH, array() );
		$k    = self::dl_key( $tid, $num );
		$file = self::percorso_file( $url );
		$ora  = $file ? hash_file( 'sha256', $file ) : '';
		$reg  = $all[ $k ] ?? null;
		if ( $registra && $ora && ( ! $reg || $reg['url'] !== $url ) ) {
			$reg = array( 'url' => $url, 'sha256' => $ora, 'bytes' => filesize( $file ), 'data' => self::adesso()->format( 'Y-m-d H:i:s' ) );
			$all[ $k ] = $reg;
			update_option( self::OPT_HASH, $all, false );
		}
		if ( $reg && $reg['url'] !== $url ) { $reg = null; }
		return array(
			'file'      => wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ),
			'sha256'    => $reg['sha256'] ?? $ora,
			'bytes'     => $reg['bytes'] ?? ( $file ? filesize( $file ) : 0 ),
			'data'      => $reg['data'] ?? '',
			'attuale'   => $ora,
			'locale'    => (bool) $file,
			'modificato' => $reg && $ora && $ora !== $reg['sha256'],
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
		$oggi = self::oggi();
		foreach ( $t['data'] as $i => $row ) {
			if ( 0 === $i ) { continue; }
			// Annullamento senza data: si aggiunge la data di oggi.
			$ann = self::annullamento( $row );
			if ( $ann && ! $ann['data'] ) {
				$t['data'][ $i ][ self::$c['ann'] ] = self::fmt( $oggi ) . ' – ' . $ann['motivo'];
				$changed = true;
			}
			// Impronta SHA-256 dell'allegato, registrata la prima volta che compare.
			$num = trim( wp_strip_all_tags( (string) ( $row[ self::$c['num'] ] ?? '' ) ) );
			if ( '' !== $num ) { self::impronta( $table_id, $num, $row, true ); }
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
		self::$stili[ $table['id'] ] = implode( ',', $nowrap ) . '{white-space:nowrap}' . $sel . ' .column-' . ( $c['ogg'] + 1 ) . '{white-space:normal;width:auto;min-width:260px}'
			// La colonna dell'annullamento non si mostra: l'annullamento compare nella colonna Stato.
			. ( $c['ann'] >= 0 ? $sel . ' .column-' . ( $c['ann'] + 1 ) . '{display:none}' : '' );
		$tieni = array();
		foreach ( $table['data'] as $i => $row ) {
			if ( 0 === $i ) { $table['data'][ $i ][] = 'STATO'; $tieni[] = $i; continue; }
			$p = self::periodo( $row );
			// Pubblicazione programmata: prima della data di inizio l'atto non è pubblico.
			$anteprima = false;
			if ( $p && 'futuro' === $p['stato'] ) {
				if ( current_user_can( 'edit_posts' ) ) { $anteprima = true; }
				elseif ( empty( self::settings()['programmati'] ) ) { continue; }
			}
			// Albo corrente / storico.
			if ( 'corso' === self::$mostra && ( ! $p || ! in_array( $p['stato'], array( 'corso', 'futuro' ), true ) ) ) { continue; }
			if ( 'storico' === self::$mostra && ( ! $p || ! in_array( $p['stato'], array( 'concluso', 'annullato' ), true ) ) ) { continue; }
			$tieni[] = $i;
			if ( ! $p ) { $table['data'][ $i ][] = ''; continue; }
			if ( ! $p['stored'] || $p['proroga'] ) { $table['data'][ $i ][ self::$c['end'] ] = self::fmt( $p['end'] ); }
			if ( $p['proroga'] && 'annullato' !== $p['stato'] ) {
				$table['data'][ $i ][ self::$c['end'] ] .= '<br><small class="pa-proroga">prorogato di ' . intval( $p['proroga'] ) . ( 1 === $p['proroga'] ? ' giorno' : ' giorni' ) . '</small>';
			}
			switch ( $p['stato'] ) {
				case 'corso':
					$stato = '<span class="pa-stato pa-stato-corso">In pubblicazione<br><small>fino al ' . esc_html( self::fmt( $p['end'] ) ) . '</small></span>';
					break;
				case 'annullato':
					$a = $p['annullamento'];
					$stato = '<span class="pa-stato pa-stato-annullato"' . ( $a['motivo'] ? ' title="' . esc_attr( $a['motivo'] ) . '"' : '' ) . '>Atto annullato' . ( $a['data'] ? '<br><small>il ' . esc_html( self::fmt( $a['data'] ) ) . '</small>' : '' ) . '</span>'
						. ( $a['motivo'] ? '<small class="pa-motivo">' . esc_html( $a['motivo'] ) . '</small>' : '' );
					break;
				case 'verifica':
					$stato = '<span class="pa-stato pa-stato-verifica">Date da verificare</span>';
					break;
				case 'futuro':
					$stato = $anteprima
						? '<span class="pa-stato pa-stato-futuro">Programmato<br><small>dal ' . esc_html( self::fmt( $p['start'] ) ) . '</small></span><small class="pa-motivo pa-solo-te">visibile solo a chi accede al pannello</small>'
						: '<span class="pa-stato pa-stato-futuro">Dal ' . esc_html( self::fmt( $p['start'] ) ) . '</span>';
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
			// Atto programmato mostrato al pubblico: niente allegato prima della data di inizio.
			if ( 'futuro' === $p['stato'] && ! $anteprima ) {
				$table['data'][ $i ][ $col_all ] = '<span class="pa-non-disp" title="Disponibile dal ' . esc_attr( self::fmt( $p['start'] ) ) . '">—</span>';
			}
			$table['data'][ $i ][] = $stato;
		}
		if ( count( $tieni ) !== count( $table['data'] ) ) {
			$table['data'] = array_values( array_intersect_key( $table['data'], array_flip( $tieni ) ) );
		}
		if ( 1 === count( $table['data'] ) ) {
			// Nessun atto da mostrare: una riga che lo dice, invece della tabella vuota.
			$vuota = array_fill( 0, count( $table['data'][0] ), '' );
			$vuota[ $c['ogg'] ] = 'corso' === self::$mostra ? 'Nessun atto in pubblicazione.' : 'Nessun atto.';
			$table['data'][] = $vuota;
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
			. '.pa-stato-annullato{background:#f4ecf7;color:#5b2468;border:1px solid #5b2468}'
			. '.pa-motivo{display:block;max-width:220px;white-space:normal;font-size:12px;color:#5b2468;margin-top:3px}'
			. '.pa-proroga{color:#7a4a00;white-space:nowrap}'
			. '.pa-solo-te{color:#7a4a00;font-style:italic}'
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

	/**
	 * Documenti stampabili (solo area riservata):
	 * - relata di pubblicazione (?pa_relata=1): dal primo giorno di pubblicazione;
	 * - avviso di pubblicazione (?pa_avviso=1): in qualsiasi momento.
	 */
	public static function relata() {
		$avviso = ! empty( $_GET['pa_avviso'] );
		if ( empty( $_GET['pa_relata'] ) && ! $avviso ) { return; }
		$doc = $avviso ? 'Avviso di pubblicazione' : 'Relata di pubblicazione';
		if ( ! current_user_can( 'edit_posts' ) ) { auth_redirect(); }
		$tid = sanitize_text_field( wp_unslash( $_GET['t'] ?? '' ) );
		$num = sanitize_text_field( rawurldecode( wp_unslash( $_GET['n'] ?? '' ) ) );
		$row = self::trova( $tid, $num );
		$p   = $row ? self::periodo( $row ) : null;
		if ( ! $row || ! $p ) { wp_die( 'Atto non trovato nell\'Albo Pretorio.', $doc, array( 'response' => 404 ) ); }
		if ( $p['anomalia'] ) { wp_die( 'Le date di pubblicazione di questo atto sono da verificare: il documento sarà disponibile dopo la correzione.', $doc, array( 'response' => 409 ) ); }
		if ( ! $avviso && 'futuro' === $p['stato'] ) { wp_die( 'La relata di pubblicazione è disponibile dal primo giorno di pubblicazione dell\'atto. Per ora si può stampare l\'avviso di pubblicazione.', $doc, array( 'response' => 403 ) ); }
		$in_corso = ( 'corso' === $p['stato'] ); // durante la pubblicazione: periodo previsto
		$futuro   = ( 'futuro' === $p['stato'] );
		$ann      = $p['annullamento'];
		// Atto annullato durante la pubblicazione: il periodo effettivo termina il giorno dell'annullamento.
		$fine     = $p['end'];
		$totali   = $p['totali'];
		$ritirato = false;
		if ( $ann && $ann['data'] && $ann['data'] < $p['end'] ) {
			if ( $ann['data'] < $p['start'] ) {
				if ( ! $avviso ) { wp_die( 'L\'atto è stato annullato prima dell\'inizio della pubblicazione: non c\'è un periodo da attestare.', $doc, array( 'response' => 403 ) ); }
			} else {
				$fine     = $ann['data'];
				$totali   = intval( $p['start']->diff( $fine )->days ) + 1;
				$ritirato = true;
				$in_corso = false;
			}
		}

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
		$imp      = self::impronta( $tid, $num, $row, true );
		$oggi     = self::oggi();
		$sito     = preg_replace( '#^https?://#', '', home_url() );
		$dal      = '<strong>' . esc_html( self::fmt( $p['start'] ) ) . '</strong>';
		$al       = '<strong>' . esc_html( self::fmt( $fine ) ) . '</strong>' . ( $ritirato ? ' (giorno dell\'annullamento)' : '' );
		$giorni   = '<strong>' . intval( $totali ) . ( 1 === $totali ? ' giorno' : ' giorni consecutivi' ) . '</strong>';
		$proroga  = $ritirato ? 0 : $p['proroga']; // ritirato prima della scadenza: la proroga non si è applicata
		$pror_txt = $proroga ? ', comprensivi di ' . intval( $proroga ) . ( 1 === $proroga ? ' giorno' : ' giorni' ) . ' di proroga per interruzione del servizio di pubblicazione' : '';
		$albo     = 'all\'Albo Pretorio on line dell\'Ente, accessibile all\'indirizzo <strong>' . esc_html( $sito ) . '</strong>,';
		$femm     = preg_match( '/^(dott\.?ssa|sig\.?ra|avv\.?ta|prof\.?ssa|rag\.?\s*ssa|ing\.?\s*ssa)/i', trim( $s['responsabile'] ) );
		$ruolo    = trim( preg_replace( "/^(il|la|lo|l')\s*/iu", '', (string) $s['qualifica'] ) );
		$chi      = ( $femm ? 'La sottoscritta' : 'Il sottoscritto' ) . ( $s['responsabile'] ? ' ' . esc_html( $s['responsabile'] ) : '' ) . ', in qualità di ' . esc_html( $ruolo ? $ruolo : 'Responsabile della pubblicazione' ) . ',';

		if ( $avviso ) {
			$verbo = $futuro ? 'sarà pubblicato' : ( $in_corso ? 'è pubblicato' : 'è stato pubblicato' );
			$testo = 'Si rende noto che ' . $albo . ' ' . $verbo . ' dal ' . $dal . ' al ' . $al . ', per ' . $giorni . esc_html( $pror_txt ) . ', il seguente atto:';
		} elseif ( $in_corso ) {
			$testo = $chi . ' <strong>attesta</strong> che l\'atto di seguito indicato è pubblicato ' . $albo . ' dal ' . $dal . ' e vi resterà pubblicato fino al ' . $al . ', per ' . $giorni . esc_html( $pror_txt ) . ':';
		} else {
			$testo = $chi . ' <strong>attesta</strong> che l\'atto di seguito indicato è stato pubblicato ' . $albo . ' dal ' . $dal . ' al ' . $al . ', per ' . $giorni . esc_html( $pror_txt ) . ':';
		}

		nocache_headers();
		header( 'Content-Type: text/html; charset=utf-8' );
		?><!DOCTYPE html>
<html lang="it"><head><meta charset="utf-8"><meta name="robots" content="noindex">
<title><?php echo esc_html( $doc ); ?> – Atto n. <?php echo esc_html( $numero ); ?></title>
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
td.hash{font-family:Consolas,"Courier New",monospace;font-size:12px;word-break:break-all}
.avviso-ann{border:2px solid #5b2468;color:#5b2468;padding:8px 12px;margin:0 0 18px;font-weight:700;text-align:center}
.warn{color:#8a1c12;font-weight:700}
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
<h1><?php echo esc_html( strtoupper( $doc ) ); ?></h1>
<div class="sub">Albo Pretorio on line – art. 32 della Legge 18 giugno 2009, n. 69</div>
<?php if ( $ann ) : ?><div class="avviso-ann">ATTO ANNULLATO<?php echo $ann['data'] ? ' IL ' . esc_html( self::fmt( $ann['data'] ) ) : ''; ?></div><?php endif; ?>
<p><?php echo $testo; // phpcs:ignore -- già sanificato sopra ?></p>
<table>
	<tr><th>Atto</th><td><?php echo esc_html( $s['tipo_atto'] ); ?> n. <?php echo esc_html( $numero ); ?></td></tr>
	<?php if ( $data_del ) : ?><tr><th>Data dell'atto</th><td><?php echo esc_html( $data_del ); ?></td></tr><?php endif; ?>
	<tr><th>Oggetto</th><td><?php echo esc_html( $oggetto ); ?></td></tr>
	<tr><th>Periodo di pubblicazione<?php echo ( $in_corso || $futuro ) ? ' previsto' : ''; ?></th><td>dal <strong><?php echo esc_html( self::fmt( $p['start'] ) ); ?></strong> al <strong><?php echo esc_html( self::fmt( $fine ) ); ?></strong><?php echo $ritirato ? '<br><small>ritirato per annullamento; la scadenza prevista era il ' . esc_html( self::fmt( $p['end'] ) ) . '</small>' : ''; ?></td></tr>
	<tr><th>Durata</th><td><?php echo intval( $totali ); ?> giorni (durata prevista: <?php echo intval( $p['giorni'] ); ?> giorni<?php echo $proroga ? '; proroga: ' . intval( $proroga ) . ( 1 === $proroga ? ' giorno' : ' giorni' ) : ''; ?>)</td></tr>
	<?php if ( $proroga ) : ?><tr><th>Interruzione del servizio di pubblicazione</th><td><?php
		$righe = array();
		foreach ( $p['interruzioni'] as $int ) {
			$righe[] = ( $int['dal'] == $int['al'] ? 'il ' . esc_html( self::fmt( $int['dal'] ) ) : 'dal ' . esc_html( self::fmt( $int['dal'] ) ) . ' al ' . esc_html( self::fmt( $int['al'] ) ) ) . ( $int['nota'] ? ' (' . esc_html( $int['nota'] ) . ')' : '' );
		}
		echo implode( '<br>', $righe ) . '<br><small>Il periodo di pubblicazione è stato prorogato di altrettanti giorni.</small>';
	?></td></tr><?php endif; ?>
	<?php if ( $ann ) : ?><tr><th>Annullamento</th><td><?php echo $ann['data'] ? 'Atto annullato il <strong>' . esc_html( self::fmt( $ann['data'] ) ) . '</strong>' : 'Atto annullato'; ?><?php echo $ann['motivo'] ? '<br>Motivazione: ' . esc_html( $ann['motivo'] ) : ''; ?></td></tr><?php endif; ?>
	<?php if ( $imp ) : ?>
	<tr><th>Documento pubblicato</th><td><?php echo esc_html( $imp['file'] ); ?><?php echo $imp['bytes'] ? ' (' . esc_html( size_format( $imp['bytes'], $imp['bytes'] < 1024 ? 0 : 1 ) ) . ')' : ''; ?></td></tr>
	<?php if ( $imp['sha256'] ) : ?><tr><th>Impronta SHA-256</th><td class="hash"><?php echo esc_html( $imp['sha256'] ); ?><?php if ( $imp['modificato'] ) : ?><br><span class="warn">Attenzione: il file presente oggi nel sito è diverso da quello pubblicato (impronta attuale <?php echo esc_html( $imp['attuale'] ); ?>).</span><?php elseif ( ! $imp['locale'] ) : ?><br><span class="warn">Il file non è più presente nel sito: l'impronta è quella registrata alla pubblicazione.</span><?php endif; ?></td></tr><?php endif; ?>
	<?php endif; ?>
</table>
<div class="firma">
	<div><?php echo esc_html( $s['luogo'] ); ?>, <?php echo esc_html( self::fmt( $oggi ) ); ?></div>
	<div class="r"><?php echo esc_html( $s['qualifica'] ); ?><br><strong><?php echo esc_html( $s['responsabile'] ); ?></strong>
	<div class="linea">(firma)</div></div>
</div>
<div class="note"><?php if ( ! $avviso && $in_corso ) : ?>Attestazione rilasciata durante il periodo di pubblicazione, con indicazione del periodo previsto. Al termine della pubblicazione è disponibile la relata definitiva. <?php endif; ?><?php if ( $imp && $imp['sha256'] ) : ?>L'impronta SHA-256 identifica in modo univoco il file pubblicato: si può verificare calcolandola sul file scaricato. <?php endif; ?>Documento generato dal sistema di gestione dell'Albo Pretorio on line il <?php echo esc_html( self::fmt( $oggi ) ); ?>.</div>
</body></html>
		<?php
		exit;
	}

	public static function avviso_url( $tid, $num ) {
		return add_query_arg( array( 'pa_avviso' => 1, 't' => $tid, 'n' => rawurlencode( $num ) ), home_url( '/' ) );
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
		echo '<div class="wrap"><h1>Relate di pubblicazione</h1><p>Elenco degli atti pubblicati all\'Albo Pretorio. L\'<strong>avviso di pubblicazione</strong> si può stampare in qualsiasi momento; la <strong>relata</strong> è disponibile dal primo giorno di pubblicazione (definitiva al termine del periodo). Gli atti con date da verificare vanno prima corretti nella tabella.</p>';
		foreach ( self::tabelle() as $tid ) {
			$t = TablePress::$model_table->load( intval( $tid ), true, false );
			if ( is_wp_error( $t ) ) { continue; }
			self::usa( $t['data'][0] ?? array() );
			$pid = self::post_della_tabella( $tid );
			echo '<h2>' . esc_html( $t['name'] ) . '</h2>' . ( $pid ? '<p>Pagina <a href="' . esc_url( get_permalink( $pid ) ) . '" target="_blank">' . esc_html( get_the_title( $pid ) ) . '</a> – visite: <strong>' . number_format_i18n( self::conta_visite( $pid ) ) . '</strong></p>' : '' ) . '<table class="widefat striped"><thead><tr><th style="width:90px">Numero</th><th>Oggetto</th><th style="width:210px">Pubblicazione</th><th style="width:170px">Stato</th><th style="width:90px">Download</th><th style="width:250px">Documenti</th></tr></thead><tbody>';
			foreach ( $t['data'] as $i => $row ) {
				if ( 0 === $i ) { continue; }
				$num = trim( wp_strip_all_tags( $row[ self::$c['num'] ] ) );
				$p   = self::periodo( $row );
				$per = $p ? 'dal ' . self::fmt( $p['start'] ) . ' al ' . self::fmt( $p['end'] ) . ( $p['proroga'] ? ' (prorogato di ' . $p['proroga'] . ' gg)' : '' ) : '—';
				$st  = ! $p ? 'Data di pubblicazione mancante' : array( 'corso' => 'In pubblicazione', 'futuro' => 'Programmato', 'verifica' => 'Date da verificare', 'concluso' => 'Conclusa', 'annullato' => 'Annullato' )[ $p['stato'] ];
				$btn = '—';
				if ( $p && ! $p['anomalia'] ) {
					$btn = '<a class="button button-small" target="_blank" href="' . esc_url( self::avviso_url( $tid, $num ) ) . '">Avviso</a> ';
					if ( in_array( $p['stato'], array( 'concluso', 'annullato' ), true ) ) { $btn .= '<a class="button button-small button-primary" target="_blank" href="' . esc_url( self::relata_url( $tid, $num ) ) . '">Relata</a>'; }
					if ( 'corso' === $p['stato'] ) { $btn .= '<a class="button button-small" target="_blank" href="' . esc_url( self::relata_url( $tid, $num ) ) . '" title="Relata con il periodo di pubblicazione previsto">Relata (periodo previsto)</a>'; }
				}
				echo '<tr><td>' . esc_html( $num ) . '</td><td>' . esc_html( wp_strip_all_tags( $row[ self::$c['ogg'] ] ) ) . '</td><td>' . esc_html( $per ) . '</td><td>' . esc_html( $st ) . '</td><td>' . number_format_i18n( self::conta_download( $tid, $num ) ) . '</td><td>' . $btn . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	/* ---------- Nuovo atto: caricamento del file e pubblicazione programmata ---------- */

	/** Tipi di file ammessi per gli allegati dell'Albo. */
	public static function mime_albo() {
		return array( 'pdf' => 'application/pdf', 'p7m' => 'application/pkcs7-mime' );
	}

	public static function page_nuovo() {
		if ( ! current_user_can( 'upload_files' ) ) { return; }
		$uid  = get_current_user_id();
		$esito = get_transient( 'pa_albo_nuovo_' . $uid );
		if ( $esito ) { delete_transient( 'pa_albo_nuovo_' . $uid ); }
		$v = wp_parse_args( $esito['valori'] ?? array(), array( 'tabella' => '', 'numero' => '', 'data_atto' => '', 'pubblicazione' => self::oggi()->format( 'Y-m-d' ), 'giorni' => '', 'oggetto' => '' ) );
		$tabelle = array();
		if ( class_exists( 'TablePress' ) ) {
			foreach ( self::tabelle() as $tid ) {
				$t = TablePress::$model_table->load( intval( $tid ), false, false );
				if ( ! is_wp_error( $t ) ) { $tabelle[ $tid ] = $t['name']; }
			}
		}
		$s = self::settings();
		?>
		<div class="wrap"><h1>Nuovo atto</h1>
		<p>Carica il documento e scegli la <strong>data di pubblicazione</strong>. Se è una data futura l'atto resta <strong>nascosto al pubblico</strong> e compare da solo all'Albo quel giorno: puoi preparare gli atti prima di un'assenza. La data di ritiro viene calcolata come sempre (<?php echo intval( $s['giorni'] ); ?> giorni o secondo le regole per tipologia).</p>
		<?php if ( $esito ) : ?>
			<div class="notice notice-<?php echo 'ok' === $esito['tipo'] ? 'success' : 'error'; ?>"><p><?php echo wp_kses_post( $esito['msg'] ); ?></p></div>
		<?php endif; ?>
		<?php if ( ! $tabelle ) : ?>
			<div class="notice notice-warning"><p>Nessuna tabella dell'Albo configurata: indica gli ID in <a href="<?php echo esc_url( admin_url( 'admin.php?page=pa-albo' ) ); ?>">Albo Pretorio › Impostazioni</a>.</p></div>
		<?php else : ?>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" enctype="multipart/form-data">
			<input type="hidden" name="action" value="pa_albo_nuovo">
			<?php wp_nonce_field( 'pa_albo_nuovo' ); ?>
			<table class="form-table">
				<tr><th><label for="na-t">Tabella dell'Albo</label></th><td><select id="na-t" name="tabella"><?php foreach ( $tabelle as $tid => $nome ) : ?><option value="<?php echo esc_attr( $tid ); ?>" <?php selected( (string) $v['tabella'], (string) $tid ); ?>><?php echo esc_html( $nome . ' (ID ' . $tid . ')' ); ?></option><?php endforeach; ?></select></td></tr>
				<tr><th><label for="na-n">Numero dell'atto</label></th><td><input id="na-n" name="numero" required class="regular-text" value="<?php echo esc_attr( $v['numero'] ); ?>" placeholder="es. 12-2027"></td></tr>
				<tr><th><label for="na-d">Data dell'atto</label></th><td><input id="na-d" type="date" name="data_atto" value="<?php echo esc_attr( $v['data_atto'] ); ?>"></td></tr>
				<tr><th><label for="na-o">Oggetto</label></th><td><textarea id="na-o" name="oggetto" required rows="3" class="large-text"><?php echo esc_textarea( $v['oggetto'] ); ?></textarea></td></tr>
				<tr><th><label for="na-p">Data di pubblicazione</label></th><td><input id="na-p" type="date" name="pubblicazione" required value="<?php echo esc_attr( $v['pubblicazione'] ); ?>"><p class="description">Oggi per pubblicare subito; una data futura per <strong>programmare</strong> la pubblicazione.</p></td></tr>
				<tr><th><label for="na-g">Giorni di pubblicazione</label></th><td><input id="na-g" type="number" min="1" max="999" name="giorni" value="<?php echo esc_attr( $v['giorni'] ); ?>" style="width:90px"> <span class="description">Lascia vuoto per il calcolo automatico (<?php echo intval( $s['giorni'] ); ?> giorni o secondo le regole per tipologia).</span></td></tr>
				<tr><th><label for="na-f">Documento</label></th><td><input id="na-f" type="file" name="allegato" accept=".pdf,.p7m" required><p class="description">PDF oppure PDF firmato digitalmente (.p7m). Il file viene salvato in Media e la sua impronta SHA-256 viene registrata.</p></td></tr>
			</table>
			<?php submit_button( 'Carica e inserisci nell\'Albo' ); ?>
		</form>
		<?php endif; ?>
		<?php self::elenco_programmati(); ?>
		</div>
		<?php
	}

	/** Atti con pubblicazione futura, per controllare cosa è in programma. */
	public static function elenco_programmati() {
		if ( ! class_exists( 'TablePress' ) ) { return; }
		$righe = array();
		foreach ( self::tabelle() as $tid ) {
			$t = TablePress::$model_table->load( intval( $tid ), true, false );
			if ( is_wp_error( $t ) ) { continue; }
			self::usa( $t['data'][0] ?? array() );
			foreach ( $t['data'] as $i => $row ) {
				if ( 0 === $i ) { continue; }
				$p = self::periodo( $row );
				if ( $p && 'futuro' === $p['stato'] ) {
					$num = trim( wp_strip_all_tags( $row[ self::$c['num'] ] ) );
					$righe[] = array( $p['start'], $t['name'], $num, wp_strip_all_tags( $row[ self::$c['ogg'] ] ), 'dal ' . self::fmt( $p['start'] ) . ' al ' . self::fmt( $p['end'] ), self::avviso_url( $tid, $num ) );
				}
			}
		}
		echo '<h2>Atti programmati</h2>';
		if ( ! $righe ) { echo '<p>Nessun atto in attesa di pubblicazione.</p>'; return; }
		usort( $righe, function ( $a, $b ) { return $a[0] <=> $b[0]; } );
		echo '<p>Questi atti non sono ancora visibili al pubblico: compariranno all\'Albo il primo giorno di pubblicazione.</p>';
		echo '<table class="widefat striped"><thead><tr><th>Tabella</th><th>Numero</th><th>Oggetto</th><th>Pubblicazione</th><th>Avviso</th></tr></thead><tbody>';
		foreach ( $righe as $r ) {
			echo '<tr><td>' . esc_html( $r[1] ) . '</td><td>' . esc_html( $r[2] ) . '</td><td>' . esc_html( $r[3] ) . '</td><td>' . esc_html( $r[4] ) . '</td><td><a class="button button-small" target="_blank" href="' . esc_url( $r[5] ) . '">Avviso</a></td></tr>';
		}
		echo '</tbody></table>';
	}

	/** Salva il nuovo atto: carica il file in Media e aggiunge la riga in cima alla tabella. */
	public static function salva_nuovo() {
		if ( ! current_user_can( 'upload_files' ) || ! check_admin_referer( 'pa_albo_nuovo' ) ) { wp_die( 'Operazione non consentita.' ); }
		$uid    = get_current_user_id();
		$valori = array(
			'tabella'       => preg_replace( '/[^0-9]/', '', (string) wp_unslash( $_POST['tabella'] ?? '' ) ),
			'numero'        => sanitize_text_field( wp_unslash( $_POST['numero'] ?? '' ) ),
			'data_atto'     => sanitize_text_field( wp_unslash( $_POST['data_atto'] ?? '' ) ),
			'pubblicazione' => sanitize_text_field( wp_unslash( $_POST['pubblicazione'] ?? '' ) ),
			'giorni'        => preg_replace( '/[^0-9]/', '', (string) wp_unslash( $_POST['giorni'] ?? '' ) ),
			'oggetto'       => sanitize_textarea_field( wp_unslash( $_POST['oggetto'] ?? '' ) ),
		);
		$torna = function ( $tipo, $msg, $valori ) use ( $uid ) {
			set_transient( 'pa_albo_nuovo_' . $uid, array( 'tipo' => $tipo, 'msg' => $msg, 'valori' => $valori ), 300 );
			wp_safe_redirect( admin_url( 'admin.php?page=pa-albo-nuovo' ) );
			exit;
		};
		$ymd = function ( $x ) { $d = DateTimeImmutable::createFromFormat( '!Y-m-d', $x, self::tz() ); return $d ?: null; };
		$pub = $ymd( $valori['pubblicazione'] );
		$del = $valori['data_atto'] ? $ymd( $valori['data_atto'] ) : null;
		if ( ! self::is_albo( $valori['tabella'] ) || ! class_exists( 'TablePress' ) ) { $torna( 'errore', 'Scegli una tabella dell\'Albo.', $valori ); }
		if ( '' === $valori['numero'] || '' === trim( $valori['oggetto'] ) || ! $pub ) { $torna( 'errore', 'Compila numero, oggetto e data di pubblicazione.', $valori ); }
		if ( self::trova( $valori['tabella'], $valori['numero'] ) ) { $torna( 'errore', 'Nella tabella c\'è già un atto con il numero <strong>' . esc_html( $valori['numero'] ) . '</strong>.', $valori ); }
		if ( empty( $_FILES['allegato']['name'] ) ) { $torna( 'errore', 'Scegli il documento da caricare.', $valori ); }
		$ext = strtolower( pathinfo( (string) $_FILES['allegato']['name'], PATHINFO_EXTENSION ) );
		if ( ! isset( self::mime_albo()[ $ext ] ) ) { $torna( 'errore', 'Il documento deve essere un file PDF o .p7m.', $valori ); }

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$mimes = function ( $m ) { return array_merge( $m, self::mime_albo() ); };
		// I file firmati .p7m spesso non hanno un tipo riconoscibile: si accettano in base all'estensione.
		$p7m = function ( $data, $file, $filename ) {
			if ( 'p7m' === strtolower( pathinfo( (string) $filename, PATHINFO_EXTENSION ) ) ) {
				return array( 'ext' => 'p7m', 'type' => 'application/pkcs7-mime', 'proper_filename' => false );
			}
			return $data;
		};
		add_filter( 'upload_mimes', $mimes );
		add_filter( 'wp_check_filetype_and_ext', $p7m, 10, 3 );
		$att_id = media_handle_upload( 'allegato', 0, array( 'post_title' => 'Albo – atto n. ' . $valori['numero'] ), array( 'test_form' => false, 'mimes' => self::mime_albo() ) );
		remove_filter( 'upload_mimes', $mimes );
		remove_filter( 'wp_check_filetype_and_ext', $p7m, 10 );
		if ( is_wp_error( $att_id ) ) { $torna( 'errore', 'Caricamento non riuscito: ' . esc_html( $att_id->get_error_message() ), $valori ); }
		$url = wp_get_attachment_url( $att_id );

		$t = TablePress::$model_table->load( intval( $valori['tabella'] ), true, true );
		if ( is_wp_error( $t ) ) { $torna( 'errore', 'Tabella non trovata.', $valori ); }
		$c   = self::usa( $t['data'][0] ?? array() );
		$n   = count( $t['data'][0] );
		$riga = array_fill( 0, $n, '' );
		$riga[ $c['num'] ]   = $valori['numero'];
		if ( $c['delib'] < $n ) { $riga[ $c['delib'] ] = $del ? self::fmt( $del ) : ''; }
		$riga[ $c['start'] ] = self::fmt( $pub );
		$riga[ $c['end'] ]   = $valori['giorni'] ? $valori['giorni'] : ''; // vuota o numero di giorni: la data la scrive il plugin
		$riga[ $c['ogg'] ]   = $valori['oggetto'];
		$riga[ $n - 1 ]      = '<a href="' . esc_url( $url ) . '">' . ( 'p7m' === $ext ? 'P7M' : 'PDF' ) . '</a>';
		array_splice( $t['data'], 1, 0, array( $riga ) );
		array_splice( $t['visibility']['rows'], 1, 0, array( 1 ) );
		$saved = TablePress::$model_table->save( $t ); // al salvataggio si calcolano data di ritiro e impronta
		if ( is_wp_error( $saved ) ) { $torna( 'errore', 'Salvataggio della tabella non riuscito.', $valori ); }

		$row = self::trova( $valori['tabella'], $valori['numero'] );
		$p   = $row ? self::periodo( $row ) : null;
		$quando = $p ? 'dal <strong>' . esc_html( self::fmt( $p['start'] ) ) . '</strong> al <strong>' . esc_html( self::fmt( $p['end'] ) ) . '</strong>' : '';
		$msg = 'Atto <strong>' . esc_html( $valori['numero'] ) . '</strong> inserito. Pubblicazione ' . $quando . '. '
			. ( $p && 'futuro' === $p['stato'] ? '<strong>Programmato:</strong> resterà nascosto al pubblico fino al ' . esc_html( self::fmt( $p['start'] ) ) . '. ' : '' )
			. '<a href="' . esc_url( self::avviso_url( $valori['tabella'], $valori['numero'] ) ) . '" target="_blank">Stampa l\'avviso</a>.';
		// Per inserire l'atto successivo restano tabella, data e giorni.
		$torna( 'ok', $msg, array( 'tabella' => $valori['tabella'], 'pubblicazione' => $valori['pubblicazione'], 'giorni' => $valori['giorni'] ) );
	}

	/* ---------- Impostazioni ---------- */

	public static function menu() {
		add_menu_page( 'Albo Pretorio', 'Albo Pretorio', 'edit_posts', 'pa-albo-relate', array( __CLASS__, 'page_relate' ), 'dashicons-clipboard', 26 );
		add_submenu_page( 'pa-albo-relate', 'Relate di pubblicazione', 'Relate di pubblicazione', 'edit_posts', 'pa-albo-relate', array( __CLASS__, 'page_relate' ) );
		add_submenu_page( 'pa-albo-relate', 'Nuovo atto', 'Nuovo atto', 'upload_files', 'pa-albo-nuovo', array( __CLASS__, 'page_nuovo' ) );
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
				'interruzioni'  => sanitize_textarea_field( $v['interruzioni'] ?? '' ),
				'programmati'   => empty( $v['programmati'] ) ? 0 : 1,
				'fonte_ora'     => self::url_fonte( $v['fonte_ora'] ?? '', self::FONTE_ORA ),
				'fonte_ora_riserva' => self::url_fonte( $v['fonte_ora_riserva'] ?? '', '' ),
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
			<tr><th><label for="it">Interruzioni del servizio di pubblicazione</label></th><td><textarea id="it" rows="3" cols="60" name="<?php echo self::OPT; ?>[interruzioni]"><?php echo esc_textarea( $s['interruzioni'] ); ?></textarea><p class="description">Giorni in cui l'Albo on line non è stato consultabile, uno per riga: <code>gg/mm/aaaa</code> oppure <code>gg/mm/aaaa - gg/mm/aaaa</code>, con una nota facoltativa dopo <code>=</code>. Es. <code>03/02/2027 - 04/02/2027 = guasto del server</code>. Gli atti pubblicati in quei giorni vengono <strong>prorogati</strong> di altrettanti giorni e la proroga è indicata nella relata.</p></td></tr>
			<tr><th><label for="q">Qualifica del firmatario</label></th><td><input id="q" name="<?php echo self::OPT; ?>[qualifica]" value="<?php echo esc_attr( $s['qualifica'] ); ?>" class="regular-text"></td></tr>
			<tr><th><label for="r">Nome del Responsabile della pubblicazione</label></th><td><input id="r" name="<?php echo self::OPT; ?>[responsabile]" value="<?php echo esc_attr( $s['responsabile'] ); ?>" class="regular-text"></td></tr>
			<tr><th><label for="l">Luogo</label></th><td><input id="l" name="<?php echo self::OPT; ?>[luogo]" value="<?php echo esc_attr( $s['luogo'] ); ?>"></td></tr>
			<tr><th><label for="ta">Tipo di atto nella relata</label></th><td><input id="ta" name="<?php echo self::OPT; ?>[tipo_atto]" value="<?php echo esc_attr( $s['tipo_atto'] ); ?>" class="regular-text"><p class="description">Es. <code>Deliberazione del Commissario Straordinario</code>, <code>Determinazione</code>, <code>Deliberazione del Consiglio di Amministrazione</code>. Nella relata diventa "… n. 12-2027".</p></td></tr>
			<tr><th><label for="in">Dati dell'Ente nell'intestazione della relata</label></th><td><input id="in" name="<?php echo self::OPT; ?>[intestazione]" value="<?php echo esc_attr( $s['intestazione'] ); ?>" class="large-text"><p class="description">Indirizzo, C.F., PEC su una riga. Se vuoto si usano i dati del tema ItaliaWP3 (Dettagli), se presenti.</p></td></tr>
			<tr><th>Atti programmati</th><td><label><input type="checkbox" name="<?php echo self::OPT; ?>[programmati]" value="1" <?php checked( $s['programmati'] ); ?>> Mostra al pubblico gli atti programmati, con la data di inizio e <strong>senza allegato</strong></label><p class="description">Se non è spuntato (consigliato), un atto con data di pubblicazione futura resta nascosto al pubblico e compare da solo il giorno di inizio. Chi accede al pannello lo vede comunque nella tabella, segnato come "Programmato".</p></td></tr>
			<tr><th><label for="fo">Sito di riferimento per l'ora</label></th><td><input id="fo" type="url" class="regular-text" name="<?php echo self::OPT; ?>[fonte_ora]" value="<?php echo esc_attr( $s['fonte_ora'] ); ?>" placeholder="<?php echo esc_attr( self::FONTE_ORA ); ?>"><p class="description">Sito da cui l'Albo legge ogni ora la data e l'ora esatta per correggere l'orologio del server. Predefinito: <code><?php echo esc_html( self::FONTE_ORA ); ?></code> (INRIM, che realizza l'ora legale italiana). Se lasci vuoto si usa l'INRIM. Serve l'indirizzo di un <strong>sito web</strong> (https://…), non di un server NTP.</p></td></tr>
			<tr><th><label for="fr">Sito di riserva per l'ora</label></th><td><input id="fr" type="url" class="regular-text" name="<?php echo self::OPT; ?>[fonte_ora_riserva]" value="<?php echo esc_attr( $s['fonte_ora_riserva'] ); ?>" placeholder="https://"><p class="description">Usato solo se il sito di riferimento non risponde. Predefinito: <code><?php echo esc_html( self::FONTE_ORA_RISERVA ); ?></code>. Va bene qualsiasi sito <strong>https</strong> affidabile e sempre raggiungibile; lascia vuoto per non usare una riserva.</p></td></tr>
			<tr><th>Contatore visite</th><td><label><input type="checkbox" name="<?php echo self::OPT; ?>[visite]" value="1" <?php checked( $s['visite'] ); ?>> Mostra "Visite: N" in fondo ad articoli e schede di Amministrazione Trasparente</label></td></tr>
			<tr><th><label for="rd">Vecchi indirizzi dell'Albo</label></th><td><textarea id="rd" rows="3" cols="60" name="<?php echo self::OPT; ?>[redirect]"><?php echo esc_textarea( $s['redirect'] ); ?></textarea><p class="description">Una riga per indirizzo, nella forma <code>/vecchio-indirizzo/ = /nuovo-indirizzo/</code>: chi apre il vecchio indirizzo viene portato su quello nuovo.</p></td></tr>
		</table><?php submit_button(); ?></form>
		<h2>Come funziona</h2>
		<ul style="list-style:disc;margin-left:20px">
			<li>Nella tabella basta inserire la <strong>data di pubblicazione</strong> e lasciare vuota la <strong>data di ritiro</strong>: viene calcolata da sola in base alla tipologia dell'atto (regole qui sopra; <?php echo intval( $s['giorni'] ); ?> giorni consecutivi negli altri casi, giorno di inizio compreso).</li>
			<li>Al <strong>salvataggio della tabella</strong> la data di ritiro viene scritta automaticamente nella cella. Per una durata diversa basta scrivere nella cella il numero di giorni (es. <code>30</code> oppure <code>45 gg</code>): al salvataggio diventa la data corrispondente.</li>
			<li>Se la data di ritiro è già scritta per esteso, vale quella (dato storico) e non viene modificata.</li>
			<li>Nel sito pubblico la tabella mostra la colonna "Stato"; al termine del periodo l'allegato non è più scaricabile e resta solo l'oggetto dell'atto.</li>
			<li>Le relate e gli avvisi di pubblicazione si stampano dal menu <strong>Albo Pretorio › Relate di pubblicazione</strong>, visibile solo a chi accede al pannello. Nella relata compare l'<strong>impronta SHA-256</strong> del documento pubblicato, registrata al salvataggio della tabella.</li>
			<li><strong>Annullamento</strong>: aggiungi alla tabella una colonna con titolo <code>ANNULLAMENTO</code> (prima della colonna dell'allegato) e scrivi nella cella dell'atto il motivo. Al salvataggio viene aggiunta la data; l'atto compare come "Atto annullato" e l'allegato non è più scaricabile.</li>
			<li><strong>Albo corrente e storico</strong>: nello shortcode aggiungi <code>mostra="corso"</code> per i soli atti in pubblicazione o <code>mostra="storico"</code> per quelli conclusi o annullati.</li>
		</ul>
		<?php self::box_orologio(); ?>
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
					$righe[] = array( $tid, $row[0], 'dal ' . self::fmt( $p['start'] ) . ' al ' . self::fmt( $p['base_end'] ) . ( $p['base_end'] < $p['start'] ? ' – il ritiro è precedente alla pubblicazione' : ' = ' . $p['effettivi'] . ' giorni, meno dei ' . $p['giorni'] . ' previsti' ), 'ritiro minimo: ' . self::fmt( $p['calc_end'] ) );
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
register_deactivation_hook( __FILE__, function () { wp_clear_scheduled_hook( 'pa_albo_verifica_orologio' ); } );

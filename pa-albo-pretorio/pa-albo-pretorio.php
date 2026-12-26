<?php
/**
 * Plugin Name: PA – Albo Pretorio on line
 * Description: Albo Pretorio per enti pubblici su tabelle TablePress: data di ritiro calcolata, pubblicazione programmata, proroga per interruzione del servizio, annullamento, numero di registro automatico, atti bloccati dopo la pubblicazione, documenti accessibili solo nel periodo di pubblicazione, impronta SHA-256, registro delle operazioni, relata e avviso stampabili, albo corrente e storico, contatori. Shortcode: [albo_pretorio tabella="ID" titolo="Albo Pretorio 2027" mostra="tutti|corso|storico"].
 * Version: 3.1.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: Gaetano D'Andrea
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Requires Plugins: tablepress
 * Text Domain: pa-albo
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

require_once __DIR__ . '/includes/archivio.php';
require_once __DIR__ . '/includes/sincronia.php';
require_once __DIR__ . '/includes/file.php';
require_once __DIR__ . '/includes/relata.php';
require_once __DIR__ . '/includes/gestione.php';
require_once __DIR__ . '/includes/nuovo.php';

final class PA_Albo_Pretorio {

	const VERSIONE = '3.1.0';
	const OPT      = 'pa_albo_settings';
	const OPT_DL   = 'pa_albo_download'; // contatori fino alla 2.4, letti solo all'importazione

	public static $stili = array();
	public static $c = array( 'num' => 0, 'delib' => 1, 'start' => 2, 'end' => 3, 'ogg' => 4, 'ann' => null );

	/** Quali atti mostra lo shortcode in corso: tutti, corso (albo corrente) o storico. */
	public static $mostra = 'tutti';

	public static function init() {
		add_action( 'plugins_loaded', array( 'PA_Albo_Archivio', 'installa' ) );
		add_filter( 'user_has_cap', array( __CLASS__, 'permessi' ), 10, 4 );
		add_filter( 'tablepress_table_render_options', array( __CLASS__, 'render_options' ), 10, 2 );
		add_filter( 'tablepress_table_render_data', array( __CLASS__, 'render_data' ), 10, 3 );
		add_action( 'admin_init', array( __CLASS__, 'importa_da_ipab' ) );
		add_action( 'wp_head', array( __CLASS__, 'css' ) );
		add_action( 'rest_api_init', array( __CLASS__, 'rest' ) );
		add_action( 'wp_footer', array( __CLASS__, 'beacon' ) );
		add_action( 'wp_footer', array( __CLASS__, 'stili_tabelle' ), 5 );
		add_filter( 'the_content', array( __CLASS__, 'mostra_visite' ), 20 );
		add_shortcode( 'albo_pretorio', array( __CLASS__, 'shortcode' ) );
		add_action( 'template_redirect', array( __CLASS__, 'vecchi_indirizzi' ), 0 );
		add_action( 'init', array( __CLASS__, 'programma' ) );
		add_action( 'pa_albo_verifica_orologio', array( __CLASS__, 'verifica_orologio' ) );
		add_action( 'update_option_' . self::OPT, array( __CLASS__, 'dopo_salvataggio' ), 10, 2 );
		PA_Albo_Sincronia::init();
		PA_Albo_File::init();
		PA_Albo_Relata::init();
		PA_Albo_Gestione::init();
		PA_Albo_Nuovo::init();
		register_activation_hook( __FILE__, array( __CLASS__, 'accendi' ) );
		register_deactivation_hook( __FILE__, array( __CLASS__, 'spegni' ) );
	}

	public static function accendi() {
		PA_Albo_Archivio::installa();
		delete_option( 'pa_albo_giorno' ); // alla prima visita riallinea tabelle e regole
	}

	public static function programma() {
		if ( ! wp_next_scheduled( 'pa_albo_ogni_ora' ) ) { wp_schedule_event( time() + 60, 'hourly', 'pa_albo_ogni_ora' ); }
		if ( ! wp_next_scheduled( 'pa_albo_verifica_orologio' ) ) { wp_schedule_event( time() + 60, 'hourly', 'pa_albo_verifica_orologio' ); }
	}

	public static function spegni() {
		wp_clear_scheduled_hook( 'pa_albo_ogni_ora' );
		wp_clear_scheduled_hook( 'pa_albo_verifica_orologio' );
		PA_Albo_File::regole_da_spento();
	}

	/* ---------- Permessi ---------- */

	/**
	 * pa_albo_operatore: inserisce gli atti, stampa le relate, consulta il registro.
	 * pa_albo_responsabile: in più annulla, sblocca e conferma le date.
	 * Finché nelle impostazioni non è scelto nessuno: operatori = chi può modificare le tabelle, responsabili = amministratori.
	 */
	public static function permessi( $caps, $richieste, $args, $user ) {
		$s     = self::settings();
		$admin = ! empty( $caps['manage_options'] );
		$resp  = $admin || in_array( (int) $user->ID, $s['responsabili'], true );
		$oper  = $resp || ( $s['operatori'] ? in_array( (int) $user->ID, $s['operatori'], true ) : ! empty( $caps['tablepress_edit_tables'] ) );
		if ( $resp ) { $caps['pa_albo_responsabile'] = true; }
		if ( $oper ) { $caps['pa_albo_operatore'] = true; }
		return $caps;
	}

	public static function puo( $ruolo, $user_id = null ) {
		return null === $user_id ? current_user_can( 'pa_albo_' . $ruolo ) : user_can( $user_id, 'pa_albo_' . $ruolo );
	}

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

	/* ---------- Colonne ---------- */

	private static function riconosci( $header ) {
		$h = array_map( function ( $x ) { return mb_strtolower( trim( wp_strip_all_tags( (string) $x ) ) ); }, (array) $header );
		$c = array();
		foreach ( $h as $i => $t ) {
			if ( ! isset( $c['ann'] ) && preg_match( '/annull/u', $t ) ) { $c['ann'] = $i; continue; }
			if ( ! isset( $c['end'] ) && preg_match( '/ritiro|scadenza|defissione|fine pubbl/u', $t ) ) { $c['end'] = $i; continue; }
			if ( ! isset( $c['start'] ) && preg_match( '/pubb?licaz|affissione|inizio/u', $t ) ) { $c['start'] = $i; continue; }
			if ( ! isset( $c['ogg'] ) && preg_match( '/oggetto|titolo|descrizione/u', $t ) ) { $c['ogg'] = $i; continue; }
			if ( ! isset( $c['num'] ) && preg_match( '/^(n\b|n\.|n°|nr|num|numero|registro)/u', $t ) ) { $c['num'] = $i; continue; }
		}
		foreach ( $h as $i => $t ) {
			if ( ! isset( $c['delib'] ) && ! in_array( $i, $c, true ) && preg_match( '/data|del\b|adozione/u', $t ) ) { $c['delib'] = $i; }
		}
		return $c;
	}

	/**
	 * Riconosce le colonne dai titoli: numero, data dell'atto, data di pubblicazione, data di ritiro, oggetto.
	 * Così le tabelle possono avere le colonne in qualsiasi ordine. L'allegato è sempre l'ultima colonna.
	 * Se una colonna non si riconosce vale la posizione abituale, ma solo se non è già occupata da un'altra.
	 */
	public static function usa( $header ) {
		$c = self::riconosci( $header );
		foreach ( array( 'num' => 0, 'delib' => 1, 'start' => 2, 'end' => 3, 'ogg' => 4 ) as $k => $i ) {
			if ( ! isset( $c[ $k ] ) ) { $c[ $k ] = ( in_array( $i, $c, true ) || $i >= count( (array) $header ) - 1 ) ? null : $i; }
		}
		if ( ! isset( $c['ann'] ) ) { $c['ann'] = null; } // facoltativa
		self::$c = $c;
		return $c;
	}

	public static function colonne_mancanti( $header ) {
		$nomi = array( 'num' => 'Numero', 'start' => 'Pubblicazione', 'end' => 'Ritiro', 'ogg' => 'Oggetto' );
		return array_values( array_diff_key( $nomi, self::riconosci( $header ) ) );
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

	/* ---------- Contatori (solo conteggi: niente cookie né IP) ---------- */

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

	public static function download_vecchi( $tid, $num ) {
		$all = (array) get_option( self::OPT_DL, array() );
		return (int) ( $all[ (int) $tid . '|' . $num ] ?? 0 );
	}

	/* ---------- Impostazioni ---------- */

	public static function settings() {
		$s = wp_parse_args( get_option( self::OPT, array() ), array(
			'tabelle'       => '',
			'giorni'        => 15,
			'regole'        => 'conto consuntivo = 30',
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
			'nascondi'      => 0,
			'reg_inizio'    => 1,
			'reg_anno'      => 0,
			'operatori'     => array(),
			'responsabili'  => array(),
		) );
		foreach ( array( 'operatori', 'responsabili' ) as $k ) { $s[ $k ] = array_map( 'intval', (array) $s[ $k ] ); }
		return $s;
	}

	public static function tabelle() {
		return array_values( array_filter( array_map( 'trim', explode( ',', (string) self::settings()['tabelle'] ) ) ) );
	}

	public static function is_albo( $id ) { return in_array( (string) $id, self::tabelle(), true ); }

	/* ---------- Date ---------- */

	public static function parse_date( $s ) {
		$s = trim( wp_strip_all_tags( (string) $s ) );
		if ( preg_match( '#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{2,4})$#', $s, $m ) ) {
			if ( ! checkdate( intval( $m[2] ), intval( $m[1] ), strlen( $m[3] ) === 2 ? 2000 + intval( $m[3] ) : intval( $m[3] ) ) ) { return null; }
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

	/** Data di ritiro da scrivere nella cella, o null se la cella va lasciata com'è. */
	public static function ritiro( $start, $cella, $oggetto ) {
		$d = self::parse_date( $start );
		if ( ! $d ) { return null; }
		$cella = trim( wp_strip_all_tags( (string) $cella ) );
		if ( '' === $cella ) { $giorni = self::durata( $oggetto ); }
		elseif ( preg_match( '/^(\d{1,3})\s*(gg|giorni)?\.?$/i', $cella, $m ) ) { $giorni = max( 1, intval( $m[1] ) ); }
		else { return null; }
		return self::fmt( $d->modify( '+' . ( $giorni - 1 ) . ' days' ) );
	}

	/** Legge "gg/mm/aaaa – motivo". @return array|null */
	public static function leggi_annullamento( $testo ) {
		$testo = PA_Albo_Sincronia::testo( $testo );
		if ( '' === $testo ) { return null; }
		$data = null; $motivo = $testo;
		if ( preg_match( '#^(\d{1,2}[/.\-]\d{1,2}[/.\-]\d{2,4})\s*[-–:,]?\s*(.*)$#su', $testo, $m ) && self::parse_date( $m[1] ) ) {
			$data   = self::parse_date( $m[1] );
			$motivo = trim( $m[2] );
		}
		return array( 'data' => $data, 'motivo' => $motivo );
	}

	/**
	 * Calcola il periodo di un atto: fine = inizio + (giorni - 1), cioè N giorni consecutivi, inizio compreso.
	 * Se è già indicata una data di ritiro vale quella. I giorni di interruzione del servizio che cadono
	 * nel periodo lo prorogano di altrettanti giorni.
	 */
	public static function periodo( $inizio, $fine, $oggetto, $giorni = 0 ) {
		$start = self::parse_date( $inizio );
		if ( ! $start ) { return null; }
		$giorni    = $giorni ? (int) $giorni : self::durata( $oggetto );
		$calc_end  = $start->modify( '+' . ( $giorni - 1 ) . ' days' );
		$stored    = self::parse_date( $fine );
		$base_end  = $stored ?: $calc_end;
		$effettivi = $base_end >= $start ? intval( $start->diff( $base_end )->days ) + 1 : 0;

		// Proroga: si ripete finché non cade su altre interruzioni.
		$proroga = 0; $usate = array();
		$gi = self::giorni_interruzione();
		if ( $gi && $base_end >= $start ) {
			$a = $start->format( 'Y-m-d' );
			do {
				$prima = $proroga; $proroga = 0; $usate = array();
				$b = $base_end->modify( '+' . $prima . ' days' )->format( 'Y-m-d' );
				foreach ( $gi as $giorno => $i ) { if ( $giorno >= $a && $giorno <= $b ) { $proroga++; $usate[ $i ] = true; } }
			} while ( $proroga !== $prima );
		}
		$end      = $proroga ? $base_end->modify( '+' . $proroga . ' days' ) : $base_end;
		$totali   = $end >= $start ? intval( $start->diff( $end )->days ) + 1 : 0;
		$today    = self::oggi();
		$anomalia = $effettivi < $giorni; // più lungo del minimo è ammesso
		if ( $base_end < $start || ( $anomalia && $today > $end ) ) { $stato = 'verifica'; }
		elseif ( $today < $start ) { $stato = 'futuro'; }
		elseif ( $today <= $end ) { $stato = 'corso'; }
		else { $stato = 'concluso'; }
		$interruzioni = array();
		foreach ( array_keys( $usate ) as $i ) { $interruzioni[] = self::interruzioni()[ $i ]; }
		return compact( 'start', 'end', 'base_end', 'calc_end', 'giorni', 'effettivi', 'totali', 'proroga', 'interruzioni', 'stato', 'anomalia' );
	}

	/**
	 * Periodo di un atto dell'archivio. "tempo" è la posizione nel periodo, "stato" tiene conto anche dell'annullamento.
	 * Per gli atti bloccati vale la durata prevista al momento del blocco, anche se le regole cambiano dopo.
	 */
	public static function periodo_atto( $a ) {
		$p = self::periodo( $a->start, $a->end, $a->ogg, $a->bloccato ? $a->giorni : 0 );
		if ( ! $p ) { return null; }
		$p['tempo'] = $p['stato'];
		$p['annullamento'] = $a->annullato_il ? array( 'data' => self::parse_date( mysql2date( 'd/m/Y', $a->annullato_il ) ), 'motivo' => (string) $a->motivo ) : null;
		if ( $a->annullato_il && 'verifica' !== $p['stato'] ) { $p['stato'] = 'annullato'; }
		return $p;
	}

	/* ---------- Tabella pubblica ---------- */

	public static function render_options( $opts, $table ) {
		if ( self::is_albo( $table['id'] ?? '' ) ) {
			$opts['cache_table_output'] = false;
			if ( ! defined( 'DONOTCACHEPAGE' ) ) { define( 'DONOTCACHEPAGE', true ); } // lo stato cambia a mezzanotte
		}
		return $opts;
	}

	public static function render_data( $table, $orig, $opts ) {
		if ( ! self::is_albo( $table['id'] ?? '' ) || empty( $table['data'] ) ) { return $table; }
		PA_Albo_Sincronia::se_serve( $table['id'] );
		$c       = self::usa( $table['data'][0] );
		$col_all = count( $table['data'][0] ) - 1; // ultima colonna = allegato
		// Larghezze delle colonne in base al loro significato (non alla posizione).
		$sel    = '#tablepress-' . sanitize_html_class( $table['id'] );
		$nowrap = array();
		foreach ( array( 'num', 'delib', 'start', 'end' ) as $k ) { if ( null !== $c[ $k ] ) { $nowrap[] = $sel . ' .column-' . ( $c[ $k ] + 1 ); } }
		$nowrap[] = $sel . ' .column-' . ( $col_all + 1 );
		$nowrap[] = $sel . ' .column-' . ( $col_all + 2 );
		self::$stili[ $table['id'] ] = implode( ',', $nowrap ) . '{white-space:nowrap}' . ( null !== $c['ogg'] ? $sel . ' .column-' . ( $c['ogg'] + 1 ) . '{white-space:normal;width:auto;min-width:260px}' : '' )
			// La colonna dell'annullamento non si mostra: l'annullamento compare nella colonna Stato.
			. ( null !== $c['ann'] ? $sel . ' .column-' . ( $c['ann'] + 1 ) . '{display:none}' : '' );

		list( $abbinati ) = PA_Albo_Sincronia::abbina( PA_Albo_Sincronia::righe( $table['data'] ), PA_Albo_Archivio::atti( $table['id'] ) );
		$s        = self::settings();
		$pannello = self::puo( 'operatore' );
		$tieni    = array();
		foreach ( $table['data'] as $i => $row ) {
			if ( 0 === $i ) { $table['data'][ $i ][] = 'STATO'; $tieni[] = $i; continue; }
			if ( null !== $c['ann'] ) { $table['data'][ $i ][ $c['ann'] ] = ''; }
			$a = $abbinati[ $i ] ?? null;
			$p = $a ? self::periodo_atto( $a ) : null;
			$x = $p ? $p['stato'] : '';
			// Pubblicazione programmata: prima della data di inizio l'atto non è pubblico.
			if ( $p && 'futuro' === $p['tempo'] && ! $pannello && ( 'annullato' === $x || ! $s['programmati'] ) ) { continue; }
			if ( 'corso' === self::$mostra && ! in_array( $x, array( 'corso', 'futuro' ), true ) ) { continue; }
			if ( 'storico' === self::$mostra && ! in_array( $x, array( 'concluso', 'annullato' ), true ) ) { continue; }
			if ( 'tutti' === self::$mostra && $s['nascondi'] && $p && in_array( $p['tempo'], array( 'concluso', 'verifica' ), true ) ) { continue; }
			$tieni[] = $i;
			if ( ! $p ) { // riga vuota, incompleta o non ancora registrata: nessun documento
				$table['data'][ $i ][ $col_all ] = PA_Albo_File::collegamenti( $row[ $col_all ] ) ? self::assente( 'Documento non disponibile' ) : $row[ $col_all ];
				$table['data'][ $i ][] = '';
				continue;
			}
			if ( null !== $c['end'] && ( $p['proroga'] || ! self::parse_date( $row[ $c['end'] ] ) ) ) {
				$table['data'][ $i ][ $c['end'] ] = self::fmt( $p['end'] ) . ( $p['proroga'] && 'annullato' !== $x ? '<br><small class="pa-proroga">prorogato di ' . intval( $p['proroga'] ) . ( 1 === $p['proroga'] ? ' giorno' : ' giorni' ) . '</small>' : '' );
			}
			$num = wp_strip_all_tags( $a->num );
			$reg = $a->registro_num ? '<br><small>Reg. n. ' . (int) $a->registro_num . '/' . (int) $a->registro_anno . '</small>' : '';
			$doc = '';
			switch ( $x ) {
				case 'annullato':
					$stato = '<span class="pa-stato pa-stato-annullato">Atto annullato<br><small>il ' . esc_html( mysql2date( 'd/m/Y', $a->annullato_il ) ) . '</small>' . $reg . '</span>' . ( $a->motivo ? '<small class="pa-motivo">' . esc_html( $a->motivo ) . '</small>' : '' );
					$doc   = self::assente( 'Documento non disponibile: atto annullato' );
					break;
				case 'corso':
					$stato = '<span class="pa-stato pa-stato-corso">In pubblicazione<br><small>fino al ' . esc_html( self::fmt( $p['end'] ) ) . '</small>' . $reg . '</span>';
					$doc   = self::collega( $row[ $col_all ], $a->id, $num );
					break;
				case 'futuro':
					$stato = $pannello
						? '<span class="pa-stato pa-stato-futuro">Programmato<br><small>dal ' . esc_html( self::fmt( $p['start'] ) ) . '</small></span>' . ( $s['programmati'] ? '' : '<small class="pa-motivo pa-solo-te">visibile solo a chi accede al pannello</small>' )
						: '<span class="pa-stato pa-stato-futuro">Dal ' . esc_html( self::fmt( $p['start'] ) ) . '</span>';
					$doc   = $pannello ? self::collega( $row[ $col_all ], $a->id, $num ) : self::assente( 'Documento disponibile dal ' . self::fmt( $p['start'] ) );
					break;
				case 'concluso':
					$stato = '<span class="pa-stato pa-stato-concluso">Pubblicazione conclusa' . $reg . '</span>';
					$doc   = self::assente( 'Periodo di pubblicazione concluso' );
					break;
				default:
					$stato = '<span class="pa-stato pa-stato-verifica">Date da verificare</span>';
					$doc   = self::assente( 'Documento non disponibile' );
			}
			$table['data'][ $i ][ $col_all ] = $doc;
			$table['data'][ $i ][] = $stato;
		}
		$table['data'] = array_values( array_intersect_key( $table['data'], array_flip( $tieni ) ) );
		if ( 1 === count( $table['data'] ) ) { // una riga che lo dice, invece della tabella vuota
			$vuota = array_fill( 0, count( $table['data'][0] ), '' );
			$vuota[ $c['ogg'] ?? 0 ] = 'corso' === self::$mostra ? 'Nessun atto in pubblicazione.' : 'Nessun atto.';
			$table['data'][] = $vuota;
		}
		return $table;
	}

	private static function assente( $testo ) {
		return '<span class="pa-non-disp" title="' . esc_attr( $testo ) . '"><span aria-hidden="true">—</span><span class="pa-solo-lettori">' . esc_html( $testo ) . '</span></span>';
	}

	/** I collegamenti della cella passano dal plugin, che controlla il periodo e conta i download. */
	private static function collega( $cella, $atto_id, $num ) {
		$n = -1;
		$cella = preg_replace_callback( '/href\s*=\s*(["\'])(.*?)\1/i', function () use ( &$n, $atto_id ) { $n++; return 'href="' . esc_url( PA_Albo_File::url( $atto_id, $n ) ) . '"'; }, (string) $cella );
		return preg_replace( '#</a>#i', '<span class="pa-solo-lettori"> (atto n. ' . esc_html( $num ) . ')</span></a>', $cella );
	}

	public static function stili_tabelle() {
		if ( self::$stili ) { echo '<style id="pa-albo-colonne">' . implode( '', self::$stili ) . '</style>'; } // phpcs:ignore WordPress.Security.EscapeOutput -- soli selettori numerici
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
			. '.pa-solo-lettori{position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%);white-space:nowrap}'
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
}

PA_Albo_Pretorio::init();

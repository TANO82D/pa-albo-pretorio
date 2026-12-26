<?php
/**
 * Allegati: impronta SHA-256 e accesso legato al periodo di pubblicazione.
 * I file restano nella Libreria media. Una regola in uploads/.htaccess fa passare dal plugin
 * anche chi usa l'indirizzo diretto, comprese le anteprime che WordPress ricava dai PDF.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class PA_Albo_File {

	const SEGNO = 'PA Albo Pretorio';

	public static function init() {
		add_action( 'wp_loaded', array( __CLASS__, 'servi' ) );
		add_filter( 'pre_delete_attachment', array( __CLASS__, 'non_cancellare' ), 10, 2 );
	}

	/** Collegamenti contenuti in una cella. */
	public static function collegamenti( $cella ) {
		preg_match_all( '/href\s*=\s*(["\'])(.*?)\1/i', (string) $cella, $m );
		return array_map( function ( $u ) { return trim( html_entity_decode( $u, ENT_QUOTES, 'UTF-8' ) ); }, $m[2] );
	}

	/** Percorso relativo alla cartella uploads, o stringa vuota se il file sta altrove. */
	public static function percorso( $url ) {
		$up   = wp_upload_dir( null, false );
		$h    = function ( $u ) { return preg_replace( '/^www\./', '', strtolower( (string) wp_parse_url( $u, PHP_URL_HOST ) ) ); };
		$host = $h( $url );
		if ( '' !== $host && ! in_array( $host, array( $h( $up['baseurl'] ), $h( home_url() ) ), true ) ) { return ''; }
		$base = trailingslashit( (string) wp_parse_url( $up['baseurl'], PHP_URL_PATH ) );
		$p    = rawurldecode( (string) wp_parse_url( $url, PHP_URL_PATH ) );
		if ( 0 !== strpos( $p, $base ) ) { return ''; }
		$rel = substr( $p, strlen( $base ) );
		return ( '' === $rel || validate_file( $rel ) || preg_match( '/[\x00-\x1f]/', $rel ) ) ? '' : $rel;
	}

	public static function disco( $rel ) { $up = wp_upload_dir( null, false ); return trailingslashit( $up['basedir'] ) . $rel; }

	/** Memorizza gli allegati di un atto. Quelli sostituiti restano annotati, così non tornano raggiungibili. */
	public static function registra( $atto_id, $cella, $impronta = true, $gia = null ) {
		global $wpdb;
		$t = PA_Albo_Archivio::t( 'file' );
		$wpdb->update( $t, array( 'attuale' => 0 ), array( 'atto_id' => $atto_id ) );
		foreach ( self::collegamenti( $cella ) as $n => $url ) {
			$rel = self::percorso( $url );
			$wpdb->insert( $t, array(
				'atto_id' => $atto_id, 'posizione' => $n, 'attuale' => 1, 'url' => $url, 'percorso' => $rel,
				'chiave' => '' === $rel ? '' : md5( $rel ),
				// Impronta già registrata dalle versioni 2.5 e 2.6: vale quella del giorno della pubblicazione.
				'impronta' => is_array( $gia ) && ( $gia['url'] ?? '' ) === $url && preg_match( '/^[a-f0-9]{64}$/', $gia['sha256'] ?? '' ) ? $gia['sha256'] : ( $impronta && '' !== $rel && is_file( self::disco( $rel ) ) ? hash_file( 'sha256', self::disco( $rel ) ) : '' ),
			) );
		}
	}

	/** Calcola a piccoli gruppi le impronte degli atti importati. @return int quante ne mancano ancora. */
	public static function completa_impronte( $quante = 60 ) {
		global $wpdb;
		$t      = PA_Albo_Archivio::t( 'file' );
		$limite = microtime( true ) + 8;
		foreach ( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE impronta = '' AND percorso <> '' ORDER BY id LIMIT %d", $quante ) ) as $f ) {
			$h = is_file( self::disco( $f->percorso ) ) ? hash_file( 'sha256', self::disco( $f->percorso ) ) : 'assente';
			$wpdb->update( $t, array( 'impronta' => $h ), array( 'id' => $f->id ) );
			if ( microtime( true ) > $limite ) { break; }
		}
		return (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t WHERE impronta = '' AND percorso <> ''" );
	}

	/** @return string ok | esterno | assente | diverso | da_calcolare */
	public static function controlla( $f ) {
		if ( '' === $f->percorso ) { return 'esterno'; }
		$d = self::disco( $f->percorso );
		if ( ! is_file( $d ) ) { return 'assente'; }
		if ( '' === $f->impronta ) { return 'da_calcolare'; }
		return hash_equals( $f->impronta, hash_file( 'sha256', $d ) ) ? 'ok' : 'diverso';
	}

	public static function elenco_impronte( $atto_id ) {
		$out = array();
		foreach ( PA_Albo_Archivio::file( $atto_id ) as $f ) { $out[] = wp_basename( '' !== $f->percorso ? $f->percorso : $f->url ) . ' SHA-256 ' . ( 64 === strlen( $f->impronta ) ? $f->impronta : 'non disponibile' ); }
		return implode( '; ', $out );
	}

	/** Pagine pubbliche, diverse dall'Albo, che usano lo stesso file (es. Amministrazione Trasparente). */
	public static function usato_altrove( $rel ) {
		global $wpdb;
		$cerca = array_unique( array( $rel, implode( '/', array_map( 'rawurlencode', explode( '/', $rel ) ) ) ) );
		$cond  = array();
		$val   = array();
		foreach ( $cerca as $x ) {
			foreach ( array_unique( array( $x, str_replace( '/', '\\/', $x ) ) ) as $y ) { $cond[] = 'X LIKE %s'; $val[] = '%' . $wpdb->esc_like( '/' . $y ) . '%'; if ( false !== strpos( $y, '\\/' ) ) { $val[ count( $val ) - 1 ] = '%' . $wpdb->esc_like( $y ) . '%'; } }
		}
		$cond    = '(' . implode( ' OR ', $cond ) . ')';
		$escludi = array( 0 );
		$mappa   = json_decode( (string) get_option( 'tablepress_tables', '' ), true );
		foreach ( PA_Albo_Pretorio::tabelle() as $tid ) { if ( ! empty( $mappa['table_post'][ $tid ] ) ) { $escludi[] = (int) $mappa['table_post'][ $tid ]; } }
		$no  = implode( ',', $escludi );
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type NOT IN ('attachment','revision') AND ID NOT IN ($no) AND " . str_replace( 'X LIKE', 'post_content LIKE', $cond ) . ' LIMIT 5', $val ) );
		$ids = array_merge( $ids, $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT m.post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_status = 'publish' AND p.post_type NOT IN ('attachment','revision') AND p.ID NOT IN ($no) AND " . str_replace( 'X LIKE', 'm.meta_value LIKE', $cond ) . ' LIMIT 5', $val ) ) );
		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}

	/** Durante la pubblicazione il file non si cancella dalla Libreria media. */
	public static function non_cancellare( $esito, $post ) {
		global $wpdb;
		$rel = (string) get_post_meta( $post->ID, '_wp_attached_file', true );
		if ( '' === $rel ) { return $esito; }
		$atti = $wpdb->get_results( $wpdb->prepare( 'SELECT a.* FROM ' . PA_Albo_Archivio::t( 'file' ) . ' f JOIN ' . PA_Albo_Archivio::t( 'atti' ) . ' a ON a.id = f.atto_id WHERE f.attuale = 1 AND f.chiave = %s AND a.annullato_il IS NULL AND a.tolto = 0', md5( $rel ) ) );
		foreach ( $atti as $a ) {
			$p = PA_Albo_Pretorio::periodo_atto( $a );
			if ( $p && in_array( $p['stato'], array( 'corso', 'futuro' ), true ) ) {
				PA_Albo_Archivio::annota( 'respinto', $a->id, $a->tabella, 'Cancellazione del file ' . wp_basename( $rel ) . ' dalla Libreria media.' );
				return false;
			}
		}
		return $esito;
	}

	/* ---------- Consegna dei file ---------- */

	private static function rifiuta( $testo, $codice ) {
		nocache_headers();
		header( 'X-Robots-Tag: noindex' );
		wp_die( esc_html( $testo ), 'Albo Pretorio', array( 'response' => $codice, 'link_url' => esc_url( home_url( '/' ) ), 'link_text' => 'Torna al sito' ) );
	}

	/** Indirizzo pubblico dell'allegato n. $n di un atto. */
	public static function url( $atto_id, $n = 0 ) {
		return add_query_arg( array_filter( array( 'pa_albo_atto' => (int) $atto_id, 'f' => (int) $n ) ), home_url( '/' ) );
	}

	public static function servi() {
		foreach ( array( 'pa_albo_prova', 'pa_albo_atto', 'pa_albo_file', 'pa_dl', 'f', 't', 'n', 'ant' ) as $k ) { if ( isset( $_GET[ $k ] ) && ! is_scalar( $_GET[ $k ] ) && array_intersect( array( 'pa_albo_atto', 'pa_albo_file', 'pa_dl' ), array_keys( $_GET ) ) ) { self::rifiuta( 'Indirizzo non valido.', 400 ); } }
		if ( isset( $_GET['pa_albo_prova'] ) ) { nocache_headers(); header( 'Content-Type: text/plain' ); echo 'PROTETTO'; exit; }
		global $wpdb;
		$tf = PA_Albo_Archivio::t( 'file' );
		if ( ! empty( $_GET['pa_albo_atto'] ) ) {
			$id = absint( $_GET['pa_albo_atto'] );
			$f  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $tf WHERE atto_id = %d AND attuale = 1 AND posizione = %d", $id, absint( $_GET['f'] ?? 0 ) ) );
			$a  = $f ? PA_Albo_Archivio::atto( $id ) : null;
			if ( ! $a ) { self::rifiuta( 'Documento non trovato.', 404 ); }
			self::consegna( $f, array( $a ), '' );
		}
		// Indirizzi usati fino alla versione 2.4.
		if ( ! empty( $_GET['pa_dl'] ) ) {
			$num = sanitize_text_field( rawurldecode( wp_unslash( $_GET['n'] ?? '' ) ) );
			$ok  = PA_Albo_Archivio::per_numero( (string) absint( $_GET['t'] ?? 0 ), $num );
			$f = $ok ? PA_Albo_Archivio::file( $ok->id ) : array();
			if ( ! $f ) { self::rifiuta( 'Documento non trovato.', 404 ); }
			self::consegna( $f[0], array( $ok ), '' );
		}
		// Indirizzo diretto del file, deviato qui da uploads/.htaccess.
		if ( ! empty( $_GET['pa_albo_file'] ) ) {
			$k  = preg_replace( '/[^a-f0-9]/', '', (string) wp_unslash( $_GET['pa_albo_file'] ) );
			$ff = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $tf WHERE chiave = %s ORDER BY attuale DESC, id DESC", $k ) );
			if ( ! $ff ) { self::rifiuta( 'Documento non trovato.', 404 ); }
			$atti = array();
			foreach ( $ff as $f ) { if ( $f->attuale ) { $atti[] = PA_Albo_Archivio::atto( $f->atto_id ); } }
			$ant = (string) wp_unslash( $_GET['ant'] ?? '' );
			self::consegna( $ff[0], array_filter( $atti ), preg_match( '/^-pdf(-\d+x\d+)?\.jpg$/', $ant ) ? $ant : '' );
		}
	}

	private static function consegna( $f, $atti, $anteprima ) {
		$attivo = null;
		$futuro = false;
		foreach ( $atti as $a ) {
			$p = PA_Albo_Pretorio::periodo_atto( $a );
			if ( $a->annullato_il || $a->tolto || ! $p ) { continue; }
			if ( 'corso' === $p['stato'] ) { $attivo = $a; break; }
			if ( 'futuro' === $p['stato'] ) { $futuro = true; }
		}
		$interno = PA_Albo_Pretorio::puo( 'operatore' );
		if ( ! $attivo && ! $interno && ( '' === $f->percorso || ! self::usato_altrove( $f->percorso ) ) ) {
			if ( $futuro ) { self::rifiuta( 'Il documento non è ancora pubblicato all\'Albo Pretorio.', 403 ); }
			self::rifiuta( 'Il documento non è più disponibile: il periodo di pubblicazione all\'Albo Pretorio è concluso.', 410 );
		}
		if ( $attivo && ! $interno && '' === $anteprima && ! PA_Albo_Pretorio::is_bot() && 'HEAD' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { $conta = $attivo->id; }
		if ( '' === $f->percorso ) { // file su un altro sito: si può solo rimandare all'indirizzo
			if ( ! wp_http_validate_url( $f->url ) ) { self::rifiuta( 'Documento non trovato.', 404 ); }
			if ( isset( $conta ) ) { PA_Albo_Archivio::conta_download( $conta ); }
			nocache_headers();
			wp_redirect( esc_url_raw( $f->url ), 302, 'Albo Pretorio' ); // phpcs:ignore WordPress.Security.SafeRedirect -- indirizzo scritto nella tabella da un operatore dell'Albo
			exit;
		}
		$disco = self::disco( $f->percorso );
		if ( '' !== $anteprima ) { $disco = preg_replace( '/\.pdf$/i', '', $disco ) . $anteprima; }
		if ( ! is_file( $disco ) ) { self::rifiuta( 'Documento non trovato.', 404 ); }
		if ( $attivo && '' === $anteprima && 'diverso' === self::controlla( $f ) ) {
			PA_Albo_Archivio::annota( 'respinto', $f->atto_id, $attivo->tabella, 'Il file ' . wp_basename( $f->percorso ) . ' non corrisponde più all\'impronta registrata.' );
			set_transient( 'pa_albo_file_diverso', $f->atto_id, DAY_IN_SECONDS );
			if ( ! $interno ) { self::rifiuta( 'Il documento è momentaneamente non disponibile: è in corso una verifica.', 409 ); }
		}
		if ( isset( $conta ) ) { PA_Albo_Archivio::conta_download( $conta ); }
		$nome = str_replace( array( '"', "\r", "\n" ), '', wp_basename( $disco ) );
		$est  = strtolower( pathinfo( $disco, PATHINFO_EXTENSION ) );
		$tipi = array( 'pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png' );
		while ( ob_get_level() > 0 ) { ob_end_clean(); }
		nocache_headers();
		header( 'Content-Type: ' . ( $tipi[ $est ] ?? ( 'p7m' === $est ? 'application/pkcs7-mime' : 'application/octet-stream' ) ) );
		header( 'Content-Disposition: ' . ( isset( $tipi[ $est ] ) ? 'inline' : 'attachment' ) . '; filename="' . preg_replace( '/[^\x20-\x7e]/', '_', $nome ) . '"; filename*=UTF-8\'\'' . rawurlencode( $nome ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: noindex, noarchive' );
		header( 'Content-Length: ' . filesize( $disco ) );
		if ( 'HEAD' !== ( $_SERVER['REQUEST_METHOD'] ?? '' ) ) { readfile( $disco ); }
		exit;
	}

	/* ---------- Regole in uploads/.htaccess ---------- */

	private static function regola( $rel, $fine, $anteprime_fine ) {
		$r = array( 'RewriteRule "^' . preg_quote( $rel ) . '$" ' . $fine );
		if ( preg_match( '/^(.*)\.pdf$/i', $rel, $m ) ) { $r[] = 'RewriteRule "^' . preg_quote( $m[1] ) . '(-pdf(?:-\d+x\d+)?\.jpg)$" ' . $anteprime_fine; }
		return $r;
	}

	private static function scrivi( $regole ) {
		$file = self::disco( '.htaccess' );
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		if ( ! is_file( $file ) && ! $regole ) { return true; }
		$righe = $regole ? array_merge( array( '<IfModule mod_rewrite.c>', 'RewriteEngine On' ), $regole, array( '</IfModule>' ) ) : array();
		if ( is_file( $file ) && array_values( array_filter( extract_from_markers( $file, self::SEGNO ), function ( $x ) { return 0 !== strpos( $x, '#' ); } ) ) === $righe ) { return true; }
		delete_transient( 'pa_albo_protezione' );
		return insert_with_markers( $file, self::SEGNO, $righe );
	}

	public static function scrivi_regole() {
		global $wpdb;
		$idx    = '"' . trailingslashit( (string) wp_parse_url( site_url(), PHP_URL_PATH ) ) . 'index.php?';
		$regole = array( 'RewriteRule "^pa-albo-prova\.txt$" ' . $idx . 'pa_albo_prova=1" [L]' );
		foreach ( $wpdb->get_col( 'SELECT DISTINCT percorso FROM ' . PA_Albo_Archivio::t( 'file' ) . " WHERE percorso <> '' ORDER BY percorso" ) as $rel ) {
			if ( false !== strpos( $rel, '"' ) ) { continue; }
			$k = md5( $rel );
			$regole = array_merge( $regole, self::regola( $rel, $idx . 'pa_albo_file=' . $k . '" [L]', $idx . 'pa_albo_file=' . $k . '&ant=$1" [L]' ) );
		}
		return self::scrivi( $regole );
	}

	/** Plugin spento: gli atti conclusi restano chiusi, tutti gli altri file tornano normali. */
	public static function regole_da_spento() {
		global $wpdb;
		$chiusi = array(); $aperti = array();
		$righe  = $wpdb->get_results( 'SELECT f.percorso, f.attuale AS f_attuale, a.* FROM ' . PA_Albo_Archivio::t( 'file' ) . ' f JOIN ' . PA_Albo_Archivio::t( 'atti' ) . " a ON a.id = f.atto_id WHERE f.percorso <> ''" );
		foreach ( $righe as $r ) {
			$p = PA_Albo_Pretorio::periodo_atto( $r );
			if ( $r->f_attuale && ! $r->annullato_il && ! $r->tolto && $p && 'corso' === $p['stato'] ) { $aperti[ $r->percorso ] = 1; } else { $chiusi[ $r->percorso ] = 1; }
		}
		$regole = array();
		foreach ( array_keys( array_diff_key( $chiusi, $aperti ) ) as $rel ) {
			if ( false === strpos( $rel, '"' ) && ! self::usato_altrove( $rel ) ) { $regole = array_merge( $regole, self::regola( $rel, '- [G,L]', '- [G,L]' ) ); }
		}
		self::scrivi( $regole );
	}

	/** Prova reale: chiede al sito un file di prova e guarda se passa dal plugin. @return string si | no | incerto */
	public static function protezione( $adesso = false ) {
		$v = get_transient( 'pa_albo_protezione' );
		if ( $v && ! $adesso ) { return $v; }
		self::scrivi_regole();
		$file = self::disco( 'pa-albo-prova.txt' );
		if ( ! is_file( $file ) ) { @file_put_contents( $file, 'APERTO' ); } // phpcs:ignore WordPress.PHP.NoSilencedErrors, WordPress.WP.AlternativeFunctions
		$up = wp_upload_dir( null, false );
		$r  = wp_remote_get( add_query_arg( 'v', time(), $up['baseurl'] . '/pa-albo-prova.txt' ), array( 'timeout' => 8, 'sslverify' => false ) );
		$b  = is_wp_error( $r ) ? '' : trim( wp_remote_retrieve_body( $r ) );
		$v  = 'PROTETTO' === $b ? 'si' : ( 'APERTO' === $b ? 'no' : 'incerto' );
		set_transient( 'pa_albo_protezione', $v, 'si' === $v ? DAY_IN_SECONDS : 10 * MINUTE_IN_SECONDS );
		return $v;
	}
}

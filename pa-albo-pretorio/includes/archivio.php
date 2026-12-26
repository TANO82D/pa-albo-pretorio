<?php
/**
 * Archivio dell'Albo: atti, allegati e registro delle operazioni in tabelle proprie.
 * La tabella TablePress resta il posto in cui si scrive; qui si conserva ciò che è stato pubblicato.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class PA_Albo_Archivio {

	const VERSIONE_DB = '3.0.0';

	public static function t( $nome ) { global $wpdb; return $wpdb->prefix . 'pa_albo_' . $nome; }

	public static function installa() {
		if ( get_option( 'pa_albo_db' ) === self::VERSIONE_DB ) { return; }
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$cs = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::t( 'atti' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			tabella varchar(50) NOT NULL DEFAULT '',
			registro_num int(10) unsigned DEFAULT NULL,
			registro_anno smallint(5) unsigned DEFAULT NULL,
			num text NOT NULL,
			delib text NOT NULL,
			start text NOT NULL,
			end text NOT NULL,
			ogg mediumtext NOT NULL,
			allegato mediumtext NOT NULL,
			giorni smallint(5) unsigned NOT NULL DEFAULT 0,
			origine varchar(20) NOT NULL DEFAULT 'inserito',
			visto_il datetime NOT NULL,
			bloccato tinyint(1) NOT NULL DEFAULT 0,
			sbloccato_il date DEFAULT NULL,
			da_confermare tinyint(1) NOT NULL DEFAULT 0,
			annullato_il date DEFAULT NULL,
			motivo text,
			tolto tinyint(1) NOT NULL DEFAULT 0,
			download bigint(20) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY registro (registro_anno,registro_num),
			KEY tabella (tabella)
		) $cs;" );
		dbDelta( 'CREATE TABLE ' . self::t( 'file' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			atto_id bigint(20) unsigned NOT NULL,
			posizione smallint(5) unsigned NOT NULL DEFAULT 0,
			attuale tinyint(1) NOT NULL DEFAULT 1,
			url text NOT NULL,
			percorso text NOT NULL,
			chiave char(32) NOT NULL DEFAULT '',
			impronta char(64) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY atto_id (atto_id),
			KEY chiave (chiave)
		) $cs;" );
		dbDelta( 'CREATE TABLE ' . self::t( 'registro' ) . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			quando datetime NOT NULL,
			utente varchar(120) NOT NULL DEFAULT '',
			azione varchar(40) NOT NULL DEFAULT '',
			atto_id bigint(20) unsigned NOT NULL DEFAULT 0,
			tabella varchar(50) NOT NULL DEFAULT '',
			dettagli mediumtext NOT NULL,
			impronta char(64) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY atto_id (atto_id)
		) $cs;" );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( self::t( 'registro' ) ) ) ) ) {
			update_option( 'pa_albo_db', self::VERSIONE_DB );
		}
	}

	/* ---------- Blocchi per le operazioni contemporanee ---------- */

	private static function nome_blocco( $n ) { global $wpdb; return 'pa_albo_' . $n . '_' . substr( md5( DB_NAME . $wpdb->prefix ), 0, 12 ); }
	public static function prendi( $n, $attesa = 15 ) { global $wpdb; return '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s,%d)', self::nome_blocco( $n ), $attesa ) ); }
	public static function lascia( $n ) { global $wpdb; $wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', self::nome_blocco( $n ) ) ); }

	/* ---------- Atti ---------- */

	public static function atto( $id ) {
		global $wpdb;
		return $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'atti' ) . ' WHERE id = %d', $id ) );
	}

	public static function atti( $tid, $anche_tolti = false ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'atti' ) . ' WHERE tabella = %s' . ( $anche_tolti ? '' : ' AND tolto = 0' ) . ' ORDER BY id', $tid ) );
	}

	/** Primo atto con quel numero nella tabella; se ce n'è più di uno, preferisce quello in pubblicazione. */
	public static function per_numero( $tid, $num ) {
		$ok = null;
		foreach ( self::atti( $tid ) as $a ) {
			if ( PA_Albo_Sincronia::testo( $a->num ) !== $num ) { continue; }
			$p = PA_Albo_Pretorio::periodo_atto( $a );
			if ( ! $ok || ( $p && 'corso' === $p['stato'] ) ) { $ok = $a; }
		}
		return $ok;
	}

	public static function inserisci( $dati ) {
		global $wpdb;
		return $wpdb->insert( self::t( 'atti' ), $dati ) ? (int) $wpdb->insert_id : 0;
	}

	public static function aggiorna( $id, $dati ) {
		global $wpdb;
		return false !== $wpdb->update( self::t( 'atti' ), $dati, array( 'id' => $id ) );
	}

	public static function conta_download( $id ) {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( 'UPDATE ' . self::t( 'atti' ) . ' SET download = download + 1 WHERE id = %d', $id ) );
	}

	/** Numero progressivo dell'Albo: riparte ogni anno, senza salti e senza doppioni. */
	public static function assegna_numero( $id ) {
		global $wpdb;
		$anno = (int) PA_Albo_Pretorio::adesso()->format( 'Y' );
		if ( ! self::prendi( 'num' ) ) { return false; }
		$max = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT MAX(registro_num) FROM ' . self::t( 'atti' ) . ' WHERE registro_anno = %d', $anno ) );
		$s   = PA_Albo_Pretorio::settings();
		$min = (int) $s['reg_anno'] === $anno ? (int) $s['reg_inizio'] : 1;
		$num = max( $max + 1, $min );
		$ok  = self::aggiorna( $id, array( 'registro_num' => $num, 'registro_anno' => $anno ) );
		self::lascia( 'num' );
		return $ok ? $num . '/' . $anno : false;
	}

	/* ---------- Allegati ---------- */

	public static function file( $atto_id, $solo_attuali = true ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'file' ) . ' WHERE atto_id = %d' . ( $solo_attuali ? ' AND attuale = 1' : '' ) . ' ORDER BY attuale DESC, posizione', $atto_id ) );
	}

	/* ---------- Registro delle operazioni ---------- */

	public static function utente() {
		$u = wp_get_current_user();
		return $u && $u->ID ? $u->user_login . ' (' . $u->display_name . ')' : 'sistema';
	}

	private static function calcola( $prec, $r ) {
		return hash( 'sha256', implode( '|', array( $prec, $r->quando, $r->utente, $r->azione, $r->atto_id, $r->tabella, $r->dettagli ) ) );
	}

	/** Ogni riga contiene l'impronta della precedente: cancellarne o cambiarne una rompe la catena. */
	public static function annota( $azione, $atto_id, $tabella, $dettagli = '' ) {
		global $wpdb;
		$preso = self::prendi( 'reg' );
		$ult   = $wpdb->get_row( 'SELECT * FROM ' . self::t( 'registro' ) . ' ORDER BY id DESC LIMIT 1' );
		$r     = (object) array(
			'quando' => PA_Albo_Pretorio::adesso()->format( 'Y-m-d H:i:s' ), 'utente' => 'bloccato' === $azione ? 'Automatico' : mb_substr( self::utente(), 0, 120 ), 'azione' => $azione,
			'atto_id' => (int) $atto_id, 'tabella' => (string) $tabella, 'dettagli' => (string) $dettagli,
		);
		// Lo stesso tentativo respinto, ripetuto dalla stessa pagina rimasta aperta, si annota una volta sola.
		if ( 'respinto' === $azione ) {
			$prima = $wpdb->get_row( $wpdb->prepare( 'SELECT azione, dettagli, utente FROM ' . self::t( 'registro' ) . ' WHERE atto_id = %d ORDER BY id DESC LIMIT 1', $atto_id ) );
			if ( $prima && $prima->azione === $azione && $prima->dettagli === $r->dettagli && $prima->utente === $r->utente ) {
				if ( $preso ) { self::lascia( 'reg' ); }
				return;
			}
		}
		$r->impronta = self::calcola( $ult ? $ult->impronta : '', $r );
		if ( $wpdb->insert( self::t( 'registro' ), (array) $r ) ) {
			update_option( 'pa_albo_registro_fine', $wpdb->insert_id . '|' . $r->impronta, false );
		}
		if ( $preso ) { self::lascia( 'reg' ); }
	}

	/** @return true|string true se il registro è integro, altrimenti la spiegazione. */
	public static function verifica_registro() {
		global $wpdb;
		$prec = '';
		$da   = 0;
		do {
			$righe = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . self::t( 'registro' ) . ' WHERE id > %d ORDER BY id LIMIT 1000', $da ) );
			foreach ( $righe as $r ) {
				if ( ! hash_equals( self::calcola( $prec, $r ), $r->impronta ) ) { return 'La riga ' . $r->id . ' (o quella che la precedeva) è stata modificata o cancellata.'; }
				$prec = $r->impronta;
				$da   = (int) $r->id;
			}
		} while ( $righe );
		$fine = (string) get_option( 'pa_albo_registro_fine', '' );
		if ( '' !== $fine && $fine !== $da . '|' . $prec ) { return 'Mancano le ultime righe del registro.'; }
		return true;
	}
}

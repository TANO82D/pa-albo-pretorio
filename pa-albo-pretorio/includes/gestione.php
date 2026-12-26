<?php
/** Pagine del pannello: atti e relate, scheda dell'atto, registro delle operazioni, impostazioni. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class PA_Albo_Gestione {

	const AZIONI = array(
		'importato' => 'Importato', 'inserito' => 'Inserito', 'modificato' => 'Modificato', 'pubblicato' => 'Pubblicato', 'bloccato' => 'Bloccato',
		'respinto' => 'Modifica respinta', 'annullato' => 'Annullato', 'sbloccato' => 'Sbloccato', 'confermato' => 'Date confermate', 'riaperto' => 'Annullamento tolto', 'avviso' => 'Avviso stampato',
		'tolto' => 'Tolto dalla tabella', 'relata' => 'Relata stampata', 'impostazioni' => 'Impostazioni',
	);

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_init', array( __CLASS__, 'registra_impostazioni' ) );
		add_action( 'admin_post_pa_albo_atto', array( __CLASS__, 'azione_atto' ) );
		add_action( 'admin_post_pa_albo_csv', array( __CLASS__, 'csv' ) );
		add_action( 'admin_notices', array( __CLASS__, 'avvisi' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'script_tabella' ) );
		add_action( 'wp_ajax_pa_albo_avvisi', array( __CLASS__, 'ajax_avvisi' ) );
		add_action( 'update_option_' . PA_Albo_Pretorio::OPT, array( __CLASS__, 'impostazioni_cambiate' ), 10, 2 );
	}

	public static function menu() {
		$n = 'pa-albo-relate';
		add_menu_page( 'Albo Pretorio', 'Albo Pretorio', 'pa_albo_operatore', $n, array( __CLASS__, 'pagina_atti' ), 'dashicons-clipboard', 26 );
		add_submenu_page( $n, 'Atti e relate', 'Atti e relate', 'pa_albo_operatore', $n, array( __CLASS__, 'pagina_atti' ) );
		add_submenu_page( $n, 'Nuovo atto', 'Nuovo atto', current_user_can( 'upload_files' ) ? 'pa_albo_operatore' : 'do_not_allow', 'pa-albo-nuovo', array( 'PA_Albo_Nuovo', 'page_nuovo' ) );
		add_submenu_page( $n, 'Registro delle operazioni', 'Registro operazioni', 'pa_albo_operatore', 'pa-albo-registro', array( __CLASS__, 'pagina_registro' ) );
		add_submenu_page( $n, 'Impostazioni Albo Pretorio', 'Impostazioni', 'manage_options', 'pa-albo', array( __CLASS__, 'pagina_impostazioni' ) );
	}

	private static function link( $id ) { return admin_url( 'admin.php?page=pa-albo-relate&atto=' . (int) $id ); }

	/* ---------- Avvisi ---------- */

	private static function prendi_avvisi() {
		$k = 'pa_albo_avvisi_' . get_current_user_id();
		$a = array_filter( (array) get_transient( $k ) );
		if ( $a ) { delete_transient( $k ); }
		return array_values( $a );
	}

	public static function avvisi() {
		if ( ! PA_Albo_Pretorio::puo( 'operatore' ) ) { return; }
		foreach ( self::prendi_avvisi() as $x ) { echo '<div class="notice notice-warning is-dismissible"><p><strong>Albo Pretorio.</strong> ' . esc_html( $x ) . '</p></div>'; }
		$d = (int) get_transient( 'pa_albo_file_diverso' );
		if ( $d ) { echo '<div class="notice notice-error"><p><strong>Albo Pretorio.</strong> Un allegato in pubblicazione non corrisponde più all\'impronta registrata e non viene mostrato al pubblico. <a href="' . esc_url( self::link( $d ) ) . '">Apri l\'atto</a></p></div>'; }
		if ( false === strpos( (string) ( get_current_screen()->id ?? '' ), 'pa-albo' ) ) { return; }
		if ( ! class_exists( 'TablePress' ) ) { echo '<div class="notice notice-error"><p>TablePress non è attivo: l\'Albo non può funzionare.</p></div>'; return; }
		$v = PA_Albo_File::protezione();
		if ( 'no' === $v ) { echo '<div class="notice notice-error"><p><strong>Gli allegati non sono protetti.</strong> Il server non applica le regole di <code>uploads/.htaccess</code>: chi conosce l\'indirizzo diretto apre anche i documenti scaduti. Chiedi all\'assistenza dell\'hosting di abilitarle.</p></div>'; }
		if ( 'incerto' === $v ) { echo '<div class="notice notice-warning"><p>Non è stato possibile controllare da soli la protezione degli allegati. Apri <a href="' . esc_url( wp_upload_dir( null, false )['baseurl'] . '/pa-albo-prova.txt' ) . '" target="_blank" rel="noopener">questo file di prova</a>: se leggi PROTETTO va tutto bene, se leggi APERTO chiama l\'assistenza dell\'hosting.</p></div>'; }
	}

	/** Dopo il salvataggio di una tabella dell'Albo mostra gli avvisi senza dover cambiare pagina. */
	public static function script_tabella() {
		$tid = sanitize_text_field( wp_unslash( $_GET['table_id'] ?? '' ) );
		if ( 'tablepress' !== substr( (string) ( $_GET['page'] ?? '' ), 0, 10 ) || '' === $tid || ! PA_Albo_Pretorio::is_albo( $tid ) || ! PA_Albo_Pretorio::puo( 'operatore' ) ) { return; }
		wp_enqueue_script( 'pa-albo-tabella', plugins_url( 'assets/tabella.js', __DIR__ ), array(), PA_Albo_Pretorio::VERSIONE, false );
		wp_localize_script( 'pa-albo-tabella', 'paAlbo', array( 'url' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'pa_albo_avvisi' ) ) );
	}

	public static function ajax_avvisi() {
		check_ajax_referer( 'pa_albo_avvisi' );
		if ( ! PA_Albo_Pretorio::puo( 'operatore' ) ) { wp_send_json_error( null, 403 ); }
		wp_send_json_success( self::prendi_avvisi() );
	}

	/* ---------- Atti e relate ---------- */

	private static function stato( $a, $p ) {
		if ( ! $p ) { return 'Data di pubblicazione mancante'; }
		if ( $a->annullato_il ) { return 'Annullato il ' . mysql2date( 'd/m/Y', $a->annullato_il ); }
		$t = array( 'corso' => 'In pubblicazione', 'futuro' => 'Programmato', 'verifica' => 'Date da verificare', 'concluso' => 'Conclusa' )[ $p['tempo'] ];
		if ( $a->da_confermare ) { $t .= ' – data da confermare'; } elseif ( $p['anomalia'] && 'verifica' !== $p['tempo'] ) { $t .= ' – periodo più breve del previsto'; }
		return $t;
	}

	private static function registro( $a ) { return $a->registro_num ? $a->registro_num . '/' . $a->registro_anno : '—'; }

	private static function pagina_della_tabella( $tid ) {
		global $wpdb;
		$x = $wpdb->esc_like( $tid );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_status='publish' AND post_type IN ('post','page') AND (post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s) LIMIT 1", '%[table id=' . $x . ' %', '%[albo_pretorio%tabella="' . $x . '"%', '%[table id="' . $x . '"%' ) );
	}

	public static function pagina_atti() {
		if ( ! PA_Albo_Pretorio::puo( 'operatore' ) ) { return; }
		if ( ! empty( $_GET['atto'] ) ) { self::scheda( absint( $_GET['atto'] ) ); return; }
		echo '<div class="wrap"><h1>Atti e relate</h1>';
		if ( ! PA_Albo_Pretorio::tabelle() ) { echo '<p>Nelle <a href="' . esc_url( admin_url( 'admin.php?page=pa-albo' ) ) . '">impostazioni</a> indica prima le tabelle dell\'Albo.</p></div>'; return; }
		echo '<p>Gli atti si scrivono nelle tabelle di TablePress. Fino a mezzanotte del primo giorno di pubblicazione si correggono liberamente, poi sono bloccati.</p>';
		$mancano = PA_Albo_File::completa_impronte();
		if ( $mancano ) { echo '<div class="notice notice-info inline"><p>Calcolo delle impronte degli atti importati: ne mancano ' . (int) $mancano . '. Prosegue da solo ogni ora, oppure ricarica questa pagina.</p></div>'; }
		foreach ( PA_Albo_Pretorio::tabelle() as $tid ) {
			PA_Albo_Sincronia::se_serve( $tid );
			$t = class_exists( 'TablePress' ) ? TablePress::$model_table->load( $tid, true, false ) : new WP_Error( 'no' );
			if ( is_wp_error( $t ) ) { echo '<h2>Tabella ' . esc_html( $tid ) . '</h2><p>La tabella non esiste più: controlla l\'ID nelle impostazioni.</p>'; continue; }
			$atti = PA_Albo_Archivio::atti( $tid );
			$dal  = array();
			foreach ( $atti as $a ) { $p = PA_Albo_Pretorio::periodo_atto( $a ); $dal[ $a->id ] = $p ? $p['start']->format( 'Ymd' ) : '99999999'; }
			usort( $atti, function ( $x, $y ) use ( $dal ) { return array( $dal[ $y->id ], $y->id ) <=> array( $dal[ $x->id ], $x->id ); } ); // i più recenti in alto
			$pid  = self::pagina_della_tabella( $tid );
			echo '<h2>' . esc_html( $t['name'] ) . ' <a class="page-title-action" href="' . esc_url( admin_url( 'admin.php?page=tablepress&action=edit&table_id=' . rawurlencode( $tid ) ) ) . '">Modifica la tabella</a></h2>';
			if ( $pid ) { echo '<p>Pagina <a href="' . esc_url( get_permalink( $pid ) ) . '" target="_blank" rel="noopener">' . esc_html( get_the_title( $pid ) ) . '</a> – visite: <strong>' . esc_html( number_format_i18n( PA_Albo_Pretorio::conta_visite( $pid ) ) ) . '</strong></p>'; }
			$m = PA_Albo_Pretorio::colonne_mancanti( $t['data'][0] );
			if ( $m ) { echo '<div class="notice notice-warning inline"><p>Titoli di colonna non riconosciuti: ' . esc_html( implode( ', ', $m ) ) . '. Viene usata la posizione abituale della colonna: controlla che i dati qui sotto siano giusti.</p></div>'; }
			$conta = array_count_values( array_filter( array_map( function ( $a ) { return PA_Albo_Sincronia::testo( $a->num ); }, $atti ), 'strlen' ) );
			$doppi = array_keys( array_filter( $conta, function ( $n ) { return $n > 1; } ) );
			if ( $doppi ) { echo '<div class="notice notice-info inline"><p>Numeri di atto ripetuti: ' . esc_html( implode( ', ', $doppi ) ) . '. Link e relate restano distinti; controlla solo che non sia un errore di battitura.</p></div>'; }
			echo '<table class="widefat striped"><thead><tr><th scope="col" style="width:80px">Registro</th><th scope="col" style="width:80px">Atto n.</th><th scope="col">Oggetto</th><th scope="col" style="width:190px">Pubblicazione</th><th scope="col" style="width:170px">Stato</th><th scope="col" style="width:80px">Download</th><th scope="col" style="width:260px">Azioni</th></tr></thead><tbody>';
			foreach ( $atti as $a ) {
				$p   = PA_Albo_Pretorio::periodo_atto( $a );
				$no  = PA_Albo_Relata::impedimento( $a );
				$num = PA_Albo_Sincronia::testo( $a->num );
				echo '<tr><td>' . esc_html( self::registro( $a ) ) . '</td><td>' . esc_html( $num ) . '</td><td>' . esc_html( PA_Albo_Sincronia::testo( $a->ogg ) ) . '</td><td>' . esc_html( $p ? 'dal ' . PA_Albo_Pretorio::fmt( $p['start'] ) . ' al ' . PA_Albo_Pretorio::fmt( $p['end'] ) . ( $p['proroga'] ? ' (prorogato di ' . $p['proroga'] . ' gg)' : '' ) : '—' ) . '</td><td>' . esc_html( self::stato( $a, $p ) ) . ( $a->bloccato ? ' <span class="dashicons dashicons-lock" aria-hidden="true" title="Bloccato"></span><span class="screen-reader-text">(bloccato)</span>' : '' ) . '</td><td>' . esc_html( number_format_i18n( $a->download ) ) . '</td><td><a class="button button-small" href="' . esc_url( self::link( $a->id ) ) . '">Scheda<span class="screen-reader-text"> atto ' . esc_html( $num ) . '</span></a> ';
				if ( '' === PA_Albo_Relata::impedimento( $a, false, true ) ) { echo '<a class="button button-small" target="_blank" rel="noopener" href="' . esc_url( PA_Albo_Relata::url_avviso( $a->id ) ) . '">Avviso<span class="screen-reader-text"> atto ' . esc_html( $num ) . '</span></a> '; }
				if ( '' === $no ) { echo '<a class="button button-small" target="_blank" rel="noopener" href="' . esc_url( PA_Albo_Relata::url( $a->id ) ) . '">' . ( 'corso' === $p['stato'] ? 'Relata (in corso)' : 'Relata' ) . '<span class="screen-reader-text"> atto ' . esc_html( $num ) . '</span></a>'; }
				echo '</td></tr>';
			}
			if ( ! $atti ) { echo '<tr><td colspan="7">Nessun atto.</td></tr>'; }
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	private static function scheda( $id ) {
		$a = PA_Albo_Archivio::atto( $id );
		echo '<div class="wrap"><p><a href="' . esc_url( admin_url( 'admin.php?page=pa-albo-relate' ) ) . '">← Atti e relate</a></p>';
		if ( ! $a ) { echo '<p>Atto non trovato.</p></div>'; return; }
		$p  = PA_Albo_Pretorio::periodo_atto( $a );
		$no = PA_Albo_Relata::impedimento( $a, true );
		$fatto = array( 'annulla' => 'Atto annullato.', 'sblocca' => 'Atto sbloccato: si può correggere nella tabella fino a mezzanotte.', 'conferma' => 'Date confermate.', 'riapri' => 'Annullamento tolto.' );
		$ok = sanitize_key( $_GET['fatto'] ?? '' );
		if ( isset( $fatto[ $ok ] ) ) { echo '<div class="notice notice-success"><p>' . esc_html( $fatto[ $ok ] ) . '</p></div>'; }
		if ( ! empty( $_GET['manca'] ) ) { echo '<div class="notice notice-error"><p>Scrivi il motivo: è obbligatorio.</p></div>'; }
		echo '<h1>Atto n. ' . esc_html( PA_Albo_Sincronia::testo( $a->num ) ) . '</h1><table class="widefat" style="max-width:900px"><tbody>';
		$r = function ( $k, $v ) { echo '<tr><th scope="row" style="width:200px">' . esc_html( $k ) . '</th><td>' . $v . '</td></tr>'; }; // phpcs:ignore WordPress.Security.EscapeOutput -- $v è già protetto da chi chiama
		$r( 'Registro dell\'Albo', esc_html( $a->registro_num ? self::registro( $a ) : ( 'importato' === $a->origine ? 'Atto precedente al registro automatico' : 'Assegnato il giorno della pubblicazione' ) ) );
		$r( 'Oggetto', esc_html( PA_Albo_Sincronia::testo( $a->ogg ) ) );
		$r( 'Data dell\'atto', esc_html( PA_Albo_Sincronia::testo( $a->delib ) ) );
		$r( 'Pubblicazione', $p ? esc_html( 'dal ' . PA_Albo_Pretorio::fmt( $p['start'] ) . ' al ' . PA_Albo_Pretorio::fmt( $p['end'] ) . ' (' . $p['totali'] . ' giorni, previsti ' . $p['giorni'] . ( $p['proroga'] ? ', proroga ' . $p['proroga'] : '' ) . ')' ) : '—' );
		$r( 'Stato', esc_html( self::stato( $a, $p ) . ( $a->bloccato ? ' – bloccato' : '' ) . ( $a->tolto ? ' – non più nella tabella' : '' ) ) );
		if ( $a->annullato_il ) { $r( 'Motivo dell\'annullamento', esc_html( $a->motivo ) ); }
		$esiti = array( 'ok' => 'integro', 'esterno' => 'su un altro sito: non protetto e senza impronta', 'assente' => 'file non trovato', 'diverso' => 'ATTENZIONE: il file è cambiato dopo la pubblicazione', 'da_calcolare' => 'impronta da calcolare' );
		$x = '';
		$diverso = false;
		foreach ( PA_Albo_Archivio::file( $a->id ) as $f ) {
			$e = PA_Albo_File::controlla( $f );
			$diverso = $diverso || 'diverso' === $e;
			$x .= '<p><a target="_blank" rel="noopener" href="' . esc_url( PA_Albo_File::url( $a->id, $f->posizione ) ) . '">' . esc_html( wp_basename( $f->percorso ? $f->percorso : $f->url ) ) . '</a> – ' . esc_html( $esiti[ $e ] ) . ( 64 === strlen( $f->impronta ) ? '<br><code style="font-size:11px;word-break:break-all">SHA-256 ' . esc_html( $f->impronta ) . '</code>' : '' );
			foreach ( $f->percorso ? PA_Albo_File::usato_altrove( $f->percorso ) : array() as $pid ) { $x .= '<br>Usato anche in <a href="' . esc_url( get_permalink( $pid ) ) . '">' . esc_html( get_the_title( $pid ) ) . '</a>: resta visibile da lì anche dopo la scadenza.'; }
			$x .= '</p>';
		}
		if ( ! $diverso && (int) get_transient( 'pa_albo_file_diverso' ) === (int) $a->id ) { delete_transient( 'pa_albo_file_diverso' ); }
		$r( 'Allegati', $x ? $x : 'Nessuno' );
		$r( 'Download', esc_html( number_format_i18n( $a->download ) ) );
		$na = PA_Albo_Relata::impedimento( $a, true, true );
		$r( 'Avviso', '' === $na ? '<a class="button" target="_blank" rel="noopener" href="' . esc_url( PA_Albo_Relata::url_avviso( $a->id ) ) . '">Stampa l\'avviso</a>' : esc_html( $na ) );
		$r( 'Relata', '' === $no ? '<a class="button" target="_blank" rel="noopener" href="' . esc_url( PA_Albo_Relata::url( $a->id ) ) . '">Stampa la relata</a>' : esc_html( $no ) );
		echo '</tbody></table>';

		if ( PA_Albo_Pretorio::puo( 'responsabile' ) && ! $a->annullato_il && ! $a->tolto ) {
			if ( $a->da_confermare ) { self::modulo( $a, 'conferma', 'Conferma le date', 'L\'atto è stato inserito dopo la data di pubblicazione indicata. Confermala solo se era davvero pubblicato da quel giorno, per esempio su carta: la relata lo attesterà.', 'Conferma' ); }
			if ( $a->bloccato ) { self::modulo( $a, 'sblocca', 'Sblocca per correggere', 'Fino a mezzanotte l\'atto si può correggere nella tabella. Il registro conserva il testo prima e dopo.', 'Sblocca' ); }
			if ( $p && in_array( $p['stato'], array( 'corso', 'futuro', 'concluso' ), true ) ) { self::modulo( $a, 'annulla', 'Annulla l\'atto', 'L\'atto resta nell\'elenco con la scritta "Atto annullato" e il documento non si apre più. Il motivo è visibile al pubblico: non scrivere dati personali.', 'Annulla l\'atto' ); }
		}
		if ( PA_Albo_Pretorio::puo( 'responsabile' ) && $a->annullato_il && ! $a->tolto ) { self::modulo( $a, 'riapri', 'Togli l\'annullamento', 'Solo se l\'atto è stato annullato per errore. Torna nel suo stato normale e l\'operazione resta nel registro.', 'Togli l\'annullamento' ); }
		global $wpdb;
		echo '<h2>Storia dell\'atto</h2>';
		self::tabella_registro( $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM ' . PA_Albo_Archivio::t( 'registro' ) . ' WHERE atto_id = %d ORDER BY id DESC', $a->id ) ), false );
		echo '</div>';
	}

	private static function modulo( $a, $cosa, $titolo, $testo, $pulsante ) {
		echo '<h2>' . esc_html( $titolo ) . '</h2><p>' . esc_html( $testo ) . '</p><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="pa_albo_atto"><input type="hidden" name="atto" value="' . (int) $a->id . '"><input type="hidden" name="cosa" value="' . esc_attr( $cosa ) . '">';
		wp_nonce_field( 'pa_albo_' . $cosa . '_' . $a->id );
		echo '<p><label for="m-' . esc_attr( $cosa ) . '">Motivo</label> <input required id="m-' . esc_attr( $cosa ) . '" name="motivo" class="regular-text" maxlength="500"> <button class="button">' . esc_html( $pulsante ) . '</button></p></form>';
	}

	public static function azione_atto() {
		$id   = absint( $_POST['atto'] ?? 0 );
		$cosa = sanitize_key( $_POST['cosa'] ?? '' );
		check_admin_referer( 'pa_albo_' . $cosa . '_' . $id );
		if ( ! PA_Albo_Pretorio::puo( 'responsabile' ) ) { wp_die( 'Solo il responsabile dell\'Albo può farlo.', '', array( 'response' => 403 ) ); }
		$a = PA_Albo_Archivio::atto( $id );
		if ( ! $a || $a->tolto || ( $a->annullato_il ? 'riapri' !== $cosa : 'riapri' === $cosa ) ) { wp_die( 'Operazione non possibile su questo atto.', '', array( 'response' => 409, 'back_link' => true ) ); }
		$motivo = sanitize_text_field( wp_unslash( $_POST['motivo'] ?? '' ) );
		if ( '' === $motivo ) { wp_safe_redirect( self::link( $id ) . '&manca=1' ); exit; }
		$p    = PA_Albo_Pretorio::periodo_atto( $a );
		$oggi = PA_Albo_Pretorio::adesso()->format( 'Y-m-d' );
		if ( 'annulla' === $cosa && $p && in_array( $p['stato'], array( 'corso', 'futuro', 'concluso' ), true ) ) {
			PA_Albo_Sincronia::annulla( $a, $oggi, $motivo );
			PA_Albo_Sincronia::scrivi_ann( $id );
		} elseif ( 'riapri' === $cosa ) {
			PA_Albo_Sincronia::riapri( $a, $motivo );
			PA_Albo_Sincronia::scrivi_ann( $id );
		} elseif ( 'sblocca' === $cosa && $a->bloccato ) {
			PA_Albo_Archivio::aggiorna( $id, array( 'bloccato' => 0, 'sbloccato_il' => $oggi ) );
			PA_Albo_Archivio::annota( 'sbloccato', $id, $a->tabella, 'Motivo: ' . $motivo );
		} elseif ( 'conferma' === $cosa && $a->da_confermare ) {
			PA_Albo_Archivio::aggiorna( $id, array( 'da_confermare' => 0 ) );
			PA_Albo_Archivio::annota( 'confermato', $id, $a->tabella, 'Pubblicazione dal ' . PA_Albo_Sincronia::testo( $a->start ) . '. Motivo: ' . $motivo );
			PA_Albo_Sincronia::sincronizza( $a->tabella );
		} else { wp_die( 'Operazione non possibile su questo atto.', '', array( 'response' => 409, 'back_link' => true ) ); }
		wp_safe_redirect( self::link( $id ) . '&fatto=' . $cosa );
		exit;
	}

	/* ---------- Registro delle operazioni ---------- */

	private static function tabella_registro( $righe, $con_atto = true ) {
		echo '<table class="widefat striped"><thead><tr><th scope="col" style="width:140px">Quando</th><th scope="col" style="width:200px">Chi</th><th scope="col" style="width:140px">Operazione</th>' . ( $con_atto ? '<th scope="col" style="width:80px">Atto</th>' : '' ) . '<th scope="col">Dettagli</th></tr></thead><tbody>';
		foreach ( $righe as $r ) {
			echo '<tr><td>' . esc_html( mysql2date( 'd/m/Y H:i:s', $r->quando ) ) . '</td><td>' . esc_html( $r->utente ) . '</td><td>' . esc_html( self::AZIONI[ $r->azione ] ?? $r->azione ) . '</td>' . ( $con_atto ? '<td>' . ( $r->atto_id ? '<a href="' . esc_url( self::link( $r->atto_id ) ) . '">Scheda</a>' : '—' ) . '</td>' : '' ) . '<td style="word-break:break-word">' . esc_html( $r->dettagli ) . '</td></tr>';
		}
		if ( ! $righe ) { echo '<tr><td colspan="' . ( $con_atto ? 5 : 4 ) . '">Nessuna operazione.</td></tr>'; }
		echo '</tbody></table>';
	}

	public static function pagina_registro() {
		if ( ! PA_Albo_Pretorio::puo( 'operatore' ) ) { return; }
		global $wpdb;
		$t   = PA_Albo_Archivio::t( 'registro' );
		$pag = max( 1, absint( $_GET['pag'] ?? 1 ) );
		$tot = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" );
		echo '<div class="wrap"><h1>Registro delle operazioni</h1><p>Chi ha fatto cosa e quando. Dal pannello non si può modificare né cancellare.</p>';
		if ( ! empty( $_GET['verifica'] ) ) {
			$v = PA_Albo_Archivio::verifica_registro();
			echo '<div class="notice inline ' . ( true === $v ? 'notice-success' : 'notice-error' ) . '"><p>' . esc_html( true === $v ? 'Il registro è integro.' : $v ) . '</p></div>';
		}
		echo '<p><a class="button" href="' . esc_url( admin_url( 'admin.php?page=pa-albo-registro&verifica=1' ) ) . '">Verifica l\'integrità</a> <a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=pa_albo_csv&cosa=registro' ), 'pa_albo_csv' ) ) . '">Scarica le operazioni (Excel)</a> <a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=pa_albo_csv&cosa=atti' ), 'pa_albo_csv' ) ) . '">Scarica l\'elenco degli atti (Excel)</a></p>';
		self::tabella_registro( $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t ORDER BY id DESC LIMIT 100 OFFSET %d", ( $pag - 1 ) * 100 ) ) );
		echo '<p>' . wp_kses_post( (string) paginate_links( array( 'base' => admin_url( 'admin.php?page=pa-albo-registro&pag=%#%' ), 'format' => '', 'current' => $pag, 'total' => max( 1, (int) ceil( $tot / 100 ) ) ) ) ) . '</p></div>';
	}

	public static function csv() {
		check_admin_referer( 'pa_albo_csv' );
		if ( ! PA_Albo_Pretorio::puo( 'operatore' ) ) { wp_die( 'Non autorizzato.', '', array( 'response' => 403 ) ); }
		global $wpdb;
		$atti = 'atti' === ( $_GET['cosa'] ?? '' );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="albo-' . ( $atti ? 'atti' : 'operazioni' ) . '-' . PA_Albo_Pretorio::adesso()->format( 'Y-m-d' ) . '.csv"' );
		$o    = fopen( 'php://output', 'w' );
		$riga = function ( $r ) use ( $o ) { fputcsv( $o, array_map( function ( $x ) { $x = (string) $x; return preg_match( '/^[=+\-@\t\r]/', $x ) ? "'" . $x : $x; }, $r ), ';', '"', '' ); };
		fwrite( $o, "\xEF\xBB\xBF" );
		if ( $atti ) {
			$riga( array( 'Registro', 'Atto n.', 'Data atto', 'Oggetto', 'Dal', 'Al', 'Stato', 'Motivo annullamento', 'Allegati e impronte', 'Download' ) );
			foreach ( $wpdb->get_results( 'SELECT * FROM ' . PA_Albo_Archivio::t( 'atti' ) . ' ORDER BY id' ) as $a ) {
				$p = PA_Albo_Pretorio::periodo_atto( $a );
				$riga( array( $a->registro_num ? self::registro( $a ) : '', PA_Albo_Sincronia::testo( $a->num ), PA_Albo_Sincronia::testo( $a->delib ), PA_Albo_Sincronia::testo( $a->ogg ), $p ? PA_Albo_Pretorio::fmt( $p['start'] ) : '', $p ? PA_Albo_Pretorio::fmt( $p['end'] ) : '', self::stato( $a, $p ), $a->motivo, PA_Albo_File::elenco_impronte( $a->id ), $a->download ) );
			}
		} else {
			$riga( array( 'N.', 'Quando', 'Chi', 'Operazione', 'Id atto', 'Tabella', 'Dettagli', 'Impronta' ) );
			foreach ( $wpdb->get_results( 'SELECT * FROM ' . PA_Albo_Archivio::t( 'registro' ) . ' ORDER BY id' ) as $r ) { $riga( array( $r->id, $r->quando, $r->utente, self::AZIONI[ $r->azione ] ?? $r->azione, $r->atto_id, $r->tabella, $r->dettagli, $r->impronta ) ); }
		}
		exit;
	}

	/* ---------- Impostazioni ---------- */

	public static function registra_impostazioni() {
		register_setting( 'pa_albo', PA_Albo_Pretorio::OPT, array( 'sanitize_callback' => array( __CLASS__, 'pulisci' ) ) );
	}

	public static function pulisci( $v ) {
		$v     = (array) $v;
		$ids   = function ( $x ) { return array_values( array_unique( array_filter( array_map( 'intval', (array) $x ) ) ) ); };
		$prima = PA_Albo_Pretorio::settings();
		$inizio = max( 1, intval( $v['reg_inizio'] ?? 1 ) );
		return array(
			'tabelle'       => implode( ',', array_unique( array_filter( explode( ',', preg_replace( '/[^0-9,]/', '', (string) ( $v['tabelle'] ?? '' ) ) ) ) ) ),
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
			'fonte_ora'     => PA_Albo_Pretorio::url_fonte( $v['fonte_ora'] ?? '', PA_Albo_Pretorio::FONTE_ORA ),
			'fonte_ora_riserva' => PA_Albo_Pretorio::url_fonte( $v['fonte_ora_riserva'] ?? '', '' ),
			'nascondi'      => empty( $v['nascondi'] ) ? 0 : 1,
			'reg_inizio'    => $inizio,
			'reg_anno'      => $inizio === (int) $prima['reg_inizio'] ? (int) ( $v['reg_anno'] ?? $prima['reg_anno'] ) : (int) PA_Albo_Pretorio::adesso()->format( 'Y' ),
			'operatori'     => $ids( $v['operatori'] ?? array() ),
			'responsabili'  => $ids( $v['responsabili'] ?? array() ),
		);
	}

	public static function impostazioni_cambiate( $prima, $dopo ) {
		$prima = (array) $prima; $out = array();
		foreach ( (array) $dopo as $k => $v ) {
			$a = wp_json_encode( $prima[ $k ] ?? null, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ); $b = wp_json_encode( $v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
			if ( (string) $a !== (string) $b && ( isset( $prima[ $k ] ) || ! empty( $v ) ) ) { $out[] = $k . ': ' . $a . ' → ' . $b; }
		}
		if ( $out ) { PA_Albo_Archivio::annota( 'impostazioni', 0, '', implode( '; ', $out ) ); }
		delete_option( 'pa_albo_giorno' ); // al prossimo accesso ricontrolla le tabelle con le nuove regole
	}

	public static function pagina_impostazioni() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$s = PA_Albo_Pretorio::settings();
		$n = PA_Albo_Pretorio::OPT;
		$persone = array_filter( get_users( array( 'orderby' => 'display_name', 'number' => 500 ) ), function ( $u ) { return $u->has_cap( 'edit_posts' ); } );
		$elenco = function ( $k ) use ( $persone, $s, $n ) {
			foreach ( $persone as $u ) {
				if ( $u->has_cap( 'manage_options' ) ) { continue; }
				echo '<label style="display:block;margin:2px 0"><input type="checkbox" name="' . esc_attr( $n . '[' . $k . '][]' ) . '" value="' . (int) $u->ID . '" ' . checked( in_array( (int) $u->ID, $s[ $k ], true ), true, false ) . '> ' . esc_html( $u->display_name . ' (' . $u->user_login . ')' ) . '</label>';
			}
		};
		settings_errors();
		$prot = array( 'si' => 'attiva: gli indirizzi diretti dei documenti scaduti o futuri non si aprono.', 'no' => 'NON attiva: vedi l\'avviso in alto.', 'incerto' => 'da controllare: vedi l\'avviso in alto.' );
		?>
		<div class="wrap"><h1>Impostazioni Albo Pretorio</h1>
		<p>Protezione degli allegati: <strong><?php echo esc_html( $prot[ PA_Albo_File::protezione( true ) ] ); ?></strong></p>
		<form method="post" action="options.php"><?php settings_fields( 'pa_albo' ); ?>
		<table class="form-table" role="presentation">
			<tr><th scope="row"><label for="t">Tabelle TablePress dell'Albo (ID separati da virgola)</label></th><td><input id="t" name="<?php echo esc_attr( $n ); ?>[tabelle]" value="<?php echo esc_attr( $s['tabelle'] ); ?>" class="regular-text"></td></tr>
			<tr><th scope="row"><label for="g">Giorni di pubblicazione ordinari</label></th><td><input id="g" type="number" min="1" name="<?php echo esc_attr( $n ); ?>[giorni]" value="<?php echo esc_attr( $s['giorni'] ); ?>"></td></tr>
			<tr><th scope="row"><label for="rg">Durata per tipologia di atto</label></th><td><textarea id="rg" rows="6" cols="60" name="<?php echo esc_attr( $n ); ?>[regole]"><?php echo esc_textarea( $s['regole'] ); ?></textarea><p class="description">Una regola per riga, nella forma <code>testo contenuto nell'oggetto = giorni</code>. Esempi: <code>conto consuntivo = 30</code>, <code>avviso d'asta = 30</code>. Vale la prima regola che corrisponde; altrimenti si usano i giorni ordinari.</p></td></tr>
			<tr><th scope="row"><label for="it">Interruzioni del servizio di pubblicazione</label></th><td><textarea id="it" rows="3" cols="60" name="<?php echo esc_attr( $n ); ?>[interruzioni]"><?php echo esc_textarea( $s['interruzioni'] ); ?></textarea><p class="description">Giorni in cui l'Albo on line non è stato consultabile, uno per riga: <code>gg/mm/aaaa</code> oppure <code>gg/mm/aaaa - gg/mm/aaaa</code>, con una nota facoltativa dopo <code>=</code>. Es. <code>03/02/2027 - 04/02/2027 = guasto del server</code>. Gli atti pubblicati in quei giorni vengono <strong>prorogati</strong> di altrettanti giorni e la proroga è indicata nella relata.</p></td></tr>
			<tr><th scope="row">Atti programmati</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[programmati]" value="1" <?php checked( $s['programmati'] ); ?>> Mostra al pubblico gli atti programmati, con la data di inizio e <strong>senza allegato</strong></label><p class="description">Se non è spuntato (consigliato), un atto con data di pubblicazione futura resta nascosto al pubblico e compare da solo il giorno di inizio. Chi accede al pannello lo vede comunque nella tabella, segnato come "Programmato".</p></td></tr>
			<tr><th scope="row"><label for="fo">Sito di riferimento per l'ora</label></th><td><input id="fo" type="url" class="regular-text" name="<?php echo esc_attr( $n ); ?>[fonte_ora]" value="<?php echo esc_attr( $s['fonte_ora'] ); ?>" placeholder="<?php echo esc_attr( PA_Albo_Pretorio::FONTE_ORA ); ?>"><p class="description">Sito da cui l'Albo legge ogni ora la data e l'ora esatta per correggere l'orologio del server. Predefinito: <code><?php echo esc_html( PA_Albo_Pretorio::FONTE_ORA ); ?></code> (INRIM, che realizza l'ora legale italiana). Se lasci vuoto si usa l'INRIM. Serve l'indirizzo di un <strong>sito web</strong> (https://…), non di un server NTP.</p></td></tr>
			<tr><th scope="row"><label for="fr">Sito di riserva per l'ora</label></th><td><input id="fr" type="url" class="regular-text" name="<?php echo esc_attr( $n ); ?>[fonte_ora_riserva]" value="<?php echo esc_attr( $s['fonte_ora_riserva'] ); ?>" placeholder="https://"><p class="description">Usato solo se il sito di riferimento non risponde. Predefinito: <code><?php echo esc_html( PA_Albo_Pretorio::FONTE_ORA_RISERVA ); ?></code>. Va bene qualsiasi sito <strong>https</strong> affidabile e sempre raggiungibile; lascia vuoto per non usare una riserva.</p></td></tr>
			<tr><th scope="row"><label for="ri">Primo numero di registro del <?php echo esc_html( $s['reg_anno'] ? $s['reg_anno'] : PA_Albo_Pretorio::adesso()->format( 'Y' ) ); ?></label></th><td><input type="hidden" name="<?php echo esc_attr( $n ); ?>[reg_anno]" value="<?php echo esc_attr( $s['reg_anno'] ); ?>"><input id="ri" type="number" min="1" name="<?php echo esc_attr( $n ); ?>[reg_inizio]" value="<?php echo esc_attr( $s['reg_inizio'] ); ?>"><p class="description">Serve solo se quest'anno avete già numerato altre pubblicazioni. Il numero è progressivo, unico per tutte le tabelle, e ogni anno riparte da 1.</p></td></tr>
			<tr><th scope="row">Atti conclusi</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[nascondi]" value="1" <?php checked( $s['nascondi'] ); ?>> Togli dall'elenco pubblico gli atti conclusi</label><p class="description">Se l'opzione è spenta resta visibile l'oggetto, senza il documento. Accendila se negli oggetti compaiono nomi di persone. Nel pannello gli atti restano sempre.</p></td></tr>
			<tr><th scope="row">Operatori</th><td><fieldset><legend class="screen-reader-text">Operatori</legend><?php $elenco( 'operatori' ); ?></fieldset><p class="description">Inseriscono gli atti, stampano le relate, consultano il registro. Se non scegli nessuno, possono farlo tutti quelli che modificano le tabelle.</p></td></tr>
			<tr><th scope="row">Responsabili dell'Albo</th><td><fieldset><legend class="screen-reader-text">Responsabili dell'Albo</legend><?php $elenco( 'responsabili' ); ?></fieldset><p class="description">In più annullano, sbloccano e confermano le date. Gli amministratori del sito possono sempre farlo.</p></td></tr>
			<tr><th scope="row"><label for="q">Qualifica del firmatario</label></th><td><input id="q" name="<?php echo esc_attr( $n ); ?>[qualifica]" value="<?php echo esc_attr( $s['qualifica'] ); ?>" class="regular-text"></td></tr>
			<tr><th scope="row"><label for="r">Nome del Responsabile della pubblicazione</label></th><td><input id="r" name="<?php echo esc_attr( $n ); ?>[responsabile]" value="<?php echo esc_attr( $s['responsabile'] ); ?>" class="regular-text"></td></tr>
			<tr><th scope="row"><label for="l">Luogo</label></th><td><input id="l" name="<?php echo esc_attr( $n ); ?>[luogo]" value="<?php echo esc_attr( $s['luogo'] ); ?>"></td></tr>
			<tr><th scope="row"><label for="ta">Tipo di atto nella relata</label></th><td><input id="ta" name="<?php echo esc_attr( $n ); ?>[tipo_atto]" value="<?php echo esc_attr( $s['tipo_atto'] ); ?>" class="regular-text"><p class="description">Es. <code>Deliberazione del Commissario Straordinario</code>, <code>Determinazione</code>. Nella relata diventa "… n. 12-2027".</p></td></tr>
			<tr><th scope="row"><label for="in">Dati dell'Ente nell'intestazione della relata</label></th><td><input id="in" name="<?php echo esc_attr( $n ); ?>[intestazione]" value="<?php echo esc_attr( $s['intestazione'] ); ?>" class="large-text"><p class="description">Indirizzo, C.F., PEC su una riga. Se vuoto si usano i dati del tema ItaliaWP3 (Dettagli), se presenti.</p></td></tr>
			<tr><th scope="row">Contatore visite</th><td><label><input type="checkbox" name="<?php echo esc_attr( $n ); ?>[visite]" value="1" <?php checked( $s['visite'] ); ?>> Mostra "Visite: N" in fondo ad articoli e schede di Amministrazione Trasparente</label></td></tr>
			<tr><th scope="row"><label for="rd">Vecchi indirizzi dell'Albo</label></th><td><textarea id="rd" rows="3" cols="60" name="<?php echo esc_attr( $n ); ?>[redirect]"><?php echo esc_textarea( $s['redirect'] ); ?></textarea><p class="description">Una riga per indirizzo, nella forma <code>/vecchio-indirizzo/ = /nuovo-indirizzo/</code>.</p></td></tr>
		</table><?php submit_button(); ?></form>
		<?php PA_Albo_Pretorio::box_orologio(); ?>
		<h2>Come funziona</h2>
		<ul style="list-style:disc;margin-left:20px">
			<li>Nella tabella inserisci numero, oggetto, <strong>data di pubblicazione</strong> e allegato. La <strong>data di ritiro</strong> si calcola da sola al salvataggio; per una durata diversa scrivi nella cella il numero di giorni (es. <code>45</code>).</li>
			<li>Il giorno della pubblicazione l'atto riceve il <strong>numero di registro</strong>. Fino a mezzanotte si può correggere; poi è <strong>bloccato</strong>.</li>
			<li>Per correggere un atto bloccato il responsabile usa <strong>Sblocca</strong> nella scheda dell'atto e scrive il motivo. Per ritirarlo usa <strong>Annulla</strong>, oppure scrive il motivo nella colonna ANNULLAMENTO della tabella, se c'è.</li>
			<li>Il documento si apre solo nel periodo di pubblicazione, anche conoscendone l'indirizzo. Se lo stesso file è usato in un'altra pagina pubblica del sito, da lì resta visibile.</li>
		</ul>
		<h2>Date da verificare</h2><p>Atti senza data di pubblicazione, con ritiro precedente alla pubblicazione o con un periodo più breve del previsto. Relata e avviso non si stampano finché la data non è corretta.</p>
		<?php self::anomalie(); ?></div>
		<?php
	}

	private static function anomalie() {
		$righe = array();
		foreach ( PA_Albo_Pretorio::tabelle() as $tid ) {
			PA_Albo_Sincronia::se_serve( $tid );
			foreach ( PA_Albo_Archivio::atti( $tid ) as $a ) {
				$p = PA_Albo_Pretorio::periodo_atto( $a );
				if ( ! $p ) { $righe[] = array( $a, 'manca la data di pubblicazione', '' ); }
				elseif ( $p['anomalia'] ) { $righe[] = array( $a, 'dal ' . PA_Albo_Pretorio::fmt( $p['start'] ) . ' al ' . PA_Albo_Pretorio::fmt( $p['base_end'] ) . ( $p['base_end'] < $p['start'] ? ' – il ritiro è precedente alla pubblicazione' : ' = ' . $p['effettivi'] . ' giorni, meno dei ' . $p['giorni'] . ' previsti' ), 'ritiro minimo: ' . PA_Albo_Pretorio::fmt( $p['calc_end'] ) ); }
			}
		}
		if ( ! $righe ) { echo '<p>Nessuna anomalia.</p>'; return; }
		echo '<table class="widefat striped"><thead><tr><th scope="col">Tabella</th><th scope="col">Atto</th><th scope="col">Periodo registrato</th><th scope="col">Secondo la regola</th></tr></thead><tbody>';
		foreach ( $righe as $r ) { echo '<tr><td>' . esc_html( $r[0]->tabella ) . '</td><td><a href="' . esc_url( self::link( $r[0]->id ) ) . '">' . esc_html( PA_Albo_Sincronia::testo( $r[0]->num ) ) . '</a></td><td>' . esc_html( $r[1] ) . '</td><td>' . esc_html( $r[2] ) . '</td></tr>'; }
		echo '</tbody></table>';
	}
}

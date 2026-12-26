<?php
/** Nuovo atto: caricamento del documento e pubblicazione programmata, senza aprire TablePress. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class PA_Albo_Nuovo {

	public static function init() { add_action( 'admin_post_pa_albo_nuovo', array( __CLASS__, 'salva_nuovo' ) ); }

	private static function puo() { return PA_Albo_Pretorio::puo( 'operatore' ) && current_user_can( 'upload_files' ); }

	/** Tipi di file ammessi per gli allegati dell'Albo. */
	public static function mime_albo() {
		return array( 'pdf' => 'application/pdf', 'p7m' => 'application/pkcs7-mime' );
	}

	public static function page_nuovo() {
		if ( ! self::puo() ) { return; }
		$uid  = get_current_user_id();
		$esito = get_transient( 'pa_albo_nuovo_' . $uid );
		if ( $esito ) { delete_transient( 'pa_albo_nuovo_' . $uid ); }
		$v = wp_parse_args( $esito['valori'] ?? array(), array( 'tabella' => '', 'numero' => '', 'data_atto' => '', 'pubblicazione' => PA_Albo_Pretorio::oggi()->format( 'Y-m-d' ), 'giorni' => '', 'oggetto' => '' ) );
		$tabelle = array();
		if ( class_exists( 'TablePress' ) ) {
			foreach ( PA_Albo_Pretorio::tabelle() as $tid ) {
				$t = TablePress::$model_table->load( intval( $tid ), false, false );
				if ( ! is_wp_error( $t ) ) { $tabelle[ $tid ] = $t['name']; }
			}
		}
		$s = PA_Albo_Pretorio::settings();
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
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="na-t">Tabella dell'Albo</label></th><td><select id="na-t" name="tabella"><?php foreach ( $tabelle as $tid => $nome ) : ?><option value="<?php echo esc_attr( $tid ); ?>" <?php selected( (string) $v['tabella'], (string) $tid ); ?>><?php echo esc_html( $nome . ' (ID ' . $tid . ')' ); ?></option><?php endforeach; ?></select></td></tr>
				<tr><th scope="row"><label for="na-n">Numero dell'atto</label></th><td><input id="na-n" name="numero" required class="regular-text" value="<?php echo esc_attr( $v['numero'] ); ?>" placeholder="es. 12-2027"></td></tr>
				<tr><th scope="row"><label for="na-d">Data dell'atto</label></th><td><input id="na-d" type="date" name="data_atto" value="<?php echo esc_attr( $v['data_atto'] ); ?>"></td></tr>
				<tr><th scope="row"><label for="na-o">Oggetto</label></th><td><textarea id="na-o" name="oggetto" required rows="3" class="large-text"><?php echo esc_textarea( $v['oggetto'] ); ?></textarea></td></tr>
				<tr><th scope="row"><label for="na-p">Data di pubblicazione</label></th><td><input id="na-p" type="date" name="pubblicazione" required value="<?php echo esc_attr( $v['pubblicazione'] ); ?>"><p class="description">Oggi per pubblicare subito; una data futura per <strong>programmare</strong> la pubblicazione.</p></td></tr>
				<tr><th scope="row"><label for="na-g">Giorni di pubblicazione</label></th><td><input id="na-g" type="number" min="1" max="999" name="giorni" value="<?php echo esc_attr( $v['giorni'] ); ?>" style="width:90px"> <span class="description">Lascia vuoto per il calcolo automatico (<?php echo intval( $s['giorni'] ); ?> giorni o secondo le regole per tipologia).</span></td></tr>
				<tr><th scope="row"><label for="na-f">Documento</label></th><td><input id="na-f" type="file" name="allegato" accept=".pdf,.p7m" required><p class="description">PDF oppure PDF firmato digitalmente (.p7m). Il file viene salvato in Media e la sua impronta SHA-256 viene registrata.</p></td></tr>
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
		$righe = array();
		foreach ( PA_Albo_Pretorio::tabelle() as $tid ) {
			PA_Albo_Sincronia::se_serve( $tid );
			foreach ( PA_Albo_Archivio::atti( $tid ) as $a ) {
				$p = PA_Albo_Pretorio::periodo_atto( $a );
				if ( $p && 'futuro' === $p['stato'] ) { $righe[] = array( $p['start'], $a, $p ); }
			}
		}
		echo '<h2>Atti programmati</h2>';
		if ( ! $righe ) { echo '<p>Nessun atto in attesa di pubblicazione.</p>'; return; }
		usort( $righe, function ( $a, $b ) { return $a[0] <=> $b[0]; } );
		echo '<p>Il documento non è accessibile al pubblico fino al primo giorno di pubblicazione.</p>';
		echo '<table class="widefat striped"><thead><tr><th scope="col">Tabella</th><th scope="col">Numero</th><th scope="col">Oggetto</th><th scope="col">Pubblicazione</th><th scope="col">Avviso</th></tr></thead><tbody>';
		foreach ( $righe as $r ) {
			list( , $a, $p ) = $r;
			$num = PA_Albo_Sincronia::testo( $a->num );
			echo '<tr><td>' . esc_html( $a->tabella ) . '</td><td>' . esc_html( $num ) . '</td><td>' . esc_html( PA_Albo_Sincronia::testo( $a->ogg ) ) . '</td><td>' . esc_html( 'dal ' . PA_Albo_Pretorio::fmt( $p['start'] ) . ' al ' . PA_Albo_Pretorio::fmt( $p['end'] ) ) . '</td><td>' . ( '' === PA_Albo_Relata::impedimento( $a, false, true ) ? '<a class="button button-small" target="_blank" rel="noopener" href="' . esc_url( PA_Albo_Relata::url_avviso( $a->id ) ) . '">Avviso<span class="screen-reader-text"> atto ' . esc_html( $num ) . '</span></a>' : '—' ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/** Salva il nuovo atto: carica il file in Media e aggiunge la riga in cima alla tabella. */
	public static function salva_nuovo() {
		check_admin_referer( 'pa_albo_nuovo' );
		if ( ! self::puo() ) { wp_die( 'Operazione non consentita.', '', array( 'response' => 403 ) ); }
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
		$ymd = function ( $x ) { $d = DateTimeImmutable::createFromFormat( '!Y-m-d', $x, PA_Albo_Pretorio::tz() ); return $d ?: null; };
		$pub = $ymd( $valori['pubblicazione'] );
		$del = $valori['data_atto'] ? $ymd( $valori['data_atto'] ) : null;
		if ( ! PA_Albo_Pretorio::is_albo( $valori['tabella'] ) || ! class_exists( 'TablePress' ) ) { $torna( 'errore', 'Scegli una tabella dell\'Albo.', $valori ); }
		if ( '' === $valori['numero'] || '' === trim( $valori['oggetto'] ) || ! $pub ) { $torna( 'errore', 'Compila numero, oggetto e data di pubblicazione.', $valori ); }
		PA_Albo_Sincronia::se_serve( $valori['tabella'] );
		if ( PA_Albo_Archivio::per_numero( $valori['tabella'], $valori['numero'] ) ) { $torna( 'errore', 'Nella tabella c\'è già un atto con il numero <strong>' . esc_html( $valori['numero'] ) . '</strong>.', $valori ); }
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
		$c   = PA_Albo_Pretorio::usa( $t['data'][0] ?? array() );
		$n   = count( $t['data'][0] );
		$riga = array_fill( 0, $n, '' );
		$celle = array( 'num' => $valori['numero'], 'delib' => $del ? PA_Albo_Pretorio::fmt( $del ) : '', 'start' => PA_Albo_Pretorio::fmt( $pub ), 'end' => $valori['giorni'], 'ogg' => $valori['oggetto'] );
		foreach ( $celle as $k => $testo ) { if ( null !== $c[ $k ] ) { $riga[ $c[ $k ] ] = $testo; } } // ritiro vuoto o numero di giorni: la data la scrive il plugin
		$riga[ $n - 1 ]      = '<a href="' . esc_url( $url ) . '">' . ( 'p7m' === $ext ? 'P7M' : 'PDF' ) . '</a>';
		array_splice( $t['data'], 1, 0, array( $riga ) );
		array_splice( $t['visibility']['rows'], 1, 0, array( 1 ) );
		$saved = TablePress::$model_table->save( $t ); // al salvataggio si calcolano data di ritiro e impronta
		if ( is_wp_error( $saved ) ) { $torna( 'errore', 'Salvataggio della tabella non riuscito.', $valori ); }

		$a = PA_Albo_Archivio::per_numero( $valori['tabella'], $valori['numero'] );
		if ( ! $a ) { $torna( 'errore', 'L\'atto è nella tabella ma non ancora nell\'archivio: apri "Atti e relate" per completare.', $valori ); }
		$p = PA_Albo_Pretorio::periodo_atto( $a );
		$quando = $p ? 'dal <strong>' . esc_html( PA_Albo_Pretorio::fmt( $p['start'] ) ) . '</strong> al <strong>' . esc_html( PA_Albo_Pretorio::fmt( $p['end'] ) ) . '</strong>' : '';
		$msg = 'Atto <strong>' . esc_html( $valori['numero'] ) . '</strong> inserito' . ( $a->registro_num ? ', registro n. <strong>' . (int) $a->registro_num . '/' . (int) $a->registro_anno . '</strong>' : '' ) . '. Pubblicazione ' . $quando . '. '
			. ( $p && 'futuro' === $p['stato'] ? '<strong>Programmato:</strong> resterà nascosto al pubblico fino al ' . esc_html( PA_Albo_Pretorio::fmt( $p['start'] ) ) . '. ' : '' )
			. ( $a->da_confermare ? '<strong>La data di pubblicazione è precedente a oggi:</strong> avviso e relata saranno disponibili dopo la conferma del responsabile. ' : '' )
			. ( '' === PA_Albo_Relata::impedimento( $a, false, true ) ? '<a href="' . esc_url( PA_Albo_Relata::url_avviso( $a->id ) ) . '" target="_blank">Stampa l\'avviso</a>.' : '' );
		// Per inserire l'atto successivo restano tabella, data e giorni.
		$torna( 'ok', $msg, array( 'tabella' => $valori['tabella'], 'pubblicazione' => $valori['pubblicazione'], 'giorni' => $valori['giorni'] ) );
	}
}

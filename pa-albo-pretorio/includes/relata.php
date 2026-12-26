<?php
/** Relata e avviso di pubblicazione (solo area riservata): si basano sull'archivio, non sulla tabella. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class PA_Albo_Relata {

	public static function init() { add_action( 'template_redirect', array( __CLASS__, 'mostra' ) ); }

	public static function url( $id ) { return add_query_arg( 'pa_relata', (int) $id, home_url( '/' ) ); }
	public static function url_avviso( $id ) { return add_query_arg( 'pa_avviso', (int) $id, home_url( '/' ) ); }

	/** @return string motivo per cui il documento non si può rilasciare, o stringa vuota. */
	public static function impedimento( $a, $controlla_file = false, $avviso = false ) {
		$p = PA_Albo_Pretorio::periodo_atto( $a );
		if ( ! $p ) { return 'Manca la data di pubblicazione.'; }
		if ( $p['anomalia'] ) { return 'Le date di pubblicazione sono da verificare.'; }
		if ( $a->da_confermare ) { return 'L\'atto è stato inserito dopo la data di pubblicazione indicata: serve la conferma del responsabile.'; }
		if ( $avviso ) { return ''; }
		if ( 'futuro' === $p['tempo'] ) { return 'La relata è disponibile dal primo giorno di pubblicazione. Per ora si può stampare l\'avviso.'; }
		if ( $p['annullamento'] && $p['annullamento']['data'] < $p['start'] ) { return 'L\'atto è stato annullato prima dell\'inizio della pubblicazione: non c\'è un periodo da attestare.'; }
		if ( 'importato' !== $a->origine && ! $a->registro_num ) { return 'Dati incompleti: servono numero, oggetto e allegato.'; }
		if ( $controlla_file && 'corso' === $p['stato'] ) {
			foreach ( PA_Albo_Archivio::file( $a->id ) as $f ) {
				$e = PA_Albo_File::controlla( $f );
				if ( 'diverso' === $e ) { return 'Un allegato non corrisponde più all\'impronta registrata.'; }
				if ( 'assente' === $e ) { return 'Un allegato non si trova più sul sito.'; }
			}
		}
		return '';
	}

	public static function mostra() {
		$avviso = ! empty( $_GET['pa_avviso'] );
		if ( empty( $_GET['pa_relata'] ) && ! $avviso ) { return; }
		$doc = $avviso ? 'Avviso di pubblicazione' : 'Relata di pubblicazione';
		if ( ! is_user_logged_in() ) { auth_redirect(); }
		if ( ! PA_Albo_Pretorio::puo( 'operatore' ) ) { wp_die( 'Non hai i permessi per stampare questo documento.', $doc, array( 'response' => 403 ) ); }
		if ( isset( $_GET['t'], $_GET['n'] ) && is_string( $_GET['t'] ) && is_string( $_GET['n'] ) ) { // indirizzi usati fino alla 2.6
			$a = PA_Albo_Archivio::per_numero( sanitize_text_field( wp_unslash( $_GET['t'] ) ), sanitize_text_field( rawurldecode( wp_unslash( $_GET['n'] ) ) ) );
		} else {
			$a = PA_Albo_Archivio::atto( absint( $avviso ? $_GET['pa_avviso'] : $_GET['pa_relata'] ) );
		}
		if ( ! $a ) { wp_die( 'Atto non trovato nell\'Albo Pretorio.', $doc, array( 'response' => 404 ) ); }
		PA_Albo_Sincronia::se_serve( $a->tabella );
		$a  = PA_Albo_Archivio::atto( $a->id );
		$no = self::impedimento( $a, true, $avviso );
		if ( '' !== $no ) { wp_die( esc_html( 'Documento non disponibile. ' . $no ), $doc, array( 'response' => 409 ) ); }
		$p        = PA_Albo_Pretorio::periodo_atto( $a );
		$in_corso = ( 'corso' === $p['stato'] ); // durante la pubblicazione: periodo previsto
		$futuro   = ( 'futuro' === $p['tempo'] );
		$ann      = $p['annullamento'];
		// Atto annullato durante la pubblicazione: il periodo effettivo termina il giorno dell'annullamento.
		$fine     = $p['end'];
		$totali   = $p['totali'];
		$ritirato = false;
		if ( $ann && $ann['data'] && $ann['data'] < $p['end'] ) {
			if ( $ann['data'] < $p['start'] ) {
				$ritirato = false; // annullato prima dell'inizio: qui arriva solo l'avviso
			} else {
				$fine     = $ann['data'];
				$totali   = intval( $p['start']->diff( $fine )->days ) + 1;
				$ritirato = true;
				$in_corso = false;
			}
		}

		$s        = PA_Albo_Pretorio::settings();
		$ente     = get_bloginfo( 'name' );
		$ind      = $s['intestazione'] ? $s['intestazione'] : trim( get_option( 'dettagli-indirizzo' ) . ' – ' . get_option( 'dettagli-cap' ) . ' ' . get_option( 'dettagli-citta' ), ' –' );
		$cf       = $s['intestazione'] ? '' : get_option( 'dettagli-cfpiva' );
		$pec      = $s['intestazione'] ? '' : get_option( 'dettagli-pec' );
		$logo_id  = get_theme_mod( 'custom_logo' );
		$logo     = $logo_id ? wp_get_attachment_image_url( $logo_id, 'medium' ) : '';
		$numero   = PA_Albo_Sincronia::testo( $a->num );
		$data_del = PA_Albo_Sincronia::testo( $a->delib );
		$oggetto  = PA_Albo_Sincronia::testo( $a->ogg );
		$file     = PA_Albo_Archivio::file( $a->id );
		$oggi     = PA_Albo_Pretorio::oggi();
		$sito     = preg_replace( '#^https?://#', '', home_url() );
		$dal      = '<strong>' . esc_html( PA_Albo_Pretorio::fmt( $p['start'] ) ) . '</strong>';
		$al       = '<strong>' . esc_html( PA_Albo_Pretorio::fmt( $fine ) ) . '</strong>' . ( $ritirato ? ' (giorno dell\'annullamento)' : '' );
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

		PA_Albo_Archivio::annota( $avviso ? 'avviso' : 'relata', $a->id, $a->tabella, $avviso ? '' : ( $in_corso ? 'Relata con periodo previsto' : 'Relata definitiva' ) );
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
<?php if ( $ann ) : ?><div class="avviso-ann">ATTO ANNULLATO<?php echo $ann['data'] ? ' IL ' . esc_html( PA_Albo_Pretorio::fmt( $ann['data'] ) ) : ''; ?></div><?php endif; ?>
<p><?php echo $testo; // phpcs:ignore -- già sanificato sopra ?></p>
<table>
	<?php if ( $a->registro_num ) : ?><tr><th scope="row">Registro dell'Albo</th><td>n. <?php echo (int) $a->registro_num . '/' . (int) $a->registro_anno; ?></td></tr><?php endif; ?>
	<tr><th scope="row">Atto</th><td><?php echo esc_html( $s['tipo_atto'] ); ?> n. <?php echo esc_html( $numero ); ?></td></tr>
	<?php if ( $data_del ) : ?><tr><th scope="row">Data dell'atto</th><td><?php echo esc_html( $data_del ); ?></td></tr><?php endif; ?>
	<tr><th scope="row">Oggetto</th><td><?php echo esc_html( $oggetto ); ?></td></tr>
	<tr><th scope="row">Periodo di pubblicazione<?php echo ( $in_corso || $futuro ) ? ' previsto' : ''; ?></th><td>dal <strong><?php echo esc_html( PA_Albo_Pretorio::fmt( $p['start'] ) ); ?></strong> al <strong><?php echo esc_html( PA_Albo_Pretorio::fmt( $fine ) ); ?></strong><?php echo $ritirato ? '<br><small>ritirato per annullamento; la scadenza prevista era il ' . esc_html( PA_Albo_Pretorio::fmt( $p['end'] ) ) . '</small>' : ''; ?></td></tr>
	<tr><th scope="row">Durata</th><td><?php echo intval( $totali ); ?> giorni (durata prevista: <?php echo intval( $p['giorni'] ); ?> giorni<?php echo $proroga ? '; proroga: ' . intval( $proroga ) . ( 1 === $proroga ? ' giorno' : ' giorni' ) : ''; ?>)</td></tr>
	<?php if ( $proroga ) : ?><tr><th scope="row">Interruzione del servizio di pubblicazione</th><td><?php
		$righe = array();
		foreach ( $p['interruzioni'] as $int ) {
			$righe[] = ( $int['dal'] == $int['al'] ? 'il ' . esc_html( PA_Albo_Pretorio::fmt( $int['dal'] ) ) : 'dal ' . esc_html( PA_Albo_Pretorio::fmt( $int['dal'] ) ) . ' al ' . esc_html( PA_Albo_Pretorio::fmt( $int['al'] ) ) ) . ( $int['nota'] ? ' (' . esc_html( $int['nota'] ) . ')' : '' );
		}
		echo implode( '<br>', $righe ) . '<br><small>Il periodo di pubblicazione è stato prorogato di altrettanti giorni.</small>';
	?></td></tr><?php endif; ?>
	<?php if ( $ann ) : ?><tr><th scope="row">Annullamento</th><td><?php echo $ann['data'] ? 'Atto annullato il <strong>' . esc_html( PA_Albo_Pretorio::fmt( $ann['data'] ) ) . '</strong>' : 'Atto annullato'; ?><?php echo $ann['motivo'] ? '<br>Motivazione: ' . esc_html( $ann['motivo'] ) : ''; ?></td></tr><?php endif; ?>
	<?php foreach ( $file as $f ) :
		$e     = PA_Albo_File::controlla( $f );
		$bytes = in_array( $e, array( 'ok', 'da_calcolare' ), true ) ? filesize( PA_Albo_File::disco( $f->percorso ) ) : 0;
		?>
	<tr><th scope="row">Documento pubblicato</th><td><?php echo esc_html( wp_basename( $f->percorso ? $f->percorso : (string) wp_parse_url( $f->url, PHP_URL_PATH ) ) ); ?><?php echo $bytes ? ' (' . esc_html( size_format( $bytes, $bytes < 1024 ? 0 : 1 ) ) . ')' : ''; ?></td></tr>
	<?php if ( 64 === strlen( $f->impronta ) ) : ?><tr><th scope="row">Impronta SHA-256</th><td class="hash"><?php echo esc_html( $f->impronta ); ?><?php if ( 'diverso' === $e ) : ?><br><span class="warn">Attenzione: il file presente oggi nel sito è diverso da quello pubblicato.</span><?php elseif ( 'assente' === $e ) : ?><br><span class="warn">Il file non è più presente nel sito: l'impronta è quella registrata alla pubblicazione.</span><?php endif; ?></td></tr><?php endif; ?>
	<?php endforeach; ?>
</table>
<div class="firma">
	<div><?php echo $s['luogo'] ? esc_html( $s['luogo'] ) . ', ' : ''; ?><?php echo esc_html( PA_Albo_Pretorio::fmt( $oggi ) ); ?></div>
	<div class="r"><?php echo esc_html( $s['qualifica'] ); ?><br><strong><?php echo esc_html( $s['responsabile'] ); ?></strong>
	<div class="linea">(firma)</div></div>
</div>
<div class="note"><?php if ( ! $avviso && $in_corso ) : ?>Attestazione rilasciata durante il periodo di pubblicazione, con indicazione del periodo previsto. Al termine della pubblicazione è disponibile la relata definitiva. <?php endif; ?><?php if ( $file && 64 === strlen( $file[0]->impronta ) ) : ?>L'impronta SHA-256 identifica in modo univoco il file pubblicato: si può verificare calcolandola sul file scaricato. <?php endif; ?>Documento generato dal sistema di gestione dell'Albo Pretorio on line il <?php echo esc_html( PA_Albo_Pretorio::fmt( $oggi ) ); ?>.</div>
</body></html>
		<?php
		exit;
	}
}

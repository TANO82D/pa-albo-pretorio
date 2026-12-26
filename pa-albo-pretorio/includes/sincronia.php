<?php
/**
 * Confronto fra la tabella TablePress e l'archivio, a ogni salvataggio e una volta al giorno.
 * Regola: fino a mezzanotte del primo giorno di pubblicazione si corregge liberamente; poi l'atto è bloccato.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class PA_Albo_Sincronia {

	const CAMPI = array( 'num', 'delib', 'start', 'end', 'ogg', 'allegato' );
	private static $in_corso = false;

	public static function init() {
		add_action( 'tablepress_event_saved_table', array( __CLASS__, 'dopo_salvataggio' ) );
		add_action( 'pa_albo_ogni_ora', array( __CLASS__, 'tutte' ) );
		add_filter( 'map_meta_cap', array( __CLASS__, 'permessi_tabella' ), 99, 4 );
	}

	/** Le tabelle dell'Albo le modifica solo chi è autorizzato; non si cancellano e non cambiano ID. */
	public static function permessi_tabella( $caps, $cap, $user_id, $args ) {
		if ( ! in_array( $cap, array( 'tablepress_edit_table', 'tablepress_delete_table', 'tablepress_edit_table_id' ), true ) ) { return $caps; }
		if ( empty( $args[0] ) || ! PA_Albo_Pretorio::is_albo( $args[0] ) ) { return $caps; }
		if ( 'tablepress_edit_table' !== $cap || ! PA_Albo_Pretorio::puo( 'operatore', $user_id ) ) { return array( 'do_not_allow' ); }
		return $caps;
	}

	public static function dopo_salvataggio( $tid ) {
		if ( self::$in_corso || ! PA_Albo_Pretorio::is_albo( $tid ) ) { return; }
		self::sincronizza( $tid );
	}

	public static function tutte() {
		if ( ! class_exists( 'TablePress' ) ) { return; }
		foreach ( PA_Albo_Pretorio::tabelle() as $tid ) { self::sincronizza( $tid ); }
		PA_Albo_File::completa_impronte();
		PA_Albo_File::scrivi_regole();
	}

	/** Al cambio di giorno (o al primo uso) allinea la tabella anche se il cron del sito non è partito. */
	public static function se_serve( $tid ) {
		$giorni = (array) get_option( 'pa_albo_giorno', array() );
		if ( ( $giorni[ $tid ] ?? '' ) !== PA_Albo_Pretorio::adesso()->format( 'Y-m-d' ) ) { self::sincronizza( $tid ); }
	}

	public static function righe( $data ) {
		$c   = PA_Albo_Pretorio::usa( $data[0] ?? array() );
		$out = array();
		foreach ( $data as $i => $row ) {
			if ( 0 === $i ) { continue; }
			$r = self::campi( $row, $c );
			$r['ann'] = null === $c['ann'] ? '' : self::testo( $row[ $c['ann'] ] ?? '' );
			if ( '' === self::testo( $r['num'] . $r['start'] . $r['ogg'] ) ) { continue; }
			$out[ $i ] = $r;
		}
		return $out;
	}

	public static function campi( $row, $c ) {
		$r = array();
		foreach ( self::CAMPI as $k ) {
			$i = 'allegato' === $k ? count( $row ) - 1 : $c[ $k ];
			$r[ $k ] = null === $i ? '' : (string) ( $row[ $i ] ?? '' );
		}
		return $r;
	}

	public static function testo( $x ) { return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( wp_strip_all_tags( (string) $x ), ENT_QUOTES, 'UTF-8' ) ) ); }

	private static function uguali( $a, $b ) {
		$a = (array) $a; $b = (array) $b;
		foreach ( self::CAMPI as $k ) { if ( trim( (string) $a[ $k ] ) !== trim( (string) $b[ $k ] ) ) { return false; } }
		return true;
	}

	/** Abbina le righe agli atti: prima le identiche, poi per numero, allegato, oggetto e data (solo se senza ambiguità). */
	public static function abbina( $righe, $atti ) {
		$esito = array();
		$firma = function ( $x ) { return implode( "\x1f", array_map( function ( $k ) use ( $x ) { return trim( (string) $x[ $k ] ); }, self::CAMPI ) ); };
		$pronti = array();
		foreach ( $atti as $k => $a ) { $pronti[ $firma( (array) $a ) ][] = $k; }
		foreach ( $righe as $i => $r ) {
			$f = $firma( $r );
			if ( ! empty( $pronti[ $f ] ) ) { $k = array_shift( $pronti[ $f ] ); $esito[ $i ] = $atti[ $k ]; unset( $atti[ $k ], $righe[ $i ] ); }
		}
		$chiavi = array(
			function ( $x ) { return self::testo( $x['num'] ); },
			function ( $x ) { return '' === trim( $x['allegato'] ) ? '' : trim( $x['allegato'] ); },
			function ( $x ) { $o = self::testo( $x['ogg'] ); return '' === $o ? '' : $o . '|' . self::testo( $x['start'] ); },
		);
		foreach ( $chiavi as $f ) {
			$pr = array(); $pa = array();
			foreach ( $righe as $i => $r ) { $v = $f( $r ); if ( '' !== $v ) { $pr[ 'k' . $v ][] = $i; } }
			foreach ( $atti as $k => $a ) { $v = $f( (array) $a ); if ( '' !== $v ) { $pa[ 'k' . $v ][] = $k; } }
			foreach ( $pr as $v => $ii ) {
				if ( 1 === count( $ii ) && isset( $pa[ $v ] ) && 1 === count( $pa[ $v ] ) ) {
					$esito[ $ii[0] ] = $atti[ $pa[ $v ][0] ];
					unset( $righe[ $ii[0] ], $atti[ $pa[ $v ][0] ] );
				}
			}
		}
		return array( $esito, $righe, $atti ); // abbinati, righe nuove, atti senza riga
	}

	private static function differenze( $prima, $dopo ) {
		$nomi = array( 'num' => 'numero', 'delib' => 'data dell\'atto', 'start' => 'pubblicazione', 'end' => 'ritiro', 'ogg' => 'oggetto', 'allegato' => 'allegato' );
		$out  = array();
		foreach ( self::CAMPI as $k ) {
			$a = trim( (string) $prima[ $k ] ); $b = trim( (string) $dopo[ $k ] );
			if ( $a !== $b ) { $out[] = $nomi[ $k ] . ': «' . $a . '» → «' . $b . '»'; }
		}
		return implode( '; ', $out );
	}

	public static function avvisa( $testo ) {
		$k = 'pa_albo_avvisi_' . get_current_user_id();
		$a = (array) get_transient( $k );
		$a = array_filter( $a );
		$a[] = $testo;
		set_transient( $k, array_values( array_unique( $a ) ), HOUR_IN_SECONDS );
	}

	/** Testo della cella ANNULLAMENTO per un atto. */
	public static function testo_ann( $a ) { return $a->annullato_il ? trim( mysql2date( 'd/m/Y', $a->annullato_il ) . ( $a->motivo ? ' – ' . $a->motivo : '' ) ) : ''; }

	public static function annulla( $a, $data, $motivo ) {
		$p = PA_Albo_Pretorio::periodo_atto( $a );
		PA_Albo_Archivio::aggiorna( $a->id, array( 'annullato_il' => $data, 'motivo' => $motivo, 'bloccato' => 1, 'sbloccato_il' => null, 'giorni' => $p ? $p['giorni'] : 0 ) );
		PA_Albo_Archivio::annota( 'annullato', $a->id, $a->tabella, 'Dal ' . mysql2date( 'd/m/Y', $data ) . '. Motivo: ' . $motivo );
	}

	public static function riapri( $a, $motivo = '' ) {
		$d = PA_Albo_Pretorio::parse_date( $a->start );
		PA_Albo_Archivio::aggiorna( $a->id, array( 'annullato_il' => null, 'motivo' => null, 'bloccato' => $d && $d < PA_Albo_Pretorio::oggi() ? 1 : 0 ) );
		PA_Albo_Archivio::annota( 'riaperto', $a->id, $a->tabella, 'Tolto l\'annullamento «' . self::testo_ann( $a ) . '».' . ( $motivo ? ' Motivo: ' . $motivo : '' ) );
	}

	/** Riporta nella cella ANNULLAMENTO, se la colonna c'è, ciò che risulta nell'archivio. */
	public static function scrivi_ann( $id ) {
		$a = PA_Albo_Archivio::atto( $id );
		if ( ! $a || self::$in_corso || ! class_exists( 'TablePress' ) || ! PA_Albo_Archivio::prendi( 'sinc' ) ) { return; }
		self::$in_corso = true;
		try {
			$t = TablePress::$model_table->load( $a->tabella, true, true );
			if ( ! is_wp_error( $t ) ) {
				list( $abb ) = self::abbina( self::righe( $t['data'] ), PA_Albo_Archivio::atti( $a->tabella ) );
				foreach ( $abb as $i => $x ) {
					if ( (int) $x->id === (int) $id && null !== PA_Albo_Pretorio::$c['ann'] ) { $t['data'][ $i ][ PA_Albo_Pretorio::$c['ann'] ] = self::testo_ann( $a ); TablePress::$model_table->save( $t ); break; }
				}
			}
		} finally { self::$in_corso = false; PA_Albo_Archivio::lascia( 'sinc' ); }
	}

	private static function nome( $a ) { $a = (array) $a; $n = self::testo( $a['num'] ); return 'atto ' . ( '' !== $n ? 'n. ' . $n : '«' . wp_html_excerpt( self::testo( $a['ogg'] ), 60, '…' ) . '»' ); }

	public static function sincronizza( $tid ) {
		if ( self::$in_corso || ! class_exists( 'TablePress' ) || empty( TablePress::$model_table ) ) { return false; }
		if ( ! PA_Albo_Archivio::prendi( 'sinc' ) ) { return false; }
		self::$in_corso = true;
		try { $ok = self::esegui( (string) $tid ); }
		finally { self::$in_corso = false; PA_Albo_Archivio::lascia( 'sinc' ); }
		return $ok;
	}

	private static function esegui( $tid ) {
		$t = TablePress::$model_table->load( $tid, true, true );
		if ( is_wp_error( $t ) || empty( $t['data'] ) ) { return false; }
		$oggi     = PA_Albo_Pretorio::adesso()->format( 'Y-m-d' );
		$viste    = (array) get_option( 'pa_albo_tabelle_viste', array() );
		$prima    = empty( $viste[ $tid ] ); // primo ingresso: gli atti già presenti sono "importati"
		$cambiata = false;

		// Le colonne che servono all'Albo non si possono togliere o rinominare in modo irriconoscibile.
		$mancanti = PA_Albo_Pretorio::colonne_mancanti( $t['data'][0] );
		$copia    = get_option( 'pa_albo_copia_' . $tid );
		if ( ! $prima && is_array( $copia ) && array_diff( $mancanti, $copia['mancanti'] ) ) {
			$t['data'] = $copia['data'];
			$t['visibility'] = $copia['visibility'];
			TablePress::$model_table->save( $t );
			PA_Albo_Archivio::annota( 'respinto', 0, $tid, 'Struttura della tabella: tolte le colonne ' . implode( ', ', $mancanti ) . '. Ripristinata l\'ultima versione valida.' );
			self::avvisa( 'Mancava una colonna necessaria all\'Albo (' . implode( ', ', $mancanti ) . '): è stata ripristinata l\'ultima versione valida della tabella.' );
			return true;
		}

		$c      = PA_Albo_Pretorio::usa( $t['data'][0] );
		$ultima = count( $t['data'][0] ) - 1;

		// Data di ritiro: calcolata se vuota, o dal numero di giorni scritto nella cella.
		foreach ( $t['data'] as $i => $row ) {
			if ( 0 === $i || null === $c['end'] ) { continue; }
			$nuova = PA_Albo_Pretorio::ritiro( $row[ $c['start'] ] ?? '', $row[ $c['end'] ] ?? '', $row[ $c['ogg'] ] ?? '' );
			if ( null !== $nuova ) { $t['data'][ $i ][ $c['end'] ] = $nuova; $cambiata = true; }
		}

		list( $abbinati, $nuove, $orfani ) = self::abbina( self::righe( $t['data'] ), PA_Albo_Archivio::atti( $tid ) );
		$righe = self::righe( $t['data'] );

		$ripristina = function ( $i, $a ) use ( &$t, $c, $ultima ) {
			foreach ( self::CAMPI as $k ) {
				$col = 'allegato' === $k ? $ultima : $c[ $k ];
				if ( null !== $col ) { $t['data'][ $i ][ $col ] = $a->$k; }
			}
			if ( null !== $c['ann'] ) { $t['data'][ $i ][ $c['ann'] ] = self::testo_ann( $a ); }
		};

		// Colonna ANNULLAMENTO: la prima volta che compare si prende per buono ciò che contiene.
		$ann_viste = (array) get_option( 'pa_albo_ann_viste', array() );
		$ann_vista = ! empty( $ann_viste[ $tid ] );
		$resp      = PA_Albo_Pretorio::puo( 'responsabile' );

		foreach ( $abbinati as $i => $a ) {
			$r = $righe[ $i ];
			if ( null !== $c['ann'] && $r['ann'] !== self::testo( self::testo_ann( $a ) ) ) {
				$n = PA_Albo_Pretorio::leggi_annullamento( $r['ann'] );
				if ( $n && ( $resp || ! $ann_vista || ( ! $a->bloccato && ! $a->annullato_il ) ) ) {
					self::annulla( $a, $n['data'] ? $n['data']->format( 'Y-m-d' ) : $oggi, $n['motivo'] );
				} elseif ( ! $n && $ann_vista && $resp ) {
					self::riapri( $a );
				} elseif ( $ann_vista ) {
					PA_Albo_Archivio::annota( 'respinto', $a->id, $tid, 'Annullamento non ammesso: «' . self::testo_ann( $a ) . '» → «' . $r['ann'] . '»' );
					self::avvisa( ucfirst( self::nome( $a ) ) . ': l\'annullamento lo può scrivere o togliere solo il responsabile dell\'Albo.' );
				}
				$a = PA_Albo_Archivio::atto( $a->id );
				$t['data'][ $i ][ $c['ann'] ] = self::testo_ann( $a );
				$cambiata = true;
			}
			if ( ! self::uguali( $r, $a ) ) {
				if ( $a->bloccato ) {
					$ripristina( $i, $a );
					$cambiata = true;
					PA_Albo_Archivio::annota( 'respinto', $a->id, $tid, 'Modifica non ammessa: ' . self::differenze( (array) $a, $r ) );
					self::avvisa( ucfirst( self::nome( $a ) ) . ': è già pubblicato, la modifica non è stata applicata. Per correggerlo serve lo sblocco del responsabile (Albo Pretorio › Atti e relate).' );
				} else {
					$dati = array_intersect_key( $r, array_flip( self::CAMPI ) );
					// Un atto già in Albo non può essere spostato a una data precedente a oggi senza conferma.
					$n = PA_Albo_Pretorio::parse_date( $r['start'] );
					if ( 'importato' !== $a->origine && self::testo( $r['start'] ) !== self::testo( $a->start ) && $n && $n->format( 'Y-m-d' ) < $oggi ) { $dati['da_confermare'] = 1; }
					if ( $n && $n->format( 'Y-m-d' ) >= $oggi ) { $dati['da_confermare'] = 0; }
					$dati['giorni'] = PA_Albo_Pretorio::durata( $r['ogg'] );
					PA_Albo_Archivio::aggiorna( $a->id, $dati );
					PA_Albo_Archivio::annota( 'modificato', $a->id, $tid, self::differenze( (array) $a, $r ) );
					PA_Albo_File::registra( $a->id, $r['allegato'] );
				}
			}
			// Un atto in pubblicazione non si può nascondere.
			if ( $a->bloccato && ! $a->annullato_il && isset( $t['visibility']['rows'][ $i ] ) && ! $t['visibility']['rows'][ $i ] ) {
				$p = PA_Albo_Pretorio::periodo_atto( $a );
				if ( $p && 'corso' === $p['stato'] ) {
					$t['visibility']['rows'][ $i ] = 1;
					$cambiata = true;
					PA_Albo_Archivio::annota( 'respinto', $a->id, $tid, 'La riga era stata nascosta durante la pubblicazione: di nuovo visibile.' );
					self::avvisa( ucfirst( self::nome( $a ) ) . ': è in pubblicazione, non si può nascondere.' );
				}
			}
		}

		$impronte = $prima ? (array) get_option( 'pa_albo_impronte', array() ) : array(); // registrate dalle versioni 2.5 e 2.6
		foreach ( $nuove as $i => $r ) {
			$d    = PA_Albo_Pretorio::parse_date( $r['start'] );
			$dopo = ! $prima && $d && $d->format( 'Y-m-d' ) < $oggi;
			$imp  = $prima && ( ! $d || $d->format( 'Y-m-d' ) < $oggi ); // quelli non ancora iniziati avranno il numero di registro
			$id   = PA_Albo_Archivio::inserisci( array_merge( array_intersect_key( $r, array_flip( self::CAMPI ) ), array(
				'tabella' => $tid, 'giorni' => PA_Albo_Pretorio::durata( $r['ogg'] ), 'visto_il' => PA_Albo_Pretorio::adesso()->format( 'Y-m-d H:i:s' ),
				'origine' => $imp ? 'importato' : 'inserito', 'da_confermare' => $dopo ? 1 : 0,
				'download' => $prima ? PA_Albo_Pretorio::download_vecchi( $tid, self::testo( $r['num'] ) ) : 0,
			) ) );
			if ( ! $id ) { continue; }
			PA_Albo_File::registra( $id, $r['allegato'], ! $prima, $prima ? ( $impronte[ $tid . '|' . trim( wp_strip_all_tags( $r['num'] ) ) ] ?? null ) : null );
			PA_Albo_Archivio::annota( $prima ? 'importato' : 'inserito', $id, $tid, 'N. ' . self::testo( $r['num'] ) . ', dal ' . self::testo( $r['start'] ) . ' al ' . self::testo( $r['end'] ) . ': ' . self::testo( $r['ogg'] ) );
			$n = PA_Albo_Pretorio::leggi_annullamento( $r['ann'] );
			if ( $n ) {
				self::annulla( PA_Albo_Archivio::atto( $id ), $n['data'] ? $n['data']->format( 'Y-m-d' ) : $oggi, $n['motivo'] );
				$t['data'][ $i ][ $c['ann'] ] = self::testo_ann( PA_Albo_Archivio::atto( $id ) );
				$cambiata = true;
			}
			if ( $dopo ) { self::avvisa( ucfirst( self::nome( $r ) ) . ': la data di pubblicazione è precedente a oggi. La relata sarà disponibile dopo la conferma del responsabile.' ); }
		}

		foreach ( $orfani as $a ) {
			$p     = PA_Albo_Pretorio::periodo_atto( $a );
			$stato = $p ? $p['tempo'] : '';
			if ( $a->bloccato && 'corso' === $stato ) {
				$t['data'][] = array_fill( 0, $ultima + 1, '' );
				$i = count( $t['data'] ) - 1;
				$t['visibility']['rows'][ $i ] = 1;
				$ripristina( $i, $a );
				$cambiata = true;
				PA_Albo_Archivio::annota( 'respinto', $a->id, $tid, 'Riga cancellata durante la pubblicazione: rimessa nella tabella.' );
				self::avvisa( ucfirst( self::nome( $a ) ) . ': è in pubblicazione, la riga cancellata è stata rimessa in fondo alla tabella. Per ritirarlo serve l\'annullamento.' );
				continue;
			}
			$dati = array( 'tolto' => 1 );
			if ( $a->registro_num && 'corso' === $stato && ! $a->annullato_il ) { $dati += array( 'annullato_il' => $oggi, 'motivo' => 'Riga tolta dalla tabella nel periodo in cui era ancora modificabile.' ); }
			PA_Albo_Archivio::aggiorna( $a->id, $dati );
			PA_Albo_Archivio::annota( 'tolto', $a->id, $tid, 'Riga tolta dalla tabella' . ( isset( $dati['motivo'] ) ? ': l\'atto risulta annullato' : '' ) . '.' );
		}

		if ( $cambiata ) { TablePress::$model_table->save( $t ); }
		if ( $ann_vista !== ( null !== $c['ann'] ) ) { $ann_viste[ $tid ] = null !== $c['ann'] ? 1 : 0; update_option( 'pa_albo_ann_viste', $ann_viste, false ); }
		self::numera_e_blocca( $tid, $oggi );

		update_option( 'pa_albo_copia_' . $tid, array( 'data' => $t['data'], 'visibility' => $t['visibility'], 'mancanti' => $mancanti ), false );
		if ( $prima ) { $viste[ $tid ] = PA_Albo_Pretorio::adesso()->format( 'Y-m-d H:i:s' ); update_option( 'pa_albo_tabelle_viste', $viste, false ); }
		$giorni = (array) get_option( 'pa_albo_giorno', array() );
		if ( ( $giorni[ $tid ] ?? '' ) !== $oggi ) { $giorni[ $tid ] = $oggi; update_option( 'pa_albo_giorno', $giorni, false ); }
		PA_Albo_File::scrivi_regole();
		return true;
	}

	/** Dà il numero di registro agli atti in pubblicazione e blocca quelli iniziati prima di oggi. */
	public static function numera_e_blocca( $tid, $oggi ) {
		foreach ( PA_Albo_Archivio::atti( $tid ) as $a ) {
			if ( $a->bloccato || $a->da_confermare || $a->annullato_il ) { continue; }
			$p = PA_Albo_Pretorio::periodo_atto( $a );
			if ( ! $p || $p['anomalia'] || 'futuro' === $p['stato'] || ! PA_Albo_Archivio::file( $a->id ) ) { continue; }
			if ( '' === self::testo( $a->num ) || '' === self::testo( $a->ogg ) ) { continue; }
			if ( ! $a->registro_num && 'importato' !== $a->origine ) {
				$n = PA_Albo_Archivio::assegna_numero( $a->id );
				if ( ! $n ) { continue; }
				PA_Albo_Archivio::annota( 'pubblicato', $a->id, $tid, 'Numero di registro ' . $n . ', dal ' . PA_Albo_Pretorio::fmt( $p['start'] ) . ' al ' . PA_Albo_Pretorio::fmt( $p['end'] ) . '. ' . PA_Albo_File::elenco_impronte( $a->id ) );
			}
			if ( $p['start']->format( 'Y-m-d' ) < $oggi && ( ! $a->sbloccato_il || $a->sbloccato_il < $oggi ) ) {
				PA_Albo_Archivio::aggiorna( $a->id, array( 'bloccato' => 1, 'sbloccato_il' => null, 'giorni' => $p['giorni'] ) );
				if ( 'importato' !== $a->origine || $a->sbloccato_il ) { PA_Albo_Archivio::annota( 'bloccato', $a->id, $tid, PA_Albo_File::elenco_impronte( $a->id ) ); }
			}
		}
	}
}

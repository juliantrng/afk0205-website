<?php
/**
 * Mail-Eingang: Text einer Berichts-Mail strukturieren.
 *
 * Reine Textverarbeitung ohne WordPress-Abhängigkeiten (dadurch testbar):
 * Betreff → Titel, Anrede/Grußformel/Signatur/zitierter Verlauf weg, Angaben wie
 * „Text: …“ oder „Fotos: …“ in Felder, Datum, Kategorie und Feuerwehren erkennen.
 * Der Wortlaut des Berichts bleibt unverändert.
 */

defined( 'ABSPATH' ) || exit;

if ( ! defined( 'DAY_IN_SECONDS_AFK' ) ) {
	define( 'DAY_IN_SECONDS_AFK', 86400 );
}

/**
 * Für Vergleiche: klein, Umlaute ausgeschrieben, Akzente weg, Leerraum vereinheitlicht.
 *
 * @param string $s Text.
 * @return string
 */
function afk_mp_norm( $s ) {
	$s = mb_strtolower( (string) $s, 'UTF-8' );
	$s = strtr(
		$s,
		array(
			'ä' => 'ae',
			'ö' => 'oe',
			'ü' => 'ue',
			'ß' => 'ss',
			'é' => 'e',
			'è' => 'e',
			'á' => 'a',
			'à' => 'a',
			'ó' => 'o',
			'í' => 'i',
			'ú' => 'u',
			'č' => 'c',
			'š' => 's',
			'ž' => 'z',
		)
	);
	return trim( preg_replace( '/\s+/u', ' ', $s ) );
}

/**
 * Betreff zu Titel: Präfixe wie AW:, WG:, „Bericht:“ und [EXTERN] entfernen.
 *
 * @param string $betreff Betreff.
 * @return string
 */
function afk_mp_titel_aus_betreff( $betreff ) {
	$t = trim( (string) $betreff );
	$t = preg_replace( '/\[(extern|external|ext|spam)[^\]]*\]\s*/iu', '', $t );
	$praefix = '/^\s*(aw|re|antw|wg|fw|fwd|wtr|weitergeleitet|einsatzbericht|übungsbericht|uebungsbericht|pressebericht|presseaussendung|presse|bericht|beitrag|homepage|website|webseite|hp|info)\s*[:\-–|]\s*/iu';
	$alt     = null;
	while ( $alt !== $t ) {
		$alt = $t;
		$t   = preg_replace( $praefix, '', $t );
	}
	$t = trim( $t, " \t-–:|" );
	// „Bericht Fahrzeugbergung …“, „Einsatzbericht vom Brand …“ → ohne „Bericht“.
	$ohne = preg_replace( '/^(einsatz|übungs|uebungs|presse)?bericht(e)?\s+((vom|von|zum|zur|über|ueber|der|die|das)\s+)?/iu', '', $t );
	if ( $ohne !== $t && preg_match( '/^\S+\s+\S+/u', $ohne ) ) {
		$t = mb_strtoupper( mb_substr( $ohne, 0, 1, 'UTF-8' ), 'UTF-8' ) . mb_substr( $ohne, 1, null, 'UTF-8' );
	}
	return preg_replace( '/\s+/u', ' ', $t );
}

/**
 * Ist ein Titel zu allgemein, um ihn zu übernehmen?
 *
 * @param string $t Titel.
 * @return bool
 */
function afk_mp_titel_generisch( $t ) {
	$n = afk_mp_norm( $t );
	if ( mb_strlen( $n, 'UTF-8' ) < 6 ) {
		return true;
	}
	return (bool) preg_match( '/^(bericht|berichte|fotos?|bilder|neuer bericht|bericht (und|mit|\+) (fotos|bildern|bilder)|bericht fuer (die )?(homepage|website|hp)|fuer (die )?(homepage|website|hp)|homepage|website|ohne betreff|kein betreff|no subject)[\s!.]*$/u', $n );
}

/**
 * Zitierten Verlauf erkennen: Kopfblock „Von: … Betreff: …“ (deutsch/englisch),
 * „-----Ursprüngliche Nachricht-----“, „Am … schrieb …:“.
 *
 * @param string $text Text.
 * @param int    $ab   Ab welchem Zeichen gesucht wird.
 * @return array|null array( 'start' => int, 'ende' => int, 'von' => string )
 */
function afk_mp_kopfblock( $text, $ab = 0 ) {
	$muster = array(
		// Outlook/Exchange: Von:/From: … bis Betreff:/Subject:.
		'/^[ \t>*]*(?:von|from)\s*:[ \t]*(.*)\R(?:[ \t>*]*.*\R){0,8}?[ \t>*]*(?:betreff|subject)\s*:.*(?:\R|$)/imu',
		// Trennlinien.
		'/^[ \t>]*-{2,}\s*(?:urspr(?:ü|ue)ngliche nachricht|original message|forwarded message|weitergeleitete nachricht|nachricht weitergeleitet)\s*-{2,}.*(?:\R|$)/imu',
		// Apple/Gmail.
		'/^[ \t>]*(?:am|on)\s.{4,120}?(?:schrieb|wrote)\s*(.*?):\s*(?:\R|$)/imu',
		'/^[ \t>]*(?:anfang der weitergeleiteten nachricht|begin forwarded message)\s*:\s*(?:\R|$)/imu',
	);
	$best = null;
	foreach ( $muster as $m ) {
		if ( preg_match( $m, $text, $treffer, PREG_OFFSET_CAPTURE, $ab ) ) {
			$start = $treffer[0][1];
			if ( null === $best || $start < $best['start'] ) {
				$best = array(
					'start' => $start,
					'ende'  => $start + strlen( $treffer[0][0] ),
					'von'   => isset( $treffer[1][0] ) ? trim( $treffer[1][0] ) : '',
				);
			}
		}
	}
	if ( null === $best ) {
		return null;
	}
	// Bei Trennlinien folgt meist noch der Kopf (Von:/Gesendet:/Betreff:) – mitnehmen.
	$rest = substr( $text, $best['ende'] );
	if ( preg_match( '/^\s*(?:[ \t>*]*(?:von|from|gesendet|sent|datum|date|an|to|cc|betreff|subject)\s*:.*\R){1,8}/iu', $rest, $kopf ) ) {
		if ( '' === $best['von'] && preg_match( '/^[ \t>*]*(?:von|from)\s*:\s*(.*)$/imu', $kopf[0], $v ) ) {
			$best['von'] = trim( $v[1] );
		}
		$best['ende'] += strlen( $kopf[0] );
	}
	return $best;
}

/**
 * „Max Muster <max@ff.at>“ → array( Name, Adresse ).
 *
 * @param string $s Angabe.
 * @return string[]
 */
function afk_mp_absender_zerlegen( $s ) {
	$s = trim( preg_replace( '/^mailto:/i', '', (string) $s ) );
	if ( preg_match( '/^"?([^"<\[]*?)"?\s*[<\[](?:mailto:)?([^>\]\s]+@[^>\]\s]+)[>\]]/u', $s, $m ) ) {
		return array( trim( $m[1] ), strtolower( $m[2] ) );
	}
	if ( preg_match( '/([^\s<>]+@[^\s<>]+)/', $s, $m ) ) {
		return array( '', strtolower( trim( $m[1], '.,;' ) ) );
	}
	return array( trim( $s ), '' );
}

/**
 * Grußformel am Ende (eigene Zeile).
 *
 * @param string $zeile Zeile.
 * @return bool
 */
function afk_mp_ist_gruss( $zeile ) {
	$z = afk_mp_norm( trim( $zeile, " \t*_" ) );
	if ( '' === $z || mb_strlen( $z, 'UTF-8' ) > 60 ) {
		return false;
	}
	return (bool) preg_match(
		'/^(mit |m\. |mit dem |mit einem )?((freundlich|kameradschaftlich|best|lieb|herzlich|schoen|viel|sonnig|feuerwehr)[a-z]*\s+)*(gruess?e?n?|gruessen|grussen|gruss|gruß)\b.*$|^(lg|glg|mfg|vg|bg|mlg|lgr|kg)\b[\s,!.]*.{0,40}$|^gut wehr\b.*$|^danke( schoen| dir| euch)?( und| \+)? ?(lg|gruesse|gruss)?[\s,!.]*$|^(cheers|regards|best regards)\b.*$/u',
		$z
	);
}

/**
 * Zeilen, die Mail-Programme anhängen.
 *
 * @param string $zeile Zeile.
 * @return bool
 */
function afk_mp_ist_mailfuss( $zeile ) {
	return (bool) preg_match( '/^\s*(gesendet (von|mit|aus)|von meinem (iphone|ipad|smartphone|samsung|handy|huawei)|sent from|get outlook for|outlook für|holen sie sich outlook|diese (e-?mail|nachricht) (wurde|ist))/iu', $zeile );
}

/**
 * Text einer Mail (oder eines Word-Dokuments) strukturieren.
 *
 * @param array $mail {
 *     @type string $betreff    Betreff (leer bei Word-Dokument).
 *     @type string $text       Nur-Text-Inhalt.
 *     @type string $von_name   Anzeigename des Absenders.
 *     @type string $von_mail   Adresse des Absenders.
 *     @type int    $empfangen  Zeitstempel (Empfang).
 *     @type array  $wehren     Liste array( 'id' => int, 'muster' => string[] (normiert), 'domains' => string[] ).
 *     @type bool   $ist_mail   false für Word-Dokumente (keine Mail-Bereinigung am Anfang).
 * }
 * @return array
 */
function afk_mp_parse( array $mail ) {
	$mail = array_merge(
		array(
			'betreff'   => '',
			'text'      => '',
			'von_name'  => '',
			'von_mail'  => '',
			'empfangen' => time(),
			'wehren'    => array(),
			'ist_mail'  => true,
		),
		$mail
	);

	$hinweise = array();
	$text     = str_replace( array( "\r\n", "\r", "\xC2\xA0", "\xE2\x80\x8B", "\xEF\xBB\xBF" ), array( "\n", "\n", ' ', '', '' ), (string) $mail['text'] );
	$text     = preg_replace( '/[ \t]+$/m', '', $text );
	// Platzhalter eingebetteter Bilder.
	$text = preg_replace( '/^\s*\[(cid:[^\]]*|image\d*\.[a-z]{3,4}|bild\d*|image|grafik)\]\s*$/imu', '', $text );
	$text = preg_replace( '/\[cid:[^\]]*\]/iu', '', $text );

	$von_name = trim( (string) $mail['von_name'] );
	$von_mail = strtolower( trim( (string) $mail['von_mail'] ) );

	// Weitergeleitet: Inhalt unter dem ersten Kopfblock ist der eigentliche Bericht.
	$weitergeleitet = (bool) preg_match( '/^\s*(wg|fw|fwd|wtr)\s*:/iu', (string) $mail['betreff'] );
	$kopf           = afk_mp_kopfblock( $text );
	if ( $kopf && $mail['ist_mail'] ) {
		$davor = trim( substr( $text, 0, $kopf['start'] ) );
		$davor_ohne_gruss = trim( preg_replace( '/^.*\b(anbei|weitergeleitet|zur info|fyi|siehe unten|bitte|danke)\b.*$/imu', '', $davor ) );
		// Weiterleitung: oben steht wenig (oder nur ein Begleitsatz) – dann zählt der Teil darunter.
		if ( $weitergeleitet || mb_strlen( $davor, 'UTF-8' ) < 160 || mb_strlen( $davor_ohne_gruss, 'UTF-8' ) < 40 ) {
			if ( '' !== $davor ) {
				$hinweise[] = 'Begleittext der Weiterleitung: „' . afk_mp_kurz( $davor, 200 ) . '“';
			}
			list( $n, $a ) = afk_mp_absender_zerlegen( $kopf['von'] );
			if ( $n || $a ) {
				$von_name = $n ? $n : $von_name;
				$von_mail = $a ? $a : $von_mail;
			}
			$text = substr( $text, $kopf['ende'] );
			// Älterer Verlauf darunter fällt weg.
			$weiter = afk_mp_kopfblock( $text );
			if ( $weiter ) {
				$text = substr( $text, 0, $weiter['start'] );
			}
		} else {
			// Antwort: alles ab dem zitierten Verlauf weg.
			$text = $davor;
		}
	}
	// Zitierte Zeilen („> …“).
	$text = preg_replace( '/^\s*>.*$/m', '', $text );

	$zeilen = explode( "\n", $text );

	// Zeilen, die nur einen Link enthalten („Fotos: https://we.tl/…“) – die Links wertet der Mail-Eingang aus.
	foreach ( $zeilen as $i => $z ) {
		if ( preg_match( '#^\s*([^:]{0,50}[:\-–]\s*)?<?https?://\S+>?\s*$#u', $z ) ) {
			$zeilen[ $i ] = '';
		}
	}

	// Felder in eigenen Zeilen.
	$felder = array(
		'verfasser'  => '',
		'einheit'    => '',
		'bildquelle' => '',
		'titel'      => '',
		'datum'      => '',
		'weitere'    => '',
		'beteiligt'  => '',
	);
	$feld_muster = array(
		'titel'      => '/^\s*(titel|überschrift|ueberschrift|headline)\s*[:=]\s*(.+)$/iu',
		'verfasser'  => '/^\s*(text|bericht|verfasser(in)?|autor(in)?|bericht verfasst von|verfasst von|textquelle)\s*[:=]\s*(.+)$/iu',
		'bildquelle' => '/^\s*(fotos?|bilder?|bildquelle|bildnachweis|bildrechte|fotonachweis|fotocredit|foto ?credits?|fotograf(in)?|©|\(c\))\s*[:=©]?\s*(.+)$/iu',
		'datum'      => '/^\s*(datum|einsatzdatum|übungsdatum|uebungsdatum|wann)\s*[:=]\s*(.+)$/iu',
		'weitere'    => '/^\s*(weitere (einsatz)?kräfte|weitere kraefte|weitere einsatzkraefte|ebenfalls (im einsatz|vor ort)|außerdem (im einsatz|vor ort)|ausserdem (im einsatz|vor ort)|weitere organisationen)\s*[:=]\s*(.+)$/iu',
		'beteiligt'  => '/^\s*((beteiligte|eingesetzte|alarmierte) (feuerwehren|wehren|einheiten|kräfte|kraefte)|feuerwehren|im einsatz|alarmiert)\s*[:=]\s*(.+)$/iu',
	);
	foreach ( $zeilen as $i => $z ) {
		foreach ( $feld_muster as $feld => $m ) {
			if ( preg_match( $m, $z, $t ) ) {
				$wert = trim( end( $t ), " \t*_" );
				if ( '' === $wert ) {
					continue;
				}
				// „Fotos: siehe Anhang“ ist keine Bildquelle; lange Zeilen sind Fließtext.
				if ( 'bildquelle' === $feld && ( preg_match( '/anhang|anbei|beigef|folgen|siehe|im link|wetransfer/iu', $wert ) || mb_strlen( $wert, 'UTF-8' ) > 80 ) ) {
					continue;
				}
				if ( 'verfasser' === $feld && mb_strlen( $wert, 'UTF-8' ) > 80 ) {
					continue;
				}
				if ( '' === $felder[ $feld ] ) {
					$felder[ $feld ] = $wert;
				}
				$zeilen[ $i ] = "\x00";
				break;
			}
		}
	}

	// Ende: Mail-Fuß, Signaturtrenner, Grußformel → abschneiden, Name danach merken.
	$signatur = array();
	$n        = count( $zeilen );
	$schnitt  = $n;
	for ( $i = 0; $i < $n; $i++ ) {
		$z = $zeilen[ $i ];
		if ( afk_mp_ist_mailfuss( $z ) || preg_match( '/^\s*--\s*$|^\s*_{5,}\s*$/', $z ) ) {
			$schnitt = $i;
			break;
		}
		if ( $mail['ist_mail'] && afk_mp_ist_gruss( $z ) && $i > 0 ) {
			$schnitt  = $i;
			$signatur = array_slice( $zeilen, $i + 1, 6 );
			// „LG Max“ – Name in derselben Zeile.
			if ( preg_match( '/^\s*(lg|glg|mfg|vg|bg|liebe grüße|lg,)\s*,?\s+(\p{Lu}[\p{L}\-]+(\s+\p{Lu}[\p{L}\-]+)*)\s*$/iu', $z, $m ) && preg_match( '/^\p{Lu}/u', $m[2] ) ) {
				array_unshift( $signatur, $m[2] );
			}
			break;
		}
	}
	$zeilen = array_slice( $zeilen, 0, $schnitt );

	// Signatur auswerten: erste Zeile Name, nächste Zeile Funktion/Feuerwehr.
	$sig_name    = '';
	$sig_einheit = '';
	foreach ( $signatur as $s ) {
		$s = trim( $s, " \t*_|" );
		if ( '' === $s || "\x00" === $s ) {
			continue;
		}
		if ( preg_match( '/@|https?:|www\.|\+?\d[\d \/\-]{6,}|^(tel|mobil|handy|fax|e-?mail)\b/iu', $s ) ) {
			break;
		}
		if ( '' === $sig_name ) {
			if ( mb_strlen( $s, 'UTF-8' ) <= 50 && preg_match( '/\p{Lu}/u', $s ) && ! preg_match( '/[.!?]$/u', $s ) ) {
				$sig_name = $s;
				continue;
			}
			break;
		}
		if ( mb_strlen( $s, 'UTF-8' ) <= 80 ) {
			$sig_einheit = $s;
		}
		break;
	}

	// Anfang: Anrede weg.
	$zeilen = array_values(
		array_filter(
			$zeilen,
			function ( $z ) {
				return "\x00" !== $z;
			}
		)
	);
	if ( $mail['ist_mail'] ) {
		foreach ( $zeilen as $i => $z ) {
			if ( '' === trim( $z ) ) {
				continue;
			}
			$anrede = '(hallo|hi|hey|servus|seas|griaß|griass|grüß|gruess|grüss|guten (morgen|tag|abend)|liebe[rs]?|sehr geehrte[rs]?|werte[rs]?|geschätzte[rs]?|hallöchen|moin)';
			if ( preg_match( '/^\s*' . $anrede . '\b.{0,60}$/iu', $z ) && ! preg_match( '/[.?]\s*$/', $z ) ) {
				$zeilen[ $i ] = '';
			} elseif ( preg_match( '/^\s*' . $anrede . '\b[^,!]{0,40}[,!]\s+(\S.*)$/iu', $z, $m ) ) {
				$zeilen[ $i ] = end( $m );
			}
			break;
		}
	}

	// Absätze bilden.
	$roh      = trim( implode( "\n", $zeilen ) );
	$bloecke  = preg_split( '/\n\s*\n+/', $roh );
	$absaetze = array();
	foreach ( $bloecke as $b ) {
		$b = trim( $b );
		if ( '' === $b ) {
			continue;
		}
		$bz = array_map( 'trim', explode( "\n", $b ) );
		// Aufzählung?
		$liste = true;
		foreach ( $bz as $z ) {
			if ( ! preg_match( '/^([-–•*·▪]|\d{1,2}[.)])\s+\S/u', $z ) ) {
				$liste = false;
				break;
			}
		}
		if ( $liste && count( $bz ) >= 2 ) {
			$absaetze[] = array(
				'typ'   => 'liste',
				'items' => array_map(
					function ( $z ) {
						return preg_replace( '/^([-–•*·▪]|\d{1,2}[.)])\s+/u', '', $z );
					},
					$bz
				),
			);
			continue;
		}
		// Zeilen verbinden; neuer Absatz, wenn eine Zeile mit Satzende schließt und die nächste groß beginnt.
		$akt = '';
		$cnt = count( $bz );
		foreach ( $bz as $k => $z ) {
			$akt = '' === $akt ? $z : $akt . ' ' . $z;
			$naechste = $k + 1 < $cnt ? $bz[ $k + 1 ] : null;
			if ( null === $naechste || ( preg_match( '/[.!?:“"»)]$/u', $z ) && preg_match( '/^[\p{Lu}„"»0-9]/u', $naechste ) && mb_strlen( $z, 'UTF-8' ) > 40 ) ) {
				$absaetze[] = array(
					'typ'  => 'p',
					'text' => preg_replace( '/\s{2,}/u', ' ', $akt ),
				);
				$akt        = '';
			}
		}
	}

	// Begleitsätze am Anfang/Ende („anbei der Bericht …“, „bitte um Veröffentlichung“).
	$begleit = '/\b(anbei|im anhang|beiliegend|beigefügt|beigefuegt|hier (der|den|ein|einen|unser|unseren|mein|meinen) bericht|bitte um (veröffentlichung|veroeffentlichung)|zur veröffentlichung|zur veroeffentlichung|für die (homepage|website|hp)|fuer die (homepage|website|hp)|auf (der|die|eure) (homepage|website|hp)|online stellen|hochladen|danke (fürs|für das|im voraus|vorab)|vielen dank)\b|^hier (ist |sind )?(der|die|das|den|ein|einen|eine|unser|unseren|mein|meinen|noch|nun|jetzt)?\s*([\p{L}\-]+\s+){0,2}(text|bericht|fotos|bilder|version|beitrag)\b|\b(fotos|bilder|fotolink|bilderlink)\b.{0,60}\b(unter|link|wetransfer|dropbox|onedrive|google|icloud|https?:)/iu';
	foreach ( array( 0, -1 ) as $pos ) {
		if ( ! $absaetze ) {
			break;
		}
		$idx = 0 === $pos ? 0 : count( $absaetze ) - 1;
		$a   = $absaetze[ $idx ];
		if ( 'p' === $a['typ'] && mb_strlen( $a['text'], 'UTF-8' ) < 220 && preg_match( $begleit, $a['text'] ) && ( count( $absaetze ) > 1 || mb_strlen( $a['text'], 'UTF-8' ) < 120 ) ) {
			$hinweise[] = 'Nachricht des Absenders: „' . afk_mp_kurz( $a['text'], 220 ) . '“';
			array_splice( $absaetze, $idx, 1 );
		}
	}

	// Titel.
	$titel        = '' !== $felder['titel'] ? $felder['titel'] : afk_mp_titel_aus_betreff( $mail['betreff'] );
	$titel_aus_text = false;
	if ( afk_mp_titel_generisch( $titel ) ) {
		// Erster kurzer Absatz ohne Satzzeichen am Ende = Überschrift im Text.
		if ( $absaetze && 'p' === $absaetze[0]['typ'] && mb_strlen( $absaetze[0]['text'], 'UTF-8' ) <= 100 && ! preg_match( '/[.,;]$/u', $absaetze[0]['text'] ) && count( $absaetze ) > 1 ) {
			$titel = trim( $absaetze[0]['text'], " \t*_" );
			array_shift( $absaetze );
		} elseif ( $absaetze && 'p' === $absaetze[0]['typ'] ) {
			$titel          = afk_mp_kurz( preg_replace( '/[.!?].*$/su', '', $absaetze[0]['text'] ), 70 );
			$titel_aus_text = true;
		} elseif ( '' === trim( $titel ) || ! $absaetze ) {
			$titel = '' !== trim( $titel ) ? $titel : 'Bericht';
		}
		$hinweise[] = 'Titel prüfen – der Betreff war zu allgemein' . ( $titel_aus_text ? ', Vorschlag aus dem ersten Satz.' : '.' );
	} elseif ( $absaetze && 'p' === $absaetze[0]['typ'] && afk_mp_norm( trim( $absaetze[0]['text'], " \t*_" ) ) === afk_mp_norm( $titel ) ) {
		// Überschrift im Text wiederholt den Betreff.
		array_shift( $absaetze );
	}

	// Verfasser / Einheit.
	$verfasser = $felder['verfasser'];
	$einheit   = $sig_einheit;
	if ( '' !== $sig_name && preg_match( '/^(ff|btf|freiwillige feuerwehr|feuerwehr|betriebsfeuerwehr|afk|bfk)\b/iu', $sig_name ) ) {
		if ( '' === $einheit ) {
			$einheit = $sig_name;
		}
		$sig_name = '';
	}
	if ( '' === $verfasser && '' !== $sig_name ) {
		$verfasser = $sig_name;
		// „LG Anna“ – vollständiger Name aus dem Absender, wenn er dazu passt.
		if ( ! preg_match( '/\s/u', $sig_name ) && preg_match( '/(^|\s)' . preg_quote( $sig_name, '/' ) . '(\s|$)/iu', $von_name ) && ! preg_match( '/@|,/', $von_name ) ) {
			$verfasser = trim( $von_name, " \"'" );
		}
	}
	if ( '' === $verfasser ) {
		$name = trim( $von_name, " \"'" );
		if ( '' !== $name && ! preg_match( '/@/', $name ) ) {
			if ( preg_match( '/^(ff|btf|freiwillige feuerwehr|feuerwehr|betriebsfeuerwehr|afk|bfk|öa|oea|presse|info|office)\b/iu', $name ) ) {
				if ( '' === $einheit ) {
					$einheit = $name;
				}
			} else {
				// „Nachname, Vorname“ → „Vorname Nachname“.
				if ( preg_match( '/^([^,]+),\s*([^,]+)$/u', $name, $m ) ) {
					$name = $m[2] . ' ' . $m[1];
				}
				$verfasser = $name;
			}
		}
	}
	// „Max Muster, OBI FF Millstatt“ in einer Angabe.
	if ( '' === $einheit && preg_match( '/^([^,(]+)[,(]\s*([^)]+)\)?$/u', $verfasser, $m ) ) {
		$verfasser = trim( $m[1] );
		$einheit   = trim( $m[2] );
	}
	if ( '' === $verfasser ) {
		$hinweise[] = 'Verfasser nicht erkannt.';
	}

	// Ganzer Text für die Erkennung.
	$volltext = $mail['betreff'] . "\n" . $titel . "\n" . afk_mp_absaetze_text( $absaetze ) . "\n" . $felder['beteiligt'];

	$datum = afk_mp_datum( $felder['datum'] . "\n" . $mail['betreff'] . "\n" . $titel . "\n" . afk_mp_absaetze_text( $absaetze ), (int) $mail['empfangen'] );
	if ( null === $datum ) {
		$datum      = gmdate( 'Y-m-d', (int) $mail['empfangen'] );
		$hinweise[] = 'Kein Datum im Text gefunden – Empfangsdatum verwendet.';
	}

	$kategorie = afk_mp_kategorie( $mail['betreff'] . ' ' . $titel, afk_mp_absaetze_text( $absaetze ) );

	$wehren = afk_mp_wehren( $volltext . "\n" . $einheit . "\n" . $sig_einheit, $von_mail, $mail['wehren'] );
	if ( ! $wehren ) {
		$hinweise[] = 'Keine Feuerwehr erkannt – bitte zuordnen.';
	}

	if ( ! $absaetze ) {
		$hinweise[] = 'Kein Berichtstext gefunden.';
	}

	return array(
		'titel'      => $titel,
		'absaetze'   => $absaetze,
		'verfasser'  => $verfasser,
		'einheit'    => $einheit,
		'bildquelle' => $felder['bildquelle'],
		'weitere'    => $felder['weitere'],
		'datum'      => $datum,
		'kategorie'  => $kategorie,
		'wehren'     => $wehren,
		'von_name'   => $von_name,
		'von_mail'   => $von_mail,
		'hinweise'   => $hinweise,
		'zeichen'    => mb_strlen( afk_mp_absaetze_text( $absaetze ), 'UTF-8' ),
	);
}

/**
 * Absätze als reiner Text.
 *
 * @param array $absaetze Absätze.
 * @return string
 */
function afk_mp_absaetze_text( $absaetze ) {
	$out = array();
	foreach ( $absaetze as $a ) {
		$out[] = 'liste' === $a['typ'] ? implode( "\n", $a['items'] ) : $a['text'];
	}
	return implode( "\n\n", $out );
}

/**
 * Kürzen auf ganze Wörter.
 *
 * @param string $s   Text.
 * @param int    $max Zeichen.
 * @return string
 */
function afk_mp_kurz( $s, $max ) {
	$s = trim( preg_replace( '/\s+/u', ' ', (string) $s ) );
	if ( mb_strlen( $s, 'UTF-8' ) <= $max ) {
		return $s;
	}
	$k = mb_substr( $s, 0, $max, 'UTF-8' );
	$k = preg_replace( '/\s+\S*$/u', '', $k );
	return rtrim( $k, ' ,;:-–' ) . ' …';
}

/**
 * Datum des Ereignisses finden (nicht in der Zukunft, höchstens 120 Tage vor Empfang).
 *
 * @param string $text      Text.
 * @param int    $empfangen Zeitstempel.
 * @return string|null Y-m-d.
 */
function afk_mp_datum( $text, $empfangen ) {
	$monate = array(
		'jan' => 1, 'jän' => 1, 'jaen' => 1, 'feb' => 2, 'mär' => 3, 'maer' => 3, 'mar' => 3, 'apr' => 4, 'mai' => 5, 'jun' => 6,
		'jul' => 7, 'aug' => 8, 'sep' => 9, 'okt' => 10, 'oct' => 10, 'nov' => 11, 'dez' => 12, 'dec' => 12,
	);
	$jahr_e  = (int) gmdate( 'Y', $empfangen );
	$kandid  = array();
	// 12.11.2026, 12.11.26, 12. 11. 2026, 12.11.
	if ( preg_match_all( '/(?<![\d.])(\d{1,2})\.\s?(\d{1,2})\.(?:\s?(\d{4}|\d{2})(?!\d))?/u', $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
		foreach ( $m as $t ) {
			$kandid[] = array( (int) $t[1][0], (int) $t[2][0], isset( $t[3] ) && '' !== $t[3][0] ? (int) $t[3][0] : 0, $t[0][1] );
		}
	}
	// 12. November 2026 / 12. Nov.
	if ( preg_match_all( '/(?<!\d)(\d{1,2})\.?\s*(jän(?:ner)?|jaen(?:ner)?|jan(?:uar)?|feb(?:ruar)?|mär(?:z)?|maerz|apr(?:il)?|mai|jun(?:i)?|jul(?:i)?|aug(?:ust)?|sep(?:t(?:ember)?)?|okt(?:ober)?|nov(?:ember)?|dez(?:ember)?)\.?(?:\s+(\d{4}))?/iu', $text, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE ) ) {
		foreach ( $m as $t ) {
			$mon = mb_strtolower( mb_substr( $t[2][0], 0, 3, 'UTF-8' ), 'UTF-8' );
			if ( ! isset( $monate[ $mon ] ) ) {
				$mon = mb_strtolower( mb_substr( $t[2][0], 0, 4, 'UTF-8' ), 'UTF-8' );
			}
			if ( isset( $monate[ $mon ] ) ) {
				$kandid[] = array( (int) $t[1][0], $monate[ $mon ], isset( $t[3] ) && '' !== $t[3][0] ? (int) $t[3][0] : 0, $t[0][1] );
			}
		}
	}
	usort(
		$kandid,
		function ( $a, $b ) {
			return $a[3] - $b[3];
		}
	);
	foreach ( $kandid as $k ) {
		list( $tag, $mon, $jahr ) = $k;
		if ( $jahr > 0 && $jahr < 100 ) {
			$jahr += 2000;
		}
		if ( 0 === $jahr ) {
			$jahr = $jahr_e;
			if ( gmmktime( 0, 0, 0, $mon, $tag, $jahr ) > $empfangen + DAY_IN_SECONDS_AFK ) {
				--$jahr;
			}
		}
		if ( ! checkdate( $mon, $tag, $jahr ) ) {
			continue;
		}
		$ts = gmmktime( 0, 0, 0, $mon, $tag, $jahr );
		if ( $ts > $empfangen + DAY_IN_SECONDS_AFK || $ts < $empfangen - 120 * DAY_IN_SECONDS_AFK ) {
			continue;
		}
		return sprintf( '%04d-%02d-%02d', $jahr, $mon, $tag );
	}
	return null;
}
/**
 * Kategorie: einsatz, uebung oder allgemein. Der Betreff zählt mehr als der Text.
 *
 * @param string $kopf Betreff und Titel.
 * @param string $text Berichtstext.
 * @return string
 */
function afk_mp_kategorie( $kopf, $text ) {
	$uebung  = '/(übung|uebung|\buebungs|\bübungs|bewerb|leistungsprüfung|leistungspruefung|\bflp\b|\baslp\b|planspiel|räumungsübung)/iu';
	$einsatz = '/(einsatz|einsätze|einsaetze|alarmier|\bbrand\b|\bbrände\b|braende|gebäudebrand|gebaeudebrand|wirtschaftsgebäude|kaminbrand|fahrzeugbrand|waldbrand|flurbrand|verkehrsunfall|\bvu\b|\bt[1-3]\b|\bb[1-4]\b|technische?r? (hilfe|einsatz)|bergung|menschenrettung|personenrettung|ölspur|oelspur|unwetter|sturm|hochwasser|überflutung|ueberflutung|mure|murenabgang|felssturz|felsanbruch|steinschlag|lawine|schneedruck|tierrettung|türöffnung|tueroeffnung|brandmelde|\bbma\b|fehlalarm|lkw-absturz|absturz)/iu';
	$k_ue    = preg_match_all( $uebung, $kopf );
	$k_ei    = preg_match_all( $einsatz, $kopf );
	if ( $k_ue ) {
		return 'uebung';
	}
	if ( $k_ei && ! preg_match( '/(einsatzfahrer|schulung|seminar|kurs|segnung|weihe|ehrung|jahreshauptversammlung|\bjhv\b|fest|kirchtag)/iu', $kopf ) ) {
		return 'einsatz';
	}
	$t_ue = preg_match_all( $uebung, $text );
	$t_ei = preg_match_all( $einsatz, $text );
	if ( preg_match( '/(jahreshauptversammlung|\bjhv\b|vollversammlung|fest\b|kirchtag|segnung|weihe|ehrung|angelobung|geburtstag|hochzeit|ausflug|seminar|schulung|kurs\b|lehrgang|eisschießen|eisschiessen|ball\b|dämmerschoppen|daemmerschoppen|besuch|spende|übergabe|uebergabe)/iu', $kopf ) ) {
		return 'allgemein';
	}
	if ( $t_ue >= 2 && $t_ue >= $t_ei ) {
		return 'uebung';
	}
	if ( $t_ei >= 2 ) {
		return 'einsatz';
	}
	if ( $t_ue >= 1 && 0 === $t_ei ) {
		return 'uebung';
	}
	return 'allgemein';
}

/**
 * Feuerwehren im Text oder an der Absenderadresse erkennen.
 *
 * @param string $text     Text.
 * @param string $von_mail Absenderadresse.
 * @param array  $wehren   array( array( 'id' => int, 'muster' => string[], 'domains' => string[] ) ).
 * @return int[]
 */
function afk_mp_wehren( $text, $von_mail, $wehren ) {
	$n       = afk_mp_norm( $text );
	$n       = str_replace( array( '-', '.' ), ' ', $n );
	$n       = preg_replace( '/\s+/', ' ', $n );
	$treffer = array();
	foreach ( $wehren as $w ) {
		foreach ( $w['muster'] as $m ) {
			$m = preg_replace( '/\s+/', ' ', str_replace( array( '-', '.' ), ' ', $m ) );
			if ( '' === trim( $m ) ) {
				continue;
			}
			if ( preg_match( '/(?<![a-z])' . str_replace( ' ', '\s?', preg_quote( trim( $m ), '/' ) ) . '(?![a-z])/', $n ) ) {
				$treffer[] = (int) $w['id'];
				break;
			}
		}
	}
	$domain = strtolower( (string) substr( strrchr( (string) $von_mail, '@' ), 1 ) );
	if ( $domain ) {
		foreach ( $wehren as $w ) {
			foreach ( $w['domains'] as $d ) {
				if ( $d && ( $domain === $d || '.' . $d === substr( $domain, -strlen( $d ) - 1 ) ) ) {
					$treffer[] = (int) $w['id'];
				}
			}
		}
	}
	return array_values( array_unique( $treffer ) );
}

/**
 * Suchmuster zu einer Wehr: „FF Döbriach“ → „ff doebriach“, „feuerwehr doebriach“ …
 *
 * @param string   $name    Name auf der Website („FF St. Peter ob Radenthein“).
 * @param string[] $weitere Weitere Namen (z. B. Name in den Alarmierungen).
 * @return string[]
 */
function afk_mp_wehr_muster( $name, $weitere = array() ) {
	$muster = array();
	foreach ( array_merge( array( $name ), $weitere ) as $nm ) {
		$nm = trim( (string) $nm );
		if ( '' === $nm ) {
			continue;
		}
		$ist_btf = (bool) preg_match( '/^(btf|betriebsfeuerwehr)\b/iu', $nm );
		$ort     = afk_mp_norm( preg_replace( '/^\s*(ff|btf|freiwillige feuerwehr|betriebsfeuerwehr|feuerwehr)\b\.?\s*/iu', '', $nm ) );
		if ( '' === $ort ) {
			continue;
		}
		$orte = array( $ort );
		if ( preg_match( '/^(st\.?|sankt) (.+?) ob /', $ort, $m ) ) {
			$orte[] = 'st ' . $m[2];
			$orte[] = 'st. ' . $m[2];
			$orte[] = 'sankt ' . $m[2];
		}
		$praefixe = $ist_btf ? array( 'btf', 'betriebsfeuerwehr', 'bf' ) : array( 'ff', 'freiwillige feuerwehr', 'feuerwehr', 'fw' );
		foreach ( $orte as $o ) {
			foreach ( $praefixe as $p ) {
				$muster[] = $p . ' ' . $o;
			}
			if ( $ist_btf ) {
				$muster[] = $o; // „RHI Magnesita“, „Veitsch-Radex“ sind eindeutig.
			}
		}
	}
	return array_values( array_unique( $muster ) );
}

<?php
/**
 * Fahrzeuge: Einteilung nach Art und Erklärung der Abkürzungen.
 *
 * @package afk-nachtschicht
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fahrzeugarten (Schlüssel => Name), in Anzeigereihenfolge.
 *
 * @return array
 */
function afk_ns_fahrzeug_arten() {
	return array(
		'loesch'    => 'Löschfahrzeuge',
		'ruest'     => 'Rüst- und Sonderfahrzeuge',
		'mannschaft' => 'Mannschaft und Kommando',
		'anhaenger' => 'Anhänger und Boote',
	);
}

/**
 * Art in der Einzahl (für die Zeile beim Fahrzeug).
 *
 * @param string $art Schlüssel.
 * @return string
 */
function afk_ns_fahrzeug_art_einzahl( $art ) {
	$e = array(
		'loesch'     => 'Löschfahrzeug',
		'ruest'      => 'Rüst-/Sonderfahrzeug',
		'mannschaft' => 'Mannschaft/Kommando',
		'anhaenger'  => 'Anhänger/Boot',
	);
	return $e[ $art ] ?? '';
}

/**
 * Art eines Fahrzeugs aus seiner Bezeichnung.
 *
 * @param string $name Bezeichnung, z. B. „TLFA 2000“.
 * @return string Schlüssel aus afk_ns_fahrzeug_arten().
 */
function afk_ns_fahrzeug_art( $name ) {
	$n = mb_strtoupper( $name );
	if ( preg_match( '/ANHÄNGER|NSAH|BOOT/u', $n ) ) {
		return 'anhaenger';
	}
	if ( preg_match( '/\b(T|R|K)?LF/u', $n ) ) {
		return 'loesch';
	}
	if ( preg_match( '/DLK|KRF|SRF|UNIMOG|WLF|KRAN/u', $n ) ) {
		return 'ruest';
	}
	return 'mannschaft';
}

/**
 * Abkürzungen, die in den Profilen vorkommen.
 *
 * @return array
 */
function afk_ns_fahrzeug_abkuerzungen() {
	return array(
		'TLFA'    => 'Tanklöschfahrzeug mit Allradantrieb – die Zahl nennt den Wassertank in Litern',
		'RLFA'    => 'Rüstlöschfahrzeug mit Allradantrieb – Löschwasser und Gerät für technische Einsätze',
		'LFA'     => 'Löschfahrzeug mit Allradantrieb',
		'KLFA'    => 'Kleinlöschfahrzeug mit Allradantrieb',
		'-W / -B' => 'mit Wassertank / mit Bergeausrüstung',
		'KRF-A'   => 'Kleinrüstfahrzeug mit Allradantrieb',
		'DLK'     => 'Drehleiter mit Korb – 23-12: 23 m Rettungshöhe bei 12 m Ausladung',
		'MZFA'    => 'Mehrzweckfahrzeug mit Allradantrieb',
		'MTF'     => 'Mannschaftstransportfahrzeug',
		'KDO'     => 'Kommandofahrzeug',
		'NSAH'    => 'Notstromaggregat auf Anhänger',
	);
}

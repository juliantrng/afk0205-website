<?php
/**
 * Vorschaubilder ohne abgeschnittene Köpfe.
 *
 * - Jedes Bild hat in der Mediathek das Feld „Wichtiger Bildbereich“ (oben, Mitte, unten …).
 *   Ohne Angabe gilt „oberes Drittel“ – dort sind bei Feuerwehrfotos meist die Köpfe.
 * - Hochformat-Bilder (z. B. Plakate) werden in breiten Flächen ganz gezeigt; der Rand wird mit
 *   einer unscharfen Kopie desselben Bildes gefüllt.
 * - Kacheln nutzen ungeschnittene Bildgrößen, damit der Ausschnitt erst im Browser entsteht.
 *
 * @package afk-nachtschicht
 */

defined( 'ABSPATH' ) || exit;

/**
 * Auswahl für den wichtigen Bildbereich (Wert => array( Beschriftung, object-position )).
 *
 * @return array
 */
function afk_ns_fokus_optionen() {
	return array(
		''             => array( 'Automatisch (oberes Drittel)', '50% 30%' ),
		'oben'         => array( 'Oben', '50% 0%' ),
		'oben-links'   => array( 'Oben links', '0% 0%' ),
		'oben-rechts'  => array( 'Oben rechts', '100% 0%' ),
		'mitte'        => array( 'Mitte', '50% 50%' ),
		'links'        => array( 'Links', '0% 50%' ),
		'rechts'       => array( 'Rechts', '100% 50%' ),
		'unten'        => array( 'Unten', '50% 100%' ),
		'ganz'         => array( 'Ganzes Bild zeigen (nichts abschneiden)', '50% 50%' ),
	);
}

/**
 * Feld in der Mediathek.
 *
 * @param array   $felder Felder.
 * @param WP_Post $post   Anhang.
 * @return array
 */
function afk_ns_fokus_feld( $felder, $post ) {
	if ( ! wp_attachment_is_image( $post->ID ) ) {
		return $felder;
	}
	$wert = (string) get_post_meta( $post->ID, 'afk_fokus', true );
	$name = 'attachments[' . $post->ID . '][afk_fokus]';
	$html = '<select name="' . esc_attr( $name ) . '" id="' . esc_attr( 'afk-fokus-' . $post->ID ) . '">';
	foreach ( afk_ns_fokus_optionen() as $k => $o ) {
		$html .= '<option value="' . esc_attr( $k ) . '"' . selected( $wert, $k, false ) . '>' . esc_html( $o[0] ) . '</option>';
	}
	$html .= '</select>';
	$felder['afk_fokus'] = array(
		'label' => 'Wichtiger Bildbereich',
		'input' => 'html',
		'html'  => $html,
		'helps' => 'Für Vorschaubilder und Titelbilder: welcher Teil sichtbar bleiben soll (z. B. „Oben“, wenn sonst Köpfe abgeschnitten werden).',
	);
	return $felder;
}
add_filter( 'attachment_fields_to_edit', 'afk_ns_fokus_feld', 10, 2 );

/**
 * Feld speichern.
 *
 * @param array $post       Anhangsdaten.
 * @param array $attachment Eingaben.
 * @return array
 */
function afk_ns_fokus_speichern( $post, $attachment ) {
	if ( isset( $attachment['afk_fokus'] ) && current_user_can( 'edit_post', $post['ID'] ) ) {
		$wert = sanitize_key( $attachment['afk_fokus'] );
		if ( '' === $wert || ! isset( afk_ns_fokus_optionen()[ $wert ] ) ) {
			delete_post_meta( $post['ID'], 'afk_fokus' );
		} else {
			update_post_meta( $post['ID'], 'afk_fokus', $wert );
		}
	}
	return $post;
}
add_filter( 'attachment_fields_to_save', 'afk_ns_fokus_speichern', 10, 2 );

/**
 * Ist das Bild deutlich höher als breit?
 *
 * @param int $id Anhang.
 * @return bool
 */
function afk_ns_ist_hochformat( $id ) {
	$m = wp_get_attachment_metadata( $id );
	return ! empty( $m['width'] ) && ! empty( $m['height'] ) && $m['height'] > $m['width'] * 1.05;
}

/**
 * Vorschau-/Titelbild ausgeben: Ausschnitt nach „Wichtiger Bildbereich“, Hochformat ganz mit
 * unscharfem Hintergrund.
 *
 * @param int    $id   Anhang.
 * @param string $size Bildgröße.
 * @param array  $attr Attribute für wp_get_attachment_image (class, alt …).
 * @param bool   $ganz_erlaubt Hochformat ganz zeigen (braucht einen positionierten Rahmen).
 * @return string
 */
function afk_ns_bild( $id, $size, $attr = array(), $ganz_erlaubt = true ) {
	$id = (int) $id;
	if ( ! $id ) {
		return '';
	}
	$fokus = (string) get_post_meta( $id, 'afk_fokus', true );
	$opt   = afk_ns_fokus_optionen();
	$pos   = isset( $opt[ $fokus ] ) ? $opt[ $fokus ][1] : $opt[''][1];
	$ganz  = $ganz_erlaubt && ( 'ganz' === $fokus || ( '' === $fokus && afk_ns_ist_hochformat( $id ) ) );

	$attr['class'] = trim( ( $attr['class'] ?? '' ) . ( $ganz ? ' bild--ganz' : '' ) );
	$attr['style'] = 'object-position:' . $pos . ';';
	$html          = wp_get_attachment_image( $id, $size, false, $attr );
	if ( $ganz && $html ) {
		$klein = wp_get_attachment_image_url( $id, 'medium' );
		$html  = '<span class="bild-fuell" aria-hidden="true" style="background-image:url(' . esc_url( $klein ) . ');"></span>' . $html;
	}
	return $html;
}

<?php
/**
 * Bilder im Editor standardmäßig auf die Mediendatei verlinken.
 *
 * Neue Galerien und Bilder öffnen damit immer das Foto (in der Lightbox des Themes), ohne dass
 * jemand „Link zu: Mediendatei“ auswählen muss. Die Lightbox des Themes greift zusätzlich auch bei
 * Bildern ohne Link oder mit Link auf die Anhangseite – das hier sorgt nur für saubere Beiträge.
 *
 * @package afk-core
 */

defined( 'ABSPATH' ) || exit;

/**
 * Klassischer Standard (Medienfenster, Galerien aus der Mediathek).
 *
 * @return string
 */
function afk_bilder_link_standard() {
	return 'file';
}
add_filter( 'pre_option_image_default_link_type', 'afk_bilder_link_standard' );

/**
 * Block-Editor: Standard-Link für neue Bilder.
 *
 * @param array $settings Editor-Einstellungen.
 * @return array
 */
function afk_bilder_editor_einstellungen( $settings ) {
	$settings['imageDefaultLinkType'] = 'file';
	return $settings;
}
add_filter( 'block_editor_settings_all', 'afk_bilder_editor_einstellungen' );

/**
 * Galerie- und Bild-Block: Vorgabe „Mediendatei“.
 *
 * @param array $meta Block-Metadaten.
 * @return array
 */
function afk_bilder_block_vorgaben( $meta ) {
	$name = $meta['name'] ?? '';
	if ( 'core/gallery' === $name && isset( $meta['attributes']['linkTo'] ) ) {
		$meta['attributes']['linkTo']['default'] = 'media';
	}
	return $meta;
}
add_filter( 'block_type_metadata', 'afk_bilder_block_vorgaben' );

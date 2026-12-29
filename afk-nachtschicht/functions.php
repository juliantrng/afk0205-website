<?php
/**
 * AFK Nachtschicht – Theme-Funktionen.
 *
 * @package afk-nachtschicht
 */

defined( 'ABSPATH' ) || exit;

define( 'AFK_NS_VERSION', '1.10.4' );
define( 'AFK_NS_DIR', get_template_directory() );
define( 'AFK_NS_URL', get_template_directory_uri() );

require_once AFK_NS_DIR . '/inc/helpers.php';
require_once AFK_NS_DIR . '/inc/customizer.php';
require_once AFK_NS_DIR . '/inc/query.php';
require_once AFK_NS_DIR . '/inc/meta.php';
require_once AFK_NS_DIR . '/inc/jahresbilanz.php';
require_once AFK_NS_DIR . '/inc/seiten.php';
require_once AFK_NS_DIR . '/inc/bilder.php';
require_once AFK_NS_DIR . '/inc/github-updater.php';
require_once AFK_NS_DIR . '/inc/login.php';

new AFK_GitHub_Updater(
	array(
		'typ'     => 'theme',
		'slug'    => 'afk-nachtschicht',
		'datei'   => 'afk-nachtschicht',
		'version' => AFK_NS_VERSION,
		'name'    => 'AFK Nachtschicht',
	)
);

/**
 * Grundeinstellungen.
 */
function afk_ns_setup() {
	add_theme_support( 'title-tag' );
	add_theme_support( 'post-thumbnails' );
	add_theme_support( 'automatic-feed-links' );
	add_theme_support( 'responsive-embeds' );
	add_theme_support( 'html5', array( 'search-form', 'gallery', 'caption', 'style', 'script', 'navigation-widgets' ) );
	add_theme_support( 'custom-logo', array( 'height' => 120, 'width' => 440, 'flex-height' => true, 'flex-width' => true ) );
	add_theme_support( 'editor-styles' );
	add_theme_support( 'align-wide' );
	add_editor_style( 'assets/editor.css' );

	add_image_size( 'afk-hero', 2000, 1200, false );
	add_image_size( 'afk-tile', 900, 640, true );

	register_nav_menus(
		array(
			'primary' => 'Hauptmenü',
			'footer'  => 'Fußzeile',
		)
	);
}
add_action( 'after_setup_theme', 'afk_ns_setup' );

/**
 * Inhaltsbreite für eingebettete Medien.
 */
function afk_ns_content_width() {
	$GLOBALS['content_width'] = 860;
}
add_action( 'after_setup_theme', 'afk_ns_content_width', 0 );

/**
 * Stylesheet und Skript (nach AFK Core, damit das Theme dessen Farben überschreibt).
 */
function afk_ns_assets() {
	wp_enqueue_style( 'afk-ns', get_stylesheet_uri(), array(), AFK_NS_VERSION );
	wp_enqueue_script( 'afk-ns', AFK_NS_URL . '/assets/theme.js', array(), AFK_NS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	if ( is_singular() ) {
		wp_enqueue_script( 'afk-ns-lightbox', AFK_NS_URL . '/assets/lightbox.js', array(), AFK_NS_VERSION, array( 'in_footer' => true, 'strategy' => 'defer' ) );
	}
}
add_action( 'wp_enqueue_scripts', 'afk_ns_assets', 20 );

/**
 * Schriften vorladen (lokal), JS-Klasse, Theme-Farbe.
 */
function afk_ns_head() {
	foreach ( array( 'oswald.woff2', 'source-sans-3.woff2' ) as $f ) {
		printf( '<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n", esc_url( AFK_NS_URL . '/assets/fonts/' . $f ) );
	}
	// Design vor dem ersten Zeichnen setzen (kein Aufblitzen): eigene Wahl, sonst Einstellung des Geräts.
	echo "<script>document.documentElement.className+=' js';(function(){var f=null;try{f=localStorage.getItem('afk-farbe');}catch(e){}if(f==='hell'||(!f&&window.matchMedia&&matchMedia('(prefers-color-scheme: light)').matches)){document.documentElement.setAttribute('data-farbe','hell');}})();</script>\n";
	echo '<meta name="theme-color" content="#0E0F11">' . "\n";
}
add_action( 'wp_head', 'afk_ns_head', 1 );

/**
 * Kein „Generator“-Hinweis auf die WordPress-Version.
 */
remove_action( 'wp_head', 'wp_generator' );

/**
 * Hinweis im Backend, wenn AFK Core fehlt.
 */
function afk_ns_admin_notice() {
	if ( current_user_can( 'activate_plugins' ) && ! function_exists( 'afk_get_feuerwehren' ) ) {
		echo '<div class="notice notice-warning"><p><strong>AFK Nachtschicht:</strong> Bitte das Plugin <em>AFK Core</em> aktivieren – ohne es fehlen Feuerwehr-Seiten, Aufmacher, Hinweisband, Alarmierungen und Sicherheitstipps.</p></div>';
	}
}
add_action( 'admin_notices', 'afk_ns_admin_notice' );

/**
 * Textauszug kürzer und ohne „[…]“.
 */
add_filter( 'excerpt_length', fn() => 32 );
add_filter( 'excerpt_more', fn() => ' …' );

/**
 * Seitenvorlagen in der Titelzeile erkennbar machen.
 *
 * @param array $classes Klassen.
 * @return array
 */
function afk_ns_body_class( $classes ) {
	if ( is_singular() && has_post_thumbnail() ) {
		$classes[] = 'has-hero';
	}
	return $classes;
}
add_filter( 'body_class', 'afk_ns_body_class' );

/**
 * Feuerwehr-Profile ohne „Feuerwehr:“ vor dem Namen im Browser-Tab (The SEO Framework).
 *
 * @param bool  $use  Präfix verwenden.
 * @param mixed $term Begriff.
 * @return bool
 */
function afk_ns_tsf_praefix( $use, $term = null ) {
	if ( $term instanceof WP_Term && 'feuerwehr' === $term->taxonomy ) {
		return false;
	}
	if ( null === $term && is_tax( 'feuerwehr' ) ) {
		return false;
	}
	return $use;
}
add_filter( 'the_seo_framework_use_archive_prefix', 'afk_ns_tsf_praefix', 10, 2 );

/**
 * Verlinkte Fotos ohne Alternativtext bekommen einen Namen für Screenreader,
 * sonst lesen diese nur die Dateiadresse vor.
 *
 * @param string $html  Block-HTML.
 * @param array  $block Block.
 * @return string
 */
function afk_ns_bildlink_name( $html, $block ) {
	if ( empty( $block['blockName'] ) || ! in_array( $block['blockName'], array( 'core/image', 'core/gallery' ), true ) || false === strpos( $html, '<a ' ) ) {
		return $html;
	}
	return preg_replace_callback(
		'#<a\b(?![^>]*\baria-label=)([^>]*)>(\s*<img\b[^>]*\balt=""[^>]*>\s*)</a>#i',
		function ( $m ) {
			return '<a' . $m[1] . ' aria-label="' . esc_attr__( 'Foto in voller Größe öffnen', 'afk-nachtschicht' ) . '">' . $m[2] . '</a>';
		},
		$html
	);
}
add_filter( 'render_block', 'afk_ns_bildlink_name', 10, 2 );

/**
 * Ausgediente Seiten auf ihre Nachfolger umleiten: /service/ → Downloads, /archiv/ → Alle Berichte.
 * Unterseiten (z. B. /service/der-richtige-notruf/) bleiben unberührt.
 */
function afk_ns_alte_seiten_umleiten() {
	if ( ! is_page() || is_preview() ) {
		return;
	}
	$id = get_queried_object_id();
	if ( get_post_field( 'post_parent', $id ) ) {
		return;
	}
	$slug = get_post_field( 'post_name', $id );
	$ziel = '';
	if ( 'service' === $slug ) {
		$dl   = get_page_by_path( 'service/downloads' );
		$ziel = $dl ? get_permalink( $dl ) : '';
	} elseif ( 'archiv' === $slug ) {
		$ziel = afk_ns_alle_berichte_url();
	}
	if ( $ziel ) {
		wp_safe_redirect( $ziel, 301 );
		exit;
	}
}
add_action( 'template_redirect', 'afk_ns_alte_seiten_umleiten' );

/**
 * Browser-Tab bei Fehlerseiten: „Seite nicht gefunden“ statt „404“.
 *
 * @param string $title Titel.
 * @return string
 */
function afk_ns_404_titel( $title ) {
	return is_404() ? 'Seite nicht gefunden | ' . get_bloginfo( 'name' ) : $title;
}
add_filter( 'pre_get_document_title', 'afk_ns_404_titel', 9999 );
add_filter( 'the_seo_framework_title_from_generation', 'afk_ns_404_titel_tsf', 10, 1 );

/**
 * Dasselbe für The SEO Framework (nur der Titelteil, ohne Seitenname).
 *
 * @param string $title Titel.
 * @return string
 */
function afk_ns_404_titel_tsf( $title ) {
	return is_404() ? 'Seite nicht gefunden' : $title;
}

/**
 * Hauptmenü: Knopf zum Auf- und Zuklappen hinter Menüpunkten mit Untermenü.
 *
 * @param string   $out   HTML des Menüpunkts.
 * @param WP_Post  $item  Menüpunkt.
 * @param int      $depth Ebene.
 * @param stdClass $args  Argumente.
 * @return string
 */
function afk_ns_untermenue_knopf( $out, $item, $depth, $args ) {
	if ( 0 === $depth && isset( $args->theme_location ) && 'primary' === $args->theme_location && in_array( 'menu-item-has-children', (array) $item->classes, true ) ) {
		$out .= '<button class="sub-toggle" type="button" aria-expanded="false" aria-label="' . esc_attr( 'Untermenü ' . wp_strip_all_tags( $item->title ) ) . '">' . afk_ns_icon( 'chevron', 16 ) . '</button>';
	}
	return $out;
}
add_filter( 'walker_nav_menu_start_el', 'afk_ns_untermenue_knopf', 10, 4 );

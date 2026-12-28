<?php
/**
 * Seite nicht gefunden.
 *
 * @package afk-nachtschicht
 */

defined( 'ABSPATH' ) || exit;
get_header();
afk_ns_seitenkopf( 'Seite nicht gefunden', 'Fehler 404', 'Diese Adresse gibt es nicht (mehr). Vielleicht hilft die Suche oder einer der neuesten Berichte.', true );
$afk_neu = get_posts( array( 'numberposts' => 3 ) );
?>
<div class="wrap wrap--narrow page-body">
	<?php get_search_form(); ?>
	<nav class="chips quick-links" aria-label="Häufig gesuchte Seiten">
		<a class="chip" href="<?php echo esc_url( home_url( '/' ) ); ?>">Startseite</a>
		<a class="chip" href="<?php echo esc_url( afk_ns_alle_berichte_url() ); ?>">Alle Berichte</a>
		<a class="chip" href="<?php echo esc_url( afk_ns_feuerwehren_url() ); ?>">Feuerwehren</a>
		<?php $afk_te = afk_ns_termine_url(); ?>
		<?php if ( $afk_te ) : ?><a class="chip" href="<?php echo esc_url( $afk_te ); ?>">Termine</a><?php endif; ?>
		<?php $afk_ko = get_page_by_path( 'kontakt' ); ?>
		<?php if ( $afk_ko ) : ?><a class="chip" href="<?php echo esc_url( get_permalink( $afk_ko ) ); ?>">Kontakt</a><?php endif; ?>
	</nav>
</div>
<?php if ( $afk_neu ) : ?>
	<section class="band section" aria-labelledby="afk-404-h">
		<div class="wrap">
			<div class="section-head"><h2 class="section-title section-title--sm" id="afk-404-h">Neueste Berichte</h2></div>
			<div class="tiles tiles--3">
				<?php foreach ( $afk_neu as $p ) { afk_ns_kachel( $p->ID ); } ?>
			</div>
		</div>
	</section>
<?php endif; ?>
<?php
get_footer();

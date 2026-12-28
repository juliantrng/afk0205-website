<?php
/**
 * Suche: Berichte, Seiten, Sicherheitstipps und Termine.
 *
 * @package afk-nachtschicht
 */

defined( 'ABSPATH' ) || exit;
get_header();
$afk_s = get_search_query();
?>
<header class="page-head">
	<div class="wrap wrap--narrow">
		<p class="eyebrow">Suche</p>
		<h1 class="page-head__title"><?php echo '' !== $afk_s ? '„' . esc_html( $afk_s ) . '“' : 'Was suchst du?'; ?></h1>
		<?php get_search_form(); ?>
	</div>
</header>
<div class="wrap wrap--narrow page-body">
	<?php
	// Passende Feuerwehr-Profile zuerst zeigen (z. B. Suche nach „Kaning“).
	$afk_ff = array();
	if ( '' !== $afk_s && mb_strlen( $afk_s ) >= 3 ) {
		foreach ( afk_ns_wehren() as $w ) {
			if ( false !== mb_stripos( $w['term']->name, $afk_s ) || false !== mb_stripos( $afk_s, afk_ns_kurzname( $w['term']->name ) ) ) {
				$afk_ff[] = $w['term'];
			}
		}
	}
	?>
	<?php if ( $afk_ff ) : ?>
		<nav class="chips quick-links" aria-label="Passende Feuerwehren">
			<?php foreach ( $afk_ff as $t ) : ?>
				<a class="chip" href="<?php echo esc_url( get_term_link( $t ) ); ?>">Profil: <?php echo esc_html( $t->name ); ?></a>
			<?php endforeach; ?>
		</nav>
	<?php endif; ?>
	<?php if ( '' === $afk_s ) : ?>
		<p class="section-sub">Suchbegriff eingeben, z. B. „Waldbrand“, „Döbriach“ oder „Atemschutz“.</p>
	<?php elseif ( have_posts() ) : ?>
		<p class="result-count" style="margin:0 0 8px">
			<?php
			global $wp_query;
			/* translators: %d Anzahl */
			echo esc_html( sprintf( _n( '%d Treffer', '%d Treffer', (int) $wp_query->found_posts, 'afk-nachtschicht' ), (int) $wp_query->found_posts ) );
			?>
		</p>
		<div class="list">
			<?php
			while ( have_posts() ) :
				the_post();
				$afk_typ = get_post_type();
				if ( 'post' === $afk_typ ) {
					$afk_meta = trim( afk_ns_kat_label( get_the_ID() ) . ' · ' . get_the_date( 'd.m.Y' ), ' ·' );
				} elseif ( 'afk_tipp' === $afk_typ ) {
					$afk_meta = 'Sicherheitstipp';
				} elseif ( 'afk_termin' === $afk_typ && afk_ns_hat_termine() ) {
					$afk_d    = afk_termin_daten( get_the_ID() );
					$afk_meta = 'Termin' . ( $afk_d['start'] ? ' · ' . wp_date( 'd.m.Y', $afk_d['start'] ) : '' );
				} else {
					$afk_meta = 'Seite';
				}
				?>
				<a class="search-hit" href="<?php the_permalink(); ?>">
					<span class="search-hit__meta"><?php echo esc_html( $afk_meta ); ?></span>
					<span class="search-hit__title"><?php the_title(); ?></span>
					<span class="search-hit__text"><?php echo esc_html( wp_trim_words( get_the_excerpt(), 24, ' …' ) ); ?></span>
				</a>
			<?php endwhile; ?>
		</div>
		<?php the_posts_pagination( array( 'mid_size' => 1, 'prev_text' => '←', 'next_text' => '→' ) ); ?>
	<?php else : ?>
		<p class="empty">Keine Treffer für „<?php echo esc_html( $afk_s ); ?>“. Versuch es mit einem kürzeren Begriff oder einem Ortsnamen.</p>
	<?php endif; ?>
</div>
<?php
get_footer();

<?php
/**
 * Template Name: Jahresbilanz
 *
 * Einsatzzahlen des Abschnitts je Jahr (eingetragen unter AFK Core → Jahresbilanz).
 *
 * @package afk-nachtschicht
 */

defined( 'ABSPATH' ) || exit;
get_header();

$afk_jahre = function_exists( 'afk_bilanz_jahre' ) ? afk_bilanz_jahre() : array();
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reine Anzeige.
$afk_jahr = isset( $_GET['jahr'] ) ? absint( $_GET['jahr'] ) : 0;
if ( ! in_array( $afk_jahr, $afk_jahre, true ) ) {
	$afk_jahr = $afk_jahre ? $afk_jahre[0] : 0;
}
$afk_b = $afk_jahr ? afk_bilanz( $afk_jahr ) : null;

while ( have_posts() ) :
	the_post();
	afk_ns_seitenkopf(
		$afk_b ? 'Das Jahr ' . $afk_b['jahr'] . ' in Zahlen' : get_the_title(),
		'Jahresbilanz',
		has_excerpt() ? get_the_excerpt() : 'Was die Feuerwehren im Abschnitt Millstatt – Radenthein im Lauf eines Jahres geleistet haben.'
	);
	?>
	<div class="wrap section section--tight-top">
		<?php if ( count( $afk_jahre ) > 1 ) : ?>
			<nav class="bilanz-jahre" aria-label="Jahr wählen">
				<?php foreach ( $afk_jahre as $j ) : ?>
					<a class="chip<?php echo $j === $afk_jahr ? ' is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'jahr', $j, get_permalink() ) ); ?>"<?php echo $j === $afk_jahr ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $j ); ?></a>
				<?php endforeach; ?>
			</nav>
		<?php endif; ?>

		<?php if ( ! $afk_b ) : ?>
			<p class="empty">Die Jahresbilanz wird gerade zusammengestellt.</p>
		<?php else : ?>
			<?php afk_ns_bilanz_stats( afk_ns_bilanz_kennzahlen( $afk_b, true ) ); ?>

			<?php
			$afk_arten = array(
				'brand'     => array( 'Brandeinsätze', 'bilanz-art--brand' ),
				'technisch' => array( 'Technische Einsätze', 'bilanz-art--technik' ),
				'sonstige'  => array( 'Sonstige Einsätze', 'bilanz-art--sonst' ),
			);
			if ( $afk_b['alarme'] > 0 ) :
				?>
				<section class="bilanz-block" aria-labelledby="afk-arten-h">
					<h2 class="eyebrow" id="afk-arten-h">Einsatzarten</h2>
					<div class="bilanz-leiste" aria-hidden="true">
						<?php foreach ( $afk_arten as $k => $a ) : ?>
							<?php if ( $afk_b['arten'][ $k ] > 0 ) : ?><span class="<?php echo esc_attr( $a[1] ); ?>" style="flex-grow:<?php echo esc_attr( $afk_b['arten'][ $k ] ); ?>"></span><?php endif; ?>
						<?php endforeach; ?>
					</div>
					<ul class="bilanz-legende">
						<?php foreach ( $afk_arten as $k => $a ) : ?>
							<li><span class="bilanz-punkt <?php echo esc_attr( $a[1] ); ?>" aria-hidden="true"></span><?php echo esc_html( $a[0] ); ?> <strong><?php echo esc_html( number_format_i18n( $afk_b['arten'][ $k ] ) ); ?></strong> <span class="bilanz-anteil">(<?php echo esc_html( round( $afk_b['arten'][ $k ] / $afk_b['alarme'] * 100 ) ); ?> %)</span></li>
						<?php endforeach; ?>
					</ul>
				</section>
			<?php endif; ?>

			<?php if ( $afk_b['ff'] ) : ?>
				<section class="bilanz-block" aria-labelledby="afk-ffb-h">
					<h2 class="eyebrow" id="afk-ffb-h">Alarmierungen je Feuerwehr</h2>
					<?php $afk_max = max( 1, $afk_b['ff'][0]['alarme'] ); ?>
					<ul class="bilanz-ff">
						<?php foreach ( $afk_b['ff'] as $w ) : ?>
							<li>
								<a href="<?php echo esc_url( get_term_link( $w['term'] ) ); ?>"><?php echo esc_html( afk_ns_kurzname( $w['term']->name ) ); ?></a>
								<span class="bilanz-balken" aria-hidden="true"><span style="width:<?php echo esc_attr( max( 1, round( $w['alarme'] / $afk_max * 100 ) ) ); ?>%"></span></span>
								<span class="bilanz-zahl"><?php echo esc_html( number_format_i18n( $w['alarme'] ) ); ?></span>
							</li>
						<?php endforeach; ?>
					</ul>
				</section>
			<?php endif; ?>

			<?php if ( $afk_b['stand'] ) : ?>
				<p class="bilanz-quelle">Quelle: <?php echo esc_html( $afk_b['stand'] ); ?>.</p>
			<?php endif; ?>
		<?php endif; ?>

		<?php if ( trim( get_the_content() ) ) : ?>
			<div class="entry-content bilanz-text"><?php the_content(); ?></div>
		<?php endif; ?>
	</div>
	<?php
endwhile;

get_footer();

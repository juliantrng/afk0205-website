<?php
/**
 * Template Name: Fahrzeuge
 *
 * Alle Fahrzeuge der Feuerwehren im Abschnitt – aus dem Feld „Fahrzeuge“ der Feuerwehr-Profile.
 * Filter nach Art über ?art=…, dazu eine kurze Erklärung der Abkürzungen.
 *
 * @package afk-nachtschicht
 */

defined( 'ABSPATH' ) || exit;
get_header();

$afk_arten = afk_ns_fahrzeug_arten();
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reine Anzeige.
$afk_art = isset( $_GET['art'] ) ? sanitize_key( wp_unslash( $_GET['art'] ) ) : '';
if ( ! isset( $afk_arten[ $afk_art ] ) ) {
	$afk_art = '';
}

$afk_liste  = array();
$afk_anzahl = array_fill_keys( array_keys( $afk_arten ), 0 );
foreach ( afk_ns_wehren() as $w ) {
	$fz = afk_ns_lines( afk_ns_field( 'afk_fahrzeuge', 'term_' . $w['term']->term_id ) );
	if ( ! $fz ) {
		continue;
	}
	$zeilen = array();
	foreach ( $fz as $f ) {
		$a = afk_ns_fahrzeug_art( $f );
		++$afk_anzahl[ $a ];
		if ( ! $afk_art || $afk_art === $a ) {
			$zeilen[] = array( $f, $a );
		}
	}
	if ( $zeilen ) {
		$afk_liste[] = array( 'wehr' => $w, 'fz' => $zeilen );
	}
}
$afk_gesamt = array_sum( $afk_anzahl );

while ( have_posts() ) :
	the_post();
	afk_ns_seitenkopf(
		get_the_title(),
		'Feuerwehren',
		has_excerpt() ? get_the_excerpt() : sprintf( '%d Fahrzeuge in %d Feuerwehren – vom Kleinlöschfahrzeug bis zur Drehleiter.', $afk_gesamt, count( afk_ns_wehren() ) )
	);
	?>
	<div class="wrap section section--tight-top">
		<nav class="fzg-filter" aria-label="Nach Fahrzeugart filtern">
			<a class="chip<?php echo $afk_art ? '' : ' is-active'; ?>" href="<?php echo esc_url( get_permalink() ); ?>"<?php echo $afk_art ? '' : ' aria-current="page"'; ?>>Alle <span class="fzg-filter__n"><?php echo esc_html( $afk_gesamt ); ?></span></a>
			<?php foreach ( $afk_arten as $k => $a ) : ?>
				<?php if ( $afk_anzahl[ $k ] ) : ?>
					<a class="chip<?php echo $k === $afk_art ? ' is-active' : ''; ?>" href="<?php echo esc_url( add_query_arg( 'art', $k, get_permalink() ) ); ?>"<?php echo $k === $afk_art ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $a ); ?> <span class="fzg-filter__n"><?php echo esc_html( $afk_anzahl[ $k ] ); ?></span></a>
				<?php endif; ?>
			<?php endforeach; ?>
		</nav>

		<?php if ( ! $afk_liste ) : ?>
			<p class="empty">Noch keine Fahrzeuge eingetragen.</p>
		<?php else : ?>
			<div class="fzg-grid">
				<?php foreach ( $afk_liste as $e ) : ?>
					<section class="fzg-karte" aria-labelledby="fzg-<?php echo esc_attr( $e['wehr']['term']->term_id ); ?>">
						<h2 class="fzg-karte__titel" id="fzg-<?php echo esc_attr( $e['wehr']['term']->term_id ); ?>"><a href="<?php echo esc_url( get_term_link( $e['wehr']['term'] ) ); ?>"><?php echo esc_html( $e['wehr']['term']->name ); ?></a></h2>
						<?php if ( $e['wehr']['gemeinde'] ) : ?><p class="fzg-karte__ort"><?php echo esc_html( $e['wehr']['gemeinde'] ); ?></p><?php endif; ?>
						<ul class="fzg-liste">
							<?php foreach ( $e['fz'] as $f ) : ?>
								<li><span class="fzg-name"><?php echo esc_html( $f[0] ); ?></span><span class="fzg-art fzg-art--<?php echo esc_attr( $f[1] ); ?>"><?php echo esc_html( afk_ns_fahrzeug_art_einzahl( $f[1] ) ); ?></span></li>
							<?php endforeach; ?>
						</ul>
					</section>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>

		<section class="fzg-abk" aria-labelledby="fzg-abk-h">
			<h2 class="eyebrow" id="fzg-abk-h">Was die Abkürzungen bedeuten</h2>
			<dl>
				<?php foreach ( afk_ns_fahrzeug_abkuerzungen() as $k => $t ) : ?>
					<div><dt><?php echo esc_html( $k ); ?></dt><dd><?php echo esc_html( $t ); ?></dd></div>
				<?php endforeach; ?>
			</dl>
		</section>

		<?php if ( trim( get_the_content() ) ) : ?>
			<div class="entry fzg-text"><?php the_content(); ?></div>
		<?php endif; ?>
	</div>
	<?php
endwhile;

get_footer();

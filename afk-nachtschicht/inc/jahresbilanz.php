<?php
/**
 * Jahresbilanz (Daten aus AFK Core): Kasten für die Startseite und Bausteine der Bilanzseite.
 *
 * @package afk-nachtschicht
 */

defined( 'ABSPATH' ) || exit;

/**
 * Kennzahlen einer Bilanz als Liste [Zahl, Text, Zusatz].
 *
 * @param array $b      Bilanz aus afk_bilanz().
 * @param bool  $voll   Mit Vorjahr und Jugend.
 * @return array
 */
function afk_ns_bilanz_kennzahlen( $b, $voll = false ) {
	$k     = array();
	$zusatz = '';
	if ( $voll && $b['vorjahr'] ) {
		$p      = (int) round( ( $b['alarme'] - $b['vorjahr'] ) / $b['vorjahr'] * 100 );
		$zusatz = 0 === $p ? 'gleich viele wie ' . ( $b['jahr'] - 1 ) : ( $p > 0 ? '▲ ' : '▼ ' ) . abs( $p ) . ' % zu ' . ( $b['jahr'] - 1 );
	}
	$k[] = array( number_format_i18n( $b['alarme'] ), 'Alarmierungen', $zusatz );
	if ( null !== $b['stunden'] ) {
		$k[] = array( number_format_i18n( $b['stunden'] ), 'Einsatzstunden', '' );
	}
	if ( null !== $b['mitglieder'] ) {
		$txt = 'Mitglieder in ' . count( afk_ns_wehren() ) . ' Feuerwehren';
		if ( $voll && null !== $b['jugend'] ) {
			$txt = 'Mitglieder, davon ' . number_format_i18n( $b['jugend'] ) . ' in der Feuerwehrjugend';
		}
		$k[] = array( number_format_i18n( $b['mitglieder'] ), $txt, '' );
	}
	return $k;
}

/**
 * Kennzahlen ausgeben.
 *
 * @param array $kennzahlen Liste aus afk_ns_bilanz_kennzahlen().
 */
function afk_ns_bilanz_stats( $kennzahlen ) {
	?>
	<div class="stats stats--bilanz">
		<?php foreach ( $kennzahlen as $s ) : ?>
			<div class="stat">
				<div class="stat__num"><?php echo esc_html( $s[0] ); ?></div>
				<div class="stat__label"><?php echo esc_html( $s[1] ); ?></div>
				<?php if ( $s[2] ) : ?><div class="stat__extra"><?php echo esc_html( $s[2] ); ?></div><?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
	<?php
}

/**
 * Kasten „Jahresbilanz“ auf der Startseite.
 */
function afk_ns_bilanz_startseite() {
	if ( ! function_exists( 'afk_bilanz_startseite' ) ) {
		return;
	}
	$b   = afk_bilanz_startseite();
	$url = afk_ns_seite_mit_vorlage( 'page-jahresbilanz.php' );
	if ( ! $b ) {
		return;
	}
	?>
	<section class="section section--tight-top" aria-labelledby="afk-bilanz-h">
		<div class="wrap">
			<div class="section-head">
				<div>
					<p class="eyebrow eyebrow--gelb">Jahresbilanz <?php echo esc_html( $b['jahr'] ); ?></p>
					<h2 class="section-title" id="afk-bilanz-h">Ein Jahr im Abschnitt</h2>
				</div>
				<?php if ( $url ) : ?>
					<a class="more-link" href="<?php echo esc_url( add_query_arg( 'jahr', $b['jahr'], $url ) ); ?>">Ganze Bilanz ansehen →</a>
				<?php endif; ?>
			</div>
			<?php afk_ns_bilanz_stats( afk_ns_bilanz_kennzahlen( $b ) ); ?>
		</div>
	</section>
	<?php
}

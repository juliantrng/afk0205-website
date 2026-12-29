<?php
/**
 * Fußbereich.
 *
 * @package afk-nachtschicht
 */

defined( 'ABSPATH' ) || exit;
$afk_mail = get_theme_mod( 'afk_email', 'info@afk-millstatt-radenthein.at' );
$afk_tg   = get_theme_mod( 'afk_telegram', '' );
?>
</main>

<footer class="site-footer">
	<div class="wrap site-footer__inner">
		<div class="site-footer__marke">
			<a class="site-footer__logo" href="<?php echo esc_url( home_url( '/' ) ); ?>" aria-label="Zur Startseite"><?php echo afk_ns_logo_img(); // phpcs:ignore WordPress.Security.EscapeOutput ?></a>
			<p class="site-footer__claim">Zwölf Freiwillige Feuerwehren in Bad Kleinkirchheim, Millstatt und Radenthein – ehrenamtlich im Einsatz, rund um die Uhr.</p>
			<?php if ( $afk_mail ) : ?>
				<a class="site-footer__kontakt" href="mailto:<?php echo esc_attr( antispambot( $afk_mail ) ); ?>">
					<?php echo afk_ns_icon( 'mail' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
					<span><span class="site-footer__kontakt-label">Schreiben Sie uns</span><span class="site-footer__kontakt-mail"><?php echo esc_html( antispambot( $afk_mail ) ); ?></span></span>
				</a>
			<?php endif; ?>
			<?php
			$afk_social = array_filter(
				array(
					'Facebook'  => get_theme_mod( 'afk_facebook', '' ),
					'Instagram' => get_theme_mod( 'afk_instagram', '' ),
					'Telegram'  => $afk_tg,
				)
			);
			?>
			<?php if ( $afk_social ) : ?>
				<ul class="site-footer__social" aria-label="Der Abschnitt in sozialen Medien">
					<?php foreach ( $afk_social as $afk_n => $afk_u ) : ?>
						<li><a href="<?php echo esc_url( $afk_u ); ?>" rel="noopener" target="_blank"><?php echo esc_html( $afk_n ); ?> <span aria-hidden="true">↗</span><span class="screen-reader-text"> (öffnet in neuem Fenster)</span></a></li>
					<?php endforeach; ?>
				</ul>
			<?php endif; ?>
		</div>
		<?php $afk_fg = afk_ns_footer_gruppen(); ?>
		<nav class="site-footer__cols" aria-label="Fußzeile">
			<div>
				<h2 class="site-footer__h">Abschnitt</h2>
				<ul class="footer-nav">
					<li><a href="<?php echo esc_url( afk_ns_alle_berichte_url() ); ?>">Alle Berichte</a></li>
					<li><a href="<?php echo esc_url( afk_ns_feuerwehren_url() ); ?>">Feuerwehren</a></li>
					<?php $afk_fj = get_page_by_path( 'feuerwehrjugend' ); ?>
					<?php if ( $afk_fj && 'publish' === $afk_fj->post_status ) : ?><li><a href="<?php echo esc_url( get_permalink( $afk_fj ) ); ?>">Feuerwehrjugend</a></li><?php endif; ?>
					<?php $afk_al = afk_ns_seite_mit_vorlage( 'page-alarmierungen.php' ); ?>
					<?php if ( $afk_al ) : ?><li><a href="<?php echo esc_url( $afk_al ); ?>">Alarmierungen</a></li><?php endif; ?>
					<?php $afk_te = afk_ns_termine_url(); ?>
					<?php if ( $afk_te ) : ?><li><a href="<?php echo esc_url( $afk_te ); ?>">Termine</a></li><?php endif; ?>
				</ul>
			</div>
			<?php if ( $afk_fg['service'] || $afk_fg['recht'] ) : ?>
				<?php foreach ( array( 'service' => 'Service', 'recht' => 'Rechtliches' ) as $afk_k => $afk_h ) : ?>
					<?php if ( $afk_fg[ $afk_k ] ) : ?>
						<div>
							<h2 class="site-footer__h"><?php echo esc_html( $afk_h ); ?></h2>
							<ul class="footer-nav">
								<?php foreach ( $afk_fg[ $afk_k ] as $afk_i ) : ?>
									<li><a href="<?php echo esc_url( $afk_i['url'] ); ?>"><?php echo esc_html( $afk_i['titel'] ); ?></a></li>
								<?php endforeach; ?>
							</ul>
						</div>
					<?php endif; ?>
				<?php endforeach; ?>
			<?php else : ?>
				<div>
					<h2 class="site-footer__h">Rechtliches</h2>
					<?php wp_nav_menu( array( 'theme_location' => 'footer', 'container' => false, 'menu_class' => 'footer-nav', 'depth' => 1, 'fallback_cb' => 'afk_ns_footer_fallback' ) ); ?>
				</div>
			<?php endif; ?>
		</nav>
	</div>
	<div class="wrap"><div class="site-footer__unten">
		<p class="site-footer__copy">© <?php echo esc_html( wp_date( 'Y' ) ); ?> <?php bloginfo( 'name' ); ?></p>
		<p class="site-footer__copy site-footer__notruf">Notruf Feuerwehr <a href="tel:122">122</a> · Euronotruf <a href="tel:112">112</a></p>
	</div></div>
</footer>

<?php wp_footer(); ?>
</body>
</html>

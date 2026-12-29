<?php
/**
 * Seiten mit Seitenleiste: Links im selben Menübereich, Notruf, Mitmachen.
 *
 * @package afk-nachtschicht
 */

defined( 'ABSPATH' ) || exit;

/**
 * Menübereich der aktuellen Seite (Elternpunkt und seine Unterpunkte im Hauptmenü).
 *
 * @return array|null array( 'titel' => …, 'links' => array( array( url, titel, aktiv ) ) )
 */
function afk_ns_menuebereich() {
	$orte = get_nav_menu_locations();
	if ( empty( $orte['primary'] ) ) {
		return null;
	}
	$items = wp_get_nav_menu_items( $orte['primary'] );
	if ( ! $items ) {
		return null;
	}
	$id     = get_queried_object_id();
	$url    = untrailingslashit( (string) get_permalink( $id ) );
	$archiv = is_singular( 'afk_tipp' ) ? untrailingslashit( (string) get_post_type_archive_link( 'afk_tipp' ) ) : '';
	$hier   = null;
	foreach ( $items as $it ) {
		$it_url = untrailingslashit( (string) $it->url );
		if ( ( 'post_type' === $it->type && (int) $it->object_id === $id ) || $it_url === $url || ( $archiv && $it_url === $archiv ) ) {
			$hier = $it;
			break;
		}
	}
	if ( ! $hier ) {
		return null;
	}
	$eltern_id = (int) $hier->menu_item_parent ? (int) $hier->menu_item_parent : (int) $hier->ID;
	$eltern    = null;
	$kinder    = array();
	foreach ( $items as $it ) {
		if ( (int) $it->ID === $eltern_id ) {
			$eltern = $it;
		} elseif ( (int) $it->menu_item_parent === $eltern_id ) {
			$kinder[] = $it;
		}
	}
	if ( ! $eltern || count( $kinder ) < 2 ) {
		return null;
	}
	$links = array();
	foreach ( $kinder as $k ) {
		$links[] = array( $k->url, $k->title, (int) $k->ID === (int) $hier->ID );
	}
	return array( 'titel' => $eltern->title, 'links' => $links );
}

/**
 * Seitenleiste für Seiten.
 */
function afk_ns_seiten_aside() {
	$bereich = afk_ns_menuebereich();
	$slug    = is_page() ? get_post_field( 'post_name', get_queried_object_id() ) : '';
	$mm_url  = get_theme_mod( 'afk_mitmachen_url', '' );
	$ist_mm  = $mm_url && untrailingslashit( $mm_url ) === untrailingslashit( (string) get_permalink() );
	?>
	<aside class="page-layout__aside" aria-label="Weitere Informationen">
		<?php if ( $bereich ) : ?>
			<nav class="box bereich" aria-label="<?php echo esc_attr( $bereich['titel'] ); ?>">
				<h2 class="box__title"><?php echo esc_html( $bereich['titel'] ); ?></h2>
				<ul class="bereich__liste">
					<?php foreach ( $bereich['links'] as $l ) : ?>
						<li><a href="<?php echo esc_url( $l[0] ); ?>"<?php echo $l[2] ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $l[1] ); ?></a></li>
					<?php endforeach; ?>
				</ul>
			</nav>
		<?php endif; ?>

		<?php if ( 'der-richtige-notruf' !== $slug ) : ?>
			<div class="box notruf-box">
				<h2 class="box__title">Im Notfall</h2>
				<ul class="notruf-box__liste">
					<li><a class="notruf-box__fw" href="tel:122"><span>122</span> Feuerwehr</a></li>
					<li><a href="tel:144"><span>144</span> Rettung</a></li>
					<li><a href="tel:133"><span>133</span> Polizei</a></li>
					<li><a href="tel:112"><span>112</span> Euronotruf</a></li>
				</ul>
			</div>
		<?php endif; ?>

		<?php if ( ! $ist_mm && 'mitmachen' !== $slug ) : ?>
			<div class="box mitmach-box">
				<h2 class="box__title">Werde Teil davon</h2>
				<p>Jede Feuerwehr im Abschnitt sucht Verstärkung – in der Feuerwehrjugend und im aktiven Dienst.</p>
				<a class="btn btn--red" href="<?php echo esc_url( $mm_url ? $mm_url : afk_ns_feuerwehren_url() ); ?>"><?php echo $mm_url ? 'So wirst du Mitglied' : 'Feuerwehr in meiner Nähe'; ?></a>
			</div>
		<?php endif; ?>
	</aside>
	<?php
}

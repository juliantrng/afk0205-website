<?php
/**
 * Jahresbilanz: einmal im Jahr eingetragene Einsatzzahlen des Abschnitts.
 *
 * Je Feuerwehr: Brand-, technische und sonstige Einsätze sowie Mitglieder.
 * Für den Abschnitt: Einsatzstunden, Jugendmitglieder und ein Quellen-/Stand-Vermerk.
 * Summen, Vorjahresvergleich und Anteile rechnet die Website selbst aus.
 * Leere Felder bleiben leer und werden auf der Seite weggelassen.
 *
 * @package afk-core
 */

defined( 'ABSPATH' ) || exit;

const AFK_BILANZ_OPTION = 'afk_bilanz';
const AFK_BILANZ_CAP    = 'edit_others_posts';

/**
 * Alle gespeicherten Daten (Jahr => Daten).
 *
 * @return array
 */
function afk_bilanz_alle() {
	$d = get_option( AFK_BILANZ_OPTION, array() );
	return is_array( $d ) ? $d : array();
}

/**
 * Feuerwehren (Unterbegriffe der Taxonomie) nach Name.
 *
 * @return WP_Term[]
 */
function afk_bilanz_wehren() {
	if ( ! taxonomy_exists( 'feuerwehr' ) ) {
		return array();
	}
	$t = get_terms( array( 'taxonomy' => 'feuerwehr', 'hide_empty' => false, 'orderby' => 'name' ) );
	if ( ! $t || is_wp_error( $t ) ) {
		return array();
	}
	return array_values( array_filter( $t, function ( $x ) { return (int) $x->parent > 0; } ) );
}

/**
 * Wert als Zahl oder null (leer).
 *
 * @param mixed $v Wert.
 * @return int|null
 */
function afk_bilanz_zahl( $v ) {
	if ( null === $v || '' === $v ) {
		return null;
	}
	$v = preg_replace( '/[^\d]/', '', (string) $v );
	return '' === $v ? null : (int) $v;
}

/**
 * Jahre mit eingetragenen Alarmierungen, neuestes zuerst.
 *
 * @return int[]
 */
function afk_bilanz_jahre() {
	$j = array();
	foreach ( afk_bilanz_alle() as $jahr => $d ) {
		$b = afk_bilanz( (int) $jahr );
		if ( $b && $b['alarme'] > 0 ) {
			$j[] = (int) $jahr;
		}
	}
	rsort( $j );
	return $j;
}

/**
 * Ausgewertete Bilanz eines Jahres.
 *
 * @param int $jahr Jahr.
 * @return array|null
 */
function afk_bilanz( $jahr ) {
	$alle = afk_bilanz_alle();
	if ( empty( $alle[ $jahr ] ) ) {
		return null;
	}
	$d    = $alle[ $jahr ];
	$arten = array( 'brand' => 0, 'technisch' => 0, 'sonstige' => 0 );
	$mitgl = 0;
	$hat_m = false;
	$ff    = array();
	foreach ( afk_bilanz_wehren() as $t ) {
		$w = isset( $d['ff'][ $t->term_id ] ) ? (array) $d['ff'][ $t->term_id ] : array();
		$summe = null;
		foreach ( array_keys( $arten ) as $a ) {
			$z = afk_bilanz_zahl( $w[ $a ] ?? null );
			if ( null !== $z ) {
				$arten[ $a ] += $z;
				$summe        = (int) $summe + $z;
			}
		}
		$m = afk_bilanz_zahl( $w['mitglieder'] ?? null );
		if ( null !== $m ) {
			$mitgl += $m;
			$hat_m  = true;
		}
		if ( null !== $summe ) {
			$ff[] = array( 'term' => $t, 'alarme' => $summe, 'mitglieder' => $m );
		}
	}
	usort( $ff, function ( $a, $b ) { return $b['alarme'] <=> $a['alarme'] ?: strcmp( $a['term']->name, $b['term']->name ); } );
	$alarme = array_sum( $arten );

	$vorjahr = null;
	if ( ! empty( $alle[ $jahr - 1 ] ) ) {
		$v = afk_bilanz( $jahr - 1 );
		if ( $v && $v['alarme'] > 0 ) {
			$vorjahr = $v['alarme'];
		}
	}

	return array(
		'jahr'       => (int) $jahr,
		'alarme'     => $alarme,
		'arten'      => $arten,
		'stunden'    => afk_bilanz_zahl( $d['stunden'] ?? null ),
		'mitglieder' => $hat_m ? $mitgl : null,
		'jugend'     => afk_bilanz_zahl( $d['jugend'] ?? null ),
		'stand'      => (string) ( $d['stand'] ?? '' ),
		'start'      => ! empty( $d['start'] ),
		'ff'         => $ff,
		'vorjahr'    => $vorjahr,
	);
}

/**
 * Bilanz für die Startseite (neuestes Jahr mit Häkchen und Zahlen).
 *
 * @return array|null
 */
function afk_bilanz_startseite() {
	foreach ( afk_bilanz_jahre() as $j ) {
		$b = afk_bilanz( $j );
		if ( $b['start'] ) {
			return $b;
		}
	}
	return null;
}

/* =====================================================================
 * Backend
 * =================================================================== */

/**
 * Menüpunkt.
 */
function afk_bilanz_menu() {
	add_menu_page( 'Jahresbilanz', 'Jahresbilanz', AFK_BILANZ_CAP, 'afk-jahresbilanz', 'afk_bilanz_seite', 'dashicons-chart-bar', 26 );
}
add_action( 'admin_menu', 'afk_bilanz_menu' );

/**
 * Speichern.
 */
function afk_bilanz_speichern() {
	if ( ! current_user_can( AFK_BILANZ_CAP ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	check_admin_referer( 'afk_bilanz' );
	$jahr = isset( $_POST['jahr'] ) ? absint( $_POST['jahr'] ) : 0;
	if ( $jahr < 2000 || $jahr > (int) gmdate( 'Y' ) + 1 ) {
		wp_die( 'Ungültiges Jahr.' );
	}
	$in  = isset( $_POST['afk_bilanz'] ) ? wp_unslash( $_POST['afk_bilanz'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- unten Feld für Feld bereinigt.
	$neu = array(
		'stunden' => afk_bilanz_zahl( $in['stunden'] ?? null ),
		'jugend'  => afk_bilanz_zahl( $in['jugend'] ?? null ),
		'stand'   => sanitize_text_field( $in['stand'] ?? '' ),
		'start'   => ! empty( $in['start'] ),
		'ff'      => array(),
	);
	foreach ( afk_bilanz_wehren() as $t ) {
		$w = isset( $in['ff'][ $t->term_id ] ) ? (array) $in['ff'][ $t->term_id ] : array();
		$z = array();
		foreach ( array( 'brand', 'technisch', 'sonstige', 'mitglieder' ) as $k ) {
			$z[ $k ] = afk_bilanz_zahl( $w[ $k ] ?? null );
		}
		$neu['ff'][ $t->term_id ] = $z;
	}
	$alle          = afk_bilanz_alle();
	$alle[ $jahr ] = $neu;
	krsort( $alle );
	update_option( AFK_BILANZ_OPTION, $alle, false );
	wp_safe_redirect( admin_url( 'admin.php?page=afk-jahresbilanz&jahr=' . $jahr . '&gespeichert=1' ) );
	exit;
}
add_action( 'admin_post_afk_bilanz', 'afk_bilanz_speichern' );

/**
 * Seite im Backend.
 */
function afk_bilanz_seite() {
	if ( ! current_user_can( AFK_BILANZ_CAP ) ) {
		return;
	}
	// phpcs:disable WordPress.Security.NonceVerification.Recommended
	$jahr = isset( $_GET['jahr'] ) ? absint( $_GET['jahr'] ) : 0;
	if ( ! $jahr ) {
		$jahr = (int) gmdate( 'n' ) <= 6 ? (int) gmdate( 'Y' ) - 1 : (int) gmdate( 'Y' );
	}
	$ok = ! empty( $_GET['gespeichert'] );
	// phpcs:enable
	$alle = afk_bilanz_alle();
	$neu  = empty( $alle[ $jahr ] );
	$d    = $neu ? array() : $alle[ $jahr ];
	$jahre = array_unique( array_merge( array_map( 'intval', array_keys( $alle ) ), range( (int) gmdate( 'Y' ), (int) gmdate( 'Y' ) - 3 ) ) );
	rsort( $jahre );
	$b    = afk_bilanz( $jahr );
	$f    = function ( $v ) { return null === $v || '' === $v ? '' : (int) $v; };
	?>
	<div class="wrap">
		<h1>Jahresbilanz</h1>
		<?php if ( $ok ) : ?><div class="notice notice-success is-dismissible"><p>Gespeichert.</p></div><?php endif; ?>
		<p>Einmal im Jahr die Zahlen vom Abschnitt eintragen. Summen, Vergleich zum Vorjahr und Anteile rechnet die Website selbst aus. Leere Felder werden auf der Seite einfach weggelassen.</p>

		<form method="get" style="margin:12px 0">
			<input type="hidden" name="page" value="afk-jahresbilanz">
			<label for="afk-b-jahr"><strong>Jahr</strong></label>
			<select id="afk-b-jahr" name="jahr" onchange="this.form.submit()">
				<?php foreach ( $jahre as $j ) : ?>
					<option value="<?php echo esc_attr( $j ); ?>" <?php selected( $jahr, $j ); ?>><?php echo esc_html( $j . ( empty( $alle[ $j ] ) ? '' : ' ✓' ) ); ?></option>
				<?php endforeach; ?>
			</select>
			<noscript><button class="button">Wechseln</button></noscript>
		</form>

		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
			<?php wp_nonce_field( 'afk_bilanz' ); ?>
			<input type="hidden" name="action" value="afk_bilanz">
			<input type="hidden" name="jahr" value="<?php echo esc_attr( $jahr ); ?>">

			<h2>Abschnitt <?php echo esc_html( $jahr ); ?></h2>
			<table class="form-table" role="presentation">
				<tr><th scope="row"><label for="afk-b-std">Einsatzstunden</label></th><td><input id="afk-b-std" class="small-text" style="width:8em" inputmode="numeric" name="afk_bilanz[stunden]" value="<?php echo esc_attr( $f( $d['stunden'] ?? null ) ); ?>"></td></tr>
				<tr><th scope="row"><label for="afk-b-jug">davon Feuerwehrjugend</label></th><td><input id="afk-b-jug" class="small-text" style="width:8em" inputmode="numeric" name="afk_bilanz[jugend]" value="<?php echo esc_attr( $f( $d['jugend'] ?? null ) ); ?>"><p class="description">Jugendmitglieder im Abschnitt (in den Mitgliedern unten enthalten).</p></td></tr>
				<tr><th scope="row"><label for="afk-b-stand">Quelle / Stand</label></th><td><input id="afk-b-stand" class="regular-text" name="afk_bilanz[stand]" value="<?php echo esc_attr( $d['stand'] ?? 'Abschnittsfeuerwehrkommando Millstatt-Radenthein, Stand Jänner ' . ( $jahr + 1 ) ); ?>"></td></tr>
				<tr><th scope="row">Startseite</th><td><label><input type="checkbox" name="afk_bilanz[start]" value="1" <?php checked( ! empty( $d['start'] ) ); ?>> Kasten „Jahresbilanz <?php echo esc_html( $jahr ); ?>“ auf der Startseite zeigen</label></td></tr>
			</table>

			<h2>Einsätze und Mitglieder je Feuerwehr</h2>
			<table class="widefat striped" style="max-width:820px">
				<thead><tr><th>Feuerwehr</th><th>Brand</th><th>Technisch</th><th>Sonstige</th><th>Mitglieder</th></tr></thead>
				<tbody>
				<?php
				foreach ( afk_bilanz_wehren() as $t ) :
					$w = isset( $d['ff'][ $t->term_id ] ) ? (array) $d['ff'][ $t->term_id ] : array();
					if ( $neu ) {
						$p = function_exists( 'get_field' ) ? get_field( 'afk_mitglieder', 'term_' . $t->term_id ) : '';
						$w['mitglieder'] = afk_bilanz_zahl( $p );
					}
					?>
					<tr>
						<td><?php echo esc_html( $t->name ); ?></td>
						<?php foreach ( array( 'brand' => 'Brand', 'technisch' => 'Technisch', 'sonstige' => 'Sonstige', 'mitglieder' => 'Mitglieder' ) as $k => $l ) : ?>
							<td><input style="width:6em" inputmode="numeric" aria-label="<?php echo esc_attr( $l . ' – ' . $t->name ); ?>" name="afk_bilanz[ff][<?php echo esc_attr( $t->term_id ); ?>][<?php echo esc_attr( $k ); ?>]" value="<?php echo esc_attr( $f( $w[ $k ] ?? null ) ); ?>"></td>
						<?php endforeach; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
				<?php if ( $b ) : ?>
					<tfoot><tr><th>Summe (gespeichert)</th><th><?php echo esc_html( $b['arten']['brand'] ); ?></th><th><?php echo esc_html( $b['arten']['technisch'] ); ?></th><th><?php echo esc_html( $b['arten']['sonstige'] ); ?></th><th><?php echo esc_html( null === $b['mitglieder'] ? '–' : $b['mitglieder'] ); ?></th></tr></tfoot>
				<?php endif; ?>
			</table>
			<?php if ( $neu ) : ?><p class="description">Mitglieder sind aus den Feuerwehr-Profilen vorausgefüllt, wo vorhanden.</p><?php endif; ?>
			<?php submit_button( 'Jahresbilanz ' . $jahr . ' speichern' ); ?>
		</form>
	</div>
	<?php
}

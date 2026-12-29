<?php
/**
 * Medien: schlankere Bildgrößen für neue Uploads und ein Werkzeug,
 * das alte, nicht mehr verwendete Bildgrößen früherer Themes und Plugins löscht.
 *
 * Werkzeuge → Medien aufräumen
 *
 * @package afk-core
 */

defined( 'ABSPATH' ) || exit;

/* -------------------------------------------------------------------------
 * Neue Uploads
 * ---------------------------------------------------------------------- */

/**
 * Die 2048er-Größe wird nicht gebraucht: Titelbilder nutzen „afk-hero“ (2000 px),
 * alles andere ist kleiner. Spart rund ein Viertel Speicher pro Foto.
 *
 * @param array $sizes Größen.
 * @return array
 */
function afk_medien_groessen( $sizes ) {
	unset( $sizes['2048x2048'] );
	return $sizes;
}
add_filter( 'intermediate_image_sizes_advanced', 'afk_medien_groessen' );

/**
 * JPEG-Qualität der verkleinerten Bilder: 78 statt 82 – am Bildschirm kein sichtbarer Unterschied.
 *
 * @param int    $q    Qualität.
 * @param string $mime MIME-Typ.
 * @return int
 */
function afk_medien_qualitaet( $q, $mime = '' ) {
	return in_array( $mime, array( 'image/jpeg', 'image/webp' ), true ) ? 78 : $q;
}
add_filter( 'wp_editor_set_quality', 'afk_medien_qualitaet', 10, 2 );

/**
 * Verkleinerte Fassungen von JPEGs als WebP speichern (etwa ein Drittel kleiner),
 * sofern der Server WebP schreiben kann. Das Original bleibt JPEG.
 *
 * @param array $formate Zuordnung Quell-MIME => Ziel-MIME.
 * @return array
 */
function afk_medien_webp( $formate ) {
	static $kann = null;
	if ( null === $kann ) {
		$kann = wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
	}
	if ( $kann && (bool) apply_filters( 'afk_medien_webp', true ) ) {
		$formate['image/jpeg'] = 'image/webp';
	}
	return $formate;
}
add_filter( 'image_editor_output_format', 'afk_medien_webp' );

/* -------------------------------------------------------------------------
 * Aufräumen
 * ---------------------------------------------------------------------- */

/**
 * Namen der Bildgrößen, die das aktive Theme und WordPress noch erzeugen.
 *
 * @return string[]
 */
function afk_medien_benoetigt() {
	$namen = array_keys( wp_get_registered_image_subsizes() );
	$namen = array_diff( $namen, array( '2048x2048' ) );
	return array_values( $namen );
}

/**
 * Alle Dateinamen aus dem Upload-Ordner, die in Beiträgen, Seiten oder Feldern direkt verlinkt sind.
 * Solche Dateien werden nie gelöscht, auch wenn ihre Größe nicht mehr registriert ist.
 *
 * @return array<string,bool>
 */
function afk_medien_verlinkt() {
	$cache = get_transient( 'afk_medien_verlinkt' );
	if ( is_array( $cache ) ) {
		return $cache;
	}
	global $wpdb;
	$namen = array();
	$muster = '#/wp-content/uploads/[^"\'\s\)<>?]+?\.(?:jpe?g|png|webp|gif|heic)#i';
	$quellen = array(
		"SELECT post_content AS t FROM {$wpdb->posts} WHERE post_status NOT IN ('auto-draft') AND post_content LIKE '%wp-content/uploads%'",
		"SELECT meta_value AS t FROM {$wpdb->postmeta} WHERE meta_value LIKE '%wp-content/uploads%'",
		"SELECT meta_value AS t FROM {$wpdb->termmeta} WHERE meta_value LIKE '%wp-content/uploads%'",
		"SELECT option_value AS t FROM {$wpdb->options} WHERE option_value LIKE '%wp-content/uploads%'",
	);
	foreach ( $quellen as $sql ) {
		foreach ( (array) $wpdb->get_col( $sql ) as $t ) { // phpcs:ignore WordPress.DB
			if ( preg_match_all( $muster, $t, $m ) ) {
				foreach ( $m[0] as $u ) {
					$namen[ wp_basename( rawurldecode( $u ) ) ] = true;
				}
			}
		}
	}
	set_transient( 'afk_medien_verlinkt', $namen, HOUR_IN_SECONDS );
	return $namen;
}

/**
 * Ein Anhang: nicht mehr benötigte Größen finden und – wenn $loeschen – entfernen.
 *
 * @param int  $id       Anhang.
 * @param bool $loeschen  Wirklich löschen.
 * @param bool $originale Unskalierte Originale neben „-scaled“-Fassungen löschen.
 * @return array{dateien:int,bytes:int,original:int,original_bytes:int}
 */
function afk_medien_anhang( $id, $loeschen, $originale = false ) {
	$erg  = array( 'dateien' => 0, 'bytes' => 0, 'original' => 0, 'original_bytes' => 0 );
	$meta = wp_get_attachment_metadata( $id );
	if ( empty( $meta['file'] ) ) {
		return $erg;
	}
	$basis = trailingslashit( wp_get_upload_dir()['basedir'] );
	$ordner = trailingslashit( dirname( $basis . $meta['file'] ) );

	// Unskaliertes Original neben der „-scaled“-Fassung: nur auf ausdrücklichen Wunsch löschen,
	// und nie, wenn es irgendwo direkt verlinkt ist.
	if ( ! empty( $meta['original_image'] ) && file_exists( $ordner . $meta['original_image'] ) ) {
		$orig_verlinkt = isset( afk_medien_verlinkt()[ $meta['original_image'] ] );
		if ( ! $orig_verlinkt ) {
			$erg['original']       = 1;
			$erg['original_bytes'] = (int) filesize( $ordner . $meta['original_image'] );
			if ( $originale ) {
				wp_delete_file( $ordner . $meta['original_image'] );
				unset( $meta['original_image'] );
				wp_update_attachment_metadata( $id, $meta );
			}
		}
	}
	if ( empty( $meta['sizes'] ) || ! is_array( $meta['sizes'] ) ) {
		return $erg;
	}

	$behalten  = afk_medien_benoetigt();
	$verlinkt  = afk_medien_verlinkt();
	$geschuetzt = array( wp_basename( $meta['file'] ) => true );
	if ( ! empty( $meta['original_image'] ) ) {
		$geschuetzt[ $meta['original_image'] ] = true;
	}
	foreach ( $meta['sizes'] as $name => $s ) {
		if ( in_array( $name, $behalten, true ) && ! empty( $s['file'] ) ) {
			$geschuetzt[ $s['file'] ] = true;
		}
	}

	$geaendert = false;
	foreach ( $meta['sizes'] as $name => $s ) {
		if ( in_array( $name, $behalten, true ) || empty( $s['file'] ) ) {
			continue;
		}
		$datei = $s['file'];
		if ( isset( $geschuetzt[ $datei ] ) || isset( $verlinkt[ $datei ] ) ) {
			// Dieselbe Datei wird von einer benötigten Größe oder direkt im Inhalt verwendet.
			if ( ! isset( $verlinkt[ $datei ] ) ) {
				unset( $meta['sizes'][ $name ] );
				$geaendert = true;
			}
			continue;
		}
		$pfad = $ordner . $datei;
		if ( file_exists( $pfad ) ) {
			++$erg['dateien'];
			$erg['bytes'] += (int) filesize( $pfad );
			if ( $loeschen ) {
				wp_delete_file( $pfad );
			}
		}
		if ( $loeschen ) {
			unset( $meta['sizes'][ $name ] );
			$geaendert = true;
		}
	}
	if ( $loeschen && $geaendert ) {
		wp_update_attachment_metadata( $id, $meta );
	}
	return $erg;
}

/**
 * AJAX: einen Stapel Anhänge prüfen oder aufräumen.
 */
function afk_medien_ajax() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_send_json_error( 'Keine Berechtigung.', 403 );
	}
	check_ajax_referer( 'afk_medien', 'nonce' );
	$loeschen  = ! empty( $_POST['loeschen'] );
	$originale = ! empty( $_POST['originale'] );
	$ab       = isset( $_POST['ab'] ) ? (int) $_POST['ab'] : 0;
	$anzahl   = 60;

	global $wpdb;
	$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB
		$wpdb->prepare(
			"SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%%' AND ID > %d ORDER BY ID ASC LIMIT %d",
			$ab,
			$anzahl
		)
	);
	$summe = array( 'dateien' => 0, 'bytes' => 0, 'original' => 0, 'original_bytes' => 0 );
	foreach ( $ids as $id ) {
		$e = afk_medien_anhang( (int) $id, $loeschen, $originale );
		foreach ( $summe as $k => $v ) {
			$summe[ $k ] = $v + $e[ $k ];
		}
	}
	wp_send_json_success(
		array(
			'weiter' => count( $ids ) === $anzahl ? (int) end( $ids ) : 0,
			'anzahl' => count( $ids ),
			'summe'  => $summe,
		)
	);
}
add_action( 'wp_ajax_afk_medien', 'afk_medien_ajax' );

/**
 * Menüpunkt.
 */
function afk_medien_menue() {
	add_management_page( 'Medien aufräumen', 'Medien aufräumen', 'manage_options', 'afk-medien', 'afk_medien_seite' );
}
add_action( 'admin_menu', 'afk_medien_menue' );

/**
 * Werkzeugseite.
 */
function afk_medien_seite() {
	$webp = wp_image_editor_supports( array( 'mime_type' => 'image/webp' ) );
	?>
	<div class="wrap">
		<h1>Medien aufräumen</h1>
		<p>Frühere Themes und Plugins haben zu jedem Foto eigene Bildgrößen angelegt, die die Website nicht mehr verwendet. Dieses Werkzeug zählt sie und kann sie löschen. Originale, die von WordPress verwendeten Größen und alle Dateien, die irgendwo direkt verlinkt sind, bleiben unangetastet.</p>
		<p>Noch benötigte Größen: <code><?php echo esc_html( implode( ', ', afk_medien_benoetigt() ) ); ?></code></p>
		<p>Neue Uploads: verkleinerte Fassungen mit Qualität 78<?php echo $webp ? ' als WebP' : ' (WebP wird vom Server nicht unterstützt, daher JPEG)'; ?>, ohne 2048-px-Größe.</p>
		<p>
			<button class="button" id="afk-m-pruefen">Prüfen (löscht nichts)</button>
			<button class="button button-primary" id="afk-m-loeschen" disabled>Alte Größen löschen</button>
			<button class="button" id="afk-m-originale" disabled>Unskalierte Originale löschen</button>
		</p>
		<div id="afk-m-stand" aria-live="polite"></div>
	</div>
	<script>
	( function () {
		const n = <?php echo wp_json_encode( wp_create_nonce( 'afk_medien' ) ); ?>;
		const stand = document.getElementById( 'afk-m-stand' );
		const bP = document.getElementById( 'afk-m-pruefen' ), bL = document.getElementById( 'afk-m-loeschen' ), bO = document.getElementById( 'afk-m-originale' );
		const mb = b => ( b / 1048576 ).toLocaleString( 'de-AT', { maximumFractionDigits: 0 } ) + ' MB';
		async function lauf( loeschen, originale ) {
			bP.disabled = bL.disabled = bO.disabled = true;
			let ab = 0, bilder = 0; const s = { dateien: 0, bytes: 0, original: 0, original_bytes: 0 };
			do {
				const fd = new FormData();
				fd.append( 'action', 'afk_medien' ); fd.append( 'nonce', n ); fd.append( 'ab', ab );
				if ( loeschen ) fd.append( 'loeschen', '1' );
				if ( originale ) fd.append( 'originale', '1' );
				const r = await ( await fetch( ajaxurl, { method: 'POST', body: fd, credentials: 'same-origin' } ) ).json();
				if ( ! r.success ) { stand.textContent = 'Fehler: ' + ( r.data || 'unbekannt' ); return; }
				for ( const k in s ) s[ k ] += r.data.summe[ k ];
				bilder += r.data.anzahl; ab = r.data.weiter;
				stand.innerHTML = '<p>' + bilder + ' Bilder ' + ( loeschen ? 'aufgeräumt' : 'geprüft' ) + ' …</p>';
			} while ( ab );
			stand.innerHTML = '<p><strong>' + bilder + ' Bilder ' + ( loeschen ? 'aufgeräumt' : 'geprüft' ) + '.</strong></p>' +
				'<p>Nicht mehr benötigte Bildgrößen: <strong>' + s.dateien + ' Dateien, ' + mb( s.bytes ) + '</strong>' + ( loeschen ? ' gelöscht.' : '.' ) + '</p>' +
				'<p>Unskalierte Originale neben „-scaled“-Fassungen (werden auf der Website nicht angezeigt): ' + s.original + ' Dateien, ' + mb( s.original_bytes ) + ( originale ? ' gelöscht.' : '.' ) + '</p>';
			bP.disabled = false; bL.disabled = loeschen || ! s.dateien; bO.disabled = originale || ! s.original;
		}
		bP.addEventListener( 'click', () => lauf( false, false ) );
		bL.addEventListener( 'click', () => { if ( confirm( 'Alte Bildgrößen endgültig löschen?' ) ) lauf( true, false ); } );
		bO.addEventListener( 'click', () => { if ( confirm( 'Unskalierte Originale endgültig löschen? Die volle Auflösung ist danach nur noch dort vorhanden, wo die Fotos zusätzlich gespeichert sind.' ) ) lauf( false, true ); } );
	} )();
	</script>
	<?php
}

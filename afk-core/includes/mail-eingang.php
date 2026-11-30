<?php
/**
 * Mail-Eingang: Berichte, die an das ÖA-Postfach (oea@…) geschickt werden, automatisch
 * aufbereiten.
 *
 * Ablauf (WP-Cron alle 5 Minuten, große Galerien in Etappen):
 *  1. Neue Mails im Posteingang über Microsoft Graph lesen. Als Bericht zählt eine Mail mit
 *     mindestens einem Foto (ab 40 KB, also keine Signatur-Logos) oder einem Word-Dokument.
 *  2. Text strukturieren (mail-parser.php): Titel, Absätze, Verfasser, Bildquelle, Datum,
 *     Kategorie, Feuerwehren. Der Wortlaut bleibt.
 *  3. Alle Anhänge im SharePoint ablegen:
 *     <Basisordner>/<Jahr>/<Einsätze|Übungen|Allgemein>/<JJJJ-MM-TT>_<Titel>/
 *  4. Fotos in die Mediathek übernehmen (GPS/EXIF wird dabei entfernt), Beitrag als
 *     Entwurf mit Titelbild und Galerie anlegen, Benachrichtigung schicken.
 *  5. Mail in Outlook mit der Kategorie „Website-Entwurf“ markieren.
 *
 * Es wird nie etwas veröffentlicht – nur Entwürfe.
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/mail-parser.php';
require_once __DIR__ . '/mail-links.php';

define( 'AFK_MAIL_OPTION', 'afk_mail' );
define( 'AFK_MAIL_JOBS', 'afk_mail_jobs' );
define( 'AFK_MAIL_GESEHEN', 'afk_mail_gesehen' );
define( 'AFK_MAIL_LOG', 'afk_mail_log' );
define( 'AFK_MAIL_MIN_BILD', 40 * 1024 );

/* =====================================================================
 * Einstellungen
 * =================================================================== */

/**
 * Einstellungen (Zugangsdaten können per Konstante in wp-config.php stehen).
 *
 * @return array
 */
function afk_mail_einstellungen() {
	$o = get_option( AFK_MAIL_OPTION, array() );
	$o = is_array( $o ) ? $o : array();
	$e = array_merge(
		array(
			'aktiv'           => false,
			'tenant'          => '',
			'client_id'       => '',
			'secret'          => '',
			'postfach'        => 'oea@afk-millstatt-radenthein.at',
			'site_url'        => '',
			'bibliothek'      => 'Dokumente',
			'basisordner'     => 'Berichte',
			'benachrichtigen' => (string) get_option( 'admin_email' ),
			'autor'           => 0,
			'ab'              => 0,
			'cursor'          => '',
			'outlook_kat'     => 'Website-Entwurf',
			'site_id'         => '',
			'drive_id'        => '',
			'drive_name'      => '',
		),
		$o
	);
	foreach ( array(
		'tenant'    => 'AFK_MAIL_TENANT',
		'client_id' => 'AFK_MAIL_CLIENT_ID',
		'secret'    => 'AFK_MAIL_SECRET',
	) as $k => $konst ) {
		if ( defined( $konst ) && '' !== (string) constant( $konst ) ) {
			$e[ $k ]           = (string) constant( $konst );
			$e[ $k . '_konst' ] = true;
		}
	}
	return $e;
}

/**
 * Einstellungen speichern (nur übergebene Schlüssel).
 *
 * @param array $neu Werte.
 */
function afk_mail_speichern( $neu ) {
	$alt = get_option( AFK_MAIL_OPTION, array() );
	$alt = is_array( $alt ) ? $alt : array();
	update_option( AFK_MAIL_OPTION, array_merge( $alt, $neu ), false );
}

/**
 * Ist alles eingetragen, was der Abruf braucht?
 *
 * @param array|null $e Einstellungen.
 * @return bool
 */
function afk_mail_bereit( $e = null ) {
	$e = $e ? $e : afk_mail_einstellungen();
	return $e['tenant'] && $e['client_id'] && $e['secret'] && $e['postfach'] && $e['site_url'];
}

/* =====================================================================
 * Protokoll
 * =================================================================== */

/**
 * Eintrag ins Protokoll (die letzten 60).
 *
 * @param string $text    Ergebnis.
 * @param array  $details betreff, von, post_id, ordner_url.
 * @param string $art     ok|info|fehler.
 */
function afk_mail_log( $text, $details = array(), $art = 'info' ) {
	$log = get_option( AFK_MAIL_LOG, array() );
	$log = is_array( $log ) ? $log : array();
	array_unshift(
		$log,
		array_merge(
			array(
				't'    => time(),
				'text' => $text,
				'art'  => $art,
			),
			$details
		)
	);
	update_option( AFK_MAIL_LOG, array_slice( $log, 0, 60 ), false );
}

/* =====================================================================
 * Microsoft Graph
 * =================================================================== */

/**
 * Zugriffstoken (App-Anmeldung, zwischengespeichert).
 *
 * @param bool $neu Cache ignorieren.
 * @return string|WP_Error
 */
function afk_mail_token( $neu = false ) {
	$e = afk_mail_einstellungen();
	$k = 'afk_mail_token_' . md5( $e['tenant'] . $e['client_id'] );
	if ( ! $neu ) {
		$t = get_transient( $k );
		if ( $t ) {
			return $t;
		}
	}
	if ( ! $e['tenant'] || ! $e['client_id'] || ! $e['secret'] ) {
		return new WP_Error( 'afk_mail_zugang', 'Mandanten-ID, Anwendungs-ID oder geheimer Schlüssel fehlen.' );
	}
	$r = wp_remote_post(
		'https://login.microsoftonline.com/' . rawurlencode( $e['tenant'] ) . '/oauth2/v2.0/token',
		array(
			'timeout' => 20,
			'body'    => array(
				'grant_type'    => 'client_credentials',
				'client_id'     => $e['client_id'],
				'client_secret' => $e['secret'],
				'scope'         => 'https://graph.microsoft.com/.default',
			),
		)
	);
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	$d = json_decode( wp_remote_retrieve_body( $r ), true );
	if ( empty( $d['access_token'] ) ) {
		$msg = isset( $d['error_description'] ) ? strtok( (string) $d['error_description'], "\r\n" ) : 'HTTP ' . wp_remote_retrieve_response_code( $r );
		return new WP_Error( 'afk_mail_token', 'Anmeldung bei Microsoft fehlgeschlagen: ' . $msg );
	}
	set_transient( $k, $d['access_token'], max( 60, (int) $d['expires_in'] - 300 ) );
	return $d['access_token'];
}

/**
 * Graph-Aufruf.
 *
 * @param string $methode GET|POST|PATCH|PUT.
 * @param string $pfad    Pfad ab /v1.0 (z. B. „/users/x/messages“) oder volle URL.
 * @param array  $args    body (array → JSON, string → roh), headers, timeout, roh (Antworttext statt JSON), datei (Antwort in Datei schreiben).
 * @return array|string|true|WP_Error
 */
function afk_mail_graph( $methode, $pfad, $args = array() ) {
	$token = afk_mail_token();
	if ( is_wp_error( $token ) ) {
		return $token;
	}
	$url     = 0 === strpos( $pfad, 'https://' ) ? $pfad : 'https://graph.microsoft.com/v1.0' . $pfad;
	$headers = array_merge(
		array(
			'Authorization' => 'Bearer ' . $token,
			'Prefer'        => 'IdType="ImmutableId"',
		),
		isset( $args['headers'] ) ? $args['headers'] : array()
	);
	$req = array(
		'method'  => $methode,
		'timeout' => isset( $args['timeout'] ) ? (int) $args['timeout'] : 30,
		'headers' => $headers,
	);
	if ( isset( $args['body'] ) ) {
		if ( is_array( $args['body'] ) ) {
			$req['body']                       = wp_json_encode( $args['body'] );
			$req['headers']['Content-Type'] = 'application/json';
		} else {
			$req['body'] = $args['body'];
		}
	}
	if ( ! empty( $args['datei'] ) ) {
		$req['stream']   = true;
		$req['filename'] = $args['datei'];
	}
	$r = wp_remote_request( $url, $req );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	$code = (int) wp_remote_retrieve_response_code( $r );
	if ( 401 === $code && empty( $args['_wieder'] ) ) {
		afk_mail_token( true );
		$args['_wieder'] = true;
		return afk_mail_graph( $methode, $pfad, $args );
	}
	if ( $code >= 300 ) {
		$text = ! empty( $args['datei'] ) && file_exists( $args['datei'] ) ? (string) file_get_contents( $args['datei'] ) : wp_remote_retrieve_body( $r ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$d    = json_decode( $text, true );
		$msg  = isset( $d['error']['message'] ) ? $d['error']['message'] : substr( wp_strip_all_tags( $text ), 0, 200 );
		$err  = new WP_Error( 'afk_mail_graph_' . $code, 'Microsoft Graph (' . $code . '): ' . $msg, array( 'status' => $code ) );
		return $err;
	}
	if ( ! empty( $args['datei'] ) ) {
		return true;
	}
	$body = wp_remote_retrieve_body( $r );
	if ( ! empty( $args['roh'] ) ) {
		return $body;
	}
	if ( '' === $body ) {
		return array();
	}
	$d = json_decode( $body, true );
	return is_array( $d ) ? $d : array();
}

/**
 * Pfad aus Ordnernamen für Graph kodieren.
 *
 * @param string $pfad „Berichte/2026/Einsätze/…“.
 * @return string
 */
function afk_mail_pfad_kodieren( $pfad ) {
	return implode( '/', array_map( 'rawurlencode', array_filter( explode( '/', $pfad ), 'strlen' ) ) );
}

/**
 * Ordner- oder Dateiname für SharePoint: verbotene Zeichen weg, Leerzeichen → _.
 *
 * @param string $s   Name.
 * @param int    $max Länge.
 * @return string
 */
function afk_mail_sp_name( $s, $max = 90 ) {
	$s = preg_replace( '/["*:<>?\/\\\\|#%~&{}\x00-\x1F]+/u', '', (string) $s );
	$s = preg_replace( '/\s+/u', '_', trim( $s ) );
	$s = preg_replace( '/_+/', '_', $s );
	$s = trim( $s, '._ ' );
	if ( mb_strlen( $s, 'UTF-8' ) > $max ) {
		$s = rtrim( mb_substr( $s, 0, $max, 'UTF-8' ), '._ ' );
	}
	return $s;
}

/**
 * SharePoint-Website und Bibliothek auflösen (Ergebnis wird gespeichert).
 *
 * @param bool $neu Neu ermitteln.
 * @return array|WP_Error array( site_id, drive_id, drive_name )
 */
function afk_mail_sp_ziel( $neu = false ) {
	$e = afk_mail_einstellungen();
	if ( ! $neu && $e['site_id'] && $e['drive_id'] ) {
		return array(
			'site_id'    => $e['site_id'],
			'drive_id'   => $e['drive_id'],
			'drive_name' => $e['drive_name'],
		);
	}
	$teile = wp_parse_url( trim( $e['site_url'] ) );
	if ( empty( $teile['host'] ) ) {
		return new WP_Error( 'afk_mail_site', 'SharePoint-Adresse fehlt oder ist ungültig.' );
	}
	$pfad = isset( $teile['path'] ) ? untrailingslashit( $teile['path'] ) : '';
	// Nur /sites/<name> bzw. /teams/<name> – Rest der kopierten Adresse (Bibliothek, Ansicht) weg.
	if ( preg_match( '#^/(sites|teams)/[^/]+#i', $pfad, $m ) ) {
		$pfad = $m[0];
	} else {
		$pfad = '';
	}
	$site = afk_mail_graph( 'GET', '/sites/' . $teile['host'] . ( $pfad ? ':/' . afk_mail_pfad_kodieren( rawurldecode( $pfad ) ) . ':' : '' ) . '?$select=id,displayName,webUrl' );
	if ( is_wp_error( $site ) ) {
		return $site;
	}
	if ( empty( $site['id'] ) ) {
		return new WP_Error( 'afk_mail_site', 'SharePoint-Website nicht gefunden.' );
	}
	$drives = afk_mail_graph( 'GET', '/sites/' . rawurlencode( $site['id'] ) . '/drives?$select=id,name,webUrl' );
	if ( is_wp_error( $drives ) ) {
		return $drives;
	}
	$wunsch = afk_mp_norm( $e['bibliothek'] );
	$std    = in_array( $wunsch, array( 'dokumente', 'documents', 'freigegebene dokumente', 'shared documents', '' ), true );
	$treffer = null;
	foreach ( (array) ( $drives['value'] ?? array() ) as $d ) {
		$url = strtolower( rawurldecode( (string) ( $d['webUrl'] ?? '' ) ) );
		if ( afk_mp_norm( $d['name'] ?? '' ) === $wunsch || ( $std && preg_match( '#/(shared documents|freigegebene dokumente)$#', $url ) ) ) {
			$treffer = $d;
			break;
		}
	}
	if ( ! $treffer && ! empty( $drives['value'] ) && 1 === count( $drives['value'] ) ) {
		$treffer = $drives['value'][0];
	}
	if ( ! $treffer ) {
		$namen = implode( ', ', wp_list_pluck( (array) ( $drives['value'] ?? array() ), 'name' ) );
		return new WP_Error( 'afk_mail_drive', 'Bibliothek „' . $e['bibliothek'] . '“ nicht gefunden. Vorhanden: ' . $namen );
	}
	$ziel = array(
		'site_id'    => (string) $site['id'],
		'drive_id'   => (string) $treffer['id'],
		'drive_name' => (string) ( $site['displayName'] ?? '' ) . ' – ' . (string) $treffer['name'],
	);
	afk_mail_speichern( $ziel );
	return $ziel;
}

/**
 * Datei in einen SharePoint-Ordner hochladen (Ordner werden angelegt; gleicher Name → umbenennen).
 *
 * @param string $datei  Lokale Datei.
 * @param string $ordner Ordnerpfad in der Bibliothek.
 * @param string $name   Dateiname.
 * @return array|WP_Error driveItem.
 */
function afk_mail_sp_hochladen( $datei, $ordner, $name ) {
	$ziel = afk_mail_sp_ziel();
	if ( is_wp_error( $ziel ) ) {
		return $ziel;
	}
	$groesse = (int) filesize( $datei );
	$pfad    = '/drives/' . rawurlencode( $ziel['drive_id'] ) . '/root:/' . afk_mail_pfad_kodieren( $ordner . '/' . $name ) . ':';

	if ( $groesse <= 4 * 1000 * 1000 ) {
		return afk_mail_graph(
			'PUT',
			$pfad . '/content?@microsoft.graph.conflictBehavior=rename',
			array(
				'body'    => (string) file_get_contents( $datei ), // phpcs:ignore WordPress.WP.AlternativeFunctions
				'headers' => array( 'Content-Type' => 'application/octet-stream' ),
				'timeout' => 120,
			)
		);
	}

	$sitzung = afk_mail_graph(
		'POST',
		$pfad . '/createUploadSession',
		array( 'body' => array( 'item' => array( '@microsoft.graph.conflictBehavior' => 'rename' ) ) )
	);
	if ( is_wp_error( $sitzung ) ) {
		return $sitzung;
	}
	if ( empty( $sitzung['uploadUrl'] ) ) {
		return new WP_Error( 'afk_mail_upload', 'SharePoint hat keine Upload-Adresse geliefert.' );
	}
	$stueck = (int) apply_filters( 'afk_mail_upload_stueck', 320 * 1024 * 16 ); // 5 MiB, Vielfaches von 320 KiB.
	$fh     = fopen( $datei, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	$pos    = 0;
	$item   = null;
	while ( $pos < $groesse ) {
		$daten = fread( $fh, $stueck ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$len   = strlen( $daten );
		$r     = wp_remote_request(
			$sitzung['uploadUrl'],
			array(
				'method'  => 'PUT',
				'timeout' => 120,
				'headers' => array(
					'Content-Length' => (string) $len,
					'Content-Range'  => 'bytes ' . $pos . '-' . ( $pos + $len - 1 ) . '/' . $groesse,
				),
				'body'    => $daten,
			)
		);
		if ( is_wp_error( $r ) || (int) wp_remote_retrieve_response_code( $r ) >= 300 ) {
			fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
			wp_remote_request( $sitzung['uploadUrl'], array( 'method' => 'DELETE', 'timeout' => 10 ) );
			return is_wp_error( $r ) ? $r : new WP_Error( 'afk_mail_upload', 'Upload abgebrochen (HTTP ' . wp_remote_retrieve_response_code( $r ) . ').' );
		}
		$pos += $len;
		if ( $pos >= $groesse ) {
			$item = json_decode( wp_remote_retrieve_body( $r ), true );
		}
	}
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	return is_array( $item ) ? $item : array();
}

/**
 * Web-Adresse eines Ordners.
 *
 * @param string $ordner Pfad.
 * @return string
 */
function afk_mail_sp_ordner_url( $ordner ) {
	$ziel = afk_mail_sp_ziel();
	if ( is_wp_error( $ziel ) ) {
		return '';
	}
	$r = afk_mail_graph( 'GET', '/drives/' . rawurlencode( $ziel['drive_id'] ) . '/root:/' . afk_mail_pfad_kodieren( $ordner ) . ':?$select=webUrl' );
	return is_array( $r ) && ! empty( $r['webUrl'] ) ? (string) $r['webUrl'] : '';
}

/* =====================================================================
 * Feuerwehren und Kategorien der Website
 * =================================================================== */

/**
 * Wehren mit Suchmustern und Web-Adressen (für die Erkennung).
 *
 * @return array
 */
function afk_mail_wehren() {
	if ( ! taxonomy_exists( 'feuerwehr' ) ) {
		return array();
	}
	$terms = get_terms(
		array(
			'taxonomy'   => 'feuerwehr',
			'hide_empty' => false,
		)
	);
	if ( is_wp_error( $terms ) ) {
		return array();
	}
	$out = array();
	foreach ( $terms as $t ) {
		if ( 0 === (int) $t->parent ) {
			continue;
		}
		$alarm   = trim( (string) get_term_meta( $t->term_id, 'afk_alarmname', true ) );
		$web     = (string) get_term_meta( $t->term_id, 'afk_website', true );
		$domains = array();
		if ( $web ) {
			$host = strtolower( (string) wp_parse_url( $web, PHP_URL_HOST ) );
			$host = preg_replace( '/^www\./', '', $host );
			if ( $host ) {
				$domains[] = $host;
			}
		}
		$out[] = array(
			'id'      => (int) $t->term_id,
			'name'    => $t->name,
			'muster'  => afk_mp_wehr_muster( $t->name, $alarm ? array( $alarm ) : array() ),
			'domains' => $domains,
		);
	}
	return $out;
}

/**
 * Kategorie-IDs (Einsätze/Übungen/Allgemein + „alle Berichte“, wie im Theme eingestellt).
 *
 * @param string $kat einsatz|uebung|allgemein.
 * @return int[]
 */
function afk_mail_kategorien( $kat ) {
	$slugs = array(
		'einsatz'   => get_theme_mod( 'afk_kat_einsatz', 'einsaetze' ),
		'uebung'    => get_theme_mod( 'afk_kat_uebung', 'uebungen' ),
		'allgemein' => get_theme_mod( 'afk_kat_allgemein', 'allgemein' ),
	);
	$ids = array();
	foreach ( array( $slugs[ $kat ] ?? '', get_theme_mod( 'afk_kat_alle', 'news' ) ) as $slug ) {
		$c = $slug ? get_category_by_slug( $slug ) : null;
		if ( $c ) {
			$ids[] = (int) $c->term_id;
		}
	}
	return $ids;
}

/**
 * Ordnername der Kategorie im SharePoint (wie bisher angelegt).
 *
 * @param string $kat einsatz|uebung|allgemein.
 * @return string
 */
function afk_mail_kat_ordner( $kat ) {
	$m = array(
		'einsatz'   => 'Einsätze',
		'uebung'    => 'Übungen',
		'allgemein' => 'Allgemein',
	);
	return apply_filters( 'afk_mail_kat_ordner', $m[ $kat ] ?? 'Allgemein', $kat );
}

/* =====================================================================
 * Anhänge
 * =================================================================== */

/**
 * Art eines Anhangs: bild, word, datei oder '' (ignorieren).
 *
 * @param array $a Graph-Anhang.
 * @return string
 */
function afk_mail_anhang_art( $a ) {
	$typ  = (string) ( $a['@odata.type'] ?? '' );
	$name = strtolower( (string) ( $a['name'] ?? '' ) );
	$ext  = pathinfo( $name, PATHINFO_EXTENSION );
	$ct   = strtolower( (string) ( $a['contentType'] ?? '' ) );
	if ( false === stripos( $typ, 'fileAttachment' ) ) {
		return '';
	}
	if ( in_array( $ext, array( 'jpg', 'jpeg', 'png', 'heic', 'heif', 'webp' ), true ) || 0 === strpos( $ct, 'image/' ) ) {
		if ( in_array( $ext, array( 'gif', 'svg', 'bmp', 'emz', 'wmz' ), true ) ) {
			return '';
		}
		return (int) ( $a['size'] ?? 0 ) >= AFK_MAIL_MIN_BILD ? 'bild' : '';
	}
	if ( 'docx' === $ext ) {
		return 'word';
	}
	if ( in_array( $ext, array( 'pdf', 'doc', 'odt', 'rtf', 'txt', 'mp4', 'mov', 'm4v' ), true ) ) {
		return 'datei';
	}
	return '';
}

/**
 * Text und Bilder aus einem Word-Dokument.
 *
 * @param string $datei  .docx.
 * @param string $ziel   Ordner für die Bilder.
 * @return array array( 'text' => string, 'bilder' => string[] Pfade )
 */
function afk_mail_docx( $datei, $ziel ) {
	$out = array(
		'text'   => '',
		'bilder' => array(),
	);
	if ( ! class_exists( 'ZipArchive' ) ) {
		return $out;
	}
	$zip = new ZipArchive();
	if ( true !== $zip->open( $datei ) ) {
		return $out;
	}
	$xml = $zip->getFromName( 'word/document.xml' );
	if ( $xml ) {
		$xml = preg_replace( '/<w:tab\/>/', ' ', $xml );
		$xml = preg_replace( '/<w:br[^>]*\/>/', "\n", $xml );
		$xml = preg_replace( '/<\/w:p>/', "\n\n", $xml );
		$xml = preg_replace( '/<w:p[ >][^>]*>|<w:p>/', '', $xml );
		$txt = html_entity_decode( wp_strip_all_tags( $xml ), ENT_QUOTES | ENT_XML1, 'UTF-8' );
		$out['text'] = trim( preg_replace( "/\n{3,}/", "\n\n", $txt ) );
	}
	wp_mkdir_p( $ziel );
	for ( $i = 0; $i < $zip->numFiles; $i++ ) {
		$n = $zip->getNameIndex( $i );
		if ( ! preg_match( '#^word/media/[^/]+\.(jpe?g|png)$#i', $n ) ) {
			continue;
		}
		$daten = $zip->getFromIndex( $i );
		if ( strlen( $daten ) < AFK_MAIL_MIN_BILD ) {
			continue;
		}
		$p = trailingslashit( $ziel ) . sanitize_file_name( wp_basename( $n ) );
		file_put_contents( $p, $daten ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$out['bilder'][] = $p;
	}
	$zip->close();
	return $out;
}

/**
 * Temporärer Arbeitsordner einer Mail.
 *
 * @param string $mid Mail-ID.
 * @return string
 */
function afk_mail_tmp( $mid ) {
	$u = wp_upload_dir();
	$d = trailingslashit( $u['basedir'] ) . 'afk-mail-tmp/' . md5( $mid );
	if ( ! is_dir( $d ) ) {
		wp_mkdir_p( $d );
		@file_put_contents( dirname( $d ) . '/index.php', '<?php // Stille.' ); // phpcs:ignore
		@file_put_contents( dirname( $d ) . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
	}
	return $d;
}

/**
 * Arbeitsordner löschen.
 *
 * @param string $mid Mail-ID.
 */
function afk_mail_tmp_weg( $mid ) {
	$u = wp_upload_dir();
	$d = trailingslashit( $u['basedir'] ) . 'afk-mail-tmp/' . md5( $mid );
	if ( ! is_dir( $d ) ) {
		return;
	}
	$it = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $d, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $it as $f ) {
		if ( $f->isDir() ) {
			@rmdir( $f->getPathname() ); // phpcs:ignore
		} else {
			wp_delete_file( $f->getPathname() );
		}
	}
	@rmdir( $d ); // phpcs:ignore
}

/* =====================================================================
 * Neue Mails prüfen
 * =================================================================== */

/**
 * Bereits geprüfte Mails.
 *
 * @return array
 */
function afk_mail_gesehen() {
	$g = get_option( AFK_MAIL_GESEHEN, array() );
	return is_array( $g ) ? $g : array();
}

/**
 * Mail als geprüft merken (höchstens 1000).
 *
 * @param string $mid    ID.
 * @param string $status Ergebnis.
 */
function afk_mail_merken( $mid, $status ) {
	$g         = afk_mail_gesehen();
	$g[ $mid ] = array(
		't' => time(),
		's' => $status,
	);
	if ( count( $g ) > 1000 ) {
		uasort(
			$g,
			function ( $a, $b ) {
				return $b['t'] - $a['t'];
			}
		);
		$g = array_slice( $g, 0, 1000, true );
	}
	update_option( AFK_MAIL_GESEHEN, $g, false );
}

/**
 * Offene Aufträge.
 *
 * @return array
 */
function afk_mail_jobs() {
	$j = get_option( AFK_MAIL_JOBS, array() );
	return is_array( $j ) ? $j : array();
}

/**
 * Auftrag speichern oder entfernen.
 *
 * @param string     $mid ID.
 * @param array|null $job Daten oder null.
 */
function afk_mail_job_speichern( $mid, $job ) {
	$j = afk_mail_jobs();
	if ( null === $job ) {
		unset( $j[ $mid ] );
	} else {
		$j[ $mid ] = $job;
	}
	update_option( AFK_MAIL_JOBS, $j, false );
}

/**
 * Neue Mails im Posteingang holen und prüfen.
 *
 * @param float $frist Zeitpunkt (microtime), bis zu dem gearbeitet werden darf.
 * @return int|WP_Error Anzahl neuer Entwürfe.
 */
function afk_mail_neue( $frist ) {
	$e = afk_mail_einstellungen();
	$ab = $e['cursor'] ? $e['cursor'] : gmdate( 'Y-m-d\TH:i:s\Z', $e['ab'] ? (int) $e['ab'] : time() );
	$liste = afk_mail_graph(
		'GET',
		'/users/' . rawurlencode( $e['postfach'] ) . '/mailFolders/inbox/messages'
			. '?$filter=' . rawurlencode( 'receivedDateTime ge ' . $ab )
			. '&$orderby=' . rawurlencode( 'receivedDateTime asc' )
			. '&$top=20'
			. '&$select=id,subject,from,receivedDateTime,categories,hasAttachments'
	);
	if ( is_wp_error( $liste ) ) {
		return $liste;
	}
	$gesehen = afk_mail_gesehen();
	$neu     = 0;
	foreach ( (array) ( $liste['value'] ?? array() ) as $m ) {
		if ( microtime( true ) > $frist ) {
			break;
		}
		$mid = (string) $m['id'];
		if ( ! isset( $gesehen[ $mid ] ) ) {
			$r = afk_mail_pruefen( $m );
			if ( is_wp_error( $r ) ) {
				// Netzwerk/Drosselung: beim nächsten Lauf erneut, Cursor bleibt stehen.
				afk_mail_log( 'Fehler beim Prüfen: ' . $r->get_error_message(), array( 'betreff' => (string) ( $m['subject'] ?? '' ) ), 'fehler' );
				return $r;
			}
			if ( $r ) {
				++$neu;
			}
		}
		afk_mail_speichern( array( 'cursor' => (string) $m['receivedDateTime'] ) );
	}
	return $neu;
}

/**
 * Eine Mail prüfen und – wenn es ein Bericht ist – Entwurf und Auftrag anlegen.
 *
 * @param array $m Mail (Liste).
 * @return bool|WP_Error true = Entwurf angelegt.
 */
function afk_mail_pruefen( $m ) {
	$e        = afk_mail_einstellungen();
	$mid      = (string) $m['id'];
	$basis    = '/users/' . rawurlencode( $e['postfach'] ) . '/messages/' . rawurlencode( $mid );
	$betreff  = (string) ( $m['subject'] ?? '' );
	$von_name = (string) ( $m['from']['emailAddress']['name'] ?? '' );
	$von_mail = strtolower( (string) ( $m['from']['emailAddress']['address'] ?? '' ) );

	if ( in_array( $e['outlook_kat'], (array) ( $m['categories'] ?? array() ), true ) ) {
		afk_mail_merken( $mid, 'bereits markiert' );
		return false;
	}
	if ( 0 === strcasecmp( $von_mail, $e['postfach'] ) || preg_match( '/^(automatische antwort|abwesenheit|out of office|unzustellbar|undeliverable|zustellung)/iu', $betreff ) ) {
		afk_mail_merken( $mid, 'übersprungen' );
		return false;
	}

	$anh = afk_mail_graph( 'GET', $basis . '/attachments?$select=id,name,contentType,size,isInline' );
	if ( is_wp_error( $anh ) ) {
		return $anh;
	}
	$liste    = array();
	$bilder   = 0;
	$word     = null;
	$hinweise = array();
	foreach ( (array) ( $anh['value'] ?? array() ) as $a ) {
		$art = afk_mail_anhang_art( $a );
		if ( false !== stripos( (string) ( $a['@odata.type'] ?? '' ), 'itemAttachment' ) ) {
			$hinweise[] = 'Angehängte Mail „' . ( $a['name'] ?? '' ) . '“ wurde nicht ausgewertet.';
		}
		if ( '' === $art ) {
			continue;
		}
		$liste[] = array(
			'aid'    => (string) $a['id'],
			'name'   => (string) $a['name'],
			'art'    => $art,
			'size'   => (int) ( $a['size'] ?? 0 ),
			'status' => 'offen',
			'wp_id'  => 0,
			'v'      => 0,
		);
		if ( 'bild' === $art ) {
			++$bilder;
		}
		if ( 'word' === $art && ! $word ) {
			$word = (string) $a['id'];
		}
	}
	// HTML-Inhalt: eingebettete Bilder (Web-Adressen, data:) und Foto-Links.
	$html_msg = afk_mail_graph( 'GET', $basis . '?$select=body' );
	if ( is_wp_error( $html_msg ) ) {
		return $html_msg;
	}
	$html = (string) ( $html_msg['body']['content'] ?? '' );

	$msg = afk_mail_graph(
		'GET',
		$basis . '?$select=subject,body,from,receivedDateTime,internetMessageId,webLink',
		array( 'headers' => array( 'Prefer' => 'IdType="ImmutableId", outlook.body-content-type="text"' ) )
	);
	if ( is_wp_error( $msg ) ) {
		return $msg;
	}
	$text      = (string) ( $msg['body']['content'] ?? '' );
	$empfangen = strtotime( (string) $msg['receivedDateTime'] );

	$fund   = afk_mail_html_auswerten( $html, $text );
	$links  = array();
	foreach ( $fund['links'] as $l ) {
		$links[] = array(
			'url'    => $l['url'],
			'dienst' => $l['dienst'],
			'name'   => afk_mail_link_name( $l['url'], $l['dienst'] ),
			'status' => in_array( $l['dienst'], array( 'hinweis', 'gdrive_ordner' ), true ) ? 'hinweis' : 'offen',
		);
	}
	if ( ! $bilder && ! $word && ! $links && ! $fund['webbilder'] && ! $fund['daten'] ) {
		afk_mail_merken( $mid, 'kein Bericht (keine Fotos)' );
		return false;
	}
	foreach ( $fund['daten'] as $k => $d ) {
		$tmp_d = afk_mail_tmp( $mid );
		$ext   = 'image/png' === $d[0] ? 'png' : ( 'image/webp' === $d[0] ? 'webp' : ( 'image/heic' === $d[0] ? 'heic' : 'jpg' ) );
		$pfad  = $tmp_d . '/eingebettet-' . ( $k + 1 ) . '.' . $ext;
		file_put_contents( $pfad, $d[1] ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$liste[] = array(
			'aid'    => '',
			'pfad'   => $pfad,
			'name'   => 'Foto-' . ( $k + 1 ) . '.' . $ext,
			'art'    => 'bild',
			'size'   => strlen( $d[1] ),
			'status' => 'offen',
			'wp_id'  => 0,
			'v'      => 0,
		);
	}
	foreach ( $fund['webbilder'] as $k => $u ) {
		$liste[] = array(
			'aid'    => '',
			'url'    => $u,
			'name'   => wp_basename( (string) wp_parse_url( $u, PHP_URL_PATH ) ),
			'art'    => 'webbild',
			'size'   => 0,
			'status' => 'offen',
			'wp_id'  => 0,
			'v'      => 0,
		);
	}
	foreach ( $links as $l ) {
		if ( 'offen' === $l['status'] ) {
			$liste[] = array(
				'aid'    => '',
				'url'    => $l['url'],
				'dienst' => $l['dienst'],
				'name'   => $l['name'],
				'art'    => 'link',
				'size'   => 0,
				'status' => 'offen',
				'wp_id'  => 0,
				'v'      => 0,
			);
		}
	}
	$wehren    = afk_mail_wehren();

	$p = afk_mp_parse(
		array(
			'betreff'   => $betreff,
			'text'      => $text,
			'von_name'  => $von_name,
			'von_mail'  => $von_mail,
			'empfangen' => $empfangen,
			'wehren'    => $wehren,
		)
	);

	// Bericht im Word-Dokument? (Mailtext kurz oder nur Begleitsätze.)
	if ( $word && $p['zeichen'] < 400 ) {
		$tmp  = afk_mail_tmp( $mid );
		$doc  = $tmp . '/bericht.docx';
		$r    = afk_mail_graph( 'GET', $basis . '/attachments/' . rawurlencode( $word ) . '/$value', array( 'datei' => $doc, 'timeout' => 60 ) );
		if ( ! is_wp_error( $r ) ) {
			$w = afk_mail_docx( $doc, $tmp . '/word' );
			if ( mb_strlen( $w['text'], 'UTF-8' ) > 100 ) {
				$pw = afk_mp_parse(
					array(
						'betreff'   => $betreff,
						'text'      => $w['text'],
						'von_name'  => $p['von_name'],
						'von_mail'  => $p['von_mail'],
						'empfangen' => $empfangen,
						'wehren'    => $wehren,
						'ist_mail'  => false,
					)
				);
				foreach ( array( 'verfasser', 'einheit', 'bildquelle', 'weitere' ) as $f ) {
					if ( '' === $pw[ $f ] && '' !== $p[ $f ] ) {
						$pw[ $f ] = $p[ $f ];
					}
				}
				$pw['wehren']   = array_values( array_unique( array_merge( $pw['wehren'], $p['wehren'] ) ) );
				$pw['hinweise'] = array_merge(
					array( 'Text aus dem Word-Dokument übernommen.' ),
					array_filter(
						$p['hinweise'],
						function ( $h ) {
							return 0 === strpos( $h, 'Nachricht des Absenders' ) || 0 === strpos( $h, 'Begleittext' );
						}
					),
					array_filter(
						$pw['hinweise'],
						function ( $h ) use ( $pw ) {
							return ! ( $pw['wehren'] && 0 === strpos( $h, 'Keine Feuerwehr' ) );
						}
					)
				);
				$p = $pw;
			}
			foreach ( $w['bilder'] as $pfad ) {
				$liste[] = array(
					'aid'    => '',
					'pfad'   => $pfad,
					'name'   => wp_basename( $pfad ),
					'art'    => 'bild',
					'size'   => (int) filesize( $pfad ),
					'status' => 'offen',
					'wp_id'  => 0,
					'v'      => 0,
				);
			}
			if ( $w['bilder'] && ! $bilder ) {
				$hinweise[] = 'Fotos aus dem Word-Dokument übernommen (dort oft verkleinert) – Originale ggf. nachfordern.';
			}
		}
	}
	if ( ! array_filter(
		$liste,
		function ( $a ) {
			return in_array( $a['art'], array( 'bild', 'webbild', 'link' ), true );
		}
	) ) {
		$hinweise[] = $links ? 'Fotos nur über Link – bitte herunterladen, in den SharePoint-Ordner legen und im Kasten „Fotos aus SharePoint übernehmen“ klicken.' : 'Keine Fotos – Titelbild fehlt.';
	}
	$p['hinweise'] = array_merge( $p['hinweise'], $hinweise );

	// Entwurf anlegen (Text sofort, Fotos folgen in Etappen).
	$autor = (int) $e['autor'];
	if ( ! $autor || ! get_userdata( $autor ) ) {
		$admins = get_users(
			array(
				'role'   => 'administrator',
				'number' => 1,
				'fields' => 'ID',
			)
		);
		$autor  = $admins ? (int) $admins[0] : 0;
	}
	$inhalt  = afk_mail_bloecke( $p['absaetze'] );
	$auszug  = '';
	foreach ( $p['absaetze'] as $a ) {
		if ( 'p' === $a['typ'] ) {
			$auszug = afk_mp_kurz( $a['text'], 220 );
			break;
		}
	}
	$post_id = wp_insert_post(
		wp_slash(
			array(
				'post_type'      => 'post',
				'post_status'    => 'draft',
				'post_title'     => $p['titel'],
				'post_content'   => $inhalt,
				'post_excerpt'   => $auszug,
				'post_author'    => $autor,
				'comment_status' => 'closed',
				'ping_status'    => 'closed',
			)
		),
		true
	);
	if ( is_wp_error( $post_id ) ) {
		afk_mail_merken( $mid, 'Fehler: ' . $post_id->get_error_message() );
		afk_mail_log( 'Entwurf konnte nicht angelegt werden: ' . $post_id->get_error_message(), array( 'betreff' => $betreff ), 'fehler' );
		return false;
	}
	$kats = afk_mail_kategorien( $p['kategorie'] );
	if ( $kats ) {
		wp_set_post_categories( $post_id, $kats );
	}
	if ( $p['wehren'] && taxonomy_exists( 'feuerwehr' ) ) {
		wp_set_object_terms( $post_id, $p['wehren'], 'feuerwehr' );
	}
	$felder = array(
		'afk_verfasser'         => $p['verfasser'],
		'afk_verfasser_einheit' => $p['einheit'],
		'afk_bildquelle'        => $p['bildquelle'],
		'afk_weitere_kraefte'   => $p['weitere'],
	);
	foreach ( $felder as $k => $v ) {
		if ( '' !== (string) $v ) {
			update_post_meta( $post_id, $k, sanitize_text_field( $v ) );
			update_post_meta( $post_id, '_' . $k, 'field_' . $k );
		}
	}
	update_post_meta( $post_id, '_afk_mail_id', $mid );
	update_post_meta( $post_id, '_afk_mail_von', trim( $p['von_name'] . ' <' . $p['von_mail'] . '>' ) );
	update_post_meta( $post_id, '_afk_mail_empfangen', $empfangen );
	update_post_meta( $post_id, '_afk_mail_datum', $p['datum'] );
	update_post_meta( $post_id, '_afk_mail_hinweise', $p['hinweise'] );
	update_post_meta( $post_id, '_afk_mail_original', wp_slash( $text ) );
	update_post_meta( $post_id, '_afk_mail_status', 'laeuft' );
	update_post_meta( $post_id, '_afk_mail_links', $links );
	if ( ! empty( $msg['webLink'] ) ) {
		update_post_meta( $post_id, '_afk_mail_link', esc_url_raw( $msg['webLink'] ) );
	}

	$ordner = trim( $e['basisordner'], '/ ' ) . '/' . substr( $p['datum'], 0, 4 ) . '/' . afk_mail_kat_ordner( $p['kategorie'] ) . '/' . afk_mail_sp_name( $p['datum'] . '_' . $p['titel'] );
	$ordner = ltrim( $ordner, '/' );
	update_post_meta( $post_id, '_afk_mail_ordner', $ordner );

	afk_mail_job_speichern(
		$mid,
		array(
			'mid'       => $mid,
			'post_id'   => (int) $post_id,
			'betreff'   => $betreff,
			'von'       => trim( $p['von_name'] . ' <' . $p['von_mail'] . '>' ),
			'ordner'    => $ordner,
			'anh'       => $liste,
			'exif'      => '',
			'angelegt'  => time(),
		)
	);
	afk_mail_merken( $mid, 'Entwurf ' . $post_id );
	return true;
}

/**
 * Absätze als Blöcke.
 *
 * @param array $absaetze Absätze aus dem Parser.
 * @return string
 */
function afk_mail_bloecke( $absaetze ) {
	$out = array();
	foreach ( $absaetze as $a ) {
		if ( 'liste' === $a['typ'] ) {
			$li = '';
			foreach ( $a['items'] as $i ) {
				$li .= "<!-- wp:list-item -->\n<li>" . esc_html( $i ) . "</li>\n<!-- /wp:list-item -->\n";
			}
			$out[] = "<!-- wp:list -->\n<ul class=\"wp-block-list\">" . $li . "</ul>\n<!-- /wp:list -->";
		} else {
			$out[] = "<!-- wp:paragraph -->\n<p>" . esc_html( $a['text'] ) . "</p>\n<!-- /wp:paragraph -->";
		}
	}
	return implode( "\n\n", $out );
}

/**
 * Galerie-Block.
 *
 * @param int[] $ids Bilder.
 * @return string
 */
function afk_mail_galerie( $ids ) {
	if ( ! $ids ) {
		return '';
	}
	$innen = '';
	foreach ( $ids as $id ) {
		$gross = wp_get_attachment_image_url( $id, 'large' );
		$voll  = wp_get_attachment_url( $id );
		if ( ! $gross ) {
			continue;
		}
		$innen .= '<!-- wp:image {"id":' . (int) $id . ',"sizeSlug":"large","linkDestination":"media"} -->' . "\n"
			. '<figure class="wp-block-image size-large"><a href="' . esc_url( $voll ) . '"><img src="' . esc_url( $gross ) . '" alt="" class="wp-image-' . (int) $id . '"/></a></figure>' . "\n"
			. "<!-- /wp:image -->\n";
	}
	return '<!-- wp:gallery {"linkTo":"media","sizeSlug":"large","className":"afk-mail-galerie"} -->' . "\n"
		. '<figure class="wp-block-gallery has-nested-images columns-default is-cropped afk-mail-galerie">' . "\n" . $innen . '</figure>' . "\n"
		. '<!-- /wp:gallery -->';
}

/**
 * Galerie aus dem Mail-Eingang in den Inhalt setzen (bestehende ersetzen, sonst anhängen).
 *
 * @param string $inhalt Inhalt.
 * @param int[]  $ids    Bilder.
 * @return string
 */
function afk_mail_galerie_einsetzen( $inhalt, $ids ) {
	$muster = '/<!-- wp:gallery \{[^}]*"className":"afk-mail-galerie"[^}]*\} -->.*?<!-- \/wp:gallery -->/s';
	$neu    = afk_mail_galerie( $ids );
	if ( preg_match( $muster, $inhalt ) ) {
		return trim( preg_replace_callback(
			$muster,
			function () use ( $neu ) {
				return $neu;
			},
			$inhalt,
			1
		) );
	}
	return '' === $neu ? $inhalt : trim( $inhalt . "\n\n" . $neu );
}

/* =====================================================================
 * Aufträge abarbeiten
 * =================================================================== */

/**
 * Anhänge eines Auftrags übernehmen, solange Zeit ist; zum Schluss Galerie, Titelbild,
 * Benachrichtigung.
 *
 * @param array $job   Auftrag.
 * @param float $frist microtime-Grenze.
 * @return bool true = fertig.
 */
function afk_mail_job_schritt( $job, $frist ) {
	$e    = afk_mail_einstellungen();
	$mid  = $job['mid'];
	$post = get_post( $job['post_id'] );
	if ( ! $post || 'trash' === $post->post_status ) {
		afk_mail_log( 'Entwurf wurde gelöscht – Übernahme abgebrochen.', array( 'betreff' => $job['betreff'] ), 'info' );
		afk_mail_tmp_weg( $mid );
		afk_mail_job_speichern( $mid, null );
		return true;
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	$basis = '/users/' . rawurlencode( $e['postfach'] ) . '/messages/' . rawurlencode( $mid );
	$tmp   = afk_mail_tmp( $mid );

	foreach ( $job['anh'] as $i => $a ) {
		if ( 'offen' !== $a['status'] ) {
			continue;
		}
		if ( microtime( true ) > $frist ) {
			afk_mail_job_speichern( $mid, $job );
			return false;
		}
		$job['anh'][ $i ]['v'] = ++$a['v'];

		// Link: Fotos herunterladen, als einzelne Einträge anhängen.
		if ( 'link' === $a['art'] ) {
			$r = afk_mail_link_holen( $a, $tmp );
			if ( is_wp_error( $r ) ) {
				if ( $a['v'] >= 2 ) {
					$job['anh'][ $i ]['status'] = 'fehler';
					$job['anh'][ $i ]['fehler'] = $r->get_error_message();
				}
			} else {
				foreach ( $r as $pfad ) {
					$job['anh'][] = array(
						'aid'    => '',
						'pfad'   => $pfad,
						'name'   => preg_replace( '/^\d+-/', '', wp_basename( $pfad ) ),
						'art'    => 'bild',
						'size'   => (int) filesize( $pfad ),
						'status' => 'offen',
						'wp_id'  => 0,
						'v'      => 0,
						'von'    => $a['url'],
					);
				}
				$job['anh'][ $i ]['status'] = 'ok';
				$job['anh'][ $i ]['anzahl'] = count( $r );
			}
			afk_mail_job_speichern( $mid, $job );
			// Neu angehängte Einträge im nächsten Schritt.
			return afk_mail_job_schritt( $job, $frist );
		}

		// 1. Datei holen.
		if ( ! empty( $a['pfad'] ) ) {
			$datei = $a['pfad'];
		} elseif ( 'webbild' === $a['art'] ) {
			$datei = $tmp . '/' . $i . '-web';
			$r     = afk_mail_herunterladen( $a['url'], $datei, array( 'timeout' => 60, 'limit_response_size' => 60 * 1024 * 1024 ) );
			$typ   = is_wp_error( $r ) ? '' : afk_mail_dateityp( $datei );
			if ( ! in_array( $typ, array( 'jpg', 'png', 'webp', 'heic' ), true ) || filesize( $datei ) < AFK_MAIL_MIN_BILD ) {
				wp_delete_file( $datei );
				$job['anh'][ $i ]['status'] = 'klein';
				afk_mail_job_speichern( $mid, $job );
				continue;
			}
			$name = sanitize_file_name( $a['name'] );
			if ( ! preg_match( '/\.(jpe?g|png|webp|heic)$/i', $name ) ) {
				$name = 'foto-' . $i . '.' . $typ;
			}
			$job['anh'][ $i ]['name'] = $name;
			$a['name']                = $name;
			$a['art']                 = 'bild';
			$job['anh'][ $i ]['art']  = 'bild';
		} elseif ( ! empty( $a['sp_id'] ) ) {
			$ziel  = afk_mail_sp_ziel();
			$datei = $tmp . '/' . $i . '-' . sanitize_file_name( $a['name'] );
			$r     = is_wp_error( $ziel ) ? $ziel : afk_mail_graph( 'GET', '/drives/' . rawurlencode( $ziel['drive_id'] ) . '/items/' . rawurlencode( $a['sp_id'] ) . '/content', array( 'datei' => $datei, 'timeout' => 180 ) );
			if ( is_wp_error( $r ) ) {
				wp_delete_file( $datei );
				if ( $a['v'] >= 3 ) {
					$job['anh'][ $i ]['status'] = 'fehler';
					$job['anh'][ $i ]['fehler'] = $r->get_error_message();
				}
				afk_mail_job_speichern( $mid, $job );
				continue;
			}
		} else {
			$datei = $tmp . '/' . $i . '-' . sanitize_file_name( $a['name'] );
			$r     = afk_mail_graph( 'GET', $basis . '/attachments/' . rawurlencode( $a['aid'] ) . '/$value', array( 'datei' => $datei, 'timeout' => 120 ) );
			if ( is_wp_error( $r ) ) {
				wp_delete_file( $datei );
				if ( $a['v'] >= 3 ) {
					$job['anh'][ $i ]['status'] = 'fehler';
					$job['anh'][ $i ]['fehler'] = $r->get_error_message();
				}
				afk_mail_job_speichern( $mid, $job );
				continue;
			}
		}

		// Logos, Icons, Banner: keine Fotos.
		if ( 'bild' === $a['art'] && ! afk_mail_ist_foto( $datei ) ) {
			wp_delete_file( $datei );
			$job['anh'][ $i ]['status'] = 'klein';
			afk_mail_job_speichern( $mid, $job );
			continue;
		}

		// 2. In den SharePoint (Fotos, die schon von dort kommen, nicht nochmals).
		$sp = ! empty( $a['sp_id'] ) ? array( 'id' => $a['sp_id'] ) : afk_mail_sp_hochladen( $datei, $job['ordner'], afk_mail_sp_name( $a['name'], 120 ) );
		if ( ! is_wp_error( $sp ) && ! empty( $sp['id'] ) ) {
			$job['anh'][ $i ]['sp_item'] = (string) $sp['id'];
		}
		if ( is_wp_error( $sp ) ) {
			if ( $a['v'] < 3 ) {
				afk_mail_job_speichern( $mid, $job );
				if ( empty( $a['pfad'] ) ) {
					wp_delete_file( $datei );
				}
				continue;
			}
			$job['anh'][ $i ]['sp_fehler'] = $sp->get_error_message();
		} elseif ( empty( $job['ordner_url'] ) ) {
			$job['ordner_url'] = afk_mail_sp_ordner_url( $job['ordner'] );
		}

		// 3. Fotos in die Mediathek (GPS/EXIF wird beim Hochladen entfernt).
		if ( 'bild' === $a['art'] ) {
			if ( '' === $job['exif'] && function_exists( 'exif_read_data' ) && preg_match( '/\.jpe?g$/i', $a['name'] ) ) {
				$x = @exif_read_data( $datei, 'IFD0' ); // phpcs:ignore
				if ( is_array( $x ) ) {
					$wer = trim( (string) ( $x['Artist'] ?? '' ) );
					if ( '' === $wer ) {
						$wer = trim( preg_replace( '/^(©|\(c\)|copyright)\s*/iu', '', (string) ( $x['Copyright'] ?? '' ) ) );
					}
					$job['exif'] = '' !== $wer ? $wer : '-';
				}
			}
			$id = media_handle_sideload(
				array(
					'name'     => sanitize_file_name( $a['name'] ),
					'tmp_name' => $datei,
				),
				(int) $job['post_id'],
				''
			);
			if ( is_wp_error( $id ) ) {
				wp_delete_file( $datei );
				$job['anh'][ $i ]['status'] = 'nur_sp';
				$job['anh'][ $i ]['fehler'] = $id->get_error_message();
			} else {
				$job['anh'][ $i ]['wp_id']  = (int) $id;
				$job['anh'][ $i ]['status'] = 'ok';
			}
		} else {
			wp_delete_file( $datei );
			$job['anh'][ $i ]['status'] = is_wp_error( $sp ) ? 'fehler' : 'ok';
		}
		afk_mail_job_speichern( $mid, $job );
	}

	afk_mail_job_abschluss( $job );
	return true;
}

/**
 * Auftrag abschließen.
 *
 * @param array $job Auftrag.
 */
function afk_mail_job_abschluss( $job ) {
	$e        = afk_mail_einstellungen();
	$post_id  = (int) $job['post_id'];
	$hinweise = (array) get_post_meta( $post_id, '_afk_mail_hinweise', true );

	$sp_job = 0 === strpos( (string) $job['mid'], 'sp-' );
	$neu    = array();
	$sp_ids = (array) get_post_meta( $post_id, '_afk_mail_sp_ids', true );
	foreach ( $job['anh'] as $a ) {
		if ( ! empty( $a['sp_item'] ) ) {
			$sp_ids[] = (string) $a['sp_item'];
		}
		if ( 'bild' === $a['art'] && ! empty( $a['wp_id'] ) ) {
			$neu[] = (int) $a['wp_id'];
		}
		if ( 'link' === $a['art'] && 'fehler' === $a['status'] ) {
			$hinweise[] = 'Fotos unter dem ' . $a['name'] . '-Link konnten nicht geladen werden (' . ( $a['fehler'] ?? '' ) . ') – bitte herunterladen, in den SharePoint-Ordner legen und „Fotos aus SharePoint übernehmen“ klicken.';
			continue;
		}
		if ( 'nur_sp' === $a['status'] ) {
			$hinweise[] = 'Foto „' . $a['name'] . '“ nur im SharePoint (Website: ' . ( $a['fehler'] ?? 'Format nicht unterstützt' ) . ').';
		} elseif ( 'fehler' === $a['status'] ) {
			$hinweise[] = 'Anhang „' . $a['name'] . '“ konnte nicht übernommen werden: ' . ( $a['fehler'] ?? '' );
		}
		if ( ! empty( $a['sp_fehler'] ) ) {
			$hinweise[] = 'SharePoint-Ablage von „' . $a['name'] . '“ fehlgeschlagen: ' . $a['sp_fehler'];
		}
		if ( 'datei' === $a['art'] && 'ok' === $a['status'] ) {
			$hinweise[] = 'Anhang „' . $a['name'] . '“ liegt im SharePoint-Ordner (nicht im Beitrag).';
		}
	}

	update_post_meta( $post_id, '_afk_mail_sp_ids', array_values( array_unique( array_filter( $sp_ids ) ) ) );
	foreach ( $sp_job ? array() : (array) get_post_meta( $post_id, '_afk_mail_links', true ) as $l ) {
		if ( isset( $l['status'] ) && 'hinweis' === $l['status'] ) {
			$hinweise[] = 'Fotos über ' . $l['name'] . ' – automatisch nicht möglich: herunterladen, in den SharePoint-Ordner legen und „Fotos aus SharePoint übernehmen“ klicken.';
		}
	}
	$vorher = array_values( array_filter( array_map( 'intval', (array) get_post_meta( $post_id, '_afk_mail_bilder', true ) ), 'wp_attachment_is_image' ) );
	$ids    = array_values( array_unique( array_merge( $vorher, $neu ) ) );
	update_post_meta( $post_id, '_afk_mail_bilder', $ids );
	if ( $ids ) {
		$hinweise = array_values(
			array_filter(
				$hinweise,
				function ( $h ) use ( $sp_job, $neu ) {
					if ( $sp_job && $neu && ( 0 === strpos( $h, 'Fotos über ' ) || 0 === strpos( $h, 'Fotos unter dem ' ) ) ) {
						return false;
					}
					return 0 !== strpos( $h, 'Fotos nur über Link' ) && 0 !== strpos( $h, 'Keine Fotos' );
				}
			)
		);
	}

	// Titelbild: vorhandenes behalten, sonst erstes Querformat, sonst das erste Foto. Es kommt nicht nochmals in die Galerie.
	$titel = (int) get_post_thumbnail_id( $post_id );
	foreach ( $titel ? array() : $ids as $id ) {
		$m = wp_get_attachment_metadata( $id );
		if ( ! empty( $m['width'] ) && ! empty( $m['height'] ) && $m['width'] > $m['height'] ) {
			$titel = $id;
			break;
		}
	}
	if ( ! $titel && $ids ) {
		$titel = $ids[0];
	}
	if ( $titel ) {
		set_post_thumbnail( $post_id, $titel );
	}
	$galerie = array_values( array_diff( $ids, array( $titel ) ) );

	if ( '' === (string) get_post_meta( $post_id, 'afk_bildquelle', true ) ) {
		if ( ! empty( $job['exif'] ) && '-' !== $job['exif'] ) {
			update_post_meta( $post_id, 'afk_bildquelle', sanitize_text_field( $job['exif'] ) );
			update_post_meta( $post_id, '_afk_bildquelle', 'field_afk_bildquelle' );
			$hinweise[] = 'Bildquelle aus den Fotodaten übernommen – bitte prüfen.';
		} elseif ( $ids ) {
			$hinweise[] = 'Bildquelle fehlt.';
		}
	}

	$post   = get_post( $post_id );
	$inhalt = afk_mail_galerie_einsetzen( $post->post_content, $galerie );
	remove_action( 'publish_post', '_publish_post_hook', 5 );
	wp_update_post(
		wp_slash(
			array(
				'ID'           => $post_id,
				'post_content' => $inhalt,
			)
		)
	);
	add_action( 'publish_post', '_publish_post_hook', 5, 1 );

	if ( '' !== (string) get_post_meta( $post_id, 'afk_bildquelle', true ) ) {
		$hinweise = array_diff( $hinweise, array( 'Bildquelle fehlt.' ) );
	}
	$hinweise = array_values( array_unique( array_filter( $hinweise ) ) );
	update_post_meta( $post_id, '_afk_mail_hinweise', $hinweise );
	update_post_meta( $post_id, '_afk_mail_status', 'fertig' );
	if ( ! empty( $job['ordner_url'] ) ) {
		update_post_meta( $post_id, '_afk_mail_ordner_url', esc_url_raw( $job['ordner_url'] ) );
	}

	if ( $sp_job ) {
		afk_mail_log(
			count( $neu ) . ' ' . ( 1 === count( $neu ) ? 'Foto' : 'Fotos' ) . ' aus dem SharePoint übernommen.',
			array(
				'betreff' => get_the_title( $post_id ),
				'post_id' => $post_id,
			),
			'ok'
		);
		afk_mail_tmp_weg( $job['mid'] );
		afk_mail_job_speichern( $job['mid'], null );
		return;
	}

	// In Outlook markieren (braucht Mail.ReadWrite; ohne das Recht bleibt es bei der Liste „geprüft“).
	$basis = '/users/' . rawurlencode( $e['postfach'] ) . '/messages/' . rawurlencode( $job['mid'] );
	$m     = afk_mail_graph( 'GET', $basis . '?$select=categories' );
	if ( is_array( $m ) ) {
		$kats   = (array) ( $m['categories'] ?? array() );
		$kats[] = $e['outlook_kat'];
		afk_mail_graph( 'PATCH', $basis, array( 'body' => array( 'categories' => array_values( array_unique( $kats ) ) ) ) );
	}

	afk_mail_benachrichtigen( $post_id, $job, count( $ids ), $hinweise );
	afk_mail_log(
		'Entwurf angelegt (' . count( $ids ) . ' ' . ( 1 === count( $ids ) ? 'Foto' : 'Fotos' ) . ').' . ( array_filter(
			$job['anh'],
			function ( $a ) {
				return 'link' === $a['art'];
			}
		) ? ' Fotos über Link geladen.' : '' ),
		array(
			'betreff'    => $job['betreff'],
			'von'        => $job['von'],
			'post_id'    => $post_id,
			'ordner_url' => $job['ordner_url'] ?? '',
		),
		'ok'
	);
	afk_mail_tmp_weg( $job['mid'] );
	afk_mail_job_speichern( $job['mid'], null );
}

/**
 * Benachrichtigung über den neuen Entwurf.
 *
 * @param int   $post_id  Beitrag.
 * @param array $job      Auftrag.
 * @param int   $fotos    Anzahl Fotos.
 * @param array $hinweise Hinweise.
 */
function afk_mail_benachrichtigen( $post_id, $job, $fotos, $hinweise ) {
	$e = afk_mail_einstellungen();
	$an = array_filter( array_map( 'trim', explode( ',', (string) $e['benachrichtigen'] ) ), 'is_email' );
	if ( ! $an ) {
		return;
	}
	$wehren = taxonomy_exists( 'feuerwehr' ) ? wp_get_object_terms( $post_id, 'feuerwehr', array( 'fields' => 'names' ) ) : array();
	$kats   = wp_get_post_categories( $post_id, array( 'fields' => 'names' ) );
	$zeilen = array(
		'Aus einer Mail an ' . $e['postfach'] . ' wurde ein Entwurf vorbereitet:',
		'',
		get_the_title( $post_id ),
		'',
		'Von: ' . $job['von'],
		'Betreff: ' . $job['betreff'],
		'Kategorie: ' . ( $kats ? implode( ', ', $kats ) : '–' ),
		'Feuerwehren: ' . ( ! is_wp_error( $wehren ) && $wehren ? implode( ', ', $wehren ) : 'nicht erkannt' ),
		'Fotos: ' . $fotos,
		'',
		'Bearbeiten und veröffentlichen: ' . admin_url( 'post.php?post=' . (int) $post_id . '&action=edit' ),
	);
	if ( ! empty( $job['ordner_url'] ) ) {
		$zeilen[] = 'SharePoint-Ordner: ' . $job['ordner_url'];
	}
	if ( $hinweise ) {
		$zeilen[] = '';
		$zeilen[] = 'Bitte prüfen:';
		foreach ( $hinweise as $h ) {
			$zeilen[] = '– ' . $h;
		}
	}
	wp_mail( $an, 'Neuer Berichtsentwurf: ' . wp_specialchars_decode( get_the_title( $post_id ), ENT_QUOTES ), implode( "\n", $zeilen ) );
}

/* =====================================================================
 * Ablauf (Cron + Weiterlauf im Hintergrund)
 * =================================================================== */

/**
 * Ein Durchgang: offene Aufträge weiterführen, dann neue Mails prüfen.
 *
 * @param int $sekunden Zeitbudget.
 * @return array Zusammenfassung.
 */
function afk_mail_lauf( $sekunden = 40 ) {
	$e   = afk_mail_einstellungen();
	$erg = array(
		'neu'    => 0,
		'offen'  => 0,
		'fehler' => '',
	);
	if ( ! afk_mail_bereit( $e ) ) {
		$erg['fehler'] = 'Mail-Eingang ist noch nicht eingerichtet.';
		return $erg;
	}
	if ( get_transient( 'afk_mail_sperre' ) ) {
		$erg['fehler'] = 'Läuft gerade bereits.';
		return $erg;
	}
	set_transient( 'afk_mail_sperre', 1, $sekunden + 60 );
	if ( function_exists( 'set_time_limit' ) ) {
		@set_time_limit( $sekunden + 120 ); // phpcs:ignore
	}
	$frist = microtime( true ) + $sekunden;

	foreach ( afk_mail_jobs() as $job ) {
		if ( microtime( true ) > $frist ) {
			break;
		}
		afk_mail_job_schritt( $job, $frist );
	}

	if ( microtime( true ) < $frist - 10 && count( afk_mail_jobs() ) < 3 ) {
		$r = afk_mail_neue( $frist - 5 );
		if ( is_wp_error( $r ) ) {
			$erg['fehler'] = $r->get_error_message();
			update_option( 'afk_mail_letzter_fehler', array( 't' => time(), 'text' => $r->get_error_message() ), false );
		} else {
			$erg['neu'] = $r;
			delete_option( 'afk_mail_letzter_fehler' );
		}
		// Neue Aufträge gleich anfangen, solange noch Zeit ist.
		foreach ( afk_mail_jobs() as $job ) {
			if ( microtime( true ) > $frist ) {
				break;
			}
			afk_mail_job_schritt( $job, $frist );
		}
	}
	update_option( 'afk_mail_letzter_lauf', time(), false );
	delete_transient( 'afk_mail_sperre' );

	$erg['offen'] = count( afk_mail_jobs() );
	if ( $erg['offen'] ) {
		afk_mail_weiter_anstossen();
	}
	return $erg;
}

/**
 * Cron-Intervall 5 Minuten.
 *
 * @param array $s Intervalle.
 * @return array
 */
function afk_mail_cron_intervall( $s ) {
	$s['afk_5min'] = array(
		'interval' => 5 * MINUTE_IN_SECONDS,
		'display'  => 'Alle 5 Minuten',
	);
	return $s;
}
add_filter( 'cron_schedules', 'afk_mail_cron_intervall' );

/**
 * Cron passend zur Einstellung planen.
 */
function afk_mail_cron_pruefen() {
	$e    = afk_mail_einstellungen();
	$next = wp_next_scheduled( 'afk_mail_abruf' );
	if ( $e['aktiv'] && afk_mail_bereit( $e ) && ! $next ) {
		wp_schedule_event( time() + 60, 'afk_5min', 'afk_mail_abruf' );
	} elseif ( ( ! $e['aktiv'] || ! afk_mail_bereit( $e ) ) && $next ) {
		wp_clear_scheduled_hook( 'afk_mail_abruf' );
	}
}
add_action( 'init', 'afk_mail_cron_pruefen' );

add_action(
	'afk_mail_abruf',
	function () {
		$e = afk_mail_einstellungen();
		if ( $e['aktiv'] ) {
			afk_mail_lauf( 40 );
		}
	}
);

/**
 * Große Galerien nicht 5 Minuten pro Etappe warten lassen: nächsten Durchgang im
 * Hintergrund über admin-ajax anstoßen (mit Einmal-Schlüssel).
 */
function afk_mail_weiter_anstossen() {
	$schluessel = wp_generate_password( 32, false );
	set_transient( 'afk_mail_weiter', $schluessel, 10 * MINUTE_IN_SECONDS );
	wp_remote_post(
		admin_url( 'admin-ajax.php' ),
		array(
			'timeout'   => 0.01,
			'blocking'  => false,
			'sslverify' => apply_filters( 'https_local_ssl_verify', false ),
			'body'      => array(
				'action'     => 'afk_mail_weiter',
				'schluessel' => $schluessel,
			),
		)
	);
}

/**
 * Hintergrund-Durchgang.
 */
function afk_mail_weiter_ajax() {
	$soll = get_transient( 'afk_mail_weiter' );
	$ist  = isset( $_POST['schluessel'] ) ? sanitize_text_field( wp_unslash( $_POST['schluessel'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification
	if ( ! $soll || ! hash_equals( (string) $soll, $ist ) ) {
		wp_die( '', '', array( 'response' => 403 ) );
	}
	delete_transient( 'afk_mail_weiter' );
	ignore_user_abort( true );
	$e = afk_mail_einstellungen();
	if ( $e['aktiv'] ) {
		afk_mail_lauf( 40 );
	}
	wp_die();
}
add_action( 'wp_ajax_nopriv_afk_mail_weiter', 'afk_mail_weiter_ajax' );
add_action( 'wp_ajax_afk_mail_weiter', 'afk_mail_weiter_ajax' );

/* =====================================================================
 * Editor: Kasten „Aus E-Mail“
 * =================================================================== */

/**
 * Kasten nur bei Beiträgen aus dem Mail-Eingang.
 *
 * @param string  $typ  Beitragstyp.
 * @param WP_Post $post Beitrag.
 */
function afk_mail_metabox( $typ, $post ) {
	if ( 'post' !== $typ || ! $post || ! get_post_meta( $post->ID, '_afk_mail_id', true ) ) {
		return;
	}
	add_meta_box( 'afk-mail', 'Aus E-Mail übernommen', 'afk_mail_metabox_html', 'post', 'side', 'high' );
}
add_action( 'add_meta_boxes', 'afk_mail_metabox', 10, 2 );

/**
 * Inhalt des Kastens.
 *
 * @param WP_Post $post Beitrag.
 */
function afk_mail_metabox_html( $post ) {
	$status   = get_post_meta( $post->ID, '_afk_mail_status', true );
	$hinweise = (array) get_post_meta( $post->ID, '_afk_mail_hinweise', true );
	$ordner   = (string) get_post_meta( $post->ID, '_afk_mail_ordner_url', true );
	$pfad     = (string) get_post_meta( $post->ID, '_afk_mail_ordner', true );
	$link     = (string) get_post_meta( $post->ID, '_afk_mail_link', true );
	$datum    = (string) get_post_meta( $post->ID, '_afk_mail_datum', true );
	$original = (string) get_post_meta( $post->ID, '_afk_mail_original', true );

	if ( isset( $_GET['afk_mail_sp'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
		echo '<p style="background:#edfaef;border-left:4px solid #00a32a;padding:6px 8px;margin-top:0">' . esc_html( sanitize_text_field( wp_unslash( $_GET['afk_mail_sp'] ) ) ) . '</p>'; // phpcs:ignore WordPress.Security.NonceVerification
	}
	if ( 'laeuft' === $status ) {
		$jobs = afk_mail_jobs();
		$job  = $jobs[ get_post_meta( $post->ID, '_afk_mail_id', true ) ] ?? ( $jobs[ 'sp-' . $post->ID ] ?? null );
		$alle = $job ? count( $job['anh'] ) : 0;
		$fert = $job ? count(
			array_filter(
				$job['anh'],
				function ( $a ) {
					return 'offen' !== $a['status'];
				}
			)
		) : 0;
		echo '<p style="background:#fff8e5;border-left:4px solid #dba617;padding:6px 8px;margin-top:0"><strong>Anhänge werden noch übernommen' . ( $alle ? ' (' . (int) $fert . ' von ' . (int) $alle . ')' : '' ) . '.</strong><br>Titelbild und Galerie kommen danach automatisch dazu. Am besten erst danach bearbeiten (Seite neu laden) – sonst überschreibt das Speichern die Galerie.</p>';
	}
	echo '<p style="margin-top:0"><strong>Von:</strong> ' . esc_html( (string) get_post_meta( $post->ID, '_afk_mail_von', true ) ) . '<br>';
	$emp = (int) get_post_meta( $post->ID, '_afk_mail_empfangen', true );
	if ( $emp ) {
		echo '<strong>Empfangen:</strong> ' . esc_html( wp_date( 'j. n. Y, H:i', $emp ) ) . '<br>';
	}
	if ( $datum ) {
		echo '<strong>Datum im Bericht:</strong> ' . esc_html( wp_date( 'j. n. Y', strtotime( $datum . ' 12:00' ) ) );
	}
	echo '</p>';
	if ( $ordner ) {
		echo '<p><a href="' . esc_url( $ordner ) . '" target="_blank" rel="noopener">SharePoint-Ordner öffnen ↗</a></p>';
	} elseif ( $pfad ) {
		echo '<p><strong>SharePoint:</strong> ' . esc_html( $pfad ) . '</p>';
	}
	if ( $link ) {
		echo '<p><a href="' . esc_url( $link ) . '" target="_blank" rel="noopener">Mail in Outlook öffnen ↗</a></p>';
	}
	$links = (array) get_post_meta( $post->ID, '_afk_mail_links', true );
	if ( $links ) {
		echo '<p style="margin-bottom:4px"><strong>Foto-Links in der Mail:</strong></p><ul style="margin:0 0 8px 0">';
		foreach ( $links as $l ) {
			echo '<li><a href="' . esc_url( $l['url'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $l['name'] ) . ' ↗</a></li>';
		}
		echo '</ul>';
	}
	if ( $pfad && 'laeuft' !== $status ) {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=afk_mail_sp&post=' . (int) $post->ID ), 'afk_mail_sp_' . $post->ID );
		echo '<p><a class="button" href="' . esc_url( $url ) . '">Fotos aus SharePoint übernehmen</a><br><span class="description">Holt Fotos, die nachträglich in den SharePoint-Ordner gelegt wurden, in die Galerie. Vorher speichern.</span></p>';
	}
	if ( $hinweise ) {
		echo '<p style="margin-bottom:4px"><strong>Bitte prüfen:</strong></p><ul style="list-style:disc;margin:0 0 8px 18px">';
		foreach ( $hinweise as $h ) {
			echo '<li>' . esc_html( $h ) . '</li>';
		}
		echo '</ul>';
	}
	if ( $original ) {
		echo '<details><summary>Originaltext der Mail</summary><pre style="white-space:pre-wrap;font-size:11px;max-height:300px;overflow:auto;background:#f6f7f7;padding:6px">' . esc_html( $original ) . '</pre></details>';
	}
}

/**
 * Hinweis in der Beitragsliste: „Aus E-Mail“ neben dem Titel.
 *
 * @param string[] $zustaende Zustände.
 * @param WP_Post  $post      Beitrag.
 * @return string[]
 */
function afk_mail_zustand( $zustaende, $post ) {
	if ( 'draft' === $post->post_status && get_post_meta( $post->ID, '_afk_mail_id', true ) ) {
		$zustaende['afk_mail'] = 'laeuft' === get_post_meta( $post->ID, '_afk_mail_status', true ) ? 'Aus E-Mail (Fotos folgen)' : 'Aus E-Mail';
	}
	return $zustaende;
}
add_filter( 'display_post_states', 'afk_mail_zustand', 10, 2 );

/**
 * Fotos aus dem SharePoint-Ordner eines Entwurfs nachladen (Knopf im Editor-Kasten).
 */
function afk_mail_sp_import() {
	$post_id = isset( $_GET['post'] ) ? (int) $_GET['post'] : 0; // phpcs:ignore WordPress.Security.NonceVerification
	check_admin_referer( 'afk_mail_sp_' . $post_id );
	if ( ! $post_id || ! current_user_can( 'edit_post', $post_id ) ) {
		wp_die( 'Keine Berechtigung.' );
	}
	$zurueck = function ( $text ) use ( $post_id ) {
		wp_safe_redirect( add_query_arg( 'afk_mail_sp', rawurlencode( $text ), get_edit_post_link( $post_id, 'url' ) ) );
		exit;
	};
	$ordner = (string) get_post_meta( $post_id, '_afk_mail_ordner', true );
	$ziel   = afk_mail_sp_ziel();
	if ( ! $ordner || is_wp_error( $ziel ) ) {
		$zurueck( 'SharePoint nicht erreichbar: ' . ( is_wp_error( $ziel ) ? $ziel->get_error_message() : 'kein Ordner' ) );
	}
	$kinder = afk_mail_graph( 'GET', '/drives/' . rawurlencode( $ziel['drive_id'] ) . '/root:/' . afk_mail_pfad_kodieren( $ordner ) . ':/children?$select=id,name,file,size&$top=500' );
	if ( is_wp_error( $kinder ) ) {
		$zurueck( 'SharePoint-Ordner nicht lesbar: ' . $kinder->get_error_message() );
	}
	$bekannt = (array) get_post_meta( $post_id, '_afk_mail_sp_ids', true );
	$anh     = array();
	$liste   = (array) ( $kinder['value'] ?? array() );
	usort(
		$liste,
		function ( $a, $b ) {
			return strnatcasecmp( $a['name'], $b['name'] );
		}
	);
	foreach ( $liste as $k ) {
		if ( ! isset( $k['file'] ) || in_array( (string) $k['id'], $bekannt, true ) || ! preg_match( '/\.(jpe?g|png|heic|heif|webp)$/i', (string) $k['name'] ) ) {
			continue;
		}
		$anh[] = array(
			'aid'    => '',
			'sp_id'  => (string) $k['id'],
			'name'   => (string) $k['name'],
			'art'    => 'bild',
			'size'   => (int) ( $k['size'] ?? 0 ),
			'status' => 'offen',
			'wp_id'  => 0,
			'v'      => 0,
		);
	}
	if ( ! $anh ) {
		$zurueck( 'Keine neuen Fotos im SharePoint-Ordner gefunden.' );
	}
	$mid = 'sp-' . $post_id;
	afk_mail_job_speichern(
		$mid,
		array(
			'mid'      => $mid,
			'post_id'  => $post_id,
			'betreff'  => get_the_title( $post_id ),
			'von'      => '',
			'ordner'   => $ordner,
			'anh'      => $anh,
			'exif'     => '',
			'angelegt' => time(),
		)
	);
	update_post_meta( $post_id, '_afk_mail_status', 'laeuft' );
	afk_mail_job_schritt( afk_mail_jobs()[ $mid ], microtime( true ) + 20 );
	if ( isset( afk_mail_jobs()[ $mid ] ) ) {
		afk_mail_weiter_anstossen();
		$zurueck( count( $anh ) . ' neue Fotos gefunden – werden übernommen, Galerie folgt.' );
	}
	$zurueck( count( $anh ) . ' Fotos übernommen, Galerie aktualisiert.' );
}
add_action( 'admin_post_afk_mail_sp', 'afk_mail_sp_import' );

/* =====================================================================
 * Einstellungen → Mail-Eingang
 * =================================================================== */

/**
 * Menüpunkt.
 */
function afk_mail_menue() {
	add_options_page( 'Mail-Eingang', 'Mail-Eingang', 'manage_options', 'afk-mail', 'afk_mail_seite' );
}
add_action( 'admin_menu', 'afk_mail_menue' );

/**
 * Verbindung prüfen.
 *
 * @return array Liste array( ok bool, text string ).
 */
function afk_mail_test() {
	$e   = afk_mail_einstellungen();
	$out = array();
	$t   = afk_mail_token( true );
	if ( is_wp_error( $t ) ) {
		return array( array( false, $t->get_error_message() ) );
	}
	$out[] = array( true, 'Anmeldung bei Microsoft 365 klappt.' );

	$f = afk_mail_graph( 'GET', '/users/' . rawurlencode( $e['postfach'] ) . '/mailFolders/inbox?$select=totalItemCount,unreadItemCount' );
	if ( is_wp_error( $f ) ) {
		$out[] = array( false, 'Postfach ' . $e['postfach'] . ': ' . $f->get_error_message() );
	} else {
		$out[] = array( true, 'Postfach ' . $e['postfach'] . ' lesbar (' . (int) $f['totalItemCount'] . ' Mails im Posteingang).' );
	}

	$z = afk_mail_sp_ziel( true );
	if ( is_wp_error( $z ) ) {
		$out[] = array( false, 'SharePoint: ' . $z->get_error_message() );
		return $out;
	}
	$out[] = array( true, 'SharePoint: ' . $z['drive_name'] );
	$b     = trim( $e['basisordner'], '/ ' );
	$k     = afk_mail_graph( 'GET', '/drives/' . rawurlencode( $z['drive_id'] ) . '/root' . ( $b ? ':/' . afk_mail_pfad_kodieren( $b ) . ':' : '' ) . '/children?$select=name,folder&$top=200' );
	if ( is_wp_error( $k ) ) {
		$out[] = array( false, 'Ordner „' . $b . '“: ' . $k->get_error_message() );
	} else {
		$jahre = array();
		foreach ( (array) ( $k['value'] ?? array() ) as $c ) {
			if ( isset( $c['folder'] ) && preg_match( '/^\d{4}$/', $c['name'] ) ) {
				$jahre[] = $c['name'];
			}
		}
		sort( $jahre );
		$out[] = array( true, 'Ordner „' . $b . '“ gefunden' . ( $jahre ? ' (Jahre ' . reset( $jahre ) . '–' . end( $jahre ) . ')' : '' ) . '. Neue Berichte landen in ' . $b . '/' . gmdate( 'Y' ) . '/Einsätze|Übungen|Allgemein/JJJJ-MM-TT_Titel.' );
	}
	return $out;
}

/**
 * Seite.
 */
function afk_mail_seite() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$meldung = '';
	$test    = null;

	if ( isset( $_POST['afk_mail_speichern'] ) && check_admin_referer( 'afk_mail' ) ) {
		$e   = afk_mail_einstellungen();
		$neu = array(
			'aktiv'           => ! empty( $_POST['aktiv'] ),
			'tenant'          => sanitize_text_field( wp_unslash( $_POST['tenant'] ?? '' ) ),
			'client_id'       => sanitize_text_field( wp_unslash( $_POST['client_id'] ?? '' ) ),
			'postfach'        => sanitize_email( wp_unslash( $_POST['postfach'] ?? '' ) ),
			'site_url'        => esc_url_raw( trim( wp_unslash( $_POST['site_url'] ?? '' ) ) ),
			'bibliothek'      => sanitize_text_field( wp_unslash( $_POST['bibliothek'] ?? '' ) ),
			'basisordner'     => trim( sanitize_text_field( wp_unslash( $_POST['basisordner'] ?? '' ) ), '/ ' ),
			'benachrichtigen' => sanitize_text_field( wp_unslash( $_POST['benachrichtigen'] ?? '' ) ),
			'autor'           => (int) ( $_POST['autor'] ?? 0 ),
		);
		$secret = trim( (string) wp_unslash( $_POST['secret'] ?? '' ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
		if ( '' !== $secret ) {
			$neu['secret'] = $secret;
		}
		$ab = sanitize_text_field( wp_unslash( $_POST['ab'] ?? '' ) );
		if ( $ab && strtotime( $ab . ' 00:00:00' ) ) {
			$ts = (int) get_gmt_from_date( $ab . ' 00:00:00', 'U' );
			if ( $ts !== (int) $e['ab'] ) {
				$neu['ab']     = $ts;
				$neu['cursor'] = '';
			}
		} elseif ( $neu['aktiv'] && ! $e['ab'] ) {
			$neu['ab'] = time();
		}
		// Website/Bibliothek geändert → neu auflösen.
		if ( $neu['site_url'] !== $e['site_url'] || $neu['bibliothek'] !== $e['bibliothek'] ) {
			$neu['site_id']  = '';
			$neu['drive_id'] = '';
		}
		afk_mail_speichern( $neu );
		afk_mail_cron_pruefen();
		$meldung = 'Gespeichert.';
	}
	if ( isset( $_POST['afk_mail_test'] ) && check_admin_referer( 'afk_mail' ) ) {
		$test = afk_mail_test();
	}
	if ( isset( $_POST['afk_mail_jetzt'] ) && check_admin_referer( 'afk_mail' ) ) {
		$erg     = afk_mail_lauf( 25 );
		$meldung = $erg['fehler'] ? 'Abruf: ' . $erg['fehler'] : 'Abgerufen: ' . (int) $erg['neu'] . ' neue Berichte' . ( $erg['offen'] ? ', ' . (int) $erg['offen'] . ' in Arbeit (läuft im Hintergrund weiter)' : '' ) . '.';
	}
	if ( isset( $_POST['afk_mail_abbrechen'] ) && check_admin_referer( 'afk_mail' ) ) {
		$mid = sanitize_text_field( wp_unslash( $_POST['afk_mail_abbrechen'] ) );
		afk_mail_tmp_weg( $mid );
		afk_mail_job_speichern( $mid, null );
		$meldung = 'Übernahme abgebrochen. Der Entwurf bleibt bestehen.';
	}

	$e      = afk_mail_einstellungen();
	$log    = get_option( AFK_MAIL_LOG, array() );
	$jobs   = afk_mail_jobs();
	$fehler = get_option( 'afk_mail_letzter_fehler' );
	$lauf   = (int) get_option( 'afk_mail_letzter_lauf' );
	$users  = get_users(
		array(
			'capability' => 'edit_posts',
			'fields'     => array( 'ID', 'display_name' ),
		)
	);
	?>
	<div class="wrap">
		<h1>Mail-Eingang</h1>
		<p style="max-width:780px">Berichte, die an <strong><?php echo esc_html( $e['postfach'] ); ?></strong> geschickt werden, werden automatisch vorbereitet: Fotos und Anhänge kommen in den SharePoint (<code><?php echo esc_html( trim( $e['basisordner'], '/' ) ); ?>/Jahr/Einsätze|Übungen|Allgemein/JJJJ-MM-TT_Titel</code>), der Text wird als <strong>Entwurf</strong> mit Titelbild, Galerie, Feuerwehren, Verfasser und Bildquelle angelegt. Veröffentlicht wird nichts automatisch.</p>

		<?php if ( $meldung ) : ?>
			<div class="notice notice-info"><p><?php echo esc_html( $meldung ); ?></p></div>
		<?php endif; ?>
		<?php if ( $fehler ) : ?>
			<div class="notice notice-error"><p>Letzter Abruf fehlgeschlagen (<?php echo esc_html( wp_date( 'j. n., H:i', (int) $fehler['t'] ) ); ?>): <?php echo esc_html( $fehler['text'] ); ?></p></div>
		<?php endif; ?>
		<?php if ( $test ) : ?>
			<div class="notice notice-info"><ul style="margin:.6em 0">
				<?php foreach ( $test as $t ) : ?>
					<li><?php echo $t[0] ? '✅' : '❌'; ?> <?php echo esc_html( $t[1] ); ?></li>
				<?php endforeach; ?>
			</ul></div>
		<?php endif; ?>

		<form method="post">
			<?php wp_nonce_field( 'afk_mail' ); ?>
			<table class="form-table" role="presentation">
				<tr><th scope="row">Aktiv</th><td><label><input type="checkbox" name="aktiv" value="1" <?php checked( $e['aktiv'] ); ?>> Postfach alle 5 Minuten abrufen</label>
					<p class="description"><?php echo $lauf ? 'Zuletzt: ' . esc_html( wp_date( 'j. n. Y, H:i', $lauf ) ) : 'Noch nie abgerufen.'; ?></p></td></tr>
				<tr><th scope="row"><label for="postfach">Postfach</label></th><td><input name="postfach" id="postfach" type="email" class="regular-text" value="<?php echo esc_attr( $e['postfach'] ); ?>"></td></tr>
				<tr><th scope="row"><label for="ab">Mails ab</label></th><td><input name="ab" id="ab" type="date" value="<?php echo $e['ab'] ? esc_attr( wp_date( 'Y-m-d', (int) $e['ab'] ) ) : ''; ?>">
					<p class="description">Ältere Mails werden nicht angefasst. Leer = ab dem Einschalten. Ein früheres Datum holt ältere Berichte nach (bereits übernommene Mails werden übersprungen).</p></td></tr>
				<tr><th scope="row"><label for="tenant">Mandanten-ID (Tenant)</label></th><td><input name="tenant" id="tenant" class="regular-text code" value="<?php echo esc_attr( $e['tenant'] ); ?>" <?php disabled( ! empty( $e['tenant_konst'] ) ); ?>></td></tr>
				<tr><th scope="row"><label for="client_id">Anwendungs-ID (Client)</label></th><td><input name="client_id" id="client_id" class="regular-text code" value="<?php echo esc_attr( $e['client_id'] ); ?>" <?php disabled( ! empty( $e['client_id_konst'] ) ); ?>></td></tr>
				<tr><th scope="row"><label for="secret">Geheimer Clientschlüssel</label></th><td>
					<?php if ( ! empty( $e['secret_konst'] ) ) : ?>
						<em>steht in wp-config.php (AFK_MAIL_SECRET)</em>
					<?php else : ?>
						<input name="secret" id="secret" type="password" class="regular-text" autocomplete="new-password" placeholder="<?php echo $e['secret'] ? '•••••••• (gespeichert – leer lassen zum Behalten)' : ''; ?>">
					<?php endif; ?>
					<p class="description">Sicherer in wp-config.php: <code>define( 'AFK_MAIL_TENANT', '…' ); define( 'AFK_MAIL_CLIENT_ID', '…' ); define( 'AFK_MAIL_SECRET', '…' );</code></p></td></tr>
				<tr><th scope="row"><label for="site_url">SharePoint-Website</label></th><td><input name="site_url" id="site_url" type="url" class="large-text code" placeholder="https://….sharepoint.com/sites/…" value="<?php echo esc_attr( $e['site_url'] ); ?>">
					<p class="description">Adresse der Website „Öffentlichkeitsarbeit – Intern“ aus dem Browser kopieren (der Rest der Adresse wird ignoriert).</p></td></tr>
				<tr><th scope="row"><label for="bibliothek">Bibliothek</label></th><td><input name="bibliothek" id="bibliothek" class="regular-text" value="<?php echo esc_attr( $e['bibliothek'] ); ?>"></td></tr>
				<tr><th scope="row"><label for="basisordner">Ordner</label></th><td><input name="basisordner" id="basisordner" class="regular-text" value="<?php echo esc_attr( $e['basisordner'] ); ?>"></td></tr>
				<tr><th scope="row"><label for="autor">Autor der Entwürfe</label></th><td><select name="autor" id="autor"><option value="0">– erster Administrator –</option>
					<?php foreach ( $users as $u ) : ?>
						<option value="<?php echo (int) $u->ID; ?>" <?php selected( (int) $e['autor'], (int) $u->ID ); ?>><?php echo esc_html( $u->display_name ); ?></option>
					<?php endforeach; ?>
				</select></td></tr>
				<tr><th scope="row"><label for="benachrichtigen">Benachrichtigung an</label></th><td><input name="benachrichtigen" id="benachrichtigen" class="regular-text" value="<?php echo esc_attr( $e['benachrichtigen'] ); ?>">
					<p class="description">Mehrere Adressen mit Komma trennen. Leer = keine Mail.</p></td></tr>
			</table>
			<p>
				<button class="button button-primary" name="afk_mail_speichern" value="1">Speichern</button>
				<button class="button" name="afk_mail_test" value="1">Verbindung prüfen</button>
				<button class="button" name="afk_mail_jetzt" value="1" <?php disabled( ! afk_mail_bereit( $e ) ); ?>>Jetzt abrufen</button>
			</p>

			<?php if ( $jobs ) : ?>
				<h2>In Arbeit</h2>
				<table class="widefat striped" style="max-width:900px"><thead><tr><th>Mail</th><th>Anhänge</th><th>Entwurf</th><th></th></tr></thead><tbody>
				<?php foreach ( $jobs as $j ) : ?>
					<?php
					$fertig = count(
						array_filter(
							$j['anh'],
							function ( $a ) {
								return 'offen' !== $a['status'];
							}
						)
					);
					?>
					<tr><td><?php echo esc_html( $j['betreff'] ); ?><br><small><?php echo esc_html( $j['von'] ); ?></small></td>
						<td><?php echo (int) $fertig; ?> von <?php echo count( $j['anh'] ); ?></td>
						<td><a href="<?php echo esc_url( get_edit_post_link( $j['post_id'] ) ); ?>">bearbeiten</a></td>
						<td><button class="button-link" name="afk_mail_abbrechen" value="<?php echo esc_attr( $j['mid'] ); ?>">abbrechen</button></td></tr>
				<?php endforeach; ?>
				</tbody></table>
			<?php endif; ?>
		</form>

		<h2>Protokoll</h2>
		<?php if ( ! $log ) : ?>
			<p>Noch keine Einträge.</p>
		<?php else : ?>
			<table class="widefat striped" style="max-width:1100px"><thead><tr><th style="width:110px">Zeit</th><th>Mail</th><th>Ergebnis</th><th style="width:170px"></th></tr></thead><tbody>
			<?php foreach ( $log as $l ) : ?>
				<tr>
					<td><?php echo esc_html( wp_date( 'j. n., H:i', (int) $l['t'] ) ); ?></td>
					<td><?php echo esc_html( $l['betreff'] ?? '' ); ?><?php echo ! empty( $l['von'] ) ? '<br><small>' . esc_html( $l['von'] ) . '</small>' : ''; ?></td>
					<td style="color:<?php echo 'fehler' === $l['art'] ? '#b32d2e' : 'inherit'; ?>"><?php echo esc_html( $l['text'] ); ?></td>
					<td>
						<?php if ( ! empty( $l['post_id'] ) && get_post( $l['post_id'] ) ) : ?>
							<a href="<?php echo esc_url( get_edit_post_link( $l['post_id'] ) ); ?>">Entwurf</a>
						<?php endif; ?>
						<?php if ( ! empty( $l['ordner_url'] ) ) : ?>
							· <a href="<?php echo esc_url( $l['ordner_url'] ); ?>" target="_blank" rel="noopener">SharePoint ↗</a>
						<?php endif; ?>
					</td>
				</tr>
			<?php endforeach; ?>
			</tbody></table>
		<?php endif; ?>
	</div>
	<?php
}

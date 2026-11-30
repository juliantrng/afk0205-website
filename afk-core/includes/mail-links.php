<?php
/**
 * Mail-Eingang: eingebettete Fotos und Foto-Links.
 *
 * - Eingebettete Bilder im HTML der Mail: Web-Adressen (<img src="https://…">) und
 *   eingebettete Daten (data:image/…). Eingefügte Fotos aus Outlook/iPhone kommen als
 *   „inline“-Anhänge und laufen über die normalen Anhänge.
 * - Links zu Foto-Ablagen: Dropbox, Google Drive (Dateien), OneDrive/SharePoint,
 *   WeTransfer, direkte Bild-/ZIP-Adressen → automatisch herunterladen, ZIP entpacken.
 * - Alle anderen bekannten Foto-Dienste (iCloud, Google Fotos, Smash, …) werden als
 *   Hinweis im Entwurf angezeigt; die Fotos lassen sich dann über den SharePoint-Ordner
 *   nachladen.
 */

defined( 'ABSPATH' ) || exit;

define( 'AFK_MAIL_MAX_DOWNLOAD', 1536 * 1024 * 1024 ); // 1,5 GB je Link.
define( 'AFK_MAIL_BROWSER', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14.6; rv:132.0) Gecko/20100101 Firefox/132.0' );

/**
 * Art eines Links.
 *
 * @param string $url Adresse.
 * @return string dropbox|gdrive|gdrive_ordner|onedrive|wetransfer|direkt|hinweis|''
 */
function afk_mail_link_dienst( $url ) {
	$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
	$pfad = (string) wp_parse_url( $url, PHP_URL_PATH );
	if ( '' === $host ) {
		return '';
	}
	$host = preg_replace( '/^www\./', '', $host );
	if ( preg_match( '/(^|\.)dropbox\.com$/', $host ) && preg_match( '#^/(s|sh|scl/fi|scl/fo)/#', $pfad ) ) {
		return 'dropbox';
	}
	if ( 'drive.google.com' === $host || 'docs.google.com' === $host ) {
		return false !== strpos( $pfad, '/folders/' ) ? 'gdrive_ordner' : ( afk_mail_gdrive_id( $url ) ? 'gdrive' : '' );
	}
	if ( '1drv.ms' === $host || 'onedrive.live.com' === $host || preg_match( '/\.sharepoint\.com$/', $host ) ) {
		return 'onedrive';
	}
	if ( 'we.tl' === $host || ( preg_match( '/(^|\.)wetransfer\.com$/', $host ) && 0 === strpos( $pfad, '/downloads/' ) ) ) {
		return 'wetransfer';
	}
	if ( preg_match( '/\.(jpe?g|png|heic|heif|webp|zip)$/i', $pfad ) ) {
		return 'direkt';
	}
	if ( preg_match( '/(^|\.)(icloud\.com|photos\.app\.goo\.gl|photos\.google\.com|fromsmash\.com|swisstransfer\.com|filemail\.com|transfernow\.net|mega\.nz|magentacloud\.de|flickr\.com|flic\.kr|pcloud\.link|tresorit\.com|box\.com|wetransfer\.net|myairbridge\.com|send\.vis\.ee|gofile\.io|jumpshare\.com|share\.icloud\.com|adobe\.ly|lightroom\.adobe\.com)$/', $host ) ) {
		return 'hinweis';
	}
	return '';
}

/**
 * Anzeigename des Dienstes.
 *
 * @param string $url    Adresse.
 * @param string $dienst Art.
 * @return string
 */
function afk_mail_link_name( $url, $dienst ) {
	$namen = array(
		'dropbox'       => 'Dropbox',
		'gdrive'        => 'Google Drive',
		'gdrive_ordner' => 'Google-Drive-Ordner',
		'onedrive'      => 'OneDrive/SharePoint',
		'wetransfer'    => 'WeTransfer',
		'direkt'        => 'Download-Link',
	);
	if ( isset( $namen[ $dienst ] ) ) {
		return $namen[ $dienst ];
	}
	return preg_replace( '/^www\./', '', (string) wp_parse_url( $url, PHP_URL_HOST ) );
}

/**
 * Google-Drive-Datei-ID.
 *
 * @param string $url Adresse.
 * @return string
 */
function afk_mail_gdrive_id( $url ) {
	if ( preg_match( '#/(?:file/d|document/d|uc\?id=|open\?id=)/?([A-Za-z0-9_\-]{20,})#', $url, $m ) ) {
		return $m[1];
	}
	if ( preg_match( '#[?&]id=([A-Za-z0-9_\-]{20,})#', $url, $m ) ) {
		return $m[1];
	}
	return '';
}

/**
 * Bilder und Links aus dem HTML und Text der Mail.
 *
 * @param string $html HTML-Inhalt.
 * @param string $text Nur-Text-Inhalt.
 * @return array array( 'links' => array( array( url, dienst ) ), 'webbilder' => string[], 'daten' => array( array( mime, bytes ) ) )
 */
function afk_mail_html_auswerten( $html, $text ) {
	$out = array(
		'links'     => array(),
		'webbilder' => array(),
		'daten'     => array(),
	);
	$urls = array();
	if ( preg_match_all( '/<a\b[^>]*\bhref\s*=\s*(["\'])(https?:\/\/[^"\']+)\1/i', $html, $m ) ) {
		$urls = array_merge( $urls, $m[2] );
	}
	if ( preg_match_all( '#https?://[^\s<>"\'\]\)]+#i', $text, $m ) ) {
		$urls = array_merge( $urls, $m[0] );
	}
	$gesehen = array();
	foreach ( $urls as $u ) {
		$u = html_entity_decode( rtrim( $u, '.,;:!?' ), ENT_QUOTES, 'UTF-8' );
		// Outlook „Safe Links“ entpacken.
		if ( preg_match( '#safelinks\.protection\.outlook\.com/.*[?&]url=([^&]+)#i', $u, $s ) ) {
			$u = rawurldecode( $s[1] );
		}
		$dienst = afk_mail_link_dienst( $u );
		if ( '' === $dienst ) {
			continue;
		}
		$schluessel = strtolower( preg_replace( '#^https?://(www\.)?#', '', $u ) );
		if ( isset( $gesehen[ $schluessel ] ) ) {
			continue;
		}
		$gesehen[ $schluessel ] = true;
		$out['links'][]         = array(
			'url'    => $u,
			'dienst' => $dienst,
		);
	}

	if ( preg_match_all( '/<img\b[^>]*>/i', $html, $imgs ) ) {
		foreach ( $imgs[0] as $tag ) {
			if ( ! preg_match( '/\bsrc\s*=\s*(["\'])(.*?)\1/is', $tag, $src ) ) {
				continue;
			}
			$src = html_entity_decode( trim( $src[2] ), ENT_QUOTES, 'UTF-8' );
			// Kleine Grafiken (Logos, Icons, Zählpixel) erkennt man oft schon an width/height.
			$w = preg_match( '/\bwidth\s*=\s*["\']?(\d+)/i', $tag, $x ) ? (int) $x[1] : 0;
			$h = preg_match( '/\bheight\s*=\s*["\']?(\d+)/i', $tag, $x ) ? (int) $x[1] : 0;
			if ( ( $w && $w < 200 ) || ( $h && $h < 150 ) ) {
				continue;
			}
			if ( preg_match( '#^data:(image/(?:jpe?g|png|webp|heic));base64,(.+)$#is', $src, $d ) ) {
				$bytes = base64_decode( preg_replace( '/\s+/', '', $d[2] ), true );
				if ( false !== $bytes && strlen( $bytes ) >= AFK_MAIL_MIN_BILD ) {
					$out['daten'][] = array( strtolower( $d[1] ), $bytes );
				}
			} elseif ( preg_match( '#^https?://#i', $src ) && ! preg_match( '#(facebook|twitter|instagram|linkedin|xing|youtube|whatsapp|logo|icon|signature|signatur|banner|spacer|pixel|track|beacon|emoji)#i', $src ) ) {
				$out['webbilder'][] = $src;
			}
		}
	}
	$out['webbilder'] = array_values( array_unique( $out['webbilder'] ) );
	return $out;
}

/**
 * Datei herunterladen (gestreamt, mit Größengrenze).
 *
 * @param string $url   Adresse.
 * @param string $datei Ziel.
 * @param array  $args  Zusätzliche wp_remote_request-Argumente.
 * @return array|WP_Error array( 'typ' => Content-Type, 'url' => End-Adresse, 'name' => Dateiname laut Server )
 */
function afk_mail_herunterladen( $url, $datei, $args = array() ) {
	$r = wp_remote_request(
		$url,
		array_merge(
			array(
				'method'              => 'GET',
				'timeout'             => 600,
				'redirection'         => 8,
				'stream'              => true,
				'filename'            => $datei,
				'limit_response_size' => AFK_MAIL_MAX_DOWNLOAD,
				'user-agent'          => AFK_MAIL_BROWSER,
			),
			$args
		)
	);
	if ( is_wp_error( $r ) ) {
		wp_delete_file( $datei );
		return $r;
	}
	$code = (int) wp_remote_retrieve_response_code( $r );
	if ( $code >= 300 ) {
		wp_delete_file( $datei );
		return new WP_Error( 'afk_mail_dl', 'Download fehlgeschlagen (HTTP ' . $code . ').' );
	}
	$ende = $url;
	if ( isset( $r['http_response'] ) && is_object( $r['http_response'] ) && method_exists( $r['http_response'], 'get_response_object' ) ) {
		$obj = $r['http_response']->get_response_object();
		if ( isset( $obj->url ) ) {
			$ende = (string) $obj->url;
		}
	}
	$name = '';
	$cd   = (string) wp_remote_retrieve_header( $r, 'content-disposition' );
	if ( preg_match( "/filename\*=UTF-8''([^;]+)/i", $cd, $m ) ) {
		$name = rawurldecode( trim( $m[1], '"' ) );
	} elseif ( preg_match( '/filename="?([^";]+)"?/i', $cd, $m ) ) {
		$name = trim( $m[1] );
	}
	return array(
		'typ'  => strtolower( (string) wp_remote_retrieve_header( $r, 'content-type' ) ),
		'url'  => $ende,
		'name' => $name,
	);
}

/**
 * Dateityp nach Inhalt.
 *
 * @param string $datei Datei.
 * @return string jpg|png|heic|webp|zip|html|''
 */
function afk_mail_dateityp( $datei ) {
	$fh = @fopen( $datei, 'rb' ); // phpcs:ignore
	if ( ! $fh ) {
		return '';
	}
	$kopf = (string) fread( $fh, 64 ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
	if ( 0 === strpos( $kopf, "\xFF\xD8\xFF" ) ) {
		return 'jpg';
	}
	if ( 0 === strpos( $kopf, "\x89PNG" ) ) {
		return 'png';
	}
	if ( 0 === strpos( $kopf, "PK\x03\x04" ) ) {
		return 'zip';
	}
	if ( 'ftyp' === substr( $kopf, 4, 4 ) && preg_match( '/^(heic|heix|mif1|msf1|heim|heis|hevc)/', substr( $kopf, 8, 4 ) ) ) {
		return 'heic';
	}
	if ( 0 === strpos( $kopf, 'RIFF' ) && 'WEBP' === substr( $kopf, 8, 4 ) ) {
		return 'webp';
	}
	if ( preg_match( '/^\s*(<!doctype|<html|<\?xml|\{)/i', $kopf ) ) {
		return 'html';
	}
	return '';
}

/**
 * Fotos aus einem ZIP entpacken (Unterordner werden flach gelegt, __MACOSX übersprungen).
 *
 * @param string $zip  Datei.
 * @param string $ziel Ordner.
 * @return string[] Pfade.
 */
function afk_mail_zip_bilder( $zip, $ziel ) {
	$out = array();
	if ( ! class_exists( 'ZipArchive' ) ) {
		return $out;
	}
	$z = new ZipArchive();
	if ( true !== $z->open( $zip ) ) {
		return $out;
	}
	wp_mkdir_p( $ziel );
	$namen = array();
	for ( $i = 0; $i < $z->numFiles; $i++ ) {
		$n = (string) $z->getNameIndex( $i );
		if ( false !== strpos( $n, '__MACOSX' ) || '/' === substr( $n, -1 ) || 0 === strpos( wp_basename( $n ), '.' ) ) {
			continue;
		}
		if ( ! preg_match( '/\.(jpe?g|png|heic|heif|webp)$/i', $n ) ) {
			continue;
		}
		$namen[ $i ] = $n;
	}
	// Reihenfolge wie im Ordner (natürliche Sortierung: IMG_2 vor IMG_10).
	uasort( $namen, 'strnatcasecmp' );
	foreach ( $namen as $i => $n ) {
		$p = trailingslashit( $ziel ) . count( $out ) . '-' . sanitize_file_name( wp_basename( $n ) );
		$q = $z->getStream( $n );
		if ( ! $q ) {
			continue;
		}
		$fh = fopen( $p, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		stream_copy_to_stream( $q, $fh );
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		fclose( $q ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$out[] = $p;
	}
	$z->close();
	return $out;
}

/**
 * Direkte Download-Adresse für einen Link.
 *
 * @param string $url    Link.
 * @param string $dienst Art.
 * @return string|WP_Error
 */
function afk_mail_link_download_url( $url, $dienst ) {
	switch ( $dienst ) {
		case 'dropbox':
			$url = remove_query_arg( array( 'dl', 'raw' ), $url );
			return add_query_arg( 'dl', '1', $url ); // Ordner kommen als ZIP.
		case 'gdrive':
			return 'https://drive.usercontent.google.com/download?id=' . rawurlencode( afk_mail_gdrive_id( $url ) ) . '&export=download&confirm=t';
		case 'wetransfer':
			return afk_mail_wetransfer_url( $url );
		case 'onedrive':
			// Freigabelinks „Jeder mit dem Link“: download=1 liefert die Datei direkt.
			return add_query_arg( 'download', '1', $url );
		case 'direkt':
			return $url;
	}
	return new WP_Error( 'afk_mail_link', 'Dieser Dienst kann nicht automatisch geladen werden.' );
}

/**
 * WeTransfer: Download-Adresse über die Schnittstelle der Website (wie im Browser).
 *
 * @param string $url Link (we.tl/… oder wetransfer.com/downloads/…).
 * @return string|WP_Error
 */
function afk_mail_wetransfer_url( $url ) {
	$ua = array( 'user-agent' => AFK_MAIL_BROWSER );
	if ( false !== stripos( $url, '://we.tl/' ) ) {
		$r = wp_remote_get( $url, $ua + array( 'redirection' => 8, 'timeout' => 20, 'limit_response_size' => 200000 ) );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		if ( isset( $r['http_response'] ) && is_object( $r['http_response'] ) && method_exists( $r['http_response'], 'get_response_object' ) ) {
			$url = (string) $r['http_response']->get_response_object()->url;
		}
	}
	$teile = array_values( array_filter( explode( '/', (string) wp_parse_url( $url, PHP_URL_PATH ) ), 'strlen' ) );
	// /downloads/<transfer>/<hash> oder /downloads/<transfer>/<empfänger>/<hash>
	if ( count( $teile ) < 3 || 'downloads' !== $teile[0] ) {
		return new WP_Error( 'afk_mail_wt', 'WeTransfer-Link nicht erkannt.' );
	}
	$transfer = $teile[1];
	$daten    = array( 'intent' => 'entire_transfer' );
	if ( 4 <= count( $teile ) ) {
		$daten['recipient_id']  = $teile[2];
		$daten['security_hash'] = $teile[3];
	} else {
		$daten['security_hash'] = $teile[2];
	}

	$start = wp_remote_get( 'https://wetransfer.com/', $ua + array( 'timeout' => 20 ) );
	if ( is_wp_error( $start ) ) {
		return $start;
	}
	$kopf = array(
		'Content-Type'     => 'application/json',
		'x-requested-with' => 'XMLHttpRequest',
	);
	if ( preg_match( '/name="csrf-token" content="([^"]+)"/', wp_remote_retrieve_body( $start ), $m ) ) {
		$kopf['x-csrf-token'] = $m[1];
	}
	$r = wp_remote_post(
		'https://wetransfer.com/api/v4/transfers/' . rawurlencode( $transfer ) . '/download',
		$ua + array(
			'timeout' => 20,
			'headers' => $kopf,
			'cookies' => wp_remote_retrieve_cookies( $start ),
			'body'    => wp_json_encode( $daten ),
		)
	);
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	$d = json_decode( wp_remote_retrieve_body( $r ), true );
	if ( empty( $d['direct_link'] ) ) {
		return new WP_Error( 'afk_mail_wt', 'WeTransfer liefert keinen Download (abgelaufen oder geändert).' );
	}
	return (string) $d['direct_link'];
}

/**
 * Fotos hinter einem Link holen.
 *
 * @param array  $a   Eintrag (url, dienst).
 * @param string $tmp Arbeitsordner.
 * @return string[]|WP_Error Pfade zu Bilddateien.
 */
function afk_mail_link_holen( $a, $tmp ) {
	$url = $a['url'];
	// OneDrive/SharePoint: zuerst über Graph (klappt bei Links aus dem eigenen Mandanten).
	if ( 'onedrive' === $a['dienst'] ) {
		$g = afk_mail_onedrive_graph( $url, $tmp );
		if ( ! is_wp_error( $g ) && $g ) {
			return $g;
		}
	}
	$dl = afk_mail_link_download_url( $url, $a['dienst'] );
	if ( is_wp_error( $dl ) ) {
		return $dl;
	}
	$datei = $tmp . '/link-' . md5( $url ) . '.bin';
	$r     = afk_mail_herunterladen( $dl, $datei );
	if ( is_wp_error( $r ) ) {
		return $r;
	}
	$typ = afk_mail_dateityp( $datei );
	if ( 'zip' === $typ ) {
		$bilder = afk_mail_zip_bilder( $datei, $tmp . '/link-' . md5( $url ) );
		wp_delete_file( $datei );
		return $bilder ? $bilder : new WP_Error( 'afk_mail_link', 'Im ZIP sind keine Fotos.' );
	}
	if ( in_array( $typ, array( 'jpg', 'png', 'heic', 'webp' ), true ) ) {
		$name = $r['name'] ? $r['name'] : wp_basename( (string) wp_parse_url( $r['url'], PHP_URL_PATH ) );
		if ( ! preg_match( '/\.(jpe?g|png|heic|heif|webp)$/i', $name ) ) {
			$name = 'foto.' . $typ;
		}
		$ziel = $tmp . '/' . sanitize_file_name( $name );
		rename( $datei, $ziel ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return array( $ziel );
	}
	wp_delete_file( $datei );
	return new WP_Error( 'afk_mail_link', 'Der Link führt zu einer Webseite statt zu den Fotos (Anmeldung nötig, Ordner-Link oder abgelaufen).' );
}

/**
 * OneDrive/SharePoint-Link über Graph (/shares) – Datei oder Ordner.
 *
 * @param string $url Link.
 * @param string $tmp Arbeitsordner.
 * @return string[]|WP_Error
 */
function afk_mail_onedrive_graph( $url, $tmp ) {
	$token = 'u!' . rtrim( strtr( base64_encode( $url ), '+/', '-_' ), '=' );
	$item  = afk_mail_graph( 'GET', '/shares/' . $token . '/driveItem?$select=id,name,file,folder,parentReference' );
	if ( is_wp_error( $item ) ) {
		return $item;
	}
	$items = array();
	if ( isset( $item['folder'] ) ) {
		$kinder = afk_mail_graph( 'GET', '/shares/' . $token . '/driveItem/children?$select=id,name,file&$top=500' );
		if ( is_wp_error( $kinder ) ) {
			return $kinder;
		}
		$items = (array) ( $kinder['value'] ?? array() );
	} else {
		$items = array( $item );
	}
	$drive = (string) ( $item['parentReference']['driveId'] ?? '' );
	$out   = array();
	foreach ( $items as $it ) {
		if ( ! isset( $it['file'] ) || ! preg_match( '/\.(jpe?g|png|heic|heif|webp)$/i', (string) $it['name'] ) ) {
			continue;
		}
		$p = $tmp . '/' . count( $out ) . '-' . sanitize_file_name( $it['name'] );
		$r = afk_mail_graph( 'GET', '/drives/' . rawurlencode( $drive ) . '/items/' . rawurlencode( $it['id'] ) . '/content', array( 'datei' => $p, 'timeout' => 300 ) );
		if ( ! is_wp_error( $r ) ) {
			$out[] = $p;
		}
	}
	return $out;
}

/**
 * Ist das ein Foto (und kein Logo/Icon)? Längste Seite mind. 600 px.
 *
 * @param string $datei Datei.
 * @return bool
 */
function afk_mail_ist_foto( $datei ) {
	$g = @getimagesize( $datei ); // phpcs:ignore
	if ( ! $g ) {
		// HEIC kann PHP oft nicht lesen – nach Größe entscheiden.
		return (int) @filesize( $datei ) >= 150 * 1024; // phpcs:ignore
	}
	return max( $g[0], $g[1] ) >= 600 && min( $g[0], $g[1] ) >= 300;
}

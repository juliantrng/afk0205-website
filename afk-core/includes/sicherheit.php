<?php
/**
 * Sicherheit und Spam-Schutz.
 *
 * - Benutzerliste der REST-Schnittstelle nur für angemeldete Personen (verrät sonst Benutzernamen).
 * - Schutz vor Passwort-Raten: nach 5 Fehlversuchen in 15 Minuten ist die Anmeldung von dieser
 *   Adresse 15 Minuten gesperrt; neutrale Fehlermeldung (verrät nicht, ob ein Benutzer existiert).
 * - Sicherheits-Header (kein Einbetten in fremde Seiten, kein MIME-Raten, sparsamer Referrer).
 * - Datei-Editor für Plugins und Themes im Backend aus.
 * - E-Mail-Adressen in allen Seiten für Adress-Sammler verschleiert (für Menschen unverändert).
 * - Besucherzähler: höchstens 120 Meldungen pro Adresse und Stunde.
 *
 * @package afk-core
 */

defined( 'ABSPATH' ) || exit;

/* ---------- Benutzerliste ---------- */

add_filter(
	'rest_endpoints',
	function ( $endpoints ) {
		if ( is_user_logged_in() ) {
			return $endpoints;
		}
		foreach ( array_keys( $endpoints ) as $route ) {
			if ( 0 === strpos( $route, '/wp/v2/users' ) ) {
				unset( $endpoints[ $route ] );
			}
		}
		return $endpoints;
	}
);

/* ---------- Passwort-Raten bremsen ---------- */

/**
 * Schlüssel für die aufrufende Adresse (gehasht, nichts Persönliches gespeichert).
 *
 * @param string $zweck Zweck.
 * @return string
 */
function afk_sich_schluessel( $zweck ) {
	$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? (string) wp_unslash( $_SERVER['REMOTE_ADDR'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
	return 'afk_' . $zweck . '_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 20 );
}

add_action(
	'wp_login_failed',
	function () {
		$k = afk_sich_schluessel( 'login' );
		$n = (int) get_transient( $k );
		set_transient( $k, $n + 1, 15 * MINUTE_IN_SECONDS );
	}
);

add_filter(
	'authenticate',
	function ( $user ) {
		if ( (int) get_transient( afk_sich_schluessel( 'login' ) ) >= 5 ) {
			return new WP_Error( 'afk_gesperrt', 'Zu viele Fehlversuche. Bitte in 15 Minuten erneut versuchen oder mit dem Microsoft-Konto anmelden.' );
		}
		return $user;
	},
	999
);

add_action(
	'wp_login',
	function () {
		delete_transient( afk_sich_schluessel( 'login' ) );
	}
);

add_filter(
	'authenticate',
	function ( $user ) {
		if ( is_wp_error( $user ) && array_intersect( $user->get_error_codes(), array( 'invalid_username', 'invalid_email', 'incorrect_password' ) ) ) {
			return new WP_Error( 'afk_falsch', '<strong>Fehler:</strong> Benutzername oder Passwort stimmt nicht.' );
		}
		return $user;
	},
	998
);

/* ---------- Sicherheits-Header ---------- */

/**
 * Header setzen.
 */
function afk_sich_header() {
	if ( headers_sent() ) {
		return;
	}
	header( 'X-Content-Type-Options: nosniff' );
	header( 'X-Frame-Options: SAMEORIGIN' );
	header( 'Referrer-Policy: strict-origin-when-cross-origin' );
	header( 'Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()' );
	if ( is_ssl() ) {
		header( 'Strict-Transport-Security: max-age=31536000' );
	}
}
add_action( 'send_headers', 'afk_sich_header' );
add_action( 'admin_init', 'afk_sich_header' );
add_action( 'login_init', 'afk_sich_header' );

/* ---------- Datei-Editor aus ---------- */

add_filter(
	'map_meta_cap',
	function ( $caps, $cap ) {
		if ( in_array( $cap, array( 'edit_plugins', 'edit_themes' ), true ) ) {
			return array( 'do_not_allow' );
		}
		return $caps;
	},
	10,
	2
);

/* ---------- E-Mail-Adressen verschleiern ---------- */

/**
 * Alle E-Mail-Adressen in einem HTML-Stück verschleiern (Text und mailto-Links).
 * Skripte, Styles, Formularfelder und Kommentare bleiben unangetastet.
 *
 * @param string $html HTML.
 * @return string
 */
function afk_sich_mails_verschleiern( $html ) {
	if ( false === strpos( $html, '@' ) ) {
		return $html;
	}
	$teile = preg_split( '~(<script\b.*?</script>|<style\b.*?</style>|<textarea\b.*?</textarea>|<!--.*?-->|<[^>]+>)~is', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
	if ( false === $teile ) {
		return $html;
	}
	$re = '~(?<![\w.+&;-])([A-Za-z0-9._%+-]+@[A-Za-z0-9-]+(?:\.[A-Za-z0-9-]+)*\.[A-Za-z]{2,})(?![\w-])~';
	foreach ( $teile as $i => $t ) {
		if ( '' === $t || false === strpos( $t, '@' ) ) {
			continue;
		}
		if ( '<' !== $t[0] ) {
			$teile[ $i ] = preg_replace_callback( $re, fn( $m ) => antispambot( $m[1] ), $t );
		} elseif ( preg_match( '~^<a\s~i', $t ) ) {
			$teile[ $i ] = preg_replace_callback(
				'~(href\s*=\s*["\'])mailto:([^"\'?]+)~i',
				fn( $m ) => $m[1] . antispambot( 'mailto:' ) . antispambot( html_entity_decode( $m[2] ) ),
				$t
			);
		}
	}
	return implode( '', $teile );
}

add_action(
	'template_redirect',
	function () {
		if ( is_admin() || is_feed() || wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_customize_preview() ) {
			return;
		}
		ob_start( 'afk_sich_mails_verschleiern' );
	},
	0
);

/* ---------- Besucherzähler bremsen ---------- */

add_filter(
	'rest_pre_dispatch',
	function ( $ergebnis, $server, $req ) {
		if ( '/afk/v1/zaehler' !== $req->get_route() ) {
			return $ergebnis;
		}
		$k = afk_sich_schluessel( 'zaehler' );
		$n = (int) get_transient( $k );
		if ( $n >= 120 ) {
			return new WP_REST_Response( null, 204 );
		}
		set_transient( $k, $n + 1, HOUR_IN_SECONDS );
		return $ergebnis;
	},
	10,
	3
);

/* ---------- Werkzeuge → Update-Prüfung (Diagnose) ---------- */

add_action(
	'admin_menu',
	function () {
		add_management_page( 'Update-Prüfung', 'Update-Prüfung', 'manage_options', 'afk-update-pruefung', 'afk_sich_update_seite' );
	}
);

/**
 * Zeigt, was WordPress über Plugin-Updates weiß, und fragt wordpress.org direkt.
 */
function afk_sich_update_seite() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$tr      = get_site_transient( 'update_plugins' );
	$plugins = get_plugins();
	$liste   = array();
	foreach ( $plugins as $datei => $p ) {
		$liste[ $datei ] = array( 'Version' => $p['Version'] );
	}
	$antwort = wp_remote_post(
		'https://api.wordpress.org/plugins/update-check/1.1/',
		array(
			'timeout' => 20,
			'body'    => array(
				'plugins'      => wp_json_encode( array( 'plugins' => $plugins, 'active' => get_option( 'active_plugins', array() ) ) ),
				'translations' => wp_json_encode( array() ),
				'locale'       => wp_json_encode( array( get_locale() ) ),
				'all'          => wp_json_encode( true ),
			),
		)
	);
	echo '<div class="wrap"><h1>Update-Prüfung</h1>';
	echo '<h2>Gespeicherte Liste</h2><pre style="white-space:pre-wrap">';
	if ( is_object( $tr ) ) {
		echo esc_html( 'Zuletzt geprüft: ' . ( empty( $tr->last_checked ) ? '–' : wp_date( 'd.m.Y H:i', $tr->last_checked ) ) . "\n" );
		echo esc_html( 'Geprüfte Plugins: ' . ( isset( $tr->checked ) ? count( (array) $tr->checked ) : 0 ) . "\n" );
		echo esc_html( 'Mit Update: ' . implode( ', ', array_keys( (array) ( $tr->response ?? array() ) ) ) . "\n" );
	} else {
		echo 'keine';
	}
	echo '</pre><h2>Direkte Anfrage an wordpress.org</h2><pre style="white-space:pre-wrap">';
	if ( is_wp_error( $antwort ) ) {
		echo esc_html( 'Fehler: ' . $antwort->get_error_message() );
	} else {
		$j = json_decode( wp_remote_retrieve_body( $antwort ), true );
		echo esc_html( 'HTTP ' . wp_remote_retrieve_response_code( $antwort ) . "\n" );
		foreach ( (array) ( $j['plugins'] ?? array() ) as $datei => $info ) {
			echo esc_html( $datei . ': ' . ( $plugins[ $datei ]['Version'] ?? '?' ) . ' → ' . ( $info['new_version'] ?? '?' ) . "\n" );
		}
	}
	global $wp_filter;
	echo '</pre><h2>Filter auf die Update-Liste</h2><pre style="white-space:pre-wrap">';
	foreach ( array( 'pre_site_transient_update_plugins', 'site_transient_update_plugins', 'pre_set_site_transient_update_plugins', 'http_request_args', 'pre_http_request' ) as $hook ) {
		if ( empty( $wp_filter[ $hook ] ) ) {
			continue;
		}
		foreach ( $wp_filter[ $hook ]->callbacks as $prio => $cbs ) {
			foreach ( $cbs as $cb ) {
				$f = $cb['function'];
				if ( is_array( $f ) ) {
					$f = ( is_object( $f[0] ) ? get_class( $f[0] ) : $f[0] ) . '::' . $f[1];
				} elseif ( $f instanceof Closure ) {
					$r = new ReflectionFunction( $f );
					$f = 'Closure ' . str_replace( WP_CONTENT_DIR, '', (string) $r->getFileName() ) . ':' . $r->getStartLine();
				}
				echo esc_html( "$hook [$prio] $f\n" );
			}
		}
	}
	echo '</pre></div>';
}

/* ---------- Update-Liste gegen kaputte Plugin-Filter schützen ---------- */

/*
 * Ältere WPO365-Versionen geben beim Speichern der Update-Liste manchmal keinen gültigen Wert zurück.
 * Dann speichert WordPress nichts, und Updates von Plugins werden nie angezeigt. Wir merken uns die
 * Liste vor allen anderen Filtern und setzen sie wieder ein, falls sie unterwegs verloren geht.
 */
$GLOBALS['afk_sich_update_liste'] = null;
add_filter(
	'pre_set_site_transient_update_plugins',
	function ( $wert ) {
		$GLOBALS['afk_sich_update_liste'] = is_object( $wert ) ? clone $wert : null;
		return $wert;
	},
	-1000
);
add_filter(
	'pre_set_site_transient_update_plugins',
	function ( $wert ) {
		if ( ! is_object( $wert ) && is_object( $GLOBALS['afk_sich_update_liste'] ) ) {
			return $GLOBALS['afk_sich_update_liste'];
		}
		return $wert;
	},
	998
);

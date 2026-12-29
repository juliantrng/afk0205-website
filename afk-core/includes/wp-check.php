<?php
/**
 * Werkzeuge → WordPress-Check: Überblick über Altlasten, Benutzer, Einstellungen und Datenbank.
 * Nur lesend, nur für Administratoren.
 *
 * @package afk-core
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'admin_menu',
	function () {
		add_management_page( 'WordPress-Check', 'WordPress-Check', 'manage_options', 'afk-wp-check', 'afk_wpcheck_seite' );
	}
);

/**
 * Bericht als Liste von Abschnitten.
 *
 * @return array
 */
function afk_wpcheck_daten() {
	global $wpdb, $wp_roles;
	if ( ! function_exists( 'get_plugins' ) ) {
		require_once ABSPATH . 'wp-admin/includes/plugin.php';
	}
	$r = array();

	$r['System'] = array(
		'WordPress'         => get_bloginfo( 'version' ),
		'PHP'               => PHP_VERSION,
		'MySQL'             => $wpdb->db_version(),
		'WP_DEBUG'          => defined( 'WP_DEBUG' ) && WP_DEBUG ? 'an' : 'aus',
		'WP_DEBUG_DISPLAY'  => defined( 'WP_DEBUG_DISPLAY' ) && ! WP_DEBUG_DISPLAY ? 'aus' : 'an (Standard)',
		'WP_DEBUG_LOG'      => defined( 'WP_DEBUG_LOG' ) && WP_DEBUG_LOG ? 'an' : 'aus',
		'DISALLOW_FILE_EDIT' => defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT ? 'ja' : 'nein (AFK Core sperrt den Editor)',
		'DISABLE_WP_CRON'   => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'ja' : 'nein',
		'Tabellen-Präfix'   => $wpdb->prefix,
		'Suchmaschinen'     => get_option( 'blog_public' ) ? 'sichtbar' : 'ausgesperrt (noindex)',
		'Permalinks'        => get_option( 'permalink_structure' ),
		'Zeitzone'          => wp_timezone_string(),
		'Admin-E-Mail'      => get_option( 'admin_email' ),
		'Standardrolle'     => get_option( 'default_role' ),
		'Registrierung'     => get_option( 'users_can_register' ) ? 'OFFEN' : 'aus',
		'Kommentare'        => get_option( 'default_comment_status' ),
	);

	$themes = array();
	foreach ( wp_get_themes() as $slug => $t ) {
		$themes[ $slug ] = $t->get( 'Version' ) . ( get_stylesheet() === $slug ? ' (aktiv)' : '' );
	}
	$r['Themes'] = $themes;

	$pl = array();
	foreach ( get_plugins() as $f => $p ) {
		$pl[ $f ] = $p['Version'] . ( is_plugin_active( $f ) ? '' : ' (INAKTIV)' );
	}
	$r['Plugins'] = $pl;
	$mu          = get_mu_plugins();
	$r['Must-Use-Plugins'] = $mu ? array_map( fn( $p ) => $p['Name'], $mu ) : array( '–' => 'keine' );
	$dropins = get_dropins();
	$r['Drop-ins'] = $dropins ? array_map( fn( $p ) => $p['Name'], $dropins ) : array( '–' => 'keine' );

	$u = array();
	foreach ( get_users( array( 'orderby' => 'registered' ) ) as $us ) {
		$posts = count_user_posts( $us->ID, array( 'post', 'page', 'afk_termin', 'afk_tipp' ) );
		$ap    = class_exists( 'WP_Application_Passwords' ) ? count( WP_Application_Passwords::get_user_application_passwords( $us->ID ) ) : 0;
		$u[ $us->user_login ] = sprintf( '%s | Rolle: %s | %d Inhalte | registriert %s | App-Passwörter: %d', $us->display_name, implode( ',', $us->roles ) ?: 'KEINE', $posts, mysql2date( 'd.m.Y', $us->user_registered ), $ap );
	}
	$r['Benutzer'] = $u;

	$std   = array( 'administrator', 'editor', 'author', 'contributor', 'subscriber' );
	$rolen = array();
	foreach ( $wp_roles->roles as $k => $ro ) {
		$rolen[ $k ] = ( in_array( $k, $std, true ) ? '' : 'EIGENE ROLLE · ' ) . $ro['name'] . ' · ' . count( array_filter( $ro['capabilities'] ) ) . ' Rechte';
	}
	$r['Rollen'] = $rolen;
	// Abweichungen der Redakteur-Rolle vom WordPress-Standard (zeigt, ob Members etwas verändert hat).
	$ed   = get_role( 'editor' );
	$extra = array();
	foreach ( (array) $ed->capabilities as $cap => $an ) {
		if ( $an && preg_match( '~^(manage_options|list_users|edit_users|create_users|promote_users|edit_theme_options|install|activate|delete_users|members|restrict_content|edit_roles)~', $cap ) ) {
			$extra[] = $cap;
		}
	}
	$r['Members-Plugin'] = array(
		'Einstellungen'         => wp_json_encode( get_option( 'members_settings' ) ),
		'Inhaltsberechtigungen' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->postmeta WHERE meta_key = '_members_access_role'" ) . ' Einträge', // phpcs:ignore WordPress.DB
		'Redakteur Sonderrechte' => $extra ? implode( ', ', $extra ) : 'keine',
	);

	$typen = array();
	foreach ( $wpdb->get_results( "SELECT post_type, post_status, COUNT(*) n FROM $wpdb->posts GROUP BY post_type, post_status ORDER BY post_type" ) as $z ) { // phpcs:ignore WordPress.DB
		$typen[ $z->post_type . ' / ' . $z->post_status ] = $z->n;
	}
	$r['Inhalte nach Typ und Status'] = $typen;

	$r['Datenbank'] = array(
		'Autoload-Optionen'     => size_format( (int) $wpdb->get_var( "SELECT SUM(LENGTH(option_value)) FROM $wpdb->options WHERE autoload IN ('yes','on','auto-on','auto')" ) ), // phpcs:ignore WordPress.DB
		'Transients'            => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->options WHERE option_name LIKE '\_transient\_%'" ), // phpcs:ignore WordPress.DB
		'Postmeta ohne Beitrag' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->postmeta pm LEFT JOIN $wpdb->posts p ON p.ID = pm.post_id WHERE p.ID IS NULL" ), // phpcs:ignore WordPress.DB
		'Termmeta ohne Begriff' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->termmeta tm LEFT JOIN $wpdb->terms t ON t.term_id = tm.term_id WHERE t.term_id IS NULL" ), // phpcs:ignore WordPress.DB
		'Tabellen'              => implode( ', ', $wpdb->get_col( 'SHOW TABLES' ) ), // phpcs:ignore WordPress.DB
	);

	$gross = array();
	foreach ( $wpdb->get_results( "SELECT option_name, LENGTH(option_value) l FROM $wpdb->options WHERE autoload IN ('yes','on','auto-on','auto') ORDER BY l DESC LIMIT 15" ) as $o ) { // phpcs:ignore WordPress.DB
		$gross[ $o->option_name ] = size_format( (int) $o->l );
	}
	$r['Größte Autoload-Optionen'] = $gross;

	$prefixe = array();
	foreach ( $wpdb->get_col( "SELECT option_name FROM $wpdb->options WHERE option_name NOT LIKE '\_%transient%'" ) as $n ) { // phpcs:ignore WordPress.DB
		$p = strtolower( preg_replace( '~[_-].*$~', '', $n ) );
		$prefixe[ $p ] = ( $prefixe[ $p ] ?? 0 ) + 1;
	}
	ksort( $prefixe );
	$r['Optionen nach Präfix'] = $prefixe;

	$cron = array();
	foreach ( (array) _get_cron_array() as $t => $hooks ) {
		foreach ( $hooks as $h => $x ) {
			$cron[ $h ] = wp_date( 'd.m. H:i', $t );
		}
	}
	ksort( $cron );
	$r['Geplante Aufgaben'] = $cron;

	$up = wp_upload_dir();
	$r['Uploads'] = array( 'Ordner' => $up['basedir'] );

	return $r;
}

/**
 * Seite ausgeben.
 */
function afk_wpcheck_seite() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	echo '<div class="wrap"><h1>WordPress-Check</h1>';
	foreach ( afk_wpcheck_daten() as $titel => $zeilen ) {
		echo '<h2>' . esc_html( $titel ) . '</h2><table class="widefat striped" style="max-width:1100px"><tbody>';
		foreach ( $zeilen as $k => $v ) {
			echo '<tr><td style="width:280px"><code>' . esc_html( (string) $k ) . '</code></td><td>' . esc_html( (string) $v ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}
	echo '</div>';
}

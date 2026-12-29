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
		$prefixe[ $p ] = ( isset( $prefixe[ $p ] ) ? $prefixe[ $p ] . ', ' : '' ) . $n;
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

/* =====================================================================
 * Aufräumen: Reste alter Plugins entfernen (erst Liste, dann auf Knopfdruck)
 * =================================================================== */

/**
 * Was gelöscht würde.
 *
 * @return array
 */
function afk_aufr_plan() {
	global $wpdb;
	$p = $wpdb->prefix;

	// Tabellen: nur mit DIESEM Präfix, ohne WordPress-Kern und ohne Tabellen aktiver Plugins.
	$behalten = array( 'commentmeta', 'comments', 'links', 'options', 'postmeta', 'posts', 'term_relationships', 'term_taxonomy', 'termmeta', 'terms', 'usermeta', 'users', 'afk_statistik' );
	$tabellen = array();
	foreach ( $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $p ) . '%' ) ) as $t ) { // phpcs:ignore WordPress.DB
		if ( 0 !== strpos( $t, $p ) ) {
			continue; // Andere Präfixe (andere Installationen) nie anfassen.
		}
		$kurz = substr( $t, strlen( $p ) );
		if ( in_array( $kurz, $behalten, true ) || 0 === strpos( $kurz, 'actionscheduler_' ) || 0 === strpos( $kurz, 'wpmailsmtp_' ) ) {
			continue;
		}
		$tabellen[] = $t;
	}

	// Optionen entfernter Plugins und Themes.
	$muster = array( 'cmplz%', 'complianz%', 'mailpoet%', 'ig\_%', 'nf\_%', 'ninja\_%', 'ninja%forms%', 'frm\_%', 'frmpro%', 'mec\_%', 'monsterinsights%', 'googlesitekit%', 'sg\_%', 'sgo\_%', 'sgs\_%', 'siteground%', 'updraft%', 'litespeed.%', 'ewww%', 'exactdn%', 'smush%', 'wp-smush%', 'wdev%', 'wpmudev%', 'elementor%', '\_elementor%', 'hestia%', 'neve%', 'themeisle%', 'ti\_%', 'otter%', 'obfx%', 'b2s%', 'fs\_%', 'nxs%', 'rop\_%', 'pmb\_%', 'mpdf%', 'pgfw%', 'ptpdf%', 'efbl%', 'mif\_%', 'fbv%', 'filebird%', 'jqlb%', 'loginpress%', 'aiowps%', 'aio\_wp\_security%', 'rsssl%', 'wpseo%', 'yoast%', 'wpforms%', 'omgf%', 'akismet%', 'jetpack%', 'jpsq%', 'wpsupercache%', 'supercache%', 'translatepress%', 'publishpress%', 'cdp\_%', 'wpbitly%', 'wposso%', 'wpoauth%', 'subscribe2%', 'analyst%', 'honeypot4cf7%', 'cf7apps%', 'ai1wm%', 'anr\_%', 'nivo%', 'ucp\_%', 'slb\_%', 'dnh\_%', 'fta\_%', 'cnfp%', 'wphc%', 'seedprod%', 'seed\_%', 'members\_%', 'mo\_oauth%', 'mo\_attr%', 'mo\_debug%', 'mo\_discovery%', 'mo\_dismiss%', 'mo\_oc\_%', 'mo\_sps\_%', 'cookie\_notice%', 'login\_nocaptcha%', 'responsive\_lightbox%', 'wpos\_%', 'wps\_%', 'PP\_AUTHORS%', 'tweet\_old%', 'unlist\_posts', 'rdn\_fetch%', 'Re\_Smush%', 'pand-%', 'external\_updates-%', 'Export\_db\_version', 'dismissed-hestia%', 'dismissed\_clone%', 'dismissed\_general\_notices\_until', 'dismissed\_season\_notices\_until', 'do\_activate', 'pmb-%', 'skip-smush%', 'members\_settings', 'multiple\_authors%', 'wo\_options', '\_cdp\_%', 'wp\_smush%', 'theme\_mods\_hestia', 'theme\_mods\_neve', 'theme\_mods\_twentytwenty%', 'theme\_mods\_ipsum%', 'widget\_mec%', 'widget\_ig%', 'widget\_mailpoet%', 'widget\_nf%', 'widget\_frm%', 'wpo\_cache%', 'wp-optimize%', 'wpo\_minify%', 'wpo\_smush%', 'wpo\_weekly%', 'wpo\_update%' );
	foreach ( array( 'mailpoet', 'frm', 'cmplz', 'monsterinsights', 'googlesitekit', 'sg', 'siteground', 'updraft', 'ewww', 'smush', 'elementor', 'hestia', 'neve', 'themeisle', 'mec', 'nf', 'ninja', 'wpforms', 'wpseo', 'yoast', 'loginpress', 'aiowps', 'b2s', 'fs', 'rop', 'jetpack', 'ig', 'es', 'litespeed', 'omgf', 'efbl', 'mif', 'wpo', 'wp-optimize', 'members', 'cf7apps', 'ppma', 'publishpress', 'mo_oauth' ) as $pl ) {
		$muster[] = '\\_transient\\_' . $wpdb->esc_like( $pl ) . '\\_%';
		$muster[] = '\\_transient\\_timeout\\_' . $wpdb->esc_like( $pl ) . '\\_%';
		$muster[] = '\\_site\\_transient\\_' . $wpdb->esc_like( $pl ) . '\\_%';
		$muster[] = '\\_site\\_transient\\_timeout\\_' . $wpdb->esc_like( $pl ) . '\\_%';
	}
	$where   = implode( ' OR ', array_fill( 0, count( $muster ), 'option_name LIKE %s' ) );
	$optionen = $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM $wpdb->options WHERE $where", $muster ) ); // phpcs:ignore WordPress.DB
	// Sicherheitsnetz: nie Optionen aktiver Plugins.
	$optionen = array_values( array_filter( $optionen, fn( $o ) => ! preg_match( '~^(afk|acf|autodescription|cloudflare|wpcf7|wp_mail_smtp|wpo365|action_scheduler)~', $o ) ) );

	// Geplante Aufgaben, für die kein Plugin mehr zuständig ist.
	$cron = array();
	foreach ( (array) _get_cron_array() as $hooks ) {
		foreach ( array_keys( $hooks ) as $h ) {
			// Aufgaben von WordPress selbst und aktiven Plugins nie anfassen (manche hängen ihre Aktion
			// erst im Cron-Lauf an und wären hier sonst fälschlich „verwaist“).
			if ( preg_match( '~^(wp_|wp-|afk_|acf_|action_scheduler|delete_expired|recovery_mode|wpo_check_password|wpo365|wpmailsmtp|wp_mail_smtp|cloudflare|the_seo|tsf_|autodescription|wpcf7|members)~', $h ) ) {
				continue;
			}
			if ( ! has_action( $h ) && ! in_array( $h, $cron, true ) ) {
				$cron[] = $h;
			}
		}
	}

	// Inhalte mit nicht mehr registrierten Typen + Papierkorb.
	$typen = array();
	foreach ( $wpdb->get_results( "SELECT post_type, COUNT(*) n FROM $wpdb->posts GROUP BY post_type" ) as $z ) { // phpcs:ignore WordPress.DB
		if ( ! post_type_exists( $z->post_type ) ) {
			$typen[ $z->post_type ] = (int) $z->n;
		}
	}
	$papierkorb = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->posts WHERE post_status = 'trash'" ); // phpcs:ignore WordPress.DB

	// Benutzermeta entfernter Plugins (u. a. Zugangsschlüssel).
	$um = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->usermeta WHERE meta_key LIKE 'googlesitekit%' OR meta_key LIKE '%googlesitekit%' OR meta_key LIKE 'wpseo%' OR meta_key LIKE '\_yoast%' OR meta_key LIKE 'mailpoet%' OR meta_key LIKE 'elementor%' OR meta_key LIKE '%monsterinsights%' OR meta_key LIKE 'aiowps%' OR meta_key LIKE 'b2s%' OR meta_key LIKE 'loginpress%' OR meta_key LIKE 'wpforms%' OR meta_key LIKE 'frm\_%' OR meta_key LIKE 'nf\_%' OR meta_key LIKE 'sg\_%' OR meta_key LIKE 'mec\_%' OR meta_key LIKE 'updraft%' OR meta_key LIKE 'cmplz%'" ); // phpcs:ignore WordPress.DB

	$bot = get_user_by( 'login', 'connectr' );
	$dropin = WP_CONTENT_DIR . '/db.php';
	$qm     = is_readable( $dropin ) && false !== strpos( (string) file_get_contents( $dropin, false, null, 0, 2000 ), 'Query Monitor' ) && ! is_dir( WP_PLUGIN_DIR . '/query-monitor' ); // phpcs:ignore WordPress.WP.AlternativeFunctions

	return array(
		'tabellen'   => $tabellen,
		'optionen'   => $optionen,
		'cron'       => $cron,
		'typen'      => $typen,
		'papierkorb' => $papierkorb,
		'usermeta'   => $um,
		'bot'        => ( $bot && ! $bot->roles && ! count_user_posts( $bot->ID, array( 'post', 'page', 'attachment' ) ) ) ? $bot->ID : 0,
		'dropin'     => $qm,
	);
}

/**
 * Aufräumen ausführen.
 *
 * @return array Ergebnis.
 */
function afk_aufr_ausfuehren() {
	global $wpdb;
	$plan = afk_aufr_plan();
	$erg  = array();

	foreach ( $plan['tabellen'] as $t ) {
		$wpdb->query( 'DROP TABLE IF EXISTS `' . esc_sql( $t ) . '`' ); // phpcs:ignore WordPress.DB
	}
	$erg[] = count( $plan['tabellen'] ) . ' Tabellen entfernt';

	foreach ( $plan['optionen'] as $o ) {
		delete_option( $o );
	}
	$erg[] = count( $plan['optionen'] ) . ' Einstellungen entfernt';

	foreach ( $plan['cron'] as $h ) {
		wp_unschedule_hook( $h );
	}
	$erg[] = count( $plan['cron'] ) . ' geplante Aufgaben entfernt';

	$n = 0;
	foreach ( array_keys( $plan['typen'] ) as $typ ) {
		foreach ( $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM $wpdb->posts WHERE post_type = %s", $typ ) ) as $id ) { // phpcs:ignore WordPress.DB
			wp_delete_post( (int) $id, true );
			++$n;
		}
	}
	$erg[] = $n . ' Inhalte alter Typen entfernt';

	$n = 0;
	foreach ( $wpdb->get_col( "SELECT ID FROM $wpdb->posts WHERE post_status = 'trash'" ) as $id ) { // phpcs:ignore WordPress.DB
		wp_delete_post( (int) $id, true );
		++$n;
	}
	$erg[] = $n . ' Einträge aus dem Papierkorb gelöscht';

	$n     = $wpdb->query( "DELETE FROM $wpdb->usermeta WHERE meta_key LIKE 'googlesitekit%' OR meta_key LIKE '%googlesitekit%' OR meta_key LIKE 'wpseo%' OR meta_key LIKE '\_yoast%' OR meta_key LIKE 'mailpoet%' OR meta_key LIKE 'elementor%' OR meta_key LIKE '%monsterinsights%' OR meta_key LIKE 'aiowps%' OR meta_key LIKE 'b2s%' OR meta_key LIKE 'loginpress%' OR meta_key LIKE 'wpforms%' OR meta_key LIKE 'frm\_%' OR meta_key LIKE 'nf\_%' OR meta_key LIKE 'sg\_%' OR meta_key LIKE 'mec\_%' OR meta_key LIKE 'updraft%' OR meta_key LIKE 'cmplz%'" ); // phpcs:ignore WordPress.DB
	$erg[] = (int) $n . ' Benutzer-Einträge alter Plugins entfernt';

	if ( $plan['bot'] ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $plan['bot'] );
		$erg[] = 'Benutzer „connectr“ gelöscht';
	}
	if ( $plan['dropin'] ) {
		wp_delete_file( WP_CONTENT_DIR . '/db.php' );
		$erg[] = 'Query-Monitor-Drop-in (db.php) gelöscht';
	}
	update_option( 'afk_aufgeraeumt', array( 'zeit' => time(), 'ergebnis' => $erg ), false );
	return $erg;
}

add_action(
	'admin_post_afk_aufraeumen',
	function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Keine Berechtigung.' );
		}
		check_admin_referer( 'afk_aufraeumen' );
		afk_aufr_ausfuehren();
		wp_safe_redirect( admin_url( 'tools.php?page=afk-aufraeumen&fertig=1' ) );
		exit;
	}
);

add_action(
	'admin_menu',
	function () {
		add_management_page( 'Aufräumen', 'Aufräumen', 'manage_options', 'afk-aufraeumen', 'afk_aufr_seite' );
	}
);

/**
 * Seite: Liste + Knopf.
 */
function afk_aufr_seite() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$plan = afk_aufr_plan();
	echo '<div class="wrap"><h1>Aufräumen</h1>';
	$letzt = get_option( 'afk_aufgeraeumt' );
	if ( $letzt ) {
		echo '<div class="notice notice-success"><p>Zuletzt aufgeräumt am ' . esc_html( wp_date( 'd.m.Y H:i', $letzt['zeit'] ) ) . ': ' . esc_html( implode( ' · ', $letzt['ergebnis'] ) ) . '</p></div>';
	}
	echo '<p>Entfernt Reste von Plugins, die nicht mehr installiert sind. Tabellen anderer Installationen (anderes Präfix) werden nie angefasst.</p>';
	$abschnitte = array(
		'Tabellen (' . count( $plan['tabellen'] ) . ')'            => implode( ', ', $plan['tabellen'] ),
		'Einstellungen (' . count( $plan['optionen'] ) . ')'       => implode( ', ', $plan['optionen'] ),
		'Geplante Aufgaben ohne Plugin (' . count( $plan['cron'] ) . ')' => implode( ', ', $plan['cron'] ),
		'Inhalte alter Typen'                                        => wp_json_encode( $plan['typen'] ),
		'Papierkorb'                                                 => $plan['papierkorb'] . ' Einträge',
		'Benutzer-Einträge alter Plugins'                            => $plan['usermeta'],
		'Benutzer „connectr“ (ohne Rolle, ohne Inhalte)'            => $plan['bot'] ? 'wird gelöscht' : '–',
		'Query-Monitor-Drop-in db.php'                               => $plan['dropin'] ? 'wird gelöscht' : '–',
	);
	echo '<table class="widefat striped" id="afk-aufr-plan"><tbody>';
	foreach ( $abschnitte as $k => $v ) {
		echo '<tr><th style="width:280px">' . esc_html( $k ) . '</th><td style="font-family:monospace;font-size:12px">' . esc_html( (string) $v ) . '</td></tr>';
	}
	echo '</tbody></table>';
	echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:16px"><input type="hidden" name="action" value="afk_aufraeumen">';
	wp_nonce_field( 'afk_aufraeumen' );
	submit_button( 'Jetzt aufräumen (endgültig)', 'delete', 'afk_los', false );
	echo '</form></div>';
}

<?php
/**
 * Keeping this plugin up to date from ogeon. Both routes act on this plugin only, and the new
 * version always comes from wordpress.org through WordPress's own updater.
 *
 * POST /ogeon/v1/update       Installs the newest version of this plugin now.
 * POST /ogeon/v1/auto-update  Turns WordPress's automatic updates on or off for this plugin.
 *
 * Nothing here runs on its own: the site owner starts each one with a click in ogeon.
 *
 * @package OgeonConnector
 */

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', 'ogeon_connector_register_update_routes' );

/**
 * Registers the two routes.
 */
function ogeon_connector_register_update_routes() {
	register_rest_route(
		OGEON_CONNECTOR_NAMESPACE,
		'/update',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => 'ogeon_connector_rest_update',
			'permission_callback' => 'ogeon_connector_rest_permission',
		)
	);
	register_rest_route(
		OGEON_CONNECTOR_NAMESPACE,
		'/auto-update',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => 'ogeon_connector_rest_auto_update',
			'permission_callback' => 'ogeon_connector_rest_permission',
			'args'                => array(
				'enabled' => array(
					'type'     => 'boolean',
					'required' => true,
				),
			),
		)
	);
}

/**
 * This plugin's "folder/file.php" name, as WordPress lists it.
 *
 * @return string
 */
function ogeon_connector_basename() {
	return plugin_basename( OGEON_CONNECTOR_FILE );
}

/**
 * Whether WordPress may change plugin files on this site at all.
 *
 * @return bool
 */
function ogeon_connector_file_mods_allowed() {
	if ( defined( 'DISALLOW_FILE_MODS' ) && DISALLOW_FILE_MODS ) {
		return false;
	}
	return ! function_exists( 'wp_is_file_mod_allowed' ) || wp_is_file_mod_allowed( 'ogeon_connector_update' );
}

/**
 * Whether WordPress allows automatic plugin updates on this site. The check lives in an admin
 * file that REST requests don't load, so it is loaded here first.
 *
 * @return bool
 */
function ogeon_connector_auto_updates_allowed() {
	if ( ! function_exists( 'wp_is_auto_update_enabled_for_type' ) ) {
		require_once ABSPATH . 'wp-admin/includes/update.php';
	}
	return function_exists( 'wp_is_auto_update_enabled_for_type' ) && wp_is_auto_update_enabled_for_type( 'plugin' );
}

/**
 * What ogeon shows next to the plugin version: whether automatic updates are on (null when the
 * site turned them off for every plugin), the newer version WordPress knows about, and whether
 * ogeon can install it from here.
 *
 * @return array{auto_update:bool|null,update_available:string|null,can_update:bool}
 */
function ogeon_connector_update_status() {
	$base      = ogeon_connector_basename();
	$transient = get_site_transient( 'update_plugins' );
	$available = null;
	if ( is_object( $transient ) && isset( $transient->response[ $base ]->new_version ) ) {
		$available = (string) $transient->response[ $base ]->new_version;
	}
	$auto = null;
	if ( ogeon_connector_auto_updates_allowed() ) {
		$auto = in_array( $base, (array) get_site_option( 'auto_update_plugins', array() ), true );
	}
	return array(
		'auto_update'      => $auto,
		'update_available' => $available,
		'can_update'       => ogeon_connector_file_mods_allowed(),
		// 1.9.3: why automatic updates are off, so ogeon can say where to turn them on.
		'auto_update_off'  => null === $auto ? ogeon_connector_auto_update_blocker() : null,
	);
}

/**
 * What most likely turned WordPress's automatic updates off. A host's installer that manages
 * updates itself comes first, because it usually sets one of the others too.
 *
 * @return string "installatron", "softaculous", "file_mods", "constant" or "other".
 */
function ogeon_connector_auto_update_blocker() {
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	foreach ( get_mu_plugins() as $file => $data ) {
		$text = strtolower( $file . ' ' . ( $data['Name'] ?? '' ) . ' ' . ( $data['Description'] ?? '' ) . ' ' . ( $data['Author'] ?? '' ) );
		if ( false !== strpos( $text, 'installatron' ) ) {
			return 'installatron';
		}
		if ( false !== strpos( $text, 'softaculous' ) ) {
			return 'softaculous';
		}
	}
	if ( ! ogeon_connector_file_mods_allowed() ) {
		return 'file_mods';
	}
	if ( defined( 'AUTOMATIC_UPDATER_DISABLED' ) && AUTOMATIC_UPDATER_DISABLED ) {
		return 'constant';
	}
	return 'other';
}

/**
 * POST /ogeon/v1/update
 *
 * WordPress's plugin updater switches an active plugin off while it swaps the files (the admin
 * screen then switches it on again in the browser). Here there is no browser, so the plugin is
 * switched back on right after, without running its activation hook. When the new files are
 * missing because the update failed half way, it is left off rather than pointed at nothing.
 *
 * @return WP_REST_Response|WP_Error
 */
function ogeon_connector_rest_update() {
	if ( ! ogeon_connector_file_mods_allowed() ) {
		return new WP_Error( 'ogeon_updates_off', 'This site does not allow plugin updates from WordPress itself.', array( 'status' => 409 ) );
	}
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/misc.php';
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	require_once ABSPATH . 'wp-admin/includes/update.php';
	require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';

	$base = ogeon_connector_basename();
	delete_site_transient( 'update_plugins' );
	wp_update_plugins();
	$transient = get_site_transient( 'update_plugins' );
	if ( ! is_object( $transient ) || empty( $transient->response[ $base ] ) ) {
		$transient = ogeon_connector_offer_from_directory( $base, $transient );
	}
	if ( ! is_object( $transient ) || empty( $transient->response[ $base ] ) ) {
		return rest_ensure_response(
			array(
				'updated' => false,
				'reason'  => 'up_to_date',
				'version' => OGEON_CONNECTOR_VERSION,
			)
		);
	}
	if ( 'direct' !== get_filesystem_method() ) {
		return new WP_Error( 'ogeon_needs_ftp', 'WordPress needs FTP details to update plugins on this site.', array( 'status' => 409 ) );
	}

	$network = is_multisite() && is_plugin_active_for_network( $base );
	$active  = $network || is_plugin_active( $base );
	$skin    = new WP_Ajax_Upgrader_Skin();
	$result  = ( new Plugin_Upgrader( $skin ) )->upgrade( $base );

	if ( $active && file_exists( WP_PLUGIN_DIR . '/' . $base ) ) {
		ogeon_connector_switch_back_on( $base, $network );
	}
	if ( is_wp_error( $result ) || ! $result ) {
		$errors  = $skin->get_errors();
		$message = is_wp_error( $result ) ? $result->get_error_message() : ( $errors->has_errors() ? $errors->get_error_message() : 'The update did not finish.' );
		return new WP_Error( 'ogeon_update_failed', $message, array( 'status' => 502 ) );
	}
	$data = get_plugin_data( WP_PLUGIN_DIR . '/' . $base, false, false );
	return rest_ensure_response(
		array(
			'updated' => true,
			'from'    => OGEON_CONNECTOR_VERSION,
			'version' => (string) ( $data['Version'] ?? '' ),
		)
	);
}

/**
 * For hours after a release, wordpress.org's update check can still name the previous version
 * as the newest while the plugin's wordpress.org page already lists the new one. This reads that
 * page (cached for six hours, an hour after a failed call) so WordPress can still offer the update.
 * Only a newer version whose zip is on downloads.wordpress.org for this plugin counts.
 *
 * @param bool $fetch Ask wordpress.org when nothing is cached. Without it only the cache is read.
 * @return array{version:string,package:string}|null
 */
function ogeon_connector_directory_release( $fetch = true ) {
	$cached = get_site_transient( 'ogeon_connector_release' );
	if ( false === $cached ) {
		if ( ! $fetch ) {
			return null;
		}
		require_once ABSPATH . 'wp-admin/includes/plugin-install.php';
		$info = plugins_api(
			'plugin_information',
			array(
				'slug'   => 'ogeon-connector',
				'fields' => array(
					'sections' => false,
					'versions' => false,
				),
			)
		);
		$ok     = ! is_wp_error( $info ) && ! empty( $info->version ) && ! empty( $info->download_link );
		$cached = $ok ? array(
			'version' => (string) $info->version,
			'package' => (string) $info->download_link,
		) : 'none';
		set_site_transient( 'ogeon_connector_release', $cached, $ok ? 6 * HOUR_IN_SECONDS : HOUR_IN_SECONDS );
	}
	if ( ! is_array( $cached ) || empty( $cached['version'] ) || empty( $cached['package'] ) ) {
		return null;
	}
	if ( ! version_compare( $cached['version'], OGEON_CONNECTOR_VERSION, '>' ) ) {
		return null;
	}
	if ( 0 !== strpos( $cached['package'], 'https://downloads.wordpress.org/plugin/ogeon-connector.' ) ) {
		return null;
	}
	return $cached;
}

/**
 * Adds the release to WordPress's update list, the way wordpress.org's update check would.
 *
 * @param object $transient WordPress's update list.
 * @param string $base      Plugin basename.
 * @param array  $release   From ogeon_connector_directory_release().
 * @return object
 */
function ogeon_connector_add_release( $transient, $base, $release ) {
	if ( ! isset( $transient->response ) || ! is_array( $transient->response ) ) {
		$transient->response = array();
	}
	$transient->response[ $base ] = (object) array(
		'id'          => 'w.org/plugins/ogeon-connector',
		'slug'        => 'ogeon-connector',
		'plugin'      => $base,
		'new_version' => $release['version'],
		'url'         => 'https://wordpress.org/plugins/ogeon-connector/',
		'package'     => $release['package'],
	);
	if ( isset( $transient->no_update ) && is_array( $transient->no_update ) ) {
		unset( $transient->no_update[ $base ] );
	}
	return $transient;
}

/**
 * For "Update now": asks the wordpress.org page afresh and saves the update in WordPress's list.
 *
 * @param string      $base      Plugin basename.
 * @param object|bool $transient WordPress's update list.
 * @return object|bool The list, with this plugin's update when the directory has one.
 */
function ogeon_connector_offer_from_directory( $base, $transient ) {
	delete_site_transient( 'ogeon_connector_release' );
	$release = ogeon_connector_directory_release();
	if ( ! $release ) {
		return $transient;
	}
	$transient = ogeon_connector_add_release( is_object( $transient ) ? $transient : new stdClass(), $base, $release );
	set_site_transient( 'update_plugins', $transient );
	return $transient;
}

add_filter( 'site_transient_update_plugins', 'ogeon_connector_fill_update_notice' );

/**
 * Makes the Plugins screen, Dashboard → Updates and automatic updates see a new version of this
 * plugin even while wordpress.org's update check still lags. wordpress.org is asked only in the
 * admin area and in WordPress's scheduled tasks; visitors' page views only read the cache.
 *
 * @param mixed $transient WordPress's update list.
 * @return mixed
 */
function ogeon_connector_fill_update_notice( $transient ) {
	$base = ogeon_connector_basename();
	if ( ! is_object( $transient ) || ! empty( $transient->response[ $base ] ) ) {
		return $transient;
	}
	$release = ogeon_connector_directory_release( is_admin() || wp_doing_cron() );
	return $release ? ogeon_connector_add_release( $transient, $base, $release ) : $transient;
}

/**
 * Puts the plugin back in the active list.
 *
 * @param string $base    Plugin basename.
 * @param bool   $network Whether it was active for the whole network.
 */
function ogeon_connector_switch_back_on( $base, $network ) {
	if ( $network ) {
		$sitewide          = (array) get_site_option( 'active_sitewide_plugins', array() );
		$sitewide[ $base ] = time();
		update_site_option( 'active_sitewide_plugins', $sitewide );
		return;
	}
	$plugins = (array) get_option( 'active_plugins', array() );
	if ( ! in_array( $base, $plugins, true ) ) {
		$plugins[] = $base;
		sort( $plugins );
		update_option( 'active_plugins', $plugins );
	}
}

/**
 * POST /ogeon/v1/auto-update
 *
 * The same switch as "Enable auto-updates" on the Plugins screen, for this plugin only.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function ogeon_connector_rest_auto_update( $request ) {
	if ( ! ogeon_connector_auto_updates_allowed() ) {
		return new WP_Error( 'ogeon_auto_updates_off', 'Automatic plugin updates are turned off on this site.', array( 'status' => 409 ) );
	}
	$base = ogeon_connector_basename();
	$list = array_values( array_diff( (array) get_site_option( 'auto_update_plugins', array() ), array( $base ) ) );
	if ( rest_sanitize_boolean( $request['enabled'] ) ) {
		$list[] = $base;
	}
	update_site_option( 'auto_update_plugins', $list );
	return rest_ensure_response( ogeon_connector_update_status() );
}

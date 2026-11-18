<?php
/**
 * Removes the plugin's settings and caches. Posts and their ogeon article ids stay.
 *
 * @package OgeonConnector
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'ogeon_connector_key' );
delete_option( 'ogeon_connector_author' );
delete_option( 'ogeon_connector_indexnow' );
delete_option( 'ogeon_connector_indexnow_key' );
delete_option( 'ogeon_connector_last_seen' );
delete_option( 'ogeon_connector_last_post' );
delete_option( 'ogeon_connector_llms_txt' );
delete_option( 'ogeon_connector_llms_on' );
delete_option( 'ogeon_connector_llms_updated' );
// The newest version read from wordpress.org (1.9.4 and later).
delete_site_transient( 'ogeon_connector_release' );

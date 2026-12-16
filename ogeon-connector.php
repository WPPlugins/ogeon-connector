<?php
/**
 * Plugin Name:       ogeon Connector
 * Plugin URI:        https://tryogeon.com
 * Description:       Lets ogeon publish articles to this site with a connection key. Use it when your site blocks WordPress Application Passwords.
 * Version:           1.9.10
 * Requires at least: 5.9
 * Requires PHP:      7.4
 * Author:            ogeon
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       ogeon-connector
 *
 * @package OgeonConnector
 */

defined( 'ABSPATH' ) || exit;

define( 'OGEON_CONNECTOR_VERSION', '1.9.10' );
define( 'OGEON_CONNECTOR_FILE', __FILE__ );

// Options. The key is stored as-is because the settings page shows it for copying.
define( 'OGEON_CONNECTOR_KEY_OPTION', 'ogeon_connector_key' );
define( 'OGEON_CONNECTOR_AUTHOR_OPTION', 'ogeon_connector_author' );
// When ogeon last called with the right key, and the post it last published.
define( 'OGEON_CONNECTOR_SEEN_OPTION', 'ogeon_connector_last_seen' );
define( 'OGEON_CONNECTOR_LAST_POST_OPTION', 'ogeon_connector_last_post' );

// Post meta that ties a WordPress post to the ogeon article it came from.
define( 'OGEON_CONNECTOR_ARTICLE_META', '_ogeon_article_id' );
// Attachment meta: which picture ogeon stored this media file came from, so it is uploaded once.
define( 'OGEON_CONNECTOR_IMAGE_META', '_ogeon_image_key' );

require_once __DIR__ . '/includes/key.php';
require_once __DIR__ . '/includes/seo.php';
require_once __DIR__ . '/includes/rest.php';
require_once __DIR__ . '/includes/site-edit.php';
require_once __DIR__ . '/includes/updates.php';
require_once __DIR__ . '/includes/indexnow.php';
require_once __DIR__ . '/includes/llms.php';
require_once __DIR__ . '/includes/schema.php';
require_once __DIR__ . '/includes/reading-layer.php';
require_once __DIR__ . '/includes/admin.php';

register_activation_hook( __FILE__, 'ogeon_connector_activate' );

/**
 * Creates the connection key on first activation and remembers who activated
 * the plugin as the default author. Reactivating keeps both.
 */
function ogeon_connector_activate() {
	if ( '' === ogeon_connector_get_key() ) {
		ogeon_connector_generate_key();
	}
	ogeon_connector_indexnow_key();
	if ( ! get_option( OGEON_CONNECTOR_AUTHOR_OPTION ) && get_current_user_id() ) {
		update_option( OGEON_CONNECTOR_AUTHOR_OPTION, get_current_user_id(), false );
	}
}

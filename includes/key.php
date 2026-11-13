<?php
/**
 * Connection key and publishing author.
 *
 * @package OgeonConnector
 */

defined( 'ABSPATH' ) || exit;

/**
 * The current connection key, or '' if none has been made yet.
 *
 * @return string
 */
function ogeon_connector_get_key() {
	$key = get_option( OGEON_CONNECTOR_KEY_OPTION, '' );
	return is_string( $key ) ? $key : '';
}

/**
 * Makes a new random key, replacing the old one. Anything still using the old
 * key stops working.
 *
 * @return string The new key.
 */
function ogeon_connector_generate_key() {
	$key = 'ogc_' . bin2hex( random_bytes( 32 ) );
	update_option( OGEON_CONNECTOR_KEY_OPTION, $key, false );
	// ogeon hasn't used this key yet, so the status starts over.
	delete_option( OGEON_CONNECTOR_SEEN_OPTION );
	return $key;
}

/**
 * Whether the given key matches the stored one, compared in constant time.
 *
 * @param string $given Key sent by the caller.
 * @return bool
 */
function ogeon_connector_key_matches( $given ) {
	$key = ogeon_connector_get_key();
	if ( '' === $key || ! is_string( $given ) || '' === $given ) {
		return false;
	}
	return hash_equals( $key, $given );
}

/**
 * The user ogeon publishes as: the one chosen in Settings → ogeon if they can
 * still publish posts, else the first administrator.
 *
 * @return WP_User|null
 */
function ogeon_connector_author() {
	$user = get_userdata( (int) get_option( OGEON_CONNECTOR_AUTHOR_OPTION ) );
	if ( $user && user_can( $user, 'publish_posts' ) ) {
		return $user;
	}
	$admins = get_users(
		array(
			'role'    => 'administrator',
			'number'  => 1,
			'orderby' => 'ID',
		)
	);
	return $admins ? $admins[0] : null;
}

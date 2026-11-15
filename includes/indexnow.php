<?php
/**
 * IndexNow: tells Bing, Yandex and the other IndexNow search engines about an
 * article as soon as ogeon publishes or updates it. The key file IndexNow asks
 * for is answered by WordPress itself, so nothing is written to the site root.
 *
 * @package OgeonConnector
 */

defined( 'ABSPATH' ) || exit;

define( 'OGEON_CONNECTOR_INDEXNOW_OPTION', 'ogeon_connector_indexnow' );
define( 'OGEON_CONNECTOR_INDEXNOW_KEY_OPTION', 'ogeon_connector_indexnow_key' );
define( 'OGEON_CONNECTOR_INDEXNOW_ENDPOINT', 'https://api.indexnow.org/indexnow' );

add_action( 'parse_request', 'ogeon_connector_indexnow_key_file', 0 );

/**
 * Whether IndexNow is switched on (it is unless the admin turned it off).
 *
 * @return bool
 */
function ogeon_connector_indexnow_enabled() {
	return '0' !== (string) get_option( OGEON_CONNECTOR_INDEXNOW_OPTION, '1' );
}

/**
 * The IndexNow key, made on first use. It is public by design: search engines
 * read it from the key file to check that pings come from this site.
 *
 * @return string
 */
function ogeon_connector_indexnow_key() {
	$key = (string) get_option( OGEON_CONNECTOR_INDEXNOW_KEY_OPTION, '' );
	if ( ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
		$key = bin2hex( random_bytes( 16 ) );
		update_option( OGEON_CONNECTOR_INDEXNOW_KEY_OPTION, $key, false );
	}
	return $key;
}

/**
 * Where the key file is served.
 *
 * @return string
 */
function ogeon_connector_indexnow_key_url() {
	return home_url( '/' . ogeon_connector_indexnow_key() . '.txt' );
}

/**
 * Answers GET /{key}.txt with the key.
 *
 * @param WP $wp Current request.
 */
function ogeon_connector_indexnow_key_file( $wp ) {
	$key = (string) get_option( OGEON_CONNECTOR_INDEXNOW_KEY_OPTION, '' );
	if ( '' === $key || $wp->request !== $key . '.txt' ) {
		return;
	}
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'X-Robots-Tag: noindex' );
	echo esc_html( $key );
	exit;
}

/**
 * Pings IndexNow for one published post. Doesn't wait for the answer, so a
 * slow search engine never slows publishing down.
 *
 * @param int $post_id Post id.
 * @return bool Whether a ping was sent.
 */
function ogeon_connector_indexnow_ping( $post_id ) {
	$result = ogeon_connector_indexnow_send( $post_id, false );
	return $result['sent'];
}

/**
 * Sends one post to IndexNow, or says why not.
 *
 * @param int  $post_id  Post id.
 * @param bool $blocking Wait for the search engines' answer and report its status code.
 * @return array{sent:bool,reason:string|null,status:int|null}
 */
function ogeon_connector_indexnow_send( $post_id, $blocking ) {
	$result = array(
		'sent'   => false,
		'reason' => null,
		'status' => null,
	);
	if ( ! ogeon_connector_indexnow_enabled() ) {
		$result['reason'] = 'disabled';
		return $result;
	}
	if ( 'publish' !== get_post_status( $post_id ) ) {
		$result['reason'] = 'not_published';
		return $result;
	}
	// Search engines are asked not to index the site (Settings → Reading).
	if ( '0' === (string) get_option( 'blog_public' ) ) {
		$result['reason'] = 'not_public';
		return $result;
	}
	$url  = get_permalink( $post_id );
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	if ( ! $url || ! $host || ! wp_http_validate_url( $url ) ) {
		$result['reason'] = 'bad_url';
		return $result;
	}
	$response = wp_remote_post(
		OGEON_CONNECTOR_INDEXNOW_ENDPOINT,
		array(
			'blocking' => $blocking,
			'timeout'  => $blocking ? 15 : 5,
			'headers'  => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'     => wp_json_encode(
				array(
					'host'        => $host,
					'key'         => ogeon_connector_indexnow_key(),
					'keyLocation' => ogeon_connector_indexnow_key_url(),
					'urlList'     => array( $url ),
				)
			),
		)
	);
	if ( $blocking && is_wp_error( $response ) ) {
		$result['reason'] = 'no_answer';
		return $result;
	}
	$result['sent'] = true;
	if ( $blocking ) {
		$result['status'] = (int) wp_remote_retrieve_response_code( $response );
	}
	return $result;
}

<?php
/**
 * llms.txt: a short plain-text summary of the site for AI assistants
 * (https://llmstxt.org). ogeon writes it and sends it with the connection
 * key; WordPress answers /llms.txt with it, so nothing is written to the
 * site root. A real llms.txt file in the site root is served by the web
 * server before WordPress runs, so it always wins.
 *
 * @package OgeonConnector
 */

defined( 'ABSPATH' ) || exit;

define( 'OGEON_CONNECTOR_LLMS_OPTION', 'ogeon_connector_llms_txt' );
define( 'OGEON_CONNECTOR_LLMS_ON_OPTION', 'ogeon_connector_llms_on' );
define( 'OGEON_CONNECTOR_LLMS_UPDATED_OPTION', 'ogeon_connector_llms_updated' );
define( 'OGEON_CONNECTOR_LLMS_MAX_BYTES', 100000 );

add_action( 'parse_request', 'ogeon_connector_llms_serve', 0 );

/**
 * Whether serving is switched on (it is unless the admin turned it off).
 *
 * @return bool
 */
function ogeon_connector_llms_enabled() {
	return '0' !== (string) get_option( OGEON_CONNECTOR_LLMS_ON_OPTION, '1' );
}

/**
 * The stored llms.txt, or '' when ogeon hasn't sent one.
 *
 * @return string
 */
function ogeon_connector_llms_text() {
	return (string) get_option( OGEON_CONNECTOR_LLMS_OPTION, '' );
}

/**
 * Where the file is served.
 *
 * @return string
 */
function ogeon_connector_llms_url() {
	return home_url( '/llms.txt' );
}

/**
 * Whether this request is for /llms.txt at the site's home. Read from the
 * raw path so it also works with plain permalinks.
 *
 * @param WP $wp Current request.
 * @return bool
 */
function ogeon_connector_llms_requested( $wp ) {
	if ( 'llms.txt' === $wp->request ) {
		return true;
	}
	if ( empty( $_SERVER['REQUEST_URI'] ) ) {
		return false;
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared with a fixed path.
	$path = (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH );
	$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	return rtrim( $home, '/' ) . '/llms.txt' === $path;
}

/**
 * Answers GET /llms.txt with the stored text.
 *
 * @param WP $wp Current request.
 */
function ogeon_connector_llms_serve( $wp ) {
	if ( ! ogeon_connector_llms_enabled() || ! ogeon_connector_llms_requested( $wp ) ) {
		return;
	}
	$text = ogeon_connector_llms_text();
	if ( '' === $text ) {
		return;
	}
	status_header( 200 );
	header( 'Content-Type: text/plain; charset=utf-8' );
	header( 'X-Content-Type-Options: nosniff' );
	header( 'Cache-Control: public, max-age=3600' );
	$updated = (int) get_option( OGEON_CONNECTOR_LLMS_UPDATED_OPTION, 0 );
	if ( $updated ) {
		header( 'Last-Modified: ' . gmdate( 'D, d M Y H:i:s', $updated ) . ' GMT' );
	}
	if ( isset( $_SERVER['REQUEST_METHOD'] ) && 'HEAD' === sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) ) {
		exit;
	}
	// Plain text with nosniff: browsers show it as text, never as HTML.
	echo $text; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
	exit;
}

/**
 * Cleans text sent by ogeon: valid UTF-8, no HTML tags, Unix line ends.
 * Percent-encoded characters in links are kept (sanitize_textarea_field
 * would strip them and break non-ASCII URLs).
 *
 * @param string $text Raw text.
 * @return string
 */
function ogeon_connector_llms_clean( $text ) {
	$text = wp_check_invalid_utf8( (string) $text );
	$text = wp_strip_all_tags( $text );
	$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
	return trim( $text ) . "\n";
}

/**
 * POST /ogeon/v1/llms-txt
 *
 * Saves the llms.txt ogeon wrote for this site. An empty text removes it.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function ogeon_connector_rest_llms( WP_REST_Request $request ) {
	$raw = (string) $request['content'];
	if ( strlen( $raw ) > OGEON_CONNECTOR_LLMS_MAX_BYTES ) {
		return new WP_Error( 'ogeon_llms_too_big', __( 'llms.txt is too long.', 'ogeon-connector' ), array( 'status' => 400 ) );
	}
	if ( '' === trim( $raw ) ) {
		delete_option( OGEON_CONNECTOR_LLMS_OPTION );
		delete_option( OGEON_CONNECTOR_LLMS_UPDATED_OPTION );
	} else {
		update_option( OGEON_CONNECTOR_LLMS_OPTION, ogeon_connector_llms_clean( $raw ), false );
		update_option( OGEON_CONNECTOR_LLMS_UPDATED_OPTION, time(), false );
	}
	return rest_ensure_response( ogeon_connector_llms_status() );
}

/**
 * What ogeon needs to know about the file.
 *
 * @return array
 */
function ogeon_connector_llms_status() {
	$text = ogeon_connector_llms_text();
	return array(
		'url'     => ogeon_connector_llms_url(),
		'enabled' => ogeon_connector_llms_enabled(),
		'stored'  => '' !== $text,
		'bytes'   => strlen( $text ),
		// A real file in the site root is answered by the web server instead of this plugin.
		'file'    => file_exists( ABSPATH . 'llms.txt' ),
	);
}

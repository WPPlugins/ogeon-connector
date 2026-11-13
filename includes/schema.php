<?php
/**
 * FAQ schema: ogeon sends an article's FAQPage JSON-LD next to its HTML. Post
 * content is filtered with wp_kses_post(), which drops <script>, so the schema
 * is kept in post meta and printed in the page head instead.
 *
 * @package OgeonConnector
 */

defined( 'ABSPATH' ) || exit;

define( 'OGEON_CONNECTOR_FAQ_META', '_ogeon_faq_schema' );

add_action( 'wp_head', 'ogeon_connector_print_faq_schema' );

/**
 * Stores, replaces or removes the FAQ schema of a post.
 *
 * @param int        $post_id Post id.
 * @param array|null $schema  Decoded JSON-LD, or null to remove it.
 */
function ogeon_connector_save_faq_schema( $post_id, $schema ) {
	if ( ! is_array( $schema ) || 'FAQPage' !== ( $schema['@type'] ?? '' ) || empty( $schema['mainEntity'] ) ) {
		delete_post_meta( $post_id, OGEON_CONNECTOR_FAQ_META );
		return;
	}
	update_post_meta( $post_id, OGEON_CONNECTOR_FAQ_META, wp_slash( wp_json_encode( $schema ) ) );
}

/**
 * Prints the FAQ schema on the post's own page.
 */
function ogeon_connector_print_faq_schema() {
	if ( ! is_singular( 'post' ) ) {
		return;
	}
	$schema = json_decode( (string) get_post_meta( get_queried_object_id(), OGEON_CONNECTOR_FAQ_META, true ), true );
	if ( ! is_array( $schema ) ) {
		return;
	}
	// JSON_HEX_TAG turns < and > into < / >, so nothing inside can close the script tag.
	printf(
		"<script type=\"application/ld+json\">%s</script>\n",
		wp_json_encode( $schema, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with < > & hex-escaped.
	);
}

<?php
/**
 * The reading layer for Layered and Timeline articles: buttons that let a reader
 * pick the short answer, the full guide or the stage they are in.
 *
 * ogeon sends these articles as plain HTML with a `div.ogx` root. WordPress
 * removes inline <style> and <script> from post content, so the plugin loads the
 * layer's stylesheet and script from its own files, and only on a post that has
 * an ogeon reading layer. Every word of the article is in the HTML either way;
 * the script only shows, hides and highlights.
 *
 * layer/reading-layer.css and layer/reading-layer.js are copies of STYLE and
 * SCRIPT in ogeon's supabase/functions/_shared/interactive.ts. A test there
 * fails when they differ.
 *
 * @package OgeonConnector
 */

defined( 'ABSPATH' ) || exit;

add_action( 'wp_enqueue_scripts', 'ogeon_connector_enqueue_reading_layer' );

/**
 * Whether the post being viewed carries an ogeon reading layer.
 *
 * @return bool
 */
function ogeon_connector_has_reading_layer() {
	if ( ! is_singular() ) {
		return false;
	}
	$post = get_queried_object();
	if ( ! $post instanceof WP_Post ) {
		return false;
	}
	return false !== strpos( $post->post_content, 'class="ogx"' );
}

/**
 * Loads the reading layer on posts that have one.
 */
function ogeon_connector_enqueue_reading_layer() {
	if ( ! ogeon_connector_has_reading_layer() ) {
		return;
	}
	wp_enqueue_style(
		'ogeon-reading-layer',
		plugins_url( 'layer/reading-layer.css', OGEON_CONNECTOR_FILE ),
		array(),
		OGEON_CONNECTOR_VERSION
	);
	wp_enqueue_script(
		'ogeon-reading-layer',
		plugins_url( 'layer/reading-layer.js', OGEON_CONNECTOR_FILE ),
		array(),
		OGEON_CONNECTOR_VERSION,
		true
	);
}

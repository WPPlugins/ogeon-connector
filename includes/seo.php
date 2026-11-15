<?php
/**
 * The meta description and focus keyword, written where the site's SEO plugin reads them.
 *
 * Yoast SEO, Rank Math, SEOPress and The SEO Framework read post meta. All in One SEO 4 keeps its
 * fields in its own table (aioseo_posts) and ignores the old post meta, so it is written through
 * its own model. Yoast serves the page head from a cache (its "indexables"), which is rebuilt
 * after the fields change so the new description shows at once.
 *
 * @package OgeonConnector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Which SEO plugin is active, so ogeon knows where the description lands.
 *
 * @return string|null "yoast", "rankmath", "aioseo", "seopress", "tsf" or null.
 */
function ogeon_connector_seo_plugin() {
	if ( defined( 'WPSEO_VERSION' ) ) {
		return 'yoast';
	}
	if ( defined( 'RANK_MATH_VERSION' ) ) {
		return 'rankmath';
	}
	if ( defined( 'AIOSEO_VERSION' ) || function_exists( 'aioseo' ) ) {
		return 'aioseo';
	}
	if ( defined( 'SEOPRESS_VERSION' ) ) {
		return 'seopress';
	}
	if ( defined( 'THE_SEO_FRAMEWORK_VERSION' ) || function_exists( 'the_seo_framework' ) ) {
		return 'tsf';
	}
	return null;
}

/**
 * Display names, for the settings page.
 *
 * @return array<string,string>
 */
function ogeon_connector_seo_plugin_names() {
	return array(
		'yoast'    => 'Yoast SEO',
		'rankmath' => 'Rank Math',
		'aioseo'   => 'All in One SEO',
		'seopress' => 'SEOPress',
		'tsf'      => 'The SEO Framework',
	);
}

/**
 * Post meta keys for the description and the focus keyword. The SEO Framework has no focus
 * keyword in its free version, so its keyword key is null.
 *
 * @param string $seo SEO plugin.
 * @return array{0:string,1:string|null}|null
 */
function ogeon_connector_seo_meta_keys( $seo ) {
	$keys = array(
		'yoast'    => array( '_yoast_wpseo_metadesc', '_yoast_wpseo_focuskw' ),
		'rankmath' => array( 'rank_math_description', 'rank_math_focus_keyword' ),
		// All in One SEO 3 read these. Version 4 reads its table; both are written.
		'aioseo'   => array( '_aioseo_description', '_aioseo_keywords' ),
		'seopress' => array( '_seopress_titles_desc', '_seopress_analysis_target_kw' ),
		'tsf'      => array( '_genesis_description', null ),
	);
	return $keys[ $seo ] ?? null;
}

/**
 * All in One SEO 4's row for a post, or null when that plugin (or its model) isn't there.
 *
 * @param int $post_id Post id.
 * @return object|null
 */
function ogeon_connector_aioseo_row( $post_id ) {
	$class = '\AIOSEO\Plugin\Common\Models\Post';
	if ( ! class_exists( $class ) || ! method_exists( $class, 'getPost' ) ) {
		return null;
	}
	try {
		$row = $class::getPost( $post_id );
	} catch ( \Throwable $e ) {
		return null;
	}
	return is_object( $row ) ? $row : null;
}

/**
 * The focus keyphrase stored in an All in One SEO row, decoded.
 *
 * @param object $row All in One SEO row.
 * @return array
 */
function ogeon_connector_aioseo_keyphrases( $row ) {
	$raw = $row->keyphrases ?? null;
	$kp  = is_string( $raw ) ? json_decode( $raw, true ) : json_decode( (string) wp_json_encode( $raw ), true );
	if ( ! is_array( $kp ) ) {
		$kp = array();
	}
	if ( ! isset( $kp['focus'] ) || ! is_array( $kp['focus'] ) ) {
		$kp['focus'] = array(
			'keyphrase' => '',
			'score'     => 0,
			'analysis'  => new stdClass(),
		);
	}
	if ( ! isset( $kp['additional'] ) || ! is_array( $kp['additional'] ) ) {
		$kp['additional'] = array();
	}
	return $kp;
}

/**
 * The description and focus keyword the SEO plugin holds now.
 *
 * @param int $post_id Post id.
 * @return array{description:string,keyword:string}
 */
function ogeon_connector_seo_current( $post_id ) {
	$seo     = ogeon_connector_seo_plugin();
	$current = array(
		'description' => '',
		'keyword'     => '',
	);
	$keys = $seo ? ogeon_connector_seo_meta_keys( $seo ) : null;
	if ( ! $keys ) {
		return $current;
	}
	$current['description'] = (string) get_post_meta( $post_id, $keys[0], true );
	$current['keyword']     = $keys[1] ? (string) get_post_meta( $post_id, $keys[1], true ) : '';
	if ( 'aioseo' === $seo ) {
		$row = ogeon_connector_aioseo_row( $post_id );
		if ( $row ) {
			$kp                     = ogeon_connector_aioseo_keyphrases( $row );
			$current['description'] = '' !== (string) ( $row->description ?? '' ) ? (string) $row->description : $current['description'];
			$current['keyword']     = '' !== (string) ( $kp['focus']['keyphrase'] ?? '' ) ? (string) $kp['focus']['keyphrase'] : $current['keyword'];
		}
	}
	return $current;
}

/**
 * Writes the description and focus keyword for the active SEO plugin. Empty values are skipped.
 * With $only_empty, a field that already has a value is left alone: it may have been written by
 * hand in WordPress.
 *
 * @param int    $post_id     Post id.
 * @param string $description Meta description, already sanitized.
 * @param string $keyword     Focus keyword, already sanitized.
 * @param bool   $only_empty  Fill empty fields only.
 * @return string[] The fields written: "description", "keyword".
 */
function ogeon_connector_seo_save( $post_id, $description, $keyword, $only_empty ) {
	$seo  = ogeon_connector_seo_plugin();
	$keys = $seo ? ogeon_connector_seo_meta_keys( $seo ) : null;
	if ( ! $keys ) {
		return array();
	}
	$current = $only_empty ? ogeon_connector_seo_current( $post_id ) : array(
		'description' => '',
		'keyword'     => '',
	);
	$write = array();
	if ( '' !== $description && '' === $current['description'] ) {
		$write['description'] = $description;
	}
	if ( '' !== $keyword && null !== $keys[1] && '' === $current['keyword'] ) {
		$write['keyword'] = $keyword;
	}
	if ( ! $write ) {
		return array();
	}
	$write = array_map( 'ogeon_connector_meta_safe_text', $write );

	if ( isset( $write['description'] ) ) {
		update_post_meta( $post_id, $keys[0], wp_slash( $write['description'] ) );
	}
	if ( isset( $write['keyword'] ) ) {
		update_post_meta( $post_id, $keys[1], wp_slash( $write['keyword'] ) );
	}
	if ( 'aioseo' === $seo ) {
		ogeon_connector_aioseo_save( $post_id, $write );
	}
	ogeon_connector_seo_refresh( $post_id, $seo );
	return array_keys( $write );
}

/**
 * Older databases store meta as 3-byte utf8, where an emoji makes MySQL drop the whole value.
 * WordPress encodes emoji in post titles and content for such tables itself, but not in meta.
 *
 * @param string $text Text.
 * @return string
 */
function ogeon_connector_meta_safe_text( $text ) {
	global $wpdb;
	if ( 'utf8' === $wpdb->get_col_charset( $wpdb->postmeta, 'meta_value' ) ) {
		return wp_encode_emoji( $text );
	}
	return $text;
}

/**
 * Writes the fields into All in One SEO 4's own table.
 *
 * @param int                  $post_id Post id.
 * @param array<string,string> $write   "description" and/or "keyword".
 */
function ogeon_connector_aioseo_save( $post_id, $write ) {
	$row = ogeon_connector_aioseo_row( $post_id );
	if ( ! $row || ! method_exists( $row, 'save' ) ) {
		return;
	}
	try {
		$now = gmdate( 'Y-m-d H:i:s' );
		if ( empty( $row->post_id ) ) {
			$row->post_id = $post_id;
		}
		if ( empty( $row->created ) ) {
			$row->created = $now;
		}
		if ( isset( $write['description'] ) ) {
			$row->description = $write['description'];
		}
		if ( isset( $write['keyword'] ) ) {
			$kp                       = ogeon_connector_aioseo_keyphrases( $row );
			$kp['focus']['keyphrase'] = $write['keyword'];
			$row->keyphrases          = wp_json_encode( $kp );
		}
		$row->updated = $now;
		$row->save();
	} catch ( \Throwable $e ) {
		// The post meta above is still written; a newer All in One SEO may have changed its model.
		return;
	}
}

/**
 * Makes the SEO plugin pick up fields written straight into the database.
 *
 * @param int    $post_id Post id.
 * @param string $seo     SEO plugin.
 */
function ogeon_connector_seo_refresh( $post_id, $seo ) {
	clean_post_cache( $post_id );
	if ( 'yoast' !== $seo || ! function_exists( 'YoastSEO' ) ) {
		return;
	}
	try {
		$watcher = YoastSEO()->classes->get( 'Yoast\WP\SEO\Integrations\Watchers\Indexable_Post_Watcher' );
		if ( $watcher && method_exists( $watcher, 'build_indexable' ) ) {
			$watcher->build_indexable( $post_id );
		}
	} catch ( \Throwable $e ) {
		// Yoast rebuilds the indexable itself the next time the post is saved.
		return;
	}
}

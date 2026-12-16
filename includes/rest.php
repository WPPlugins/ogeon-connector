<?php
/**
 * REST routes under ogeon/v1, authenticated with the connection key.
 *
 * GET  /ogeon/v1/verify   Checks the key and describes the site.
 * POST /ogeon/v1/publish  Creates or updates the post for one ogeon article.
 * POST /ogeon/v1/llms-txt Saves the llms.txt ogeon wrote, served at /llms.txt.
 * POST /ogeon/v1/seo      Saves the description and focus keyword in the SEO plugin.
 * POST /ogeon/v1/indexnow Sends one post to IndexNow now and reports the answer.
 * POST /ogeon/v1/homepage-description and /replace-email are in site-edit.php.
 * POST /ogeon/v1/update and /auto-update are in updates.php.
 * GET  /ogeon/v1/connection-key  The key itself, for a signed-in administrator only.
 *
 * @package OgeonConnector
 */

defined( 'ABSPATH' ) || exit;

define( 'OGEON_CONNECTOR_NAMESPACE', 'ogeon/v1' );

add_action( 'rest_api_init', 'ogeon_connector_register_routes' );
add_filter( 'rest_authentication_errors', 'ogeon_connector_allow_own_routes', PHP_INT_MAX );

/**
 * Registers the plugin's routes.
 */
function ogeon_connector_register_routes() {
	register_rest_route(
		OGEON_CONNECTOR_NAMESPACE,
		'/verify',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'ogeon_connector_rest_verify',
			'permission_callback' => 'ogeon_connector_rest_permission',
		)
	);
	register_rest_route(
		OGEON_CONNECTOR_NAMESPACE,
		'/llms-txt',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => 'ogeon_connector_rest_llms',
			'permission_callback' => 'ogeon_connector_rest_permission',
			'args'                => array(
				'content' => array(
					'type'     => 'string',
					'required' => true,
				),
			),
		)
	);
	register_rest_route(
		OGEON_CONNECTOR_NAMESPACE,
		'/publish',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => 'ogeon_connector_rest_publish',
			'permission_callback' => 'ogeon_connector_rest_permission',
			'args'                => array(
				'ogeon_id'               => array(
					'type'     => 'string',
					'required' => true,
					'pattern'  => '^[A-Za-z0-9_-]{1,64}$',
				),
				'post_id'                => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'title'                  => array(
					'type'     => 'string',
					'required' => true,
				),
				'content'                => array(
					'type'     => 'string',
					'required' => true,
				),
				'excerpt'                => array( 'type' => 'string' ),
				'slug'                   => array( 'type' => 'string' ),
				'status'                 => array(
					'type'    => 'string',
					'enum'    => array( 'publish', 'draft' ),
					'default' => 'publish',
				),
				'date'                   => array(
					'type'   => 'string',
					'format' => 'date-time',
				),
				'featured_image_url'     => array(
					'type'   => 'string',
					'format' => 'uri',
				),
				'featured_image_alt'     => array( 'type' => 'string' ),
				'replace_featured_image' => array( 'type' => 'boolean' ),
				'keep_draft'             => array( 'type' => 'boolean' ),
				'inline_cover'           => array( 'type' => 'boolean' ),
				'images'                 => array(
					'type'  => 'array',
					'items' => array(
						'type'   => 'string',
						'format' => 'uri',
					),
				),
				'meta_description'       => array( 'type' => 'string' ),
				'focus_keyword'          => array( 'type' => 'string' ),
				'category'               => array( 'type' => array( 'integer', 'string' ) ),
				'faq_schema'             => array( 'type' => array( 'object', 'null' ) ),
			),
		)
	);
	// ogeon already holds an Application Password for a site that switches to this plugin. With it,
	// ogeon reads the key here instead of the person copying it from Settings → ogeon. The key
	// itself never opens this route: only a WordPress administrator does.
	register_rest_route(
		OGEON_CONNECTOR_NAMESPACE,
		'/connection-key',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'ogeon_connector_rest_connection_key',
			'permission_callback' => static function () {
				return current_user_can( 'manage_options' );
			},
		)
	);
	register_rest_route(
		OGEON_CONNECTOR_NAMESPACE,
		'/indexnow',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => 'ogeon_connector_rest_indexnow',
			'permission_callback' => 'ogeon_connector_rest_permission',
			'args'                => array(
				'ogeon_id' => array(
					'type'     => 'string',
					'required' => true,
				),
				'post_id'  => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
			),
		)
	);
	register_rest_route(
		OGEON_CONNECTOR_NAMESPACE,
		'/seo',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => 'ogeon_connector_rest_seo',
			'permission_callback' => 'ogeon_connector_rest_permission',
			'args'                => array(
				'ogeon_id'         => array(
					'type'     => 'string',
					'required' => true,
				),
				'post_id'          => array(
					'type'    => 'integer',
					'minimum' => 1,
				),
				'meta_description' => array( 'type' => 'string' ),
				'focus_keyword'    => array( 'type' => 'string' ),
			),
		)
	);
}

/**
 * Whether the current request is for one of this plugin's routes, with
 * pretty permalinks (/wp-json/ogeon/v1/...) or without (?rest_route=/ogeon/v1/...).
 *
 * Runs before WordPress has matched a route, so it reads the raw request.
 *
 * @return bool
 */
function ogeon_connector_is_own_request() {
	$own = '#^/?' . preg_quote( OGEON_CONNECTOR_NAMESPACE, '#' ) . '(/|$)#';

	// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- routing only, no data is read.
	if ( isset( $_GET['rest_route'] ) && is_string( $_GET['rest_route'] ) ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		return (bool) preg_match( $own, wp_unslash( $_GET['rest_route'] ) );
	}

	if ( empty( $_SERVER['REQUEST_URI'] ) ) {
		return false;
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only matched against a pattern.
	$path   = (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH );
	$prefix = '/' . trim( rest_get_url_prefix(), '/' ) . '/';
	$at     = strpos( $path, $prefix );
	if ( false === $at ) {
		return false;
	}
	return (bool) preg_match( $own, substr( $path, $at + strlen( $prefix ) ) );
}

/**
 * Some security plugins switch the whole REST API off for anyone not logged
 * in by returning an error from this filter. ogeon is never logged in; it
 * proves itself with the connection key instead. So such a blanket error is
 * dropped only when both hold: the request is for this plugin's own routes,
 * and it carries the right key. Every other request keeps whatever the site
 * decided, and the routes check the key again themselves.
 *
 * @param WP_Error|null|true $result Result from earlier authentication filters.
 * @return WP_Error|null|true
 */
function ogeon_connector_allow_own_routes( $result ) {
	if ( ! is_wp_error( $result ) || ! ogeon_connector_is_own_request() ) {
		return $result;
	}
	$key = ogeon_connector_header_key();
	if ( '' !== $key && ogeon_connector_key_matches( $key ) ) {
		return null;
	}
	return $result;
}

/**
 * The key from the raw request headers, for use before WordPress has built
 * the REST request.
 *
 * @return string
 */
function ogeon_connector_header_key() {
	$auth = '';
	if ( isset( $_SERVER['HTTP_AUTHORIZATION'] ) ) {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared with hash_equals only.
		$auth = (string) wp_unslash( $_SERVER['HTTP_AUTHORIZATION'] );
	}
	$auth = ogeon_connector_fallback_auth( $auth );
	if ( preg_match( '/^\s*Bearer\s+(\S+)\s*$/i', $auth, $m ) ) {
		return $m[1];
	}
	// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared with hash_equals only.
	return isset( $_SERVER['HTTP_X_OGEON_KEY'] ) ? trim( (string) wp_unslash( $_SERVER['HTTP_X_OGEON_KEY'] ) ) : '';
}

/**
 * The Authorization header from where some servers move it, when the usual
 * place is empty.
 *
 * @param string $auth Authorization header found so far.
 * @return string
 */
function ogeon_connector_fallback_auth( $auth ) {
	if ( '' === $auth && isset( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ) ) {
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- compared with hash_equals only.
		$auth = (string) wp_unslash( $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] );
	}
	if ( '' === $auth && function_exists( 'getallheaders' ) ) {
		// Apache with mod_php keeps the header out of $_SERVER unless the site's .htaccess passes it on.
		foreach ( (array) getallheaders() as $name => $value ) {
			if ( 'authorization' === strtolower( (string) $name ) ) {
				$auth = (string) $value;
				break;
			}
		}
	}
	return $auth;
}

/**
 * The key sent with the request: "Authorization: Bearer <key>", or the
 * X-Ogeon-Key header for hosts that strip the Authorization header.
 *
 * @param WP_REST_Request $request Request.
 * @return string
 */
function ogeon_connector_request_key( WP_REST_Request $request ) {
	$auth = ogeon_connector_fallback_auth( (string) $request->get_header( 'authorization' ) );
	if ( preg_match( '/^\s*Bearer\s+(\S+)\s*$/i', $auth, $m ) ) {
		return $m[1];
	}
	return trim( (string) $request->get_header( 'x_ogeon_key' ) );
}

/**
 * Permission check shared by every route.
 *
 * @param WP_REST_Request $request Request.
 * @return true|WP_Error
 */
function ogeon_connector_rest_permission( WP_REST_Request $request ) {
	$given = ogeon_connector_request_key( $request );
	if ( '' === $given ) {
		return new WP_Error( 'ogeon_no_key', __( 'Connection key missing.', 'ogeon-connector' ), array( 'status' => 401 ) );
	}
	if ( ! ogeon_connector_key_matches( $given ) ) {
		return new WP_Error( 'ogeon_bad_key', __( 'Connection key does not match. Copy it again from Settings → ogeon.', 'ogeon-connector' ), array( 'status' => 401 ) );
	}
	// For the status on Settings → ogeon; written at most once a minute.
	if ( time() - (int) get_option( OGEON_CONNECTOR_SEEN_OPTION, 0 ) > MINUTE_IN_SECONDS ) {
		update_option( OGEON_CONNECTOR_SEEN_OPTION, time(), false );
	}
	return true;
}

/**
 * GET /ogeon/v1/connection-key
 *
 * @return WP_REST_Response
 */
function ogeon_connector_rest_connection_key() {
	$key = ogeon_connector_get_key();
	if ( '' === $key ) {
		$key = ogeon_connector_generate_key();
	}
	$response = new WP_REST_Response(
		array(
			'key'            => $key,
			'plugin_version' => OGEON_CONNECTOR_VERSION,
		)
	);
	$response->header( 'Cache-Control', 'no-store' );
	return $response;
}

/**
 * GET /ogeon/v1/verify
 *
 * @return WP_REST_Response
 */
function ogeon_connector_rest_verify() {
	$author     = ogeon_connector_author();
	$categories = get_terms(
		array(
			'taxonomy'   => 'category',
			'hide_empty' => false,
			'number'     => 300,
		)
	);
	return rest_ensure_response(
		array(
			'ok'               => true,
			'plugin_version'   => OGEON_CONNECTOR_VERSION,
			'wp_version'       => get_bloginfo( 'version' ),
			'site_name'        => get_bloginfo( 'name' ),
			'site_url'         => home_url( '/' ),
			'author'           => $author ? array(
				'id'   => $author->ID,
				'name' => $author->display_name,
			) : null,
			'seo_plugin'       => ogeon_connector_seo_plugin(),
			'indexnow'         => ogeon_connector_indexnow_enabled(),
			'llms_txt'         => ogeon_connector_llms_status(),
			// 1.9.0: automatic updates, a newer version WordPress knows about, and whether ogeon can install it.
			'updates'          => ogeon_connector_update_status(),
			// ogeon picks one of these for each new article (or the one set in ogeon).
			'categories'       => is_wp_error( $categories ) ? array() : array_map(
				static function ( $t ) {
					return array(
						'id'          => $t->term_id,
						'name'        => $t->name,
						'slug'        => $t->slug,
						'description' => $t->description,
						'parent'      => $t->parent,
						'count'       => $t->count,
					);
				},
				$categories
			),
			'default_category' => (int) get_option( 'default_category' ),
		)
	);
}

/**
 * The post already made for this ogeon article, if any. Trashed posts don't
 * count, so publishing again after trashing makes a new post.
 *
 * @param string $ogeon_id ogeon article id.
 * @return int Post id or 0.
 */
function ogeon_connector_find_post( $ogeon_id ) {
	$ids = get_posts(
		array(
			'post_type'        => 'post',
			'post_status'      => array( 'publish', 'draft', 'pending', 'future', 'private' ),
			'meta_key'         => OGEON_CONNECTOR_ARTICLE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			'meta_value'       => $ogeon_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			'fields'           => 'ids',
			'numberposts'      => 1,
		)
	);
	return $ids ? (int) $ids[0] : 0;
}

/**
 * The post for this ogeon article. A post ogeon published before the site switched to this
 * plugin (through an Application Password) has no article id yet; ogeon sends its post id,
 * and the post is claimed for the article if no other ogeon article owns it.
 *
 * @param string $ogeon_id ogeon article id.
 * @param int    $post_id  The post id ogeon has on record, 0 if none.
 * @return int Post id or 0.
 */
function ogeon_connector_resolve_post( $ogeon_id, $post_id ) {
	$found = ogeon_connector_find_post( $ogeon_id );
	if ( $found || $post_id < 1 ) {
		return $found;
	}
	$post = get_post( $post_id );
	if ( ! $post || 'post' !== $post->post_type ) {
		return 0;
	}
	if ( ! in_array( $post->post_status, array( 'publish', 'draft', 'pending', 'future', 'private' ), true ) ) {
		return 0;
	}
	if ( '' !== (string) get_post_meta( $post->ID, OGEON_CONNECTOR_ARTICLE_META, true ) ) {
		return 0;
	}
	update_post_meta( $post->ID, OGEON_CONNECTOR_ARTICLE_META, $ogeon_id );
	return (int) $post->ID;
}

/**
 * Whether another post (not $except) already uses this slug. When post addresses are just the
 * slug (/%postname%/), a page with the slug counts too: WordPress would answer that address with
 * the page and the post could never be reached.
 *
 * @param string $slug   Slug.
 * @param int    $except Post id to ignore.
 * @return bool
 */
function ogeon_connector_slug_taken( $slug, $except ) {
	if ( '' === $slug ) {
		return false;
	}
	$types = array( 'post' );
	if ( 0 === strpos( '/' . ltrim( (string) get_option( 'permalink_structure' ), '/' ), '/%postname%' ) ) {
		$types[] = 'page';
	}
	$ids = get_posts(
		array(
			'name'        => $slug,
			'post_type'   => $types,
			'post_status' => array( 'publish', 'future', 'private' ),
			'fields'      => 'ids',
			'numberposts' => 2,
		)
	);
	return (bool) array_diff( array_map( 'intval', $ids ), array( (int) $except ) );
}

/**
 * Category id from an id or a name. A name that doesn't exist yet is created.
 *
 * @param int|string $category Id or name.
 * @return int 0 when none.
 */
function ogeon_connector_category_id( $category ) {
	if ( is_int( $category ) || ( is_string( $category ) && ctype_digit( $category ) ) ) {
		$term = get_term( (int) $category, 'category' );
		return ( $term && ! is_wp_error( $term ) ) ? (int) $term->term_id : 0;
	}
	$name = sanitize_text_field( (string) $category );
	if ( '' === $name ) {
		return 0;
	}
	$term = get_term_by( 'name', $name, 'category' );
	if ( $term ) {
		return (int) $term->term_id;
	}
	$made = wp_insert_term( $name, 'category' );
	return is_wp_error( $made ) ? 0 : (int) $made['term_id'];
}

/**
 * POST /ogeon/v1/seo
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function ogeon_connector_rest_seo( $request ) {
	$post_id = ogeon_connector_resolve_post( (string) $request['ogeon_id'], (int) ( $request['post_id'] ?? 0 ) );
	if ( ! $post_id && (int) ( $request['post_id'] ?? 0 ) > 0 ) {
		// This version looked the post id up too: the post is deleted, trashed or another article's.
		return new WP_Error( 'ogeon_post_gone', 'That post is no longer on the site.', array( 'status' => 404 ) );
	}
	if ( ! $post_id ) {
		return new WP_Error( 'ogeon_post_not_found', 'No post for this article.', array( 'status' => 404 ) );
	}
	$saved = ogeon_connector_seo_save(
		$post_id,
		sanitize_textarea_field( (string) ( $request['meta_description'] ?? '' ) ),
		sanitize_text_field( (string) ( $request['focus_keyword'] ?? '' ) ),
		false
	);
	return rest_ensure_response(
		array(
			'seo_plugin' => ogeon_connector_seo_plugin(),
			'saved'      => $saved,
		)
	);
}

/**
 * POST /ogeon/v1/indexnow
 *
 * Sends the article's post to IndexNow and waits for the answer, for "Ask search engines again"
 * in ogeon. The key and its address are public by design; ogeon reads the key file from outside
 * to see whether search engines can.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function ogeon_connector_rest_indexnow( $request ) {
	$post_id = ogeon_connector_resolve_post( (string) $request['ogeon_id'], (int) ( $request['post_id'] ?? 0 ) );
	if ( ! $post_id ) {
		return new WP_Error( 'ogeon_post_not_found', 'No post for this article.', array( 'status' => 404 ) );
	}
	$result = ogeon_connector_indexnow_send( $post_id, true );
	return rest_ensure_response(
		array_merge(
			$result,
			array(
				'url'     => get_permalink( $post_id ),
				'key'     => ogeon_connector_indexnow_key(),
				'key_url' => ogeon_connector_indexnow_key_url(),
			)
		)
	);
}

/**
 * The cover figure ogeon puts at the top of a post's text.
 *
 * @param string $content Post content.
 * @return string The figure, or '' when there is none.
 */
function ogeon_connector_find_cover( $content ) {
	if ( preg_match( '/<figure\b[^>]*\bclass\s*=\s*["\'][^"\']*\bogeon-cover\b[^"\']*["\'][^>]*>.*?<\/figure>\s*/is', $content, $m ) ) {
		return $m[0];
	}
	return '';
}

/**
 * Puts the cover at the top of the post's text, built from its featured image: the file in the
 * media library with its size and wp-image-N, so WordPress adds srcset. Without a featured image
 * the text is left as ogeon sent it.
 *
 * @param int    $post_id Post id.
 * @param string $alt     Alt text to use when the image has none.
 */
function ogeon_connector_put_cover( $post_id, $alt ) {
	$thumb = (int) get_post_thumbnail_id( $post_id );
	$src   = $thumb ? wp_get_attachment_image_src( $thumb, 'full' ) : false;
	if ( ! $src ) {
		return;
	}
	$image_alt = (string) get_post_meta( $thumb, '_wp_attachment_image_alt', true );
	$size      = $src[1] && $src[2] ? sprintf( ' width="%d" height="%d"', (int) $src[1], (int) $src[2] ) : '';
	$figure    = sprintf(
		'<figure class="wp-block-image size-large ogeon-cover"><img src="%s" alt="%s"%s class="wp-image-%d" style="max-width:100%%;height:auto" fetchpriority="high"/></figure>' . "\n",
		esc_url( $src[0] ),
		esc_attr( '' !== $image_alt ? $image_alt : $alt ),
		$size,
		$thumb
	);
	$content = (string) get_post_field( 'post_content', $post_id );
	$old     = ogeon_connector_find_cover( $content );
	$body    = '' !== $old ? str_replace( $old, '', $content ) : $content;
	$updated = $figure . ltrim( $body );
	if ( $updated !== $content ) {
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $post_id,
					'post_content' => $updated,
				)
			)
		);
	}
}

/**
 * The media library file for one picture ogeon stored (the info card): the one an earlier call
 * already uploaded for the same address, or a new upload.
 *
 * @param int    $post_id Post id.
 * @param string $url     Picture address, as ogeon sent it.
 * @param string $alt     Alt text.
 * @return int|WP_Error Attachment id.
 */
function ogeon_connector_image_attachment( $post_id, $url, $alt ) {
	$key   = md5( $url );
	$found = get_posts(
		array(
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one indexed key, once per picture.
			'meta_query'     => array(
				array(
					'key'   => OGEON_CONNECTOR_IMAGE_META,
					'value' => $key,
				),
			),
		)
	);
	if ( $found ) {
		return (int) $found[0];
	}
	if ( ! wp_http_validate_url( $url ) ) {
		return new WP_Error( 'ogeon_bad_image_url', __( 'Image URL is not allowed.', 'ogeon-connector' ) );
	}
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';
	$tmp = download_url( $url, 60 );
	if ( is_wp_error( $tmp ) ) {
		return $tmp;
	}
	$ext = ogeon_connector_image_ext( $tmp );
	if ( ! $ext ) {
		wp_delete_file( $tmp );
		return new WP_Error( 'ogeon_not_an_image', __( 'The image is not a JPEG, PNG, GIF or WebP file.', 'ogeon-connector' ) );
	}
	$name = sanitize_file_name( get_post_field( 'post_name', $post_id ) );
	$file = array(
		'name'     => ( '' !== $name ? $name : 'ogeon-image' ) . '-card.' . $ext,
		'tmp_name' => $tmp,
	);
	$attachment_id = media_handle_sideload( $file, $post_id, $alt, array( 'post_author' => (int) get_post_field( 'post_author', $post_id ) ) );
	if ( is_wp_error( $attachment_id ) ) {
		wp_delete_file( $tmp );
		return $attachment_id;
	}
	if ( '' !== $alt ) {
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
	}
	update_post_meta( $attachment_id, OGEON_CONNECTOR_IMAGE_META, $key );
	return (int) $attachment_id;
}

/**
 * Moves the pictures ogeon stored (listed in `images`) into the media library and points the
 * post's text at them, with their size and wp-image-N so WordPress adds the smaller sizes. A
 * picture alone in a paragraph becomes an image block. One that can't be downloaded stays as it was.
 *
 * @param int      $post_id Post id.
 * @param string[] $urls    Picture addresses ogeon sent.
 * @return string[] Why a picture could not be moved, one line each.
 */
function ogeon_connector_move_images( $post_id, $urls ) {
	$urls = array_values( array_unique( array_filter( array_map( 'strval', (array) $urls ) ) ) );
	if ( ! $urls ) {
		return array();
	}
	$content = (string) get_post_field( 'post_content', $post_id );
	$errors  = array();
	$moved   = array();
	foreach ( array_slice( $urls, 0, 10 ) as $url ) {
		$alt = '';
		$tag = ogeon_connector_find_img( $content, $url );
		if ( '' === $tag ) {
			continue;
		}
		if ( preg_match( '/\salt\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $tag, $m ) ) {
			$alt = sanitize_text_field( html_entity_decode( isset( $m[3] ) ? $m[3] : $m[2], ENT_QUOTES ) );
		}
		$id = ogeon_connector_image_attachment( $post_id, $url, $alt );
		if ( is_wp_error( $id ) ) {
			$errors[] = $id->get_error_message();
			continue;
		}
		$src = wp_get_attachment_image_src( $id, 'full' );
		if ( ! $src ) {
			continue;
		}
		$size          = $src[1] && $src[2] ? sprintf( ' width="%d" height="%d"', (int) $src[1], (int) $src[2] ) : '';
		$moved[ $url ] = sprintf(
			'<img src="%s" alt="%s"%s class="wp-image-%d" style="max-width:100%%;height:auto"/>',
			esc_url( $src[0] ),
			esc_attr( $alt ),
			$size,
			$id
		);
	}
	if ( ! $moved ) {
		return $errors;
	}
	$swap    = function ( $tag ) use ( $moved ) {
		$src = preg_match( '/\ssrc\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $tag, $m ) ? html_entity_decode( isset( $m[3] ) ? $m[3] : $m[2], ENT_QUOTES ) : '';
		return isset( $moved[ $src ] ) ? $moved[ $src ] : null;
	};
	$updated = preg_replace_callback(
		'/<p>\s*(<img\b[^>]*>)\s*<\/p>/i',
		function ( $m ) use ( $swap ) {
			$img = $swap( $m[1] );
			return null === $img ? $m[0] : '<figure class="wp-block-image size-large">' . $img . '</figure>';
		},
		$content
	);
	$updated = preg_replace_callback(
		'/<img\b[^>]*>/i',
		function ( $m ) use ( $swap ) {
			$img = $swap( $m[0] );
			return null === $img ? $m[0] : $img;
		},
		(string) $updated
	);
	if ( is_string( $updated ) && $updated !== $content ) {
		wp_update_post(
			wp_slash(
				array(
					'ID'           => $post_id,
					'post_content' => $updated,
				)
			)
		);
	}
	return $errors;
}

/**
 * The first <img> in the text whose address is the given one.
 *
 * @param string $content Post content.
 * @param string $url     Picture address.
 * @return string The tag, or ''.
 */
function ogeon_connector_find_img( $content, $url ) {
	if ( ! preg_match_all( '/<img\b[^>]*>/i', $content, $all ) ) {
		return '';
	}
	foreach ( $all[0] as $tag ) {
		if ( preg_match( '/\ssrc\s*=\s*("([^"]*)"|\'([^\']*)\')/i', $tag, $m ) && html_entity_decode( isset( $m[3] ) ? $m[3] : $m[2], ENT_QUOTES ) === $url ) {
			return $tag;
		}
	}
	return '';
}

/**
 * The image type of a downloaded file, read from its first bytes.
 *
 * @param string $path File path.
 * @return string Extension, or '' if it isn't an image WordPress accepts.
 */
function ogeon_connector_image_ext( $path ) {
	// Magic bytes, so it works on hosts without the fileinfo or exif extensions.
	$head = (string) file_get_contents( $path, false, null, 0, 12 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local temp file.
	if ( 0 === strpos( $head, "\xFF\xD8\xFF" ) ) {
		return 'jpg';
	}
	if ( 0 === strpos( $head, "\x89PNG" ) ) {
		return 'png';
	}
	if ( 0 === strpos( $head, 'GIF8' ) ) {
		return 'gif';
	}
	if ( 0 === strpos( $head, 'RIFF' ) && 'WEBP' === substr( $head, 8, 4 ) ) {
		return 'webp';
	}
	return '';
}

/**
 * Downloads an image into the media library and makes it the post's
 * featured image.
 *
 * @param int    $post_id Post id.
 * @param string $url     Image URL.
 * @param string $alt     Alt text.
 * @return true|WP_Error
 */
function ogeon_connector_set_featured_image( $post_id, $url, $alt ) {
	if ( ! wp_http_validate_url( $url ) ) {
		return new WP_Error( 'ogeon_bad_image_url', __( 'Featured image URL is not allowed.', 'ogeon-connector' ) );
	}
	require_once ABSPATH . 'wp-admin/includes/media.php';
	require_once ABSPATH . 'wp-admin/includes/file.php';
	require_once ABSPATH . 'wp-admin/includes/image.php';

	// Not media_sideload_image(): it refuses URLs that don't end in .jpg/.png/...,
	// so the file name comes from the downloaded bytes instead.
	$tmp = download_url( $url, 60 );
	if ( is_wp_error( $tmp ) ) {
		return $tmp;
	}
	$ext = ogeon_connector_image_ext( $tmp );
	if ( ! $ext ) {
		wp_delete_file( $tmp );
		return new WP_Error( 'ogeon_not_an_image', __( 'The featured image is not a JPEG, PNG, GIF or WebP file.', 'ogeon-connector' ) );
	}
	$name = sanitize_file_name( get_post_field( 'post_name', $post_id ) );
	$file = array(
		'name'     => ( '' !== $name ? $name : 'ogeon-image' ) . '.' . $ext,
		'tmp_name' => $tmp,
	);
	$attachment_id = media_handle_sideload( $file, $post_id, $alt, array( 'post_author' => (int) get_post_field( 'post_author', $post_id ) ) );
	if ( is_wp_error( $attachment_id ) ) {
		wp_delete_file( $tmp );
		return $attachment_id;
	}
	if ( '' !== $alt ) {
		update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
	}
	set_post_thumbnail( $post_id, $attachment_id );
	return true;
}

/**
 * POST /ogeon/v1/publish
 *
 * Idempotent on ogeon_id: the first call creates a post, later calls update
 * it. If another post already has the slug, the article is saved as a draft
 * so nothing goes live next to it until someone has a look.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function ogeon_connector_rest_publish( WP_REST_Request $request ) {
	$author = ogeon_connector_author();
	if ( ! $author ) {
		return new WP_Error( 'ogeon_no_author', __( 'No user can publish posts. Choose an author in Settings → ogeon.', 'ogeon-connector' ), array( 'status' => 500 ) );
	}
	ogeon_connector_prepare_long_request();

	$ogeon_id = (string) $request['ogeon_id'];
	$lock     = ogeon_connector_lock( $ogeon_id );
	if ( false === $lock ) {
		return new WP_Error( 'ogeon_busy', __( 'This article is already being published. Try again in a minute.', 'ogeon-connector' ), array( 'status' => 409 ) );
	}
	try {
		return ogeon_connector_publish_locked( $request, $author, $ogeon_id );
	} finally {
		ogeon_connector_unlock( $lock );
	}
}

/**
 * Slow hosts: lets the request run its course even if ogeon stops waiting, so a retry finds the
 * post finished instead of half made, and gives a long article with a large cover time to finish.
 */
function ogeon_connector_prepare_long_request() {
	ignore_user_abort( true );
	$disabled = array_map( 'trim', explode( ',', (string) ini_get( 'disable_functions' ) ) );
	if ( function_exists( 'set_time_limit' ) && ! in_array( 'set_time_limit', $disabled, true ) ) {
		// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged, WordPress.PHP.NoSilencedErrors.Discouraged -- a long article with a large cover needs time on slow hosts, and some hosts warn even when the function exists.
		@set_time_limit( 300 );
	}
	wp_raise_memory_limit( 'admin' );
}

/**
 * Takes the database lock for one ogeon article, so two calls for the same article (a retry while
 * the first call is still running on a slow host) never make two posts. The second call waits for
 * the first to finish and then updates the post it made. The lock is MySQL's own: it goes away
 * with the connection, so a request that dies can't leave it stuck.
 *
 * @param string $ogeon_id ogeon article id.
 * @return string|null|false Lock name; null when the database has no real named locks (carry on
 *                           without, as on WordPress with SQLite); false when another call held it
 *                           for the whole wait.
 */
function ogeon_connector_lock( $ogeon_id ) {
	global $wpdb;
	$name = 'ogeon_' . md5( $wpdb->prefix . $ogeon_id );
	$wait  = 45;
	$start = microtime( true );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a lock, not data.
	$got = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, $wait ) );
	if ( '1' === (string) $got ) {
		return $name;
	}
	// MySQL says 0 only after waiting the whole time for another call. A no that comes back at once
	// means the database has no real named locks (WordPress on SQLite answers 0 straight away), so
	// publishing carries on without one instead of refusing every article.
	if ( null === $got || microtime( true ) - $start < $wait - 5 ) {
		return null;
	}
	return false;
}

/**
 * Releases the lock from ogeon_connector_lock().
 *
 * @param string|null $name Lock name, or null when none was taken.
 */
function ogeon_connector_unlock( $name ) {
	global $wpdb;
	if ( is_string( $name ) ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a lock, not data.
		$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
	}
}

/**
 * The body of /publish, run while the article's lock is held.
 *
 * @param WP_REST_Request $request  Request.
 * @param WP_User         $author   Publishing user.
 * @param string          $ogeon_id ogeon article id.
 * @return WP_REST_Response|WP_Error
 */
function ogeon_connector_publish_locked( WP_REST_Request $request, $author, $ogeon_id ) {
	// Looked up under the lock, so a retry sees the post an earlier call just made.
	$post_id = ogeon_connector_resolve_post( $ogeon_id, (int) ( $request['post_id'] ?? 0 ) );
	$slug     = sanitize_title( (string) ( $request['slug'] ?? '' ) );
	$status   = 'draft' === $request['status'] ? 'draft' : 'publish';

	// A post ogeon published that is off the site now was taken off by hand: an update leaves it off.
	if ( $post_id && ! empty( $request['keep_draft'] ) ) {
		$current_status = get_post_status( $post_id );
		if ( in_array( $current_status, array( 'draft', 'pending', 'private', 'future' ), true ) ) {
			$status = $current_status;
		}
	}
	$had_cover = $post_id && '' !== ogeon_connector_find_cover( (string) get_post_field( 'post_content', $post_id ) );

	$slug_conflict = ogeon_connector_slug_taken( $slug, $post_id );
	if ( $slug_conflict && $post_id ) {
		// The post is already on the site: keep its address and its status.
		$slug = '';
	} elseif ( $slug_conflict ) {
		$status = 'draft';
	}

	$description = sanitize_textarea_field( (string) ( $request['meta_description'] ?? '' ) );
	$keyword     = sanitize_text_field( (string) ( $request['focus_keyword'] ?? '' ) );
	$excerpt     = sanitize_textarea_field( (string) ( $request['excerpt'] ?? '' ) );

	$raw     = (string) $request['content'];
	$content = wp_kses_post( $raw );
	if ( '' === trim( $content ) && '' !== trim( $raw ) ) {
		// On some hosts the HTML filter gives up on a very long article (PCRE limits) and returns
		// nothing. Never save an empty post over the article.
		return new WP_Error( 'ogeon_content_rejected', __( 'WordPress could not process the article text. It may be too long for this server.', 'ogeon-connector' ), array( 'status' => 422 ) );
	}

	$postarr = array(
		'post_type'    => 'post',
		'post_title'   => sanitize_text_field( (string) $request['title'] ),
		'post_content' => $content,
		'post_excerpt' => $excerpt,
		'post_status'  => $status,
		'post_author'  => $author->ID,
		'meta_input'   => array( OGEON_CONNECTOR_ARTICLE_META => $ogeon_id ),
	);
	if ( '' !== $slug ) {
		$postarr['post_name'] = $slug;
	}
	if ( null !== $request['category'] && '' !== $request['category'] ) {
		$category = ogeon_connector_category_id( $request['category'] );
		if ( $category ) {
			$postarr['post_category'] = array( $category );
		}
	}
	if ( ! $post_id && ! empty( $request['date'] ) ) {
		$time = strtotime( (string) $request['date'] );
		if ( $time ) {
			$postarr['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', $time );
			$postarr['post_date']     = get_date_from_gmt( $postarr['post_date_gmt'] );
		}
	}

	// An update that changes only pictures, the cover or the card keeps the post's modified date:
	// that date is the "last updated" readers and search engines see.
	$keep_modified = $post_id && ogeon_connector_same_article( $post_id, $postarr['post_title'], $content, $status );
	if ( $keep_modified ) {
		ogeon_connector_keep_modified_start( $post_id );
	}
	try {
		return ogeon_connector_publish_save( $request, $postarr, $post_id, $had_cover, $slug_conflict, $description, $excerpt, $keyword, $keep_modified );
	} finally {
		if ( $keep_modified ) {
			ogeon_connector_keep_modified_stop();
		}
	}
}

/**
 * Saves the post and everything that follows it (SEO fields, FAQ schema, cover, pictures).
 *
 * @param WP_REST_Request $request       Request.
 * @param array           $postarr       Post fields for wp_insert_post / wp_update_post.
 * @param int             $post_id       Existing post id, or 0.
 * @param bool            $had_cover     Whether the post's text had ogeon's cover figure.
 * @param bool            $slug_conflict Whether another post has the slug.
 * @param string          $description   Meta description.
 * @param string          $excerpt       Excerpt.
 * @param string          $keyword       Focus keyword.
 * @param bool            $keep_modified Whether the modified date was kept.
 * @return WP_REST_Response|WP_Error
 */
function ogeon_connector_publish_save( WP_REST_Request $request, $postarr, $post_id, $had_cover, $slug_conflict, $description, $excerpt, $keyword, $keep_modified ) {
	if ( $post_id ) {
		$postarr['ID'] = $post_id;
		$result        = wp_update_post( wp_slash( $postarr ), true );
	} else {
		$result = wp_insert_post( wp_slash( $postarr ), true );
	}
	if ( is_wp_error( $result ) ) {
		$result->add_data( array( 'status' => 500 ) );
		return $result;
	}
	$created = ! $post_id;
	$post_id = (int) $result;

	// Written after the post exists, where the SEO plugin reads them. On an update, fields that
	// already have a value are kept: they may have been written by hand.
	ogeon_connector_seo_save( $post_id, $description ? $description : $excerpt, $keyword, true );

	if ( $request->has_param( 'faq_schema' ) ) {
		ogeon_connector_save_faq_schema( $post_id, $request['faq_schema'] );
	}

	$image_error    = null;
	$image_replaced = false;
	$image_url      = (string) ( $request['featured_image_url'] ?? '' );
	// A cover set by hand is kept, unless ogeon asks to replace it (the image was regenerated there).
	$replace = ! $created && ! empty( $request['replace_featured_image'] );
	if ( '' !== $image_url && ( $replace || ! has_post_thumbnail( $post_id ) ) ) {
		$alt   = sanitize_text_field( (string) ( $request['featured_image_alt'] ?? '' ) );
		$image = ogeon_connector_set_featured_image( $post_id, $image_url, $alt );
		if ( is_wp_error( $image ) ) {
			$image_error = $image->get_error_message();
		} else {
			$image_replaced = $replace;
		}
	}
	$image_errors = ogeon_connector_move_images( $post_id, (array) ( $request['images'] ?? array() ) );
	if ( ! empty( $request['inline_cover'] ) || $had_cover ) {
		ogeon_connector_put_cover( $post_id, sanitize_text_field( (string) ( $request['featured_image_alt'] ?? '' ) ) );
	}
	$indexnow = ogeon_connector_indexnow_ping( $post_id );
	update_option( OGEON_CONNECTOR_LAST_POST_OPTION, $post_id, false );

	return rest_ensure_response(
		array(
			'id'             => $post_id,
			'url'            => get_permalink( $post_id ),
			'status'         => get_post_status( $post_id ),
			'created'        => $created,
			'slug_conflict'  => $slug_conflict,
			'image_error'    => $image_error,
			'image_replaced' => $image_replaced,
			'image_errors'   => $image_errors,
			'indexnow'       => $indexnow,
			'modified_kept'  => $keep_modified,
		)
	);
}

/**
 * The article's text without the parts ogeon changes for technical reasons: its cover figure,
 * its pictures (the info card, wherever its file lives) and the paragraph or image block around
 * a picture, and with runs of white space made one. Two versions that give the same string differ
 * only in those parts.
 *
 * @param string $content Post content.
 * @return string
 */
function ogeon_connector_article_text( $content ) {
	$content = (string) $content;
	$cover   = ogeon_connector_find_cover( $content );
	if ( '' !== $cover ) {
		$content = str_replace( $cover, '', $content );
	}
	$content = (string) preg_replace( '/<figure\b[^>]*>\s*<img\b[^>]*>\s*<\/figure>/i', '', $content );
	$content = (string) preg_replace( '/<p\b[^>]*>\s*<img\b[^>]*>\s*<\/p>/i', '', $content );
	$content = (string) preg_replace( '/<img\b[^>]*>/i', '', $content );
	$content = (string) preg_replace( '/>\s+</', '><', $content );
	return trim( (string) preg_replace( '/\s+/u', ' ', $content ) );
}

/**
 * Whether an update leaves the article as readers know it: the post is published and stays
 * published, and its title and text (ogeon_connector_article_text) are the same as now.
 *
 * @param int    $post_id Post id.
 * @param string $title   Title ogeon sent, sanitized.
 * @param string $content Text ogeon sent, after wp_kses_post.
 * @param string $status  Status the update will save.
 * @return bool
 */
function ogeon_connector_same_article( $post_id, $title, $content, $status ) {
	$post = get_post( $post_id );
	if ( ! $post || 'publish' !== $post->post_status || 'publish' !== $status ) {
		return false;
	}
	if ( trim( (string) $post->post_title ) !== trim( (string) $title ) ) {
		return false;
	}
	return ogeon_connector_article_text( $post->post_content ) === ogeon_connector_article_text( $content );
}

/**
 * The post whose modified date ogeon_connector_keep_modified() puts back, with that date.
 *
 * @param array|false|null $set The post to hold, false to clear, null to read.
 * @return array|null
 */
function ogeon_connector_kept_modified( $set = null ) {
	static $kept = null;
	if ( false === $set ) {
		$kept = null;
	} elseif ( is_array( $set ) ) {
		$kept = $set;
	}
	return $kept;
}

/**
 * Holds the post's modified date for the saves of this one /publish call: the main update, the
 * pictures moved into the media library and the cover put back. The filter is removed again in
 * ogeon_connector_keep_modified_stop(), so no other save on the site is touched.
 *
 * @param int $post_id Post id.
 */
function ogeon_connector_keep_modified_start( $post_id ) {
	$post = get_post( $post_id );
	if ( ! $post ) {
		return;
	}
	ogeon_connector_kept_modified(
		array(
			'ID'                => (int) $post->ID,
			'post_modified'     => $post->post_modified,
			'post_modified_gmt' => $post->post_modified_gmt,
		)
	);
	add_filter( 'wp_insert_post_data', 'ogeon_connector_keep_modified', 999, 2 );
}

/**
 * Ends ogeon_connector_keep_modified_start().
 */
function ogeon_connector_keep_modified_stop() {
	remove_filter( 'wp_insert_post_data', 'ogeon_connector_keep_modified', 999 );
	ogeon_connector_kept_modified( false );
}

/**
 * The wp_insert_post_data filter: puts the held modified date back on the held post only.
 *
 * @param array $data    Post fields about to be saved.
 * @param array $postarr Fields passed to wp_insert_post.
 * @return array
 */
function ogeon_connector_keep_modified( $data, $postarr ) {
	$kept = ogeon_connector_kept_modified();
	if ( $kept && isset( $postarr['ID'] ) && (int) $postarr['ID'] === $kept['ID'] ) {
		$data['post_modified']     = $kept['post_modified'];
		$data['post_modified_gmt'] = $kept['post_modified_gmt'];
	}
	return $data;
}

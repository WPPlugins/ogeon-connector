<?php
/**
 * Two GEO Pack fixes ogeon can make on a site connected with this plugin: the homepage's meta
 * description and moving the contact address from a free mailbox to one on the site's domain.
 *
 * POST /ogeon/v1/homepage-description  Writes the homepage description where the SEO plugin reads it.
 * POST /ogeon/v1/replace-email         Replaces old contact addresses in content, page builder data,
 *                                      widgets and theme settings.
 *
 * @package OgeonConnector
 */

defined( 'ABSPATH' ) || exit;

add_action( 'rest_api_init', 'ogeon_connector_register_site_edit_routes' );

/**
 * Registers the two routes.
 */
function ogeon_connector_register_site_edit_routes() {
	register_rest_route(
		OGEON_CONNECTOR_NAMESPACE,
		'/homepage-description',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => 'ogeon_connector_rest_homepage_description',
			'permission_callback' => 'ogeon_connector_rest_permission',
			'args'                => array(
				'description' => array(
					'type'      => 'string',
					'required'  => true,
					'minLength' => 50,
					'maxLength' => 300,
				),
			),
		)
	);
	register_rest_route(
		OGEON_CONNECTOR_NAMESPACE,
		'/replace-email',
		array(
			'methods'             => WP_REST_Server::CREATABLE,
			'callback'            => 'ogeon_connector_rest_replace_email',
			'permission_callback' => 'ogeon_connector_rest_permission',
			'args'                => array(
				'old' => array(
					'type'     => 'array',
					'required' => true,
					'items'    => array( 'type' => 'string' ),
					'maxItems' => 5,
				),
				'new' => array(
					'type'     => 'string',
					'required' => true,
				),
			),
		)
	);
}

/**
 * Where each SEO plugin keeps the homepage description when the homepage lists posts.
 * With a static front page they all read that page's own description instead.
 *
 * @param string $seo SEO plugin.
 * @return array{0:string,1:string}|null Option name and key.
 */
function ogeon_connector_home_description_option( $seo ) {
	$options = array(
		'rankmath' => array( 'rank-math-options-titles', 'homepage_description' ),
		'yoast'    => array( 'wpseo_titles', 'metadesc-home-wpseo' ),
		'seopress' => array( 'seopress_titles_option_name', 'seopress_titles_home_site_desc' ),
		'tsf'      => array( 'autodescription-site-settings', 'homepage_description' ),
	);
	return $options[ $seo ] ?? null;
}

/**
 * POST /ogeon/v1/homepage-description
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function ogeon_connector_rest_homepage_description( $request ) {
	$description = sanitize_textarea_field( (string) $request['description'] );
	$description = trim( preg_replace( '/\s+/', ' ', $description ) );
	if ( strlen( $description ) < 50 ) {
		return new WP_Error( 'ogeon_bad_description', 'The description is too short.', array( 'status' => 400 ) );
	}
	$seo = ogeon_connector_seo_plugin();
	if ( ! $seo ) {
		return rest_ensure_response(
			array(
				'seo_plugin' => null,
				'saved'      => false,
			)
		);
	}
	$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
	if ( $front > 0 && get_post( $front ) ) {
		$saved = ogeon_connector_seo_save( $front, $description, '', false );
		ogeon_connector_purge_caches();
		return rest_ensure_response(
			array(
				'seo_plugin' => $seo,
				'saved'      => in_array( 'description', $saved, true ),
				'where'      => 'front_page',
				'page_id'    => $front,
				'edit_url'   => admin_url( 'post.php?post=' . $front . '&action=edit' ),
			)
		);
	}
	$saved = false;
	if ( 'aioseo' === $seo ) {
		try {
			if ( function_exists( 'aioseo' ) && isset( aioseo()->options->searchAppearance->global ) ) {
				aioseo()->options->searchAppearance->global->metaDescription = $description;
				$saved = true;
			}
		} catch ( \Throwable $e ) {
			$saved = false;
		}
	} else {
		$where = ogeon_connector_home_description_option( $seo );
		if ( $where ) {
			$option = get_option( $where[0], array() );
			if ( is_array( $option ) ) {
				$option[ $where[1] ] = ogeon_connector_meta_safe_text( $description );
				update_option( $where[0], $option );
				$saved = true;
			}
		}
	}
	ogeon_connector_purge_caches();
	return rest_ensure_response(
		array(
			'seo_plugin' => $seo,
			'saved'      => $saved,
			'where'      => 'homepage_settings',
			'edit_url'   => admin_url(),
		)
	);
}

/**
 * Site-wide settings that may hold the contact address: theme settings, widgets and the SEO
 * plugins' business details. The site's admin email and mail settings are never touched.
 *
 * @return string[] Option names.
 */
function ogeon_connector_email_options() {
	global $wpdb;
	$names = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		"SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'theme\\_mods\\_%' OR option_name LIKE 'widget\\_%' LIMIT 500"
	);
	$fixed = array(
		'astra-settings',
		'generate_settings',
		'et_divi',
		'oceanwp_options',
		'rank-math-options-titles',
		'wpseo_titles',
		'wpseo_social',
		'aioseo_options',
		'seopress_titles_option_name',
		'autodescription-site-settings',
	);
	return array_values( array_unique( array_merge( (array) $names, $fixed ) ) );
}

/**
 * Replaces the addresses in a string, array or plain object, case-insensitively. Other objects
 * are left as they are.
 *
 * @param mixed    $value Value.
 * @param string[] $olds  Old addresses.
 * @param string   $next  New address.
 * @param int      $count Replacements made, added to.
 * @return mixed
 */
function ogeon_connector_swap_email( $value, $olds, $next, &$count ) {
	if ( is_string( $value ) ) {
		$n     = 0;
		$value = str_ireplace( $olds, $next, $value, $n );
		$count += $n;
		return $value;
	}
	if ( is_array( $value ) ) {
		foreach ( $value as $k => $v ) {
			$value[ $k ] = ogeon_connector_swap_email( $v, $olds, $next, $count );
		}
		return $value;
	}
	if ( $value instanceof stdClass ) {
		foreach ( get_object_vars( $value ) as $k => $v ) {
			$value->$k = ogeon_connector_swap_email( $v, $olds, $next, $count );
		}
	}
	return $value;
}

/**
 * Posts whose text holds any of the addresses, at most 300.
 *
 * @param string[] $olds Old addresses.
 * @return object[] Rows with ID, post_type, post_title and post_content.
 */
function ogeon_connector_posts_with( $olds ) {
	global $wpdb;
	$rows = array();
	foreach ( $olds as $old ) {
		$found = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT ID, post_type, post_title, post_content FROM {$wpdb->posts}
				WHERE post_type NOT IN ('revision','attachment','customize_changeset','oembed_cache','user_request')
				AND post_status IN ('publish','private','draft','future','pending')
				AND post_content LIKE %s LIMIT 300",
				'%' . $wpdb->esc_like( $old ) . '%'
			)
		);
		foreach ( (array) $found as $row ) {
			$rows[ (int) $row->ID ] = $row;
		}
	}
	return array_slice( array_values( $rows ), 0, 300 );
}

/**
 * Post meta (page builder data, menu links, custom fields) that holds any of the addresses, at
 * most 500. WordPress's own _edit_ and _wp_ keys are left out.
 *
 * @param string[] $olds Old addresses.
 * @return object[] Rows with meta_id, meta_key, ID, post_type and post_title.
 */
function ogeon_connector_metas_with( $olds ) {
	global $wpdb;
	$metas = array();
	foreach ( $olds as $old ) {
		$found = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT m.meta_id, m.meta_key, p.ID, p.post_type, p.post_title FROM {$wpdb->postmeta} m
				JOIN {$wpdb->posts} p ON p.ID = m.post_id
				WHERE p.post_type NOT IN ('revision','attachment','customize_changeset','oembed_cache','user_request')
				AND p.post_status IN ('publish','private','draft','future','pending')
				AND m.meta_key NOT LIKE %s AND m.meta_key NOT LIKE %s
				AND m.meta_value LIKE %s LIMIT 500",
				$wpdb->esc_like( '_edit_' ) . '%',
				$wpdb->esc_like( '_wp_' ) . '%',
				'%' . $wpdb->esc_like( $old ) . '%'
			)
		);
		foreach ( (array) $found as $meta ) {
			$metas[ (int) $meta->meta_id ] = $meta;
		}
	}
	return array_slice( array_values( $metas ), 0, 500 );
}

/**
 * POST /ogeon/v1/replace-email
 *
 * Content is written straight to the database: going through wp_update_post would filter the
 * whole page with the allowed-HTML rules and could strip embeds that have nothing to do with
 * the address. A revision is saved afterwards so the change shows in the post's history.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response|WP_Error
 */
function ogeon_connector_rest_replace_email( $request ) {
	global $wpdb;
	$next = strtolower( sanitize_email( (string) $request['new'] ) );
	if ( ! is_email( $next ) ) {
		return new WP_Error( 'ogeon_bad_email', 'The new address is not a valid email address.', array( 'status' => 400 ) );
	}
	$olds = array();
	foreach ( (array) $request['old'] as $old ) {
		$old = strtolower( sanitize_email( (string) $old ) );
		if ( is_email( $old ) && $old !== $next ) {
			$olds[] = $old;
		}
	}
	$olds = array_values( array_unique( $olds ) );
	if ( ! $olds ) {
		return new WP_Error( 'ogeon_bad_email', 'No old address to replace.', array( 'status' => 400 ) );
	}

	$total   = 0;
	$places  = array();
	$builder = false;
	$place   = static function ( $name ) use ( &$places ) {
		if ( count( $places ) < 30 && ! in_array( $name, $places, true ) ) {
			$places[] = $name;
		}
	};
	// Post content: pages, posts, block templates, menus and any builder post type. Revisions,
	// attachments, customizer drafts, oEmbed caches and privacy requests are never page text.
	$rows = ogeon_connector_posts_with( $olds );
	foreach ( (array) $rows as $row ) {
		$count   = 0;
		$content = ogeon_connector_swap_email( (string) $row->post_content, $olds, $next, $count );
		if ( ! $count ) {
			continue;
		}
		$wpdb->update( $wpdb->posts, array( 'post_content' => $content ), array( 'ID' => (int) $row->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		clean_post_cache( (int) $row->ID );
		if ( post_type_supports( $row->post_type, 'revisions' ) ) {
			wp_save_post_revision( (int) $row->ID );
		}
		$total += $count;
		$place( ogeon_connector_place_name( $row ) );
	}

	// Post meta: page builder data (Elementor, Beaver Builder and others), menu links, custom fields.
	$metas = ogeon_connector_metas_with( $olds );
	foreach ( (array) $metas as $meta ) {
		$current = get_metadata_by_mid( 'post', (int) $meta->meta_id );
		if ( ! $current ) {
			continue;
		}
		$count = 0;
		$value = ogeon_connector_swap_email( $current->meta_value, $olds, $next, $count );
		if ( ! $count ) {
			continue;
		}
		update_metadata_by_mid( 'post', (int) $meta->meta_id, $value );
		clean_post_cache( (int) $meta->ID );
		if ( 0 === strpos( $meta->meta_key, '_elementor' ) ) {
			$builder = true;
		}
		$total += $count;
		$place( ogeon_connector_place_name( $meta ) );
	}

	// Theme settings, widgets and SEO plugin business details.
	foreach ( ogeon_connector_email_options() as $name ) {
		$value = get_option( $name, null );
		if ( null === $value ) {
			continue;
		}
		$count = 0;
		$value = ogeon_connector_swap_email( $value, $olds, $next, $count );
		if ( ! $count ) {
			continue;
		}
		update_option( $name, $value );
		$total += $count;
		$place( ogeon_connector_option_place( $name ) );
	}

	if ( $builder ) {
		ogeon_connector_clear_elementor_css();
	}
	if ( $total ) {
		ogeon_connector_purge_caches();
	}
	return rest_ensure_response(
		array(
			'replaced' => $total,
			'places'   => $places,
			'old'      => $olds,
			'new'      => $next,
		)
	);
}

/**
 * A plain name for a post-like row, such as: page "Contact".
 *
 * @param object $row Row with post_type and post_title.
 * @return string
 */
function ogeon_connector_place_name( $row ) {
	$type  = get_post_type_object( $row->post_type );
	$label = $type ? strtolower( $type->labels->singular_name ) : $row->post_type;
	$title = trim( wp_strip_all_tags( (string) $row->post_title ) );
	return '' === $title ? $label : $label . ' "' . mb_substr( $title, 0, 60 ) . '"';
}

/**
 * A plain name for a settings row.
 *
 * @param string $name Option name.
 * @return string
 */
function ogeon_connector_option_place( $name ) {
	if ( 0 === strpos( $name, 'theme_mods_' ) || in_array( $name, array( 'astra-settings', 'generate_settings', 'et_divi', 'oceanwp_options' ), true ) ) {
		return 'theme settings';
	}
	if ( 0 === strpos( $name, 'widget_' ) ) {
		return 'widgets';
	}
	return 'SEO plugin settings';
}

/**
 * Elementor prints pages from generated CSS and cached data; after a change it rebuilds them.
 */
function ogeon_connector_clear_elementor_css() {
	try {
		if ( class_exists( '\Elementor\Plugin' ) && isset( \Elementor\Plugin::$instance->files_manager ) ) {
			\Elementor\Plugin::$instance->files_manager->clear_cache();
		}
	} catch ( \Throwable $e ) {
		return;
	}
}

/**
 * Asks the common page cache plugins to drop their copies, so the change shows at once.
 */
function ogeon_connector_purge_caches() {
	try {
		do_action( 'litespeed_purge_all' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- LiteSpeed Cache's own hook.
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}
		do_action( 'breeze_clear_all_cache' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Breeze's own hook.
	} catch ( \Throwable $e ) {
		return;
	}
}

<?php
/**
 * Settings → ogeon: the connection key to copy into ogeon, the author, IndexNow and llms.txt.
 *
 * @package OgeonConnector
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', 'ogeon_connector_admin_menu' );
add_action( 'admin_init', 'ogeon_connector_register_settings' );
add_action( 'admin_post_ogeon_connector_new_key', 'ogeon_connector_handle_new_key' );
add_action( 'admin_enqueue_scripts', 'ogeon_connector_admin_scripts' );
add_filter( 'plugin_action_links_' . plugin_basename( OGEON_CONNECTOR_FILE ), 'ogeon_connector_action_links' );

/**
 * Adds Settings → ogeon.
 */
function ogeon_connector_admin_menu() {
	add_options_page(
		__( 'ogeon', 'ogeon-connector' ),
		__( 'ogeon', 'ogeon-connector' ),
		'manage_options',
		'ogeon-connector',
		'ogeon_connector_render_page'
	);
}

/**
 * "Settings" link on the Plugins screen.
 *
 * @param string[] $links Links.
 * @return string[]
 */
function ogeon_connector_action_links( $links ) {
	array_unshift(
		$links,
		sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'options-general.php?page=ogeon-connector' ) ),
			esc_html__( 'Settings', 'ogeon-connector' )
		)
	);
	return $links;
}

/**
 * Registers the author, IndexNow and llms.txt settings.
 */
function ogeon_connector_register_settings() {
	register_setting(
		'ogeon_connector',
		OGEON_CONNECTOR_AUTHOR_OPTION,
		array(
			'type'              => 'integer',
			'sanitize_callback' => 'ogeon_connector_sanitize_author',
			'show_in_rest'      => false,
		)
	);
	register_setting(
		'ogeon_connector',
		OGEON_CONNECTOR_INDEXNOW_OPTION,
		array(
			'type'              => 'string',
			'sanitize_callback' => static function ( $value ) {
				return '1' === (string) $value ? '1' : '0';
			},
			'show_in_rest'      => false,
		)
	);
	register_setting(
		'ogeon_connector',
		OGEON_CONNECTOR_LLMS_ON_OPTION,
		array(
			'type'              => 'string',
			'sanitize_callback' => static function ( $value ) {
				return '1' === (string) $value ? '1' : '0';
			},
			'show_in_rest'      => false,
		)
	);
}

/**
 * Keeps the author only if that user can publish posts.
 *
 * @param mixed $value Submitted user id.
 * @return int
 */
function ogeon_connector_sanitize_author( $value ) {
	$id = absint( $value );
	if ( $id && user_can( $id, 'publish_posts' ) ) {
		return $id;
	}
	add_settings_error( OGEON_CONNECTOR_AUTHOR_OPTION, 'ogeon_bad_author', __( 'That user cannot publish posts.', 'ogeon-connector' ) );
	return (int) get_option( OGEON_CONNECTOR_AUTHOR_OPTION );
}

/**
 * Makes a new key after the admin confirms.
 */
function ogeon_connector_handle_new_key() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'ogeon-connector' ), 403 );
	}
	check_admin_referer( 'ogeon_connector_new_key' );
	ogeon_connector_generate_key();
	wp_safe_redirect( admin_url( 'options-general.php?page=ogeon-connector&ogeon-new-key=1' ) );
	exit;
}

/**
 * Copy button script, on this page only.
 *
 * @param string $hook Current admin page.
 */
function ogeon_connector_admin_scripts( $hook ) {
	if ( 'settings_page_ogeon-connector' !== $hook ) {
		return;
	}
	wp_register_script( 'ogeon-connector-admin', '', array(), OGEON_CONNECTOR_VERSION, true );
	wp_enqueue_script( 'ogeon-connector-admin' );
	wp_add_inline_script(
		'ogeon-connector-admin',
		'document.querySelectorAll("[data-ogeon-copy]").forEach(function (button) {
			button.addEventListener("click", function () {
				var field = document.getElementById(button.getAttribute("data-ogeon-copy"));
				var done = function () {
					var label = button.textContent;
					button.textContent = button.getAttribute("data-copied");
					setTimeout(function () { button.textContent = label; }, 2000);
				};
				field.select();
				if (navigator.clipboard) {
					navigator.clipboard.writeText(field.value).then(done, function () { document.execCommand("copy"); done(); });
				} else {
					document.execCommand("copy");
					done();
				}
			});
		});
		document.querySelectorAll("[data-ogeon-select]").forEach(function (field) {
			field.addEventListener("focus", function () { field.select(); });
		});
		document.querySelectorAll("[data-ogeon-confirm]").forEach(function (form) {
			form.addEventListener("submit", function (event) {
				if (!window.confirm(form.getAttribute("data-ogeon-confirm"))) {
					event.preventDefault();
				}
			});
		});'
	);
}

/**
 * A read-only field with a copy button.
 *
 * @param string $id    Field id.
 * @param string $value Value.
 */
function ogeon_connector_copy_field( $id, $value ) {
	printf(
		'<input type="text" id="%1$s" class="large-text code" value="%2$s" readonly data-ogeon-select style="max-width:40em" /> <button type="button" class="button" data-ogeon-copy="%1$s" data-copied="%3$s">%4$s</button>',
		esc_attr( $id ),
		esc_attr( $value ),
		esc_attr__( 'Copied', 'ogeon-connector' ),
		esc_html__( 'Copy', 'ogeon-connector' )
	);
}

/**
 * Whether ogeon has used the current key, and the article it last published.
 */
function ogeon_connector_render_status() {
	$seen = (int) get_option( OGEON_CONNECTOR_SEEN_OPTION, 0 );
	if ( ! $seen ) {
		echo '<strong>' . esc_html__( 'Waiting for ogeon', 'ogeon-connector' ) . '</strong>';
		echo '<p class="description">' . esc_html__( 'ogeon hasn\'t connected with this key yet. Follow the setup steps below.', 'ogeon-connector' ) . '</p>';
		return;
	}
	echo '<strong style="color:#008a20">' . esc_html__( 'Connected', 'ogeon-connector' ) . '</strong>';
	echo '<p class="description">';
	/* translators: %s: time since, e.g. "5 mins". */
	echo esc_html( sprintf( __( 'ogeon last contacted this site %s ago.', 'ogeon-connector' ), human_time_diff( $seen ) ) );
	$post_id = (int) get_option( OGEON_CONNECTOR_LAST_POST_OPTION, 0 );
	$post    = $post_id ? get_post( $post_id ) : null;
	if ( $post && 'trash' !== $post->post_status ) {
		echo ' ' . esc_html__( 'Latest article:', 'ogeon-connector' ) . ' ';
		printf( '<a href="%s">%s</a>', esc_url( (string) get_edit_post_link( $post ) ), esc_html( get_the_title( $post ) ) );
	}
	echo '</p>';
}

/**
 * Renders Settings → ogeon.
 */
function ogeon_connector_render_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$key = ogeon_connector_get_key();
	if ( '' === $key ) {
		$key = ogeon_connector_generate_key();
	}
	$author = ogeon_connector_author();
	$seo    = ogeon_connector_seo_plugin();
	$seo_names = ogeon_connector_seo_plugin_names();
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'ogeon', 'ogeon-connector' ); ?></h1>
		<?php
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( isset( $_GET['ogeon-new-key'] ) ) :
			?>
			<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'New key made. Paste it into ogeon to reconnect; the old key no longer works.', 'ogeon-connector' ); ?></p></div>
		<?php endif; ?>
		<?php settings_errors( OGEON_CONNECTOR_AUTHOR_OPTION ); ?>

		<p><?php esc_html_e( 'ogeon writes SEO articles for your business and publishes them here. Copy the two values below into ogeon under Settings → Publishing → WordPress → "Connect with the ogeon plugin".', 'ogeon-connector' ); ?></p>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><?php esc_html_e( 'Status', 'ogeon-connector' ); ?></th>
				<td><?php ogeon_connector_render_status(); ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="ogeon-site-url"><?php esc_html_e( 'Site URL', 'ogeon-connector' ); ?></label></th>
				<td><?php ogeon_connector_copy_field( 'ogeon-site-url', home_url() ); ?></td>
			</tr>
			<tr>
				<th scope="row"><label for="ogeon-key"><?php esc_html_e( 'Connection key', 'ogeon-connector' ); ?></label></th>
				<td>
					<?php ogeon_connector_copy_field( 'ogeon-key', $key ); ?>
					<p class="description"><?php esc_html_e( 'Treat this like a password: anyone with it can publish posts on this site.', 'ogeon-connector' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'SEO plugin', 'ogeon-connector' ); ?></th>
				<td>
					<?php
					$seo_keys = $seo ? ogeon_connector_seo_meta_keys( $seo ) : null;
					if ( $seo && $seo_keys && null === $seo_keys[1] ) {
						/* translators: %s: SEO plugin name. */
						echo esc_html( sprintf( __( '%s found. ogeon fills in the meta description. This plugin has no focus keyword field.', 'ogeon-connector' ), $seo_names[ $seo ] ) );
					} elseif ( $seo ) {
						/* translators: %s: SEO plugin name. */
						echo esc_html( sprintf( __( '%s found. ogeon fills in the meta description and focus keyword.', 'ogeon-connector' ), $seo_names[ $seo ] ) );
					} else {
						esc_html_e( 'None found. Articles are published without SEO plugin fields.', 'ogeon-connector' );
					}
					?>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Setup', 'ogeon-connector' ); ?></h2>
		<ol>
			<li><?php esc_html_e( 'Copy the site URL and the connection key above.', 'ogeon-connector' ); ?></li>
			<li><?php esc_html_e( 'In ogeon, go to Settings → Publishing → WordPress and open "Connect with the ogeon plugin".', 'ogeon-connector' ); ?></li>
			<li><?php esc_html_e( 'Paste both values and click Connect. The status above changes to Connected.', 'ogeon-connector' ); ?></li>
		</ol>

		<h2><?php esc_html_e( 'Publishing', 'ogeon-connector' ); ?></h2>
		<form method="post" action="options.php">
			<?php settings_fields( 'ogeon_connector' ); ?>
			<table class="form-table" role="presentation">
				<tr>
					<th scope="row"><label for="ogeon-author"><?php esc_html_e( 'Publish articles as', 'ogeon-connector' ); ?></label></th>
					<td>
						<?php
						wp_dropdown_users(
							array(
								'name'       => OGEON_CONNECTOR_AUTHOR_OPTION,
								'id'         => 'ogeon-author',
								'selected'   => $author ? $author->ID : 0,
								'capability' => array( 'publish_posts' ),
							)
						);
						?>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'IndexNow', 'ogeon-connector' ); ?></th>
					<td>
						<input type="hidden" name="<?php echo esc_attr( OGEON_CONNECTOR_INDEXNOW_OPTION ); ?>" value="0" />
						<label>
							<input type="checkbox" name="<?php echo esc_attr( OGEON_CONNECTOR_INDEXNOW_OPTION ); ?>" value="1" <?php checked( ogeon_connector_indexnow_enabled() ); ?> />
							<?php esc_html_e( 'Tell Bing and other IndexNow search engines about each article as soon as it is published', 'ogeon-connector' ); ?>
						</label>
						<p class="description">
							<?php
							if ( '0' === (string) get_option( 'blog_public' ) ) {
								esc_html_e( 'Paused: this site asks search engines not to index it (Settings → Reading).', 'ogeon-connector' );
							} else {
								/* translators: %s: key file URL. */
								echo esc_html( sprintf( __( 'Search engines check this site\'s key at %s.', 'ogeon-connector' ), ogeon_connector_indexnow_key_url() ) );
							}
							?>
						</p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'llms.txt', 'ogeon-connector' ); ?></th>
					<td>
						<input type="hidden" name="<?php echo esc_attr( OGEON_CONNECTOR_LLMS_ON_OPTION ); ?>" value="0" />
						<label>
							<input type="checkbox" name="<?php echo esc_attr( OGEON_CONNECTOR_LLMS_ON_OPTION ); ?>" value="1" <?php checked( ogeon_connector_llms_enabled() ); ?> />
							<?php esc_html_e( 'Show AI assistants the llms.txt summary ogeon wrote for this site', 'ogeon-connector' ); ?>
						</label>
						<p class="description">
							<?php
							$llms = ogeon_connector_llms_status();
							if ( $llms['file'] ) {
								esc_html_e( 'Your site already has an llms.txt file in its root folder, so that file is shown instead.', 'ogeon-connector' );
							} elseif ( ! $llms['stored'] ) {
								esc_html_e( 'ogeon hasn\'t sent one yet. In ogeon, open GEO Pack and click "Fix it for me" next to llms.txt.', 'ogeon-connector' );
							} else {
								printf(
									/* translators: %s: llms.txt URL. */
									esc_html__( 'Served at %s.', 'ogeon-connector' ),
									'<a href="' . esc_url( $llms['url'] ) . '" target="_blank" rel="noopener">' . esc_html( $llms['url'] ) . '</a>'
								);
							}
							?>
						</p>
					</td>
				</tr>
			</table>
			<?php submit_button( __( 'Save', 'ogeon-connector' ) ); ?>
		</form>

		<h2><?php esc_html_e( 'New key', 'ogeon-connector' ); ?></h2>
		<p><?php esc_html_e( 'If the key may have leaked, make a new one. ogeon stops publishing until you paste the new key into it.', 'ogeon-connector' ); ?></p>
		<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" data-ogeon-confirm="<?php echo esc_attr__( 'Make a new key? ogeon stops publishing until you paste it in.', 'ogeon-connector' ); ?>">
			<input type="hidden" name="action" value="ogeon_connector_new_key" />
			<?php wp_nonce_field( 'ogeon_connector_new_key' ); ?>
			<?php submit_button( __( 'Make a new key', 'ogeon-connector' ), 'secondary', 'submit', false ); ?>
		</form>
	</div>
	<?php
}

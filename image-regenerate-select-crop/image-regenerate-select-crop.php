<?php
/**
 * Plugin Name:       Image Regenerate & Select Crop
 * Plugin URI:        https://iuliacazan.ro/image-regenerate-select-crop/
 * Description:       Regenerate and crop the images, see details and use additional actions for image sizes and generated sub-sizes, clean up, placeholders, custom rules, register new image sizes, crop medium settings, WP-CLI commands, optimize images.
 * Text Domain:       sirsc
 * Domain Path:       /langs
 * Version:           9.1.0
 * Requires at least: 5.3
 * Requires PHP:      7.4
 * Author:            Iulia Cazan
 * Author URI:        https://profiles.wordpress.org/iulia-cazan
 * Donate link:       https://www.paypal.com/cgi-bin/webscr?cmd=_s-xclick&hosted_button_id=JJA37EHZXWUTJ
 * License:           GPL2
 *
 * @package ic-devops
 *
 * Copyright (C) 2014-2026 Iulia Cazan
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License, version 2, as
 * published by the Free Software Foundation.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with this program; if not, write to the Free Software
 * Foundation, Inc., 51 Franklin St, Fifth Floor, Boston, MA  02110-1301  USA
 */

// phpcs:disable WordPress.WP.I18n.TextDomainMismatch
// phpcs:disable WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude

defined( 'ABSPATH' ) || exit;

define( 'SIRSC_VER', 9.04 );
define( 'SIRSC_VER_TEXT', '9.1.0' );
define( 'SIRSC_FILE', __FILE__ );
define( 'SIRSC_DIR', \plugin_dir_path( __FILE__ ) );
define( 'SIRSC_URL', \plugin_dir_url( __FILE__ ) );
define( 'SIRSC_NOTICE', 'sirsc-plugin-notice' );
define( 'SIRSC_NAME', 'Image Regenerate & Select Crop' );
define( 'SIRSC_SLUG', 'sirsc' );
define( 'SIRSC_SUPPORT', 'https://wordpress.org/support/plugin/image-regenerate-select-crop/' );
define( 'SIRSC_PAGE', 'image-regenerate-select-crop-settings' );
define( 'SIRSC_ADONS_DIR', SIRSC_DIR . 'adons/' );

require_once SIRSC_DIR . 'inc/plugin.php';
require_once SIRSC_DIR . 'inc/cron.php';
require_once SIRSC_DIR . 'inc/notice.php';
require_once SIRSC_DIR . 'inc/debug.php';
require_once SIRSC_DIR . 'inc/action.php';
require_once SIRSC_DIR . 'inc/editor.php';
require_once SIRSC_DIR . 'inc/sharpen.php';
require_once SIRSC_DIR . 'inc/helper.php';
require_once SIRSC_DIR . 'inc/admin.php';
require_once SIRSC_DIR . 'inc/iterator.php';
require_once SIRSC_DIR . 'inc/integration.php';
require_once SIRSC_DIR . 'inc/calls.php';
require_once SIRSC_DIR . 'inc/adons.php';
require_once SIRSC_DIR . 'inc/wp-cli.php';

/**
 * Class for Image Regenerate & Select Crop.
 */
class SIRSC_Image_Regenerate_Select_Crop {
	const BULK_PROCESS_DELAY = 800;
	const BULK_CLEANUP_ITEMS = 20;
	const DEFAULT_QUALITY    = 82; // The core default JPEG quality (WP_Image_Editor::$default_quality, 86 for WebP is handled apart).

	/**
	 * Class instance.
	 *
	 * @var object
	 */
	private static $instance;

	/**
	 * Plugin settings.
	 *
	 * @var array
	 */
	public static $settings;

	/**
	 * Plugin user custom rules.
	 *
	 * @var array
	 */
	public static $user_custom_rules;

	/**
	 * Plugin user custom usable rules.
	 *
	 * @var array
	 */
	public static $user_custom_rules_usable;

	/**
	 * Excluded post types.
	 *
	 * @var array
	 */
	public static $exclude_post_type = [];

	/**
	 * Limit the posts.
	 *
	 * @var integer
	 */
	public static $limit9999 = 300;

	/**
	 * Crop positions.
	 *
	 * @var array
	 */
	public static $crop_positions = [];

	/**
	 * Plugin URL.
	 *
	 * @var string
	 */
	public static $plugin_url = '';

	/**
	 * Plugin native sizes.
	 *
	 * @var array
	 */
	private static $wp_native_sizes = [ 'thumbnail', 'medium', 'medium_large', 'large' ];

	/**
	 * Plugin debug to file.
	 *
	 * @var boolean
	 */
	public static $debug = false;

	/**
	 * Plugin adons list.
	 *
	 * @var array
	 */
	public static $adons;

	/**
	 * Plugin menu items.
	 *
	 * @var array
	 */
	public static $menu_items;

	/**
	 * Upscale width value.
	 *
	 * @var integer
	 */
	public static $upscale_new_w;

	/**
	 * Upscale height value.
	 *
	 * @var array
	 */
	public static $upscale_new_h;

	/**
	 * Core version.
	 *
	 * @var float
	 */
	public static $wp_ver = 5.24;

	/**
	 * Use cron tasks.
	 *
	 * @var bool
	 */
	public static $use_cron = false;

	/**
	 * Is cron running.
	 *
	 * @var bool
	 */
	public static $is_cron = false;

	/**
	 * Computed subsizes info.
	 *
	 * @var array
	 */
	public static $subsizes_info = [];

	/**
	 * The attachment ID that the settings were last loaded for (see load_settings_for_post_id()).
	 *
	 * @var int
	 */
	public static $settings_loaded_for = -1;

	/**
	 * The images that the editor just chose as featured (attachment ID => post ID), before the post is saved.
	 *
	 * @var array
	 */
	public static $pending_featuring = [];

	/**
	 * The sizes of the featured image rule that matched the attachment the settings were last loaded for (empty when no featured rule matched).
	 *
	 * @var array
	 */
	public static $matched_featured_sizes = [];

	/**
	 * Executed action is on demand.
	 *
	 * @var bool
	 */
	public static $action_on_demand = false;

	/**
	 * Tracks attachment IDs already processed on upload (WP 5.3+) to prevent
	 * re-entrant calls to the missing-sizes generation triggered from within
	 * the wp_generate_attachment_metadata filter.
	 *
	 * @var array
	 */
	public static $upload_processed = [];

	/**
	 * Get active object instance
	 *
	 * @return object
	 */
	public static function get_instance() {
		if ( ! self::$instance ) {
			self::$instance = new SIRSC_Image_Regenerate_Select_Crop();
		}
		return self::$instance;
	}

	/**
	 * Class constructor. Includes constants, includes and init method.
	 */
	public function __construct() {
		$this->init();
	}

	/**
	 * Run action and filter hooks.
	 */
	private function init() {
		$called = get_called_class();

		self::$settings = get_option( 'sirsc_settings', [] );
		self::$use_cron = ! empty( self::$settings['cron_bulk_execution'] ) ? true : false;
		self::$is_cron  = defined( 'DOING_CRON' ) && DOING_CRON ? true : false;

		self::get_default_user_custom_rules();

		self::$exclude_post_type = [ 'nav_menu_item', 'revision', 'custom_css', 'customize_changeset', 'oembed_cache', 'user_request', 'attachment', 'wp_block', 'scheduled-action', 'shop_order', 'shop_order_refund', 'shop_coupon', 'shop_order_placehold', 'wpcf7_contact_form', 'wp_template', 'wp_global_styles', 'wp_template_part', 'wp_navigation', 'e-landing-page', 'elementor_library', 'wp_font_family', 'wp_font_face', 'patterns_ai_data' ];

		self::$wp_ver = (float) get_bloginfo( 'version', 'display' );

		if ( is_admin() ) {
			if ( true === self::$debug && file_exists( SIRSC_DIR . 'sirsc-hooks-tester.php' ) ) {
				include_once SIRSC_DIR . 'sirsc-hooks-tester.php';
			}

			add_action( 'init', [ $called, 'maybe_save_settings' ], 0 );
			add_action( 'wp_ajax_sirsc_autosubmit_save', [ $called, 'maybe_save_settings' ] );

			if ( self::$wp_ver >= 5.0 ) {
				add_filter( 'admin_post_thumbnail_html', '\SIRSC\Admin\append_image_generate_button_tiny', 60, 3 );
			} else {
				add_action( 'image_regenerate_select_crop_button', [ $called, 'image_regenerate_select_crop_button' ] );
				// The init action that is used with older core versions.
				add_action( 'init', [ $called, 'register_image_button' ] );
			}

			add_action( 'init', [ $called, 'init_crop_positions' ] );
			add_action( 'sirsc_action_after_image_delete', [ $called, 'refresh_extra_info_footer' ] );
			add_filter( 'admin_post_thumbnail_size', [ $called, 'admin_featured_size' ], 60, 3 );
		}

		// This is global, as the image sizes can be also registerd in the themes or other plugins.
		// Accept the attachment ID as a 3rd arg (available since WP 5.3) so that
		// filter_some_more_based_on_metadata can skip the WP_Query on modern WP.
		add_filter( 'intermediate_image_sizes_advanced', [ $called, 'filter_ignore_global_image_sizes' ], 0, 3 );
		add_filter( 'wp_generate_attachment_metadata', [ $called, 'wp_generate_attachment_metadata' ], 1, 3 );
		if ( self::$wp_ver < 5.3 ) {
			// On WP 5.3+, wp_create_image_subsizes saves metadata after each individual
			// subsize, so added_post_meta fires mid-generation. For 5.3+ the missing-sizes
			// pass is handled inside the wp_generate_attachment_metadata filter instead.
			add_action( 'added_post_meta', [ $called, 'process_filtered_attachments' ], 10, 4 );
		}
		// The browser (client-side media processing) makes the sub-sizes from the crop of the registered sizes: give it the default positions.
		add_filter( 'wp_client_side_media_processing_enabled', [ $called, 'maybe_disable_client_side_media_processing' ], 999 );
		add_action( 'rest_api_init', [ $called, 'register_featured_selected_route' ] );
		add_action( 'enqueue_block_editor_assets', [ $called, 'enqueue_featured_selected_script' ] );
		add_action( 'added_post_meta', [ $called, 'maybe_apply_featured_sizes_after_upload' ], 20, 4 );
		add_action( 'updated_post_meta', [ $called, 'maybe_apply_featured_sizes_after_upload' ], 20, 4 );
		add_action( 'init', [ $called, 'apply_default_crop_to_client_side_sizes' ], 999 );
		add_action( 'rest_api_init', [ $called, 'apply_default_crop_to_client_side_sizes' ], 1 );
		add_filter( 'big_image_size_threshold', [ $called, 'big_image_size_threshold_forced' ], 20, 4 );
		add_action( 'delete_attachment', [ $called, 'on_delete_attachment' ] );
		add_action( 'after_setup_theme', [ $called, 'maybe_register_custom_image_sizes' ] );
		add_filter( 'image_size_names_choose', [ $called, 'one_time_custom_image_size_names_choose' ], 60 );
		add_filter( 'wp_php_error_message', [ $called, 'assess_background_errors' ], 60, 2 );
		add_filter( 'wp_unique_filename', [ $called, 'upload_name_prefilter' ], 60, 6 );

		// Attempt to run only one time the action.
		add_action( 'sirsc/image_size_names_choose', [ $called, 'custom_image_size_names_choose' ] );
		add_filter( 'block_editor_settings_all', [ $called, 'custom_image_size_names_choose_blocks' ], 99, 2 );
	}

	/**
	 * Initiate the default crop positions.
	 */
	public static function init_crop_positions() {
		self::$crop_positions = [
			'lt' => __( 'Left', 'sirsc' ) . '/' . __( 'Top', 'sirsc' ),
			'ct' => __( 'Center', 'sirsc' ) . '/' . __( 'Top', 'sirsc' ),
			'rt' => __( 'Right', 'sirsc' ) . '/' . __( 'Top', 'sirsc' ),
			'lc' => __( 'Left', 'sirsc' ) . '/' . __( 'Center', 'sirsc' ),
			'cc' => __( 'Center', 'sirsc' ) . '/' . __( 'Center', 'sirsc' ),
			'rc' => __( 'Right', 'sirsc' ) . '/' . __( 'Center', 'sirsc' ),
			'lb' => __( 'Left', 'sirsc' ) . '/' . __( 'Bottom', 'sirsc' ),
			'cb' => __( 'Center', 'sirsc' ) . '/' . __( 'Bottom', 'sirsc' ),
			'rb' => __( 'Right', 'sirsc' ) . '/' . __( 'Bottom', 'sirsc' ),
		];
	}

	/**
	 * Initiate the default structure for the custom rules.
	 */
	public static function init_user_custom_rules(): array {
		$default = [];
		for ( $i = 1; $i <= 20; $i++ ) {
			$default[ $i ] = [
				'type'        => '',
				'value'       => '',
				'original'    => '',
				'only'        => [],
				'forfeatured' => [],
				'suppress'    => '',
			];
		}
		return $default;
	}

	/**
	 * Load the user custom rules if available.
	 */
	public static function get_default_user_custom_rules() {
		$default = self::init_user_custom_rules();
		$opt     = get_option( 'sirsc_user_custom_rules' );
		if ( ! empty( $opt ) ) {
			$opt = maybe_unserialize( $opt );
			if ( is_array( $opt ) ) {
				foreach ( $opt as $key => $value ) {
					if ( is_array( $value ) ) {
						$default[ $key ] = array_merge( $default[ $key ], $value );
					}
				}
			}
		}

		self::$user_custom_rules        = $default;
		self::$user_custom_rules_usable = get_option( 'sirsc_user_custom_rules_usable' );
	}

	/**
	 * The names of the sub-sizes that the current settings (and rules) of the loaded attachment allow to be generated:
	 * the registered sizes, without the ignored ones, limited to the ones of a rule that restricts the sizes.
	 * The "exclude" setting only hides a size in the plugin screens, it does not stop the generation.
	 *
	 * @return array
	 */
	public static function allowed_subsize_names(): array {
		$allowed = self::assess_all_wp_sizes();
		foreach ( (array) ( self::$settings['complete_global_ignore'] ?? [] ) as $ignored ) {
			unset( $allowed[ $ignored ] );
		}
		if ( ! empty( self::$settings['restrict_sizes_to_these_only'] ) ) {
			$allowed = array_intersect_key( $allowed, array_flip( (array) self::$settings['restrict_sizes_to_these_only'] ) );
		}
		return array_map( 'strval', array_keys( $allowed ) );
	}

	/**
	 * The cropped sub-sizes (from the list) whose crop position of the loaded attachment (post type settings and rules) is not the one
	 * that the browser used (the position of the general settings, see apply_default_crop_to_client_side_sizes()).
	 *
	 * @param  array $sizes The sub-sizes of the metadata.
	 * @return array
	 */
	public static function subsizes_with_another_crop_position( array $sizes ): array {
		$registered = self::assess_all_wp_sizes();
		$general    = (array) ( get_option( 'sirsc_settings', [] )['default_crop'] ?? [] );
		$effective  = (array) ( self::$settings['default_crop'] ?? [] );
		$list       = [];
		foreach ( array_keys( $sizes ) as $name ) {
			if ( empty( $registered[ $name ]['crop'] ) ) {
				continue;
			}
			if ( ( $general[ $name ] ?? 'cc' ) !== ( $effective[ $name ] ?? 'cc' ) ) {
				$list[] = (string) $name;
			}
		}
		return $list;
	}

	/**
	 * The upload request does not tell that the image is for the featured slot, so the featured image rules are applied when the image
	 * is set as featured: the first time an image is featured by a post (no other post uses it as featured image yet), the sub-sizes
	 * that the settings and rules say for a featured image are generated if they are missing. Nothing is removed (the sizes can be
	 * used in other contents), and an image that is already featured elsewhere is not touched.
	 *
	 * @param int    $meta_id    The meta ID.
	 * @param int    $post_id    The post that gets the featured image.
	 * @param string $meta_key   The meta key.
	 * @param mixed  $meta_value The meta value (the attachment ID).
	 */
	public static function maybe_apply_featured_sizes_after_upload( $meta_id, $post_id, $meta_key, $meta_value ) {
		if ( '_thumbnail_id' !== $meta_key || (int) $meta_value <= 0 ) {
			// Fail-fast.
			return;
		}

		self::apply_featured_sizes_on_first_featuring( (int) $meta_value, (int) $post_id );
	}

	/**
	 * Generate the missing sub-sizes of the featured image rule that matches, when the image is featured for the first time.
	 *
	 * @param  int $attachment_id The attachment ID.
	 * @param  int $post_id       The post that gets the featured image.
	 * @return bool               The sizes were checked.
	 */
	public static function apply_featured_sizes_on_first_featuring( $attachment_id, $post_id ) {
		$attachment_id = (int) $attachment_id;
		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			// Fail-fast.
			return false;
		}

		$others = array_diff( self::get_posts_featuring_attachment( $attachment_id, true ), [ (int) $post_id ] );
		if ( ! empty( $others ) ) {
			// Fail-fast, the image is already featured by another post.
			return false;
		}

		// The image is now featured: reload the settings and the rules for this context.
		self::get_posts_featuring_attachment( $attachment_id, true );
		self::$settings_loaded_for = 0;
		self::load_settings_for_post_id( $attachment_id );

		if ( empty( self::$matched_featured_sizes ) ) {
			// Fail-fast, no featured image rule applies: nothing to do.
			return false;
		}

		// Only the sizes of the featured image rule (the existing files are reused, only the missing ones are generated).
		foreach ( self::$matched_featured_sizes as $size_name ) {
			\SIRSC\Helper\make_images_if_not_exists( $attachment_id, $size_name, '', 0, false );
		}
		clean_attachment_cache( $attachment_id );
		return true;
	}

	/**
	 * The editor tells that an image was just chosen as the featured image of a post (before the post is saved, and the featured
	 * image is only stored when the post is saved): make the sub-sizes match the featured image rules now.
	 */
	public static function register_featured_selected_route() {
		register_rest_route(
			'sirsc/v1',
			'/featured-selected',
			[
				'methods'             => 'POST',
				'callback'            => [ __CLASS__, 'rest_featured_selected' ],
				'permission_callback' => function ( $request ) {
					return current_user_can( 'edit_post', (int) $request->get_param( 'post' ) ) && current_user_can( 'edit_post', (int) $request->get_param( 'attachment' ) );
				},
				'args'                => [
					'post'       => [
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
					'attachment' => [
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					],
				],
			]
		);
	}

	/**
	 * REST callback for the featured image selection made in the editor.
	 *
	 * @param  \WP_REST_Request $request The request.
	 * @return \WP_REST_Response
	 */
	public static function rest_featured_selected( $request ) {
		$post_id       = (int) $request->get_param( 'post' );
		$attachment_id = (int) $request->get_param( 'attachment' );
		if ( $post_id <= 0 || $attachment_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) ) {
			return new \WP_REST_Response( [ 'applied' => false ], 200 );
		}

		// The post is not saved yet, the image is not featured in the database: tell the rules who is going to use it.
		self::$pending_featuring[ $attachment_id ] = $post_id;
		$applied                                   = self::apply_featured_sizes_on_first_featuring( $attachment_id, $post_id );
		unset( self::$pending_featuring[ $attachment_id ] );

		return new \WP_REST_Response( [ 'applied' => (bool) $applied ], 200 );
	}

	/**
	 * Load the script that tells the server when an image is chosen as the featured image in the block editor.
	 */
	public static function enqueue_featured_selected_script() {
		wp_enqueue_script( 'sirsc-featured-selected', SIRSC_URL . 'assets/js/featured-selected.js', [ 'wp-data', 'wp-api-fetch' ], SIRSC_VER_TEXT, true );
	}

	/**
	 * Turn off the client-side media processing (WP 7.1+) when the plugin setting says so, so the sub-sizes are generated on the server.
	 *
	 * @param  bool $enabled Whether the client-side media processing is enabled.
	 * @return bool
	 */
	public static function maybe_disable_client_side_media_processing( $enabled ) {
		// A general setting only (the post type settings replace self::$settings later in the request).
		$general = get_option( 'sirsc_settings', [] );
		return ! empty( $general['disable_client_side_media'] ) ? false : $enabled;
	}

	/**
	 * With the client-side media processing (WP 7.1+) the browser generates the sub-sizes from the crop that the registered sizes
	 * have (the `{size}_crop` option for the native sizes, the registered crop for the others). Core crops from the center unless
	 * the crop is a position, so set the default crop position saved in the settings, as it is done for the server-side generation.
	 */
	public static function apply_default_crop_to_client_side_sizes() {
		global $pagenow, $_wp_additional_image_sizes;

		if ( ! function_exists( 'wp_is_client_side_media_processing_enabled' ) || ! wp_is_client_side_media_processing_enabled() ) {
			// Fail-fast, the sub-sizes are made on the server.
			return;
		}
		if ( ! is_admin() && ! ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			// Fail-fast, only the editor screens and the REST requests feed the browser.
			return;
		}
		if ( 'options-media.php' === $pagenow || empty( self::$settings['default_crop'] ) || ! is_array( self::$settings['default_crop'] ) ) {
			// Fail-fast, the media settings form needs the native crop option, or there are no positions.
			return;
		}

		foreach ( self::$settings['default_crop'] as $name => $position ) {
			if ( empty( $position ) || ! is_string( $position ) || ! is_string( $name ) ) {
				continue;
			}

			if ( isset( $_wp_additional_image_sizes[ $name ] ) ) {
				if ( ! empty( $_wp_additional_image_sizes[ $name ]['crop'] ) ) {
					$_wp_additional_image_sizes[ $name ]['crop'] = \SIRSC\Helper\crop_string_to_array( $position ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
				}
			} elseif ( in_array( $name, [ 'thumbnail', 'medium', 'medium_large', 'large' ], true ) ) {
				add_filter( 'option_' . $name . '_crop', function ( $value ) use ( $position ) {
					return empty( $value ) ? $value : \SIRSC\Helper\crop_string_to_array( $position );
				} );
			}
		}
	}

	/**
	 * Maybe register the image sizes.
	 */
	public static function maybe_register_custom_image_sizes() {
		$all = maybe_unserialize( get_option( 'sirsc_use_custom_image_sizes' ) );
		if ( empty( $all['sizes'] ) ) {
			// Fail-fast, no custom image sizes registered.
			return;
		} else {
			foreach ( $all['sizes'] as $i => $value ) {
				if ( ! empty( $value['name'] ) && is_scalar( $value['name'] )
					&& ( ! empty( $value['width'] ) || ! empty( $value['height'] ) ) ) {
					$crop = ( ! empty( $value['crop'] ) ) ? true : false;
					add_image_size( $value['name'], (int) $value['width'], (int) $value['height'], $crop );
				}
			}
		}
	}

	/**
	 * Get all available image sizes with their info.
	 *
	 * @return array
	 */
	public static function assess_all_wp_sizes() {
		$sizes = [];
		if ( function_exists( 'wp_get_registered_image_subsizes' ) ) {
			$sizes = wp_get_registered_image_subsizes();
		} else {
			$names = get_intermediate_image_sizes();
			$added = wp_get_additional_image_sizes();
			foreach ( $names as $name ) {
				if ( isset( $added[ $name ] ) ) {
					$sizes[ $name ] = $added[ $name ];
				} else {
					$sizes[ $name ] = [
						'width'  => (int) get_option( $name . '_size_w' ),
						'height' => (int) get_option( $name . '_size_h' ),
						'crop'   => (int) get_option( $name . '_crop' ),
					];
				}
			}
		}
		return $sizes;
	}

	/**
	 * Exclude globally the image sizes selected in the settings from being generated on upload.
	 *
	 * @param array $sizes         The computed image sizes.
	 * @param array $metadata      The image metadata.
	 * @param int   $attachment_id Attachment post ID (available since WP 5.3).
	 * @return array
	 */
	public static function filter_ignore_global_image_sizes( $sizes, $metadata = [], $attachment_id = 0 ) {
		$sizes = self::assess_all_wp_sizes();
		if ( (int) $attachment_id > 0 ) {
			// Apply the settings of the post type (and the custom rules) of this attachment, not only the global ones.
			self::load_settings_for_post_id( (int) $attachment_id );
		}
		if ( ! empty( self::$settings['complete_global_ignore'] ) ) {
			foreach ( self::$settings['complete_global_ignore'] as $s ) {
				if ( isset( $sizes[ $s ] ) ) {
					unset( $sizes[ $s ] );
				} else {
					$k = array_keys( $sizes, $s, true );
					if ( ! empty( $k[0] ) ) {
						unset( $sizes[ $k[0] ] );
					}
				}
			}
		}

		// Fail-fast: if none of the remaining sizes declare width or height, there is nothing to generate.
		$has_dimensions = false;
		foreach ( $sizes as $size_data ) {
			if ( ! empty( $size_data['width'] ) || ! empty( $size_data['height'] ) ) {
				$has_dimensions = true;
				break;
			}
		}
		if ( ! $has_dimensions ) {
			return [];
		}

		$sizes = self::filter_some_more_based_on_metadata( $sizes, $metadata, (int) $attachment_id );

		// Core crops from the center, unless the size has a crop position: set the default one saved in the settings, so the files made by
		// core (upload, replace image, wp_generate_attachment_metadata) have the same crop as the ones made by the plugin.
		foreach ( $sizes as $name => $info ) {
			if ( is_array( $info ) && ! empty( $info['crop'] ) && ! empty( self::$settings['default_crop'][ $name ] ) ) {
				$sizes[ $name ]['crop'] = \SIRSC\Helper\crop_string_to_array( self::$settings['default_crop'][ $name ] );
			}
		}

		return $sizes;
	}

	/**
	 * Filter the sizes based on the metadata.
	 *
	 * @param array $sizes         Images sizes.
	 * @param array $metadata      Uploaded image metadata.
	 * @param int   $attachment_id Attachment post ID (available since WP 5.3; 0 on older WP).
	 * @return array
	 */
	public static function filter_some_more_based_on_metadata( $sizes, $metadata = [], $attachment_id = 0 ) {
		if ( empty( $metadata['file'] ) ) {
			// Fail-fast, no upload.
			return $sizes;
		} else {
			if ( ! empty( $metadata['sizes'] ) ) {
				foreach ( $metadata['sizes'] as $key => $value ) {
					unset( $sizes[ $key ] );
					if ( in_array( $key, $sizes, true ) ) {
						$sizes = array_diff( $sizes, [ $key ] );
					}
				}
			}
			if ( empty( $sizes ) ) {
				return [];
			}
		}

		if ( $attachment_id > 0 ) {
			// WP 5.3+: attachment ID is passed directly by core — no DB query needed.
			self::load_settings_for_post_id( $attachment_id );
		} else {
			// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_key
			// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			$args = [
				'meta_key'       => '_wp_attached_file',
				'meta_value'     => $metadata['file'],
				'post_status'    => 'any',
				'post_type'      => 'attachment',
				'posts_per_page' => 1,
				'fields'         => 'ids',
			];
			$post = new WP_Query( $args );
			if ( ! empty( $post->posts[0] ) ) {
				$attachment_id = $post->posts[0];
				self::load_settings_for_post_id( $attachment_id );
			}
			wp_reset_postdata();
		}

		if ( ! empty( self::$settings['restrict_sizes_to_these_only'] ) ) {
			foreach ( $sizes as $s => $v ) {
				if ( ! in_array( $s, self::$settings['restrict_sizes_to_these_only'], true ) ) {
					unset( $sizes[ $s ] );
				}
			}
		}

		return $sizes;
	}

	/**
	 * Returns an array of all the native image sizes.
	 *
	 * @return array
	 */
	public static function get_native_image_sizes() {
		return self::$wp_native_sizes;
	}

	/**
	 * Return `getimagesize()` result for a file, caching the result for the duration of the request.
	 *
	 * During a single upload all N subsizes call `image_editor()` with the same source file.
	 * Caching by path avoids redundant disk reads; the cache is only request-scoped so there
	 * is no risk of stale data across separate requests.
	 *
	 * @param  string $file Absolute path to the image file.
	 * @return array|false
	 */
	public static function cached_getimagesize( string $file ) {
		static $cache = [];
		if ( ! isset( $cache[ $file ] ) ) {
			$cache[ $file ] = @getimagesize( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		return $cache[ $file ];
	}

	/**
	 * Image size as it is displayed: the width and height are swapped when the EXIF orientation turns the image by 90 degrees
	 * (the image editor rotates the pixels before resizing, so the sub-sizes must be computed on the rotated dimensions).
	 *
	 * @param  string $file The file path.
	 * @return array|false
	 */
	public static function cached_displayed_imagesize( string $file ) {
		static $cache = [];
		if ( ! isset( $cache[ $file ] ) ) {
			$size = self::cached_getimagesize( $file );
			if ( ! empty( $size[0] ) && ! empty( $size[1] ) && is_callable( 'exif_read_data' ) && IMAGETYPE_JPEG === ( $size[2] ?? 0 ) ) {
				$exif = @exif_read_data( $file, 'IFD0' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				if ( ! empty( $exif['Orientation'] ) && in_array( (int) $exif['Orientation'], [ 5, 6, 7, 8 ], true ) ) {
					$tmp     = $size[0];
					$size[0] = $size[1];
					$size[1] = $tmp;
					$size[3] = 'width="' . $size[0] . '" height="' . $size[1] . '"';
				}
			}
			$cache[ $file ] = $size;
		}
		return $cache[ $file ];
	}

	/**
	 * Returns an array of all the image sizes registered in the application.
	 *
	 * The full list is built once per request and cached in a static variable.
	 * Image sizes are registered at init and do not change during a request.
	 *
	 * @param string $size Image size slug.
	 */
	public static function get_all_image_sizes( $size = '' ) {
		global $_wp_additional_image_sizes;

		static $all_sizes_cache = null;
		if ( null === $all_sizes_cache ) {
			$sizes = [];

			// WooCommerce narrows the list of the intermediate sizes while it generates one of its own sizes. This
			// list is cached for the whole request, so it must not be built from that temporary list (otherwise the
			// other sizes look unregistered until the end of the request).
			$wc_narrow = [ 'WC_Regenerate_Images', 'adjust_intermediate_image_sizes' ];
			$wc_prio   = has_filter( 'intermediate_image_sizes', $wc_narrow );
			if ( false !== $wc_prio ) {
				remove_filter( 'intermediate_image_sizes', $wc_narrow, $wc_prio );
			}
			$registered = get_intermediate_image_sizes();
			if ( false !== $wc_prio ) {
				add_filter( 'intermediate_image_sizes', $wc_narrow, $wc_prio );
			}

			// Create the full array with sizes and crop info.
			foreach ( $registered as $_size ) {
				if ( in_array( $_size, self::$wp_native_sizes, true ) ) {
					$sizes[ $_size ]['width']  = get_option( $_size . '_size_w' );
					$sizes[ $_size ]['height'] = get_option( $_size . '_size_h' );
					$sizes[ $_size ]['crop']   = (bool) get_option( $_size . '_crop' );
				} elseif ( isset( $_wp_additional_image_sizes[ $_size ] ) ) {
					$sizes[ $_size ] = [
						'width'  => $_wp_additional_image_sizes[ $_size ]['width'],
						'height' => $_wp_additional_image_sizes[ $_size ]['height'],
						'crop'   => $_wp_additional_image_sizes[ $_size ]['crop'],
					];
				}
			}

			// Strip any entries with empty names (defensive).
			$clean = [];
			foreach ( $sizes as $name => $details ) {
				if ( ! empty( $name ) ) {
					$clean[ $name ] = $details;
				}
			}
			$all_sizes_cache = $clean;
		}

		if ( ! empty( $size ) && is_scalar( $size ) ) {
			return $all_sizes_cache[ $size ] ?? false;
		}

		return $all_sizes_cache;
	}

	/**
	 * Returns an array of all the image sizes registered in the application filtered by the plugin settings and for a specified image size name.
	 *
	 * @param  string $size   Image size slug.
	 * @param  bool   $strict True if needs to return only the strict available from settings.
	 * @return array|bool
	 */
	public static function get_all_image_sizes_plugin( $size = '', $strict = false ) {
		$sizes = self::get_all_image_sizes( $size );
		if ( ! is_array( $sizes ) ) {
			// The requested size is not registered (e.g. a size that was removed but still used in some settings).
			$sizes = [];
		}
		$init = $sizes;
		if ( ! empty( self::$settings['exclude'] ) ) {
			$new_sizes = [];
			foreach ( $sizes as $k => $si ) {
				if ( ! in_array( $k, self::$settings['exclude'], true ) ) {
					$new_sizes[ $k ] = $si;
				}
			}
			$sizes = $new_sizes;
		}
		if ( true === $strict ) {
			if ( ! empty( self::$settings['complete_global_ignore'] ) ) {
				foreach ( self::$settings['complete_global_ignore'] as $ignored ) {
					unset( $sizes[ $ignored ] );
				}
			}
			if ( ! empty( self::$settings['restrict_sizes_to_these_only'] ) ) {
				foreach ( $init as $s => $v ) {
					if ( ! in_array( $s, self::$settings['restrict_sizes_to_these_only'], true ) ) {
						unset( $sizes[ $s ] );
					} else {
						$sizes[ $s ] = $v;
					}
				}
			}
		}

		if ( $size ) { // Get only 1 size if found.
			if ( isset( self::$subsizes_info[ $size ] ) ) {
				// Pick it from the list.
				return self::$subsizes_info[ $size ];
			} elseif ( isset( $sizes['width'] ) && isset( $sizes['height'] ) && isset( $sizes['crop'] ) ) {
				// This must be the requested size.
				return $sizes;
			} else {
				return false;
			}
		}

		return $sizes;
	}

	/**
	 * Returns registered subsizes info.
	 *
	 * @param  string $one    Subsize name.
	 * @param  bool   $usable True if needs to return only the strict available from settings.
	 * @return array
	 */
	public static function get_subsizes_info( $one = '', $usable = false ) {
		if ( empty( self::$subsizes_info ) ) {
			$sizes = self::get_all_image_sizes();
			$init  = $sizes;
			if ( ! empty( self::$settings['exclude'] ) ) {
				$new_sizes = [];
				foreach ( $sizes as $k => $si ) {
					if ( ! in_array( $k, self::$settings['exclude'], true ) ) {
						$new_sizes[ $k ] = $si;
					}
				}
				$sizes = $new_sizes;
			}
			if ( ! empty( self::$settings['restrict_sizes_to_these_only'] ) ) {
				// A rule that restricts the sizes (including the featured image sizes) overrides the excluded sizes.
				foreach ( self::$settings['restrict_sizes_to_these_only'] as $restricted ) {
					if ( isset( $init[ $restricted ] ) ) {
						$sizes[ $restricted ] = $init[ $restricted ];
					}
				}
			}
			if ( true === $usable ) {
				if ( ! empty( self::$settings['complete_global_ignore'] ) ) {
					foreach ( self::$settings['complete_global_ignore'] as $ignored ) {
						unset( $sizes[ $ignored ] );
					}
				}
				if ( ! empty( self::$settings['restrict_sizes_to_these_only'] ) ) {
					foreach ( $init as $s => $v ) {
						if ( ! in_array( $s, self::$settings['restrict_sizes_to_these_only'], true ) ) {
							unset( $sizes[ $s ] );
						} else {
							$sizes[ $s ] = $v;
						}
					}
				}
			}

			if ( ! empty( $sizes ) ) {
				foreach ( $sizes as $name => $info ) {
					$position = 'cc';
					if ( ! empty( $info['crop'] ) && ! empty( self::$settings['default_crop'][ $name ] ) ) {
						$position = self::$settings['default_crop'][ $name ];
					}

					$quality = 0;
					if ( ! empty( self::$settings['default_quality'][ $name ] ) ) {
						$quality = (int) self::$settings['default_quality'][ $name ];
					}

					$sizes[ $name ]['name']     = $name;
					$sizes[ $name ]['quality']  = $quality;
					$sizes[ $name ]['position'] = $position;
				}
			}

			self::$subsizes_info = $sizes;
		}

		if ( $one ) { // Get only 1 subsize if found.
			if ( isset( self::$subsizes_info[ $one ] ) ) {
				// Pick it from the list.
				return self::$subsizes_info[ $one ];
			} else {
				return [];
			}
		}

		return self::$subsizes_info;
	}

	/**
	 * Assess the background errors.
	 *
	 * @param string $message Error message.
	 * @param array  $error   The error array.
	 * @return string
	 */
	public static function assess_background_errors( $message, $error ) {
		if ( ! empty( $error ) || ! empty( $message ) ) {
			if ( ! empty( $error['message'] ) && substr_count( $error['message'], 'memor' ) ) {

				$monitor = get_option( 'sirsc_monitor_errors', [] );
				if ( empty( $monitor['error'] ) ) {
					$monitor['error'] = [];
				}
				if ( empty( $monitor['schedule'] ) ) {
					$monitor['schedule'] = [];
				}
				if ( ! empty( $monitor['schedule'] ) ) {
					$keys = array_keys( $monitor['schedule'] );
					$id   = $keys[ count( $keys ) - 1 ];

					$monitor['error'][ $id ] = $monitor['schedule'][ $id ] . ' ' . trim( $message . ' ' . $error['message'] );
				}

				update_option( 'sirsc_monitor_errors', $monitor, false );
			}
		}
		return $message;
	}

	/**
	 * Maybe execute the options update if the nonce is valid, then redirect.
	 */
	public static function maybe_save_settings() {
		$notice = get_option( 'sirsc_settings_updated' );
		if ( ! empty( $notice ) ) {
			add_action( 'admin_notices', '\SIRSC\Admin\\on_settings_update_notice', 10 );
			delete_option( 'sirsc_settings_updated' );
		}

		$nonce = filter_input( INPUT_POST, '_sirsc_settings_nonce', FILTER_DEFAULT );
		if ( empty( $nonce ) ) {
			return;
		}
		if ( ! empty( $nonce ) ) {
			if ( ! wp_verify_nonce( $nonce, '_sirsc_settings_save' ) || ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Action not allowed.', 'sirsc' ), esc_html__( 'Security Breach', 'sirsc' ) );
			}

			$data = filter_input( INPUT_POST, 'sirsc', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );
			if ( ! empty( $data['trigger'] ) ) {
				if ( 'sirsc-settings-advanced-rules' === $data['trigger'] ) {
					// Custom rules update.
					self::maybe_update_user_custom_rules();
					self::get_default_user_custom_rules();

				} else {
					// Save the general settings.
					self::maybe_save_general_settings();
					self::$settings = get_option( 'sirsc_settings', [] );
				}
			}

			$is_ajax = filter_input( INPUT_POST, 'sirsc_autosubmit_save', FILTER_DEFAULT );
			if ( ! empty( $is_ajax ) ) {
				wp_die();
				die();
			}
		}
	}

	/**
	 * Get settings list.
	 *
	 * @return array
	 */
	public static function get_settings_list(): array {
		$settings = [
			'exclude'                   => [],
			'unavailable'               => [],
			'force_original_to'         => '',
			'complete_global_ignore'    => [],
			'placeholders'              => [],
			'default_crop'              => [],
			'default_quality'           => [],
			'enable_perfect'            => false,
			'enable_upscale'            => false,
			'enable_sharpen'            => false,
			'disable_client_side_media' => false,
			'regenerate_missing'        => false,
			'disable_woo_thregen'       => false,
			'sync_settings_ewww'        => false,
			'listing_tiny_buttons'      => true,
			'actions_for_upload_cap'    => false,
			'force_size_choose'         => false,
			'leave_settings_behind'     => true,
			'listing_show_summary'      => false,
			'media_grid_buttons'        => true,
			'regenerate_only_featured'  => false,
			'bulk_actions_descending'   => true,
			'enable_debug_log'          => false,
			'disable_verbose_log'       => false,
			'cron_bulk_execution'       => false,
			'cron_batch_regenerate'     => 30,
			'cron_batch_cleanup'        => 30,
		];
		return $settings;
	}

	/**
	 * Get settings list.
	 *
	 * @param string $cpt Post type.
	 * @return array
	 */
	public static function prepare_settings_list( $cpt = '' ): array {
		$list            = self::get_settings_list();
		$global_settings = maybe_unserialize( get_option( 'sirsc_settings' ) );
		$global_settings = wp_parse_args( $global_settings, $list );

		if ( ! empty( $cpt ) ) {
			$common       = self::common_settings();
			$cpt_settings = maybe_unserialize( get_option( 'sirsc_settings_' . $cpt ) );
			$cpt_settings = wp_parse_args( $cpt_settings, $list );
			$cpt_settings = array_merge( $cpt_settings, $common['values'] );
			return $cpt_settings;
		}

		return $global_settings;
	}

	/**
	 * Get common settings.
	 *
	 * @return array
	 */
	public static function common_settings(): array {
		$list = [
			'placeholders',
			'disable_woo_thregen',
			'sync_settings_ewww',
			'listing_tiny_buttons',
			'actions_for_upload_cap',
			'leave_settings_behind',
			'media_grid_buttons',
			'force_size_choose',
			'listing_show_summary',
			'enable_debug_log',
			'cron_bulk_execution',
			'cron_batch_regenerate',
			'cron_batch_cleanup',
			'bulk_actions_descending',
			'disable_client_side_media',
		];

		$settings = maybe_unserialize( get_option( 'sirsc_settings' ) );
		$common   = [];
		if ( ! empty( $list ) ) {
			foreach ( $list as $item ) {
				if ( isset( $settings[ $item ] ) ) {
					$common[ $item ] = $settings[ $item ];
				}
			}
		}

		return [
			'list'   => $list,
			'values' => $common,
		];
	}

	/**
	 * Execute the update of the general settings.
	 */
	public static function maybe_save_general_settings() {
		$nonce = filter_input( INPUT_POST, '_sirsc_settings_nonce', FILTER_DEFAULT );
		if ( empty( $nonce ) ) {
			return;
		}

		if ( ! empty( $nonce ) ) {
			if ( ! wp_verify_nonce( $nonce, '_sirsc_settings_save' ) || ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Action not allowed.', 'sirsc' ), esc_html__( 'Security Breach', 'sirsc' ) );
			}
		}

		$to_update = filter_input( INPUT_POST, '_sirsc_settings_submit', FILTER_DEFAULT );
		if ( ! empty( $to_update ) ) {
			$settings = self::get_settings_list();
			$data     = map_deep( (array) filter_input( INPUT_POST, 'sirsc', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY ), 'sanitize_text_field' );
			if ( ! empty( $data['trigger'] ) ) {
				if ( 'sirsc-settings-reset' === $data['trigger'] ) {
					$list = get_option( 'sirsc_types_options' );
					if ( ! empty( $list ) && is_array( $list ) ) {
						foreach ( $list as $item ) {
							delete_option( 'sirsc_settings_' . $item );
						}
					}
					delete_option( 'sirsc_settings' );
					delete_option( 'sirsc_user_custom_rules' );
					delete_option( 'sirsc_user_custom_rules_usable' );

					\SIRSC\mark_updated_settings();

					$settings       = self::get_settings_list();
					self::$settings = $settings;
					update_option( 'sirsc_settings', $settings );

					\SIRSC\Cron\maybe_remove_tasks();
					wp_die();
				} elseif ( 'sirsc-settings-cancel-crons' === $data['trigger'] ) {
					\SIRSC\Cron\maybe_remove_tasks();
					wp_die();
				}
			}

			if ( ! empty( $data['placeholders'] ) ) {
				if ( 'force_global' === $data['placeholders'] ) {
					$settings['placeholders']['force_global'] = 1;
				} elseif ( 'only_missing' === $data['placeholders'] ) {
					$settings['placeholders']['only_missing'] = 1;
				}

				if ( $settings['placeholders'] !== self::$settings['placeholders'] ) {
					\SIRSC\Placeholder\regenerate_all_placeholders();
				}
			}

			$post_types = ( ! empty( $data['post_types'] ) && is_string( $data['post_types'] ) ) ? sanitize_key( $data['post_types'] ) : '';

			if ( ! empty( $data['global_ignore'] ) ) {
				$settings['complete_global_ignore'] = array_keys( $data['global_ignore'] );
			}
			if ( ! empty( $data['force_original'] ) ) {
				$settings['force_original_to'] = $data['force_original'];
			}
			if ( ! empty( $data['exclude_size'] ) ) {
				$settings['exclude'] = array_keys( $data['exclude_size'] );
			}
			if ( ! empty( $data['unavailable_size'] ) ) {
				$settings['unavailable'] = array_keys( $data['unavailable_size'] );
			}
			if ( ! empty( $data['default_crop'] ) ) {
				$settings['default_crop'] = $data['default_crop'];
			}
			if ( ! empty( $data['default_quality'] ) ) {
				$settings['default_quality'] = $data['default_quality'];
			}

			$bool = [ 'enable_perfect', 'enable_upscale', 'enable_sharpen', 'disable_client_side_media', 'regenerate_missing', 'regenerate_only_featured', 'bulk_actions_descending', 'disable_woo_thregen', 'sync_settings_ewww', 'listing_tiny_buttons', 'actions_for_upload_cap', 'media_grid_buttons', 'listing_show_summary', 'force_size_choose', 'leave_settings_behind', 'enable_debug_log' ];
			foreach ( $bool as $opt ) {
				$settings[ $opt ] = ! empty( $data[ $opt ] );
			}

			if ( ! empty( $data['cron_bulk_execution'] ) ) {
				$settings['cron_bulk_execution']   = true;
				$settings['cron_batch_regenerate'] = ( ! empty( $data['cron_batch_regenerate'] ) )
					? (int) $data['cron_batch_regenerate']
					: 30;
				$settings['cron_batch_cleanup']    = ( ! empty( $data['cron_batch_cleanup'] ) )
					? (int) $data['cron_batch_cleanup']
					: 30;
			} else {
				// Unset the current tasks.
				\SIRSC\Cron\maybe_remove_tasks();
			}

			if ( ! empty( $post_types ) ) { // Specific post type.
				update_option( 'sirsc_settings_' . $post_types, $settings );
			} else { // General settings.
				update_option( 'sirsc_settings', $settings );
			}

			self::$settings = get_option( 'sirsc_settings', [] );
			\SIRSC\mark_updated_settings();

			\SIRSC\Placeholder\regenerate_all_placeholders();
			$is_ajax = ( ! empty( $data['is-ajax'] ) ) ? true : false;
			if ( ! $is_ajax ) {
				wp_safe_redirect( self::$plugin_url );
				exit;
			} else {
				wp_die();
			}
		}
	}

	/**
	 * Maybe execute the update of custom rules.
	 */
	public static function maybe_update_user_custom_rules() {
		$nonce = filter_input( INPUT_POST, '_sirsc_settings_nonce', FILTER_DEFAULT );
		if ( empty( $nonce ) ) {
			return;
		}

		if ( ! empty( $nonce ) ) {
			if ( ! wp_verify_nonce( $nonce, '_sirsc_settings_save' ) || ! current_user_can( 'manage_options' ) ) {
				wp_die( esc_html__( 'Action not allowed.', 'sirsc' ), esc_html__( 'Security Breach', 'sirsc' ) );
			}
		}

		self::get_default_user_custom_rules();
		$unattached = false;

		$data    = filter_input( INPUT_POST, 'sirsc', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY );
		$urules  = map_deep( (array) filter_input( INPUT_POST, '_user_custom_rule', FILTER_DEFAULT, FILTER_REQUIRE_ARRAY ), 'sanitize_text_field' );
		$ucrules = [];
		foreach ( self::$user_custom_rules as $k => $v ) {
			if ( isset( $urules[ $k ] ) ) {
				if ( 'unattached' === $v['type'] ) {
					if ( $unattached ) {
						continue;
					}
					$unattached = true;
				}
				$ucrules[ $k ] = ( ! empty( $urules[ $k ] ) && is_array( $urules[ $k ] ) ) ? $urules[ $k ] : '';
			}
		}

		foreach ( $ucrules as $k => $v ) {
			if ( ! empty( $v['type'] ) && ! empty( $v['original'] ) ) {
				if ( empty( $v['only'] ) || ! is_array( $v['only'] ) ) {
					$v['only'] = [];
				}
				if ( empty( $v['forfeatured'] ) || ! is_array( $v['forfeatured'] ) ) {
					$v['forfeatured'] = [];
				}
				if ( ! empty( $v['only'] ) ) {
					$ucrules[ $k ]['only'] = $v['only'];
				} elseif ( '**full**' !== $v['original'] ) {
					$ucrules[ $k ]['only'] = [ $v['original'] ];
				}
				if ( '**full**' !== $v['original'] ) {
					$ucrules[ $k ]['only'] = array_merge( $ucrules[ $k ]['only'], [ $v['original'] ] );
				}
				if ( ! empty( $ucrules[ $k ]['only'] ) ) {
					$ucrules[ $k ]['only'] = array_unique( array_diff( $ucrules[ $k ]['only'], [ '**full**' ] ) );
				}
				if ( ! empty( $ucrules[ $k ]['forfeatured'] ) ) {
					$ucrules[ $k ]['forfeatured'] = array_unique( array_diff( $ucrules[ $k ]['forfeatured'], [ '**full**' ] ) );
				}
			}
		}

		$ucrules = self::update_user_custom_rules_priority( $ucrules );
		update_option( 'sirsc_user_custom_rules', $ucrules );

		$usable_crules = [];
		foreach ( $ucrules as $key => $val ) {
			if ( ! empty( $val['type'] ) && isset( $val['value'] )
				&& ! empty( $val['original'] ) && ( ! empty( $val['only'] ) || ! empty( $val['forfeatured'] ) )
				&& empty( $val['suppress'] ) ) {
				$usable_crules[] = $val;
			}
		}

		$usable_crules = self::update_user_custom_rules_priority( $usable_crules );
		update_option( 'sirsc_user_custom_rules_usable', $usable_crules );

		self::$user_custom_rules_usable = $usable_crules;
		\SIRSC\mark_updated_settings();

		$is_ajax = ( ! empty( $data['is-ajax'] ) ) ? true : false;
		if ( ! $is_ajax ) {
			wp_safe_redirect( admin_url( 'admin.php?page=image-regenerate-select-crop-rules' ) );
			exit;
		} else {
			wp_die();
		}
	}

	/**
	 * Maybe re-order the custom rules options as priorities.
	 *
	 * @access public
	 * @static
	 * @param array $usable_crules The rules to be prioritized.
	 * @return array
	 */
	public static function update_user_custom_rules_priority( $usable_crules = [] ) {
		if ( ! empty( $usable_crules ) ) {
			// Put the rules in the priority order.
			$ucr = [];
			$c   = 0;

			// Collect the Unattached rules.
			foreach ( $usable_crules as $k => $rule ) {
				if ( 'unattached' === $rule['type'] ) {
					$ucr[ ++$c ] = $rule;
					unset( $usable_crules[ $k ] );
				}
			}
			// Collect the ID rules.
			foreach ( $usable_crules as $k => $rule ) {
				if ( 'ID' === $rule['type'] ) {
					$ucr[ ++$c ] = $rule;
					unset( $usable_crules[ $k ] );
				}
			}
			// Collect the post type rules.
			if ( ! empty( $usable_crules ) ) {
				foreach ( $usable_crules as $k => $rule ) {
					if ( 'post_type' === $rule['type'] ) {
						$ucr[ ++$c ] = $rule;
						unset( $usable_crules[ $k ] );
					}
				}
			}
			// Collect the post format rules.
			if ( ! empty( $usable_crules ) ) {
				foreach ( $usable_crules as $k => $rule ) {
					if ( 'post_format' === $rule['type'] ) {
						$ucr[ ++$c ] = $rule;
						unset( $usable_crules[ $k ] );
					}
				}
			}
			// Collect the post parent rules.
			if ( ! empty( $usable_crules ) ) {
				foreach ( $usable_crules as $k => $rule ) {
					if ( 'post_parent' === $rule['type'] ) {
						$ucr[ ++$c ] = $rule;
						unset( $usable_crules[ $k ] );
					}
				}
			}
			// Collect the tags rules.
			if ( ! empty( $usable_crules ) ) {
				foreach ( $usable_crules as $k => $rule ) {
					if ( 'post_tag' === $rule['type'] ) {
						$ucr[ ++$c ] = $rule;
						unset( $usable_crules[ $k ] );
					}
				}
			}
			// Collect the categories rules.
			if ( ! empty( $usable_crules ) ) {
				foreach ( $usable_crules as $k => $rule ) {
					if ( 'category' === $rule['type'] ) {
						$ucr[ ++$c ] = $rule;
						unset( $usable_crules[ $k ] );
					}
				}
			}
			// Collect the test of the taxonomies rules.
			if ( ! empty( $usable_crules ) ) {
				foreach ( $usable_crules as $k => $rule ) {
					$ucr[ ++$c ] = $rule;
					unset( $usable_crules[ $k ] );
				}
			}

			$usable_crules = $ucr;
		}

		return $usable_crules;
	}

	/**
	 * Custom image size names list in the media screen.
	 *
	 * @param  array $sizes_list Initial list of sizes.
	 * @return array
	 */
	public static function one_time_custom_image_size_names_choose( $sizes_list ) {
		// Expose all image sizes in the editor.
		return self::custom_image_size_names_choose( $sizes_list );
	}

	/**
	 * Custom image size names list in the media screen.
	 *
	 * @param  array $sizes_list Initial list of sizes.
	 * @return array
	 */
	public static function custom_image_size_names_choose( $sizes_list ) {
		$initial = $sizes_list;
		$sizes   = get_intermediate_image_sizes();
		if ( empty( $sizes ) ) {
			return $sizes_list;
		}

		$all_ims  = array_filter( $sizes );
		$override = false;

		if ( ! empty( self::$settings['complete_global_ignore'] ) ) {
			$override = true;
			foreach ( self::$settings['complete_global_ignore'] as $rem ) {
				// Remove from check the ignored sizes.
				$all_ims = array_diff( $all_ims, [ $rem ] );
			}
		}
		if ( ! empty( self::$settings['unavailable'] ) ) {
			$override = true;
			foreach ( self::$settings['unavailable'] as $rem ) {
				// Remove from check the unavailable sizes.
				$all_ims = array_diff( $all_ims, [ $rem ] );
			}
		}
		if ( true === $override || ! empty( self::$settings['force_size_choose'] ) ) {
			if ( ! empty( $all_ims ) ) {
				$sizes_list = [];
				foreach ( $all_ims as $value ) {
					if ( ! empty( $value ) ) {
						if ( ! empty( $initial[ $value ] ) ) {
							// Re-use the title from the initial array.
							$sizes_list[ $value ] = $initial[ $value ];
						} else {
							// Add this to the list of available sizes in the media screen.
							$sizes_list[ $value ] = ucwords( str_replace( '-', ' ', str_replace( '_', ' ', $value ) ) );
						}
					}
				}
				if ( ! empty( $initial['full'] ) ) {
					$sizes_list['full'] = $initial['full'];
				}
			} else {
				// Fall-back to the minimal.
				$sizes_list = [ 'thumbnail' => $initial['thumbnail'] ];
				if ( ! empty( $initial['full'] ) ) {
					$sizes_list['full'] = $initial['full'];
				}
			}
		}

		if ( ! empty( self::$user_custom_rules_usable ) ) {
			$must = wp_list_pluck( self::$user_custom_rules_usable, 'only' );
			if ( ! empty( $must ) ) {
				$should = [];
				foreach ( $must as $items ) {
					$should = array_merge( $should, $items );
				}
				$should = array_unique( $should );
				foreach ( $should as $slug ) {
					if ( empty( $sizes_list[ $slug ] ) ) {
						$sizes_list[ $slug ] = ucwords( str_replace( '_', ' ', $slug ) );
					}
				}
			}
		}

		return $sizes_list;
	}

	/**
	 * Append the images sizes that are marked in the custom rules to be used also in the editor.
	 *
	 * @param  array                   $editor_settings      Editor settings.
	 * @param  WP_Block_Editor_Context $block_editor_context Block editor context.
	 * @return array
	 */
	public static function custom_image_size_names_choose_blocks( $editor_settings, $block_editor_context ) {
		if ( ! empty( $block_editor_context->post ) ) {
			self::hook_upload_extra_rules(
				0,
				'',
				$block_editor_context->post->ID ?? 0,
				$block_editor_context->post->post_type ?? ''
			);
			if ( ! empty( self::$settings['restrict_sizes_to_these_only'] ) ) {
				$list = wp_list_pluck( $editor_settings['imageSizes'], 'slug' );
				foreach ( self::$settings['restrict_sizes_to_these_only'] as $slug ) {
					if ( ! in_array( $slug, $list, true ) ) {
						$editor_settings['imageSizes'][] = [
							'slug' => $slug,
							'name' => ucwords( str_replace( '_', ' ', $slug ) ),
						];
					}
				}
			}
		}

		return $editor_settings;
	}

	/**
	 * Load the settings for a post ID (by parent post type).
	 *
	 * Within a single request, settings are stable per attachment ID. The
	 * static guard prevents redundant option reads and filter calls when the
	 * same attachment is processed multiple times (e.g., once per subsize).
	 *
	 * @param int $post_id The post ID.
	 */
	public static function load_settings_for_post_id( $post_id = 0 ) {
		if ( $post_id > 0 && (int) $post_id === self::$settings_loaded_for ) {
			return;
		}
		if ( $post_id > 0 ) {
			self::$settings_loaded_for = (int) $post_id;
		}

		// Start from the global settings: the rules that were applied for the previous attachment (restricted sizes, the sizes added to the
		// ignore list, the forced original) must not carry over, e.g. when a command or a bulk action goes through many attachments.
		self::$settings               = [];
		self::$subsizes_info          = [];
		self::$matched_featured_sizes = [];
		self::get_post_type_settings( '' );

		$post = get_post( $post_id );
		if ( ! empty( $post->post_parent ) ) {
			$pt = get_post_type( $post->post_parent );
			if ( ! empty( $pt ) && ( 'attachment' === $post->post_type || ! in_array( $post->post_type, self::$exclude_post_type, true ) ) ) {
				self::get_post_type_settings( $pt );
			}
			self::hook_upload_extra_rules( $post_id, $post->post_type, $post->post_parent, $pt );
		} elseif ( ! empty( $post->post_type )
			&& ! in_array( $post->post_type, self::$exclude_post_type, true ) ) {
			self::get_post_type_settings( $post->post_type );
			self::hook_upload_extra_rules( $post_id, $post->post_type, 0, '' );
		} elseif ( 'attachment' === $post->post_type ) {
			self::hook_upload_extra_rules( $post_id, $post->post_type, $post->post_parent );
		}

		if ( empty( self::$settings ) ) {
			// Get the general settings.
			self::get_post_type_settings( '' );
		}
	}

	/**
	 * Attempts to override the settings for a single media file.
	 *
	 * @param int    $id          Attachment post ID.
	 * @param string $type        Attachment post type.
	 * @param int    $parent_id   Attachment post parent ID.
	 * @param string $parent_type Attachment post parent type.
	 */
	public static function hook_upload_extra_rules( $id, $type = '', $parent_id = 0, $parent_type = '' ) {
		if ( empty( self::$settings ) ) {
			self::$settings = get_option( 'sirsc_settings', [] );
		}

		if ( ! isset( self::$settings['force_original_to'] ) ) {
			self::$settings['force_original_to'] = '';
		}
		if ( ! isset( self::$settings['complete_global_ignore'] ) ) {
			self::$settings['complete_global_ignore'] = [];
		}
		if ( ! isset( self::$settings['restrict_sizes_to_these_only'] ) ) {
			self::$settings['restrict_sizes_to_these_only'] = [];
		}

		// First, let's apply user custom rules if any are set.
		self::apply_user_custom_rules( $id, $type, $parent_id, $parent_type );

		// Allow to hook from external scripts and create your own upload rules.
		self::$settings = apply_filters( 'sirsc_custom_upload_rule', self::$settings, $id, $type, $parent_id, $parent_type );
	}

	/**
	 * Assess if an attachment is the featured image of a specified post.
	 *
	 * @param  int $attachment_id Attachment ID.
	 * @param  int $post_id       Post ID.
	 * @return bool
	 */
	public static function attachment_is_featured_image( $attachment_id = 0, $post_id = 0 ) {
		$post_featured_image = get_post_thumbnail_id( (int) $post_id );
		return (int) $post_featured_image === (int) $attachment_id;
	}

	/**
	 * Get the posts that use an attachment as featured image (cached per request).
	 *
	 * @param  int  $attachment_id Attachment ID.
	 * @param  bool $reset         Reset the cached value.
	 * @return array
	 */
	public static function get_posts_featuring_attachment( $attachment_id = 0, $reset = false ) {
		$info = self::get_featuring_info( $attachment_id, $reset );
		return $info['ids'];
	}

	/**
	 * Get the featured usage info of an attachment: the latest posts (max 20) and the total number of posts.
	 *
	 * The `meta_value` column is not indexed, so a lookup scans all the `_thumbnail_id` rows. To keep the listings fast, one
	 * grouped query resolves all the attachments of the current admin list page at once (cached per request).
	 *
	 * @param  int  $attachment_id Attachment ID.
	 * @param  bool $reset         Reset the cached value.
	 * @return array
	 */
	public static function get_featuring_info( $attachment_id = 0, $reset = false ) {
		global $wpdb, $wp_query;
		static $cache = [];

		$attachment_id = (int) $attachment_id;
		if ( $reset ) {
			unset( $cache[ $attachment_id ] );
		}

		if ( ! isset( $cache[ $attachment_id ] ) ) {
			$batch = [ $attachment_id ];
			if ( is_admin() && ! empty( $wp_query->posts ) && is_array( $wp_query->posts ) ) {
				// The attachments displayed in the current list page.
				$page_ids = array_map( 'intval', wp_list_pluck( $wp_query->posts, 'ID' ) );
				if ( in_array( $attachment_id, $page_ids, true ) ) {
					$batch = array_unique( array_merge( $batch, array_filter( $page_ids, function ( $i ) use ( $cache ) { // phpcs:ignore
						return ! isset( $cache[ $i ] );
					} ) ) );
				}
			}

			foreach ( $batch as $bid ) {
				$cache[ $bid ] = [
					'ids'   => [],
					'total' => 0,
				];
			}

			$holders = implode( ',', array_fill( 0, count( $batch ), '%s' ) );
			$rows    = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$wpdb->prepare( "SELECT meta_value AS aid, COUNT(*) AS total, SUBSTRING_INDEX( GROUP_CONCAT( post_id ORDER BY post_id DESC ), ',', 20 ) AS ids FROM {$wpdb->postmeta} WHERE meta_key = '_thumbnail_id' AND meta_value IN ( {$holders} ) GROUP BY meta_value", $batch ) // phpcs:ignore WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders -- the placeholders list is built from the number of batch IDs.
			);
			foreach ( (array) $rows as $row ) {
				$cache[ (int) $row->aid ] = [
					'ids'   => array_map( 'intval', explode( ',', (string) $row->ids ) ),
					'total' => (int) $row->total,
				];
			}
		}

		$info = $cache[ $attachment_id ];
		if ( ! empty( self::$pending_featuring[ $attachment_id ] ) ) {
			array_unshift( $info['ids'], (int) self::$pending_featuring[ $attachment_id ] );
			$info['ids'] = array_values( array_unique( $info['ids'] ) );
			++$info['total'];
		}

		return $info;
	}

	/**
	 * Check if a rule that sets sizes for the featured images matches a post that has the featured image.
	 *
	 * @param  array $val     Rule details.
	 * @param  int   $post_id The post that uses the image as featured.
	 * @return bool
	 */
	public static function featured_rule_matches_post( $val, $post_id ) {
		$value = explode( ',', str_replace( ' ', '', (string) $val['value'] ) );
		switch ( $val['type'] ) {
			case 'ID':
				return in_array( (int) $post_id, array_map( 'intval', $value ), true );
			case 'post_parent':
				return in_array( (int) wp_get_post_parent_id( $post_id ), array_map( 'intval', $value ), true );
			case 'post_type':
				return in_array( get_post_type( $post_id ), $value, true );
			case 'post_format':
				return in_array( get_post_format( $post_id ), $value, true );
			case 'post_tag':
				return has_tag( $value, $post_id );
			case 'category':
				return has_term( $value, 'category', $post_id );
			case 'unattached':
				return false;
			default:
				return ! empty( $val['type'] ) && taxonomy_exists( $val['type'] ) && has_term( $value, $val['type'], $post_id );
		}
	}

	/**
	 * Log the rule that matched for processing an attachment.
	 *
	 * @param int   $id          Attachment ID.
	 * @param array $val         Rule details.
	 * @param bool  $is_featured The rule is for a featured image.
	 */
	public static function log_the_matched_rule( $id, $val, $is_featured = false ) {
		$info = $val;
		unset( $info['original'] );
		if ( $is_featured ) {
			$info['sizes'] = $info['forfeatured'];
		} else {
			$info['sizes'] = $info['only'];
		}
		unset( $info['only'] );
		unset( $info['forfeatured'] );

		\SIRSC\Helper\debug( 'MATCHED RULE - ID ' . $id . ': ' . wp_json_encode( $info ), true, true );
	}

	/**
	 * Attempts to override the settings for a single media file.
	 *
	 * @param int    $id          Attachment post ID.
	 * @param string $type        Attachment post type.
	 * @param int    $parent_id   Attachment post parent ID.
	 * @param string $parent_type Attachment post parent type.
	 */
	public static function apply_user_custom_rules( $id, $type, $parent_id = 0, $parent_type = '' ) {
		if ( empty( self::$user_custom_rules_usable ) ) {
			// Fail-fast, no custom rule set.
			return;
		}

		if ( ! empty( $id ) ) {
			// An image that is used as featured image follows the featured rules, whatever the order of the rules (e.g. before an "unattached" rule).
			// The image can be the featured image of a post that is not its parent (e.g. reused from the library).
			$featuring_ids = self::get_posts_featuring_attachment( $id );
			if ( ! empty( $featuring_ids ) ) {
				foreach ( self::$user_custom_rules_usable as $val ) {
					if ( empty( $val['forfeatured'] ) ) {
						continue;
					}
					foreach ( $featuring_ids as $featuring_id ) {
						if ( self::featured_rule_matches_post( $val, $featuring_id ) ) {
							self::log_the_matched_rule( $id, $val, true );
							self::$settings               = self::custom_rule_to_settings_rules( self::$settings, $val, true );
							self::$matched_featured_sizes = array_values( array_diff( (array) $val['forfeatured'], [ '**full**' ] ) );
							return;
						}
					}
				}
			}
		}

		foreach ( self::$user_custom_rules_usable as $key => $val ) {
			$apply        = false;
			$image_par    = wp_get_post_parent_id( $id );
			$for_featured = false;
			$val['value'] = str_replace( ' ', '', $val['value'] );
			$val_array    = [];
			if ( isset( $val['value'] ) && in_array( $val['type'], [ 'ID', 'post_parent' ], true ) ) {
				$val_array = array_map( 'intval', explode( ',', $val['value'] ) );
			}

			switch ( $val['type'] ) {
				case 'unattached':
					// The unattached attachemnts.
					if ( 0 === (int) $image_par ) {
						$apply = true;
					}
					break;
				case 'ID':
					// This is the attachment parent id.
					if ( ! empty( $val['forfeatured'] ) && self::attachment_is_featured_image( $id, $image_par ) ) {
						if ( in_array( (int) $image_par, $val_array, true ) ) {
							$apply        = true;
							$for_featured = true;
						}
					} elseif ( in_array( (int) $parent_id, $val_array, true ) ) {
						$apply = true;
					}
					break;
				case 'post_parent':
					// This is the post parent.
					$par = wp_get_post_parent_id( $parent_id );
					if ( ! empty( $val['forfeatured'] ) && self::attachment_is_featured_image( $id, $par ) ) {
						if ( in_array( (int) $par, $val_array, true ) ) {
							$apply        = true;
							$for_featured = true;
						}
					} elseif ( in_array( (int) $par, $val_array, true ) ) {
						$apply = true;
					}
					break;
				case 'post_type':
					// This is the attachment parent type.
					if ( ! empty( $val['forfeatured'] ) && self::attachment_is_featured_image( $id, $image_par ) ) {
						$image_par_type = ( ! empty( $image_par ) ) ? get_post_type( $image_par ) : '';
						if ( in_array( $image_par_type, explode( ',', $val['value'] ), true ) ) {
							$apply        = true;
							$for_featured = true;
						}
					} elseif ( in_array( $parent_type, explode( ',', $val['value'] ), true ) ) {
						$apply = true;
					} elseif ( in_array( $type, explode( ',', $val['value'] ), true ) ) {
						$apply = true;
					}
					break;
				case 'post_format':
					// This is the post format.
					if ( ! empty( $val['forfeatured'] ) && self::attachment_is_featured_image( $id, $image_par ) ) {
						$image_par_format = ( ! empty( $image_par ) ) ? get_post_format( $image_par ) : '';
						if ( in_array( $image_par_format, explode( ',', $val['value'] ), true ) ) {
							$apply        = true;
							$for_featured = true;
						}
					} else {
						$format = get_post_format( $parent_id );
						if ( in_array( $format, explode( ',', $val['value'] ), true ) ) {
							$apply = true;
						}
					}
					break;
				case 'post_tag':
					// This is the post tag.
					if ( ! empty( $val['forfeatured'] ) && self::attachment_is_featured_image( $id, $image_par ) ) {
						if ( has_tag( explode( ',', $val['value'] ), $image_par ) ) {
							$apply        = true;
							$for_featured = true;
						}
					} elseif ( has_tag( explode( ',', $val['value'] ), $parent_id ) ) {
						$apply = true;
					}
					break;
				case 'category':
					// This is the post category.
					if ( ! empty( $val['forfeatured'] ) && self::attachment_is_featured_image( $id, $image_par ) ) {
						if ( has_term( explode( ',', $val['value'] ), 'category', $image_par ) ) {
							$apply        = true;
							$for_featured = true;
						}
					} elseif ( has_term( explode( ',', $val['value'] ), 'category', $parent_id ) ) {
						$apply = true;
					}
					break;
				default:
					// This is a taxonomy.
					if ( ! empty( $val['forfeatured'] ) && self::attachment_is_featured_image( $id, $image_par ) ) {
						if ( has_term( explode( ',', $val['value'] ), $val['type'], $image_par ) ) {
							$apply        = true;
							$for_featured = true;
						}
					} elseif ( has_term( explode( ',', $val['value'] ), $val['type'], $parent_id ) ) {
						$apply = true;
					}
					break;
			}

			if ( true === $apply ) {
				if ( ! empty( $id ) ) {
					self::log_the_matched_rule( $id, $val, $for_featured );
				}

				// The post matched the rule.
				self::$settings = self::custom_rule_to_settings_rules( self::$settings, $val, $for_featured );

				// Fail-fast, no need to iterate more through the rules to speed things up.
				return;
			}
		}

		// The post did not matched any of the cusom rule.
		// (get_post_type_settings() sets the settings itself, it does not return them).
		self::get_post_type_settings( ! empty( $parent_type ) ? $parent_type : $type );
	}

	/**
	 * Load the post type settings if available.
	 *
	 * @param string $post_type The post type.
	 */
	public static function get_post_type_settings( $post_type ) {
		$pt = '';
		if ( ! empty( $post_type ) && ( 'attachment' === $post_type || ! in_array( $post_type, self::$exclude_post_type, true ) ) ) {
			$pt = '_' . $post_type;
		}

		$list    = self::common_settings();
		$tmp_set = get_option( 'sirsc_settings' . $pt, [] );
		if ( ! empty( $tmp_set ) ) {
			if ( ! empty( $list['values'] ) ) {
				self::$settings = array_merge( $tmp_set, $list['values'] );
			} else {
				self::$settings = $tmp_set;
			}
		}
	}

	/**
	 * Override and returns the settings after apllying a rule.
	 *
	 * @param array $settings    The settings.
	 * @param array $rule        The rule.
	 * @param array $is_featured The rule is for featured image or not.
	 * @return array
	 */
	public static function custom_rule_to_settings_rules( $settings = [], $rule = [], $is_featured = false ) {
		if ( empty( $rule ) || ! is_array( $rule ) ) {
			// Fail-fast, no need to continue.
			return $settings;
		}

		if ( ! empty( $rule['original'] ) ) {
			if ( '**full**' === $rule['original'] ) {
				$settings['force_original_to'] = '';
			} else {
				// Force original.
				$settings['force_original_to'] = $rule['original'];

				// Let's remove it from the global ignore if it was previously set.
				$settings['complete_global_ignore'] = array_diff(
					$settings['complete_global_ignore'],
					[ $rule['original'] ]
				);
			}
		}

		if ( $is_featured ) {
			if ( ! empty( $rule['forfeatured'] ) && is_array( $rule['forfeatured'] ) ) {
				// Make sure we only generate these image sizes.
				$rule['forfeatured'] = array_diff( $rule['forfeatured'], [ '**full**' ] );

				$settings['restrict_sizes_to_these_only'] = $rule['forfeatured'];
				$settings['restrict_sizes_to_these_only'] = array_unique( $settings['restrict_sizes_to_these_only'] );

				// The sizes that the rule asks for are generated, even if they are in the global ignore list.
				$settings['complete_global_ignore'] = array_diff( $settings['complete_global_ignore'], $rule['forfeatured'] );

				if ( ! empty( $settings['default_quality'] ) ) {
					foreach ( $settings['default_quality'] as $s => $q ) {
						if ( ! in_array( $s, $rule['forfeatured'], true ) ) {
							array_push( $settings['complete_global_ignore'], $s );
						}
					}
				}

				$settings['complete_global_ignore'] = array_unique( $settings['complete_global_ignore'] );
			}
		} elseif ( ! empty( $rule['only'] ) && is_array( $rule['only'] ) ) {
			// Make sure we only generate these image sizes.
			$rule['only'] = array_diff( $rule['only'], [ '**full**' ] );

			$settings['restrict_sizes_to_these_only'] = $rule['only'];
			$settings['restrict_sizes_to_these_only'] = array_unique( $settings['restrict_sizes_to_these_only'] );

			// The sizes that the rule asks for are generated, even if they are in the global ignore list.
			$settings['complete_global_ignore'] = array_diff( $settings['complete_global_ignore'], $rule['only'] );
			if ( ! empty( $settings['default_quality'] ) ) {
				foreach ( $settings['default_quality'] as $s => $q ) {
					if ( ! in_array( $s, $rule['only'], true ) ) {
						array_push( $settings['complete_global_ignore'], $s );
					}
				}
			}

			$settings['complete_global_ignore'] = array_unique( $settings['complete_global_ignore'] );
		}

		return $settings;
	}

	/**
	 * Collect regenerate results.
	 *
	 * @param int    $id        Attachment ID.
	 * @param string $message   An intent or error message.
	 * @param string $type      The collect type (error|schedule).
	 * @param string $initiator The collect initiator.
	 */
	public static function collect_regenerate_results( $id, $message = '', $type = 'schedule', $initiator = 'regenerate' ) {
		$monitor = get_option( 'sirsc_monitor_errors', [] );
		if ( empty( $monitor['error'] ) ) {
			$monitor['error'] = [];
		}
		if ( empty( $monitor['schedule'] ) ) {
			$monitor['schedule'] = [];
		}

		if ( 'error' === $type ) {
			$monitor['error'][ $id ] = $message;
			\SIRSC\Debug\bulk_log_write( $message );
		} elseif ( 'success' === $type || 'info' === $type ) {
			if ( isset( $monitor['schedule'][ $id ] ) ) {
				unset( $monitor['schedule'][ $id ] );
			}
		} else {
			$monitor['schedule'][ $id ] = $message;
		}
		$monitor['initiator'] = $initiator;
		update_option( 'sirsc_monitor_errors', $monitor, false );
	}

	/**
	 * Output bulk message regenerate original too small.
	 *
	 * @param string $name File name.
	 * @param array  $upls Upload info array.
	 */
	public static function output_bulk_message_regenerate_success( $name, $upls ) {
		$fname = str_replace( trailingslashit( $upls['basedir'] ), '', $name );
		$fname = str_replace( trailingslashit( $upls['baseurl'] ), '', $fname );
		echo wp_kses_post( '<b class="dashicons dashicons-yes-alt"></b> ' . $fname );
	}

	/**
	 * Assess original vs target.
	 *
	 * @param  array  $image The attachment meta.
	 * @param  array  $sval  The intended image size details.
	 * @param  string $sname The intended image size name.
	 * @return bool
	 */
	public static function assess_original_vs_target( $image = [], $sval = [], $sname = '' ) {
		if ( empty( $image ) || empty( $sval ) ) {
			return false;
		}
		if ( ! empty( $image ) && ! empty( $sval ) ) {
			if ( ! empty( $image['sizes'][ $sname ]['file'] ) || ! self::has_enable_perfect() ) {
				// For the images already created, bypasss the check.
				return true;
			}

			if ( ! empty( $sval['crop'] ) ) {
				// This should be a crop.
				if ( $image['width'] < $sval['width'] || $image['height'] < $sval['height'] ) {
					// The image is too small, return.
					return false;
				}
			} else {
				// This should be a resize.
				if ( ! empty( $sval['width'] ) && $image['width'] < $sval['width'] ) {
					// The image is too small, return.
					return false;
				}
				if ( empty( $sval['width'] ) && ! empty( $sval['height'] ) && $image['height'] < $sval['height'] ) {
					// The image is too small, return.
					return false;
				}
			}

			return true;
		}
	}

	/**
	 * Check if an image size should be generated or not for image meta.
	 *
	 * @param  array  $image    The image metadata.
	 * @param  string $sname    Image size slug.
	 * @param  array  $sval     The image size detail.
	 * @param  string $filename Image filename.
	 * @param  bool   $force    True to force re-crop.
	 * @return bool
	 */
	public static function check_if_execute_size( $image = [], $sname = '', $sval = [], $filename = '', $force = false ) {
		$execute = false;
		if ( ! self::assess_original_vs_target( $image, $sval, $sname ) ) {
			// Fail-fast.
			return false;
		}

		if ( empty( $image['sizes'][ $sname ] ) ) {
			$execute = true;
		} elseif ( empty( $image['sizes'][ $sname ]['file'] ) ) {
			// Check if the file does exist, else generate it.
			$execute = true;
		} else {
			$file = str_replace( basename( $filename ), $image['sizes'][ $sname ]['file'], $filename );

			if ( ! file_exists( $file ) ) {
				$execute = true;
			} else {
				// Check if the file does exist and has the required width and height.
				$w = ! empty( $sval['width'] ) ? (int) $sval['width'] : 0;
				$h = ! empty( $sval['height'] ) ? (int) $sval['height'] : 0;
				$c = ! empty( $sval['crop'] ) ? $sval['crop'] : false;

				$c_image_size = self::cached_getimagesize( $file );

				$ciw = (int) $c_image_size[0];
				$cih = (int) $c_image_size[1];
				if ( ! empty( $c ) ) {
					if ( $w !== $ciw || $h !== $cih ) {
						$execute = true;
					} elseif ( true === $force ) {
						$execute = true;
					}
				} elseif ( true === $force ) {
					$execute = true;
				} elseif ( ( 0 === $w && $cih < $h - 1 )
					|| ( 0 === $h && $ciw < $w - 1 )
					|| ( 0 !== $w && 0 !== $h && $ciw < $w - 1 && $cih < $h - 1 ) ) {
					// The existing file does not reach the expected size (a file that reaches it, with 1px of rounding
					// tolerance, like the ones generated by core or by the browser, is kept unless the regeneration is forced).
					$execute = true;
				}
			}
		}

		if ( false === $execute && ! empty( $file ) ) {
			// A correct existing file (e.g. made by core or by the browser, at the core default quality) is not kept when the settings
			// ask for another JPEG quality for this size.
			$info    = self::get_subsizes_info( $sname );
			$wanted  = ! empty( $info['quality'] ) ? (int) $info['quality'] : 0;
			$current = $wanted > 0 ? self::estimate_jpeg_quality( $file ) : 0;
			if ( $current > 0 && abs( $current - $wanted ) > 1 ) {
				$execute = true;
			}
		}

		return $execute;
	}

	/**
	 * Estimate the quality of a JPEG file from its luminance quantization table (IJG scaling), 0 when it is not a JPEG.
	 *
	 * @param  string $file The file path.
	 * @return int
	 */
	public static function estimate_jpeg_quality( $file ) {
		static $cache = [];
		$key          = $file . '|' . (int) @filemtime( $file ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		if ( isset( $cache[ $key ] ) ) {
			return $cache[ $key ];
		}

		$quality = 0;
		$head    = (string) @file_get_contents( $file, false, null, 0, 4096 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$len     = strlen( $head );
		if ( $len > 4 && "\xFF\xD8" === substr( $head, 0, 2 ) ) {
			$o   = 2;
			$sum = 0;
			while ( $o + 4 < $len && "\xFF" === $head[ $o ] ) {
				$marker = ord( $head[ $o + 1 ] );
				$seglen = unpack( 'n', substr( $head, $o + 2, 2 ) )[1];
				if ( 0xDA === $marker ) {
					break;
				}
				if ( 0xDB === $marker ) {
					$pq = ord( $head[ $o + 4 ] );
					if ( 0 === ( $pq & 15 ) ) {
						$wide = ( $pq >> 4 ) > 0;
						for ( $i = 0; $i < 64; $i++ ) {
							$sum += $wide ? unpack( 'n', substr( $head, $o + 5 + $i * 2, 2 ) )[1] : ord( $head[ $o + 5 + $i ] );
						}
						break;
					}
				}
				$o += 2 + $seglen;
			}

			if ( $sum > 0 ) {
				$base = [ 16, 11, 10, 16, 24, 40, 51, 61, 12, 12, 14, 19, 26, 58, 60, 55, 14, 13, 16, 24, 40, 57, 69, 56, 14, 17, 22, 29, 51, 87, 80, 62, 18, 22, 37, 56, 68, 109, 103, 77, 24, 35, 55, 64, 81, 104, 113, 92, 49, 64, 78, 87, 103, 121, 120, 101, 72, 92, 95, 98, 112, 100, 103, 99 ];
				$best = PHP_INT_MAX;
				for ( $q = 1; $q <= 100; $q++ ) {
					$scale = $q < 50 ? 5000 / $q : 200 - 2 * $q;
					$total = 0;
					foreach ( $base as $b ) {
						$total += max( 1, min( 255, (int) floor( ( $b * $scale + 50 ) / 100 ) ) );
					}
					if ( abs( $total - $sum ) < $best ) {
						$best    = abs( $total - $sum );
						$quality = $q;
					}
				}
			}
		}

		$cache[ $key ] = $quality;
		return $quality;
	}

	/**
	 * Process a single image size for an attachment.
	 *
	 * @param  int    $id                 The Attachment ID.
	 * @param  string $size_name          The image size name.
	 * @param  array  $size_info          Maybe a previously computed image size info.
	 * @param  string $small_crop         Maybe a position for the content crop.
	 * @param  int    $force_quality      Maybe a specified quality loss.
	 * @param  bool   $first_time_replace Maybe it is the first time when the image is processed after upload.
	 * @param  bool   $force_check        Whether to force regeneration even when a correct file already exists.
	 *                                    Pass false when filling gaps after upload (make_images_if_not_exists)
	 *                                    to avoid re-generating files WP core already created correctly.
	 *                                    Defaults to true to preserve existing behaviour for all other callers.
	 * @return mixed
	 */
	public static function process_single_size_from_file( $id, $size_name = '', $size_info = [], $small_crop = '', $force_quality = 0, $first_time_replace = false, $force_check = true ) {
		if ( empty( $size_name ) ) {
			return;
		}

		if ( empty( $small_crop ) && ! empty( self::$settings['default_crop'][ $size_name ] ) ) {
			$small_crop = self::$settings['default_crop'][ $size_name ];
		}

		$the_diffs = 0;
		$is_reused = false;
		$from_file = '';
		$metadata  = wp_get_attachment_metadata( $id );
		if ( is_wp_error( $metadata ) || empty( $metadata['file'] ) ) {
			return;
		}

		$mimetype = (string) get_post_mime_type( $id );
		if ( substr_count( $mimetype, 'svg' ) ) {
			// Fail-fast, SVGs have no image sizes.
			return;
		}

		$initial_m = $metadata;
		$filename  = get_attached_file( $id );
		$uploads   = wp_get_upload_dir();
		if ( ! empty( $filename ) ) {
			$file_full = $filename;
			$from_file = $file_full;
		}
		if ( self::$wp_ver >= 5.3 ) {
			if ( ! empty( $metadata['original_image'] ) && ! empty( $metadata['file'] ) ) {
				$file_orig = path_join( trailingslashit( $uploads['basedir'] ) . dirname( $metadata['file'] ), $metadata['original_image'] );
				$from_file = $file_orig;
			}
		}

		if ( empty( $metadata['width'] ) || empty( $metadata['height'] ) ) {
			// Legacy metadata without the full image dimensions (core fails with null array offsets on PHP 8.5): repair it.
			$dims = ! empty( $filename ) && file_exists( $filename ) ? wp_getimagesize( $filename ) : false;
			if ( ! empty( $dims[0] ) && ! empty( $dims[1] ) ) {
				$metadata['width']  = (int) $dims[0];
				$metadata['height'] = (int) $dims[1];
				wp_update_attachment_metadata( $id, $metadata );
				$initial_m = $metadata;
				\SIRSC\Helper\debug( 'REPAIRED THE FULL IMAGE DIMENSIONS ' . $dims[0] . 'x' . $dims[1], true, true );
			}
		}

		if ( true === $first_time_replace ) {
			// Do the switch.
			\SIRSC\Helper\debug( 'REPLACE ORIGINAL', true, true );
			if ( ! empty( self::$settings['force_original_to'] ) && $size_name === self::$settings['force_original_to'] ) {
				$maybe_new_meta = self::swap_full_with_another_size( $id, $from_file, $size_name, $small_crop, $force_quality );
				if ( ! empty( $maybe_new_meta ) ) {
					return $maybe_new_meta;
				}
			}
		}

		\SIRSC\Helper\debug( 'PROCESSING SINGLE ' . $id . '|WP' . self::$wp_ver . '|' . $size_name . '|' . $from_file, true, true );

		if ( ! empty( $from_file ) ) {
			if ( empty( $size_info ) ) {
				self::load_settings_for_post_id( $id );
				$size_info = self::get_all_image_sizes_plugin( $size_name );
			}
			if ( ! empty( $size_info ) && self::maybe_map_forced_original_to_full( $id, $size_name, $size_info, $metadata ) ) {
				// The forced original is the full image itself, there is nothing to generate.
				return;
			}
			if ( ! empty( $size_info ) ) {
				$assess = self::assess_original_vs_target( $metadata, $size_info, $size_name );
				if ( ! $assess ) {
					if ( ! self::has_enable_perfect() ) {
						// Fail-fast, the original is too small.
						\SIRSC\Helper\debug( 'ERROR TOO SMALL', true, true );
						return 'error-too-small';
					}
				}

				$allow_upscale = self::has_enable_perfect() && self::has_enable_upscale();

				$execute = self::check_if_execute_size( $metadata, $size_name, $size_info, $from_file, $force_check );
				if ( ! empty( $execute ) || $allow_upscale ) {
					$generated = ! empty( $metadata['sizes'][ $size_name ] ) ? $metadata['sizes'][ $size_name ] : false;

					$saved = self::image_editor( $id, $from_file, $size_name, $size_info, $small_crop, $force_quality );
					if ( ! empty( $saved ) ) {
						if ( ! empty( $saved['path'] ) && file_exists( $saved['path'] ) ) {
							$filedate = filemtime( $saved['path'] );
							if ( $filedate >= time() - 1 ) {
								++$the_diffs;
							}
						}

						// Check for the previous crop file, if that matches the subsize expected dimensions.
						if ( ! empty( $generated ) ) {
							$assess = false;
							if ( ! empty( $size_info['crop'] ) ) {
								// Crop needs exact width AND exact height.
								$assess = $generated['width'] !== $size_info['width'] || $generated['height'] !== $size_info['height'];
							} else {
								// Scale needs exact width OR exact height.
								$assess = ( ! empty( $size_info['width'] ) && $generated['width'] !== $size_info['width'] )
								|| ( ! empty( $size_info['height'] ) && $generated['height'] !== $size_info['height'] );
							}

							if ( $assess ) {
								// Previously a file generated that does not match the expected dimensions.
								$previous = \SIRSC\Helper\get_subsize_path( $id, $size_name, $metadata );
								// Never remove the full image (a forced original size points to the same file).
								$is_full = ! empty( $previous ) && (
									wp_normalize_path( $previous ) === wp_normalize_path( (string) get_attached_file( $id ) )
									|| ( ! empty( $metadata['original_image'] ) && wp_basename( $previous ) === $metadata['original_image'] )
								);
								if ( ! empty( $previous ) && ! $is_full && ( empty( $saved['path'] ) || wp_normalize_path( $previous ) !== wp_normalize_path( $saved['path'] ) ) ) {
									\wp_delete_file( $previous );
								}
							}
						}

						if ( \is_wp_error( $metadata ) ) {
							\SIRSC\Helper\debug( 'DO NOT UPDATE METADATA', true, true );
							return;
						}
						$is_reused = ! empty( $saved['reused'] ) ? true : false;
						if ( $is_reused ) {
							\SIRSC\Helper\debug( 'EDITOR REUSED IMAGE', true, true );
						} else {
							\SIRSC\Helper\debug( 'EDITOR PROCESSED IMAGE', true, true );
						}

						if ( empty( $metadata ) ) {
							$metadata = \SIRSC\Helper\attempt_to_create_metadata( $id, $filename );
						}
						if ( empty( $metadata['sizes'] ) ) {
							$metadata['sizes'] = [];
						}
						if ( isset( $saved['path'] ) ) {
							unset( $saved['path'] );
						}
						if ( isset( $saved['reused'] ) ) {
							unset( $saved['reused'] );
						}
						$metadata['sizes'][ $size_name ] = $saved;
						\wp_update_attachment_metadata( $id, $metadata );
						$initial_m = $metadata;
					}
				}
			}
		}

		if ( $initial_m !== $metadata ) {
			// If something changed, then save the metadata.
			\wp_update_attachment_metadata( $id, $metadata );
		}

		if ( $the_diffs > 0 && ! $is_reused ) {
			\SIRSC\Helper\set_last_update_time( $id );
			do_action( 'sirsc_image_processed', $id, $size_name );
		}
	}

	/**
	 * The size that is the forced original is the full image itself (the upload replaced the full image with it, see
	 * swap_full_with_another_size()). When there is no other original to generate it from, a regenerate must not make a copy of the
	 * full image: map the size to the full file, as the upload does.
	 *
	 * @param  int    $id        The attachment ID.
	 * @param  string $size_name The size name.
	 * @param  array  $size_info The size info.
	 * @param  array  $metadata  The attachment metadata.
	 * @return bool   True when the size is the full image (the metadata is up to date).
	 */
	public static function maybe_map_forced_original_to_full( $id, $size_name, $size_info, $metadata ): bool {
		if ( empty( self::$settings['force_original_to'] ) || self::$settings['force_original_to'] !== $size_name || ! empty( $metadata['original_image'] ) ) {
			// Fail-fast, this is not the forced original or the full image was made from another original.
			return false;
		}

		$width  = (int) ( $metadata['width'] ?? 0 );
		$height = (int) ( $metadata['height'] ?? 0 );
		$sw     = (int) ( $size_info['width'] ?? 0 );
		$sh     = (int) ( $size_info['height'] ?? 0 );
		$full   = (string) get_attached_file( $id );
		if ( empty( $width ) || empty( $height ) || empty( $full ) || ! file_exists( $full ) ) {
			return false;
		}

		if ( ! empty( $size_info['crop'] ) ) {
			$fits = ( $width === $sw && $height === $sh );
		} else {
			$fits = ( wp_constrain_dimensions( $width, $height, $sw, $sh ) === [ $width, $height ] );
		}
		if ( ! $fits ) {
			// The full image is not the result of this size (e.g. an image uploaded before the setting), generate it.
			return false;
		}

		$entry = [
			'file'      => wp_basename( $full ),
			'width'     => $width,
			'height'    => $height,
			'mime-type' => (string) get_post_mime_type( $id ),
			'filesize'  => (int) filesize( $full ),
		];
		if ( ( $metadata['sizes'][ $size_name ] ?? [] ) !== $entry ) {
			$metadata['sizes'][ $size_name ] = $entry;
			wp_update_attachment_metadata( $id, $metadata );
		}
		return true;
	}

	/**
	 * Swap full image with another image size.
	 *
	 * @param  int    $id            The attachment ID.
	 * @param  string $file          The original file.
	 * @param  string $size_name     The image size name.
	 * @param  string $small_crop    Maybe some crop position.
	 * @param  int    $force_quality Maybe some forced quality.
	 * @return array|bool
	 */
	public static function swap_full_with_another_size( $id, $file, $size_name, $small_crop, $force_quality ) {
		$metadata  = wp_get_attachment_metadata( $id );
		$initial_m = $metadata;
		if ( empty( $metadata ) ) {
			// Fail-fast.
			return false;
		}

		// Make the image.
		self::load_settings_for_post_id( $id );
		$size_info = self::get_all_image_sizes_plugin( $size_name );
		if ( empty( $size_info ) ) {
			// Fail-fast, the size is not registered (it could have been removed since the setting was saved).
			return false;
		}

		$saved = self::image_editor( $id, $file, $size_name, $size_info, $small_crop, 0, true );

		// Maybe rename the full size with the original.
		$info     = self::assess_rename_original( $id );
		$metadata = wp_get_attachment_metadata( $id );
		if ( ! empty( $saved ) && ! empty( $info ) ) {
			if ( ! empty( $saved['path'] ) ) {
				unset( $saved['path'] );
			}

			\SIRSC\Helper\debug( 'FORCED SIZE EDITOR PROCESSED IMAGE', true, true );
			$saved_filename = $info['path'] . $saved['file'];

			// phpcs:disable WordPress.WP.AlternativeFunctions.rename_rename
			// phpcs:disable WordPress.PHP.DevelopmentFunctions.error_log_print_r
			// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged
			if ( wp_basename( $saved_filename ) !== $info['name'] ) {
				// Rename the new size as the full image.
				@copy( $saved_filename, $info['filename'] );

				// Remove the image size.
				wp_delete_file( $saved_filename );

				// Adjust the metadata to match the new set.
				$metadata['width']    = $saved['width'];
				$metadata['height']   = $saved['height'];
				$metadata['filesize'] = ! empty( $saved['filesize'] ) ? $saved['filesize'] : filesize( $info['filename'] );
				$saved['file']        = $info['name'];

				$metadata['sizes'][ $size_name ] = $saved;
			}

			if ( ! empty( $metadata['original_image'] ) && ! empty( $metadata['file'] ) && wp_basename( $metadata['file'] ) === $metadata['original_image'] ) {
				// The forced size replaced the uploaded file completely: there is no other (bigger) original to point to.
				unset( $metadata['original_image'] );
			}

			if ( $initial_m !== $metadata ) {
				// If something changed, then save the metadata.
				update_post_meta( $id, '_wp_attachment_metadata', $metadata );
				update_post_meta( $id, '_wp_attached_file', $info['dir'] . $info['name'] );
				clean_attachment_cache( $id );

				if ( ! defined( 'SIRSC_REPLACED_ORIGINAL' ) ) {
					// Notify other scripts that the original file is now this one.
					define( 'SIRSC_REPLACED_ORIGINAL', $info['dir'] . $info['name'] );
				}
			}

			\SIRSC\Helper\debug( 'AFTER EDITOR PROCESSED IMAGE ' . print_r( $metadata, 1 ), true, true );
			return $metadata;
		}

		return $metadata;
	}

	/**
	 * Decide the estimated size.
	 *
	 * @param  array  $native File native width and height.
	 * @param  string $size   Sub-size name.
	 * @return array
	 */
	public static function decide_estimated_size( $native, $size ) {
		if ( empty( $size ) ) {
			// Fail-fast, no size mentioned.
			return $native;
		}

		$info = self::get_all_image_sizes_plugin( $size );
		if ( empty( $info ) ) {
			// Fail-fast, no size info available or the image was cropped.
			return $native;
		}

		$tmp = wp_constrain_dimensions( $native[0] ?? 0, $native[1] ?? 0, $info['width'] ?? 0, $info['height'] ?? 0 );
		$new = $tmp;

		// Match core's own rounding for a scale (non-cropped) resize - see
		// `image_resize_dimensions()`/`wp_constrain_dimensions()` in
		// wp-includes/media.php, both of which use `round()`, never `ceil()`.
		// This is only ever compared against dimensions those two functions
		// actually produced elsewhere, so a `ceil()` estimate here could be
		// 1px off and cause a wrong-size file to be matched/reused for a slot.
		if ( $info['width'] >= $info['height'] ) {
			// Expects a landscape.
			if ( ! empty( $info['crop'] ) ) {
				if ( $tmp[0] < $info['width'] ) {
					$new = [ $info['width'], $info['height'] ];
				}
			} elseif ( $tmp[0] < $info['width'] ) {
				$new[0] = $info['width'];
				$new[1] = (int) round( $info['width'] * $native[1] / $native[0] );
			}
		} elseif ( ! empty( $info['crop'] ) ) {
			// Expects a portrait.
			if ( $tmp[1] < $info['height'] ) {
				$new = [ $info['width'], $info['height'] ];
			}

			if ( $new[0] < $native ) {
				$new[1] = $info['height'];
				$new[0] = (int) round( $info['height'] * $native[0] / $native[1] );
			}
		} elseif ( $tmp[1] < $info['height'] ) {
			$new[1] = $info['height'];
			$new[0] = (int) round( $info['height'] * $native[0] / $native[1] );
		}

		return $new;
	}

	/**
	 * Has enable perfect.
	 *
	 * @return bool
	 */
	public static function has_enable_perfect(): bool {
		return ! empty( self::$settings['enable_perfect'] );
	}

	/**
	 * Has enable upscale.
	 *
	 * @return bool
	 */
	public static function has_enable_upscale(): bool {
		return ! empty( self::$settings['enable_upscale'] );
	}

	/**
	 * Has enable sharpen.
	 *
	 * @return bool
	 */
	public static function has_enable_sharpen(): bool {
		return ! empty( self::$settings['enable_sharpen'] );
	}

	/**
	 * Returns the sizes map from attachment metadata.
	 *
	 * @param  array $meta Attachment metadata.
	 * @return array
	 */
	public static function get_metadata_map( $meta = [] ) {
		if ( empty( $meta['width'] ) || empty( $meta['height'] ) ) {
			return [];
		}

		$upload_dir = wp_get_upload_dir();
		$file_path  = path_join( $upload_dir['basedir'], $meta['file'] );
		$mime       = wp_check_filetype( $file_path );
		$mime_type  = $mime['type'] ?? '';

		$meta_map = [];
		if ( ! empty( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $k => $v ) {
				$meta_map[ ( $v['width'] ?? 0 ) . 'x' . ( $v['height'] ?? 0 ) ] = [
					'subsize' => $k,
					'details' => $v,
				];
			}
		}

		$meta_map[ $meta['width'] . 'x' . $meta['height'] ] = [
			'subsize' => 'full',
			'details' => [
				'file'      => wp_basename( $meta['file'] ?? '' ),
				'width'     => $meta['width'],
				'height'    => $meta['height'],
				'mime-type' => $mime_type,
				'filesize'  => $meta['filesize'] ?? 0,
			],
		];

		return $meta_map;
	}

	/**
	 * Access directly the image editor to generate a specific image.
	 *
	 * @param  string $id            The attachment ID.
	 * @param  string $file          The original file.
	 * @param  string $name          The image size name.
	 * @param  array  $info          The image size info.
	 * @param  string $small_crop    Maybe some crop position.
	 * @param  int    $force_quality Maybe some forced quality.
	 * @param  bool   $is_swap       Maybe use the swap rules.
	 * @return array|bool
	 */
	public static function image_editor( $id, $file, $name = '', $info = [], $small_crop = '', $force_quality = 0, $is_swap = false ) {
		if ( empty( $file ) || ( ! empty( $file ) && ! file_exists( $file ) ) ) {
			// Fail-fast, the original is not found.
			return false;
		}

		$filetype  = wp_check_filetype( $file );
		$mime_type = (string) $filetype['type'];

		if ( ! substr_count( $mime_type, 'image/' ) ) {
			// This is not image, not processing the file.
			return false;
		}

		if ( substr_count( $mime_type, 'svg' ) ) {
			// This is SVG, not processing the file.
			return false;
		}

		if ( ! empty( self::$settings['regenerate_missing'] )
			&& empty( self::$action_on_demand ) ) {
			$meta = wp_get_attachment_metadata( $id );
			if ( ! empty( $meta['sizes'][ $name ]['file'] ) ) {
				$initial  = basename( $meta['file'] );
				$the_file = str_replace( $initial, $meta['sizes'][ $name ]['file'], $file );
				if ( file_exists( $the_file ) ) {
					// The file exists, no need to regenerate it.
					$the_size = self::cached_getimagesize( $the_file );
					$saved    = [
						'file'   => wp_basename( $the_file ),
						'width'  => (int) $the_size[0],
						'height' => (int) $the_size[1],
						'mime'   => $mime_type,
						'reused' => true,
					];
					return $saved;
				}
			}
		}

		if ( empty( $force_quality ) ) {
			$force_quality = self::editor_set_custom_quality( $name, $mime_type, 0 );
		}

		$image_size = self::cached_displayed_imagesize( $file );
		if ( $is_swap ) {
			$estimated = self::decide_estimated_size( $image_size, $name );
		} else {
			$estimated = wp_constrain_dimensions( $image_size[0] ?? 0, $image_size[1] ?? 0, $info['width'] ?? 0, $info['height'] ?? 0 );

			$predict = \SIRSC\Editor\predict_subsize( $name, $image_size[0] ?? 0, $image_size[1] ?? 0 );
			if ( ! empty( $predict['upscale'] ) ) {
				$estimated[0] = $predict['upscale']['width'];
				$estimated[1] = $predict['upscale']['height'];
			}
		}

		$meta     = wp_get_attachment_metadata( $id );
		$meta_map = self::get_metadata_map( $meta );
		if ( ! empty( $estimated )
			&& empty( $info['crop'] )
			&& (int) $estimated[0] === (int) $image_size[0]
			&& (int) $estimated[1] === (int) $image_size[1]
			&& isset( $meta_map[ (int) $estimated[0] . 'x' . (int) $estimated[1] ] ) ) {

			// Shorten the checks, this exists already.
			return array_merge(
				$meta_map[ (int) $estimated[0] . 'x' . (int) $estimated[1] ]['details'],
				[ 'reused' => true ]
			);
		}

		if ( ! empty( $estimated )
			&& (int) $estimated[0] === (int) $info['width']
			&& (int) $estimated[1] === (int) $info['height'] ) {

			// phpcs:disable WordPress.WP.AlternativeFunctions.rename_rename
			// Skip the editor, this is the same as the current file.
			if ( self::$wp_ver < 5.3 ) {
				// For older version, let's check the size in DB.
				if ( ! empty( $meta['sizes'][ $name ]['file'] ) ) {
					$the_file = trailingslashit( dirname( $file ) ) . $meta['sizes'][ $name ]['file'];
					if ( file_exists( $the_file ) ) {
						$the_size = self::cached_getimagesize( $the_file );
						rename( $the_file, $file );
						return [
							'file'   => wp_basename( $file ),
							'width'  => (int) $the_size[0],
							'height' => (int) $the_size[1],
							'mime'   => $mime_type,
							'reused' => true,
						];
					}
				}
			} elseif ( ! empty( $meta['width'] ) && ! empty( $meta['height'] )
				&& (int) $estimated[0] === (int) $meta['width']
				&& (int) $estimated[1] === (int) $meta['height'] ) {
				// This matches the orginal.
				return [
					'file'   => wp_basename( $file ),
					'width'  => (int) $estimated[0],
					'height' => (int) $estimated[1],
					'mime'   => $mime_type,
					'reused' => true,
				];
			}
		}

		return \SIRSC\Editor\process_subsize_for_file( $id, $name, $image_size[0] ?? 0, $image_size[1] ?? 0, $small_crop, $force_quality );
	}

	/**
	 * Assess unique original.
	 *
	 * @param  int    $id     Attachment ID.
	 * @param  string $folder The path.
	 * @param  string $dir    File relative directory.
	 * @param  string $name   File name.
	 * @return string
	 */
	public static function assess_unique_original( $id, $folder, $dir = '', $name = '' ) {
		if ( ! file_exists( $folder . $name ) ) {
			return $name;
		}

		return $name;
	}

	/**
	 * Assess rename original.
	 *
	 * @param  int $id Attachment ID.
	 * @return array
	 */
	public static function assess_rename_original( $id ) {
		$metadata = wp_get_attachment_metadata( $id );
		if ( ! empty( $metadata ) ) {
			$orig_me = $metadata;
			$uploads = wp_get_upload_dir();
			if ( empty( $metadata['file'] ) ) {
				// Read the filename from the attachmed file, as this was not set in the metadata.
				$filename = get_attached_file( $id );
			} else {
				// Read the filename from the metadata.
				$filename = trailingslashit( $uploads['basedir'] ) . $metadata['file'];
			}

			$ext  = pathinfo( $filename, PATHINFO_EXTENSION );
			$name = pathinfo( $filename, PATHINFO_FILENAME );
			$path = pathinfo( $filename, PATHINFO_DIRNAME );
			if ( file_exists( $filename ) ) {
				$size = self::cached_getimagesize( $filename );
			} else {
				// This means that the image was probably moved in the previous iteration.
				$size = [ $metadata['width'], $metadata['height'] ];
			}

			$filetype = wp_check_filetype( $filename );
			$info     = [
				'path'   => trailingslashit( $path ),
				'dir'    => trailingslashit( dirname( str_replace( trailingslashit( $uploads['basedir'] ), '', $filename ) ) ),
				'name'   => $name . '.' . $ext,
				'width'  => ( ! empty( $size[0] ) ) ? (int) $size[0] : 0,
				'height' => ( ! empty( $size[1] ) ) ? (int) $size[1] : 0,
				'mime'   => $filetype['type'],
			];

			$initial_unique = '';
			if ( ! empty( $metadata['original_image'] ) && $metadata['original_image'] !== $info['name'] ) {
				$initial_unique = $metadata['original_image'];
				$unique         = wp_unique_filename( $info['path'], $metadata['original_image'] );

				// Remove the initial original file if that is not used by another attachment.
				if ( file_exists( $info['path'] . $metadata['original_image'] )
					&& $metadata['original_image'] !== $unique ) {
					wp_delete_file( $info['path'] . $metadata['original_image'] );
				}

				// Rename the full size as the initial original file.
				if ( file_exists( $info['path'] . $info['name'] ) ) {
					@rename( $info['path'] . $info['name'], $info['path'] . $unique );
				}

				// Pass the new name.
				$info['name'] = $unique;

				$metadata['original_image'] = $unique;
			}

			$info['filename']   = $info['path'] . $info['name'];
			$metadata['file']   = $info['dir'] . $info['name'];
			$metadata['width']  = $info['width'];
			$metadata['height'] = $info['height'];

			if ( ! empty( self::$settings['force_original_to'] ) ) {
				$fo_orig = self::$settings['force_original_to'];
				if ( empty( $metadata['sizes'][ $fo_orig ] ) ) {
					$metadata['sizes'][ $fo_orig ] = [
						'file'      => $info['name'],
						'width'     => $info['width'],
						'height'    => $info['height'],
						'mime-type' => $info['mime'],
					];
				}
			}

			// Save this.
			update_post_meta( $id, '_wp_attachment_metadata', $metadata );
			update_post_meta( $id, '_wp_attached_file', $info['dir'] . $info['name'] );

			if ( ! empty( $initial_unique ) && $initial_unique !== $unique ) {
				$new = self::assess_unique_original( $id, $info['path'], $info['dir'], $initial_unique );
				if ( $new === $initial_unique ) {
					\SIRSC\Helper\debug( 'FOUND A POTENTIAL REVERT ' . $new, true, true );
					@rename( $info['path'] . wp_basename( $metadata['file'] ), $info['path'] . $new );
					$metadata['file']           = $info['dir'] . $new;
					$metadata['original_image'] = $new;

					if ( ! empty( $fo_orig ) && ! empty( $metadata['sizes'][ $fo_orig ] ) ) {
						$metadata['sizes'][ $fo_orig ]['file'] = $new;
					}
					update_post_meta( $id, '_wp_attachment_metadata', $metadata );
					update_post_meta( $id, '_wp_attached_file', $info['dir'] . $new );
					clean_attachment_cache( $id );

					$info['name']     = $new;
					$info['filename'] = $info['path'] . $info['name'];
				}
			}
			clean_attachment_cache( $id );
			return $info;
		}
		return [];
	}

	/**
	 * Assess the quality by mime-type.
	 *
	 * @param  string $sname         Size name.
	 * @param  string $mime          Mime-type.
	 * @param  int    $force_quality Custom quality.
	 * @return int|null
	 */
	public static function editor_set_custom_quality( $sname, $mime, $force_quality ) {
		if ( ! empty( $force_quality ) ) {
			// There is some forced quality.
			$quality = (int) $force_quality;
		} else {
			// Read the quality from the sub-size settings.
			$quality = ! empty( self::$settings['default_quality'][ $sname ] )
				? (int) self::$settings['default_quality'][ $sname ]
				: self::DEFAULT_QUALITY;
		}

		if ( 'image/webp' === $mime ) {
			// The core sets the webp fixed quality.
			$quality = 86;
		}

		if ( empty( $quality ) || $quality <= 0 || $quality > 100 ) {
			// Fallback to the core default quality handle by setting null.
			$quality = null;
		}

		return $quality;
	}

	/**
	 * Identify a crop position by the image size and return the crop array.
	 *
	 * @param string $size_name Image size slug.
	 * @param string $selcrop   Perhaps a selected crop string.
	 * @return array|boolean
	 */
	public static function identify_crop_pos( $size_name = '', $selcrop = '' ) {
		if ( empty( $size_name ) ) {
			// Fail-fast.
			return false;
		}

		$pos = 'cc';
		if ( ! empty( $selcrop ) && is_string( $selcrop ) ) {
			$pos = $selcrop;
		} else {
			$pos = ! empty( self::$settings['default_crop'][ $size_name ] ) ? self::$settings['default_crop'][ $size_name ] : 'cc';
		}

		return \SIRSC\Helper\crop_string_to_array( $pos );
	}

	/**
	 * Match all the files and the images sizes registered.
	 *
	 * @param  int    $id      Attachment ID.
	 * @param  array  $image   Maybe metadata.
	 * @param  object $compute Maybe extra computed info.
	 * @return array|void
	 */
	public static function general_sizes_and_files_match( $id, $image = [], $compute = null ) {
		if ( empty( $id ) ) {
			// Fail-fast.
			return;
		}

		if ( is_array( $id ) ) {
			$id = ( ! empty( $id['id'] ) ) ? (int) $id['id'] : 0;
		}
		if ( empty( $id ) ) {
			// Fail-fast.
			return;
		}

		$upload_dir = wp_upload_dir();
		if ( empty( $compute ) ) {
			$compute = self::compute_image_paths( $id, '', $upload_dir );
		} else {
			$compute = (array) $compute;
		}
		if ( empty( $image ) && ! empty( $compute['metadata'] ) ) {
			$image = $compute['metadata'];
		}
		if ( empty( $image ) ) {
			$image = wp_get_attachment_metadata( $id );
			if ( empty( $image ) ) {
				$filename = get_attached_file( $id );
				$image    = \SIRSC\Helper\attempt_to_create_metadata( $id, $filename );
			}
		}

		$list       = [];
		$registered = get_intermediate_image_sizes();
		$basedir    = trailingslashit( $upload_dir['basedir'] );
		$baseurl    = trailingslashit( $upload_dir['baseurl'] );
		$dir        = '';
		if ( ! empty( $image['file'] ) ) {
			$dir = trailingslashit( dirname( $image['file'] ) );
		} elseif ( ! empty( $compute['source'] ) ) {
			if ( is_scalar( $compute['source'] ) ) {
				$dir = trailingslashit( dirname( $compute['source'] ) );
			} elseif ( is_object( $compute['source'] ) && ! empty( $compute['source']->dir ) ) {
				$dir = trailingslashit( $compute['source']->dir );
			} elseif ( is_array( $compute['source'] ) && ! empty( $compute['source']['dir'] ) ) {
				$dir = trailingslashit( $compute['source']['dir'] );
			}
		}

		$gene_all = self::assess_files_for_attachment_original( $id, $image );
		if ( ! empty( $gene_all['names'] ) ) {
			$list = array_merge(
				$gene_all['names']['original'],
				$gene_all['names']['full'],
				$gene_all['names']['generated']
			);
		}

		// Start to gather data.
		$summary = [];
		if ( ! empty( $gene_all['names']['full'][0] ) ) {
			$file  = $gene_all['names']['full'][0];
			$fsize = ( file_exists( $basedir . $file ) ) ? filesize( $basedir . $file ) : 0;
			$info  = [
				'width'      => $compute['metadata']['width'],
				'height'     => $compute['metadata']['height'],
				'size'       => 'full',
				'registered' => true,
				'fsize'      => $fsize,
				'filesize'   => \SIRSC\Helper\human_filesize( $fsize ),
				'icon'       => 'dashicons-yes-alt is-full',
				'hint'       => __( 'currently registered', 'sirsc' ),
				'is_main'    => 1,
			];

			$summary[ $file ] = $info;
			$list             = array_diff( $list, [ $file ] );
		}

		if ( ! empty( $gene_all['names']['original'][0] ) ) {
			$file  = $gene_all['names']['original'][0];
			$s     = ( file_exists( $basedir . $file ) ) ? getimagesize( $basedir . $file ) : 0;
			$fsize = ( file_exists( $basedir . $file ) ) ? filesize( $basedir . $file ) : 0;
			$info  = [
				'width'      => ( ! empty( $s[0] ) ) ? $s[0] : 0,
				'height'     => ( ! empty( $s[1] ) ) ? $s[1] : 0,
				'size'       => ( $file === $gene_all['names']['full'][0] ) ? 'full,original' : 'original',
				'registered' => true,
				'fsize'      => $fsize,
				'filesize'   => \SIRSC\Helper\human_filesize( $fsize ),
				'icon'       => ( $file === $gene_all['names']['full'][0] ) ? 'dashicons-yes-alt is-full is-original' : 'dashicons-yes-alt is-original',
				'',
				'hint'       => __( 'currently registered', 'sirsc' ),
				'is_main'    => 2,
			];

			$summary[ $file ] = $info;
			$list             = array_diff( $list, [ $file ] );
		}

		if ( ! empty( $compute['metadata']['sizes'] ) ) {
			foreach ( $compute['metadata']['sizes'] as $k => $v ) {
				$file  = $dir . ( $v['file'] ?? '' );
				$fsize = file_exists( $basedir . $file ) && ! is_dir( $file ) ? filesize( $basedir . $file ) : 0;
				$info  = [
					'width'      => ! empty( $v['width'] ) ? $v['width'] : 0,
					'height'     => ! empty( $v['height'] ) ? $v['height'] : 0,
					'size'       => $k,
					'registered' => ( in_array( $k, $registered, true ) ),
					'fsize'      => $fsize,
					'filesize'   => \SIRSC\Helper\human_filesize( $fsize ),
					'icon'       => in_array( $k, $registered, true ) ? 'dashicons-yes-alt' : 'dashicons-marker',
					'hint'       => in_array( $k, $registered, true ) ? __( 'currently registered', 'sirsc' ) : __( 'not registered anymore', 'sirsc' ),
					'is_main'    => 0,
				];
				if ( ! isset( $summary[ $file ] ) ) {
					$summary[ $file ] = $info;
				} else {
					$summary[ $file ]['size'] .= ',' . $k;
				}
				$list = array_diff( $list, [ $file ] );
			}
		}

		if ( ! empty( $list ) ) {
			foreach ( $list as $k ) {
				$fsize = ( file_exists( $basedir . $k ) ) ? filesize( $basedir . $k ) : 0;
				$s     = ( file_exists( $basedir . $k ) ) ? getimagesize( $basedir . $k ) : [];

				$summary[ $k ] = [
					'width'      => ( ! empty( $s[0] ) ) ? $s[0] : 0,
					'height'     => ( ! empty( $s[1] ) ) ? $s[1] : 0,
					'size'       => __( 'unknown', 'sirsc' ),
					'registered' => false,
					'fsize'      => $fsize,
					'filesize'   => \SIRSC\Helper\human_filesize( $fsize ),
					'icon'       => 'dashicons-marker',
					'hint'       => __( 'never registered', 'sirsc' ),
					'is_main'    => 0,
				];
			}
		}
		if ( empty( $summary ) ) {
			return;
		}

		$sortable = wp_list_pluck( $summary, 'fsize' );
		arsort( $sortable );

		$sorted = [];
		foreach ( $sortable as $k => $v ) {
			$sorted[ $k ] = $summary[ $k ];
		}
		$summary = $sorted;

		// This attempts to matche the sizes and updates the summary.
		$summary = self::maybe_match_unknown_files_to_meta( $id, $summary );
		return $summary;
	}

	/**
	 * Size is registered.
	 *
	 * @param  string $size Size name.
	 * @return bool
	 */
	public static function size_is_registered( $size ) {
		$registered = get_intermediate_image_sizes();

		if ( 'full' === $size || 'original' === $size ) {
			return true;
		}

		return ( in_array( $size, $registered, true ) ) ? true : false;
	}

	/**
	 * Attempt to match the unknown files and update the attachment metadata.
	 *
	 * @param  int   $id      Attachment ID.
	 * @param  array $summary Identified generated files.
	 * @return array
	 */
	public static function maybe_match_unknown_files_to_meta( $id, $summary ) {
		$assess = [];
		if ( ! empty( $summary ) ) {
			$image_meta   = wp_get_attachment_metadata( $id );
			$initial_meta = $image_meta;
			$sizes_info   = self::get_all_image_sizes_plugin();
			if ( ! empty( $image_meta['sizes'] ) ) {
				$direct = wp_list_pluck( $image_meta['sizes'], 'file' );
				if ( ! empty( $direct ) ) {
					$dir = ! empty( $image_meta['file'] ) ? trailingslashit( dirname( $image_meta['file'] ) ) : '/';
					foreach ( $direct as $key => $value ) {
						$file = $dir . $value;
						if ( ! empty( $summary[ $file ] ) ) {
							if ( substr_count( $summary[ $file ]['size'], 'unknown' ) ) {
								$summary[ $file ]['size'] = $key;
							} elseif ( ! substr_count( $summary[ $file ]['size'], $key ) ) {
								$summary[ $file ]['size'] .= ',' . $key;
							}
						}
					}
				}
			}

			foreach ( $summary as $file => $info ) {
				if ( 'unknown' === $info['size']
					&& ! empty( $info['width'] ) && ! empty( $info['height'] ) ) {
					$filetype = wp_check_filetype( $file );
					foreach ( $sizes_info as $name => $details ) {
						if ( (int) $details['width'] === (int) $info['width']
							&& (int) $details['height'] === (int) $info['height'] ) {
							if ( substr_count( $file, '-' . $info['width'] . 'x' . $info['height'] . '.' ) ) {
								// This is a perfect match.
								$image_meta['sizes'][ $name ] = [
									'file'      => wp_basename( $file ),
									'width'     => (int) $info['width'],
									'height'    => (int) $info['height'],
									'mime-type' => $filetype['type'],
								];

								$summary[ $file ]['size'] .= ',' . $name;
							}
						} elseif ( empty( $details['crop'] ) ) {
							// This can be a scale type.
							if ( (int) $details['width'] === $info['width']
								&& empty( $details['height'] ) ) {
								$image_meta['sizes'][ $name ] = [
									'file'      => wp_basename( $file ),
									'width'     => (int) $details['width'],
									'height'    => (int) $info['height'],
									'mime-type' => $filetype['type'],
								];

								$summary[ $file ]['size'] .= ',' . $name;
							} elseif ( (int) $details['height'] === (int) $info['height']
								&& empty( $details['width'] ) ) {
								$image_meta['sizes'][ $name ] = [
									'file'      => wp_basename( $file ),
									'width'     => (int) $info['width'],
									'height'    => (int) $details['height'],
									'mime-type' => $filetype['type'],
								];

								$summary[ $file ]['size'] .= ',' . $name;
							}
						}
					}

					if ( substr_count( $summary[ $file ]['size'], ',' ) ) {
						$summary[ $file ]['size'] = str_replace( 'unknown,', '', $summary[ $file ]['size'] );
						$summary[ $file ]['icon'] = 'dashicons-yes-alt';
						$summary[ $file ]['hint'] = __( 'currently registered', 'sirsc' );
					}
				}
			}

			if ( ! empty( $summary ) ) {
				foreach ( $summary as $key => $value ) {
					$summary[ $key ]['match'] = explode( ',', $summary[ $key ]['size'] );
				}
			}

			if ( $image_meta !== $initial_meta ) {
				// Override the meta with matched images, to fix missing metadata.
				wp_update_attachment_metadata( $id, $image_meta );
			}
		}

		return $summary;
	}

	/**
	 * Assess the files generated for an attachment.
	 *
	 * @param  int   $id    Attachment ID.
	 * @param  array $image Maybe the known attachment metadata.
	 * @return array
	 */
	public static function assess_files_for_attachment_original( $id, $image = [] ) {
		if ( empty( $image ) ) {
			$image = wp_get_attachment_metadata( $id );
		}

		$dir        = '';
		$upload_dir = wp_upload_dir();
		$basedir    = trailingslashit( $upload_dir['basedir'] );
		$list       = [];
		$full       = [];
		$gene       = [];

		// Assess the original files.
		if ( ! empty( $image['file'] ) ) {
			$full[] = $basedir . $image['file'];
			$dir    = trailingslashit( dirname( $image['file'] ) );
		}
		$full = array_unique( $full );
		if ( ! empty( $image['original_image'] ) ) {
			$list[] = $basedir . $dir . $image['original_image'];
		}
		$list = array_unique( $list );
		if ( ! empty( $image['sizes'] ) ) {
			foreach ( $image['sizes'] as $key => $value ) {
				if ( ! empty( $value['file'] ) ) {
					$gene[] = $basedir . $dir . $value['file'];
				}
			}
		}

		// Assess the generated files.
		if ( ! empty( $list ) ) {
			foreach ( $list as $file ) {
				$ext    = pathinfo( $file, PATHINFO_EXTENSION );
				$name   = pathinfo( $file, PATHINFO_FILENAME );
				$path   = pathinfo( $file, PATHINFO_DIRNAME );
				$gene[] = $file;
				$extra  = glob( $path . '/' . $name . '-*x*.' . $ext );
				if ( ! empty( $extra ) ) {
					foreach ( $extra as $kglob => $tmp ) {
						$test = explode( $name, $tmp );
						$test = ( ! empty( $test[1] ) ) ? $test[1] : '';
						$pos  = strrpos( $test, '-' );
						if ( ! empty( $pos ) ) {
							$rest = substr( $test, 0, $pos );
							if ( ! empty( $rest ) ) {
								// Unregister images from other filenames re-iterations.
								unset( $extra[ $kglob ] );
							}
						}
					}
				}
				if ( ! empty( $extra ) ) {
					$gene = array_merge( $gene, $extra );
				}
			}
		}
		$gene = array_unique( $gene );
		$gene = array_diff( $gene, $full );
		$gene = array_diff( $gene, $list );

		// Process lists to see only names.
		$list_names = [];
		if ( ! empty( $list ) ) {
			foreach ( $list as $value ) {
				$list_names[] = str_replace( $basedir, '', $value );
			}
		}
		$full_names = [];
		if ( ! empty( $full ) ) {
			foreach ( $full as $value ) {
				$full_names[] = str_replace( $basedir, '', $value );
			}
		}
		$gene_names = [];
		if ( ! empty( $gene ) ) {
			foreach ( $gene as $value ) {
				$gene_names[] = str_replace( $basedir, '', $value );
			}
		}

		$result = [
			'names' => [
				'original'  => $list_names,
				'full'      => $full_names,
				'generated' => $gene_names,
			],
			'paths' => [
				'original'  => $list,
				'full'      => $full,
				'generated' => $gene,
			],
		];

		return $result;
	}

	/**
	 * Attempt to delete all generate files on delete attachment.
	 *
	 * @param int $post_id Attachment ID.
	 */
	public static function on_delete_attachment( $post_id ) {
		$gene_all = self::assess_files_for_attachment_original( $post_id );
		if ( ! empty( $gene_all['paths']['generated'] ) ) {
			foreach ( $gene_all['paths']['generated'] as $value ) {
				if ( ! self::can_delete_generated_file( (int) $post_id, (string) $value ) ) {
					// Not in the uploads folder, or the file is the main file or a sub-size of another attachment.
					continue;
				}
				wp_delete_file( $value );
			}
		}
	}

	/**
	 * Force the custom threshold for WP >= 5.3, when there is a forced original size in the settings.
	 *
	 * @param  int    $initial_value The threshold maximum width in pixels (default 2560).
	 * @param  array  $isize         Indexed array of the image width and height in pixels.
	 * @param  string $file          Full path to the uploaded image file.
	 * @param  int    $attachment_id Attachment post ID.
	 * @return int|bool
	 */
	public static function big_image_size_threshold_forced( $initial_value, $isize = [], $file = '', $attachment_id = 0 ) {

		if ( empty( self::$settings['force_original_to'] ) ) {
			// No need to continue.
			return $initial_value;
		}

		if ( empty( $isize ) || ! is_array( $isize ) || empty( $file ) || empty( $attachment_id ) ) {
			// No need to continue, the hook parameters were not provided as in the documentation.
			return $initial_value;
		}

		self::load_settings_for_post_id( $attachment_id );
		$size = self::get_all_image_sizes( self::$settings['force_original_to'] );
		if ( empty( $size ) ) {
			return $initial_value;
		}

		$size['width']  = empty( $size['width'] ) ? 0 : (int) $size['width'];
		$size['height'] = empty( $size['height'] ) ? 0 : (int) $size['height'];

		$estimated = wp_constrain_dimensions( (int) $isize[0], (int) $isize[1], $size['width'], $size['height'] );
		\SIRSC\Helper\debug( 'Estimated before applying threshold ' . print_r( $estimated, 1 ), true, true );

		if ( $size['width'] < $size['height'] ) {
			// Portrait.
			$tmp = self::decide_estimated_size( $isize, self::$settings['force_original_to'] );

			$estimated[0] = $tmp[0] ?? 0;
		}

		$threshold = max( $size['width'], $estimated[0] ?? 0 );
		if ( $threshold < $initial_value ) {
			\SIRSC\Helper\debug( 'Force the image threshold to ' . $threshold, true, true );
			return (int) $threshold;
		}

		// Fallback to initial value.
		return $initial_value;
	}

	/**
	 * Get SVG size from the viewport.
	 *
	 * @param  string|false $svg The file path to where the SVG file should be, false otherwise.
	 * @return array|bool
	 */
	public static function svg_dimensions( $svg ) {
		if ( empty( $svg ) ) {
			return false;
		}

		// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged
		// phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
		$path = (string) $svg;
		$svg  = is_readable( $path ) ? @simplexml_load_file( $path ) : false;
		$view = '';
		if ( ! empty( $svg ) ) {
			$attributes = $svg->attributes();
			if ( ! empty( $attributes->viewBox ) ) {
				$view = (string) $attributes->viewBox;
			}
		}

		if ( empty( $view ) && is_readable( $path ) ) {
			$content = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( ! empty( $content ) && preg_match( '/viewBox="([\d.\s,-]+)"/', $content, $matches ) ) {
				$view = $matches[1];
			}
		}

		if ( ! empty( $view ) ) {
			$parts = preg_split( '/[\s,]+/', trim( (string) $view ) );
			if ( is_array( $parts ) && 4 === count( $parts ) ) {
				$width  = (int) $parts[2];
				$height = (int) $parts[3];

				return [
					'width'       => $width,
					'height'      => $height,
					'orientation' => $width > $height ? 'landscape' : 'portrait',
				];
			}
		}

		return false;
	}

	/**
	 * Is this the creation of an upload whose sub-sizes are generated in the browser (client-side media processing,
	 * WordPress 7.1+)? In this case core empties the server-side sub-sizes list for the request, then the browser
	 * sideloads the generated files and finalizes the attachment.
	 *
	 * @return bool
	 */
	public static function is_client_side_upload_request(): bool {
		return defined( 'REST_REQUEST' ) && REST_REQUEST
			&& function_exists( 'wp_is_client_side_media_processing_enabled' )
			&& wp_is_client_side_media_processing_enabled()
			&& false !== has_filter( 'intermediate_image_sizes_advanced', '__return_empty_array' );
	}

	/**
	 * Maybe filter initial metadata.
	 *
	 * @param  array  $metadata      Computed metadata.
	 * @param  int    $attachment_id The attachment that is processing.
	 * @param  string $context       The context, `create` or `update` (WP 5.5+).
	 * @return array
	 */
	public static function wp_generate_attachment_metadata( $metadata, $attachment_id, $context = 'create' ) {
		if ( empty( $attachment_id ) ) {
			// Fail-fast.
			return $metadata;
		}

		/**
		 * Filters if the server-side generation of the sub-sizes is deferred when the browser generates them.
		 *
		 * With the client-side media processing, the attachment is created first (this call, without sub-sizes), then
		 * the browser uploads the sub-sizes and finalizes the attachment (the `update` call, handled below). Generating
		 * all the sizes here would replace what the browser makes (and do the work twice).
		 *
		 * @param bool $defer         Whether to defer, default true.
		 * @param int  $attachment_id The attachment ID.
		 */
		if ( 'create' === $context && self::is_client_side_upload_request() && false !== apply_filters( 'sirsc_defer_client_side_subsizes', true, $attachment_id ) ) {
			return $metadata;
		}

		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			// Fail-fast.
			return $metadata;
		}

		// Attempt to fix the SVG dimension when SSL operation failed due to routines:tls_process_server_certificate:certificate verify.
		$mime = get_post_mime_type( $attachment_id );
		if ( ! empty( $mime ) && substr_count( $mime, 'svg' ) ) {
			$extra = self::svg_dimensions( wp_get_original_image_path( $attachment_id ) );
			if ( ! empty( $extra ) ) {
				$metadata = array_merge( $metadata, $extra );

				// Fail-fast.
				return $metadata;
			}
		}

		if ( 'update' === $context && defined( 'REST_REQUEST' ) && REST_REQUEST && ! empty( $metadata['sizes'] ) && is_array( $metadata['sizes'] ) ) {
			// The client-side media processing finalize: the metadata passed here has the sub-sizes sideloaded by the browser,
			// but core saves it only after the filters. Save it now, to reuse these files instead of generating them again.
			// The browser generates every registered size, only the ones allowed by the settings and rules are kept (the files of
			// the others are removed by cleanup_unreferenced_subsizes()).
			self::load_settings_for_post_id( $attachment_id );
			// The "exclude" setting only hides the size from the plugin screens, it does not stop the generation (as for the other
			// upload routes), hence only the ignored sizes and the restrictions of a rule are applied here.
			$metadata['sizes'] = array_intersect_key( $metadata['sizes'], array_flip( self::allowed_subsize_names() ) );
			// The browser cropped with the position of the general settings: the post type settings and the rules can have another one.
			$wrong_crops = self::subsizes_with_another_crop_position( $metadata['sizes'] );
			update_post_meta( $attachment_id, '_wp_attachment_metadata', $metadata );
			foreach ( $wrong_crops as $crop_name ) {
				// Same result as the server-side generation (client-side on or off).
				self::process_single_size_from_file( $attachment_id, $crop_name, [], '', 0, false, true );
			}
		}

		if ( self::$wp_ver < 5.3 ) {
			// Initially preserve it (on WP 5.3+ the metadata is fetched from the database below, if existing).
			update_post_meta( $attachment_id, '_wp_attachment_metadata', $metadata );
		}

		// On WP 5.3+, the added_post_meta hook is not registered (it fired too early,
		// mid-generation). Generate any sizes that were filtered out by
		// filter_ignore_global_image_sizes here instead — WP has now finished its own
		// generation loop so there is no risk of double-writing files.
		// $force = false so only truly missing/incorrect files are created; sizes that
		// WP core already generated correctly are reused without being overwritten.
		if ( self::$wp_ver >= 5.3 && ! in_array( $attachment_id, self::$upload_processed, true ) ) {
			self::$upload_processed[] = $attachment_id;
			self::load_settings_for_post_id( $attachment_id );

			if ( ! empty( self::$settings['force_original_to'] ) ) {
				$file    = get_attached_file( $attachment_id );
				$fo_orig = self::$settings['force_original_to'];
				$size    = self::get_all_image_sizes( $fo_orig );
				if ( ! empty( $size ) ) {
					// Only when the size is registered (it could have been removed since the setting was saved).
					self::swap_full_with_another_size( $attachment_id, $file, $fo_orig, $size['crop'], 0 );
				}
			}

			\SIRSC\Helper\debug( 'START PROCESS ALL REMAINING SIZES FOR ' . $attachment_id, true, true );
			\SIRSC\Helper\make_images_if_not_exists( $attachment_id, 'all', '', 0, false );
			$metadata = wp_get_attachment_metadata( $attachment_id );
		}

		// On WP < 5.3 the _sirsc_attachment_metadata temporary meta was written by
		// process_filtered_attachments (via added_post_meta) before this filter ran.
		// Restore it as the authoritative metadata so the incremental saves made by
		// that path are not discarded.
		$sirsc_meta = get_post_meta( $attachment_id, '_sirsc_attachment_metadata', true );
		if ( ! empty( $sirsc_meta ) ) {
			$metadata = $sirsc_meta;
			update_post_meta( $attachment_id, '_wp_attachment_metadata', $sirsc_meta );
			delete_post_meta( $attachment_id, '_sirsc_attachment_metadata' );
		}

		\SIRSC\Helper\debug( 'PREPARE AND RELEASE THE METADATA FOR ' . $attachment_id, true, true );
		$filter_out = self::cleanup_before_releasing_the_metadata_on_upload( $attachment_id );

		if ( class_exists( 'SIRSC_Adons' ) && ! class_exists( 'SIRSC_Adons_Images_SEO' ) ) {
			\SIRSC_Adons::detect_adons();
		}
		if ( class_exists( 'SIRSC_Adons_Images_SEO' ) ) {
			if ( defined( 'REST_REQUEST' ) && REST_REQUEST ) {
				update_post_meta( $attachment_id, '_wp_attachment_metadata', $filter_out );
			}
			$filter_out = \SIRSC_Adons_Images_SEO::process_rename_after_file_uploaded( $filter_out, $attachment_id );
		}

		$filter_out = self::maybe_enforce_quality_on_upload( $filter_out, $attachment_id );
		$filter_out = apply_filters( 'sirsc_computed_metadata_after_upload', $filter_out, $attachment_id );

		do_action( 'sirsc_attachment_images_ready', $filter_out, $attachment_id );
		return $filter_out;
	}

	/**
	 * Maybe enforce quality on upload.
	 *
	 * On WP 5.3+ with regenerate_missing OFF, make_images_if_not_exists already
	 * ran inside the wp_generate_attachment_metadata filter and applied per-size
	 * quality via editor_set_custom_quality. Re-running quality enforcement here
	 * would cause a redundant third write for every size with a custom quality.
	 *
	 * This method is therefore only needed when regenerate_missing is ON: in that
	 * case make_images_if_not_exists skips existing files entirely (returns 'reused'),
	 * so quality was never applied and we must enforce it here.
	 *
	 * On WP < 5.3 the old added_post_meta path is still in use; this method
	 * continues to act as the quality safety-net for that path.
	 *
	 * @param  array $metadata Filtred metadata.
	 * @param  int   $id       Attachment ID.
	 * @return array
	 */
	public static function maybe_enforce_quality_on_upload( $metadata, $id ) {
		if ( empty( $metadata ) || empty( $id ) ) {
			// Fail-fast, return intial.
			return $metadata;
		}

		// On WP 5.3+ with regenerate_missing OFF, quality was already applied by
		// make_images_if_not_exists via editor_set_custom_quality. Skip to avoid a
		// redundant third regeneration pass for each custom-quality size.
		$needs_quality_pass = self::$wp_ver < 5.3 || ! empty( self::$settings['regenerate_missing'] );
		if ( ! $needs_quality_pass ) {
			return $metadata;
		}

		$changed = false;
		if ( ! empty( $metadata['sizes'] ) ) {
			foreach ( $metadata['sizes'] as $name => $data ) {
				if ( empty( $data['mime-type'] ) ) {
					continue;
				}

				// Read the quality from the sub-size settings.
				$expected = ! empty( self::$settings['default_quality'][ $name ] )
					? (int) self::$settings['default_quality'][ $name ]
					: self::DEFAULT_QUALITY;

				if ( self::DEFAULT_QUALITY !== $expected && 'image/webp' !== $data['mime-type'] ) {
					$changed = true;
					self::process_single_size_from_file( $id, $name, [], '', $expected );
				}
			}
		}

		if ( $changed ) {
			$metadata = wp_get_attachment_metadata( $id );
		}

		return $metadata;
	}

	/**
	 * Assess and cleanup temporary artefact images.
	 *
	 * @param int $id Attachemnt ID.
	 */
	public static function assess_tmp_artefacts( int $id ) {
		$all_sizes  = self::get_all_image_sizes_plugin();
		$upload_dir = \wp_upload_dir();
		$compute    = \SIRSC\Helper\compute_image_details( $id, '', $upload_dir, $all_sizes );

		if ( ! empty( $compute->info->metadata ) ) {
			$image = $compute->info->metadata;
		}
		if ( empty( $image ) ) {
			$image = \wp_get_attachment_metadata( $id );
			if ( empty( $image ) ) {
				$filename = \get_attached_file( $id );
				$image    = \SIRSC\Helper\attempt_to_create_metadata( $id, $filename );
			}
		}

		$summary = self::general_sizes_and_files_match( $id, $image, $compute );
		if ( ! empty( $summary ) ) {
			foreach ( $summary as $file => $info ) {
				if ( empty( $info['registered'] ) ) {
					// Cleanup temp files.
					if ( file_exists( $upload_dir['basedir'] . '/' . $file ) ) {
						wp_delete_file( $upload_dir['basedir'] . '/' . $file );
					}
				}
			}
		}
	}

	/**
	 * Rebuild the sub-sizes that are in the metadata but whose file is gone (e.g. a forced original smaller than the other
	 * sizes: the files computed from the initial image no longer match the new full image and are cleaned up as temporary).
	 *
	 * @param int $attachment_id The attachment ID.
	 */
	public static function rebuild_sizes_with_missing_files( int $attachment_id ) {
		$metadata = wp_get_attachment_metadata( $attachment_id );
		$file     = get_attached_file( $attachment_id );
		if ( empty( $metadata['sizes'] ) || ! is_array( $metadata['sizes'] ) || empty( $file ) ) {
			return;
		}

		$dir     = trailingslashit( dirname( $file ) );
		$missing = false;
		foreach ( $metadata['sizes'] as $name => $info ) {
			if ( ! empty( $info['file'] ) && ! file_exists( $dir . $info['file'] ) ) {
				unset( $metadata['sizes'][ $name ] );
				$missing = true;
			}
		}

		if ( $missing ) {
			wp_update_attachment_metadata( $attachment_id, $metadata );
			\SIRSC\Helper\make_images_if_not_exists( $attachment_id, 'all', '', 0, false );
		}
	}

	/**
	 * Cleanup before releasing the atachment metadata on upload.
	 *
	 * @param  int $attachment_id The attachment ID.
	 * @return array
	 */
	public static function cleanup_before_releasing_the_metadata_on_upload( $attachment_id ) {
		self::assess_tmp_artefacts( (int) $attachment_id );
		self::rebuild_sizes_with_missing_files( (int) $attachment_id );

		$filter_out = wp_get_attachment_metadata( $attachment_id );

		if ( defined( 'SIRSC_BRUTE_RENAME' ) && SIRSC_BRUTE_RENAME !== $filter_out['file'] ) {
			$filter_out['file'] = SIRSC_BRUTE_RENAME;
			if ( ! empty( self::$settings['force_original_to'] )
				&& empty( $filter_out['sizes'][ self::$settings['force_original_to'] ] ) ) {
				$uploads  = wp_get_upload_dir();
				$filetype = wp_check_filetype( trailingslashit( $uploads['basedir'] ) . $filter_out['file'] );

				$filter_out['sizes'][ self::$settings['force_original_to'] ] = [
					'file'      => wp_basename( $filter_out['file'] ),
					'width'     => $filter_out['width'],
					'height'    => $filter_out['height'],
					'mime-type' => $filetype['type'],
				];
			}
			update_post_meta( $attachment_id, '_wp_attachment_metadata', $filter_out );
		} else {
			$uploads = wp_get_upload_dir();

			if ( false === apply_filters( 'sirsc_keep_scaled', false ) ) {
				// With the client-side processing (WP 7.2+), the scaled sideload updates the attached file only, while the
				// metadata file can still point to the original. The scaled file can be referenced by either of these.
				$scaled_rel = '';
				$attached   = (string) get_post_meta( $attachment_id, '_wp_attached_file', true );
				foreach ( [ $filter_out['file'] ?? '', $attached ] as $candidate ) {
					if ( ! empty( $candidate )
						&& ( substr_count( $candidate, '-scaled.' ) || substr_count( $candidate, '-scaled-' ) ) ) {
						$scaled_rel = $candidate;
						break;
					}
				}

				if ( ! empty( $scaled_rel ) ) {
					$unscaled = str_replace( '-scaled.', '.', $scaled_rel );
					$unscaled = str_replace( '-scaled-', '-', $unscaled );

					if ( file_exists( trailingslashit( $uploads['basedir'] ) . $unscaled ) ) {
						$initial                      = $scaled_rel;
						$filter_out['file']           = $unscaled;
						$filter_out['original_image'] = wp_basename( $unscaled );

						update_attached_file( $attachment_id, $filter_out['file'] );
					} else {
						// The unscaled file is missing, the scaled one is the only one available and it must be kept.
						$initial = '';
					}
				} else {
					$initial = ! empty( $filter_out['file'] ) ? str_replace( '.', '-scaled.', $filter_out['file'] ) : '';
				}
			}

			if ( ! empty( self::$settings['force_original_to'] ) ) {
				$filetype = wp_check_filetype( trailingslashit( $uploads['basedir'] ) . $filter_out['file'] );

				$filter_out['sizes'][ self::$settings['force_original_to'] ] = [
					'file'      => wp_basename( $filter_out['file'] ),
					'width'     => $filter_out['width'],
					'height'    => $filter_out['height'],
					'mime-type' => $filetype['type'],
				];
			}

			if ( ! empty( $filter_out['sizes'] ) ) {
				foreach ( $filter_out['sizes'] as $size => $size_info ) {
					if ( (int) $size_info['width'] === (int) $filter_out['width']
						&& (int) $size_info['height'] === (int) $filter_out['height']
					) {
						$maybe = str_replace( '.', '-' . $size_info['width'] . 'x' . $size_info['height'] . '.', $filter_out['file'] );
						$maybe = trailingslashit( $uploads['basedir'] ) . $maybe;
						if ( file_exists( $maybe ) && ! self::file_belongs_to_another_attachment( (int) $attachment_id, dirname( (string) $filter_out['file'] ), wp_basename( $maybe ) ) ) {
							wp_delete_file( $maybe );
						}
					}
				}
			}

			if ( ! empty( $initial ) && file_exists( trailingslashit( $uploads['basedir'] ) . $initial )
				&& ! self::file_belongs_to_another_attachment( (int) $attachment_id, dirname( $initial ), wp_basename( $initial ) ) ) {
				wp_delete_file( trailingslashit( $uploads['basedir'] ) . $initial );
			}

			update_post_meta( $attachment_id, '_wp_attachment_metadata', $filter_out );
		}

		// Last size check and update.
		$file = get_attached_file( (int) $attachment_id );
		if ( ! empty( $file ) ) {
			$imagesize = function_exists( 'wp_getimagesize' )
				? wp_getimagesize( $file )
				: @getimagesize( $file );

			$filesize = function_exists( 'wp_filesize' )
				? wp_filesize( $file )
				: ( file_exists( $file ) ? (int) filesize( $file ) : 0 );

			$filter_out['filesize'] = $filesize;
			$filter_out['width']    = $imagesize[0] ?? 0;
			$filter_out['height']   = $imagesize[1] ?? 0;

			update_post_meta( $attachment_id, '_wp_attachment_metadata', $filter_out );
		}

		self::cleanup_unreferenced_subsizes( (int) $attachment_id, $filter_out );

		return $filter_out;
	}

	/**
	 * Delete the sub-size files of an attachment that its metadata does not reference.
	 *
	 * The client-side media processing (WordPress 7.2+) generates in the browser every registered image size, including
	 * the ones that are ignored in the plugin settings, and uploads them through the REST sideload. The plugin keeps in
	 * the metadata only the sizes that are allowed, so the other files would stay on the disk, unused and out of reach of
	 * the cleanup tools (these work from the metadata). This runs only for REST uploads, once the metadata is final, and
	 * only deletes `<name>-<width>x<height>.<ext>` files of this attachment that no other attachment owns.
	 *
	 * @param  int   $attachment_id Attachment ID.
	 * @param  array $metadata      The final attachment metadata.
	 * @return int The number of deleted files.
	 */
	public static function cleanup_unreferenced_subsizes( int $attachment_id, $metadata = [] ): int {
		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST || empty( $metadata['file'] ) || ! is_array( $metadata ) ) {
			// Fail-fast, only the REST (client-side processing) uploads can leave such files.
			return 0;
		}

		/**
		 * Filters if the unreferenced sub-size files of an attachment are deleted after a REST upload.
		 *
		 * @param bool  $delete        Whether to delete these files, default true.
		 * @param int   $attachment_id Attachment ID.
		 * @param array $metadata      The final attachment metadata.
		 */
		if ( false === apply_filters( 'sirsc_cleanup_unreferenced_subsizes', true, $attachment_id, $metadata ) ) {
			return 0;
		}

		$uploads = wp_get_upload_dir();
		$subdir  = dirname( $metadata['file'] );
		$dir     = trailingslashit( $uploads['basedir'] ) . ( '.' === $subdir ? '' : trailingslashit( $subdir ) );
		$ext     = pathinfo( $metadata['file'], PATHINFO_EXTENSION );
		if ( empty( $ext ) || ! is_dir( $dir ) ) {
			return 0;
		}

		$keep  = [ wp_basename( $metadata['file'] ) ];
		$bases = [ pathinfo( $metadata['file'], PATHINFO_FILENAME ) ];
		if ( ! empty( $metadata['original_image'] ) ) {
			$keep[]  = $metadata['original_image'];
			$bases[] = pathinfo( $metadata['original_image'], PATHINFO_FILENAME );
		}
		foreach ( (array) ( $metadata['sizes'] ?? [] ) as $size ) {
			if ( ! empty( $size['file'] ) ) {
				$keep[] = $size['file'];
			}
		}

		$bases = array_unique( array_filter( array_merge( $bases, array_map( fn( $b ) => preg_replace( '/-scaled$/', '', $b ), $bases ) ) ) );
		$files = scandir( $dir );
		if ( empty( $files ) ) {
			return 0;
		}

		$deleted = 0;
		foreach ( $files as $file ) {
			if ( in_array( $file, $keep, true ) ) {
				continue;
			}

			foreach ( $bases as $base ) {
				$pattern = '/^' . preg_quote( $base, '/' ) . '(?:-scaled)?-\d+x\d+(?:-\d+)?\.' . preg_quote( $ext, '/' ) . '$/i';
				if ( ! preg_match( $pattern, $file ) || self::file_belongs_to_another_attachment( $attachment_id, $subdir, $file ) ) {
					continue;
				}

				wp_delete_file( $dir . $file );
				\SIRSC\Helper\debug( 'Removed the unreferenced sub-size file ' . $file . ' of ' . $attachment_id, true, true );
				++$deleted;
				break;
			}
		}

		return $deleted;
	}

	/**
	 * Check if a file in the uploads folder is the main file or a sub-size of an attachment other than the given one.
	 *
	 * @param  int    $attachment_id The attachment that is being processed.
	 * @param  string $subdir        The uploads sub-folder of the file (e.g. 2026/11).
	 * @param  string $file          The file name.
	 * @return bool
	 */
	public static function file_belongs_to_another_attachment( int $attachment_id, string $subdir, string $file ): bool {
		global $wpdb;

		$relative = ( '.' === $subdir ? '' : $subdir . '/' ) . $file;
		$main     = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s AND post_id <> %d LIMIT 1", $relative, $attachment_id ) ); // phpcs:ignore
		if ( ! empty( $main ) ) {
			return true;
		}

		$sub = $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attachment_metadata' AND post_id <> %d AND meta_value LIKE %s LIMIT 1", $attachment_id, '%' . $wpdb->esc_like( '"' . $file . '"' ) . '%' ) ); // phpcs:ignore
		return ! empty( $sub );
	}

	/**
	 * Check that a generated file is safe to be deleted for an attachment: it is inside the uploads folder and, when the
	 * attachment metadata does not list it (a stray file found by its name), it does not belong to another attachment.
	 *
	 * @param  int    $attachment_id Attachment ID.
	 * @param  string $path          Absolute path of the file.
	 * @return bool
	 */
	public static function can_delete_generated_file( int $attachment_id, string $path ): bool {
		$basedir = trailingslashit( wp_upload_dir()['basedir'] );
		if ( '' === $path || 0 !== strpos( $path, $basedir ) || false !== strpos( $path, '..' ) ) {
			return false;
		}

		$relative = ltrim( substr( $path, strlen( $basedir ) ), '/' );
		$name     = wp_basename( $relative );
		$meta     = (array) wp_get_attachment_metadata( $attachment_id );
		$own      = [ wp_basename( (string) ( $meta['file'] ?? '' ) ), wp_basename( (string) ( $meta['original_image'] ?? '' ) ) ];
		foreach ( (array) ( $meta['sizes'] ?? [] ) as $info ) {
			$own[] = wp_basename( (string) ( $info['file'] ?? '' ) );
		}
		if ( in_array( $name, $own, true ) && dirname( $relative ) === dirname( (string) ( $meta['file'] ?? '' ) ) ) {
			// Listed by the metadata of this attachment.
			return true;
		}

		return ! self::file_belongs_to_another_attachment( $attachment_id, dirname( $relative ), $name );
	}

	/**
	 * Execute the removal of an attachment image size and file.
	 *
	 * @param  int    $id    The attachment id.
	 * @param  string $size  The specified image size.
	 * @param  string $fname A specified filename.
	 * @param  array  $image Maybe the previously computed attachment metadata.
	 * @return bool|string
	 */
	public static function execute_specified_attachment_file_delete( $id = 0, $size = '', $fname = '', &$image = [] ) {
		if ( empty( $image ) ) {
			$image = wp_get_attachment_metadata( $id );
		}

		if ( ! empty( $fname ) ) {
			\SIRSC\Action\cleanup_attachment_one_size_file( $id, $size, $fname );
		} else {
			\SIRSC\Action\cleanup_attachment_one_size( $id, $size );
		}
		$image = wp_get_attachment_metadata( $id );

		return true;
	}

	/**
	 * Check if the attached image is required to be replaced with the "Force Original" from the settings.
	 *
	 * @param  int    $meta_id    Post meta id.
	 * @param  int    $post_id    Post ID.
	 * @param  string $meta_key   Post meta key.
	 * @param  array  $meta_value Post meta value.
	 */
	public static function process_filtered_attachments( $meta_id = '', $post_id = '', $meta_key = '', $meta_value = '' ) {
		if ( empty( $post_id ) || empty( $meta_value ) || '_wp_attachment_metadata' !== $meta_key ) {
			// Fail-fast.
			return;
		}

		if ( ! wp_attachment_is_image( $post_id ) ) {
			// Fail-fast.
			return;
		}

		\SIRSC\Helper\notify_doing_sirsc();
		self::load_settings_for_post_id( $post_id );

		\SIRSC\Helper\debug( 'FIRST METADATA SAVED ' . print_r( $meta_value, 1 ), true, true );

		if ( ! empty( self::$settings['force_original_to'] ) ) {
			$file    = get_attached_file( $post_id );
			$fo_orig = self::$settings['force_original_to'];
			$size    = self::get_all_image_sizes( $fo_orig );
			if ( ! empty( $size ) ) {
				// Only when the size is registered (it could have been removed since the setting was saved).
				self::swap_full_with_another_size( $post_id, $file, $fo_orig, $size['crop'], 0 );
			}
		}

		\SIRSC\Helper\debug( 'START PROCESS ALL REMAINING SIZES FOR ' . $post_id, true, true );
		\SIRSC\Helper\make_images_if_not_exists( $post_id, 'all', '', 0, false );

		$meta = wp_get_attachment_metadata( $post_id );
		update_post_meta( $post_id, '_sirsc_attachment_metadata', $meta );
	}

	/**
	 * Prefilter and fix the file name on upload, following the best practice
	 * for SEO and accessibility when it comes to the filenames.
	 *
	 * @param  string        $filename Unique file name.
	 * @param  string        $ext      File extension. Example: ".png".
	 * @param  string        $dir      Directory path.
	 * @param  callable|null $callback Callback function that generates the unique file name.
	 * @param  array         $alt      Array of alternate file names that were checked for collisions.
	 * @param  int|string    $number   The highest number used or an empty string if unused.
	 * @return string
	 */
	public static function upload_name_prefilter( $filename = '', $ext = '', $dir = '', $callback = null, $alt = [], $number = '' ) {

		$ext = strtolower( $ext );
		if ( empty( $filename )
			|| ! in_array( $ext, [ '.gif', '.png', '.jpg', '.jpeg', '.webp', '.svg', '.avif' ], true ) ) {
			// Fail-fast.
			return $filename;
		}

		$count   = 0;
		$initial = substr( $filename, 0, -1 * strlen( $ext ) );
		if ( empty( $number ) ) {
			$name = substr( $filename, 0, -1 * strlen( $ext ) );
		} else {
			$suffix = '-' . $number;
			if ( substr( $initial, -1 * strlen( $suffix ) ) !== $suffix ) {
				// The `$number` is set, but the file name does not end with it, which means that a filter that ran before
				// this one already removed the numeric suffix on purpose (e.g. the core sideload for the client-side media
				// processing keeps the names of the sub-sizes generated in the browser). There is nothing to fix here.
				return $filename;
			}

			$name = substr( $filename, 0, -1 * ( strlen( $ext ) + strlen( (string) $number ) + 1 ) );
		}

		$name = strtolower( str_replace( '.', '-', $name ) );
		$name = str_replace( '_', '-', $name );
		$name = str_replace( '---', '-', $name );

		// Scaled is a reserved word.
		if ( '-scaled' === substr( $name, -7 ) ) {
			$name = substr( $name, 0, -7 );
		}

		if ( $initial === $name ) {
			// Fail-fast, nothig to fix in the filename.
			return $filename;
		}

		// Use scandir, just like core does.
		$files = @scandir( $dir );
		if ( ! empty( $files ) ) {
			foreach ( $files as $file ) {
				if ( ! substr_count( $file, $name ) ) {
					continue;
				}

				if ( substr( $file, 0, strlen( $name ) ) !== $name ) {
					continue;
				}

				$fname = explode( '.', $file );
				$fext  = '.' . end( $fname );
				if ( $ext !== $fext ) {
					continue;
				}

				$test = explode( $name, $file );
				if ( ! empty( $test[1] ) && substr_count( $test[1], 'x' ) ) {
					continue;
				}

				++$count;
			}
		}

		if ( $count > 0 ) {
			$filename = strtolower( $name . '-' . $count . $ext );
		} else {
			$filename = strtolower( $name . $ext );
		}

		return $filename;
	}

	/**
	 * Admin featured size.
	 *
	 * @param  string $size         Initial size.
	 * @param  int    $thumbnail_id Attachment ID.
	 * @param  int    $post         Post ID.
	 * @return string
	 */
	public static function admin_featured_size( $size, $thumbnail_id = 0, $post = 0 ) {
		$override = get_option( 'sirsc_admin_featured_size' );
		if ( ! empty( $override ) ) {
			return $override;
		}
		return $size;
	}

	/**
	 * Attempt to refresh extra info in the footer of the image details lightbox.
	 */
	public static function refresh_extra_info_footer() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- no need to continue
		if ( empty( $_REQUEST['sirsc_data'] ) ) {
			// Fail-fast.
			return;
		}

		$data = self::has_sirsc_data();
		$id   = ( ! empty( $data['post_id'] ) ) ? (int) $data['post_id'] : 0;
		if ( empty( $id ) ) {
			// Fail-fast.
			return;
		}

		self::the_document_ready_js( 'sirsc_refresh_extra_info_footer( \'' . (int) $id . '\', \'#sirsc-extra-info-footer-' . (int) $id . '\' );' );
	}

	/**
	 * Add the plugin settings and plugin URL links.
	 *
	 * @param array $links The plugin links.
	 */
	public static function plugin_action_links( $links ) {
		$all   = [];
		$all[] = '<a href="' . esc_url( self::$plugin_url ) . '">' . esc_html__( 'Settings', 'sirsc' ) . '</a>';
		$all[] = '<a href="https://iuliacazan.ro/image-regenerate-select-crop">' . esc_html__( 'Plugin URL', 'sirsc' ) . '</a>';
		$all   = array_merge( $all, $links );
		return $all;
	}
}

// Create the class name alias.
class_alias( 'SIRSC_Image_Regenerate_Select_Crop', 'SIRSC' );

$sirsc = SIRSC::get_instance();
require_once SIRSC_DIR . 'inc/placeholder.php';

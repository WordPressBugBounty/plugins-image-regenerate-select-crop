<?php
/**
 * Export/Import extension.
 *
 * @package sirsc
 * @version 8.0.0
 */

// phpcs:disable WordPress.WP.I18n.TextDomainMismatch
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

defined( 'ABSPATH' ) || exit;

/**
 * Class for Image Regenerate & Select Crop plugin adon Export/Import.
 */
class SIRSC_Adons_Import_Export {

	const ADON_PAGE_SLUG = 'sirsc-adon-import-export';
	const ADON_SLUG      = 'import-export';

	/**
	 * Class options.
	 *
	 * @var array
	 */
	public static $options = [
		'sirsc_settings',
		'sirsc_user_custom_rules',
		'sirsc_user_custom_rules_usable',
		'sirsc_use_custom_image_sizes',
		'sirsc_override_large_size',
		'sirsc_override_medium_size',
	];

	/**
	 * Class instance.
	 *
	 * @var object
	 */
	private static $instance;

	/**
	 * Get active object instance
	 *
	 * @return object
	 */
	public static function get_instance() { // phpcs:ignore
		if ( ! self::$instance ) {
			self::$instance = new SIRSC_Adons_Import_Export();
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
		if ( ! class_exists( 'SIRSC_Image_Regenerate_Select_Crop' ) ) {
			return;
		}

		if ( is_admin() ) {
			add_action( 'init', [ get_called_class(), 'maybe_import_settings' ], 60 );
			add_action( 'admin_menu', [ get_called_class(), 'adon_admin_menu' ], 20 );
		}
	}

	/**
	 * Get options.
	 */
	public static function get_options() {
		$post_types = \SIRSC\Helper\get_all_post_types_plugin();
		if ( ! empty( $post_types ) ) {
			foreach ( $post_types as $key => $value ) {
				self::$options[] = 'sirsc_settings_' . $key;
			}
		}
	}

	/**
	 * Prepate the options export string.
	 *
	 * @return string
	 */
	public static function prepare_export_string() { // phpcs:ignore
		self::get_options();
		$export = [];
		foreach ( self::$options as $key ) {
			$export[ $key ] = get_option( $key, '' );
		}

		$json = wp_json_encode( $export, JSON_PRETTY_PRINT );
		return false === $json ? '' : $json;
	}

	/**
	 * Parse the imported string into the options array: a JSON string (the format of the export), or a serialized
	 * string (the format exported by the older versions of the plugin).
	 *
	 * @param  string $set The imported string.
	 * @return array|false
	 */
	public static function parse_import_string( $set ) {
		$set = trim( (string) $set );
		if ( '' === $set ) {
			return false;
		}

		if ( is_serialized( $set ) ) {
			// Legacy export. Never instantiate objects from the imported string.
			$array = unserialize( $set, [ 'allowed_classes' => false ] ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize
			return is_array( $array ) ? $array : false;
		}

		$array = json_decode( $set, true );
		return ( JSON_ERROR_NONE === json_last_error() && is_array( $array ) ) ? $array : false;
	}

	/**
	 * Check if a value is or contains an object or a serialized string (the options of the plugin are only scalars and arrays).
	 *
	 * @param  mixed $value The value.
	 * @return bool
	 */
	public static function contains_object( $value ): bool {
		if ( is_object( $value ) ) {
			return true;
		}
		if ( is_string( $value ) && is_serialized( $value ) ) {
			// The options are read with `maybe_unserialize`, a serialized string would be turned into an object later.
			return true;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $item ) {
				if ( self::contains_object( $item ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * Maybe import settings.
	 */
	public static function maybe_import_settings() {
		$nonce = filter_input( INPUT_POST, '_sirsc_adon_export_settings_nonce', FILTER_DEFAULT );
		if ( ! empty( $nonce ) && wp_verify_nonce( $nonce, '_sirsc_adon_export_settings_action' ) ) {
			$error   = 0;
			$invalid = false;
			$empty   = false;
			if ( current_user_can( 'manage_options' ) ) {
				// Maybe update settings.
				$set = filter_input( INPUT_POST, 'sirsc-import-settings', FILTER_DEFAULT );
				if ( ! empty( $set ) ) {
					// Only touch the options that the export contains, and never keep an object.
					$array = self::parse_import_string( $set );
					self::get_options();
					if ( is_array( $array ) && ! empty( $array ) ) {
						$applied = 0;
						foreach ( $array as $key => $value ) {
							if ( ! in_array( $key, self::$options, true ) || self::contains_object( $value ) ) {
								// Not one of the plugin options, or the value holds an object.
								continue;
							}
							++$applied;
							if ( empty( $value ) ) {
								delete_option( $key );
							} else {
								update_option( $key, $value );
							}
						}
						if ( empty( $applied ) ) {
							// Valid JSON, but none of the plugin settings is in it.
							++$error;
							$empty = true;
						} else {
							add_action( 'admin_notices', function () {
								printf(
									'<div class="%1$s"><p>%2$s</p></div>',
									esc_attr( 'notice notice-success is-dismissible' ),
									esc_html( __( 'The plugin settings have been imported successfully.', 'sirsc' ) )
								);
							} );
						}
					} else {
						++$error;
						$invalid = true;
					}
				} else {
					++$error;
				}
			} else {
				++$error;
			}

			if ( ! empty( $error ) ) {
				$message = __( 'The plugin settings were not imported, something went wrong.', 'sirsc' );
				if ( $invalid ) {
					$message = __( 'The plugin settings were not imported, the string is not a valid JSON.', 'sirsc' );
				} elseif ( $empty ) {
					$message = __( 'The plugin settings were not imported, the string does not contain any of the plugin settings.', 'sirsc' );
				}
				add_action( 'admin_notices', function () use ( $message ) {
					printf(
						'<div class="%1$s"><p>%2$s</p></div>',
						esc_attr( 'notice notice-error is-dismissible' ),
						esc_html( $message )
					);
				} );
			}
		}
	}

	/**
	 * Maybe register the image sizes.
	 */
	public static function maybe_register_custom_image_sizes_snippet() { // phpcs:ignore
		$all = maybe_unserialize( get_option( 'sirsc_use_custom_image_sizes' ) );
		if ( empty( $all['sizes'] ) ) {
			// Fail-fast, no custom image sizes registered.
			return;
		} else {
			$snippet = '';
			foreach ( $all['sizes'] as $i => $value ) {
				if ( ! empty( $value['name'] ) && is_scalar( $value['name'] )
					&& ( ! empty( $value['width'] ) || ! empty( $value['height'] ) ) ) {
					$crop     = ( ! empty( $value['crop'] ) ) ? 'true' : 'false';
					$snippet .= PHP_EOL . '			add_image_size( ' . "'" . sanitize_key( (string) $value['name'] ) . "'" . ', ' . (int) $value['width'] . ', ' . (int) $value['height'] . ', ' . $crop . ' );';
				}
			}

			if ( ! empty( $snippet ) ) {
				$text  = '<?php';
				$text .= PHP_EOL . 'add_action( \'after_setup_theme\', \'sirsc_legacy_image_sizes\' );';
				$text .= PHP_EOL . 'if ( ! function_exists( \'sirsc_legacy_image_sizes\' ) ) {';
				$text .= PHP_EOL . '	/**';
				$text .= PHP_EOL . '	 * Register the image sizes that were defined with the';
				$text .= PHP_EOL . '	 * Image Regenerate & Select Crop plugin.';
				$text .= PHP_EOL . '	 */';
				$text .= PHP_EOL . '	function sirsc_legacy_image_sizes() {';
				$text .= PHP_EOL . '		if ( ! class_exists( \'SIRSC_Image_Regenerate_Select_Crop\' ) ) {';
				$text .= $snippet;
				$text .= PHP_EOL . '		}';
				$text .= PHP_EOL . '	}';
				$text .= PHP_EOL . '}';

				$snippet = $text;
			}

			return $snippet;
		}
	}

	/**
	 * Add the plugin menu.
	 */
	public static function adon_admin_menu() {
		add_submenu_page(
			'image-regenerate-select-crop-settings',
			__( 'Import/Export', 'sirsc' ),
			__( 'Import/Export', 'sirsc' ),
			'manage_options',
			self::ADON_PAGE_SLUG,
			[ get_called_class(), 'adon_page' ]
		);
	}

	/**
	 * Add the plugin menu.
	 */
	public static function adon_page() {
		$export  = self::prepare_export_string();
		$snippet = self::maybe_register_custom_image_sizes_snippet();

		SIRSC_Adons::check_adon_valid( self::ADON_SLUG );
		$desc = SIRSC_Adons::get_adon_details( self::ADON_SLUG, 'description' );
		?>
		<div class="wrap sirsc-settings-wrap sirsc-feature">
			<?php
			\SIRSC\Admin\show_plugin_top_info();
			\SIRSC\Admin\maybe_all_features_tab();
			?>

			<div class="sirsc-tabbed-menu-content">
				<p><?php echo \wp_kses_post( $desc ); ?></p>
				<?php require_once __DIR__ . '/parts/areas.php'; ?>
			</div>
		</div>
		<?php
	}
}

// Instantiate the class.
SIRSC_Adons_Import_Export::get_instance();

<?php
/**
 * Description: The adons API component of the Image Regenerate & Select Crop plugin.
 *
 * @package sirsc
 */

// phpcs:disable WordPress.WP.I18n.TextDomainMismatch

\defined( 'ABSPATH' ) || exit;

/**
 * Adons API class for SIRSC plugin.
 */
class SIRSC_Adons_API {
	const PLUGIN_PREFIX     = 'sirsc-adons-api';
	const PLUGIN_API_URL    = 'https://iuliacazan.ro/wp-json/klk/v2';
	const PLUGIN_STORE_CODE = 'g8e27lE005UMhzK';

	/**
	 * Class instance
	 *
	 * @var object
	 */
	private static $instance;

	/**
	 * Get the class current instance.
	 *
	 * @return object
	 */
	public static function get_instance() { // phpcs:ignore
		if ( ! self::$instance ) {
			self::$instance = new SIRSC_Adons_API();
		}
		return self::$instance;
	}

	/**
	 * Class constructor
	 */
	public function __construct() {
		self::init();
	}

	/**
	 * The class init.
	 */
	public static function init() {
		add_filter( 'http_request_args', [ get_called_class(), 'bypass_curl_args_local' ], 10, 2 );
	}

	/**
	 * Bypass cUrl certificate check, only for the local development environments (the license data must not travel
	 * unverified on the real sites). `wp_get_environment_type()` exists since WP 5.5, there is no bypass before.
	 *
	 * @param  array  $r   Arguments.
	 * @param  string $url Url.
	 * @return array
	 */
	public static function bypass_curl_args_local( $r, $url ) { // phpcs:ignore
		if ( function_exists( 'wp_get_environment_type' ) && 'local' === wp_get_environment_type() && substr_count( $url, self::PLUGIN_API_URL ) ) {
			$r['sslverify'] = false;
		}
		return $r;
	}

	/**
	 * Make an API call.
	 *
	 * @param  string $action API action.
	 * @param  array  $args   Call arguments.
	 * @return boolean|object
	 */
	public static function do_api_call( $action, $args = [] ) { // phpcs:ignore
		$result  = false;
		$default = [
			'action'     => $action,
			'store_code' => self::PLUGIN_STORE_CODE,
			'domain'     => get_site_url(),
		];

		$response = wp_remote_post( self::PLUGIN_API_URL . '/' . $action, [
			'method'  => 'POST',
			'timeout' => 15,
			'body'    => array_merge( $default, $args ),
		] );
		if ( ! is_wp_error( $response ) ) {
			$data = wp_remote_retrieve_body( $response );
			if ( is_wp_error( $data ) ) {
				$result = false;
			} else {
				$result = (object) json_decode( $data );
			}
		}
		return $result;
	}

	/**
	 * Deal with errors.
	 *
	 * @param string $slug   The extension slug.
	 * @param mixed  $errors Maybe errors.
	 */
	public static function deal_with_errors( $slug, $errors ) { // phpcs:ignore
		$error = '';
		if ( ! empty( $errors ) ) {
			$error  = 'ERROR: ';
			$error .= ! empty( $errors->license_key ) ? implode( ' ', array_map( 'strval', (array) $errors->license_key ) ) : '';
			$error .= ! empty( $error ) ? ' ' : '';
			$error .= ! empty( $errors->activation_id ) ? implode( ' ', array_map( 'strval', (array) $errors->activation_id ) ) : '';
			$error  = '<div class="sirsc-message error">' . esc_html( trim( $error ) ) . '</div>';
		}

		// The adon stays activated (the user choice), but it is not available without a valid license.
		self::update_adon_properties( $slug, [
			'key_message'         => trim( $error ),
			'key_error'           => trim( wp_strip_all_tags( $error ) ),
			'activation_id'       => '',
			'activation_response' => '',
			'available'           => false,
		] );
		delete_transient( 'sirsc-adon-check-' . $slug );
	}

	/**
	 * Activate a license key.
	 *
	 * @param string $slug The extension slug.
	 * @param string $sku  The extension SKU.
	 * @param string $key  The extension license_key.
	 */
	public static function activate_license_key( $slug, $sku, $key ) { // phpcs:ignore
		self::update_adon_property( $slug, 'license_key', $key );
		self::update_adon_property( $slug, 'key_error', '' );
		$rez = self::do_api_call( 'activate', [
			'sku'         => $sku,
			'license_key' => $key,
		] );
		if ( ! empty( $rez->data ) ) {
			if ( ! empty( $rez->data->activation_id ) ) {
				self::update_adon_property( $slug, 'activation_id', $rez->data->activation_id );
				self::update_adon_property( $slug, 'activation_response', $rez->data );
				if ( ! empty( $rez->data->status ) && 'active' === $rez->data->status ) {
					self::update_adon_property( $slug, 'available', true );
					self::update_adon_property( $slug, 'key_message', '<div class="sirsc-message success">' . esc_html( (string) $rez->message ) . '</div>' );
					self::update_adon_property( $slug, 'key_error', '' );
				} else {
					self::update_adon_property( $slug, 'key_message', '<div class="sirsc-message warning">' . esc_html( (string) $rez->message ) . '</div>' );
				}
			}
		}

		if ( ! empty( $rez->errors ) ) {
			self::deal_with_errors( $slug, $rez->errors );
		}

		delete_transient( 'sirsc-adon-check-' . $slug );
	}

	/**
	 * Validate a license key.
	 *
	 * @param string $slug The extension slug.
	 * @param string $sku  The extension SKU.
	 * @param string $key  The extension license_key.
	 * @param string $id   The activation ID.
	 */
	public static function validate_license_key( $slug, $sku, $key, $id ) { // phpcs:ignore
		if ( ! empty( $id ) ) {
			$rez = self::do_api_call( 'validate', [
				'sku'           => $sku,
				'license_key'   => $key,
				'activation_id' => $id,
			] );
			if ( ! empty( $rez->data ) ) {
				if ( ! empty( $rez->data->status ) && 'active' === $rez->data->status ) {
					self::update_adon_property( $slug, 'available', true );
					self::update_adon_property( $slug, 'key_message', '<div class="sirsc-message success">' . esc_html( (string) $rez->message ) . '</div>' );
					self::update_adon_property( $slug, 'key_error', '' );
					return;
				}
			}
			if ( ! empty( $rez->errors ) ) {
				self::deal_with_errors( $slug, $rez->errors );
			}
		}
	}

	/**
	 * Deactivate a license key.
	 *
	 * @param string $slug The extension slug.
	 * @param string $sku  The extension SKU.
	 * @param string $key  The extension license_key.
	 * @param string $id   The activation ID.
	 */
	public static function deactivate_license_key( $slug, $sku, $key, $id ) { // phpcs:ignore
		$rez = self::do_api_call( 'deactivate', [
			'sku'           => $sku,
			'license_key'   => $key,
			'activation_id' => $id,
		] );
	}

	/**
	 * Update adon property.
	 *
	 * @param string $slug  The extension slug.
	 * @param string $prop  The extension property.
	 * @param string $value The extension property value.
	 */
	public static function update_adon_property( $slug, $prop, $value ) { // phpcs:ignore
		self::update_adon_properties( $slug, [ $prop => $value ] );
	}

	/**
	 * Update multiple adon properties at once.
	 *
	 * @param string $slug  The extension slug.
	 * @param array  $props The extension properties and values.
	 */
	public static function update_adon_properties( $slug, $props ) { // phpcs:ignore
		$all = SIRSC_Adons::$adons;
		if ( ! empty( $all[ $slug ] ) ) {
			$all[ $slug ] = array_merge( $all[ $slug ], $props );
			update_option( 'sirsc_adons_list', $all );
			SIRSC_Adons::detect_adons();
		}
	}

	/**
	 * Reset the license data of an adon (the activated status is preserved).
	 *
	 * @param string $slug The extension slug.
	 */
	public static function reset_license_data( $slug ) { // phpcs:ignore
		self::update_adon_properties( $slug, [
			'license_key'         => '',
			'key_message'         => '',
			'key_error'           => '',
			'activation_id'       => '',
			'activation_response' => '',
			'available'           => false,
		] );
	}
}

// Initialize the class.
SIRSC_Adons_API::get_instance();

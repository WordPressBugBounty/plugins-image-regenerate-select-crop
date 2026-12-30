<?php
/**
 * Helper functions for SIRSC integration.
 *
 * @package sirsc
 */

declare( strict_types=1 );
namespace SIRSC\Integration;

// phpcs:disable WordPress.WP.I18n.TextDomainMismatch

\defined( 'ABSPATH' ) || exit;

// WooCommerce integration hooks.
\add_action( 'woocommerce_admin_after_product_gallery_item', __NAMESPACE__ . '\\maybe_wc_gallery_buttons', 60, 2 );
\add_filter( 'woocommerce_background_image_regeneration', __NAMESPACE__ . '\\maybe_disable_wc_regeneration', 30 );
\add_filter( 'woocommerce_resize_images', __NAMESPACE__ . '\\maybe_disable_wc_resize', 99 );

// EWWW plugin integration hooks.
\add_action( 'update_option_ewww_image_optimizer_disable_resizes', __NAMESPACE__ . '\\sync_sirsc_ewww', 10, 3 );
\add_action( 'update_option_sirsc_settings', __NAMESPACE__ . '\\sync_ewww_sirsc', 10, 3 );

/**
 * Support for WooCommerce product gallery. Append or display the button for
 * generating the missing image sizes and request individual crop of images.
 *
 * @param int $post_id      The main post ID.
 * @param int $thumbnail_id The attachemnt ID.
 */
function maybe_wc_gallery_buttons( $post_id = 0, $thumbnail_id = 0 ) { // phpcs:ignore
	$content = str_replace( '&nbsp;', '', \SIRSC\Admin\append_image_generate_button( '', $post_id, $thumbnail_id, 'tiny' ) );

	echo $content; // phpcs:ignore
}

/**
 * Check if the setting that turns off the WooCommerce images regeneration is enabled.
 *
 * @return bool
 */
function wc_regeneration_is_disabled(): bool {
	$settings = \SIRSC::$settings;
	if ( empty( $settings ) ) {
		// The settings might not be loaded yet (e.g. a front-end request).
		$settings = \get_option( 'sirsc_settings', [] );
	}

	return ! empty( $settings['disable_woo_thregen'] );
}

/**
 * Maybe disable the background images processing from WooCommerce.
 *
 * @param  bool $allow Initial value for the filter.
 * @return bool
 */
function maybe_disable_wc_regeneration( bool $allow ): bool {
	if ( wc_regeneration_is_disabled() ) {
		\remove_all_filters( 'woocommerce_background_image_regeneration' );
		return false;
	}

	return $allow;
}

/**
 * Maybe disable the on-the-fly resize from WooCommerce.
 *
 * When an image size that WooCommerce uses (the product thumbnail, the single product image or the gallery
 * thumbnail) is requested and the file is missing, WooCommerce generates it during the request. That is the same
 * kind of regeneration as the one that happens in the background, so it follows the same setting, and the
 * image sizes remain under the control of this plugin (the sizes that are ignored or excluded are not created).
 *
 * @param  bool $allow Initial value for the filter.
 * @return bool
 */
function maybe_disable_wc_resize( bool $allow ): bool {
	if ( wc_regeneration_is_disabled() ) {
		return false;
	}

	return $allow;
}

/**
 * Sync SIRSC settings with EWWW.
 *
 * @param mixed  $old_value Old option value.
 * @param mixed  $value     New option value.
 * @param string $option    Option name.
 */
function sync_sirsc_ewww( $old_value, $value, $option ) { // phpcs:ignore
	if ( empty( \SIRSC::$settings['sync_settings_ewww'] ) ) {
		return;
	}

	$val = ( ! empty( $value ) ) ? array_keys( $value ) : [];

	\SIRSC::$settings['complete_global_ignore'] = $val;
	\update_option( 'sirsc_settings', \SIRSC::$settings );
}

/**
 * Sync EWWW settings with SIRSC.
 *
 * @param mixed  $old_value Old option value.
 * @param mixed  $value     New option value.
 * @param string $option    Option name.
 */
function sync_ewww_sirsc( $old_value, $value, $option ) { // phpcs:ignore
	if ( empty( \SIRSC::$settings['sync_settings_ewww'] ) ) {
		return;
	}

	$val  = $value['complete_global_ignore'];
	$list = [];
	if ( ! empty( $val ) ) {
		foreach ( $val as $size ) {
			$list[ $size ] = true;
		}
	}
	\update_option( 'ewww_image_optimizer_disable_resizes', $list );
}

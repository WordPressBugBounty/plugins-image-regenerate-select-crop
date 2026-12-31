<?php
/**
 * Helper functions for SIRSC placeholder.
 *
 * @package sirsc
 */

declare( strict_types=1 );
namespace SIRSC\Placeholder;

// phpcs:disable WordPress.WP.I18n.TextDomainMismatch

\defined( 'ABSPATH' ) || exit;

\define( 'SIRSC_PLACEHOLDER_DIR', SIRSC_DIR . 'assets/placeholders' );
\define( 'SIRSC_PLACEHOLDER_URL', \esc_url( SIRSC_URL . 'assets/placeholders' ) );

\add_filter( 'image_downsize', __NAMESPACE__ . '\\image_downsize_placeholder_force_global', 10, 3 );
\add_filter( 'image_downsize', __NAMESPACE__ . '\\image_downsize_placeholder_only_missing', 10, 3 );
\add_filter( 'init', __NAMESPACE__ . '\\prepare_folder', 10, 3 );
\add_filter( 'render_block_core/image', __NAMESPACE__ . '\\image_block_placeholder', 30, 2 );
\add_filter( 'wp_calculate_image_srcset', __NAMESPACE__ . '\\srcset_without_missing_files', 30, 5 );
\add_filter( 'rest_prepare_attachment', __NAMESPACE__ . '\\rest_attachment_placeholder', 30, 2 );
\add_action( 'rest_api_init', __NAMESPACE__ . '\\register_rest_post_placeholders' );
\add_filter( 'wp_insert_post_data', __NAMESPACE__ . '\\restore_missing_images_on_save', 5 );

/**
 * Whether the request is for the admin side: the admin screens, and the REST requests of the logged in editors (the editor screens), where
 * the placeholders must not replace the existing images (only the missing ones, see rest_attachment_placeholder()).
 *
 * @return bool
 */
function is_admin_side() {
	return \is_admin() || ( \defined( 'REST_REQUEST' ) && REST_REQUEST && \is_user_logged_in() && \current_user_can( 'upload_files' ) );
}

/**
 * Prepare placeholders folder.
 */
function prepare_folder() {
	if ( empty( \SIRSC::$settings['placeholders'] ) ) {
		// Fail-fast, not the expected setting.
		return;
	}

	if ( ! file_exists( SIRSC_PLACEHOLDER_DIR ) ) {
		@wp_mkdir_p( SIRSC_PLACEHOLDER_DIR ); // phpcs:ignore
	}
}

/**
 * Regenerate all placeholders.
 */
function regenerate_all_placeholders() {
	$files = glob( SIRSC_PLACEHOLDER_DIR . '/*' );
	if ( ! empty( $files ) ) {
		foreach ( $files as $file ) {
			if ( is_file( $file ) ) {
				\wp_delete_file( $file );
			}
		}
	}

	get_placeholder_url_for_subsize( 'full', true, true );
	$sizes = \SIRSC::get_all_image_sizes();
	if ( ! empty( $sizes ) ) {
		foreach ( $sizes as $n => $s ) {
			get_placeholder_url_for_subsize( $n, true, true );
		}
	}
}

/**
 * Replace all the front side images retrieved programmatically with wp function
 * with the placeholders instead of the full size image.
 *
 * @param string $f  The file.
 * @param int    $id The post ID.
 * @param string $s  The size slug.
 */
function image_downsize_placeholder_force_global( $f, $id, $s ) { // phpcs:ignore
	if ( is_admin_side() ) {
		// Fail-fast, this is in admin.
		return $f;
	}

	if ( empty( \SIRSC::$settings['placeholders']['force_global'] ) ) {
		// Fail-fast, not the expected setting.
		return $f;
	}

	if ( is_array( $s ) ) {
		$s = implode( 'x', $s );
	}

	$url = get_placeholder_url_for_subsize( $s );
	if ( empty( $url ) ) {
		// Fail-fast, there is no placeholder (e.g. the folder is not writable).
		return $f;
	}

	$size = \SIRSC::get_all_image_sizes( $s );
	return [ $url, $size['width'] ?? 0, $size['height'] ?? 0, true ];
}

/**
 * Replace the missing images sizes with the placeholders instead of the full size image. As the "image size name" is specified, we know what width and height the resulting image should have. Hence, first, the potential image width and height are matched against the entire set of image sizes defined in order to identify if there is the exact required image either an alternative file with the specific required width and height already generated for that width and height but with another "image size name" in the database or not. Basically, the first step is to identify if there is an image with the required width and height. If that is identified, it will be presented, regardless of the fact that the "image size name" is the requested one or it is not even yet defined for this specific post (due to a later definition of the image in the project development). If the image to be presented is not identified at any level, then the code is trying to identify the appropriate theme placeholder for the requested "image size name". For that we are using the placeholder function with the requested "image size name". If the placeholder exists, then this is going to be presented, else we are logging the missing placeholder alternative that can be added in the get_placeholder_url_for_subsize function.
 *
 * @param string $f  The file.
 * @param int    $id The pot ID.
 * @param string $s  The size slug.
 */
function image_downsize_placeholder_only_missing( $f, $id, $s ) { // phpcs:ignore
	if ( is_admin_side() ) {
		// Fail-fast, this is in admin.
		return $f;
	}

	if ( empty( \SIRSC::$settings['placeholders']['only_missing'] ) ) {
		// Fail-fast, not the expected setting.
		return $f;
	}

	// An SVG that exists has no sub-sizes and is served as it is, whatever size is requested.
	if ( substr_count( (string) \get_post_mime_type( $id ), 'svg' ) && file_exists( (string) \get_attached_file( $id ) ) ) {
		return $f;
	}

	$all_sizes = \SIRSC::get_all_image_sizes();
	if ( 'full' !== $s && is_scalar( $s ) && ! empty( $all_sizes[ $s ] ) ) {
		try {
			$execute    = false;
			$image      = \wp_get_attachment_metadata( $id );
			$filename   = \get_attached_file( $id );
			$rez_img    = \SIRSC\Helper\allow_resize_from_original( $filename, $image, $all_sizes, $s );
			$upload_dir = \wp_upload_dir();
			if ( ! empty( $rez_img['found'] ) ) {
				$url         = str_replace( $upload_dir['basedir'], $upload_dir['baseurl'], $rez_img['path'] );
				$crop        = ( ! empty( $rez_img['is_crop'] ) ) ? true : false;
				$alternative = [ $url, $rez_img['width'], $rez_img['height'], $crop ];
				return $alternative;
			}
			$request_w   = (int) $all_sizes[ $s ]['width'];
			$request_h   = (int) $all_sizes[ $s ]['height'];
			$alternative = [
				'name'         => $s,
				'file'         => $f,
				'width'        => $request_w,
				'height'       => $request_h,
				'intermediate' => true,
			];
			$found_match = false;
			if ( empty( $image ) ) {
				$image = [];
			}
			$image['width']  = ( ! empty( $image['width'] ) ) ? (int) $image['width'] : 0;
			$image['height'] = ( ! empty( $image['height'] ) ) ? (int) $image['height'] : 0;
			if ( $request_w === (int) $image['width'] && $request_h === (int) $image['height'] && ! empty( $image['file'] ) ) {
				$tmp_file = str_replace( basename( $filename ), basename( $image['file'] ), $filename );
				if ( file_exists( $tmp_file ) ) {
					$folder      = str_replace( $upload_dir['basedir'], '', $filename );
					$old_file    = basename( str_replace( $upload_dir['basedir'], '', $filename ) );
					$folder      = str_replace( $old_file, '', $folder );
					$alternative = [
						'name'         => 'full',
						'file'         => $upload_dir['baseurl'] . $folder . basename( $image['file'] ),
						'width'        => (int) $image['width'],
						'height'       => (int) $image['height'],
						'intermediate' => false,
					];
					$found_match = true;
				}
			}
			if ( ! empty( $image['sizes'] ) ) {
				foreach ( $image['sizes'] as $name => $var ) {
					if ( $found_match ) {
						break;
					}
					if ( $request_w === (int) $var['width'] && $request_h === (int) $var['height'] && ! empty( $var['file'] ) ) {
						$tmp_file = str_replace( basename( $filename ), $var['file'], $filename );
						if ( file_exists( $tmp_file ) ) {
							$folder      = str_replace( $upload_dir['basedir'], '', $filename );
							$old_file    = basename( str_replace( $upload_dir['basedir'], '', $filename ) );
							$folder      = str_replace( $old_file, '', $folder );
							$alternative = [
								'name'         => $name,
								'file'         => $upload_dir['baseurl'] . $folder . $var['file'],
								'width'        => (int) $var['width'],
								'height'       => (int) $var['height'],
								'intermediate' => true,
							];
							$found_match = true;
							break;
						}
					}
				}
			}

			if ( ! empty( $alternative ) && $found_match ) {
				// Alternative found.
				return [ $alternative['file'], $alternative['width'], $alternative['height'], $alternative['intermediate'] ];
			} else {
				$url = get_placeholder_url_for_subsize( $s );
				if ( ! empty( $url ) ) {
					// Is intermediate.
					return [ $url, (int) $request_w, (int) $request_h, true ];
				} else {
					return;
				}
			}
		} catch ( ErrorException $e ) {
			error_log( 'sirsc exception ' . print_r( $e, 1 ) ); // phpcs:ignore
		}
	} else {
		$filename = \get_attached_file( $id );
		$mime     = (string) \get_post_mime_type( $id );
		if ( substr_count( $mime, 'svg' ) ) {
			if ( file_exists( $filename ) ) {
				// SVGs that exist should not use placeholders.
				return;
			}
		}
		if ( 'full' === $s && ! empty( $filename ) && file_exists( $filename ) ) {
			// Only the missing images get a placeholder, the full image that exists is served as it is.
			return $f;
		}
	}

	// Fallback.
	$url = get_placeholder_url_for_subsize( $s, false, true );
	if ( ! empty( $url ) ) {
		return [ $url, (int) $s[0] ?? 0, (int) $s[1] ?? 0, false ];
	} else {
		return;
	}
}

/**
 * Generate a placeholder image for a specified image size name.
 *
 * @param string $size    The selected image size slug.
 * @param bool   $update  True if the update is forced, to clear the cache.
 * @param bool   $execute True if the image size should be used as such.
 */
function get_placeholder_url_for_subsize( $size, $update = false, $execute = false ) {
	if ( empty( $size ) ) {
		$size = 'full';
	}

	$alternative = \SIRSC\Helper\maybe_match_size_name_by_width_height( $size );
	if ( ! is_scalar( $size ) ) {
		if ( true === $execute ) {
			$size = implode( 'x', $size );
		} elseif ( ! empty( $alternative ) ) {
			$size = $alternative;
		} else {
			$size = implode( 'x', $size );
		}
	}

	// The size becomes a file name (it can come from a block attribute), keep only the characters of a size name.
	$size = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) $size );
	if ( '' === $size ) {
		$size = 'full';
	}

	$dest = realpath( SIRSC_PLACEHOLDER_DIR ) . '/' . $size . '.svg';
	$url  = \esc_url( SIRSC_PLACEHOLDER_URL . '/' . $size . '.svg' );
	if ( file_exists( $dest ) && ! $update ) {
		// Return the found image url.
		return $url;
	}

	if ( file_exists( $dest ) && $update ) {
		@unlink( $dest ); // phpcs:ignore
	}

	$alls = \SIRSC::get_all_image_sizes_plugin();
	return placeholder_url( $alls, $dest, $url, $size, $alternative );
}

/**
 * Compute placeholder url.
 *
 * @param  array  $sizes       All image sizes.
 * @param  string $dest        The destination path.
 * @param  string $dest_url    The destination url.
 * @param  string $selected    The intended image size.
 * @param  string $alternative The alternative image size.
 * @return string
 */
function placeholder_url( $sizes, $dest, $dest_url = '', $selected = '', $alternative = '' ) {
	if ( empty( $sizes ) && class_exists( 'SIRSC' ) ) {
		$sizes = \SIRSC::get_all_image_sizes_plugin();
	}

	$name = $selected;
	if ( 'full' === $selected ) {
		// Compute the full fallback for a width and height.
		$name = 'full';
		if ( ! empty( $alternative ) && 'full' !== $alternative ) {
			$name = $alternative;
		} elseif ( ! empty( $sizes['large'] ) ) {
			$name = 'large';
		} elseif ( ! empty( $sizes['medium_large'] ) ) {
			$name = 'medium_large';
		}
	}

	if ( ! empty( $sizes[ $name ] ) ) {
		$width  = $sizes[ $name ]['width'] ?? 0;
		$height = $sizes[ $name ]['height'] ?? 0;
	} else {
		$size   = explode( 'x', $name );
		$width  = $size[0] ?? 0;
		$height = $size[1] ?? 0;
	}

	$width  = (int) $width;
	$height = (int) $height;
	$text   = $width . 'x' . $height;

	if ( empty( $width ) ) {
		$width = ! empty( $height ) ? ceil( $height / 2 ) : 1200;
	}
	if ( empty( $height ) ) {
		$height = ! empty( $width ) ? ceil( $width / 2 ) : 1200;
	}

	if ( ! \wp_is_writable( SIRSC_PLACEHOLDER_DIR ) ) {
		// The folder is not writable and the placeholder is not requested from an external service (the visitors' data stays on the site).
		return '';
	}

	return make_placeholder_svg( $dest, $name, $text, $width, $height );
}

/**
 * Make placeholder svg and returns the URL.
 *
 * @param  string $dest   Images destination.
 * @param  string $name   Subsize name.
 * @param  string $text   Placeholder text.
 * @param  int    $width  Image width.
 * @param  int    $height Image height.
 * @return string
 */
function make_placeholder_svg( $dest, $name = '', $text = '', $width = 0, $height = 0 ) {
	$font_size1 = 18;
	$font_size2 = 14;
	if ( (int) $width <= 200 ) {
		$font_size1 = 10;
		if ( strlen( $name ) > 20 ) {
			$font_size1 = 5;
		}
	}

	$middle     = $height / 2;
	$color      = \SIRSC\Helper\string2color( $name . $text . $font_size1 );
	$is_light   = \SIRSC\Helper\is_light_color( $color );
	$text_color = $is_light ? '#000' : '#fff';
	$content    = '<svg width="' . $width . '" height="' . $height . '" xmlns="http://www.w3.org/2000/svg"><defs><pattern id="diag-stripes" width="20" height="20" patternUnits="userSpaceOnUse" patternTransform="rotate(45)"><rect width="10" height="20" fill="' . $color . '" /><rect x="10" width="10" height="20" fill="' . $color . 'DD" /></pattern></defs><rect width="100%" height="100%" fill="url(#diag-stripes)"/><text x="50%" y="' . ( $middle - 10 ) . '" dominant-baseline="middle" text-anchor="middle" fill="' . $text_color . '" font-size="' . $font_size1 . '" font-family="system-ui">' . \esc_html( $name ) . '</text><text x="50%" y="' . ( $middle + 10 ) . '" dominant-baseline="middle" text-anchor="middle" fill="' . $text_color . '" fill-opacity="0.6" font-size="' . ( $font_size2 ) . '" font-family="system-ui">' . \esc_html( $text ) . '</text></svg>';

	if ( file_exists( $dest ) ) {
		\wp_delete_file( $dest );
	}

	$url = str_replace( SIRSC_PLACEHOLDER_DIR, SIRSC_PLACEHOLDER_URL, $dest );
	if ( ! file_exists( $dest ) && \wp_is_writable( SIRSC_PLACEHOLDER_DIR ) ) {
		if ( @file_put_contents( $dest, $content ) ) { // phpcs:ignore
			return $url;
		}
	}

	return $url;
}

/**
 * Outputs the placeholder for preview.
 *
 * @param string $size Subsize name.
 */
function the_placeholder_preview( $size = '' ) {
	$url  = get_placeholder_url_for_subsize( $size, false, false );
	$url .= substr_count( $url, '?' ) ? '&t=' . time() : '?t=' . time();
	?>
	<a href="<?php echo \esc_url( $url ); ?>" class="sirsc-placeholder" target="_blank"><img src="<?php echo \esc_url( $url ); ?>"></a>
	<?php
}

/**
 * Put the placeholder in the image blocks (also the ones inside a gallery), on the front side. The images of the blocks are rendered from the
 * saved content, hence the `image_downsize` filters do not run for them. With "force global" every image block that points to the uploads gets
 * the placeholder; with "only missing" only the ones whose file does not exist (anymore) on the server.
 *
 * @param  string $block_content The block rendered content.
 * @param  array  $block         The block.
 * @return string
 */
function image_block_placeholder( $block_content, $block = [] ) { // phpcs:ignore
	if ( is_admin_side() || empty( $block_content ) || ! is_string( $block_content ) ) {
		// Fail-fast, this is for the front side.
		return $block_content;
	}

	$force_global = ! empty( \SIRSC::$settings['placeholders']['force_global'] );
	$only_missing = ! empty( \SIRSC::$settings['placeholders']['only_missing'] );
	if ( ! $force_global && ! $only_missing ) {
		// Fail-fast, the placeholders are not enabled.
		return $block_content;
	}

	if ( ! preg_match( '/<img\s[^>]*?\bsrc=("|\')([^"\']+)\1/i', $block_content, $match ) ) {
		// Fail-fast, there is no image.
		return $block_content;
	}

	$src        = $match[2];
	$file_url   = html_entity_decode( $src, ENT_QUOTES, 'UTF-8' );
	$upload_dir = \wp_upload_dir();
	$base_url   = preg_replace( '#^https?:#i', '', $upload_dir['baseurl'] );
	$no_scheme  = preg_replace( '#^https?:#i', '', strtok( $file_url, '?#' ) );
	if ( 0 !== strpos( $no_scheme, $base_url . '/' ) ) {
		// Fail-fast, the image is not from the uploads folder (e.g. a placeholder already, or an external image).
		return $block_content;
	}

	$relative = rawurldecode( substr( $no_scheme, strlen( $base_url ) ) );
	if ( false !== strpos( $relative, '..' ) ) {
		// Fail-fast, not a path in the uploads folder.
		return $block_content;
	}

	$path = $upload_dir['basedir'] . $relative;
	if ( $only_missing && ! $force_global && file_exists( $path ) ) {
		// The file exists, nothing to replace.
		return $block_content;
	}
	if ( substr_count( strtolower( $path ), '.svg' ) && file_exists( $path ) ) {
		// An SVG that exists is served as it is.
		return $block_content;
	}

	// The size: the one that matches the dimensions in the file name, else the one of the block, else the full image.
	$subsize = 'full';
	if ( preg_match( '/-(\d+)x(\d+)\.[a-z0-9]+$/i', $path, $dims ) ) {
		$subsize = \SIRSC\Helper\maybe_match_size_name_by_width_height( $dims[1] . 'x' . $dims[2] );
		if ( 'full' === $subsize && ! empty( $block['attrs']['sizeSlug'] ) ) {
			$subsize = (string) $block['attrs']['sizeSlug'];
		}
	}

	$placeholder = get_placeholder_url_for_subsize( $subsize );
	if ( empty( $placeholder ) ) {
		return $block_content;
	}

	// The responsive attributes point to the missing files, they are removed with the source.
	$block_content = str_replace( 'src=' . $match[1] . $src . $match[1], 'src=' . $match[1] . \esc_url( $placeholder ) . $match[1], $block_content );
	return preg_replace( '/\s(srcset|sizes)=("[^"]*"|\'[^\']*\')/i', '', $block_content );
}

/**
 * Put the placeholders in the REST response of an image attachment (the media library, the featured image panel and the other editor
 * screens use the URLs from here): the sub-sizes whose file does not exist (anymore) get the placeholder of their size, so the editor
 * does not show broken images. Only for the "only missing" mode, "force global" is for the front side.
 *
 * @param  \WP_REST_Response $response The response.
 * @param  \WP_Post          $post     The attachment.
 * @return \WP_REST_Response
 */
function rest_attachment_placeholder( $response, $post = null ) { // phpcs:ignore
	$mode = placeholders_mode();
	if ( '' === $mode || ! $response instanceof \WP_REST_Response || empty( $post->ID ) ) {
		// Fail-fast.
		return $response;
	}

	$data = $response->get_data();
	if ( ! is_array( $data ) || empty( $data['media_details'] ) || 'image' !== ( $data['media_type'] ?? '' ) ) {
		return $response;
	}
	if ( substr_count( (string) ( $data['mime_type'] ?? '' ), 'svg' ) ) {
		return $response;
	}

	$upload_dir = \wp_upload_dir();
	$base_url   = preg_replace( '#^https?:#i', '', $upload_dir['baseurl'] );
	// The placeholder of an image (the existing ones as well, with "force global") or of a missing file ("only missing"). It carries the signed
	// original URL, so if the editor puts it in the content (selected image, upload), the original URL is restored when the post is saved.
	$swap = function ( $url, $name ) use ( $upload_dir, $base_url, $mode ) {
		$no_scheme = preg_replace( '#^https?:#i', '', strtok( (string) $url, '?#' ) );
		if ( 0 !== strpos( $no_scheme, $base_url . '/' ) ) {
			return '';
		}
		$relative = rawurldecode( substr( $no_scheme, strlen( $base_url ) ) );
		if ( false !== strpos( $relative, '..' ) || ( 'only_missing' === $mode && file_exists( $upload_dir['basedir'] . $relative ) ) ) {
			return '';
		}
		$placeholder = get_placeholder_url_for_subsize( $name );
		return ! empty( $placeholder ) ? $placeholder . '?sirsc-src=' . source_token( $url ) : '';
	};

	$changed = false;
	if ( ! empty( $data['media_details']['sizes'] ) && is_array( $data['media_details']['sizes'] ) ) {
		foreach ( $data['media_details']['sizes'] as $name => $info ) {
			$placeholder = ! empty( $info['source_url'] ) ? $swap( $info['source_url'], $name ) : '';
			if ( ! empty( $placeholder ) ) {
				$data['media_details']['sizes'][ $name ]['source_url'] = $placeholder;
				$changed = true;
			}
		}
	}

	// The sizes that the settings and rules allow for this image but that were not generated (not in the metadata) are missing as well: the blocks
	// (cover, image, featured image) ask the media record for the size they use, and the size selector lists only the sizes that the record has.
	$meta = \wp_get_attachment_metadata( $post->ID );
	if ( ! empty( $meta['file'] ) && ! empty( $meta['width'] ) && ! empty( $meta['height'] ) && ! empty( $data['source_url'] ) ) {
		\SIRSC::load_settings_for_post_id( (int) $post->ID );
		$full_url = (string) $data['source_url'];
		$ext      = pathinfo( $full_url, PATHINFO_EXTENSION );
		foreach ( \SIRSC::get_all_image_sizes_plugin( '', true ) as $name => $info ) {
			if ( ! empty( $data['media_details']['sizes'][ $name ] ) || ( empty( $info['width'] ) && empty( $info['height'] ) ) ) {
				continue;
			}
			$fits = ! empty( $info['crop'] )
				? $meta['width'] >= (int) $info['width'] && $meta['height'] >= (int) $info['height']
				: ( empty( $info['width'] ) || $meta['width'] >= (int) $info['width'] ) && ( ! empty( $info['width'] ) || $meta['height'] >= (int) $info['height'] );
			if ( ! $fits ) {
				continue;
			}

			$dims = ! empty( $info['crop'] )
				? [ (int) $info['width'], (int) $info['height'] ]
				: \wp_constrain_dimensions( (int) $meta['width'], (int) $meta['height'], (int) $info['width'], (int) $info['height'] );

			// The URL that the file would have, so the post keeps it if the placeholder gets in the content.
			$expected    = preg_replace( '/\.' . preg_quote( $ext, '/' ) . '$/', '-' . (int) $dims[0] . 'x' . (int) $dims[1] . '.' . $ext, $full_url );
			$placeholder = get_placeholder_url_for_subsize( $name );
			if ( empty( $placeholder ) ) {
				continue;
			}

			$data['media_details']['sizes'][ $name ] = [
				'file'       => \wp_basename( $expected ),
				'width'      => (int) $dims[0],
				'height'     => (int) $dims[1],
				'mime_type'  => 'image/svg+xml',
				'source_url' => $placeholder . '?sirsc-src=' . source_token( $expected ),
			];
			$changed                                 = true;
		}
	}

	if ( ! empty( $data['source_url'] ) ) {
		$placeholder = $swap( $data['source_url'], 'full' );
		if ( ! empty( $placeholder ) ) {
			$data['source_url'] = $placeholder;
			$changed            = true;
		}
	}

	if ( $changed ) {
		$response->set_data( $data );
	}

	return $response;
}

/**
 * The placeholders mode that applies in the editor REST responses: `force_global` (the placeholders of all the images), `only_missing` (the
 * placeholders of the images whose file does not exist) or an empty string (off).
 *
 * @return string
 */
function placeholders_mode() {
	if ( ! empty( \SIRSC::$settings['placeholders']['force_global'] ) ) {
		return 'force_global';
	}
	return ! empty( \SIRSC::$settings['placeholders']['only_missing'] ) ? 'only_missing' : '';
}

/**
 * Register the REST filter of the content for every post type that is in the REST API.
 */
function register_rest_post_placeholders() {
	foreach ( \get_post_types( [ 'show_in_rest' => true ], 'names' ) as $post_type ) {
		if ( 'attachment' !== $post_type ) {
			\add_filter( 'rest_prepare_' . $post_type, __NAMESPACE__ . '\\rest_post_placeholder', 30, 3 );
		}
	}
}

/**
 * Put the placeholders in the content that the editor loads, for the images whose file does not exist (anymore). The URL of the placeholder carries
 * the original URL (`?sirsc-src=`), so the post keeps the original URL when it is saved from the editor (see restore_missing_images_on_save()).
 * The "only missing" mode, for the editors that load the post content for editing (the visitors get the rendered content, see
 * image_block_placeholder()).
 *
 * @param  \WP_REST_Response $response The response.
 * @param  \WP_Post          $post     The post.
 * @param  \WP_REST_Request  $request  The request.
 * @return \WP_REST_Response
 */
function rest_post_placeholder( $response, $post = null, $request = null ) { // phpcs:ignore
	$mode = placeholders_mode();
	if ( '' === $mode || ! $response instanceof \WP_REST_Response || empty( $post->ID ) ) {
		// Fail-fast.
		return $response;
	}
	if ( ! \is_user_logged_in() || ! \current_user_can( 'edit_post', $post->ID ) ) {
		return $response;
	}

	$data = $response->get_data();
	if ( ! is_array( $data ) || empty( $data['content']['raw'] ) || ! is_string( $data['content']['raw'] ) ) {
		return $response;
	}

	$content = content_images_to_placeholders( $data['content']['raw'], $mode );
	if ( $content !== $data['content']['raw'] ) {
		$data['content']['raw'] = $content;
		$response->set_data( $data );
	}

	return $response;
}

/**
 * Replace the image URLs of the uploads folder from the content (the image sources, the block attributes, the styles, so the block markup and
 * attributes stay consistent in the editor) with the placeholder of their size: all of them with "force global", only the ones whose file does
 * not exist with "only missing".
 *
 * @param  string $content The content.
 * @param  string $mode    The mode (only_missing|force_global).
 * @return string
 */
function content_images_to_placeholders( $content, $mode = 'only_missing' ) {
	$upload_dir = \wp_upload_dir();
	$base_url   = preg_replace( '#^https?:#i', '', $upload_dir['baseurl'] );
	if ( false === strpos( $content, substr( $base_url, 2 ) ) ) {
		return $content;
	}

	return preg_replace_callback(
		'#(?:https?:)?' . preg_quote( $base_url, '#' ) . '/[^\s"\'<>()\\\\?\#]+\.(?:jpe?g|png|gif|webp|avif|bmp)#i',
		function ( $m ) use ( $upload_dir, $base_url, $mode ) {
			$no_scheme = preg_replace( '#^https?:#i', '', $m[0] );
			$relative  = rawurldecode( substr( $no_scheme, strlen( $base_url ) ) );
			$path      = $upload_dir['basedir'] . $relative;
			if ( false !== strpos( $relative, '..' ) || ( 'only_missing' === $mode && file_exists( $path ) ) ) {
				return $m[0];
			}

			$subsize = 'full';
			if ( preg_match( '/-(\d+)x(\d+)\.[a-z0-9]+$/i', $path, $dims ) ) {
				$subsize = \SIRSC\Helper\maybe_match_size_name_by_width_height( $dims[1] . 'x' . $dims[2] );
			}
			$placeholder = get_placeholder_url_for_subsize( $subsize );
			if ( empty( $placeholder ) ) {
				return $m[0];
			}

			return \esc_url( $placeholder ) . '?sirsc-src=' . source_token( $m[0] );
		},
		$content
	);
}

/**
 * Make the token that carries the original source of an image that got a placeholder in the editor: the URL-safe base64 of the URL, a dot, and a
 * signature of the URL made with the site salts, so only the tokens made by this site are restored when the post is saved.
 *
 * @param  string $source The original source.
 * @return string
 */
function source_token( $source ) {
	return rtrim( strtr( base64_encode( $source ), '+/', '-_' ), '=' ) . '.' . substr( \wp_hash( 'sirsc-src|' . $source, 'auth' ), 0, 20 ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- not an obfuscation, a reversible URL-safe token.
}

/**
 * Return the original source from a token made by source_token(), or an empty string if the token was not made by this site or the decoded
 * value is not a plain URL of the uploads folder.
 *
 * @param  string $token The token.
 * @return string
 */
function source_from_token( $token ) {
	$parts = explode( '.', (string) $token );
	if ( 2 !== count( $parts ) || '' === $parts[0] ) {
		return '';
	}

	$source = base64_decode( strtr( $parts[0], '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode
	if ( ! is_string( $source ) || '' === $source || ! hash_equals( substr( \wp_hash( 'sirsc-src|' . $source, 'auth' ), 0, 20 ), $parts[1] ) ) {
		return '';
	}

	// Defense in depth, whatever is signed, only a plain URL from the uploads folder goes back in the content (no quotes, tags, spaces or slashes that could close the attribute).
	if ( preg_match( '/[\s"\'<>`\\\\]/', $source ) ) {
		return '';
	}
	$upload_dir = \wp_upload_dir();
	$base_url   = preg_replace( '#^https?:#i', '', $upload_dir['baseurl'] );
	$no_scheme  = preg_replace( '#^https?:#i', '', $source );
	if ( 0 !== strpos( $no_scheme, $base_url . '/' ) || false !== strpos( $source, '..' ) ) {
		return '';
	}

	return $source;
}

/**
 * Restore the original sources of the images that the editor got with the placeholders (see content_images_to_placeholders()), before the
 * post is saved. Only the signed tokens made by this site are restored, and only with a plain URL of the uploads folder.
 *
 * @param  array $data The slashed post data.
 * @return array
 */
function restore_missing_images_on_save( $data ) {
	if ( empty( $data['post_content'] ) || false === strpos( $data['post_content'], 'sirsc-src=' ) ) {
		return $data;
	}

	$data['post_content'] = preg_replace_callback(
		'#[^"\'\s<>]*assets/placeholders/[A-Za-z0-9_x.-]+\.svg(?:\?|&\#0?38;|&amp;)sirsc-src=([A-Za-z0-9_-]+\.[a-f0-9]{20})#',
		function ( $m ) {
			$original = source_from_token( $m[1] );
			return '' !== $original ? $original : $m[0];
		},
		$data['post_content']
	);

	return $data;
}

/**
 * Remove from the `srcset` the candidates whose file does not exist (anymore), otherwise the browser can pick a missing file for an image that
 * exists (e.g. the featured image of a post). Only for the "only missing" mode.
 *
 * @param  array  $sources       The sources (width => [url, descriptor, value]).
 * @param  array  $size_array    The width and height of the image.
 * @param  string $image_src     The `src` of the image.
 * @param  array  $image_meta    The image metadata.
 * @param  int    $attachment_id The attachment ID.
 * @return array
 */
function srcset_without_missing_files( $sources, $size_array = [], $image_src = '', $image_meta = [], $attachment_id = 0 ) { // phpcs:ignore
	if ( empty( \SIRSC::$settings['placeholders']['only_missing'] ) || empty( $sources ) || ! is_array( $sources ) ) {
		return $sources;
	}

	$upload_dir = \wp_upload_dir();
	$base_url   = preg_replace( '#^https?:#i', '', $upload_dir['baseurl'] );
	foreach ( $sources as $width => $source ) {
		if ( empty( $source['url'] ) ) {
			continue;
		}
		$no_scheme = preg_replace( '#^https?:#i', '', strtok( (string) $source['url'], '?#' ) );
		if ( 0 !== strpos( $no_scheme, $base_url . '/' ) ) {
			continue;
		}
		$relative = rawurldecode( substr( $no_scheme, strlen( $base_url ) ) );
		if ( false === strpos( $relative, '..' ) && ! file_exists( $upload_dir['basedir'] . $relative ) ) {
			unset( $sources[ $width ] );
		}
	}

	return $sources;
}

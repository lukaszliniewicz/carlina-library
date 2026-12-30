<?php
/**
 * Current Library helpers and retained presentation/compatibility boundaries.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

if ( ! function_exists( 'free_library_product_name' ) ) {
	/**
	 * The name this installation shows for the product.
	 *
	 * A proper name, not translated copy: the default is a literal so the
	 * helper is safe before WordPress loads translations, and the filter lets
	 * one installation keep its own name without changing the identifiers
	 * behind it. Anything but a non-empty trimmed string keeps the default.
	 *
	 * @return string
	 */
	function free_library_product_name(): string {
		$default = 'Carlina Library';
		$name    = function_exists( 'apply_filters' ) ? apply_filters( 'free_library_product_name', $default ) : $default;
		if ( ! is_string( $name ) ) {
			return $default;
		}
		$name = trim( $name );
		return '' !== $name ? $name : $default;
	}
}

require_once __DIR__ . '/free-library-permissions.php';

require_once __DIR__ . '/free-library-encryption.php';

require_once __DIR__ . '/core/class-free-library-recommendations.php';

// Several narrow CLI regressions load this legacy helper file directly. Keep
// their bootstrap order equivalent to production without adding dependencies
// to the classifier itself.
if ( ! class_exists( 'Free_Library_Membership_Adapter' ) ) {
	require_once __DIR__ . '/core/class-free-library-membership-adapter.php';
}
if ( ! class_exists( 'Free_Library_Group_Adapter' ) ) {
	require_once __DIR__ . '/core/class-free-library-group-adapter.php';
}
if ( ! class_exists( 'Free_Library_LMS_Projection_Classifier' ) ) {
	require_once __DIR__ . '/core/class-free-library-lms-projection-classifier.php';
}
if ( ! class_exists( 'Free_Library_LMS_Adapter' ) ) {
	require_once __DIR__ . '/core/class-free-library-lms-adapter.php';
}
if ( ! class_exists( 'Free_Library_Policy_Service' ) ) {
	require_once __DIR__ . '/core/class-free-library-policy-service.php';
}
if ( ! class_exists( 'Free_Library_Version_Withdrawal' ) ) {
	require_once __DIR__ . '/core/class-free-library-version-withdrawal.php';
}

require_once __DIR__ . '/free-library-public-discovery.php';
require_once __DIR__ . '/free-library-public-fallback.php';

require_once __DIR__ . '/free-library-public-cache.php';

require_once __DIR__ . '/free-library-activity-presentation.php';

require_once __DIR__ . '/core/class-free-library-share-link-token.php';

if ( ! function_exists( 'free_library_clean_share_token' ) ) {
	/**
	 * A presented token as every check reads it. Cleaning comes before its shape is
	 * judged, because it may turn something else into a link token.
	 *
	 * @param mixed $value Presented value.
	 */
	function free_library_clean_share_token( $value ): string {
		return is_string( $value ) ? sanitize_text_field( wp_unslash( $value ) ) : '';
	}
}

if ( ! function_exists( 'free_library_request_has_link_token' ) ) {
	/**
	 * Whether this request brought a link token in its header.
	 *
	 * @param mixed $request A REST request; left out for the HTTP request itself.
	 */
	function free_library_request_has_link_token( $request = null ): bool {
		$value = $request instanceof WP_REST_Request
			? $request->get_header( Free_Library_Share_Link_Token::HEADER )
			: ( $_SERVER['HTTP_X_FREE_LIBRARY_SHARE_TOKEN'] ?? null ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized, WordPress.Security.ValidatedSanitizedInput.MissingUnslash -- Both happen in the next line.
		return Free_Library_Share_Link_Token::is_link( free_library_clean_share_token( $value ) );
	}
}

if ( ! function_exists( 'free_library_get_request_share_token' ) ) {
	/**
	 * Read a bearer token from a REST header, retaining query/body parameters
	 * only for backward compatibility with existing embeds and asset URLs.
	 *
	 * @param mixed  $request Raw request input.
	 * @param string $param Raw param input.
	 * @param string $header Raw header input.
	 * @return string
	 */
	function free_library_get_request_share_token( $request, $param = 'share_token', $header = 'X-Free-Library-Share-Token' ) {
		if ( ! $request instanceof WP_REST_Request ) {
			return '';
		}

		$value = free_library_clean_share_token( $request->get_header( $header ) );
		if ( Free_Library_Share_Link_Token::HEADER !== $header ) {
			$value = (string) free_library_without_link_token( $value );
		}
		return '' !== $value ? $value : (string) free_library_without_link_token( free_library_clean_share_token( $request->get_param( $param ) ) );
	}
}

add_action( 'add_option_free_library_catalogue_visibility', 'free_library_invalidate_public_cache' );
add_action( 'update_option_free_library_catalogue_visibility', 'free_library_invalidate_public_cache' );
add_action( 'delete_option_free_library_catalogue_visibility', 'free_library_invalidate_public_cache' );
add_action( 'add_option_free_library_access_visibility', 'free_library_invalidate_public_cache' );
add_action( 'update_option_free_library_access_visibility', 'free_library_invalidate_public_cache' );
add_action( 'delete_option_free_library_access_visibility', 'free_library_invalidate_public_cache' );
add_action( 'add_option_free_library_items_per_page', 'free_library_invalidate_public_cache' );
add_action( 'update_option_free_library_items_per_page', 'free_library_invalidate_public_cache' );
add_action( 'delete_option_free_library_items_per_page', 'free_library_invalidate_public_cache' );
add_action( 'add_option_free_library_page_id', 'free_library_invalidate_public_cache' );
add_action( 'update_option_free_library_page_id', 'free_library_invalidate_public_cache' );
add_action( 'delete_option_free_library_page_id', 'free_library_invalidate_public_cache' );
add_action( 'iarf_lms_course_revision_published', 'free_library_invalidate_lms_projection_cache', 10, 2 );
add_action( 'iarf_lms_course_unpublished', 'free_library_invalidate_lms_projection_cache', 10, 3 );

if ( ! function_exists( 'free_library_enqueue_mediaelement_assets' ) ) {
	/**
	 * Enqueue the WordPress MediaElement assets.
	 *
	 * @return void
	 */
	function free_library_enqueue_mediaelement_assets() {
		wp_enqueue_style( 'wp-mediaelement' );
		wp_enqueue_script( 'wp-mediaelement' );
	}
}

if ( ! function_exists( 'free_library_should_enqueue_mediaelement_assets' ) ) {
	/**
	 * Determine whether the current view needs MediaElement assets.
	 *
	 * @return bool
	 */
	function free_library_should_enqueue_mediaelement_assets() {
		if ( is_admin() ) {
			return false;
		}

		$should_enqueue = false;

		if ( get_query_var( FREE_LIBRARY_PREFIX . '_item_slug' ) ) {
			$should_enqueue = true;
		}

		if ( ! $should_enqueue && function_exists( 'bp_is_user' ) && bp_is_user() && function_exists( 'bp_current_component' ) ) {
			if ( 'library' === bp_current_component() ) {
				$should_enqueue = true;
			}
		}

		return (bool) apply_filters( 'free_library_should_enqueue_mediaelement_assets', $should_enqueue );
	}
}

if ( ! function_exists( 'free_library_should_enqueue_activity_assets' ) ) {
	/**
	 * Determine whether the current view needs activity assets.
	 *
	 * @return bool
	 */
	function free_library_should_enqueue_activity_assets() {
		if ( is_admin() ) {
			return false;
		}

		$should_enqueue = false;

		if (
			function_exists( 'bp_is_current_component' )
			&& bp_is_current_component( 'library' )
		) {
			$should_enqueue = true;
		}

		global $post;
		if ( ! $should_enqueue && $post instanceof WP_Post ) {
			foreach ( array( '[free-library-activity-card', '[free-library-comment-activity-card' ) as $marker ) {
				if ( false !== strpos( $post->post_content, $marker ) ) {
					$should_enqueue = true;
					break;
				}
			}
		}

		return (bool) apply_filters( 'free_library_should_enqueue_activity_assets', $should_enqueue );
	}
}


if ( ! function_exists( 'free_library_decode_input' ) ) {
	/**
	 * Recursively decodes HTML entities and unicode escape sequences from input data.
	 * Preserves HTML structural entities (&lt;, &gt;, &amp;) to avoid breaking rich text layout.
	 * Useful for handling programmatic inserts via API where data might not be fully decoded.
	 *
	 * @param mixed $data String or array of strings to decode.
	 * @return mixed Decoded data.
	 */
	function free_library_decode_input( $data ) {
		if ( is_array( $data ) ) {
			foreach ( $data as $key => $value ) {
				$data[ $key ] = free_library_decode_input( $value );
			}
			return $data;
		} elseif ( is_string( $data ) ) {
			// Decode literal unicode escape sequences (e.g., \u00e9 -> é).
			if ( strpos( $data, '\u' ) !== false ) {
				$data = preg_replace_callback(
					'/\\\\u([0-9a-fA-F]{4})/',
					function ( $match ) {
						$decoded = json_decode( '"' . $match[0] . '"' );
						return null !== $decoded ? $decoded : $match[0];
					},
					$data
				);
			}

			// Protect structural HTML entities.
			$data = str_replace(
				array( '&lt;', '&gt;', '&amp;', '&#60;', '&#62;', '&#38;' ),
				array( '__FL_LT__', '__FL_GT__', '__FL_AMP__', '__FL_LT__', '__FL_GT__', '__FL_AMP__' ),
				$data
			);

			// Decode all other HTML entities (e.g., &eacute; -> é, &#8211; -> –).
			$data = html_entity_decode( $data, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

			// Restore structural HTML entities.
			$data = str_replace(
				array( '__FL_LT__', '__FL_GT__', '__FL_AMP__' ),
				array( '&lt;', '&gt;', '&amp;' ),
				$data
			);

			return $data;
		}
		return $data;
	}
}

if ( ! function_exists( 'free_library_uploads_are_closed' ) ) {
	/**
	 * Whether the web server refuses this person the files of the uploads folder.
	 *
	 * Then a cover or a file needs an address of the Library's own, which asks
	 * who may see it.
	 */
	function free_library_uploads_are_closed(): bool {
		/**
		 * Filters whether the web server keeps the uploads folder from the person of this request.
		 *
		 * @param bool $closed False: whoever knows a file's address can fetch it, as WordPress does it.
		 */
		return (bool) apply_filters( 'free_library_uploads_closed', false );
	}
}

if ( ! function_exists( 'free_library_get_local_file_url' ) ) {
	/**
	 * Resolve a public local-file URL without exposing protected references.
	 *
	 * @param mixed $relative_path Raw relative path input.
	 * @return string
	 */
	function free_library_get_local_file_url( $relative_path ) {
		if ( empty( $relative_path ) || ! is_string( $relative_path ) ) {
			return '';
		}

		if ( class_exists( 'Free_Library_Local_Storage' ) && Free_Library_Local_Storage::is_protected_reference( $relative_path ) ) {
			return '';
		}

		$upload_dir    = wp_upload_dir( null, false );
		$relative_path = ltrim( str_replace( '\\', '/', $relative_path ), '/' );
		$segments      = array_filter( explode( '/', $relative_path ), static fn( string $segment ): bool => '' !== $segment );
		$encoded_path  = implode( '/', array_map( 'rawurlencode', $segments ) );

		return trailingslashit( $upload_dir['baseurl'] ) . $encoded_path;
	}
}

if ( ! function_exists( 'free_library_get_local_file_path' ) ) {
	/**
	 * Resolve a local file through the current storage and containment guards.
	 *
	 * @param mixed $relative_path Raw relative path input.
	 * @return string
	 */
	function free_library_get_local_file_path( $relative_path ) {
		if ( empty( $relative_path ) || ! is_string( $relative_path ) ) {
			return '';
		}

		if ( class_exists( 'Free_Library_Local_Storage' ) && Free_Library_Local_Storage::is_protected_reference( $relative_path ) ) {
			return ( new Free_Library_Local_Storage() )->get_path( $relative_path );
		}

		$relative_path = ltrim( str_replace( '\\', '/', $relative_path ), '/' );
		if ( '' === $relative_path || preg_match( '#(^|/)\.\.(?:/|$)#', $relative_path ) ) {
			return '';
		}

		$upload_dir     = wp_upload_dir();
		$base_dir       = wp_normalize_path( $upload_dir['basedir'] );
		$candidate      = wp_normalize_path( trailingslashit( $base_dir ) . $relative_path );
		$real_base      = realpath( $base_dir );
		$real_candidate = realpath( $candidate );

		if ( ! $real_base || ! $real_candidate ) {
			return '';
		}

		$real_base      = trailingslashit( wp_normalize_path( $real_base ) );
		$real_candidate = wp_normalize_path( $real_candidate );

		if ( strpos( $real_candidate, $real_base ) !== 0 ) {
			return '';
		}

		return $real_candidate;
	}
}

if ( ! function_exists( 'free_library_get_item_cover_url' ) ) {
	/**
	 * Resolve a current cover URL through its existing delivery authority.
	 *
	 * @param mixed $item Raw item input.
	 * @param mixed $profile Raw profile input.
	 * @param mixed $share_token Raw share token input.
	 * @return string
	 */
	function free_library_get_item_cover_url( $item, $profile = 'thumbnail', $share_token = '' ) {
		$item = is_array( $item ) ? (object) $item : $item;
		if ( ! $item || empty( $item->id ) ) {
			return '';
		}

		$reference = 'og' === $profile ? ( $item->og_image_path ?? '' ) : ( $item->thumbnail_path ?? '' );
		if ( '' === $reference ) {
			return '';
		}
		$is_protected = class_exists( 'Free_Library_Local_Storage' ) && Free_Library_Local_Storage::is_protected_reference( $reference );
		$delegated    = class_exists( 'Free_Library_OAuth_Context' ) && null !== Free_Library_OAuth_Context::current();
		$is_plain     = 'private' !== ( $item->visibility ?? 'public' ) && ! $is_protected && ! $delegated;
		if ( $is_plain && ! free_library_uploads_are_closed() ) {
			return free_library_get_local_file_url( $reference );
		}

		$url           = rest_url( sprintf( 'free-library/v1/media/items/%d/cover/%s', (int) $item->id, 'og' === $profile ? 'og' : 'thumbnail' ) );
		$metadata_view = Free_Library_Policy_Service::decide_item_metadata_view( $item, $share_token );
		if ( empty( $metadata_view['allowed'] ) ) {
			return '';
		}
		if ( ! class_exists( 'Free_Library_Media_Capability' ) ) {
			return '';
		}
		$capability = Free_Library_Media_Capability::issue(
			$item,
			'cover',
			'cover',
			'og' === $profile ? 'og' : 'thumbnail',
			// Behind a link, or instead of a plain address that never ends, it has to outlast an open page.
			$is_plain || ! empty( $share_token ) ? Free_Library_Media_Capability::COVER_TTL : 0,
			null,
			$share_token
		);
		return $capability ? add_query_arg( 'media_cap', $capability, $url ) : '';
	}
}

if ( ! function_exists( 'free_library_get_local_image_dimensions' ) ) {
	/**
	 * Read dimensions from an admitted local image.
	 *
	 * @param mixed $relative_path Raw relative path input.
	 * @return array<string,int>
	 */
	function free_library_get_local_image_dimensions( $relative_path ) {
		$file_path = free_library_get_local_file_path( $relative_path );
		if ( '' === $file_path ) {
			return array();
		}

		$image_size = @getimagesize( $file_path );
		if ( ! is_array( $image_size ) || empty( $image_size[0] ) || empty( $image_size[1] ) ) {
			return array();
		}

		return array(
			'width'  => (int) $image_size[0],
			'height' => (int) $image_size[1],
		);
	}
}

if ( ! function_exists( 'free_library_get_thumbnail_image_data' ) ) {
	/**
	 * Build canonical thumbnail metadata for a current item object.
	 *
	 * @param mixed $item Raw item input.
	 * @param mixed $size Raw size input.
	 * @param mixed $sizes Raw sizes input.
	 * @return array{src:mixed,width?:int,height?:int,sizes?:mixed}|null
	 */
	function free_library_get_thumbnail_image_data( $item, $size = 'medium', $sizes = '' ) {
		if ( empty( $item ) || ! is_object( $item ) ) {
			return null;
		}

		$image = array();

		if ( ! empty( $item->thumbnail_path ) ) {
			$src = free_library_get_item_cover_url( $item, 'thumbnail' );
			if ( '' !== $src ) {
				$image['src'] = $src;
				$dimensions   = free_library_get_local_image_dimensions( $item->thumbnail_path );
				if ( ! empty( $dimensions['width'] ) && ! empty( $dimensions['height'] ) ) {
					$image['width']  = $dimensions['width'];
					$image['height'] = $dimensions['height'];
				}
			}
		}

		if ( empty( $image['src'] ) ) {
			return null;
		}

		if ( '' !== $sizes ) {
			$image['sizes'] = $sizes;
		}

		return $image;
	}
}

/**
 * Generate JPG covers from a PDF file for preview selection.
 *
 * Prefer the verified optional Poppler backend and retain Imagick fallback.
 *
 * @param string $pdf_path       Full path to the PDF file.
 * @param string $file_name_base Base name for the generated JPG files.
 * @param int    $max_pages      Maximum number of pages to generate.
 * @return array<int,array{id:string,url:mixed,path:string}>|WP_Error Array of associative arrays (id, url, path) on success.
 */
function free_library_generate_pdf_covers( $pdf_path, $file_name_base, $max_pages = 3 ) {
	if ( function_exists( 'set_time_limit' ) ) {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Preserve the best-effort PHP budget; native Poppler attempts have separate supervision.
		@set_time_limit( 300 );
	}
	$max_pages = max( 1, min( 3, (int) $max_pages ) );

	require_once __DIR__ . '/services/class-free-library-poppler-pdf-renderer.php';
	$poppler_renderer = Free_Library_Poppler_PDF_Renderer::prepare( $pdf_path, $max_pages );
	$has_imagick      = class_exists( 'Imagick' );
	if ( null === $poppler_renderer && ! $has_imagick ) {
		return new WP_Error( 'imagick_missing', __( 'PDF cover generation requires Imagick or a usable Poppler installation on the server.', 'free-library' ) );
	}
	if ( ! file_exists( $pdf_path ) ) {
		return new WP_Error( 'file_not_found', __( 'The PDF file could not be found.', 'free-library' ) );
	}

	$generated_images = array();
	$owner_prefix     = 'u' . max( 0, (int) get_current_user_id() ) . '-' . wp_generate_password( 12, false, false ) . '-';
	$file_name_base   = $owner_prefix . sanitize_file_name( $file_name_base );

	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-local-storage.php';
	$local_storage = new Free_Library_Local_Storage();
	$temp_rel_dir  = $local_storage->get_temp_dir();
	$sys_temp_path = '';

	try {
		if ( $has_imagick ) {
			// Imagick cache limits are bytes, not MiB. They also cover fallback.
			if ( defined( 'Imagick::RESOURCETYPE_MEMORY' ) ) {
				Imagick::setResourceLimit( Imagick::RESOURCETYPE_MEMORY, 256 * 1024 * 1024 );
			}
			if ( defined( 'Imagick::RESOURCETYPE_MAP' ) ) {
				Imagick::setResourceLimit( Imagick::RESOURCETYPE_MAP, 512 * 1024 * 1024 );
			}
			if ( defined( 'Imagick::RESOURCETYPE_DISK' ) ) {
				Imagick::setResourceLimit( Imagick::RESOURCETYPE_DISK, 1024 * 1024 * 1024 );
			}
			if ( defined( 'Imagick::RESOURCETYPE_THREAD' ) ) {
				Imagick::setResourceLimit( Imagick::RESOURCETYPE_THREAD, 2 );
			}
			if ( defined( 'Imagick::RESOURCETYPE_TIME' ) ) {
				Imagick::setResourceLimit( Imagick::RESOURCETYPE_TIME, 60 );
			}
		}
		$page_limit = null !== $poppler_renderer ? min( $max_pages, $poppler_renderer->page_count() ) : $max_pages;
		for ( $i = 0; $i < $page_limit; $i++ ) {
			$jpeg          = null !== $poppler_renderer ? $poppler_renderer->render_page( $i + 1 ) : null;
			$jpg_filename  = wp_unique_filename( sys_get_temp_dir(), sanitize_file_name( $file_name_base . '-page-' . ( $i + 1 ) . '.jpg' ) );
			$sys_temp_path = trailingslashit( sys_get_temp_dir() ) . $jpg_filename;
			if ( null === $jpeg ) {
				// A failed native attempt falls back once; later pages stay on Imagick.
				$poppler_renderer = null;
				if ( ! $has_imagick ) {
					break;
				}
				$imagick = new Imagick();
				$imagick->setResolution( 300, 300 );
				try {
					$imagick->readImage( $pdf_path . '[' . $i . ']' );
				} catch ( Throwable ) {
					// Preserve the existing partial-preview/end-of-pages decision.
					$imagick->clear();
					$imagick->destroy();
					break;
				}
				if ( Imagick::COLORSPACE_CMYK === $imagick->getImageColorspace() ) {
					$imagick->transformImageColorspace( Imagick::COLORSPACE_SRGB );
				} else {
					$imagick->setColorspace( Imagick::COLORSPACE_SRGB );
				}
				$imagick->setImageBackgroundColor( 'white' );
				$imagick->setImageAlphaChannel( Imagick::ALPHACHANNEL_REMOVE );
				$imagick = $imagick->mergeImageLayers( Imagick::LAYERMETHOD_FLATTEN );
				$imagick->thumbnailImage( 600, 0 );
				$imagick->setImageFormat( 'jpg' );
				$imagick->setImageCompression( Imagick::COMPRESSION_JPEG );
				$imagick->setImageCompressionQuality( 85 );
				$write_ok = $imagick->writeImage( $sys_temp_path );
				$imagick->clear();
				$imagick->destroy();
			} else {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.NoSilencedErrors.Discouraged -- Write only the owned system JPEG, verify the exact byte count and withhold native path diagnostics.
				$written  = @file_put_contents( $sys_temp_path, $jpeg );
				$write_ok = strlen( $jpeg ) === $written;
				unset( $jpeg );
			}
			if ( ! $write_ok ) {
				// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Retain the finite existing failure diagnostic without source paths or native output.
				error_log( 'Free Library: Could not write temporary JPG file for page ' . ( $i + 1 ) );
				if ( is_file( $sys_temp_path ) ) {
					// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Delete only this known system JPEG; WordPress deletion filters must not redirect cleanup.
					@unlink( $sys_temp_path );
				}
				$sys_temp_path = '';
				continue;
			}

			$saved_rel_path = $local_storage->upload_file(
				array(
					'name'     => $jpg_filename,
					'tmp_name' => $sys_temp_path,
					'type'     => 'image/jpeg',
				),
				$temp_rel_dir,
				$jpg_filename
			);
			if ( is_file( $sys_temp_path ) ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Preserve exact owned-path cleanup after upload without filter redirection.
				@unlink( $sys_temp_path );
			}
			$sys_temp_path = '';
			if ( is_wp_error( $saved_rel_path ) ) {
				continue;
			}
			$generated_images[] = array(
				'id'   => $saved_rel_path,
				'path' => $saved_rel_path,
				'url'  => $local_storage->get_url( $saved_rel_path ),
			);
		}
		if ( empty( $generated_images ) ) {
			return new WP_Error( 'generation_failed', __( 'Could not generate any preview images.', 'free-library' ) );
		}
		return $generated_images;
	} catch ( Throwable ) {
		if ( is_file( $sys_temp_path ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink -- Preserve exact owned-path compensation without exposing path diagnostics.
			@unlink( $sys_temp_path );
		}
		foreach ( $generated_images as $image ) {
			$local_storage->delete_file( $image['path'] );
		}
		return new WP_Error( 'imagick_error', __( 'Could not generate PDF preview images.', 'free-library' ) );
	}
}

if ( ! function_exists( 'free_library_current_user_owns_temp_preview' ) ) {
	/**
	 * Verify that a generated temp preview belongs to this user.
	 *
	 * @param mixed $relative_path Raw relative path input.
	 * @return bool
	 */
	function free_library_current_user_owns_temp_preview( $relative_path ) {
		if ( free_library_is_editor_or_admin() ) {
			return true;
		}

		$user_id = (int) get_current_user_id();
		if ( $user_id <= 0 ) {
			return false;
		}
		$relative_path = str_replace( '\\', '/', (string) $relative_path );
		if ( ! preg_match( '#^(?:free-library/)?temp/([^/]+)$#', $relative_path, $matches ) ) {
			return false;
		}

		return 1 === preg_match(
			'/^u' . preg_quote( (string) $user_id, '/' ) . '-[A-Za-z0-9]{12}-/',
			(string) $matches[1]
		);
	}
}

/**
 * Parse human-readable date strings into SQL Datetime.
 *
 * Retain the historical PHP default timezone for these derived SQL values.
 * Canonical display text and stored timestamps are not rewritten here.
 *
 * @param mixed $str Raw str input.
 * @return string|null
 */
function free_library_parse_date_for_sql( $str ) {
	if ( empty( $str ) ) {
		return null;
	}

	$str = trim( $str );

	// ISO Format YYYY-MM-DD.
	if ( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $str ) ) {
		return $str . ' 00:00:00';
	}

	// Year Only YYYY -> Jan 1st.
	if ( preg_match( '/^\d{4}$/', $str ) ) {
		return $str . '-01-01 00:00:00';
	}

	// Seasonal Text.
	$lower = strtolower( $str );
	$year  = preg_replace( '/\D/', '', $str ); // Extract year digits.
	if ( strlen( $year ) !== 4 ) {
		// Fallback current year if parse fails.
		$year = ( new DateTimeImmutable() )->format( 'Y' );
	}

	if ( strpos( $lower, 'spring' ) !== false ) {
		return "$year-03-20 00:00:00";
	}
	if ( strpos( $lower, 'summer' ) !== false ) {
		return "$year-06-21 00:00:00";
	}
	if ( strpos( $lower, 'fall' ) !== false || strpos( $lower, 'autumn' ) !== false ) {
		return "$year-09-22 00:00:00";
	}
	if ( strpos( $lower, 'winter' ) !== false ) {
		return "$year-12-21 00:00:00";
	}

	// PHP strtotime fallback (covers "May 2024", "12/01/2023", etc.).
	$ts = strtotime( $str );
	return $ts ? ( new DateTimeImmutable() )->setTimestamp( $ts )->format( 'Y-m-d H:i:s' ) : null;
}

require_once __DIR__ . '/free-library-language-registry.php';

/**
 * Forget request-local schema readiness and column probes.
 *
 * Migration apply paths and schema-changing tests call this after changing the
 * database shape so one request does not reuse an earlier observation.
 *
 * @return void
 */
function free_library_schema_readiness_memo_reset() {
	$readiness = &free_library_request_memo_bucket( 'localization_readiness' );
	$readiness = array();
	$columns   = &free_library_request_memo_bucket( 'schema_columns' );
	$columns   = array();
}

/**
 * Check one schema column through a request-local memo.
 *
 * @param string $table  Canonical table name.
 * @param string $column Column name.
 * @return bool Whether the column exists.
 */
function free_library_schema_column_exists( $table, $column ) {
	global $wpdb;
	if ( ! is_object( $wpdb ) || ! isset( $wpdb->prefix ) || ! is_string( $wpdb->prefix ) || '' === $table || '' === $column ) {
		return false;
	}
	$memo = &free_library_request_memo_bucket( 'schema_columns' );
	if ( ! array_key_exists( 'driver', $memo ) || $memo['driver'] !== $wpdb || ( $memo['prefix'] ?? null ) !== $wpdb->prefix ) {
		$memo = array(
			'driver'  => $wpdb,
			'prefix'  => $wpdb->prefix,
			'columns' => array(),
		);
	}
	$key = $table . "\0" . $column;
	if ( ! array_key_exists( $key, $memo['columns'] ) ) {
		$memo['columns'][ $key ] = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, $column ) );
	}
	return (bool) $memo['columns'][ $key ];
}

/**
 * Probe the localization schema once per request for the current driver.
 *
 * @return bool
 */
function free_library_localization_schema_ready_probe() {
	global $wpdb;
	$memo = &free_library_request_memo_bucket( 'localization_readiness' );
	if ( array_key_exists( 'driver', $memo ) && $memo['driver'] === $wpdb && ( $memo['prefix'] ?? null ) === ( $wpdb->prefix ?? null ) && array_key_exists( 'ready', $memo ) ) {
		return (bool) $memo['ready'];
	}
	$localizations         = $wpdb->prefix . 'free_library_item_localizations';
	$localization_versions = $wpdb->prefix . 'free_library_item_localization_versions';
	$localization_suggestions = $wpdb->prefix . 'free_library_item_localization_suggestions';
	$items                 = $wpdb->prefix . 'free_library_items';
	$projection_revisions  = $wpdb->prefix . 'free_library_lms_projection_revisions';
	$versions              = $wpdb->prefix . 'free_library_item_versions';
	$ready                 = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $localizations ) ) ) === $localizations
		&& $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $projection_revisions ) ) ) === $projection_revisions
		&& (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $versions, 'readiness_status' ) )
		&& $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $localization_versions ) ) ) === $localization_versions
		&& (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $localizations, 'working_written_as' ) )
		&& (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $localizations, 'working_unit_hashes' ) )
		&& (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $localizations, 'published_mode' ) )
		&& (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $localizations, 'published_unit_hashes' ) )
		&& (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $localizations, 'published_version_id' ) )
		&& (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $items, 'localization_source_hash' ) )
		&& (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $localizations, 'handed_in' ) )
		&& (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $localizations, 'returned' ) )
		&& (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $localizations, 'language_state' ) )
		&& $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $localization_suggestions ) ) ) === $localization_suggestions;
	$memo['driver'] = $wpdb;
	$memo['prefix'] = $wpdb->prefix ?? null;
	$memo['ready']  = (bool) $ready;
	return (bool) $ready;
}

/**
 * Controlled 1.7 rollout gates used by REST, MCP and public resolvers.
 *
 * @return bool
 */
function free_library_localization_migration_ready() {
	if ( 'yes' === get_option( 'free_library_localization_migration_pending', 'no' ) ) {
		return false;
	}
	if ( version_compare( (string) get_option( 'free_library_version', '0.0.0' ), '1.7.0', '<' ) ) {
		return false;
	}
	return free_library_localization_schema_ready_probe();
}

/**
 * Read the current localization option before probing enabled-feature readiness.
 *
 * @return bool
 */
function free_library_localization_feature_enabled() {
	return (bool) get_option( 'free_library_localization_enabled', false ) && free_library_localization_migration_ready();
}

/**
 * Read the passive metadata translation-run opt-in.
 *
 * The option is intentionally absent by default; an absent value is false and
 * writes no state on ordinary reads.
 *
 * @return bool Whether passive translation runs are enabled.
 */
function free_library_translation_runs_feature_enabled() {
	return (bool) get_option( 'free_library_translation_runs_enabled', false );
}

/**
 * Read the current variant-player option before probing enabled-feature readiness.
 *
 * @return bool
 */
function free_library_variant_player_feature_enabled() {
	return (bool) get_option( 'free_library_variant_player_enabled', false ) && free_library_localization_migration_ready();
}

/**
 * How the reader shows a stored format: by pages like a PDF, or as flowing text like an EPUB.
 *
 * A Kindle book becomes an EPUB in the browser, and a DjVu is drawn page by page (ADR-0231). So
 * places in them, notes and contents have the form that they have in the two formats.
 *
 * @return array<string,string> Stored format => 'pdf' or 'epub'.
 */
function free_library_reader_formats(): array {
	return array(
		'pdf'  => 'pdf',
		'epub' => 'epub',
		'mobi' => 'epub',
		'azw3' => 'epub',
		'djvu' => 'pdf',
	);
}

/**
 * The stored format of a version that the reader can open.
 *
 * The declared file type wins over the filename; a conflicting or absent
 * declaration falls back to the extension, matching the reader.
 *
 * @param mixed $version Raw version row; an object or array carrying file_type and original_filename.
 * @return string A key of free_library_reader_formats(), or an empty string when unsupported.
 */
function free_library_reader_stored_format_for_version( $version ): string {
	if ( ! is_object( $version ) && ! is_array( $version ) ) {
		return '';
	}

	$file_type = is_array( $version ) ? (string) ( $version['file_type'] ?? '' ) : (string) ( $version->file_type ?? '' );
	$filename  = is_array( $version ) ? (string) ( $version['original_filename'] ?? '' ) : (string) ( $version->original_filename ?? '' );

	$file_type  = strtolower( trim( $file_type ) );
	$extension  = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
	$candidates = array_filter( array( $file_type, $extension ) );

	$media_types = array(
		'application/pdf'                    => 'pdf',
		'application/epub+zip'               => 'epub',
		'application/x-epub+zip'             => 'epub',
		'application/x-mobipocket-ebook'     => 'mobi',
		'application/vnd.amazon.mobi8-ebook' => 'azw3',
		'application/x-mobi8-ebook'          => 'azw3',
		'image/vnd.djvu'                     => 'djvu',
		'image/x-djvu'                       => 'djvu',
	);
	foreach ( $candidates as $candidate ) {
		$format = $media_types[ $candidate ] ?? $candidate;
		if ( isset( free_library_reader_formats()[ $format ] ) ) {
			return $format;
		}
	}

	return '';
}

/**
 * How the reader shows a version, see free_library_reader_formats().
 *
 * @param mixed $version Raw version row; an object or array carrying file_type and original_filename.
 * @return string 'pdf', 'epub', or an empty string when unsupported.
 */
function free_library_reader_format_for_version( $version ): string {
	return free_library_reader_formats()[ free_library_reader_stored_format_for_version( $version ) ] ?? '';
}

/**
 * The format of a version whose contents the server can read: the file itself must be a PDF or an EPUB.
 *
 * @param mixed $version Raw version row; an object or array carrying file_type and original_filename.
 * @return string 'pdf', 'epub', or an empty string.
 */
function free_library_contents_format_for_version( $version ): string {
	$format = free_library_reader_stored_format_for_version( $version );
	return in_array( $format, array( 'pdf', 'epub' ), true ) ? $format : '';
}

/**
 * Which recording a version is that the Library's own player can open.
 *
 * As for the text formats, the declared type wins over the file name. An
 * encrypted file answers no ranges, a link and a YouTube video are not ours to
 * stream: none of them is one. Whether it plays is the browser's to say.
 *
 * @param mixed $version Raw version row; an object or array carrying file_type, original_filename, source_type and is_encrypted.
 * @return string 'mp3', 'm4a', 'm4b', 'ogg', 'oga', 'opus', 'wav', 'flac', or an empty string.
 */
function free_library_audio_format_for_version( $version ): string {
	if ( ! is_object( $version ) && ! is_array( $version ) ) {
		return '';
	}
	$version = (array) $version;
	if ( ! empty( $version['is_encrypted'] ) || ! in_array( (string) ( $version['source_type'] ?? '' ), array( 'local_file', 'media_library_id', 'google_drive', 'source_object' ), true ) ) {
		return '';
	}
	$types     = array(
		'audio/mpeg'  => 'mp3',
		'audio/mp3'   => 'mp3',
		'audio/mp4'   => 'm4a',
		'audio/x-m4a' => 'm4a',
		'audio/m4b'   => 'm4b',
		'audio/x-m4b' => 'm4b',
		'audio/ogg'   => 'ogg',
		'audio/opus'  => 'opus',
		'audio/wav'   => 'wav',
		'audio/x-wav' => 'wav',
		'audio/flac'  => 'flac',
	);
	$formats   = array( 'mp3', 'm4a', 'm4b', 'ogg', 'oga', 'opus', 'wav', 'flac' );
	$declared  = strtolower( trim( (string) ( $version['file_type'] ?? '' ) ) );
	$declared  = $types[ $declared ] ?? $declared;
	$extension = strtolower( pathinfo( (string) ( $version['original_filename'] ?? '' ), PATHINFO_EXTENSION ) );
	// WordPress calls an audiobook an ordinary MP3 or M4A file: its name knows better.
	if ( in_array( $declared, $formats, true ) && 'm4b' === $extension ) {
		return 'm4b';
	}
	if ( in_array( $declared, $formats, true ) ) {
		return $declared;
	}
	return in_array( $declared, array( '', 'audio' ), true ) && in_array( $extension, $formats, true ) ? $extension : '';
}

/**
 * Schedule subtitle synchronization through the available scheduler.
 *
 * @param mixed $item_id Raw item id input.
 * @param mixed $retry_count Raw retry count input.
 * @param mixed $delay Raw delay input.
 * @return mixed
 */
function free_library_schedule_subtitle_sync( $item_id, $retry_count = 0, $delay = 5 ) {
	$args      = array( (int) $item_id, (int) $retry_count );
	$timestamp = time() + max( 0, (int) $delay );
	if ( function_exists( 'as_schedule_single_action' ) ) {
		return as_schedule_single_action( $timestamp, 'free_library_sync_youtube_subtitles_action', $args, 'free-library', true );
	}
	return wp_schedule_single_event( $timestamp, 'free_library_sync_youtube_subtitles_action', $args );
}

/**
 * Read the current WordPress image editor MIME support.
 *
 * @param mixed $mime_type Raw mime type input.
 * @return bool
 */
function free_library_image_editor_supports_mime( $mime_type ) {
	if ( ! function_exists( 'wp_image_editor_supports' ) ) {
		require_once ABSPATH . 'wp-includes/media.php';
	}

	return (bool) wp_image_editor_supports( array( 'mime_type' => $mime_type ) );
}

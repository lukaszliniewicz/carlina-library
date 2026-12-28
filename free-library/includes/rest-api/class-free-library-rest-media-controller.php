<?php
/**
 * Free Library cover delivery REST boundary.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Deliver authorized canonical covers with scoped conditional caching. */
class Free_Library_REST_Media_Controller {
	/**
	 * Current Library REST namespace.
	 *
	 * @var string
	 */
	protected $namespace;

	/** Initialize the current REST namespace. */
	public function __construct() {
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Register the existing cover route and profiles.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/media/items/(?P<id>[\d]+)/cover/(?P<profile>thumbnail|og)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'serve_item_cover' ),
					'permission_callback' => '__return_true',
				),
			)
		);
	}

	/**
	 * Observe a signed native size, including malformed custom-stream stat results.
	 *
	 * @param string $path Cover file path.
	 * @return int|false Native signed size or read failure.
	 * @phpstan-impure
	 */
	private static function native_cover_length( $path ): int|false {
		return @filesize( $path );
	}

	/**
	 * Build the cache and conditional-delivery decision for an already-authorized cover file.
	 *
	 * @param string      $path Absolute readable cover path.
	 * @param bool        $public_cache Whether this request is an anonymous stable public route.
	 * @param string|null $if_none_match Conditional request header, or null when absent.
	 * @return array{status:200|304,length:int,etag:string,headers:array<string,string>}|WP_Error Constructed delivery decision or native file failure.
	 */
	public static function build_cover_response( $path, $public_cache, $if_none_match = '' ) {
		$length = self::native_cover_length( $path );
		if ( false === $length || $length < 0 ) {
			return new WP_Error( 'cover_not_found', __( 'Cover not found.', 'free-library' ), array( 'status' => 404 ) );
		}

		$headers = array(
			'Content-Length' => (string) $length,
			'Cache-Control'  => $public_cache ? 'public, max-age=0, must-revalidate' : 'private, no-store, max-age=0',
		);
		$etag    = '';
		$status  = 200;

		if ( $public_cache ) {
			$hash = @hash_file( 'sha256', $path );
			if ( ! is_string( $hash ) || ! preg_match( '/^[a-f0-9]{64}$/', $hash ) ) {
				return new WP_Error( 'cover_not_found', __( 'Cover not found.', 'free-library' ), array( 'status' => 404 ) );
			}

			$etag            = '"' . $hash . '"';
			$headers['ETag'] = $etag;
			if ( self::if_none_match_matches( $if_none_match, $etag ) ) {
				$status = 304;
				unset( $headers['Content-Length'] );
			}
		}

		return array(
			'status'  => $status,
			'length'  => (int) $length,
			'etag'    => $etag,
			'headers' => $headers,
		);
	}

	/**
	 * Match conditional request candidates against the constructed entity tag.
	 *
	 * @param string|null $header Conditional header, or null when absent.
	 * @param string      $etag Constructed entity tag.
	 * @return bool Whether any candidate matches.
	 */
	private static function if_none_match_matches( $header, $etag ) {
		foreach ( explode( ',', (string) $header ) as $candidate ) {
			$candidate = trim( $candidate );
			if ( '' === $candidate ) {
				continue;
			}
			if ( '*' === $candidate ) {
				return true;
			}
			if ( 0 === stripos( $candidate, 'W/' ) ) {
				$candidate = trim( substr( $candidate, 2 ) );
			}
			if ( hash_equals( (string) $etag, $candidate ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Serve an authorized cover or return a finite pre-delivery refusal.
	 *
	 * @param WP_REST_Request $request Current WordPress REST request.
	 * @return WP_Error Error before binary delivery; successful responses terminate.
	 */
	public function serve_item_cover( $request ) {
		global $wpdb;
		$items_table = Free_Library_Database::instance()->get_table_name( 'items' );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database and the item ID is prepared.
		$item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE id = %d", (int) $request['id'] ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'db_error', __( 'The cover item could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( ! $item ) {
			return new WP_Error( 'cover_not_found', __( 'Cover not found.', 'free-library' ), array( 'status' => 404 ) );
		}

		$media_capability     = trim( (string) $request->get_param( 'media_cap' ) );
		$capability_authority = class_exists( 'Free_Library_Media_Capability' )
			? Free_Library_Media_Capability::verify_authority( $media_capability, $item, 'cover', 'cover', (string) $request['profile'] ) : null;
		$has_capability       = null !== $capability_authority;
		if ( ! $has_capability && class_exists( 'Free_Library_Media_Capability' ) && Free_Library_Media_Capability::requires_delegation( $media_capability ) ) {
			return new WP_Error( 'cover_not_found', __( 'Cover not found.', 'free-library' ), array( 'status' => 404 ) );
		}
		$delegated_actor                = ! empty( $capability_authority['oauth'] ) ? $capability_authority['actor_id'] : null;
		$projection                     = Free_Library_LMS_Projection_Classifier::classify( $item );
		$requires_current_lms_authority = in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true );
		if ( 'publish' !== (string) $item->status && ! free_library_user_can_edit_item( $item ) && ! $has_capability ) {
			return new WP_Error( 'cover_not_found', __( 'Cover not found.', 'free-library' ), array( 'status' => 404 ) );
		}

		$share_token = free_library_get_request_share_token( $request );
		if ( ! $has_capability || $requires_current_lms_authority ) {
			$metadata_view_decision = Free_Library_Policy_Service::decide_item_metadata_view( $item, $share_token, $delegated_actor );
			if ( empty( $metadata_view_decision['allowed'] ) ) {
				if ( ( $requires_current_lms_authority && ! free_library_is_editor_or_admin() ) || Free_Library_Policy_Service::conceals_item( $item, (int) $delegated_actor ) ) {
					return new WP_Error( 'cover_not_found', __( 'Cover not found.', 'free-library' ), array( 'status' => 404 ) );
				}
				return new WP_Error( 'rest_forbidden', __( 'You do not have permission to view this cover.', 'free-library' ), array( 'status' => 403 ) );
			}
		}

		$reference = 'og' === $request['profile'] ? $item->og_image_path : $item->thumbnail_path;
		if ( empty( $reference ) ) {
			return new WP_Error( 'cover_not_found', __( 'Cover not found.', 'free-library' ), array( 'status' => 404 ) );
		}
		$storage = new Free_Library_Local_Storage( false );
		$path    = $storage->get_path( $reference );
		if ( ! $path || ! is_readable( $path ) ) {
			return new WP_Error( 'cover_not_found', __( 'Cover not found.', 'free-library' ), array( 'status' => 404 ) );
		}

		$mime = function_exists( 'mime_content_type' ) ? mime_content_type( $path ) : '';
		if ( ! is_string( $mime ) || 0 !== strpos( $mime, 'image/' ) ) {
			return new WP_Error( 'invalid_cover', __( 'The cover is not a valid image.', 'free-library' ), array( 'status' => 415 ) );
		}

		$public_cache  = 'publish' === (string) $item->status
			&& 'public' === (string) $item->visibility
			&& in_array( (string) $item->access_level, array( '', 'default', 'public' ), true )
			&& in_array( $projection['kind'], array( 'standalone', 'linked' ), true )
			&& ! $has_capability
			&& '' === $share_token
			&& ( ! function_exists( 'is_user_logged_in' ) || ! is_user_logged_in() );
		$if_none_match = $request->get_header( 'If-None-Match' );
		$response      = self::build_cover_response( $path, $public_cache, $if_none_match );
		if ( $response instanceof WP_Error ) {
			return $response;
		}

		while ( ob_get_level() > 0 ) {
			if ( false === @ob_end_clean() ) {
				nocache_headers();
				header( 'Cache-Control: private, no-store, no-cache, must-revalidate, max-age=0' );
				status_header( 500 );
				return new WP_Error( 'media_output_buffer_unavailable', __( 'The media could not be delivered.', 'free-library' ), array( 'status' => 500 ) );
			}
		}
		status_header( (int) $response['status'] );
		header( 'Content-Type: ' . $mime );
		foreach ( $response['headers'] as $name => $value ) {
			header( $name . ': ' . $value );
		}
		header( 'Referrer-Policy: no-referrer' );
		header( 'X-Content-Type-Options: nosniff' );
		header( 'X-Robots-Tag: ' . ( $public_cache ? 'index, follow' : 'noindex, nofollow' ) );
		if ( 304 === (int) $response['status'] ) {
			exit;
		}
		readfile( $path );
		exit;
	}
}

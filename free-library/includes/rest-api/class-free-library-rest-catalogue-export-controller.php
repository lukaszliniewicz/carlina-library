<?php
/**
 * Administrator catalogue export REST boundary.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Input' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-input.php';
}
if ( ! class_exists( 'Free_Library_Catalogue_Export_Service' ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-catalogue-export-service.php';
}

/**
 * Read-only administrator routes for the catalogue manifest and its pages.
 */
final class Free_Library_REST_Catalogue_Export_Controller extends WP_REST_Controller {

	/** Requests allowed per administrator per window. */
	private const RATE_LIMIT = 120;

	/** Rate-limit window in seconds. */
	private const RATE_WINDOW = 60;

	/**
	 * Plugin REST namespace selected by the registration facade.
	 *
	 * @var string
	 */
	protected $namespace;

	/**
	 * Per-request rate-limit fallback when transients are unavailable.
	 *
	 * @var array<string,array<int,int>>
	 */
	private static array $rate_limit_memory = array();

	/**
	 * Select the namespace without initializing services or providers.
	 */
	public function __construct() {
		if ( ! class_exists( 'Free_Library_REST_API' ) ) {
			$this->namespace = 'free-library/v1';
			return;
		}
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Register the manifest and page reads.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/catalogue/export',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_manifest' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => array(
						'scope' => array(
							'type'    => 'string',
							'enum'    => array( 'all', 'public' ),
							'default' => 'all',
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/catalogue/export/(?P<section>[a-z_]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_page' ),
					'permission_callback' => array( $this, 'permissions_check' ),
					'args'                => array(
						'section'  => array(
							'type'     => 'string',
							'required' => true,
						),
						'scope'    => array(
							'type'    => 'string',
							'enum'    => array( 'all', 'public' ),
							'default' => 'all',
						),
						'per_page' => array(
							'type'    => 'integer',
							'minimum' => 1,
							'maximum' => 500,
							'default' => 100,
						),
						'cursor'   => array(
							'type' => 'string',
						),
					),
				),
			)
		);
	}

	/**
	 * Require an authenticated administrator.
	 *
	 * @return true|WP_Error
	 */
	public function permissions_check() {
		if ( function_exists( 'is_user_logged_in' ) && ! is_user_logged_in() ) {
			return new WP_Error( 'rest_not_logged_in', __( 'Authentication is required.', 'free-library' ), array( 'status' => 401 ) );
		}
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_options' ) ) {
			return new WP_Error( 'rest_forbidden', __( 'You are not allowed to export the Library catalogue.', 'free-library' ), array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Read the export manifest.
	 *
	 * @param mixed $request REST request.
	 * @return WP_REST_Response
	 */
	public function get_manifest( $request = null ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $this->respond( $permission );
		}
		$limited = $this->rate_limit_response();
		if ( null !== $limited ) {
			return $limited;
		}
		$scope = $this->scope_param( $request );
		if ( is_wp_error( $scope ) ) {
			return $this->respond( $scope );
		}
		$service = $this->export_service( $scope );
		if ( is_wp_error( $service ) ) {
			return $this->respond( $service );
		}
		return $this->respond( $service->manifest() );
	}

	/**
	 * Read one export page.
	 *
	 * @param mixed $request REST request.
	 * @return WP_REST_Response
	 */
	public function get_page( $request = null ) {
		$permission = $this->permissions_check();
		if ( is_wp_error( $permission ) ) {
			return $this->respond( $permission );
		}
		$limited = $this->rate_limit_response();
		if ( null !== $limited ) {
			return $limited;
		}
		$scope = $this->scope_param( $request );
		if ( is_wp_error( $scope ) ) {
			return $this->respond( $scope );
		}
		$section = $this->param( $request, 'section' );
		if ( ! is_string( $section ) || ! in_array( $section, Free_Library_Catalogue_Export_Service::sections(), true ) ) {
			return $this->respond( new WP_Error( 'catalogue_export_invalid_section', __( 'The export section is not known.', 'free-library' ), array( 'status' => 400 ) ) );
		}
		$raw_per_page = $this->param( $request, 'per_page' );
		$per_page     = null === $raw_per_page ? Free_Library_Catalogue_Export_Service::DEFAULT_PER_PAGE : Free_Library_Input::strict_id( $raw_per_page );
		if ( ! is_int( $per_page ) || $per_page > Free_Library_Catalogue_Export_Service::MAX_PER_PAGE ) {
			return $this->respond( new WP_Error( 'catalogue_export_invalid_per_page', __( 'The page size must be between 1 and 500.', 'free-library' ), array( 'status' => 400 ) ) );
		}
		$raw_cursor = $this->param( $request, 'cursor' );
		if ( null !== $raw_cursor && ! is_string( $raw_cursor ) ) {
			return $this->respond( new WP_Error( 'catalogue_export_invalid_cursor', __( 'The export cursor is not valid for this section.', 'free-library' ), array( 'status' => 400 ) ) );
		}
		$service = $this->export_service( $scope );
		if ( is_wp_error( $service ) ) {
			return $this->respond( $service );
		}
		return $this->respond( $service->read_page( $section, $raw_cursor, $per_page ) );
	}

	/**
	 * Read one request parameter without assuming the host request class.
	 *
	 * @param mixed  $request REST request.
	 * @param string $name Parameter name.
	 * @return mixed
	 */
	private function param( $request, string $name ) {
		if ( is_object( $request ) && method_exists( $request, 'get_param' ) ) {
			return $request->get_param( $name );
		}
		if ( is_array( $request ) && array_key_exists( $name, $request ) ) {
			return $request[ $name ];
		}
		return null;
	}

	/**
	 * Validate the optional scope parameter.
	 *
	 * @param mixed $request REST request.
	 * @return string|WP_Error
	 */
	private function scope_param( $request ) {
		$scope = $this->param( $request, 'scope' );
		if ( null === $scope || '' === $scope ) {
			return 'all';
		}
		if ( ! is_string( $scope ) || ! in_array( $scope, array( 'all', 'public' ), true ) ) {
			return new WP_Error( 'catalogue_export_invalid_scope', __( 'The export scope must be all or public.', 'free-library' ), array( 'status' => 400 ) );
		}
		return $scope;
	}

	/**
	 * Construct one bounded export service.
	 *
	 * @param string $scope Admitted scope.
	 * @return Free_Library_Catalogue_Export_Service|WP_Error
	 */
	private function export_service( string $scope ) {
		if ( ! class_exists( 'Free_Library_Catalogue_Export_Service' ) ) {
			return new WP_Error( 'catalogue_export_unavailable', __( 'The catalogue export is unavailable on this installation.', 'free-library' ), array( 'status' => 500 ) );
		}
		try {
			return new Free_Library_Catalogue_Export_Service( $scope );
		} catch ( InvalidArgumentException $error ) {
			return new WP_Error( 'catalogue_export_invalid_scope', __( 'The export scope must be all or public.', 'free-library' ), array( 'status' => 400 ) );
		}
	}

	/**
	 * Check and consume one administrator's sliding request window.
	 *
	 * @return WP_REST_Response|null Refusal with Retry-After, or null when allowed.
	 */
	private function rate_limit_response(): ?WP_REST_Response {
		$actor_id = function_exists( 'get_current_user_id' ) ? (int) get_current_user_id() : 0;
		$retry    = $this->rate_limit_retry_after( $actor_id );
		if ( null === $retry ) {
			return null;
		}
		$response = new WP_REST_Response(
			array(
				'code'    => 'catalogue_export_rate_limited',
				'message' => __( 'Too many catalogue export requests. Try again shortly.', 'free-library' ),
			),
			429
		);
		$response->header( 'Retry-After', (string) $retry );
		$this->private_headers( $response );
		return $response;
	}

	/**
	 * Check the per-administrator sliding window.
	 *
	 * @param int $actor_id Current administrator.
	 * @return int|null Retry-After seconds when refused, or null when allowed.
	 */
	private function rate_limit_retry_after( int $actor_id ): ?int {
		if ( $actor_id < 1 ) {
			return null;
		}
		$limit = (int) apply_filters( 'free_library_catalogue_export_rate_limit', self::RATE_LIMIT, $actor_id );
		if ( $limit <= 0 ) {
			return null;
		}
		$now        = time();
		$blog_id    = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
		$key        = 'free_library_catalogue_export_rate_' . md5( $blog_id . ':' . $actor_id );
		$timestamps = null;
		if ( function_exists( 'get_transient' ) ) {
			$cached = get_transient( $key );
			if ( is_array( $cached ) ) {
				$timestamps = $cached;
			}
		} elseif ( isset( self::$rate_limit_memory[ $key ] ) ) {
			$timestamps = self::$rate_limit_memory[ $key ];
		}
		$active = array();
		foreach ( is_array( $timestamps ) ? $timestamps : array() as $timestamp ) {
			if ( is_int( $timestamp ) || is_numeric( $timestamp ) ) {
				$stamp = (int) $timestamp;
				if ( $stamp > $now - self::RATE_WINDOW && $stamp <= $now ) {
					$active[] = $stamp;
				}
			}
		}
		sort( $active, SORT_NUMERIC );
		if ( count( $active ) >= $limit ) {
			return max( 1, min( self::RATE_WINDOW, self::RATE_WINDOW - ( $now - $active[0] ) ) );
		}
		$active[] = $now;
		if ( function_exists( 'set_transient' ) ) {
			set_transient( $key, $active, 2 * self::RATE_WINDOW );
		} else {
			self::$rate_limit_memory[ $key ] = $active;
		}
		return null;
	}

	/**
	 * Convert a service result to a private, uncached REST response.
	 *
	 * @param array<string,mixed>|WP_Error $result Service value or error.
	 * @return WP_REST_Response
	 */
	private function respond( $result ): WP_REST_Response {
		if ( is_wp_error( $result ) ) {
			if ( function_exists( 'rest_convert_error_to_response' ) ) {
				$response = rest_convert_error_to_response( $result );
			} else {
				$data     = $result->get_error_data();
				$status   = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 500;
				$response = new WP_REST_Response(
					array(
						'code'    => $result->get_error_code(),
						'message' => $result->get_error_message(),
					),
					$status
				);
			}
			$this->private_headers( $response );
			return $response;
		}
		$response = new WP_REST_Response( $result, 200 );
		$this->private_headers( $response );
		return $response;
	}

	/**
	 * Mark an administrative export response as private and uncached.
	 *
	 * @param object $response Response that may expose a header method.
	 * @return void
	 */
	private function private_headers( $response ): void {
		if ( ! method_exists( $response, 'header' ) ) {
			return;
		}
		$response->header( 'Cache-Control', 'private, no-store, max-age=0' );
		$response->header( 'Pragma', 'no-cache' );
		$response->header( 'Expires', '0' );
	}
}

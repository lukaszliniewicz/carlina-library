<?php
/**
 * Exact-version navigation REST boundary.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Fresh content authority remains in the navigation service.
 *
 * @phpstan-import-type NavigationEnvelope from Free_Library_Version_Navigation_Service
 * @phpstan-import-type ResolvedNavigationSelection from Free_Library_Version_Navigation_Service
 */
final class Free_Library_REST_Navigation_Controller {
	/** Internal dependency.
	 *
	 * @var Free_Library_Version_Navigation_Service
	 */
	private $service;

	/**
	 * Canonical REST namespace.
	 *
	 * @var string
	 */
	private $namespace;

	/**
	 * Static navigation route base for runtime inventory extraction.
	 *
	 * @var string
	 */
	private $rest_base = 'navigation';

	/** Construct the canonical service. */
	public function __construct() {
		$this->service   = new Free_Library_Version_Navigation_Service();
		$this->namespace = Free_Library_REST_API::instance()->get_namespace();
	}

	/**
	 * Register the three exact-version routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/versions/(?P<id>[\d]+)',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'read' ),
					'permission_callback' => array( $this, 'read_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/versions/(?P<id>[\d]+)/prepare',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'prepare' ),
					'permission_callback' => array( $this, 'write_permissions_check' ),
				),
			)
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/versions/(?P<id>[\d]+)/resolve',
			array(
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'resolve' ),
					'permission_callback' => array( $this, 'write_permissions_check' ),
				),
			)
		);
	}

	/**
	 * Require an authenticated WordPress principal.
	 *
	 * @return true|WP_Error
	 */
	public function authenticated() {
		return get_current_user_id() > 0 ? true : $this->invalid( 'navigation_authentication_required', 401 );
	}

	/**
	 * Prove exact-version authority before the host REST policy gate.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function read_permissions_check( $request ) {
		$context = $this->query_context( $request );
		if ( is_wp_error( $context ) ) {
			return $context;
		}
		$version = $this->service->authorize_version( (int) $request['id'], $context );
		return is_wp_error( $version ) ? $version : true;
	}

	/**
	 * Require a signed-in principal and the same exact-version authority.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public function write_permissions_check( $request ) {
		$data = $this->body( $request, array( 'course_id', 'toc_entry_id', 'toc_revision', 'source_fingerprint' ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		$version = $this->service->authorize_version( (int) $request['id'], $data['course_id'] ?? 0 );
		return is_wp_error( $version ) ? $version : true;
	}

	/**
	 * Validate the closed read context without doing work or writing cache data.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return int|WP_Error
	 */
	private function query_context( $request ) {
		$query  = $request->get_query_params();
		$course = $query['course_id'] ?? 0;
		if ( array_diff( array_keys( $query ), array( 'course_id' ) ) || ( array_key_exists( 'course_id', $query ) && ! $this->positive_integer( $course, true ) ) || ! $this->positive_integer( $request['id'], true ) ) {
			return $this->invalid();
		}
		return (int) $course;
	}

	/**
	 * Read navigation through fresh content policy.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function read( $request ) {
		$course = $this->query_context( $request );
		if ( is_wp_error( $course ) ) {
			return $course;
		}
		return $this->response( $this->service->read( (int) $request['id'], $course ) );
	}

	/**
	 * Explicitly prepare authorized navigation.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function prepare( $request ) {
		$data = $this->body( $request, array( 'course_id' ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		return $this->response( $this->service->prepare( (int) $request['id'], $data['course_id'] ?? 0 ) );
	}

	/**
	 * Resolve one exact canonical selection.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function resolve( $request ) {
		$data = $this->body( $request, array( 'course_id', 'toc_entry_id', 'toc_revision', 'source_fingerprint' ) );
		if ( is_wp_error( $data ) ) {
			return $data;
		}
		foreach ( array(
			'toc_entry_id'       => '/^toc_[a-f0-9]{24}$/D',
			'toc_revision'       => '/^[a-f0-9]{64}$/D',
			'source_fingerprint' => '/^[a-f0-9]{64}$/D',
		) as $key => $pattern ) {
			if ( ! isset( $data[ $key ] ) || ! is_string( $data[ $key ] ) || ! preg_match( $pattern, $data[ $key ] ) ) {
				return $this->invalid();
			}
		}
		return $this->response( $this->service->resolve_selection( (int) $request['id'], $data['toc_entry_id'], $data['toc_revision'], $data['source_fingerprint'], $data['course_id'] ?? 0 ) );
	}

	/**
	 * Validate the closed authenticated JSON body.
	 *
	 * @param mixed        $request Native request whose JSON result remains untrusted, including scalar/null bodies.
	 * @param list<string> $allowed Closed field names for this route.
	 * @return array<string,mixed>|WP_Error Admitted keys; selection values need their own validation.
	 */
	private function body( $request, $allowed ) {
		$authorized = $this->authenticated();
		if ( is_wp_error( $authorized ) ) {
			return $authorized;
		}
		$data = $request->get_json_params();
		$raw  = trim( $request->get_body() );
		if ( '' === $raw && null === $data ) {
			$data = array();
		} elseif ( '{' !== substr( $raw, 0, 1 ) ) {
			return $this->invalid();
		}
		if ( ! is_array( $data ) || array_diff( array_keys( $data ), $allowed ) || $request->get_query_params() || ! $this->positive_integer( $request['id'], true ) || ( array_key_exists( 'course_id', $data ) && ! $this->positive_integer( $data['course_id'], false ) ) ) {
			return $this->invalid();
		}
		return $data;
	}

	/**
	 * Validate a scalar positive bounded integer.
	 *
	 * @param mixed $value Raw route, query or JSON value.
	 * @param bool  $allow_string Whether this transport accepts bounded decimal strings.
	 * @return bool
	 */
	private function positive_integer( $value, $allow_string ) {
		return ( is_int( $value ) && $value > 0 ) || ( $allow_string && is_string( $value ) && preg_match( '/^[1-9][0-9]*$/D', $value ) && false !== filter_var( $value, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) ) );
	}

	/**
	 * Prevent shared caching of private navigation labels.
	 *
	 * @param NavigationEnvelope|ResolvedNavigationSelection|WP_Error $result Service-owned navigation result.
	 * @return WP_REST_Response|WP_Error
	 */
	private function response( $result ) {
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$response = new WP_REST_Response( $result );
		$response->header( 'Cache-Control', 'private, no-store' );
		return $response;
	}

	/**
	 * Return a finite request error.
	 *
	 * @param string $code Finite request failure code.
	 * @param int    $status HTTP failure status.
	 * @return WP_Error
	 */
	private function invalid( $code = 'navigation_request_invalid', $status = 400 ) {
		return new WP_Error( $code, __( 'The navigation request is invalid or unavailable.', 'free-library' ), array( 'status' => $status ) );
	}
}

<?php
/**
 * Prove the catalogue export REST boundary: admin admission, bounded
 * parameters, private responses and one rate-limit window.
 *
 * @package Free_Library
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['export_rest_logged_in']          = true;
$GLOBALS['export_rest_manage_options']     = true;
$GLOBALS['export_rest_actor']              = 41;
$GLOBALS['export_rest_routes']             = array();
$GLOBALS['export_rest_transients']         = array();
$GLOBALS['export_rest_rate_limit_override'] = null;
$GLOBALS['export_rest_assertions']         = 0;

/** Test-only WordPress error stand-in. */
final class WP_Error {
	/**
	 * Create one error.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 * @param array<string,mixed> $data Error data.
	 */
	public function __construct( public string $code, public string $message = '', public array $data = array() ) {}

	/**
	 * Return the error code.
	 *
	 * @return string
	 */
	public function get_error_code(): string {
		return $this->code;
	}

	/**
	 * Return the error message.
	 *
	 * @return string
	 */
	public function get_error_message(): string {
		return $this->message;
	}

	/**
	 * Return the error data.
	 *
	 * @return array<string,mixed>
	 */
	public function get_error_data(): array {
		return $this->data;
	}
}

/**
 * Return the supplied translation unchanged.
 *
 * @param string $text Text.
 * @param string $domain Domain.
 * @return string
 */
function __( $text, $domain = 'default' ): string {
	unset( $domain );
	return (string) $text;
}

/**
 * Check the error stand-in.
 *
 * @param mixed $value Candidate.
 * @return bool
 */
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * Report the fixture login state.
 *
 * @return bool
 */
function is_user_logged_in(): bool {
	return (bool) $GLOBALS['export_rest_logged_in'];
}

/**
 * Report the fixture administrator capability.
 *
 * @param string $capability Capability.
 * @return bool
 */
function current_user_can( $capability ): bool {
	return 'manage_options' === $capability && (bool) $GLOBALS['export_rest_manage_options'];
}

/**
 * Report the fixture actor.
 *
 * @return int
 */
function get_current_user_id(): int {
	return (int) $GLOBALS['export_rest_actor'];
}

/**
 * Report the fixture site.
 *
 * @return int
 */
function get_current_blog_id(): int {
	return 1;
}

/**
 * Apply one fixture filter.
 *
 * @param string $name Filter name.
 * @param mixed  $value Value.
 * @return mixed
 */
function apply_filters( $name, $value ) {
	if ( 'free_library_catalogue_export_rate_limit' === $name && null !== $GLOBALS['export_rest_rate_limit_override'] ) {
		return $GLOBALS['export_rest_rate_limit_override'];
	}
	return $value;
}

/**
 * Read one fixture transient.
 *
 * @param string $name Transient name.
 * @return mixed
 */
function get_transient( $name ) {
	return $GLOBALS['export_rest_transients'][ $name ] ?? false;
}

/**
 * Store one fixture transient.
 *
 * @param string $name Transient name.
 * @param mixed  $value Value.
 * @param int    $expiration Lifetime.
 * @return bool
 */
function set_transient( $name, $value, $expiration = 0 ): bool {
	unset( $expiration );
	$GLOBALS['export_rest_transients'][ $name ] = $value;
	return true;
}

/**
 * Capture one registered route.
 *
 * @param string $namespace Namespace.
 * @param string $route Route template.
 * @param array<mixed> $definitions Route definitions.
 * @return void
 */
function register_rest_route( $namespace, $route, $definitions ): void {
	$GLOBALS['export_rest_routes'][ $namespace . $route ] = $definitions;
}

/**
 * Convert one error to a REST response as WordPress does.
 *
 * @param WP_Error $error Error.
 * @return WP_REST_Response
 */
function rest_convert_error_to_response( $error ): WP_REST_Response {
	$data = $error->get_error_data();
	return new WP_REST_Response(
		array(
			'code'    => $error->get_error_code(),
			'message' => $error->get_error_message(),
		),
		isset( $data['status'] ) ? (int) $data['status'] : 500
	);
}

/** REST controller base stand-in. */
class WP_REST_Controller {}

/** REST server constants stand-in. */
class WP_REST_Server {
	const READABLE  = 'GET';
	const CREATABLE = 'POST';
}

/** REST response stand-in retaining status and headers. */
class WP_REST_Response {
	/**
	 * Create one response.
	 *
	 * @param mixed $data Response body.
	 * @param int   $status HTTP status.
	 */
	public function __construct( public $data = null, public int $status = 200 ) {}

	/**
	 * Response headers.
	 *
	 * @var array<string,string>
	 */
	public array $headers = array();

	/**
	 * Set one header.
	 *
	 * @param string $name Header name.
	 * @param string $value Header value.
	 * @return void
	 */
	public function header( $name, $value ): void {
		$this->headers[ $name ] = (string) $value;
	}
}

/** REST request stand-in over a parameter map. */
final class Export_Rest_Request {
	/**
	 * Create one request.
	 *
	 * @param array<string,mixed> $params Parameters.
	 */
	public function __construct( private array $params ) {}

	/**
	 * Read one parameter.
	 *
	 * @param string $name Parameter name.
	 * @return mixed
	 */
	public function get_param( $name ) {
		return $this->params[ $name ] ?? null;
	}

	/**
	 * Replace one parameter.
	 *
	 * @param string $name Parameter name.
	 * @param mixed  $value Value.
	 * @return void
	 */
	public function set_param( string $name, $value ): void {
		$this->params[ $name ] = $value;
	}
}

/** Export service stand-in recording every bounded call. */
final class Free_Library_Catalogue_Export_Service {
	public const DEFAULT_PER_PAGE = 100;
	public const MAX_PER_PAGE     = 500;

	/** Allowed fixture sections. */
	public static array $section_list = array( 'items', 'authors' );

	/** Manifest answer. */
	public static $manifest_result = array( 'format' => 'carlina-library-catalogue' );

	/** Page answer. */
	public static $page_result = array( 'section' => 'items' );

	/** Recorded calls. */
	public static array $calls = array();

	/**
	 * Create one export view.
	 *
	 * @param string $scope Admitted scope.
	 */
	public function __construct( public string $scope = 'all' ) {}

	/**
	 * Return the fixture sections.
	 *
	 * @return array<int,string>
	 */
	public static function sections(): array {
		return self::$section_list;
	}

	/**
	 * Record and answer a manifest read.
	 *
	 * @param string|null $only_section Optional section.
	 * @return mixed
	 */
	public function manifest( $only_section = null ) {
		self::$calls[] = array( 'manifest', $this->scope, $only_section );
		return self::$manifest_result;
	}

	/**
	 * Record and answer a page read.
	 *
	 * @param string      $section Section.
	 * @param string|null $cursor Cursor.
	 * @param int         $per_page Page size.
	 * @return mixed
	 */
	public function read_page( $section, $cursor = null, $per_page = self::DEFAULT_PER_PAGE ) {
		self::$calls[] = array( 'page', $this->scope, $section, $cursor, $per_page );
		return self::$page_result;
	}
}

/** REST registration facade stand-in. */
final class Free_Library_REST_API {
	/**
	 * Return one facade.
	 *
	 * @return self
	 */
	public static function instance(): self {
		return new self();
	}

	/**
	 * Return the plugin namespace.
	 *
	 * @return string
	 */
	public function get_namespace(): string {
		return 'free-library/v1';
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-catalogue-export-controller.php';

/**
 * Record one assertion.
 *
 * @param bool   $condition Expected condition.
 * @param string $message Failure description.
 * @return void
 */
function export_rest_assert( bool $condition, string $message ): void {
	++$GLOBALS['export_rest_assertions'];
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $message . "\n" );
		exit( 1 );
	}
}

/**
 * Whether a value is the named error.
 *
 * @param mixed  $value Candidate.
 * @param string $code Expected code.
 * @return bool
 */
function export_rest_error( $value, string $code ): bool {
	return is_wp_error( $value ) && $value->get_error_code() === $code;
}

$controller = new Free_Library_REST_Catalogue_Export_Controller();
$controller->register_routes();
$routes = $GLOBALS['export_rest_routes'];
export_rest_assert( isset( $routes['free-library/v1/catalogue/export'], $routes['free-library/v1/catalogue/export/(?P<section>[a-z_]+)'] ), 'The export manifest and page routes must be registered.' );
export_rest_assert( 2 === count( $routes ), 'The export controller must own exactly two routes.' );
$page_route = $routes['free-library/v1/catalogue/export/(?P<section>[a-z_]+)'][0];
export_rest_assert( 'GET' === $page_route['methods'] && array( $controller, 'get_page' ) === $page_route['callback'] && array( $controller, 'permissions_check' ) === $page_route['permission_callback'], 'The page route must be one administrator-gated GET.' );

// Administrator admission: 401, then 403, then allowed.
$GLOBALS['export_rest_logged_in'] = false;
export_rest_assert( export_rest_error( $controller->permissions_check(), 'rest_not_logged_in' ), 'Anonymous exports must be refused with 401.' );
$GLOBALS['export_rest_logged_in']      = true;
$GLOBALS['export_rest_manage_options'] = false;
export_rest_assert( export_rest_error( $controller->permissions_check(), 'rest_forbidden' ), 'A non-administrator export must be refused with 403.' );
$GLOBALS['export_rest_manage_options'] = true;
export_rest_assert( true === $controller->permissions_check(), 'An administrator must be admitted.' );

// The manifest defaults to the all scope and carries private headers.
Free_Library_Catalogue_Export_Service::$calls = array();
$response = $controller->get_manifest( new Export_Rest_Request( array() ) );
export_rest_assert( $response instanceof WP_REST_Response && 200 === $response->status && array( 'manifest', 'all', null ) === Free_Library_Catalogue_Export_Service::$calls[0], 'The manifest must default to the all scope.' );
export_rest_assert( 'private, no-store, max-age=0' === $response->headers['Cache-Control'] && 'no-cache' === $response->headers['Pragma'] && '0' === $response->headers['Expires'], 'Export responses must be private and non-cacheable.' );
$response = $controller->get_manifest( new Export_Rest_Request( array( 'scope' => 'public' ) ) );
export_rest_assert( $response instanceof WP_REST_Response && 200 === $response->status && array( 'manifest', 'public', null ) === Free_Library_Catalogue_Export_Service::$calls[1], 'An explicit public scope must reach the service.' );
$response = $controller->get_manifest( new Export_Rest_Request( array( 'scope' => 'private' ) ) );
export_rest_assert( $response instanceof WP_REST_Response && 400 === $response->status && 'catalogue_export_invalid_scope' === $response->data['code'], 'An unknown scope must be a bounded 400.' );

// Page parameters are validated before the service and passed exactly.
Free_Library_Catalogue_Export_Service::$calls = array();
$response = $controller->get_page( new Export_Rest_Request( array( 'section' => 'items' ) ) );
export_rest_assert( $response instanceof WP_REST_Response && 200 === $response->status && array( 'page', 'all', 'items', null, 100 ) === Free_Library_Catalogue_Export_Service::$calls[0], 'A page must default to the all scope, no cursor and 100 records.' );
$response = $controller->get_page( new Export_Rest_Request( array( 'section' => 'authors', 'scope' => 'public', 'per_page' => '25', 'cursor' => 'abc' ) ) );
export_rest_assert( $response instanceof WP_REST_Response && 200 === $response->status && array( 'page', 'public', 'authors', 'abc', 25 ) === Free_Library_Catalogue_Export_Service::$calls[1], 'Page parameters must be admitted and forwarded exactly.' );
$response = $controller->get_page( new Export_Rest_Request( array( 'section' => 'secrets' ) ) );
export_rest_assert( $response instanceof WP_REST_Response && 400 === $response->status && 'catalogue_export_invalid_section' === $response->data['code'], 'An unknown section must be a bounded 400.' );
foreach ( array( 0, 501, '-1', 'abc', 1.5 ) as $bad_per_page ) {
	$response = $controller->get_page( new Export_Rest_Request( array( 'section' => 'items', 'per_page' => $bad_per_page ) ) );
	export_rest_assert( $response instanceof WP_REST_Response && 400 === $response->status && 'catalogue_export_invalid_per_page' === $response->data['code'], 'A malformed page size must be a bounded 400: ' . var_export( $bad_per_page, true ) );
}
$response = $controller->get_page( new Export_Rest_Request( array( 'section' => 'items', 'cursor' => array( 'x' ) ) ) );
export_rest_assert( $response instanceof WP_REST_Response && 400 === $response->status && 'catalogue_export_invalid_cursor' === $response->data['code'], 'A non-string cursor must be a bounded 400.' );

// Service refusals keep their status and private headers.
Free_Library_Catalogue_Export_Service::$page_result = new WP_Error( 'catalogue_export_changed', 'Changed.', array( 'status' => 409 ) );
$response = $controller->get_page( new Export_Rest_Request( array( 'section' => 'items' ) ) );
export_rest_assert( $response instanceof WP_REST_Response && 409 === $response->status && 'catalogue_export_changed' === $response->data['code'] && 'private, no-store, max-age=0' === $response->headers['Cache-Control'], 'Service refusals must retain status and private headers.' );
Free_Library_Catalogue_Export_Service::$page_result = array( 'section' => 'items' );
Free_Library_Catalogue_Export_Service::$manifest_result = new WP_Error( 'catalogue_export_query_failed', 'Failed.', array( 'status' => 500 ) );
$response = $controller->get_manifest( new Export_Rest_Request( array() ) );
export_rest_assert( $response instanceof WP_REST_Response && 500 === $response->status && 'catalogue_export_query_failed' === $response->data['code'], 'A manifest refusal must be a bounded error response.' );
Free_Library_Catalogue_Export_Service::$manifest_result = array( 'format' => 'carlina-library-catalogue' );

// One sliding window per administrator, with a filterable limit.
$GLOBALS['export_rest_transients'] = array();
$key                              = 'free_library_catalogue_export_rate_' . md5( '1:41' );
$GLOBALS['export_rest_transients'][ $key ] = array_fill( 0, 120, time() );
$response = $controller->get_manifest( new Export_Rest_Request( array() ) );
export_rest_assert( $response instanceof WP_REST_Response && 429 === $response->status && 'catalogue_export_rate_limited' === $response->data['code'], 'A full window must refuse with 429.' );
export_rest_assert( isset( $response->headers['Retry-After'] ) && (int) $response->headers['Retry-After'] >= 1 && 'private, no-store, max-age=0' === $response->headers['Cache-Control'], 'The 429 must carry Retry-After and private headers.' );
$GLOBALS['export_rest_rate_limit_override'] = 0;
$response                                  = $controller->get_manifest( new Export_Rest_Request( array() ) );
export_rest_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'A zero filtered limit must disable the refusal.' );
$GLOBALS['export_rest_rate_limit_override'] = null;
$GLOBALS['export_rest_transients']          = array();

// The full rate-limit window has no effect on a non-administrator: admission comes first.
$GLOBALS['export_rest_manage_options']      = false;
$GLOBALS['export_rest_transients'][ $key ]  = array_fill( 0, 120, time() );
$response                                  = $controller->get_manifest( new Export_Rest_Request( array() ) );
export_rest_assert( $response instanceof WP_REST_Response && 403 === $response->status, 'Admission must precede the rate limit.' );
$GLOBALS['export_rest_manage_options'] = true;

fwrite( STDOUT, 'PASS: Catalogue export REST boundary (' . $GLOBALS['export_rest_assertions'] . " assertions).\n" );

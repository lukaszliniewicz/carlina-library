<?php
/**
 * Isolated transport, admission, and authority fixture for the version TOC REST controller.
 *
 * These minimal doubles let this contract test load the production controller without
 * starting WordPress, connecting to a database, or invoking a provider.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

$toc_fixture_policy_mode = 'full';
if ( isset( $argv ) && in_array( '--policy-absent', $argv, true ) ) {
	$toc_fixture_policy_mode = 'policy-absent';
} elseif ( isset( $argv ) && in_array( '--content-policy-absent', $argv, true ) ) {
	$toc_fixture_policy_mode = 'content-policy-absent';
}

/** Minimal REST error used by this isolated controller fixture. */
class WP_Error {
	/** REST error code.
	 *
	 * @var mixed
	 */
	private $code;
	/** REST error message.
	 *
	 * @var string
	 */
	private $message;
	/** REST error data.
	 *
	 * @var mixed
	 */
	private $data;

	/**
	 * Store the finite error fields used by the controller.
	 *
	 * @param mixed  $code    Error code.
	 * @param string $message Error message.
	 * @param mixed  $data    Error data.
	 */
	public function __construct( $code, $message = '', $data = null ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	/**
	 * Return the stored error code.
	 *
	 * @return mixed Error code.
	 */
	public function get_error_code() {
		return $this->code;
	}

	/**
	 * Return the stored error data.
	 *
	 * @return mixed Error data.
	 */
	public function get_error_data() {
		return $this->data;
	}
}

/**
 * Return whether a value is the isolated REST error type.
 *
 * @param mixed $value Candidate value.
 * @return bool Whether the value is a fixture error.
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

/**
 * Gettext stub: returns the source text.
 *
 * @param string $text   Text.
 * @param string $domain Text domain.
 * @return string
 */
function __( $text, $domain = null ) {
	unset( $domain );
	return (string) $text;
}

/**
 * Mimic WordPress key sanitization for scalar context inputs.
 *
 * @param string $key Candidate key.
 * @return string Sanitized key.
 */
function sanitize_key( $key ) {
	$key = strtolower( $key );
	return preg_replace( '/[^a-z0-9_\-]/', '', $key );
}

/** Isolated HTTP method constants used by route registration. */
class WP_REST_Server {
	const READABLE  = 'GET';
	const EDITABLE  = 'POST, PUT, PATCH';
	const CREATABLE = 'POST';
}

/** Minimal REST response used by this isolated controller fixture. */
class WP_REST_Response {
	/** Response data.
	 *
	 * @var mixed
	 */
	private $data;
	/** HTTP response status.
	 *
	 * @var int
	 */
	private $status;

	/**
	 * Store response data and status.
	 *
	 * @param mixed $data   Response data.
	 * @param int   $status HTTP response status.
	 */
	public function __construct( $data = null, $status = 200 ) {
		$this->data   = $data;
		$this->status = $status;
	}

	/**
	 * Return the stored response data.
	 *
	 * @return mixed Response data.
	 */
	public function get_data() {
		return $this->data;
	}

	/**
	 * Return the stored HTTP status.
	 *
	 * @return int HTTP response status.
	 */
	public function get_status() {
		return $this->status;
	}
}

/** Minimal request with distinct route, query, and JSON parameter sources. */
class WP_REST_Request {
	/** Route parameters.
	 *
	 * @var array<string, mixed>
	 */
	private $route_params;
	/** Query parameters.
	 *
	 * @var array<string, mixed>
	 */
	private $query_params;
	/** JSON parameter value.
	 *
	 * @var mixed
	 */
	private $json_params;

	/**
	 * Store route, query, and JSON parameter sources.
	 *
	 * @param array<string, mixed> $route_params Route parameters.
	 * @param array<string, mixed> $query_params Query parameters.
	 * @param mixed                $json_params  JSON parameter value.
	 */
	public function __construct( $route_params = array(), $query_params = array(), $json_params = array() ) {
		$this->route_params = $route_params;
		$this->query_params = $query_params;
		$this->json_params  = $json_params;
	}

	/**
	 * Return a parameter using the REST request source precedence.
	 *
	 * @param string $name Parameter name.
	 * @return mixed Parameter value or null.
	 */
	public function get_param( $name ) {
		foreach ( array( $this->json_params, $this->query_params, $this->route_params ) as $source ) {
			if ( is_array( $source ) && array_key_exists( $name, $source ) ) {
				return $source[ $name ];
			}
		}

		return null;
	}

	/**
	 * Return the fixture JSON parameters.
	 *
	 * @return mixed JSON parameter value.
	 */
	public function get_json_params() {
		return $this->json_params;
	}

	/**
	 * Return the fixture body parameters.
	 *
	 * @return mixed Body parameter value.
	 */
	public function get_body_params() {
		return $this->json_params;
	}
}

/** Request shim that deliberately has no JSON accessor. */
class TOC_Body_Params_Only_Request {
	/** Route parameters.
	 *
	 * @var array<string, mixed>
	 */
	private $route_params;
	/** Body parameter value.
	 *
	 * @var mixed
	 */
	private $body_params;

	/**
	 * Store route and body values on a request without a JSON accessor.
	 *
	 * @param array<string, mixed> $route_params Route parameters.
	 * @param mixed                $body_params Body parameter value.
	 */
	public function __construct( $route_params, $body_params ) {
		$this->route_params = $route_params;
		$this->body_params  = $body_params;
	}

	/**
	 * Return the named route parameter.
	 *
	 * @param string $name Parameter name.
	 * @return mixed Parameter value or null.
	 */
	public function get_param( $name ) {
		return $this->route_params[ $name ] ?? null;
	}

	/**
	 * Return the body parameter value.
	 *
	 * @return mixed Body parameter value.
	 */
	public function get_body_params() {
		return $this->body_params;
	}
}

/** Facade used by the real controller constructor. */
class Free_Library_REST_API {
	/**
	 * Return a facade instance for the controller constructor.
	 *
	 * @return self Facade instance.
	 */
	public static function instance() {
		return new self();
	}

	/**
	 * Return the controller's REST namespace.
	 *
	 * @return string REST namespace.
	 */
	public function get_namespace() {
		return 'free-library/v1';
	}
}

/**
 * Record route registration without bootstrapping WordPress.
 *
 * @param string $route_namespace REST namespace.
 * @param string $route           REST route.
 * @param array  $handlers        Route handlers.
 */
function register_rest_route( $route_namespace, $route, $handlers ) {
	$GLOBALS['toc_fixture_state']['routes'][ $route_namespace . $route ] = $handlers;
}

/**
 * Read the fixture's authentication state.
 *
 * @return bool Whether the fixture principal is logged in.
 */
function is_user_logged_in() {
	return $GLOBALS['toc_fixture_state']['logged_in'];
}

/**
 * Read the fixture's current principal.
 *
 * @return int Current fixture principal ID.
 */
function get_current_user_id() {
	return $GLOBALS['toc_fixture_state']['current_user_id'];
}

/**
 * Record the attached-item editor authority check.
 *
 * @param mixed $item Current item row.
 * @return bool Whether the fixture grants item edit authority.
 */
function free_library_user_can_edit_item( $item ) {
	$GLOBALS['toc_fixture_state']['edit_item_calls'][] = $item;
	return $GLOBALS['toc_fixture_state']['item_edit_allowed'];
}

/**
 * Record the global editor authority check.
 *
 * @return bool Whether the fixture grants editor authority.
 */
function free_library_is_editor_or_admin() {
	++$GLOBALS['toc_fixture_state']['editor_checks'];
	return $GLOBALS['toc_fixture_state']['editor_allowed'];
}

/**
 * Record the attached-item writable authority check.
 *
 * @param int $item_id Attached item ID.
 * @return mixed Writable result or fixture error.
 */
function free_library_assert_item_library_writable( $item_id ) {
	$GLOBALS['toc_fixture_state']['writable_calls'][] = $item_id;
	return $GLOBALS['toc_fixture_state']['writable_result'];
}

/**
 * Return and record the opaque request share token.
 *
 * @param WP_REST_Request $request Current request.
 * @return string Opaque token or empty string.
 */
function free_library_get_request_share_token( $request ) {
	$token = $request->get_param( 'share_token' );
	if ( ! is_string( $token ) ) {
		$token = '';
	}
	$GLOBALS['toc_fixture_state']['share_token_calls'][] = $token;
	return $token;
}

if ( 'policy-absent' !== $toc_fixture_policy_mode ) {
	if ( 'content-policy-absent' === $toc_fixture_policy_mode ) {
		/** Metadata-only policy fake for the content-policy-absent mode. */
		class TOC_Metadata_Only_Policy_Service {
			/**
			 * Record and return the metadata policy decision.
			 *
			 * @param mixed  $item       Current item row.
			 * @param string $share_token Opaque request token.
			 * @return mixed Policy decision.
			 */
			public static function decide_item_metadata_view( $item, $share_token ) {
				$GLOBALS['toc_fixture_state']['policy_calls'][] = array( 'metadata', $item, $share_token );
				return $GLOBALS['toc_fixture_state']['metadata_decision'];
			}
		}
		class_alias( 'TOC_Metadata_Only_Policy_Service', 'Free_Library_Policy_Service' );
	} else {
		/** Full policy boundary fake for metadata and content decisions. */
		class TOC_Full_Policy_Service {
			/** Nobody is limited here (ADR-0220). */
			public static function conceals_item( $item, int $user = 0 ): bool {
				return false;
			}
			/**
			 * Record and return the metadata policy decision.
			 *
			 * @param mixed  $item        Current item row.
			 * @param string $share_token Opaque request token.
			 * @return mixed Policy decision.
			 */
			public static function decide_item_metadata_view( $item, $share_token ) {
				$GLOBALS['toc_fixture_state']['policy_calls'][] = array( 'metadata', $item, $share_token );
				return $GLOBALS['toc_fixture_state']['metadata_decision'];
			}

			/**
			 * Record and return the content policy decision.
			 *
			 * @param mixed  $item        Current item row.
			 * @param string $share_token Opaque request token.
			 * @return mixed Policy decision.
			 */
			public static function decide_item_content_read( $item, $share_token ) {
				$GLOBALS['toc_fixture_state']['policy_calls'][] = array( 'content', $item, $share_token );
				return $GLOBALS['toc_fixture_state']['content_decision'];
			}
		}
		class_alias( 'TOC_Full_Policy_Service', 'Free_Library_Policy_Service' );
	}
}

/** Service fake used by the real REST controller. */
class Free_Library_Version_TOC_Service {
	/**
	 * Record and return the configured version lookup result.
	 *
	 * @param int $version_id Version ID.
	 * @return mixed Configured version row or error.
	 */
	public function get_version_record( $version_id ) {
		$this->record_call( __FUNCTION__, array( $version_id ) );
		return $GLOBALS['toc_fixture_state']['version_result'];
	}

	/**
	 * Record and return the next configured item lookup result.
	 *
	 * @param int $item_id Item ID.
	 * @return mixed Configured item row or error.
	 */
	public function get_item_record( $item_id ) {
		$this->record_call( __FUNCTION__, array( $item_id ) );
		$state = &$GLOBALS['toc_fixture_state'];
		$index = $state['item_result_index'];
		if ( isset( $state['item_results'][ $index ] ) || array_key_exists( $index, $state['item_results'] ) ) {
			++$state['item_result_index'];
			return $state['item_results'][ $index ];
		}

		return null;
	}

	/**
	 * Record and return the configured public state result.
	 *
	 * @param int    $version_id Version ID.
	 * @param string $share_token Opaque request token.
	 * @return mixed Configured public state or error.
	 */
	public function public_state( $version_id, $share_token ) {
		$this->record_call( __FUNCTION__, array( $version_id, $share_token ) );
		return $GLOBALS['toc_fixture_state']['public_state_result'];
	}

	/**
	 * Record and return the configured editor state result.
	 *
	 * @param int $version_id Version ID.
	 * @return mixed Configured editor state or error.
	 */
	public function editor_state( $version_id ) {
		$this->record_call( __FUNCTION__, array( $version_id ) );
		return $GLOBALS['toc_fixture_state']['editor_state_result'];
	}

	/**
	 * Record draft replacement arguments and return the configured result.
	 *
	 * @param int    $version_id       Version ID.
	 * @param int    $expected_revision Expected version revision.
	 * @param string $source_kind      Draft source kind.
	 * @param array  $entries          Raw draft entries.
	 * @param array  $warnings         Raw draft warnings.
	 * @param int    $actor_id         Current principal ID.
	 * @return mixed Configured mutation result or error.
	 */
	public function replace_draft( $version_id, $expected_revision, $source_kind, $entries, $warnings, $actor_id ) {
		$this->record_call( __FUNCTION__, array( $version_id, $expected_revision, $source_kind, $entries, $warnings, $actor_id ) );
		return $GLOBALS['toc_fixture_state']['mutation_result'];
	}

	/**
	 * Record publication arguments and return the configured result.
	 *
	 * @param int $version_id       Version ID.
	 * @param int $expected_revision Expected version revision.
	 * @param int $actor_id         Current principal ID.
	 * @return mixed Configured mutation result or error.
	 */
	public function publish( $version_id, $expected_revision, $actor_id ) {
		$this->record_call( __FUNCTION__, array( $version_id, $expected_revision, $actor_id ) );
		return $GLOBALS['toc_fixture_state']['mutation_result'];
	}

	/**
	 * Record a service method and its arguments.
	 *
	 * @param string $method    Method name.
	 * @param array  $arguments Method arguments.
	 */
	private function record_call( $method, $arguments ) {
		$GLOBALS['toc_fixture_state']['service_calls'][] = array( $method, $arguments );
	}
}

/**
 * Create a ready version row for a focused controller case.
 *
 * @param array $overrides Values overriding the default row.
 * @return object Version row.
 */
function toc_fixture_version( $overrides = array() ) {
	return (object) array_merge(
		array(
			'id'               => 17,
			'item_id'          => 41,
			'author_id'        => 7,
			'readiness_status' => 'ready',
		),
		$overrides
	);
}

/**
 * Create an item row for a focused controller case.
 *
 * @param array $overrides Values overriding the default row.
 * @return object Item row.
 */
function toc_fixture_item( $overrides = array() ) {
	return (object) array_merge(
		array(
			'id'        => 41,
			'status'    => 'publish',
			'author_id' => 7,
		),
		$overrides
	);
}

/**
 * Reset every fake boundary for one isolated controller case.
 *
 * @param array $overrides State values overriding fixture defaults.
 */
function toc_fixture_reset( $overrides = array() ) {
	$state = array(
		'routes'              => array(),
		'service_calls'       => array(),
		'version_result'      => toc_fixture_version(),
		'item_results'        => array( toc_fixture_item(), toc_fixture_item() ),
		'item_result_index'   => 0,
		'public_state_result' => array( 'entries' => array() ),
		'editor_state_result' => array( 'state' => 'edit' ),
		'mutation_result'     => array( 'saved' => true ),
		'metadata_decision'   => array( 'allowed' => true ),
		'content_decision'    => array( 'allowed' => true ),
		'policy_calls'        => array(),
		'logged_in'           => true,
		'current_user_id'     => 7,
		'item_edit_allowed'   => false,
		'edit_item_calls'     => array(),
		'editor_allowed'      => false,
		'editor_checks'       => 0,
		'writable_result'     => true,
		'writable_calls'      => array(),
		'share_token_calls'   => array(),
	);

	$GLOBALS['toc_fixture_state'] = array_merge( $state, $overrides );
}

/**
 * Count calls to one named service boundary.
 *
 * @param string $method Service method name.
 * @return int Number of recorded calls.
 */
function toc_fixture_service_call_count( $method ) {
	$count = 0;
	foreach ( $GLOBALS['toc_fixture_state']['service_calls'] as $call ) {
		if ( $method === $call[0] ) {
			++$count;
		}
	}

	return $count;
}

/**
 * Return the service call list for one named boundary.
 *
 * @param string $method Service method name.
 * @return array Recorded service calls.
 */
function toc_fixture_service_calls( $method ) {
	$calls = array();
	foreach ( $GLOBALS['toc_fixture_state']['service_calls'] as $call ) {
		if ( $method === $call[0] ) {
			$calls[] = $call;
		}
	}

	return $calls;
}

/**
 * Return recorded policy calls for one operation.
 *
 * @param string $operation Policy operation name.
 * @return array Recorded policy calls.
 */
function toc_fixture_policy_calls( $operation ) {
	$calls = array();
	foreach ( $GLOBALS['toc_fixture_state']['policy_calls'] as $call ) {
		if ( $operation === $call[0] ) {
			$calls[] = $call;
		}
	}

	return $calls;
}

/**
 * Count only the two service mutation operations.
 *
 * @return int Number of recorded mutation calls.
 */
function toc_fixture_mutation_call_count() {
	return toc_fixture_service_call_count( 'replace_draft' ) + toc_fixture_service_call_count( 'publish' );
}

/**
 * Accumulate an assertion without hiding later finite failures.
 *
 * @param bool   $condition Whether the assertion passed.
 * @param string $message   Failure description.
 */
function toc_fixture_assert( $condition, $message ) {
	++$GLOBALS['toc_fixture_assertions'];
	if ( ! $condition ) {
		$GLOBALS['toc_fixture_failures'][] = $message;
	}
}

/**
 * Assert one finite REST error code and HTTP status.
 *
 * @param mixed       $result  Controller result.
 * @param string|null $code    Expected error code, or null to skip.
 * @param int         $status  Expected HTTP status.
 * @param string      $message Case description.
 */
function toc_fixture_assert_error( $result, $code, $status, $message ) {
	toc_fixture_assert( is_wp_error( $result ), $message . ' returns WP_Error.' );
	if ( ! is_wp_error( $result ) ) {
		return;
	}

	if ( null !== $code ) {
		toc_fixture_assert( $code === $result->get_error_code(), $message . ' has the expected code.' );
	}
	$data = $result->get_error_data();
	toc_fixture_assert( is_array( $data ) && ( $data['status'] ?? null ) === $status, $message . ' has the expected HTTP status.' );
}

/**
 * Build a request with a route version ID and explicit query/body values.
 *
 * @param array $query     Query parameters.
 * @param mixed $body      JSON body parameters.
 * @param int   $version_id Route version ID.
 * @return WP_REST_Request Fixture request.
 */
function toc_fixture_request( $query = array(), $body = array(), $version_id = 17 ) {
	return new WP_REST_Request( array( 'id' => $version_id ), $query, $body );
}

/**
 * Report the measured assertions and concrete failures for this CLI fixture.
 *
 * @param string $mode Fixture mode description.
 * @return void
 */
function toc_fixture_finish( $mode ) {
	foreach ( $GLOBALS['toc_fixture_failures'] as $failure ) {
		fprintf( STDERR, "FAIL: %s\n", $failure );
	}
	if ( ! empty( $GLOBALS['toc_fixture_failures'] ) ) {
		exit( 1 );
	}
	fprintf( STDOUT, "Passed %d %s assertions.\n", $GLOBALS['toc_fixture_assertions'], $mode );
	exit( 0 );
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-contributions.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-tocs-controller.php';

$GLOBALS['toc_fixture_assertions'] = 0;
$GLOBALS['toc_fixture_failures']   = array();
toc_fixture_reset();
$controller = new Free_Library_REST_TOCs_Controller();

if ( 'policy-absent' === $toc_fixture_policy_mode ) {
	$result = $controller->get_toc( toc_fixture_request() );
	toc_fixture_assert_error( $result, 'toc_policy_unavailable', 503, 'Missing metadata policy' );
	toc_fixture_assert( 0 === toc_fixture_service_call_count( 'public_state' ), 'Missing metadata policy prevents public state.' );
	toc_fixture_finish( 'policy-absent' );
}

if ( 'content-policy-absent' === $toc_fixture_policy_mode ) {
	$opaque_entries                                      = array( array( 'opaque_entry_marker' => 'metadata_snapshot' ) );
	$GLOBALS['toc_fixture_state']['public_state_result'] = array( 'entries' => $opaque_entries );
	$result        = $controller->get_toc( toc_fixture_request() );
	$response_data = $result instanceof WP_REST_Response ? $result->get_data() : null;
	toc_fixture_assert( $result instanceof WP_REST_Response && 200 === $result->get_status(), 'Metadata remains available without content policy.' );
	toc_fixture_assert( is_array( $response_data ) && ( $response_data['entries'] ?? null ) === $opaque_entries, 'Missing content policy does not add reader links.' );
	toc_fixture_assert( 1 === count( toc_fixture_policy_calls( 'metadata' ) ) && array() === toc_fixture_policy_calls( 'content' ), 'Missing content policy retains metadata-only authority.' );
	toc_fixture_finish( 'content-policy-absent' );
}

// Routes retain the existing callback, HTTP method, and authority boundaries.
$controller->register_routes();
$route_cases = array(
	'free-library/v1/tocs/entries'                        => array( WP_REST_Server::READABLE, 'find_entries', '__return_true' ),
	'free-library/v1/tocs/versions/(?P<id>[\d]+)'         => array( WP_REST_Server::READABLE, 'get_toc', '__return_true' ),
	'free-library/v1/tocs/versions/(?P<id>[\d]+)/draft'   => array( WP_REST_Server::EDITABLE, 'replace_draft', array( $controller, 'mutation_permissions_check' ) ),
	'free-library/v1/tocs/versions/(?P<id>[\d]+)/publish' => array( WP_REST_Server::CREATABLE, 'publish', array( $controller, 'mutation_permissions_check' ) ),
);
// The route of facts about entries has two handlers; tests/contributions.test.php checks them.
toc_fixture_assert( 5 === count( $GLOBALS['toc_fixture_state']['routes'] ), 'The controller registers exactly five TOC routes.' );
foreach ( $route_cases as $route => $expected ) {
	$handlers = $GLOBALS['toc_fixture_state']['routes'][ $route ] ?? array();
	toc_fixture_assert( 1 === count( $handlers ), $route . ' has one registered endpoint.' );
	if ( 1 !== count( $handlers ) ) {
		continue;
	}
	$endpoint = $handlers[0];
	toc_fixture_assert( $expected[0] === $endpoint['methods'], $route . ' retains its HTTP method.' );
	toc_fixture_assert( array( $controller, $expected[1] ) === $endpoint['callback'], $route . ' retains its callback.' );
	toc_fixture_assert( $expected[2] === $endpoint['permission_callback'], $route . ' retains its permission callback.' );
}

// Version admission precedes context validation and rejects invalid IDs locally.
toc_fixture_reset();
$result = $controller->get_toc( toc_fixture_request( array( 'context' => 'other' ), array(), 0 ) );
toc_fixture_assert_error( $result, 'toc_version_invalid', 400, 'A non-positive version ID' );
toc_fixture_assert( 0 === count( $GLOBALS['toc_fixture_state']['service_calls'] ), 'An invalid version ID does not call the service.' );

toc_fixture_reset();
$version_error                                  = new WP_Error( 'fixture_version_unavailable', 'fixture', array( 'status' => 503 ) );
$GLOBALS['toc_fixture_state']['version_result'] = $version_error;
$result = $controller->get_toc( toc_fixture_request( array( 'context' => array( 'invalid' ) ) ) );
toc_fixture_assert( $version_error === $result, 'The exact version WP_Error is returned before context validation.' );
toc_fixture_assert( array( array( 'get_version_record', array( 17 ) ) ) === $GLOBALS['toc_fixture_state']['service_calls'], 'Version failure is the only service call before context validation.' );

// Missing and empty scalar contexts retain the public-view default.
$default_context_cases = array(
	'missing' => array(),
	'null'    => array( 'context' => null ),
	'empty'   => array( 'context' => '' ),
	'false'   => array( 'context' => false ),
);
foreach ( $default_context_cases as $name => $query ) {
	toc_fixture_reset();
	$result = $controller->get_toc( toc_fixture_request( $query ) );
	toc_fixture_assert( $result instanceof WP_REST_Response && 200 === $result->get_status(), $name . ' context selects the public-view path.' );
	$public_calls = toc_fixture_service_calls( 'public_state' );
	toc_fixture_assert( 1 === count( $public_calls ) && array( 17, '' ) === $public_calls[0][1], $name . ' context reaches public state with the default token.' );
}

toc_fixture_reset(
	array(
		'version_result'      => toc_fixture_version(
			array(
				'item_id'   => 0,
				'author_id' => 7,
			)
		),
		'editor_state_result' => array( 'state' => 'edit' ),
	)
);
$result = $controller->get_toc( toc_fixture_request( array( 'context' => 'EDIT' ) ) );
toc_fixture_assert( array( 'state' => 'edit' ) === $result, 'Sanitized scalar EDIT selects the edit path.' );
toc_fixture_assert( 1 === toc_fixture_service_call_count( 'editor_state' ), 'Sanitized scalar EDIT loads editor state.' );
toc_fixture_assert( 0 === toc_fixture_service_call_count( 'public_state' ), 'Sanitized scalar EDIT does not load public state.' );

$invalid_scalar_contexts = array( 'other', 12, true );
foreach ( $invalid_scalar_contexts as $context ) {
	toc_fixture_reset();
	$result = $controller->get_toc( toc_fixture_request( array( 'context' => $context ) ) );
	toc_fixture_assert_error( $result, 'toc_context_invalid', 400, 'An unsupported scalar context' );
	toc_fixture_assert( array( 'get_version_record', 'get_item_record' ) === array_column( $GLOBALS['toc_fixture_state']['service_calls'], 0 ), 'An unsupported scalar context stops after the version and its work.' );
}

// Arrays and objects must produce one finite 400 without diagnostics or downstream authority calls.
$malformed_contexts = array(
	'array'  => array( 'context' => array( 'unexpected' ) ),
	'object' => array( 'context' => (object) array( 'unexpected' => true ) ),
);
foreach ( $malformed_contexts as $name => $query ) {
	toc_fixture_reset();
	$diagnostics = array();
	$thrown      = null;
	$result      = null;
	set_error_handler(
		static function ( $severity, $message ) use ( &$diagnostics ) {
			$diagnostics[] = array( $severity, $message );
			return true;
		}
	);
	try {
		$result = $controller->get_toc( toc_fixture_request( $query ) );
	} catch ( Throwable $exception ) {
		$thrown = $exception;
	}
	restore_error_handler();
	toc_fixture_assert( null === $thrown, 'A malformed ' . $name . ' context does not throw.' );
	toc_fixture_assert( array() === $diagnostics, 'A malformed ' . $name . ' context emits no PHP diagnostics.' );
	toc_fixture_assert_error( $result ?? null, 'toc_context_invalid', 400, 'A malformed ' . $name . ' context' );
	toc_fixture_assert( array( 'get_version_record', 'get_item_record' ) === array_column( $GLOBALS['toc_fixture_state']['service_calls'], 0 ), 'A malformed ' . $name . ' context stops after the version and its work.' );
	toc_fixture_assert( array() === $GLOBALS['toc_fixture_state']['policy_calls'], 'A malformed ' . $name . ' context makes no policy calls.' );
	toc_fixture_assert( 0 === $GLOBALS['toc_fixture_state']['editor_checks'] && array() === $GLOBALS['toc_fixture_state']['edit_item_calls'], 'A malformed ' . $name . ' context makes no edit-authority calls.' );
}

// Public metadata requires an attached, ready version and a current item record.
$ineligible_versions = array(
	'unattached' => toc_fixture_version( array( 'item_id' => 0 ) ),
	'pending'    => toc_fixture_version( array( 'readiness_status' => 'pending' ) ),
);
foreach ( $ineligible_versions as $name => $version ) {
	toc_fixture_reset( array( 'version_result' => $version ) );
	$result = $controller->get_toc( toc_fixture_request() );
	toc_fixture_assert_error( $result, 'toc_version_not_found', 404, 'An ' . $name . ' version' );
	toc_fixture_assert( 0 === toc_fixture_service_call_count( 'get_item_record' ), 'An ' . $name . ' version does not load an item.' );
	toc_fixture_assert( array() === $GLOBALS['toc_fixture_state']['policy_calls'] && 0 === toc_fixture_service_call_count( 'public_state' ), 'An ' . $name . ' version does not reach policy or public state.' );
}

$missing_item_error = new WP_Error( 'fixture_item_unavailable', 'fixture', array( 'status' => 503 ) );
$missing_item_cases = array(
	'absent item' => array( array( null ), null, 'toc_item_not_found' ),
	'item error'  => array( array( $missing_item_error ), $missing_item_error, null ),
);
foreach ( $missing_item_cases as $name => $case ) {
	toc_fixture_reset( array( 'item_results' => $case[0] ) );
	$result = $controller->get_toc( toc_fixture_request() );
	if ( null === $case[2] ) {
		toc_fixture_assert( $case[1] === $result, 'An exact ' . $name . ' WP_Error is preserved.' );
	} else {
		toc_fixture_assert_error( $result, $case[2], 404, 'An ' . $name );
	}
	toc_fixture_assert( array() === $GLOBALS['toc_fixture_state']['policy_calls'] && 0 === toc_fixture_service_call_count( 'public_state' ), 'An ' . $name . ' stops before policy and public state.' );
}

toc_fixture_reset( array( 'metadata_decision' => array( 'allowed' => false ) ) );
$result = $controller->get_toc( toc_fixture_request() );
toc_fixture_assert_error( $result, 'toc_item_not_found', 404, 'Metadata denial' );
toc_fixture_assert( 1 === count( toc_fixture_policy_calls( 'metadata' ) ) && array() === toc_fixture_policy_calls( 'content' ), 'Metadata denial makes only the metadata decision.' );
toc_fixture_assert( 0 === toc_fixture_service_call_count( 'public_state' ), 'Metadata denial prevents public state.' );

// Unpublished items require a positive owner or editor before metadata policy.
toc_fixture_reset(
	array(
		'item_results'      => array(
			toc_fixture_item(
				array(
					'status'    => 'draft',
					'author_id' => 55,
				)
			),
		),
		'metadata_decision' => array( 'allowed' => true ),
	)
);
$result = $controller->get_toc( toc_fixture_request() );
toc_fixture_assert_error( $result, 'toc_item_not_found', 404, 'An unpublished non-owner' );
toc_fixture_assert( array() === $GLOBALS['toc_fixture_state']['policy_calls'] && 0 === toc_fixture_service_call_count( 'public_state' ), 'An unpublished non-owner stops before policy and public state.' );

$anonymous_owner_cases = array(
	'zero owner'    => toc_fixture_item(
		array(
			'status'    => 'draft',
			'author_id' => 0,
		)
	),
	'missing owner' => (object) array(
		'id'     => 41,
		'status' => 'draft',
	),
);
foreach ( $anonymous_owner_cases as $name => $item ) {
	toc_fixture_reset(
		array(
			'current_user_id'   => 0,
			'item_results'      => array( $item ),
			'metadata_decision' => array( 'allowed' => true ),
		)
	);
	$result = $controller->get_toc( toc_fixture_request() );
	toc_fixture_assert_error( $result, 'toc_item_not_found', 404, 'An anonymous actor with ' . $name );
	toc_fixture_assert( array() === $GLOBALS['toc_fixture_state']['policy_calls'] && 0 === toc_fixture_service_call_count( 'public_state' ), 'An anonymous actor with ' . $name . ' is denied before policy.' );
}

// A positive owner and an editor still need the metadata policy decision.
$unpublished_access_cases = array(
	'positive owner' => array(
		'current_user_id' => 7,
		'editor_allowed'  => false,
		'item'            => toc_fixture_item(
			array(
				'status'    => 'draft',
				'author_id' => 7,
			)
		),
	),
	'editor'         => array(
		'current_user_id' => 7,
		'editor_allowed'  => true,
		'item'            => toc_fixture_item(
			array(
				'status'    => 'draft',
				'author_id' => 55,
			)
		),
	),
);
foreach ( $unpublished_access_cases as $name => $case ) {
	foreach ( array( true, false ) as $metadata_allowed ) {
		toc_fixture_reset(
			array(
				'current_user_id'   => $case['current_user_id'],
				'editor_allowed'    => $case['editor_allowed'],
				'item_results'      => array( $case['item'] ),
				'metadata_decision' => array( 'allowed' => $metadata_allowed ),
			)
		);
		$result = $controller->get_toc( toc_fixture_request() );
		if ( $metadata_allowed ) {
			toc_fixture_assert( $result instanceof WP_REST_Response && 200 === $result->get_status(), 'An unpublished ' . $name . ' can proceed after metadata policy.' );
		} else {
			toc_fixture_assert_error( $result, 'toc_item_not_found', 404, 'Metadata denial for an unpublished ' . $name );
		}
		toc_fixture_assert( 1 === count( toc_fixture_policy_calls( 'metadata' ) ), 'An unpublished ' . $name . ' still requires metadata policy.' );
		toc_fixture_assert( toc_fixture_service_call_count( 'public_state' ) === (int) $metadata_allowed, 'An unpublished ' . $name . ' reaches public state only after policy.' );
	}
}

toc_fixture_reset(
	array(
		'current_user_id' => 0,
		'item_results'    => array( toc_fixture_item( array( 'author_id' => 0 ) ) ),
	)
);
$result = $controller->get_toc( toc_fixture_request() );
toc_fixture_assert( $result instanceof WP_REST_Response && 200 === $result->get_status(), 'A published author-zero item follows metadata policy.' );
toc_fixture_assert( 1 === count( toc_fixture_policy_calls( 'metadata' ) ), 'A published author-zero item reaches metadata policy.' );
toc_fixture_assert( 1 === toc_fixture_service_call_count( 'public_state' ), 'A published author-zero item reaches public state after policy.' );

// An opaque request token reaches metadata, public-state, and content policy unchanged.
$opaque_token   = 'opaque:share+token/unchanged';
$opaque_entries = array( array( 'opaque_entry_marker' => array( 'target_marker' => 4 ) ) );
toc_fixture_reset(
	array(
		'public_state_result' => array( 'entries' => $opaque_entries ),
	)
);
$result         = $controller->get_toc( toc_fixture_request( array( 'share_token' => $opaque_token ) ) );
$metadata_calls = toc_fixture_policy_calls( 'metadata' );
$content_calls  = toc_fixture_policy_calls( 'content' );
$public_calls   = toc_fixture_service_calls( 'public_state' );
toc_fixture_assert( $result instanceof WP_REST_Response && 200 === $result->get_status(), 'A permitted public TOC returns a REST response.' );
toc_fixture_assert( 1 === count( $metadata_calls ) && $opaque_token === $metadata_calls[0][2], 'The opaque token reaches metadata policy unchanged.' );
toc_fixture_assert( 1 === count( $public_calls ) && array( 17, $opaque_token ) === $public_calls[0][1], 'The opaque token reaches public state unchanged.' );
toc_fixture_assert( 1 === count( $content_calls ) && $opaque_token === $content_calls[0][2], 'The opaque token reaches content policy unchanged.' );

// Reader paths are added only for targeted entries after separate content authority.
$reader_entries = array(
	array(
		'id'       => 'Heading',
		'children' => array(
			array(
				'id'     => 'child /?',
				'target' => array( 'page' => 2 ),
			),
		),
	),
	array(
		'id'     => 'Chapter 1',
		'target' => array( 'page' => 1 ),
	),
);
toc_fixture_reset( array( 'public_state_result' => array( 'entries' => $reader_entries ) ) );
$result         = $controller->get_toc( toc_fixture_request() );
$response_data  = $result instanceof WP_REST_Response ? $result->get_data() : null;
$linked_entries = $reader_entries;
$linked_entries[0]['children'][0]['reader_path'] = '/reader/17?toc=child%20%2F%3F';
$linked_entries[1]['reader_path']                = '/reader/17?toc=Chapter%201';
toc_fixture_assert( is_array( $response_data ) && ( $response_data['entries'] ?? null ) === $linked_entries, 'Readable content retains untargeted headings and adds exact encoded reader paths recursively.' );
toc_fixture_assert( 1 === count( toc_fixture_policy_calls( 'content' ) ), 'Reader paths require a separate content decision.' );

// Content denial preserves the metadata entries exactly.
$opaque_entries = array( array( 'opaque_entry_marker' => 'metadata_snapshot' ) );
toc_fixture_reset(
	array(
		'public_state_result' => array( 'entries' => $opaque_entries ),
		'content_decision'    => array( 'allowed' => false ),
	)
);
$result        = $controller->get_toc( toc_fixture_request() );
$response_data = $result instanceof WP_REST_Response ? $result->get_data() : null;
toc_fixture_assert( $result instanceof WP_REST_Response && 200 === $result->get_status(), 'Metadata remains available when content access is denied.' );
toc_fixture_assert( is_array( $response_data ) && ( $response_data['entries'] ?? null ) === $opaque_entries, 'Content denial preserves the metadata entries unchanged.' );
toc_fixture_assert( 1 === count( toc_fixture_policy_calls( 'content' ) ), 'Nonempty entries receive a separate content decision.' );

toc_fixture_reset( array( 'public_state_result' => array( 'entries' => array() ) ) );
$result = $controller->get_toc( toc_fixture_request() );
toc_fixture_assert( $result instanceof WP_REST_Response && 200 === $result->get_status(), 'An empty public TOC returns its metadata response.' );
toc_fixture_assert( 1 === toc_fixture_service_call_count( 'get_item_record' ), 'An empty public TOC skips the second item lookup.' );
toc_fixture_assert( array() === toc_fixture_policy_calls( 'content' ), 'An empty public TOC skips content authority.' );

$second_item_error = new WP_Error( 'fixture_second_item_unavailable', 'fixture', array( 'status' => 503 ) );
toc_fixture_reset(
	array(
		'item_results'        => array( toc_fixture_item(), $second_item_error ),
		'public_state_result' => array( 'entries' => $opaque_entries ),
	)
);
$result        = $controller->get_toc( toc_fixture_request() );
$response_data = $result instanceof WP_REST_Response ? $result->get_data() : null;
toc_fixture_assert( $result instanceof WP_REST_Response && 200 === $result->get_status(), 'A failed second item lookup retains the metadata response.' );
toc_fixture_assert( is_array( $response_data ) && ( $response_data['entries'] ?? null ) === $opaque_entries, 'A failed second item lookup leaves metadata entries unchanged.' );
toc_fixture_assert( 2 === toc_fixture_service_call_count( 'get_item_record' ) && array() === toc_fixture_policy_calls( 'content' ), 'A failed second item lookup suppresses content authority.' );

// Edit access covers unattached uploader/editor rules and attached item authority.
toc_fixture_reset(
	array(
		'version_result'      => toc_fixture_version(
			array(
				'item_id'   => 0,
				'author_id' => 7,
			)
		),
		'editor_state_result' => array( 'editor_marker' => true ),
	)
);
$result = $controller->get_toc( toc_fixture_request( array( 'context' => 'edit' ) ) );
toc_fixture_assert( array( 'editor_marker' => true ) === $result, 'An unattached version uploader may open editor state.' );
toc_fixture_assert( 1 === toc_fixture_service_call_count( 'editor_state' ) && 0 === toc_fixture_service_call_count( 'get_item_record' ), 'An unattached uploader reaches editor state without item lookup.' );

toc_fixture_reset(
	array(
		'version_result' => toc_fixture_version(
			array(
				'item_id'   => 0,
				'author_id' => 55,
			)
		),
	)
);
$result = $controller->get_toc( toc_fixture_request( array( 'context' => 'edit' ) ) );
toc_fixture_assert_error( $result, 'toc_edit_forbidden', 403, 'An unattached non-uploader' );
toc_fixture_assert( 0 === toc_fixture_service_call_count( 'editor_state' ), 'An unattached non-uploader does not load editor state.' );

toc_fixture_reset(
	array(
		'version_result' => toc_fixture_version(
			array(
				'item_id'   => 0,
				'author_id' => 55,
			)
		),
		'editor_allowed' => true,
	)
);
$result = $controller->get_toc( toc_fixture_request( array( 'context' => 'edit' ) ) );
toc_fixture_assert( array( 'state' => 'edit' ) === $result, 'An unattached editor may open editor state.' );
toc_fixture_assert( 1 === toc_fixture_service_call_count( 'editor_state' ), 'An unattached editor reaches editor state.' );

foreach ( array( false, true ) as $allowed ) {
	$item = toc_fixture_item( array( 'status' => 'draft' ) );
	toc_fixture_reset(
		array(
			'version_result'    => toc_fixture_version(),
			'item_results'      => array( $item ),
			'item_edit_allowed' => $allowed,
		)
	);
	$result = $controller->get_toc( toc_fixture_request( array( 'context' => 'edit' ) ) );
	if ( $allowed ) {
		toc_fixture_assert( array( 'state' => 'edit' ) === $result, 'An attached item editor may open editor state.' );
		toc_fixture_assert( 1 === toc_fixture_service_call_count( 'editor_state' ), 'An attached item editor reaches editor state.' );
	} else {
		toc_fixture_assert_error( $result, 'toc_edit_forbidden', 403, 'An attached non-editor' );
		toc_fixture_assert( 0 === toc_fixture_service_call_count( 'editor_state' ), 'An attached non-editor does not load editor state.' );
	}
	toc_fixture_assert( 1 === count( $GLOBALS['toc_fixture_state']['edit_item_calls'] ) && $item === $GLOBALS['toc_fixture_state']['edit_item_calls'][0], 'Attached edit authority receives the exact item row.' );
}

$edit_errors = array(
	'version' => array( 'version_result', new WP_Error( 'fixture_edit_version_error', 'fixture', array( 'status' => 503 ) ) ),
	'item'    => array( 'item_results', array( new WP_Error( 'fixture_edit_item_error', 'fixture', array( 'status' => 503 ) ) ) ),
);
foreach ( $edit_errors as $name => $case ) {
	$edit_error_object     = is_array( $case[1] ) ? $case[1][0] : $case[1];
	$overrides             = array( 'version_result' => toc_fixture_version() );
	$overrides[ $case[0] ] = $case[1];
	toc_fixture_reset( $overrides );
	$result = $controller->get_toc( toc_fixture_request( array( 'context' => 'edit' ) ) );
	toc_fixture_assert( $edit_error_object === $result, 'The exact edit ' . $name . ' WP_Error is preserved.' );
}

$editor_state_error = new WP_Error( 'fixture_editor_state_error', 'fixture', array( 'status' => 503 ) );
toc_fixture_reset(
	array(
		'version_result'      => toc_fixture_version(
			array(
				'item_id'   => 0,
				'author_id' => 7,
			)
		),
		'editor_state_result' => $editor_state_error,
	)
);
$result = $controller->get_toc( toc_fixture_request( array( 'context' => 'edit' ) ) );
toc_fixture_assert( $editor_state_error === $result, 'The exact editor-state WP_Error is preserved.' );

// Mutation permission checks stop before mutations and require attached writability.
toc_fixture_reset( array( 'logged_in' => false ) );
$result = $controller->mutation_permissions_check( toc_fixture_request() );
toc_fixture_assert_error( $result, 'rest_not_logged_in', 401, 'A logged-out mutation permission check' );
toc_fixture_assert( array() === $GLOBALS['toc_fixture_state']['service_calls'], 'A logged-out mutation permission check precedes service access.' );

toc_fixture_reset(
	array(
		'version_result' => toc_fixture_version(
			array(
				'item_id'   => 0,
				'author_id' => 7,
			)
		),
	)
);
$result = $controller->mutation_permissions_check( toc_fixture_request() );
toc_fixture_assert( true === $result, 'An unattached uploader passes mutation permission.' );
toc_fixture_assert( array() === $GLOBALS['toc_fixture_state']['writable_calls'], 'An unattached uploader does not call the writable helper.' );
toc_fixture_assert( 0 === toc_fixture_service_call_count( 'get_item_record' ) && 0 === toc_fixture_mutation_call_count(), 'Unattached permission does not read an item or mutate TOC state.' );

toc_fixture_reset( array( 'item_edit_allowed' => false ) );
$result = $controller->mutation_permissions_check( toc_fixture_request() );
toc_fixture_assert_error( $result, 'toc_edit_forbidden', 403, 'An attached item edit denial' );
toc_fixture_assert( array() === $GLOBALS['toc_fixture_state']['writable_calls'], 'An attached edit denial stops before writable authority.' );
toc_fixture_assert( 0 === toc_fixture_mutation_call_count(), 'An attached edit denial does not mutate TOC state.' );

toc_fixture_reset( array( 'item_edit_allowed' => true ) );
$result = $controller->mutation_permissions_check( toc_fixture_request() );
toc_fixture_assert( true === $result, 'An attached editor passes mutation permission when the item is writable.' );
toc_fixture_assert( array( 41 ) === $GLOBALS['toc_fixture_state']['writable_calls'], 'Writable authority receives the exact attached item ID.' );
toc_fixture_assert( 0 === toc_fixture_mutation_call_count(), 'A successful permission check does not mutate TOC state.' );

$writable_error = new WP_Error( 'fixture_not_writable', 'fixture', array( 'status' => 423 ) );
toc_fixture_reset(
	array(
		'item_edit_allowed' => true,
		'writable_result'   => $writable_error,
	)
);
$result = $controller->mutation_permissions_check( toc_fixture_request() );
toc_fixture_assert( $writable_error === $result, 'An attached writable WP_Error is propagated exactly.' );
toc_fixture_assert( array( 41 ) === $GLOBALS['toc_fixture_state']['writable_calls'], 'Writable failure follows the exact item ID check.' );
toc_fixture_assert( 0 === toc_fixture_mutation_call_count(), 'Writable failure does not mutate TOC state.' );

// Draft replacement validates its closed transport before dispatching exact raw values.
$valid_entries                        = array( array( 'opaque_entry_marker' => array( 'opaque_target_marker' => 5 ) ) );
$valid_draft_body                     = array(
	'expected_revision' => 0,
	'source_kind'       => 'manual',
	'entries'           => $valid_entries,
);
$invalid_draft_cases                  = array();
$invalid_body                         = $valid_draft_body;
$invalid_body['unexpected']           = true;
$invalid_draft_cases['unknown field'] = array( $invalid_body, 'toc_request_invalid' );
foreach ( array( 'missing', 'string', 'float', 'boolean', 'null', 'negative' ) as $name ) {
	$body = $valid_draft_body;
	if ( 'missing' === $name ) {
		unset( $body['expected_revision'] );
	} elseif ( 'string' === $name ) {
		$body['expected_revision'] = '0';
	} elseif ( 'float' === $name ) {
		$body['expected_revision'] = 0.0;
	} elseif ( 'boolean' === $name ) {
		$body['expected_revision'] = false;
	} elseif ( 'null' === $name ) {
		$body['expected_revision'] = null;
	} else {
		$body['expected_revision'] = -1;
	}
	$invalid_draft_cases[ $name . ' revision' ] = array( $body, 'toc_revision_invalid' );
}
foreach ( array( 'unsupported', 1, null ) as $source_kind ) {
	$body                = $valid_draft_body;
	$body['source_kind'] = $source_kind;
	$invalid_draft_cases[ 'invalid source kind ' . ( is_scalar( $source_kind ) ? (string) $source_kind : 'null' ) ] = array( $body, 'toc_source_kind_invalid' );
}
$body = $valid_draft_body;
unset( $body['entries'] );
$invalid_draft_cases['missing entries']    = array( $body, 'toc_entries_invalid' );
$body                                      = $valid_draft_body;
$body['entries']                           = 'not-an-array';
$invalid_draft_cases['non-array entries']  = array( $body, 'toc_entries_invalid' );
$body                                      = $valid_draft_body;
$body['warnings']                          = 'not-an-array';
$invalid_draft_cases['non-array warnings'] = array( $body, 'toc_warnings_invalid' );

foreach ( $invalid_draft_cases as $name => $case ) {
	toc_fixture_reset();
	$result = $controller->replace_draft( toc_fixture_request( array(), $case[0] ) );
	toc_fixture_assert_error( $result, $case[1], 400, 'Invalid draft ' . $name );
	toc_fixture_assert( 0 === toc_fixture_mutation_call_count(), 'Invalid draft ' . $name . ' does not dispatch a mutation.' );
}

$draft_success_cases = array(
	'manual with warnings'       => array( 0, 'manual', $valid_entries, array( 'opaque_warning_marker' => true ) ),
	'pdf agent without warnings' => array( 4, 'pdf_agent', $valid_entries, array() ),
);
foreach ( $draft_success_cases as $name => $case ) {
	$body = array(
		'expected_revision' => $case[0],
		'source_kind'       => $case[1],
		'entries'           => $case[2],
	);
	if ( 'manual with warnings' === $name ) {
		$body['warnings'] = $case[3];
	}
	toc_fixture_reset();
	$result = $controller->replace_draft( toc_fixture_request( array(), $body ) );
	toc_fixture_assert( $result instanceof WP_REST_Response && 200 === $result->get_status(), 'Valid ' . $name . ' draft returns HTTP 200.' );
	$calls = toc_fixture_service_calls( 'replace_draft' );
	toc_fixture_assert( 1 === count( $calls ), 'Valid ' . $name . ' draft dispatches once.' );
	$expected_warnings = $case[3];
	toc_fixture_assert( array( 17, $case[0], $case[1], $case[2], $expected_warnings, 7 ) === ( $calls[0][1] ?? null ), 'Valid ' . $name . ' draft preserves exact dispatch arguments.' );
	$GLOBALS['toc_fixture_state']['mutation_result'] = new WP_Error( 'fixture_draft_service_error', 'fixture', array( 'status' => 409 ) );
	$service_error                                   = $GLOBALS['toc_fixture_state']['mutation_result'];
	$error_result                                    = $controller->replace_draft( toc_fixture_request( array(), $body ) );
	toc_fixture_assert( $service_error === $error_result, 'A draft service WP_Error is returned by identity.' );
}

// Publication accepts only a closed object with one exact positive integer revision.
$valid_publish_body     = array( 'expected_revision' => 3 );
$invalid_publish_bodies = array(
	'missing revision'  => array(),
	'string revision'   => array( 'expected_revision' => '3' ),
	'float revision'    => array( 'expected_revision' => 3.0 ),
	'boolean revision'  => array( 'expected_revision' => true ),
	'null revision'     => array( 'expected_revision' => null ),
	'zero revision'     => array( 'expected_revision' => 0 ),
	'negative revision' => array( 'expected_revision' => -1 ),
	'extra field'       => array(
		'expected_revision' => 3,
		'unexpected'        => true,
	),
);
foreach ( $invalid_publish_bodies as $name => $body ) {
	toc_fixture_reset();
	$result = $controller->publish( toc_fixture_request( array(), $body ) );
	toc_fixture_assert_error( $result, 'toc_request_invalid', 400, 'Invalid publish ' . $name );
	toc_fixture_assert( 0 === toc_fixture_mutation_call_count(), 'Invalid publish ' . $name . ' does not dispatch a mutation.' );
}

// Both mutation handlers keep their shared JSON-object guard and body-params fallback.
$malformed_bodies = array(
	'non-array JSON body'  => false,
	'object JSON body'     => (object) array( 'expected_revision' => 3 ),
	'sequential JSON list' => array( array( 'expected_revision' => 3 ) ),
);
foreach ( array( 'replace_draft', 'publish' ) as $method ) {
	foreach ( $malformed_bodies as $name => $body ) {
		toc_fixture_reset();
		$result = $controller->{$method}( toc_fixture_request( array(), $body ) );
		toc_fixture_assert_error( $result, 'toc_request_invalid', 400, $method . ' rejects a ' . $name );
		toc_fixture_assert( 0 === toc_fixture_mutation_call_count(), $method . ' does not dispatch a ' . $name . '.' );
	}

	toc_fixture_reset();
	$result = $controller->{$method}( new TOC_Body_Params_Only_Request( array( 'id' => 17 ), false ) );
	toc_fixture_assert_error( $result, 'toc_request_invalid', 400, $method . ' guards the body-params fallback.' );
	toc_fixture_assert( 0 === toc_fixture_mutation_call_count(), $method . ' does not dispatch an invalid body-params fallback.' );
}

toc_fixture_reset();
$result = $controller->replace_draft( toc_fixture_request( array(), array() ) );
toc_fixture_assert_error( $result, 'toc_revision_invalid', 400, 'An empty draft object retains field-level revision validation' );
toc_fixture_assert( 0 === toc_fixture_mutation_call_count(), 'An empty draft object does not dispatch a mutation.' );

toc_fixture_reset();
$result = $controller->publish( toc_fixture_request( array(), array() ) );
toc_fixture_assert_error( $result, 'toc_request_invalid', 400, 'An empty publish object retains field-level request validation' );
toc_fixture_assert( 0 === toc_fixture_mutation_call_count(), 'An empty publish object does not dispatch a mutation.' );

toc_fixture_reset();
$result = $controller->publish( toc_fixture_request( array(), $valid_publish_body ) );
toc_fixture_assert( $result instanceof WP_REST_Response && 200 === $result->get_status(), 'A valid publish request returns HTTP 200.' );
$publish_calls = toc_fixture_service_calls( 'publish' );
toc_fixture_assert( 1 === count( $publish_calls ), 'A valid publish request dispatches once.' );
toc_fixture_assert( array( 17, 3, 7 ) === ( $publish_calls[0][1] ?? null ), 'A valid publish request preserves exact dispatch arguments.' );

$publish_error = new WP_Error( 'fixture_publish_service_error', 'fixture', array( 'status' => 409 ) );
toc_fixture_reset( array( 'mutation_result' => $publish_error ) );
$result = $controller->publish( toc_fixture_request( array(), $valid_publish_body ) );
toc_fixture_assert( $publish_error === $result, 'A publish service WP_Error is returned by identity.' );

toc_fixture_finish( 'version-TOC REST controller' );

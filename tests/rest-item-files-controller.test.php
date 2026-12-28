<?php

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['item_file_routes']            = array();
$GLOBALS['item_file_service_calls']     = array();
$GLOBALS['item_file_service_error']     = null;
$GLOBALS['item_file_invalid_body_mode'] = false;
$GLOBALS['item_file_logged_in']         = true;
$GLOBALS['item_file_edit_allowed']      = true;

class WP_Error {
	private $code;
	private $message;
	private $data;
	public function __construct( $code, $message = '', $data = null ) { $this->code = $code; $this->message = $message; $this->data = $data; }
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = '' ) { unset( $domain ); return $text; }
function is_user_logged_in() { return $GLOBALS['item_file_logged_in']; }
function get_current_user_id() { return 7; }
function free_library_assert_item_library_writable( $item_id ) { unset( $item_id ); return true; }
function free_library_user_can_edit_item( $item_id, $params = array(), $actor_id = 0 ) {
	unset( $item_id, $params );
	return $GLOBALS['item_file_edit_allowed'] && 7 === (int) $actor_id;
}
function free_library_get_item_for_permissions( $item_id ) { return (object) array( 'id' => $item_id ); }
/** Works above 900 are out of reach of the account (ADR-0220). */
final class Free_Library_Policy_Service {
	public static function conceals_item( $item, int $user = 0 ): bool { unset( $user ); return $item->id > 900; }
}
function register_rest_route( $namespace, $route, $handlers ) {
	$GLOBALS['item_file_routes'][ $namespace . $route ] = $handlers;
}
if ( ! function_exists( 'rest_sanitize_boolean' ) ) {
	/**
	 * Match WordPress boolean coercion when the real core helper is absent.
	 *
	 * @param mixed $value Raw request flag.
	 * @return bool
	 */
	function rest_sanitize_boolean( $value ) {
		if ( is_string( $value ) ) {
			$value = strtolower( $value );
			if ( in_array( $value, array( 'false', '0' ), true ) ) {
				$value = false;
			}
		}
		return (bool) $value;
	}
}

class WP_REST_Server {
	const CREATABLE = 'POST';
	const READABLE = 'GET';
}
class WP_REST_Response {
	private $data;
	private $status;
	public function __construct( $data = null, $status = 200 ) { $this->data = $data; $this->status = $status; }
	public function get_data() { return $this->data; }
	public function get_status() { return $this->status; }
}
class WP_REST_Request {
	private $route_params;
	private $query_params;
	private $json_params;
	public function __construct( $route_params = array(), $query_params = array(), $json_params = array() ) {
		$this->route_params = $route_params;
		$this->query_params = $query_params;
		$this->json_params = $json_params;
	}
	public function get_param( $name ) {
		if ( array_key_exists( $name, $this->json_params ) ) return $this->json_params[ $name ];
		if ( array_key_exists( $name, $this->query_params ) ) return $this->query_params[ $name ];
		return $this->route_params[ $name ] ?? null;
	}
	/** Get the configured JSON request body. */
	public function get_json_params() {
		if ( $GLOBALS['item_file_invalid_body_mode'] ) {
			return false;
		}
		return $this->json_params;
	}
	/** Get the configured form request body. */
	public function get_body_params() {
		if ( $GLOBALS['item_file_invalid_body_mode'] ) {
			return false;
		}
		return array();
	}
}
class Free_Library_REST_API {
	public static function instance() { return new self(); }
	public function get_namespace() { return 'free-library/v1'; }
}
class Free_Library_Item_File_Service {
	public function __call( $method, $arguments ) {
		$GLOBALS['item_file_service_calls'][] = array( $method, $arguments );
		if ( null !== $GLOBALS['item_file_service_error'] ) {
			return $GLOBALS['item_file_service_error'];
		}
		return array( 'method' => $method, 'arguments' => $arguments );
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-item-files-controller.php';

$assertions = 0;
function item_file_assert( $condition, $message ) {
	global $assertions;
	++$assertions;
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

$controller = new Free_Library_REST_Item_Files_Controller();
$controller->register_routes();
$trash_route = 'free-library/v1/items/(?P<id>[\d]+)/files/trash';
item_file_assert( isset( $GLOBALS['item_file_routes'][ $trash_route ] ) && 2 === count( $GLOBALS['item_file_routes'][ $trash_route ] ), 'Trash path should register GET and POST endpoints.' );

$expected_routes = array(
	'rename'        => array( 'files/rename', 'rename_file', 'POST' ),
	'replace_pdf'   => array( 'files/replace-pdf', 'replace_pdf', 'POST' ),
	'rollback_pdf'  => array( 'files/rollback-pdf', 'rollback_pdf', 'POST' ),
	'attach_epub'   => array( 'files/attach-epub', 'attach_epub', 'POST' ),
	'trash'         => array( 'files/trash', 'trash_file', 'POST' ),
	'list'          => array( 'files/trash', 'list_trash', 'GET' ),
	'restore'       => array( 'files/restore', 'restore_file', 'POST' ),
	'purge'         => array( 'files/purge', 'purge_file', 'POST' ),
	'replace_epub'  => array( 'files/replace-epub', 'replace_epub', 'POST' ),
	'rollback_epub' => array( 'files/rollback-epub', 'rollback_epub', 'POST' ),
	'withdraw'      => array( 'files/withdraw', 'withdraw_file', 'POST' ),
	'reinstate'     => array( 'files/reinstate', 'reinstate_file', 'POST' ),
);
foreach ( $expected_routes as $route_case ) {
	$route_key = 'free-library/v1/items/(?P<id>[\d]+)/' . $route_case[0];
	item_file_assert( isset( $GLOBALS['item_file_routes'][ $route_key ] ), $route_case[0] . ' route should be registered.' );
	$matching_endpoint = null;
	foreach ( $GLOBALS['item_file_routes'][ $route_key ] as $endpoint ) {
		if ( $route_case[2] === $endpoint['methods'] ) $matching_endpoint = $endpoint;
	}
	item_file_assert( is_array( $matching_endpoint ), $route_case[0] . ' route should register the expected HTTP method.' );
	item_file_assert( array( $controller, 'edit_permissions_check' ) === $matching_endpoint['permission_callback'], $route_case[0] . ' route must use the canonical item-edit permission callback.' );
	item_file_assert( array( $controller, $route_case[1] ) === $matching_endpoint['callback'], $route_case[0] . ' route should dispatch to its dedicated callback.' );
}

$permission_request = new WP_REST_Request( array( 'id' => 42 ) );
item_file_assert( true === $controller->edit_permissions_check( $permission_request ), 'An editable Library item should pass the common route gate.' );
$GLOBALS['item_file_logged_in'] = false;
item_file_assert( is_wp_error( $controller->edit_permissions_check( $permission_request ) ), 'Unauthenticated file reads and writes should fail the common route gate.' );
$GLOBALS['item_file_logged_in'] = true;
$GLOBALS['item_file_edit_allowed'] = false;
item_file_assert( is_wp_error( $controller->edit_permissions_check( $permission_request ) ), 'A non-editor should fail the common route gate.' );
$hidden_request = new WP_REST_Request( array( 'id' => 901 ) );
item_file_assert( array( 'rest_forbidden', 'rest_item_not_found' ) === array( $controller->edit_permissions_check( $permission_request )->get_error_code(), $controller->edit_permissions_check( $hidden_request )->get_error_code() ), 'A work out of reach is refused as if it were not there.' );
$GLOBALS['item_file_edit_allowed'] = true;

$commands = array(
	array(
		'rename_file',
		'preview_rename',
		'execute_rename',
		array( 'opaque_rename_marker' => 'rename-original' ),
	),
	array(
		'replace_pdf',
		'preview_replace',
		'execute_replace',
		array(
			'opaque_replace_pdf_marker' => array( 'nested' => 'replace-pdf-original' ),
		),
	),
	array(
		'rollback_pdf',
		'preview_rollback',
		'execute_rollback',
		array(
			'opaque_rollback_pdf_marker' => array( 'count' => 3 ),
		),
	),
	array(
		'attach_epub',
		'preview_attach_epub',
		'execute_attach_epub',
		array( 'opaque_attach_epub_marker' => true ),
	),
	array(
		'trash_file',
		'preview_trash',
		'execute_trash',
		array(
			'version_id'        => 12,
			'expected_revision' => 4,
			'idempotency_key'   => 'test-key-00000001',
		),
	),
	array(
		'restore_file',
		'preview_restore',
		'execute_restore',
		array(
			'version_id'        => 12,
			'expected_revision' => 4,
			'idempotency_key'   => 'test-key-00000001',
		),
	),
	array(
		'purge_file',
		'preview_purge',
		'execute_purge',
		array(
			'version_id'        => 12,
			'expected_revision' => 4,
			'idempotency_key'   => 'test-key-00000001',
		),
	),
	array(
		'replace_epub',
		'preview_replace_epub',
		'execute_replace_epub',
		array(
			'old_version_id'    => 12,
			'staged_version_id' => 13,
			'expected_revision' => 4,
			'idempotency_key'   => 'test-key-00000001',
			'expected_sha256'   => str_repeat( 'a', 64 ),
			'retention_days'    => null,
		),
	),
	array(
		'rollback_epub',
		'preview_rollback_epub',
		'execute_rollback_epub',
		array(
			'replacement_version_id' => 13,
			'expected_revision'      => 4,
			'idempotency_key'        => 'test-key-00000001',
		),
	),
	array(
		'withdraw_file',
		'preview_withdraw',
		'execute_withdraw',
		array(
			'version_id'        => 12,
			'expected_revision' => 4,
			'idempotency_key'   => 'test-key-00000001',
		),
	),
	array(
		'reinstate_file',
		'preview_reinstate',
		'execute_reinstate',
		array(
			'version_id'        => 12,
			'expected_revision' => 5,
			'idempotency_key'   => 'test-key-00000002',
		),
	),
);
foreach ( $commands as $command ) {
	foreach ( array( true, false ) as $dry_run ) {
		$case            = $command[0] . ( $dry_run ? ' preview' : ' execution' );
		$request_body    = $command[3] + array( 'dry_run' => $dry_run );
		$request         = new WP_REST_Request( array( 'id' => 42 ), array(), $request_body );
		$calls_before    = count( $GLOBALS['item_file_service_calls'] );
		$result          = $controller->{$command[0]}( $request );
		$call            = end( $GLOBALS['item_file_service_calls'] );
		$expected_method = $dry_run ? $command[1] : $command[2];
		item_file_assert( $result instanceof WP_REST_Response && 200 === $result->get_status(), $case . ' should return a service response.' );
		item_file_assert( $call[0] === $expected_method, $case . ' should select the configured service method.' );
		item_file_assert( array( 42, $command[3], 7 ) === $call[1], $case . ' should preserve item, original body, and actor routing.' );
		item_file_assert( count( $GLOBALS['item_file_service_calls'] ) === $calls_before + 1, $case . ' should make exactly one service call.' );

		$service_error                      = new WP_Error( 'item_file_injected_service_error', 'Injected service failure', array( 'status' => 409 ) );
		$GLOBALS['item_file_service_error'] = $service_error;
		$calls_before_error                 = count( $GLOBALS['item_file_service_calls'] );
		$error_result                       = $controller->{$command[0]}( new WP_REST_Request( array( 'id' => 42 ), array(), $request_body ) );
		$GLOBALS['item_file_service_error'] = null;
		$error_call                         = end( $GLOBALS['item_file_service_calls'] );
		item_file_assert( $error_result === $service_error, $case . ' should return the exact service WP_Error.' );
		item_file_assert( count( $GLOBALS['item_file_service_calls'] ) === $calls_before_error + 1, $case . ' service error should still record exactly one service call.' );
		item_file_assert( $error_call[0] === $expected_method && array( 42, $command[3], 7 ) === $error_call[1], $case . ' service error should preserve method and routed arguments.' );

		$GLOBALS['item_file_invalid_body_mode'] = true;
		$calls_before_invalid_body              = count( $GLOBALS['item_file_service_calls'] );
		$invalid_body_result                    = $controller->{$command[0]}( new WP_REST_Request( array( 'id' => 42 ), array(), $request_body ) );
		$GLOBALS['item_file_invalid_body_mode'] = false;
		item_file_assert( is_wp_error( $invalid_body_result ) && 'item_file_invalid_body' === $invalid_body_result->get_error_code(), $case . ' should reject non-array body accessors.' );
		item_file_assert( count( $GLOBALS['item_file_service_calls'] ) === $calls_before_invalid_body, $case . ' invalid body should not dispatch to the service.' );
	}
}
foreach ( $commands as $command ) {
	$payload    = $command[3];
	$calls_pre  = count( $GLOBALS['item_file_service_calls'] );
	$absent     = $controller->{$command[0]}( new WP_REST_Request( array( 'id' => 42 ), array(), $payload ) );
	$absent_call = end( $GLOBALS['item_file_service_calls'] );
	item_file_assert( $absent instanceof WP_REST_Response && 200 === $absent->get_status(), $command[0] . ' without dry_run should return a service response.' );
	item_file_assert( $command[2] === $absent_call[0], $command[0] . ' without dry_run should execute.' );
	item_file_assert( array( 42, $payload, 7 ) === $absent_call[1], $command[0] . ' without dry_run should preserve the body and actor.' );
	item_file_assert( count( $GLOBALS['item_file_service_calls'] ) === $calls_pre + 1, $command[0] . ' without dry_run should make one service call.' );
}

foreach ( array( true, false ) as $parameter_flag ) {
	$request                       = new class( array( 'id' => 42 ), array(), array( 'opaque_rename_marker' => 'parameter-flag' ) + array( 'dry_run' => ! $parameter_flag ) ) extends WP_REST_Request {
		/**
		 * Controlled boolean parameter flag.
		 *
		 * @var mixed
		 */
		public mixed $item_file_param_flag = null;

		/**
		 * Keep route lookup while returning the controlled parameter flag.
		 *
		 * @param string $name Requested parameter name.
		 * @return mixed
		 */
		public function get_param( $name ) {
			return 'dry_run' === $name ? $this->item_file_param_flag : parent::get_param( $name );
		}
	};
	$request->item_file_param_flag = $parameter_flag;
	$calls_before                  = count( $GLOBALS['item_file_service_calls'] );
	$result                        = $controller->rename_file( $request );
	$call                          = end( $GLOBALS['item_file_service_calls'] );
	$expected_method               = $parameter_flag ? 'preview_rename' : 'execute_rename';
	$case                          = 'boolean ' . ( $parameter_flag ? 'true' : 'false' ) . ' parameter';
	item_file_assert( $result instanceof WP_REST_Response && 200 === $result->get_status(), $case . ' should return a service response.' );
	item_file_assert( $call[0] === $expected_method, $case . ' should select the matching service method.' );
	item_file_assert( array( 42, array( 'opaque_rename_marker' => 'parameter-flag' ), 7 ) === $call[1], $case . ' should preserve the body and actor without forwarding dry_run.' );
	item_file_assert( count( $GLOBALS['item_file_service_calls'] ) === $calls_before + 1, $case . ' should make one service call.' );
}

$invalid_dry_run_cases = array(
	'null'            => null,
	'empty-array'     => array(),
	'nonempty-array'  => array( false ),
	'integer-zero'    => 0,
	'integer-one'     => 1,
	'float-zero'      => 0.0,
	'float-nonzero'   => 1.25,
	'empty-string'    => '',
	'string-zero'     => '0',
	'string-one'      => '1',
	'string-true'     => 'true',
	'string-false'    => 'false',
	'uppercase-false' => 'FALSE',
	'mixedcase-false' => 'FaLsE',
	'untrimmed-false' => ' false ',
	'string-off'      => 'off',
	'string-no'       => 'no',
	'unknown-string'  => 'not-a-boolean',
	'object'          => new stdClass(),
);
foreach ( $commands as $command ) {
	foreach ( $invalid_dry_run_cases as $dry_run_case => $invalid_dry_run ) {
		$payload      = $command[3];
		$calls_before = count( $GLOBALS['item_file_service_calls'] );
		$request      = new WP_REST_Request( array( 'id' => 42 ), array(), $payload + array( 'dry_run' => $invalid_dry_run ) );
		$result       = $controller->{$command[0]}( $request );
		$case         = $command[0] . ' with JSON dry_run ' . $dry_run_case;
		item_file_assert( is_wp_error( $result ), $case . ' should be rejected.' );
		item_file_assert( 'item_file_invalid_dry_run' === $result->get_error_code(), $case . ' should report the dedicated dry_run error.' );
		item_file_assert( 400 === $result->get_error_data()['status'], $case . ' should return 400.' );
		item_file_assert( count( $GLOBALS['item_file_service_calls'] ) === $calls_before, $case . ' must not call the service.' );
	}
}

foreach ( array( array(), 'false', 'true', 0, 1, new stdClass() ) as $invalid_param_flag ) {
	$request = new class( array( 'id' => 42 ), array(), array( 'opaque_rename_marker' => 'parameter-invalid' ) ) extends WP_REST_Request {
		/**
		 * Controlled invalid parameter flag.
		 *
		 * @var mixed
		 */
		public mixed $item_file_param_flag = null;

		/**
		 * Keep route lookup while returning the controlled parameter flag.
		 *
		 * @param string $name Requested parameter name.
		 * @return mixed
		 */
		public function get_param( $name ) {
			return 'dry_run' === $name ? $this->item_file_param_flag : parent::get_param( $name );
		}
	};
	$request->item_file_param_flag = $invalid_param_flag;
	$calls_before                  = count( $GLOBALS['item_file_service_calls'] );
	$result                        = $controller->purge_file( $request );
	item_file_assert( is_wp_error( $result ) && 'item_file_invalid_dry_run' === $result->get_error_code() && 400 === $result->get_error_data()['status'], 'A non-boolean parameter dry_run must be rejected with 400.' );
	item_file_assert( count( $GLOBALS['item_file_service_calls'] ) === $calls_before, 'A non-boolean parameter dry_run must not call the service.' );
}

$list_result = $controller->list_trash( new WP_REST_Request( array( 'id' => 42 ) ) );
$list_call = end( $GLOBALS['item_file_service_calls'] );
item_file_assert( $list_result instanceof WP_REST_Response && 'list_trash' === $list_call[0], 'Trash read should call the service list method.' );
item_file_assert( array( 42, 7, 50, 0 ) === $list_call[1], 'Trash read should default to a bounded page of 50 at offset zero.' );
$list_result = $controller->list_trash( new WP_REST_Request( array( 'id' => 42 ), array( 'limit' => '100', 'offset' => '21' ) ) );
$list_call = end( $GLOBALS['item_file_service_calls'] );
item_file_assert( array( 42, 7, 100, 21 ) === $list_call[1], 'Trash read should forward validated limit and offset.' );
$calls_before_invalid_page = count( $GLOBALS['item_file_service_calls'] );
foreach ( array( array( 'limit' => '0' ), array( 'limit' => '101' ), array( 'limit' => '1.5' ), array( 'offset' => '-1' ), array( 'offset' => 'not-an-integer' ) ) as $invalid_query ) {
	$invalid_page = $controller->list_trash( new WP_REST_Request( array( 'id' => 42 ), $invalid_query ) );
	item_file_assert( is_wp_error( $invalid_page ) && 400 === $invalid_page->get_error_data()['status'], 'Invalid trash pagination should be rejected before service dispatch.' );
}
item_file_assert( $calls_before_invalid_page === count( $GLOBALS['item_file_service_calls'] ), 'Invalid trash pagination must not call the service.' );

fwrite( STDOUT, "PASS: {$assertions} item-file REST transport assertions\n" );

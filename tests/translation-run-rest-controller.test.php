<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Standalone controller fixture path is fixed by the PHP contract runner.
/**
 * Restricted-parameter handling for the translation-run controller.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );

/** Minimal WordPress error double. */
final class WP_Error {
	/** @var string */
	private string $code;
	/** @var string */
	private string $message;
	/** @var mixed */
	private $data;

	/**
	 * @param string $code Code.
	 * @param string $message Message.
	 * @param mixed  $data Data.
	 */
	public function __construct( string $code, string $message = '', $data = null ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	/** @return string */
	public function get_error_code(): string {
		return $this->code;
	}

	/** @return mixed */
	public function get_error_data() {
		return $this->data;
	}
}

/**
 * @param string $text Text.
 * @param string $domain Domain.
 */
function __( string $text, string $domain = '' ): string {
	unset( $domain );
	return $text;
}

/** WordPress REST controller base double. */
class WP_REST_Controller {
}

/** WordPress REST method constants. */
class WP_REST_Server {
	const READABLE  = 'GET';
	const CREATABLE = 'POST';
	const DELETABLE = 'DELETE';
}

/**
 * Record one registered route.
 *
 * @param string $namespace Namespace.
 * @param string $route     Route.
 * @param mixed  $handlers  Handlers.
 */
function register_rest_route( $namespace, $route, $handlers ) {
	$GLOBALS['trc_routes'][ $route ] = $handlers;
}

/** REST namespace facade double. */
final class Free_Library_REST_API {
	/** @return self */
	public static function instance(): self {
		return new self();
	}

	/** @return string */
	public function get_namespace(): string {
		return 'free-library/v1';
	}
}

/** Localization-service placeholder used only to satisfy the bridge constructor. */
class Free_Library_Localization_Service {
}

require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-translation-runs-controller.php';

$failures = 0;
$checks   = 0;

/**
 * @param bool   $condition Condition.
 * @param string $message Message.
 */
function trc_assert( bool $condition, string $message ): void {
	++$GLOBALS['checks'];
	if ( $condition ) {
		return;
	}
	++$GLOBALS['failures'];
	fwrite( STDERR, "FAIL: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone fixture writes failures to STDERR.
}

$params = array(
	'run'         => 'run-123',
	'lease_token' => str_repeat( 'a', 64 ),
	'rest_route'  => '/free-library/v1/translation-runs/run-123',
	'_wpnonce'    => 'nonce',
	'_locale'     => 'user',
	'_fields'     => 'status',
	'_envelope'   => '1',
	'_method'     => 'POST',
	'_embed'      => '1',
	'_jsonp'      => 'callback',
);
$filtered = Free_Library_REST_Translation_Runs_Controller::filter_request_params( $params, array( 'run', 'lease_token' ) );
trc_assert( array( 'run' => 'run-123', 'lease_token' => str_repeat( 'a', 64 ) ) === $filtered, 'WordPress reserved parameters are ignored.' );

$unknown = Free_Library_REST_Translation_Runs_Controller::filter_request_params( array( 'run' => 'run-123', 'extra' => 1 ), array( 'run' ) );
trc_assert( $unknown instanceof WP_Error && 'translation_unknown_parameter' === $unknown->get_error_code(), 'ordinary unknown parameters remain refused.' );

$start_params = Free_Library_REST_Translation_Runs_Controller::filter_request_params(
	array(
		'item_ids'          => array( 1, 2 ),
		'target_language'   => 'pl',
		'source_language'   => 'en',
		'submit_for_review' => true,
		'ending'            => 'review',
		'selector'          => array( 'states' => array( 'missing' ) ),
		'cursor'            => 'c4.abc',
		'pass'              => 'translate',
		'replace_person_version' => true,
		'max_units'         => 8,
		'claim'             => false,
		'idempotency_key'   => 'start-key-1',
	),
	array( 'item_ids', 'target_language', 'source_language', 'submit_for_review', 'ending', 'selector', 'cursor', 'pass', 'replace_person_version', 'max_units', 'claim', 'idempotency_key' )
);
trc_assert( is_array( $start_params ) && 'en' === $start_params['source_language'] && 'review' === $start_params['ending'] && 'c4.abc' === $start_params['cursor'] && true === $start_params['replace_person_version'] && 8 === $start_params['max_units'] && false === $start_params['claim'], 'the new start parameters pass the strict filter.' );

$worker_params = Free_Library_REST_Translation_Runs_Controller::filter_request_params(
	array(
		'run'    => 'run-123',
		'worker' => 'Model A',
	),
	array( 'run', 'worker' )
);
trc_assert( is_array( $worker_params ) && 'Model A' === $worker_params['worker'], 'the worker label passes the strict filter.' );

$lease_params = Free_Library_REST_Translation_Runs_Controller::filter_request_params(
	array(
		'run'                 => 'run-123',
		'batch'               => 4,
		'lease_token'         => str_repeat( 'a', 64 ),
		'known_manifest_hash' => str_repeat( 'b', 64 ),
	),
	array( 'run', 'batch', 'lease_token', 'known_manifest_hash' )
);
trc_assert( is_array( $lease_params ) && str_repeat( 'b', 64 ) === $lease_params['known_manifest_hash'], 'the known manifest hash passes the strict filter.' );

$submit_params = Free_Library_REST_Translation_Runs_Controller::filter_request_params(
	array(
		'run'         => 'run-123',
		'batch'       => 4,
		'lease_token' => str_repeat( 'a', 64 ),
		'result'      => array( 'kind' => 'library_item_metadata_translation', 'items' => array() ),
		'claim_next'  => false,
	),
	array( 'run', 'batch', 'lease_token', 'result', 'claim_next' )
);
trc_assert( is_array( $submit_params ) && false === $submit_params['claim_next'], 'claim_next passes the strict filter.' );

$overview_params = Free_Library_REST_Translation_Runs_Controller::filter_request_params( array( 'target_language' => 'pl', 'source_language' => 'en', 'selector' => array( 'states' => array( 'missing' ) ) ), array( 'target_language', 'source_language', 'selector' ) );
trc_assert( is_array( $overview_params ) && 'en' === $overview_params['source_language'], 'the overview source language passes the strict filter.' );
$status_params = Free_Library_REST_Translation_Runs_Controller::filter_request_params( array( 'run' => 'run-123', 'detail' => true ), array( 'run', 'detail' ) );
trc_assert( is_array( $status_params ) && true === $status_params['detail'], 'detail passes the strict status filter.' );

$controller = new Free_Library_REST_Translation_Runs_Controller();
$controller->register_routes();
$routes = array_keys( $GLOBALS['trc_routes'] );
trc_assert(
	array_search( '/translation-runs/overview', $routes, true ) < array_search( '/translation-runs/(?P<run>[A-Za-z0-9-]+)', $routes, true )
	&& array_search( '/translation-runs/list', $routes, true ) < array_search( '/translation-runs/(?P<run>[A-Za-z0-9-]+)', $routes, true ),
	'the literal overview and list routes are registered before the run-key route.'
);
$start_args = $GLOBALS['trc_routes']['/translation-runs'][0]['args'];
trc_assert( isset( $start_args['source_language'], $start_args['max_units'], $start_args['claim'], $start_args['ending'], $start_args['selector'], $start_args['cursor'], $start_args['pass'], $start_args['replace_person_version'] ) && 32 === $start_args['max_units']['maximum'] && array( 'draft', 'review', 'publish' ) === $start_args['ending']['enum'] && array( 'translate', 'check' ) === $start_args['pass']['enum'], 'the start schema publishes the new parameters, ending, selector, cursor, pass and the owner ceiling.' );
trc_assert( ! array_key_exists( 'default', $start_args['ending'] ), 'the start route never forwards a default ending over submit_for_review.' );
$claim_args = $GLOBALS['trc_routes']['/translation-runs/(?P<run>[A-Za-z0-9-]+)/claim'][0]['args'];
trc_assert( isset( $claim_args['known_manifest_hash'], $claim_args['worker'] ), 'the claim schema publishes the known manifest hash and the worker label.' );
$packet_args = $GLOBALS['trc_routes']['/translation-runs/(?P<run>[A-Za-z0-9-]+)/batches/(?P<batch>[\d]+)/packet'][0]['args'];
trc_assert( isset( $packet_args['known_manifest_hash'] ), 'the packet schema publishes the known manifest hash.' );
$submit_args = $GLOBALS['trc_routes']['/translation-runs/(?P<run>[A-Za-z0-9-]+)/batches/(?P<batch>[\d]+)/submit'][0]['args'];
trc_assert( isset( $submit_args['claim_next'], $submit_args['worker'] ) && 'object' === $submit_args['result']['type'], 'the submit schema keeps an object result and adds claim_next and the worker label.' );
$overview_args = $GLOBALS['trc_routes']['/translation-runs/overview'][0]['args'];
trc_assert( isset( $overview_args['target_language'] ) && true === $overview_args['target_language']['required'], 'the overview schema requires a target language.' );
trc_assert( array_key_exists( 'source_language', $overview_args ) && isset( $overview_args['selector'], $overview_args['replace_person_version'], $overview_args['pass'] ), 'the overview schema publishes its source language, selector, replacement and pass.' );
$list_args = $GLOBALS['trc_routes']['/translation-runs/list'][0]['args'];
trc_assert( isset( $list_args['page'], $list_args['per_page'], $list_args['all'] ) && 50 === $list_args['per_page']['maximum'], 'the list route publishes paging and the administrator switch.' );

// Each registered route resolves to its own operation for the permission check.
$route_actions = array(
	'/free-library/v1/translation-runs'                                   => 'start',
	'/free-library/v1/translation-runs/overview'                           => 'overview',
	'/free-library/v1/translation-runs/list'                               => 'list',
	'/free-library/v1/translation-runs/run-123'                            => 'status',
	'/free-library/v1/translation-runs/run-123/claim'                      => 'claim',
	'/free-library/v1/translation-runs/run-123/batches/7/packet'           => 'get_batch',
	'/free-library/v1/translation-runs/run-123/batches/7/renew'            => 'renew',
	'/free-library/v1/translation-runs/run-123/batches/7/release'          => 'release',
	'/free-library/v1/translation-runs/run-123/batches/7/submit'           => 'submit',
	'/free-library/v1/translation-runs/run-123/cancel'                     => 'cancel',
);
foreach ( $route_actions as $route => $expected_action ) {
	trc_assert( $expected_action === Free_Library_REST_Translation_Runs_Controller::action_for_route( $route ), $route . ' maps to ' . $expected_action . ' for the permission check.' );
}

// Every handler allowlist still admits the fields its operation requires.
$handler_fields = Free_Library_REST_Translation_Runs_Controller::handler_fields();
$required_fields = array(
	'overview'  => array( 'target_language', 'source_language', 'selector', 'replace_person_version', 'pass' ),
	'list'      => array( 'page', 'per_page', 'all' ),
	'status'    => array( 'run', 'detail' ),
	'claim'     => array( 'run', 'known_manifest_hash', 'worker' ),
	'packet'    => array( 'run', 'batch', 'lease_token', 'known_manifest_hash' ),
	'submit'    => array( 'run', 'batch', 'lease_token', 'result', 'claim_next', 'worker' ),
	'start'     => array( 'item_ids', 'target_language', 'source_language', 'ending', 'selector', 'cursor', 'pass', 'replace_person_version', 'max_units', 'claim', 'idempotency_key' ),
);
foreach ( $required_fields as $handler => $fields ) {
	foreach ( $fields as $field ) {
		trc_assert( in_array( $field, $handler_fields[ $handler ] ?? array(), true ), $handler . ' admits ' . $field . '.' );
	}
}

fwrite( STDOUT, "Translation run REST controller: {$checks} checks, {$failures} failures.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone fixture prints its summary.
exit( $failures > 0 ? 1 : 0 );

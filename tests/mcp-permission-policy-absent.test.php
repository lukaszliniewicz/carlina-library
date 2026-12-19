<?php
/**
 * Missing canonical permissions must never fall back to administrator access.
 *
 * @package FreeLibraryTests
 */

define( 'ABSPATH', __DIR__ . '/' );

/** Minimal WordPress error value. */
class WP_Error {

	/**
	 * Initialize the error.
	 *
	 * @param string $code Error identifier.
	 * @param string $message Safe message.
	 * @param array  $data Error metadata.
	 */
	public function __construct( public string $code, public string $message, public array $data ) {}
}

/** Minimal request without an Origin header. */
class WP_REST_Request {

	/**
	 * Return an absent header.
	 *
	 * @param string $name Header name.
	 * @return string
	 */
	public function get_header( $name ) {
		unset( $name );
		return '';
	}
}

/** Namespace collaborator; no routes or persistence. */
class Free_Library_REST_API {

	/**
	 * Return the inert namespace collaborator.
	 *
	 * @return self
	 */
	public static function instance() {
		return new self();
	}

	/**
	 * Return the native namespace.
	 *
	 * @return string
	 */
	public function get_namespace() {
		return 'free-library/v1';
	}
}

/** Ignore passive filter registration. */
function add_filter() {}

/**
 * Advertise an authenticated fixture principal.
 *
 * @return bool
 */
function is_user_logged_in() {
	return true;
}

/**
 * Advertise successful native Application Password authentication.
 *
 * @return string
 */
function rest_get_authenticated_app_password() {
	return 'synthetic-authenticated-application-password';
}

/**
 * Return the fixed positive principal.
 *
 * @return int
 */
function get_current_user_id() {
	return 7;
}

/**
 * Advertise administrator authority that cannot replace the missing policy.
 *
 * @return never
 * @throws RuntimeException If a caller falls back to core capabilities.
 */
function current_user_can() {
	throw new RuntimeException( 'Canonical policy must not fall back to core capabilities.' );
}

/**
 * Preserve error identity.
 *
 * @param mixed $value Candidate error.
 * @return bool
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

/**
 * Return untranslated fixture text.
 *
 * @param string $text Source text.
 * @return string
 */
function __( $text ) {
	return $text;
}

/**
 * Assert a finite denial without printing payloads.
 *
 * @param mixed  $result Boundary result.
 * @param string $code Expected denial identifier.
 * @return void
 */
function mcp_absent_policy_assert( $result, $code ) {
	if ( ! $result instanceof WP_Error || $code !== $result->code || array( 'status' => 403 ) !== $result->data ) {
		fwrite( STDERR, "FAIL: Missing canonical policy did not deny access.\n" );
		exit( 1 );
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-mcp-server.php';

$server = new Free_Library_MCP_Server();
mcp_absent_policy_assert( $server->check_permissions( new WP_REST_Request() ), 'free_library_mcp_forbidden' );
$service = new Free_Library_MCP_Private_PDF_Import_Service();
foreach ( array( 'preflight', 'stage', 'process', 'finalize', 'status' ) as $import_action ) {
	$arguments = array(
		'action'          => $import_action,
		'idempotency_key' => 'policy-absent-import-0001',
	);
	foreach ( array( 'preview', 'execute' ) as $method ) {
		mcp_absent_policy_assert( $service->$method( $arguments ), 'mcp_private_import_forbidden' );
	}
}
fwrite( STDOUT, "MCP missing permission policy tests passed.\n" );

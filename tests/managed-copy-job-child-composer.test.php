<?php
/** Focused, bounded coverage for the fixed managed-copy child composer. */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-managed-copy-job-child-composer.php';

function managed_copy_job_child_composer_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function managed_copy_job_child_composer_same( $expected, $actual, string $message ): void {
	managed_copy_job_child_composer_assert( $expected === $actual, $message );
}

final class Managed_Copy_Job_Child_Composer_Test_Wpdb {
	public $prefix = 'wp_';
	public $last_error = '';
	public $calls = array(
		'prepare' => 0,
		'query' => 0,
		'get_row' => 0,
		'get_results' => 0,
		'get_var' => 0,
		'suppress_errors' => 0,
	);
	public $rows = array();

	public function prepare( $query, ...$arguments ) {
		++$this->calls['prepare'];
		unset( $arguments );
		return is_string( $query ) ? $query : null;
	}

	public function query( $query ) {
		++$this->calls['query'];
		unset( $query );
		return true;
	}

	public function get_row( $query, $output = null ) {
		++$this->calls['get_row'];
		unset( $query, $output );
		return array_shift( $this->rows );
	}

	public function get_results( $query, $output = null ) {
		++$this->calls['get_results'];
		unset( $query, $output );
		return array();
	}

	public function get_var( $query ) {
		++$this->calls['get_var'];
		unset( $query );
		return null;
	}

	public function suppress_errors( $suppress = true ) {
		++$this->calls['suppress_errors'];
		unset( $suppress );
		return false;
	}
}

function managed_copy_job_child_composer_configuration(): array {
	return array(
		'schema_version' => 1,
		'mount_roots' => array(
			'library' => '/srv/library',
		),
		'blob_stores' => array(
			'private' => array(
				'store_id' => 'private',
				'label' => 'Private blobs',
				'private_root' => '/srv/private',
				'public_roots' => array( '/srv/public' ),
				'maximum_blob_bytes' => 1024,
			),
		),
	);
}

function managed_copy_job_child_composer_envelope(): array {
	$payload = array(
		'schema_version' => 2,
		'application_ref' => 'import_application_v1_11111111-1111-4111-8111-111111111111',
		'expected_application_revision' => 1,
		'application_actor_id' => 9,
	);
	$identity = array(
		'kind' => 'blob_import',
		'payload_schema_version' => 2,
		'max_attempts' => 2,
		'source_id' => '33333333-3333-4333-8333-333333333333',
		'source_configuration_generation' => 1,
		'payload' => $payload,
	);
	$encoded = Free_Library_Source_Canonical_JSON::encode( $identity );
	return array(
		'schema_version' => 1,
		'job_id' => '22222222-2222-4222-8222-222222222222',
		'command' => array(
			'schema_version' => 1,
			'kind' => 'blob_import',
			'payload_schema_version' => 2,
			'max_attempts' => 2,
			'idempotency_fingerprint' => $encoded['fingerprint'],
			'source_id' => '33333333-3333-4333-8333-333333333333',
			'source_configuration_generation' => 1,
			'payload' => $payload,
		),
		'state' => 'leased',
		'revision' => 1,
		'attempt' => 1,
		'max_attempts' => 2,
		'checkpoint_revision' => 0,
		'checkpoint_fingerprint' => null,
		'checkpoint' => null,
		'completed_units' => 0,
		'total_units' => null,
		'available_at' => '2026-08-31 10:00:00',
		'lease_owner_fingerprint' => str_repeat( 'c', 64 ),
		'lease_token_fingerprint' => hash( 'sha256', str_repeat( 'b', 64 ) ),
		'lease_expires_at' => '2026-08-31 11:00:00',
		'cancel_requested_at' => null,
		'result' => null,
		'reason_code' => null,
		'error_fingerprint' => null,
		'created_at' => '2026-08-31 09:00:00',
		'updated_at' => '2026-08-31 10:00:00',
		'terminal_at' => null,
	);
}

function managed_copy_job_child_composer_request(): array {
	$request = Free_Library_Supervised_Php_Child_Protocol::prepare_request( managed_copy_job_child_composer_envelope() );
	managed_copy_job_child_composer_assert( 'accepted' === $request['state'], 'test request must be accepted by the child protocol' );
	return $request;
}

function managed_copy_job_child_composer_response_result( string $payload, string $request_fingerprint ): array {
	$response = Free_Library_Supervised_Php_Child_Protocol::accept_response( $payload, $request_fingerprint );
	managed_copy_job_child_composer_same( 'accepted', $response['state'] ?? null, 'composer response is protocol-valid' );
	managed_copy_job_child_composer_assert( is_array( $response['handler_result'] ?? null ), 'composer response contains a handler result' );
	return $response['handler_result'];
}

function managed_copy_job_child_composer_assert_redacted( string $response, string $request_payload ): void {
	foreach ( array( '/srv/', 'library', 'private_root', 'store_id', $request_payload ) as $forbidden ) {
		managed_copy_job_child_composer_assert( false === strpos( $response, $forbidden ), 'response omits redaction-sensitive material' );
	}
}

$wpdb = new Managed_Copy_Job_Child_Composer_Test_Wpdb();
$GLOBALS['wpdb'] = $wpdb;
$valid_configuration = managed_copy_job_child_composer_configuration();
$verifier_calls = 0;
$composer = new Free_Library_Managed_Copy_Job_Child_Composer(
	$wpdb,
	'wp_',
	$valid_configuration,
	static function () use ( &$verifier_calls ): array {
		++$verifier_calls;
		return array( 'status' => 'verified', 'schema_version' => 11, 'target_schema_version' => 11, 'verified' => true );
	}
);
managed_copy_job_child_composer_same( 0, array_sum( $wpdb->calls ), 'constructor performs no database I/O' );
managed_copy_job_child_composer_same( 0, $verifier_calls, 'constructor does not invoke schema verification' );

$invalid_configurations = array(
	'unknown top-level key' => array_merge( $valid_configuration, array( 'unexpected' => true ) ),
	'unsafe mount path' => array( 'schema_version' => 1, 'mount_roots' => array( 'library' => '../library' ), 'blob_stores' => $valid_configuration['blob_stores'] ),
	'root private path' => array( 'schema_version' => 1, 'mount_roots' => $valid_configuration['mount_roots'], 'blob_stores' => array( 'private' => array_merge( $valid_configuration['blob_stores']['private'], array( 'private_root' => '/' ) ) ) ),
	'duplicate public root' => array( 'schema_version' => 1, 'mount_roots' => $valid_configuration['mount_roots'], 'blob_stores' => array( 'private' => array_merge( $valid_configuration['blob_stores']['private'], array( 'public_roots' => array( '/srv/public', '/srv/public' ) ) ) ) ),
	'unknown blob field' => array( 'schema_version' => 1, 'mount_roots' => $valid_configuration['mount_roots'], 'blob_stores' => array( 'private' => array_merge( $valid_configuration['blob_stores']['private'], array( 'extra' => true ) ) ) ),
	'zero blob limit' => array( 'schema_version' => 1, 'mount_roots' => $valid_configuration['mount_roots'], 'blob_stores' => array( 'private' => array_merge( $valid_configuration['blob_stores']['private'], array( 'maximum_blob_bytes' => 0 ) ) ) ),
);
foreach ( $invalid_configurations as $label => $configuration ) {
	try {
		new Free_Library_Managed_Copy_Job_Child_Composer( $wpdb, 'wp_', $configuration, static function (): array { return array(); } );
		managed_copy_job_child_composer_assert( false, "{$label} configuration is rejected" );
	} catch ( InvalidArgumentException $exception ) {
		managed_copy_job_child_composer_assert( false === strpos( $exception->getMessage(), '/srv/' ), "{$label} rejection omits values" );
	}
}
managed_copy_job_child_composer_same( 0, array_sum( $wpdb->calls ), 'configuration rejection remains I/O-free' );

$malformed_before = array_sum( $wpdb->calls );
managed_copy_job_child_composer_same( null, $composer->respond( '{malformed' ), 'malformed protocol returns null' );
managed_copy_job_child_composer_same( $malformed_before, array_sum( $wpdb->calls ), 'malformed protocol performs no database work' );
managed_copy_job_child_composer_same( 0, $verifier_calls, 'malformed protocol performs no schema work' );

$unavailable_calls = 0;
$unavailable = new Free_Library_Managed_Copy_Job_Child_Composer(
	$wpdb,
	'wp_',
	$valid_configuration,
	static function () use ( &$unavailable_calls ): array {
		++$unavailable_calls;
		return array( 'status' => 'not_ready', 'schema_version' => 11, 'target_schema_version' => 11, 'verified' => false );
	}
);
$request = managed_copy_job_child_composer_request();
$before_unavailable_db = array_sum( $wpdb->calls );
$unavailable_payload = $unavailable->respond( $request['payload'] );
managed_copy_job_child_composer_assert( is_string( $unavailable_payload ), 'valid protocol plus unavailable schema returns a finite response' );
$unavailable_result = managed_copy_job_child_composer_response_result( $unavailable_payload, $request['request_fingerprint'] );
managed_copy_job_child_composer_same( 'retry', $unavailable_result['outcome'] ?? null, 'unavailable schema maps to retry' );
managed_copy_job_child_composer_same( 1, $unavailable_calls, 'valid request verifies schema exactly once' );
managed_copy_job_child_composer_same( $before_unavailable_db, array_sum( $wpdb->calls ), 'unavailable schema performs no database work' );
managed_copy_job_child_composer_assert_redacted( $unavailable_payload, $request['payload'] );

$source_mismatch_db = new Managed_Copy_Job_Child_Composer_Test_Wpdb();
$GLOBALS['wpdb'] = $source_mismatch_db;
$source_mismatch_db->rows[] = array(
	'source_uuid' => '55555555-5555-4555-8555-555555555555',
	'source_type' => 'local_mount',
	'label' => 'Local mount',
	'enabled' => 1,
	'configuration_ref' => 'cfg_v1_source',
	'credential_ref' => null,
	'configuration_generation' => 1,
	'readiness_state' => 'ready',
	'readiness_code' => null,
	'cursor_ref' => null,
	'cursor_fingerprint' => null,
	'revision' => 1,
	'created_by' => 1,
	'updated_by' => 1,
	'created_at' => '2026-08-31 09:00:00',
	'updated_at' => '2026-08-31 09:00:00',
);
$verified = new Free_Library_Managed_Copy_Job_Child_Composer(
	$source_mismatch_db,
	'wp_',
	$valid_configuration,
	static function (): array {
		return array( 'status' => 'verified', 'schema_version' => 11, 'target_schema_version' => 11, 'verified' => true );
	}
);
$mismatch_payload = $verified->respond( $request['payload'] );
managed_copy_job_child_composer_assert( is_string( $mismatch_payload ), 'source mismatch returns a finite response' );
$mismatch_result = managed_copy_job_child_composer_response_result( $mismatch_payload, $request['request_fingerprint'] );
managed_copy_job_child_composer_same( 'retry', $mismatch_result['outcome'] ?? null, 'source mismatch maps to retry' );
managed_copy_job_child_composer_same( 1, $source_mismatch_db->calls['get_row'], 'source mismatch reads one source row' );
managed_copy_job_child_composer_same( 0, $source_mismatch_db->calls['query'], 'source mismatch performs no writes' );
managed_copy_job_child_composer_same( 0, $source_mismatch_db->calls['get_results'], 'source mismatch does not read configuration/blob rows' );
managed_copy_job_child_composer_same( 0, $source_mismatch_db->calls['get_var'], 'source mismatch does not perform extra source/blob reads' );
managed_copy_job_child_composer_assert_redacted( $mismatch_payload, $request['payload'] );

fwrite( STDOUT, "PASS: managed-copy-job-child-composer\n" );

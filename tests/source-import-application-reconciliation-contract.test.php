<?php
/**
 * Focused coverage for the pure known managed-import reconciliation contract.
 */
define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

function source_import_reconciliation_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function source_import_reconciliation_same( $expected, $actual, string $message ): void {
	source_import_reconciliation_assert(
		$expected === $actual,
		$message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')',
	);
}

function source_import_reconciliation_source(): string {
	$path   = dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-import-application-reconciliation-contract.php';
	$source = file_get_contents( $path );
	source_import_reconciliation_assert( false !== $source, 'reconciliation contract source must be readable' );
	return $source;
}

define( 'SOURCE_IMPORT_RECONCILIATION_TEST_SOURCE', source_import_reconciliation_source() );
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-import-application-reconciliation-contract.php';

$class = 'Free_Library_Source_Import_Application_Reconciliation_Contract';
source_import_reconciliation_assert( class_exists( $class ), 'reconciliation contract loads with only ABSPATH defined' );
$reflection = new ReflectionClass( $class );
source_import_reconciliation_assert( $reflection->isFinal(), 'reconciliation contract is final' );
source_import_reconciliation_same( null, $reflection->getConstructor(), 'reconciliation contract has no constructor' );

$schema = $class::schema();
source_import_reconciliation_same(
	array( 'schema_version', 'source_schema_version', 'reconciliation_request', 'marker_receipt', 'descriptor', 'result', 'forbidden_fields', 'authority', 'runtime' ),
	array_keys( $schema ),
	'reconciliation schema key order is stable',
);
source_import_reconciliation_same( 1, $schema['schema_version'], 'reconciliation schema version is one' );
source_import_reconciliation_same( 9, $schema['source_schema_version'], 'reconciliation requires source schema v9' );
source_import_reconciliation_same( $class::reconciliation_request_keys(), $schema['reconciliation_request']['exact_keys'], 'request keys are declared exactly' );
source_import_reconciliation_same( array( 2, 3 ), $schema['reconciliation_request']['expected_revisions'], 'only copying and blob-ready revisions are declared' );
source_import_reconciliation_same( $class::marker_receipt_keys(), $schema['marker_receipt']['exact_keys'], 'marker-receipt keys are declared exactly' );
source_import_reconciliation_same( $class::result_keys(), $schema['result']['exact_keys'], 'result keys are declared exactly' );
source_import_reconciliation_same( $class::STATES, $schema['result']['states'], 'result states are finite' );
source_import_reconciliation_same( array( 2 => 'copying', 3 => 'blob_ready' ), $schema['descriptor']['revision_lifecycle'], 'descriptor lifecycle is bounded to known managed-copy checkpoints' );
source_import_reconciliation_same( array( 'none', 'known_blob' ), $schema['descriptor']['recovery_states'], 'descriptor recovery states are finite' );
source_import_reconciliation_same( 'out_of_band', $schema['reconciliation_request']['authenticated_actor'], 'request authentication is out of band' );
source_import_reconciliation_same( false, $schema['reconciliation_request']['permission'], 'request is not permission' );
source_import_reconciliation_same( 'trusted_available_local_private_only', $schema['marker_receipt']['managed_blob_ref'], 'receipt accepts only a trusted available local-private reference' );
source_import_reconciliation_same( 'not_projected', $schema['descriptor']['recovery_reason'], 'descriptor never projects the recovery reason' );
source_import_reconciliation_same( 'require_only', $schema['runtime']['posture'], 'contract is require-only' );
source_import_reconciliation_same( false, $schema['runtime']['io'], 'contract performs no I/O' );
source_import_reconciliation_same( false, $schema['runtime']['persistence'], 'contract performs no persistence' );
source_import_reconciliation_same( false, $schema['authority']['source_read'], 'contract grants no source-read authority' );
source_import_reconciliation_same( false, $schema['authority']['provider_stat'], 'contract grants no provider-stat authority' );
source_import_reconciliation_same( false, $schema['authority']['provider_write'], 'contract grants no provider-write authority' );
source_import_reconciliation_same( false, $schema['authority']['binding'], 'contract grants no binding authority' );
source_import_reconciliation_same( false, $schema['authority']['deletion'], 'contract grants no deletion authority' );

$application_ref = 'import_application_v1_11111111-1111-4111-8111-111111111111';
$request        = array(
	'schema_version'    => 1,
	'application_ref'   => $application_ref,
	'expected_revision' => 2,
);
source_import_reconciliation_same( $class::reconciliation_request_keys(), array_keys( $request ), 'request uses the exact key order' );
source_import_reconciliation_same( $request, $class::validate_reconciliation_request( $request ), 'exact request is accepted unchanged' );
$revision_three_request = $request;
$revision_three_request['expected_revision'] = 3;
source_import_reconciliation_same( $revision_three_request, $class::validate_reconciliation_request( $revision_three_request ), 'blob-ready request revision is accepted' );
$request_input = $request;
$class::validate_reconciliation_request( $request_input );
source_import_reconciliation_same( $request, $request_input, 'request validation does not mutate caller input' );

foreach ( array( 1, 4, 0, -1, '2', 2.0, true, null ) as $revision ) {
	$invalid                     = $request;
	$invalid['expected_revision'] = $revision;
	source_import_reconciliation_same( null, $class::validate_reconciliation_request( $invalid ), 'request rejects a non-copying/blob-ready revision' );
}
foreach ( array( 'schema_version' => '1', 'application_ref' => strtoupper( $application_ref ) ) as $field => $value ) {
	$invalid         = $request;
	$invalid[ $field ] = $value;
	source_import_reconciliation_same( null, $class::validate_reconciliation_request( $invalid ), "request rejects invalid {$field}" );
}
$request_reordered = array( 'application_ref' => $application_ref, 'schema_version' => 1, 'expected_revision' => 2 );
source_import_reconciliation_same( null, $class::validate_reconciliation_request( $request_reordered ), 'reordered request keys are rejected' );
foreach ( array( 'path', 'locator', 'source', 'source_ref', 'source_uuid', 'policy', 'policy_decision', 'actor', 'user_id', 'target', 'target_item_id', 'target_item_version_id', 'application_fingerprint', 'blob_ref', 'blob_fingerprint', 'store_ref', 'store_fingerprint', 'recovery_state', 'reason', 'reason_code', 'credential', 'secret', 'handle', 'deletion', 'cleanup', 'binding', 'client_fingerprint' ) as $forbidden ) {
	$invalid                 = $request;
	$invalid[ $forbidden ]   = 'injected';
	source_import_reconciliation_same( null, $class::validate_reconciliation_request( $invalid ), "request rejects {$forbidden} injection" );
}
$nested_request = $request;
$nested_request['application_ref'] = array( 'path' => '/srv/library' );
source_import_reconciliation_same( null, $class::validate_reconciliation_request( $nested_request ), 'request rejects nested input in the opaque reference' );

$blob_ref = array(
	'schema_version'  => 1,
	'blob_id'         => '22222222-2222-4222-8222-222222222222',
	'store_kind'      => 'local_private',
	'integrity'       => array( 'algorithm' => 'sha256', 'fingerprint' => str_repeat( 'a', 64 ) ),
	'lifecycle_state' => 'available',
);
$receipt = array(
	'schema_version'    => 1,
	'application_ref'   => $application_ref,
	'expected_revision' => 2,
	'managed_blob_ref'  => $blob_ref,
);
source_import_reconciliation_same( $class::marker_receipt_keys(), array_keys( $receipt ), 'receipt uses the exact key order' );
source_import_reconciliation_same( $receipt, $class::validate_marker_receipt( $receipt ), 'exact trusted marker receipt is accepted unchanged' );
$revision_three_receipt = $receipt;
$revision_three_receipt['expected_revision'] = 3;
source_import_reconciliation_same( $revision_three_receipt, $class::validate_marker_receipt( $revision_three_receipt ), 'blob-ready marker receipt is accepted' );
$receipt_input = $receipt;
$class::validate_marker_receipt( $receipt_input );
source_import_reconciliation_same( $receipt, $receipt_input, 'receipt validation does not mutate caller input' );
$receipt_reordered = array( 'application_ref' => $application_ref, 'schema_version' => 1, 'expected_revision' => 2, 'managed_blob_ref' => $blob_ref );
source_import_reconciliation_same( null, $class::validate_marker_receipt( $receipt_reordered ), 'reordered receipt keys are rejected' );
$receipt_extra = $receipt;
$receipt_extra['reason'] = 'conflict';
source_import_reconciliation_same( null, $class::validate_marker_receipt( $receipt_extra ), 'receipt rejects a caller-supplied reason' );
foreach ( array( 'schema_version' => '1', 'expected_revision' => '2', 'application_ref' => strtoupper( $application_ref ) ) as $field => $value ) {
	$invalid         = $receipt;
	$invalid[ $field ] = $value;
	source_import_reconciliation_same( null, $class::validate_marker_receipt( $invalid ), "receipt rejects invalid {$field}" );
}
foreach ( array( 'path' => '/srv/library/book.pdf', 'store_ref' => 'primary', 'recovery_state' => 'known_blob', 'reason_code' => 'conflict' ) as $field => $value ) {
	$invalid         = $receipt;
	$invalid[ $field ] = $value;
	source_import_reconciliation_same( null, $class::validate_marker_receipt( $invalid ), "receipt rejects {$field} injection" );
}
$nested_blob = $receipt;
$nested_blob['managed_blob_ref']['path'] = '/srv/library/book.pdf';
source_import_reconciliation_same( null, $class::validate_marker_receipt( $nested_blob ), 'receipt rejects nested path injection in the opaque blob reference' );
$invalid_blob = $receipt;
$invalid_blob['managed_blob_ref']['integrity']['fingerprint'] = strtoupper( str_repeat( 'a', 64 ) );
source_import_reconciliation_same( null, $class::validate_marker_receipt( $invalid_blob ), 'receipt rejects a non-lowercase blob fingerprint' );

$descriptor = array(
	'application_ref' => $application_ref,
	'revision'       => 2,
	'lifecycle_state' => 'copying',
	'recovery_state' => 'none',
	'strategy'       => 'copy_to_managed_blob',
	'created_at'     => '2026-08-28 12:00:00',
	'updated_at'     => '2026-08-28 12:01:00',
	'prepared_at'    => '2026-08-28 12:00:00',
	'blob_ready_at'  => null,
	'applied_at'     => null,
);
source_import_reconciliation_assert( $class::valid_descriptor( $descriptor ), 'copying descriptor is accepted' );
$blob_ready = $descriptor;
$blob_ready['revision']       = 3;
$blob_ready['lifecycle_state'] = 'blob_ready';
$blob_ready['updated_at']     = '2026-08-28 12:02:00';
$blob_ready['blob_ready_at']  = '2026-08-28 12:02:00';
source_import_reconciliation_assert( $class::valid_descriptor( $blob_ready ), 'blob-ready descriptor is accepted' );
foreach ( array( 'copying', 'blob_ready' ) as $lifecycle ) {
	$known_blob_descriptor                  = 'copying' === $lifecycle ? $descriptor : $blob_ready;
	$known_blob_descriptor['recovery_state'] = 'known_blob';
	source_import_reconciliation_assert( $class::valid_descriptor( $known_blob_descriptor ), "{$lifecycle} descriptor may retain known_blob" );
}
$descriptor_input = $descriptor;
$class::valid_descriptor( $descriptor_input );
source_import_reconciliation_same( $descriptor, $descriptor_input, 'descriptor validation does not mutate caller input' );
foreach ( array( 'revision' => 1, 'lifecycle_state' => 'prepared', 'strategy' => 'bind_source_object', 'recovery_state' => 'unknown', 'created_at' => '2026-08-28 12:61:00', 'updated_at' => '2026-08-28 12:61:00', 'prepared_at' => '2026-08-28 12:01:00' ) as $field => $value ) {
	$invalid         = $descriptor;
	$invalid[ $field ] = $value;
	source_import_reconciliation_assert( ! $class::valid_descriptor( $invalid ), "descriptor rejects invalid {$field}" );
}
$wrong_pair = $blob_ready;
$wrong_pair['revision'] = 2;
source_import_reconciliation_assert( ! $class::valid_descriptor( $wrong_pair ), 'descriptor rejects a mismatched revision/lifecycle pair' );
$descriptor_extra = $descriptor;
$descriptor_extra['reason_code'] = 'conflict';
source_import_reconciliation_assert( ! $class::valid_descriptor( $descriptor_extra ), 'descriptor rejects a projected recovery reason' );
$descriptor_reordered = array( 'revision' => 2 ) + $descriptor;
source_import_reconciliation_assert( ! $class::valid_descriptor( $descriptor_reordered ), 'descriptor rejects reordered keys' );

source_import_reconciliation_assert( $class::valid_result( array( 'schema_version' => 1, 'state' => 'current', 'application' => $descriptor, 'reason_code' => 'accepted' ) ), 'current result accepts a normal descriptor' );
source_import_reconciliation_assert( $class::valid_result( array( 'schema_version' => 1, 'state' => 'resume_required', 'application' => $blob_ready, 'reason_code' => 'accepted' ) ), 'resume-required result accepts a blob-ready descriptor' );
$known_copying = array_replace( $descriptor, array( 'recovery_state' => 'known_blob' ) );
source_import_reconciliation_assert( $class::valid_result( array( 'schema_version' => 1, 'state' => 'current', 'application' => $known_copying, 'reason_code' => 'accepted' ) ), 'current result may retain a known-blob marker' );
source_import_reconciliation_assert( $class::valid_result( array( 'schema_version' => 1, 'state' => 'resume_required', 'application' => $known_copying, 'reason_code' => 'accepted' ) ), 'resume-required result leaves marker clearing to normal progress' );
$known_blob_result = array( 'schema_version' => 1, 'state' => 'recovery_required', 'application' => array_replace( $descriptor, array( 'recovery_state' => 'known_blob' ) ), 'reason_code' => 'forbidden' );
foreach ( $class::RECOVERY_REASONS as $reason ) {
	$known_blob_result['reason_code'] = $reason;
	source_import_reconciliation_assert( $class::valid_result( $known_blob_result ), "recovery-required result accepts {$reason}" );
}
foreach ( $class::FAILURE_REASONS as $state => $reasons ) {
	foreach ( $reasons as $reason ) {
		source_import_reconciliation_assert( $class::valid_result( array( 'schema_version' => 1, 'state' => $state, 'application' => null, 'reason_code' => $reason ) ), "{$state} result accepts finite {$reason} failure" );
	}
}
foreach ( array( 'failed' => 'not_ready', 'conflict' => 'transient_failure', 'unavailable' => 'forbidden' ) as $state => $reason ) {
	source_import_reconciliation_assert( ! $class::valid_result( array( 'schema_version' => 1, 'state' => $state, 'application' => null, 'reason_code' => $reason ) ), "{$state} rejects mismatched {$reason} reason" );
}
foreach ( array( 'current', 'resume_required' ) as $state ) {
	source_import_reconciliation_assert( ! $class::valid_result( array( 'schema_version' => 1, 'state' => $state, 'application' => null, 'reason_code' => 'accepted' ) ), "{$state} result requires a descriptor" );
	source_import_reconciliation_assert( ! $class::valid_result( array( 'schema_version' => 1, 'state' => $state, 'application' => $descriptor, 'reason_code' => 'conflict' ) ), "{$state} result requires accepted reason" );
}
source_import_reconciliation_assert( ! $class::valid_result( array( 'schema_version' => 1, 'state' => 'recovery_required', 'application' => $descriptor, 'reason_code' => 'conflict' ) ), 'recovery-required result requires known_blob' );
source_import_reconciliation_assert( ! $class::valid_result( array( 'schema_version' => 1, 'state' => 'recovery_required', 'application' => array_replace( $descriptor, array( 'recovery_state' => 'known_blob' ) ), 'reason_code' => 'accepted' ) ), 'recovery-required result requires an accepted recovery reason' );
source_import_reconciliation_assert( ! $class::valid_result( array( 'schema_version' => 1, 'state' => 'failed', 'application' => $descriptor, 'reason_code' => 'conflict' ) ), 'failure result cannot project an application' );
source_import_reconciliation_assert( ! $class::valid_result( array( 'schema_version' => 1, 'state' => 'current', 'application' => $descriptor, 'reason_code' => 'accepted', 'path' => '/srv/library' ) ), 'result rejects extra fields' );
source_import_reconciliation_assert( ! $class::valid_result( array( 'schema_version' => '1', 'state' => 'current', 'application' => $descriptor, 'reason_code' => 'accepted' ) ), 'result rejects numeric-string schema version' );
$result_reordered = array( 'state' => 'current', 'schema_version' => 1, 'application' => $descriptor, 'reason_code' => 'accepted' );
source_import_reconciliation_assert( ! $class::valid_result( $result_reordered ), 'result rejects reordered keys' );

$source = SOURCE_IMPORT_RECONCILIATION_TEST_SOURCE;
foreach ( array( 'add_action(', 'add_filter(', 'register_rest_route(', 'wp_remote_', 'wp_schedule_', 'file_get_contents(', 'file_put_contents(', 'fopen(', 'scandir(', 'curl_exec(', 'proc_open(', 'shell_exec(', 'random_bytes(', 'random_int(', 'mysqli', 'new PDO', 'new ', '$wpdb', 'get_option(', 'update_option(', 'INSERT INTO', 'UPDATE ', 'DELETE FROM', 'wp_insert_post', 'wp_update_post', 'wp_delete_post', 'global ' ) as $forbidden ) {
	source_import_reconciliation_assert( false === stripos( $source, $forbidden ), "reconciliation contract must not contain {$forbidden}" );
}
source_import_reconciliation_assert( false !== strpos( $source, "require_once __DIR__ . '/class-free-library-source-import-application-journal-contract.php'" ), 'reconciliation reuses the existing application journal reference and descriptor boundary' );
source_import_reconciliation_assert( false !== strpos( $source, "require_once __DIR__ . '/class-free-library-source-import-application-execution-contract.php'" ), 'reconciliation reuses the existing managed-blob reference boundary' );

fwrite( STDOUT, "Source import application reconciliation contract tests passed.\n" );

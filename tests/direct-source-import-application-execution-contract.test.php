<?php
/**
 * Focused pure-contract coverage for direct reviewed-import execution.
 */
define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

function direct_source_import_execution_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function direct_source_import_execution_same( $expected, $actual, string $message ): void {
	direct_source_import_execution_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-direct-source-import-application-execution-contract.php';

$class = 'Free_Library_Direct_Source_Import_Application_Execution_Contract';
direct_source_import_execution_assert( class_exists( $class ), 'direct execution contract loads with only ABSPATH defined' );
$reflection = new ReflectionClass( $class );
direct_source_import_execution_assert( $reflection->isFinal(), 'direct execution contract is final' );
direct_source_import_execution_same( null, $reflection->getConstructor(), 'direct execution contract has no constructor' );

$schema = $class::schema();
direct_source_import_execution_same(
	array( 'schema_version', 'contract_domain', 'posture', 'transport_safe', 'byte_work', 'commands', 'forbidden_fields', 'authority', 'runtime' ),
	array_keys( $schema ),
	'direct execution schema key order is stable'
);
direct_source_import_execution_same( 1, $schema['schema_version'], 'direct execution schema is version one' );
direct_source_import_execution_same( $class::CONTRACT_DOMAIN, $schema['contract_domain'], 'direct execution domain is fixed' );
direct_source_import_execution_same( 'require_only_internal_trusted_execution', $schema['posture'], 'direct execution is internal-only' );
direct_source_import_execution_same( false, $schema['transport_safe'], 'direct execution is not transport safe' );
direct_source_import_execution_same( false, $schema['byte_work'], 'direct execution contract does no byte work' );
direct_source_import_execution_same(
	array( 'schema_version', 'intent', 'admission' ),
	$schema['commands']['prepare']['exact_keys'],
	'prepare command keys are exact'
);
direct_source_import_execution_same(
	array( 'schema_version', 'application_ref', 'expected_revision', 'admission' ),
	$schema['commands']['probe_authority']['exact_keys'],
	'probe request keys are exact'
);
direct_source_import_execution_same(
	array( 'schema_version', 'application_ref', 'expected_revision', 'source_uuid', 'source_object_id', 'source_configuration_generation', 'source_object_observation_revision', 'expected_size_bytes', 'expected_etag_fingerprint', 'admission' ),
	$schema['commands']['finalization_receipt']['exact_keys'],
	'finalization receipt keys are exact'
);
direct_source_import_execution_same( 1, $schema['commands']['probe_authority']['expected_revision'], 'probe is for the prepared revision only' );
direct_source_import_execution_same( 1, $schema['commands']['finalization_receipt']['expected_revision'], 'finalization is for the prepared revision only' );
direct_source_import_execution_same( false, $schema['authority']['bytes'], 'contract grants no byte authority' );
direct_source_import_execution_same( false, $schema['authority']['delivery'], 'contract grants no delivery authority' );
direct_source_import_execution_same( false, $schema['authority']['policy'], 'contract grants no policy authority' );
direct_source_import_execution_same( false, $schema['authority']['persist'], 'contract grants no persistence authority' );
direct_source_import_execution_same( false, $schema['runtime']['io'], 'contract performs no I/O' );
direct_source_import_execution_same( false, $schema['runtime']['persistence'], 'contract performs no persistence' );

$source_uuid = 'abcdefab-cdef-4abc-8def-abcdefabcdef';
$source_object_id = 'bcdefabc-defa-4bcd-8efa-bcdefabcdefa';
$review_ref = Free_Library_Source_Import_Review_Journal_Contract::review_ref_from_uuid( '33333333-3333-4333-8333-333333333333' );
$intent = array(
	'schema_version'         => 1,
	'review_ref'             => $review_ref,
	'review_revision'        => 1,
	'entry_fingerprint'      => str_repeat( 'a', 64 ),
	'target_item_id'         => 11,
	'target_item_version_id' => 21,
	'strategy'               => 'bind_source_object',
	'blob_store_alias'       => null,
	'actor'                  => 31,
);
$admission_material = array(
	'schema_version'                  => 1,
	'source_uuid'                     => $source_uuid,
	'source_type'                     => 'local_mount',
	'source_configuration_generation' => 7,
	'ownership_model'                 => 'externally_owned',
	'retention_responsibility'        => 'operator_retained',
	'read_only'                       => true,
	'direct_delivery'                 => true,
	'library_delete_authority'        => false,
);
$admission = Free_Library_Direct_Source_Admission_Contract::materialize_admission( $admission_material );
direct_source_import_execution_assert( is_array( $admission ), 'fixture admission materializes through c6a' );

$prepare = array( 'schema_version' => 1, 'intent' => $intent, 'admission' => $admission );
direct_source_import_execution_same( $prepare, $class::validate_prepare( $prepare ), 'exact direct prepare command is accepted unchanged' );
$prepare_input = $prepare;
$class::validate_prepare( $prepare_input );
direct_source_import_execution_same( $prepare, $prepare_input, 'prepare validation does not mutate caller input' );

$managed_intent = $intent;
$managed_intent['strategy'] = 'copy_to_managed_blob';
$managed_intent['blob_store_alias'] = 'primary_library';
$managed_prepare = $prepare;
$managed_prepare['intent'] = $managed_intent;
direct_source_import_execution_same( null, $class::validate_prepare( $managed_prepare ), 'managed-copy intent is rejected by direct preparation' );

$prepare_negative = array(
	'schema_version' => '1',
	'intent'         => $intent,
	'admission'      => $admission,
);
direct_source_import_execution_same( null, $class::validate_prepare( $prepare_negative ), 'numeric command schema version is rejected' );
$reordered_prepare = array( 'intent' => $intent, 'schema_version' => 1, 'admission' => $admission );
direct_source_import_execution_same( null, $class::validate_prepare( $reordered_prepare ), 'reordered prepare keys are rejected' );
$extra_prepare = $prepare;
$extra_prepare['path'] = '/srv/library/book.pdf';
direct_source_import_execution_same( null, $class::validate_prepare( $extra_prepare ), 'prepare rejects a path injection' );
$missing_prepare = $prepare;
unset( $missing_prepare['admission'] );
direct_source_import_execution_same( null, $class::validate_prepare( $missing_prepare ), 'prepare rejects a missing admission' );
$bad_prepare_admission = $prepare;
$bad_prepare_admission['admission']['source_configuration_generation'] = 8;
direct_source_import_execution_same( null, $class::validate_prepare( $bad_prepare_admission ), 'prepare rejects an admission fingerprint drift' );
$bad_prepare_intent = $prepare;
$bad_prepare_intent['intent']['locator'] = 'mount-a/book.pdf';
direct_source_import_execution_same( null, $class::validate_prepare( $bad_prepare_intent ), 'prepare rejects a locator injection in intent' );

$application_ref = 'import_application_v1_44444444-4444-4444-8444-444444444444';
$probe = array( 'schema_version' => 1, 'application_ref' => $application_ref, 'expected_revision' => 1, 'admission' => $admission );
direct_source_import_execution_same( $probe, $class::validate_probe_authority( $probe ), 'exact authority probe is accepted unchanged' );
foreach ( array( 'schema_version' => '1', 'expected_revision' => '1', 'application_ref' => strtoupper( $application_ref ) ) as $field => $value ) {
	$invalid = $probe;
	$invalid[ $field ] = $value;
	direct_source_import_execution_same( null, $class::validate_probe_authority( $invalid ), "probe rejects invalid {$field}" );
}
$invalid_probe_revision = $probe;
$invalid_probe_revision['expected_revision'] = 2;
direct_source_import_execution_same( null, $class::validate_probe_authority( $invalid_probe_revision ), 'probe rejects a later revision' );
$reordered_probe = array( 'application_ref' => $application_ref, 'schema_version' => 1, 'expected_revision' => 1, 'admission' => $admission );
direct_source_import_execution_same( null, $class::validate_probe_authority( $reordered_probe ), 'reordered probe keys are rejected' );
$bad_probe_admission = $probe;
$bad_probe_admission['admission']['source_configuration_generation'] = 8;
direct_source_import_execution_same( null, $class::validate_probe_authority( $bad_probe_admission ), 'probe rejects admission fingerprint drift' );
$extra_probe = $probe;
$extra_probe['path'] = '/srv/library/book.pdf';
direct_source_import_execution_same( null, $class::validate_probe_authority( $extra_probe ), 'probe rejects a path injection' );

$receipt = array(
	'schema_version'                    => 1,
	'application_ref'                   => $application_ref,
	'expected_revision'                 => 1,
	'source_uuid'                       => $source_uuid,
	'source_object_id'                 => $source_object_id,
	'source_configuration_generation'  => 7,
	'source_object_observation_revision' => 3,
	'expected_size_bytes'               => 1234,
	'expected_etag_fingerprint'        => str_repeat( 'b', 64 ),
	'admission'                         => $admission,
);
direct_source_import_execution_same( $receipt, $class::validate_finalization_receipt( $receipt ), 'exact finalization receipt is accepted unchanged' );
$receipt_input = $receipt;
$class::validate_finalization_receipt( $receipt_input );
direct_source_import_execution_same( $receipt, $receipt_input, 'finalization validation does not mutate caller input' );

foreach ( array( 'schema_version' => '1', 'expected_revision' => '1', 'source_configuration_generation' => '7', 'source_object_observation_revision' => '3', 'expected_size_bytes' => '1234' ) as $field => $value ) {
	$invalid = $receipt;
	$invalid[ $field ] = $value;
	direct_source_import_execution_same( null, $class::validate_finalization_receipt( $invalid ), "finalization rejects numeric-string {$field}" );
}
foreach ( array( 'source_uuid' => strtoupper( $source_uuid ), 'source_object_id' => strtoupper( $source_object_id ), 'expected_etag_fingerprint' => strtoupper( str_repeat( 'b', 64 ) ) ) as $field => $value ) {
	$invalid = $receipt;
	$invalid[ $field ] = $value;
	direct_source_import_execution_same( null, $class::validate_finalization_receipt( $invalid ), "finalization rejects non-lowercase {$field}" );
}
foreach ( array( array( 'source_configuration_generation', 0 ), array( 'source_object_observation_revision', 0 ), array( 'expected_size_bytes', -1 ), array( 'expected_size_bytes', 9007199254740992 ) ) as $change ) {
	$field = $change[0];
	$value = $change[1];
	$invalid = $receipt;
	$invalid[ $field ] = $value;
	direct_source_import_execution_same( null, $class::validate_finalization_receipt( $invalid ), "finalization rejects out-of-range {$field}" );
}
$zero_size = $receipt;
$zero_size['expected_size_bytes'] = 0;
direct_source_import_execution_assert( is_array( $class::validate_finalization_receipt( $zero_size ) ), 'zero-byte evidence is accepted' );
$maximum_size = $receipt;
$maximum_size['expected_size_bytes'] = 9007199254740991;
direct_source_import_execution_assert( is_array( $class::validate_finalization_receipt( $maximum_size ) ), 'maximum bounded size is accepted' );

foreach ( array( 'source_uuid' => 'cdefabcd-efab-4cde-8fab-cdefabcdefab', 'source_configuration_generation' => 8 ) as $field => $value ) {
	$invalid = $receipt;
	$invalid[ $field ] = $value;
	direct_source_import_execution_same( null, $class::validate_finalization_receipt( $invalid ), "finalization rejects {$field} drift" );
}
$admission_source_drift = $receipt;
$admission_source_drift['admission'] = Free_Library_Direct_Source_Admission_Contract::materialize_admission( array_replace( $admission_material, array( 'source_uuid' => 'cdefabcd-efab-4cde-8fab-cdefabcdefab' ) ) );
direct_source_import_execution_same( null, $class::validate_finalization_receipt( $admission_source_drift ), 'finalization rejects admission source drift' );
$admission_generation_drift = $receipt;
$admission_generation_drift['admission'] = Free_Library_Direct_Source_Admission_Contract::materialize_admission( array_replace( $admission_material, array( 'source_configuration_generation' => 8 ) ) );
direct_source_import_execution_same( null, $class::validate_finalization_receipt( $admission_generation_drift ), 'finalization rejects admission generation drift' );
$admission_fingerprint_drift = $receipt;
$admission_fingerprint_drift['admission']['admission_fingerprint'] = str_repeat( 'c', 64 );
direct_source_import_execution_same( null, $class::validate_finalization_receipt( $admission_fingerprint_drift ), 'finalization rejects an old or forged admission fingerprint' );

foreach ( array( 'path', 'locator', 'source_ref', 'policy', 'policy_decision', 'binding', 'binding_id', 'binding_revision', 'binding_fingerprint', 'proof', 'proof_fingerprint', 'client_fingerprint' ) as $forbidden ) {
	$invalid = $receipt;
	$invalid[ $forbidden ] = 'injected';
	direct_source_import_execution_same( null, $class::validate_finalization_receipt( $invalid ), "finalization rejects {$forbidden} injection" );
}
$admission_path = $receipt;
$admission_path['admission']['path'] = '/srv/library/book.pdf';
direct_source_import_execution_same( null, $class::validate_finalization_receipt( $admission_path ), 'finalization rejects a nested path injection' );

$source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-direct-source-import-application-execution-contract.php' );
direct_source_import_execution_assert( false !== $source, 'direct execution contract source is readable' );
foreach ( array( 'add_action(', 'add_filter(', 'register_rest_route(', 'wp_remote_', 'wp_schedule_', 'file_get_contents(', 'file_put_contents(', 'fopen(', 'scandir(', 'proc_open(', 'shell_exec(', 'random_bytes(', 'mysqli', 'new PDO', '$wpdb', 'INSERT INTO', 'UPDATE ', 'DELETE FROM', 'wp_insert_post', 'wp_update_post', 'wp_delete_post' ) as $forbidden ) {
	direct_source_import_execution_assert( false === stripos( $source, $forbidden ), "direct execution contract must not contain {$forbidden}" );
}
direct_source_import_execution_assert( false !== strpos( $source, "require_once __DIR__ . '/class-free-library-source-import-application-contract.php'" ), 'direct execution reuses the application intent contract' );
direct_source_import_execution_assert( false !== strpos( $source, "require_once __DIR__ . '/class-free-library-direct-source-admission-contract.php'" ), 'direct execution reuses the c6a admission contract' );

fwrite( STDOUT, "Direct source import application execution contract tests passed.\n" );

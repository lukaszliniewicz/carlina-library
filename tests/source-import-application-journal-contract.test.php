<?php
define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-import-application-journal-contract.php';

function source_import_application_contract_assert( $condition, string $message ): void {
	if ( ! $condition ) { fwrite( STDERR, "FAIL: {$message}\n" ); exit( 1 ); }
}

$uuid = '11111111-1111-4111-8111-111111111111';
$ref = 'import_application_v1_' . $uuid;
source_import_application_contract_assert( Free_Library_Source_Import_Application_Journal_Contract::valid_application_ref( $ref ), 'accepts the exact lower-case v4 application reference' );
source_import_application_contract_assert( $uuid === Free_Library_Source_Import_Application_Journal_Contract::uuid_from_ref( $ref ), 'extracts UUID from application reference' );
source_import_application_contract_assert( $ref === Free_Library_Source_Import_Application_Journal_Contract::ref_from_uuid( $uuid ), 'rebuilds application reference' );
source_import_application_contract_assert( null === Free_Library_Source_Import_Application_Journal_Contract::validate_inspect_request( array() ), 'rejects malformed inspection before any authority work' );
source_import_application_contract_assert( null === Free_Library_Source_Import_Application_Journal_Contract::validate_resume_request( array( 'schema_version' => 1, 'application_ref' => $ref, 'expected_revision' => '1' ) ), 'rejects numeric-string revision' );
source_import_application_contract_assert( is_array( Free_Library_Source_Import_Application_Journal_Contract::validate_resume_request( array( 'schema_version' => 1, 'application_ref' => $ref, 'expected_revision' => 2 ) ) ), 'accepts a structural positive expected revision so the journal can report a conflict' );
$descriptor = array( 'application_ref' => $ref, 'revision' => 1, 'lifecycle_state' => 'prepared', 'recovery_state' => 'none', 'strategy' => 'copy_to_managed_blob', 'created_at' => '2026-08-28 12:00:00', 'updated_at' => '2026-08-28 12:00:00', 'prepared_at' => '2026-08-28 12:00:00', 'blob_ready_at' => null, 'applied_at' => null );
source_import_application_contract_assert( Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $descriptor ), 'accepts only the prepared redacted descriptor' );
source_import_application_contract_assert( Free_Library_Source_Import_Application_Journal_Contract::valid_result( array( 'schema_version' => 1, 'state' => 'ok', 'application' => $descriptor, 'reason_code' => 'accepted' ) ), 'accepts exact success envelope' );
$copying = $descriptor;
$copying['revision']    = 2;
$copying['lifecycle_state'] = 'copying';
$copying['updated_at']  = '2026-08-28 12:01:00';
source_import_application_contract_assert( Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $copying ), 'accepts the managed-copy copying descriptor' );
$known_copying = $copying;
$known_copying['recovery_state'] = 'known_blob';
source_import_application_contract_assert( Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $known_copying ), 'accepts a redacted known-blob copying descriptor' );
$known_prepared = $descriptor;
$known_prepared['recovery_state'] = 'known_blob';
source_import_application_contract_assert( ! Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $known_prepared ), 'rejects known-blob recovery before copying' );
$blob_ready = $copying;
$blob_ready['revision']       = 3;
$blob_ready['lifecycle_state'] = 'blob_ready';
$blob_ready['updated_at']     = '2026-08-28 12:02:00';
$blob_ready['blob_ready_at']  = '2026-08-28 12:02:00';
source_import_application_contract_assert( Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $blob_ready ), 'accepts the managed-copy blob-ready descriptor' );
$known_blob_ready = $blob_ready;
$known_blob_ready['recovery_state'] = 'known_blob';
$known_blob_ready['updated_at'] = '2026-08-28 12:03:00';
source_import_application_contract_assert( Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $known_blob_ready ), 'accepts a redacted known-blob blob-ready descriptor' );
$known_blob_ready_early = $known_blob_ready;
$known_blob_ready_early['updated_at'] = '2026-08-28 12:01:59';
source_import_application_contract_assert( ! Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $known_blob_ready_early ), 'rejects a known-blob marker timestamp preceding blob readiness' );
$known_blob_ready_malformed = $known_blob_ready;
$known_blob_ready_malformed['updated_at'] = '2026-13-28 12:03:00';
source_import_application_contract_assert( ! Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $known_blob_ready_malformed ), 'rejects malformed known-blob marker time' );
$normal_blob_ready_later = $blob_ready;
$normal_blob_ready_later['updated_at'] = '2026-08-28 12:03:00';
source_import_application_contract_assert( ! Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $normal_blob_ready_later ), 'normal blob-ready descriptors retain exact immutable checkpoint time' );
$applied = $blob_ready;
$applied['revision']       = 4;
$applied['lifecycle_state'] = 'applied';
$applied['updated_at']     = '2026-08-28 12:03:00';
$applied['applied_at']     = '2026-08-28 12:03:00';
source_import_application_contract_assert( Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $applied ), 'accepts the managed-copy applied descriptor' );
$known_applied = $applied;
$known_applied['recovery_state'] = 'known_blob';
source_import_application_contract_assert( ! Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $known_applied ), 'rejects known-blob recovery after application' );

$direct = $descriptor;
$direct['strategy'] = 'bind_source_object';
source_import_application_contract_assert( Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $direct ), 'accepts the direct prepared descriptor' );
$direct_applied = $direct;
$direct_applied['revision']       = 2;
$direct_applied['lifecycle_state'] = 'applied';
$direct_applied['updated_at']     = '2026-08-28 12:04:00';
$direct_applied['applied_at']     = '2026-08-28 12:04:00';
source_import_application_contract_assert( Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $direct_applied ), 'accepts the direct applied descriptor' );
$known_direct = $direct;
$known_direct['revision'] = 2;
$known_direct['lifecycle_state'] = 'copying';
$known_direct['updated_at'] = '2026-08-28 12:04:00';
$known_direct['recovery_state'] = 'known_blob';
source_import_application_contract_assert( ! Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $known_direct ), 'rejects known-blob recovery for direct applications' );
source_import_application_contract_assert( Free_Library_Source_Import_Application_Journal_Contract::valid_result( array( 'schema_version' => 1, 'state' => 'ok', 'application' => $direct_applied, 'reason_code' => 'accepted' ) ), 'accepts the direct applied success envelope' );

$direct_copying = $direct_applied;
$direct_copying['revision']        = 2;
$direct_copying['lifecycle_state'] = 'copying';
$direct_copying['applied_at']      = null;
source_import_application_contract_assert( ! Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $direct_copying ), 'rejects a direct copying descriptor' );
$direct_blob_ready = $direct_applied;
$direct_blob_ready['revision']        = 3;
$direct_blob_ready['lifecycle_state'] = 'blob_ready';
$direct_blob_ready['blob_ready_at']   = '2026-08-28 12:04:00';
$direct_blob_ready['applied_at']      = null;
source_import_application_contract_assert( ! Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $direct_blob_ready ), 'rejects a direct blob-ready descriptor' );
$direct_with_blob_time = $direct_applied;
$direct_with_blob_time['blob_ready_at'] = '2026-08-28 12:04:00';
source_import_application_contract_assert( ! Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $direct_with_blob_time ), 'direct descriptors retain a null blob-ready timestamp' );
$direct_prepared_applied = $direct;
$direct_prepared_applied['applied_at'] = '2026-08-28 12:04:00';
source_import_application_contract_assert( ! Free_Library_Source_Import_Application_Journal_Contract::valid_descriptor( $direct_prepared_applied ), 'direct prepared descriptors retain a null applied timestamp' );
fwrite( STDOUT, "source import application journal contract tests passed\n" );

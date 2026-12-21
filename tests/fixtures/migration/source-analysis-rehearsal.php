<?php

/**
 * Disposable real-database rehearsal for P3-04d.2's immutable analysis store.
 *
 * This fixture seeds only canonical source-scan authority rows. It does not
 * inspect source bytes, invoke an analyzer, resolve a key, or create catalogue
 * ownership. The blinded content value is synthetic evidence supplied to the
 * transport-free store exactly as a later analyzer would supply it.
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	throw new RuntimeException( 'Source-analysis rehearsal requires disposable WP-CLI.' );
}

function free_library_source_analysis_rehearsal_require( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

function free_library_source_analysis_rehearsal_canonical_fingerprint( array $value ): string {
	$encoded = Free_Library_Source_Canonical_JSON::encode( $value );
	free_library_source_analysis_rehearsal_require( 'accepted' === ( $encoded['state'] ?? null ), 'Disposable analysis material was not canonical.' );
	return (string) $encoded['fingerprint'];
}

/** @return array{row:array<string,mixed>,evidence_fingerprint:string,entry_fingerprint:string} */
function free_library_source_analysis_rehearsal_object( string $source_uuid, string $object_uuid, int $id, string $locator, int $size, string $timestamp ): array {
	$identity = array(
		'identity_kind'  => 'source_locator',
		'locator_ref'    => $locator,
		'schema_version' => 1,
		'source_id'      => $source_uuid,
	);
	$identity_fingerprint = free_library_source_analysis_rehearsal_canonical_fingerprint( $identity );
	$locator_fingerprint  = hash( 'sha256', $locator );
	$display_name         = basename( $locator );
	$etag_fingerprint     = hash( 'sha256', 'analysis-etag:' . $locator );
	$evidence             = array(
		'source_uuid'                     => $source_uuid,
		'source_configuration_generation' => 1,
		'identity_kind'                   => 'source_locator',
		'identity_fingerprint'            => $identity_fingerprint,
		'source_locator'                  => $locator,
		'locator_fingerprint'             => $locator_fingerprint,
		'availability'                    => 'available',
		'display_name'                    => $display_name,
		'media_type'                      => 'application/pdf',
		'size_bytes'                      => $size,
		'modified_at'                     => null,
		'etag_fingerprint'                => $etag_fingerprint,
		'checksum_algorithm'              => null,
		'checksum_fingerprint'            => null,
	);
	return array(
		'row' => array(
			'id'                              => $id,
			'object_uuid'                     => $object_uuid,
			'source_id'                       => null,
			'source_configuration_generation' => 1,
			'identity_kind'                   => 'source_locator',
			'identity_fingerprint'            => $identity_fingerprint,
			'locator_ref'                     => $locator,
			'locator_fingerprint'              => $locator_fingerprint,
			'observation_revision'             => 1,
			'observation_state'                => 'available',
			'display_name'                    => $display_name,
			'media_type'                      => 'application/pdf',
			'size_bytes'                      => $size,
			'modified_at'                     => null,
			'etag_fingerprint'                => $etag_fingerprint,
			'checksum_algorithm'              => null,
			'checksum_fingerprint'            => null,
			'first_observed_at'               => $timestamp,
			'last_observed_at'                => $timestamp,
			'created_at'                      => $timestamp,
			'updated_at'                      => $timestamp,
		),
		'evidence_fingerprint' => free_library_source_analysis_rehearsal_canonical_fingerprint( $evidence ),
		'entry_fingerprint'    => hash( 'sha256', "free-library/source-scan-entry/v1\0{$object_uuid}" ),
	);
}

/** @return array<string,mixed> */
function free_library_source_analysis_rehearsal_document( ?string $content_fingerprint = null, string $state = 'complete', string $reason = 'accepted' ): array {
	$complete = 'complete' === $state;
	return array(
		'analysis_state'                  => $state,
		'reason_code'                     => $reason,
		'detected_media_type'             => 'application/pdf',
		'classifier_kind'                 => 'signature',
		'classifier_version'              => 1,
		'sniffed_bytes'                   => $complete ? 42 : 0,
		'hashed_bytes'                    => null === $content_fingerprint ? 0 : 42,
		'metadata_status'                 => 'complete' === $state ? 'not_attempted' : ( 'partial' === $state ? 'not_attempted' : 'unsupported' ),
		'content_fingerprint_kind'        => null === $content_fingerprint ? null : 'hmac_sha256_installation_v1',
		'content_fingerprint_key_version' => null === $content_fingerprint ? null : 1,
		'content_fingerprint'              => $content_fingerprint,
	);
}

function free_library_source_analysis_rehearsal_count( wpdb $wpdb, string $table ): int {
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table names come from the validated schema descriptor.
}

global $wpdb;

$tables = Free_Library_Source_Boundary_Storage::table_names();
free_library_source_analysis_rehearsal_require( is_array( $tables ) && 28 === count( $tables ), 'Disposable analysis rehearsal requires all twenty-eight schema-v12 tables.' );
$schema = Free_Library_Source_Boundary_Migration::verify();
free_library_source_analysis_rehearsal_require( is_array( $schema ) && true === ( $schema['verified'] ?? false ) && 12 === (int) ( $schema['schema_version'] ?? 0 ) && 'ready' === ( $schema['schema_state'] ?? null ), 'Disposable analysis rehearsal requires exact ready schema-v12 evidence.' );
free_library_source_analysis_rehearsal_require( str_ends_with( $tables['source_import_applications'], '_free_library_source_import_application' ) && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_applications']}" ), 'Disposable analysis rehearsal requires the singular, empty application table.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated descriptor.
free_library_source_analysis_rehearsal_require( class_exists( 'Free_Library_Source_Scan_Analysis_Store' ), 'The source-analysis store is not loaded by the packaged plugin.' );

$source_uuid = '77777777-7777-4777-8777-777777777771';
$object_one_uuid = '77777777-7777-4777-8777-777777777772';
$object_two_uuid = '77777777-7777-4777-8777-777777777773';
$analysis_one_uuid = '77777777-7777-4777-8777-777777777774';
$analysis_two_uuid = '77777777-7777-4777-8777-777777777775';
$candidate_uuid = '77777777-7777-4777-8777-777777777776';
$partial_uuid = '77777777-7777-4777-8777-777777777777';
$scan_ref = 'scan_v1_analysis_realdb_20260826';
$scan_fingerprint = hash( 'sha256', $scan_ref );
$policy_fingerprint = hash( 'sha256', 'analysis-policy-realdb-v1' );
$partial_policy_fingerprint = hash( 'sha256', 'analysis-policy-realdb-partial-v1' );
$content_fingerprint = hash( 'sha256', 'synthetic-installation-blinded-content-v1' );
$timestamp = '2026-08-26 12:00:00';

$inserted = $wpdb->insert(
	$tables['catalogue_sources'],
	array(
		'source_uuid'              => $source_uuid,
		'source_type'              => 'local_mount',
		'label'                    => 'Disposable source-analysis source',
		'enabled'                  => 1,
		'configuration_ref'        => 'cfg_v1_analysis_realdb',
		'credential_ref'           => null,
		'configuration_generation' => 1,
		'readiness_state'          => 'ready',
		'readiness_code'           => null,
		'cursor_ref'               => null,
		'cursor_fingerprint'       => null,
		'revision'                 => 1,
		'created_by'               => 9,
		'updated_by'               => 9,
		'created_at'               => $timestamp,
		'updated_at'               => $timestamp,
	)
);
free_library_source_analysis_rehearsal_require( 1 === $inserted, 'Could not seed the disposable analysis source.' );
$source_id = (int) $wpdb->insert_id;
free_library_source_analysis_rehearsal_require( 0 < $source_id, 'Disposable analysis source did not receive an id.' );

$completed_cursor = Free_Library_Source_Canonical_JSON::encode(
	array(
		'schema_version' => 1,
		'ordering'       => 'bytewise-v1',
		'frames'         => array(),
	)
);
free_library_source_analysis_rehearsal_require( 'accepted' === ( $completed_cursor['state'] ?? null ), 'Could not build the canonical completed cursor fixture.' );
$inserted = $wpdb->insert(
	$tables['source_scan_sessions'],
	array(
		'scan_ref'                        => $scan_ref,
		'scan_fingerprint'                => $scan_fingerprint,
		'source_id'                       => $source_id,
		'source_configuration_generation' => 1,
		'traversal_contract_version'      => 1,
		'traversal_policy_fingerprint'    => hash( 'sha256', 'analysis-traversal-policy-v1' ),
		'lifecycle_state'                 => 'completed',
		'revision'                        => 3,
		'cursor_state'                    => $completed_cursor['payload'],
		'cursor_fingerprint'              => $completed_cursor['fingerprint'],
		'examined_count'                  => 2,
		'observed_count'                  => 2,
		'finding_count'                   => 0,
		'created_by'                      => 9,
		'updated_by'                      => 9,
		'created_at'                      => $timestamp,
		'updated_at'                      => $timestamp,
		'completed_at'                    => $timestamp,
	)
);
free_library_source_analysis_rehearsal_require( 1 === $inserted, 'Could not seed the completed disposable analysis scan.' );
$scan_id = (int) $wpdb->insert_id;
free_library_source_analysis_rehearsal_require( 0 < $scan_id, 'Disposable analysis scan did not receive an id.' );

$object_one = free_library_source_analysis_rehearsal_object( $source_uuid, $object_one_uuid, 0, 'analysis/one.pdf', 42, $timestamp );
$object_two = free_library_source_analysis_rehearsal_object( $source_uuid, $object_two_uuid, 0, 'analysis/two.pdf', 42, $timestamp );
foreach ( array( $object_one, $object_two ) as $object ) {
	$row = $object['row'];
	unset( $row['id'] );
	$row['source_id'] = $source_id;
	free_library_source_analysis_rehearsal_require( 1 === $wpdb->insert( $tables['source_objects'], $row ), 'Could not seed a disposable source object.' );
}
$object_one_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['source_objects']} WHERE object_uuid = %s", $object_one_uuid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated schema descriptor.
$object_two_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['source_objects']} WHERE object_uuid = %s", $object_two_uuid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated schema descriptor.
free_library_source_analysis_rehearsal_require( 0 < $object_one_id && 0 < $object_two_id, 'Disposable source objects did not receive ids.' );

foreach ( array( array( $object_one, $object_one_id ), array( $object_two, $object_two_id ) ) as $membership ) {
	free_library_source_analysis_rehearsal_require( 1 === $wpdb->insert( $tables['source_scan_entries'], array( 'scan_id' => $scan_id, 'entry_fingerprint' => $membership[0]['entry_fingerprint'], 'source_object_id' => $membership[1], 'source_object_observation_revision' => 1, 'entry_state' => 'observed', 'evidence_fingerprint' => $membership[0]['evidence_fingerprint'], 'reason_code' => null, 'created_at' => $timestamp ) ), 'Could not seed a disposable observed scan entry.' );
}
$entry_one_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['source_scan_entries']} WHERE scan_id = %d AND entry_fingerprint = %s", $scan_id, $object_one['entry_fingerprint'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated schema descriptor.
$entry_two_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['source_scan_entries']} WHERE scan_id = %d AND entry_fingerprint = %s", $scan_id, $object_two['entry_fingerprint'] ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated schema descriptor.
free_library_source_analysis_rehearsal_require( 0 < $entry_one_id && 0 < $entry_two_id, 'Disposable observed entries did not receive ids.' );

$uuid_values = array( $analysis_one_uuid, $analysis_two_uuid, $candidate_uuid, $partial_uuid );
$store = new Free_Library_Source_Scan_Analysis_Store(
	$wpdb,
	$wpdb->prefix,
	array( 'Free_Library_Source_Boundary_Migration', 'verify' ),
	static function () use ( &$uuid_values ): string {
		return (string) array_shift( $uuid_values );
	},
	static function () use ( $timestamp ): string {
		return $timestamp;
	}
);
$request = static function ( string $entry_fingerprint, array $analysis, string $policy, int $actor = 9 ) use ( $scan_ref ): array {
	return array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'entry_fingerprint' => $entry_fingerprint, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => $policy, 'analysis' => $analysis, 'actor' => $actor );
};
$target = $store->load_local_analysis_target( array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'entry_fingerprint' => $object_one['entry_fingerprint'] ) );
free_library_source_analysis_rehearsal_require( 'ok' === ( $target['state'] ?? null ) && $source_uuid === ( $target['target']['source_id'] ?? null ) && 'analysis/one.pdf' === ( $target['target']['source_object_ref']['locator_ref'] ?? null ) && 42 === ( $target['target']['size_bytes'] ?? null ) && $object_one['row']['etag_fingerprint'] === ( $target['target']['etag_fingerprint'] ?? null ), 'Trusted local analysis target did not reproduce the exact real-database discovery preimage.' );
$target_serialized = serialize( $target );
free_library_source_analysis_rehearsal_require( false === strpos( $target_serialized, $content_fingerprint ) && false === strpos( $target_serialized, 'analysis_ref' ), 'Trusted local target unexpectedly projected analysis evidence.' );
$complete = free_library_source_analysis_rehearsal_document( $content_fingerprint );
$first_analysis_count = free_library_source_analysis_rehearsal_count( $wpdb, $tables['source_scan_entry_analyses'] );
$authority_candidate_count = free_library_source_analysis_rehearsal_count( $wpdb, $tables['source_scan_duplicate_candidates'] );
$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['source_scan_sessions']} SET revision = 2 WHERE id = %d", $scan_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated schema descriptor.
free_library_source_analysis_rehearsal_require( 1 === $updated, 'Could not stage a below-minimum completed scan revision.' );
$bad_revision = $store->record( $request( $object_one['entry_fingerprint'], $complete, $policy_fingerprint ) );
free_library_source_analysis_rehearsal_require( 'unavailable' === ( $bad_revision['state'] ?? null ) && $first_analysis_count === free_library_source_analysis_rehearsal_count( $wpdb, $tables['source_scan_entry_analyses'] ) && $authority_candidate_count === free_library_source_analysis_rehearsal_count( $wpdb, $tables['source_scan_duplicate_candidates'] ), 'Below-minimum completed revision authorized an analysis write.' );
$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['source_scan_sessions']} SET revision = 3, cursor_state = %s, cursor_fingerprint = %s WHERE id = %d", '{}', hash( 'sha256', '{}' ), $scan_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated schema descriptor.
free_library_source_analysis_rehearsal_require( 1 === $updated, 'Could not stage a noncanonical completed cursor.' );
$bad_cursor = $store->record( $request( $object_one['entry_fingerprint'], $complete, $policy_fingerprint ) );
free_library_source_analysis_rehearsal_require( 'unavailable' === ( $bad_cursor['state'] ?? null ) && $first_analysis_count === free_library_source_analysis_rehearsal_count( $wpdb, $tables['source_scan_entry_analyses'] ), 'Noncanonical completed cursor authorized an analysis write.' );
$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['source_scan_sessions']} SET cursor_state = %s, cursor_fingerprint = %s WHERE id = %d", $completed_cursor['payload'], hash( 'sha256', 'wrong-cursor-fingerprint' ), $scan_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated schema descriptor.
free_library_source_analysis_rehearsal_require( 1 === $updated, 'Could not stage completed cursor-fingerprint drift.' );
$bad_cursor_fingerprint = $store->record( $request( $object_one['entry_fingerprint'], $complete, $policy_fingerprint ) );
free_library_source_analysis_rehearsal_require( 'unavailable' === ( $bad_cursor_fingerprint['state'] ?? null ) && $first_analysis_count === free_library_source_analysis_rehearsal_count( $wpdb, $tables['source_scan_entry_analyses'] ), 'Cursor-fingerprint drift authorized an analysis write.' );
$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['source_scan_sessions']} SET cursor_fingerprint = %s, traversal_contract_version = 4 WHERE id = %d", $completed_cursor['fingerprint'], $scan_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated schema descriptor.
free_library_source_analysis_rehearsal_require( 1 === $updated, 'Could not stage an unknown traversal contract.' );
$bad_traversal = $store->record( $request( $object_one['entry_fingerprint'], $complete, $policy_fingerprint ) );
free_library_source_analysis_rehearsal_require( 'unavailable' === ( $bad_traversal['state'] ?? null ) && $first_analysis_count === free_library_source_analysis_rehearsal_count( $wpdb, $tables['source_scan_entry_analyses'] ), 'Unknown traversal contract authorized an analysis write.' );
foreach ( array( '1', '2' ) as $string_version ) {
	$string_cursor = Free_Library_Source_Canonical_JSON::encode( array( 'schema_version' => $string_version, 'ordering' => 'bytewise-v1', 'frames' => array() ) );
	free_library_source_analysis_rehearsal_require( 'accepted' === ( $string_cursor['state'] ?? null ), 'Could not construct a string-version cursor fixture.' );
	$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['source_scan_sessions']} SET traversal_contract_version = %d, cursor_state = %s, cursor_fingerprint = %s WHERE id = %d", (int) $string_version, $string_cursor['payload'], $string_cursor['fingerprint'], $scan_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated schema descriptor.
	free_library_source_analysis_rehearsal_require( 1 === $updated, 'Could not stage a string cursor schema version.' );
	$string_version_result = $store->record( $request( $object_one['entry_fingerprint'], $complete, $policy_fingerprint ) );
	free_library_source_analysis_rehearsal_require( 'unavailable' === ( $string_version_result['state'] ?? null ) && $first_analysis_count === free_library_source_analysis_rehearsal_count( $wpdb, $tables['source_scan_entry_analyses'] ), 'String cursor schema version authorized an analysis write.' );
}
$updated = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['source_scan_sessions']} SET traversal_contract_version = 1, cursor_state = %s, cursor_fingerprint = %s WHERE id = %d", $completed_cursor['payload'], $completed_cursor['fingerprint'], $scan_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated schema descriptor.
free_library_source_analysis_rehearsal_require( 1 === $updated, 'Could not restore canonical completed scan authority.' );
$first = $store->record( $request( $object_one['entry_fingerprint'], $complete, $policy_fingerprint ) );
free_library_source_analysis_rehearsal_require( 'ok' === ( $first['state'] ?? null ) && 'accepted' === ( $first['reason_code'] ?? null ), 'First immutable analysis record failed.' );
free_library_source_analysis_rehearsal_require( $first_analysis_count + 1 === free_library_source_analysis_rehearsal_count( $wpdb, $tables['source_scan_entry_analyses'] ), 'First immutable analysis record did not write exactly one row.' );
free_library_source_analysis_rehearsal_require( false === strpos( serialize( $first ), $source_uuid ) && false === strpos( serialize( $first ), $object_one_uuid ), 'Analysis record projected source identity.' );

$replay_before = free_library_source_analysis_rehearsal_count( $wpdb, $tables['source_scan_entry_analyses'] );
$replay = $store->record( $request( $object_one['entry_fingerprint'], $complete, $policy_fingerprint ) );
free_library_source_analysis_rehearsal_require( $replay === $first && $replay_before === free_library_source_analysis_rehearsal_count( $wpdb, $tables['source_scan_entry_analyses'] ), 'Exact analysis replay was not zero-write and byte-equivalent.' );

$second = $store->record( $request( $object_two['entry_fingerprint'], $complete, $policy_fingerprint ) );
free_library_source_analysis_rehearsal_require( 'ok' === ( $second['state'] ?? null ), 'Second matching immutable analysis record failed.' );
free_library_source_analysis_rehearsal_require( 1 === free_library_source_analysis_rehearsal_count( $wpdb, $tables['source_scan_duplicate_candidates'] ), 'Second matching analysis did not create exactly one duplicate candidate.' );
$candidate = $wpdb->get_row( "SELECT left_analysis_id, right_analysis_id, basis_kind, basis_fingerprint, evidence_fingerprint FROM {$tables['source_scan_duplicate_candidates']} WHERE scan_id = {$scan_id} LIMIT 1", ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name and integer scan id are locally derived.
free_library_source_analysis_rehearsal_require( is_array( $candidate ) && (int) $candidate['left_analysis_id'] < (int) $candidate['right_analysis_id'] && 'blinded_content_v1' === $candidate['basis_kind'] && Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $candidate['basis_fingerprint'] ) && Free_Library_Source_Analysis_Evidence_Contract::valid_fingerprint( $candidate['evidence_fingerprint'] ), 'Duplicate candidate was not canonical and bounded.' );

$inspect = $store->inspect( array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'entry_fingerprint' => $object_one['entry_fingerprint'], 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => $policy_fingerprint ) );
$inspect_serialized = serialize( $inspect );
free_library_source_analysis_rehearsal_require( 'ok' === ( $inspect['state'] ?? null ) && false === strpos( $inspect_serialized, $content_fingerprint ) && false === strpos( $inspect_serialized, 'candidate' ) && false === strpos( $inspect_serialized, $source_uuid ) && false === strpos( $inspect_serialized, $object_one_uuid ) && true === ( $inspect['analysis']['content_fingerprint_present'] ?? false ), 'Inspect did not redact blinded content and source identity.' );

$review = $store->review_status( array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => $policy_fingerprint ) );
free_library_source_analysis_rehearsal_require( 'current' === ( $review['review_status'] ?? null ) && 2 === (int) ( $review['counts']['observed_count'] ?? -1 ) && 2 === (int) ( $review['counts']['analysed_count'] ?? -1 ) && 2 === (int) ( $review['counts']['complete_count'] ?? -1 ) && 0 === (int) ( $review['counts']['partial_count'] ?? -1 ) && 0 === (int) ( $review['counts']['unsupported_count'] ?? -1 ), 'Analysis review was not current with exact counts.' );

$before_conflict_analyses = free_library_source_analysis_rehearsal_count( $wpdb, $tables['source_scan_entry_analyses'] );
$before_conflict_candidates = free_library_source_analysis_rehearsal_count( $wpdb, $tables['source_scan_duplicate_candidates'] );
$actor_conflict = $store->record( $request( $object_one['entry_fingerprint'], $complete, $policy_fingerprint, 10 ) );
free_library_source_analysis_rehearsal_require( 'conflict' === ( $actor_conflict['state'] ?? null ) && $before_conflict_analyses === free_library_source_analysis_rehearsal_count( $wpdb, $tables['source_scan_entry_analyses'] ) && $before_conflict_candidates === free_library_source_analysis_rehearsal_count( $wpdb, $tables['source_scan_duplicate_candidates'] ), 'Changed analysis actor did not conflict without writes.' );
$changed_fact = $complete;
$changed_fact['detected_media_type'] = 'application/epub+zip';
$fact_conflict = $store->record( $request( $object_one['entry_fingerprint'], $changed_fact, $policy_fingerprint ) );
free_library_source_analysis_rehearsal_require( 'conflict' === ( $fact_conflict['state'] ?? null ) && $before_conflict_analyses === free_library_source_analysis_rehearsal_count( $wpdb, $tables['source_scan_entry_analyses'] ), 'Changed analysis fact did not conflict without writes.' );

$partial = free_library_source_analysis_rehearsal_document( null, 'partial', 'hash_deferred' );
$partial_result = $store->record( $request( $object_one['entry_fingerprint'], $partial, $partial_policy_fingerprint ) );
free_library_source_analysis_rehearsal_require( 'ok' === ( $partial_result['state'] ?? null ) && 1 === free_library_source_analysis_rehearsal_count( $wpdb, $tables['source_scan_duplicate_candidates'] ), 'Hash-free partial analysis was not persisted without a candidate.' );

$drifted = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['source_objects']} SET observation_revision = 2 WHERE id = %d", $object_one_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated schema descriptor.
free_library_source_analysis_rehearsal_require( 1 === $drifted, 'Could not stage disposable object-observation drift.' );
$stale_review = $store->review_status( array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => $policy_fingerprint ) );
free_library_source_analysis_rehearsal_require( 'stale' === ( $stale_review['review_status'] ?? null ), 'Object observation drift did not stale analysis review.' );
$before_drift_record = free_library_source_analysis_rehearsal_count( $wpdb, $tables['source_scan_entry_analyses'] );
$drift_record = $store->record( $request( $object_one['entry_fingerprint'], $complete, $policy_fingerprint ) );
free_library_source_analysis_rehearsal_require( 'conflict' === ( $drift_record['state'] ?? null ) && $before_drift_record === free_library_source_analysis_rehearsal_count( $wpdb, $tables['source_scan_entry_analyses'] ), 'Object observation drift did not block a new analysis record.' );
$restored = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['source_objects']} SET observation_revision = 1 WHERE id = %d", $object_one_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated schema descriptor.
free_library_source_analysis_rehearsal_require( 1 === $restored, 'Could not restore disposable object-observation authority.' );

WP_CLI::log( 'Concrete source-analysis real-database rehearsal passed (canonical completed-session authority, trusted local target, immutable replay, canonical duplicate candidate, redaction, exact review counts, partial no-candidate, and drift guards).' );

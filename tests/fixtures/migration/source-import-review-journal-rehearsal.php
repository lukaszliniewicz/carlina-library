<?php

/**
 * Disposable real-database rehearsal for P3-05b.2's reviewed-import journal.
 *
 * The fixture creates only synthetic source/scan/analysis evidence and one
 * immutable reviewed snapshot.  It never creates catalogue ownership or
 * invokes an importer.
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	throw new RuntimeException( 'Source-import review rehearsal requires disposable WP-CLI.' );
}

function free_library_source_import_review_rehearsal_require( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

function free_library_source_import_review_rehearsal_count( wpdb $wpdb, string $table ): int {
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names come from the validated schema descriptor.
}

/** @param array<string,mixed> $value */
function free_library_source_import_review_rehearsal_fingerprint( array $value ): string {
	$encoded = Free_Library_Source_Canonical_JSON::encode( $value );
	free_library_source_import_review_rehearsal_require( 'accepted' === ( $encoded['state'] ?? null ) && is_string( $encoded['fingerprint'] ?? null ), 'Disposable journal material was not canonical.' );
	return (string) $encoded['fingerprint'];
}

/** @return array{row:array<string,mixed>,entry_fingerprint:string,evidence_fingerprint:string} */
function free_library_source_import_review_rehearsal_object( string $source_uuid, string $object_uuid, string $locator, int $size, string $timestamp ): array {
	$identity = array(
		'identity_kind'  => 'source_locator',
		'locator_ref'    => $locator,
		'schema_version' => 1,
		'source_id'      => $source_uuid,
	);
	$identity_fingerprint = free_library_source_import_review_rehearsal_fingerprint( $identity );
	$locator_fingerprint  = hash( 'sha256', $locator );
	$display_name         = basename( $locator );
	$etag_fingerprint     = hash( 'sha256', 'review-etag:' . $locator );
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
		'entry_fingerprint'    => hash( 'sha256', "free-library/source-scan-entry/v1\0{$object_uuid}" ),
		'evidence_fingerprint' => free_library_source_import_review_rehearsal_fingerprint( $evidence ),
	);
}

/** @return array<string,mixed> */
function free_library_source_import_review_rehearsal_analysis_document( string $content_fingerprint ): array {
	return array(
		'analysis_state'                  => 'complete',
		'reason_code'                     => 'accepted',
		'detected_media_type'             => 'application/pdf',
		'classifier_kind'                 => 'signature',
		'classifier_version'              => 1,
		'sniffed_bytes'                   => 42,
		'hashed_bytes'                    => 42,
		'metadata_status'                 => 'not_attempted',
		'content_fingerprint_kind'        => 'hmac_sha256_installation_v1',
		'content_fingerprint_key_version' => 1,
		'content_fingerprint'              => $content_fingerprint,
	);
}

/** @param array<string,mixed> $value */
function free_library_source_import_review_rehearsal_contains_forbidden_key( array $value, string $forbidden ): bool {
	foreach ( $value as $key => $item ) {
		if ( $key === $forbidden ) {
			return true;
		}
		if ( is_array( $item ) && free_library_source_import_review_rehearsal_contains_forbidden_key( $item, $forbidden ) ) {
			return true;
		}
	}
	return false;
}

function rehearse_source_import_review_journal(): void {
	global $wpdb;

	$tables = Free_Library_Source_Boundary_Storage::table_names();
	free_library_source_import_review_rehearsal_require( is_array( $tables ) && 28 === count( $tables ), 'Disposable journal rehearsal requires all twenty-eight schema-v12 tables.' );
	$schema = Free_Library_Source_Boundary_Migration::verify();
	free_library_source_import_review_rehearsal_require( is_array( $schema ) && true === ( $schema['verified'] ?? false ) && 12 === (int) ( $schema['schema_version'] ?? 0 ) && 'ready' === ( $schema['schema_state'] ?? null ), 'Disposable journal rehearsal requires exact ready schema-v12 evidence.' );
	free_library_source_import_review_rehearsal_require( str_ends_with( $tables['source_import_applications'], '_free_library_source_import_application' ) && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_applications']}" ), 'Disposable journal rehearsal requires the singular, empty application table.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated descriptor.
	free_library_source_import_review_rehearsal_require( class_exists( 'Free_Library_Source_Import_Review_Journal' ), 'The reviewed-import journal is not loaded by the packaged plugin.' );
	free_library_source_import_review_rehearsal_require( class_exists( 'Free_Library_Source_Scan_Analysis_Store' ), 'The source-analysis store is not loaded by the packaged plugin.' );

	$source_uuid    = '88888888-8888-4888-8888-888888888881';
	$object_one_uuid = '88888888-8888-4888-8888-888888888882';
	$object_two_uuid = '88888888-8888-4888-8888-888888888883';
	$analysis_one_uuid = '88888888-8888-4888-8888-888888888884';
	$analysis_two_uuid = '88888888-8888-4888-8888-888888888885';
	$candidate_uuid = '88888888-8888-4888-8888-888888888886';
	$review_one_uuid = '88888888-8888-4888-8888-888888888887';
	$review_two_uuid = '88888888-8888-4888-8888-888888888888';
	$scan_ref = 'scan_v1_import_review_realdb_20260826';
	$scan_fingerprint = hash( 'sha256', $scan_ref );
	$policy_fingerprint = hash( 'sha256', 'import-review-analysis-policy-realdb-v1' );
	$timestamp = '2026-08-26 13:00:00';

	free_library_source_import_review_rehearsal_require( 1 === $wpdb->insert( $tables['catalogue_sources'], array(
		'source_uuid' => $source_uuid,
		'source_type' => 'local_mount',
		'label' => 'Disposable reviewed-import source',
		'enabled' => 1,
		'configuration_ref' => 'cfg_v1_import_review_realdb',
		'credential_ref' => null,
		'configuration_generation' => 1,
		'readiness_state' => 'ready',
		'readiness_code' => null,
		'cursor_ref' => null,
		'cursor_fingerprint' => null,
		'revision' => 1,
		'created_by' => 9,
		'updated_by' => 9,
		'created_at' => $timestamp,
		'updated_at' => $timestamp,
	) ), 'Could not seed the disposable reviewed-import source.' );
	$source_id = (int) $wpdb->insert_id;
	free_library_source_import_review_rehearsal_require( 0 < $source_id, 'Disposable reviewed-import source did not receive an id.' );

	$cursor = Free_Library_Source_Canonical_JSON::encode( array( 'schema_version' => 1, 'ordering' => 'bytewise-v1', 'frames' => array() ) );
	free_library_source_import_review_rehearsal_require( 'accepted' === ( $cursor['state'] ?? null ), 'Could not create the canonical completed cursor fixture.' );
	free_library_source_import_review_rehearsal_require( 1 === $wpdb->insert( $tables['source_scan_sessions'], array(
		'scan_ref' => $scan_ref,
		'scan_fingerprint' => $scan_fingerprint,
		'source_id' => $source_id,
		'source_configuration_generation' => 1,
		'traversal_contract_version' => 1,
		'traversal_policy_fingerprint' => hash( 'sha256', 'import-review-traversal-policy-v1' ),
		'lifecycle_state' => 'completed',
		'revision' => 3,
		'cursor_state' => $cursor['payload'],
		'cursor_fingerprint' => $cursor['fingerprint'],
		'examined_count' => 2,
		'observed_count' => 2,
		'finding_count' => 0,
		'created_by' => 9,
		'updated_by' => 9,
		'created_at' => $timestamp,
		'updated_at' => $timestamp,
		'completed_at' => $timestamp,
	) ), 'Could not seed the completed reviewed-import scan.' );
	$scan_id = (int) $wpdb->insert_id;
	free_library_source_import_review_rehearsal_require( 0 < $scan_id, 'Disposable reviewed-import scan did not receive an id.' );

	$object_one = free_library_source_import_review_rehearsal_object( $source_uuid, $object_one_uuid, 'review/one.pdf', 42, $timestamp );
	$object_two = free_library_source_import_review_rehearsal_object( $source_uuid, $object_two_uuid, 'review/two.pdf', 42, $timestamp );
	$objects = array( $object_one, $object_two );
	$object_ids = array();
	foreach ( $objects as $object ) {
		$row = $object['row'];
		$row['source_id'] = $source_id;
		free_library_source_import_review_rehearsal_require( 1 === $wpdb->insert( $tables['source_objects'], $row ), 'Could not seed a disposable reviewed-import source object.' );
		$object_ids[] = (int) $wpdb->insert_id;
		free_library_source_import_review_rehearsal_require( 0 < end( $object_ids ), 'Disposable reviewed-import object did not receive an id.' );
	}
	$entry_ids = array();
	foreach ( $objects as $index => $object ) {
		free_library_source_import_review_rehearsal_require( 1 === $wpdb->insert( $tables['source_scan_entries'], array(
			'scan_id' => $scan_id,
			'entry_fingerprint' => $object['entry_fingerprint'],
			'source_object_id' => $object_ids[ $index ],
			'source_object_observation_revision' => 1,
			'entry_state' => 'observed',
			'evidence_fingerprint' => $object['evidence_fingerprint'],
			'reason_code' => null,
			'created_at' => $timestamp,
		) ), 'Could not seed a disposable observed reviewed-import entry.' );
		$entry_ids[] = (int) $wpdb->insert_id;
	}

	$analysis_documents = array(
		free_library_source_import_review_rehearsal_analysis_document( hash( 'sha256', 'same-installation-blinded-content' ) ),
		free_library_source_import_review_rehearsal_analysis_document( hash( 'sha256', 'same-installation-blinded-content' ) ),
	);
	$analysis_uuids = array( $analysis_one_uuid, $analysis_two_uuid, $candidate_uuid );
	$analysis_store = new Free_Library_Source_Scan_Analysis_Store( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), static function () use ( &$analysis_uuids ): string { return (string) array_shift( $analysis_uuids ); }, static function () use ( $timestamp ): string { return $timestamp; } );
	foreach ( $objects as $index => $object ) {
		$analysis = $analysis_store->record( array(
			'schema_version' => 1,
			'scan_ref' => $scan_ref,
			'entry_fingerprint' => $object['entry_fingerprint'],
			'analysis_contract_version' => 1,
			'analysis_policy_fingerprint' => $policy_fingerprint,
			'analysis' => $analysis_documents[ $index ],
			'actor' => 9,
		) );
		free_library_source_import_review_rehearsal_require( 'ok' === ( $analysis['state'] ?? null ), 'Could not persist the exact disposable reviewed-import analysis.' );
	}
	$analysis_rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, analysis_uuid, evidence_fingerprint, content_fingerprint_kind, content_fingerprint_key_version, content_fingerprint FROM {$tables['source_scan_entry_analyses']} WHERE scan_id = %d ORDER BY id ASC", $scan_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name comes from the validated schema descriptor.
	free_library_source_import_review_rehearsal_require( is_array( $analysis_rows ) && 2 === count( $analysis_rows ), 'Reviewed-import fixture did not retain exactly two analysis rows for its scan.' );
	$basis = Free_Library_Source_Analysis_Evidence_Contract::duplicate_basis_fingerprint( array( 'domain' => Free_Library_Source_Analysis_Evidence_Contract::DUPLICATE_BASIS_DOMAIN, 'scan_ref' => $scan_ref, 'content_fingerprint_kind' => $analysis_rows[0]['content_fingerprint_kind'], 'content_fingerprint_key_version' => (int) $analysis_rows[0]['content_fingerprint_key_version'], 'content_fingerprint' => $analysis_rows[0]['content_fingerprint'] ) );
	$candidate_evidence = Free_Library_Source_Analysis_Evidence_Contract::duplicate_evidence_fingerprint( array( 'domain' => Free_Library_Source_Analysis_Evidence_Contract::DUPLICATE_EVIDENCE_DOMAIN, 'scan_ref' => $scan_ref, 'basis_fingerprint' => $basis, 'left_analysis_uuid' => $analysis_rows[0]['analysis_uuid'], 'right_analysis_uuid' => $analysis_rows[1]['analysis_uuid'], 'left_evidence_fingerprint' => $analysis_rows[0]['evidence_fingerprint'], 'right_evidence_fingerprint' => $analysis_rows[1]['evidence_fingerprint'] ) );
	free_library_source_import_review_rehearsal_require( is_string( $basis ) && is_string( $candidate_evidence ), 'Reviewed-import fixture could not derive canonical duplicate evidence.' );
	$candidate_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['source_scan_duplicate_candidates']} WHERE scan_id = %d", $scan_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name comes from the validated schema descriptor.
	if ( 0 === $candidate_count ) {
		$inserted_candidate = $wpdb->insert( $tables['source_scan_duplicate_candidates'], array( 'candidate_uuid' => $candidate_uuid, 'scan_id' => $scan_id, 'left_analysis_id' => (int) $analysis_rows[0]['id'], 'right_analysis_id' => (int) $analysis_rows[1]['id'], 'basis_kind' => 'blinded_content_v1', 'basis_fingerprint' => $basis, 'evidence_fingerprint' => $candidate_evidence, 'created_by' => 9, 'created_at' => $timestamp ) );
		free_library_source_import_review_rehearsal_require( 1 === $inserted_candidate, 'Reviewed-import fixture could not seed its canonical duplicate candidate.' );
	}
	free_library_source_import_review_rehearsal_require( 1 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['source_scan_duplicate_candidates']} WHERE scan_id = %d", $scan_id ) ), 'Reviewed-import fixture did not create exactly one valid same-scan duplicate candidate.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name comes from the validated schema descriptor.

	$entries = array(
		array( 'entry_fingerprint' => $object_one['entry_fingerprint'], 'disposition' => 'eligible_for_import', 'import_strategy' => 'bind_source_object' ),
		array( 'entry_fingerprint' => $object_two['entry_fingerprint'], 'disposition' => 'eligible_for_import', 'import_strategy' => 'copy_to_managed_blob' ),
	);
	usort( $entries, static function ( array $left, array $right ): int { return strcmp( $left['entry_fingerprint'], $right['entry_fingerprint'] ); } );
	$intent = array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => $policy_fingerprint, 'entries' => $entries, 'actor' => 9 );
	$intent_fingerprint = Free_Library_Source_Import_Review_Contract::intent_fingerprint( $intent );
	free_library_source_import_review_rehearsal_require( is_string( $intent_fingerprint ), 'Reviewed-import intent did not receive an exact fingerprint.' );

	$effective_prefix = $wpdb->prefix;
	if ( 'free_library_' !== substr( $effective_prefix, -strlen( 'free_library_' ) ) ) {
		$effective_prefix .= 'free_library_';
	}
	$lock_name = 'flir1_' . substr( hash( 'sha256', $effective_prefix . "\0" . $intent_fingerprint ), 0, 52 );
	free_library_source_import_review_rehearsal_require( strlen( $lock_name ) <= 64, 'Reviewed-import advisory lock exceeded the MySQL limit.' );
	$holder = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$held = $holder->get_var( $holder->prepare( 'SELECT GET_LOCK(%s, 0)', $lock_name ) );
	free_library_source_import_review_rehearsal_require( '1' === (string) $held, 'Could not pre-hold the exact reviewed-import advisory lock.' );
	free_library_source_import_review_rehearsal_require( '0' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT IS_FREE_LOCK(%s)', $lock_name ) ), 'The exact reviewed-import advisory lock was not held across the database connections.' );
	$uuid_values = array( $review_one_uuid, $review_two_uuid );
	$journal = new Free_Library_Source_Import_Review_Journal( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), static function () use ( &$uuid_values ): string { return (string) array_shift( $uuid_values ); }, static function () use ( $timestamp ): string { return $timestamp; } );
	$before_reviews = free_library_source_import_review_rehearsal_count( $wpdb, $tables['source_import_reviews'] );
	$before_review_entries = free_library_source_import_review_rehearsal_count( $wpdb, $tables['source_import_review_entries'] );
	$blocked = $journal->create( $intent );
	free_library_source_import_review_rehearsal_require( 'unavailable' === ( $blocked['state'] ?? null ) && 'transient_failure' === ( $blocked['reason_code'] ?? null ), 'Pre-held reviewed-import lock did not fail closed as unavailable: ' . serialize( $blocked ) . ' name=' . $lock_name );
	free_library_source_import_review_rehearsal_require( $before_reviews === free_library_source_import_review_rehearsal_count( $wpdb, $tables['source_import_reviews'] ) && $before_review_entries === free_library_source_import_review_rehearsal_count( $wpdb, $tables['source_import_review_entries'] ), 'Pre-held reviewed-import lock changed journal rows.' );
	$released = $holder->get_var( $holder->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
	free_library_source_import_review_rehearsal_require( '1' === (string) $released, 'Could not release the exact reviewed-import advisory lock.' );

	$created = $journal->create( $intent );
	free_library_source_import_review_rehearsal_require( 'ok' === ( $created['state'] ?? null ) && 'duplicate_review_required' === ( $created['review_status'] ?? null ), 'Reviewed-import journal did not persist the duplicate-aware review.' );
	$review = $created['review'] ?? null;
	free_library_source_import_review_rehearsal_require( is_array( $review ) && Free_Library_Source_Import_Review_Journal_Contract::valid_review_ref( $review['review_ref'] ?? null ) && 2 === (int) ( $review['entry_count'] ?? 0 ) && 1 === (int) ( $review['revision'] ?? 0 ) && 'reviewed' === ( $review['lifecycle_state'] ?? null ) && 9 === (int) ( $review['actor'] ?? 0 ) && $timestamp === ( $review['created_at'] ?? null ) && $timestamp === ( $review['updated_at'] ?? null ), 'Reviewed-import descriptor omitted bounded lifecycle metadata.' );
	free_library_source_import_review_rehearsal_require( is_array( $review['entries'] ?? null ) && 2 === count( $review['entries'] ) && $entries === array_map( static function ( array $entry ): array { return array( 'entry_fingerprint' => $entry['entry_fingerprint'], 'disposition' => $entry['disposition'], 'import_strategy' => $entry['import_strategy'] ); }, $review['entries'] ), 'Reviewed-import descriptor entries were not exact and ordered.' );
	foreach ( array( 'snapshot_fingerprint', 'entry_snapshot_fingerprint', 'evidence_fingerprint', 'source_uuid', 'source_configuration_generation', 'source_object_uuid', 'analysis_uuid', 'analysis_id', 'entry_evidence_fingerprint', 'analysis_evidence_fingerprint', 'path', 'locator', 'display_name', 'media_type', 'content_digest', 'duplicate_counterpart' ) as $forbidden ) {
		free_library_source_import_review_rehearsal_require( ! free_library_source_import_review_rehearsal_contains_forbidden_key( $review, $forbidden ), "Reviewed-import descriptor exposed forbidden {$forbidden}." );
	}

	$reviews_after_create = free_library_source_import_review_rehearsal_count( $wpdb, $tables['source_import_reviews'] );
	$entries_after_create = free_library_source_import_review_rehearsal_count( $wpdb, $tables['source_import_review_entries'] );
	free_library_source_import_review_rehearsal_require( $before_reviews + 1 === $reviews_after_create && $before_review_entries + 2 === $entries_after_create, 'Reviewed-import journal did not write exactly one header and two entries.' );
	$header = $wpdb->get_row( $wpdb->prepare( "SELECT lifecycle_state, revision, entry_count, created_by, updated_by, created_at, updated_at FROM {$tables['source_import_reviews']} WHERE review_uuid = %s", Free_Library_Source_Import_Review_Journal_Contract::uuid_from_review_ref( $review['review_ref'] ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name comes from the validated schema descriptor.
	free_library_source_import_review_rehearsal_require( is_array( $header ) && 'reviewed' === $header['lifecycle_state'] && 1 === (int) $header['revision'] && 2 === (int) $header['entry_count'] && 9 === (int) $header['created_by'] && 9 === (int) $header['updated_by'] && $timestamp === $header['created_at'] && $timestamp === $header['updated_at'], 'Reviewed-import header did not preserve its exact immutable lifecycle.' );

	$replay = $journal->create( $intent );
	free_library_source_import_review_rehearsal_require( $replay === $created && $reviews_after_create === free_library_source_import_review_rehearsal_count( $wpdb, $tables['source_import_reviews'] ) && $entries_after_create === free_library_source_import_review_rehearsal_count( $wpdb, $tables['source_import_review_entries'] ), 'Exact reviewed-import replay was not byte-equivalent and zero-write.' );

	$second_intent = $intent;
	$second_intent['actor'] = 10;
	$second_created = $journal->create( $second_intent );
	free_library_source_import_review_rehearsal_require( 'ok' === ( $second_created['state'] ?? null ) && $review['review_ref'] !== ( $second_created['review']['review_ref'] ?? null ), 'Distinct reviewed-import actor did not create a distinct snapshot.' );
	free_library_source_import_review_rehearsal_require( $before_reviews + 2 === free_library_source_import_review_rehearsal_count( $wpdb, $tables['source_import_reviews'] ) && $before_review_entries + 4 === free_library_source_import_review_rehearsal_count( $wpdb, $tables['source_import_review_entries'] ), 'Distinct reviewed-import actor did not add exactly one snapshot.' );

	$inspection = $journal->inspect( array( 'schema_version' => 1, 'review_ref' => $review['review_ref'] ) );
	free_library_source_import_review_rehearsal_require( 'ok' === ( $inspection['state'] ?? null ) && 'duplicate_review_required' === ( $inspection['review_status'] ?? null ), 'Reviewed-import inspection did not reproduce duplicate-review status.' );
	$before_stale_reviews = free_library_source_import_review_rehearsal_count( $wpdb, $tables['source_import_reviews'] );
	$before_stale_entries = free_library_source_import_review_rehearsal_count( $wpdb, $tables['source_import_review_entries'] );
	free_library_source_import_review_rehearsal_require( 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$tables['source_objects']} SET observation_revision = 2 WHERE id = %d", $object_ids[0] ) ), 'Could not stage reviewed-import object drift.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name comes from the validated schema descriptor.
	$stale = $journal->inspect( array( 'schema_version' => 1, 'review_ref' => $review['review_ref'] ) );
	free_library_source_import_review_rehearsal_require( 'ok' === ( $stale['state'] ?? null ) && 'stale' === ( $stale['review_status'] ?? null ), 'Reviewed-import object drift did not stale the persisted review.' );
	free_library_source_import_review_rehearsal_require( $before_stale_reviews === free_library_source_import_review_rehearsal_count( $wpdb, $tables['source_import_reviews'] ) && $before_stale_entries === free_library_source_import_review_rehearsal_count( $wpdb, $tables['source_import_review_entries'] ), 'Stale reviewed-import inspection mutated the journal.' );
	free_library_source_import_review_rehearsal_require( 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$tables['source_objects']} SET observation_revision = 1 WHERE id = %d", $object_ids[0] ) ), 'Could not restore reviewed-import object authority.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name comes from the validated schema descriptor.

	// A deferred entry stores a SQL NULL import_strategy through wpdb::prepare().
	$defer_entries = array(
		array( 'entry_fingerprint' => $object_one['entry_fingerprint'], 'disposition' => 'eligible_for_import', 'import_strategy' => 'bind_source_object' ),
		array( 'entry_fingerprint' => $object_two['entry_fingerprint'], 'disposition' => 'defer', 'import_strategy' => null ),
	);
	usort( $defer_entries, static function ( array $left, array $right ): int { return strcmp( $left['entry_fingerprint'], $right['entry_fingerprint'] ); } );
	$defer_intent = array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => $policy_fingerprint, 'entries' => $defer_entries, 'actor' => 11 );
	$defer_uuid_values = array( '88888888-8888-4888-8888-888888888889' );
	$defer_journal = new Free_Library_Source_Import_Review_Journal( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), static function () use ( &$defer_uuid_values ): string { return (string) array_shift( $defer_uuid_values ); }, static function () use ( $timestamp ): string { return $timestamp; } );
	$defer_before_reviews = free_library_source_import_review_rehearsal_count( $wpdb, $tables['source_import_reviews'] );
	$defer_before_entries = free_library_source_import_review_rehearsal_count( $wpdb, $tables['source_import_review_entries'] );
	$defer_created = $defer_journal->create( $defer_intent );
	free_library_source_import_review_rehearsal_require( 'ok' === ( $defer_created['state'] ?? null ) && is_array( $defer_created['review'] ?? null ), 'A deferred entry did not persist through wpdb::prepare(): ' . serialize( $defer_created ) );
	$defer_review = $defer_created['review'];
	free_library_source_import_review_rehearsal_require( 2 === (int) ( $defer_review['entry_count'] ?? 0 ) && $defer_entries === array_map( static function ( array $entry ): array { return array( 'entry_fingerprint' => $entry['entry_fingerprint'], 'disposition' => $entry['disposition'], 'import_strategy' => $entry['import_strategy'] ); }, $defer_review['entries'] ?? array() ), 'The deferred review lost its null strategy or entry order.' );
	free_library_source_import_review_rehearsal_require( $defer_before_reviews + 1 === free_library_source_import_review_rehearsal_count( $wpdb, $tables['source_import_reviews'] ) && $defer_before_entries + 2 === free_library_source_import_review_rehearsal_count( $wpdb, $tables['source_import_review_entries'] ), 'The deferred review did not write one header and two entries.' );
	$defer_strategy = $wpdb->get_var( $wpdb->prepare( "SELECT import_strategy FROM {$tables['source_import_review_entries']} WHERE disposition = %s ORDER BY id DESC LIMIT 1", 'defer' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name comes from the validated schema descriptor.
	free_library_source_import_review_rehearsal_require( null === $defer_strategy, 'The deferred entry did not store a SQL NULL import_strategy.' );

	WP_CLI::log( 'Concrete source-import review journal real-database rehearsal passed (lock exclusion, exact review persistence, ordered redaction, replay, actor snapshot, duplicate status, deferred null strategy, and stale drift).' );
}

rehearse_source_import_review_journal();

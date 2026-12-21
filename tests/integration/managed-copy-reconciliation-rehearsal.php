<?php

/**
 * Packaged schema-v12 known-managed-blob reconciliation rehearsal.
 *
 * This fixture intentionally has no source mount, reader, enumerator, or
 * SQLite state. It seeds the protected evidence chain, publishes one real
 * private blob, and then gives the reconciler only the journal. The fixture
 * store decorator freezes all mutation/read operations after publication;
 * only the journal-created opaque stat probe can delegate a real stat.
 */
declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	require_once '/var/www/html/wp-load.php';
}

function free_library_managed_copy_reconciliation_require( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

/** @param array<string,mixed> $value */
function free_library_managed_copy_reconciliation_fingerprint( array $value ): string {
	$encoded = Free_Library_Source_Canonical_JSON::encode( $value );
	free_library_managed_copy_reconciliation_require( 'accepted' === ( $encoded['state'] ?? null ) && is_string( $encoded['payload'] ?? null ), 'Rehearsal material was not canonical.' );
	return hash( 'sha256', (string) $encoded['payload'] );
}

/** @return array<string,mixed> */
function free_library_managed_copy_reconciliation_policy( int $actor, array $subject, bool $allowed ): array {
	$decision = array(
		'schema_version' => 1,
		'allowed'        => $allowed,
		'operation'      => Free_Library_Catalogue_Import_Policy_Contract::OPERATION,
		'subject'        => array( 'kind' => 'item_version', 'item_id' => (int) $subject['item_id'], 'item_version_id' => (int) $subject['item_version_id'] ),
		'principal'      => array( 'kind' => 'wp_user', 'user_id' => $actor ),
		'factors'        => array( 'projection_kind' => (string) $subject['projection_kind'], 'policy_fingerprint' => str_repeat( '0', 64 ) ),
		'reason'         => array( 'code' => $allowed ? 'allowed' : 'denied' ),
		'credential'     => array( 'kind' => 'none' ),
		'cache'          => array( 'cacheable' => false ),
		'authority'      => Free_Library_Catalogue_Import_Policy_Contract::AUTHORITY,
	);
	$decision['factors']['policy_fingerprint'] = Free_Library_Catalogue_Import_Policy_Contract::policy_fingerprint( $decision );
	free_library_managed_copy_reconciliation_require( is_string( $decision['factors']['policy_fingerprint'] ), 'Rehearsal policy authority was not derived.' );
	free_library_managed_copy_reconciliation_require( null !== Free_Library_Catalogue_Import_Policy_Contract::validate_decision( $decision ), 'Rehearsal policy authority was not canonical.' );
	return $decision;
}

/**
 * Freeze the real provider after setup. Reconciliation can only reach stat()
 * through the journal's opaque Free_Library_Managed_Blob_Stat_Probe.
 */
final class Free_Library_Managed_Copy_Reconciliation_Guarded_Store implements Free_Library_Blob_Store {
	/** @var Free_Library_Blob_Store */
	private $inner;
	/** @var bool */
	public $frozen = false;
	/** @var string */
	public $stat_mode = 'delegate';
	/** @var int */
	public $put_calls = 0;
	/** @var int */
	public $stat_calls = 0;
	/** @var int */
	public $open_read_calls = 0;
	/** @var int */
	public $delete_calls = 0;

	public function __construct( Free_Library_Blob_Store $inner ) {
		$this->inner = $inner;
	}

	public function descriptor(): array {
		return $this->inner->descriptor();
	}

	public function put( array $request ): array {
		++$this->put_calls;
		if ( $this->frozen ) {
			throw new RuntimeException( 'Frozen rehearsal store rejected put().' );
		}
		return $this->inner->put( $request );
	}

	public function stat( array $reference ): array {
		++$this->stat_calls;
		$result = $this->inner->stat( $reference );
		if ( 'different' === $this->stat_mode && 'ok' === ( $result['state'] ?? null ) && is_array( $result['managed_blob_ref'] ?? null ) ) {
			$result['managed_blob_ref']['blob_id'] = '77777777-7777-4777-8777-777777777777';
		}
		return $result;
	}

	public function open_read( array $reference, array $context ): array {
		++$this->open_read_calls;
		if ( $this->frozen ) {
			throw new RuntimeException( 'Frozen rehearsal store rejected open_read().' );
		}
		return $this->inner->open_read( $reference, $context );
	}

	public function request_delete( array $reference, array $audit ): array {
		++$this->delete_calls;
		if ( $this->frozen ) {
			throw new RuntimeException( 'Frozen rehearsal store rejected request_delete().' );
		}
		return $this->inner->request_delete( $reference, $audit );
	}
}

/** @return array<string,mixed> */
function free_library_managed_copy_reconciliation_item( wpdb $wpdb, string $items, string $versions, string $slug, string $timestamp ): array {
	free_library_managed_copy_reconciliation_require( 1 === $wpdb->insert( $items, array( 'parent_id' => 0, 'title' => 'Managed-copy reconciliation target', 'slug' => $slug, 'author_id' => 9, 'status' => 'pending', 'date_created' => $timestamp, 'date_modified' => $timestamp, 'lms_mode' => 0 ) ), 'Target item could not be seeded.' );
	$item_id = (int) $wpdb->insert_id;
	free_library_managed_copy_reconciliation_require( $item_id > 0, 'Target item did not receive an id.' );
	free_library_managed_copy_reconciliation_require( 1 === $wpdb->insert( $versions, array( 'item_id' => $item_id, 'file_type' => 'application/pdf', 'readiness_status' => 'ready' ) ), 'Target version could not be seeded.' );
	$version_id = (int) $wpdb->insert_id;
	free_library_managed_copy_reconciliation_require( $version_id > 0, 'Target version did not receive an id.' );
	return array( 'item_id' => $item_id, 'version_id' => $version_id );
}

/**
 * Seed source, completed scan, analysis, review, target, and application rows.
 * The source locator is evidence only; this fixture deliberately never mounts
 * or reads it.
 *
 * @param array<string,string> $tables
 * @param array<string,mixed>  $spec
 * @return array<string,mixed>
 */
function free_library_managed_copy_reconciliation_seed_case( wpdb $wpdb, array $tables, Free_Library_Source_Scan_Analysis_Store $analysis_store, Free_Library_Source_Import_Review_Journal $review_journal, Free_Library_Source_Import_Application_Journal $application_journal, array $spec ): array {
	$timestamp  = '2026-08-29 12:00:00';
	$source_uuid = $spec['source_uuid'];
	$object_uuid = $spec['object_uuid'];
	$scan_ref    = $spec['scan_ref'];
	$locator     = 'reconciliation/' . $spec['suffix'] . '.pdf';
	$size        = 41;
	$etag        = hash( 'sha256', 'managed-copy-reconciliation-etag-v1' );
	$identity    = array( 'identity_kind' => 'source_locator', 'locator_ref' => $locator, 'schema_version' => 1, 'source_id' => $source_uuid );
	$identity_fingerprint = free_library_managed_copy_reconciliation_fingerprint( $identity );
	$evidence = array(
		'source_uuid'                     => $source_uuid,
		'source_configuration_generation' => 1,
		'identity_kind'                   => 'source_locator',
		'identity_fingerprint'            => $identity_fingerprint,
		'source_locator'                  => $locator,
		'locator_fingerprint'             => hash( 'sha256', $locator ),
		'availability'                    => 'available',
		'display_name'                    => basename( $locator ),
		'media_type'                      => 'application/pdf',
		'size_bytes'                      => $size,
		'modified_at'                     => null,
		'etag_fingerprint'                => $etag,
		'checksum_algorithm'              => null,
		'checksum_fingerprint'            => null,
	);
	$evidence_fingerprint = free_library_managed_copy_reconciliation_fingerprint( $evidence );
	free_library_managed_copy_reconciliation_require( 1 === $wpdb->insert( $tables['catalogue_sources'], array( 'source_uuid' => $source_uuid, 'source_type' => 'local_mount', 'label' => 'Disposable reconciliation source', 'enabled' => 1, 'configuration_ref' => 'cfg_v1_reconciliation_' . $spec['suffix'], 'credential_ref' => null, 'configuration_generation' => 1, 'readiness_state' => 'ready', 'readiness_code' => null, 'cursor_ref' => null, 'cursor_fingerprint' => null, 'revision' => 1, 'created_by' => 9, 'updated_by' => 9, 'created_at' => $timestamp, 'updated_at' => $timestamp ) ), 'Reconciliation source could not be seeded.' );
	$source_id = (int) $wpdb->insert_id;
	$cursor = Free_Library_Source_Canonical_JSON::encode( array( 'schema_version' => 1, 'ordering' => 'bytewise-v1', 'frames' => array() ) );
	free_library_managed_copy_reconciliation_require( 'accepted' === ( $cursor['state'] ?? null ), 'Reconciliation cursor was not canonical.' );
	free_library_managed_copy_reconciliation_require( 1 === $wpdb->insert( $tables['source_scan_sessions'], array( 'scan_ref' => $scan_ref, 'scan_fingerprint' => hash( 'sha256', $scan_ref ), 'source_id' => $source_id, 'source_configuration_generation' => 1, 'traversal_contract_version' => 1, 'traversal_policy_fingerprint' => hash( 'sha256', 'managed-copy-reconciliation-traversal-v1' ), 'lifecycle_state' => 'completed', 'revision' => 3, 'cursor_state' => $cursor['payload'], 'cursor_fingerprint' => $cursor['fingerprint'], 'examined_count' => 1, 'observed_count' => 1, 'finding_count' => 0, 'created_by' => 9, 'updated_by' => 9, 'created_at' => $timestamp, 'updated_at' => $timestamp, 'completed_at' => $timestamp ) ), 'Reconciliation scan could not be seeded.' );
	$scan_id = (int) $wpdb->insert_id;
	$object_row = array( 'object_uuid' => $object_uuid, 'source_id' => $source_id, 'source_configuration_generation' => 1, 'identity_kind' => 'source_locator', 'identity_fingerprint' => $identity_fingerprint, 'locator_ref' => $locator, 'locator_fingerprint' => hash( 'sha256', $locator ), 'observation_revision' => 1, 'observation_state' => 'available', 'display_name' => basename( $locator ), 'media_type' => 'application/pdf', 'size_bytes' => $size, 'modified_at' => null, 'etag_fingerprint' => $etag, 'checksum_algorithm' => null, 'checksum_fingerprint' => null, 'first_observed_at' => $timestamp, 'last_observed_at' => $timestamp, 'created_at' => $timestamp, 'updated_at' => $timestamp );
	free_library_managed_copy_reconciliation_require( 1 === $wpdb->insert( $tables['source_objects'], $object_row ), 'Reconciliation source object could not be seeded.' );
	$object_id = (int) $wpdb->insert_id;
	$entry_fingerprint = hash( 'sha256', "free-library/source-scan-entry/v1\0{$object_uuid}" );
	free_library_managed_copy_reconciliation_require( 1 === $wpdb->insert( $tables['source_scan_entries'], array( 'scan_id' => $scan_id, 'entry_fingerprint' => $entry_fingerprint, 'source_object_id' => $object_id, 'source_object_observation_revision' => 1, 'entry_state' => 'observed', 'evidence_fingerprint' => $evidence_fingerprint, 'reason_code' => null, 'created_at' => $timestamp ) ), 'Reconciliation scan entry could not be seeded.' );
	$analysis = $analysis_store->record( array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'entry_fingerprint' => $entry_fingerprint, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => hash( 'sha256', 'managed-copy-reconciliation-analysis-v1' ), 'analysis' => array( 'analysis_state' => 'complete', 'reason_code' => 'accepted', 'detected_media_type' => 'application/pdf', 'classifier_kind' => 'signature', 'classifier_version' => 1, 'sniffed_bytes' => 0, 'hashed_bytes' => 0, 'metadata_status' => 'not_attempted', 'content_fingerprint_kind' => null, 'content_fingerprint_key_version' => null, 'content_fingerprint' => null ), 'actor' => 9 ) );
	free_library_managed_copy_reconciliation_require( 'ok' === ( $analysis['state'] ?? null ), 'Reconciliation analysis could not be recorded.' );
	$review_created = $review_journal->create( array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => hash( 'sha256', 'managed-copy-reconciliation-analysis-v1' ), 'entries' => array( array( 'entry_fingerprint' => $entry_fingerprint, 'disposition' => 'eligible_for_import', 'import_strategy' => 'copy_to_managed_blob' ) ), 'actor' => 9 ) );
	free_library_managed_copy_reconciliation_require( 'ok' === ( $review_created['state'] ?? null ) && is_array( $review_created['review'] ?? null ), 'Reconciliation review could not be recorded.' );
	$review_ref = (string) $review_created['review']['review_ref'];
	$review_uuid = Free_Library_Source_Import_Review_Journal_Contract::uuid_from_review_ref( $review_ref );
	$review_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['source_import_reviews']} WHERE review_uuid = %s LIMIT 1", $review_uuid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixture table name is the validated source table map.
	$review_entry_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['source_import_review_entries']} WHERE review_id = %d AND entry_fingerprint = %s LIMIT 1", $review_id, $entry_fingerprint ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixture table name is the validated source table map.
	free_library_managed_copy_reconciliation_require( $review_id > 0 && $review_entry_id > 0, 'Reconciliation review relation was incomplete.' );
	$target = free_library_managed_copy_reconciliation_item( $wpdb, $wpdb->prefix . 'free_library_items', $wpdb->prefix . 'free_library_item_versions', 'reconciliation-' . $spec['suffix'], $timestamp );
	$intent = array( 'schema_version' => 1, 'review_ref' => $review_ref, 'review_revision' => 1, 'entry_fingerprint' => $entry_fingerprint, 'target_item_id' => $target['item_id'], 'target_item_version_id' => $target['version_id'], 'strategy' => Free_Library_Source_Import_Application_Contract::COPY_TO_MANAGED_BLOB, 'blob_store_alias' => 'managed_copy', 'actor' => 9 );
	$prepared = $application_journal->prepare( $intent, 9 );
	free_library_managed_copy_reconciliation_require( 'ok' === ( $prepared['state'] ?? null ) && is_array( $prepared['application'] ?? null ), 'Reconciliation application could not be prepared.' );
	return array( 'source_id' => $source_id, 'object_id' => $object_id, 'entry_fingerprint' => $entry_fingerprint, 'application_ref' => $prepared['application']['application_ref'], 'item_id' => $target['item_id'], 'version_id' => $target['version_id'] );
}

/** @return array<string,mixed> */
function free_library_managed_copy_reconciliation_application_row( wpdb $wpdb, array $tables, string $application_ref ): array {
	$uuid = Free_Library_Source_Import_Application_Journal_Contract::uuid_from_ref( $application_ref );
	$row  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['source_import_applications']} WHERE application_uuid = %s LIMIT 1", $uuid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixture table name is the validated source table map.
	free_library_managed_copy_reconciliation_require( is_array( $row ), 'Reconciliation application row was not readable.' );
	return $row;
}

/** @return array<string,mixed> */
function free_library_managed_copy_reconciliation_snapshot( wpdb $wpdb, array $tables, array $seed ): array {
	$app = free_library_managed_copy_reconciliation_application_row( $wpdb, $tables, $seed['application_ref'] );
	$blob = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['managed_blobs']} WHERE object_ref_fingerprint = %s ORDER BY id ASC LIMIT 1", $app['application_fingerprint'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixture table name is the validated source table map.
	$source = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['catalogue_sources']} WHERE id = %d LIMIT 1", $seed['source_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixture table name is the validated source table map.
	$object = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tables['source_objects']} WHERE id = %d LIMIT 1", $seed['object_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixture table name is the validated source table map.
	$bindings = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$tables['catalogue_asset_bindings']} WHERE item_version_id = %d ORDER BY id ASC", $seed['version_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixture table name is the validated source table map.
	$counts = array(
		'applications' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['source_import_applications']} WHERE application_uuid = %s", Free_Library_Source_Import_Application_Journal_Contract::uuid_from_ref( $seed['application_ref'] ) ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixture table name is the validated source table map.
		'blobs'        => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['managed_blobs']} WHERE object_ref_fingerprint = %s", $app['application_fingerprint'] ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixture table name is the validated source table map.
		'bindings'     => is_array( $bindings ) ? count( $bindings ) : 0,
	);
	return array( 'application' => $app, 'blob' => $blob, 'source' => $source, 'object' => $object, 'bindings' => $bindings, 'counts' => $counts );
}

function free_library_managed_copy_reconciliation_assert_unchanged( array $before, array $after, string $message ): void {
	free_library_managed_copy_reconciliation_require( $before === $after, $message );
}

function free_library_managed_copy_reconciliation_assert_marker( array $before, array $after, string $reason ): void {
	$allowed = array( 'recovery_state', 'reason_code', 'updated_at' );
	foreach ( $before['application'] as $field => $value ) {
		if ( ! in_array( $field, $allowed, true ) ) {
			free_library_managed_copy_reconciliation_require( $value === $after['application'][ $field ], 'Reconciliation changed an application field outside the marker boundary.' );
		}
	}
	foreach ( array( 'blob', 'source', 'object', 'bindings', 'counts' ) as $part ) {
		free_library_managed_copy_reconciliation_require( $before[ $part ] === $after[ $part ], 'Reconciliation changed durable state outside the application marker.' );
	}
	free_library_managed_copy_reconciliation_require( 'known_blob' === $after['application']['recovery_state'] && $reason === $after['application']['reason_code'], 'Reconciliation did not persist the server-derived marker reason.' );
}

function free_library_managed_copy_reconciliation_blob_path( string $application_fingerprint ): string {
	return '/var/lib/free-library-reconciliation/objects/' . substr( $application_fingerprint, 0, 2 ) . '/' . substr( $application_fingerprint, 2, 2 ) . '/' . $application_fingerprint . '.blob';
}

function rehearse_managed_copy_reconciliation_real_database(): void {
	global $wpdb;
	$tables = Free_Library_Source_Boundary_Storage::table_names();
	free_library_managed_copy_reconciliation_require( is_array( $tables ) && 28 === count( $tables ), 'Reconciliation rehearsal requires all twenty-eight source-schema tables.' );
	$schema = Free_Library_Source_Boundary_Migration::verify();
	free_library_managed_copy_reconciliation_require( is_array( $schema ) && true === ( $schema['verified'] ?? false ) && 12 === (int) ( $schema['schema_version'] ?? 0 ) && 'ready' === ( $schema['schema_state'] ?? null ), 'Reconciliation rehearsal requires exact ready schema-v12 evidence.' );
	free_library_managed_copy_reconciliation_require( 33 === (int) posix_geteuid() && 33 === (int) posix_getegid(), 'Reconciliation fixture is not running as www-data.' );
	$private = @lstat( '/var/lib/free-library-reconciliation' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Finite fixture assertion.
	free_library_managed_copy_reconciliation_require( is_array( $private ) && 33 === (int) ( $private['uid'] ?? -1 ) && 0700 === ( (int) ( $private['mode'] ?? 0 ) & 0777 ), 'Reconciliation private root owner or mode is unsafe.' );

	$analysis_store = new Free_Library_Source_Scan_Analysis_Store( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ) );
	$review_journal = new Free_Library_Source_Import_Review_Journal( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ) );
	$real_store = new Free_Library_Local_Private_Blob_Store( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), 'managed_copy', 'Disposable reconciliation store', '/var/lib/free-library-reconciliation', array( '/var/www/html' ), 1048576 );
	free_library_managed_copy_reconciliation_require( 'ready' === ( $real_store->readiness()['state'] ?? null ), 'Reconciliation private store did not report ready.' );
	$store = new Free_Library_Managed_Copy_Reconciliation_Guarded_Store( $real_store );
	$registry = new Free_Library_Blob_Store_Registry( array( 'managed_copy' => $store ) );
	$policy_allowed = true;
	$policy = static function ( $actor, array $subject ) use ( &$policy_allowed ): array {
		return free_library_managed_copy_reconciliation_policy( (int) $actor, $subject, $policy_allowed );
	};
	$journal = new Free_Library_Source_Import_Application_Journal( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), $review_journal, $registry, $policy );
	$seed = free_library_managed_copy_reconciliation_seed_case( $wpdb, $tables, $analysis_store, $review_journal, $journal, array( 'suffix' => 'primary', 'source_uuid' => '11111111-1111-4111-8111-111111111111', 'object_uuid' => '22222222-2222-4222-8222-222222222222', 'scan_ref' => 'scan_v1_11111111-1111-4111-8111-111111111111' ) );
	$application = free_library_managed_copy_reconciliation_application_row( $wpdb, $tables, $seed['application_ref'] );
	$begin = $journal->begin_copy( array( 'schema_version' => 1, 'application_ref' => $seed['application_ref'], 'expected_revision' => 1 ), 9 );
	free_library_managed_copy_reconciliation_require( 'ok' === ( $begin['state'] ?? null ) && 2 === ( $begin['application']['revision'] ?? null ), 'Reconciliation application did not enter copying revision 2.' );
	$bytes = 'Free Library known managed reconciliation bytes v1.';
	$handle = fopen( 'php://temp', 'w+b' );
	free_library_managed_copy_reconciliation_require( is_resource( $handle ) && strlen( $bytes ) === 51, 'Deterministic reconciliation stream setup failed.' );
	fwrite( $handle, $bytes );
	rewind( $handle );
	$put = $store->put( array( 'schema_version' => 1, 'content_handle' => $handle, 'media_type' => 'application/pdf', 'size_bytes' => strlen( $bytes ), 'integrity' => hash( 'sha256', $bytes ), 'idempotency_fingerprint' => $application['application_fingerprint'] ) );
	free_library_managed_copy_reconciliation_require( 'ok' === ( $put['state'] ?? null ) && 'accepted' === ( $put['reason_code'] ?? null ) && is_array( $put['managed_blob_ref'] ?? null ), 'Real private store did not publish the deterministic blob.' );
	fclose( $handle );
	$blob = $put['managed_blob_ref'];
	$store->frozen = true;
	$reconciler = new Free_Library_Source_Import_Managed_Copy_Reconciler( $journal );
	$request = array( 'schema_version' => 1, 'application_ref' => $seed['application_ref'], 'expected_revision' => 2 );
	$baseline = free_library_managed_copy_reconciliation_snapshot( $wpdb, $tables, $seed );

	$stat_before = $store->stat_calls;
	$wrong_actor = $reconciler->reconcile( $request, 10 );
	free_library_managed_copy_reconciliation_require( 'unavailable' === ( $wrong_actor['state'] ?? null ) && 'not_found' === ( $wrong_actor['reason_code'] ?? null ), 'Wrong actor was not rejected by reconciliation.' );
	free_library_managed_copy_reconciliation_require( $stat_before === $store->stat_calls, 'Wrong actor reached managed-blob stat.' );
	free_library_managed_copy_reconciliation_assert_unchanged( $baseline, free_library_managed_copy_reconciliation_snapshot( $wpdb, $tables, $seed ), 'Wrong actor changed durable reconciliation state.' );
	$wrong_revision = $reconciler->reconcile( array( 'schema_version' => 1, 'application_ref' => $seed['application_ref'], 'expected_revision' => 3 ), 9 );
	free_library_managed_copy_reconciliation_require( 'conflict' === ( $wrong_revision['state'] ?? null ), 'Wrong revision was not rejected by reconciliation.' );
	free_library_managed_copy_reconciliation_require( $stat_before === $store->stat_calls, 'Wrong revision reached managed-blob stat.' );
	free_library_managed_copy_reconciliation_assert_unchanged( $baseline, free_library_managed_copy_reconciliation_snapshot( $wpdb, $tables, $seed ), 'Wrong revision changed durable reconciliation state.' );
	$wrong_blob = $blob;
	$wrong_blob['blob_id'] = '88888888-8888-4888-8888-888888888888';
	$wrong_receipt = array( 'schema_version' => 1, 'application_ref' => $seed['application_ref'], 'expected_revision' => 2, 'managed_blob_ref' => $wrong_blob );
	$wrong_record = $journal->record_known_blob( $wrong_receipt, 9 );
	free_library_managed_copy_reconciliation_require( 'conflict' === ( $wrong_record['state'] ?? null ), 'Wrong blob receipt was not rejected by the journal.' );
	free_library_managed_copy_reconciliation_assert_unchanged( $baseline, free_library_managed_copy_reconciliation_snapshot( $wpdb, $tables, $seed ), 'Wrong blob receipt changed durable reconciliation state.' );

	$application_fingerprint = (string) $baseline['application']['application_fingerprint'];
	$blob_path = free_library_managed_copy_reconciliation_blob_path( $application_fingerprint );
	free_library_managed_copy_reconciliation_require( is_file( $blob_path ), 'Reconciliation blob path was not published.' );
	unlink( $blob_path );
	$policy_allowed = false;
	$stat_before = $store->stat_calls;
	$missing = $reconciler->reconcile( $request, 9 );
	free_library_managed_copy_reconciliation_require( 'unavailable' === ( $missing['state'] ?? null ) && 'transient_failure' === ( $missing['reason_code'] ?? null ), 'Missing disposable private object did not fail closed.' );
	free_library_managed_copy_reconciliation_require( $stat_before + 1 === $store->stat_calls, 'Missing private object was not tested by one exact stat.' );
	free_library_managed_copy_reconciliation_assert_unchanged( $baseline, free_library_managed_copy_reconciliation_snapshot( $wpdb, $tables, $seed ), 'Missing private object wrote a recovery marker.' );
	free_library_managed_copy_reconciliation_require( false !== file_put_contents( $blob_path, $bytes ) && chmod( $blob_path, 0600 ), 'Reconciliation blob could not be restored after fault setup.' );
	$before_root_fault = free_library_managed_copy_reconciliation_snapshot( $wpdb, $tables, $seed );
	free_library_managed_copy_reconciliation_require( chmod( '/var/lib/free-library-reconciliation', 0000 ), 'Private-root fault setup failed.' );
	$stat_before = $store->stat_calls;
	$root_unavailable = $reconciler->reconcile( $request, 9 );
	free_library_managed_copy_reconciliation_require( 'unavailable' === ( $root_unavailable['state'] ?? null ) && 'not_ready' === ( $root_unavailable['reason_code'] ?? null ), 'Unavailable private-root stat did not fail closed.' );
	free_library_managed_copy_reconciliation_require( $stat_before === $store->stat_calls, 'Unready private root should fail before a stat probe is issued.' );
	free_library_managed_copy_reconciliation_assert_unchanged( $before_root_fault, free_library_managed_copy_reconciliation_snapshot( $wpdb, $tables, $seed ), 'Unavailable private-root stat wrote a recovery marker.' );
	free_library_managed_copy_reconciliation_require( chmod( '/var/lib/free-library-reconciliation', 0700 ), 'Private-root fault setup could not be restored.' );
	$store->stat_mode = 'different';
	$stat_before = $store->stat_calls;
	$different_stat = $reconciler->reconcile( $request, 9 );
	free_library_managed_copy_reconciliation_require( 'conflict' === ( $different_stat['state'] ?? null ) && 'conflict' === ( $different_stat['reason_code'] ?? null ), 'Successful-but-different stat did not conflict.' );
	free_library_managed_copy_reconciliation_require( $stat_before + 1 === $store->stat_calls, 'Different-reference evidence was not obtained by one exact stat.' );
	free_library_managed_copy_reconciliation_assert_unchanged( $baseline, free_library_managed_copy_reconciliation_snapshot( $wpdb, $tables, $seed ), 'Different stat reference changed durable reconciliation state.' );
	$store->stat_mode = 'delegate';

	$before_marker = free_library_managed_copy_reconciliation_snapshot( $wpdb, $tables, $seed );
	$stat_before = $store->stat_calls;
	$first = $reconciler->reconcile( $request, 9 );
	$after_marker = free_library_managed_copy_reconciliation_snapshot( $wpdb, $tables, $seed );
	free_library_managed_copy_reconciliation_require( 'recovery_required' === ( $first['state'] ?? null ) && 'forbidden' === ( $first['reason_code'] ?? null ), 'R2 policy drift did not retain a known blob.' );
	free_library_managed_copy_reconciliation_require( $stat_before + 1 === $store->stat_calls, 'R2 recovery did not perform one exact stat.' );
	free_library_managed_copy_reconciliation_assert_marker( $before_marker, $after_marker, 'forbidden' );
	$replay_before = $after_marker;
	$stat_before = $store->stat_calls;
	$replay = $reconciler->reconcile( $request, 9 );
	$replay_after = free_library_managed_copy_reconciliation_snapshot( $wpdb, $tables, $seed );
	free_library_managed_copy_reconciliation_require( $replay === $first && $replay_before === $replay_after, 'R2 reconciliation replay rewrote the application row.' );
	free_library_managed_copy_reconciliation_require( $stat_before + 1 === $store->stat_calls, 'R2 replay did not reprove the blob with one exact stat.' );

	$policy_allowed = true;
	$stat_before = $store->stat_calls;
	$current = $reconciler->reconcile( $request, 9 );
	free_library_managed_copy_reconciliation_require( 'current' === ( $current['state'] ?? null ), 'Restored R2 authority did not return current.' );
	free_library_managed_copy_reconciliation_require( $stat_before === $store->stat_calls, 'Restored R2 authority unnecessarily reached managed-blob stat.' );
	free_library_managed_copy_reconciliation_require( $replay_after === free_library_managed_copy_reconciliation_snapshot( $wpdb, $tables, $seed ), 'Restored R2 authority wrote a marker.' );
	$resume = $journal->record_known_blob( array( 'schema_version' => 1, 'application_ref' => $seed['application_ref'], 'expected_revision' => 2, 'managed_blob_ref' => $blob ), 9 );
	free_library_managed_copy_reconciliation_require( 'resume_required' === ( $resume['state'] ?? null ) && 'accepted' === ( $resume['reason_code'] ?? null ), 'Direct restored marker recording did not return resume_required.' );
	free_library_managed_copy_reconciliation_require( $replay_after === free_library_managed_copy_reconciliation_snapshot( $wpdb, $tables, $seed ), 'Direct restored marker recording rewrote the marker.' );
	$ready = $journal->record_blob_ready( array( 'schema_version' => 1, 'application_ref' => $seed['application_ref'], 'expected_revision' => 2, 'managed_blob_ref' => $blob ), 9 );
	free_library_managed_copy_reconciliation_require( 'ok' === ( $ready['state'] ?? null ) && 3 === ( $ready['application']['revision'] ?? null ), 'Ordinary blob-ready progress did not clear R2 recovery.' );
	$r3_before = free_library_managed_copy_reconciliation_snapshot( $wpdb, $tables, $seed );
	free_library_managed_copy_reconciliation_require( 'none' === $r3_before['application']['recovery_state'] && null === $r3_before['application']['reason_code'], 'R2 marker was not cleared.' );
	$blob_ready_at = $r3_before['application']['blob_ready_at'];

	$policy_allowed = false;
	$stat_before = $store->stat_calls;
	$r3 = $reconciler->reconcile( array( 'schema_version' => 1, 'application_ref' => $seed['application_ref'], 'expected_revision' => 3 ), 9 );
	$r3_after = free_library_managed_copy_reconciliation_snapshot( $wpdb, $tables, $seed );
	free_library_managed_copy_reconciliation_require( 'recovery_required' === ( $r3['state'] ?? null ) && 'forbidden' === ( $r3['reason_code'] ?? null ), 'R3 policy drift did not retain a known blob.' );
	free_library_managed_copy_reconciliation_require( $stat_before + 1 === $store->stat_calls, 'R3 recovery did not perform one exact stat.' );
	free_library_managed_copy_reconciliation_assert_marker( $r3_before, $r3_after, 'forbidden' );
	free_library_managed_copy_reconciliation_require( $blob_ready_at === $r3_after['application']['blob_ready_at'], 'Reconciliation rewrote immutable blob_ready_at.' );
	$policy_allowed = true;
	$stat_before = $store->stat_calls;
	$r3_current = $reconciler->reconcile( array( 'schema_version' => 1, 'application_ref' => $seed['application_ref'], 'expected_revision' => 3 ), 9 );
	free_library_managed_copy_reconciliation_require( 'current' === ( $r3_current['state'] ?? null ), 'Restored R3 authority did not return current.' );
	free_library_managed_copy_reconciliation_require( $stat_before === $store->stat_calls, 'Restored R3 authority unnecessarily reached managed-blob stat.' );
	$final = $journal->finalize_binding( array( 'schema_version' => 1, 'application_ref' => $seed['application_ref'], 'expected_revision' => 3, 'managed_blob_ref' => $blob ), 9 );
	$complete = free_library_managed_copy_reconciliation_snapshot( $wpdb, $tables, $seed );
	free_library_managed_copy_reconciliation_require( 'ok' === ( $final['state'] ?? null ) && 'applied' === $complete['application']['lifecycle_state'] && 4 === (int) $complete['application']['revision'] && 'none' === $complete['application']['recovery_state'] && null === $complete['application']['reason_code'] && 1 === $complete['counts']['bindings'], 'Ordinary binding finalization did not clear R3 recovery and create one binding.' );
	free_library_managed_copy_reconciliation_require( $blob_ready_at === $complete['application']['blob_ready_at'], 'Ordinary finalization rewrote immutable blob_ready_at.' );
	free_library_managed_copy_reconciliation_require( 1 === (int) $store->put_calls && 0 === (int) $store->open_read_calls && 0 === (int) $store->delete_calls, 'Reconciliation invoked a forbidden provider operation.' );
	free_library_managed_copy_reconciliation_require( 5 === (int) $store->stat_calls, 'Reconciliation did not perform the expected bounded stat probes.' );
	printf( "managed-copy-reconciliation-real-store: ok (stat_calls=%d)\n", (int) $store->stat_calls );
}

rehearse_managed_copy_reconciliation_real_database();

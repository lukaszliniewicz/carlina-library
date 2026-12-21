<?php

/**
 * Disposable packaged managed-copy rehearsal.
 *
 * This fixture is deliberately separate from the source-scan producer and
 * migration fixtures. It composes the real v8 source evidence, review and
 * application journals with the real local reader and managed blob store in
 * the pinned Debian application image. No path or provider reference is
 * emitted in its result.
 */

if ( ! defined( 'ABSPATH' ) ) {
	require_once '/var/www/html/wp-load.php';
}

function free_library_managed_copy_rehearsal_require( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

/** @param array<string,mixed> $value */
function free_library_managed_copy_rehearsal_fingerprint( array $value ): string {
	$encoded = Free_Library_Source_Canonical_JSON::encode( $value );
	free_library_managed_copy_rehearsal_require( 'accepted' === ( $encoded['state'] ?? null ) && is_string( $encoded['payload'] ?? null ), 'Could not derive canonical rehearsal evidence.' );
	return hash( 'sha256', (string) $encoded['payload'] );
}

function free_library_managed_copy_rehearsal_etag( string $path ): string {
	clearstatcache( true, $path );
	$stat = @lstat( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Fixture turns native read failures into a finite assertion.
	free_library_managed_copy_rehearsal_require( is_array( $stat ), 'Managed-copy source stat was unavailable.' );
	foreach ( array( 'dev', 'ino', 'mode', 'size', 'mtime' ) as $field ) {
		free_library_managed_copy_rehearsal_require( isset( $stat[ $field ] ) && is_int( $stat[ $field ] ) && $stat[ $field ] >= 0, 'Managed-copy source stat was malformed.' );
	}
	return free_library_managed_copy_rehearsal_fingerprint(
		array(
			'dev'   => $stat['dev'],
			'ino'   => $stat['ino'],
			'mode'  => $stat['mode'],
			'size'  => $stat['size'],
			'mtime' => $stat['mtime'],
		)
	);
}

/** @return array<string,mixed> */
function free_library_managed_copy_rehearsal_policy( int $actor, array $subject ): array {
	$decision = array(
		'schema_version' => 1,
		'allowed'        => true,
		'operation'      => Free_Library_Catalogue_Import_Policy_Contract::OPERATION,
		'subject'        => array( 'kind' => 'item_version', 'item_id' => (int) $subject['item_id'], 'item_version_id' => (int) $subject['item_version_id'] ),
		'principal'      => array( 'kind' => 'wp_user', 'user_id' => $actor ),
		'factors'        => array( 'projection_kind' => (string) $subject['projection_kind'], 'policy_fingerprint' => str_repeat( '0', 64 ) ),
		'reason'         => array( 'code' => 'allowed' ),
		'credential'     => array( 'kind' => 'none' ),
		'cache'          => array( 'cacheable' => false ),
		'authority'      => Free_Library_Catalogue_Import_Policy_Contract::AUTHORITY,
	);
	$fingerprint = Free_Library_Catalogue_Import_Policy_Contract::policy_fingerprint( $decision );
	free_library_managed_copy_rehearsal_require( is_string( $fingerprint ), 'Could not derive rehearsal policy authority.' );
	$decision['factors']['policy_fingerprint'] = $fingerprint;
	free_library_managed_copy_rehearsal_require( null !== Free_Library_Catalogue_Import_Policy_Contract::validate_decision( $decision ), 'Rehearsal policy authority was not canonical.' );
	return $decision;
}

/** @return array<string,mixed> */
function free_library_managed_copy_rehearsal_item( wpdb $wpdb, string $items, string $versions, string $slug, string $timestamp ): array {
	free_library_managed_copy_rehearsal_require(
		1 === $wpdb->insert(
			$items,
			array(
				'parent_id'     => 0,
				'title'         => 'Managed-copy rehearsal target',
				'slug'          => $slug,
				'author_id'     => 9,
				'status'        => 'pending',
				'date_created'  => $timestamp,
				'date_modified' => $timestamp,
				'lms_mode'      => 0,
			)
		),
		'Target item could not be seeded.'
	);
	$item_id = (int) $wpdb->insert_id;
	free_library_managed_copy_rehearsal_require( $item_id > 0, 'Target item did not receive an id.' );
	free_library_managed_copy_rehearsal_require(
		1 === $wpdb->insert(
			$versions,
			array(
				'item_id'          => $item_id,
				'file_type'        => 'application/pdf',
				'readiness_status' => 'ready',
			)
		),
		'Target version could not be seeded.'
	);
	$version_id = (int) $wpdb->insert_id;
	free_library_managed_copy_rehearsal_require( $version_id > 0, 'Target version did not receive an id.' );
	return array( 'item_id' => $item_id, 'version_id' => $version_id );
}

/**
 * Seed one complete source → scan → analysis → review → target chain and
 * prepare its real application journal row.
 *
 * @param array<string,string> $tables
 * @param array<string,mixed>  $spec
 * @return array<string,mixed>
 */
function free_library_managed_copy_rehearsal_seed_case( wpdb $wpdb, array $tables, Free_Library_Source_Scan_Analysis_Store $analysis_store, Free_Library_Source_Import_Review_Journal $review_journal, Free_Library_Source_Import_Application_Journal $application_journal, array $spec ): array {
	$timestamp = '2026-08-28 12:00:00';
	$source_uuid = $spec['source_uuid'];
	$object_uuid = $spec['object_uuid'];
	$scan_ref    = $spec['scan_ref'];
	$locator     = $spec['locator'];
	$path        = '/fixtures/producer-source/' . $locator;
	clearstatcache( true, $path );
	$stat = @lstat( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Fixture assertion.
	free_library_managed_copy_rehearsal_require( is_array( $stat ) && isset( $stat['size'] ) && is_int( $stat['size'] ) && $stat['size'] > 0, 'Managed-copy source fixture is missing.' );
	$size = $stat['size'];
	$etag = free_library_managed_copy_rehearsal_etag( $path );
	$identity = array(
		'identity_kind'  => 'source_locator',
		'locator_ref'    => $locator,
		'schema_version' => 1,
		'source_id'      => $source_uuid,
	);
	$identity_fingerprint = free_library_managed_copy_rehearsal_fingerprint( $identity );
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
	$evidence_fingerprint = free_library_managed_copy_rehearsal_fingerprint( $evidence );

	free_library_managed_copy_rehearsal_require(
		1 === $wpdb->insert(
			$tables['catalogue_sources'],
			array(
				'source_uuid'              => $source_uuid,
				'source_type'              => 'local_mount',
				'label'                    => 'Disposable managed-copy source',
				'enabled'                  => 1,
				'configuration_ref'        => 'cfg_v1_managed_copy_' . $spec['suffix'],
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
		),
		'Managed-copy source could not be seeded.'
	);
	$source_id = (int) $wpdb->insert_id;
	$cursor = Free_Library_Source_Canonical_JSON::encode( array( 'schema_version' => 1, 'ordering' => 'bytewise-v1', 'frames' => array() ) );
	free_library_managed_copy_rehearsal_require( 'accepted' === ( $cursor['state'] ?? null ), 'Managed-copy completed cursor was not canonical.' );
	free_library_managed_copy_rehearsal_require(
		1 === $wpdb->insert(
			$tables['source_scan_sessions'],
			array(
				'scan_ref'                       => $scan_ref,
				'scan_fingerprint'               => hash( 'sha256', $scan_ref ),
				'source_id'                      => $source_id,
				'source_configuration_generation' => 1,
				'traversal_contract_version'     => 1,
				'traversal_policy_fingerprint'   => hash( 'sha256', 'managed-copy-traversal-v1' ),
				'lifecycle_state'                => 'completed',
				'revision'                      => 3,
				'cursor_state'                   => $cursor['payload'],
				'cursor_fingerprint'             => $cursor['fingerprint'],
				'examined_count'                 => 1,
				'observed_count'                 => 1,
				'finding_count'                  => 0,
				'created_by'                     => 9,
				'updated_by'                     => 9,
				'created_at'                     => $timestamp,
				'updated_at'                     => $timestamp,
				'completed_at'                   => $timestamp,
			)
		),
		'Managed-copy scan could not be seeded.'
	);
	$scan_id = (int) $wpdb->insert_id;
	$object_row = array(
		'object_uuid'                     => $object_uuid,
		'source_id'                       => $source_id,
		'source_configuration_generation' => 1,
		'identity_kind'                   => 'source_locator',
		'identity_fingerprint'            => $identity_fingerprint,
		'locator_ref'                     => $locator,
		'locator_fingerprint'              => hash( 'sha256', $locator ),
		'observation_revision'             => 1,
		'observation_state'                => 'available',
		'display_name'                    => basename( $locator ),
		'media_type'                      => 'application/pdf',
		'size_bytes'                      => $size,
		'modified_at'                     => null,
		'etag_fingerprint'                => $etag,
		'checksum_algorithm'              => null,
		'checksum_fingerprint'            => null,
		'first_observed_at'               => $timestamp,
		'last_observed_at'                => $timestamp,
		'created_at'                      => $timestamp,
		'updated_at'                      => $timestamp,
	);
	free_library_managed_copy_rehearsal_require( 1 === $wpdb->insert( $tables['source_objects'], $object_row ), 'Managed-copy source object could not be seeded.' );
	$object_id = (int) $wpdb->insert_id;
	$entry_fingerprint = hash( 'sha256', "free-library/source-scan-entry/v1\0{$object_uuid}" );
	free_library_managed_copy_rehearsal_require(
		1 === $wpdb->insert(
			$tables['source_scan_entries'],
			array(
				'scan_id'                         => $scan_id,
				'entry_fingerprint'               => $entry_fingerprint,
				'source_object_id'                => $object_id,
				'source_object_observation_revision' => 1,
				'entry_state'                     => 'observed',
				'evidence_fingerprint'             => $evidence_fingerprint,
				'reason_code'                     => null,
				'created_at'                      => $timestamp,
			)
		),
		'Managed-copy scan entry could not be seeded.'
	);
	$analysis = $analysis_store->record(
		array(
			'schema_version'            => 1,
			'scan_ref'                 => $scan_ref,
			'entry_fingerprint'        => $entry_fingerprint,
			'analysis_contract_version' => 1,
			'analysis_policy_fingerprint' => hash( 'sha256', 'managed-copy-analysis-v1' ),
			'analysis'                 => array(
				'analysis_state'                  => 'complete',
				'reason_code'                     => 'accepted',
				'detected_media_type'             => 'application/pdf',
				'classifier_kind'                 => 'signature',
				'classifier_version'              => 1,
				'sniffed_bytes'                   => 0,
				'hashed_bytes'                    => 0,
				'metadata_status'                 => 'not_attempted',
				'content_fingerprint_kind'        => null,
				'content_fingerprint_key_version' => null,
				'content_fingerprint'              => null,
			),
			'actor' => 9,
		)
	);
	free_library_managed_copy_rehearsal_require( 'ok' === ( $analysis['state'] ?? null ), 'Managed-copy analysis could not be recorded.' );
	$review_created = $review_journal->create(
		array(
			'schema_version'               => 1,
			'scan_ref'                    => $scan_ref,
			'analysis_contract_version'   => 1,
			'analysis_policy_fingerprint' => hash( 'sha256', 'managed-copy-analysis-v1' ),
			'entries'                     => array( array( 'entry_fingerprint' => $entry_fingerprint, 'disposition' => 'eligible_for_import', 'import_strategy' => 'copy_to_managed_blob' ) ),
			'actor'                       => 9,
		)
	);
	free_library_managed_copy_rehearsal_require( 'ok' === ( $review_created['state'] ?? null ) && is_array( $review_created['review'] ?? null ), 'Managed-copy review could not be recorded.' );
	$review_ref = (string) $review_created['review']['review_ref'];
	$review_uuid = Free_Library_Source_Import_Review_Journal_Contract::uuid_from_review_ref( $review_ref );
	$review_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['source_import_reviews']} WHERE review_uuid = %s LIMIT 1", $review_uuid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	$review_entry_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['source_import_review_entries']} WHERE review_id = %d AND entry_fingerprint = %s LIMIT 1", $review_id, $entry_fingerprint ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	free_library_managed_copy_rehearsal_require( $review_id > 0 && $review_entry_id > 0, 'Managed-copy review relation was incomplete.' );
	$target = free_library_managed_copy_rehearsal_item( $wpdb, $wpdb->prefix . 'free_library_items', $wpdb->prefix . 'free_library_item_versions', 'managed-copy-' . $spec['suffix'], $timestamp );
	$intent = array(
		'schema_version'         => 1,
		'review_ref'             => $review_ref,
		'review_revision'        => 1,
		'entry_fingerprint'      => $entry_fingerprint,
		'target_item_id'         => $target['item_id'],
		'target_item_version_id' => $target['version_id'],
		'strategy'               => Free_Library_Source_Import_Application_Contract::COPY_TO_MANAGED_BLOB,
		'blob_store_alias'       => 'managed_copy',
		'actor'                  => 9,
	);
	$prepared = $application_journal->prepare( $intent, 9 );
	free_library_managed_copy_rehearsal_require( 'ok' === ( $prepared['state'] ?? null ) && is_array( $prepared['application'] ?? null ), 'Managed-copy application could not be prepared.' );
	return array(
		'source_id'        => $source_id,
		'source_uuid'      => $source_uuid,
		'object_id'        => $object_id,
		'entry_fingerprint' => $entry_fingerprint,
		'application_ref'  => $prepared['application']['application_ref'],
		'item_id'          => $target['item_id'],
		'version_id'       => $target['version_id'],
	);
}

/** Delegate to the real reader, then model a failure after source publication. */
final class Free_Library_Managed_Copy_Rehearsal_Trailing_Reader {
	/** @var object */
	private $inner;
	public function __construct( object $inner ) { $this->inner = $inner; }
	public function prehash( array $request ): array { return $this->inner->prehash( $request ); }
	public function stream( array $receipt, callable $consumer ): array {
		$this->inner->stream( $receipt, $consumer );
		return array( 'schema_version' => 1, 'state' => 'unavailable', 'consumed_bytes' => null, 'reason_code' => 'transient_failure' );
	}
}

/** Drop only the caller's journal checkpoint after physical publication. */
final class Free_Library_Managed_Copy_Rehearsal_Dropped_Checkpoint_Journal {
	/** @var object */
	private $inner;
	public function __construct( object $inner ) { $this->inner = $inner; }
	public function begin_copy( array $command, $actor ): array { return $this->inner->begin_copy( $command, $actor ); }
	public function load_copy_authority( array $command, $actor ): array { return $this->inner->load_copy_authority( $command, $actor ); }
	public function record_blob_ready( array $command, $actor ): array {
		return array( 'schema_version' => 1, 'state' => 'unavailable', 'authority' => null, 'reason_code' => 'transient_failure' );
	}
	public function finalize_binding( array $command, $actor ): array { return $this->inner->finalize_binding( $command, $actor ); }
}

/**
 * @return array{handler:Free_Library_Source_Import_Managed_Copy_Handler,store:Free_Library_Local_Private_Blob_Store}
 */
function free_library_managed_copy_rehearsal_composition( wpdb $wpdb, Free_Library_Source_Scan_Analysis_Store $analysis_store, Free_Library_Source_Import_Review_Journal $review_journal, string $source_uuid, ?string $reader_mode = null, ?string $journal_mode = null ): array {
	$store = new Free_Library_Local_Private_Blob_Store( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), 'managed_copy', 'Disposable managed-copy store', '/var/lib/free-library-producer', array( '/var/www/html' ), 1048576 );
	$registry = new Free_Library_Blob_Store_Registry( array( 'managed_copy' => $store ) );
	$policy = static function ( $actor, array $subject ): array { return free_library_managed_copy_rehearsal_policy( (int) $actor, $subject ); };
	$journal = new Free_Library_Source_Import_Application_Journal( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), $review_journal, $registry, $policy );
	$reader = new Free_Library_Local_Mount_Import_Reader( $source_uuid, 1, 'library', new Free_Library_Local_Mount_Allowlist( array( 'library' => '/fixtures/producer-source' ) ), $analysis_store );
	if ( 'trailing' === $reader_mode ) {
		$reader = new Free_Library_Managed_Copy_Rehearsal_Trailing_Reader( $reader );
	}
	if ( 'drop_record' === $journal_mode ) {
		$journal = new Free_Library_Managed_Copy_Rehearsal_Dropped_Checkpoint_Journal( $journal );
	}
	return array( 'handler' => new Free_Library_Source_Import_Managed_Copy_Handler( $journal, array( $source_uuid . ':1' => $reader ) ), 'store' => $store );
}

/** @return array{application:int,blob:int,binding:int,state:string,revision:int} */
function free_library_managed_copy_rehearsal_counts( wpdb $wpdb, array $tables, string $application_ref, int $version_id ): array {
	$uuid = Free_Library_Source_Import_Application_Journal_Contract::uuid_from_ref( $application_ref );
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT application_fingerprint, lifecycle_state, revision FROM {$tables['source_import_applications']} WHERE application_uuid = %s LIMIT 1", $uuid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	free_library_managed_copy_rehearsal_require( is_array( $row ), 'Managed-copy application row was not readable.' );
	$app_fingerprint = (string) $row['application_fingerprint'];
	return array(
		'application' => 1,
		'blob'        => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['managed_blobs']} WHERE object_ref_fingerprint = %s AND lifecycle_state = %s", $app_fingerprint, 'available' ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
		'binding'     => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['catalogue_asset_bindings']} WHERE item_version_id = %d AND state = %s", $version_id, 'active' ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
		'state'       => (string) $row['lifecycle_state'],
		'revision'    => (int) $row['revision'],
	);
}

function rehearse_managed_copy_real_database(): void {
	global $wpdb;
	$tables = Free_Library_Source_Boundary_Storage::table_names();
	free_library_managed_copy_rehearsal_require( is_array( $tables ) && 28 === count( $tables ), 'Managed-copy rehearsal requires all twenty-eight source-schema tables.' );
	$schema = Free_Library_Source_Boundary_Migration::verify();
	free_library_managed_copy_rehearsal_require( is_array( $schema ) && true === ( $schema['verified'] ?? false ) && 12 === (int) ( $schema['schema_version'] ?? 0 ) && 'ready' === ( $schema['schema_state'] ?? null ), 'Managed-copy rehearsal requires exact ready schema-v12 evidence.' );
	free_library_managed_copy_rehearsal_require( 33 === (int) posix_geteuid() && 33 === (int) posix_getegid(), 'Managed-copy producer is not running as www-data.' );
	$private = @lstat( '/var/lib/free-library-producer' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Finite fixture assertion.
	free_library_managed_copy_rehearsal_require( is_array( $private ) && 33 === (int) ( $private['uid'] ?? -1 ) && 0700 === ( (int) ( $private['mode'] ?? 0 ) & 0777 ), 'Managed-copy private root owner or mode is unsafe.' );
	free_library_managed_copy_rehearsal_require( ! is_writable( '/fixtures/producer-source' ), 'Managed-copy authoritative source is writable.' );

	$analysis_store = new Free_Library_Source_Scan_Analysis_Store( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ) );
	$review_journal = new Free_Library_Source_Import_Review_Journal( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ) );
	$store_for_prepare = new Free_Library_Local_Private_Blob_Store( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), 'managed_copy', 'Disposable managed-copy store', '/var/lib/free-library-producer', array( '/var/www/html' ), 1048576 );
	free_library_managed_copy_rehearsal_require( 'ready' === ( $store_for_prepare->readiness()['state'] ?? null ), 'Managed-copy private store did not report ready.' );
	$registry = new Free_Library_Blob_Store_Registry( array( 'managed_copy' => $store_for_prepare ) );
	$policy = static function ( $actor, array $subject ): array { return free_library_managed_copy_rehearsal_policy( (int) $actor, $subject ); };
	$application_journal = new Free_Library_Source_Import_Application_Journal( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), $review_journal, $registry, $policy );
	$cases = array(
		'primary' => array( 'suffix' => 'primary', 'source_uuid' => '11111111-1111-4111-8111-111111111111', 'object_uuid' => '22222222-2222-4222-8222-222222222222', 'scan_ref' => 'scan_v1_11111111-1111-4111-8111-111111111111', 'locator' => 'library/primary.pdf' ),
		'trailing' => array( 'suffix' => 'trailing', 'source_uuid' => '33333333-3333-4333-8333-333333333333', 'object_uuid' => '44444444-4444-4444-8444-444444444444', 'scan_ref' => 'scan_v1_33333333-3333-4333-8333-333333333333', 'locator' => 'library/trailing.pdf' ),
		'drift' => array( 'suffix' => 'drift', 'source_uuid' => '55555555-5555-4555-8555-555555555555', 'object_uuid' => '66666666-6666-4666-8666-666666666666', 'scan_ref' => 'scan_v1_55555555-5555-4555-8555-555555555555', 'locator' => 'library/drift.pdf' ),
	);
	$seeded = array();
	foreach ( $cases as $key => $spec ) {
		$seeded[ $key ] = free_library_managed_copy_rehearsal_seed_case( $wpdb, $tables, $analysis_store, $review_journal, $application_journal, $spec );
	}
	$primary_inspection = $application_journal->inspect(
		array(
			'schema_version'  => 1,
			'application_ref' => $seeded['primary']['application_ref'],
		),
		9
	);
	free_library_managed_copy_rehearsal_require(
		'ok' === ( $primary_inspection['state'] ?? null ),
		sprintf(
			'Prepared managed-copy authority was not inspectable (state=%s; reason=%s; database=%s).',
			is_string( $primary_inspection['state'] ?? null ) ? $primary_inspection['state'] : 'malformed',
			is_string( $primary_inspection['reason_code'] ?? null ) ? $primary_inspection['reason_code'] : 'malformed',
			'' === (string) $wpdb->last_error ? 'none' : (string) $wpdb->last_error
		)
	);

	$primary_composition = free_library_managed_copy_rehearsal_composition( $wpdb, $analysis_store, $review_journal, $seeded['primary']['source_uuid'] );
	$primary_request = array( 'schema_version' => 1, 'application_ref' => $seeded['primary']['application_ref'], 'expected_revision' => 1 );
	$primary_first = $primary_composition['handler']->execute( $primary_request, 9 );
	$primary_counts = free_library_managed_copy_rehearsal_counts( $wpdb, $tables, $seeded['primary']['application_ref'], $seeded['primary']['version_id'] );
	free_library_managed_copy_rehearsal_require(
		'ok' === ( $primary_first['state'] ?? null ),
		sprintf(
			'Managed-copy happy path did not complete (state=%s; reason=%s; lifecycle=%s; revision=%d; blobs=%d; bindings=%d).',
			is_string( $primary_first['state'] ?? null ) ? $primary_first['state'] : 'malformed',
			is_string( $primary_first['reason_code'] ?? null ) ? $primary_first['reason_code'] : 'malformed',
			$primary_counts['state'],
			$primary_counts['revision'],
			$primary_counts['blob'],
			$primary_counts['binding']
		)
	);
	free_library_managed_copy_rehearsal_require( 'applied' === $primary_counts['state'] && 4 === $primary_counts['revision'] && 1 === $primary_counts['blob'] && 1 === $primary_counts['binding'], 'Managed-copy happy path did not persist one applied binding and blob.' );
	$primary_replay = free_library_managed_copy_rehearsal_composition( $wpdb, $analysis_store, $review_journal, $seeded['primary']['source_uuid'] )['handler']->execute( array( 'schema_version' => 1, 'application_ref' => $seeded['primary']['application_ref'], 'expected_revision' => 4 ), 9 );
	free_library_managed_copy_rehearsal_require( $primary_replay === $primary_first, 'Managed-copy restart replay was not exact.' );
	free_library_managed_copy_rehearsal_require( $primary_counts === free_library_managed_copy_rehearsal_counts( $wpdb, $tables, $seeded['primary']['application_ref'], $seeded['primary']['version_id'] ), 'Managed-copy replay created duplicate durable state.' );

	$trailing_composition = free_library_managed_copy_rehearsal_composition( $wpdb, $analysis_store, $review_journal, $seeded['trailing']['source_uuid'], 'trailing' );
	$trailing_first = $trailing_composition['handler']->execute( array( 'schema_version' => 1, 'application_ref' => $seeded['trailing']['application_ref'], 'expected_revision' => 1 ), 9 );
	$trailing_counts = free_library_managed_copy_rehearsal_counts( $wpdb, $tables, $seeded['trailing']['application_ref'], $seeded['trailing']['version_id'] );
	free_library_managed_copy_rehearsal_require( 'recovery_required' === ( $trailing_first['state'] ?? null ) && 'blob_ready' === $trailing_counts['state'] && 3 === $trailing_counts['revision'] && 1 === $trailing_counts['blob'] && 0 === $trailing_counts['binding'], 'Trailing publication failure did not leave one recoverable blob-ready application.' );
	$trailing_retry = free_library_managed_copy_rehearsal_composition( $wpdb, $analysis_store, $review_journal, $seeded['trailing']['source_uuid'] )['handler']->execute( array( 'schema_version' => 1, 'application_ref' => $seeded['trailing']['application_ref'], 'expected_revision' => 3 ), 9 );
	$trailing_counts = free_library_managed_copy_rehearsal_counts( $wpdb, $tables, $seeded['trailing']['application_ref'], $seeded['trailing']['version_id'] );
	free_library_managed_copy_rehearsal_require( 'ok' === ( $trailing_retry['state'] ?? null ) && 'applied' === $trailing_counts['state'] && 1 === $trailing_counts['blob'] && 1 === $trailing_counts['binding'], 'Clean retry did not finalize the published trailing-failure blob.' );

	$drift_composition = free_library_managed_copy_rehearsal_composition( $wpdb, $analysis_store, $review_journal, $seeded['drift']['source_uuid'], null, 'drop_record' );
	$drift_first = $drift_composition['handler']->execute( array( 'schema_version' => 1, 'application_ref' => $seeded['drift']['application_ref'], 'expected_revision' => 1 ), 9 );
	$drift_counts = free_library_managed_copy_rehearsal_counts( $wpdb, $tables, $seeded['drift']['application_ref'], $seeded['drift']['version_id'] );
	free_library_managed_copy_rehearsal_require( 'recovery_required' === ( $drift_first['state'] ?? null ) && 'copying' === $drift_counts['state'] && 2 === $drift_counts['revision'] && 1 === $drift_counts['blob'] && 0 === $drift_counts['binding'], 'Dropped application checkpoint did not retain the provider blob.' );
	free_library_managed_copy_rehearsal_require( 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$tables['source_objects']} SET observation_revision = 2 WHERE id = %d", $seeded['drift']['object_id'] ) ), 'Could not stage source authority drift.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	$drift_retry = free_library_managed_copy_rehearsal_composition( $wpdb, $analysis_store, $review_journal, $seeded['drift']['source_uuid'] )['handler']->execute( array( 'schema_version' => 1, 'application_ref' => $seeded['drift']['application_ref'], 'expected_revision' => 2 ), 9 );
	$drift_counts = free_library_managed_copy_rehearsal_counts( $wpdb, $tables, $seeded['drift']['application_ref'], $seeded['drift']['version_id'] );
	free_library_managed_copy_rehearsal_require( 'recovery_required' === ( $drift_retry['state'] ?? null ) && 'copying' === $drift_counts['state'] && 2 === $drift_counts['revision'] && 1 === $drift_counts['blob'] && 0 === $drift_counts['binding'], 'Drifted source authority incorrectly allowed binding recovery.' );

	printf( "managed-copy-real-store: ok\n" );
}

rehearse_managed_copy_real_database();

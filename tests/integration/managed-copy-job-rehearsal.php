<?php

declare( strict_types=1 );

/**
 * Disposable packaged managed-copy job rehearsal.
 *
 * This fixture is deliberately separate from the source-scan producer and
 * migration fixtures. It composes the real v12 source evidence, review and
 * application journals with the real local reader and managed blob store in
 * the pinned Debian application image. No path or provider reference is
 * emitted in its result.
 */

if ( ! defined( 'ABSPATH' ) ) {
	require_once '/var/www/html/wp-load.php';
}

function free_library_managed_copy_job_rehearsal_require( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

/** @param array<string,mixed> $value */
function free_library_managed_copy_job_rehearsal_fingerprint( array $value ): string {
	$encoded = Free_Library_Source_Canonical_JSON::encode( $value );
	free_library_managed_copy_job_rehearsal_require( 'accepted' === ( $encoded['state'] ?? null ) && is_string( $encoded['payload'] ?? null ), 'Could not derive canonical rehearsal evidence.' );
	return hash( 'sha256', (string) $encoded['payload'] );
}

function free_library_managed_copy_job_rehearsal_etag( string $path ): string {
	clearstatcache( true, $path );
	$stat = @lstat( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Fixture turns native read failures into a finite assertion.
	$identity = free_library_managed_copy_job_rehearsal_source_stat_identity( $stat );
	return free_library_managed_copy_job_rehearsal_fingerprint(
		$identity
	);
}

/** @param mixed $stat
 *  @return array<string,int>
 */
function free_library_managed_copy_job_rehearsal_source_stat_identity( $stat ): array {
	free_library_managed_copy_job_rehearsal_require( is_array( $stat ), 'Managed-copy source stat was unavailable.' );
	$identity = array();
	foreach ( array( 'dev', 'ino', 'mode', 'size', 'mtime' ) as $field ) {
		free_library_managed_copy_job_rehearsal_require( isset( $stat[ $field ] ) && is_int( $stat[ $field ] ) && $stat[ $field ] >= 0, 'Managed-copy source stat was malformed.' );
		$identity[ $field ] = $stat[ $field ];
	}
	return $identity;
}

/** @return array<string,mixed> */
function free_library_managed_copy_job_rehearsal_item( wpdb $wpdb, string $items, string $versions, string $slug, string $timestamp, int $author_id = 1, string $status = 'publish' ): array {
	free_library_managed_copy_job_rehearsal_require(
		1 === $wpdb->insert(
			$items,
			array(
				'parent_id'     => 0,
				'title'         => 'Managed-copy rehearsal target',
				'slug'          => $slug,
				'author_id'     => $author_id,
				'status'        => $status,
				'date_created'  => $timestamp,
				'date_modified' => $timestamp,
				'lms_mode'      => 0,
			)
		),
		'Target item could not be seeded.'
	);
	$item_id = (int) $wpdb->insert_id;
	free_library_managed_copy_job_rehearsal_require( $item_id > 0, 'Target item did not receive an id.' );
	free_library_managed_copy_job_rehearsal_require(
		1 === $wpdb->insert(
			$versions,
			array(
				'item_id'          => $item_id,
				'author_id'        => 1,
				'file_type'        => 'application/pdf',
				'readiness_status' => 'ready',
			)
		),
		'Target version could not be seeded.'
	);
	$version_id = (int) $wpdb->insert_id;
	free_library_managed_copy_job_rehearsal_require( $version_id > 0, 'Target version did not receive an id.' );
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
function free_library_managed_copy_job_rehearsal_seed_case( wpdb $wpdb, array $tables, Free_Library_Source_Scan_Analysis_Store $analysis_store, Free_Library_Source_Import_Review_Journal $review_journal, Free_Library_Source_Import_Application_Journal $application_journal, array $spec ): array {
	$timestamp = '2026-08-28 12:00:00';
	$actor     = isset( $spec['actor'] ) ? (int) $spec['actor'] : 1;
	$target_author = isset( $spec['target_author'] ) ? (int) $spec['target_author'] : 1;
	$target_status = isset( $spec['target_status'] ) ? (string) $spec['target_status'] : 'publish';
	$source_uuid = $spec['source_uuid'];
	$object_uuid = $spec['object_uuid'];
	$scan_ref    = $spec['scan_ref'];
	$locator     = $spec['locator'];
	$path        = '/fixtures/producer-source/' . $locator;
	clearstatcache( true, $path );
	$stat = @lstat( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Fixture assertion.
	free_library_managed_copy_job_rehearsal_require( is_array( $stat ) && isset( $stat['size'] ) && is_int( $stat['size'] ) && $stat['size'] > 0, 'Managed-copy source fixture is missing.' );
	$size = $stat['size'];
	$etag = free_library_managed_copy_job_rehearsal_etag( $path );
	$identity = array(
		'identity_kind'  => 'source_locator',
		'locator_ref'    => $locator,
		'schema_version' => 1,
		'source_id'      => $source_uuid,
	);
	$identity_fingerprint = free_library_managed_copy_job_rehearsal_fingerprint( $identity );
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
	$evidence_fingerprint = free_library_managed_copy_job_rehearsal_fingerprint( $evidence );
	$config_ref = 'cfg_v1_managed_copy_' . $spec['suffix'];
	$config_payload = Free_Library_Source_Canonical_JSON::encode( array( 'mount_alias' => 'library' ) );
	free_library_managed_copy_job_rehearsal_require( 'accepted' === ( $config_payload['state'] ?? null ), 'Managed-copy source configuration was not canonical.' );
	free_library_managed_copy_job_rehearsal_require(
		1 === $wpdb->insert(
			$tables['source_configurations'],
			array(
				'configuration_ref'            => $config_ref,
				'source_uuid'                  => $source_uuid,
				'source_type'                  => 'local_mount',
				'configuration_schema_version' => 1,
				'configuration_generation'     => 1,
				'payload'                      => $config_payload['payload'],
				'payload_fingerprint'          => $config_payload['fingerprint'],
				'created_by'                   => $actor,
				'created_at'                   => $timestamp,
			)
		),
		'Managed-copy source configuration could not be seeded.'
	);

	free_library_managed_copy_job_rehearsal_require(
		1 === $wpdb->insert(
			$tables['catalogue_sources'],
			array(
				'source_uuid'              => $source_uuid,
				'source_type'              => 'local_mount',
				'label'                    => 'Disposable managed-copy source',
				'enabled'                  => 1,
				'configuration_ref'        => $config_ref,
				'credential_ref'           => null,
				'configuration_generation' => 1,
				'readiness_state'          => 'ready',
				'readiness_code'           => null,
				'cursor_ref'               => null,
				'cursor_fingerprint'       => null,
				'revision'                 => 1,
				'created_by'               => $actor,
				'updated_by'               => $actor,
				'created_at'               => $timestamp,
				'updated_at'               => $timestamp,
			)
		),
		'Managed-copy source could not be seeded.'
	);
	$source_id = (int) $wpdb->insert_id;
	$cursor = Free_Library_Source_Canonical_JSON::encode( array( 'schema_version' => 1, 'ordering' => 'bytewise-v1', 'frames' => array() ) );
	free_library_managed_copy_job_rehearsal_require( 'accepted' === ( $cursor['state'] ?? null ), 'Managed-copy completed cursor was not canonical.' );
	free_library_managed_copy_job_rehearsal_require(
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
				'created_by'                     => $actor,
				'updated_by'                     => $actor,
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
	free_library_managed_copy_job_rehearsal_require( 1 === $wpdb->insert( $tables['source_objects'], $object_row ), 'Managed-copy source object could not be seeded.' );
	$object_id = (int) $wpdb->insert_id;
	$entry_fingerprint = hash( 'sha256', "free-library/source-scan-entry/v1\0{$object_uuid}" );
	free_library_managed_copy_job_rehearsal_require(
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
			'actor' => $actor,
		)
	);
	free_library_managed_copy_job_rehearsal_require( 'ok' === ( $analysis['state'] ?? null ), 'Managed-copy analysis could not be recorded.' );
	$review_created = $review_journal->create(
		array(
			'schema_version'               => 1,
			'scan_ref'                    => $scan_ref,
			'analysis_contract_version'   => 1,
			'analysis_policy_fingerprint' => hash( 'sha256', 'managed-copy-analysis-v1' ),
			'entries'                     => array( array( 'entry_fingerprint' => $entry_fingerprint, 'disposition' => 'eligible_for_import', 'import_strategy' => 'copy_to_managed_blob' ) ),
			'actor'                       => $actor,
		)
	);
	free_library_managed_copy_job_rehearsal_require( 'ok' === ( $review_created['state'] ?? null ) && is_array( $review_created['review'] ?? null ), 'Managed-copy review could not be recorded.' );
	$review_ref = (string) $review_created['review']['review_ref'];
	$review_uuid = Free_Library_Source_Import_Review_Journal_Contract::uuid_from_review_ref( $review_ref );
	$review_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['source_import_reviews']} WHERE review_uuid = %s LIMIT 1", $review_uuid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	$review_entry_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['source_import_review_entries']} WHERE review_id = %d AND entry_fingerprint = %s LIMIT 1", $review_id, $entry_fingerprint ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	free_library_managed_copy_job_rehearsal_require( $review_id > 0 && $review_entry_id > 0, 'Managed-copy review relation was incomplete.' );
	$target = free_library_managed_copy_job_rehearsal_item( $wpdb, $wpdb->prefix . 'free_library_items', $wpdb->prefix . 'free_library_item_versions', 'managed-copy-' . $spec['suffix'], $timestamp, $target_author, $target_status );
	$intent = array(
		'schema_version'         => 1,
		'review_ref'             => $review_ref,
		'review_revision'        => 1,
		'entry_fingerprint'      => $entry_fingerprint,
		'target_item_id'         => $target['item_id'],
		'target_item_version_id' => $target['version_id'],
		'strategy'               => Free_Library_Source_Import_Application_Contract::COPY_TO_MANAGED_BLOB,
		'blob_store_alias'       => 'managed_copy',
		'actor'                  => $actor,
	);
	$prepared = $application_journal->prepare( $intent, $actor );
	free_library_managed_copy_job_rehearsal_require( 'ok' === ( $prepared['state'] ?? null ) && is_array( $prepared['application'] ?? null ), 'Managed-copy application could not be prepared.' );
	return array(
		'source_id'        => $source_id,
		'source_uuid'      => $source_uuid,
		'object_id'        => $object_id,
		'entry_fingerprint' => $entry_fingerprint,
		'intent'           => $intent,
		'application_ref'  => $prepared['application']['application_ref'],
		'item_id'          => $target['item_id'],
		'version_id'       => $target['version_id'],
		'actor'            => $actor,
		'configuration_ref' => $config_ref,
		'locator'          => $locator,
	);
}

/** @return array{application:int,blob:int,binding:int,state:string,revision:int} */
function free_library_managed_copy_job_rehearsal_counts( wpdb $wpdb, array $tables, string $application_ref, int $version_id ): array {
	$uuid = Free_Library_Source_Import_Application_Journal_Contract::uuid_from_ref( $application_ref );
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT application_fingerprint, lifecycle_state, revision FROM {$tables['source_import_applications']} WHERE application_uuid = %s LIMIT 1", $uuid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	free_library_managed_copy_job_rehearsal_require( is_array( $row ), 'Managed-copy application row was not readable.' );
	$app_fingerprint = (string) $row['application_fingerprint'];
	return array(
		'application' => 1,
		'blob'        => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['managed_blobs']} WHERE object_ref_fingerprint = %s AND lifecycle_state = %s", $app_fingerprint, 'available' ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
		'binding'     => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['catalogue_asset_bindings']} WHERE item_version_id = %d AND state = %s", $version_id, 'active' ) ), // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
		'state'       => (string) $row['lifecycle_state'],
		'revision'    => (int) $row['revision'],
	);
}

/**
 * Execute one negative command through the real durable store, supervisor,
 * fixed packaged child, and terminal transition.
 *
 * @param array<string,mixed> $runtime
 * @param array<string,mixed> $seeded
 * @param array<string,mixed>|null $successful_baseline
 * @param array<string,mixed>|null $successful_seeded
 */
function free_library_managed_copy_job_rehearsal_execute_negative( wpdb $wpdb, array $tables, array $runtime, array $seeded, string $label, string $terminal_state, string $child_outcome, string $child_category, int $baseline_private_files, ?array $successful_baseline = null, ?array $successful_seeded = null ): void {
	$source = '/fixtures/producer-source/' . $seeded['locator'];
	$before_source_hash = hash_file( 'sha256', $source );
	$before_source_identity = free_library_managed_copy_job_rehearsal_source_stat_identity( @lstat( $source ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Fixture-only source proof.
	$enqueued = $runtime['store']->enqueue( free_library_managed_copy_job_rehearsal_command( $seeded ) );
	free_library_managed_copy_job_rehearsal_require( 'ok' === ( $enqueued['state'] ?? null ) && is_array( $enqueued['job_envelope'] ?? null ), "{$label} job could not be enqueued." );
	$claim = $runtime['store']->claim(
		array(
			'schema_version'     => 1,
			'worker_fingerprint' => hash( 'sha256', 'managed-copy-job-' . $label ),
			'kinds'              => array( 'blob_import' ),
			'limit'              => 1,
			'lease_seconds'      => 30,
		)
	);
	free_library_managed_copy_job_rehearsal_require( 'ok' === ( $claim['state'] ?? null ) && 'accepted' === ( $claim['reason_code'] ?? null ) && 1 === count( $claim['jobs'] ?? array() ), "{$label} job claim was not exact." );
	$claimed = $claim['jobs'][0];
	$executed = $runtime['executor']->execute( $claimed );
	$supervision = $runtime['runner']->last_result;
	free_library_managed_copy_job_rehearsal_require( 'ok' === ( $executed['state'] ?? null ) && 'accepted' === ( $executed['reason_code'] ?? null ), "{$label} executor did not return its finite transition." );
	$child_result = is_array( $supervision['handler_result'] ?? null ) ? $supervision['handler_result'] : array();
	$actual_category = 'none';
	foreach ( array( 'authority_not_ready', 'authority_not_found', 'authority_forbidden', 'authority_conflict', 'managed_copy_not_ready', 'managed_copy_transient_failure', 'managed_copy_conflict', 'managed_copy_unavailable', 'managed_copy_recovery_required' ) as $candidate_category ) {
		if ( hash_equals( hash( 'sha256', Free_Library_Managed_Copy_Job_Contract::ERROR_FINGERPRINT_DOMAIN . '|' . $candidate_category ), (string) ( $child_result['error_fingerprint'] ?? '' ) ) ) {
			$actual_category = $candidate_category;
			break;
		}
	}
	free_library_managed_copy_job_rehearsal_require( 'ok' === ( $supervision['state'] ?? null ) && 'accepted' === ( $supervision['reason_code'] ?? null ) && $child_outcome === ( $child_result['outcome'] ?? null ) && $child_category === $actual_category, "{$label} child result was not the expected finite refusal ({$actual_category})." );
	$terminal = $runtime['store']->inspect( array( 'schema_version' => 1, 'job_id' => $enqueued['job_envelope']['job_id'], 'expected_revision' => 3 ) );
	$envelope = $terminal['job_envelope'] ?? array();
	free_library_managed_copy_job_rehearsal_require( 'ok' === ( $terminal['state'] ?? null ) && $terminal_state === ( $envelope['state'] ?? null ) && null === ( $envelope['result'] ?? null ) && null === ( $envelope['checkpoint'] ?? null ) && 0 === ( $envelope['checkpoint_revision'] ?? null ), "{$label} durable job retained an unsafe success/checkpoint." );
	free_library_managed_copy_job_rehearsal_assert_redacted( $envelope, $claimed['lease_token'] );
	$counts = free_library_managed_copy_job_rehearsal_counts( $wpdb, $tables, $seeded['application_ref'], $seeded['version_id'] );
	free_library_managed_copy_job_rehearsal_require( 'prepared' === $counts['state'] && 1 === $counts['revision'] && 0 === $counts['blob'] && 0 === $counts['binding'], "{$label} created managed-copy application/blob/binding state." );
	free_library_managed_copy_job_rehearsal_require( $baseline_private_files === free_library_managed_copy_job_rehearsal_private_file_count(), "{$label} created a private blob." );
	$after_source_hash = hash_file( 'sha256', $source );
	$after_source_identity = free_library_managed_copy_job_rehearsal_source_stat_identity( @lstat( $source ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Fixture-only source proof.
	free_library_managed_copy_job_rehearsal_require( $after_source_hash === $before_source_hash && $after_source_identity === $before_source_identity, "{$label} changed the authoritative source." );
	if ( null !== $successful_baseline ) {
		free_library_managed_copy_job_rehearsal_require( is_array( $successful_seeded ), "{$label} was not given a successful baseline identity." );
		free_library_managed_copy_job_rehearsal_require_success_baseline( $wpdb, $tables, $successful_seeded, $successful_baseline, $label );
	}
}

function free_library_managed_copy_job_rehearsal_command( array $seeded ): array {
	$payload = array(
		'schema_version'                => 2,
		'application_ref'               => $seeded['application_ref'],
		'expected_application_revision' => 1,
		'application_actor_id'          => $seeded['actor'],
	);
	$material = array(
		'kind'                           => 'blob_import',
		'payload_schema_version'         => 2,
		'max_attempts'                   => 3,
		'source_id'                      => $seeded['source_uuid'],
		'source_configuration_generation' => 1,
		'payload'                        => $payload,
	);
	$encoded = Free_Library_Source_Canonical_JSON::encode( $material );
	free_library_managed_copy_job_rehearsal_require( 'accepted' === ( $encoded['state'] ?? null ) && is_string( $encoded['fingerprint'] ?? null ), 'Managed-copy job identity was not canonical.' );
	return array(
		'schema_version'                 => 1,
		'kind'                           => 'blob_import',
		'payload_schema_version'         => 2,
		'max_attempts'                   => 3,
		'idempotency_fingerprint'        => $encoded['fingerprint'],
		'source_id'                      => $seeded['source_uuid'],
		'source_configuration_generation' => 1,
		'payload'                        => $payload,
	);
}

/** Fixture-only observer for the runner's already-redacted finite result. */
final class Free_Library_Managed_Copy_Job_Rehearsal_Recording_Runner {
	/** @var Free_Library_Supervised_Php_Child_Runner */
	private $runner;
	/** @var array<string,mixed>|null */
	public $last_result = null;

	public function __construct( Free_Library_Supervised_Php_Child_Runner $runner ) {
		$this->runner = $runner;
	}

	/** @param array<string,mixed> $job_envelope */
	public function run( array $job_envelope ): array {
		$this->last_result = $this->runner->run( $job_envelope );
		return $this->last_result;
	}
}

/**
 * Fixture-only seam that stops the exact process returned by real proc_open().
 * The production runner still owns the deadline, TERM/KILL, and reap.
 */
final class Free_Library_Managed_Copy_Job_Rehearsal_Stop_Observer {
	const STOP_SIGNAL = 19;

	/** @var int|null */
	public $pid = null;
	/** @var bool */
	public $stopped = false;

	/**
	 * @param array<int,string> $command
	 * @param array<int,array<int,string>> $descriptors
	 * @param array<int,mixed> $pipes
	 * @param array<string,string> $environment
	 * @param array<string,mixed> $options
	 * @return resource|false
	 */
	public function proc_open( array $command, array $descriptors, array &$pipes, string $cwd, array $environment, array $options ) {
		$process = proc_open( $command, $descriptors, $pipes, $cwd, $environment, $options );
		if ( ! is_resource( $process ) ) {
			return false;
		}
		$status = proc_get_status( $process );
		$pid = is_array( $status ) && is_int( $status['pid'] ?? null ) ? $status['pid'] : 0;
		if ( $pid > 0 && @proc_terminate( $process, self::STOP_SIGNAL ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Deterministic fixture-only suspension.
			$this->pid = $pid;
			$this->stopped = true;
		}
		return $process;
	}
}

/** @return array<string,mixed> */
function free_library_managed_copy_job_rehearsal_runtime( wpdb $wpdb, ?Free_Library_Managed_Copy_Job_Rehearsal_Stop_Observer $stop_observer = null ): array {
	$ceilings = null !== $stop_observer ? array( 'max_wall_time_ms' => 250, 'grace_time_ms' => 100 ) : array();
	$native = null !== $stop_observer ? array( 'proc_open' => array( $stop_observer, 'proc_open' ) ) : array();
	$runner = new Free_Library_Managed_Copy_Job_Rehearsal_Recording_Runner(
		new Free_Library_Supervised_Php_Child_Runner(
			'/usr/local/bin/php',
			'/var/www/html/wp-content/plugins/free-library/bin/managed-copy-job-child.php',
			'/var/www/html',
			$ceilings,
			$native
		)
	);
	$handler = new Free_Library_Managed_Copy_Supervised_Job_Handler( $runner );
	$handlers = new Free_Library_Durable_Job_Handler_Registry( array( $handler ) );
	$store = new Free_Library_Durable_Job_Database_Store(
		$wpdb,
		$wpdb->prefix,
		$handlers,
		array( 'Free_Library_Source_Boundary_Migration', 'verify' )
	);
	return array(
		'runner' => $runner,
		'handler' => $handler,
		'handlers' => $handlers,
		'store' => $store,
		'executor' => new Free_Library_Durable_Job_Executor( $store, $handlers ),
	);
}

/** @param array<string,mixed> $surface */
function free_library_managed_copy_job_rehearsal_assert_redacted( array $surface, string $lease_token ): void {
	$serialized = serialize( $surface );
	foreach ( array( '/fixtures', '/var/lib', '/var/www', 'mount_alias', 'managed_copy', 'store_id', 'store_ref', 'protocol', 'stdout', 'stderr', 'pid', 'SQL', 'exception', 'source_locator', 'blob_uuid' ) as $forbidden ) {
		free_library_managed_copy_job_rehearsal_require( false === strpos( $serialized, $forbidden ), 'Durable job surface leaked a forbidden value.' );
	}
	free_library_managed_copy_job_rehearsal_require( false === strpos( $serialized, $lease_token ), 'Durable job surface leaked the transient lease token.' );
}

/** @return int */
function free_library_managed_copy_job_rehearsal_private_file_count(): int {
	$count = 0;
	$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( '/var/lib/free-library-producer', FilesystemIterator::SKIP_DOTS ) );
	foreach ( $iterator as $entry ) {
		if ( $entry->isFile() ) {
			++$count;
		}
	}
	return $count;
}

/**
 * Capture the complete private-store tree without retaining an absolute path.
 * The identity/metadata fields deliberately omit atime and ctime: atime may
 * change under relatime while ctime is a mutation timestamp, whereas the
 * reviewed dev/ino/mode/uid/gid/nlink/size/mtime tuple plus file bytes detects
 * replacement or content mutation for this rehearsal.
 *
 * @return array<int,array<string,mixed>>
 */
function free_library_managed_copy_job_rehearsal_private_tree_snapshot(): array {
	$root = '/var/lib/free-library-producer';
	$entries = array();
	$capture = static function ( string $path ) use ( $root, &$entries ): void {
		$relative = $path === $root ? '.' : substr( $path, strlen( $root ) + 1 );
		free_library_managed_copy_job_rehearsal_require( is_string( $relative ) && '' !== $relative, 'Private-store snapshot produced an invalid relative name.' );
		$stat = @lstat( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Finite fixture snapshot of disposable state.
		free_library_managed_copy_job_rehearsal_require( is_array( $stat ), 'Private-store snapshot could not lstat an entry.' );
		foreach ( array( 'dev', 'ino', 'mode', 'uid', 'gid', 'nlink', 'size', 'mtime' ) as $field ) {
			free_library_managed_copy_job_rehearsal_require( isset( $stat[ $field ] ) && is_int( $stat[ $field ] ), 'Private-store snapshot received malformed lstat metadata.' );
		}
		$mode = $stat['mode'] & 0170000;
		$kind = 0040000 === $mode ? 'directory' : ( 0100000 === $mode ? 'file' : ( 0120000 === $mode ? 'symlink' : 'other' ) );
		$record = array(
			'relative_name' => $relative,
			'kind'          => $kind,
			'dev'           => $stat['dev'],
			'ino'           => $stat['ino'],
			'mode'          => $stat['mode'],
			'uid'           => $stat['uid'],
			'gid'           => $stat['gid'],
			'nlink'         => $stat['nlink'],
			'size'          => $stat['size'],
			'mtime'         => $stat['mtime'],
		);
		if ( 'file' === $kind ) {
			$digest = hash_file( 'sha256', $path );
			free_library_managed_copy_job_rehearsal_require( is_string( $digest ) && preg_match( '/^[a-f0-9]{64}$/D', $digest ), 'Private-store snapshot could not hash a regular file.' );
			$record['sha256'] = $digest;
		}
		$entries[] = $record;
	};
	try {
		$capture( $root );
		$iterator = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
		foreach ( $iterator as $entry ) {
			$capture( $entry->getPathname() );
		}
	} catch ( Throwable $exception ) {
		throw new RuntimeException( 'Private-store snapshot failed.', 0, $exception );
	}
	usort(
		$entries,
		static function ( array $left, array $right ): int {
			return strcmp( $left['relative_name'], $right['relative_name'] );
		}
	);
	return $entries;
}

/**
 * Capture stable semantic fields for the successful application and its one
 * managed blob/binding. All schema fields are retained; only DB numeric
 * strings are normalized to integers for exact cross-engine comparison.
 *
 * @return array<string,mixed>
 */
function free_library_managed_copy_job_rehearsal_success_baseline( wpdb $wpdb, array $tables, array $seeded ): array {
	$application_uuid = Free_Library_Source_Import_Application_Journal_Contract::uuid_from_ref( $seeded['application_ref'] );
	$application_keys = array( 'id', 'application_uuid', 'application_fingerprint', 'review_id', 'review_entry_id', 'target_item_id', 'target_item_version_id', 'actor_id', 'strategy', 'blob_store_alias', 'store_kind', 'store_identity_fingerprint', 'lifecycle_state', 'revision', 'managed_blob_uuid', 'binding_uuid', 'recovery_state', 'reason_code', 'created_at', 'updated_at', 'prepared_at', 'blob_ready_at', 'applied_at' );
	$application = $wpdb->get_row( $wpdb->prepare( "SELECT id, application_uuid, application_fingerprint, review_id, review_entry_id, target_item_id, target_item_version_id, actor_id, strategy, blob_store_alias, store_kind, store_identity_fingerprint, lifecycle_state, revision, managed_blob_uuid, binding_uuid, recovery_state, reason_code, created_at, updated_at, prepared_at, blob_ready_at, applied_at FROM {$tables['source_import_applications']} WHERE application_uuid = %s LIMIT 1", $application_uuid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	free_library_managed_copy_job_rehearsal_require( is_array( $application ) && $application_keys === array_keys( $application ), 'Successful application baseline row was incomplete.' );
	foreach ( array( 'id', 'review_id', 'review_entry_id', 'target_item_id', 'target_item_version_id', 'actor_id', 'revision' ) as $integer_key ) {
		$application[ $integer_key ] = (int) $application[ $integer_key ];
	}
	free_library_managed_copy_job_rehearsal_require( is_string( $application['managed_blob_uuid'] ) && is_string( $application['binding_uuid'] ), 'Successful application baseline references were incomplete.' );

	$blob_keys = array( 'id', 'blob_uuid', 'store_kind', 'store_ref', 'store_ref_fingerprint', 'object_ref', 'object_ref_fingerprint', 'integrity_algorithm', 'integrity_fingerprint', 'size_bytes', 'media_type', 'lifecycle_state', 'revision', 'created_by', 'updated_by', 'created_at', 'updated_at' );
	$blob = $wpdb->get_row( $wpdb->prepare( "SELECT id, blob_uuid, store_kind, store_ref, store_ref_fingerprint, object_ref, object_ref_fingerprint, integrity_algorithm, integrity_fingerprint, size_bytes, media_type, lifecycle_state, revision, created_by, updated_by, created_at, updated_at FROM {$tables['managed_blobs']} WHERE blob_uuid = %s LIMIT 1", $application['managed_blob_uuid'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	free_library_managed_copy_job_rehearsal_require( is_array( $blob ) && $blob_keys === array_keys( $blob ), 'Successful managed-blob baseline row was incomplete.' );
	foreach ( array( 'id', 'size_bytes', 'revision', 'created_by', 'updated_by' ) as $integer_key ) {
		if ( null !== $blob[ $integer_key ] ) {
			$blob[ $integer_key ] = (int) $blob[ $integer_key ];
		}
	}

	$binding_keys = array( 'id', 'binding_uuid', 'item_id', 'item_version_id', 'asset_kind', 'source_object_uuid', 'managed_blob_uuid', 'source_configuration_generation', 'binding_revision', 'binding_fingerprint', 'state', 'created_by', 'updated_by', 'created_at', 'updated_at' );
	$binding = $wpdb->get_row( $wpdb->prepare( "SELECT id, binding_uuid, item_id, item_version_id, asset_kind, source_object_uuid, managed_blob_uuid, source_configuration_generation, binding_revision, binding_fingerprint, state, created_by, updated_by, created_at, updated_at FROM {$tables['catalogue_asset_bindings']} WHERE binding_uuid = %s LIMIT 1", $application['binding_uuid'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	free_library_managed_copy_job_rehearsal_require( is_array( $binding ) && $binding_keys === array_keys( $binding ), 'Successful binding baseline row was incomplete.' );
	foreach ( array( 'id', 'item_id', 'item_version_id', 'source_configuration_generation', 'binding_revision', 'created_by', 'updated_by' ) as $integer_key ) {
		if ( null !== $binding[ $integer_key ] ) {
			$binding[ $integer_key ] = (int) $binding[ $integer_key];
		}
	}

	return array(
		'private_tree' => free_library_managed_copy_job_rehearsal_private_tree_snapshot(),
		'application'  => $application,
		'blob'         => $blob,
		'binding'      => $binding,
	);
}

function free_library_managed_copy_job_rehearsal_require_success_baseline( wpdb $wpdb, array $tables, array $seeded, array $baseline, string $label ): void {
	free_library_managed_copy_job_rehearsal_require( $baseline === free_library_managed_copy_job_rehearsal_success_baseline( $wpdb, $tables, $seeded ), "{$label} changed the successful application/blob/binding or private-store baseline." );
}

function free_library_managed_copy_job_rehearsal_assert_reaped( int $pid ): void {
	for ( $attempt = 0; $attempt < 200; ++$attempt ) {
		if ( ! file_exists( '/proc/' . $pid ) ) {
			return;
		}
		usleep( 10000 );
	}
	free_library_managed_copy_job_rehearsal_require( ! file_exists( '/proc/' . $pid ), 'Timed-out direct child was not reaped.' );
}

/**
 * Run one isolated configuration-negative scenario through the actual fixed
 * child entrypoint. The scenario is selected only by the fixture invocation;
 * it never supplies configuration to the production child.
 */
function free_library_managed_copy_job_rehearsal_configuration_negative( string $scenario ): void {
	global $wpdb;
	$tables = Free_Library_Source_Boundary_Storage::table_names();
	free_library_managed_copy_job_rehearsal_require( is_array( $tables ) && 28 === count( $tables ), 'Managed-copy configuration scenario requires all twenty-eight source-schema tables.' );
	$schema = Free_Library_Source_Boundary_Migration::verify();
	free_library_managed_copy_job_rehearsal_require( is_array( $schema ) && true === ( $schema['verified'] ?? false ) && 12 === (int) ( $schema['schema_version'] ?? 0 ) && 'ready' === ( $schema['schema_state'] ?? null ), 'Managed-copy configuration scenario requires exact ready schema-v12 evidence.' );
	free_library_managed_copy_job_rehearsal_require( 33 === (int) posix_geteuid() && 33 === (int) posix_getegid(), 'Managed-copy configuration scenario is not running as UID/GID 33.' );
	$private = @lstat( '/var/lib/free-library-producer' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Finite fixture assertion.
	free_library_managed_copy_job_rehearsal_require( is_array( $private ) && 33 === (int) ( $private['uid'] ?? -1 ) && 0700 === ( (int) ( $private['mode'] ?? 0 ) & 0777 ), 'Managed-copy configuration scenario private root is unsafe.' );
	free_library_managed_copy_job_rehearsal_require( ! is_writable( '/fixtures/producer-source' ) && ! is_writable( '/var/www/html' ), 'Managed-copy configuration scenario mounts are writable.' );
	if ( 'missing' === $scenario ) {
		free_library_managed_copy_job_rehearsal_require( ! defined( 'FREE_LIBRARY_MANAGED_COPY_CHILD_CONFIGURATION' ), 'Missing child-configuration scenario loaded a server configuration unexpectedly.' );
	} else {
		$loaded_configuration = defined( 'FREE_LIBRARY_MANAGED_COPY_CHILD_CONFIGURATION' ) ? constant( 'FREE_LIBRARY_MANAGED_COPY_CHILD_CONFIGURATION' ) : null;
		free_library_managed_copy_job_rehearsal_require(
			defined( 'FREE_LIBRARY_MANAGED_COPY_CHILD_CONFIGURATION' )
			&& is_array( $loaded_configuration )
			&& array( 'schema_version', 'mount_roots', 'blob_stores', 'unexpected' ) === array_keys( $loaded_configuration )
			&& array_key_exists( 'unexpected', $loaded_configuration )
			&& true === ( $loaded_configuration['unexpected'] ?? null ),
			'Malformed child-configuration scenario did not load the exact unexpected-key server configuration.'
		);
	}

	$specs = array(
		'missing'   => array( 'suffix' => 'missing-child', 'source_uuid' => '99999999-9999-4999-8999-999999999991', 'object_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa1', 'scan_ref' => 'scan_v1_99999999-9999-4999-8999-999999999991', 'locator' => 'library/absent.pdf' ),
		'malformed' => array( 'suffix' => 'malformed-child', 'source_uuid' => '99999999-9999-4999-8999-999999999992', 'object_uuid' => 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaa2', 'scan_ref' => 'scan_v1_99999999-9999-4999-8999-999999999992', 'locator' => 'library/malformed.pdf' ),
	);
	free_library_managed_copy_job_rehearsal_require( isset( $specs[ $scenario ] ), 'Unknown managed-copy configuration scenario.' );
	$verifier = array( 'Free_Library_Source_Boundary_Migration', 'verify' );
	$analysis_store = new Free_Library_Source_Scan_Analysis_Store( $wpdb, $wpdb->prefix, $verifier );
	$review_journal = new Free_Library_Source_Import_Review_Journal( $wpdb, $wpdb->prefix, $verifier );
	$blob_store = new Free_Library_Local_Private_Blob_Store( $wpdb, $wpdb->prefix, $verifier, 'managed_copy', 'Disposable managed-copy job store', '/var/lib/free-library-producer', array( '/var/www/html' ), 1048576 );
	$blob_registry = new Free_Library_Blob_Store_Registry( array( 'managed_copy' => $blob_store ) );
	$application_journal = new Free_Library_Source_Import_Application_Journal( $wpdb, $wpdb->prefix, $verifier, $review_journal, $blob_registry, array( 'Free_Library_Policy_Service', 'decide_catalogue_import_apply' ) );
	$seeded = free_library_managed_copy_job_rehearsal_seed_case( $wpdb, $tables, $analysis_store, $review_journal, $application_journal, $specs[ $scenario ] );
	$runtime = free_library_managed_copy_job_rehearsal_runtime( $wpdb );
	free_library_managed_copy_job_rehearsal_execute_negative( $wpdb, $tables, $runtime, $seeded, $scenario . '-child-configuration', 'retry_wait', 'retry', 'authority_not_ready', 0 );
	printf( "managed-copy-job-%s-child-configuration: ok\n", $scenario );
}

function rehearse_managed_copy_job_real_database(): void {
	global $wpdb;
	$tables = Free_Library_Source_Boundary_Storage::table_names();
	free_library_managed_copy_job_rehearsal_require( is_array( $tables ) && 28 === count( $tables ), 'Managed-copy job rehearsal requires all twenty-eight source-schema tables.' );
	$schema = Free_Library_Source_Boundary_Migration::verify();
	free_library_managed_copy_job_rehearsal_require( is_array( $schema ) && true === ( $schema['verified'] ?? false ) && 12 === (int) ( $schema['schema_version'] ?? 0 ) && 'ready' === ( $schema['schema_state'] ?? null ), 'Managed-copy job rehearsal requires exact ready schema-v12 evidence.' );
	free_library_managed_copy_job_rehearsal_require( 33 === (int) posix_geteuid() && 33 === (int) posix_getegid(), 'Managed-copy fixture is not running as UID/GID 33.' );
	$private = @lstat( '/var/lib/free-library-producer' ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Finite fixture assertion.
	free_library_managed_copy_job_rehearsal_require( is_array( $private ) && 33 === (int) ( $private['uid'] ?? -1 ) && 0700 === ( (int) ( $private['mode'] ?? 0 ) & 0777 ), 'Managed-copy private root owner or mode is unsafe.' );
	$source = '/fixtures/producer-source/library/primary.pdf';
	$before_source_hash = hash_file( 'sha256', $source );
	$before_source_stat = @lstat( $source ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Finite fixture assertion.
	$before_source_identity = free_library_managed_copy_job_rehearsal_source_stat_identity( $before_source_stat );
	free_library_managed_copy_job_rehearsal_require( is_string( $before_source_hash ) && ! is_writable( '/fixtures/producer-source' ), 'Authoritative source is missing or writable.' );
	$policy_user = get_user_by( 'login', 'fl_job_policy_denial' );
	if ( false === $policy_user ) {
		$policy_user = wp_insert_user(
			array(
				'user_login' => 'fl_job_policy_denial',
				'user_pass'  => 'managed-copy-job-policy-denial',
				'user_email' => 'managed-copy-job-policy-denial@example.invalid',
				'role'       => 'subscriber',
			)
		);
	}
	$policy_actor = is_object( $policy_user ) && isset( $policy_user->ID ) ? (int) $policy_user->ID : ( is_int( $policy_user ) ? $policy_user : 0 );
	free_library_managed_copy_job_rehearsal_require( $policy_actor > 1 && ! user_can( $policy_actor, 'edit_others_posts' ) && ! user_can( $policy_actor, 'manage_options' ), 'Policy-denial actor was not a positive non-editor WordPress user.' );

	$verifier = array( 'Free_Library_Source_Boundary_Migration', 'verify' );
	$analysis_store = new Free_Library_Source_Scan_Analysis_Store( $wpdb, $wpdb->prefix, $verifier );
	$review_journal = new Free_Library_Source_Import_Review_Journal( $wpdb, $wpdb->prefix, $verifier );
	$blob_store = new Free_Library_Local_Private_Blob_Store( $wpdb, $wpdb->prefix, $verifier, 'managed_copy', 'Disposable managed-copy job store', '/var/lib/free-library-producer', array( '/var/www/html' ), 1048576 );
	free_library_managed_copy_job_rehearsal_require( 'ready' === ( $blob_store->readiness()['state'] ?? null ), 'Managed-copy private store did not report ready.' );
	$blob_registry = new Free_Library_Blob_Store_Registry( array( 'managed_copy' => $blob_store ) );
	$application_journal = new Free_Library_Source_Import_Application_Journal( $wpdb, $wpdb->prefix, $verifier, $review_journal, $blob_registry, array( 'Free_Library_Policy_Service', 'decide_catalogue_import_apply' ) );

	$cases = array(
		'primary' => array( 'suffix' => 'primary', 'source_uuid' => '11111111-1111-4111-8111-111111111111', 'object_uuid' => '22222222-2222-4222-8222-222222222222', 'scan_ref' => 'scan_v1_11111111-1111-4111-8111-111111111111', 'locator' => 'library/primary.pdf' ),
		'timeout' => array( 'suffix' => 'timeout', 'source_uuid' => '33333333-3333-4333-8333-333333333333', 'object_uuid' => '44444444-4444-4444-8444-444444444444', 'scan_ref' => 'scan_v1_33333333-3333-4333-8333-333333333333', 'locator' => 'library/timeout.pdf' ),
		'source_drift' => array( 'suffix' => 'source-drift', 'source_uuid' => '55555555-5555-4555-8555-555555555555', 'object_uuid' => '66666666-6666-4666-8666-666666666666', 'scan_ref' => 'scan_v1_55555555-5555-4555-8555-555555555555', 'locator' => 'library/drift.pdf' ),
		'policy_denial' => array( 'suffix' => 'policy-denial', 'source_uuid' => '77777777-7777-4777-8777-777777777777', 'object_uuid' => '88888888-8888-4888-8888-888888888888', 'scan_ref' => 'scan_v1_77777777-7777-4777-8777-777777777777', 'locator' => 'library/policy.pdf', 'actor' => $policy_actor, 'target_author' => $policy_actor, 'target_status' => 'draft' ),
	);
	$seeded = array();
	foreach ( $cases as $key => $spec ) {
		$seeded[ $key ] = free_library_managed_copy_job_rehearsal_seed_case( $wpdb, $tables, $analysis_store, $review_journal, $application_journal, $spec );
	}
	$prepared = $application_journal->inspect( array( 'schema_version' => 1, 'application_ref' => $seeded['primary']['application_ref'] ), 1 );
	free_library_managed_copy_job_rehearsal_require( 'ok' === ( $prepared['state'] ?? null ) && 1 === ( $prepared['application']['revision'] ?? null ), 'Prepared application was not inspectable.' );

	$runtime = free_library_managed_copy_job_rehearsal_runtime( $wpdb );
	$command = free_library_managed_copy_job_rehearsal_command( $seeded['primary'] );
	$enqueued = $runtime['store']->enqueue( $command );
	free_library_managed_copy_job_rehearsal_require( 'ok' === ( $enqueued['state'] ?? null ) && is_array( $enqueued['job_envelope'] ?? null ), 'Managed-copy job could not be enqueued.' );
	$replay_enqueued = $runtime['store']->enqueue( $command );
	free_library_managed_copy_job_rehearsal_require( $replay_enqueued === $enqueued, 'Exact job replay did not return the existing job.' );
	$claim = $runtime['store']->claim(
		array(
			'schema_version'      => 1,
			'worker_fingerprint'  => hash( 'sha256', 'managed-copy-job-rehearsal-worker' ),
			'kinds'               => array( 'blob_import' ),
			'limit'               => 1,
			'lease_seconds'       => 30,
		)
	);
	free_library_managed_copy_job_rehearsal_require( 'ok' === ( $claim['state'] ?? null ) && 'accepted' === ( $claim['reason_code'] ?? null ) && 1 === count( $claim['jobs'] ?? array() ), 'Managed-copy job claim was not exact.' );
	$claimed = $claim['jobs'][0];
	$executed = $runtime['executor']->execute( $claimed );
	$supervision = $runtime['runner']->last_result;
	$executed_state = is_array( $executed ) && in_array( $executed['state'] ?? null, array( 'ok', 'failed', 'conflict', 'unavailable' ), true ) ? $executed['state'] : 'invalid';
	$executed_reason = is_array( $executed ) && in_array( $executed['reason_code'] ?? null, array( 'accepted', 'invalid_request', 'conflict', 'transient_failure', 'permanent_failure' ), true ) ? $executed['reason_code'] : 'invalid';
	$supervision_state = is_array( $supervision ) && in_array( $supervision['state'] ?? null, array( 'ok', 'failed', 'unavailable' ), true ) ? $supervision['state'] : 'invalid';
	$supervision_reason = is_array( $supervision ) && in_array( $supervision['reason_code'] ?? null, Free_Library_Managed_Copy_Job_Contract::SUPERVISION_REASONS, true ) ? $supervision['reason_code'] : 'invalid';
	$child_result = is_array( $supervision['handler_result'] ?? null ) ? $supervision['handler_result'] : array();
	$child_outcome = in_array( $child_result['outcome'] ?? null, array( 'complete', 'retry', 'fail', 'quarantine', 'cancelled' ), true ) ? $child_result['outcome'] : 'invalid';
	$child_category = 'none';
	foreach ( array( 'authority_not_ready', 'authority_transient_failure', 'authority_conflict', 'managed_copy_not_ready', 'managed_copy_transient_failure', 'managed_copy_conflict', 'managed_copy_unavailable', 'managed_copy_recovery_required' ) as $candidate_category ) {
		if ( hash_equals( hash( 'sha256', Free_Library_Managed_Copy_Job_Contract::ERROR_FINGERPRINT_DOMAIN . '|' . $candidate_category ), (string) ( $child_result['error_fingerprint'] ?? '' ) ) ) {
			$child_category = $candidate_category;
			break;
		}
	}
	free_library_managed_copy_job_rehearsal_require( 'ok' === $executed_state && 'accepted' === $executed_reason, "Managed-copy executor did not complete ({$executed_state}/{$executed_reason}; supervision={$supervision_state}/{$supervision_reason}; child={$child_outcome}/{$child_category})." );
	$terminal = $runtime['store']->inspect( array( 'schema_version' => 1, 'job_id' => $enqueued['job_envelope']['job_id'], 'expected_revision' => 3 ) );
	$terminal_envelope = $terminal['job_envelope'] ?? array();
	free_library_managed_copy_job_rehearsal_require( 'ok' === ( $terminal['state'] ?? null ), 'Happy-path terminal job was not inspectable at revision three.' );
	$terminal_state  = in_array( $terminal_envelope['state'] ?? null, array( 'succeeded', 'retry_wait', 'failed', 'quarantined', 'cancelled' ), true ) ? $terminal_envelope['state'] : 'invalid';
	$terminal_reason = in_array( $terminal_envelope['reason_code'] ?? null, array( 'accepted', 'transient_failure', 'permanent_failure', 'quarantined', 'cancelled' ), true ) ? $terminal_envelope['reason_code'] : 'invalid';
	free_library_managed_copy_job_rehearsal_require( 'succeeded' === $terminal_state && 'accepted' === $terminal_reason && 'ok' === $supervision_state && 'accepted' === $supervision_reason && 'complete' === $child_outcome, "Happy-path terminal job did not succeed ({$terminal_state}/{$terminal_reason}; supervision={$supervision_state}/{$supervision_reason}; child={$child_outcome}/{$child_category})." );
	free_library_managed_copy_job_rehearsal_require( null === ( $terminal_envelope['checkpoint'] ?? null ) && 0 === ( $terminal_envelope['checkpoint_revision'] ?? null ), 'Happy-path terminal job retained a cursor checkpoint.' );
	$terminal_result = $terminal_envelope['result'] ?? null;
	free_library_managed_copy_job_rehearsal_require( is_array( $terminal_result ) && array( 'schema_version', 'reason_code', 'counts', 'completed_at' ) === array_keys( $terminal_result ), 'Happy-path terminal result did not retain the exact durable counts-only shape.' );
	free_library_managed_copy_job_rehearsal_require( 1 === ( $terminal_result['schema_version'] ?? null ) && 'accepted' === ( $terminal_result['reason_code'] ?? null ) && array( 'completed_units' => 1, 'total_units' => 1 ) === ( $terminal_result['counts'] ?? null ) && is_string( $terminal_result['completed_at'] ?? null ), 'Happy-path terminal result did not retain the exact completion values.' );
	free_library_managed_copy_job_rehearsal_assert_redacted( $terminal_envelope, $claimed['lease_token'] );

	$primary_counts = free_library_managed_copy_job_rehearsal_counts( $wpdb, $tables, $seeded['primary']['application_ref'], $seeded['primary']['version_id'] );
	free_library_managed_copy_job_rehearsal_require( 'applied' === $primary_counts['state'] && 4 === $primary_counts['revision'] && 1 === $primary_counts['blob'] && 1 === $primary_counts['binding'], 'Happy path did not apply one managed blob and binding.' );
	free_library_managed_copy_job_rehearsal_require( 1 === free_library_managed_copy_job_rehearsal_private_file_count(), 'Happy path did not create exactly one private blob file.' );

	$replay_terminal = $runtime['store']->inspect( array( 'schema_version' => 1, 'job_id' => $enqueued['job_envelope']['job_id'], 'expected_revision' => 3 ) );
	$replay_application = $application_journal->inspect( array( 'schema_version' => 1, 'application_ref' => $seeded['primary']['application_ref'] ), 1 );
	$replayed_prepare = $application_journal->prepare( $seeded['primary']['intent'], 1 );
	free_library_managed_copy_job_rehearsal_require( $replay_terminal === $terminal && 'ok' === ( $replay_application['state'] ?? null ) && 'ok' === ( $replayed_prepare['state'] ?? null ) && 4 === ( $replayed_prepare['application']['revision'] ?? null ), 'Terminal/application replay was not exact.' );
	free_library_managed_copy_job_rehearsal_require( $primary_counts === free_library_managed_copy_job_rehearsal_counts( $wpdb, $tables, $seeded['primary']['application_ref'], $seeded['primary']['version_id'] ), 'Replay created duplicate blob or binding state.' );
	free_library_managed_copy_job_rehearsal_require( 1 === free_library_managed_copy_job_rehearsal_private_file_count(), 'Replay created a duplicate physical blob.' );
	$successful_baseline = free_library_managed_copy_job_rehearsal_success_baseline( $wpdb, $tables, $seeded['primary'] );
	$successful_files = array_filter( $successful_baseline['private_tree'] ?? array(), static function ( array $entry ): bool {
		return 'file' === ( $entry['kind'] ?? null );
	} );
	free_library_managed_copy_job_rehearsal_require( 1 === count( $successful_files ), 'Successful private-store baseline did not contain exactly one regular blob tree file.' );

	$drift_payload = Free_Library_Source_Canonical_JSON::encode( array( 'mount_alias' => 'drifted' ) );
	free_library_managed_copy_job_rehearsal_require( 'accepted' === ( $drift_payload['state'] ?? null ), 'Source configuration drift payload was not canonical.' );
	free_library_managed_copy_job_rehearsal_require(
		1 === $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$tables['source_configurations']} SET payload = %s, payload_fingerprint = %s WHERE configuration_ref = %s",
				$drift_payload['payload'],
				$drift_payload['fingerprint'],
				$seeded['source_drift']['configuration_ref']
			)
		),
		'Source configuration drift could not be prepared.'
	);
	free_library_managed_copy_job_rehearsal_execute_negative( $wpdb, $tables, $runtime, $seeded['source_drift'], 'source-drift', 'retry_wait', 'retry', 'authority_not_ready', 1, $successful_baseline, $seeded['primary'] );

	free_library_managed_copy_job_rehearsal_require(
		1 === $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->prefix}free_library_items SET status = %s WHERE id = %d",
				'publish',
				$seeded['policy_denial']['item_id']
			)
		),
		'Policy-denial target drift could not be prepared.'
	);
	free_library_managed_copy_job_rehearsal_execute_negative( $wpdb, $tables, $runtime, $seeded['policy_denial'], 'policy-denial', 'failed', 'fail', 'authority_forbidden', 1, $successful_baseline, $seeded['primary'] );

	$stop_observer = new Free_Library_Managed_Copy_Job_Rehearsal_Stop_Observer();
	$timeout_runtime = free_library_managed_copy_job_rehearsal_runtime( $wpdb, $stop_observer );
	$timeout_command = free_library_managed_copy_job_rehearsal_command( $seeded['timeout'] );
	$timeout_enqueued = $timeout_runtime['store']->enqueue( $timeout_command );
	free_library_managed_copy_job_rehearsal_require( 'ok' === ( $timeout_enqueued['state'] ?? null ) && is_array( $timeout_enqueued['job_envelope'] ?? null ), 'Timeout job could not be enqueued.' );
	$timeout_claim = $timeout_runtime['store']->claim(
		array(
			'schema_version'      => 1,
			'worker_fingerprint'  => hash( 'sha256', 'managed-copy-job-timeout-worker' ),
			'kinds'               => array( 'blob_import' ),
			'limit'               => 1,
			'lease_seconds'       => 30,
		)
	);
	free_library_managed_copy_job_rehearsal_require( 'ok' === ( $timeout_claim['state'] ?? null ) && 'accepted' === ( $timeout_claim['reason_code'] ?? null ) && 1 === count( $timeout_claim['jobs'] ?? array() ), 'Timeout job claim was not exact.' );
	$timeout_executed = $timeout_runtime['executor']->execute( $timeout_claim['jobs'][0] );
	free_library_managed_copy_job_rehearsal_require( true === $stop_observer->stopped && is_int( $stop_observer->pid ) && $stop_observer->pid > 0, 'Timeout observer did not stop one direct child PID.' );
	free_library_managed_copy_job_rehearsal_assert_reaped( $stop_observer->pid );
	free_library_managed_copy_job_rehearsal_require( 'ok' === ( $timeout_executed['state'] ?? null ) && 'accepted' === ( $timeout_executed['reason_code'] ?? null ), 'Timeout executor did not return its retry transition.' );
	$timeout_terminal = $timeout_runtime['store']->inspect( array( 'schema_version' => 1, 'job_id' => $timeout_enqueued['job_envelope']['job_id'], 'expected_revision' => 3 ) );
	$timeout_envelope = $timeout_terminal['job_envelope'] ?? array();
	free_library_managed_copy_job_rehearsal_require( 'ok' === ( $timeout_terminal['state'] ?? null ) && 'retry_wait' === ( $timeout_envelope['state'] ?? null ) && 'transient_failure' === ( $timeout_envelope['reason_code'] ?? null ) && 1 === ( $timeout_envelope['attempt'] ?? null ) && null === ( $timeout_envelope['result'] ?? null ) && 0 === ( $timeout_envelope['checkpoint_revision'] ?? null ), 'Timeout job did not enter retry_wait attempt one.' );
	free_library_managed_copy_job_rehearsal_assert_redacted( $timeout_envelope, $timeout_claim['jobs'][0]['lease_token'] );
	$timeout_counts = free_library_managed_copy_job_rehearsal_counts( $wpdb, $tables, $seeded['timeout']['application_ref'], $seeded['timeout']['version_id'] );
	free_library_managed_copy_job_rehearsal_require( in_array( $timeout_counts['state'], array( 'prepared', 'copying' ), true ) && $timeout_counts['revision'] < 4 && 0 === $timeout_counts['binding'], 'Timeout application became applied or bound.' );
	free_library_managed_copy_job_rehearsal_require_success_baseline( $wpdb, $tables, $seeded['primary'], $successful_baseline, 'timeout' );
	$after_source_stat = @lstat( $source ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Fixture-only final identity assertion.
	$after_source_identity = free_library_managed_copy_job_rehearsal_source_stat_identity( $after_source_stat );
	free_library_managed_copy_job_rehearsal_require( hash_file( 'sha256', $source ) === $before_source_hash && $after_source_identity === $before_source_identity, 'Authoritative source changed during managed-copy job rehearsal.' );
	free_library_managed_copy_job_rehearsal_require( 1 === free_library_managed_copy_job_rehearsal_private_file_count(), 'Timeout/replay path changed private physical-file count.' );

	printf( "managed-copy-job-real-durable-executor: ok\n" );
}

$scenario = $argv[1] ?? null;
if ( '--missing-child-configuration' === $scenario ) {
	free_library_managed_copy_job_rehearsal_configuration_negative( 'missing' );
} elseif ( '--malformed-child-configuration' === $scenario ) {
	free_library_managed_copy_job_rehearsal_configuration_negative( 'malformed' );
} elseif ( null === $scenario ) {
	rehearse_managed_copy_job_real_database();
} else {
	throw new RuntimeException( 'Unknown managed-copy rehearsal scenario.' );
}

<?php
/**
 * Packaged database-only rehearsal for P3-06 source-retention journals.
 *
 * This fixture deliberately has no source, private-blob, or provider mount.
 * It seeds disposable database evidence only; the two real journals remain the
 * only product code that appends facts, reviews, quarantine state, or cleanup
 * requests.
 */
declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	/** @noinspection PhpIncludeInspection */
	require_once '/var/www/html/wp-load.php';
}

function fl_retention_rehearsal_require( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

/** @param mixed $value */
function fl_retention_rehearsal_positive( $value ): int {
	$value = is_int( $value ) ? $value : ( is_string( $value ) && ctype_digit( $value ) ? (int) $value : 0 );
	fl_retention_rehearsal_require( $value > 0, 'Fixture expected a positive database identifier.' );
	return $value;
}

/** @param array<string,mixed> $value */
function fl_retention_rehearsal_canonical_fingerprint( array $value ): string {
	$encoded = Free_Library_Source_Canonical_JSON::encode( $value );
	fl_retention_rehearsal_require( 'accepted' === ( $encoded['state'] ?? null ) && is_string( $encoded['fingerprint'] ?? null ), 'Fixture material was not canonical.' );
	return $encoded['fingerprint'];
}

/** A deliberately narrow WPDB port: logging plus one-shot database faults. */
final class Free_Library_Source_Retention_Rehearsal_WPDB {
	/** @var wpdb */
	private $inner;
	/** @var string */
	public $last_error = '';
	/** @var array<int,string> */
	public $sql_log = array();
	/** @var string|null */
	public $fail_read_contains = null;
	/** @var string|null */
	public $fail_write_contains = null;
	/** @var int */
	public $fail_write_remaining = 1;
	/** @var bool */
	public $lie_after_commit_once = false;

	public function __construct( wpdb $inner ) {
		$this->inner = $inner;
	}

	public function prepare( $query, ...$args ) {
		return $this->inner->prepare( $query, ...$args );
	}

	public function suppress_errors( $suppress = true ) {
		return $this->inner->suppress_errors( $suppress );
	}

	public function query( $query ) {
		$this->sql_log[] = (string) $query;
		if ( is_string( $this->fail_write_contains ) && $this->fail_write_remaining > 0 && false !== strpos( (string) $query, $this->fail_write_contains ) ) {
			--$this->fail_write_remaining;
			if ( 0 === $this->fail_write_remaining ) {
				$this->fail_write_contains = null;
			}
			$this->last_error = 'rehearsal_write_fault';
			return false;
		}
		$result = $this->inner->query( $query );
		$this->last_error = (string) $this->inner->last_error;
		if ( $this->lie_after_commit_once && 'COMMIT AND NO CHAIN NO RELEASE' === $query && false !== $result ) {
			$this->lie_after_commit_once = false;
			$this->last_error = 'rehearsal_commit_ambiguity';
			return false;
		}
		return $result;
	}

	public function get_results( $query, $output = ARRAY_A ) {
		$this->sql_log[] = (string) $query;
		if ( is_string( $this->fail_read_contains ) && false !== strpos( (string) $query, $this->fail_read_contains ) ) {
			$this->fail_read_contains = null;
			$this->last_error = 'rehearsal_read_fault';
			return false;
		}
		$result = $this->inner->get_results( $query, $output );
		$this->last_error = (string) $this->inner->last_error;
		return $result;
	}

	public function get_row( $query, $output = ARRAY_A ) {
		$this->sql_log[] = (string) $query;
		if ( is_string( $this->fail_read_contains ) && false !== strpos( (string) $query, $this->fail_read_contains ) ) {
			$this->fail_read_contains = null;
			$this->last_error = 'rehearsal_read_fault';
			return false;
		}
		$result = $this->inner->get_row( $query, $output );
		$this->last_error = (string) $this->inner->last_error;
		return $result;
	}

	public function get_var( $query = null, $x = 0, $y = 0 ) {
		$this->sql_log[] = (string) $query;
		if ( is_string( $this->fail_read_contains ) && false !== strpos( (string) $query, $this->fail_read_contains ) ) {
			$this->fail_read_contains = null;
			$this->last_error = 'rehearsal_read_fault';
			return false;
		}
		$result = $this->inner->get_var( $query, $x, $y );
		$this->last_error = (string) $this->inner->last_error;
		return $result;
	}

	public function reset_log(): void {
		$this->sql_log = array();
	}
}

/** @return array<string,string> */
function fl_retention_rehearsal_tables(): array {
	$tables = Free_Library_Source_Boundary_Storage::table_names();
	fl_retention_rehearsal_require( is_array( $tables ) && 28 === count( $tables ), 'Retention rehearsal requires the exact twenty-eight-table source map.' );
	return $tables;
}

function fl_retention_rehearsal_count( wpdb $wpdb, string $table, string $where = '1=1' ): int {
	return (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table} WHERE {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name and fixed predicate.
}

/** @param array<string,string> $tables */
function fl_retention_rehearsal_snapshot( wpdb $wpdb, array $tables, string $binding_uuid ): array {
	return array(
		'cases' => fl_retention_rehearsal_count( $wpdb, $tables['source_retention_cases'], $wpdb->prepare( 'binding_uuid=%s', $binding_uuid ) ),
		'evidence' => fl_retention_rehearsal_count( $wpdb, $tables['source_retention_evidence'], $wpdb->prepare( 'binding_uuid=%s', $binding_uuid ) ),
		'reviews' => fl_retention_rehearsal_count( $wpdb, $tables['source_retention_reviews'], $wpdb->prepare( 'binding_uuid=%s', $binding_uuid ) ),
	);
}

/** @param array<string,mixed> $result */
function fl_retention_rehearsal_redacted( array $result ): void {
	$encoded = wp_json_encode( $result );
	fl_retention_rehearsal_require( is_string( $encoded ), 'Journal result could not be encoded.' );
	foreach ( array( 'actor_id', 'blob_uuid', 'store_ref', 'object_ref', 'source_object_uuid', 'binding_uuid', 'locator_ref', 'created_at', 'updated_at', 'policy', 'confirmation' ) as $forbidden ) {
		fl_retention_rehearsal_require( false === strpos( $encoded, $forbidden ), 'Journal result leaked a protected field name.' );
	}
}

/** @return array<string,mixed> */
function fl_retention_rehearsal_binding( string $uuid, string $object_uuid, int $revision = 2, string $state = 'active', int $item_version_id = 201 ): array {
	$binding = Free_Library_Catalogue_Asset_Binding_Contract::materialize_binding( array(
		'schema_version' => 1, 'binding_id' => $uuid, 'binding_revision' => $revision,
		'item_id' => 101, 'item_version_id' => $item_version_id, 'asset_kind' => 'source_object',
		'source_object_id' => $object_uuid, 'managed_blob_id' => null,
		'source_configuration_generation' => 1, 'state' => $state,
	) );
	fl_retention_rehearsal_require( is_array( $binding ), 'Fixture binding was not materialized.' );
	return $binding;
}

/** @param array<string,string> $tables @return array<string,mixed> */
function fl_retention_rehearsal_seed_binding( wpdb $wpdb, array $tables, string $suffix, string $state = 'disabled', bool $proof = false ): array {
	$source_uuid = sprintf( 'a0000000-0000-4000-8000-%012d', (int) $suffix );
	$object_uuid = sprintf( 'b0000000-0000-4000-8000-%012d', (int) $suffix );
	$binding_uuid = sprintf( 'c0000000-0000-4000-8000-%012d', (int) $suffix );
	$time = '2026-08-31 12:00:00';
	$config_ref = 'cfg_v1_retention_' . $suffix;
	$payload = Free_Library_Source_Canonical_JSON::encode( array( 'mount_alias' => 'retention_fixture' ) );
	fl_retention_rehearsal_require( 'accepted' === ( $payload['state'] ?? null ), 'Fixture configuration was not canonical.' );
	fl_retention_rehearsal_require( 1 === $wpdb->insert( $tables['source_configurations'], array( 'configuration_ref' => $config_ref, 'source_uuid' => $source_uuid, 'source_type' => 'local_mount', 'configuration_schema_version' => 1, 'configuration_generation' => 1, 'payload' => $payload['payload'], 'payload_fingerprint' => $payload['fingerprint'], 'created_by' => 9, 'created_at' => $time ) ), 'Could not seed source configuration.' );
	fl_retention_rehearsal_require( 1 === $wpdb->insert( $tables['catalogue_sources'], array( 'source_uuid' => $source_uuid, 'source_type' => 'local_mount', 'label' => 'Retention fixture', 'enabled' => 'disabled' === $state ? 0 : 1, 'configuration_ref' => $config_ref, 'credential_ref' => null, 'configuration_generation' => 1, 'readiness_state' => $state, 'readiness_code' => null, 'cursor_ref' => null, 'cursor_fingerprint' => null, 'revision' => 1, 'created_by' => 9, 'updated_by' => 9, 'created_at' => $time, 'updated_at' => $time ) ), 'Could not seed source registration.' );
	$source_id = fl_retention_rehearsal_positive( $wpdb->insert_id );
	$locator = 'retention/' . $suffix . '.pdf';
	$identity = fl_retention_rehearsal_canonical_fingerprint( array( 'identity_kind' => 'source_locator', 'locator_ref' => $locator, 'schema_version' => 1, 'source_id' => $source_uuid ) );
	fl_retention_rehearsal_require( 1 === $wpdb->insert( $tables['source_objects'], array( 'object_uuid' => $object_uuid, 'source_id' => $source_id, 'source_configuration_generation' => 1, 'identity_kind' => 'source_locator', 'identity_fingerprint' => $identity, 'locator_ref' => $locator, 'locator_fingerprint' => hash( 'sha256', $locator ), 'observation_revision' => 1, 'observation_state' => 'available', 'display_name' => basename( $locator ), 'media_type' => 'application/pdf', 'size_bytes' => 41, 'modified_at' => null, 'etag_fingerprint' => str_repeat( 'e', 64 ), 'checksum_algorithm' => null, 'checksum_fingerprint' => null, 'first_observed_at' => $time, 'last_observed_at' => $time, 'created_at' => $time, 'updated_at' => $time ) ), 'Could not seed source object.' );
	$item_version_id = 201 + (int) $suffix;
	$binding = fl_retention_rehearsal_binding( $binding_uuid, $object_uuid, 2, 'active', $item_version_id );
	fl_retention_rehearsal_require( 1 === $wpdb->insert( $tables['catalogue_asset_bindings'], array( 'binding_uuid' => $binding_uuid, 'item_id' => 101, 'item_version_id' => $item_version_id, 'asset_kind' => 'source_object', 'source_object_uuid' => $object_uuid, 'managed_blob_uuid' => null, 'source_configuration_generation' => 1, 'binding_revision' => 2, 'binding_fingerprint' => $binding['binding_fingerprint'], 'state' => 'active', 'created_by' => 9, 'updated_by' => 9, 'created_at' => $time, 'updated_at' => $time ) ), 'Could not seed direct binding.' );
	if ( $proof ) {
		$complete = Free_Library_Direct_Source_Delivery_Proof_Contract::materialize_proof( array( 'proof_contract_version' => 1, 'binding_id' => $binding_uuid, 'binding_revision' => 2, 'binding_fingerprint' => $binding['binding_fingerprint'], 'source_object_id' => $object_uuid, 'source_configuration_generation' => 1, 'source_object_observation_revision' => 1, 'expected_size_bytes' => 42, 'expected_etag_fingerprint' => str_repeat( 'e', 64 ), 'admission_fingerprint' => str_repeat( 'a', 64 ), 'created_by' => 9 ) );
		fl_retention_rehearsal_require( is_array( $complete ), 'Fixture direct proof was not materialized.' );
		fl_retention_rehearsal_require( 1 === $wpdb->insert( $tables['direct_source_delivery_proofs'], array( 'binding_uuid' => $complete['binding_id'], 'proof_contract_version' => $complete['proof_contract_version'], 'binding_revision' => $complete['binding_revision'], 'binding_fingerprint' => $complete['binding_fingerprint'], 'source_object_uuid' => $complete['source_object_id'], 'source_configuration_generation' => $complete['source_configuration_generation'], 'source_object_observation_revision' => $complete['source_object_observation_revision'], 'expected_size_bytes' => $complete['expected_size_bytes'], 'expected_etag_fingerprint' => $complete['expected_etag_fingerprint'], 'admission_fingerprint' => $complete['admission_fingerprint'], 'proof_fingerprint' => $complete['proof_fingerprint'], 'created_by' => 9, 'created_at' => $time ) ), 'Could not seed direct proof.' );
	}
	return array( 'source_uuid' => $source_uuid, 'source_id' => $source_id, 'object_uuid' => $object_uuid, 'binding_uuid' => $binding_uuid, 'binding' => $binding, 'config_ref' => $config_ref );
}

/** @param array<string,mixed> $seed @return array<string,mixed> */
function fl_retention_rehearsal_fact_request( array $seed ): array {
	return array( 'schema_version' => 1, 'binding_ref' => array( 'schema_version' => 1, 'binding_id' => $seed['binding']['binding_id'], 'binding_revision' => $seed['binding']['binding_revision'], 'binding_fingerprint' => $seed['binding']['binding_fingerprint'] ) );
}

/** @return array<string,mixed> */
function fl_retention_rehearsal_policy( int $actor, array $context, bool $allowed ): array {
	$decision = Free_Library_Source_Retention_Quarantine_Contract::expected_policy( $context, $actor, $allowed );
	fl_retention_rehearsal_require( is_array( $decision ), 'Fixture policy could not be materialized.' );
	return $decision;
}

/** @return array<string,mixed> */
function fl_retention_rehearsal_confirmation( int $actor, string $confirmation_ref, array $context, string $policy_fingerprint, string $reason = 'confirmed' ): array {
	$decision = Free_Library_Source_Retention_Quarantine_Contract::expected_confirmation( $context, $actor, $confirmation_ref, $policy_fingerprint, $reason );
	fl_retention_rehearsal_require( is_array( $decision ), 'Fixture confirmation could not be materialized.' );
	return $decision;
}

/** @param array<string,string> $tables */
function fl_retention_rehearsal_seed_blob( wpdb $wpdb, array $tables, string $uuid, string $state = 'available', int $revision = 2 ): void {
	$object_fingerprint = hash( 'sha256', 'retention-cleanup-object-' . $uuid );
	fl_retention_rehearsal_require( 1 === $wpdb->insert( $tables['managed_blobs'], array( 'blob_uuid' => $uuid, 'store_kind' => 'local_private', 'store_ref' => 'retention_private', 'store_ref_fingerprint' => hash( 'sha256', 'retention_private' ), 'object_ref' => 'put-v1-' . $object_fingerprint, 'object_ref_fingerprint' => $object_fingerprint, 'integrity_algorithm' => 'sha256', 'integrity_fingerprint' => hash( 'sha256', 'retention-integrity-' . $uuid ), 'size_bytes' => 42, 'media_type' => 'application/pdf', 'lifecycle_state' => $state, 'revision' => $revision, 'created_by' => null, 'updated_by' => 9, 'created_at' => '2026-08-31 12:00:00', 'updated_at' => '2026-08-31 12:01:00' ) ), 'Could not seed managed blob.' );
}

/** @return array<string,mixed> */
function fl_retention_rehearsal_cleanup_request( string $uuid, int $revision = 2, int $actor = 9 ): array {
	return array( 'schema_version' => 1, 'blob_ref' => array( 'schema_version' => 1, 'blob_id' => $uuid, 'blob_revision' => $revision ), 'actor' => $actor );
}

function fl_retention_rehearsal_run(): void {
	global $wpdb;
	fl_retention_rehearsal_require( 33 === (int) posix_geteuid() && 33 === (int) posix_getegid(), 'Retention fixture must run as UID/GID 33.' );
	$tables = fl_retention_rehearsal_tables();
	$verified = Free_Library_Source_Boundary_Migration::verify();
	fl_retention_rehearsal_require( is_array( $verified ) && true === ( $verified['verified'] ?? false ) && 12 === (int) ( $verified['schema_version'] ?? 0 ) && 'ready' === ( $verified['schema_state'] ?? null ), 'Retention fixture requires exact ready schema-v12.' );
	$proxy = new Free_Library_Source_Retention_Rehearsal_WPDB( $wpdb );
	$case_uuid_ordinal = 0;
	$cleanup_uuid_ordinal = 0;
	$policy_calls = 0;
	$confirmation_calls = 0;
	$case_uuid_factory = static function () use ( &$case_uuid_ordinal ): string {
		++$case_uuid_ordinal;
		return sprintf( 'd0000000-0000-4000-8000-%012d', $case_uuid_ordinal );
	};
	$cleanup_uuid_factory = static function () use ( &$cleanup_uuid_ordinal ): string {
		++$cleanup_uuid_ordinal;
		return sprintf( 'e0000000-0000-4000-8000-%012d', $cleanup_uuid_ordinal );
	};
	$journal = new Free_Library_Source_Retention_Journal( $proxy, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), $case_uuid_factory, static function (): string { return '2026-08-31 13:00:00'; }, static function ( int $actor, array $context ) use ( &$policy_calls ): array { ++$policy_calls; return fl_retention_rehearsal_policy( $actor, $context, true ); }, static function ( string $ref, int $actor, array $context, string $fingerprint ) use ( &$confirmation_calls ): array { ++$confirmation_calls; return fl_retention_rehearsal_confirmation( $actor, $ref, $context, $fingerprint ); } );
	$cleanup = new Free_Library_Managed_Blob_Cleanup_Request_Journal( $proxy, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), $cleanup_uuid_factory, static function (): string { return '2026-08-31 14:00:00'; } );

	/* Database fact precedence, one isolated binding each. */
	$matrix = array(
		'source_disabled' => array( 'state' => 'disabled', 'proof' => true ),
		'source_registration_absent' => array( 'state' => 'ready', 'proof' => false ),
		'stale_generation' => array( 'state' => 'ready', 'proof' => false ),
		'connector_unavailable' => array( 'state' => 'unavailable', 'proof' => false ),
		'observation_conflict' => array( 'state' => 'ready', 'proof' => true ),
	);
	$seeds = array();
	$ordinal = 1;
	foreach ( $matrix as $expected => $spec ) {
		$seed = fl_retention_rehearsal_seed_binding( $wpdb, $tables, (string) $ordinal, $spec['state'], $spec['proof'] );
		if ( 'source_registration_absent' === $expected ) {
			fl_retention_rehearsal_require( 1 === $wpdb->query( $wpdb->prepare( "DELETE FROM {$tables['catalogue_sources']} WHERE id=%d", $seed['source_id'] ) ), 'Could not stage registration absence.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
		} elseif ( 'stale_generation' === $expected ) {
			fl_retention_rehearsal_require( 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$tables['catalogue_sources']} SET configuration_generation=2 WHERE id=%d", $seed['source_id'] ) ), 'Could not stage generation drift.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
		}
		$request = fl_retention_rehearsal_fact_request( $seed );
		$before = fl_retention_rehearsal_snapshot( $wpdb, $tables, $seed['binding_uuid'] );
		$result = $journal->record_database_fact( $request );
		fl_retention_rehearsal_require( 'ok' === ( $result['state'] ?? null ) && $expected === ( $result['case']['fact_kind'] ?? null ), 'Database fact precedence did not produce the expected fact.' );
		fl_retention_rehearsal_redacted( $result );
		$after = fl_retention_rehearsal_snapshot( $wpdb, $tables, $seed['binding_uuid'] );
		fl_retention_rehearsal_require( $before['cases'] + 1 === $after['cases'] && $before['evidence'] + 1 === $after['evidence'], 'Accepted database fact did not append one case and one evidence row.' );
		$replay = $journal->record_database_fact( $request );
		fl_retention_rehearsal_require( $result === $replay && $after === fl_retention_rehearsal_snapshot( $wpdb, $tables, $seed['binding_uuid'] ), 'Database fact replay was not exact and zero-write.' );
		$seeds[ $expected ] = $seed;
		++$ordinal;
	}
	$healthy = fl_retention_rehearsal_seed_binding( $wpdb, $tables, '6', 'ready', false );
	$healthy_before = fl_retention_rehearsal_snapshot( $wpdb, $tables, $healthy['binding_uuid'] );
	$healthy_result = $journal->record_database_fact( fl_retention_rehearsal_fact_request( $healthy ) );
	fl_retention_rehearsal_require( 'ok' === ( $healthy_result['state'] ?? null ) && 'no_fact' === ( $healthy_result['reason_code'] ?? null ) && $healthy_before === fl_retention_rehearsal_snapshot( $wpdb, $tables, $healthy['binding_uuid'] ), 'Healthy relation did not remain a zero-write no-fact result.' );
	$malformed = fl_retention_rehearsal_seed_binding( $wpdb, $tables, '7', 'ready', true );
	fl_retention_rehearsal_require( 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$tables['direct_source_delivery_proofs']} SET proof_fingerprint=%s WHERE binding_uuid=%s", str_repeat( '0', 64 ), $malformed['binding_uuid'] ) ), 'Could not stage malformed proof.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	$malformed_before = fl_retention_rehearsal_snapshot( $wpdb, $tables, $malformed['binding_uuid'] );
	$malformed_result = $journal->record_database_fact( fl_retention_rehearsal_fact_request( $malformed ) );
	fl_retention_rehearsal_require( 'conflict' === ( $malformed_result['state'] ?? null ) && $malformed_before === fl_retention_rehearsal_snapshot( $wpdb, $tables, $malformed['binding_uuid'] ), 'Malformed proof was not refused without writes.' );

	/* An immutable source-disabled review becomes one completed quarantine. */
	$disabled = $seeds['source_disabled'];
	$evidence = $wpdb->get_row( $wpdb->prepare( "SELECT evidence_fingerprint FROM {$tables['source_retention_evidence']} WHERE binding_uuid=%s LIMIT 1", $disabled['binding_uuid'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	fl_retention_rehearsal_require( is_array( $evidence ) && is_string( $evidence['evidence_fingerprint'] ?? null ), 'Disabled evidence was not readable.' );
	$review = array( 'schema_version' => 1, 'binding_ref' => fl_retention_rehearsal_fact_request( $disabled )['binding_ref'], 'evidence_fingerprint' => $evidence['evidence_fingerprint'], 'disposition' => 'quarantine_binding', 'actor' => 9 );
	$reviewed = $journal->append_review_intent( $review );
	fl_retention_rehearsal_require( 'ok' === ( $reviewed['state'] ?? null ), 'Quarantine review was not appended.' );
	fl_retention_rehearsal_require( $reviewed === $journal->append_review_intent( $review ), 'Quarantine review replay was not exact.' );
	$command = array( 'schema_version' => 1, 'binding_ref' => $review['binding_ref'], 'review_intent_fingerprint' => Free_Library_Source_Retention_Review_Contract::review_intent_fingerprint( $review ), 'actor' => 9, 'confirmation_ref' => 'source_retention_confirmation_v1_f0000000-0000-4000-8000-000000000001' );
	$authority = $journal->load_quarantine_authority( $command );
	fl_retention_rehearsal_require( 'ok' === ( $authority['state'] ?? null ) && 'database' === ( $authority['mode'] ?? null ), 'Database fact did not load database-mode quarantine authority.' );
	$completed = $journal->finalize_quarantine( $command );
	fl_retention_rehearsal_require( 'ok' === ( $completed['state'] ?? null ), 'Quarantine transition did not complete.' );
	$policy_after = $policy_calls;
	$confirmation_after = $confirmation_calls;
	fl_retention_rehearsal_require( $completed === $journal->finalize_quarantine( $command ) && $policy_after === $policy_calls && $confirmation_after === $confirmation_calls, 'Completed quarantine replay renewed policy or confirmation.' );
	$case = $wpdb->get_row( $wpdb->prepare( "SELECT lifecycle_state,revision,quarantined_binding_revision FROM {$tables['source_retention_cases']} WHERE binding_uuid=%s", $disabled['binding_uuid'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	$binding = $wpdb->get_row( $wpdb->prepare( "SELECT state,binding_revision FROM {$tables['catalogue_asset_bindings']} WHERE binding_uuid=%s", $disabled['binding_uuid'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	fl_retention_rehearsal_require( is_array( $case ) && 'quarantined' === $case['lifecycle_state'] && 2 === (int) $case['revision'] && 3 === (int) $case['quarantined_binding_revision'] && is_array( $binding ) && 'quarantined' === $binding['state'] && 3 === (int) $binding['binding_revision'], 'Quarantine transition did not atomically advance case and binding.' );
	$denied = $command; $denied['confirmation_ref'] = 'source_retention_confirmation_v1_f0000000-0000-4000-8000-000000000002';
	fl_retention_rehearsal_require( 'conflict' === ( $journal->finalize_quarantine( $denied )['state'] ?? null ), 'Completed action drift was not refused.' );

	/* Caller transaction, advisory exclusion, and fault rollback remain observable. */
	$transaction_seed = fl_retention_rehearsal_seed_binding( $wpdb, $tables, '8', 'disabled', false );
	$wpdb->query( 'START TRANSACTION' );
	$transaction_result = $journal->record_database_fact( fl_retention_rehearsal_fact_request( $transaction_seed ) );
	$wpdb->query( 'ROLLBACK' );
	fl_retention_rehearsal_require( 'unavailable' === ( $transaction_result['state'] ?? null ) && 0 === fl_retention_rehearsal_snapshot( $wpdb, $tables, $transaction_seed['binding_uuid'] )['cases'], 'Caller transaction was not refused without a fact.' );
	$lock_seed = fl_retention_rehearsal_seed_binding( $wpdb, $tables, '9', 'disabled', false );
	$lock_name = 'flsr1_' . substr( hash( 'sha256', $wpdb->prefix . 'free_library_' . "\0" . $lock_seed['binding_uuid'] ), 0, 52 );
	$independent = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	fl_retention_rehearsal_require( 1 === (int) $independent->get_var( $independent->prepare( 'SELECT GET_LOCK(%s, 0)', $lock_name ) ), 'Independent fixture connection could not acquire advisory lock.' );
	$locked = $journal->record_database_fact( fl_retention_rehearsal_fact_request( $lock_seed ) );
	$independent->get_var( $independent->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
	fl_retention_rehearsal_require( 'unavailable' === ( $locked['state'] ?? null ) && 0 === fl_retention_rehearsal_snapshot( $wpdb, $tables, $lock_seed['binding_uuid'] )['cases'], 'Advisory lock exclusion was not fail-closed.' );
	$fault_seed = fl_retention_rehearsal_seed_binding( $wpdb, $tables, '10', 'disabled', false );
	$proxy->fail_read_contains = 'catalogue_asset_bindings';
	$fault = $journal->record_database_fact( fl_retention_rehearsal_fact_request( $fault_seed ) );
	fl_retention_rehearsal_require( 'unavailable' === ( $fault['state'] ?? null ) && 0 === fl_retention_rehearsal_snapshot( $wpdb, $tables, $fault_seed['binding_uuid'] )['cases'], 'Read fault did not roll back source retention state.' );
	$proxy->fail_write_contains = 'source_retention_evidence';
	$proxy->fail_write_remaining = 1;
	$fault = $journal->record_database_fact( fl_retention_rehearsal_fact_request( $fault_seed ) );
	$fault_snapshot = fl_retention_rehearsal_snapshot( $wpdb, $tables, $fault_seed['binding_uuid'] );
	fl_retention_rehearsal_require( 'ok' === ( $fault['state'] ?? null ) && 1 === $fault_snapshot['cases'] && 1 === $fault_snapshot['evidence'], 'One-shot evidence-insert ambiguity did not resolve to one durable fact.' );
	$commit_seed = fl_retention_rehearsal_seed_binding( $wpdb, $tables, '11', 'disabled', false );
	$commit_request = fl_retention_rehearsal_fact_request( $commit_seed );
	$proxy->lie_after_commit_once = true;
	$commit_ambiguous = $journal->record_database_fact( $commit_request );
	$commit_snapshot = fl_retention_rehearsal_snapshot( $wpdb, $tables, $commit_seed['binding_uuid'] );
	fl_retention_rehearsal_require( 'ok' === ( $commit_ambiguous['state'] ?? null ) && 1 === $commit_snapshot['cases'] && 1 === $commit_snapshot['evidence'], 'Source-retention commit ambiguity did not resolve to one durable fact.' );
	fl_retention_rehearsal_require( $commit_ambiguous === $journal->record_database_fact( $commit_request ) && $commit_snapshot === fl_retention_rehearsal_snapshot( $wpdb, $tables, $commit_seed['binding_uuid'] ), 'Source-retention commit-ambiguity replay was not exact and zero-write.' );

	/* Managed-blob request matrix, seeded directly without a store. */
	$missing = $cleanup->request_cleanup( fl_retention_rehearsal_cleanup_request( '11111111-1111-4111-8111-111111111111' ) );
	fl_retention_rehearsal_require( 'failed' === ( $missing['state'] ?? null ) && 'not_found' === ( $missing['reason_code'] ?? null ), 'Missing blob was not reported as not found.' );
	$pending_uuid = '11111111-1111-4111-8111-111111111112'; fl_retention_rehearsal_seed_blob( $wpdb, $tables, $pending_uuid, 'pending', 1 );
	fl_retention_rehearsal_require( 'retained' === ( $cleanup->request_cleanup( fl_retention_rehearsal_cleanup_request( $pending_uuid, 1 ) )['state'] ?? null ), 'Pending blob was not retained in flight.' );
	$eligible_uuid = '11111111-1111-4111-8111-111111111113'; fl_retention_rehearsal_seed_blob( $wpdb, $tables, $eligible_uuid );
	$accepted = $cleanup->request_cleanup( fl_retention_rehearsal_cleanup_request( $eligible_uuid ) );
	fl_retention_rehearsal_require( 'ok' === ( $accepted['state'] ?? null ) && 1 === fl_retention_rehearsal_count( $wpdb, $tables['managed_blob_cleanup_requests'], $wpdb->prepare( 'blob_uuid=%s', $eligible_uuid ) ), 'Eligible blob did not append exactly one cleanup request.' );
	$accepted_row = $wpdb->get_row( $wpdb->prepare( "SELECT binding_reference_count,application_reference_count,cleanup_job_reference_count,lifecycle_state,revision FROM {$tables['managed_blob_cleanup_requests']} WHERE blob_uuid=%s", $eligible_uuid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	fl_retention_rehearsal_require( is_array( $accepted_row ) && 0 === (int) $accepted_row['binding_reference_count'] && 0 === (int) $accepted_row['application_reference_count'] && 0 === (int) $accepted_row['cleanup_job_reference_count'] && 'requested' === $accepted_row['lifecycle_state'] && 1 === (int) $accepted_row['revision'], 'Accepted cleanup request did not persist the exact zero-reference audit.' );
	fl_retention_rehearsal_redacted( $accepted );
	fl_retention_rehearsal_require( 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$tables['managed_blobs']} SET lifecycle_state='pending',revision=3 WHERE blob_uuid=%s", $eligible_uuid ) ), 'Could not stage current blob drift after request.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	$proxy->reset_log();
	$replay = $cleanup->request_cleanup( fl_retention_rehearsal_cleanup_request( $eligible_uuid ) );
	fl_retention_rehearsal_require( $accepted === $replay, 'Cleanup request replay was not result-identical.' );
	foreach ( $proxy->sql_log as $sql ) { fl_retention_rehearsal_require( false === strpos( $sql, 'managed_blobs' ) && false === strpos( $sql, 'catalogue_asset_bindings' ) && false === strpos( $sql, 'source_import_application' ) && false === strpos( $sql, 'durable_jobs' ), 'Cleanup replay renewed current blob/reference audit.' ); }
	fl_retention_rehearsal_require( 'conflict' === ( $cleanup->request_cleanup( fl_retention_rehearsal_cleanup_request( $eligible_uuid, 2, 10 ) )['state'] ?? null ), 'Different cleanup-request actor did not conflict.' );
	fl_retention_rehearsal_require( 'conflict' === ( $cleanup->request_cleanup( fl_retention_rehearsal_cleanup_request( $eligible_uuid, 1 ) )['state'] ?? null ), 'Wrong cleanup-request revision did not conflict.' );
	$noneligible_uuid = '11111111-1111-4111-8111-111111111121'; fl_retention_rehearsal_seed_blob( $wpdb, $tables, $noneligible_uuid, 'available', 3 );
	fl_retention_rehearsal_require( 'conflict' === ( $cleanup->request_cleanup( fl_retention_rehearsal_cleanup_request( $noneligible_uuid, 3 ) )['state'] ?? null ), 'A non-eligible available revision was not refused.' );
	$quarantined_uuid = '11111111-1111-4111-8111-111111111114'; fl_retention_rehearsal_seed_blob( $wpdb, $tables, $quarantined_uuid, 'quarantined', 2 );
	fl_retention_rehearsal_require( 'ok' === ( $cleanup->request_cleanup( fl_retention_rehearsal_cleanup_request( $quarantined_uuid ) )['state'] ?? null ), 'Quarantined r2 blob was not eligible.' );
	$blocked_uuid = '11111111-1111-4111-8111-111111111115'; fl_retention_rehearsal_seed_blob( $wpdb, $tables, $blocked_uuid );
	fl_retention_rehearsal_require( 1 === $wpdb->insert( $tables['catalogue_asset_bindings'], array( 'binding_uuid' => 'c0000000-0000-4000-8000-000000000115', 'item_id' => 301, 'item_version_id' => 401, 'asset_kind' => 'managed_blob', 'source_object_uuid' => null, 'managed_blob_uuid' => $blocked_uuid, 'source_configuration_generation' => null, 'binding_revision' => 1, 'binding_fingerprint' => fl_retention_rehearsal_binding( 'c0000000-0000-4000-8000-000000000115', 'b0000000-0000-4000-8000-000000000115' )['binding_fingerprint'], 'state' => 'active', 'created_by' => 9, 'updated_by' => 9, 'created_at' => '2026-08-31 12:00:00', 'updated_at' => '2026-08-31 12:00:00' ) ), 'Could not seed blob reference.' );
	fl_retention_rehearsal_require( 'retained' === ( $cleanup->request_cleanup( fl_retention_rehearsal_cleanup_request( $blocked_uuid ) )['state'] ?? null ), 'Binding reference did not retain cleanup candidate.' );
	$application_uuid = '11111111-1111-4111-8111-111111111117'; fl_retention_rehearsal_seed_blob( $wpdb, $tables, $application_uuid );
	fl_retention_rehearsal_require( 1 === $wpdb->insert( $tables['source_import_applications'], array( 'application_uuid' => 'f2000000-0000-4000-8000-000000000001', 'application_fingerprint' => hash( 'sha256', 'retention-application' ), 'review_id' => 1, 'review_entry_id' => 1, 'target_item_id' => 501, 'target_item_version_id' => 601, 'actor_id' => 9, 'strategy' => 'copy_to_managed_blob', 'blob_store_alias' => 'retention_private', 'store_kind' => 'local_private', 'store_identity_fingerprint' => hash( 'sha256', 'retention_private' ), 'lifecycle_state' => 'applied', 'revision' => 2, 'managed_blob_uuid' => $application_uuid, 'binding_uuid' => null, 'recovery_state' => 'none', 'reason_code' => null, 'created_at' => '2026-08-31 12:00:00', 'updated_at' => '2026-08-31 12:00:00', 'prepared_at' => '2026-08-31 12:00:00', 'blob_ready_at' => '2026-08-31 12:00:00', 'applied_at' => '2026-08-31 12:00:00' ) ), 'Could not seed application blob reference.' );
	fl_retention_rehearsal_require( 'retained' === ( $cleanup->request_cleanup( fl_retention_rehearsal_cleanup_request( $application_uuid ) )['state'] ?? null ), 'Application reference did not retain cleanup candidate.' );
	$malformed_cleanup_uuid = '11111111-1111-4111-8111-111111111120'; fl_retention_rehearsal_seed_blob( $wpdb, $tables, $malformed_cleanup_uuid );
	fl_retention_rehearsal_require( 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$tables['managed_blobs']} SET integrity_fingerprint=%s WHERE blob_uuid=%s", 'broken', $malformed_cleanup_uuid ) ), 'Could not stage malformed managed blob.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	fl_retention_rehearsal_require( 'conflict' === ( $cleanup->request_cleanup( fl_retention_rehearsal_cleanup_request( $malformed_cleanup_uuid ) )['state'] ?? null ) && 0 === fl_retention_rehearsal_count( $wpdb, $tables['managed_blob_cleanup_requests'], $wpdb->prepare( 'blob_uuid=%s', $malformed_cleanup_uuid ) ), 'Malformed managed blob was not refused without a request.' );
	$fault_cleanup_uuid = '11111111-1111-4111-8111-111111111118'; fl_retention_rehearsal_seed_blob( $wpdb, $tables, $fault_cleanup_uuid );
	$proxy->fail_read_contains = 'managed_blobs';
	fl_retention_rehearsal_require( 'unavailable' === ( $cleanup->request_cleanup( fl_retention_rehearsal_cleanup_request( $fault_cleanup_uuid ) )['state'] ?? null ) && 0 === fl_retention_rehearsal_count( $wpdb, $tables['managed_blob_cleanup_requests'], $wpdb->prepare( 'blob_uuid=%s', $fault_cleanup_uuid ) ), 'Cleanup read fault wrote an accepted request.' );
	$proxy->fail_write_contains = 'blob_cleanup_requests';
	$proxy->fail_write_remaining = 2;
	fl_retention_rehearsal_require( 'unavailable' === ( $cleanup->request_cleanup( fl_retention_rehearsal_cleanup_request( $fault_cleanup_uuid ) )['state'] ?? null ) && 0 === fl_retention_rehearsal_count( $wpdb, $tables['managed_blob_cleanup_requests'], $wpdb->prepare( 'blob_uuid=%s', $fault_cleanup_uuid ) ), 'Cleanup insert fault wrote an accepted request.' );
	$proxy->fail_write_contains = null;
	$proxy->fail_write_remaining = 1;
	$ambiguity_uuid = '11111111-1111-4111-8111-111111111119'; fl_retention_rehearsal_seed_blob( $wpdb, $tables, $ambiguity_uuid );
	$proxy->lie_after_commit_once = true;
	$ambiguous = $cleanup->request_cleanup( fl_retention_rehearsal_cleanup_request( $ambiguity_uuid ) );
	fl_retention_rehearsal_require( 'ok' === ( $ambiguous['state'] ?? null ) && 1 === fl_retention_rehearsal_count( $wpdb, $tables['managed_blob_cleanup_requests'], $wpdb->prepare( 'blob_uuid=%s', $ambiguity_uuid ) ) && $ambiguous === $cleanup->request_cleanup( fl_retention_rehearsal_cleanup_request( $ambiguity_uuid ) ), 'Cleanup commit ambiguity did not resolve through one durable replay.' );
	$job_uuid = '11111111-1111-4111-8111-111111111116'; fl_retention_rehearsal_seed_blob( $wpdb, $tables, $job_uuid );
	fl_retention_rehearsal_require( 1 === $wpdb->insert( $tables['durable_jobs'], array( 'job_uuid' => 'f1000000-0000-4000-8000-000000000001', 'job_kind' => 'blob_cleanup', 'payload_schema_version' => 1, 'idempotency_fingerprint' => hash( 'sha256', 'retention-job' ), 'source_id' => null, 'source_configuration_generation' => null, 'state' => 'queued', 'revision' => 1, 'attempt' => 0, 'max_attempts' => 1, 'checkpoint_revision' => 0, 'checkpoint_fingerprint' => null, 'completed_units' => 0, 'total_units' => null, 'available_at' => '2026-08-31 12:00:00', 'lease_owner_fingerprint' => null, 'lease_token_fingerprint' => null, 'lease_expires_at' => null, 'cancel_requested_at' => null, 'payload' => '{}', 'checkpoint' => null, 'result' => null, 'reason_code' => null, 'error_fingerprint' => null, 'created_at' => '2026-08-31 12:00:00', 'updated_at' => '2026-08-31 12:00:00', 'terminal_at' => null ) ), 'Could not seed global cleanup job.' );
	fl_retention_rehearsal_require( 'retained' === ( $cleanup->request_cleanup( fl_retention_rehearsal_cleanup_request( $job_uuid ) )['state'] ?? null ), 'Different blob cleanup job did not retain candidate.' );
	fl_retention_rehearsal_require( 1 === $wpdb->query( $wpdb->prepare( "UPDATE {$tables['managed_blob_cleanup_requests']} SET request_fingerprint=%s WHERE blob_uuid=%s", str_repeat( '0', 64 ), $eligible_uuid ) ), 'Could not stage persisted cleanup-request tamper.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Validated fixture table name.
	fl_retention_rehearsal_require( 'conflict' === ( $cleanup->request_cleanup( fl_retention_rehearsal_cleanup_request( $eligible_uuid ) )['state'] ?? null ), 'Persisted cleanup-request tamper was not refused.' );

	fwrite( STDOUT, "source retention rehearsal: ok\n" );
}

fl_retention_rehearsal_run();

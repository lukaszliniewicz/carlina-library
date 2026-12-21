<?php

/**
 * Disposable real-database composition rehearsal for P3-01c.2, P3-01c.3,
 * P3-01d's bounded durable-job persistence, P3-04c.2's source-scan store,
 * and P3-04c.3a's private ordered-spool schema foundation.
 *
 * This file runs only inside the opt-in migration-rehearsal containers after
 * exact current source-schema apply. It never targets a configured or live installation.
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	throw new RuntimeException( 'Source-registry rehearsal requires disposable WP-CLI.' );
}

function free_library_source_registry_rehearsal_require( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

function free_library_source_registry_rehearsal_binding_fingerprint( array $binding ): string {
	$encoded = Free_Library_Source_Canonical_JSON::encode( $binding );
	free_library_source_registry_rehearsal_require( 'accepted' === $encoded['state'], 'Disposable binding fields were not canonical.' );
	return $encoded['fingerprint'];
}

final class Free_Library_Source_Registry_Rehearsal_Handler implements Free_Library_Source_Configuration_Handler {
	public function source_type(): string {
		return 'local_mount';
	}

	public function schema_version(): int {
		return 1;
	}

	public function normalize( array $candidate ): array {
		if ( array( 'mount_alias' ) !== array_keys( $candidate ) || ! is_string( $candidate['mount_alias'] ) || 1 !== preg_match( '/^[a-z][a-z0-9_-]{0,63}$/D', $candidate['mount_alias'] ) ) {
			return array( 'state' => 'rejected', 'reason' => 'invalid_mount_alias' );
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( $candidate );
		return 'accepted' === $encoded['state']
			? array( 'state' => 'accepted', 'reason' => 'accepted', 'payload' => $encoded['payload'] )
			: array( 'state' => 'rejected', 'reason' => 'invalid_mount_alias' );
	}
}

final class Free_Library_Source_Registry_Rehearsal_Key_Provider implements Free_Library_Source_Secret_Key_Provider {
	public function active_key(): array {
		return array( 'status' => 'ok', 'key_id' => 'rehearsal-key-v1', 'key' => str_repeat( 'K', 32 ) );
	}

	public function resolve_key( string $key_id ): array {
		return 'rehearsal-key-v1' === $key_id
			? $this->active_key()
			: array( 'status' => 'error', 'reason_code' => 'missing' );
	}
}

final class Free_Library_Durable_Job_Rehearsal_Handler implements Free_Library_Durable_Job_Handler {
	/** @var string */
	private $kind;

	public function __construct( string $kind ) {
		$this->kind = $kind;
	}

	public function job_kind(): string {
		return $this->kind;
	}

	public function schema_version(): int {
		return 1;
	}

	public function handle( array $job_envelope ): array {
		throw new RuntimeException( 'The durable-job store rehearsal must never execute a handler.' );
	}
}

final class Free_Library_Durable_Job_Rehearsal_Drift_DB {
	/** @var string */
	public $last_error = '';

	/** @var wpdb */
	private $database;

	/** @var string */
	private $source_table;

	/** @var string */
	private $job_table;

	/** @var string */
	private $source_uuid;

	/** @var bool */
	private $drifted = false;

	public function __construct( wpdb $database, string $source_table, string $job_table, string $source_uuid ) {
		$this->database = $database;
		$this->source_table = $source_table;
		$this->job_table = $job_table;
		$this->source_uuid = $source_uuid;
	}

	public function prepare( $query, ...$args ) {
		return $this->database->prepare( $query, ...$args );
	}

	public function query( $query ) {
		if ( ! $this->drifted && is_string( $query ) && 0 === strpos( $query, 'INSERT INTO ' . $this->job_table . ' ' ) ) {
			$this->drifted = true;
			$this->database->query( $this->database->prepare( "UPDATE {$this->source_table} SET configuration_generation = configuration_generation + 1 WHERE source_uuid = %s", $this->source_uuid ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
		}
		$result = $this->database->query( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The wrapped store prepared the statement before this exact interleaving probe.
		$this->last_error = (string) $this->database->last_error;
		return $result;
	}

	public function get_row( $query, $output = ARRAY_A ) {
		$result = $this->database->get_row( $query, $output ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The wrapped store prepared the statement before this exact interleaving probe.
		$this->last_error = (string) $this->database->last_error;
		return $result;
	}
}

final class Free_Library_Source_Scan_Rehearsal_Failure_DB {
	/** @var string */
	public $last_error = '';

	/** @var wpdb */
	private $database;

	/** @var string */
	private $entry_table;

	/** @var int */
	private $remaining_entry_inserts;

	public function __construct( wpdb $database, string $entry_table, int $fail_on_entry_insert ) {
		$this->database = $database;
		$this->entry_table = $entry_table;
		$this->remaining_entry_inserts = $fail_on_entry_insert;
	}

	public function prepare( $query, ...$args ) {
		return $this->database->prepare( $query, ...$args );
	}

	public function query( $query ) {
		if ( is_string( $query ) && 0 === strpos( $query, 'INSERT INTO ' . $this->entry_table . ' ' ) ) {
			--$this->remaining_entry_inserts;
			if ( 0 === $this->remaining_entry_inserts ) {
				$this->last_error = 'Injected disposable membership failure.';
				return false;
			}
		}
		$result = $this->database->query( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The wrapped store prepared the statement before this disposable failure probe.
		$this->last_error = (string) $this->database->last_error;
		return $result;
	}

	public function get_row( $query, $output = ARRAY_A ) {
		$result = $this->database->get_row( $query, $output ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The wrapped store prepared the statement before this disposable failure probe.
		$this->last_error = (string) $this->database->last_error;
		return $result;
	}

	public function get_results( $query, $output = ARRAY_A ) {
		$result = $this->database->get_results( $query, $output ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The wrapped store prepared the statement before this disposable failure probe.
		$this->last_error = (string) $this->database->last_error;
		return $result;
	}

	public function suppress_errors( $suppress = true ) {
		return $this->database->suppress_errors( $suppress );
	}
}

final class Free_Library_Source_Scan_Rehearsal_Contention_DB {
	/** @var string */
	public $last_error = '';

	/** @var wpdb */
	private $database;

	/** @var string */
	private $object_table;

	/** @var callable */
	private $contender;

	/** @var bool */
	private $triggered = false;

	public function __construct( wpdb $database, string $object_table, callable $contender ) {
		$this->database = $database;
		$this->object_table = $object_table;
		$this->contender = $contender;
	}

	public function prepare( $query, ...$args ) {
		return $this->database->prepare( $query, ...$args );
	}

	public function query( $query ) {
		if ( ! $this->triggered && is_string( $query ) && 0 === strpos( $query, 'INSERT INTO ' . $this->object_table . ' ' ) ) {
			$this->triggered = true;
			call_user_func( $this->contender );
		}
		$result = $this->database->query( $query ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The wrapped store prepared the statement before this disposable contention probe.
		$this->last_error = (string) $this->database->last_error;
		return $result;
	}

	public function get_row( $query, $output = ARRAY_A ) {
		$result = $this->database->get_row( $query, $output ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The wrapped store prepared the statement before this disposable contention probe.
		$this->last_error = (string) $this->database->last_error;
		return $result;
	}

	public function get_results( $query, $output = ARRAY_A ) {
		$result = $this->database->get_results( $query, $output ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The wrapped store prepared the statement before this disposable contention probe.
		$this->last_error = (string) $this->database->last_error;
		return $result;
	}

	public function suppress_errors( $suppress = true ) {
		return $this->database->suppress_errors( $suppress );
	}
}

/** @return array<string,mixed> */
function free_library_source_scan_rehearsal_cursor( array $frames, int $schema_version = 1 ): array {
	return array(
		'schema_version' => $schema_version,
		'ordering' => 'bytewise-v1',
		'frames' => $frames,
	);
}

/** @return array<string,mixed> */
function free_library_source_scan_rehearsal_observation( string $locator, int $size ): array {
	return array(
		'source_locator' => $locator,
		'media_type' => 'application/pdf',
		'size_bytes' => $size,
		'modified_at' => '2026-08-25 13:00:00',
		'etag_fingerprint' => hash( 'sha256', 'etag:' . $locator . ':' . $size ),
		'checksum_algorithm' => null,
		'checksum_fingerprint' => null,
	);
}

/** @return array<string,string> */
function free_library_source_scan_rehearsal_finding( string $source_uuid, int $source_generation, string $relative_locator, string $reason_code ): array {
	$entry_fingerprint = hash( 'sha256', "free-library/source-scan-finding-entry/v1\0" . $source_uuid . "\0" . $source_generation . "\0" . strlen( $relative_locator ) . "\0" . $relative_locator );
	return array(
		'entry_fingerprint'    => $entry_fingerprint,
		'evidence_fingerprint' => hash( 'sha256', "free-library/source-scan-finding-evidence/v1\0" . $entry_fingerprint . "\0" . $reason_code ),
		'reason_code'          => $reason_code,
	);
}

/** @return array<string,mixed> */
function free_library_durable_job_rehearsal_command( string $kind, int $max_attempts, ?string $source_id, ?int $source_generation, array $payload ): array {
	$identity = Free_Library_Source_Canonical_JSON::encode(
		array(
			'kind' => $kind,
			'payload_schema_version' => 1,
			'max_attempts' => $max_attempts,
			'source_id' => $source_id,
			'source_configuration_generation' => $source_generation,
			'payload' => $payload,
		)
	);
	free_library_source_registry_rehearsal_require( 'accepted' === $identity['state'], 'Disposable durable command was not canonical.' );
	return array(
		'schema_version' => 1,
		'kind' => $kind,
		'payload_schema_version' => 1,
		'max_attempts' => $max_attempts,
		'idempotency_fingerprint' => $identity['fingerprint'],
		'source_id' => $source_id,
		'source_configuration_generation' => $source_generation,
		'payload' => $payload,
	);
}

free_library_source_registry_rehearsal_require( function_exists( 'sodium_crypto_aead_xchacha20poly1305_ietf_encrypt' ) && function_exists( 'sodium_crypto_aead_xchacha20poly1305_ietf_decrypt' ), 'The supported rehearsal image must provide native sodium.' );

$handler_registry = new Free_Library_Source_Configuration_Handler_Registry( array( new Free_Library_Source_Registry_Rehearsal_Handler() ) );
$configuration_refs = array( 'cfg_v1_rehearsal0001', 'cfg_v1_rehearsal0002', 'cfg_v1_rehearsal0003' );
$configuration_store = new Free_Library_Source_Configuration_Store(
	$handler_registry,
	static function () use ( &$configuration_refs ): string {
		return (string) array_shift( $configuration_refs );
	},
	static function (): string {
		return '2026-08-25 14:00:00';
	}
);

$nonce_counter = 0;
$crypto = new Free_Library_Source_Secret_Crypto(
	new Free_Library_Source_Registry_Rehearsal_Key_Provider(),
	static function ( int $length ) use ( &$nonce_counter ): string {
		++$nonce_counter;
		return substr( hash( 'sha256', 'source-registry-rehearsal-' . $nonce_counter, true ), 0, $length );
	}
);
$secret_refs = array( 'sec_v1_rehearsal0001' );
$secret_store = new Free_Library_Source_Secret_Store(
	$crypto,
	static function () use ( &$secret_refs ): string {
		return (string) array_shift( $secret_refs );
	},
	static function (): string {
		return '2026-08-25 14:00:00';
	}
);

$source_uuids = array( '44444444-4444-4444-8444-444444444444' );
$registry = new Free_Library_Source_Registry(
	$configuration_store,
	$secret_store,
	static function () use ( &$source_uuids ): string {
		return (string) array_shift( $source_uuids );
	},
	static function (): string {
		return '2026-08-25 14:00:00';
	}
);

$created = $registry->create(
	array(
		'actor' => 1,
		'configuration' => array( 'mount_alias' => 'research_library' ),
		'credential' => array( 'plaintext' => 'disposable rehearsal credential', 'secret_kind' => 'mount_token' ),
		'enabled' => false,
		'label' => 'Disposable local source',
		'schema_version' => 1,
		'source_type' => 'local_mount',
	)
);
$source_id = '44444444-4444-4444-8444-444444444444';
free_library_source_registry_rehearsal_require( 'ok' === $created['state'] && 1 === $created['revision'] && $source_id === $created['source']['source_id'], 'Concrete source-registry create failed.' );
$serialized_created = wp_json_encode( $created );
free_library_source_registry_rehearsal_require( is_string( $serialized_created ) && false === strpos( $serialized_created, 'research_library' ) && false === strpos( $serialized_created, 'rehearsal credential' ) && false === strpos( $serialized_created, 'cfg_v1_' ) && false === strpos( $serialized_created, 'sec_v1_' ), 'Concrete source descriptor exposed protected material.' );

global $wpdb;
$tables = Free_Library_Source_Boundary_Storage::table_names();
free_library_source_registry_rehearsal_require( is_array( $tables ), 'Concrete source table names are unavailable.' );
$schema = Free_Library_Source_Boundary_Storage::inspect();
$schema_descriptor = Free_Library_Source_Boundary_Storage::schema_descriptor();
free_library_source_registry_rehearsal_require( 12 === (int) ( $schema['schema_version'] ?? 0 ) && 'ready' === ( $schema['schema_state'] ?? null ), 'Concrete source-registry rehearsal requires the exact ready schema-v12 boundary.' );
free_library_source_registry_rehearsal_require( is_array( $schema_descriptor ) && array_keys( $tables ) === array_keys( $schema_descriptor['tables'] ?? array() ) && 28 === count( $tables ), 'Concrete source-registry rehearsal did not expose all twenty-eight schema-v12 tables.' );
free_library_source_registry_rehearsal_require( str_ends_with( $tables['source_import_applications'], '_free_library_source_import_application' ), 'Concrete source-registry rehearsal did not expose the singular application table suffix.' );
foreach ( array( 'source_scan_spools', 'source_scan_spool_entries' ) as $spool_table ) {
	free_library_source_registry_rehearsal_require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables[ $spool_table ]}" ), "Concrete schema-v12 {$spool_table} table must be empty before any spool writer exists." ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
}
free_library_source_registry_rehearsal_require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_applications']}" ), 'Concrete schema-v12 application table must be empty before any application writer exists.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['direct_source_delivery_proofs']}" ), 'Concrete schema-v12 direct-source proof table must be empty before any proof writer exists.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.

free_library_source_registry_rehearsal_require( false !== $wpdb->query( 'START TRANSACTION' ), 'Could not start the disposable caller-owned transaction.' );
$caller_sentinel = 'Caller transaction sentinel';
$sentinel_write = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['catalogue_sources']} SET label = %s WHERE source_uuid = %s", $caller_sentinel, $source_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( 1 === $sentinel_write, 'Could not stage the disposable caller-owned sentinel.' );
$nested = $registry->update(
	array(
		'actor' => 1,
		'configuration_change' => array( 'action' => 'preserve' ),
		'credential_change' => array( 'action' => 'preserve' ),
		'enabled' => false,
		'expected_revision' => 1,
		'label' => 'Registry must not commit this',
		'schema_version' => 1,
		'source_id' => $source_id,
	)
);
free_library_source_registry_rehearsal_require( 'unavailable' === $nested['state'] && 'database_unavailable' === $nested['reason_code'], 'Concrete registry did not reject a caller-owned transaction.' );
$label_inside_caller = $wpdb->get_var( $wpdb->prepare( "SELECT label FROM {$tables['catalogue_sources']} WHERE source_uuid = %s", $source_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( $caller_sentinel === $label_inside_caller, 'Concrete registry committed or rolled back caller-owned state.' );
free_library_source_registry_rehearsal_require( false !== $wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'Could not roll back the disposable caller-owned transaction.' );
$label_after_caller = $wpdb->get_var( $wpdb->prepare( "SELECT label FROM {$tables['catalogue_sources']} WHERE source_uuid = %s", $source_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( 'Disposable local source' === $label_after_caller, 'Caller-owned transaction rollback did not restore its preimage.' );

$read = $registry->read( array( 'actor' => 1, 'schema_version' => 1, 'source_id' => $source_id ) );
free_library_source_registry_rehearsal_require( 'ok' === $read['state'] && null === $read['source']['readiness']['checked_at'], 'Concrete source-registry read fabricated readiness evidence.' );

$renamed = $registry->update(
	array(
		'actor' => 1,
		'configuration_change' => array( 'action' => 'preserve' ),
		'credential_change' => array( 'action' => 'preserve' ),
		'enabled' => false,
		'expected_revision' => 1,
		'label' => 'Renamed disposable source',
		'schema_version' => 1,
		'source_id' => $source_id,
	)
);
free_library_source_registry_rehearsal_require( 'ok' === $renamed['state'] && 2 === $renamed['revision'] && 1 === $renamed['source']['configuration_generation'], 'Concrete label-only CAS changed the source generation.' );

$configuration_count_before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_configurations']}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
$secret_count_before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_secrets']}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
$stale = $registry->update(
	array(
		'actor' => 1,
		'configuration_change' => array( 'action' => 'replace', 'value' => array( 'mount_alias' => 'stale_alias' ) ),
		'credential_change' => array( 'action' => 'replace', 'current_secret_kind' => 'mount_token', 'plaintext' => 'must not persist', 'secret_kind' => 'mount_token' ),
		'enabled' => true,
		'expected_revision' => 1,
		'label' => 'Stale mutation',
		'schema_version' => 1,
		'source_id' => $source_id,
	)
);
free_library_source_registry_rehearsal_require( 'conflict' === $stale['state'] && $configuration_count_before === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_configurations']}" ) && $secret_count_before === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_secrets']}" ), 'A concrete stale source CAS wrote dependent state.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only tables come from the validated descriptor.

$reconfigured = $registry->update(
	array(
		'actor' => 1,
		'configuration_change' => array( 'action' => 'replace', 'value' => array( 'mount_alias' => 'second_library' ) ),
		'credential_change' => array( 'action' => 'replace', 'current_secret_kind' => 'mount_token', 'plaintext' => 'rotated disposable credential', 'secret_kind' => 'mount_token' ),
		'enabled' => true,
		'expected_revision' => 2,
		'label' => 'Renamed disposable source',
		'schema_version' => 1,
		'source_id' => $source_id,
	)
);
free_library_source_registry_rehearsal_require( 'ok' === $reconfigured['state'] && 3 === $reconfigured['revision'] && 2 === $reconfigured['source']['configuration_generation'] && 'unavailable' === $reconfigured['source']['readiness']['state'], 'Concrete configuration/secret CAS failed.' );

$cleared = $registry->update(
	array(
		'actor' => 1,
		'configuration_change' => array( 'action' => 'preserve' ),
		'credential_change' => array( 'action' => 'clear', 'current_secret_kind' => 'mount_token' ),
		'enabled' => true,
		'expected_revision' => 3,
		'label' => 'Renamed disposable source',
		'schema_version' => 1,
		'source_id' => $source_id,
	)
);
free_library_source_registry_rehearsal_require( 'ok' === $cleared['state'] && 4 === $cleared['revision'] && 3 === $cleared['source']['configuration_generation'], 'Concrete credential-clear CAS failed.' );
$secret_state = $wpdb->get_var( $wpdb->prepare( "SELECT state FROM {$tables['source_secrets']} WHERE secret_ref = %s", 'sec_v1_rehearsal0001' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( 'revoked' === $secret_state, 'Concrete credential clear did not revoke its private envelope.' );

$source_ready = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['catalogue_sources']} SET readiness_state = 'ready', readiness_code = NULL WHERE source_uuid = %s", $source_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( 1 === $source_ready, 'Could not stage disposable positive source readiness.' );
$source_row = $wpdb->get_row( $wpdb->prepare( "SELECT id, source_type, configuration_ref, configuration_generation FROM {$tables['catalogue_sources']} WHERE source_uuid = %s", $source_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( is_array( $source_row ) && 0 < (int) $source_row['id'] && 0 < (int) $source_row['configuration_generation'], 'Disposable resolver source row is unavailable.' );

$source_generation = (int) $source_row['configuration_generation'];
$scan_object_counter = 0;
$scan_uuid_factory = static function () use ( &$scan_object_counter ): string {
	++$scan_object_counter;
	return sprintf( 'aaaaaaaa-aaaa-4aaa-8aaa-%012x', $scan_object_counter );
};
$scan_time = '2026-08-25 14:20:00';
$scan_clock = static function () use ( &$scan_time ): string {
	return $scan_time;
};
// The stale-baseline rule refuses a session created in the same second as another session's terminal
// transition of the same source, so the fixture clock moves one second past each finished scan.
$advance_scan_clock = static function () use ( &$scan_time ): void {
	$base = strtotime( $scan_time . ' UTC' );
	for ( $attempt = 0; $attempt < 3; ++$attempt ) {
		$base += 1;
		$candidate = gmdate( 'Y-m-d H:i:s', $base );
		if ( $candidate > $scan_time ) {
			$scan_time = $candidate;
			return;
		}
	}
};
$scan_store = new Free_Library_Source_Scan_Store(
	$wpdb,
	$wpdb->prefix,
	array( 'Free_Library_Source_Boundary_Migration', 'verify' ),
	$scan_uuid_factory,
	$scan_clock
);
$initial_scan_cursor = free_library_source_scan_rehearsal_cursor(
	array(
		array(
			'directory' => null,
			'after_name_b64url' => null,
		),
	)
);
$completed_scan_cursor = free_library_source_scan_rehearsal_cursor( array() );
$scan_policy_fingerprint = hash( 'sha256', 'disposable-bytewise-traversal-v1' );
$primary_scan_ref = 'scan_v1_disposable_primary';
$primary_scan_created = $scan_store->create_session(
	array(
		'schema_version' => 1,
		'scan_ref' => $primary_scan_ref,
		'source_uuid' => $source_id,
		'source_configuration_generation' => $source_generation,
		'traversal_contract_version' => 1,
		'traversal_policy_fingerprint' => $scan_policy_fingerprint,
		'initial_cursor' => $initial_scan_cursor,
		'actor' => 1,
	)
);
free_library_source_registry_rehearsal_require( 'ok' === $primary_scan_created['state'] && 'prepared' === $primary_scan_created['session']['lifecycle_state'] && 1 === $primary_scan_created['session']['revision'], 'Concrete source-scan create failed.' );
$serialized_scan = wp_json_encode( $primary_scan_created );
free_library_source_registry_rehearsal_require( is_string( $serialized_scan ) && false === strpos( $serialized_scan, 'after_name_b64url' ) && false === strpos( $serialized_scan, 'book-000.pdf' ), 'Concrete scan descriptor exposed private cursor or locator state.' );
$loaded_scan_cursor = $scan_store->load_cursor(
	array(
		'schema_version' => 1,
		'scan_ref' => $primary_scan_ref,
		'revision' => 1,
		'cursor_fingerprint' => $primary_scan_created['session']['cursor_fingerprint'],
	)
);
$initial_scan_cursor_encoded = Free_Library_Source_Canonical_JSON::encode( $initial_scan_cursor );
$loaded_scan_cursor_encoded = Free_Library_Source_Canonical_JSON::encode( $loaded_scan_cursor['cursor'] ?? null );
free_library_source_registry_rehearsal_require( 'ok' === $loaded_scan_cursor['state'] && 'accepted' === $initial_scan_cursor_encoded['state'] && 'accepted' === $loaded_scan_cursor_encoded['state'] && $initial_scan_cursor_encoded['payload'] === $loaded_scan_cursor_encoded['payload'] && $initial_scan_cursor_encoded['fingerprint'] === $loaded_scan_cursor['cursor_fingerprint'], 'Concrete private scan cursor did not round-trip canonically.' );
$primary_observations = array();
for ( $scan_index = 0; $scan_index < 100; ++$scan_index ) {
	$primary_observations[] = free_library_source_scan_rehearsal_observation( sprintf( 'research/book-%03d.pdf', $scan_index ), 100 + $scan_index );
}
$primary_scan_page = $scan_store->apply_page(
	array(
		'schema_version' => 1,
		'scan_ref' => $primary_scan_ref,
		'expected_revision' => 1,
		'expected_cursor_fingerprint' => $primary_scan_created['session']['cursor_fingerprint'],
		'expected_counts' => array( 'examined_count' => 0, 'observed_count' => 0, 'finding_count' => 0 ),
		'next_cursor' => $completed_scan_cursor,
		'observations' => $primary_observations,
		'actor' => 1,
	)
);
free_library_source_registry_rehearsal_require( 'ok' === $primary_scan_page['state'] && 'active' === $primary_scan_page['session']['lifecycle_state'] && 2 === $primary_scan_page['session']['revision'] && array( 'examined_count' => 100, 'observed_count' => 100, 'finding_count' => 0 ) === $primary_scan_page['session']['counts'], 'Concrete atomic 100-entry source-scan page failed.' );
$primary_scan_replayed = $scan_store->apply_page(
	array(
		'schema_version' => 1,
		'scan_ref' => $primary_scan_ref,
		'expected_revision' => 1,
		'expected_cursor_fingerprint' => $primary_scan_created['session']['cursor_fingerprint'],
		'expected_counts' => array( 'examined_count' => 0, 'observed_count' => 0, 'finding_count' => 0 ),
		'next_cursor' => $completed_scan_cursor,
		'observations' => $primary_observations,
		'actor' => 1,
	)
);
free_library_source_registry_rehearsal_require( 'ok' === $primary_scan_replayed['state'] && 2 === $primary_scan_replayed['session']['revision'] && 100 === $primary_scan_replayed['session']['counts']['observed_count'], 'Concrete source-scan replay double-counted or lost its exact postcondition.' );

$refused_scan_ref = 'scan_v1_disposable_refused_while_active';
$refused_scan_created = $scan_store->create_session(
	array(
		'schema_version' => 1,
		'scan_ref' => $refused_scan_ref,
		'source_uuid' => $source_id,
		'source_configuration_generation' => $source_generation,
		'traversal_contract_version' => 1,
		'traversal_policy_fingerprint' => $scan_policy_fingerprint,
		'initial_cursor' => $initial_scan_cursor,
		'actor' => 1,
	)
);
free_library_source_registry_rehearsal_require( 'ok' === $refused_scan_created['state'] && 'prepared' === $refused_scan_created['session']['lifecycle_state'], 'A second concrete scan could not be prepared while the primary scan was active.' );
$refused_scan_page = $scan_store->apply_page(
	array(
		'schema_version' => 1,
		'scan_ref' => $refused_scan_ref,
		'expected_revision' => 1,
		'expected_cursor_fingerprint' => $refused_scan_created['session']['cursor_fingerprint'],
		'expected_counts' => array( 'examined_count' => 0, 'observed_count' => 0, 'finding_count' => 0 ),
		'next_cursor' => $completed_scan_cursor,
		'observations' => array( free_library_source_scan_rehearsal_observation( 'refused/overlap.pdf', 50 ) ),
		'actor' => 1,
	)
);
free_library_source_registry_rehearsal_require( 'conflict' === $refused_scan_page['state'] && 'scan_in_progress' === $refused_scan_page['reason_code'] && $primary_scan_ref === $refused_scan_page['active_scan_ref'], 'A second concrete scan was not refused with the active scan reference while the primary scan held the source.' );
$refused_scan_after = $scan_store->inspect_session( array( 'schema_version' => 1, 'scan_ref' => $refused_scan_ref ) );
free_library_source_registry_rehearsal_require( 'prepared' === $refused_scan_after['session']['lifecycle_state'] && 1 === $refused_scan_after['session']['revision'] && array( 'examined_count' => 0, 'observed_count' => 0, 'finding_count' => 0 ) === $refused_scan_after['session']['counts'], 'A refused concrete scan changed its session state.' );

$primary_scan_completed = $scan_store->complete_session(
	array(
		'schema_version' => 1,
		'scan_ref' => $primary_scan_ref,
		'expected_revision' => 2,
		'expected_cursor_fingerprint' => $primary_scan_page['session']['cursor_fingerprint'],
		'actor' => 1,
	)
);
free_library_source_registry_rehearsal_require( 'ok' === $primary_scan_completed['state'] && 'completed' === $primary_scan_completed['session']['lifecycle_state'] && 3 === $primary_scan_completed['session']['revision'], 'Concrete source-scan completion failed.' );
$primary_scan_row = $wpdb->get_row( $wpdb->prepare( "SELECT id, lifecycle_state, active_source_id FROM {$tables['source_scan_sessions']} WHERE scan_fingerprint = %s", hash( 'sha256', $primary_scan_ref ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( is_array( $primary_scan_row ) && 'completed' === $primary_scan_row['lifecycle_state'] && null === $primary_scan_row['active_source_id'], 'Concrete completion did not release the source claim.' );
$primary_scan_review = $scan_store->review_status( array( 'schema_version' => 1, 'scan_ref' => $primary_scan_ref ) );
free_library_source_registry_rehearsal_require( 'current' === $primary_scan_review['review_status'], 'Concrete completed source scan was not review-current.' );

// Past the last finished scan's second: the stale-baseline rule refuses a session created in the same second as a terminal transition.
$advance_scan_clock();
$mixed_scan_ref = 'scan_v1_disposable_mixed_finding';
$mixed_initial_scan_cursor = free_library_source_scan_rehearsal_cursor(
	array(
		array(
			'directory' => null,
			'after_name_b64url' => null,
		),
	),
	2
);
$mixed_completed_scan_cursor = free_library_source_scan_rehearsal_cursor( array(), 2 );
$mixed_scan_created = $scan_store->create_session(
	array(
		'schema_version' => 1,
		'scan_ref' => $mixed_scan_ref,
		'source_uuid' => $source_id,
		'source_configuration_generation' => $source_generation,
		'traversal_contract_version' => 2,
		'traversal_policy_fingerprint' => $scan_policy_fingerprint,
		'initial_cursor' => $mixed_initial_scan_cursor,
		'actor' => 1,
	)
);
free_library_source_registry_rehearsal_require( 'ok' === $mixed_scan_created['state'] && 2 === $mixed_scan_created['session']['traversal_contract_version'], 'Concrete mixed discovery scan did not create its v2 traversal session.' );
$mixed_observation = free_library_source_scan_rehearsal_observation( 'mixed/available-book.pdf', 222 );
$mixed_finding = free_library_source_scan_rehearsal_finding( $source_id, $source_generation, 'mixed/unreadable-book.pdf', 'unreadable' );
$mixed_page_request = array(
	'schema_version' => 1,
	'scan_ref' => $mixed_scan_ref,
	'expected_revision' => 1,
	'expected_cursor_fingerprint' => $mixed_scan_created['session']['cursor_fingerprint'],
	'expected_counts' => array( 'examined_count' => 0, 'observed_count' => 0, 'finding_count' => 0 ),
	'next_cursor' => $mixed_completed_scan_cursor,
	'observations' => array( $mixed_observation ),
	'findings' => array( $mixed_finding ),
	'actor' => 1,
);
$mixed_scan_page = $scan_store->apply_discovery_page( $mixed_page_request );
free_library_source_registry_rehearsal_require( 'ok' === $mixed_scan_page['state'] && 'active' === $mixed_scan_page['session']['lifecycle_state'] && 2 === $mixed_scan_page['session']['revision'] && array( 'examined_count' => 2, 'observed_count' => 1, 'finding_count' => 1 ) === $mixed_scan_page['session']['counts'], 'Concrete mixed discovery page did not activate after completion released the source claim or persist exact observation/finding counts.' );
$mixed_scan_replayed = $scan_store->apply_discovery_page( $mixed_page_request );
free_library_source_registry_rehearsal_require( 'ok' === $mixed_scan_replayed['state'] && 2 === $mixed_scan_replayed['session']['revision'] && array( 'examined_count' => 2, 'observed_count' => 1, 'finding_count' => 1 ) === $mixed_scan_replayed['session']['counts'], 'Concrete mixed discovery replay was not an exact no-write postcondition.' );
$mixed_session_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['source_scan_sessions']} WHERE scan_fingerprint = %s", hash( 'sha256', $mixed_scan_ref ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
$mixed_entry_rows = $wpdb->get_results( $wpdb->prepare( "SELECT entry_fingerprint, source_object_id, source_object_observation_revision, entry_state, evidence_fingerprint, reason_code FROM {$tables['source_scan_entries']} WHERE scan_id = %d ORDER BY id ASC", $mixed_session_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( is_array( $mixed_entry_rows ) && 2 === count( $mixed_entry_rows ) && 'finding' === $mixed_entry_rows[1]['entry_state'] && null === $mixed_entry_rows[1]['source_object_id'] && null === $mixed_entry_rows[1]['source_object_observation_revision'] && 'unreadable' === $mixed_entry_rows[1]['reason_code'] && $mixed_finding['entry_fingerprint'] === $mixed_entry_rows[1]['entry_fingerprint'] && $mixed_finding['evidence_fingerprint'] === $mixed_entry_rows[1]['evidence_fingerprint'], 'Concrete finding row did not preserve its exact reason/evidence or null object columns.' );
$mixed_scan_completed = $scan_store->complete_session(
	array(
		'schema_version' => 1,
		'scan_ref' => $mixed_scan_ref,
		'expected_revision' => 2,
		'expected_cursor_fingerprint' => $mixed_scan_page['session']['cursor_fingerprint'],
		'actor' => 1,
	)
);
free_library_source_registry_rehearsal_require( 'ok' === $mixed_scan_completed['state'] && 'current' === $scan_store->review_status( array( 'schema_version' => 1, 'scan_ref' => $mixed_scan_ref ) )['review_status'], 'Concrete mixed discovery scan did not complete with a current review.' );

// Past the last finished scan's second: the stale-baseline rule refuses a session created in the same second as a terminal transition.
$advance_scan_clock();
$mixed_rollback_scan_ref = 'scan_v1_disposable_mixed_rollback';
$mixed_rollback_created = $scan_store->create_session(
	array(
		'schema_version' => 1,
		'scan_ref' => $mixed_rollback_scan_ref,
		'source_uuid' => $source_id,
		'source_configuration_generation' => $source_generation,
		'traversal_contract_version' => 2,
		'traversal_policy_fingerprint' => $scan_policy_fingerprint,
		'initial_cursor' => $mixed_initial_scan_cursor,
		'actor' => 1,
	)
);
$mixed_rollback_store = new Free_Library_Source_Scan_Store(
	new Free_Library_Source_Scan_Rehearsal_Failure_DB( $wpdb, $tables['source_scan_entries'], 2 ),
	$wpdb->prefix,
	array( 'Free_Library_Source_Boundary_Migration', 'verify' ),
	$scan_uuid_factory,
	$scan_clock
);
$mixed_rollback_result = $mixed_rollback_store->apply_discovery_page(
	array(
		'schema_version' => 1,
		'scan_ref' => $mixed_rollback_scan_ref,
		'expected_revision' => 1,
		'expected_cursor_fingerprint' => $mixed_rollback_created['session']['cursor_fingerprint'],
		'expected_counts' => array( 'examined_count' => 0, 'observed_count' => 0, 'finding_count' => 0 ),
		'next_cursor' => $mixed_completed_scan_cursor,
		'observations' => array( free_library_source_scan_rehearsal_observation( 'mixed/rollback-book.pdf', 333 ) ),
		'findings' => array( free_library_source_scan_rehearsal_finding( $source_id, $source_generation, 'mixed/rollback-unreadable-book.pdf', 'unreadable' ) ),
		'actor' => 1,
	)
);
$mixed_rollback_after = $mixed_rollback_store->inspect_session( array( 'schema_version' => 1, 'scan_ref' => $mixed_rollback_scan_ref ) );
$mixed_rollback_session_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$tables['source_scan_sessions']} WHERE scan_fingerprint = %s", hash( 'sha256', $mixed_rollback_scan_ref ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
$mixed_rollback_entry_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['source_scan_entries']} WHERE scan_id = %d", $mixed_rollback_session_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
$mixed_rollback_object_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['source_objects']} WHERE source_id = %d AND locator_fingerprint = %s", (int) $source_row['id'], hash( 'sha256', 'mixed/rollback-book.pdf' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( 'unavailable' === $mixed_rollback_result['state'] && 'prepared' === $mixed_rollback_after['session']['lifecycle_state'] && 1 === $mixed_rollback_after['session']['revision'] && array( 'examined_count' => 0, 'observed_count' => 0, 'finding_count' => 0 ) === $mixed_rollback_after['session']['counts'] && 0 === $mixed_rollback_entry_count && 0 === $mixed_rollback_object_count, 'Concrete mixed discovery rollback retained partial observation, finding, or count state.' );

// Past the last finished scan's second: the stale-baseline rule refuses a session created in the same second as a terminal transition.
$advance_scan_clock();
$rollback_scan_ref = 'scan_v1_disposable_rollback';
$rollback_scan_created = $scan_store->create_session(
	array(
		'schema_version' => 1,
		'scan_ref' => $rollback_scan_ref,
		'source_uuid' => $source_id,
		'source_configuration_generation' => $source_generation,
		'traversal_contract_version' => 1,
		'traversal_policy_fingerprint' => $scan_policy_fingerprint,
		'initial_cursor' => $initial_scan_cursor,
		'actor' => 1,
	)
);
$rollback_scan_store = new Free_Library_Source_Scan_Store(
	new Free_Library_Source_Scan_Rehearsal_Failure_DB( $wpdb, $tables['source_scan_entries'], 2 ),
	$wpdb->prefix,
	array( 'Free_Library_Source_Boundary_Migration', 'verify' ),
	$scan_uuid_factory,
	$scan_clock
);
$rollback_scan_page = $rollback_scan_store->apply_page(
	array(
		'schema_version' => 1,
		'scan_ref' => $rollback_scan_ref,
		'expected_revision' => 1,
		'expected_cursor_fingerprint' => $rollback_scan_created['session']['cursor_fingerprint'],
		'expected_counts' => array( 'examined_count' => 0, 'observed_count' => 0, 'finding_count' => 0 ),
		'next_cursor' => $completed_scan_cursor,
		'observations' => array(
			free_library_source_scan_rehearsal_observation( 'rollback/first.pdf', 10 ),
			free_library_source_scan_rehearsal_observation( 'rollback/second.pdf', 20 ),
		),
		'actor' => 1,
	)
);
free_library_source_registry_rehearsal_require( 'unavailable' === $rollback_scan_page['state'], 'Injected membership failure did not fail the concrete page.' );
$rollback_scan_after = $scan_store->inspect_session( array( 'schema_version' => 1, 'scan_ref' => $rollback_scan_ref ) );
$rollback_object_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['source_objects']} WHERE locator_fingerprint IN (%s, %s)", hash( 'sha256', 'rollback/first.pdf' ), hash( 'sha256', 'rollback/second.pdf' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only tables come from the validated descriptor.
free_library_source_registry_rehearsal_require( 'prepared' === $rollback_scan_after['session']['lifecycle_state'] && 1 === $rollback_scan_after['session']['revision'] && 0 === $rollback_scan_after['session']['counts']['observed_count'] && 0 === $rollback_object_count, 'Concrete page rollback retained partial object, membership, cursor, or count state.' );

// Past the last finished scan's second: the stale-baseline rule refuses a session created in the same second as a terminal transition.
$advance_scan_clock();
$race_scan_ref = 'scan_v1_disposable_race';
$race_scan_created = $scan_store->create_session(
	array(
		'schema_version' => 1,
		'scan_ref' => $race_scan_ref,
		'source_uuid' => $source_id,
		'source_configuration_generation' => $source_generation,
		'traversal_contract_version' => 1,
		'traversal_policy_fingerprint' => $scan_policy_fingerprint,
		'initial_cursor' => $initial_scan_cursor,
		'actor' => 1,
	)
);
$race_page_request = array(
	'schema_version' => 1,
	'scan_ref' => $race_scan_ref,
	'expected_revision' => 1,
	'expected_cursor_fingerprint' => $race_scan_created['session']['cursor_fingerprint'],
	'expected_counts' => array( 'examined_count' => 0, 'observed_count' => 0, 'finding_count' => 0 ),
	'next_cursor' => $completed_scan_cursor,
	'observations' => array( free_library_source_scan_rehearsal_observation( 'race/one-winner.pdf', 77 ) ),
	'actor' => 1,
);
$race_database = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
$race_database->suppress_errors( true );
free_library_source_registry_rehearsal_require( false !== $race_database->query( 'SET SESSION innodb_lock_wait_timeout = 1' ), 'Could not bound the disposable contender lock wait.' );
$race_contender_store = new Free_Library_Source_Scan_Store(
	$race_database,
	$wpdb->prefix,
	array( 'Free_Library_Source_Boundary_Migration', 'verify' ),
	static function (): string { return 'bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb'; },
	$scan_clock
);
$race_contender_result = null;
$race_primary_store = new Free_Library_Source_Scan_Store(
	new Free_Library_Source_Scan_Rehearsal_Contention_DB(
		$wpdb,
		$tables['source_objects'],
		static function () use ( &$race_contender_result, $race_contender_store, $race_page_request ): void {
			$race_contender_result = $race_contender_store->apply_page( $race_page_request );
		}
	),
	$wpdb->prefix,
	array( 'Free_Library_Source_Boundary_Migration', 'verify' ),
	$scan_uuid_factory,
	$scan_clock
);
$race_primary_result = $race_primary_store->apply_page( $race_page_request );
free_library_source_registry_rehearsal_require( 'ok' === $race_primary_result['state'] && is_array( $race_contender_result ) && 'conflict' === $race_contender_result['state'], 'Coordinated source-scan race did not produce one winner and one fail-closed contender.' );
$race_retry_result = $race_contender_store->apply_page( $race_page_request );
$race_session_row = $wpdb->get_row( $wpdb->prepare( "SELECT id, revision, observed_count FROM {$tables['source_scan_sessions']} WHERE scan_fingerprint = %s", hash( 'sha256', $race_scan_ref ) ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
$race_membership_count = is_array( $race_session_row ) ? (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['source_scan_entries']} WHERE scan_id = %d", (int) $race_session_row['id'] ) ) : -1; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
$race_object_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['source_objects']} WHERE source_id = %d AND locator_fingerprint = %s", (int) $source_row['id'], hash( 'sha256', 'race/one-winner.pdf' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( 'ok' === $race_retry_result['state'] && is_array( $race_session_row ) && 2 === (int) $race_session_row['revision'] && 1 === (int) $race_session_row['observed_count'] && 1 === $race_membership_count && 1 === $race_object_count, 'Coordinated source-scan loser retry did not prove one exact committed page without duplicates.' );
$race_scan_completed = $scan_store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $race_scan_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $race_primary_result['session']['cursor_fingerprint'], 'actor' => 1 ) );
free_library_source_registry_rehearsal_require( 'ok' === $race_scan_completed['state'] && 'completed' === $race_scan_completed['session']['lifecycle_state'], 'The raced concrete scan did not complete and release its source claim.' );

// Past the last finished scan's second: the stale-baseline rule refuses a session created in the same second as a terminal transition.
$advance_scan_clock();
$unchanged_scan_ref = 'scan_v1_disposable_unchanged';
$unchanged_scan_created = $scan_store->create_session(
	array(
		'schema_version' => 1,
		'scan_ref' => $unchanged_scan_ref,
		'source_uuid' => $source_id,
		'source_configuration_generation' => $source_generation,
		'traversal_contract_version' => 1,
		'traversal_policy_fingerprint' => $scan_policy_fingerprint,
		'initial_cursor' => $initial_scan_cursor,
		'actor' => 1,
	)
);
$unchanged_observation = free_library_source_scan_rehearsal_observation( 'research/book-000.pdf', 100 );
$unchanged_scan_page = $scan_store->apply_page(
	array(
		'schema_version' => 1,
		'scan_ref' => $unchanged_scan_ref,
		'expected_revision' => 1,
		'expected_cursor_fingerprint' => $unchanged_scan_created['session']['cursor_fingerprint'],
		'expected_counts' => array( 'examined_count' => 0, 'observed_count' => 0, 'finding_count' => 0 ),
		'next_cursor' => $completed_scan_cursor,
		'observations' => array( $unchanged_observation ),
		'actor' => 1,
	)
);
$unchanged_scan_completed = $scan_store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $unchanged_scan_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $unchanged_scan_page['session']['cursor_fingerprint'], 'actor' => 1 ) );
$unchanged_object_revision = (int) $wpdb->get_var( $wpdb->prepare( "SELECT observation_revision FROM {$tables['source_objects']} WHERE source_id = %d AND locator_fingerprint = %s", (int) $source_row['id'], hash( 'sha256', 'research/book-000.pdf' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only tables come from the validated descriptor.
free_library_source_registry_rehearsal_require( 'ok' === $unchanged_scan_completed['state'] && 1 === $unchanged_object_revision && 'current' === $scan_store->review_status( array( 'schema_version' => 1, 'scan_ref' => $unchanged_scan_ref ) )['review_status'], 'Unchanged concrete observation changed revision or failed review.' );

// Past the last finished scan's second: the stale-baseline rule refuses a session created in the same second as a terminal transition.
$advance_scan_clock();
$changed_scan_ref = 'scan_v1_disposable_changed';
$changed_scan_created = $scan_store->create_session( array( 'schema_version' => 1, 'scan_ref' => $changed_scan_ref, 'source_uuid' => $source_id, 'source_configuration_generation' => $source_generation, 'traversal_contract_version' => 1, 'traversal_policy_fingerprint' => $scan_policy_fingerprint, 'initial_cursor' => $initial_scan_cursor, 'actor' => 1 ) );
$changed_scan_page = $scan_store->apply_page( array( 'schema_version' => 1, 'scan_ref' => $changed_scan_ref, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $changed_scan_created['session']['cursor_fingerprint'], 'expected_counts' => array( 'examined_count' => 0, 'observed_count' => 0, 'finding_count' => 0 ), 'next_cursor' => $completed_scan_cursor, 'observations' => array( free_library_source_scan_rehearsal_observation( 'research/book-000.pdf', 1000 ) ), 'actor' => 1 ) );
$changed_scan_completed = $scan_store->complete_session( array( 'schema_version' => 1, 'scan_ref' => $changed_scan_ref, 'expected_revision' => 2, 'expected_cursor_fingerprint' => $changed_scan_page['session']['cursor_fingerprint'], 'actor' => 1 ) );
$changed_object_revision = (int) $wpdb->get_var( $wpdb->prepare( "SELECT observation_revision FROM {$tables['source_objects']} WHERE source_id = %d AND locator_fingerprint = %s", (int) $source_row['id'], hash( 'sha256', 'research/book-000.pdf' ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only tables come from the validated descriptor.
free_library_source_registry_rehearsal_require( 'ok' === $changed_scan_completed['state'] && 2 === $changed_object_revision && 'current' === $scan_store->review_status( array( 'schema_version' => 1, 'scan_ref' => $changed_scan_ref ) )['review_status'] && 'stale' === $scan_store->review_status( array( 'schema_version' => 1, 'scan_ref' => $unchanged_scan_ref ) )['review_status'], 'Changed concrete observation did not increment once or stale the prior review.' );

$source_generation_drifted_for_scan = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['catalogue_sources']} SET configuration_generation = %d WHERE source_uuid = %s", $source_generation + 1, $source_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( 1 === $source_generation_drifted_for_scan && 'stale' === $scan_store->review_status( array( 'schema_version' => 1, 'scan_ref' => $changed_scan_ref ) )['review_status'], 'Concrete source-generation drift did not stale scan review.' );
$source_generation_restored_for_scan = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['catalogue_sources']} SET configuration_generation = %d WHERE source_uuid = %s", $source_generation, $source_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( 1 === $source_generation_restored_for_scan, 'Could not restore source generation after scan review rehearsal.' );

$database = Free_Library_Database::instance();
$items_table = $database->get_table_name( 'items' );
$versions_table = $database->get_table_name( 'item_versions' );
free_library_source_registry_rehearsal_require( is_string( $items_table ) && is_string( $versions_table ), 'Legacy catalogue table names are unavailable.' );
$timestamp = '2026-08-25 14:30:00';
$item_inserted = $wpdb->insert(
	$items_table,
	array(
		'title' => 'Disposable resolver item',
		'slug' => 'disposable-resolver-item',
		'author_id' => 1,
		'status' => 'publish',
		'date_created' => $timestamp,
		'date_modified' => $timestamp,
	)
);
free_library_source_registry_rehearsal_require( 1 === $item_inserted, 'Could not create disposable resolver item.' );
$item_id = (int) $wpdb->insert_id;
$version_ids = array();
foreach ( array( 'source-object', 'managed-blob' ) as $variant ) {
	$version_inserted = $wpdb->insert(
		$versions_table,
		array(
			'item_id' => $item_id,
			'author_id' => 1,
			'file_type' => 'pdf',
			'source_type' => 'local_file',
			'source_value' => 'legacy-placeholder-' . $variant,
			'variant_label' => $variant,
			'readiness_status' => 'processing',
			'date_created' => $timestamp,
		)
	);
	free_library_source_registry_rehearsal_require( 1 === $version_inserted, 'Could not create disposable resolver item version.' );
	$version_ids[] = (int) $wpdb->insert_id;
}

$source_object_id = '55555555-5555-4555-8555-555555555555';
$blob_id = '66666666-6666-4666-8666-666666666666';
$object_inserted = $wpdb->insert(
	$tables['source_objects'],
	array(
		'object_uuid' => $source_object_id,
		'source_id' => (int) $source_row['id'],
		'source_configuration_generation' => $source_generation,
		'identity_kind' => 'source_locator',
		'identity_fingerprint' => hash( 'sha256', 'disposable-source-identity' ),
		'locator_ref' => 'loc_v1_disposable_source_object',
		'locator_fingerprint' => hash( 'sha256', 'disposable-source-locator' ),
		'observation_revision' => 1,
		'observation_state' => 'available',
		'display_name' => 'Disposable resolver source object.pdf',
		'media_type' => 'application/pdf',
		'size_bytes' => 128,
		'first_observed_at' => $timestamp,
		'last_observed_at' => $timestamp,
		'created_at' => $timestamp,
		'updated_at' => $timestamp,
	)
);
free_library_source_registry_rehearsal_require( 1 === $object_inserted, 'Could not create disposable source object.' );
$blob_inserted = $wpdb->insert(
	$tables['managed_blobs'],
	array(
		'blob_uuid' => $blob_id,
		'store_kind' => 'local_private',
		'store_ref' => 'store_v1_disposable',
		'store_ref_fingerprint' => hash( 'sha256', 'disposable-store' ),
		'object_ref' => 'object_v1_disposable',
		'object_ref_fingerprint' => hash( 'sha256', 'disposable-blob-object' ),
		'integrity_algorithm' => 'sha256',
		'integrity_fingerprint' => hash( 'sha256', 'disposable-blob-bytes' ),
		'size_bytes' => 256,
		'media_type' => 'application/pdf',
		'lifecycle_state' => 'available',
		'revision' => 1,
		'created_by' => 1,
		'updated_by' => 1,
		'created_at' => $timestamp,
		'updated_at' => $timestamp,
	)
);
free_library_source_registry_rehearsal_require( 1 === $blob_inserted, 'Could not create disposable managed blob.' );

$source_binding_id = '77777777-7777-4777-8777-777777777777';
$blob_binding_id = '88888888-8888-4888-8888-888888888888';
$source_binding = array(
	'schema_version' => 1,
	'binding_id' => $source_binding_id,
	'binding_revision' => 1,
	'item_id' => $item_id,
	'item_version_id' => $version_ids[0],
	'asset_kind' => 'source_object',
	'source_object_id' => $source_object_id,
	'managed_blob_id' => null,
	'source_configuration_generation' => $source_generation,
	'state' => 'active',
);
$blob_binding = array(
	'schema_version' => 1,
	'binding_id' => $blob_binding_id,
	'binding_revision' => 1,
	'item_id' => $item_id,
	'item_version_id' => $version_ids[1],
	'asset_kind' => 'managed_blob',
	'source_object_id' => null,
	'managed_blob_id' => $blob_id,
	'source_configuration_generation' => null,
	'state' => 'active',
);
foreach ( array( $source_binding, $blob_binding ) as $binding ) {
	$binding_inserted = $wpdb->insert(
		$tables['catalogue_asset_bindings'],
		array(
			'binding_uuid' => $binding['binding_id'],
			'item_id' => $binding['item_id'],
			'item_version_id' => $binding['item_version_id'],
			'asset_kind' => $binding['asset_kind'],
			'source_object_uuid' => $binding['source_object_id'],
			'managed_blob_uuid' => $binding['managed_blob_id'],
			'source_configuration_generation' => $binding['source_configuration_generation'],
			'binding_revision' => $binding['binding_revision'],
			'binding_fingerprint' => free_library_source_registry_rehearsal_binding_fingerprint( $binding ),
			'state' => $binding['state'],
			'created_by' => 1,
			'updated_by' => 1,
			'created_at' => $timestamp,
			'updated_at' => $timestamp,
		)
	);
	free_library_source_registry_rehearsal_require( 1 === $binding_inserted, 'Could not create disposable catalogue asset binding.' );
}

$resolver = new Free_Library_Catalogue_Asset_Resolver( static function (): string { return '2026-08-25 14:31:00'; } );
$source_ref = array(
	'schema_version' => 1,
	'binding_id' => $source_binding_id,
	'binding_revision' => 1,
	'binding_fingerprint' => free_library_source_registry_rehearsal_binding_fingerprint( $source_binding ),
);
$blob_ref = array(
	'schema_version' => 1,
	'binding_id' => $blob_binding_id,
	'binding_revision' => 1,
	'binding_fingerprint' => free_library_source_registry_rehearsal_binding_fingerprint( $blob_binding ),
);
$source_resolution = $resolver->resolve( $source_ref );
free_library_source_registry_rehearsal_require( 'ok' === $source_resolution['state'] && $source_id === $source_resolution['binding']['asset_ref']['source_id'] && $source_generation === $source_resolution['binding']['asset_ref']['source_configuration_generation'], 'Concrete source-object binding resolution failed.' );
free_library_source_registry_rehearsal_require( false === strpos( wp_json_encode( $source_resolution ), 'cfg_v1_' ) && false === strpos( wp_json_encode( $source_resolution ), 'second_library' ), 'Concrete source resolution exposed protected configuration.' );
$blob_resolution = $resolver->resolve( $blob_ref );
free_library_source_registry_rehearsal_require( 'ok' === $blob_resolution['state'] && $blob_id === $blob_resolution['binding']['asset_ref']['blob_id'], 'Concrete managed-blob binding resolution failed.' );

$generation_drifted = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['source_objects']} SET source_configuration_generation = %d WHERE object_uuid = %s", $source_generation + 1, $source_object_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( 1 === $generation_drifted, 'Could not stage disposable generation drift.' );
$drift_resolution = $resolver->resolve( $source_ref );
free_library_source_registry_rehearsal_require( 'conflict' === $drift_resolution['state'] && 'stale_generation' === $drift_resolution['reason_code'], 'Concrete source-generation drift did not fail closed.' );
$generation_restored = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['source_objects']} SET source_configuration_generation = %d WHERE object_uuid = %s", $source_generation, $source_object_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( 1 === $generation_restored, 'Could not restore disposable source generation.' );

$blob_deleting = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['managed_blobs']} SET lifecycle_state = 'deleting' WHERE blob_uuid = %s", $blob_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( 1 === $blob_deleting, 'Could not stage disposable blob deletion.' );
$deleting_resolution = $resolver->resolve( $blob_ref );
free_library_source_registry_rehearsal_require( 'failed' === $deleting_resolution['state'] && 'permanent_failure' === $deleting_resolution['reason_code'], 'Concrete deleting blob did not fail closed.' );

$job_kinds = array_keys( Free_Library_Source_Boundary_Contract::get_schema()['job_contract']['payload_schemas'] );
$job_handlers = array();
foreach ( $job_kinds as $job_kind ) {
	$job_handlers[] = new Free_Library_Durable_Job_Rehearsal_Handler( $job_kind );
}
$job_uuids = array(
	'99999999-9999-4999-8999-999999999991',
	'99999999-9999-4999-8999-999999999992',
	'99999999-9999-4999-8999-999999999993',
	'99999999-9999-4999-8999-999999999994',
	'99999999-9999-4999-8999-999999999995',
	'99999999-9999-4999-8999-999999999996',
);
$lease_tokens = array( str_repeat( 'a', 64 ), str_repeat( 'b', 64 ), str_repeat( 'c', 64 ), str_repeat( 'd', 64 ) );
$job_store = new Free_Library_Durable_Job_Database_Store(
	$wpdb,
	$wpdb->prefix,
	new Free_Library_Durable_Job_Handler_Registry( $job_handlers ),
	array( 'Free_Library_Source_Boundary_Migration', 'verify' ),
	static function () use ( &$job_uuids ): string {
		return (string) array_shift( $job_uuids );
	},
	static function (): string {
		return '2026-08-25 15:00:00';
	},
	static function () use ( &$lease_tokens ): string {
		return (string) array_shift( $lease_tokens );
	}
);

$jobs_before = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['durable_jobs']}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
$drift_command = free_library_durable_job_rehearsal_command(
	'source_discovery',
	3,
	$source_id,
	$source_generation,
	array(
		'schema_version' => 1,
		'scan_id' => 'atomic-source-generation-race',
		'cursor_id' => null,
		'cursor_fingerprint' => null,
		'batch_limit' => 25,
	)
);
$drift_store = new Free_Library_Durable_Job_Database_Store(
	new Free_Library_Durable_Job_Rehearsal_Drift_DB( $wpdb, $tables['catalogue_sources'], $tables['durable_jobs'], $source_id ),
	$wpdb->prefix,
	new Free_Library_Durable_Job_Handler_Registry( $job_handlers ),
	array( 'Free_Library_Source_Boundary_Migration', 'verify' ),
	static function (): string {
		return '99999999-9999-4999-8999-999999999990';
	},
	static function (): string {
		return '2026-08-25 15:00:00';
	}
);
$drift_enqueued = $drift_store->enqueue( $drift_command );
free_library_source_registry_rehearsal_require( 'failed' === $drift_enqueued['state'] && 'stale_generation' === $drift_enqueued['reason_code'] && $jobs_before === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['durable_jobs']}" ), 'Atomic source-generation durable INSERT accepted an interleaved stale command.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
$source_generation_restored = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['catalogue_sources']} SET configuration_generation = %d WHERE source_uuid = %s", $source_generation, $source_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( 1 === $source_generation_restored, 'Could not restore the disposable source generation after the atomic enqueue race.' );
$discovery_command = free_library_durable_job_rehearsal_command(
	'source_discovery',
	3,
	$source_id,
	$source_generation,
	array(
		'schema_version' => 1,
		'scan_id' => 'disposable-scan',
		'cursor_id' => null,
		'cursor_fingerprint' => null,
		'batch_limit' => 25,
	)
);
$discovery_enqueued = $job_store->enqueue( $discovery_command );
free_library_source_registry_rehearsal_require( 'ok' === $discovery_enqueued['state'] && 'accepted' === $discovery_enqueued['reason_code'] && $source_id === $discovery_enqueued['job_envelope']['command']['source_id'] && 1 === $discovery_enqueued['job_envelope']['revision'], 'Concrete source-bound durable enqueue failed.' );
free_library_source_registry_rehearsal_require( false === strpos( wp_json_encode( $discovery_enqueued ), '"source_id":' . (int) $source_row['id'] ), 'Concrete durable result exposed its numeric source relation.' );
$discovery_row = $wpdb->get_row( $wpdb->prepare( "SELECT source_id, source_configuration_generation, state, revision, attempt, max_attempts, checkpoint_revision, completed_units, available_at, payload, created_at, updated_at FROM {$tables['durable_jobs']} WHERE job_uuid = %s", $discovery_enqueued['job_envelope']['job_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( is_array( $discovery_row ) && (int) $source_row['id'] === (int) $discovery_row['source_id'] && $source_generation === (int) $discovery_row['source_configuration_generation'] && 'queued' === $discovery_row['state'] && 1 === (int) $discovery_row['revision'] && 0 === (int) $discovery_row['attempt'] && 3 === (int) $discovery_row['max_attempts'] && 0 === (int) $discovery_row['checkpoint_revision'] && 0 === (int) $discovery_row['completed_units'] && '2026-08-25 15:00:00' === $discovery_row['available_at'] && '2026-08-25 15:00:00' === $discovery_row['created_at'] && '2026-08-25 15:00:00' === $discovery_row['updated_at'], 'Concrete durable INSERT did not persist the exact initial row.' );
$discovery_inspected = $job_store->inspect( array( 'schema_version' => 1, 'job_id' => $discovery_enqueued['job_envelope']['job_id'], 'expected_revision' => 1 ) );
free_library_source_registry_rehearsal_require( 'ok' === $discovery_inspected['state'] && $source_id === $discovery_inspected['job_envelope']['command']['source_id'], 'Concrete durable inspect did not reproject the source UUID.' );
$discovery_conflict = $job_store->inspect( array( 'schema_version' => 1, 'job_id' => $discovery_enqueued['job_envelope']['job_id'], 'expected_revision' => 2 ) );
free_library_source_registry_rehearsal_require( 'conflict' === $discovery_conflict['state'] && null === $discovery_conflict['job_envelope'], 'Concrete durable inspect did not enforce the exact revision.' );
$discovery_reused = $job_store->enqueue( $discovery_command );
free_library_source_registry_rehearsal_require( 'ok' === $discovery_reused['state'] && $discovery_enqueued['job_envelope']['job_id'] === $discovery_reused['job_envelope']['job_id'] && $jobs_before + 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['durable_jobs']}" ), 'Concrete idempotent durable enqueue did not reuse exactly one row.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.

$discovery_claimed = $job_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( '1', 64 ), 'kinds' => array( 'source_discovery' ), 'limit' => 1, 'lease_seconds' => 30 ) );
free_library_source_registry_rehearsal_require( 'ok' === $discovery_claimed['state'] && 'accepted' === $discovery_claimed['reason_code'] && 1 === count( $discovery_claimed['jobs'] ) && str_repeat( 'a', 64 ) === $discovery_claimed['jobs'][0]['lease_token'] && 2 === $discovery_claimed['jobs'][0]['job_envelope']['revision'] && 1 === $discovery_claimed['jobs'][0]['job_envelope']['attempt'], 'Concrete source-bound claim did not return one exact transient lease.' );
$discovery_claim_row = $wpdb->get_row( $wpdb->prepare( "SELECT state, revision, attempt, lease_owner_fingerprint, lease_token_fingerprint, lease_expires_at FROM {$tables['durable_jobs']} WHERE job_uuid = %s", $discovery_enqueued['job_envelope']['job_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( is_array( $discovery_claim_row ) && 'leased' === $discovery_claim_row['state'] && 2 === (int) $discovery_claim_row['revision'] && 1 === (int) $discovery_claim_row['attempt'] && str_repeat( '1', 64 ) === $discovery_claim_row['lease_owner_fingerprint'] && hash( 'sha256', str_repeat( 'a', 64 ) ) === $discovery_claim_row['lease_token_fingerprint'] && '2026-08-25 15:00:30' === $discovery_claim_row['lease_expires_at'], 'Concrete claim did not persist only the lease-token fingerprint and exact server lease facts.' );
$discovery_claim = $discovery_claimed['jobs'][0];
$discovery_checkpoint = $job_store->checkpoint(
	array( 'schema_version' => 1, 'job_id' => $discovery_claim['job_envelope']['job_id'], 'lease_token' => $discovery_claim['lease_token'], 'expected_revision' => 2, 'checkpoint_revision' => 0 ),
	array( 'schema_version' => 1, 'expected_checkpoint_revision' => 0, 'next_checkpoint_revision' => 1, 'cursor_id' => 'disposable-cursor', 'cursor_fingerprint' => hash( 'sha256', 'disposable-cursor' ), 'counts' => array( 'completed_units' => 1, 'total_units' => 2 ) )
);
free_library_source_registry_rehearsal_require( 'ok' === $discovery_checkpoint['state'] && 3 === $discovery_checkpoint['job_envelope']['revision'] && 1 === $discovery_checkpoint['job_envelope']['checkpoint_revision'] && 1 === $discovery_checkpoint['job_envelope']['completed_units'] && 2 === $discovery_checkpoint['job_envelope']['total_units'], 'Concrete checkpoint did not persist canonical resumable progress.' );
$discovery_completed = $job_store->complete(
	array( 'schema_version' => 1, 'job_id' => $discovery_claim['job_envelope']['job_id'], 'lease_token' => $discovery_claim['lease_token'], 'expected_revision' => 3, 'checkpoint_revision' => 1 ),
	array( 'schema_version' => 1, 'reason_code' => 'accepted', 'counts' => array( 'completed_units' => 2, 'total_units' => 2 ) )
);
free_library_source_registry_rehearsal_require( 'ok' === $discovery_completed['state'] && 'succeeded' === $discovery_completed['job_envelope']['state'] && 4 === $discovery_completed['job_envelope']['revision'] && 2 === $discovery_completed['job_envelope']['completed_units'] && 2 === $discovery_completed['job_envelope']['total_units'] && null === $discovery_completed['job_envelope']['lease_token_fingerprint'] && 'accepted' === $discovery_completed['job_envelope']['result']['reason_code'], 'Concrete completion did not persist and reproject the exact counts-only terminal result.' );

$claim_drift_payload = $discovery_command['payload'];
$claim_drift_payload['scan_id'] = 'claim-generation-drift';
$claim_drift_command = free_library_durable_job_rehearsal_command( 'source_discovery', 3, $source_id, $source_generation, $claim_drift_payload );
$claim_drift_enqueued = $job_store->enqueue( $claim_drift_command );
free_library_source_registry_rehearsal_require( 'ok' === $claim_drift_enqueued['state'] && $jobs_before + 2 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['durable_jobs']}" ), 'Could not enqueue the claim-generation rehearsal row.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.

$cleanup_command = free_library_durable_job_rehearsal_command(
	'blob_cleanup',
	2,
	null,
	null,
	array( 'schema_version' => 1, 'blob_id' => $blob_id, 'expected_blob_revision' => 1 )
);
$cleanup_enqueued = $job_store->enqueue( $cleanup_command );
free_library_source_registry_rehearsal_require( 'ok' === $cleanup_enqueued['state'] && null === $cleanup_enqueued['job_envelope']['command']['source_id'] && $jobs_before + 3 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['durable_jobs']}" ), 'Concrete source-free durable enqueue failed.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
$cleanup_claimed = $job_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( '2', 64 ), 'kinds' => array( 'blob_cleanup' ), 'limit' => 1, 'lease_seconds' => 30 ) );
free_library_source_registry_rehearsal_require( 'ok' === $cleanup_claimed['state'] && 1 === count( $cleanup_claimed['jobs'] ) && str_repeat( 'b', 64 ) === $cleanup_claimed['jobs'][0]['lease_token'], 'Concrete source-free claim failed.' );
$cleanup_claim = $cleanup_claimed['jobs'][0];
$cleanup_retried = $job_store->retry(
	array( 'schema_version' => 1, 'job_id' => $cleanup_claim['job_envelope']['job_id'], 'lease_token' => $cleanup_claim['lease_token'], 'expected_revision' => 2, 'checkpoint_revision' => 0 ),
	array( 'schema_version' => 1, 'reason_code' => 'transient_failure', 'delay_seconds' => 1, 'expected_attempt' => 1, 'error_fingerprint' => str_repeat( '3', 64 ) )
);
free_library_source_registry_rehearsal_require( 'ok' === $cleanup_retried['state'] && 'retry_wait' === $cleanup_retried['job_envelope']['state'] && 3 === $cleanup_retried['job_envelope']['revision'] && '2026-08-25 15:00:01' === $cleanup_retried['job_envelope']['available_at'], 'Concrete retry did not schedule the exact server-owned delay.' );
$advanced_lease_tokens = array( str_repeat( 'e', 64 ) );
$advanced_job_store = new Free_Library_Durable_Job_Database_Store(
	$wpdb,
	$wpdb->prefix,
	new Free_Library_Durable_Job_Handler_Registry( $job_handlers ),
	array( 'Free_Library_Source_Boundary_Migration', 'verify' ),
	static function (): string { return '99999999-9999-4999-8999-999999999997'; },
	static function (): string { return '2026-08-25 15:00:02'; },
	static function () use ( &$advanced_lease_tokens ): string { return (string) array_shift( $advanced_lease_tokens ); }
);
$cleanup_reclaimed = $advanced_job_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( '4', 64 ), 'kinds' => array( 'blob_cleanup' ), 'limit' => 1, 'lease_seconds' => 30 ) );
free_library_source_registry_rehearsal_require( 'ok' === $cleanup_reclaimed['state'] && 1 === count( $cleanup_reclaimed['jobs'] ) && 2 === $cleanup_reclaimed['jobs'][0]['job_envelope']['attempt'] && null === $cleanup_reclaimed['jobs'][0]['job_envelope']['reason_code'], 'Concrete retry reclaim did not increment attempt and clear transient error state.' );
$cleanup_reclaim = $cleanup_reclaimed['jobs'][0];
$cleanup_failed = $advanced_job_store->fail(
	array( 'schema_version' => 1, 'job_id' => $cleanup_reclaim['job_envelope']['job_id'], 'lease_token' => $cleanup_reclaim['lease_token'], 'expected_revision' => 4, 'checkpoint_revision' => 0 ),
	array( 'schema_version' => 1, 'reason_code' => 'permanent_failure', 'error_fingerprint' => str_repeat( '5', 64 ) )
);
free_library_source_registry_rehearsal_require( 'ok' === $cleanup_failed['state'] && 'failed' === $cleanup_failed['job_envelope']['state'] && 5 === $cleanup_failed['job_envelope']['revision'] && null === $cleanup_failed['job_envelope']['lease_token_fingerprint'], 'Concrete terminal failure did not enforce the exact re-lease reference.' );

$source_generation_advanced = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['catalogue_sources']} SET configuration_generation = %d WHERE source_uuid = %s", $source_generation + 1, $source_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( 1 === $source_generation_advanced, 'Could not stage disposable source drift before claim.' );
$claim_drift_inspected = $job_store->inspect( array( 'schema_version' => 1, 'job_id' => $claim_drift_enqueued['job_envelope']['job_id'], 'expected_revision' => 1 ) );
free_library_source_registry_rehearsal_require( 'ok' === $claim_drift_inspected['state'] && $source_generation === $claim_drift_inspected['job_envelope']['command']['source_configuration_generation'] && $source_id === $claim_drift_inspected['job_envelope']['command']['source_id'], 'Concrete inspect did not preserve a drifted job\'s stored command generation.' );
$claim_drifted = $job_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( '6', 64 ), 'kinds' => array( 'source_discovery' ), 'limit' => 1, 'lease_seconds' => 30 ) );
free_library_source_registry_rehearsal_require( 'ok' === $claim_drifted['state'] && 'not_found' === $claim_drifted['reason_code'] && array() === $claim_drifted['jobs'], 'Concrete drifted claim returned execution authority.' );
$claim_drift_row = $wpdb->get_row( $wpdb->prepare( "SELECT state, revision, reason_code, error_fingerprint, terminal_at FROM {$tables['durable_jobs']} WHERE job_uuid = %s", $claim_drift_enqueued['job_envelope']['job_id'] ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( is_array( $claim_drift_row ) && 'quarantined' === $claim_drift_row['state'] && 2 === (int) $claim_drift_row['revision'] && 'stale_generation' === $claim_drift_row['reason_code'] && null === $claim_drift_row['error_fingerprint'] && '2026-08-25 15:00:00' === $claim_drift_row['terminal_at'], 'Concrete claim did not atomically quarantine source-generation drift.' );
$source_generation_restored_after_claim = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['catalogue_sources']} SET configuration_generation = %d WHERE source_uuid = %s", $source_generation, $source_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( 1 === $source_generation_restored_after_claim, 'Could not restore disposable source generation after claim rehearsal.' );

$cancellation_job_uuids = array(
	'88888888-8888-4888-8888-888888888891',
	'88888888-8888-4888-8888-888888888892',
	'88888888-8888-4888-8888-888888888893',
	'88888888-8888-4888-8888-888888888894',
	'88888888-8888-4888-8888-888888888895',
	'88888888-8888-4888-8888-888888888896',
);
$cancellation_lease_tokens = array(
	str_repeat( '1', 64 ),
	str_repeat( '2', 64 ),
	str_repeat( '3', 64 ),
	str_repeat( '4', 64 ),
	str_repeat( '5', 64 ),
	str_repeat( '6', 64 ),
);
$cancellation_store = new Free_Library_Durable_Job_Database_Store(
	$wpdb,
	$wpdb->prefix,
	new Free_Library_Durable_Job_Handler_Registry( $job_handlers ),
	array( 'Free_Library_Source_Boundary_Migration', 'verify' ),
	static function () use ( &$cancellation_job_uuids ): string { return (string) array_shift( $cancellation_job_uuids ); },
	static function (): string { return '2026-08-25 15:10:00'; },
	static function () use ( &$cancellation_lease_tokens ): string { return (string) array_shift( $cancellation_lease_tokens ); }
);
$cleanup_command_for = static function ( string $suffix, int $max_attempts ) use ( $blob_id ): array {
	return free_library_durable_job_rehearsal_command(
		'blob_cleanup',
		$max_attempts,
		null,
		null,
		array( 'schema_version' => 1, 'blob_id' => $blob_id . '-' . $suffix, 'expected_blob_revision' => 1 )
	);
};

$queued_cancel_enqueued = $cancellation_store->enqueue( $cleanup_command_for( 'queued-cancel', 2 ) );
$queued_cancelled = $cancellation_store->request_cancel(
	array( 'schema_version' => 1, 'job_id' => $queued_cancel_enqueued['job_envelope']['job_id'], 'expected_revision' => 1 ),
	array( 'schema_version' => 1, 'reason_code' => 'cancelled' )
);
free_library_source_registry_rehearsal_require( 'ok' === $queued_cancelled['state'] && 'cancelled' === $queued_cancelled['job_envelope']['state'] && 2 === $queued_cancelled['job_envelope']['revision'] && '2026-08-25 15:10:00' === $queued_cancelled['job_envelope']['cancel_requested_at'] && $queued_cancelled['job_envelope']['cancel_requested_at'] === $queued_cancelled['job_envelope']['terminal_at'], 'Concrete queued cancellation did not terminalize the exact unleased revision.' );

$ack_cancel_enqueued = $cancellation_store->enqueue( $cleanup_command_for( 'leased-cancel', 2 ) );
$ack_cancel_claimed = $cancellation_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( '7', 64 ), 'kinds' => array( 'blob_cleanup' ), 'limit' => 1, 'lease_seconds' => 30 ) );
free_library_source_registry_rehearsal_require( 'ok' === $ack_cancel_claimed['state'] && 1 === count( $ack_cancel_claimed['jobs'] ) && $ack_cancel_enqueued['job_envelope']['job_id'] === $ack_cancel_claimed['jobs'][0]['job_envelope']['job_id'], 'Concrete leased-cancellation fixture did not acquire its exact job.' );
$ack_cancel_claim = $ack_cancel_claimed['jobs'][0];
$ack_cancel_ref = array( 'schema_version' => 1, 'job_id' => $ack_cancel_claim['job_envelope']['job_id'], 'lease_token' => $ack_cancel_claim['lease_token'], 'expected_revision' => 2, 'checkpoint_revision' => 0 );
$ack_cancel_requested = $cancellation_store->request_cancel(
	array( 'schema_version' => 1, 'job_id' => $ack_cancel_ref['job_id'], 'expected_revision' => 2 ),
	array( 'schema_version' => 1, 'reason_code' => 'cancelled' )
);
free_library_source_registry_rehearsal_require( 'ok' === $ack_cancel_requested['state'] && 'leased' === $ack_cancel_requested['job_envelope']['state'] && 3 === $ack_cancel_requested['job_envelope']['revision'] && null === $ack_cancel_requested['job_envelope']['reason_code'] && hash( 'sha256', $ack_cancel_ref['lease_token'] ) === $ack_cancel_requested['job_envelope']['lease_token_fingerprint'], 'Concrete leased cancellation did not stale the worker while retaining its lease.' );
$cancelled_completion = $cancellation_store->complete( $ack_cancel_ref, array( 'schema_version' => 1, 'reason_code' => 'accepted', 'counts' => array( 'completed_units' => 0 ) ) );
free_library_source_registry_rehearsal_require( 'conflict' === $cancelled_completion['state'], 'A stale completion overrode a concrete cancellation request.' );
$ack_cancel_latest = $cancellation_store->inspect( array( 'schema_version' => 1, 'job_id' => $ack_cancel_ref['job_id'], 'expected_revision' => 3 ) );
free_library_source_registry_rehearsal_require( 'ok' === $ack_cancel_latest['state'] && null !== $ack_cancel_latest['job_envelope']['cancel_requested_at'], 'Concrete cancellation could not be reread for acknowledgement.' );
$ack_cancelled = $cancellation_store->acknowledge_cancel(
	array( 'schema_version' => 1, 'job_id' => $ack_cancel_ref['job_id'], 'lease_token' => $ack_cancel_ref['lease_token'], 'expected_revision' => 3, 'checkpoint_revision' => 0 ),
	array( 'schema_version' => 1, 'reason_code' => 'cancelled' )
);
free_library_source_registry_rehearsal_require( 'ok' === $ack_cancelled['state'] && 'cancelled' === $ack_cancelled['job_envelope']['state'] && 4 === $ack_cancelled['job_envelope']['revision'] && null === $ack_cancelled['job_envelope']['lease_token_fingerprint'] && $ack_cancel_requested['job_envelope']['cancel_requested_at'] === $ack_cancelled['job_envelope']['cancel_requested_at'], 'Concrete cancellation acknowledgement did not preserve request time and clear the lease.' );

$recovery_retry_enqueued = $cancellation_store->enqueue( $cleanup_command_for( 'recover-retry', 2 ) );
$recovery_cancel_enqueued = $cancellation_store->enqueue( $cleanup_command_for( 'recover-cancel', 2 ) );
$recovery_fail_enqueued = $cancellation_store->enqueue( $cleanup_command_for( 'recover-fail', 1 ) );
$recovery_blob_claimed = $cancellation_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( '8', 64 ), 'kinds' => array( 'blob_cleanup' ), 'limit' => 3, 'lease_seconds' => 30 ) );
free_library_source_registry_rehearsal_require( 'ok' === $recovery_blob_claimed['state'] && 3 === count( $recovery_blob_claimed['jobs'] ), 'Concrete recovery fixtures did not acquire their ordered leases.' );
$recovery_cancel_requested = $cancellation_store->request_cancel(
	array( 'schema_version' => 1, 'job_id' => $recovery_cancel_enqueued['job_envelope']['job_id'], 'expected_revision' => 2 ),
	array( 'schema_version' => 1, 'reason_code' => 'cancelled' )
);
free_library_source_registry_rehearsal_require( 'ok' === $recovery_cancel_requested['state'] && 3 === $recovery_cancel_requested['job_envelope']['revision'], 'Concrete recovery cancellation request did not retain the leased job.' );

$recovery_source_command = free_library_durable_job_rehearsal_command(
	'source_observation',
	2,
	$source_id,
	$source_generation,
	array( 'schema_version' => 1, 'source_object_id' => $source_object_id, 'expected_observation_revision' => 1 )
);
$recovery_source_enqueued = $cancellation_store->enqueue( $recovery_source_command );
$recovery_source_claimed = $cancellation_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( '9', 64 ), 'kinds' => array( 'source_observation' ), 'limit' => 1, 'lease_seconds' => 30 ) );
free_library_source_registry_rehearsal_require( 'ok' === $recovery_source_claimed['state'] && 1 === count( $recovery_source_claimed['jobs'] ), 'Concrete source-bound recovery fixture did not acquire its lease.' );
$recovery_source_drifted = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['catalogue_sources']} SET configuration_generation = %d WHERE source_uuid = %s", $source_generation + 1, $source_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( 1 === $recovery_source_drifted, 'Could not stage source drift before concrete lease recovery.' );

$recovery_store = new Free_Library_Durable_Job_Database_Store(
	$wpdb,
	$wpdb->prefix,
	new Free_Library_Durable_Job_Handler_Registry( $job_handlers ),
	array( 'Free_Library_Source_Boundary_Migration', 'verify' ),
	static function (): string { return '77777777-7777-4777-8777-777777777777'; },
	static function (): string { return '2026-08-25 15:10:30'; },
	static function () use ( &$cancellation_lease_tokens ): string { return (string) array_shift( $cancellation_lease_tokens ); }
);
$recovered = $recovery_store->recover_expired_leases( array( 'schema_version' => 1, 'kinds' => array( 'blob_cleanup', 'source_observation' ), 'limit' => 4 ) );
free_library_source_registry_rehearsal_require( 'ok' === $recovered['state'] && 'accepted' === $recovered['reason_code'] && 2 === $recovered['retried'] && 1 === $recovered['cancelled'] && 1 === $recovered['failed'], 'Concrete expired-lease recovery did not apply its exact retry/cancel/fail outcomes at the expiry boundary.' );
$recovery_retry_inspected = $recovery_store->inspect( array( 'schema_version' => 1, 'job_id' => $recovery_retry_enqueued['job_envelope']['job_id'], 'expected_revision' => 3 ) );
$recovery_cancel_inspected = $recovery_store->inspect( array( 'schema_version' => 1, 'job_id' => $recovery_cancel_enqueued['job_envelope']['job_id'], 'expected_revision' => 4 ) );
$recovery_fail_inspected = $recovery_store->inspect( array( 'schema_version' => 1, 'job_id' => $recovery_fail_enqueued['job_envelope']['job_id'], 'expected_revision' => 3 ) );
$recovery_source_inspected = $recovery_store->inspect( array( 'schema_version' => 1, 'job_id' => $recovery_source_enqueued['job_envelope']['job_id'], 'expected_revision' => 3 ) );
free_library_source_registry_rehearsal_require( 'retry_wait' === $recovery_retry_inspected['job_envelope']['state'] && 'transient_failure' === $recovery_retry_inspected['job_envelope']['reason_code'] && null === $recovery_retry_inspected['job_envelope']['error_fingerprint'] && 'cancelled' === $recovery_cancel_inspected['job_envelope']['state'] && 'failed' === $recovery_fail_inspected['job_envelope']['state'] && 'retry_wait' === $recovery_source_inspected['job_envelope']['state'] && $source_generation === $recovery_source_inspected['job_envelope']['command']['source_configuration_generation'], 'Concrete recovery postconditions did not preserve exact state, reasons, redaction, or stored source generation.' );
$recovered_source_claim = $recovery_store->claim( array( 'schema_version' => 1, 'worker_fingerprint' => str_repeat( 'a', 64 ), 'kinds' => array( 'source_observation' ), 'limit' => 1, 'lease_seconds' => 30 ) );
free_library_source_registry_rehearsal_require( 'ok' === $recovered_source_claim['state'] && 'not_found' === $recovered_source_claim['reason_code'] && array() === $recovered_source_claim['jobs'], 'Concrete claim returned authority after recovery exposed source-generation drift.' );
$recovered_source_quarantined = $recovery_store->inspect( array( 'schema_version' => 1, 'job_id' => $recovery_source_enqueued['job_envelope']['job_id'], 'expected_revision' => 4 ) );
free_library_source_registry_rehearsal_require( 'ok' === $recovered_source_quarantined['state'] && 'quarantined' === $recovered_source_quarantined['job_envelope']['state'] && 'stale_generation' === $recovered_source_quarantined['job_envelope']['reason_code'], 'Post-recovery claim did not own the source-drift quarantine.' );
$recovery_source_restored = $wpdb->query( $wpdb->prepare( "UPDATE {$tables['catalogue_sources']} SET configuration_generation = %d WHERE source_uuid = %s", $source_generation, $source_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.
free_library_source_registry_rehearsal_require( 1 === $recovery_source_restored, 'Could not restore source generation after recovery rehearsal.' );
$recovery_empty = $recovery_store->recover_expired_leases( array( 'schema_version' => 1, 'kinds' => array( 'blob_cleanup', 'source_observation' ), 'limit' => 4 ) );
free_library_source_registry_rehearsal_require( 'ok' === $recovery_empty['state'] && 'not_found' === $recovery_empty['reason_code'] && 0 === $recovery_empty['retried'] && 0 === $recovery_empty['cancelled'] && 0 === $recovery_empty['failed'], 'Concrete recovery did not return its exact empty-batch result.' );

$stale_command = free_library_durable_job_rehearsal_command( 'source_discovery', 3, $source_id, $source_generation + 1, $discovery_command['payload'] );
$stale_job = $job_store->enqueue( $stale_command );
free_library_source_registry_rehearsal_require( 'failed' === $stale_job['state'] && 'stale_generation' === $stale_job['reason_code'] && $jobs_before + 9 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['durable_jobs']}" ), 'Concrete stale-generation enqueue did not fail without a row.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable test-only table comes from the validated descriptor.

fwrite( STDOUT, "Concrete source-registry, asset-resolution, and complete durable-job store composition rehearsal passed.\n" );

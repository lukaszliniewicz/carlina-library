<?php
/**
 * Protected create/read/update owner for catalogue source registrations.
 *
 * This service is intentionally transport-free. It coordinates the immutable
 * configuration and secret stores inside one database transaction, then moves
 * the source row with an exact revision CAS. It never scans a source, opens
 * bytes, invokes a provider, or exposes protected references in its results.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Transaction_State', false ) ) {
	require_once __DIR__ . '/class-free-library-transaction-state.php';
}


/** Coordinates protected catalogue-source registration and updates. */
final class Free_Library_Source_Registry {
	/** Schema version of source-operation result envelopes. */
	const RESULT_SCHEMA_VERSION = 1;
	/** Source-boundary schema required by this registry. */
	const SOURCE_SCHEMA_VERSION = 14;
	/** Schema version of immutable configuration records. */
	const CONFIGURATION_SCHEMA_VERSION = 1;
	/** Maximum number of sources returned by one bounded list read. */
	const MAX_LIST_SOURCES = 1000;

	/** Protected configuration-store port.
	 *
	 * @var object
	 */
	private $configuration_store;

	/** Protected secret-store port.
	 *
	 * @var object
	 */
	private $secret_store;

	/** Factory used to produce source UUIDs.
	 *
	 * @var callable
	 */
	private $uuid_factory;

	/** Whether the last read of a source row found that there is none.
	 *
	 * @var bool
	 */
	private $row_missing = false;

	/** Clock used to produce source timestamps.
	 *
	 * @var callable
	 */
	private $clock;

	/** Optional read-only source-schema verifier.
	 *
	 * @var callable|null
	 */
	private $schema_verifier;

	/** Whether a rollback attempt left its outcome unconfirmed.
	 *
	 * @var bool
	 */
	private $rollback_unconfirmed = false;

	/**
	 * The two stores are deliberately accepted as internal ports rather than
	 * constructed here. Runtime composition supplies the concrete protected
	 * stores; focused tests can supply transaction-aware fakes.
	 *
	 * Construct the registry with its protected stores and optional providers.
	 *
	 * @param mixed         $configuration_store Must expose insert() and read().
	 * @param mixed         $secret_store Must expose create(), inspect(), resolve(), rotate(), and revoke().
	 * @param callable|null $uuid_factory Returns a lowercase RFC-4122 UUID v4.
	 * @param callable|null $clock Returns UTC `Y-m-d H:i:s`.
	 * @param callable|null $schema_verifier Testable read-only source-schema proof.
	 * @throws InvalidArgumentException If either store is not an object or lacks a required method.
	 */
	public function __construct( $configuration_store, $secret_store, $uuid_factory = null, $clock = null, $schema_verifier = null ) {
		if ( ! is_object( $configuration_store ) || ! method_exists( $configuration_store, 'insert' ) || ! method_exists( $configuration_store, 'read' ) ) {
			throw new InvalidArgumentException( 'Invalid source configuration store.' );
		}
		if ( ! is_object( $secret_store ) ) {
			throw new InvalidArgumentException( 'Invalid source secret store.' );
		}
		foreach ( array( 'create', 'inspect', 'resolve', 'rotate', 'revoke' ) as $method ) {
			if ( ! method_exists( $secret_store, $method ) ) {
				throw new InvalidArgumentException( 'Invalid source secret store.' );
			}
		}
		$this->configuration_store = $configuration_store;
		$this->secret_store        = $secret_store;
		$this->uuid_factory        = is_callable( $uuid_factory ) ? $uuid_factory : static function (): string {
			$bytes    = random_bytes( 16 );
			$bytes[6] = chr( ( ord( $bytes[6] ) & 0x0f ) | 0x40 );
			$bytes[8] = chr( ( ord( $bytes[8] ) & 0x3f ) | 0x80 );
			$hex      = bin2hex( $bytes );
			return substr( $hex, 0, 8 ) . '-' . substr( $hex, 8, 4 ) . '-' . substr( $hex, 12, 4 ) . '-' . substr( $hex, 16, 4 ) . '-' . substr( $hex, 20 );
		};
		$this->clock               = is_callable( $clock ) ? $clock : static function (): string {
			return gmdate( 'Y-m-d H:i:s' );
		};
		$this->schema_verifier     = is_callable( $schema_verifier ) ? $schema_verifier : null;
	}

	/**
	 * Create one source, its first immutable configuration, and optional secret.
	 *
	 * @param array<string,mixed> $command Creation request with actor, configuration, credential, enabled state, label, schema version, and source type.
	 * @return array<string,mixed> Source-operation result.
	 */
	public function create( array $command ): array {
		$validated = self::validate_create_command( $command );
		if ( null === $validated ) {
			return self::failure( 'create', 'failed', 'invalid_command' );
		}
		$ready = $this->schema_ready( 'create' );
		if ( null !== $ready ) {
			return $ready;
		}
		$table = self::source_table();
		if ( null === $table || ! $this->database_available() ) {
			return self::failure( 'create', 'unavailable', 'database_unavailable' );
		}
		$source_uuid = $this->new_uuid();
		$timestamp   = $this->now();
		if ( null === $source_uuid || null === $timestamp ) {
			return self::failure( 'create', 'unavailable', 'dependency_unavailable' );
		}

		if ( ! $this->begin_transaction() ) {
			return self::failure( 'create', 'unavailable', 'database_unavailable' );
		}
		try {
			$configuration = $this->configuration_insert(
				array(
					'actor'                        => $validated['actor'],
					'configuration_generation'     => 1,
					'configuration_schema_version' => self::CONFIGURATION_SCHEMA_VERSION,
					'payload'                      => $validated['configuration'],
					'source_type'                  => $validated['source_type'],
					'source_uuid'                  => $source_uuid,
				)
			);
			if ( null === $configuration ) {
				return $this->abort( 'create', 'dependency_unavailable', 'unavailable' );
			}

			$credential_ref = null;
			if ( null !== $validated['credential'] ) {
				$secret = $this->secret_call(
					'create',
					array( $source_uuid, $validated['credential']['secret_kind'], $validated['credential']['plaintext'], $validated['actor'] )
				);
				if ( null === $secret || ! self::valid_secret_success( $secret, 'create' ) ) {
					return $this->abort( 'create', 'dependency_unavailable', 'unavailable' );
				}
				$credential_ref = $secret['secret_ref'];
			}

			$expected = array(
				'source_uuid'              => $source_uuid,
				'source_type'              => $validated['source_type'],
				'label'                    => $validated['label'],
				'enabled'                  => $validated['enabled'] ? 1 : 0,
				'configuration_ref'        => $configuration['configuration_ref'],
				'credential_ref'           => $credential_ref,
				'configuration_generation' => 1,
				'readiness_state'          => $validated['enabled'] ? 'unavailable' : 'disabled',
				'readiness_code'           => $validated['enabled'] ? 'not_ready' : null,
				'cursor_ref'               => null,
				'cursor_fingerprint'       => null,
				'revision'                 => 1,
				'created_by'               => $validated['actor'],
				'updated_by'               => $validated['actor'],
				'created_at'               => $timestamp,
				'updated_at'               => $timestamp,
			);
			$this->insert_source_row( $table, $expected );
			$readback = $this->read_source_row( $source_uuid, true );
			if ( null === $readback || ! self::rows_match( $readback, $expected ) ) {
				return $this->abort( 'create', 'conflict', 'conflict' );
			}
			return $this->commit_and_report( 'create', $expected, 'ok' );
		} catch ( Throwable $exception ) {
			return $this->abort( 'create', 'database_unavailable', 'unavailable' );
		}
	}

	/**
	 * Read one source through an explicitly redacted protected descriptor.
	 *
	 * @param array<string,mixed> $command Exact actor/schema/source locator.
	 * @return array<string,mixed> Source-operation result.
	 */
	public function read( array $command ): array {
		if ( ! self::exact_keys( $command, array( 'actor', 'schema_version', 'source_id' ) ) || ! is_int( $command['actor'] ) || $command['actor'] < 1 || self::RESULT_SCHEMA_VERSION !== $command['schema_version'] || ! self::valid_uuid( $command['source_id'] ) ) {
			return self::failure( 'read', 'failed', 'invalid_command' );
		}
		$ready = $this->schema_ready( 'read' );
		if ( null !== $ready ) {
			return $ready;
		}
		$row = $this->read_source_row( $command['source_id'], false );
		if ( null === $row ) {
			return $this->no_row( 'read' );
		}
		return self::success( 'read', 'ok', $row );
	}

	/**
	 * Read one current source together with its decoded immutable configuration payload.
	 *
	 * Trusted in-process use only; the result is never transport projected.
	 *
	 * @param array<string,mixed> $command Exact schema/source locator.
	 * @return array<string,mixed> Source-operation result with decoded configuration.
	 */
	public function read_configuration( array $command ): array {
		if ( ! self::exact_keys( $command, array( 'schema_version', 'source_id' ) ) || self::RESULT_SCHEMA_VERSION !== $command['schema_version'] || ! self::valid_uuid( $command['source_id'] ) ) {
			return self::failure( 'read_configuration', 'failed', 'invalid_command' );
		}
		$ready = $this->schema_ready( 'read_configuration' );
		if ( null !== $ready ) {
			return $ready;
		}
		$row = $this->read_source_row( $command['source_id'], false );
		if ( null === $row ) {
			return $this->no_row( 'read_configuration' );
		}
		$configuration = $this->configuration_read( $row );
		if ( null === $configuration ) {
			return self::failure( 'read_configuration', 'unavailable', 'dependency_unavailable' );
		}
		$payload = $this->decode_configuration_payload( $configuration['payload'] );
		if ( null === $payload ) {
			return self::failure( 'read_configuration', 'failed', 'malformed_state' );
		}
		return array(
			'schema_version' => self::RESULT_SCHEMA_VERSION,
			'operation'      => 'read_configuration',
			'state'          => 'ok',
			'reason_code'    => 'accepted',
			'revision'       => $row['revision'],
			'source'         => self::source_projection( $row ),
			'configuration'  => $payload,
			'created_by'     => $row['created_by'],
			'created_at'     => $row['created_at'],
		);
	}

	/**
	 * Read the credential of one source as it is now.
	 *
	 * Trusted in-process use only: the plaintext is for the request to the
	 * source and must not be stored, logged or answered.
	 *
	 * @param string $source_id   Source UUID.
	 * @param string $secret_kind Kind the source type stores.
	 * @return array{state:'ok',plaintext:string}|array{state:'failed'|'unavailable',reason_code:string} `key_unavailable`
	 *         when no key or another one is configured; `credential_missing` when the source has none that can be used.
	 */
	public function read_credential( string $source_id, string $secret_kind ): array {
		$failed = static fn( string $state, string $reason ): array => array(
			'state'       => $state,
			'reason_code' => $reason,
		);
		if ( ! self::valid_uuid( $source_id ) || ! self::valid_secret_kind( $secret_kind ) ) {
			return $failed( 'failed', 'invalid_command' );
		}
		if ( null !== $this->schema_ready( 'read' ) ) {
			return $failed( 'unavailable', 'not_ready' );
		}
		$row = $this->read_source_row( $source_id, false );
		if ( null === $row ) {
			return $this->last_error() ? $failed( 'unavailable', 'database_unavailable' ) : $failed( 'failed', 'source_not_found' );
		}
		if ( null === $row['credential_ref'] ) {
			return $failed( 'failed', 'credential_missing' );
		}
		$secret = $this->secret_call( 'resolve', array( $row['credential_ref'], $source_id, $secret_kind ) );
		if ( null === $secret ) {
			return $failed( 'unavailable', 'dependency_unavailable' );
		}
		if ( 'ok' === ( $secret['status'] ?? null ) && is_string( $secret['plaintext'] ?? null ) ) {
			return array(
				'state'     => 'ok',
				'plaintext' => $secret['plaintext'],
			);
		}
		$reason = $secret['reason_code'] ?? null;
		if ( in_array( $reason, array( 'secret_not_found', 'secret_revoked', 'secret_context_mismatch', 'storage_malformed', 'envelope_invalid', 'encoding_invalid', 'decryption_failed' ), true ) ) {
			return $failed( 'failed', 'credential_missing' );
		}
		return in_array( $reason, array( 'database_unavailable', 'schema_unavailable' ), true ) ? $failed( 'unavailable', $reason ) : $failed( 'failed', 'key_unavailable' );
	}

	/**
	 * List registered sources, oldest first, through redacted descriptors.
	 *
	 * @param array<string,mixed> $command Exact schema_version-only read request.
	 * @return array<string,mixed> Source-operation result with ordered sources.
	 */
	public function list_sources( array $command ): array {
		if ( array( 'schema_version' ) !== array_keys( $command ) || self::RESULT_SCHEMA_VERSION !== ( $command['schema_version'] ?? null ) ) {
			return self::failure( 'list', 'failed', 'invalid_command' );
		}
		$ready = $this->schema_ready( 'list' );
		if ( null !== $ready ) {
			return $ready;
		}
		global $wpdb;
		$table = self::source_table();
		if ( null === $table || ! $this->database_available() || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_results' ) ) {
			return self::failure( 'list', 'unavailable', 'database_unavailable' );
		}
		$this->clear_last_error();
		try {
			$query = $wpdb->prepare(
				'SELECT source_uuid, source_type, label, enabled, configuration_ref, credential_ref, configuration_generation, readiness_state, readiness_code, cursor_ref, cursor_fingerprint, revision, created_by, updated_by, created_at, updated_at FROM %i ORDER BY id ASC LIMIT %d',
				$table,
				self::MAX_LIST_SOURCES
			);
			if ( ! is_string( $query ) || '' === $query ) {
				return self::failure( 'list', 'unavailable', 'database_unavailable' );
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query prepared immediately above with a validated table identifier and bounded limit.
			$rows = $wpdb->get_results( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return self::failure( 'list', 'unavailable', 'database_unavailable' );
		}
		if ( $this->last_error() || ! is_array( $rows ) ) {
			return self::failure( 'list', 'unavailable', 'database_unavailable' );
		}
		$sources = array();
		foreach ( $rows as $row ) {
			if ( is_object( $row ) ) {
				$row = get_object_vars( $row );
			}
			$normalized = is_array( $row ) ? self::normalize_source_row( $row ) : null;
			if ( null === $normalized ) {
				return self::failure( 'list', 'failed', 'malformed_state' );
			}
			$sources[] = self::source_projection( $normalized );
		}
		return array(
			'schema_version' => self::RESULT_SCHEMA_VERSION,
			'operation'      => 'list',
			'state'          => 'ok',
			'reason_code'    => 'accepted',
			'sources'        => $sources,
		);
	}

	/**
	 * Replace one explicit source state through an expected-revision CAS.
	 *
	 * Configuration and credential actions are exact tagged envelopes:
	 * `preserve`; `replace`; and, for credentials, `clear`.
	 *
	 * @param array<string,mixed> $command Update request with actor, changes, expected revision, label, schema version, and source ID.
	 * @return array<string,mixed> Source-operation result.
	 */
	public function update( array $command ): array {
		$validated = self::validate_update_command( $command );
		if ( null === $validated ) {
			return self::failure( 'update', 'failed', 'invalid_command' );
		}
		$ready = $this->schema_ready( 'update' );
		if ( null !== $ready ) {
			return $ready;
		}
		$table = self::source_table();
		if ( null === $table || ! $this->database_available() || ! $this->begin_transaction() ) {
			return self::failure( 'update', 'unavailable', 'database_unavailable' );
		}

		try {
			$current = $this->read_source_row( $validated['source_id'], true );
			if ( null === $current ) {
				return $this->abort( 'update', $this->last_error() ? 'database_unavailable' : 'source_not_found', $this->last_error() ? 'unavailable' : 'failed' );
			}
			if ( $validated['expected_revision'] !== $current['revision'] ) {
				return $this->abort( 'update', 'conflict', 'conflict' );
			}
			if ( ! self::credential_action_matches_current( $validated['credential_change'], $current['credential_ref'] ) ) {
				return $this->abort( 'update', 'invalid_command', 'failed' );
			}

			$configuration_changed = 'replace' === $validated['configuration_change']['action'];
			$credential_changed    = 'preserve' !== $validated['credential_change']['action'];
			$enabled_changed       = ( $validated['enabled'] ? 1 : 0 ) !== $current['enabled'];
			$label_changed         = $validated['label'] !== $current['label'];
			$generation_changed    = $configuration_changed || $credential_changed || $enabled_changed;
			if ( ! $generation_changed && ! $label_changed ) {
				if ( ! $this->rollback() ) {
					return self::failure( 'update', 'unavailable', 'rollback_unconfirmed' );
				}
				return self::success( 'update', 'unchanged', $current );
			}

			$configuration_ref = $current['configuration_ref'];
			$next_generation   = $current['configuration_generation'];
			if ( $generation_changed ) {
				$current_configuration = $this->configuration_read( $current );
				if ( null === $current_configuration ) {
					return $this->abort( 'update', 'dependency_unavailable', 'unavailable' );
				}
				$configuration_payload = $this->decode_configuration_payload( $current_configuration['payload'] );
				if ( null === $configuration_payload ) {
					return $this->abort( 'update', 'malformed_state', 'failed' );
				}
				if ( $configuration_changed ) {
					$configuration_payload = $validated['configuration_change']['value'];
				}
				++$next_generation;
				$next_configuration = $this->configuration_insert(
					array(
						'actor'                        => $validated['actor'],
						'configuration_generation'     => $next_generation,
						'configuration_schema_version' => self::CONFIGURATION_SCHEMA_VERSION,
						'payload'                      => $configuration_payload,
						'source_type'                  => $current['source_type'],
						'source_uuid'                  => $current['source_uuid'],
					)
				);
				if ( null === $next_configuration ) {
					return $this->abort( 'update', 'dependency_unavailable', 'unavailable' );
				}
				$configuration_ref = $next_configuration['configuration_ref'];
			}

			$credential_ref = $this->apply_credential_change( $current, $validated['credential_change'], $validated['actor'] );
			if ( false === $credential_ref ) {
				return $this->abort( 'update', 'dependency_unavailable', 'unavailable' );
			}

			$timestamp = $this->now();
			if ( null === $timestamp ) {
				return $this->abort( 'update', 'dependency_unavailable', 'unavailable' );
			}
			$expected                             = $current;
			$expected['label']                    = $validated['label'];
			$expected['enabled']                  = $validated['enabled'] ? 1 : 0;
			$expected['configuration_ref']        = $configuration_ref;
			$expected['credential_ref']           = $credential_ref;
			$expected['configuration_generation'] = $next_generation;
			if ( $generation_changed ) {
				$expected['readiness_state'] = $validated['enabled'] ? 'unavailable' : 'disabled';
				$expected['readiness_code']  = $validated['enabled'] ? 'not_ready' : null;
			}
			$expected['revision']   = $current['revision'] + 1;
			$expected['updated_by'] = $validated['actor'];
			$expected['updated_at'] = $timestamp;

			$this->update_source_row( $table, $current, $expected );
			$readback = $this->read_source_row( $current['source_uuid'], true );
			if ( null === $readback || ! self::rows_match( $readback, $expected ) ) {
				return $this->abort( 'update', 'conflict', 'conflict' );
			}
			return $this->commit_and_report( 'update', $expected, 'ok' );
		} catch ( Throwable $exception ) {
			return $this->abort( 'update', 'database_unavailable', 'unavailable' );
		}
	}

	/** Verifies the configured or installed source-boundary schema.
	 *
	 * @param string $operation Operation name included in an unavailable result.
	 * @return array<string,mixed>|null Failure result, or null when the schema is ready.
	 */
	private function schema_ready( string $operation ): ?array {
		try {
			$report = null !== $this->schema_verifier
				? call_user_func( $this->schema_verifier )
				: ( class_exists( 'Free_Library_Source_Boundary_Migration' ) ? Free_Library_Source_Boundary_Migration::verify() : null );
		} catch ( Throwable $exception ) {
			return self::failure( $operation, 'unavailable', 'schema_not_ready' );
		}
		if ( ! is_array( $report ) || true !== ( $report['verified'] ?? null ) || self::SOURCE_SCHEMA_VERSION !== ( $report['schema_version'] ?? null ) || 'verified' !== ( $report['status'] ?? null ) ) {
			return self::failure( $operation, 'unavailable', 'schema_not_ready' );
		}
		return null;
	}

	/** Starts a transaction when no transaction is already active.
	 *
	 * @return bool Whether the database transaction was started.
	 */
	private function begin_transaction(): bool {
		global $wpdb;
		if ( $this->rollback_unconfirmed ) {
			return false;
		}
		try {
			if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'suppress_errors' ) ) {
				return false;
			}
			if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				return false;
			}
			$this->clear_last_error();
			$result = $wpdb->query( 'START TRANSACTION' );
			return false !== $result && ! $this->last_error();
		} catch ( Throwable $exception ) {
			return false;
		}
	}


	/** Attempts to roll back the current database transaction.
	 *
	 * @return bool Whether rollback completed.
	 */
	private function rollback(): bool {
		global $wpdb;
		$result = false;
		try {
			$this->clear_last_error();
			$result = $wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		} catch ( Throwable $exception ) {
			$this->rollback_unconfirmed = true;
			return false;
		}
		if ( false === $result || $this->last_error() ) {
			$this->rollback_unconfirmed = true;
			return false;
		}
		return true;
	}

	/**
	 * Rolls back and builds a failure, reporting an unconfirmed rollback distinctly.
	 *
	 * @param string $operation Source operation name.
	 * @param string $reason Primary failure reason.
	 * @param string $state Primary result state.
	 * @return array<string,mixed> Source-operation failure result.
	 */
	private function abort( string $operation, string $reason, string $state ): array {
		if ( $this->rollback_unconfirmed || ! $this->rollback() ) {
			return self::failure( $operation, 'unavailable', 'rollback_unconfirmed' );
		}
		return self::failure( $operation, $state, $reason );
	}

	/**
	 * Commits the transaction and confirms the expected source row afterward.
	 *
	 * @param string              $operation Operation name for the result.
	 * @param array<string,mixed> $expected Exact source-row postcondition.
	 * @param string              $state Result state for a matched postcondition.
	 * @return array<string,mixed> Source-operation result.
	 */
	private function commit_and_report( string $operation, array $expected, string $state ): array {
		global $wpdb;
		$this->clear_last_error();
		$committed = false;
		try {
			$committed = false !== $wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' ) && ! $this->last_error();
		} catch ( Throwable $exception ) {
			$committed = false;
		}
		$rollback_confirmed = true;
		if ( ! $committed ) {
			$rollback_confirmed = $this->rollback() && ! $this->rollback_unconfirmed;
		}
		$postcondition = $this->read_source_row( $expected['source_uuid'], false );
		if ( $rollback_confirmed && null !== $postcondition && self::rows_match( $postcondition, $expected ) ) {
			return self::success( $operation, $state, $postcondition );
		}
		return self::failure( $operation, 'unavailable', $rollback_confirmed ? 'database_unavailable' : 'rollback_unconfirmed' );
	}

	/** Inserts the initial source row using the validated table name.
	 *
	 * @param string              $table Validated source table name.
	 * @param array<string,mixed> $expected Source-row values to insert.
	 * @return void
	 */
	private function insert_source_row( string $table, array $expected ): void {
		global $wpdb;
		$this->clear_last_error();
		try {
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table comes from the validated source-boundary descriptor; all caller values remain placeholders.
			$query = $wpdb->prepare(
				"INSERT INTO {$table} (source_uuid, source_type, label, enabled, configuration_ref, credential_ref, configuration_generation, readiness_state, readiness_code, cursor_ref, cursor_fingerprint, revision, created_by, updated_by, created_at, updated_at) VALUES (%s, %s, %s, %d, %s, NULLIF(%s, ''), %d, %s, NULLIF(%s, ''), NULLIF(%s, ''), NULLIF(%s, ''), %d, %d, %d, %s, %s)",
				$expected['source_uuid'],
				$expected['source_type'],
				$expected['label'],
				$expected['enabled'],
				$expected['configuration_ref'],
				null === $expected['credential_ref'] ? '' : $expected['credential_ref'],
				$expected['configuration_generation'],
				$expected['readiness_state'],
				null === $expected['readiness_code'] ? '' : $expected['readiness_code'],
				null === $expected['cursor_ref'] ? '' : $expected['cursor_ref'],
				null === $expected['cursor_fingerprint'] ? '' : $expected['cursor_fingerprint'],
				$expected['revision'],
				$expected['created_by'],
				$expected['updated_by'],
				$expected['created_at'],
				$expected['updated_at']
			);
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately above with a fixed validated table.
			$wpdb->query( $query );
		} catch ( Throwable $exception ) {
			// Exact in-transaction readback below is authoritative.
		}
	}

	/**
	 * Updates the source row using its current values as the CAS preimage.
	 *
	 * @param string              $table Validated source table name.
	 * @param array<string,mixed> $current Source-row CAS preimage.
	 * @param array<string,mixed> $expected Source-row CAS postcondition.
	 * @return void
	 */
	private function update_source_row( string $table, array $current, array $expected ): void {
		global $wpdb;
		$this->clear_last_error();
		try {
			$credential_guard = null === $current['credential_ref']
				? 'credential_ref IS NULL'
				: 'BINARY credential_ref = BINARY %s';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Both the table and finite credential guard are internally selected; all values remain placeholders.
			$sql  = "UPDATE {$table} SET label = %s, enabled = %d, configuration_ref = %s, credential_ref = NULLIF(%s, ''), configuration_generation = %d, readiness_state = %s, readiness_code = NULLIF(%s, ''), revision = %d, updated_by = %d, updated_at = %s WHERE source_uuid = %s AND revision = %d AND configuration_generation = %d AND BINARY configuration_ref = BINARY %s AND {$credential_guard}";
			$args = array(
				$expected['label'],
				$expected['enabled'],
				$expected['configuration_ref'],
				null === $expected['credential_ref'] ? '' : $expected['credential_ref'],
				$expected['configuration_generation'],
				$expected['readiness_state'],
				null === $expected['readiness_code'] ? '' : $expected['readiness_code'],
				$expected['revision'],
				$expected['updated_by'],
				$expected['updated_at'],
				$current['source_uuid'],
				$current['revision'],
				$current['configuration_generation'],
				$current['configuration_ref'],
			);
			if ( null !== $current['credential_ref'] ) {
				$args[] = $current['credential_ref'];
			}
			// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled only from a validated table and one internally selected finite NULL/BINARY guard; every caller value is bound.
			$query = $wpdb->prepare( $sql, $args );
			// phpcs:enable WordPress.DB.PreparedSQL.NotPrepared
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately above with fixed CAS columns and bound values.
			$wpdb->query( $query );
		} catch ( Throwable $exception ) {
			// Exact in-transaction readback below decides success.
		}
	}

	/** Reads and normalizes one source row by UUID.
	 *
	 * @param string $source_uuid Source UUID to read.
	 * @param bool   $for_update Whether to append the transaction row-lock clause.
	 * @return array<string,mixed>|null Normalized row, or null when absent or unavailable.
	 */
	private function read_source_row( string $source_uuid, bool $for_update ): ?array {
		global $wpdb;
		$this->row_missing = false;
		$table             = self::source_table();
		if ( null === $table || ! $this->database_available() ) {
			return null;
		}
		$this->clear_last_error();
		try {
			// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared -- Table and optional FOR UPDATE suffix are internally validated/selected; UUID remains bound.
			$query = $wpdb->prepare( "SELECT source_uuid, source_type, label, enabled, configuration_ref, credential_ref, configuration_generation, readiness_state, readiness_code, cursor_ref, cursor_fingerprint, revision, created_by, updated_by, created_at, updated_at FROM {$table} WHERE source_uuid = %s LIMIT 1" . ( $for_update ? ' FOR UPDATE' : '' ), $source_uuid );
			// phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQL.NotPrepared
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately above with the validated table and bound UUID.
			$row = $wpdb->get_row( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( $this->last_error() || null === $row ) {
			$this->row_missing = ! $this->last_error();
			return null;
		}
		if ( is_object( $row ) ) {
			$row = get_object_vars( $row );
		}
		return self::normalize_source_row( $row );
	}

	/**
	 * Say why read_source_row() gave nothing. Only a row that is certainly not there is not found, since a caller may
	 * clean up after such a source.
	 *
	 * @param string $operation Operation.
	 * @return array<string,mixed>
	 */
	private function no_row( string $operation ): array {
		if ( $this->last_error() ) {
			return self::failure( $operation, 'unavailable', 'database_unavailable' );
		}
		return self::failure( $operation, 'failed', $this->row_missing ? 'source_not_found' : 'malformed_state' );
	}

	/**
	 * Reads the immutable configuration record referenced by a source row.
	 *
	 * @param array<string,mixed> $current Current source row.
	 * @return array<string,mixed>|null Accepted configuration record, or null when unavailable or malformed.
	 */
	private function configuration_read( array $current ): ?array {
		try {
			$result = call_user_func(
				array( $this->configuration_store, 'read' ),
				array(
					'configuration_generation'     => $current['configuration_generation'],
					'configuration_ref'            => $current['configuration_ref'],
					'configuration_schema_version' => self::CONFIGURATION_SCHEMA_VERSION,
					'source_type'                  => $current['source_type'],
					'source_uuid'                  => $current['source_uuid'],
				)
			);
		} catch ( Throwable $exception ) {
			return null;
		}
		return is_array( $result ) && 'accepted' === ( $result['state'] ?? null ) && isset( $result['payload'] ) && is_string( $result['payload'] ) ? $result : null;
	}

	/**
	 * Inserts a new immutable configuration-generation candidate.
	 *
	 * @param array<string,mixed> $candidate Configuration-generation candidate.
	 * @return array<string,mixed>|null Accepted configuration-store result, or null when rejected.
	 */
	private function configuration_insert( array $candidate ): ?array {
		try {
			$result = call_user_func( array( $this->configuration_store, 'insert' ), $candidate );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( ! is_array( $result ) || 'accepted' !== ( $result['state'] ?? null ) || ! isset( $result['configuration_ref'] ) || ! self::valid_configuration_ref( $result['configuration_ref'] ) ) {
			return null;
		}
		return $result;
	}

	/**
	 * Calls one method on the protected secret store and normalizes its result.
	 *
	 * @param string           $method Secret-store method to call.
	 * @param array<int,mixed> $arguments Secret-store arguments.
	 * @return array<string,mixed>|null Secret-store result, or null when it throws or returns a non-array.
	 */
	private function secret_call( string $method, array $arguments ): ?array {
		try {
			$result = call_user_func_array( array( $this->secret_store, $method ), $arguments );
		} catch ( Throwable $exception ) {
			return null;
		}
		return is_array( $result ) ? $result : null;
	}

	/**
	 * Applies the validated credential action through the secret store.
	 *
	 * @param array<string,mixed> $current Current source row.
	 * @param array<string,mixed> $change Validated credential-change envelope.
	 * @param int                 $actor Positive actor ID for secret-store calls.
	 * @return string|null|false Credential reference, cleared reference, or false on failure.
	 */
	private function apply_credential_change( array $current, array $change, int $actor ) {
		if ( 'preserve' === $change['action'] ) {
			return $current['credential_ref'];
		}
		if ( 'clear' === $change['action'] ) {
			$inspected = $this->secret_call( 'inspect', array( $current['credential_ref'], $current['source_uuid'], $change['current_secret_kind'] ) );
			if ( null === $inspected || ! self::valid_secret_success( $inspected, 'inspect' ) ) {
				return false;
			}
			$revoked = $this->secret_call( 'revoke', array( $current['credential_ref'], $current['source_uuid'], $change['current_secret_kind'], $inspected['revision'], $actor ) );
			return null !== $revoked && self::valid_secret_success( $revoked, 'revoke' ) ? null : false;
		}

		if ( null === $current['credential_ref'] ) {
			$created = $this->secret_call( 'create', array( $current['source_uuid'], $change['secret_kind'], $change['plaintext'], $actor ) );
			return null !== $created && self::valid_secret_success( $created, 'create' ) ? $created['secret_ref'] : false;
		}
		$inspected = $this->secret_call( 'inspect', array( $current['credential_ref'], $current['source_uuid'], $change['current_secret_kind'] ) );
		if ( null === $inspected || ! self::valid_secret_success( $inspected, 'inspect' ) ) {
			return false;
		}
		if ( $change['current_secret_kind'] === $change['secret_kind'] ) {
			$rotated = $this->secret_call( 'rotate', array( $current['credential_ref'], $current['source_uuid'], $change['secret_kind'], $change['plaintext'], $inspected['revision'], $actor ) );
			return null !== $rotated && self::valid_secret_success( $rotated, 'rotate' ) ? $current['credential_ref'] : false;
		}

		$created = $this->secret_call( 'create', array( $current['source_uuid'], $change['secret_kind'], $change['plaintext'], $actor ) );
		if ( null === $created || ! self::valid_secret_success( $created, 'create' ) ) {
			return false;
		}
		$revoked = $this->secret_call( 'revoke', array( $current['credential_ref'], $current['source_uuid'], $change['current_secret_kind'], $inspected['revision'], $actor ) );
		return null !== $revoked && self::valid_secret_success( $revoked, 'revoke' ) ? $created['secret_ref'] : false;
	}

	/** Checks a secret-store response for the expected operation result.
	 *
	 * @param array<string,mixed> $result Secret-store response.
	 * @param string              $operation Expected secret-store operation.
	 * @return bool Whether the response contains the required success fields.
	 */
	private static function valid_secret_success( array $result, string $operation ): bool {
		if ( 'ok' !== ( $result['status'] ?? null ) || ( $result['operation'] ?? null ) !== $operation || ! isset( $result['revision'] ) || ! is_int( $result['revision'] ) || $result['revision'] < 1 ) {
			return false;
		}
		if ( 'resolve' === $operation ) {
			return isset( $result['secret_ref'], $result['plaintext'] ) && self::valid_secret_ref( $result['secret_ref'] ) && is_string( $result['plaintext'] );
		}
		return isset( $result['secret_ref'] ) && self::valid_secret_ref( $result['secret_ref'] );
	}

	/** Decodes a bounded JSON configuration payload into an array.
	 *
	 * @param string $payload Encoded configuration payload.
	 * @return array<string,mixed>|null Decoded configuration array, or null when invalid.
	 */
	private function decode_configuration_payload( string $payload ): ?array {
		try {
			$value = json_decode( $payload, true, 16, JSON_BIGINT_AS_STRING | JSON_THROW_ON_ERROR );
		} catch ( Throwable $exception ) {
			return null;
		}
		return is_array( $value ) ? $value : null;
	}

	/**
	 * Validates the exact source-creation command shape and values.
	 *
	 * @param array<string,mixed> $command Create command.
	 * @return array<string,mixed>|null Normalized command, or null when invalid.
	 */
	private static function validate_create_command( array $command ): ?array {
		if ( ! self::exact_keys( $command, array( 'actor', 'configuration', 'credential', 'enabled', 'label', 'schema_version', 'source_type' ) ) || self::RESULT_SCHEMA_VERSION !== $command['schema_version'] || ! is_int( $command['actor'] ) || $command['actor'] < 1 || ! is_array( $command['configuration'] ) || ! is_bool( $command['enabled'] ) || ! self::valid_label( $command['label'] ) || ! self::valid_source_type( $command['source_type'] ) ) {
			return null;
		}
		$credential = self::validate_create_credential( $command['credential'] );
		if ( false === $credential ) {
			return null;
		}
		return array(
			'actor'         => $command['actor'],
			'configuration' => $command['configuration'],
			'credential'    => $credential,
			'enabled'       => $command['enabled'],
			'label'         => $command['label'],
			'source_type'   => $command['source_type'],
		);
	}

	/**
	 * Validates the exact source-update command shape and values.
	 *
	 * @param array<string,mixed> $command Update command.
	 * @return array<string,mixed>|null Normalized command, or null when invalid.
	 */
	private static function validate_update_command( array $command ): ?array {
		if ( ! self::exact_keys( $command, array( 'actor', 'configuration_change', 'credential_change', 'enabled', 'expected_revision', 'label', 'schema_version', 'source_id' ) ) || self::RESULT_SCHEMA_VERSION !== $command['schema_version'] || ! is_int( $command['actor'] ) || $command['actor'] < 1 || ! is_int( $command['expected_revision'] ) || $command['expected_revision'] < 1 || ! is_bool( $command['enabled'] ) || ! self::valid_label( $command['label'] ) || ! self::valid_uuid( $command['source_id'] ) || ! is_array( $command['configuration_change'] ) || ! is_array( $command['credential_change'] ) ) {
			return null;
		}
		$configuration_change = self::validate_configuration_change( $command['configuration_change'] );
		$credential_change    = self::validate_credential_change( $command['credential_change'] );
		if ( null === $configuration_change || null === $credential_change ) {
			return null;
		}
		return array(
			'actor'                => $command['actor'],
			'configuration_change' => $configuration_change,
			'credential_change'    => $credential_change,
			'enabled'              => $command['enabled'],
			'expected_revision'    => $command['expected_revision'],
			'label'                => $command['label'],
			'source_id'            => $command['source_id'],
		);
	}

	/**
	 * Validates an optional create-time credential envelope.
	 *
	 * @param mixed $credential Optional credential candidate.
	 * @return array<string,string>|null|false Validated credential, null when absent, or false when invalid.
	 */
	private static function validate_create_credential( $credential ) {
		if ( null === $credential ) {
			return null;
		}
		if ( ! is_array( $credential ) || ! self::exact_keys( $credential, array( 'plaintext', 'secret_kind' ) ) || ! self::valid_secret_kind( $credential['secret_kind'] ?? null ) || ! is_string( $credential['plaintext'] ?? null ) || '' === $credential['plaintext'] || strlen( $credential['plaintext'] ) > 65536 ) {
			return false;
		}
		return array(
			'plaintext'   => $credential['plaintext'],
			'secret_kind' => $credential['secret_kind'],
		);
	}

	/**
	 * Validates a configuration-change envelope.
	 *
	 * @param array<string,mixed> $change Configuration change.
	 * @return array<string,mixed>|null Normalized change, or null when invalid.
	 */
	private static function validate_configuration_change( array $change ): ?array {
		if ( self::exact_keys( $change, array( 'action' ) ) && 'preserve' === ( $change['action'] ?? null ) ) {
			return array( 'action' => 'preserve' );
		}
		if ( self::exact_keys( $change, array( 'action', 'value' ) ) && 'replace' === ( $change['action'] ?? null ) && is_array( $change['value'] ) ) {
			return array(
				'action' => 'replace',
				'value'  => $change['value'],
			);
		}
		return null;
	}

	/**
	 * Validates a credential-change envelope.
	 *
	 * @param array<string,mixed> $change Credential change.
	 * @return array<string,mixed>|null Normalized change, or null when invalid.
	 */
	private static function validate_credential_change( array $change ): ?array {
		if ( self::exact_keys( $change, array( 'action' ) ) && 'preserve' === ( $change['action'] ?? null ) ) {
			return array( 'action' => 'preserve' );
		}
		if ( self::exact_keys( $change, array( 'action', 'current_secret_kind' ) ) && 'clear' === ( $change['action'] ?? null ) && self::valid_secret_kind( $change['current_secret_kind'] ?? null ) ) {
			return array(
				'action'              => 'clear',
				'current_secret_kind' => $change['current_secret_kind'],
			);
		}
		if ( self::exact_keys( $change, array( 'action', 'current_secret_kind', 'plaintext', 'secret_kind' ) ) && 'replace' === ( $change['action'] ?? null ) && ( null === $change['current_secret_kind'] || self::valid_secret_kind( $change['current_secret_kind'] ) ) && self::valid_secret_kind( $change['secret_kind'] ?? null ) && is_string( $change['plaintext'] ?? null ) && '' !== $change['plaintext'] && strlen( $change['plaintext'] ) <= 65536 ) {
			return array(
				'action'              => 'replace',
				'current_secret_kind' => $change['current_secret_kind'],
				'plaintext'           => $change['plaintext'],
				'secret_kind'         => $change['secret_kind'],
			);
		}
		return null;
	}

	/** Checks whether the credential action matches the current reference state.
	 *
	 * @param array<string,mixed> $change Validated credential-change envelope.
	 * @param string|null         $credential_ref Current credential reference.
	 * @return bool Whether the action matches the current reference state.
	 */
	private static function credential_action_matches_current( array $change, ?string $credential_ref ): bool {
		if ( 'preserve' === $change['action'] ) {
			return true;
		}
		if ( 'clear' === $change['action'] ) {
			return null !== $credential_ref;
		}
		return null === $credential_ref ? null === $change['current_secret_kind'] : null !== $change['current_secret_kind'];
	}

	/**
	 * Validates and normalizes a database source row.
	 *
	 * @param mixed $row Database row.
	 * @return array<string,mixed>|null Normalized row, or null when its shape or values are invalid.
	 */
	private static function normalize_source_row( $row ): ?array {
		$keys = array( 'configuration_generation', 'configuration_ref', 'created_at', 'created_by', 'credential_ref', 'cursor_fingerprint', 'cursor_ref', 'enabled', 'label', 'readiness_code', 'readiness_state', 'revision', 'source_type', 'source_uuid', 'updated_at', 'updated_by' );
		if ( ! is_array( $row ) || ! self::exact_keys( $row, $keys ) || ! self::valid_uuid( $row['source_uuid'] ?? null ) || ! self::valid_source_type( $row['source_type'] ?? null ) || ! self::valid_label( $row['label'] ?? null ) || ! self::valid_configuration_ref( $row['configuration_ref'] ?? null ) || ( null !== ( $row['credential_ref'] ?? null ) && ! self::valid_secret_ref( $row['credential_ref'] ) ) ) {
			return null;
		}
		$enabled    = self::database_int( $row['enabled'] );
		$generation = self::database_int( $row['configuration_generation'] );
		$revision   = self::database_int( $row['revision'] );
		$created_by = self::database_int( $row['created_by'] );
		$updated_by = self::database_int( $row['updated_by'] );
		if ( ! in_array( $enabled, array( 0, 1 ), true ) || null === $generation || $generation < 1 || null === $revision || $revision < 1 || null === $created_by || $created_by < 1 || null === $updated_by || $updated_by < 1 || ! self::valid_timestamp( $row['created_at'] ?? null ) || ! self::valid_timestamp( $row['updated_at'] ?? null ) ) {
			return null;
		}
		if ( ! is_string( $row['readiness_state'] ?? null ) || ! in_array( $row['readiness_state'], array( 'ready', 'disabled', 'unavailable', 'quarantined', 'incompatible' ), true ) || ( null !== ( $row['readiness_code'] ?? null ) && ( ! is_string( $row['readiness_code'] ) || ! in_array( $row['readiness_code'], array( 'accepted', 'invalid_request', 'not_ready', 'stale_generation', 'not_found', 'forbidden', 'conflict', 'transient_failure', 'permanent_failure', 'quarantined' ), true ) ) ) ) {
			return null;
		}
		if ( null !== ( $row['cursor_ref'] ?? null ) && ( ! is_string( $row['cursor_ref'] ) || '' === $row['cursor_ref'] || strlen( $row['cursor_ref'] ) > 191 ) ) {
			return null;
		}
		if ( null !== ( $row['cursor_fingerprint'] ?? null ) && ( ! is_string( $row['cursor_fingerprint'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $row['cursor_fingerprint'] ) ) ) {
			return null;
		}
		return array(
			'source_uuid'              => $row['source_uuid'],
			'source_type'              => $row['source_type'],
			'label'                    => $row['label'],
			'enabled'                  => $enabled,
			'configuration_ref'        => $row['configuration_ref'],
			'credential_ref'           => $row['credential_ref'],
			'configuration_generation' => $generation,
			'readiness_state'          => $row['readiness_state'],
			'readiness_code'           => $row['readiness_code'],
			'cursor_ref'               => $row['cursor_ref'],
			'cursor_fingerprint'       => $row['cursor_fingerprint'],
			'revision'                 => $revision,
			'created_by'               => $created_by,
			'updated_by'               => $updated_by,
			'created_at'               => $row['created_at'],
			'updated_at'               => $row['updated_at'],
		);
	}

	/**
	 * Compares a normalized row with an expected row using strict equality.
	 *
	 * @param array<string,mixed> $left Normalized row.
	 * @param array<string,mixed> $right Expected row.
	 * @return bool Whether both rows are identical.
	 */
	private static function rows_match( array $left, array $right ): bool {
		return $left === $right;
	}

	/**
	 * Builds a successful source-operation result from a normalized row.
	 *
	 * @param string              $operation Source operation name.
	 * @param string              $state Result state.
	 * @param array<string,mixed> $row Normalized source row.
	 * @return array<string,mixed> Redacted source-operation result.
	 */
	private static function success( string $operation, string $state, array $row ): array {
		return array(
			'schema_version' => self::RESULT_SCHEMA_VERSION,
			'operation'      => $operation,
			'state'          => $state,
			'reason_code'    => 'accepted',
			'revision'       => $row['revision'],
			'source'         => self::source_projection( $row ),
		);
	}

	/**
	 * Project one normalized source row into the redacted source descriptor.
	 *
	 * @param array<string,mixed> $row Normalized source row.
	 * @return array<string,mixed> Redacted source descriptor.
	 */
	private static function source_projection( array $row ): array {
		return array(
			'schema_version'           => self::RESULT_SCHEMA_VERSION,
			'source_id'                => $row['source_uuid'],
			'source_type'              => $row['source_type'],
			'label'                    => $row['label'],
			'enabled'                  => 1 === $row['enabled'],
			'configuration_generation' => $row['configuration_generation'],
			'capabilities'             => array(),
			'readiness'                => array(
				'schema_version'           => self::RESULT_SCHEMA_VERSION,
				'state'                    => $row['readiness_state'],
				'reason_code'              => $row['readiness_code'],
				'configuration_generation' => $row['configuration_generation'],
				'checked_at'               => null,
			),
		);
	}

	/** Builds a finite failure result for a source operation.
	 *
	 * @param string $operation Requested source operation.
	 * @param string $state Requested result state.
	 * @param string $reason Requested failure reason.
	 * @return array<string,mixed> Normalized failure result.
	 */
	private static function failure( string $operation, string $state, string $reason ): array {
		$operations = array( 'create', 'read', 'read_configuration', 'list', 'update' );
		$states     = array( 'failed', 'conflict', 'unavailable' );
		$reasons    = array( 'invalid_command', 'schema_not_ready', 'database_unavailable', 'source_not_found', 'conflict', 'dependency_unavailable', 'malformed_state', 'rollback_unconfirmed' );
		return array(
			'schema_version' => self::RESULT_SCHEMA_VERSION,
			'operation'      => in_array( $operation, $operations, true ) ? $operation : 'read',
			'state'          => in_array( $state, $states, true ) ? $state : 'failed',
			'reason_code'    => in_array( $reason, $reasons, true ) ? $reason : 'database_unavailable',
			'revision'       => null,
			'source'         => null,
		);
	}

	/** Checks the source-label constraints used by create and update requests.
	 *
	 * @param mixed $value Candidate label.
	 * @return bool Whether the label satisfies the stored length and text constraints.
	 */
	private static function valid_label( $value ): bool {
		if ( ! is_string( $value ) || '' === $value || trim( $value ) !== $value || 1 !== preg_match( '//u', $value ) ) {
			return false;
		}
		$length = function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
		return $length <= 191;
	}

	/** Checks for one supported source type identifier.
	 *
	 * @param mixed $value Candidate source type.
	 * @return bool Whether the value is `local_mount`, `webdav`, `s3` or `catalogue_file`.
	 */
	private static function valid_source_type( $value ): bool {
		return is_string( $value ) && in_array( $value, array( 'local_mount', 'webdav', 's3', 'gdrive', 'catalogue_file' ), true );
	}

	/** Checks the lowercase UUID format used by source records.
	 *
	 * @param mixed $value Candidate UUID.
	 * @return bool Whether the value is a valid UUID.
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && strtolower( $value ) === $value && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/** Checks the opaque source-configuration reference format.
	 *
	 * @param mixed $value Candidate configuration reference.
	 * @return bool Whether the value is a valid configuration reference.
	 */
	private static function valid_configuration_ref( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 64 && 1 === preg_match( '/^cfg_v1_[A-Za-z0-9_-]+$/D', $value );
	}

	/** Checks the opaque secret reference format.
	 *
	 * @param mixed $value Candidate secret reference.
	 * @return bool Whether the value is a valid secret reference.
	 */
	private static function valid_secret_ref( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 64 && 1 === preg_match( '/^sec_v1_[A-Za-z0-9_-]+$/D', $value );
	}

	/** Checks the lowercase secret-kind identifier format.
	 *
	 * @param mixed $value Candidate secret kind.
	 * @return bool Whether the value matches the secret-kind format.
	 */
	private static function valid_secret_kind( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 32 && 1 === preg_match( '/^[a-z][a-z0-9_]*$/D', $value );
	}

	/** Checks the stored timestamp string format.
	 *
	 * @param mixed $value Candidate timestamp.
	 * @return bool Whether the value matches the timestamp format.
	 */
	private static function valid_timestamp( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value );
	}

	/** Converts a nonnegative integer representation returned by the database.
	 *
	 * @param mixed $value Candidate database value.
	 * @return int|null Integer value, or null when the representation is invalid.
	 */
	private static function database_int( $value ): ?int {
		if ( is_int( $value ) ) {
			return $value;
		}
		return is_string( $value ) && 1 === preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) ? (int) $value : null;
	}

	/**
	 * Checks whether an array contains exactly the expected keys.
	 *
	 * @param array<string,mixed> $value Candidate associative array.
	 * @param array<int,string>   $expected Exact key set.
	 * @return bool Whether both key sets match.
	 */
	private static function exact_keys( array $value, array $expected ): bool {
		$keys = array_keys( $value );
		sort( $keys, SORT_STRING );
		sort( $expected, SORT_STRING );
		return $keys === $expected;
	}

	/** Generates and validates a lowercase RFC-4122 version-4 UUID.
	 *
	 * @return string|null Valid UUID, or null when the configured factory fails.
	 */
	private function new_uuid(): ?string {
		try {
			$value = call_user_func( $this->uuid_factory );
		} catch ( Throwable $exception ) {
			return null;
		}
		return self::valid_uuid( $value ) && '4' === $value[14] ? $value : null;
	}

	/** Produces and validates a timestamp from the configured clock.
	 *
	 * @return string|null Timestamp in `Y-m-d H:i:s` format, or null when invalid.
	 */
	private function now(): ?string {
		try {
			$value = call_user_func( $this->clock );
		} catch ( Throwable $exception ) {
			return null;
		}
		return self::valid_timestamp( $value ) ? $value : null;
	}

	/** Resolves the validated catalogue-sources table name.
	 *
	 * @return string|null Valid table name, or null when unavailable.
	 */
	private static function source_table(): ?string {
		if ( ! class_exists( 'Free_Library_Source_Boundary_Storage' ) ) {
			return null;
		}
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		return null !== $tables && isset( $tables['catalogue_sources'] ) && 1 === preg_match( '/^[A-Za-z0-9_]+$/D', $tables['catalogue_sources'] ) ? $tables['catalogue_sources'] : null;
	}

	/** Checks for the wpdb methods used by source-row operations.
	 *
	 * @return bool Whether the required database methods are present.
	 */
	private function database_available(): bool {
		global $wpdb;
		return is_object( $wpdb ) && method_exists( $wpdb, 'prepare' ) && method_exists( $wpdb, 'query' ) && method_exists( $wpdb, 'get_row' ) && method_exists( $wpdb, 'get_var' );
	}

	/** Clears wpdb's current error field when it is exposed.
	 *
	 * @return void
	 */
	private function clear_last_error(): void {
		global $wpdb;
		if ( is_object( $wpdb ) && property_exists( $wpdb, 'last_error' ) ) {
			$wpdb->last_error = '';
		}
	}

	/** Reports whether wpdb currently exposes a nonempty error string.
	 *
	 * @phpstan-impure
	 */
	private function last_error(): bool {
		global $wpdb;
		return is_object( $wpdb ) && isset( $wpdb->last_error ) && '' !== (string) $wpdb->last_error;
	}
}

<?php
/**
 * Transport-free database owner for the first durable-job write boundary.
 *
 * This class deliberately keeps composition transport-free.  The database,
 * schema proof, handler registry, UUID source, clock, and lease-token source
 * are all injected ports; no WordPress global is consulted.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Durable_Job_Store' ) ) {
	require_once __DIR__ . '/interface-free-library-durable-job-store.php';
}
if ( ! class_exists( 'Free_Library_Durable_Job_Handler_Registry' ) ) {
	require_once __DIR__ . '/class-free-library-durable-job-handler-registry.php';
}
if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}
if ( ! class_exists( 'Free_Library_Source_Boundary_Contract' ) ) {
	require_once __DIR__ . '/class-free-library-source-boundary-contract.php';
}

/**
 * Database-backed implementation of the injected durable-job store boundary.
 */
final class Free_Library_Durable_Job_Database_Store implements Free_Library_Durable_Job_Store {
	const RESULT_SCHEMA_VERSION   = 1;
	const SOURCE_SCHEMA_VERSION   = 12;
	const CONTRACT_SCHEMA_VERSION = 1;
	const JOB_SCHEMA_VERSION      = 1;
	const MAX_ATTEMPTS            = 10;

	/**
	 * Injected WordPress-compatible database port.
	 *
	 * @var object
	 */
	private $wpdb;

	/**
	 * Validated prefix used for Library table names.
	 *
	 * @var string
	 */
	private $table_prefix;

	/**
	 * Explicitly composed durable-job handler registry.
	 *
	 * @var Free_Library_Durable_Job_Handler_Registry
	 */
	private $handler_registry;

	/**
	 * Injected read-only source-schema readiness proof.
	 *
	 * @var callable|object|null
	 */
	private $schema_verifier;

	/**
	 * Injected job UUID generator.
	 *
	 * @var callable
	 */
	private $uuid_factory;

	/**
	 * Injected UTC timestamp generator.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Injected lease-token generator.
	 *
	 * @var callable
	 */
	private $lease_token_factory;

	/**
	 * Capture the database, schema, handler and identity-generation ports.
	 *
	 * @param object                                    $wpdb WordPress-compatible database port.
	 * @param string                                    $table_prefix WordPress site prefix, normally `wp_`.
	 * @param Free_Library_Durable_Job_Handler_Registry $handler_registry Explicitly composed handlers.
	 * @param callable|object|null                      $schema_verifier Read-only source-schema-v12 proof or service exposing verify().
	 * @param callable|null                             $uuid_factory Lowercase RFC-4122 UUID generator.
	 * @param callable|null                             $clock UTC `Y-m-d H:i:s` generator.
	 * @param callable|null                             $lease_token_factory 32-byte raw token generator.
	 * @throws InvalidArgumentException Invalid database, prefix or schema-verifier port.
	 */
	public function __construct( object $wpdb, string $table_prefix, Free_Library_Durable_Job_Handler_Registry $handler_registry, $schema_verifier = null, $uuid_factory = null, $clock = null, $lease_token_factory = null ) {
		if ( ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'get_row' ) ) {
			throw new InvalidArgumentException( 'Invalid database port.' );
		}
		if ( '' === $table_prefix || 1 !== preg_match( '/^[A-Za-z0-9_]+$/D', $table_prefix ) || strlen( $table_prefix ) > 64 ) {
			throw new InvalidArgumentException( 'Invalid table prefix.' );
		}
		if ( null !== $schema_verifier && ! is_callable( $schema_verifier ) && ! method_exists( $schema_verifier, 'verify' ) ) {
			throw new InvalidArgumentException( 'Invalid schema verifier.' );
		}

		$this->wpdb                = $wpdb;
		$this->table_prefix        = substr( $table_prefix, -strlen( 'free_library_' ) ) === 'free_library_' ? $table_prefix : $table_prefix . 'free_library_';
		$this->handler_registry    = $handler_registry;
		$this->schema_verifier     = $schema_verifier;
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
		$this->lease_token_factory = is_callable( $lease_token_factory ) ? $lease_token_factory : static function (): string {
			return bin2hex( random_bytes( 32 ) );
		};
	}

	/**
	 * Validate, persist, and read back one exact durable command.
	 *
	 * @param array<string,mixed> $job_command Schema-versioned durable command envelope.
	 * @return array<string,mixed>
	 */
	public function enqueue( array $job_command ): array {
		$validated = $this->validate_command( $job_command );
		if ( null === $validated ) {
			return self::failure( 'invalid_request' );
		}

		$ready = $this->schema_ready();
		if ( null !== $ready ) {
			return $ready;
		}

		$payload_result = $this->handler_registry->validate_payload( $validated['kind'], $validated['payload_schema_version'], $validated['payload'] );
		if ( 'accepted' !== ( $payload_result['state'] ?? null ) || ! is_string( $payload_result['payload'] ?? null ) || ! is_string( $payload_result['fingerprint'] ?? null ) ) {
			$reason = $payload_result['reason'] ?? '';
			return self::failure( 'handler_not_registered' === $reason ? 'forbidden' : 'invalid_request', 'handler_not_registered' === $reason ? 'denied' : 'failed' );
		}
		$decoded_payload = $this->decode_payload_and_verify( $payload_result['payload'], $validated['kind'], $validated['payload_schema_version'] );
		if ( null === $decoded_payload ) {
			return self::failure( 'invalid_request' );
		}
		$payload = $decoded_payload['value'];

		$idempotency = $this->command_fingerprint( $validated, $payload );
		if ( null === $idempotency || ! hash_equals( $validated['idempotency_fingerprint'], $idempotency ) ) {
			return self::failure( 'conflict' );
		}
		$tables = $this->tables();
		if ( null === $tables ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		$source = null;
		if ( null !== $validated['source_id'] ) {
			$source = $this->read_source( $tables['sources'], $validated['source_id'] );
			if ( 'database_error' === $source['state'] ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}
			if ( 'not_found' === $source['state'] ) {
				return self::failure( 'not_found' );
			}
			if ( $source['source_uuid'] !== $validated['source_id'] || $source['configuration_generation'] !== $validated['source_configuration_generation'] ) {
				return self::failure( 'stale_generation' );
			}
		}

		// Avoid turning an ordinary idempotent retry into a noisy duplicate-key
		// database error. The unique index and duplicate reread below still own
		// the concurrent insert race.
		$existing = $this->read_row( $tables, null, $validated['kind'], $validated['idempotency_fingerprint'] );
		if ( 'accepted' === $existing['state'] ) {
			return $this->matches_reuse( $existing['row'], $validated, $payload ) ? self::success( $existing['row']['envelope'] ) : self::failure( 'conflict' );
		}
		if ( 'malformed' === $existing['state'] ) {
			return self::failure( 'conflict' );
		}
		if ( 'not_found' !== $existing['state'] ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}

		$job_uuid  = $this->new_uuid();
		$timestamp = $this->now();
		if ( null === $job_uuid || null === $timestamp ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}

		$insert = $this->insert_job( $tables, $validated, $payload_result['payload'], $job_uuid, $timestamp );
		if ( 'inserted' === $insert['state'] ) {
			$readback = $this->read_row( $tables, $job_uuid );
			if ( 'accepted' !== $readback['state'] ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}
			if ( ! $this->matches_initial_row( $readback['row'], $validated, $payload, $job_uuid, $timestamp ) ) {
				return self::failure( 'permanent_failure' );
			}
			return self::success( $readback['row']['envelope'] );
		}
		if ( 'source_guard_failed' === $insert['state'] ) {
			$current_source = $this->read_source( $tables['sources'], $validated['source_id'] );
			if ( 'not_found' === $current_source['state'] ) {
				return self::failure( 'not_found' );
			}
			if ( 'accepted' === $current_source['state'] && $current_source['configuration_generation'] !== $validated['source_configuration_generation'] ) {
				return self::failure( 'stale_generation' );
			}
			return self::failure( 'transient_failure', 'unavailable' );
		}
		if ( 'duplicate' !== $insert['state'] ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}

		$existing = $this->read_row( $tables, null, $validated['kind'], $validated['idempotency_fingerprint'] );
		if ( 'malformed' === $existing['state'] ) {
			return self::failure( 'conflict' );
		}
		if ( 'accepted' !== $existing['state'] ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		if ( ! $this->matches_reuse( $existing['row'], $validated, $payload ) ) {
			return self::failure( 'conflict' );
		}
		return self::success( $existing['row']['envelope'] );
	}

	/**
	 * Inspect one exact revisioned locator without taking a lease.
	 *
	 * @param array<string,mixed> $job_locator Exact job identity and expected revision.
	 * @return array<string,mixed>
	 */
	public function inspect( array $job_locator ): array {
		if ( array( 'schema_version', 'job_id', 'expected_revision' ) !== array_keys( $job_locator ) || self::JOB_SCHEMA_VERSION !== $job_locator['schema_version'] || ! self::valid_uuid( $job_locator['job_id'] ) || ! is_int( $job_locator['expected_revision'] ) || $job_locator['expected_revision'] < 1 ) {
			return self::failure( 'invalid_request' );
		}
		$ready = $this->schema_ready();
		if ( null !== $ready ) {
			return $ready;
		}
		$tables = $this->tables();
		if ( null === $tables ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		$readback = $this->read_row( $tables, $job_locator['job_id'] );
		if ( 'not_found' === $readback['state'] ) {
			return self::failure( 'not_found' );
		}
		if ( 'database_error' === $readback['state'] ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		if ( 'accepted' !== $readback['state'] ) {
			return self::failure( 'permanent_failure' );
		}
		if ( $readback['row']['revision'] !== $job_locator['expected_revision'] ) {
			return self::failure( 'conflict' );
		}
		return self::success( $readback['row']['envelope'] );
	}

	/**
	 * Claim a bounded batch of due jobs.  Candidate selection is deliberately
	 * bounded before any row is mutated; races may therefore produce a short
	 * batch and never cause an unbounded tail scan.
	 *
	 * @param array<string,mixed> $job_claim_request Worker, kind, batch and lease constraints.
	 * @return array<string,mixed>
	 */
	public function claim( array $job_claim_request ): array {
		$validated = $this->validate_claim_request( $job_claim_request );
		if ( null === $validated || ! method_exists( $this->wpdb, 'get_results' ) ) {
			return self::claim_failure( null === $validated ? 'invalid_request' : 'not_ready', null === $validated ? 'failed' : 'unavailable' );
		}
		$ready = $this->schema_ready();
		if ( null !== $ready ) {
			return self::claim_failure( $ready['reason_code'], $ready['state'] );
		}
		$tables = $this->tables();
		if ( null === $tables ) {
			return self::claim_failure( 'transient_failure', 'unavailable' );
		}
		$now     = $this->now();
		$expires = null === $now ? null : $this->add_seconds( $now, $validated['lease_seconds'] );
		if ( null === $now || null === $expires ) {
			return self::claim_failure( 'transient_failure', 'unavailable' );
		}

		$placeholders = implode( ', ', array_fill( 0, count( $validated['kinds'] ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names and the bounded placeholder count are constructor/validator controlled.
		$sql        = "SELECT j.id, j.job_uuid, j.job_kind, j.payload_schema_version, j.idempotency_fingerprint, j.source_id, j.source_configuration_generation, j.state, j.revision, j.attempt, j.max_attempts, j.checkpoint_revision, j.checkpoint_fingerprint, j.completed_units, j.total_units, j.available_at, j.lease_owner_fingerprint, j.lease_token_fingerprint, j.lease_expires_at, j.cancel_requested_at, j.payload, j.checkpoint, j.result, j.reason_code, j.error_fingerprint, j.created_at, j.updated_at, j.terminal_at, s.source_uuid AS projected_source_uuid, s.configuration_generation AS projected_source_configuration_generation FROM {$tables['jobs']} j LEFT JOIN {$tables['sources']} s ON s.id = j.source_id WHERE j.state IN ('queued', 'retry_wait') AND j.available_at <= %s AND j.job_kind IN ({$placeholders}) ORDER BY j.id ASC LIMIT %d";
		$args       = array_merge( array( $now ), $validated['kinds'], array( $validated['limit'] ) );
		$candidates = $this->select_rows( $sql, $args );
		if ( null === $candidates ) {
			return self::claim_failure( 'transient_failure', 'unavailable' );
		}
		if ( count( $candidates ) > $validated['limit'] ) {
			return self::claim_failure( 'transient_failure', 'unavailable' );
		}
		if ( array() === $candidates ) {
			return self::claim_failure( 'not_found', 'ok', array() );
		}

		$normalized = array();
		$tokens     = array();
		foreach ( $candidates as $candidate ) {
			$row = $this->normalize_row( $candidate, true );
			if ( null === $row || ! in_array( $row['state'], array( 'queued', 'retry_wait' ), true ) || $row['available_at'] > $now ) {
				return self::claim_failure( 'permanent_failure' );
			}
			$normalized[] = $row;
			$token        = $this->new_lease_token();
			if ( null === $token ) {
				return self::claim_failure( 'transient_failure', 'unavailable' );
			}
			$tokens[] = $token;
		}

		$jobs = array();
		foreach ( $normalized as $index => $row ) {
			$old_revision = $row['revision'];
			if ( true === ( $row['source_missing'] ?? false ) ) {
				$updated = $this->claim_source_quarantine( $tables, $row, $now, false );
				if ( $updated && ! $this->claim_terminal_postcondition( $tables, $row, 'quarantined', 'stale_generation', $now, true ) ) {
					return self::claim_batch_failure( $jobs, 'transient_failure', 'unavailable' );
				}
				continue;
			}
			if ( null !== $row['source_numeric_id'] && null === $row['source_configuration_generation'] ) {
				return self::claim_batch_failure( $jobs, 'permanent_failure' );
			}
			if ( null !== $row['source_numeric_id'] && $row['source_configuration_generation'] !== $row['projected_source_configuration_generation'] ) {
				$updated = $this->claim_source_quarantine( $tables, $row, $now, true );
				if ( $updated && ! $this->claim_terminal_postcondition( $tables, $row, 'quarantined', 'stale_generation', $now ) ) {
					return self::claim_batch_failure( $jobs, 'transient_failure', 'unavailable' );
				}
				continue;
			}
			if ( $row['attempt'] >= $row['max_attempts'] ) {
				$updated = $this->claim_terminal_update( $tables, $row, $now, 'permanent_failure', 'failed' );
				if ( $updated && ! $this->claim_terminal_postcondition( $tables, $row, 'failed', 'permanent_failure', $now ) ) {
					return self::claim_batch_failure( $jobs, 'transient_failure', 'unavailable' );
				}
				continue;
			}
			$updated = $this->claim_lease_update( $tables, $row, $validated['worker_fingerprint'], hash( 'sha256', $tokens[ $index ] ), $expires, $now );
			if ( ! $updated ) {
				if ( null !== $row['source_numeric_id'] ) {
					$current_source = $this->read_source( $tables['sources'], $row['source_id'] );
					if ( 'not_found' === $current_source['state'] ) {
						$this->claim_source_quarantine( $tables, $row, $now, false );
					} elseif ( 'accepted' === $current_source['state'] && $current_source['configuration_generation'] !== $row['source_configuration_generation'] ) {
						$this->claim_source_quarantine( $tables, $row, $now, true );
					}
				}
				continue;
			}
			$readback = $this->read_mutation( $tables, $row['job_uuid'] );
			if ( null === $readback || 'leased' !== $readback['envelope']['state'] || $readback['revision'] !== $old_revision + 1 || $readback['envelope']['attempt'] !== $row['envelope']['attempt'] + 1 || $readback['envelope']['lease_owner_fingerprint'] !== $validated['worker_fingerprint'] || hash( 'sha256', $tokens[ $index ] ) !== $readback['envelope']['lease_token_fingerprint'] || $readback['envelope']['lease_expires_at'] !== $expires || $readback['envelope']['updated_at'] !== $now || null !== $readback['envelope']['reason_code'] || null !== $readback['envelope']['error_fingerprint'] ) {
				return self::claim_batch_failure( $jobs, 'transient_failure', 'unavailable' );
			}
			$jobs[] = array(
				'schema_version' => self::JOB_SCHEMA_VERSION,
				'job_envelope'   => $readback['envelope'],
				'lease_token'    => $tokens[ $index ],
			);
		}
		return self::claim_failure( array() === $jobs ? 'not_found' : 'accepted', 'ok', $jobs );
	}

	/**
	 * Recover one bounded batch of expired leases through exact row guards.
	 *
	 * @param array<string,mixed> $job_recovery_request Recovery schema and bounded batch size.
	 * @return array<string,mixed>
	 */
	public function recover_expired_leases( array $job_recovery_request ): array {
		$validated = $this->validate_recovery_request( $job_recovery_request );
		if ( null === $validated || ! method_exists( $this->wpdb, 'get_results' ) ) {
			return self::recovery_failure( null === $validated ? 'invalid_request' : 'not_ready', null === $validated ? 'failed' : 'unavailable' );
		}
		$ready = $this->schema_ready();
		if ( null !== $ready ) {
			return self::recovery_failure( $ready['reason_code'], $ready['state'] );
		}
		$tables = $this->tables();
		if ( null === $tables ) {
			return self::recovery_failure( 'transient_failure', 'unavailable' );
		}
		$now = $this->now();
		if ( null === $now ) {
			return self::recovery_failure( 'transient_failure', 'unavailable' );
		}
		$placeholders = implode( ', ', array_fill( 0, count( $validated['kinds'] ), '%s' ) );
		// Table names and the fixed state predicates are internal; the clock, kinds and limit remain bound.
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are constructor-validated and the kinds placeholders and limit are bounded placeholders.
		$sql        = "SELECT j.id, j.job_uuid, j.job_kind, j.payload_schema_version, j.idempotency_fingerprint, j.source_id, j.source_configuration_generation, j.state, j.revision, j.attempt, j.max_attempts, j.checkpoint_revision, j.checkpoint_fingerprint, j.completed_units, j.total_units, j.available_at, j.lease_owner_fingerprint, j.lease_token_fingerprint, j.lease_expires_at, j.cancel_requested_at, j.payload, j.checkpoint, j.result, j.reason_code, j.error_fingerprint, j.created_at, j.updated_at, j.terminal_at, s.source_uuid AS projected_source_uuid, s.configuration_generation AS projected_source_configuration_generation FROM {$tables['jobs']} j LEFT JOIN {$tables['sources']} s ON s.id = j.source_id WHERE j.state = 'leased' AND j.lease_expires_at <= %s AND j.terminal_at IS NULL AND j.job_kind IN ({$placeholders}) ORDER BY j.id ASC LIMIT %d";
		$candidates = $this->select_rows( $sql, array_merge( array( $now ), $validated['kinds'], array( $validated['limit'] ) ) );
		if ( null === $candidates ) {
			return self::recovery_failure( 'transient_failure', 'unavailable' );
		}
		if ( count( $candidates ) > $validated['limit'] ) {
			return self::recovery_failure( 'transient_failure', 'unavailable' );
		}

		$counts = array(
			'retried'   => 0,
			'cancelled' => 0,
			'failed'    => 0,
		);
		foreach ( $candidates as $candidate ) {
			$row = $this->normalize_row( $candidate, true );
			if ( null === $row || 'leased' !== $row['state'] || ( null === ( $row['envelope'] ?? null ) && false === ( $row['source_missing'] ?? false ) ) ) {
				return self::recovery_partial_or_failure( $counts );
			}
			if ( null !== $row['lease_expires_at'] && $row['lease_expires_at'] > $now ) {
				continue;
			}
			$outcome = null !== $row['cancel_requested_at'] ? 'cancelled' : ( $row['attempt'] < $row['max_attempts'] ? 'retried' : 'failed' );
			$status  = $this->recover_expired_update( $tables, $row, $now, $outcome );
			if ( null === $status ) {
				return self::recovery_partial_or_failure( $counts );
			}
			if ( 0 === $status ) {
				continue;
			}
			$readback = $this->read_mutation( $tables, $row['job_uuid'], true );
			if ( null === $readback || ! $this->recovery_postcondition( $readback, $row, $now, $outcome ) ) {
				return self::recovery_partial_or_failure( $counts );
			}
			++$counts[ $outcome ];
		}
		if ( 0 === array_sum( $counts ) ) {
			return self::recovery_result( $counts, 'not_found' );
		}
		return self::recovery_result( $counts, 'accepted' );
	}

	/**
	 * Write a revisioned checkpoint through the current lease.
	 *
	 * @param array<string,mixed> $job_ref Exact current lease and revision reference.
	 * @param array<string,mixed> $job_checkpoint Next checkpoint revision, cursor binding and progress.
	 * @return array<string,mixed>
	 */
	public function checkpoint( array $job_ref, array $job_checkpoint ): array {
		$ref        = $this->validate_job_ref( $job_ref );
		$checkpoint = $this->validate_checkpoint( $job_checkpoint );
		if ( null === $ref || null === $checkpoint ) {
			return self::failure( 'invalid_request' ); }
		$ready = $this->schema_ready();
		if ( null !== $ready ) {
			return $ready; }
		if ( $checkpoint['expected_checkpoint_revision'] !== $ref['checkpoint_revision'] || $checkpoint['next_checkpoint_revision'] !== $checkpoint['expected_checkpoint_revision'] + 1 ) {
			return self::failure( 'conflict' ); }
		$now = $this->now();
		if ( null === $now ) {
			return self::failure( 'transient_failure', 'unavailable' ); }
		$state   = array(
			'schema_version'     => self::JOB_SCHEMA_VERSION,
			'revision'           => $checkpoint['next_checkpoint_revision'],
			'cursor_id'          => $checkpoint['cursor_id'],
			'cursor_fingerprint' => $checkpoint['cursor_fingerprint'],
			'counts'             => $checkpoint['counts'],
			'updated_at'         => $now,
		);
		$encoded = Free_Library_Source_Canonical_JSON::encode( $state );
		if ( 'accepted' !== ( $encoded['state'] ?? null ) ) {
			return self::failure( 'invalid_request' ); }
		$canonical_state = $this->decode_document( $encoded['payload'], $encoded['fingerprint'] );
		if ( null === $canonical_state ) {
			return self::failure( 'invalid_request' ); }
		$projected_state = self::project_checkpoint_state( $canonical_state );
		if ( null === $projected_state ) {
			return self::failure( 'invalid_request' ); }
		$total_assignment = null === $checkpoint['total_units'] ? 'total_units = NULL' : 'total_units = %d';
		$args             = array( $checkpoint['next_checkpoint_revision'], $encoded['fingerprint'], $encoded['payload'], $checkpoint['completed_units'] );
		if ( null !== $checkpoint['total_units'] ) {
			$args[] = $checkpoint['total_units']; }
		$args[] = $now;
		$result = $this->leased_mutation( $ref, "checkpoint_revision = %d, checkpoint_fingerprint = %s, checkpoint = %s, completed_units = %d, {$total_assignment}, updated_at = %s", $args, $now, 'leased' );
		return $this->verify_mutation_result(
			$result,
			array(
				'revision'               => $ref['expected_revision'] + 1,
				'checkpoint_revision'    => $checkpoint['next_checkpoint_revision'],
				'checkpoint_fingerprint' => $encoded['fingerprint'],
				'checkpoint'             => $projected_state,
				'completed_units'        => $checkpoint['completed_units'],
				'total_units'            => $checkpoint['total_units'],
				'updated_at'             => $now,
			)
		);
	}

	/**
	 * Record bounded completion through the current lease.
	 *
	 * @param array<string,mixed> $job_ref Exact current lease and revision reference.
	 * @param array<string,mixed> $job_completion Completion reason and progress counts.
	 * @return array<string,mixed>
	 */
	public function complete( array $job_ref, array $job_completion ): array {
		$ref        = $this->validate_job_ref( $job_ref );
		$completion = $this->validate_completion( $job_completion );
		if ( null === $ref || null === $completion ) {
			return self::failure( 'invalid_request' ); }
		$ready = $this->schema_ready();
		if ( null !== $ready ) {
			return $ready; }
		$now = $this->now();
		if ( null === $now ) {
			return self::failure( 'transient_failure', 'unavailable' ); }
		$result  = array(
			'schema_version' => self::JOB_SCHEMA_VERSION,
			'reason_code'    => 'accepted',
			'counts'         => $completion['counts'],
			'completed_at'   => $now,
		);
		$encoded = Free_Library_Source_Canonical_JSON::encode( $result );
		if ( 'accepted' !== ( $encoded['state'] ?? null ) ) {
			return self::failure( 'invalid_request' ); }
		$canonical_result = $this->decode_document( $encoded['payload'], null );
		if ( null === $canonical_result ) {
			return self::failure( 'invalid_request' ); }
		$projected_result = self::project_completion_result( $canonical_result );
		if ( null === $projected_result ) {
			return self::failure( 'invalid_request' ); }
		$total_assignment = null === $completion['total_units'] ? 'total_units = NULL' : 'total_units = %d';
		$args             = array( $encoded['payload'], $completion['completed_units'] );
		if ( null !== $completion['total_units'] ) {
			$args[] = $completion['total_units']; }
		$args[]   = $now;
		$args[]   = $now;
		$mutation = $this->leased_mutation( $ref, "state = 'succeeded', result = %s, completed_units = %d, {$total_assignment}, reason_code = 'accepted', error_fingerprint = NULL, terminal_at = %s, updated_at = %s, lease_owner_fingerprint = NULL, lease_token_fingerprint = NULL, lease_expires_at = NULL", $args, $now, 'succeeded' );
		return $this->verify_mutation_result(
			$mutation,
			array(
				'revision'                => $ref['expected_revision'] + 1,
				'completed_units'         => $completion['completed_units'],
				'total_units'             => $completion['total_units'],
				'result'                  => $projected_result,
				'reason_code'             => 'accepted',
				'error_fingerprint'       => null,
				'terminal_at'             => $now,
				'updated_at'              => $now,
				'lease_owner_fingerprint' => null,
				'lease_token_fingerprint' => null,
				'lease_expires_at'        => null,
			)
		);
	}

	/**
	 * Schedule a bounded retry through the current lease.
	 *
	 * @param array<string,mixed> $job_ref Exact current lease and revision reference.
	 * @param array<string,mixed> $job_retry Retry delay, attempt and error fingerprint.
	 * @return array<string,mixed>
	 */
	public function retry( array $job_ref, array $job_retry ): array {
		$ref   = $this->validate_job_ref( $job_ref );
		$retry = $this->validate_retry( $job_retry );
		if ( null === $ref || null === $retry ) {
			return self::failure( 'invalid_request' ); }
		$ready = $this->schema_ready();
		if ( null !== $ready ) {
			return $ready; }
		$now       = $this->now();
		$available = null === $now ? null : $this->add_seconds( $now, $retry['delay_seconds'] );
		if ( null === $now || null === $available ) {
			return self::failure( 'transient_failure', 'unavailable' ); }
		$mutation = $this->leased_mutation( $ref, "state = 'retry_wait', available_at = %s, reason_code = 'transient_failure', error_fingerprint = %s, updated_at = %s, lease_owner_fingerprint = NULL, lease_token_fingerprint = NULL, lease_expires_at = NULL", array( $available, $retry['error_fingerprint'], $now ), $now, 'retry_wait', $retry['expected_attempt'] );
		return $this->verify_mutation_result(
			$mutation,
			array(
				'revision'                => $ref['expected_revision'] + 1,
				'attempt'                 => $retry['expected_attempt'],
				'available_at'            => $available,
				'reason_code'             => 'transient_failure',
				'error_fingerprint'       => $retry['error_fingerprint'],
				'terminal_at'             => null,
				'updated_at'              => $now,
				'lease_owner_fingerprint' => null,
				'lease_token_fingerprint' => null,
				'lease_expires_at'        => null,
			)
		);
	}

	/**
	 * Record terminal failure through the current lease.
	 *
	 * @param array<string,mixed> $job_ref Exact current lease and revision reference.
	 * @param array<string,mixed> $job_failure Terminal failure reason and error fingerprint.
	 * @return array<string,mixed>
	 */
	public function fail( array $job_ref, array $job_failure ): array {
		$ref     = $this->validate_job_ref( $job_ref );
		$failure = $this->validate_failure( $job_failure );
		if ( null === $ref || null === $failure ) {
			return self::failure( 'invalid_request' ); }
		$ready = $this->schema_ready();
		if ( null !== $ready ) {
			return $ready; }
		$now = $this->now();
		if ( null === $now ) {
			return self::failure( 'transient_failure', 'unavailable' ); }
		$mutation = $this->leased_mutation( $ref, "state = 'failed', reason_code = 'permanent_failure', error_fingerprint = %s, terminal_at = %s, updated_at = %s, lease_owner_fingerprint = NULL, lease_token_fingerprint = NULL, lease_expires_at = NULL", array( $failure['error_fingerprint'], $now, $now ), $now, 'failed' );
		return $this->verify_mutation_result(
			$mutation,
			array(
				'revision'                => $ref['expected_revision'] + 1,
				'reason_code'             => 'permanent_failure',
				'error_fingerprint'       => $failure['error_fingerprint'],
				'terminal_at'             => $now,
				'updated_at'              => $now,
				'lease_owner_fingerprint' => null,
				'lease_token_fingerprint' => null,
				'lease_expires_at'        => null,
			)
		);
	}

	/**
	 * Quarantine the exact located job without discarding audit fields.
	 *
	 * @param array<string,mixed> $job_locator Exact job identity and expected revision.
	 * @param array<string,mixed> $job_quarantine Quarantine reason and error fingerprint.
	 * @return array<string,mixed>
	 */
	public function quarantine( array $job_locator, array $job_quarantine ): array {
		$locator    = $this->validate_locator( $job_locator );
		$quarantine = $this->validate_quarantine( $job_quarantine );
		if ( null === $locator || null === $quarantine ) {
			return self::failure( 'invalid_request' ); }
		$ready = $this->schema_ready();
		if ( null !== $ready ) {
			return $ready; }
		$now = $this->now();
		if ( null === $now ) {
			return self::failure( 'transient_failure', 'unavailable' ); }
		$mutation = $this->locator_mutation( $locator, "state = 'quarantined', reason_code = 'quarantined', error_fingerprint = %s, terminal_at = %s, updated_at = %s", array( $quarantine['error_fingerprint'], $now, $now ), $now, 'quarantined' );
		return $this->verify_mutation_result(
			$mutation,
			array(
				'revision'          => $locator['expected_revision'] + 1,
				'reason_code'       => 'quarantined',
				'error_fingerprint' => $quarantine['error_fingerprint'],
				'terminal_at'       => $now,
				'updated_at'        => $now,
			)
		);
	}

	/**
	 * Let the exact current lease quarantine the job.
	 *
	 * @param array<string,mixed> $job_ref Exact current lease and revision reference.
	 * @param array<string,mixed> $job_quarantine Quarantine reason and error fingerprint.
	 * @return array<string,mixed>
	 */
	public function quarantine_leased( array $job_ref, array $job_quarantine ): array {
		$ref        = $this->validate_job_ref( $job_ref );
		$quarantine = $this->validate_quarantine( $job_quarantine );
		if ( null === $ref || null === $quarantine ) {
			return self::failure( 'invalid_request' ); }
		$ready = $this->schema_ready();
		if ( null !== $ready ) {
			return $ready; }
		$now = $this->now();
		if ( null === $now ) {
			return self::failure( 'transient_failure', 'unavailable' ); }
		$mutation = $this->leased_mutation( $ref, "state = 'quarantined', reason_code = 'quarantined', error_fingerprint = %s, terminal_at = %s, updated_at = %s, lease_owner_fingerprint = NULL, lease_token_fingerprint = NULL, lease_expires_at = NULL", array( $quarantine['error_fingerprint'], $now, $now ), $now, 'quarantined' );
		return $this->verify_mutation_result(
			$mutation,
			array(
				'revision'                => $ref['expected_revision'] + 1,
				'reason_code'             => 'quarantined',
				'error_fingerprint'       => $quarantine['error_fingerprint'],
				'terminal_at'             => $now,
				'updated_at'              => $now,
				'lease_owner_fingerprint' => null,
				'lease_token_fingerprint' => null,
				'lease_expires_at'        => null,
			)
		);
	}

	/**
	 * Request cancellation against the exact current job revision.
	 *
	 * @param array<string,mixed> $job_locator Exact job identity and expected revision.
	 * @param array<string,mixed> $job_cancellation Cooperative cancellation reason.
	 * @return array<string,mixed>
	 */
	public function request_cancel( array $job_locator, array $job_cancellation ): array {
		$locator = $this->validate_locator( $job_locator );
		if ( null === $locator || null === $this->validate_cancellation( $job_cancellation ) ) {
			return self::failure( 'invalid_request' );
		}
		$ready = $this->schema_ready();
		if ( null !== $ready ) {
			return $ready; }
		$tables = $this->tables();
		if ( null === $tables ) {
			return self::failure( 'transient_failure', 'unavailable' ); }
		$readback = $this->read_row( $tables, $locator['job_id'] );
		if ( 'not_found' === $readback['state'] ) {
			return self::failure( 'not_found' ); }
		if ( 'database_error' === $readback['state'] ) {
			return self::failure( 'transient_failure', 'unavailable' ); }
		if ( 'malformed' === $readback['state'] ) {
			return self::failure( 'permanent_failure' ); }
		if ( 'accepted' !== $readback['state'] || ( $readback['row']['revision'] ?? null ) !== $locator['expected_revision'] ) {
			return self::failure( 'conflict' ); }
		$row = $readback['row'];
		// A missing source cannot produce a redacted envelope, so it is never mutated here.
		if ( true === ( $row['source_missing'] ?? false ) ) {
			return self::failure( 'permanent_failure' ); }
		$now = $this->now();
		if ( null === $now ) {
			return self::failure( 'transient_failure', 'unavailable' ); }
		if ( in_array( $row['state'], array( 'queued', 'retry_wait' ), true ) ) {
			$mutation = $this->cancel_unleased_mutation( $tables, $row, $now );
			return $this->verify_mutation_result(
				$mutation,
				array(
					'revision'                => $locator['expected_revision'] + 1,
					'state'                   => 'cancelled',
					'reason_code'             => 'cancelled',
					'error_fingerprint'       => null,
					'cancel_requested_at'     => $now,
					'terminal_at'             => $now,
					'updated_at'              => $now,
					'lease_owner_fingerprint' => null,
					'lease_token_fingerprint' => null,
					'lease_expires_at'        => null,
				)
			);
		}
		if ( 'leased' !== $row['state'] ) {
			return self::failure( 'conflict' ); }
		$mutation = $this->cancel_leased_mutation( $tables, $row, $now );
		return $this->verify_mutation_result(
			$mutation,
			array(
				'revision'            => $locator['expected_revision'] + 1,
				'state'               => 'leased',
				'cancel_requested_at' => $now,
				'terminal_at'         => null,
				'updated_at'          => $now,
				'reason_code'         => null,
				'error_fingerprint'   => null,
			)
		);
	}

	/**
	 * Let the current lease acknowledge cooperative cancellation.
	 *
	 * @param array<string,mixed> $job_ref Exact current lease and revision reference.
	 * @param array<string,mixed> $job_cancellation Cooperative cancellation reason.
	 * @return array<string,mixed>
	 */
	public function acknowledge_cancel( array $job_ref, array $job_cancellation ): array {
		$ref = $this->validate_job_ref( $job_ref );
		if ( null === $ref || null === $this->validate_cancellation( $job_cancellation ) ) {
			return self::failure( 'invalid_request' );
		}
		$ready = $this->schema_ready();
		if ( null !== $ready ) {
			return $ready; }
		$tables = $this->tables();
		if ( null === $tables ) {
			return self::failure( 'transient_failure', 'unavailable' ); }
		$readback = $this->read_row( $tables, $ref['job_id'] );
		if ( 'not_found' === $readback['state'] ) {
			return self::failure( 'not_found' ); }
		if ( 'database_error' === $readback['state'] ) {
			return self::failure( 'transient_failure', 'unavailable' ); }
		if ( 'malformed' === $readback['state'] ) {
			return self::failure( 'permanent_failure' ); }
		if ( 'accepted' !== $readback['state'] || ( $readback['row']['revision'] ?? null ) !== $ref['expected_revision'] ) {
			return self::failure( 'conflict' ); }
		$row = $readback['row'];
		if ( true === ( $row['source_missing'] ?? false ) ) {
			return self::failure( 'permanent_failure' ); }
		if ( 'leased' !== $row['state'] || null === $row['cancel_requested_at'] ) {
			return self::failure( 'conflict' ); }
		$now = $this->now();
		if ( null === $now ) {
			return self::failure( 'transient_failure', 'unavailable' ); }
		$mutation = $this->acknowledge_cancel_mutation( $tables, $ref, $row, $now );
		return $this->verify_mutation_result(
			$mutation,
			array(
				'revision'                => $ref['expected_revision'] + 1,
				'state'                   => 'cancelled',
				'reason_code'             => 'cancelled',
				'error_fingerprint'       => null,
				'cancel_requested_at'     => $row['cancel_requested_at'],
				'terminal_at'             => $now,
				'updated_at'              => $now,
				'lease_owner_fingerprint' => null,
				'lease_token_fingerprint' => null,
				'lease_expires_at'        => null,
			)
		);
	}

	/**
	 * Read the earliest pending time for queued, retry-wait and leased jobs of
	 * the supplied declared kinds without taking a lease or writing state.
	 * Queued and retry-wait jobs contribute their available_at; leased jobs
	 * contribute their lease_expires_at.
	 *
	 * @param array<string,mixed> $job_pending_request Declared kinds to inspect, and optionally the source_id whose jobs count.
	 * @return array<string,mixed> Finite pending read result.
	 */
	public function earliest_pending( array $job_pending_request ): array {
		$kinds = $this->validate_pending_request( $job_pending_request );
		if ( null === $kinds ) {
			return self::pending_failure( 'invalid_request' );
		}
		$ready = $this->schema_ready();
		if ( null !== $ready ) {
			return self::pending_failure( $ready['reason_code'], $ready['state'] );
		}
		$tables = $this->tables();
		if ( null === $tables ) {
			return self::pending_failure( 'transient_failure', 'unavailable' );
		}
		$source_filter = '';
		$source_args   = array();
		if ( isset( $job_pending_request['source_id'] ) ) {
			$source_filter = " AND EXISTS (SELECT 1 FROM {$tables['sources']} s WHERE s.id = j.source_id AND s.source_uuid = %s)";
			$source_args[] = $job_pending_request['source_id'];
		}
		$placeholders = implode( ', ', array_fill( 0, count( $kinds ), '%s' ) );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and placeholder count are constructor/validator controlled; kinds and the one-row limit are bound.
		$sql        = "SELECT CASE WHEN j.state = 'leased' THEN j.lease_expires_at ELSE j.available_at END AS available_at FROM {$tables['jobs']} j WHERE j.state IN ('queued', 'retry_wait', 'leased') AND j.terminal_at IS NULL AND j.job_kind IN ({$placeholders}){$source_filter} ORDER BY available_at ASC, j.id ASC LIMIT %d";
		$candidates = $this->select_rows( $sql, array_merge( $kinds, $source_args, array( 1 ) ) );
		if ( null === $candidates ) {
			return self::pending_failure( 'transient_failure', 'unavailable' );
		}
		if ( array() === $candidates ) {
			return self::pending_success( null, 'not_found' );
		}
		if ( 1 !== count( $candidates ) || array( 'available_at' ) !== array_keys( $candidates[0] ) ) {
			return self::pending_failure( 'transient_failure', 'unavailable' );
		}
		$available_at = $candidates[0]['available_at'] ?? null;
		if ( ! is_string( $available_at ) || ! self::valid_timestamp( $available_at ) ) {
			return self::pending_failure( 'transient_failure', 'unavailable' );
		}
		return self::pending_success( $available_at, 'accepted' );
	}

	/**
	 * Count jobs by kind and state through one bounded aggregate read without
	 * taking a lease or writing state.
	 *
	 * @param array<string,mixed> $job_status_request Bounded status read request.
	 * @return array<string,mixed> Finite status read result.
	 */
	public function counts_by_kind_and_state( array $job_status_request ): array {
		$declared_kinds = $this->declared_job_kinds();
		$declared_states = $this->declared_job_states();
		if ( null === $declared_kinds || null === $declared_states || array( 'schema_version' => self::JOB_SCHEMA_VERSION ) !== $job_status_request ) {
			return self::status_failure( 'invalid_request' );
		}
		$ready = $this->schema_ready();
		if ( null !== $ready ) {
			return self::status_failure( $ready['reason_code'], $ready['state'] );
		}
		$tables = $this->tables();
		if ( null === $tables ) {
			return self::status_failure( 'transient_failure', 'unavailable' );
		}
		$limit = count( $declared_kinds ) * count( $declared_states );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name is constructor controlled; the aggregate limit remains a bound placeholder.
		$sql  = "SELECT j.job_kind, j.state, COUNT(*) AS job_count FROM {$tables['jobs']} j GROUP BY j.job_kind, j.state ORDER BY j.job_kind ASC, j.state ASC LIMIT %d";
		$rows = $this->select_rows( $sql, array( $limit ) );
		if ( null === $rows || count( $rows ) > $limit ) {
			return self::status_failure( 'transient_failure', 'unavailable' );
		}
		$observed = array();
		foreach ( $rows as $row ) {
			if ( array( 'job_kind', 'state', 'job_count' ) !== array_keys( $row ) ) {
				return self::status_failure( 'transient_failure', 'unavailable' );
			}
			$row_kind  = $row['job_kind'];
			$row_state = $row['state'];
			$count     = self::database_positive_int( $row['job_count'] );
			if ( null === $count || ! is_string( $row_kind ) || ! in_array( $row_kind, $declared_kinds, true ) || ! is_string( $row_state ) || ! in_array( $row_state, $declared_states, true ) || isset( $observed[ $row_kind ][ $row_state ] ) ) {
				return self::status_failure( 'transient_failure', 'unavailable' );
			}
			$observed[ $row_kind ][ $row_state ] = $count;
		}
		$counts = array();
		foreach ( $declared_kinds as $kind ) {
			if ( ! isset( $observed[ $kind ] ) ) {
				continue;
			}
			$kind_counts = array();
			foreach ( $declared_states as $state ) {
				if ( isset( $observed[ $kind ][ $state ] ) ) {
					$kind_counts[ $state ] = $observed[ $kind ][ $state ];
				}
			}
			if ( array() !== $kind_counts ) {
				$counts[ $kind ] = $kind_counts;
			}
		}
		return array(
			'schema_version' => self::RESULT_SCHEMA_VERSION,
			'state'          => 'ok',
			'counts'         => $counts,
			'reason_code'    => 'accepted',
		);
	}

	/**
	 * Validate the worker, job kinds and bounded lease request.
	 *
	 * @param array<string,mixed> $request Worker, kind, batch and lease fields to validate.
	 * @return array<string,mixed>|null
	 */
	private function validate_claim_request( array $request ): ?array {
		$keys = array( 'schema_version', 'worker_fingerprint', 'kinds', 'limit', 'lease_seconds' );
		if ( array_keys( $request ) !== $keys || self::JOB_SCHEMA_VERSION !== $request['schema_version'] || ! self::valid_fingerprint( $request['worker_fingerprint'] ) || ! is_int( $request['limit'] ) || $request['limit'] < 1 || $request['limit'] > 25 || ! is_int( $request['lease_seconds'] ) || $request['lease_seconds'] < 30 || $request['lease_seconds'] > 86400 ) {
			return null;
		}
		$kinds = $this->valid_request_kinds( $request['kinds'] ?? null );
		if ( null === $kinds ) {
			return null;
		}
		return array(
			'worker_fingerprint' => $request['worker_fingerprint'],
			'kinds'              => $kinds,
			'limit'              => $request['limit'],
			'lease_seconds'      => $request['lease_seconds'],
		);
	}

	/**
	 * Validate the declared kinds list shared by claim, recovery and pending
	 * requests.
	 *
	 * @param mixed $kinds Candidate kinds list.
	 * @return array<int,string>|null
	 */
	private function valid_request_kinds( $kinds ): ?array {
		$declared_kinds = $this->declared_job_kinds();
		if ( null === $declared_kinds || ! is_array( $kinds ) || array() === $kinds || array_values( $kinds ) !== $kinds || count( $kinds ) > count( $declared_kinds ) ) {
			return null;
		}
		$seen = array();
		foreach ( $kinds as $kind ) {
			if ( ! is_string( $kind ) || ! in_array( $kind, $declared_kinds, true ) || isset( $seen[ $kind ] ) ) {
				return null;
			}
			$seen[ $kind ] = true;
		}
		return $kinds;
	}

	/**
	 * Validate the kinds list for the bounded pending-work read.
	 *
	 * @param array<string,mixed> $request Declared kinds request to validate.
	 * @return array<int,string>|null
	 */
	private function validate_pending_request( array $request ): ?array {
		$keys = array( 'schema_version', 'kinds' );
		if ( array_key_exists( 'source_id', $request ) ) {
			if ( ! self::valid_uuid( $request['source_id'] ) ) {
				return null;
			}
			$keys[] = 'source_id';
		}
		return array_keys( $request ) === $keys && self::JOB_SCHEMA_VERSION === $request['schema_version'] ? $this->valid_request_kinds( $request['kinds'] ?? null ) : null;
	}

	/**
	 * Validate the recovery schema, declared kinds and bounded batch size.
	 *
	 * @param array<string,mixed> $request Recovery schema, kinds and bounded batch size to validate.
	 * @return array<string,mixed>|null
	 */
	private function validate_recovery_request( array $request ): ?array {
		$keys = array( 'schema_version', 'kinds', 'limit' );
		if ( array_keys( $request ) !== $keys || self::JOB_SCHEMA_VERSION !== $request['schema_version'] || ! is_int( $request['limit'] ) || $request['limit'] < 1 || $request['limit'] > 25 ) {
			return null;
		}
		$kinds = $this->valid_request_kinds( $request['kinds'] ?? null );
		if ( null === $kinds ) {
			return null;
		}
		return array(
			'kinds' => $kinds,
			'limit' => $request['limit'],
		);
	}

	/**
	 * Require the finite cancellation schema and reason.
	 *
	 * @param array<string,mixed> $cancellation Cancellation schema and reason to validate.
	 * @return array<string,bool>|null
	 */
	private function validate_cancellation( array $cancellation ): ?array {
		$keys = array( 'schema_version', 'reason_code' );
		return array_keys( $cancellation ) === $keys && self::JOB_SCHEMA_VERSION === $cancellation['schema_version'] && 'cancelled' === $cancellation['reason_code'] ? array( 'accepted' => true ) : null;
	}

	/**
	 * Validate the job UUID and expected revision.
	 *
	 * @param array<string,mixed> $locator Validated job identity and expected revision.
	 * @return array<string,mixed>|null
	 */
	private function validate_locator( array $locator ): ?array {
		$keys = array( 'schema_version', 'job_id', 'expected_revision' );
		return array_keys( $locator ) === $keys && self::JOB_SCHEMA_VERSION === $locator['schema_version'] && self::valid_uuid( $locator['job_id'] ) && is_int( $locator['expected_revision'] ) && $locator['expected_revision'] > 0 ? array(
			'job_id'            => $locator['job_id'],
			'expected_revision' => $locator['expected_revision'],
		) : null;
	}

	/**
	 * Validate the lease token and job/checkpoint revisions.
	 *
	 * @param array<string,mixed> $ref Validated lease token and revision reference.
	 * @return array<string,mixed>|null
	 */
	private function validate_job_ref( array $ref ): ?array {
		$keys = array( 'schema_version', 'job_id', 'lease_token', 'expected_revision', 'checkpoint_revision' );
		if ( array_keys( $ref ) !== $keys || self::JOB_SCHEMA_VERSION !== $ref['schema_version'] || ! self::valid_uuid( $ref['job_id'] ) || ! self::valid_fingerprint( $ref['lease_token'] ) || ! is_int( $ref['expected_revision'] ) || $ref['expected_revision'] < 1 || ! is_int( $ref['checkpoint_revision'] ) || $ref['checkpoint_revision'] < 0 ) {
			return null; }
		return array(
			'job_id'                  => $ref['job_id'],
			'lease_token'             => $ref['lease_token'],
			'lease_token_fingerprint' => hash( 'sha256', $ref['lease_token'] ),
			'expected_revision'       => $ref['expected_revision'],
			'checkpoint_revision'     => $ref['checkpoint_revision'],
		);
	}

	/**
	 * Validate checkpoint revisions, cursor binding and progress counts.
	 *
	 * @param array<string,mixed> $checkpoint Checkpoint revision, cursor and counter candidate.
	 * @return array<string,mixed>|null
	 */
	private function validate_checkpoint( array $checkpoint ): ?array {
		$keys = array( 'schema_version', 'expected_checkpoint_revision', 'next_checkpoint_revision', 'cursor_id', 'cursor_fingerprint', 'counts' );
		if ( array_keys( $checkpoint ) !== $keys || self::JOB_SCHEMA_VERSION !== $checkpoint['schema_version'] || ! is_int( $checkpoint['expected_checkpoint_revision'] ) || $checkpoint['expected_checkpoint_revision'] < 0 || ! is_int( $checkpoint['next_checkpoint_revision'] ) || $checkpoint['next_checkpoint_revision'] < 1 || ! self::valid_cursor_pair( $checkpoint['cursor_id'], $checkpoint['cursor_fingerprint'] ) ) {
			return null; }
		$counts = $this->validate_counts( $checkpoint['counts'] );
		if ( null === $counts ) {
			return null; }
		return array(
			'expected_checkpoint_revision' => $checkpoint['expected_checkpoint_revision'],
			'next_checkpoint_revision'     => $checkpoint['next_checkpoint_revision'],
			'cursor_id'                    => $checkpoint['cursor_id'],
			'cursor_fingerprint'           => $checkpoint['cursor_fingerprint'],
			'counts'                       => $counts,
			'completed_units'              => $counts['completed_units'] ?? 0,
			'total_units'                  => $counts['total_units'] ?? null,
		);
	}

	/**
	 * Validate the completion reason and progress counts.
	 *
	 * @param array<string,mixed> $completion Completion reason and counter candidate.
	 * @return array<string,mixed>|null
	 */
	private function validate_completion( array $completion ): ?array {
		$keys = array( 'schema_version', 'reason_code', 'counts' );
		if ( array_keys( $completion ) !== $keys || self::JOB_SCHEMA_VERSION !== $completion['schema_version'] || 'accepted' !== $completion['reason_code'] ) {
			return null; }
		$counts = $this->validate_counts( $completion['counts'] );
		return null === $counts ? null : array(
			'counts'          => $counts,
			'completed_units' => $counts['completed_units'] ?? 0,
			'total_units'     => $counts['total_units'] ?? null,
		);
	}

	/**
	 * Validate bounded retry delay, expected attempt and error fingerprint.
	 *
	 * @param array<string,mixed> $retry Retry delay, attempt and error candidate.
	 * @return array<string,mixed>|null
	 */
	private function validate_retry( array $retry ): ?array {
		$keys = array( 'schema_version', 'reason_code', 'delay_seconds', 'expected_attempt', 'error_fingerprint' );
		return array_keys( $retry ) === $keys && self::JOB_SCHEMA_VERSION === $retry['schema_version'] && 'transient_failure' === $retry['reason_code'] && is_int( $retry['delay_seconds'] ) && $retry['delay_seconds'] >= 1 && $retry['delay_seconds'] <= 86400 && is_int( $retry['expected_attempt'] ) && $retry['expected_attempt'] >= 1 && self::valid_fingerprint( $retry['error_fingerprint'] ) ? array(
			'delay_seconds'     => $retry['delay_seconds'],
			'expected_attempt'  => $retry['expected_attempt'],
			'error_fingerprint' => $retry['error_fingerprint'],
		) : null;
	}

	/**
	 * Validate the terminal-failure reason and error fingerprint.
	 *
	 * @param array<string,mixed> $failure Terminal failure reason and error candidate.
	 * @return array<string,mixed>|null
	 */
	private function validate_failure( array $failure ): ?array {
		$keys = array( 'schema_version', 'reason_code', 'error_fingerprint' );
		return array_keys( $failure ) === $keys && self::JOB_SCHEMA_VERSION === $failure['schema_version'] && 'permanent_failure' === $failure['reason_code'] && self::valid_fingerprint( $failure['error_fingerprint'] ) ? array( 'error_fingerprint' => $failure['error_fingerprint'] ) : null;
	}

	/**
	 * Validate the quarantine reason and error fingerprint.
	 *
	 * @param array<string,mixed> $quarantine Quarantine reason and error candidate.
	 * @return array<string,mixed>|null
	 */
	private function validate_quarantine( array $quarantine ): ?array {
		$keys = array( 'schema_version', 'reason_code', 'error_fingerprint' );
		return array_keys( $quarantine ) === $keys && self::JOB_SCHEMA_VERSION === $quarantine['schema_version'] && 'quarantined' === $quarantine['reason_code'] && self::valid_fingerprint( $quarantine['error_fingerprint'] ) ? array( 'error_fingerprint' => $quarantine['error_fingerprint'] ) : null;
	}

	/**
	 * Require both cursor fields absent or a matching identifier and fingerprint.
	 *
	 * @param mixed $cursor_id Opaque cursor identifier, or null.
	 * @param mixed $fingerprint SHA-256 fingerprint of the cursor identifier, or null.
	 * @return bool
	 */
	private static function valid_cursor_pair( $cursor_id, $fingerprint ): bool {
		if ( null === $cursor_id && null === $fingerprint ) {
			return true; }
		return self::valid_opaque_id( $cursor_id ) && self::valid_fingerprint( $fingerprint ) && hash_equals( $fingerprint, hash( 'sha256', $cursor_id ) );
	}

	/**
	 * Validate opaque cursor text without coercion.
	 *
	 * @param mixed $value Opaque cursor identifier candidate.
	 * @return bool
	 */
	private static function valid_opaque_id( $value ): bool {
		if ( ! is_string( $value ) || strlen( $value ) < 1 || strlen( $value ) > 191 || trim( $value ) !== $value || 1 === preg_match( '/[\x00-\x1F\x7F]/', $value ) ) {
			return false; }
		return function_exists( 'mb_check_encoding' ) ? mb_check_encoding( $value, 'UTF-8' ) : 1 === preg_match( '//u', $value );
	}

	/**
	 * Validate bounded named progress counters and their total/completed relation.
	 *
	 * @param mixed $counts Named nonnegative progress counters.
	 * @return array<string,int>|null
	 */
	private function validate_counts( $counts ): ?array {
		if ( ! is_array( $counts ) || count( $counts ) > 16 ) {
			return null; }
		$out = array();
		foreach ( $counts as $key => $value ) {
			if ( ! is_string( $key ) || 1 !== preg_match( '/^[a-z][a-z0-9_]{0,31}$/D', $key ) || ! is_int( $value ) || $value < 0 || $value > 9007199254740991 ) {
				return null; }
			$out[ $key ] = $value;
		}
		if ( array_key_exists( 'total_units', $out ) && ( ! array_key_exists( 'completed_units', $out ) || $out['completed_units'] > $out['total_units'] ) ) {
			return null; }
		return $out;
	}

	/**
	 * Obtain a valid lease token from the injected token source.
	 *
	 * @return string|null
	 */
	private function new_lease_token(): ?string {
		try {
			$token = call_user_func( $this->lease_token_factory );
		} catch ( Throwable $exception ) {
			return null; }
		if ( is_string( $token ) && 32 === strlen( $token ) ) {
			$token = bin2hex( $token ); }
		return self::valid_fingerprint( $token ) ? $token : null;
	}

	/**
	 * Extend a validated UTC timestamp by a bounded interval.
	 *
	 * @param string $timestamp UTC timestamp to extend.
	 * @param int    $seconds Nonnegative number of seconds to add.
	 * @return string|null
	 */
	private function add_seconds( string $timestamp, int $seconds ): ?string {
		if ( ! self::valid_timestamp( $timestamp ) || $seconds < 0 || $seconds > 86400 ) {
			return null; }
		try {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $timestamp, new DateTimeZone( 'UTC' ) );
		} catch ( Throwable $exception ) {
			return null; }
		if ( false === $date ) {
			return null; }
		try {
			$result = $date->modify( '+' . $seconds . ' seconds' )->format( 'Y-m-d H:i:s' );
		} catch ( Throwable $exception ) {
			return null; }
		return self::valid_timestamp( $result ) ? $result : null;
	}

	/**
	 * Prepare a fixed-fragment query and retain database uncertainty.
	 *
	 * @param string           $sql SQL assembled from internally validated fixed fragments.
	 * @param array<int,mixed> $args Prepared values in placeholder order.
	 * @return array<int,array<string,mixed>>|null
	 */
	private function select_rows( string $sql, array $args ): ?array {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL -- The SQL is assembled only from validated fixed fragments; every value is bound below.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return null; }
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately above with all values bound.
			$rows = $this->wpdb->get_results( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return null; }
		if ( $this->has_error() || null === $rows || false === $rows || ! is_array( $rows ) ) {
			return null; }
		return $rows;
	}

	/**
	 * Write a lease using the observed row and source guards.
	 *
	 * @param array<string,string> $tables Validated source and job table identifiers.
	 * @param array<string,mixed>  $row Validated private job row.
	 * @param string               $worker Worker identity fingerprint.
	 * @param string               $token_fingerprint Fingerprint of the lease token.
	 * @param string               $expires Lease-expiration UTC timestamp.
	 * @param string               $now Current validated UTC timestamp.
	 * @return bool
	 */
	private function claim_lease_update( array $tables, array $row, string $worker, string $token_fingerprint, string $expires, string $now ): bool {
		$source_guard = null === $row['source_numeric_id'] ? '' : " AND EXISTS (SELECT 1 FROM {$tables['sources']} s WHERE s.id = j.source_id AND s.source_uuid = %s AND s.configuration_generation = %d)";
		$args         = array( $worker, $token_fingerprint, $expires, $now, $row['job_uuid'], $row['revision'], $row['state'], $row['attempt'], $now );
		if ( '' !== $source_guard ) {
			$args[] = $row['source_id'];
			$args[] = $row['source_configuration_generation']; }
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names and fixed state fragments are validated; values are bound below.
		$sql = "UPDATE {$tables['jobs']} j SET j.state = 'leased', j.revision = j.revision + 1, j.attempt = j.attempt + 1, j.lease_owner_fingerprint = %s, j.lease_token_fingerprint = %s, j.lease_expires_at = %s, j.reason_code = NULL, j.error_fingerprint = NULL, j.updated_at = %s WHERE j.job_uuid = %s AND j.revision = %d AND j.state = %s AND j.terminal_at IS NULL AND j.attempt = %d AND j.attempt < j.max_attempts AND j.available_at <= %s AND j.cancel_requested_at IS NULL AND j.lease_owner_fingerprint IS NULL AND j.lease_token_fingerprint IS NULL AND j.lease_expires_at IS NULL{$source_guard}";
		return $this->execute_update( $sql, $args );
	}

	/**
	 * Write a guarded terminal claim outcome.
	 *
	 * @param array<string,string> $tables Validated source and job table identifiers.
	 * @param array<string,mixed>  $row Validated private job row.
	 * @param string               $now Current validated UTC timestamp.
	 * @param string               $reason Finite outcome reason label.
	 * @param string               $state Requested job or operation state label.
	 * @return bool
	 */
	private function claim_terminal_update( array $tables, array $row, string $now, string $reason, string $state ): bool {
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name is constructor validated and values remain placeholders.
		$sql = "UPDATE {$tables['jobs']} SET state = %s, revision = revision + 1, reason_code = %s, error_fingerprint = NULL, terminal_at = %s, updated_at = %s WHERE job_uuid = %s AND revision = %d AND state = %s AND terminal_at IS NULL AND attempt >= max_attempts AND available_at <= %s AND cancel_requested_at IS NULL";
		return $this->execute_update( $sql, array( $state, $reason, $now, $now, $row['job_uuid'], $row['revision'], $row['state'], $now ) );
	}

	/**
	 * Apply source-aware quarantine using the observed row guards.
	 *
	 * @param array<string,string> $tables Validated source and job table identifiers.
	 * @param array<string,mixed>  $row Validated private job row.
	 * @param string               $now Current validated UTC timestamp.
	 * @param bool                 $drift Whether source generation drift caused quarantine.
	 * @return bool
	 */
	private function claim_source_quarantine( array $tables, array $row, string $now, bool $drift ): bool {
		$join             = $drift ? " JOIN {$tables['sources']} s ON s.id = j.source_id" : " LEFT JOIN {$tables['sources']} s ON s.id = j.source_id";
		$source_condition = $drift ? 's.configuration_generation <> j.source_configuration_generation' : 's.id IS NULL';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names are constructor validated; source state fragments are fixed.
		$sql = "UPDATE {$tables['jobs']} j{$join} SET j.state = 'quarantined', j.revision = j.revision + 1, j.reason_code = 'stale_generation', j.error_fingerprint = NULL, j.terminal_at = %s, j.updated_at = %s WHERE j.job_uuid = %s AND j.revision = %d AND j.state = %s AND j.terminal_at IS NULL AND j.available_at <= %s AND j.cancel_requested_at IS NULL AND {$source_condition}";
		return $this->execute_update( $sql, array( $now, $now, $row['job_uuid'], $row['revision'], $row['state'], $now ) );
	}

	/**
	 * Apply a lease-guarded mutation and verify its revisioned readback.
	 *
	 * @param array<string,mixed> $ref Validated lease token and revision reference.
	 * @param string              $set_sql Internally selected update assignments.
	 * @param array<int,mixed>    $set_args Prepared assignment values in placeholder order.
	 * @param string              $now Current validated UTC timestamp.
	 * @param string              $expected_state Job state required by the update guard.
	 * @param int|null            $expected_attempt Attempt required by the guard, or null when unconstrained.
	 * @return array<string,mixed>
	 */
	private function leased_mutation( array $ref, string $set_sql, array $set_args, string $now, string $expected_state, ?int $expected_attempt = null ): array {
		$tables = $this->tables();
		if ( null === $tables ) {
			return self::failure( 'transient_failure', 'unavailable' ); }
		$where  = "job_uuid = %s AND revision = %d AND checkpoint_revision = %d AND state = 'leased' AND terminal_at IS NULL AND lease_token_fingerprint = %s AND lease_expires_at > %s AND cancel_requested_at IS NULL";
		$args   = $set_args;
		$args[] = $ref['job_id'];
		$args[] = $ref['expected_revision'];
		$args[] = $ref['checkpoint_revision'];
		$args[] = $ref['lease_token_fingerprint'];
		$args[] = $now;
		if ( null !== $expected_attempt ) {
			$where .= ' AND attempt = %d AND attempt < max_attempts';
			$args[] = $expected_attempt; }
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed guarded update fragments are selected by this class; all caller values are bound.
		$sql = "UPDATE {$tables['jobs']} SET {$set_sql}, revision = revision + 1 WHERE {$where}";
		if ( ! $this->execute_update( $sql, $args ) ) {
			return self::failure( 'conflict' ); }
		$readback = $this->read_mutation( $tables, $ref['job_id'] );
		return null === $readback || $readback['revision'] !== $ref['expected_revision'] + 1 || $readback['state'] !== $expected_state || $readback['envelope']['updated_at'] !== $now ? self::failure( 'transient_failure', 'unavailable' ) : self::success( $readback['envelope'] );
	}

	/**
	 * Apply a locator-guarded mutation and verify its readback.
	 *
	 * @param array<string,mixed> $locator Validated job identity and expected revision.
	 * @param string              $set_sql Internally selected update assignments.
	 * @param array<int,mixed>    $set_args Prepared assignment values in placeholder order.
	 * @param string              $now Current validated UTC timestamp.
	 * @param string              $expected_state Job state required by the update guard.
	 * @return array<string,mixed>
	 */
	private function locator_mutation( array $locator, string $set_sql, array $set_args, string $now, string $expected_state ): array {
		$tables = $this->tables();
		if ( null === $tables ) {
			return self::failure( 'transient_failure', 'unavailable' ); }
		$args   = $set_args;
		$args[] = $locator['job_id'];
		$args[] = $locator['expected_revision'];
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Fixed guarded update fragments are selected by this class; all caller values are bound.
		$sql = "UPDATE {$tables['jobs']} SET {$set_sql}, revision = revision + 1 WHERE job_uuid = %s AND revision = %d AND state IN ('queued', 'retry_wait') AND terminal_at IS NULL AND lease_owner_fingerprint IS NULL AND lease_token_fingerprint IS NULL AND lease_expires_at IS NULL AND cancel_requested_at IS NULL";
		if ( ! $this->execute_update( $sql, $args ) ) {
			return self::failure( 'conflict' ); }
		$readback = $this->read_mutation( $tables, $locator['job_id'] );
		return null === $readback || $readback['revision'] !== $locator['expected_revision'] + 1 || $readback['state'] !== $expected_state || $readback['envelope']['updated_at'] !== $now ? self::failure( 'transient_failure', 'unavailable' ) : self::success( $readback['envelope'] );
	}

	/**
	 * Compare mutation readback with the required field values.
	 *
	 * @param array<string,mixed> $result Finite mutation readback result.
	 * @param array<string,mixed> $expected Required field values for the readback.
	 * @return array<string,mixed>
	 */
	private function verify_mutation_result( array $result, array $expected ): array {
		if ( 'ok' !== ( $result['state'] ?? null ) || ! is_array( $result['job_envelope'] ?? null ) ) {
			return $result; }
		foreach ( $expected as $field => $value ) {
			if ( ! array_key_exists( $field, $result['job_envelope'] ) || $result['job_envelope'][ $field ] !== $value ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}
		}
		return $result;
	}

	/**
	 * Check terminal claim state and lease cleanup after readback.
	 *
	 * @param array<string,string> $tables Validated source and job table identifiers.
	 * @param array<string,mixed>  $before Validated job row observed before the mutation.
	 * @param string               $state Requested job or operation state label.
	 * @param string               $reason Finite outcome reason label.
	 * @param string               $now Current validated UTC timestamp.
	 * @param bool                 $allow_missing_source Whether an exact missing-source row may be retained.
	 * @return bool
	 */
	private function claim_terminal_postcondition( array $tables, array $before, string $state, string $reason, string $now, bool $allow_missing_source = false ): bool {
		$readback = $this->read_mutation( $tables, $before['job_uuid'], $allow_missing_source );
		return null !== $readback && $readback['revision'] === $before['revision'] + 1 && $readback['state'] === $state && $readback['reason_code'] === $reason && $readback['terminal_at'] === $now;
	}

	/**
	 * Build the source identity and generation guard for the observed job.
	 *
	 * @param array<string,string> $tables Validated source and job table identifiers.
	 * @param array<string,mixed>  $row Validated private job row.
	 * @return array{sql:string,args:array<int,mixed>}
	 */
	private function source_exists_guard( array $tables, array $row ): array {
		if ( null === $row['source_numeric_id'] ) {
			return array(
				'sql'  => '',
				'args' => array(),
			);
		}
		return array(
			'sql'  => " AND EXISTS (SELECT 1 FROM {$tables['sources']} s WHERE s.id = j.source_id AND s.source_uuid = %s)",
			'args' => array( $row['source_id'] ),
		);
	}

	/**
	 * Cancel an unleased row through its observed revision and source guard.
	 *
	 * @param array<string,string> $tables Validated source and job table identifiers.
	 * @param array<string,mixed>  $row Validated private job row.
	 * @param string               $now Current validated UTC timestamp.
	 * @return array<string,mixed>
	 */
	private function cancel_unleased_mutation( array $tables, array $row, string $now ): array {
		$guard = $this->source_exists_guard( $tables, $row );
		$args  = array( $now, $now, $now, $row['job_uuid'], $row['revision'] );
		$args  = array_merge( $args, $guard['args'] );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names and the source guard are constructor-controlled; values remain bound.
		$sql    = "UPDATE {$tables['jobs']} j SET j.state = 'cancelled', j.revision = j.revision + 1, j.cancel_requested_at = %s, j.reason_code = 'cancelled', j.error_fingerprint = NULL, j.terminal_at = %s, j.updated_at = %s, j.lease_owner_fingerprint = NULL, j.lease_token_fingerprint = NULL, j.lease_expires_at = NULL WHERE j.job_uuid = %s AND j.revision = %d AND j.state IN ('queued', 'retry_wait') AND j.terminal_at IS NULL AND j.lease_owner_fingerprint IS NULL AND j.lease_token_fingerprint IS NULL AND j.lease_expires_at IS NULL AND j.cancel_requested_at IS NULL{$guard['sql']}";
		$status = $this->execute_update_status( $sql, $args );
		if ( null === $status ) {
			return self::failure( 'transient_failure', 'unavailable' ); }
		return 1 === $status ? $this->mutation_readback( $tables, $row['job_uuid'], false ) : self::failure( 'conflict' );
	}

	/**
	 * Record a cooperative cancellation request through the observed row guards.
	 *
	 * @param array<string,string> $tables Validated source and job table identifiers.
	 * @param array<string,mixed>  $row Validated private job row.
	 * @param string               $now Current validated UTC timestamp.
	 * @return array<string,mixed>
	 */
	private function cancel_leased_mutation( array $tables, array $row, string $now ): array {
		$guard = $this->source_exists_guard( $tables, $row );
		$args  = array( $now, $now, $row['job_uuid'], $row['revision'] );
		$args  = array_merge( $args, $guard['args'] );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names and the source guard are constructor-controlled; values remain bound.
		$sql    = "UPDATE {$tables['jobs']} j SET j.revision = j.revision + 1, j.cancel_requested_at = %s, j.updated_at = %s WHERE j.job_uuid = %s AND j.revision = %d AND j.state = 'leased' AND j.terminal_at IS NULL AND j.lease_owner_fingerprint IS NOT NULL AND j.lease_token_fingerprint IS NOT NULL AND j.lease_expires_at IS NOT NULL AND j.cancel_requested_at IS NULL{$guard['sql']}";
		$status = $this->execute_update_status( $sql, $args );
		if ( null === $status ) {
			return self::failure( 'transient_failure', 'unavailable' ); }
		return 1 === $status ? $this->mutation_readback( $tables, $row['job_uuid'], false ) : self::failure( 'conflict' );
	}

	/**
	 * Clear the current lease while recording acknowledged cancellation.
	 *
	 * @param array<string,string> $tables Validated source and job table identifiers.
	 * @param array<string,mixed>  $ref Validated lease token and revision reference.
	 * @param array<string,mixed>  $row Validated private job row.
	 * @param string               $now Current validated UTC timestamp.
	 * @return array<string,mixed>
	 */
	private function acknowledge_cancel_mutation( array $tables, array $ref, array $row, string $now ): array {
		$guard = $this->source_exists_guard( $tables, $row );
		$args  = array( $now, $now, $ref['job_id'], $ref['expected_revision'], $ref['checkpoint_revision'], $ref['lease_token_fingerprint'], $now );
		$args  = array_merge( $args, $guard['args'] );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names and the source guard are constructor-controlled; values remain bound.
		$sql    = "UPDATE {$tables['jobs']} j SET j.state = 'cancelled', j.revision = j.revision + 1, j.reason_code = 'cancelled', j.error_fingerprint = NULL, j.terminal_at = %s, j.updated_at = %s, j.lease_owner_fingerprint = NULL, j.lease_token_fingerprint = NULL, j.lease_expires_at = NULL WHERE j.job_uuid = %s AND j.revision = %d AND j.checkpoint_revision = %d AND j.state = 'leased' AND j.terminal_at IS NULL AND j.lease_token_fingerprint = %s AND j.lease_expires_at > %s AND j.cancel_requested_at IS NOT NULL{$guard['sql']}";
		$status = $this->execute_update_status( $sql, $args );
		if ( null === $status ) {
			return self::failure( 'transient_failure', 'unavailable' ); }
		if ( 0 === $status ) {
			return self::failure( 'conflict' ); }
		$final = $this->read_mutation( $tables, $ref['job_id'] );
		return null === $final ? self::failure( 'transient_failure', 'unavailable' ) : self::success( $final['envelope'] );
	}

	/**
	 * Write one guarded transition for an expired lease.
	 *
	 * @param array<string,string> $tables Validated source and job table identifiers.
	 * @param array<string,mixed>  $row Validated private job row.
	 * @param string               $now Current validated UTC timestamp.
	 * @param string               $outcome Selected recovery transition.
	 * @return int|null 1 for a mutation, 0 for a compare-and-swap loser, null for database uncertainty.
	 */
	private function recover_expired_update( array $tables, array $row, string $now, string $outcome ): ?int {
		if ( 'retried' === $outcome ) {
			$set = "j.state = 'retry_wait', j.revision = j.revision + 1, j.available_at = %s, j.reason_code = 'transient_failure', j.error_fingerprint = NULL, j.terminal_at = NULL, j.updated_at = %s, j.lease_owner_fingerprint = NULL, j.lease_token_fingerprint = NULL, j.lease_expires_at = NULL";
		} else {
			$state  = 'cancelled' === $outcome ? 'cancelled' : 'failed';
			$reason = 'cancelled' === $outcome ? 'cancelled' : 'permanent_failure';
			$set    = "j.state = '{$state}', j.revision = j.revision + 1, j.reason_code = '{$reason}', j.error_fingerprint = NULL, j.terminal_at = %s, j.updated_at = %s, j.lease_owner_fingerprint = NULL, j.lease_token_fingerprint = NULL, j.lease_expires_at = NULL";
		}
		$args  = array( $now, $now, $row['job_uuid'], $row['revision'], $row['lease_token_fingerprint'], $row['lease_expires_at'], $now );
		$where = "j.job_uuid = %s AND j.revision = %d AND j.state = 'leased' AND j.terminal_at IS NULL AND j.lease_token_fingerprint = %s AND j.lease_expires_at = %s AND j.lease_expires_at <= %s";
		if ( null !== $row['cancel_requested_at'] ) {
			$where .= ' AND j.cancel_requested_at = %s';
			$args[] = $row['cancel_requested_at'];
		} else {
			$where .= ' AND j.cancel_requested_at IS NULL';
		}
		if ( 'retried' === $outcome ) {
			$where .= ' AND j.attempt < j.max_attempts';
		} elseif ( 'failed' === $outcome ) {
			$where .= ' AND j.attempt >= j.max_attempts';
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name and fixed transition fragments are internal; all row facts are bound.
		$sql = "UPDATE {$tables['jobs']} j SET {$set} WHERE {$where}";
		return $this->execute_update_status( $sql, $args );
	}

	/**
	 * Check revision and state fields after expired-lease recovery.
	 *
	 * @param array<string,mixed> $row Validated private job row.
	 * @param array<string,mixed> $before Validated job row observed before the mutation.
	 * @param string              $now Current validated UTC timestamp.
	 * @param string              $outcome Selected recovery transition.
	 * @return bool
	 */
	private function recovery_postcondition( array $row, array $before, string $now, string $outcome ): bool {
		if ( $row['revision'] !== $before['revision'] + 1 || $row['attempt'] !== $before['attempt'] || $row['checkpoint_revision'] !== $before['checkpoint_revision'] || $row['completed_units'] !== $before['completed_units'] || $row['total_units'] !== $before['total_units'] || $row['updated_at'] !== $now || null !== $row['error_fingerprint'] || null !== $row['lease_owner_fingerprint'] || null !== $row['lease_token_fingerprint'] || null !== $row['lease_expires_at'] ) {
			return false;
		}
		if ( 'retried' === $outcome ) {
			return 'retry_wait' === $row['state'] && $row['available_at'] === $now && 'transient_failure' === $row['reason_code'] && null === $row['terminal_at'] && null === $row['cancel_requested_at'];
		}
		$reason = 'cancelled' === $outcome ? 'cancelled' : 'permanent_failure';
		return ( 'cancelled' === $outcome ? 'cancelled' : 'failed' ) === $row['state'] && $row['reason_code'] === $reason && $row['available_at'] === $before['available_at'] && $row['terminal_at'] === $now && ( 'cancelled' === $outcome ? $row['cancel_requested_at'] === $before['cancel_requested_at'] : null === $row['cancel_requested_at'] );
	}

	/**
	 * Read the exact private job row needed for a mutation.
	 *
	 * @param array<string,string> $tables Validated source and job table identifiers.
	 * @param string               $job_uuid Exact job UUID.
	 * @param bool                 $allow_missing_source Whether an exact missing-source row may be retained.
	 * @return array<string,mixed>|null
	 */
	private function read_mutation( array $tables, string $job_uuid, bool $allow_missing_source = false ): ?array {
		$readback = $this->read_row( $tables, $job_uuid, null, null, $allow_missing_source );
		return 'accepted' === ( $readback['state'] ?? null ) ? $readback['row'] : null;
	}

	/**
	 * Convert mutation readback into the finite operation result.
	 *
	 * @param array<string,string> $tables Validated source and job table identifiers.
	 * @param string               $job_uuid Exact job UUID.
	 * @param bool                 $allow_missing_source Whether an exact missing-source row may be retained.
	 * @return array<string,mixed>
	 */
	private function mutation_readback( array $tables, string $job_uuid, bool $allow_missing_source ): array {
		$readback = $this->read_mutation( $tables, $job_uuid, $allow_missing_source );
		return null === $readback ? self::failure( 'transient_failure', 'unavailable' ) : self::success( $readback['envelope'] );
	}

	/**
	 * Prepare and execute fixed update SQL with bound values.
	 *
	 * @param string           $sql SQL assembled from internally validated fixed fragments.
	 * @param array<int,mixed> $args Prepared values in placeholder order.
	 * @return bool
	 */
	private function execute_update( string $sql, array $args ): bool {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL -- The SQL is assembled only from validated fixed fragments; every value is bound below.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false; }
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately above with all values bound.
			$result = $this->wpdb->query( $query );
		} catch ( Throwable $exception ) {
			return false; }
		return false !== $result && 1 === (int) $result && ! $this->has_error();
	}

	/**
	 * Return the guarded update count while retaining database uncertainty.
	 *
	 * @param string           $sql SQL assembled from internally validated fixed fragments.
	 * @param array<int,mixed> $args Prepared values in placeholder order.
	 * @return int|null 1 for one row, 0 for a compare-and-swap loser, null for uncertainty.
	 */
	private function execute_update_status( string $sql, array $args ): ?int {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL -- The SQL is assembled only from validated fixed fragments; every value is bound below.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return null; }
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Prepared immediately above with all values bound.
			$result = $this->wpdb->query( $query );
		} catch ( Throwable $exception ) {
			return null; }
		if ( false === $result || $this->has_error() ) {
			return null; }
		return 1 === (int) $result ? 1 : ( 0 === (int) $result ? 0 : null );
	}

	/**
	 * Validate the job envelope against declared payload and source requirements.
	 *
	 * @param array<string,mixed> $command Validated immutable job command.
	 * @return array<string,mixed>|null
	 */
	private function validate_command( array $command ): ?array {
		$keys = array( 'schema_version', 'kind', 'payload_schema_version', 'max_attempts', 'idempotency_fingerprint', 'source_id', 'source_configuration_generation', 'payload' );
		if ( array_keys( $command ) !== $keys || self::JOB_SCHEMA_VERSION !== $command['schema_version'] || ! is_string( $command['kind'] ) || ! is_int( $command['payload_schema_version'] ) || $command['payload_schema_version'] < 1 || ! is_int( $command['max_attempts'] ) || $command['max_attempts'] < 1 || $command['max_attempts'] > self::MAX_ATTEMPTS || ! self::valid_fingerprint( $command['idempotency_fingerprint'] ) || ! is_array( $command['payload'] ) ) {
			return null;
		}
		$schema         = $this->contract();
		$declared_kinds = $this->declared_job_kinds();
		if ( null === $schema || null === $declared_kinds || ! in_array( $command['kind'], $declared_kinds, true ) || ! isset( $schema['job_contract']['payload_schemas'][ $command['kind'] ] ) || ! is_array( $schema['job_contract']['payload_schemas'][ $command['kind'] ] ) || ! array_key_exists( $command['payload_schema_version'], $schema['job_contract']['payload_schemas'][ $command['kind'] ] ) ) {
			return null;
		}
		$ownership = $this->source_ownership_for_kind( $command['kind'] );
		if ( 'required' === $ownership ) {
			if ( ! self::valid_uuid( $command['source_id'] ) || ! is_int( $command['source_configuration_generation'] ) || $command['source_configuration_generation'] < 1 ) {
				return null;
			}
		} elseif ( 'forbidden' === $ownership ) {
			if ( null !== $command['source_id'] || null !== $command['source_configuration_generation'] ) {
				return null;
			}
		} else {
			return null;
		}
		return array(
			'schema_version'                  => $command['schema_version'],
			'kind'                            => $command['kind'],
			'payload_schema_version'          => $command['payload_schema_version'],
			'max_attempts'                    => $command['max_attempts'],
			'idempotency_fingerprint'         => $command['idempotency_fingerprint'],
			'source_id'                       => $command['source_id'],
			'source_configuration_generation' => $command['source_configuration_generation'],
			'payload'                         => $command['payload'],
		);
	}

	/**
	 * Read the declared job payload contract at its exact contract version.
	 *
	 * @return array<string,mixed>|null
	 */
	private function contract(): ?array {
		try {
			$schema = Free_Library_Source_Boundary_Contract::get_schema();
		} catch ( Throwable $exception ) {
			return null;
		}
		return self::CONTRACT_SCHEMA_VERSION === ( $schema['schema_version'] ?? null ) && isset( $schema['job_contract']['payload_schemas'] ) && is_array( $schema['job_contract']['payload_schemas'] ) ? $schema : null;
	}

	/**
	 * Return one explicitly declared payload schema for a job kind/version.
	 *
	 * @param string $kind Job kind used for payload schema lookup.
	 * @param int    $version Declared payload schema version.
	 * @return array<string,string>|null
	 */
	private function declared_payload_schema( string $kind, int $version ): ?array {
		$schema = $this->contract();
		if ( null === $schema || ! isset( $schema['job_contract']['payload_schemas'][ $kind ] ) || ! is_array( $schema['job_contract']['payload_schemas'][ $kind ] ) || ! array_key_exists( $version, $schema['job_contract']['payload_schemas'][ $kind ] ) || ! is_array( $schema['job_contract']['payload_schemas'][ $kind ][ $version ] ) ) {
			return null;
		}
		return $schema['job_contract']['payload_schemas'][ $kind ][ $version ];
	}

	/**
	 * Return the job kinds declared by the source boundary contract.
	 *
	 * @return array<int,string>|null
	 */
	private function declared_job_kinds(): ?array {
		$schema = $this->contract();
		$finite = null === $schema ? null : ( $schema['finite_values'] ?? null );
		$kinds  = is_array( $finite ) ? ( $finite['job_kinds'] ?? null ) : null;
		if ( null === $schema || ! self::valid_kind_list( $kinds ) || array_keys( $schema['job_contract']['payload_schemas'] ) !== $kinds ) {
			return null;
		}
		return $kinds;
	}

	/**
	 * Return the job states declared by the source boundary contract.
	 *
	 * @return array<int,string>|null
	 */
	private function declared_job_states(): ?array {
		$schema = $this->contract();
		$finite = null === $schema ? null : ( $schema['finite_values'] ?? null );
		$states = is_array( $finite ) ? ( $finite['job_states'] ?? null ) : null;
		return self::valid_kind_list( $states ) ? $states : null;
	}

	/**
	 * Resolve the contract's source-ownership rule for one job kind.
	 *
	 * @param string $kind Declared job kind.
	 * @return string|null 'required', 'forbidden', or null when undeclared.
	 */
	private function source_ownership_for_kind( string $kind ): ?string {
		$schema    = $this->contract();
		$kinds     = $this->declared_job_kinds();
		$ownership = null === $schema ? null : ( $schema['job_contract']['source_ownership'] ?? null );
		$required  = is_array( $ownership ) ? ( $ownership['required_for'] ?? null ) : null;
		$forbidden = is_array( $ownership ) ? ( $ownership['forbidden_for'] ?? null ) : null;
		if ( null === $kinds || ! in_array( $kind, $kinds, true ) || ! self::valid_kind_list( $required ) || ! self::valid_kind_list( $forbidden ) || array() !== array_intersect( $required, $forbidden ) || array() !== array_diff( $kinds, array_merge( $required, $forbidden ) ) || array() !== array_diff( array_merge( $required, $forbidden ), $kinds ) ) {
			return null;
		}
		return in_array( $kind, $required, true ) ? 'required' : 'forbidden';
	}

	/**
	 * Validate one non-empty list of unique non-empty strings.
	 *
	 * @param mixed $values Candidate list.
	 * @return bool Whether the list is valid.
	 */
	private static function valid_kind_list( $values ): bool {
		if ( ! is_array( $values ) || array() === $values || array_values( $values ) !== $values ) {
			return false;
		}
		$seen = array();
		foreach ( $values as $value ) {
			if ( ! is_string( $value ) || '' === $value || isset( $seen[ $value ] ) ) {
				return false;
			}
			$seen[ $value ] = true;
		}
		return true;
	}

	/**
	 * Encode the immutable command identity and derive its fingerprint.
	 *
	 * @param array<string,mixed> $command Validated immutable job command.
	 * @param array<string,mixed> $payload Validated job payload.
	 * @return string|null
	 */
	private function command_fingerprint( array $command, array $payload ): ?string {
		$encoded = Free_Library_Source_Canonical_JSON::encode(
			array(
				'kind'                            => $command['kind'],
				'payload_schema_version'          => $command['payload_schema_version'],
				'max_attempts'                    => $command['max_attempts'],
				'source_id'                       => $command['source_id'],
				'source_configuration_generation' => $command['source_configuration_generation'],
				'payload'                         => $payload,
			)
		);
		return 'accepted' === ( $encoded['state'] ?? null ) && self::valid_fingerprint( $encoded['fingerprint'] ?? null ) ? $encoded['fingerprint'] : null;
	}

	/**
	 * Require the injected proof of the exact source-schema version.
	 *
	 * @return array<string,mixed>
	 */
	private function schema_ready(): ?array {
		try {
			if ( null === $this->schema_verifier ) {
				return self::failure( 'not_ready', 'unavailable' );
			}
			$report = is_callable( $this->schema_verifier ) ? call_user_func( $this->schema_verifier ) : $this->schema_verifier->verify();
		} catch ( Throwable $exception ) {
			return self::failure( 'not_ready', 'unavailable' );
		}
		if ( ! is_array( $report ) || true !== ( $report['verified'] ?? null ) || 'verify' !== ( $report['phase'] ?? null ) || self::SOURCE_SCHEMA_VERSION !== ( $report['schema_version'] ?? null ) || self::SOURCE_SCHEMA_VERSION !== ( $report['target_schema_version'] ?? null ) || 'verified' !== ( $report['status'] ?? null ) || 'verified' !== ( $report['phase_state'] ?? null ) || 'ready' !== ( $report['schema_state'] ?? null ) || 'valid' !== ( $report['marker_state'] ?? null ) || 'ready' !== ( $report['marker_status'] ?? null ) || self::SOURCE_SCHEMA_VERSION !== ( $report['marker_schema_version'] ?? null ) || ! isset( $report['writes']['tables'], $report['writes']['options'], $report['errors'] ) || ! is_array( $report['writes']['tables'] ) || ! is_array( $report['writes']['options'] ) || array() !== $report['writes']['tables'] || array() !== $report['writes']['options'] || ! is_array( $report['errors'] ) || array() !== $report['errors'] ) {
			return self::failure( 'not_ready', 'unavailable' );
		}
		return null;
	}

	/**
	 * Build the source and job table identifiers from the validated prefix.
	 *
	 * @return array<string,string>|null
	 */
	private function tables(): ?array {
		if ( ! preg_match( '/^[A-Za-z0-9_]+$/D', $this->table_prefix ) ) {
			return null;
		}
		return array(
			'sources' => $this->table_prefix . 'catalogue_sources',
			'jobs'    => $this->table_prefix . 'durable_jobs',
		);
	}

	/**
	 * Read the exact source UUID and configuration generation.
	 *
	 * @param string $table Validated source table identifier.
	 * @param string $source_uuid Exact source UUID.
	 * @return array<string,mixed>
	 */
	private function read_source( string $table, string $source_uuid ): array {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table name is derived from the constructor-validated site prefix; the UUID remains bound.
			$query = $this->wpdb->prepare( "SELECT id, source_uuid, configuration_generation FROM {$table} WHERE source_uuid = %s LIMIT 1", $source_uuid );
			if ( ! is_string( $query ) || '' === $query ) {
				return array( 'state' => 'database_error' );
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The SELECT is prepared immediately above with its only caller value bound.
			$row = $this->wpdb->get_row( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return array( 'state' => 'database_error' );
		}
		if ( $this->has_error() ) {
			return array( 'state' => 'database_error' );
		}
		if ( null === $row || false === $row ) {
			return array( 'state' => 'not_found' );
		}
		if ( ! is_array( $row ) || array( 'id', 'source_uuid', 'configuration_generation' ) !== array_keys( $row ) ) {
			return array( 'state' => 'database_error' );
		}
		$id = self::database_positive_int( $row['id'] );
		if ( null === $id || ! self::valid_uuid( $row['source_uuid'] ) ) {
			return array( 'state' => 'database_error' );
		}
		$generation = self::database_positive_int( $row['configuration_generation'] );
		if ( null === $generation ) {
			return array( 'state' => 'database_error' );
		}
		return array(
			'state'                    => 'accepted',
			'id'                       => $id,
			'source_uuid'              => $row['source_uuid'],
			'configuration_generation' => $generation,
		);
	}

	/**
	 * Insert a job with exact source-generation and idempotency guards.
	 *
	 * @param array<string,string> $tables Validated source and job table identifiers.
	 * @param array<string,mixed>  $command Validated immutable job command.
	 * @param string               $payload Canonical payload JSON.
	 * @param string               $job_uuid Exact job UUID.
	 * @param string               $timestamp Validated UTC timestamp.
	 * @return array<string,string>
	 */
	private function insert_job( array $tables, array $command, string $payload, string $job_uuid, string $timestamp ): array {
		$source_bound = null !== $command['source_id'];
		if ( $source_bound ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Both table names are constructor-validated; the source row and every variable value remain exact bound predicates/placeholders.
			$sql  = "INSERT INTO {$tables['jobs']} (job_uuid, job_kind, payload_schema_version, idempotency_fingerprint, source_id, source_configuration_generation, state, revision, attempt, max_attempts, checkpoint_revision, checkpoint_fingerprint, completed_units, total_units, available_at, lease_owner_fingerprint, lease_token_fingerprint, lease_expires_at, cancel_requested_at, payload, checkpoint, result, reason_code, error_fingerprint, created_at, updated_at, terminal_at) SELECT %s, %s, %d, %s, s.id, s.configuration_generation, 'queued', 1, 0, %d, 0, NULL, 0, NULL, %s, NULL, NULL, NULL, NULL, %s, NULL, NULL, NULL, NULL, %s, %s, NULL FROM {$tables['sources']} s WHERE s.source_uuid = %s AND s.configuration_generation = %d LIMIT 1";
			$args = array( $job_uuid, $command['kind'], $command['payload_schema_version'], $command['idempotency_fingerprint'], $command['max_attempts'], $timestamp, $payload, $timestamp, $timestamp, $command['source_id'], $command['source_configuration_generation'] );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table is constructor-validated and every variable value remains a placeholder.
			$sql  = "INSERT INTO {$tables['jobs']} (job_uuid, job_kind, payload_schema_version, idempotency_fingerprint, source_id, source_configuration_generation, state, revision, attempt, max_attempts, checkpoint_revision, checkpoint_fingerprint, completed_units, total_units, available_at, lease_owner_fingerprint, lease_token_fingerprint, lease_expires_at, cancel_requested_at, payload, checkpoint, result, reason_code, error_fingerprint, created_at, updated_at, terminal_at) VALUES (%s, %s, %d, %s, NULL, NULL, 'queued', 1, 0, %d, 0, NULL, 0, NULL, %s, NULL, NULL, NULL, NULL, %s, NULL, NULL, NULL, NULL, %s, %s, NULL)";
			$args = array( $job_uuid, $command['kind'], $command['payload_schema_version'], $command['idempotency_fingerprint'], $command['max_attempts'], $timestamp, $payload, $timestamp, $timestamp );
		}
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The SQL is assembled immediately above from validated/fixed fragments and every variable value is bound here.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return array( 'state' => 'failed' );
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The INSERT is prepared immediately above with exact values.
			$result = $this->wpdb->query( $query );
		} catch ( Throwable $exception ) {
			return array( 'state' => 'failed' );
		}
		if ( false !== $result && 1 === (int) $result && ! $this->has_error() ) {
			return array( 'state' => 'inserted' );
		}
		if ( $source_bound && false !== $result && 0 === (int) $result && ! $this->has_error() ) {
			return array( 'state' => 'source_guard_failed' );
		}
		return array( 'state' => $this->is_duplicate_error() ? 'duplicate' : 'failed' );
	}

	/**
	 * Read the complete private row and turn it into a verified redacted envelope.
	 * The optional kind/fingerprint pair is used only for duplicate-key lookup.
	 *
	 * @param array<string,string> $tables Validated source and job table identifiers.
	 * @param string|null          $job_uuid Exact job UUID, or null for kind/fingerprint lookup.
	 * @param string|null          $kind Job kind for idempotency lookup, or null.
	 * @param string|null          $fingerprint Idempotency fingerprint for kind lookup, or null.
	 * @param bool                 $allow_missing_source Whether an exact missing-source row may be retained.
	 * @return array<string,mixed>
	 */
	private function read_row( array $tables, ?string $job_uuid = null, ?string $kind = null, ?string $fingerprint = null, bool $allow_missing_source = false ): array {
		$where = null !== $job_uuid ? 'j.job_uuid = %s' : 'j.job_kind = %s AND j.idempotency_fingerprint = %s';
		$args  = null !== $job_uuid ? array( $job_uuid ) : array( $kind, $fingerprint );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Both table names and the two possible WHERE fragments are internally validated/selected; lookup values remain placeholders.
		$sql = "SELECT j.id, j.job_uuid, j.job_kind, j.payload_schema_version, j.idempotency_fingerprint, j.source_id, j.source_configuration_generation, j.state, j.revision, j.attempt, j.max_attempts, j.checkpoint_revision, j.checkpoint_fingerprint, j.completed_units, j.total_units, j.available_at, j.lease_owner_fingerprint, j.lease_token_fingerprint, j.lease_expires_at, j.cancel_requested_at, j.payload, j.checkpoint, j.result, j.reason_code, j.error_fingerprint, j.created_at, j.updated_at, j.terminal_at, s.source_uuid AS projected_source_uuid, s.configuration_generation AS projected_source_configuration_generation FROM {$tables['jobs']} j LEFT JOIN {$tables['sources']} s ON s.id = j.source_id WHERE {$where} LIMIT 1";
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The SQL is assembled immediately above from validated/fixed fragments and only exact locator values are bound here.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return array( 'state' => 'database_error' );
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The SELECT is prepared immediately above with its exact locator values.
			$row = $this->wpdb->get_row( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return array( 'state' => 'database_error' );
		}
		if ( $this->has_error() ) {
			return array( 'state' => 'database_error' );
		}
		if ( null === $row || false === $row ) {
			return array( 'state' => 'not_found' );
		}
		$normalized = $this->normalize_row( $row, $allow_missing_source );
		return null === $normalized ? array( 'state' => 'malformed' ) : array(
			'state' => 'accepted',
			'row'   => $normalized,
		);
	}

	/**
	 * Validate stored job, source, lease and encoded-envelope invariants.
	 *
	 * @param mixed $row Raw database job and source projection.
	 * @param bool  $allow_missing_source Whether an exact missing-source row may be retained.
	 * @return array<string,mixed>|null
	 */
	private function normalize_row( $row, bool $allow_missing_source = false ): ?array {
		$keys = array( 'id', 'job_uuid', 'job_kind', 'payload_schema_version', 'idempotency_fingerprint', 'source_id', 'source_configuration_generation', 'state', 'revision', 'attempt', 'max_attempts', 'checkpoint_revision', 'checkpoint_fingerprint', 'completed_units', 'total_units', 'available_at', 'lease_owner_fingerprint', 'lease_token_fingerprint', 'lease_expires_at', 'cancel_requested_at', 'payload', 'checkpoint', 'result', 'reason_code', 'error_fingerprint', 'created_at', 'updated_at', 'terminal_at', 'projected_source_uuid', 'projected_source_configuration_generation' );
		if ( ! is_array( $row ) || array_keys( $row ) !== $keys ) {
			return null;
		}
		$id                     = self::database_positive_int( $row['id'] );
		$source_id              = null === $row['source_id'] ? null : self::database_positive_int( $row['source_id'] );
		$source_generation      = null === $row['source_configuration_generation'] ? null : self::database_positive_int( $row['source_configuration_generation'] );
		$projected_generation   = null === $row['projected_source_configuration_generation'] ? null : self::database_positive_int( $row['projected_source_configuration_generation'] );
		$payload_schema_version = self::database_positive_int( $row['payload_schema_version'] );
		$checkpoint_revision    = self::database_nonnegative_int( $row['checkpoint_revision'] );
		$completed_units        = self::database_nonnegative_int( $row['completed_units'] );
		$total_units            = null === $row['total_units'] ? null : self::database_nonnegative_int( $row['total_units'] );
		$job_kind             = $row['job_kind'] ?? null;
		if ( null === $id || ! is_string( $job_kind ) ) {
			return null;
		}
		$declared_job_kinds   = $this->declared_job_kinds();
		$ownership            = $this->source_ownership_for_kind( $job_kind );
		$required_source      = 'required' === $ownership;
		$forbidden_source     = 'forbidden' === $ownership;
		$source_missing       = null !== $source_id && ( null === $row['projected_source_uuid'] || null === $projected_generation );
		if ( null === $declared_job_kinds || null === $ownership || ! self::valid_uuid( $row['job_uuid'] ) || ! in_array( $job_kind, $declared_job_kinds, true ) || null === $payload_schema_version || ! $this->declared_payload_schema( $job_kind, $payload_schema_version ) || ( $required_source && ( null === $source_id || null === $source_generation ) ) || ( $forbidden_source && ( null !== $source_id || null !== $source_generation ) ) || ( null === $source_id && ( null !== $row['projected_source_uuid'] || null !== $projected_generation ) ) || ( ! $source_missing && null !== $source_id && ( ! self::valid_uuid( $row['projected_source_uuid'] ) || null === $projected_generation ) ) || ( $source_missing && ! $allow_missing_source ) ) {
			return null;
		}
		$revision     = self::database_positive_int( $row['revision'] );
		$attempt      = self::database_nonnegative_int( $row['attempt'] );
		$max_attempts = self::database_positive_int( $row['max_attempts'] );
		$states       = array( 'queued', 'leased', 'retry_wait', 'succeeded', 'failed', 'cancelled', 'quarantined' );
		$reasons      = array( 'accepted', 'stale_generation', 'transient_failure', 'permanent_failure', 'cancelled', 'quarantined' );
		if ( null === $revision || null === $attempt || null === $max_attempts || null === $checkpoint_revision || null === $completed_units || $completed_units > 9007199254740991 || ( null !== $row['total_units'] && ( null === $total_units || $total_units > 9007199254740991 ) ) || $max_attempts > self::MAX_ATTEMPTS || $attempt > $max_attempts || ! is_string( $row['state'] ) || ! in_array( $row['state'], $states, true ) || ! self::valid_fingerprint( $row['idempotency_fingerprint'] ) || ! self::valid_timestamp( $row['available_at'] ) || ! self::valid_timestamp( $row['created_at'] ) || ! self::valid_timestamp( $row['updated_at'] ) || $row['updated_at'] < $row['created_at'] || ( null !== $row['lease_owner_fingerprint'] && ! self::valid_fingerprint( $row['lease_owner_fingerprint'] ) ) || ( null !== $row['lease_token_fingerprint'] && ! self::valid_fingerprint( $row['lease_token_fingerprint'] ) ) || ( null !== $row['lease_expires_at'] && ! self::valid_timestamp( $row['lease_expires_at'] ) ) || ( null !== $row['cancel_requested_at'] && ! self::valid_timestamp( $row['cancel_requested_at'] ) ) || ( null !== $row['terminal_at'] && ! self::valid_timestamp( $row['terminal_at'] ) ) || ( null !== $row['error_fingerprint'] && ! self::valid_fingerprint( $row['error_fingerprint'] ) ) || ( null !== $row['reason_code'] && ( ! is_string( $row['reason_code'] ) || ! in_array( $row['reason_code'], $reasons, true ) ) ) || ( null !== $total_units && $completed_units > $total_units ) ) {
			return null;
		}
		if ( in_array( $row['state'], array( 'queued', 'retry_wait' ), true ) && ( null !== $row['lease_owner_fingerprint'] || null !== $row['lease_token_fingerprint'] || null !== $row['lease_expires_at'] || null !== $row['cancel_requested_at'] || null !== $row['terminal_at'] ) ) {
			return null; }
		if ( 'leased' === $row['state'] && ( null === $row['lease_owner_fingerprint'] || null === $row['lease_token_fingerprint'] || null === $row['lease_expires_at'] || null !== $row['terminal_at'] || $attempt < 1 || null !== $row['reason_code'] || null !== $row['error_fingerprint'] || null !== $row['result'] ) ) {
			return null; }
		if ( in_array( $row['state'], array( 'succeeded', 'failed', 'cancelled', 'quarantined' ), true ) && ( null === $row['terminal_at'] || $row['terminal_at'] !== $row['updated_at'] || null !== $row['lease_owner_fingerprint'] || null !== $row['lease_token_fingerprint'] || null !== $row['lease_expires_at'] ) ) {
			return null; }
		if ( 'queued' === $row['state'] && ( 1 !== $revision || 0 !== $attempt || $row['available_at'] !== $row['created_at'] || $row['available_at'] !== $row['updated_at'] || 0 !== $checkpoint_revision || 0 !== $completed_units || null !== $row['total_units'] || null !== $row['checkpoint_fingerprint'] || null !== $row['checkpoint'] || null !== $row['result'] || null !== $row['reason_code'] || null !== $row['error_fingerprint'] ) ) {
			return null; }
		if ( 'retry_wait' === $row['state'] && ( $attempt < 1 || 'transient_failure' !== $row['reason_code'] || null !== $row['result'] ) ) {
			return null; }
		if ( 'succeeded' === $row['state'] && ( 'accepted' !== $row['reason_code'] || null !== $row['error_fingerprint'] || null !== $row['cancel_requested_at'] ) ) {
			return null; }
		if ( 'failed' === $row['state'] && ( 'permanent_failure' !== $row['reason_code'] || null !== $row['result'] || null !== $row['cancel_requested_at'] ) ) {
			return null; }
		if ( 'cancelled' === $row['state'] && ( 'cancelled' !== $row['reason_code'] || null !== $row['error_fingerprint'] || null !== $row['result'] ) ) {
			return null; }
		if ( 'quarantined' === $row['state'] && ( null !== $row['result'] || null !== $row['cancel_requested_at'] || ( ! ( 'stale_generation' === $row['reason_code'] && null === $row['error_fingerprint'] ) && ! ( 'quarantined' === $row['reason_code'] && self::valid_fingerprint( $row['error_fingerprint'] ) ) ) ) ) {
			return null; }
		$checkpoint        = null;
		$checkpoint_counts = null;
		if ( 0 === $checkpoint_revision ) {
			if ( null !== $row['checkpoint_fingerprint'] || null !== $row['checkpoint'] ) {
				return null; }
		} else {
			if ( ! self::valid_fingerprint( $row['checkpoint_fingerprint'] ) ) {
				return null; }
			$checkpoint        = $this->decode_document( $row['checkpoint'], $row['checkpoint_fingerprint'] );
			$checkpoint_counts = null === $checkpoint ? null : $this->validate_counts( $checkpoint['counts'] ?? null );
			if ( null === $checkpoint || ! $this->has_exact_keys( $checkpoint, array( 'schema_version', 'revision', 'cursor_id', 'cursor_fingerprint', 'counts', 'updated_at' ) ) || self::JOB_SCHEMA_VERSION !== $checkpoint['schema_version'] || $checkpoint['revision'] !== $checkpoint_revision || ! self::valid_timestamp( $checkpoint['updated_at'] ) || $checkpoint['updated_at'] > $row['updated_at'] || ! self::valid_cursor_pair( $checkpoint['cursor_id'], $checkpoint['cursor_fingerprint'] ) || null === $checkpoint_counts || $checkpoint['counts'] !== $checkpoint_counts ) {
				return null; }
			$checkpoint = self::project_checkpoint_state( $checkpoint );
			if ( null === $checkpoint ) {
				return null; }
		}
		$result        = null;
		$result_counts = null;
		if ( null !== $row['result'] ) {
			$result        = $this->decode_document( $row['result'], null );
			$result_counts = null === $result ? null : $this->validate_counts( $result['counts'] ?? null );
			if ( null === $result || ! $this->has_exact_keys( $result, array( 'schema_version', 'reason_code', 'counts', 'completed_at' ) ) || self::JOB_SCHEMA_VERSION !== $result['schema_version'] || 'accepted' !== $result['reason_code'] || null === $result_counts || $result['counts'] !== $result_counts || ! self::valid_timestamp( $result['completed_at'] ) || $result['completed_at'] !== $row['terminal_at'] ) {
				return null; }
			$result = self::project_completion_result( $result );
			if ( null === $result ) {
				return null; }
		} elseif ( 'succeeded' === $row['state'] ) {
			return null; }
		$progress_counts    = 'succeeded' === $row['state'] ? $result_counts : $checkpoint_counts;
		$expected_completed = null === $progress_counts ? 0 : ( $progress_counts['completed_units'] ?? 0 );
		$expected_total     = null === $progress_counts ? null : ( $progress_counts['total_units'] ?? null );
		if ( $completed_units !== $expected_completed || $total_units !== $expected_total ) {
			return null; }
		$payload_result = $this->decode_payload_and_verify( $row['payload'], $job_kind, $payload_schema_version );
		if ( null === $payload_result ) {
			return null;
		}
		if ( $source_missing ) {
			return array(
				'revision'                        => $revision,
				'job_uuid'                        => $row['job_uuid'],
				'state'                           => $row['state'],
				'attempt'                         => $attempt,
				'max_attempts'                    => $max_attempts,
				'checkpoint_revision'             => $checkpoint_revision,
				'completed_units'                 => $completed_units,
				'total_units'                     => $total_units,
				'available_at'                    => $row['available_at'],
				'updated_at'                      => $row['updated_at'],
				'source_numeric_id'               => $source_id,
				'source_id'                       => null,
				'source_configuration_generation' => $source_generation,
				'projected_source_configuration_generation' => null,
				'source_missing'                  => true,
				'reason_code'                     => $row['reason_code'],
				'error_fingerprint'               => $row['error_fingerprint'],
				'cancel_requested_at'             => $row['cancel_requested_at'],
				'lease_owner_fingerprint'         => $row['lease_owner_fingerprint'],
				'lease_token_fingerprint'         => $row['lease_token_fingerprint'],
				'lease_expires_at'                => $row['lease_expires_at'],
				'terminal_at'                     => $row['terminal_at'],
				'envelope'                        => null,
			);
		}
		$payload_value        = $payload_result['value'];
		$command              = array(
			'schema_version'                  => self::JOB_SCHEMA_VERSION,
			'kind'                            => $row['job_kind'],
			'payload_schema_version'          => $payload_schema_version,
			'max_attempts'                    => $max_attempts,
			'idempotency_fingerprint'         => $row['idempotency_fingerprint'],
			'source_id'                       => $row['projected_source_uuid'],
			'source_configuration_generation' => $source_generation,
			'payload'                         => $payload_value,
		);
		$identity_fingerprint = $this->command_fingerprint(
			array(
				'kind'                            => $row['job_kind'],
				'payload_schema_version'          => $payload_schema_version,
				'max_attempts'                    => $max_attempts,
				'source_id'                       => $row['projected_source_uuid'],
				'source_configuration_generation' => $source_generation,
			),
			$payload_value
		);
		if ( null === $identity_fingerprint || ! hash_equals( $row['idempotency_fingerprint'], $identity_fingerprint ) ) {
			return null;
		}
		$envelope = array(
			'schema_version'          => self::JOB_SCHEMA_VERSION,
			'job_id'                  => $row['job_uuid'],
			'command'                 => $command,
			'state'                   => $row['state'],
			'revision'                => $revision,
			'attempt'                 => $attempt,
			'max_attempts'            => $max_attempts,
			'checkpoint_revision'     => $checkpoint_revision,
			'checkpoint_fingerprint'  => $row['checkpoint_fingerprint'],
			'checkpoint'              => $checkpoint,
			'completed_units'         => $completed_units,
			'total_units'             => $total_units,
			'available_at'            => $row['available_at'],
			'lease_owner_fingerprint' => $row['lease_owner_fingerprint'],
			'lease_token_fingerprint' => $row['lease_token_fingerprint'],
			'lease_expires_at'        => $row['lease_expires_at'],
			'cancel_requested_at'     => $row['cancel_requested_at'],
			'result'                  => $result,
			'reason_code'             => $row['reason_code'],
			'error_fingerprint'       => $row['error_fingerprint'],
			'created_at'              => $row['created_at'],
			'updated_at'              => $row['updated_at'],
			'terminal_at'             => $row['terminal_at'],
		);
		return array(
			'revision'                                  => $revision,
			'job_uuid'                                  => $row['job_uuid'],
			'kind'                                      => $row['job_kind'],
			'state'                                     => $row['state'],
			'attempt'                                   => $attempt,
			'max_attempts'                              => $max_attempts,
			'checkpoint_revision'                       => $checkpoint_revision,
			'completed_units'                           => $completed_units,
			'total_units'                               => $total_units,
			'available_at'                              => $row['available_at'],
			'updated_at'                                => $row['updated_at'],
			'cancel_requested_at'                       => $row['cancel_requested_at'],
			'lease_owner_fingerprint'                   => $row['lease_owner_fingerprint'],
			'lease_token_fingerprint'                   => $row['lease_token_fingerprint'],
			'lease_expires_at'                          => $row['lease_expires_at'],
			'reason_code'                               => $row['reason_code'],
			'error_fingerprint'                         => $row['error_fingerprint'],
			'terminal_at'                               => $row['terminal_at'],
			'command'                                   => $command,
			'idempotency_fingerprint'                   => $row['idempotency_fingerprint'],
			'source_id'                                 => $row['projected_source_uuid'],
			'source_numeric_id'                         => $source_id,
			'source_configuration_generation'           => $source_generation,
			'projected_source_configuration_generation' => $projected_generation,
			'payload'                                   => $payload_result['payload'],
			'source_missing'                            => false,
			'envelope'                                  => $envelope,
		);
	}

	/**
	 * Retain only the accepted checkpoint fields after document validation.
	 *
	 * @param array<string,mixed> $state Validated checkpoint document.
	 * @return array<string,mixed>|null
	 */
	private static function project_checkpoint_state( array $state ): ?array {
		return isset( $state['schema_version'], $state['revision'], $state['counts'], $state['updated_at'] ) && array_key_exists( 'cursor_id', $state ) && array_key_exists( 'cursor_fingerprint', $state ) ? array(
			'schema_version'     => $state['schema_version'],
			'revision'           => $state['revision'],
			'cursor_id'          => $state['cursor_id'],
			'cursor_fingerprint' => $state['cursor_fingerprint'],
			'counts'             => $state['counts'],
			'updated_at'         => $state['updated_at'],
		) : null;
	}

	/**
	 * Retain only the accepted completion fields after document validation.
	 *
	 * @param array<string,mixed> $result Validated completion document.
	 * @return array<string,mixed>|null
	 */
	private static function project_completion_result( array $result ): ?array {
		return isset( $result['schema_version'], $result['reason_code'], $result['counts'], $result['completed_at'] ) ? array(
			'schema_version' => $result['schema_version'],
			'reason_code'    => $result['reason_code'],
			'counts'         => $result['counts'],
			'completed_at'   => $result['completed_at'],
		) : null;
	}

	/**
	 * Decode canonical payload data and revalidate it through the handler registry.
	 *
	 * @param mixed  $json Stored canonical job payload JSON.
	 * @param string $kind Job kind used for payload schema lookup.
	 * @param int    $schema_version Declared payload schema version.
	 * @return array<string,mixed>|null
	 */
	private function decode_payload_and_verify( $json, string $kind, int $schema_version ): ?array {
		if ( ! is_string( $json ) ) {
			return null;
		}
		try {
			$value = json_decode( $json, true, Free_Library_Source_Canonical_JSON::MAX_DEPTH, JSON_BIGINT_AS_STRING | JSON_THROW_ON_ERROR );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( ! is_array( $value ) ) {
			return null;
		}
		$schema      = $this->contract();
		$field_types = $schema['job_contract']['payload_schemas'][ $kind ][ $schema_version ] ?? null;
		if ( ! is_array( $field_types ) || count( $field_types ) !== count( $value ) || array_diff( array_keys( $field_types ), array_keys( $value ) ) || array_diff( array_keys( $value ), array_keys( $field_types ) ) ) {
			return null;
		}
		$ordered = array();
		foreach ( $field_types as $field => $type ) {
			if ( ! array_key_exists( $field, $value ) ) {
				return null;
			}
			$ordered[ $field ] = $value[ $field ];
		}
		$validated = $this->handler_registry->validate_payload( $kind, $schema_version, $ordered );
		return 'accepted' === ( $validated['state'] ?? null ) && $validated['payload'] === $json ? array(
			'payload' => $json,
			'value'   => $ordered,
		) : null;
	}

	/**
	 * Decode canonical JSON and verify an optional fingerprint.
	 *
	 * @param mixed       $json Stored canonical JSON document.
	 * @param string|null $expected_fingerprint Expected document fingerprint, or null when no comparison is requested.
	 * @return array<string,mixed>|null
	 */
	private function decode_document( $json, ?string $expected_fingerprint ): ?array {
		if ( ! is_string( $json ) || '' === $json || strlen( $json ) > Free_Library_Source_Canonical_JSON::MAX_ENCODED_BYTES ) {
			return null; }
		try {
			$value = json_decode( $json, true, Free_Library_Source_Canonical_JSON::MAX_DEPTH, JSON_BIGINT_AS_STRING | JSON_THROW_ON_ERROR );
		} catch ( Throwable $exception ) {
			return null; }
		if ( ! is_array( $value ) ) {
			return null; }
		$encoded = Free_Library_Source_Canonical_JSON::encode( $value, $expected_fingerprint );
		if ( 'accepted' !== ( $encoded['state'] ?? null ) || $encoded['payload'] !== $json ) {
			return null; }
		return $value;
	}

	/**
	 * Compare a document with the complete expected field set.
	 *
	 * @param mixed             $value Document whose complete field set must match.
	 * @param array<int,string> $keys Complete expected document field names.
	 * @return bool
	 */
	private function has_exact_keys( $value, array $keys ): bool {
		return is_array( $value ) && count( $keys ) === count( $value ) && array() === array_diff( $keys, array_keys( $value ) ) && array() === array_diff( array_keys( $value ), $keys );
	}

	/**
	 * Check initial persisted state against the exact command and timestamp.
	 *
	 * @param array<string,mixed> $row Validated private job row.
	 * @param array<string,mixed> $command Validated immutable job command.
	 * @param array<string,mixed> $payload Validated job payload.
	 * @param string              $job_uuid Exact job UUID.
	 * @param string              $timestamp Validated UTC timestamp.
	 * @return bool
	 */
	private function matches_initial_row( array $row, array $command, array $payload, string $job_uuid, string $timestamp ): bool {
		return $row['job_uuid'] === $job_uuid && $this->commands_match( $row['command'], $command, $payload ) && 1 === $row['revision'] && 'queued' === $row['envelope']['state'] && 0 === $row['envelope']['attempt'] && $row['envelope']['max_attempts'] === $command['max_attempts'] && 0 === $row['envelope']['checkpoint_revision'] && null === $row['envelope']['checkpoint'] && 0 === $row['envelope']['completed_units'] && null === $row['envelope']['total_units'] && $row['envelope']['available_at'] === $timestamp && $row['envelope']['created_at'] === $timestamp && $row['envelope']['updated_at'] === $timestamp && null === $row['envelope']['terminal_at'] && null === $row['envelope']['result'];
	}

	/**
	 * Check command identity and source generation before idempotent reuse.
	 *
	 * @param array<string,mixed> $row Validated private job row.
	 * @param array<string,mixed> $command Validated immutable job command.
	 * @param array<string,mixed> $payload Validated job payload.
	 * @return bool
	 */
	private function matches_reuse( array $row, array $command, array $payload ): bool {
		return $this->commands_match( $row['command'], $command, $payload );
	}

	/**
	 * Compare stored command and payload fields with the requested immutable identity.
	 *
	 * @param array<string,mixed> $stored Stored command fields used for identity comparison.
	 * @param array<string,mixed> $command Validated immutable job command.
	 * @param array<string,mixed> $payload Validated job payload.
	 * @return bool
	 */
	private function commands_match( array $stored, array $command, array $payload ): bool {
		return array( 'schema_version', 'kind', 'payload_schema_version', 'max_attempts', 'idempotency_fingerprint', 'source_id', 'source_configuration_generation', 'payload' ) === array_keys( $stored ) && $stored['schema_version'] === $command['schema_version'] && $stored['kind'] === $command['kind'] && $stored['payload_schema_version'] === $command['payload_schema_version'] && $stored['max_attempts'] === $command['max_attempts'] && $stored['idempotency_fingerprint'] === $command['idempotency_fingerprint'] && $stored['source_id'] === $command['source_id'] && $stored['source_configuration_generation'] === $command['source_configuration_generation'] && $stored['payload'] === $payload;
	}

	/**
	 * Build the finite successful result around the returned job envelope.
	 *
	 * @param array<string,mixed> $envelope Verified job envelope returned to the caller.
	 * @return array<string,mixed>
	 */
	private static function success( array $envelope ): array {
		return array(
			'schema_version' => self::RESULT_SCHEMA_VERSION,
			'state'          => 'ok',
			'job_envelope'   => $envelope,
			'reason_code'    => 'accepted',
		);
	}

	/**
	 * Build the finite claim response for accepted, empty or failed batches.
	 *
	 * @param string                              $reason Finite outcome reason label.
	 * @param string                              $state Requested job or operation state label.
	 * @param array<int,array<string,mixed>>|null $jobs Already verified job leases retained in the response.
	 * @return array<string,mixed>
	 */
	private static function claim_failure( string $reason, string $state = 'failed', ?array $jobs = null ): array {
		if ( 'accepted' === $reason ) {
			return array(
				'schema_version' => self::RESULT_SCHEMA_VERSION,
				'state'          => 'ok',
				'jobs'           => $jobs ?? array(),
				'reason_code'    => 'accepted',
			); }
		if ( 'not_found' === $reason && 'ok' === $state ) {
			return array(
				'schema_version' => self::RESULT_SCHEMA_VERSION,
				'state'          => 'ok',
				'jobs'           => array(),
				'reason_code'    => 'not_found',
			); }
		return array(
			'schema_version' => self::RESULT_SCHEMA_VERSION,
			'state'          => in_array( $state, array( 'ok', 'denied', 'unavailable', 'conflict', 'failed' ), true ) ? $state : 'failed',
			'jobs'           => array(),
			'reason_code'    => in_array( $reason, array( 'accepted', 'invalid_request', 'not_ready', 'stale_generation', 'not_found', 'forbidden', 'conflict', 'transient_failure', 'permanent_failure', 'cancelled', 'quarantined' ), true ) ? $reason : 'permanent_failure',
		);
	}

	/**
	 * Preserve already verified lease credentials when a later candidate becomes
	 * uncertain.  The uncertain row is deliberately omitted and is recovered
	 * through its persisted lease after expiry.
	 *
	 * @param array<int,array<string,mixed>> $jobs Already verified job leases retained in the response.
	 * @param string                         $reason Finite outcome reason label.
	 * @param string                         $state Requested job or operation state label.
	 * @return array<string,mixed>
	 */
	private static function claim_batch_failure( array $jobs, string $reason, string $state = 'failed' ): array {
		return array() === $jobs ? self::claim_failure( $reason, $state ) : self::claim_failure( 'accepted', 'ok', $jobs );
	}

	/**
	 * Build a successful recovery result from accumulated outcome counts.
	 *
	 * @param array<string,int> $counts Accumulated recovery outcome counts.
	 * @param string            $reason Finite outcome reason label.
	 * @return array<string,mixed>
	 */
	private static function recovery_result( array $counts, string $reason ): array {
		return array(
			'schema_version' => self::RESULT_SCHEMA_VERSION,
			'state'          => 'ok',
			'retried'        => $counts['retried'],
			'cancelled'      => $counts['cancelled'],
			'failed'         => $counts['failed'],
			'reason_code'    => $reason,
		);
	}

	/**
	 * Build a finite recovery failure with zero outcome counts.
	 *
	 * @param string $reason Finite outcome reason label.
	 * @param string $state Requested job or operation state label.
	 * @return array<string,mixed>
	 */
	private static function recovery_failure( string $reason, string $state = 'failed' ): array {
		$states  = array( 'unavailable', 'failed', 'conflict' );
		$reasons = array( 'invalid_request', 'not_ready', 'transient_failure', 'conflict', 'not_found' );
		return array(
			'schema_version' => self::RESULT_SCHEMA_VERSION,
			'state'          => in_array( $state, $states, true ) ? $state : 'failed',
			'retried'        => 0,
			'cancelled'      => 0,
			'failed'         => 0,
			'reason_code'    => in_array( $reason, $reasons, true ) ? $reason : 'transient_failure',
		);
	}

	/**
	 * Retain counted recovery progress when a later step becomes uncertain.
	 *
	 * @param array<string,int> $counts Accumulated recovery outcome counts.
	 * @return array<string,mixed>
	 */
	private static function recovery_partial_or_failure( array $counts ): array {
		return 0 === array_sum( $counts ) ? self::recovery_failure( 'transient_failure', 'unavailable' ) : self::recovery_result( $counts, 'accepted' );
	}

	/**
	 * Build a finite successful pending-work read result.
	 *
	 * @param string|null $available_at Earliest available_at timestamp or null.
	 * @param string      $reason       Finite reason code.
	 * @return array<string,mixed>
	 */
	private static function pending_success( ?string $available_at, string $reason ): array {
		return array(
			'schema_version' => self::RESULT_SCHEMA_VERSION,
			'state'          => 'ok',
			'available_at'   => $available_at,
			'reason_code'    => in_array( $reason, array( 'accepted', 'not_found' ), true ) ? $reason : 'accepted',
		);
	}

	/**
	 * Build a finite failed pending-work read result.
	 *
	 * @param string $reason Finite outcome reason label.
	 * @param string $state  Requested operation state label.
	 * @return array<string,mixed>
	 */
	private static function pending_failure( string $reason, string $state = 'failed' ): array {
		return array(
			'schema_version' => self::RESULT_SCHEMA_VERSION,
			'state'          => in_array( $state, array( 'unavailable', 'failed', 'conflict' ), true ) ? $state : 'failed',
			'available_at'   => null,
			'reason_code'    => in_array( $reason, array( 'invalid_request', 'not_ready', 'transient_failure', 'conflict' ), true ) ? $reason : 'transient_failure',
		);
	}

	/**
	 * Build a finite failed status read result.
	 *
	 * @param string $reason Finite outcome reason label.
	 * @param string $state  Requested operation state label.
	 * @return array<string,mixed>
	 */
	private static function status_failure( string $reason, string $state = 'failed' ): array {
		return array(
			'schema_version' => self::RESULT_SCHEMA_VERSION,
			'state'          => in_array( $state, array( 'unavailable', 'failed', 'conflict' ), true ) ? $state : 'failed',
			'counts'         => array(),
			'reason_code'    => in_array( $reason, array( 'invalid_request', 'not_ready', 'transient_failure', 'conflict' ), true ) ? $reason : 'transient_failure',
		);
	}

	/**
	 * Build a finite operation failure without a job envelope.
	 *
	 * @param string $reason Finite outcome reason label.
	 * @param string $state Requested job or operation state label.
	 * @return array<string,mixed>
	 */
	private static function failure( string $reason, string $state = 'failed' ): array {
		$states  = array( 'ok', 'denied', 'unavailable', 'conflict', 'failed' );
		$reasons = array( 'accepted', 'invalid_request', 'not_ready', 'stale_generation', 'not_found', 'forbidden', 'conflict', 'transient_failure', 'permanent_failure', 'cancelled', 'quarantined' );
		if ( 'conflict' === $reason ) {
			$state = 'conflict';
		}
		return array(
			'schema_version' => self::RESULT_SCHEMA_VERSION,
			'state'          => in_array( $state, $states, true ) ? $state : 'failed',
			'job_envelope'   => null,
			'reason_code'    => in_array( $reason, $reasons, true ) ? $reason : 'permanent_failure',
		);
	}

	/**
	 * Obtain a valid job UUID from the injected identity source.
	 *
	 * @return string|null
	 */
	private function new_uuid(): ?string {
		try {
			$uuid = call_user_func( $this->uuid_factory );
		} catch ( Throwable $exception ) {
			return null; }
		return self::valid_uuid( $uuid ) ? $uuid : null;
	}

	/**
	 * Obtain a validated UTC timestamp from the injected clock.
	 *
	 * @return string|null
	 */
	private function now(): ?string {
		try {
			$timestamp = call_user_func( $this->clock );
		} catch ( Throwable $exception ) {
			return null; }
		return self::valid_timestamp( $timestamp ) ? $timestamp : null;
	}

	/**
	 * Reset the database error field when the port exposes it.
	 *
	 * @return void
	 */
	private function clear_error(): void {
		if ( property_exists( $this->wpdb, 'last_error' ) ) {
			$this->wpdb->last_error = ''; } }

	/**
	 * Observe whether the database port reports a nonempty error.
	 *
	 * @return bool
	 */
	private function has_error(): bool {
		return property_exists( $this->wpdb, 'last_error' ) && '' !== (string) $this->wpdb->last_error; }

	/**
	 * Recognize the retained duplicate-key database error forms.
	 *
	 * @return bool
	 */
	private function is_duplicate_error(): bool {
		if ( ! $this->has_error() ) {
			return false; }
		$error = strtolower( (string) $this->wpdb->last_error );
		return false !== strpos( $error, 'duplicate entry' ) || false !== strpos( $error, '1062' );
	}

	/**
	 * Check the lowercase UUID format accepted by the store.
	 *
	 * @param mixed $value UUID candidate.
	 * @return bool
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && strtolower( $value ) === $value && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value ); }

	/**
	 * Check the lowercase SHA-256 fingerprint format.
	 *
	 * @param mixed $value SHA-256 fingerprint candidate.
	 * @return bool
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value ); }

	/**
	 * Check the UTC timestamp format and calendar round trip.
	 *
	 * @param mixed $value UTC timestamp candidate.
	 * @return bool
	 */
	private static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return false; }
		try {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		} catch ( Throwable $exception ) {
			return false; }
		$errors = DateTimeImmutable::getLastErrors();
		return false !== $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( 'Y-m-d H:i:s' ) === $value && substr( $value, 0, 4 ) >= '1000' && substr( $value, 0, 4 ) <= '9999';
	}

	/**
	 * Read a positive integer from supported database values.
	 *
	 * @param mixed $value Database value expected to encode a positive integer.
	 * @return int|null
	 */
	private static function database_positive_int( $value ): ?int {
		$value = self::database_nonnegative_int( $value );
		return null !== $value && $value > 0 ? $value : null; }

	/**
	 * Read a nonnegative integer from native or bounded decimal database values.
	 *
	 * @param mixed $value Database value expected to encode a nonnegative integer.
	 * @return int|null
	 */
	private static function database_nonnegative_int( $value ): ?int {
		return is_int( $value ) && $value >= 0 ? $value : ( is_string( $value ) && 1 === preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) && strlen( $value ) < 19 ? (int) $value : null ); }
}

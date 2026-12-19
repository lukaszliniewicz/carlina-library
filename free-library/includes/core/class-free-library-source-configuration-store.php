<?php
/**
 * Immutable persistence for typed source-configuration generations.
 *
 * The store is an internal server boundary.  It performs no transaction
 * management: the future source registry owns the surrounding transaction and
 * source-row compare-and-swap.  This class only inserts, rereads, and verifies
 * one configuration row at a time.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Configuration_Handler_Registry' ) ) {
	require_once __DIR__ . '/class-free-library-source-configuration-handler-registry.php';
}
if ( ! class_exists( 'Free_Library_Source_Boundary_Storage' ) ) {
	require_once __DIR__ . '/class-free-library-source-boundary-storage.php';
}
if ( ! class_exists( 'Free_Library_Source_Boundary_Migration' ) ) {
	require_once __DIR__ . '/class-free-library-source-boundary-migration.php';
}

/** Persists immutable source-configuration generations. */
final class Free_Library_Source_Configuration_Store {
	/** Schema version of stored configuration payloads. */
	const CONFIGURATION_SCHEMA_VERSION = 1;
	/** Prefix used for opaque configuration references. */
	const REF_PREFIX = 'cfg_v1_';

	/** Registry used to normalize payloads for supported source types.
	 *
	 * @var Free_Library_Source_Configuration_Handler_Registry
	 */
	private $registry;

	/** Optional source of configuration references.
	 *
	 * @var callable|null
	 */
	private $ref_factory;

	/** Optional source of configuration timestamps.
	 *
	 * @var callable|null
	 */
	private $clock;

	/**
	 * Store the handler registry and optional reference/time providers.
	 *
	 * @param Free_Library_Source_Configuration_Handler_Registry $registry Registry used to normalize configuration payloads.
	 * @param callable|null                                      $ref_factory Returns an opaque ref.
	 * @param callable|null                                      $clock Returns UTC Y-m-d H:i:s.
	 */
	public function __construct( Free_Library_Source_Configuration_Handler_Registry $registry, $ref_factory = null, $clock = null ) {
		$this->registry    = $registry;
		$this->ref_factory = is_callable( $ref_factory ) ? $ref_factory : null;
		$this->clock       = is_callable( $clock ) ? $clock : null;
	}

	/**
	 * Insert one immutable configuration row and prove its exact readback.
	 *
	 * @param array<string,mixed> $candidate Candidate configuration-generation values.
	 * @return array<string,mixed> Accepted insert result or finite failure result.
	 */
	public function insert( array $candidate ): array {
		$validated = self::validate_candidate( $candidate );
		if ( 'accepted' !== $validated['state'] ) {
			return $validated;
		}
		$ready = self::schema_ready();
		if ( 'accepted' !== $ready['state'] ) {
			return $ready;
		}

		$normalized = $this->registry->normalize(
			$validated['source_type'],
			$validated['configuration_schema_version'],
			$validated['payload']
		);
		if ( 'accepted' !== $normalized['state'] ) {
			return self::failure( 'configuration_rejected' );
		}

		$reference = $this->new_reference();
		if ( null === $reference ) {
			return self::failure( 'reference_unavailable' );
		}
		$created_at = $this->now();
		if ( null === $created_at ) {
			return self::failure( 'clock_unavailable' );
		}
		$table = self::configuration_table();
		if ( null === $table ) {
			return self::failure( 'database_unavailable' );
		}
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'query' ) ) {
			return self::failure( 'database_unavailable' );
		}

		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier comes from the validated storage descriptor; every caller value remains prepared.
			$query = $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier comes from the validated storage descriptor; every caller value remains prepared.
				"INSERT INTO {$table} (configuration_ref, source_uuid, source_type, configuration_schema_version, configuration_generation, payload, payload_fingerprint, created_by, created_at) VALUES (%s, %s, %s, %d, %d, %s, %s, %d, %s)",
				$reference,
				$validated['source_uuid'],
				$validated['source_type'],
				$validated['configuration_schema_version'],
				$validated['configuration_generation'],
				$normalized['payload'],
				$normalized['fingerprint'],
				$validated['actor'],
				$created_at
			);
			if ( ! is_string( $query ) || '' === $query ) {
				return self::failure( 'database_unavailable' );
			}
			try {
				// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The INSERT is prepared immediately above with a validated fixed table and bound values.
				$wpdb->query( $query );
			} catch ( Throwable $exception ) {
				// The exact readback below resolves an ambiguous write.
			}
		} catch ( Throwable $exception ) {
			return self::failure( 'database_unavailable' );
		}

		$row_result = $this->read_row( $reference );
		if ( 'accepted' !== $row_result['state'] ) {
			return self::failure( 'write_unverified' );
		}
		$expected = array(
			'configuration_ref'            => $reference,
			'source_uuid'                  => $validated['source_uuid'],
			'source_type'                  => $validated['source_type'],
			'configuration_schema_version' => $validated['configuration_schema_version'],
			'configuration_generation'     => $validated['configuration_generation'],
			'payload'                      => $normalized['payload'],
			'payload_fingerprint'          => $normalized['fingerprint'],
			'created_by'                   => $validated['actor'],
			'created_at'                   => $created_at,
		);
		if ( ! self::row_matches( $row_result['row'], $expected ) ) {
			return self::failure( 'readback_mismatch' );
		}

		return self::envelope( $expected, false );
	}

	/**
	 * Compatibility spelling for callers that use create/resolve store verbs.
	 * The operation remains an immutable insert; there is no update path.
	 *
	 * @param array<string,mixed> $candidate Candidate configuration-generation values.
	 * @return array<string,mixed> Result of the immutable insert operation.
	 */
	public function create( array $candidate ): array {
		return $this->insert( $candidate );
	}

	/**
	 * Read one exact configuration locator and revalidate its typed payload.
	 *
	 * @param array<string,mixed> $locator Exact source-configuration locator.
	 * @return array<string,mixed> Revalidated configuration result or finite failure result.
	 */
	public function read( array $locator ): array {
		$validated = self::validate_locator( $locator );
		if ( 'accepted' !== $validated['state'] ) {
			return $validated;
		}
		$ready = self::schema_ready();
		if ( 'accepted' !== $ready['state'] ) {
			return $ready;
		}
		$row_result = $this->read_row( $validated['configuration_ref'] );
		if ( 'accepted' !== $row_result['state'] ) {
			return self::failure( 'configuration_unavailable' );
		}
		$row      = $row_result['row'];
		$expected = array(
			'configuration_ref'            => $validated['configuration_ref'],
			'source_uuid'                  => $validated['source_uuid'],
			'source_type'                  => $validated['source_type'],
			'configuration_schema_version' => $validated['configuration_schema_version'],
			'configuration_generation'     => $validated['configuration_generation'],
		);
		if ( ! self::row_matches( $row, $expected ) ) {
			return self::failure( 'configuration_mismatch' );
		}
		if ( ! isset( $row['payload'], $row['payload_fingerprint'] ) || ! is_string( $row['payload'] ) || ! is_string( $row['payload_fingerprint'] ) ) {
			return self::failure( 'configuration_invalid' );
		}
		if ( ! isset( $row['created_by'], $row['created_at'] ) || ! is_string( $row['created_by'] ) || 1 !== preg_match( '/^[1-9][0-9]*$/D', $row['created_by'] ) || ! is_string( $row['created_at'] ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $row['created_at'] ) ) {
			return self::failure( 'configuration_invalid' );
		}
		$canonical = Free_Library_Source_Canonical_JSON::verify_payload( $row['payload'], $row['payload_fingerprint'] );
		if ( 'accepted' !== $canonical['state'] ) {
			return self::failure( 'configuration_invalid' );
		}
		try {
			$payload = json_decode( $row['payload'], true, Free_Library_Source_Canonical_JSON::MAX_DEPTH, JSON_BIGINT_AS_STRING | JSON_THROW_ON_ERROR );
		} catch ( Throwable $exception ) {
			return self::failure( 'configuration_invalid' );
		}
		if ( ! is_array( $payload ) ) {
			return self::failure( 'configuration_invalid' );
		}
		$normalized = $this->registry->normalize(
			$validated['source_type'],
			$validated['configuration_schema_version'],
			$payload
		);
		if ( 'accepted' !== $normalized['state'] || $normalized['payload'] !== $row['payload'] || $normalized['fingerprint'] !== $row['payload_fingerprint'] ) {
			return self::failure( 'configuration_drifted' );
		}

		return self::envelope(
			array(
				'configuration_ref'            => $validated['configuration_ref'],
				'source_uuid'                  => $validated['source_uuid'],
				'source_type'                  => $validated['source_type'],
				'configuration_schema_version' => $validated['configuration_schema_version'],
				'configuration_generation'     => $validated['configuration_generation'],
				'payload'                      => $row['payload'],
				'payload_fingerprint'          => $row['payload_fingerprint'],
				'created_by'                   => (int) $row['created_by'],
				'created_at'                   => (string) $row['created_at'],
			),
			true
		);
	}

	/**
	 * Compatibility spelling for the internal exact-read operation.
	 *
	 * @param array<string,mixed> $locator Exact source-configuration locator.
	 * @return array<string,mixed> Result of the exact read operation.
	 */
	public function resolve( array $locator ): array {
		return $this->read( $locator );
	}

	/** Reads one configuration row by its opaque reference.
	 *
	 * @param string $reference Configuration reference to read.
	 * @return array<string,mixed> Row result or finite failure result.
	 */
	private function read_row( string $reference ): array {
		$table = self::configuration_table();
		if ( null === $table ) {
			return self::failure( 'database_unavailable' );
		}
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'get_row' ) ) {
			return self::failure( 'database_unavailable' );
		}
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier comes from the validated storage descriptor; the reference remains prepared.
			$query = $wpdb->prepare( "SELECT configuration_ref, source_uuid, source_type, configuration_schema_version, configuration_generation, payload, payload_fingerprint, created_by, created_at FROM {$table} WHERE configuration_ref = %s LIMIT 1", $reference );
			if ( ! is_string( $query ) || '' === $query ) {
				return self::failure( 'database_unavailable' );
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The SELECT is prepared immediately above with the validated table and bound reference.
			$row = $wpdb->get_row( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return self::failure( 'database_unavailable' );
		}
		if ( ! empty( $wpdb->last_error ) ) {
			return self::failure( 'database_unavailable' );
		}
		if ( null === $row || false === $row ) {
			return self::failure( 'row_not_found' );
		}
		if ( is_object( $row ) ) {
			$row = get_object_vars( $row );
		}
		if ( ! is_array( $row ) ) {
			return self::failure( 'row_invalid' );
		}
		return array(
			'state'  => 'accepted',
			'reason' => 'accepted',
			'row'    => $row,
		);
	}

	/** Validates the exact configuration-generation candidate shape and values.
	 *
	 * @param array<string,mixed> $candidate Configuration-generation candidate.
	 * @return array<string,mixed> Normalized candidate or finite failure result.
	 */
	private static function validate_candidate( array $candidate ): array {
		$required = array( 'actor', 'configuration_generation', 'configuration_schema_version', 'payload', 'source_type', 'source_uuid' );
		$keys     = array_keys( $candidate );
		sort( $keys, SORT_STRING );
		$expected = $required;
		sort( $expected, SORT_STRING );
		if ( $keys !== $expected || ! is_array( $candidate['payload'] ) ) {
			return self::failure( 'invalid_candidate' );
		}
		if ( ! self::valid_uuid( $candidate['source_uuid'] ) || ! is_string( $candidate['source_type'] ) || ! in_array( $candidate['source_type'], Free_Library_Source_Configuration_Handler_Registry::source_types(), true ) ) {
			return self::failure( 'invalid_candidate' );
		}
		if ( ! is_int( $candidate['configuration_schema_version'] ) || $candidate['configuration_schema_version'] <= 0 || Free_Library_Source_Configuration_Handler_Registry::CONFIGURATION_SCHEMA_VERSION !== $candidate['configuration_schema_version'] || ! is_int( $candidate['configuration_generation'] ) || $candidate['configuration_generation'] <= 0 || ! is_int( $candidate['actor'] ) || $candidate['actor'] <= 0 ) {
			return self::failure( 'invalid_candidate' );
		}
		return array(
			'state'                        => 'accepted',
			'reason'                       => 'accepted',
			'source_uuid'                  => $candidate['source_uuid'],
			'source_type'                  => $candidate['source_type'],
			'configuration_schema_version' => $candidate['configuration_schema_version'],
			'configuration_generation'     => $candidate['configuration_generation'],
			'actor'                        => $candidate['actor'],
			'payload'                      => $candidate['payload'],
		);
	}

	/** Validates the exact configuration locator shape and values.
	 *
	 * @param array<string,mixed> $locator Candidate configuration locator.
	 * @return array<string,mixed> Normalized locator or finite failure result.
	 */
	private static function validate_locator( array $locator ): array {
		$required = array( 'configuration_generation', 'configuration_ref', 'configuration_schema_version', 'source_type', 'source_uuid' );
		$keys     = array_keys( $locator );
		sort( $keys, SORT_STRING );
		$expected = $required;
		sort( $expected, SORT_STRING );
		if ( $keys !== $expected || ! is_string( $locator['configuration_ref'] ) || 0 !== strpos( $locator['configuration_ref'], self::REF_PREFIX ) || strlen( $locator['configuration_ref'] ) > 64 ) {
			return self::failure( 'invalid_locator' );
		}
		if ( ! self::valid_uuid( $locator['source_uuid'] ) || ! is_string( $locator['source_type'] ) || ! in_array( $locator['source_type'], Free_Library_Source_Configuration_Handler_Registry::source_types(), true ) || ! is_int( $locator['configuration_schema_version'] ) || Free_Library_Source_Configuration_Handler_Registry::CONFIGURATION_SCHEMA_VERSION !== $locator['configuration_schema_version'] || ! is_int( $locator['configuration_generation'] ) || 0 >= $locator['configuration_generation'] ) {
			return self::failure( 'invalid_locator' );
		}
		return array(
			'state'                        => 'accepted',
			'reason'                       => 'accepted',
			'configuration_ref'            => $locator['configuration_ref'],
			'source_uuid'                  => $locator['source_uuid'],
			'source_type'                  => $locator['source_type'],
			'configuration_schema_version' => $locator['configuration_schema_version'],
			'configuration_generation'     => $locator['configuration_generation'],
		);
	}

	/** Checks the lowercase UUID format used by source records.
	 *
	 * @param mixed $value Candidate source UUID.
	 * @return bool Whether the value is a valid UUID.
	 */
	private static function valid_uuid( mixed $value ): bool {
		return is_string( $value ) && strtolower( $value ) === $value && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/** Verifies that the installed source-boundary schema matches this store.
	 *
	 * @return array<string,string> Accepted readiness result or finite failure result.
	 */
	private static function schema_ready(): array {
		try {
			$report = Free_Library_Source_Boundary_Migration::verify();
		} catch ( Throwable $exception ) {
			return self::failure( 'schema_unavailable' );
		}
		if ( 'unavailable' === ( $report['status'] ?? null ) ) {
			return self::failure( 'schema_unavailable' );
		}
		if ( 'verified' !== ( $report['status'] ?? null ) || Free_Library_Source_Boundary_Migration::SCHEMA_VERSION !== ( $report['schema_version'] ?? null ) || true !== ( $report['verified'] ?? null ) ) {
			return self::failure( 'schema_not_ready' );
		}
		return array(
			'state'  => 'accepted',
			'reason' => 'accepted',
		);
	}

	/** Generates and validates an opaque configuration reference.
	 *
	 * @return string|null Valid configuration reference, or null when unavailable.
	 */
	private function new_reference(): ?string {
		try {
			$reference = null !== $this->ref_factory ? call_user_func( $this->ref_factory ) : self::REF_PREFIX . bin2hex( random_bytes( 18 ) );
		} catch ( Throwable $exception ) {
			return null;
		}
		return is_string( $reference ) && 0 === strpos( $reference, self::REF_PREFIX ) && strlen( $reference ) <= 64 && 1 === preg_match( '/^cfg_v1_[A-Za-z0-9_-]+$/D', $reference ) ? $reference : null;
	}

	/** Produces and validates a configuration timestamp.
	 *
	 * @return string|null Timestamp in `Y-m-d H:i:s` format, or null when invalid.
	 */
	private function now(): ?string {
		try {
			$time = null !== $this->clock ? call_user_func( $this->clock ) : gmdate( 'Y-m-d H:i:s' );
		} catch ( Throwable $exception ) {
			return null;
		}
		return is_string( $time ) && 1 === preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $time ) ? $time : null;
	}

	/** Resolves the validated source-configurations table name.
	 *
	 * @return string|null Valid table name, or null when unavailable or invalid.
	 */
	private static function configuration_table(): ?string {
		$tables = Free_Library_Source_Boundary_Storage::table_names();
		if ( null === $tables || ! isset( $tables['source_configurations'] ) || 1 !== preg_match( '/^[a-z0-9_]+$/iD', $tables['source_configurations'] ) ) {
			return null;
		}
		return $tables['source_configurations'];
	}

	/**
	 * Compares a row against the expected configuration fields.
	 *
	 * @param array<string,mixed> $row Database row to inspect.
	 * @param array<string,mixed> $expected Expected field values.
	 * @return bool Whether each expected field matches.
	 */
	private static function row_matches( array $row, array $expected ): bool {
		foreach ( $expected as $field => $value ) {
			if ( ! array_key_exists( $field, $row ) ) {
				return false;
			}
			$actual = $row[ $field ];
			if ( is_int( $value ) ) {
				if ( (string) $value !== (string) $actual ) {
					return false;
				}
			} elseif ( ! is_string( $actual ) || $value !== $actual ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Builds the finite accepted configuration result envelope.
	 *
	 * @param array<string,mixed> $values Configuration fields for the result.
	 * @param bool                $include_payload Whether to include the canonical payload.
	 * @return array<string,mixed> Configuration result envelope.
	 */
	private static function envelope( array $values, bool $include_payload ): array {
		$envelope = array(
			'state'                        => 'accepted',
			'reason'                       => 'accepted',
			'configuration_ref'            => $values['configuration_ref'],
			'source_uuid'                  => $values['source_uuid'],
			'source_type'                  => $values['source_type'],
			'configuration_schema_version' => (int) $values['configuration_schema_version'],
			'configuration_generation'     => (int) $values['configuration_generation'],
			'payload_fingerprint'          => $values['payload_fingerprint'],
			'created_by'                   => (int) $values['created_by'],
			'created_at'                   => $values['created_at'],
		);
		if ( $include_payload ) {
			$envelope['payload'] = $values['payload'];
		}
		return $envelope;
	}

	/** Builds a finite rejection result for a supported reason.
	 *
	 * @param string $reason Requested rejection reason.
	 * @return array<string,string> Rejected state and normalized reason.
	 */
	private static function failure( string $reason ): array {
		$allowed = array( 'invalid_candidate', 'schema_unavailable', 'schema_not_ready', 'configuration_rejected', 'reference_unavailable', 'clock_unavailable', 'database_unavailable', 'write_unverified', 'readback_mismatch', 'invalid_locator', 'configuration_unavailable', 'configuration_mismatch', 'configuration_invalid', 'configuration_drifted', 'row_not_found', 'row_invalid' );
		return array(
			'state'  => 'rejected',
			'reason' => in_array( $reason, $allowed, true ) ? $reason : 'database_unavailable',
		);
	}
}

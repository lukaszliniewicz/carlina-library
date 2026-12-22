<?php
/**
 * Locked database journal for managed-blob cleanup intent.
 *
 * This class owns only the exact all-reference audit and immutable requested
 * record described by ADR-0054.  It never calls a blob store or provider,
 * evaluates policy or confirmation, enqueues work, or performs cleanup.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Transaction_State', false ) ) {
	require_once __DIR__ . '/class-free-library-transaction-state.php';
}

if ( ! class_exists( 'Free_Library_Locked_Journal_Database', false ) ) {
	require_once __DIR__ . '/class-free-library-locked-journal-database.php';
}

if ( ! class_exists( 'Free_Library_Managed_Blob_Cleanup_Request_Contract', false ) ) {
	require_once __DIR__ . '/class-free-library-managed-blob-cleanup-request-contract.php';
}

/**
 * Coordinates the locked reference audit and immutable cleanup-request record.
 */
final class Free_Library_Managed_Blob_Cleanup_Request_Journal extends Free_Library_Locked_Journal_Database {
	const SCHEMA_VERSION        = 1;
	const SOURCE_SCHEMA_VERSION = 14;
	const MAX_IDENTIFIER        = 9007199254740991;

	/**
	 * Optional stored verifier candidate; reports remain raw until admission.
	 *
	 * @var mixed
	 */
	private $schema_verifier;
	/**
	 * Selected UUID factory; its raw result is validated when used.
	 *
	 * @var callable
	 */
	private $uuid_factory;
	/**
	 * Selected clock; its raw result is validated when used.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Validate the database port and select the optional dependency candidates.
	 *
	 * @param object $wpdb Database port checked for the required methods.
	 * @param string $table_prefix Site prefix, with or without free_library_.
	 * @param mixed  $schema_verifier Optional raw verifier candidate; its report is validated when read.
	 * @param mixed  $uuid_factory Optional raw factory candidate; a non-callable selects the fallback.
	 * @param mixed  $clock Optional raw clock candidate; a non-callable selects the fallback.
	 * @throws InvalidArgumentException When dependency methods or the prefix are invalid.
	 */
	public function __construct( object $wpdb, string $table_prefix, $schema_verifier = null, $uuid_factory = null, $clock = null ) {
		if ( ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'get_row' ) || ! method_exists( $wpdb, 'get_results' ) || ! method_exists( $wpdb, 'get_var' ) || ! method_exists( $wpdb, 'suppress_errors' ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $table_prefix ) || strlen( $table_prefix ) > 64 || ( null !== $schema_verifier && ! is_callable( $schema_verifier ) && ! method_exists( $schema_verifier, 'verify' ) ) ) {
			throw new InvalidArgumentException( 'Invalid managed-blob cleanup request journal dependency.' );
		}
		$this->wpdb            = $wpdb;
		$this->prefix          = 'free_library_' === substr( $table_prefix, -13 ) ? $table_prefix : $table_prefix . 'free_library_';
		$this->schema_verifier = $schema_verifier;
		$this->uuid_factory    = is_callable( $uuid_factory ) ? $uuid_factory : static function (): string {
			$bytes    = random_bytes( 16 );
			$bytes[6] = chr( ( ord( $bytes[6] ) & 0x0f ) | 0x40 );
			$bytes[8] = chr( ( ord( $bytes[8] ) & 0x3f ) | 0x80 );
			$hex      = bin2hex( $bytes );
			return substr( $hex, 0, 8 ) . '-' . substr( $hex, 8, 4 ) . '-' . substr( $hex, 12, 4 ) . '-' . substr( $hex, 16, 4 ) . '-' . substr( $hex, 20 );
		};
		$this->clock           = is_callable( $clock ) ? $clock : static function (): string {
			return gmdate( 'Y-m-d H:i:s' );
		};
	}

	/**
	 * Record one actor-bound cleanup request after the existing v11 audit.
	 *
	 * @param array<array-key,mixed> $request Raw cleanup request.
	 * @return array<string,mixed>
	 */
	public function request_cleanup( array $request ): array {
		$validated = Free_Library_Managed_Blob_Cleanup_Request_Contract::validate_request( $request );
		return null === $validated ? self::failure( 'invalid_request' ) : $this->execute( $validated, true );
	}

	/**
	 * Delegate to the cleanup-request operation.
	 *
	 * @param array<array-key,mixed> $request Raw cleanup request.
	 * @return array<string,mixed>
	 */
	public function request( array $request ): array {
		return $this->request_cleanup( $request );
	}

	/**
	 * Execute or replay a validated cleanup request.
	 *
	 * @param array<string,mixed> $input Validated cleanup request.
	 * @param bool                $may_create Whether an absent request may be created.
	 * @return array<string,mixed>
	 */
	private function execute( array $input, bool $may_create ): array {
		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready || null === $tables ) {
			return null !== $ready ? $ready : self::failure( 'transient_failure', 'unavailable' );
		}
		if ( ! $this->acquire_lock( $input['blob_ref']['blob_id'] ) ) {
			$this->release_lock();
			return self::failure( 'transient_failure', 'unavailable' );
		}
		if ( ! $this->begin_transaction() ) {
			$this->release_lock();
			return self::failure( 'transient_failure', 'unavailable' );
		}

		try {
			/*
			 * Replay is deliberately first: it must not touch current blob or
			 * reference relations after an exact historical request is found.
			 */
			$existing = $this->request_by_blob_revision( $tables, $input['blob_ref']['blob_id'], $input['blob_ref']['blob_revision'] );
			if ( false === $existing ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( 'malformed' === $existing ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			if ( is_array( $existing ) ) {
				$replay = $this->replay_result( $existing, $input );
				if ( null !== $replay ) {
					if ( ! $this->rollback() ) {
						return self::failure( 'transient_failure', 'unavailable' );
					}
					return $replay;
				}
				return $this->abort( 'conflict', 'conflict' );
			}
			if ( ! $may_create ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}

			$blob = $this->managed_blob( $tables, $input['blob_ref']['blob_id'] );
			if ( false === $blob ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( null === $blob ) {
				return $this->abort( 'not_found' );
			}
			if ( 'malformed' === $blob ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			if ( $blob['blob_revision'] !== $input['blob_ref']['blob_revision'] ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			if ( 'pending' === $blob['blob_lifecycle_state'] ) {
				return $this->abort( 'in_flight', 'retained' );
			}
			if ( ! in_array( $blob['blob_lifecycle_state'], array( 'available', 'quarantined' ), true ) || 2 !== $blob['blob_revision'] ) {
				return $this->abort( 'conflict', 'conflict' );
			}

			foreach ( array( 'bindings', 'applications' ) as $family ) {
				$probe = $this->probe_blob_reference( $tables[ $family ], $input['blob_ref']['blob_id'] );
				if ( null === $probe ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
				if ( $probe ) {
					return $this->abort( 'referenced', 'retained' );
				}
			}
			$job_probe = $this->probe_cleanup_job( $tables['jobs'] );
			if ( null === $job_probe ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( $job_probe ) {
				return $this->abort( 'referenced', 'retained' );
			}

			$intent_fingerprint   = Free_Library_Managed_Blob_Cleanup_Request_Contract::request_intent_fingerprint( $input );
			$snapshot             = $this->snapshot_from_blob( $blob );
			$snapshot_fingerprint = null === $snapshot ? null : Free_Library_Managed_Blob_Cleanup_Request_Contract::blob_snapshot_fingerprint( $snapshot );
			$timestamp            = $this->now();
			$audit                = null;
			$audit_fingerprint    = null;
			if ( null !== $timestamp && is_string( $snapshot_fingerprint ) ) {
				$audit             = array(
					'schema_version'              => Free_Library_Managed_Blob_Cleanup_Request_Contract::SCHEMA_VERSION,
					'source_schema_version'       => Free_Library_Managed_Blob_Cleanup_Request_Contract::SOURCE_SCHEMA_VERSION,
					'audit_contract_version'      => Free_Library_Managed_Blob_Cleanup_Request_Contract::AUDIT_CONTRACT_VERSION,
					'blob_snapshot_fingerprint'   => $snapshot_fingerprint,
					'reference_families'          => Free_Library_Managed_Blob_Cleanup_Request_Contract::BLOB_REFERENCE_FAMILIES,
					'binding_reference_count'     => 0,
					'application_reference_count' => 0,
					'cleanup_job_reference_count' => 0,
					'audited_at'                  => $timestamp,
				);
				$audit_fingerprint = Free_Library_Managed_Blob_Cleanup_Request_Contract::reference_audit_fingerprint( $audit );
			}
			if ( null === $intent_fingerprint || null === $snapshot || null === $snapshot_fingerprint || null === $timestamp || null === $audit || null === $audit_fingerprint ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$request_uuid        = $this->new_uuid();
			$material            = array(
				'schema_version'              => Free_Library_Managed_Blob_Cleanup_Request_Contract::SCHEMA_VERSION,
				'request_id'                  => $request_uuid,
				'request_intent_fingerprint'  => $intent_fingerprint,
				'blob_snapshot_fingerprint'   => $snapshot_fingerprint,
				'reference_audit_fingerprint' => $audit_fingerprint,
				'blob_id'                     => $snapshot['blob_id'],
				'blob_revision'               => $snapshot['blob_revision'],
				'store_kind'                  => $snapshot['store_kind'],
				'store_ref_fingerprint'       => $snapshot['store_ref_fingerprint'],
				'object_ref_fingerprint'      => $snapshot['object_ref_fingerprint'],
				'integrity_algorithm'         => $snapshot['integrity_algorithm'],
				'integrity_fingerprint'       => $snapshot['integrity_fingerprint'],
				'size_bytes'                  => $snapshot['size_bytes'],
				'media_type'                  => $snapshot['media_type'],
				'blob_lifecycle_state'        => $snapshot['blob_lifecycle_state'],
				'actor'                       => $input['actor'],
				'lifecycle_state'             => 'requested',
				'revision'                    => 1,
				'created_at'                  => $timestamp,
				'updated_at'                  => $timestamp,
			);
			$request_fingerprint = null === $request_uuid ? null : Free_Library_Managed_Blob_Cleanup_Request_Contract::request_fingerprint( $material );
			if ( null === $request_uuid || null === $request_fingerprint ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$row = array(
				'request_uuid'                => $request_uuid,
				'request_intent_fingerprint'  => $intent_fingerprint,
				'request_fingerprint'         => $request_fingerprint,
				'blob_uuid'                   => $snapshot['blob_id'],
				'blob_revision'               => $snapshot['blob_revision'],
				'blob_snapshot_fingerprint'   => $snapshot_fingerprint,
				'store_kind'                  => $snapshot['store_kind'],
				'store_ref_fingerprint'       => $snapshot['store_ref_fingerprint'],
				'object_ref_fingerprint'      => $snapshot['object_ref_fingerprint'],
				'integrity_algorithm'         => $snapshot['integrity_algorithm'],
				'integrity_fingerprint'       => $snapshot['integrity_fingerprint'],
				'size_bytes'                  => $snapshot['size_bytes'],
				'media_type'                  => $snapshot['media_type'],
				'blob_lifecycle_state'        => $snapshot['blob_lifecycle_state'],
				'binding_reference_count'     => 0,
				'application_reference_count' => 0,
				'cleanup_job_reference_count' => 0,
				'reference_audit_fingerprint' => $audit_fingerprint,
				'actor_id'                    => $input['actor'],
				'lifecycle_state'             => 'requested',
				'revision'                    => 1,
				'created_at'                  => $timestamp,
				'updated_at'                  => $timestamp,
			);
			if ( ! $this->insert_request( $tables['requests'], $row ) ) {
				return $this->retry_after_ambiguity( $input );
			}
			$stored = $this->request_by_uuid( $tables, $request_uuid );
			if ( false === $stored ) {
				return $this->retry_after_ambiguity( $input );
			}
			if ( ! $this->same_request_row( $stored, $row ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( ! $this->commit() ) {
				return $this->retry_after_ambiguity( $input );
			}
			return self::success( $this->descriptor( $stored ) );
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		} finally {
			$this->release_lock();
		}
	}

	/**
	 * Read and normalize the matching request, retaining finite refusal results.
	 *
	 * @param array<string,string> $tables Validated journal table identifiers.
	 * @param string               $blob_uuid Blob UUID used for the bounded lookup or lock.
	 * @param int                  $revision Expected blob revision.
	 * @return array<string,mixed>|false|null|'malformed'
	 */
	private function request_by_blob_revision( array $tables, string $blob_uuid, int $revision ) {
		$rows = $this->rows( "SELECT id, request_uuid, request_intent_fingerprint, request_fingerprint, blob_uuid, blob_revision, blob_snapshot_fingerprint, store_kind, store_ref_fingerprint, object_ref_fingerprint, integrity_algorithm, integrity_fingerprint, size_bytes, media_type, blob_lifecycle_state, binding_reference_count, application_reference_count, cleanup_job_reference_count, reference_audit_fingerprint, actor_id, lifecycle_state, revision, created_at, updated_at FROM {$tables['requests']} WHERE blob_uuid = %s AND blob_revision = %d LIMIT 2 FOR UPDATE", array( $blob_uuid, $revision ) );
		if ( false === $rows ) {
			return false;
		}
		if ( 0 === count( $rows ) ) {
			return null;
		}
		if ( 1 !== count( $rows ) ) {
			return 'malformed';
		}
		$normalized = $this->normalize_request_row( $rows[0] );
		return false === $normalized ? 'malformed' : $normalized;
	}

	/**
	 * Read and normalize one exact request.
	 *
	 * @param array<string,string> $tables Validated journal table identifiers.
	 * @param string               $uuid Expected request UUID.
	 * @return array<string,mixed>|false
	 */
	private function request_by_uuid( array $tables, string $uuid ) {
		$rows = $this->rows( "SELECT id, request_uuid, request_intent_fingerprint, request_fingerprint, blob_uuid, blob_revision, blob_snapshot_fingerprint, store_kind, store_ref_fingerprint, object_ref_fingerprint, integrity_algorithm, integrity_fingerprint, size_bytes, media_type, blob_lifecycle_state, binding_reference_count, application_reference_count, cleanup_job_reference_count, reference_audit_fingerprint, actor_id, lifecycle_state, revision, created_at, updated_at FROM {$tables['requests']} WHERE request_uuid = %s LIMIT 2 FOR UPDATE", array( $uuid ) );
		if ( false === $rows || 0 === count( $rows ) || 1 !== count( $rows ) ) {
			return false;
		}
		return $this->normalize_request_row( $rows[0] );
	}

	/**
	 * Read and normalize one managed blob, retaining finite refusal results.
	 *
	 * @param array<string,string> $tables Validated journal table identifiers.
	 * @param string               $blob_uuid Blob UUID used for the bounded lookup or lock.
	 * @return array<string,mixed>|false|null|'malformed'
	 */
	private function managed_blob( array $tables, string $blob_uuid ) {
		$rows = $this->rows( "SELECT id, blob_uuid, store_kind, store_ref, store_ref_fingerprint, object_ref, object_ref_fingerprint, integrity_algorithm, integrity_fingerprint, size_bytes, media_type, lifecycle_state, revision, created_by, updated_by, created_at, updated_at FROM {$tables['managed_blobs']} WHERE blob_uuid = %s LIMIT 2 FOR UPDATE", array( $blob_uuid ) );
		if ( false === $rows ) {
			return false;
		}
		if ( 0 === count( $rows ) ) {
			return null;
		}
		if ( 1 !== count( $rows ) ) {
			return 'malformed';
		}
		return $this->normalize_blob_row( $rows[0] );
	}

	/**
	 * Probe one managed-blob reference relation.
	 *
	 * @param string $table Validated table identifier.
	 * @param string $blob_uuid Blob UUID used for the bounded lookup or lock.
	 * @return bool|null
	 */
	private function probe_blob_reference( string $table, string $blob_uuid ): ?bool {
		return $this->probe_exists( "SELECT 1 FROM {$table} WHERE managed_blob_uuid = %s LIMIT 1 FOR UPDATE", array( $blob_uuid ) );
	}

	/**
	 * Probe the global managed-blob cleanup job family.
	 *
	 * @param string $table Validated table identifier.
	 * @return bool|null
	 */
	private function probe_cleanup_job( string $table ): ?bool {
		return $this->probe_exists( "SELECT 1 FROM {$table} WHERE job_kind = %s LIMIT 1 FOR UPDATE", array( 'blob_cleanup' ) );
	}

	/**
	 * Interpret one bounded raw existence observation.
	 *
	 * @param string           $sql Query text with placeholders for bound values.
	 * @param array<int,mixed> $args Raw values to bind through the database port.
	 * @return bool|null
	 */
	private function probe_exists( string $sql, array $args ): ?bool {
		$value = $this->var( $sql, $args );
		if ( false === $value ) {
			return null;
		}
		if ( null === $value ) {
			return false;
		}
		if ( 1 === $value || '1' === $value ) {
			return true;
		}
		return null;
	}

	/**
	 * Construct and validate a private blob snapshot.
	 *
	 * @param array<string,mixed> $blob Admitted managed-blob record.
	 * @return array<string,mixed>|null
	 */
	private function snapshot_from_blob( array $blob ): ?array {
		$snapshot = array(
			'schema_version'         => Free_Library_Managed_Blob_Cleanup_Request_Contract::SCHEMA_VERSION,
			'blob_id'                => $blob['blob_uuid'],
			'blob_revision'          => $blob['blob_revision'],
			'store_kind'             => $blob['store_kind'],
			'store_ref'              => $blob['store_ref'],
			'store_ref_fingerprint'  => $blob['store_ref_fingerprint'],
			'object_ref'             => $blob['object_ref'],
			'object_ref_fingerprint' => $blob['object_ref_fingerprint'],
			'integrity_algorithm'    => $blob['integrity_algorithm'],
			'integrity_fingerprint'  => $blob['integrity_fingerprint'],
			'size_bytes'             => $blob['size_bytes'],
			'media_type'             => $blob['media_type'],
			'blob_lifecycle_state'   => $blob['blob_lifecycle_state'],
			'created_by'             => $blob['created_by'],
			'updated_by'             => $blob['updated_by'],
			'created_at'             => $blob['created_at'],
			'updated_at'             => $blob['updated_at'],
		);
		return Free_Library_Managed_Blob_Cleanup_Request_Contract::validate_blob_snapshot( $snapshot );
	}

	/**
	 * Admit a raw managed-blob row.
	 *
	 * @param mixed $row Raw database member.
	 * @return array<string,mixed>|'malformed'
	 */
	private function normalize_blob_row( $row ) {
		$keys = array( 'id', 'blob_uuid', 'store_kind', 'store_ref', 'store_ref_fingerprint', 'object_ref', 'object_ref_fingerprint', 'integrity_algorithm', 'integrity_fingerprint', 'size_bytes', 'media_type', 'lifecycle_state', 'revision', 'created_by', 'updated_by', 'created_at', 'updated_at' );
		if ( ! is_array( $row ) || array_keys( $row ) !== $keys ) {
			return 'malformed';
		}
		foreach ( array( 'id', 'size_bytes', 'revision' ) as $key ) {
			$row[ $key ] = $this->database_positive_int( $row[ $key ] );
			if ( null === $row[ $key ] ) {
				return 'malformed';
			}
		}
		foreach ( array( 'created_by', 'updated_by' ) as $key ) {
			if ( null !== $row[ $key ] ) {
				$row[ $key ] = $this->database_positive_int( $row[ $key ] );
				if ( null === $row[ $key ] ) {
					return 'malformed';
				}
			}
		}
		if ( ! Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_uuid( $row['blob_uuid'] ) || ! is_string( $row['store_kind'] ) || ! is_string( $row['store_ref'] ) || ! Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_fingerprint( $row['store_ref_fingerprint'] ) || ! is_string( $row['object_ref'] ) || ! Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_fingerprint( $row['object_ref_fingerprint'] ) || 'sha256' !== $row['integrity_algorithm'] || ! Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_fingerprint( $row['integrity_fingerprint'] ) || ! Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_media_type( $row['media_type'] ) || ! Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_timestamp( $row['created_at'] ) || ! Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_timestamp( $row['updated_at'] ) ) {
			return 'malformed';
		}
		$snapshot = $this->snapshot_from_blob(
			array(
				'blob_uuid'              => $row['blob_uuid'],
				'blob_revision'          => $row['revision'],
				'store_kind'             => $row['store_kind'],
				'store_ref'              => $row['store_ref'],
				'store_ref_fingerprint'  => $row['store_ref_fingerprint'],
				'object_ref'             => $row['object_ref'],
				'object_ref_fingerprint' => $row['object_ref_fingerprint'],
				'integrity_algorithm'    => $row['integrity_algorithm'],
				'integrity_fingerprint'  => $row['integrity_fingerprint'],
				'size_bytes'             => $row['size_bytes'],
				'media_type'             => $row['media_type'],
				'blob_lifecycle_state'   => $row['lifecycle_state'],
				'created_by'             => $row['created_by'],
				'updated_by'             => $row['updated_by'],
				'created_at'             => $row['created_at'],
				'updated_at'             => $row['updated_at'],
			)
		);
		if ( null === $snapshot ) {
			return 'malformed';
		}
		$row['blob_lifecycle_state'] = $row['lifecycle_state'];
		$row['blob_revision']        = $row['revision'];
		return $row;
	}

	/**
	 * Admit a raw cleanup-request row.
	 *
	 * @param mixed $row Raw database member.
	 * @return array<string,mixed>|false
	 */
	private function normalize_request_row( $row ) {
		$keys = array( 'id', 'request_uuid', 'request_intent_fingerprint', 'request_fingerprint', 'blob_uuid', 'blob_revision', 'blob_snapshot_fingerprint', 'store_kind', 'store_ref_fingerprint', 'object_ref_fingerprint', 'integrity_algorithm', 'integrity_fingerprint', 'size_bytes', 'media_type', 'blob_lifecycle_state', 'binding_reference_count', 'application_reference_count', 'cleanup_job_reference_count', 'reference_audit_fingerprint', 'actor_id', 'lifecycle_state', 'revision', 'created_at', 'updated_at' );
		if ( ! is_array( $row ) || array_keys( $row ) !== $keys ) {
			return false;
		}
		foreach ( array( 'id', 'blob_revision', 'size_bytes', 'binding_reference_count', 'application_reference_count', 'cleanup_job_reference_count', 'actor_id', 'revision' ) as $key ) {
			$row[ $key ] = ( 'size_bytes' === $key || false !== strpos( $key, 'reference_count' ) ) ? $this->database_nonnegative_int( $row[ $key ] ) : $this->database_positive_int( $row[ $key ] );
			if ( null === $row[ $key ] ) {
				return false;
			}
		}
		if ( ! Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_uuid( $row['request_uuid'] ) || ! Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_fingerprint( $row['request_intent_fingerprint'] ) || ! Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_fingerprint( $row['request_fingerprint'] ) || ! Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_uuid( $row['blob_uuid'] ) || ! Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_fingerprint( $row['blob_snapshot_fingerprint'] ) || Free_Library_Managed_Blob_Cleanup_Request_Contract::STORE_KIND !== $row['store_kind'] || ! Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_fingerprint( $row['store_ref_fingerprint'] ) || ! Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_fingerprint( $row['object_ref_fingerprint'] ) || 'sha256' !== $row['integrity_algorithm'] || ! Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_fingerprint( $row['integrity_fingerprint'] ) || 0 >= $row['size_bytes'] || ! Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_media_type( $row['media_type'] ) || ! in_array( $row['blob_lifecycle_state'], array( 'available', 'quarantined' ), true ) || 2 !== $row['blob_revision'] || 0 !== $row['binding_reference_count'] || 0 !== $row['application_reference_count'] || 0 !== $row['cleanup_job_reference_count'] || ! Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_fingerprint( $row['reference_audit_fingerprint'] ) || 'requested' !== $row['lifecycle_state'] || 1 !== $row['revision'] || ! Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_timestamp( $row['created_at'] ) || ! Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_timestamp( $row['updated_at'] ) || $row['created_at'] !== $row['updated_at'] ) {
			return false;
		}
		return $row;
	}

	/**
	 * Verify the stored request against the validated input.
	 *
	 * @param array<string,mixed> $row Request or blob record with mixed database cells.
	 * @param array<string,mixed> $input Validated cleanup request.
	 * @return array<string,mixed>|null
	 */
	private function replay_result( array $row, array $input ): ?array {
		$intent             = array(
			'schema_version' => Free_Library_Managed_Blob_Cleanup_Request_Contract::SCHEMA_VERSION,
			'blob_ref'       => $input['blob_ref'],
			'actor'          => $row['actor_id'],
		);
		$intent_fingerprint = Free_Library_Managed_Blob_Cleanup_Request_Contract::request_intent_fingerprint( $intent );
		$audit              = array(
			'schema_version'              => Free_Library_Managed_Blob_Cleanup_Request_Contract::SCHEMA_VERSION,
			'source_schema_version'       => Free_Library_Managed_Blob_Cleanup_Request_Contract::SOURCE_SCHEMA_VERSION,
			'audit_contract_version'      => Free_Library_Managed_Blob_Cleanup_Request_Contract::AUDIT_CONTRACT_VERSION,
			'blob_snapshot_fingerprint'   => $row['blob_snapshot_fingerprint'],
			'reference_families'          => Free_Library_Managed_Blob_Cleanup_Request_Contract::BLOB_REFERENCE_FAMILIES,
			'binding_reference_count'     => $row['binding_reference_count'],
			'application_reference_count' => $row['application_reference_count'],
			'cleanup_job_reference_count' => $row['cleanup_job_reference_count'],
			'audited_at'                  => $row['created_at'],
		);
		$expected_audit     = Free_Library_Managed_Blob_Cleanup_Request_Contract::reference_audit_fingerprint( $audit );
		$material           = array(
			'schema_version'              => Free_Library_Managed_Blob_Cleanup_Request_Contract::SCHEMA_VERSION,
			'request_id'                  => $row['request_uuid'],
			'request_intent_fingerprint'  => $row['request_intent_fingerprint'],
			'blob_snapshot_fingerprint'   => $row['blob_snapshot_fingerprint'],
			'reference_audit_fingerprint' => $row['reference_audit_fingerprint'],
			'blob_id'                     => $row['blob_uuid'],
			'blob_revision'               => $row['blob_revision'],
			'store_kind'                  => $row['store_kind'],
			'store_ref_fingerprint'       => $row['store_ref_fingerprint'],
			'object_ref_fingerprint'      => $row['object_ref_fingerprint'],
			'integrity_algorithm'         => $row['integrity_algorithm'],
			'integrity_fingerprint'       => $row['integrity_fingerprint'],
			'size_bytes'                  => $row['size_bytes'],
			'media_type'                  => $row['media_type'],
			'blob_lifecycle_state'        => $row['blob_lifecycle_state'],
			'actor'                       => $row['actor_id'],
			'lifecycle_state'             => $row['lifecycle_state'],
			'revision'                    => $row['revision'],
			'created_at'                  => $row['created_at'],
			'updated_at'                  => $row['updated_at'],
		);
		$expected_request   = Free_Library_Managed_Blob_Cleanup_Request_Contract::request_fingerprint( $material );
		if ( $input['actor'] !== $row['actor_id'] || $input['blob_ref']['blob_id'] !== $row['blob_uuid'] || $input['blob_ref']['blob_revision'] !== $row['blob_revision'] || null === $intent_fingerprint || ! hash_equals( $row['request_intent_fingerprint'], $intent_fingerprint ) || null === $expected_audit || ! hash_equals( $row['reference_audit_fingerprint'], $expected_audit ) || null === $expected_request || ! hash_equals( $row['request_fingerprint'], $expected_request ) ) {
			return null;
		}
		return self::success( $this->descriptor( $row ) );
	}

	/**
	 * Compare the stored request with the constructed expected values.
	 *
	 * @param array<string,mixed> $row Request or blob record with mixed database cells.
	 * @param array<string,mixed> $expected Constructed expected request values.
	 * @return bool
	 */
	private function same_request_row( array $row, array $expected ): bool {
		foreach ( $expected as $key => $value ) {
			if ( ! array_key_exists( $key, $row ) || $row[ $key ] !== $value ) {
				return false;
			}
		}
		return isset( $row['id'] ) && null !== $this->database_positive_int( $row['id'] );
	}

	/**
	 * Retry the validated input without creating another request.
	 *
	 * @param array<string,mixed> $input Validated cleanup request.
	 * @return array<string,mixed>
	 */
	private function retry_after_ambiguity( array $input ): array {
		$this->rollback();
		$this->release_lock();
		return $this->execute( $input, false );
	}

	/**
	 * Construct and validate the journal table identifiers.
	 *
	 * @return array<string,string>|null
	 */
	private function tables(): ?array {
		$tables = array(
			'managed_blobs' => $this->prefix . 'managed_blobs',
			'bindings'      => $this->prefix . 'catalogue_asset_bindings',
			'applications'  => $this->prefix . 'source_import_application',
			'jobs'          => $this->prefix . 'durable_jobs',
			'requests'      => $this->prefix . 'blob_cleanup_requests',
		);
		foreach ( $tables as $table ) {
			if ( strlen( $table ) > 64 || ! preg_match( '/^[A-Za-z0-9_]+$/D', $table ) ) {
				return null;
			}
		}
		return $tables;
	}

	/**
	 * Check the raw verifier report for the exact schema readiness evidence.
	 *
	 * @return array<string,mixed>|null
	 */
	private function schema_ready(): ?array {
		try {
			$report = null === $this->schema_verifier ? null : ( is_callable( $this->schema_verifier ) ? call_user_func( $this->schema_verifier ) : $this->schema_verifier->verify() );
		} catch ( Throwable $exception ) {
			$report = null;
		}
		return is_array( $report ) && true === ( $report['verified'] ?? null ) && 'verify' === ( $report['phase'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['schema_version'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['target_schema_version'] ?? null ) && 'verified' === ( $report['status'] ?? null ) && 'verified' === ( $report['phase_state'] ?? null ) && 'ready' === ( $report['schema_state'] ?? null ) && 'valid' === ( $report['marker_state'] ?? null ) && 'ready' === ( $report['marker_status'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['marker_schema_version'] ?? null ) && array() === ( $report['writes']['tables'] ?? null ) && array() === ( $report['writes']['options'] ?? null ) && array() === ( $report['errors'] ?? null ) ? null : self::failure( 'not_ready', 'unavailable' );
	}

	/**
	 * Request the advisory lock for one blob.
	 *
	 * @param string $blob_uuid Blob UUID used for the bounded lookup or lock.
	 * @return bool
	 */
	private function acquire_lock( string $blob_uuid ): bool {
		$name = 'flbcr1_' . substr( hash( 'sha256', $this->prefix . "\0" . $blob_uuid ), 0, 52 );
		return $this->acquire_named_lock( $name );
	}

	/**
	 * Attempt rollback and construct the finite failure result.
	 *
	 * @param string $reason Candidate reason normalized by the result helper.
	 * @param string $state Candidate state normalized by the result helper.
	 * @return array<string,mixed>
	 */
	private function abort( string $reason, string $state = 'failed' ): array {
		if ( ! $this->rollback() ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		return self::failure( $reason, $state );
	}

	/**
	 * Construct the cleanup-request descriptor.
	 *
	 * @param array<string,mixed> $row Request or blob record with mixed database cells.
	 * @return array<string,mixed>
	 */
	private function descriptor( array $row ): array {
		return array(
			'schema_version'              => Free_Library_Managed_Blob_Cleanup_Request_Contract::SCHEMA_VERSION,
			'request_id'                  => $row['request_uuid'],
			'request_fingerprint'         => $row['request_fingerprint'],
			'request_intent_fingerprint'  => $row['request_intent_fingerprint'],
			'blob_snapshot_fingerprint'   => $row['blob_snapshot_fingerprint'],
			'reference_audit_fingerprint' => $row['reference_audit_fingerprint'],
			'lifecycle_state'             => $row['lifecycle_state'],
			'revision'                    => $row['revision'],
		);
	}

	/**
	 * Construct an accepted result from the descriptor.
	 *
	 * @param array<string,mixed> $descriptor Cleanup-request descriptor.
	 * @return array<string,mixed>
	 */
	private static function success( array $descriptor ): array {
		return array(
			'schema_version'  => self::SCHEMA_VERSION,
			'state'           => 'ok',
			'cleanup_request' => $descriptor,
			'reason_code'     => 'accepted',
		);
	}

	/**
	 * Normalize the reason and state into a finite failure result.
	 *
	 * @param string $reason Candidate reason normalized by the result helper.
	 * @param string $state Candidate state normalized by the result helper.
	 * @return array<string,mixed>
	 */
	private static function failure( string $reason, string $state = 'failed' ): array {
		if ( 'referenced' === $reason || 'in_flight' === $reason ) {
			$state = 'retained';
		} elseif ( 'conflict' === $reason ) {
			$state = 'conflict';
		} elseif ( in_array( $reason, array( 'not_ready', 'transient_failure' ), true ) ) {
			$state = 'unavailable';
		} elseif ( ! in_array( $reason, array( 'invalid_request', 'not_found' ), true ) ) {
			$reason = 'transient_failure';
			$state  = 'unavailable';
		}
		return array(
			'schema_version'  => self::SCHEMA_VERSION,
			'state'           => $state,
			'cleanup_request' => null,
			'reason_code'     => $reason,
		);
	}

	/**
	 * Insert the constructed cleanup-request row.
	 *
	 * @param string              $table Validated table identifier.
	 * @param array<string,mixed> $row Request or blob record with mixed database cells.
	 * @return bool
	 */
	private function insert_request( string $table, array $row ): bool {
		$media = null === $row['media_type'] ? 'NULL' : '%s';
		$args  = array( $row['request_uuid'], $row['request_intent_fingerprint'], $row['request_fingerprint'], $row['blob_uuid'], $row['blob_revision'], $row['blob_snapshot_fingerprint'], $row['store_kind'], $row['store_ref_fingerprint'], $row['object_ref_fingerprint'], $row['integrity_algorithm'], $row['integrity_fingerprint'], $row['size_bytes'] );
		if ( null !== $row['media_type'] ) {
			$args[] = $row['media_type'];
		}
		$args = array_merge( $args, array( $row['blob_lifecycle_state'], 0, 0, 0, $row['reference_audit_fingerprint'], $row['actor_id'], $row['created_at'], $row['updated_at'] ) );
		$sql  = "INSERT INTO {$table} (request_uuid, request_intent_fingerprint, request_fingerprint, blob_uuid, blob_revision, blob_snapshot_fingerprint, store_kind, store_ref_fingerprint, object_ref_fingerprint, integrity_algorithm, integrity_fingerprint, size_bytes, media_type, blob_lifecycle_state, binding_reference_count, application_reference_count, cleanup_job_reference_count, reference_audit_fingerprint, actor_id, lifecycle_state, revision, created_at, updated_at) VALUES (%s, %s, %s, %s, %d, %s, %s, %s, %s, %s, %s, %d, {$media}, %s, %d, %d, %d, %s, %d, 'requested', 1, %s, %s)";
		return $this->write( $sql, $args );
	}

	/**
	 * Validate the raw UUID-factory result.
	 *
	 * @return string|null
	 */
	private function new_uuid(): ?string {
		try {
			$value = call_user_func( $this->uuid_factory );
		} catch ( Throwable $exception ) {
			return null;
		}
		return Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_uuid( $value ) ? $value : null;
	}

	/**
	 * Validate the raw clock result.
	 *
	 * @return string|null
	 */
	private function now(): ?string {
		try {
			$value = call_user_func( $this->clock );
		} catch ( Throwable $exception ) {
			return null;
		}
		return Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_timestamp( $value ) ? $value : null;
	}

	/**
	 * Admit a bounded positive database integer or digit string.
	 *
	 * @param mixed $value Raw candidate value.
	 * @return int|null
	 */
	private function database_positive_int( $value ): ?int {
		if ( is_int( $value ) ) {
			return Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_positive_int( $value ) ? $value : null;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[1-9][0-9]*$/D', $value ) ) {
			return null;
		}
		$integer = (int) $value;
		return Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_positive_int( $integer ) && (string) $integer === $value ? $integer : null;
	}

	/**
	 * Admit a bounded nonnegative database integer or digit string.
	 *
	 * @param mixed $value Raw candidate value.
	 * @return int|null
	 */
	private function database_nonnegative_int( $value ): ?int {
		if ( is_int( $value ) ) {
			return Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_nonnegative_int( $value ) ? $value : null;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) ) {
			return null;
		}
		$integer = (int) $value;
		return Free_Library_Managed_Blob_Cleanup_Request_Contract::valid_nonnegative_int( $integer ) && (string) $integer === $value ? $integer : null;
	}
}

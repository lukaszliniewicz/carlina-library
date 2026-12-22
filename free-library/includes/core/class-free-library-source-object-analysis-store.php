<?php
/**
 * Protected persistence for the analysis state of scanned source objects.
 *
 * One row per object records what was last read from it. An object waits for
 * analysis while it has no row for its current observation revision and
 * analyser version, so no queue has to be kept in step with the scan. The
 * store owns that row, its transitions and the object's sample fingerprint.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Transaction_State', false ) ) {
	require_once __DIR__ . '/class-free-library-transaction-state.php';
}

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

/**
 * Persist the analysis of source objects, one row per object.
 *
 * @phpstan-type RawRecord array<array-key,mixed>
 */
final class Free_Library_Source_Object_Analysis_Store {
	const SCHEMA_VERSION        = 1;
	const SOURCE_SCHEMA_VERSION = 13;
	const ANALYSER_VERSION      = 1;
	const MAX_COUNT             = 9007199254740991;
	const MAX_PAGE_SIZE         = 100;
	const MAX_ATTEMPTS          = 3;

	/**
	 * Failures worth another attempt in a later scan. A run also ends when the
	 * server restarts, so a crash is not proof against the file.
	 */
	const RETRYABLE_REASONS = array( 'read_failed', 'timed_out', 'crashed' );

	/**
	 * Reason codes each finished state may carry; null stands for none.
	 */
	const STATE_REASONS = array(
		'analysed'    => array( null, 'pdf_tools_unavailable' ),
		'unsupported' => array( 'unsupported_format' ),
		'failed'      => array( 'read_failed', 'timed_out', 'crashed', 'invalid_file', 'encrypted' ),
	);

	/**
	 * Columns read back from one analysis row.
	 */
	const ROW_COLUMNS = array( 'id', 'source_object_id', 'source_id', 'observation_revision', 'analyser_version', 'state', 'reason_code', 'attempts', 'scan_id', 'format', 'size_bytes', 'sample_fingerprint', 'full_hash', 'metadata_fingerprint', 'folder_fingerprint', 'needs_grouping' );

	/**
	 * Generic database port with capability checks, not a native wpdb guarantee.
	 *
	 * @var object
	 */
	private $wpdb;
	/**
	 * Validated canonical table prefix.
	 *
	 * @var string
	 */
	private $table_prefix;
	/**
	 * Optional raw verifier dependency whose report is admitted on use.
	 *
	 * @var mixed
	 */
	private $schema_verifier;
	/**
	 * Callable whose raw output is validated before timestamp use.
	 *
	 * @var callable
	 */
	private $clock;
	/**
	 * Whether this store retains its owned transaction state.
	 *
	 * @var bool
	 */
	private $in_transaction = false;
	/**
	 * Whether a rollback attempt left its outcome unconfirmed.
	 *
	 * @var bool
	 */
	private $rollback_unconfirmed = false;

	/**
	 * Configure the generic database port and optional raw dependency overrides.
	 *
	 * @param object $wpdb Generic object port; method results and public cells remain raw.
	 * @param string $table_prefix Per-site WordPress prefix.
	 * @param mixed  $schema_verifier Raw optional read-only verifier dependency; its report is admitted later.
	 * @param mixed  $clock Raw optional clock factory; callback output is admitted later.
	 * @throws InvalidArgumentException When the database port, prefix or verifier is invalid.
	 */
	public function __construct( object $wpdb, string $table_prefix, $schema_verifier = null, $clock = null ) {
		if ( ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'get_row' ) || ! method_exists( $wpdb, 'get_results' ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $table_prefix ) || strlen( $table_prefix ) > 64 || ( null !== $schema_verifier && ! is_callable( $schema_verifier ) && ! method_exists( $schema_verifier, 'verify' ) ) ) {
			throw new InvalidArgumentException( 'Invalid source object analysis store dependency.' );
		}
		$this->wpdb            = $wpdb;
		$this->table_prefix    = substr( $table_prefix, -strlen( 'free_library_' ) ) === 'free_library_' ? $table_prefix : $table_prefix . 'free_library_';
		$this->schema_verifier = $schema_verifier;
		$this->clock           = is_callable( $clock ) ? $clock : static function (): string {
			return gmdate( 'Y-m-d H:i:s' );
		};
	}

	/**
	 * List the objects of a completed scan's source that wait for analysis.
	 *
	 * The request has exactly these keys: schema_version, scan_ref, after_id
	 * and limit.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function pending( array $request ): array {
		if ( ! self::exact_keys( $request, array( 'schema_version', 'scan_ref', 'after_id', 'limit' ) ) || self::SCHEMA_VERSION !== $request['schema_version'] || ! self::valid_scan_ref( $request['scan_ref'] ) || ( 0 !== $request['after_id'] && ! self::valid_positive_input( $request['after_id'] ) ) || ! is_int( $request['limit'] ) || 1 > $request['limit'] || self::MAX_PAGE_SIZE < $request['limit'] ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		$scan = $this->read_scan( $tables, $request['scan_ref'] );
		if ( isset( $scan['failure'] ) ) {
			return $scan['failure'];
		}
		$reasons = implode( ', ', array_fill( 0, count( self::RETRYABLE_REASONS ), '%s' ) );
		$rows    = $this->rows(
			"SELECT o.id, o.object_uuid, o.locator_ref, o.size_bytes, o.etag_fingerprint, o.observation_revision, a.state AS previous_state, a.reason_code AS previous_reason_code, a.attempts AS previous_attempts, a.observation_revision AS previous_revision, a.analyser_version AS previous_version, a.size_bytes AS previous_size_bytes, a.sample_fingerprint AS previous_sample_fingerprint, a.full_hash AS previous_full_hash, a.format AS previous_format FROM {$tables['objects']} o LEFT JOIN {$tables['analyses']} a ON a.source_object_id = o.id WHERE o.source_id = %d AND o.observation_state = 'available' AND o.id > %d AND ( a.id IS NULL OR a.observation_revision <> o.observation_revision OR a.analyser_version <> %d OR a.state = 'started' OR ( a.state = 'failed' AND a.reason_code IN ( {$reasons} ) AND a.attempts < %d AND a.scan_id <> %d ) ) ORDER BY o.id ASC LIMIT %d",
			array_merge( array( $scan['source_id'], (int) $request['after_id'], self::ANALYSER_VERSION ), self::RETRYABLE_REASONS, array( self::MAX_ATTEMPTS, $scan['id'], $request['limit'] ) )
		);
		if ( null === $rows ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		$objects = array();
		foreach ( $rows as $row ) {
			$object = self::normalize_pending( $row );
			if ( null === $object ) {
				return self::failure( 'malformed_state', 'unavailable' );
			}
			$objects[] = $object;
		}
		$last = end( $objects );
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'analysis'       => null,
			'objects'        => $objects,
			'next_after_id'  => count( $objects ) === $request['limit'] && is_array( $last ) ? $last['object_id'] : null,
			'reason_code'    => 'accepted',
		);
	}

	/**
	 * Mark one object as being analysed, before its file is read.
	 *
	 * Earlier results of the same analyser version stay in the row, so that an
	 * unchanged file can keep them. The request has exactly these keys:
	 * schema_version, scan_ref, object_id and observation_revision.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function start( array $request ): array {
		if ( ! self::valid_object_request( $request, array( 'schema_version', 'scan_ref', 'object_id', 'observation_revision' ) ) ) {
			return self::failure( 'invalid_request' );
		}
		$object_id = (int) $request['object_id'];
		$revision  = (int) $request['observation_revision'];
		return $this->transact(
			function ( array $tables, string $timestamp ) use ( $request, $object_id, $revision ): array {
				$context = $this->lock_object( $tables, $request['scan_ref'], $object_id, $revision );
				if ( isset( $context['failure'] ) ) {
					return $context;
				}
				$existing = $this->read_analysis( $tables, $object_id, true );
				if ( 'accepted' !== $existing['state'] && 'not_found' !== $existing['state'] ) {
					return array( 'failure' => self::read_failure( $existing['state'] ) );
				}
				$folder = self::folder_fingerprint( $context['locator_ref'] );
				if ( 'not_found' === $existing['state'] ) {
					$written = $this->write(
						"INSERT INTO {$tables['analyses']} (source_object_id, source_id, observation_revision, analyser_version, state, attempts, scan_id, folder_fingerprint, created_at, updated_at) VALUES (%d, %d, %d, %d, 'started', 1, %d, %s, %s, %s)",
						array( $object_id, $context['source_id'], $revision, self::ANALYSER_VERSION, $context['scan_id'], $folder, $timestamp, $timestamp )
					);
				} else {
					$row          = $existing['row'];
					$same_version = self::ANALYSER_VERSION === $row['analyser_version'];
					$attempts     = $same_version && $row['observation_revision'] === $revision ? $row['attempts'] + 1 : 1;
					// Results of another analyser version must not survive as something to keep.
					$discard = $same_version ? '' : 'format = NULL, size_bytes = NULL, sample_fingerprint = NULL, full_hash = NULL, metadata = NULL, metadata_fingerprint = NULL, ';
					$written = $this->write(
						"UPDATE {$tables['analyses']} SET source_id = %d, observation_revision = %d, analyser_version = %d, state = 'started', reason_code = NULL, attempts = %d, scan_id = %d, folder_fingerprint = %s, {$discard}updated_at = %s WHERE id = %d AND observation_revision = %d",
						array( $context['source_id'], $revision, self::ANALYSER_VERSION, $attempts, $context['scan_id'], $folder, $timestamp, $row['id'], $row['observation_revision'] )
					);
				}
				if ( 1 !== $written ) {
					return array( 'failure' => self::failure( 'transient_failure', 'unavailable' ) );
				}
				return array();
			},
			$object_id,
			null
		);
	}

	/**
	 * Record what reading one started object produced.
	 *
	 * The request has exactly these keys: schema_version, scan_ref, object_id,
	 * observation_revision and outcome. The outcome has exactly these keys:
	 * state, reason_code, format, size_bytes, sample_fingerprint, full_hash and
	 * metadata. Metadata is an array, null, or the string `keep` for a file that
	 * was touched without changing.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function finish( array $request ): array {
		if ( ! self::valid_object_request( $request, array( 'schema_version', 'scan_ref', 'object_id', 'observation_revision', 'outcome' ) ) || ! self::valid_outcome( $request['outcome'] ) ) {
			return self::failure( 'invalid_request' );
		}
		$outcome     = $request['outcome'];
		$keep        = 'keep' === $outcome['metadata'];
		$metadata    = '';
		$fingerprint = '';
		if ( is_array( $outcome['metadata'] ) ) {
			$encoded = Free_Library_Source_Canonical_JSON::encode( $outcome['metadata'] );
			if ( 'accepted' !== $encoded['state'] ) {
				return self::failure( 'payload_too_large' === $encoded['reason'] ? 'metadata_too_large' : 'invalid_request' );
			}
			$metadata    = $encoded['payload'];
			$fingerprint = $encoded['fingerprint'];
		}
		$object_id = (int) $request['object_id'];
		$revision  = (int) $request['observation_revision'];
		// Also of a file that was read but could not be parsed: a later move is recognised by it.
		$sample = $outcome['sample_fingerprint'];
		return $this->transact(
			function ( array $tables, string $timestamp ) use ( $request, $outcome, $keep, $metadata, $fingerprint, $sample, $object_id, $revision ): array {
				$context = $this->lock_object( $tables, $request['scan_ref'], $object_id, $revision );
				if ( isset( $context['failure'] ) ) {
					return $context;
				}
				$existing = $this->read_analysis( $tables, $object_id, true );
				if ( 'accepted' !== $existing['state'] ) {
					return array( 'failure' => 'not_found' === $existing['state'] ? self::failure( 'state_conflict', 'conflict' ) : self::read_failure( $existing['state'] ) );
				}
				$row = $existing['row'];
				if ( 'started' !== $row['state'] || $row['observation_revision'] !== $revision || self::ANALYSER_VERSION !== $row['analyser_version'] ) {
					return array( 'failure' => self::failure( 'state_conflict', 'conflict' ) );
				}
				// Only results read from these very bytes may be carried to a new revision.
				if ( $keep && ( null === $row['full_hash'] || $row['full_hash'] !== $outcome['full_hash'] || $row['sample_fingerprint'] !== $outcome['sample_fingerprint'] || (int) $outcome['size_bytes'] !== $row['size_bytes'] ) ) {
					return array( 'failure' => self::failure( 'state_conflict', 'conflict' ) );
				}
				$set  = "state = %s, reason_code = NULLIF(%s, ''), format = NULLIF(%s, ''), size_bytes = NULLIF(%s, ''), sample_fingerprint = NULLIF(%s, ''), full_hash = NULLIF(%s, ''), scan_id = %d, updated_at = %s";
				$args = array( $outcome['state'], (string) $outcome['reason_code'], (string) $outcome['format'], (string) $outcome['size_bytes'], (string) $outcome['sample_fingerprint'], (string) $outcome['full_hash'], $context['scan_id'], $timestamp );
				if ( ! $keep ) {
					$set .= ", metadata = NULLIF(%s, ''), metadata_fingerprint = NULLIF(%s, ''), needs_grouping = 1";
					array_push( $args, $metadata, $fingerprint );
				}
				array_push( $args, $row['id'], $revision );
				if ( 1 !== $this->write( "UPDATE {$tables['analyses']} SET {$set} WHERE id = %d AND state = 'started' AND observation_revision = %d", $args ) ) {
					return array( 'failure' => self::failure( 'transient_failure', 'unavailable' ) );
				}
				if ( null !== $sample ) {
					// An unchanged value counts as no affected row, so the readback decides.
					if ( null === $this->write( "UPDATE {$tables['objects']} SET sample_fingerprint = %s WHERE id = %d AND observation_revision = %d", array( $sample, $object_id, $revision ) ) || ! $this->object_has_sample( $tables, $object_id, $sample ) ) {
						return array( 'failure' => self::failure( 'transient_failure', 'unavailable' ) );
					}
				}
				return array();
			},
			$object_id,
			$sample
		);
	}

	/**
	 * Count one source's available objects by analysis state.
	 *
	 * Waiting objects have no finished analysis of their current revision by the
	 * current analyser. The request has exactly these keys: schema_version and
	 * source_uuid.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function counts( array $request ): array {
		if ( ! self::exact_keys( $request, array( 'schema_version', 'source_uuid' ) ) || self::SCHEMA_VERSION !== $request['schema_version'] || ! self::valid_uuid( $request['source_uuid'] ) ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		$source = $this->row( "SELECT id FROM {$tables['sources']} WHERE source_uuid = %s LIMIT 1", array( $request['source_uuid'] ) );
		if ( null === $source ) {
			return self::failure( 'not_found' );
		}
		$source_id = is_array( $source ) ? self::positive_int( $source['id'] ?? null ) : null;
		if ( null === $source_id ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		$current = 'a.observation_revision = o.observation_revision AND a.analyser_version = %d';
		$row     = $this->row(
			"SELECT COALESCE(SUM(CASE WHEN a.id IS NULL OR a.observation_revision <> o.observation_revision OR a.analyser_version <> %d OR a.state = 'started' THEN 1 ELSE 0 END), 0) AS waiting, COALESCE(SUM(CASE WHEN {$current} AND a.state = 'analysed' THEN 1 ELSE 0 END), 0) AS analysed, COALESCE(SUM(CASE WHEN {$current} AND a.state = 'unsupported' THEN 1 ELSE 0 END), 0) AS unsupported, COALESCE(SUM(CASE WHEN {$current} AND a.state = 'failed' THEN 1 ELSE 0 END), 0) AS failed FROM {$tables['objects']} o LEFT JOIN {$tables['analyses']} a ON a.source_object_id = o.id WHERE o.source_id = %d AND o.observation_state = 'available'",
			array( self::ANALYSER_VERSION, self::ANALYSER_VERSION, self::ANALYSER_VERSION, self::ANALYSER_VERSION, $source_id )
		);
		$counts  = array();
		foreach ( array( 'waiting', 'analysed', 'unsupported', 'failed' ) as $key ) {
			$count = is_array( $row ) ? self::count_int( $row[ $key ] ?? null ) : null;
			if ( null === $count ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}
			$counts[ $key ] = $count;
		}
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'analysis'       => null,
			'counts'         => $counts,
			'reason_code'    => 'accepted',
		);
	}

	/**
	 * Run one analysis-row write inside an owned transaction and confirm it.
	 *
	 * @param callable    $work Receives the tables and timestamp; returns an array with `failure` to abort.
	 * @param int         $object_id Object whose analysis row the work writes.
	 * @param string|null $sample Sample fingerprint the object must carry after commit, or null.
	 * @return array<string,mixed>
	 */
	private function transact( callable $work, int $object_id, ?string $sample ): array {
		$timestamp = $this->now();
		if ( null === $timestamp ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		if ( $this->rollback_unconfirmed ) {
			return self::failure( 'rollback_unconfirmed', 'unavailable' );
		}
		if ( ! $this->begin_transaction() ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		try {
			$result = $work( $tables, $timestamp );
			if ( isset( $result['failure'] ) ) {
				return $this->abort( $result['failure']['reason_code'], $result['failure']['state'] );
			}
			$written = $this->read_analysis( $tables, $object_id, true );
			if ( 'accepted' !== $written['state'] ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$this->commit();
			if ( $this->rollback_unconfirmed ) {
				return self::failure( 'rollback_unconfirmed', 'unavailable' );
			}
			$readback = $this->read_analysis( $tables, $object_id, false );
			if ( 'accepted' !== $readback['state'] || $readback['row'] !== $written['row'] || ( null !== $sample && ! $this->object_has_sample( $tables, $object_id, $sample ) ) ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}
			$analysis = $readback['row'];
			unset( $analysis['id'] );
			return array(
				'schema_version' => self::SCHEMA_VERSION,
				'state'          => 'ok',
				'analysis'       => $analysis,
				'reason_code'    => 'accepted',
			);
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		}
	}

	/**
	 * Read a scan that may be analysed: completed, on its source's current generation.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param string               $scan_ref Validated scan reference.
	 * @return array{id:int,source_id:int}|array{failure:array<string,mixed>}
	 */
	private function read_scan( array $tables, string $scan_ref ): array {
		$row = $this->row( "SELECT ss.id, ss.source_id, ss.source_configuration_generation, ss.lifecycle_state, s.configuration_generation FROM {$tables['sessions']} ss INNER JOIN {$tables['sources']} s ON s.id = ss.source_id WHERE ss.scan_fingerprint = %s LIMIT 1", array( hash( 'sha256', $scan_ref ) ) );
		if ( null === $row ) {
			return array( 'failure' => self::failure( 'not_found' ) );
		}
		$id        = is_array( $row ) ? self::positive_int( $row['id'] ?? null ) : null;
		$source_id = is_array( $row ) ? self::positive_int( $row['source_id'] ?? null ) : null;
		if ( false === $row || null === $id || null === $source_id ) {
			return array( 'failure' => self::failure( 'transient_failure', 'unavailable' ) );
		}
		if ( 'completed' !== ( $row['lifecycle_state'] ?? null ) ) {
			return array( 'failure' => self::failure( 'scan_not_completed', 'conflict' ) );
		}
		if ( self::positive_int( $row['source_configuration_generation'] ?? null ) !== self::positive_int( $row['configuration_generation'] ?? null ) ) {
			return array( 'failure' => self::failure( 'superseded', 'conflict' ) );
		}
		return array(
			'id'        => $id,
			'source_id' => $source_id,
		);
	}

	/**
	 * Lock an available object of the scan's source at the revision the caller read.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param string               $scan_ref Validated scan reference.
	 * @param int                  $object_id Source object identity.
	 * @param int                  $revision Observation revision the caller read.
	 * @return array{scan_id:int,source_id:int,locator_ref:string}|array{failure:array<string,mixed>}
	 */
	private function lock_object( array $tables, string $scan_ref, int $object_id, int $revision ): array {
		$scan = $this->read_scan( $tables, $scan_ref );
		if ( isset( $scan['failure'] ) ) {
			return $scan;
		}
		$row = $this->row( "SELECT id, source_id, locator_ref, observation_state, observation_revision FROM {$tables['objects']} WHERE id = %d LIMIT 1 FOR UPDATE", array( $object_id ) );
		if ( null === $row ) {
			return array( 'failure' => self::failure( 'object_not_found' ) );
		}
		$source_id = is_array( $row ) ? self::positive_int( $row['source_id'] ?? null ) : null;
		$locator   = is_array( $row ) ? ( $row['locator_ref'] ?? null ) : null;
		if ( null === $source_id || ! is_string( $locator ) || '' === $locator ) {
			return array( 'failure' => self::failure( 'transient_failure', 'unavailable' ) );
		}
		if ( $source_id !== $scan['source_id'] ) {
			return array( 'failure' => self::failure( 'source_mismatch', 'conflict' ) );
		}
		if ( self::positive_int( $row['observation_revision'] ?? null ) !== $revision ) {
			return array( 'failure' => self::failure( 'observation_conflict', 'conflict' ) );
		}
		if ( 'available' !== ( $row['observation_state'] ?? null ) ) {
			return array( 'failure' => self::failure( 'object_unavailable', 'conflict' ) );
		}
		return array(
			'scan_id'     => $scan['id'],
			'source_id'   => $source_id,
			'locator_ref' => $locator,
		);
	}

	/**
	 * Read and normalize one object's analysis row.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $object_id Source object identity.
	 * @param bool                 $for_update Whether to take the transaction row lock.
	 * @return array{state:'accepted',row:array<string,mixed>}|array{state:'not_found'|'database_error'|'malformed'}
	 */
	private function read_analysis( array $tables, int $object_id, bool $for_update ): array {
		$row = $this->row( 'SELECT ' . implode( ', ', self::ROW_COLUMNS ) . " FROM {$tables['analyses']} WHERE source_object_id = %d LIMIT 1" . ( $for_update ? ' FOR UPDATE' : '' ), array( $object_id ) );
		if ( false === $row ) {
			return array( 'state' => 'database_error' );
		}
		if ( null === $row ) {
			return array( 'state' => 'not_found' );
		}
		$normalized = self::normalize_row( $row );
		return null === $normalized ? array( 'state' => 'malformed' ) : array(
			'state' => 'accepted',
			'row'   => $normalized,
		);
	}

	/**
	 * Whether an object carries the given sample fingerprint.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $object_id Source object identity.
	 * @param string               $sample Expected sample fingerprint.
	 */
	private function object_has_sample( array $tables, int $object_id, string $sample ): bool {
		$row = $this->row( "SELECT sample_fingerprint FROM {$tables['objects']} WHERE id = %d LIMIT 1", array( $object_id ) );
		return is_array( $row ) && ( $row['sample_fingerprint'] ?? null ) === $sample;
	}

	/**
	 * Admit one stored analysis row.
	 *
	 * @param array<array-key,mixed> $row Raw database row.
	 * @return array<string,mixed>|null
	 */
	private static function normalize_row( array $row ): ?array {
		if ( ! self::exact_keys( $row, self::ROW_COLUMNS ) ) {
			return null;
		}
		$numbers = array();
		foreach ( array( 'id', 'source_object_id', 'source_id', 'observation_revision', 'analyser_version', 'attempts', 'scan_id' ) as $column ) {
			$numbers[ $column ] = self::positive_int( $row[ $column ] );
			if ( null === $numbers[ $column ] ) {
				return null;
			}
		}
		$size     = null === $row['size_bytes'] ? null : self::count_int( $row['size_bytes'] );
		$grouping = self::count_int( $row['needs_grouping'] );
		if ( ! in_array( $row['state'], array( 'started', 'analysed', 'unsupported', 'failed' ), true ) || ( null !== $row['reason_code'] && ! is_string( $row['reason_code'] ) ) || ( null !== $row['format'] && ! is_string( $row['format'] ) ) || ( null !== $row['size_bytes'] && null === $size ) || ! self::valid_nullable_hex( $row['sample_fingerprint'], 32 ) || ! self::valid_nullable_hex( $row['full_hash'], 32 ) || ! self::valid_nullable_hex( $row['metadata_fingerprint'], 64 ) || null === $row['folder_fingerprint'] || ! self::valid_nullable_hex( $row['folder_fingerprint'], 64 ) || ( 0 !== $grouping && 1 !== $grouping ) ) {
			return null;
		}
		return array(
			'id'                   => $numbers['id'],
			'object_id'            => $numbers['source_object_id'],
			'source_id'            => $numbers['source_id'],
			'observation_revision' => $numbers['observation_revision'],
			'analyser_version'     => $numbers['analyser_version'],
			'state'                => $row['state'],
			'reason_code'          => $row['reason_code'],
			'attempts'             => $numbers['attempts'],
			'scan_id'              => $numbers['scan_id'],
			'format'               => $row['format'],
			'size_bytes'           => $size,
			'sample_fingerprint'   => $row['sample_fingerprint'],
			'full_hash'            => $row['full_hash'],
			'metadata_fingerprint' => $row['metadata_fingerprint'],
			'folder_fingerprint'   => $row['folder_fingerprint'],
			'needs_grouping'       => 1 === $grouping,
		);
	}

	/**
	 * Admit one pending object with its earlier analysis, if any.
	 *
	 * @param array<array-key,mixed> $row Raw database row.
	 * @return array<string,mixed>|null
	 */
	private static function normalize_pending( array $row ): ?array {
		if ( ! self::exact_keys( $row, array( 'id', 'object_uuid', 'locator_ref', 'size_bytes', 'etag_fingerprint', 'observation_revision', 'previous_state', 'previous_reason_code', 'previous_attempts', 'previous_revision', 'previous_version', 'previous_size_bytes', 'previous_sample_fingerprint', 'previous_full_hash', 'previous_format' ) ) ) {
			return null;
		}
		$id       = self::positive_int( $row['id'] );
		$revision = self::positive_int( $row['observation_revision'] );
		$size     = null === $row['size_bytes'] ? null : self::count_int( $row['size_bytes'] );
		if ( null === $id || null === $revision || ! self::valid_uuid( $row['object_uuid'] ) || ! is_string( $row['locator_ref'] ) || '' === $row['locator_ref'] || ( null !== $row['size_bytes'] && null === $size ) || ! self::valid_nullable_hex( $row['etag_fingerprint'], 64 ) ) {
			return null;
		}
		$previous = null;
		if ( null !== $row['previous_state'] ) {
			$previous = array(
				'state'                => $row['previous_state'],
				'reason_code'          => $row['previous_reason_code'],
				'attempts'             => self::positive_int( $row['previous_attempts'] ),
				'observation_revision' => self::positive_int( $row['previous_revision'] ),
				'analyser_version'     => self::positive_int( $row['previous_version'] ),
				'size_bytes'           => null === $row['previous_size_bytes'] ? null : self::count_int( $row['previous_size_bytes'] ),
				'sample_fingerprint'   => $row['previous_sample_fingerprint'],
				'full_hash'            => $row['previous_full_hash'],
				'format'               => $row['previous_format'],
			);
			if ( ! in_array( $previous['state'], array( 'started', 'analysed', 'unsupported', 'failed' ), true ) || null === $previous['attempts'] || null === $previous['observation_revision'] || null === $previous['analyser_version'] || ( null !== $row['previous_size_bytes'] && null === $previous['size_bytes'] ) || ! self::valid_nullable_hex( $previous['sample_fingerprint'], 32 ) || ! self::valid_nullable_hex( $previous['full_hash'], 32 ) || ( null !== $previous['reason_code'] && ! is_string( $previous['reason_code'] ) ) || ( null !== $previous['format'] && ! is_string( $previous['format'] ) ) ) {
				return null;
			}
		}
		return array(
			'object_id'            => $id,
			'object_uuid'          => $row['object_uuid'],
			'locator_ref'          => $row['locator_ref'],
			'size_bytes'           => $size,
			'stat_fingerprint'     => $row['etag_fingerprint'],
			'observation_revision' => $revision,
			'previous'             => $previous,
		);
	}

	/**
	 * Fingerprint the folder that holds a file; the root folder is the empty string.
	 *
	 * @param string $locator Source-relative file locator.
	 */
	private static function folder_fingerprint( string $locator ): string {
		$slash = strrpos( $locator, '/' );
		return hash( 'sha256', false === $slash ? '' : substr( $locator, 0, $slash ) );
	}

	/**
	 * Admit the request fields shared by start and finish.
	 *
	 * @param array<array-key,mixed> $request Raw request.
	 * @param array<int,string>      $keys Exact expected key set.
	 */
	private static function valid_object_request( array $request, array $keys ): bool {
		return self::exact_keys( $request, $keys ) && self::SCHEMA_VERSION === $request['schema_version'] && self::valid_scan_ref( $request['scan_ref'] ) && self::valid_positive_input( $request['object_id'] ) && self::valid_positive_input( $request['observation_revision'] );
	}

	/**
	 * Admit a finished outcome and the agreement between its fields.
	 *
	 * @param mixed $outcome Raw outcome.
	 */
	private static function valid_outcome( $outcome ): bool {
		if ( ! is_array( $outcome ) || ! self::exact_keys( $outcome, array( 'state', 'reason_code', 'format', 'size_bytes', 'sample_fingerprint', 'full_hash', 'metadata' ) ) || ! is_string( $outcome['state'] ) || ! isset( self::STATE_REASONS[ $outcome['state'] ] ) || ! in_array( $outcome['reason_code'], self::STATE_REASONS[ $outcome['state'] ], true ) ) {
			return false;
		}
		if ( ( null !== $outcome['format'] && ( ! is_string( $outcome['format'] ) || 1 !== preg_match( '/^[a-z0-9]{1,32}$/D', $outcome['format'] ) ) ) || ( null !== $outcome['size_bytes'] && null === self::count_int( $outcome['size_bytes'] ) ) || ! self::valid_nullable_hex( $outcome['sample_fingerprint'], 32 ) || ! self::valid_nullable_hex( $outcome['full_hash'], 32 ) ) {
			return false;
		}
		if ( 'analysed' !== $outcome['state'] ) {
			return null === $outcome['metadata'];
		}
		// An analysed file has been read, so its size and sample are known.
		return null !== $outcome['size_bytes'] && null !== $outcome['sample_fingerprint'] && ( null === $outcome['metadata'] || 'keep' === $outcome['metadata'] || is_array( $outcome['metadata'] ) );
	}

	/**
	 * Construct the canonical source table mappings.
	 *
	 * @return array<string,string>|null
	 */
	private function tables(): ?array {
		return 1 === preg_match( '/^[A-Za-z0-9_]+$/D', $this->table_prefix ) ? array(
			'sources'  => $this->table_prefix . 'catalogue_sources',
			'objects'  => $this->table_prefix . 'source_objects',
			'sessions' => $this->table_prefix . 'source_scan_sessions',
			'analyses' => $this->table_prefix . 'source_object_analyses',
		) : null;
	}

	/**
	 * Admit the raw verifier report or return the finite readiness refusal.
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
	 * Construct a bounded failure envelope without a payload.
	 *
	 * @param string $reason Reason.
	 * @param string $state State.
	 * @return array<string,mixed>
	 */
	private static function failure( string $reason, string $state = 'failed' ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => in_array( $state, array( 'failed', 'unavailable', 'conflict' ), true ) ? $state : 'failed',
			'analysis'       => null,
			'reason_code'    => in_array( $reason, array( 'invalid_request', 'metadata_too_large', 'not_ready', 'not_found', 'scan_not_completed', 'superseded', 'object_not_found', 'object_unavailable', 'source_mismatch', 'observation_conflict', 'state_conflict', 'transient_failure', 'rollback_unconfirmed', 'malformed_state' ), true ) ? $reason : 'transient_failure',
		);
	}

	/**
	 * Map one finite read status to its failure envelope.
	 *
	 * @param string $state Read status from a private read helper.
	 * @return array<string,mixed>
	 */
	private static function read_failure( string $state ): array {
		return 'malformed' === $state ? self::failure( 'malformed_state', 'unavailable' ) : self::failure( 'transient_failure', 'unavailable' );
	}

	/**
	 * Compare key sets independently of their input order.
	 *
	 * @param array<array-key,mixed>  $value Raw value to validate.
	 * @param array<array-key,string> $expected Expected keys.
	 */
	private static function exact_keys( array $value, array $expected ): bool {
		$keys = array_keys( $value );
		sort( $keys, SORT_STRING );
		sort( $expected, SORT_STRING );
		return $keys === $expected;
	}

	/**
	 * Validate a positive native or short decimal-text identity.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_positive_input( $value ): bool {
		return null !== self::positive_int( $value ) && self::positive_int( $value ) <= self::MAX_COUNT;
	}

	/**
	 * Convert a nonnegative native or short decimal-text count.
	 *
	 * @param mixed $value Raw database or command value.
	 */
	private static function count_int( $value ): ?int {
		if ( is_int( $value ) && 0 <= $value ) {
			return $value;
		}
		return is_string( $value ) && 1 === preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) && strlen( $value ) < 17 ? (int) $value : null;
	}

	/**
	 * Convert a positive native or short decimal-text identity.
	 *
	 * @param mixed $value Raw database or command value.
	 */
	private static function positive_int( $value ): ?int {
		$count = self::count_int( $value );
		return null === $count || 0 === $count ? null : $count;
	}

	/**
	 * Validate a nullable lowercase hexadecimal value of one length.
	 *
	 * @param mixed $value Raw value to validate.
	 * @param int   $length Required length.
	 */
	private static function valid_nullable_hex( $value, int $length ): bool {
		return null === $value || ( is_string( $value ) && strlen( $value ) === $length && 1 === preg_match( '/^[a-f0-9]+$/D', $value ) );
	}

	/**
	 * Validate the lowercase UUID spelling used by source records.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Validate a scan reference as the scan store spells it.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_scan_ref( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^scan_v1_[A-Za-z0-9_-]{8,183}$/D', $value );
	}

	/**
	 * Admit a raw clock result as a UTC SQL timestamp.
	 */
	private function now(): ?string {
		try {
			$timestamp = call_user_func( $this->clock );
		} catch ( Throwable $exception ) {
			return null;
		}
		return is_string( $timestamp ) && 1 === preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $timestamp ) ? $timestamp : null;
	}

	/**
	 * Start an owned transaction only after idle-session admission.
	 */
	private function begin_transaction(): bool {
		if ( $this->rollback_unconfirmed || ! method_exists( $this->wpdb, 'suppress_errors' ) || false !== Free_Library_Transaction_State::is_active( $this->wpdb ) ) {
			return false;
		}
		try {
			$this->clear_error();
			$started = $this->wpdb->query( 'START TRANSACTION' );
		} catch ( Throwable $exception ) {
			return false;
		}
		$this->in_transaction = false !== $started && ! $this->has_error();
		return $this->in_transaction;
	}

	/**
	 * Request commit and retain the existing uncertainty handling.
	 *
	 * @phpstan-impure
	 */
	private function commit(): bool {
		try {
			$this->clear_error();
			$result = $this->wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' );
		} catch ( Throwable $exception ) {
			$result = false;
		}
		if ( false === $result || $this->has_error() ) {
			$this->rollback();
			$this->in_transaction = false;
			return false;
		}
		$this->in_transaction = false;
		return true;
	}

	/**
	 * Request rollback while leaving explicit rereads authoritative.
	 *
	 * @phpstan-impure
	 */
	private function rollback(): bool {
		if ( ! $this->in_transaction ) {
			return true;
		}
		$result = false;
		try {
			$this->clear_error();
			$result = $this->wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		} catch ( Throwable $exception ) {
			$this->in_transaction       = false;
			$this->rollback_unconfirmed = true;
			return false;
		}
		$this->in_transaction = false;
		if ( false === $result || $this->has_error() ) {
			$this->rollback_unconfirmed = true;
			return false;
		}
		return true;
	}

	/**
	 * Roll back and build a failure, reporting an unconfirmed rollback distinctly.
	 *
	 * @param string $reason Primary failure reason.
	 * @param string $state Primary result state.
	 * @return array<string,mixed>
	 */
	private function abort( string $reason, string $state = 'failed' ): array {
		if ( $this->rollback_unconfirmed || ! $this->rollback() ) {
			return self::failure( 'rollback_unconfirmed', 'unavailable' );
		}
		return self::failure( $reason, $state );
	}

	/**
	 * Prepare and execute one write.
	 *
	 * @param string                 $sql Sql.
	 * @param array<array-key,mixed> $args Raw bound SQL argument cells.
	 * @return int|null Affected rows, or null when the write failed.
	 */
	private function write( string $sql, array $args ): ?int {
		if ( $this->rollback_unconfirmed ) {
			return null;
		}
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from fixed text and validated table names; all data values are bound.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return null;
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$result = $this->wpdb->query( $query );
		} catch ( Throwable $exception ) {
			return null;
		}
		return false === $result || $this->has_error() ? null : (int) $result;
	}

	/**
	 * Admit only an outer array row or the finite absence/failure sentinels.
	 *
	 * @param string                 $sql Sql.
	 * @param array<array-key,mixed> $args Raw bound SQL argument cells.
	 * @return RawRecord|null|false
	 */
	private function row( string $sql, array $args ) {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from fixed text and validated table names; all data values are bound.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false;
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$row = $this->wpdb->get_row( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return false;
		}
		return $this->has_error() ? false : ( null === $row || false === $row ? null : ( is_array( $row ) ? $row : false ) );
	}

	/**
	 * Admit only outer array rows or a finite failure sentinel.
	 *
	 * @param string                 $sql Sql.
	 * @param array<array-key,mixed> $args Raw bound SQL argument cells.
	 * @return array<int,RawRecord>|null
	 */
	private function rows( string $sql, array $args ): ?array {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from fixed text and validated table names; all data values are bound.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return null;
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$rows = $this->wpdb->get_results( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( $this->has_error() || ! is_array( $rows ) ) {
			return null;
		}
		$normalized = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				return null;
			}
			$normalized[] = $row;
		}
		return $normalized;
	}

	/**
	 * Clear the optional database-port error cell.
	 */
	private function clear_error(): void {
		if ( property_exists( $this->wpdb, 'last_error' ) ) {
			$this->wpdb->last_error = '';
		}
	}

	/**
	 * Inspect the optional raw database-port error cell.
	 */
	private function has_error(): bool {
		return property_exists( $this->wpdb, 'last_error' ) && '' !== (string) $this->wpdb->last_error;
	}
}

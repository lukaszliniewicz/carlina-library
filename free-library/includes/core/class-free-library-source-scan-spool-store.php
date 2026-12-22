<?php
/**
 * Private, transport-free persistence for ordered source-scan spools.
 *
 * This class is deliberately a detached CAS boundary.  It does not know how
 * a producer obtains names, and it never opens files, starts a process, calls
 * a provider, or constructs a scan/enumeration transport.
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
if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist' ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

/**
 * Persist protected ordered scan spools and their retained entry evidence.
 *
 * @phpstan-type RawRecord array<array-key,mixed>
 */
final class Free_Library_Source_Scan_Spool_Store {
	const SCHEMA_VERSION          = 1;
	const SOURCE_SCHEMA_VERSION   = 13;
	const MAX_COUNT               = 9007199254740991;
	const MAX_BATCH               = 100;
	const ENTRY_DOMAIN            = 'free-library/source-scan-spool-entry/v1';
	const SEQUENCE_DOMAIN         = 'free-library/source-scan-spool-sequence/v1';
	const INITIAL_SEQUENCE_DOMAIN = 'free-library/source-scan-spool-sequence-initial/v1';
	const MANIFEST_DOMAIN         = 'free-library/source-scan-spool-manifest/v1';
	const CLEANUP_DOMAIN          = 'free-library/source-scan-spool-cleanup/v1';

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
	 * Callable whose raw output is validated before UUID use.
	 *
	 * @var callable():mixed
	 */
	private $uuid_factory;
	/**
	 * Callable whose raw output is validated before timestamp use.
	 *
	 * @var callable():mixed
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
	 * @param string $table_prefix Per-site WordPress table prefix.
	 * @param mixed  $schema_verifier Raw optional verifier dependency; its report is admitted on use.
	 * @param mixed  $uuid_factory Raw optional UUID factory; callback output is admitted on use.
	 * @param mixed  $clock Raw optional clock factory; callback output is admitted on use.
	 * @throws InvalidArgumentException When the database port, prefix or verifier is invalid.
	 */
	public function __construct( object $wpdb, string $table_prefix, $schema_verifier = null, $uuid_factory = null, $clock = null ) {
		if ( ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'get_row' ) || ! method_exists( $wpdb, 'get_results' ) || ! method_exists( $wpdb, 'suppress_errors' ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $table_prefix ) || strlen( $table_prefix ) > 64 || ( null !== $schema_verifier && ! is_callable( $schema_verifier ) && ! method_exists( $schema_verifier, 'verify' ) ) ) {
			throw new InvalidArgumentException( 'Invalid source scan spool store dependency.' );
		}
		$this->wpdb            = $wpdb;
		$this->table_prefix    = 'free_library_' === substr( $table_prefix, -strlen( 'free_library_' ) ) ? $table_prefix : $table_prefix . 'free_library_';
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
	 * Create or reread one spool for the retained session and directory.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by the owning operation.
	 * @return array<string,mixed>
	 */
	public function create( array $request ): array {
		$candidate = self::validate_create( $request );
		if ( null === $candidate ) {
			return self::failure( 'invalid_request' );
		}
		$ready     = $this->schema_ready();
		$tables    = $this->tables();
		$timestamp = $this->now();
		if ( null !== $ready || null === $tables || null === $timestamp ) {
			return $ready ?? self::failure( 'unavailable', 'unavailable' );
		}
		if ( ! $this->begin_transaction() ) {
			return self::failure( 'unavailable', 'unavailable' );
		}
		try {
			$session = $this->session_by_ref( $tables, $candidate['scan_ref'], true );
			if ( false === $session ) {
				return $this->abort( 'unavailable', 'unavailable' );
			}
			if ( null === $session || ! in_array( $session['lifecycle_state'], array( 'prepared', 'active' ), true ) ) {
				return $this->abort( null === $session ? 'not_found' : 'conflict', null === $session ? 'failed' : 'conflict' );
			}
			$source = $this->source_for_session( $tables, $session, true );
			if ( false === $source ) {
				return $this->abort( 'unavailable', 'unavailable' );
			}
			if ( null === $source ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			$existing = $this->spool_by_scan_directory( $tables, (int) $session['id'], $candidate['directory_fingerprint'], true );
			if ( false === $existing ) {
				return $this->abort( 'unavailable', 'unavailable' );
			}
			if ( is_array( $existing ) ) {
				if ( ! $this->rollback() ) {
					return self::failure( 'rollback_unconfirmed', 'unavailable' );
				}
				return self::same_create( $existing, $session, $candidate ) ? self::success( self::descriptor( $existing ) ) : self::failure( 'conflict', 'conflict' );
			}
			$uuid = $this->new_uuid();
			if ( null === $uuid ) {
				return $this->abort( 'unavailable', 'unavailable' );
			}
			$sql = "INSERT INTO {$tables['spools']} (spool_uuid, scan_id, directory_fingerprint, directory_identity_fingerprint, producer_kind, producer_contract_version, producer_state_fingerprint, manifest_fingerprint, lifecycle_state, revision, entry_quota, byte_quota, expected_entry_count, expected_byte_count, persisted_entry_count, persisted_byte_count, created_by, updated_by, created_at, updated_at, ready_at, terminal_at) VALUES (%s, %d, %s, %s, %s, %d, NULL, NULL, 'building', 1, %d, %d, NULL, NULL, 0, 0, %d, %d, %s, %s, NULL, NULL)";
			if ( ! $this->write( $sql, array( $uuid, $session['id'], $candidate['directory_fingerprint'], $candidate['directory_identity_fingerprint'], $candidate['producer_kind'], 1, $candidate['entry_quota'], $candidate['byte_quota'], $candidate['actor_id'], $candidate['actor_id'], $timestamp, $timestamp ) ) ) {
				$retry = $this->spool_by_scan_directory( $tables, (int) $session['id'], $candidate['directory_fingerprint'], true );
				if ( ! $this->rollback() ) {
					return self::failure( 'rollback_unconfirmed', 'unavailable' );
				}
				return is_array( $retry ) && self::same_create( $retry, $session, $candidate ) ? self::success( self::descriptor( $retry ) ) : self::failure( 'unavailable', 'unavailable' );
			}
			$row   = $this->spool_by_uuid( $tables, $uuid, false );
			$exact = is_array( $row ) && self::same_new_create( $row, $session, $candidate, $timestamp );
			$this->commit();
			if ( $this->rollback_unconfirmed ) {
				return self::failure( 'rollback_unconfirmed', 'unavailable' );
			}
			$post = $this->spool_by_uuid( $tables, $uuid, false );
			return $exact && is_array( $post ) && self::same_new_create( $post, $session, $candidate, $timestamp ) ? self::success( self::descriptor( $post ) ) : self::failure( 'unavailable', 'unavailable' );
		} catch ( Throwable $exception ) {
			return $this->abort( 'unavailable', 'unavailable' );
		}
	}

	/**
	 * Read the current redacted spool descriptor.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by the owning operation.
	 * @return array<string,mixed>
	 */
	public function inspect( array $request ): array {
		if ( array_keys( $request ) !== array( 'schema_version', 'spool_ref' ) || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! self::valid_spool_ref( $request['spool_ref'] ?? null ) ) {
			return self::failure( 'invalid_request' );
		}
		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready || null === $tables ) {
			return $ready ?? self::failure( 'unavailable', 'unavailable' );
		}
		$row = $this->spool_by_uuid( $tables, substr( $request['spool_ref'], 9 ), false );
		if ( false === $row ) {
			return self::failure( 'unavailable', 'unavailable' );
		}
		return is_array( $row ) ? self::success( self::descriptor( $row ) ) : self::failure( 'not_found' );
	}

	/**
	 * Prepare the store-owned initial sequence seed without changing state.
	 *
	 * The manifest base contains the internal scan relation, so it must never
	 * cross this boundary.  The returned seed is consequently limited to the
	 * domain-separated initial sequence fingerprint and the feasible totals.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by the owning operation.
	 * @return array<string,mixed>
	 */
	public function prepare_manifest( array $request ): array {
		if ( array_keys( $request ) !== array( 'schema_version', 'spool_ref', 'revision', 'expected_entry_count', 'expected_byte_count' ) || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! self::valid_spool_ref( $request['spool_ref'] ?? null ) || ! self::valid_positive_input( $request['revision'] ?? null ) || ! self::valid_manifest_totals( $request['expected_entry_count'] ?? null, $request['expected_byte_count'] ?? null ) ) {
			return self::failure( 'invalid_request' );
		}
		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready || null === $tables || ! $this->begin_transaction() ) {
			return $ready ?? self::failure( 'unavailable', 'unavailable' );
		}
		try {
			$locked = $this->lock_authority_and_spool( $tables, substr( $request['spool_ref'], 9 ), true );
			if ( null === $locked ) {
				return $this->abort( 'not_found' );
			}
			if ( isset( $locked['failure'] ) ) {
				return $this->abort( (string) ( $locked['failure']['reason_code'] ?? 'transient_failure' ), (string) ( $locked['failure']['state'] ?? 'failed' ) );
			}
			$row = $locked['spool'];
			if ( 'building' !== $row['lifecycle_state'] || $row['revision'] !== $request['revision'] || 0 !== $row['persisted_entry_count'] || 0 !== $row['persisted_byte_count'] ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			if ( $request['expected_entry_count'] > $row['entry_quota'] || $request['expected_byte_count'] > $row['byte_quota'] ) {
				return $this->abort( 'quota_exceeded' );
			}
			$base       = self::manifest_base( $row, $request['expected_entry_count'], $request['expected_byte_count'] );
			$base_fp    = self::canonical_fingerprint( $base );
			$initial_fp = null === $base_fp ? null : hash( 'sha256', self::INITIAL_SEQUENCE_DOMAIN . "\0" . $base_fp );
			if ( null === $initial_fp || ! self::valid_fingerprint( $initial_fp ) || ! $this->commit() ) {
				return $this->abort( 'unavailable', 'unavailable' );
			}
			return self::manifest_seed_success( self::descriptor( $row ), $initial_fp, $request['expected_entry_count'], $request['expected_byte_count'] );
		} catch ( Throwable $exception ) {
			return $this->abort( 'unavailable', 'unavailable' );
		}
	}

	/**
	 * Declare the bounded totals and final sequence for a building spool.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by the owning operation.
	 * @return array<string,mixed>
	 */
	public function declare_manifest( array $request ): array {
		if ( array_keys( $request ) !== array( 'schema_version', 'spool_ref', 'revision', 'expected_entry_count', 'expected_byte_count', 'final_sequence_fingerprint', 'actor_id' ) || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! self::valid_spool_ref( $request['spool_ref'] ?? null ) || ! self::valid_positive_input( $request['revision'] ?? null ) || ! self::valid_manifest_totals( $request['expected_entry_count'] ?? null, $request['expected_byte_count'] ?? null ) || ! self::valid_fingerprint( $request['final_sequence_fingerprint'] ?? null ) || ! self::valid_positive_input( $request['actor_id'] ?? null ) ) {
			return self::failure( 'invalid_request' );
		}
		return $this->mutate_with_authority(
			$request,
			'declare',
			function ( array $row, array $session, array $source, array $tables, string $timestamp ) use ( $request ): array {
				$expected = array(
					'entry' => $request['expected_entry_count'],
					'bytes' => $request['expected_byte_count'],
					'final' => $request['final_sequence_fingerprint'],
				);
				if ( $row['revision'] === $request['revision'] + 1 && 'ingesting' === $row['lifecycle_state'] && self::manifest_matches_request( $row, $expected, $request['actor_id'] ) ) {
					return array(
						'replay' => true,
						'row'    => $row,
					);
				}
				if ( 'building' !== $row['lifecycle_state'] || $row['revision'] !== $request['revision'] || 0 !== $row['persisted_entry_count'] || 0 !== $row['persisted_byte_count'] ) {
					return array( 'failure' => self::failure( 'conflict', 'conflict' ) );
				}
				if ( $request['expected_entry_count'] > $row['entry_quota'] || $request['expected_byte_count'] > $row['byte_quota'] ) {
					return array( 'failure' => self::failure( 'quota_exceeded' ) );
				}
				$base    = self::manifest_base( $row, $request['expected_entry_count'], $request['expected_byte_count'] );
				$base_fp = self::canonical_fingerprint( $base );
				if ( null === $base_fp ) {
					return array( 'failure' => self::failure( 'unavailable', 'unavailable' ) );
				}
				$initial = hash( 'sha256', self::INITIAL_SEQUENCE_DOMAIN . "\0" . $base_fp );
				if ( 0 === $request['expected_entry_count'] && 0 === $request['expected_byte_count'] && ! hash_equals( $initial, $request['final_sequence_fingerprint'] ) ) {
					return array( 'failure' => self::failure( 'conflict', 'conflict' ) );
				}
				$manifest = self::manifest_fingerprint( $base, $request['final_sequence_fingerprint'] );
				if ( null === $manifest ) {
					return array( 'failure' => self::failure( 'unavailable', 'unavailable' ) );
				}
				$next                    = $row;
				$next['lifecycle_state'] = 'ingesting';
				$next['revision']++;
				$next['expected_entry_count']       = $request['expected_entry_count'];
				$next['expected_byte_count']        = $request['expected_byte_count'];
				$next['manifest_fingerprint']       = $manifest;
				$next['producer_state_fingerprint'] = $initial;
				$next['updated_by']                 = $request['actor_id'];
				$next['updated_at']                 = $timestamp;
				if ( ! $this->update_manifest( $tables, $row, $next ) ) {
					return array( 'failure' => self::failure( 'conflict', 'conflict' ) );
				}
				$next['request_final_sequence_fingerprint'] = $request['final_sequence_fingerprint'];
				return array( 'next' => $next );
			}
		);
	}

	/**
	 * Append one admitted ordered batch with retained replay checks.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by the owning operation.
	 * @return array<string,mixed>
	 */
	public function append_ordered_batch( array $request ): array {
		if ( array_keys( $request ) !== array( 'schema_version', 'spool_ref', 'revision', 'manifest_fingerprint', 'persisted_entry_count', 'persisted_byte_count', 'sequence_fingerprint', 'entries', 'actor_id' ) || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! self::valid_spool_ref( $request['spool_ref'] ?? null ) || ! self::valid_positive_input( $request['revision'] ?? null ) || ! self::valid_fingerprint( $request['manifest_fingerprint'] ?? null ) || ! self::valid_count_input( $request['persisted_entry_count'] ?? null ) || ! self::valid_count_input( $request['persisted_byte_count'] ?? null ) || ! self::valid_fingerprint( $request['sequence_fingerprint'] ?? null ) || ! is_array( $request['entries'] ?? null ) || count( $request['entries'] ) < 1 || count( $request['entries'] ) > self::MAX_BATCH || ! self::valid_positive_input( $request['actor_id'] ?? null ) ) {
			return self::failure( 'invalid_request' );
		}
		return $this->mutate_with_authority(
			$request,
			'append',
			function ( array $row, array $session, array $source, array $tables, string $timestamp ) use ( $request ): array {
				$validated = self::validate_entries( $request['entries'], $row['spool_uuid'] );
				if ( null === $validated ) {
					return array( 'failure' => self::failure( 'invalid_request' ) );
				}
				$next_sequence = self::sequence_after( $request['sequence_fingerprint'], $validated );
				if ( null === $next_sequence ) {
					return array( 'failure' => self::failure( 'unavailable', 'unavailable' ) );
				}
				$expected_next_count = self::safe_add( $request['persisted_entry_count'], count( $validated['entries'] ) );
				$expected_next_bytes = self::safe_add( $request['persisted_byte_count'], $validated['bytes'] );
				if ( null === $expected_next_count || null === $expected_next_bytes ) {
					return array( 'failure' => self::failure( 'quota_exceeded' ) );
				}
				$replay = false;
				if ( $row['revision'] === $request['revision'] + 1 && 'ingesting' === $row['lifecycle_state'] && self::append_replay( $row, $request, $next_sequence, $expected_next_count, $expected_next_bytes ) ) {
					$replayed_entries = $this->entries_after( $tables, $row['id'], $request['persisted_entry_count'], count( $validated['entries'] ), $row['spool_uuid'] );
					$replay           = is_array( $replayed_entries ) && $replayed_entries === $validated['entries'];
				}
				if ( $replay ) {
					return array(
						'replay'         => true,
						'row'            => $row,
						'append_entries' => $validated['entries'],
					);
				}
				if ( 'ingesting' !== $row['lifecycle_state'] || $row['revision'] !== $request['revision'] || $row['manifest_fingerprint'] !== $request['manifest_fingerprint'] || $row['persisted_entry_count'] !== $request['persisted_entry_count'] || $row['persisted_byte_count'] !== $request['persisted_byte_count'] || $row['producer_state_fingerprint'] !== $request['sequence_fingerprint'] ) {
					return array( 'failure' => self::failure( 'conflict', 'conflict' ) );
				}
				if ( $expected_next_count > $row['expected_entry_count'] || $expected_next_bytes > $row['expected_byte_count'] || $expected_next_count > $row['entry_quota'] || $expected_next_bytes > $row['byte_quota'] ) {
					return array( 'failure' => self::failure( 'quota_exceeded' ) );
				}
				$previous = $row['persisted_entry_count'] > 0 ? $this->entry_at( $tables, $row['id'], $row['persisted_entry_count'], $row['spool_uuid'] ) : null;
				if ( $row['persisted_entry_count'] > 0 && null === $previous ) {
					return array( 'failure' => self::failure( 'unavailable', 'unavailable' ) );
				}
				if ( null !== $previous && strcmp( $previous['entry_name'], $validated['entries'][0]['entry_name'] ) >= 0 ) {
					return array( 'failure' => self::failure( 'conflict', 'conflict' ) );
				}
				$ordinal = $row['persisted_entry_count'] + 1;
				foreach ( $validated['entries'] as $entry ) {
					if ( $entry['ordinal'] !== $ordinal ) {
						return array( 'failure' => self::failure( 'conflict', 'conflict' ) );
					}
					$ordinal++;
				}
				foreach ( $validated['entries'] as $entry ) {
					if ( ! $this->write( "INSERT INTO {$tables['entries']} (spool_id, ordinal, entry_name, entry_fingerprint, created_at) VALUES (%d, %d, %s, %s, %s)", array( $row['id'], $entry['ordinal'], $entry['entry_name'], $entry['entry_fingerprint'], $timestamp ) ) ) {
						return array( 'failure' => self::failure( 'unavailable', 'unavailable' ) );
					}
				}
				$readback = $this->entries_in_range( $tables, $row['id'], $validated['entries'][0]['ordinal'], $validated['entries'][ count( $validated['entries'] ) - 1 ]['ordinal'], $row['spool_uuid'] );
				if ( null === $readback || $readback !== $validated['entries'] ) {
					return array( 'failure' => self::failure( 'unavailable', 'unavailable' ) );
				}
				$next = $row;
				$next['revision']++;
				$next['persisted_entry_count']      = $expected_next_count;
				$next['persisted_byte_count']       = $expected_next_bytes;
				$next['producer_state_fingerprint'] = $next_sequence;
				$next['updated_by']                 = $request['actor_id'];
				$next['updated_at']                 = $timestamp;
				if ( ! $this->update_append( $tables, $row, $next ) ) {
					return array( 'failure' => self::failure( 'conflict', 'conflict' ) );
				}
				return array(
					'next'           => $next,
					'append_entries' => $validated['entries'],
				);
			}
		);
	}

	/**
	 * Mark a complete, matching spool ready under its authority.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by the owning operation.
	 * @return array<string,mixed>
	 */
	public function mark_ready( array $request ): array {
		if ( array_keys( $request ) !== array( 'schema_version', 'spool_ref', 'revision', 'manifest_fingerprint', 'final_sequence_fingerprint', 'actor_id' ) || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! self::valid_spool_ref( $request['spool_ref'] ?? null ) || ! self::valid_positive_input( $request['revision'] ?? null ) || ! self::valid_fingerprint( $request['manifest_fingerprint'] ?? null ) || ! self::valid_fingerprint( $request['final_sequence_fingerprint'] ?? null ) || ! self::valid_positive_input( $request['actor_id'] ?? null ) ) {
			return self::failure( 'invalid_request' );
		}
		return $this->mutate_with_authority(
			$request,
			'ready',
			function ( array $row, array $session, array $source, array $tables, string $timestamp ) use ( $request ): array {
				if ( $row['revision'] === $request['revision'] + 1 && 'ready' === $row['lifecycle_state'] && $row['manifest_fingerprint'] === $request['manifest_fingerprint'] && $row['producer_state_fingerprint'] === $request['final_sequence_fingerprint'] && $row['updated_by'] === $request['actor_id'] ) {
					return array(
						'replay' => true,
						'row'    => $row,
					);
				}
				if ( 'ingesting' !== $row['lifecycle_state'] || $row['revision'] !== $request['revision'] || $row['manifest_fingerprint'] !== $request['manifest_fingerprint'] || $row['producer_state_fingerprint'] !== $request['final_sequence_fingerprint'] || $row['persisted_entry_count'] !== $row['expected_entry_count'] || $row['persisted_byte_count'] !== $row['expected_byte_count'] ) {
					return array( 'failure' => self::failure( 'conflict', 'conflict' ) );
				}
				$last = $row['persisted_entry_count'] > 0 ? $this->entry_at( $tables, $row['id'], $row['persisted_entry_count'], $row['spool_uuid'] ) : null;
				if ( $row['persisted_entry_count'] > 0 && null === $last ) {
					return array( 'failure' => self::failure( 'unavailable', 'unavailable' ) );
				}
				$base     = self::manifest_base( $row, $row['expected_entry_count'], $row['expected_byte_count'] );
				$manifest = self::manifest_fingerprint( $base, $request['final_sequence_fingerprint'] );
				if ( null === $manifest || ! hash_equals( $manifest, $request['manifest_fingerprint'] ) ) {
					return array( 'failure' => self::failure( 'conflict', 'conflict' ) );
				}
				$next                    = $row;
				$next['lifecycle_state'] = 'ready';
				$next['revision']++;
				$next['ready_at']   = $timestamp;
				$next['updated_by'] = $request['actor_id'];
				$next['updated_at'] = $timestamp;
				if ( ! $this->update_ready( $tables, $row, $next ) ) {
					return array( 'failure' => self::failure( 'conflict', 'conflict' ) );
				}
				return array( 'next' => $next );
			}
		);
	}

	/**
	 * Load a bounded consecutive page from the exact ready spool.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by the owning operation.
	 * @return array<string,mixed>
	 */
	public function load_page( array $request ): array {
		if ( array_keys( $request ) !== array( 'schema_version', 'spool_ref', 'revision', 'manifest_fingerprint', 'after_ordinal', 'limit' ) || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! self::valid_spool_ref( $request['spool_ref'] ?? null ) || ! self::valid_positive_input( $request['revision'] ?? null ) || ! self::valid_fingerprint( $request['manifest_fingerprint'] ?? null ) || ! self::valid_count_input( $request['after_ordinal'] ?? null ) || ! is_int( $request['limit'] ?? null ) || $request['limit'] < 1 || $request['limit'] > self::MAX_BATCH ) {
			return self::failure( 'invalid_request' );
		}
		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready || null === $tables || ! $this->begin_transaction() ) {
			return $ready ?? self::failure( 'unavailable', 'unavailable' );
		}
		try {
			$locked = $this->lock_authority_and_spool( $tables, substr( $request['spool_ref'], 9 ), true );
			if ( null === $locked ) {
				return $this->abort( 'not_found' );
			}
			if ( isset( $locked['failure'] ) ) {
				return $this->abort( (string) ( $locked['failure']['reason_code'] ?? 'transient_failure' ), (string) ( $locked['failure']['state'] ?? 'failed' ) );
			}
			$row = $locked['spool'];
			if ( 'ready' !== $row['lifecycle_state'] || $row['revision'] !== $request['revision'] || $row['manifest_fingerprint'] !== $request['manifest_fingerprint'] || $request['after_ordinal'] > $row['expected_entry_count'] ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			$entries = $this->entries_after( $tables, $row['id'], $request['after_ordinal'], min( $request['limit'], $row['expected_entry_count'] - $request['after_ordinal'] ), $row['spool_uuid'] );
			if ( null === $entries ) {
				return $this->abort( 'unavailable', 'unavailable' );
			}
			$required = min( $request['limit'], $row['expected_entry_count'] - $request['after_ordinal'] );
			if ( count( $entries ) !== $required || ! self::consecutive_entries( $entries, $request['after_ordinal'] ) ) {
				return $this->abort( 'unavailable', 'unavailable' );
			}
			$page = self::page( $request['after_ordinal'], $entries, $row['expected_entry_count'] );
			$this->commit();
			if ( $this->rollback_unconfirmed ) {
				return self::failure( 'rollback_unconfirmed', 'unavailable' );
			}
			return self::success_with_page( self::descriptor( $row ), $page );
		} catch ( Throwable $exception ) {
			return $this->abort( 'unavailable', 'unavailable' );
		}
	}

	/**
	 * Describe the next bounded cleanup batch without deleting it.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by the owning operation.
	 * @return array<string,mixed>
	 */
	public function prepare_cleanup( array $request ): array {
		if ( array_keys( $request ) !== array( 'schema_version', 'spool_ref', 'revision', 'limit' ) || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! self::valid_spool_ref( $request['spool_ref'] ?? null ) || ! self::valid_positive_input( $request['revision'] ?? null ) || ! is_int( $request['limit'] ?? null ) || $request['limit'] < 1 || $request['limit'] > self::MAX_BATCH ) {
			return self::failure( 'invalid_request' );
		}
		$ready  = $this->schema_ready();
		$tables = $this->tables();
		if ( null !== $ready || null === $tables || ! $this->begin_transaction() ) {
			return $ready ?? self::failure( 'unavailable', 'unavailable' );
		}
		try {
			$row = $this->spool_by_uuid( $tables, substr( $request['spool_ref'], 9 ), true );
			if ( false === $row ) {
				return $this->abort( 'unavailable', 'unavailable' );
			}
			if ( ! is_array( $row ) ) {
				return $this->abort( 'not_found' );
			}
			if ( 'purging' !== $row['lifecycle_state'] || $row['revision'] !== $request['revision'] ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			$entries = $this->entries_after( $tables, $row['id'], 0, $request['limit'], $row['spool_uuid'] );
			if ( null === $entries || ! self::contiguous_entries( $entries ) || ( count( $entries ) < $request['limit'] && count( $entries ) !== $row['persisted_entry_count'] ) ) {
				return $this->abort( 'unavailable', 'unavailable' );
			}
			$plan = self::cleanup_plan( $row, $request['revision'], $entries );
			if ( count( $entries ) < $request['limit'] && $plan['byte_count'] !== $row['persisted_byte_count'] ) {
				return $this->abort( 'unavailable', 'unavailable' );
			}
			$this->commit();
			if ( $this->rollback_unconfirmed ) {
				return self::failure( 'rollback_unconfirmed', 'unavailable' );
			}
			return self::success_with_page( self::descriptor( $row ), $plan );
		} catch ( Throwable $exception ) {
			return $this->abort( 'unavailable', 'unavailable' );
		}
	}

	/**
	 * Terminalize the selected spool while retaining ready-cursor pinning.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by the owning operation.
	 * @return array<string,mixed>
	 */
	public function terminalize( array $request ): array {
		if ( array_keys( $request ) !== array( 'schema_version', 'spool_ref', 'revision', 'actor_id' ) || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! self::valid_spool_ref( $request['spool_ref'] ?? null ) || ! self::valid_positive_input( $request['revision'] ?? null ) || ! self::valid_positive_input( $request['actor_id'] ?? null ) ) {
			return self::failure( 'invalid_request' );
		}
		return $this->mutate_terminalize(
			$request,
			function ( array $row, array $session, array $tables, string $timestamp ) use ( $request ): array {
				if ( $row['revision'] === $request['revision'] + 1 && 'purging' === $row['lifecycle_state'] && $row['updated_by'] === $request['actor_id'] && null !== $row['terminal_at'] ) {
					return array(
						'replay' => true,
						'row'    => $row,
					);
				}
				if ( ! in_array( $row['lifecycle_state'], array( 'building', 'ingesting', 'ready' ), true ) || $row['revision'] !== $request['revision'] ) {
					return array( 'failure' => self::failure( 'conflict', 'conflict' ) );
				}
				if ( 'ready' === $row['lifecycle_state'] && in_array( $session['lifecycle_state'], array( 'prepared', 'active' ), true ) ) {
					$cursor = $this->session_cursor_by_id( $tables, $session['id'] );
					if ( null === $cursor ) {
						return array( 'failure' => self::failure( 'unavailable', 'unavailable' ) );
					}
					if ( false === $cursor ) {
						return array( 'failure' => self::failure( 'unavailable', 'unavailable' ) );
					}
					if ( 3 === $cursor['traversal_contract_version'] ) {
						$allows = self::cursor_allows_ready_terminalization( $cursor['cursor'], $row['spool_uuid'] );
						if ( null === $allows ) {
							return array( 'failure' => self::failure( 'unavailable', 'unavailable' ) );
						}
						if ( ! $allows ) {
							return array( 'failure' => self::failure( 'conflict', 'conflict' ) );
						}
					}
				}
				$next                    = $row;
				$next['lifecycle_state'] = 'purging';
				$next['revision']++;
				$next['terminal_at'] = $timestamp;
				$next['updated_by']  = $request['actor_id'];
				$next['updated_at']  = $timestamp;
				return $this->update_terminal( $tables, $row, $next ) ? array( 'next' => $next ) : array( 'failure' => self::failure( 'conflict', 'conflict' ) );
			}
		);
	}

	/**
	 * Apply the exact selected cleanup plan to a terminal spool.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by the owning operation.
	 * @return array<string,mixed>
	 */
	public function cleanup( array $request ): array {
		if ( array_keys( $request ) !== array( 'schema_version', 'spool_ref', 'revision', 'cleanup_plan', 'actor_id' ) || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! self::valid_spool_ref( $request['spool_ref'] ?? null ) || ! self::valid_positive_input( $request['revision'] ?? null ) || ! self::valid_positive_input( $request['actor_id'] ?? null ) || null === self::validate_cleanup_plan( $request['cleanup_plan'] ) ) {
			return self::failure( 'invalid_request' );
		}
		$plan = self::validate_cleanup_plan( $request['cleanup_plan'] );
		return $this->mutate_spool_only(
			$request,
			'cleanup',
			function ( array $row, array $tables, string $timestamp ) use ( $request, $plan ): array {
				if ( $row['revision'] === $request['revision'] + 1 && $this->cleanup_replay( $tables, $row, $request['revision'], $plan, $request['actor_id'] ) ) {
					return array(
						'replay' => true,
						'row'    => $row,
					);
				}
				if ( 'purging' !== $row['lifecycle_state'] || $row['revision'] !== $request['revision'] ) {
					return array( 'failure' => self::failure( 'conflict', 'conflict' ) );
				}
				if ( $plan['entry_count'] > self::MAX_BATCH || $plan['entry_count'] > $row['persisted_entry_count'] || $plan['byte_count'] > $row['persisted_byte_count'] ) {
					return array( 'failure' => self::failure( 'conflict', 'conflict' ) );
				}
				$entries = $this->entries_after( $tables, $row['id'], 0, self::MAX_BATCH, $row['spool_uuid'] );
				if ( null === $entries || ! self::contiguous_entries( $entries ) || ( count( $entries ) < self::MAX_BATCH && count( $entries ) !== $row['persisted_entry_count'] ) ) {
					return array( 'failure' => self::failure( 'unavailable', 'unavailable' ) );
				}
				if ( 0 === $plan['entry_count'] && 0 !== $row['persisted_entry_count'] ) {
					return array( 'failure' => self::failure( 'conflict', 'conflict' ) );
				}
				$actual = self::cleanup_plan( $row, $request['revision'], array_slice( $entries, 0, $plan['entry_count'] ) );
				if ( $actual !== $plan ) {
					return array( 'failure' => self::failure( 'conflict', 'conflict' ) );
				}
				if ( $plan['entry_count'] === $row['persisted_entry_count'] && $plan['byte_count'] !== $row['persisted_byte_count'] ) {
					return array( 'failure' => self::failure( 'conflict', 'conflict' ) );
				}
				if ( $plan['entry_count'] > 0 ) {
					if ( $this->delete_range( $tables, $row['id'], $plan['first_ordinal'], $plan['last_ordinal'] ) !== $plan['entry_count'] ) {
						return array( 'failure' => self::failure( 'unavailable', 'unavailable' ) );
					}
				}
				$next                          = $row;
				$next['persisted_entry_count'] = $row['persisted_entry_count'] - $plan['entry_count'];
				$next['persisted_byte_count']  = $row['persisted_byte_count'] - $plan['byte_count'];
				$next['revision']++;
				$next['updated_by']                 = $request['actor_id'];
				$next['updated_at']                 = $timestamp;
				$next['producer_state_fingerprint'] = $plan['batch_fingerprint'];
				if ( 0 === $next['persisted_entry_count'] ) {
					$next['persisted_byte_count'] = 0;
					$next['lifecycle_state']      = 'purged';
				}
				if ( ! $this->update_cleanup( $tables, $row, $next ) ) {
					return array( 'failure' => self::failure( 'conflict', 'conflict' ) );
				}
				return array( 'next' => $next );
			}
		);
	}

	/**
	 * Run the supplied callback after current session/source/spool admission.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by the owning operation.
	 * @param string                 $operation Selected mutation operation.
	 * @param callable               $callback Callback with a raw result interpreted inside this operation.
	 * @return array<array-key,mixed>
	 */
	private function mutate_with_authority( array $request, string $operation, callable $callback ): array {
		$ready     = $this->schema_ready();
		$tables    = $this->tables();
		$timestamp = $this->now();
		if ( null !== $ready || null === $tables || null === $timestamp || ! $this->begin_transaction() ) {
			return $ready ?? self::failure( 'unavailable', 'unavailable' );
		}
		try {
			$locked = $this->lock_authority_and_spool( $tables, substr( $request['spool_ref'], 9 ), true );
			if ( null === $locked ) {
				return $this->abort( 'not_found' );
			}
			if ( isset( $locked['failure'] ) ) {
				return $this->abort( (string) ( $locked['failure']['reason_code'] ?? 'transient_failure' ), (string) ( $locked['failure']['state'] ?? 'failed' ) );
			}
			$result = $callback( $locked['spool'], $locked['session'], $locked['source'], $tables, $timestamp );
			if ( isset( $result['failure'] ) ) {
				return $this->abort( (string) ( $result['failure']['reason_code'] ?? 'transient_failure' ), (string) ( $result['failure']['state'] ?? 'failed' ) );
			}
			$row = $result['row'] ?? $result['next'];
			$this->commit();
			if ( $this->rollback_unconfirmed ) {
				return self::failure( 'rollback_unconfirmed', 'unavailable' );
			}
			$post = $this->spool_by_uuid( $tables, $row['spool_uuid'], false );
			if ( ! is_array( $post ) ) {
				return self::failure( 'unavailable', 'unavailable' );
			}
			if ( isset( $result['replay'] ) ) {
				if ( 'append' === $operation && ( ! isset( $result['append_entries'] ) || ! $this->append_readback( $tables, $post, $result['append_entries'] ) ) ) {
					return self::failure( 'unavailable', 'unavailable' );
				}
				return self::descriptor( $post ) === self::descriptor( $row ) ? self::success( self::descriptor( $post ) ) : self::failure( 'unavailable', 'unavailable' );
			}
			if ( ! self::post_mutation_matches( $post, $row ) ) {
				return self::failure( 'unavailable', 'unavailable' );
			}
			if ( 'append' === $operation && ( ! isset( $result['append_entries'] ) || ! $this->append_readback( $tables, $post, $result['append_entries'] ) ) ) {
				return self::failure( 'unavailable', 'unavailable' );
			}
			return self::success( self::descriptor( $post ) );
		} catch ( Throwable $exception ) {
			return $this->abort( 'unavailable', 'unavailable' );
		}
	}

	/**
	 * Run the supplied callback against the retained spool only.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by the owning operation.
	 * @param string                 $operation Selected mutation operation.
	 * @param callable               $callback Callback with a raw result interpreted inside this operation.
	 * @return array<array-key,mixed>
	 */
	private function mutate_spool_only( array $request, string $operation, callable $callback ): array {
		$ready     = $this->schema_ready();
		$tables    = $this->tables();
		$timestamp = $this->now();
		if ( null !== $ready || null === $tables || null === $timestamp || ! $this->begin_transaction() ) {
			return $ready ?? self::failure( 'unavailable', 'unavailable' );
		}
		try {
			$row = $this->spool_by_uuid( $tables, substr( $request['spool_ref'], 9 ), true );
			if ( false === $row ) {
				return $this->abort( 'unavailable', 'unavailable' );
			}
			if ( ! is_array( $row ) ) {
				return $this->abort( 'not_found' );
			}
			$result = $callback( $row, $tables, $timestamp );
			if ( isset( $result['failure'] ) ) {
				return $this->abort( (string) ( $result['failure']['reason_code'] ?? 'transient_failure' ), (string) ( $result['failure']['state'] ?? 'failed' ) );
			}
			$expected = $result['row'] ?? $result['next'];
			$this->commit();
			if ( $this->rollback_unconfirmed ) {
				return self::failure( 'rollback_unconfirmed', 'unavailable' );
			}
			$post = $this->spool_by_uuid( $tables, $row['spool_uuid'], false );
			if ( ! is_array( $post ) ) {
				return self::failure( 'unavailable', 'unavailable' );
			}
			$exact = isset( $result['replay'] )
				? self::descriptor( $post ) === self::descriptor( $expected )
				: self::post_mutation_matches( $post, $expected );
			if ( ! $exact ) {
				return self::failure( 'unavailable', 'unavailable' );
			}
			if ( 'cleanup' === $operation && ! $this->cleanup_replay( $tables, $post, $request['revision'], $request['cleanup_plan'], $request['actor_id'] ) ) {
				return self::failure( 'unavailable', 'unavailable' );
			}
			return self::success( self::descriptor( $post ) );
		} catch ( Throwable $exception ) {
			return $this->abort( 'unavailable', 'unavailable' );
		}
	}

	/**
	 * Terminalization has a distinct lock order: resolve the spool relation,
	 * lock its owning scan session, then lock a ready spool row. Scan-page writes
	 * use the same session-first order, avoiding a session/spool inversion.
	 * Non-ready rows retain the original spool-only path so incomplete cleanup
	 * remains possible after source/session drift. A non-ready observation may
	 * race only to another non-ready revision or to ready; the latter is rejected
	 * after the spool lock and must retry through the pinned ready path.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by the owning operation.
	 * @param callable               $callback Callback with a raw result interpreted inside this operation.
	 * @return array<array-key,mixed>
	 */
	private function mutate_terminalize( array $request, callable $callback ): array {
		$ready     = $this->schema_ready();
		$tables    = $this->tables();
		$timestamp = $this->now();
		if ( null !== $ready || null === $tables || null === $timestamp || ! $this->begin_transaction() ) {
			return $ready ?? self::failure( 'unavailable', 'unavailable' );
		}
		try {
			$uuid    = substr( $request['spool_ref'], 9 );
			$initial = $this->spool_by_uuid( $tables, $uuid, false );
			if ( false === $initial ) {
				return $this->abort( 'unavailable', 'unavailable' );
			}
			if ( ! is_array( $initial ) ) {
				return $this->abort( 'not_found' );
			}
			if ( 'ready' !== $initial['lifecycle_state'] ) {
				if ( ! $this->rollback() ) {
					return self::failure( 'rollback_unconfirmed', 'unavailable' );
				}
				return $this->mutate_spool_only(
					$request,
					'terminalize',
					static function ( array $row, array $tables, string $timestamp ) use ( $callback ): array {
						if ( 'ready' === $row['lifecycle_state'] ) {
							return array( 'failure' => self::failure( 'conflict', 'conflict' ) );
						}
						return $callback( $row, array(), $tables, $timestamp );
					}
				);
			}
			$session = $this->session_by_id( $tables, $initial['scan_id'], true );
			if ( false === $session || null === $session ) {
				return $this->abort( 'unavailable', 'unavailable' );
			}
			$row = $this->spool_by_uuid( $tables, $uuid, true );
			if ( false === $row ) {
				return $this->abort( 'unavailable', 'unavailable' );
			}
			if ( ! is_array( $row ) ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			if ( $row['scan_id'] !== $session['id'] ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			$result = $callback( $row, $session, $tables, $timestamp );
			if ( isset( $result['failure'] ) ) {
				return $this->abort( (string) ( $result['failure']['reason_code'] ?? 'transient_failure' ), (string) ( $result['failure']['state'] ?? 'failed' ) );
			}
			$expected = $result['row'] ?? $result['next'];
			$this->commit();
			if ( $this->rollback_unconfirmed ) {
				return self::failure( 'rollback_unconfirmed', 'unavailable' );
			}
			$post = $this->spool_by_uuid( $tables, $row['spool_uuid'], false );
			if ( ! is_array( $post ) ) {
				return self::failure( 'unavailable', 'unavailable' );
			}
			$exact = isset( $result['replay'] )
				? self::descriptor( $post ) === self::descriptor( $expected )
				: self::post_mutation_matches( $post, $expected );
			return $exact ? self::success( self::descriptor( $post ) ) : self::failure( 'unavailable', 'unavailable' );
		} catch ( Throwable $exception ) {
			return $this->abort( 'unavailable', 'unavailable' );
		}
	}

	/**
	 * Write the selected manifest fields against the retained spool preimage.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $old Retained spool preimage.
	 * @param array<array-key,mixed> $next Expected next spool fields.
	 */
	private function update_manifest( array $tables, array $old, array $next ): bool {
		return $this->write( "UPDATE {$tables['spools']} SET lifecycle_state = %s, revision = %d, expected_entry_count = %d, expected_byte_count = %d, manifest_fingerprint = %s, producer_state_fingerprint = %s, updated_by = %d, updated_at = %s WHERE id = %d AND revision = %d AND lifecycle_state = 'building'", array( $next['lifecycle_state'], $next['revision'], $next['expected_entry_count'], $next['expected_byte_count'], $next['manifest_fingerprint'], $next['producer_state_fingerprint'], $next['updated_by'], $next['updated_at'], $old['id'], $old['revision'] ) );
	}
	/**
	 * Write the selected append fields against the retained spool preimage.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $old Retained spool preimage.
	 * @param array<array-key,mixed> $next Expected next spool fields.
	 */
	private function update_append( array $tables, array $old, array $next ): bool {
		return $this->write( "UPDATE {$tables['spools']} SET revision = %d, producer_state_fingerprint = %s, persisted_entry_count = %d, persisted_byte_count = %d, updated_by = %d, updated_at = %s WHERE id = %d AND revision = %d AND lifecycle_state = 'ingesting' AND persisted_entry_count = %d AND persisted_byte_count = %d AND producer_state_fingerprint = %s", array( $next['revision'], $next['producer_state_fingerprint'], $next['persisted_entry_count'], $next['persisted_byte_count'], $next['updated_by'], $next['updated_at'], $old['id'], $old['revision'], $old['persisted_entry_count'], $old['persisted_byte_count'], $old['producer_state_fingerprint'] ) );
	}
	/**
	 * Write the selected ready fields against the retained spool preimage.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $old Retained spool preimage.
	 * @param array<array-key,mixed> $next Expected next spool fields.
	 */
	private function update_ready( array $tables, array $old, array $next ): bool {
		return $this->write( "UPDATE {$tables['spools']} SET lifecycle_state = 'ready', revision = %d, ready_at = %s, updated_by = %d, updated_at = %s WHERE id = %d AND revision = %d AND lifecycle_state = 'ingesting'", array( $next['revision'], $next['ready_at'], $next['updated_by'], $next['updated_at'], $old['id'], $old['revision'] ) );
	}
	/**
	 * Write the selected terminal fields against the retained spool preimage.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $old Retained spool preimage.
	 * @param array<array-key,mixed> $next Expected next spool fields.
	 */
	private function update_terminal( array $tables, array $old, array $next ): bool {
		return $this->write( "UPDATE {$tables['spools']} SET lifecycle_state = 'purging', revision = %d, terminal_at = %s, updated_by = %d, updated_at = %s WHERE id = %d AND revision = %d AND lifecycle_state IN ('building','ingesting','ready')", array( $next['revision'], $next['terminal_at'], $next['updated_by'], $next['updated_at'], $old['id'], $old['revision'] ) );
	}
	/**
	 * Write the selected cleanup fields against the retained spool preimage.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $old Retained spool preimage.
	 * @param array<array-key,mixed> $next Expected next spool fields.
	 */
	private function update_cleanup( array $tables, array $old, array $next ): bool {
		return $this->write( "UPDATE {$tables['spools']} SET lifecycle_state = %s, revision = %d, producer_state_fingerprint = %s, persisted_entry_count = %d, persisted_byte_count = %d, updated_by = %d, updated_at = %s WHERE id = %d AND revision = %d AND lifecycle_state = 'purging' AND persisted_entry_count = %d AND persisted_byte_count = %d", array( $next['lifecycle_state'], $next['revision'], $next['producer_state_fingerprint'], $next['persisted_entry_count'], $next['persisted_byte_count'], $next['updated_by'], $next['updated_at'], $old['id'], $old['revision'], $old['persisted_entry_count'], $old['persisted_byte_count'] ) );
	}
	/**
	 * Delete the selected entry range and interpret the raw database result.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $spool_id Spool id.
	 * @param int                  $first First.
	 * @param int                  $last Last.
	 */
	private function delete_range( array $tables, int $spool_id, int $first, int $last ): int {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifier comes only from the validated source-boundary descriptor; values remain bound.
			$query = $this->wpdb->prepare( "DELETE FROM {$tables['entries']} WHERE spool_id = %d AND ordinal >= %d AND ordinal <= %d", array( $spool_id, $first, $last ) );
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above with validated table and bound values.
			$result = $this->wpdb->query( $query );
		} catch ( Throwable $exception ) {
			return -1;
		}
		return $this->has_error() || false === $result ? -1 : (int) $result;
	}

	/**
	 * Retain the session, source and exact spool or return a finite refusal.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param string               $uuid Uuid.
	 * @param bool                 $for_update Whether the read retains current rows.
	 * @return array{failure:RawRecord}|array{session:RawRecord,source:RawRecord,spool:RawRecord}|null
	 */
	private function lock_authority_and_spool( array $tables, string $uuid, bool $for_update ): ?array {
		$initial = $this->spool_by_uuid( $tables, $uuid, false );
		if ( false === $initial ) {
			return array( 'failure' => self::failure( 'unavailable', 'unavailable' ) );
		}
		if ( null === $initial ) {
			return null;
		}
		$session = $this->session_by_id( $tables, $initial['scan_id'], true );
		if ( false === $session ) {
			return array( 'failure' => self::failure( 'unavailable', 'unavailable' ) );
		}
		if ( null === $session || ! in_array( $session['lifecycle_state'], array( 'prepared', 'active' ), true ) ) {
			return array( 'failure' => self::failure( 'conflict', 'conflict' ) );
		}
		$source = $this->source_for_session( $tables, $session, true );
		if ( false === $source ) {
			return array( 'failure' => self::failure( 'unavailable', 'unavailable' ) );
		}
		if ( null === $source ) {
			return array( 'failure' => self::failure( 'conflict', 'conflict' ) );
		}
		$spool = $this->spool_by_uuid( $tables, $uuid, $for_update );
		if ( false === $spool ) {
			return array( 'failure' => self::failure( 'unavailable', 'unavailable' ) );
		}
		return is_array( $spool ) && $spool['scan_id'] === $session['id'] ? array(
			'session' => $session,
			'source'  => $source,
			'spool'   => $spool,
		) : array( 'failure' => self::failure( 'conflict', 'conflict' ) );
	}

	/**
	 * Read an admitted session for the selected scan reference.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param string               $scan_ref Scan ref.
	 * @param bool                 $for_update Whether the read retains current rows.
	 * @return array{id:int,scan_ref:string,source_id:int,source_configuration_generation:int,lifecycle_state:'prepared'|'active'|'completed'}|null|false
	 */
	private function session_by_ref( array $tables, string $scan_ref, bool $for_update ) {
		return $this->session_row( $tables, 'scan_ref = %s', array( $scan_ref ), $for_update );
	}
	/**
	 * Read an admitted session for the selected identity.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $id Id.
	 * @param bool                 $for_update Whether the read retains current rows.
	 * @return array{id:int,scan_ref:string,source_id:int,source_configuration_generation:int,lifecycle_state:'prepared'|'active'|'completed'}|null|false
	 */
	private function session_by_id( array $tables, int $id, bool $for_update ) {
		return $this->session_row( $tables, 'id = %d', array( $id ), $for_update );
	}
	/**
	 * Admit raw session cells and construct the retained session record.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param string                 $where Where.
	 * @param array<array-key,mixed> $args Raw bound SQL argument cells.
	 * @param bool                   $for_update Whether the read retains current rows.
	 * @return array{id:int,scan_ref:string,source_id:int,source_configuration_generation:int,lifecycle_state:'prepared'|'active'|'completed'}|null|false
	 */
	private function session_row( array $tables, string $where, array $args, bool $for_update ) {
		$row = $this->row( "SELECT id, scan_ref, source_id, source_configuration_generation, lifecycle_state FROM {$tables['sessions']} WHERE {$where} LIMIT 1" . ( $for_update ? ' FOR UPDATE' : '' ), $args );
		if ( false === $row || null === $row ) {
			return $row;
		}
		if ( array_keys( $row ) !== array( 'id', 'scan_ref', 'source_id', 'source_configuration_generation', 'lifecycle_state' ) || null === self::positive_db_int( $row['id'] ) || ! self::valid_scan_ref( $row['scan_ref'] ) || null === self::positive_db_int( $row['source_id'] ) || null === self::positive_db_int( $row['source_configuration_generation'] ) || ! in_array( $row['lifecycle_state'], array( 'prepared', 'active', 'completed' ), true ) ) {
			return false;
		}
		return array(
			'id'                              => (int) $row['id'],
			'scan_ref'                        => $row['scan_ref'],
			'source_id'                       => (int) $row['source_id'],
			'source_configuration_generation' => (int) $row['source_configuration_generation'],
			'lifecycle_state'                 => $row['lifecycle_state'],
		);
	}

	/**
	 * Load and canonically verify the protected cursor after session locking.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $id Id.
	 * @return array{lifecycle_state:string,traversal_contract_version:int,cursor:RawRecord|null}|false|null
	 */
	private function session_cursor_by_id( array $tables, int $id ) {
		$row = $this->row( "SELECT id, traversal_contract_version, lifecycle_state, cursor_state, cursor_fingerprint FROM {$tables['sessions']} WHERE id = %d LIMIT 1", array( $id ) );
		if ( false === $row || null === $row ) {
			return null;
		}
		$keys = array( 'id', 'traversal_contract_version', 'lifecycle_state', 'cursor_state', 'cursor_fingerprint' );
		if ( array_keys( $row ) !== $keys ) {
			return false;
		}
		$traversal_version = self::positive_db_int( $row['traversal_contract_version'] );
		if ( self::positive_db_int( $row['id'] ) !== $id || ! in_array( $row['lifecycle_state'], array( 'prepared', 'active', 'completed' ), true ) || null === $traversal_version || ! in_array( $traversal_version, array( 1, 2, 3 ), true ) || ! is_string( $row['cursor_state'] ) || ! self::valid_fingerprint( $row['cursor_fingerprint'] ) ) {
			return false;
		}
		$cursor = self::canonical_v3_cursor( $row['cursor_state'], $row['cursor_fingerprint'] );
		return 3 === $traversal_version && null === $cursor ? false : array(
			'lifecycle_state'            => $row['lifecycle_state'],
			'traversal_contract_version' => $traversal_version,
			'cursor'                     => $cursor,
		);
	}
	/**
	 * Admit the current source identity and generation for a session.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $session Admitted session fields.
	 * @param bool                   $for_update Whether the read retains current rows.
	 * @return array{id:int,source_uuid:string,configuration_generation:int}|null|false
	 */
	private function source_for_session( array $tables, array $session, bool $for_update ) {
		$row = $this->row( "SELECT id, source_uuid, configuration_generation, enabled FROM {$tables['sources']} WHERE id = %d AND configuration_generation = %d AND enabled = 1 LIMIT 1" . ( $for_update ? ' FOR UPDATE' : '' ), array( $session['source_id'], $session['source_configuration_generation'] ) );
		if ( false === $row || null === $row ) {
			return $row;
		}
		return array_keys( $row ) === array( 'id', 'source_uuid', 'configuration_generation', 'enabled' ) && self::positive_db_int( $row['id'] ) === $session['source_id'] && self::valid_uuid( $row['source_uuid'] ) && self::positive_db_int( $row['configuration_generation'] ) === $session['source_configuration_generation'] && 1 === (int) $row['enabled'] ? array(
			'id'                       => (int) $row['id'],
			'source_uuid'              => $row['source_uuid'],
			'configuration_generation' => (int) $row['configuration_generation'],
		) : false;
	}
	/**
	 * Read the normalized spool for one scan and directory fingerprint.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $scan_id Scan id.
	 * @param string               $directory Directory.
	 * @param bool                 $for_update Whether the read retains current rows.
	 * @return array<string,mixed>|null|false
	 */
	private function spool_by_scan_directory( array $tables, int $scan_id, string $directory, bool $for_update ) {
		$row = $this->spool_query( $tables, 'scan_id = %d AND directory_fingerprint = %s', array( $scan_id, $directory ), $for_update );
		return false === $row ? false : $row;
	}
	/**
	 * Read the normalized spool for its exact UUID.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param string               $uuid Uuid.
	 * @param bool                 $for_update Whether the read retains current rows.
	 * @return array<string,mixed>|null|false
	 */
	private function spool_by_uuid( array $tables, string $uuid, bool $for_update ) {
		return $this->spool_query( $tables, 'spool_uuid = %s', array( $uuid ), $for_update );
	}
	/**
	 * Read and normalize one spool using the selected fixed predicate.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param string                 $where Where.
	 * @param array<array-key,mixed> $args Raw bound SQL argument cells.
	 * @param bool                   $for_update Whether the read retains current rows.
	 * @return array<string,mixed>|null|false
	 */
	private function spool_query( array $tables, string $where, array $args, bool $for_update ) {
		$columns = 'id, spool_uuid, scan_id, directory_fingerprint, directory_identity_fingerprint, producer_kind, producer_contract_version, producer_state_fingerprint, manifest_fingerprint, lifecycle_state, revision, entry_quota, byte_quota, expected_entry_count, expected_byte_count, persisted_entry_count, persisted_byte_count, created_by, updated_by, created_at, updated_at, ready_at, terminal_at';
		$row     = $this->row( "SELECT {$columns} FROM {$tables['spools']} WHERE {$where} LIMIT 1" . ( $for_update ? ' FOR UPDATE' : '' ), $args );
		if ( false === $row ) {
			return false;
		}
		if ( null === $row ) {
			return null;
		}
		$normalized = self::normalize_spool( $row );
		return null === $normalized ? false : $normalized;
	}

	/**
	 * Read and normalize one exact spool entry.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $spool_id Spool id.
	 * @param int                  $ordinal Ordinal.
	 * @param string               $spool_uuid Spool uuid.
	 * @return array{ordinal:int,entry_name:string,entry_fingerprint:string}|null
	 */
	private function entry_at( array $tables, int $spool_id, int $ordinal, string $spool_uuid ): ?array {
		$row = $this->row( "SELECT ordinal, entry_name, entry_fingerprint FROM {$tables['entries']} WHERE spool_id = %d AND ordinal = %d LIMIT 1", array( $spool_id, $ordinal ) );
		return is_array( $row ) ? self::normalize_entry( $row, $spool_uuid ) : null;
	}
	/**
	 * Read raw members and normalize each entry after the selected ordinal.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $spool_id Spool id.
	 * @param int                  $after After.
	 * @param int                  $limit Limit.
	 * @param string               $spool_uuid Spool uuid.
	 * @return list<array{ordinal:int,entry_name:string,entry_fingerprint:string}>|null
	 */
	private function entries_after( array $tables, int $spool_id, int $after, int $limit, string $spool_uuid ): ?array {
		if ( $limit < 1 ) {
			return array();
		}
		$rows = $this->rows( "SELECT ordinal, entry_name, entry_fingerprint FROM {$tables['entries']} WHERE spool_id = %d AND ordinal > %d ORDER BY ordinal ASC LIMIT %d", array( $spool_id, $after, $limit ) );
		if ( false === $rows ) {
			return null;
		}
		$entries = array();
		foreach ( $rows as $row ) {
			$entry = self::normalize_entry( $row, $spool_uuid );
			if ( null === $entry ) {
				return null;
			}
			$entries[] = $entry;
		}
		return $entries;
	}

	/**
	 * Admit raw spool cells and normalize retained integer fields.
	 *
	 * @param mixed $row Supplied record with raw cells.
	 * @return array<string,mixed>|null
	 */
	private static function normalize_spool( $row ): ?array {
		$keys = array( 'id', 'spool_uuid', 'scan_id', 'directory_fingerprint', 'directory_identity_fingerprint', 'producer_kind', 'producer_contract_version', 'producer_state_fingerprint', 'manifest_fingerprint', 'lifecycle_state', 'revision', 'entry_quota', 'byte_quota', 'expected_entry_count', 'expected_byte_count', 'persisted_entry_count', 'persisted_byte_count', 'created_by', 'updated_by', 'created_at', 'updated_at', 'ready_at', 'terminal_at' );
		if ( ! is_array( $row ) || array_keys( $row ) !== $keys ) {
			return null;
		}
		$ints = array();
		foreach ( array( 'id', 'scan_id', 'revision', 'entry_quota', 'byte_quota', 'created_by', 'updated_by' ) as $key ) {
			$ints[ $key ] = self::positive_db_int( $row[ $key ] );
			if ( null === $ints[ $key ] ) {
				return null;
			}
		}
		foreach ( array( 'persisted_entry_count', 'persisted_byte_count' ) as $key ) {
			$ints[ $key ] = self::count_db_int( $row[ $key ] );
			if ( null === $ints[ $key ] ) {
				return null;
			}
		}
		foreach ( array( 'expected_entry_count', 'expected_byte_count' ) as $key ) {
			$ints[ $key ] = null === $row[ $key ] ? null : self::count_db_int( $row[ $key ] );
			if ( null !== $row[ $key ] && null === $ints[ $key ] ) {
				return null;
			}
		}
		if ( ! self::valid_uuid( $row['spool_uuid'] ) || ! self::valid_fingerprint( $row['directory_fingerprint'] ) || ! self::valid_fingerprint( $row['directory_identity_fingerprint'] ) || ! self::valid_producer_kind( $row['producer_kind'] ) || 1 !== self::positive_db_int( $row['producer_contract_version'] ) || ! self::valid_nullable_fingerprint( $row['producer_state_fingerprint'] ) || ! self::valid_nullable_fingerprint( $row['manifest_fingerprint'] ) || ! in_array( $row['lifecycle_state'], array( 'building', 'ingesting', 'ready', 'purging', 'purged' ), true ) || ! self::valid_timestamp( $row['created_at'] ) || ! self::valid_timestamp( $row['updated_at'] ) || ( null !== $row['ready_at'] && ! self::valid_timestamp( $row['ready_at'] ) ) || ( null !== $row['terminal_at'] && ! self::valid_timestamp( $row['terminal_at'] ) ) ) {
			return null;
		}
		if ( $ints['entry_quota'] > self::MAX_COUNT || $ints['byte_quota'] > self::MAX_COUNT || $ints['persisted_entry_count'] > $ints['entry_quota'] || $ints['persisted_byte_count'] > $ints['byte_quota'] || ( null !== $ints['expected_entry_count'] && ( $ints['persisted_entry_count'] > $ints['expected_entry_count'] || $ints['expected_entry_count'] > $ints['entry_quota'] ) ) || ( null !== $ints['expected_byte_count'] && ( $ints['persisted_byte_count'] > $ints['expected_byte_count'] || $ints['expected_byte_count'] > $ints['byte_quota'] ) ) ) {
			return null;
		}
		if ( 'building' === $row['lifecycle_state'] && ( 1 !== $ints['revision'] || null !== $ints['expected_entry_count'] || null !== $ints['expected_byte_count'] || null !== $row['manifest_fingerprint'] || null !== $row['producer_state_fingerprint'] || 0 !== $ints['persisted_entry_count'] || 0 !== $ints['persisted_byte_count'] || null !== $row['ready_at'] || null !== $row['terminal_at'] ) ) {
			return null;
		}
		if ( 'ingesting' === $row['lifecycle_state'] && ( null === $ints['expected_entry_count'] || null === $ints['expected_byte_count'] || null === $row['manifest_fingerprint'] || null === $row['producer_state_fingerprint'] || null !== $row['ready_at'] || null !== $row['terminal_at'] ) ) {
			return null;
		}
		if ( 'ready' === $row['lifecycle_state'] && ( null === $ints['expected_entry_count'] || null === $ints['expected_byte_count'] || null === $row['manifest_fingerprint'] || null === $row['producer_state_fingerprint'] || $ints['persisted_entry_count'] !== $ints['expected_entry_count'] || $ints['persisted_byte_count'] !== $ints['expected_byte_count'] || null === $row['ready_at'] || null !== $row['terminal_at'] ) ) {
			return null;
		}
		if ( in_array( $row['lifecycle_state'], array( 'purging', 'purged' ), true ) && null === $row['terminal_at'] ) {
			return null;
		}
		if ( 'purging' === $row['lifecycle_state'] && null === $ints['expected_entry_count'] && ( null !== $ints['expected_byte_count'] || null !== $row['manifest_fingerprint'] || null !== $row['producer_state_fingerprint'] || 0 !== $ints['persisted_entry_count'] || 0 !== $ints['persisted_byte_count'] || null !== $row['ready_at'] ) ) {
			return null;
		}
		if ( in_array( $row['lifecycle_state'], array( 'purging', 'purged' ), true ) && null !== $ints['expected_entry_count'] && ( null === $ints['expected_byte_count'] || null === $row['manifest_fingerprint'] || null === $row['producer_state_fingerprint'] ) ) {
			return null;
		}
		if ( 'purged' === $row['lifecycle_state'] && null === $ints['expected_entry_count'] && ( null !== $ints['expected_byte_count'] || null !== $row['manifest_fingerprint'] || ! self::valid_fingerprint( $row['producer_state_fingerprint'] ) || 0 !== $ints['persisted_entry_count'] || 0 !== $ints['persisted_byte_count'] || null !== $row['ready_at'] ) ) {
			return null;
		}
		if ( 'purged' === $row['lifecycle_state'] && ( 0 !== $ints['persisted_entry_count'] || 0 !== $ints['persisted_byte_count'] ) ) {
			return null;
		}
		return array_merge(
			array(
				'spool_uuid'                     => $row['spool_uuid'],
				'directory_fingerprint'          => $row['directory_fingerprint'],
				'directory_identity_fingerprint' => $row['directory_identity_fingerprint'],
				'producer_kind'                  => $row['producer_kind'],
				'producer_contract_version'      => 1,
				'producer_state_fingerprint'     => $row['producer_state_fingerprint'],
				'manifest_fingerprint'           => $row['manifest_fingerprint'],
				'lifecycle_state'                => $row['lifecycle_state'],
				'expected_entry_count'           => $ints['expected_entry_count'],
				'expected_byte_count'            => $ints['expected_byte_count'],
				'ready_at'                       => $row['ready_at'],
				'terminal_at'                    => $row['terminal_at'],
				'created_at'                     => $row['created_at'],
				'updated_at'                     => $row['updated_at'],
			),
			$ints
		);
	}

	/**
	 * Admit the canonical v3 cursor and project its pinning fields.
	 *
	 * @param string $payload Payload.
	 * @param string $fingerprint Fingerprint.
	 * @return array{unbound:bool,spool_ref:string|null,complete:bool}|null
	 */
	private static function canonical_v3_cursor( string $payload, string $fingerprint ): ?array {
		$verified = Free_Library_Source_Canonical_JSON::verify_payload( $payload, $fingerprint );
		if ( 'accepted' !== ( $verified['state'] ?? null ) ) {
			return null;
		}
		try {
			$cursor = json_decode( $payload, true, 32, JSON_BIGINT_AS_STRING | JSON_THROW_ON_ERROR );
		} catch ( Throwable $exception ) {
			return null;
		}
		$keys = array( 'schema_version', 'ordering', 'directory_locator', 'spool_ref', 'spool_revision', 'manifest_fingerprint', 'expected_entry_count', 'expected_byte_count', 'after_ordinal', 'complete' );
		if ( ! is_array( $cursor ) || ! self::exact_keys( $cursor, $keys ) || 3 !== ( $cursor['schema_version'] ?? null ) || 'bytewise-v1' !== ( $cursor['ordering'] ?? null ) || ( null !== $cursor['directory_locator'] && ! Free_Library_Local_Mount_Allowlist::valid_locator( $cursor['directory_locator'] ) ) || ! is_bool( $cursor['complete'] ?? null ) || ! self::valid_fingerprint( $fingerprint ) ) {
			return null;
		}
		$unbound = null === $cursor['spool_ref'] && null === $cursor['spool_revision'] && null === $cursor['manifest_fingerprint'] && null === $cursor['expected_entry_count'] && null === $cursor['expected_byte_count'];
		if ( $unbound ) {
			if ( 0 !== $cursor['after_ordinal'] || false !== $cursor['complete'] ) {
				return null;
			}
		} else {
			$entry_count   = self::count_db_int( $cursor['expected_entry_count'] );
			$byte_count    = self::count_db_int( $cursor['expected_byte_count'] );
			$after_ordinal = self::count_db_int( $cursor['after_ordinal'] );
			if ( ! self::valid_spool_ref( $cursor['spool_ref'] ) || null === self::positive_db_int( $cursor['spool_revision'] ) || ! self::valid_fingerprint( $cursor['manifest_fingerprint'] ) || null === $entry_count || null === $byte_count || ( 0 === $entry_count ? 0 !== $byte_count : $byte_count < $entry_count ) || null === $after_ordinal || $after_ordinal > $entry_count || ( $after_ordinal === $entry_count ) !== $cursor['complete'] ) {
				return null;
			}
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( $cursor );
		if ( 'accepted' !== ( $encoded['state'] ?? null ) || ! is_string( $encoded['fingerprint'] ?? null ) || ! hash_equals( $fingerprint, $encoded['fingerprint'] ) ) {
			return null;
		}
		return array(
			'unbound'   => $unbound,
			'spool_ref' => $cursor['spool_ref'],
			'complete'  => $cursor['complete'],
		);
	}

	/**
	 * A ready spool remains pinned while its active/prepared v3 session may
	 * still retry a page, including a complete cursor before explicit session
	 * completion. A different spool is independent and may be terminalized.
	 *
	 * @param array<array-key,mixed> $cursor Cursor.
	 * @param string                 $spool_uuid Spool uuid.
	 * @return bool|null Null denotes malformed/uncertain cursor state.
	 */
	private static function cursor_allows_ready_terminalization( array $cursor, string $spool_uuid ): ?bool {
		if ( true === ( $cursor['unbound'] ?? null ) ) {
			return false;
		}
		if ( ! is_string( $cursor['spool_ref'] ?? null ) || ! self::valid_spool_ref( $cursor['spool_ref'] ) || ! self::valid_uuid( $spool_uuid ) ) {
			return null;
		}
		return substr( $cursor['spool_ref'], 9 ) !== $spool_uuid;
	}

	/**
	 * Admit one raw member and construct its exact entry fields.
	 *
	 * @param mixed  $row Supplied record with raw cells.
	 * @param string $spool_uuid Spool uuid.
	 * @return array{ordinal:int,entry_name:string,entry_fingerprint:string}|null
	 */
	private static function normalize_entry( $row, string $spool_uuid ): ?array {
		if ( ! is_array( $row ) || array_keys( $row ) !== array( 'ordinal', 'entry_name', 'entry_fingerprint' ) || null === self::positive_db_int( $row['ordinal'] ) || ! is_string( $row['entry_name'] ) || ! self::valid_entry_name( $row['entry_name'] ) || ! self::valid_uuid( $spool_uuid ) || ! self::valid_fingerprint( $row['entry_fingerprint'] ) ) {
			return null;
		}
		$expected = hash( 'sha256', self::ENTRY_DOMAIN . "\0" . $spool_uuid . "\0" . strlen( $row['entry_name'] ) . "\0" . $row['entry_name'] );
		if ( ! hash_equals( $expected, $row['entry_fingerprint'] ) ) {
			return null;
		}
		return array(
			'ordinal'           => (int) $row['ordinal'],
			'entry_name'        => $row['entry_name'],
			'entry_fingerprint' => $row['entry_fingerprint'],
		);
	}

	/**
	 * Project the supplied spool cells into its redacted descriptor.
	 *
	 * @param array<array-key,mixed> $row Supplied record with raw cells.
	 * @return array<string,mixed>
	 */
	private static function descriptor( array $row ): array {
		return array(
			'spool_ref'                      => 'spool_v1_' . $row['spool_uuid'],
			'directory_fingerprint'          => $row['directory_fingerprint'],
			'directory_identity_fingerprint' => $row['directory_identity_fingerprint'],
			'producer_kind'                  => $row['producer_kind'],
			'producer_contract_version'      => $row['producer_contract_version'],
			'lifecycle_state'                => $row['lifecycle_state'],
			'revision'                       => $row['revision'],
			'entry_quota'                    => $row['entry_quota'],
			'byte_quota'                     => $row['byte_quota'],
			'expected_entry_count'           => $row['expected_entry_count'],
			'expected_byte_count'            => $row['expected_byte_count'],
			'manifest_fingerprint'           => $row['manifest_fingerprint'],
			'sequence_fingerprint'           => in_array( $row['lifecycle_state'], array( 'purging', 'purged' ), true ) ? null : $row['producer_state_fingerprint'],
			'persisted_entry_count'          => $row['persisted_entry_count'],
			'persisted_byte_count'           => $row['persisted_byte_count'],
			'created_by'                     => $row['created_by'],
			'updated_by'                     => $row['updated_by'],
			'created_at'                     => $row['created_at'],
			'updated_at'                     => $row['updated_at'],
			'ready_at'                       => $row['ready_at'],
			'terminal_at'                    => $row['terminal_at'],
		);
	}
	/**
	 * Construct a success envelope for the supplied descriptor.
	 *
	 * @param array<array-key,mixed> $descriptor Supplied redacted descriptor fields.
	 * @return array{schema_version:int,state:'ok',spool:RawRecord,page:null,reason_code:'accepted'}
	 */
	private static function success( array $descriptor ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'spool'          => $descriptor,
			'page'           => null,
			'reason_code'    => 'accepted',
		);
	}
	/**
	 * Construct a success envelope retaining the supplied page fields.
	 *
	 * @param array<array-key,mixed> $descriptor Supplied redacted descriptor fields.
	 * @param array<array-key,mixed> $page Supplied page or cleanup-plan fields.
	 * @return array{schema_version:int,state:'ok',spool:RawRecord,page:RawRecord,reason_code:'accepted'}
	 */
	private static function success_with_page( array $descriptor, array $page ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'spool'          => $descriptor,
			'page'           => $page,
			'reason_code'    => 'accepted',
		);
	}
	/**
	 * Construct the descriptor and bounded manifest-seed envelope.
	 *
	 * @param array<array-key,mixed> $descriptor Supplied redacted descriptor fields.
	 * @param string                 $initial_sequence_fingerprint Initial sequence fingerprint.
	 * @param int                    $expected_entry_count Expected entry count.
	 * @param int                    $expected_byte_count Expected byte count.
	 * @return array{schema_version:int,state:'ok',spool:RawRecord,page:null,manifest_seed:array{initial_sequence_fingerprint:string,expected_entry_count:int,expected_byte_count:int},reason_code:'accepted'}
	 */
	private static function manifest_seed_success( array $descriptor, string $initial_sequence_fingerprint, int $expected_entry_count, int $expected_byte_count ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'spool'          => $descriptor,
			'page'           => null,
			'manifest_seed'  => array(
				'initial_sequence_fingerprint' => $initial_sequence_fingerprint,
				'expected_entry_count'         => $expected_entry_count,
				'expected_byte_count'          => $expected_byte_count,
			),
			'reason_code'    => 'accepted',
		);
	}
	/**
	 * Construct a finite failure envelope without spool or page payloads.
	 *
	 * @param string|null $reason Reason.
	 * @param string      $state State.
	 * @return array{schema_version:int,state:'failed'|'unavailable'|'conflict',spool:null,page:null,reason_code:string}
	 */
	private static function failure( ?string $reason, string $state = 'failed' ): array {
		$reason = in_array( $reason, array( 'accepted', 'invalid_request', 'not_ready', 'not_found', 'conflict', 'quota_exceeded', 'transient_failure', 'unavailable', 'rollback_unconfirmed' ), true ) ? $reason : 'transient_failure';
		if ( 'unavailable' === $reason ) {
			$reason = 'transient_failure';
		}
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => in_array( $state, array( 'failed', 'unavailable', 'conflict' ), true ) ? $state : 'failed',
			'spool'          => null,
			'page'           => null,
			'reason_code'    => $reason,
		);
	}

	/**
	 * Admit the raw verifier report or return the finite readiness refusal.
	 *
	 * @return RawRecord|null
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
	 * Construct the canonical spool table mappings.
	 *
	 * @return array<string,string>|null
	 */
	private function tables(): ?array {
		return 1 === preg_match( '/^[A-Za-z0-9_]+$/D', $this->table_prefix ) ? array(
			'sources'  => $this->table_prefix . 'catalogue_sources',
			'sessions' => $this->table_prefix . 'source_scan_sessions',
			'spools'   => $this->table_prefix . 'source_scan_spools',
			'entries'  => $this->table_prefix . 'source_scan_spool_entries',
		) : null;
	}

	/**
	 * Start an owned transaction only after idle-session admission.
	 */
	private function begin_transaction(): bool {
		if ( $this->rollback_unconfirmed ) {
			return false;
		}
		if ( false !== Free_Library_Transaction_State::is_active( $this->wpdb ) ) {
			return false;
		}
		try {
			$this->clear_error();
			$result = $this->wpdb->query( 'START TRANSACTION' );
		} catch ( Throwable $exception ) {
			return false;
		}
		$this->in_transaction = false !== $result && ! $this->has_error();
		return $this->in_transaction;
	}
	/**
	 * Request commit and retain the existing uncertainty handling.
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
	 * Request rollback while leaving explicit postconditions authoritative.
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
			$this->in_transaction        = false;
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
	 * @param string|null $reason Primary failure reason.
	 * @param string      $state Primary result state.
	 * @return array<string,mixed>
	 */
	private function abort( ?string $reason, string $state = 'failed' ): array {
		if ( $this->rollback_unconfirmed || ! $this->rollback() ) {
			return self::failure( 'rollback_unconfirmed', 'unavailable' );
		}
		return self::failure( $reason, $state );
	}
	/**
	 * Prepare and execute one write using raw database-port results.
	 *
	 * @param string                 $sql Sql.
	 * @param array<array-key,mixed> $args Raw bound SQL argument cells.
	 */
	private function write( string $sql, array $args ): bool {
		if ( $this->rollback_unconfirmed ) {
			return false;
		}
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled only from fixed text and validated table identifiers; all values are bound here.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false;
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above with bound values.
			$result = $this->wpdb->query( $query );
		} catch ( Throwable $exception ) {
			return false;
		}
		return 1 === $result && ! $this->has_error();
	}
	/**
	 * Admit an outer array row or return the finite absence/failure sentinels.
	 *
	 * @param string                 $sql Sql.
	 * @param array<array-key,mixed> $args Raw bound SQL argument cells.
	 * @return RawRecord|null|false
	 */
	private function row( string $sql, array $args ) {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled only from fixed text and validated table identifiers; all values are bound here.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false;
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above with bound values.
			$result = $this->wpdb->get_row( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return false;
		}
		return $this->has_error() ? false : ( null === $result ? null : ( is_array( $result ) ? $result : false ) );
	}
	/**
	 * Admit only the outer database-port array, leaving all members raw.
	 *
	 * @param string                 $sql Sql.
	 * @param array<array-key,mixed> $args Raw bound SQL argument cells.
	 * @return array<array-key,mixed>|false
	 */
	private function rows( string $sql, array $args ) {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled only from fixed text and validated table identifiers; all values are bound here.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false;
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above with bound values.
			$result = $this->wpdb->get_results( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return false;
		}
		return $this->has_error() ? false : ( is_array( $result ) ? $result : false );
	}
	/**
	 * Clear the optional database-port error cell.
	 */
	private function clear_error(): void {
		if ( property_exists( $this->wpdb, 'last_error' ) ) {
			$this->wpdb->last_error = ''; } }
	/**
	 * Inspect the optional raw database-port error cell.
	 */
	private function has_error(): bool {
		return property_exists( $this->wpdb, 'last_error' ) && '' !== (string) $this->wpdb->last_error; }
	/**
	 * Admit a raw factory result as a version-four UUID.
	 */
	private function new_uuid(): ?string {
		try {
			$uuid = call_user_func( $this->uuid_factory );
		} catch ( Throwable $exception ) {
			return null;
		} return self::valid_uuid( $uuid ) && '4' === $uuid[14] ? $uuid : null; }
	/**
	 * Admit a raw clock result as a UTC SQL timestamp.
	 */
	private function now(): ?string {
		try {
			$time = call_user_func( $this->clock );
		} catch ( Throwable $exception ) {
			return null;
		} return self::valid_timestamp( $time ) ? $time : null; }

	/**
	 * Admit the raw creation request and project its candidate fields.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by the owning operation.
	 * @return array<string,mixed>|null
	 */
	private static function validate_create( array $request ): ?array {
		if ( array_keys( $request ) !== array( 'schema_version', 'scan_ref', 'directory_fingerprint', 'directory_identity_fingerprint', 'producer_kind', 'producer_contract_version', 'entry_quota', 'byte_quota', 'actor_id' ) || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! self::valid_scan_ref( $request['scan_ref'] ?? null ) || ! self::valid_fingerprint( $request['directory_fingerprint'] ?? null ) || ! self::valid_fingerprint( $request['directory_identity_fingerprint'] ?? null ) || ! self::valid_producer_kind( $request['producer_kind'] ?? null ) || 1 !== ( $request['producer_contract_version'] ?? null ) || ! self::valid_positive_input( $request['entry_quota'] ?? null ) || ! self::valid_positive_input( $request['byte_quota'] ?? null ) || ! self::valid_positive_input( $request['actor_id'] ?? null ) ) {
			return null;
		}
		return array(
			'scan_ref'                       => $request['scan_ref'],
			'directory_fingerprint'          => $request['directory_fingerprint'],
			'directory_identity_fingerprint' => $request['directory_identity_fingerprint'],
			'producer_kind'                  => $request['producer_kind'],
			'entry_quota'                    => $request['entry_quota'],
			'byte_quota'                     => $request['byte_quota'],
			'actor_id'                       => $request['actor_id'],
		);
	}
	/**
	 * Compare the retained spool and session with the creation candidate.
	 *
	 * @param array<array-key,mixed> $row Supplied record with raw cells.
	 * @param array<array-key,mixed> $session Admitted session fields.
	 * @param array<array-key,mixed> $candidate Candidate.
	 */
	private static function same_create( array $row, array $session, array $candidate ): bool {
		return in_array( $row['lifecycle_state'], array( 'building', 'ingesting', 'ready', 'purging', 'purged' ), true ) && $row['scan_id'] === $session['id'] && $row['directory_fingerprint'] === $candidate['directory_fingerprint'] && $row['directory_identity_fingerprint'] === $candidate['directory_identity_fingerprint'] && $row['producer_kind'] === $candidate['producer_kind'] && 1 === $row['producer_contract_version'] && $row['entry_quota'] === $candidate['entry_quota'] && $row['byte_quota'] === $candidate['byte_quota'] && $row['created_by'] === $candidate['actor_id'];
	}
	/**
	 * Check the exact newly created spool and timestamps.
	 *
	 * @param array<array-key,mixed> $row Supplied record with raw cells.
	 * @param array<array-key,mixed> $session Admitted session fields.
	 * @param array<array-key,mixed> $candidate Candidate.
	 * @param string                 $timestamp Timestamp.
	 */
	private static function same_new_create( array $row, array $session, array $candidate, string $timestamp ): bool {
		return self::same_create( $row, $session, $candidate ) && 'building' === $row['lifecycle_state'] && 1 === $row['revision'] && null === $row['expected_entry_count'] && null === $row['expected_byte_count'] && null === $row['manifest_fingerprint'] && null === $row['producer_state_fingerprint'] && 0 === $row['persisted_entry_count'] && 0 === $row['persisted_byte_count'] && $row['updated_by'] === $candidate['actor_id'] && $row['created_at'] === $timestamp && $row['updated_at'] === $timestamp && null === $row['ready_at'] && null === $row['terminal_at'];
	}
	/**
	 * Compare the retained manifest and sequence seed with the request.
	 *
	 * @param array<array-key,mixed> $row Supplied record with raw cells.
	 * @param array<array-key,mixed> $expected Expected fields or keys.
	 * @param int                    $actor Actor.
	 */
	private static function manifest_matches_request( array $row, array $expected, int $actor ): bool {
		$base     = self::manifest_base( $row, $expected['entry'], $expected['bytes'] );
		$manifest = self::manifest_fingerprint( $base, $expected['final'] );
		$initial  = self::canonical_fingerprint( $base );
		return null !== $manifest && null !== $initial && hash_equals( $manifest, (string) $row['manifest_fingerprint'] ) && hash_equals( hash( 'sha256', self::INITIAL_SEQUENCE_DOMAIN . "\0" . $initial ), (string) $row['producer_state_fingerprint'] ) && $row['expected_entry_count'] === $expected['entry'] && $row['expected_byte_count'] === $expected['bytes'] && $row['updated_by'] === $actor;
	}
	/**
	 * Construct the protected manifest material from retained spool fields.
	 *
	 * @param array<array-key,mixed> $row Supplied record with raw cells.
	 * @param int                    $entry_count Entry count.
	 * @param int                    $byte_count Byte count.
	 * @return array<string,mixed>
	 */
	private static function manifest_base( array $row, int $entry_count, int $byte_count ): array {
		return array(
			'domain'                         => self::MANIFEST_DOMAIN,
			'spool_uuid'                     => $row['spool_uuid'],
			'scan_id'                        => $row['scan_id'],
			'directory_fingerprint'          => $row['directory_fingerprint'],
			'directory_identity_fingerprint' => $row['directory_identity_fingerprint'],
			'producer_kind'                  => $row['producer_kind'],
			'producer_contract_version'      => 1,
			'entry_quota'                    => $row['entry_quota'],
			'byte_quota'                     => $row['byte_quota'],
			'expected_entry_count'           => $entry_count,
			'expected_byte_count'            => $byte_count,
		); }
	/**
	 * Encode the supplied raw fields and return the admitted fingerprint.
	 *
	 * @param array<array-key,mixed> $value Raw value to validate.
	 */
	private static function canonical_fingerprint( array $value ): ?string {
		$encoded = Free_Library_Source_Canonical_JSON::encode( $value );
		return 'accepted' === ( $encoded['state'] ?? null ) ? $encoded['fingerprint'] : null; }
	/**
	 * Bind the supplied manifest material to its final sequence.
	 *
	 * @param array<array-key,mixed> $base Base.
	 * @param string                 $sequence Sequence.
	 */
	private static function manifest_fingerprint( array $base, string $sequence ): ?string {
		$base['final_sequence_fingerprint'] = $sequence;
		return self::canonical_fingerprint( $base ); }
	/**
	 * Derive the next sequence from the supplied validated entry batch.
	 *
	 * @param string|null            $current Current sequence fingerprint, when available.
	 * @param array<array-key,mixed> $validated Validated batch fields.
	 */
	private static function sequence_after( ?string $current, array $validated ): ?string {
		if ( null === $current || ! self::valid_fingerprint( $current ) ) {
			return null;
		} foreach ( $validated['entries'] as $entry ) {
			$current = hash( 'sha256', self::SEQUENCE_DOMAIN . "\0" . (string) $entry['ordinal'] . "\0" . $current . "\0" . $entry['entry_fingerprint'] );
		} return $current; }
	/**
	 * Compare the retained append result with its submitted replay fields.
	 *
	 * @param array<array-key,mixed> $row Supplied record with raw cells.
	 * @param array<array-key,mixed> $request Raw request fields, validated by the owning operation.
	 * @param string                 $sequence Sequence.
	 * @param int                    $count Count.
	 * @param int                    $bytes Bytes.
	 */
	private static function append_replay( array $row, array $request, string $sequence, int $count, int $bytes ): bool {
		return $row['manifest_fingerprint'] === $request['manifest_fingerprint'] && $row['persisted_entry_count'] === $count && $row['persisted_byte_count'] === $bytes && $row['producer_state_fingerprint'] === $sequence && $row['updated_by'] === $request['actor_id']; }
	/**
	 * Compare the persisted fields consumed by the mutation postcondition.
	 *
	 * @param array<array-key,mixed> $actual Actual.
	 * @param array<array-key,mixed> $expected Expected fields or keys.
	 */
	private static function post_mutation_matches( array $actual, array $expected ): bool {
		foreach ( array( 'spool_uuid', 'lifecycle_state', 'revision', 'persisted_entry_count', 'persisted_byte_count', 'expected_entry_count', 'expected_byte_count', 'manifest_fingerprint', 'producer_state_fingerprint', 'ready_at', 'terminal_at' ) as $key ) {
			if ( $actual[ $key ] !== $expected[ $key ] ) {
				return false;
			}
		} return true; }

	/**
	 * Admit raw batch members and construct their entry fields and byte total.
	 *
	 * @param array<array-key,mixed> $entries Supplied entry members.
	 * @param string                 $uuid Uuid.
	 * @return array{entries:list<array{ordinal:int,entry_name:string,entry_fingerprint:string}>,bytes:int}|null
	 */
	private static function validate_entries( array $entries, string $uuid ): ?array {
		$out       = array();
		$bytes     = 0;
		$last_name = null;
		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) || array_keys( $entry ) !== array( 'ordinal', 'entry_name', 'entry_fingerprint' ) || ! self::valid_positive_input( $entry['ordinal'] ?? null ) || ! is_string( $entry['entry_name'] ?? null ) || ! self::valid_entry_name( $entry['entry_name'] ) || ! self::valid_fingerprint( $entry['entry_fingerprint'] ?? null ) || ( null !== $last_name && strcmp( $last_name, $entry['entry_name'] ) >= 0 ) ) {
				return null; }
			$length   = strlen( $entry['entry_name'] );
			$expected = hash( 'sha256', self::ENTRY_DOMAIN . "\0" . $uuid . "\0" . (string) $length . "\0" . $entry['entry_name'] );
			if ( ! hash_equals( $expected, $entry['entry_fingerprint'] ) || null === self::safe_add( $bytes, $length ) ) {
				return null; }
			$bytes    += $length;
			$last_name = $entry['entry_name'];
			$out[]     = array(
				'ordinal'           => $entry['ordinal'],
				'entry_name'        => $entry['entry_name'],
				'entry_fingerprint' => $entry['entry_fingerprint'],
			);
		}
		return array(
			'entries' => $out,
			'bytes'   => $bytes,
		);
	}
	/**
	 * Check exact ordinal progression after the selected position.
	 *
	 * @param array<int,array{ordinal:int,entry_name:string,entry_fingerprint:string}> $entries Supplied entry members.
	 * @param int                                                                      $after After.
	 */
	private static function consecutive_entries( array $entries, int $after ): bool {
		$expected = $after + 1;
		foreach ( $entries as $entry ) {
			if ( $entry['ordinal'] !== $expected ) {
				return false;
			} ++$expected;
		} return true; }
	/**
	 * Check ordinal progression from the first supplied entry.
	 *
	 * @param array<int,array{ordinal:int,entry_name:string,entry_fingerprint:string}> $entries Supplied entry members.
	 */
	private static function contiguous_entries( array $entries ): bool {
		if ( array() === $entries ) {
			return true;
		} $expected = $entries[0]['ordinal'];
		foreach ( $entries as $entry ) {
			if ( $entry['ordinal'] !== $expected ) {
				return false;
			} ++$expected;
		} return true; }
	/**
	 * Construct the bounded page envelope from normalized entries.
	 *
	 * @param int                                                                      $after After.
	 * @param array<int,array{ordinal:int,entry_name:string,entry_fingerprint:string}> $entries Supplied entry members.
	 * @param int                                                                      $expected Expected fields or keys.
	 * @return array{after_ordinal:int,next_after_ordinal:int,complete:bool,entries:list<array{ordinal:int,entry_name:string,entry_fingerprint:string}>}
	 */
	private static function page( int $after, array $entries, int $expected ): array {
		$next    = $after;
		$payload = array();
		foreach ( $entries as $entry ) {
			$next      = $entry['ordinal'];
			$payload[] = array(
				'ordinal'           => $entry['ordinal'],
				'entry_name'        => $entry['entry_name'],
				'entry_fingerprint' => $entry['entry_fingerprint'],
			);
		} return array(
			'after_ordinal'      => $after,
			'next_after_ordinal' => $next,
			'complete'           => $next === $expected,
			'entries'            => $payload,
		); }
	/**
	 * Construct exact cleanup counts and fingerprint from normalized entries.
	 *
	 * @param array<array-key,mixed>                                                   $row Supplied record with raw cells.
	 * @param int                                                                      $revision Revision.
	 * @param array<int,array{ordinal:int,entry_name:string,entry_fingerprint:string}> $entries Supplied entry members.
	 * @return array{first_ordinal:int|null,last_ordinal:int|null,entry_count:int,byte_count:int,batch_fingerprint:string}
	 */
	private static function cleanup_plan( array $row, int $revision, array $entries ): array {
		$count = count( $entries );
		$bytes = 0;
		$first = $count ? $entries[0]['ordinal'] : null;
		$last  = $count ? $entries[ $count - 1 ]['ordinal'] : null;
		foreach ( $entries as $entry ) {
			$bytes += strlen( $entry['entry_name'] );
		} $material = self::CLEANUP_DOMAIN . "\0" . $row['spool_uuid'] . "\0" . $revision . "\0" . ( null === $first ? '' : (string) $first ) . "\0" . ( null === $last ? '' : (string) $last ) . "\0" . $count . "\0" . $bytes;
		foreach ( $entries as $entry ) {
			$material .= "\0" . $entry['ordinal'] . "\0" . $entry['entry_fingerprint'] . "\0" . strlen( $entry['entry_name'] );
		} return array(
			'first_ordinal'     => $first,
			'last_ordinal'      => $last,
			'entry_count'       => $count,
			'byte_count'        => $bytes,
			'batch_fingerprint' => hash( 'sha256', $material ),
		); }
	/**
	 * Admit the raw cleanup plan without changing its fields.
	 *
	 * @param mixed $plan Raw cleanup-plan input, admitted inside this boundary.
	 * @return array{first_ordinal:int|null,last_ordinal:int|null,entry_count:int,byte_count:int,batch_fingerprint:string}|null
	 */
	private static function validate_cleanup_plan( $plan ): ?array {
		if ( ! is_array( $plan ) || array_keys( $plan ) !== array( 'first_ordinal', 'last_ordinal', 'entry_count', 'byte_count', 'batch_fingerprint' ) || ! self::valid_nullable_input_count( $plan['first_ordinal'] ?? null ) || ! self::valid_nullable_input_count( $plan['last_ordinal'] ?? null ) || ! self::valid_count_input( $plan['entry_count'] ?? null ) || $plan['entry_count'] > self::MAX_BATCH || ! self::valid_count_input( $plan['byte_count'] ?? null ) || ! self::valid_fingerprint( $plan['batch_fingerprint'] ?? null ) || ( 0 === $plan['entry_count'] && ( null !== $plan['first_ordinal'] || null !== $plan['last_ordinal'] || 0 !== $plan['byte_count'] ) ) || ( $plan['entry_count'] > 0 && ( null === $plan['first_ordinal'] || null === $plan['last_ordinal'] || $plan['first_ordinal'] < 1 || $plan['last_ordinal'] < $plan['first_ordinal'] || $plan['last_ordinal'] - $plan['first_ordinal'] + 1 !== $plan['entry_count'] ) ) ) {
			return null;
		} return $plan; }
	/**
	 * Reprove the selected cleanup outcome from retained counts and entries.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $row Supplied record with raw cells.
	 * @param int                    $revision Revision.
	 * @param array<array-key,mixed> $plan Raw cleanup-plan input, admitted inside this boundary.
	 * @param int                    $actor Actor.
	 */
	private function cleanup_replay( array $tables, array $row, int $revision, array $plan, int $actor ): bool {
		$prior_count = self::safe_add( $row['persisted_entry_count'], $plan['entry_count'] );
		$prior_bytes = self::safe_add( $row['persisted_byte_count'], $plan['byte_count'] );
		if ( ! in_array( $row['lifecycle_state'], array( 'purging', 'purged' ), true ) || $plan['entry_count'] > self::MAX_BATCH || null === $prior_count || null === $prior_bytes || $row['updated_by'] !== $actor || ! self::valid_fingerprint( $row['producer_state_fingerprint'] ) || ! hash_equals( $row['producer_state_fingerprint'], $plan['batch_fingerprint'] ) || $prior_count > $row['entry_quota'] || $prior_bytes > $row['byte_quota'] ) {
			return false;
		}
		if ( $prior_count === $row['expected_entry_count'] && $prior_bytes !== $row['expected_byte_count'] ) {
			return false;
		}
		$remaining = $this->entries_after( $tables, $row['id'], 0, 1, $row['spool_uuid'] );
		if ( null === $remaining ) {
			return false;
		}
		if ( 0 === $plan['entry_count'] ) {
			return 0 === $row['persisted_entry_count'] && 0 === $row['persisted_byte_count'] && 'purged' === $row['lifecycle_state'];
		}
		$deleted = $this->entries_in_range( $tables, $row['id'], $plan['first_ordinal'], $plan['last_ordinal'], $row['spool_uuid'] );
		if ( null === $deleted || count( $deleted ) > 0 ) {
			return false;
		}
		$next = $remaining[0]['ordinal'] ?? null;
		return ( null === $next || $next === $plan['last_ordinal'] + 1 ) && ( null !== $next ? 'purging' === $row['lifecycle_state'] : 'purged' === $row['lifecycle_state'] ) && $prior_count <= $row['entry_quota'] && $prior_bytes <= $row['byte_quota'];
	}
	/**
	 * Read raw members and normalize each entry in the exact ordinal range.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $spool_id Spool id.
	 * @param int                  $first First.
	 * @param int                  $last Last.
	 * @param string               $spool_uuid Spool uuid.
	 * @return list<array{ordinal:int,entry_name:string,entry_fingerprint:string}>|null
	 */
	private function entries_in_range( array $tables, int $spool_id, int $first, int $last, string $spool_uuid ): ?array {
		$rows = $this->rows( "SELECT ordinal, entry_name, entry_fingerprint FROM {$tables['entries']} WHERE spool_id = %d AND ordinal >= %d AND ordinal <= %d ORDER BY ordinal ASC LIMIT %d", array( $spool_id, $first, $last, self::MAX_BATCH + 1 ) );
		if ( false === $rows ) {
			return null;
		}
		$entries = array();
		foreach ( $rows as $row ) {
			$entry = self::normalize_entry( $row, $spool_uuid );
			if ( null === $entry ) {
				return null; }
			$entries[] = $entry;
		}
		return $entries;
	}
	/**
	 * Compare the submitted entry batch with its normalized range readback.
	 *
	 * @param array<string,string>                                                     $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed>                                                   $row Supplied record with raw cells.
	 * @param array<int,array{ordinal:int,entry_name:string,entry_fingerprint:string}> $submitted Normalized submitted entry batch.
	 */
	private function append_readback( array $tables, array $row, array $submitted ): bool {
		if ( array() === $submitted ) {
			return false;
		}
		$actual = $this->entries_in_range( $tables, $row['id'], $submitted[0]['ordinal'], $submitted[ count( $submitted ) - 1 ]['ordinal'], $row['spool_uuid'] );
		return is_array( $actual ) && $actual === $submitted;
	}

	/**
	 * Validate the raw scan ref.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_scan_ref( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 191 && 1 === preg_match( '/^scan_v1_[A-Za-z0-9_-]{8,183}$/D', $value ); }
	/**
	 * Validate the raw spool ref.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_spool_ref( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^spool_v1_[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value ); }
	/**
	 * Validate the raw uuid.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value ); }
	/**
	 * Validate the raw fingerprint.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value ); }
	/**
	 * Validate the raw nullable fingerprint.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_nullable_fingerprint( $value ): bool {
		return null === $value || self::valid_fingerprint( $value ); }
	/**
	 * Validate the raw producer kind.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_producer_kind( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 32 && 1 === preg_match( '/^[A-Za-z0-9][A-Za-z0-9._:-]{0,31}$/D', $value ); }
	/**
	 * Validate the raw entry name.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_entry_name( $value ): bool {
		return is_string( $value ) && strlen( $value ) >= 1 && strlen( $value ) <= 4096 && false === strpos( $value, "\0" ) && false === strpos( $value, '/' ) && '.' !== $value && '..' !== $value; }
	/**
	 * Validate the raw positive input.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_positive_input( $value ): bool {
		return is_int( $value ) && $value > 0 && $value <= self::MAX_COUNT; }
	/**
	 * Validate the raw count input.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_count_input( $value ): bool {
		return is_int( $value ) && $value >= 0 && $value <= self::MAX_COUNT; }
	/**
	 * Validate the raw manifest totals.
	 *
	 * @param mixed $entry_count Entry count.
	 * @param mixed $byte_count Byte count.
	 */
	private static function valid_manifest_totals( mixed $entry_count, mixed $byte_count ): bool {
		return self::valid_count_input( $entry_count ) && self::valid_count_input( $byte_count ) && ( ( 0 === $entry_count && 0 === $byte_count ) || ( $entry_count > 0 && $byte_count >= $entry_count ) ); }
	/**
	 * Validate the raw nullable input count.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_nullable_input_count( $value ): bool {
		return null === $value || self::valid_count_input( $value ); }
	/**
	 * Compare key sets independently of input order.
	 *
	 * @param array<array-key,mixed>  $value Raw value to validate.
	 * @param array<array-key,string> $expected Expected fields or keys.
	 */
	private static function exact_keys( array $value, array $expected ): bool {
		$keys = array_keys( $value );
		sort( $keys, SORT_STRING );
		sort( $expected, SORT_STRING );
		return $keys === $expected; }
	/**
	 * Admit a raw database value as a positive integer.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function positive_db_int( $value ): ?int {
		$value = self::count_db_int( $value );
		return null !== $value && $value > 0 ? $value : null; }
	/**
	 * Admit a raw database value as a bounded nonnegative integer.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function count_db_int( $value ): ?int {
		return is_int( $value ) && $value >= 0 && $value <= self::MAX_COUNT ? $value : ( is_string( $value ) && 1 === preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) && strlen( $value ) < 17 && (int) $value <= self::MAX_COUNT ? (int) $value : null ); }
	/**
	 * Add bounded integer counts without exceeding the native safe ceiling.
	 *
	 * @param int $left Left.
	 * @param int $right Right.
	 */
	private static function safe_add( int $left, int $right ): ?int {
		return $right < 0 || $left > self::MAX_COUNT - $right ? null : $left + $right; }
	/**
	 * Validate the raw timestamp.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return false;
		} try {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		} catch ( Throwable $exception ) {
			return false;
		} $errors = DateTimeImmutable::getLastErrors();
		return false !== $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( 'Y-m-d H:i:s' ) === $value; }
}

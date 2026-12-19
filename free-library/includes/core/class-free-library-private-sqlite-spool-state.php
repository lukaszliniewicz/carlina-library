<?php
/**
 * Private, local SQLite scratch state for the detached ordered spool producer.
 *
 * This declaration deliberately knows no WordPress store, source resolver,
 * process, route, policy, or transport.  Callers receive only redacted state;
 * raw names and raw keyset cursors stay in SQLite BLOB columns.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

/**
 * Provides private local SQLite spool-state operations.
 */
final class Free_Library_Private_Sqlite_Spool_State {
	const SCHEMA_VERSION = 1;
	// Four-byte SQLite application identifier: ASCII "FLSP" (0x464c5350).
	const SQLITE_APPLICATION_ID    = 1179407184;
	const SQLITE_USER_VERSION      = 2;
	const TOMBSTONE_SCHEMA_VERSION = 2;
	const MAX_COUNT                = 9007199254740991;
	const MAX_BATCH                = 100;
	const MAX_PATH_BYTES           = 4096;
	const MAX_NAME_BYTES           = 4096;

	/**
	 * Private root directory for local spool state.
	 *
	 * @var string
	 */
	private $private_root;
	/**
	 * Expected service user ID for private filesystem nodes.
	 *
	 * @var int
	 */
	private $service_uid;
	/**
	 * Configured SQLite page-count ceiling.
	 *
	 * @var int
	 */
	private $max_page_count;
	/**
	 * Configured per-spool entry limit.
	 *
	 * @var int
	 */
	private $max_entries;
	/**
	 * Configured per-name byte limit.
	 *
	 * @var int
	 */
	private $max_name_bytes;
	/**
	 * Clock callback used to supply timestamps.
	 *
	 * @var callable
	 */
	private $clock;
	/**
	 * Callback used to check the private filesystem.
	 *
	 * @var callable
	 */
	private $local_filesystem_prover;
	/**
	 * Filesystem functions used by the state operations.
	 *
	 * @var array<string,callable>
	 */
	private $filesystem;

	/**
	 * Constructor validation is lexical/dependency-only and must perform no I/O.
	 *
	 * @param string             $private_root            Pre-existing, owner-only local namespace.
	 * @param int                $service_uid             Service effective uid expected on all private nodes.
	 * @param int                $max_page_count          SQLite max_page_count, 1..2^31-1.
	 * @param int                $max_entries             Per-spool name ceiling.
	 * @param int                $max_name_bytes          Per-name non-NUL byte ceiling.
	 * @param mixed              $clock                   Exact UTC `Y-m-d H:i:s` source.
	 * @param mixed              $local_filesystem_prover Receives canonical root and returns bool.
	 * @param array<mixed,mixed> $filesystem              Optional native filesystem seams for tests.
	 * @throws \InvalidArgumentException If configuration, limits, callbacks, or filesystem seams are invalid.
	 */
	public function __construct( string $private_root, int $service_uid, int $max_page_count, int $max_entries, int $max_name_bytes = self::MAX_NAME_BYTES, $clock = null, $local_filesystem_prover = null, array $filesystem = array() ) {
		if ( ! self::valid_absolute_path( $private_root ) || '/' === $private_root || $service_uid < 0 || $max_page_count < 1 || $max_page_count > 2147483647 || $max_entries < 1 || $max_entries > self::MAX_COUNT || $max_name_bytes < 1 || $max_name_bytes > self::MAX_NAME_BYTES || ( null !== $clock && ! is_callable( $clock ) ) || ( null !== $local_filesystem_prover && ! is_callable( $local_filesystem_prover ) ) ) {
			throw new InvalidArgumentException( 'Invalid private SQLite spool state configuration.' );
		}
		$defaults = array(
			'clearstatcache'  => 'clearstatcache',
			'lstat'           => static function ( string $path ) {
				return @lstat( $path ); },
			'realpath'        => 'realpath',
			'mkdir'           => 'mkdir',
			'chmod'           => 'chmod',
			'fopen'           => 'fopen',
			'fclose'          => 'fclose',
			'fstat'           => 'fstat',
			'flock'           => 'flock',
			'fflush'          => 'fflush',
			'fsync'           => static function ( $handle ) {
				return function_exists( 'fsync' ) && @fsync( $handle ); },
			'unlink'          => 'unlink',
			'rename'          => 'rename',
			'fsync_directory' => static function ( string $path ): bool {
				$handle = @fopen( $path, 'r' );
				if ( false === $handle ) {
					return false;
				}
				try {
					return function_exists( 'fsync' ) && @fsync( $handle );
				} finally {
					fclose( $handle );
				}
			},
		);
		foreach ( $filesystem as $name => $callable ) {
			if ( ! is_string( $name ) || ! array_key_exists( $name, $defaults ) || ! is_callable( $callable ) ) {
				throw new InvalidArgumentException( 'Invalid private SQLite spool state filesystem boundary.' );
			}
			$defaults[ $name ] = $callable;
		}
		$this->private_root            = $private_root;
		$this->service_uid             = $service_uid;
		$this->max_page_count          = $max_page_count;
		$this->max_entries             = $max_entries;
		$this->max_name_bytes          = $max_name_bytes;
		$this->clock                   = is_callable( $clock ) ? $clock : static function (): string {
			return gmdate( 'Y-m-d H:i:s' );
		};
		$this->local_filesystem_prover = is_callable( $local_filesystem_prover ) ? $local_filesystem_prover : array( self::class, 'native_local_filesystem' );
		$this->filesystem              = $defaults;
	}

	/**
	 * Prove that this deployment can use the private SQLite boundary.
	 *
	 * The exact readiness envelope is either `{state: ready, reason_code:
	 * accepted}` or `{state: unavailable, reason_code: unsupported_environment
	 * | not_ready}`.  It contains no root, path, uid, filesystem, exception, or
	 * mutable state detail.  This method is read-only: it never creates, opens,
	 * writes, or removes a file or SQLite database.
	 *
	 * @param array<int,string> $excluded_roots Optional source/public roots that
	 * must be independently proven and must not overlap the private root.
	 * @internal Trusted in-process producer composition only; not a transport response.
	 * @return array{state:'ready'|'unavailable',reason_code:'accepted'|'unsupported_environment'|'not_ready'}
	 */
	public function readiness( array $excluded_roots = array() ): array {
		if ( ! self::valid_excluded_roots( $excluded_roots ) ) {
			return array(
				'state'       => 'unavailable',
				'reason_code' => 'not_ready',
			);
		}
		if ( ! self::sqlite_capability() ) {
			return array(
				'state'       => 'unavailable',
				'reason_code' => 'unsupported_environment',
			);
		}
		try {
			$private_canonical = $this->prove_root_canonical();
			if ( null === $private_canonical ) {
				return array(
					'state'       => 'unavailable',
					'reason_code' => 'not_ready',
				);
			}
			foreach ( $excluded_roots as $excluded_root ) {
				$excluded_canonical = $this->prove_excluded_root( $excluded_root );
				if ( null === $excluded_canonical || self::paths_overlap( $private_canonical, $excluded_canonical ) ) {
					return array(
						'state'       => 'unavailable',
						'reason_code' => 'not_ready',
					);
				}
			}
			$root_ready = 0 === count( $excluded_roots ) || $this->prove_root();
		} catch ( Throwable $exception ) {
			$root_ready = false;
		}
		return $root_ready
			? array(
				'state'       => 'ready',
				'reason_code' => 'accepted',
			)
			: array(
				'state'       => 'unavailable',
				'reason_code' => 'not_ready',
			);
	}

	/**
	 * Create or exact-replay the immutable private state for one spool.
	 *
	 * @param array<string,mixed> $identity Exact keys: scan_ref, spool_ref,
	 * source_uuid, configuration_generation, directory_fingerprint,
	 * directory_identity_fingerprint, actor_id, entry_quota, byte_quota,
	 * spool_revision.
	 * @return array<string,mixed> Finite result with redacted progress only.
	 */
	public function create( array $identity ): array {
		if ( ! self::valid_identity( $identity ) || $identity['entry_quota'] > $this->max_entries ) {
			return self::failure( 'invalid_request' );
		}
		return $this->with_state(
			$identity['spool_ref'],
			true,
			function ( PDO $pdo ) use ( $identity ): array {
				$loaded = $this->load_state( $pdo );
				if ( 'malformed' === $loaded['state'] ) {
					return self::failure( 'malformed_state' ); }
				if ( 'ok' === $loaded['state'] ) {
					$current = $loaded['value'];
					return self::identity_matches( $current, $identity ) ? self::success( $current ) : self::failure( 'conflict', $current );
				}
				$now = $this->now();
				if ( null === $now ) {
					return self::failure( 'transient_failure' );
				}
				$state                      = array_merge(
					$identity,
					array(
						'stage'                          => 'created',
						'revision'                       => 1,
						'entry_count'                    => 0,
						'byte_count'                     => 0,
						'next_ordinal'                   => 1,
						'previous_revision'              => null,
						'previous_state_fingerprint'     => null,
						'sequence_cursor'                => null,
						'ingestion_cursor'               => null,
						'sequence_fingerprint'           => null,
						'ingestion_sequence_fingerprint' => null,
						'manifest_fingerprint'           => null,
						'created_at'                     => $now,
						'updated_at'                     => $now,
					)
				);
				$state['state_fingerprint'] = self::fingerprint( $state );
				if ( null === $state['state_fingerprint'] || ! $this->write_state( $pdo, $state ) ) {
					return self::failure( 'transient_failure' );
				}
				$readback = $this->load_state( $pdo );
				return 'ok' === $readback['state'] && self::same_state( $state, $readback['value'] ) ? self::success( $readback['value'] ) : self::failure( 'malformed_state' );
			}
		);
	}

	/**
	 * Read the state associated with a spool reference.
	 *
	 * @param string $spool_ref Spool reference whose state is read.
	 * @return array<string,mixed>
	 */
	public function inspect( string $spool_ref ): array {
		if ( ! self::valid_spool_ref( $spool_ref ) ) {
			return self::failure( 'invalid_request' ); }
		return $this->with_state(
			$spool_ref,
			false,
			function ( PDO $pdo ): array {
				$loaded = $this->load_state( $pdo );
				return 'ok' === $loaded['state'] ? self::success( $loaded['value'] ) : self::failure( 'absent' === $loaded['state'] ? 'not_found' : 'malformed_state' );
			}
		);
	}

	/**
	 * Inspect exact private state for trusted in-process producer composition.
	 *
	 * This is deliberately not a transport or public progress boundary. Raw
	 * cursors and immutable source identity are returned only after the exact
	 * precondition, lock, layout, schema, and state proofs used by `inspect()`.
	 *
	 * @internal
	 * @param array<string,mixed> $precondition Exact spool_ref, revision,
	 * state_fingerprint, and actor_id.
	 * @return array<string,mixed> Exact private state on success; failures retain
	 * the finite redacted envelope and never expose private state.
	 */
	public function inspect_for_producer( array $precondition ): array {
		if ( ! self::valid_precondition( $precondition ) ) {
			return self::failure( 'invalid_request' ); }
		return $this->with_state(
			$precondition['spool_ref'],
			false,
			function ( PDO $pdo ) use ( $precondition ): array {
				$loaded = $this->load_state( $pdo );
				if ( 'ok' !== $loaded['state'] ) {
					return self::failure( 'absent' === $loaded['state'] ? 'not_found' : 'malformed_state' );
				}
				$private_state = $loaded['value'];
				if ( ! self::matches_precondition( $private_state, $precondition ) && ! self::matches_previous_precondition( $private_state, $precondition ) ) {
					return self::failure( 'conflict', $private_state );
				}
				return array(
					'state'         => 'ok',
					'reason_code'   => 'accepted',
					'private_state' => $private_state,
				);
			}
		);
	}

	/**
	 * Inspect the immutable release association for trusted producer replay.
	 *
	 * Unlike the ordinary progress boundary this receipt retains the exact
	 * source, configuration, directory, quota, manifest, and final-sequence
	 * tuple needed to prove that a released private spool still belongs to the
	 * canonical WordPress spool.  It never returns raw keyset cursors or names.
	 * A released tombstone is accepted without recreating SQLite state.
	 *
	 * @internal Trusted in-process producer composition only; not a transport response.
	 * @param array<string,mixed> $precondition Exact spool_ref, revision,
	 * state_fingerprint, and actor_id.
	 * @return array<string,mixed> Finite receipt or redacted failure.
	 */
	public function inspect_release_for_producer( array $precondition ): array {
		if ( ! self::valid_precondition( $precondition ) ) {
			return self::failure( 'invalid_request' );
		}
		$layout = $this->layout( $precondition['spool_ref'], false );
		if ( 'ok' !== $layout['state'] ) {
			return self::failure( $layout['reason_code'] );
		}
		$lock = $this->lock( $layout['lock'] );
		if ( null === $lock ) {
			return self::failure( 'busy' );
		}
		try {
			if ( ! $this->reprove_layout( $layout ) ) {
				return self::failure( 'not_ready' );
			}
			$tombstone = $this->read_tombstone( $layout['tombstone'] );
			if ( array() === $tombstone ) {
				return self::failure( 'malformed_state' );
			}
			if ( is_array( $tombstone ) ) {
				return in_array( $tombstone['state'], array( 'prepared', 'released' ), true ) && self::tombstone_matches( $tombstone, $precondition )
					? self::release_receipt( $tombstone, $tombstone['state'] )
					: self::failure( 'conflict' );
			}
			$this->fresh();
			if ( false === $this->fs( 'lstat', $layout['database'] ) ) {
				return self::failure( 'not_found' );
			}
			$pdo = $this->pdo( $layout['database'], false );
			if ( null === $pdo ) {
				return self::failure( 'malformed_state' );
			}
			$loaded = $this->load_state( $pdo );
			if ( 'ok' !== $loaded['state'] ) {
				return self::failure( 'absent' === $loaded['state'] ? 'not_found' : 'malformed_state' );
			}
			$state = $loaded['value'];
			return 'ready' === $state['stage'] && self::matches_precondition( $state, $precondition )
				? self::release_receipt( $state, 'ready' )
				: self::failure( 'conflict', $state );
		} finally {
			$this->fs( 'flock', $lock, LOCK_UN );
			$this->fs( 'fclose', $lock );
		}
	}

	/**
	 * Atomically reset an incomplete listing.  Only created/listing may enter
	 * listing; resetting drops every private raw name because it is not evidence.
	 *
	 * @param array<string,mixed> $precondition Exact spool_ref, revision, state_fingerprint, actor_id.
	 * @return array<string,mixed>
	 */
	public function restart_listing( array $precondition ): array {
		return $this->mutate(
			$precondition,
			array( 'created', 'listing' ),
			function ( PDO $pdo, array $state ) {
				$pdo->exec( 'DELETE FROM names' );
				$state['stage']                          = 'listing';
				$state['entry_count']                    = 0;
				$state['byte_count']                     = 0;
				$state['next_ordinal']                   = 1;
				$state['sequence_cursor']                = null;
				$state['ingestion_cursor']               = null;
				$state['sequence_fingerprint']           = null;
				$state['ingestion_sequence_fingerprint'] = null;
				$state['manifest_fingerprint']           = null;
				return $state;
			}
		);
	}

	/**
	 * Insert one trusted in-process listing batch. Names never enter the result.
	 *
	 * @param array<string,mixed> $precondition Exact normal precondition.
	 * @param array<int,string>   $names 1..100 non-NUL raw filename byte strings.
	 * @return array<string,mixed>
	 */
	public function append_listing_names( array $precondition, array $names ): array {
		if ( count( $names ) < 1 || count( $names ) > self::MAX_BATCH ) {
			return self::failure( 'invalid_request' ); }
		foreach ( $names as $name ) {
			if ( ! self::valid_name( $name, $this->max_name_bytes ) ) {
				return self::failure( 'invalid_request' ); }
		}
		return $this->mutate(
			$precondition,
			array( 'listing' ),
			function ( PDO $pdo, array $state ) use ( $names ) {
				$insert = $pdo->prepare( 'INSERT INTO names (name, byte_length) VALUES (:name, :length)' );
				foreach ( $names as $name ) {
					if ( $state['entry_count'] >= $this->max_entries || $state['entry_count'] >= $state['entry_quota'] || $state['byte_count'] > self::MAX_COUNT - strlen( $name ) || $state['byte_count'] + strlen( $name ) > $state['byte_quota'] ) {
						throw new OverflowException(); }
					$insert->bindValue( ':name', $name, PDO::PARAM_LOB );
					$insert->bindValue( ':length', strlen( $name ), PDO::PARAM_INT );
					try {
						$ok = $insert->execute();
					} catch ( PDOException $exception ) {
						if ( '23000' === $exception->getCode() ) {
							throw new LogicException( 'duplicate' );
						} if ( false !== stripos( $exception->getMessage(), 'database or disk is full' ) ) {
							throw new OverflowException();
						} throw $exception; }
					if ( true !== $ok || 1 !== $insert->rowCount() ) {
						throw new RuntimeException( 'SQLite listing insert did not report one row.' ); }
					++$state['entry_count'];
					$state['byte_count'] += strlen( $name );
				}
				return $state;
			}
		);
	}

	/**
	 * Complete a listing after its stored entries pass integrity checks.
	 *
	 * @param array<string,mixed> $precondition Expected spool-state precondition.
	 * @return array<string,mixed>
	 */
	public function complete_listing( array $precondition ): array {
		return $this->mutate(
			$precondition,
			array( 'listing' ),
			function ( PDO $pdo, array $state ) {
				if ( ! $this->listing_integrity_matches( $pdo, $state ) ) {
					return null;
				}
				$state['stage'] = 'listed';
				return $state;
			}
		);
	}

	/**
	 * Start sequence construction for a completed listing.
	 *
	 * @param array<string,mixed> $precondition                 Expected spool-state precondition.
	 * @param string              $initial_sequence_fingerprint Fingerprint for the initial sequence.
	 * @return array<string,mixed>
	 */
	public function begin_sequencing( array $precondition, string $initial_sequence_fingerprint ): array {
		if ( ! self::valid_fingerprint( $initial_sequence_fingerprint ) ) {
			return self::failure( 'invalid_request' ); }
		return $this->mutate(
			$precondition,
			array( 'listed' ),
			static function ( PDO $pdo, array $state ) use ( $initial_sequence_fingerprint ) {
				$state['stage']                          = 'sequencing';
				$state['sequence_fingerprint']           = $initial_sequence_fingerprint;
				$state['ingestion_sequence_fingerprint'] = $initial_sequence_fingerprint;
				$state['sequence_cursor']                = null;
				$state['next_ordinal']                   = 1;
				return $state;
			}
		);
	}

	/**
	 * Return a bounded bytewise page after the private sequencing cursor. Raw
	 * names are trusted in-process data and must never be returned externally.
	 *
	 * @param array<string,mixed> $precondition Exact normal precondition.
	 * @return array<string,mixed> `names` is present only for this trusted class boundary.
	 */
	public function sequence_page( array $precondition ): array {
		return $this->page( $precondition, 'sequence_cursor', array( 'sequencing' ) );
	}

	/**
	 * Read a bounded page of stored names after the cursor.
	 *
	 * @param array<string,mixed> $precondition Expected spool-state precondition.
	 * @return array<string,mixed>
	 */
	public function ingestion_page( array $precondition ): array {
		return $this->page( $precondition, 'ingestion_cursor', array( 'ingesting' ) );
	}

	/**
	 * Record progress through sequence construction.
	 *
	 * @param array<string,mixed> $precondition         Expected spool-state precondition.
	 * @param string|null         $after_name           Last name in the completed sequence page, or null.
	 * @param int                 $next_ordinal         Ordinal following the completed sequence page.
	 * @param string              $sequence_fingerprint Fingerprint of the completed sequence.
	 * @return array<string,mixed>
	 */
	public function checkpoint_sequence( array $precondition, ?string $after_name, int $next_ordinal, string $sequence_fingerprint ): array {
		if ( ! self::valid_optional_name( $after_name, $this->max_name_bytes ) || ! self::valid_positive( $next_ordinal ) || ! self::valid_fingerprint( $sequence_fingerprint ) ) {
			return self::failure( 'invalid_request' ); }
		return $this->mutate(
			$precondition,
			array( 'sequencing' ),
			function ( PDO $pdo, array $state ) use ( $after_name, $next_ordinal, $sequence_fingerprint ) {
				if ( ! $this->checkpoint_cursor_advance( $pdo, $state['sequence_cursor'], $state['next_ordinal'], $after_name, $next_ordinal, $state['entry_count'] ) ) {
					return null;
				}
				$state['sequence_cursor']      = $after_name;
				$state['next_ordinal']         = $next_ordinal;
				$state['sequence_fingerprint'] = $sequence_fingerprint;
				return $state;
			}
		);
	}

	/**
	 * Record the declared manifest for a spool.
	 *
	 * @param array<string,mixed> $precondition         Expected spool-state precondition.
	 * @param int                 $spool_revision       Next spool revision.
	 * @param string              $manifest_fingerprint Fingerprint of the declared manifest.
	 * @return array<string,mixed>
	 */
	public function checkpoint_manifest( array $precondition, int $spool_revision, string $manifest_fingerprint ): array {
		if ( ! self::valid_positive( $spool_revision ) || ! self::valid_fingerprint( $manifest_fingerprint ) ) {
			return self::failure( 'invalid_request' ); }
		return $this->mutate(
			$precondition,
			array( 'sequencing' ),
			function ( PDO $pdo, array $state ) use ( $spool_revision, $manifest_fingerprint ) {
				if ( $spool_revision !== $state['spool_revision'] + 1 || ! $this->cursor_terminal( $pdo, $state['sequence_cursor'], $state['next_ordinal'], $state['entry_count'] ) ) {
					return null;
				}
				$state['stage']                = 'manifest_declared';
				$state['spool_revision']       = $spool_revision;
				$state['manifest_fingerprint'] = $manifest_fingerprint;
				$state['ingestion_cursor']     = null;
				$state['next_ordinal']         = 1;
				return $state;
			}
		);
	}

	/**
	 * Start ingestion of a declared manifest.
	 *
	 * @param array<string,mixed> $precondition Expected spool-state precondition.
	 * @return array<string,mixed>
	 */
	public function begin_ingestion( array $precondition ): array {
		return $this->mutate(
			$precondition,
			array( 'manifest_declared' ),
			static function ( PDO $pdo, array $state ) {
				$state['stage']            = 'ingesting';
				$state['ingestion_cursor'] = null;
				$state['next_ordinal']     = 1;
				return $state;
			}
		);
	}

	/**
	 * Record progress after an ingestion batch.
	 *
	 * @param array<string,mixed> $precondition                   Expected spool-state precondition.
	 * @param string|null         $after_name                     Last name in the completed ingestion page, or null.
	 * @param int                 $next_ordinal                   Ordinal following the completed ingestion page.
	 * @param int                 $spool_revision                 Next spool revision.
	 * @param string              $ingestion_sequence_fingerprint Fingerprint of the ingestion sequence.
	 * @return array<string,mixed>
	 */
	public function checkpoint_ingestion( array $precondition, ?string $after_name, int $next_ordinal, int $spool_revision, string $ingestion_sequence_fingerprint ): array {
		if ( ! self::valid_optional_name( $after_name, $this->max_name_bytes ) || ! self::valid_positive( $next_ordinal ) || ! self::valid_positive( $spool_revision ) || ! self::valid_fingerprint( $ingestion_sequence_fingerprint ) ) {
			return self::failure( 'invalid_request' ); }
		return $this->mutate(
			$precondition,
			array( 'ingesting' ),
			function ( PDO $pdo, array $state ) use ( $after_name, $next_ordinal, $spool_revision, $ingestion_sequence_fingerprint ) {
				if ( $spool_revision !== $state['spool_revision'] + 1 || ! $this->checkpoint_cursor_advance( $pdo, $state['ingestion_cursor'], $state['next_ordinal'], $after_name, $next_ordinal, $state['entry_count'] ) ) {
					return null;
				}
				$state['ingestion_cursor']               = $after_name;
				$state['next_ordinal']                   = $next_ordinal;
				$state['spool_revision']                 = $spool_revision;
				$state['ingestion_sequence_fingerprint'] = $ingestion_sequence_fingerprint;
				return $state;
			}
		);
	}

	/**
	 * Mark a spool ready after its state checks pass.
	 *
	 * @param array<string,mixed> $precondition   Expected spool-state precondition.
	 * @param int                 $spool_revision Next spool revision.
	 * @return array<string,mixed>
	 */
	public function mark_ready( array $precondition, int $spool_revision ): array {
		if ( ! self::valid_positive( $spool_revision ) ) {
			return self::failure( 'invalid_request' ); }
		return $this->mutate(
			$precondition,
			array( 'ingesting' ),
			function ( PDO $pdo, array $state ) use ( $spool_revision ) {
				if ( $spool_revision !== $state['spool_revision'] + 1 || ! $this->cursor_terminal( $pdo, $state['ingestion_cursor'], $state['next_ordinal'], $state['entry_count'] ) || ! hash_equals( $state['sequence_fingerprint'], $state['ingestion_sequence_fingerprint'] ) ) {
					return null;
				}
				$state['stage']          = 'ready';
				$state['spool_revision'] = $spool_revision;
				return $state;
			}
		);
	}

	/**
	 * Begin/replay a private release. `prepared` tombstones survive deletion of
	 * SQLite state, and a released tombstone prevents silent UUID recreation.
	 *
	 * @param array<string,mixed> $precondition Exact normal precondition.
	 * @return array<string,mixed>
	 */
	public function release( array $precondition ): array {
		if ( ! self::valid_precondition( $precondition ) ) {
			return self::failure( 'invalid_request' ); }
		$spool_ref = $precondition['spool_ref'];
		$layout    = $this->layout( $spool_ref, false );
		if ( 'ok' !== $layout['state'] ) {
			return self::failure( $layout['reason_code'] ); }
		$lock = $this->lock( $layout['lock'] );
		if ( null === $lock ) {
			return self::failure( 'busy' ); }
		try {
			if ( ! $this->reprove_layout( $layout ) ) {
				return self::failure( 'not_ready' );
			}
			$tombstone = $this->read_tombstone( $layout['tombstone'] );
			if ( array() === $tombstone ) {
				return self::failure( 'malformed_state' ); }
			if ( is_array( $tombstone ) && 'released' === $tombstone['state'] && self::tombstone_matches( $tombstone, $precondition ) ) {
				return $this->fsync_directory( $layout['child'] ) ? self::released( $tombstone ) : self::failure( 'transient_failure' ); }
			if ( is_array( $tombstone ) && 'released' === $tombstone['state'] ) {
				return self::failure( 'conflict' ); }
			if ( is_array( $tombstone ) && 'prepared' === $tombstone['state'] ) {
				if ( ! self::tombstone_matches( $tombstone, $precondition ) ) {
					return self::failure( 'conflict' );
				}
				$this->fresh();
				if ( false === $this->fs( 'lstat', $layout['database'] ) ) {
					if ( ! $this->fsync_directory( $layout['child'] ) ) {
						return self::failure( 'transient_failure' );
					}
					$tombstone['state']                 = 'released';
					$tombstone['tombstone_fingerprint'] = self::tombstone_fingerprint( $tombstone );
					return null !== $tombstone['tombstone_fingerprint'] && $this->write_tombstone( $layout['tombstone'], $tombstone ) ? self::released( $tombstone ) : self::failure( 'transient_failure' );
				}
			}
			$database_stat = $this->fs( 'lstat', $layout['database'] );
			if ( ! self::private_regular_stat( $database_stat, $this->service_uid ) ) {
				return self::failure( 'malformed_state' );
			}
			$pdo = $this->pdo( $layout['database'], false );
			if ( null === $pdo ) {
				return self::failure( 'malformed_state' ); }
			$loaded = $this->load_state( $pdo );
			if ( 'ok' !== $loaded['state'] ) {
				return self::failure( 'absent' === $loaded['state'] ? 'not_found' : 'malformed_state' ); }
			$state = $loaded['value'];
			if ( ! self::matches_precondition( $state, $precondition ) || ! in_array( $state['stage'], array( 'ready', 'released' ), true ) ) {
				return self::failure( 'conflict', $state ); }
			$prepared = self::tombstone( 'prepared', $state );
			if ( null === $prepared || ! $this->write_tombstone( $layout['tombstone'], $prepared ) ) {
				return self::failure( 'transient_failure' ); }
			unset( $pdo );
			$this->fresh();
			$current_database_stat = $this->fs( 'lstat', $layout['database'] );
			if ( ! $this->reprove_layout( $layout ) || ! self::private_regular_stat( $current_database_stat, $this->service_uid ) || ! self::same_identity( $database_stat, $current_database_stat ) ) {
				return self::failure( 'not_ready' );
			}
			if ( ! $this->fs( 'unlink', $layout['database'] ) || ! $this->fsync_directory( $layout['child'] ) ) {
				return self::failure( 'transient_failure', $state ); }
			$released = self::tombstone( 'released', $state );
			return null !== $released && $this->write_tombstone( $layout['tombstone'], $released ) ? self::released( $released ) : self::failure( 'transient_failure' );
		} finally {
			$this->fs( 'flock', $lock, LOCK_UN );
			$this->fs( 'fclose', $lock ); }
	}

	/**
	 * Apply a state mutation with a precondition and allowed stages.
	 *
	 * @param array<string,mixed> $precondition Expected spool-state precondition.
	 * @param array<int,string>   $stages       Allowed spool-state stages.
	 * @param callable            $mutation     Callback that produces the next state.
	 * @return array<string,mixed>
	 */
	private function mutate( array $precondition, array $stages, callable $mutation ): array {
		if ( ! self::valid_precondition( $precondition ) ) {
			return self::failure( 'invalid_request' ); }
		return $this->with_state(
			$precondition['spool_ref'],
			false,
			function ( PDO $pdo ) use ( $precondition, $stages, $mutation ): array {
				$loaded = $this->load_state( $pdo );
				if ( 'ok' !== $loaded['state'] ) {
					return self::failure( 'absent' === $loaded['state'] ? 'not_found' : 'malformed_state' ); }
				$state = $loaded['value'];
				if ( ! self::matches_precondition( $state, $precondition ) || ! in_array( $state['stage'], $stages, true ) ) {
					return self::failure( 'conflict', $state ); }
				try {
					$pdo->beginTransaction();
					$next = $mutation( $pdo, $state );
					if ( ! is_array( $next ) ) {
								$pdo->rollBack();
								return self::failure( 'conflict', $state );
					} $next = $this->next_state( $next );
					if ( null === $next || ! $this->update_state( $pdo, $state, $next ) ) {
							$pdo->rollBack();
							return self::failure( 'conflict', $state );
					} $pdo->commit();
				} catch ( LogicException $exception ) {
					if ( $pdo->inTransaction() ) {
						$pdo->rollBack();
					} return self::failure( 'conflict', $state );
				} catch ( OverflowException $exception ) {
					if ( $pdo->inTransaction() ) {
						$pdo->rollBack();
					} return self::failure( 'quota_exceeded', $state );
				} catch ( Throwable $exception ) {
					if ( $pdo->inTransaction() ) {
						$pdo->rollBack();
					} return self::failure( 'transient_failure', $state ); }
				$readback = $this->load_state( $pdo );
				return 'ok' === $readback['state'] && self::same_state( $next, $readback['value'] ) ? self::success( $readback['value'] ) : self::failure( 'malformed_state' );
			}
		);
	}

	/**
	 * Read a bounded page of names from private spool state.
	 *
	 * @param array<string,mixed> $precondition Expected spool-state precondition.
	 * @param string              $cursor_key   State key containing the page cursor.
	 * @param array<int,string>   $stages       Allowed spool-state stages.
	 * @return array<string,mixed>
	 */
	private function page( array $precondition, string $cursor_key, array $stages ): array {
		if ( ! self::valid_precondition( $precondition ) ) {
			return self::failure( 'invalid_request' ); }
		return $this->with_state(
			$precondition['spool_ref'],
			false,
			function ( PDO $pdo ) use ( $precondition, $cursor_key, $stages ): array {
				$loaded = $this->load_state( $pdo );
				if ( 'ok' !== $loaded['state'] ) {
					return self::failure( 'absent' === $loaded['state'] ? 'not_found' : 'malformed_state' );
				} $state = $loaded['value'];
				if ( ! self::matches_precondition( $state, $precondition ) || ! in_array( $state['stage'], $stages, true ) ) {
					return self::failure( 'conflict', $state ); }
				$names = $this->names_page_after( $pdo, $state[ $cursor_key ] );
				if ( null === $names ) {
					return self::failure( 'malformed_state', $state );
				}
				$result             = self::success( $state );
				$result['names']    = $names;
				$result['complete'] = count( $names ) < self::MAX_BATCH;
				return $result;
			}
		);
	}

	/**
	 * Run an operation with the selected spool state open.
	 *
	 * @param string   $spool_ref Spool reference whose state is opened.
	 * @param bool     $create    Whether missing spool state may be created.
	 * @param callable $operation Callback run with the open SQLite connection.
	 * @return array<string,mixed>
	 */
	private function with_state( string $spool_ref, bool $create, callable $operation ): array {
		$layout = $this->layout( $spool_ref, $create );
		if ( 'ok' !== $layout['state'] ) {
			return self::failure( $layout['reason_code'] ); }
		$lock = $this->lock( $layout['lock'] );
		if ( null === $lock ) {
			return self::failure( 'busy' ); }
		try {
			if ( ! $this->reprove_layout( $layout ) ) {
				return self::failure( 'not_ready' );
			}
			$tombstone = $this->read_tombstone( $layout['tombstone'] );
			if ( array() === $tombstone ) {
				return self::failure( 'malformed_state' ); }
			if ( is_array( $tombstone ) ) {
				return self::failure( 'conflict' ); }
			$this->fresh();
			if ( ! $create && false === $this->fs( 'lstat', $layout['database'] ) ) {
				return self::failure( 'not_found' );
			}
			$pdo = $this->pdo( $layout['database'], $create );
			return null === $pdo ? self::failure( 'malformed_state' ) : $operation( $pdo );
		} finally {
			$this->fs( 'flock', $lock, LOCK_UN );
			$this->fs( 'fclose', $lock ); }
	}

	/**
	 * Resolve the private filesystem entries for a spool.
	 *
	 * @param string $spool_ref Spool reference whose paths are resolved.
	 * @param bool   $create    Whether the spool directory may be created.
	 * @return array<string,mixed>
	 */
	private function layout( string $spool_ref, bool $create ): array {
		if ( ! self::valid_spool_ref( $spool_ref ) || ! $this->prove_root() ) {
			return array(
				'state'       => 'failed',
				'reason_code' => 'not_ready',
			); }
		$uuid  = substr( $spool_ref, 9 );
		$child = $this->private_root . '/' . $uuid;
		$this->fresh();
		$stat = $this->fs( 'lstat', $child );
		if ( false === $stat && ! $create ) {
			return array(
				'state'       => 'failed',
				'reason_code' => 'not_found',
			);
		}
		if ( false === $stat ) {
			if ( ! $this->fs( 'mkdir', $child, 0700, false ) || ! $this->fs( 'chmod', $child, 0700 ) ) {
				return array(
					'state'       => 'failed',
					'reason_code' => 'transient_failure',
				);
			} $stat = $this->fs( 'lstat', $child ); }
		if ( ! self::private_directory_stat( $stat, $this->service_uid ) ) {
			return array(
				'state'       => 'failed',
				'reason_code' => 'not_ready',
			); }
		return array(
			'state'       => 'ok',
			'reason_code' => 'accepted',
			'child'       => $child,
			'child_stat'  => $stat,
			'lock'        => $child . '/lock',
			'database'    => $child . '/state.sqlite',
			'tombstone'   => $child . '/tombstone',
		);
	}

	/**
	 * Recheck the private spool layout.
	 *
	 * @param array<string,mixed> $layout Resolved private spool layout.
	 */
	private function reprove_layout( array $layout ): bool {
		return isset( $layout['child'], $layout['child_stat'] )
			&& is_string( $layout['child'] )
			&& is_array( $layout['child_stat'] )
			&& $this->prove_root()
			&& self::private_directory_stat( $this->fs( 'lstat', $layout['child'] ), $this->service_uid )
			&& self::same_identity( $layout['child_stat'], $this->fs( 'lstat', $layout['child'] ) );
	}

	/**
	 * Check the configured private root.
	 */
	private function prove_root(): bool {
		return null !== $this->prove_root_canonical();
	}

	/**
	 * Resolve and check the canonical private root path.
	 */
	private function prove_root_canonical(): ?string {
		$this->fresh();
		$initial = $this->fs( 'lstat', $this->private_root );
		if ( ! self::private_directory_stat( $initial, $this->service_uid ) ) {
			return null; }
		$canonical = $this->fs( 'realpath', $this->private_root );
		if ( ! is_string( $canonical ) || $canonical !== $this->private_root || ! self::valid_absolute_path( $canonical ) || ! $this->walk_no_links( $canonical ) ) {
			return null; }
		$this->fresh();
		$after = $this->fs( 'lstat', $canonical );
		if ( ! self::same_identity( $initial, $after ) ) {
			return null; }
		try {
			return true === ( $this->local_filesystem_prover )( $canonical ) ? $canonical : null;
		} catch ( Throwable $exception ) {
			return null; }
	}

	/**
	 * Verify a candidate excluded directory root.
	 *
	 * @param string $path Candidate path to check as an excluded root.
	 * @return string|null
	 */
	private function prove_excluded_root( string $path ): ?string {
		$this->fresh();
		$initial = $this->fs( 'lstat', $path );
		if ( ! self::directory_stat( $initial ) ) {
			return null;
		}
		$canonical = $this->fs( 'realpath', $path );
		if ( ! is_string( $canonical ) || $canonical !== $path || ! self::valid_absolute_path( $canonical ) || ! $this->walk_no_links( $canonical ) ) {
			return null;
		}
		$this->fresh();
		$after = $this->fs( 'lstat', $canonical );
		return self::directory_stat( $after ) && self::same_identity( $initial, $after ) ? $canonical : null;
	}

	/**
	 * Check each path component for a symbolic link.
	 *
	 * @param string $path Absolute path whose components are checked.
	 * @return bool
	 */
	private function walk_no_links( string $path ): bool {
		$current = '';
		foreach ( explode( '/', substr( $path, 1 ) ) as $part ) {
			$current .= '/' . $part;
			$stat     = $this->fs( 'lstat', $current );
			if ( ! is_array( $stat ) || ! isset( $stat['mode'] ) || self::is_link( $stat ) ) {
				return false;
			}
		} return true; }

	/**
	 * Acquire the spool lock file.
	 *
	 * @param string $path Path to the spool lock file.
	 * @return resource|null
	 */
	private function lock( string $path ) {
		$this->fresh();
		$stat = $this->fs( 'lstat', $path );
		if ( false !== $stat && ! self::private_regular_stat( $stat, $this->service_uid ) ) {
			return null;
		} $handle = $this->fs( 'fopen', $path, 'c+b' );
		if ( false === $handle || ! is_resource( $handle ) || ! $this->fs( 'chmod', $path, 0600 ) || ! $this->fs( 'flock', $handle, LOCK_EX | LOCK_NB ) ) {
			if ( is_resource( $handle ) ) {
				$this->fs( 'fclose', $handle );
			} return null;
		}
		$stat = $this->fs( 'lstat', $path );
		if ( ! self::private_regular_stat( $stat, $this->service_uid ) || ! self::same_identity( $stat, $this->fs( 'fstat', $handle ) ) ) {
			$this->fs( 'flock', $handle, LOCK_UN );
			$this->fs( 'fclose', $handle );
			return null;
		} return $handle; }

	/**
	 * Open or initialize the private SQLite spool database.
	 *
	 * @param string $path       SQLite database path.
	 * @param bool   $initialize Whether a missing database may be initialized.
	 * @return PDO|null
	 */
	private function pdo( string $path, bool $initialize ): ?PDO {
		$this->fresh();
		$stat = $this->fs( 'lstat', $path );
		if ( false === $stat && ! $initialize ) {
			return null;
		}
		if ( false !== $stat && ! self::private_regular_stat( $stat, $this->service_uid ) ) {
			return null;
		}
		$open_flags_attribute = self::sqlite_open_flags_attribute();
		if ( null === $open_flags_attribute || ! defined( 'SQLITE3_OPEN_READWRITE' ) ) {
			return null;
		}
		if ( false === $stat ) {
			if ( ! $this->initialize_database( $path ) ) {
				return null;
			}
		}
		try {
			$pdo = $this->open_database( $path, $open_flags_attribute );
			$pdo->exec( 'PRAGMA foreign_keys=ON' );
			$pdo->exec( 'PRAGMA busy_timeout=0' );
			$pdo->exec( 'PRAGMA synchronous=EXTRA' );
			if ( ! $this->exact_database( $pdo, $path ) ) {
				return null;
			}
			// SQLite's PDO driver resets this execution ceiling on every reopen. It is
			// therefore applied only after immutable schema and ownership proof.
			$pdo->exec( 'PRAGMA max_page_count=' . $this->max_page_count );
			return $this->effective_page_limit( $pdo ) ? $pdo : null;
		} catch ( Throwable $exception ) {
			return null;
		}
	}

	/**
	 * Initialize a SQLite database at the supplied path.
	 *
	 * @param string $path Path for the new SQLite database.
	 * @return bool
	 */
	private function initialize_database( string $path ): bool {
		$temporary = $path . '.initializing';
		if ( ! $this->remove_stale_generated_file( $temporary ) || ! $this->create_private_file( $temporary ) ) {
			return false;
		}
		try {
			$open_flags_attribute = self::sqlite_open_flags_attribute();
			if ( null === $open_flags_attribute ) {
				return false;
			}
			$pdo = $this->open_database( $temporary, $open_flags_attribute );
			$pdo->exec( 'PRAGMA journal_mode=DELETE' );
			$pdo->exec( 'PRAGMA synchronous=EXTRA' );
			$pdo->exec( 'PRAGMA foreign_keys=ON' );
			$pdo->exec( 'PRAGMA busy_timeout=0' );
			$pdo->exec( 'PRAGMA application_id=' . self::SQLITE_APPLICATION_ID );
			$pdo->exec( 'PRAGMA user_version=' . self::SQLITE_USER_VERSION );
			$pdo->exec( 'PRAGMA max_page_count=' . $this->max_page_count );
			$pdo->exec( 'CREATE TABLE producer_state (singleton INTEGER PRIMARY KEY CHECK(singleton = 1), stage TEXT NOT NULL, revision INTEGER NOT NULL, state_fingerprint TEXT NOT NULL, payload TEXT NOT NULL, sequence_cursor BLOB NULL, ingestion_cursor BLOB NULL)' );
			$pdo->exec( 'CREATE TABLE names (name BLOB NOT NULL PRIMARY KEY, byte_length INTEGER NOT NULL CHECK(byte_length > 0)) WITHOUT ROWID' );
			if ( ! $this->exact_database( $pdo, $temporary ) ) {
				return false;
			}
			unset( $pdo );
			if ( ! $this->sync_regular_file( $temporary ) || ! $this->fs( 'rename', $temporary, $path ) || ! $this->fsync_directory( dirname( $path ) ) ) {
				return false;
			}
			return self::private_regular_stat( $this->fs( 'lstat', $path ), $this->service_uid );
		} catch ( Throwable $exception ) {
			return false;
		}
	}

	/**
	 * Open a SQLite database with the selected PDO flags attribute.
	 *
	 * @param string $path                 SQLite database path.
	 * @param int    $open_flags_attribute PDO attribute key for SQLite open flags.
	 * @return PDO
	 */
	private function open_database( string $path, int $open_flags_attribute ): PDO {
		return new PDO(
			'sqlite:' . $path,
			null,
			null,
			array(
				PDO::ATTR_ERRMODE          => PDO::ERRMODE_EXCEPTION,
				PDO::ATTR_EMULATE_PREPARES => false,
				$open_flags_attribute      => SQLITE3_OPEN_READWRITE,
			)
		);
	}

	/**
	 * Read the PDO SQLite open-flags attribute when available.
	 */
	private static function sqlite_open_flags_attribute(): ?int {
		if ( class_exists( 'Pdo\\Sqlite' ) && defined( 'Pdo\\Sqlite::ATTR_OPEN_FLAGS' ) ) {
			return constant( 'Pdo\\Sqlite::ATTR_OPEN_FLAGS' );
		}
		if ( defined( 'PDO::SQLITE_ATTR_OPEN_FLAGS' ) ) {
			return constant( 'PDO::SQLITE_ATTR_OPEN_FLAGS' );
		}
		return null;
	}

	/**
	 * Check whether the PDO SQLite capability is available.
	 */
	private static function sqlite_capability(): bool {
		if ( ! class_exists( 'PDO' ) || ! defined( 'SQLITE3_OPEN_READWRITE' ) ) {
			return false;
		}
		try {
			$drivers = PDO::getAvailableDrivers();
		} catch ( Throwable $exception ) {
			return false;
		}
		return in_array( 'sqlite', $drivers, true ) && null !== self::sqlite_open_flags_attribute();
	}

	/**
	 * Check the configured excluded-root list.
	 *
	 * @param array<int,mixed> $excluded_roots Excluded root values to validate.
	 */
	private static function valid_excluded_roots( array $excluded_roots ): bool {
		if ( count( $excluded_roots ) > 64 || ( ! empty( $excluded_roots ) && array_keys( $excluded_roots ) !== range( 0, count( $excluded_roots ) - 1 ) ) ) {
			return false;
		}
		foreach ( $excluded_roots as $excluded_root ) {
			if ( ! is_string( $excluded_root ) || ! self::valid_absolute_path( $excluded_root ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check whether two paths are equal or nested.
	 *
	 * @param string $left  First path to compare.
	 * @param string $right Second path to compare.
	 * @return bool
	 */
	private static function paths_overlap( string $left, string $right ): bool {
		return $left === $right
			|| 0 === strpos( $left, rtrim( $right, '/' ) . '/' )
			|| 0 === strpos( $right, rtrim( $left, '/' ) . '/' );
	}

	/**
	 * Create a private file and check its filesystem status.
	 *
	 * @param string $path Path at which the file is created.
	 * @return bool
	 */
	private function create_private_file( string $path ): bool {
		$handle = $this->fs( 'fopen', $path, 'x+b' );
		if ( false === $handle || ! is_resource( $handle ) ) {
			return false;
		}
		try {
			if ( ! $this->fs( 'chmod', $path, 0600 ) ) {
				return false;
			}
			$stat = $this->fs( 'lstat', $path );
			return self::private_regular_stat( $stat, $this->service_uid ) && self::same_identity( $stat, $this->fs( 'fstat', $handle ) ) && $this->fs( 'fflush', $handle ) && $this->fs( 'fsync', $handle );
		} finally {
			$this->fs( 'fclose', $handle );
		}
	}

	/**
	 * Check and sync the private regular file at a path.
	 *
	 * @param string $path Path to the private regular file.
	 * @return bool
	 */
	private function sync_regular_file( string $path ): bool {
		$handle = $this->fs( 'fopen', $path, 'r+b' );
		if ( false === $handle || ! is_resource( $handle ) ) {
			return false;
		}
		try {
			$stat = $this->fs( 'lstat', $path );
			return self::private_regular_stat( $stat, $this->service_uid ) && self::same_identity( $stat, $this->fs( 'fstat', $handle ) ) && $this->fs( 'fflush', $handle ) && $this->fs( 'fsync', $handle );
		} finally {
			$this->fs( 'fclose', $handle );
		}
	}

	/**
	 * Remove a stale generated file when it is a private regular file.
	 *
	 * @param string $path Path to the generated file.
	 * @return bool
	 */
	private function remove_stale_generated_file( string $path ): bool {
		$this->fresh();
		$stat = $this->fs( 'lstat', $path );
		if ( false === $stat ) {
			return true;
		}
		return self::private_regular_stat( $stat, $this->service_uid ) && $this->fs( 'unlink', $path ) && $this->fsync_directory( dirname( $path ) );
	}

	/**
	 * Check the SQLite settings, schema, and file status.
	 *
	 * @param PDO    $pdo  SQLite connection to check.
	 * @param string $path Expected database file path.
	 * @return bool
	 */
	private function exact_database( PDO $pdo, string $path ): bool {
		try {
			$app         = $pdo->query( 'PRAGMA application_id' )->fetchColumn();
			$version     = $pdo->query( 'PRAGMA user_version' )->fetchColumn();
			$journal     = $pdo->query( 'PRAGMA journal_mode' )->fetchColumn();
			$synchronous = $pdo->query( 'PRAGMA synchronous' )->fetchColumn();
			$foreign     = $pdo->query( 'PRAGMA foreign_keys' )->fetchColumn();
			$busy        = $pdo->query( 'PRAGMA busy_timeout' )->fetchColumn();
			$page_size   = $pdo->query( 'PRAGMA page_size' )->fetchColumn();
			$max_pages   = $pdo->query( 'PRAGMA max_page_count' )->fetchColumn();
			if ( ! is_int( $app ) || self::SQLITE_APPLICATION_ID !== $app || ! is_int( $version ) || self::SQLITE_USER_VERSION !== $version || 'delete' !== strtolower( (string) $journal ) || 3 !== (int) $synchronous || 1 !== (int) $foreign || 0 !== (int) $busy || ! is_int( $page_size ) || $page_size < 1 || ! is_int( $max_pages ) || $max_pages < 1 ) {
				return false; }
			$tables = $pdo->query( "SELECT name, sql FROM sqlite_master WHERE type = 'table' ORDER BY name" )->fetchAll( PDO::FETCH_ASSOC );
			if ( 2 !== count( $tables ) ) {
				return false;
			}
			$expected_sql = array(
				'names'          => 'CREATE TABLE names (name BLOB NOT NULL PRIMARY KEY, byte_length INTEGER NOT NULL CHECK(byte_length > 0)) WITHOUT ROWID',
				'producer_state' => 'CREATE TABLE producer_state (singleton INTEGER PRIMARY KEY CHECK(singleton = 1), stage TEXT NOT NULL, revision INTEGER NOT NULL, state_fingerprint TEXT NOT NULL, payload TEXT NOT NULL, sequence_cursor BLOB NULL, ingestion_cursor BLOB NULL)',
			);
			foreach ( $tables as $table ) {
				if ( ! is_array( $table ) || ! is_string( $table['name'] ?? null ) || ! is_string( $table['sql'] ?? null ) || ! isset( $expected_sql[ $table['name'] ] ) || $expected_sql[ $table['name'] ] !== $table['sql'] ) {
					return false;
				}
			}
			return $this->exact_table_columns(
				$pdo,
				'producer_state',
				array(
					array( 'singleton', 'INTEGER', 0, null, 1 ),
					array( 'stage', 'TEXT', 1, null, 0 ),
					array( 'revision', 'INTEGER', 1, null, 0 ),
					array( 'state_fingerprint', 'TEXT', 1, null, 0 ),
					array( 'payload', 'TEXT', 1, null, 0 ),
					array( 'sequence_cursor', 'BLOB', 0, null, 0 ),
					array( 'ingestion_cursor', 'BLOB', 0, null, 0 ),
				)
			) && $this->exact_table_columns(
				$pdo,
				'names',
				array(
					array( 'name', 'BLOB', 1, null, 1 ),
					array( 'byte_length', 'INTEGER', 1, null, 0 ),
				)
			) && $this->exact_table_indexes( $pdo, 'producer_state', array() ) && $this->exact_table_indexes( $pdo, 'names', array( array( 0, 'sqlite_autoindex_names_1', 1, 'pk', 0 ) ) ) && self::private_regular_stat( $this->fs( 'lstat', $path ), $this->service_uid );
		} catch ( Throwable $exception ) {
			return false; }
	}

	/**
	 * Check the database page limit against the configured ceiling.
	 *
	 * @param PDO $pdo SQLite connection to inspect.
	 * @return bool
	 */
	private function effective_page_limit( PDO $pdo ): bool {
		try {
			$value = $pdo->query( 'PRAGMA max_page_count' )->fetchColumn();
			return is_int( $value ) && $value > 0 && $value <= $this->max_page_count;
		} catch ( Throwable $exception ) {
			return false;
		}
	}

	/**
	 * Check a table column definition.
	 *
	 * @param PDO                                                    $pdo      SQLite connection used to inspect the table.
	 * @param string                                                 $table    Table name passed to the SQLite PRAGMA query.
	 * @param array<int,array{0:string,1:string,2:int,3:null,4:int}> $expected Expected ordered PRAGMA table_info rows.
	 */
	private function exact_table_columns( PDO $pdo, string $table, array $expected ): bool {
		$rows = $pdo->query( 'PRAGMA table_info(' . $table . ')' )->fetchAll( PDO::FETCH_ASSOC );
		if ( count( $expected ) !== count( $rows ) ) {
			return false;
		}
		foreach ( $expected as $index => $column ) {
			if ( ! is_array( $rows[ $index ] ) || ( $rows[ $index ]['name'] ?? null ) !== $column[0] || ( $rows[ $index ]['type'] ?? null ) !== $column[1] || ( $rows[ $index ]['notnull'] ?? null ) !== $column[2] || ( $rows[ $index ]['dflt_value'] ?? null ) !== $column[3] || ( $rows[ $index ]['pk'] ?? null ) !== $column[4] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check a table index definition.
	 *
	 * @param PDO                                                   $pdo      SQLite connection used to inspect the table.
	 * @param string                                                $table    Table name passed to the SQLite PRAGMA query.
	 * @param array<int,array{0:int,1:string,2:int,3:string,4:int}> $expected Expected ordered PRAGMA index_list rows.
	 */
	private function exact_table_indexes( PDO $pdo, string $table, array $expected ): bool {
		$rows = $pdo->query( 'PRAGMA index_list(' . $table . ')' )->fetchAll( PDO::FETCH_ASSOC );
		if ( count( $expected ) !== count( $rows ) ) {
			return false;
		}
		foreach ( $expected as $index => $index_definition ) {
			if ( ! is_array( $rows[ $index ] ) || ( $rows[ $index ]['seq'] ?? null ) !== $index_definition[0] || ( $rows[ $index ]['name'] ?? null ) !== $index_definition[1] || ( $rows[ $index ]['unique'] ?? null ) !== $index_definition[2] || ( $rows[ $index ]['origin'] ?? null ) !== $index_definition[3] || ( $rows[ $index ]['partial'] ?? null ) !== $index_definition[4] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Load and validate the stored spool state.
	 *
	 * @param PDO $pdo SQLite connection containing the state row.
	 * @return array{state:string,value?:array<string,mixed>}
	 */
	private function load_state( PDO $pdo ): array {
		try {
			$row = $pdo->query( 'SELECT stage, revision, state_fingerprint, payload, sequence_cursor, ingestion_cursor FROM producer_state WHERE singleton = 1' )->fetch( PDO::FETCH_ASSOC );
		} catch ( Throwable $exception ) {
			return array( 'state' => 'malformed' ); }
		if ( false === $row ) {
			return array( 'state' => 'absent' ); }
		if ( ! is_string( $row['payload'] ?? null ) || ! is_string( $row['stage'] ?? null ) || ! is_int( $row['revision'] ?? null ) || ! is_string( $row['state_fingerprint'] ?? null ) || ( null !== $row['sequence_cursor'] && ! is_string( $row['sequence_cursor'] ) ) || ( null !== $row['ingestion_cursor'] && ! is_string( $row['ingestion_cursor'] ) ) ) {
			return array( 'state' => 'malformed' ); }
		try {
			$payload = json_decode( $row['payload'], true, 16, JSON_THROW_ON_ERROR );
		} catch ( Throwable $exception ) {
			return array( 'state' => 'malformed' ); }
		if ( ! is_array( $payload ) || array_keys( $payload ) !== self::payload_keys() ) {
			return array( 'state' => 'malformed' ); }
		$state = array(
			'scan_ref'                       => $payload['scan_ref'] ?? null,
			'spool_ref'                      => $payload['spool_ref'] ?? null,
			'source_uuid'                    => $payload['source_uuid'] ?? null,
			'configuration_generation'       => $payload['configuration_generation'] ?? null,
			'directory_fingerprint'          => $payload['directory_fingerprint'] ?? null,
			'directory_identity_fingerprint' => $payload['directory_identity_fingerprint'] ?? null,
			'actor_id'                       => $payload['actor_id'] ?? null,
			'entry_quota'                    => $payload['entry_quota'] ?? null,
			'byte_quota'                     => $payload['byte_quota'] ?? null,
			'spool_revision'                 => $payload['spool_revision'] ?? null,
			'stage'                          => $row['stage'],
			'revision'                       => $row['revision'],
			'entry_count'                    => $payload['entry_count'] ?? null,
			'byte_count'                     => $payload['byte_count'] ?? null,
			'next_ordinal'                   => $payload['next_ordinal'] ?? null,
			'previous_revision'              => $payload['previous_revision'] ?? null,
			'previous_state_fingerprint'     => $payload['previous_state_fingerprint'] ?? null,
			'sequence_cursor'                => $row['sequence_cursor'],
			'ingestion_cursor'               => $row['ingestion_cursor'],
			'sequence_fingerprint'           => $payload['sequence_fingerprint'] ?? null,
			'ingestion_sequence_fingerprint' => $payload['ingestion_sequence_fingerprint'] ?? null,
			'manifest_fingerprint'           => $payload['manifest_fingerprint'] ?? null,
			'created_at'                     => $payload['created_at'] ?? null,
			'updated_at'                     => $payload['updated_at'] ?? null,
			'state_fingerprint'              => $row['state_fingerprint'],
		);
		if ( ! self::valid_state( $state ) || ! hash_equals( $state['state_fingerprint'], self::fingerprint( $state ) ) || ! $this->state_names_match( $pdo, $state ) ) {
			return array( 'state' => 'malformed' ); }
		return array(
			'state' => 'ok',
			'value' => $state,
		);
	}

	/**
	 * Return the exact spool payload keys.
	 *
	 * @return array<int,string>
	 */
	private static function payload_keys(): array {
		return array( 'actor_id', 'byte_count', 'byte_quota', 'configuration_generation', 'created_at', 'directory_fingerprint', 'directory_identity_fingerprint', 'entry_count', 'entry_quota', 'ingestion_cursor_digest', 'ingestion_cursor_length', 'ingestion_sequence_fingerprint', 'manifest_fingerprint', 'next_ordinal', 'previous_revision', 'previous_state_fingerprint', 'scan_ref', 'sequence_cursor_digest', 'sequence_cursor_length', 'sequence_fingerprint', 'source_uuid', 'spool_ref', 'spool_revision', 'updated_at' ); }

	/**
	 * Check the stored name and count fields.
	 *
	 * @param PDO                 $pdo   SQLite connection containing stored names.
	 * @param array<string,mixed> $state Spool-state record.
	 */
	private function state_names_match( PDO $pdo, array $state ): bool {
		if ( $state['updated_at'] < $state['created_at'] || $state['entry_quota'] > $this->max_entries || $state['entry_count'] > $this->max_entries ) {
			return false; }
		if ( 'created' === $state['stage'] ) {
			return 0 === $state['entry_count'] && 0 === $state['byte_count'] && null === $state['sequence_cursor'] && null === $state['ingestion_cursor'] && null === $state['sequence_fingerprint'] && null === $state['ingestion_sequence_fingerprint'] && 1 === $state['next_ordinal'] && ! $this->name_exists( $pdo, null );
		}
		if ( in_array( $state['stage'], array( 'listing', 'listed' ), true ) ) {
			return null === $state['sequence_cursor'] && null === $state['ingestion_cursor'] && null === $state['sequence_fingerprint'] && null === $state['ingestion_sequence_fingerprint'] && 1 === $state['next_ordinal'];
		}
		if ( 'sequencing' === $state['stage'] ) {
			return null === $state['ingestion_cursor'] && null !== $state['sequence_fingerprint'] && null !== $state['ingestion_sequence_fingerprint'] && $this->cursor_is_current( $pdo, $state['sequence_cursor'], $state['next_ordinal'], $state['entry_count'] );
		}
		if ( 'manifest_declared' === $state['stage'] ) {
			return null === $state['ingestion_cursor'] && 1 === $state['next_ordinal'] && $this->cursor_terminal( $pdo, $state['sequence_cursor'], $state['entry_count'] + 1, $state['entry_count'] );
		}
		if ( 'ingesting' === $state['stage'] ) {
			return $this->cursor_terminal( $pdo, $state['sequence_cursor'], $state['entry_count'] + 1, $state['entry_count'] ) && $this->cursor_is_current( $pdo, $state['ingestion_cursor'], $state['next_ordinal'], $state['entry_count'] );
		}
		if ( in_array( $state['stage'], array( 'ready', 'released' ), true ) ) {
			return hash_equals( $state['sequence_fingerprint'], $state['ingestion_sequence_fingerprint'] ) && $this->cursor_terminal( $pdo, $state['sequence_cursor'], $state['entry_count'] + 1, $state['entry_count'] ) && $this->cursor_terminal( $pdo, $state['ingestion_cursor'], $state['next_ordinal'], $state['entry_count'] );
		}
		return false;
	}

	/**
	 * The only full listing proof. It runs while completion still holds the
	 * listing transaction; all later resume paths trust its persisted totals and
	 * inspect only one indexed keyset page or successor.
	 *
	 * @param PDO                 $pdo   SQLite connection containing stored names.
	 * @param array<string,mixed> $state Spool-state record.
	 */
	private function listing_integrity_matches( PDO $pdo, array $state ): bool {
		try {
			$counts = $pdo->query( 'SELECT COUNT(*) AS entries, COALESCE(SUM(byte_length), 0) AS bytes FROM names' )->fetch( PDO::FETCH_ASSOC );
			$rows   = $pdo->query( 'SELECT name, byte_length, typeof(name) AS storage_type, length(name) AS actual_length FROM names ORDER BY name' );
		} catch ( Throwable $exception ) {
			return false;
		}
		if ( ! is_array( $counts ) || ! $rows instanceof PDOStatement || ! is_int( $counts['entries'] ?? null ) || ! is_int( $counts['bytes'] ?? null ) || $counts['entries'] !== $state['entry_count'] || $counts['bytes'] !== $state['byte_count'] ) {
			return false;
		}
		while ( false !== ( $row = $rows->fetch( PDO::FETCH_ASSOC ) ) ) {
			if ( 'blob' !== $row['storage_type'] || ! is_string( $row['name'] ?? null ) || ! is_int( $row['byte_length'] ?? null ) || ! is_int( $row['actual_length'] ?? null ) || $row['byte_length'] !== $row['actual_length'] || ! self::valid_name( $row['name'], $this->max_name_bytes ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check whether a stored name exists, or whether any name is stored.
	 *
	 * @param PDO         $pdo  SQLite connection containing the names table.
	 * @param string|null $name Name to find, or null to check for any row.
	 * @return bool
	 */
	private function name_exists( PDO $pdo, ?string $name ): bool {
		try {
			if ( null === $name ) {
				return false !== $pdo->query( 'SELECT 1 FROM names LIMIT 1' )->fetchColumn();
			}
			$statement = $pdo->prepare( 'SELECT 1 FROM names WHERE name = :name LIMIT 1' );
			$statement->bindValue( ':name', $name, PDO::PARAM_LOB );
			return $statement->execute() && false !== $statement->fetchColumn();
		} catch ( Throwable $exception ) {
			return false;
		}
	}

	/**
	 * Check whether a cursor and ordinal match the current entry count.
	 *
	 * @param PDO         $pdo          SQLite connection containing the names table.
	 * @param string|null $cursor       Current name cursor, or null before the first name.
	 * @param int         $next_ordinal Ordinal expected after the cursor.
	 * @param int         $entry_count  Stored entry count.
	 * @return bool
	 */
	private function cursor_is_current( PDO $pdo, ?string $cursor, int $next_ordinal, int $entry_count ): bool {
		if ( $next_ordinal < 1 || $next_ordinal > $entry_count + 1 ) {
			return false;
		}
		return null === $cursor ? 1 === $next_ordinal : $this->name_exists( $pdo, $cursor );
	}

	/**
	 * Check whether a cursor is at the end of the stored names.
	 *
	 * @param PDO         $pdo          SQLite connection containing the names table.
	 * @param string|null $cursor       Last name cursor, or null for an empty listing.
	 * @param int         $next_ordinal Ordinal expected after the cursor.
	 * @param int         $entry_count  Stored entry count.
	 * @return bool
	 */
	private function cursor_terminal( PDO $pdo, ?string $cursor, int $next_ordinal, int $entry_count ): bool {
		if ( $next_ordinal !== $entry_count + 1 ) {
			return false;
		}
		if ( 0 === $entry_count ) {
			return null === $cursor;
		}
		if ( null === $cursor || ! $this->name_exists( $pdo, $cursor ) ) {
			return false;
		}
		try {
			$statement = $pdo->prepare( 'SELECT 1 FROM names WHERE name > :name LIMIT 1' );
			$statement->bindValue( ':name', $cursor, PDO::PARAM_LOB );
			return $statement->execute() && false === $statement->fetchColumn();
		} catch ( Throwable $exception ) {
			return false;
		}
	}

	/**
	 * Check that a cursor advance matches the next stored page.
	 *
	 * @param PDO         $pdo                SQLite connection containing the names table.
	 * @param string|null $prior              Previously accepted name cursor.
	 * @param int         $prior_next_ordinal Ordinal following the previous cursor.
	 * @param string|null $next               Proposed name cursor.
	 * @param int         $next_ordinal       Ordinal following the proposed cursor.
	 * @param int         $entry_count        Stored entry count.
	 * @return bool
	 */
	private function checkpoint_cursor_advance( PDO $pdo, ?string $prior, int $prior_next_ordinal, ?string $next, int $next_ordinal, int $entry_count ): bool {
		if ( ! $this->cursor_is_current( $pdo, $prior, $prior_next_ordinal, $entry_count ) ) {
			return false;
		}
		$page = $this->names_page_after( $pdo, $prior );
		if ( null === $page ) {
			return false;
		}
		if ( array() === $page ) {
			return 0 === $entry_count && null === $prior && null === $next && 1 === $next_ordinal;
		}
		$last = $page[ count( $page ) - 1 ];
		return $next === $last && $next_ordinal === $prior_next_ordinal + count( $page ) && $next_ordinal <= $entry_count + 1;
	}

	/**
	 * Read the next bounded page of stored names.
	 *
	 * @param PDO         $pdo    SQLite connection containing stored names.
	 * @param string|null $cursor Last name already read, or null for the first page.
	 * @return array<int,string>|null
	 */
	private function names_page_after( PDO $pdo, ?string $cursor ): ?array {
		try {
			$sql       = null === $cursor ? 'SELECT name, byte_length, typeof(name) AS storage_type, length(name) AS actual_length FROM names ORDER BY name LIMIT 100' : 'SELECT name, byte_length, typeof(name) AS storage_type, length(name) AS actual_length FROM names WHERE name > :after ORDER BY name LIMIT 100';
			$statement = $pdo->prepare( $sql );
			if ( null !== $cursor ) {
				$statement->bindValue( ':after', $cursor, PDO::PARAM_LOB );
			}
			if ( ! $statement->execute() ) {
				return null;
			}
			$names = array();
			while ( false !== ( $row = $statement->fetch( PDO::FETCH_ASSOC ) ) ) {
				if ( 'blob' !== $row['storage_type'] || ! is_string( $row['name'] ?? null ) || ! is_int( $row['byte_length'] ?? null ) || ! is_int( $row['actual_length'] ?? null ) || $row['byte_length'] !== $row['actual_length'] || ! self::valid_name( $row['name'], $this->max_name_bytes ) ) {
					return null;
				}
				$names[] = $row['name'];
			}
			return $names;
		} catch ( Throwable $exception ) {
			return null;
		}
	}

	/**
	 * Insert the spool state into its private database.
	 *
	 * @param PDO                 $pdo   SQLite connection receiving the state row.
	 * @param array<string,mixed> $state Spool-state record.
	 */
	private function write_state( PDO $pdo, array $state ): bool {
		$payload = self::payload( $state );
		if ( null === $payload ) {
			return false;
		} try {
			$stmt = $pdo->prepare( 'INSERT INTO producer_state (singleton, stage, revision, state_fingerprint, payload, sequence_cursor, ingestion_cursor) VALUES (1, :stage, :revision, :fingerprint, :payload, :sequence, :ingestion)' );
			$stmt->bindValue( ':stage', $state['stage'], PDO::PARAM_STR );
			$stmt->bindValue( ':revision', $state['revision'], PDO::PARAM_INT );
			$stmt->bindValue( ':fingerprint', $state['state_fingerprint'], PDO::PARAM_STR );
			$stmt->bindValue( ':payload', $payload, PDO::PARAM_STR );
			self::bind_nullable_blob( $stmt, ':sequence', $state['sequence_cursor'] );
			self::bind_nullable_blob( $stmt, ':ingestion', $state['ingestion_cursor'] );
			return $stmt->execute() && 1 === $stmt->rowCount();
		} catch ( Throwable $exception ) {
			return false; } }

	/**
	 * Update the spool state with its current revision.
	 *
	 * @param PDO                 $pdo  SQLite connection containing the state row.
	 * @param array<string,mixed> $old  Previously stored spool state.
	 * @param array<string,mixed> $next Replacement spool state.
	 */
	private function update_state( PDO $pdo, array $old, array $next ): bool {
		$payload = self::payload( $next );
		if ( null === $payload ) {
			return false;
		} try {
			$stmt = $pdo->prepare( 'UPDATE producer_state SET stage=:stage, revision=:revision, state_fingerprint=:fingerprint, payload=:payload, sequence_cursor=:sequence, ingestion_cursor=:ingestion WHERE singleton=1 AND revision=:old_revision AND state_fingerprint=:old_fingerprint' );
			$stmt->bindValue( ':stage', $next['stage'], PDO::PARAM_STR );
			$stmt->bindValue( ':revision', $next['revision'], PDO::PARAM_INT );
			$stmt->bindValue( ':fingerprint', $next['state_fingerprint'], PDO::PARAM_STR );
			$stmt->bindValue( ':payload', $payload, PDO::PARAM_STR );
			self::bind_nullable_blob( $stmt, ':sequence', $next['sequence_cursor'] );
			self::bind_nullable_blob( $stmt, ':ingestion', $next['ingestion_cursor'] );
			$stmt->bindValue( ':old_revision', $old['revision'], PDO::PARAM_INT );
			$stmt->bindValue( ':old_fingerprint', $old['state_fingerprint'], PDO::PARAM_STR );
			return $stmt->execute() && 1 === $stmt->rowCount();
		} catch ( Throwable $exception ) {
			return false; } }

	/**
	 * Build the next revision of the spool state.
	 *
	 * @param array<string,mixed> $state Spool-state record.
	 * @return array<string,mixed>|null
	 */
	private function next_state( array $state ): ?array {
		$now = $this->now();
		if ( null === $now || $state['revision'] >= self::MAX_COUNT ) {
			return null;
		}
		$state['previous_revision']          = $state['revision'];
		$state['previous_state_fingerprint'] = $state['state_fingerprint'];
		++$state['revision'];
		$state['updated_at']        = $now;
		$state['state_fingerprint'] = self::fingerprint( $state );
		return null !== $state['state_fingerprint'] && self::valid_state( $state ) ? $state : null; }
	/**
	 * Return the configured clock value when it is a valid timestamp.
	 */
	private function now(): ?string {
		try {
			$now = ( $this->clock )();
		} catch ( Throwable $exception ) {
			return null;
		} return self::valid_timestamp( $now ) ? $now : null; }
	/**
	 * Clear the PHP filesystem stat cache.
	 */
	private function fresh(): void {
		$this->fs( 'clearstatcache', true ); }
	/**
	 * Call a configured native filesystem function.
	 *
	 * @param string $name    Configured filesystem operation name.
	 * @param mixed  ...$args Arguments passed to the selected filesystem operation.
	 * @return mixed Result returned by the selected filesystem operation.
	 */
	private function fs( string $name, mixed ...$args ): mixed {
		return ( $this->filesystem[ $name ] )( ...$args ); }
	/**
	 * Request a directory sync through the configured filesystem operation.
	 *
	 * @param string $path Directory path passed to the sync operation.
	 * @return bool
	 */
	private function fsync_directory( string $path ): bool {
		try {
			return true === $this->fs( 'fsync_directory', $path );
		} catch ( Throwable $exception ) {
			return false; } }

	/**
	 * Read and validate the stored release tombstone.
	 *
	 * @param string $path Path to the release tombstone.
	 * @return array<string,mixed>|null
	 */
	private function read_tombstone( string $path ): ?array {
		$this->fresh();
		$stat = $this->fs( 'lstat', $path );
		if ( false === $stat ) {
			return null;
		} if ( ! self::private_regular_stat( $stat, $this->service_uid ) ) {
			return array();
		} $data = @file_get_contents( $path );
		if ( ! is_string( $data ) || strlen( $data ) > 4096 ) {
			return array();
		} try {
			$value = json_decode( $data, true, 8, JSON_THROW_ON_ERROR );
		} catch ( Throwable $exception ) {
			return array();
		} return is_array( $value ) && self::valid_tombstone( $value ) ? $value : array(); }
	/**
	 * Write the only release receipt through a same-directory temporary file.
	 * A crash can therefore retain either the old complete receipt or the new
	 * complete receipt, never a partially overwritten JSON document.
	 *
	 * @param string              $path      Path at which the tombstone is written.
	 * @param array<string,mixed> $tombstone Tombstone record.
	 */
	private function write_tombstone( string $path, array $tombstone ): bool {
		try {
			$data = json_encode( $tombstone, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR );
		} catch ( Throwable $exception ) {
			return false;
		}

		$temporary = $path . '.next';
		if ( ! $this->remove_stale_generated_file( $temporary ) ) {
			return false;
		}
		$handle = $this->fs( 'fopen', $temporary, 'x+b' );
		if ( false === $handle || ! is_resource( $handle ) ) {
			return false;
		}

		$temporary_stat = false;
		$written        = false;
		try {
			if ( $this->fs( 'chmod', $temporary, 0600 ) ) {
				$temporary_stat = $this->fs( 'lstat', $temporary );
			}
			if ( self::private_regular_stat( $temporary_stat, $this->service_uid ) && self::same_identity( $temporary_stat, $this->fs( 'fstat', $handle ) ) ) {
				$written = fwrite( $handle, $data );
				if ( false === $written || strlen( $data ) !== $written || ! $this->fs( 'fflush', $handle ) || ! $this->fs( 'fsync', $handle ) ) {
					$written = false;
				}
			}
		} finally {
			$this->fs( 'fclose', $handle );
		}

		if ( false === $written || ! self::same_identity( $temporary_stat, $this->fs( 'lstat', $temporary ) ) ) {
			$this->unlink_if_same( $temporary, $temporary_stat );
			return false;
		}
		if ( ! $this->fs( 'rename', $temporary, $path ) || ! $this->fsync_directory( dirname( $path ) ) ) {
			return false;
		}
		$check = $this->read_tombstone( $path );
		return is_array( $check ) && $check === $tombstone;
	}

	/**
	 * Remove a path only when its status matches the expected identity.
	 *
	 * @param string $path     Path considered for removal.
	 * @param mixed  $expected Previously observed status value.
	 * @return void
	 */
	private function unlink_if_same( string $path, mixed $expected ): void {
		if ( is_array( $expected ) && self::same_identity( $expected, $this->fs( 'lstat', $path ) ) ) {
			$this->fs( 'unlink', $path );
		}
	}

	/**
	 * Build an accepted result containing spool state.
	 *
	 * @param array<string,mixed> $state Spool-state record.
	 * @return array<string,mixed>
	 */
	private static function success( array $state ): array {
		return array(
			'state'       => 'ok',
			'reason_code' => 'accepted',
			'progress'    => self::progress( $state ),
		); }
	/**
	 * Build a failure result with an optional state value.
	 *
	 * @param string                   $reason Failure reason code.
	 * @param array<string,mixed>|null $state  Spool-state record.
	 * @return array<string,mixed>
	 */
	private static function failure( string $reason, ?array $state = null ): array {
		$allowed = array( 'accepted', 'invalid_request', 'not_ready', 'not_found', 'conflict', 'quota_exceeded', 'busy', 'malformed_state', 'transient_failure' );
		return array(
			'state'       => 'conflict' === $reason ? 'conflict' : ( in_array( $reason, array( 'invalid_request', 'not_found', 'quota_exceeded', 'malformed_state' ), true ) ? 'failed' : 'unavailable' ),
			'reason_code' => in_array( $reason, $allowed, true ) ? $reason : 'transient_failure',
			'progress'    => is_array( $state ) && self::valid_state( $state ) ? self::progress( $state ) : null,
		); }
	/**
	 * Build a release result from the tombstone.
	 *
	 * @param array<string,mixed> $tombstone Tombstone record.
	 * @return array<string,mixed>
	 */
	private static function released( array $tombstone ): array {
		return array(
			'state'       => 'released',
			'reason_code' => 'accepted',
			'progress'    => array(
				'stage'             => 'released',
				'revision'          => $tombstone['revision'],
				'state_fingerprint' => $tombstone['state_fingerprint'],
				'entry_count'       => $tombstone['entry_count'],
				'byte_count'        => $tombstone['byte_count'],
				'next_ordinal'      => $tombstone['next_ordinal'],
				'spool_revision'    => $tombstone['spool_revision'],
				'created_at'        => $tombstone['created_at'],
				'updated_at'        => $tombstone['updated_at'],
			),
		); }
	/**
	 * Build a spool progress result.
	 *
	 * @param array<string,mixed> $state Spool-state record.
	 * @return array<string,mixed>
	 */
	private static function progress( array $state ): array {
		return array(
			'stage'             => $state['stage'],
			'revision'          => $state['revision'],
			'state_fingerprint' => $state['state_fingerprint'],
			'entry_count'       => $state['entry_count'],
			'byte_count'        => $state['byte_count'],
			'next_ordinal'      => $state['next_ordinal'],
			'spool_revision'    => $state['spool_revision'],
			'created_at'        => $state['created_at'],
			'updated_at'        => $state['updated_at'],
		); }

	/**
	 * Encode the spool state payload.
	 *
	 * @param array<string,mixed> $state Spool-state record.
	 */
	private static function payload( array $state ): ?string {
		$value   = self::redacted_state( $state );
		$encoded = Free_Library_Source_Canonical_JSON::encode( $value );
		return 'accepted' === ( $encoded['state'] ?? null ) ? $encoded['payload'] : null; }
	/**
	 * Build a redacted descriptor for spool state.
	 *
	 * @param array<string,mixed> $state Spool-state record.
	 * @return array<string,mixed>
	 */
	private static function redacted_state( array $state ): array {
		return array(
			'scan_ref'                       => $state['scan_ref'],
			'spool_ref'                      => $state['spool_ref'],
			'source_uuid'                    => $state['source_uuid'],
			'configuration_generation'       => $state['configuration_generation'],
			'directory_fingerprint'          => $state['directory_fingerprint'],
			'directory_identity_fingerprint' => $state['directory_identity_fingerprint'],
			'actor_id'                       => $state['actor_id'],
			'entry_quota'                    => $state['entry_quota'],
			'byte_quota'                     => $state['byte_quota'],
			'spool_revision'                 => $state['spool_revision'],
			'entry_count'                    => $state['entry_count'],
			'byte_count'                     => $state['byte_count'],
			'next_ordinal'                   => $state['next_ordinal'],
			'previous_revision'              => $state['previous_revision'],
			'previous_state_fingerprint'     => $state['previous_state_fingerprint'],
			'sequence_cursor_digest'         => self::cursor_digest( $state['sequence_cursor'] ),
			'sequence_cursor_length'         => self::cursor_length( $state['sequence_cursor'] ),
			'ingestion_cursor_digest'        => self::cursor_digest( $state['ingestion_cursor'] ),
			'ingestion_cursor_length'        => self::cursor_length( $state['ingestion_cursor'] ),
			'sequence_fingerprint'           => $state['sequence_fingerprint'],
			'ingestion_sequence_fingerprint' => $state['ingestion_sequence_fingerprint'],
			'manifest_fingerprint'           => $state['manifest_fingerprint'],
			'created_at'                     => $state['created_at'],
			'updated_at'                     => $state['updated_at'],
		); }
	/**
	 * Compute the fingerprint for a spool-state value.
	 *
	 * @param array<string,mixed> $state Spool-state record.
	 */
	private static function fingerprint( array $state ): ?string {
		$encoded = Free_Library_Source_Canonical_JSON::encode(
			array_merge(
				array(
					'domain'   => 'free-library/private-sqlite-spool-state/v1',
					'stage'    => $state['stage'],
					'revision' => $state['revision'],
				),
				self::redacted_state( $state )
			)
		);
		return 'accepted' === ( $encoded['state'] ?? null ) ? $encoded['fingerprint'] : null; }
	/**
	 * Compute the digest for a non-null cursor.
	 *
	 * @param string|null $cursor Cursor value to digest, or null.
	 * @return string|null
	 */
	private static function cursor_digest( ?string $cursor ): ?string {
		return null === $cursor ? null : hash( 'sha256', 'free-library/private-sqlite-spool-cursor/v1' . "\0" . strlen( $cursor ) . "\0" . $cursor ); }
	/**
	 * Return the byte length of a non-null cursor.
	 *
	 * @param string|null $cursor Cursor value to measure, or null.
	 * @return int|null
	 */
	private static function cursor_length( ?string $cursor ): ?int {
		return null === $cursor ? null : strlen( $cursor ); }
	/**
	 * Bind a nullable value as a blob or SQL null.
	 *
	 * @param PDOStatement $statement Prepared statement receiving the value.
	 * @param string       $parameter Statement parameter name.
	 * @param string|null  $value     Blob value to bind, or null.
	 * @return void
	 */
	private static function bind_nullable_blob( PDOStatement $statement, string $parameter, ?string $value ): void {
		if ( null === $value ) {
			$statement->bindValue( $parameter, null, PDO::PARAM_NULL );
		} else {
			$statement->bindValue( $parameter, $value, PDO::PARAM_LOB ); } }

	/**
	 * Check the identity fields in a spool-state record.
	 *
	 * @param array<string,mixed> $value State value for the release receipt.
	 */
	private static function valid_identity( array $value ): bool {
		return array_keys( $value ) === array( 'scan_ref', 'spool_ref', 'source_uuid', 'configuration_generation', 'directory_fingerprint', 'directory_identity_fingerprint', 'actor_id', 'entry_quota', 'byte_quota', 'spool_revision' ) && self::valid_scan_ref( $value['scan_ref'] ) && self::valid_spool_ref( $value['spool_ref'] ) && self::valid_uuid( $value['source_uuid'] ) && self::valid_positive( $value['configuration_generation'] ) && self::valid_fingerprint( $value['directory_fingerprint'] ) && self::valid_fingerprint( $value['directory_identity_fingerprint'] ) && self::valid_positive( $value['actor_id'] ) && self::valid_positive( $value['entry_quota'] ) && self::valid_positive( $value['byte_quota'] ) && self::valid_positive( $value['spool_revision'] ); }
	/**
	 * Check the shape of a state mutation precondition.
	 *
	 * @param array<string,mixed> $value State value for the release receipt.
	 */
	private static function valid_precondition( array $value ): bool {
		return array_keys( $value ) === array( 'spool_ref', 'revision', 'state_fingerprint', 'actor_id' ) && self::valid_spool_ref( $value['spool_ref'] ) && self::valid_positive( $value['revision'] ) && self::valid_fingerprint( $value['state_fingerprint'] ) && self::valid_positive( $value['actor_id'] ); }
	/**
	 * Compare current state with its expected precondition.
	 *
	 * @param array<string,mixed> $state Spool-state record.
	 * @param array<string,mixed> $precondition Expected spool-state precondition.
	 */
	private static function matches_precondition( array $state, array $precondition ): bool {
		return $state['spool_ref'] === $precondition['spool_ref'] && $state['revision'] === $precondition['revision'] && hash_equals( $state['state_fingerprint'], $precondition['state_fingerprint'] ) && $state['actor_id'] === $precondition['actor_id']; }
	/**
	 * A committed private CAS can be observed by the producer only after its
	 * response was lost. Permit exactly that one predecessor tuple while
	 * returning the current private state for replay.
	 *
	 * @param array<string,mixed> $state Spool-state record.
	 * @param array<string,mixed> $precondition Expected spool-state precondition.
	 */
	private static function matches_previous_precondition( array $state, array $precondition ): bool {
		return null !== $state['previous_revision'] && null !== $state['previous_state_fingerprint'] && $state['spool_ref'] === $precondition['spool_ref'] && $state['previous_revision'] === $precondition['revision'] && hash_equals( $state['previous_state_fingerprint'], $precondition['state_fingerprint'] ) && $state['actor_id'] === $precondition['actor_id']; }
	/**
	 * Compare current and expected filesystem identity fields.
	 *
	 * @param array<string,mixed> $state Spool-state record.
	 * @param array<string,mixed> $identity Expected filesystem identity.
	 */
	private static function identity_matches( array $state, array $identity ): bool {
		foreach ( $identity as $key => $value ) {
			if ( $state[ $key ] !== $value ) {
				return false;
			}
		} return true; }
	/**
	 * Compare two spool-state records.
	 *
	 * @param array<string,mixed> $left First value to compare.
	 * @param array<string,mixed> $right Second value to compare.
	 */
	private static function same_state( array $left, array $right ): bool {
		return self::valid_state( $left ) && self::valid_state( $right ) && hash_equals( $left['state_fingerprint'], $right['state_fingerprint'] ) && $left['revision'] === $right['revision'] && $left === $right; }
	/**
	 * Check the fields of a spool-state record.
	 *
	 * @param array<string,mixed> $state Spool-state record.
	 */
	private static function valid_state( array $state ): bool {
		$keys = array( 'scan_ref', 'spool_ref', 'source_uuid', 'configuration_generation', 'directory_fingerprint', 'directory_identity_fingerprint', 'actor_id', 'entry_quota', 'byte_quota', 'spool_revision', 'stage', 'revision', 'entry_count', 'byte_count', 'next_ordinal', 'previous_revision', 'previous_state_fingerprint', 'sequence_cursor', 'ingestion_cursor', 'sequence_fingerprint', 'ingestion_sequence_fingerprint', 'manifest_fingerprint', 'created_at', 'updated_at', 'state_fingerprint' );
		if ( array_keys( $state ) !== $keys || ! self::valid_identity( array_intersect_key( $state, array_flip( array_slice( $keys, 0, 10 ) ) ) ) || ! in_array( $state['stage'], array( 'created', 'listing', 'listed', 'sequencing', 'manifest_declared', 'ingesting', 'ready', 'released' ), true ) || ! self::valid_positive( $state['revision'] ) || ! self::valid_count( $state['entry_count'] ) || ! self::valid_count( $state['byte_count'] ) || ! self::valid_positive( $state['next_ordinal'] ) || ( null !== $state['previous_revision'] && ( ! self::valid_positive( $state['previous_revision'] ) || $state['previous_revision'] !== $state['revision'] - 1 ) ) || ( null !== $state['previous_state_fingerprint'] && ! self::valid_fingerprint( $state['previous_state_fingerprint'] ) ) || ( 1 === $state['revision'] && ( null !== $state['previous_revision'] || null !== $state['previous_state_fingerprint'] ) ) || ( $state['revision'] > 1 && ( null === $state['previous_revision'] || null === $state['previous_state_fingerprint'] ) ) || ! self::valid_optional_name( $state['sequence_cursor'], self::MAX_NAME_BYTES ) || ! self::valid_optional_name( $state['ingestion_cursor'], self::MAX_NAME_BYTES ) || ! self::valid_optional_fingerprint( $state['sequence_fingerprint'] ) || ! self::valid_optional_fingerprint( $state['ingestion_sequence_fingerprint'] ) || ! self::valid_optional_fingerprint( $state['manifest_fingerprint'] ) || ! self::valid_timestamp( $state['created_at'] ) || ! self::valid_timestamp( $state['updated_at'] ) || ! self::valid_fingerprint( $state['state_fingerprint'] ) ) {
			return false;
		} if ( $state['entry_count'] > $state['entry_quota'] || $state['byte_count'] > $state['byte_quota'] ) {
			return false;
		} if ( in_array( $state['stage'], array( 'created', 'listing', 'listed' ), true ) ) {
			return 1 === $state['next_ordinal'] && null === $state['sequence_cursor'] && null === $state['ingestion_cursor'] && null === $state['sequence_fingerprint'] && null === $state['ingestion_sequence_fingerprint'] && null === $state['manifest_fingerprint'];
		} if ( 'sequencing' === $state['stage'] ) {
			return null !== $state['sequence_fingerprint'] && null !== $state['ingestion_sequence_fingerprint'] && null === $state['ingestion_cursor'] && null === $state['manifest_fingerprint'];
		} if ( in_array( $state['stage'], array( 'manifest_declared', 'ingesting', 'ready' ), true ) ) {
			return null !== $state['sequence_fingerprint'] && null !== $state['ingestion_sequence_fingerprint'] && null !== $state['manifest_fingerprint'] && ( 'ready' !== $state['stage'] || hash_equals( $state['sequence_fingerprint'], $state['ingestion_sequence_fingerprint'] ) );
		} return false; }
	/**
	 * Build tombstone fields from private spool state.
	 *
	 * @param string              $state   Tombstone lifecycle state.
	 * @param array<string,mixed> $private_state Private spool-state record.
	 * @return array<string,mixed>|null
	 */
	private static function tombstone( string $state, array $private_state ): ?array {
		if ( ! in_array( $state, array( 'prepared', 'released' ), true ) || ! self::valid_state( $private_state ) ) {
			return null;
		} $value                        = array(
			'schema_version'                 => self::TOMBSTONE_SCHEMA_VERSION,
			'state'                          => $state,
			'spool_ref'                      => $private_state['spool_ref'],
			'scan_ref'                       => $private_state['scan_ref'],
			'source_uuid'                    => $private_state['source_uuid'],
			'configuration_generation'       => $private_state['configuration_generation'],
			'directory_fingerprint'          => $private_state['directory_fingerprint'],
			'directory_identity_fingerprint' => $private_state['directory_identity_fingerprint'],
			'revision'                       => $private_state['revision'],
			'state_fingerprint'              => $private_state['state_fingerprint'],
			'actor_id'                       => $private_state['actor_id'],
			'entry_quota'                    => $private_state['entry_quota'],
			'byte_quota'                     => $private_state['byte_quota'],
			'entry_count'                    => $private_state['entry_count'],
			'byte_count'                     => $private_state['byte_count'],
			'next_ordinal'                   => $private_state['next_ordinal'],
			'spool_revision'                 => $private_state['spool_revision'],
			'manifest_fingerprint'           => $private_state['manifest_fingerprint'],
			'sequence_fingerprint'           => $private_state['sequence_fingerprint'],
			'ingestion_sequence_fingerprint' => $private_state['ingestion_sequence_fingerprint'],
			'created_at'                     => $private_state['created_at'],
			'updated_at'                     => $private_state['updated_at'],
			'tombstone_fingerprint'          => null,
		);
		$value['tombstone_fingerprint'] = self::tombstone_fingerprint( $value );
		return is_string( $value['tombstone_fingerprint'] ) ? $value : null; }
	/**
	 * Compute a fingerprint for a tombstone value.
	 *
	 * @param array<string,mixed> $value State value for the release receipt.
	 */
	private static function tombstone_fingerprint( array $value ): ?string {
		$copy = $value;
		unset( $copy['tombstone_fingerprint'] );
		$encoded = Free_Library_Source_Canonical_JSON::encode( array_merge( array( 'domain' => 'free-library/private-sqlite-spool-tombstone/v2' ), $copy ) );
		return 'accepted' === ( $encoded['state'] ?? null ) ? $encoded['fingerprint'] : null; }
	/**
	 * Compare a tombstone with a release precondition.
	 *
	 * @param array<string,mixed> $tombstone Tombstone record.
	 * @param array<string,mixed> $precondition Expected spool-state precondition.
	 */
	private static function tombstone_matches( array $tombstone, array $precondition ): bool {
		return $tombstone['spool_ref'] === $precondition['spool_ref'] && $tombstone['revision'] === $precondition['revision'] && hash_equals( $tombstone['state_fingerprint'], $precondition['state_fingerprint'] ) && $tombstone['actor_id'] === $precondition['actor_id']; }
	/**
	 * Build the release receipt fields.
	 *
	 * @param array<string,mixed> $value         State value for the release receipt.
	 * @param string              $release_state Release state recorded in the receipt.
	 * @return array<string,mixed>
	 */
	private static function release_receipt( array $value, string $release_state ): array {
		return array(
			'state'           => 'ok',
			'reason_code'     => 'accepted',
			'release_receipt' => array(
				'schema_version'                 => self::TOMBSTONE_SCHEMA_VERSION,
				'release_state'                  => $release_state,
				'spool_ref'                      => $value['spool_ref'],
				'scan_ref'                       => $value['scan_ref'],
				'source_uuid'                    => $value['source_uuid'],
				'configuration_generation'       => $value['configuration_generation'],
				'directory_fingerprint'          => $value['directory_fingerprint'],
				'directory_identity_fingerprint' => $value['directory_identity_fingerprint'],
				'revision'                       => $value['revision'],
				'state_fingerprint'              => $value['state_fingerprint'],
				'actor_id'                       => $value['actor_id'],
				'entry_quota'                    => $value['entry_quota'],
				'byte_quota'                     => $value['byte_quota'],
				'entry_count'                    => $value['entry_count'],
				'byte_count'                     => $value['byte_count'],
				'next_ordinal'                   => $value['next_ordinal'],
				'spool_revision'                 => $value['spool_revision'],
				'manifest_fingerprint'           => $value['manifest_fingerprint'],
				'sequence_fingerprint'           => $value['sequence_fingerprint'],
				'ingestion_sequence_fingerprint' => $value['ingestion_sequence_fingerprint'],
				'created_at'                     => $value['created_at'],
				'updated_at'                     => $value['updated_at'],
				'tombstone_fingerprint'          => $value['tombstone_fingerprint'] ?? null,
			),
		);
	}
	/**
	 * Check the fields of a tombstone record.
	 *
	 * @param array<string,mixed> $value State value for the release receipt.
	 */
	private static function valid_tombstone( array $value ): bool {
		$keys = array( 'schema_version', 'state', 'spool_ref', 'scan_ref', 'source_uuid', 'configuration_generation', 'directory_fingerprint', 'directory_identity_fingerprint', 'revision', 'state_fingerprint', 'actor_id', 'entry_quota', 'byte_quota', 'entry_count', 'byte_count', 'next_ordinal', 'spool_revision', 'manifest_fingerprint', 'sequence_fingerprint', 'ingestion_sequence_fingerprint', 'created_at', 'updated_at', 'tombstone_fingerprint' );
		return array_keys( $value ) === $keys && self::TOMBSTONE_SCHEMA_VERSION === $value['schema_version'] && in_array( $value['state'], array( 'prepared', 'released' ), true ) && self::valid_spool_ref( $value['spool_ref'] ) && self::valid_scan_ref( $value['scan_ref'] ) && self::valid_uuid( $value['source_uuid'] ) && self::valid_positive( $value['configuration_generation'] ) && self::valid_fingerprint( $value['directory_fingerprint'] ) && self::valid_fingerprint( $value['directory_identity_fingerprint'] ) && self::valid_positive( $value['revision'] ) && self::valid_fingerprint( $value['state_fingerprint'] ) && self::valid_positive( $value['actor_id'] ) && self::valid_positive( $value['entry_quota'] ) && self::valid_positive( $value['byte_quota'] ) && self::valid_count( $value['entry_count'] ) && self::valid_count( $value['byte_count'] ) && $value['entry_count'] <= $value['entry_quota'] && $value['byte_count'] <= $value['byte_quota'] && self::valid_positive( $value['next_ordinal'] ) && self::valid_positive( $value['spool_revision'] ) && self::valid_fingerprint( $value['manifest_fingerprint'] ) && self::valid_fingerprint( $value['sequence_fingerprint'] ) && self::valid_fingerprint( $value['ingestion_sequence_fingerprint'] ) && hash_equals( $value['sequence_fingerprint'], $value['ingestion_sequence_fingerprint'] ) && self::valid_timestamp( $value['created_at'] ) && self::valid_timestamp( $value['updated_at'] ) && self::valid_fingerprint( $value['tombstone_fingerprint'] ) && hash_equals( $value['tombstone_fingerprint'], (string) self::tombstone_fingerprint( $value ) ); }
	/**
	 * Inspect mount information for a supported local filesystem type.
	 *
	 * @param string $path Path whose mount entry is checked.
	 * @return bool
	 */
	private static function native_local_filesystem( string $path ): bool {
		if ( ! is_readable( '/proc/self/mountinfo' ) ) {
			return false;
		} $data = @file_get_contents( '/proc/self/mountinfo' );
		if ( ! is_string( $data ) ) {
			return false;
		} $best = null;
		foreach ( explode( "\n", $data ) as $line ) {
			$parts = explode( ' - ', $line, 2 );
			if ( 2 !== count( $parts ) ) {
				continue;
			} $left = explode( ' ', $parts[0] );
			$right  = explode( ' ', $parts[1] );
			if ( count( $left ) < 5 ) {
				continue;
			} $mount = str_replace( '\\040', ' ', $left[4] );
			if ( ( $path === $mount || 0 === strpos( $path, rtrim( $mount, '/' ) . '/' ) ) && ( null === $best || strlen( $mount ) > strlen( $best['mount'] ) ) ) {
				$best = array(
					'mount' => $mount,
					'type'  => $right[0],
				);
			}
		} return is_array( $best ) && in_array( $best['type'], array( 'ext2', 'ext3', 'ext4', 'xfs', 'btrfs', 'zfs' ), true ); }
	/**
	 * Check absolute path syntax for the local spool boundary.
	 *
	 * @param string $path Path value to validate.
	 * @return bool
	 */
	private static function valid_absolute_path( string $path ): bool {
		if ( '' === $path || strlen( $path ) > self::MAX_PATH_BYTES || '/' !== $path[0] || '/' === substr( $path, -1 ) || 1 !== preg_match( '//u', $path ) || 1 === preg_match( '/[\x00-\x1f\x7f\\\\]/', $path ) || false !== strpos( $path, '://' ) ) {
			return false;
		}
		$components = explode( '/', substr( $path, 1 ) );
		foreach ( $components as $component ) {
			if ( '' === $component || '.' === $component || '..' === $component ) {
				return false;
			}
		}
		return true;
	}
	/**
	 * Check a non-empty entry name against its byte limit.
	 *
	 * @param mixed $value Raw entry-name value.
	 * @param int   $limit Maximum allowed name length in bytes.
	 * @return bool
	 */
	private static function valid_name( mixed $value, int $limit ): bool {
		return is_string( $value ) && '' !== $value && strlen( $value ) <= $limit && false === strpos( $value, "\0" ) && false === strpos( $value, '/' ); }
	/**
	 * Accept null or a valid entry name.
	 *
	 * @param mixed $value Optional raw entry-name value.
	 * @param int   $limit Maximum allowed name length in bytes.
	 * @return bool
	 */
	private static function valid_optional_name( mixed $value, int $limit ): bool {
		return null === $value || self::valid_name( $value, $limit ); }
	/**
	 * Check scan-reference syntax.
	 *
	 * @param mixed $value Candidate scan-reference value.
	 * @return bool
	 */
	private static function valid_scan_ref( mixed $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 191 && 1 === preg_match( '/^scan_v1_[A-Za-z0-9_-]{8,183}$/D', $value ); }
	/**
	 * Check spool-reference syntax.
	 *
	 * @param mixed $value Candidate spool-reference value.
	 * @return bool
	 */
	private static function valid_spool_ref( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^spool_v1_[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value ); }
	/**
	 * Check the UUID syntax used by the spool contract.
	 *
	 * @param mixed $value Candidate UUID value.
	 * @return bool
	 */
	private static function valid_uuid( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value ); }
	/**
	 * Check the hexadecimal fingerprint syntax.
	 *
	 * @param mixed $value Candidate fingerprint value.
	 * @return bool
	 */
	private static function valid_fingerprint( mixed $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value ); }
	/**
	 * Accept null or a valid fingerprint.
	 *
	 * @param mixed $value Optional candidate fingerprint value.
	 * @return bool
	 */
	private static function valid_optional_fingerprint( mixed $value ): bool {
		return null === $value || self::valid_fingerprint( $value ); }
	/**
	 * Check a positive count within the contract limit.
	 *
	 * @param mixed $value Candidate count value.
	 * @return bool
	 */
	private static function valid_positive( mixed $value ): bool {
		return is_int( $value ) && $value > 0 && $value <= self::MAX_COUNT; }
	/**
	 * Check a non-negative count within the contract limit.
	 *
	 * @param mixed $value Candidate count value.
	 * @return bool
	 */
	private static function valid_count( mixed $value ): bool {
		return is_int( $value ) && $value >= 0 && $value <= self::MAX_COUNT; }
	/**
	 * Check the UTC timestamp format and value.
	 *
	 * @param mixed $value Candidate timestamp value.
	 * @return bool
	 */
	private static function valid_timestamp( mixed $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return false;
		} $date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		$errors = DateTimeImmutable::getLastErrors();
		return false !== $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( 'Y-m-d H:i:s' ) === $value; }
	/**
	 * Check whether filesystem status identifies a symbolic link.
	 *
	 * @param array<string,mixed> $stat Filesystem status array to check.
	 */
	private static function is_link( array $stat ): bool {
		return 0120000 === ( (int) $stat['mode'] & 0170000 ); }
	/**
	 * Check whether status describes a non-link directory.
	 *
	 * @param mixed $stat Filesystem status value to check.
	 * @return bool
	 */
	private static function directory_stat( mixed $stat ): bool {
		return is_array( $stat ) && isset( $stat['mode'] ) && is_int( $stat['mode'] ) && ! self::is_link( $stat ) && 0040000 === ( $stat['mode'] & 0170000 ); }
	/**
	 * Check directory type, owner, and mode in a status value.
	 *
	 * @param mixed $stat Filesystem status value to check.
	 * @param int   $uid  Expected service user ID.
	 * @return bool
	 */
	private static function private_directory_stat( mixed $stat, int $uid ): bool {
		return is_array( $stat ) && ! self::is_link( $stat ) && 0040000 === ( (int) $stat['mode'] & 0170000 ) && (int) $stat['uid'] === $uid && 0700 === ( (int) $stat['mode'] & 0777 ); }
	/**
	 * Check regular-file type, owner, and mode in a status value.
	 *
	 * @param mixed $stat Filesystem status value to check.
	 * @param int   $uid  Expected service user ID.
	 * @return bool
	 */
	private static function private_regular_stat( mixed $stat, int $uid ): bool {
		return is_array( $stat ) && ! self::is_link( $stat ) && 0100000 === ( (int) $stat['mode'] & 0170000 ) && (int) $stat['uid'] === $uid && 0600 === ( (int) $stat['mode'] & 0777 ); }
	/**
	 * Compare filesystem identity fields.
	 *
	 * @param mixed $left First value to compare.
	 * @param mixed $right Second value to compare.
	 */
	private static function same_identity( mixed $left, mixed $right ): bool {
		return is_array( $left ) && is_array( $right ) && isset( $left['dev'], $left['ino'], $right['dev'], $right['ino'] ) && (int) $left['dev'] === (int) $right['dev'] && (int) $left['ino'] === (int) $right['ino']; }
}

<?php
/**
 * Detached orchestration for the supported Linux/SQLite/GNU-find spool path.
 *
 * It is intentionally require-only.  A future trusted composition supplies
 * deployment configuration and calls it; this declaration creates no hook,
 * option, route, job, source, or policy path by itself.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Ordered_Spool_Producer' ) ) {
	require_once __DIR__ . '/interface-free-library-ordered-spool-producer.php';
}
if ( ! class_exists( 'Free_Library_Ordered_Spool_Producer_Contract' ) ) {
	require_once __DIR__ . '/class-free-library-ordered-spool-producer-contract.php';
}
if ( ! class_exists( 'Free_Library_Source_Scan_Spool_Store' ) ) {
	require_once __DIR__ . '/class-free-library-source-scan-spool-store.php';
}
if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}
if ( ! class_exists( 'Free_Library_Source_Scan_Store' ) ) {
	require_once __DIR__ . '/class-free-library-source-scan-store.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Spool_Binding' ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-spool-binding.php';
}

/**
 * Implements the detached Linux/SQLite/GNU-find spool producer.
 *
 * @package FreeLibrary
 */
final class Free_Library_Linux_Sqlite_Find_Producer implements Free_Library_Ordered_Spool_Producer {
	const KIND      = 'linux_sqlite_find';
	const VERSION   = 1;
	const MAX_COUNT = 9007199254740991;

	/**
	 * Producer deployment configuration.
	 *
	 * @var array<string,mixed>
	 */
	private $config;
	/**
	 * Allowlist boundary object.
	 *
	 * @var object
	 */
	private $allowlist;
	/**
	 * Ordered spool store object.
	 *
	 * @var object
	 */
	private $store;
	/**
	 * Scan store object.
	 *
	 * @var object
	 */
	private $scan_store;
	/**
	 * Private producer state object.
	 *
	 * @var object
	 */
	private $private_state;
	/**
	 * Runner dependency object.
	 *
	 * @var object
	 */
	private $runner;
	/**
	 * Injected native function callables.
	 *
	 * @var array<string,callable>
	 */
	private $native;

	/**
	 * Validate dependencies and store the producer configuration.
	 *
	 * @param array<string,mixed>     $config Exact inert deployment configuration.
	 * @param object                  $allowlist Allowlist boundary object.
	 * @param object                  $store Ordered spool store object.
	 * @param object                  $scan_store Scan store object.
	 * @param object                  $private_state Private producer state object.
	 * @param object                  $runner Runner dependency object.
	 * @param array<int|string,mixed> $native Read-only native seams for tests.
	 * @throws InvalidArgumentException If configuration or required dependency methods are invalid.
	 */
	public function __construct( array $config, object $allowlist, object $store, object $scan_store, object $private_state, object $runner, array $native = array() ) {
		if ( ! self::valid_config( $config ) || ! self::has_methods( $allowlist, array( 'probe', 'resolve_directory' ) ) || ! self::has_methods( $store, array( 'create', 'inspect', 'prepare_manifest', 'declare_manifest', 'append_ordered_batch', 'mark_ready' ) ) || ! self::has_methods( $scan_store, array( 'inspect_session' ) ) || ! self::has_methods( $private_state, array( 'readiness', 'create', 'inspect', 'inspect_for_producer', 'inspect_release_for_producer', 'restart_listing', 'append_listing_names', 'complete_listing', 'begin_sequencing', 'sequence_page', 'checkpoint_sequence', 'checkpoint_manifest', 'begin_ingestion', 'ingestion_page', 'checkpoint_ingestion', 'mark_ready', 'release' ) ) || ! self::has_methods( $runner, array( 'run' ) ) ) {
			throw new InvalidArgumentException( 'Invalid Linux SQLite find producer configuration.' );
		}
		$defaults = array(
			'php_uname'       => 'php_uname',
			'function_exists' => 'function_exists',
			'posix_geteuid'   => 'posix_geteuid',
			'is_writable'     => 'is_writable',
			'is_executable'   => 'is_executable',
			'clearstatcache'  => 'clearstatcache',
			'lstat'           => static function ( string $path ) {
				return @lstat( $path );
			},
			'hash_file'       => static function ( string $path ) {
				return @hash_file( 'sha256', $path );
			},
		);
		foreach ( $native as $name => $callable ) {
			if ( ! is_string( $name ) || ! array_key_exists( $name, $defaults ) || ! is_callable( $callable ) ) {
				throw new InvalidArgumentException( 'Invalid Linux SQLite find producer native boundary.' );
			}
			$defaults[ $name ] = $callable;
		}
		$this->config        = $config;
		$this->allowlist     = $allowlist;
		$this->store         = $store;
		$this->scan_store    = $scan_store;
		$this->private_state = $private_state;
		$this->runner        = $runner;
		$this->native        = $defaults;
	}

	/**
	 * Return the producer identity and contract version.
	 *
	 * @return array{producer_kind:string,producer_contract_version:int}
	 */
	public function descriptor(): array {
		return array(
			'producer_kind'             => self::KIND,
			'producer_contract_version' => self::VERSION,
		);
	}

	/**
	 * Return the result of the producer capability check.
	 *
	 * @return array<string,mixed>
	 */
	public function readiness(): array {
		$reason = $this->capability_reason();
		return 'accepted' === $reason ? $this->result( 'ready', 'accepted' ) : $this->result( 'unavailable', $reason );
	}

	/**
	 * Advance the producer using a command array.
	 *
	 * @param array<array-key,mixed> $command Validated advance command array.
	 * @return array<string,mixed>
	 */
	public function advance( array $command ): array {
		if ( ! Free_Library_Ordered_Spool_Producer_Contract::validate_advance_command( $command ) || $command['entry_quota'] > $this->config['max_entries'] || $command['byte_quota'] > $this->config['max_bytes'] ) {
			return $this->result( 'failed', 'invalid_request' );
		}
		try {
			$capability = $this->capability_reason();
			if ( 'accepted' !== $capability ) {
				return $this->result( 'unavailable', $capability );
			}
			$directory = $this->directory( $command['directory_locator'] );
			if ( null === $directory ) {
				return $this->result( 'unavailable', 'not_ready' );
			}
			return null === $command['spool_ref'] ? $this->initial( $command, $directory ) : $this->resumed( $command, $directory );
		} catch ( Throwable $exception ) {
			return $this->result( 'failed', 'transient_failure' );
		}
	}

	/**
	 * Release the producer using a command array.
	 *
	 * @param array<array-key,mixed> $command Validated release command array.
	 * @return array<string,mixed>
	 */
	public function release( array $command ): array {
		if ( ! Free_Library_Ordered_Spool_Producer_Contract::validate_release_command( $command ) ) {
			return $this->result( 'failed', 'invalid_request' );
		}
		try {
			$private_ready = $this->private_state->readiness( $this->config['public_roots'] );
			if ( ! is_array( $private_ready ) || 'ready' !== ( $private_ready['state'] ?? null ) || 'accepted' !== ( $private_ready['reason_code'] ?? null ) ) {
				return $this->result( 'unavailable', is_array( $private_ready ) && 'unsupported_environment' === ( $private_ready['reason_code'] ?? null ) ? 'unsupported_environment' : 'not_ready' );
			}
			$inspection = $this->store->inspect(
				array(
					'schema_version' => 1,
					'spool_ref'      => $command['spool_ref'],
				)
			);
			if ( ! $this->store_success( $inspection ) ) {
				return $this->component( $inspection );
			}
			$store = $inspection['spool'];
			if ( self::KIND !== $store['producer_kind'] || 1 !== $store['producer_contract_version'] || ! in_array( $store['lifecycle_state'], array( 'ready', 'purged' ), true ) ) {
				return $this->result( 'conflict', 'conflict', $store );
			}
			$precondition = array(
				'spool_ref'         => $command['spool_ref'],
				'revision'          => $command['producer_revision'],
				'state_fingerprint' => $command['producer_fingerprint'],
				'actor_id'          => $command['actor_id'],
			);
			$receipt      = $this->release_receipt( $precondition );
			if ( null === $receipt || ! $this->release_associated( $store, $receipt, $command ) ) {
				return $this->result( 'conflict', 'conflict', $store );
			}
			$released = $this->private_state->release(
				array(
					'spool_ref'         => $command['spool_ref'],
					'revision'          => $command['producer_revision'],
					'state_fingerprint' => $command['producer_fingerprint'],
					'actor_id'          => $command['actor_id'],
				)
			);
			if ( 'released' === ( $released['state'] ?? null ) && 'accepted' === ( $released['reason_code'] ?? null ) && is_array( $released['progress'] ?? null ) ) {
				$receipt = $this->release_receipt( $precondition );
				if ( null !== $receipt && 'released' === ( $receipt['release_state'] ?? null ) && $this->release_associated( $store, $receipt, $command ) ) {
					return $this->result( 'released', 'accepted', $store, $released['progress'] );
				}
				return $this->result( 'conflict', 'conflict', $store, $released['progress'] );
			}
			return $this->component( $released, $store );
		} catch ( Throwable $exception ) {
			return $this->result( 'failed', 'transient_failure' );
		}
	}

	/**
	 * Start producer state from a command without a spool reference.
	 *
	 * @param array<string,mixed> $command Command values used for the initial operation.
	 * @param array<string,mixed> $directory Resolved directory values for the operation.
	 * @return array<string,mixed>
	 */
	private function initial( array $command, array $directory ): array {
		if ( ! $this->authority( $command['scan_ref'], $directory ) ) {
			return $this->result( 'conflict', 'conflict' );
		}
		$created = $this->store->create(
			array(
				'schema_version'                 => 1,
				'scan_ref'                       => $command['scan_ref'],
				'directory_fingerprint'          => $directory['fingerprint'],
				'directory_identity_fingerprint' => $directory['identity_fingerprint'],
				'producer_kind'                  => self::KIND,
				'producer_contract_version'      => 1,
				'entry_quota'                    => $command['entry_quota'],
				'byte_quota'                     => $command['byte_quota'],
				'actor_id'                       => $command['actor_id'],
			)
		);
		if ( ! $this->store_success( $created ) ) {
			return $this->component( $created );
		}
		$spool = $created['spool'];
		if ( ! $this->create_associated( $spool, $command, $directory ) ) {
			return $this->result( 'conflict', 'conflict', $spool );
		}
		$existing = $this->private_state->inspect( $spool['spool_ref'] );
		if ( $this->private_success( $existing ) ) {
			$full = $this->reload( $spool['spool_ref'], $command['actor_id'], $existing['progress'] );
			if ( null === $full || ! $this->identity_matches( $full, $command, $directory ) || ! $this->associated( $spool, $full ) ) {
				return $this->result( 'conflict', 'conflict', $spool, is_array( $existing['progress'] ?? null ) ? $existing['progress'] : null );
			}
			// An all-null retry has not published any existing private tuple. Return
			// the exact recovered state before it can authorize a canonical mutation.
			return $this->publish_recovered( $spool, $full );
		}
		if ( ! is_array( $existing ) || 'not_found' !== ( $existing['reason_code'] ?? null ) || ! $this->pristine_spool( $spool, $command, $directory ) ) {
			return $this->component( $existing, $spool );
		}
		$identity = array(
			'scan_ref'                       => $command['scan_ref'],
			'spool_ref'                      => $spool['spool_ref'],
			'source_uuid'                    => $this->config['source_uuid'],
			'configuration_generation'       => $this->config['configuration_generation'],
			'directory_fingerprint'          => $directory['fingerprint'],
			'directory_identity_fingerprint' => $directory['identity_fingerprint'],
			'actor_id'                       => $command['actor_id'],
			'entry_quota'                    => $command['entry_quota'],
			'byte_quota'                     => $command['byte_quota'],
			'spool_revision'                 => $spool['revision'],
		);
		$private  = $this->private_state->create( $identity );
		if ( ! $this->private_success( $private ) ) {
			return $this->component( $private, $spool );
		}
		$full = $this->reload( $spool['spool_ref'], $command['actor_id'], $private['progress'] );
		return null === $full ? $this->result( 'failed', 'malformed_state', $spool, $private['progress'] ) : $this->advance_state( $spool, $full, $directory, $command['step_limit'] );
	}

	/**
	 * Continue a command using the supplied spool reference.
	 *
	 * @param array<string,mixed> $command Command values used to resume the operation.
	 * @param array<string,mixed> $directory Resolved directory values for the operation.
	 * @return array<string,mixed>
	 */
	private function resumed( array $command, array $directory ): array {
		$full = $this->trusted( $command );
		if ( null === $full ) {
			return $this->result( 'conflict', 'conflict' );
		}
		$recovered  = $full['revision'] !== $command['producer_revision'] || ! hash_equals( $full['state_fingerprint'], $command['producer_fingerprint'] );
		$inspection = $this->store->inspect(
			array(
				'schema_version' => 1,
				'spool_ref'      => $command['spool_ref'],
			)
		);
		if ( ! $this->store_success( $inspection ) ) {
			return $this->component( $inspection, null, $this->progress( $full ) );
		}
		$spool = $inspection['spool'];
		if ( ! $this->identity_matches( $full, $command, $directory ) || ! $this->associated( $spool, $full ) ) {
			return $this->result( 'conflict', 'conflict', $spool, $this->progress( $full ) );
		}
		if ( $recovered ) {
			// `inspect_for_producer()` accepts exactly one predecessor tuple so a
			// committed private CAS can survive a lost response. Publish the current
			// tuple first; consuming it here would make a second lost response two
			// revisions stale and could mutate the canonical spool without authority.
			return $this->publish_recovered( $spool, $full );
		}
		return $this->advance_state( $spool, $full, $directory, $command['step_limit'] );
	}

	/**
	 * Build a result from recovered producer state.
	 *
	 * @param array<string,mixed> $spool Spool values associated with the recovered state.
	 * @param array<string,mixed> $state Recovered private-state values.
	 * @return array<string,mixed>
	 */
	private function publish_recovered( array $spool, array $state ): array {
		if ( 'ready' !== $state['stage'] ) {
			return $this->result( 'progress', 'accepted', $spool, $this->progress( $state ) );
		}
		return ( $this->ready_readback( $spool, $state ) || $this->ready_replay_readback( $spool, $state ) ) && $spool['created_by'] === $state['actor_id']
			? $this->result( 'ready', 'accepted', $spool, $this->progress( $state ) )
			: $this->result( 'conflict', 'conflict', $spool, $this->progress( $state ) );
	}

	/**
	 * Apply producer work for the current state.
	 *
	 * @param array<string,mixed> $spool Spool values used for the current step.
	 * @param array<string,mixed> $state Current private-state values.
	 * @param array<string,mixed> $directory Resolved directory values used by this step.
	 * @param int                 $steps Number of producer steps to process.
	 * @return array<string,mixed>
	 */
	private function advance_state( array $spool, array $state, array $directory, int $steps ): array {
		if ( ! $this->authority( $state['scan_ref'], $directory ) || ! $this->same_directory( $directory, $spool ) ) {
			return $this->result( 'conflict', 'conflict', $spool, $this->progress( $state ) );
		}
		if ( 'ready' === $state['stage'] ) {
			return ( $this->ready_readback( $spool, $state ) || $this->ready_replay_readback( $spool, $state ) ) && $spool['created_by'] === $state['actor_id'] ? $this->result( 'ready', 'accepted', $spool, $this->progress( $state ) ) : $this->result( 'conflict', 'conflict', $spool, $this->progress( $state ) );
		}
		if ( in_array( $state['stage'], array( 'created', 'listing' ), true ) ) {
			return $this->listing( $spool, $state, $directory );
		}
		if ( 'listed' === $state['stage'] ) {
			if ( ! $this->authority( $state['scan_ref'], $directory ) || ! $this->same_directory( $directory, $spool ) ) {
				return $this->result( 'conflict', 'conflict', $spool, $this->progress( $state ) );
			}
			$seed = $this->store->prepare_manifest(
				array(
					'schema_version'       => 1,
					'spool_ref'            => $spool['spool_ref'],
					'revision'             => $spool['revision'],
					'expected_entry_count' => $state['entry_count'],
					'expected_byte_count'  => $state['byte_count'],
				)
			);
			if ( ! $this->seed_success( $seed, $spool, $state ) ) {
				return $this->component( $seed, $spool, $this->progress( $state ) );
			}
			$next = $this->private_state->begin_sequencing( $this->precondition( $state ), $seed['manifest_seed']['initial_sequence_fingerprint'] );
			if ( ! $this->private_success( $next ) ) {
				return $this->component( $next, $spool, $this->progress( $state ) );
			}
			$state = $this->reload( $state['spool_ref'], $state['actor_id'], $next['progress'] );
			if ( null === $state ) {
				return $this->result( 'failed', 'malformed_state', $spool, $next['progress'] );
			}
			// Do not consume a private CAS in the same call that created and
			// published it. The caller must receive this exact tuple before the
			// first canonical manifest mutation can begin.
			return $this->result( 'progress', 'accepted', $spool, $this->progress( $state ) );
		}
		if ( 'sequencing' === $state['stage'] ) {
			return $this->sequence( $spool, $state, $directory, $steps );
		}
		if ( 'manifest_declared' === $state['stage'] ) {
			$next = $this->private_state->begin_ingestion( $this->precondition( $state ) );
			if ( ! $this->private_success( $next ) ) {
				return $this->component( $next, $spool, $this->progress( $state ) );
			}
			$state = $this->reload( $state['spool_ref'], $state['actor_id'], $next['progress'] );
			if ( null === $state ) {
				return $this->result( 'failed', 'malformed_state', $spool, $next['progress'] );
			}
			// Publish the new private CAS before the first store append.  Otherwise
			// an append that commits while its private checkpoint is lost has no
			// command tuple the caller can safely replay.
			return $this->result( 'progress', 'accepted', $spool, $this->progress( $state ) );
		}
		return 'ingesting' === $state['stage'] ? $this->ingest( $spool, $state, $directory, $steps ) : $this->result( 'failed', 'malformed_state', $spool, $this->progress( $state ) );
	}

	/**
	 * Run the configured listing step for the supplied spool state.
	 *
	 * @param array<string,mixed> $spool Spool values used for the listing step.
	 * @param array<string,mixed> $state Current private-state values.
	 * @param array<string,mixed> $directory Resolved directory values used by this step.
	 * @return array<string,mixed>
	 */
	private function listing( array $spool, array $state, array $directory ): array {
		if ( ! $this->authority( $state['scan_ref'], $directory ) ) {
			return $this->result( 'conflict', 'conflict', $spool, $this->progress( $state ) );
		}
		if ( ! $this->attest_find() ) {
			return $this->result( 'unavailable', 'not_ready', $spool, $this->progress( $state ) );
		}
		$reset = $this->private_state->restart_listing( $this->precondition( $state ) );
		if ( ! $this->private_success( $reset ) ) {
			return $this->component( $reset, $spool, $this->progress( $state ) );
		}
		$current = $this->reload( $state['spool_ref'], $state['actor_id'], $reset['progress'] );
		if ( null === $current ) {
			return $this->result( 'failed', 'malformed_state', $spool, $reset['progress'] );
		}
		$private = $this->private_state;
		$self    = $this;
		$run     = $this->runner->run(
			$this->config['find_path'],
			$directory['path'],
			static function ( array $names ) use ( $private, $self, &$current ): void {
				foreach ( $names as $name ) {
					if ( ! is_string( $name ) || strlen( $name ) > $self->config['max_name_bytes'] ) {
						throw new RuntimeException( 'Listing name exceeds deployment ceiling.' );
					}
				}
				$next = $private->append_listing_names( $self->precondition( $current ), $names );
				if ( 'ok' !== ( $next['state'] ?? null ) || 'accepted' !== ( $next['reason_code'] ?? null ) || ! is_array( $next['progress'] ?? null ) ) {
					throw new RuntimeException( 'Private listing append failed.' );
				}
				$current = $self->reload( $current['spool_ref'], $current['actor_id'], $next['progress'] );
				if ( null === $current ) {
					throw new RuntimeException( 'Private listing state readback failed.' );
				}
			}
		);
		if ( ! $this->runner_success( $run, $current ) ) {
			return $this->runner_failure( $run, $spool, $current );
		}
		if ( ! $this->attest_find() || ! $this->authority( $current['scan_ref'], $directory ) || ! $this->same_directory( $directory, $spool ) ) {
			return $this->result( 'conflict', 'conflict', $spool, $this->progress( $current ) );
		}
		$done = $this->private_state->complete_listing( $this->precondition( $current ) );
		return $this->private_success( $done ) ? $this->result( 'progress', 'accepted', $spool, $done['progress'] ) : $this->component( $done, $spool, $this->progress( $current ) );
	}

	/**
	 * Process a sequence page for the supplied spool state.
	 *
	 * @param array<string,mixed> $spool Spool values used for the sequence step.
	 * @param array<string,mixed> $state Current private-state values.
	 * @param array<string,mixed> $directory Resolved directory values used by this step.
	 * @param int                 $steps Number of producer steps to process.
	 * @return array<string,mixed>
	 */
	private function sequence( array $spool, array $state, array $directory, int $steps ): array {
		for ( $i = 0; $i < $steps; ++$i ) {
			if ( ! $this->authority( $state['scan_ref'], $directory ) || ! $this->same_directory( $directory, $spool ) ) {
				return $this->result( 'conflict', 'conflict', $spool, $this->progress( $state ) );
			}
			$page = $this->private_state->sequence_page( $this->precondition( $state ) );
			if ( ! $this->page_success( $page ) ) {
				return $this->component( $page, $spool, $this->progress( $state ) );
			}
			if ( array() === $page['names'] ) {
				if ( ! $this->authority( $state['scan_ref'], $directory ) || ! $this->same_directory( $directory, $spool ) ) {
					return $this->result( 'conflict', 'conflict', $spool, $this->progress( $state ) );
				}
				$declared = $this->store->declare_manifest(
					array(
						'schema_version'             => 1,
						'spool_ref'                  => $spool['spool_ref'],
						'revision'                   => $state['spool_revision'],
						'expected_entry_count'       => $state['entry_count'],
						'expected_byte_count'        => $state['byte_count'],
						'final_sequence_fingerprint' => $state['sequence_fingerprint'],
						'actor_id'                   => $state['actor_id'],
					)
				);
				if ( ! $this->store_success( $declared ) || ! $this->declared_readback( $declared['spool'], $state ) ) {
					return $this->component( $declared, $spool, $this->progress( $state ) );
				}
				$next = $this->private_state->checkpoint_manifest( $this->precondition( $state ), $declared['spool']['revision'], $declared['spool']['manifest_fingerprint'] );
				return $this->private_success( $next ) ? $this->result( 'progress', 'accepted', $declared['spool'], $next['progress'] ) : $this->component( $next, $declared['spool'], $this->progress( $state ) );
			}
			$sequence = $this->sequence_after( $state['sequence_fingerprint'], $spool['spool_ref'], $state['next_ordinal'], $page['names'] );
			if ( null === $sequence ) {
				return $this->result( 'failed', 'malformed_state', $spool, $this->progress( $state ) );
			}
			$next = $this->private_state->checkpoint_sequence( $this->precondition( $state ), $page['names'][ count( $page['names'] ) - 1 ], $state['next_ordinal'] + count( $page['names'] ), $sequence );
			if ( ! $this->private_success( $next ) ) {
				return $this->component( $next, $spool, $this->progress( $state ) );
			}
			$state = $this->reload( $state['spool_ref'], $state['actor_id'], $next['progress'] );
			if ( null === $state ) {
				return $this->result( 'failed', 'malformed_state', $spool, $next['progress'] );
			}
			// A successful private checkpoint is not published until this method
			// returns. Stop before another page or manifest declaration.
			return $this->result( 'progress', 'accepted', $spool, $this->progress( $state ) );
		}
		return $this->result( 'progress', 'accepted', $spool, $this->progress( $state ) );
	}

	/**
	 * Process an ingestion page for the supplied spool state.
	 *
	 * @param array<string,mixed> $spool Spool values used for the ingestion step.
	 * @param array<string,mixed> $state Current private-state values.
	 * @param array<string,mixed> $directory Resolved directory values used by this step.
	 * @param int                 $steps Number of producer steps to process.
	 * @return array<string,mixed>
	 */
	private function ingest( array $spool, array $state, array $directory, int $steps ): array {
		for ( $i = 0; $i < $steps; ++$i ) {
			if ( ! $this->authority( $state['scan_ref'], $directory ) || ! $this->same_directory( $directory, $spool ) ) {
				return $this->result( 'conflict', 'conflict', $spool, $this->progress( $state ) );
			}
			$page = $this->private_state->ingestion_page( $this->precondition( $state ) );
			if ( ! $this->page_success( $page ) ) {
				return $this->component( $page, $spool, $this->progress( $state ) );
			}
			if ( array() === $page['names'] ) {
				if ( ! $this->authority( $state['scan_ref'], $directory ) || ! $this->same_directory( $directory, $spool ) ) {
					return $this->result( 'conflict', 'conflict', $spool, $this->progress( $state ) );
				}
				$ready = $this->store->mark_ready(
					array(
						'schema_version'             => 1,
						'spool_ref'                  => $spool['spool_ref'],
						'revision'                   => $state['spool_revision'],
						'manifest_fingerprint'       => $state['manifest_fingerprint'],
						'final_sequence_fingerprint' => $state['sequence_fingerprint'],
						'actor_id'                   => $state['actor_id'],
					)
				);
				if ( ! $this->store_success( $ready ) || ! $this->ready_readback( $ready['spool'], $state ) ) {
					return $this->component( $ready, $spool, $this->progress( $state ) );
				}
				$next = $this->private_state->mark_ready( $this->precondition( $state ), $ready['spool']['revision'] );
				return $this->private_success( $next ) ? $this->result( 'ready', 'accepted', $ready['spool'], $next['progress'] ) : $this->component( $next, $ready['spool'], $this->progress( $state ) );
			}
			$entries = array();
			$ordinal = $state['next_ordinal'];
			foreach ( $page['names'] as $name ) {
				$entries[] = array(
					'ordinal'           => $ordinal++,
					'entry_name'        => $name,
					'entry_fingerprint' => hash( 'sha256', Free_Library_Source_Scan_Spool_Store::ENTRY_DOMAIN . "\0" . substr( $spool['spool_ref'], 9 ) . "\0" . strlen( $name ) . "\0" . $name ),
				);
			}
			$sequence = $this->sequence_after( $state['ingestion_sequence_fingerprint'], $spool['spool_ref'], $state['next_ordinal'], $page['names'] );
			if ( null === $sequence ) {
				return $this->result( 'failed', 'malformed_state', $spool, $this->progress( $state ) );
			}
			$page_bytes = array_sum( array_map( 'strlen', $page['names'] ) );
			if ( $spool['revision'] === $state['spool_revision'] ) {
				$previous_count = $spool['persisted_entry_count'];
				$previous_bytes = $spool['persisted_byte_count'];
			} elseif ( $spool['revision'] === $state['spool_revision'] + 1 && $spool['persisted_entry_count'] >= count( $entries ) && $spool['persisted_byte_count'] >= $page_bytes ) {
				// The store may have committed the exact batch before a private
				// checkpoint was lost. Reconstruct only its bounded predecessor for
				// the store's authenticated replay proof; do not invent a new batch.
				$previous_count = $spool['persisted_entry_count'] - count( $entries );
				$previous_bytes = $spool['persisted_byte_count'] - $page_bytes;
			} else {
				return $this->result( 'conflict', 'conflict', $spool, $this->progress( $state ) );
			}
			if ( ! $this->authority( $state['scan_ref'], $directory ) || ! $this->same_directory( $directory, $spool ) ) {
				return $this->result( 'conflict', 'conflict', $spool, $this->progress( $state ) );
			}
			$append = $this->store->append_ordered_batch(
				array(
					'schema_version'        => 1,
					'spool_ref'             => $spool['spool_ref'],
					'revision'              => $state['spool_revision'],
					'manifest_fingerprint'  => $state['manifest_fingerprint'],
					'persisted_entry_count' => $previous_count,
					'persisted_byte_count'  => $previous_bytes,
					'sequence_fingerprint'  => $state['ingestion_sequence_fingerprint'],
					'entries'               => $entries,
					'actor_id'              => $state['actor_id'],
				)
			);
			if ( ! $this->store_success( $append ) || ! $this->append_readback( $append['spool'], $state, count( $entries ), $page_bytes, $previous_count, $previous_bytes, $sequence ) ) {
				return $this->component( $append, $spool, $this->progress( $state ) );
			}
			$next = $this->private_state->checkpoint_ingestion( $this->precondition( $state ), $page['names'][ count( $page['names'] ) - 1 ], $state['next_ordinal'] + count( $page['names'] ), $append['spool']['revision'], $sequence );
			if ( ! $this->private_success( $next ) ) {
				return $this->component( $next, $append['spool'], $this->progress( $state ) );
			}
			$spool = $append['spool'];
			$state = $this->reload( $state['spool_ref'], $state['actor_id'], $next['progress'] );
			if ( null === $state ) {
				return $this->result( 'failed', 'malformed_state', $spool, $next['progress'] );
			}
			// Publish the private cursor and rolling sequence before beginning the
			// next canonical append or ready transition.
			return $this->result( 'progress', 'accepted', $spool, $this->progress( $state ) );
		}
		return $this->result( 'progress', 'accepted', $spool, $this->progress( $state ) );
	}

	/**
	 * Resolve a directory locator through the allowlist boundary.
	 *
	 * @param string|null $locator Directory locator when supplied.
	 * @return array<string,mixed>|null
	 */
	private function directory( ?string $locator ): ?array {
		$resolved = $this->allowlist->resolve_directory( $this->config['mount_alias'], $locator );
		if ( ! is_array( $resolved ) || 'ok' !== ( $resolved['state'] ?? null ) || 'accepted' !== ( $resolved['reason_code'] ?? null ) || ! is_string( $resolved['root_path'] ?? null ) || ! self::valid_absolute_path( $resolved['root_path'] ) || ! is_string( $resolved['path'] ?? null ) || ! self::valid_absolute_path( $resolved['path'] ) || ! is_array( $resolved['root_stat'] ?? null ) || ! is_array( $resolved['directory_stat'] ?? null ) || $this->native( 'is_writable', array( $resolved['root_path'] ) ) || $this->native( 'is_writable', array( $resolved['path'] ) ) ) {
			return null;
		}
		$excluded_roots = array_values( array_unique( array_merge( $this->config['public_roots'], array( $resolved['root_path'], $resolved['path'] ) ) ) );
		$private        = $this->private_state->readiness( $excluded_roots );
		if ( ! is_array( $private ) || 'ready' !== ( $private['state'] ?? null ) || 'accepted' !== ( $private['reason_code'] ?? null ) ) {
			return null;
		}
		$binding = Free_Library_Local_Mount_Spool_Binding::derive( $this->config['source_uuid'], $this->config['configuration_generation'], $this->config['mount_alias'], $locator, $resolved );
		if ( null === $binding ) {
			return null;
		}
		return array(
			'path'                 => $resolved['path'],
			'locator'              => $locator,
			'fingerprint'          => $binding['fingerprint'],
			'identity_fingerprint' => $binding['identity_fingerprint'],
		);
	}

	/**
	 * Compare refreshed directory data with spool bindings.
	 *
	 * @phpstan-impure
	 * @param array<string,mixed> $directory Directory values to refresh and compare.
	 * @param array<string,mixed> $spool Spool values containing directory bindings.
	 */
	private function same_directory( array $directory, array $spool ): bool {
		$fresh = $this->directory( $directory['locator'] );
		return is_array( $fresh ) && hash_equals( $directory['fingerprint'], $fresh['fingerprint'] ) && hash_equals( $directory['identity_fingerprint'], $fresh['identity_fingerprint'] ) && hash_equals( $spool['directory_fingerprint'], $fresh['fingerprint'] ) && hash_equals( $spool['directory_identity_fingerprint'], $fresh['identity_fingerprint'] );
	}
	/**
	 * Return the current producer capability reason.
	 *
	 * @return string
	 */
	private function capability_reason(): string {
		try {
			if ( 'Linux' !== $this->native( 'php_uname', array( 's' ) ) || ! $this->native( 'function_exists', array( 'posix_geteuid' ) ) || ! class_exists( 'PDO' ) || ! in_array( 'sqlite', PDO::getAvailableDrivers(), true ) ) {
				return 'unsupported_environment';
			}
			foreach ( array( 'proc_open', 'proc_get_status', 'proc_terminate', 'proc_close', 'stream_select', 'stream_set_blocking', 'flock', 'fsync', 'hash_file', 'is_writable', 'is_executable' ) as $name ) {
				if ( ! $this->native( 'function_exists', array( $name ) ) ) {
					return 'unsupported_environment';
				}
			}
			if ( $this->native( 'posix_geteuid', array() ) !== $this->config['service_uid'] || ! $this->attest_find() ) {
				return 'not_ready';
			}
			$root = $this->allowlist->probe( $this->config['mount_alias'] );
			if ( ! is_array( $root ) || 'ok' !== ( $root['state'] ?? null ) || 'accepted' !== ( $root['reason_code'] ?? null ) || ! is_string( $root['root_path'] ?? null ) || ! self::valid_absolute_path( $root['root_path'] ) || $this->native( 'is_writable', array( $root['root_path'] ) ) ) {
				return 'not_ready';
			}
			$private = $this->private_state->readiness( array_values( array_unique( array_merge( $this->config['public_roots'], array( $root['root_path'] ) ) ) ) );
			if ( ! is_array( $private ) || ! is_string( $private['reason_code'] ?? null ) ) {
				return 'not_ready';
			}
			return 'ready' === ( $private['state'] ?? null ) && 'accepted' === $private['reason_code'] ? 'accepted' : ( 'unsupported_environment' === $private['reason_code'] ? 'unsupported_environment' : 'not_ready' );
		} catch ( Throwable $exception ) {
			return 'not_ready';
		}
	}
	/**
	 * Check the configured find path entries.
	 *
	 * @phpstan-impure
	 */
	private function attest_find(): bool {
		try {
			$paths = self::find_components( $this->config['find_path'] );
			if ( count( $paths ) !== count( $this->config['find_path_components'] ) ) {
				return false;
			}
			foreach ( $paths as $index => $path ) {
				$expected = $this->config['find_path_components'][ $index ];
				$this->native( 'clearstatcache', array( true, $path ) );
				$stat = $this->native( 'lstat', array( $path ) );
				if ( ! is_array( $stat ) || $expected['path'] !== $path || ! is_int( $stat['dev'] ?? null ) || ! is_int( $stat['ino'] ?? null ) || ! is_int( $stat['uid'] ?? null ) || ! is_int( $stat['mode'] ?? null ) || $stat['dev'] !== $expected['dev'] || $stat['ino'] !== $expected['ino'] || $stat['uid'] !== $expected['uid'] || $stat['mode'] !== $expected['mode'] || 0 !== ( $stat['mode'] & 07000 ) || 0 !== ( $stat['mode'] & 0022 ) || $this->native( 'is_writable', array( $path ) ) || ( $index + 1 < count( $paths ) && 0040000 !== ( $stat['mode'] & 0170000 ) ) || ( count( $paths ) === $index + 1 && ( 0100000 !== ( $stat['mode'] & 0170000 ) || ! $this->native( 'is_executable', array( $path ) ) ) ) ) {
					return false;
				}
			}
			$hash = $this->native( 'hash_file', array( $this->config['find_path'] ) );
			return is_string( $hash ) && hash_equals( $this->config['find_sha256'], $hash );
		} catch ( Throwable $exception ) {
			return false;
		}
	}
	/**
	 * Compare a scan reference with session and directory data.
	 *
	 * @phpstan-impure
	 * @param string              $scan_ref Scan reference string.
	 * @param array<string,mixed> $directory Directory values compared with the scan session.
	 */
	private function authority( string $scan_ref, array $directory ): bool {
		try {
			$session = $this->scan_store->inspect_session(
				array(
					'schema_version' => 1,
					'scan_ref'       => $scan_ref,
				)
			);
			return is_array( $session ) && 1 === ( $session['schema_version'] ?? null ) && 'ok' === ( $session['state'] ?? null ) && 'accepted' === ( $session['reason_code'] ?? null ) && is_array( $session['session'] ?? null ) && ( $session['session']['scan_ref'] ?? null ) === $scan_ref && ( $session['session']['source_uuid'] ?? null ) === $this->config['source_uuid'] && ( $session['session']['source_configuration_generation'] ?? null ) === $this->config['configuration_generation'] && in_array( $session['session']['lifecycle_state'] ?? null, array( 'prepared', 'active' ), true ) && $this->same_directory(
				$directory,
				array(
					'directory_fingerprint'          => $directory['fingerprint'],
					'directory_identity_fingerprint' => $directory['identity_fingerprint'],
				)
			);
		} catch ( Throwable $exception ) {
			return false;
		}
	}

	/**
	 * Read private state using producer input values.
	 *
	 * @phpstan-impure
	 * @param array<string,mixed> $value Producer input values passed to the private state store.
	 * @return array<string,mixed>|null
	 */
	private function trusted( array $value ): ?array {
		$result = $this->private_state->inspect_for_producer(
			array(
				'spool_ref'         => $value['spool_ref'],
				'revision'          => $value['producer_revision'] ?? $value['revision'],
				'state_fingerprint' => $value['producer_fingerprint'] ?? $value['state_fingerprint'],
				'actor_id'          => $value['actor_id'],
			)
		);
		return is_array( $result ) && 'ok' === ( $result['state'] ?? null ) && 'accepted' === ( $result['reason_code'] ?? null ) && is_array( $result['private_state'] ?? null ) ? $result['private_state'] : null;
	}
	/**
	 * Read release receipt data for a precondition.
	 *
	 * @phpstan-impure
	 * @param array<string,mixed> $precondition Release precondition values sent to the private state store.
	 * @return array<string,mixed>|null
	 */
	private function release_receipt( array $precondition ): ?array {
		$result = $this->private_state->inspect_release_for_producer( $precondition );
		return is_array( $result ) && 'ok' === ( $result['state'] ?? null ) && 'accepted' === ( $result['reason_code'] ?? null ) && is_array( $result['release_receipt'] ?? null ) ? $result['release_receipt'] : null;
	}
	/**
	 * Read producer state using progress revision data.
	 *
	 * @param string              $spool_ref Spool reference string.
	 * @param int                 $actor_id Actor identifier integer.
	 * @param array<string,mixed> $progress Private-state progress values used to reload the state.
	 * @return array<string,mixed>|null
	 */
	private function reload( string $spool_ref, int $actor_id, array $progress ): ?array {
		return isset( $progress['revision'], $progress['state_fingerprint'] ) && is_int( $progress['revision'] ) && is_string( $progress['state_fingerprint'] ) ? $this->trusted(
			array(
				'spool_ref'         => $spool_ref,
				'revision'          => $progress['revision'],
				'state_fingerprint' => $progress['state_fingerprint'],
				'actor_id'          => $actor_id,
			)
		) : null;
	}
	/**
	 * Extract precondition values from producer state.
	 *
	 * @param array<string,mixed> $state Private-state values used for the precondition.
	 * @return array<string,mixed>
	 */
	private function precondition( array $state ): array {
		return array(
			'spool_ref'         => $state['spool_ref'],
			'revision'          => $state['revision'],
			'state_fingerprint' => $state['state_fingerprint'],
			'actor_id'          => $state['actor_id'],
		);
	}
	/**
	 * Extract progress values from producer state.
	 *
	 * @param array<string,mixed> $state Private-state values used to build progress data.
	 * @return array<string,mixed>
	 */
	private function progress( array $state ): array {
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
		);
	}
	/**
	 * Compare state identity with command and directory values.
	 *
	 * @param array<string,mixed> $state Private-state values to compare.
	 * @param array<string,mixed> $command Command values to compare.
	 * @param array<string,mixed> $directory Resolved directory values to compare.
	 */
	private function identity_matches( array $state, array $command, array $directory ): bool {
		return $state['scan_ref'] === $command['scan_ref'] && $state['source_uuid'] === $this->config['source_uuid'] && $state['configuration_generation'] === $this->config['configuration_generation'] && $state['actor_id'] === $command['actor_id'] && $state['entry_quota'] === $command['entry_quota'] && $state['byte_quota'] === $command['byte_quota'] && hash_equals( $state['directory_fingerprint'], $directory['fingerprint'] ) && hash_equals( $state['directory_identity_fingerprint'], $directory['identity_fingerprint'] );
	}
	/**
	 * Check the spool data against producer state.
	 *
	 * @param array<string,mixed> $spool Spool values to compare with producer state.
	 * @param array<string,mixed> $state Private-state values to compare with the spool.
	 */
	private function associated( array $spool, array $state ): bool {
		return $spool['spool_ref'] === $state['spool_ref'] && self::KIND === $spool['producer_kind'] && 1 === $spool['producer_contract_version'] && $spool['entry_quota'] === $state['entry_quota'] && $spool['byte_quota'] === $state['byte_quota'] && hash_equals( $spool['directory_fingerprint'], $state['directory_fingerprint'] ) && hash_equals( $spool['directory_identity_fingerprint'], $state['directory_identity_fingerprint'] );
	}
	/**
	 * Check a created spool against its command and directory values.
	 *
	 * @param array<string,mixed> $spool Created spool values to compare.
	 * @param array<string,mixed> $command Command values to compare with the spool.
	 * @param array<string,mixed> $directory Resolved directory values to compare with the spool.
	 */
	private function create_associated( array $spool, array $command, array $directory ): bool {
		return self::KIND === $spool['producer_kind'] && 1 === $spool['producer_contract_version'] && $spool['directory_fingerprint'] === $directory['fingerprint'] && $spool['directory_identity_fingerprint'] === $directory['identity_fingerprint'] && $spool['entry_quota'] === $command['entry_quota'] && $spool['byte_quota'] === $command['byte_quota'] && $spool['created_by'] === $command['actor_id'];
	}
	/**
	 * Check a declared manifest against spool and producer state.
	 *
	 * @param array<string,mixed> $spool Spool values returned by the declaration.
	 * @param array<string,mixed> $state Private-state values used for comparison.
	 */
	private function declared_readback( array $spool, array $state ): bool {
		return 'ingesting' === $spool['lifecycle_state'] && $spool['revision'] === $state['spool_revision'] + 1 && $spool['expected_entry_count'] === $state['entry_count'] && $spool['expected_byte_count'] === $state['byte_count'] && 0 === $spool['persisted_entry_count'] && 0 === $spool['persisted_byte_count'] && $spool['sequence_fingerprint'] === $state['ingestion_sequence_fingerprint'] && is_string( $spool['manifest_fingerprint'] ) && $spool['updated_by'] === $state['actor_id'];
	}
	/**
	 * Check the appended spool data against producer state.
	 *
	 * @param array<string,mixed> $spool Spool values returned by the append.
	 * @param array<string,mixed> $state Private-state values used for comparison.
	 * @param int                 $count Entry count to append.
	 * @param int                 $bytes Byte count to append.
	 * @param int                 $previous_count Prior entry count.
	 * @param int                 $previous_bytes Prior byte count.
	 * @param string              $sequence Sequence fingerprint.
	 */
	private function append_readback( array $spool, array $state, int $count, int $bytes, int $previous_count, int $previous_bytes, string $sequence ): bool {
		return 'ingesting' === $spool['lifecycle_state'] && $spool['revision'] === $state['spool_revision'] + 1 && $spool['manifest_fingerprint'] === $state['manifest_fingerprint'] && $spool['expected_entry_count'] === $state['entry_count'] && $spool['expected_byte_count'] === $state['byte_count'] && $spool['persisted_entry_count'] === $previous_count + $count && $spool['persisted_byte_count'] === $previous_bytes + $bytes && $spool['sequence_fingerprint'] === $sequence && $spool['updated_by'] === $state['actor_id'];
	}
	/**
	 * Check spool data after a ready transition.
	 *
	 * @param array<string,mixed> $spool Spool values returned by the ready transition.
	 * @param array<string,mixed> $state Private-state values used for comparison.
	 */
	private function ready_readback( array $spool, array $state ): bool {
		return 'ready' === $spool['lifecycle_state'] && $spool['revision'] === $state['spool_revision'] + 1 && $spool['manifest_fingerprint'] === $state['manifest_fingerprint'] && $spool['sequence_fingerprint'] === $state['sequence_fingerprint'] && $spool['expected_entry_count'] === $state['entry_count'] && $spool['expected_byte_count'] === $state['byte_count'] && $spool['persisted_entry_count'] === $state['entry_count'] && $spool['persisted_byte_count'] === $state['byte_count'] && is_string( $spool['ready_at'] ) && $spool['updated_by'] === $state['actor_id'];
	}
	/**
	 * Check spool data for the ready replay case.
	 *
	 * @param array<string,mixed> $spool Spool values returned by the replayed ready operation.
	 * @param array<string,mixed> $state Private-state values used for comparison.
	 */
	private function ready_replay_readback( array $spool, array $state ): bool {
		return 'ready' === $spool['lifecycle_state'] && $spool['revision'] === $state['spool_revision'] && $spool['manifest_fingerprint'] === $state['manifest_fingerprint'] && $spool['sequence_fingerprint'] === $state['sequence_fingerprint'] && $spool['expected_entry_count'] === $state['entry_count'] && $spool['expected_byte_count'] === $state['byte_count'] && $spool['persisted_entry_count'] === $state['entry_count'] && $spool['persisted_byte_count'] === $state['byte_count'] && is_string( $spool['ready_at'] ) && null === $spool['terminal_at'] && $spool['updated_by'] === $state['actor_id'];
	}
	/**
	 * Check the initial fields of a spool record.
	 *
	 * @param array<string,mixed> $spool Spool values to check against the initial fields.
	 * @param array<string,mixed> $command Command values to compare with the spool.
	 * @param array<string,mixed> $directory Resolved directory values to compare with the spool.
	 */
	private function pristine_spool( array $spool, array $command, array $directory ): bool {
		return self::KIND === $spool['producer_kind'] && 1 === $spool['producer_contract_version'] && $spool['directory_fingerprint'] === $directory['fingerprint'] && $spool['directory_identity_fingerprint'] === $directory['identity_fingerprint'] && $spool['entry_quota'] === $command['entry_quota'] && $spool['byte_quota'] === $command['byte_quota'] && $spool['created_by'] === $command['actor_id'] && $spool['updated_by'] === $command['actor_id'] && 'building' === $spool['lifecycle_state'] && 1 === $spool['revision'] && null === $spool['expected_entry_count'] && null === $spool['expected_byte_count'] && null === $spool['manifest_fingerprint'] && null === $spool['sequence_fingerprint'] && 0 === $spool['persisted_entry_count'] && 0 === $spool['persisted_byte_count'] && null === $spool['ready_at'] && null === $spool['terminal_at'];
	}
	/**
	 * Compare a release receipt with spool and command values.
	 *
	 * @param array<string,mixed> $spool Spool values to compare with the receipt.
	 * @param array<string,mixed> $receipt Release receipt values to inspect.
	 * @param array<string,mixed> $command Command values to compare with the receipt.
	 */
	private function release_associated( array $spool, array $receipt, array $command ): bool {
		$required = array( 'schema_version', 'release_state', 'spool_ref', 'scan_ref', 'source_uuid', 'configuration_generation', 'directory_fingerprint', 'directory_identity_fingerprint', 'revision', 'state_fingerprint', 'actor_id', 'entry_quota', 'byte_quota', 'entry_count', 'byte_count', 'next_ordinal', 'spool_revision', 'manifest_fingerprint', 'sequence_fingerprint', 'ingestion_sequence_fingerprint', 'created_at', 'updated_at', 'tombstone_fingerprint' );
		if ( array_keys( $receipt ) !== $required || 2 !== $receipt['schema_version'] || ! in_array( $receipt['release_state'], array( 'ready', 'prepared', 'released' ), true ) || $receipt['spool_ref'] !== $command['spool_ref'] || $receipt['revision'] !== $command['producer_revision'] || $receipt['state_fingerprint'] !== $command['producer_fingerprint'] || $receipt['actor_id'] !== $command['actor_id'] || $receipt['source_uuid'] !== $this->config['source_uuid'] || $receipt['configuration_generation'] !== $this->config['configuration_generation'] || ! is_string( $receipt['scan_ref'] ) || 1 !== preg_match( '/^scan_v1_[A-Za-z0-9_-]{8,183}$/D', $receipt['scan_ref'] ) || $receipt['directory_fingerprint'] !== $spool['directory_fingerprint'] || $receipt['directory_identity_fingerprint'] !== $spool['directory_identity_fingerprint'] || $receipt['entry_quota'] !== $spool['entry_quota'] || $receipt['byte_quota'] !== $spool['byte_quota'] || $receipt['entry_count'] !== $spool['expected_entry_count'] || $receipt['byte_count'] !== $spool['expected_byte_count'] || $receipt['manifest_fingerprint'] !== $spool['manifest_fingerprint'] || $receipt['ingestion_sequence_fingerprint'] !== $receipt['sequence_fingerprint'] || $spool['created_by'] !== $command['actor_id'] || ! is_int( $receipt['next_ordinal'] ) || $receipt['next_ordinal'] !== $receipt['entry_count'] + 1 || ! is_int( $receipt['spool_revision'] ) || $receipt['spool_revision'] < 1 || ! is_string( $receipt['sequence_fingerprint'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $receipt['sequence_fingerprint'] ) || ! is_string( $receipt['manifest_fingerprint'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $receipt['manifest_fingerprint'] ) || ! self::valid_timestamp( $receipt['created_at'] ) || ! self::valid_timestamp( $receipt['updated_at'] ) || ( 'ready' === $receipt['release_state'] && null !== $receipt['tombstone_fingerprint'] ) || ( in_array( $receipt['release_state'], array( 'prepared', 'released' ), true ) && ( ! is_string( $receipt['tombstone_fingerprint'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $receipt['tombstone_fingerprint'] ) ) ) ) {
			return false;
		}
		if ( 'ready' === $spool['lifecycle_state'] ) {
			return $receipt['spool_revision'] === $spool['revision'] && $receipt['entry_count'] === $spool['persisted_entry_count'] && $receipt['byte_count'] === $spool['persisted_byte_count'] && $receipt['sequence_fingerprint'] === $spool['sequence_fingerprint'] && $spool['updated_by'] === $command['actor_id'] && null === $spool['terminal_at'];
		}
		return 'purged' === $spool['lifecycle_state'] && null !== $spool['terminal_at'] && null === $spool['sequence_fingerprint'] && 0 === $spool['persisted_entry_count'] && 0 === $spool['persisted_byte_count'] && $spool['revision'] >= $receipt['spool_revision'];
	}
	/**
	 * Check whether a value matches the timestamp syntax.
	 *
	 * @param mixed $value Value checked against the timestamp syntax.
	 */
	private static function valid_timestamp( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/D', $value );
	}
	/**
	 * Check a store result and its spool values.
	 *
	 * @phpstan-impure
	 * @param mixed $result Store result value to inspect.
	 */
	private function store_success( $result ): bool {
		return is_array( $result ) && 1 === ( $result['schema_version'] ?? null ) && 'ok' === ( $result['state'] ?? null ) && 'accepted' === ( $result['reason_code'] ?? null ) && is_array( $result['spool'] ?? null ) && Free_Library_Ordered_Spool_Producer_Contract::validate_result(
			array(
				'schema_version' => 1,
				'state'          => 'failed',
				'producer'       => $this->descriptor(),
				'spool'          => $result['spool'],
				'progress'       => null,
				'reason_code'    => 'malformed_state',
			)
		);
	}
	/**
	 * Check the structure of a private state result.
	 *
	 * @phpstan-impure
	 * @param mixed $result Private-state result value to inspect.
	 */
	private function private_success( $result ): bool {
		return is_array( $result ) && 'ok' === ( $result['state'] ?? null ) && 'accepted' === ( $result['reason_code'] ?? null ) && is_array( $result['progress'] ?? null );
	}
	/**
	 * Check the structure of a private page result.
	 *
	 * @phpstan-impure
	 * @param mixed $result Private page result value to inspect.
	 */
	private function page_success( $result ): bool {
		return $this->private_success( $result ) && is_array( $result['names'] ?? null ) && is_bool( $result['complete'] ?? null );
	}
	/**
	 * Check runner output against producer state values.
	 *
	 * @param mixed               $result Runner result value to inspect.
	 * @param array<string,mixed> $state Private-state values used for comparison.
	 */
	private function runner_success( $result, array $state ): bool {
		return is_array( $result ) && array_keys( $result ) === array( 'state', 'reason_code', 'entry_count', 'byte_count' ) && 'ok' === $result['state'] && 'accepted' === $result['reason_code'] && is_int( $result['entry_count'] ) && is_int( $result['byte_count'] ) && $result['entry_count'] === $state['entry_count'] && $result['byte_count'] === $state['byte_count'];
	}
	/**
	 * Check manifest seed values against spool and producer state.
	 *
	 * @param array<string,mixed> $seed Manifest seed result value to inspect.
	 * @param array<string,mixed> $spool Spool values to compare with the seed.
	 * @param array<string,mixed> $state Private-state values to compare with the seed.
	 */
	private function seed_success( $seed, array $spool, array $state ): bool {
		return $this->store_success( $seed ) && $seed['spool'] === $spool && is_array( $seed['manifest_seed'] ?? null ) && is_string( $seed['manifest_seed']['initial_sequence_fingerprint'] ?? null ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $seed['manifest_seed']['initial_sequence_fingerprint'] ) && $seed['manifest_seed']['expected_entry_count'] === $state['entry_count'] && $seed['manifest_seed']['expected_byte_count'] === $state['byte_count'];
	}
	/**
	 * Calculate the next sequence fingerprint from entry names.
	 *
	 * @phpstan-impure
	 * @param string           $fingerprint Current sequence fingerprint.
	 * @param string           $spool_ref Spool reference string.
	 * @param int              $ordinal Starting sequence ordinal.
	 * @param array<int,mixed> $names Entry-name values used in the sequence calculation.
	 * @return string|null
	 */
	private function sequence_after( string $fingerprint, string $spool_ref, int $ordinal, array $names ): ?string {
		if ( 1 !== preg_match( '/^[a-f0-9]{64}$/D', $fingerprint ) || $ordinal < 1 ) {
			return null;
		}
		$uuid = substr( $spool_ref, 9 );
		foreach ( $names as $name ) {
			if ( ! is_string( $name ) || '' === $name || false !== strpos( $name, "\0" ) || false !== strpos( $name, '/' ) ) {
				return null;
			}
			$entry       = hash( 'sha256', Free_Library_Source_Scan_Spool_Store::ENTRY_DOMAIN . "\0" . $uuid . "\0" . strlen( $name ) . "\0" . $name );
			$fingerprint = hash( 'sha256', Free_Library_Source_Scan_Spool_Store::SEQUENCE_DOMAIN . "\0" . ( $ordinal++ ) . "\0" . $fingerprint . "\0" . $entry );
		}
		return $fingerprint;
	}
	/**
	 * Map runner output to a producer result.
	 *
	 * @param mixed                    $run Runner result value to inspect.
	 * @param array<string,mixed>|null $spool Current spool values, when available.
	 * @param array<string,mixed>      $state Private-state values used for progress data.
	 * @return array<string,mixed>
	 */
	private function runner_failure( $run, ?array $spool, array $state ): array {
		$progress = $this->progress( $state );
		$reset    = $this->private_state->restart_listing( $this->precondition( $state ) );
		if ( ! $this->private_success( $reset ) ) {
			return $this->component( $reset, $spool, $progress );
		}
		$restarted = $this->reload( $state['spool_ref'], $state['actor_id'], $reset['progress'] );
		if ( null === $restarted ) {
			return $this->result( 'failed', 'malformed_state', $spool, $reset['progress'] );
		}
		$progress = $this->progress( $restarted );
		if ( ! is_array( $run ) || array_keys( $run ) !== array( 'state', 'reason_code', 'entry_count', 'byte_count' ) || ! is_string( $run['state'] ) || ! is_string( $run['reason_code'] ) || ! is_int( $run['entry_count'] ) || ! is_int( $run['byte_count'] ) || $run['entry_count'] < 0 || $run['byte_count'] < 0 ) {
			return $this->result( 'failed', 'malformed_state', $spool, $progress );
		}
		if ( 'unavailable' === $run['state'] && 'unsupported_environment' === $run['reason_code'] ) {
			return $this->result( 'unavailable', 'unsupported_environment', $spool, $progress );
		}
		if ( 'failed' === $run['state'] && in_array( $run['reason_code'], array( 'timeout', 'quota_exceeded', 'malformed_output', 'process_failed', 'transient_failure' ), true ) ) {
			return $this->result( 'failed', $run['reason_code'], $spool, $progress );
		}
		return $this->result( 'failed', 'malformed_state', $spool, $progress );
	}
	/**
	 * Convert component output into a producer result.
	 *
	 * @param mixed                    $value Component result value to inspect.
	 * @param array<string,mixed>|null $spool Spool values included when available.
	 * @param array<string,mixed>|null $progress Progress values included when available.
	 * @return array<string,mixed>
	 */
	private function component( $value, ?array $spool = null, ?array $progress = null ): array {
		$reason = is_array( $value ) && is_string( $value['reason_code'] ?? null ) ? $value['reason_code'] : 'transient_failure';
		$state  = 'conflict' === $reason ? 'conflict' : ( 'not_ready' === $reason ? 'unavailable' : 'failed' );
		return $this->result( $state, in_array( $reason, Free_Library_Ordered_Spool_Producer_Contract::REASONS, true ) ? $reason : 'transient_failure', $spool, $progress );
	}
	/**
	 * Build a producer result and validate its shape.
	 *
	 * @param string                   $state Producer state label.
	 * @param string                   $reason Producer reason code.
	 * @param array<string,mixed>|null $spool Spool values included in the result.
	 * @param array<string,mixed>|null $progress Progress values included in the result.
	 * @return array<string,mixed>
	 */
	private function result( string $state, string $reason, ?array $spool = null, ?array $progress = null ): array {
		$result = array(
			'schema_version' => 1,
			'state'          => $state,
			'producer'       => $this->descriptor(),
			'spool'          => $spool,
			'progress'       => $progress,
			'reason_code'    => $reason,
		);
		return Free_Library_Ordered_Spool_Producer_Contract::validate_result( $result ) ? $result : array(
			'schema_version' => 1,
			'state'          => 'failed',
			'producer'       => null,
			'spool'          => null,
			'progress'       => null,
			'reason_code'    => 'malformed_state',
		);
	}
	/**
	 * Call an injected native function with arguments.
	 *
	 * @param string           $name Native function name.
	 * @param array<int,mixed> $arguments Values passed to the injected callable.
	 * @return mixed
	 */
	private function native( string $name, array $arguments ) {
		return call_user_func_array( $this->native[ $name ], $arguments );
	}
	/**
	 * Check whether an object has the required methods.
	 *
	 * @param object            $object Object whose methods are checked.
	 * @param array<int,string> $methods Method names to check.
	 */
	private static function has_methods( object $object, array $methods ): bool {
		foreach ( $methods as $method ) {
			if ( ! method_exists( $object, $method ) ) {
				return false;
			}
		}
		return true;
	}
	/**
	 * Check the supplied producer configuration.
	 *
	 * @param array<string,mixed> $config Configuration values to check.
	 */
	private static function valid_config( array $config ): bool {
		$keys       = array( 'source_uuid', 'configuration_generation', 'mount_alias', 'find_path', 'find_sha256', 'find_path_components', 'service_uid', 'max_entries', 'max_bytes', 'max_name_bytes', 'public_roots' );
		$components = is_string( $config['find_path'] ?? null ) ? self::find_components( $config['find_path'] ) : array();
		if ( array_keys( $config ) !== $keys || ! is_string( $config['source_uuid'] ) || 1 !== preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $config['source_uuid'] ) || ! is_int( $config['configuration_generation'] ) || $config['configuration_generation'] < 1 || ! is_string( $config['mount_alias'] ) || 1 !== preg_match( '/^[a-z][a-z0-9_-]{0,62}$/D', $config['mount_alias'] ) || ! is_string( $config['find_path'] ) || ! self::valid_absolute_path( $config['find_path'] ) || ! is_string( $config['find_sha256'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $config['find_sha256'] ) || ! is_int( $config['service_uid'] ) || $config['service_uid'] < 0 || ! is_int( $config['max_entries'] ) || $config['max_entries'] < 1 || $config['max_entries'] > self::MAX_COUNT || ! is_int( $config['max_bytes'] ) || $config['max_bytes'] < 1 || $config['max_bytes'] > self::MAX_COUNT || ! is_int( $config['max_name_bytes'] ) || $config['max_name_bytes'] < 1 || $config['max_name_bytes'] > 4096 || ! is_array( $config['find_path_components'] ) || array_keys( $config['find_path_components'] ) !== range( 0, count( $config['find_path_components'] ) - 1 ) || count( $components ) < 2 || count( $components ) > 256 || count( $config['find_path_components'] ) !== count( $components ) || ! is_array( $config['public_roots'] ) || array_keys( $config['public_roots'] ) !== range( 0, count( $config['public_roots'] ) - 1 ) || count( $config['public_roots'] ) < 1 || count( $config['public_roots'] ) > 62 || count( array_unique( $config['public_roots'] ) ) !== count( $config['public_roots'] ) ) {
			return false;
		}
		foreach ( $config['public_roots'] as $root ) {
			if ( ! is_string( $root ) || ! self::valid_absolute_path( $root ) ) {
				return false;
			}
		}
		foreach ( $config['find_path_components'] as $index => $entry ) {
			if ( ! is_array( $entry ) || array_keys( $entry ) !== array( 'path', 'dev', 'ino', 'uid', 'mode' ) || ! is_string( $entry['path'] ) || $entry['path'] !== $components[ $index ] || ! self::valid_absolute_path( $entry['path'] ) || ! is_int( $entry['dev'] ) || $entry['dev'] < 0 || ! is_int( $entry['ino'] ) || $entry['ino'] < 1 || ! is_int( $entry['uid'] ) || $entry['uid'] < 0 || ! is_int( $entry['mode'] ) || $entry['mode'] < 0 || $entry['mode'] > 0177777 ) {
				return false;
			}
		}
		return true;
	}
	/**
	 * Check the syntax of an absolute path.
	 *
	 * @param string $path Absolute path to validate.
	 * @return bool
	 */
	private static function valid_absolute_path( string $path ): bool {
		if ( '/' === $path ) {
			return true;
		}
		if ( strlen( $path ) < 1 || strlen( $path ) > 4096 || false !== strpos( $path, '\\' ) || false !== strpos( $path, '://' ) || 0 === strpos( $path, '//' ) || 1 !== preg_match( '//u', $path ) || 1 !== preg_match( '#^/(?:[^/\\x00-\\x1f\\x7f]+)(?:/(?:[^/\\x00-\\x1f\\x7f]+))*$#D', $path ) ) {
			return false;
		}
		foreach ( explode( '/', ltrim( $path, '/' ) ) as $component ) {
			if ( '.' === $component || '..' === $component ) {
				return false;
			}
		}
		return true;
	}
	/**
	 * Split a find path into its path components.
	 *
	 * @param string $path Absolute find path.
	 * @return array<int,string>
	 */
	private static function find_components( string $path ): array {
		if ( '' === $path || '/' !== $path[0] ) {
			return array();
		}
		$out     = array( '/' );
		$current = '';
		foreach ( explode( '/', ltrim( $path, '/' ) ) as $part ) {
			if ( '' === $part || '.' === $part || '..' === $part ) {
				return array();
			}
			$current .= '/' . $part;
			$out[]    = $current;
		}
		return $out;
	}
}

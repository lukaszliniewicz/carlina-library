<?php
/**
 * Durable job that copies the files of a source into the Library.
 *
 * Like the removal job it names no source and keeps no list: each slice takes
 * the source that has waited longest and its next file that is still read from
 * it. A file that cannot be copied is noted on its link and passed over.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Durable_Job_Handler', false ) ) {
	require_once __DIR__ . '/interface-free-library-durable-job-handler.php';
}
if ( ! trait_exists( 'Free_Library_Source_Job', false ) ) {
	require_once __DIR__ . '/trait-free-library-source-job.php';
}

/**
 * Execute one bounded source_copy durable-job slice.
 */
final class Free_Library_Source_Copy_Job_Handler implements Free_Library_Durable_Job_Handler {
	use Free_Library_Source_Job;

	const SCHEMA_VERSION = 1;
	const JOB_KIND       = 'source_copy';
	const MAX_ATTEMPTS   = 5;
	/** Times a source that does not answer is tried. */
	const SOURCE_TRIES               = 5;
	const BUSY_DELAY_SECONDS         = 300;
	const BATCH_LIMIT                = 50;
	const SLICE_BUDGET_SECONDS       = 15.0;
	const RETRY_DELAY_SECONDS        = 5;
	const DEFAULT_MEMORY_BYTES       = 134217728;
	const FAILURE_FINGERPRINT_DOMAIN = 'free-library/source-copy-failure/v1';

	/**
	 * Ports: store, runs, copier, links, answers (callable saying whether a
	 * source's folder answers) and lock.
	 *
	 * @var array<string,mixed>
	 */
	private $ports;

	/**
	 * Capture the ports and the slice budget.
	 *
	 * @param object              $source_registry     Source registry, which the job trait asks for.
	 * @param array<string,mixed> $ports               Ports.
	 * @param callable            $enqueue             Callable enqueueing one durable job command.
	 * @param callable|null       $clock               Clock returning Unix seconds.
	 * @param callable|null       $memory_usage        Memory-usage port returning bytes.
	 * @param int|null            $memory_budget_bytes Memory budget in bytes.
	 */
	public function __construct( object $source_registry, array $ports, callable $enqueue, ?callable $clock = null, ?callable $memory_usage = null, ?int $memory_budget_bytes = null ) {
		$this->set_job_ports( null, $source_registry, $enqueue, $clock, $memory_usage, $memory_budget_bytes );
		$this->ports = $ports;
	}

	/** Return the durable job kind handled by this implementation. */
	public function job_kind(): string {
		return self::JOB_KIND;
	}

	/** Return the payload schema version handled by this implementation. */
	public function schema_version(): int {
		return self::SCHEMA_VERSION;
	}

	/**
	 * Build one source_copy command. Each has a run of its own, so that one
	 * enqueued after another has ended is a new job.
	 *
	 * @return array<string,mixed>|null Command envelope or null when invalid.
	 */
	public static function build_command(): ?array {
		$command = array(
			'kind'                            => self::JOB_KIND,
			'payload_schema_version'          => self::SCHEMA_VERSION,
			'max_attempts'                    => self::MAX_ATTEMPTS,
			'source_id'                       => null,
			'source_configuration_generation' => null,
			'payload'                         => array(
				'schema_version' => self::SCHEMA_VERSION,
				'run_id'         => 'run_' . bin2hex( random_bytes( 16 ) ),
				'batch_limit'    => self::BATCH_LIMIT,
			),
		);
		$encoded = Free_Library_Source_Canonical_JSON::encode( $command );
		if ( 'accepted' !== ( $encoded['state'] ?? null ) || ! is_string( $encoded['fingerprint'] ?? null ) ) {
			return null;
		}
		return array(
			'schema_version'                  => 1,
			'kind'                            => $command['kind'],
			'payload_schema_version'          => $command['payload_schema_version'],
			'max_attempts'                    => $command['max_attempts'],
			'idempotency_fingerprint'         => $encoded['fingerprint'],
			'source_id'                       => null,
			'source_configuration_generation' => null,
			'payload'                         => $command['payload'],
		);
	}

	/**
	 * Execute one bounded slice.
	 *
	 * @param array<string,mixed> $job_envelope Claimed durable job envelope.
	 * @return array<string,mixed>
	 */
	public function handle( array $job_envelope ): array {
		$command = $job_envelope['command'] ?? null;
		if ( ! is_array( $command ) || self::JOB_KIND !== ( $command['kind'] ?? null ) || self::SCHEMA_VERSION !== ( $command['payload_schema_version'] ?? null ) || null !== ( $command['source_id'] ?? null ) ) {
			return $this->fail_result( 'invalid_envelope' );
		}
		$started_at = $this->now_seconds();
		if ( null === $started_at ) {
			return $this->retry_result( 'clock_unavailable' );
		}
		$ahead = array();
		$first = true;
		while ( true ) {
			if ( ! $first && $this->budget_spent( $started_at ) ) {
				return $this->enqueue_next_slice();
			}
			$first = false;
			$next  = $this->ports['runs']->next();
			if ( null === $next ) {
				return $this->complete_result();
			}
			list( $source_uuid, $run ) = $next;
			$source                    = $this->ports['store']->source( $source_uuid );
			if ( null === $source ) {
				return $this->retry_result( 'read_failed' );
			}
			if ( array() === $source || $source['removing'] ) {
				if ( ! $this->change( static fn( object $runs ) => $runs->forget( $source_uuid ) ) ) {
					return $this->retry_result( 'busy' );
				}
				continue;
			}
			// The files found at once; each is looked at again before it is copied.
			if ( empty( $ahead[ $run['run'] ] ) ) {
				$ahead = array( $run['run'] => $this->ports['store']->next_files( $source['id'], $run['since'], self::BATCH_LIMIT ) );
			}
			if ( null === $ahead[ $run['run'] ] ) {
				return $this->retry_result( 'read_failed' );
			}
			$version = array_shift( $ahead[ $run['run'] ] );
			if ( null === $version ) {
				if ( ! $this->finish( $source_uuid, $source['id'], $run['run'] ) ) {
					return $this->retry_result( 'write_failed' );
				}
				continue;
			}
			$outcome = $this->ports['copier']->copy( $version, $run['actor'], $started_at + self::SLICE_BUDGET_SECONDS );
			$result  = null;
			if ( 'copying' === $outcome['state'] ) {
				return $this->enqueue_next_slice();
			} elseif ( 'busy' === $outcome['state'] || 'unlinked' === $outcome['state'] ) {
				// Somebody copies this file from its item's page, or it changed under the run. A large file takes a
				// while, and a job has only so many attempts, so they are spread out.
				return $this->retry_result( $outcome['state'], self::BUSY_DELAY_SECONDS );
			} elseif ( 'copied' === $outcome['state'] ) {
				if ( $run['tries'] > 0 ) {
					$this->update( $source_uuid, $run['run'], array( 'tries' => 0 ) );
				}
			} elseif ( 'no_space' === $outcome['reason'] ) {
				$this->stop( $source_uuid, $run['run'], 'no_space' );
			} elseif ( 'unavailable' === $outcome['reason'] && ! call_user_func( $this->ports['answers'], $source_uuid ) ) {
				$tries = $run['tries'] + 1;
				$this->update( $source_uuid, $run['run'], array( 'tries' => $tries ) );
				if ( $tries < self::SOURCE_TRIES ) {
					return $this->retry_later( 'source_unreachable' );
				}
				$this->stop( $source_uuid, $run['run'], 'unavailable' );
			} else {
				$result = $this->note( $source_uuid, $run, $version, $outcome['reason'] ?? 'storage_failed' );
			}
			if ( null !== $result ) {
				return $result;
			}
		}
	}

	/**
	 * Note on a file's link why it was not copied, so that the run passes it over.
	 * When another run was started meanwhile nothing is noted: that one tries the file itself.
	 *
	 * @param string              $source_uuid Source uuid.
	 * @param array<string,mixed> $run         Run.
	 * @param int                 $version     Version.
	 * @param string              $reason      Reason code.
	 * @return array<string,mixed>|null A result that ends the slice when it could not be noted.
	 */
	private function note( string $source_uuid, array $run, int $version, string $reason ): ?array {
		$noted = true;
		$held  = $this->change(
			function ( object $runs ) use ( $source_uuid, $run, $version, $reason, &$noted ): void {
				$now = $runs->get( $source_uuid );
				if ( null === $now || $now['run'] !== $run['run'] ) {
					return;
				}
				$read = $this->ports['links']->read_by_version( array( 'item_version_id' => $version ) );
				if ( 'ok' === $read['state'] ) {
					$read = $this->ports['links']->copy_failed(
						array(
							'link_uuid'         => $read['link']['link_uuid'],
							'expected_revision' => $read['link']['revision'],
							'reason_code'       => $reason,
							'actor'             => $run['actor'],
						)
					);
				}
				$noted = 'ok' === $read['state'];
			}
		);
		return $held && $noted ? null : $this->retry_result( $held ? 'write_failed' : 'busy' );
	}

	/**
	 * End a run that has no file left to try. Its record stays when something was not copied.
	 *
	 * @param string $source_uuid Source uuid.
	 * @param int    $source_id   Source.
	 * @param string $run         Run.
	 */
	private function finish( string $source_uuid, int $source_id, string $run ): bool {
		$totals = $this->ports['store']->totals( $source_id );
		if ( null === $totals ) {
			return false;
		}
		if ( 0 === $totals['files'] ) {
			return $this->change( static fn( object $runs ) => $runs->forget( $source_uuid, $run ) );
		}
		return $this->update( $source_uuid, $run, array( 'state' => 'stopped' ) );
	}

	/**
	 * End a run early.
	 *
	 * @param string $source_uuid Source uuid.
	 * @param string $run         Run.
	 * @param string $reason      Reason code.
	 */
	private function stop( string $source_uuid, string $run, string $reason ): void {
		$this->update(
			$source_uuid,
			$run,
			array(
				'state'  => 'stopped',
				'reason' => $reason,
			)
		);
	}

	/**
	 * Change a run's record.
	 *
	 * @param string              $source_uuid Source uuid.
	 * @param string              $run         Run.
	 * @param array<string,mixed> $changes     Changes.
	 */
	private function update( string $source_uuid, string $run, array $changes ): bool {
		return $this->change( static fn( object $runs ) => $runs->update( $source_uuid, $run, $changes ) );
	}

	/**
	 * Write a record under the lock of the sources. Without the lock nothing is
	 * written, and the next slice finds the same work.
	 *
	 * @param callable $write Given the records.
	 * @return bool Whether it was written.
	 */
	private function change( callable $write ): bool {
		$release = call_user_func( $this->ports['lock'] );
		if ( ! is_callable( $release ) ) {
			return false;
		}
		try {
			$write( $this->ports['runs'] );
		} finally {
			call_user_func( $release );
		}
		return true;
	}

	/**
	 * Enqueue the slice that goes on.
	 *
	 * @return array<string,mixed> Handler result.
	 */
	private function enqueue_next_slice(): array {
		try {
			$command = self::build_command();
			$result  = null === $command ? null : call_user_func( $this->enqueue, $command );
		} catch ( Throwable $exception ) {
			$result = null;
		}
		if ( is_array( $result ) && 'ok' === ( $result['state'] ?? null ) && 'accepted' === ( $result['reason_code'] ?? null ) ) {
			return $this->complete_result();
		}
		return $this->retry_result( 'enqueue_failed' );
	}
}

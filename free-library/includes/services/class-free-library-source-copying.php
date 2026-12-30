<?php
/**
 * Starting, stopping and describing the copying of a source's files.
 *
 * The source rules check who asks and about which source; this says what there
 * is to copy and what became of the runs.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Copy_Runs', false ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-source-copy-runs.php';
}
if ( ! class_exists( 'Free_Library_Bucket_Storage', false ) ) {
	require_once __DIR__ . '/class-free-library-bucket-storage.php';
}
if ( ! class_exists( 'Free_Library_Copy_Into_Library', false ) ) {
	require_once __DIR__ . '/class-free-library-copy-into-library.php';
}

/**
 * The runs of the sources, as the screens and commands see them.
 */
final class Free_Library_Source_Copying {
	/**
	 * Ports: store, runs, job_store, file_store, copier and wake. A missing one
	 * is composed on first use.
	 *
	 * @var array<string,mixed>
	 */
	private $ports;

	/**
	 * Capture optional precomposed ports.
	 *
	 * @param array<string,mixed> $ports Port overrides.
	 */
	public function __construct( array $ports = array() ) {
		$this->ports = array_filter( $ports, static fn( $port ): bool => null !== $port );
	}

	/**
	 * What the entry of a source says of copying. A source without a run on record costs no query.
	 *
	 * @param string $source_uuid Source uuid.
	 * @return array{state:'copying'|'stopped',files:int,reason:string|null}|null|false Null when there is nothing to say,
	 *         false when it cannot be read.
	 */
	public function field( string $source_uuid ) {
		$run = $this->runs()->get( $source_uuid );
		if ( null === $run ) {
			return null;
		}
		// The state first: numbers from before it could say that something is left of a run that has ended.
		$state  = $this->state( $source_uuid, $run );
		$totals = null === $state ? null : $this->totals( $source_uuid );
		if ( null === $state || null === $totals ) {
			return false;
		}
		if ( 'idle' === $state[0] ) {
			return null;
		}
		// A run that ended has nothing to say once nothing is left.
		if ( 'stopped' === $state[0] && 0 === $totals['files'] ) {
			return null;
		}
		return array(
			'state'  => $state[0],
			'files'  => $totals['files'],
			'reason' => $state[1],
		);
	}

	/**
	 * Everything there is to say before and after copying a source.
	 *
	 * @param string $source_uuid Source uuid.
	 * @return array<string,mixed>|null Null when it cannot be read.
	 */
	public function overview( string $source_uuid ): ?array {
		$run    = $this->runs()->get( $source_uuid );
		$state  = null === $run ? array( 'idle', null ) : $this->state( $source_uuid, $run );
		$totals = $this->totals( $source_uuid );
		$failed = array();
		if ( null !== $run && null !== $totals ) {
			$source = $this->store()->source( $source_uuid );
			$failed = isset( $source['id'] ) ? $this->store()->failures( $source['id'], $run['since'] ) : null;
		}
		if ( null === $totals || null === $state || null === $failed ) {
			return null;
		}
		if ( 'stopped' === $state[0] && 0 === $totals['files'] ) {
			$state = array( 'idle', null );
		}
		$to = $this->file_store()->destination();
		return array(
			'state'    => $state[0],
			'reason'   => $state[1],
			'files'    => $totals['files'],
			'bytes'    => $totals['bytes'],
			'unsized'  => $totals['unsized'],
			'copied'   => $totals['copied'],
			'left_out' => $totals['left_out'],
			'waiting'  => $totals['waiting'],
			'to'       => Free_Library_Bucket_Storage::told( $to ),
			'free'     => 'server' === $to ? $this->copier()->free() : null,
			'failed'   => array_map(
				static fn( string $reason, int $files ): array => array(
					'reason' => Free_Library_Copy_Into_Library::sentence( $reason ),
					'files'  => $files,
				),
				array_keys( $failed ),
				array_values( $failed )
			),
		);
	}

	/**
	 * Start a run, unless one goes on. The caller holds the lock of the sources.
	 *
	 * @param string $source_uuid Source uuid.
	 * @param int    $actor       Who starts it.
	 * @param bool   $clears      Whether each file leaves the source once it is copied, so that room for one is enough.
	 * @return 'ok'|'no_space'|'failed'
	 */
	public function start( string $source_uuid, int $actor, bool $clears = false ): string {
		$run   = $this->runs()->get( $source_uuid );
		$state = null === $run ? null : $this->state( $source_uuid, $run );
		if ( 'copying' === ( $state[0] ?? null ) ) {
			return 'ok';
		}
		$totals = $this->totals( $source_uuid );
		$since  = null === $totals ? null : $this->store()->last_event();
		if ( null === $since ) {
			return 'failed';
		}
		if ( 0 === $totals['files'] ) {
			$this->runs()->forget( $source_uuid );
			return 'ok';
		}
		if ( ! $clears && 'server' === $this->file_store()->destination() ) {
			$free = $this->copier()->free();
			if ( null !== $free && $totals['bytes'] + Free_Library_Copy_Into_Library::MARGIN > $free ) {
				return 'no_space';
			}
		}
		$this->runs()->start( $source_uuid, $actor, $since );
		if ( ! class_exists( 'Free_Library_Source_Copy_Job_Handler', false ) ) {
			require_once dirname( __DIR__ ) . '/core/class-free-library-source-copy-job-handler.php';
		}
		$jobs    = $this->job_store();
		$command = Free_Library_Source_Copy_Job_Handler::build_command();
		try {
			$queued = null === $jobs || null === $command ? null : $jobs->enqueue( $command );
		} catch ( Throwable $exception ) {
			$queued = null;
		}
		if ( 'ok' !== ( $queued['state'] ?? null ) ) {
			// Without a job there is no run.
			$this->runs()->forget( $source_uuid );
			return 'failed';
		}
		if ( isset( $this->ports['wake'] ) ) {
			call_user_func( $this->ports['wake'] );
		}
		return 'ok';
	}

	/**
	 * Stop the run of a source after the slice it is in. The caller holds the lock of the sources.
	 *
	 * @param string $source_uuid Source uuid.
	 */
	public function stop( string $source_uuid ): void {
		$run = $this->runs()->get( $source_uuid );
		if ( null !== $run && 'copying' === $run['state'] ) {
			$this->runs()->update( $source_uuid, $run['run'], array( 'state' => 'stopped' ) );
		}
	}

	/**
	 * Drop what is remembered of a source, as when it is removed.
	 *
	 * @param string $source_uuid Source uuid.
	 */
	public function forget( string $source_uuid ): void {
		$this->runs()->forget( $source_uuid );
	}

	/**
	 * The state of a run on record, and why it ended early. A run that says it
	 * goes on without a job to do it has stopped, unless it has just ended.
	 *
	 * @param string              $source_uuid Source uuid.
	 * @param array<string,mixed> $run         Record.
	 * @return array{'copying'|'stopped'|'idle',string|null}|null Null when the jobs cannot be read.
	 */
	private function state( string $source_uuid, array $run ): ?array {
		$reason = $run['reason'];
		if ( 'copying' === $run['state'] ) {
			$jobs = $this->job_store();
			try {
				$pending = null === $jobs ? null : $jobs->earliest_pending(
					array(
						'schema_version' => 1,
						'kinds'          => array( 'source_copy' ),
					)
				);
			} catch ( Throwable $exception ) {
				$pending = null;
			}
			if ( 'ok' !== ( $pending['state'] ?? null ) ) {
				return null;
			}
			if ( null !== $pending['available_at'] ) {
				return array( 'copying', null );
			}
			// The run may have ended since its record was read.
			$now = $this->runs()->now( $source_uuid );
			if ( null === $now ) {
				return array( 'idle', null );
			}
			$reason = 'copying' === $now['state'] ? 'interrupted' : $now['reason'];
		}
		return array( 'stopped', null === $reason ? null : Free_Library_Copy_Into_Library::sentence( $reason ) );
	}

	/**
	 * The numbers of a source.
	 *
	 * @param string $source_uuid Source uuid.
	 * @return array{files:int,bytes:int,unsized:int,waiting:int,copied:int,left_out:int}|null
	 */
	private function totals( string $source_uuid ): ?array {
		$store  = $this->store();
		$source = null === $store ? null : $store->source( $source_uuid );
		return isset( $source['id'] ) ? $store->totals( $source['id'] ) : null;
	}

	/** The copy store. */
	private function store(): ?object {
		$this->ports['store'] ??= Free_Library_Source_Composition::copy_store();
		return $this->ports['store'] ?? null;
	}

	/** The run records. */
	private function runs(): object {
		$this->ports['runs'] ??= new Free_Library_Source_Copy_Runs();
		return $this->ports['runs'];
	}

	/** The job store. */
	private function job_store(): ?object {
		if ( ! isset( $this->ports['job_store'] ) ) {
			require_once dirname( __DIR__ ) . '/core/class-free-library-durable-job-runner-trigger.php';
			$this->ports['job_store'] = Free_Library_Durable_Job_Runner_Trigger::compose_store();
		}
		return $this->ports['job_store'] ?? null;
	}

	/** Where files are stored. */
	private function file_store(): object {
		$this->ports['file_store'] ??= new Free_Library_File_Store();
		return $this->ports['file_store'];
	}

	/** The copier, which knows the room on the disk. */
	private function copier(): object {
		$this->ports['copier'] ??= new Free_Library_Copy_Into_Library();
		return $this->ports['copier'];
	}
}

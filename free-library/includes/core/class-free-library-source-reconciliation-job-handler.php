<?php
/**
 * Durable job that reconciles a source with what a completed scan found (ADR-0183).
 *
 * It runs between analysis and matching and works from the state of the
 * tables, so every part can be repeated: files the scan did not see are looked
 * for, links whose file is gone follow it or are marked missing, and links
 * whose file changed are held or accept the change. Matching starts at the end.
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
foreach (
	array(
		'Free_Library_Source_Matching_Job_Handler' => 'class-free-library-source-matching-job-handler.php',
	) as $free_library_class => $free_library_file
) {
	if ( ! class_exists( $free_library_class, false ) ) {
		require_once __DIR__ . '/' . $free_library_file;
	}
}
unset( $free_library_class, $free_library_file );

/**
 * Execute one bounded source_reconciliation durable-job slice.
 */
final class Free_Library_Source_Reconciliation_Job_Handler implements Free_Library_Durable_Job_Handler {
	use Free_Library_Source_Job;

	const SCHEMA_VERSION             = 1;
	const JOB_KIND                   = 'source_reconciliation';
	const MAX_ATTEMPTS               = 5;
	const SLICE_BUDGET_SECONDS       = 15.0;
	const RETRY_DELAY_SECONDS        = 5;
	const DEFAULT_MEMORY_BYTES       = 134217728;
	const FAILURE_FINGERPRINT_DOMAIN = 'free-library/source-reconciliation-failure/v1';
	/**
	 * Files or links taken at a time. Above BRAKE_MOST, so that a slice that
	 * starts again with the files the last one held back still gets further.
	 */
	const PAGE = 100;
	/** Files a scan may mark missing without a question, however small the source. */
	const BRAKE_LEAST = 5;
	/** And however large it is. */
	const BRAKE_MOST = 50;

	/**
	 * Store of what was not seen.
	 *
	 * @var object
	 */
	private $store;

	/**
	 * Scan store, for unseen_objects().
	 *
	 * @var object
	 */
	private $scan_store;

	/**
	 * Link store.
	 *
	 * @var object
	 */
	private $link_store;

	/**
	 * Capture the ports and the slice budget.
	 *
	 * @param Free_Library_Source_Opener $opener Opens a source's files.
	 * @param object                     $source_registry     Source registry exposing read_configuration().
	 * @param object                     $store               Reconciliation store.
	 * @param object                     $scan_store          Scan store exposing unseen_objects().
	 * @param object                     $link_store          Link store.
	 * @param callable                   $enqueue             Callable enqueueing one durable job command.
	 * @param callable|null              $clock               Clock returning Unix seconds.
	 * @param callable|null              $memory_usage        Memory-usage port returning bytes.
	 * @param int|null                   $memory_budget_bytes Memory budget in bytes.
	 * @throws InvalidArgumentException When a dependency or budget is invalid.
	 */
	public function __construct( Free_Library_Source_Opener $opener, object $source_registry, object $store, object $scan_store, object $link_store, callable $enqueue, ?callable $clock = null, ?callable $memory_usage = null, ?int $memory_budget_bytes = null ) {
		if ( ! method_exists( $store, 'mark_absent' ) || ! method_exists( $scan_store, 'unseen_objects' ) || ! method_exists( $link_store, 'repoint' ) ) {
			throw new InvalidArgumentException( 'Invalid source reconciliation handler dependency.' );
		}
		$this->set_job_ports( $opener, $source_registry, $enqueue, $clock, $memory_usage, $memory_budget_bytes );
		$this->store      = $store;
		$this->scan_store = $scan_store;
		$this->link_store = $link_store;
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
	 * Build one source_reconciliation command.
	 *
	 * The run that analysis starts has the same name every time, so a repeat
	 * finds it. Every other run has a name of its own: one asked for by a
	 * person, and the slice that goes on where another stopped.
	 *
	 * @param string   $source_id    Source UUID.
	 * @param int      $generation   Current source generation.
	 * @param string   $scan_id      Completed scan reference.
	 * @param int|null $confirmed_by Who confirmed that the files are gone, or null.
	 * @param bool     $first        Whether this is the run that follows analysis.
	 * @return array<string,mixed>|null Command envelope or null when invalid.
	 */
	public static function build_command( string $source_id, int $generation, string $scan_id, ?int $confirmed_by = null, bool $first = false ): ?array {
		if ( ! self::valid_scan_ref( $scan_id ) || ( null !== $confirmed_by && $confirmed_by < 1 ) ) {
			return null;
		}
		$payload = array(
			'schema_version' => self::SCHEMA_VERSION,
			'scan_id'        => $scan_id,
			'confirmed_by'   => null === $confirmed_by ? null : 'user_' . $confirmed_by,
			'run_id'         => 'run_' . ( $first ? substr( hash( 'sha256', $scan_id ), 0, 32 ) : bin2hex( random_bytes( 16 ) ) ),
			'batch_limit'    => self::PAGE,
		);
		return self::command_envelope( self::JOB_KIND, $source_id, $generation, $payload, self::MAX_ATTEMPTS );
	}

	/**
	 * Execute one bounded slice: absent files, lost links, changed links, then matching.
	 *
	 * @param array<string,mixed> $job_envelope Claimed durable job envelope.
	 * @return array<string,mixed>
	 */
	public function handle( array $job_envelope ): array {
		$envelope = self::open_envelope( $job_envelope, self::JOB_KIND, array( 'schema_version', 'scan_id', 'confirmed_by', 'run_id', 'batch_limit' ) );
		if ( null === $envelope ) {
			return $this->fail_result( 'invalid_envelope' );
		}
		$confirmed = $envelope['payload']['confirmed_by'];
		if ( null !== $confirmed && ( ! is_string( $confirmed ) || 1 !== preg_match( '/^user_([1-9][0-9]{0,15})$/D', $confirmed ) ) ) {
			return $this->fail_result( 'invalid_envelope' );
		}
		$run = array(
			'source_uuid'  => $envelope['source_id'],
			'generation'   => $envelope['source_configuration_generation'],
			'scan_ref'     => $envelope['payload']['scan_id'],
			'confirmed_by' => null === $confirmed ? null : (int) substr( $confirmed, strlen( 'user_' ) ),
			'limit'        => $envelope['payload']['batch_limit'],
			// Matching has been there after the first run; after a confirmation it has to look again.
			'matching_id'  => null === $confirmed ? null : $envelope['payload']['run_id'],
		);

		$context = $this->resolve_source( $run['source_uuid'], $run['generation'] );
		if ( isset( $context['retry'] ) ) {
			return $this->retry_result( $context['retry'] );
		}
		if ( isset( $context['refusal'] ) ) {
			// Without its root no file can be looked for; what the tables say is still acted on.
			if ( ! in_array( $context['refusal'], array( 'source_roots_unavailable', 'root_refused', 'root_not_configured' ), true ) ) {
				return $this->fail_result( $context['refusal'] );
			}
		}
		$run['started_at'] = $this->now_seconds();
		if ( null === $run['started_at'] ) {
			return $this->retry_result( 'clock_unavailable' );
		}
		$read = $this->ask( $this->store, 'scan', $run['scan_ref'] );
		if ( 'ok' !== $read['state'] ) {
			return 'unavailable' === $read['state'] ? $this->retry_result( $read['reason_code'] ) : $this->fail_result( $read['reason_code'] );
		}
		$run['scan_id'] = $read['scan']['id'];
		$run['actor']   = $run['confirmed_by'] ?? $read['scan']['created_by'];

		$result = isset( $context['files'] ) ? $this->absent_files( $run, $context['files'], $context['remote'] ) : null;
		$result = $result ?? $this->links( $run, 'lost_links' );
		$result = $result ?? $this->links( $run, 'changed_links' );
		return $result ?? $this->enqueue_matching( $run );
	}

	/**
	 * Look for the files the scan did not see, and mark those that are gone.
	 *
	 * A file whose content is in another file has moved and is marked at once.
	 * The others are marked at the end of the list, all or none: beyond the
	 * brake only a person can say that they are gone, and from there on only
	 * files that may have moved are still looked for.
	 *
	 * Each look at a file on another server is a request, so there the time is
	 * checked between files.
	 *
	 * @param array<string,mixed>       $run    This run.
	 * @param Free_Library_Source_Files $files  The source's files.
	 * @param bool                      $remote Whether they are on another server.
	 * @return array<string,mixed>|null A result that ends the slice, or null to go on.
	 */
	private function absent_files( array $run, Free_Library_Source_Files $files, bool $remote ): ?array {
		$gone    = array();
		$settled = 0;
		$left    = 0;
		$after   = 0;
		$size    = $this->size( $run );
		if ( null === $size ) {
			return $this->retry_result( 'source_size_unreadable' );
		}
		while ( true ) {
			$page = $this->ask(
				$this->scan_store,
				'unseen_objects',
				array(
					'schema_version' => 1,
					'scan_ref'       => $run['scan_ref'],
					'after_id'       => $after,
					'limit'          => $run['limit'],
				)
			);
			if ( 'ok' !== $page['state'] ) {
				return $this->refused( $page );
			}
			$answer = $files->answers();
			if ( 'ready' !== $answer ) {
				return $remote ? $this->not_answering( $answer ) : null;
			}
			$objects = $page['objects'];
			if ( count( $gone ) > self::brake( $size ) ) {
				$elsewhere = $this->ask( $this->store, 'moved_to', $run['scan_ref'], array_column( $objects, 'id' ) );
				if ( 'ok' !== $elsewhere['state'] ) {
					return $this->refused( $elsewhere );
				}
				$objects = array_values( array_filter( $objects, static fn( array $object ): bool => in_array( $object['id'], $elsewhere['moved'], true ) ) );
			}
			$seen   = array();
			$absent = array();
			$next   = $page['next_after_id'];
			foreach ( $objects as $index => $object ) {
				$found = $files->look( $object['source_locator'] );
				if ( 'present' === $found ) {
					$seen[] = $object['id'];
				} elseif ( 'absent' === $found ) {
					$absent[] = $object['id'];
				} elseif ( ! $remote ) {
					return null;
				} else {
					// A server that answers for the folder but not for one file leaves that file unseen.
					$answer = $files->answers();
					if ( 'ready' !== $answer ) {
						return $this->not_answering( $answer );
					}
					++$left;
				}
				if ( $remote && isset( $objects[ $index + 1 ] ) && $this->budget_spent( $run['started_at'] ) ) {
					$next = $object['id'];
					break;
				}
			}
			$answer = $files->answers();
			if ( 'ready' !== $answer ) {
				return $remote ? $this->not_answering( $answer ) : null;
			}
			$saw = $this->ask( $this->store, 'saw', $run['scan_ref'], $seen );
			if ( 'ok' !== $saw['state'] ) {
				return $this->refused( $saw );
			}
			$marked = $absent;
			if ( null === $run['confirmed_by'] ) {
				$moved = $this->ask( $this->store, 'moved_to', $run['scan_ref'], $absent );
				if ( 'ok' !== $moved['state'] ) {
					return $this->refused( $moved );
				}
				$marked = $moved['moved'];
				$gone   = array_merge( $gone, array_values( array_diff( $absent, $marked ) ) );
			}
			$written = $this->ask( $this->store, 'mark_absent', $run['scan_ref'], $marked );
			if ( 'ok' !== $written['state'] ) {
				return $this->refused( $written );
			}
			if ( null === $next ) {
				break;
			}
			$after    = $next;
			$settled += count( $seen ) + count( $marked );
			// The next slice starts over with what is left, so this one must have settled more than it has to look at again.
			if ( $settled > count( $gone ) + $left && $this->budget_spent( $run['started_at'] ) ) {
				return $this->enqueue_again( $run );
			}
			// Files the server cannot tell about must not keep this slice going for ever. The next scan asks again.
			if ( $left > 0 && $this->budget_spent( $run['started_at'] ) ) {
				return null;
			}
		}
		if ( array() === $gone ) {
			return null;
		}
		$size = $this->size( $run );
		if ( null === $size ) {
			return $this->retry_result( 'source_size_unreadable' );
		}
		// Nothing left of a source looks like a wrong disk, however few its files.
		if ( count( $gone ) > self::brake( $size ) || count( $gone ) >= $size ) {
			return null;
		}
		$written = $this->ask( $this->store, 'mark_absent', $run['scan_ref'], $gone );
		return 'ok' === $written['state'] ? null : $this->refused( $written );
	}

	/**
	 * End a slice because another server's folder does not answer.
	 *
	 * @param string $answer `unreachable`, `missing` or `refused`.
	 * @return array<string,mixed> Handler result.
	 */
	private function not_answering( string $answer ): array {
		return 'unreachable' === $answer ? $this->retry_later( 'source_unreachable' ) : $this->fail_result( 'source_' . $answer );
	}

	/**
	 * How many files of a source may be marked without a question.
	 *
	 * @param int $size Files the source holds.
	 */
	private static function brake( int $size ): int {
		return min( self::BRAKE_MOST, max( self::BRAKE_LEAST, intdiv( $size, 5 ) ) );
	}

	/**
	 * How many files the source holds.
	 *
	 * @param array<string,mixed> $run This run.
	 */
	private function size( array $run ): ?int {
		$size = $this->ask( $this->store, 'source_size', $run['source_uuid'] );
		return 'ok' === $size['state'] ? $size['size'] : null;
	}

	/**
	 * What a refusal about the scan means for the slice. A newer scan leaves the
	 * absent files to its own run.
	 *
	 * @param array<string,mixed> $result Store result that is not ok.
	 * @return array<string,mixed>|null A result that ends the slice, or null to go on with the links.
	 */
	private function refused( array $result ): ?array {
		if ( 'superseded' === $result['reason_code'] ) {
			return null;
		}
		return 'unavailable' === $result['state'] ? $this->retry_result( $result['reason_code'] ) : $this->fail_result( $result['reason_code'] );
	}

	/**
	 * Act on a source's lost or changed links, one at a time.
	 *
	 * A link that another command changed in between is left to the next run.
	 *
	 * @param array<string,mixed> $run   This run.
	 * @param string              $query lost_links or changed_links.
	 * @return array<string,mixed>|null A result that ends the slice, or null to go on.
	 */
	private function links( array $run, string $query ): ?array {
		$settled = false;
		$after   = 0;
		while ( true ) {
			$page = $this->ask( $this->store, $query, $run['source_uuid'], $after, $run['limit'] );
			if ( 'ok' !== $page['state'] ) {
				return 'unavailable' === $page['state'] ? $this->retry_result( $page['reason_code'] ) : $this->fail_result( $page['reason_code'] );
			}
			foreach ( $page['links'] as $link ) {
				$done = 'lost_links' === $query ? $this->lost( $run, $link ) : $this->changed( $run, $link );
				if ( 'unavailable' === $done['state'] ) {
					return $this->retry_result( $done['reason_code'] );
				}
				$settled = $settled || isset( $done['link'] );
			}
			if ( null === $page['next_after_id'] ) {
				return null;
			}
			$after = $page['next_after_id'];
			// Held links stay in the list, so a slice that changed none would only be repeated by the next.
			if ( $settled && $this->budget_spent( $run['started_at'] ) ) {
				return $this->enqueue_again( $run );
			}
		}
	}

	/**
	 * Point a lost link at its content's new file, or mark it missing.
	 *
	 * @param array<string,mixed> $run  This run.
	 * @param array<string,mixed> $link Link as lost_links() gives it.
	 * @return array<string,mixed> The link store's result, or an ok one when there was nothing to do.
	 */
	private function lost( array $run, array $link ): array {
		$command = array(
			'link_uuid'         => $link['link_uuid'],
			'expected_revision' => $link['revision'],
			'scan_id'           => $run['scan_id'],
			'actor'             => $run['actor'],
		);
		if ( null !== $link['target'] ) {
			return $this->ask(
				$this->link_store,
				'repoint',
				$command + array(
					'to_source_object_id' => $link['target']['object_id'],
					'evidence'            => $link['target']['evidence'],
					'reason_code'         => 'full_hash',
				)
			);
		}
		return 'missing' === $link['state'] ? array(
			'state'       => 'ok',
			'reason_code' => 'accepted',
		) : $this->ask( $this->link_store, 'mark_missing', $command );
	}

	/**
	 * Bring back a link whose file returned, and hold or accept changed content.
	 *
	 * Changed content is accepted for a draft and for a private item, and held
	 * for a published one. A file that may be another book or cannot be opened
	 * is held for every item. A held file is decided again each time, so one
	 * that has its accepted content back is held no longer (ADR-0183, decision 7).
	 * A file that was only touched is accepted as it is, so that a reader's
	 * request need not read all of it to find out.
	 *
	 * @param array<string,mixed> $run  This run.
	 * @param array<string,mixed> $link Link as changed_links() gives it.
	 * @return array<string,mixed> The link store's result.
	 */
	private function changed( array $run, array $link ): array {
		$accept  = null === $link['doubt'] && ( 'publish' !== $link['status'] || 'private' === $link['visibility'] );
		$command = array(
			'link_uuid'         => $link['link_uuid'],
			'expected_revision' => $link['revision'],
			'evidence'          => $link['evidence'],
			'actor'             => $run['actor'],
		);
		if ( 'missing' === $link['state'] ) {
			$cleared = $this->ask( $this->link_store, 'clear_missing', $command + array( 'scan_id' => $run['scan_id'] ) );
			if ( ! $accept || 'ok' !== $cleared['state'] || 'held' !== $cleared['link']['link_state'] ) {
				return $cleared;
			}
			$command['expected_revision'] = $cleared['link']['revision'];
		} elseif ( 'held' === $link['state'] ) {
			if ( ! $accept && ! $link['as_accepted'] ) {
				return array(
					'state'       => 'ok',
					'reason_code' => 'accepted',
				);
			}
		} elseif ( ! $accept && ! $link['as_accepted'] ) {
			return $this->ask( $this->link_store, 'hold', $command + array( 'scan_id' => $run['scan_id'] ) );
		}
		// Somebody may publish the item at this moment, and then its content is for a person to accept.
		return $this->ask( $this->link_store, $link['as_accepted'] ? 'accept_change' : 'accept_unpublished', $command );
	}

	/**
	 * Enqueue the slice that goes on. The queries leave out what is done.
	 *
	 * @param array<string,mixed> $run This run.
	 * @return array<string,mixed> Handler result.
	 */
	private function enqueue_again( array $run ): array {
		return $this->enqueue_command( self::build_command( $run['source_uuid'], $run['generation'], $run['scan_ref'], $run['confirmed_by'] ) );
	}

	/**
	 * Start matching. After a scan the command is the same every time, so a
	 * repeat finds the job already there.
	 *
	 * @param array<string,mixed> $run This run.
	 * @return array<string,mixed> Handler result.
	 */
	private function enqueue_matching( array $run ): array {
		return $this->enqueue_command( Free_Library_Source_Matching_Job_Handler::build_command( $run['source_uuid'], $run['generation'], $run['scan_ref'], null, Free_Library_Source_Matching_Job_Handler::FOLDERS_PER_PAGE, $run['matching_id'] ) );
	}

	/**
	 * Enqueue a command and end the slice.
	 *
	 * @param array<string,mixed>|null $command Command.
	 * @return array<string,mixed> Handler result.
	 */
	private function enqueue_command( ?array $command ): array {
		if ( null === $command ) {
			return $this->fail_result( 'invalid_command' );
		}
		try {
			$result = call_user_func( $this->enqueue, $command );
		} catch ( Throwable $exception ) {
			return $this->retry_result( 'enqueue_failed' );
		}
		if ( is_array( $result ) && 'ok' === ( $result['state'] ?? null ) && 'accepted' === ( $result['reason_code'] ?? null ) ) {
			return $this->complete_result();
		}
		return $this->retry_result( 'enqueue_failed' );
	}

	/**
	 * Call one operation of a store.
	 *
	 * @param object $store     Store.
	 * @param string $operation Operation.
	 * @param mixed  ...$args   Its arguments.
	 * @return array<string,mixed> The store's result, or an unavailable one.
	 */
	private function ask( object $store, string $operation, ...$args ): array {
		try {
			$result = $store->{$operation}( ...$args );
		} catch ( Throwable $exception ) {
			$result = null;
		}
		return is_array( $result ) && is_string( $result['state'] ?? null ) && is_string( $result['reason_code'] ?? null ) ? $result : array(
			'state'       => 'unavailable',
			'reason_code' => 'transient_failure',
		);
	}
}

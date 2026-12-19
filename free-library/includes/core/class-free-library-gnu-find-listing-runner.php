<?php
/**
 * Detached, bounded supervisor for the fixed GNU find listing command.
 *
 * This class is deliberately not a source, storage, or WordPress boundary. It
 * receives an already-attested executable and a freshly resolved directory
 * from a trusted in-process caller. It owns only process supervision and
 * binary-safe NUL-framed output. No process text or path is returned.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Supervise one fixed GNU find listing process and deliver bounded name batches. */
final class Free_Library_Gnu_Find_Listing_Runner {
	const CONTRACT_VERSION             = 1;
	const DEFAULT_MAX_ENTRIES          = 100000;
	const DEFAULT_MAX_TOTAL_NAME_BYTES = 67108864;
	const DEFAULT_MAX_NAME_BYTES       = 4096;
	const DEFAULT_MAX_STDOUT_BYTES     = 67108864;
	const DEFAULT_MAX_STDERR_BYTES     = 1048576;
	const DEFAULT_MAX_WALL_TIME_MS     = 30000;
	const DEFAULT_GRACE_TIME_MS        = 1000;
	const DEFAULT_READ_CHUNK_BYTES     = 8192;
	const MAX_ENTRIES                  = 1000000;
	const MAX_STREAM_BYTES             = 1073741824;
	const MAX_WALL_TIME_MS             = 300000;
	const MAX_GRACE_TIME_MS            = 30000;
	const MAX_READ_CHUNK_BYTES         = 65536;
	const MAX_PATH_BYTES               = 4096;
	const LINUX_SIGCONT                = 18;
	const LINUX_SIGSTOP                = 19;

	/**
	 * Configured byte, entry, and time ceilings keyed by option name.
	 *
	 * @var array<string,int>
	 */
	private $ceilings;

	/**
	 * Native operations used by the runner, keyed by operation name.
	 *
	 * @var array<string,callable>
	 */
	private $native;

	/**
	 * Validate bounded ceilings and native seams only. This constructor does no
	 * filesystem, process, clock, or environment work.
	 *
	 * @param array<mixed,mixed> $ceilings Fixed process/output limits.
	 * @param array<mixed,mixed> $native Narrow native seams used by tests.
	 * @throws InvalidArgumentException When a ceiling or native seam is invalid.
	 */
	public function __construct( array $ceilings = array(), array $native = array() ) {
		$defaults = array(
			'max_entries'          => self::DEFAULT_MAX_ENTRIES,
			'max_total_name_bytes' => self::DEFAULT_MAX_TOTAL_NAME_BYTES,
			'max_name_bytes'       => self::DEFAULT_MAX_NAME_BYTES,
			'max_stdout_bytes'     => self::DEFAULT_MAX_STDOUT_BYTES,
			'max_stderr_bytes'     => self::DEFAULT_MAX_STDERR_BYTES,
			'max_wall_time_ms'     => self::DEFAULT_MAX_WALL_TIME_MS,
			'grace_time_ms'        => self::DEFAULT_GRACE_TIME_MS,
			'read_chunk_bytes'     => self::DEFAULT_READ_CHUNK_BYTES,
		);
		foreach ( $ceilings as $name => $value ) {
			if ( ! is_string( $name ) || ! array_key_exists( $name, $defaults ) || ! is_int( $value ) ) {
				throw new InvalidArgumentException( 'Invalid GNU find runner ceiling.' );
			}
			$defaults[ $name ] = $value;
		}
		if ( $defaults['max_entries'] < 1 || $defaults['max_entries'] > self::MAX_ENTRIES
			|| $defaults['max_total_name_bytes'] < 1 || $defaults['max_total_name_bytes'] > self::MAX_STREAM_BYTES
			|| $defaults['max_name_bytes'] < 1 || $defaults['max_name_bytes'] > 4096
			|| $defaults['max_stdout_bytes'] < 1 || $defaults['max_stdout_bytes'] > self::MAX_STREAM_BYTES
			|| $defaults['max_stderr_bytes'] < 1 || $defaults['max_stderr_bytes'] > self::MAX_STREAM_BYTES
			|| $defaults['max_wall_time_ms'] < 1 || $defaults['max_wall_time_ms'] > self::MAX_WALL_TIME_MS
			|| $defaults['grace_time_ms'] < 1 || $defaults['grace_time_ms'] > self::MAX_GRACE_TIME_MS
			|| $defaults['read_chunk_bytes'] < 1 || $defaults['read_chunk_bytes'] > self::MAX_READ_CHUNK_BYTES ) {
			throw new InvalidArgumentException( 'Invalid GNU find runner ceiling.' );
		}

		$native_defaults = array(
			'proc_open'           => 'proc_open',
			'proc_get_status'     => 'proc_get_status',
			'proc_terminate'      => 'proc_terminate',
			'proc_close'          => 'proc_close',
			'stream_set_blocking' => 'stream_set_blocking',
			'stream_select'       => 'stream_select',
			'fread'               => 'fread',
			'feof'                => 'feof',
			'fclose'              => 'fclose',
			'hrtime'              => 'hrtime',
			'usleep'              => 'usleep',
		);
		foreach ( $native as $name => $callable ) {
			if ( ! is_string( $name ) || ! array_key_exists( $name, $native_defaults ) || ! is_callable( $callable ) ) {
				throw new InvalidArgumentException( 'Invalid GNU find runner native boundary.' );
			}
			$native_defaults[ $name ] = $callable;
		}

		$this->ceilings = $defaults;
		$this->native   = $native_defaults;
	}

	/**
	 * Run exactly one fixed GNU find listing and deliver bounded name batches to
	 * the trusted in-process consumer.
	 *
	 * The executable and working directory have already been attested by the
	 * caller. This method only validates their bounded absolute-path shape; it
	 * does not resolve, stat, or otherwise probe them. The consumer is an
	 * internal composition seam, not an extension callback: it must be the
	 * reviewed finite private-state append. PHP cannot pre-empt a callable that
	 * never returns, so the monotonic limit is not a hostile-callback sandbox.
	 *
	 * @param string   $find_path Attested absolute GNU find executable path.
	 * @param string   $cwd Freshly resolved absolute directory path.
	 * @param callable $consumer Trusted sink called with batches of at most 100 raw non-NUL names.
	 * @return array{state:string,reason_code:string,entry_count:int,byte_count:int}
	 * @internal
	 */
	public function run( string $find_path, string $cwd, callable $consumer ): array {
		if ( ! self::valid_absolute_path( $find_path, false ) || ! self::valid_absolute_path( $cwd, true ) ) {
			return self::result( 'failed', 'invalid_request' );
		}

		$start = $this->clock_ns();
		if ( null === $start ) {
			return self::result( 'unavailable', 'unsupported_environment' );
		}
		$deadline = $this->deadline( $start, $this->ceilings['max_wall_time_ms'] );
		if ( null === $deadline ) {
			return self::result( 'unavailable', 'unsupported_environment' );
		}

		// proc_open() rejects NUL bytes in command-array elements. GNU find's
		// format language therefore receives the two-character escape `\\0`,
		// which emits the required NUL delimiter in the child process.
		$command     = array( $find_path, '-P', '.', '-mindepth', '1', '-maxdepth', '1', '-printf', '%f\\0' );
		$descriptors = array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		);
		$pipes       = array();
		$process     = $this->call_proc_open( $command, $descriptors, $pipes, $cwd );
		if ( false === $process ) {
			return self::result( 'failed', 'process_failed' );
		}
		if ( ! isset( $pipes[1], $pipes[2] ) ) {
			$this->terminate_and_reap( $process, $pipes, $deadline );
			return self::result( 'failed', 'process_failed' );
		}
		if ( isset( $pipes[0] ) ) {
			$this->close_pipe( $pipes[0] );
			unset( $pipes[0] );
		}

		foreach ( array( 1, 2 ) as $stream_id ) {
			if ( ! $this->call( 'stream_set_blocking', $pipes[ $stream_id ], false ) ) {
				$this->terminate_and_reap( $process, $pipes, $deadline );
				return self::result( 'failed', 'transient_failure' );
			}
		}

		$streams          = array(
			1 => $pipes[1],
			2 => $pipes[2],
		);
		$buffers          = array(
			1 => '',
			2 => '',
		);
		$stream_bytes     = array(
			1 => 0,
			2 => 0,
		);
		$batch            = array();
		$entry_count      = 0;
		$total_name_bytes = 0;
		$terminal_status  = null;
		$failure_reason   = null;

		while ( null === $terminal_status || array() !== $streams ) {
			$status = $this->call( 'proc_get_status', $process );
			if ( ! is_array( $status ) || ! array_key_exists( 'running', $status ) || ! is_bool( $status['running'] ) ) {
				$failure_reason = 'process_failed';
				break;
			}
			if ( false === $status['running'] && null === $terminal_status ) {
				$captured = $this->terminal_status_snapshot( $status );
				if ( null === $captured ) {
					$failure_reason = 'process_failed';
					break;
				}
				$terminal_status = $captured;
			}

			foreach ( array_keys( $streams ) as $stream_id ) {
				if ( ! $this->drain_stream( $stream_id, $streams, $buffers, $stream_bytes, $batch, $entry_count, $total_name_bytes, $consumer, $process, $deadline, (bool) $status['running'], $terminal_status, $failure_reason ) ) {
					break 2;
				}
			}

			if ( null !== $failure_reason ) {
				break;
			}
			if ( null !== $terminal_status && array() === $streams ) {
				break;
			}

			$now = $this->clock_ns();
			if ( null === $now ) {
				$failure_reason = 'unsupported_environment';
				break;
			}
			if ( $now >= $deadline ) {
				$failure_reason = 'timeout';
				break;
			}

			$read         = array_values( $streams );
			$write        = array();
			$except       = array();
			$seconds      = 0;
			$microseconds = $this->wait_microseconds( $deadline - $now );
			if ( array() !== $read ) {
				$selected = $this->call_stream_select( $read, $write, $except, $seconds, $microseconds );
				if ( false === $selected ) {
					$failure_reason = 'transient_failure';
					break;
				}
			} else {
				$this->call( 'usleep', min( 10000, max( 1, $microseconds ) ) );
			}
		}

		if ( null !== $failure_reason ) {
			$this->terminate_and_reap( $process, $streams, $deadline );
			return self::result( 'timeout' === $failure_reason ? 'failed' : ( 'unsupported_environment' === $failure_reason ? 'unavailable' : 'failed' ), $failure_reason );
		}

		foreach ( $streams as $stream ) {
			$this->close_pipe( $stream );
		}
		$close_code = $this->call( 'proc_close', $process );
		if ( false === $close_code ) {
			return self::result( 'failed', 'process_failed' );
		}
		$exit_code = $this->exit_code( $terminal_status, $close_code );
		if ( null === $exit_code || 0 !== $exit_code ) {
			return self::result( 'failed', 'process_failed' );
		}
		$completed_at = $this->clock_ns();
		if ( null === $completed_at ) {
			return self::result( 'unavailable', 'unsupported_environment' );
		}
		if ( $completed_at >= $deadline ) {
			return self::result( 'failed', 'timeout' );
		}

		if ( array() !== $batch ) {
			$delivery_failure = $this->deliver_final_batch( $batch, $consumer, $deadline );
			if ( null !== $delivery_failure ) {
				return self::result( 'unsupported_environment' === $delivery_failure ? 'unavailable' : 'failed', $delivery_failure );
			}
		}

		return self::result( 'ok', 'accepted', $entry_count, $total_name_bytes );
	}

	/**
	 * Build the finite listing result envelope.
	 *
	 * @param string $state Result state.
	 * @param string $reason Result reason code.
	 * @param int    $entry_count Number of names accepted, if any.
	 * @param int    $byte_count Total name bytes accepted, if any.
	 * @return array{state:string,reason_code:string,entry_count:int,byte_count:int} Result fields.
	 */
	private static function result( string $state, string $reason, int $entry_count = 0, int $byte_count = 0 ): array {
		return array(
			'state'       => $state,
			'reason_code' => $reason,
			'entry_count' => $entry_count,
			'byte_count'  => $byte_count,
		);
	}

	/**
	 * Drain one nonblocking stream and parse complete NUL-delimited frames.
	 *
	 * @param int                      $stream_id Stream identifier, 1 for stdout or 2 for stderr.
	 * @param array<int,resource>      $streams Open output streams keyed by identifier.
	 * @param array<int,string>        $buffers Partial stdout frame buffers keyed by identifier.
	 * @param array<int,int>           $stream_bytes Bytes read from each output stream.
	 * @param array<int,string>        $batch Names waiting for delivery to the consumer.
	 * @param int                      $entry_count Number of complete names accepted so far.
	 * @param int                      $total_name_bytes Total bytes in accepted names.
	 * @param callable                 $consumer Trusted callback receiving bounded name batches.
	 * @param mixed                    $process Opaque native process handle.
	 * @param int                      $deadline Absolute monotonic deadline in nanoseconds.
	 * @param bool                     $process_running Whether the child was reported as running.
	 * @param array<string,mixed>|null $terminal_status Captured child status, when available.
	 * @param string|null              $failure_reason Failure reason to set when processing stops.
	 * @return bool Whether stream processing can continue.
	 */
	private function drain_stream( int $stream_id, array &$streams, array &$buffers, array &$stream_bytes, array &$batch, int &$entry_count, int &$total_name_bytes, callable $consumer, $process, int $deadline, bool $process_running, ?array &$terminal_status, ?string &$failure_reason ): bool {
		$remaining  = $this->ceilings[ 1 === $stream_id ? 'max_stdout_bytes' : 'max_stderr_bytes' ] - $stream_bytes[ $stream_id ];
		$chunk_size = min( $this->ceilings['read_chunk_bytes'], $remaining + 1 );
		if ( 1 === $stream_id ) {
			$frame_remaining = $this->ceilings['max_name_bytes'] - strlen( $buffers[1] );
			$chunk_size      = min( $chunk_size, $frame_remaining + 1 );
		}
		if ( $chunk_size < 1 ) {
			$failure_reason = 'quota_exceeded';
			return false;
		}
		$chunk = $this->call( 'fread', $streams[ $stream_id ], $chunk_size );
		if ( false === $chunk ) {
			$failure_reason = 'transient_failure';
			return false;
		}
		if ( '' !== $chunk ) {
			$bytes                       = strlen( $chunk );
			$stream_bytes[ $stream_id ] += $bytes;
			$limit                       = 1 === $stream_id ? $this->ceilings['max_stdout_bytes'] : $this->ceilings['max_stderr_bytes'];
			if ( $stream_bytes[ $stream_id ] > $limit ) {
				$failure_reason = 'quota_exceeded';
				return false;
			}
			if ( 1 === $stream_id ) {
				$buffers[1] .= $chunk;
				while ( false !== ( $position = strpos( $buffers[1], "\0" ) ) ) {
					$name       = substr( $buffers[1], 0, $position );
					$buffers[1] = substr( $buffers[1], $position + 1 );
					if ( '' === $name ) {
						$failure_reason = 'malformed_output';
						return false;
					}
					$name_length = strlen( $name );
					if ( $name_length > $this->ceilings['max_name_bytes'] ) {
						$failure_reason = 'quota_exceeded';
						return false;
					}
					if ( $entry_count >= $this->ceilings['max_entries'] || $total_name_bytes > $this->ceilings['max_total_name_bytes'] - $name_length ) {
						$failure_reason = 'quota_exceeded';
						return false;
					}
					++$entry_count;
					$total_name_bytes += $name_length;
					$batch[]           = $name;
					if ( count( $batch ) >= min( 100, $this->ceilings['max_entries'] ) ) {
						$delivery_failure = $this->deliver_live_batch( $batch, $consumer, $process, $deadline, $process_running, $terminal_status );
						if ( null !== $delivery_failure ) {
							$failure_reason = $delivery_failure;
							return false;
						}
						$batch = array();
					}
				}
				if ( strlen( $buffers[1] ) > $this->ceilings['max_name_bytes'] ) {
					$failure_reason = 'quota_exceeded';
					return false;
				}
			}
		}
		if ( $this->call( 'feof', $streams[ $stream_id ] ) ) {
			if ( 1 === $stream_id && '' !== $buffers[1] ) {
				$failure_reason = 'malformed_output';
				return false;
			}
			$this->close_pipe( $streams[ $stream_id ] );
			unset( $streams[ $stream_id ] );
		}
		return true;
	}

	/**
	 * Suspend a live fixed child around one trusted bounded consumer call.
	 *
	 * PHP cannot pre-empt arbitrary in-process code. The producer therefore
	 * supplies only its reviewed, busy-timeout-zero SQLite batch append. Pausing
	 * the child prevents a slow finite append from filling either pipe while the
	 * event loop is outside stream_select(); the monotonic deadline is checked
	 * immediately before and after the call.
	 *
	 * @param array<int,string>        $batch Names passed to the consumer.
	 * @param callable                 $consumer Trusted callback for the batch.
	 * @param mixed                    $process Opaque native process handle.
	 * @param int                      $deadline Absolute monotonic deadline in nanoseconds.
	 * @param bool                     $process_running Whether the child was reported as running.
	 * @param array<string,mixed>|null $terminal_status Captured child status, when available.
	 * @return string|null Failure reason, or null when the batch was delivered in budget.
	 */
	private function deliver_live_batch( array $batch, callable $consumer, $process, int $deadline, bool $process_running, ?array &$terminal_status ): ?string {
		$before = $this->clock_ns();
		if ( null === $before ) {
			return 'unsupported_environment';
		}
		if ( $before >= $deadline ) {
			return 'timeout';
		}

		$paused = false;
		if ( $process_running ) {
			$paused = true === $this->call( 'proc_terminate', $process, self::LINUX_SIGSTOP );
			if ( ! $paused ) {
				$status = $this->call( 'proc_get_status', $process );
				if ( ! is_array( $status ) || ! isset( $status['running'] ) || ! is_bool( $status['running'] ) ) {
					return 'process_failed';
				}
				if ( $status['running'] ) {
					return 'process_failed';
				}
				$captured = $this->terminal_status_snapshot( $status );
				if ( null === $captured ) {
					return 'process_failed';
				}
				$terminal_status = $captured;
			}
		}

		$delivered = $this->deliver_batch( $batch, $consumer );
		$resumed   = true;
		if ( $paused ) {
			$resumed = true === $this->call( 'proc_terminate', $process, self::LINUX_SIGCONT );
			if ( ! $resumed ) {
				$status = $this->call( 'proc_get_status', $process );
				if ( is_array( $status ) && isset( $status['running'] ) && false === $status['running'] ) {
					$captured = $this->terminal_status_snapshot( $status );
					if ( null === $captured ) {
						return 'process_failed';
					}
					$terminal_status = $captured;
					$resumed         = true;
				}
			}
		}

		$after = $this->clock_ns();
		if ( ! $resumed ) {
			return 'process_failed';
		}
		if ( null === $after ) {
			return 'unsupported_environment';
		}
		if ( $after >= $deadline ) {
			return 'timeout';
		}
		return $delivered ? null : 'transient_failure';
	}

	/**
	 * Deliver the final partial batch after the child has been reaped.
	 *
	 * There is no live child to suspend at this point, but the trusted finite
	 * callback remains part of the same monotonic run budget. Check immediately
	 * before and after it, with the same reason precedence as live delivery.
	 *
	 * @param array<int,string> $batch Names passed to the consumer.
	 * @param callable          $consumer Trusted callback for the batch.
	 * @param int               $deadline Absolute monotonic deadline in nanoseconds.
	 * @return string|null Failure reason, or null when the batch was delivered in budget.
	 */
	private function deliver_final_batch( array $batch, callable $consumer, int $deadline ): ?string {
		$before = $this->clock_ns();
		if ( null === $before ) {
			return 'unsupported_environment';
		}
		if ( $before >= $deadline ) {
			return 'timeout';
		}

		$delivered = $this->deliver_batch( $batch, $consumer );
		$after     = $this->clock_ns();
		if ( null === $after ) {
			return 'unsupported_environment';
		}
		if ( $after >= $deadline ) {
			return 'timeout';
		}
		return $delivered ? null : 'transient_failure';
	}

	/**
	 * Retain only the finite process fields used for the later exit decision.
	 *
	 * @param array<mixed,mixed> $status Native process status values.
	 * @return array<string,mixed>|null
	 */
	private function terminal_status_snapshot( array $status ): ?array {
		if ( ! isset( $status['running'] ) || ! is_bool( $status['running'] ) || $status['running'] ) {
			return null;
		}
		return array(
			'running'  => false,
			'signaled' => isset( $status['signaled'] ) && is_bool( $status['signaled'] ) ? $status['signaled'] : false,
			'termsig'  => isset( $status['termsig'] ) && is_int( $status['termsig'] ) ? $status['termsig'] : 0,
			'exitcode' => isset( $status['exitcode'] ) && is_int( $status['exitcode'] ) ? $status['exitcode'] : -1,
		);
	}

	/**
	 * Deliver one bounded batch to the trusted consumer.
	 *
	 * @param array<int,string> $batch Names passed to the consumer.
	 * @param callable          $consumer Trusted callback for the batch.
	 * @return bool Whether the callback completed without throwing or returning false.
	 */
	private function deliver_batch( array $batch, callable $consumer ): bool {
		try {
			return false !== call_user_func( $consumer, $batch );
		} catch ( Throwable $exception ) {
			return false;
		}
	}

	/**
	 * Terminate a process, drain/close known pipes, and reap it.
	 *
	 * The deadline is reused for ordinary failures; timeout receives a bounded
	 * grace period followed by SIGKILL. proc_close() is called only after the
	 * parent pipes have been closed, avoiding a pipe-drain deadlock.
	 *
	 * Signals target the direct child only; this does not guarantee cancellation
	 * of arbitrary descendants or a task blocked in an uninterruptible kernel state.
	 *
	 * @param mixed            $process Opaque native process handle.
	 * @param array<int,mixed> $pipes Parent pipe handles to close before reaping.
	 * @param int              $deadline Absolute monotonic deadline in nanoseconds.
	 */
	private function terminate_and_reap( $process, array $pipes, int $deadline ): void {
		$this->call( 'proc_terminate', $process, 15 );
		$grace_deadline = $this->deadline( $this->clock_ns() ?? $deadline, $this->ceilings['grace_time_ms'] );
		if ( null === $grace_deadline ) {
			$grace_deadline = $deadline;
		}
		while ( true ) {
			$status = $this->call( 'proc_get_status', $process );
			if ( is_array( $status ) && isset( $status['running'] ) && false === $status['running'] ) {
				break;
			}
			$now = $this->clock_ns();
			if ( null === $now || $now >= $grace_deadline ) {
				$this->call( 'proc_terminate', $process, 9 );
				break;
			}
			$this->call( 'usleep', min( 10000, max( 1, $this->wait_microseconds( $grace_deadline - $now ) ) ) );
		}
		foreach ( $pipes as $pipe ) {
			$this->close_pipe( $pipe );
		}
		$this->call( 'proc_close', $process );
	}

	/**
	 * Resolve an exit code from the captured status and close result.
	 *
	 * @param mixed $status Captured terminal process status.
	 * @param mixed $close_code Result returned by the native close operation.
	 * @return int|null Nonnegative exit code, or null when unavailable or signaled.
	 */
	private function exit_code( mixed $status, mixed $close_code ): ?int {
		if ( is_array( $status ) ) {
			if ( ! empty( $status['signaled'] ) || ( isset( $status['termsig'] ) && is_int( $status['termsig'] ) && $status['termsig'] > 0 ) ) {
				return null;
			}
			if ( isset( $status['exitcode'] ) && is_int( $status['exitcode'] ) && $status['exitcode'] >= 0 ) {
				return $status['exitcode'];
			}
		}
		return is_int( $close_code ) && $close_code >= 0 ? $close_code : null;
	}

	/**
	 * Invoke one configured native operation with the supplied arguments.
	 *
	 * @param string $name Name of the configured native operation.
	 * @param mixed  ...$arguments Arguments forwarded to that operation.
	 * @return mixed Native operation result, or false when invocation throws.
	 */
	private function call( string $name, ...$arguments ): mixed {
		try {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Process failures are intentionally redacted.
			return @call_user_func_array( $this->native[ $name ], $arguments );
		} catch ( Throwable $exception ) {
			return false;
		}
	}

	/**
	 * Call proc_open() while preserving its by-reference pipe output.
	 *
	 * @param array<int,string>            $command Argument vector for the fixed command.
	 * @param array<int,array<int,string>> $descriptors Pipe descriptors supplied to proc_open().
	 * @param array<int,mixed>             $pipes Native pipe handles returned by proc_open().
	 * @param string                       $cwd Working directory passed to proc_open().
	 * @return mixed Native process handle or invocation result.
	 */
	private function call_proc_open( array $command, array $descriptors, array &$pipes, string $cwd ) {
		$arguments = array(
			$command,
			$descriptors,
			&$pipes,
			$cwd,
			array(
				'LC_ALL' => 'C',
				'LANG'   => 'C',
			),
			array( 'bypass_shell' => true ),
		);
		try {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Process failures are intentionally redacted.
			return @call_user_func_array( $this->native['proc_open'], $arguments );
		} catch ( Throwable $exception ) {
			return false;
		}
	}

	/**
	 * Call stream_select() while preserving its by-reference stream arrays.
	 *
	 * @param array<int,mixed> $read Read streams passed to the native call.
	 * @param array<int,mixed> $write Write streams passed to the native call.
	 * @param array<int,mixed> $except Exceptional streams passed to the native call.
	 * @param int              $seconds Timeout seconds passed to stream_select().
	 * @param int              $microseconds Timeout microseconds passed to stream_select().
	 * @return mixed Native stream_select() result or invocation result.
	 */
	private function call_stream_select( array &$read, array &$write, array &$except, int $seconds, int $microseconds ): mixed {
		$arguments = array( &$read, &$write, &$except, $seconds, $microseconds );
		try {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Stream failures are intentionally redacted.
			return @call_user_func_array( $this->native['stream_select'], $arguments );
		} catch ( Throwable $exception ) {
			return false;
		}
	}

	/**
	 * Close a pipe resource when one was supplied.
	 *
	 * @param mixed $pipe Value passed to the native close operation.
	 */
	private function close_pipe( $pipe ): void {
		if ( is_resource( $pipe ) ) {
			$this->call( 'fclose', $pipe );
		}
	}

	/**
	 * Read the monotonic clock through the configured native seam.
	 *
	 * @return int|null Nonnegative nanosecond timestamp, or null when unavailable.
	 */
	private function clock_ns(): ?int {
		$value = $this->call( 'hrtime', true );
		return is_int( $value ) && $value >= 0 ? $value : null;
	}

	/**
	 * Calculate a nanosecond deadline without overflowing the integer range.
	 *
	 * @param int $start Monotonic start timestamp in nanoseconds.
	 * @param int $milliseconds Duration to add in milliseconds.
	 * @return int|null Deadline in nanoseconds, or null on overflow.
	 */
	private function deadline( int $start, int $milliseconds ): ?int {
		$delta = $milliseconds * 1000000;
		return $start <= PHP_INT_MAX - $delta ? $start + $delta : null;
	}

	/**
	 * Convert remaining nanoseconds to the bounded wait interval in microseconds.
	 *
	 * @param int $remaining_ns Remaining monotonic budget in nanoseconds.
	 * @return int Wait interval in microseconds, clamped by the runner limit.
	 */
	private function wait_microseconds( int $remaining_ns ): int {
		$microseconds = intdiv( max( 1, $remaining_ns ), 1000 );
		return min( 100000, max( 1, $microseconds ) );
	}

	/**
	 * Check the lexical form and byte limit of an absolute POSIX path.
	 *
	 * @param string $path Path value to validate.
	 * @param bool   $allow_controls Whether control bytes are allowed in this path.
	 * @return bool Whether the path satisfies the bounded lexical checks.
	 */
	private static function valid_absolute_path( string $path, bool $allow_controls ): bool {
		if ( '' === $path || strlen( $path ) > self::MAX_PATH_BYTES || '/' !== $path[0] || ( strlen( $path ) > 1 && '/' === $path[1] ) || false !== strpos( $path, "\0" ) || false !== strpos( $path, '\\' ) || false !== strpos( $path, '://' ) ) {
			return false;
		}
		if ( ! $allow_controls && 1 === preg_match( '/[\x00-\x1F\x7F]/', $path ) ) {
			return false;
		}
		if ( '/' === $path ) {
			return true;
		}
		if ( '/' === substr( $path, -1 ) || false !== strpos( $path, '//' ) ) {
			return false;
		}
		foreach ( explode( '/', substr( $path, 1 ) ) as $component ) {
			if ( '' === $component || '.' === $component || '..' === $component ) {
				return false;
			}
		}
		return true;
	}
}

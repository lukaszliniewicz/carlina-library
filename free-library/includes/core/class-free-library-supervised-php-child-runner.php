<?php
/**
 * Detached bounded supervisor for one fixed PHP child script.
 *
 * The constructor binds one normalized executable, script, and working
 * directory.  run() accepts only a validated leased envelope and returns a
 * finite redacted supervision result; no process material crosses the
 * boundary.  The child is direct-only and must not create descendants.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Supervised_Php_Child_Protocol' ) ) {
	require_once __DIR__ . '/class-free-library-supervised-php-child-protocol.php';
}

/** Supervise one fixed PHP child request and response exchange. */
final class Free_Library_Supervised_Php_Child_Runner {
	const SCHEMA_VERSION            = 1;
	const DEFAULT_MAX_WALL_TIME_MS  = 120000;
	const DEFAULT_GRACE_TIME_MS     = 1000;
	const DEFAULT_MAX_REQUEST_BYTES = 65536;
	const DEFAULT_MAX_STDOUT_BYTES  = 65536;
	const DEFAULT_MAX_STDERR_BYTES  = 65536;
	const DEFAULT_READ_CHUNK_BYTES  = 8192;
	const MAX_WALL_TIME_MS          = 300000;
	const MAX_GRACE_TIME_MS         = 30000;
	const MAX_STREAM_BYTES          = 1048576;
	const MAX_READ_CHUNK_BYTES      = 65536;
	const MAX_PATH_BYTES            = 4096;

	/**
	 * Constructor-bound PHP executable path.
	 *
	 * @var string
	 */
	private $php_binary;

	/**
	 * Constructor-bound child script path.
	 *
	 * @var string
	 */
	private $child_script;

	/**
	 * Constructor-bound child working directory.
	 *
	 * @var string
	 */
	private $working_directory;

	/**
	 * Configured request, stream, and time ceilings keyed by name.
	 *
	 * @var array<string,int>
	 */
	private $ceilings;

	/**
	 * Native process, stream, clock, and wait operations keyed by name.
	 *
	 * @var array<string,callable>
	 */
	private $native;

	/**
	 * Bind fixed paths, bounded ceilings, and narrow native seams.  No native
	 * process, filesystem, clock, or environment operation occurs here.
	 *
	 * @param string             $php_binary Absolute path to the PHP executable.
	 * @param string             $child_script Absolute path to the fixed child script.
	 * @param string             $working_directory Absolute child working directory.
	 * @param array<mixed,mixed> $ceilings Process and stream limits keyed by name.
	 * @param array<mixed,mixed> $native Test seams for the supported native operations.
	 * @throws InvalidArgumentException When a path, ceiling, or native seam is invalid.
	 */
	public function __construct( string $php_binary, string $child_script, string $working_directory, array $ceilings = array(), array $native = array() ) {
		if ( ! self::valid_absolute_path( $php_binary ) || ! self::valid_absolute_path( $child_script ) || ! self::valid_absolute_path( $working_directory ) ) {
			throw new InvalidArgumentException( 'Invalid supervised PHP child path.' );
		}
		$defaults = array(
			'max_wall_time_ms'  => self::DEFAULT_MAX_WALL_TIME_MS,
			'grace_time_ms'     => self::DEFAULT_GRACE_TIME_MS,
			'max_request_bytes' => self::DEFAULT_MAX_REQUEST_BYTES,
			'max_stdout_bytes'  => self::DEFAULT_MAX_STDOUT_BYTES,
			'max_stderr_bytes'  => self::DEFAULT_MAX_STDERR_BYTES,
			'read_chunk_bytes'  => self::DEFAULT_READ_CHUNK_BYTES,
		);
		foreach ( $ceilings as $name => $value ) {
			if ( ! is_string( $name ) || ! array_key_exists( $name, $defaults ) || ! is_int( $value ) ) {
				throw new InvalidArgumentException( 'Invalid supervised PHP child ceiling.' );
			}
			$defaults[ $name ] = $value;
		}
		if ( $defaults['max_wall_time_ms'] < 1 || $defaults['max_wall_time_ms'] > self::MAX_WALL_TIME_MS
			|| $defaults['grace_time_ms'] < 1 || $defaults['grace_time_ms'] > self::MAX_GRACE_TIME_MS
			|| $defaults['max_request_bytes'] < 1 || $defaults['max_request_bytes'] > self::MAX_STREAM_BYTES
			|| $defaults['max_stdout_bytes'] < 1 || $defaults['max_stdout_bytes'] > self::MAX_STREAM_BYTES
			|| $defaults['max_stderr_bytes'] < 1 || $defaults['max_stderr_bytes'] > self::MAX_STREAM_BYTES
			|| $defaults['read_chunk_bytes'] < 1 || $defaults['read_chunk_bytes'] > self::MAX_READ_CHUNK_BYTES ) {
			throw new InvalidArgumentException( 'Invalid supervised PHP child ceiling.' );
		}

		$native_defaults = array(
			'proc_open'           => 'proc_open',
			'proc_get_status'     => 'proc_get_status',
			'proc_terminate'      => 'proc_terminate',
			'proc_close'          => 'proc_close',
			'stream_set_blocking' => 'stream_set_blocking',
			'stream_select'       => 'stream_select',
			'fread'               => 'fread',
			'fwrite'              => 'fwrite',
			'feof'                => 'feof',
			'fclose'              => 'fclose',
			'hrtime'              => 'hrtime',
			'usleep'              => 'usleep',
		);
		foreach ( $native as $name => $callable ) {
			if ( ! is_string( $name ) || ! array_key_exists( $name, $native_defaults ) || ! is_callable( $callable ) ) {
				throw new InvalidArgumentException( 'Invalid supervised PHP child native boundary.' );
			}
			$native_defaults[ $name ] = $callable;
		}

		$this->php_binary        = $php_binary;
		$this->child_script      = $child_script;
		$this->working_directory = $working_directory;
		$this->ceilings          = $defaults;
		$this->native            = $native_defaults;
	}

	/**
	 * Supervise exactly one direct PHP child request/response exchange.
	 *
	 * The child receives no raw lease token: the protocol carries only the
	 * already redacted leased envelope.  Descendants, shells, and arbitrary
	 * environment/argv support are intentionally outside this boundary.
	 *
	 * @param array<string,mixed> $job_envelope Leased envelope passed to the protocol validator.
	 * @return array<string,mixed> Redacted supervision result for the exchange.
	 */
	public function run( array $job_envelope ): array {
		$request = Free_Library_Supervised_Php_Child_Protocol::prepare_request( $job_envelope );
		if ( 'accepted' !== $request['state'] || 'accepted' !== $request['reason_code'] || ! is_string( $request['payload'] ) || ! is_string( $request['request_fingerprint'] ) ) {
			return self::result( 'failed', 'invalid_request' );
		}
		$request_payload = $request['payload'];
		if ( strlen( $request_payload ) > $this->ceilings['max_request_bytes'] ) {
			return self::result( 'failed', 'quota_exceeded' );
		}

		$start = $this->clock_ns();
		if ( null === $start ) {
			return self::result( 'unavailable', 'unsupported_environment' );
		}
		$deadline = $this->deadline( $start, $this->ceilings['max_wall_time_ms'] );
		if ( null === $deadline ) {
			return self::result( 'unavailable', 'unsupported_environment' );
		}

		$command     = array(
			$this->php_binary,
			'-d',
			'display_errors=0',
			'-d',
			'log_errors=0',
			'-d',
			'html_errors=0',
			'-d',
			'max_execution_time=0',
			'-d',
			'memory_limit=256M',
			'-d',
			'zend.exception_ignore_args=1',
			'-f',
			$this->child_script,
		);
		$descriptors = array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		);
		$pipes       = array();
		$process     = $this->call_proc_open( $command, $descriptors, $pipes, $this->working_directory );
		if ( false === $process ) {
			return self::result( 'failed', 'process_failed' );
		}
		if ( ! isset( $pipes[0], $pipes[1], $pipes[2] ) ) {
			$this->terminate_and_reap( $process, $pipes, $deadline );
			return self::result( 'failed', 'process_failed' );
		}

		foreach ( array( 0, 1, 2 ) as $pipe_id ) {
			if ( true !== $this->call( 'stream_set_blocking', $pipes[ $pipe_id ], false ) ) {
				$this->terminate_and_reap( $process, $pipes, $deadline );
				return self::result( 'failed', 'transient_failure' );
			}
		}

		$offset          = 0;
		$request_length  = strlen( $request_payload );
		$stdin_open      = true;
		$streams         = array(
			1 => $pipes[1],
			2 => $pipes[2],
		);
		$stdout          = '';
		$stderr          = '';
		$terminal_status = null;
		$failure_reason  = null;

		while ( $stdin_open || null === $terminal_status || array() !== $streams ) {
			$status = $this->call( 'proc_get_status', $process );
			if ( ! is_array( $status ) || ! array_key_exists( 'running', $status ) || ! is_bool( $status['running'] ) ) {
				$failure_reason = 'process_failed';
				break;
			}
			if ( false === $status['running'] && null === $terminal_status ) {
				$terminal_status = $this->terminal_status_snapshot( $status );
				if ( null === $terminal_status ) {
					$failure_reason = 'process_failed';
					break;
				}
			}

			if ( $stdin_open && $offset < $request_length ) {
				$chunk   = substr( $request_payload, $offset, min( $this->ceilings['read_chunk_bytes'], $request_length - $offset ) );
				$written = $this->call( 'fwrite', $pipes[0], $chunk );
				if ( false === $written || ! is_int( $written ) || $written < 0 || $written > strlen( $chunk ) ) {
					$failure_reason = 'transient_failure';
					break;
				}
				$offset += $written;
			}
			if ( $stdin_open && $offset >= $request_length ) {
				if ( ! $this->close_pipe( $pipes[0] ) ) {
					$failure_reason = 'transient_failure';
					break;
				}
				$stdin_open = false;
			}
			if ( null !== $terminal_status && $offset < $request_length ) {
				$failure_reason = 'process_failed';
				break;
			}

			foreach ( array_keys( $streams ) as $stream_id ) {
				if ( ! $this->drain_stream( $stream_id, $streams, $stdout, $stderr, $failure_reason ) ) {
					break 2;
				}
			}
			if ( null !== $failure_reason ) {
				break;
			}
			if ( null !== $terminal_status && ! $stdin_open && array() === $streams ) {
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
			$write        = $stdin_open && $offset < $request_length ? array( $pipes[0] ) : array();
			$except       = array();
			$microseconds = $this->wait_microseconds( $deadline - $now );
			if ( array() !== $read || array() !== $write ) {
				$selected = $this->call_stream_select( $read, $write, $except, 0, $microseconds );
				if ( ! is_int( $selected ) || $selected < 0 ) {
					$failure_reason = 'transient_failure';
					break;
				}
			} else {
				$this->call( 'usleep', min( 10000, max( 1, $microseconds ) ) );
			}
		}

		if ( null !== $failure_reason ) {
			$clean = $this->terminate_and_reap( $process, $pipes, $deadline );
			if ( ! $clean && 'unsupported_environment' !== $failure_reason ) {
				$failure_reason = 'transient_failure';
			}
			return self::result( 'unsupported_environment' === $failure_reason ? 'unavailable' : 'failed', $failure_reason );
		}
		if ( $stdin_open || $offset !== $request_length || array() !== $streams ) {
			$this->terminate_and_reap( $process, $pipes, $deadline );
			return self::result( 'failed', 'process_failed' );
		}

		$close_code = $this->call( 'proc_close', $process );
		if ( false === $close_code ) {
			return self::result( 'failed', 'process_failed' );
		}
		$exit_code = $this->exit_code( $terminal_status, $close_code );
		if ( null === $exit_code || 0 !== $exit_code ) {
			return self::result( 'failed', 'process_failed' );
		}
		if ( '' !== $stderr ) {
			return self::result( 'failed', 'process_failed' );
		}
		$completed_at = $this->clock_ns();
		if ( null === $completed_at ) {
			return self::result( 'unavailable', 'unsupported_environment' );
		}
		if ( $completed_at >= $deadline ) {
			return self::result( 'failed', 'timeout' );
		}
		$response = Free_Library_Supervised_Php_Child_Protocol::accept_response( $stdout, $request['request_fingerprint'] );
		if ( 'accepted' !== $response['state'] || 'accepted' !== $response['reason_code'] || ! is_array( $response['handler_result'] ) ) {
			return self::result( 'failed', 'malformed_output' );
		}
		return array(
			'schema_version'    => self::SCHEMA_VERSION,
			'state'             => 'ok',
			'reason_code'       => 'accepted',
			'handler_result'    => $response['handler_result'],
			'error_fingerprint' => null,
		);
	}

	/**
	 * Build a finite redacted result for a failed or unavailable exchange.
	 *
	 * @param string $state Result state.
	 * @param string $reason Result reason code.
	 * @return array<string,mixed> Finite supervision result fields.
	 */
	private static function result( string $state, string $reason ): array {
		$allowed = array( 'invalid_request', 'unsupported_environment', 'process_failed', 'timeout', 'quota_exceeded', 'malformed_output', 'transient_failure' );
		if ( ! in_array( $reason, $allowed, true ) ) {
			$reason = 'transient_failure';
		}
		if ( 'unsupported_environment' === $reason ) {
			$state = 'unavailable';
		} elseif ( ! in_array( $state, array( 'failed', 'unavailable' ), true ) ) {
			$state = 'failed';
		}
		return array(
			'schema_version'    => self::SCHEMA_VERSION,
			'state'             => $state,
			'reason_code'       => $reason,
			'handler_result'    => null,
			'error_fingerprint' => hash( 'sha256', 'free_library_supervised_php_child_runner:error:v1|' . $reason ),
		);
	}

	/**
	 * Drain one nonblocking output stream.  No output bytes are retained after
	 * this method returns except the bounded protocol stdout or stderr marker.
	 *
	 * @param int              $stream_id Output stream identifier, 1 for stdout or 2 for stderr.
	 * @param array<int,mixed> $streams Open output streams keyed by identifier.
	 * @param string           $stdout Captured bounded stdout bytes.
	 * @param string           $stderr Captured bounded stderr bytes.
	 * @param string|null      $failure_reason Failure reason to set when draining stops.
	 * @return bool Whether output draining can continue.
	 */
	private function drain_stream( int $stream_id, array &$streams, string &$stdout, string &$stderr, ?string &$failure_reason ): bool {
		$buffer = 1 === $stream_id ? $stdout : $stderr;
		$limit  = 1 === $stream_id ? $this->ceilings['max_stdout_bytes'] : $this->ceilings['max_stderr_bytes'];
		$chunk  = $this->call( 'fread', $streams[ $stream_id ], min( $this->ceilings['read_chunk_bytes'], $limit - strlen( $buffer ) + 1 ) );
		if ( false === $chunk || ! is_string( $chunk ) ) {
			$failure_reason = 'transient_failure';
			return false;
		}
		if ( '' !== $chunk ) {
			$buffer .= $chunk;
			if ( strlen( $buffer ) > $limit ) {
				$failure_reason = 'quota_exceeded';
				return false;
			}
			if ( 1 === $stream_id ) {
				$stdout = $buffer;
			} else {
				$stderr = $buffer;
			}
		}
		$eof = $this->call( 'feof', $streams[ $stream_id ] );
		if ( ! is_bool( $eof ) ) {
			$failure_reason = 'transient_failure';
			return false;
		}
		if ( $eof ) {
			if ( ! $this->close_pipe( $streams[ $stream_id ] ) ) {
				$failure_reason = 'transient_failure';
				return false;
			}
			unset( $streams[ $stream_id ] );
		}
		return true;
	}

	/**
	 * One failure cleanup path: direct-child TERM, bounded poll, KILL if still
	 * running, close every parent pipe, and reap exactly once.
	 *
	 * Descendant processes are deliberately out of scope; the child contract
	 * forbids creating them, and this method signals only the direct process.
	 * A direct-child signal does not guarantee immediate completion if the child
	 * remains blocked in an uninterruptible kernel state.
	 *
	 * @param mixed            $process Opaque native process handle.
	 * @param array<int,mixed> $pipes Parent pipe handles to close before reaping.
	 * @param int              $deadline Absolute monotonic deadline in nanoseconds.
	 * @return bool Whether cleanup operations succeeded and the child was reported stopped.
	 */
	private function terminate_and_reap( $process, array $pipes, int $deadline ): bool {
		$ok = true;
		if ( true !== $this->call( 'proc_terminate', $process, 15 ) ) {
			$ok = false;
		}
		$start          = $this->clock_ns();
		$grace_deadline = null === $start ? $deadline : $this->deadline( $start, $this->ceilings['grace_time_ms'] );
		if ( null === $grace_deadline ) {
			$ok             = false;
			$grace_deadline = $deadline;
		}
		$running       = true;
		$kill_sent     = false;
		$kill_deadline = $grace_deadline;
		$polls         = 0;
		while ( $polls < 10000 ) {
			++$polls;
			$status = $this->call( 'proc_get_status', $process );
			if ( ! is_array( $status ) || ! isset( $status['running'] ) || ! is_bool( $status['running'] ) ) {
				$ok = false;
				break;
			}
			$running = $status['running'];
			if ( ! $running ) {
				break;
			}
			$now = $this->clock_ns();
			if ( null === $now || $now >= $kill_deadline ) {
				if ( $kill_sent ) {
					$ok = false;
					break;
				}
				if ( true !== $this->call( 'proc_terminate', $process, 9 ) ) {
					$ok = false;
				}
				$kill_sent     = true;
				$kill_deadline = null === $now ? $grace_deadline : $this->deadline( $now, $this->ceilings['grace_time_ms'] );
				if ( null === $kill_deadline ) {
					$ok = false;
					break;
				}
				continue;
			}
			$microseconds = $this->wait_microseconds( $kill_deadline - $now );
			if ( false === $this->call( 'usleep', min( 10000, max( 1, $microseconds ) ) ) ) {
				$ok = false;
			}
		}
		foreach ( $pipes as $pipe ) {
			if ( ! $this->close_pipe( $pipe ) ) {
				$ok = false;
			}
		}
		if ( false === $this->call( 'proc_close', $process ) ) {
			$ok = false;
		}
		return $ok && ! $running;
	}

	/**
	 * Resolve an exit code from the captured status and close result.
	 *
	 * @param mixed $status Captured terminal process status.
	 * @param mixed $close_code Result returned by the native close operation.
	 * @return int|null Nonnegative exit code, or null when unavailable or signaled.
	 */
	private function exit_code( $status, $close_code ): ?int {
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
	 * Keep only the finite status fields used by the exit decision.
	 *
	 * @param array<mixed,mixed> $status Native process status values.
	 * @return array<string,mixed>|null Normalized terminal fields, or null when status is not terminal.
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
	 * Invoke one configured native operation with the supplied arguments.
	 *
	 * @param string $name Name of the configured native operation.
	 * @param mixed  ...$arguments Arguments forwarded to that operation.
	 * @return mixed Native operation result, or false when invocation throws.
	 */
	private function call( string $name, ...$arguments ): mixed {
		try {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Native process failures are redacted.
			return @call_user_func_array( $this->native[ $name ], $arguments );
		} catch ( Throwable $exception ) {
			return false;
		}
	}

	/**
	 * Call proc_open() while preserving its by-reference pipe output.
	 *
	 * @param array<int,string>            $command Argument vector for the fixed child command.
	 * @param array<int,array<int,string>> $descriptors Pipe descriptors supplied to proc_open().
	 * @param array<int,mixed>             $pipes Native pipe handles returned by proc_open().
	 * @param string                       $cwd Working directory passed to proc_open().
	 * @return mixed Native process handle or invocation result.
	 */
	private function call_proc_open( array $command, array $descriptors, array &$pipes, string $cwd ) {
		$environment = array(
			'LANG'   => 'C',
			'LC_ALL' => 'C',
		);
		$arguments   = array( $command, $descriptors, &$pipes, $cwd, $environment, array( 'bypass_shell' => true ) );
		try {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Native process failures are redacted.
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
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Native stream failures are redacted.
			return @call_user_func_array( $this->native['stream_select'], $arguments );
		} catch ( Throwable $exception ) {
			return false;
		}
	}

	/**
	 * Close a pipe resource when one was supplied.
	 *
	 * @param mixed $pipe Value passed to the native close operation.
	 * @return bool Whether the pipe was already closed or the close call succeeded.
	 */
	private function close_pipe( $pipe ): bool {
		if ( ! is_resource( $pipe ) ) {
			return true;
		}
		return true === $this->call( 'fclose', $pipe );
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
		if ( $milliseconds > intdiv( PHP_INT_MAX, 1000000 ) ) {
			return null;
		}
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
	 * @return bool Whether the path satisfies the bounded lexical checks.
	 */
	private static function valid_absolute_path( string $path ): bool {
		if ( '' === $path || strlen( $path ) > self::MAX_PATH_BYTES || '/' !== $path[0] || ( strlen( $path ) > 1 && '/' === $path[1] ) || false !== strpos( $path, "\0" ) || false !== strpos( $path, '\\' ) || false !== strpos( $path, '://' ) || 1 === preg_match( '/[\x00-\x1F\x7F]/', $path ) ) {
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

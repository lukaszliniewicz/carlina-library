<?php
/**
 * Bounded supervisor for fixed native direct-child commands.
 *
 * The runner inherits the process environment or accepts an explicit complete
 * child environment, forces C locales, supervises only its direct child, and
 * returns no diagnostics beyond the bounded command result.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Runs a validated internal argv vector under a bounded direct-child deadline.
 */
final class Free_Library_Bounded_Native_Command {
	/** Maximum number of bytes consumed from a pipe in one read. */
	private const MAX_READ_CHUNK_BYTES = 8192;
	/** Grace period before escalating direct-child termination. */
	private const TERMINATION_GRACE_MS = 250;

	/**
	 * Run one bounded native command with concurrent stdout/stderr drains.
	 *
	 * Admission accepts only a non-empty argv list of strings without NUL
	 * bytes, with a non-empty program name and bounded timeout/output limits.
	 * A null environment override inherits; a supplied array is the complete
	 * child environment before the C locale entries are applied.
	 *
	 * @param array<array-key,mixed>      $command      Internal direct argv before admission.
	 * @param int                         $timeout_ms   Monotonic command deadline.
	 * @param int                         $stderr_limit Maximum discarded stderr bytes.
	 * @param int                         $stdout_limit Maximum captured stdout bytes.
	 * @param array<array-key,mixed>|null $environment_override Complete child environment, or null to inherit.
	 * @return array{exit_code:int,stdout:string,stderr:string}|null Bounded terminal result.
	 */
	public static function run( array $command, int $timeout_ms, int $stderr_limit, int $stdout_limit = 65536, ?array $environment_override = null ): ?array {
		if ( '/' !== DIRECTORY_SEPARATOR ) {
			return null;
		}

		foreach (
			array(
				'set_error_handler',
				'restore_error_handler',
				'proc_open',
				'proc_get_status',
				'proc_terminate',
				'proc_close',
				'hrtime',
				'stream_set_blocking',
				'stream_select',
				'fread',
				'feof',
				'fclose',
				'usleep',
			)
			as $function_name
		) {
			if ( ! function_exists( $function_name ) ) {
				return null;
			}
		}
		if ( null === $environment_override && ! function_exists( 'getenv' ) ) {
			return null;
		}

		if ( ! array_is_list( $command ) || array() === $command ) {
			return null;
		}

		$program = $command[0] ?? null;
		if ( ! is_string( $program ) || '' === $program ) {
			return null;
		}

		if ( 1 > $timeout_ms || 20000 < $timeout_ms || 1 > $stderr_limit || 65536 < $stderr_limit || 1 > $stdout_limit || 8388608 < $stdout_limit ) {
			return null;
		}

		$validated_command = array();
		foreach ( $command as $argument ) {
			if ( ! is_string( $argument ) || false !== strpos( $argument, "\0" ) ) {
				return null;
			}
			$validated_command[] = $argument;
		}
		if ( null !== $environment_override ) {
			$validated_environment = array();
			foreach ( $environment_override as $key => $value ) {
				if ( ! is_string( $key ) || '' === $key || false !== strpos( $key, '=' ) || false !== strpos( $key, "\0" ) || ! is_string( $value ) || false !== strpos( $value, "\0" ) ) {
					return null;
				}
				$validated_environment[ $key ] = $value;
			}
		}

		$process           = null;
		$pipes             = array();
		$streams           = array();
		$stdout            = '';
		$stderr            = '';
		$stderr_bytes      = 0;
		$terminal_code     = null;
		$normal_completion = false;
		$failed            = false;
		$restore_handler   = false;

		try {
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Convert native warnings to bounded unavailability and restore the handler after cleanup.
			set_error_handler(
				static function (): bool {
					return true;
				}
			);
			$restore_handler = true;

			$start = hrtime( true );
			if ( ! is_int( $start ) ) {
				return null;
			}
			$deadline = $start + ( $timeout_ms * 1000000 );

			if ( null === $environment_override ) {
				$environment = getenv();
			} else {
				$environment = $validated_environment;
			}
			$environment['LANG']   = 'C';
			$environment['LC_ALL'] = 'C';

			$descriptors = array(
				0 => array( 'file', '/dev/null', 'r' ),
				1 => array( 'pipe', 'w' ),
				2 => array( 'pipe', 'w' ),
			);
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Validated internal argv only; bypasses the shell and uses the admitted child environment.
			$process = proc_open( $validated_command, $descriptors, $pipes, null, $environment, array( 'bypass_shell' => true ) );
			if ( ! is_resource( $process ) || ! isset( $pipes[1], $pipes[2] ) ) {
				$failed = true;
			} else {
				$streams = array(
					1 => $pipes[1],
					2 => $pipes[2],
				);
				foreach ( $streams as $stream ) {
					if ( ! stream_set_blocking( $stream, false ) ) {
						$failed = true;
						break;
					}
				}
			}

			while ( ! $failed && ( null === $terminal_code || array() !== $streams ) ) {
				$status = proc_get_status( $process ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_get_status -- Poll only this bounded direct child.
				if ( false === $status['running'] && null === $terminal_code ) {
					$terminal_code = $status['exitcode'];
				}
				if ( null !== $terminal_code && array() === $streams ) {
					$normal_completion = true;
					break;
				}

				$now = hrtime( true );
				if ( ! is_int( $now ) || $now >= $deadline ) {
					$failed = true;
					break;
				}
				if ( array() === $streams ) {
					usleep( min( 10000, max( 1, intdiv( $deadline - $now, 1000 ) ) ) );
					continue;
				}

				$read      = array_values( $streams );
				$write     = array();
				$except    = array();
				$remaining = $deadline - $now;
				$wait_us   = min( 100000, max( 1, intdiv( $remaining, 1000 ) ) );
				$selected  = stream_select( $read, $write, $except, 0, $wait_us );
				if ( false === $selected ) {
					$failed = true;
					break;
				}

				foreach ( array_keys( $streams ) as $stream_id ) {
					$stream = $streams[ $stream_id ];
					if ( 0 === $selected || ! in_array( $stream, $read, true ) ) {
						if ( feof( $stream ) ) {
							fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close only this native child output pipe.
							unset( $streams[ $stream_id ], $pipes[ $stream_id ] );
						}
						continue;
					}

					while ( true ) {
						if ( 1 === $stream_id ) {
							$remaining_limit = $stdout_limit - strlen( $stdout );
						} else {
							$remaining_limit = $stderr_limit - $stderr_bytes;
						}
						$chunk_limit = min( self::MAX_READ_CHUNK_BYTES, max( 1, $remaining_limit + 1 ) );
						$chunk       = fread( $stream, $chunk_limit ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Drain only this bounded native child output pipe.
						if ( false === $chunk ) {
							$failed = true;
							break 2;
						}
						if ( '' !== $chunk ) {
							if ( strlen( $chunk ) > $remaining_limit ) {
								$failed = true;
								break 2;
							}
							if ( 1 === $stream_id ) {
								$stdout .= $chunk;
							} else {
								$stderr_bytes += strlen( $chunk );
								$stderr       .= $chunk;
							}
						}
						if ( feof( $stream ) ) {
							fclose( $stream ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close only this native child output pipe.
							unset( $streams[ $stream_id ], $pipes[ $stream_id ] );
							break;
						}
						if ( '' === $chunk ) {
							break;
						}
					}
				}

				if ( null !== $terminal_code && array() === $streams ) {
					$normal_completion = true;
					break;
				}
			}

			if ( ! $normal_completion ) {
				$failed = true;
			}
		} catch ( Throwable $throwable ) {
			$failed = true;
		} finally {
			if ( is_resource( $process ) ) {
				if ( ! $normal_completion ) {
					try {
						self::terminate_and_reap( $process, $pipes, $terminal_code );
					} catch ( Throwable $throwable ) {
						$failed = true;
						try {
							// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_terminate -- Make a best-effort direct-child KILL if bounded cleanup itself fails.
							proc_terminate( $process, 9 );
						} catch ( Throwable $kill_throwable ) {
							$failed = true;
						}
					}
				}
				foreach ( $pipes as $pipe ) {
					if ( is_resource( $pipe ) ) {
						try {
							fclose( $pipe ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close only this native child output pipe.
						} catch ( Throwable $throwable ) {
							$failed = true;
						}
					}
				}
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_close -- Reap only this bounded direct child.
				try {
					$close_code = proc_close( $process );
					if ( null === $terminal_code && $close_code >= 0 ) {
						$terminal_code = $close_code;
					}
				} catch ( Throwable $throwable ) {
					$failed = true;
				}
			}
			if ( $restore_handler ) {
				restore_error_handler();
			}
		}
		if ( $failed || ! $normal_completion || ! is_int( $terminal_code ) ) {
			return null;
		}

		return array(
			'exit_code' => $terminal_code,
			'stdout'    => $stdout,
			'stderr'    => $stderr,
		);
	}

	/**
	 * Send TERM, wait briefly, escalate to KILL, and reap an unfinished direct child.
	 *
	 * @param resource         $process       Direct child process handle.
	 * @param array<int,mixed> $pipes         Open child pipes.
	 * @param int|null         $terminal_code First observed terminal status, when available.
	 * @return void
	 */
	private static function terminate_and_reap( $process, array &$pipes, ?int &$terminal_code ): void {
		$running = true;
		try {
			// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_terminate -- Signal only this direct child.
			proc_terminate( $process, 15 );
		} catch ( Throwable $throwable ) {
			$running = true;
		}

		$grace = hrtime( true );
		$grace = is_int( $grace ) ? $grace + ( self::TERMINATION_GRACE_MS * 1000000 ) : 0;
		while ( 0 !== $grace ) {
			try {
				$status  = proc_get_status( $process ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_get_status -- Poll only this direct child during bounded termination.
				$running = $status['running'];
				if ( ! $running && null === $terminal_code ) {
					$terminal_code = $status['exitcode'];
				}
			} catch ( Throwable $throwable ) {
				$running = true;
			}
			if ( ! $running ) {
				break;
			}
			$now = hrtime( true );
			if ( ! is_int( $now ) || $now >= $grace ) {
				break;
			}
			usleep( 10000 );
		}

		if ( $running ) {
			try {
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_terminate -- Escalate only this direct child after its TERM grace period.
				proc_terminate( $process, 9 );
			} catch ( Throwable $throwable ) {
				$running = true;
			}
			$kill_deadline = hrtime( true );
			$kill_deadline = is_int( $kill_deadline ) ? $kill_deadline + ( self::TERMINATION_GRACE_MS * 1000000 ) : 0;
			while ( 0 !== $kill_deadline ) {
				try {
					$status  = proc_get_status( $process ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_get_status -- Poll only this direct child after KILL escalation.
					$running = $status['running'];
					if ( ! $running && null === $terminal_code ) {
						$terminal_code = $status['exitcode'];
					}
				} catch ( Throwable $throwable ) {
					$running = true;
				}
				if ( ! $running ) {
					break;
				}
				$now = hrtime( true );
				if ( ! is_int( $now ) || $now >= $kill_deadline ) {
					break;
				}
				usleep( 10000 );
			}
		}

		foreach ( $pipes as $stream_id => $pipe ) {
			if ( is_resource( $pipe ) ) {
				try {
					fclose( $pipe ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close only this direct child output pipe.
				} catch ( Throwable $throwable ) {
					$running = true;
				}
			}
			unset( $pipes[ $stream_id ] );
		}
	}
}

<?php
/** Focused direct-process and redaction coverage for the supervised PHP runner. */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-supervised-php-child-runner.php';

function supervised_php_child_runner_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function supervised_php_child_runner_envelope(): array {
	$token = str_repeat( 'b', 64 );
	$payload = array( 'schema_version' => 1, 'source_object_id' => 'object-1', 'expected_observation_revision' => 1 );
	$identity = array( 'kind' => 'source_observation', 'payload_schema_version' => 1, 'max_attempts' => 2, 'source_id' => '11111111-1111-4111-8111-111111111111', 'source_configuration_generation' => 1, 'payload' => $payload );
	$encoded = Free_Library_Source_Canonical_JSON::encode( $identity );
	return array(
		'schema_version' => 1, 'job_id' => '22222222-2222-4222-8222-222222222222',
		'command' => array( 'schema_version' => 1, 'kind' => 'source_observation', 'payload_schema_version' => 1, 'max_attempts' => 2, 'idempotency_fingerprint' => $encoded['fingerprint'], 'source_id' => $identity['source_id'], 'source_configuration_generation' => 1, 'payload' => $payload ),
		'state' => 'leased', 'revision' => 1, 'attempt' => 1, 'max_attempts' => 2, 'checkpoint_revision' => 0,
		'checkpoint_fingerprint' => null, 'checkpoint' => null, 'completed_units' => 0, 'total_units' => null,
		'available_at' => '2026-08-31 10:00:00', 'lease_owner_fingerprint' => str_repeat( 'c', 64 ),
		'lease_token_fingerprint' => hash( 'sha256', $token ), 'lease_expires_at' => '2026-08-31 11:00:00',
		'cancel_requested_at' => null, 'result' => null, 'reason_code' => null, 'error_fingerprint' => null,
		'created_at' => '2026-08-31 09:00:00', 'updated_at' => '2026-08-31 10:00:00', 'terminal_at' => null,
	);
}

$root = tempnam( sys_get_temp_dir(), 'fl-supervised-runner-' );
supervised_php_child_runner_assert( false !== $root, 'A temporary child path should be available.' );
unlink( $root );
$script = $root . '.php';
$protocol = dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-supervised-php-child-protocol.php';
$wordpress = __DIR__ . '/fake-wordpress/';
$body = '<?php' . "\n" . 'define(\'ABSPATH\', ' . var_export( $wordpress, true ) . ');' . "\n" . 'require_once ' . var_export( $protocol, true ) . ';' . "\n" . '$request = Free_Library_Supervised_Php_Child_Protocol::accept_request((string) file_get_contents("php://stdin"));' . "\n" . 'if ("accepted" !== $request["state"]) { exit(3); }' . "\n" . '$result = Free_Library_Supervised_Php_Child_Protocol::prepare_response($request["request_fingerprint"], array("schema_version" => 1, "outcome" => "complete", "reason_code" => "accepted", "counts" => array(), "cursor_id" => null, "cursor_fingerprint" => null, "retry_delay_seconds" => null, "error_fingerprint" => null));' . "\n" . 'echo $result["payload"];' . "\n";
supervised_php_child_runner_assert( false !== file_put_contents( $script, $body ), 'The child fixture should be writable.' );
chmod( $script, 0700 );
try {
	$runner = new Free_Library_Supervised_Php_Child_Runner( PHP_BINARY, $script, sys_get_temp_dir(), array( 'max_wall_time_ms' => 5000, 'grace_time_ms' => 100 ) );
	$result = $runner->run( supervised_php_child_runner_envelope() );
	supervised_php_child_runner_assert( array( 'schema_version', 'state', 'reason_code', 'handler_result', 'error_fingerprint' ) === array_keys( $result ), 'Runner results must retain the exact finite shape.' );
	supervised_php_child_runner_assert( 'ok' === $result['state'] && 'accepted' === $result['reason_code'] && null === $result['error_fingerprint'], 'A clean child exchange must be accepted.' );
	supervised_php_child_runner_assert( 'complete' === $result['handler_result']['outcome'], 'A clean child result must be validated through the protocol.' );

	$invalid = $runner->run( array() );
	supervised_php_child_runner_assert( 'failed' === $invalid['state'] && 'invalid_request' === $invalid['reason_code'] && null === $invalid['handler_result'], 'Invalid requests must fail before process creation and remain redacted.' );

	$small = new Free_Library_Supervised_Php_Child_Runner( PHP_BINARY, $script, sys_get_temp_dir(), array( 'max_request_bytes' => 1 ) );
	$quota = $small->run( supervised_php_child_runner_envelope() );
	supervised_php_child_runner_assert( 'failed' === $quota['state'] && 'quota_exceeded' === $quota['reason_code'], 'Request quotas must be enforced before process creation.' );

	$thrown = false;
	try {
		new Free_Library_Supervised_Php_Child_Runner( 'relative/php', $script, sys_get_temp_dir() );
	} catch ( InvalidArgumentException $exception ) {
		$thrown = true;
	}
	supervised_php_child_runner_assert( $thrown, 'Relative executable paths must be rejected at construction.' );
} finally {
	unlink( $script );
}

/**
 * Finite native seam harness.  It uses only in-memory streams and never
 * starts a process or sleeps, while preserving the by-reference proc_open and
 * stream_select call shapes used by the runner.
 */
final class Supervised_Php_Child_Runner_Test_Native {
	public $mode;
	public $command = null;
	public $descriptors = null;
	public $cwd = null;
	public $environment = null;
	public $options = null;
	public $process = 'fake-process';
	public $pipes = array();
	public $pipe_ids = array();
	public $output = array( 1 => '', 2 => '' );
	public $stdin = '';
	public $write_calls = 0;
	public $blocking_calls = array();
	public $select_calls = 0;
	public $status_calls = 0;
	public $close_calls = 0;
	public $closed_pipes = array();
	public $signals = array();
	public $killed = false;
	public $terminated = false;
	public $clock_calls = 0;
	public $clock = 0;
	public $status_queue = array();
	public $status_history = array();

	public function __construct( string $mode, string $response = '' ) {
		$this->mode = $mode;
		$this->output[1] = $response;
		$running = array( 'running' => true, 'signaled' => false, 'termsig' => 0, 'exitcode' => -1 );
		$long_running_modes = array( 'success', 'stream_set_blocking_false', 'fwrite_false', 'fread_false', 'feof_malformed', 'stream_select_false', 'stdout_quota', 'stderr_quota', 'nonzero_exit', 'silent_stdout', 'stderr_nonempty', 'malformed_output', 'close_failure' );
		$this->status_queue = in_array( $mode, $long_running_modes, true ) ? array_merge( array_fill( 0, 90, $running ), array(
			array( 'running' => false, 'signaled' => false, 'termsig' => 0, 'exitcode' => 'nonzero_exit' === $mode ? 7 : 0 ),
			array( 'running' => false, 'signaled' => false, 'termsig' => 0, 'exitcode' => -1 ),
		) ) : array(
			$running,
			array( 'running' => false, 'signaled' => false, 'termsig' => 0, 'exitcode' => 'nonzero_exit' === $mode ? 7 : 0 ),
			array( 'running' => false, 'signaled' => false, 'termsig' => 0, 'exitcode' => -1 ),
		);
		if ( 'already_terminal' === $mode ) {
			$this->status_queue = array(
				array( 'running' => false, 'signaled' => false, 'termsig' => 0, 'exitcode' => 0 ),
				array( 'running' => false, 'signaled' => false, 'termsig' => 0, 'exitcode' => -1 ),
			);
		}
	}

	public function proc_open( $command, $descriptors, &$pipes, $cwd, $environment, $options ) {
		$this->command = $command;
		$this->descriptors = $descriptors;
		$this->cwd = $cwd;
		$this->environment = $environment;
		$this->options = $options;
		if ( 'proc_open_false' === $this->mode ) {
			return false;
		}
		foreach ( array( 0, 1, 2 ) as $id ) {
			$this->pipes[ $id ] = tmpfile();
			$this->pipe_ids[ (int) $this->pipes[ $id ] ] = $id;
		}
		$pipes = $this->pipes;
		if ( 'missing_pipes' === $this->mode ) {
			unset( $pipes[0] );
		}
		return $this->process;
	}

	public function proc_get_status( $process ) {
		++$this->status_calls;
		if ( 'proc_get_status_malformed' === $this->mode && 1 === $this->status_calls ) {
			return array( 'unexpected' => true );
		}
		if ( 'proc_get_status_always_malformed' === $this->mode ) {
			return array( 'unexpected' => true );
		}
		if ( 'timeout_cleanup' === $this->mode ) {
			$status = $this->killed ? array( 'running' => false, 'signaled' => false, 'termsig' => 0, 'exitcode' => 0 ) : array( 'running' => true, 'signaled' => false, 'termsig' => 0, 'exitcode' => -1 );
			$this->status_history[] = $status;
			return $status;
		}
		if ( array() !== $this->status_queue ) {
			$status = array_shift( $this->status_queue );
			$this->status_history[] = $status;
			return $status;
		}
		if ( $this->killed || $this->terminated ) {
			return array( 'running' => false, 'signaled' => false, 'termsig' => 0, 'exitcode' => 0 );
		}
		return array( 'running' => true, 'signaled' => false, 'termsig' => 0, 'exitcode' => -1 );
	}

	public function proc_terminate( $process, $signal ) {
		$this->signals[] = $signal;
		if ( 'terminate_failure' === $this->mode ) {
			return false;
		}
		if ( 9 === $signal ) {
			$this->killed = true;
		} elseif ( 'timeout_cleanup' !== $this->mode ) {
			$this->terminated = true;
		}
		return true;
	}

	public function proc_close( $process ) {
		++$this->close_calls;
		return 'close_failure' === $this->mode ? false : 0;
	}

	public function stream_set_blocking( $pipe, $blocking ) {
		$this->blocking_calls[] = array( $this->pipe_ids[(int) $pipe] ?? -1, $blocking );
		return 'stream_set_blocking_false' !== $this->mode;
	}

	public function stream_select( &$read, &$write, &$except, $seconds, $microseconds ) {
		++$this->select_calls;
		return 'stream_select_false' === $this->mode ? false : 1;
	}

	public function fread( $pipe, $length ) {
		$id = $this->pipe_ids[(int) $pipe] ?? -1;
		if ( 'fread_false' === $this->mode ) {
			return false;
		}
		if ( ! isset( $this->output[ $id ] ) || '' === $this->output[ $id ] ) {
			return '';
		}
		$part = substr( $this->output[ $id ], 0, min( 17, $length ) );
		$this->output[ $id ] = substr( $this->output[ $id ], strlen( $part ) );
		return $part;
	}

	public function fwrite( $pipe, $data ) {
		if ( 'fwrite_false' === $this->mode ) {
			return false;
		}
		++$this->write_calls;
		$part = substr( $data, 0, min( 17, strlen( $data ) ) );
		$this->stdin .= $part;
		return strlen( $part );
	}

	public function feof( $pipe ) {
		if ( 'feof_malformed' === $this->mode ) {
			return 'bad';
		}
		$id = $this->pipe_ids[(int) $pipe] ?? -1;
		return ! isset( $this->output[ $id ] ) || '' === $this->output[ $id ];
	}

	public function fclose( $pipe ) {
		$id = $this->pipe_ids[(int) $pipe] ?? -1;
		$this->closed_pipes[] = $id;
		if ( 'close_pipe_failure' === $this->mode ) {
			return false;
		}
		return true;
	}

	public function hrtime( $as_number ) {
		++$this->clock_calls;
		if ( 'clock_failure' === $this->mode && $this->clock_calls > 1 ) {
			return false;
		}
		if ( 'timeout_cleanup' === $this->mode ) {
			$this->clock += 2000000;
			return 0 === $this->clock_calls ? 0 : $this->clock;
		}
		$this->clock += 1000;
		return $this->clock;
	}

	public function usleep( $microseconds ) {
		return 0;
	}
}

function supervised_php_child_runner_fake_case( string $mode, array $ceilings = array() ): array {
	$envelope = supervised_php_child_runner_envelope();
	$request = Free_Library_Supervised_Php_Child_Protocol::prepare_request( $envelope );
	$handler = array( 'schema_version' => 1, 'outcome' => 'complete', 'reason_code' => 'accepted', 'counts' => array(), 'cursor_id' => null, 'cursor_fingerprint' => null, 'retry_delay_seconds' => null, 'error_fingerprint' => null );
	$response = Free_Library_Supervised_Php_Child_Protocol::prepare_response( $request['request_fingerprint'], $handler );
	$native_object = new Supervised_Php_Child_Runner_Test_Native( $mode, $response['payload'] );
	if ( 'stdout_quota' === $mode ) {
		$native_object->output[1] = str_repeat( 'o', 128 );
	}
	if ( 'stderr_quota' === $mode || 'stderr_nonempty' === $mode ) {
		$native_object->output[2] = 'stderr_nonempty' === $mode ? 'e' : str_repeat( 'e', 128 );
	}
	if ( 'silent_stdout' === $mode ) {
		$native_object->output[1] = '';
	}
	if ( 'malformed_output' === $mode ) {
		$native_object->output[1] = '{}';
	}
	$native = array(
		'proc_open' => array( $native_object, 'proc_open' ), 'proc_get_status' => array( $native_object, 'proc_get_status' ),
		'proc_terminate' => array( $native_object, 'proc_terminate' ), 'proc_close' => array( $native_object, 'proc_close' ),
		'stream_set_blocking' => array( $native_object, 'stream_set_blocking' ), 'stream_select' => array( $native_object, 'stream_select' ),
		'fread' => array( $native_object, 'fread' ), 'fwrite' => array( $native_object, 'fwrite' ), 'feof' => array( $native_object, 'feof' ),
		'fclose' => array( $native_object, 'fclose' ), 'hrtime' => array( $native_object, 'hrtime' ), 'usleep' => array( $native_object, 'usleep' ),
	);
	$runner = new Free_Library_Supervised_Php_Child_Runner( '/usr/bin/php', '/tmp/supervised-child.php', '/tmp/supervised-cwd', $ceilings, $native );
	return array( $runner, $native_object, $envelope );
}

function supervised_php_child_runner_assert_failure_result( array $result, string $reason, string $context = '' ): void {
	supervised_php_child_runner_assert( array( 'schema_version', 'state', 'reason_code', 'handler_result', 'error_fingerprint' ) === array_keys( $result ), 'Failure result shape must be exact.' );
	supervised_php_child_runner_assert( 1 === $result['schema_version'] && ( 'failed' === $result['state'] || 'unavailable' === $result['state'] ), 'Failure state must remain finite: ' . $context . ' / ' . serialize( $result ) );
	supervised_php_child_runner_assert( $reason === $result['reason_code'], 'Failure reason must remain exact: ' . $context . ' / ' . $reason . ' / ' . $result['reason_code'] );
	supervised_php_child_runner_assert( null === $result['handler_result'] && is_string( $result['error_fingerprint'] ) && 64 === strlen( $result['error_fingerprint'] ), 'Failure result must contain only a redacted fingerprint.' );
	$serialized = serialize( $result );
	foreach ( array( '/usr/bin/php', '/tmp/supervised-child.php', 'stdout', 'stderr', 'request', 'job_', 'lease_token' ) as $forbidden ) {
		supervised_php_child_runner_assert( false === strpos( $serialized, $forbidden ), 'Failure result leaked process material: ' . $forbidden );
	}
}

list( $fake_runner, $fake_native, $fake_envelope ) = supervised_php_child_runner_fake_case( 'success', array( 'read_chunk_bytes' => 17, 'max_wall_time_ms' => 5000, 'grace_time_ms' => 100 ) );
$fake_success = $fake_runner->run( $fake_envelope );
supervised_php_child_runner_assert( 'ok' === $fake_success['state'] && 'accepted' === $fake_success['reason_code'] && 'complete' === ( $fake_success['handler_result']['outcome'] ?? null ) && null === $fake_success['error_fingerprint'], 'The fake process should complete an exact protocol exchange: ' . serialize( $fake_success ) );
supervised_php_child_runner_assert( array( '/usr/bin/php', '-d', 'display_errors=0', '-d', 'log_errors=0', '-d', 'html_errors=0', '-d', 'max_execution_time=0', '-d', 'memory_limit=256M', '-d', 'zend.exception_ignore_args=1', '-f', '/tmp/supervised-child.php' ) === $fake_native->command, 'The child command must use the exact fixed PHP argv.' );
supervised_php_child_runner_assert( '/tmp/supervised-cwd' === $fake_native->cwd && array( 'LANG' => 'C', 'LC_ALL' => 'C' ) === $fake_native->environment && array( 'bypass_shell' => true ) === $fake_native->options, 'The child must use the fixed cwd, minimal environment, and direct invocation options.' );
supervised_php_child_runner_assert( 3 === count( $fake_native->blocking_calls ) && 0 === $fake_native->blocking_calls[0][0] && 1 === $fake_native->blocking_calls[1][0] && 2 === $fake_native->blocking_calls[2][0], 'All three child pipes must be nonblocking.' );
supervised_php_child_runner_assert( $fake_native->write_calls >= 2 && '' !== $fake_native->stdin, 'Partial stdin writes must make progress across multiple calls.' );
supervised_php_child_runner_assert( $fake_native->select_calls > 0 && in_array( 1, $fake_native->closed_pipes, true ) && in_array( 2, $fake_native->closed_pipes, true ), 'The event loop must drain and close both output streams.' );
supervised_php_child_runner_assert( 1 === $fake_native->close_calls, 'A successful child must be reaped exactly once.' );

$failure_cases = array(
	'proc_open_false' => array( 'process_failed', array() ),
	'missing_pipes' => array( 'process_failed', array() ),
	'stream_set_blocking_false' => array( 'transient_failure', array() ),
	'fwrite_false' => array( 'transient_failure', array() ),
	'fread_false' => array( 'transient_failure', array() ),
	'feof_malformed' => array( 'transient_failure', array() ),
	'stream_select_false' => array( 'transient_failure', array() ),
	'proc_get_status_malformed' => array( 'process_failed', array() ),
	'clock_failure' => array( 'unsupported_environment', array() ),
	'stdout_quota' => array( 'quota_exceeded', array( 'max_stdout_bytes' => 32, 'read_chunk_bytes' => 17 ) ),
	'stderr_quota' => array( 'quota_exceeded', array( 'max_stderr_bytes' => 32, 'read_chunk_bytes' => 17 ) ),
	'nonzero_exit' => array( 'process_failed', array() ),
	'silent_stdout' => array( 'malformed_output', array() ),
	'stderr_nonempty' => array( 'process_failed', array() ),
	'malformed_output' => array( 'malformed_output', array() ),
	'close_failure' => array( 'process_failed', array() ),
);
foreach ( $failure_cases as $mode => $expectation ) {
	list( $runner, $native_object, $envelope ) = supervised_php_child_runner_fake_case( $mode, $expectation[1] );
	$result = $runner->run( $envelope );
	supervised_php_child_runner_assert_failure_result( $result, $expectation[0], $mode );
	if ( 'proc_open_false' !== $mode ) {
		supervised_php_child_runner_assert( 1 === $native_object->close_calls, 'Every opened failure must call proc_close exactly once: ' . $mode );
	}
}

list( $terminal_runner, $terminal_native, $terminal_envelope ) = supervised_php_child_runner_fake_case( 'already_terminal' );
$terminal_result = $terminal_runner->run( $terminal_envelope );
supervised_php_child_runner_assert_failure_result( $terminal_result, 'process_failed', 'already_terminal' );
supervised_php_child_runner_assert( array( 15 ) === $terminal_native->signals && 1 === $terminal_native->close_calls && 3 === count( array_unique( $terminal_native->closed_pipes ) ), 'Already-terminal cleanup must not poll indefinitely or escalate unnecessarily.' );

// The timeout seam leaves SIGTERM running and makes SIGKILL terminal.  The
// parent must close all live pipes and reap exactly once without real sleep.
list( $timeout_runner, $timeout_native, $timeout_envelope ) = supervised_php_child_runner_fake_case( 'timeout_cleanup', array( 'max_wall_time_ms' => 1, 'grace_time_ms' => 1, 'read_chunk_bytes' => 17 ) );
$timeout_result = $timeout_runner->run( $timeout_envelope );
supervised_php_child_runner_assert_failure_result( $timeout_result, 'timeout' );
supervised_php_child_runner_assert( array( 15, 9 ) === $timeout_native->signals, 'Timeout cleanup must escalate TERM then KILL exactly once.' );
supervised_php_child_runner_assert( 1 === $timeout_native->close_calls && 3 === count( array_unique( $timeout_native->closed_pipes ) ), 'Timeout cleanup must close every pipe and reap exactly once.' );

$quota_native = new Supervised_Php_Child_Runner_Test_Native( 'success' );
$quota_native_runner = new Free_Library_Supervised_Php_Child_Runner( '/usr/bin/php', '/tmp/supervised-child.php', '/tmp/supervised-cwd', array( 'max_request_bytes' => 1 ), array( 'proc_open' => array( $quota_native, 'proc_open' ) ) );
$quota_before = $quota_native->command;
$quota_result = $quota_native_runner->run( supervised_php_child_runner_envelope() );
supervised_php_child_runner_assert_failure_result( $quota_result, 'quota_exceeded' );
supervised_php_child_runner_assert( null === $quota_before && null === $quota_native->command, 'Request quota must reject before proc_open.' );

$constructor_cases = array(
	array( 'ceilings' => array( 'unknown' => 1 ) ),
	array( 'ceilings' => array( 'max_wall_time_ms' => '1' ) ),
	array( 'ceilings' => array( 'max_wall_time_ms' => 0 ) ),
	array( 'ceilings' => array( 'max_wall_time_ms' => 300001 ) ),
	array( 'ceilings' => array( 'max_request_bytes' => 1048577 ) ),
	array( 'native' => array( 'unknown' => static function (): bool { return true; } ) ),
	array( 'native' => array( 'proc_open' => 'not-callable' ) ),
	array( 'path' => 'relative/php' ),
	array( 'path' => '/tmp/../php' ),
	array( 'path' => "/tmp/control\npath" ),
	array( 'path' => '/tmp/php://wrapper' ),
);
foreach ( $constructor_cases as $case ) {
	$thrown = false;
	try {
		$path = $case['path'] ?? '/usr/bin/php';
		new Free_Library_Supervised_Php_Child_Runner( $path, '/tmp/supervised-child.php', '/tmp/supervised-cwd', $case['ceilings'] ?? array(), $case['native'] ?? array() );
	} catch ( InvalidArgumentException $exception ) {
		$thrown = true;
	}
	supervised_php_child_runner_assert( $thrown, 'Constructor must reject invalid fixed path/ceiling/native input.' );
}

fwrite( STDOUT, "supervised PHP child runner tests passed\n" );

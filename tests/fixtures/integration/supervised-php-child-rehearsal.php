<?php
/**
 * Disposable packaged rehearsal for the supervised PHP child protocol.
 *
 * This fixture intentionally has no WordPress bootstrap, database connection,
 * source mount, handler registry, or durable-job store. Child scripts are
 * created only inside the owner-only disposable named volume.
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', '/opt/free-library/' );
}

require_once '/opt/free-library/includes/core/class-free-library-source-canonical-json.php';
require_once '/opt/free-library/includes/core/class-free-library-source-boundary-contract.php';
require_once '/opt/free-library/includes/core/class-free-library-durable-job-execution-contract.php';
require_once '/opt/free-library/includes/core/class-free-library-supervised-php-child-protocol.php';
require_once '/opt/free-library/includes/core/class-free-library-supervised-php-child-runner.php';

const FL_SUPERVISED_PRIVATE_ROOT = '/var/lib/free-library-supervisor';
const FL_SUPERVISED_FIFO = '/var/lib/free-library-supervisor/blocked.fifo';
const FL_SUPERVISED_FIFO_STATE = '/var/lib/free-library-supervisor/blocked-state';

function fl_supervised_require( bool $condition, string $label ): void {
	if ( ! $condition ) {
		// The label vocabulary is finite and deliberately contains no path,
		// process, protocol, payload, or exception material.
		fwrite( STDERR, "supervised-php-child: {$label}\n" );
		exit( 1 );
	}
}

function fl_supervised_valid_fingerprint( $value ): bool {
	return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
}

function fl_supervised_no_material( array $result ): bool {
	$encoded = serialize( $result );
	foreach ( array( '/opt/', '/var/', 'stdout', 'stderr', 'request', 'job_', 'lease_token', 'pid', 'path' ) as $forbidden ) {
		if ( false !== strpos( $encoded, $forbidden ) ) {
			return false;
		}
	}
	return true;
}

function fl_supervised_result( array $result, string $state, string $reason, ?array $handler_result = null ): void {
	fl_supervised_require( array( 'schema_version', 'state', 'reason_code', 'handler_result', 'error_fingerprint' ) === array_keys( $result ), 'result-shape' );
	fl_supervised_require( 1 === $result['schema_version'] && $state === $result['state'] && $reason === $result['reason_code'], 'result-values' );
	fl_supervised_require( $handler_result === $result['handler_result'], 'result-handler' );
	if ( 'ok' === $state ) {
		fl_supervised_require( null === $result['error_fingerprint'], 'result-success-error' );
	} else {
		fl_supervised_require( fl_supervised_valid_fingerprint( $result['error_fingerprint'] ), 'result-failure-error' );
		fl_supervised_require( null === $result['handler_result'], 'result-failure-handler' );
	}
	fl_supervised_require( fl_supervised_no_material( $result ), 'result-redaction' );
}

/** @return array<string,mixed> */
function fl_supervised_job_envelope(): array {
	$payload = array(
		'schema_version'              => 1,
		'source_object_id'            => 'object-supervised-child',
		'expected_observation_revision' => 1,
	);
	$identity = array(
		'kind'                           => 'source_observation',
		'payload_schema_version'         => 1,
		'max_attempts'                  => 1,
		'source_id'                     => '11111111-1111-4111-8111-111111111111',
		'source_configuration_generation' => 1,
		'payload'                       => $payload,
	);
	$encoded_identity = Free_Library_Source_Canonical_JSON::encode( $identity );
	fl_supervised_require( 'accepted' === ( $encoded_identity['state'] ?? null ) && is_string( $encoded_identity['fingerprint'] ?? null ), 'job-identity' );
	$command = array(
		'schema_version'                 => 1,
		'kind'                           => 'source_observation',
		'payload_schema_version'         => 1,
		'max_attempts'                   => 1,
		'idempotency_fingerprint'        => $encoded_identity['fingerprint'],
		'source_id'                      => $identity['source_id'],
		'source_configuration_generation' => 1,
		'payload'                        => $payload,
	);
	$envelope = array(
		'schema_version'          => 1,
		'job_id'                  => '22222222-2222-4222-8222-222222222222',
		'command'                 => $command,
		'state'                   => 'leased',
		'revision'                => 1,
		'attempt'                 => 1,
		'max_attempts'            => 1,
		'checkpoint_revision'     => 0,
		'checkpoint_fingerprint'  => null,
		'checkpoint'              => null,
		'completed_units'         => 0,
		'total_units'             => null,
		'available_at'            => '2030-01-01 00:00:00',
		'lease_owner_fingerprint' => str_repeat( 'c', 64 ),
		'lease_token_fingerprint' => str_repeat( 'd', 64 ),
		'lease_expires_at'        => '2030-01-01 00:05:00',
		'cancel_requested_at'     => null,
		'result'                  => null,
		'reason_code'             => null,
		'error_fingerprint'       => null,
		'created_at'              => '2030-01-01 00:00:00',
		'updated_at'              => '2030-01-01 00:00:00',
		'terminal_at'             => null,
	);
	fl_supervised_require( null !== Free_Library_Durable_Job_Execution_Contract::normalize_job_envelope( $envelope, true ), 'job-envelope' );
	return $envelope;
}

/** @return array<string,mixed> */
function fl_supervised_handler_result(): array {
	return array(
		'schema_version'       => 1,
		'outcome'              => 'complete',
		'reason_code'          => 'accepted',
		'counts'               => array( 'completed_units' => 1, 'total_units' => 1 ),
		'cursor_id'            => null,
		'cursor_fingerprint'   => null,
		'retry_delay_seconds'   => null,
		'error_fingerprint'     => null,
	);
}

function fl_supervised_write_script( string $path, string $contents ): void {
	fl_supervised_require( false === file_exists( $path ), 'script-preexistence' );
	fl_supervised_require( false !== file_put_contents( $path, $contents, LOCK_EX ), 'script-write' );
	fl_supervised_require( chmod( $path, 0700 ), 'script-mode' );
	$stat = lstat( $path );
	fl_supervised_require( is_array( $stat ) && 33 === $stat['uid'] && 0700 === ( $stat['mode'] & 0777 ), 'script-ownership' );
}

function fl_supervised_success_script(): string {
	return <<<'PHP'
<?php
declare( strict_types=1 );
define( 'ABSPATH', '/opt/free-library/' );
require_once '/opt/free-library/includes/core/class-free-library-source-canonical-json.php';
require_once '/opt/free-library/includes/core/class-free-library-source-boundary-contract.php';
require_once '/opt/free-library/includes/core/class-free-library-durable-job-execution-contract.php';
require_once '/opt/free-library/includes/core/class-free-library-supervised-php-child-protocol.php';
if ( false !== getenv( 'FL_SUPERVISED_PARENT_SECRET' ) || 'C' !== getenv( 'LANG' ) || 'C' !== getenv( 'LC_ALL' ) ) { exit( 30 ); }
$request = file_get_contents( 'php://stdin' );
if ( ! is_string( $request ) ) { exit( 31 ); }
$accepted = Free_Library_Supervised_Php_Child_Protocol::accept_request( $request );
if ( 'accepted' !== ( $accepted['state'] ?? null ) || ! is_string( $accepted['request_fingerprint'] ?? null ) ) { exit( 32 ); }
$handler = array( 'schema_version' => 1, 'outcome' => 'complete', 'reason_code' => 'accepted', 'counts' => array( 'completed_units' => 1, 'total_units' => 1 ), 'cursor_id' => null, 'cursor_fingerprint' => null, 'retry_delay_seconds' => null, 'error_fingerprint' => null );
$prepared = Free_Library_Supervised_Php_Child_Protocol::prepare_response( $accepted['request_fingerprint'], $handler );
if ( 'accepted' !== ( $prepared['state'] ?? null ) || ! is_string( $prepared['payload'] ?? null ) ) { exit( 33 ); }
if ( false === fwrite( STDOUT, $prepared['payload'] ) ) { exit( 34 ); }
exit( 0 );
PHP;
}

function fl_supervised_pressure_script(): string {
	return <<<'PHP'
<?php
declare( strict_types=1 );
define( 'ABSPATH', '/opt/free-library/' );
require_once '/opt/free-library/includes/core/class-free-library-source-canonical-json.php';
require_once '/opt/free-library/includes/core/class-free-library-source-boundary-contract.php';
require_once '/opt/free-library/includes/core/class-free-library-durable-job-execution-contract.php';
require_once '/opt/free-library/includes/core/class-free-library-supervised-php-child-protocol.php';
$request = file_get_contents( 'php://stdin' );
if ( ! is_string( $request ) ) { exit( 41 ); }
$accepted = Free_Library_Supervised_Php_Child_Protocol::accept_request( $request );
if ( 'accepted' !== ( $accepted['state'] ?? null ) ) { exit( 42 ); }
for ( $index = 0; $index < 128; ++$index ) {
	if ( false === fwrite( STDOUT, str_repeat( 'o', 4096 ) ) || false === fwrite( STDERR, str_repeat( 'e', 4096 ) ) ) { exit( 43 ); }
}
exit( 0 );
PHP;
}

function fl_supervised_trailing_script(): string {
	return <<<'PHP'
<?php
declare( strict_types=1 );
define( 'ABSPATH', '/opt/free-library/' );
require_once '/opt/free-library/includes/core/class-free-library-source-canonical-json.php';
require_once '/opt/free-library/includes/core/class-free-library-source-boundary-contract.php';
require_once '/opt/free-library/includes/core/class-free-library-durable-job-execution-contract.php';
require_once '/opt/free-library/includes/core/class-free-library-supervised-php-child-protocol.php';
$request = file_get_contents( 'php://stdin' );
if ( ! is_string( $request ) ) { exit( 51 ); }
$accepted = Free_Library_Supervised_Php_Child_Protocol::accept_request( $request );
if ( 'accepted' !== ( $accepted['state'] ?? null ) || ! is_string( $accepted['request_fingerprint'] ?? null ) ) { exit( 52 ); }
$handler = array( 'schema_version' => 1, 'outcome' => 'complete', 'reason_code' => 'accepted', 'counts' => array( 'completed_units' => 1, 'total_units' => 1 ), 'cursor_id' => null, 'cursor_fingerprint' => null, 'retry_delay_seconds' => null, 'error_fingerprint' => null );
$prepared = Free_Library_Supervised_Php_Child_Protocol::prepare_response( $accepted['request_fingerprint'], $handler );
if ( 'accepted' !== ( $prepared['state'] ?? null ) || ! is_string( $prepared['payload'] ?? null ) ) { exit( 53 ); }
if ( false === fwrite( STDOUT, $prepared['payload'] . "\n" ) ) { exit( 54 ); }
exit( 0 );
PHP;
}

function fl_supervised_fifo_script(): string {
	return <<<'PHP'
<?php
declare( strict_types=1 );
define( 'ABSPATH', '/opt/free-library/' );
require_once '/opt/free-library/includes/core/class-free-library-source-canonical-json.php';
require_once '/opt/free-library/includes/core/class-free-library-source-boundary-contract.php';
require_once '/opt/free-library/includes/core/class-free-library-durable-job-execution-contract.php';
require_once '/opt/free-library/includes/core/class-free-library-supervised-php-child-protocol.php';
$request = file_get_contents( 'php://stdin' );
if ( ! is_string( $request ) ) { exit( 61 ); }
$accepted = Free_Library_Supervised_Php_Child_Protocol::accept_request( $request );
if ( 'accepted' !== ( $accepted['state'] ?? null ) ) { exit( 62 ); }
$stat = file_get_contents( '/proc/self/stat' );
if ( ! is_string( $stat ) ) { exit( 63 ); }
$close = strrpos( $stat, ')' );
if ( false === $close ) { exit( 64 ); }
$fields = preg_split( '/[[:space:]]+/', trim( substr( $stat, $close + 1 ) ) );
if ( ! is_array( $fields ) || ! isset( $fields[19] ) || ! ctype_digit( $fields[19] ) ) { exit( 65 ); }
$state = getmypid() . "\n" . $fields[19] . "\n";
if ( false === file_put_contents( '/var/lib/free-library-supervisor/blocked-state', $state, LOCK_EX ) ) { exit( 66 ); }
chmod( '/var/lib/free-library-supervisor/blocked-state', 0600 );
$children = file_get_contents( '/proc/self/task/' . getmypid() . '/children' );
if ( ! is_string( $children ) || '' !== trim( $children ) ) { exit( 67 ); }
$blocked = fopen( '/var/lib/free-library-supervisor/blocked.fifo', 'rb' );
if ( false !== $blocked ) { fclose( $blocked ); }
exit( 0 );
PHP;
}

function fl_supervised_proc_pair_exists( int $pid, string $start_time ): bool {
	$stat = @file_get_contents( "/proc/{$pid}/stat" );
	if ( ! is_string( $stat ) ) {
		return false;
	}
	$close = strrpos( $stat, ')' );
	if ( false === $close ) {
		return false;
	}
	$fields = preg_split( '/[[:space:]]+/', trim( substr( $stat, $close + 1 ) ) );
	return is_array( $fields ) && isset( $fields[19] ) && hash_equals( $start_time, (string) $fields[19] );
}

try {
	$schema = Free_Library_Source_Boundary_Contract::get_schema();
	fl_supervised_require( is_array( $schema ) && 1 === $schema['schema_version'], 'schema' );
	$envelope = fl_supervised_job_envelope();
	$prepared_request = Free_Library_Supervised_Php_Child_Protocol::prepare_request( $envelope );
	fl_supervised_require( array( 'schema_version', 'state', 'reason_code', 'payload', 'request_fingerprint' ) === array_keys( $prepared_request ), 'request-shape' );
	fl_supervised_require( 1 === $prepared_request['schema_version'] && 'accepted' === $prepared_request['state'] && 'accepted' === $prepared_request['reason_code'] && is_string( $prepared_request['payload'] ) && fl_supervised_valid_fingerprint( $prepared_request['request_fingerprint'] ), 'request-accepted' );
	$accepted_request = Free_Library_Supervised_Php_Child_Protocol::accept_request( $prepared_request['payload'] );
	fl_supervised_require( 'accepted' === ( $accepted_request['state'] ?? null ) && 'accepted' === ( $accepted_request['reason_code'] ?? null ) && $accepted_request['job_envelope'] === $envelope && $accepted_request['request_fingerprint'] === $prepared_request['request_fingerprint'], 'request-roundtrip' );

	$success_path = FL_SUPERVISED_PRIVATE_ROOT . '/success.php';
	$pressure_path = FL_SUPERVISED_PRIVATE_ROOT . '/pressure.php';
	$trailing_path = FL_SUPERVISED_PRIVATE_ROOT . '/trailing.php';
	$fifo_path = FL_SUPERVISED_PRIVATE_ROOT . '/fifo.php';
	fl_supervised_write_script( $success_path, fl_supervised_success_script() );
	fl_supervised_write_script( $pressure_path, fl_supervised_pressure_script() );
	fl_supervised_write_script( $trailing_path, fl_supervised_trailing_script() );
	fl_supervised_write_script( $fifo_path, fl_supervised_fifo_script() );

	$success_runner = new Free_Library_Supervised_Php_Child_Runner( '/usr/local/bin/php', $success_path, FL_SUPERVISED_PRIVATE_ROOT );
	$success_result = $success_runner->run( $envelope );
	fl_supervised_result( $success_result, 'ok', 'accepted', fl_supervised_handler_result() );

	$pressure_runner = new Free_Library_Supervised_Php_Child_Runner( '/usr/local/bin/php', $pressure_path, FL_SUPERVISED_PRIVATE_ROOT, array( 'max_stdout_bytes' => 8192, 'max_stderr_bytes' => 8192 ) );
	$pressure_result = $pressure_runner->run( $envelope );
	fl_supervised_result( $pressure_result, 'failed', 'quota_exceeded' );

	$trailing_runner = new Free_Library_Supervised_Php_Child_Runner( '/usr/local/bin/php', $trailing_path, FL_SUPERVISED_PRIVATE_ROOT );
	$trailing_result = $trailing_runner->run( $envelope );
	fl_supervised_result( $trailing_result, 'failed', 'malformed_output' );

	fl_supervised_require( ! file_exists( FL_SUPERVISED_FIFO ), 'fifo-preexistence' );
	fl_supervised_require( posix_mkfifo( FL_SUPERVISED_FIFO, 0600 ), 'fifo-create' );
	$timeout_runner = new Free_Library_Supervised_Php_Child_Runner( '/usr/local/bin/php', $fifo_path, FL_SUPERVISED_PRIVATE_ROOT, array( 'max_wall_time_ms' => 250, 'grace_time_ms' => 100 ) );
	$started = hrtime( true );
	$timeout_result = null;
	$timeout_result = $timeout_runner->run( $envelope );
	$elapsed = hrtime( true ) - $started;
	fl_supervised_result( $timeout_result, 'failed', 'timeout' );
	fl_supervised_require( $elapsed > 0 && $elapsed < 5000000000, 'timeout-bound' );
	fl_supervised_require( is_file( FL_SUPERVISED_FIFO_STATE ), 'fifo-reached' );
	$state = file( FL_SUPERVISED_FIFO_STATE, FILE_IGNORE_NEW_LINES );
	fl_supervised_require( is_array( $state ) && 2 === count( $state ) && ctype_digit( $state[0] ) && ctype_digit( $state[1] ), 'fifo-state' );
	$pid = (int) $state[0];
	$start_time = $state[1];
	fl_supervised_require( $pid > 1 && ! fl_supervised_proc_pair_exists( $pid, $start_time ), 'fifo-reaped' );

	fwrite( STDOUT, "supervised-php-child: ok\n" );
} catch ( Throwable $exception ) {
	fwrite( STDERR, "supervised-php-child: failed\n" );
	exit( 1 );
}

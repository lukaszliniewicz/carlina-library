<?php
/**
 * Prove the catalogue export CLI streams bounded output to stdout or one
 * new private file, never prints the path and cleans up its own failures.
 *
 * @package Free_Library
 */

declare( strict_types=1 );

/** Test-only exception raised by the WP-CLI error stand-in. */
final class Catalogue_Export_CLI_Error extends RuntimeException {}

/** Test-only WordPress error stand-in. */
final class WP_Error {
	/**
	 * Create one error.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 */
	public function __construct( public string $code, public string $message ) {}

	/**
	 * Return the error code.
	 *
	 * @return string
	 */
	public function get_error_code(): string {
		return $this->code;
	}

	/**
	 * Return the error message.
	 *
	 * @return string
	 */
	public function get_error_message(): string {
		return $this->message;
	}
}

/** Test-only WP-CLI output and registration stand-in. */
final class WP_CLI {
	/** @var list<string> */
	public static array $lines = array();
	/** @var list<string> */
	public static array $successes = array();
	/** @var string|null */
	public static ?string $last_error = null;
	/** @var array<string,string> */
	public static array $commands = array();

	/**
	 * Capture one output line.
	 *
	 * @param string $message Line.
	 */
	public static function line( string $message ): void {
		self::$lines[] = $message;
	}

	/**
	 * Capture one error and end the command.
	 *
	 * The real WP_CLI::error() halts the process, so a finally block cannot be
	 * relied on. The fixture records whether the pending output path still
	 * exists at this exact moment.
	 *
	 * @param string $message Error message.
	 * @throws Catalogue_Export_CLI_Error Always.
	 */
	public static function error( string $message ): void {
		self::$last_error = $message;
		$pending = $GLOBALS['catalogue_export_cli_pending_path'] ?? null;
		if ( is_string( $pending ) ) {
			clearstatcache( true, $pending );
			$GLOBALS['catalogue_export_cli_error_file_exists'][] = file_exists( $pending );
		}
		throw new Catalogue_Export_CLI_Error( $message );
	}

	/**
	 * Capture one success message.
	 *
	 * @param string $message Success message.
	 */
	public static function success( string $message ): void {
		self::$successes[] = $message;
	}

	/**
	 * Capture one command registration.
	 *
	 * @param string $name Command name.
	 * @param string $class_name Command class.
	 */
	public static function add_command( string $name, string $class_name ): void {
		self::$commands[ $name ] = $class_name;
	}
}

/**
 * Return the supplied translation unchanged.
 *
 * @param string $text Text.
 * @param string $domain Domain.
 * @return string
 */
function __( string $text, string $domain = 'default' ): string {
	unset( $domain );
	return $text;
}

/**
 * Check the error stand-in.
 *
 * @param mixed $value Candidate.
 * @return bool
 */
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * Return the configured actor.
 *
 * @return int
 */
function get_current_user_id(): int {
	return (int) $GLOBALS['catalogue_export_cli_actor'];
}

/**
 * Return the configured administrator capability.
 *
 * @param string $capability Capability.
 * @return bool
 */
function current_user_can( $capability ): bool {
	return 'manage_options' === $capability && (bool) $GLOBALS['catalogue_export_cli_admin'];
}

/**
 * Return the disposable uploads root without creating it.
 *
 * @param string|null $time Optional upload time.
 * @param bool        $create_dir Must remain false.
 * @return array{basedir:string}
 */
function wp_upload_dir( ?string $time = null, bool $create_dir = true ): array {
	catalogue_export_cli_assert( null === $time && false === $create_dir, 'Uploads inspection must not create a directory.' );
	return array( 'basedir' => $GLOBALS['catalogue_export_cli_uploads'] );
}

/**
 * Format a byte count the way WordPress presents it.
 *
 * @param int $bytes Byte count.
 * @param int $decimals Decimal places.
 * @return string
 */
function size_format( $bytes, $decimals = 0 ): string {
	$bytes = (int) $bytes;
	if ( $bytes >= 1048576 ) {
		return round( $bytes / 1048576, max( $decimals, 1 ) ) . ' MB';
	}
	if ( $bytes >= 1024 ) {
		return round( $bytes / 1024, max( $decimals, 1 ) ) . ' KB';
	}
	return $bytes . ' B';
}

/**
 * Record one assertion.
 *
 * @param bool   $condition Expected condition.
 * @param string $message Failure description.
 * @return void
 * @throws RuntimeException When the assertion fails.
 */
function catalogue_export_cli_assert( bool $condition, string $message ): void {
	++$GLOBALS['catalogue_export_cli_assertions'];
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

/**
 * Invoke one command call and report whether WP-CLI rejected it.
 *
 * @param Free_Library_CLI    $command Command.
 * @param array<mixed>        $args Positional arguments.
 * @param array<string,mixed> $assoc_args Named arguments.
 * @return bool True when the command completed without an error.
 */
function catalogue_export_cli_invoke( Free_Library_CLI $command, array $args, array $assoc_args ): bool {
	WP_CLI::$lines     = array();
	WP_CLI::$successes = array();
	WP_CLI::$last_error = null;
	try {
		$command->catalogue_export( $args, $assoc_args );
	} catch ( Catalogue_Export_CLI_Error $error ) {
		return false;
	}

	return true;
}

/**
 * Remove one disposable tree.
 *
 * @param string $path Path.
 * @return void
 */
function catalogue_export_cli_remove_tree( string $path ): void {
	if ( is_link( $path ) || ! is_dir( $path ) ) {
		if ( file_exists( $path ) || is_link( $path ) ) {
			@unlink( $path );
		}
		return;
	}
	$entries = scandir( $path );
	if ( false === $entries ) {
		return;
	}
	foreach ( $entries as $entry ) {
		if ( '.' === $entry || '..' === $entry ) {
			continue;
		}
		catalogue_export_cli_remove_tree( $path . DIRECTORY_SEPARATOR . $entry );
	}
	@rmdir( $path );
}

/**
 * Export service stand-in recording arguments and emitting fixture lines.
 */
final class Free_Library_Catalogue_Export_Service {
	public const DEFAULT_PER_PAGE = 100;
	public const MAX_PER_PAGE     = 500;

	/** Allowed fixture sections. */
	public static array $section_list = array( 'items', 'authors' );

	/** Calls seen as array( method, scope, section ). */
	public static array $calls = array();

	/** Lines emitted before the result. */
	public static array $lines = array( '{"type":"manifest"}', '{"type":"record"}', '{"type":"end"}' );

	/** Stream result: true or WP_Error. */
	public static $result = true;

	/**
	 * Create one export view.
	 *
	 * @param string $scope Admitted scope.
	 */
	public function __construct( public string $scope = 'all' ) {
		self::$calls[] = array( 'construct', $scope, null );
	}

	/**
	 * Return the fixture sections.
	 *
	 * @return array<int,string>
	 */
	public static function sections(): array {
		return self::$section_list;
	}

	/**
	 * Emit the configured lines and return the configured result.
	 *
	 * @param callable    $emit Line consumer.
	 * @param string|null $only_section Optional section.
	 * @return mixed
	 */
	public function stream( callable $emit, $only_section = null ) {
		self::$calls[] = array( 'stream', $this->scope, $only_section );
		foreach ( self::$lines as $line ) {
			if ( false === $emit( $line . "\n" ) ) {
				return new WP_Error( 'catalogue_export_output_failed', 'Output failed.' );
			}
		}
		return self::$result;
	}
}

$fixture_root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'free-library-catalogue-export-cli-' . bin2hex( random_bytes( 8 ) );
$wp_root      = $fixture_root . DIRECTORY_SEPARATOR . 'WordPress';
$uploads_root = $fixture_root . DIRECTORY_SEPARATOR . 'uploads';
$private_dir  = $fixture_root . DIRECTORY_SEPARATOR . 'private';
$unsafe_dir   = $fixture_root . DIRECTORY_SEPARATOR . 'unsafe';
$failed       = false;
$GLOBALS['catalogue_export_cli_assertions'] = 0;

try {
	catalogue_export_cli_assert( mkdir( $fixture_root, 0700 ), 'Fixture root should be created.' );
	catalogue_export_cli_assert( chmod( $fixture_root, 0700 ), 'Fixture root should be private.' );
	catalogue_export_cli_assert( mkdir( $wp_root, 0700 ), 'Disposable WordPress root should be created.' );
	catalogue_export_cli_assert( mkdir( $uploads_root, 0700 ), 'Disposable uploads root should be created.' );
	catalogue_export_cli_assert( mkdir( $private_dir, 0700 ), 'Private output directory should be created.' );
	catalogue_export_cli_assert( chmod( $private_dir, 0700 ), 'Private output directory should be mode 0700.' );
	catalogue_export_cli_assert( mkdir( $unsafe_dir, 0750 ), 'Unsafe output directory should be created.' );
	catalogue_export_cli_assert( chmod( $unsafe_dir, 0750 ), 'Unsafe output directory should retain group access.' );

	define( 'ABSPATH', $wp_root . DIRECTORY_SEPARATOR );
	define( 'WP_CLI', true );
	$GLOBALS['catalogue_export_cli_actor']   = 19;
	$GLOBALS['catalogue_export_cli_admin']   = true;
	$GLOBALS['catalogue_export_cli_uploads'] = $uploads_root;
	require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-cli.php';

	$command = new Free_Library_CLI();

	// Standard output mode delivers exactly the stream lines.
	Free_Library_Catalogue_Export_Service::$calls = array();
	catalogue_export_cli_assert( catalogue_export_cli_invoke( $command, array(), array() ), 'A default export to stdout should complete.' );
	catalogue_export_cli_assert( Free_Library_Catalogue_Export_Service::$lines === WP_CLI::$lines, 'Stdout should receive every stream line once.' );
	catalogue_export_cli_assert( array( array( 'construct', 'all', null ), array( 'stream', 'all', null ) ) === Free_Library_Catalogue_Export_Service::$calls, 'The default call should use the all scope and every section.' );
	catalogue_export_cli_assert( array() === WP_CLI::$successes, 'Stdout mode should not add a trailing success line.' );

	// One private file receives the same bytes, is never named in output, and verifies by readback.
	Free_Library_Catalogue_Export_Service::$calls = array();
	$target = $private_dir . DIRECTORY_SEPARATOR . 'export.ndjson';
	catalogue_export_cli_assert( catalogue_export_cli_invoke( $command, array(), array( 'section' => 'items', 'scope' => 'public', 'output' => $target ) ), 'A valid private file export should complete.' );
	catalogue_export_cli_assert( array( array( 'construct', 'public', null ), array( 'stream', 'public', 'items' ) ) === Free_Library_Catalogue_Export_Service::$calls, 'Section and scope should reach the service exactly once.' );
	// PHP 8.2 keeps the command's lstat() in the stat cache after chmod(); read the mode from disk.
	clearstatcache( true, $target );
	catalogue_export_cli_assert( is_file( $target ) && 0600 === ( fileperms( $target ) & 0777 ), 'The export file should exist with mode 0600.' );
	$expected_bytes = '';
	foreach ( Free_Library_Catalogue_Export_Service::$lines as $line ) {
		$expected_bytes .= $line . "\n";
	}
	catalogue_export_cli_assert( $expected_bytes === file_get_contents( $target ), 'The private file should hold every streamed line.' );
	catalogue_export_cli_assert( 1 === count( WP_CLI::$successes ) && false === strpos( WP_CLI::$successes[0], 'export.ndjson' ) && false === strpos( WP_CLI::$successes[0], $private_dir ), 'Success should report the size without the private path.' );
	catalogue_export_cli_assert( false !== strpos( WP_CLI::$successes[0], size_format( strlen( $expected_bytes ) ) ), 'Success should report the human-readable size of the written file.' );
	catalogue_export_cli_assert( array() === WP_CLI::$lines, 'File mode should print no export line.' );

	// A service refusal after partial output removes only the file this command created.
	$failed_target = $private_dir . DIRECTORY_SEPARATOR . 'failed.ndjson';
	Free_Library_Catalogue_Export_Service::$result = new WP_Error( 'catalogue_export_changed', 'Changed.' );
	$GLOBALS['catalogue_export_cli_pending_path']        = $failed_target;
	$GLOBALS['catalogue_export_cli_error_file_exists'] = array();
	catalogue_export_cli_assert( ! catalogue_export_cli_invoke( $command, array(), array( 'output' => $failed_target ) ), 'A service refusal should fail the command.' );
	$GLOBALS['catalogue_export_cli_pending_path'] = null;
	catalogue_export_cli_assert( array( false ) === $GLOBALS['catalogue_export_cli_error_file_exists'], 'The partial file must already be gone when WP_CLI::error() is called.' );
	catalogue_export_cli_assert( false === @lstat( $failed_target ), 'A refused export should leave no owned artifact.' );
	catalogue_export_cli_assert( false === strpos( (string) WP_CLI::$last_error, 'Changed.' ), 'Service diagnostics should not be reprinted.' );
	Free_Library_Catalogue_Export_Service::$result = true;

	// Existing files are never opened, replaced or removed.
	$existing = $private_dir . DIRECTORY_SEPARATOR . 'existing.ndjson';
	catalogue_export_cli_assert( false !== file_put_contents( $existing, 'KEEP-EXISTING' ), 'Existing-file fixture should be created.' );
	chmod( $existing, 0600 );
	$symlink_target = $private_dir . DIRECTORY_SEPARATOR . 'symlink.ndjson';
	catalogue_export_cli_assert( symlink( $existing, $symlink_target ), 'A disposable target symlink should be created.' );

	// Non-administrators and unauthenticated actors are refused before the service.
	$GLOBALS['catalogue_export_cli_admin'] = false;
	Free_Library_Catalogue_Export_Service::$calls = array();
	catalogue_export_cli_assert( ! catalogue_export_cli_invoke( $command, array(), array() ), 'A non-administrator export should fail.' );
	catalogue_export_cli_assert( array() === Free_Library_Catalogue_Export_Service::$calls, 'A non-administrator export should not reach the service.' );
	$GLOBALS['catalogue_export_cli_admin'] = true;
	$GLOBALS['catalogue_export_cli_actor'] = 0;
	catalogue_export_cli_assert( ! catalogue_export_cli_invoke( $command, array(), array() ), 'An unauthenticated export should fail.' );
	catalogue_export_cli_assert( array() === Free_Library_Catalogue_Export_Service::$calls, 'An unauthenticated export should not reach the service.' );
	$GLOBALS['catalogue_export_cli_actor'] = 19;

	$invalid_cases = array(
		'unknown section'       => array( array(), array( 'section' => 'secrets' ) ),
		'unknown scope'         => array( array(), array( 'scope' => 'private' ) ),
		'unknown flag'          => array( array(), array( 'verbose' => true ) ),
		'extra positional'      => array( array( 'extra' ), array() ),
		'relative output'       => array( array(), array( 'output' => 'relative.ndjson' ) ),
		'existing file'         => array( array(), array( 'output' => $existing ) ),
		'existing symlink'      => array( array(), array( 'output' => $symlink_target ) ),
		'unsafe parent mode'    => array( array(), array( 'output' => $unsafe_dir . '/unsafe.ndjson' ) ),
		'ABSPATH output'        => array( array(), array( 'output' => $wp_root . '/inside-core.ndjson' ) ),
		'uploads output'        => array( array(), array( 'output' => $uploads_root . '/inside-uploads.ndjson' ) ),
		'oversized path'        => array( array(), array( 'output' => '/' . str_repeat( 'p', 4096 ) ) ),
		'line break path'       => array( array(), array( 'output' => $private_dir . "/bad\npath.ndjson" ) ),
		'NUL path'              => array( array(), array( 'output' => $private_dir . "/bad\0path.ndjson" ) ),
	);
	foreach ( $invalid_cases as $label => $case ) {
		Free_Library_Catalogue_Export_Service::$calls = array();
		catalogue_export_cli_assert( ! catalogue_export_cli_invoke( $command, $case[0], $case[1] ), $label . ' should be rejected.' );
		catalogue_export_cli_assert( array() === Free_Library_Catalogue_Export_Service::$calls, $label . ' should be rejected before the service.' );
		catalogue_export_cli_assert( array() === WP_CLI::$lines, $label . ' should print no export line.' );
	}
	catalogue_export_cli_assert( 'KEEP-EXISTING' === file_get_contents( $existing ), 'The existing file should remain unchanged.' );

	fwrite( STDOUT, 'PASS: Catalogue export CLI regression (' . $GLOBALS['catalogue_export_cli_assertions'] . " assertions).\n" );
} catch ( Throwable $error ) {
	fwrite( STDERR, 'FAIL: ' . $error->getMessage() . "\n" );
	$failed = true;
} finally {
	catalogue_export_cli_remove_tree( $fixture_root );
}

exit( $failed ? 1 : 0 );

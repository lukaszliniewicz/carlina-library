<?php
/**
 * Prove the YouTube conversion-plan CLI writes only a bounded private artifact.
 *
 * @package Free_Library
 */

declare( strict_types=1 );

/** Test-only exception raised by the WP-CLI error stand-in. */
final class YouTube_Conversion_Plan_CLI_Error extends RuntimeException {}

/** Test-only WordPress error stand-in. */
final class WP_Error {
	/**
	 * Create a WordPress error stand-in.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 */
	public function __construct( public string $code, public string $message ) {}
}

/** Test-only WP-CLI output and registration stand-in. */
final class WP_CLI {
	/** @var list<string> */
	public static array $lines = array();
	/** @var string|null */
	public static ?string $last_error = null;
	/** @var int */
	public static int $registrations = 0;
	/** @var string|null */
	public static ?string $registered_name = null;
	/** @var string|null */
	public static ?string $registered_class = null;
	/**
	 * Exact command registration order and owner.
	 *
	 * @var array<string,string>
	 */
	public static array $commands = array();

	/**
	 * Capture a structured CLI line.
	 *
	 * @param string $message Output line.
	 */
	public static function line( string $message ): void {
		self::$lines[] = $message;
	}

	/**
	 * Capture an error as an exception.
	 *
	 * @param string $message Error message.
	 * @throws YouTube_Conversion_Plan_CLI_Error When WP-CLI reports an error.
	 */
	public static function error( string $message ): void {
		self::$last_error = $message;
		throw new YouTube_Conversion_Plan_CLI_Error( esc_html( $message ) );
	}

	/**
	 * Count command registration.
	 *
	 * @param string $name Command name.
	 * @param string $class_name Command class.
	 */
	public static function add_command( string $name, string $class_name ): void {
		++self::$registrations;
		self::$commands[ $name ] = $class_name;
		self::$registered_name   = $name;
		self::$registered_class  = $class_name;
	}
}

/** Test-only service fake, defined to prevent loading the database service. */
final class Free_Library_YouTube_Conversion_Plan {
	/** @var int */
	public static int $calls = 0;
	/** @var list<int> */
	public static array $last_ids = array();
	/** @var int */
	public static int $last_actor = 0;
	/** @var array<string,mixed>|WP_Error|null */
	public static mixed $response = null;

	/**
	 * Return the configured manifest fixture.
	 *
	 * @param array<mixed> $item_ids Selected IDs.
	 * @param int          $actor Explicit principal.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function create( array $item_ids, int $actor ): array|WP_Error {
		++self::$calls;
		self::$last_ids   = $item_ids;
		self::$last_actor = $actor;
		return self::$response;
	}
}

/**
 * Return the supplied translation unchanged.
 *
 * @param string $text Text to translate.
 * @param string $domain Translation domain.
 */
function __( string $text, string $domain = 'default' ): string {
	unset( $domain );
	return $text;
}

/** Return the configured current user ID. */
function get_current_user_id(): int {
	return $GLOBALS['youtube_plan_cli_actor'];
}

/**
 * Return the configured uploads directory without creating it.
 *
 * @param string|null $time Optional upload time.
 * @param bool        $create_dir Whether WordPress should create the directory.
 * @return array{basedir:string}
 */
function wp_upload_dir( ?string $time = null, bool $create_dir = true ): array {
	youtube_plan_cli_assert( null === $time && false === $create_dir, 'Uploads inspection must not create a directory.' );
	return array( 'basedir' => $GLOBALS['youtube_plan_cli_uploads'] );
}

/**
 * Encode JSON using the WordPress function signature.
 *
 * @param mixed $value Value to encode.
 * @param int   $flags JSON flags.
 * @param int   $depth Maximum depth.
 * @return string|false
 * @throws RuntimeException For a controlled private serialization failure.
 */
function wp_json_encode( mixed $value, int $flags = 0, int $depth = 512 ): string|false {
	$GLOBALS['youtube_plan_cli_json_calls'] = ( $GLOBALS['youtube_plan_cli_json_calls'] ?? 0 ) + 1;
	if ( ( $GLOBALS['youtube_plan_cli_json_fault'] ?? null ) === $GLOBALS['youtube_plan_cli_json_calls'] ) {
		throw new RuntimeException( 'private-fixture-encoding-detail' );
	}
	return json_encode( $value, $flags, $depth );
}

/**
 * Check the WordPress error stand-in.
 *
 * @param mixed $value Value to check.
 */
function is_wp_error( mixed $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * Escape fixture output using the WordPress HTML escaping contract.
 *
 * @param string $text Text to escape.
 */
function esc_html( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}

/**
 * Fail with a bounded fixture message.
 *
 * @param bool   $condition Expected condition.
 * @param string $message Failure description.
 * @throws RuntimeException When the assertion fails.
 */
function youtube_plan_cli_assert( bool $condition, string $message ): void {
	if ( $condition ) {
		return;
	}

	throw new RuntimeException( esc_html( $message ) );
}

/**
 * Run one command call and capture whether WP-CLI rejected it.
 *
 * @param Free_Library_CLI    $command Command instance.
 * @param array<mixed>        $args Positional arguments.
 * @param array<string,mixed> $assoc_args Named arguments.
 * @return bool True when the command completed without an error.
 */
function youtube_plan_cli_invoke( Free_Library_CLI $command, array $args, array $assoc_args ): bool {
	WP_CLI::$lines      = array();
	WP_CLI::$last_error = null;
	try {
		$command->youtube_conversion_plan( $args, $assoc_args );
	} catch ( YouTube_Conversion_Plan_CLI_Error $error ) {
		return false;
	}

	return true;
}

/**
 * Build a valid service manifest with known private material.
 *
 * @param array<string> $states Item states.
 * @return array<string,mixed>
 */
function youtube_plan_cli_manifest( array $states ): array {
	$items = array();
	foreach ( $states as $index => $state ) {
		$items[] = array(
			'item_id'      => $index + 1,
			'state'        => $state,
			'private_fact' => 'PRIVATE-FACT-SHOULD-NOT-PRINT',
		);
	}

	return array(
		'schema_version' => 2,
		'family'         => 'legacy_youtube',
		'items'          => $items,
	);
}

/**
 * Remove the disposable fixture tree and only its contents.
 *
 * @param string $path Fixture path.
 */
function youtube_plan_cli_remove_tree( string $path ): void {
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
		youtube_plan_cli_remove_tree( $path . DIRECTORY_SEPARATOR . $entry );
	}
	@rmdir( $path );
}

$fixture_root = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'free-library-youtube-plan-' . bin2hex( random_bytes( 8 ) );
$wp_root      = $fixture_root . DIRECTORY_SEPARATOR . 'WordPress';
$uploads_root = $fixture_root . DIRECTORY_SEPARATOR . 'uploads';
$private_dir  = $fixture_root . DIRECTORY_SEPARATOR . 'private';
$unsafe_dir   = $fixture_root . DIRECTORY_SEPARATOR . 'unsafe';
$failed       = false;

try {
	youtube_plan_cli_assert( mkdir( $fixture_root, 0700 ), 'Fixture root should be created.' );
	youtube_plan_cli_assert( chmod( $fixture_root, 0700 ), 'Fixture root should be private.' );
	youtube_plan_cli_assert( mkdir( $wp_root, 0700 ), 'Disposable WordPress root should be created.' );
	youtube_plan_cli_assert( mkdir( $uploads_root, 0700 ), 'Disposable uploads root should be created.' );
	youtube_plan_cli_assert( mkdir( $private_dir, 0700 ), 'Private output directory should be created.' );
	youtube_plan_cli_assert( chmod( $private_dir, 0700 ), 'Private output directory should be mode 0700.' );
	youtube_plan_cli_assert( mkdir( $unsafe_dir, 0750 ), 'Unsafe output directory should be created.' );
	youtube_plan_cli_assert( chmod( $unsafe_dir, 0750 ), 'Unsafe output directory should retain group access.' );

	define( 'ABSPATH', $wp_root . DIRECTORY_SEPARATOR );
	define( 'WP_CLI', true );
	$GLOBALS['youtube_plan_cli_actor']   = 19;
	$GLOBALS['youtube_plan_cli_uploads'] = $uploads_root;
	require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-cli.php';

	$command = new Free_Library_CLI();
	youtube_plan_cli_assert(
		10 === WP_CLI::$registrations && array(
			'free-library'                        => 'Free_Library_CLI',
			'free-library youtube-conversion'     => 'Free_Library_YouTube_Conversion_CLI',
			'free-library translation-retirement' => 'Free_Library_Translation_Retirement_CLI',
			'free-library review'                 => 'Free_Library_Translation_Review_CLI',
			'free-library jobs'                   => 'Free_Library_Jobs_CLI',
			'free-library setup'                  => 'Free_Library_Setup_CLI',
			'free-library sources'                => 'Free_Library_Sources_CLI',
			'free-library files'                  => 'Free_Library_Stored_Files_CLI',
			'free-library move'                   => 'Free_Library_Move_CLI',
			'free-library people'                 => 'Free_Library_People_Lookup_CLI',
		) === WP_CLI::$commands,
		'The plugin CLI should register its root and the finite conversion, retirement, review, jobs, setup, sources, files, move and people commands.'
	);

	$target = $private_dir . DIRECTORY_SEPARATOR . 'valid-manifest.json';
	Free_Library_YouTube_Conversion_Plan::$response = youtube_plan_cli_manifest( array( 'ready', 'review', 'missing', 'denied' ) );
	youtube_plan_cli_assert(
		youtube_plan_cli_invoke(
			$command,
			array(),
			array(
				'item-ids' => '3,1,4,2',
				'manifest' => $target,
			)
		),
		'A valid manifest should be written.'
	);
	youtube_plan_cli_assert( array( 3, 1, 4, 2 ) === Free_Library_YouTube_Conversion_Plan::$last_ids, 'The service should receive canonical selected IDs in input order.' );
	youtube_plan_cli_assert( 19 === Free_Library_YouTube_Conversion_Plan::$last_actor, 'The service should receive the explicit current principal.' );
	youtube_plan_cli_assert( is_file( $target ), 'The manifest artifact should exist.' );
	youtube_plan_cli_assert( 0600 === ( fileperms( $target ) & 0777 ), 'The manifest artifact should have mode 0600.' );
	$manifest_bytes = file_get_contents( $target );
	youtube_plan_cli_assert( is_string( $manifest_bytes ) && "\n" === substr( $manifest_bytes, -1 ), 'The manifest should be newline-terminated JSON.' );
	$decoded_manifest = json_decode( $manifest_bytes, true );
	youtube_plan_cli_assert( is_array( $decoded_manifest ) && $decoded_manifest === Free_Library_YouTube_Conversion_Plan::$response, 'The saved JSON should round-trip exactly.' );
	youtube_plan_cli_assert( 1 === count( WP_CLI::$lines ), 'Success should print one JSON line.' );
	$summary_line = WP_CLI::$lines[0];
	$summary      = json_decode( $summary_line, true );
	youtube_plan_cli_assert( is_array( $summary ), 'The success line should be JSON.' );
	$summary_keys = array_keys( $summary );
	sort( $summary_keys );
	youtube_plan_cli_assert( array( 'manifest_sha256', 'schema_version', 'selected_count', 'state_counts' ) === $summary_keys, 'The summary should contain only its four contracted fields.' );
	youtube_plan_cli_assert( 2 === $summary['schema_version'] && 4 === $summary['selected_count'], 'The summary should report schema and selected count.' );
	youtube_plan_cli_assert( hash_file( 'sha256', $target ) === $summary['manifest_sha256'], 'The summary digest should match the saved manifest.' );
	youtube_plan_cli_assert(
		array(
			'ready'   => 1,
			'review'  => 1,
			'missing' => 1,
			'denied'  => 1,
		) === $summary['state_counts'],
		'The summary should count the four allowed item states.'
	);
	youtube_plan_cli_assert( false === strpos( $summary_line, 'PRIVATE-FACT-SHOULD-NOT-PRINT' ) && false === strpos( $summary_line, 'valid-manifest.json' ) && false === strpos( $summary_line, $private_dir ), 'The summary should not reveal manifest facts or paths.' );

	$missing_uploads                                = $wp_root . DIRECTORY_SEPARATOR . 'wp-content' . DIRECTORY_SEPARATOR . 'uploads';
	$GLOBALS['youtube_plan_cli_uploads']            = $missing_uploads;
	$under_missing_upload_target                    = $private_dir . DIRECTORY_SEPARATOR . 'missing-uploads-manifest.json';
	Free_Library_YouTube_Conversion_Plan::$response = youtube_plan_cli_manifest( array( 'ready' ) );
	youtube_plan_cli_assert(
		youtube_plan_cli_invoke(
			$command,
			array(),
			array(
				'item-ids' => '8',
				'manifest' => $under_missing_upload_target,
			)
		),
		'A missing uploads directory beneath ABSPATH should not block a safe private artifact.'
	);
	youtube_plan_cli_assert( is_file( $under_missing_upload_target ) && ! file_exists( $missing_uploads ), 'The command should not create a missing uploads directory.' );
	$GLOBALS['youtube_plan_cli_uploads'] = $uploads_root;

	$broken_upload_ancestor = $wp_root . DIRECTORY_SEPARATOR . 'broken-uploads';
	youtube_plan_cli_assert( symlink( $fixture_root . DIRECTORY_SEPARATOR . 'absent-target', $broken_upload_ancestor ), 'A disposable broken uploads ancestor should be created.' );
	$GLOBALS['youtube_plan_cli_uploads'] = $broken_upload_ancestor . DIRECTORY_SEPARATOR . 'uploads';
	$broken_upload_target                = $private_dir . DIRECTORY_SEPARATOR . 'broken-uploads-manifest.json';
	$calls_before                        = Free_Library_YouTube_Conversion_Plan::$calls;
	youtube_plan_cli_assert(
		! youtube_plan_cli_invoke(
			$command,
			array(),
			array(
				'item-ids' => '8',
				'manifest' => $broken_upload_target,
			)
		),
		'A broken uploads ancestor must remain unprovable.'
	);
	youtube_plan_cli_assert( $calls_before === Free_Library_YouTube_Conversion_Plan::$calls && false === @lstat( $broken_upload_target ), 'An unprovable uploads root must create no artifact and call no builder.' );
	$GLOBALS['youtube_plan_cli_uploads'] = $uploads_root;

	$symlink_parent = $fixture_root . DIRECTORY_SEPARATOR . 'private-link';
	youtube_plan_cli_assert( symlink( $private_dir, $symlink_parent ), 'A disposable symlink ancestor should be created.' );

	$existing_path = $private_dir . DIRECTORY_SEPARATOR . 'existing.json';
	youtube_plan_cli_assert( false !== file_put_contents( $existing_path, 'KEEP-EXISTING' ), 'Existing-file fixture should be created.' );
	chmod( $existing_path, 0600 );
	$referent_path = $private_dir . DIRECTORY_SEPARATOR . 'symlink-referent.json';
	youtube_plan_cli_assert( false !== file_put_contents( $referent_path, 'KEEP-REFERENT' ), 'Symlink referent fixture should be created.' );
	chmod( $referent_path, 0600 );
	$symlink_target = $private_dir . DIRECTORY_SEPARATOR . 'existing-link.json';
	youtube_plan_cli_assert( symlink( $referent_path, $symlink_target ), 'A disposable target symlink should be created.' );

	$invalid_cases = array(
		'malformed empty IDs'       => array(
			array(),
			array(
				'item-ids' => '',
				'manifest' => $private_dir . '/bad-empty.json',
			),
		),
		'malformed zero ID'         => array(
			array(),
			array(
				'item-ids' => '0',
				'manifest' => $private_dir . '/bad-zero.json',
			),
		),
		'malformed leading zero'    => array(
			array(),
			array(
				'item-ids' => '01',
				'manifest' => $private_dir . '/bad-leading-zero.json',
			),
		),
		'malformed signed ID'       => array(
			array(),
			array(
				'item-ids' => '+1',
				'manifest' => $private_dir . '/bad-signed.json',
			),
		),
		'malformed spaced ID'       => array(
			array(),
			array(
				'item-ids' => '1, 2',
				'manifest' => $private_dir . '/bad-spaced.json',
			),
		),
		'duplicate IDs'             => array(
			array(),
			array(
				'item-ids' => '1,1',
				'manifest' => $private_dir . '/bad-duplicate.json',
			),
		),
		'overflow ID'               => array(
			array(),
			array(
				'item-ids' => (string) PHP_INT_MAX . '0',
				'manifest' => $private_dir . '/bad-overflow.json',
			),
		),
		'more than 25 IDs'          => array(
			array(),
			array(
				'item-ids' => implode( ',', range( 1, 26 ) ),
				'manifest' => $private_dir . '/bad-count.json',
			),
		),
		'unknown flag'              => array(
			array(),
			array(
				'item-ids' => '1',
				'manifest' => $private_dir . '/bad-flag.json',
				'verbose'  => true,
			),
		),
		'extra positional argument' => array(
			array( 'extra' ),
			array(
				'item-ids' => '1',
				'manifest' => $private_dir . '/bad-args.json',
			),
		),
		'missing required flag'     => array( array(), array( 'item-ids' => '1' ) ),
		'relative output path'      => array(
			array(),
			array(
				'item-ids' => '1',
				'manifest' => 'relative-manifest.json',
			),
		),
		'symlink ancestor'          => array(
			array(),
			array(
				'item-ids' => '1',
				'manifest' => $symlink_parent . '/ancestor-link.json',
			),
		),
		'existing file'             => array(
			array(),
			array(
				'item-ids' => '1',
				'manifest' => $existing_path,
			),
		),
		'existing target symlink'   => array(
			array(),
			array(
				'item-ids' => '1',
				'manifest' => $symlink_target,
			),
		),
		'unsafe parent mode'        => array(
			array(),
			array(
				'item-ids' => '1',
				'manifest' => $unsafe_dir . '/unsafe.json',
			),
		),
		'ABSPATH output'            => array(
			array(),
			array(
				'item-ids' => '1',
				'manifest' => $wp_root . '/inside-core.json',
			),
		),
		'plugin root output'        => array(
			array(),
			array(
				'item-ids' => '1',
				'manifest' => dirname( __DIR__ ) . '/free-library/includes/youtube-plan-' . bin2hex( random_bytes( 4 ) ) . '.json',
			),
		),
		'uploads output'            => array(
			array(),
			array(
				'item-ids' => '1',
				'manifest' => $uploads_root . '/inside-uploads.json',
			),
		),
		'oversized path'            => array(
			array(),
			array(
				'item-ids' => '1',
				'manifest' => '/' . str_repeat( 'p', 4096 ),
			),
		),
		'line break path'           => array(
			array(),
			array(
				'item-ids' => '1',
				'manifest' => $private_dir . "/bad\npath.json",
			),
		),
		'NUL path'                  => array(
			array(),
			array(
				'item-ids' => '1',
				'manifest' => $private_dir . "/bad\0path.json",
			),
		),
	);

	foreach ( $invalid_cases as $label => $case ) {
		$calls_before = Free_Library_YouTube_Conversion_Plan::$calls;
		$path         = $case[1]['manifest'] ?? null;
		youtube_plan_cli_assert( ! youtube_plan_cli_invoke( $command, $case[0], $case[1] ), "{$label} should be rejected." );
		youtube_plan_cli_assert( $calls_before === Free_Library_YouTube_Conversion_Plan::$calls, "{$label} should be rejected before the service." );
		youtube_plan_cli_assert( array() === WP_CLI::$lines, "{$label} should not print a success result." );
		if ( is_string( $path ) && false === strpos( $path, "\0" ) ) {
			clearstatcache( true, $path );
			youtube_plan_cli_assert( false === @lstat( $path ) || in_array( $label, array( 'existing file', 'existing target symlink' ), true ), "{$label} should not create an artifact." );
		}
	}
	youtube_plan_cli_assert( 'KEEP-EXISTING' === file_get_contents( $existing_path ), 'The existing file should remain unchanged.' );
	youtube_plan_cli_assert( 'KEEP-REFERENT' === file_get_contents( $referent_path ), 'The symlink referent should remain unchanged.' );

	$GLOBALS['youtube_plan_cli_actor'] = 0;
	$calls_before                      = Free_Library_YouTube_Conversion_Plan::$calls;
	$actor_target                      = $private_dir . DIRECTORY_SEPARATOR . 'actor-zero.json';
	youtube_plan_cli_assert(
		! youtube_plan_cli_invoke(
			$command,
			array(),
			array(
				'item-ids' => '1',
				'manifest' => $actor_target,
			)
		),
		'A zero current actor should be refused.'
	);
	youtube_plan_cli_assert( $calls_before === Free_Library_YouTube_Conversion_Plan::$calls && false === @lstat( $actor_target ), 'A zero actor should be refused before service access or file creation.' );
	$GLOBALS['youtube_plan_cli_actor'] = 19;

	$service_error_target                           = $private_dir . DIRECTORY_SEPARATOR . 'service-error.json';
	Free_Library_YouTube_Conversion_Plan::$response = new WP_Error( 'private_stage', 'SENSITIVE-SERVICE-DETAIL-SHOULD-NOT-PRINT' );
	youtube_plan_cli_assert(
		! youtube_plan_cli_invoke(
			$command,
			array(),
			array(
				'item-ids' => '1',
				'manifest' => $service_error_target,
			)
		),
		'A service WP_Error should fail.'
	);
	youtube_plan_cli_assert( false === @lstat( $service_error_target ), 'A service error should not create an artifact.' );
	youtube_plan_cli_assert( false === strpos( (string) WP_CLI::$last_error, 'SENSITIVE-SERVICE-DETAIL-SHOULD-NOT-PRINT' ), 'A service error message should not be leaked.' );

	$oversized_target                               = $private_dir . DIRECTORY_SEPARATOR . 'oversized.json';
	$oversized_manifest                             = youtube_plan_cli_manifest( array( 'ready' ) );
	$oversized_manifest['padding']                  = str_repeat( 'x', 1048576 );
	Free_Library_YouTube_Conversion_Plan::$response = $oversized_manifest;
	youtube_plan_cli_assert(
		! youtube_plan_cli_invoke(
			$command,
			array(),
			array(
				'item-ids' => '1',
				'manifest' => $oversized_target,
			)
		),
		'An oversized JSON manifest should fail.'
	);
	youtube_plan_cli_assert( false === @lstat( $oversized_target ), 'An oversized JSON manifest should not create an artifact.' );

	$bad_state_target                               = $private_dir . DIRECTORY_SEPARATOR . 'bad-state.json';
	Free_Library_YouTube_Conversion_Plan::$response = youtube_plan_cli_manifest( array( 'unknown' ) );
	youtube_plan_cli_assert(
		! youtube_plan_cli_invoke(
			$command,
			array(),
			array(
				'item-ids' => '1',
				'manifest' => $bad_state_target,
			)
		),
		'An unknown item state should fail structural validation.'
	);
	youtube_plan_cli_assert( false === @lstat( $bad_state_target ), 'A structurally invalid manifest should not create an artifact.' );

	$GLOBALS['youtube_plan_cli_json_calls']         = 0;
	$GLOBALS['youtube_plan_cli_json_fault']         = 2;
	$summary_failure_target                         = $private_dir . DIRECTORY_SEPARATOR . 'summary-error.json';
	Free_Library_YouTube_Conversion_Plan::$response = youtube_plan_cli_manifest( array( 'ready' ) );
	youtube_plan_cli_assert(
		! youtube_plan_cli_invoke(
			$command,
			array(),
			array(
				'item-ids' => '1',
				'manifest' => $summary_failure_target,
			)
		),
		'A failed summary must refuse before artifact creation.'
	);
	youtube_plan_cli_assert( false === @lstat( $summary_failure_target ) && array() === WP_CLI::$lines && false === strpos( (string) WP_CLI::$last_error, 'private-fixture-encoding-detail' ), 'Summary encoding uncertainty must leave no artifact or private diagnostics.' );

	fwrite( STDOUT, "PASS: YouTube conversion plan CLI regression.\n" );
} catch ( Throwable $error ) {
	fwrite( STDERR, 'FAIL: ' . $error->getMessage() . "\n" );
	$failed = true;
} finally {
	youtube_plan_cli_remove_tree( $fixture_root );
}

if ( $failed ) {
	exit( 1 );
}

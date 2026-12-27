<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Descriptive contract fixture follows the repository test filename convention.
/**
 * `wp free-library upgrade`: every outcome, its message and its exit status.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'WP_CLI', true );
define( 'FREE_LIBRARY_VERSION', '1.7.200' );
define( 'FREE_LIBRARY_PLUGIN_DIR', dirname( __DIR__ ) . '/free-library/' );

final class WP_CLI {
	/** @var list<array{string,string}> */
	public static $messages = array();

	public static function add_command( $name, $handler ) {
		unset( $name, $handler );
	}

	public static function success( $message ) {
		self::$messages[] = array( 'success', (string) $message );
	}

	public static function error( $message ) {
		self::$messages[] = array( 'error', (string) $message );
	}
}

$GLOBALS['options'] = array();

function get_option( $name, $fallback = false ) {
	return $GLOBALS['options'][ $name ] ?? $fallback;
}

function delete_option( $name ) {
	unset( $GLOBALS['options'][ $name ] );
}

function wp_cache_delete( $key, $group = '' ) {
	unset( $key, $group );
}

// The real method, over an upgrade_check() that the test scripts.
$plugin = (string) file_get_contents( FREE_LIBRARY_PLUGIN_DIR . 'free-library.php' );
if ( 1 !== preg_match( '/\n\tpublic function upgrade_now\(\): string \{.*?\n\t\}\n/s', $plugin, $method ) ) {
	fwrite( STDERR, "FAIL: upgrade_now() was not found.\n" );
	exit( 1 );
}
// phpcs:ignore Squiz.PHP.Eval.Discouraged -- Runs the shipped method source in a fixture class.
eval(
	'final class Free_Library {
		public $check;
		public int $checks = 0;
		public static function instance(): self {
			static $instance;
			return $instance ??= new self();
		}
		public function upgrade_check(): void {
			++$this->checks;
			( $this->check )();
		}' . $method[0] . '}'
);

require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/class-free-library-cli.php';

function upgrade_command_assert( bool $condition, string $message ): void {
	if ( $condition ) {
		return;
	}
	fwrite( STDERR, "FAIL: {$message}\n" );
	exit( 1 );
}

/**
 * Run the command once.
 *
 * @param array<string,string> $options Stored options beforehand.
 * @param callable             $check   What upgrade_check() does.
 * @param string               $outcome Expected result of upgrade_now().
 * @param string               $type    Expected message type.
 * @param string               $needle  Expected part of the message.
 * @param int                  $checks  Expected upgrade_check() calls.
 */
function upgrade_command_case( array $options, callable $check, string $outcome, string $type, string $needle, int $checks ): void {
	$library        = Free_Library::instance();
	$library->check = $check;
	foreach ( array( 'method', 'command' ) as $through ) {
		$GLOBALS['options'] = $options;
		$library->checks    = 0;
		WP_CLI::$messages   = array();
		if ( 'method' === $through ) {
			upgrade_command_assert( $outcome === $library->upgrade_now(), "{$outcome}: wrong outcome." );
		} else {
			( new Free_Library_CLI() )->upgrade();
			upgrade_command_assert( 1 === count( WP_CLI::$messages ) && $type === WP_CLI::$messages[0][0], "{$outcome}: wrong exit status." );
			upgrade_command_assert( str_contains( WP_CLI::$messages[0][1], $needle ), "{$outcome}: message lacks '{$needle}'." );
		}
		upgrade_command_assert( $checks === $library->checks, "{$outcome}: wrong number of upgrade_check() calls." );
	}
}

$nothing = static function (): void {};
$advance = static function (): void {
	upgrade_command_assert( ! isset( $GLOBALS['options']['free_library_upgrade_retry_after'] ), 'The back-off must be cleared first.' );
	$GLOBALS['options']['free_library_version'] = FREE_LIBRARY_VERSION;
};
$overtaken = static function (): void {
	$GLOBALS['options']['free_library_version'] = '1.8.0';
};
$behind  = array(
	'free_library_version'             => '1.7.194',
	'free_library_upgrade_retry_after' => '9999999999',
);

upgrade_command_case( array( 'free_library_version' => FREE_LIBRARY_VERSION ), $nothing, 'current', 'success', FREE_LIBRARY_VERSION, 0 );
upgrade_command_case( array( 'free_library_version' => '1.8.0' ), $nothing, 'newer', 'error', 'newer than', 0 );
upgrade_command_case( array( 'free_library_version' => '1.6.9' ), $nothing, 'controlled', 'error', '`verify`', 1 );
upgrade_command_case( array( 'free_library_version' => FREE_LIBRARY_VERSION, 'free_library_localization_migration_pending' => 'yes' ), $nothing, 'unverified', 'error', 'localization-migration verify', 0 );
upgrade_command_case( array(), $nothing, 'unrecorded', 'error', 'does not restore it', 0 );
upgrade_command_case( $behind, $advance, 'upgraded', 'success', 'from 1.7.194 to ' . FREE_LIBRARY_VERSION, 1 );
upgrade_command_case( $behind, $overtaken, 'newer', 'error', 'at version 1.8.0', 1 );
upgrade_command_case( $behind, $nothing, 'failed', 'error', 'PHP error log', 1 );
upgrade_command_case( $behind + array( 'free_library_upgrade_lock' => '1' ), $nothing, 'busy', 'error', 'Another process', 1 );

echo "Upgrade command passed.\n";

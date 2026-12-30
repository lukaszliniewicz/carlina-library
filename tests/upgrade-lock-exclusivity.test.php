<?php
/**
 * Upgrade lock exclusivity: only the request that creates the row acquires it.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );
// A supported WordPress, so the plugin's version guard lets the bootstrap run.
$wp_version = '6.9';

function plugin_dir_path( $file ) {
	return dirname( $file ) . DIRECTORY_SEPARATOR;
}

function plugin_dir_url( $file ) {
	return 'https://library.invalid/' . basename( dirname( $file ) ) . '/';
}

function add_action( ...$arguments ) {
	unset( $arguments );
}

function add_filter( ...$arguments ) {
	unset( $arguments );
}

function register_activation_hook( ...$arguments ) {
	unset( $arguments );
}

function register_deactivation_hook( ...$arguments ) {
	unset( $arguments );
}

function add_shortcode( ...$arguments ) {
	unset( $arguments );
}

class WP_REST_Controller {}
class WP_Sitemaps_Provider {}

require_once dirname( __DIR__ ) . '/free-library/free-library.php';

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
	define( 'MINUTE_IN_SECONDS', 60 );
}

/**
 * Assert one fixture condition.
 *
 * @param bool   $condition Condition to check.
 * @param string $message   Failure description.
 * @return void
 */
function upgrade_lock_assert( bool $condition, string $message ): void {
	if ( $condition ) {
		return;
	}
	fwrite( STDERR, "Upgrade lock exclusivity failed: {$message}\n" );
	exit( 1 );
}

/**
 * Minimal options-table driver for the exclusive lock statements.
 */
final class Upgrade_Lock_Test_WPDB {
	/**
	 * Options table name.
	 *
	 * @var string
	 */
	public string $options = 'wp_options';

	/**
	 * Stored option rows, name to value.
	 *
	 * @var array<string,string>
	 */
	public array $rows = array();

	/**
	 * Executed statements.
	 *
	 * @var list<string>
	 */
	public array $queries = array();

	/**
	 * Render a prepared statement with quoted string values.
	 *
	 * @param string $query Query template.
	 * @param mixed  ...$arguments Placeholder values.
	 * @return string Rendered statement.
	 */
	public function prepare( string $query, ...$arguments ): string {
		foreach ( $arguments as $argument ) {
			$query = (string) preg_replace( '/%[ds]/', "'" . addslashes( (string) $argument ) . "'", $query, 1 );
		}
		return $query;
	}

	/**
	 * Tables that are there.
	 *
	 * @var list<string>
	 */
	public array $tables = array();

	/** @var string */
	public string $prefix = 'wp_';

	/**
	 * Escape a LIKE pattern as WordPress does.
	 *
	 * @param string $text Pattern.
	 * @return string Escaped pattern.
	 */
	public function esc_like( string $text ): string {
		return addcslashes( $text, '_%\\' );
	}

	/**
	 * Answer whether a table is there.
	 *
	 * @param string $query Rendered statement.
	 * @return string|null Table name.
	 */
	public function get_var( string $query ): ?string {
		foreach ( $this->tables as $table ) {
			if ( $query === $this->prepare( 'SHOW TABLES LIKE %s', $this->esc_like( $table ) ) ) {
				return $table;
			}
		}
		return null;
	}

	/**
	 * Execute the two lock statements against the in-memory row set.
	 *
	 * @param string $query Rendered statement.
	 * @return int Affected rows.
	 */
	public function query( string $query ): int {
		$this->queries[] = $query;
		if ( preg_match( "/^INSERT IGNORE INTO wp_options \\(option_name, option_value, autoload\\) VALUES \\('([^']+)', '([^']+)', 'off'\\)$/", $query, $match ) ) {
			if ( array_key_exists( $match[1], $this->rows ) ) {
				return 0;
			}
			$this->rows[ $match[1] ] = $match[2];
			return 1;
		}
		if ( preg_match( "/^UPDATE wp_options SET option_value = '([^']+)' WHERE option_name = '([^']+)' AND option_value = '([^']+)'$/", $query, $match ) ) {
			if ( ( $this->rows[ $match[2] ] ?? null ) !== $match[3] ) {
				return 0;
			}
			$this->rows[ $match[2] ] = $match[1];
			return 1;
		}
		return 0;
	}
}

$GLOBALS['upgrade_lock_test_wpdb'] = new Upgrade_Lock_Test_WPDB();
$GLOBALS['wpdb']                   = $GLOBALS['upgrade_lock_test_wpdb'];

/**
 * Read the fake stored option.
 *
 * @param string $name    Option name.
 * @param mixed  $default Absent default.
 * @return mixed Stored value or the default.
 */
function get_option( $name, $default = false ) {
	return $GLOBALS['upgrade_lock_test_wpdb']->rows[ $name ] ?? $default;
}

/**
 * Write the fake option, as WordPress answers: false for a failed or unchanged write.
 *
 * @param string $name  Option name.
 * @param mixed  $value New value.
 * @return bool Whether the row changed.
 */
function update_option( $name, $value ) {
	if ( empty( $GLOBALS['upgrade_lock_test_writes'] ) || get_option( $name ) === $value ) {
		return false;
	}
	$GLOBALS['upgrade_lock_test_wpdb']->rows[ $name ] = $value;
	return true;
}

/**
 * Ignore option-cache invalidation in this fixture.
 *
 * @param string $key   Cache key.
 * @param string $group Cache group.
 * @return bool Always true.
 */
function wp_cache_delete( $key, $group = '' ) {
	unset( $key, $group );
	return true;
}

$method = new ReflectionMethod( Free_Library::class, 'acquire_upgrade_lock' );
$method->setAccessible( true );
$library = Free_Library::instance();

$first = (string) time();
upgrade_lock_assert( true === $method->invoke( $library, 'free_library_upgrade_lock', $first ), 'The first taker must acquire the lock.' );
upgrade_lock_assert( $first === ( $GLOBALS['upgrade_lock_test_wpdb']->rows['free_library_upgrade_lock'] ?? null ), 'The first taker must store its value.' );

$second = (string) ( time() + 1 );
upgrade_lock_assert( false === $method->invoke( $library, 'free_library_upgrade_lock', $second ), 'A second taker must not acquire a fresh lock.' );
upgrade_lock_assert( $first === ( $GLOBALS['upgrade_lock_test_wpdb']->rows['free_library_upgrade_lock'] ?? null ), 'A second taker must not overwrite the owner value.' );

$GLOBALS['upgrade_lock_test_wpdb']->rows['free_library_upgrade_lock'] = (string) ( time() - 10 * MINUTE_IN_SECONDS );
upgrade_lock_assert( true === $method->invoke( $library, 'free_library_upgrade_lock', $second ), 'An exact stale value may be taken over.' );
upgrade_lock_assert( $second === ( $GLOBALS['upgrade_lock_test_wpdb']->rows['free_library_upgrade_lock'] ?? null ), 'The takeover must write the new owner value.' );

$queries = implode( "\n", $GLOBALS['upgrade_lock_test_wpdb']->queries );
upgrade_lock_assert( false !== strpos( $queries, "INSERT IGNORE INTO wp_options (option_name, option_value, autoload) VALUES ('free_library_upgrade_lock'" ), 'The lock must be created with one INSERT IGNORE.' );

// The stored version advances only past a stored flush note.
$flush = new ReflectionMethod( Free_Library::class, 'request_rewrite_flush' );
$flush->setAccessible( true );
upgrade_lock_assert( false === $flush->invoke( $library ), 'A flush note that was not written must be reported.' );
$GLOBALS['upgrade_lock_test_writes'] = true;
upgrade_lock_assert( true === $flush->invoke( $library ), 'A written flush note must count.' );
upgrade_lock_assert( true === $flush->invoke( $library ), 'So must one that was there already, although nothing changes.' );

// Nor before both tables of the file list are there.
$files = 'wp_free_library_stored_files';
$uses  = 'wp_free_library_stored_file_uses';
foreach ( array( array(), array( $files ), array( $uses ) ) as $there ) {
	$GLOBALS['upgrade_lock_test_wpdb']->tables = $there;
	upgrade_lock_assert( false === Free_Library_Stored_Files_Table::exist(), 'A missing table of the file list must be reported.' );
}
$GLOBALS['upgrade_lock_test_wpdb']->tables = array( $files, $uses );
upgrade_lock_assert( true === Free_Library_Stored_Files_Table::exist(), 'Both tables of the file list must count.' );
$source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/free-library.php' );
$guard  = strpos( $source, "'1.7.192', '<' ) && ! Free_Library_Stored_Files_Table::exist()" );
$write  = strrpos( $source, "update_option( 'free_library_version', FREE_LIBRARY_VERSION );" );
upgrade_lock_assert( false !== $guard && false !== $write && $guard < $write, 'The tables must be looked for before the version is stored.' );

// Nor before the index of contents entries is.
upgrade_lock_assert( false === Free_Library_Contents_Index::exists(), 'A missing index of contents entries must be reported.' );
$GLOBALS['upgrade_lock_test_wpdb']->tables = array( 'wp_free_library_version_toc_entries' );
upgrade_lock_assert( true === Free_Library_Contents_Index::exists(), 'The index of contents entries must count.' );
$guard = strpos( $source, 'if ( ! Free_Library_Contents_Index::exists() ) {' );
upgrade_lock_assert( false !== $guard && $guard < $write, 'The index must be looked for before the version is stored.' );

// Nor before the table of file origins is.
upgrade_lock_assert( false === Free_Library_Origins::exists(), 'A missing table of file origins must be reported.' );
$GLOBALS['upgrade_lock_test_wpdb']->tables = array( 'wp_free_library_origins' );
upgrade_lock_assert( true === Free_Library_Origins::exists(), 'The table of file origins must count.' );
$guard = strpos( $source, 'if ( ! Free_Library_Origins::exists() ) {' );
upgrade_lock_assert( false !== $guard && $guard < $write, 'The table of file origins must be looked for before the version is stored.' );

// Nor before people have their certainty, identifiers and former addresses.
upgrade_lock_assert( false === Free_Library_Author_Addresses::exists(), 'A missing table of former addresses must be reported.' );
$GLOBALS['upgrade_lock_test_wpdb']->tables = array( 'wp_free_library_author_addresses' );
upgrade_lock_assert( true === Free_Library_Author_Addresses::exists(), 'The table of former addresses must count.' );
$GLOBALS['upgrade_lock_test_wpdb']->tables = array();
upgrade_lock_assert( false === Free_Library_People_Lookup_Store::exists(), 'A missing table of lookups must be reported.' );
$guard = strpos( $source, 'if ( ! Free_Library_Author_Identifiers::exists() || ! Free_Library_Author_Addresses::exists() || ! Free_Library_People_Lookup_Store::exists() ) {' );
upgrade_lock_assert( false !== $guard && $guard < $write, 'People must be complete before the version is stored.' );

// Nor before the table of facts about contents entries is.
upgrade_lock_assert( false === Free_Library_Contributions::exists(), 'A missing table of facts about entries must be reported.' );
$GLOBALS['upgrade_lock_test_wpdb']->tables = array( 'wp_free_library_version_toc_contributions' );
upgrade_lock_assert( true === Free_Library_Contributions::exists(), 'The table of facts about entries must count.' );
$guard = strpos( $source, 'if ( ! Free_Library_Contributions::exists() ) {' );
upgrade_lock_assert( false !== $guard && $guard < $write, 'It must be looked for before the version is stored.' );

echo "Upgrade lock exclusivity passed.\n";

<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- Repository fixture naming.
/**
 * Protected media root: containment, readiness and owner-only modes.
 *
 * Run with a disposable scratch directory available through the system
 * temporary directory. The fixture defines only the WordPress surface that
 * Free_Library_Local_Storage uses.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

// A permissive umask proves the storage tree does not inherit public modes.
umask( 0022 );
$root = sys_get_temp_dir() . '/free-library-protected-root-' . bin2hex( random_bytes( 8 ) );
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Native I/O targets only the private disposable fixture tree.
if ( ! mkdir( $root, 0700, true ) ) {
	throw new RuntimeException( 'Could not create owned fixture root.' );
}
define( 'ABSPATH', $root . '/public/' );
define( 'FREE_LIBRARY_PRIVATE_MEDIA_DIR', $root . '/private' );
$GLOBALS['protected_root_filters'] = array();

/** Neutral error value stub for the standalone fixture. */
class WP_Error {
	/** @var string */
	private $code;
	/** @var string */
	private $message;
	/**
	 * Initialize the neutral error value.
	 *
	 * @param string $code Finite error code.
	 * @param string $message Finite error message.
	 */
	public function __construct( $code = '', $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}
	/** @return string Finite error code. */
	public function get_error_code() {
		return $this->code; }
	/** @return string Finite error message. */
	public function get_error_message() {
		return $this->message; }
}
/**
 * Check the neutral error stub.
 *
 * @param mixed $value Value to inspect.
 * @return bool Measured result.
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error; }
/**
 * Append a slash using the WordPress contract.
 *
 * @param string $value Path to normalize.
 * @return string Measured result.
 */
function trailingslashit( $value ) {
	return rtrim( $value, '/\\' ) . '/'; }
/**
 * Return the source text for the standalone fixture.
 *
 * @param string $text Source text.
 * @param string $domain Text domain.
 * @return string Measured result.
 */
function __( $text, $domain = '' ) {
	unset( $domain );
	return $text; }
/**
 * Normalize the neutral path stub.
 *
 * @param string $value Path to normalize.
 * @return string Measured result.
 */
function wp_normalize_path( $value ) {
	return str_replace( '\\', '/', $value ); }
/**
 * Return a synthetic unslashed value.
 *
 * @param mixed $value Synthetic value.
 * @return mixed Measured result.
 */
function wp_unslash( $value ) {
	return $value; }
/**
 * Apply only filters registered by this fixture.
 *
 * @param string $hook Filter name.
 * @param mixed  $value Fixture value.
 * @return mixed Measured result.
 */
function apply_filters( $hook, $value ) {
	$args = array_slice( func_get_args(), 1 );
	foreach ( $GLOBALS['protected_root_filters'][ $hook ] ?? array() as $callback ) {
		$args[0] = $callback( ...$args );
	}
	return $args[0]; }
/**
 * Create only a synthetic fixture directory with the host default mode.
 *
 * @param string $path Fixture directory.
 * @return bool Measured result.
 */
function wp_mkdir_p( $path ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Native I/O targets only the private disposable fixture tree.
	return is_dir( $path ) || mkdir( $path, 0755, true ); }
/**
 * Sanitize synthetic fixture basenames.
 *
 * @param string $name Input basename.
 * @return string Measured result.
 */
function sanitize_file_name( $name ) {
	return preg_replace( '/[^a-zA-Z0-9._-]/', '-', $name ); }
/**
 * Return the owned synthetic upload root.
 *
 * @return array Measured result.
 */
function wp_upload_dir() {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Native I/O targets only the private disposable fixture tree.
	if ( ! is_dir( ABSPATH . 'uploads' ) ) {
		mkdir( ABSPATH . 'uploads', 0755, true );
	}
	return array(
		'basedir' => ABSPATH . 'uploads',
		'baseurl' => 'https://example.test/uploads',
		'error'   => false,
	); }
/**
 * Allocate a synthetic distinct destination basename.
 *
 * @param string $directory Owned fixture directory.
 * @param string $filename Original basename.
 * @return string Measured result.
 */
function wp_unique_filename( $directory, $filename ) {
	$candidate = $filename;
	$info      = pathinfo( $filename );
	for ( $i = 1; $i <= 64; ++$i ) {
		if ( ! file_exists( trailingslashit( $directory ) . $candidate ) ) {
			break;
		}
		$candidate = $info['filename'] . '-' . $i . ( isset( $info['extension'] ) ? '.' . $info['extension'] : '' );
	}
	return $candidate;
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-local-storage.php';

$failures = array();
/**
 * Report one fixed check label.
 *
 * @param bool   $condition Measured result.
 * @param string $label Fixed output label.
 * @return void
 */
function protected_root_check( $condition, $label ) {
	if ( ! $condition ) {
		$GLOBALS['failures'][] = $label;
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write only fixed fixture status labels to the CLI output stream.
	fwrite( STDOUT, ( $condition ? 'PASS: ' : 'FAIL: ' ) . $label . "\n" );
}
/**
 * Read a path mode without type bits.
 *
 * @param string $path Owned fixture path.
 * @return int Permission bits.
 */
function protected_root_mode( $path ) {
	clearstatcache( true, $path );
	return fileperms( $path ) & 0777;
}
/**
 * Remove only the owned fixture tree.
 *
 * @param string $path Owned fixture path.
 * @return void
 */
function protected_root_remove( $path ) {
	if ( ! file_exists( $path ) && ! is_link( $path ) ) {
		return;
	}
	if ( is_dir( $path ) && ! is_link( $path ) ) {
		foreach ( array_diff( scandir( $path ) ?: array(), array( '.', '..' ) ) as $entry ) {
			protected_root_remove( $path . '/' . $entry );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Native I/O targets only the private disposable fixture tree.
		rmdir( $path );
		return;
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Native I/O targets only the private disposable fixture tree.
	unlink( $path );
}

try {
	$storage = new Free_Library_Local_Storage();
	$source  = $root . '/source.txt';
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Native I/O targets only the private disposable fixture tree.
	file_put_contents( $source, "Synthetic protected payload\n" );
	$input = array(
		'name'     => 'payload.txt',
		'tmp_name' => $source,
		'type'     => 'text/plain',
	);
	// CLI/cron without DOCUMENT_ROOT: the root beside ABSPATH cannot be proved
	// outside the web root, so one operational warning is recorded.
	$log = $root . '/cli-warning.log';
	ini_set( 'error_log', $log );
	$first = $storage->upload_file( $input, 'warned', 'payload.txt', 'private' );
	ini_set( 'error_log', '' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read one finite private log file.
	$warning = is_file( $log ) ? (string) file_get_contents( $log ) : '';
	protected_root_check( ! is_wp_error( $first ) && false !== strpos( $warning, FREE_LIBRARY_PRIVATE_MEDIA_DIR ) && false !== strpos( $warning, 'FREE_LIBRARY_DOCUMENT_ROOT' ), 'unknown document root warns once and names the root and setting' );
	protected_root_check( 0700 === protected_root_mode( FREE_LIBRARY_PRIVATE_MEDIA_DIR ) && 0700 === protected_root_mode( dirname( $storage->get_path( $first ) ) ) && 0600 === protected_root_mode( $storage->get_path( $first ) ), 'protected root, folders and files are owner-only despite a public umask' );

	// An inherited public root is tightened before use.
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Change only the owned fixture root mode.
	chmod( FREE_LIBRARY_PRIVATE_MEDIA_DIR, 0755 );
	$second = $storage->upload_file( $input, 'tightened', 'payload.txt', 'private' );
	protected_root_check( ! is_wp_error( $second ) && 0700 === protected_root_mode( FREE_LIBRARY_PRIVATE_MEDIA_DIR ), 'an inherited 0755 root is tightened to 0700' );

	// Only server-produced FLG1 ciphertext is exempted from the extension allowlist.
	$cipher_source = $root . '/cipher.enc';
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Native I/O targets only the private disposable fixture tree.
	file_put_contents( $cipher_source, 'FLG1' . str_repeat( 'A', 60 ) );
	$cipher_result = $storage->upload_file( array( 'name' => 'cipher.enc', 'tmp_name' => $cipher_source, 'type' => 'application/octet-stream' ), 'encrypted', 'cipher.enc', 'private' );
	protected_root_check( ! is_wp_error( $cipher_result ) && 0600 === protected_root_mode( $storage->get_path( $cipher_result ) ), 'server FLG1 ciphertext is admitted as .enc with owner-only mode' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Native I/O targets only the private disposable fixture tree.
	file_put_contents( $cipher_source, "unidentifiable plaintext\0" );
	$unmarked_result = $storage->upload_file( array( 'name' => 'unmarked.enc', 'tmp_name' => $cipher_source, 'type' => 'application/octet-stream' ), 'encrypted', 'unmarked.enc' );
	protected_root_check( is_wp_error( $unmarked_result ) && 'security_error' === $unmarked_result->get_error_code(), 'an unmarked .enc upload cannot bypass the extension allowlist' );

	// The legacy Apache 2.2 guard is refreshed; custom operator rules stay.
	$guard = ABSPATH . 'uploads/free-library/.htaccess';
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Native I/O targets only the private disposable fixture tree.
	file_put_contents( $guard, "<FilesMatch \"\\.(php|php5|phtml|phar|pl|py|cgi|asp|aspx)$\">\nOrder Deny,Allow\nDeny from all\n</FilesMatch>" );
	$storage->upload_file( $input, 'guard-refresh', 'payload.txt' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read one finite private guard file.
	$guard_content = (string) file_get_contents( $guard );
	protected_root_check( false !== strpos( $guard_content, 'Require all denied' ) && false !== strpos( $guard_content, 'mod_authz_core.c' ), 'the legacy .htaccess guard is refreshed to Apache 2.4 syntax' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Native I/O targets only the private disposable fixture tree.
	file_put_contents( $guard, "# operator rules\n" );
	$storage->upload_file( $input, 'guard-custom', 'payload.txt' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read one finite private guard file.
	protected_root_check( "# operator rules\n" === (string) file_get_contents( $guard ), 'custom .htaccess rules are preserved' );

	// The temp sweep removes only unreferenced files older than a week.
	$temp_dir = ABSPATH . 'uploads/free-library/temp/';
	wp_mkdir_p( $temp_dir );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Native I/O targets only the private disposable fixture tree.
	file_put_contents( $temp_dir . 'old-unreferenced.jpg', 'x' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Native I/O targets only the private disposable fixture tree.
	file_put_contents( $temp_dir . 'old-retained.jpg', 'x' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Native I/O targets only the private disposable fixture tree.
	file_put_contents( $temp_dir . 'fresh.jpg', 'x' );
	touch( $temp_dir . 'fresh.jpg', time() - 6 * 86400 );
	touch( $temp_dir . 'old-unreferenced.jpg', time() - 8 * 86400 );
	touch( $temp_dir . 'old-retained.jpg', time() - 8 * 86400 );
	$storage->clean_temp_dir( array( 'free-library/temp/old-retained.jpg' ) );
	protected_root_check( ! file_exists( $temp_dir . 'old-unreferenced.jpg' ) && file_exists( $temp_dir . 'old-retained.jpg' ) && file_exists( $temp_dir . 'fresh.jpg' ), 'the temp sweep keeps referenced and fresh files' );

	// The daily sweep asks the catalogue what is in use, and deletes nothing without an answer.
	$catalogue = new class() {
		/** @var string */
		public $prefix = 'wp_';
		/** @var string */
		public $last_error = '';
		/** @var string */
		public $broken = '';
		/**
		 * @param string $text Text.
		 * @return string As WordPress escapes it for LIKE.
		 */
		public function esc_like( $text ) {
			return addcslashes( $text, '_%\\' );
		}
		/**
		 * @param string $query Query.
		 * @param mixed  ...$args Column and table, then column and pattern twice.
		 * @return list<string> The column with its table, and the patterns.
		 */
		public function prepare( $query, ...$args ) {
			return array( $args[1] . '.' . $args[0], $args[3], $args[5] );
		}
		/**
		 * @param list<string> $query From prepare().
		 * @return list<string> Texts of the column that match a pattern, as LIKE would.
		 */
		public function get_col( $query ) {
			$column           = array_shift( $query );
			$this->last_error = $column === $this->broken ? 'gone away' : '';
			$texts            = array(
				'wp_free_library_item_versions.source_metadata' => array( '{"staged_preview_path":"free-library\\/temp\\/staged-\\u00fc.jpg","note":"contemporary"}' ),
				'wp_free_library_item_versions.source_value' => array( 'https://example.org/uploads/free-library/temp/by%20address.jpg?v=1#page' ),
				'wp_free_library_items.thumbnail_path' => array( 'free-library/temp/cover.jpg' ),
				'wp_free_library_items.extra_data'     => array( '{"cover":{"source_path":"free-library/temp/derived.jpg"}}' ),
				'wp_free_library_authors.photo_path'   => array( 'protected-local://temp/photo.jpg' ),
			);
			return array_values(
				array_filter(
					$texts[ $column ] ?? array(),
					static function ( $text ) use ( $query ) {
						foreach ( $query as $pattern ) {
							if ( false !== strpos( $text, stripslashes( trim( $pattern, '%' ) ) ) ) {
								return true;
							}
						}
						return false;
					}
				)
			);
		}
	};
	$kept = array( 'staged-ü.jpg', 'by address.jpg', 'cover.jpg', 'derived.jpg', 'photo.jpg' );
	foreach ( array_merge( $kept, array( 'unused.jpg' ) ) as $name ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Native I/O targets only the private disposable fixture tree.
		file_put_contents( $temp_dir . $name, 'x' );
		touch( $temp_dir . $name, time() - 8 * 86400 );
	}
	$catalogue->broken = 'wp_free_library_authors.og_photo_path';
	protected_root_check( ! $storage->sweep_temp_dir( $catalogue ) && file_exists( $temp_dir . 'unused.jpg' ), 'a failed read of the catalogue deletes nothing' );
	$catalogue->broken = '';
	protected_root_check( $storage->sweep_temp_dir( $catalogue ) && ! file_exists( $temp_dir . 'unused.jpg' ) && file_exists( $temp_dir . 'fresh.jpg' ), 'the daily sweep deletes what nobody chose' );
	foreach ( $kept as $name ) {
		protected_root_check( file_exists( $temp_dir . $name ), 'the daily sweep keeps ' . $name );
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Move only the owned fixture folder.
	rename( rtrim( $temp_dir, '/' ), $root . '/elsewhere' );
	symlink( $root . '/elsewhere', rtrim( $temp_dir, '/' ) );
	$storage->clean_temp_dir();
	protected_root_check( file_exists( $root . '/elsewhere/cover.jpg' ), 'the temp sweep deletes nothing behind a link' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove only the owned fixture link.
	unlink( rtrim( $temp_dir, '/' ) );

	// A document root supplied for CLI/cron is enforced.
	$GLOBALS['protected_root_filters']['free_library_document_root'][] = static function () use ( $root ) {
		return $root;
	};
	$refused = $storage->upload_file( $input, 'contained', 'payload.txt', 'private' );
	protected_root_check( is_wp_error( $refused ) && 'free_library_private_root_public' === $refused->get_error_code() && ! file_exists( FREE_LIBRARY_PRIVATE_MEDIA_DIR . '/contained/payload.txt' ), 'a filtered document root containing the protected root refuses the upload' );
	$GLOBALS['protected_root_filters']['free_library_document_root'] = array();

	// The request document root remains authoritative when present.
	$_SERVER['DOCUMENT_ROOT'] = $root;
	$refused                  = $storage->upload_file( $input, 'request-contained', 'payload.txt', 'private' );
	unset( $_SERVER['DOCUMENT_ROOT'] );
	protected_root_check( is_wp_error( $refused ) && 'free_library_private_root_public' === $refused->get_error_code(), 'a request document root containing the protected root refuses the upload' );

	// Readiness names the resolved path and a stable reason.
	$ready = $storage->protected_root_status();
	protected_root_check( is_array( $ready ) && FREE_LIBRARY_PRIVATE_MEDIA_DIR === $ready['path'] && true === $ready['ready'] && 'ready' === $ready['reason'], 'readiness reports the resolved ready root' );
	protected_root_remove( FREE_LIBRARY_PRIVATE_MEDIA_DIR );
	$creatable = $storage->protected_root_status();
	protected_root_check( false === $creatable['ready'] || 'creatable' === $creatable['reason'], 'readiness reports a missing root as creatable' );
	if ( 'creatable' !== $creatable['reason'] ) {
		// A host that cannot create the sibling root reports why instead.
		protected_root_check( 'parent_not_writable' === $creatable['reason'], 'readiness reports an unusable parent by reason' );
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Change only the owned fixture root mode.
	chmod( $root, 0555 );
	$blocked         = $storage->protected_root_status();
	$parent_writable = is_writable( $root );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Restore the owned fixture root mode.
	chmod( $root, 0700 );
	protected_root_check(
		$parent_writable
			? ( true === $blocked['ready'] && 'creatable' === $blocked['reason'] )
			: ( false === $blocked['ready'] && 'parent_not_writable' === $blocked['reason'] ),
		'readiness never claims a root it cannot create'
	);
} finally {
	protected_root_remove( $root );
}

if ( $failures ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write only fixed fixture status labels to the CLI output stream.
	fwrite( STDERR, count( $failures ) . " protected-root check(s) failed.\n" );
	exit( 1 );
}
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write only fixed fixture status labels to the CLI output stream.
fwrite( STDOUT, "PASS: protected media root fixture\n" );

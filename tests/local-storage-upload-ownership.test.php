<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Repository fixture naming and one neutral WordPress error stub.
/**
 * Bounded real-filesystem upload ownership checks with neutral WordPress stubs.
 *
 * Run with --scratch-root=/private/disposable/root. An alternate service source
 * can be supplied with --storage-service=/absolute/file for baseline evidence.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

umask( 0077 );
// Baseline warnings are deliberately not printed; fixture outputs contain only fixed labels.
// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Prevent baseline native warnings from disclosing fixture paths; assertions still detect failed operations.
set_error_handler(
	static function () {
		return true;
	}
);
$options = getopt( '', array( 'scratch-root:', 'storage-service:', 'child-root:', 'child-id:' ) );
$service = $options['storage-service'] ?? __DIR__ . '/../free-library/includes/services/class-free-library-local-storage.php';
$scratch = $options['scratch-root'] ?? sys_get_temp_dir();
$child   = isset( $options['child-root'], $options['child-id'] );
$root    = $child ? $options['child-root'] : $scratch . '/upload-ownership-' . bin2hex( random_bytes( 8 ) );
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Native I/O targets only the private disposable fixture tree.
if ( ! $child && ! mkdir( $root, 0700, true ) ) {
	throw new RuntimeException( 'Could not create owned fixture root.' );
}
define( 'ABSPATH', $root . '/public/' );
define( 'FREE_LIBRARY_PRIVATE_MEDIA_DIR', $root . '/private' );
$GLOBALS['upload_unique_mode']     = 'normal';
$GLOBALS['upload_unique_calls']    = 0;
$GLOBALS['upload_allocation_hook'] = null;

/** Neutral error value stub for the standalone fixture. */
class WP_Error {
	/**
	 * Finite error code.
	 *
	 * @var string
	 */
	private $code;
	/**
	 * Finite error message.
	 *
	 * @var string
	 */
	private $message;
	/**
	 * Initialize the neutral error value.
	 *
	 * @param string $code Finite error code.
	 * @param string $message Finite error message.
	 * @return void Measured result.
	 */
	public function __construct( $code = '', $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}
	/**
	 * Return the finite error code.
	 *
	 * @return string Measured result.
	 */
	public function get_error_code() {
		return $this->code;
	}
	/**
	 * Return the finite error message.
	 *
	 * @return string Measured result.
	 */
	public function get_error_message() {
		return $this->message;
	}
}
/**
 * Check the neutral error stub.
 *
 * @param mixed $value Value to inspect.
 * @return bool Measured result.
 */
function is_wp_error( $value ) { // phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed -- Standalone fixture requires both neutral WordPress functions and its error stub.
	return $value instanceof WP_Error;
}
/**
 * Append a slash using the WordPress contract.
 *
 * @param string $value Path to normalize.
 * @return string Measured result.
 */
function trailingslashit( $value ) {
	return rtrim( $value, '/\\' ) . '/';
}
/**
 * Return the source text for the standalone fixture.
 *
 * @param string $text Source text.
 * @param string $domain Text domain.
 * @return string Measured result.
 */
function __( $text, $domain = '' ) {
	unset( $domain );
	return $text;
}
/**
 * Normalize the neutral path stub.
 *
 * @param string $value Path to normalize.
 * @return string Measured result.
 */
function wp_normalize_path( $value ) {
	return str_replace( '\\', '/', $value );
}
/**
 * Return a synthetic unslashed value.
 *
 * @param mixed $value Synthetic value.
 * @return mixed Measured result.
 */
function wp_unslash( $value ) {
	return $value;
}
/**
 * Keep the configured neutral fixture value.
 *
 * @param string $hook Unused filter name.
 * @param mixed  $value Fixture value.
 * @return mixed Measured result.
 */
function apply_filters( $hook, $value ) {
	return $value;
}
/**
 * Create only a private synthetic fixture directory.
 *
 * @param string $path Fixture directory.
 * @return bool Measured result.
 */
function wp_mkdir_p( $path ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Native I/O targets only the private disposable fixture tree.
	return is_dir( $path ) || mkdir( $path, 0700, true );
}
/**
 * Sanitize synthetic fixture basenames.
 *
 * @param string $name Input basename.
 * @return string Measured result.
 */
function sanitize_file_name( $name ) {
	return preg_replace( '/[^a-zA-Z0-9._-]/', '-', $name );
}
/**
 * Return the owned synthetic upload root.
 *
 * @param mixed $time Unused date.
 * @param bool  $create Whether to initialize uploads.
 * @return array Measured result.
 */
function wp_upload_dir( $time = null, $create = true ) {
	if ( $create ) {
		wp_mkdir_p( ABSPATH . 'uploads' );
	}
	return array(
		'basedir' => ABSPATH . 'uploads',
		'baseurl' => 'https://example.test/uploads',
		'error'   => false,
	);
}
/**
 * Wait for one barrier within a five second deadline.
 *
 * @param string $path Owned barrier path.
 * @throws RuntimeException On bounded fixture failure.
 * @return void Measured result.
 */
function upload_wait_for( $path ) {
	$deadline = microtime( true ) + 5;
	do {
		clearstatcache( true, $path );
		if ( is_file( $path ) ) {
			return;
		}
		usleep( 10000 );
	} while ( microtime( true ) < $deadline );
	throw new RuntimeException( 'Bounded fixture barrier timed out.' );
}
/**
 * Select a bounded synthetic candidate and synchronize the race.
 *
 * @param string $directory Owned fixture directory.
 * @param string $filename Original basename.
 * @return string|array Synthetic basename or malformed filter value.
 */
function wp_unique_filename( $directory, $filename ) {
	++$GLOBALS['upload_unique_calls'];
	if ( is_callable( $GLOBALS['upload_allocation_hook'] ) ) {
		$hook                              = $GLOBALS['upload_allocation_hook'];
		$GLOBALS['upload_allocation_hook'] = null;
		$hook();
	}
	if ( 'stubborn' === $GLOBALS['upload_unique_mode'] ) {
		return $filename;
	}
	if ( 'escaped' === $GLOBALS['upload_unique_mode'] ) {
		return '../outside.txt';
	}
	if ( 'nul' === $GLOBALS['upload_unique_mode'] ) {
		return "bad\0.txt";
	}
	if ( 'non-string' === $GLOBALS['upload_unique_mode'] ) {
		return array( 'malformed' );
	}
	$candidate = $filename;
	$info      = pathinfo( $filename );
	for ( $i = 1; $i <= 64; ++$i ) {
		$path = trailingslashit( $directory ) . $candidate;
		clearstatcache( true, $path );
		if ( ! file_exists( $path ) && ! is_link( $path ) ) {
			break;
		}
		$candidate = $info['filename'] . '-' . $i . ( isset( $info['extension'] ) ? '.' . $info['extension'] : '' );
	}
	if ( isset( $GLOBALS['upload_child_id'] ) && 1 === $GLOBALS['upload_unique_calls'] ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Native I/O targets only the private disposable fixture tree.
		file_put_contents( $GLOBALS['upload_child_root'] . '/' . $GLOBALS['upload_child_id'] . '.ready', 'ready' );
		upload_wait_for( $GLOBALS['upload_child_root'] . '/release' );
	}
	return $candidate;
}
require_once $service;

/**
 * Build one synthetic source description.
 *
 * @param string $source Owned source path.
 * @return array Measured result.
 */
function upload_input( $source ) {
	return array(
		'name'     => 'payload.txt',
		'tmp_name' => $source,
		'type'     => 'text/plain',
	);
}
/**
 * Write owned synthetic bytes privately.
 *
 * @param string $path Owned fixture path.
 * @param string $bytes Synthetic bytes.
 * @throws RuntimeException On bounded fixture failure.
 * @return void Measured result.
 */
function upload_fixture_file( $path, $bytes ) {
	wp_mkdir_p( dirname( $path ) );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Native I/O targets only the private disposable fixture tree.
	if ( strlen( $bytes ) !== file_put_contents( $path, $bytes ) ) {
		throw new RuntimeException( 'Fixture file write failed.' );
	}
}
/**
 * Check source retention and exact stored bytes.
 *
 * @param Free_Library_Local_Storage $storage Storage service.
 * @param mixed                      $reference Upload result.
 * @param string                     $source Owned original path.
 * @return bool Measured result.
 */
function upload_matches( $storage, $reference, $source ) {
	return ! is_wp_error( $reference ) && is_file( $source ) && '' !== $storage->get_path( $reference )
		&& hash_file( 'sha256', $source ) === hash_file( 'sha256', $storage->get_path( $reference ) );
}
/**
 * Check one finite storage error.
 *
 * @param mixed  $result Upload result.
 * @param string $code Expected code.
 * @return bool Measured result.
 */
function upload_error( $result, $code ) {
	return is_wp_error( $result ) && $code === $result->get_error_code();
}
/**
 * Remove only the owned fixture tree with a finite visit budget.
 *
 * @param string $path Owned fixture path.
 * @param int    $budget Remaining visit budget.
 * @throws RuntimeException On bounded fixture failure.
 * @return void Measured result.
 */
function upload_remove_tree( $path, &$budget ) {
	if ( --$budget < 0 ) {
		throw new RuntimeException( 'Fixture cleanup budget exceeded.' );
	}
	if ( is_link( $path ) || ! is_dir( $path ) ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Native I/O targets only the private disposable fixture tree.
		unlink( $path );
		return;
	}
	foreach ( new DirectoryIterator( $path ) as $entry ) {
		if ( ! $entry->isDot() ) {
			upload_remove_tree( $entry->getPathname(), $budget );
		}
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Native I/O targets only the private disposable fixture tree.
	rmdir( $path );
}

if ( $child ) {
	$GLOBALS['upload_child_id']   = $options['child-id'];
	$GLOBALS['upload_child_root'] = $root;
	$storage                      = new Free_Library_Local_Storage();
	$result                       = $storage->upload_file( upload_input( $root . '/source-' . $options['child-id'] . '.txt' ), 'race', 'shared.txt' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Encode one finite private child receipt without loading WordPress.
	file_put_contents( $root . '/' . $options['child-id'] . '.result', json_encode( is_wp_error( $result ) ? array( 'error' => $result->get_error_code() ) : array( 'reference' => $result ), JSON_THROW_ON_ERROR ) );
	exit( is_wp_error( $result ) ? 1 : 0 );
}

$failures = array();
/**
 * Report one fixed check label without source bytes.
 *
 * @param bool   $condition Measured result.
 * @param string $label Fixed output label.
 * @return void Measured result.
 */
function upload_check( $condition, $label ) {
	if ( ! $condition ) {
		$GLOBALS['failures'][] = $label;
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write only fixed fixture status labels to the CLI output stream.
	fwrite( STDOUT, ( $condition ? 'PASS: ' : 'FAIL: ' ) . $label . "\n" );
}
$processes = array();
try {
	wp_mkdir_p( ABSPATH );
	$storage = new Free_Library_Local_Storage();
	$source  = $root . '/source.txt';
	upload_fixture_file( $source, "Synthetic backend payload alpha\n" );
	foreach ( array( 'public', 'private' ) as $visibility ) {
		$result = $storage->upload_file( upload_input( $source ), 'healthy-' . $visibility, 'payload.txt', $visibility );
		upload_check( upload_matches( $storage, $result, $source ) && ( 'private' === $visibility ? 0 === strpos( $result, 'protected-local://' ) : 0 === strpos( $result, 'free-library/' ) ), $visibility . ' healthy copy retains source and exact SHA256' );
	}
	if ( $failures ) {
		throw new RuntimeException( 'Healthy controls failed before ownership cases.' );
	}

	$allowed_extensions = Free_Library_Local_Storage::allowed_extensions();
	upload_check( in_array( 'pdf', $allowed_extensions, true ) && in_array( 'docx', $allowed_extensions, true ) && array( 'mobi', 'azw3', 'djvu' ) === array_values( array_intersect( $allowed_extensions, array( 'djvu', 'mobi', 'azw3' ) ) ) && ! in_array( 'cbz', $allowed_extensions, true ) && ! in_array( 'pptx', $allowed_extensions, true ) && ! in_array( 'odt', $allowed_extensions, true ), 'client allowlist reports accepted extensions without unsupported document types' );
	$unsupported_source = $root . '/sample.cbz';
	upload_fixture_file( $unsupported_source, 'Synthetic unsupported document bytes' );
	$result = $storage->upload_file( upload_input( $unsupported_source ), 'unsupported', 'sample.cbz' );
	upload_check( upload_error( $result, 'security_error' ), 'unsupported local document type is refused with security_error' );
	$kindle = str_pad( 'Book', 60, "\0" ) . 'BOOKMOBI' . str_repeat( "\0", 200 );
	foreach ( array( 'book.mobi' => $kindle, 'book.azw3' => $kindle, 'scan.djvu' => "AT&TFORM\0\0\1\0DJVMDIRM" . str_repeat( "\0", 200 ) ) as $name => $bytes ) {
		upload_fixture_file( $root . '/' . $name, $bytes );
		$result = $storage->upload_file( upload_input( $root . '/' . $name ), 'formats', $name );
		upload_check( upload_matches( $storage, $result, $root . '/' . $name ), $name . ' is taken' );
		upload_fixture_file( $root . '/' . $name, '<html>not a book</html>' );
		upload_check( upload_error( $storage->upload_file( upload_input( $root . '/' . $name ), 'formats', $name ), 'security_error' ), $name . ' is refused when it is something else' );
	}

	$collision = ABSPATH . 'uploads/free-library/collision/payload.txt';
	upload_fixture_file( $collision, 'existing retained bytes' );
	$before = hash_file( 'sha256', $collision );
	$result = $storage->upload_file( upload_input( $source ), 'collision', 'payload.txt' );
	upload_check( upload_matches( $storage, $result, $source ) && 'free-library/collision/payload.txt' !== $result && hash_file( 'sha256', $collision ) === $before, 'preexisting destination survives normal allocator collision' );

	$GLOBALS['upload_unique_mode']  = 'stubborn';
	$GLOBALS['upload_unique_calls'] = 0;
	$result                         = $storage->upload_file( upload_input( $source ), 'collision', 'payload.txt' );
	upload_check( upload_error( $result, 'move_failed' ) && 32 === $GLOBALS['upload_unique_calls'] && hash_file( 'sha256', $collision ) === $before, 'stubborn allocator stops at 32 collisions without overwriting' );

	$outside = $root . '/outside.txt';
	upload_fixture_file( $outside, 'outside bytes retained' );
	$outside_hash = hash_file( 'sha256', $outside );
	$fixture_link = ABSPATH . 'uploads/free-library/links/payload.txt';
	wp_mkdir_p( dirname( $fixture_link ) );
	if ( ! symlink( $outside, $fixture_link ) ) {
		throw new RuntimeException( 'Fixture symlink unavailable.' );
	}
	$result = $storage->upload_file( upload_input( $source ), 'links', 'payload.txt' );
	upload_check( upload_error( $result, 'move_failed' ) && is_link( $fixture_link ) && hash_file( 'sha256', $outside ) === $outside_hash, 'symlink candidate remains intact after bounded collision refusal' );
	upload_fixture_file( $outside, 'outside bytes retained' );
	$GLOBALS['upload_unique_mode'] = 'normal';
	$result                        = $storage->upload_file( upload_input( $source ), 'links', 'payload.txt' );
	upload_check( upload_matches( $storage, $result, $source ) && is_link( $fixture_link ) && hash_file( 'sha256', $outside ) === $outside_hash, 'symlink candidate gets a distinct healthy destination' );

	foreach ( array( 'escaped', 'nul', 'non-string' ) as $fixture_mode ) {
		$GLOBALS['upload_unique_mode'] = $fixture_mode;
		try {
			$result = $storage->upload_file( upload_input( $source ), 'unsafe-' . $fixture_mode, 'payload.txt' );
		} catch ( Throwable $error ) {
			$result = null;
		}
		upload_check( upload_error( $result, 'free_library_invalid_storage_path' ) && hash_file( 'sha256', $outside ) === $outside_hash, $fixture_mode . ' allocator basename rejected' );
	}
	$GLOBALS['upload_unique_mode'] = 'normal';
	wp_mkdir_p( $root . '/outside-dir' );
	upload_fixture_file( $root . '/outside-dir/payload.txt', 'outside directory bytes' );
	$directory_hash = hash_file( 'sha256', $root . '/outside-dir/payload.txt' );
	symlink( $root . '/outside-dir', ABSPATH . 'uploads/free-library/escape' );
	$result = $storage->upload_file( upload_input( $source ), 'escape', 'payload.txt' );
	upload_check( upload_error( $result, 'free_library_invalid_storage_path' ) && hash_file( 'sha256', $root . '/outside-dir/payload.txt' ) === $directory_hash && ! file_exists( $root . '/outside-dir/payload-1.txt' ), 'symlink destination directory escape preserves outside files' );

	$vanishing = $root . '/vanishing.txt';
	upload_fixture_file( $vanishing, "Source disappears after MIME validation\n" );
	$GLOBALS['upload_allocation_hook'] = static function () use ( $vanishing ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Native I/O targets only the private disposable fixture tree.
		unlink( $vanishing );
	};
	$result                            = $storage->upload_file( upload_input( $vanishing ), 'vanishing', 'payload.txt' );
	upload_check( upload_error( $result, 'move_failed' ) && ! file_exists( ABSPATH . 'uploads/free-library/vanishing/payload.txt' ), 'unavailable source after MIME admission leaves no reserved orphan' );

	foreach ( array( 'public', 'private' ) as $visibility ) {
		$receipt = $storage->upload_file_with_ownership( upload_input( $source ), 'owned-' . $visibility, 'payload.txt', $visibility );
		try {
			upload_check( is_array( $receipt ) && is_resource( $receipt['handle'] ) && filesize( $source ) === $receipt['size'] && hash_file( 'sha256', $source ) === $receipt['sha256'] && upload_matches( $storage, $receipt['reference'], $source ), $visibility . ' copy receipt retains its original held stream, size and content digest' );
			$upload_owned_path = $receipt['path'];
			upload_check( true === $storage->delete_owned_upload( $receipt ) && ! file_exists( $upload_owned_path ) && is_resource( $receipt['handle'] ) && is_file( $source ), $visibility . ' exact owned copy deletion preserves the source until explicit handle release' );
		} finally {
			$held = $receipt['handle'];
			$storage->release_upload_ownership( $receipt );
			upload_check( array() === $receipt && ! is_resource( $held ), $visibility . ' ownership release closes and invalidates the receipt' );
		}
	}

	$receipt = $storage->upload_file_with_ownership( upload_input( $source ), 'collision', 'payload.txt' );
	try {
		upload_check( 'free-library/collision/payload.txt' !== $receipt['reference'] && true === $storage->delete_owned_upload( $receipt ) && hash_file( 'sha256', $collision ) === $before, 'owned collision deletion cannot remove the preexisting neighboring copy' );
	} finally {
		$storage->release_upload_ownership( $receipt );
	}

	foreach ( array( 'substituted', 'symlink', 'same-inode-mutation', 'closed' ) as $ownership_mode ) {
		$receipt = $storage->upload_file_with_ownership( upload_input( $source ), 'identity-' . $ownership_mode, 'payload.txt' );
		try {
			$upload_owned_path = $receipt['path'];
			if ( 'substituted' === $ownership_mode || 'symlink' === $ownership_mode ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- Substitute only the exact synthetic destination inside the disposable fixture tree.
				rename( $upload_owned_path, $upload_owned_path . '.displaced' );
				if ( 'symlink' === $ownership_mode ) {
					symlink( $outside, $upload_owned_path );
				} else {
					upload_fixture_file( $upload_owned_path, 'Unrelated replacement bytes retained' );
				}
			} elseif ( 'same-inode-mutation' === $ownership_mode ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fseek -- Mutate only the held synthetic fixture inode without changing its size.
				fseek( $receipt['handle'], 0 );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Mutate only one owned synthetic fixture byte for digest reproof.
				fwrite( $receipt['handle'], 'X' );
				fflush( $receipt['handle'] );
			} else {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close only the owned synthetic receipt to test refusal of expired ownership.
				fclose( $receipt['handle'] );
			}
			$retained_hash = hash_file( 'sha256', $upload_owned_path );
			upload_check( upload_error( $storage->delete_owned_upload( $receipt ), 'free_library_upload_ownership_invalid' ) && file_exists( $upload_owned_path ) && hash_file( 'sha256', $upload_owned_path ) === $retained_hash && hash_file( 'sha256', $outside ) === $outside_hash && is_file( $source ), $ownership_mode . ' refuses deletion and preserves current target, unrelated bytes and source' );
		} finally {
			$held = $receipt['handle'];
			$storage->release_upload_ownership( $receipt );
			upload_check( array() === $receipt && ! is_resource( $held ), $ownership_mode . ' finally releases its original receipt handle' );
		}
	}

	$receipt = $storage->upload_file_with_ownership( upload_input( $source ), 'malformed-receipt', 'payload.txt' );
	try {
		foreach ( array( 'path', 'reference', 'root', 'dev', 'ino', 'size', 'sha256', 'handle', 'empty' ) as $receipt_field ) {
			$malformed = $receipt;
			if ( 'empty' === $receipt_field ) {
				$malformed = array();
			} elseif ( 'handle' === $receipt_field ) {
				$malformed['handle'] = null;
			} elseif ( in_array( $receipt_field, array( 'dev', 'ino', 'size' ), true ) ) {
				++$malformed[ $receipt_field ];
			} else {
				$malformed[ $receipt_field ] .= '-different';
			}
			upload_check( upload_error( $storage->delete_owned_upload( $malformed ), 'free_library_upload_ownership_invalid' ) && upload_matches( $storage, $receipt['reference'], $source ) && is_resource( $receipt['handle'] ), $receipt_field . ' malformed receipt cannot remove the unchanged owned file' );
		}
	} finally {
		$storage->release_upload_ownership( $receipt );
	}

	$receipt = $storage->upload_file_with_ownership( upload_input( $source ), 'missing-receipt-path', 'payload.txt' );
	try {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove only the synthetic fixture destination to test missing-path ownership refusal.
		unlink( $receipt['path'] );
		upload_check( upload_error( $storage->delete_owned_upload( $receipt ), 'free_library_upload_ownership_invalid' ) && is_resource( $receipt['handle'] ) && is_file( $source ), 'missing receipt path retains uncertain ownership and source bytes' );
	} finally {
		$storage->release_upload_ownership( $receipt );
	}

	foreach ( array( 'a', 'b' ) as $child_id ) {
		upload_fixture_file( $root . '/source-' . $child_id . '.txt', 'Independent synthetic payload ' . $child_id . "\n" );
	}
	wp_mkdir_p( ABSPATH . 'uploads/free-library/race' );
	foreach ( array( 'a', 'b' ) as $child_id ) {
		$pipes = array();
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Run two independent local PHP fixture children with finite waits and termination.
		$process = proc_open(
			array( PHP_BINARY, __FILE__, '--child-root=' . $root, '--child-id=' . $child_id, '--storage-service=' . $service ),
			array(
				0 => array( 'pipe', 'r' ),
				1 => array( 'file', $root . '/child-' . $child_id . '.stdout', 'w' ),
				2 => array( 'file', $root . '/child-' . $child_id . '.stderr', 'w' ),
			),
			$pipes
		);
		if ( ! is_resource( $process ) ) {
			throw new RuntimeException( 'Could not start independent fixture child.' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the fixture child stdin pipe.
		fclose( $pipes[0] );
		$processes[ $child_id ] = $process;
	}
	upload_wait_for( $root . '/a.ready' );
	upload_wait_for( $root . '/b.ready' );
	upload_fixture_file( $root . '/release', 'release' );
	$deadline = microtime( true ) + 5;
	foreach ( $processes as $child_id => $process ) {
		do {
			$child_status = proc_get_status( $process );
			if ( ! $child_status['running'] ) {
				break;
			}
			usleep( 10000 );
		} while ( microtime( true ) < $deadline );
		if ( $child_status['running'] ) {
			throw new RuntimeException( 'Independent copy child exceeded bounded deadline.' );
		}
		$exit = $child_status['exitcode'];
		proc_close( $process );
		unset( $processes[ $child_id ] );
		if ( 0 !== $exit ) {
			throw new RuntimeException( 'Independent copy child failed.' );
		}
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read one finite private child receipt.
	$a = json_decode( file_get_contents( $root . '/a.result' ), true, 8, JSON_THROW_ON_ERROR );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read one finite private child receipt.
	$b = json_decode( file_get_contents( $root . '/b.result' ), true, 8, JSON_THROW_ON_ERROR );
	upload_check( isset( $a['reference'], $b['reference'] ) && $a['reference'] !== $b['reference'] && upload_matches( $storage, $a['reference'], $root . '/source-a.txt' ) && upload_matches( $storage, $b['reference'], $root . '/source-b.txt' ), 'two independent processes retain distinct destinations, payload hashes and source originals' );
} catch ( Throwable $error ) {
	$failures[] = 'bounded fixture exception';
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write only fixed fixture status labels to the CLI output stream.
	fwrite( STDERR, "FAIL: bounded fixture exception\n" );
} finally {
	foreach ( $processes as $process ) {
		proc_terminate( $process, 9 );
		proc_close( $process );
	}
	$budget = 256;
	upload_remove_tree( $root, $budget );
}
if ( $failures ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write only fixed fixture status labels to the CLI output stream.
	fwrite( STDERR, count( $failures ) . " ownership check(s) failed.\n" );
	exit( 1 );
}
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Write only fixed fixture status labels to the CLI output stream.
fwrite( STDOUT, "PASS: bounded local upload ownership fixture\n" );

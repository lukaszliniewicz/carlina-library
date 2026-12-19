<?php
/**
 * Real disposable filesystem acceptance for private manifest byte transport.
 *
 * @package Free_Library
 */

declare( strict_types=1 );

// phpcs:disable WordPress.WP.AlternativeFunctions -- This isolated fixture intentionally exercises real local filesystem bytes without WordPress.

/**
 * Match WordPress escaping for bounded fixture diagnostics.
 *
 * @param string $text Diagnostic text.
 * @return string Escaped fixture text.
 */
function esc_html( string $text ): string {
	return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}

/**
 * Assert a finite fixture condition.
 *
 * @param bool   $condition Expected condition.
 * @param string $message Bounded failure description.
 * @return void
 * @throws RuntimeException If the condition fails.
 */
function yt_manifest_assert( bool $condition, string $message ): void {
	$GLOBALS['yt_manifest_checks'] = ( $GLOBALS['yt_manifest_checks'] ?? 0 ) + 1;
	if ( ! $condition ) {
		throw new RuntimeException( esc_html( $message ) );
	}
}

/**
 * Inspect configured uploads without creating directories.
 *
 * @param string|null $time Unused upload time.
 * @param bool        $create_dir Whether to create directories.
 * @return array{basedir:string} Controlled uploads root.
 */
function wp_upload_dir( ?string $time = null, bool $create_dir = true ): array {
	yt_manifest_assert( null === $time && false === $create_dir, 'Uploads inspection is passive.' );
	return array( 'basedir' => $GLOBALS['yt_manifest_uploads'] );
}

/**
 * Write a known disposable private input and prove its bytes/mode.
 *
 * @param string $path Disposable canonical path.
 * @param string $bytes Exact fixture bytes.
 * @return void
 */
function yt_manifest_input( string $path, string $bytes ): void {
	yt_manifest_assert( strlen( $bytes ) === file_put_contents( $path, $bytes ) && chmod( $path, 0600 ), 'Disposable input is written privately.' );
}

/**
 * Capture immutable input facts, excluding normal read access timestamps.
 *
 * @param string $path Disposable input path.
 * @return array<mixed> Byte and native state witness.
 */
function yt_manifest_witness( string $path ): array {
	clearstatcache( true, $path );
	return array( file_get_contents( $path ), array_intersect_key( lstat( $path ), array_flip( array( 'dev', 'ino', 'mode', 'uid', 'size', 'mtime', 'ctime' ) ) ) );
}

/**
 * Remove only the allocated disposable fixture tree, retaining link referents.
 *
 * @param string $path Allocated path.
 * @return void
 */
function yt_manifest_remove( string $path ): void {
	if ( is_link( $path ) || ! is_dir( $path ) ) {
		if ( file_exists( $path ) || is_link( $path ) ) {
			unlink( $path );
		}
		return;
	}
	foreach ( scandir( $path ) as $entry ) {
		if ( '.' !== $entry && '..' !== $entry ) {
			yt_manifest_remove( $path . DIRECTORY_SEPARATOR . $entry );
		}
	}
	rmdir( $path );
}

$yt_root    = sys_get_temp_dir() . '/free-library-youtube-manifest-' . bin2hex( random_bytes( 8 ) );
$yt_private = $yt_root . '/private';
$yt_wp      = $yt_root . '/wordpress';
$yt_uploads = $yt_root . '/uploads';

try {
	foreach ( array( $yt_root, $yt_private, $yt_wp, $yt_uploads ) as $yt_dir ) {
		yt_manifest_assert( mkdir( $yt_dir, 0700 ) && chmod( $yt_dir, 0700 ), 'Disposable directories are private.' );
	}
	define( 'ABSPATH', $yt_wp . '/' );
	$GLOBALS['yt_manifest_uploads'] = $yt_uploads;
	require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-private-maintenance-manifest-file.php';

	foreach ( array( '', str_repeat( 'x', 1048577 ) ) as $yt_rejected_output ) {
		yt_manifest_assert( null === Free_Library_Private_Maintenance_Manifest_File::persist( $yt_private . '/rejected.json', $yt_rejected_output ) && ! file_exists( $yt_private . '/rejected.json' ), 'Empty and oversized public-helper calls cannot create output.' );
	}
	yt_manifest_assert( null === Free_Library_Private_Maintenance_Manifest_File::persist( $yt_wp . '/rejected.json', '{"x":1}' ) && ! file_exists( $yt_wp . '/rejected.json' ), 'Public persist reproves private parent admission.' );

	$yt_path  = $yt_private . '/manifest.json';
	$yt_bytes = "{\"family\":\"legacy_youtube\",\"items\":[{\"item_id\":1}]}\n";
	$yt_hash  = hash( 'sha256', $yt_bytes );
	yt_manifest_assert( Free_Library_Private_Maintenance_Manifest_File::is_private_output_path( $yt_path ), 'New private output is admitted.' );
	yt_manifest_assert( Free_Library_Private_Maintenance_Manifest_File::persist( $yt_path, $yt_bytes ) === $yt_hash, 'Exclusive output persistence returns exact byte hash.' );
	$yt_before = yt_manifest_witness( $yt_path );
	yt_manifest_assert( ! Free_Library_Private_Maintenance_Manifest_File::is_private_output_path( $yt_path ) && null === Free_Library_Private_Maintenance_Manifest_File::persist( $yt_path, 'replacement' ), 'Existing input cannot be overwritten by exclusive persistence.' );

	if ( ! function_exists( 'posix_geteuid' ) ) {
		yt_manifest_assert( null === Free_Library_Private_Maintenance_Manifest_File::read( $yt_path, $yt_hash ) && yt_manifest_witness( $yt_path ) === $yt_before, 'Undemonstrated effective ownership fails closed without mutation.' );
		echo "Manifest read without POSIX ownership proof passed.\n";
	} else {
		$yt_expected = json_decode( $yt_bytes, true, 128, JSON_THROW_ON_ERROR );
		yt_manifest_assert( Free_Library_Private_Maintenance_Manifest_File::read( $yt_path, $yt_hash ) === $yt_expected && yt_manifest_witness( $yt_path ) === $yt_before, 'Exact private held bytes decode and remain unchanged.' );
		$yt_canonical_hash = hash( 'sha256', json_encode( $yt_expected, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR ) );
		yt_manifest_assert( $yt_hash !== $yt_canonical_hash && null === Free_Library_Private_Maintenance_Manifest_File::read( $yt_path, $yt_canonical_hash ), 'A canonical JSON content hash is distinct from the exact file-byte hash.' );
		foreach ( array( str_repeat( '0', 64 ), strtoupper( $yt_hash ), substr( $yt_hash, 1 ), $yt_hash . "\n" ) as $yt_bad_hash ) {
			yt_manifest_assert( null === Free_Library_Private_Maintenance_Manifest_File::read( $yt_path, $yt_bad_hash ) && yt_manifest_witness( $yt_path ) === $yt_before, 'Wrong or malformed digest cannot alter input.' );
		}
		foreach ( array( 0644, 0640, 0400, 0700, 0666 ) as $yt_mode ) {
			yt_manifest_assert( chmod( $yt_path, $yt_mode ), 'Controlled file mode is set.' );
			$yt_mode_before = yt_manifest_witness( $yt_path );
			yt_manifest_assert( null === Free_Library_Private_Maintenance_Manifest_File::read( $yt_path, $yt_hash ) && yt_manifest_witness( $yt_path ) === $yt_mode_before, 'Non-0600 files are rejected without mode repair.' );
		}
		yt_manifest_assert( chmod( $yt_path, 0600 ) && chmod( $yt_private, 0750 ), 'Controlled unsafe parent mode is set.' );
		yt_manifest_assert( null === Free_Library_Private_Maintenance_Manifest_File::read( $yt_path, $yt_hash ), 'A parent with group access is refused.' );
		yt_manifest_assert( chmod( $yt_private, 0700 ), 'Private parent mode is restored by the fixture.' );
		foreach ( array( $yt_wp, $yt_uploads ) as $yt_public ) {
			$yt_public_path = $yt_public . '/manifest.json';
			yt_manifest_input( $yt_public_path, $yt_bytes );
			$yt_public_before = yt_manifest_witness( $yt_public_path );
			yt_manifest_assert( null === Free_Library_Private_Maintenance_Manifest_File::read( $yt_public_path, $yt_hash ) && ! Free_Library_Private_Maintenance_Manifest_File::is_private_output_path( $yt_public . '/new.json' ) && yt_manifest_witness( $yt_public_path ) === $yt_public_before, 'WordPress and uploads roots never become private ingress or output.' );
		}
		$yt_plugin_path = dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-private-maintenance-manifest-file.php';
		yt_manifest_assert( null === Free_Library_Private_Maintenance_Manifest_File::read( $yt_plugin_path, hash_file( 'sha256', $yt_plugin_path ) ) && ! Free_Library_Private_Maintenance_Manifest_File::is_private_output_path( dirname( __DIR__ ) . '/free-library/new.json' ), 'Relocated helper still excludes the complete plugin root.' );

		yt_manifest_assert( symlink( $yt_private, $yt_root . '/parent-link' ) && symlink( $yt_path, $yt_private . '/file-link' ) && symlink( $yt_private . '/missing', $yt_private . '/broken-link' ), 'Controlled filesystem aliases are allocated.' );
		foreach ( array( 'relative.json', $yt_private . '//manifest.json', $yt_private . '/./manifest.json', $yt_private . '/../private/manifest.json', $yt_root . '/parent-link/manifest.json', $yt_private . '/file-link', $yt_private . '/broken-link', $yt_private . '/missing', $yt_private, $yt_path . "\0", $yt_path . "\r", $yt_path . "\n", '/' . str_repeat( 'x', 4096 ) ) as $yt_bad_path ) {
			yt_manifest_assert( null === Free_Library_Private_Maintenance_Manifest_File::read( $yt_bad_path, $yt_hash ), 'Unsafe, absent, nonregular or aliased paths fail finitely.' );
		}
		if ( function_exists( 'posix_mkfifo' ) ) {
			yt_manifest_assert( posix_mkfifo( $yt_private . '/fifo', 0600 ) && null === Free_Library_Private_Maintenance_Manifest_File::read( $yt_private . '/fifo', $yt_hash ), 'FIFO is refused before a blocking open.' );
		}
		$yt_invalid_bytes = array( '', str_repeat( 'x', 1048577 ), '{', "{\"x\":\"\xff\"}", '[]', '{}', '[1]', 'null', 'true', '1', '"scalar"', '{"x":' . str_repeat( '[', 128 ) . '0' . str_repeat( ']', 128 ) . '}' );
		foreach ( $yt_invalid_bytes as $yt_index => $yt_invalid ) {
			$yt_invalid_path = $yt_private . '/invalid-' . $yt_index . '.json';
			yt_manifest_input( $yt_invalid_path, $yt_invalid );
			$yt_invalid_before = yt_manifest_witness( $yt_invalid_path );
			yt_manifest_assert( null === Free_Library_Private_Maintenance_Manifest_File::read( $yt_invalid_path, hash( 'sha256', $yt_invalid ) ) && yt_manifest_witness( $yt_invalid_path ) === $yt_invalid_before, 'Invalid bounded JSON and root shapes leave exact input facts intact.' );
		}
		$GLOBALS['yt_manifest_uploads'] = $yt_wp . '/absent-parent/uploads';
		yt_manifest_assert( Free_Library_Private_Maintenance_Manifest_File::read( $yt_path, $yt_hash ) === $yt_expected && ! file_exists( $GLOBALS['yt_manifest_uploads'] ), 'Safe absent uploads inspection neither blocks ingress nor creates directories.' );
		echo "Private manifest filesystem regression passed.\n";
	}
} finally {
	if ( is_dir( $yt_root ) ) {
		yt_manifest_remove( $yt_root );
	}
}

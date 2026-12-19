<?php
/**
 * Bounded private content witness outside WordPress boot and product hooks.
 *
 * @package FreeLibraryTests
 */

$phase = $argv[1] ?? '';
if ( ! in_array( $phase, array( 'before', 'after' ), true ) ) {
	exit( 1 );
}
$roots   = array(
	'public_content'  => '/var/www/html/wp-content',
	'protected_media' => '/var/www/free-library-private',
);
$witness = '/var/www/html/fl-control-evidence/files-before.json';
$files   = array();
$bytes   = 0;
foreach ( $roots as $scope => $root ) {
	if ( is_link( $root ) ) {
		throw new RuntimeException( 'publication_content_root_symlink' );
	}
	if ( ! file_exists( $root ) && 'protected_media' === $scope ) {
		$files[ $scope ] = array( 'kind' => 'absent' );
		continue;
	}
	if ( ! is_dir( $root ) ) {
		throw new RuntimeException( 'publication_content_root_invalid' );
	}
	$files[ $scope ] = array(
		'kind' => 'directory',
		'mode' => fileperms( $root ) & 0777,
	);
	$paths           = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
	foreach ( $paths as $content_entry ) {
		if ( $content_entry->isLink() ) {
			throw new RuntimeException( 'publication_content_symlink_not_admitted' );
		}
		$name              = substr( $content_entry->getPathname(), strlen( $root ) + 1 );
		$entry_permissions = $content_entry->getPerms() & 0777;
		if ( $content_entry->isDir() ) {
			$files[ $scope . '/' . $name ] = array(
				'kind' => 'directory',
				'mode' => $entry_permissions,
			);
		} elseif ( $content_entry->isFile() ) {
			$bytes += $content_entry->getSize();
			if ( $bytes > 536870912 ) {
				throw new RuntimeException( 'publication_content_byte_limit' );
			}
			$files[ $scope . '/' . $name ] = array(
				'kind'   => 'file',
				'mode'   => $entry_permissions,
				'bytes'  => $content_entry->getSize(),
				'sha256' => hash_file( 'sha256', $content_entry->getPathname() ),
			);
		} else {
			throw new RuntimeException( 'publication_content_type_not_admitted' );
		}
		if ( count( $files ) > 30000 ) {
			throw new RuntimeException( 'publication_content_entry_limit' );
		}
	}
}
ksort( $files );
// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Standalone witness deliberately never boots WordPress.
$payload = json_encode( $files, JSON_THROW_ON_ERROR );
if ( 'before' === $phase ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Exact container-owned private witness, outside product content.
	if ( is_file( $witness ) || false === file_put_contents( $witness, $payload, LOCK_EX ) ) {
		throw new RuntimeException( 'publication_content_witness_write_failed' );
	}
} else {
	if ( ! is_file( $witness ) || filesize( $witness ) > 16777216 ) {
		throw new RuntimeException( 'publication_content_witness_invalid' );
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Exact bounded witness; raw relative names never leave the disposable volume.
	$preimage = file_get_contents( $witness );
	if ( $preimage !== $payload ) {
		$before = json_decode( $preimage, true, 512, JSON_THROW_ON_ERROR );
		$delta  = array();
		foreach ( array_unique( array_merge( array_keys( $before ), array_keys( $files ) ) ) as $name ) {
			if ( ( $before[ $name ] ?? null ) === ( $files[ $name ] ?? null ) ) {
				continue;
			}
			$delta[] = array(
				'path_sha256' => hash( 'sha256', $name ),
				'before'      => $before[ $name ] ?? null,
				'after'       => $files[ $name ] ?? null,
			);
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Standalone synthetic diagnostic contains only hashes, kinds, modes and counts.
		$diagnostic = json_encode( $delta, JSON_THROW_ON_ERROR );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Exact private container journal, no raw names or content.
		if ( false === file_put_contents( '/var/www/html/fl-control-evidence/content-delta.json', $diagnostic, LOCK_EX ) ) {
			throw new RuntimeException( 'publication_content_diagnostic_failed' );
		}
		throw new RuntimeException( 'publication_content_changed' );
	}
}
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Fixed CLI JSON fields: admitted enum, integer counts and SHA-256, no HTML or user data.
printf( "{\"content_phase\":\"%s\",\"entries\":%d,\"bytes\":%d,\"sha256\":\"%s\"}\n", $phase, count( $files ), $bytes, hash( 'sha256', $payload ) );

<?php
/**
 * Native missing-cover and reader filesystem-helper read-only acceptance.
 *
 * Synthetic bytes prove path resolution only, not reader HTTP authorization.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Complete native censuses and exact guarded synthetic-row cleanup.
// phpcs:disable WordPress.WP.AlternativeFunctions -- Native bounded filesystem observations and exclusive private fixture ownership.
// phpcs:disable WordPress.PHP.YodaConditions.NotYoda -- Exact captured native and filesystem preimages are compared to current state.
// phpcs:disable WordPress.PHP.NoSilencedErrors.Discouraged -- Filesystem failures map to finite labels without leaking private paths in native warnings.

require_once __DIR__ . '/editorial-native-state.php';

/**
 * Census only the exclusive fixture root, rejecting links and exotic objects.
 *
 * @param string $directory Exact owned private root.
 * @return array Relative names, types, modes, sizes and hashes only.
 */
function editorial_rehearsal_media_storage_files( string $directory ): array {
	clearstatcache();
	$pending = array( '.' );
	$result  = array();
	while ( array() !== $pending ) {
		$name = array_pop( $pending );
		$path = '.' === $name ? $directory : $directory . '/' . $name;
		$stat = @lstat( $path );
		editorial_rehearsal_assert( is_array( $stat ) && ! is_link( $path ), 'media_storage:filesystem_object_invalid' );
		$type = $stat['mode'] & 0170000;
		editorial_rehearsal_assert( 0040000 === $type || 0100000 === $type, 'media_storage:filesystem_type_invalid' );
		$hash = null;
		if ( 0100000 === $type ) {
			editorial_rehearsal_assert( $stat['size'] >= 0 && $stat['size'] <= 4096 && is_readable( $path ), 'media_storage:filesystem_bytes_unbounded' );
			$hash = @hash_file( 'sha256', $path );
			editorial_rehearsal_assert( is_string( $hash ) && 1 === preg_match( '/\A[a-f0-9]{64}\z/D', $hash ), 'media_storage:filesystem_hash_failed' );
		}
		$result[ $name ] = array(
			'type' => 0040000 === $type ? 'directory' : 'file',
			'mode' => $stat['mode'] & 07777,
			'size' => (int) $stat['size'],
			'hash' => $hash,
		);
		editorial_rehearsal_assert( count( $result ) + count( $pending ) <= 32, 'media_storage:filesystem_census_unbounded' );
		if ( 0040000 === $type ) {
			foreach ( new DirectoryIterator( $path ) as $child ) {
				if ( $child->isDot() ) {
					continue;
				}
				$pending[] = ( '.' === $name ? '' : $name . '/' ) . $child->getFilename();
				editorial_rehearsal_assert( count( $result ) + count( $pending ) <= 32, 'media_storage:filesystem_census_unbounded' );
			}
		}
	}
	ksort( $result, SORT_STRING );
	return $result;
}

/**
 * Remove only exact verified synthetic files and ordinary owned directories.
 *
 * @param string $directory Exclusive private parent.
 * @param array  $files Expected relative file identities and byte hashes.
 * @param array  $directories Fixed allowed relative directory identities.
 * @return void
 */
function editorial_rehearsal_media_storage_cleanup( string $directory, array $files, array $directories ): void {
	$census = editorial_rehearsal_media_storage_files( $directory );
	foreach ( $census as $name => $entry ) {
		if ( 'directory' === $entry['type'] ) {
			editorial_rehearsal_assert( in_array( $name, $directories, true ), 'media_storage:cleanup_directory_unowned' );
		} else {
			editorial_rehearsal_assert( isset( $files[ $name ] ) && $files[ $name ]['hash'] === $entry['hash'] && $files[ $name ]['size'] === $entry['size'], 'media_storage:cleanup_file_unowned' );
		}
	}
	foreach ( $census as $name => $entry ) {
		if ( 'file' !== $entry['type'] ) {
			continue;
		}
		$path = $directory . '/' . $name;
		clearstatcache( true, $path );
		$stat = @lstat( $path );
		editorial_rehearsal_assert( is_array( $stat ) && ! is_link( $path ) && 0100000 === ( $stat['mode'] & 0170000 ) && $entry['mode'] === ( $stat['mode'] & 07777 ) && $entry['size'] === (int) $stat['size'] && $entry['hash'] === @hash_file( 'sha256', $path ), 'media_storage:cleanup_file_drift' );
		editorial_rehearsal_assert( @unlink( $path ), 'media_storage:cleanup_file_failed' );
	}
	$names = array_keys( array_filter( $census, static fn( array $entry ): bool => 'directory' === $entry['type'] ) );
	usort(
		$names,
		static function ( string $first, string $second ): int {
			$depth = substr_count( $second, '/' ) <=> substr_count( $first, '/' );
			return 0 !== $depth ? $depth : strlen( $second ) <=> strlen( $first );
		}
	);
	foreach ( $names as $name ) {
		$path = '.' === $name ? $directory : $directory . '/' . $name;
		clearstatcache( true, $path );
		$stat = @lstat( $path );
		editorial_rehearsal_assert( is_array( $stat ) && ! is_link( $path ) && 0040000 === ( $stat['mode'] & 0170000 ) && $census[ $name ]['mode'] === ( $stat['mode'] & 07777 ), 'media_storage:cleanup_directory_drift' );
		editorial_rehearsal_assert( @rmdir( $path ), 'media_storage:cleanup_directory_failed' );
	}
	clearstatcache();
	editorial_rehearsal_assert( ! file_exists( $directory ) && ! is_link( $directory ), 'media_storage:cleanup_parent_retained' );
}

/**
 * Exercise eight real read paths and the retained default writer constructor.
 *
 * Reader reflection proves the filesystem helper only. Missing native cover
 * callbacks return before the controller's successful HTTP streaming/exit path.
 * A false constructor does not promise read-only storage mutation methods.
 *
 * @param array $users Existing disposable WordPress principals.
 * @return array Finite counts and acceptance flags only.
 * @throws Editorial_Command_Rehearsal_Failure When the fixed protocol fails.
 */
function editorial_rehearsal_read_only_media_storage( array $users ): array {
	$database      = $GLOBALS['wpdb'];
	$previous_user = get_current_user_id();
	editorial_rehearsal_assert( $database instanceof wpdb && isset( $users['admin'] ) && user_can( $users['admin'], 'manage_options' ) && false === Free_Library_Transaction_State::is_active( $database ) && ! class_exists( 'IARF_LMS_Loader', false ), 'media_storage:entry_not_ready' );
	$entry     = editorial_rehearsal_canonical_delivery_census( $database );
	$items     = editorial_rehearsal_table( 'items' );
	$temp      = realpath( sys_get_temp_dir() );
	$wordpress = realpath( ABSPATH );
	editorial_rehearsal_assert( is_string( $temp ) && is_string( $wordpress ) && 0 !== strpos( trailingslashit( wp_normalize_path( $temp ) ), trailingslashit( wp_normalize_path( $wordpress ) ) ), 'media_storage:private_parent_unavailable' );
	$directory      = wp_normalize_path( $temp ) . '/free-library-read-only-media-' . bin2hex( random_bytes( 12 ) );
	$uploads        = $directory . '/uploads';
	$protected      = $directory . '/protected';
	$subdir         = '/' . gmdate( 'Y/m' );
	$synthetic      = "Synthetic media fixture\n";
	$expected_files = array();
	$expected_dirs  = array( '.', 'uploads', 'protected', 'uploads/free-library', 'uploads/' . substr( $subdir, 1, 4 ), 'uploads' . $subdir );
	foreach ( array(
		'uploads/reader-existing.bin'    => $synthetic,
		'protected/reader-existing.bin'  => $synthetic,
		'uploads/free-library/index.php' => '<?php // Silence is golden',
		// The Apache 2.4 guard with its 2.2 fallback (11337edc).
		'uploads/free-library/.htaccess' => "<FilesMatch \"\\.(php|php5|phtml|phar|pl|py|cgi|asp|aspx)$\">\n<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\nOrder Deny,Allow\nDeny from all\n</IfModule>\n</FilesMatch>",
	) as $name => $bytes ) {
		$expected_files[ $name ] = array(
			'hash' => hash( 'sha256', $bytes ),
			'size' => strlen( $bytes ),
		);
	}
	$owned_item      = null;
	$directory_owned = false;
	$http_attempts   = 0;
	$read_writes     = 0;
	$read_cases      = 0;
	$armed           = false;
	$writer_control  = false;
	$failure         = null;
	$cleanup_failure = false;
	$block_http      = static function () use ( &$http_attempts ) {
		++$http_attempts;
		return new WP_Error( 'media_storage_http_blocked', 'Fixture HTTP is blocked.' );
	};
	$observe         = static function ( $query ) use ( &$armed, &$read_writes ) {
		if ( $armed && ( 1 !== preg_match( '/\A\s*SELECT\b/i', (string) $query ) || preg_match( '/:=|\b(?:INTO|FOR\s+(?:UPDATE|SHARE)|LOCK\s+IN\s+SHARE\s+MODE|GET_LOCK|RELEASE_LOCK|RELEASE_ALL_LOCKS)\b/i', (string) $query ) ) ) {
			++$read_writes;
			editorial_rehearsal_assert( false, 'media_storage:read_query_refused' );
		}
		return $query;
	};
	$upload_filter   = static function () use ( $uploads, $subdir ): array {
		$baseurl = 'https://read-only-media.invalid/uploads';
		return array(
			'basedir' => $uploads,
			'path'    => $uploads . $subdir,
			'baseurl' => $baseurl,
			'url'     => $baseurl . $subdir,
			'subdir'  => $subdir,
			'error'   => false,
		);
	};
	$private_filter  = static fn(): string => $protected;
	$read            = static function ( callable $operation ) use ( $database, $directory, &$armed, &$read_cases, &$read_writes, &$http_attempts ): mixed {
		$armed = true;
		try {
			$before_db    = editorial_rehearsal_canonical_delivery_census( $database );
			$before_files = editorial_rehearsal_media_storage_files( $directory );
			$result       = $operation();
			editorial_rehearsal_assert( $before_db === editorial_rehearsal_canonical_delivery_census( $database ), 'media_storage:read_database_changed' );
			editorial_rehearsal_assert( $before_files === editorial_rehearsal_media_storage_files( $directory ), 'media_storage:read_files_changed' );
			editorial_rehearsal_assert( 0 === $read_writes && 0 === $http_attempts, 'media_storage:read_effect_attempted' );
			// The fixture's own idle probe uses SAVEPOINT; keep it outside read observation.
			$armed = false;
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $database ), 'media_storage:read_transaction_changed' );
			++$read_cases;
			return $result;
		} finally {
			$armed = false;
		}
	};
	add_filter( 'pre_http_request', $block_http, PHP_INT_MAX );
	add_filter( 'query', $observe, PHP_INT_MAX );
	add_filter( 'upload_dir', $upload_filter, PHP_INT_MAX );
	add_filter( 'free_library_private_media_root', $private_filter, PHP_INT_MAX );
	try {
		editorial_rehearsal_assert( ! file_exists( $directory ) && ! is_link( $directory ) && @mkdir( $directory, 0700 ), 'media_storage:private_parent_create_failed' );
		$directory_owned = true;
		$parent_stat     = @lstat( $directory );
		editorial_rehearsal_assert( is_array( $parent_stat ) && 0700 === ( $parent_stat['mode'] & 07777 ) && ! file_exists( $uploads ) && ! file_exists( $protected ), 'media_storage:initial_roots_not_absent' );
		wp_set_current_user( $users['admin'] );
		$item_id    = editorial_rehearsal_item( 'read-only-media-' . bin2hex( random_bytes( 6 ) ), $users['admin'], 'publish', 'public' );
		$owned_item = editorial_rehearsal_row( $items, $item_id );
		editorial_rehearsal_assert( 0 === (int) $owned_item['lms_mode'] && 'standalone' === Free_Library_LMS_Projection_Classifier::classify( (object) $owned_item )['kind'] && editorial_rehearsal_import_type_delta( $entry, array(), array( $items => array( $owned_item ) ) ) === editorial_rehearsal_canonical_delivery_census( $database ), 'media_storage:seed_not_standalone' );
		$media = new Free_Library_REST_Media_Controller();
		foreach ( array( 'free-library/missing-cover.jpg', 'protected-local://missing-cover.jpg' ) as $reference ) {
			$expected                   = $owned_item;
			$expected['thumbnail_path'] = $reference;
			editorial_rehearsal_assert( 1 === $database->update( $items, array( 'thumbnail_path' => $reference ), $owned_item ) && '' === $database->last_error, 'media_storage:cover_seed_failed' );
			$owned_item = $expected;
			editorial_rehearsal_assert( $owned_item === editorial_rehearsal_row( $items, $item_id ), 'media_storage:cover_seed_postimage_changed' );
			$request = new WP_REST_Request( 'GET', '/free-library/v1/media/items/' . $item_id . '/cover/thumbnail' );
			$request->set_param( 'id', $item_id );
			$request->set_param( 'profile', 'thumbnail' );
			$result = $read( static fn() => $media->serve_item_cover( $request ) );
			editorial_rehearsal_assert(
				array(
					'error_code' => 'cover_not_found',
					'status'     => 404,
				) === editorial_rehearsal_error( $result ) && ! file_exists( $uploads ) && ! file_exists( $protected ),
				'media_storage:missing_cover_changed'
			);
		}
		$reader = new Free_Library_REST_Reader_Controller();
		$method = new ReflectionMethod( $reader, 'get_local_file_path' );
		foreach ( array(
			array( 'reader-missing.bin', 'file_not_found', 404 ),
			array( 'protected-local://reader-missing.bin', 'file_not_found', 404 ),
			array( '../reader-missing.bin', 'invalid_file_path', 400 ),
			array( 'protected-local://../reader-missing.bin', 'file_not_found', 404 ),
		) as $case ) {
			$result = $read( static fn() => $method->invoke( $reader, $case[0] ) );
			editorial_rehearsal_assert(
				array(
					'error_code' => $case[1],
					'status'     => $case[2],
				) === editorial_rehearsal_error( $result ) && ! file_exists( $uploads ) && ! file_exists( $protected ),
				'media_storage:reader_refusal_changed'
			);
		}
		foreach ( array( $uploads, $protected ) as $root ) {
			editorial_rehearsal_assert( @mkdir( $root, 0700 ), 'media_storage:synthetic_root_create_failed' );
			$path = $root . '/reader-existing.bin';
			editorial_rehearsal_assert( strlen( $synthetic ) === @file_put_contents( $path, $synthetic ) && @chmod( $path, 0600 ), 'media_storage:synthetic_bytes_create_failed' );
		}
		foreach ( array(
			array( 'reader-existing.bin', $uploads . '/reader-existing.bin' ),
			array( 'protected-local://reader-existing.bin', $protected . '/reader-existing.bin' ),
		) as $case ) {
			$canonical = realpath( $case[1] );
			$hash      = @hash_file( 'sha256', $case[1] );
			$result    = $read( static fn() => $method->invoke( $reader, $case[0] ) );
			editorial_rehearsal_assert( is_string( $canonical ) && $canonical === $result && is_readable( $result ) && hash( 'sha256', $synthetic ) === $hash && $hash === @hash_file( 'sha256', $result ), 'media_storage:reader_existing_bytes_changed' );
		}
		editorial_rehearsal_assert( ! file_exists( $uploads . '/free-library' ) && ! file_exists( $uploads . $subdir ), 'media_storage:writer_control_preimage_changed' );
		$before_writer = editorial_rehearsal_canonical_delivery_census( $database );
		new Free_Library_Local_Storage();
		$files = editorial_rehearsal_media_storage_files( $directory );
		foreach ( array( 'uploads/free-library/index.php', 'uploads/free-library/.htaccess' ) as $name ) {
			editorial_rehearsal_assert( isset( $files[ $name ] ) && 'file' === $files[ $name ]['type'] && $expected_files[ $name ]['hash'] === $files[ $name ]['hash'] && $expected_files[ $name ]['size'] === $files[ $name ]['size'], 'media_storage:writer_security_files_missing' );
		}
		editorial_rehearsal_assert( isset( $files['uploads/free-library'], $files[ 'uploads' . $subdir ] ) && 'directory' === $files['uploads/free-library']['type'] && 'directory' === $files[ 'uploads' . $subdir ]['type'] && $before_writer === editorial_rehearsal_canonical_delivery_census( $database ) && 8 === $read_cases && 0 === $read_writes && 0 === $http_attempts, 'media_storage:writer_control_failed' );
		$writer_control = true;
	} catch ( Throwable $error ) {
		$failure = $error;
	} finally {
		$armed = false;
		try {
			editorial_rehearsal_assert( $GLOBALS['wpdb'] === $database && false === Free_Library_Transaction_State::is_active( $database ), 'media_storage:cleanup_connection_changed' );
			if ( null !== $owned_item ) {
				editorial_rehearsal_assert( $owned_item === editorial_rehearsal_row( $items, (int) $owned_item['id'] ) && 1 === $database->delete( $items, $owned_item ) && '' === $database->last_error, 'media_storage:cleanup_item_drift' );
			}
			if ( $directory_owned ) {
				editorial_rehearsal_media_storage_cleanup( $directory, $expected_files, $expected_dirs );
			}
		} catch ( Throwable $error ) {
			$cleanup_failure = true;
			$failure         = $failure ?? $error;
		} finally {
			remove_filter( 'query', $observe, PHP_INT_MAX );
			remove_filter( 'pre_http_request', $block_http, PHP_INT_MAX );
			remove_filter( 'upload_dir', $upload_filter, PHP_INT_MAX );
			remove_filter( 'free_library_private_media_root', $private_filter, PHP_INT_MAX );
			wp_set_current_user( $previous_user );
			try {
				editorial_rehearsal_assert( $previous_user === get_current_user_id() && $GLOBALS['wpdb'] === $database && false === has_filter( 'query', $observe ) && false === has_filter( 'pre_http_request', $block_http ) && false === has_filter( 'upload_dir', $upload_filter ) && false === has_filter( 'free_library_private_media_root', $private_filter ) && $entry === editorial_rehearsal_canonical_delivery_census( $database ) && 0 === $http_attempts, 'media_storage:entry_not_restored' );
			} catch ( Throwable $error ) {
				$cleanup_failure = true;
				$failure         = $failure ?? $error;
			}
		}
	}
	if ( null !== $failure ) {
		$label = 'media_storage:protocol_failed';
		if ( $failure instanceof Editorial_Command_Rehearsal_Failure && 1 === preg_match( '/\Amedia_storage:[a-z_]+\z/D', $failure->getMessage() ) ) {
			$label = $failure->getMessage();
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Validated finite label excludes IDs, paths, content and native diagnostics.
		throw new Editorial_Command_Rehearsal_Failure( $label . ( $cleanup_failure ? '_cleanup_failed' : '' ) );
	}
	return array(
		'read_cases'                    => $read_cases,
		'writer_control'                => $writer_control,
		'read_writes'                   => $read_writes,
		'http_attempts'                 => $http_attempts,
		'restoration'                   => true,
		'reader_filesystem_helper_only' => true,
	);
}

<?php
/**
 * Private filesystem transport for bounded maintenance manifests.
 *
 * @package Free_Library
 */

// phpcs:disable WordPress.PHP.NoSilencedErrors,WordPress.WP.AlternativeFunctions -- Exact native inode/mode/stream proofs cannot use WP_Filesystem; failures return finite values without native diagnostics.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Retain private manifest bytes without granting business or policy authority. */
final class Free_Library_Private_Maintenance_Manifest_File {
	/**
	 * Read exact held bytes from an existing private manifest without mutation.
	 *
	 * @param string $path Canonical absolute input path.
	 * @param string $expected_sha256 Expected lowercase SHA256 of file bytes.
	 * @return array<mixed>|null Decoded associative root, or finite failure.
	 */
	public static function read( string $path, string $expected_sha256 ): ?array {
		$handle = null;
		try {
			if ( 1 !== preg_match( '/\A[a-f0-9]{64}\z/D', $expected_sha256 ) || ! function_exists( 'posix_geteuid' ) || ! self::has_private_parent( $path ) ) {
				return null;
			}
			$effective_uid = @posix_geteuid();
			if ( $effective_uid < 0 ) {
				return null;
			}
			clearstatcache( true, $path );
			$before = @lstat( $path );
			if ( ! self::is_private_input_stat( $before, $effective_uid ) ) {
				return null;
			}
			$handle = @fopen( $path, 'rb' );
			if ( ! is_resource( $handle ) || ! self::same_input_stat( $before, @fstat( $handle ) ) ) {
				return null;
			}
			$bytes = @stream_get_contents( $handle, 1048577 );
			$after = @fstat( $handle );
			clearstatcache( true, $path );
			$path_after = @lstat( $path );
			if ( ! is_string( $bytes ) || strlen( $bytes ) !== $before['size'] || ! self::same_input_stat( $before, $after ) || ! self::same_input_stat( $before, $path_after ) || ! hash_equals( $expected_sha256, hash( 'sha256', $bytes ) ) ) {
				return null;
			}
			$closed = @fclose( $handle );
			$handle = null;
			if ( ! $closed ) {
				return null;
			}
			$decoded = json_decode( $bytes, true, 128, JSON_THROW_ON_ERROR );
			return is_array( $decoded ) && array() !== $decoded && ! array_is_list( $decoded ) ? $decoded : null;
		} catch ( Throwable $throwable ) {
			return null;
		} finally {
			if ( is_resource( $handle ) ) {
				try {
					@fclose( $handle );
				} catch ( Throwable $throwable ) {
					return null;
				}
			}
		}
	}

	/**
	 * Admit only a bounded private regular file owned by the effective UID.
	 *
	 * @param mixed $stat Native lstat result.
	 * @param int   $effective_uid Demonstrated effective principal.
	 * @return bool Whether every required native field is well formed.
	 */
	private static function is_private_input_stat( mixed $stat, int $effective_uid ): bool {
		if ( ! is_array( $stat ) ) {
			return false;
		}
		foreach ( array( 'dev', 'ino', 'uid', 'mode', 'size' ) as $field ) {
			if ( ! isset( $stat[ $field ] ) || ! is_int( $stat[ $field ] ) || $stat[ $field ] < 0 ) {
				return false;
			}
		}
		return 0100000 === ( $stat['mode'] & 0170000 ) && 0600 === ( $stat['mode'] & 07777 ) && $effective_uid === $stat['uid'] && $stat['ino'] > 0 && $stat['size'] > 0 && $stat['size'] <= 1048576;
	}

	/**
	 * Compare the complete held-file identity and bounded-state fields.
	 *
	 * @param array<mixed> $left Proven input stat.
	 * @param mixed        $right Native current stat.
	 * @return bool Whether the same held input state is still observed.
	 */
	private static function same_input_stat( array $left, mixed $right ): bool {
		if ( ! is_array( $right ) ) {
			return false;
		}
		foreach ( array( 'dev', 'ino', 'uid', 'mode', 'size' ) as $field ) {
			if ( ! isset( $right[ $field ] ) || $left[ $field ] !== $right[ $field ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Admit a new output path without creating directories or following aliases.
	 *
	 * @param string $manifest_path Canonical absolute output path.
	 * @return bool Whether exclusive creation may be attempted.
	 */
	public static function is_private_output_path( string $manifest_path ): bool {
		try {
			if ( ! self::has_private_parent( $manifest_path ) ) {
				return false;
			}
			clearstatcache( true, $manifest_path );
			return false === @lstat( $manifest_path );
		} catch ( Throwable $throwable ) {
			return false;
		}
	}

	/**
	 * Prove a canonical file parent is outside public roots in a private directory.
	 *
	 * @param string $manifest_path Already validated absolute path candidate.
	 * @return bool Whether creation may be attempted.
	 */
	private static function has_private_parent( string $manifest_path ): bool {
		if ( strlen( $manifest_path ) > 4096 || false !== strpbrk( $manifest_path, "\0\r\n" ) ) {
			return false;
		}
		$is_absolute = DIRECTORY_SEPARATOR === '\\'
		? 1 === preg_match( '/\A(?:[A-Za-z]:[\/\\\\]|\\\\\\\\)/', $manifest_path )
		: str_starts_with( $manifest_path, '/' );
		if ( ! $is_absolute ) {
			return false;
		}

		$parent_path = dirname( $manifest_path );
		$parent_real = @realpath( $parent_path );
		if ( ! is_string( $parent_real ) || $parent_real !== $parent_path || ! is_dir( $parent_real ) ) {
			return false;
		}

		$uploads_path = self::uploads_path( function_exists( 'wp_upload_dir' ) ? wp_upload_dir( null, false ) : false );
		if ( null === $uploads_path ) {
			return false;
		}

		$core_root   = @realpath( ABSPATH );
		$plugin_root = @realpath( dirname( __DIR__, 2 ) );
		if ( ! is_string( $core_root ) || ! is_dir( $core_root ) || ! is_string( $plugin_root ) || ! is_dir( $plugin_root ) ) {
			return false;
		}

		$protected_roots = array( $core_root, $plugin_root );
		$uploads_root    = @realpath( $uploads_path );
		if ( is_string( $uploads_root ) && is_dir( $uploads_root ) ) {
			$protected_roots[] = $uploads_root;
		} else {
			clearstatcache( true, $uploads_path );
			if ( false !== @lstat( $uploads_path ) ) {
				return false;
			}
			$is_absolute_upload = DIRECTORY_SEPARATOR === '\\'
			? 1 === preg_match( '/\A(?:[A-Za-z]:[\/\\\\]|\\\\\\\\)/', $uploads_path )
			: str_starts_with( $uploads_path, '/' );
			$core_prefix        = rtrim( $core_root, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;
			if ( ! $is_absolute_upload || ( $uploads_path !== $core_root && ! str_starts_with( $uploads_path, $core_prefix ) ) ) {
				return false;
			}

			$relative_upload = $uploads_path === $core_root ? '' : substr( $uploads_path, strlen( $core_prefix ) );
			if ( '' !== $relative_upload ) {
				$upload_components = explode( DIRECTORY_SEPARATOR, $relative_upload );
				foreach ( $upload_components as $component ) {
					if ( '' === $component || '.' === $component || '..' === $component ) {
						return false;
					}
				}

				$upload_cursor = $core_root;
				foreach ( $upload_components as $component ) {
					$upload_cursor  = rtrim( $upload_cursor, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR . $component;
					$component_real = @realpath( $upload_cursor );
					if ( is_string( $component_real ) && ( $component_real !== $upload_cursor || ! is_dir( $component_real ) ) ) {
						return false;
					}
					if ( false === $component_real ) {
						clearstatcache( true, $upload_cursor );
						if ( false !== @lstat( $upload_cursor ) ) {
							return false;
						}
						break;
					}
				}
			}
		}

		foreach ( $protected_roots as $protected_root ) {
			$root_prefix = rtrim( $protected_root, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR;
			if ( $parent_real === $protected_root || str_starts_with( $parent_real, $root_prefix ) ) {
				return false;
			}
		}

		clearstatcache( true, $parent_real );
		$parent_stat = @stat( $parent_real );
		if ( ! is_array( $parent_stat ) || 0700 !== ( $parent_stat['mode'] & 07777 ) ) {
			return false;
		}
		if ( function_exists( 'posix_geteuid' ) ) {
			$effective_uid = @posix_geteuid();
			if ( $effective_uid !== $parent_stat['uid'] ) {
				return false;
			}
		}

		return rtrim( $parent_real, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR . basename( $manifest_path ) === $manifest_path;
	}

	/**
	 * Validate the filter-controlled WordPress uploads response.
	 *
	 * @param mixed $uploads Untrusted response, including third-party filters.
	 * @return string|null Bounded root candidate; this does not admit its path.
	 */
	private static function uploads_path( mixed $uploads ): ?string {
		if ( ! is_array( $uploads ) || ! isset( $uploads['basedir'] ) || ! is_string( $uploads['basedir'] ) || '' === $uploads['basedir'] || strlen( $uploads['basedir'] ) > 4096 || false !== strpbrk( $uploads['basedir'], "\0\r\n" ) ) {
			return null;
		}
		return $uploads['basedir'];
	}

	/**
	 * Exclusively persist and verify one private manifest, retaining foreign files.
	 *
	 * @param string $manifest_path Validated new private path.
	 * @param string $json Bounded complete JSON bytes, including final newline.
	 * @return string|null Verified SHA256, or failure after guarded own-file cleanup.
	 */
	public static function persist( string $manifest_path, string $json ): ?string {
		if ( '' === $json || strlen( $json ) > 1048576 || ! self::is_private_output_path( $manifest_path ) ) {
			return null;
		}
		$handle = @fopen( $manifest_path, 'x+b' );
		if ( ! is_resource( $handle ) ) {
			return null;
		}

		$is_regular_file = static function ( $stat ): bool {
			return is_array( $stat ) && isset( $stat['mode'], $stat['dev'], $stat['ino'] ) && 0100000 === ( $stat['mode'] & 0170000 );
		};
		$same_file       = static function ( $left, $right ) use ( $is_regular_file ): bool {
			return $is_regular_file( $left ) && $is_regular_file( $right ) && $left['dev'] === $right['dev'] && $left['ino'] === $right['ino'];
		};

		$opened_stat = @fstat( $handle );
		clearstatcache( true, $manifest_path );
		$opened_path_stat = @lstat( $manifest_path );
		if ( ! $same_file( $opened_stat, $opened_path_stat ) ) {
			@fclose( $handle );
			return null;
		}

		$owned_device  = $opened_stat['dev'];
		$owned_inode   = $opened_stat['ino'];
		$cleanup_owned = static function () use ( $manifest_path, $owned_device, $owned_inode ): void {
			clearstatcache( true, $manifest_path );
			$current = @lstat( $manifest_path );
			if ( is_array( $current ) && 0100000 === ( $current['mode'] & 0170000 ) && $current['dev'] === $owned_device && $current['ino'] === $owned_inode ) {
				@unlink( $manifest_path );
			}
		};

		$write_ok     = @chmod( $manifest_path, 0600 );
		$secured_stat = @fstat( $handle );
		clearstatcache( true, $manifest_path );
		$secured_path_stat = @lstat( $manifest_path );
		if ( ! $write_ok || ! $same_file( $secured_stat, $secured_path_stat ) || 0600 !== ( $secured_stat['mode'] & 07777 ) || 0600 !== ( $secured_path_stat['mode'] & 07777 ) ) {
			@fclose( $handle );
			$cleanup_owned();
			return null;
		}

		$json_length = strlen( $json );
		$written     = 0;
		for ( $iteration = 0; $iteration < 64 && $written < $json_length; ++$iteration ) {
			$progress = @fwrite( $handle, substr( $json, $written ) );
			if ( ! is_int( $progress ) || $progress < 1 || $progress > $json_length - $written ) {
				$write_ok = false;
				break;
			}
			$written += $progress;
		}
		if ( $written !== $json_length || ! @fflush( $handle ) || ( function_exists( 'fsync' ) && ! @fsync( $handle ) ) ) {
			$write_ok = false;
		}
		$close_ok = @fclose( $handle );
		if ( ! $write_ok || ! $close_ok ) {
			$cleanup_owned();
			return null;
		}

		clearstatcache( true, $manifest_path );
		$before_readback = @lstat( $manifest_path );
		if ( ! $is_regular_file( $before_readback ) || $before_readback['dev'] !== $owned_device || $before_readback['ino'] !== $owned_inode || 0600 !== ( $before_readback['mode'] & 07777 ) || $before_readback['size'] !== $json_length ) {
			$cleanup_owned();
			return null;
		}
		$readback = @file_get_contents( $manifest_path );
		$digest   = @hash_file( 'sha256', $manifest_path );
		clearstatcache( true, $manifest_path );
		$after_readback = @lstat( $manifest_path );
		if ( ! is_string( $readback ) || $readback !== $json || ! is_string( $digest ) || ! hash_equals( hash( 'sha256', $json ), $digest ) || ! $is_regular_file( $after_readback ) || $after_readback['dev'] !== $owned_device || $after_readback['ino'] !== $owned_inode || 0600 !== ( $after_readback['mode'] & 07777 ) || $after_readback['size'] !== $json_length ) {
			$cleanup_owned();
			return null;
		}

		return $digest;
	}
}

<?php
/**
 * Composition-time reader for deployment-configured local source roots.
 *
 * The reader validates the `CARLINA_LIBRARY_SOURCE_ROOTS` map once before an
 * allowlist is composed. Accepted roots stay in process memory; refused roots
 * are reported by alias and finite reason without exposing configured paths.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist' ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

/**
 * Validate configured source roots and exclude protected locations and
 * Nextcloud data directories.
 */
final class Free_Library_Source_Roots_Reader {
	/** Maximum byte length of a configured absolute root path. */
	const MAX_PATH_BYTES = 4096;
	/** Deployment alias format shared with local-mount configuration. */
	const ALIAS_PATTERN = '/^[a-z][a-z0-9_-]{0,62}$/D';
	/** The root of folders that were uploaded, which only the Library itself uses. */
	const UPLOADED = 'carlina-uploaded-folders';

	/**
	 * Accepted deployment aliases mapped to configured root paths.
	 *
	 * @var array<string,string>
	 */
	private $roots = array();

	/**
	 * Refused entries reported by alias and finite reason.
	 *
	 * @var array<int,array{alias:string,reason:string}>
	 */
	private $refused = array();

	/**
	 * Configured native filesystem callables keyed by operation.
	 *
	 * @var array<string,callable>
	 */
	private $filesystem;

	/**
	 * Validate configured roots against excluded deployment locations.
	 *
	 * @param mixed              $raw_roots       Raw constant value or alias-to-root map.
	 * @param array<mixed,mixed> $excluded_paths  Excluded deployment locations keyed by role.
	 * @param array<mixed,mixed> $filesystem      Optional native-call seams for tests.
	 * @param string|null        $uploaded        Where the Library keeps uploaded folders. It lies in the protected storage.
	 * @throws InvalidArgumentException When a filesystem callable is invalid.
	 */
	public function __construct( $raw_roots, array $excluded_paths = array(), array $filesystem = array(), ?string $uploaded = null ) {
		$defaults = array(
			'clearstatcache' => 'clearstatcache',
			'lstat'          => 'lstat',
			'realpath'       => 'realpath',
		);
		foreach ( $filesystem as $name => $callable ) {
			if ( ! is_string( $name ) || ! array_key_exists( $name, $defaults ) || ! is_callable( $callable ) ) {
				throw new InvalidArgumentException( 'Invalid source roots filesystem boundary.' );
			}
			$defaults[ $name ] = $callable;
		}
		$this->filesystem = $defaults;

		$canonical = null === $uploaded ? null : $this->fresh_realpath( $uploaded );
		if ( is_string( $canonical ) && self::valid_absolute_path( $canonical ) ) {
			$this->roots[ self::UPLOADED ] = $canonical;
		}

		if ( null === $raw_roots || array() === $raw_roots ) {
			return;
		}
		if ( ! is_array( $raw_roots ) ) {
			$this->refused[] = array(
				'alias'  => '',
				'reason' => 'invalid_roots',
			);
			return;
		}

		foreach ( $raw_roots as $alias => $root ) {
			if ( ! self::valid_alias( $alias ) || self::UPLOADED === $alias ) {
				$this->refused[] = array(
					'alias'  => self::display_alias( $alias ),
					'reason' => 'invalid_alias',
				);
				continue;
			}
			if ( ! self::valid_absolute_path( $root ) ) {
				$this->refused[] = array(
					'alias'  => $alias,
					'reason' => 'invalid_path',
				);
				continue;
			}
			$canonical = $this->fresh_realpath( $root );
			$stat      = $this->fresh_lstat( $canonical );
			if ( ! is_string( $canonical ) || ! self::valid_absolute_path( $canonical ) || ! self::is_directory_stat( $stat ) ) {
				$this->refused[] = array(
					'alias'  => $alias,
					'reason' => 'root_unavailable',
				);
				continue;
			}
			$overlap = $this->overlap_reason( $canonical, $excluded_paths );
			if ( null !== $overlap ) {
				$this->refused[] = array(
					'alias'  => $alias,
					'reason' => $overlap,
				);
				continue;
			}
			if ( $this->has_nextcloud_marker_above( $canonical ) ) {
				$this->refused[] = array(
					'alias'  => $alias,
					'reason' => 'nextcloud_data_directory',
				);
				continue;
			}
			$this->roots[ $alias ] = $root;
		}
	}

	/**
	 * Read the deployment constant and compose a reader for normal runtime use.
	 *
	 * @return self Reader with accepted roots and refused entries.
	 */
	public static function production(): self {
		$raw_roots = defined( 'CARLINA_LIBRARY_SOURCE_ROOTS' ) ? CARLINA_LIBRARY_SOURCE_ROOTS : array();
		$excluded  = array();
		if ( defined( 'ABSPATH' ) ) {
			$excluded['abspath'] = (string) ABSPATH;
		}
		if ( defined( 'WP_CONTENT_DIR' ) ) {
			$excluded['wp_content'] = (string) WP_CONTENT_DIR;
		}
		$protected = self::protected_storage_path();
		if ( '' !== $protected ) {
			$excluded['protected_storage'] = $protected;
		}
		return new self( $raw_roots, $excluded, array(), self::uploaded_folders_path() );
	}

	/**
	 * Return accepted aliases mapped to their configured root paths.
	 *
	 * @return array<string,string>
	 */
	public function accepted_roots(): array {
		return $this->roots;
	}

	/**
	 * Return the accepted roots a person may choose folders from.
	 *
	 * @return array<string,string>
	 */
	public function roots_to_choose(): array {
		return array_diff_key( $this->roots, array( self::UPLOADED => true ) );
	}

	/**
	 * Return refused entries in configuration order.
	 *
	 * @return array<int,array{alias:string,reason:string}>
	 */
	public function refused_roots(): array {
		return $this->refused;
	}

	/**
	 * Check whether a value matches the deployment alias format.
	 *
	 * @param mixed $value Candidate alias.
	 * @return bool
	 */
	public static function valid_alias( $value ): bool {
		return is_string( $value ) && 1 === preg_match( self::ALIAS_PATTERN, $value );
	}

	/**
	 * Check whether a value is an accepted absolute POSIX path.
	 *
	 * @param mixed $value Candidate root path.
	 * @return bool
	 */
	public static function valid_absolute_path( $value ): bool {
		if ( ! is_string( $value ) || '' === $value || strlen( $value ) > self::MAX_PATH_BYTES || '/' !== $value[0] || ( strlen( $value ) > 1 && '/' === $value[1] ) || ! self::valid_utf8( $value ) || false !== strpos( $value, "\0" ) || false !== strpos( $value, '\\' ) || false !== strpos( $value, '://' ) || 1 === preg_match( '/[\x00-\x1F\x7F]/', $value ) ) {
			return false;
		}
		if ( '/' === $value ) {
			return true;
		}
		if ( '/' === substr( $value, -1 ) || false !== strpos( $value, '//' ) ) {
			return false;
		}
		foreach ( explode( '/', substr( $value, 1 ) ) as $component ) {
			if ( '' === $component || '.' === $component || '..' === $component ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Determine whether a canonical root overlaps an excluded location.
	 *
	 * @param string             $canonical_root    Canonical root path.
	 * @param array<mixed,mixed> $excluded_paths    Excluded deployment locations.
	 * @return string|null Finite overlap reason, or null when disjoint.
	 */
	private function overlap_reason( string $canonical_root, array $excluded_paths ): ?string {
		foreach ( $excluded_paths as $role => $path ) {
			if ( ! is_string( $path ) || '' === $path ) {
				continue;
			}
			$canonical_excluded = $this->canonical_location( $path );
			if ( null === $canonical_excluded ) {
				continue;
			}
			if ( self::path_contains( $canonical_root, $canonical_excluded ) || self::path_contains( $canonical_excluded, $canonical_root ) ) {
				$role = is_string( $role ) ? $role : '';
				if ( 'abspath' === $role ) {
					return 'overlaps_abspath';
				}
				if ( 'wp_content' === $role ) {
					return 'overlaps_wp_content';
				}
				if ( 'protected_storage' === $role ) {
					return 'overlaps_protected_storage';
				}
				return 'overlaps_protected_location';
			}
		}
		return null;
	}

	/**
	 * Resolve a location that may not exist yet through its deepest existing
	 * ancestor, so a link above it cannot hide an overlap.
	 *
	 * @param string $path Configured location.
	 * @return string|null Canonical location, or null when the path is not absolute.
	 */
	private function canonical_location( string $path ): ?string {
		$existing = rtrim( $path, '/' );
		$missing  = '';
		while ( '' !== $existing ) {
			$canonical = $this->fresh_realpath( $existing );
			if ( is_string( $canonical ) && self::valid_absolute_path( $canonical ) ) {
				return rtrim( $canonical, '/' ) . $missing;
			}
			$slash = strrpos( $existing, '/' );
			if ( false === $slash ) {
				return null;
			}
			$missing  = substr( $existing, $slash ) . $missing;
			$existing = substr( $existing, 0, $slash );
		}
		$location = '' === $missing ? '/' : $missing;
		return self::valid_absolute_path( $location ) ? $location : null;
	}

	/**
	 * Check whether either canonical path equals or contains the other.
	 *
	 * @param string $left  First canonical path.
	 * @param string $right Second canonical path.
	 * @return bool
	 */
	private static function path_contains( string $left, string $right ): bool {
		if ( $left === $right ) {
			return true;
		}
		$left  = '/' === $left ? '/' : rtrim( $left, '/' );
		$right = '/' === $right ? '/' : rtrim( $right, '/' );
		if ( '/' === $left ) {
			return true;
		}
		return 0 === strpos( $right, $left . '/' );
	}

	/**
	 * Check the root and every ancestor directory for a Nextcloud data marker.
	 *
	 * @param string $canonical_root Canonical root path.
	 * @return bool
	 */
	private function has_nextcloud_marker_above( string $canonical_root ): bool {
		$directory = $canonical_root;
		$seen      = array();
		while ( true ) {
			if ( isset( $seen[ $directory ] ) ) {
				return false;
			}
			$seen[ $directory ] = true;
			$prefix             = '/' === $directory ? '' : $directory;
			foreach ( Free_Library_Local_Mount_Allowlist::NEXTCLOUD_MARKERS as $marker ) {
				$stat = $this->fresh_lstat( $prefix . '/' . $marker );
				if ( is_array( $stat ) ) {
					return true;
				}
			}
			$parent = dirname( $directory );
			if ( $parent === $directory ) {
				return false;
			}
			$directory = $parent;
		}
	}

	/**
	 * Resolve the configured protected storage root without writing.
	 *
	 * @return string Configured protected path, or an empty string when unknown.
	 */
	private static function protected_storage_path(): string {
		if ( class_exists( 'Free_Library_Local_Storage' ) && function_exists( 'wp_upload_dir' ) && function_exists( 'wp_normalize_path' ) && function_exists( 'apply_filters' ) ) {
			try {
				$storage = new Free_Library_Local_Storage( false );
				$status  = $storage->protected_root_status();
				if ( '' !== $status['path'] ) {
					return $status['path'];
				}
			} catch ( Throwable $exception ) {
				// Fall through to the constant/default resolution below.
			}
		}
		if ( defined( 'FREE_LIBRARY_PRIVATE_MEDIA_DIR' ) ) {
			return (string) FREE_LIBRARY_PRIVATE_MEDIA_DIR;
		}
		$environment = getenv( 'FREE_LIBRARY_PRIVATE_MEDIA_DIR' );
		if ( is_string( $environment ) && '' !== $environment ) {
			return $environment;
		}
		if ( defined( 'ABSPATH' ) ) {
			return dirname( rtrim( (string) ABSPATH, '/\\' ) ) . '/free-library-private';
		}
		return '';
	}

	/** Where the Library keeps folders that were uploaded, or null while there are none. */
	private static function uploaded_folders_path(): ?string {
		if ( ! class_exists( 'Free_Library_Local_Storage' ) || ! function_exists( 'wp_upload_dir' ) || ! function_exists( 'wp_normalize_path' ) ) {
			return null;
		}
		require_once dirname( __DIR__ ) . '/services/class-free-library-uploaded-folders.php';
		try {
			return ( new Free_Library_Uploaded_Folders() )->root();
		} catch ( Throwable $exception ) {
			return null;
		}
	}

	/**
	 * Clear caches and return one raw realpath observation.
	 *
	 * @param mixed $path Candidate path.
	 * @return mixed
	 */
	private function fresh_realpath( $path ) {
		if ( ! is_string( $path ) ) {
			return false;
		}
		$this->call( 'clearstatcache', true, $path );
		return $this->call( 'realpath', $path );
	}

	/**
	 * Clear caches and return one raw lstat observation.
	 *
	 * @param mixed $path Candidate path.
	 * @return mixed
	 */
	private function fresh_lstat( $path ) {
		if ( ! is_string( $path ) || '' === $path ) {
			return false;
		}
		$this->call( 'clearstatcache', true, $path );
		return $this->call( 'lstat', $path );
	}

	/**
	 * Invoke one configured filesystem callable with warnings suppressed.
	 *
	 * @param string $name Key of the configured filesystem callable.
	 * @param mixed  ...$arguments Native function arguments.
	 * @return mixed
	 */
	private function call( string $name, ...$arguments ) {
		try {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Native probes fail closed and must not disclose configured paths through PHP warnings.
			return @call_user_func_array( $this->filesystem[ $name ], $arguments );
		} catch ( Throwable $exception ) {
			return false;
		}
	}

	/**
	 * Check whether native stat data identifies a directory.
	 *
	 * @param mixed $stat Native stat result.
	 * @return bool
	 */
	private static function is_directory_stat( $stat ): bool {
		return is_array( $stat ) && isset( $stat['mode'] ) && is_int( $stat['mode'] ) && ( $stat['mode'] & 0170000 ) === 0040000;
	}

	/**
	 * Produce a bounded printable alias for refusal reporting.
	 *
	 * @param mixed $alias Candidate array key.
	 * @return string
	 */
	private static function display_alias( $alias ): string {
		if ( is_string( $alias ) ) {
			return '' !== $alias && strlen( $alias ) <= 191 && 1 === preg_match( '//u', $alias ) && 0 === preg_match( '/[\x00-\x1F\x7F]/', $alias ) ? $alias : '';
		}
		return is_int( $alias ) ? (string) $alias : '';
	}

	/**
	 * Check whether a string contains valid UTF-8 bytes.
	 *
	 * @param string $value String to validate.
	 * @return bool
	 */
	private static function valid_utf8( string $value ): bool {
		return function_exists( 'mb_check_encoding' ) ? mb_check_encoding( $value, 'UTF-8' ) : 1 === preg_match( '//u', $value );
	}
}

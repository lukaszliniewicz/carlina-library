<?php
/**
 * Server-only containment boundary for an allowlisted local mount.
 *
 * The constructor validates deployment configuration lexically and performs
 * no filesystem work. Every use probes the root and walks the requested
 * locator again so a changed root or object fails closed.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}


/** Validate configured roots and resolve contained local-mount paths. */
final class Free_Library_Local_Mount_Allowlist {
	/** Files that mark a Nextcloud data directory, current and older name. */
	const NEXTCLOUD_MARKERS = array( '.ncdata', '.ocdata' );

	/** Maximum byte length of a configured absolute root path. */
	const MAX_PATH_BYTES = 4096;
	/** Maximum byte length of a root-relative locator. */
	const MAX_LOCATOR_BYTES = 4096;
	/** Maximum byte length of one path component. */
	const MAX_COMPONENT_BYTES = 255;

	/**
	 * Validated deployment aliases mapped to configured roots.
	 *
	 * @var array<string,string>
	 */
	private $roots;

	/**
	 * Configured native filesystem calls keyed by operation.
	 *
	 * @var array<string,callable>
	 */
	private $filesystem;

	/**
	 * Validate deployment roots and filesystem-call seams for this allowlist.
	 *
	 * @param array<mixed,mixed> $roots Deployment alias to absolute POSIX root.
	 * @param array<mixed,mixed> $filesystem Optional native-call seams for tests.
	 * @throws InvalidArgumentException When a root or filesystem callable is invalid.
	 */
	public function __construct( array $roots, array $filesystem = array() ) {
		$validated_roots = array();
		foreach ( $roots as $alias => $root ) {
			if ( ! is_string( $alias ) || ! is_string( $root ) || ! self::valid_alias( $alias ) || ! self::valid_absolute_path( $root ) ) {
				throw new InvalidArgumentException( 'Invalid local mount allowlist.' );
			}
			$validated_roots[ $alias ] = $root;
		}

		$defaults = array(
			'clearstatcache' => 'clearstatcache',
			'lstat'          => 'lstat',
			'realpath'       => 'realpath',
			'is_readable'    => 'is_readable',
		);
		foreach ( $filesystem as $name => $callable ) {
			if ( ! is_string( $name ) || ! array_key_exists( $name, $defaults ) || ! is_callable( $callable ) ) {
				throw new InvalidArgumentException( 'Invalid local mount filesystem boundary.' );
			}
			$defaults[ $name ] = $callable;
		}

		$this->roots      = $validated_roots;
		$this->filesystem = $defaults;
	}

	/**
	 * Probe one deployment root without returning its path to callers.
	 *
	 * @param string $alias Deployment alias whose configured root is checked.
	 * @return array<string,mixed> Probe state and trusted in-process root metadata.
	 */
	public function probe( string $alias ): array {
		if ( ! self::valid_alias( $alias ) ) {
			return self::failure( 'failed', 'invalid_request' );
		}
		if ( ! array_key_exists( $alias, $this->roots ) ) {
			return self::failure( 'unavailable', 'not_found' );
		}

		$root    = $this->roots[ $alias ];
		$initial = $this->walk_root( $root );
		if ( 'ok' !== ( $initial['state'] ?? null ) ) {
			return $initial;
		}

		$canonical = $this->fresh_call( 'realpath', $root );
		if ( ! is_string( $canonical ) || ! self::valid_absolute_path( $canonical ) ) {
			return self::failure( 'unavailable', 'not_ready' );
		}
		$canonical_stat = $this->fresh_call( 'lstat', $canonical );
		if ( ! is_array( $canonical_stat ) || ! self::is_directory_stat( $canonical_stat ) || self::is_link_stat( $canonical_stat ) || ! self::same_identity( $initial['stat'], $canonical_stat, false ) ) {
			return self::failure( 'conflict', 'conflict' );
		}
		if ( ! $this->fresh_call( 'is_readable', $canonical ) ) {
			return self::failure( 'unavailable', 'not_ready' );
		}

		return array(
			'state'       => 'ok',
			'reason_code' => 'accepted',
			'root_path'   => $canonical,
			'root_stat'   => $canonical_stat,
		);
	}

	/**
	 * Walk each component of one configured root with fresh native probes.
	 *
	 * @param string $root Configured absolute root path to inspect.
	 * @return array<string,mixed> Root-walk state and native stat data.
	 */
	private function walk_root( string $root ): array {
		if ( '/' === $root ) {
			$stat = $this->fresh_call( 'lstat', $root );
			return is_array( $stat ) && self::is_directory_stat( $stat ) && ! self::is_link_stat( $stat )
				? array(
					'state'       => 'ok',
					'reason_code' => 'accepted',
					'stat'        => $stat,
				)
				: self::failure( 'unavailable', 'not_ready' );
		}

		$current = '';
		$parts   = explode( '/', substr( $root, 1 ) );
		$last    = count( $parts ) - 1;
		$stat    = false;
		foreach ( $parts as $index => $part ) {
			$current .= '/' . $part;
			$stat     = $this->fresh_call( 'lstat', $current );
			if ( ! is_array( $stat ) || self::is_link_stat( $stat ) ) {
				return self::failure( 'unavailable', 'not_ready' );
			}
			if ( $index !== $last && ! self::is_directory_stat( $stat ) ) {
				return self::failure( 'unavailable', 'not_ready' );
			}
		}

		return self::is_directory_stat( $stat )
			? array(
				'state'       => 'ok',
				'reason_code' => 'accepted',
				'stat'        => $stat,
			)
			: self::failure( 'unavailable', 'not_ready' );
	}

	/**
	 * Resolve and validate one root-relative regular file.
	 *
	 * @param string $alias Deployment alias containing the requested file.
	 * @param string $locator Root-relative file locator to resolve.
	 * @return array<string,mixed> Resolution state and trusted in-process file metadata.
	 */
	public function resolve_file( string $alias, string $locator ): array {
		if ( ! self::valid_locator( $locator ) ) {
			return self::failure( 'failed', 'invalid_request' );
		}
		$root = $this->probe( $alias );
		if ( 'ok' !== ( $root['state'] ?? null ) ) {
			return $root;
		}

		$current = $root['root_path'];
		$parts   = explode( '/', $locator );
		$last    = count( $parts ) - 1;
		foreach ( $parts as $index => $part ) {
			$current .= '/' . $part;
			$stat     = $this->fresh_call( 'lstat', $current );
			if ( ! is_array( $stat ) ) {
				return self::failure( 'unavailable', 'not_found' );
			}
			if ( self::is_link_stat( $stat ) ) {
				return self::failure( 'unavailable', 'not_ready' );
			}
			if ( $index !== $last && ! self::is_directory_stat( $stat ) ) {
				return self::failure( 'unavailable', 'not_found' );
			}
			if ( $index === $last && ! self::is_regular_stat( $stat ) ) {
				return self::failure( 'unavailable', 'not_found' );
			}
			if ( $index === $last && ! $this->fresh_call( 'is_readable', $current ) ) {
				return self::failure( 'unavailable', 'not_ready' );
			}
		}

		$canonical = $this->fresh_call( 'realpath', $current );
		if ( ! is_string( $canonical ) || ! self::contained( $root['root_path'], $canonical ) ) {
			return self::failure( 'conflict', 'conflict' );
		}
		$leaf   = $this->fresh_call( 'lstat', $canonical );
		$latest = $this->fresh_call( 'lstat', $current );
		if ( ! is_array( $leaf ) || ! is_array( $latest ) || self::is_link_stat( $leaf ) || ! self::is_regular_stat( $leaf ) || ! self::same_identity( $leaf, $latest, true ) ) {
			return self::failure( 'conflict', 'conflict' );
		}
		$root_after = $this->fresh_call( 'lstat', $root['root_path'] );
		if ( ! is_array( $root_after ) || self::is_link_stat( $root_after ) || ! self::same_identity( $root['root_stat'], $root_after, false ) ) {
			return self::failure( 'conflict', 'conflict' );
		}

		return array(
			'state'       => 'ok',
			'reason_code' => 'accepted',
			'path'        => $canonical,
			'root_stat'   => $root_after,
			'leaf_stat'   => $leaf,
		);
	}

	/**
	 * Resolve one allowlisted directory for trusted in-process traversal only.
	 *
	 * A null locator means the canonical mount root.  As with resolve_file(),
	 * paths and identities in an accepted result are deliberately not safe for a
	 * transport response: this is a containment primitive for the detached
	 * enumerator, not a source API.
	 *
	 * @param string      $alias Deployment mount alias to probe.
	 * @param string|null $locator Root-relative directory locator, or null for the root.
	 * @return array<string,mixed> Resolution state and trusted in-process directory metadata.
	 */
	public function resolve_directory( string $alias, ?string $locator ): array {
		if ( null !== $locator && ! self::valid_locator( $locator ) ) {
			return self::failure( 'failed', 'invalid_request' );
		}
		$root = $this->probe( $alias );
		if ( 'ok' !== ( $root['state'] ?? null ) ) {
			return $root;
		}

		$current = $root['root_path'];
		if ( null !== $locator ) {
			foreach ( explode( '/', $locator ) as $part ) {
				$current .= '/' . $part;
				$stat     = $this->fresh_call( 'lstat', $current );
				if ( ! is_array( $stat ) ) {
					return self::failure( 'unavailable', 'not_found' );
				}
				if ( self::is_link_stat( $stat ) ) {
					return self::failure( 'unavailable', 'not_ready' );
				}
				if ( ! self::is_directory_stat( $stat ) ) {
					return self::failure( 'unavailable', 'not_found' );
				}
			}
		}

		if ( ! $this->fresh_call( 'is_readable', $current ) ) {
			return self::failure( 'unavailable', 'not_ready' );
		}
		$canonical = $this->fresh_call( 'realpath', $current );
		if ( ! is_string( $canonical ) || ! self::contained( $root['root_path'], $canonical ) ) {
			return self::failure( 'conflict', 'conflict' );
		}
		$canonical_stat = $this->fresh_call( 'lstat', $canonical );
		$latest         = $this->fresh_call( 'lstat', $current );
		$root_after     = $this->fresh_call( 'lstat', $root['root_path'] );
		if ( ! is_array( $canonical_stat ) || ! is_array( $latest ) || ! is_array( $root_after ) || self::is_link_stat( $canonical_stat ) || self::is_link_stat( $latest ) || self::is_link_stat( $root_after ) || ! self::is_directory_stat( $canonical_stat ) || ! self::same_identity( $canonical_stat, $latest, false ) || ! self::same_identity( $root['root_stat'], $root_after, false ) ) {
			return self::failure( 'conflict', 'conflict' );
		}

		return array(
			'state'          => 'ok',
			'reason_code'    => 'accepted',
			'root_path'      => $root['root_path'],
			'root_stat'      => $root_after,
			'path'           => $canonical,
			'directory_stat' => $canonical_stat,
		);
	}

	/**
	 * Report whether a directory, or any directory above it, is a Nextcloud data
	 * directory. Such files are read through WebDAV only. Directories above the
	 * root count too: one may have become a data directory since the root was
	 * accepted.
	 *
	 * Callers ask once per folder or file. The resolvers do not, since a scan
	 * calls them several times per entry and checks each listing itself.
	 *
	 * @param string      $alias     Deployment alias.
	 * @param string|null $directory Root-relative directory locator, or null for the root.
	 * @return bool True when a marker is found, or when the request is invalid.
	 */
	public function in_nextcloud_data_directory( string $alias, ?string $directory ): bool {
		if ( ! isset( $this->roots[ $alias ] ) || ( null !== $directory && ! self::valid_locator( $directory ) ) ) {
			return true;
		}
		$path = rtrim( $this->roots[ $alias ], '/' ) . ( null === $directory ? '' : '/' . $directory );
		while ( true ) {
			foreach ( self::NEXTCLOUD_MARKERS as $marker ) {
				if ( is_array( $this->fresh_call( 'lstat', $path . '/' . $marker ) ) ) {
					return true;
				}
			}
			$slash = strrpos( $path, '/' );
			if ( false === $slash ) {
				return false;
			}
			$path = substr( $path, 0, $slash );
		}
	}

	/**
	 * Report whether two source folders are the same or one lies inside the
	 * other. Two sources may not overlap, or one file would belong to both.
	 *
	 * @param array<string,mixed> $left  Source configuration: mount_alias and optional folder.
	 * @param array<string,mixed> $right Source configuration: mount_alias and optional folder.
	 * @return bool
	 */
	public function folders_overlap( array $left, array $right ): bool {
		return null !== $this->folder_relation( $left, $right );
	}

	/**
	 * Say how one source folder lies to another.
	 *
	 * Roots can overlap too, so locations are compared and not aliases.
	 *
	 * @param array<string,mixed> $left  Source configuration: mount_alias and optional folder.
	 * @param array<string,mixed> $right Source configuration: mount_alias and optional folder.
	 * @return string|null `same`, or that the left one is `inside` the right one or `contains` it; null when apart.
	 */
	public function folder_relation( array $left, array $right ): ?string {
		$left_path  = $this->folder_location( $left );
		$right_path = $this->folder_location( $right );
		if ( null === $left_path || null === $right_path ) {
			return null;
		}
		if ( $left_path === $right_path ) {
			return 'same';
		}
		if ( self::contained( $right_path, $left_path ) ) {
			return 'inside';
		}
		return self::contained( $left_path, $right_path ) ? 'contains' : null;
	}

	/**
	 * Locate a source folder, also when the folder itself is gone for now.
	 *
	 * @param array<string,mixed> $configuration Source configuration: mount_alias and optional folder.
	 * @return string|null Native path, or null when its root is no longer allowed.
	 */
	private function folder_location( array $configuration ): ?string {
		$alias  = $configuration['mount_alias'] ?? null;
		$folder = $configuration['folder'] ?? null;
		if ( ! is_string( $alias ) || ! isset( $this->roots[ $alias ] ) || ( null !== $folder && ! self::valid_locator( $folder ) ) ) {
			return null;
		}
		$resolved = $this->resolve_directory( $alias, $folder );
		if ( 'ok' === $resolved['state'] ) {
			return $resolved['path'];
		}
		$root = $this->probe( $alias );
		$path = 'ok' === $root['state'] ? $root['root_path'] : $this->roots[ $alias ];
		return null === $folder ? $path : rtrim( $path, '/' ) . '/' . $folder;
	}

	/**
	 * Check whether a value is a valid root-relative locator.
	 *
	 * @param mixed $value Candidate locator value to validate.
	 * @return bool True when the value matches the locator constraints.
	 */
	public static function valid_locator( $value ): bool {
		if ( ! is_string( $value ) || '' === $value || strlen( $value ) > self::MAX_LOCATOR_BYTES || ! self::valid_utf8( $value ) || false !== strpos( $value, "\0" ) || false !== strpos( $value, '\\' ) || false !== strpos( $value, '://' ) || 1 === preg_match( '/[\x00-\x1F\x7F]/', $value ) ) {
			return false;
		}
		if ( '/' === $value[0] || '/' === substr( $value, -1 ) || false !== strpos( $value, '//' ) ) {
			return false;
		}
		foreach ( explode( '/', $value ) as $component ) {
			if ( '' === $component || '.' === $component || '..' === $component || strlen( $component ) > self::MAX_COMPONENT_BYTES ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check whether a value matches the local-mount alias format.
	 *
	 * @param mixed $value Candidate deployment alias to validate.
	 * @return bool True when the value matches the alias format.
	 */
	private static function valid_alias( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-z][a-z0-9_-]{0,62}$/D', $value );
	}

	/**
	 * Check whether a value is an accepted absolute POSIX path.
	 *
	 * @param mixed $value Candidate configured root path to validate.
	 * @return bool True when the value matches the absolute-path constraints.
	 */
	private static function valid_absolute_path( $value ): bool {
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
	 * Check whether a string contains valid UTF-8 bytes.
	 *
	 * @param string $value String to validate.
	 * @return bool True when the string is valid UTF-8.
	 */
	private static function valid_utf8( string $value ): bool {
		return function_exists( 'mb_check_encoding' ) ? mb_check_encoding( $value, 'UTF-8' ) : 1 === preg_match( '//u', $value );
	}

	/**
	 * Check whether native stat data identifies a symbolic link.
	 *
	 * @param mixed $stat Native stat result to inspect.
	 * @return bool True when the result identifies a link.
	 */
	private static function is_link_stat( $stat ): bool {
		return is_array( $stat ) && isset( $stat['mode'] ) && is_int( $stat['mode'] ) && ( $stat['mode'] & 0170000 ) === 0120000;
	}

	/**
	 * Check whether native stat data identifies a directory.
	 *
	 * @param mixed $stat Native stat result to inspect.
	 * @return bool True when the result identifies a directory.
	 */
	private static function is_directory_stat( $stat ): bool {
		return is_array( $stat ) && isset( $stat['mode'] ) && is_int( $stat['mode'] ) && ( $stat['mode'] & 0170000 ) === 0040000;
	}

	/**
	 * Check whether native stat data identifies a regular file.
	 *
	 * @param mixed $stat Native stat result to inspect.
	 * @return bool True when the result identifies a regular file.
	 */
	private static function is_regular_stat( $stat ): bool {
		return is_array( $stat ) && isset( $stat['mode'] ) && is_int( $stat['mode'] ) && ( $stat['mode'] & 0170000 ) === 0100000;
	}

	/**
	 * Check whether a candidate path is contained by a canonical root.
	 *
	 * @param string $root Canonical root path.
	 * @param string $candidate Canonical candidate path.
	 * @return bool True when the candidate remains inside the root boundary.
	 */
	private static function contained( string $root, string $candidate ): bool {
		return '/' === $root ? '/' === $candidate[0] : $root === $candidate || 0 === strpos( $candidate, $root . '/' );
	}

	/**
	 * Compare required native identity fields for two stat results.
	 *
	 * @param array<string,mixed> $left First filesystem identity.
	 * @param array<string,mixed> $right Second filesystem identity.
	 * @param bool                $include_file_fields Whether to include file-specific fields.
	 * @return bool True when all selected fields exist and match as integers.
	 */
	private static function same_identity( array $left, array $right, bool $include_file_fields ): bool {
		$fields = $include_file_fields ? array( 'dev', 'ino', 'mode', 'size', 'mtime' ) : array( 'dev', 'ino', 'mode' );
		foreach ( $fields as $field ) {
			if ( ! array_key_exists( $field, $left ) || ! array_key_exists( $field, $right ) || ! is_int( $left[ $field ] ) || ! is_int( $right[ $field ] ) || $left[ $field ] !== $right[ $field ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Clear PHP's per-request stat and realpath caches before every security
	 * probe. The deployment tree may change between calls even when the current
	 * PHP process has already inspected the same pathname.
	 *
	 * @param string $name Name of a filesystem operation selected by this class.
	 * @param mixed  ...$arguments Native function arguments.
	 * @return mixed Result returned by the selected native filesystem operation.
	 */
	private function fresh_call( string $name, ...$arguments ) {
		$path = isset( $arguments[0] ) && is_string( $arguments[0] ) ? $arguments[0] : '';
		$this->call( 'clearstatcache', true, $path );
		return $this->call( $name, ...$arguments );
	}

	/**
	 * Invoke one configured filesystem callable with warnings suppressed.
	 *
	 * @param string $name Key of the configured filesystem callable.
	 * @param mixed  ...$arguments Native function arguments.
	 * @return mixed Callable result, or false when invocation throws.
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
	 * Build a finite failure envelope for local-mount probes.
	 *
	 * @param string $state Candidate failure state.
	 * @param string $reason Candidate failure reason code.
	 * @return array<string,string> Normalized state and reason fields.
	 */
	private static function failure( string $state, string $reason ): array {
		return array(
			'state'       => in_array( $state, array( 'failed', 'unavailable', 'conflict' ), true ) ? $state : 'failed',
			'reason_code' => in_array( $reason, array( 'accepted', 'invalid_request', 'not_ready', 'stale_generation', 'not_found', 'forbidden', 'conflict' ), true ) ? $reason : 'not_ready',
		);
	}
}

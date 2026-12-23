<?php
/**
 * Detached, bounded local-mount discovery-page enumerator.
 *
 * ADR-0036 deliberately keeps this class outside runtime composition. It
 * walks one administrator allowlisted mount only when a trusted in-process
 * caller supplies an exact scan session command; it does not register a
 * source, expose a path, open file bytes, import a catalogue item, or create a
 * job.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Scan_Session_Enumerator', false ) ) {
	require_once __DIR__ . '/class-free-library-source-scan-session-enumerator.php';
}

/**
 * Enumerate bounded local discovery pages using retained directory/node proofs.
 */
final class Free_Library_Local_Mount_Scan_Enumerator extends Free_Library_Source_Scan_Session_Enumerator {
	// Listing a folder on the server again for each page is cheap, so more fit than from another server.
	const MAX_DIRECTORY_ENTRIES = 131072;

	/**
	 * Administrator allowlisted local-mount alias.
	 *
	 * @var string
	 */
	private $mount_alias;
	/**
	 * Canonical local-mount resolver.
	 *
	 * @var Free_Library_Local_Mount_Allowlist
	 */
	private $allowlist;
	/**
	 * Admitted callback map with raw return values.
	 *
	 * @var array<string,callable>
	 */
	private $filesystem;

	/**
	 * Construction validates supplied dependencies only; it does no I/O.
	 *
	 * @param string                             $source_uuid Selected source UUID.
	 * @param int                                $configuration_generation Selected source configuration generation.
	 * @param string                             $mount_alias Administrator allowlisted mount alias.
	 * @param Free_Library_Local_Mount_Allowlist $allowlist Canonical local-mount resolver.
	 * @param object                             $scan_store Generic store object; returned values remain raw until admitted.
	 * @param array<array-key,mixed>             $filesystem Raw optional native-call overrides; each key and callable is checked.
	 * @param string|null                        $folder Optional folder locator beneath the mount root.
	 * @throws InvalidArgumentException When a source, store or filesystem dependency is invalid.
	 */
	public function __construct( string $source_uuid, int $configuration_generation, string $mount_alias, Free_Library_Local_Mount_Allowlist $allowlist, object $scan_store, array $filesystem = array(), ?string $folder = null ) {
		parent::__construct( $source_uuid, $configuration_generation, $scan_store, $folder );
		if ( ! self::valid_alias( $mount_alias ) ) {
			throw new InvalidArgumentException( 'Invalid local mount scan enumerator dependency.' );
		}
		$defaults = array(
			'clearstatcache' => 'clearstatcache',
			'opendir'        => 'opendir',
			'readdir'        => 'readdir',
			'closedir'       => 'closedir',
			'lstat'          => 'lstat',
		);
		foreach ( $filesystem as $name => $callable ) {
			if ( ! is_string( $name ) || ! array_key_exists( $name, $defaults ) || ! is_callable( $callable ) ) {
				throw new InvalidArgumentException( 'Invalid local mount scan filesystem boundary.' );
			}
			$defaults[ $name ] = $callable;
		}
		$this->mount_alias = $mount_alias;
		$this->allowlist   = $allowlist;
		$this->filesystem  = $defaults;
	}

	/**
	 * Encode and fingerprint the fixed bounded traversal policy.
	 *
	 * @param string|null $folder Optional base folder locator.
	 */
	public static function traversal_policy_fingerprint( ?string $folder = null ): string {
		return self::fingerprint_of(
			self::common_policy() + array(
				'symlink_policy'   => 'reject',
				'observation_kind' => 'regular-file-stat-v1',
				'finding_reasons'  => array( 'invalid_utf8', 'component_too_long', 'locator_too_long', 'unsafe_locator', 'vanished', 'symlink', 'not_regular_file', 'unreadable', 'nextcloud_data_directory' ),
			),
			$folder
		);
	}

	/** Fingerprint of this source's traversal policy, its folder included. */
	protected function policy_fingerprint(): string {
		return self::traversal_policy_fingerprint( $this->folder );
	}

	/**
	 * Walk one private, bounded DFS page of the mount.
	 *
	 * @param array<array-key,array<string,mixed>> $frames Frames of the loaded cursor.
	 * @param int                                  $limit  Most entries to record.
	 * @return array<string,mixed> The page, or `refusal`: the envelope that ends it.
	 */
	protected function walk( array $frames, int $limit ): array {
		$observations     = array();
		$findings         = array();
		$directory_visits = 0;
		$listings         = array();
		$root_identity    = null;
		$directory_proofs = array();
		$node_proofs      = array();
		$changed          = false;

		// The saved position may lie below a directory that became a Nextcloud data directory since.
		foreach ( $frames as $index => $frame ) {
			if ( null !== $frame['directory'] && $this->allowlist->in_nextcloud_data_directory( $this->mount_alias, $frame['directory'] ) ) {
				$root = $this->allowlist->resolve_directory( $this->mount_alias, null );
				if ( ! self::directory_accepted( $root ) ) {
					return self::refusal( 'conflict', 'conflict' );
				}
				$root_identity = $root['root_stat'];
				$frames        = array_slice( $frames, 0, $index );
				$findings[]    = $this->finding( $frame['directory'], 'nextcloud_data_directory' );
				$changed       = true;
				break;
			}
		}

		while ( count( $observations ) + count( $findings ) < $limit ) {
			if ( array() === $frames ) {
				break;
			}
			$active_index = count( $frames ) - 1;
			$active       = $frames[ $active_index ];
			$listing_key  = (string) $active['directory'];
			if ( ! isset( $listings[ $listing_key ] ) ) {
				if ( self::MAX_DIRECTORY_VISITS === $directory_visits ) {
					break;
				}
				++$directory_visits;
				$before_listing = $this->allowlist->resolve_directory( $this->mount_alias, $active['directory'] );
				if ( ! self::directory_accepted( $before_listing ) || ! $this->same_root( $root_identity, $before_listing['root_stat'] ) ) {
					return self::refusal( 'conflict', 'conflict' );
				}
				if ( null === $root_identity ) {
					$root_identity = $before_listing['root_stat'];
				}
				$names = $this->read_directory_names( $before_listing['path'] );
				if ( null === $names ) {
					return self::refusal( 'transient_failure', 'unavailable' );
				}
				$directory = $this->allowlist->resolve_directory( $this->mount_alias, $active['directory'] );
				if ( ! self::directory_accepted( $directory ) || ! self::same_root( $root_identity, $directory['root_stat'] ) || ! self::same_directory( $before_listing['directory_stat'], $directory['directory_stat'] ) || $before_listing['path'] !== $directory['path'] ) {
					return self::refusal( 'conflict', 'conflict' );
				}
				$directory_proofs[] = array(
					'locator'   => $active['directory'],
					'directory' => $directory,
				);
				if ( array() !== array_intersect( Free_Library_Local_Mount_Allowlist::NEXTCLOUD_MARKERS, $names ) ) {
					array_pop( $frames );
					$findings[] = $this->finding( $listing_key, 'nextcloud_data_directory' );
					$changed    = true;
					continue;
				}
				if ( self::MAX_DIRECTORY_ENTRIES < count( $names ) ) {
					return self::refusal( 'directory_limit' );
				}
				sort( $names, SORT_STRING );
				// The folders above are kept only while all together are no more than one may be. They are listed again.
				if ( self::MAX_DIRECTORY_ENTRIES < array_sum( array_map( static fn( array $kept ): int => count( $kept['names'] ), $listings ) ) + count( $names ) ) {
					$listings = array();
				}
				// One listing serves the whole page; the next page lists again.
				$listings[ $listing_key ] = array(
					'names'     => $names,
					'directory' => $directory,
				);
			}
			$directory = $listings[ $listing_key ]['directory'];
			$name      = self::next_name( $listings[ $listing_key ]['names'], $active['after_name_b64url'] );
			if ( null === $name ) {
				array_pop( $frames );
				unset( $listings[ $listing_key ] );
				$changed = true;
				continue;
			}
			if ( self::MAX_AFTER_NAME_BYTES < strlen( $name ) ) {
				return self::refusal( 'entry_name_limit' );
			}
			$locator        = null === $active['directory'] ? $name : $active['directory'] . '/' . $name;
			$classification = self::preflight_finding( $name, $locator );
			if ( null !== $classification ) {
				$this->advance_frame( $frames, $active_index, $name );
				$findings[] = $this->finding( $locator, $classification );
				$changed    = true;
				continue;
			}

			$child_path = $directory['path'] . '/' . $name;
			$child_stat = $this->fresh_lstat( $child_path );
			if ( ! is_array( $child_stat ) ) {
				$proof = $this->prove_parent( $active['directory'], $directory, $root_identity );
				if ( null === $proof ) {
					return self::refusal( 'conflict', 'conflict' );
				}
				$this->advance_frame( $frames, $active_index, $name );
				$findings[] = $this->finding( $locator, 'vanished' );
				$changed    = true;
				continue;
			}
			$node_proofs[] = array(
				'path' => $child_path,
				'stat' => $child_stat,
			);
			if ( self::is_link_stat( $child_stat ) ) {
				if ( ! $this->stable_child_and_parent( $child_path, $child_stat, $active['directory'], $directory, $root_identity ) ) {
					return self::refusal( 'conflict', 'conflict' );
				}
				$this->advance_frame( $frames, $active_index, $name );
				$findings[] = $this->finding( $locator, 'symlink' );
				$changed    = true;
				continue;
			}
			if ( self::is_directory_stat( $child_stat ) ) {
				$child = $this->allowlist->resolve_directory( $this->mount_alias, $locator );
				if ( self::directory_accepted( $child ) && $this->same_root( $root_identity, $child['root_stat'] ) && $this->same_directory( $child_stat, $child['directory_stat'] ) && null !== $this->prove_parent( $active['directory'], $directory, $root_identity ) ) {
					if ( self::MAX_CURSOR_FRAMES <= count( $frames ) ) {
						return self::refusal( 'traversal_depth_limit' );
					}
					$this->advance_frame( $frames, $active_index, $name );
					$frames[] = array(
						'directory'         => $locator,
						'after_name_b64url' => null,
					);
					$changed  = true;
					continue;
				}
				if ( 'not_found' === ( $child['reason_code'] ?? null ) && null !== $this->prove_parent( $active['directory'], $directory, $root_identity ) ) {
					$this->advance_frame( $frames, $active_index, $name );
					$findings[] = $this->finding( $locator, 'vanished' );
					$changed    = true;
					continue;
				}
				if ( 'not_ready' === ( $child['reason_code'] ?? null ) && null !== $this->prove_parent( $active['directory'], $directory, $root_identity ) ) {
					$this->advance_frame( $frames, $active_index, $name );
					$findings[] = $this->finding( $locator, 'unreadable' );
					$changed    = true;
					continue;
				}
				return self::refusal( 'conflict', 'conflict' );
			}
			if ( ! self::is_regular_stat( $child_stat ) ) {
				if ( ! $this->stable_child_and_parent( $child_path, $child_stat, $active['directory'], $directory, $root_identity ) ) {
					return self::refusal( 'conflict', 'conflict' );
				}
				$this->advance_frame( $frames, $active_index, $name );
				$findings[] = $this->finding( $locator, 'not_regular_file' );
				$changed    = true;
				continue;
			}

			$file = $this->allowlist->resolve_file( $this->mount_alias, $locator );
			if ( 'ok' === ( $file['state'] ?? null ) && is_array( $file['leaf_stat'] ?? null ) && $this->same_file( $child_stat, $file['leaf_stat'] ) && $this->same_root( $root_identity, $file['root_stat'] ?? null ) && null !== $this->prove_parent( $active['directory'], $directory, $root_identity ) ) {
				$observation = self::observation( $locator, $file['leaf_stat'] );
				if ( null === $observation ) {
					return self::refusal( 'transient_failure', 'unavailable' );
				}
				$this->advance_frame( $frames, $active_index, $name );
				$observations[] = $observation;
				$changed        = true;
				continue;
			}
			if ( 'not_found' === ( $file['reason_code'] ?? null ) && null !== $this->prove_parent( $active['directory'], $directory, $root_identity ) ) {
				$this->advance_frame( $frames, $active_index, $name );
				$findings[] = $this->finding( $locator, 'vanished' );
				$changed    = true;
				continue;
			}
			if ( 'not_ready' === ( $file['reason_code'] ?? null ) && null !== $this->prove_parent( $active['directory'], $directory, $root_identity ) ) {
				$this->advance_frame( $frames, $active_index, $name );
				$findings[] = $this->finding( $locator, 'unreadable' );
				$changed    = true;
				continue;
			}
			return self::refusal( 'conflict', 'conflict' );
		}

		return array(
			'frames'       => $frames,
			'observations' => $observations,
			'findings'     => $findings,
			'changed'      => $changed,
			// Every directory and file is looked at once more just before the page is written.
			'holds'        => fn(): bool => $this->proofs_hold( $root_identity, $directory_proofs, $node_proofs ),
		);
	}

	/**
	 * Admit raw stat cells and construct the regular-file observation.
	 *
	 * @param string                 $locator Internally selected locator from an admitted frame or name.
	 * @param array<array-key,mixed> $stat Raw filesystem stat cells to admit.
	 * @return array{source_locator:string,media_type:string,size_bytes:int,modified_at:string,etag_fingerprint:string,checksum_algorithm:null,checksum_fingerprint:null}|null
	 */
	private static function observation( string $locator, array $stat ): ?array {
		if ( ! self::valid_file_stat( $stat ) || $stat['size'] > 9007199254740991 || $stat['mtime'] < 0 ) {
			return null;
		}
		$modified_at = gmdate( 'Y-m-d H:i:s', $stat['mtime'] );
		if ( ! self::valid_timestamp( $modified_at ) ) {
			return null;
		}
		$fingerprint = self::stat_fingerprint( $stat );
		if ( null === $fingerprint ) {
			return null;
		}
		return self::observed( $locator, $stat['size'], $modified_at, $fingerprint );
	}

	/**
	 * Fingerprint the stat cells that identify one version of a file.
	 *
	 * A scan records it, and whoever reads the file later compares it. The device
	 * number is left out: a network or stacked file system is given a new one at
	 * each mount.
	 *
	 * @param mixed $stat Native stat result of a regular file.
	 * @return string|null Lower-case SHA-256, or null when the cells are unusable.
	 */
	public static function stat_fingerprint( $stat ): ?string {
		if ( ! self::valid_file_stat( $stat ) ) {
			return null;
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode(
			array(
				'ino'   => $stat['ino'],
				'mode'  => $stat['mode'],
				'size'  => $stat['size'],
				'mtime' => $stat['mtime'],
			)
		);
		return 'accepted' === ( $encoded['state'] ?? null ) && is_string( $encoded['fingerprint'] ?? null ) ? $encoded['fingerprint'] : null;
	}

	/**
	 * Admit a raw allowlist result and its directory identity cells.
	 *
	 * @param mixed $directory Raw allowlist directory result to admit.
	 */
	private static function directory_accepted( $directory ): bool {
		return is_array( $directory ) && 'ok' === ( $directory['state'] ?? null ) && 'accepted' === ( $directory['reason_code'] ?? null ) && is_string( $directory['path'] ?? null ) && is_array( $directory['root_stat'] ?? null ) && is_array( $directory['directory_stat'] ?? null ) && self::valid_directory_stat( $directory['root_stat'] ) && self::valid_directory_stat( $directory['directory_stat'] );
	}

	/**
	 * Compare the retained root identity with current candidate evidence.
	 *
	 * @param mixed $baseline Retained root identity, or null before the first resolution.
	 * @param mixed $candidate Current raw root identity to compare.
	 */
	private function same_root( $baseline, $candidate ): bool {
		return null === $baseline || ( is_array( $candidate ) && self::same_directory( $baseline, $candidate ) );
	}

	/**
	 * Admit and compare the two raw directory identities.
	 *
	 * @param mixed $left Raw identity evidence.
	 * @param mixed $right Raw identity evidence.
	 */
	private static function same_directory( $left, $right ): bool {
		return self::valid_directory_stat( $left ) && self::valid_directory_stat( $right ) && $left['dev'] === $right['dev'] && $left['ino'] === $right['ino'] && $left['mode'] === $right['mode'];
	}

	/**
	 * Admit and compare the two raw regular-file identities.
	 *
	 * @param mixed $left Raw identity evidence.
	 * @param mixed $right Raw identity evidence.
	 */
	private static function same_file( $left, $right ): bool {
		return self::valid_file_stat( $left ) && self::valid_file_stat( $right ) && $left['dev'] === $right['dev'] && $left['ino'] === $right['ino'] && $left['mode'] === $right['mode'] && $left['size'] === $right['size'] && $left['mtime'] === $right['mtime'];
	}

	/**
	 * Reprove the internally retained parent directory and root identity.
	 *
	 * @param string|null            $locator Internally selected locator from an admitted frame or name.
	 * @param array<string,mixed>    $before Previously retained identity or directory evidence.
	 * @param array<array-key,mixed> $root_identity Internally retained root stat cells.
	 * @return array<string,mixed>|null
	 */
	private function prove_parent( $locator, array $before, array $root_identity ) {
		$after = $this->allowlist->resolve_directory( $this->mount_alias, $locator );
		return self::directory_accepted( $after ) && $this->same_root( $root_identity, $after['root_stat'] ) && self::same_directory( $before['directory_stat'], $after['directory_stat'] ) && $before['path'] === $after['path'] ? $after : null;
	}

	/**
	 * Reprove the retained child and its internally selected parent.
	 *
	 * @param string                 $path Internally selected native path.
	 * @param array<array-key,mixed> $before Previously retained identity or directory evidence.
	 * @param string|null            $parent_locator Internally selected parent locator from an admitted frame.
	 * @param array<string,mixed>    $parent_directory Previously accepted parent directory evidence.
	 * @param array<array-key,mixed> $root_identity Internally retained root stat cells.
	 */
	private function stable_child_and_parent( string $path, array $before, $parent_locator, array $parent_directory, array $root_identity ): bool {
		$after = $this->fresh_lstat( $path );
		return is_array( $after ) && self::same_node( $before, $after ) && null !== $this->prove_parent( $parent_locator, $parent_directory, $root_identity );
	}

	/**
	 * Reprove every active/popped directory and every observed node immediately
	 * before the one mixed-page write. Paths stay only in this stack frame.
	 *
	 * @param array<array-key,mixed>         $root_identity Internally retained root stat cells.
	 * @param array<int,array<string,mixed>> $directory_proofs Internally captured locator and directory records.
	 * @param array<int,array<string,mixed>> $node_proofs Internally captured path and raw stat records.
	 */
	private function proofs_hold( array $root_identity, array $directory_proofs, array $node_proofs ): bool {
		foreach ( $directory_proofs as $proof ) {
			if ( ! array_key_exists( 'locator', $proof ) || ! array_key_exists( 'directory', $proof ) ) {
				return false;
			}
			$after = $this->allowlist->resolve_directory( $this->mount_alias, $proof['locator'] );
			if ( ! self::directory_accepted( $after ) || ! $this->same_root( $root_identity, $after['root_stat'] ) || ! self::directory_accepted( $proof['directory'] ) || ! self::same_directory( $proof['directory']['directory_stat'], $after['directory_stat'] ) || $proof['directory']['path'] !== $after['path'] ) {
				return false;
			}
		}
		foreach ( $node_proofs as $proof ) {
			if ( ! is_string( $proof['path'] ?? null ) || ! is_array( $proof['stat'] ?? null ) || ! self::same_node( $proof['stat'], $this->fresh_lstat( $proof['path'] ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Admit and compare the raw identity cells for one filesystem node.
	 *
	 * @param mixed $left Raw identity evidence.
	 * @param mixed $right Raw identity evidence.
	 */
	private static function same_node( $left, $right ): bool {
		foreach ( array( 'dev', 'ino', 'mode', 'size', 'mtime' ) as $field ) {
			if ( ! is_array( $left ) || ! is_array( $right ) || ! isset( $left[ $field ], $right[ $field ] ) || ! is_int( $left[ $field ] ) || ! is_int( $right[ $field ] ) || $left[ $field ] !== $right[ $field ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Collect individually admitted names and always close the admitted handle.
	 *
	 * @param string $path Internally selected native path.
	 * @return array<int,string>|null
	 */
	private function read_directory_names( string $path ): ?array {
		$this->call( 'clearstatcache', true, $path );
		$handle = $this->call( 'opendir', $path );
		if ( ! is_resource( $handle ) && ! is_object( $handle ) ) {
			return null;
		}
		$names = array();
		try {
			while ( true ) {
				$name = $this->call( 'readdir', $handle );
				if ( false === $name ) {
					break;
				}
				if ( ! is_string( $name ) ) {
					return null;
				}
				if ( '.' === $name || '..' === $name ) {
					continue;
				}
				$names[] = $name;
				if ( self::MAX_DIRECTORY_ENTRIES < count( $names ) ) {
					return $names;
				}
			}
		} finally {
			$this->call( 'closedir', $handle );
		}
		return $names;
	}

	/**
	 * Clear stat cache and return the raw filesystem callback observation.
	 *
	 * @param string $path Internally selected native path.
	 * @return mixed
	 */
	private function fresh_lstat( string $path ) {
		$this->call( 'clearstatcache', true, $path );
		return $this->call( 'lstat', $path );
	}

	/**
	 * Return the raw filesystem callback response, or false when it throws.
	 *
	 * @param string $name Selected filesystem callback key.
	 * @param mixed  ...$arguments Raw native-call arguments.
	 * @return mixed
	 */
	private function call( string $name, ...$arguments ) {
		try {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Native probes are redacted at this boundary.
			return @call_user_func_array( $this->filesystem[ $name ], $arguments );
		} catch ( Throwable $exception ) {
			return false;
		}
	}

	/**
	 * Admit raw integer identity cells for a directory.
	 *
	 * @param mixed $stat Raw filesystem stat cells to admit.
	 */
	private static function valid_directory_stat( $stat ): bool {
		return is_array( $stat ) && isset( $stat['dev'], $stat['ino'], $stat['mode'] ) && is_int( $stat['dev'] ) && is_int( $stat['ino'] ) && is_int( $stat['mode'] ) && 0040000 === ( $stat['mode'] & 0170000 );
	}

	/**
	 * Admit raw integer identity cells for a regular file.
	 *
	 * @param mixed $stat Raw filesystem stat cells to admit.
	 */
	private static function valid_file_stat( $stat ): bool {
		return is_array( $stat ) && isset( $stat['dev'], $stat['ino'], $stat['mode'], $stat['size'], $stat['mtime'] ) && is_int( $stat['dev'] ) && is_int( $stat['ino'] ) && is_int( $stat['mode'] ) && is_int( $stat['size'] ) && is_int( $stat['mtime'] ) && 0100000 === ( $stat['mode'] & 0170000 ) && $stat['size'] >= 0;
	}

	/**
	 * Inspect the raw mode cell for a symbolic link.
	 *
	 * @param mixed $stat Raw filesystem stat cells to admit.
	 */
	private static function is_link_stat( $stat ): bool {
		return is_array( $stat ) && isset( $stat['mode'] ) && is_int( $stat['mode'] ) && 0120000 === ( $stat['mode'] & 0170000 ); }

	/**
	 * Check the raw directory stat admission.
	 *
	 * @param mixed $stat Raw filesystem stat cells to admit.
	 */
	private static function is_directory_stat( $stat ): bool {
		return self::valid_directory_stat( $stat ); }

	/**
	 * Check the raw regular-file stat admission.
	 *
	 * @param mixed $stat Raw filesystem stat cells to admit.
	 */
	private static function is_regular_stat( $stat ): bool {
		return self::valid_file_stat( $stat ); }

	/**
	 * Validate the raw administrator mount alias.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_alias( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-z][a-z0-9_-]{0,62}$/D', $value ); }
}

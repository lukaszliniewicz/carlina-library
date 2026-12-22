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

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist' ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

/**
 * Enumerate bounded local discovery pages using retained directory/node proofs.
 */
final class Free_Library_Local_Mount_Scan_Enumerator {
	const SCHEMA_VERSION             = 1;
	const TRAVERSAL_CONTRACT_VERSION = 2;
	const CURSOR_SCHEMA_VERSION      = 2;
	const MAX_PAGE_SIZE              = 100;
	const MAX_DIRECTORY_ENTRIES      = 16384;
	const MAX_DIRECTORY_VISITS       = 32;
	const MAX_CURSOR_FRAMES          = 64;
	const MAX_AFTER_NAME_BYTES       = 4096;
	const FINDING_ENTRY_DOMAIN       = 'free-library/source-scan-finding-entry/v1';
	const FINDING_EVIDENCE_DOMAIN    = 'free-library/source-scan-finding-evidence/v1';

	/**
	 * Selected source identity.
	 *
	 * @var string
	 */
	private $source_uuid;
	/**
	 * Selected source configuration generation.
	 *
	 * @var int
	 */
	private $configuration_generation;
	/**
	 * Administrator allowlisted local-mount alias.
	 *
	 * @var string
	 */
	private $mount_alias;
	/**
	 * Optional folder locator beneath the mount root, or null for the whole root.
	 *
	 * @var string|null
	 */
	private $folder;
	/**
	 * Canonical local-mount resolver.
	 *
	 * @var Free_Library_Local_Mount_Allowlist
	 */
	private $allowlist;
	/**
	 * Generic scan-store object whose responses require admission.
	 *
	 * @var object
	 */
	private $scan_store;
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
		if ( ! self::valid_uuid( $source_uuid ) || ! self::positive( $configuration_generation ) || ! self::valid_alias( $mount_alias ) || ( null !== $folder && ! Free_Library_Local_Mount_Allowlist::valid_locator( $folder ) ) || ! method_exists( $scan_store, 'inspect_session' ) || ! method_exists( $scan_store, 'load_cursor' ) || ! method_exists( $scan_store, 'apply_discovery_page' ) ) {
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
		$this->source_uuid              = $source_uuid;
		$this->configuration_generation = $configuration_generation;
		$this->mount_alias              = $mount_alias;
		$this->folder                   = $folder;
		$this->allowlist                = $allowlist;
		$this->scan_store               = $scan_store;
		$this->filesystem               = $defaults;
	}

	/**
	 * Encode and fingerprint the fixed bounded traversal policy.
	 *
	 * A folder traversal names its base folder, so a session made for one folder
	 * cannot be continued for another.
	 *
	 * @param string|null $folder Optional base folder locator.
	 * @return string
	 * @throws LogicException When the fixed traversal policy cannot be canonically encoded.
	 */
	public static function traversal_policy_fingerprint( ?string $folder = null ): string {
		if ( null !== $folder && ! Free_Library_Local_Mount_Allowlist::valid_locator( $folder ) ) {
			throw new InvalidArgumentException( 'Invalid local mount traversal folder.' );
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( self::traversal_policy( $folder ) );
		if ( 'accepted' !== ( $encoded['state'] ?? null ) || ! is_string( $encoded['fingerprint'] ?? null ) ) {
			throw new LogicException( 'Local mount traversal policy is not canonical.' );
		}
		return $encoded['fingerprint'];
	}

	/**
	 * Construct the initial traversal cursor.
	 *
	 * @param string|null $folder Optional base folder locator.
	 * @return array{schema_version:int,ordering:string,frames:list<array{directory:string|null,after_name_b64url:null}>}
	 */
	public static function initial_cursor( ?string $folder = null ): array {
		if ( null !== $folder && ! Free_Library_Local_Mount_Allowlist::valid_locator( $folder ) ) {
			throw new InvalidArgumentException( 'Invalid local mount traversal folder.' );
		}
		return array(
			'schema_version' => self::CURSOR_SCHEMA_VERSION,
			'ordering'       => 'bytewise-v1',
			'frames'         => array(
				array(
					'directory'         => $folder,
					'after_name_b64url' => null,
				),
			),
		);
	}

	/**
	 * Enumerate one private, bounded DFS page and return a redacted scan result.
	 *
	 * @param array<array-key,mixed> $request Raw request fields admitted by the owning operation.
	 * @return array<string,mixed>
	 */
	public function enumerate_page( array $request ): array {
		if ( ! self::valid_request( $request ) ) {
			return self::failure( 'invalid_request' );
		}
		$inspection = $this->store_call(
			'inspect_session',
			array(
				'schema_version' => self::SCHEMA_VERSION,
				'scan_ref'       => $request['scan_ref'],
			)
		);
		if ( ! self::valid_store_result( $inspection ) || 'ok' !== $inspection['state'] ) {
			return self::store_failure_or_conflict( $inspection );
		}
		if ( ! $this->session_matches( $inspection['session'] ?? null, $request ) ) {
			return self::failure( 'conflict', 'conflict' );
		}
		$session = $inspection['session'];
		$loaded  = $this->store_call(
			'load_cursor',
			array(
				'schema_version'     => self::SCHEMA_VERSION,
				'scan_ref'           => $request['scan_ref'],
				'revision'           => $request['expected_revision'],
				'cursor_fingerprint' => $request['expected_cursor_fingerprint'],
			)
		);
		if ( ! is_array( $loaded ) || 'ok' !== ( $loaded['state'] ?? null ) || ! is_array( $loaded['cursor'] ?? null ) || ! is_string( $loaded['cursor_fingerprint'] ?? null ) || ! hash_equals( $request['expected_cursor_fingerprint'], $loaded['cursor_fingerprint'] ) || ! $this->valid_cursor( $loaded['cursor'] ) ) {
			return self::store_failure_or_conflict( $loaded );
		}

		$frames           = $loaded['cursor']['frames'];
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
					return self::failure( 'conflict', 'conflict' );
				}
				$root_identity = $root['root_stat'];
				$frames        = array_slice( $frames, 0, $index );
				$findings[]    = $this->finding( $frame['directory'], 'nextcloud_data_directory' );
				$changed       = true;
				break;
			}
		}

		while ( count( $observations ) + count( $findings ) < $request['limit'] ) {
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
					return self::failure( 'conflict', 'conflict' );
				}
				if ( null === $root_identity ) {
					$root_identity = $before_listing['root_stat'];
				}
				$names = $this->read_directory_names( $before_listing['path'] );
				if ( null === $names ) {
					return self::failure( 'transient_failure', 'unavailable' );
				}
				$directory = $this->allowlist->resolve_directory( $this->mount_alias, $active['directory'] );
				if ( ! self::directory_accepted( $directory ) || ! self::same_root( $root_identity, $directory['root_stat'] ) || ! self::same_directory( $before_listing['directory_stat'], $directory['directory_stat'] ) || $before_listing['path'] !== $directory['path'] ) {
					return self::failure( 'conflict', 'conflict' );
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
					return self::failure( 'directory_limit' );
				}
				sort( $names, SORT_STRING );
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
				return self::failure( 'entry_name_limit' );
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
					return self::failure( 'conflict', 'conflict' );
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
					return self::failure( 'conflict', 'conflict' );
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
						return self::failure( 'traversal_depth_limit' );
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
				return self::failure( 'conflict', 'conflict' );
			}
			if ( ! self::is_regular_stat( $child_stat ) ) {
				if ( ! $this->stable_child_and_parent( $child_path, $child_stat, $active['directory'], $directory, $root_identity ) ) {
					return self::failure( 'conflict', 'conflict' );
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
					return self::failure( 'transient_failure', 'unavailable' );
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
			return self::failure( 'conflict', 'conflict' );
		}

		if ( ! $changed ) {
			return self::failure( 'conflict', 'conflict' );
		}
		if ( ! $this->proofs_hold( $root_identity, $directory_proofs, $node_proofs ) ) {
			return self::failure( 'conflict', 'conflict' );
		}
		$next_cursor = array(
			'schema_version' => self::CURSOR_SCHEMA_VERSION,
			'ordering'       => 'bytewise-v1',
			'frames'         => $frames,
		);
		$result      = $this->store_call(
			'apply_discovery_page',
			array(
				'schema_version'              => self::SCHEMA_VERSION,
				'scan_ref'                    => $request['scan_ref'],
				'expected_revision'           => $request['expected_revision'],
				'expected_cursor_fingerprint' => $request['expected_cursor_fingerprint'],
				'expected_counts'             => $session['counts'],
				'next_cursor'                 => $next_cursor,
				'observations'                => $observations,
				'findings'                    => $findings,
				'actor'                       => $request['actor'],
			)
		);
		if ( ! self::valid_store_result( $result ) ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		if ( 'ok' !== $result['state'] ) {
			return self::sanitize_store_result( $result );
		}
		return $this->apply_result_matches( $result['session'], $session, $request, $next_cursor, count( $observations ), count( $findings ) ) ? self::sanitize_store_result( $result ) : self::failure( 'transient_failure', 'unavailable' );
	}

	/**
	 * Describe the fixed traversal limits and discovery policy.
	 *
	 * @param string|null $folder Optional base folder locator.
	 * @return array<string,mixed>
	 */
	private static function traversal_policy( ?string $folder = null ): array {
		$policy = array(
			'schema_version'             => self::SCHEMA_VERSION,
			'traversal_contract_version' => self::TRAVERSAL_CONTRACT_VERSION,
			'cursor_schema_version'      => self::CURSOR_SCHEMA_VERSION,
			'ordering'                   => 'bytewise-v1',
			'max_page_entries'           => self::MAX_PAGE_SIZE,
			'max_directory_entries'      => self::MAX_DIRECTORY_ENTRIES,
			'max_directory_visits'       => self::MAX_DIRECTORY_VISITS,
			'max_cursor_frames'          => self::MAX_CURSOR_FRAMES,
			'max_after_name_bytes'       => self::MAX_AFTER_NAME_BYTES,
			'symlink_policy'             => 'reject',
			'observation_kind'           => 'regular-file-stat-v1',
			'finding_reasons'            => array( 'invalid_utf8', 'component_too_long', 'locator_too_long', 'unsafe_locator', 'vanished', 'symlink', 'not_regular_file', 'unreadable', 'nextcloud_data_directory' ),
		);
		if ( null !== $folder ) {
			$policy['base_folder'] = $folder;
		}
		return $policy;
	}

	/**
	 * Admit the exact raw enumeration request.
	 *
	 * @param array<array-key,mixed> $request Raw request fields admitted by the owning operation.
	 */
	private static function valid_request( array $request ): bool {
		return array_keys( $request ) === array( 'schema_version', 'scan_ref', 'expected_revision', 'expected_cursor_fingerprint', 'actor', 'limit' ) && self::SCHEMA_VERSION === ( $request['schema_version'] ?? null ) && self::valid_scan_ref( $request['scan_ref'] ?? null ) && self::positive( $request['expected_revision'] ?? null ) && self::valid_fingerprint( $request['expected_cursor_fingerprint'] ?? null ) && self::positive( $request['actor'] ?? null ) && is_int( $request['limit'] ?? null ) && $request['limit'] >= 1 && $request['limit'] <= self::MAX_PAGE_SIZE;
	}

	/**
	 * Check a raw store descriptor against the selected source and request.
	 *
	 * @param mixed               $session Raw store session descriptor to admit.
	 * @param array<string,mixed> $request Raw request fields admitted by the owning operation.
	 */
	private function session_matches( $session, array $request ): bool {
		return self::valid_session_descriptor( $session ) && self::TRAVERSAL_CONTRACT_VERSION === $session['traversal_contract_version'] && hash_equals( self::traversal_policy_fingerprint( $this->folder ), $session['traversal_policy_fingerprint'] ) && $session['scan_ref'] === $request['scan_ref'] && $this->source_uuid === $session['source_uuid'] && $this->configuration_generation === $session['source_configuration_generation'] && in_array( $session['lifecycle_state'], array( 'prepared', 'active' ), true ) && $request['expected_revision'] === $session['revision'] && hash_equals( $request['expected_cursor_fingerprint'], $session['cursor_fingerprint'] );
	}

	/**
	 * Prove that a successful store response is the exact postcondition of the
	 * command just submitted, rather than merely a valid unrelated descriptor.
	 *
	 * @param mixed               $candidate Raw candidate session descriptor to admit.
	 * @param array<string,mixed> $previous Previously admitted session descriptor.
	 * @param array<string,mixed> $request Raw request fields admitted by the owning operation.
	 * @param array<string,mixed> $next_cursor Internally constructed next cursor.
	 * @param int                 $observed_delta Constructed count of emitted observations.
	 * @param int                 $finding_delta Constructed count of emitted findings.
	 */
	private function apply_result_matches( $candidate, array $previous, array $request, array $next_cursor, int $observed_delta, int $finding_delta ): bool {
		if ( ! self::valid_session_descriptor( $candidate ) ) {
			return false;
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( $next_cursor );
		if ( 'accepted' !== ( $encoded['state'] ?? null ) || ! is_string( $encoded['fingerprint'] ?? null ) ) {
			return false;
		}
		return 'active' === $candidate['lifecycle_state']
			&& $candidate['scan_ref'] === $previous['scan_ref']
			&& $candidate['source_uuid'] === $previous['source_uuid']
			&& $candidate['source_configuration_generation'] === $previous['source_configuration_generation']
			&& $candidate['traversal_contract_version'] === $previous['traversal_contract_version']
			&& hash_equals( $candidate['traversal_policy_fingerprint'], $previous['traversal_policy_fingerprint'] )
			&& $candidate['revision'] === $previous['revision'] + 1
			&& hash_equals( $candidate['cursor_fingerprint'], $encoded['fingerprint'] )
			&& $candidate['counts']['examined_count'] === $previous['counts']['examined_count'] + $observed_delta + $finding_delta
			&& $candidate['counts']['observed_count'] === $previous['counts']['observed_count'] + $observed_delta
			&& $candidate['counts']['finding_count'] === $previous['counts']['finding_count'] + $finding_delta
			&& $candidate['created_by'] === $previous['created_by']
			&& $candidate['created_at'] === $previous['created_at']
			&& $candidate['updated_by'] === $request['actor']
			&& $candidate['updated_at'] >= $previous['updated_at']
			&& null === $candidate['completed_at'];
	}

	/**
	 * Admit the exact store envelope and its session descriptor.
	 *
	 * A success envelope has four keys; a failure envelope also carries
	 * active_scan_ref (the holding scan for scan_in_progress, otherwise null).
	 *
	 * @param mixed $result Raw store result to admit.
	 */
	private static function valid_store_result( $result ): bool {
		if ( ! is_array( $result ) || self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) ) {
			return false;
		}
		if ( 'ok' === ( $result['state'] ?? null ) ) {
			return array_keys( $result ) === array( 'schema_version', 'state', 'session', 'reason_code' ) && 'accepted' === $result['reason_code'] && self::valid_session_descriptor( $result['session'] );
		}
		if ( array_keys( $result ) !== array( 'schema_version', 'state', 'session', 'active_scan_ref', 'reason_code' ) || ! in_array( $result['state'], array( 'failed', 'unavailable', 'conflict' ), true ) || ! in_array( $result['reason_code'], array( 'invalid_request', 'not_ready', 'not_found', 'conflict', 'transient_failure', 'scan_in_progress', 'stale_session' ), true ) || null !== $result['session'] ) {
			return false;
		}
		if ( 'scan_in_progress' === $result['reason_code'] ) {
			return self::valid_scan_ref( $result['active_scan_ref'] );
		}
		return null === $result['active_scan_ref'];
	}

	/**
	 * Admit the raw session fields, counts and lifecycle consistency.
	 *
	 * @param mixed $session Raw store session descriptor to admit.
	 */
	private static function valid_session_descriptor( $session ): bool {
		$keys = array( 'scan_ref', 'source_uuid', 'source_configuration_generation', 'traversal_contract_version', 'traversal_policy_fingerprint', 'lifecycle_state', 'revision', 'cursor_fingerprint', 'counts', 'created_by', 'updated_by', 'created_at', 'updated_at', 'completed_at' );
		if ( ! is_array( $session ) || array_keys( $session ) !== $keys || ! self::valid_scan_ref( $session['scan_ref'] ) || ! self::valid_uuid( $session['source_uuid'] ) || ! self::positive( $session['source_configuration_generation'] ) || ! in_array( $session['traversal_contract_version'], array( 1, 2 ), true ) || ! self::valid_fingerprint( $session['traversal_policy_fingerprint'] ) || ! in_array( $session['lifecycle_state'], array( 'prepared', 'active', 'completed', 'failed' ), true ) || ! self::positive( $session['revision'] ) || ! self::valid_fingerprint( $session['cursor_fingerprint'] ) || ! self::valid_counts( $session['counts'] ) || ! self::positive( $session['created_by'] ) || ! self::positive( $session['updated_by'] ) || ! self::valid_timestamp( $session['created_at'] ) || ! self::valid_timestamp( $session['updated_at'] ) || $session['created_at'] > $session['updated_at'] ) {
			return false;
		}
		if ( 'prepared' === $session['lifecycle_state'] ) {
			return 1 === $session['revision'] && 0 === $session['counts']['examined_count'] && 0 === $session['counts']['observed_count'] && 0 === $session['counts']['finding_count'] && $session['created_by'] === $session['updated_by'] && $session['created_at'] === $session['updated_at'] && null === $session['completed_at'];
		}
		if ( 'active' === $session['lifecycle_state'] ) {
			return 2 <= $session['revision'] && null === $session['completed_at'];
		}
		return 3 <= $session['revision'] && self::valid_timestamp( $session['completed_at'] ) && $session['completed_at'] === $session['updated_at'];
	}

	/**
	 * Return an admitted redacted store result or the finite unavailable result.
	 *
	 * @param mixed $result Raw store result to admit.
	 * @return array<string,mixed>
	 */
	private static function store_failure_or_conflict( $result ): array {
		if ( self::valid_store_result( $result ) ) {
			return self::sanitize_store_result( $result );
		}
		return self::failure( 'transient_failure', 'unavailable' );
	}

	/**
	 * Project admitted store fields into the redacted result envelope.
	 *
	 * @param mixed $result Raw store result to admit.
	 * @return array<string,mixed>
	 */
	private static function sanitize_store_result( $result ): array {
		if ( ! self::valid_store_result( $result ) ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		if ( 'ok' === $result['state'] ) {
			return array(
				'schema_version' => $result['schema_version'],
				'state'          => $result['state'],
				'session'        => $result['session'],
				'reason_code'    => $result['reason_code'],
			);
		}
		return array(
			'schema_version'  => $result['schema_version'],
			'state'           => $result['state'],
			'session'         => null,
			'active_scan_ref' => $result['active_scan_ref'],
			'reason_code'     => $result['reason_code'],
		);
	}

	/**
	 * Admit the supplied cursor fields and each bounded frame.
	 *
	 * @param array<array-key,mixed> $cursor Cursor fields supplied for admission.
	 */
	private function valid_cursor( array $cursor ): bool {
		if ( ! self::exact_keys( $cursor, array( 'schema_version', 'ordering', 'frames' ) ) || self::CURSOR_SCHEMA_VERSION !== $cursor['schema_version'] || 'bytewise-v1' !== $cursor['ordering'] || ! is_array( $cursor['frames'] ) || count( $cursor['frames'] ) > self::MAX_CURSOR_FRAMES ) {
			return false;
		}
		foreach ( $cursor['frames'] as $index => $frame ) {
			if ( ! is_array( $frame ) || ! self::exact_keys( $frame, array( 'directory', 'after_name_b64url' ) ) || ! self::valid_after_name( $frame['after_name_b64url'] ) ) {
				return false;
			}
			if ( 0 === $index ) {
				if ( $frame['directory'] !== $this->folder ) {
					return false;
				}
				continue;
			}
			if ( ! Free_Library_Local_Mount_Allowlist::valid_locator( $frame['directory'] ) || ( null !== $this->folder && ! self::under_folder( $frame['directory'], $this->folder ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Compare exact key sets independently of canonical JSON key order.
	 *
	 * @param array<array-key,mixed> $value Candidate envelope.
	 * @param array<int,string>      $expected Expected keys.
	 * @return bool
	 */
	private static function exact_keys( array $value, array $expected ): bool {
		$keys = array_keys( $value );
		sort( $keys, SORT_STRING );
		sort( $expected, SORT_STRING );
		return $keys === $expected;
	}

	/**
	 * Check whether a locator lies strictly beneath a base folder.
	 *
	 * @param string $locator Candidate root-relative locator.
	 * @param string $folder  Base folder locator.
	 * @return bool
	 */
	private static function under_folder( string $locator, string $folder ): bool {
		return 0 === strpos( $locator, $folder . '/' ) && strlen( $locator ) > strlen( $folder ) + 1;
	}

	/**
	 * Validate the raw nullable bytewise continuation name.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_after_name( $value ): bool {
		if ( null === $value ) {
			return true;
		}
		if ( ! is_string( $value ) || '' === $value || 1 !== preg_match( '/^[A-Za-z0-9_-]+$/D', $value ) || false !== strpos( $value, '=' ) ) {
			return false;
		}
		$decoded = base64_decode( strtr( $value . str_repeat( '=', ( 4 - strlen( $value ) % 4 ) % 4 ), '-_', '+/' ), true );
		return is_string( $decoded ) && strlen( $decoded ) >= 1 && strlen( $decoded ) <= self::MAX_AFTER_NAME_BYTES && rtrim( strtr( base64_encode( $decoded ), '+/', '-_' ), '=' ) === $value;
	}

	/**
	 * Select the first admitted name after the decoded continuation.
	 *
	 * @param array<int,string> $names Individually admitted directory names.
	 * @param string|null       $after Internally admitted nullable continuation encoding.
	 */
	private static function next_name( array $names, $after ): ?string {
		$after = null === $after ? null : base64_decode( strtr( $after . str_repeat( '=', ( 4 - strlen( $after ) % 4 ) % 4 ), '-_', '+/' ), true );
		if ( null !== $after && ! is_string( $after ) ) {
			return null;
		}
		$low  = 0;
		$high = null === $after ? 0 : count( $names );
		while ( $low < $high ) {
			$middle = intdiv( $low + $high, 2 );
			if ( 0 < strcmp( $names[ $middle ], $after ) ) {
				$high = $middle;
			} else {
				$low = $middle + 1;
			}
		}
		return $names[ $low ] ?? null;
	}

	/**
	 * Advance the selected internally retained frame past an admitted name.
	 *
	 * @param array<array-key,array<string,mixed>> $frames Internally retained cursor frames.
	 * @param int                                  $index Selected frame index.
	 * @param string                               $name Individually admitted directory name.
	 */
	private function advance_frame( array &$frames, int $index, string $name ): void {
		$frames[ $index ]['after_name_b64url'] = rtrim( strtr( base64_encode( $name ), '+/', '-_' ), '=' );
	}

	/**
	 * Classify an admitted directory name before filesystem resolution.
	 *
	 * @param string $name Individually admitted directory name.
	 * @param string $locator Internally selected locator from an admitted frame or name.
	 * @return string|null
	 */
	private static function preflight_finding( string $name, string $locator ): ?string {
		if ( ! self::valid_utf8( $name ) ) {
			return 'invalid_utf8';
		}
		if ( Free_Library_Local_Mount_Allowlist::MAX_COMPONENT_BYTES < strlen( $name ) ) {
			return 'component_too_long';
		}
		if ( Free_Library_Local_Mount_Allowlist::MAX_LOCATOR_BYTES < strlen( $locator ) ) {
			return 'locator_too_long';
		}
		return Free_Library_Local_Mount_Allowlist::valid_locator( $locator ) ? null : 'unsafe_locator';
	}

	/**
	 * Construct domain-separated finding evidence without exposing its locator.
	 *
	 * @param string $locator Internally selected locator from an admitted frame or name.
	 * @param string $reason Selected finite finding reason.
	 * @return array{entry_fingerprint:string,evidence_fingerprint:string,reason_code:string}
	 */
	private function finding( string $locator, string $reason ): array {
		$entry = hash( 'sha256', self::FINDING_ENTRY_DOMAIN . "\0" . $this->source_uuid . "\0" . (string) $this->configuration_generation . "\0" . (string) strlen( $locator ) . "\0" . $locator );
		return array(
			'entry_fingerprint'    => $entry,
			'evidence_fingerprint' => hash( 'sha256', self::FINDING_EVIDENCE_DOMAIN . "\0" . $entry . "\0" . $reason ),
			'reason_code'          => $reason,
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
		return array(
			'source_locator'       => $locator,
			'media_type'           => 'application/octet-stream',
			'size_bytes'           => $stat['size'],
			'modified_at'          => $modified_at,
			'etag_fingerprint'     => $fingerprint,
			'checksum_algorithm'   => null,
			'checksum_fingerprint' => null,
		);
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
	 * Return the raw store response, or null when the call throws.
	 *
	 * @param string              $method Selected store method.
	 * @param array<string,mixed> $request Raw request fields admitted by the owning operation.
	 * @return mixed
	 */
	private function store_call( string $method, array $request ) {
		try {
			return $this->scan_store->{$method}( $request );
		} catch ( Throwable $exception ) {
			return null;
		}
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
	 * Validate the raw lowercase source UUID.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && strtolower( $value ) === $value && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value ); }
	/**
	 * Validate the raw administrator mount alias.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_alias( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-z][a-z0-9_-]{0,62}$/D', $value ); }
	/**
	 * Validate the raw bounded scan reference.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_scan_ref( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 191 && 1 === preg_match( '/^scan_v1_[A-Za-z0-9_-]{8,183}$/D', $value ); }
	/**
	 * Validate the raw SHA-256 fingerprint.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value ); }
	/**
	 * Validate the raw positive bounded integer.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function positive( $value ): bool {
		return is_int( $value ) && $value >= 1 && $value <= 9007199254740991; }
	/**
	 * Validate raw count fields and their exact total.
	 *
	 * @param mixed $counts Raw count fields to admit.
	 */
	private static function valid_counts( $counts ): bool {
		return is_array( $counts ) && array_keys( $counts ) === array( 'examined_count', 'observed_count', 'finding_count' ) && is_int( $counts['examined_count'] ) && is_int( $counts['observed_count'] ) && is_int( $counts['finding_count'] ) && $counts['examined_count'] >= 0 && $counts['observed_count'] >= 0 && $counts['finding_count'] >= 0 && $counts['examined_count'] <= 9007199254740991 && $counts['observed_count'] <= 9007199254740991 && $counts['finding_count'] <= 9007199254740991 && $counts['examined_count'] === $counts['observed_count'] + $counts['finding_count']; }
	/**
	 * Check the supplied string for valid UTF-8.
	 *
	 * @param string $value Raw value to validate.
	 */
	private static function valid_utf8( string $value ): bool {
		return function_exists( 'mb_check_encoding' ) ? mb_check_encoding( $value, 'UTF-8' ) : 1 === preg_match( '//u', $value ); }
	/**
	 * Validate the raw UTC SQL timestamp without normalization.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return false; }
		$date   = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		$errors = DateTimeImmutable::getLastErrors();
		return false !== $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( 'Y-m-d H:i:s' ) === $value;
	}

	/**
	 * Construct a finite redacted failure without a session payload.
	 *
	 * @param string $reason Selected finite finding reason.
	 * @param string $state State.
	 * @return array{schema_version:int,state:'failed'|'unavailable'|'conflict',session:null,active_scan_ref:null,reason_code:string}
	 */
	private static function failure( string $reason, string $state = 'failed' ): array {
		return array(
			'schema_version'  => self::SCHEMA_VERSION,
			'state'           => in_array( $state, array( 'failed', 'unavailable', 'conflict' ), true ) ? $state : 'failed',
			'session'         => null,
			'active_scan_ref' => null,
			'reason_code'     => in_array( $reason, array( 'invalid_request', 'not_ready', 'conflict', 'transient_failure', 'directory_limit', 'traversal_depth_limit', 'entry_name_limit' ), true ) ? $reason : 'transient_failure',
		);
	}
}

<?php
/**
 * Detached consumer for one ready Linux/SQLite ordered spool.
 *
 * This declaration intentionally owns neither spool lifecycle nor scan-session
 * lifecycle.  A trusted composition supplies a prepared v3 session and a
 * ready spool, and this class classifies one bounded page of direct children.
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
if ( ! class_exists( 'Free_Library_Local_Mount_Spool_Binding' ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-spool-binding.php';
}
if ( ! class_exists( 'Free_Library_Source_Scan_Spool_Store' ) ) {
	require_once __DIR__ . '/class-free-library-source-scan-spool-store.php';
}

/**
 * Consumes ready-spool pages for direct-child scan enumeration.
 */
final class Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator {
	const SCHEMA_VERSION             = 1;
	const TRAVERSAL_CONTRACT_VERSION = 3;
	const CURSOR_SCHEMA_VERSION      = 3;
	const MAX_PAGE_SIZE              = 100;
	const MAX_COUNT                  = 9007199254740991;
	const PRODUCER_KIND              = 'linux_sqlite_find';
	const PRODUCER_CONTRACT_VERSION  = 1;
	const FINDING_ENTRY_DOMAIN       = 'free-library/source-scan-finding-entry/v1';
	const FINDING_EVIDENCE_DOMAIN    = 'free-library/source-scan-finding-evidence/v1';

	/**
	 * Source UUID used by this enumerator.
	 *
	 * @var string
	 */
	private $source_uuid;
	/**
	 * Source configuration generation used by this enumerator.
	 *
	 * @var int
	 */
	private $configuration_generation;
	/**
	 * Mount alias used for directory resolution.
	 *
	 * @var string
	 */
	private $mount_alias;
	/**
	 * Local-mount allowlist used for directory resolution.
	 *
	 * @var Free_Library_Local_Mount_Allowlist
	 */
	private $allowlist;
	/**
	 * Scan store used for session and page operations.
	 *
	 * @var object
	 */
	private $scan_store;
	/**
	 * Spool store used to load ready-spool pages.
	 *
	 * @var object
	 */
	private $spool_store;
	/**
	 * Filesystem functions used for entry checks.
	 *
	 * @var array<string,callable>
	 */
	private $filesystem;

	/**
	 * Construction validates dependencies only; it performs no I/O.
	 *
	 * @param string                             $source_uuid              Source UUID used for the source binding.
	 * @param int                                $configuration_generation Configuration generation used for the source binding.
	 * @param string                             $mount_alias              Mount alias used for path resolution.
	 * @param Free_Library_Local_Mount_Allowlist $allowlist                Allowlist used for path resolution.
	 * @param object                             $scan_store               Store used to inspect and update scan sessions.
	 * @param object                             $spool_store              Store used to load ready-spool pages.
	 * @param array<mixed,mixed>                 $filesystem               Optional clearstatcache/lstat seams.
	 * @throws \InvalidArgumentException If a dependency or filesystem seam is invalid.
	 */
	public function __construct( string $source_uuid, int $configuration_generation, string $mount_alias, Free_Library_Local_Mount_Allowlist $allowlist, object $scan_store, object $spool_store, array $filesystem = array() ) {
		if ( ! self::valid_uuid( $source_uuid ) || ! self::positive( $configuration_generation ) || ! self::valid_alias( $mount_alias ) || ! method_exists( $scan_store, 'inspect_session' ) || ! method_exists( $scan_store, 'apply_ready_spool_discovery_page' ) || ! method_exists( $spool_store, 'load_page' ) ) {
			throw new InvalidArgumentException( 'Invalid ready-spool scan enumerator dependency.' );
		}
		$defaults = array(
			'clearstatcache' => 'clearstatcache',
			'lstat'          => static function ( string $path ) {
				return @lstat( $path ); },
		);
		foreach ( $filesystem as $name => $callable ) {
			if ( ! is_string( $name ) || ! array_key_exists( $name, $defaults ) || ! is_callable( $callable ) ) {
				throw new InvalidArgumentException( 'Invalid ready-spool scan filesystem boundary.' );
			}
			$defaults[ $name ] = $callable;
		}
		$this->source_uuid              = $source_uuid;
		$this->configuration_generation = $configuration_generation;
		$this->mount_alias              = $mount_alias;
		$this->allowlist                = $allowlist;
		$this->scan_store               = $scan_store;
		$this->spool_store              = $spool_store;
		$this->filesystem               = $defaults;
	}

	/**
	 * Return the traversal policy fingerprint.
	 *
	 * @return string
	 * @throws \LogicException If the traversal policy cannot be canonically fingerprinted.
	 */
	public static function traversal_policy_fingerprint(): string {
		$encoded = Free_Library_Source_Canonical_JSON::encode( self::traversal_policy() );
		if ( 'accepted' !== ( $encoded['state'] ?? null ) || ! is_string( $encoded['fingerprint'] ?? null ) ) {
			throw new LogicException( 'Ready-spool traversal policy is not canonical.' );
		}
		return $encoded['fingerprint'];
	}

	/**
	 * Construct the exact unbound v3 cursor used at session creation.
	 *
	 * @param string|null $directory_locator Optional directory-relative locator for the initial cursor.
	 * @return array<string,mixed>
	 * @throws \InvalidArgumentException If the directory locator is invalid.
	 */
	public static function initial_cursor( ?string $directory_locator = null ): array {
		if ( null !== $directory_locator && ! Free_Library_Local_Mount_Allowlist::valid_locator( $directory_locator ) ) {
			throw new InvalidArgumentException( 'Invalid ready-spool directory locator.' );
		}
		return array(
			'schema_version'       => self::CURSOR_SCHEMA_VERSION,
			'ordering'             => 'bytewise-v1',
			'directory_locator'    => $directory_locator,
			'spool_ref'            => null,
			'spool_revision'       => null,
			'manifest_fingerprint' => null,
			'expected_entry_count' => null,
			'expected_byte_count'  => null,
			'after_ordinal'        => 0,
			'complete'             => false,
		);
	}

	/**
	 * Consume one exact ready-spool page and atomically checkpoint its mixed
	 * observations/findings through the existing scan-store boundary.
	 *
	 * @param array<string,mixed> $request Exact ADR-0040 request.
	 * @return array<string,mixed> Existing redacted scan-store envelope only.
	 */
	public function enumerate_page( array $request ): array {
		if ( ! self::valid_request( $request ) ) {
			return self::failure( 'invalid_request' );
		}

		$inspection = $this->store_call(
			$this->scan_store,
			'inspect_session',
			array(
				'schema_version' => self::SCHEMA_VERSION,
				'scan_ref'       => $request['scan_ref'],
			)
		);
		if ( ! self::valid_scan_result( $inspection ) ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		if ( 'ok' !== $inspection['state'] ) {
			return self::sanitize_scan_result( $inspection );
		}
		if ( ! $this->session_authority_matches( $inspection['session'], $request ) ) {
			return self::failure( 'conflict', 'conflict' );
		}
		$session = $inspection['session'];
		$cursor  = $request['expected_cursor'];
		if ( ! self::cursor_matches_request( $cursor, $request ) || true === $cursor['complete'] ) {
			return self::failure( 'conflict', 'conflict' );
		}

		$directory = $this->resolve_directory( $cursor['directory_locator'] );
		if ( null === $directory ) {
			return self::failure( 'conflict', 'conflict' );
		}
		$binding = Free_Library_Local_Mount_Spool_Binding::derive( $this->source_uuid, $this->configuration_generation, $this->mount_alias, $cursor['directory_locator'], $directory );
		if ( null === $binding ) {
			return self::failure( 'conflict', 'conflict' );
		}

		$page_result = $this->store_call(
			$this->spool_store,
			'load_page',
			array(
				'schema_version'       => self::SCHEMA_VERSION,
				'spool_ref'            => $request['spool_ref'],
				'revision'             => $request['spool_revision'],
				'manifest_fingerprint' => $request['manifest_fingerprint'],
				'after_ordinal'        => $cursor['after_ordinal'],
				'limit'                => $request['limit'],
			)
		);
		if ( ! self::valid_spool_result( $page_result ) ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		if ( 'ok' !== $page_result['state'] ) {
			return self::spool_failure( $page_result );
		}
		if ( ! $this->spool_matches( $page_result, $request, $cursor, $binding ) ) {
			return self::failure( 'conflict', 'conflict' );
		}

		$observations = array();
		$findings     = array();
		$node_proofs  = array();
		foreach ( $page_result['page']['entries'] as $entry ) {
			$name      = $entry['entry_name'];
			$locator   = null === $cursor['directory_locator'] ? $name : $cursor['directory_locator'] . '/' . $name;
			$preflight = self::preflight_finding( $name, $locator );
			if ( null !== $preflight ) {
				$findings[] = $this->finding( $locator, $preflight );
				continue;
			}

			$child_path = $directory['path'] . '/' . $name;
			$child_stat = $this->fresh_lstat( $child_path );
			if ( ! is_array( $child_stat ) ) {
				if ( ! $this->directory_stable( $directory, $cursor['directory_locator'] ) ) {
					return self::failure( 'conflict', 'conflict' );
				}
				$findings[] = $this->finding( $locator, 'vanished' );
				continue;
			}
			$node_proofs[] = array(
				'path' => $child_path,
				'stat' => $child_stat,
			);
			if ( self::is_link_stat( $child_stat ) ) {
				if ( ! $this->stable_child( $child_path, $child_stat, $directory, $cursor['directory_locator'] ) ) {
					return self::failure( 'conflict', 'conflict' );
				}
				$findings[] = $this->finding( $locator, 'symlink' );
				continue;
			}
			// Cursor-v3 is deliberately flat: directories and every other
			// non-regular node are findings, never new traversal frames.
			if ( ! self::is_regular_stat( $child_stat ) ) {
				if ( ! $this->stable_child( $child_path, $child_stat, $directory, $cursor['directory_locator'] ) ) {
					return self::failure( 'conflict', 'conflict' );
				}
				$findings[] = $this->finding( $locator, 'not_regular_file' );
				continue;
			}

			$file = $this->resolve_file( $locator );
			if ( is_array( $file ) && 'ok' === ( $file['state'] ?? null ) && 'accepted' === ( $file['reason_code'] ?? null ) && is_array( $file['leaf_stat'] ?? null ) && self::same_file( $child_stat, $file['leaf_stat'] ) && self::same_root( $directory['root_stat'], $file['root_stat'] ?? null ) && $this->directory_stable( $directory, $cursor['directory_locator'] ) ) {
				$observation = self::observation( $locator, $file['leaf_stat'] );
				if ( null === $observation ) {
					return self::failure( 'transient_failure', 'unavailable' );
				}
				$observations[] = $observation;
				continue;
			}
			if ( is_array( $file ) && 'not_found' === ( $file['reason_code'] ?? null ) && $this->directory_stable( $directory, $cursor['directory_locator'] ) ) {
				$findings[] = $this->finding( $locator, 'vanished' );
				continue;
			}
			if ( is_array( $file ) && 'not_ready' === ( $file['reason_code'] ?? null ) && $this->directory_stable( $directory, $cursor['directory_locator'] ) ) {
				$findings[] = $this->finding( $locator, 'unreadable' );
				continue;
			}
			return self::failure( 'conflict', 'conflict' );
		}

		// Reprove every lstat-backed node and the directory association directly
		// before handing the one mixed page to the atomic scan-store CAS boundary.
		foreach ( $node_proofs as $proof ) {
			$latest = $this->fresh_lstat( $proof['path'] );
			if ( ! self::same_node( $proof['stat'], $latest ) ) {
				return self::failure( 'conflict', 'conflict' );
			}
		}
		$fresh_directory = $this->resolve_directory( $cursor['directory_locator'] );
		$fresh_binding   = null === $fresh_directory ? null : Free_Library_Local_Mount_Spool_Binding::derive( $this->source_uuid, $this->configuration_generation, $this->mount_alias, $cursor['directory_locator'], $fresh_directory );
		if ( null === $fresh_binding || ! hash_equals( $binding['fingerprint'], $fresh_binding['fingerprint'] ) || ! hash_equals( $binding['identity_fingerprint'], $fresh_binding['identity_fingerprint'] ) ) {
			return self::failure( 'conflict', 'conflict' );
		}

		$next_after  = $page_result['page']['next_after_ordinal'];
		$next_cursor = array(
			'schema_version'       => self::CURSOR_SCHEMA_VERSION,
			'ordering'             => 'bytewise-v1',
			'directory_locator'    => $cursor['directory_locator'],
			'spool_ref'            => $request['spool_ref'],
			'spool_revision'       => $request['spool_revision'],
			'manifest_fingerprint' => $request['manifest_fingerprint'],
			'expected_entry_count' => $request['expected_entry_count'],
			'expected_byte_count'  => $request['expected_byte_count'],
			'after_ordinal'        => $next_after,
			'complete'             => $next_after === $request['expected_entry_count'],
		);
		if ( $session['revision'] === $request['expected_revision'] + 1 && ! $this->applied_session_matches( $session, $request, $next_cursor, count( $observations ), count( $findings ) ) ) {
			return self::failure( 'conflict', 'conflict' );
		}
		$result = $this->store_call(
			$this->scan_store,
			'apply_ready_spool_discovery_page',
			array(
				'schema_version'              => self::SCHEMA_VERSION,
				'scan_ref'                    => $request['scan_ref'],
				'expected_revision'           => $request['expected_revision'],
				'expected_cursor_fingerprint' => $request['expected_cursor_fingerprint'],
				'expected_counts'             => $request['expected_counts'],
				'next_cursor'                 => $next_cursor,
				'observations'                => $observations,
				'findings'                    => $findings,
				'actor'                       => $request['actor'],
				'spool_authority'             => array(
					'spool_ref'                      => $request['spool_ref'],
					'revision'                       => $request['spool_revision'],
					'manifest_fingerprint'           => $request['manifest_fingerprint'],
					'expected_entry_count'           => $request['expected_entry_count'],
					'expected_byte_count'            => $request['expected_byte_count'],
					'directory_fingerprint'          => $binding['fingerprint'],
					'directory_identity_fingerprint' => $binding['identity_fingerprint'],
					'producer_kind'                  => self::PRODUCER_KIND,
					'producer_contract_version'      => self::PRODUCER_CONTRACT_VERSION,
				),
			)
		);
		if ( ! self::valid_scan_result( $result ) ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		if ( 'ok' !== $result['state'] ) {
			return self::sanitize_scan_result( $result );
		}
		return $this->applied_session_matches( $result['session'], $request, $next_cursor, count( $observations ), count( $findings ) ) ? self::sanitize_scan_result( $result ) : self::failure( 'transient_failure', 'unavailable' );
	}

	/**
	 * Return the declared cursor-v3 traversal policy.
	 *
	 * @return array<string,mixed>
	 */
	private static function traversal_policy(): array {
		return array(
			'schema_version'             => self::SCHEMA_VERSION,
			'traversal_contract_version' => self::TRAVERSAL_CONTRACT_VERSION,
			'cursor_schema_version'      => self::CURSOR_SCHEMA_VERSION,
			'directory_policy'           => 'flat-directory-v1',
			'ordering'                   => 'bytewise-v1',
			'max_page_entries'           => self::MAX_PAGE_SIZE,
			'producer_kind'              => self::PRODUCER_KIND,
			'producer_contract_version'  => self::PRODUCER_CONTRACT_VERSION,
			'symlink_policy'             => 'reject',
			'observation_kind'           => 'regular-file-stat-v1',
			'finding_reasons'            => array( 'invalid_utf8', 'component_too_long', 'locator_too_long', 'unsafe_locator', 'vanished', 'symlink', 'not_regular_file', 'unreadable' ),
		);
	}

	/**
	 * Check the fields of an enumeration request.
	 *
	 * @param array<string,mixed> $request Enumeration request.
	 */
	private static function valid_request( array $request ): bool {
		$cursor          = $request['expected_cursor'] ?? null;
		$cursor_document = is_array( $cursor ) ? Free_Library_Source_Canonical_JSON::encode( $cursor ) : null;
		return array_keys( $request ) === array( 'schema_version', 'scan_ref', 'expected_revision', 'expected_cursor_fingerprint', 'expected_counts', 'expected_cursor', 'spool_ref', 'spool_revision', 'manifest_fingerprint', 'expected_entry_count', 'expected_byte_count', 'actor', 'limit' )
			&& self::SCHEMA_VERSION === ( $request['schema_version'] ?? null )
			&& self::valid_scan_ref( $request['scan_ref'] ?? null )
			&& self::positive( $request['expected_revision'] ?? null )
			&& $request['expected_revision'] < self::MAX_COUNT
			&& self::valid_fingerprint( $request['expected_cursor_fingerprint'] ?? null )
			&& self::valid_counts( $request['expected_counts'] ?? null )
			&& is_array( $cursor ) && self::valid_cursor( $cursor ) && is_array( $cursor_document ) && 'accepted' === ( $cursor_document['state'] ?? null ) && is_string( $cursor_document['fingerprint'] ?? null ) && hash_equals( $cursor_document['fingerprint'], $request['expected_cursor_fingerprint'] )
			&& self::valid_spool_ref( $request['spool_ref'] ?? null )
			&& self::positive( $request['spool_revision'] ?? null )
			&& self::valid_fingerprint( $request['manifest_fingerprint'] ?? null )
			&& self::valid_totals( $request['expected_entry_count'] ?? null, $request['expected_byte_count'] ?? null )
			&& self::positive( $request['actor'] ?? null )
			&& is_int( $request['limit'] ?? null ) && $request['limit'] >= 1 && $request['limit'] <= self::MAX_PAGE_SIZE;
	}

	/**
	 * Check the inspected session against request fields.
	 *
	 * @param mixed               $session Inspected scan-session descriptor.
	 * @param array<string,mixed> $request Enumeration request.
	 */
	private function session_authority_matches( $session, array $request ): bool {
		return self::valid_session_descriptor( $session )
			&& self::TRAVERSAL_CONTRACT_VERSION === $session['traversal_contract_version']
			&& hash_equals( self::traversal_policy_fingerprint(), $session['traversal_policy_fingerprint'] )
			&& $session['scan_ref'] === $request['scan_ref']
			&& $session['source_uuid'] === $this->source_uuid
			&& $session['source_configuration_generation'] === $this->configuration_generation
			&& in_array( $session['lifecycle_state'], array( 'prepared', 'active' ), true )
			&& in_array( $session['revision'], array( $request['expected_revision'], $request['expected_revision'] + 1 ), true )
			&& ( $session['revision'] === $request['expected_revision'] ? hash_equals( $request['expected_cursor_fingerprint'], $session['cursor_fingerprint'] ) && $session['counts'] === $request['expected_counts'] : true );
	}

	/**
	 * Check the cursor fields against request values.
	 *
	 * @param array<string,mixed> $cursor Scan cursor document.
	 * @param array<string,mixed> $request Enumeration request.
	 */
	private static function cursor_matches_request( array $cursor, array $request ): bool {
		if ( ! self::valid_cursor( $cursor ) ) {
			return false;
		}
		if ( self::cursor_unbound( $cursor ) ) {
			return true;
		}
		return $cursor['spool_ref'] === $request['spool_ref']
			&& $cursor['spool_revision'] === $request['spool_revision']
			&& hash_equals( $cursor['manifest_fingerprint'], $request['manifest_fingerprint'] )
			&& $cursor['expected_entry_count'] === $request['expected_entry_count']
			&& $cursor['expected_byte_count'] === $request['expected_byte_count'];
	}

	/**
	 * Check a loaded spool page and header against request values.
	 *
	 * @param array<string,mixed>  $page_result Loaded spool-page result.
	 * @param array<string,mixed>  $request Enumeration request.
	 * @param array<string,mixed>  $cursor Scan cursor document.
	 * @param array<string,string> $binding Directory and spool binding data.
	 */
	private function spool_matches( array $page_result, array $request, array $cursor, array $binding ): bool {
		$spool = $page_result['spool'];
		$page  = $page_result['page'];
		if ( 'ready' !== $spool['lifecycle_state'] || self::PRODUCER_KIND !== $spool['producer_kind'] || self::PRODUCER_CONTRACT_VERSION !== $spool['producer_contract_version'] || $spool['spool_ref'] !== $request['spool_ref'] || $spool['revision'] !== $request['spool_revision'] || $spool['manifest_fingerprint'] !== $request['manifest_fingerprint'] || ! self::valid_fingerprint( $spool['sequence_fingerprint'] ) || null === $spool['expected_entry_count'] || null === $spool['expected_byte_count'] || ! self::valid_totals( $spool['expected_entry_count'], $spool['expected_byte_count'] ) || $spool['expected_entry_count'] > $spool['entry_quota'] || $spool['expected_byte_count'] > $spool['byte_quota'] || $spool['persisted_entry_count'] > $spool['entry_quota'] || $spool['persisted_byte_count'] > $spool['byte_quota'] || $spool['expected_entry_count'] !== $request['expected_entry_count'] || $spool['expected_byte_count'] !== $request['expected_byte_count'] || $spool['persisted_entry_count'] !== $spool['expected_entry_count'] || $spool['persisted_byte_count'] !== $spool['expected_byte_count'] || $spool['directory_fingerprint'] !== $binding['fingerprint'] || $spool['directory_identity_fingerprint'] !== $binding['identity_fingerprint'] || null === $spool['ready_at'] || null !== $spool['terminal_at'] || $spool['created_at'] > $spool['updated_at'] || $spool['updated_at'] > $spool['ready_at'] ) {
			return false;
		}
		if ( $page['after_ordinal'] !== $cursor['after_ordinal'] || $page['next_after_ordinal'] < $page['after_ordinal'] || $page['next_after_ordinal'] > $request['expected_entry_count'] || ( $page['next_after_ordinal'] === $request['expected_entry_count'] ) !== $page['complete'] ) {
			return false;
		}
		$required = min( $request['limit'], $request['expected_entry_count'] - $cursor['after_ordinal'] );
		if ( count( $page['entries'] ) !== $required || $page['next_after_ordinal'] !== $cursor['after_ordinal'] + $required ) {
			return false;
		}
		$uuid     = substr( $request['spool_ref'], 9 );
		$last     = null;
		$page_sum = 0;
		$ordinal  = $cursor['after_ordinal'] + 1;
		foreach ( $page['entries'] as $entry ) {
			if ( $entry['ordinal'] !== $ordinal || ( null !== $last && strcmp( $last, $entry['entry_name'] ) >= 0 ) ) {
				return false;
			}
			$expected = hash( 'sha256', Free_Library_Source_Scan_Spool_Store::ENTRY_DOMAIN . "\0" . $uuid . "\0" . strlen( $entry['entry_name'] ) . "\0" . $entry['entry_name'] );
			if ( $entry['entry_fingerprint'] !== $expected || null === self::safe_add( $page_sum, strlen( $entry['entry_name'] ) ) ) {
				return false;
			}
			$page_sum += strlen( $entry['entry_name'] );
			$last      = $entry['entry_name'];
			++$ordinal;
		}
		return true;
	}

	/**
	 * Check the envelope returned by the spool store.
	 *
	 * @param mixed $result Store result envelope.
	 */
	private static function valid_spool_result( $result ): bool {
		if ( ! is_array( $result ) || array_keys( $result ) !== array( 'schema_version', 'state', 'spool', 'page', 'reason_code' ) || self::SCHEMA_VERSION !== ( $result['schema_version'] ?? null ) || ! in_array( $result['state'], array( 'ok', 'failed', 'unavailable', 'conflict' ), true ) || ! in_array( $result['reason_code'], array( 'accepted', 'invalid_request', 'not_ready', 'not_found', 'conflict', 'quota_exceeded', 'transient_failure' ), true ) ) {
			return false;
		}
		if ( 'ok' !== $result['state'] ) {
			return 'accepted' !== $result['reason_code'] && null === $result['spool'] && null === $result['page'];
		}
		if ( 'accepted' !== $result['reason_code'] || ! self::valid_spool_descriptor( $result['spool'] ) || ! is_array( $result['page'] ) ) {
			return false;
		}
		return self::valid_spool_page( $result['page'] );
	}

	/**
	 * Check the fields in a ready-spool descriptor.
	 *
	 * @param mixed $spool Spool descriptor value to validate.
	 */
	private static function valid_spool_descriptor( $spool ): bool {
		$keys = array( 'spool_ref', 'directory_fingerprint', 'directory_identity_fingerprint', 'producer_kind', 'producer_contract_version', 'lifecycle_state', 'revision', 'entry_quota', 'byte_quota', 'expected_entry_count', 'expected_byte_count', 'manifest_fingerprint', 'sequence_fingerprint', 'persisted_entry_count', 'persisted_byte_count', 'created_by', 'updated_by', 'created_at', 'updated_at', 'ready_at', 'terminal_at' );
		return is_array( $spool ) && array_keys( $spool ) === $keys && self::valid_spool_ref( $spool['spool_ref'] ) && self::valid_fingerprint( $spool['directory_fingerprint'] ) && self::valid_fingerprint( $spool['directory_identity_fingerprint'] ) && self::PRODUCER_KIND === $spool['producer_kind'] && self::PRODUCER_CONTRACT_VERSION === $spool['producer_contract_version'] && in_array( $spool['lifecycle_state'], array( 'building', 'ingesting', 'ready', 'purging', 'purged' ), true ) && self::positive( $spool['revision'] ) && self::positive( $spool['entry_quota'] ) && self::positive( $spool['byte_quota'] ) && self::valid_nullable_totals( $spool['expected_entry_count'], $spool['expected_byte_count'] ) && self::valid_nullable_fingerprint( $spool['manifest_fingerprint'] ) && self::valid_nullable_fingerprint( $spool['sequence_fingerprint'] ) && self::valid_count( $spool['persisted_entry_count'] ) && self::valid_count( $spool['persisted_byte_count'] ) && self::positive( $spool['created_by'] ) && self::positive( $spool['updated_by'] ) && self::valid_timestamp( $spool['created_at'] ) && self::valid_timestamp( $spool['updated_at'] ) && ( null === $spool['ready_at'] || self::valid_timestamp( $spool['ready_at'] ) ) && ( null === $spool['terminal_at'] || self::valid_timestamp( $spool['terminal_at'] ) );
	}

	/**
	 * Check the fields in a loaded spool page.
	 *
	 * @param mixed $page Spool-page value to validate.
	 */
	private static function valid_spool_page( $page ): bool {
		if ( ! is_array( $page ) || array_keys( $page ) !== array( 'after_ordinal', 'next_after_ordinal', 'complete', 'entries' ) || ! self::valid_count( $page['after_ordinal'] ) || ! self::valid_count( $page['next_after_ordinal'] ) || ! is_bool( $page['complete'] ) || ! is_array( $page['entries'] ) || count( $page['entries'] ) > self::MAX_PAGE_SIZE ) {
			return false;
		}
		$last = null;
		foreach ( $page['entries'] as $entry ) {
			if ( ! is_array( $entry ) || array_keys( $entry ) !== array( 'ordinal', 'entry_name', 'entry_fingerprint' ) || ! self::positive( $entry['ordinal'] ) || ! self::valid_entry_name( $entry['entry_name'] ) || ! self::valid_fingerprint( $entry['entry_fingerprint'] ) || ( null !== $last && strcmp( $last, $entry['entry_name'] ) >= 0 ) ) {
				return false;
			}
			$last = $entry['entry_name'];
		}
		return true;
	}

	/**
	 * Check the envelope returned by the scan store.
	 *
	 * @param mixed $result Store result envelope.
	 */
	private static function valid_scan_result( $result ): bool {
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
	 * Check the fields in a scan-session descriptor.
	 *
	 * @param mixed $session Inspected scan-session descriptor.
	 */
	private static function valid_session_descriptor( $session ): bool {
		$keys = array( 'scan_ref', 'source_uuid', 'source_configuration_generation', 'traversal_contract_version', 'traversal_policy_fingerprint', 'lifecycle_state', 'revision', 'cursor_fingerprint', 'counts', 'created_by', 'updated_by', 'created_at', 'updated_at', 'completed_at' );
		if ( ! is_array( $session ) || array_keys( $session ) !== $keys || ! self::valid_scan_ref( $session['scan_ref'] ) || ! self::valid_uuid( $session['source_uuid'] ) || ! self::positive( $session['source_configuration_generation'] ) || self::TRAVERSAL_CONTRACT_VERSION !== $session['traversal_contract_version'] || ! self::valid_fingerprint( $session['traversal_policy_fingerprint'] ) || ! in_array( $session['lifecycle_state'], array( 'prepared', 'active', 'completed', 'failed' ), true ) || ! self::positive( $session['revision'] ) || ! self::valid_fingerprint( $session['cursor_fingerprint'] ) || ! self::valid_counts( $session['counts'] ) || ! self::positive( $session['created_by'] ) || ! self::positive( $session['updated_by'] ) || ! self::valid_timestamp( $session['created_at'] ) || ! self::valid_timestamp( $session['updated_at'] ) || $session['created_at'] > $session['updated_at'] ) {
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
	 * Check the cursor schema and field ranges.
	 *
	 * @param array<string,mixed> $cursor Scan cursor document.
	 */
	private static function valid_cursor( array $cursor ): bool {
		$keys = array( 'schema_version', 'ordering', 'directory_locator', 'spool_ref', 'spool_revision', 'manifest_fingerprint', 'expected_entry_count', 'expected_byte_count', 'after_ordinal', 'complete' );
		if ( ! self::exact_keys( $cursor, $keys ) || self::CURSOR_SCHEMA_VERSION !== $cursor['schema_version'] || 'bytewise-v1' !== $cursor['ordering'] || ( null !== $cursor['directory_locator'] && ! Free_Library_Local_Mount_Allowlist::valid_locator( $cursor['directory_locator'] ) ) || ! is_bool( $cursor['complete'] ) ) {
			return false;
		}
		if ( self::cursor_unbound( $cursor ) ) {
			return 0 === $cursor['after_ordinal'] && false === $cursor['complete'];
		}
		return self::valid_spool_ref( $cursor['spool_ref'] ) && self::positive( $cursor['spool_revision'] ) && self::valid_fingerprint( $cursor['manifest_fingerprint'] ) && self::valid_totals( $cursor['expected_entry_count'], $cursor['expected_byte_count'] ) && self::valid_count( $cursor['after_ordinal'] ) && $cursor['after_ordinal'] <= $cursor['expected_entry_count'] && ( $cursor['after_ordinal'] === $cursor['expected_entry_count'] ) === $cursor['complete'];
	}

	/**
	 * Check whether a cursor has no spool reference.
	 *
	 * @param array<string,mixed> $cursor Scan cursor document.
	 */
	private static function cursor_unbound( array $cursor ): bool {
		return null === $cursor['spool_ref'] && null === $cursor['spool_revision'] && null === $cursor['manifest_fingerprint'] && null === $cursor['expected_entry_count'] && null === $cursor['expected_byte_count'];
	}

	/**
	 * Check the observed session against the request and next cursor.
	 *
	 * @param mixed               $candidate      Candidate scan-session descriptor.
	 * @param array<string,mixed> $request        Enumeration request.
	 * @param array<string,mixed> $next_cursor    Expected next cursor document.
	 * @param int                 $observed_delta Observed-entry count added by the page.
	 * @param int                 $finding_delta  Finding count added by the page.
	 */
	private function applied_session_matches( $candidate, array $request, array $next_cursor, int $observed_delta, int $finding_delta ): bool {
		if ( ! self::valid_session_descriptor( $candidate ) ) {
			return false;
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( $next_cursor );
		if ( 'accepted' !== ( $encoded['state'] ?? null ) || ! is_string( $encoded['fingerprint'] ?? null ) ) {
			return false;
		}
		return 'active' === $candidate['lifecycle_state'] && $candidate['scan_ref'] === $request['scan_ref'] && $candidate['source_uuid'] === $this->source_uuid && $candidate['source_configuration_generation'] === $this->configuration_generation && self::TRAVERSAL_CONTRACT_VERSION === $candidate['traversal_contract_version'] && hash_equals( self::traversal_policy_fingerprint(), $candidate['traversal_policy_fingerprint'] ) && $candidate['revision'] === $request['expected_revision'] + 1 && hash_equals( $candidate['cursor_fingerprint'], $encoded['fingerprint'] ) && $candidate['counts']['examined_count'] === $request['expected_counts']['examined_count'] + $observed_delta + $finding_delta && $candidate['counts']['observed_count'] === $request['expected_counts']['observed_count'] + $observed_delta && $candidate['counts']['finding_count'] === $request['expected_counts']['finding_count'] + $finding_delta && $candidate['updated_by'] === $request['actor'] && null === $candidate['completed_at'];
	}

	/**
	 * Call the selected method on a configured store.
	 *
	 * @param object              $store Store object receiving the call.
	 * @param string              $method Store method name.
	 * @param array<string,mixed> $request Enumeration request.
	 * @return mixed
	 */
	private function store_call( object $store, string $method, array $request ): mixed {
		try {
			return $store->{$method}( $request );
		} catch ( Throwable $exception ) {
			return null;
		}
	}

	/**
	 * Resolve the requested directory through the mount allowlist.
	 *
	 * @param string|null $locator Optional directory-relative locator passed to resolution.
	 * @return array<string,mixed>|null
	 */
	private function resolve_directory( ?string $locator ): ?array {
		try {
			$resolved = $this->allowlist->resolve_directory( $this->mount_alias, $locator );
		} catch ( Throwable $exception ) {
			return null;
		}
		return 'ok' === ( $resolved['state'] ?? null ) && 'accepted' === ( $resolved['reason_code'] ?? null ) && is_string( $resolved['path'] ?? null ) && is_array( $resolved['root_stat'] ?? null ) && is_array( $resolved['directory_stat'] ?? null ) ? $resolved : null;
	}

	/**
	 * Resolve a file through the mount allowlist.
	 *
	 * @param string $locator Directory-relative file locator passed to resolution.
	 * @return array<string,mixed>|null
	 */
	private function resolve_file( string $locator ): ?array {
		try {
			$result = $this->allowlist->resolve_file( $this->mount_alias, $locator );
		} catch ( Throwable $exception ) {
			return null;
		}
		return $result;
	}

	/**
	 * Compare current and captured directory status.
	 *
	 * @param array<string,mixed> $before  Previously observed filesystem status.
	 * @param string|null         $locator Optional directory-relative locator used for the current check.
	 */
	private function directory_stable( array $before, ?string $locator ): bool {
		$after = $this->resolve_directory( $locator );
		return null !== $after && $before['path'] === $after['path'] && self::same_directory_stat( $before['root_stat'], $after['root_stat'] ) && self::same_directory_stat( $before['directory_stat'], $after['directory_stat'] );
	}

	/**
	 * Recheck a direct child and its directory status.
	 *
	 * @param string              $path Filesystem path to inspect.
	 * @param array<string,mixed> $before Previously observed filesystem status.
	 * @param array<string,mixed> $directory Resolved directory descriptor.
	 * @param string|null         $locator Directory-relative locator.
	 */
	private function stable_child( string $path, array $before, array $directory, ?string $locator ): bool {
		return self::same_node( $before, $this->fresh_lstat( $path ) ) && $this->directory_stable( $directory, $locator );
	}

	/**
	 * Read path status through the configured lstat function.
	 *
	 * @param string $path Filesystem path passed to the lstat seam.
	 * @return mixed
	 */
	private function fresh_lstat( string $path ) {
		try {
			call_user_func( $this->filesystem['clearstatcache'], true, $path );
			return call_user_func( $this->filesystem['lstat'], $path );
		} catch ( Throwable $exception ) {
			return false;
		}
	}

	/**
	 * Build a redacted finding from a locator and reason.
	 *
	 * @param string $locator Directory-relative locator used for the finding.
	 * @param string $reason  Finding reason code.
	 * @return array<string,mixed>
	 */
	private function finding( string $locator, string $reason ): array {
		$entry = hash( 'sha256', self::FINDING_ENTRY_DOMAIN . "\0" . $this->source_uuid . "\0" . $this->configuration_generation . "\0" . strlen( $locator ) . "\0" . $locator );
		return array(
			'entry_fingerprint'    => $entry,
			'evidence_fingerprint' => hash( 'sha256', self::FINDING_EVIDENCE_DOMAIN . "\0" . $entry . "\0" . $reason ),
			'reason_code'          => $reason,
		);
	}

	/**
	 * Build a stat-only observation from a locator and file status.
	 *
	 * @param string              $locator Directory-relative locator included in the observation.
	 * @param array<string,mixed> $stat    Filesystem status value to check.
	 * @return array<string,mixed>|null
	 */
	private static function observation( string $locator, array $stat ): ?array {
		if ( ! self::valid_file_stat( $stat ) || $stat['size'] > self::MAX_COUNT || $stat['mtime'] < 0 ) {
			return null;
		}
		$modified_at = gmdate( 'Y-m-d H:i:s', $stat['mtime'] );
		if ( ! self::valid_timestamp( $modified_at ) ) {
			return null;
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode(
			array(
				'dev'   => $stat['dev'],
				'ino'   => $stat['ino'],
				'mode'  => $stat['mode'],
				'size'  => $stat['size'],
				'mtime' => $stat['mtime'],
			)
		);
		if ( 'accepted' !== ( $encoded['state'] ?? null ) || ! is_string( $encoded['fingerprint'] ?? null ) ) {
			return null;
		}
		return array(
			'source_locator'       => $locator,
			'media_type'           => 'application/octet-stream',
			'size_bytes'           => $stat['size'],
			'modified_at'          => $modified_at,
			'etag_fingerprint'     => $encoded['fingerprint'],
			'checksum_algorithm'   => null,
			'checksum_fingerprint' => null,
		);
	}

	/**
	 * Build a finding for a preflight condition.
	 *
	 * @param string $name    Entry name to check.
	 * @param string $locator Directory-relative locator to check.
	 * @return string|null
	 */
	private static function preflight_finding( string $name, string $locator ): ?string {
		if ( ! self::valid_utf8( $name ) ) {
			return 'invalid_utf8'; }
		if ( Free_Library_Local_Mount_Allowlist::MAX_COMPONENT_BYTES < strlen( $name ) ) {
			return 'component_too_long'; }
		if ( Free_Library_Local_Mount_Allowlist::MAX_LOCATOR_BYTES < strlen( $locator ) ) {
			return 'locator_too_long'; }
		return Free_Library_Local_Mount_Allowlist::valid_locator( $locator ) ? null : 'unsafe_locator';
	}

	/**
	 * Build a failure result from a spool-store result.
	 *
	 * @param array<string,mixed> $result Store result envelope.
	 * @return array<string,mixed>
	 */
	private static function spool_failure( $result ): array {
		if ( 'conflict' === $result['state'] ) {
			return self::failure( 'conflict', 'conflict' ); }
		return self::failure( 'transient_failure', 'unavailable' );
	}

	/**
	 * Select the established fields from a scan-store result.
	 *
	 * @param mixed $result Store result envelope.
	 * @return array<string,mixed>
	 */
	private static function sanitize_scan_result( $result ): array {
		if ( ! self::valid_scan_result( $result ) ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		if ( 'ok' === $result['state'] ) {
			return array(
				'schema_version' => self::SCHEMA_VERSION,
				'state'          => $result['state'],
				'session'        => $result['session'],
				'reason_code'    => $result['reason_code'],
			);
		}
		return array(
			'schema_version'  => self::SCHEMA_VERSION,
			'state'           => $result['state'],
			'session'         => null,
			'active_scan_ref' => $result['active_scan_ref'],
			'reason_code'     => $result['reason_code'],
		);
	}

	/**
	 * Build an enumerator failure result.
	 *
	 * @param string $reason Failure reason code.
	 * @param string $state  Failure state value.
	 * @return array<string,mixed>
	 */
	private static function failure( string $reason, string $state = 'failed' ): array {
		return array(
			'schema_version'  => self::SCHEMA_VERSION,
			'state'           => in_array( $state, array( 'failed', 'unavailable', 'conflict' ), true ) ? $state : 'failed',
			'session'         => null,
			'active_scan_ref' => null,
			'reason_code'     => in_array( $reason, array( 'invalid_request', 'not_ready', 'conflict', 'transient_failure' ), true ) ? $reason : 'transient_failure',
		);
	}

	/**
	 * Check the UUID syntax used by this contract.
	 *
	 * @param mixed $value Value to validate.
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && strtolower( $value ) === $value && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value ); }
	/**
	 * Check the mount-alias syntax used by this contract.
	 *
	 * @param mixed $value Value to validate.
	 */
	private static function valid_alias( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-z][a-z0-9_-]{0,62}$/D', $value ); }
	/**
	 * Check the scan-reference syntax used by this contract.
	 *
	 * @param mixed $value Value to validate.
	 */
	private static function valid_scan_ref( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= 191 && 1 === preg_match( '/^scan_v1_[A-Za-z0-9_-]{8,183}$/D', $value ); }
	/**
	 * Check the spool-reference syntax used by this contract.
	 *
	 * @param mixed $value Value to validate.
	 */
	private static function valid_spool_ref( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^spool_v1_[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value ); }
	/**
	 * Check the fingerprint syntax used by this contract.
	 *
	 * @param mixed $value Value to validate.
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value ); }
	/**
	 * Accept null or a valid fingerprint.
	 *
	 * @param mixed $value Value to validate.
	 */
	private static function valid_nullable_fingerprint( $value ): bool {
		return null === $value || self::valid_fingerprint( $value ); }
	/**
	 * Check the positive count range.
	 *
	 * @param mixed $value Value to validate.
	 */
	private static function positive( $value ): bool {
		return is_int( $value ) && $value >= 1 && $value <= self::MAX_COUNT; }
	/**
	 * Check the non-negative count range.
	 *
	 * @param mixed $value Value to validate.
	 */
	private static function valid_count( $value ): bool {
		return is_int( $value ) && $value >= 0 && $value <= self::MAX_COUNT; }
	/**
	 * Check whether the entry and byte totals are consistent.
	 *
	 * @param mixed $entry Entry count.
	 * @param mixed $bytes Byte total.
	 */
	private static function valid_totals( $entry, $bytes ): bool {
		return self::valid_count( $entry ) && self::valid_count( $bytes ) && ( 0 === $entry ? 0 === $bytes : $bytes >= $entry ); }
	/**
	 * Accept null totals or check the supplied totals.
	 *
	 * @param mixed $entry Entry count.
	 * @param mixed $bytes Byte total.
	 */
	private static function valid_nullable_totals( $entry, $bytes ): bool {
		return ( null === $entry && null === $bytes ) || self::valid_totals( $entry, $bytes ); }
	/**
	 * Check an entry name against the contract limits.
	 *
	 * @param mixed $value Value to validate.
	 */
	private static function valid_entry_name( $value ): bool {
		return is_string( $value ) && strlen( $value ) >= 1 && strlen( $value ) <= 4096 && false === strpos( $value, "\0" ) && false === strpos( $value, '/' ) && '.' !== $value && '..' !== $value; }
	/**
	 * Check whether a string is valid UTF-8.
	 *
	 * @param string $value Value to validate.
	 */
	private static function valid_utf8( string $value ): bool {
		return function_exists( 'mb_check_encoding' ) ? mb_check_encoding( $value, 'UTF-8' ) : 1 === preg_match( '//u', $value ); }
	/**
	 * Check the timestamp format and value.
	 *
	 * @param mixed $value Value to validate.
	 */
	private static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return false;
		}
		$date   = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		$errors = DateTimeImmutable::getLastErrors();
		return false !== $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( 'Y-m-d H:i:s' ) === $value;
	}
	/**
	 * Check whether the scan count fields are consistent.
	 *
	 * @param mixed $counts Count values to validate.
	 */
	private static function valid_counts( $counts ): bool {
		return is_array( $counts ) && array_keys( $counts ) === array( 'examined_count', 'observed_count', 'finding_count' ) && self::valid_count( $counts['examined_count'] ) && self::valid_count( $counts['observed_count'] ) && self::valid_count( $counts['finding_count'] ) && $counts['examined_count'] === $counts['observed_count'] + $counts['finding_count']; }
	/**
	 * Compare the required directory status fields.
	 *
	 * @param mixed $left First value to compare.
	 * @param mixed $right Second value to compare.
	 */
	private static function same_directory_stat( $left, $right ): bool {
		return is_array( $left ) && is_array( $right ) && self::same_fields( $left, $right, array( 'dev', 'ino', 'mode' ) ); }
	/**
	 * Compare root-directory status values.
	 *
	 * @param mixed $left First value to compare.
	 * @param mixed $right Second value to compare.
	 */
	private static function same_root( $left, $right ): bool {
		return self::same_directory_stat( $left, $right ); }
	/**
	 * Compare the required file status fields.
	 *
	 * @param mixed $left First value to compare.
	 * @param mixed $right Second value to compare.
	 */
	private static function same_file( $left, $right ): bool {
		return is_array( $left ) && is_array( $right ) && self::same_fields( $left, $right, array( 'dev', 'ino', 'mode', 'size', 'mtime' ) ); }
	/**
	 * Compare two filesystem status values for a node.
	 *
	 * @param mixed $left First value to compare.
	 * @param mixed $right Second value to compare.
	 */
	private static function same_node( $left, $right ): bool {
		return self::same_file( $left, $right ); }
	/**
	 * Compare selected integer fields in two records.
	 *
	 * @param array<string,mixed> $left First value to compare.
	 * @param array<string,mixed> $right Second value to compare.
	 * @param array<int,string>   $fields Field names to compare.
	 */
	private static function same_fields( array $left, array $right, array $fields ): bool {
		foreach ( $fields as $field ) {
			if ( ! array_key_exists( $field, $left ) || ! array_key_exists( $field, $right ) || ! is_int( $left[ $field ] ) || ! is_int( $right[ $field ] ) || $left[ $field ] !== $right[ $field ] ) {
				return false;
			}
		} return true; }
	/**
	 * Check the required regular-file status fields.
	 *
	 * @param mixed $stat Filesystem status value to check.
	 */
	private static function valid_file_stat( $stat ): bool {
		return is_array( $stat ) && isset( $stat['dev'], $stat['ino'], $stat['mode'], $stat['size'], $stat['mtime'] ) && is_int( $stat['dev'] ) && is_int( $stat['ino'] ) && is_int( $stat['mode'] ) && is_int( $stat['size'] ) && is_int( $stat['mtime'] ) && 0100000 === ( $stat['mode'] & 0170000 ) && $stat['size'] >= 0; }
	/**
	 * Check whether status identifies a symbolic link.
	 *
	 * @param mixed $stat Filesystem status value to check.
	 */
	private static function is_link_stat( $stat ): bool {
		return is_array( $stat ) && isset( $stat['mode'] ) && is_int( $stat['mode'] ) && 0120000 === ( $stat['mode'] & 0170000 ); }
	/**
	 * Check whether status identifies a regular file.
	 *
	 * @param mixed $stat Filesystem status value to check.
	 */
	private static function is_regular_stat( $stat ): bool {
		return self::valid_file_stat( $stat ); }
	/**
	 * Add non-negative counts within the configured limit.
	 *
	 * @param mixed $left First value to compare.
	 * @param mixed $right Second value to compare.
	 */
	private static function safe_add( $left, $right ): ?int {
		return is_int( $left ) && is_int( $right ) && $left >= 0 && $right >= 0 && $left <= self::MAX_COUNT - $right ? $left + $right : null; }
	/**
	 * Canonical JSON reorders map keys; exactness is the key set, not PHP's
	 * in-memory insertion order.
	 *
	 * @param array<mixed>      $value Value to validate.
	 * @param array<int,string> $expected Expected key list.
	 */
	private static function exact_keys( array $value, array $expected ): bool {
		$keys = array_keys( $value );
		sort( $keys, SORT_STRING );
		sort( $expected, SORT_STRING );
		return $keys === $expected; }
}

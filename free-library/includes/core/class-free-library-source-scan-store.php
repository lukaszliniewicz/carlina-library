<?php
/**
 * Protected, transport-free source-scan session and observation persistence.
 *
 * ADR-0034 deliberately keeps this service detached from enumeration, jobs,
 * routes, and catalogue ownership.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Transaction_State', false ) ) {
	require_once __DIR__ . '/class-free-library-transaction-state.php';
}

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}
if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist' ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

/**
 * Persist protected scan sessions, observations and membership evidence.
 *
 * @phpstan-type RawRecord array<array-key,mixed>
 */
final class Free_Library_Source_Scan_Store {
	/**
	 * Sessions that ended after applying at least one page.
	 *
	 * A session is created at revision 1, and each page and each ending adds
	 * one, so a failed session at revision 2 never applied a page. It touched no
	 * object, so it cannot make another scan stale or superseded.
	 */
	private const ENDED_SCAN_SQL = "( lifecycle_state = 'completed' OR ( lifecycle_state = 'failed' AND revision > 2 ) )";

	const SCHEMA_VERSION           = 1;
	const SOURCE_SCHEMA_VERSION    = 14;
	const ENTRY_FINGERPRINT_DOMAIN = 'free-library/source-scan-entry/v1';
	const FINDING_EVIDENCE_DOMAIN  = 'free-library/source-scan-finding-evidence/v1';
	const MAX_COUNT                = 9007199254740991;
	const MAX_SCAN_REF_BYTES       = 191;
	const MAX_PAGE_SIZE            = 100;
	const MAX_TOUCH_BATCH          = 100;

	/**
	 * Generic database port with capability checks, not a native wpdb guarantee.
	 *
	 * @var object
	 */
	private $wpdb;
	/**
	 * Validated canonical table prefix.
	 *
	 * @var string
	 */
	private $table_prefix;
	/**
	 * Optional raw verifier dependency whose report is admitted on use.
	 *
	 * @var mixed
	 */
	private $schema_verifier;
	/**
	 * Callable whose raw output is validated before UUID use.
	 *
	 * @var callable
	 */
	private $uuid_factory;
	/**
	 * Callable whose raw output is validated before timestamp use.
	 *
	 * @var callable
	 */
	private $clock;
	/**
	 * Whether this store retains its owned transaction state.
	 *
	 * @var bool
	 */
	private $in_transaction = false;
	/**
	 * Whether a rollback attempt left its outcome unconfirmed.
	 *
	 * @var bool
	 */
	private $rollback_unconfirmed = false;

	/**
	 * Configure the generic database port and optional raw dependency overrides.
	 *
	 * @param object $wpdb Generic object port; method results and public cells remain raw.
	 * @param string $table_prefix Per-site WordPress prefix.
	 * @param mixed  $schema_verifier Raw optional read-only verifier dependency; its report is admitted later.
	 * @param mixed  $uuid_factory Raw optional UUID factory; callback output is admitted later.
	 * @param mixed  $clock Raw optional clock factory; callback output is admitted later.
	 * @throws InvalidArgumentException When the database port, prefix or verifier is invalid.
	 */
	public function __construct( object $wpdb, string $table_prefix, $schema_verifier = null, $uuid_factory = null, $clock = null ) {
		if ( ! method_exists( $wpdb, 'prepare' ) || ! method_exists( $wpdb, 'query' ) || ! method_exists( $wpdb, 'get_row' ) || ! method_exists( $wpdb, 'get_results' ) || ! preg_match( '/^[A-Za-z0-9_]+$/D', $table_prefix ) || strlen( $table_prefix ) > 64 || ( null !== $schema_verifier && ! is_callable( $schema_verifier ) && ! method_exists( $schema_verifier, 'verify' ) ) ) {
			throw new InvalidArgumentException( 'Invalid source scan store dependency.' );
		}
		$this->wpdb            = $wpdb;
		$this->table_prefix    = substr( $table_prefix, -strlen( 'free_library_' ) ) === 'free_library_' ? $table_prefix : $table_prefix . 'free_library_';
		$this->schema_verifier = $schema_verifier;
		$this->uuid_factory    = is_callable( $uuid_factory ) ? $uuid_factory : static function (): string {
			$bytes    = random_bytes( 16 );
			$bytes[6] = chr( ( ord( $bytes[6] ) & 0x0f ) | 0x40 );
			$bytes[8] = chr( ( ord( $bytes[8] ) & 0x3f ) | 0x80 );
			$hex      = bin2hex( $bytes );
			return substr( $hex, 0, 8 ) . '-' . substr( $hex, 8, 4 ) . '-' . substr( $hex, 12, 4 ) . '-' . substr( $hex, 16, 4 ) . '-' . substr( $hex, 20 );
		};
		$this->clock           = is_callable( $clock ) ? $clock : static function (): string {
			return gmdate( 'Y-m-d H:i:s' );
		};
	}

	/**
	 * Create or reread one immutable scan-session candidate.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function create_session( array $request ): array {
		$candidate = $this->validate_create( $request );
		if ( null === $candidate ) {
			return self::failure( 'invalid_request' );
		}
		$timestamp = $this->now();
		if ( null === $timestamp ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		if ( $this->rollback_unconfirmed ) {
			return self::failure( 'rollback_unconfirmed', 'unavailable' );
		}
		$existing = $this->read_session( $tables, $candidate['scan_fingerprint'] );
		if ( 'accepted' === $existing['state'] ) {
			return self::same_create( $existing['row'], $candidate ) ? self::success( $this->descriptor( $existing['row'] ) ) : self::failure( 'conflict', 'conflict' );
		}
		if ( 'not_found' !== $existing['state'] ) {
			return self::failure( 'transient_failure', 'unavailable' ); }
		if ( ! $this->insert_session( $tables, $candidate, $timestamp ) ) {
			$retry = $this->read_session( $tables, $candidate['scan_fingerprint'] );
			return 'accepted' === $retry['state'] ? ( self::same_create( $retry['row'], $candidate ) ? self::success( $this->descriptor( $retry['row'] ) ) : self::failure( 'conflict', 'conflict' ) ) : self::failure( 'transient_failure', 'unavailable' );
		}
		$readback = $this->read_session( $tables, $candidate['scan_fingerprint'] );
		return 'accepted' === $readback['state'] && self::same_create( $readback['row'], $candidate ) ? self::success( $this->descriptor( $readback['row'] ) ) : self::failure( 'transient_failure', 'unavailable' );
	}
	/**
	 * Read the current scan-session descriptor.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function inspect_session( array $request ): array {
		$fingerprint = $this->validate_lookup( $request );
		if ( null === $fingerprint ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		$row = $this->read_session( $tables, $fingerprint );
		return 'accepted' === $row['state'] ? self::success( $this->descriptor( $row['row'] ) ) : self::failure( 'not_found' === $row['state'] ? 'not_found' : 'transient_failure', 'not_found' === $row['state'] ? 'failed' : 'unavailable' );
	}

	/**
	 * Read the source's active session, keyed or a legacy NULL-key one, or none.
	 *
	 * @param array<array-key,mixed> $request Exactly schema_version and source_id.
	 * @return array<string,mixed>
	 */
	public function active_session( array $request ): array {
		if ( array_keys( $request ) !== array( 'schema_version', 'source_id' ) || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! self::valid_positive_input( $request['source_id'] ?? null ) ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		$row = $this->row( "SELECT {$this->session_columns()} FROM {$tables['sessions']} ss LEFT JOIN {$tables['sources']} s ON s.id = ss.source_id WHERE ss.source_id = %d AND ss.lifecycle_state = 'active' ORDER BY ss.id ASC LIMIT 1", array( (int) $request['source_id'] ) );
		if ( false === $row ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		if ( null === $row ) {
			return self::active( null );
		}
		$session = self::normalize_session( $row );
		return null === $session ? self::failure( 'transient_failure', 'unavailable' ) : self::active( $this->descriptor( $session ) );
	}

	/**
	 * Read the open (prepared or active) sessions of one source, oldest first.
	 *
	 * @param array<array-key,mixed> $request Exactly schema_version, source_uuid and limit.
	 * @return array<string,mixed>
	 */
	public function open_sessions( array $request ): array {
		if ( array_keys( $request ) !== array( 'schema_version', 'source_uuid', 'limit' ) || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! self::valid_uuid( $request['source_uuid'] ?? null ) || ! self::valid_positive_input( $request['limit'] ?? null ) || self::MAX_PAGE_SIZE < $request['limit'] ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		$rows = $this->rows( "SELECT {$this->session_columns()} FROM {$tables['sessions']} ss INNER JOIN {$tables['sources']} s ON s.id = ss.source_id WHERE s.source_uuid = %s AND ss.lifecycle_state IN ('prepared', 'active') ORDER BY ss.id ASC LIMIT %d", array( $request['source_uuid'], (int) $request['limit'] ) );
		if ( null === $rows ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		$sessions = array();
		foreach ( $rows as $row ) {
			$session = self::normalize_session( $row );
			if ( null === $session ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}
			$sessions[] = $this->descriptor( $session );
		}
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'sessions'       => $sessions,
			'reason_code'    => 'accepted',
		);
	}

	/**
	 * Read the latest sessions of one source, newest first, and its last ended time.
	 *
	 * @param array<array-key,mixed> $request Exactly schema_version, source_uuid and limit.
	 * @return array<string,mixed>
	 */
	public function source_sessions( array $request ): array {
		if ( array_keys( $request ) !== array( 'schema_version', 'source_uuid', 'limit' ) || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! self::valid_uuid( $request['source_uuid'] ?? null ) || ! self::valid_positive_input( $request['limit'] ?? null ) || self::MAX_PAGE_SIZE < $request['limit'] ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		$rows = $this->rows( "SELECT {$this->session_columns()} FROM {$tables['sessions']} ss INNER JOIN {$tables['sources']} s ON s.id = ss.source_id WHERE s.source_uuid = %s ORDER BY ss.id DESC LIMIT %d", array( $request['source_uuid'], (int) $request['limit'] ) );
		if ( null === $rows ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		$sessions = array();
		foreach ( $rows as $row ) {
			$session = self::normalize_session( $row );
			if ( null === $session ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}
			$sessions[] = $this->descriptor( $session );
		}
		$latest = $this->row( "SELECT ss.completed_at FROM {$tables['sessions']} ss INNER JOIN {$tables['sources']} s ON s.id = ss.source_id WHERE s.source_uuid = %s AND ss.completed_at IS NOT NULL ORDER BY ss.completed_at DESC, ss.id DESC LIMIT 1", array( $request['source_uuid'] ) );
		if ( false === $latest ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		$latest_completed_at = null;
		if ( null !== $latest ) {
			if ( array( 'completed_at' ) !== array_keys( $latest ) || ! self::valid_timestamp( $latest['completed_at'] ) ) {
				return self::failure( 'transient_failure', 'unavailable' );
			}
			$latest_completed_at = $latest['completed_at'];
		}
		return array(
			'schema_version'      => self::SCHEMA_VERSION,
			'state'               => 'ok',
			'sessions'            => $sessions,
			'latest_completed_at' => $latest_completed_at,
			'reason_code'         => 'accepted',
		);
	}

	/**
	 * List the source's present objects not seen since the scan started.
	 *
	 * An object is seen in a scan when its last observation is at or after
	 * the scan's creation. The read is a handoff for reconciliation run right
	 * after completion: it refuses with a `superseded` conflict when another
	 * session of the source is active, or completed or failed at or after this
	 * scan's completion (the same second included), since that session's
	 * sightings may have removed objects from this scan's list. This read does
	 * not decide that an object is missing: folder pruning and the missing
	 * brake belong to reconciliation.
	 *
	 * @param array<array-key,mixed> $request Exactly schema_version, scan_ref, after_id and limit.
	 * @return array<string,mixed>
	 */
	public function unseen_objects( array $request ): array {
		if ( array_keys( $request ) !== array( 'schema_version', 'scan_ref', 'after_id', 'limit' ) || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! self::valid_scan_ref( $request['scan_ref'] ?? null ) || ( 0 !== ( $request['after_id'] ?? null ) && ! self::valid_positive_input( $request['after_id'] ?? null ) ) || ! self::valid_positive_input( $request['limit'] ?? null ) || self::MAX_PAGE_SIZE < $request['limit'] ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		$session = $this->read_session( $tables, hash( 'sha256', $request['scan_ref'] ) );
		if ( 'accepted' !== $session['state'] ) {
			return self::failure( 'not_found' === $session['state'] ? 'not_found' : 'transient_failure', 'not_found' === $session['state'] ? 'failed' : 'unavailable' );
		}
		if ( ! $this->begin_transaction() ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		try {
			$source_id = $session['row']['source_id'];
			$locked    = $this->row( "SELECT id FROM {$tables['sources']} WHERE id = %d LIMIT 1 FOR UPDATE", array( $source_id ) );
			if ( ! is_array( $locked ) || array( 'id' ) !== array_keys( $locked ) || self::positive_int( $locked['id'] ) !== $source_id ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			$session = $this->read_session( $tables, hash( 'sha256', $request['scan_ref'] ), true );
			if ( 'accepted' !== $session['state'] ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			if ( 'completed' !== $session['row']['lifecycle_state'] ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			$superseding = $this->row( self::superseding_scan_sql( $tables['sessions'] ), array( $session['row']['source_id'], $session['row']['id'], $session['row']['completed_at'] ) );
			if ( false === $superseding ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( null !== $superseding ) {
				return $this->abort( 'superseded', 'conflict' );
			}
			$rows = $this->rows( "SELECT id, object_uuid, locator_ref, observation_state, observation_revision, last_observed_at FROM {$tables['objects']} WHERE source_id = %d AND observation_state = 'available' AND last_observed_at < %s AND id > %d ORDER BY id ASC LIMIT %d", array( $session['row']['source_id'], $session['row']['created_at'], (int) $request['after_id'], (int) $request['limit'] ) );
			if ( null === $rows ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$objects = array();
			foreach ( $rows as $row ) {
				$object = array( 'id', 'object_uuid', 'locator_ref', 'observation_state', 'observation_revision', 'last_observed_at' ) === array_keys( $row ) && null !== self::positive_int( $row['id'] ) && self::valid_uuid( $row['object_uuid'] ) && Free_Library_Local_Mount_Allowlist::valid_locator( $row['locator_ref'] ) && 'available' === $row['observation_state'] && null !== self::positive_int( $row['observation_revision'] ) && self::valid_timestamp( $row['last_observed_at'] ) ? array(
					'id'                   => self::positive_int( $row['id'] ),
					'object_uuid'          => $row['object_uuid'],
					'source_locator'       => $row['locator_ref'],
					'observation_revision' => self::positive_int( $row['observation_revision'] ),
					'last_observed_at'     => $row['last_observed_at'],
				) : null;
				if ( null === $object ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
				$objects[] = $object;
			}
			if ( ! $this->rollback() ) {
				return self::failure( 'rollback_unconfirmed', 'unavailable' );
			}
			$last = end( $objects );
			return array(
				'schema_version' => self::SCHEMA_VERSION,
				'state'          => 'ok',
				'objects'        => $objects,
				'next_after_id'  => count( $objects ) === (int) $request['limit'] && is_array( $last ) ? $last['id'] : null,
				'reason_code'    => 'accepted',
			);
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		}
	}
	/**
	 * The statement that finds a session which supersedes a completed scan's
	 * list of unseen objects: one that is active, or that ended at or after the
	 * scan did. Bind the source id, the scan's session id and its completion.
	 *
	 * @param string $sessions Sessions table.
	 */
	public static function superseding_scan_sql( string $sessions ): string {
		return "SELECT scan_ref FROM {$sessions} WHERE source_id = %d AND id <> %d AND ( lifecycle_state = 'active' OR ( " . self::ENDED_SCAN_SQL . ' AND completed_at >= %s ) ) ORDER BY id ASC LIMIT 1';
	}

	/**
	 * Load the verified cursor for the requested session revision.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function load_cursor( array $request ): array {
		if ( array_keys( $request ) !== array( 'schema_version', 'scan_ref', 'revision', 'cursor_fingerprint' ) || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! self::valid_scan_ref( $request['scan_ref'] ?? null ) || ! self::valid_positive_input( $request['revision'] ?? null ) || ! self::valid_fingerprint( $request['cursor_fingerprint'] ?? null ) ) {
			return self::failure( 'invalid_request' ); }
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'transient_failure', 'unavailable' );
		}
		$row = $this->read_session( $tables, hash( 'sha256', $request['scan_ref'] ) );
		if ( 'accepted' !== $row['state'] ) {
			return self::failure( 'not_found' === $row['state'] ? 'not_found' : 'transient_failure', 'not_found' === $row['state'] ? 'failed' : 'unavailable' ); }
		$session = $row['row'];
		if ( self::positive_int( $request['revision'] ) !== $session['revision'] || ! hash_equals( $session['cursor_fingerprint'], $request['cursor_fingerprint'] ) ) {
			return self::failure( 'conflict', 'conflict' ); }
		$cursor = self::cursor_from_payload( $session['cursor_state'], $session['cursor_fingerprint'], $session['traversal_contract_version'] );
		return null === $cursor ? self::failure( 'transient_failure', 'unavailable' ) : array(
			'schema_version'     => self::SCHEMA_VERSION,
			'state'              => 'ok',
			'cursor'             => $cursor,
			'cursor_fingerprint' => $session['cursor_fingerprint'],
			'reason_code'        => 'accepted',
		);
	}
	/**
	 * Persist one bounded observation page under the session transaction.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function apply_page( array $request ): array {
		$command = $this->validate_page( $request );
		if ( null === $command ) {
			return self::failure( 'invalid_request' );
		}
		$timestamp = $this->now();
		if ( null === $timestamp ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		if ( ! $this->begin_transaction() ) {
			return self::failure( 'transient_failure', 'unavailable' ); }
		try {
			$session_result = $this->read_session( $tables, $command['scan_fingerprint'], true );
			if ( 'accepted' !== $session_result['state'] ) {
				return $this->abort( 'conflict', 'conflict' ); }
			$session = $session_result['row'];
			if ( ! $this->current_source_matches( $tables, $session ) ) {
				return $this->abort( 'conflict', 'conflict' ); }
			$claim_blocker = $this->claim_blocker( $tables, $session );
			if ( false === $claim_blocker ) {
				return $this->abort( 'transient_failure', 'unavailable' ); }
			if ( null !== $claim_blocker ) {
				return $this->abort_in_progress( $claim_blocker ); }
			$stale_claim = $this->stale_claim( $tables, $session );
			if ( false === $stale_claim ) {
				return $this->abort( 'transient_failure', 'unavailable' ); }
			if ( true === $stale_claim ) {
				return $this->abort_stale(); }
			$replay = $this->replayed_page( $tables, $session, $command );
			if ( null !== $replay ) {
				if ( ! $this->rollback() ) {
					return self::failure( 'rollback_unconfirmed', 'unavailable' ); }
				return $replay ? self::success( $this->descriptor( $session ) ) : self::failure( 'conflict', 'conflict' ); }
			if ( ! $this->page_precondition( $session, $command ) ) {
				return $this->abort( 'conflict', 'conflict' ); }
			if ( 0 === $command['delta'] && $session['cursor_fingerprint'] === $command['cursor_fingerprint'] ) {
				return $this->abort( 'invalid_request' ); }
			$memberships = array();
			foreach ( $command['observations'] as $observation ) {
				$observation = self::bind_observation( $session, $observation );
				if ( null === $observation ) {
					return $this->abort( 'transient_failure', 'unavailable' ); }
				$existing_membership = $this->membership_exists_for_identity( $tables, $session, $observation );
				if ( null === $existing_membership ) {
					return $this->abort( 'transient_failure', 'unavailable' ); }
				if ( $existing_membership ) {
					return $this->abort( 'conflict', 'conflict' ); }
				$object = $this->upsert_observation( $tables, $session, $observation, $timestamp );
				if ( null === $object || ! $this->insert_membership( $tables, $session, $object, $observation['evidence_fingerprint'], $timestamp ) ) {
					return $this->abort( 'transient_failure', 'unavailable' ); }
				$memberships[] = array(
					'source_object_id'                   => $object['id'],
					'object_uuid'                        => $object['object_uuid'],
					'source_object_observation_revision' => $object['observation_revision'],
					'evidence_fingerprint'               => $observation['evidence_fingerprint'],
					'created_at'                         => $timestamp,
				);
			}
			$next = $this->next_session( $session, $command, $timestamp );
			if ( ! $this->release_terminal_claim( $tables, $session, $next ) ) {
				return $this->abort( 'transient_failure', 'unavailable' ); }
			if ( ! $this->cas_session_page( $tables, $session, $next ) ) {
				$claim_holder = $this->claim_failure_ref( $tables, $session, $next );
				return null === $claim_holder ? $this->abort( 'conflict', 'conflict' ) : $this->abort_in_progress( $claim_holder ); }
			$this->commit();
			if ( $this->rollback_unconfirmed ) {
				return self::failure( 'rollback_unconfirmed', 'unavailable' );
			}
			$postcondition = $this->page_postcondition( $tables, $next, $memberships );
			return $postcondition ? self::success( $this->descriptor( $next ) ) : self::failure( 'transient_failure', 'unavailable' );
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		}
	}

	/**
	 * Apply one bounded mixed discovery page.  This additive command carries
	 * findings without changing apply_page()'s observation-only contract.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function apply_discovery_page( array $request ): array {
		$command = $this->validate_discovery_page( $request );
		if ( null === $command ) {
			return self::failure( 'invalid_request' );
		}
		$timestamp = $this->now();
		if ( null === $timestamp ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		return $this->apply_discovery_page_command( $command, $tables, $timestamp, null );
	}

	/**
	 * Apply one mixed discovery page while proving the exact ready-spool
	 * authority used to produce it.  This additive operation is intentionally
	 * separate from apply_discovery_page(), whose v1/v2 contract is unchanged.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function apply_ready_spool_discovery_page( array $request ): array {
		$keys = array( 'schema_version', 'scan_ref', 'expected_revision', 'expected_cursor_fingerprint', 'expected_counts', 'next_cursor', 'observations', 'findings', 'actor', 'spool_authority' );
		if ( array_keys( $request ) !== $keys || ! is_array( $request['spool_authority'] ?? null ) ) {
			return self::failure( 'invalid_request' );
		}
		$authority = self::validate_spool_authority( $request['spool_authority'] );
		$base      = $request;
		unset( $base['spool_authority'] );
		$command = $this->validate_discovery_page( $base );
		if ( null === $command || 3 !== $command['cursor_version'] || null === $authority || ! self::cursor_spool_matches_authority( $command, $authority ) ) {
			return self::failure( 'invalid_request' );
		}
		$timestamp = $this->now();
		if ( null === $timestamp ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		return $this->apply_discovery_page_command( $command, $tables, $timestamp, $authority );
	}

	/**
	 * Shared mixed-page transaction.  The authority branch runs only after the
	 * existing replay proof and page precondition, so a committed final page can
	 * replay after its spool has been purged and terminalization cannot invert
	 * the session-first lock order.
	 *
	 * @param array<array-key,mixed>   $command Command record supplied by the owning operation.
	 * @param array<string,string>     $tables Constructed canonical table mappings.
	 * @param string                   $timestamp Timestamp.
	 * @param array<string,mixed>|null $authority Supplied spool authority fields.
	 * @return array<string,mixed>
	 */
	private function apply_discovery_page_command( array $command, array $tables, string $timestamp, ?array $authority ): array {
		if ( ! $this->begin_transaction() ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		try {
			$session_result = $this->read_session( $tables, $command['scan_fingerprint'], true );
			if ( 'accepted' !== $session_result['state'] ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			$session = $session_result['row'];
			if ( ! $this->current_source_matches( $tables, $session ) ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			$claim_blocker = $this->claim_blocker( $tables, $session );
			if ( false === $claim_blocker ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( null !== $claim_blocker ) {
				return $this->abort_in_progress( $claim_blocker );
			}
			$stale_claim = $this->stale_claim( $tables, $session );
			if ( false === $stale_claim ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( true === $stale_claim ) {
				return $this->abort_stale();
			}
			$replay = $this->replayed_discovery_page( $tables, $session, $command );
			if ( null !== $replay ) {
				if ( ! $this->rollback() ) {
					return self::failure( 'rollback_unconfirmed', 'unavailable' );
				}
				return $replay ? self::success( $this->descriptor( $session ) ) : self::failure( 'conflict', 'conflict' );
			}
			if ( ! $this->discovery_page_precondition( $session, $command ) ) {
				return $this->abort( 'conflict', 'conflict' );
			}
			if ( null !== $authority ) {
				$spool = $this->ready_spool_for_page( $tables, $session, $authority );
				if ( null === $spool ) {
					return $this->abort( 'conflict', 'conflict' );
				}
				if ( false === $spool ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
			}
			if ( 0 === $command['delta'] && $session['cursor_fingerprint'] === $command['cursor_fingerprint'] ) {
				return $this->abort( 'invalid_request' );
			}
			$memberships = array();
			$touch       = array();
			foreach ( $command['observations'] as $observation ) {
				$observation = self::bind_observation( $session, $observation );
				if ( null === $observation ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
				$existing_membership = $this->membership_exists_for_identity( $tables, $session, $observation );
				if ( null === $existing_membership ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
				if ( $existing_membership ) {
					// One object has at most one entry per scan. A later sighting
					// with the same evidence stays a touch; different evidence is a
					// change, so the object advances and the entry follows the
					// latest sighting in this scan.
					$object = $this->read_object_for_identity( $tables, $session, $observation, true );
					if ( null === $object ) {
						return $this->abort( 'transient_failure', 'unavailable' );
					}
					if ( hash_equals( $object['evidence_fingerprint'], $observation['evidence_fingerprint'] ) ) {
						$touch[ $object['id'] ] = $object['observation_revision'];
						continue;
					}
					$entry = $this->membership_for_object( $tables, $session, $object );
					if ( null === $entry ) {
						return $this->abort( 'transient_failure', 'unavailable' );
					}
					$changed = $this->upsert_observation( $tables, $session, $observation, $timestamp, true );
					if ( null === $changed || true === ( $changed['unchanged'] ?? false ) || ! $this->update_membership( $tables, $entry, $changed, $observation['evidence_fingerprint'] ) ) {
						return $this->abort( 'transient_failure', 'unavailable' );
					}
					unset( $touch[ $changed['id'] ] );
					$memberships[ $changed['id'] ] = array(
						'source_object_id'                   => $changed['id'],
						'object_uuid'                        => $changed['object_uuid'],
						'source_object_observation_revision' => $changed['observation_revision'],
						'evidence_fingerprint'               => $observation['evidence_fingerprint'],
						'created_at'                         => $entry['created_at'],
					);
					continue;
				}
				$object = $this->upsert_observation( $tables, $session, $observation, $timestamp, true );
				if ( null === $object ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
				$unchanged = true === ( $object['unchanged'] ?? false );
				if ( ! $unchanged ) {
					// A later changed sighting supersedes an earlier deferred touch.
					unset( $touch[ $object['id'] ] );
					if ( ! $this->insert_membership( $tables, $session, $object, $observation['evidence_fingerprint'], $timestamp ) ) {
						return $this->abort( 'transient_failure', 'unavailable' );
					}
					$memberships[ $object['id'] ] = array(
						'source_object_id'                   => $object['id'],
						'object_uuid'                        => $object['object_uuid'],
						'source_object_observation_revision' => $object['observation_revision'],
						'evidence_fingerprint'               => $observation['evidence_fingerprint'],
						'created_at'                         => $timestamp,
					);
				} else {
					$touch[ $object['id'] ] = $object['observation_revision'];
				}
			}
			if ( array() !== $touch ) {
				foreach ( array_chunk( array_keys( $touch ), self::MAX_TOUCH_BATCH ) as $chunk ) {
					if ( ! $this->touch_objects( $tables, $chunk, $timestamp, $session['source_configuration_generation'] ) ) {
						return $this->abort( 'transient_failure', 'unavailable' );
					}
				}
			}
			$findings = array();
			foreach ( $command['findings'] as $finding ) {
				$exists = $this->finding_exists( $tables, $session, $finding['entry_fingerprint'] );
				if ( null === $exists ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
				if ( $exists ) {
					return $this->abort( 'conflict', 'conflict' );
				}
				if ( ! $this->insert_finding( $tables, $session, $finding, $timestamp ) ) {
					return $this->abort( 'transient_failure', 'unavailable' );
				}
				$findings[] = array(
					'entry_fingerprint'    => $finding['entry_fingerprint'],
					'evidence_fingerprint' => $finding['evidence_fingerprint'],
					'reason_code'          => $finding['reason_code'],
					'created_at'           => $timestamp,
				);
			}
			$next = $this->next_discovery_session( $session, $command, $timestamp );
			if ( ! $this->release_terminal_claim( $tables, $session, $next ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( ! $this->cas_session_page( $tables, $session, $next ) ) {
				$claim_holder = $this->claim_failure_ref( $tables, $session, $next );
				return null === $claim_holder ? $this->abort( 'conflict', 'conflict' ) : $this->abort_in_progress( $claim_holder );
			}
			$this->commit();
			if ( $this->rollback_unconfirmed ) {
				return self::failure( 'rollback_unconfirmed', 'unavailable' );
			}
			return $this->discovery_page_postcondition( $tables, $next, $memberships, $findings, $touch ) ? self::success( $this->descriptor( $next ) ) : self::failure( 'transient_failure', 'unavailable' );
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		}
	}
	/**
	 * Complete the exact current session after its cursor is exhausted.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function complete_session( array $request ): array {
		if ( array_keys( $request ) !== array( 'schema_version', 'scan_ref', 'expected_revision', 'expected_cursor_fingerprint', 'actor' ) || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! self::valid_scan_ref( $request['scan_ref'] ?? null ) || ! self::valid_positive_input( $request['expected_revision'] ?? null ) || ! self::valid_fingerprint( $request['expected_cursor_fingerprint'] ?? null ) || ! self::valid_positive_input( $request['actor'] ?? null ) ) {
			return self::failure( 'invalid_request' ); }
		$timestamp = $this->now();
		$failure   = $this->schema_ready();
		$tables    = $this->tables();
		if ( null === $timestamp || null !== $failure || null === $tables || ! $this->begin_transaction() ) {
			return $failure ?? self::failure( 'transient_failure', 'unavailable' );
		}
		try {
			$result = $this->read_session( $tables, hash( 'sha256', $request['scan_ref'] ), true );
			if ( 'accepted' !== $result['state'] || 'active' !== $result['row']['lifecycle_state'] || self::positive_int( $request['expected_revision'] ) !== $result['row']['revision'] || self::MAX_COUNT <= $result['row']['revision'] || ! hash_equals( $result['row']['cursor_fingerprint'], $request['expected_cursor_fingerprint'] ) || ! self::cursor_completed( $result['row']['cursor_state'], $result['row']['cursor_fingerprint'], $result['row']['traversal_contract_version'] ) || ! $this->current_source_matches( $tables, $result['row'] ) ) {
				return $this->abort( 'conflict', 'conflict' ); }
			$next                    = $result['row'];
			$next['lifecycle_state'] = 'completed';
			++$next['revision'];
			$next['updated_by']       = self::positive_int( $request['actor'] );
			$next['updated_at']       = $timestamp;
			$next['completed_at']     = $timestamp;
			$next['active_source_id'] = null;
			if ( ! $this->cas_terminal( $tables, $result['row'], $next, 'completed' ) ) {
				return $this->abort( 'conflict', 'conflict' ); }
			$this->commit();
			if ( $this->rollback_unconfirmed ) {
				return self::failure( 'rollback_unconfirmed', 'unavailable' );
			}
			return $this->read_session_exact( $tables, $next ) ? self::success( $this->descriptor( $next ) ) : self::failure( 'transient_failure', 'unavailable' );
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' ); }
	}

	/**
	 * Fail the exact current prepared or active session and release its source claim.
	 *
	 * A source that was disabled or reconfigured must not strand its active
	 * session: this transition keeps the session's own revision and cursor
	 * fences but deliberately does not reprove the source's enabled state or
	 * configuration generation, so the claim is always released.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function fail_session( array $request ): array {
		if ( array_keys( $request ) !== array( 'schema_version', 'scan_ref', 'expected_revision', 'expected_cursor_fingerprint', 'actor' ) || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! self::valid_scan_ref( $request['scan_ref'] ?? null ) || ! self::valid_positive_input( $request['expected_revision'] ?? null ) || ! self::valid_fingerprint( $request['expected_cursor_fingerprint'] ?? null ) || ! self::valid_positive_input( $request['actor'] ?? null ) ) {
			return self::failure( 'invalid_request' ); }
		$timestamp = $this->now();
		$failure   = $this->schema_ready();
		$tables    = $this->tables();
		if ( null === $timestamp || null !== $failure || null === $tables || ! $this->begin_transaction() ) {
			return $failure ?? self::failure( 'transient_failure', 'unavailable' );
		}
		try {
			$result = $this->read_session( $tables, hash( 'sha256', $request['scan_ref'] ), true );
			if ( 'accepted' !== $result['state'] || ! in_array( $result['row']['lifecycle_state'], array( 'prepared', 'active' ), true ) || self::positive_int( $request['expected_revision'] ) !== $result['row']['revision'] || self::MAX_COUNT <= $result['row']['revision'] || ! hash_equals( $result['row']['cursor_fingerprint'], $request['expected_cursor_fingerprint'] ) ) {
				return $this->abort( 'conflict', 'conflict' ); }
			$next                    = $result['row'];
			$next['lifecycle_state'] = 'failed';
			++$next['revision'];
			$next['updated_by']       = self::positive_int( $request['actor'] );
			$next['updated_at']       = $timestamp;
			$next['completed_at']     = $timestamp;
			$next['active_source_id'] = null;
			if ( ! $this->cas_terminal( $tables, $result['row'], $next, 'failed' ) ) {
				return $this->abort( 'conflict', 'conflict' ); }
			$this->commit();
			if ( $this->rollback_unconfirmed ) {
				return self::failure( 'rollback_unconfirmed', 'unavailable' );
			}
			return $this->read_session_exact( $tables, $next ) ? self::success( $this->descriptor( $next ) ) : self::failure( 'transient_failure', 'unavailable' );
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' ); }
	}
	/**
	 * Compare completed scan membership with current source evidence.
	 *
	 * For discovery pages this covers recorded members only (ADR-0034's
	 * amendment): unchanged sightings write no membership row, so a `current`
	 * result is not a whole-scan currency proof. Later changes to objects seen
	 * unchanged are found by reconciliation.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function review_status( array $request ): array {
		$fingerprint = $this->validate_lookup( $request );
		if ( null === $fingerprint ) {
			return self::review( 'invalid' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::review( 'invalid' );
		}
		$session = $this->read_session( $tables, $fingerprint );
		if ( 'not_found' === $session['state'] ) {
			return self::review( 'not_found' ); }
		if ( 'accepted' !== $session['state'] || 'completed' !== $session['row']['lifecycle_state'] ) {
			return self::review( 'invalid' ); }
		if ( ! $this->current_source_matches( $tables, $session['row'] ) ) {
			return self::review( 'stale' ); }
		$entries = $this->read_memberships( $tables, $session['row']['id'] );
		if ( null === $entries ) {
			return self::review( 'invalid' ); }
		if ( count( $entries ) > $session['row']['observed_count'] + $session['row']['finding_count'] || $session['row']['examined_count'] !== $session['row']['observed_count'] + $session['row']['finding_count'] ) {
			return self::review( 'invalid' ); }
		foreach ( $entries as $entry ) {
			if ( ! is_array( $entry ) ) {
				return self::review( 'invalid' );
			}
			$status = $this->review_entry_status( $entry, $session['row'] );
			if ( 'invalid' === $status ) {
				return self::review( 'invalid' ); }
			if ( 'stale' === $status ) {
				return self::review( 'stale' ); }
		}
		return self::review( 'current' );
	}

	/**
	 * Admit the raw creation request and canonical initial cursor.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed>|null
	 */
	private function validate_create( array $request ): ?array {
		$keys = array( 'schema_version', 'scan_ref', 'source_uuid', 'source_configuration_generation', 'traversal_contract_version', 'traversal_policy_fingerprint', 'initial_cursor', 'actor' );
		if ( array_keys( $request ) !== $keys || self::SCHEMA_VERSION !== $request['schema_version'] || ! self::valid_scan_ref( $request['scan_ref'] ) || ! self::valid_uuid( $request['source_uuid'] ) || ! self::valid_positive_input( $request['source_configuration_generation'] ) || ! self::valid_traversal_contract( $request['traversal_contract_version'] ) || ! self::valid_fingerprint( $request['traversal_policy_fingerprint'] ) || ! self::valid_positive_input( $request['actor'] ) || ! is_array( $request['initial_cursor'] ) ) {
			return null; }
		$cursor = self::canonical_cursor( $request['initial_cursor'], true, $request['traversal_contract_version'] );
		if ( null === $cursor ) {
			return null; }
		return array(
			'scan_ref'                        => $request['scan_ref'],
			'scan_fingerprint'                => hash( 'sha256', $request['scan_ref'] ),
			'source_uuid'                     => $request['source_uuid'],
			'source_configuration_generation' => $request['source_configuration_generation'],
			'traversal_contract_version'      => $request['traversal_contract_version'],
			'traversal_policy_fingerprint'    => $request['traversal_policy_fingerprint'],
			'cursor_state'                    => $cursor['payload'],
			'cursor_fingerprint'              => $cursor['fingerprint'],
			'actor'                           => $request['actor'],
		);
	}

	/**
	 * Admit the raw lookup request and derive its fingerprint.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return string|null
	 */
	private function validate_lookup( array $request ): ?string {
		$keys = array( 'schema_version', 'scan_ref' );
		return array_keys( $request ) === $keys && self::SCHEMA_VERSION === ( $request['schema_version'] ?? null ) && self::valid_scan_ref( $request['scan_ref'] ?? null ) ? hash( 'sha256', $request['scan_ref'] ) : null;
	}

	/**
	 * Admit the raw observation page and canonical next cursor.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed>|null
	 */
	private function validate_page( array $request ): ?array {
		$keys = array( 'schema_version', 'scan_ref', 'expected_revision', 'expected_cursor_fingerprint', 'expected_counts', 'next_cursor', 'observations', 'actor' );
		if ( array_keys( $request ) !== $keys || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! self::valid_scan_ref( $request['scan_ref'] ?? null ) || ! self::valid_positive_input( $request['expected_revision'] ?? null ) || ! self::valid_input_counts( $request['expected_counts'] ?? null ) || ! self::valid_fingerprint( $request['expected_cursor_fingerprint'] ?? null ) || ! is_array( $request['next_cursor'] ?? null ) || ! is_array( $request['observations'] ?? null ) || self::MAX_PAGE_SIZE < count( $request['observations'] ) || ! self::valid_positive_input( $request['actor'] ?? null ) ) {
			return null; }
		$cursor = self::canonical_cursor( $request['next_cursor'], false );
		if ( null === $cursor ) {
			return null; }
		$observations = array();
		$identities   = array();
		foreach ( $request['observations'] as $observation ) {
			$validated = self::validate_observation( $observation );
			if ( null === $validated || isset( $identities[ $validated['locator_fingerprint'] ] ) ) {
				return null; }
			$identities[ $validated['locator_fingerprint'] ] = true;
			$observations[]                                  = $validated;
		}
		if ( array() === $observations && self::initial_cursor_payload( $cursor ) ) {
			return null; }
		return array(
			'scan_fingerprint'            => hash( 'sha256', $request['scan_ref'] ),
			'expected_revision'           => $request['expected_revision'],
			'expected_cursor_fingerprint' => $request['expected_cursor_fingerprint'],
			'expected_counts'             => $request['expected_counts'],
			'cursor_state'                => $cursor['payload'],
			'cursor_fingerprint'          => $cursor['fingerprint'],
			'cursor_version'              => $cursor['version'],
			'observations'                => $observations,
			'findings'                    => array(),
			'delta'                       => count( $observations ),
			'actor'                       => $request['actor'],
		);
	}

	/**
	 * Admit the raw mixed page and canonical next cursor.
	 *
	 * @param array<array-key,mixed> $request Raw request fields, validated by this operation.
	 * @return array<string,mixed>|null
	 */
	private function validate_discovery_page( array $request ): ?array {
		$keys = array( 'schema_version', 'scan_ref', 'expected_revision', 'expected_cursor_fingerprint', 'expected_counts', 'next_cursor', 'observations', 'findings', 'actor' );
		if ( array_keys( $request ) !== $keys || self::SCHEMA_VERSION !== ( $request['schema_version'] ?? null ) || ! self::valid_scan_ref( $request['scan_ref'] ?? null ) || ! self::valid_positive_input( $request['expected_revision'] ?? null ) || ! self::valid_input_counts( $request['expected_counts'] ?? null ) || ! self::valid_fingerprint( $request['expected_cursor_fingerprint'] ?? null ) || ! is_array( $request['next_cursor'] ?? null ) || ! is_array( $request['observations'] ?? null ) || ! is_array( $request['findings'] ?? null ) || self::MAX_PAGE_SIZE < count( $request['observations'] ) + count( $request['findings'] ) || ! self::valid_positive_input( $request['actor'] ?? null ) ) {
			return null;
		}
		$cursor = self::canonical_cursor( $request['next_cursor'], false );
		if ( null === $cursor ) {
			return null;
		}
		$observations = array();
		foreach ( $request['observations'] as $observation ) {
			$validated = self::validate_observation( $observation );
			// A repeated identity is a second sighting of one object in the scan,
			// not a malformed page: the page loop records it once and continues.
			if ( null === $validated ) {
				return null;
			}
			$observations[] = $validated;
		}
		$findings     = array();
		$fingerprints = array();
		foreach ( $request['findings'] as $finding ) {
			$validated = self::validate_finding( $finding );
			if ( null === $validated || isset( $fingerprints[ $validated['entry_fingerprint'] ] ) ) {
				return null;
			}
			$fingerprints[ $validated['entry_fingerprint'] ] = true;
			$findings[]                                      = $validated;
		}
		$delta = count( $observations ) + count( $findings );
		if ( 0 === $delta && self::initial_cursor_payload( $cursor ) ) {
			return null;
		}
		return array(
			'scan_fingerprint'            => hash( 'sha256', $request['scan_ref'] ),
			'expected_revision'           => $request['expected_revision'],
			'expected_cursor_fingerprint' => $request['expected_cursor_fingerprint'],
			'expected_counts'             => $request['expected_counts'],
			'cursor_state'                => $cursor['payload'],
			'cursor_fingerprint'          => $cursor['fingerprint'],
			'cursor_version'              => $cursor['version'],
			'observations'                => $observations,
			'findings'                    => $findings,
			'delta'                       => $delta,
			'actor'                       => $request['actor'],
		);
	}

	/**
	 * Validate the producer-owned, path-free ready-spool authority document.
	 *
	 * @param mixed $authority Supplied spool authority fields.
	 * @return array<string,mixed>|null
	 */
	private static function validate_spool_authority( $authority ): ?array {
		$keys = array( 'spool_ref', 'revision', 'manifest_fingerprint', 'expected_entry_count', 'expected_byte_count', 'directory_fingerprint', 'directory_identity_fingerprint', 'producer_kind', 'producer_contract_version' );
		if ( ! is_array( $authority ) || array_keys( $authority ) !== $keys || ! self::valid_spool_ref( $authority['spool_ref'] ?? null ) || ! self::valid_positive_input( $authority['revision'] ?? null ) || ! self::valid_fingerprint( $authority['manifest_fingerprint'] ?? null ) || ! self::valid_input_count( $authority['expected_entry_count'] ?? null ) || ! self::valid_input_count( $authority['expected_byte_count'] ?? null ) || ! self::valid_fingerprint( $authority['directory_fingerprint'] ?? null ) || ! self::valid_fingerprint( $authority['directory_identity_fingerprint'] ?? null ) || 'linux_sqlite_find' !== ( $authority['producer_kind'] ?? null ) || 1 !== ( $authority['producer_contract_version'] ?? null ) ) {
			return null;
		}
		if ( 0 === $authority['expected_entry_count'] ? 0 !== $authority['expected_byte_count'] : $authority['expected_byte_count'] < $authority['expected_entry_count'] ) {
			return null;
		}
		return $authority;
	}

	/**
	 * Compare decoded spool-cursor fields with the supplied authority.
	 *
	 * @param array<array-key,mixed> $command Command record supplied by the owning operation.
	 * @param array<array-key,mixed> $authority Supplied spool authority fields.
	 */
	private static function cursor_spool_matches_authority( array $command, array $authority ): bool {
		try {
			$cursor = json_decode( $command['cursor_state'], true, 32, JSON_THROW_ON_ERROR );
		} catch ( Throwable $exception ) {
			return false;
		}
		if ( ! is_array( $cursor ) || 3 !== ( $cursor['schema_version'] ?? null ) ) {
			return false;
		}
		foreach ( array( 'spool_ref', 'spool_revision', 'manifest_fingerprint', 'expected_entry_count', 'expected_byte_count' ) as $field ) {
			if ( $cursor[ $field ] !== $authority[ 'spool_revision' === $field ? 'revision' : $field ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Lock and verify a ready spool after the owning scan session is locked.
	 * Null means a current but conflicting row; false means read or shape
	 * uncertainty.  The caller must not write in either case.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @param array<array-key,mixed> $authority Supplied spool authority fields.
	 * @return bool|null
	 */
	private function ready_spool_for_page( array $tables, array $session, array $authority ): ?bool {
		$columns = 'id, spool_uuid, scan_id, directory_fingerprint, directory_identity_fingerprint, producer_kind, producer_contract_version, producer_state_fingerprint, manifest_fingerprint, lifecycle_state, revision, entry_quota, byte_quota, expected_entry_count, expected_byte_count, persisted_entry_count, persisted_byte_count, created_by, updated_by, created_at, updated_at, ready_at, terminal_at';
		$row     = $this->row( "SELECT {$columns} FROM {$tables['spools']} WHERE spool_uuid = %s LIMIT 1 FOR UPDATE", array( substr( $authority['spool_ref'], 9 ) ) );
		if ( false === $row ) {
			return false;
		}
		if ( null === $row ) {
			return null;
		}
		$keys = array( 'id', 'spool_uuid', 'scan_id', 'directory_fingerprint', 'directory_identity_fingerprint', 'producer_kind', 'producer_contract_version', 'producer_state_fingerprint', 'manifest_fingerprint', 'lifecycle_state', 'revision', 'entry_quota', 'byte_quota', 'expected_entry_count', 'expected_byte_count', 'persisted_entry_count', 'persisted_byte_count', 'created_by', 'updated_by', 'created_at', 'updated_at', 'ready_at', 'terminal_at' );
		if ( array_keys( $row ) !== $keys ) {
			return false;
		}
		$positive = array();
		foreach ( array( 'id', 'scan_id', 'revision', 'entry_quota', 'byte_quota', 'created_by', 'updated_by' ) as $field ) {
			$positive[ $field ] = self::positive_int( $row[ $field ] );
			if ( null === $positive[ $field ] ) {
				return false;
			}
		}
		$count = array();
		foreach ( array( 'expected_entry_count', 'expected_byte_count', 'persisted_entry_count', 'persisted_byte_count' ) as $field ) {
			$count[ $field ] = null === $row[ $field ] ? null : self::count_int( $row[ $field ] );
			if ( null === $count[ $field ] ) {
				return false;
			}
		}
		if ( ! self::valid_uuid( $row['spool_uuid'] ) || ! self::valid_fingerprint( $row['directory_fingerprint'] ) || ! self::valid_fingerprint( $row['directory_identity_fingerprint'] ) || 'linux_sqlite_find' !== $row['producer_kind'] || 1 !== self::positive_int( $row['producer_contract_version'] ) || ! self::valid_fingerprint( $row['producer_state_fingerprint'] ) || ! self::valid_fingerprint( $row['manifest_fingerprint'] ) || 'ready' !== $row['lifecycle_state'] || ! self::valid_timestamp( $row['created_at'] ) || ! self::valid_timestamp( $row['updated_at'] ) || ! self::valid_timestamp( $row['ready_at'] ) || null !== $row['terminal_at'] ) {
			return false;
		}
		if ( $positive['revision'] !== $authority['revision'] || substr( $authority['spool_ref'], 9 ) !== $row['spool_uuid'] || $positive['scan_id'] !== $session['id'] || $row['directory_fingerprint'] !== $authority['directory_fingerprint'] || $row['directory_identity_fingerprint'] !== $authority['directory_identity_fingerprint'] || ! hash_equals( $row['manifest_fingerprint'], $authority['manifest_fingerprint'] ) || $count['expected_entry_count'] !== $authority['expected_entry_count'] || $count['expected_byte_count'] !== $authority['expected_byte_count'] || $count['persisted_entry_count'] !== $count['expected_entry_count'] || $count['persisted_byte_count'] !== $count['expected_byte_count'] || $count['expected_entry_count'] > $positive['entry_quota'] || $count['expected_byte_count'] > $positive['byte_quota'] || $positive['entry_quota'] > self::MAX_COUNT || $positive['byte_quota'] > self::MAX_COUNT || strcmp( $row['created_at'], $row['ready_at'] ) > 0 || strcmp( $row['ready_at'], $row['updated_at'] ) > 0 ) {
			return null;
		}
		return true;
	}

	/**
	 * Admit one raw discovery finding and its evidence fingerprint.
	 *
	 * @param mixed $finding Finding.
	 * @return array{entry_fingerprint:string,evidence_fingerprint:string,reason_code:string}|null
	 */
	private static function validate_finding( $finding ): ?array {
		$keys = array( 'entry_fingerprint', 'evidence_fingerprint', 'reason_code' );
		if ( ! is_array( $finding ) || array_keys( $finding ) !== $keys || ! self::valid_fingerprint( $finding['entry_fingerprint'] ) || ! self::valid_fingerprint( $finding['evidence_fingerprint'] ) || ! self::valid_finding_reason( $finding['reason_code'] ) || ! hash_equals( $finding['evidence_fingerprint'], self::finding_evidence_fingerprint( $finding['entry_fingerprint'], $finding['reason_code'] ) ) ) {
			return null;
		}
		return array(
			'entry_fingerprint'    => $finding['entry_fingerprint'],
			'evidence_fingerprint' => $finding['evidence_fingerprint'],
			'reason_code'          => $finding['reason_code'],
		);
	}

	/**
	 * Admit one raw observation and derive locator/display fields.
	 *
	 * @param mixed $observation Observation fields admitted inside this boundary.
	 * @return array<string,mixed>|null
	 */
	private static function validate_observation( $observation ): ?array {
		$keys = array( 'source_locator', 'media_type', 'size_bytes', 'modified_at', 'etag_fingerprint', 'checksum_algorithm', 'checksum_fingerprint' );
		if ( ! is_array( $observation ) || array_keys( $observation ) !== $keys || ! Free_Library_Local_Mount_Allowlist::valid_locator( $observation['source_locator'] ) || ! self::valid_nullable_text( $observation['media_type'], 191 ) || ! self::valid_nullable_input_count( $observation['size_bytes'] ) || ! self::valid_nullable_timestamp( $observation['modified_at'] ) || ! self::valid_nullable_fingerprint( $observation['etag_fingerprint'] ) || ! self::valid_nullable_algorithm( $observation['checksum_algorithm'] ) || ! self::valid_nullable_fingerprint( $observation['checksum_fingerprint'] ) || ( null === $observation['checksum_algorithm'] ) !== ( null === $observation['checksum_fingerprint'] ) ) {
			return null; }
		$parts   = explode( '/', $observation['source_locator'] );
		$display = end( $parts );
		if ( strlen( $display ) > 255 ) {
			return null; }
		$locator_fingerprint = hash( 'sha256', $observation['source_locator'] );
		return array(
			'source_locator'       => $observation['source_locator'],
			'locator_fingerprint'  => $locator_fingerprint,
			'display_name'         => $display,
			'media_type'           => $observation['media_type'],
			'size_bytes'           => $observation['size_bytes'],
			'modified_at'          => $observation['modified_at'],
			'etag_fingerprint'     => $observation['etag_fingerprint'],
			'checksum_algorithm'   => $observation['checksum_algorithm'],
			'checksum_fingerprint' => $observation['checksum_fingerprint'],
		);
	}

	/**
	 * Bind observation evidence to the supplied source-session identity.
	 *
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @param array<array-key,mixed> $observation Observation fields admitted inside this boundary.
	 * @return RawRecord|null
	 */
	private static function bind_observation( array $session, array $observation ): ?array {
		$observation['identity_kind'] = 'source_locator';
		$identity                     = Free_Library_Source_Canonical_JSON::encode(
			array(
				'identity_kind'  => 'source_locator',
				'locator_ref'    => $observation['source_locator'],
				'schema_version' => self::SCHEMA_VERSION,
				'source_id'      => $session['source_uuid'],
			)
		);
		if ( 'accepted' !== ( $identity['state'] ?? null ) ) {
			return null; }
		$observation['identity_fingerprint'] = $identity['fingerprint'];
		$evidence                            = array(
			'source_uuid'                     => $session['source_uuid'],
			'source_configuration_generation' => $session['source_configuration_generation'],
			'identity_kind'                   => $observation['identity_kind'],
			'identity_fingerprint'            => $observation['identity_fingerprint'],
			'source_locator'                  => $observation['source_locator'],
			'locator_fingerprint'             => $observation['locator_fingerprint'],
			'availability'                    => 'available',
			'display_name'                    => $observation['display_name'],
			'media_type'                      => $observation['media_type'],
			'size_bytes'                      => $observation['size_bytes'],
			'modified_at'                     => $observation['modified_at'],
			'etag_fingerprint'                => $observation['etag_fingerprint'],
			'checksum_algorithm'              => $observation['checksum_algorithm'],
			'checksum_fingerprint'            => $observation['checksum_fingerprint'],
		);
		$encoded                             = Free_Library_Source_Canonical_JSON::encode( $evidence );
		if ( 'accepted' !== ( $encoded['state'] ?? null ) ) {
			return null; }
		$observation['evidence_fingerprint'] = $encoded['fingerprint'];
		return $observation;
	}

	/**
	 * Admit and encode the selected traversal cursor contract.
	 *
	 * @param array<array-key,mixed> $cursor Raw decoded cursor fields.
	 * @param bool                   $initial_only Whether only the initial cursor is admitted.
	 * @param int|null               $expected_version Required traversal version, when supplied.
	 * @return array{payload:string,fingerprint:string,version:int}|null
	 */
	private static function canonical_cursor( array $cursor, bool $initial_only, ?int $expected_version = null ): ?array {
		$version = self::valid_traversal_contract( $cursor['schema_version'] ?? null ) ? (int) $cursor['schema_version'] : null;
		if ( null === $version || ( null !== $expected_version && $version !== $expected_version ) ) {
			return null;
		}
		if ( 3 === $version ) {
			return self::canonical_ready_spool_cursor( $cursor, $initial_only );
		}
		if ( ! self::exact_keys( $cursor, array( 'schema_version', 'ordering', 'frames' ) ) || 'bytewise-v1' !== ( $cursor['ordering'] ?? null ) || ! is_array( $cursor['frames'] ?? null ) || count( $cursor['frames'] ) > 64 || ( $initial_only && 1 !== count( $cursor['frames'] ) ) ) {
			return null; }
		foreach ( $cursor['frames'] as $index => $frame ) {
			if ( ! is_array( $frame ) || ! self::exact_keys( $frame, array( 'directory', 'after_name_b64url' ) ) || ! self::valid_after_name( $frame['after_name_b64url'], 2 === $version ? 4096 : 255 ) ) {
				return null; }
			if ( 0 === $index ) {
				$first_directory_ok = null === $frame['directory'] || ( 2 === $version && Free_Library_Local_Mount_Allowlist::valid_locator( $frame['directory'] ) );
				if ( ! $first_directory_ok ) {
					return null; }
			} elseif ( ! Free_Library_Local_Mount_Allowlist::valid_locator( $frame['directory'] ) ) {
				return null; }
		}
		if ( $initial_only && ( null !== $cursor['frames'][0]['after_name_b64url'] || ( 1 === $version && null !== $cursor['frames'][0]['directory'] ) ) ) {
			return null; }
		$encoded = Free_Library_Source_Canonical_JSON::encode( $cursor );
		return 'accepted' === ( $encoded['state'] ?? null ) ? array(
			'payload'     => $encoded['payload'],
			'fingerprint' => $encoded['fingerprint'],
			'version'     => $version,
		) : null;
	}

	/**
	 * Admit and encode a ready-spool traversal cursor.
	 *
	 * @param array<array-key,mixed> $cursor Raw decoded cursor fields.
	 * @param bool                   $initial_only Whether only the initial cursor is admitted.
	 * @return array{payload:string,fingerprint:string,version:int}|null
	 */
	private static function canonical_ready_spool_cursor( array $cursor, bool $initial_only ): ?array {
		$keys = array( 'schema_version', 'ordering', 'directory_locator', 'spool_ref', 'spool_revision', 'manifest_fingerprint', 'expected_entry_count', 'expected_byte_count', 'after_ordinal', 'complete' );
		if ( ! self::exact_keys( $cursor, $keys ) || 3 !== ( $cursor['schema_version'] ?? null ) || 'bytewise-v1' !== ( $cursor['ordering'] ?? null ) || ( null !== $cursor['directory_locator'] && ! Free_Library_Local_Mount_Allowlist::valid_locator( $cursor['directory_locator'] ) ) || ! is_bool( $cursor['complete'] ?? null ) ) {
			return null;
		}
		$unbound = null === $cursor['spool_ref'] && null === $cursor['spool_revision'] && null === $cursor['manifest_fingerprint'] && null === $cursor['expected_entry_count'] && null === $cursor['expected_byte_count'];
		if ( $unbound ) {
			if ( 0 !== $cursor['after_ordinal'] || false !== $cursor['complete'] ) {
				return null;
			}
		} else {
			$entry_count   = self::count_int( $cursor['expected_entry_count'] );
			$byte_count    = self::count_int( $cursor['expected_byte_count'] );
			$after_ordinal = self::count_int( $cursor['after_ordinal'] );
			if ( ! self::valid_spool_ref( $cursor['spool_ref'] ) || null === self::positive_int( $cursor['spool_revision'] ) || ! self::valid_fingerprint( $cursor['manifest_fingerprint'] ) || null === $entry_count || null === $byte_count || ( 0 === $entry_count ? 0 !== $byte_count : $byte_count < $entry_count ) || null === $after_ordinal || $after_ordinal > $entry_count || ( $after_ordinal === $entry_count ) !== $cursor['complete'] ) {
				return null;
			}
		}
		if ( $initial_only && ! $unbound ) {
			return null;
		}
		$encoded = Free_Library_Source_Canonical_JSON::encode( $cursor );
		return 'accepted' === ( $encoded['state'] ?? null ) ? array(
			'payload'     => $encoded['payload'],
			'fingerprint' => $encoded['fingerprint'],
			'version'     => 3,
		) : null;
	}

	/**
	 * Check whether a canonical cursor is the initial cursor for its traversal version.
	 *
	 * @param array{payload:string,fingerprint:string,version:int} $cursor Canonical cursor data.
	 * @return bool
	 */
	private static function initial_cursor_payload( array $cursor ): bool {
		$decoded = self::cursor_from_payload( $cursor['payload'], $cursor['fingerprint'], $cursor['version'] );
		if ( ! is_array( $decoded ) ) {
			return false;
		}
		if ( 3 === $cursor['version'] ) {
			return null === $decoded['spool_ref'] && 0 === $decoded['after_ordinal'] && false === $decoded['complete'];
		}
		return 1 === count( $decoded['frames'] ) && null === $decoded['frames'][0]['after_name_b64url'];
	}

	/**
	 * Validate the raw nullable continuation name and decoded byte bound.
	 *
	 * @param mixed $value Raw value to validate.
	 * @param int   $max_bytes Max bytes.
	 */
	private static function valid_after_name( $value, int $max_bytes = 255 ): bool {
		if ( null === $value ) {
			return true; }
		if ( ! is_string( $value ) || '' === $value || 1 !== preg_match( '/^[A-Za-z0-9_-]+$/D', $value ) || false !== strpos( $value, '=' ) ) {
			return false; }
		$decoded = base64_decode( strtr( $value . str_repeat( '=', ( 4 - strlen( $value ) % 4 ) % 4 ), '-_', '+/' ), true );
		return is_string( $decoded ) && strlen( $decoded ) >= 1 && strlen( $decoded ) <= $max_bytes && rtrim( strtr( base64_encode( $decoded ), '+/', '-_' ), '=' ) === $value;
	}

	/**
	 * Decode an exact verified canonical cursor payload.
	 *
	 * @param mixed    $payload Raw encoded cursor payload.
	 * @param mixed    $fingerprint Raw expected payload fingerprint.
	 * @param int|null $expected_version Required traversal version, when supplied.
	 * @return RawRecord|null
	 */
	private static function cursor_from_payload( $payload, $fingerprint, ?int $expected_version = null ): ?array {
		$verified = Free_Library_Source_Canonical_JSON::verify_payload( $payload, $fingerprint );
		if ( 'accepted' !== ( $verified['state'] ?? null ) ) {
			return null; }
		try {
			$value = json_decode( $payload, true, 16, JSON_BIGINT_AS_STRING | JSON_THROW_ON_ERROR );
		} catch ( Throwable $exception ) {
			return null; }
		$canonical = is_array( $value ) ? self::canonical_cursor( $value, false, $expected_version ) : null;
		return null !== $canonical && $canonical['payload'] === $payload && hash_equals( $canonical['fingerprint'], $fingerprint ) ? $value : null;
	}

	/**
	 * Check completion in the verified version-specific cursor.
	 *
	 * @param mixed    $payload Raw encoded cursor payload.
	 * @param mixed    $fingerprint Raw expected payload fingerprint.
	 * @param int|null $expected_version Required traversal version, when supplied.
	 */
	private static function cursor_completed( $payload, $fingerprint, ?int $expected_version = null ): bool {
		$cursor = self::cursor_from_payload( $payload, $fingerprint, $expected_version );
		return is_array( $cursor ) && ( 3 === ( $cursor['schema_version'] ?? null ) ? true === ( $cursor['complete'] ?? null ) : array() === ( $cursor['frames'] ?? null ) ); }

	/**
	 * Admit the raw verifier report or return the finite readiness refusal.
	 *
	 * @return array<string,mixed>|null
	 */
	private function schema_ready(): ?array {
		try {
			$report = null === $this->schema_verifier ? null : ( is_callable( $this->schema_verifier ) ? call_user_func( $this->schema_verifier ) : $this->schema_verifier->verify() );
		} catch ( Throwable $exception ) {
			$report = null; }
		return is_array( $report ) && true === ( $report['verified'] ?? null ) && 'verify' === ( $report['phase'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['schema_version'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['target_schema_version'] ?? null ) && 'verified' === ( $report['status'] ?? null ) && 'verified' === ( $report['phase_state'] ?? null ) && 'ready' === ( $report['schema_state'] ?? null ) && 'valid' === ( $report['marker_state'] ?? null ) && 'ready' === ( $report['marker_status'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['marker_schema_version'] ?? null ) && array() === ( $report['writes']['tables'] ?? null ) && array() === ( $report['writes']['options'] ?? null ) && array() === ( $report['errors'] ?? null ) ? null : self::failure( 'not_ready', 'unavailable' );
	}

	/**
	 * Construct the canonical source-scan table mappings.
	 *
	 * @return array<string,string>|null
	 */
	private function tables(): ?array {
		return 1 === preg_match( '/^[A-Za-z0-9_]+$/D', $this->table_prefix ) ? array(
			'sources'  => $this->table_prefix . 'catalogue_sources',
			'objects'  => $this->table_prefix . 'source_objects',
			'sessions' => $this->table_prefix . 'source_scan_sessions',
			'entries'  => $this->table_prefix . 'source_scan_entries',
			'spools'   => $this->table_prefix . 'source_scan_spools',
		) : null;
	}

	/**
	 * Insert the candidate session only for the selected enabled source.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $candidate Creation candidate fields.
	 * @param string                 $timestamp Timestamp.
	 */
	private function insert_session( array $tables, array $candidate, string $timestamp ): bool {
		$sql = "INSERT INTO {$tables['sessions']} (scan_ref, scan_fingerprint, source_id, source_configuration_generation, traversal_contract_version, traversal_policy_fingerprint, lifecycle_state, revision, cursor_state, cursor_fingerprint, examined_count, observed_count, finding_count, created_by, updated_by, created_at, updated_at, completed_at, active_source_id) SELECT %s, %s, s.id, s.configuration_generation, %d, %s, 'prepared', 1, %s, %s, 0, 0, 0, %d, %d, %s, %s, NULL, NULL FROM {$tables['sources']} s WHERE s.source_uuid = %s AND s.configuration_generation = %d AND s.enabled = 1 LIMIT 1";
		return $this->write( $sql, array( $candidate['scan_ref'], $candidate['scan_fingerprint'], $candidate['traversal_contract_version'], $candidate['traversal_policy_fingerprint'], $candidate['cursor_state'], $candidate['cursor_fingerprint'], $candidate['actor'], $candidate['actor'], $timestamp, $timestamp, $candidate['source_uuid'], $candidate['source_configuration_generation'] ) );
	}

	/**
	 * The exact session projection shared by reads and the descriptor.
	 *
	 * @return string
	 */
	private function session_columns(): string {
		return 'ss.id, ss.scan_ref, ss.scan_fingerprint, ss.source_id, ss.source_configuration_generation, ss.traversal_contract_version, ss.traversal_policy_fingerprint, ss.lifecycle_state, ss.revision, ss.cursor_state, ss.cursor_fingerprint, ss.examined_count, ss.observed_count, ss.finding_count, ss.created_by, ss.updated_by, ss.created_at, ss.updated_at, ss.completed_at, ss.active_source_id, s.source_uuid AS projected_source_uuid, s.configuration_generation AS projected_source_configuration_generation, s.enabled AS projected_source_enabled';
	}

	/**
	 * Read and normalize one session with a finite read-status envelope.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param string               $scan_fingerprint Scan fingerprint.
	 * @param bool                 $for_update For update.
	 * @return array{state:'database_error'|'not_found'|'malformed'}|array{state:'accepted',row:RawRecord}
	 */
	private function read_session( array $tables, string $scan_fingerprint, bool $for_update = false ): array {
		$sql = "SELECT {$this->session_columns()} FROM {$tables['sessions']} ss LEFT JOIN {$tables['sources']} s ON s.id = ss.source_id WHERE ss.scan_fingerprint = %s LIMIT 1" . ( $for_update ? ' FOR UPDATE' : '' );
		$row = $this->row( $sql, array( $scan_fingerprint ) );
		if ( false === $row ) {
			return array( 'state' => 'database_error' ); }
		if ( null === $row ) {
			return array( 'state' => 'not_found' ); }
		$normalized = self::normalize_session( $row );
		return null === $normalized ? array( 'state' => 'malformed' ) : array(
			'state' => 'accepted',
			'row'   => $normalized,
		);
	}

	/**
	 * Validate raw session cells and construct the normalized session record.
	 *
	 * @param mixed $row Raw database-port observation.
	 * @return array<string,mixed>|null
	 */
	private static function normalize_session( $row ): ?array {
		$keys = array( 'id', 'scan_ref', 'scan_fingerprint', 'source_id', 'source_configuration_generation', 'traversal_contract_version', 'traversal_policy_fingerprint', 'lifecycle_state', 'revision', 'cursor_state', 'cursor_fingerprint', 'examined_count', 'observed_count', 'finding_count', 'created_by', 'updated_by', 'created_at', 'updated_at', 'completed_at', 'active_source_id', 'projected_source_uuid', 'projected_source_configuration_generation', 'projected_source_enabled' );
		if ( ! is_array( $row ) || array_keys( $row ) !== $keys ) {
			return null;
		}
		$id                = self::positive_int( $row['id'] );
		$source_id         = self::positive_int( $row['source_id'] );
		$generation        = self::positive_int( $row['source_configuration_generation'] );
		$revision          = self::positive_int( $row['revision'] );
		$created_by        = self::positive_int( $row['created_by'] );
		$updated_by        = self::positive_int( $row['updated_by'] );
		$traversal_version = self::positive_int( $row['traversal_contract_version'] );
		$active_source_id  = null === $row['active_source_id'] ? null : self::positive_int( $row['active_source_id'] );
		if ( null === $id || ! self::valid_scan_ref( $row['scan_ref'] ) || ! self::valid_fingerprint( $row['scan_fingerprint'] ) || ! hash_equals( hash( 'sha256', $row['scan_ref'] ), $row['scan_fingerprint'] ) || null === $source_id || null === $generation || ! self::valid_traversal_contract( $traversal_version ) || ! self::valid_fingerprint( $row['traversal_policy_fingerprint'] ) || ! in_array( $row['lifecycle_state'], array( 'prepared', 'active', 'completed', 'failed' ), true ) || null === $revision || ! is_string( $row['cursor_state'] ) || ! self::valid_fingerprint( $row['cursor_fingerprint'] ) || ! self::valid_counts(
			array(
				'examined_count' => $row['examined_count'],
				'observed_count' => $row['observed_count'],
				'finding_count'  => $row['finding_count'],
			)
		) || self::count_int( $row['examined_count'] ) !== self::count_int( $row['observed_count'] ) + self::count_int( $row['finding_count'] ) || null === $created_by || null === $updated_by || ! self::valid_timestamp( $row['created_at'] ) || ! self::valid_timestamp( $row['updated_at'] ) || ( null !== $row['completed_at'] && ! self::valid_timestamp( $row['completed_at'] ) ) || ( null !== $row['active_source_id'] && null === $active_source_id ) || ( null !== $active_source_id && $active_source_id !== $source_id ) || ( 'prepared' === $row['lifecycle_state'] && null !== $active_source_id ) || ! self::valid_uuid( $row['projected_source_uuid'] ) || null === self::positive_int( $row['projected_source_configuration_generation'] ) || null === self::binary_int( $row['projected_source_enabled'] ) || null === self::cursor_from_payload( $row['cursor_state'], $row['cursor_fingerprint'], $traversal_version ) || ( in_array( $row['lifecycle_state'], array( 'completed', 'failed' ), true ) ) !== ( null !== $row['completed_at'] ) || ( 'prepared' === $row['lifecycle_state'] && ( 1 !== $revision || 0 !== self::count_int( $row['examined_count'] ) ) ) || ( 'active' === $row['lifecycle_state'] && 2 > $revision ) || ( 'completed' === $row['lifecycle_state'] && ( 3 > $revision || ! self::cursor_completed( $row['cursor_state'], $row['cursor_fingerprint'], $traversal_version ) ) ) || ( 'failed' === $row['lifecycle_state'] && 2 > $revision ) ) {
			return null; }
		return array(
			'id'                              => $id,
			'scan_ref'                        => $row['scan_ref'],
			'scan_fingerprint'                => $row['scan_fingerprint'],
			'source_id'                       => $source_id,
			'source_uuid'                     => $row['projected_source_uuid'],
			'source_configuration_generation' => $generation,
			'traversal_contract_version'      => $traversal_version,
			'traversal_policy_fingerprint'    => $row['traversal_policy_fingerprint'],
			'lifecycle_state'                 => $row['lifecycle_state'],
			'revision'                        => $revision,
			'cursor_state'                    => $row['cursor_state'],
			'cursor_fingerprint'              => $row['cursor_fingerprint'],
			'examined_count'                  => self::count_int( $row['examined_count'] ),
			'observed_count'                  => self::count_int( $row['observed_count'] ),
			'finding_count'                   => self::count_int( $row['finding_count'] ),
			'created_by'                      => $created_by,
			'updated_by'                      => $updated_by,
			'created_at'                      => $row['created_at'],
			'updated_at'                      => $row['updated_at'],
			'completed_at'                    => $row['completed_at'],
			'active_source_id'                => $active_source_id,
		);
	}

	/**
	 * Compare the retained session with the creation candidate.
	 *
	 * @param array<array-key,mixed> $row Raw database-port observation.
	 * @param array<array-key,mixed> $candidate Creation candidate fields.
	 */
	private static function same_create( array $row, array $candidate ): bool {
		return 'prepared' === $row['lifecycle_state'] && 1 === $row['revision'] && $row['scan_ref'] === $candidate['scan_ref'] && hash_equals( $row['scan_fingerprint'], $candidate['scan_fingerprint'] ) && $row['source_uuid'] === $candidate['source_uuid'] && $row['source_configuration_generation'] === $candidate['source_configuration_generation'] && $row['traversal_contract_version'] === $candidate['traversal_contract_version'] && hash_equals( $row['traversal_policy_fingerprint'], $candidate['traversal_policy_fingerprint'] ) && hash_equals( $row['cursor_fingerprint'], $candidate['cursor_fingerprint'] ) && $row['cursor_state'] === $candidate['cursor_state'] && 0 === $row['examined_count'] && 0 === $row['observed_count'] && 0 === $row['finding_count'] && $row['created_by'] === $candidate['actor'] && $row['updated_by'] === $candidate['actor'] && self::valid_timestamp( $row['created_at'] ) && $row['created_at'] === $row['updated_at'] && null === $row['completed_at'];
	}

	/**
	 * Reprove the current source identity and configuration generation.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 */
	private function current_source_matches( array $tables, array $session ): bool {
		$row = $this->row( "SELECT id, source_uuid, configuration_generation, enabled FROM {$tables['sources']} WHERE id = %d AND source_uuid = %s AND configuration_generation = %d AND enabled = 1 LIMIT 1" . ( $this->in_transaction ? ' FOR UPDATE' : '' ), array( $session['source_id'], $session['source_uuid'], $session['source_configuration_generation'] ) );
		return is_array( $row ) && array( 'id', 'source_uuid', 'configuration_generation', 'enabled' ) === array_keys( $row ) && self::positive_int( $row['id'] ) === $session['source_id'] && $row['source_uuid'] === $session['source_uuid'] && self::positive_int( $row['configuration_generation'] ) === $session['source_configuration_generation'] && 1 === self::positive_int( $row['enabled'] );
	}

	/**
	 * Refuse a claim while another active session of the source, keyed or a
	 * legacy one with a NULL key, holds the source.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @return string|false|null Blocking scan ref, false on read uncertainty, or null when the claim may proceed.
	 */
	private function claim_blocker( array $tables, array $session ) {
		if ( ! in_array( $session['lifecycle_state'], array( 'prepared', 'active' ), true ) ) {
			return null;
		}
		if ( 'active' === $session['lifecycle_state'] && null !== $session['active_source_id'] ) {
			return null;
		}
		$rows = $this->rows( "SELECT id, scan_ref FROM {$tables['sessions']} WHERE source_id = %d AND lifecycle_state = 'active' FOR UPDATE", array( $session['source_id'] ) );
		if ( null === $rows ) {
			return false;
		}
		foreach ( $rows as $row ) {
			if ( array( 'id', 'scan_ref' ) !== array_keys( $row ) || null === self::positive_int( $row['id'] ) || ! self::valid_scan_ref( $row['scan_ref'] ) ) {
				return false;
			}
			if ( self::positive_int( $row['id'] ) !== $session['id'] ) {
				return $row['scan_ref'];
			}
		}
		return null;
	}

	/**
	 * Before a page takes the source key, clear a stale key left on a
	 * completed or failed session by an older store, so the claim's unique
	 * key can be taken by the one CAS that follows. The repair runs before
	 * that CAS, never as a retry after it: a failed CAS may have ended the
	 * whole transaction (a deadlock), and statements after it would persist
	 * without the page's writes. Returns false only on a failed or malformed
	 * read or write; an active holder is left for the CAS to refuse.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $session Retained current session fields.
	 * @param array<array-key,mixed> $next Expected next session fields.
	 *
	 * @phpstan-impure
	 */
	private function release_terminal_claim( array $tables, array $session, array $next ): bool {
		if ( null === $next['active_source_id'] || null !== $session['active_source_id'] ) {
			return true;
		}
		$row = $this->row( "SELECT id, lifecycle_state FROM {$tables['sessions']} WHERE active_source_id = %d LIMIT 1 FOR UPDATE", array( $next['active_source_id'] ) );
		if ( null === $row ) {
			return true;
		}
		if ( ! is_array( $row ) || array( 'id', 'lifecycle_state' ) !== array_keys( $row ) || null === self::positive_int( $row['id'] ) ) {
			return false;
		}
		if ( ! in_array( $row['lifecycle_state'], array( 'completed', 'failed' ), true ) ) {
			return true;
		}
		return $this->write( "UPDATE {$tables['sessions']} SET active_source_id = NULL WHERE id = %d AND active_source_id = %d", array( self::positive_int( $row['id'] ), $next['active_source_id'] ) );
	}

	/**
	 * Identify the holder when a claim's CAS was refused by the unique key.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $session Retained current session fields.
	 * @param array<array-key,mixed> $next Expected next session fields.
	 */
	private function claim_failure_ref( array $tables, array $session, array $next ): ?string {
		if ( null === $next['active_source_id'] || null !== $session['active_source_id'] ) {
			return null;
		}
		$row = $this->row( "SELECT scan_ref FROM {$tables['sessions']} WHERE active_source_id = %d LIMIT 1 FOR UPDATE", array( $next['active_source_id'] ) );
		if ( ! is_array( $row ) || array( 'scan_ref' ) !== array_keys( $row ) || ! self::valid_scan_ref( $row['scan_ref'] ) ) {
			return null;
		}
		return $row['scan_ref'];
	}

	/**
	 * Refuse a claim whose scan baseline predates another session's terminal
	 * transition of the same source.
	 *
	 * The unseen-object baseline is the scan's creation time, so a session that
	 * completed or failed at or after it (the same second included) may have
	 * touched objects after that baseline, and this scan would wrongly count
	 * them as seen even if it never sights them.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @return bool|null True when the baseline is stale, false on read uncertainty, null when fresh.
	 */
	private function stale_claim( array $tables, array $session ): ?bool {
		if ( ! in_array( $session['lifecycle_state'], array( 'prepared', 'active' ), true ) || ( 'active' === $session['lifecycle_state'] && null !== $session['active_source_id'] ) ) {
			return null;
		}
		$row = $this->row( "SELECT scan_ref FROM {$tables['sessions']} WHERE source_id = %d AND id <> %d AND " . self::ENDED_SCAN_SQL . ' AND completed_at >= %s ORDER BY id ASC LIMIT 1 FOR UPDATE', array( $session['source_id'], $session['id'], $session['created_at'] ) );
		if ( false === $row ) {
			return false;
		}
		return null === $row ? null : true;
	}

	/**
	 * Roll back and report an outdated scan baseline.
	 *
	 * @return array<string,mixed>
	 */
	private function abort_stale(): array {
		if ( $this->rollback_unconfirmed || ! $this->rollback() ) {
			return self::failure( 'rollback_unconfirmed', 'unavailable' );
		}
		return self::failure( 'stale_session', 'conflict' );
	}

	/**
	 * Roll back and report the scan that holds the source.
	 *
	 * @param string $scan_ref Holding session scan reference.
	 * @return array<string,mixed>
	 */
	private function abort_in_progress( string $scan_ref ): array {
		if ( $this->rollback_unconfirmed || ! $this->rollback() ) {
			return self::failure( 'rollback_unconfirmed', 'unavailable' );
		}
		return self::in_progress( $scan_ref );
	}

	/**
	 * Construct the finite "another scan is active" conflict.
	 *
	 * @param string $scan_ref Holding session scan reference.
	 * @return array<string,mixed>
	 */
	private static function in_progress( string $scan_ref ): array {
		return array(
			'schema_version'  => self::SCHEMA_VERSION,
			'state'           => 'conflict',
			'session'         => null,
			'active_scan_ref' => $scan_ref,
			'reason_code'     => 'scan_in_progress',
		);
	}

	/**
	 * Construct the active-session read envelope, which may carry none.
	 *
	 * @param array<array-key,mixed>|null $descriptor Active session descriptor or none.
	 * @return array<string,mixed>
	 */
	private static function active( ?array $descriptor ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'session'        => $descriptor,
			'reason_code'    => 'accepted',
		);
	}

	/**
	 * Persist and reread one source-bound observation.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @param array<array-key,mixed> $observation Observation fields admitted inside this boundary.
	 * @param string                 $timestamp Timestamp.
	 * @param bool                   $defer_touch Leave an unchanged object's sighting for the caller's batched update.
	 * @return array<string,mixed>|null
	 */
	private function upsert_observation( array $tables, array $session, array $observation, string $timestamp, bool $defer_touch = false ): ?array {
		$row = $this->row( "SELECT id, object_uuid, source_id, source_configuration_generation, identity_kind, identity_fingerprint, locator_ref, locator_fingerprint, observation_revision, observation_state, display_name, media_type, size_bytes, modified_at, etag_fingerprint, checksum_algorithm, checksum_fingerprint, first_observed_at, last_observed_at, created_at, updated_at FROM {$tables['objects']} WHERE source_id = %d AND identity_kind = %s AND identity_fingerprint = %s LIMIT 1 FOR UPDATE", array( $session['source_id'], $observation['identity_kind'], $observation['identity_fingerprint'] ) );
		if ( false === $row ) {
			return null; }
		if ( null === $row ) {
			$uuid = $this->new_uuid();
			if ( null === $uuid ) {
				return null; }
			$sql = "INSERT INTO {$tables['objects']} (object_uuid, source_id, source_configuration_generation, identity_kind, identity_fingerprint, locator_ref, locator_fingerprint, observation_revision, observation_state, display_name, media_type, size_bytes, modified_at, etag_fingerprint, checksum_algorithm, checksum_fingerprint, first_observed_at, last_observed_at, created_at, updated_at) VALUES (%s, %d, %d, %s, %s, %s, %s, 1, 'available', %s, NULLIF(%s, ''), NULLIF(%s, ''), NULLIF(%s, ''), NULLIF(%s, ''), NULLIF(%s, ''), NULLIF(%s, ''), %s, %s, %s, %s)";
			if ( ! $this->write( $sql, array( $uuid, $session['source_id'], $session['source_configuration_generation'], $observation['identity_kind'], $observation['identity_fingerprint'], $observation['source_locator'], $observation['locator_fingerprint'], $observation['display_name'], null === $observation['media_type'] ? '' : $observation['media_type'], null === $observation['size_bytes'] ? null : $observation['size_bytes'], null === $observation['modified_at'] ? '' : $observation['modified_at'], null === $observation['etag_fingerprint'] ? '' : $observation['etag_fingerprint'], null === $observation['checksum_algorithm'] ? '' : $observation['checksum_algorithm'], null === $observation['checksum_fingerprint'] ? '' : $observation['checksum_fingerprint'], $timestamp, $timestamp, $timestamp, $timestamp ) ) ) {
				return null; }
			$row = $this->row( "SELECT id, object_uuid, source_id, source_configuration_generation, identity_kind, identity_fingerprint, locator_ref, locator_fingerprint, observation_revision, observation_state, display_name, media_type, size_bytes, modified_at, etag_fingerprint, checksum_algorithm, checksum_fingerprint, first_observed_at, last_observed_at, created_at, updated_at FROM {$tables['objects']} WHERE object_uuid = %s LIMIT 1 FOR UPDATE", array( $uuid ) );
			return is_array( $row ) ? self::normalize_object( $row, $session ) : null;
		}
		$current = self::normalize_object( $row, $session );
		if ( null === $current ) {
			return null; }
		// A source that was only connected again has a new generation and the same files. Without an ETag that is not certain.
		$rebound = $current['source_configuration_generation'] !== $session['source_configuration_generation'];
		$changed = 'missing' === $current['observation_state'] || $current['evidence_fingerprint'] !== $observation['evidence_fingerprint'] || ( $rebound && null === $observation['etag_fingerprint'] );
		if ( ! $changed ) {
			if ( $defer_touch ) {
				return array_merge( $current, array( 'unchanged' => true ) );
			}
			if ( ! $rebound && $current['last_observed_at'] === $timestamp && $current['updated_at'] === $timestamp ) {
				return $current; }
			$this->write( "UPDATE {$tables['objects']} SET last_observed_at = %s, updated_at = %s, source_configuration_generation = %d WHERE id = %d AND observation_revision = %d", array( $timestamp, $timestamp, $session['source_configuration_generation'], $current['id'], $current['observation_revision'] ) );
			$readback = $this->read_object( $tables, $current['id'], $session );
			return null !== $readback && $readback['observation_revision'] === $current['observation_revision'] && $readback['last_observed_at'] === $timestamp && $readback['updated_at'] === $timestamp ? $readback : null;
		}
		if ( self::MAX_COUNT <= $current['observation_revision'] ) {
			return null; }
		$next_revision = $current['observation_revision'] + 1;
		// The stored sample describes the earlier bytes; analysis writes the new one.
		$sql           = "UPDATE {$tables['objects']} SET source_configuration_generation = %d, locator_ref = %s, locator_fingerprint = %s, observation_revision = %d, observation_state = 'available', display_name = %s, media_type = NULLIF(%s, ''), size_bytes = NULLIF(%s, ''), modified_at = NULLIF(%s, ''), etag_fingerprint = NULLIF(%s, ''), checksum_algorithm = NULLIF(%s, ''), checksum_fingerprint = NULLIF(%s, ''), sample_fingerprint = NULL, last_observed_at = %s, updated_at = %s WHERE id = %d AND observation_revision = %d AND source_configuration_generation = %d";
		if ( ! $this->write( $sql, array( $session['source_configuration_generation'], $observation['source_locator'], $observation['locator_fingerprint'], $next_revision, $observation['display_name'], null === $observation['media_type'] ? '' : $observation['media_type'], $observation['size_bytes'], null === $observation['modified_at'] ? '' : $observation['modified_at'], null === $observation['etag_fingerprint'] ? '' : $observation['etag_fingerprint'], null === $observation['checksum_algorithm'] ? '' : $observation['checksum_algorithm'], null === $observation['checksum_fingerprint'] ? '' : $observation['checksum_fingerprint'], $timestamp, $timestamp, $current['id'], $current['observation_revision'], $current['source_configuration_generation'] ) ) ) {
			return null; }
		$row = $this->row( "SELECT id, object_uuid, source_id, source_configuration_generation, identity_kind, identity_fingerprint, locator_ref, locator_fingerprint, observation_revision, observation_state, display_name, media_type, size_bytes, modified_at, etag_fingerprint, checksum_algorithm, checksum_fingerprint, first_observed_at, last_observed_at, created_at, updated_at FROM {$tables['objects']} WHERE id = %d LIMIT 1 FOR UPDATE", array( $current['id'] ) );
		return is_array( $row ) ? self::normalize_object( $row, $session ) : null;
	}

	/**
	 * Validate raw object cells and reconstruct their bound evidence.
	 *
	 * @param mixed                  $row Raw database-port observation.
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @return array<string,mixed>|null
	 */
	private static function normalize_object( $row, array $session ): ?array {
		$keys = array( 'id', 'object_uuid', 'source_id', 'source_configuration_generation', 'identity_kind', 'identity_fingerprint', 'locator_ref', 'locator_fingerprint', 'observation_revision', 'observation_state', 'display_name', 'media_type', 'size_bytes', 'modified_at', 'etag_fingerprint', 'checksum_algorithm', 'checksum_fingerprint', 'first_observed_at', 'last_observed_at', 'created_at', 'updated_at' );
		if ( ! is_array( $row ) || array_keys( $row ) !== $keys ) {
			return null;
		}
		$id         = self::positive_int( $row['id'] );
		$generation = self::positive_int( $row['source_configuration_generation'] );
		$revision   = self::positive_int( $row['observation_revision'] );
		if ( null === $id || ! self::valid_uuid( $row['object_uuid'] ) || self::positive_int( $row['source_id'] ) !== $session['source_id'] || null === $generation || 'source_locator' !== $row['identity_kind'] || ! self::valid_fingerprint( $row['identity_fingerprint'] ) || ! Free_Library_Local_Mount_Allowlist::valid_locator( $row['locator_ref'] ) || ! self::valid_fingerprint( $row['locator_fingerprint'] ) || null === $revision || ! in_array( $row['observation_state'], array( 'available', 'missing' ), true ) || ! is_string( $row['display_name'] ) || 255 < strlen( $row['display_name'] ) || ! self::valid_nullable_text( $row['media_type'], 191 ) || ! self::valid_nullable_count( $row['size_bytes'] ) || ! self::valid_nullable_timestamp( $row['modified_at'] ) || ! self::valid_nullable_fingerprint( $row['etag_fingerprint'] ) || ! self::valid_nullable_algorithm( $row['checksum_algorithm'] ) || ! self::valid_nullable_fingerprint( $row['checksum_fingerprint'] ) || ( null === $row['checksum_algorithm'] ) !== ( null === $row['checksum_fingerprint'] ) || ! self::valid_timestamp( $row['first_observed_at'] ) || ! self::valid_timestamp( $row['last_observed_at'] ) || ! self::valid_timestamp( $row['created_at'] ) || ! self::valid_timestamp( $row['updated_at'] ) ) {
			return null; }
		$parts   = explode( '/', $row['locator_ref'] );
		$display = end( $parts );
		$value   = self::bind_observation(
			$session,
			array(
				'source_locator'       => $row['locator_ref'],
				'locator_fingerprint'  => $row['locator_fingerprint'],
				'display_name'         => $row['display_name'],
				'media_type'           => $row['media_type'],
				'size_bytes'           => null === $row['size_bytes'] ? null : self::count_int( $row['size_bytes'] ),
				'modified_at'          => $row['modified_at'],
				'etag_fingerprint'     => $row['etag_fingerprint'],
				'checksum_algorithm'   => $row['checksum_algorithm'],
				'checksum_fingerprint' => $row['checksum_fingerprint'],
			)
		);
		if ( null === $value || $display !== $row['display_name'] || ! hash_equals( hash( 'sha256', $row['locator_ref'] ), $row['locator_fingerprint'] ) || ! hash_equals( $value['identity_fingerprint'], $row['identity_fingerprint'] ) ) {
			return null; }
		return array_merge(
			$value,
			array(
				'id'                              => $id,
				'object_uuid'                     => $row['object_uuid'],
				'source_configuration_generation' => $generation,
				'observation_revision'            => $revision,
				'observation_state'               => $row['observation_state'],
				'first_observed_at'               => $row['first_observed_at'],
				'last_observed_at'                => $row['last_observed_at'],
				'created_at'                      => $row['created_at'],
				'updated_at'                      => $row['updated_at'],
			)
		);
	}

	/**
	 * Persist observed membership for the retained source object.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @param array<array-key,mixed> $source_object Retained source-object fields.
	 * @param string                 $evidence_fingerprint Evidence fingerprint.
	 * @param string                 $timestamp Timestamp.
	 */
	private function insert_membership( array $tables, array $session, array $source_object, string $evidence_fingerprint, string $timestamp ): bool {
		$entry_fingerprint = self::entry_fingerprint( $source_object['object_uuid'] );
		$sql               = "INSERT INTO {$tables['entries']} (scan_id, entry_fingerprint, source_object_id, source_object_observation_revision, entry_state, evidence_fingerprint, reason_code, created_at) VALUES (%d, %s, %d, %d, 'observed', %s, NULL, %s)";
		return $this->write( $sql, array( $session['id'], $entry_fingerprint, $source_object['id'], $source_object['observation_revision'], $evidence_fingerprint, $timestamp ) );
	}

	/**
	 * Read and admit this scan's observed entry for one object under its lock.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @param array<array-key,mixed> $source_object Current normalized source object.
	 * @return array<string,mixed>|null
	 */
	private function membership_for_object( array $tables, array $session, array $source_object ): ?array {
		$row = $this->row( "SELECT id, scan_id, entry_fingerprint, source_object_id, source_object_observation_revision, entry_state, evidence_fingerprint, reason_code, created_at FROM {$tables['entries']} WHERE scan_id = %d AND source_object_id = %d LIMIT 1 FOR UPDATE", array( $session['id'], $source_object['id'] ) );
		$keys = array( 'id', 'scan_id', 'entry_fingerprint', 'source_object_id', 'source_object_observation_revision', 'entry_state', 'evidence_fingerprint', 'reason_code', 'created_at' );
		if ( ! is_array( $row ) || array_keys( $row ) !== $keys || null === self::positive_int( $row['id'] ) || self::positive_int( $row['scan_id'] ) !== $session['id'] || ! self::valid_fingerprint( $row['entry_fingerprint'] ) || ! hash_equals( $row['entry_fingerprint'], self::entry_fingerprint( $source_object['object_uuid'] ) ) || self::positive_int( $row['source_object_id'] ) !== $source_object['id'] || null === self::positive_int( $row['source_object_observation_revision'] ) || 'observed' !== $row['entry_state'] || ! self::valid_fingerprint( $row['evidence_fingerprint'] ) || null !== $row['reason_code'] || ! self::valid_timestamp( $row['created_at'] ) ) {
			return null;
		}
		return array(
			'id'                                 => self::positive_int( $row['id'] ),
			'scan_id'                            => $session['id'],
			'source_object_observation_revision' => self::positive_int( $row['source_object_observation_revision'] ),
			'evidence_fingerprint'               => $row['evidence_fingerprint'],
			'created_at'                         => $row['created_at'],
		);
	}

	/**
	 * Advance this scan's observed entry to the latest sighting of its object.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $entry Locked observed entry.
	 * @param array<array-key,mixed> $source_object Updated normalized source object.
	 * @param string                 $evidence_fingerprint Latest sighting's evidence fingerprint.
	 */
	private function update_membership( array $tables, array $entry, array $source_object, string $evidence_fingerprint ): bool {
		if ( $source_object['observation_revision'] <= $entry['source_object_observation_revision'] ) {
			return false;
		}
		return $this->write( "UPDATE {$tables['entries']} SET source_object_observation_revision = %d, evidence_fingerprint = %s WHERE id = %d AND scan_id = %d AND source_object_id = %d AND entry_state = 'observed'", array( $source_object['observation_revision'], $evidence_fingerprint, $entry['id'], $entry['scan_id'], $source_object['id'] ) );
	}

	/**
	 * Inspect an exact finding entry under the retained session lock.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @param string                 $entry_fingerprint Entry fingerprint.
	 */
	private function finding_exists( array $tables, array $session, string $entry_fingerprint ): ?bool {
		$row = $this->row( "SELECT e.entry_fingerprint FROM {$tables['entries']} e WHERE e.scan_id = %d AND e.entry_fingerprint = %s LIMIT 1 FOR UPDATE", array( $session['id'], $entry_fingerprint ) );
		if ( false === $row ) {
			return null;
		}
		if ( null === $row ) {
			return false;
		}
		return array( 'entry_fingerprint' ) === array_keys( $row ) && self::valid_fingerprint( $row['entry_fingerprint'] ) ? true : null;
	}

	/**
	 * Persist the supplied finding membership.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @param array<array-key,mixed> $finding Finding.
	 * @param string                 $timestamp Timestamp.
	 */
	private function insert_finding( array $tables, array $session, array $finding, string $timestamp ): bool {
		$sql = "INSERT INTO {$tables['entries']} (scan_id, entry_fingerprint, source_object_id, source_object_observation_revision, entry_state, evidence_fingerprint, reason_code, created_at) VALUES (%d, %s, NULL, NULL, 'finding', %s, %s, %s)";
		return $this->write( $sql, array( $session['id'], $finding['entry_fingerprint'], $finding['evidence_fingerprint'], $finding['reason_code'], $timestamp ) );
	}

	/**
	 * Inspect existing membership for the bound object identity.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @param array<array-key,mixed> $observation Observation fields admitted inside this boundary.
	 */
	private function membership_exists_for_identity( array $tables, array $session, array $observation ): ?bool {
		$row = $this->row( "SELECT e.source_object_id FROM {$tables['entries']} e INNER JOIN {$tables['objects']} o ON o.id = e.source_object_id WHERE e.scan_id = %d AND o.source_id = %d AND o.identity_kind = %s AND o.identity_fingerprint = %s LIMIT 1 FOR UPDATE", array( $session['id'], $session['source_id'], $observation['identity_kind'], $observation['identity_fingerprint'] ) );
		if ( false === $row ) {
			return null; }
		if ( null === $row ) {
			return false; }
		return array( 'source_object_id' ) === array_keys( $row ) && null !== self::positive_int( $row['source_object_id'] ) ? true : null;
	}

	/**
	 * Check the retained revision, counts and cursor transition.
	 *
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @param array<array-key,mixed> $command Command record supplied by the owning operation.
	 */
	private function page_precondition( array $session, array $command ): bool {
		$delta = $command['delta'];
		return in_array( $session['lifecycle_state'], array( 'prepared', 'active' ), true ) && self::MAX_COUNT > $session['revision'] && $command['cursor_version'] === $session['traversal_contract_version'] && $command['expected_revision'] === $session['revision'] && hash_equals( $session['cursor_fingerprint'], $command['expected_cursor_fingerprint'] ) && self::count_int( $command['expected_counts']['examined_count'] ) === $session['examined_count'] && self::count_int( $command['expected_counts']['observed_count'] ) === $session['observed_count'] && self::count_int( $command['expected_counts']['finding_count'] ) === $session['finding_count'] && self::MAX_COUNT - $delta >= $session['examined_count'] && self::MAX_COUNT - $delta >= $session['observed_count'] && self::MAX_COUNT - $delta >= $session['finding_count'] && self::cursor_transition_matches( $session, $command );
	}

	/**
	 * Check the supported ready-spool cursor transition.
	 *
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @param array<array-key,mixed> $command Command record supplied by the owning operation.
	 */
	private static function cursor_transition_matches( array $session, array $command ): bool {
		if ( 3 !== $session['traversal_contract_version'] ) {
			return true;
		}
		$current = self::cursor_from_payload( $session['cursor_state'], $session['cursor_fingerprint'], 3 );
		$next    = self::cursor_from_payload( $command['cursor_state'], $command['cursor_fingerprint'], 3 );
		if ( ! is_array( $current ) || ! is_array( $next ) || $current['directory_locator'] !== $next['directory_locator'] || null === $next['spool_ref'] || true === $current['complete'] ) {
			return false;
		}
		$current_unbound = null === $current['spool_ref'];
		if ( ! $current_unbound ) {
			foreach ( array( 'spool_ref', 'spool_revision', 'manifest_fingerprint', 'expected_entry_count', 'expected_byte_count' ) as $field ) {
				if ( $current[ $field ] !== $next[ $field ] ) {
					return false;
				}
			}
		}
		$after      = self::count_int( $current['after_ordinal'] );
		$next_after = self::count_int( $next['after_ordinal'] );
		$expected   = self::count_int( $next['expected_entry_count'] );
		if ( null === $after || null === $next_after || null === $expected || $command['delta'] > self::MAX_COUNT - $after || $after + $command['delta'] !== $next_after ) {
			return false;
		}
		if ( 0 === $command['delta'] && ( ! $current_unbound || 0 !== $expected || true !== $next['complete'] ) ) {
			return false;
		}
		return true;
	}

	/**
	 * Check the mixed page against current session preconditions.
	 *
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @param array<array-key,mixed> $command Command record supplied by the owning operation.
	 */
	private function discovery_page_precondition( array $session, array $command ): bool {
		return $this->page_precondition( $session, $command ) && self::MAX_COUNT - $command['delta'] >= $session['examined_count'];
	}

	/**
	 * `null` means this is not a replay candidate; otherwise the boolean is the
	 * independently verified outcome of a commit-ambiguity replay proof.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @param array<array-key,mixed> $command Command record supplied by the owning operation.
	 */
	private function replayed_page( array $tables, array $session, array $command ): ?bool {
		if ( $command['expected_revision'] + 1 !== $session['revision'] || ! hash_equals( $session['cursor_fingerprint'], $command['cursor_fingerprint'] ) ) {
			return null;
		}
		$delta = $command['delta'];
		if ( 'active' !== $session['lifecycle_state'] || $command['actor'] !== $session['updated_by'] || $command['cursor_version'] !== $session['traversal_contract_version'] || self::count_int( $command['expected_counts']['examined_count'] ) + $delta !== $session['examined_count'] || self::count_int( $command['expected_counts']['observed_count'] ) + count( $command['observations'] ) !== $session['observed_count'] || self::count_int( $command['expected_counts']['finding_count'] ) + count( $command['findings'] ) !== $session['finding_count'] ) {
			return false;
		}
		$expected = array();
		foreach ( $command['observations'] as $observation ) {
			$bound = self::bind_observation( $session, $observation );
			if ( null === $bound ) {
				return false;
			}
			$object = $this->read_object_for_identity( $tables, $session, $bound );
			if ( null === $object ) {
				return false;
			}
			$entry_fingerprint = self::entry_fingerprint( $object['object_uuid'] );
			if ( isset( $expected[ $entry_fingerprint ] ) ) {
				return false;
			}
			$expected[ $entry_fingerprint ] = array(
				'state'                => 'observed',
				'object_id'            => $object['id'],
				'object_revision'      => $object['observation_revision'],
				'object_uuid'          => $object['object_uuid'],
				'evidence_fingerprint' => $bound['evidence_fingerprint'],
				'reason_code'          => null,
			);
		}
		foreach ( $command['findings'] as $finding ) {
			if ( isset( $expected[ $finding['entry_fingerprint'] ] ) ) {
				return false;
			}
			$expected[ $finding['entry_fingerprint'] ] = array(
				'state'                => 'finding',
				'object_id'            => null,
				'object_revision'      => null,
				'object_uuid'          => null,
				'evidence_fingerprint' => $finding['evidence_fingerprint'],
				'reason_code'          => $finding['reason_code'],
			);
		}
		$rows = $this->newest_entries( $tables, $session['id'], $delta );
		if ( null === $rows || count( $rows ) !== $delta || count( $expected ) !== $delta ) {
			return false;
		}
		$seen = array();
		foreach ( $rows as $row ) {
			$keys = array( 'id', 'scan_id', 'entry_fingerprint', 'source_object_id', 'source_object_observation_revision', 'entry_state', 'evidence_fingerprint', 'reason_code', 'created_at', 'object_uuid', 'source_id', 'identity_kind', 'identity_fingerprint', 'observation_revision', 'source_configuration_generation' );
			if ( ! is_array( $row ) || array_keys( $row ) !== $keys || null === self::positive_int( $row['id'] ) || self::positive_int( $row['scan_id'] ) !== $session['id'] || ! self::valid_fingerprint( $row['entry_fingerprint'] ) || isset( $seen[ $row['entry_fingerprint'] ] ) || ! self::valid_timestamp( $row['created_at'] ) ) {
				return false;
			}
			$seen[ $row['entry_fingerprint'] ] = true;
			if ( ! isset( $expected[ $row['entry_fingerprint'] ] ) ) {
				return false;
			}
			$wanted = $expected[ $row['entry_fingerprint'] ];
			if ( $wanted['state'] !== $row['entry_state'] || ! self::valid_fingerprint( $row['evidence_fingerprint'] ) || ! hash_equals( $row['evidence_fingerprint'], $wanted['evidence_fingerprint'] ) || $row['reason_code'] !== $wanted['reason_code'] ) {
				return false;
			}
			if ( 'finding' === $row['entry_state'] ) {
				if ( null !== $row['source_object_id'] || null !== $row['source_object_observation_revision'] || null !== $row['object_uuid'] || null !== $row['source_id'] || null !== $row['identity_kind'] || null !== $row['identity_fingerprint'] || null !== $row['observation_revision'] || null !== $row['source_configuration_generation'] || ! self::valid_finding_reason( $row['reason_code'] ) || ! hash_equals( $row['evidence_fingerprint'], self::finding_evidence_fingerprint( $row['entry_fingerprint'], $row['reason_code'] ) ) ) {
					return false;
				}
				continue;
			}
			if ( null === self::positive_int( $row['source_object_id'] ) || null === self::positive_int( $row['source_object_observation_revision'] ) || ! self::valid_uuid( $row['object_uuid'] ) || self::entry_fingerprint( $row['object_uuid'] ) !== $row['entry_fingerprint'] || null !== $row['reason_code'] || self::positive_int( $row['source_object_id'] ) !== $wanted['object_id'] || self::positive_int( $row['source_object_observation_revision'] ) !== $wanted['object_revision'] || $row['object_uuid'] !== $wanted['object_uuid'] ) {
				return false;
			}
			$object = $this->read_object( $tables, self::positive_int( $row['source_object_id'] ), $session );
			if ( null === $object || $object['observation_revision'] !== $wanted['object_revision'] || ! hash_equals( $object['evidence_fingerprint'], $wanted['evidence_fingerprint'] ) ) {
				return false;
			}
		}
		return count( $seen ) === $delta;
	}

	/**
	 * Independently verify a committed mixed page for idempotent replay.
	 *
	 * Replay proves the exact page fences, counts and cursor match; every
	 * submitted object with a change has this scan's entry at its final
	 * sighting, with the object's evidence matching that final sighting; and
	 * every submitted object without an entry was touched by this page (its
	 * last_observed_at equals the session's last page time, and is at or after
	 * the scan's creation). Pages committed in the same second cannot be told
	 * apart by timestamp. Entry rows exist only for observations that wrote
	 * one (new, changed, or missing and sighted again) and for findings.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @param array<array-key,mixed> $command Command record supplied by the owning operation.
	 */
	private function replayed_discovery_page( array $tables, array $session, array $command ): ?bool {
		if ( $command['expected_revision'] + 1 !== $session['revision'] || ! hash_equals( $session['cursor_fingerprint'], $command['cursor_fingerprint'] ) ) {
			return null;
		}
		if ( 'active' !== $session['lifecycle_state'] || $command['actor'] !== $session['updated_by'] || $command['cursor_version'] !== $session['traversal_contract_version'] || self::count_int( $command['expected_counts']['examined_count'] ) + $command['delta'] !== $session['examined_count'] || self::count_int( $command['expected_counts']['observed_count'] ) + count( $command['observations'] ) !== $session['observed_count'] || self::count_int( $command['expected_counts']['finding_count'] ) + count( $command['findings'] ) !== $session['finding_count'] ) {
			return false;
		}
		$entry_columns = 'scan_id, entry_fingerprint, source_object_id, source_object_observation_revision, entry_state, evidence_fingerprint, reason_code, created_at';
		$observed      = array();
		foreach ( $command['observations'] as $observation ) {
			$bound = self::bind_observation( $session, $observation );
			if ( null === $bound ) {
				return false;
			}
			$object = $this->read_object_for_identity( $tables, $session, $bound );
			if ( null === $object ) {
				return false;
			}
			if ( ! isset( $observed[ $object['id'] ] ) ) {
				$observed[ $object['id'] ] = array(
					'object' => $object,
					'bounds' => array(),
				);
			}
			$observed[ $object['id'] ]['bounds'][] = $bound;
		}
		foreach ( $observed as $group ) {
			$object = $group['object'];
			$final  = end( $group['bounds'] );
			$entry = $this->row( "SELECT {$entry_columns} FROM {$tables['entries']} WHERE scan_id = %d AND source_object_id = %d LIMIT 1", array( $session['id'], $object['id'] ) );
			if ( false === $entry ) {
				return false;
			}
			if ( null === $entry ) {
				// No entry means every sighting of this object was unchanged, so
				// each one must describe the object's current evidence and the
				// object must have been seen in this scan.
				foreach ( $group['bounds'] as $bound ) {
					if ( ! hash_equals( $object['evidence_fingerprint'], $bound['evidence_fingerprint'] ) ) {
						return false;
					}
				}
				if ( $object['last_observed_at'] !== $session['updated_at'] || strcmp( $object['last_observed_at'], $session['created_at'] ) < 0 ) {
					return false;
				}
				continue;
			}
			if ( array( 'scan_id', 'entry_fingerprint', 'source_object_id', 'source_object_observation_revision', 'entry_state', 'evidence_fingerprint', 'reason_code', 'created_at' ) !== array_keys( $entry ) || self::positive_int( $entry['scan_id'] ) !== $session['id'] || ! self::valid_fingerprint( $entry['entry_fingerprint'] ) || ! hash_equals( $entry['entry_fingerprint'], self::entry_fingerprint( $object['object_uuid'] ) ) || self::positive_int( $entry['source_object_id'] ) !== $object['id'] || null === self::positive_int( $entry['source_object_observation_revision'] ) || self::positive_int( $entry['source_object_observation_revision'] ) > $object['observation_revision'] || 'observed' !== $entry['entry_state'] || ! self::valid_fingerprint( $entry['evidence_fingerprint'] ) || null !== $entry['reason_code'] || ! self::valid_timestamp( $entry['created_at'] ) ) {
				return false;
			}
			// The entry and object must both reflect this object's final submitted sighting.
			if ( ! hash_equals( $entry['evidence_fingerprint'], $final['evidence_fingerprint'] ) || ! hash_equals( $object['evidence_fingerprint'], $final['evidence_fingerprint'] ) ) {
				return false;
			}
		}
		foreach ( $command['findings'] as $finding ) {
			$row = $this->row( "SELECT {$entry_columns} FROM {$tables['entries']} WHERE scan_id = %d AND entry_fingerprint = %s LIMIT 1", array( $session['id'], $finding['entry_fingerprint'] ) );
			if ( ! is_array( $row ) || self::positive_int( $row['scan_id'] ) !== $session['id'] || ! hash_equals( $row['entry_fingerprint'], $finding['entry_fingerprint'] ) || null !== $row['source_object_id'] || null !== $row['source_object_observation_revision'] || 'finding' !== $row['entry_state'] || ! hash_equals( $row['evidence_fingerprint'], $finding['evidence_fingerprint'] ) || $row['reason_code'] !== $finding['reason_code'] || ! self::valid_timestamp( $row['created_at'] ) || ! hash_equals( $row['evidence_fingerprint'], self::finding_evidence_fingerprint( $row['entry_fingerprint'], $row['reason_code'] ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Read and normalize the object for the bound identity.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @param array<array-key,mixed> $bound Source-bound observation fields.
	 * @return array<string,mixed>|null
	 */
	private function read_object_for_identity( array $tables, array $session, array $bound, bool $for_update = false ): ?array {
		$row = $this->row( "SELECT id, object_uuid, source_id, source_configuration_generation, identity_kind, identity_fingerprint, locator_ref, locator_fingerprint, observation_revision, observation_state, display_name, media_type, size_bytes, modified_at, etag_fingerprint, checksum_algorithm, checksum_fingerprint, first_observed_at, last_observed_at, created_at, updated_at FROM {$tables['objects']} WHERE source_id = %d AND identity_kind = %s AND identity_fingerprint = %s LIMIT 1" . ( $for_update ? ' FOR UPDATE' : '' ), array( $session['source_id'], $bound['identity_kind'], $bound['identity_fingerprint'] ) );
		return is_array( $row ) ? self::normalize_object( $row, $session ) : null;
	}

	/**
	 * Read the newest raw database-port members without member admission.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $scan_id Scan id.
	 * @param int                  $limit Limit.
	 * @return array<array-key,mixed>|null
	 */
	private function newest_entries( array $tables, int $scan_id, int $limit ): ?array {
		if ( 0 === $limit ) {
			return array();
		}
		$sql = "SELECT e.id, e.scan_id, e.entry_fingerprint, e.source_object_id, e.source_object_observation_revision, e.entry_state, e.evidence_fingerprint, e.reason_code, e.created_at, o.object_uuid, o.source_id, o.identity_kind, o.identity_fingerprint, o.observation_revision, o.source_configuration_generation FROM {$tables['entries']} e LEFT JOIN {$tables['objects']} o ON o.id = e.source_object_id WHERE e.scan_id = %d ORDER BY e.id DESC LIMIT %d";
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The fixed SQL interpolates only constructor-validated table identifiers and binds scan ID and bounded limit immediately here.
			$query = $this->wpdb->prepare( $sql, array( $scan_id, $limit ) );
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared on the preceding line.
			$rows = $this->wpdb->get_results( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return null;
		}
		return $this->has_error() || ! is_array( $rows ) ? null : $rows;
	}

	/**
	 * Derive the next session record for an observation-only page.
	 *
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @param array<array-key,mixed> $command Command record supplied by the owning operation.
	 * @param string                 $timestamp Timestamp.
	 * @return array<string,mixed>
	 */
	private function next_session( array $session, array $command, string $timestamp ): array {
		$next                     = $session;
		$delta                    = count( $command['observations'] );
		$next['lifecycle_state']  = 'active';
		++$next['revision'];
		$next['cursor_state']       = $command['cursor_state'];
		$next['cursor_fingerprint'] = $command['cursor_fingerprint'];
		$next['examined_count']    += $delta;
		$next['observed_count']    += $delta;
		$next['updated_by']         = $command['actor'];
		$next['updated_at']         = $timestamp;
		$next['active_source_id']   = $next['source_id'];
		return $next;
	}

	/**
	 * Derive the next session record for a mixed discovery page.
	 *
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @param array<array-key,mixed> $command Command record supplied by the owning operation.
	 * @param string                 $timestamp Timestamp.
	 * @return array<string,mixed>
	 */
	private function next_discovery_session( array $session, array $command, string $timestamp ): array {
		$next                     = $session;
		$next['lifecycle_state']  = 'active';
		++$next['revision'];
		$next['cursor_state']       = $command['cursor_state'];
		$next['cursor_fingerprint'] = $command['cursor_fingerprint'];
		$next['examined_count']    += $command['delta'];
		$next['observed_count']    += count( $command['observations'] );
		$next['finding_count']     += count( $command['findings'] );
		$next['updated_by']         = $command['actor'];
		$next['updated_at']         = $timestamp;
		$next['active_source_id']   = $next['source_id'];
		return $next;
	}

	/**
	 * Write the next page only against its retained session preimage.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $current Retained current session fields.
	 * @param array<array-key,mixed> $next Expected next session fields.
	 *
	 * @phpstan-impure
	 */
	private function cas_session_page( array $tables, array $current, array $next ): bool {
		$sql = "UPDATE {$tables['sessions']} SET lifecycle_state = %s, active_source_id = %d, revision = %d, cursor_state = %s, cursor_fingerprint = %s, examined_count = %d, observed_count = %d, finding_count = %d, updated_by = %d, updated_at = %s WHERE id = %d AND lifecycle_state = %s AND revision = %d AND cursor_fingerprint = %s AND examined_count = %d AND observed_count = %d AND finding_count = %d AND completed_at IS NULL";
		return $this->write( $sql, array( $next['lifecycle_state'], $next['active_source_id'], $next['revision'], $next['cursor_state'], $next['cursor_fingerprint'], $next['examined_count'], $next['observed_count'], $next['finding_count'], $next['updated_by'], $next['updated_at'], $current['id'], $current['lifecycle_state'], $current['revision'], $current['cursor_fingerprint'], $current['examined_count'], $current['observed_count'], $current['finding_count'] ) );
	}

	/**
	 * Write one terminal transition against its retained session preimage,
	 * releasing the source claim in the same statement.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $current Retained current session fields.
	 * @param array<array-key,mixed> $next Expected next session fields.
	 * @param string                 $state Terminal lifecycle state.
	 */
	private function cas_terminal( array $tables, array $current, array $next, string $state ): bool {
		if ( ! in_array( $state, array( 'completed', 'failed' ), true ) ) {
			return false;
		}
		$sql = "UPDATE {$tables['sessions']} SET lifecycle_state = %s, revision = %d, updated_by = %d, updated_at = %s, completed_at = %s, active_source_id = NULL WHERE id = %d AND revision = %d AND cursor_fingerprint = %s AND completed_at IS NULL AND lifecycle_state = %s";
		return $this->write( $sql, array( $state, $next['revision'], $next['updated_by'], $next['updated_at'], $next['completed_at'], $current['id'], $current['revision'], $current['cursor_fingerprint'], $current['lifecycle_state'] ) );
	}

	/**
	 * Reread the session, membership and object evidence after the page.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $next Expected next session fields.
	 * @param array<int,RawRecord>   $memberships Constructed page-membership records.
	 */
	private function page_postcondition( array $tables, array $next, array $memberships ): bool {
		if ( ! $this->read_session_exact( $tables, $next ) || ! $this->current_source_matches( $tables, $next ) ) {
			return false; }
		foreach ( $memberships as $membership ) {
			$row = $this->row( "SELECT scan_id, entry_fingerprint, source_object_id, source_object_observation_revision, entry_state, evidence_fingerprint, reason_code, created_at FROM {$tables['entries']} WHERE scan_id = %d AND source_object_id = %d LIMIT 1", array( $next['id'], $membership['source_object_id'] ) );
			if ( ! is_array( $row ) || self::positive_int( $row['scan_id'] ) !== $next['id'] || ! self::valid_fingerprint( $row['entry_fingerprint'] ) || ! hash_equals( $row['entry_fingerprint'], self::entry_fingerprint( $membership['object_uuid'] ) ) || self::positive_int( $row['source_object_id'] ) !== $membership['source_object_id'] || self::positive_int( $row['source_object_observation_revision'] ) !== $membership['source_object_observation_revision'] || 'observed' !== $row['entry_state'] || ! hash_equals( (string) $row['evidence_fingerprint'], $membership['evidence_fingerprint'] ) || null !== $row['reason_code'] || $row['created_at'] !== $membership['created_at'] || ! self::valid_timestamp( $row['created_at'] ) ) {
				return false; }
			$object = $this->read_object( $tables, $membership['source_object_id'], $next );
			if ( null === $object || $object['observation_revision'] !== $membership['source_object_observation_revision'] || ! hash_equals( $object['evidence_fingerprint'], $membership['evidence_fingerprint'] ) ) {
				return false; }
		}
		return true;
	}

	/**
	 * Reread observation and finding evidence after the mixed page.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $next Expected next session fields.
	 * @param array<int,RawRecord>   $memberships Constructed page-membership records.
	 * @param array<int,RawRecord>   $findings Admitted finding records.
	 * @param array<int,int>         $touch Touched object ids mapped to their retained observation revision.
	 */
	private function discovery_page_postcondition( array $tables, array $next, array $memberships, array $findings, array $touch ): bool {
		if ( ! $this->page_postcondition( $tables, $next, $memberships ) ) {
			return false;
		}
		foreach ( $touch as $object_id => $observation_revision ) {
			$object = $this->read_object( $tables, $object_id, $next );
			if ( null === $object || $object['observation_revision'] !== $observation_revision || $object['last_observed_at'] !== $next['updated_at'] || $object['updated_at'] !== $next['updated_at'] ) {
				return false;
			}
		}
		foreach ( $findings as $finding ) {
			$row = $this->row( "SELECT scan_id, entry_fingerprint, source_object_id, source_object_observation_revision, entry_state, evidence_fingerprint, reason_code, created_at FROM {$tables['entries']} WHERE scan_id = %d AND entry_fingerprint = %s LIMIT 1", array( $next['id'], $finding['entry_fingerprint'] ) );
			if ( ! is_array( $row ) || self::positive_int( $row['scan_id'] ) !== $next['id'] || ! self::valid_fingerprint( $row['entry_fingerprint'] ) || ! hash_equals( $row['entry_fingerprint'], $finding['entry_fingerprint'] ) || null !== $row['source_object_id'] || null !== $row['source_object_observation_revision'] || 'finding' !== $row['entry_state'] || ! self::valid_fingerprint( $row['evidence_fingerprint'] ) || ! hash_equals( $row['evidence_fingerprint'], $finding['evidence_fingerprint'] ) || ! self::valid_finding_reason( $row['reason_code'] ) || $row['reason_code'] !== $finding['reason_code'] || $row['created_at'] !== $finding['created_at'] || ! self::valid_timestamp( $row['created_at'] ) || ! hash_equals( $row['evidence_fingerprint'], self::finding_evidence_fingerprint( $row['entry_fingerprint'], $row['reason_code'] ) ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Read and normalize one exact source object.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param int                    $object_id Object id.
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 * @return array<string,mixed>|null
	 */
	private function read_object( array $tables, int $object_id, array $session ): ?array {
		$row = $this->row( "SELECT id, object_uuid, source_id, source_configuration_generation, identity_kind, identity_fingerprint, locator_ref, locator_fingerprint, observation_revision, observation_state, display_name, media_type, size_bytes, modified_at, etag_fingerprint, checksum_algorithm, checksum_fingerprint, first_observed_at, last_observed_at, created_at, updated_at FROM {$tables['objects']} WHERE id = %d LIMIT 1", array( $object_id ) );
		return is_array( $row ) ? self::normalize_object( $row, $session ) : null;
	}

	/**
	 * Compare the normalized readback with the expected session fields.
	 *
	 * @param array<string,string>   $tables Constructed canonical table mappings.
	 * @param array<array-key,mixed> $expected Expected keys or session fields.
	 */
	private function read_session_exact( array $tables, array $expected ): bool {
		$row = $this->read_session( $tables, $expected['scan_fingerprint'] );
		if ( 'accepted' !== $row['state'] ) {
			return false; }
		foreach ( array( 'id', 'scan_ref', 'scan_fingerprint', 'source_id', 'source_uuid', 'source_configuration_generation', 'traversal_contract_version', 'traversal_policy_fingerprint', 'lifecycle_state', 'revision', 'cursor_state', 'cursor_fingerprint', 'examined_count', 'observed_count', 'finding_count', 'created_by', 'updated_by', 'created_at', 'updated_at', 'completed_at', 'active_source_id' ) as $field ) {
			if ( $row['row'][ $field ] !== $expected[ $field ] ) {
				return false; }
		}
		return true;
	}

	/**
	 * Read the outer membership array without admitting its raw members.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $scan_id Scan id.
	 * @return array<array-key,mixed>|null
	 */
	private function read_memberships( array $tables, int $scan_id ): ?array {
		$sql = "SELECT e.scan_id, e.entry_fingerprint, e.source_object_id, e.source_object_observation_revision, e.entry_state, e.evidence_fingerprint, e.reason_code, e.created_at, o.id AS object_id, o.object_uuid, o.source_id, o.source_configuration_generation, o.identity_kind, o.identity_fingerprint, o.locator_ref, o.locator_fingerprint, o.observation_revision, o.observation_state, o.display_name, o.media_type, o.size_bytes, o.modified_at, o.etag_fingerprint, o.checksum_algorithm, o.checksum_fingerprint, o.first_observed_at, o.last_observed_at, o.created_at AS object_created_at, o.updated_at AS object_updated_at FROM {$tables['entries']} e LEFT JOIN {$tables['objects']} o ON o.id = e.source_object_id WHERE e.scan_id = %d ORDER BY e.id ASC";
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The fixed SQL above interpolates only constructor-validated table identifiers and binds scan_id immediately here.
			$query = $this->wpdb->prepare( $sql, array( $scan_id ) );
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared on the preceding line.
			$rows = $this->wpdb->get_results( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return null; }
		return $this->has_error() || ! is_array( $rows ) ? null : $rows;
	}

	/**
	 * Compare one array entry with the normalized session and object evidence.
	 *
	 * @param array<array-key,mixed> $entry Array entry with raw cells; field admission occurs here.
	 * @param array<array-key,mixed> $session Session record supplied by the owning operation.
	 */
	private function review_entry_status( array $entry, array $session ): string {
		$keys = array( 'scan_id', 'entry_fingerprint', 'source_object_id', 'source_object_observation_revision', 'entry_state', 'evidence_fingerprint', 'reason_code', 'created_at', 'object_id', 'object_uuid', 'source_id', 'source_configuration_generation', 'identity_kind', 'identity_fingerprint', 'locator_ref', 'locator_fingerprint', 'observation_revision', 'observation_state', 'display_name', 'media_type', 'size_bytes', 'modified_at', 'etag_fingerprint', 'checksum_algorithm', 'checksum_fingerprint', 'first_observed_at', 'last_observed_at', 'object_created_at', 'object_updated_at' );
		if ( array_keys( $entry ) !== $keys || self::positive_int( $entry['scan_id'] ) !== $session['id'] || ! self::valid_fingerprint( $entry['entry_fingerprint'] ) || ! self::valid_fingerprint( $entry['evidence_fingerprint'] ) || ! self::valid_timestamp( $entry['created_at'] ) ) {
			return 'invalid';
		}
		if ( 'finding' === $entry['entry_state'] ) {
			$object_fields = array( 'source_object_id', 'source_object_observation_revision', 'object_id', 'object_uuid', 'source_id', 'source_configuration_generation', 'identity_kind', 'identity_fingerprint', 'locator_ref', 'locator_fingerprint', 'observation_revision', 'observation_state', 'display_name', 'media_type', 'size_bytes', 'modified_at', 'etag_fingerprint', 'checksum_algorithm', 'checksum_fingerprint', 'first_observed_at', 'last_observed_at', 'object_created_at', 'object_updated_at' );
			foreach ( $object_fields as $field ) {
				if ( null !== $entry[ $field ] ) {
					return 'invalid';
				}
			}
			return self::valid_finding_reason( $entry['reason_code'] ) && hash_equals( $entry['evidence_fingerprint'], self::finding_evidence_fingerprint( $entry['entry_fingerprint'], $entry['reason_code'] ) ) ? 'current' : 'invalid';
		}
		$membership_revision = self::positive_int( $entry['source_object_observation_revision'] );
		$current_revision    = self::positive_int( $entry['observation_revision'] );
		if ( 'observed' !== $entry['entry_state'] || null === self::positive_int( $entry['source_object_id'] ) || ! self::valid_uuid( $entry['object_uuid'] ) || ! hash_equals( $entry['entry_fingerprint'], self::entry_fingerprint( $entry['object_uuid'] ) ) || self::positive_int( $entry['object_id'] ) !== self::positive_int( $entry['source_object_id'] ) || null === $membership_revision || null === $current_revision || $membership_revision > $current_revision || null !== $entry['reason_code'] ) {
			return 'invalid';
		}
		$object = self::normalize_object(
			array(
				'id'                              => $entry['object_id'],
				'object_uuid'                     => $entry['object_uuid'],
				'source_id'                       => $entry['source_id'],
				'source_configuration_generation' => $entry['source_configuration_generation'],
				'identity_kind'                   => $entry['identity_kind'],
				'identity_fingerprint'            => $entry['identity_fingerprint'],
				'locator_ref'                     => $entry['locator_ref'],
				'locator_fingerprint'             => $entry['locator_fingerprint'],
				'observation_revision'            => $entry['observation_revision'],
				'observation_state'               => $entry['observation_state'],
				'display_name'                    => $entry['display_name'],
				'media_type'                      => $entry['media_type'],
				'size_bytes'                      => $entry['size_bytes'],
				'modified_at'                     => $entry['modified_at'],
				'etag_fingerprint'                => $entry['etag_fingerprint'],
				'checksum_algorithm'              => $entry['checksum_algorithm'],
				'checksum_fingerprint'            => $entry['checksum_fingerprint'],
				'first_observed_at'               => $entry['first_observed_at'],
				'last_observed_at'                => $entry['last_observed_at'],
				'created_at'                      => $entry['object_created_at'],
				'updated_at'                      => $entry['object_updated_at'],
			),
			$session
		);
		if ( null === $object ) {
			return 'invalid';
		}
		return $object['source_configuration_generation'] === $session['source_configuration_generation'] && $object['observation_revision'] === $membership_revision && hash_equals( $object['evidence_fingerprint'], $entry['evidence_fingerprint'] ) ? 'current' : 'stale';
	}

	/**
	 * Start an owned transaction only after idle-session admission.
	 */
	private function begin_transaction(): bool {
		if ( $this->rollback_unconfirmed ) {
			return false;
		}
		if ( ! method_exists( $this->wpdb, 'suppress_errors' ) ) {
			return false;
		}
		if ( false !== Free_Library_Transaction_State::is_active( $this->wpdb ) ) {
			return false; }
		try {
			$this->clear_error();
			$started = $this->wpdb->query( 'START TRANSACTION' );
		} catch ( Throwable $exception ) {
			return false; }
		$this->in_transaction = false !== $started && ! $this->has_error();
		return $this->in_transaction;
	}


	/**
	 * Request commit and retain the existing uncertainty handling.
	 */
	private function commit(): bool {
		try {
			$this->clear_error();
			$result = $this->wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' );
		} catch ( Throwable $exception ) {
			$result = false; }
		if ( false === $result || $this->has_error() ) {
			$this->rollback();
			$this->in_transaction = false;
			return false; }
		$this->in_transaction = false;
		return true;
	}

	/**
	 * Request rollback while leaving explicit rereads authoritative.
	 */
	private function rollback(): bool {
		if ( ! $this->in_transaction ) {
			return true;
		}
		$result = false;
		try {
			$this->clear_error();
			$result = $this->wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		} catch ( Throwable $exception ) {
			$this->in_transaction        = false;
			$this->rollback_unconfirmed = true;
			return false;
		}
		$this->in_transaction = false;
		if ( false === $result || $this->has_error() ) {
			$this->rollback_unconfirmed = true;
			return false;
		}
		return true;
	}

	/**
	 * Roll back and build a failure, reporting an unconfirmed rollback distinctly.
	 *
	 * @param string $reason Primary failure reason.
	 * @param string $state Primary result state.
	 * @return array<string,mixed>
	 */
	private function abort( string $reason, string $state = 'failed' ): array {
		if ( $this->rollback_unconfirmed || ! $this->rollback() ) {
			return self::failure( 'rollback_unconfirmed', 'unavailable' );
		}
		return self::failure( $reason, $state );
	}

	/**
	 * Prepare and execute one write using raw database-port results.
	 *
	 * @param string                 $sql Sql.
	 * @param array<array-key,mixed> $args Raw bound SQL argument cells.
	 */
	private function write( string $sql, array $args ): bool {
		if ( $this->rollback_unconfirmed ) {
			return false;
		}
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from fixed text and validated table names; all data values are bound.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false; }
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$result = $this->wpdb->query( $query );
		} catch ( Throwable $exception ) {
			return false; }
		return false !== $result && 1 === (int) $result && ! $this->has_error();
	}

	/**
	 * Prepare and execute one bounded multi-row write.
	 *
	 * @param string                 $sql Sql.
	 * @param array<array-key,mixed> $args Raw bound SQL argument cells.
	 * @param int                    $max Most rows the statement may change.
	 */
	private function write_batch( string $sql, array $args, int $max ): bool {
		if ( $this->rollback_unconfirmed ) {
			return false;
		}
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from fixed text and validated table names; all data values are bound.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false; }
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$result = $this->wpdb->query( $query );
		} catch ( Throwable $exception ) {
			return false; }
		return false !== $result && is_int( $result ) && 0 <= $result && $result <= $max && ! $this->has_error();
	}

	/**
	 * Record one page's sightings on unchanged objects in one statement per batch.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param array<int,int>       $ids Positive object ids.
	 * @param string               $timestamp Timestamp.
	 * @param int                  $generation Configuration generation they were seen under.
	 */
	private function touch_objects( array $tables, array $ids, string $timestamp, int $generation ): bool {
		$placeholders = array();
		foreach ( $ids as $id ) {
			if ( null === self::positive_int( $id ) ) {
				return false;
			}
			$placeholders[] = '%d';
		}
		if ( array() === $placeholders ) {
			return true;
		}
		return $this->write_batch( "UPDATE {$tables['objects']} SET last_observed_at = %s, updated_at = %s, source_configuration_generation = %d WHERE id IN (" . implode( ', ', $placeholders ) . ')', array_merge( array( $timestamp, $timestamp, $generation ), $ids ), count( $ids ) );
	}

	/**
	 * Admit only an outer array row or the finite absence/failure sentinels.
	 *
	 * @param string                 $sql Sql.
	 * @param array<array-key,mixed> $args Raw bound SQL argument cells.
	 * @return RawRecord|null|false
	 */
	private function row( string $sql, array $args ) {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from fixed text and validated table names; all data values are bound.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false; }
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$row = $this->wpdb->get_row( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return false; }
		return $this->has_error() ? false : ( null === $row || false === $row ? null : ( is_array( $row ) ? $row : false ) );
	}

	/**
	 * Admit only outer array rows or a finite failure sentinel.
	 *
	 * @param string                 $sql Sql.
	 * @param array<array-key,mixed> $args Raw bound SQL argument cells.
	 * @return array<int,RawRecord>|null
	 */
	private function rows( string $sql, array $args ): ?array {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from fixed text and validated table names; all data values are bound.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return null; }
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$rows = $this->wpdb->get_results( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return null; }
		if ( $this->has_error() || ! is_array( $rows ) ) {
			return null;
		}
		$normalized = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				return null;
			}
			$normalized[] = $row;
		}
		return $normalized;
	}

	/**
	 * Admit a raw factory result as a version-four UUID.
	 */
	private function new_uuid(): ?string {
		try {
			$uuid = call_user_func( $this->uuid_factory );
		} catch ( Throwable $exception ) {
			return null;
		} return self::valid_uuid( $uuid ) && '4' === $uuid[14] ? $uuid : null; }
	/**
	 * Admit a raw clock result as a UTC SQL timestamp.
	 */
	private function now(): ?string {
		try {
			$timestamp = call_user_func( $this->clock );
		} catch ( Throwable $exception ) {
			return null;
		} return self::valid_timestamp( $timestamp ) ? $timestamp : null; }
	/**
	 * Clear the optional database-port error cell.
	 */
	private function clear_error(): void {
		if ( property_exists( $this->wpdb, 'last_error' ) ) {
			$this->wpdb->last_error = ''; } }
	/**
	 * Inspect the optional raw database-port error cell.
	 */
	private function has_error(): bool {
		return property_exists( $this->wpdb, 'last_error' ) && '' !== (string) $this->wpdb->last_error; }

	/**
	 * Project the supplied session cells into its redacted descriptor.
	 *
	 * @param array<array-key,mixed> $row Raw database-port observation.
	 * @return array<string,mixed>
	 */
	private function descriptor( array $row ): array {
		return array(
			'scan_ref'                        => $row['scan_ref'],
			'source_uuid'                     => $row['source_uuid'],
			'source_configuration_generation' => $row['source_configuration_generation'],
			'traversal_contract_version'      => $row['traversal_contract_version'],
			'traversal_policy_fingerprint'    => $row['traversal_policy_fingerprint'],
			'lifecycle_state'                 => $row['lifecycle_state'],
			'revision'                        => $row['revision'],
			'cursor_fingerprint'              => $row['cursor_fingerprint'],
			'counts'                          => array(
				'examined_count' => $row['examined_count'],
				'observed_count' => $row['observed_count'],
				'finding_count'  => $row['finding_count'],
			),
			'created_by'                      => $row['created_by'],
			'updated_by'                      => $row['updated_by'],
			'created_at'                      => $row['created_at'],
			'updated_at'                      => $row['updated_at'],
			'completed_at'                    => $row['completed_at'],
		);
	}

	/**
	 * Wrap the supplied descriptor in the constructed success envelope.
	 *
	 * @param array<array-key,mixed> $descriptor Descriptor.
	 * @return array{schema_version:int,state:'ok',session:RawRecord,reason_code:'accepted'}
	 */
	private static function success( array $descriptor ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'session'        => $descriptor,
			'reason_code'    => 'accepted',
		); }
	/**
	 * Construct a bounded review-status envelope.
	 *
	 * @param string $status Status.
	 * @return array{schema_version:int,state:'ok',review_status:'current'|'stale'|'invalid'|'not_found',reason_code:'accepted'}
	 */
	private static function review( string $status ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'review_status'  => in_array( $status, array( 'current', 'stale', 'invalid', 'not_found' ), true ) ? $status : 'invalid',
			'reason_code'    => 'accepted',
		); }

	/**
	 * Validate the raw scan ref.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_scan_ref( $value ): bool {
		return is_string( $value ) && strlen( $value ) <= self::MAX_SCAN_REF_BYTES && 1 === preg_match( '/^scan_v1_[A-Za-z0-9_-]{8,183}$/D', $value ); }
	/**
	 * Validate the raw uuid.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && strtolower( $value ) === $value && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value ); }
	/**
	 * Validate the raw fingerprint.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value ); }
	/**
	 * Validate the raw traversal contract.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_traversal_contract( $value ): bool {
		return is_int( $value ) && in_array( $value, array( 1, 2, 3 ), true ); }
	/**
	 * Validate the raw spool ref.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_spool_ref( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^spool_v1_[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value ); }
	/**
	 * Validate the raw finding reason.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_finding_reason( $value ): bool {
		return is_string( $value ) && in_array( $value, array( 'invalid_utf8', 'locator_too_long', 'component_too_long', 'unsafe_locator', 'symlink', 'not_regular_file', 'unreadable', 'vanished', 'double_sighting', 'nextcloud_data_directory' ), true ); }
	/**
	 * Derive the domain-separated fingerprint for an object UUID.
	 *
	 * @param string $object_uuid Object uuid.
	 */
	private static function entry_fingerprint( string $object_uuid ): string {
		return hash( 'sha256', self::ENTRY_FINGERPRINT_DOMAIN . "\0" . $object_uuid ); }
	/**
	 * Derive the domain-separated evidence fingerprint for a finding.
	 *
	 * @param string $entry_fingerprint Entry fingerprint.
	 * @param string $reason_code Reason code.
	 */
	private static function finding_evidence_fingerprint( string $entry_fingerprint, string $reason_code ): string {
		return hash( 'sha256', self::FINDING_EVIDENCE_DOMAIN . "\0" . $entry_fingerprint . "\0" . $reason_code ); }
	/**
	 * Validate the raw nullable fingerprint.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_nullable_fingerprint( $value ): bool {
		return null === $value || self::valid_fingerprint( $value ); }
	/**
	 * Validate the raw nullable algorithm.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_nullable_algorithm( $value ): bool {
		return null === $value || ( is_string( $value ) && 1 === preg_match( '/^[a-z0-9][a-z0-9._-]{0,31}$/D', $value ) ); }
	/**
	 * Validate the raw nullable text.
	 *
	 * @param mixed $value Raw value to validate.
	 * @param int   $max Max.
	 */
	private static function valid_nullable_text( $value, int $max ): bool {
		return null === $value || ( is_string( $value ) && '' !== $value && strlen( $value ) <= $max && self::valid_utf8( $value ) && false === strpos( $value, "\0" ) && 1 !== preg_match( '/[\x00-\x1F\x7F]/', $value ) ); }
	/**
	 * Validate the raw nullable count.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_nullable_count( $value ): bool {
		return null === $value || null !== self::count_int( $value ); }
	/**
	 * Validate the raw nullable input count.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_nullable_input_count( $value ): bool {
		return null === $value || ( is_int( $value ) && $value >= 0 && $value <= self::MAX_COUNT ); }
	/**
	 * Validate the raw input count.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_input_count( $value ): bool {
		return is_int( $value ) && $value >= 0 && $value <= self::MAX_COUNT;
	}
	/**
	 * Validate the raw nullable timestamp.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_nullable_timestamp( $value ): bool {
		return null === $value || self::valid_timestamp( $value ); }
	/**
	 * Validate the raw counts.
	 *
	 * @param mixed $counts Raw count fields to validate.
	 */
	private static function valid_counts( $counts ): bool {
		return is_array( $counts ) && array_keys( $counts ) === array( 'examined_count', 'observed_count', 'finding_count' ) && null !== self::count_int( $counts['examined_count'] ) && null !== self::count_int( $counts['observed_count'] ) && null !== self::count_int( $counts['finding_count'] ) && self::count_int( $counts['observed_count'] ) <= self::count_int( $counts['examined_count'] ) && self::count_int( $counts['finding_count'] ) <= self::count_int( $counts['examined_count'] ); }
	/**
	 * Validate the raw input counts.
	 *
	 * @param mixed $counts Raw count fields to validate.
	 */
	private static function valid_input_counts( $counts ): bool {
		return is_array( $counts ) && array_keys( $counts ) === array( 'examined_count', 'observed_count', 'finding_count' ) && self::valid_nullable_input_count( $counts['examined_count'] ) && self::valid_nullable_input_count( $counts['observed_count'] ) && self::valid_nullable_input_count( $counts['finding_count'] ) && null !== $counts['examined_count'] && null !== $counts['observed_count'] && null !== $counts['finding_count'] && $counts['observed_count'] <= $counts['examined_count'] && $counts['finding_count'] <= $counts['examined_count']; }
	/**
	 * Validate the raw positive input.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_positive_input( $value ): bool {
		return is_int( $value ) && $value > 0 && $value <= self::MAX_COUNT; }
	/**
	 * Positive int.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function positive_int( $value ): ?int {
		$value = self::count_int( $value );
		return null !== $value && $value > 0 ? $value : null; }
	/**
	 * Binary int.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function binary_int( $value ): ?int {
		$value = self::count_int( $value );
		return null !== $value && $value <= 1 ? $value : null; }
	/**
	 * Count int.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function count_int( $value ): ?int {
		return is_int( $value ) && $value >= 0 && $value <= self::MAX_COUNT ? $value : ( is_string( $value ) && 1 === preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) && strlen( $value ) < 17 && (int) $value <= self::MAX_COUNT ? (int) $value : null ); }
	/**
	 * Validate the raw timestamp.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_timestamp( $value ): bool {
		if ( ! is_string( $value ) || 1 !== preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value ) ) {
			return false;
		} try {
			$date = DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $value, new DateTimeZone( 'UTC' ) );
		} catch ( Throwable $exception ) {
			return false;
		} $errors = DateTimeImmutable::getLastErrors();
		return false !== $date && ( false === $errors || ( 0 === $errors['warning_count'] && 0 === $errors['error_count'] ) ) && $date->format( 'Y-m-d H:i:s' ) === $value; }
	/**
	 * Validate the raw utf8.
	 *
	 * @param string $value Raw value to validate.
	 */
	private static function valid_utf8( string $value ): bool {
		return function_exists( 'mb_check_encoding' ) ? mb_check_encoding( $value, 'UTF-8' ) : 1 === preg_match( '//u', $value ); }
	/**
	 * Compare key sets independently of their input order.
	 *
	 * @param array<array-key,mixed>  $value Raw value to validate.
	 * @param array<array-key,string> $expected Expected keys or session fields.
	 */
	private static function exact_keys( array $value, array $expected ): bool {
		$keys = array_keys( $value );
		sort( $keys, SORT_STRING );
		sort( $expected, SORT_STRING );
		return $keys === $expected; }

	/**
	 * Construct a bounded failure envelope without a session payload.
	 *
	 * @param string $reason Reason.
	 * @param string $state State.
	 * @return array{schema_version:int,state:'failed'|'unavailable'|'conflict',session:null,active_scan_ref:null,reason_code:'invalid_request'|'not_ready'|'not_found'|'conflict'|'transient_failure'|'rollback_unconfirmed'|'scan_in_progress'|'stale_session'}
	 */
	private static function failure( string $reason, string $state = 'failed' ): array {
		return array(
			'schema_version'  => self::SCHEMA_VERSION,
			'state'           => in_array( $state, array( 'failed', 'unavailable', 'conflict' ), true ) ? $state : 'failed',
			'session'         => null,
			'active_scan_ref' => null,
			'reason_code'     => in_array( $reason, array( 'invalid_request', 'not_ready', 'not_found', 'conflict', 'transient_failure', 'rollback_unconfirmed', 'scan_in_progress', 'stale_session', 'superseded' ), true ) ? $reason : 'transient_failure',
		);
	}
}

<?php
/**
 * Protected source-link persistence with accepted evidence and event history.
 *
 * ADR-0175 keeps this service detached from scanning, jobs, routes and
 * catalogue ownership. It owns only the link row, its revision CAS and the
 * append-only event that records each accepted transition, reads where a
 * linked file lives, and removes links whose version is deleted.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Transaction_State', false ) ) {
	require_once __DIR__ . '/class-free-library-transaction-state.php';
}

if ( ! class_exists( 'Free_Library_Source_Boundary_Migration', false ) ) {
	require_once __DIR__ . '/class-free-library-source-boundary-migration.php';
}

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}

/**
 * Persist item-version links to source objects and their transition history.
 *
 * @phpstan-type RawRecord array<array-key,mixed>
 */
final class Free_Library_Source_Link_Store {
	const SCHEMA_VERSION        = 1;
	const SOURCE_SCHEMA_VERSION = 14;
	const MAX_COUNT             = 9007199254740991;
	const MAX_PAGE_SIZE         = 100;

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
	 * Connection the transaction was started on, when it is known.
	 *
	 * @var int|null
	 */
	private $connection = null;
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
			throw new InvalidArgumentException( 'Invalid source link store dependency.' );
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
	 * Create one link for an item version, or replay an identical existing one.
	 *
	 * The command has exactly these keys: item_id, item_version_id, source_id,
	 * source_object_id, link_mode, evidence and actor. Joins the caller's
	 * transaction when there is one, and then neither commits nor rolls back:
	 * a caller that gets a failure must roll back.
	 *
	 * @param array<array-key,mixed> $command Raw command fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function create( array $command ): array {
		$validated = self::validate_create( $command );
		if ( null === $validated ) {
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
		$link_uuid = $this->new_uuid();
		$joined    = Free_Library_Transaction_State::is_active( $this->wpdb );
		if ( null === $link_uuid || null === $joined || ( ! $joined && ! $this->begin_transaction() ) ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		try {
			$object = $this->read_object( $tables, $validated['source_object_id'], true );
			if ( 'accepted' !== $object['state'] ) {
				return $this->abort( 'not_found' === $object['state'] ? 'object_not_found' : 'transient_failure', 'not_found' === $object['state'] ? 'failed' : 'unavailable' );
			}
			if ( $object['row']['source_id'] !== $validated['source_id'] ) {
				return $this->abort( 'source_mismatch', 'conflict' );
			}
			if ( $object['row']['observation_revision'] !== $validated['evidence']['observation_revision'] ) {
				return $this->abort( 'observation_conflict', 'conflict' );
			}
			$existing = $this->read_link_by_version( $tables, $validated['item_version_id'], true );
			if ( 'not_found' !== $existing['state'] && 'accepted' !== $existing['state'] ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( 'accepted' === $existing['state'] ) {
				$replay = self::same_creation( $existing['row'], $validated );
				if ( ! $this->rollback() ) {
					return self::failure( 'rollback_unconfirmed', 'unavailable' );
				}
				return $replay ? self::success( $existing['row'], 'replayed' ) : self::failure( 'conflict', 'conflict' );
			}
			if ( ! $this->insert_link( $tables, $link_uuid, $validated, $timestamp ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$created = $this->read_link( $tables, $link_uuid, true );
			if ( 'accepted' !== $created['state'] ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$event = $this->event_record( 'created', $created['row'], null, $created['row']['source_object_id'], $validated['evidence'], null, null, $validated['actor'] );
			if ( null === $event || ! $this->insert_event( $tables, $created['row']['id'], $event, $timestamp ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( $joined ) {
				return self::success( $created['row'] );
			}
			$this->commit();
			if ( $this->rollback_unconfirmed ) {
				return self::failure( 'rollback_unconfirmed', 'unavailable' );
			}
			$readback = $this->read_link( $tables, $link_uuid, false );
			return 'accepted' === $readback['state'] && $readback['row'] === $created['row'] ? self::success( $readback['row'] ) : self::failure( 'transient_failure', 'unavailable' );
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		}
	}

	/**
	 * Re-point one link at another object of the same source.
	 *
	 * The command has exactly these keys: link_uuid, expected_revision,
	 * to_source_object_id, evidence, scan_id, actor and reason_code.
	 *
	 * @param array<array-key,mixed> $command Raw command fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function repoint( array $command ): array {
		$validated = self::validate_repoint( $command );
		return null === $validated ? self::failure( 'invalid_request' ) : $this->apply_transition( $validated, 'repoint' );
	}

	/**
	 * Mark one link's object missing after a completed scan observation.
	 *
	 * The command has exactly these keys: link_uuid, expected_revision,
	 * scan_id and actor.
	 *
	 * @param array<array-key,mixed> $command Raw command fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function mark_missing( array $command ): array {
		$validated = self::validate_mark_missing( $command );
		return null === $validated ? self::failure( 'invalid_request' ) : $this->apply_transition( $validated, 'mark_missing' );
	}

	/**
	 * Clear a missing mark, holding the link when the evidence does not match.
	 *
	 * The command has exactly these keys: link_uuid, expected_revision,
	 * evidence, scan_id and actor.
	 *
	 * @param array<array-key,mixed> $command Raw command fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function clear_missing( array $command ): array {
		$validated = self::validate_clear_missing( $command );
		return null === $validated ? self::failure( 'invalid_request' ) : $this->apply_transition( $validated, 'clear_missing' );
	}

	/**
	 * Hold a changed in-place link until a person reviews its bytes.
	 *
	 * The command has exactly these keys: link_uuid, expected_revision,
	 * evidence, scan_id and actor.
	 *
	 * @param array<array-key,mixed> $command Raw command fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function hold( array $command ): array {
		$validated = self::validate_hold( $command );
		return null === $validated ? self::failure( 'invalid_request' ) : $this->apply_transition( $validated, 'hold' );
	}

	/**
	 * Accept changed evidence for a held link, or a draft/private link.
	 *
	 * The command has exactly these keys: link_uuid, expected_revision,
	 * evidence and actor.
	 *
	 * @param array<array-key,mixed> $command Raw command fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function accept_change( array $command ): array {
		$validated = self::validate_accept_change( $command );
		return null === $validated ? self::failure( 'invalid_request' ) : $this->apply_transition( $validated, 'accept_change' );
	}

	/**
	 * Accept changed evidence unless the item is published for others by now.
	 *
	 * This is for a job, which acts without a person who has looked. The
	 * command is that of accept_change().
	 *
	 * @param array<array-key,mixed> $command Raw command fields, validated by this operation.
	 * @return array<string,mixed> An `item_published` conflict for a published item that is not private.
	 */
	public function accept_unpublished( array $command ): array {
		$validated = self::validate_accept_change( $command );
		return null === $validated ? self::failure( 'invalid_request' ) : $this->apply_transition( $validated, 'accept_unpublished' );
	}

	/**
	 * Turn a link into one of a copy: the version now has the Library's own file.
	 *
	 * The command has exactly these keys: link_uuid, expected_revision and
	 * actor. Joins the caller's transaction when there is one, as create() does.
	 *
	 * @param array<array-key,mixed> $command Raw command fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function mark_copied( array $command ): array {
		$validated = self::validate_link_command( $command, array( 'link_uuid', 'expected_revision', 'actor' ), false, false );
		return null === $validated ? self::failure( 'invalid_request' ) : $this->apply_transition( $validated, 'copy' );
	}

	/**
	 * Note that the file of a link could not be copied. The link stays as it is.
	 *
	 * Each event has a revision of its own, so this moves the revision on.
	 * The command has exactly these keys: link_uuid, expected_revision,
	 * reason_code and actor.
	 *
	 * @param array<array-key,mixed> $command Raw command fields, validated by this operation.
	 * @return array<string,mixed>
	 */
	public function copy_failed( array $command ): array {
		$validated = self::validate_link_command( $command, array( 'link_uuid', 'expected_revision', 'reason_code', 'actor' ), false, false );
		if ( null === $validated || ! is_string( $command['reason_code'] ) || 1 !== preg_match( '/^[a-z_]{1,64}$/D', $command['reason_code'] ) ) {
			return self::failure( 'invalid_request' );
		}
		return $this->apply_transition( $validated + array( 'reason_code' => $command['reason_code'] ), 'copy_failed' );
	}

	/**
	 * Whether the file of any of some versions was copied into the Library.
	 *
	 * @param array<array-key,mixed> $version_ids Item version ids.
	 * @return bool|null Null when it cannot be read.
	 */
	public function any_copied( array $version_ids ): ?bool {
		$ids    = array_values( array_filter( array_map( 'intval', $version_ids ), static fn( int $id ): bool => $id > 0 ) );
		$tables = $this->tables();
		if ( array() === $ids ) {
			return false;
		}
		if ( null !== $this->schema_ready() || null === $tables ) {
			return null;
		}
		$in   = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$rows = $this->rows( "SELECT id FROM {$tables['links']} WHERE link_mode = 'copied' AND item_version_id IN ({$in}) LIMIT 1", $ids );
		return null === $rows ? null : array() !== $rows;
	}

	/**
	 * Read the link owned by one item version.
	 *
	 * @param array<array-key,mixed> $command Exactly item_version_id.
	 * @return array<string,mixed>
	 */
	public function read_by_version( array $command ): array {
		if ( ! self::exact_keys( $command, array( 'item_version_id' ) ) || ! self::valid_positive_input( $command['item_version_id'] ) ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		$result = $this->read_link_by_version( $tables, (int) $command['item_version_id'], false );
		return 'accepted' === $result['state'] ? self::success( $result['row'] ) : self::read_failure( $result['state'] );
	}

	/**
	 * Whether any version still reads its file where a source has it.
	 *
	 * @param int $object_id Row id of the file.
	 * @return bool|null Null when it cannot be read.
	 */
	public function reads_in_place( int $object_id ): ?bool {
		$tables = $this->tables();
		if ( null === $tables || null !== $this->schema_ready() ) {
			return null;
		}
		$rows = $this->rows( "SELECT id FROM {$tables['links']} WHERE source_object_id = %d AND link_mode = 'in_place' LIMIT 1", array( $object_id ) );
		return null === $rows ? null : array() !== $rows;
	}

	/**
	 * Read one link by its public UUID.
	 *
	 * @param array<array-key,mixed> $command Exactly link_uuid.
	 * @return array<string,mixed>
	 */
	public function read( array $command ): array {
		if ( ! self::exact_keys( $command, array( 'link_uuid' ) ) || ! self::valid_uuid( $command['link_uuid'] ) ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		$result = $this->read_link( $tables, $command['link_uuid'], false );
		return 'accepted' === $result['state'] ? self::success( $result['row'] ) : self::read_failure( $result['state'] );
	}

	/**
	 * Read one link with where its object lives: the object's locator and its source.
	 *
	 * The locator is for trusted in-process use only.
	 *
	 * @param array<array-key,mixed> $command Exactly link_uuid.
	 * @return array<string,mixed> As read(), with `locator` and `source_uuid` when the state is ok.
	 */
	public function read_location( array $command ): array {
		$read   = $this->read( $command );
		$tables = $this->tables();
		if ( 'ok' !== $read['state'] || null === $tables ) {
			return $read;
		}
		$row = $this->row(
			"SELECT o.locator_ref, s.source_uuid FROM {$tables['objects']} o INNER JOIN {$tables['sources']} s ON s.id = o.source_id WHERE o.id = %d AND o.source_id = %d LIMIT 1",
			array( $read['link']['source_object_id'], $read['link']['source_id'] )
		);
		if ( ! is_array( $row ) || ! is_string( $row['locator_ref'] ?? null ) || ! self::valid_uuid( $row['source_uuid'] ?? null ) ) {
			return false === $row ? self::failure( 'transient_failure', 'unavailable' ) : self::failure( 'object_not_found' );
		}
		return $read + array(
			'locator'     => $row['locator_ref'],
			'source_uuid' => $row['source_uuid'],
		);
	}

	/**
	 * Remove the links of deleted item versions, with their history.
	 *
	 * Joins the caller's transaction when there is one, so the links go exactly
	 * when the versions do. It does nothing where the source tables were never
	 * installed. No file is touched.
	 *
	 * @param array<array-key,mixed> $version_ids Item version ids.
	 * @return bool False when the links may still be there.
	 */
	public function remove_for_versions( array $version_ids ): bool {
		$ids = array_values( array_filter( array_map( 'intval', $version_ids ), static fn( int $id ): bool => $id > 0 ) );
		if ( array() === $ids || false === get_option( Free_Library_Source_Boundary_Migration::OPTION_NAME, false ) ) {
			return true;
		}
		$tables = $this->tables();
		if ( null === $tables || $this->rollback_unconfirmed ) {
			return false;
		}
		// A schema in mid-migration may lack the link tables. The one of the events
		// is made last, and no link is written before it is there.
		$present = $this->rows( 'SHOW TABLES LIKE %s', array( addcslashes( $tables['events'], '_%\\' ) ) );
		if ( null === $present || array() === $present ) {
			return null !== $present;
		}
		$active = Free_Library_Transaction_State::is_active( $this->wpdb );
		if ( null === $active || ( ! $active && ! $this->begin_transaction() ) ) {
			return false;
		}
		$in      = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$removed = $this->execute( "DELETE FROM {$tables['events']} WHERE link_id IN (SELECT id FROM {$tables['links']} WHERE item_version_id IN ({$in}))", $ids )
			&& $this->execute( "DELETE FROM {$tables['links']} WHERE item_version_id IN ({$in})", $ids );
		if ( $active ) {
			return $removed;
		}
		if ( ! $removed ) {
			$this->rollback();
			return false;
		}
		return $this->commit();
	}

	/**
	 * List links for one object, ordered by link id.
	 *
	 * @param array<array-key,mixed> $command Exactly source_object_id, limit (1..100) and after_id.
	 * @return array<string,mixed>
	 */
	public function list_by_object( array $command ): array {
		if ( ! self::exact_keys( $command, array( 'source_object_id', 'limit', 'after_id' ) ) || ! self::valid_positive_input( $command['source_object_id'] ) || ! self::valid_page( $command ) ) {
			return self::failure( 'invalid_request' );
		}
		return $this->list_links( 'source_object_id', (int) $command['source_object_id'], null, (int) $command['limit'], (int) $command['after_id'] );
	}

	/**
	 * List links for one source and state, ordered by link id.
	 *
	 * @param array<array-key,mixed> $command Exactly source_id, link_state, limit (1..100) and after_id.
	 * @return array<string,mixed>
	 */
	public function list_by_source_state( array $command ): array {
		if ( ! self::exact_keys( $command, array( 'source_id', 'link_state', 'limit', 'after_id' ) ) || ! self::valid_positive_input( $command['source_id'] ) || ! self::valid_link_state( $command['link_state'] ) || ! self::valid_page( $command ) ) {
			return self::failure( 'invalid_request' );
		}
		return $this->list_links( 'source_id', (int) $command['source_id'], $command['link_state'], (int) $command['limit'], (int) $command['after_id'] );
	}

	/**
	 * Read one link's append-only event history.
	 *
	 * @param array<array-key,mixed> $command Exactly link_uuid, limit (1..100) and after_id.
	 * @return array<string,mixed>
	 */
	public function history( array $command ): array {
		if ( ! self::exact_keys( $command, array( 'link_uuid', 'limit', 'after_id' ) ) || ! self::valid_uuid( $command['link_uuid'] ) || ! self::valid_page( $command ) ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		$link = $this->read_link( $tables, $command['link_uuid'], false );
		if ( 'accepted' !== $link['state'] ) {
			return self::read_failure( $link['state'] );
		}
		$rows = $this->rows(
			"SELECT id, link_revision, event_kind, from_object_id, to_object_id, evidence_fingerprint, reason_code, scan_id, actor_id, created_at FROM {$tables['events']} WHERE link_id = %d AND id > %d ORDER BY id ASC LIMIT %d",
			array( $link['row']['id'], (int) $command['after_id'], (int) $command['limit'] )
		);
		if ( null === $rows ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		$events = array();
		foreach ( $rows as $row ) {
			$event = self::normalize_event( $row );
			if ( null === $event ) {
				return self::failure( 'malformed_state', 'unavailable' );
			}
			$event['link_uuid'] = $command['link_uuid'];
			$events[]           = $event;
		}
		$last = end( $events );
		$next = count( $events ) === (int) $command['limit'] && is_array( $last ) ? (int) $last['event_id'] : null;
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'link'           => null,
			'events'         => $events,
			'next_after_id'  => $next,
			'reason_code'    => 'accepted',
		);
	}

	/**
	 * Run one link transition inside a revision-CAS transaction.
	 *
	 * @param array<string,mixed> $command Validated transition command.
	 * @param string              $operation Operation name selecting the transition rules.
	 * @return array<string,mixed>
	 */
	private function apply_transition( array $command, string $operation ): array {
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
		$joined = Free_Library_Transaction_State::is_active( $this->wpdb );
		// Only a copy is made inside a transaction of the caller.
		if ( null === $joined || ( ( ! $joined || 'copy' !== $operation ) && ! $this->begin_transaction() ) ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		try {
			$read = $this->read_link( $tables, $command['link_uuid'], true );
			if ( 'accepted' !== $read['state'] ) {
				return $this->abort( 'not_found' === $read['state'] ? 'link_not_found' : 'transient_failure', 'not_found' === $read['state'] ? 'failed' : 'unavailable' );
			}
			$current = $read['row'];
			if ( $current['revision'] !== $command['expected_revision'] || $current['revision'] >= self::MAX_COUNT ) {
				return $this->abort( 'revision_conflict', 'conflict' );
			}
			$transition = $this->transition( $tables, $current, $command, $operation, $timestamp );
			if ( 'accepted' !== $transition['state'] ) {
				return $this->abort( $transition['reason'], $transition['state'] );
			}
			$next = $transition['link'];
			if ( ! $this->update_link( $tables, $current, $next ) ) {
				return $this->abort( 'revision_conflict', 'conflict' );
			}
			if ( 'accepted_change' === $transition['event_kind'] && ! $this->measure( $tables, $next ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			$event = $this->event_record( $transition['event_kind'], $next, $transition['from_object_id'], $transition['to_object_id'], $transition['evidence'], $command['reason_code'] ?? null, $command['scan_id'] ?? null, $command['actor'] );
			if ( null === $event || ! $this->insert_event( $tables, $current['id'], $event, $timestamp ) ) {
				return $this->abort( 'transient_failure', 'unavailable' );
			}
			if ( $joined && 'copy' === $operation ) {
				return self::success( $next );
			}
			$this->commit();
			if ( $this->rollback_unconfirmed ) {
				return self::failure( 'rollback_unconfirmed', 'unavailable' );
			}
			// Another command with the same expected revision can leave an identical row, so the event at the new
			// revision must be this command's own before success is reported.
			$readback = $this->read_link( $tables, $current['link_uuid'], false );
			return 'accepted' === $readback['state'] && $readback['row'] === $next && $this->event_landed( $tables, $current['id'], $event ) ? self::success( $readback['row'] ) : self::failure( 'transient_failure', 'unavailable' );
		} catch ( Throwable $exception ) {
			return $this->abort( 'transient_failure', 'unavailable' );
		}
	}

	/**
	 * Whether the event stored at a link revision is exactly the one this command wrote.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $link_id Link row id.
	 * @param array<string,mixed>  $event Event record this command inserted.
	 * @return bool
	 */
	private function event_landed( array $tables, int $link_id, array $event ): bool {
		$rows = $this->rows(
			"SELECT id, link_revision, event_kind, from_object_id, to_object_id, evidence_fingerprint, reason_code, scan_id, actor_id, created_at FROM {$tables['events']} WHERE link_id = %d AND link_revision = %d",
			array( $link_id, $event['link_revision'] )
		);
		if ( null === $rows || 1 !== count( $rows ) ) {
			return false;
		}
		$stored = self::normalize_event( $rows[0] );
		if ( null === $stored ) {
			return false;
		}
		foreach ( array( 'link_revision', 'event_kind', 'from_object_id', 'to_object_id', 'evidence_fingerprint', 'reason_code', 'scan_id', 'actor_id' ) as $key ) {
			if ( $stored[ $key ] !== $event[ $key ] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Apply one operation's state rules to the locked link row.
	 *
	 * @param array<string,string>  $tables Constructed canonical table mappings.
	 * @param array<string,mixed>   $current Locked normalized link row.
	 * @param array<string,mixed>   $command Validated transition command.
	 * @param string                $operation Operation name selecting the rules.
	 * @param string                $timestamp Timestamp for the next row.
	 * @return array{state:'accepted',link:array<string,mixed>,event_kind:string,evidence:array<string,mixed>,from_object_id:int|null,to_object_id:int|null}|array{state:'conflict'|'invalid'|'unavailable',reason:string}
	 */
	private function transition( array $tables, array $current, array $command, string $operation, string $timestamp ): array {
		$next               = $current;
		$next['revision']   = $current['revision'] + 1;
		$next['updated_by'] = $command['actor'];
		$next['updated_at'] = $timestamp;
		$evidence           = $command['evidence'] ?? $current['accepted_evidence'];
		$from               = $current['source_object_id'];
		$to                 = $current['source_object_id'];
		$kind               = '';
		if ( 'repoint' === $operation ) {
			$target = $this->read_object( $tables, $command['to_source_object_id'], true );
			if ( 'accepted' !== $target['state'] ) {
				return array( 'state' => 'invalid', 'reason' => 'not_found' === $target['state'] ? 'object_not_found' : 'transient_failure' );
			}
			if ( $target['row']['source_id'] !== $current['source_id'] ) {
				return array( 'state' => 'conflict', 'reason' => 'source_mismatch' );
			}
			if ( $target['row']['id'] === $current['source_object_id'] ) {
				return array( 'state' => 'invalid', 'reason' => 'same_object' );
			}
			if ( $target['row']['observation_revision'] !== $evidence['observation_revision'] ) {
				return array( 'state' => 'conflict', 'reason' => 'observation_conflict' );
			}
			// A move decides where the file is, not whether its bytes are approved: a provider file id survives an
			// edit, so the destination's content is confirmed against the accepted content like a returning file.
			$to                       = $target['row']['id'];
			$next['source_object_id'] = $to;
			$next                     = self::confirm_content( $current, $evidence, $next );
			$kind                     = 'repointed';
		} elseif ( 'copy' === $operation ) {
			if ( 'in_place' !== $current['link_mode'] || 'held' === $current['link_state'] ) {
				return array( 'state' => 'conflict', 'reason' => 'state_conflict' );
			}
			$next['link_mode']  = 'copied';
			$next['link_state'] = 'current';
			$kind               = 'copied';
		} elseif ( 'copy_failed' === $operation ) {
			$kind = 'copy_failed';
		} elseif ( 'mark_missing' === $operation ) {
			if ( ! in_array( $current['link_state'], array( 'current', 'held' ), true ) ) {
				return array( 'state' => 'conflict', 'reason' => 'state_conflict' );
			}
			$next['link_state'] = 'missing';
			$kind               = 'marked_missing';
		} elseif ( 'clear_missing' === $operation ) {
			if ( 'missing' !== $current['link_state'] ) {
				return array( 'state' => 'conflict', 'reason' => 'state_conflict' );
			}
			$fence = $this->fence_observation( $tables, $current['source_object_id'], $evidence );
			if ( null !== $fence ) {
				return $fence;
			}
			$next = self::confirm_content( $current, $evidence, $next );
			$kind = 'current' === $next['link_state'] ? 'cleared_missing' : 'held';
		} elseif ( 'hold' === $operation ) {
			if ( 'copied' === $current['link_mode'] ) {
				return array( 'state' => 'invalid', 'reason' => 'invalid_request' );
			}
			if ( 'current' !== $current['link_state'] ) {
				return array( 'state' => 'conflict', 'reason' => 'state_conflict' );
			}
			$fence = $this->fence_observation( $tables, $current['source_object_id'], $evidence );
			if ( null !== $fence ) {
				return $fence;
			}
			$next['link_state'] = 'held';
			$kind               = 'held';
		} elseif ( 'accept_change' === $operation || 'accept_unpublished' === $operation ) {
			if ( ! in_array( $current['link_state'], array( 'held', 'current' ), true ) ) {
				return array( 'state' => 'conflict', 'reason' => 'state_conflict' );
			}
			if ( 'accept_unpublished' === $operation ) {
				// Locked, so that publishing waits for this or this sees it.
				$item = $this->row( "SELECT status, visibility FROM {$tables['items']} WHERE id = %d LIMIT 1 FOR UPDATE", array( $current['item_id'] ) );
				if ( false === $item ) {
					return array( 'state' => 'unavailable', 'reason' => 'transient_failure' );
				}
				if ( null === $item ) {
					return array( 'state' => 'conflict', 'reason' => 'item_not_found' );
				}
				if ( 'publish' === $item['status'] && 'private' !== $item['visibility'] ) {
					return array( 'state' => 'conflict', 'reason' => 'item_published' );
				}
			}
			$fence = $this->fence_observation( $tables, $current['source_object_id'], $evidence );
			if ( null !== $fence ) {
				return $fence;
			}
			$next['link_state']        = 'current';
			$next['accepted_evidence'] = $evidence;
			$kind                      = 'accepted_change';
		} else {
			return array( 'state' => 'invalid', 'reason' => 'invalid_request' );
		}
		return array(
			'state'          => 'accepted',
			'link'           => $next,
			'event_kind'     => $kind,
			'evidence'       => $evidence,
			'from_object_id' => $from,
			'to_object_id'   => $to,
		);
	}

	/**
	 * List links through one internally selected indexed column.
	 *
	 * @param string      $column Closed column selector: source_object_id or source_id.
	 * @param int         $identity Selected object or source identity.
	 * @param string|null $link_state Optional exact state filter.
	 * @param int         $limit Bounded page size.
	 * @param int         $after_id Exclusive link identity cursor.
	 * @return array<string,mixed>
	 */
	private function list_links( string $column, int $identity, ?string $link_state, int $limit, int $after_id ): array {
		if ( ! in_array( $column, array( 'source_object_id', 'source_id' ), true ) ) {
			return self::failure( 'invalid_request' );
		}
		$failure = $this->schema_ready();
		$tables  = $this->tables();
		if ( null !== $failure || null === $tables ) {
			return $failure ?? self::failure( 'invalid_request' );
		}
		$args = array( $identity );
		$sql  = "SELECT id, link_uuid, item_id, item_version_id, source_id, source_object_id, link_mode, link_state, accepted_observation_revision, accepted_size_bytes, accepted_etag_fingerprint, accepted_sample_fingerprint, accepted_full_hash, revision, created_by, updated_by, created_at, updated_at FROM {$tables['links']} WHERE {$column} = %d";
		if ( null !== $link_state ) {
			$sql   .= ' AND link_state = %s';
			$args[] = $link_state;
		}
		$sql   .= ' AND id > %d ORDER BY id ASC LIMIT %d';
		$args[] = $after_id;
		$args[] = $limit;
		$rows   = $this->rows( $sql, $args );
		if ( null === $rows ) {
			return self::failure( 'transient_failure', 'unavailable' );
		}
		$links = array();
		foreach ( $rows as $row ) {
			$link = self::normalize_link( $row );
			if ( null === $link ) {
				return self::failure( 'malformed_state', 'unavailable' );
			}
			$links[] = $link;
		}
		$last = end( $links );
		$next = count( $links ) === $limit && false !== $last ? (int) $last['id'] : null;
		return self::page_success( $links, $next );
	}

	/**
	 * Construct the canonical source table mappings.
	 *
	 * @return array<string,string>|null
	 */
	private function tables(): ?array {
		return 1 === preg_match( '/^[A-Za-z0-9_]+$/D', $this->table_prefix ) ? array(
			'objects'  => $this->table_prefix . 'source_objects',
			'analyses' => $this->table_prefix . 'source_object_analyses',
			'sources'  => $this->table_prefix . 'catalogue_sources',
			'links'    => $this->table_prefix . 'source_links',
			'events'   => $this->table_prefix . 'source_link_events',
			'items'    => $this->table_prefix . 'items',
			'parts'    => $this->table_prefix . 'recording_parts',
		) : null;
	}

	/**
	 * Admit the raw verifier report or return the finite readiness refusal.
	 *
	 * @return array<string,mixed>|null
	 */
	private function schema_ready(): ?array {
		try {
			$report = null === $this->schema_verifier ? null : ( is_callable( $this->schema_verifier ) ? call_user_func( $this->schema_verifier ) : $this->schema_verifier->verify() );
		} catch ( Throwable $exception ) {
			$report = null;
		}
		return is_array( $report ) && true === ( $report['verified'] ?? null ) && 'verify' === ( $report['phase'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['schema_version'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['target_schema_version'] ?? null ) && 'verified' === ( $report['status'] ?? null ) && 'verified' === ( $report['phase_state'] ?? null ) && 'ready' === ( $report['schema_state'] ?? null ) && 'valid' === ( $report['marker_state'] ?? null ) && 'ready' === ( $report['marker_status'] ?? null ) && self::SOURCE_SCHEMA_VERSION === ( $report['marker_schema_version'] ?? null ) && array() === ( $report['writes']['tables'] ?? null ) && array() === ( $report['writes']['options'] ?? null ) && array() === ( $report['errors'] ?? null ) ? null : self::failure( 'not_ready', 'unavailable' );
	}

	/**
	 * Read and normalize one source object with a finite read-status envelope.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $object_id Source object identity.
	 * @param bool                 $for_update Whether to take the transaction row lock.
	 * @return array{state:'accepted',row:array{id:int,source_id:int,observation_revision:int}}|array{state:'not_found'|'database_error'|'malformed'}
	 */
	private function read_object( array $tables, int $object_id, bool $for_update ): array {
		$row = $this->row( 'SELECT id, source_id, observation_revision FROM ' . $tables['objects'] . ' WHERE id = %d LIMIT 1' . ( $for_update ? ' FOR UPDATE' : '' ), array( $object_id ) );
		if ( false === $row ) {
			return array( 'state' => 'database_error' );
		}
		if ( null === $row ) {
			return array( 'state' => 'not_found' );
		}
		if ( array_keys( $row ) !== array( 'id', 'source_id', 'observation_revision' ) ) {
			return array( 'state' => 'malformed' );
		}
		$id                  = self::positive_int( $row['id'] );
		$source_id           = self::positive_int( $row['source_id'] );
		$observation_revision = self::positive_int( $row['observation_revision'] );
		if ( null === $id || null === $source_id || null === $observation_revision ) {
			return array( 'state' => 'malformed' );
		}
		return array(
			'state' => 'accepted',
			'row'   => array(
				'id'                   => $id,
				'source_id'            => $source_id,
				'observation_revision' => $observation_revision,
			),
		);
	}

	/**
	 * Read and normalize one link by UUID.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param string               $link_uuid Link UUID.
	 * @param bool                 $for_update Whether to take the transaction row lock.
	 * @return array{state:'accepted',row:array<string,mixed>}|array{state:'not_found'|'database_error'|'malformed'}
	 */
	private function read_link( array $tables, string $link_uuid, bool $for_update ): array {
		return $this->read_link_where( $tables, 'link_uuid = %s', array( $link_uuid ), $for_update );
	}

	/**
	 * Read and normalize one link by its unique item version.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $item_version_id Item version identity.
	 * @param bool                 $for_update Whether to take the transaction row lock.
	 * @return array{state:'accepted',row:array<string,mixed>}|array{state:'not_found'|'database_error'|'malformed'}
	 */
	private function read_link_by_version( array $tables, int $item_version_id, bool $for_update ): array {
		return $this->read_link_where( $tables, 'item_version_id = %d', array( $item_version_id ), $for_update );
	}

	/**
	 * Read and normalize one link through a fixed caller-selected probe.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param string               $where Fixed probe with one placeholder.
	 * @param array<int,mixed>     $args Probe value.
	 * @param bool                 $for_update Whether to take the transaction row lock.
	 * @return array{state:'accepted',row:array<string,mixed>}|array{state:'not_found'|'database_error'|'malformed'}
	 */
	private function read_link_where( array $tables, string $where, array $args, bool $for_update ): array {
		$columns = 'id, link_uuid, item_id, item_version_id, source_id, source_object_id, link_mode, link_state, accepted_observation_revision, accepted_size_bytes, accepted_etag_fingerprint, accepted_sample_fingerprint, accepted_full_hash, revision, created_by, updated_by, created_at, updated_at';
		$row     = $this->row( "SELECT {$columns} FROM {$tables['links']} WHERE {$where} LIMIT 1" . ( $for_update ? ' FOR UPDATE' : '' ), $args );
		if ( false === $row ) {
			return array( 'state' => 'database_error' );
		}
		if ( null === $row ) {
			return array( 'state' => 'not_found' );
		}
		$normalized = self::normalize_link( $row );
		return null === $normalized ? array( 'state' => 'malformed' ) : array(
			'state' => 'accepted',
			'row'   => $normalized,
		);
	}

	/**
	 * Validate raw link cells and construct the normalized link record.
	 *
	 * @param mixed $row Raw database-port observation.
	 * @return array<string,mixed>|null
	 */
	private static function normalize_link( $row ): ?array {
		$keys = array( 'id', 'link_uuid', 'item_id', 'item_version_id', 'source_id', 'source_object_id', 'link_mode', 'link_state', 'accepted_observation_revision', 'accepted_size_bytes', 'accepted_etag_fingerprint', 'accepted_sample_fingerprint', 'accepted_full_hash', 'revision', 'created_by', 'updated_by', 'created_at', 'updated_at' );
		if ( ! is_array( $row ) || array_keys( $row ) !== $keys ) {
			return null;
		}
		$id                 = self::positive_int( $row['id'] );
		$item_id            = self::positive_int( $row['item_id'] );
		$item_version_id    = self::positive_int( $row['item_version_id'] );
		$source_id          = self::positive_int( $row['source_id'] );
		$source_object_id   = self::positive_int( $row['source_object_id'] );
		$observation        = self::positive_int( $row['accepted_observation_revision'] );
		$revision           = self::positive_int( $row['revision'] );
		$created_by         = self::nullable_positive_int( $row['created_by'] );
		$updated_by         = self::nullable_positive_int( $row['updated_by'] );
		$size               = null === $row['accepted_size_bytes'] ? null : self::count_int( $row['accepted_size_bytes'] );
		if ( null === $id || ! self::valid_uuid( $row['link_uuid'] ) || null === $item_id || null === $item_version_id || null === $source_id || null === $source_object_id || ! in_array( $row['link_mode'], array( 'in_place', 'copied' ), true ) || ! in_array( $row['link_state'], array( 'current', 'missing', 'held' ), true ) || null === $observation || null === $revision || false === $created_by || false === $updated_by || ! self::valid_timestamp( $row['created_at'] ) || ! self::valid_timestamp( $row['updated_at'] ) || ( null !== $row['accepted_size_bytes'] && null === $size ) || ( null !== $row['accepted_etag_fingerprint'] && ! self::valid_fingerprint( $row['accepted_etag_fingerprint'] ) ) || ( null !== $row['accepted_sample_fingerprint'] && ! self::valid_short_fingerprint( $row['accepted_sample_fingerprint'] ) ) || ( null !== $row['accepted_full_hash'] && ! self::valid_short_fingerprint( $row['accepted_full_hash'] ) ) ) {
			return null;
		}
		return array(
			'id'                  => $id,
			'link_uuid'           => $row['link_uuid'],
			'item_id'             => $item_id,
			'item_version_id'     => $item_version_id,
			'source_id'           => $source_id,
			'source_object_id'    => $source_object_id,
			'link_mode'           => $row['link_mode'],
			'link_state'          => $row['link_state'],
			'accepted_evidence'   => array(
				'observation_revision' => $observation,
				'size_bytes'           => $size,
				'etag_fingerprint'     => $row['accepted_etag_fingerprint'],
				'sample_fingerprint'   => $row['accepted_sample_fingerprint'],
				'full_hash'            => $row['accepted_full_hash'],
			),
			'revision'            => $revision,
			'created_by'          => $created_by,
			'updated_by'          => $updated_by,
			'created_at'          => $row['created_at'],
			'updated_at'          => $row['updated_at'],
		);
	}

	/**
	 * Validate raw event cells and construct the normalized event record.
	 *
	 * @param mixed $row Raw database-port observation.
	 * @return array<string,mixed>|null
	 */
	private static function normalize_event( $row ): ?array {
		$keys = array( 'id', 'link_revision', 'event_kind', 'from_object_id', 'to_object_id', 'evidence_fingerprint', 'reason_code', 'scan_id', 'actor_id', 'created_at' );
		if ( ! is_array( $row ) || array_keys( $row ) !== $keys ) {
			return null;
		}
		$id         = self::positive_int( $row['id'] );
		$revision   = self::positive_int( $row['link_revision'] );
		$from       = self::nullable_positive_int( $row['from_object_id'] );
		$to         = self::nullable_positive_int( $row['to_object_id'] );
		$scan       = self::nullable_positive_int( $row['scan_id'] );
		$actor      = self::nullable_positive_int( $row['actor_id'] );
		$reason_ok  = null === $row['reason_code'] || ( is_string( $row['reason_code'] ) && strlen( $row['reason_code'] ) <= 64 );
		if ( null === $id || null === $revision || false === $from || false === $to || false === $scan || false === $actor || ! in_array( $row['event_kind'], array( 'created', 'repointed', 'marked_missing', 'cleared_missing', 'held', 'accepted_change', 'copied', 'copy_failed' ), true ) || ! self::valid_fingerprint( $row['evidence_fingerprint'] ) || ! $reason_ok || ! self::valid_timestamp( $row['created_at'] ) ) {
			return null;
		}
		return array(
			'event_id'             => $id,
			'link_revision'        => $revision,
			'event_kind'           => $row['event_kind'],
			'from_object_id'       => $from,
			'to_object_id'         => $to,
			'evidence_fingerprint' => $row['evidence_fingerprint'],
			'reason_code'          => $row['reason_code'],
			'scan_id'              => $scan,
			'actor_id'             => $actor,
			'created_at'           => $row['created_at'],
		);
	}

	/**
	 * Insert one link candidate.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param string               $link_uuid Validated link UUID.
	 * @param array<string,mixed>  $candidate Validated creation candidate.
	 * @param string               $timestamp Validated timestamp.
	 */
	private function insert_link( array $tables, string $link_uuid, array $candidate, string $timestamp ): bool {
		$evidence = $candidate['evidence'];
		return $this->write(
			"INSERT INTO {$tables['links']} (link_uuid, item_id, item_version_id, source_id, source_object_id, link_mode, link_state, accepted_observation_revision, accepted_size_bytes, accepted_etag_fingerprint, accepted_sample_fingerprint, accepted_full_hash, revision, created_by, updated_by, created_at, updated_at) VALUES (%s, %d, %d, %d, %d, %s, 'current', %d, NULLIF(%s, ''), NULLIF(%s, ''), NULLIF(%s, ''), NULLIF(%s, ''), 1, %d, %d, %s, %s)",
			array(
				$link_uuid,
				$candidate['item_id'],
				$candidate['item_version_id'],
				$candidate['source_id'],
				$candidate['source_object_id'],
				$candidate['link_mode'],
				$evidence['observation_revision'],
				null === $evidence['size_bytes'] ? '' : (string) $evidence['size_bytes'],
				null === $evidence['etag_fingerprint'] ? '' : $evidence['etag_fingerprint'],
				null === $evidence['sample_fingerprint'] ? '' : $evidence['sample_fingerprint'],
				null === $evidence['full_hash'] ? '' : $evidence['full_hash'],
				$candidate['actor'],
				$candidate['actor'],
				$timestamp,
				$timestamp,
			)
		);
	}

	/**
	 * Replace one locked link row through its exact revision CAS.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param array<string,mixed>  $current Locked normalized preimage.
	 * @param array<string,mixed>  $next Normalized postcondition.
	 */
	private function update_link( array $tables, array $current, array $next ): bool {
		$evidence = $next['accepted_evidence'];
		return $this->write(
			"UPDATE {$tables['links']} SET source_object_id = %d, link_mode = %s, link_state = %s, accepted_observation_revision = %d, accepted_size_bytes = NULLIF(%s, ''), accepted_etag_fingerprint = NULLIF(%s, ''), accepted_sample_fingerprint = NULLIF(%s, ''), accepted_full_hash = NULLIF(%s, ''), revision = %d, updated_by = %d, updated_at = %s WHERE id = %d AND revision = %d",
			array(
				$next['source_object_id'],
				$next['link_mode'],
				$next['link_state'],
				$evidence['observation_revision'],
				null === $evidence['size_bytes'] ? '' : (string) $evidence['size_bytes'],
				null === $evidence['etag_fingerprint'] ? '' : $evidence['etag_fingerprint'],
				null === $evidence['sample_fingerprint'] ? '' : $evidence['sample_fingerprint'],
				null === $evidence['full_hash'] ? '' : $evidence['full_hash'],
				$next['revision'],
				$next['updated_by'],
				$next['updated_at'],
				$current['id'],
				$current['revision'],
			)
		);
	}

	/**
	 * Append one event for the link revision it records.
	 *
	 * @param array<string,string> $tables Constructed canonical table mappings.
	 * @param int                  $link_id Link identity.
	 * @param array<string,mixed>  $event Normalized event fields.
	 * @param string               $timestamp Validated timestamp.
	 */
	private function insert_event( array $tables, int $link_id, array $event, string $timestamp ): bool {
		return $this->write(
			"INSERT INTO {$tables['events']} (link_id, link_revision, event_kind, from_object_id, to_object_id, evidence_fingerprint, reason_code, scan_id, actor_id, created_at) VALUES (%d, %d, %s, NULLIF(%d, 0), NULLIF(%d, 0), %s, NULLIF(%s, ''), NULLIF(%d, 0), NULLIF(%d, 0), %s)",
			array(
				$link_id,
				$event['link_revision'],
				$event['event_kind'],
				null === $event['from_object_id'] ? 0 : $event['from_object_id'],
				null === $event['to_object_id'] ? 0 : $event['to_object_id'],
				$event['evidence_fingerprint'],
				null === $event['reason_code'] ? '' : $event['reason_code'],
				null === $event['scan_id'] ? 0 : $event['scan_id'],
				null === $event['actor_id'] ? 0 : $event['actor_id'],
				$timestamp,
			)
		);
	}

	/**
	 * Build one event from the new link revision, its objects and evidence.
	 *
	 * @param string                 $kind Event kind.
	 * @param array<string,mixed>    $link Normalized postcondition link.
	 * @param int|null               $from Previous object identity.
	 * @param int|null               $to Next object identity.
	 * @param array<string,mixed>    $evidence Accepted or observed evidence.
	 * @param string|null            $reason Finite reason code.
	 * @param int|null               $scan Scan identity.
	 * @param int                    $actor Acting user identity.
	 * @return array<string,mixed>|null
	 */
	private function event_record( string $kind, array $link, ?int $from, ?int $to, array $evidence, ?string $reason, ?int $scan, int $actor ): ?array {
		$encoded = Free_Library_Source_Canonical_JSON::encode(
			array(
				'event_kind'     => $kind,
				'link_uuid'      => $link['link_uuid'],
				'link_revision'  => $link['revision'],
				'from_object_id' => $from,
				'to_object_id'   => $to,
				'evidence'       => $evidence,
			)
		);
		if ( 'accepted' !== ( $encoded['state'] ?? null ) ) {
			return null;
		}
		return array(
			'link_revision'        => $link['revision'],
			'event_kind'           => $kind,
			'from_object_id'       => $from,
			'to_object_id'         => $to,
			'evidence_fingerprint' => $encoded['fingerprint'],
			'reason_code'          => $reason,
			'scan_id'              => $scan,
			'actor_id'             => $actor,
		);
	}

	/**
	 * Whether an existing link is the exact creation replay.
	 *
	 * @param array<string,mixed> $link Normalized existing link.
	 * @param array<string,mixed> $candidate Validated creation candidate.
	 */
	private static function same_creation( array $link, array $candidate ): bool {
		return $link['item_id'] === $candidate['item_id']
			&& $link['item_version_id'] === $candidate['item_version_id']
			&& $link['source_id'] === $candidate['source_id']
			&& $link['source_object_id'] === $candidate['source_object_id']
			&& $link['link_mode'] === $candidate['link_mode']
			&& $link['accepted_evidence'] === $candidate['evidence'];
	}

	/**
	 * Admit the raw creation command.
	 *
	 * @param array<array-key,mixed> $command Raw command fields.
	 * @return array<string,mixed>|null
	 */
	private static function validate_create( array $command ): ?array {
		if ( ! self::exact_keys( $command, array( 'item_id', 'item_version_id', 'source_id', 'source_object_id', 'link_mode', 'evidence', 'actor' ) ) || ! self::valid_positive_input( $command['item_id'] ) || ! self::valid_positive_input( $command['item_version_id'] ) || ! self::valid_positive_input( $command['source_id'] ) || ! self::valid_positive_input( $command['source_object_id'] ) || ! self::valid_link_mode( $command['link_mode'] ) || ! self::valid_positive_input( $command['actor'] ) ) {
			return null;
		}
		$evidence = self::validate_evidence( $command['evidence'] );
		if ( null === $evidence ) {
			return null;
		}
		return array(
			'item_id'          => (int) $command['item_id'],
			'item_version_id'  => (int) $command['item_version_id'],
			'source_id'        => (int) $command['source_id'],
			'source_object_id' => (int) $command['source_object_id'],
			'link_mode'        => $command['link_mode'],
			'evidence'         => $evidence,
			'actor'            => (int) $command['actor'],
		);
	}

	/**
	 * Admit the raw repoint command.
	 *
	 * @param array<array-key,mixed> $command Raw command fields.
	 * @return array<string,mixed>|null
	 */
	private static function validate_repoint( array $command ): ?array {
		$base = self::validate_link_command( $command, array( 'link_uuid', 'expected_revision', 'to_source_object_id', 'evidence', 'scan_id', 'actor', 'reason_code' ), true, true );
		if ( null === $base || ! self::valid_positive_input( $command['to_source_object_id'] ) || ! in_array( $command['reason_code'], array( 'same_provider_file_id', 'local_identity', 's3_etag', 'full_hash', 'person_confirmed' ), true ) ) {
			return null;
		}
		$base['to_source_object_id'] = (int) $command['to_source_object_id'];
		$base['reason_code']         = $command['reason_code'];
		return $base;
	}

	/**
	 * Admit the raw missing-mark command.
	 *
	 * @param array<array-key,mixed> $command Raw command fields.
	 * @return array<string,mixed>|null
	 */
	private static function validate_mark_missing( array $command ): ?array {
		return self::validate_link_command( $command, array( 'link_uuid', 'expected_revision', 'scan_id', 'actor' ), false, true );
	}

	/**
	 * Admit the raw missing-clear command.
	 *
	 * @param array<array-key,mixed> $command Raw command fields.
	 * @return array<string,mixed>|null
	 */
	private static function validate_clear_missing( array $command ): ?array {
		return self::validate_link_command( $command, array( 'link_uuid', 'expected_revision', 'evidence', 'scan_id', 'actor' ), true, true );
	}

	/**
	 * Admit the raw hold command.
	 *
	 * @param array<array-key,mixed> $command Raw command fields.
	 * @return array<string,mixed>|null
	 */
	private static function validate_hold( array $command ): ?array {
		return self::validate_link_command( $command, array( 'link_uuid', 'expected_revision', 'evidence', 'scan_id', 'actor' ), true, true );
	}

	/**
	 * Admit the raw accepted-change command.
	 *
	 * @param array<array-key,mixed> $command Raw command fields.
	 * @return array<string,mixed>|null
	 */
	private static function validate_accept_change( array $command ): ?array {
		return self::validate_link_command( $command, array( 'link_uuid', 'expected_revision', 'evidence', 'actor' ), true, false );
	}

	/**
	 * Admit the shared link, revision, actor, optional evidence and scan fields.
	 *
	 * @param array<array-key,mixed> $command Raw command fields.
	 * @param array<int,string>      $keys Exact expected key set.
	 * @param bool                   $needs_evidence Whether evidence is part of the command.
	 * @param bool                   $needs_scan Whether scan_id is part of the command.
	 * @return array<string,mixed>|null
	 */
	private static function validate_link_command( array $command, array $keys, bool $needs_evidence, bool $needs_scan ): ?array {
		if ( ! self::exact_keys( $command, $keys ) || ! self::valid_uuid( $command['link_uuid'] ) || ! self::valid_positive_input( $command['expected_revision'] ) || ! self::valid_positive_input( $command['actor'] ) || ( $needs_scan && ! self::valid_positive_input( $command['scan_id'] ) ) ) {
			return null;
		}
		$validated = array(
			'link_uuid'         => $command['link_uuid'],
			'expected_revision' => (int) $command['expected_revision'],
			'actor'             => (int) $command['actor'],
		);
		if ( $needs_scan ) {
			$validated['scan_id'] = (int) $command['scan_id'];
		}
		if ( $needs_evidence ) {
			$evidence = self::validate_evidence( $command['evidence'] );
			if ( null === $evidence ) {
				return null;
			}
			$validated['evidence'] = $evidence;
		}
		return $validated;
	}

	/**
	 * Admit one evidence tuple and its nullable observations.
	 *
	 * @param mixed $value Raw evidence candidate.
	 * @return array<string,mixed>|null
	 */
	private static function validate_evidence( $value ): ?array {
		if ( ! is_array( $value ) || ! self::exact_keys( $value, array( 'observation_revision', 'size_bytes', 'etag_fingerprint', 'sample_fingerprint', 'full_hash' ) ) || ! self::valid_positive_input( $value['observation_revision'] ) || ! self::valid_nullable_input_count( $value['size_bytes'] ) || ! self::valid_nullable_fingerprint( $value['etag_fingerprint'] ) || ! self::valid_nullable_short_fingerprint( $value['sample_fingerprint'] ) || ! self::valid_nullable_short_fingerprint( $value['full_hash'] ) ) {
			return null;
		}
		return array(
			'observation_revision' => (int) $value['observation_revision'],
			'size_bytes'           => null === $value['size_bytes'] ? null : (int) $value['size_bytes'],
			'etag_fingerprint'     => $value['etag_fingerprint'],
			'sample_fingerprint'   => $value['sample_fingerprint'],
			'full_hash'            => $value['full_hash'],
		);
	}

	/**
	 * Settle a link's state from the content its object now shows.
	 *
	 * Matching content makes the link current and adopts the observation. A copied link also becomes current
	 * without adopting it, since the library holds the copy's bytes and a change at the source does not touch them,
	 * which is why hold() refuses copied links. Any other mismatch holds the link for review and keeps the
	 * accepted evidence. The event's evidence fingerprint records what was observed in every case.
	 *
	 * @param array<string,mixed> $current Locked normalized link row.
	 * @param array<string,mixed> $evidence Normalized evidence for the current observation.
	 * @param array<string,mixed> $next Next link row under construction.
	 * @return array<string,mixed>
	 */
	private static function confirm_content( array $current, array $evidence, array $next ): array {
		$matches            = self::same_content( $evidence, $current['accepted_evidence'] );
		$next['link_state'] = $matches || 'copied' === $current['link_mode'] ? 'current' : 'held';
		if ( $matches ) {
			// A full hash on record was matched, so nothing unmeasured is carried forward; the sample is kept only
			// when the full hashes matched, since identical content has an identical sample.
			$next['accepted_evidence'] = array(
				'observation_revision' => $evidence['observation_revision'],
				'size_bytes'           => $evidence['size_bytes'],
				'etag_fingerprint'     => $evidence['etag_fingerprint'],
				'sample_fingerprint'   => $evidence['sample_fingerprint'] ?? $current['accepted_evidence']['sample_fingerprint'],
				'full_hash'            => $evidence['full_hash'] ?? $current['accepted_evidence']['full_hash'],
			);
		}
		return $next;
	}

	/**
	 * Whether an observation shows the content that was accepted.
	 *
	 * Observation revisions and change tags move when a file is restored, copied back or touched, so content is
	 * compared through its size and a digest, at the strength the content was accepted with: when a full hash is on
	 * record, only a matching full hash confirms it, since a matching sample does not prove the bytes between the
	 * samples, and changed bytes under a published item must wait for review. With only a sample on record (a remote
	 * file above the download cap), the sample decides. A change tag alone never proves content (the store cannot
	 * tell an MD5-form S3 ETag from any other tag), so with no digest on record the answer is no.
	 *
	 * @param array<string,mixed> $observed Normalized evidence for the current observation.
	 * @param array<string,mixed> $accepted Normalized accepted evidence.
	 * @return bool
	 */
	public static function same_content( array $observed, array $accepted ): bool {
		if ( $observed['size_bytes'] !== $accepted['size_bytes'] ) {
			return false;
		}
		if ( ! self::by_samples( $accepted ) ) {
			return $observed['full_hash'] === $accepted['full_hash'];
		}
		if ( null !== $accepted['sample_fingerprint'] ) {
			return $observed['sample_fingerprint'] === $accepted['sample_fingerprint'];
		}
		return false;
	}

	/**
	 * Whether content is known by its samples only: nobody read the whole file, or it is a
	 * recording, whose samples stand in the place of a full hash (ADR-0238).
	 *
	 * @param array<string,mixed> $evidence Normalized evidence.
	 */
	public static function by_samples( array $evidence ): bool {
		return null === $evidence['full_hash'] || $evidence['full_hash'] === $evidence['sample_fingerprint'];
	}

	/**
	 * Measure a recording anew whose other content was accepted, from what analysis found in it.
	 *
	 * @param array<string,string> $tables Validated table names.
	 * @param array<string,mixed>  $link   Link as it is now.
	 * @return bool False when it could not be written. A file that is no recording is left alone.
	 */
	private function measure( array $tables, array $link ): bool {
		$found = $this->row(
			"SELECT a.metadata FROM {$tables['parts']} p INNER JOIN {$tables['analyses']} a ON a.source_object_id = %d WHERE p.version_id = %d LIMIT 1",
			array( $link['source_object_id'], $link['item_version_id'] )
		);
		if ( false === $found ) {
			return false;
		}
		$metadata = json_decode( (string) ( $found['metadata'] ?? '' ), true );
		if ( ! is_numeric( $metadata['duration'] ?? null ) ) {
			return true;
		}
		return $this->execute(
			"UPDATE {$tables['parts']} SET duration = %s, chapters = NULLIF(%s, '') WHERE version_id = %d",
			array( number_format( (float) $metadata['duration'], 3, '.', '' ), empty( $metadata['chapters'] ) ? '' : (string) json_encode( $metadata['chapters'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ), $link['item_version_id'] )
		);
	}

	/**
	 * Refuse evidence for an observation the linked object does not currently have.
	 *
	 * @param array<string,string> $tables Validated table names.
	 * @param int                  $object_id Linked source-object id.
	 * @param array<string,mixed>  $evidence Normalized evidence.
	 * @return array<string,string>|null Null when the evidence describes the object's current observation.
	 */
	private function fence_observation( array $tables, int $object_id, array $evidence ): ?array {
		$object = $this->read_object( $tables, $object_id, true );
		if ( 'accepted' !== $object['state'] ) {
			return array( 'state' => 'invalid', 'reason' => 'not_found' === $object['state'] ? 'object_not_found' : 'transient_failure' );
		}
		if ( $object['row']['observation_revision'] !== $evidence['observation_revision'] ) {
			return array( 'state' => 'conflict', 'reason' => 'observation_conflict' );
		}
		return null;
	}

	/**
	 * Wrap one link descriptor in the constructed success envelope.
	 *
	 * @param array<string,mixed> $link Normalized link descriptor.
	 * @param string              $state ok or replayed.
	 * @return array<string,mixed>
	 */
	private static function success( array $link, string $state = 'ok' ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => in_array( $state, array( 'ok', 'replayed' ), true ) ? $state : 'ok',
			'link'           => $link,
			'reason_code'    => 'accepted',
		);
	}

	/**
	 * Construct one bounded page envelope.
	 *
	 * @param array<int,array<string,mixed>> $entries Normalized page entries.
	 * @param int|null                       $next_after_id Cursor for a possible further page when the page is full, or null.
	 * @return array<string,mixed>
	 */
	private static function page_success( array $entries, ?int $next_after_id ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => 'ok',
			'link'           => null,
			'links'          => $entries,
			'next_after_id'  => $next_after_id,
			'reason_code'    => 'accepted',
		);
	}

	/**
	 * Construct a bounded failure envelope without a link payload.
	 *
	 * @param string $reason Reason.
	 * @param string $state State.
	 * @return array<string,mixed>
	 */
	private static function failure( string $reason, string $state = 'failed' ): array {
		return array(
			'schema_version' => self::SCHEMA_VERSION,
			'state'          => in_array( $state, array( 'failed', 'unavailable', 'conflict' ), true ) ? $state : 'failed',
			'link'           => null,
			'reason_code'    => in_array( $reason, array( 'invalid_request', 'not_ready', 'not_found', 'object_not_found', 'link_not_found', 'source_mismatch', 'observation_conflict', 'revision_conflict', 'state_conflict', 'same_object', 'item_not_found', 'item_published', 'conflict', 'transient_failure', 'rollback_unconfirmed', 'malformed_state' ), true ) ? $reason : 'transient_failure',
		);
	}

	/**
	 * Map one finite read status to its result envelope.
	 *
	 * @param string $state Read status from a private read helper.
	 * @return array<string,mixed>
	 */
	private static function read_failure( string $state ): array {
		if ( 'not_found' === $state ) {
			return self::failure( 'not_found', 'failed' );
		}
		if ( 'malformed' === $state ) {
			return self::failure( 'malformed_state', 'unavailable' );
		}
		return self::failure( 'transient_failure', 'unavailable' );
	}

	/**
	 * Compare key sets independently of their input order.
	 *
	 * @param array<array-key,mixed>  $value Raw value to validate.
	 * @param array<array-key,string> $expected Expected keys.
	 */
	private static function exact_keys( array $value, array $expected ): bool {
		$keys = array_keys( $value );
		sort( $keys, SORT_STRING );
		sort( $expected, SORT_STRING );
		return $keys === $expected;
	}

	/**
	 * Validate a positive native or short decimal-text identity.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_positive_input( $value ): bool {
		return null !== self::positive_int( $value ) && self::positive_int( $value ) <= self::MAX_COUNT;
	}

	/**
	 * Validate a nullable nonnegative native or short decimal-text count.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_nullable_input_count( $value ): bool {
		return null === $value || ( null !== self::count_int( $value ) && self::count_int( $value ) <= self::MAX_COUNT );
	}

	/**
	 * Convert a nonnegative native or short decimal-text count.
	 *
	 * @param mixed $value Raw database or command value.
	 */
	private static function count_int( $value ): ?int {
		if ( is_int( $value ) && 0 <= $value ) {
			return $value;
		}
		return is_string( $value ) && 1 === preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) && strlen( $value ) < 17 ? (int) $value : null;
	}

	/**
	 * Convert a positive native or short decimal-text identity.
	 *
	 * @param mixed $value Raw database or command value.
	 */
	private static function positive_int( $value ): ?int {
		if ( is_int( $value ) && $value > 0 ) {
			return $value;
		}
		return is_string( $value ) && 1 === preg_match( '/^[1-9][0-9]*$/D', $value ) && strlen( $value ) < 17 ? (int) $value : null;
	}

	/**
	 * Convert a nullable positive identity while preserving absence.
	 *
	 * @param mixed $value Raw database value.
	 * @return int|null|false Integer identity, null for absence, or false when invalid.
	 */
	private static function nullable_positive_int( $value ) {
		if ( null === $value ) {
			return null;
		}
		$parsed = self::positive_int( $value );
		return null === $parsed ? false : $parsed;
	}

	/**
	 * Validate the lowercase UUID spelling used by link records.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_uuid( $value ): bool {
		return is_string( $value ) && strtolower( $value ) === $value && 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/**
	 * Validate the 64-character lowercase hexadecimal fingerprint spelling.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{64}$/D', $value );
	}

	/**
	 * Validate the 32-character lowercase hexadecimal fingerprint spelling.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_short_fingerprint( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[a-f0-9]{32}$/D', $value );
	}

	/**
	 * Validate a nullable 64-character fingerprint.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_nullable_fingerprint( $value ): bool {
		return null === $value || self::valid_fingerprint( $value );
	}

	/**
	 * Validate a nullable 32-character fingerprint.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_nullable_short_fingerprint( $value ): bool {
		return null === $value || self::valid_short_fingerprint( $value );
	}

	/**
	 * Validate the finite link-mode vocabulary.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_link_mode( $value ): bool {
		return is_string( $value ) && in_array( $value, array( 'in_place', 'copied' ), true );
	}

	/**
	 * Validate the finite link-state vocabulary.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_link_state( $value ): bool {
		return is_string( $value ) && in_array( $value, array( 'current', 'missing', 'held' ), true );
	}

	/**
	 * Validate a bounded page request.
	 *
	 * @param array<array-key,mixed> $command Raw command with limit and after_id.
	 */
	private static function valid_page( array $command ): bool {
		$limit    = $command['limit'] ?? null;
		$after_id = $command['after_id'] ?? null;
		return is_int( $limit ) && 1 <= $limit && self::MAX_PAGE_SIZE >= $limit && ( 0 === $after_id || self::valid_positive_input( $after_id ) );
	}

	/**
	 * Validate the stored UTC timestamp spelling.
	 *
	 * @param mixed $value Raw value to validate.
	 */
	private static function valid_timestamp( $value ): bool {
		return is_string( $value ) && 1 === preg_match( '/^[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}$/D', $value );
	}

	/**
	 * Admit a raw factory result as a version-four UUID.
	 */
	private function new_uuid(): ?string {
		try {
			$uuid = call_user_func( $this->uuid_factory );
		} catch ( Throwable $exception ) {
			return null;
		}
		return self::valid_uuid( $uuid ) && '4' === $uuid[14] ? $uuid : null;
	}

	/**
	 * Admit a raw clock result as a UTC SQL timestamp.
	 */
	private function now(): ?string {
		try {
			$timestamp = call_user_func( $this->clock );
		} catch ( Throwable $exception ) {
			return null;
		}
		return self::valid_timestamp( $timestamp ) ? $timestamp : null;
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
			return false;
		}
		try {
			$this->clear_error();
			$started = $this->wpdb->query( 'START TRANSACTION' );
		} catch ( Throwable $exception ) {
			return false;
		}
		$this->connection     = Free_Library_Transaction_State::connection( $this->wpdb );
		$this->in_transaction = false !== $started && ! $this->has_error();
		return $this->in_transaction;
	}

	/**
	 * Request commit and retain the existing uncertainty handling.
	 *
	 * @phpstan-impure
	 */
	private function commit(): bool {
		try {
			$this->clear_error();
			$result = $this->wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' );
			// On another connection the transaction was gone before, and nothing was committed.
			$result = false !== $result && Free_Library_Transaction_State::connection( $this->wpdb ) === $this->connection;
		} catch ( Throwable $exception ) {
			$result = false;
		}
		if ( false === $result || $this->has_error() ) {
			$this->rollback();
			$this->in_transaction = false;
			return false;
		}
		$this->in_transaction = false;
		return true;
	}

	/**
	 * Request rollback while leaving explicit rereads authoritative.
	 *
	 * @phpstan-impure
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
	 * @param string                $sql Sql.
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
				return false;
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$result = $this->wpdb->query( $query );
		} catch ( Throwable $exception ) {
			return false;
		}
		return false !== $result && 1 === (int) $result && ! $this->has_error();
	}

	/**
	 * Run one prepared write that may affect any number of rows, none included.
	 *
	 * @param string                 $sql Sql.
	 * @param array<array-key,mixed> $args Raw bound SQL argument cells.
	 * @return bool
	 */
	private function execute( string $sql, array $args ): bool {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from fixed text and validated table names; all data values are bound.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false;
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$result = $this->wpdb->query( $query );
		} catch ( Throwable $exception ) {
			return false;
		}
		return false !== $result && ! $this->has_error();
	}

	/**
	 * Admit only an outer array row or the finite absence/failure sentinels.
	 *
	 * @param string                $sql Sql.
	 * @param array<array-key,mixed> $args Raw bound SQL argument cells.
	 * @return RawRecord|null|false
	 */
	private function row( string $sql, array $args ) {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from fixed text and validated table names; all data values are bound.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return false;
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$row = $this->wpdb->get_row( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return false;
		}
		return $this->has_error() ? false : ( null === $row || false === $row ? null : ( is_array( $row ) ? $row : false ) );
	}

	/**
	 * Admit only outer array rows or a finite failure sentinel.
	 *
	 * @param string                $sql Sql.
	 * @param array<array-key,mixed> $args Raw bound SQL argument cells.
	 * @return array<int,RawRecord>|null
	 */
	private function rows( string $sql, array $args ): ?array {
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL is assembled from fixed text and validated table names; all data values are bound.
			$query = $this->wpdb->prepare( $sql, $args );
			if ( ! is_string( $query ) || '' === $query ) {
				return null;
			}
			$this->clear_error();
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Query was prepared immediately above.
			$rows = $this->wpdb->get_results( $query, defined( 'ARRAY_A' ) ? ARRAY_A : 'ARRAY_A' );
		} catch ( Throwable $exception ) {
			return null;
		}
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
	 * Clear the optional database-port error cell.
	 */
	private function clear_error(): void {
		if ( property_exists( $this->wpdb, 'last_error' ) ) {
			$this->wpdb->last_error = '';
		}
	}

	/**
	 * Inspect the optional raw database-port error cell.
	 */
	private function has_error(): bool {
		return property_exists( $this->wpdb, 'last_error' ) && '' !== (string) $this->wpdb->last_error;
	}
}

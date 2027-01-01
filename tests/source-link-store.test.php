<?php
/**
 * Stateful ADR-0175 contract coverage for the detached source link store.
 *
 * This is intentionally a small in-process wpdb replacement. It recognises
 * the production store's prepared SQL, snapshots all owned rows at START
 * TRANSACTION, and therefore exercises the store's revision CAS, append-only
 * event and rollback contracts without requiring a live WordPress
 * installation.
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

function source_link_store_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function source_link_store_same( $expected, $actual, string $message ): void {
	source_link_store_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

function get_option( $name, $default = false ) {
	return $GLOBALS['source_link_store_options'][ $name ] ?? $default;
}

/** A deterministic stateful wpdb double for the current link-store SQL. */
final class Source_Link_Store_Fake_WPDB {
	public $prefix = 'wp_';
	public $last_error = '';
	public $objects = array();
	public $links = array();
	public $events = array();
	public $write_count = 0;
	public $transaction_start_count = 0;
	public $in_transaction = false;
	public $fail_next_write = null;
	public $fail_commit = false;
	public $replace_event_on_commit = null;
	public $fail_rollback = '';
	public $rollback_count = 0;
	public $tables_missing = false;
	/** What analysis found in a linked recording, as JSON, and the arguments of each measuring. */
	public $recording = null;
	public $measured  = array();
	public $fail_delete = false;

	private $snapshot = null;
	private $prepared = array();
	private $prepared_sequence = 0;
	private $next_link_id = 1;
	private $next_event_id = 1;
	private $guard_savepoint = false;
	private $last_diagnostic = null;

	public function suppress_errors( $suppress = true ) {
		return true;
	}

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$token = '__link_prepared_' . ++$this->prepared_sequence;
		$this->prepared[ $token ] = array( 'query' => $query, 'args' => $args );
		return $token;
	}

	public function query( $query ) {
		if ( 0 === strpos( $query, 'SAVEPOINT free_library_command_guard_' ) ) {
			$this->guard_savepoint = $this->in_transaction;
			return 0;
		}
		if ( 0 === strpos( $query, 'RELEASE SAVEPOINT free_library_command_guard_' ) ) {
			if ( $this->guard_savepoint ) {
				$this->guard_savepoint = false;
				return 0;
			}
			$this->last_error      = 'SAVEPOINT does not exist';
			$this->last_diagnostic = array( 'Level' => 'Error', 'Code' => 1305, 'Message' => 'SAVEPOINT does not exist' );
			return false;
		}
		if ( 'START TRANSACTION' === $query ) {
			if ( $this->in_transaction ) {
				$this->last_error = 'transaction already active';
				return false;
			}
			$this->snapshot = array( $this->links, $this->events, $this->next_link_id, $this->next_event_id );
			$this->in_transaction = true;
			++$this->transaction_start_count;
			return 0;
		}
		if ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) {
			++$this->rollback_count;
			if ( 'throw' === $this->fail_rollback ) {
				$this->fail_rollback = '';
				throw new RuntimeException( 'rollback transport failure' );
			}
			if ( 'error' === $this->fail_rollback ) {
				$this->fail_rollback = '';
				$this->last_error = 'rollback failed';
				return false;
			}
			if ( 'false' === $this->fail_rollback ) {
				$this->fail_rollback = '';
				return false;
			}
			if ( $this->in_transaction && is_array( $this->snapshot ) ) {
				list( $this->links, $this->events, $this->next_link_id, $this->next_event_id ) = $this->snapshot;
			}
			$this->snapshot = null;
			$this->in_transaction = false;
			return 0;
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
			if ( 'open' === $this->fail_commit ) {
				$this->fail_commit = '';
				$this->last_error = 'commit failed';
				return false;
			}
			if ( $this->fail_commit ) {
				$this->fail_commit = false;
				$this->snapshot = null;
				$this->in_transaction = false;
				$this->last_error = 'ambiguous commit';
				return false;
			}
			$this->snapshot = null;
			$this->in_transaction = false;
			if ( is_array( $this->replace_event_on_commit ) && array() !== $this->events ) {
				// Another command's event at the same revision, beside an identical link row.
				$last                          = max( array_keys( $this->events ) );
				$this->events[ $last ]         = array_merge( $this->events[ $last ], $this->replace_event_on_commit );
				$this->replace_event_on_commit = null;
			}
			return 0;
		}

		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) {
			$this->last_error = 'unprepared write';
			return false;
		}
		$sql   = $prepared['query'];
		$args  = $prepared['args'];
		$which = $this->write_kind( $sql );
		if ( null !== $this->fail_next_write && $this->fail_next_write === $which ) {
			$this->fail_next_write = null;
			return 0;
		}
		if ( 0 === strpos( $sql, 'DELETE FROM wp_free_library_source_link' ) ) {
			if ( $this->fail_delete && 0 === strpos( $sql, 'DELETE FROM wp_free_library_source_links' ) ) {
				$this->last_error = 'delete failed';
				return false;
			}
			$links = array_filter( $this->links, static function ( array $row ) use ( $args ): bool { return in_array( $row['item_version_id'], $args, true ); } );
			if ( false !== strpos( $sql, 'source_link_events' ) ) {
				$this->events = array_filter( $this->events, static function ( array $row ) use ( $links ): bool { return ! isset( $links[ $row['link_id'] ] ); } );
			} else {
				$this->links = array_diff_key( $this->links, $links );
			}
			++$this->write_count;
			return count( $links );
		}
		if ( 'link_insert' === $which ) {
			foreach ( $this->links as $row ) {
				if ( $row['item_version_id'] === (int) $args[2] || $row['link_uuid'] === $args[0] ) {
					return 0;
				}
			}
			$id = $this->next_link_id++;
			$this->links[ $id ] = array(
				'id'                          => $id,
				'link_uuid'                   => $args[0],
				'item_id'                     => (int) $args[1],
				'item_version_id'             => (int) $args[2],
				'source_id'                   => (int) $args[3],
				'source_object_id'            => (int) $args[4],
				'link_mode'                   => $args[5],
				'link_state'                  => 'current',
				'accepted_observation_revision' => (int) $args[6],
				'accepted_size_bytes'         => '' === $args[7] ? null : (int) $args[7],
				'accepted_etag_fingerprint'   => '' === $args[8] ? null : $args[8],
				'accepted_sample_fingerprint' => '' === $args[9] ? null : $args[9],
				'accepted_full_hash'          => '' === $args[10] ? null : $args[10],
				'revision'                    => 1,
				'created_by'                  => (int) $args[11],
				'updated_by'                  => (int) $args[12],
				'created_at'                  => $args[13],
				'updated_at'                  => $args[14],
			);
			++$this->write_count;
			return 1;
		}
		if ( 'link_update' === $which ) {
			$id  = (int) $args[11];
			$row = $this->links[ $id ] ?? null;
			if ( ! is_array( $row ) || (int) $row['revision'] !== (int) $args[12] ) {
				return 0;
			}
			$row['source_object_id']            = (int) $args[0];
			$row['link_mode']                  = $args[1];
			$row['link_state']                 = $args[2];
			$row['accepted_observation_revision'] = (int) $args[3];
			$row['accepted_size_bytes']        = '' === $args[4] ? null : (int) $args[4];
			$row['accepted_etag_fingerprint']   = '' === $args[5] ? null : $args[5];
			$row['accepted_sample_fingerprint'] = '' === $args[6] ? null : $args[6];
			$row['accepted_full_hash']         = '' === $args[7] ? null : $args[7];
			$row['revision']                   = (int) $args[8];
			$row['updated_by']                 = (int) $args[9];
			$row['updated_at']                 = $args[10];
			$this->links[ $id ] = $row;
			++$this->write_count;
			return 1;
		}
		if ( 'event_insert' === $which ) {
			$link_id = (int) $args[0];
			foreach ( $this->events as $row ) {
				if ( $row['link_id'] === $link_id && $row['link_revision'] === (int) $args[1] ) {
					return 0;
				}
			}
			$id = $this->next_event_id++;
			$this->events[ $id ] = array(
				'id'                   => $id,
				'link_id'              => $link_id,
				'link_revision'        => (int) $args[1],
				'event_kind'           => $args[2],
				'from_object_id'       => 0 === (int) $args[3] ? null : (int) $args[3],
				'to_object_id'         => 0 === (int) $args[4] ? null : (int) $args[4],
				'evidence_fingerprint' => $args[5],
				'reason_code'          => '' === $args[6] ? null : $args[6],
				'scan_id'              => 0 === (int) $args[7] ? null : (int) $args[7],
				'actor_id'             => 0 === (int) $args[8] ? null : (int) $args[8],
				'created_at'           => $args[9],
			);
			++$this->write_count;
			return 1;
		}
		if ( false !== strpos( $sql, 'UPDATE wp_free_library_recording_parts SET' ) ) {
			$this->measured[] = $args;
			return 1;
		}
		$this->last_error = 'unexpected write: ' . $sql;
		return false;
	}

	public function get_row( $query, $format = 'ARRAY_A' ) {
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			$diagnostic           = $this->last_diagnostic;
			$this->last_diagnostic = null;
			$this->last_error      = '';
			return $diagnostic;
		}
		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) {
			$this->last_error = 'unexpected row query';
			return null;
		}
		$sql  = $prepared['query'];
		$args = $prepared['args'];
		if ( false !== strpos( $sql, 'FROM wp_free_library_recording_parts p' ) ) {
			return null === $this->recording ? null : array( 'metadata' => $this->recording );
		}
		if ( false !== strpos( $sql, 'SELECT o.locator_ref, s.source_uuid' ) ) {
			return (int) $args[1] === ( $this->objects[ (int) $args[0] ]['source_id'] ?? null ) ? array( 'locator_ref' => 'books/a.pdf', 'source_uuid' => '00000000-0000-4000-8000-000000000009' ) : null;
		}
		if ( false !== strpos( $sql, 'FROM wp_free_library_source_objects WHERE id = %d' ) ) {
			$object = $this->objects[ (int) $args[0] ] ?? null;
			return is_array( $object ) ? $object : null;
		}
		if ( false !== strpos( $sql, 'FROM wp_free_library_source_links WHERE link_uuid = %s' ) ) {
			foreach ( $this->links as $row ) {
				if ( $row['link_uuid'] === $args[0] ) {
					return $row;
				}
			}
			return null;
		}
		if ( false !== strpos( $sql, 'FROM wp_free_library_source_links WHERE item_version_id = %d' ) ) {
			foreach ( $this->links as $row ) {
				if ( $row['item_version_id'] === (int) $args[0] ) {
					return $row;
				}
			}
			return null;
		}
		$this->last_error = 'unrecognised SELECT: ' . $sql;
		return null;
	}

	public function get_results( $query, $format = 'ARRAY_A' ) {
		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) {
			$this->last_error = 'unexpected results query';
			return array();
		}
		$sql  = $prepared['query'];
		$args = $prepared['args'];
		$rows = array();
		if ( 'SHOW TABLES LIKE %s' === $sql ) {
			$missing = is_array( $this->tables_missing ) ? in_array( stripslashes( $args[0] ), $this->tables_missing, true ) : $this->tables_missing;
			return $missing ? array() : array( array( 'table' => $args[0] ) );
		}
		if ( false !== strpos( $sql, 'FROM wp_free_library_source_links WHERE' ) ) {
			$column = false !== strpos( $sql, 'WHERE source_object_id = %d' ) ? 'source_object_id' : 'source_id';
			$state  = false !== strpos( $sql, 'AND link_state = %s' ) ? $args[1] : null;
			$after  = (int) $args[ count( $args ) - 2 ];
			$limit  = (int) $args[ count( $args ) - 1 ];
			foreach ( $this->links as $row ) {
				if ( (int) $row[ $column ] !== (int) $args[0] || $row['id'] <= $after ) {
					continue;
				}
				if ( null !== $state && $row['link_state'] !== $state ) {
					continue;
				}
				$rows[] = $row;
			}
			usort( $rows, static function ( array $left, array $right ): int { return $left['id'] <=> $right['id']; } );
			return array_slice( $rows, 0, $limit );
		}
		if ( false !== strpos( $sql, 'FROM wp_free_library_source_link_events WHERE link_id = %d AND link_revision = %d' ) ) {
			foreach ( $this->events as $row ) {
				if ( $row['link_id'] === (int) $args[0] && $row['link_revision'] === (int) $args[1] ) {
					unset( $row['link_id'] );
					$rows[] = $row;
				}
			}
			return $rows;
		}
		if ( false !== strpos( $sql, 'FROM wp_free_library_source_link_events WHERE link_id = %d' ) ) {
			foreach ( $this->events as $row ) {
				if ( $row['link_id'] === (int) $args[0] && $row['id'] > (int) $args[1] ) {
					unset( $row['link_id'] );
					$rows[] = $row;
				}
			}
			usort( $rows, static function ( array $left, array $right ): int { return $left['id'] <=> $right['id']; } );
			return array_slice( $rows, 0, (int) $args[2] );
		}
		$this->last_error = 'unrecognised results query: ' . $sql;
		return array();
	}

	public function seed_object( int $id, int $source_id, int $observation_revision ): void {
		$this->objects[ $id ] = array( 'id' => $id, 'source_id' => $source_id, 'observation_revision' => $observation_revision );
	}

	private function write_kind( string $sql ): ?string {
		if ( 0 === strpos( $sql, 'INSERT INTO ' ) && false !== strpos( $sql, 'source_links' ) ) {
			return 'link_insert';
		}
		if ( 0 === strpos( $sql, 'INSERT INTO ' ) && false !== strpos( $sql, 'source_link_events' ) ) {
			return 'event_insert';
		}
		if ( 0 === strpos( $sql, 'UPDATE ' ) && false !== strpos( $sql, 'source_links' ) ) {
			return 'link_update';
		}
		return null;
	}
}

require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-link-store.php';

$schema_ready = static function (): array { return array( 'verified' => true, 'phase' => 'verify', 'schema_version' => 14, 'target_schema_version' => 14, 'status' => 'verified', 'phase_state' => 'verified', 'schema_state' => 'ready', 'marker_state' => 'valid', 'marker_status' => 'ready', 'marker_schema_version' => 14, 'writes' => array( 'tables' => array(), 'options' => array() ), 'errors' => array() ); };
$timestamp     = '2026-12-20 12:00:00';
$uuid_counter  = 0;
$make_store    = static function ( Source_Link_Store_Fake_WPDB $db, $schema = null ) use ( &$uuid_counter, $schema_ready, $timestamp ): Free_Library_Source_Link_Store {
	return new Free_Library_Source_Link_Store(
		$db,
		'wp_',
		null === $schema ? $schema_ready : $schema,
		static function () use ( &$uuid_counter ) {
			++$uuid_counter;
			return sprintf( '33333333-3333-4333-8333-%012x', $uuid_counter );
		},
		static function () use ( $timestamp ) {
			return $timestamp;
		}
	);
};
$evidence = static function ( int $observation = 3, ?int $size = 42, ?string $etag = null, ?string $sample = null, ?string $full = null ): array {
	return array( 'observation_revision' => $observation, 'size_bytes' => $size, 'etag_fingerprint' => $etag, 'sample_fingerprint' => $sample, 'full_hash' => $full );
};
$fingerprint = static function ( array $fields ): string {
	$encoded = Free_Library_Source_Canonical_JSON::encode( $fields );
	return 'accepted' === ( $encoded['state'] ?? null ) ? $encoded['fingerprint'] : '';
};

$source_file = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-link-store.php' );
source_link_store_assert( class_exists( 'Free_Library_Source_Link_Store' ), 'link store declaration is available' );
source_link_store_assert( is_string( $source_file ) && false !== strpos( $source_file, 'function create' ) && false !== strpos( $source_file, 'function repoint' ) && false !== strpos( $source_file, 'function mark_missing' ) && false !== strpos( $source_file, 'function clear_missing' ) && false !== strpos( $source_file, 'function hold' ) && false !== strpos( $source_file, 'function accept_change' ) && false !== strpos( $source_file, 'function read_by_version' ) && false !== strpos( $source_file, 'function list_by_object' ) && false !== strpos( $source_file, 'function list_by_source_state' ) && false !== strpos( $source_file, 'function history' ), 'ADR-0175 exposes the bounded link-store operations.' );
source_link_store_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|fopen|scandir|glob)\b/i', $source_file ), 'link store remains transport-free and does not enumerate or access providers/filesystems.' );
source_link_store_assert( false !== strpos( $source_file, 'START TRANSACTION' ) && false !== strpos( $source_file, 'ROLLBACK AND NO CHAIN NO RELEASE' ) && false !== strpos( $source_file, 'COMMIT AND NO CHAIN NO RELEASE' ) && false !== strpos( $source_file, 'FOR UPDATE' ), 'link mutations retain explicit transaction, rollback, commit and row-lock proof anchors.' );
source_link_store_assert( false !== strpos( $source_file, "'source_links'" ) && false !== strpos( $source_file, "'source_link_events'" ) && false !== strpos( $source_file, "'source_objects'" ), 'link store owns only link, event and object-evidence relations.' );

$db = new Source_Link_Store_Fake_WPDB();
$db->seed_object( 100, 5, 3 );
$db->seed_object( 101, 5, 4 );
$db->seed_object( 200, 6, 1 );
$store = $make_store( $db );

$invalid = $store->create( array( 'schema_version' => 1 ) );
source_link_store_same( 'invalid_request', $invalid['reason_code'], 'invalid create is rejected' );
source_link_store_same( 0, $db->write_count, 'invalid create writes nothing' );
$not_ready = $make_store( $db, static function (): array { return array( 'verified' => false ); } );
$not_ready_result = $not_ready->create( array( 'item_id' => 1, 'item_version_id' => 1, 'source_id' => 5, 'source_object_id' => 100, 'link_mode' => 'in_place', 'evidence' => $evidence(), 'actor' => 7 ) );
source_link_store_same( 'not_ready', $not_ready_result['reason_code'], 'schema-not-ready create is rejected' );
source_link_store_same( 0, $db->write_count, 'schema-not-ready create writes nothing' );
$extra_key = $store->create( array( 'item_id' => 1, 'item_version_id' => 1, 'source_id' => 5, 'source_object_id' => 100, 'link_mode' => 'in_place', 'evidence' => $evidence(), 'actor' => 7, 'unknown' => true ) );
source_link_store_same( 'invalid_request', $extra_key['reason_code'], 'unknown command keys are refused' );
$bad_evidence = $evidence();
$bad_evidence['etag_fingerprint'] = 'not-a-fingerprint';
$bad_evidence_result = $store->create( array( 'item_id' => 1, 'item_version_id' => 1, 'source_id' => 5, 'source_object_id' => 100, 'link_mode' => 'in_place', 'evidence' => $bad_evidence, 'actor' => 7 ) );
source_link_store_same( 'invalid_request', $bad_evidence_result['reason_code'], 'malformed evidence is refused before any database work' );
source_link_store_same( 0, $db->write_count, 'refused create commands write nothing' );
$missing_object = $store->create( array( 'item_id' => 1, 'item_version_id' => 1, 'source_id' => 5, 'source_object_id' => 999, 'link_mode' => 'in_place', 'evidence' => $evidence(), 'actor' => 7 ) );
source_link_store_same( 'object_not_found', $missing_object['reason_code'], 'create refuses an absent source object' );
$wrong_source = $store->create( array( 'item_id' => 1, 'item_version_id' => 1, 'source_id' => 6, 'source_object_id' => 100, 'link_mode' => 'in_place', 'evidence' => $evidence(), 'actor' => 7 ) );
source_link_store_same( 'source_mismatch', $wrong_source['reason_code'], 'create refuses an object of another source' );
$wrong_observation = $store->create( array( 'item_id' => 1, 'item_version_id' => 1, 'source_id' => 5, 'source_object_id' => 100, 'link_mode' => 'in_place', 'evidence' => $evidence( 4 ), 'actor' => 7 ) );
source_link_store_same( 'observation_conflict', $wrong_observation['reason_code'], 'create refuses a stale observation revision' );

$create_command = array( 'item_id' => 10, 'item_version_id' => 20, 'source_id' => 5, 'source_object_id' => 100, 'link_mode' => 'in_place', 'evidence' => $evidence( 3, 84, str_repeat( 'a', 64 ), str_repeat( 'c', 32 ) ), 'actor' => 7 );
$created = $store->create( $create_command );
source_link_store_same( 'ok', $created['state'], 'valid create is accepted' );
	source_link_store_assert( 1 === preg_match( '/^33333333-3333-4333-8333-[0-9a-f]{12}\\z/', $created["link"]["link_uuid"] ), "create binds an admitted version-four UUID" );
source_link_store_same( 1, $created['link']['revision'], 'new link starts at revision one' );
source_link_store_same( 'current', $created['link']['link_state'], 'new link is current' );
source_link_store_same( $create_command['evidence'], $created['link']['accepted_evidence'], 'create stores the accepted evidence exactly' );
source_link_store_same( 1, count( $db->events ), 'create appends one event' );
$first_event = $db->events[1];
source_link_store_same( 'created', $first_event['event_kind'], 'create event kind is created' );
source_link_store_same( 1, $first_event['link_revision'], 'create event records revision one' );
source_link_store_same( null, $first_event['from_object_id'], 'create event has no previous object' );
source_link_store_same( 100, $first_event['to_object_id'], 'create event names the linked object' );
source_link_store_same( $fingerprint( array( 'event_kind' => 'created', 'link_uuid' => $created['link']['link_uuid'], 'link_revision' => 1, 'from_object_id' => null, 'to_object_id' => 100, 'evidence' => $create_command['evidence'] ) ), $first_event['evidence_fingerprint'], 'create event fingerprint is the canonical evidence fingerprint' );
// Inside a caller's transaction create() joins it: it neither starts nor ends one.
$db->query( 'START TRANSACTION' );
$starts  = $db->transaction_start_count;
$joined  = $store->create( array( 'item_id' => 11, 'item_version_id' => 21, 'source_id' => 5, 'source_object_id' => 100, 'link_mode' => 'in_place', 'evidence' => $evidence( 3 ), 'actor' => 7 ) );
$refused = $store->create( array( 'item_id' => 11, 'item_version_id' => 22, 'source_id' => 6, 'source_object_id' => 100, 'link_mode' => 'in_place', 'evidence' => $evidence( 3 ), 'actor' => 7 ) );
source_link_store_same( array( 'ok', 'source_mismatch', $starts, true ), array( $joined['state'], $refused['reason_code'], $db->transaction_start_count, $db->in_transaction ), 'a joined create and a joined refusal leave the transaction to the caller' );
$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
source_link_store_same( 1, count( $db->events ), 'the caller undoes what create() wrote' );

$writes_after_create = $db->write_count;
$replayed = $store->create( $create_command );
source_link_store_same( 'replayed', $replayed['state'], 'identical create is replayed' );
source_link_store_same( $created['link'], $replayed['link'], 'create replay returns the exact existing link' );
source_link_store_same( $writes_after_create, $db->write_count, 'create replay writes nothing' );
$conflicting = $create_command;
$conflicting['source_object_id'] = 101;
$conflicting['evidence']         = $evidence( 4 );
$conflict = $store->create( $conflicting );
source_link_store_same( 'conflict', $conflict['reason_code'], 'a different link for the same item version is a conflict' );
source_link_store_same( $writes_after_create, $db->write_count, 'conflicting create writes nothing' );

$link_uuid = $created['link']['link_uuid'];
$repoint   = static function ( string $uuid, int $revision, int $object, array $evidence_value, string $reason = 'local_identity' ): array {
	return array( 'link_uuid' => $uuid, 'expected_revision' => $revision, 'to_source_object_id' => $object, 'evidence' => $evidence_value, 'scan_id' => 30, 'actor' => 7, 'reason_code' => $reason );
};
$stale = $store->repoint( $repoint( $link_uuid, 2, 101, $evidence( 4 ) ) );
source_link_store_same( 'revision_conflict', $stale['reason_code'], 'a stale expected revision is a CAS conflict' );
source_link_store_same( 'conflict', $stale['state'], 'a stale expected revision reports the conflict state' );
$writes_before_transitions = $db->write_count;
$same_object = $store->repoint( $repoint( $link_uuid, 1, 100, $evidence( 3 ) ) );
source_link_store_same( 'same_object', $same_object['reason_code'], 'repoint refuses the current object' );
$cross_source = $store->repoint( $repoint( $link_uuid, 1, 200, $evidence( 1 ) ) );
source_link_store_same( 'source_mismatch', $cross_source['reason_code'], 'repoint never applies a cross-source move' );
source_link_store_same( 'conflict', $cross_source['state'], 'a cross-source repoint is a conflict' );
source_link_store_same( $writes_before_transitions, $db->write_count, 'refused repoints write nothing' );
$repointed = $store->repoint( $repoint( $link_uuid, 1, 101, $evidence( 4, 84, str_repeat( 'd', 64 ), str_repeat( 'c', 32 ) ) ) );
source_link_store_same( 'ok', $repointed['state'], 'same-source repoint is accepted' );
source_link_store_same( 2, $repointed['link']['revision'], 'repoint advances the link revision once' );
source_link_store_same( 101, $repointed['link']['source_object_id'], 'repoint follows the target object' );
source_link_store_same( 'current', $repointed['link']['link_state'], 'a move whose destination shows the accepted content keeps the link current' );
$repoint_event = $db->events[2];
source_link_store_same( 'repointed', $repoint_event['event_kind'], 'repoint appends the repointed event' );
source_link_store_same( 2, $repoint_event['link_revision'], 'repoint event records the new revision' );
source_link_store_same( 100, $repoint_event['from_object_id'], 'repoint event records the previous object' );
source_link_store_same( 101, $repoint_event['to_object_id'], 'repoint event records the target object' );
source_link_store_same( 'local_identity', $repoint_event['reason_code'], 'repoint event records the command reason' );

// A move decides where the file is, not whether its bytes are approved: a provider file id survives an edit, so a
// destination with other content holds the link and keeps the accepted evidence. A copied link follows its source
// without review, since the library holds its bytes.
$move_db = new Source_Link_Store_Fake_WPDB();
$move_db->seed_object( 100, 5, 3 );
$move_db->seed_object( 101, 5, 7 );
$move_store = $make_store( $move_db );
$moved_link = $move_store->create( array( 'item_id' => 10, 'item_version_id' => 50, 'source_id' => 5, 'source_object_id' => 100, 'link_mode' => 'in_place', 'evidence' => $evidence( 3, 42, null, str_repeat( '1', 32 ), str_repeat( '2', 32 ) ), 'actor' => 7 ) );
$moved_edit = $move_store->repoint( $repoint( $moved_link['link']['link_uuid'], 1, 101, $evidence( 7, 42, null, str_repeat( '1', 32 ), str_repeat( '9', 32 ) ), 'same_provider_file_id' ) );
source_link_store_same( 'held', $moved_edit['link']['link_state'] ?? null, 'a move onto other content holds the link for review' );
source_link_store_same( 101, $moved_edit['link']['source_object_id'] ?? null, 'the held link still follows the moved file' );
source_link_store_same( str_repeat( '2', 32 ), $moved_edit['link']['accepted_evidence']['full_hash'] ?? null, 'a held move keeps the accepted evidence' );
$move_db->seed_object( 102, 5, 2 );
$moved_copy = $move_store->create( array( 'item_id' => 10, 'item_version_id' => 51, 'source_id' => 5, 'source_object_id' => 100, 'link_mode' => 'copied', 'evidence' => $evidence( 3, 42, null, str_repeat( '1', 32 ), str_repeat( '2', 32 ) ), 'actor' => 7 ) );
$moved_copy_result = $move_store->repoint( $repoint( $moved_copy['link']['link_uuid'], 1, 102, $evidence( 2, 50, null, str_repeat( '5', 32 ), null ), 'same_provider_file_id' ) );
source_link_store_same( 'current', $moved_copy_result['link']['link_state'] ?? null, 'a copied link follows its moved source without review' );
source_link_store_same( 42, $moved_copy_result['link']['accepted_evidence']['size_bytes'] ?? null, 'a copied link keeps the evidence of the copy it holds' );

// Another command with the same expected revision can leave an identical link row; success needs this command's
// own event at the new revision.
$race_db = new Source_Link_Store_Fake_WPDB();
$race_db->seed_object( 100, 5, 3 );
$race_store = $make_store( $race_db );
$race_link  = $race_store->create( array( 'item_id' => 10, 'item_version_id' => 52, 'source_id' => 5, 'source_object_id' => 100, 'link_mode' => 'in_place', 'evidence' => $evidence( 3, 42, null, str_repeat( '1', 32 ) ), 'actor' => 7 ) );
$race_db->replace_event_on_commit = array( 'scan_id' => 999 );
$race_result = $race_store->mark_missing( array( 'link_uuid' => $race_link['link']['link_uuid'], 'expected_revision' => 1, 'scan_id' => 41, 'actor' => 7 ) );
source_link_store_same( 'transient_failure', $race_result['reason_code'] ?? null, 'success is not reported when the event at the new revision belongs to another command' );

$missing = $store->mark_missing( array( 'link_uuid' => $link_uuid, 'expected_revision' => 2, 'scan_id' => 30, 'actor' => 7 ) );
source_link_store_same( 'ok', $missing['state'], 'mark_missing is accepted from current' );
source_link_store_same( 'missing', $missing['link']['link_state'], 'mark_missing sets the missing state' );
source_link_store_same( 3, $missing['link']['revision'], 'mark_missing advances the revision' );
source_link_store_same( 'marked_missing', $db->events[3]['event_kind'], 'mark_missing appends its event' );
$missing_again = $store->mark_missing( array( 'link_uuid' => $link_uuid, 'expected_revision' => 3, 'scan_id' => 30, 'actor' => 7 ) );
source_link_store_same( 'state_conflict', $missing_again['reason_code'], 'mark_missing refuses an already missing link' );
$cleared = $store->clear_missing( array( 'link_uuid' => $link_uuid, 'expected_revision' => 3, 'evidence' => $evidence( 4, 84, str_repeat( 'd', 64 ), str_repeat( 'c', 32 ) ), 'scan_id' => 30, 'actor' => 7 ) );
source_link_store_same( 'ok', $cleared['state'], 'clear_missing is accepted from missing' );
source_link_store_same( 'current', $cleared['link']['link_state'], 'matching evidence clears the missing mark' );
source_link_store_same( 'cleared_missing', $db->events[4]['event_kind'], 'matching evidence appends the cleared_missing event' );
$clear_current = $store->clear_missing( array( 'link_uuid' => $link_uuid, 'expected_revision' => 4, 'evidence' => $evidence( 4, 84, str_repeat( 'd', 64 ), str_repeat( 'c', 32 ) ), 'scan_id' => 30, 'actor' => 7 ) );
source_link_store_same( 'state_conflict', $clear_current['reason_code'], 'clear_missing refuses a current link' );

$held = $store->hold( array( 'link_uuid' => $link_uuid, 'expected_revision' => 4, 'evidence' => $evidence( 4, 90, str_repeat( 'e', 64 ) ), 'scan_id' => 30, 'actor' => 7 ) );
source_link_store_same( 'ok', $held['state'], 'hold is accepted for a changed in-place link' );
source_link_store_same( 'held', $held['link']['link_state'], 'hold sets the held state' );
source_link_store_same( $evidence( 4, 84, str_repeat( 'd', 64 ), str_repeat( 'c', 32 ) ), $held['link']['accepted_evidence'], 'hold keeps the accepted evidence' );
source_link_store_same( 'held', $db->events[5]['event_kind'], 'hold appends the held event' );
$db->seed_object( 101, 5, 5 );
$accepted = $store->accept_change( array( 'link_uuid' => $link_uuid, 'expected_revision' => 5, 'evidence' => $evidence( 5, 95, str_repeat( 'f', 64 ) ), 'actor' => 7 ) );
source_link_store_same( 'ok', $accepted['state'], 'accept_change is accepted from held' );
source_link_store_same( 'current', $accepted['link']['link_state'], 'accept_change returns the link to current' );
source_link_store_same( $evidence( 5, 95, str_repeat( 'f', 64 ) ), $accepted['link']['accepted_evidence'], 'accept_change replaces the accepted evidence' );
source_link_store_same( 'accepted_change', $db->events[6]['event_kind'], 'accept_change appends its event' );
$missing_again = $store->mark_missing( array( 'link_uuid' => $link_uuid, 'expected_revision' => 6, 'scan_id' => 30, 'actor' => 7 ) );
$held_by_mismatch = $store->clear_missing( array( 'link_uuid' => $link_uuid, 'expected_revision' => 7, 'evidence' => $evidence( 5, 96, str_repeat( 'f', 64 ) ), 'scan_id' => 30, 'actor' => 7 ) );
source_link_store_same( 'held', $held_by_mismatch['link']['link_state'], 'mismatching evidence holds the link instead of clearing it' );
source_link_store_same( 'held', $db->events[8]['event_kind'], 'mismatching evidence appends the held event' );
$hold_missing = $store->hold( array( 'link_uuid' => $link_uuid, 'expected_revision' => 8, 'evidence' => $evidence( 5 ), 'scan_id' => 30, 'actor' => 7 ) );
source_link_store_same( 'state_conflict', $hold_missing['reason_code'], 'hold refuses a held link' );
$stale_accept = $store->accept_change( array( 'link_uuid' => $link_uuid, 'expected_revision' => 8, 'evidence' => $evidence( 6, 100 ), 'actor' => 7 ) );
source_link_store_same( 'observation_conflict', $stale_accept['reason_code'], 'accept_change refuses evidence for an observation the object does not have' );
$db->seed_object( 101, 5, 6 );
$accepted_late = $store->accept_change( array( 'link_uuid' => $link_uuid, 'expected_revision' => 8, 'evidence' => $evidence( 6, 100 ), 'actor' => 7 ) );
source_link_store_same( 'ok', $accepted_late['state'], 'accept_change is accepted from held after a mismatch' );
source_link_store_same( array(), $db->measured, 'a file that is no recording is not measured' );

// A file restored from a backup keeps its content but gets a new inode, so its change tag and observation revision
// move. Its content is confirmed at the strength it was accepted with: a full hash on record needs a matching full
// hash, and a matching sample alone holds the link for review.
$restore_db = new Source_Link_Store_Fake_WPDB();
$restore_db->seed_object( 100, 5, 3 );
$restore_store   = $make_store( $restore_db );
$restore_created = $restore_store->create( array( 'item_id' => 10, 'item_version_id' => 30, 'source_id' => 5, 'source_object_id' => 100, 'link_mode' => 'in_place', 'evidence' => $evidence( 3, 42, str_repeat( 'a', 64 ), str_repeat( '1', 32 ), str_repeat( '2', 32 ) ), 'actor' => 7 ) );
$restore_uuid    = $restore_created['link']['link_uuid'];
$restore_store->mark_missing( array( 'link_uuid' => $restore_uuid, 'expected_revision' => 1, 'scan_id' => 31, 'actor' => 7 ) );
$stale_restore = $restore_store->clear_missing( array( 'link_uuid' => $restore_uuid, 'expected_revision' => 2, 'evidence' => $evidence( 4, 42, str_repeat( 'b', 64 ), null, str_repeat( '2', 32 ) ), 'scan_id' => 32, 'actor' => 7 ) );
source_link_store_same( 'observation_conflict', $stale_restore['reason_code'], 'clear_missing refuses evidence for an observation the object does not have' );
$restore_db->seed_object( 100, 5, 4 );
$restored = $restore_store->clear_missing( array( 'link_uuid' => $restore_uuid, 'expected_revision' => 2, 'evidence' => $evidence( 4, 42, str_repeat( 'b', 64 ), null, str_repeat( '2', 32 ) ), 'scan_id' => 32, 'actor' => 7 ) );
source_link_store_same( 'current', $restored['link']['link_state'], 'a restored file whose full hash matches clears the missing mark despite a new change tag' );
source_link_store_same( 4, $restored['link']['accepted_evidence']['observation_revision'], 'the cleared link adopts the object\'s current observation revision' );
source_link_store_same( str_repeat( 'b', 64 ), $restored['link']['accepted_evidence']['etag_fingerprint'], 'the cleared link adopts the new change tag' );
source_link_store_same( str_repeat( '1', 32 ), $restored['link']['accepted_evidence']['sample_fingerprint'], 'a full-hash match keeps the sample, since identical content has an identical sample' );
source_link_store_same( str_repeat( '2', 32 ), $restored['link']['accepted_evidence']['full_hash'], 'the cleared link records the full hash it was confirmed with' );
$restore_store->mark_missing( array( 'link_uuid' => $restore_uuid, 'expected_revision' => 3, 'scan_id' => 33, 'actor' => 7 ) );
$restore_db->seed_object( 100, 5, 5 );
$sample_only = $restore_store->clear_missing( array( 'link_uuid' => $restore_uuid, 'expected_revision' => 4, 'evidence' => $evidence( 5, 42, str_repeat( 'c', 64 ), str_repeat( '1', 32 ), null ), 'scan_id' => 34, 'actor' => 7 ) );
source_link_store_same( 'held', $sample_only['link']['link_state'], 'a matching sample alone does not confirm content accepted with a full hash' );
source_link_store_same( str_repeat( 'b', 64 ), $sample_only['link']['accepted_evidence']['etag_fingerprint'], 'a held link keeps the change tag it was accepted with' );
$restore_store->mark_missing( array( 'link_uuid' => $restore_uuid, 'expected_revision' => 5, 'scan_id' => 35, 'actor' => 7 ) );
$restore_db->seed_object( 100, 5, 6 );
$replaced = $restore_store->clear_missing( array( 'link_uuid' => $restore_uuid, 'expected_revision' => 6, 'evidence' => $evidence( 6, 42, str_repeat( 'b', 64 ), str_repeat( '1', 32 ), str_repeat( '3', 32 ) ), 'scan_id' => 36, 'actor' => 7 ) );
source_link_store_same( 'held', $replaced['link']['link_state'], 'a different full hash holds the link even when size, sample and change tag agree' );

// With only a sample on record (a remote file above the download cap), the sample decides.
$cap_db = new Source_Link_Store_Fake_WPDB();
$cap_db->seed_object( 100, 5, 3 );
$cap_store = $make_store( $cap_db );
$cap_link  = $cap_store->create( array( 'item_id' => 10, 'item_version_id' => 32, 'source_id' => 5, 'source_object_id' => 100, 'link_mode' => 'in_place', 'evidence' => $evidence( 3, 42, str_repeat( 'a', 64 ), str_repeat( '1', 32 ), null ), 'actor' => 7 ) );
$cap_store->mark_missing( array( 'link_uuid' => $cap_link['link']['link_uuid'], 'expected_revision' => 1, 'scan_id' => 39, 'actor' => 7 ) );
$cap_db->seed_object( 100, 5, 4 );
$cap_back = $cap_store->clear_missing( array( 'link_uuid' => $cap_link['link']['link_uuid'], 'expected_revision' => 2, 'evidence' => $evidence( 4, 42, str_repeat( 'b', 64 ), str_repeat( '1', 32 ), null ), 'scan_id' => 40, 'actor' => 7 ) );
source_link_store_same( 'current', $cap_back['link']['link_state'], 'with only a sample on record, a matching sample clears the missing mark' );

// A change tag alone never proves content: equal tags without a digest on both sides hold the link for review.
$tag_db = new Source_Link_Store_Fake_WPDB();
$tag_db->seed_object( 100, 5, 3 );
$tag_store   = $make_store( $tag_db );
$tag_created = $tag_store->create( array( 'item_id' => 10, 'item_version_id' => 31, 'source_id' => 5, 'source_object_id' => 100, 'link_mode' => 'in_place', 'evidence' => $evidence( 3, 42, str_repeat( 'a', 64 ) ), 'actor' => 7 ) );
$tag_store->mark_missing( array( 'link_uuid' => $tag_created['link']['link_uuid'], 'expected_revision' => 1, 'scan_id' => 35, 'actor' => 7 ) );
$tag_cleared = $tag_store->clear_missing( array( 'link_uuid' => $tag_created['link']['link_uuid'], 'expected_revision' => 2, 'evidence' => $evidence( 3, 42, str_repeat( 'a', 64 ) ), 'scan_id' => 36, 'actor' => 7 ) );
source_link_store_same( 'held', $tag_cleared['link']['link_state'], 'an equal change tag without a shared digest holds the link instead of clearing it' );

// The other content of a recording brings its length along.
$heard_db = new Source_Link_Store_Fake_WPDB();
$heard_db->seed_object( 100, 5, 3 );
$heard = $make_store( $heard_db );
$uuid  = $heard->create( array( 'item_id' => 10, 'item_version_id' => 51, 'source_id' => 5, 'source_object_id' => 100, 'link_mode' => 'in_place', 'evidence' => $evidence( 3 ), 'actor' => 7 ) )['link']['link_uuid'];
foreach ( array(
	array( array( 'duration' => 61.25, 'chapters' => array( array( 'start' => 0, 'title' => 'Öne' ) ) ), 'its new length and chapters are kept' ),
	array( array( 'authors' => array() ), 'without a length the old one stays' ),
) as $turn => list( $found, $message ) ) {
	$heard_db->recording = (string) json_encode( $found );
	$heard->hold( array( 'link_uuid' => $uuid, 'expected_revision' => 1 + 2 * $turn, 'evidence' => $evidence( 3, 101 + $turn ), 'scan_id' => 30, 'actor' => 7 ) );
	$other = $heard->accept_change( array( 'link_uuid' => $uuid, 'expected_revision' => 2 + 2 * $turn, 'evidence' => $evidence( 3, 101 + $turn ), 'actor' => 7 ) );
	source_link_store_same( array( 'ok', array( array( '61.250', '[{"start":0,"title":"Öne"}]', 51 ) ) ), array( $other['state'], $heard_db->measured ), $message );
}

$copied_create = array( 'item_id' => 10, 'item_version_id' => 21, 'source_id' => 5, 'source_object_id' => 100, 'link_mode' => 'copied', 'evidence' => $evidence( 3 ), 'actor' => 7 );
$copied        = $store->create( $copied_create );
source_link_store_same( 'ok', $copied['state'], 'copied link is created' );
$copied_hold = $store->hold( array( 'link_uuid' => $copied['link']['link_uuid'], 'expected_revision' => 1, 'evidence' => $evidence( 3, 50 ), 'scan_id' => 30, 'actor' => 7 ) );
source_link_store_same( 'invalid_request', $copied_hold['reason_code'], 'hold is refused for a copied link' );
source_link_store_same( 'failed', $copied_hold['state'], 'the copied-link refusal is a failed request' );
$copied_missing = $store->mark_missing( array( 'link_uuid' => $copied['link']['link_uuid'], 'expected_revision' => 1, 'scan_id' => 30, 'actor' => 7 ) );
source_link_store_same( 'ok', $copied_missing['state'], 'a copied link still records a missing observation' );

// A copied link's bytes are the library's: a source that returns with other content clears the missing mark
// without putting the copy under review, and the accepted evidence keeps describing the copy.
$copy_db = new Source_Link_Store_Fake_WPDB();
$copy_db->seed_object( 100, 5, 3 );
$copy_store   = $make_store( $copy_db );
$copy_link    = $copy_store->create( array( 'item_id' => 10, 'item_version_id' => 41, 'source_id' => 5, 'source_object_id' => 100, 'link_mode' => 'copied', 'evidence' => $evidence( 3, 42, null, str_repeat( 'c', 32 ), str_repeat( '2', 32 ) ), 'actor' => 7 ) );
$copy_store->mark_missing( array( 'link_uuid' => $copy_link['link']['link_uuid'], 'expected_revision' => 1, 'scan_id' => 37, 'actor' => 7 ) );
$copy_back = $copy_store->clear_missing( array( 'link_uuid' => $copy_link['link']['link_uuid'], 'expected_revision' => 2, 'evidence' => $evidence( 3, 42, null, str_repeat( 'c', 32 ), str_repeat( '9', 32 ) ), 'scan_id' => 38, 'actor' => 7 ) );
source_link_store_same( 'current', $copy_back['link']['link_state'] ?? null, 'a copied link returns to current when its source comes back with other content' );
source_link_store_same( str_repeat( '2', 32 ), $copy_back['link']['accepted_evidence']['full_hash'] ?? null, 'the copied link keeps the evidence of the copy it holds' );
$copy_history = $copy_store->history( array( 'link_uuid' => $copy_link['link']['link_uuid'], 'limit' => 10, 'after_id' => 0 ) );
source_link_store_same( 'cleared_missing', end( $copy_history['events'] )['event_kind'] ?? null, 'the copied link records a cleared missing mark, not a hold' );

$third_create = array( 'item_id' => 10, 'item_version_id' => 22, 'source_id' => 5, 'source_object_id' => 100, 'link_mode' => 'in_place', 'evidence' => $evidence( 3 ), 'actor' => 7 );
$third        = $store->create( $third_create );
source_link_store_same( 'ok', $third['state'], 'a third link is created for paging' );

$events_for_first = array_values( array_filter( $db->events, static function ( array $event ): bool { return 1 === $event['link_id']; } ) );
source_link_store_same( range( 1, 9 ), array_column( $events_for_first, 'link_revision' ), 'every mutation appends one event with consecutive link revisions' );
source_link_store_same( 9, count( $events_for_first ), 'the first link has exactly one event per mutation' );

$read = $store->read( array( 'link_uuid' => $link_uuid ) );
source_link_store_same( 'ok', $read['state'], 'read returns the current link' );
source_link_store_same( 9, $read['link']['revision'], 'read returns the exact revision after the transition sequence' );

$read_version = $store->read_by_version( array( 'item_version_id' => 20 ) );
source_link_store_same( $read['link'], $read_version['link'], 'read_by_version returns the same link by its unique version' );
$read_absent = $store->read( array( 'link_uuid' => '44444444-4444-4444-8444-444444444444' ) );
source_link_store_same( 'not_found', $read_absent['reason_code'], 'read distinguishes absence from failure' );
$read_invalid = $store->read( array( 'link_uuid' => 'not-a-uuid' ) );
source_link_store_same( 'invalid_request', $read_invalid['reason_code'], 'read validates its UUID' );
$read_extra = $store->read( array( 'link_uuid' => $link_uuid, 'extra' => 1 ) );
source_link_store_same( 'invalid_request', $read_extra['reason_code'], 'read refuses unknown keys' );

$page_one = $store->list_by_source_state( array( 'source_id' => 5, 'link_state' => 'current', 'limit' => 1, 'after_id' => 0 ) );
source_link_store_same( 'ok', $page_one['state'], 'source-state listing is accepted' );
source_link_store_same( 1, count( $page_one['links'] ), 'source-state listing honours its limit' );
source_link_store_same( 1, $page_one['next_after_id'], 'a full page carries its next cursor' );
$page_two = $store->list_by_source_state( array( 'source_id' => 5, 'link_state' => 'current', 'limit' => 1, 'after_id' => 1 ) );
source_link_store_same( 1, count( $page_two['links'] ), 'the second source-state page advances the cursor' );
source_link_store_same( 3, $page_two['next_after_id'], 'the second page carries its own cursor' );
$page_three = $store->list_by_source_state( array( 'source_id' => 5, 'link_state' => 'current', 'limit' => 1, 'after_id' => 3 ) );
source_link_store_same( array(), $page_three['links'], 'an exhausted listing returns no rows' );
$object_listing = $store->list_by_object( array( 'source_object_id' => 100, 'limit' => 100, 'after_id' => 0 ) );
source_link_store_same( 2, count( $object_listing['links'] ), 'object listing returns every link for the object' );
source_link_store_same( null, $object_listing['next_after_id'], 'a short page has no next cursor' );
$bad_limit = $store->list_by_object( array( 'source_object_id' => 100, 'limit' => 101, 'after_id' => 0 ) );
source_link_store_same( 'invalid_request', $bad_limit['reason_code'], 'listing refuses an over-long page' );
$bad_after = $store->list_by_object( array( 'source_object_id' => 100, 'limit' => 10, 'after_id' => -1 ) );
source_link_store_same( 'invalid_request', $bad_after['reason_code'], 'listing refuses a negative cursor' );
$bad_state = $store->list_by_source_state( array( 'source_id' => 5, 'link_state' => 'unknown', 'limit' => 10, 'after_id' => 0 ) );
source_link_store_same( 'invalid_request', $bad_state['reason_code'], 'listing refuses an unknown link state' );

$history_one = $store->history( array( 'link_uuid' => $link_uuid, 'limit' => 4, 'after_id' => 0 ) );
source_link_store_same( 4, count( $history_one['events'] ), 'history pages the append-only events' );
source_link_store_same( 4, $history_one['next_after_id'], 'a full history page carries its next cursor' );
$history_two = $store->history( array( 'link_uuid' => $link_uuid, 'limit' => 4, 'after_id' => 4 ) );
source_link_store_same( 4, count( $history_two['events'] ), 'history continues after its cursor' );
$history_three = $store->history( array( 'link_uuid' => $link_uuid, 'limit' => 4, 'after_id' => 8 ) );
source_link_store_same( 1, count( $history_three['events'] ), 'history returns the final event' );
source_link_store_same( null, $history_three['next_after_id'], 'a short final history page has no next cursor' );
source_link_store_same( range( 1, 9 ), array_merge( array_column( $history_one['events'], 'link_revision' ), array_column( $history_two['events'], 'link_revision' ), array_column( $history_three['events'], 'link_revision' ) ), 'history exposes every consecutive link revision in order' );
$history_absent = $store->history( array( 'link_uuid' => '44444444-4444-4444-8444-444444444444', 'limit' => 4, 'after_id' => 0 ) );
source_link_store_same( 'not_found', $history_absent['reason_code'], 'history distinguishes absence from failure' );

$db->in_transaction = true;
$starts_before_guard = $db->transaction_start_count;
$guarded = $store->hold( array( 'link_uuid' => $link_uuid, 'expected_revision' => 9, 'evidence' => $evidence( 6 ), 'scan_id' => 30, 'actor' => 7 ) );
source_link_store_same( 'transient_failure', $guarded['reason_code'], 'an active caller transaction is refused by the idle guard' );
source_link_store_same( $starts_before_guard, $db->transaction_start_count, 'the idle guard starts no transaction' );
$db->in_transaction = false;

$fault_db = new Source_Link_Store_Fake_WPDB();
$fault_db->seed_object( 100, 5, 3 );
$fault_store = $make_store( $fault_db );
$fault_link   = $fault_store->create( array( 'item_id' => 1, 'item_version_id' => 1, 'source_id' => 5, 'source_object_id' => 100, 'link_mode' => 'in_place', 'evidence' => $evidence( 3 ), 'actor' => 7 ) );
$fault_hold   = array( 'link_uuid' => $fault_link['link']['link_uuid'], 'expected_revision' => 1, 'evidence' => $evidence( 3, 50 ), 'scan_id' => 30, 'actor' => 7 );
$fault_db->fail_commit   = 'open';
$fault_db->fail_rollback = 'false';
$unconfirmed_starts     = $fault_db->transaction_start_count;
$unconfirmed           = $fault_store->hold( $fault_hold );
source_link_store_same( 'rollback_unconfirmed', $unconfirmed['reason_code'], 'a failed commit with an unconfirmed rollback reports rollback_unconfirmed' );
source_link_store_same( 'unavailable', $unconfirmed['state'], 'an unconfirmed rollback is an unavailable outcome' );
source_link_store_same( $unconfirmed_starts + 1, $fault_db->transaction_start_count, 'the unconfirmed commit issued exactly one start' );
source_link_store_same( 1, $fault_db->rollback_count, 'the unconfirmed commit issued exactly one rollback' );
$fault_db->in_transaction = false;
$unconfirmed_writes     = $fault_db->write_count;
$refused_after_commit   = $fault_store->hold( $fault_hold );
source_link_store_same( 'rollback_unconfirmed', $refused_after_commit['reason_code'], 'after an unconfirmed rollback every operation is refused' );
source_link_store_same( $unconfirmed_starts + 1, $fault_db->transaction_start_count, 'after an unconfirmed rollback no further START TRANSACTION is issued' );
source_link_store_same( $unconfirmed_writes, $fault_db->write_count, 'after an unconfirmed rollback no further write is issued' );

$thrown_db = new Source_Link_Store_Fake_WPDB();
$thrown_db->seed_object( 100, 5, 3 );
$thrown_store = $make_store( $thrown_db );
$thrown_link  = $thrown_store->create( array( 'item_id' => 1, 'item_version_id' => 1, 'source_id' => 5, 'source_object_id' => 100, 'link_mode' => 'in_place', 'evidence' => $evidence( 3 ), 'actor' => 7 ) );
$thrown_hold  = array( 'link_uuid' => $thrown_link['link']['link_uuid'], 'expected_revision' => 1, 'evidence' => $evidence( 3, 50 ), 'scan_id' => 30, 'actor' => 7 );
$thrown_db->fail_next_write = 'event_insert';
$thrown_db->fail_rollback   = 'throw';
$thrown_starts             = $thrown_db->transaction_start_count;
$thrown                    = $thrown_store->hold( $thrown_hold );
source_link_store_same( 'rollback_unconfirmed', $thrown['reason_code'], 'a mid-operation failure whose rollback throws reports rollback_unconfirmed' );
source_link_store_same( 'unavailable', $thrown['state'], 'a throwing rollback is an unavailable outcome' );
$thrown_db->in_transaction = false;
$thrown_writes             = $thrown_db->write_count;
$refused_after_throw       = $thrown_store->hold( $thrown_hold );
source_link_store_same( $thrown_starts + 1, $thrown_db->transaction_start_count, 'after a throwing rollback no further START TRANSACTION is issued' );
source_link_store_same( $thrown_writes, $thrown_db->write_count, 'after a throwing rollback no further write is issued' );
source_link_store_same( 'rollback_unconfirmed', $refused_after_throw['reason_code'], 'the refused operation after a throw reports the retained uncertainty' );

$clean_db = new Source_Link_Store_Fake_WPDB();
$clean_db->seed_object( 100, 5, 3 );
$clean_store = $make_store( $clean_db );
$clean_link  = $clean_store->create( array( 'item_id' => 1, 'item_version_id' => 1, 'source_id' => 5, 'source_object_id' => 100, 'link_mode' => 'in_place', 'evidence' => $evidence( 3 ), 'actor' => 7 ) );
$clean_hold  = array( 'link_uuid' => $clean_link['link']['link_uuid'], 'expected_revision' => 1, 'evidence' => $evidence( 3, 50 ), 'scan_id' => 30, 'actor' => 7 );
$clean_db->fail_next_write = 'event_insert';
$clean_failure            = $clean_store->hold( $clean_hold );
source_link_store_same( 'transient_failure', $clean_failure['reason_code'], 'a mid-operation failure with a confirmed rollback reports its primary failure' );
source_link_store_same( 1, $clean_db->links[1]['revision'], 'a confirmed rollback restores the link revision' );
source_link_store_same( 1, count( $clean_db->events ), 'a confirmed rollback removes the uncommitted event' );

$ambiguous_db = new Source_Link_Store_Fake_WPDB();
$ambiguous_db->seed_object( 100, 5, 3 );
$ambiguous_store = $make_store( $ambiguous_db );
$ambiguous_link  = $ambiguous_store->create( array( 'item_id' => 1, 'item_version_id' => 1, 'source_id' => 5, 'source_object_id' => 100, 'link_mode' => 'in_place', 'evidence' => $evidence( 3 ), 'actor' => 7 ) );
$ambiguous_db->fail_commit = true;
$ambiguous = $ambiguous_store->hold( array( 'link_uuid' => $ambiguous_link['link']['link_uuid'], 'expected_revision' => 1, 'evidence' => $evidence( 3, 50 ), 'scan_id' => 30, 'actor' => 7 ) );
source_link_store_same( 'ok', $ambiguous['state'], 'an ambiguous commit is accepted only through its exact postcondition' );
source_link_store_same( 2, $ambiguous['link']['revision'], 'the ambiguous commit advanced exactly once' );

$accept_missing = $store->accept_change( array( 'link_uuid' => $copied['link']['link_uuid'], 'expected_revision' => 2, 'evidence' => $evidence( 3 ), 'actor' => 7 ) );
source_link_store_same( 'state_conflict', $accept_missing['reason_code'], 'accept_change refuses a missing link' );
$hold_extra = $store->hold( array( 'link_uuid' => $link_uuid, 'expected_revision' => 9, 'evidence' => $evidence( 6 ), 'scan_id' => 30, 'actor' => 7, 'unknown' => 1 ) );
source_link_store_same( 'invalid_request', $hold_extra['reason_code'], 'hold refuses unknown keys' );
$repoint_without_reason = $repoint( $link_uuid, 9, 101, $evidence( 4 ) );
unset( $repoint_without_reason['reason_code'] );
source_link_store_same( 'invalid_request', $store->repoint( $repoint_without_reason )['reason_code'], 'repoint requires its reason code' );

// Where a linked file lives.
$where_db = new Source_Link_Store_Fake_WPDB();
$where_db->seed_object( 100, 5, 3 );
$where_db->seed_object( 101, 5, 3 );
$where_store = $make_store( $where_db );
$first       = $where_store->create( array( 'item_id' => 1, 'item_version_id' => 1, 'source_id' => 5, 'source_object_id' => 100, 'link_mode' => 'in_place', 'evidence' => $evidence( 3 ), 'actor' => 7 ) );
$second      = $where_store->create( array( 'item_id' => 1, 'item_version_id' => 2, 'source_id' => 5, 'source_object_id' => 101, 'link_mode' => 'in_place', 'evidence' => $evidence( 3 ), 'actor' => 7 ) );
$located     = $where_store->read_location( array( 'link_uuid' => $first['link']['link_uuid'] ) );
source_link_store_same( array( 'ok', 'books/a.pdf', '00000000-0000-4000-8000-000000000009', 1 ), array( $located['state'], $located['locator'], $located['source_uuid'], $located['link']['item_version_id'] ), 'the location of a link is its object\'s locator and source' );
source_link_store_same( 'not_found', $where_store->read_location( array( 'link_uuid' => '00000000-0000-4000-8000-000000000000' ) )['reason_code'], 'an unknown link has no location' );

// Removing the links of deleted versions.
$GLOBALS['source_link_store_options'] = array();
source_link_store_same( true, $where_store->remove_for_versions( array( 1 ) ), 'where the source tables were never installed there is nothing to remove' );
source_link_store_same( 2, count( $where_db->links ), 'and nothing is queried away' );
$GLOBALS['source_link_store_options'] = array( 'free_library_source_boundary_schema' => array( 'ready' ) );
$where_db->tables_missing             = true;
source_link_store_same( true, $where_store->remove_for_versions( array( 1 ) ), 'absent link tables hold no link' );
source_link_store_same( 2, count( $where_db->links ), 'and nothing is deleted' );
$where_db->tables_missing = array( 'wp_free_library_source_link_events' );
$where_db->fail_delete    = true;
source_link_store_same( true, $where_store->remove_for_versions( array( 1 ) ), 'a migration stopped between the two tables does not block a deletion' );
$where_db->fail_delete = false;
$where_db->tables_missing = false;
$where_db->fail_delete    = true;
source_link_store_same( false, $where_store->remove_for_versions( array( 1 ) ), 'a failed delete is reported' );
source_link_store_same( array( 2, 2 ), array( count( $where_db->links ), count( $where_db->events ) ), 'and its own transaction is rolled back' );
$where_db->fail_delete = false;
$where_db->fail_commit = 'open';
source_link_store_same( false, $where_store->remove_for_versions( array( 1 ) ), 'a commit that fails is reported, also when the rollback after it is certain' );
source_link_store_same( 2, count( $where_db->links ), 'and the links are still there' );
source_link_store_same( true, $where_store->remove_for_versions( array( 1, '1', 0 ) ), 'the link of a deleted version is removed' );
source_link_store_same( array( 1, 1 ), array( count( $where_db->links ), count( $where_db->events ) ), 'with its history and nobody else\'s' );
source_link_store_same( false, $where_db->in_transaction, 'and committed' );
$where_db->query( 'START TRANSACTION' );
source_link_store_same( true, $where_store->remove_for_versions( array( 2 ) ), 'removal joins an open transaction' );
source_link_store_same( true, $where_db->in_transaction, 'without completing it' );
$where_db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
source_link_store_same( 1, count( $where_db->links ), 'so the caller\'s rollback keeps the link' );

fwrite( STDOUT, "Stateful source link store contract tests passed.\n" );

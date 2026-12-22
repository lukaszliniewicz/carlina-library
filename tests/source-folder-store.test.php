<?php
/**
 * Stateful ADR-0175 contract coverage for the detached source folder store.
 *
 * This is intentionally a small in-process wpdb replacement. It recognises
 * the production store's prepared SQL, snapshots all owned rows at START
 * TRANSACTION, and therefore exercises the store's staged-tag, promotion,
 * pruning-fence and rollback contracts without requiring a live WordPress
 * installation.
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

function source_folder_store_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function source_folder_store_same( $expected, $actual, string $message ): void {
	source_folder_store_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

/** A deterministic stateful wpdb double for the current folder-store SQL. */
final class Source_Folder_Store_Fake_WPDB {
	public $prefix = 'wp_';
	public $last_error = '';
	public $folders = array();
	public $sessions = array();
	public $sources = array();
	public $write_count = 0;
	public $transaction_start_count = 0;
	public $in_transaction = false;
	public $fail_next_write = null;
	public $fail_commit = false;
	public $fail_rollback = '';
	public $rollback_count = 0;
	public $source_locked = false;
	public $before_flag_write = null;
	public $lock_order = array();
	public $reads_before_source_lock = 0;

	private $snapshot = null;
	private $prepared = array();
	private $prepared_sequence = 0;
	private $next_folder_id = 1;
	private $guard_savepoint = false;
	private $last_diagnostic = null;

	public function suppress_errors( $suppress = true ) {
		return true;
	}

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$token = '__folder_prepared_' . ++$this->prepared_sequence;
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
			$this->snapshot = array( $this->folders, $this->next_folder_id );
			$this->in_transaction = true;
			$this->source_locked = false;
			$this->lock_order = array();
			$this->reads_before_source_lock = 0;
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
				list( $this->folders, $this->next_folder_id ) = $this->snapshot;
			}
			$this->snapshot = null;
			$this->in_transaction = false;
			$this->source_locked = false;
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
				$this->source_locked = false;
				$this->last_error = 'ambiguous commit';
				return false;
			}
			$this->snapshot = null;
			$this->in_transaction = false;
			$this->source_locked = false;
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
		if ( 'folder_insert' === $which ) {
			foreach ( $this->folders as $row ) {
				if ( (int) $row['source_id'] === (int) $args[0] && $row['locator_fingerprint'] === $args[3] ) {
					return 0;
				}
			}
			$id = $this->next_folder_id++;
			$this->folders[ $id ] = array(
				'id'                            => $id,
				'source_id'                     => (int) $args[0],
				'source_configuration_generation' => (int) $args[1],
				'locator_ref'                   => $args[2],
				'locator_fingerprint'           => $args[3],
				'parent_folder_id'              => null,
				'folder_state'                  => 'present',
				'change_tag_fingerprint'        => null,
				'staged_change_tag_fingerprint' => '' === $args[4] ? null : $args[4],
				'staged_scan_id'                => (int) $args[5],
				'mount_kind'                    => '' === $args[6] ? null : $args[6],
				'contains_unreliable_mount'     => 0,
				'last_listed_scan_id'           => (int) $args[7],
				'revision'                      => 1,
				'created_at'                    => $args[8],
				'updated_at'                    => $args[9],
			);
			++$this->write_count;
			return 1;
		}
		if ( 'folder_stage_update' === $which || 'folder_stage_reset_update' === $which ) {
			$id  = (int) $args[8];
			$row = $this->folders[ $id ] ?? null;
			if ( ! is_array( $row ) || (int) $row['revision'] !== (int) $args[9] ) {
				return 0;
			}
			$row['source_configuration_generation'] = (int) $args[0];
			$row['locator_ref']                     = $args[1];
			$row['folder_state']                    = 'present';
			if ( 'folder_stage_reset_update' === $which ) {
				$row['change_tag_fingerprint'] = null;
				$row['mount_kind']             = '' === $args[4] ? null : $args[4];
			} elseif ( false !== strpos( $sql, 'COALESCE' ) ) {
				if ( '' !== $args[4] ) {
					$row['mount_kind'] = $args[4];
				}
			} else {
				$row['mount_kind'] = '' === $args[4] ? null : $args[4];
			}
			$row['staged_change_tag_fingerprint'] = '' === $args[2] ? null : $args[2];
			$row['staged_scan_id']                = (int) $args[3];
			$row['last_listed_scan_id']           = (int) $args[5];
			$row['revision']                      = (int) $args[6];
			$row['updated_at']                    = $args[7];
			$this->folders[ $id ] = $row;
			++$this->write_count;
			return 1;
		}
		if ( 'folder_parent_update' === $which ) {
			$id  = (int) $args[2];
			$row = $this->folders[ $id ] ?? null;
			if ( ! is_array( $row ) || (int) $row['revision'] !== (int) $args[3] ) {
				return 0;
			}
			$row['parent_folder_id'] = 0 === (int) $args[0] ? null : (int) $args[0];
			$row['revision']         = (int) $row['revision'] + 1;
			$row['updated_at']       = $args[1];
			$this->folders[ $id ] = $row;
			++$this->write_count;
			return 1;
		}
		if ( 'folder_promote_update' === $which ) {
			$id  = (int) $args[1];
			$row = $this->folders[ $id ] ?? null;
			if ( ! is_array( $row ) || (int) $row['revision'] !== (int) $args[2] || (int) $row['staged_scan_id'] !== (int) $args[3] || (int) $row['source_configuration_generation'] !== (int) $args[4] ) {
				return 0;
			}
			$row['change_tag_fingerprint']        = $row['staged_change_tag_fingerprint'];
			$row['staged_change_tag_fingerprint'] = null;
			$row['staged_scan_id']                = null;
			$row['revision']                     = (int) $row['revision'] + 1;
			$row['updated_at']                   = $args[0];
			$this->folders[ $id ] = $row;
			++$this->write_count;
			return 1;
		}
		if ( 'folder_fence_update' === $which ) {
			$id  = (int) $args[1];
			$row = $this->folders[ $id ] ?? null;
			if ( ! is_array( $row ) ) {
				return 0;
			}
			$row['contains_unreliable_mount'] = 1;
			$row['revision']                 = (int) $row['revision'] + 1;
			$row['updated_at']               = $args[0];
			$this->folders[ $id ] = $row;
			++$this->write_count;
			return 1;
		}
		if ( 'folder_flag_update' === $which ) {
			$id  = (int) $args[2];
			$row = $this->folders[ $id ] ?? null;
			if ( ! is_array( $row ) ) {
				return 0;
			}
			if ( is_callable( $this->before_flag_write ) ) {
				call_user_func( $this->before_flag_write, $id, (int) $args[0] );
			}
			$row['contains_unreliable_mount'] = (int) $args[0];
			$row['revision']                 = (int) $row['revision'] + 1;
			$row['updated_at']               = $args[1];
			$this->folders[ $id ] = $row;
			++$this->write_count;
			return 1;
		}
		if ( 'folder_vanish_update' === $which ) {
			$id  = (int) $args[2];
			$row = $this->folders[ $id ] ?? null;
			if ( ! is_array( $row ) || (int) $row['revision'] !== (int) $args[3] || $row['folder_state'] !== $args[4] ) {
				return 0;
			}
			$row['folder_state'] = 'vanished';
			$row['revision']     = (int) $args[0];
			$row['updated_at']   = $args[1];
			$this->folders[ $id ] = $row;
			++$this->write_count;
			return 1;
		}
		$this->last_error = 'unexpected write: ' . $sql;
		return false;
	}

	/**
	 * Count any read made inside a transaction before the source row is
	 * locked: under REPEATABLE READ it would fix the snapshot too early.
	 */
	private function note_read( string $sql ): void {
		if ( $this->in_transaction && ! $this->source_locked && ! ( 0 === strpos( $sql, 'SELECT id FROM wp_free_library_catalogue_sources' ) && false !== strpos( $sql, 'FOR UPDATE' ) ) ) {
			++$this->reads_before_source_lock;
		}
	}

	public function get_row( $query, $format = 'ARRAY_A' ) {
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			$diagnostic            = $this->last_diagnostic;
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
		$this->note_read( $sql );
		if ( false !== strpos( $sql, 'FROM wp_free_library_source_scan_sessions WHERE scan_fingerprint = %s' ) ) {
			if ( $this->in_transaction && false !== strpos( $sql, 'FOR UPDATE' ) ) {
				$this->lock_order[] = 'session';
			}
			foreach ( $this->sessions as $session ) {
				if ( hash( 'sha256', $session['scan_ref'] ) === $args[0] ) {
					return $session;
				}
			}
			return null;
		}
		if ( false !== strpos( $sql, 'FROM wp_free_library_catalogue_sources WHERE id = %d' ) ) {
			$source = $this->sources[ (int) $args[0] ] ?? null;
			if ( ! is_array( $source ) ) {
				return null;
			}
			if ( 0 === strpos( $sql, 'SELECT id FROM' ) ) {
				if ( $this->in_transaction && false !== strpos( $sql, 'FOR UPDATE' ) ) {
					$this->source_locked = true;
					$this->lock_order[] = 'source';
				}
				return array( 'id' => $source['id'] );
			}
			return array( 'configuration_generation' => $source['configuration_generation'] );
		}
		if ( false !== strpos( $sql, 'FROM wp_free_library_source_folders WHERE source_id = %d AND locator_fingerprint = %s' ) ) {
			if ( $this->in_transaction && false !== strpos( $sql, 'FOR UPDATE' ) ) {
				$this->lock_order[] = 'folder';
			}
			foreach ( $this->folders as $row ) {
				if ( (int) $row['source_id'] === (int) $args[0] && $row['locator_fingerprint'] === $args[1] ) {
					return $row;
				}
			}
			return null;
		}
		if ( false !== strpos( $sql, 'FROM wp_free_library_source_folders WHERE id = %d' ) ) {
			if ( $this->in_transaction && false !== strpos( $sql, 'FOR UPDATE' ) ) {
				$this->lock_order[] = 'folder';
			}
			$row = $this->folders[ (int) $args[0] ] ?? null;
			if ( ! is_array( $row ) ) {
				return null;
			}
			if ( 0 === strpos( $sql, 'SELECT parent_folder_id, mount_kind' ) ) {
				return array( 'parent_folder_id' => $row['parent_folder_id'], 'mount_kind' => $row['mount_kind'] );
			}
			if ( 0 === strpos( $sql, 'SELECT contains_unreliable_mount' ) ) {
				return array( 'contains_unreliable_mount' => $row['contains_unreliable_mount'], 'folder_state' => $row['folder_state'], 'last_listed_scan_id' => $row['last_listed_scan_id'], 'source_configuration_generation' => $row['source_configuration_generation'] );
			}
			if ( 0 === strpos( $sql, 'SELECT parent_folder_id' ) ) {
				return array( 'parent_folder_id' => $row['parent_folder_id'] );
			}
			return $row;
		}
		if ( false !== strpos( $sql, 'SELECT COUNT(*) AS remaining FROM wp_free_library_source_folders WHERE staged_scan_id = %d' ) ) {
			$remaining = 0;
			foreach ( $this->folders as $row ) {
				if ( null !== $row['staged_scan_id'] && (int) $row['staged_scan_id'] === (int) $args[0] && (int) $row['source_configuration_generation'] === (int) $args[1] ) {
					++$remaining;
				}
			}
			return array( 'remaining' => (string) $remaining );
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
		$this->note_read( $sql );
		if ( false !== strpos( $sql, 'WHERE staged_scan_id = %d AND source_configuration_generation = %d AND id > %d' ) ) {
			$rows = array();
			foreach ( $this->folders as $row ) {
				if ( null === $row['staged_scan_id'] || (int) $row['staged_scan_id'] !== (int) $args[0] || (int) $row['source_configuration_generation'] !== (int) $args[1] || (int) $row['id'] <= (int) $args[2] ) {
					continue;
				}
				$rows[] = array( 'id' => $row['id'], 'revision' => $row['revision'], 'staged_change_tag_fingerprint' => $row['staged_change_tag_fingerprint'] );
			}
			usort( $rows, static function ( array $left, array $right ): int { return (int) $left['id'] <=> (int) $right['id']; } );
			return array_slice( $rows, 0, (int) $args[3] );
		}
		if ( false !== strpos( $sql, "AND ( mount_kind IS NOT NULL OR contains_unreliable_mount = 1 OR folder_state = 'vanished' )" ) ) {
			$rows = array();
			foreach ( $this->folders as $row ) {
				if ( (int) $row['source_id'] !== (int) $args[0] || (int) $row['source_configuration_generation'] !== (int) $args[1] ) {
					continue;
				}
				if ( null === $row['mount_kind'] && 1 !== (int) $row['contains_unreliable_mount'] && 'vanished' !== $row['folder_state'] ) {
					continue;
				}
				$rows[] = array( 'id' => $row['id'], 'parent_folder_id' => $row['parent_folder_id'], 'mount_kind' => $row['mount_kind'], 'contains_unreliable_mount' => $row['contains_unreliable_mount'], 'folder_state' => $row['folder_state'], 'last_listed_scan_id' => $row['last_listed_scan_id'] );
			}
			usort( $rows, static function ( array $left, array $right ): int { return (int) $left['id'] <=> (int) $right['id']; } );
			return $rows;
		}
		$this->last_error = 'unrecognised results query: ' . $sql;
		return array();
	}

	/**
	 * Seed one scan session row.
	 */
	public function seed_session( int $id, string $scan_ref, int $source_id, int $generation, string $lifecycle, string $created_at, ?string $completed_at = null ): void {
		$this->sessions[ $id ] = array(
			'id'                              => $id,
			'scan_ref'                        => $scan_ref,
			'source_id'                       => $source_id,
			'source_configuration_generation' => $generation,
			'lifecycle_state'                 => $lifecycle,
			'created_at'                      => $created_at,
			'completed_at'                    => $completed_at,
			'active_source_id'                => 'active' === $lifecycle ? $source_id : null,
		);
	}

	/**
	 * Seed one source row.
	 */
	public function seed_source( int $id, int $generation ): void {
		$this->sources[ $id ] = array( 'id' => $id, 'configuration_generation' => $generation );
	}

	/**
	 * Find one folder row by locator.
	 */
	public function folder_by_locator( int $source_id, string $locator ): ?array {
		foreach ( $this->folders as $row ) {
			if ( (int) $row['source_id'] === $source_id && $row['locator_ref'] === $locator ) {
				return $row;
			}
		}
		return null;
	}

	private function write_kind( string $sql ): ?string {
		if ( 0 === strpos( $sql, 'INSERT INTO ' ) && false !== strpos( $sql, 'source_folders' ) ) {
			return 'folder_insert';
		}
		if ( 0 === strpos( $sql, 'UPDATE ' ) && false !== strpos( $sql, 'change_tag_fingerprint = staged_change_tag_fingerprint' ) ) {
			return 'folder_promote_update';
		}
		if ( 0 === strpos( $sql, 'UPDATE ' ) && false !== strpos( $sql, 'SET parent_folder_id' ) ) {
			return 'folder_parent_update';
		}
		if ( 0 === strpos( $sql, 'UPDATE ' ) && false !== strpos( $sql, 'contains_unreliable_mount = 1' ) ) {
			return 'folder_fence_update';
		}
		if ( 0 === strpos( $sql, 'UPDATE ' ) && false !== strpos( $sql, 'contains_unreliable_mount = %d' ) ) {
			return 'folder_flag_update';
		}
		if ( 0 === strpos( $sql, 'UPDATE ' ) && false !== strpos( $sql, "folder_state = 'vanished'" ) ) {
			return 'folder_vanish_update';
		}
		if ( 0 === strpos( $sql, 'UPDATE ' ) && false !== strpos( $sql, 'change_tag_fingerprint = NULL, staged_change_tag_fingerprint = NULLIF' ) ) {
			return 'folder_stage_reset_update';
		}
		if ( 0 === strpos( $sql, 'UPDATE ' ) && false !== strpos( $sql, 'staged_change_tag_fingerprint = NULLIF' ) ) {
			return 'folder_stage_update';
		}
		return null;
	}
}

require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-folder-store.php';

$schema_ready = static function (): array { return array( 'verified' => true, 'phase' => 'verify', 'schema_version' => 14, 'target_schema_version' => 14, 'status' => 'verified', 'phase_state' => 'verified', 'schema_state' => 'ready', 'marker_state' => 'valid', 'marker_status' => 'ready', 'marker_schema_version' => 14, 'writes' => array( 'tables' => array(), 'options' => array() ), 'errors' => array() ); };
$timestamp    = '2026-12-21 12:00:00';
$make_store   = static function ( Source_Folder_Store_Fake_WPDB $db, $schema = null ) use ( $schema_ready, $timestamp ): Free_Library_Source_Folder_Store {
	return new Free_Library_Source_Folder_Store(
		$db,
		'wp_',
		null === $schema ? $schema_ready : $schema,
		static function () use ( $timestamp ) {
			return $timestamp;
		}
	);
};
$scan_ref = 'scan_v1_folder_one';

$source_file = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-folder-store.php' );
source_folder_store_assert( class_exists( 'Free_Library_Source_Folder_Store' ), 'folder store declaration is available' );
source_folder_store_assert( is_string( $source_file ) && false !== strpos( $source_file, 'function stage' ) && false !== strpos( $source_file, 'function promote' ) && false !== strpos( $source_file, 'function should_list' ) && false !== strpos( $source_file, 'function mark_vanished' ), 'ADR-0175 exposes the bounded folder-store operations.' );
source_folder_store_assert( 0 === preg_match( '/\b(?:add_action|add_filter|register_rest_route|wp_schedule_|wp_remote_|file_get_contents|fopen|scandir|glob)\b/i', $source_file ), 'folder store remains transport-free and does not enumerate or access providers/filesystems.' );
source_folder_store_assert( false !== strpos( $source_file, 'START TRANSACTION' ) && false !== strpos( $source_file, 'ROLLBACK AND NO CHAIN NO RELEASE' ) && false !== strpos( $source_file, 'COMMIT AND NO CHAIN NO RELEASE' ) && false !== strpos( $source_file, 'FOR UPDATE' ), 'folder mutations retain explicit transaction, rollback, commit and row-lock proof anchors.' );
source_folder_store_assert( false !== strpos( $source_file, "'source_folders'" ) && false !== strpos( $source_file, "'source_scan_sessions'" ), 'folder store owns only folder rows and the scan-session authority it reads.' );

$db = new Source_Folder_Store_Fake_WPDB();
$db->seed_source( 5, 2 );
$db->seed_session( 1, $scan_ref, 5, 2, 'active', $timestamp );
$store = $make_store( $db );

$invalid = $store->stage( array( 'scan_ref' => $scan_ref ) );
source_folder_store_same( 'invalid_request', $invalid['reason_code'], 'invalid stage is rejected' );
source_folder_store_same( 0, $db->write_count, 'invalid stage writes nothing' );
$not_ready = $make_store( $db, static function (): array { return array( 'verified' => false ); } );
$not_ready_result = $not_ready->stage( array( 'scan_ref' => $scan_ref, 'folders' => array( array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => null, 'mount_kind' => null ) ) ) );
source_folder_store_same( 'not_ready', $not_ready_result['reason_code'], 'schema-not-ready stage is rejected' );
source_folder_store_same( 0, $db->write_count, 'schema-not-ready stage writes nothing' );
$unknown_scan = $store->stage( array( 'scan_ref' => 'scan_v1_folder_absent', 'folders' => array( array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => null, 'mount_kind' => null ) ) ) );
source_folder_store_same( 'not_found', $unknown_scan['reason_code'], 'stage refuses an absent scan');
$bad_tag = $store->stage( array( 'scan_ref' => $scan_ref, 'folders' => array( array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => '', 'mount_kind' => null ) ) ) );
source_folder_store_same( 'invalid_request', $bad_tag['reason_code'], 'an empty change tag is refused');
$duplicate_locator = $store->stage( array( 'scan_ref' => $scan_ref, 'folders' => array( array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => null, 'mount_kind' => null ), array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => null, 'mount_kind' => null ) ) ) );
source_folder_store_same( 'invalid_request', $duplicate_locator['reason_code'], 'a duplicate locator in one stage is refused');

$root_tag = 'etag-root-1';
$starts_before_stage = $db->transaction_start_count;
$staged   = $store->stage(
	array(
		'scan_ref' => $scan_ref,
		'folders'  => array(
			array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => $root_tag, 'mount_kind' => null ),
			array( 'locator' => 'books/alpha', 'parent_locator' => 'books', 'change_tag' => 'etag-alpha-1', 'mount_kind' => null ),
			array( 'locator' => 'books/alpha/deep', 'parent_locator' => 'books/alpha', 'change_tag' => null, 'mount_kind' => null ),
		),
	)
);
source_folder_store_same( 'ok', $staged['state'], 'a stage page is accepted' );
source_folder_store_same( 3, $staged['staged_count'], 'every listed folder is staged' );
source_folder_store_same( $starts_before_stage + 1, $db->transaction_start_count, 'a stage page is one bounded transaction' );
$root_row = $db->folder_by_locator( 5, 'books' );
$alpha_row = $db->folder_by_locator( 5, 'books/alpha' );
$deep_row  = $db->folder_by_locator( 5, 'books/alpha/deep' );
source_folder_store_assert( is_array( $root_row ) && null !== $root_row['staged_change_tag_fingerprint'] && null === $root_row['change_tag_fingerprint'], 'staging writes the staged tag and never the promoted tag' );
source_folder_store_assert( is_array( $alpha_row ) && $root_row['id'] === $alpha_row['parent_folder_id'], 'a parent listed in the same batch is resolved' );
source_folder_store_assert( is_array( $deep_row ) && $alpha_row['id'] === $deep_row['parent_folder_id'] && null === $deep_row['staged_change_tag_fingerprint'], 'a null change tag stages as null' );
source_folder_store_same( 1, $root_row['staged_scan_id'], 'the staged row records its scan' );
source_folder_store_same( 1, $root_row['last_listed_scan_id'], 'the staged row records the listing' );

// A staged tag is not a promoted tag: pruning waits for promote().
$reliable_context = array( 'folder_tags_reliable' => true, 'full_listing' => false );
source_folder_store_same( true, $store->should_list( array( 'source_id' => 5, 'locator' => 'books', 'observed_change_tag' => $root_tag, 'context' => $reliable_context ) ), 'a staged tag does not prune before promotion' );
source_folder_store_same( true, $store->should_list( array( 'source_id' => 5, 'locator' => 'books/unknown', 'observed_change_tag' => $root_tag, 'context' => $reliable_context ) ), 'an unknown folder is listed' );
source_folder_store_same( true, $store->should_list( array( 'source_id' => 5, 'locator' => 'books', 'observed_change_tag' => $root_tag, 'context' => array( 'folder_tags_reliable' => false, 'full_listing' => false ) ) ), 'a source without reliable folder tags is always listed' );
source_folder_store_same( true, $store->should_list( array( 'source_id' => 5, 'locator' => 'books', 'observed_change_tag' => $root_tag, 'context' => array( 'folder_tags_reliable' => true, 'full_listing' => true ) ) ), 'a full listing is always listed' );
source_folder_store_same( true, $store->should_list( array( 'source_id' => 5, 'locator' => 'books', 'observed_change_tag' => null, 'context' => $reliable_context ) ), 'a folder without an observed tag is listed' );

// Only a completed scan promotes; its tags then become the pruning evidence.
$active_promote = $store->promote( array( 'scan_ref' => $scan_ref ) );
source_folder_store_same( 'scan_not_completed', $active_promote['reason_code'], 'an active scan never promotes' );
source_folder_store_same( 'conflict', $active_promote['state'], 'promotion before completion is a conflict' );
$db->sessions[1]['lifecycle_state'] = 'failed';
$db->sessions[1]['active_source_id'] = null;
$db->sessions[1]['completed_at']    = $timestamp;
$failed_promote = $store->promote( array( 'scan_ref' => $scan_ref ) );
source_folder_store_same( 'scan_not_completed', $failed_promote['reason_code'], 'a failed scan never promotes' );
source_folder_store_assert( null === $db->folder_by_locator( 5, 'books' )['change_tag_fingerprint'], 'a failed scan leaves the promoted tags in place' );
$db->sessions[1]['lifecycle_state'] = 'completed';
$db->sessions[1]['active_source_id'] = null;
$promoted = $store->promote( array( 'scan_ref' => $scan_ref ) );
source_folder_store_same( 'ok', $promoted['state'], 'a completed scan promotes' );
source_folder_store_same( 3, $promoted['promoted_count'], 'every staged folder is promoted' );
$root_row  = $db->folder_by_locator( 5, 'books' );
$alpha_row = $db->folder_by_locator( 5, 'books/alpha' );
$deep_row  = $db->folder_by_locator( 5, 'books/alpha/deep' );
source_folder_store_assert( null !== $root_row['change_tag_fingerprint'] && null === $root_row['staged_change_tag_fingerprint'] && null === $root_row['staged_scan_id'], 'promotion copies the staged tag and clears the staged columns' );
source_folder_store_assert( null === $deep_row['change_tag_fingerprint'], 'a null staged tag promotes as no tag' );
source_folder_store_same( false, $store->should_list( array( 'source_id' => 5, 'locator' => 'books', 'observed_change_tag' => $root_tag, 'context' => $reliable_context ) ), 'a promoted tag equal to the observed tag prunes' );
source_folder_store_same( true, $store->should_list( array( 'source_id' => 5, 'locator' => 'books', 'observed_change_tag' => 'etag-root-2', 'context' => $reliable_context ) ), 'a different observed tag is listed' );

// An unreliable mount fences itself and every ancestor; removing it clears them.
$db->seed_session( 2, 'scan_v1_folder_two', 5, 2, 'active', $timestamp );
$mount_stage = $store->stage(
	array(
		'scan_ref' => 'scan_v1_folder_two',
		'folders'  => array(
			array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => $root_tag, 'mount_kind' => null ),
			array( 'locator' => 'books/shared', 'parent_locator' => 'books', 'change_tag' => 'etag-shared-1', 'mount_kind' => 'shared' ),
			array( 'locator' => 'books/shared/deep', 'parent_locator' => 'books/shared', 'change_tag' => 'etag-deep-1', 'mount_kind' => null ),
		),
	)
);
source_folder_store_same( 'ok', $mount_stage['state'], 'a mount page stages' );
$db->sessions[2]['lifecycle_state'] = 'completed';
$db->sessions[2]['active_source_id'] = null;
$db->sessions[2]['completed_at']    = $timestamp;
$mount_promote = $store->promote( array( 'scan_ref' => 'scan_v1_folder_two' ) );
source_folder_store_same( 'ok', $mount_promote['state'], 'the mount page promotes' );
$root_row  = $db->folder_by_locator( 5, 'books' );
$shared_row = $db->folder_by_locator( 5, 'books/shared' );
source_folder_store_same( 1, $root_row['contains_unreliable_mount'], 'an unreliable mount fences its ancestor at any depth' );
source_folder_store_same( 1, $shared_row['contains_unreliable_mount'], 'the mount fences itself' );
source_folder_store_same( true, $store->should_list( array( 'source_id' => 5, 'locator' => 'books', 'observed_change_tag' => $root_tag, 'context' => $reliable_context ) ), 'an ancestor of a mount is never pruned' );
source_folder_store_same( true, $store->should_list( array( 'source_id' => 5, 'locator' => 'books/shared/deep', 'observed_change_tag' => 'etag-deep-1', 'context' => $reliable_context ) ), 'a folder below a mount is never pruned' );

// A failed scan that stages no mount leaves the mount and its ancestors fenced; a retry of the older
// completed scan's promotion does not clear them either.
$db->seed_session( 3, 'scan_v1_folder_three', 5, 2, 'active', $timestamp );
$failed_mount_stage = $store->stage(
	array(
		'scan_ref' => 'scan_v1_folder_three',
		'folders'  => array(
			array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => $root_tag, 'mount_kind' => null ),
			array( 'locator' => 'books/shared', 'parent_locator' => 'books', 'change_tag' => 'etag-shared-2', 'mount_kind' => null ),
		),
	)
);
source_folder_store_same( 'ok', $failed_mount_stage['state'], 'a scan staging no mount still stages' );
source_folder_store_same( 'shared', $db->folder_by_locator( 5, 'books/shared' )['mount_kind'], 'same-generation staging never clears an observed mount kind' );
$db->sessions[3]['lifecycle_state'] = 'failed';
$db->sessions[3]['active_source_id'] = null;
$db->sessions[3]['completed_at']    = $timestamp;
source_folder_store_same( 1, $db->folder_by_locator( 5, 'books')['contains_unreliable_mount'], 'a failed scan staging no mount leaves the ancestor fenced' );
source_folder_store_same( 1, $db->folder_by_locator( 5, 'books/shared')['contains_unreliable_mount'], 'a failed scan staging no mount leaves the mount fenced' );
$retry_promote = $store->promote( array( 'scan_ref' => 'scan_v1_folder_two' ) );
source_folder_store_same( 'ok', $retry_promote['state'], 'retrying the older completed promotion succeeds' );
source_folder_store_same( 1, $db->folder_by_locator( 5, 'books' )['contains_unreliable_mount'], 'retrying an older completed promotion does not clear the ancestor fence' );
source_folder_store_same( 1, $db->folder_by_locator( 5, 'books/shared' )['contains_unreliable_mount'], 'retrying an older completed promotion does not clear the mount fence' );
source_folder_store_same( true, $store->should_list( array( 'source_id' => 5, 'locator' => 'books', 'observed_change_tag' => $root_tag, 'context' => $reliable_context ) ), 'a failed scan cannot make the mount ancestor prunable' );

// A vanished mount folder clears its ancestors' fences at the next promotion.
$db->seed_session( 5, 'scan_v1_folder_five', 5, 2, 'active', $timestamp );
$vanished_mount_stage = $store->stage( array( 'scan_ref' => 'scan_v1_folder_five', 'folders' => array( array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => $root_tag, 'mount_kind' => null ) ) ) );
source_folder_store_same( 'ok', $vanished_mount_stage['state'], 'the completed listing after the mount vanished stages' );
$db->sessions[5]['lifecycle_state'] = 'completed';
$db->sessions[5]['active_source_id'] = null;
$db->sessions[5]['completed_at']    = $timestamp;
$vanished_mount = $store->mark_vanished( array( 'scan_ref' => 'scan_v1_folder_five', 'locator' => 'books/shared' ) );
source_folder_store_same( 'vanished', $vanished_mount['folder']['folder_state'], 'the mount folder is marked vanished' );
$vanished_mount_promote = $store->promote( array( 'scan_ref' => 'scan_v1_folder_five' ) );
source_folder_store_same( 'ok', $vanished_mount_promote['state'], 'the completed listing after the mount vanished promotes' );
source_folder_store_same( 0, $db->folder_by_locator( 5, 'books' )['contains_unreliable_mount'], 'a vanished mount folder clears its ancestors fences at the next promotion' );
source_folder_store_same( 0, $db->folder_by_locator( 5, 'books/shared' )['contains_unreliable_mount'], 'a vanished mount folder clears its own fence at the next promotion' );
source_folder_store_same( false, $store->should_list( array( 'source_id' => 5, 'locator' => 'books', 'observed_change_tag' => $root_tag, 'context' => $reliable_context ) ), 'the ancestor prunes again once the vanished mount is promoted away' );

// A vanished folder is marked and a later listing brings it back.
$vanished = $store->mark_vanished( array( 'scan_ref' => 'scan_v1_folder_five', 'locator' => 'books/alpha' ) );
source_folder_store_same( 'vanished', $vanished['folder']['folder_state'], 'mark_vanished records the folder state' );
$vanished_again = $store->mark_vanished( array( 'scan_ref' => 'scan_v1_folder_five', 'locator' => 'books/alpha' ) );
source_folder_store_same( 'ok', $vanished_again['state'], 'mark_vanished is idempotent');
$vanished_absent = $store->mark_vanished( array( 'scan_ref' => 'scan_v1_folder_five', 'locator' => 'books/none' ) );
source_folder_store_same( 'not_found', $vanished_absent['reason_code'], 'mark_vanished distinguishes absence');
$db->seed_session( 4, 'scan_v1_folder_four', 5, 2, 'active', $timestamp );
$store->stage( array( 'scan_ref' => 'scan_v1_folder_four', 'folders' => array( array( 'locator' => 'books/alpha', 'parent_locator' => 'books', 'change_tag' => 'etag-alpha-2', 'mount_kind' => null ) ) ) );
source_folder_store_same( 'present', $db->folder_by_locator( 5, 'books/alpha' )['folder_state'], 'a later listing makes the folder present again' );

// A batch writes once per call, and a page over the cap is refused.
$batch_folders = array();
for ( $index = 0; $index < 100; $index++ ) {
	$batch_folders[] = array( 'locator' => sprintf( 'batch/f-%03d', $index ), 'parent_locator' => null, 'change_tag' => 'etag-' . $index, 'mount_kind' => null );
}
$starts_before_batch = $db->transaction_start_count;
$batch_stage = $store->stage( array( 'scan_ref' => 'scan_v1_folder_four', 'folders' => $batch_folders ) );
source_folder_store_same( 'ok', $batch_stage['state'], 'a 100-folder stage page is accepted' );
source_folder_store_same( 100, $batch_stage['staged_count'], 'the whole batch is staged' );
source_folder_store_same( $starts_before_batch + 1, $db->transaction_start_count, 'the batch uses one transaction, not one per folder' );
$over_cap = $store->stage( array( 'scan_ref' => 'scan_v1_folder_four', 'folders' => array_merge( $batch_folders, array( array( 'locator' => 'batch/over', 'parent_locator' => null, 'change_tag' => null, 'mount_kind' => null ) ) ) ) );
source_folder_store_same( 'invalid_request', $over_cap['reason_code'], 'an over-long stage page is refused');

$db->in_transaction = true;
$guarded = $store->stage( array( 'scan_ref' => 'scan_v1_folder_four', 'folders' => array( array( 'locator' => 'books/alpha', 'parent_locator' => 'books', 'change_tag' => null, 'mount_kind' => null ) ) ) );
source_folder_store_same( 'transient_failure', $guarded['reason_code'], 'an active caller transaction is refused by the idle guard' );
$db->in_transaction = false;

// Rollback faults block the instance, as in the link store.
$fault_db = new Source_Folder_Store_Fake_WPDB();
$fault_db->seed_source( 5, 2 );
$fault_db->seed_session( 1, $scan_ref, 5, 2, 'active', $timestamp );
$fault_store = $make_store( $fault_db );
$fault_db->fail_commit   = 'open';
$fault_db->fail_rollback = 'false';
$fault_starts = $fault_db->transaction_start_count;
$unconfirmed  = $fault_store->stage( array( 'scan_ref' => $scan_ref, 'folders' => array( array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => null, 'mount_kind' => null ) ) ) );
source_folder_store_same( 'rollback_unconfirmed', $unconfirmed['reason_code'], 'a failed commit with an unconfirmed rollback reports rollback_unconfirmed' );
source_folder_store_same( 'unavailable', $unconfirmed['state'], 'an unconfirmed rollback is an unavailable outcome' );
source_folder_store_same( $fault_starts + 1, $fault_db->transaction_start_count, 'the unconfirmed commit issued exactly one start' );
source_folder_store_same( 1, $fault_db->rollback_count, 'the unconfirmed commit issued exactly one rollback' );
$fault_db->in_transaction = false;
$refused_after_commit = $fault_store->stage( array( 'scan_ref' => $scan_ref, 'folders' => array( array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => null, 'mount_kind' => null ) ) ) );
source_folder_store_same( 'rollback_unconfirmed', $refused_after_commit['reason_code'], 'after an unconfirmed rollback every operation is refused' );
source_folder_store_same( $fault_starts + 1, $fault_db->transaction_start_count, 'after an unconfirmed rollback no further START TRANSACTION is issued' );

$thrown_db = new Source_Folder_Store_Fake_WPDB();
$thrown_db->seed_source( 5, 2 );
$thrown_db->seed_session( 1, $scan_ref, 5, 2, 'active', $timestamp );
$thrown_store = $make_store( $thrown_db );
$thrown_db->fail_next_write = 'folder_insert';
$thrown_db->fail_rollback   = 'throw';
$thrown = $thrown_store->stage( array( 'scan_ref' => $scan_ref, 'folders' => array( array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => null, 'mount_kind' => null ) ) ) );
source_folder_store_same( 'rollback_unconfirmed', $thrown['reason_code'], 'a mid-operation failure whose rollback throws reports rollback_unconfirmed' );
$thrown_db->in_transaction = false;
$refused_after_throw = $thrown_store->stage( array( 'scan_ref' => $scan_ref, 'folders' => array( array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => null, 'mount_kind' => null ) ) ) );
source_folder_store_same( 'rollback_unconfirmed', $refused_after_throw['reason_code'], 'the instance stays blocked after a throwing rollback' );

$clean_db = new Source_Folder_Store_Fake_WPDB();
$clean_db->seed_source( 5, 2 );
$clean_db->seed_session( 1, $scan_ref, 5, 2, 'active', $timestamp );
$clean_store = $make_store( $clean_db );
$clean_db->fail_next_write = 'folder_insert';
$clean_failure = $clean_store->stage( array( 'scan_ref' => $scan_ref, 'folders' => array( array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => null, 'mount_kind' => null ) ) ) );
source_folder_store_same( 'transient_failure', $clean_failure['reason_code'], 'a mid-operation failure with a confirmed rollback reports its primary failure' );
source_folder_store_same( 0, count( $clean_db->folders ), 'a confirmed rollback removes the uncommitted folder' );

$ambiguous_db = new Source_Folder_Store_Fake_WPDB();
$ambiguous_db->seed_source( 5, 2 );
$ambiguous_db->seed_session( 1, $scan_ref, 5, 2, 'active', $timestamp );
$ambiguous_store = $make_store( $ambiguous_db );
$ambiguous_db->fail_commit = true;
$ambiguous = $ambiguous_store->stage( array( 'scan_ref' => $scan_ref, 'folders' => array( array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => null, 'mount_kind' => null ) ) ) );
source_folder_store_same( 'ok', $ambiguous['state'], 'an ambiguous commit is accepted only through its exact readback' );
source_folder_store_same( 1, $ambiguous['staged_count'], 'the ambiguous commit staged exactly one folder' );

// A staged mount fences its ancestors immediately: a failed scan must not leave an ancestor prunable.
$fence_db = new Source_Folder_Store_Fake_WPDB();
$fence_db->seed_source( 5, 2 );
$fence_db->seed_session( 1, 'scan_v1_fence_one', 5, 2, 'active', $timestamp );
$fence_store = $make_store( $fence_db );
$fence_stage_one = $fence_store->stage(
	array(
		'scan_ref' => 'scan_v1_fence_one',
		'folders'  => array(
			array( 'locator' => 'books/fence', 'parent_locator' => null, 'change_tag' => 'tag-fence-1', 'mount_kind' => null ),
			array( 'locator' => 'books/clean', 'parent_locator' => null, 'change_tag' => 'tag-clean', 'mount_kind' => null ),
		),
	)
);
source_folder_store_same( 'ok', $fence_stage_one['state'], 'the fencing baseline stages' );
$fence_db->sessions[1]['lifecycle_state'] = 'completed';
$fence_db->sessions[1]['active_source_id'] = null;
$fence_db->sessions[1]['completed_at']    = $timestamp;
$fence_promote = $fence_store->promote( array( 'scan_ref' => 'scan_v1_fence_one' ) );
source_folder_store_same( 'ok', $fence_promote['state'], 'the fencing baseline promotes' );
source_folder_store_same( false, $fence_store->should_list( array( 'source_id' => 5, 'locator' => 'books/fence', 'observed_change_tag' => 'tag-fence-1', 'context' => $reliable_context ) ), 'the un-fenced baseline prunes' );
$fence_db->seed_session( 2, 'scan_v1_fence_two', 5, 2, 'active', $timestamp );
$fence_stage_two = $fence_store->stage(
	array(
		'scan_ref' => 'scan_v1_fence_two',
		'folders'  => array(
			array( 'locator' => 'books/fence', 'parent_locator' => null, 'change_tag' => 'tag-fence-1', 'mount_kind' => null ),
			array( 'locator' => 'books/fence/mount', 'parent_locator' => 'books/fence', 'change_tag' => 'tag-mount', 'mount_kind' => 'external' ),
		),
	)
);
source_folder_store_same( 'ok', $fence_stage_two['state'], 'a mount page stages' );
$fence_db->sessions[2]['lifecycle_state'] = 'failed';
$fence_db->sessions[2]['active_source_id'] = null;
$fence_db->sessions[2]['completed_at']    = $timestamp;
source_folder_store_same( 1, $fence_db->folder_by_locator( 5, 'books/fence' )['contains_unreliable_mount'] ?? null, 'the fake sees the fenced ancestor' );
source_folder_store_same( true, $fence_store->should_list( array( 'source_id' => 5, 'locator' => 'books/fence', 'observed_change_tag' => 'tag-fence-1', 'context' => $reliable_context ) ), 'a mount staged by a failed scan still fences its ancestor' );

// Generation drift and an unconfirmed rollback always list.
source_folder_store_same( false, $fence_store->should_list( array( 'source_id' => 5, 'locator' => 'books/clean', 'observed_change_tag' => 'tag-clean', 'context' => $reliable_context ) ), 'the matching baseline prunes' );
$fence_db->sources[5]['configuration_generation'] = 3;
source_folder_store_same( true, $fence_store->should_list( array( 'source_id' => 5, 'locator' => 'books/clean', 'observed_change_tag' => 'tag-clean', 'context' => $reliable_context ) ), 'a folder from an older source generation is listed' );
$fence_db->sources[5]['configuration_generation'] = 2;
$fence_db->seed_session( 3, 'scan_v1_fence_three', 5, 2, 'active', $timestamp );
$fence_db->fail_commit   = 'open';
$fence_db->fail_rollback = 'false';
$fence_fault = $fence_store->stage( array( 'scan_ref' => 'scan_v1_fence_three', 'folders' => array( array( 'locator' => 'books/clean', 'parent_locator' => null, 'change_tag' => 'tag-clean', 'mount_kind' => null ) ) ) );
source_folder_store_same( 'rollback_unconfirmed', $fence_fault['reason_code'], 'the fault stage leaves its rollback unconfirmed' );
$fence_db->in_transaction = false;
source_folder_store_same( true, $fence_store->should_list( array( 'source_id' => 5, 'locator' => 'books/clean', 'observed_change_tag' => 'tag-clean', 'context' => $reliable_context ) ), 'an unconfirmed rollback always lists' );

// A prepared scan cannot overwrite the active scan's staged tags.
$owner_db = new Source_Folder_Store_Fake_WPDB();
$owner_db->seed_source( 5, 2 );
$owner_db->seed_session( 1, 'scan_v1_owner_scan', 5, 2, 'active', $timestamp );
$owner_store = $make_store( $owner_db );
$owner_stage = $owner_store->stage( array( 'scan_ref' => 'scan_v1_owner_scan', 'folders' => array( array( 'locator' => 'books/owned', 'parent_locator' => null, 'change_tag' => 'owner-tag', 'mount_kind' => null ) ) ) );
source_folder_store_same( 'ok', $owner_stage['state'], 'the active scan stages its folder' );
$owner_db->seed_session( 2, 'scan_v1_prepared', 5, 2, 'prepared', $timestamp );
$intruder_stage = $owner_store->stage( array( 'scan_ref' => 'scan_v1_prepared', 'folders' => array( array( 'locator' => 'books/owned', 'parent_locator' => null, 'change_tag' => 'intruder-tag', 'mount_kind' => null ) ) ) );
source_folder_store_same( 'conflict', $intruder_stage['state'], 'a prepared scan cannot stage while another scan owns the source' );
source_folder_store_same( 'scan_not_active', $intruder_stage['reason_code'], 'the prepared scan is refused as not active' );
$owned_row = $owner_db->folder_by_locator( 5, 'books/owned' );
source_folder_store_same( hash( 'sha256', "free-library/source-folder-change-tag/v1\0owner-tag" ), $owned_row['staged_change_tag_fingerprint'], 'the active scan staged tag survives the refused stage' );
source_folder_store_same( 1, (int) $owned_row['staged_scan_id'], 'the active scan staged ownership survives the refused stage' );
$owner_db->sessions[1]['lifecycle_state'] = 'completed';
$owner_db->sessions[1]['active_source_id'] = null;
$owner_db->sessions[1]['completed_at'] = $timestamp;
$owner_promote = $owner_store->promote( array( 'scan_ref' => 'scan_v1_owner_scan' ) );
source_folder_store_same( 'ok', $owner_promote['state'], 'the owning scan promotes its staged tag' );
source_folder_store_same( hash( 'sha256', "free-library/source-folder-change-tag/v1\0owner-tag" ), $owner_db->folder_by_locator( 5, 'books/owned' )['change_tag_fingerprint'], 'the owning scan tag promotes' );

// A new configuration generation resets the promoted tag and mount baseline.
$gen_db = new Source_Folder_Store_Fake_WPDB();
$gen_db->seed_source( 5, 2 );
$gen_db->seed_session( 1, 'scan_v1_gen_two_scan', 5, 2, 'active', $timestamp );
$gen_store = $make_store( $gen_db );
$gen_stage_two = $gen_store->stage( array( 'scan_ref' => 'scan_v1_gen_two_scan', 'folders' => array( array( 'locator' => 'books/gen', 'parent_locator' => null, 'change_tag' => 'gen-tag', 'mount_kind' => null ) ) ) );
source_folder_store_same( 'ok', $gen_stage_two['state'], 'generation two stages' );
$gen_db->sessions[1]['lifecycle_state'] = 'completed';
$gen_db->sessions[1]['active_source_id'] = null;
$gen_db->sessions[1]['completed_at'] = $timestamp;
source_folder_store_same( 'ok', $gen_store->promote( array( 'scan_ref' => 'scan_v1_gen_two_scan' ) )['state'], 'generation two promotes' );
source_folder_store_same( false, $gen_store->should_list( array( 'source_id' => 5, 'locator' => 'books/gen', 'observed_change_tag' => 'gen-tag', 'context' => $reliable_context ) ), 'generation two prunes on its promoted tag' );
$gen_db->sources[5]['configuration_generation'] = 3;
$gen_db->seed_session( 2, 'scan_v1_gen_three', 5, 3, 'active', $timestamp );
$gen_stage_three = $gen_store->stage( array( 'scan_ref' => 'scan_v1_gen_three', 'folders' => array( array( 'locator' => 'books/gen', 'parent_locator' => null, 'change_tag' => 'gen-tag', 'mount_kind' => null ) ) ) );
source_folder_store_same( 'ok', $gen_stage_three['state'], 'generation three stages the same locator and tag' );
$gen_row = $gen_db->folder_by_locator( 5, 'books/gen' );
source_folder_store_same( 3, (int) $gen_row['source_configuration_generation'], 'the staged row belongs to generation three' );
source_folder_store_same( null, $gen_row['change_tag_fingerprint'], 'a new generation resets the promoted tag in the same write' );
$gen_db->sessions[2]['lifecycle_state'] = 'failed';
$gen_db->sessions[2]['active_source_id'] = null;
$gen_db->sessions[2]['completed_at'] = $timestamp;
source_folder_store_same( true, $gen_store->should_list( array( 'source_id' => 5, 'locator' => 'books/gen', 'observed_change_tag' => 'gen-tag', 'context' => $reliable_context ) ), 'a failed generation three scan lists the same observed tag' );

// A vanished shared mount replaced by an ordinary folder at the same locator is not fenced after promotion.
$return_db = new Source_Folder_Store_Fake_WPDB();
$return_db->seed_source( 5, 2 );
$return_db->seed_session( 1, 'scan_v1_return_one', 5, 2, 'active', $timestamp );
$return_store = $make_store( $return_db );
$return_stage = $return_store->stage(
	array(
		'scan_ref' => 'scan_v1_return_one',
		'folders'  => array(
			array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => 'return-root', 'mount_kind' => null ),
			array( 'locator' => 'books/return', 'parent_locator' => 'books', 'change_tag' => 'return-mount', 'mount_kind' => 'shared' ),
		),
	)
);
source_folder_store_same( 'ok', $return_stage['state'], 'the vanished-mount baseline stages' );
$return_db->sessions[1]['lifecycle_state'] = 'completed';
$return_db->sessions[1]['active_source_id'] = null;
$return_db->sessions[1]['completed_at'] = $timestamp;
source_folder_store_same( 'ok', $return_store->promote( array( 'scan_ref' => 'scan_v1_return_one' ) )['state'], 'the vanished-mount baseline promotes' );
source_folder_store_same( 1, $return_db->folder_by_locator( 5, 'books' )['contains_unreliable_mount'], 'the mount fences its ancestor before vanishing' );
source_folder_store_same( 'vanished', $return_store->mark_vanished( array( 'scan_ref' => 'scan_v1_return_one', 'locator' => 'books/return' ) )['folder']['folder_state'], 'the shared mount folder vanishes' );
$return_db->seed_session( 2, 'scan_v1_return_two', 5, 2, 'active', $timestamp );
$return_stage_two = $return_store->stage(
	array(
		'scan_ref' => 'scan_v1_return_two',
		'folders'  => array(
			array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => 'return-root', 'mount_kind' => null ),
			array( 'locator' => 'books/return', 'parent_locator' => 'books', 'change_tag' => 'return-ordinary', 'mount_kind' => null ),
		),
	)
);
source_folder_store_same( 'ok', $return_stage_two['state'], 'the returning ordinary folder stages' );
source_folder_store_same( null, $return_db->folder_by_locator( 5, 'books/return' )['mount_kind'], 'a returning vanished folder takes its mount kind from the returning observation' );
$return_db->sessions[2]['lifecycle_state'] = 'completed';
$return_db->sessions[2]['active_source_id'] = null;
$return_db->sessions[2]['completed_at'] = $timestamp;
source_folder_store_same( 'ok', $return_store->promote( array( 'scan_ref' => 'scan_v1_return_two' ) )['state'], 'the returning folder promotes' );
source_folder_store_same( 0, $return_db->folder_by_locator( 5, 'books/return' )['contains_unreliable_mount'], 'the returning ordinary folder is not fenced' );
source_folder_store_same( 0, $return_db->folder_by_locator( 5, 'books' )['contains_unreliable_mount'], 'the returning ordinary folder leaves its ancestor unfenced' );
source_folder_store_same( false, $return_store->should_list( array( 'source_id' => 5, 'locator' => 'books', 'observed_change_tag' => 'return-root', 'context' => $reliable_context ) ), 'the ancestor prunes after the vanished mount returns as an ordinary folder' );

// Staging and promotion serialise on the source row: a stage committed after a promotion's fence calculation
// cannot be overwritten by that promotion's stale zero.
$lock_db = new Source_Folder_Store_Fake_WPDB();
$lock_db->seed_source( 5, 2 );
$lock_db->seed_session( 1, 'scan_v1_lock_owner', 5, 2, 'active', $timestamp );
$lock_store = $make_store( $lock_db );
$lock_stage_one = $lock_store->stage(
	array(
		'scan_ref' => 'scan_v1_lock_owner',
		'folders'  => array(
			array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => 'lock-root', 'mount_kind' => null ),
			array( 'locator' => 'books/mount', 'parent_locator' => 'books', 'change_tag' => 'lock-mount', 'mount_kind' => 'shared' ),
		),
	)
);
source_folder_store_same( 'ok', $lock_stage_one['state'], 'the serialisation baseline stages' );
$lock_db->sessions[1]['lifecycle_state'] = 'completed';
$lock_db->sessions[1]['active_source_id'] = null;
$lock_db->sessions[1]['completed_at'] = $timestamp;
source_folder_store_same( 'ok', $lock_store->promote( array( 'scan_ref' => 'scan_v1_lock_owner' ) )['state'], 'the serialisation baseline promotes' );
source_folder_store_same( 'vanished', $lock_store->mark_vanished( array( 'scan_ref' => 'scan_v1_lock_owner', 'locator' => 'books/mount' ) )['folder']['folder_state'], 'the serialisation mount vanishes' );
$lock_stage_in_callback = false;
$lock_db->before_flag_write = static function ( int $id, int $target ) use ( &$lock_stage_in_callback, $lock_db ): void {
	if ( 0 !== $target || $lock_stage_in_callback ) {
		return;
	}
	if ( ! $lock_db->source_locked ) {
		// Model scan B's stage committing between A's fence calculation and its write.
		$lock_stage_in_callback = true;
		foreach ( $lock_db->folders as $folder_id => $folder_row ) {
			if ( 'books/mount' === $folder_row['locator_ref'] ) {
				$folder_row['folder_state'] = 'present';
				$folder_row['mount_kind'] = 'shared';
				$folder_row['last_listed_scan_id'] = 99;
				$folder_row['staged_scan_id'] = 99;
				$lock_db->folders[ $folder_id ] = $folder_row;
			}
		}
		$lock_db->folders[ $id ]['contains_unreliable_mount'] = 1;
	}
};
$lock_retry = $lock_store->promote( array( 'scan_ref' => 'scan_v1_lock_owner' ) );
source_folder_store_same( 'ok', $lock_retry['state'], 'the completed scan promotion retry succeeds' );
$lock_db->before_flag_write = null;
if ( ! $lock_stage_in_callback ) {
	$lock_db->seed_session( 2, 'scan_v1_lock_scan_b', 5, 2, 'active', $timestamp );
	$lock_b = $lock_store->stage(
		array(
			'scan_ref' => 'scan_v1_lock_scan_b',
			'folders'  => array(
				array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => 'lock-root', 'mount_kind' => null ),
				array( 'locator' => 'books/mount', 'parent_locator' => 'books', 'change_tag' => 'lock-mount', 'mount_kind' => 'shared' ),
			),
		)
	);
	source_folder_store_same( 'ok', $lock_b['state'], 'scan B stages its new mount after the promotion commits' );
	$lock_recalc = $lock_store->promote( array( 'scan_ref' => 'scan_v1_lock_owner' ) );
	source_folder_store_same( 'ok', $lock_recalc['state'], 'recalculation after scan B stages succeeds' );
}
source_folder_store_same( 1, $lock_db->folder_by_locator( 5, 'books' )['contains_unreliable_mount'], 'a stage after the fence calculation cannot be overwritten by a stale zero' );
source_folder_store_same( true, $lock_store->should_list( array( 'source_id' => 5, 'locator' => 'books', 'observed_change_tag' => 'lock-root', 'context' => $reliable_context ) ), 'the ancestor stays fenced after a staged mount commits' );

// A vanished folder that returns drops its old promoted tag: the same observed tag cannot prune it until
// a completed scan promotes the new tag.
$tag_db = new Source_Folder_Store_Fake_WPDB();
$tag_db->seed_source( 5, 2 );
$tag_db->seed_session( 1, 'scan_v1_tag_owner', 5, 2, 'active', $timestamp );
$tag_store = $make_store( $tag_db );
$tag_stage_one = $tag_store->stage(
	array(
		'scan_ref' => 'scan_v1_tag_owner',
		'folders'  => array(
			array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => 'tag-root', 'mount_kind' => null ),
			array( 'locator' => 'books/returned', 'parent_locator' => 'books', 'change_tag' => 'tag-returned', 'mount_kind' => 'shared' ),
		),
	)
);
source_folder_store_same( 'ok', $tag_stage_one['state'], 'the returning-tag baseline stages' );
$tag_db->sessions[1]['lifecycle_state'] = 'completed';
$tag_db->sessions[1]['active_source_id'] = null;
$tag_db->sessions[1]['completed_at'] = $timestamp;
source_folder_store_same( 'ok', $tag_store->promote( array( 'scan_ref' => 'scan_v1_tag_owner' ) )['state'], 'the returning-tag baseline promotes' );
source_folder_store_same( 'vanished', $tag_store->mark_vanished( array( 'scan_ref' => 'scan_v1_tag_owner', 'locator' => 'books/returned' ) )['folder']['folder_state'], 'the tagged mount folder vanishes' );
$tag_db->seed_session( 2, 'scan_v1_tag_clear', 5, 2, 'active', $timestamp );
source_folder_store_same( 'ok', $tag_store->stage( array( 'scan_ref' => 'scan_v1_tag_clear', 'folders' => array( array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => 'tag-root', 'mount_kind' => null ) ) ) )['state'], 'the post-vanish listing stages' );
$tag_db->sessions[2]['lifecycle_state'] = 'completed';
$tag_db->sessions[2]['active_source_id'] = null;
$tag_db->sessions[2]['completed_at'] = $timestamp;
source_folder_store_same( 'ok', $tag_store->promote( array( 'scan_ref' => 'scan_v1_tag_clear' ) )['state'], 'the post-vanish listing promotes' );
source_folder_store_same( 0, $tag_db->folder_by_locator( 5, 'books/returned' )['contains_unreliable_mount'], 'the vanished mount fence clears before the folder returns' );
$tag_db->seed_session( 3, 'scan_v1_tag_return', 5, 2, 'active', $timestamp );
$tag_return_stage = $tag_store->stage(
	array(
		'scan_ref' => 'scan_v1_tag_return',
		'folders'  => array(
			array( 'locator' => 'books', 'parent_locator' => null, 'change_tag' => 'tag-root', 'mount_kind' => null ),
			array( 'locator' => 'books/returned', 'parent_locator' => 'books', 'change_tag' => 'tag-returned', 'mount_kind' => null ),
		),
	)
);
source_folder_store_same( 'ok', $tag_return_stage['state'], 'the vanished folder returns with no mount and the same tag' );
source_folder_store_same( null, $tag_db->folder_by_locator( 5, 'books/returned' )['change_tag_fingerprint'], 'a returning vanished folder drops its old promoted tag' );
source_folder_store_same( true, $tag_store->should_list( array( 'source_id' => 5, 'locator' => 'books/returned', 'observed_change_tag' => 'tag-returned', 'context' => $reliable_context ) ), 'a returning vanished folder is not pruned on its old tag' );
$tag_db->sessions[3]['lifecycle_state'] = 'completed';
$tag_db->sessions[3]['active_source_id'] = null;
$tag_db->sessions[3]['completed_at'] = $timestamp;
source_folder_store_same( 'ok', $tag_store->promote( array( 'scan_ref' => 'scan_v1_tag_return' ) )['state'], 'the returning folder promotes its new tag' );
source_folder_store_same( false, $tag_store->should_list( array( 'source_id' => 5, 'locator' => 'books/returned', 'observed_change_tag' => 'tag-returned', 'context' => $reliable_context ) ), 'the returning folder prunes again after a completed scan promotes' );

// Lock order for every mutating operation is source row, then session, then folder rows.
$order_db = new Source_Folder_Store_Fake_WPDB();
$order_db->seed_source( 5, 2 );
$order_db->seed_session( 1, 'scan_v1_order_one', 5, 2, 'active', $timestamp );
$order_store = $make_store( $order_db );
$order_stage = $order_store->stage( array( 'scan_ref' => 'scan_v1_order_one', 'folders' => array( array( 'locator' => 'books/order', 'parent_locator' => null, 'change_tag' => 'order-tag', 'mount_kind' => null ) ) ) );
source_folder_store_same( 'ok', $order_stage['state'], 'the lock-order baseline stages' );
source_folder_store_same( 'source', $order_db->lock_order[0] ?? null, 'stage takes the source lock first' );
source_folder_store_same( 0, $order_db->reads_before_source_lock, 'stage reads nothing inside its transaction before the source lock' );
source_folder_store_assert( false !== array_search( 'session', $order_db->lock_order, true ) && array_search( 'source', $order_db->lock_order, true ) < array_search( 'session', $order_db->lock_order, true ), 'stage locks the source row before the session row' );
$order_db->sessions[1]['lifecycle_state'] = 'completed';
$order_db->sessions[1]['active_source_id'] = null;
$order_db->sessions[1]['completed_at'] = $timestamp;
source_folder_store_same( 'ok', $order_store->promote( array( 'scan_ref' => 'scan_v1_order_one' ) )['state'], 'the lock-order baseline promotes' );
source_folder_store_same( 'source', $order_db->lock_order[0] ?? null, 'promote takes the source lock first' );
source_folder_store_same( 0, $order_db->reads_before_source_lock, 'promote reads nothing inside its transaction before the source lock' );
source_folder_store_assert( false !== array_search( 'session', $order_db->lock_order, true ) && array_search( 'source', $order_db->lock_order, true ) < array_search( 'session', $order_db->lock_order, true ), 'promote locks the source row before the session row' );
source_folder_store_same( 'ok', $order_store->mark_vanished( array( 'scan_ref' => 'scan_v1_order_one', 'locator' => 'books/order' ) )['state'], 'the lock-order folder vanishes' );
source_folder_store_same( 'source', $order_db->lock_order[0] ?? null, 'mark_vanished takes the source lock first' );
source_folder_store_same( 0, $order_db->reads_before_source_lock, 'mark_vanished reads nothing inside its transaction before the source lock' );
source_folder_store_assert( false !== array_search( 'session', $order_db->lock_order, true ) && array_search( 'source', $order_db->lock_order, true ) < array_search( 'session', $order_db->lock_order, true ) && array_search( 'session', $order_db->lock_order, true ) < array_search( 'folder', $order_db->lock_order, true ), 'mark_vanished locks source, then session, then folder' );

// mark_vanished is bound to the completed listing that found the folder absent.
$absence_db = new Source_Folder_Store_Fake_WPDB();
$absence_db->seed_source( 5, 2 );
$absence_db->seed_session( 1, 'scan_v1_absence_s', 5, 2, 'active', $timestamp );
$absence_store = $make_store( $absence_db );
source_folder_store_same( 'ok', $absence_store->stage( array( 'scan_ref' => 'scan_v1_absence_s', 'folders' => array( array( 'locator' => 'books/absence', 'parent_locator' => null, 'change_tag' => 'absence-tag', 'mount_kind' => null ) ) ) )['state'], 'the absent-listing scan stages' );
$absence_db->sessions[1]['lifecycle_state'] = 'completed';
$absence_db->sessions[1]['active_source_id'] = null;
$absence_db->sessions[1]['completed_at'] = $timestamp;
source_folder_store_same( 'ok', $absence_store->promote( array( 'scan_ref' => 'scan_v1_absence_s' ) )['state'], 'the absent-listing scan promotes' );
$absence_db->seed_session( 2, 'scan_v1_absence_t', 5, 2, 'active', $timestamp );
source_folder_store_same( 'ok', $absence_store->stage( array( 'scan_ref' => 'scan_v1_absence_t', 'folders' => array( array( 'locator' => 'books/absence', 'parent_locator' => null, 'change_tag' => 'absence-tag-2', 'mount_kind' => null ) ) ) )['state'], 'a later scan stages the folder present' );
$stale_absence = $absence_store->mark_vanished( array( 'scan_ref' => 'scan_v1_absence_s', 'locator' => 'books/absence' ) );
source_folder_store_same( 'conflict', $stale_absence['state'], 'mark_vanished refuses an absence superseded by a later scan' );
source_folder_store_same( 'stale_absence', $stale_absence['reason_code'], 'the superseded absence is stale_absence' );
source_folder_store_same( 'present', $absence_db->folder_by_locator( 5, 'books/absence' )['folder_state'], 'the later present folder row stays present' );

// A failed promotion commit is not a successful promotion, even when no staged rows remained.
$commit_db = new Source_Folder_Store_Fake_WPDB();
$commit_db->seed_source( 5, 2 );
$commit_db->seed_session( 1, 'scan_v1_commit_one', 5, 2, 'active', $timestamp );
$commit_store = $make_store( $commit_db );
$commit_stage = $commit_store->stage( array( 'scan_ref' => 'scan_v1_commit_one', 'folders' => array( array( 'locator' => 'books/commit', 'parent_locator' => null, 'change_tag' => 'commit-tag', 'mount_kind' => 'shared' ) ) ) );
source_folder_store_same( 'ok', $commit_stage['state'], 'the commit-outcome baseline stages' );
$commit_db->sessions[1]['lifecycle_state'] = 'completed';
$commit_db->sessions[1]['active_source_id'] = null;
$commit_db->sessions[1]['completed_at'] = $timestamp;
source_folder_store_same( 'ok', $commit_store->promote( array( 'scan_ref' => 'scan_v1_commit_one' ) )['state'], 'the commit-outcome baseline promotes' );
source_folder_store_same( 'vanished', $commit_store->mark_vanished( array( 'scan_ref' => 'scan_v1_commit_one', 'locator' => 'books/commit' ) )['folder']['folder_state'], 'the commit-outcome mount vanishes' );
$commit_db->fail_commit = 'open';
$commit_failed = $commit_store->promote( array( 'scan_ref' => 'scan_v1_commit_one' ) );
source_folder_store_same( 'unavailable', $commit_failed['state'], 'a failed promotion commit is not reported as ok' );
source_folder_store_same( 'transient_failure', $commit_failed['reason_code'], 'a failed promotion commit with a confirmed rollback reports transient_failure' );
source_folder_store_same( 1, $commit_db->folder_by_locator( 5, 'books/commit' )['contains_unreliable_mount'], 'the rolled-back promotion keeps the fence' );

fwrite( STDOUT, "Stateful source folder store contract tests passed.\n" );

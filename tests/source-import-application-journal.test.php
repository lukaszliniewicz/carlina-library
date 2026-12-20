<?php
/**
 * Acceptance coverage for the protected reviewed-import application journal.
 *
 * This test composes the real review journal and application journal over an
 * explicit WPDB proxy. The proxy delegates the existing review fixture and
 * models application tables, target joins, bindings, and transaction snapshots.
 */
require_once __DIR__ . '/source-import-review-journal.test.php';
require_once __DIR__ . '/../free-library/includes/core/interface-free-library-blob-store.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-blob-store-registry.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-import-application-journal-contract.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-import-application-execution-contract.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-import-application-reconciliation-contract.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-direct-source-admission-contract.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-direct-source-delivery-proof-contract.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-direct-source-delivery-proof-store.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-direct-source-import-application-execution-contract.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-import-application-journal.php';

function source_import_application_journal_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function source_import_application_journal_same( $expected, $actual, string $message ): void {
	source_import_application_journal_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

/**
 * Store-shaped dependency. The application journal may resolve its descriptor,
 * but must never execute a byte operation.
 */
final class Source_Import_Application_Counting_Store implements Free_Library_Blob_Store {
	public $descriptor_calls = 0;
	public $put_calls = 0;
	public $stat_calls = 0;
	public $open_read_calls = 0;
	public $delete_calls = 0;
	public $store_id = 'managed-primary';
	public $change_store_id_on_call = null;

	public function descriptor(): array {
		++$this->descriptor_calls;
		if ( $this->descriptor_calls === $this->change_store_id_on_call ) {
			$this->store_id = 'managed-replaced-during-lock';
		}
		return array(
			'schema_version' => 1,
			'store_id' => $this->store_id,
			'store_kind' => 'local_private',
			'label' => 'Managed private store',
			'capabilities' => array( 'schema_version' => 1, 'values' => array( 'put', 'stat', 'read' ) ),
			'readiness' => array( 'schema_version' => 1, 'state' => 'ready', 'reason_code' => 'accepted', 'configuration_generation' => null, 'checked_at' => '2026-08-28 12:00:00' ),
		);
	}

	public function put( array $request ): array { ++$this->put_calls; throw new RuntimeException( 'put must not be called by application journal' ); }
	public function stat( array $reference ): array { ++$this->stat_calls; throw new RuntimeException( 'stat must not be called by application journal' ); }
	public function open_read( array $reference, array $context ): array { ++$this->open_read_calls; throw new RuntimeException( 'open_read must not be called by application journal' ); }
	public function request_delete( array $reference, array $audit ): array { ++$this->delete_calls; throw new RuntimeException( 'delete must not be called by application journal' ); }
}

/**
 * Explicit WPDB proxy. Review queries are delegated to the existing real
 * review-journal fake; application queries use the rows below.
 */
final class Source_Import_Application_WPDB_Proxy {
	public $last_error = '';
	public $applications = array();
	public $items = array();
	public $versions = array();
	public $bindings = array();
	public $managed_blobs = array();
	public $write_count = 0;
	public $attempted_write_count = 0;
	public $in_transaction = false;
	public $begin_count = 0;
	public $commit_count = 0;
	public $rollback_count = 0;
	public $lock_acquired_count = 0;
	public $lock_released_count = 0;
	public $fail_get_lock = false;
	public $fail_start_transaction = false;
	public $fail_commit = false;
	public $commit_durable = false;
	public $rollback_mode = null;
	public $fail_application_insert = false;
	public $fail_application_read = false;
	public $fail_application_read_after_writes = null;
	public $fail_target_read = false;
	public $fail_binding_read = false;
	public $fail_blob_read = false;
	public $fail_application_update = false;
	public $fail_binding_insert = false;
	public $foreign_transaction = false;
	public $database_numeric_strings = false;
	public $query_log = array();
	public $operation_log = array();

	/** @var Source_Import_Journal_Fake_WPDB */
	private $review_db;
	private $prepared = array();
	private $sequence = 0;
	private $next_application_id = 1;
	private $next_binding_id = 1;
	private $snapshot = null;

	public function __construct( Source_Import_Journal_Fake_WPDB $review_db ) {
		$this->review_db = $review_db;
	}

	public function review_database(): Source_Import_Journal_Fake_WPDB { return $this->review_db; }
	public function suppress_errors( $value = true ) { return false; }

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$key = '__application_proxy_' . ++$this->sequence;
		$this->prepared[ $key ] = array( 'sql' => $query, 'args' => $args, 'delegate' => $this->review_db->prepare( $query, $args ) );
		return $key;
	}

	public function query( $query ) {
		$this->query_log[] = array( 'kind' => 'query', 'query' => $query );
		$this->operation_log[] = array( 'kind' => 'query', 'query' => $query );
		if ( 0 === strpos( $query, 'SAVEPOINT free_library_command_guard_' ) ) {
			if ( $this->fail_start_transaction ) {
				$this->last_error = 'savepoint failure';
				return false;
			}
			return 0;
		}
		if ( 0 === strpos( $query, 'RELEASE SAVEPOINT free_library_command_guard_' ) ) {
			if ( $this->foreign_transaction || $this->in_transaction ) {
				return 0;
			}
			$this->last_error = 'SAVEPOINT does not exist';
			return false;
		}
		if ( 'START TRANSACTION' === $query ) {
			++$this->begin_count;
			if ( $this->foreign_transaction || $this->fail_start_transaction ) {
				$this->last_error = 'transaction start failure';
				return false;
			}
			$this->snapshot = array( $this->applications, $this->bindings, $this->next_application_id, $this->next_binding_id, $this->write_count, $this->attempted_write_count );
			$this->in_transaction = true;
			$this->review_db->query( 'START TRANSACTION' );
			$this->review_db->last_error = '';
			return 0;
		}
		if ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) {
			++$this->rollback_count;
			if ( 'throw' === $this->rollback_mode ) {
				$this->rollback_mode = null;
				throw new RuntimeException( 'rollback transport failure' );
			}
			if ( 'error' === $this->rollback_mode ) {
				$this->rollback_mode = null;
				$this->last_error = 'rollback failed';
				return false;
			}
			if ( 'false' === $this->rollback_mode ) {
				$this->rollback_mode = null;
				return false;
			}
			if ( is_array( $this->snapshot ) ) {
				list( $this->applications, $this->bindings, $this->next_application_id, $this->next_binding_id, $this->write_count, $this->attempted_write_count ) = $this->snapshot;
			}
			$this->snapshot = null;
			$this->in_transaction = false;
			$this->review_db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			$this->review_db->last_error = '';
			return 0;
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
			++$this->commit_count;
			if ( $this->fail_commit ) {
				if ( $this->commit_durable ) {
					$this->snapshot = null;
					$this->in_transaction = false;
					$this->review_db->query( 'COMMIT AND NO CHAIN NO RELEASE' );
					$this->review_db->last_error = '';
					$this->fail_commit = false;
				}
				$this->last_error = 'ambiguous commit';
				return false;
			}
			$this->snapshot = null;
			$this->in_transaction = false;
			$this->review_db->query( 'COMMIT AND NO CHAIN NO RELEASE' );
			$this->review_db->last_error = '';
			return 0;
		}
		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) {
			$this->last_error = 'unprepared query';
			return false;
		}
		$sql = $prepared['sql'];
		$args = $prepared['args'];
		$this->operation_log[] = array( 'kind' => 'prepared_query', 'sql' => $sql );
		if ( false !== strpos( $sql, 'catalogue_asset_bindings' ) && 0 === strpos( $sql, 'INSERT INTO ' ) ) {
			++$this->attempted_write_count;
			if ( $this->fail_binding_insert ) { $this->last_error = 'binding insert failure'; return false; }
			$values = array_values( $args );
			if ( ! in_array( count( $values ), array( 12, 13 ), true ) ) { $this->last_error = 'binding insert arity failure'; return false; }
			$direct = 13 === count( $values );
			$this->bindings[] = array( 'id' => $this->next_binding_id++, 'binding_uuid' => $values[0], 'item_id' => (int) $values[1], 'item_version_id' => (int) $values[2], 'asset_kind' => $values[3], 'source_object_uuid' => $direct ? $values[4] : null, 'managed_blob_uuid' => $direct ? null : $values[4], 'source_configuration_generation' => $direct ? (int) $values[5] : null, 'binding_revision' => (int) $values[ $direct ? 6 : 5 ], 'binding_fingerprint' => $values[ $direct ? 7 : 6 ], 'state' => $values[ $direct ? 8 : 7 ], 'created_by' => (int) $values[ $direct ? 9 : 8 ], 'updated_by' => (int) $values[ $direct ? 10 : 9 ], 'created_at' => $values[ $direct ? 11 : 10 ], 'updated_at' => $values[ $direct ? 12 : 11 ] );
			++$this->write_count;
			return 1;
		}
		if ( false !== strpos( $sql, 'source_import_application' ) && 0 === strpos( $sql, 'UPDATE ' ) ) {
			++$this->attempted_write_count;
			if ( $this->fail_application_update ) { $this->last_error = 'application update failure'; return false; }
			$values = array_values( $args );
			if ( false !== strpos( $sql, 'SET recovery_state = %s, reason_code = %s, updated_at = %s' ) ) {
				$offset = 0;
				$next_recovery = $values[ $offset++ ] ?? null;
				$next_reason = $values[ $offset++ ] ?? null;
				$next_updated = $values[ $offset++ ] ?? null;
				$row_id = isset( $values[ $offset ] ) ? (int) $values[ $offset++ ] : null;
				$previous_state = $values[ $offset++ ] ?? null;
				$previous_revision = isset( $values[ $offset ] ) ? (int) $values[ $offset++ ] : null;
				if ( ! is_string( $next_recovery ) || ! is_string( $next_reason ) || ! is_string( $next_updated ) || null === $row_id || ! is_string( $previous_state ) || null === $previous_revision ) { $this->last_error = 'recovery update arity failure'; return false; }
				foreach ( $this->applications as $id => $row ) {
					if ( $row['id'] !== $row_id || $row['lifecycle_state'] !== $previous_state || $row['revision'] !== $previous_revision ) { continue; }
					if ( null !== $row['managed_blob_uuid'] && $row['managed_blob_uuid'] !== $values[ $offset++ ] ) { continue; }
					if ( null !== $row['binding_uuid'] && $row['binding_uuid'] !== $values[ $offset++ ] ) { continue; }
					if ( $row['recovery_state'] !== $values[ $offset++ ] || null !== $row['reason_code'] || $row['updated_at'] !== $values[ $offset++ ] ) { continue; }
					$row['recovery_state'] = $next_recovery; $row['reason_code'] = $next_reason; $row['updated_at'] = $next_updated; $this->applications[ $id ] = $row; ++$this->write_count; return 1;
				}
				return 0;
			}
			$offset = 0;
			$next_state = $values[ $offset++ ] ?? null;
			$next_revision = isset( $values[ $offset ] ) ? (int) $values[ $offset++ ] : null;
			$next_blob = false !== strpos( $sql, 'managed_blob_uuid = NULL' ) ? null : ( $values[ $offset++ ] ?? null );
			$next_binding = false !== strpos( $sql, 'binding_uuid = NULL' ) ? null : ( $values[ $offset++ ] ?? null );
			$next_updated = $values[ $offset++ ] ?? null;
			$next_blob_ready = false !== strpos( $sql, 'blob_ready_at = NULL' ) ? null : ( $values[ $offset++ ] ?? null );
			$next_applied = false !== strpos( $sql, 'applied_at = NULL' ) ? null : ( $values[ $offset++ ] ?? null );
			$next_recovery = $values[ $offset++ ] ?? null;
			$row_id = isset( $values[ $offset ] ) ? (int) $values[ $offset++ ] : null;
			$previous_state = $values[ $offset++ ] ?? null;
			$previous_revision = isset( $values[ $offset ] ) ? (int) $values[ $offset++ ] : null;
			if ( ! is_string( $next_state ) || null === $next_revision || ! is_string( $next_updated ) || ! is_string( $next_recovery ) || null === $row_id || ! is_string( $previous_state ) || null === $previous_revision ) { $this->last_error = 'application update arity failure'; return false; }
			foreach ( $this->applications as $id => $row ) {
				if ( $row['id'] === $row_id && $row['lifecycle_state'] === $previous_state && $row['revision'] === $previous_revision ) {
					if ( null !== $row['managed_blob_uuid'] && $row['managed_blob_uuid'] !== $values[ $offset++ ] ) { continue; }
					if ( null !== $row['binding_uuid'] && $row['binding_uuid'] !== $values[ $offset++ ] ) { continue; }
					if ( $row['recovery_state'] !== $values[ $offset++ ] || ( null !== $row['reason_code'] && $row['reason_code'] !== $values[ $offset++ ] ) ) { continue; }
					$row['lifecycle_state'] = $next_state; $row['revision'] = $next_revision; $row['managed_blob_uuid'] = $next_blob; $row['binding_uuid'] = $next_binding; $row['updated_at'] = $next_updated; $row['blob_ready_at'] = $next_blob_ready; $row['applied_at'] = $next_applied; $row['recovery_state'] = $next_recovery; $row['reason_code'] = null; $this->applications[ $id ] = $row; ++$this->write_count; return 1;
				}
			}
			return 0;
		}
		if ( false === strpos( $sql, 'source_import_application' ) ) {
			$result = $this->review_db->query( $prepared['delegate'] );
			$this->last_error = $this->review_db->last_error;
			return $result;
		}
		++$this->attempted_write_count;
		if ( $this->fail_application_insert ) {
			$this->last_error = 'application insert failure';
			return false;
		}
		$values = array_values( $args );
		if ( ! in_array( count( $values ), array( 14, 17 ), true ) ) {
			$this->last_error = 'application insert arity failure';
			return false;
		}
		$direct = 14 === count( $values );
		$row = array(
			'id' => $this->next_application_id++,
			'application_uuid' => $values[0], 'application_fingerprint' => $values[1], 'review_id' => (int) $values[2], 'review_entry_id' => (int) $values[3],
			'target_item_id' => (int) $values[4], 'target_item_version_id' => (int) $values[5], 'actor_id' => (int) $values[6], 'strategy' => $values[7],
			'blob_store_alias' => $direct ? null : $values[8], 'store_kind' => $direct ? null : $values[9], 'store_identity_fingerprint' => $direct ? null : $values[10], 'lifecycle_state' => $values[ $direct ? 8 : 11 ],
			'revision' => (int) $values[ $direct ? 9 : 12 ], 'managed_blob_uuid' => null, 'binding_uuid' => null, 'recovery_state' => $values[ $direct ? 10 : 13 ], 'reason_code' => null,
			'created_at' => $values[ $direct ? 11 : 14 ], 'updated_at' => $values[ $direct ? 12 : 15 ], 'prepared_at' => $values[ $direct ? 13 : 16 ], 'blob_ready_at' => null, 'applied_at' => null,
		);
		$this->applications[ $row['id'] ] = $row;
		++$this->write_count;
		return 1;
	}

	public function get_var( $query ) {
		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) {
			$this->last_error = 'unprepared variable query';
			return null;
		}
		$result = $this->review_db->get_var( $prepared['delegate'] );
		$this->operation_log[] = array( 'kind' => 'get_var', 'sql' => $prepared['sql'] );
		$this->last_error = $this->review_db->last_error;
		if ( false !== strpos( $prepared['sql'], 'GET_LOCK' ) ) {
			if ( $this->fail_get_lock ) { return 0; }
			++$this->lock_acquired_count;
			return 1;
		}
		if ( false !== strpos( $prepared['sql'], 'RELEASE_LOCK' ) ) {
			++$this->lock_released_count;
			return 1;
		}
		return $result;
	}

	public function get_row( $query, $format = 'ARRAY_A' ) {
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			$this->last_error = '';
			return array( 'Code' => 1305 );
		}
		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) {
			$this->last_error = 'unprepared row query';
			return false;
		}
		$sql = $prepared['sql'];
		$args = $prepared['args'];
		if ( false !== strpos( $sql, 'source_import_application' ) ) {
			if ( $this->fail_application_read || ( is_int( $this->fail_application_read_after_writes ) && $this->write_count >= $this->fail_application_read_after_writes ) ) {
				$this->last_error = 'application read failure';
				return false;
			}
			$needle = (string) $args[0];
			foreach ( $this->applications as $row ) {
				$match = false !== strpos( $sql, 'application_fingerprint = %s' ) ? $row['application_fingerprint'] === $needle : $row['application_uuid'] === $needle;
				if ( $match ) { return $this->application_select( $row ); }
			}
			return null;
		}
		if ( false !== strpos( $sql, 'FROM wp_free_library_items' ) ) {
			if ( $this->fail_target_read ) {
				$this->last_error = 'target read failure';
				return false;
			}
			$item_id = (int) $args[0];
			$version_id = (int) $args[1];
			if ( ! isset( $this->items[ $item_id ], $this->versions[ $version_id ] ) || $this->versions[ $version_id ]['item_id'] !== $item_id ) { return null; }
			$item = $this->items[ $item_id];
			$version = $this->versions[ $version_id];
			return array( 'item_id' => $item_id, 'lms_mode' => $item['lms_mode'], 'extra_data' => $item['extra_data'], 'version_id' => $version_id, 'version_item_id' => $version['item_id'] );
		}
		if ( false !== strpos( $sql, 'source_import_reviews' ) && false !== strpos( $sql, 'WHERE id = %d' ) ) {
			$row = $this->review_db->reviews[ (int) $args[0] ] ?? null;
			if ( ! is_array( $row ) ) { return null; }
			return false !== strpos( $sql, 'SELECT review_uuid, scan_ref' )
				? array( 'review_uuid' => $row['review_uuid'], 'scan_ref' => $row['scan_ref'] )
				: array( 'id' => $row['id'], 'review_uuid' => $row['review_uuid'] );
		}
		if ( false !== strpos( $sql, 'source_import_entries' ) && false !== strpos( $sql, 'WHERE id = %d' ) ) {
			foreach ( $this->review_db->review_entries as $row ) {
				if ( $row['id'] === (int) $args[0] && $row['review_id'] === (int) $args[1] ) {
					return false !== strpos( $sql, 'SELECT entry_fingerprint' )
						? array( 'entry_fingerprint' => $row['entry_fingerprint'] )
						: array( 'id' => $row['id'], 'review_id' => $row['review_id'], 'entry_fingerprint' => $row['entry_fingerprint'], 'disposition' => $row['disposition'], 'import_strategy' => $row['import_strategy'] );
				}
			}
			return null;
		}
		$result = $this->review_db->get_row( $prepared['delegate'], $format );
		$this->last_error = $this->review_db->last_error;
		return $result;
	}

	public function get_results( $query, $format = 'ARRAY_A' ) {
		$prepared = $this->prepared[ $query ] ?? null;
		if ( ! is_array( $prepared ) ) {
			$this->last_error = 'unprepared result query';
			return false;
		}
		$sql = $prepared['sql'];
		$args = $prepared['args'];
		if ( false !== strpos( $sql, 'catalogue_asset_bindings' ) ) {
			if ( $this->fail_binding_read ) {
				$this->last_error = 'binding read failure';
				return false;
			}
			$version_id = (int) $args[0];
			$rows = array_values( array_filter( $this->bindings, static function ( $row ) use ( $version_id ) { return $row['item_version_id'] === $version_id; } ) );
			usort( $rows, static function ( $left, $right ) { return $left['id'] <=> $right['id']; } );
			return array_slice( $rows, 0, 2 );
		}
		if ( false !== strpos( $sql, 'managed_blobs' ) ) {
			if ( $this->fail_blob_read ) { $this->last_error = 'blob read failure'; return false; }
			if ( false !== strpos( $sql, 'WHERE blob_uuid = %s' ) ) {
				$rows = array_values( array_filter( $this->managed_blobs, static function ( $row ) use ( $args ) { return $row['blob_uuid'] === (string) $args[0]; } ) );
			} else {
				$rows = array_values( array_filter( $this->managed_blobs, static function ( $row ) use ( $args ) { return $row['store_kind'] === (string) $args[0] && $row['store_ref_fingerprint'] === (string) $args[1] && $row['object_ref_fingerprint'] === (string) $args[2] && $row['lifecycle_state'] === (string) $args[3]; } ) );
			}
			if ( false === strpos( $sql, 'SELECT id,' ) ) {
				$rows = array_map( static function ( $row ) { return array( 'blob_uuid' => $row['blob_uuid'], 'store_kind' => $row['store_kind'], 'store_ref_fingerprint' => $row['store_ref_fingerprint'], 'object_ref_fingerprint' => $row['object_ref_fingerprint'], 'integrity_algorithm' => $row['integrity_algorithm'], 'integrity_fingerprint' => $row['integrity_fingerprint'], 'lifecycle_state' => $row['lifecycle_state'] ); }, $rows );
			}
			return array_slice( $rows, 0, 2 );
		}
		$result = $this->review_db->get_results( $prepared['delegate'], $format );
		$this->last_error = $this->review_db->last_error;
		return $result;
	}

	private function application_select( array $row ): array {
		$selected = array( 'id' => $row['id'], 'application_uuid' => $row['application_uuid'], 'application_fingerprint' => $row['application_fingerprint'], 'review_id' => $row['review_id'], 'review_entry_id' => $row['review_entry_id'], 'target_item_id' => $row['target_item_id'], 'target_item_version_id' => $row['target_item_version_id'], 'actor_id' => $row['actor_id'], 'strategy' => $row['strategy'], 'blob_store_alias' => $row['blob_store_alias'], 'store_kind' => $row['store_kind'], 'store_identity_fingerprint' => $row['store_identity_fingerprint'], 'lifecycle_state' => $row['lifecycle_state'], 'revision' => $row['revision'], 'managed_blob_uuid' => $row['managed_blob_uuid'], 'binding_uuid' => $row['binding_uuid'], 'recovery_state' => $row['recovery_state'], 'reason_code' => $row['reason_code'], 'created_at' => $row['created_at'], 'updated_at' => $row['updated_at'], 'prepared_at' => $row['prepared_at'], 'blob_ready_at' => $row['blob_ready_at'], 'applied_at' => $row['applied_at'] );
		if ( $this->database_numeric_strings ) {
			foreach ( array( 'id', 'review_id', 'review_entry_id', 'target_item_id', 'target_item_version_id', 'actor_id', 'revision' ) as $integer_key ) {
				$selected[ $integer_key ] = (string) $selected[ $integer_key ];
			}
		}
		return $selected;
	}
}

function source_import_application_policy( int $actor, array $target, array $mode = array() ): array {
	$allowed = ! isset( $mode['allowed'] ) || true === $mode['allowed'];
	$item_id = $target['item']['id'] ?? $target['item_id'] ?? null;
	$version_id = $target['version']['id'] ?? $target['item_version_id'] ?? null;
	$projection_kind = $target['projection_kind'] ?? 'standalone';
	$decision = array( 'schema_version' => 1, 'allowed' => $allowed, 'operation' => Free_Library_Catalogue_Import_Policy_Contract::OPERATION, 'subject' => array( 'kind' => 'item_version', 'item_id' => $mode['item_id'] ?? $item_id, 'item_version_id' => $mode['item_version_id'] ?? $version_id ), 'principal' => array( 'kind' => 'wp_user', 'user_id' => $mode['principal'] ?? $actor ), 'factors' => array( 'projection_kind' => $mode['projection_kind'] ?? $projection_kind, 'policy_fingerprint' => str_repeat( '0', 64 ) ), 'reason' => array( 'code' => $allowed ? 'allowed' : 'denied' ), 'credential' => array( 'kind' => 'none' ), 'cache' => array( 'cacheable' => false ), 'authority' => Free_Library_Catalogue_Import_Policy_Contract::AUTHORITY );
	if ( ! empty( $mode['malformed'] ) ) { $decision['factors']['policy_fingerprint'] = str_repeat( 'f', 64 ); return $decision; }
	$decision['factors']['policy_fingerprint'] = Free_Library_Catalogue_Import_Policy_Contract::policy_fingerprint( $decision );
	return $decision;
}

/** @return array<string,mixed> */
function source_import_application_fixture( array $options = array() ): array {
	$review_fixture = source_import_journal_fixture( array( array( 'import_strategy' => $options['review_strategy'] ?? 'copy_to_managed_blob' ) ) );
	$proxy = new Source_Import_Application_WPDB_Proxy( $review_fixture['db'] );
	$projection = 'linked' === ( $options['projection'] ?? null ) ? 'linked' : 'standalone';
	$target_item_id = 'linked' === $projection ? 13 : 10;
	$target_version_id = 'linked' === $projection ? 23 : 20;
	$proxy->items[ $target_item_id ] = 'linked' === $projection
		? array( 'id' => $target_item_id, 'lms_mode' => 1, 'extra_data' => json_encode( array( 'lms_course_id' => 7, 'lms_sync_mode' => 'linked', 'lms_entity_type' => 'course' ) ) )
		: array( 'id' => $target_item_id, 'lms_mode' => null, 'extra_data' => null );
	$proxy->versions[ $target_version_id ] = array( 'id' => $target_version_id, 'item_id' => $target_item_id );
	$ready = true;
	$review = source_import_journal_new( $proxy, $ready, array( '48484848-4848-4484-8484-484848484848' ) );
	$review_result = $review->create( source_import_journal_intent( $review_fixture['scan_ref'], $review_fixture['entries'], $review_fixture['policy'] ) );
	source_import_application_journal_same( 'ok', $review_result['state'], 'real review authority fixture is created' );
	$entry = $review_result['review']['entries'][0] ?? $review_fixture['entries'][0];
	$store = new Source_Import_Application_Counting_Store();
	$proxy->managed_blobs[] = array(
		'id' => 1,
		'blob_uuid' => '56565656-5656-4565-8565-565656565656',
		'store_kind' => 'local_private',
		'store_ref_fingerprint' => hash( 'sha256', 'managed-primary' ),
		'object_ref_fingerprint' => '',
		'integrity_algorithm' => 'sha256',
		'integrity_fingerprint' => str_repeat( 'b', 64 ),
		'size_bytes' => 123,
		'lifecycle_state' => 'available',
		'revision' => 2,
	);
	$registry = new Free_Library_Blob_Store_Registry( array( 'primary' => $store ) );
	$policy_mode = $options['policy_mode'] ?? array();
	$policy = $options['policy'] ?? static function ( $actor, $target ) use ( $policy_mode ): array { return source_import_application_policy( (int) $actor, $target, $policy_mode ); };
	$uuids = array( '49494949-4949-4494-8494-494949494949', '57575757-5757-4575-8575-575757575757' );
	$application = new Free_Library_Source_Import_Application_Journal( $proxy, 'wp_', static function (): array { return source_import_journal_ready_report(); }, $review, $registry, $policy, static function () use ( &$uuids ): string { return array_shift( $uuids ) ?? '58585858-5858-4585-8585-585858585858'; }, static function (): string { return '2026-08-28 12:00:00'; } );
	$intent = array( 'schema_version' => 1, 'review_ref' => $review_result['review']['review_ref'], 'review_revision' => 1, 'entry_fingerprint' => $entry['entry_fingerprint'], 'target_item_id' => $target_item_id, 'target_item_version_id' => $target_version_id, 'strategy' => 'copy_to_managed_blob', 'blob_store_alias' => 'primary', 'actor' => 9 );
	$proxy->managed_blobs[0]['object_ref_fingerprint'] = Free_Library_Source_Import_Application_Contract::intent_fingerprint( $intent );
	$blob_ref = array( 'schema_version' => 1, 'blob_id' => '56565656-5656-4565-8565-565656565656', 'store_kind' => 'local_private', 'integrity' => array( 'algorithm' => 'sha256', 'fingerprint' => str_repeat( 'b', 64 ) ), 'lifecycle_state' => 'available' );
	return array( 'proxy' => $proxy, 'review' => $review, 'review_result' => $review_result, 'application' => $application, 'intent' => $intent, 'store' => $store, 'entry' => $entry, 'review_fixture' => $review_fixture, 'blob_ref' => $blob_ref );
}

function source_import_application_result_keys( $value, array &$keys ): void {
	if ( ! is_array( $value ) ) { return; }
	foreach ( $value as $key => $child ) { $keys[] = (string) $key; source_import_application_result_keys( $child, $keys ); }
}

function source_import_application_assert_redacted( array $result, string $message ): void {
	$keys = array();
	source_import_application_result_keys( $result, $keys );
	foreach ( array( 'id', 'actor', 'actor_id', 'review', 'review_id', 'review_entry_id', 'target', 'target_item_id', 'target_item_version_id', 'alias', 'blob_store_alias', 'store', 'store_kind', 'store_identity_fingerprint', 'policy', 'principal', 'binding', 'binding_uuid', 'managed_blob_uuid', 'path', 'locator', 'digest', 'content_fingerprint', 'diagnostic' ) as $forbidden ) {
		source_import_application_journal_assert( ! in_array( $forbidden, $keys, true ), $message . ' omits forbidden ' . $forbidden );
	}
}

/* Constructor identity and pure malformed gates. */
$guard = new Source_Import_Journal_Guard_WPDB();
$guard_ready = true;
$guard_review = source_import_journal_new( $guard, $guard_ready, array() );
$guard_store = new Free_Library_Blob_Store_Registry( array( 'primary' => new Source_Import_Application_Counting_Store() ) );
$constructor_rejected = false;
try {
	new Free_Library_Source_Import_Application_Journal( new Source_Import_Journal_Guard_WPDB(), 'wp_', static function (): array { return source_import_journal_ready_report(); }, $guard_review, $guard_store, static function (): array { return array(); } );
} catch ( InvalidArgumentException $exception ) { $constructor_rejected = true; }
source_import_application_journal_assert( $constructor_rejected, 'constructor rejects a review journal on a different WPDB connection' );

$fixture = source_import_application_fixture();
$application = $fixture['application'];
$proxy = $fixture['proxy'];
$intent = $fixture['intent'];
$store = $fixture['store'];
$proxy->operation_log = array();
$invalid = $application->prepare( array(), 9 );
source_import_application_journal_same( 'invalid_request', $invalid['reason_code'], 'invalid intent fails before SQL' );
$before_queries = count( $proxy->query_log );
$actor_mismatch = $application->prepare( $intent, 8 );
source_import_application_journal_same( 'forbidden', $actor_mismatch['reason_code'], 'wrong actor fails before SQL' );
source_import_application_journal_same( $before_queries, count( $proxy->query_log ), 'wrong actor does not query SQL' );
$direct = $intent;
$direct['strategy'] = 'bind_source_object';
$direct['blob_store_alias'] = null;
$direct_result = $application->prepare( $direct, 9 );
source_import_application_journal_same( 'unsupported', $direct_result['reason_code'], 'direct binding is deferred before SQL' );
$unknown_alias = $intent;
$unknown_alias['blob_store_alias'] = 'missing';
source_import_application_journal_same( 'not_ready', $application->prepare( $unknown_alias, 9 )['reason_code'], 'unregistered store alias fails before SQL' );

/* Direct source applications retain the same journal but do not resolve a blob
 * store. Their complete local-mount admission is explicit trusted composition
 * input, and the probe authority is the only place a locator can appear. */
$direct_fixture = source_import_application_fixture( array( 'review_strategy' => 'bind_source_object' ) );
$direct_proof_store = new Free_Library_Direct_Source_Delivery_Proof_Store( $direct_fixture['proxy'], 'wp_', static function (): array { return source_import_journal_ready_report(); }, static function (): string { return '2026-08-28 12:00:00'; } );
$mismatched_proof_store_rejected = false;
try {
	new Free_Library_Source_Import_Application_Journal(
		$direct_fixture['proxy'],
		'wp_',
		static function (): array { return source_import_journal_ready_report(); },
		$direct_fixture['review'],
		new Free_Library_Blob_Store_Registry( array( 'primary' => $direct_fixture['store'] ) ),
		static function ( $actor, $target ): array { return source_import_application_policy( (int) $actor, $target ); },
		null,
		null,
		new Free_Library_Direct_Source_Delivery_Proof_Store( new Source_Import_Journal_Guard_WPDB(), 'wp_' )
	);
} catch ( InvalidArgumentException $exception ) {
	$mismatched_proof_store_rejected = true;
}
source_import_application_journal_assert( $mismatched_proof_store_rejected, 'direct proof store must share the application journal database identity' );
$direct_uuids = array( '69696969-6969-4969-8969-696969696969', '79797979-7979-4979-8979-797979797979' );
$direct_application = new Free_Library_Source_Import_Application_Journal( $direct_fixture['proxy'], 'wp_', static function (): array { return source_import_journal_ready_report(); }, $direct_fixture['review'], new Free_Library_Blob_Store_Registry( array( 'primary' => $direct_fixture['store'] ) ), static function ( $actor, $target ): array { return source_import_application_policy( (int) $actor, $target ); }, static function () use ( &$direct_uuids ): string { return array_shift( $direct_uuids ); }, static function (): string { return '2026-08-28 12:00:00'; }, $direct_proof_store );
$direct_intent = array( 'schema_version' => 1, 'review_ref' => $direct_fixture['review_result']['review']['review_ref'], 'review_revision' => 1, 'entry_fingerprint' => $direct_fixture['entry']['entry_fingerprint'], 'target_item_id' => 10, 'target_item_version_id' => 20, 'strategy' => 'bind_source_object', 'blob_store_alias' => null, 'actor' => 9 );
$direct_admission = Free_Library_Direct_Source_Admission_Contract::materialize_admission( array( 'schema_version' => 1, 'source_uuid' => $direct_fixture['review_fixture']['source_uuid'], 'source_type' => 'local_mount', 'source_configuration_generation' => 1, 'ownership_model' => 'externally_owned', 'retention_responsibility' => 'operator_retained', 'read_only' => true, 'direct_delivery' => true, 'library_delete_authority' => false ) );
source_import_application_journal_assert( is_array( $direct_admission ), 'direct fixture materializes one complete c6a admission' );
$direct_prepare_command = array( 'schema_version' => 1, 'intent' => $direct_intent, 'admission' => $direct_admission );
$direct_prepared = $direct_application->prepare_direct( $direct_prepare_command, 9 );
source_import_application_journal_same( 'ok', $direct_prepared['state'], 'direct application prepares through the single journal' );
source_import_application_journal_same( 'prepared', $direct_prepared['application']['lifecycle_state'], 'direct application starts at prepared r1' );
source_import_application_journal_same( null, $direct_fixture['proxy']->applications[1]['blob_store_alias'], 'direct application persists a null blob-store alias' );
source_import_application_journal_same( null, $direct_fixture['proxy']->applications[1]['store_kind'], 'direct application persists a null store kind' );
source_import_application_journal_same( null, $direct_fixture['proxy']->applications[1]['store_identity_fingerprint'], 'direct application persists no store identity' );
source_import_application_journal_same( 0, $direct_fixture['store']->put_calls + $direct_fixture['store']->stat_calls + $direct_fixture['store']->open_read_calls + $direct_fixture['store']->delete_calls, 'direct preparation never calls a blob provider' );
$direct_probe = $direct_application->load_direct_probe_authority( array( 'schema_version' => 1, 'application_ref' => $direct_prepared['application']['application_ref'], 'expected_revision' => 1, 'admission' => $direct_admission ), 9 );
source_import_application_journal_same( 'ok', $direct_probe['state'], 'direct application loads a short-lived trusted probe authority' );
source_import_application_journal_same( $direct_admission['source_uuid'], $direct_probe['authority']['source_uuid'], 'direct probe retains exact reviewed source identity' );
source_import_application_journal_assert( Free_Library_Direct_Source_Admission_Contract::valid_uuid( $direct_probe['authority']['source_object_id'] ), 'direct probe returns only the reviewed source object UUID' );
source_import_application_journal_same( false, $direct_fixture['proxy']->in_transaction, 'direct probe commits before returning its protected locator' );
source_import_application_journal_same( 'not_found', $direct_application->load_direct_probe_authority( array( 'schema_version' => 1, 'application_ref' => $direct_prepared['application']['application_ref'], 'expected_revision' => 1, 'admission' => $direct_admission ), 8 )['reason_code'], 'direct probe coalesces actor mismatch to not-found' );
$direct_receipt = array( 'schema_version' => 1, 'application_ref' => $direct_prepared['application']['application_ref'], 'expected_revision' => 1, 'source_uuid' => $direct_probe['authority']['source_uuid'], 'source_object_id' => $direct_probe['authority']['source_object_id'], 'source_configuration_generation' => $direct_probe['authority']['source_configuration_generation'], 'source_object_observation_revision' => $direct_probe['authority']['source_object_observation_revision'], 'expected_size_bytes' => $direct_probe['authority']['expected_size_bytes'], 'expected_etag_fingerprint' => $direct_probe['authority']['expected_etag_fingerprint'], 'admission' => $direct_admission );
$direct_bad_receipt = $direct_receipt;
$direct_bad_receipt['expected_size_bytes']++;
source_import_application_journal_same( 'conflict', $direct_application->finalize_direct_binding( $direct_bad_receipt, 9 )['reason_code'], 'direct finalization rejects a changed probe size before mutation' );
source_import_application_journal_same( 'prepared', $direct_fixture['proxy']->applications[1]['lifecycle_state'], 'rejected direct receipt leaves the prepared checkpoint unchanged' );
$direct_finalize = $direct_application->finalize_direct_binding( $direct_receipt, 9 );
source_import_application_journal_same( 'transient_failure', $direct_finalize['reason_code'], 'an unavailable proof persistence relation aborts direct finalization' );
source_import_application_journal_same( 'prepared', $direct_fixture['proxy']->applications[1]['lifecycle_state'], 'proof failure rolls the direct application back to prepared' );
source_import_application_journal_same( 0, count( $direct_fixture['proxy']->bindings ), 'proof failure leaves no partial direct binding' );
$direct_replay_binding = Free_Library_Catalogue_Asset_Binding_Contract::materialize_binding(
	array(
		'schema_version'                  => 1,
		'binding_id'                      => '89898989-8989-4989-8989-898989898989',
		'binding_revision'                => 1,
		'item_id'                         => 10,
		'item_version_id'                 => 20,
		'asset_kind'                      => 'source_object',
		'source_object_id'                => $direct_probe['authority']['source_object_id'],
		'managed_blob_id'                 => null,
		'source_configuration_generation' => $direct_probe['authority']['source_configuration_generation'],
		'state'                           => 'active',
	)
);
source_import_application_journal_assert( is_array( $direct_replay_binding ), 'direct replay fixture materializes a canonical source-object binding' );
$direct_fixture['proxy']->bindings[] = array(
	'id'                              => 1,
	'binding_uuid'                    => $direct_replay_binding['binding_id'],
	'item_id'                         => $direct_replay_binding['item_id'],
	'item_version_id'                 => $direct_replay_binding['item_version_id'],
	'asset_kind'                      => $direct_replay_binding['asset_kind'],
	'source_object_uuid'              => $direct_replay_binding['source_object_id'],
	'managed_blob_uuid'               => null,
	'source_configuration_generation' => $direct_replay_binding['source_configuration_generation'],
	'binding_revision'                => $direct_replay_binding['binding_revision'],
	'binding_fingerprint'             => $direct_replay_binding['binding_fingerprint'],
	'state'                           => $direct_replay_binding['state'],
	'created_by'                      => 9,
	'updated_by'                      => 9,
	'created_at'                      => '2026-08-28 12:00:00',
	'updated_at'                      => '2026-08-28 12:00:00',
);
$direct_fixture['proxy']->applications[1]['lifecycle_state'] = 'applied';
$direct_fixture['proxy']->applications[1]['revision']        = 2;
$direct_fixture['proxy']->applications[1]['binding_uuid']    = $direct_replay_binding['binding_id'];
$direct_fixture['proxy']->applications[1]['applied_at']      = '2026-08-28 12:00:00';
$direct_replay_probe = $direct_application->load_direct_probe_authority(
	array( 'schema_version' => 1, 'application_ref' => $direct_prepared['application']['application_ref'], 'expected_revision' => 1, 'admission' => $direct_admission ),
	9
);
source_import_application_journal_assert( 'ok' !== $direct_replay_probe['state'], 'an applied direct operation without an authenticated atomic proof fails closed' );
source_import_application_journal_assert( 'ok' !== $direct_application->prepare_direct( $direct_prepare_command, 9 )['state'], 'applied prepare replay also refuses an unauthenticated proof relation' );
source_import_application_journal_same( 1, count( $direct_fixture['proxy']->bindings ), 'failed applied replay never creates or replaces binding state' );

/* Real authority happy path and exact fingerprint replay. */
$prepared = $application->prepare( $intent, 9 );
source_import_application_journal_same( 'ok', $prepared['state'], 'managed-copy application is prepared' );
source_import_application_journal_assert( Free_Library_Source_Import_Application_Journal_Contract::valid_result( $prepared ), 'prepared result validates against journal contract' );
source_import_application_journal_assert( 1 === count( $proxy->applications ), 'one application row is persisted' );
source_import_application_journal_assert( $store->descriptor_calls > 0, 'store descriptor is resolved' );
source_import_application_journal_same( 0, $store->put_calls + $store->stat_calls + $store->open_read_calls + $store->delete_calls, 'application prepare performs no blob byte operation' );
source_import_application_assert_redacted( $prepared, 'prepared result' );
source_import_application_journal_same( false, $proxy->in_transaction, 'successful prepare leaves no transaction' );
$lock_index = $start_index = $insert_index = $commit_index = null;
foreach ( $proxy->operation_log as $index => $operation ) {
	if ( 'get_var' === $operation['kind'] && false !== strpos( $operation['sql'], 'GET_LOCK' ) && null === $lock_index ) { $lock_index = $index; }
	if ( 'query' === $operation['kind'] && 'START TRANSACTION' === $operation['query'] && null === $start_index ) { $start_index = $index; }
	if ( 'prepared_query' === $operation['kind'] && false !== strpos( $operation['sql'], 'INSERT INTO wp_free_library_source_import_application' ) && null === $insert_index ) { $insert_index = $index; }
	if ( 'query' === $operation['kind'] && 'COMMIT AND NO CHAIN NO RELEASE' === $operation['query'] && null === $commit_index ) { $commit_index = $index; }
}
source_import_application_journal_assert( is_int( $lock_index ) && is_int( $start_index ) && is_int( $insert_index ) && is_int( $commit_index ) && $lock_index < $start_index && $start_index < $insert_index && $insert_index < $commit_index, 'lock, transaction, insert, and commit ordering is explicit' );
$application_ref = $prepared['application']['application_ref'];
$row_before_replay = $proxy->applications[1];
$proxy->database_numeric_strings = true;
$replay = $application->prepare( $intent, 9 );
source_import_application_journal_same( 'ok', $replay['state'], 'exact fingerprint replay accepts WPDB numeric strings' );
source_import_application_journal_same( 1, count( $proxy->applications ), 'exact fingerprint replay inserts no row' );
source_import_application_journal_same( $row_before_replay, $proxy->applications[1], 'exact fingerprint replay leaves timestamps and row unchanged' );
$linked_fixture = source_import_application_fixture( array( 'projection' => 'linked' ) );
$linked_result = $linked_fixture['application']->prepare( $linked_fixture['intent'], 9 );
source_import_application_journal_same( 'ok', $linked_result['state'], 'linked projection remains an allowed target' );

/* Read paths are actor-bound, revision-bound, and read-only. */
$inspect = $application->inspect( array( 'schema_version' => 1, 'application_ref' => $application_ref ), 9 );
source_import_application_journal_same( 'ok', $inspect['state'], 'inspect re-proves current application' );
source_import_application_assert_redacted( $inspect, 'inspect result' );
$resume = $application->resume( array( 'schema_version' => 1, 'application_ref' => $application_ref, 'expected_revision' => 1 ), 9 );
source_import_application_journal_same( 'ok', $resume['state'], 'resume accepts exact revision' );
source_import_application_journal_same( 'not_found', $application->inspect( array( 'schema_version' => 1, 'application_ref' => $application_ref ), 8 )['reason_code'], 'inspect coalesces actor mismatch to not-found' );
source_import_application_journal_same( 'conflict', $application->resume( array( 'schema_version' => 1, 'application_ref' => $application_ref, 'expected_revision' => 2 ), 9 )['reason_code'], 'resume rejects unexpected revision' );
$rows_after_read = $proxy->applications;
source_import_application_journal_same( $rows_after_read, $proxy->applications, 'inspect and resume never mutate rows' );

/* Review, target, projection, policy, and binding authority failures. */
$missing_review = $fixture['intent'];
$missing_review['review_ref'] = 'import_review_v1_99999999-9999-4999-8999-999999999999';
source_import_application_journal_same( 'not_found', $application->prepare( $missing_review, 9 )['reason_code'], 'missing review fails closed' );
$target_missing = $fixture['intent'];
$target_missing['target_item_id'] = 99;
$target_missing['target_item_version_id'] = 99;
source_import_application_journal_same( 'not_found', $application->prepare( $target_missing, 9 )['reason_code'], 'missing item/version target is not found' );
$version_mismatch = $fixture['intent'];
$version_mismatch['target_item_version_id'] = 999;
source_import_application_journal_same( 'not_found', $application->prepare( $version_mismatch, 9 )['reason_code'], 'version not belonging to target item is not found' );
$strategy_mismatch = source_import_application_fixture( array( 'review_strategy' => 'bind_source_object' ) );
source_import_application_journal_same( 'conflict', $strategy_mismatch['application']->prepare( $strategy_mismatch['intent'], 9 )['reason_code'], 'intact review strategy mismatch conflicts' );
$malformed_review = source_import_application_fixture();
$malformed_review['proxy']->review_database()->review_entries[1]['import_strategy'] = 'bind_source_object';
source_import_application_journal_same( 'transient_failure', $malformed_review['application']->prepare( $malformed_review['intent'], 9 )['reason_code'], 'corrupt review strategy snapshot is unavailable' );
$proxy->items[11] = array( 'id' => 11, 'lms_mode' => 1, 'extra_data' => json_encode( array( 'lms_course_id' => 7, 'lms_sync_mode' => 'owned', 'lms_entity_type' => 'course' ) ) );
$proxy->versions[21] = array( 'id' => 21, 'item_id' => 11 );
$owned = $fixture['intent'];
$owned['target_item_id'] = 11;
$owned['target_item_version_id'] = 21;
source_import_application_journal_same( 'forbidden', $application->prepare( $owned, 9 )['reason_code'], 'LMS-owned projection is denied before application write' );
$proxy->items[12] = array( 'id' => 12, 'lms_mode' => null, 'extra_data' => json_encode( array( 'lms_course_id' => 'bad', 'lms_sync_mode' => 'linked', 'lms_entity_type' => 'course' ) ) );
$proxy->versions[22] = array( 'id' => 22, 'item_id' => 12 );
$ambiguous = $fixture['intent'];
$ambiguous['target_item_id'] = 12;
$ambiguous['target_item_version_id'] = 22;
source_import_application_journal_same( 'forbidden', $application->prepare( $ambiguous, 9 )['reason_code'], 'ambiguous LMS marker is denied before application write' );
$proxy->bindings[] = array( 'id' => 1, 'binding_uuid' => '51515151-5151-4515-8515-515151515151', 'item_id' => 10, 'item_version_id' => 20, 'asset_kind' => 'managed_blob', 'source_object_uuid' => null, 'managed_blob_uuid' => '52525252-5252-4525-8525-525252525252', 'source_configuration_generation' => null, 'binding_revision' => 1, 'binding_fingerprint' => str_repeat( 'a', 64 ), 'state' => 'active', 'created_by' => 9, 'updated_by' => 9, 'created_at' => '2026-08-28 12:00:00', 'updated_at' => '2026-08-28 12:00:00' );
source_import_application_journal_same( 'conflict', $application->prepare( $intent, 9 )['reason_code'], 'existing canonical binding blocks a second application' );
array_pop( $proxy->bindings );
$malformed_binding = source_import_application_fixture();
$malformed_binding['proxy']->bindings[] = array( 'id' => 1, 'item_id' => 10, 'item_version_id' => 20, 'binding_uuid' => 'not-a-uuid' );
source_import_application_journal_same( 'transient_failure', $malformed_binding['application']->prepare( $malformed_binding['intent'], 9 )['reason_code'], 'malformed binding relation is unavailable' );
$duplicate_binding = source_import_application_fixture();
$duplicate_binding['proxy']->bindings[] = array( 'id' => 1, 'item_id' => 10, 'item_version_id' => 20, 'binding_uuid' => '51515151-5151-4515-8515-515151515151' );
$duplicate_binding['proxy']->bindings[] = array( 'id' => 2, 'item_id' => 10, 'item_version_id' => 20, 'binding_uuid' => '52525252-5252-4525-8525-525252525252' );
source_import_application_journal_same( 'transient_failure', $duplicate_binding['application']->prepare( $duplicate_binding['intent'], 9 )['reason_code'], 'duplicate binding relation is unavailable' );
$wrong_item_binding = source_import_application_fixture();
$wrong_item_binding['proxy']->bindings[] = array( 'id' => 1, 'binding_uuid' => '51515151-5151-4515-8515-515151515151', 'item_id' => 99, 'item_version_id' => 20, 'asset_kind' => 'managed_blob', 'source_object_uuid' => null, 'managed_blob_uuid' => '52525252-5252-4525-8525-525252525252', 'source_configuration_generation' => null, 'binding_revision' => 1, 'binding_fingerprint' => str_repeat( 'a', 64 ), 'state' => 'active', 'created_by' => 9, 'updated_by' => 9, 'created_at' => '2026-08-28 12:00:00', 'updated_at' => '2026-08-28 12:00:00' );
source_import_application_journal_same( 'transient_failure', $wrong_item_binding['application']->prepare( $wrong_item_binding['intent'], 9 )['reason_code'], 'binding with a mismatched item relation is unavailable' );

$policy_fixture = source_import_application_fixture( array( 'policy_mode' => array( 'allowed' => false ) ) );
source_import_application_journal_same( 'forbidden', $policy_fixture['application']->prepare( $policy_fixture['intent'], 9 )['reason_code'], 'policy deny is preserved' );
$policy_fixture = source_import_application_fixture( array( 'policy_mode' => array( 'principal' => 8 ) ) );
source_import_application_journal_same( 'transient_failure', $policy_fixture['application']->prepare( $policy_fixture['intent'], 9 )['reason_code'], 'wrong policy principal fails closed' );
$policy_fixture = source_import_application_fixture( array( 'policy_mode' => array( 'item_id' => 99 ) ) );
source_import_application_journal_same( 'transient_failure', $policy_fixture['application']->prepare( $policy_fixture['intent'], 9 )['reason_code'], 'wrong policy subject fails closed' );
$policy_fixture = source_import_application_fixture( array( 'policy_mode' => array( 'projection_kind' => 'linked' ) ) );
source_import_application_journal_same( 'transient_failure', $policy_fixture['application']->prepare( $policy_fixture['intent'], 9 )['reason_code'], 'wrong policy projection fails closed' );
$policy_fixture = source_import_application_fixture( array( 'policy_mode' => array( 'malformed' => true ) ) );
source_import_application_journal_same( 'transient_failure', $policy_fixture['application']->prepare( $policy_fixture['intent'], 9 )['reason_code'], 'malformed policy fails closed' );
$throwing_fixture = source_import_application_fixture();
$throwing_app = new Free_Library_Source_Import_Application_Journal( $throwing_fixture['proxy'], 'wp_', static function (): array { return source_import_journal_ready_report(); }, $throwing_fixture['review'], new Free_Library_Blob_Store_Registry( array( 'primary' => $throwing_fixture['store'] ) ), static function (): array { throw new RuntimeException( 'policy failure' ); }, static function (): string { return '53535353-5353-4553-8553-535353535353'; }, static function (): string { return '2026-08-28 12:00:00'; } );
source_import_application_journal_same( 'transient_failure', $throwing_app->prepare( $throwing_fixture['intent'], 9 )['reason_code'], 'throwing policy fails closed' );

/* Caller-owned transactions are rejected without implicit commit or write. */
$foreign = source_import_application_fixture();
$foreign_begin_count = $foreign['proxy']->begin_count;
$foreign_commit_count = $foreign['proxy']->commit_count;
$foreign_rollback_count = $foreign['proxy']->rollback_count;
$foreign['proxy']->foreign_transaction = true;
$foreign_result = $foreign['application']->prepare( $foreign['intent'], 9 );
source_import_application_journal_same( 'transient_failure', $foreign_result['reason_code'], 'pre-existing caller transaction is rejected' );
source_import_application_journal_same( 0, count( $foreign['proxy']->applications ), 'rejected caller transaction has no write' );
source_import_application_journal_same( $foreign_begin_count, $foreign['proxy']->begin_count, 'rejected caller transaction starts no replacement transaction' );
source_import_application_journal_same( $foreign_commit_count, $foreign['proxy']->commit_count, 'rejected caller transaction has no implicit commit' );
source_import_application_journal_same( $foreign_rollback_count, $foreign['proxy']->rollback_count, 'rejected caller transaction has no implicit rollback' );
$foreign_read = source_import_application_fixture();
$foreign_read_result = $foreign_read['application']->prepare( $foreign_read['intent'], 9 );
$foreign_read['proxy']->foreign_transaction = true;
$foreign_read_counts = array( $foreign_read['proxy']->begin_count, $foreign_read['proxy']->commit_count, $foreign_read['proxy']->rollback_count );
$foreign_inspect = $foreign_read['application']->inspect( array( 'schema_version' => 1, 'application_ref' => $foreign_read_result['application']['application_ref'] ), 9 );
$foreign_resume = $foreign_read['application']->resume( array( 'schema_version' => 1, 'application_ref' => $foreign_read_result['application']['application_ref'], 'expected_revision' => 1 ), 9 );
source_import_application_journal_same( 'unavailable', $foreign_inspect['state'], 'inspect rejects a caller-owned transaction' );
source_import_application_journal_same( 'unavailable', $foreign_resume['state'], 'resume rejects a caller-owned transaction' );
source_import_application_journal_same( $foreign_read_counts, array( $foreign_read['proxy']->begin_count, $foreign_read['proxy']->commit_count, $foreign_read['proxy']->rollback_count ), 'read rejection neither replaces nor closes the caller transaction' );

/* The store descriptor is reproved after advisory-lock acquisition. */
$store_race = source_import_application_fixture();
$store_race_begin = $store_race['proxy']->begin_count;
$store_race['store']->change_store_id_on_call = $store_race['store']->descriptor_calls + 2;
source_import_application_journal_same( 'conflict', $store_race['application']->prepare( $store_race['intent'], 9 )['reason_code'], 'store identity changing while the advisory lock is acquired conflicts before SQL' );
source_import_application_journal_same( $store_race_begin, $store_race['proxy']->begin_count, 'prepare store race starts no application transaction' );
$store_read_race = source_import_application_fixture();
$store_read_race_result = $store_read_race['application']->prepare( $store_read_race['intent'], 9 );
$store_read_race_begin = $store_read_race['proxy']->begin_count;
$store_read_race['store']->change_store_id_on_call = $store_read_race['store']->descriptor_calls + 2;
source_import_application_journal_same( 'conflict', $store_read_race['application']->inspect( array( 'schema_version' => 1, 'application_ref' => $store_read_race_result['application']['application_ref'] ), 9 )['reason_code'], 'inspect rejects store identity changing while the lock is acquired' );
source_import_application_journal_same( $store_read_race_begin, $store_read_race['proxy']->begin_count, 'inspect store race starts no application transaction' );

/* Insert/readback and commit failures. */
$insert_failure = source_import_application_fixture();
$insert_failure['proxy']->fail_application_insert = true;
source_import_application_journal_same( 'transient_failure', $insert_failure['application']->prepare( $insert_failure['intent'], 9 )['reason_code'], 'insert failure is unavailable' );
source_import_application_journal_same( 0, count( $insert_failure['proxy']->applications ), 'insert failure rolls back row' );
$commit_failure = source_import_application_fixture();
$commit_failure['proxy']->fail_commit = true;
source_import_application_journal_same( 'unavailable', $commit_failure['application']->prepare( $commit_failure['intent'], 9 )['state'], 'non-durable commit failure is unavailable' );
source_import_application_journal_same( 0, count( $commit_failure['proxy']->applications ), 'non-durable commit failure has no row' );
$durable = source_import_application_fixture();
$durable['proxy']->fail_commit = true;
$durable['proxy']->commit_durable = true;
$durable_result = $durable['application']->prepare( $durable['intent'], 9 );
source_import_application_journal_same( 'ok', $durable_result['state'], 'durable ambiguous commit is accepted only after full replay proof' );
source_import_application_journal_same( 1, count( $durable['proxy']->applications ), 'durable ambiguous commit has one row' );

/* Store identity and authority drift are read-only failures. */
$drift = source_import_application_fixture();
$drift_result = $drift['application']->prepare( $drift['intent'], 9 );
$drift['store']->store_id = 'managed-replaced';
source_import_application_journal_same( 'conflict', $drift['application']->inspect( array( 'schema_version' => 1, 'application_ref' => $drift_result['application']['application_ref'] ), 9 )['reason_code'], 'store identity drift is conflict' );
$drift_rows = $drift['proxy']->applications;
source_import_application_journal_same( $drift_rows, $drift['proxy']->applications, 'store drift inspection is read-only' );
$binding_drift = source_import_application_fixture();
$binding_drift_result = $binding_drift['application']->prepare( $binding_drift['intent'], 9 );
$binding_drift['proxy']->bindings[] = array( 'id' => 1, 'binding_uuid' => '51515151-5151-4515-8515-515151515151', 'item_id' => 10, 'item_version_id' => 20, 'asset_kind' => 'managed_blob', 'source_object_uuid' => null, 'managed_blob_uuid' => '52525252-5252-4525-8525-525252525252', 'source_configuration_generation' => null, 'binding_revision' => 1, 'binding_fingerprint' => str_repeat( 'a', 64 ), 'state' => 'active', 'created_by' => 9, 'updated_by' => 9, 'created_at' => '2026-08-28 12:00:00', 'updated_at' => '2026-08-28 12:00:00' );
source_import_application_journal_same( 'conflict', $binding_drift['application']->inspect( array( 'schema_version' => 1, 'application_ref' => $binding_drift_result['application']['application_ref'] ), 9 )['reason_code'], 'binding appearing after preparation is conflict' );
$review_drift = source_import_application_fixture();
$review_drift_result = $review_drift['application']->prepare( $review_drift['intent'], 9 );
$review_drift['proxy']->review_database()->reviews[1]['created_by'] = 8;
source_import_application_journal_same( 'transient_failure', $review_drift['application']->inspect( array( 'schema_version' => 1, 'application_ref' => $review_drift_result['application']['application_ref'] ), 9 )['reason_code'], 'corrupt review ownership is unavailable' );
$source_drift = source_import_application_fixture();
$source_drift_result = $source_drift['application']->prepare( $source_drift['intent'], 9 );
$source_drift['proxy']->review_database()->sources[0]['configuration_generation'] = 2;
source_import_application_journal_same( 'conflict', $source_drift['application']->inspect( array( 'schema_version' => 1, 'application_ref' => $source_drift_result['application']['application_ref'] ), 9 )['reason_code'], 'source generation drift is conflict' );
$read_fail = source_import_application_fixture();
$read_fail_result = $read_fail['application']->prepare( $read_fail['intent'], 9 );
$read_fail['proxy']->fail_application_read = true;
source_import_application_journal_same( 'transient_failure', $read_fail['application']->inspect( array( 'schema_version' => 1, 'application_ref' => $read_fail_result['application']['application_ref'] ), 9 )['reason_code'], 'application read failure is unavailable' );

/* Internal lifecycle: all byte/provider work remains outside the journal. */
$lifecycle = source_import_application_fixture();
$prepared_lifecycle = $lifecycle['application']->prepare( $lifecycle['intent'], 9 );
$lifecycle_ref = $prepared_lifecycle['application']['application_ref'];
$begin_command = array( 'schema_version' => 1, 'application_ref' => $lifecycle_ref, 'expected_revision' => 1 );
source_import_application_journal_same( $begin_command, Free_Library_Source_Import_Application_Execution_Contract::validate_begin_copy( $begin_command ), 'begin-copy contract accepts the exact internal command' );
source_import_application_journal_same( 'not_found', $lifecycle['application']->begin_copy( $begin_command, 8 )['reason_code'], 'another actor cannot observe a prepared lifecycle application' );
$begin_operation_count = count( $lifecycle['proxy']->operation_log );
$copying = $lifecycle['application']->begin_copy( $begin_command, 9 );
source_import_application_journal_same( 'ok', $copying['state'], 'prepared application advances to copying' );
source_import_application_journal_same( 2, $copying['application']['revision'], 'copying transition increments revision exactly once' );
source_import_application_journal_same( 'copying', $copying['application']['lifecycle_state'], 'copying transition has finite lifecycle state' );
$begin_update_sql = null;
foreach ( array_slice( $lifecycle['proxy']->operation_log, $begin_operation_count ) as $operation ) {
	if ( 'prepared_query' === ( $operation['kind'] ?? null ) && is_string( $operation['sql'] ?? null ) && 0 === strpos( $operation['sql'], 'UPDATE wp_free_library_source_import_application SET ' ) ) {
		$begin_update_sql = $operation['sql'];
		break;
	}
}
source_import_application_journal_assert( is_string( $begin_update_sql ) && false !== strpos( $begin_update_sql, 'managed_blob_uuid = NULL' ) && false !== strpos( $begin_update_sql, 'binding_uuid = NULL' ) && false !== strpos( $begin_update_sql, 'blob_ready_at = NULL' ) && false !== strpos( $begin_update_sql, 'applied_at = NULL' ), 'copying transition writes SQL NULL for every absent nullable value' );
source_import_application_journal_same( 'ok', $lifecycle['application']->begin_copy( $begin_command, 9 )['state'], 'exact begin-copy replay is a zero-write success' );
source_import_application_journal_same( 'not_found', $lifecycle['application']->inspect( array( 'schema_version' => 1, 'application_ref' => $lifecycle_ref ), 8 )['reason_code'], 'copying application remains private to its actor' );
source_import_application_journal_same( 'copying', $lifecycle['application']->inspect( array( 'schema_version' => 1, 'application_ref' => $lifecycle_ref ), 9 )['application']['lifecycle_state'], 'the owner receives a finite copying descriptor' );
$authority_commits = $lifecycle['proxy']->commit_count;
$copy_authority = $lifecycle['application']->load_copy_authority( array( 'schema_version' => 1, 'application_ref' => $lifecycle_ref, 'expected_revision' => 2 ), 9 );
source_import_application_journal_same( 'ok', $copy_authority['state'], 'copying authority loads only after full transactional reproof' );
source_import_application_journal_same( $lifecycle['review_fixture']['scan_ref'], $copy_authority['authority']['scan_ref'], 'copy authority derives the protected scan reference from the stored review' );
source_import_application_journal_same( $lifecycle['entry']['entry_fingerprint'], $copy_authority['authority']['entry_fingerprint'], 'copy authority derives the exact selected entry' );
source_import_application_journal_same( $lifecycle['blob_ref'], $copy_authority['authority']['managed_blob_ref'], 'copy authority recovers an exact already-published application blob' );
source_import_application_journal_assert( $copy_authority['authority']['store'] === $lifecycle['store'], 'copy authority retains only the current registry-resolved store object' );
source_import_application_journal_same( false, $lifecycle['proxy']->in_transaction, 'copy authority commits before returning protected source/store authority' );
source_import_application_journal_same( $authority_commits + 1, $lifecycle['proxy']->commit_count, 'copy authority owns one short transaction' );
source_import_application_journal_same( 'not_found', $lifecycle['application']->load_copy_authority( array( 'schema_version' => 1, 'application_ref' => $lifecycle_ref, 'expected_revision' => 2 ), 8 )['reason_code'], 'copy authority coalesces actor mismatch to not-found' );
source_import_application_journal_same( 'conflict', $lifecycle['application']->load_copy_authority( array( 'schema_version' => 1, 'application_ref' => $lifecycle_ref, 'expected_revision' => 3 ), 9 )['reason_code'], 'copy authority rejects stale or future revisions' );

/* The application fingerprint remains a private durable recovery key after a
 * successful provider publication. Current source drift must block ordinary
 * authority and transitions without making that exact blob undiscoverable. */
$copy_recovery = source_import_application_fixture();
$copy_recovery_prepared = $copy_recovery['application']->prepare( $copy_recovery['intent'], 9 );
$copy_recovery_ref = $copy_recovery_prepared['application']['application_ref'];
source_import_application_journal_same( 'ok', $copy_recovery['application']->begin_copy( array( 'schema_version' => 1, 'application_ref' => $copy_recovery_ref, 'expected_revision' => 1 ), 9 )['state'], 'recovery fixture enters copying' );
$copy_recovery['proxy']->review_database()->sources[0]['configuration_generation'] = 2;
$copy_recovery_authority = $copy_recovery['application']->load_copy_authority( array( 'schema_version' => 1, 'application_ref' => $copy_recovery_ref, 'expected_revision' => 2 ), 9 );
source_import_application_journal_same( 'recovery_required', $copy_recovery_authority['state'], 'application-keyed blob survives current source-generation drift' );
source_import_application_journal_same( 'conflict', $copy_recovery_authority['reason_code'], 'source-generation drift remains a conflict' );
source_import_application_journal_same( array( 'application', 'stat_probe', 'managed_blob_ref' ), array_keys( $copy_recovery_authority['authority'] ), 'recovery authority is narrowly scoped' );
source_import_application_journal_same( $copy_recovery['blob_ref'], $copy_recovery_authority['authority']['managed_blob_ref'], 'recovery authority returns only the exact durable blob relation' );
source_import_application_journal_assert( $copy_recovery_authority['authority']['stat_probe'] instanceof Free_Library_Managed_Blob_Stat_Probe, 'recovery authority exposes only an opaque stat probe' );
source_import_application_journal_assert( ! method_exists( $copy_recovery_authority['authority']['stat_probe'], 'put' ) && ! method_exists( $copy_recovery_authority['authority']['stat_probe'], 'open_read' ) && ! method_exists( $copy_recovery_authority['authority']['stat_probe'], 'request_delete' ), 'recovery authority exposes no provider write, read, or delete method' );
source_import_application_journal_same( false, $copy_recovery['proxy']->in_transaction, 'recovery authority commits its read-only transaction before returning' );
source_import_application_journal_same( 0, $copy_recovery['store']->put_calls + $copy_recovery['store']->stat_calls + $copy_recovery['store']->open_read_calls + $copy_recovery['store']->delete_calls, 'recovery authority performs no provider operation' );
$blob_command = array( 'schema_version' => 1, 'application_ref' => $lifecycle_ref, 'expected_revision' => 2, 'managed_blob_ref' => $lifecycle['blob_ref'] );
source_import_application_journal_same( $blob_command, Free_Library_Source_Import_Application_Execution_Contract::validate_record_blob_ready( $blob_command ), 'blob-ready contract accepts exact available managed-blob evidence' );
$blob_ready = $lifecycle['application']->record_blob_ready( $blob_command, 9 );
source_import_application_journal_same( 'ok', $blob_ready['state'], 'copying application records the exact available managed blob' );
source_import_application_journal_same( 'blob_ready', $blob_ready['application']['lifecycle_state'], 'blob-ready state is recorded' );
source_import_application_journal_same( 3, $blob_ready['application']['revision'], 'blob-ready transition increments revision exactly once' );
source_import_application_journal_same( 'ok', $lifecycle['application']->record_blob_ready( $blob_command, 9 )['state'], 'exact blob-ready replay is a zero-write success' );
$blob_ready_authority = $lifecycle['application']->load_copy_authority( array( 'schema_version' => 1, 'application_ref' => $lifecycle_ref, 'expected_revision' => 3 ), 9 );
source_import_application_journal_same( 'ok', $blob_ready_authority['state'], 'blob-ready authority remains resumable without provider mutation' );
source_import_application_journal_same( $lifecycle['blob_ref'], $blob_ready_authority['authority']['managed_blob_ref'], 'blob-ready authority authenticates its exact managed blob' );
$finalize_command = array( 'schema_version' => 1, 'application_ref' => $lifecycle_ref, 'expected_revision' => 3, 'managed_blob_ref' => $lifecycle['blob_ref'] );
$applied = $lifecycle['application']->finalize_binding( $finalize_command, 9 );
source_import_application_journal_same( 'ok', $applied['state'], 'blob-ready application atomically finalizes a canonical binding' );
source_import_application_journal_same( 'applied', $applied['application']['lifecycle_state'], 'applied state is recorded' );
source_import_application_journal_same( 4, $applied['application']['revision'], 'applied transition increments revision exactly once' );
source_import_application_journal_same( 1, count( $lifecycle['proxy']->bindings ), 'finalization creates exactly one binding' );
source_import_application_journal_same( 'managed_blob', $lifecycle['proxy']->bindings[0]['asset_kind'], 'finalization binds the managed blob only' );
source_import_application_journal_same( $lifecycle['blob_ref']['blob_id'], $lifecycle['proxy']->bindings[0]['managed_blob_uuid'], 'finalization keeps the exact managed blob relation' );
source_import_application_journal_same( 'ok', $lifecycle['application']->finalize_binding( $finalize_command, 9 )['state'], 'exact applied replay rechecks and returns the canonical terminal state' );
$applied_authority = $lifecycle['application']->load_copy_authority( array( 'schema_version' => 1, 'application_ref' => $lifecycle_ref, 'expected_revision' => 4 ), 9 );
source_import_application_journal_same( 'ok', $applied_authority['state'], 'applied authority reauthenticates the canonical binding for exact replay' );
source_import_application_journal_same( $lifecycle['blob_ref'], $applied_authority['authority']['managed_blob_ref'], 'applied authority retains the exact bound blob' );
source_import_application_journal_same( 'applied', $lifecycle['application']->inspect( array( 'schema_version' => 1, 'application_ref' => $lifecycle_ref ), 9 )['application']['lifecycle_state'], 'the owner can inspect an exactly authenticated applied operation' );
source_import_application_journal_same( 'applied', $lifecycle['application']->prepare( $lifecycle['intent'], 9 )['application']['lifecycle_state'], 'exact prepare replay returns the authenticated applied operation without a write' );
source_import_application_journal_same( 'not_found', $lifecycle['application']->inspect( array( 'schema_version' => 1, 'application_ref' => $lifecycle_ref ), 8 )['reason_code'], 'applied state remains private to another actor' );
source_import_application_journal_same( 0, $lifecycle['store']->put_calls + $lifecycle['store']->stat_calls + $lifecycle['store']->open_read_calls + $lifecycle['store']->delete_calls, 'lifecycle journal never performs byte or provider operations' );

$tampered_applied = source_import_application_fixture();
$tampered_prepared = $tampered_applied['application']->prepare( $tampered_applied['intent'], 9 );
$tampered_ref = $tampered_prepared['application']['application_ref'];
source_import_application_journal_same( 'ok', $tampered_applied['application']->begin_copy( array( 'schema_version' => 1, 'application_ref' => $tampered_ref, 'expected_revision' => 1 ), 9 )['state'], 'binding-tamper fixture reaches copying' );
source_import_application_journal_same( 'ok', $tampered_applied['application']->record_blob_ready( array( 'schema_version' => 1, 'application_ref' => $tampered_ref, 'expected_revision' => 2, 'managed_blob_ref' => $tampered_applied['blob_ref'] ), 9 )['state'], 'binding-tamper fixture reaches blob-ready' );
$tampered_finalize = array( 'schema_version' => 1, 'application_ref' => $tampered_ref, 'expected_revision' => 3, 'managed_blob_ref' => $tampered_applied['blob_ref'] );
source_import_application_journal_same( 'ok', $tampered_applied['application']->finalize_binding( $tampered_finalize, 9 )['state'], 'binding-tamper fixture reaches applied' );
$tampered_applied['proxy']->bindings[0]['binding_fingerprint'] = str_repeat( 'd', 64 );
source_import_application_journal_same( 'conflict', $tampered_applied['application']->inspect( array( 'schema_version' => 1, 'application_ref' => $tampered_ref ), 9 )['reason_code'], 'applied inspection rejects a noncanonical binding fingerprint' );
source_import_application_journal_same( 'conflict', $tampered_applied['application']->finalize_binding( $tampered_finalize, 9 )['reason_code'], 'applied replay rejects a noncanonical binding fingerprint' );
source_import_application_journal_same( 'conflict', $tampered_applied['application']->prepare( $tampered_applied['intent'], 9 )['reason_code'], 'prepare replay rejects a noncanonical applied binding fingerprint' );

/* Lifecycle faults, ownership checks, and binding races remain write-safe. */
$bad_blob = source_import_application_fixture();
$bad_blob_prepared = $bad_blob['application']->prepare( $bad_blob['intent'], 9 );
$bad_blob_ref = $bad_blob_prepared['application']['application_ref'];
source_import_application_journal_same( 'ok', $bad_blob['application']->begin_copy( array( 'schema_version' => 1, 'application_ref' => $bad_blob_ref, 'expected_revision' => 1 ), 9 )['state'], 'bad-blob fixture reaches copying' );
$bad_blob['proxy']->managed_blobs[0]['store_ref_fingerprint'] = hash( 'sha256', 'other-store' );
$bad_blob_result = $bad_blob['application']->record_blob_ready( array( 'schema_version' => 1, 'application_ref' => $bad_blob_ref, 'expected_revision' => 2, 'managed_blob_ref' => $bad_blob['blob_ref'] ), 9 );
source_import_application_journal_same( 'conflict', $bad_blob_result['reason_code'], 'blob ownership relation mismatch fails closed' );
source_import_application_journal_same( 'copying', $bad_blob['proxy']->applications[1]['lifecycle_state'], 'blob ownership mismatch leaves copying checkpoint intact' );

$wrong_blob_application = source_import_application_fixture();
$wrong_blob_application_prepared = $wrong_blob_application['application']->prepare( $wrong_blob_application['intent'], 9 );
$wrong_blob_application_ref = $wrong_blob_application_prepared['application']['application_ref'];
source_import_application_journal_same( 'ok', $wrong_blob_application['application']->begin_copy( array( 'schema_version' => 1, 'application_ref' => $wrong_blob_application_ref, 'expected_revision' => 1 ), 9 )['state'], 'wrong-application blob fixture reaches copying' );
$wrong_blob_application['proxy']->managed_blobs[0]['object_ref_fingerprint'] = str_repeat( 'd', 64 );
source_import_application_journal_same( 'conflict', $wrong_blob_application['application']->record_blob_ready( array( 'schema_version' => 1, 'application_ref' => $wrong_blob_application_ref, 'expected_revision' => 2, 'managed_blob_ref' => $wrong_blob_application['blob_ref'] ), 9 )['reason_code'], 'a blob published for another application cannot become this application checkpoint' );
source_import_application_journal_same( 'copying', $wrong_blob_application['proxy']->applications[1]['lifecycle_state'], 'wrong-application blob evidence leaves copying checkpoint intact' );

$blob_fault = source_import_application_fixture();
$blob_fault_prepared = $blob_fault['application']->prepare( $blob_fault['intent'], 9 );
$blob_fault_ref = $blob_fault_prepared['application']['application_ref'];
source_import_application_journal_same( 'ok', $blob_fault['application']->begin_copy( array( 'schema_version' => 1, 'application_ref' => $blob_fault_ref, 'expected_revision' => 1 ), 9 )['state'], 'blob-read fault fixture reaches copying' );
$blob_fault['proxy']->fail_blob_read = true;
source_import_application_journal_same( 'transient_failure', $blob_fault['application']->record_blob_ready( array( 'schema_version' => 1, 'application_ref' => $blob_fault_ref, 'expected_revision' => 2, 'managed_blob_ref' => $blob_fault['blob_ref'] ), 9 )['reason_code'], 'managed-blob database read failure is unavailable' );
source_import_application_journal_same( 'copying', $blob_fault['proxy']->applications[1]['lifecycle_state'], 'managed-blob read failure has no lifecycle write' );

$binding_fault = source_import_application_fixture();
$binding_fault_prepared = $binding_fault['application']->prepare( $binding_fault['intent'], 9 );
$binding_fault_ref = $binding_fault_prepared['application']['application_ref'];
source_import_application_journal_same( 'ok', $binding_fault['application']->begin_copy( array( 'schema_version' => 1, 'application_ref' => $binding_fault_ref, 'expected_revision' => 1 ), 9 )['state'], 'binding-fault fixture reaches copying' );
source_import_application_journal_same( 'ok', $binding_fault['application']->record_blob_ready( array( 'schema_version' => 1, 'application_ref' => $binding_fault_ref, 'expected_revision' => 2, 'managed_blob_ref' => $binding_fault['blob_ref'] ), 9 )['state'], 'binding-fault fixture reaches blob-ready' );
$binding_fault['proxy']->fail_binding_insert = true;
source_import_application_journal_same( 'transient_failure', $binding_fault['application']->finalize_binding( array( 'schema_version' => 1, 'application_ref' => $binding_fault_ref, 'expected_revision' => 3, 'managed_blob_ref' => $binding_fault['blob_ref'] ), 9 )['reason_code'], 'failed binding insert is unavailable' );
source_import_application_journal_same( 'blob_ready', $binding_fault['proxy']->applications[1]['lifecycle_state'], 'failed binding insert rolls back terminalization' );
source_import_application_journal_same( 0, count( $binding_fault['proxy']->bindings ), 'failed binding insert leaves no partial binding' );

$binding_race = source_import_application_fixture();
$binding_race_prepared = $binding_race['application']->prepare( $binding_race['intent'], 9 );
$binding_race_ref = $binding_race_prepared['application']['application_ref'];
source_import_application_journal_same( 'ok', $binding_race['application']->begin_copy( array( 'schema_version' => 1, 'application_ref' => $binding_race_ref, 'expected_revision' => 1 ), 9 )['state'], 'binding-race fixture reaches copying' );
source_import_application_journal_same( 'ok', $binding_race['application']->record_blob_ready( array( 'schema_version' => 1, 'application_ref' => $binding_race_ref, 'expected_revision' => 2, 'managed_blob_ref' => $binding_race['blob_ref'] ), 9 )['state'], 'binding-race fixture reaches blob-ready' );
$binding_race['proxy']->bindings[] = array( 'id' => 99, 'binding_uuid' => '59595959-5959-4595-8595-595959595959', 'item_id' => 10, 'item_version_id' => 20, 'asset_kind' => 'managed_blob', 'source_object_uuid' => null, 'managed_blob_uuid' => $binding_race['blob_ref']['blob_id'], 'source_configuration_generation' => null, 'binding_revision' => 1, 'binding_fingerprint' => str_repeat( 'c', 64 ), 'state' => 'active', 'created_by' => 9, 'updated_by' => 9, 'created_at' => '2026-08-28 12:00:00', 'updated_at' => '2026-08-28 12:00:00' );
source_import_application_journal_same( 'conflict', $binding_race['application']->finalize_binding( array( 'schema_version' => 1, 'application_ref' => $binding_race_ref, 'expected_revision' => 3, 'managed_blob_ref' => $binding_race['blob_ref'] ), 9 )['reason_code'], 'a concurrent canonical binding blocks finalization' );
source_import_application_journal_same( 'blob_ready', $binding_race['proxy']->applications[1]['lifecycle_state'], 'binding race leaves application resumable' );

$foreign_lifecycle = source_import_application_fixture();
$foreign_lifecycle_prepared = $foreign_lifecycle['application']->prepare( $foreign_lifecycle['intent'], 9 );
$foreign_lifecycle['proxy']->foreign_transaction = true;
$foreign_lifecycle_counts = array( $foreign_lifecycle['proxy']->begin_count, $foreign_lifecycle['proxy']->commit_count, $foreign_lifecycle['proxy']->rollback_count );
source_import_application_journal_same( 'transient_failure', $foreign_lifecycle['application']->begin_copy( array( 'schema_version' => 1, 'application_ref' => $foreign_lifecycle_prepared['application']['application_ref'], 'expected_revision' => 1 ), 9 )['reason_code'], 'lifecycle transition rejects a caller-owned transaction' );
source_import_application_journal_same( $foreign_lifecycle_counts, array( $foreign_lifecycle['proxy']->begin_count, $foreign_lifecycle['proxy']->commit_count, $foreign_lifecycle['proxy']->rollback_count ), 'lifecycle transition preserves the caller transaction' );

foreach ( array( 0, -1 ) as $invalid_application_id ) {
	$invalid_row = source_import_application_fixture();
	$invalid_row_result = $invalid_row['application']->prepare( $invalid_row['intent'], 9 );
	$invalid_row['proxy']->applications[1]['id'] = $invalid_application_id;
	source_import_application_journal_same( 'transient_failure', $invalid_row['application']->inspect( array( 'schema_version' => 1, 'application_ref' => $invalid_row_result['application']['application_ref'] ), 9 )['reason_code'], 'non-positive persisted application id fails closed' );
}

/* P3-05d.2: a known blob is a journal-owned, redacted recovery fact only. */
$reconciliation_mode = array( 'allowed' => true );
$reconciliation = source_import_application_fixture(
	array(
		'policy' => static function ( $actor, $target ) use ( &$reconciliation_mode ): array {
			return source_import_application_policy( (int) $actor, $target, $reconciliation_mode );
		},
	)
);
$reconciliation_prepared = $reconciliation['application']->prepare( $reconciliation['intent'], 9 );
$reconciliation_ref = $reconciliation_prepared['application']['application_ref'];
source_import_application_journal_same( 'ok', $reconciliation['application']->begin_copy( array( 'schema_version' => 1, 'application_ref' => $reconciliation_ref, 'expected_revision' => 1 ), 9 )['state'], 'reconciliation fixture reaches copying r2' );
$reconciliation_receipt = array( 'schema_version' => 1, 'application_ref' => $reconciliation_ref, 'expected_revision' => 2, 'managed_blob_ref' => $reconciliation['blob_ref'] );
$reconciliation_mode['allowed'] = false;
$marker = $reconciliation['application']->record_known_blob( $reconciliation_receipt, 9 );
source_import_application_journal_same( 'recovery_required', $marker['state'], 'policy denial records an exact known-blob marker' );
source_import_application_journal_same( 'forbidden', $marker['reason_code'], 'marker reason is rederived from current authority' );
source_import_application_journal_same( 'known_blob', $marker['application']['recovery_state'], 'marker projects only the finite recovery state' );
source_import_application_journal_assert( Free_Library_Source_Import_Application_Reconciliation_Contract::valid_result( $marker ), 'known-blob result validates against the reconciliation contract' );
source_import_application_assert_redacted( $marker, 'known-blob marker result' );
$writes_after_marker = $reconciliation['proxy']->write_count;
$marker_replay = $reconciliation['application']->record_known_blob( $reconciliation_receipt, 9 );
source_import_application_journal_same( 'recovery_required', $marker_replay['state'], 'exact known-blob marker replay is successful' );
source_import_application_journal_same( $writes_after_marker, $reconciliation['proxy']->write_count, 'exact marker replay makes no write' );
$reconciliation['proxy']->fail_commit = true;
$marker_replay_commit_failure = $reconciliation['application']->record_known_blob( $reconciliation_receipt, 9 );
source_import_application_journal_same( 'unavailable', $marker_replay_commit_failure['state'], 'exact marker replay commit failure is unavailable rather than a state conflict' );
source_import_application_journal_same( 'transient_failure', $marker_replay_commit_failure['reason_code'], 'exact marker replay commit failure retains its infrastructure reason' );
source_import_application_journal_same( $writes_after_marker, $reconciliation['proxy']->write_count, 'failed marker replay commit still makes no durable write' );
$reconciliation['proxy']->fail_commit = false;
$reconciliation_mode['malformed'] = true;
source_import_application_journal_same( 'conflict', $reconciliation['application']->record_known_blob( $reconciliation_receipt, 9 )['reason_code'], 'a rederived different marker reason conflicts without overwrite' );
source_import_application_journal_same( 'forbidden', $reconciliation['proxy']->applications[1]['reason_code'], 'conflicting reason retains the original durable marker' );
unset( $reconciliation_mode['malformed'] );
source_import_application_journal_same( 'not_found', $reconciliation['application']->record_known_blob( $reconciliation_receipt, 8 )['reason_code'], 'marker actor mismatch remains privacy-safe not-found' );
$wrong_marker_revision = $reconciliation_receipt;
$wrong_marker_revision['expected_revision'] = 3;
source_import_application_journal_same( 'conflict', $reconciliation['application']->record_known_blob( $wrong_marker_revision, 9 )['reason_code'], 'wrong marker revision conflicts before mutation' );
$wrong_marker_blob = $reconciliation_receipt;
$wrong_marker_blob['managed_blob_ref']['blob_id'] = '66666666-6666-4666-8666-666666666666';
source_import_application_journal_same( 'conflict', $reconciliation['application']->record_known_blob( $wrong_marker_blob, 9 )['reason_code'], 'wrong application-keyed blob conflicts before mutation' );
$reconciliation_mode['allowed'] = true;
$known_inspect = $reconciliation['application']->inspect( array( 'schema_version' => 1, 'application_ref' => $reconciliation_ref ), 9 );
source_import_application_journal_same( 'known_blob', $known_inspect['application']['recovery_state'], 'ordinary inspection accepts and redacts a valid marker row once authority is restored' );
source_import_application_assert_redacted( $known_inspect, 'known-blob inspection' );
$known_resume = $reconciliation['application']->resume( array( 'schema_version' => 1, 'application_ref' => $reconciliation_ref, 'expected_revision' => 2 ), 9 );
source_import_application_journal_same( 'known_blob', $known_resume['application']['recovery_state'], 'ordinary resume accepts the exact redacted marker row once authority is restored' );
source_import_application_assert_redacted( $known_resume, 'known-blob resume' );
$resume_required = $reconciliation['application']->record_known_blob( $reconciliation_receipt, 9 );
source_import_application_journal_same( 'resume_required', $resume_required['state'], 'restored current authority requires ordinary lifecycle resume without rewriting the marker' );
source_import_application_journal_same( 'known_blob', $reconciliation['proxy']->applications[1]['recovery_state'], 'resume-required outcome retains the marker for ordinary forward progress to clear' );
$cleared_blob_ready = $reconciliation['application']->record_blob_ready( array( 'schema_version' => 1, 'application_ref' => $reconciliation_ref, 'expected_revision' => 2, 'managed_blob_ref' => $reconciliation['blob_ref'] ), 9 );
source_import_application_journal_same( 'ok', $cleared_blob_ready['state'], 'ordinary blob-ready transition resumes successfully' );
source_import_application_journal_same( 'none', $cleared_blob_ready['application']['recovery_state'], 'successful blob-ready transition clears the retained marker atomically' );
$blob_ready_marker_receipt = array( 'schema_version' => 1, 'application_ref' => $reconciliation_ref, 'expected_revision' => 3, 'managed_blob_ref' => $reconciliation['blob_ref'] );
$reconciliation_mode['allowed'] = false;
$blob_ready_marker = $reconciliation['application']->record_known_blob( $blob_ready_marker_receipt, 9 );
source_import_application_journal_same( 'recovery_required', $blob_ready_marker['state'], 'blob-ready application may retain a known available blob' );
$reconciliation_mode['allowed'] = true;
$cleared_applied = $reconciliation['application']->finalize_binding( array( 'schema_version' => 1, 'application_ref' => $reconciliation_ref, 'expected_revision' => 3, 'managed_blob_ref' => $reconciliation['blob_ref'] ), 9 );
source_import_application_journal_same( 'ok', $cleared_applied['state'], 'ordinary finalization resumes successfully' );
source_import_application_journal_same( 'none', $cleared_applied['application']['recovery_state'], 'successful finalization clears the retained marker atomically' );

$preserve_mode = array( 'allowed' => true );
$preserve_marker = source_import_application_fixture(
	array(
		'policy' => static function ( $actor, $target ) use ( &$preserve_mode ): array {
			return source_import_application_policy( (int) $actor, $target, $preserve_mode );
		},
	)
);
$preserve_prepared = $preserve_marker['application']->prepare( $preserve_marker['intent'], 9 );
$preserve_ref = $preserve_prepared['application']['application_ref'];
source_import_application_journal_same( 'ok', $preserve_marker['application']->begin_copy( array( 'schema_version' => 1, 'application_ref' => $preserve_ref, 'expected_revision' => 1 ), 9 )['state'], 'marker-preservation fixture reaches copying' );
$preserve_receipt = array( 'schema_version' => 1, 'application_ref' => $preserve_ref, 'expected_revision' => 2, 'managed_blob_ref' => $preserve_marker['blob_ref'] );
$preserve_mode['allowed'] = false;
source_import_application_journal_same( 'recovery_required', $preserve_marker['application']->record_known_blob( $preserve_receipt, 9 )['state'], 'marker-preservation fixture records known blob' );
source_import_application_journal_same( 'forbidden', $preserve_marker['application']->record_blob_ready( $preserve_receipt, 9 )['reason_code'], 'failed ordinary forward transition stays subject to current authority' );
source_import_application_journal_same( 'known_blob', $preserve_marker['proxy']->applications[1]['recovery_state'], 'failed ordinary transition preserves retained marker' );

$transient_marker_mode = array( 'allowed' => true );
$transient_marker = source_import_application_fixture(
	array(
		'policy' => static function ( $actor, $target ) use ( &$transient_marker_mode ): array {
			return source_import_application_policy( (int) $actor, $target, $transient_marker_mode );
		},
	)
);
$transient_marker_prepared = $transient_marker['application']->prepare( $transient_marker['intent'], 9 );
$transient_marker_ref = $transient_marker_prepared['application']['application_ref'];
source_import_application_journal_same( 'ok', $transient_marker['application']->begin_copy( array( 'schema_version' => 1, 'application_ref' => $transient_marker_ref, 'expected_revision' => 1 ), 9 )['state'], 'transient marker fixture reaches copying' );
$transient_marker_mode['malformed'] = true;
source_import_application_journal_same( 'transient_failure', $transient_marker['application']->record_known_blob( array( 'schema_version' => 1, 'application_ref' => $transient_marker_ref, 'expected_revision' => 2, 'managed_blob_ref' => $transient_marker['blob_ref'] ), 9 )['reason_code'], 'malformed current policy derives the transient marker reason' );
source_import_application_journal_same( 'known_blob', $transient_marker['proxy']->applications[1]['recovery_state'], 'transient marker remains a durable known-blob fact' );

$conflict_marker = source_import_application_fixture();
$conflict_marker_prepared = $conflict_marker['application']->prepare( $conflict_marker['intent'], 9 );
$conflict_marker_ref = $conflict_marker_prepared['application']['application_ref'];
source_import_application_journal_same( 'ok', $conflict_marker['application']->begin_copy( array( 'schema_version' => 1, 'application_ref' => $conflict_marker_ref, 'expected_revision' => 1 ), 9 )['state'], 'conflict marker fixture reaches copying' );
foreach ( $conflict_marker['proxy']->review_database()->review_entries as $id => $entry_row ) {
	$conflict_marker['proxy']->review_database()->review_entries[ $id ]['entry_fingerprint'] = str_repeat( 'e', 64 );
}
source_import_application_journal_same( 'conflict', $conflict_marker['application']->record_known_blob( array( 'schema_version' => 1, 'application_ref' => $conflict_marker_ref, 'expected_revision' => 2, 'managed_blob_ref' => $conflict_marker['blob_ref'] ), 9 )['reason_code'], 'changed reviewed entry derives the conflict marker reason' );
source_import_application_journal_same( 'known_blob', $conflict_marker['proxy']->applications[1]['recovery_state'], 'conflict marker remains a durable known-blob fact' );

/* The final marker CAS is independent evidence: a write failure leaves the
 * application row untouched even after current authority was classified. */
$marker_write_fault = source_import_application_fixture();
$marker_write_fault_prepared = $marker_write_fault['application']->prepare( $marker_write_fault['intent'], 9 );
$marker_write_fault_ref = $marker_write_fault_prepared['application']['application_ref'];
source_import_application_journal_same( 'ok', $marker_write_fault['application']->begin_copy( array( 'schema_version' => 1, 'application_ref' => $marker_write_fault_ref, 'expected_revision' => 1 ), 9 )['state'], 'marker-write fault fixture reaches copying' );
$marker_write_fault['proxy']->applications[1]['review_id'] = 999;
$marker_write_fault['proxy']->fail_application_update = true;
source_import_application_journal_same( 'transient_failure', $marker_write_fault['application']->record_known_blob( array( 'schema_version' => 1, 'application_ref' => $marker_write_fault_ref, 'expected_revision' => 2, 'managed_blob_ref' => $marker_write_fault['blob_ref'] ), 9 )['reason_code'], 'marker write failure is unavailable after authority reproof' );
source_import_application_journal_same( 'none', $marker_write_fault['proxy']->applications[1]['recovery_state'], 'failed marker CAS leaves the application marker unchanged' );
$marker_write_fault['proxy']->fail_application_update = false;

$marker_readback_mode = array( 'allowed' => true );
$marker_readback_fault = source_import_application_fixture(
	array(
		'policy' => static function ( $actor, $target ) use ( &$marker_readback_mode ): array {
			return source_import_application_policy( (int) $actor, $target, $marker_readback_mode );
		},
	)
);
$marker_readback_prepared = $marker_readback_fault['application']->prepare( $marker_readback_fault['intent'], 9 );
$marker_readback_ref = $marker_readback_prepared['application']['application_ref'];
source_import_application_journal_same( 'ok', $marker_readback_fault['application']->begin_copy( array( 'schema_version' => 1, 'application_ref' => $marker_readback_ref, 'expected_revision' => 1 ), 9 )['state'], 'marker readback-fault fixture reaches copying' );
$marker_readback_mode['allowed'] = false;
$marker_readback_fault['proxy']->fail_application_read_after_writes = $marker_readback_fault['proxy']->write_count + 1;
source_import_application_journal_same( 'transient_failure', $marker_readback_fault['application']->record_known_blob( array( 'schema_version' => 1, 'application_ref' => $marker_readback_ref, 'expected_revision' => 2, 'managed_blob_ref' => $marker_readback_fault['blob_ref'] ), 9 )['reason_code'], 'marker readback failure rolls the marker transaction back' );
source_import_application_journal_same( 'none', $marker_readback_fault['proxy']->applications[1]['recovery_state'], 'marker readback failure leaves no durable marker' );

$marker_commit_mode = array( 'allowed' => true );
$marker_commit_fault = source_import_application_fixture(
	array(
		'policy' => static function ( $actor, $target ) use ( &$marker_commit_mode ): array {
			return source_import_application_policy( (int) $actor, $target, $marker_commit_mode );
		},
	)
);
$marker_commit_prepared = $marker_commit_fault['application']->prepare( $marker_commit_fault['intent'], 9 );
$marker_commit_ref = $marker_commit_prepared['application']['application_ref'];
source_import_application_journal_same( 'ok', $marker_commit_fault['application']->begin_copy( array( 'schema_version' => 1, 'application_ref' => $marker_commit_ref, 'expected_revision' => 1 ), 9 )['state'], 'marker commit-fault fixture reaches copying' );
$marker_commit_mode['allowed'] = false;
$marker_commit_fault['proxy']->fail_commit = true;
source_import_application_journal_same( 'transient_failure', $marker_commit_fault['application']->record_known_blob( array( 'schema_version' => 1, 'application_ref' => $marker_commit_ref, 'expected_revision' => 2, 'managed_blob_ref' => $marker_commit_fault['blob_ref'] ), 9 )['reason_code'], 'marker commit failure is unavailable and rolls back' );
source_import_application_journal_same( 'none', $marker_commit_fault['proxy']->applications[1]['recovery_state'], 'marker commit failure leaves no durable marker' );

$marker_begin_mode = array( 'allowed' => true );
$marker_begin_fault = source_import_application_fixture(
	array(
		'policy' => static function ( $actor, $target ) use ( &$marker_begin_mode ): array {
			return source_import_application_policy( (int) $actor, $target, $marker_begin_mode );
		},
	)
);
$marker_begin_prepared = $marker_begin_fault['application']->prepare( $marker_begin_fault['intent'], 9 );
$marker_begin_ref = $marker_begin_prepared['application']['application_ref'];
source_import_application_journal_same( 'ok', $marker_begin_fault['application']->begin_copy( array( 'schema_version' => 1, 'application_ref' => $marker_begin_ref, 'expected_revision' => 1 ), 9 )['state'], 'marker begin-fault fixture reaches copying' );
$marker_begin_mode['allowed'] = false;
$marker_begin_fault['proxy']->fail_start_transaction = true;
source_import_application_journal_same( 'transient_failure', $marker_begin_fault['application']->record_known_blob( array( 'schema_version' => 1, 'application_ref' => $marker_begin_ref, 'expected_revision' => 2, 'managed_blob_ref' => $marker_begin_fault['blob_ref'] ), 9 )['reason_code'], 'marker transaction-start failure is transient rather than readiness drift' );
source_import_application_journal_same( 'none', $marker_begin_fault['proxy']->applications[1]['recovery_state'], 'marker transaction-start failure leaves no durable marker' );
$direct_marker_receipt = array( 'schema_version' => 1, 'application_ref' => $direct_prepared['application']['application_ref'], 'expected_revision' => 2, 'managed_blob_ref' => $direct_fixture['blob_ref'] );
source_import_application_journal_same( 'conflict', $direct_application->record_known_blob( $direct_marker_receipt, 9 )['reason_code'], 'direct applications reject a managed known-blob marker' );
source_import_application_journal_same( 'none', $direct_fixture['proxy']->applications[1]['recovery_state'], 'direct marker rejection leaves the application unchanged' );
source_import_application_journal_same( 0, $reconciliation['store']->put_calls + $reconciliation['store']->stat_calls + $reconciliation['store']->open_read_calls + $reconciliation['store']->delete_calls + $preserve_marker['store']->put_calls + $preserve_marker['store']->stat_calls + $preserve_marker['store']->open_read_calls + $preserve_marker['store']->delete_calls, 'marker journal work never calls source or provider operations' );

/* P3-07c: the durable managed-copy child keys authority by the reviewed
 * application and projects only the enclosing source UUID/generation. */
$job_authority = source_import_application_fixture();
$job_prepared = $job_authority['application']->prepare( $job_authority['intent'], 9 );
$job_ref = $job_prepared['application']['application_ref'];
$job_request = array( 'schema_version' => 1, 'application_ref' => $job_ref, 'expected_application_revision' => 1 );
$job_writes = $job_authority['proxy']->write_count;
$job_result = $job_authority['application']->load_managed_copy_job_authority( $job_request, 9 );
source_import_application_journal_same( array( 'schema_version', 'state', 'application', 'source_id', 'source_configuration_generation', 'reason_code' ), array_keys( $job_result ), 'managed-copy job authority success keys are exact' );
source_import_application_journal_same( 'ok', $job_result['state'], 'prepared application is accepted by managed-copy job authority' );
source_import_application_journal_same( $job_authority['review_fixture']['source_uuid'], $job_result['source_id'], 'managed-copy job authority exposes only the reviewed source UUID' );
source_import_application_journal_same( 1, $job_result['source_configuration_generation'], 'managed-copy job authority exposes current source generation' );
source_import_application_journal_same( 1, $job_result['application']['revision'], 'prepared authority remains revision one' );
source_import_application_journal_assert( Free_Library_Managed_Copy_Job_Contract::validate_authority_result( $job_result ), 'managed-copy job authority success validates against its pure contract' );
source_import_application_journal_same( $job_writes, $job_authority['proxy']->write_count, 'managed-copy authority inspection performs no writes' );
source_import_application_journal_assert( 0 === $job_authority['store']->put_calls + $job_authority['store']->stat_calls + $job_authority['store']->open_read_calls + $job_authority['store']->delete_calls, 'managed-copy authority inspection performs no blob operations' );
source_import_application_journal_assert( false === $job_authority['proxy']->in_transaction, 'managed-copy authority leaves no transaction state' );
$job_copying = $job_authority['application']->begin_copy( array( 'schema_version' => 1, 'application_ref' => $job_ref, 'expected_revision' => 1 ), 9 );
source_import_application_journal_same( 'ok', $job_copying['state'], 'managed-copy authority fixture reaches copying' );
$job_result = $job_authority['application']->load_managed_copy_job_authority( $job_request, 9 );
source_import_application_journal_same( 2, $job_result['application']['revision'], 'copying authority is accepted as application revision two' );
$job_ready = $job_authority['application']->record_blob_ready( array( 'schema_version' => 1, 'application_ref' => $job_ref, 'expected_revision' => 2, 'managed_blob_ref' => $job_authority['blob_ref'] ), 9 );
source_import_application_journal_same( 'ok', $job_ready['state'], 'managed-copy authority fixture reaches blob-ready' );
$job_result = $job_authority['application']->load_managed_copy_job_authority( $job_request, 9 );
source_import_application_journal_same( 3, $job_result['application']['revision'], 'blob-ready authority is accepted as application revision three' );
$job_applied = $job_authority['application']->finalize_binding( array( 'schema_version' => 1, 'application_ref' => $job_ref, 'expected_revision' => 3, 'managed_blob_ref' => $job_authority['blob_ref'] ), 9 );
source_import_application_journal_same( 'ok', $job_applied['state'], 'managed-copy authority fixture reaches applied' );
$job_result = $job_authority['application']->load_managed_copy_job_authority( $job_request, 9 );
source_import_application_journal_same( 4, $job_result['application']['revision'], 'applied authority is accepted as application revision four' );

source_import_application_journal_same( 'not_found', $job_authority['application']->load_managed_copy_job_authority( $job_request, 8 )['reason_code'], 'managed-copy job authority coalesces actor mismatch to not-found' );
$wrong_job_ref = $job_request;
$wrong_job_ref['application_ref'] = 'import_application_v1_aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
source_import_application_journal_same( 'not_found', $job_authority['application']->load_managed_copy_job_authority( $wrong_job_ref, 9 )['reason_code'], 'managed-copy job authority rejects an unknown application reference' );
$wrong_job_revision = $job_request;
$wrong_job_revision['expected_application_revision'] = 2;
source_import_application_journal_same( 'invalid_request', $job_authority['application']->load_managed_copy_job_authority( $wrong_job_revision, 9 )['reason_code'], 'managed-copy job authority requires the initial application revision anchor' );
$job_authority['proxy']->fail_commit = true;
$job_commit_failure = $job_authority['application']->load_managed_copy_job_authority( $job_request, 9 );
source_import_application_journal_same( 'unavailable', $job_commit_failure['state'], 'managed-copy authority commit ambiguity is unavailable' );
source_import_application_journal_same( 'transient_failure', $job_commit_failure['reason_code'], 'managed-copy authority commit ambiguity is transient' );
$job_authority['proxy']->fail_commit = false;
$job_lock_fault = source_import_application_fixture();
$job_lock_prepared = $job_lock_fault['application']->prepare( $job_lock_fault['intent'], 9 );
$job_lock_fault['proxy']->fail_get_lock = true;
$job_lock_failure = $job_lock_fault['application']->load_managed_copy_job_authority( array( 'schema_version' => 1, 'application_ref' => $job_lock_prepared['application']['application_ref'], 'expected_application_revision' => 1 ), 9 );
source_import_application_journal_same( 'unavailable', $job_lock_failure['state'], 'managed-copy authority lock uncertainty is unavailable' );
source_import_application_journal_same( 'transient_failure', $job_lock_failure['reason_code'], 'managed-copy authority lock uncertainty is transient' );
$job_query_fault = source_import_application_fixture();
$job_query_prepared = $job_query_fault['application']->prepare( $job_query_fault['intent'], 9 );
$job_query_fault['proxy']->fail_application_read = true;
$job_query_failure = $job_query_fault['application']->load_managed_copy_job_authority( array( 'schema_version' => 1, 'application_ref' => $job_query_prepared['application']['application_ref'], 'expected_application_revision' => 1 ), 9 );
source_import_application_journal_same( 'unavailable', $job_query_failure['state'], 'managed-copy authority query uncertainty is unavailable' );
source_import_application_journal_same( 'transient_failure', $job_query_failure['reason_code'], 'managed-copy authority query uncertainty is transient' );
	$job_keys = array();
	source_import_application_result_keys( $job_result, $job_keys );
	foreach ( array( 'id', 'actor', 'actor_id', 'review', 'review_id', 'review_entry_id', 'target', 'target_item_id', 'target_item_version_id', 'alias', 'blob_store_alias', 'store', 'store_kind', 'store_identity_fingerprint', 'policy', 'principal', 'binding', 'binding_uuid', 'managed_blob_uuid', 'path', 'locator', 'digest', 'content_fingerprint', 'source_object_id', 'source_object_uuid', 'source_uuid', 'source_id' ) as $forbidden ) {
		if ( 'source_id' === $forbidden ) {
			continue;
		}
		source_import_application_journal_assert( ! in_array( $forbidden, $job_keys, true ), 'managed-copy authority redacts ' . $forbidden );
	}

/* Every protected authority component is fail-closed and write-free. */
$job_drift_cases = array(
	'strategy' => static function ( array $fixture ): void {
		$fixture['proxy']->applications[1]['strategy'] = 'bind_source_object';
		$fixture['proxy']->applications[1]['blob_store_alias'] = null;
		$fixture['proxy']->applications[1]['store_kind'] = null;
		$fixture['proxy']->applications[1]['store_identity_fingerprint'] = null;
	},
	'store' => static function ( array $fixture ): void {
		$fixture['store']->store_id = 'managed-drift';
	},
	'review' => static function ( array $fixture ): void {
		$fixture['review_fixture']['db']->review_entries[1]['entry_fingerprint'] = str_repeat( 'e', 64 );
	},
	'source' => static function ( array $fixture ): void {
		$fixture['review_fixture']['db']->sources[0]['configuration_generation'] = 2;
	},
	'observation' => static function ( array $fixture ): void {
		$fixture['review_fixture']['db']->objects[11]['observation_state'] = 'unavailable';
	},
	'policy' => static function ( array $fixture ): void {},
	'binding' => static function ( array $fixture ): void {
		$ref = $fixture['application']->prepare( $fixture['intent'], 9 )['application']['application_ref'];
		$fixture['application']->begin_copy( array( 'schema_version' => 1, 'application_ref' => $ref, 'expected_revision' => 1 ), 9 );
		$fixture['application']->record_blob_ready( array( 'schema_version' => 1, 'application_ref' => $ref, 'expected_revision' => 2, 'managed_blob_ref' => $fixture['blob_ref'] ), 9 );
		$fixture['application']->finalize_binding( array( 'schema_version' => 1, 'application_ref' => $ref, 'expected_revision' => 3, 'managed_blob_ref' => $fixture['blob_ref'] ), 9 );
		$fixture['proxy']->bindings[0]['managed_blob_uuid'] = '67676767-6767-4676-8676-676767676767';
	},
);
foreach ( $job_drift_cases as $label => $mutate ) {
	$policy_mode = array( 'allowed' => true );
	$options = 'policy' === $label ? array( 'policy' => static function ( $actor, $target ) use ( &$policy_mode ): array { return source_import_application_policy( (int) $actor, $target, $policy_mode ); } ) : array();
	$drift_fixture = source_import_application_fixture( $options );
	$drift_ref = $drift_fixture['application']->prepare( $drift_fixture['intent'], 9 )['application']['application_ref'];
	if ( 'policy' === $label ) {
		$policy_mode['allowed'] = false;
	}
	$mutate( $drift_fixture );
	$before_drift_writes = $drift_fixture['proxy']->write_count;
	$drift_result = $drift_fixture['application']->load_managed_copy_job_authority( array( 'schema_version' => 1, 'application_ref' => $drift_ref, 'expected_application_revision' => 1 ), 9 );
	source_import_application_journal_assert( 'ok' !== $drift_result['state'], 'managed-copy authority rejects ' . $label . ' drift' );
	source_import_application_journal_same( $before_drift_writes, $drift_fixture['proxy']->write_count, 'managed-copy authority ' . $label . ' drift remains write-free' );
	source_import_application_journal_assert( false === $drift_fixture['proxy']->in_transaction, 'managed-copy authority ' . $label . ' drift releases its transaction' );
}

foreach ( array( 'prepared' => $prepared, 'replay' => $replay, 'inspect' => $inspect, 'resume' => $resume, 'invalid' => $invalid, 'actor_mismatch' => $actor_mismatch, 'direct' => $direct_result ) as $label => $result ) {
	source_import_application_journal_assert( Free_Library_Source_Import_Application_Journal_Contract::valid_result( $result ), $label . ' journal result validates against application contract: ' . var_export( $result, true ) );
}
source_import_application_journal_assert( Free_Library_Source_Import_Application_Journal_Contract::SOURCE_SCHEMA_VERSION === 9, 'application journal uses exact v9 schema report' );

$commit_fault = source_import_application_fixture();
$commit_fault['proxy']->fail_commit = true;
$commit_fault['proxy']->rollback_mode = 'false';
$commit_fault_result = $commit_fault['application']->prepare( $commit_fault['intent'], 9 );
source_import_application_journal_same( 'rollback_unconfirmed', $commit_fault_result['reason_code'], 'a failed commit with an unconfirmed rollback reports rollback_unconfirmed' );
source_import_application_journal_same( 'unavailable', $commit_fault_result['state'], 'an unconfirmed rollback is an unavailable outcome' );
$commit_fault['proxy']->in_transaction = false;
$commit_fault_begins = $commit_fault['proxy']->begin_count;
$commit_fault_writes = $commit_fault['proxy']->write_count;
$commit_fault_refused = $commit_fault['application']->prepare( $commit_fault['intent'], 9 );
source_import_application_journal_same( $commit_fault_begins, $commit_fault['proxy']->begin_count, 'after an unconfirmed rollback no further START TRANSACTION is issued' );
source_import_application_journal_same( $commit_fault_writes, $commit_fault['proxy']->write_count, 'after an unconfirmed rollback no further write is issued' );
source_import_application_journal_same( 'unavailable', $commit_fault_refused['state'], 'the refused operation reports its finite begin failure' );

$throw_fault = source_import_application_fixture();
$throw_fault['proxy']->fail_application_insert = true;
$throw_fault['proxy']->rollback_mode = 'throw';
$throw_fault_result = $throw_fault['application']->prepare( $throw_fault['intent'], 9 );
source_import_application_journal_same( 'rollback_unconfirmed', $throw_fault_result['reason_code'], 'a mid-operation write failure whose rollback throws reports rollback_unconfirmed' );
source_import_application_journal_same( 'unavailable', $throw_fault_result['state'], 'a throwing rollback is an unavailable outcome' );
$throw_fault['proxy']->in_transaction = false;
$throw_fault_begins = $throw_fault['proxy']->begin_count;
$throw_fault_writes = $throw_fault['proxy']->write_count;
$throw_fault_refused = $throw_fault['application']->prepare( $throw_fault['intent'], 9 );
source_import_application_journal_same( $throw_fault_begins, $throw_fault['proxy']->begin_count, 'after a throwing rollback no further START TRANSACTION is issued' );
source_import_application_journal_same( $throw_fault_writes, $throw_fault['proxy']->write_count, 'after a throwing rollback no further write is issued' );
source_import_application_journal_same( 'unavailable', $throw_fault_refused['state'], 'the refused operation after a throw reports its finite begin failure' );

fwrite( STDOUT, "source import application journal acceptance tests passed\n" );

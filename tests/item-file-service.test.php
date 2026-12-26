<?php

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
if ( ! defined( 'OBJECT' ) ) define( 'OBJECT', 'OBJECT' );
if ( ! defined( 'ARRAY_A' ) ) define( 'ARRAY_A', 'ARRAY_A' );
if ( ! defined( 'MB_IN_BYTES' ) ) define( 'MB_IN_BYTES', 1048576 );

final class WP_Error {
	public function __construct( public $code, public $message = '', public $data = array() ) {}
	public function get_error_code() { return $this->code; }
	public function get_error_data() { return $this->data; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $text, $domain = '' ) { unset( $domain ); return $text; }
function wp_unslash( $value ) { return is_string( $value ) ? stripslashes( $value ) : $value; }
function wp_json_encode( $value, $flags = 0 ) { unset( $flags ); return json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); }
function wp_generate_password( $length = 8, $special = false, $extra = false ) { unset( $length, $special, $extra ); ++$GLOBALS['pw_seq']; return 'pw' . $GLOBALS['pw_seq']; }
function current_time( $type = 'mysql', $gmt = false ) { unset( $type, $gmt ); return $GLOBALS['test_now'] ?? '2026-09-22 12:00:00'; }
function get_temp_dir() { return sys_get_temp_dir(); }
function free_library_assert_item_library_writable( $item ) { unset( $item ); return $GLOBALS['writable'] ? true : new WP_Error( 'library_item_managed_by_lms', 'LMS', array( 'status' => 409 ) ); }
function free_library_user_can_edit_item( $item, $params = array(), $actor = 0 ) { unset( $item, $params ); return in_array( (int) $actor, $GLOBALS['editors'], true ); }
function free_library_is_editor_or_admin( $actor = 0 ) { return in_array( (int) $actor, $GLOBALS['editors'], true ); }
function free_library_bump_public_cache_version() { ++$GLOBALS['cache_bumps']; }
function wp_cache_delete( $key, $group = '' ) { unset( $key, $group ); return true; }
function free_library_decrypt( $cipher ) {
	$GLOBALS['item_file_decrypt_calls'] = ( $GLOBALS['item_file_decrypt_calls'] ?? 0 ) + 1;
	if ( ! is_string( $cipher ) || 0 !== strpos( $cipher, 'ENC:' ) ) return new WP_Error( 'decrypt_failed', 'x', array( 'status' => 502 ) );
	return substr( $cipher, 4 );
}

final class Free_Library_Transaction_State {
	public static function is_active( $db ) { unset( $db ); return $GLOBALS['nested_txn'] ? true : false; }
}
final class Free_Library_Media_Storage_Migration {
	public static function acquire_item_storage_lock( $item_id ) {
		unset( $item_id );
		if ( 'busy' === ( $GLOBALS['lock_mode'] ?? 'ok' ) ) return new WP_Error( 'free_library_item_storage_busy', 'busy', array( 'status' => 409 ) );
		return true;
	}
	public static function release_item_storage_lock( $item_id ) { unset( $item_id ); }
}
final class Free_Library_Media_Service {
	public static $constructor_args = array();
	/**
	 * Whether bundled service acquisition throws before any operation.
	 *
	 * @var bool
	 */
	public static $constructor_throws = false;
	public static $guard_result = true;
	public static $guard_calls = array();
	public static $cleanup_result = true;
	public static $cleanup_throws = false;
	public static $delete_calls = array();

	public function __construct( $initialize_storage = true ) {
		self::$constructor_args[] = $initialize_storage;
		if ( self::$constructor_throws ) {
			throw new RuntimeException( 'Synthetic media acquisition failure.' );
		}
	}

	public function assert_versions_deletable( $version_ids, $item_ids = array() ) {
		self::$guard_calls[] = array( array_map( 'intval', $version_ids ), array_map( 'intval', $item_ids ) );
		return self::$guard_result;
	}

	public function delete_versions( $version_ids, $item_id = 0, $defer_physical_cleanup = false ) {
		self::$delete_calls[] = array( array_map( 'intval', $version_ids ), (int) $item_id, (bool) $defer_physical_cleanup );
		foreach ( $version_ids as $version_id ) {
			if ( isset( $GLOBALS['wpdb']->versions[ (int) $version_id ] ) ) {
				$GLOBALS['wpdb']->versions[ (int) $version_id ]['item_id'] = 0;
				$GLOBALS['wpdb']->versions[ (int) $version_id ]['readiness_status'] = 'pending_delete';
				$meta = json_decode( (string) $GLOBALS['wpdb']->versions[ (int) $version_id ]['source_metadata'], true );
				$meta = is_array( $meta ) ? $meta : array();
				$meta['delete_pending'] = array( 'requested_item_id' => (int) $item_id );
				$GLOBALS['wpdb']->versions[ (int) $version_id ]['source_metadata'] = wp_json_encode( $meta );
			}
		}
		return array_map( 'intval', $version_ids );
	}

	public function finalize_pending_deletions( $version_ids = array() ) {
		if ( self::$cleanup_throws ) throw new RuntimeException( 'synthetic cleanup failure' );
		if ( true === self::$cleanup_result ) {
			foreach ( $version_ids as $version_id ) unset( $GLOBALS['wpdb']->versions[ (int) $version_id ] );
		}
		return self::$cleanup_result;
	}
}
final class File_Test_Drive {
	public function is_authorized() { return true; }
	public function get_file_details( $id, $fields ) {
		unset( $fields );
		$map = $GLOBALS['drive_files'] ?? array();
		if ( ! isset( $map[ (string) $id ] ) ) return new WP_Error( 'drive_not_found', 'x', array( 'status' => 404 ) );
		$file = $map[ (string) $id ];
		return array( 'id' => (string) $id, 'mimeType' => $file['mime'], 'size' => strlen( $file['bytes'] ) );
	}
	public function download_file_to_path_bounded( $id, $path, $cap ) {
		$map = $GLOBALS['drive_files'] ?? array();
		if ( ! isset( $map[ (string) $id ] ) ) return new WP_Error( 'drive_not_found', 'x', array( 'status' => 502 ) );
		$bytes = $map[ (string) $id ]['bytes'];
		if ( strlen( $bytes ) > (int) $cap ) return new WP_Error( 'gdrive_bounded_download_limit', 'x', array( 'status' => 413 ) );
		file_put_contents( $path, $bytes );
		return strlen( $bytes );
	}
}
final class Free_Library_Database {
	public static function instance() { return new self(); }
	public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}
final class Free_Library_Local_Storage {
	public function get_path( $ref ) { ++$GLOBALS['get_path_calls']; return $GLOBALS['local_paths'][ (string) $ref ] ?? null; }
}
/** Algo-identical TOC double: same field order/casts/encoding as the real service. */
final class Free_Library_Version_TOC_Service {
	/**
	 * Synthetic ready, unready or throwing readiness outcome.
	 *
	 * @var string
	 */
	public static $readiness_mode = 'ready';
	public function source_fingerprint( $version ) {
		$value = static function ( $source, $key ) {
			if ( is_array( $source ) ) return $source[ $key ] ?? null;
			return is_object( $source ) ? ( $source->{$key} ?? null ) : null;
		};
		$identity = array(
			'version_id'        => (int) $value( $version, 'id' ),
			'source_type'       => (string) $value( $version, 'source_type' ),
			'source_value'      => (string) $value( $version, 'source_value' ),
			'source_hash'       => (string) $value( $version, 'source_hash' ),
			'is_encrypted'      => (int) $value( $version, 'is_encrypted' ),
			'file_type'         => (string) $value( $version, 'file_type' ),
			'original_filename' => (string) $value( $version, 'original_filename' ),
		);
		return hash( 'sha256', (string) json_encode( $identity, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) );
	}
	/**
	 * Return the bundled array readiness protocol.
	 *
	 * @return array<string,bool>
	 * @throws RuntimeException When the selected readiness probe fails.
	 */
	public function readiness() {
		if ( 'throw' === self::$readiness_mode ) {
			throw new RuntimeException( 'Synthetic TOC readiness failure.' );
		}
		return array( 'ready' => 'unready' !== self::$readiness_mode );
	}
	public function table_name() { return 'wp_free_library_version_tocs'; }
}

final class File_Service_Test_DB {
	public $prefix = 'wp_';
	public $last_error = '';
	public $items = array();
	public $versions = array();
	public $tocs = array();
	public $annotations = array();
	public $updates = array();
	public $queries = array();
	/**
	 * Number of TOC-row reads.
	 *
	 * @var int
	 */
	public $toc_read_count = 0;
	/**
	 * Synthetic read faults keyed by read ordinal.
	 *
	 * @var array<int,string>
	 */
	public $toc_read_faults = array();
	/**
	 * Synthetic TOC update behavior.
	 *
	 * @var string
	 */
	public $toc_update_mode = '';
	public $commits = 0;
	public $rollbacks = 0;
	public $fail_table = '';
	/**
	 * Models whether a locked version read fails at the database level.
	 *
	 * @var bool
	 */
	public $version_read_error = false;
	/**
	 * Models whether the three retired item cover marker columns are absent.
	 *
	 * @var bool
	 */
	public $item_cover_marker_columns_absent = false;
	/**
	 * Counts rejected writes for absent item cover marker columns.
	 *
	 * @var int
	 */
	public $absent_cover_marker_update_attempts = 0;
	public $transaction_snapshot = null;

	public function prepare( $query, ...$args ) {
		foreach ( $args as $arg ) $query = preg_replace( '/%[dsi]/', is_int( $arg ) ? (string) $arg : "'" . addslashes( (string) $arg ) . "'", $query, 1 );
		return $query;
	}
	private function table_of( $query ) {
		if ( false !== strpos( $query, 'version_tocs' ) ) return 'tocs';
		if ( false !== strpos( $query, 'reading_annotations' ) ) return 'annotations';
		if ( false !== strpos( $query, 'item_versions' ) ) return 'versions';
		if ( false !== strpos( $query, 'free_library_items' ) ) return 'items';
		return '';
	}
	private function id_arg( $query, $field ) {
		$not_equal = ' <>' === substr( $field, -3 );
		$field_name = $not_equal ? substr( $field, 0, -3 ) : $field;
		$operator = $not_equal ? '\\s+<>\\s+' : '\\s*=\\s+';
		if ( preg_match( '/' . preg_quote( $field_name, '/' ) . $operator . '(\d+)/', $query, $m ) ) return (int) $m[1];
		return 0;
	}
	public function get_row( $query ) {
		$this->last_error = '';
		$table = $this->table_of( $query );
		if ( 'items' === $table ) {
			$id = $this->id_arg( $query, 'id' );
			if ( ! isset( $this->items[ $id ] ) ) {
				return null;
			}
			$row = $this->items[ $id ];
			if ( $this->item_cover_marker_columns_absent && preg_match( '/^\s*SELECT\s+\*/i', $query ) ) {
				foreach ( array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ) as $field ) {
					unset( $row[ $field ] );
				}
			}
			return (object) $row;
		}
		if ( 'versions' === $table ) {
			$id = $this->id_arg( $query, 'id' );
			if ( $this->version_read_error ) {
				$this->last_error = 'synthetic version read error';
				return null;
			}
			return isset( $this->versions[ $id ] ) ? (object) $this->versions[ $id ] : null;
		}
		if ( 'tocs' === $table ) {
			++$this->toc_read_count;
			$fault = $this->toc_read_faults[ $this->toc_read_count ] ?? '';
			if ( 'throw' === $fault ) {
				throw new RuntimeException( 'synthetic TOC read failure' );
			}
			if ( 'db_error' === $fault ) {
				$this->last_error = 'synthetic TOC read error';
				return null;
			}
			if ( 'false' === $fault ) {
				return false;
			}
			if ( 'array' === $fault ) {
				return array();
			}
			if ( 'null' === $fault ) {
				return null;
			}
			$id = $this->id_arg( $query, 'version_id' );
			if ( ! isset( $this->tocs[ $id ] ) ) {
				return null;
			}
			$row = $this->tocs[ $id ];
			if ( 'missing_identity' === $fault ) {
				unset( $row['version_id'] );
			}
			if ( 'wrong_identity' === $fault ) {
				$row['version_id'] = $id + 1;
			}
			if ( 'noncanonical_identity' === $fault ) {
				$row['version_id'] = '0' . $id;
			}
			return (object) $row;
		}
		if ( 'annotations' === $table ) {
			$id = $this->id_arg( $query, 'version_id' );
			foreach ( $this->annotations as $annotation ) {
				if ( (int) ( $annotation['version_id'] ?? 0 ) === $id ) return (object) $annotation;
			}
		}
		return null;
	}
	public function get_var( $query ) {
		$this->last_error = '';
		$table = $this->table_of( $query );
		if ( 'items' === $table ) {
			$id = $this->id_arg( $query, 'id' );
			if ( ! isset( $this->items[ $id ] ) ) return null;
			if ( false !== strpos( $query, 'content_revision' ) ) return $this->items[ $id ]['content_revision'];
			if ( false !== strpos( $query, 'extra_data' ) ) return $this->items[ $id ]['extra_data'];
		}
		if ( 'versions' === $table && 0 === strpos( $query, 'SELECT source_metadata ' ) ) {
			return $this->versions[ $this->id_arg( $query, 'id' ) ]['source_metadata'] ?? null;
		}
		if ( 'versions' === $table && false !== strpos( $query, 'COUNT(*)' ) ) {
			$item_id = $this->id_arg( $query, 'item_id' );
			$exclude_id = $this->id_arg( $query, 'id <>' );
			$count = 0;
			foreach ( $this->versions as $row ) {
				if ( (int) ( $row['item_id'] ?? 0 ) === $item_id && (int) ( $row['id'] ?? 0 ) !== $exclude_id
					&& 1 === (int) ( $row['is_primary'] ?? 0 ) && 'ready' === (string) ( $row['readiness_status'] ?? '' ) ) ++$count;
			}
			return $count;
		}
		if ( 'versions' === $table && false !== strpos( $query, 'version_role IN' ) ) {
			$item_id = $this->id_arg( $query, 'item_id' );
			$exclude_id = $this->id_arg( $query, 'id <>' );
			preg_match( "/source_type = '([^']*)'/", $query, $type_match );
			preg_match( "/source_value = '([^']*)'/", $query, $value_match );
			foreach ( $this->versions as $row ) {
				if ( (int) ( $row['item_id'] ?? 0 ) === $item_id && (int) ( $row['id'] ?? 0 ) !== $exclude_id
					&& 'ready' === (string) ( $row['readiness_status'] ?? '' )
					&& in_array( (string) ( $row['version_role'] ?? '' ), array( 'main', 'dub' ), true )
					&& (string) ( $row['source_type'] ?? '' ) === (string) ( $type_match[1] ?? '' )
					&& (string) ( $row['source_value'] ?? '' ) === (string) ( $value_match[1] ?? '' ) ) return (int) $row['id'];
			}
			return null;
		}
		return null;
	}
	/** Records of files made by machine, as rows. */
	public $editions = array();
	public function get_results( $query, $output = OBJECT ) {
		unset( $output );
		$this->last_error = '';
		if ( false !== strpos( $query, 'derived_editions' ) ) {
			preg_match( '/version_id IN \(([0-9, ]+)\)/', $query, $m );
			$ids = array_map( 'intval', explode( ',', $m[1] ?? '' ) );
			return array_values( array_filter( $this->editions, static fn( $row ) => in_array( (int) $row['version_id'], $ids, true ) ) );
		}
		$table = $this->table_of( $query );
		if ( 'versions' !== $table ) return array();
		$item_id = $this->id_arg( $query, 'item_id' );
		$rows = array();
		foreach ( $this->versions as $row ) {
			if ( (int) ( $row['item_id'] ?? -1 ) !== $item_id ) continue;
			if ( false !== strpos( $query, "readiness_status = 'trashed'" ) && 'trashed' !== (string) ( $row['readiness_status'] ?? '' ) ) continue;
			$rows[] = (object) $row;
		}
		usort( $rows, static function ( $left, $right ) { return (int) $left->id <=> (int) $right->id; } );
		if ( preg_match( '/LIMIT (\d+) OFFSET (\d+)/', $query, $m ) ) $rows = array_slice( $rows, (int) $m[2], (int) $m[1] );
		return $rows;
	}
	public function insert( $table, $data ) {
		if ( false === strpos( $table, 'derived_editions' ) ) {
			return false;
		}
		$this->editions[] = $data;
		return 1;
	}
	public function query( $query ) {
		$this->queries[] = $query;
		$this->last_error = '';
		if ( 0 === strpos( $query, 'START TRANSACTION' ) ) {
			$this->transaction_snapshot = array( $this->items, $this->versions, $this->tocs, $this->annotations );
			return 1;
		}
		if ( 0 === strpos( $query, 'COMMIT' ) ) { ++$this->commits; $this->transaction_snapshot = null; return 1; }
		if ( 0 === strpos( $query, 'ROLLBACK' ) ) {
			++$this->rollbacks;
			if ( is_array( $this->transaction_snapshot ) ) {
				list( $this->items, $this->versions, $this->tocs, $this->annotations ) = $this->transaction_snapshot;
				$this->transaction_snapshot = null;
			}
			return 1;
		}
		return 1;
	}
	public function update( $table, $data, $where ) {
		$this->last_error = '';
		$kind = $this->table_of( $table );
		if ( 'tocs' === $kind ) {
			$mode = $this->toc_update_mode;
			if ( 'throw' === $mode ) {
				throw new RuntimeException( 'synthetic TOC update failure' );
			}
			if ( 'drop_zero' === $mode ) {
				$this->updates[] = array( $kind, $data, $where, 1, 0 );
				return 0;
			}
			if ( 'lie_one' === $mode ) {
				$this->updates[] = array( $kind, $data, $where, 1, 0 );
				return 1;
			}
			if ( 'scalar_false' === $mode || 'scalar_negative' === $mode || 'scalar_too_many' === $mode || 'scalar_string' === $mode ) {
				$this->updates[] = array( $kind, $data, $where, 1, 0 );
				if ( 'scalar_false' === $mode ) {
					return false;
				}
				if ( 'scalar_negative' === $mode ) {
					return -1;
				}
				if ( 'scalar_too_many' === $mode ) {
					return 2;
				}
				return '1';
			}
			if ( 'partial' === $mode ) {
				$data = array_slice( $data, 0, 1, true );
			}
		}
		if ( '' !== $this->fail_table && $kind === $this->fail_table ) return false;
		if ( 'items' === $kind && $this->item_cover_marker_columns_absent ) {
			foreach ( array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ) as $field ) {
				if ( array_key_exists( $field, $data ) ) {
					++$this->absent_cover_marker_update_attempts;
					$this->last_error = 'Unknown column ' . $field;
					return false;
				}
			}
		}
		$store = null;
		if ( 'items' === $kind ) $store = &$this->items;
		elseif ( 'versions' === $kind ) $store = &$this->versions;
		elseif ( 'tocs' === $kind ) $store = &$this->tocs;
		else return false;
		$matched = 0;
		$changed = 0;
		foreach ( $store as $key => &$row ) {
			$match = true;
			foreach ( $where as $field => $want ) {
				if ( (string) ( $row[ $field ] ?? '' ) !== (string) $want ) { $match = false; break; }
			}
			if ( ! $match ) continue;
			++$matched;
			foreach ( $data as $field => $value ) {
				if ( 'items' === $kind && ( $GLOBALS['drop_receipt_on_update'] ?? false ) && 'extra_data' === $field ) continue;
				if ( (string) ( $row[ $field ] ?? '' ) !== (string) $value ) { $row[ $field ] = $value; ++$changed; }
			}
		}
		unset( $row );
		$this->updates[] = array( $kind, $data, $where, $matched, $changed );
		if ( 0 === $matched ) return 0;
		if ( 'tocs' === $kind && 'drift' === $this->toc_update_mode ) {
			foreach ( $store as &$row ) {
				$match = true;
				foreach ( $where as $field => $want ) {
					if ( (string) ( $row[ $field ] ?? '' ) !== (string) $want ) {
						$match = false;
						break;
					}
				}
				if ( $match ) {
					$row['date_modified'] = '2026-09-22 12:01:00';
				}
			}
			unset( $row );
		}
		if ( 'tocs' === $kind && 'zero_with_write' === $this->toc_update_mode ) {
			return 0;
		}
		if ( 'tocs' === $kind && 'error_after_write' === $this->toc_update_mode ) {
			$this->last_error = 'synthetic TOC update error';
			return 1;
		}
		if ( $GLOBALS['force_zero_update'] ?? false ) return 0;
		return $changed > 0 ? 1 : 0;
	}
}

$GLOBALS['pw_seq'] = 0;
$GLOBALS['writable'] = true;
$GLOBALS['editors'] = array( 91 );
$GLOBALS['cache_bumps'] = 0;
$GLOBALS['nested_txn'] = false;
$GLOBALS['local_paths'] = array();
$GLOBALS['lock_mode'] = 'ok';
$GLOBALS['get_path_calls'] = 0;
$GLOBALS['test_now'] = '2026-09-22 12:00:00';

// The statement of rights itself is tested beside its service.
final class Free_Library_Bibliography_Service {
	public static function rights_from_extra( $raw ) { return json_decode( (string) $raw, true )['rights'] ?? null; }
	public static function rights_cover( $version, $raw ) {
		$records = Free_Library_Derived_Editions::of_files( array( $version ) );
		return null === $records ? null : ( ! $records || null !== self::rights_from_extra( $raw ) );
	}
}

require __DIR__ . '/../free-library/includes/services/class-free-library-item-file-service.php';
require __DIR__ . '/../free-library/includes/services/class-free-library-epub-validator.php';

$pass = 0;
$fail = 0;
function check( $cond, $label ) {
	global $pass, $fail;
	if ( $cond ) { ++$pass; fwrite( STDOUT, "ok - {$label}\n" ); }
	else { ++$fail; fwrite( STDERR, "FAIL - {$label}\n" ); }
}
function is_err( $value, $code ) {
	return $value instanceof WP_Error && $value->get_error_code() === $code;
}
function err_status( $value ) {
	$data = $value instanceof WP_Error ? $value->get_error_data() : array();
	return (int) ( $data['status'] ?? 0 );
}
function fresh_db() {
	$db = new File_Service_Test_DB();
	$GLOBALS['wpdb'] = $db;
	return $db;
}
function seed_item( $db, $id, $revision, $extra = array() ) {
	$db->items[ $id ] = array(
		'id'                    => $id,
		'content_revision'      => $revision,
		'status'                => 'publish',
		'visibility'            => 'private',
		'source_type'           => 'local_file',
		'source_value'          => 'local://old',
		'original_filename'     => 'old.pdf',
		'is_encrypted'          => 0,
		'subtitle_source_type'  => '',
		'subtitle_source_value' => '',
		'subtitle_language'     => '',
		'thumbnail_path'        => '',
		'thumbnail_id'          => 0,
		'thumbnail_gdrive_id'   => '',
		'og_image_path'         => '',
		'og_thumbnail_id'       => 0,
		'extra_data'            => $extra ? wp_json_encode( $extra ) : '',
	);
}
/**
 * Simulate an item table whose retired cover marker columns are absent.
 *
 * @param File_Service_Test_DB $db Test database.
 * @param int                  $item_id Item whose stored row loses the fields.
 * @return void
 */
function simulate_absent_item_cover_markers( $db, $item_id ) {
	$db->item_cover_marker_columns_absent = true;
	foreach ( array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ) as $field ) {
		unset( $db->items[ $item_id ][ $field ] );
	}
}
/**
 * Seed the canonical rows needed for a PDF rollback attempt.
 *
 * @param File_Service_Test_DB $db Test database.
 * @param int                  $item_id Item identifier.
 * @param int                  $old_version_id Predecessor version identifier.
 * @param int                  $new_version_id Replacement version identifier.
 * @param array                $prior_cover Historical cover tuple.
 * @return void
 */
function seed_pdf_rollback_case( $db, $item_id, $old_version_id, $new_version_id, $prior_cover ) {
	seed_item( $db, $item_id, 4 );
	$db->items[ $item_id ]['source_value'] = 'local://new';

	$old_metadata = array(
		'pdf_replacement' => array(
			'schema_version' => 1,
			'replaced_by'    => $new_version_id,
			'prior_cover'    => $prior_cover,
		),
	);
	$new_metadata = array(
		'pdf_replacement' => array(
			'schema_version' => 1,
			'replaces'       => $old_version_id,
		),
	);

	$old_fields = array(
		'item_id'           => $item_id,
		'source_value'      => 'local://old',
		'original_filename' => 'old.pdf',
		'is_primary'        => 0,
		'source_metadata'   => wp_json_encode( $old_metadata ),
	);
	seed_version(
		$db,
		$old_version_id,
		$old_fields
	);

	$new_fields = array(
		'item_id'           => $item_id,
		'source_value'      => 'local://new',
		'original_filename' => 'upload.pdf',
		'is_primary'        => 1,
		'source_version_id' => $old_version_id,
		'source_metadata'   => wp_json_encode( $new_metadata ),
	);
	seed_version(
		$db,
		$new_version_id,
		$new_fields
	);
}
/**
 * Whether an item update attempted any retired cover marker write.
 *
 * @param File_Service_Test_DB $db Test database.
 * @return bool True when an update contains a marker field.
 */
function item_updates_write_cover_markers( $db ) {
	$markers = array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' );
	foreach ( $db->updates as $update ) {
		if ( 'items' !== $update[0] ) {
			continue;
		}
		foreach ( $markers as $field ) {
			if ( array_key_exists( $field, $update[1] ) ) {
				return true;
			}
		}
	}
	return false;
}
/**
 * Return the seven legacy item media fields without normalizing their values.
 *
 * @param array $item Item row.
 * @return array Legacy root media tuple.
 */
function item_root_media_tuple( $item ) {
	$fields = array( 'source_type', 'source_value', 'original_filename', 'is_encrypted', 'subtitle_source_type', 'subtitle_source_value', 'subtitle_language' );
	$tuple  = array();
	foreach ( $fields as $field ) {
		$tuple[ $field ] = $item[ $field ] ?? null;
	}
	return $tuple;
}
/**
 * Compare two legacy item media tuples exactly.
 *
 * @param array $expected Expected tuple.
 * @param array $actual Observed tuple.
 * @return bool Whether the tuples match exactly.
 */
function item_root_media_tuple_matches( $expected, $actual ) {
	return hash_equals( wp_json_encode( $expected ), wp_json_encode( $actual ) );
}
function seed_version( $db, $id, $fields ) {
	$db->versions[ $id ] = array_merge( array(
		'id' => $id, 'item_id' => 0, 'author_id' => 91, 'file_type' => 'pdf',
		'source_type' => 'local_file', 'source_value' => 'local://x', 'is_encrypted' => 0,
		'original_filename' => 'x.pdf', 'language_code' => 'en', 'variant_label' => '',
		'version_role' => 'main', 'is_primary' => 0, 'timeline_group' => 'original',
		'source_version_id' => null, 'source_metadata' => '', 'readiness_status' => 'ready',
		'playback_compatible' => 0, 'provider_managed' => 0,
		'source_hash' => str_repeat( 'a', 64 ),
	), $fields );
}
function write_pdf( $name, $bytes ) {
	$path = sys_get_temp_dir() . '/' . $name . '-' . getmypid() . '.pdf';
	file_put_contents( $path, $bytes );
	return $path;
}
function write_epub( $name, $title ) {
	$path = sys_get_temp_dir() . '/' . $name . '-' . getmypid() . '.epub';
	$zip = new ZipArchive();
	if ( true !== $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ) ) return false;
	$zip->addFromString( 'mimetype', 'application/epub+zip' );
	$zip->setCompressionName( 'mimetype', ZipArchive::CM_STORE );
	$zip->addFromString( 'META-INF/container.xml', '<?xml version="1.0"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="OEBPS/content.opf" media-type="application/oebps-package+xml"/></rootfiles></container>' );
	$zip->addFromString( 'OEBPS/content.opf', '<?xml version="1.0"?><package version="3.0" unique-identifier="uid" xmlns="http://www.idpf.org/2007/opf"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>' . htmlspecialchars( $title, ENT_XML1 ) . '</dc:title><dc:language>en</dc:language><dc:identifier id="uid">urn:uuid:' . rawurlencode( $name ) . '</dc:identifier></metadata><manifest><item id="ch1" href="ch1.xhtml" media-type="application/xhtml+xml"/></manifest><spine><itemref idref="ch1"/></spine></package>' );
	$zip->addFromString( 'OEBPS/ch1.xhtml', '<html xmlns="http://www.w3.org/1999/xhtml"><head><title>Fixture</title></head><body><p>Validated EPUB fixture.</p></body></html>' );
	$zip->close();
	return $path;
}
function receipts_of( $db, $item_id ) {
	$extra = json_decode( (string) $db->items[ $item_id ]['extra_data'], true );
	return is_array( $extra ) && isset( $extra['file_operation_receipts_v1'] ) ? $extra['file_operation_receipts_v1'] : array();
}
/**
 * Seed one rename whose valid draft and published TOC fingerprints should rebind.
 *
 * @param File_Service_Test_DB $db Test database.
 * @param int                  $item_id Item identifier.
 * @param int                  $version_id Version identifier.
 * @param int|string|null      $stored_version_id TOC identity representation.
 * @return Free_Library_Version_TOC_Service Fingerprint helper.
 */
function seed_toc_rebind_case( $db, $item_id, $version_id, $stored_version_id = null ) {
	seed_item( $db, $item_id, 2 );
	seed_version(
		$db,
		$version_id,
		array(
			'item_id'           => $item_id,
			'source_value'      => 'local://toc-rebind',
			'original_filename' => 'before.pdf',
			'is_primary'        => 1,
		)
	);
	$toc                     = new Free_Library_Version_TOC_Service();
	$old_fingerprint         = $toc->source_fingerprint( (object) $db->versions[ $version_id ] );
	$draft_json              = '[{"id":"draft","label":"Draft","children":[]}]';
	$published_json          = '[{"id":"published","label":"Published","children":[]}]';
	$db->tocs[ $version_id ] = array(
		'version_id'                   => null === $stored_version_id ? $version_id : $stored_version_id,
		'content_revision'             => 7,
		'draft_json'                   => $draft_json,
		'draft_source_kind'            => 'manual',
		'draft_source_fingerprint'     => $old_fingerprint,
		'draft_content_hash'           => hash( 'sha256', $draft_json ),
		'draft_warnings_json'          => '[{"warning":"preserve"}]',
		'draft_updated_by'             => 91,
		'draft_updated_at'             => '2026-09-20 10:00:00',
		'published_json'               => $published_json,
		'published_source_kind'        => 'manual',
		'published_source_fingerprint' => $old_fingerprint,
		'published_content_hash'       => hash( 'sha256', $published_json ),
		'published_by'                 => 92,
		'published_at'                 => null,
		'date_created'                 => '2026-09-19 09:00:00',
		'date_modified'                => '2026-09-21 11:00:00',
	);
	return $toc;
}
/**
 * Compare TOC row values after normalizing key order.
 *
 * @param array $expected Expected row.
 * @param array $actual Observed row.
 * @return bool Whether the rows match with strict values.
 */
function toc_row_matches_exactly( $expected, $actual ) {
	ksort( $expected, SORT_STRING );
	ksort( $actual, SORT_STRING );
	return $expected === $actual;
}

// --- A. Normalizers -------------------------------------------------------
$r = Free_Library_Item_File_Service::normalize_rename( array( 'version_id' => 70, 'file_name' => 'n.pdf', 'expected_revision' => 5, 'idempotency_key' => '0123456789abcdef' ) );
check( is_array( $r ) && 70 === $r['version_id'], 'rename normalizer accepts finite input' );
check( is_err( Free_Library_Item_File_Service::normalize_rename( array( 'version_id' => 70, 'file_name' => 'n.pdf', 'expected_revision' => 5, 'idempotency_key' => '0123456789abcdef', 'extra' => 1 ) ), 'item_file_unknown_field' ), 'rename rejects unknown field' );
check( is_err( Free_Library_Item_File_Service::normalize_rename( array( 'version_id' => 70, 'file_name' => 'n.pdf', 'expected_revision' => '5', 'idempotency_key' => '0123456789abcdef' ) ), 'item_file_revision_required' ), 'rename rejects string revision' );
check( is_err( Free_Library_Item_File_Service::normalize_rename( array( 'version_id' => 70, 'file_name' => 'n.pdf', 'expected_revision' => 5, 'idempotency_key' => 'short' ) ), 'item_file_invalid_idempotency_key' ), 'rename rejects short idempotency key' );
$r = Free_Library_Item_File_Service::normalize_replace( array( 'old_version_id' => 1, 'staged_version_id' => 2, 'expected_revision' => 3, 'idempotency_key' => '0123456789abcdef', 'expected_sha256' => str_repeat( 'b', 64 ) ) );
check( is_array( $r ) && ! array_key_exists( 'file_name', $r ), 'replace normalizer accepts input without optional file_name' );
check( is_array( $r ) && ! array_key_exists( 'retention_days', $r ), 'replace omitted retention preserves the historical normalized receipt shape' );
$retained = Free_Library_Item_File_Service::normalize_replace( array( 'old_version_id' => 1, 'staged_version_id' => 2, 'expected_revision' => 3, 'idempotency_key' => '0123456789abcdef', 'expected_sha256' => str_repeat( 'b', 64 ), 'retention_days' => null ) );
check( is_array( $retained ) && array_key_exists( 'retention_days', $retained ) && null === $retained['retention_days'], 'replace null retention is explicit and indefinite' );
check( is_err( Free_Library_Item_File_Service::normalize_replace( array( 'old_version_id' => 1, 'staged_version_id' => 2, 'expected_revision' => 3, 'idempotency_key' => '0123456789abcdef', 'expected_sha256' => str_repeat( 'b', 64 ), 'retention_days' => 0 ) ), 'item_file_invalid_retention_days' ), 'replace rejects out-of-range retention' );
$epub_normalized = Free_Library_Item_File_Service::normalize_replace_epub( array( 'old_version_id' => 1, 'staged_version_id' => 2, 'expected_revision' => 3, 'idempotency_key' => '0123456789abcdef', 'expected_sha256' => str_repeat( 'b', 64 ), 'retention_days' => 3650 ) );
check( is_array( $epub_normalized ) && 3650 === $epub_normalized['retention_days'], 'EPUB replacement shares bounded retention normalization' );
check( is_err( Free_Library_Item_File_Service::normalize_replace( array( 'old_version_id' => 1, 'staged_version_id' => 2, 'expected_revision' => 3, 'idempotency_key' => '0123456789abcdef', 'expected_sha256' => 'zzz' ) ), 'item_file_invalid_sha256' ), 'replace rejects malformed sha256' );
check( is_err( Free_Library_Item_File_Service::normalize_replace( array( 'old_version_id' => 2, 'staged_version_id' => 2, 'expected_revision' => 3, 'idempotency_key' => '0123456789abcdef', 'expected_sha256' => str_repeat( 'b', 64 ) ) ), 'item_file_same_version' ), 'replace rejects identical version ids' );
$r = Free_Library_Item_File_Service::normalize_rollback( array( 'replacement_version_id' => 9, 'expected_revision' => 2, 'idempotency_key' => 'fedcba9876543210' ) );
check( is_array( $r ) && 9 === $r['replacement_version_id'], 'rollback normalizer accepts finite input' );
check( is_err( Free_Library_Item_File_Service::normalize_rollback( array( 'replacement_version_id' => 0, 'expected_revision' => 2, 'idempotency_key' => 'fedcba9876543210' ) ), 'item_file_invalid_version' ), 'rollback rejects zero version' );
$trash_default = Free_Library_Item_File_Service::normalize_trash( array( 'version_id' => 70, 'expected_revision' => 5, 'idempotency_key' => 'trash-key-00000001' ) );
check( is_array( $trash_default ) && 30 === $trash_default['retention_days'], 'trash normalizer defaults to 30 days' );
check( is_err( Free_Library_Item_File_Service::normalize_trash( array( 'version_id' => 70, 'expected_revision' => 5, 'idempotency_key' => 'trash-key-00000001', 'retention_days' => 0 ) ), 'item_file_invalid_retention_days' ), 'trash rejects out-of-range retention' );
check( is_err( Free_Library_Item_File_Service::normalize_restore( array( 'version_id' => 70, 'expected_revision' => 5, 'idempotency_key' => 'restore-key-000001', 'retention_days' => 30 ) ), 'item_file_unknown_field' ), 'restore rejects trash-only retention field' );

// Native metadata arrays must be admitted before any string conversion.
$metadata_warnings = array();
set_error_handler(
	static function ( int $severity, string $message ) use ( &$metadata_warnings ): bool {
		$metadata_warnings[] = array( $severity, $message );
		return true;
	}
);
try {
	$extra_decoder     = new ReflectionMethod( Free_Library_Item_File_Receipt_Journal::class, 'decode_extra_data' );
	$native_extra      = $extra_decoder->invoke( null, array( 'retained' => 'value' ) );
	$native_superseded = Free_Library_Item_File_Service::version_is_superseded(
		(object) array( 'source_metadata' => array( 'pdf_replacement' => array( 'replaced_by' => 2 ) ) )
	);
} finally {
	restore_error_handler();
}
check( array() === $metadata_warnings, 'native metadata arrays do not emit conversion warnings' );
check( array( 'retained' => 'value' ) === $native_extra, 'native item metadata retains its exact fields' );
check( true === $native_superseded, 'native version metadata retains replacement authority' );

// --- B. Filenames ----------------------------------------------------------
check( 'report.pdf' === Free_Library_Item_File_Service::normalize_filename( 'report.pdf', 'pdf' ), 'rename accepts plain pdf name' );
check( 'Zażółć gęślą jaźń.pdf' === Free_Library_Item_File_Service::normalize_filename( 'Zażółć gęślą jaźń.pdf', 'application/pdf' ), 'rename accepts Unicode basename' );
check( is_wp_error( Free_Library_Item_File_Service::normalize_filename( '../x.pdf', 'pdf' ) ), 'rename rejects traversal' );
check( is_wp_error( Free_Library_Item_File_Service::normalize_filename( 'a/b.pdf', 'pdf' ) ), 'rename rejects path separator' );
check( is_wp_error( Free_Library_Item_File_Service::normalize_filename( "a\nb.pdf", 'pdf' ) ), 'rename rejects header injection newline' );
check( is_wp_error( Free_Library_Item_File_Service::normalize_filename( "a\rb.pdf", 'pdf' ) ), 'rename rejects carriage return' );
check( is_wp_error( Free_Library_Item_File_Service::normalize_filename( 'x.epub', 'pdf' ) ), 'rename rejects extension mismatch' );
check( is_wp_error( Free_Library_Item_File_Service::normalize_filename( 'noextension', 'pdf' ) ), 'rename rejects missing extension' );
check( is_wp_error( Free_Library_Item_File_Service::normalize_filename( '.pdf', 'pdf' ) ), 'rename rejects leading dot' );
check( is_wp_error( Free_Library_Item_File_Service::normalize_filename( str_repeat( 'a', 252 ) . '.pdf', 'pdf' ) ), 'rename rejects over-cap byte length' );
check( is_wp_error( Free_Library_Item_File_Service::normalize_filename( 'x.exe', '' ) ), 'rename rejects arbitrary exe with unknown type' );
check( is_wp_error( Free_Library_Item_File_Service::normalize_filename( 'x.exe', 'application/x-msdownload', 'old.exe' ) ), 'rename rejects unsupported preserved extension' );
check( 'notes2.txt' === Free_Library_Item_File_Service::normalize_filename( 'notes2.txt', 'unknown-type', 'notes.txt' ), 'rename preserves old actual extension for unknown type' );
check( is_wp_error( Free_Library_Item_File_Service::normalize_filename( 'notes2.md', 'unknown-type', 'notes.txt' ) ), 'rename rejects changed extension for unknown type' );
check( 'doc.pdf' === Free_Library_Item_File_Service::normalize_filename( 'doc.pdf', 'application/pdf; charset=binary' ), 'rename strips MIME params' );
check( is_wp_error( Free_Library_Item_File_Service::normalize_filename( 'folder\\name.pdf', 'pdf' ) ), 'rename rejects backslash without collapsing' );
check( is_wp_error( Free_Library_Item_File_Service::normalize_filename( "name.pdf\r\n", 'pdf' ) ), 'rename rejects trailing CRLF' );
check( is_wp_error( Free_Library_Item_File_Service::normalize_filename( 'clip.mp4', 'x-video-mp4-x' ) ), 'rename rejects substring MIME guess' );

// --- C. Disposition ---------------------------------------------------------
$d = Free_Library_Item_File_Service::download_disposition( 'plain.pdf', false );
check( 0 === strpos( $d, 'attachment; filename="plain.pdf"; filename*=UTF-8\'\'plain.pdf' ), 'disposition ascii exact' );
$d = Free_Library_Item_File_Service::download_disposition( 'Zażółć.pdf', false );
check( false !== strpos( $d, 'filename*=' ) && 1 === preg_match( '/filename="[\x20-\x7E]*"/', $d ), 'disposition unicode has ascii fallback plus filename star' );
check( 1 === preg_match( '/^inline;/', Free_Library_Item_File_Service::download_disposition( 'a.pdf', true ) ), 'disposition inline kind' );
$d = Free_Library_Item_File_Service::download_disposition( 'q"uote.pdf', false );
check( false === strpos( $d, '"uote' ), 'disposition escapes quote in fallback' );

// --- D. Rename flow ----------------------------------------------------------
$db = fresh_db();
seed_item( $db, 7, 5 );
seed_version( $db, 70, array( 'item_id' => 7, 'source_value' => 'local://old', 'original_filename' => 'old.pdf', 'is_primary' => 1 ) );
$root_before_rename = item_root_media_tuple( $db->items[7] );
$svc = new Free_Library_Item_File_Service();
$body = array( 'version_id' => 70, 'file_name' => 'New Name.pdf', 'expected_revision' => 5, 'idempotency_key' => 'rename-key-00000001' );
$res = $svc->execute_rename( 7, $body, 91 );
check( is_array( $res ) && true === $res['changed'] && 6 === $res['content_revision'] && 'New Name.pdf' === $res['file_name'] && false === $res['provider_renamed'], 'rename success bumps revision and reports no provider rename' );
check( 'New Name.pdf' === $db->versions[70]['original_filename'] && 'local://old' === $db->versions[70]['source_value'] && str_repeat( 'a', 64 ) === $db->versions[70]['source_hash'], 'rename preserves provider locator and source hash' );
check( 'old.pdf' === $db->items[7]['original_filename'] && 6 === $db->items[7]['content_revision'], 'rename leaves the retained root filename unchanged while advancing revision' );
check( item_root_media_tuple_matches( $root_before_rename, item_root_media_tuple( $db->items[7] ) ), 'rename preserves the complete retained root media tuple' );
check( 1 === count( receipts_of( $db, 7 ) ), 'rename stores durable receipt' );
check( $db->commits >= 1, 'rename commits transaction' );

$res2 = $svc->execute_rename( 7, $body, 91 );
check( is_array( $res2 ) && true === ( $res2['replay'] ?? false ) && 6 === $res2['content_revision'], 'rename identical replay returns stored receipt' );
check( 6 === $db->items[7]['content_revision'], 'rename replay does not bump revision again' );

$conflict_body = $body;
$conflict_body['file_name'] = 'Other.pdf';
check( is_err( $svc->execute_rename( 7, $conflict_body, 91 ), 'item_file_idempotency_conflict' ), 'rename same key differing input conflicts' );

$stale_body = array( 'version_id' => 70, 'file_name' => 'Later.pdf', 'expected_revision' => 5, 'idempotency_key' => 'rename-key-00000002' );
$stale = $svc->execute_rename( 7, $stale_body, 91 );
check( is_err( $stale, 'item_revision_conflict' ) && 6 === (int) ( $stale->get_error_data()['expected_revision'] ?? 0 ), 'rename stale revision conflicts with current' );

seed_version( $db, 71, array( 'item_id' => 8, 'original_filename' => 'other.pdf' ) );
$wrong = $svc->execute_rename( 7, array( 'version_id' => 71, 'file_name' => 'x.pdf', 'expected_revision' => 6, 'idempotency_key' => 'rename-key-00000003' ), 91 );
check( is_err( $wrong, 'library_version_item_mismatch' ), 'rename wrong-item version rejected' );

$unauth = $svc->execute_rename( 7, array( 'version_id' => 70, 'file_name' => 'x.pdf', 'expected_revision' => 6, 'idempotency_key' => 'rename-key-00000004' ), 5 );
check( is_err( $unauth, 'item_file_forbidden' ) && 403 === err_status( $unauth ), 'rename unauth actor forbidden' );

$commits_locked = $db->commits;
$GLOBALS['lock_mode'] = 'busy';
$busy = $svc->execute_rename( 7, array( 'version_id' => 70, 'file_name' => 'x.pdf', 'expected_revision' => 6, 'idempotency_key' => 'rename-key-00000007' ), 91 );
$GLOBALS['lock_mode'] = 'ok';
check( is_err( $busy, 'free_library_item_storage_busy' ) && 6 === (int) $db->items[7]['content_revision'] && $db->commits === $commits_locked, 'rename busy lock propagates without mutation' );

$db->versions[70]['source_metadata'] = json_encode( array( 'pdf_replacement' => array( 'replaced_by' => 999 ) ) );
$sup = $svc->execute_rename( 7, array( 'version_id' => 70, 'file_name' => 'x.pdf', 'expected_revision' => 6, 'idempotency_key' => 'rename-key-00000005' ), 91 );
check( is_err( $sup, 'item_file_version_superseded' ), 'rename superseded version rejected' );
$db->versions[70]['source_metadata'] = '';

$commits_before = $db->commits;
$db->fail_table = 'versions';
$boom = $svc->execute_rename( 7, array( 'version_id' => 70, 'file_name' => 'Boom.pdf', 'expected_revision' => 6, 'idempotency_key' => 'rename-key-00000006' ), 91 );
$db->fail_table = '';
check( is_wp_error( $boom ) && $db->commits === $commits_before && $db->rollbacks >= 1, 'rename db failure rolls back without commit' );
check( 'New Name.pdf' === $db->versions[70]['original_filename'] && 6 === $db->items[7]['content_revision'], 'rename failure leaves bytes and revision intact' );

// Zero-row write with exact readback match is accepted (same-key race).
$db = fresh_db();
seed_item( $db, 13, 1 );
seed_version( $db, 130, array( 'item_id' => 13, 'source_value' => 'local://z', 'original_filename' => 'z.pdf', 'is_primary' => 1 ) );
$svc = new Free_Library_Item_File_Service();
$GLOBALS['force_zero_update'] = true;
$zero_ok = $svc->execute_rename( 13, array( 'version_id' => 130, 'file_name' => 'zero.pdf', 'expected_revision' => 1, 'idempotency_key' => 'zero-key-0000000001' ), 91 );
$GLOBALS['force_zero_update'] = false;
check( is_array( $zero_ok ) && 2 === $zero_ok['content_revision'] && 'zero.pdf' === $db->versions[130]['original_filename'], 'zero-row write with exact journal and columns succeeds' );

// Zero-row write missing the journal entry conflicts instead of succeeding.
$db = fresh_db();
seed_item( $db, 14, 1 );
seed_version( $db, 140, array( 'item_id' => 14, 'source_value' => 'local://z', 'original_filename' => 'z.pdf', 'is_primary' => 1 ) );
$svc = new Free_Library_Item_File_Service();
$commits_zero = $db->commits;
$GLOBALS['force_zero_update'] = true;
$GLOBALS['drop_receipt_on_update'] = true;
$zero_bad = $svc->execute_rename( 14, array( 'version_id' => 140, 'file_name' => 'zero.pdf', 'expected_revision' => 1, 'idempotency_key' => 'zero-key-0000000002' ), 91 );
$GLOBALS['force_zero_update'] = false;
$GLOBALS['drop_receipt_on_update'] = false;
check( is_err( $zero_bad, 'item_revision_conflict' ) && $db->commits === $commits_zero, 'zero-row write without journal entry conflicts' );

// --- E. TOC rebind ------------------------------------------------------------
foreach ( array( 'unready', 'throw' ) as $toc_readiness_mode ) {
	$db                     = fresh_db();
	$toc                    = seed_toc_rebind_case( $db, 9, 90 );
	$toc_readiness_preimage = $db->tocs;
	Free_Library_Version_TOC_Service::$readiness_mode = $toc_readiness_mode;
	$svc                    = new Free_Library_Item_File_Service();
	$toc_unavailable_rename = $svc->execute_rename(
		9,
		array(
			'version_id'        => 90,
			'file_name'         => 'toc-unavailable.pdf',
			'expected_revision' => 2,
			'idempotency_key'   => 'toc-unavailable-00001',
		),
		91
	);
	check(
		is_array( $toc_unavailable_rename ) && array(
			'rebound' => false,
			'reason'  => 'toc_unavailable',
		) === $toc_unavailable_rename['toc_rebound'],
		'Unavailable TOC readiness preserves the existing no-rebind receipt.'
	);
	check( 'toc-unavailable.pdf' === $db->versions[90]['original_filename'] && 3 === $db->items[9]['content_revision'], 'Unavailable TOC readiness retains the authorized canonical rename.' );
	check( $toc_readiness_preimage === $db->tocs && 0 === $db->toc_read_count, 'Unavailable TOC readiness neither reads nor rewrites existing TOC rows.' );
}
Free_Library_Version_TOC_Service::$readiness_mode = 'ready';
$db = fresh_db();

$toc = seed_toc_rebind_case( $db, 9, 90 );

$toc_before = $db->tocs[90];

$svc = new Free_Library_Item_File_Service();

$res = $svc->execute_rename(
	9,
	array(
		'version_id'        => 90,
		'file_name'         => 'toc-new.pdf',
		'expected_revision' => 2,
		'idempotency_key'   => 'toc-key-0000000001',
	),
	91
);

$fp_new = $toc->source_fingerprint( (object) $db->versions[90] );

$toc_expected = $toc_before;

$toc_expected['draft_source_fingerprint'] = $fp_new;

$toc_expected['published_source_fingerprint'] = $fp_new;
check( is_array( $res ) && true === ( $res['toc_rebound']['rebound'] ?? false ), 'rename rebinds valid TOC fingerprints' );
check( $fp_new === $db->tocs[90]['draft_source_fingerprint'] && $fp_new === $db->tocs[90]['published_source_fingerprint'], 'rename TOC fingerprints match new byte-anchored identity' );
check( toc_row_matches_exactly( $toc_expected, $db->tocs[90] ), 'rename preserves every non-fingerprint TOC field exactly' );
check( 2 === $db->toc_read_count, 'TOC rebind locks and reads the persisted row after update' );

$db = fresh_db();

seed_item( $db, 10, 2 );
seed_version(
	$db,
	100,
	array(
		'item_id'           => 10,
		'source_value'      => 'local://none',
		'original_filename' => 'no-toc.pdf',
		'is_primary'        => 1,
	)
);
$svc = new Free_Library_Item_File_Service();

$no_toc = $svc->execute_rename(
	10,
	array(
		'version_id'        => 100,
		'file_name'         => 'no-toc-new.pdf',
		'expected_revision' => 2,
		'idempotency_key'   => 'toc-key-0000000003',
	),
	91
);
check( is_array( $no_toc ) && 'no_toc' === ( $no_toc['toc_rebound']['reason'] ?? '' ) && 1 === $db->toc_read_count, 'clean missing TOC remains a no-op' );

$db = fresh_db();

$toc = seed_toc_rebind_case( $db, 30, 300, '300' );

$toc_before = $db->tocs[300];

$db->toc_update_mode = 'zero_with_write';

$svc = new Free_Library_Item_File_Service();

$zero_toc = $svc->execute_rename(
	30,
	array(
		'version_id'        => 300,
		'file_name'         => 'after.pdf',
		'expected_revision' => 2,
		'idempotency_key'   => 'toc-key-0000000004',
	),
	91
);

$fp_after = $toc->source_fingerprint( (object) $db->versions[300] );

$toc_expected = $toc_before;

$toc_expected['draft_source_fingerprint'] = $fp_after;

$toc_expected['published_source_fingerprint'] = $fp_after;
check( is_array( $zero_toc ) && true === ( $zero_toc['toc_rebound']['rebound'] ?? false ) && 2 === $db->toc_read_count && 1 === $db->commits, 'zero update count succeeds only after exact persisted TOC readback' );
check( toc_row_matches_exactly( $toc_expected, $db->tocs[300] ), 'zero-count matching readback preserves nullable and unrelated TOC fields' );

$toc_failures = array(
	array(
		'stage' => 'initial',
		'fault' => 'false',
		'error' => 'item_file_database_unavailable',
		'label' => 'initial false read',
	),
	array(
		'stage' => 'initial',
		'fault' => 'array',
		'error' => 'item_file_database_unavailable',
		'label' => 'initial array read',
	),
	array(
		'stage' => 'initial',
		'fault' => 'missing_identity',
		'error' => 'item_file_database_unavailable',
		'label' => 'initial missing identity',
	),
	array(
		'stage' => 'initial',
		'fault' => 'wrong_identity',
		'error' => 'item_file_database_unavailable',
		'label' => 'initial wrong identity',
	),
	array(
		'stage' => 'initial',
		'fault' => 'noncanonical_identity',
		'error' => 'item_file_database_unavailable',
		'label' => 'initial noncanonical identity',
	),
	array(
		'stage' => 'initial',
		'fault' => 'db_error',
		'error' => 'item_file_database_unavailable',
		'label' => 'initial database error',
	),
	array(
		'stage' => 'initial',
		'fault' => 'throw',
		'error' => 'item_file_database_unavailable',
		'label' => 'initial read throw',
	),
	array(
		'stage' => 'update',
		'mode'  => 'drop_zero',
		'error' => 'item_file_toc_rebind_failed',
		'label' => 'dropped zero update',
	),
	array(
		'stage' => 'update',
		'mode'  => 'lie_one',
		'error' => 'item_file_toc_rebind_failed',
		'label' => 'lying one update',
	),
	array(
		'stage' => 'update',
		'mode'  => 'partial',
		'error' => 'item_file_toc_rebind_failed',
		'label' => 'partial fingerprint update',
	),
	array(
		'stage' => 'update',
		'mode'  => 'throw',
		'error' => 'item_file_toc_rebind_failed',
		'label' => 'update throw',
	),
	array(
		'stage' => 'update',
		'mode'  => 'scalar_false',
		'error' => 'item_file_toc_rebind_failed',
		'label' => 'false update result',
	),
	array(
		'stage' => 'update',
		'mode'  => 'scalar_negative',
		'error' => 'item_file_toc_rebind_failed',
		'label' => 'negative update result',
	),
	array(
		'stage' => 'update',
		'mode'  => 'scalar_too_many',
		'error' => 'item_file_toc_rebind_failed',
		'label' => 'large update result',
	),
	array(
		'stage' => 'update',
		'mode'  => 'scalar_string',
		'error' => 'item_file_toc_rebind_failed',
		'label' => 'string update result',
	),
	array(
		'stage' => 'update',
		'mode'  => 'error_after_write',
		'error' => 'item_file_toc_rebind_failed',
		'label' => 'update database error',
	),
	array(
		'stage' => 'readback',
		'fault' => 'null',
		'error' => 'item_file_toc_rebind_failed',
		'label' => 'missing readback',
	),
	array(
		'stage' => 'readback',
		'fault' => 'array',
		'error' => 'item_file_toc_rebind_failed',
		'label' => 'malformed readback array',
	),
	array(
		'stage' => 'readback',
		'fault' => 'missing_identity',
		'error' => 'item_file_toc_rebind_failed',
		'label' => 'readback missing identity',
	),
	array(
		'stage' => 'readback',
		'fault' => 'wrong_identity',
		'error' => 'item_file_toc_rebind_failed',
		'label' => 'readback wrong identity',
	),
	array(
		'stage' => 'readback',
		'fault' => 'noncanonical_identity',
		'error' => 'item_file_toc_rebind_failed',
		'label' => 'readback noncanonical identity',
	),
	array(
		'stage' => 'readback',
		'fault' => 'db_error',
		'error' => 'item_file_toc_rebind_failed',
		'label' => 'readback database error',
	),
	array(
		'stage' => 'readback',
		'fault' => 'throw',
		'error' => 'item_file_toc_rebind_failed',
		'label' => 'readback throw',
	),
	array(
		'stage' => 'update',
		'mode'  => 'drift',
		'error' => 'item_file_toc_rebind_failed',
		'label' => 'unrelated TOC column drift',
	),
);
foreach ( $toc_failures as $index => $case ) {
	$db = fresh_db();

	$item_id = 40 + $index;

	$version_id = 400 + $index;
	seed_toc_rebind_case( $db, $item_id, $version_id );
	if ( 'initial' === $case['stage'] ) {
		$db->toc_read_faults[1] = $case['fault'];
	}
	if ( 'readback' === $case['stage'] ) {
		$db->toc_read_faults[2] = $case['fault'];
	}
	if ( 'update' === $case['stage'] ) {
		$db->toc_update_mode = $case['mode'];
	}
	$items_before = $db->items;

	$versions_before = $db->versions;

	$tocs_before = $db->tocs;

	$cache_before = $GLOBALS['cache_bumps'];

	$svc = new Free_Library_Item_File_Service();

	$result = $svc->execute_rename(
		$item_id,
		array(
			'version_id'        => $version_id,
			'file_name'         => 'after.pdf',
			'expected_revision' => 2,
			'idempotency_key'   => sprintf( 'toc-fault-key-%03d', $index ),
		),
		91
	);
	check( is_err( $result, $case['error'] ) && 500 === err_status( $result ), 'TOC fault fails closed: ' . $case['label'] );
	check( 0 === $db->commits && 1 === $db->rollbacks && $items_before === $db->items && $versions_before === $db->versions && $tocs_before === $db->tocs && $cache_before === $GLOBALS['cache_bumps'], 'TOC fault rollback preserves filename, revision, journal, TOC and cache: ' . $case['label'] );
}

$db = fresh_db();
seed_item( $db, 11, 1 );
seed_version( $db, 110, array( 'item_id' => 11, 'source_value' => 'local://s', 'original_filename' => 'stale.pdf' ) );
$stale_json = '[{"id":"s","label":"Old","children":[]}]';
$db->tocs[110] = array(
	'version_id' => 110, 'content_revision' => 4,
	'draft_json' => $stale_json, 'draft_source_kind' => 'manual',
	'draft_source_fingerprint' => str_repeat( 'd', 64 ), 'draft_content_hash' => hash( 'sha256', $stale_json ),
	'draft_warnings_json' => '[]', 'published_json' => '', 'published_source_kind' => '',
	'published_source_fingerprint' => '', 'published_content_hash' => '',
);
$svc = new Free_Library_Item_File_Service();
$res = $svc->execute_rename( 11, array( 'version_id' => 110, 'file_name' => 'stale-new.pdf', 'expected_revision' => 1, 'idempotency_key' => 'toc-key-0000000002' ), 91 );
check( is_array( $res ) && false === ( $res['toc_rebound']['rebound'] ?? true ) && str_repeat( 'd', 64 ) === $db->tocs[110]['draft_source_fingerprint'], 'rename preserves already-stale TOC' );

// --- F. Replace flow ------------------------------------------------------------
$db = fresh_db();
$old_bytes = "%PDF-1.7 old content\n" . str_repeat( 'o', 200 );
$new_bytes = "%PDF-1.7 replacement content\n" . str_repeat( 'n', 300 );
$old_path = write_pdf( 'old', $old_bytes );
$new_path = write_pdf( 'new', $new_bytes );
$GLOBALS['local_paths'] = array( 'local://old' => $old_path, 'local://new' => $new_path );
$new_sha = hash( 'sha256', $new_bytes );
seed_item( $db, 10, 3 );
$db->items[10]['thumbnail_path']      = 'covers/a.jpg';
$db->items[10]['thumbnail_id']        = 17;
$db->items[10]['thumbnail_gdrive_id'] = 'legacy-drive-ref';
$db->items[10]['og_thumbnail_id']     = null;
$db->items[10]['og_image_path']       = 'covers/og-a.jpg';
$db->items[10]['extra_data'] = json_encode( array( 'item_pdf_cover_v1' => array( 'version_id' => 100, 'fingerprint' => str_repeat( 'c', 64 ), 'cover_sha256' => str_repeat( 'e', 64 ), 'cover_identity' => str_repeat( 'f', 64 ) ) ) );
seed_version( $db, 100, array( 'item_id' => 10, 'source_value' => 'local://old', 'original_filename' => 'old.pdf', 'is_primary' => 1 ) );
seed_version( $db, 200, array( 'item_id' => 0, 'author_id' => 91, 'source_value' => 'local://new', 'original_filename' => 'upload.pdf', 'source_hash' => str_repeat( '9', 64 ) ) );
$svc = new Free_Library_Item_File_Service( null, new Free_Library_Local_Storage() );
$root_before_replace = item_root_media_tuple( $db->items[10] );
$rep_body = array( 'old_version_id' => 100, 'staged_version_id' => 200, 'expected_revision' => 3, 'idempotency_key' => 'replace-key-0000001', 'expected_sha256' => $new_sha );
$res = $svc->execute_replace( 10, $rep_body, 91 );
check( is_array( $res ) && 200 === ( $res['new_version_id'] ?? 0 ) && $new_sha === ( $res['verified_sha256'] ?? '' ) && 4 === $res['content_revision'], 'replace success attaches successor with verified receipt' );
check( 10 === (int) $db->versions[200]['item_id'] && 100 === (int) $db->versions[200]['source_version_id'] && 1 === (int) $db->versions[200]['is_primary'], 'replace successor lineage and primary transfer' );
check( 0 === (int) $db->versions[100]['is_primary'], 'replace clears old primary flag' );
$old_meta = json_decode( (string) $db->versions[100]['source_metadata'], true );
$new_meta = json_decode( (string) $db->versions[200]['source_metadata'], true );
check( 200 === (int) ( $old_meta['pdf_replacement']['replaced_by'] ?? 0 ) && 100 === (int) ( $new_meta['pdf_replacement']['replaces'] ?? 0 ), 'replace lineage markers on both rows' );
check( $new_sha === ( $new_meta['pdf_verified_receipt']['sha256'] ?? '' ) && str_repeat( '9', 64 ) === $db->versions[200]['source_hash'], 'replace stores plaintext receipt separately from provider source hash' );
check( item_root_media_tuple_matches( $root_before_replace, item_root_media_tuple( $db->items[10] ) ), 'replace leaves the complete retained root media tuple unchanged' );
check( '' === $db->items[10]['thumbnail_path'] && '' === $db->items[10]['og_image_path'], 'replace clears prior cover columns' );
check( 0 === $db->items[10]['thumbnail_id'] && '' === $db->items[10]['thumbnail_gdrive_id'] && 0 === $db->items[10]['og_thumbnail_id'], 'replace clears present positive and NULL marker values' );
$extra_after = json_decode( (string) $db->items[10]['extra_data'], true );
check( ! isset( $extra_after['item_pdf_cover_v1'] ) && 'covers/a.jpg' === ( $old_meta['pdf_replacement']['prior_cover']['thumbnail_path'] ?? '' ) && 'covers/og-a.jpg' === ( $old_meta['pdf_replacement']['prior_cover']['og_image_path'] ?? '' ), 'replace stashes prior cover tuple as recovery info' );
check( false !== strpos( $res['toc_warning'] ?? '', 'needs review' ) && false !== strpos( $res['next_step'] ?? '', 'uploads/item-pdf-cover' ), 'replace warns TOC review and cover followup' );
check( 10 === (int) $db->versions[100]['item_id'] && 'trashed' === $db->versions[100]['readiness_status'], 'default replacement retains bytes while trashing the predecessor' );
check( 30 === (int) ( $old_meta['file_trash_v1']['retention_days'] ?? 0 ) && '2026-10-22 12:00:00' === ( $old_meta['file_trash_v1']['purge_after'] ?? '' ), 'default replacement records a 30-day predecessor deadline' );
check( Free_Library_Item_File_Service::version_is_superseded( (object) $db->versions[100] ) && ! Free_Library_Item_File_Service::version_is_superseded( (object) $db->versions[200] ), 'superseded helper marks only old row' );
$restore_superseded = $svc->execute_restore( 10, array( 'version_id' => 100, 'expected_revision' => 4, 'idempotency_key' => 'restore-superseded-01' ), 91 );
check( is_err( $restore_superseded, 'item_file_restore_requires_rollback' ), 'superseded predecessor can only return through rollback' );

$res2 = $svc->execute_replace( 10, $rep_body, 91 );
check( is_array( $res2 ) && true === ( $res2['replay'] ?? false ) && 4 === $res2['content_revision'], 'replace identical replay returns stored receipt' );

$calls_before_stale = $GLOBALS['get_path_calls'];
$stale_rep = $svc->execute_replace( 10, array( 'old_version_id' => 100, 'staged_version_id' => 205, 'expected_revision' => 3, 'idempotency_key' => 'replace-key-0000008', 'expected_sha256' => $new_sha ), 91 );
check( is_err( $stale_rep, 'item_revision_conflict' ) && $GLOBALS['get_path_calls'] === $calls_before_stale, 'replace stale revision fails before provider download' );

$bad = $rep_body;
$bad['old_version_id'] = 200;
seed_version( $db, 205, array( 'item_id' => 0, 'author_id' => 91, 'source_value' => 'local://new', 'original_filename' => 'mismatch.pdf' ) );
$bad['staged_version_id'] = 205;
$bad['idempotency_key'] = 'replace-key-0000002';
$bad['expected_sha256'] = str_repeat( '0', 64 );
$bad['expected_revision'] = 4;
$mm = $svc->execute_replace( 10, $bad, 91 );
check( is_err( $mm, 'item_file_hash_mismatch' ) && 4 === (int) $db->items[10]['content_revision'], 'replace hash mismatch fails without mutation' );

seed_version( $db, 201, array( 'item_id' => 10, 'source_value' => 'local://new', 'original_filename' => 'attached.pdf' ) );
$att = $svc->execute_replace( 10, array( 'old_version_id' => 200, 'staged_version_id' => 201, 'expected_revision' => 4, 'idempotency_key' => 'replace-key-0000003', 'expected_sha256' => $new_sha ), 91 );
check( is_err( $att, 'item_file_staged_attached' ), 'replace rejects attached stage' );

seed_version( $db, 202, array( 'item_id' => 0, 'author_id' => 91, 'source_value' => 'local://new', 'original_filename' => 'pending.pdf', 'readiness_status' => 'pending' ) );
$nr = $svc->execute_replace( 10, array( 'old_version_id' => 200, 'staged_version_id' => 202, 'expected_revision' => 4, 'idempotency_key' => 'replace-key-0000004', 'expected_sha256' => $new_sha ), 91 );
check( is_err( $nr, 'library_version_not_ready' ), 'replace rejects non-ready stage' );

seed_version( $db, 203, array( 'item_id' => 0, 'author_id' => 7, 'source_value' => 'local://new', 'original_filename' => 'foreign.pdf' ) );
$GLOBALS['editors'] = array( 91 );
$fr = $svc->execute_replace( 10, array( 'old_version_id' => 100, 'staged_version_id' => 203, 'expected_revision' => 4, 'idempotency_key' => 'replace-key-0000005', 'expected_sha256' => $new_sha ), 7 );
check( is_err( $fr, 'item_file_forbidden' ) && 403 === err_status( $fr ), 'replace rejects foreign stage for non-editor' );

$over = $svc->execute_replace( 10, array( 'old_version_id' => 100, 'staged_version_id' => 203, 'expected_revision' => 4, 'idempotency_key' => 'replace-key-0000006', 'expected_sha256' => $new_sha ), 92 );
check( is_err( $over, 'item_file_forbidden' ), 'replace rejects unauth actor' );

// Encrypted staged bytes are actually decrypted (not hash-verified as cipher).
$enc_bytes = 'ENC:' . "%PDF-1.7 secret\n" . str_repeat( 's', 100 );
$enc_path = write_pdf( 'enc', $enc_bytes );
$GLOBALS['local_paths']['local://enc'] = $enc_path;
$plain_sha = hash( 'sha256', substr( $enc_bytes, 4 ) );
seed_version( $db, 204, array( 'item_id' => 0, 'author_id' => 91, 'source_value' => 'local://enc', 'original_filename' => 'secret.pdf', 'is_encrypted' => 1 ) );
$enc = $svc->execute_replace( 10, array( 'old_version_id' => 100, 'staged_version_id' => 204, 'expected_revision' => 4, 'idempotency_key' => 'replace-key-0000007', 'expected_sha256' => $plain_sha ), 91 );
check( is_err( $enc, 'library_version_not_ready' ), 'replace refuses a trashed predecessor' );

// Receipt capacity: journal refuses at capacity, never evicts.
$full = array();
for ( $i = 0; $i < 20; $i++ ) $full[] = array( 'idempotency_key' => 'fill-' . $i, 'op_hash' => str_repeat( 'a', 64 ), 'result' => array() );
$db->items[10]['extra_data'] = json_encode( array_merge( json_decode( (string) $db->items[10]['extra_data'], true ), array( 'file_operation_receipts_v1' => $full ) ) );
$cap = $svc->execute_rename( 10, array( 'version_id' => 200, 'file_name' => 'cap.pdf', 'expected_revision' => 4, 'idempotency_key' => 'capacity-key-000001' ), 91 );
check( is_err( $cap, 'item_file_receipt_capacity' ) && 20 === count( receipts_of( $db, 10 ) ), 'receipt journal refuses at capacity without eviction' );

// --- G. Rollback ---------------------------------------------------------------
// Rebuild a clean post-replace state (capacity fill above must not leak in).
$db = fresh_db();
$GLOBALS['local_paths'] = array( 'local://old' => $old_path, 'local://new' => $new_path );
seed_item( $db, 10, 4, array(
	'file_operation_receipts_v1' => array(
		array( 'idempotency_key' => 'replace-key-0000001', 'op_hash' => 'x', 'result' => array( 'command' => 'files/replace-pdf' ) ),
	),
) );
$db->items[10]['thumbnail_path'] = '';
$db->items[10]['og_image_path'] = '';
$db->items[10]['source_value'] = 'local://new';
$db->items[10]['original_filename'] = 'upload.pdf';

$prior_cover = array(
	'thumbnail_path'      => 'covers/a.jpg',
	'thumbnail_id'        => 31,
	'thumbnail_gdrive_id' => 'legacy-drive-prior',
	'og_image_path'       => 'covers/og-a.jpg',
	'og_thumbnail_id'     => 41,
	'provenance'          => array( 'version_id' => 100 ),
);
seed_version( $db, 100, array( 'item_id' => 10, 'source_value' => 'local://old', 'original_filename' => 'old.pdf', 'is_primary' => 0, 'source_metadata' => json_encode( array( 'pdf_replacement' => array( 'schema_version' => 1, 'replaced_by' => 200, 'prior_cover' => $prior_cover ) ) ) ) );
seed_version( $db, 200, array( 'item_id' => 10, 'source_value' => 'local://new', 'original_filename' => 'upload.pdf', 'is_primary' => 1, 'source_version_id' => 100, 'source_metadata' => json_encode( array( 'pdf_replacement' => array( 'schema_version' => 1, 'replaces' => 100 ) ) ) ) );
$svc = new Free_Library_Item_File_Service( null, new Free_Library_Local_Storage() );
$root_before_rollback = item_root_media_tuple( $db->items[10] );
$rb = $svc->execute_rollback( 10, array( 'replacement_version_id' => 200, 'expected_revision' => 4, 'idempotency_key' => 'rollback-key-000001' ), 91 );
check( is_array( $rb ) && 100 === ( $rb['restored_version_id'] ?? 0 ) && 5 === $rb['content_revision'], 'rollback restores predecessor with revision bump' );
check( 1 === (int) $db->versions[100]['is_primary'] && 0 === (int) $db->versions[200]['is_primary'], 'rollback transfers primary back' );
check( item_root_media_tuple_matches( $root_before_rollback, item_root_media_tuple( $db->items[10] ) ), 'rollback leaves the complete retained root media tuple unchanged' );
check( 'covers/a.jpg' === $db->items[10]['thumbnail_path'] && 'covers/og-a.jpg' === $db->items[10]['og_image_path'], 'rollback restores stashed cover tuple' );
check( 31 === $db->items[10]['thumbnail_id'] && 'legacy-drive-prior' === $db->items[10]['thumbnail_gdrive_id'] && 41 === $db->items[10]['og_thumbnail_id'], 'rollback restores positive historical markers on the present schema' );
$extra_rb = json_decode( (string) $db->items[10]['extra_data'], true );
check( 100 === (int) ( $extra_rb['item_pdf_cover_v1']['version_id'] ?? 0 ), 'rollback restores cover provenance' );
check( isset( $db->versions[100] ) && isset( $db->versions[200] ), 'rollback preserves both artifacts' );
$new_meta_rb = json_decode( (string) $db->versions[200]['source_metadata'], true );
check( 100 === (int) ( $new_meta_rb['pdf_replacement']['replaced_by'] ?? 0 ) && ! empty( $new_meta_rb['pdf_replacement_history'] ), 'rollback keeps exact lineage with history' );
check( true === ( $rb['cover_restored'] ?? false ), 'rollback reports guarded cover restore' );

$rb2 = $svc->execute_rollback( 10, array( 'replacement_version_id' => 200, 'expected_revision' => 4, 'idempotency_key' => 'rollback-key-000001' ), 91 );
check( is_array( $rb2 ) && true === ( $rb2['replay'] ?? false ), 'rollback identical replay returns stored receipt' );

$rb3 = $svc->execute_rollback( 10, array( 'replacement_version_id' => 200, 'expected_revision' => 5, 'idempotency_key' => 'rollback-key-000002' ), 91 );
check( is_err( $rb3, 'item_file_rollback_superseded' ), 'rollback after restore is superseded' );

// Markerless rows still support path-only replacement and zero-marker recovery.
$db = fresh_db();

$GLOBALS['local_paths'] = array(
	'local://old' => $old_path,
	'local://new' => $new_path,
);

seed_item( $db, 30, 3, array( 'item_pdf_cover_v1' => array( 'version_id' => 300 ) ) );
$db->items[30]['source_value'] = 'local://old';

$db->items[30]['thumbnail_path'] = 'covers/markerless-before.jpg';
$db->items[30]['og_image_path']  = 'covers/markerless-before-og.jpg';
simulate_absent_item_cover_markers( $db, 30 );
seed_version(
	$db,
	300,
	array(
		'item_id'           => 30,
		'source_value'      => 'local://old',
		'original_filename' => 'old.pdf',
		'is_primary'        => 1,
	)
);
seed_version(
	$db,
	301,
	array(
		'item_id'           => 0,
		'author_id'         => 91,
		'source_value'      => 'local://new',
		'original_filename' => 'upload.pdf',
		'source_hash'       => str_repeat( '9', 64 ),
	)
);

$svc = new Free_Library_Item_File_Service( null, new Free_Library_Local_Storage() );

$markerless_replace = $svc->execute_replace(
	30,
	array(
		'old_version_id'    => 300,
		'staged_version_id' => 301,
		'expected_revision' => 3,
		'idempotency_key'   => 'replace-markerless-01',
		'expected_sha256'   => $new_sha,
	),
	91
);
check( is_array( $markerless_replace ) && 4 === ( $markerless_replace['content_revision'] ?? 0 ) && '' === $db->items[30]['thumbnail_path'] && '' === $db->items[30]['og_image_path'], 'replace succeeds with physically absent cover markers' );
check( ! array_key_exists( 'thumbnail_id', $db->items[30] ) && ! array_key_exists( 'thumbnail_gdrive_id', $db->items[30] ) && ! array_key_exists( 'og_thumbnail_id', $db->items[30] ) && 0 === $db->absent_cover_marker_update_attempts && ! item_updates_write_cover_markers( $db ), 'markerless replacement does not write retired columns' );
$markerless_rollback = $svc->execute_rollback(
	30,
	array(
		'replacement_version_id' => 301,
		'expected_revision'      => 4,
		'idempotency_key'        => 'rollback-markerless-01',
	),
	91
);
check( is_array( $markerless_rollback ) && true === ( $markerless_rollback['cover_restored'] ?? false ) && 5 === ( $markerless_rollback['content_revision'] ?? 0 ) && 'covers/markerless-before.jpg' === $db->items[30]['thumbnail_path'] && 'covers/markerless-before-og.jpg' === $db->items[30]['og_image_path'], 'rollback restores canonical paths when historical markers are empty' );
check( ! array_key_exists( 'thumbnail_id', $db->items[30] ) && ! array_key_exists( 'thumbnail_gdrive_id', $db->items[30] ) && ! array_key_exists( 'og_thumbnail_id', $db->items[30] ) && 0 === $db->absent_cover_marker_update_attempts && ! item_updates_write_cover_markers( $db ), 'markerless rollback omits physically absent marker columns' );

// Nonempty historical markers cannot be silently discarded after contraction.
$absent_marker_values = array(
	'thumbnail_id'        => 7,
	'thumbnail_gdrive_id' => 'historical-drive-ref',
	'og_thumbnail_id'     => 9,
);
foreach ( $absent_marker_values as $missing_marker => $historical_value ) {
	$db = fresh_db();

	$case_item_id   = 60;
	$old_version_id = 600;
	$new_version_id = 601;

	$prior_cover_absent = array(
		'thumbnail_path'      => 'covers/historical.jpg',
		'thumbnail_id'        => 0,
		'thumbnail_gdrive_id' => '',
		'og_image_path'       => 'covers/historical-og.jpg',
		'og_thumbnail_id'     => 0,
		'provenance'          => array( 'version_id' => $old_version_id ),
	);

	$prior_cover_absent[ $missing_marker ] = $historical_value;
	seed_pdf_rollback_case( $db, $case_item_id, $old_version_id, $new_version_id, $prior_cover_absent );
	simulate_absent_item_cover_markers( $db, $case_item_id );

	$item_preimage = $db->items[ $case_item_id ];

	$version_preimage = $db->versions;

	$update_preimage = $db->updates;

	$delete_calls_before = count( Free_Library_Media_Service::$delete_calls );

	$rollbacks_before = $db->rollbacks;

	$commits_before = $db->commits;

	$refusal = ( new Free_Library_Item_File_Service() )->execute_rollback(
		$case_item_id,
		array(
			'replacement_version_id' => $new_version_id,
			'expected_revision'      => 4,
			'idempotency_key'        => 'rollback-marker-refusal-01',
		),
		91
	);
	check( is_err( $refusal, 'item_file_cover_recovery_requires_conversion' ) && 409 === err_status( $refusal ) && 'The file command could not be completed.' === ( $refusal->message ?? '' ), 'rollback refuses nonempty historical marker when its column is absent: ' . $missing_marker );
	check( $item_preimage === $db->items[ $case_item_id ] && $version_preimage === $db->versions && $update_preimage === $db->updates, 'marker recovery refusal preserves item, versions and receipt preimages: ' . $missing_marker );
	$rollback_difference    = $db->rollbacks - $rollbacks_before;
	$commit_difference      = $db->commits - $commits_before;
	$delete_call_difference = count( Free_Library_Media_Service::$delete_calls ) - $delete_calls_before;
	check( 1 === $rollback_difference && 0 === $commit_difference && 0 === $delete_call_difference && 0 === $db->absent_cover_marker_update_attempts, 'marker recovery refusal rolls back without commit or destructive work: ' . $missing_marker );
}

$apply_cover_tuple = new ReflectionMethod( Free_Library_Item_File_Cover_Recovery::class, 'apply_cover_tuple' );

$caller_updates = array( 'preserved_field' => 'unchanged' );

$reflection_args = array( &$caller_updates, $prior_cover_absent, (object) array( 'id' => 70 ) );

$direct_refusal = $apply_cover_tuple->invokeArgs( null, $reflection_args );
check( is_err( $direct_refusal, 'item_file_cover_recovery_requires_conversion' ) && array( 'preserved_field' => 'unchanged' ) === $caller_updates, 'failed cover tuple restore leaves caller updates unchanged' );

// Unrelated cover edit is never overwritten by rollback.
$db = fresh_db();

seed_pdf_rollback_case( $db, 12, 120, 220, $prior_cover );
$db->items[12]['thumbnail_path'] = 'covers/custom.jpg';

simulate_absent_item_cover_markers( $db, 12 );

$svc = new Free_Library_Item_File_Service();

$rb4 = $svc->execute_rollback( 12, array( 'replacement_version_id' => 220, 'expected_revision' => 4, 'idempotency_key' => 'rollback-key-000003' ), 91 );
check( is_array( $rb4 ) && false === ( $rb4['cover_restored'] ?? true ) && 'covers/custom.jpg' === $db->items[12]['thumbnail_path'], 'rollback preserves unrelated cover edit with absent marker columns' );

$old_meta_rb4 = json_decode( (string) $db->versions[120]['source_metadata'], true );

$rollback_history = $old_meta_rb4['pdf_replacement_history'] ?? array();

$last_rollback = end( $rollback_history );
check( true === hash_equals( wp_json_encode( $prior_cover ), wp_json_encode( $last_rollback['prior_cover'] ?? null ) ) && false === ( $last_rollback['cover_restored'] ?? true ), 'unrelated cover keeps the historical tuple in rollback history' );
check( ! array_key_exists( 'thumbnail_id', $db->items[12] ) && ! array_key_exists( 'thumbnail_gdrive_id', $db->items[12] ) && ! array_key_exists( 'og_thumbnail_id', $db->items[12] ) && 0 === $db->absent_cover_marker_update_attempts && ! item_updates_write_cover_markers( $db ), 'unrelated-cover rollback retains markerless schema without marker writes' );

// --- G2. Non-primary replace preserves an unrelated cover ----------------------
$prim_bytes = "%PDF-1.7 primary\n" . str_repeat( 'p', 120 );
$second_bytes = "%PDF-1.7 secondary\n" . str_repeat( 's', 120 );
$st3_bytes = "%PDF-1.7 staged three\n" . str_repeat( 't', 120 );
$st4_bytes = "%PDF-1.7 staged four\n" . str_repeat( 'u', 120 );
$prim_path = write_pdf( 'prim', $prim_bytes );
$second_path = write_pdf( 'second', $second_bytes );
$st3_path = write_pdf( 'st3', $st3_bytes );
$st4_path = write_pdf( 'st4', $st4_bytes );
$GLOBALS['local_paths'] = array( 'local://prim' => $prim_path, 'local://second' => $second_path, 'local://st3' => $st3_path, 'local://st4' => $st4_path );
$db = fresh_db();
seed_item( $db, 20, 1 );
$db->items[20]['source_value'] = 'local://prim';
$db->items[20]['original_filename'] = 'prim.pdf';
$db->items[20]['thumbnail_path'] = 'covers/x.jpg';
$db->items[20]['extra_data'] = json_encode( array( 'item_pdf_cover_v1' => array( 'version_id' => 210 ) ) );
seed_version( $db, 210, array( 'item_id' => 20, 'source_value' => 'local://prim', 'original_filename' => 'prim.pdf', 'is_primary' => 1 ) );
seed_version( $db, 211, array( 'item_id' => 20, 'source_value' => 'local://second', 'original_filename' => 'second.pdf', 'is_primary' => 0 ) );
seed_version( $db, 212, array( 'item_id' => 0, 'author_id' => 91, 'source_value' => 'local://st3', 'original_filename' => 'staged.pdf', 'is_primary' => 1 ) );
seed_version( $db, 213, array( 'item_id' => 0, 'author_id' => 91, 'source_value' => 'local://st4', 'original_filename' => 'preview.pdf' ) );
$svc = new Free_Library_Item_File_Service( null, new Free_Library_Local_Storage() );
$st3_sha = hash( 'sha256', $st3_bytes );
$np = $svc->preview_replace( 20, array( 'old_version_id' => 211, 'staged_version_id' => 213, 'expected_revision' => 1, 'idempotency_key' => 'nonprim-prev-00001', 'expected_sha256' => hash( 'sha256', $st4_bytes ) ), 91 );
check( is_array( $np ) && false === $np['cover_will_clear'], 'preview reports unrelated cover will not clear' );
$nr2 = $svc->execute_replace( 20, array( 'old_version_id' => 211, 'staged_version_id' => 212, 'expected_revision' => 1, 'idempotency_key' => 'nonprim-key-0000001', 'expected_sha256' => $st3_sha ), 91 );
check( is_array( $nr2 ) && false === ( $nr2['cover_cleared'] ?? true ) && 'unrelated_cover_preserved' === ( $nr2['cover_preserve_reason'] ?? '' ), 'non-primary replace preserves unrelated cover' );
check( 'covers/x.jpg' === $db->items[20]['thumbnail_path'], 'non-primary replace leaves cover columns intact' );
$extra_np = json_decode( (string) $db->items[20]['extra_data'], true );
check( 210 === (int) ( $extra_np['item_pdf_cover_v1']['version_id'] ?? 0 ), 'non-primary replace leaves cover provenance intact' );
$meta_211 = json_decode( (string) $db->versions[211]['source_metadata'], true );
check( ! isset( $meta_211['pdf_replacement']['prior_cover'] ), 'non-primary replace stashes no prior cover' );
check( 'local://prim' === $db->items[20]['source_value'] && 1 === (int) $db->versions[210]['is_primary'] && 0 === (int) $db->versions[212]['is_primary'], 'non-primary replace leaves canonical source and primary flags' );
$primaries = 0;
foreach ( array( 210, 211, 212 ) as $vid ) $primaries += (int) $db->versions[ $vid ]['is_primary'];
check( 1 === $primaries, 'staged primary flag never creates a dual primary' );

// --- G3. Non-primary replace clears a cover bound to the old version -----------
$db = fresh_db();
$GLOBALS['local_paths'] = array( 'local://prim' => $prim_path, 'local://second' => $second_path, 'local://st3' => $st3_path );
seed_item( $db, 21, 1 );
$db->items[21]['source_value'] = 'local://prim';
$db->items[21]['original_filename'] = 'prim.pdf';
$db->items[21]['thumbnail_path'] = 'covers/y.jpg';
$db->items[21]['extra_data'] = json_encode( array( 'item_pdf_cover_v1' => array( 'version_id' => 211 ) ) );
seed_version( $db, 210, array( 'item_id' => 21, 'source_value' => 'local://prim', 'original_filename' => 'prim.pdf', 'is_primary' => 1 ) );
seed_version( $db, 211, array( 'item_id' => 21, 'source_value' => 'local://second', 'original_filename' => 'second.pdf', 'is_primary' => 0 ) );
seed_version( $db, 212, array( 'item_id' => 0, 'author_id' => 91, 'source_value' => 'local://st3', 'original_filename' => 'staged.pdf' ) );
$svc = new Free_Library_Item_File_Service( null, new Free_Library_Local_Storage() );
$nr3 = $svc->execute_replace( 21, array( 'old_version_id' => 211, 'staged_version_id' => 212, 'expected_revision' => 1, 'idempotency_key' => 'nonprim-key-0000002', 'expected_sha256' => $st3_sha ), 91 );
check( is_array( $nr3 ) && true === ( $nr3['cover_cleared'] ?? false ), 'replace clears cover bound to old version even when non-primary' );
$meta_211b = json_decode( (string) $db->versions[211]['source_metadata'], true );
check( 'covers/y.jpg' === ( $meta_211b['pdf_replacement']['prior_cover']['thumbnail_path'] ?? '' ), 'bound-cover stash retained as recovery info' );
check( 'local://prim' === $db->items[21]['source_value'], 'bound-cover replacement leaves the retained root source value unchanged' );

// A retained root locator that matches a nonprimary version cannot claim the
// version as primary or authorize clearing an unbound cover.
$db = fresh_db();
seed_item( $db, 22, 1 );
$db->items[22]['source_value']      = 'local://second';
$db->items[22]['original_filename'] = 'second.pdf';
$db->items[22]['thumbnail_path']    = 'covers/root-matching.jpg';
seed_version(
	$db,
	220,
	array(
		'item_id'           => 22,
		'source_value'      => 'local://prim',
		'original_filename' => 'primary.pdf',
		'is_primary'        => 1,
	)
);
seed_version(
	$db,
	221,
	array(
		'item_id'           => 22,
		'source_value'      => 'local://second',
		'original_filename' => 'second.pdf',
		'is_primary'        => 0,
	)
);
seed_version(
	$db,
	222,
	array(
		'item_id'           => 0,
		'author_id'         => 91,
		'source_value'      => 'local://st3',
		'original_filename' => 'staged.pdf',
	)
);
$root_before_nonprimary_replace = item_root_media_tuple( $db->items[22] );
$svc                            = new Free_Library_Item_File_Service( null, new Free_Library_Local_Storage() );
$root_matching_nonprimary       = $svc->execute_replace(
	22,
	array(
		'old_version_id'    => 221,
		'staged_version_id' => 222,
		'expected_revision' => 1,
		'idempotency_key'   => 'root-match-cover-0001',
		'expected_sha256'   => $st3_sha,
	),
	91
);
check( is_array( $root_matching_nonprimary ) && false === ( $root_matching_nonprimary['cover_cleared'] ?? true ), 'root-matching nonprimary replacement preserves an unbound cover' );
check( 'covers/root-matching.jpg' === $db->items[22]['thumbnail_path'] && 0 === (int) $db->versions[221]['is_primary'] && 0 === (int) $db->versions[222]['is_primary'], 'root-matching nonprimary row remains nonprimary with its cover intact' );
check( item_root_media_tuple_matches( $root_before_nonprimary_replace, item_root_media_tuple( $db->items[22] ) ), 'root-matching nonprimary replacement preserves every root media field' );

// --- G4. Chain A->B->C preserves inbound lineage through rollbacks --------------
$ca_bytes = "%PDF-1.7 chain A\n" . str_repeat( 'a', 120 );
$cb_bytes = "%PDF-1.7 chain B\n" . str_repeat( 'b', 120 );
$cc_bytes = "%PDF-1.7 chain C\n" . str_repeat( 'c', 120 );
$ca_path = write_pdf( 'ca', $ca_bytes );
$cb_path = write_pdf( 'cb', $cb_bytes );
$cc_path = write_pdf( 'cc', $cc_bytes );
$GLOBALS['local_paths'] = array( 'local://ca' => $ca_path, 'local://cb' => $cb_path, 'local://cc' => $cc_path );
$db = fresh_db();
seed_item( $db, 30, 1 );
$db->items[30]['source_value'] = 'local://ca';
$db->items[30]['original_filename'] = 'a.pdf';
seed_version( $db, 300, array( 'item_id' => 30, 'source_value' => 'local://ca', 'original_filename' => 'a.pdf', 'is_primary' => 1, 'variant_label' => 'Large print edition' ) );
seed_version( $db, 301, array( 'item_id' => 0, 'author_id' => 91, 'source_value' => 'local://cb', 'original_filename' => 'b.pdf' ) );
seed_version( $db, 302, array( 'item_id' => 0, 'author_id' => 91, 'source_value' => 'local://cc', 'original_filename' => 'c.pdf' ) );
$svc = new Free_Library_Item_File_Service( null, new Free_Library_Local_Storage() );
$op1 = $svc->execute_replace( 30, array( 'old_version_id' => 300, 'staged_version_id' => 301, 'expected_revision' => 1, 'idempotency_key' => 'chain-key-00000001', 'expected_sha256' => hash( 'sha256', $cb_bytes ) ), 91 );
check( is_array( $op1 ) && 2 === $op1['content_revision'], 'chain first replacement succeeds' );
$op2 = $svc->execute_replace( 30, array( 'old_version_id' => 301, 'staged_version_id' => 302, 'expected_revision' => 2, 'idempotency_key' => 'chain-key-00000002', 'expected_sha256' => hash( 'sha256', $cc_bytes ) ), 91 );
check( is_array( $op2 ) && 3 === $op2['content_revision'], 'chain second replacement succeeds' );
check( 'Large print edition' === $db->versions[301]['variant_label'] && 'Large print edition' === $db->versions[302]['variant_label'], 'meaningful display label survives successive file replacements' );
$meta_b = json_decode( (string) $db->versions[301]['source_metadata'], true );
check( 300 === (int) ( $meta_b['pdf_replacement']['replaces'] ?? 0 ) && 302 === (int) ( $meta_b['pdf_replacement']['replaced_by'] ?? 0 ), 'chain middle row merges inbound predecessor with outbound successor' );
$hist_b = $meta_b['pdf_replacement_history'] ?? array();
check( 1 === count( $hist_b ) && 'superseded' === ( $hist_b[0]['event'] ?? '' ) && 300 === (int) ( $hist_b[0]['prior_marker']['replaces'] ?? 0 ), 'chain inbound receipt retained in bounded history' );
$rb_mid = $svc->execute_rollback( 30, array( 'replacement_version_id' => 301, 'expected_revision' => 3, 'idempotency_key' => 'chain-key-00000009' ), 91 );
check( is_err( $rb_mid, 'item_file_rollback_superseded' ), 'chain direct rollback of superseded middle refused' );
check( 3 === (int) $db->items[30]['content_revision'] && 1 === (int) $db->versions[302]['is_primary'], 'chain refused rollback leaves canonical successor' );
$rb_c = $svc->execute_rollback( 30, array( 'replacement_version_id' => 302, 'expected_revision' => 3, 'idempotency_key' => 'chain-key-00000003' ), 91 );
check( is_array( $rb_c ) && 301 === ( $rb_c['restored_version_id'] ?? 0 ) && 4 === $rb_c['content_revision'], 'chain rollback restores middle version' );
$meta_b2 = json_decode( (string) $db->versions[301]['source_metadata'], true );
check( 300 === (int) ( $meta_b2['pdf_replacement']['replaces'] ?? 0 ) && ! isset( $meta_b2['pdf_replacement']['replaced_by'] ), 'chain rollback removes only outbound fields, inbound survives' );
$rb_b = $svc->execute_rollback( 30, array( 'replacement_version_id' => 301, 'expected_revision' => 4, 'idempotency_key' => 'chain-key-00000004' ), 91 );
check( is_array( $rb_b ) && 300 === ( $rb_b['restored_version_id'] ?? 0 ) && 5 === $rb_b['content_revision'], 'chain second rollback restores original' );
$meta_a = json_decode( (string) $db->versions[300]['source_metadata'], true );
check( ! isset( $meta_a['pdf_replacement'] ), 'chain original marker fully cleared after inverse rollback' );
$meta_b3 = json_decode( (string) $db->versions[301]['source_metadata'], true );
check( 300 === (int) ( $meta_b3['pdf_replacement']['replaces'] ?? 0 ), 'chain middle inbound lineage survives full unwind' );
check( 1 === (int) $db->versions[300]['is_primary'] && 'local://ca' === $db->items[30]['source_value'], 'chain unwind restores original canonical source' );
$rb_ooo = $svc->execute_rollback( 30, array( 'replacement_version_id' => 302, 'expected_revision' => 5, 'idempotency_key' => 'chain-key-00000005' ), 91 );
check( is_err( $rb_ooo, 'item_file_rollback_superseded' ), 'chain out-of-order rollback refused' );

// --- G5. Canonical version encryption stays separate from retained root fields ---
$pe_bytes = "%PDF-1.7 plain\n" . str_repeat( 'p', 120 );
$penc_plain = "%PDF-1.7 secret doc\n" . str_repeat( 'q', 120 );
$pe_path = write_pdf( 'pe', $pe_bytes );
$penc_path = write_pdf( 'penc', 'ENC:' . $penc_plain );
$GLOBALS['local_paths'] = array( 'local://pe' => $pe_path, 'local://penc' => $penc_path );
$db = fresh_db();
seed_item( $db, 40, 1 );
$db->items[40]['source_value'] = 'local://pe';
$db->items[40]['original_filename'] = 'pe.pdf';
$db->items[40]['is_encrypted'] = 0;
seed_version( $db, 400, array( 'item_id' => 40, 'source_value' => 'local://pe', 'original_filename' => 'pe.pdf', 'is_primary' => 1, 'is_encrypted' => 0 ) );
seed_version( $db, 410, array( 'item_id' => 0, 'author_id' => 91, 'source_value' => 'local://penc', 'original_filename' => 'enc.pdf.enc', 'is_primary' => 0, 'is_encrypted' => 1 ) );
$svc = new Free_Library_Item_File_Service( null, new Free_Library_Local_Storage() );
$root_before_encrypted_replace = item_root_media_tuple( $db->items[40] );
$enc_rep = $svc->execute_replace( 40, array( 'old_version_id' => 400, 'staged_version_id' => 410, 'expected_revision' => 1, 'idempotency_key' => 'encprop-key-0000001', 'expected_sha256' => hash( 'sha256', $penc_plain ) ), 91 );
check( is_array( $enc_rep ) && 1 === (int) $db->versions[410]['is_encrypted'], 'replace retains encryption identity on the canonical version' );
check( 'enc.pdf' === $db->versions[410]['original_filename'], 'and gives an encrypted upload back the name it had' );
check( item_root_media_tuple_matches( $root_before_encrypted_replace, item_root_media_tuple( $db->items[40] ) ), 'encrypted replace preserves every retained root media field' );
$enc_rb = $svc->execute_rollback( 40, array( 'replacement_version_id' => 410, 'expected_revision' => 2, 'idempotency_key' => 'encprop-key-0000002' ), 91 );
check( is_array( $enc_rb ) && 0 === (int) $db->versions[400]['is_encrypted'], 'rollback retains encryption identity on the restored canonical version' );
check( item_root_media_tuple_matches( $root_before_encrypted_replace, item_root_media_tuple( $db->items[40] ) ), 'encrypted rollback preserves every retained root media field' );

// --- G6. Drive refs stay edit-scoped; local paths never leak --------------------
$g_old_bytes = "%PDF-1.7 drive old\n" . str_repeat( 'g', 120 );
$g_new_bytes = "%PDF-1.7 drive new\n" . str_repeat( 'h', 120 );
$GLOBALS['drive_files'] = array(
	'gdrive-old-id' => array( 'mime' => 'application/pdf', 'bytes' => $g_old_bytes ),
	'gdrive-new-id' => array( 'mime' => 'application/pdf', 'bytes' => $g_new_bytes ),
);
$db = fresh_db();
seed_item( $db, 50, 1 );
$db->items[50]['source_type'] = 'google_drive';
$db->items[50]['source_value'] = 'gdrive-old-id';
$db->items[50]['original_filename'] = 'drive-old.pdf';
seed_version( $db, 500, array( 'item_id' => 50, 'source_type' => 'google_drive', 'source_value' => 'gdrive-old-id', 'original_filename' => 'drive-old.pdf', 'is_primary' => 1, 'source_hash' => hash( 'sha256', 'google_drive:gdrive-old-id' ) ) );
seed_version( $db, 510, array( 'item_id' => 0, 'author_id' => 91, 'source_type' => 'google_drive', 'source_value' => 'gdrive-new-id', 'original_filename' => 'drive-new.pdf', 'source_hash' => hash( 'sha256', 'google_drive:gdrive-new-id' ) ) );
$svc = new Free_Library_Item_File_Service( new File_Test_Drive(), new Free_Library_Local_Storage() );
$g_rep = $svc->execute_replace( 50, array( 'old_version_id' => 500, 'staged_version_id' => 510, 'expected_revision' => 1, 'idempotency_key' => 'drive-key-000000001', 'expected_sha256' => hash( 'sha256', $g_new_bytes ) ), 91 );
check( is_array( $g_rep ), 'drive replace succeeds through bounded provider path' );
$old_ref = $g_rep['old_provider_ref'] ?? array();
$new_ref = $g_rep['new_provider_ref'] ?? array();
check( array( 'source_type', 'source_hash', 'google_drive_id' ) === array_keys( $old_ref ) && 'gdrive-old-id' === $old_ref['google_drive_id'], 'replace exposes old Drive id without paths' );
check( array( 'source_type', 'source_hash', 'google_drive_id' ) === array_keys( $new_ref ) && 'gdrive-new-id' === $new_ref['google_drive_id'], 'replace exposes new Drive id without paths' );
check( ! isset( $new_ref['source_value'] ) && ! isset( $new_ref['path'] ) && ! isset( $old_ref['source_value'] ), 'provider refs never carry locators or paths' );
$g_rb = $svc->execute_rollback( 50, array( 'replacement_version_id' => 510, 'expected_revision' => 2, 'idempotency_key' => 'drive-key-000000002' ), 91 );
check( is_array( $g_rb ) && 'gdrive-old-id' === ( $g_rb['restored_provider_ref']['google_drive_id'] ?? '' ) && 'gdrive-new-id' === ( $g_rb['superseded_provider_ref']['google_drive_id'] ?? '' ), 'rollback reports Drive refs for both artifacts' );
check( hash( 'sha256', 'google_drive:gdrive-new-id' ) === $db->versions[510]['source_hash'], 'drive source hash keeps provider-reference semantics' );

// --- G5. Attached-file trash, restore, and purge -------------------------------
Free_Library_Media_Service::$guard_result = true;
Free_Library_Media_Service::$cleanup_result = true;
Free_Library_Media_Service::$cleanup_throws = false;
$db = fresh_db();
seed_item( $db, 80, 1 );
$db->items[80]['source_type'] = 'local_file';
$db->items[80]['source_value'] = 'local://trash';
$db->items[80]['original_filename'] = 'trash.pdf';
$root_before_trash                  = item_root_media_tuple( $db->items[80] );
seed_version(
	$db,
	800,
	array(
		'item_id'           => 80,
		'source_value'      => 'local://trash',
		'original_filename' => 'trash.pdf',
		'is_primary'        => 1,
		'source_metadata'   => wp_json_encode( array( 'kept' => array( 'yes' => true ) ) ),
	)
);
$db->tocs[800] = array( 'version_id' => 800, 'draft_json' => '[{"id":"keep"}]', 'published_json' => '[{"id":"published"}]' );
$toc_before_trash = $db->tocs[800];
$svc = new Free_Library_Item_File_Service();
$trash_body = array( 'version_id' => 800, 'expected_revision' => 1, 'idempotency_key' => 'trash-key-00000001' );
$path_calls_before_preview = $GLOBALS['get_path_calls'];
$writes_before_preview = count( $db->updates );
$commits_before_preview = $db->commits;
$guards_before_preview = count( Free_Library_Media_Service::$guard_calls );
$preview_trash = $svc->preview_trash( 80, $trash_body, 91 );
$last_media_constructor = end( Free_Library_Media_Service::$constructor_args );
check( is_array( $preview_trash ) && '2026-10-22 12:00:00' === $preview_trash['purge_after'] && ! array_key_exists( 'legacy_source_will_clear', $preview_trash ), 'trash preview reports the deadline without a legacy-source result key' );
check( count( $db->updates ) === $writes_before_preview && $db->commits === $commits_before_preview && $GLOBALS['get_path_calls'] === $path_calls_before_preview && 0 === count( Free_Library_Media_Service::$delete_calls ), 'trash preview performs no writes, provider reads, or deletion staging' );
check( false === $last_media_constructor && count( Free_Library_Media_Service::$guard_calls ) === $guards_before_preview + 1, 'file-service preview constructs Media_Service with storage initialization disabled' );
$trashed = $svc->execute_trash( 80, $trash_body, 91 );
$trash_meta = json_decode( (string) $db->versions[800]['source_metadata'], true );
$trash_marker_keys = array_keys( $trash_meta['file_trash_v1'] ?? array() );
sort( $trash_marker_keys );
$expected_trash_marker_keys = array( 'schema_version', 'trashed_at', 'trashed_by', 'purge_after', 'retention_days', 'previous_is_primary' );
sort( $expected_trash_marker_keys );
check( is_array( $trashed ) && 2 === $trashed['content_revision'] && 'trashed' === $db->versions[800]['readiness_status'] && 0 === (int) $db->versions[800]['is_primary'], 'trash commits readiness and revision together' );
check( 2 === ( $trash_meta['file_trash_v1']['schema_version'] ?? 0 ) && 30 === (int) ( $trash_meta['file_trash_v1']['retention_days'] ?? 0 ) && true === ( $trash_meta['file_trash_v1']['previous_is_primary'] ?? false ) && $expected_trash_marker_keys === $trash_marker_keys, 'trash writes the exact strict schema-2 restoration metadata' );
check( is_array( $trashed ) && item_root_media_tuple_matches( $root_before_trash, item_root_media_tuple( $db->items[80] ) ) && ! array_key_exists( 'legacy_source_cleared', $trashed ), 'trash preserves all root media fields and omits the retired result key' );
check( $toc_before_trash === $db->tocs[800] && array( 'yes' => true ) === ( $trash_meta['kept'] ?? null ), 'trash preserves TOC identity and unrelated metadata' );
$stored_trash_receipts                            = receipts_of( $db, 80 );
$historical_trash_result                          = $stored_trash_receipts[0]['result'];
$historical_trash_result['legacy_source_cleared'] = true;
$stored_trash_receipts[0]['result']               = $historical_trash_result;
$db->items[80]['extra_data']                      = wp_json_encode( array( 'file_operation_receipts_v1' => $stored_trash_receipts ) );
$expected_historical_replay                       = $historical_trash_result;
$expected_historical_replay['replay']             = true;
$expected_historical_replay['content_revision']   = 2;
$expected_historical_replay['expected_revision']  = 2;
$historical_trash_replay                          = $svc->execute_trash( 80, $trash_body, 91 );
check( is_array( $historical_trash_replay ) && hash_equals( wp_json_encode( $expected_historical_replay ), wp_json_encode( $historical_trash_replay ) ), 'replaying a stored historical receipt preserves its exact retired result fields' );
$listed = $svc->list_trash( 80, 91, 200, 0 );
check( is_array( $listed ) && 100 === $listed['limit'] && 2 === $listed['content_revision'] && 800 === $listed['entries'][0]['id'], 'trash listing caps page size and exposes revision' );
check( ! array_key_exists( 'source_value', $listed['entries'][0] ) && ! array_key_exists( 'source_metadata', $listed['entries'][0] ), 'trash listing redacts source locator and raw metadata' );
check( ! array_key_exists( 'origin', $listed['entries'][0] ) && ! array_key_exists( 'details_origin', $listed ), 'trash listing says nothing of where a file came from' );
$restore_body = array( 'version_id' => 800, 'expected_revision' => 2, 'idempotency_key' => 'restore-key-000001' );
$preview_restore = $svc->preview_restore( 80, $restore_body, 91 );
check( is_array( $preview_restore ) && true === $preview_restore['will_become_primary'] && ! array_key_exists( 'will_restore_legacy_source', $preview_restore ), 'restore preview re-proves canonical primary without a legacy-source result key' );
$restored = $svc->execute_restore( 80, $restore_body, 91 );
check( is_array( $restored ) && 3 === $restored['content_revision'] && 'ready' === $db->versions[800]['readiness_status'] && 1 === (int) $db->versions[800]['is_primary'], 'restore returns the same version to ready primary state' );
check( item_root_media_tuple_matches( $root_before_trash, item_root_media_tuple( $db->items[80] ) ) && ! array_key_exists( 'legacy_source_restored', $restored ), 'restore preserves all root media fields and omits the retired result key' );
$restored_meta = json_decode( (string) $db->versions[800]['source_metadata'], true );
check( ! isset( $restored_meta['file_trash_v1'] ) && $toc_before_trash === $db->tocs[800], 'restore removes marker without changing TOC identity' );
$restore_replay = $svc->execute_restore( 80, $restore_body, 91 );
check( is_array( $restore_replay ) && true === ( $restore_replay['replay'] ?? false ) && 3 === $restore_replay['content_revision'], 'restore identical replay is stable' );
check( is_err( $svc->execute_trash( 80, array_merge( $trash_body, array( 'expected_revision' => 1, 'idempotency_key' => 'trash-key-stale-0001' ) ), 91 ), 'item_revision_conflict' ), 'trash rejects stale revision' );
seed_version( $db, 801, array( 'item_id' => 81, 'source_value' => 'local://other', 'original_filename' => 'other.pdf' ) );
check( is_err( $svc->preview_trash( 80, array( 'version_id' => 801, 'expected_revision' => 3, 'idempotency_key' => 'trash-cross-000001' ), 91 ), 'library_version_item_mismatch' ), 'trash rejects cross-item version' );
check( is_err( $svc->preview_trash( 80, array( 'version_id' => 800, 'expected_revision' => 3, 'idempotency_key' => 'trash-forbid-00001' ), 7 ), 'item_file_forbidden' ), 'trash rejects forbidden actor' );

// Same-locator versions preserve the retained root tuple while canonical
// version identity and readiness continue to govern the command.
$db = fresh_db();
seed_item( $db, 83, 1 );
$db->items[83]['source_value'] = 'local://shared';
seed_version( $db, 830, array( 'item_id' => 83, 'source_value' => 'local://shared', 'is_primary' => 1 ) );
seed_version( $db, 831, array( 'item_id' => 83, 'source_value' => 'local://shared', 'is_primary' => 0 ) );
$svc = new Free_Library_Item_File_Service();
$shared_nonprimary = $svc->execute_trash( 83, array( 'version_id' => 831, 'expected_revision' => 1, 'idempotency_key' => 'trash-shared-np-001' ), 91 );
$shared_np_meta = json_decode( (string) $db->versions[831]['source_metadata'], true );
check( is_array( $shared_nonprimary ) && 'local://shared' === $db->items[83]['source_value'] && 'ready' === $db->versions[830]['readiness_status'], 'trashing duplicate nonprimary preserves canonical sibling state and the retained root value' );
check( 2 === ( $shared_np_meta['file_trash_v1']['schema_version'] ?? 0 ) && ! array_key_exists( 'previous_legacy_source', $shared_np_meta['file_trash_v1'] ?? array() ), 'new duplicate-source marker uses schema 2 without a legacy ownership flag' );

$db = fresh_db();
seed_item( $db, 84, 1 );
$db->items[84]['source_value'] = 'local://shared-primary';
seed_version( $db, 840, array( 'item_id' => 84, 'source_value' => 'local://shared-primary', 'is_primary' => 1 ) );
seed_version( $db, 841, array( 'item_id' => 84, 'source_value' => 'local://shared-primary', 'is_primary' => 0 ) );
$svc = new Free_Library_Item_File_Service();
$shared_primary = $svc->execute_trash( 84, array( 'version_id' => 840, 'expected_revision' => 1, 'idempotency_key' => 'trash-shared-p-0001' ), 91 );
check( is_array( $shared_primary ) && 'local://shared-primary' === $db->items[84]['source_value'] && 'ready' === $db->versions[841]['readiness_status'], 'trashing primary preserves another ready row at the same locator' );

$db = fresh_db();
seed_item( $db, 82, 1 );
$db->items[82]['source_value'] = 'local://collision-old';
seed_version( $db, 820, array( 'item_id' => 82, 'source_value' => 'local://collision-old', 'is_primary' => 1 ) );
$svc = new Free_Library_Item_File_Service();
$svc->execute_trash( 82, array( 'version_id' => 820, 'expected_revision' => 1, 'idempotency_key' => 'trash-collision-0001' ), 91 );
seed_version( $db, 821, array( 'item_id' => 82, 'source_value' => 'local://collision-new', 'original_filename' => 'new.pdf', 'is_primary' => 1 ) );
$db->items[82]['source_type']       = 'local_file';
$db->items[82]['source_value'] = 'local://collision-new';
$db->items[82]['original_filename'] = 'new.pdf';
$collision_root                     = item_root_media_tuple( $db->items[82] );
$collision_restore = $svc->execute_restore( 82, array( 'version_id' => 820, 'expected_revision' => 2, 'idempotency_key' => 'restore-collision-001' ), 91 );
check( is_array( $collision_restore ) && 'ready' === $db->versions[820]['readiness_status'] && 0 === (int) $db->versions[820]['is_primary'], 'restore under a newer primary collision stays nonprimary' );
check( item_root_media_tuple_matches( $collision_root, item_root_media_tuple( $db->items[82] ) ) && 1 === (int) $db->versions[821]['is_primary'], 'restore collision preserves the retained root tuple and newer canonical primary' );

$db = fresh_db();
seed_item( $db, 89, 1 );
seed_version( $db, 890, array( 'item_id' => 89, 'readiness_status' => 'trashed', 'source_metadata' => '{"file_trash_v1":{"schema_version":1}}' ) );
$svc = new Free_Library_Item_File_Service();
check( is_err( $svc->preview_restore( 89, array( 'version_id' => 890, 'expected_revision' => 1, 'idempotency_key' => 'restore-malformed-01' ), 91 ), 'item_file_trash_marker_invalid' ), 'restore fails closed on malformed trash marker' );

$strict_schema_marker = array(
	'schema_version'      => 2,
	'trashed_at'          => '2026-09-22 12:00:00',
	'trashed_by'          => 91,
	'purge_after'         => '2026-10-22 12:00:00',
	'retention_days'      => 30,
	'previous_is_primary' => true,
);
$bad_schema_markers   = array(
	'unknown-schema'           => array_merge(
		$strict_schema_marker,
		array( 'schema_version' => 3 )
	),
	'schema-2-extra-key'       => array_merge(
		$strict_schema_marker,
		array( 'previous_legacy_source' => false )
	),
	'schema-1-bad-legacy-type' => array_merge(
		$strict_schema_marker,
		array(
			'schema_version'         => 1,
			'previous_legacy_source' => 'true',
		)
	),
);
$bad_marker_version   = 891;
foreach ( $bad_schema_markers as $index => $marker ) {
	seed_version(
		$db,
		$bad_marker_version,
		array(
			'item_id'          => 89,
			'readiness_status' => 'trashed',
			'source_metadata'  => wp_json_encode( array( 'file_trash_v1' => $marker ) ),
		)
	);
	check(
		is_err(
			$svc->preview_restore(
				89,
				array(
					'version_id'        => $bad_marker_version,
					'expected_revision' => 1,
					'idempotency_key'   => 'restore-bad-schema-' . $index,
				),
				91
			),
			'item_file_trash_marker_invalid'
		),
		'restore rejects malformed trash marker schema: ' . $index
	);
	++$bad_marker_version;
}

// Historical schema-1 metadata remains valid, but its legacy flag never
// repopulates cleared item-root fields.
$db = fresh_db();
seed_item( $db, 88, 1 );
$db->items[88]     = array_merge(
	$db->items[88],
	array(
		'source_type'           => '',
		'source_value'          => '',
		'original_filename'     => '',
		'is_encrypted'          => 0,
		'subtitle_source_type'  => '',
		'subtitle_source_value' => '',
		'subtitle_language'     => '',
	)
);
$historical_root   = item_root_media_tuple( $db->items[88] );
$historical_marker = array(
	'schema_version'         => 1,
	'trashed_at'             => '2026-09-22 12:00:00',
	'trashed_by'             => 91,
	'purge_after'            => '2026-10-22 12:00:00',
	'retention_days'         => 30,
	'previous_is_primary'    => true,
	'previous_legacy_source' => true,
);
seed_version(
	$db,
	880,
	array(
		'item_id'           => 88,
		'source_type'       => 'local_file',
		'source_value'      => 'local://historical',
		'original_filename' => 'historical.pdf',
		'is_encrypted'      => 1,
		'is_primary'        => 0,
		'readiness_status'  => 'trashed',
		'source_metadata'   => wp_json_encode( array( 'file_trash_v1' => $historical_marker ) ),
	)
);
$svc                         = new Free_Library_Item_File_Service();
$historical_version_preimage = $db->versions[880];
$historical_decrypt_calls    = $GLOBALS['item_file_decrypt_calls'] ?? 0;
$historical_restore_body     = array(
	'version_id'        => 880,
	'expected_revision' => 1,
	'idempotency_key'   => 'restore-historical-v1-01',
);
$historical_preview          = $svc->preview_restore( 88, $historical_restore_body, 91 );
$historical_restore          = $svc->execute_restore( 88, $historical_restore_body, 91 );
check( is_array( $historical_preview ) && true === $historical_preview['will_become_primary'] && ! array_key_exists( 'will_restore_legacy_source', $historical_preview ), 'valid historical schema-1 marker previews canonical primary recovery only' );
check( is_array( $historical_restore ) && 'ready' === $db->versions[880]['readiness_status'] && 1 === (int) $db->versions[880]['is_primary'], 'historical schema-1 marker restores canonical readiness and primary' );
check( item_root_media_tuple_matches( $historical_root, item_root_media_tuple( $db->items[88] ) ) && ! array_key_exists( 'legacy_source_restored', $historical_restore ), 'historical schema-1 recovery leaves empty root fields empty' );
$historical_version_postimage                     = $historical_version_preimage;
$historical_version_postimage['readiness_status'] = 'ready';
$historical_version_postimage['is_primary']       = 1;
$historical_version_postimage['source_metadata']  = wp_json_encode( array() );
check( $historical_version_postimage === $db->versions[880] && ( $GLOBALS['item_file_decrypt_calls'] ?? 0 ) === $historical_decrypt_calls, 'encrypted schema-1 restore preserves the entire source/encryption tuple and performs no byte conversion' );

// A root-matching nonprimary version remains nonprimary after trash/restore.
$db = fresh_db();
seed_item( $db, 85, 1 );
$db->items[85]['source_value'] = 'local://nonprimary';
$db->items[85]['original_filename'] = 'nonprimary.pdf';
$nonprimary_root                    = item_root_media_tuple( $db->items[85] );
seed_version( $db, 850, array( 'item_id' => 85, 'source_value' => 'local://nonprimary', 'original_filename' => 'nonprimary.pdf', 'is_primary' => 0 ) );
$svc = new Free_Library_Item_File_Service();
$svc->execute_trash( 85, array( 'version_id' => 850, 'expected_revision' => 1, 'idempotency_key' => 'trash-nonprimary-001' ), 91 );
$nonprimary_marker = json_decode( (string) $db->versions[850]['source_metadata'], true );
$nonprimary_restore = $svc->execute_restore( 85, array( 'version_id' => 850, 'expected_revision' => 2, 'idempotency_key' => 'restore-nonprimary-01' ), 91 );
check( false === ( $nonprimary_marker['file_trash_v1']['previous_is_primary'] ?? true ) && ! array_key_exists( 'previous_legacy_source', $nonprimary_marker['file_trash_v1'] ?? array() ), 'schema-2 trash marker stores only canonical primary history' );
check( is_array( $nonprimary_restore ) && 0 === (int) $db->versions[850]['is_primary'] && item_root_media_tuple_matches( $nonprimary_root, item_root_media_tuple( $db->items[85] ) ), 'restore keeps a root-matching version nonprimary and leaves all root fields unchanged' );

// Purge is explicit, blocked until expiry/references clear, transactional, and
// reports cleanup that remains scheduled after the database commit.
$db = fresh_db();
seed_item( $db, 86, 1 );
$db->items[86]['source_value'] = 'local://purge';
seed_version( $db, 860, array( 'item_id' => 86, 'source_value' => 'local://purge', 'is_primary' => 1 ) );
$svc = new Free_Library_Item_File_Service();
$purge_trash = $svc->execute_trash( 86, array( 'version_id' => 860, 'expected_revision' => 1, 'idempotency_key' => 'purge-trash-000001', 'retention_days' => 1 ), 91 );
$purge_body = array( 'version_id' => 860, 'expected_revision' => 2, 'idempotency_key' => 'purge-key-0000001' );
$delete_calls_before = count( Free_Library_Media_Service::$delete_calls );
check( is_array( $purge_trash ) && is_err( $svc->preview_purge( 86, $purge_body, 91 ), 'item_file_retention_not_expired' ) && count( Free_Library_Media_Service::$delete_calls ) === $delete_calls_before, 'purge before expiry is denied without staging deletion' );
$GLOBALS['test_now'] = '2026-09-23 12:00:00';
$db->annotations[] = array( 'id' => 1, 'version_id' => 860 );
check( is_err( $svc->preview_purge( 86, $purge_body, 91 ), 'item_file_annotations_block_purge' ), 'purge fails closed while version annotations exist' );
$db->annotations = array();
$purge_guard_preimage = array( $db->items, $db->versions, $db->tocs );
foreach ( array( 'reference', 'constructor' ) as $purge_guard_failure ) {
	Free_Library_Media_Service::$guard_result       = new WP_Error( 'synthetic_media_reference_busy', 'Referenced.', array( 'status' => 409 ) );
	Free_Library_Media_Service::$constructor_throws = 'constructor' === $purge_guard_failure;
	$purge_guard_code                               = 'constructor' === $purge_guard_failure ? 'item_file_media_guard_unavailable' : 'synthetic_media_reference_busy';
	$guard_preview                                  = $svc->preview_purge( 86, $purge_body, 91 );
	$guard_execute                                  = $svc->execute_purge( 86, $purge_body, 91 );
	check( is_err( $guard_preview, $purge_guard_code ) && is_err( $guard_execute, $purge_guard_code ), 'Media acquisition and reference errors preserve their finite preview/execute refusal.' );
	check( array( $db->items, $db->versions, $db->tocs ) === $purge_guard_preimage && array() === Free_Library_Media_Service::$delete_calls, 'Media guard refusal preserves complete catalogue rows and stages no deletion.' );
}
Free_Library_Media_Service::$guard_result       = true;
Free_Library_Media_Service::$constructor_throws = false;
$preview_purge                                  = $svc->preview_purge( 86, $purge_body, 91 );
check( is_array( $preview_purge ) && 0 === count( Free_Library_Media_Service::$delete_calls ), 'expired purge preview remains read-only' );
$db->fail_table = 'items';
$failed_purge = $svc->execute_purge( 86, $purge_body, 91 );
$db->fail_table = '';
check( is_wp_error( $failed_purge ) && 2 === (int) $db->items[86]['content_revision'] && 'trashed' === $db->versions[860]['readiness_status'], 'purge staging and receipt roll back together on transactional failure' );
check( 'item_file_database_unavailable' === $failed_purge->get_error_code() && 500 === (int) ( $failed_purge->get_error_data()['status'] ?? 0 ), 'a failed CAS write is reported as a database failure, not a revision conflict' );
check( array( array( 860 ), 86, true ) === end( Free_Library_Media_Service::$delete_calls ), 'purge uses owned Media_Service deferred-delete contract' );
Free_Library_Media_Service::$cleanup_result = false;
$purged_pending = $svc->execute_purge( 86, $purge_body, 91 );
check( is_array( $purged_pending ) && true === $purged_pending['pending_cleanup'] && 'item_file_cleanup_unconfirmed' === $purged_pending['cleanup_code'] && 3 === $purged_pending['content_revision'], 'postcommit cleanup failure is reported as pending, not rolled back' );
$pending_replay = $svc->execute_purge( 86, $purge_body, 91 );
check( is_array( $pending_replay ) && true === $pending_replay['replay'] && true === $pending_replay['pending_cleanup'], 'purge replay refreshes its staged cleanup state' );

$db = fresh_db();
seed_item( $db, 87, 1 );
$db->items[87]['source_value'] = 'local://purge-throw';
seed_version( $db, 870, array( 'item_id' => 87, 'source_value' => 'local://purge-throw', 'is_primary' => 1 ) );
$svc = new Free_Library_Item_File_Service();
$GLOBALS['test_now'] = '2026-09-22 12:00:00';
$svc->execute_trash( 87, array( 'version_id' => 870, 'expected_revision' => 1, 'idempotency_key' => 'purge-trash-throw-1', 'retention_days' => 1 ), 91 );
$GLOBALS['test_now'] = '2026-09-23 12:00:00';
Free_Library_Media_Service::$cleanup_result = true;
Free_Library_Media_Service::$cleanup_throws = true;
$throw_body = array( 'version_id' => 870, 'expected_revision' => 2, 'idempotency_key' => 'purge-throw-key-01' );
$thrown_cleanup = $svc->execute_purge( 87, $throw_body, 91 );
$thrown_replay = $svc->execute_purge( 87, $throw_body, 91 );
check( is_array( $thrown_cleanup ) && true === $thrown_cleanup['pending_cleanup'] && 'item_file_cleanup_unconfirmed' === $thrown_cleanup['cleanup_code'], 'postcommit cleanup exception preserves honest purge receipt' );
check( is_array( $thrown_replay ) && true === $thrown_replay['replay'] && true === $thrown_replay['pending_cleanup'], 'cleanup exception remains accurately pending on replay' );
Free_Library_Media_Service::$cleanup_throws = false;
Free_Library_Media_Service::$cleanup_result = true;
$db = fresh_db();
seed_item( $db, 93, 1 );
$db->items[93]['source_value'] = 'local://after-deadline';
seed_version( $db, 930, array( 'item_id' => 93, 'source_value' => 'local://after-deadline', 'is_primary' => 1 ) );
$svc = new Free_Library_Item_File_Service();
$GLOBALS['test_now'] = '2026-09-22 12:00:00';
$svc->execute_trash( 93, array( 'version_id' => 930, 'expected_revision' => 1, 'idempotency_key' => 'trash-after-deadline-1', 'retention_days' => 1 ), 91 );
$GLOBALS['test_now'] = '2026-09-23 12:00:00';
$restore_after_deadline = $svc->execute_restore( 93, array( 'version_id' => 930, 'expected_revision' => 2, 'idempotency_key' => 'restore-after-deadline-1' ), 91 );
check( is_array( $restore_after_deadline ) && 'ready' === $db->versions[930]['readiness_status'], 'restore remains available after deadline until purge commits' );
$GLOBALS['test_now'] = '2026-09-22 12:00:00';

// --- G6. PDF and EPUB replacement retention and format validation ----------------
$GLOBALS['local_paths'] = array( 'local://old' => $old_path, 'local://new' => $new_path );
$db = fresh_db();
seed_item( $db, 92, 1 );
$db->items[92]['source_value'] = 'local://old';
seed_version( $db, 920, array( 'item_id' => 92, 'source_value' => 'local://old', 'original_filename' => 'old.pdf', 'is_primary' => 1 ) );
seed_version( $db, 921, array( 'item_id' => 0, 'author_id' => 91, 'source_value' => 'local://new', 'original_filename' => 'new.pdf' ) );
$svc = new Free_Library_Item_File_Service( null, new Free_Library_Local_Storage() );
$pdf_indefinite = $svc->execute_replace( 92, array( 'old_version_id' => 920, 'staged_version_id' => 921, 'expected_revision' => 1, 'idempotency_key' => 'pdf-null-retention-1', 'expected_sha256' => $new_sha, 'retention_days' => null ), 91 );
$pdf_indefinite_meta = json_decode( (string) $db->versions[920]['source_metadata'], true );
check( is_array( $pdf_indefinite ) && 'ready' === $db->versions[920]['readiness_status'] && ! isset( $pdf_indefinite_meta['file_trash_v1'] ), 'PDF explicit null retention keeps predecessor ready and unmarked' );

$old_epub_path = write_epub( 'old-book', 'Old book' );
$new_epub_path = write_epub( 'new-book', 'New book' );
$invalid_epub_path = write_pdf( 'invalid-epub', "%PDF-1.7\nnot an EPUB archive\n" );
$GLOBALS['local_paths'] = array(
	'local://old-epub' => $old_epub_path,
	'local://new-epub' => $new_epub_path,
	'local://invalid-epub' => $invalid_epub_path,
	'local://digest-epub' => $new_epub_path,
);
$db = fresh_db();
seed_item( $db, 88, 1 );
$db->items[88]['source_type']       = 'local_file';
$db->items[88]['source_value'] = 'local://old-epub';
$db->items[88]['original_filename'] = 'old.epub';
seed_version( $db, 880, array( 'item_id' => 88, 'file_type' => 'epub', 'source_value' => 'local://old-epub', 'original_filename' => 'old.epub', 'is_primary' => 1 ) );
seed_version( $db, 881, array( 'item_id' => 0, 'author_id' => 91, 'file_type' => 'application/epub+zip', 'source_value' => 'local://new-epub', 'original_filename' => 'new.epub' ) );
$svc = new Free_Library_Item_File_Service( null, new Free_Library_Local_Storage() );
$new_epub_sha = hash_file( 'sha256', $new_epub_path );
$db->editions = array(
	array( 'id' => 1, 'version_id' => 880, 'request_hash' => str_repeat( 'd', 64 ), 'kind' => 'text', 'source_format' => 'pdf', 'published_at' => '2026-01-01 00:00:00' ),
);
$epub_body = array( 'old_version_id' => 880, 'staged_version_id' => 881, 'expected_revision' => 1, 'idempotency_key' => 'epub-replace-key-01', 'expected_sha256' => $new_epub_sha );
check( is_err( $svc->preview_replace_epub( 88, $epub_body, 91 ), 'item_file_rights_missing' ) && is_err( $svc->execute_replace_epub( 88, $epub_body, 91 ), 'item_file_rights_missing' ), 'a corrected e-book is not offered while the item states no rights' );
$db->items[88]['extra_data'] = json_encode( array( 'rights' => array( 'basis' => 'own' ) ) );
$epub_replaced = $svc->execute_replace_epub( 88, $epub_body, 91 );
$epub_old_meta = json_decode( (string) $db->versions[880]['source_metadata'], true );
$epub_new_meta = json_decode( (string) $db->versions[881]['source_metadata'], true );
check( is_array( $epub_replaced ) && 2 === $epub_replaced['content_revision'] && 'trashed' === $db->versions[880]['readiness_status'], 'EPUB replacement uses default predecessor trash lifecycle' );
check( array( 880, 881 ) === array_column( $db->editions, 'version_id' ) && 'text' === $db->editions[1]['kind'] && 'sha256:' . $new_epub_sha === $db->editions[1]['content_hash'], 'a corrected e-book keeps the record of what it was made of' );
check( 30 === (int) ( $epub_old_meta['file_trash_v1']['retention_days'] ?? 0 ) && 880 === (int) ( $epub_new_meta['epub_replacement']['replaces'] ?? 0 ), 'EPUB replacement records lineage and default deadline' );
check( $new_epub_sha === ( $epub_new_meta['epub_verified_receipt']['sha256'] ?? '' ) && 'ready' === $db->versions[881]['readiness_status'], 'EPUB replacement validates bytes and stores plaintext digest' );
check( is_err( $svc->preview_rollback( 88, array( 'replacement_version_id' => 881, 'expected_revision' => 2, 'idempotency_key' => 'cross-format-rollback-1' ), 91 ), 'item_file_not_a_replacement' ), 'PDF rollback refuses EPUB lineage' );
$epub_rollback_body = array( 'replacement_version_id' => 881, 'expected_revision' => 2, 'idempotency_key' => 'epub-rollback-key-01' );
$epub_stated = $db->items[88]['extra_data'];
$db->items[88]['extra_data'] = json_encode( array_diff_key( json_decode( (string) $epub_stated, true ), array( 'rights' => 1 ) ) );
check( is_err( $svc->preview_rollback_epub( 88, $epub_rollback_body, 91 ), 'item_file_rights_missing' ) && is_err( $svc->execute_rollback_epub( 88, $epub_rollback_body, 91 ), 'item_file_rights_missing' ) && 'trashed' === $db->versions[880]['readiness_status'], 'nor does a rollback bring one back without them' );
$db->items[88]['extra_data'] = $epub_stated;
$epub_rollback_preview = $svc->preview_rollback_epub( 88, $epub_rollback_body, 91 );
$epub_rolled_back = $svc->execute_rollback_epub( 88, $epub_rollback_body, 91 );
$epub_restored_meta = json_decode( (string) $db->versions[880]['source_metadata'], true );
check( is_array( $epub_rollback_preview ) && is_array( $epub_rolled_back ) && 880 === $epub_rolled_back['restored_version_id'] && 'ready' === $db->versions[880]['readiness_status'], 'EPUB rollback restores its validated trashed predecessor' );
check( ! isset( $epub_restored_meta['file_trash_v1'] ) && 'trashed' === $db->versions[881]['readiness_status'], 'EPUB rollback clears predecessor marker and trashes displaced successor' );
seed_version( $db, 882, array( 'item_id' => 0, 'author_id' => 91, 'file_type' => 'epub', 'source_value' => 'local://invalid-epub', 'original_filename' => 'bad.epub' ) );
$bad_epub = $svc->execute_replace_epub( 88, array( 'old_version_id' => 880, 'staged_version_id' => 882, 'expected_revision' => 3, 'idempotency_key' => 'epub-badsig-key-001', 'expected_sha256' => hash_file( 'sha256', $invalid_epub_path ) ), 91 );
check( is_err( $bad_epub, 'item_file_invalid_epub' ) && 3 === (int) $db->items[88]['content_revision'], 'EPUB replacement rejects a bad ZIP signature before mutation' );
seed_version( $db, 883, array( 'item_id' => 0, 'author_id' => 91, 'file_type' => 'epub', 'source_value' => 'local://digest-epub', 'original_filename' => 'digest.epub' ) );
$bad_digest = $svc->execute_replace_epub( 88, array( 'old_version_id' => 880, 'staged_version_id' => 883, 'expected_revision' => 3, 'idempotency_key' => 'epub-baddigest-01', 'expected_sha256' => str_repeat( '0', 64 ) ), 91 );
check( is_err( $bad_digest, 'item_file_hash_mismatch' ) && 0 === (int) $db->versions[883]['item_id'], 'EPUB replacement rejects digest mismatch without consuming staged row' );

$db = fresh_db();
seed_item( $db, 90, 1 );
$db->items[90]['source_value'] = 'local://old-epub';
seed_version( $db, 900, array( 'item_id' => 90, 'file_type' => 'epub', 'source_value' => 'local://old-epub', 'original_filename' => 'old.epub', 'is_primary' => 1 ) );
seed_version( $db, 901, array( 'item_id' => 0, 'author_id' => 91, 'file_type' => 'epub', 'source_value' => 'local://new-epub', 'original_filename' => 'new.epub' ) );
$svc = new Free_Library_Item_File_Service( null, new Free_Library_Local_Storage() );
$epub_indefinite = $svc->execute_replace_epub( 90, array( 'old_version_id' => 900, 'staged_version_id' => 901, 'expected_revision' => 1, 'idempotency_key' => 'epub-null-retention-1', 'expected_sha256' => $new_epub_sha, 'retention_days' => null ), 91 );
$epub_indefinite_meta = json_decode( (string) $db->versions[900]['source_metadata'], true );
check( is_array( $epub_indefinite ) && 'ready' === $db->versions[900]['readiness_status'] && ! isset( $epub_indefinite_meta['file_trash_v1'] ), 'EPUB explicit null retention keeps predecessor ready and unmarked' );

// An upload that the server encrypted is stored as `new.epub.enc` and is taken in under the name it had.
$cipher_epub_path = $new_epub_path . '.enc';
file_put_contents( $cipher_epub_path, 'ENC:' . file_get_contents( $new_epub_path ) );
$GLOBALS['local_paths']['local://cipher-epub'] = $cipher_epub_path;
seed_item( $db, 91, 1 );
$db->items[91]['source_value'] = 'local://old-epub';
seed_version( $db, 910, array( 'item_id' => 91, 'file_type' => 'epub', 'source_value' => 'local://old-epub', 'original_filename' => 'old.epub', 'is_primary' => 1 ) );
$upload = array( 'item_id' => 0, 'author_id' => 91, 'file_type' => 'epub', 'source_value' => 'local://cipher-epub', 'original_filename' => 'new.epub.enc', 'is_encrypted' => 1 );
seed_version( $db, 911, $upload );
// A contents list was read from it when it came.
$contents = static function ( int $id ) use ( $db ): void {
	$json = '[{"id":"one","label":"One","children":[]}]';
	$db->tocs[ $id ] = array( 'version_id' => $id, 'draft_json' => $json, 'draft_content_hash' => hash( 'sha256', $json ), 'draft_source_fingerprint' => ( new Free_Library_Version_TOC_Service() )->source_fingerprint( (object) $db->versions[ $id ] ) );
};
$current = static fn( int $id ): bool => ( new Free_Library_Version_TOC_Service() )->source_fingerprint( (object) $db->versions[ $id ] ) === $db->tocs[ $id ]['draft_source_fingerprint'];
$contents( 911 );
$ask = array( 'staged_version_id' => 911, 'expected_revision' => 1, 'idempotency_key' => 'epub-encrypted-attach', 'expected_sha256' => $new_epub_sha );
check( is_array( $svc->preview_attach_epub( 91, $ask, 91 ) ) && is_array( $svc->execute_attach_epub( 91, $ask, 91 ) ) && 'new.epub' === $db->versions[911]['original_filename'], 'an encrypted e-book is attached under its own name' );
check( $current( 911 ), 'and its contents list is still of this file' );
seed_version( $db, 912, $upload );
$contents( 912 );
$ask = array( 'old_version_id' => 910, 'staged_version_id' => 912, 'expected_revision' => 2, 'idempotency_key' => 'epub-encrypted-replace', 'expected_sha256' => $new_epub_sha );
check( is_array( $svc->execute_replace_epub( 91, $ask, 91 ) ) && 'new.epub' === $db->versions[912]['original_filename'], 'and replaces another one under it' );
check( $current( 912 ) && isset( json_decode( (string) $db->versions[912]['source_metadata'], true )['epub_replacement'] ), 'with its contents list and the mark of the replacement' );
check( 'new.epub.enc' === Free_Library_Item_File_Service::uploaded_name( (object) array( 'original_filename' => 'new.epub.enc', 'is_encrypted' => 0 ) ), 'the ending of a file that is not encrypted is its own' );
@unlink( $cipher_epub_path );

@unlink( $old_epub_path );
@unlink( $new_epub_path );
@unlink( $invalid_epub_path );

// --- G7. Reader withdrawal keeps a version ready and referenced ------------------
check( is_err( Free_Library_Item_File_Service::normalize_withdraw( array( 'version_id' => 951, 'expected_revision' => 1, 'idempotency_key' => 'withdraw-key-000001', 'retention_days' => 30 ) ), 'item_file_unknown_field' ), 'withdraw rejects trash-only retention field' );
check( is_err( Free_Library_Item_File_Service::normalize_reinstate( array( 'version_id' => 951, 'idempotency_key' => 'reinstate-key-00001' ) ), 'item_file_revision_required' ), 'reinstate requires the item revision' );
check( Free_Library_Version_Withdrawal::is_withdrawn( array( 'source_metadata' => '{"reader_withdrawal_v1":{"schema_version":1}}' ) ) && Free_Library_Version_Withdrawal::is_withdrawn( (object) array( 'source_metadata' => array( 'reader_withdrawal_v1' => 'damaged' ) ) ), 'any present withdrawal marker hides a row from readers' );
check( ! Free_Library_Version_Withdrawal::is_withdrawn( array( 'source_metadata' => 'not json' ) ) && ! Free_Library_Version_Withdrawal::is_withdrawn( array() ) && ! Free_Library_Version_Withdrawal::is_withdrawn( 'row' ), 'absent, invalid or missing metadata is not withdrawn' );
check( "JSON_CONTAINS_PATH(IF(JSON_VALID(v.source_metadata), v.source_metadata, '{}'), 'one', '$.reader_withdrawal_v1') = 0" === Free_Library_Version_Withdrawal::sql_offered_predicate( 'v' ) && false === strpos( Free_Library_Version_Withdrawal::sql_offered_predicate( "v; DROP" ), ';' ), 'the SQL offered predicate reads the marker and accepts identifier aliases only' );

Free_Library_Media_Service::$guard_result = new WP_Error( 'library_media_referenced_by_lms', 'Referenced by a published course revision.', array( 'status' => 409 ) );
Free_Library_Media_Service::$guard_calls  = array();
$delete_calls_before_withdraw             = count( Free_Library_Media_Service::$delete_calls );
$db = fresh_db();
seed_item( $db, 95, 1 );
seed_version( $db, 950, array( 'item_id' => 95, 'source_value' => 'local://current', 'original_filename' => 'current.epub', 'file_type' => 'epub', 'is_primary' => 1 ) );
seed_version( $db, 951, array( 'item_id' => 95, 'source_value' => 'local://earlier', 'original_filename' => 'earlier.epub', 'file_type' => 'epub', 'variant_label' => 'Superseded EPUB', 'source_metadata' => wp_json_encode( array( 'epub_replacement' => array( 'schema_version' => 1, 'replaces' => 940 ) ) ) ) );
seed_version( $db, 952, array( 'item_id' => 95, 'source_value' => 'local://captions', 'original_filename' => 'captions.vtt', 'file_type' => 'text/vtt', 'version_role' => 'subtitle' ) );
seed_version( $db, 953, array( 'item_id' => 95, 'readiness_status' => 'trashed', 'source_metadata' => '{"file_trash_v1":{"schema_version":2}}' ) );
seed_version( $db, 959, array( 'item_id' => 96, 'source_value' => 'local://other' ) );
$db->tocs[951]       = array( 'version_id' => 951, 'draft_json' => '[{"id":"keep"}]', 'published_json' => '[{"id":"published"}]' );
$toc_before_withdraw = $db->tocs[951];
$svc                 = new Free_Library_Item_File_Service();
$withdraw_body       = array( 'version_id' => 951, 'expected_revision' => 1, 'idempotency_key' => 'withdraw-key-000001' );
$writes_before       = count( $db->updates );
$commits_before      = $db->commits;
$preview_withdraw    = $svc->preview_withdraw( 95, $withdraw_body, 91 );
check( is_array( $preview_withdraw ) && 'files/withdraw' === $preview_withdraw['command'] && true === $preview_withdraw['withdrawn'] && 1 === $preview_withdraw['content_revision'], 'withdraw preview reports the intended state and current revision' );
check( count( $db->updates ) === $writes_before && $db->commits === $commits_before, 'withdraw preview performs no writes' );
$cache_bumps_before = $GLOBALS['cache_bumps'];
$withdrawn          = $svc->execute_withdraw( 95, $withdraw_body, 91 );
$withdrawn_meta     = json_decode( (string) $db->versions[951]['source_metadata'], true );
check( is_array( $withdrawn ) && 2 === $withdrawn['content_revision'] && 2 === $withdrawn['expected_revision'] && true === $withdrawn['withdrawn'] && false === $withdrawn['replay'], 'withdraw commits the marker and the next item revision together' );
check( 'ready' === $db->versions[951]['readiness_status'] && 0 === (int) $db->versions[951]['is_primary'] && 95 === (int) $db->versions[951]['item_id'] && 'local://earlier' === $db->versions[951]['source_value'], 'a withdrawn version stays ready, attached and resolvable' );
check( array( 'schema_version' => 1, 'withdrawn_at' => '2026-09-22 12:00:00', 'withdrawn_by' => 91 ) === ( $withdrawn_meta['reader_withdrawal_v1'] ?? null ) && 940 === ( $withdrawn_meta['epub_replacement']['replaces'] ?? 0 ), 'withdraw writes the exact schema-1 marker and keeps unrelated metadata' );
check( $toc_before_withdraw === $db->tocs[951] && 'ready' === $db->versions[950]['readiness_status'] && 1 === (int) $db->versions[950]['is_primary'], 'withdraw keeps the TOC and the primary sibling untouched' );
check( array() === Free_Library_Media_Service::$guard_calls && $delete_calls_before_withdraw === count( Free_Library_Media_Service::$delete_calls ), 'withdraw never consults the deletion reference guard, so a course-referenced file can be withdrawn' );
check( $GLOBALS['cache_bumps'] > $cache_bumps_before, 'withdraw invalidates the public item cache' );
$withdraw_replay = $svc->execute_withdraw( 95, $withdraw_body, 91 );
check( is_array( $withdraw_replay ) && true === $withdraw_replay['replay'] && 2 === $withdraw_replay['content_revision'], 'an identical withdraw replays its receipt' );
check( is_err( $svc->execute_withdraw( 95, array( 'version_id' => 951, 'expected_revision' => 2, 'idempotency_key' => 'withdraw-again-00001' ), 91 ), 'item_file_already_withdrawn' ), 'withdrawing twice is refused' );
check( is_err( $svc->preview_withdraw( 95, array( 'version_id' => 950, 'expected_revision' => 2, 'idempotency_key' => 'withdraw-primary-001' ), 91 ), 'item_file_withdraw_primary' ) && is_err( $svc->execute_withdraw( 95, array( 'version_id' => 950, 'expected_revision' => 2, 'idempotency_key' => 'withdraw-primary-002' ), 91 ), 'item_file_withdraw_primary' ) && 1 === (int) $db->versions[950]['is_primary'], 'a primary version cannot be withdrawn' );
check( is_err( $svc->preview_withdraw( 95, array( 'version_id' => 952, 'expected_revision' => 2, 'idempotency_key' => 'withdraw-caption-001' ), 91 ), 'item_file_withdraw_role_unsupported' ), 'subtitle tracks keep their own lifecycle' );
check( is_err( $svc->preview_withdraw( 95, array( 'version_id' => 953, 'expected_revision' => 2, 'idempotency_key' => 'withdraw-trashed-001' ), 91 ), 'library_version_not_ready' ), 'a trashed version cannot be withdrawn' );
check( is_err( $svc->preview_withdraw( 95, array( 'version_id' => 959, 'expected_revision' => 2, 'idempotency_key' => 'withdraw-cross-00001' ), 91 ), 'library_version_item_mismatch' ), 'withdraw rejects another item\'s version' );
check( is_err( $svc->execute_withdraw( 95, array( 'version_id' => 951, 'expected_revision' => 1, 'idempotency_key' => 'withdraw-stale-00001' ), 91 ), 'item_revision_conflict' ), 'withdraw rejects a stale revision' );
check( is_err( $svc->preview_withdraw( 95, $withdraw_body, 7 ), 'item_file_forbidden' ), 'withdraw rejects an actor without edit permission' );

$reinstate_body    = array( 'version_id' => 951, 'expected_revision' => 2, 'idempotency_key' => 'reinstate-key-00001' );
$preview_reinstate = $svc->preview_reinstate( 95, $reinstate_body, 91 );
check( is_array( $preview_reinstate ) && 'files/reinstate' === $preview_reinstate['command'] && false === $preview_reinstate['withdrawn'], 'reinstate preview reports the intended state' );
$reinstated     = $svc->execute_reinstate( 95, $reinstate_body, 91 );
$reinstate_meta = json_decode( (string) $db->versions[951]['source_metadata'], true );
check( is_array( $reinstated ) && 3 === $reinstated['content_revision'] && false === $reinstated['withdrawn'] && ! isset( $reinstate_meta['reader_withdrawal_v1'] ), 'reinstate removes the marker with the next item revision' );
check( 0 === (int) $db->versions[951]['is_primary'] && 'ready' === $db->versions[951]['readiness_status'] && 940 === ( $reinstate_meta['epub_replacement']['replaces'] ?? 0 ) && $toc_before_withdraw === $db->tocs[951], 'reinstate keeps the version ID, non-primary state, metadata and TOC' );
check( is_err( $svc->execute_reinstate( 95, array( 'version_id' => 951, 'expected_revision' => 3, 'idempotency_key' => 'reinstate-again-0001' ), 91 ), 'item_file_not_withdrawn' ), 'reinstating an offered version is refused' );
$db->versions[951]['source_metadata'] = '{"reader_withdrawal_v1":"damaged","kept":true}';
$repaired                             = $svc->execute_reinstate( 95, array( 'version_id' => 951, 'expected_revision' => 3, 'idempotency_key' => 'reinstate-damaged-01' ), 91 );
check( is_array( $repaired ) && array( 'kept' => true ) === json_decode( (string) $db->versions[951]['source_metadata'], true ), 'reinstate clears a damaged marker so a file is never stranded' );
Free_Library_Media_Service::$guard_result = true;

// --- G2. Claim and receipt-capacity admission shared by preview and execute ----
$claim_meta_backup                   = $db->versions[951]['source_metadata'];
$db->versions[951]['source_metadata'] = wp_json_encode( array( 'lms_claim' => array( 'course_id' => 41 ) ) );
check( is_err( $svc->preview_rename( 95, array( 'version_id' => 951, 'file_name' => 'claimed.epub', 'expected_revision' => 4, 'idempotency_key' => 'rename-claim-key-01' ), 91 ), 'item_file_claimed_version' ), 'rename preview refuses an LMS-claimed version like the other file mutations' );
$db->versions[951]['source_metadata'] = $claim_meta_backup;
$capacity_backup                     = $db->items[95]['extra_data'] ?? null;
$db->items[95]['extra_data']          = wp_json_encode(
	array(
		Free_Library_Item_File_Receipt_Journal::RECEIPTS_KEY => array_fill(
			0,
			Free_Library_Item_File_Receipt_Journal::MAX_RECEIPTS,
			array( 'idempotency_key' => 'existing-key-0001', 'op_hash' => 'stored', 'result' => array() )
		),
	)
);
check( is_err( $svc->preview_rename( 95, array( 'version_id' => 951, 'file_name' => 'capacity.epub', 'expected_revision' => 4, 'idempotency_key' => 'rename-capacity-key1' ), 91 ), 'item_file_receipt_capacity' ), 'rename preview refuses a full receipt journal before execution does' );
$db->items[95]['extra_data'] = $capacity_backup;

// --- G3. Preview/execute parity and locked-read classification -----------------
$db  = fresh_db();
seed_item( $db, 96, 1 );
$svc = new Free_Library_Item_File_Service();
check( is_err( $svc->preview_replace( 96, array( 'old_version_id' => 999999, 'staged_version_id' => 999998, 'expected_revision' => 1, 'idempotency_key' => 'preview-missing-old', 'expected_sha256' => str_repeat( 'a', 64 ) ), 91 ), 'library_version_not_found' ), 'replace preview reports a missing old version as 404 like execution' );
check( is_err( $svc->preview_rollback( 96, array( 'replacement_version_id' => 999997, 'expected_revision' => 1, 'idempotency_key' => 'preview-missing-new' ), 91 ), 'library_version_not_found' ), 'rollback preview reports a missing successor as 404 like execution' );

$locked_guard           = new ReflectionMethod( Free_Library_Item_File_Service::class, 'locked_version_or_error' );
$db->version_read_error = true;
$locked_failure         = $locked_guard->invoke( $svc, $db->prefix . 'free_library_item_versions', 123 );
$db->version_read_error = false;
check( is_err( $locked_failure, 'item_file_database_unavailable' ) && 500 === (int) ( $locked_failure->get_error_data()['status'] ?? 0 ), 'a locked version read database error is 500, not 404' );
check( null === $locked_guard->invoke( $svc, $db->prefix . 'free_library_item_versions', 123 ), 'a locked version read absence stays null for the caller 404' );

// --- H. Wiring contracts (source assertions) ------------------------------------
$root = dirname( __DIR__ ) . '/free-library';
function src_has( $path, $needle ) {
	global $root;
	$hay = file_get_contents( $root . '/' . $path );
	return false !== strpos( $hay, $needle );
}
check( src_has( 'includes/services/class-free-library-item-read-service.php', 'unset( $extra_data[\'file_operation_receipts_v1\'] )' ), 'read service strips command journal from DTOs' );
check( src_has( 'includes/services/class-free-library-item-read-service.php', 'canonical_projection_versions' ), 'read service canonical projection filter exists' );
check( src_has( 'includes/rest-api/class-free-library-rest-downloads-controller.php', 'download_disposition' ), 'uploads controller emits RFC6266 disposition' );
check( src_has( 'includes/rest-api/class-free-library-rest-reader-controller.php', 'filename*=' ), 'reader controller emits filename star' );
check( src_has( 'includes/rest-api/class-free-library-rest-item-files-controller.php', 'files/replace-pdf' ) && src_has( 'includes/rest-api/class-free-library-rest-item-files-controller.php', 'files/rollback-pdf' ) && src_has( 'includes/rest-api/class-free-library-rest-item-files-controller.php', 'files/rename' ), 'item files controller registers exact routes' );
check( src_has( 'free-library.php', 'class-free-library-rest-item-files-controller.php' ) && src_has( 'includes/class-free-library-rest-api.php', 'Free_Library_REST_Item_Files_Controller' ), 'item files controller bootstrapped' );
check( src_has( 'includes/services/class-free-library-media-service.php', 'assert_no_surviving_derived_versions' ), 'lineage deletion guard retained' );
check( src_has( 'includes/services/class-free-library-item-file-materializer.php', 'Free_Library_Files::write_exact( $tmp, $plain, true )' ), 'decrypted plaintext temp writes prove the exact byte count' );
check( src_has( 'includes/services/class-free-library-version-toc-service.php', "'original_filename'" ), 'TOC fingerprint still byte-anchored on filename' );

$stage_guard = new ReflectionMethod( Free_Library_Item_File_Service::class, 'validate_staged_row' );
$bad_metadata_stage = (object) array( 'item_id' => 0, 'source_metadata' => '{broken' );
check( is_err( $stage_guard->invoke( new Free_Library_Item_File_Service(), $bad_metadata_stage, 91 ), 'item_file_metadata_invalid' ), 'malformed stage metadata cannot discard ownership or import markers' );
$derived_stage = (object) array( 'item_id' => 0, 'source_metadata' => '{}', 'source_version_id' => 101 );
check( is_err( $stage_guard->invoke( new Free_Library_Item_File_Service(), $derived_stage, 91 ), 'item_file_staged_lineage_conflict' ), 'replacement refuses to overwrite existing staged lineage' );

$replace_guard = new ReflectionMethod( Free_Library_Item_File_Service::class, 'validate_replaceable_old_row' );
$linked_row    = (object) array( 'item_id' => 1, 'source_metadata' => '{}', 'readiness_status' => 'ready', 'file_type' => 'pdf', 'source_type' => 'source_object', 'version_role' => 'main' );
$linked_error  = $replace_guard->invoke( new Free_Library_Item_File_Service(), $linked_row );
check( is_err( $linked_error, 'item_file_read_from_folder' ) && 'This file is read from a folder on the server. Remove it and add another file instead.' === $linked_error->message, 'a file read from a folder cannot be replaced' );

$materializer_probe  = ( new ReflectionProperty( Free_Library_Item_File_Service::class, 'materializer' ) )->getValue( new Free_Library_Item_File_Service() );
$private_temp_method = new ReflectionMethod( Free_Library_Item_File_Materializer::class, 'create_temp_file' );
$private_temp        = $private_temp_method->invoke( $materializer_probe, 'private-permissions-test' );
check( is_string( $private_temp ) && is_file( $private_temp ), 'verification temp file exists' );
check( 'Windows' === PHP_OS_FAMILY || ( fileperms( $private_temp ) & 0777 ) === 0600, 'verification temp file is owner-only before document writes' );
if ( is_string( $private_temp ) ) {
	$previous_memory_limit = ini_get( 'memory_limit' );
	ini_set( 'memory_limit', '128M' );
	$sparse_cipher = fopen( $private_temp, 'r+b' );
	ftruncate( $sparse_cipher, 48 * 1048576 );
	fclose( $sparse_cipher );
	clearstatcache( true, $private_temp );
	$decrypt_probe  = new ReflectionMethod( Free_Library_Item_File_Materializer::class, 'decrypt_file_to_temp' );
	$memory_refusal = $decrypt_probe->invoke( $materializer_probe, $private_temp, 'memory-budget-test', true );
	check( is_err( $memory_refusal, 'item_file_memory_limit' ), 'large buffered decrypt refuses before exceeding worker memory' );
	ini_set( 'memory_limit', $previous_memory_limit );
	@unlink( $private_temp );
}

@unlink( $old_path );
@unlink( $new_path );
@unlink( $enc_path );
@unlink( $prim_path );
@unlink( $second_path );
@unlink( $st3_path );
@unlink( $st4_path );
@unlink( $ca_path );
@unlink( $cb_path );
@unlink( $cc_path );
@unlink( $pe_path );
@unlink( $penc_path );

// --- An edition that waits to be published (ADR-0209) --------------------------

$record = static fn( int $version_id, ?string $published_at ) => array(
	'id'            => $version_id,
	'version_id'    => $version_id,
	'request_hash'  => str_repeat( 'd', 64 ),
	'kind'          => 'text',
	'source_format' => 'pdf',
	'published_at'  => $published_at,
);
Free_Library_Media_Service::$guard_result = true;
$db = fresh_db();
seed_item( $db, 60, 1 );
seed_version( $db, 600, array( 'item_id' => 60, 'source_value' => 'local://book', 'original_filename' => 'book.pdf', 'is_primary' => 1 ) );
seed_version( $db, 601, array( 'item_id' => 60, 'file_type' => 'epub', 'source_value' => 'local://made', 'original_filename' => 'made.epub', 'readiness_status' => 'waiting' ) );
$db->editions = array( $record( 601, null ) );
$svc          = new Free_Library_Item_File_Service();
$renamed      = $svc->execute_rename( 60, array( 'version_id' => 601, 'file_name' => 'Checked.epub', 'expected_revision' => 1, 'idempotency_key' => 'waiting-rename-0001' ), 91 );
check( is_array( $renamed ) && 'Checked.epub' === $db->versions[601]['original_filename'] && 'waiting' === $db->versions[601]['readiness_status'], 'a waiting edition is renamed and goes on waiting' );
check( is_err( $svc->execute_withdraw( 60, array( 'version_id' => 601, 'expected_revision' => 2, 'idempotency_key' => 'waiting-withdraw-001' ), 91 ), 'library_version_not_ready' ), 'a waiting edition cannot be withdrawn' );
check( is_err( $svc->execute_reinstate( 60, array( 'version_id' => 601, 'expected_revision' => 2, 'idempotency_key' => 'waiting-reinstate-01' ), 91 ), 'library_version_not_ready' ), 'nor reinstated' );
$discarded = $svc->execute_trash( 60, array( 'version_id' => 601, 'expected_revision' => 2, 'idempotency_key' => 'waiting-trash-00001' ), 91 );
check( is_array( $discarded ) && 'trashed' === $db->versions[601]['readiness_status'], 'a waiting edition is discarded to the trash' );
// Even a file that says it was the main one does not come back as it.
$meta = json_decode( (string) $db->versions[601]['source_metadata'], true );
$meta['file_trash_v1']['previous_is_primary'] = true;
$db->versions[601]['source_metadata']         = json_encode( $meta );
$db->versions[600]['is_primary']              = 0;
$preview                                      = $svc->preview_restore( 60, array( 'version_id' => 601, 'expected_revision' => 3, 'idempotency_key' => 'waiting-restore-001' ), 91 );
check( is_array( $preview ) && false === $preview['will_become_primary'], 'the preview does not promise the main place to an edition nobody published' );
$restored = $svc->execute_restore( 60, array( 'version_id' => 601, 'expected_revision' => 3, 'idempotency_key' => 'waiting-restore-001' ), 91 );
check( is_array( $restored ) && 'waiting' === $db->versions[601]['readiness_status'] && 0 === (int) $db->versions[601]['is_primary'], 'restoring from the trash never publishes' );
$svc->execute_trash( 60, array( 'version_id' => 601, 'expected_revision' => 4, 'idempotency_key' => 'waiting-trash-00002' ), 91 );
$db->editions = array( $record( 601, '2026-01-01 00:00:00' ) );
$svc->execute_restore( 60, array( 'version_id' => 601, 'expected_revision' => 5, 'idempotency_key' => 'waiting-restore-002' ), 91 );
check( 'waiting' === $db->versions[601]['readiness_status'], 'one that had been published waits when the item no longer says why it may be offered' );
$say = static function ( ?array $rights ) use ( $db ): void {
	$extra = json_decode( (string) $db->items[60]['extra_data'], true ) ?: array();
	unset( $extra['rights'] );
	$db->items[60]['extra_data'] = json_encode( $extra + ( $rights ? array( 'rights' => $rights ) : array() ) );
};
$say( array( 'basis' => 'own' ) );
$svc->execute_trash( 60, array( 'version_id' => 601, 'expected_revision' => 6, 'idempotency_key' => 'waiting-trash-00003' ), 91 );
$svc->execute_restore( 60, array( 'version_id' => 601, 'expected_revision' => 7, 'idempotency_key' => 'waiting-restore-003' ), 91 );
check( 'ready' === $db->versions[601]['readiness_status'], 'an edition that had been published returns as it was' );
$svc->execute_withdraw( 60, array( 'version_id' => 601, 'expected_revision' => 8, 'idempotency_key' => 'edition-withdraw-01' ), 91 );
$say( null );
$offer = array( 'version_id' => 601, 'expected_revision' => 9, 'idempotency_key' => 'edition-reinstate-1' );
check( is_err( $svc->execute_reinstate( 60, $offer, 91 ), 'item_file_rights_missing' ) && is_err( $svc->preview_reinstate( 60, $offer, 91 ), 'item_file_rights_missing' ), 'a withdrawn edition is not offered again without rights' );
$say( array( 'basis' => 'own' ) );
check( is_array( $svc->execute_reinstate( 60, $offer, 91 ) ), 'with them it is' );
// A link to an edition of another item: the record is that item's, so it cannot wait here to be published.
$db->editions = array( $record( 700, '2026-01-01 00:00:00' ) );
seed_version( $db, 602, array( 'item_id' => 60, 'file_type' => 'epub', 'source_value' => 'local://made', 'original_filename' => 'made.epub', 'source_version_id' => 700 ) );
$revision = (int) $db->items[60]['content_revision'];
$svc->execute_trash( 60, array( 'version_id' => 602, 'expected_revision' => $revision, 'idempotency_key' => 'linked-trash-000001' ), 91 );
$say( null );
$back = array( 'version_id' => 602, 'expected_revision' => $revision + 1, 'idempotency_key' => 'linked-restore-0001' );
check( is_err( $svc->preview_restore( 60, $back, 91 ), 'item_file_rights_missing' ) && is_err( $svc->execute_restore( 60, $back, 91 ), 'item_file_rights_missing' ) && 'trashed' === $db->versions[602]['readiness_status'], 'a link to an edition stays in the trash until the item states its rights' );
$say( array( 'basis' => 'own' ) );
check( is_array( $svc->execute_restore( 60, $back, 91 ) ) && 'ready' === $db->versions[602]['readiness_status'], 'and returns as it was once it does' );

fwrite( STDOUT, "\npass={$pass} fail={$fail}\n" );
exit( $fail > 0 ? 1 : 0 );

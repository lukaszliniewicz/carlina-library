<?php // phpcs:ignore WordPress.Files.FileName -- Standalone behavioral fixture follows the existing test filename convention.
/**
 * Standalone synthetic reconciliation proof; no live configuration or providers.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable Generic.Files.OneObjectStructurePerFile, Universal.Files.SeparateFunctionsFromOO -- Isolated fixture co-locates only bounded doubles and assertions.
// phpcs:disable WordPress.WP.AlternativeFunctions -- Synthetic private files and WordPress shims intentionally bypass the unavailable WordPress filesystem/bootstrap.
// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- This isolated process supplies its synthetic wpdb connection.
// phpcs:disable Universal.NamingConventions.NoReservedKeywordParameterNames -- Stub signatures preserve WordPress/mysqli-compatible parameter names.
declare(strict_types=1);
define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

/** Bounded synthetic dependency; no external system is contacted. */
final class WP_Error {
	/**
	 * Supply the synthetic __construct behavior.
	 *
	 * @param mixed $code Synthetic argument.
	 * @param mixed $message Synthetic argument.
	 * @param mixed $data Synthetic argument.
	 * @return mixed Synthetic result.
	 */
	public function __construct( public $code, public $message = '', public $data = array() ) {}
	/**
	 * Supply the synthetic get_error_code behavior.
	 *
	 * @return mixed Synthetic result.
	 */
	public function get_error_code() {
		return $this->code; }
	/**
	 * Supply the synthetic get_error_message behavior.
	 *
	 * @return mixed Synthetic result.
	 */
	public function get_error_message() {
		return $this->message; }
	/**
	 * Supply the synthetic get_error_data behavior.
	 *
	 * @return mixed Synthetic result.
	 */
	public function get_error_data() {
		return $this->data; }
	/**
	 * Supply the synthetic add_data behavior.
	 *
	 * @param mixed $data Synthetic argument.
	 * @return mixed Synthetic result.
	 */
	public function add_data( $data ) {
		$this->data = $data; }
}
/**
 * Supply the synthetic is_wp_error behavior.
 *
 * @param mixed $value Synthetic argument.
 * @return mixed Synthetic result.
 */
/**
 * Translation stub: WordPress always provides __(); the fixture returns the text.
 *
 * @param string      $text   Text.
 * @param string|null $domain Text domain.
 * @return string
 */
function __( $text, $domain = null ): string {
	unset( $domain );
	return (string) $text;
}

function is_wp_error( $value ) {
	return $value instanceof WP_Error; }
/**
 * Supply the synthetic wp_json_encode behavior.
 *
 * @param mixed $value Synthetic argument.
 * @return mixed Synthetic result.
 */
function wp_json_encode( $value ) {
	return json_encode( $value ); }
/**
 * Supply the synthetic wp_normalize_path behavior.
 *
 * @param mixed $value Synthetic argument.
 * @return mixed Synthetic result.
 */
function wp_normalize_path( $value ) {
	return str_replace( '\\', '/', $value ); }
/**
 * Supply the synthetic sanitize_file_name behavior.
 *
 * @param mixed $value Synthetic argument.
 * @return mixed Synthetic result.
 */
function sanitize_file_name( $value ) {
	return basename( $value ); }
/**
 * Supply the synthetic free_library_is_video_file behavior.
 *
 * @param mixed $type Synthetic argument.
 * @param mixed $name Synthetic argument.
 * @return mixed Synthetic result.
 */
function free_library_is_video_file( $type, $name ) {
	return 'mp4' === $type || 'mp4' === strtolower( pathinfo( (string) $name, PATHINFO_EXTENSION ) ); }
/**
 * Supply the synthetic get_option behavior.
 *
 * @param mixed $name Synthetic argument.
 * @param mixed $default Synthetic argument.
 * @return mixed Synthetic result.
 */
function get_option( $name, $default = false ) {
	return $GLOBALS['sr_options'][ $name ] ?? $default; }
/**
 * Supply the synthetic get_attached_file behavior.
 *
 * @param mixed $id Synthetic argument.
 * @return mixed Synthetic result.
 */
function get_attached_file( $id ) {
	++$GLOBALS['sr_attachment_reads'];
	return $GLOBALS['sr_attachments'][ $id ] ?? ''; }
/**
 * Supply the synthetic wp_delete_attachment behavior.
 *
 * @param mixed $id Synthetic argument.
 * @param mixed $force Synthetic argument.
 * @return mixed Synthetic result.
 */
function wp_delete_attachment( $id, $force = false ) {
	unset( $id, $force );
	++$GLOBALS['sr_deletes'];
	return true; }
/**
 * Supply the synthetic wp_tempnam behavior.
 *
 * @param mixed $name Synthetic argument.
 * @return mixed Synthetic result.
 */
function wp_tempnam( $name ) {
	unset( $name );
	sr_external_step();
	sr_root();
	$path                  = tempnam( $GLOBALS['sr_root'], 'download-' );
	$GLOBALS['sr_files'][] = $path;
	return $path;
}

/** Bounded synthetic dependency; no external system is contacted. */
final class Free_Library_Database {
	/**
	 * Supply the synthetic instance behavior.
	 *
	 * @return mixed Synthetic result.
	 */
	public static function instance() {
		return new self(); }
	/**
	 * Supply the synthetic get_table_name behavior.
	 *
	 * @param mixed $name Synthetic argument.
	 * @return mixed Synthetic result.
	 */
	public function get_table_name( $name ) {
		return 'wp_free_library_' . $name; }
}
/** Bounded synthetic dependency; no external system is contacted. */
final class Free_Library_External_Media_Cleanup {
	/**
	 * Supply the synthetic enqueue_google_drive_retirement behavior.
	 *
	 * @param mixed ...$args Synthetic arguments.
	 * @return mixed Synthetic result.
	 */
	public static function enqueue_google_drive_retirement( ...$args ) {
		unset( $args );
		++$GLOBALS['sr_retirements'];
		return true; }
	/**
	 * Supply the synthetic process_google_drive_id behavior.
	 *
	 * @param mixed ...$args Synthetic arguments.
	 * @return mixed Synthetic result.
	 */
	public static function process_google_drive_id( ...$args ) {
		unset( $args );
		++$GLOBALS['sr_retirements'];
		return array( 'status' => 'deleted' ); }
	/**
	 * Supply the synthetic process_pending behavior.
	 *
	 * @param mixed ...$args Synthetic arguments.
	 * @return mixed Synthetic result.
	 */
	public static function process_pending( ...$args ) {
		unset( $args );
		++$GLOBALS['sr_retirements'];
		return array( 'failed' => 0 ); }
}
/** Bounded synthetic dependency; no external system is contacted. */
final class Free_Library_Cover_Derivatives {
	/**
	 * Supply the synthetic pick_source_path behavior.
	 *
	 * @param mixed $thumb Synthetic argument.
	 * @param mixed $og Synthetic argument.
	 * @param mixed $storage Synthetic argument.
	 * @param mixed $read_only Synthetic argument.
	 * @return mixed Synthetic result.
	 */
	public static function pick_source_path( $thumb, $og, $storage = null, $read_only = false ) {
		unset( $storage, $read_only );
		return $og ? $og : $thumb; }
	/**
	 * Supply the synthetic queue_item_cover behavior.
	 *
	 * @param mixed ...$args Synthetic arguments.
	 * @return mixed Synthetic result.
	 * @throws RuntimeException When the fixed synthetic fault is selected.
	 */
	public static function queue_item_cover( ...$args ) {
		unset( $args );
		sr_external_step();
		++$GLOBALS['sr_queues'];
		if ( 'queue_throw' === $GLOBALS['wpdb']->fault ) {
			throw new RuntimeException( 'synthetic queue fault' );
		}
		return 'queue_false' !== $GLOBALS['wpdb']->fault;
	}
}
/** Bounded synthetic dependency; no external system is contacted. */
final class Free_Library_Google_Drive_API {
	/**
	 * Supply the synthetic instance behavior.
	 *
	 * @return mixed Synthetic result.
	 */
	public static function instance() {
		sr_external_step();
		++$GLOBALS['sr_provider_calls'];
		return new self(); }
	/**
	 * Supply the synthetic set_file_visibility behavior.
	 *
	 * @param mixed $id Synthetic argument.
	 * @param mixed $visibility Synthetic argument.
	 * @return mixed Synthetic result.
	 */
	public function set_file_visibility( $id, $visibility ) {
		unset( $id, $visibility );
		sr_external_step();
		++$GLOBALS['sr_provider_calls'];
		return 'setter_false' !== $GLOBALS['wpdb']->fault; }
	/**
	 * Supply the synthetic download_file_to_path behavior.
	 *
	 * @param mixed $id Synthetic argument.
	 * @param mixed $path Synthetic argument.
	 * @return mixed Synthetic result.
	 */
	public function download_file_to_path( $id, $path ) {
		unset( $id );
		sr_external_step();
		++$GLOBALS['sr_provider_calls'];
		return 'download_false' !== $GLOBALS['wpdb']->fault && false !== file_put_contents( $path, 'synthetic downloaded bytes' ); }
}
/** Bounded synthetic dependency; no external system is contacted. */
final class Free_Library_Local_Storage {
	/**
	 * Supply the synthetic __construct behavior.
	 *
	 * @param mixed $initialize_storage Synthetic argument.
	 * @return mixed Synthetic result.
	 */
	public function __construct( $initialize_storage = true ) {
		if ( $initialize_storage ) {
			sr_external_step();
			++$GLOBALS['sr_initializations']; }
	}
	/**
	 * Supply the synthetic is_protected_reference behavior.
	 *
	 * @param mixed $reference Synthetic argument.
	 * @return mixed Synthetic result.
	 */
	public static function is_protected_reference( $reference ) {
		return is_string( $reference ) && str_starts_with( $reference, 'protected-local://' ); }
	/**
	 * Supply the synthetic get_path behavior.
	 *
	 * @param mixed $reference Synthetic argument.
	 * @return mixed Synthetic result.
	 */
	public function get_path( $reference ) {
		if ( str_contains( (string) $reference, 'copy-' ) && 'empty_target' === $GLOBALS['wpdb']->fault ) {
			return '';
		}
		return $GLOBALS['sr_paths'][ (string) $reference ] ?? '';
	}
	/**
	 * Supply the synthetic upload_file behavior.
	 *
	 * @param mixed $file Synthetic argument.
	 * @param mixed $folder Synthetic argument.
	 * @param mixed $name Synthetic argument.
	 * @param mixed $visibility Synthetic argument.
	 * @return mixed Synthetic result.
	 * @throws RuntimeException When the fixed synthetic fault is selected.
	 */
	public function upload_file( $file, $folder = null, $name = null, $visibility = 'public' ) {
		unset( $folder, $name );
		sr_external_step();
		sr_root();
		++$GLOBALS['sr_copies'];
		$reference = ( 'private' === $visibility ? 'protected-local://' : 'local://' ) . 'copy-' . $GLOBALS['sr_copies'];
		$path      = $GLOBALS['sr_root'] . '/copy-' . $GLOBALS['sr_copies'];
		$db        = $GLOBALS['wpdb'];
		if ( 'false_hashes' === $db->fault ) {
			mkdir( $path, 0700 );
			$GLOBALS['sr_dirs'][] = $path;
		} else {
			copy( $file['tmp_name'], $path );
			$GLOBALS['sr_files'][] = $path;
		}
		$GLOBALS['sr_paths'][ $reference ] = $path;
		$GLOBALS['sr_destinations'][]      = $path;
		if ( 'checksum' === $db->fault ) {
			file_put_contents( $path, 'synthetic changed destination' );
		}
		if ( 'drift' === $db->fault ) {
			$db->items[1]['title'] = 'detached drift';
		}
		if ( 'provider_transaction' === $db->fault ) {
			$db->active                        = true;
			$db->items[1]['provider_sentinel'] = 'provider-work'; }
		if ( 'upload_throw' === $db->fault ) {
			throw new RuntimeException( 'synthetic copy fault' );
		}
		return 'empty_reference' === $db->fault ? '' : $reference;
	}
}
/** Bounded synthetic dependency; no external system is contacted. */
final class Storage_Reconciliation_Test_DB {
	/**
	 * Synthetic connection state.
	 *
	 * @var mixed
	 */
	public $last_error = '';
	/**
	 * Synthetic connection state.
	 *
	 * @var mixed
	 */
	public $items = array();
	/**
	 * Synthetic connection state.
	 *
	 * @var mixed
	 */
	public $versions = array();
	/**
	 * Synthetic connection state.
	 *
	 * @var mixed
	 */
	public $fault = '';
	/**
	 * Synthetic connection state.
	 *
	 * @var mixed
	 */
	public $active = false;
	/**
	 * Synthetic connection state.
	 *
	 * @var mixed
	 */
	public $held = false;
	/**
	 * Synthetic connection state.
	 *
	 * @var mixed
	 */
	public $events = array();
	/**
	 * Synthetic connection state.
	 *
	 * @var mixed
	 */
	public $writes = 0;
	/**
	 * Synthetic connection state.
	 *
	 * @var mixed
	 */
	public $commits = 0;
	/**
	 * Synthetic connection state.
	 *
	 * @var mixed
	 */
	public $rollbacks = 0;
	/**
	 * Synthetic connection state.
	 *
	 * @var mixed
	 */
	public $starts = 0;
	/**
	 * Synthetic connection state.
	 *
	 * @var mixed
	 */
	public $acquires = 0;
	/**
	 * Synthetic connection state.
	 *
	 * @var mixed
	 */
	public $releases = 0;
	/**
	 * Synthetic connection state.
	 *
	 * @var mixed
	 */
	private $snapshot = null;
	/**
	 * Synthetic connection state.
	 *
	 * @var mixed
	 */
	private $savepoints = array();
	/**
	 * Synthetic connection state.
	 *
	 * @var mixed
	 */
	private $diagnostic = 0;
	/**
	 * Synthetic connection state.
	 *
	 * @var mixed
	 */
	private $suppressed = false;
	/**
	 * Supply the synthetic prepare behavior.
	 *
	 * @param mixed $query Synthetic argument.
	 * @param mixed ...$args Synthetic arguments.
	 * @return mixed Synthetic result.
	 */
	public $prefix = 'wp_';

	public function prepare( $query, ...$args ) {
		foreach ( $args as $arg ) {
			$query = preg_replace_callback(
				'/%[dis]/',
				static function ( $match ) use ( $arg ) {
					if ( '%i' === $match[0] ) {
						return '`' . str_replace( '`', '``', (string) $arg ) . '`';
					}
					return '%d' === $match[0] ? (string) (int) $arg : "'" . addslashes( (string) $arg ) . "'";
				},
				$query,
				1
			);
		}
		return $query;
	}
	/**
	 * Supply the synthetic suppress_errors behavior.
	 *
	 * @param mixed $value Synthetic argument.
	 * @return mixed Synthetic result.
	 */
	public function suppress_errors( $value = true ) {
		$old              = $this->suppressed;
		$this->suppressed = $value;
		return $old; }
	/**
	 * Supply the synthetic get_var behavior.
	 *
	 * @param mixed $query Synthetic argument.
	 * @return mixed Synthetic result.
	 */
	public function get_var( $query ) {
		$this->last_error = '';
		if ( str_contains( $query, 'GET_LOCK' ) ) {
			++$this->acquires;
			if ( 'busy' === $this->fault ) {
				return '0';
			} $this->held = true;
			return '1'; }
		if ( str_contains( $query, 'RELEASE_LOCK' ) ) {
			++$this->releases;
			$this->held = false;
			return '1'; }
		if ( preg_match( '/^SELECT source_metadata FROM \S+ WHERE id = (\d+)/', $query, $match ) ) {
			return $this->versions[ (int) $match[1] ]['source_metadata'];
		}
		return null;
	}
	/**
	 * Supply the synthetic query behavior.
	 *
	 * @param mixed $query Synthetic argument.
	 * @return mixed Synthetic result.
	 * @throws RuntimeException When the fixed synthetic fault is selected.
	 */
	public function query( $query ) {
		$this->last_error = '';
		$this->events[]   = $query;
		if ( preg_match( '/^SAVEPOINT (free_library_command_guard_[a-f0-9]+)$/', $query, $match ) ) {
			if ( 'probe_unknown' === $this->fault ) {
				$this->last_error = 'synthetic probe unavailable';
				return false; }
			if ( $this->active ) {
				$this->savepoints[ $match[1] ] = true;
			}
			return 0;
		}
		if ( preg_match( '/^RELEASE SAVEPOINT (free_library_command_guard_[a-f0-9]+)$/', $query, $match ) ) {
			if ( isset( $this->savepoints[ $match[1] ] ) ) {
				unset( $this->savepoints[ $match[1] ] );
				return 0; }
			$this->diagnostic = 1305;
			$this->last_error = 'synthetic savepoint absent';
			return false;
		}
		if ( 'START TRANSACTION' === $query ) {
			++$this->starts;
			if ( 'begin' === $this->fault ) {
				return false;
			}
			$this->snapshot = array( $this->items, $this->versions );
			$this->active   = true;
			return 0;
		}
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
			++$this->commits;
			if ( 'commit' === $this->fault ) {
				return false;
			}
			$this->active   = false;
			$this->snapshot = null;
			return 0;
		}
		if ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) {
			++$this->rollbacks;
			if ( 'rollback' === $this->fault ) {
				return false;
			}
			if ( null !== $this->snapshot ) {
				[$this->items, $this->versions] = $this->snapshot;
			}
			$this->snapshot = null;
			$this->active   = false;
			return 0;
		}
		throw new RuntimeException( 'unexpected synthetic control statement' );
	}
	/**
	 * Supply the synthetic get_row behavior.
	 *
	 * @param mixed $query Synthetic argument.
	 * @param mixed $output Synthetic argument.
	 * @return mixed Synthetic result.
	 * @throws RuntimeException When the fixed synthetic fault is selected.
	 */
	public function get_row( $query, $output = 'OBJECT' ) {
		$this->last_error = '';
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			return array( 'Code' => $this->diagnostic );
		}
		if ( ! preg_match( '/FROM `?(wp_free_library_items|wp_free_library_item_versions)`? WHERE id = (\d+)/', $query, $match ) ) {
			return null;
		}
		$version = 'wp_free_library_item_versions' === $match[1];
		$locked  = str_contains( $query, 'FOR UPDATE' );
		$phase   = $this->writes >= $this->starts && $this->active ? 'after' : 'before';
		if ( $locked && 'before' === $phase && 'locked_read' === $this->fault ) {
			return false;
		}
		if ( $locked && 'after' === $phase && ( $version ? str_starts_with( $this->fault, 'version_read_' ) : str_starts_with( $this->fault, 'item_read_' ) ) ) {
			if ( str_ends_with( $this->fault, 'throw' ) ) {
				throw new RuntimeException( 'synthetic read fault' );
			}
			if ( str_ends_with( $this->fault, 'false' ) ) {
				return false;
			}
			if ( str_ends_with( $this->fault, 'error' ) ) {
				$this->last_error = 'synthetic read unavailable';
				return null; }
			return (object) array( 'id' => '999' );
		}
		$rows = $version ? $this->versions : $this->items;
		$row  = $rows[ $match[2] ] ?? null;
		return null === $row ? null : ( ARRAY_A === $output ? $row : (object) $row );
	}
	/**
	 * Supply the synthetic get_results behavior.
	 *
	 * @param mixed $query Synthetic argument.
	 * @param mixed $output Synthetic argument.
	 * @return mixed Synthetic result.
	 * @throws RuntimeException When the fixed synthetic fault is selected.
	 */
	public function get_results( $query, $output = 'OBJECT' ) {
		$this->last_error = '';
		if ( str_contains( $query, 'information_schema.TABLES' ) ) {
			if ( 'engine_error' === $this->fault ) {
				$this->last_error = 'synthetic metadata unavailable';
				return false; }
			if ( 'engine_malformed' === $this->fault ) {
				return array(
					array(
						'TABLE_NAME' => true,
						'ENGINE'     => array(),
					),
				);
			}
			return array(
				array(
					'TABLE_NAME' => 'wp_free_library_items',
					'ENGINE'     => 'InnoDB',
				),
				array(
					'TABLE_NAME' => 'wp_free_library_item_versions',
					'ENGINE'     => 'engine_bad' === $this->fault ? 'MyISAM' : 'InnoDB',
				),
			);
		}
		if ( ! preg_match( "/WHERE item_id = (\d+) AND source_type = '([^']+)'/", $query, $match ) ) {
			return array();
		}
		if ( 'google_drive' === $match[2] ) {
			if ( 'selected_false' === $this->fault ) {
				return false;
			}
			if ( 'selected_throw' === $this->fault ) {
				throw new RuntimeException( 'synthetic selection fault' );
			}
			if ( 'selected_error' === $this->fault ) {
				$this->last_error = 'synthetic selection unavailable';
				return array(); }
			if ( 'selected_malformed' === $this->fault ) {
				return array( (object) array( 'id' => '10' ) );
			}
			if ( 'selected_foreign' === $this->fault ) {
				$row            = sr_version_row( 10, 'google_drive', 'synthetic-drive' );
				$row['item_id'] = '2';
				return array( (object) $row ); }
		}
		$rows = array();
		foreach ( $this->versions as $row ) {
			if ( $row['item_id'] === $match[1] && $row['source_type'] === $match[2] ) {
				$rows[] = ARRAY_A === $output ? $row : (object) $row;
			}
		}
		return $rows;
	}
	/**
	 * Supply the synthetic get_col behavior.
	 *
	 * @param mixed $query Synthetic argument.
	 * @return mixed Synthetic result.
	 */
	public function get_col( $query ) {
		unset( $query );
		$this->last_error = '';
		return 'scan_false' === $this->fault ? false : array_keys( $this->items ); }
	/**
	 * Supply the synthetic update behavior.
	 *
	 * @param mixed $table Synthetic argument.
	 * @param mixed $data Synthetic argument.
	 * @param mixed $where Synthetic argument.
	 * @param mixed $formats Synthetic argument.
	 * @param mixed $where_formats Synthetic argument.
	 * @return mixed Synthetic result.
	 * @throws RuntimeException When the fixed synthetic fault is selected.
	 */
	public function update( $table, $data, $where, $formats = null, $where_formats = null ) {
		unset( $formats, $where_formats );
		if ( ! $this->active || ! $this->held ) {
			throw new RuntimeException( 'unowned synthetic mutation' );
		}
		++$this->writes;
		$this->last_error = '';
		if ( 'update_false' === $this->fault || ( 'later' === $this->fault && 2 === $this->writes ) ) {
			return false;
		}
		if ( 'update_bool' === $this->fault ) {
			return true;
		}
		if ( 'update_drop' === $this->fault ) {
			return 1;
		}
		if ( 'zero_missing' === $this->fault ) {
			return 0;
		}
		if ( 'rollback' === $this->fault ) {
			return false;
		}
		$id   = $where['id'];
		$rows = &$this->items;
		if ( 'wp_free_library_item_versions' === $table ) {
			$rows = &$this->versions;
		}
		if ( 'partial' === $this->fault ) {
			array_pop( $data );
		}
		foreach ( $data as $field => $value ) {
			$rows[ $id ][ $field ] = is_int( $value ) ? (string) $value : $value;
		}
		if ( 'wrong' === $this->fault ) {
			$rows[ $id ]['source_value'] = 'synthetic wrong binding';
		}
		if ( 'version_drift' === $this->fault ) {
			$rows[ $id ]['source_metadata'] = '{"unexpected":true}';
		}
		if ( 'item_drift' === $this->fault ) {
			$this->items[1]['title'] = 'unrelated changed item';
		}
		return 'zero_exact' === $this->fault ? 0 : 1;
	}
}
require_once __DIR__ . '/../free-library/includes/services/class-free-library-media-storage-migration.php';

/**
 * Root.
 *
 * @return mixed Synthetic result.
 */
function sr_root() {
	if ( ! is_dir( $GLOBALS['sr_root'] ) ) {
		mkdir( $GLOBALS['sr_root'], 0700 );
	}
}
/**
 * External step.
 *
 * @return mixed Synthetic result.
 * @throws RuntimeException When the fixed synthetic fault is selected.
 */
function sr_external_step() {
	$db = $GLOBALS['wpdb'];
	if ( $db->active || ! $db->held ) {
		throw new RuntimeException( 'file/provider step occurred without an idle held-lock context' );
	}
}
/**
 * Version row.
 *
 * @param mixed $id Synthetic argument.
 * @param mixed $type Synthetic argument.
 * @param mixed $reference Synthetic argument.
 * @return mixed Synthetic result.
 */
function sr_version_row( $id, $type = 'local_file', $reference = 'local://original' ) {
	return array(
		'id'                => (string) $id,
		'item_id'           => '1',
		'source_type'       => $type,
		'source_value'      => $reference,
		'file_type'         => 'pdf',
		'original_filename' => 'synthetic.pdf',
		'is_encrypted'      => '0',
		'version_role'      => 'draft',
		'readiness_status'  => 'quarantined',
		'language_code'     => null,
		'source_hash'       => str_repeat( 'a', 64 ),
		'source_metadata'   => '{"opaque":null}',
		'date_created'      => '2026-10-01 12:00:00',
	);
}
/**
 * Source.
 *
 * @param mixed $reference Synthetic argument.
 * @return mixed Synthetic result.
 */
function sr_source( $reference = 'local://original' ) {
	sr_root();
	$path = $GLOBALS['sr_root'] . '/source-' . count( $GLOBALS['sr_files'] );
	file_put_contents( $path, 'synthetic source bytes' );
	$GLOBALS['sr_files'][]             = $path;
	$GLOBALS['sr_paths'][ $reference ] = $path;
	return $path;
}
/**
 * Cleanup.
 *
 * @return mixed Synthetic result.
 */
function sr_cleanup() {
	foreach ( array_unique( $GLOBALS['sr_files'] ) as $path ) {
		if ( is_file( $path ) ) {
			unlink( $path );
		}
	}
	foreach ( array_reverse( $GLOBALS['sr_dirs'] ) as $path ) {
		if ( is_dir( $path ) ) {
			rmdir( $path );
		}
	}
	if ( is_dir( $GLOBALS['sr_root'] ) ) {
		rmdir( $GLOBALS['sr_root'] );
	}
}
/**
 * Reset.
 *
 * @return mixed Synthetic result.
 */
function sr_reset() {
	$GLOBALS['sr_attachment_reads'] = 0;
	$GLOBALS['sr_provider_calls']   = 0;
	$GLOBALS['sr_retirements']      = 0;
	$GLOBALS['sr_deletes']          = 0;
	$GLOBALS['sr_queues']           = 0;
	$GLOBALS['sr_copies']           = 0;
	$GLOBALS['sr_initializations']  = 0;
	$GLOBALS['sr_destinations']     = array();
	$GLOBALS['sr_dirs']             = array();
	$GLOBALS['sr_files']            = array();
	$GLOBALS['sr_options']          = array();
	$GLOBALS['sr_attachments']      = array();
	$GLOBALS['sr_paths']            = array();
	$GLOBALS['sr_root']             = sys_get_temp_dir() . '/free-library-reconciliation-' . bin2hex( random_bytes( 6 ) );
	$db                             = new Storage_Reconciliation_Test_DB();
	$db->items[1]                   = array(
		'id'               => '1',
		'visibility'       => 'private',
		'content_revision' => '17',
		'extra_data'       => null,
		'thumbnail_path'   => '',
		'og_image_path'    => '',
		'title'            => 'Synthetic only',
		'nullable_field'   => null,
	);
	$GLOBALS['wpdb']                = $db;
	return $db;
}
$failed = 0;
$passed = 0;
/**
 * Assert.
 *
 * @param mixed $condition Synthetic argument.
 * @param mixed $label Synthetic argument.
 * @return mixed Synthetic result.
 */
function sr_assert( $condition, $label ) {
	if ( ! $condition ) {
		++$GLOBALS['failed'];
		fwrite( STDERR, 'FAIL: ' . $label . "\n" );
	} else {
		++$GLOBALS['passed'];
	}
}
/**
 * Ok.
 *
 * @param mixed $report Synthetic argument.
 * @return mixed Synthetic result.
 */
function sr_ok( $report ) {
	return is_array( $report ) && 0 === $report['failed']; }
/**
 * Deferred.
 *
 * @param mixed $report Synthetic argument.
 * @return mixed Synthetic result.
 */
function sr_deferred( $report ) {
	return array(
		'status' => 'deferred',
		'reason' => 'reference_write_coordination_required',
	) === ( $report['source_cleanup'] ?? null ); }

$db     = sr_reset();
$report = Free_Library_Media_Storage_Migration::reconcile_item( 1, true, true, true );
sr_assert( sr_ok( $report ) && sr_deferred( $report ), 'dry run reports deferred request' );
sr_assert( 0 === $GLOBALS['sr_initializations'] && ! is_dir( $GLOBALS['sr_root'] ), 'dry run never initializes missing storage roots' );
sr_assert( 0 === $db->acquires && 0 === $db->starts && 0 === $GLOBALS['sr_provider_calls'] && 0 === $GLOBALS['sr_queues'], 'dry run acquires no transaction/lock/provider/queue work' );
sr_cleanup();

$db = sr_reset();
sr_source();
$db->versions[10]                = sr_version_row( 10 );
$db->active                      = true;
$db->items[1]['caller_sentinel'] = 'caller-work';
$before                          = array( $db->items, $db->versions );
$report                          = Free_Library_Media_Storage_Migration::reconcile_item( 1, true, false, true );
sr_assert( sr_ok( $report ) && $db->active && array( $db->items, $db->versions ) === $before, 'dry run reads within caller transaction without closing/changing it' );
sr_assert( 0 === $db->starts && 0 === $db->commits && 0 === $db->rollbacks && 0 === $db->acquires && 0 === $GLOBALS['sr_copies'], 'dry run never probes/owns caller transaction or copies' );
sr_cleanup();

foreach ( array( 'probe_unknown', 'active', 'engine_bad', 'engine_error', 'engine_malformed', 'visibility', 'selected_false', 'selected_error', 'selected_throw', 'selected_malformed', 'selected_foreign', 'busy' ) as $fault ) {
	$db = sr_reset();
	sr_source();
	$db->versions[10] = sr_version_row( 10 );
	$db->fault        = $fault;
	if ( 'active' === $fault ) {
		$db->active                      = true;
		$db->items[1]['caller_sentinel'] = 'caller-work'; }
	if ( 'visibility' === $fault ) {
		$db->items[1]['visibility'] = 'unknown';
	}
	$before = array( $db->items, $db->versions );
	$report = Free_Library_Media_Storage_Migration::reconcile_item( 1, false, true, true );
	sr_assert( is_wp_error( $report ), $fault . ': admission fails read-only' );
	sr_assert( 0 === $GLOBALS['sr_initializations'] && 0 === $GLOBALS['sr_copies'] && 0 === $GLOBALS['sr_provider_calls'] && 0 === $GLOBALS['sr_queues'], $fault . ': no storage/provider effects before admission' );
	sr_assert( 0 === $db->starts && 0 === $db->commits && 0 === $db->rollbacks && 0 === $db->writes && array( $db->items, $db->versions ) === $before, $fault . ': caller rows/work and controls unchanged' );
	sr_assert( ( 'active' === $fault ) === $db->active && ! $db->held, $fault . ': ownership retained and advisory lock released' );
	sr_cleanup();
}

foreach ( array( '', 'zero_exact' ) as $fault ) {
	$db = sr_reset();
	sr_source();
	$db->fault                      = $fault;
	$db->versions[10]               = sr_version_row( 10 );
	$db->items[1]['extra_data']     = '{"opaque":{"keep":true},"cover_derivatives":{"source_path":"local://original","other":null}}';
	$db->items[1]['thumbnail_path'] = 'local://original';
	$db->items[1]['og_image_path']  = 'local://original';
	$before_item                    = $db->items[1];
	$before_version                 = $db->versions[10];
	$report                         = Free_Library_Media_Storage_Migration::reconcile_item( 1, false );
	sr_assert( sr_ok( $report ) && $report['migrated'] > 0 && ! $db->active && ! $db->held, $fault . ': native zero controls and verified binding succeed' );
	$observed_version = $db->versions[10];
	unset( $observed_version['source_value'] );
	$expected_version = $before_version;
	unset( $expected_version['source_value'] );
	sr_assert( $expected_version === $observed_version, $fault . ': role/quarantine/language/hash/metadata and dates preserved' );
	$observed_item = $db->items[1];
	foreach ( array( 'extra_data', 'thumbnail_path', 'og_image_path' ) as $key ) {
		unset( $observed_item[ $key ], $before_item[ $key ] );
	}
	$extra = json_decode( $db->items[1]['extra_data'], true );
	sr_assert( $observed_item === $before_item && array( 'keep' => true ) === $extra['opaque'] && null === $extra['cover_derivatives']['other'], $fault . ': full unrelated item state and opaque metadata preserved across successive writes' );
	sr_assert( str_starts_with( $db->versions[10]['source_value'], 'protected-local://' ) && str_starts_with( $extra['cover_derivatives']['source_path'], 'protected-local://' ) && 1 === $GLOBALS['sr_queues'], $fault . ': canonical copies bind before one external queue step' );
	sr_cleanup();
}

$failures = array( 'update_false', 'update_bool', 'update_drop', 'zero_missing', 'partial', 'wrong', 'version_drift', 'item_drift', 'item_read_false', 'item_read_error', 'item_read_throw', 'item_read_malformed', 'version_read_false', 'version_read_error', 'version_read_throw', 'version_read_malformed', 'locked_read', 'begin', 'commit', 'rollback', 'drift', 'provider_transaction', 'upload_throw', 'checksum', 'false_hashes', 'empty_reference', 'empty_target' );
foreach ( $failures as $fault ) {
	$db        = sr_reset();
	$db->fault = $fault;
	if ( 'partial' === $fault ) {
		$db->versions[10] = sr_version_row( 10, 'google_drive', 'synthetic-drive' );
	} else {
		if ( 'false_hashes' === $fault ) {
			sr_root();
			$path = $GLOBALS['sr_root'] . '/source-directory';
			mkdir( $path, 0700 );
			$GLOBALS['sr_dirs'][]                    = $path;
			$GLOBALS['sr_paths']['local://original'] = $path;
		} else {
			sr_source();
		}
			$db->versions[10] = sr_version_row( 10 );
	}
	$before = array( $db->items, $db->versions );
	$report = Free_Library_Media_Storage_Migration::reconcile_item( 1, false, true, true );
	sr_assert( is_array( $report ) && 1 === $report['failed'] && 0 === $report['migrated'] && sr_deferred( $report ), $fault . ': uncertain binding never acknowledged' );
	$expected = $before;
	if ( 'drift' === $fault ) {
		$expected[0][1]['title'] = 'detached drift';
	}
	if ( 'provider_transaction' === $fault ) {
		$expected[0][1]['provider_sentinel'] = 'provider-work';
	}
	sr_assert( array( $db->items, $db->versions ) === $expected, $fault . ': exact preimages/external drift retained' );
	sr_assert( 1 === count( $GLOBALS['sr_destinations'] ) && file_exists( $GLOBALS['sr_destinations'][0] ) && 0 === $GLOBALS['sr_queues'] && 0 === $GLOBALS['sr_deletes'] && 0 === $GLOBALS['sr_retirements'], $fault . ': uncertain destination and originals retained, later effects stopped' );
	sr_assert( ! $db->held && 1 === $db->releases, $fault . ': advisory lock released on failure' );
	if ( 'provider_transaction' === $fault ) {
		sr_assert( $db->active && 0 === $db->starts && 0 === $db->rollbacks && 0 === $db->commits, 'provider-started caller work is never ended' );
	} elseif ( 'rollback' === $fault ) {
		sr_assert( $db->active && 1 === $db->rollbacks, 'failed rollback remains uncertain without repeated rollback' );
	} else {
		sr_assert( ! $db->active, $fault . ': no owned transaction leaks' );
	}
	sr_cleanup();
}

$db = sr_reset();
sr_source();
$db->versions[10]                = sr_version_row( 10 );
$db->versions[11]                = sr_version_row( 11 );
$db->fault                       = 'later';
$before                          = array( $db->items, $db->versions );
$report                          = Free_Library_Media_Storage_Migration::reconcile_item( 1, false );
$expected                        = $before;
$expected[1][10]['source_value'] = 'protected-local://copy-1';
sr_assert( 1 === $report['migrated'] && 1 === $report['failed'] && 1 === $db->commits && 1 === $db->rollbacks && array( $db->items, $db->versions ) === $expected, 'earlier committed conversion and count survive later failed binding' );
sr_assert( 2 === count( $GLOBALS['sr_destinations'] ) && file_exists( $GLOBALS['sr_destinations'][1] ) && 0 === $GLOBALS['sr_queues'], 'later failure retains both copies and stops queue' );
sr_cleanup();

$db                              = sr_reset();
$local                           = sr_source();
$attachment                      = sr_source( 'attachment://42' );
$GLOBALS['sr_attachments'][42]   = $attachment;
$db->versions[10]                = sr_version_row( 10 );
$db->versions[11]                = sr_version_row( 11, 'media_library_id', '42' );
$db->versions[12]                = sr_version_row( 12, 'google_drive', 'synthetic-drive' );
$db->items[1]['thumbnail_id']    = '42';
$db->items[1]['og_thumbnail_id'] = '42';
$report                          = Free_Library_Media_Storage_Migration::reconcile_item( 1, false, true, true );
sr_assert( sr_ok( $report ) && sr_deferred( $report ) && '0' === $db->items[1]['thumbnail_id'] && '0' === $db->items[1]['og_thumbnail_id'], 'cleanup request can convert local/attachment/Drive and optional historical cover markers' );
sr_assert( file_exists( $local ) && file_exists( $attachment ) && 0 === $GLOBALS['sr_deletes'] && 0 === $GLOBALS['sr_retirements'], 'cleanup request never deletes/enqueues/processes originals' );
$scan = Free_Library_Media_Storage_Migration::scan( 0, 100, true, true, true );
sr_assert( sr_deferred( $scan ) && sr_deferred( $scan['items'][0] ) && 0 === $GLOBALS['sr_retirements'], 'scan and item reports explicitly defer cleanup, including dry run' );
sr_cleanup();

foreach ( array( 'encrypted', 'encrypted_public', 'video', 'unsynced', 'setter_false' ) as $mode ) {
	$db               = sr_reset();
	$db->versions[10] = sr_version_row( 10, 'google_drive', 'synthetic-drive' );
	if ( 'encrypted' === $mode || 'encrypted_public' === $mode ) {
		$db->versions[10]['is_encrypted'] = '1';
	}
	if ( 'encrypted_public' === $mode ) {
		$db->items[1]['visibility'] = 'public';
	}
	if ( 'video' === $mode ) {
		$db->versions[10]['file_type'] = 'mp4';
	}
	if ( 'setter_false' === $mode ) {
		$db->items[1]['visibility'] = 'public';
		$db->fault                  = $mode; }
	$before = array( $db->items, $db->versions );
	$report = Free_Library_Media_Storage_Migration::reconcile_item( 1, false, false, 'unsynced' !== $mode );
	sr_assert( sr_ok( $report ) && array( $db->items, $db->versions ) === $before && 0 === $GLOBALS['sr_copies'] && 0 === $db->starts, $mode . ': retained skip/setter semantics without invented DB write' );
	sr_assert( 'setter_false' === $mode ? 1 === $report['migrated'] : 1 === $report['skipped'], $mode . ': existing finite acknowledgement retained' );
	sr_assert( ( 'setter_false' === $mode ? 2 : 0 ) === $GLOBALS['sr_provider_calls'] && 0 === $GLOBALS['sr_deletes'] && 0 === $GLOBALS['sr_retirements'], $mode . ': skipped sources perform no provider or destructive work' );
	sr_cleanup();
}

$db               = sr_reset();
$db->versions[10] = sr_version_row( 10, 'google_drive', 'synthetic-drive' );
$db->fault        = 'download_false';
$before           = array( $db->items, $db->versions );
$report           = Free_Library_Media_Storage_Migration::reconcile_item( 1, false, false, true );
sr_assert( is_array( $report ) && 1 === $report['failed'] && 0 === $report['migrated'] && 0 === $GLOBALS['sr_copies'] && 0 === $GLOBALS['sr_queues'] && 0 === $db->writes && array( $db->items, $db->versions ) === $before, 'false download acknowledgement cannot import, bind or queue' );
sr_assert( 1 === count( $GLOBALS['sr_files'] ) && ! file_exists( $GLOBALS['sr_files'][0] ) && ! $db->held, 'false download cleans only its allocated temporary file and releases advisory lock' );
sr_cleanup();

// A move on the server is noted on the version, so that what was chosen in the file still holds.
if ( true ) {
	/** The fingerprint as far as a move changes it, and no table of contents to read. */
	class Free_Library_Version_TOC_Service {
		public function source_fingerprint( $version ) {
			$version = (array) $version;
			return hash( 'sha256', $version['source_type'] . '|' . $version['source_value'] );
		}
		public function readiness() {
			return array( 'ready' => false );
		}
	}
}
if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $value, $flags = 0 ) {
		return json_encode( $value, $flags );
	}
}
require_once __DIR__ . '/../free-library/includes/services/class-free-library-version-toc-rebind.php';
$db = sr_reset();
sr_source();
$db->versions[10] = sr_version_row( 10 );
$before           = ( new Free_Library_Version_TOC_Service() )->source_fingerprint( $db->versions[10] );
$report           = Free_Library_Media_Storage_Migration::reconcile_item( 1, false );
$noted            = json_decode( $db->versions[10]['source_metadata'], true );
sr_assert( sr_ok( $report ) && array( $before ) === ( $noted['former_fingerprints']['was'] ?? null ), 'the moved version remembers its former fingerprint' );
sr_assert( ( new Free_Library_Version_TOC_Service() )->source_fingerprint( $db->versions[10] ) === $noted['former_fingerprints']['now'] && array_key_exists( 'opaque', $noted ), 'for the present one, beside what it held' );
sr_cleanup();

// Who may see an item is not who may read its file, so no private file is opened (ADR-0202).
foreach ( array( true, false ) as $dry_run ) {
	$db = sr_reset();
	sr_source( 'protected-local://2026/12/book.pdf' );
	$db->items[1]['visibility']          = 'public';
	$db->versions[10]                    = sr_version_row( 10, 'local_file', 'protected-local://2026/12/book.pdf' );
	$db->versions[11]                    = sr_version_row( 11, 'google_drive', 'synthetic-drive' );
	$db->versions[11]['source_metadata'] = '{"library_private":true}';
	$before                              = $db->versions;
	$report                              = Free_Library_Media_Storage_Migration::reconcile_item( 1, $dry_run, false, true );
	sr_assert( sr_ok( $report ) && 2 === $report['skipped'] && 0 === $report['migrated'], 'private files of an item that visitors may see are passed over' );
	sr_assert( $before === $db->versions && 0 === $GLOBALS['sr_copies'] && 0 === $GLOBALS['sr_provider_calls'], 'and neither copied to the open folder nor shared by their link' );
	sr_cleanup();
}

$db        = sr_reset();
$db->fault = 'scan_false';
sr_assert( is_wp_error( Free_Library_Media_Storage_Migration::scan() ), 'scan read failure is not an empty success' );
sr_cleanup();
fwrite( STDOUT, 'media-storage-reconciliation: passed=' . $passed . ' failed=' . $failed . "\n" );
exit( $failed > 0 ? 1 : 0 );

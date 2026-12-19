<?php
/**
 * Canonical-version admission against an independently established old snapshot.
 *
 * No production database or provider is used. Unknown SQL fails the fixture;
 * the actual service and public promotion implement every admission decision.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable WordPress.Files.FileName, Universal.Files.SeparateFunctionsFromOO, Generic.Files.OneObjectStructurePerFile -- This standalone contract fixture intentionally contains WordPress stubs and one strict database double.

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

/** Minimal WordPress error envelope. */
class WP_Error {
	/**
	 * Error identity.
	 *
	 * @var string
	 */
	private $code;
	/**
	 * Error message.
	 *
	 * @var string
	 */
	private $message;
	/**
	 * Error data.
	 *
	 * @var array
	 */
	private $data;
	/**
	 * Initialize an error.
	 *
	 * @param string $code Identity.
	 * @param string $message Message.
	 * @param array  $data Data.
	 */
	public function __construct( $code, $message, $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data; }
	/**
	 * Error identity.
	 *
	 * @return string
	 */
	public function get_error_code() {
		return $this->code; }
	/**
	 * Error message.
	 *
	 * @return string
	 */
	public function get_error_message() {
		return $this->message; }
	/**
	 * Error data.
	 *
	 * @return array
	 */
	public function get_error_data() {
		return $this->data; }
}
/**
 * Recognize errors.
 *
 * @param mixed $value Value.
 * @return bool
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error; }
/**
 * Normalize fixture keys.
 *
 * @param string $value Key.
 * @return string
 */
function sanitize_key( $value ) {
	return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
/**
 * Normalize fixture text.
 *
 * @param string $value Text.
 * @return string
 */
function sanitize_text_field( $value ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Minimal trusted-input WordPress stub; no runtime helper available.
	return trim( strip_tags( (string) $value ) ); }
/**
 * Normalize fixture titles.
 *
 * @param string $value Title.
 * @return string
 */
function sanitize_title( $value ) {
	return trim( preg_replace( '/[^a-z0-9\-]+/', '-', strtolower( (string) $value ) ), '-' ); }
/**
 * Preserve trusted fixture markup.
 *
 * @param string $value Markup.
 * @return string
 */
function wp_kses_post( $value ) {
	return (string) $value; }
/**
 * Encode fixture JSON.
 *
 * @param mixed $value Value.
 * @param int   $flags JSON flags.
 * @return string|false
 */
function wp_json_encode( $value, $flags = 0 ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- This is the isolated implementation of the WordPress wrapper.
	return json_encode( $value, $flags ); }
/**
 * Use a fixed test clock.
 *
 * @return string
 */
function current_time() {
	return '2026-10-05 00:00:00'; }
/**
 * Normalize fixture languages.
 *
 * @param string $value Language.
 * @param string $fallback Fallback.
 * @return string
 */
function free_library_localization_migration_ready() { return true; }
function free_library_normalize_language_code( $value, $fallback = 'und' ) {
	return $value ? strtolower( (string) $value ) : $fallback; }
/**
 * Build a fixture URL without network access.
 *
 * @param string $path Path.
 * @return string
 */
function home_url( $path ) {
	return 'https://example.invalid' . $path; }
/**
 * Build a fixture query without network access.
 *
 * @param string $key Key.
 * @param string $value Value.
 * @param string $url URL.
 * @return string
 */
function add_query_arg( $key, $value, $url ) {
	return $url . '?' . $key . '=' . $value; }
function esc_url_raw( $value ) { return (string) $value; }
function apply_filters( $hook, $value ) {
	return 'free_library_lms_course_edit_url' === $hook && isset( $GLOBALS['lms_course_edit_url_filter'] ) ? (string) $GLOBALS['lms_course_edit_url_filter'] : $value; }

/** Canonical table mapping only. */
class Free_Library_Database {
	/**
	 * Fixture mapping.
	 *
	 * @return self
	 */
	public static function instance() {
		return new self(); }
	/**
	 * Resolve a table.
	 *
	 * @param string $name Suffix.
	 * @return string
	 */
	public function get_table_name( $name ) {
		return 'wp_free_library_' . $name; }
}

/** Strict query router with separately retained current and snapshot versions. */
class FL_Version_Admission_DB {
	/**
	 * WordPress prefix.
	 *
	 * @var string
	 */
	public $prefix = 'wp_';
	/**
	 * Current diagnostic.
	 *
	 * @var string
	 */
	public $last_error = '';
	/**
	 * Generated identity.
	 *
	 * @var int
	 */
	public $insert_id = 900;
	/**
	 * Old consistent-snapshot versions.
	 *
	 * @var array
	 */
	public $snapshot = array();
	/**
	 * Current canonical versions.
	 *
	 * @var array
	 */
	public $current = array();
	/**
	 * Locked stage.
	 *
	 * @var array
	 */
	public $stage;
	/**
	 * Old consistent-snapshot stage.
	 *
	 * @var array|null
	 */
	public $snapshot_stage;
	/**
	 * Local items.
	 *
	 * @var array
	 */
	public $items = array(
		70 => array(
			'id'         => 70,
			'lms_mode'   => 0,
			'extra_data' => null,
		),
	);
	/**
	 * Bindings indexed by version pair.
	 *
	 * @var array
	 */
	public $bindings = array();
	/**
	 * Old joined removal metadata.
	 *
	 * @var array
	 */
	public $joined = array();
	/**
	 * Previous immutable projection.
	 *
	 * @var array|null
	 */
	public $previous;
	/**
	 * Read/write log.
	 *
	 * @var array
	 */
	public $log = array();
	/**
	 * DML log.
	 *
	 * @var array
	 */
	public $writes = array();
	/**
	 * Version fault injection.
	 *
	 * @var string
	 */
	public $fault = '';
	/**
	 * Explicit version result override.
	 *
	 * @var mixed
	 */
	public $fault_rows;
	/**
	 * Native count/row envelope for retained current reads.
	 *
	 * @var mixed
	 */
	public $last_result = array();

	/**
	 * Canonical engine proof override.
	 *
	 * @var mixed
	 */
	public $engine = array(
		'Name'   => 'wp_free_library_item_versions',
		'Engine' => 'InnoDB',
	);
	/**
	 * Error display suppression.
	 *
	 * @var bool
	 */
	public $suppressed = false;

	/**
	 * Quote typed fixture placeholders, including canonical identifiers.
	 *
	 * @param string $sql Template.
	 * @param mixed  ...$args Parameters.
	 * @return string
	 * @throws RuntimeException When fixture routing or injected behavior rejects the operation.
	 */
	public function esc_like( $value ) { return $value; }
	public function prepare( $sql, ...$args ) {
		if ( 'prepare_throw' === $this->fault && str_contains( $sql, 'SELECT * FROM %i WHERE id IN' ) ) {
			throw new RuntimeException( 'prepare fault' ); }
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0]; }
		foreach ( $args as $arg ) {
			$sql = preg_replace_callback(
				'/%[ids]/',
				function ( $placeholder ) use ( $arg ) {
					if ( '%i' === $placeholder[0] ) {
						return '`' . str_replace( '`', '``', (string) $arg ) . '`'; }
					return '%d' === $placeholder[0] ? (string) (int) $arg : "'" . addslashes( (string) $arg ) . "'";
				},
				$sql,
				1
			);
		}
		if ( preg_match( '/%[ids]/', $sql ) ) {
			throw new RuntimeException( 'Unbound fixture parameter' ); }
		return $sql;
	}
	/**
	 * Record a read and clear its prior diagnostic.
	 *
	 * @param string $sql SQL.
	 * @return string SQL without identifier quotes for routing only.
	 */
	private function read( $sql ) {
		$this->last_error = '';
		$this->log[]      = $sql;
		return str_replace( '`', '', $sql );
	}
	/**
	 * Read finite scalar metadata.
	 *
	 * @param string $sql SQL.
	 * @return mixed
	 * @throws RuntimeException When fixture routing or injected behavior rejects the operation.
	 */
	public function get_var( $sql ) {
		$sql = $this->read( $sql );
		if ( preg_match( "/^SHOW TABLES LIKE '([^']+)'$/", $sql, $match ) ) {
			return $match[1]; }
		if ( false !== strpos( $sql, 'SELECT youtube_code FROM' ) ) {
			return 'en'; }
		if ( str_starts_with( $sql, 'SELECT term_id FROM wp_free_library_terms' ) ) {
			return 1; }
		if ( str_starts_with( $sql, 'SHOW INDEX FROM wp_free_library_item_localizations' ) ) {
			return 'language_state'; }
		if ( str_starts_with( $sql, 'SELECT id FROM wp_free_library_items WHERE slug' ) ) {
			return null; }
		if ( str_starts_with( $sql, 'SELECT source_value FROM wp_free_library_item_versions WHERE item_id' ) ) {
			return null; }
		throw new RuntimeException( 'Unknown scalar SQL' );
	}
	/**
	 * Read exact stage/item/binding rows.
	 *
	 * @param string $sql SQL.
	 * @param string $output Output mode.
	 * @return array|null
	 * @throws RuntimeException When fixture routing or injected behavior rejects the operation.
	 */
	public function get_row( $sql, $output = ARRAY_A ) {
		admission_assert( ARRAY_A === $output, 'Rows must use associative output' );
		$sql = $this->read( $sql );
		if ( "SHOW TABLE STATUS WHERE Name = 'wp_free_library_item_versions'" === $sql ) {
			if ( 'engine_throw' === $this->fault ) {
				throw new RuntimeException( 'engine fault' ); }
			if ( 'engine_dirty' === $this->fault ) {
				$this->last_error = 'engine diagnostic'; }
			return $this->engine;
		}
		if ( str_contains( $sql, 'FROM wp_free_library_lms_projection_revisions' ) ) {
			if ( str_contains( $sql, "projection_state = 'promoted'" ) ) {
				return $this->previous; }
			return str_ends_with( $sql, 'FOR UPDATE' ) ? $this->stage : ( $this->snapshot_stage ?? $this->stage );
		}
		if ( preg_match( '/FROM wp_free_library_items WHERE id = (\d+)/', $sql, $match ) ) {
			return $this->items[ (int) $match[1] ] ?? null; }
		if ( preg_match( '/FROM wp_free_library_youtube_caption_bindings WHERE youtube_video_version_id = (\d+) AND subtitle_version_id = (\d+)/', $sql, $match ) ) {
			return $this->bindings[ $match[1] . ':' . $match[2] ] ?? null; }
		if ( str_contains( $sql, 'FROM wp_free_library_youtube_caption_sagas' ) && str_contains( $sql, 'requirement_key' ) ) {
			return null; }
		throw new RuntimeException( 'Unknown row SQL' );
	}
	/**
	 * Read finite identity sets.
	 *
	 * @param string $sql SQL.
	 * @return array
	 * @throws RuntimeException When fixture routing or injected behavior rejects the operation.
	 */
	public function get_col( $sql ) {
		$sql = $this->read( $sql );
		if ( preg_match( '/^SELECT id FROM wp_free_library_items WHERE id IN \(([^)]+)\)/', $sql, $match ) ) {
			return array_values( array_intersect( array_map( 'intval', explode( ',', $match[1] ) ), array_keys( $this->items ) ) ); }
		if ( str_starts_with( $sql, 'SELECT term_id FROM wp_free_library_terms' ) ) {
			return array( 1 ); }
		throw new RuntimeException( 'Unknown column SQL' );
	}
	/**
	 * Route only reviewed finite row sets.
	 *
	 * @param string $sql SQL.
	 * @param string $output Output mode.
	 * @return mixed
	 * @throws RuntimeException When fixture routing or injected behavior rejects the operation.
	 */
	public function get_results( $sql, $output = ARRAY_A ) {
		admission_assert( ARRAY_A === $output, 'Results must use associative output' );
		$sql = $this->read( $sql );
		if ( preg_match( '/^SELECT \* FROM wp_free_library_item_versions WHERE id IN \(([^)]+)\)(.*)$/', $sql, $match ) ) {
			if ( 'throw' === $this->fault ) {
				throw new RuntimeException( 'version read fault' ); }
			if ( 'dirty' === $this->fault ) {
				$this->last_error = 'version diagnostic'; }
			if ( 'rows' === $this->fault ) {
				return $this->fault_rows; }
			$records = str_contains( $match[2], 'FOR UPDATE' ) ? $this->current : $this->snapshot;
			$ids     = array_map( 'intval', explode( ',', $match[1] ) );
			return array_values( array_intersect_key( $records, array_fill_keys( $ids, true ) ) );
		}
		if ( str_contains( $sql, 'INNER JOIN wp_free_library_youtube_caption_sagas owner' ) ) {
			return $this->joined; }
		if ( str_contains( $sql, 'FROM wp_free_library_youtube_caption_sagas' ) && str_contains( $sql, 'requirement_key IN' ) ) {
			return array(); }
		if ( str_contains( $sql, 'FROM wp_free_library_youtube_caption_bindings' ) && preg_match_all( '/youtube_video_version_id = (\d+) AND subtitle_version_id = (\d+)/', $sql, $pairs, PREG_SET_ORDER ) ) {
			$rows = array();
			foreach ( $pairs as $pair ) {
				$row = $this->bindings[ $pair[1] . ':' . $pair[2] ] ?? null;
				if ( null !== $row ) {
					$rows[] = $row;
				}
			}
			return $rows; }
		if ( str_contains( $sql, 'FROM wp_free_library_youtube_caption_sagas' ) && str_ends_with( $sql, 'ORDER BY id ASC FOR UPDATE' ) ) {
			return array(); }
		if ( str_contains( $sql, 'FROM wp_free_library_items WHERE lms_mode = 1' ) ) {
			return array(); }
		if ( str_contains( $sql, 'FROM wp_free_library_item_versions' ) && str_contains( $sql, 'source_metadata IS NOT NULL' ) ) {
			return array(); }
		if ( str_contains( $sql, 'FROM wp_free_library_item_localizations' ) && str_contains( $sql, 'external_source_id' ) ) {
			return array(); }
		throw new RuntimeException( 'Unknown result SQL' );
	}
	/**
	 * Preserve the actual transaction detector's savepoint probes.
	 *
	 * @param bool $suppress Suppression flag.
	 * @return bool Prior flag.
	 */
	public function suppress_errors( $suppress = true ) {
		$old              = $this->suppressed;
		$this->suppressed = $suppress;
		return $old; }
	/**
	 * Accept caller-transaction probes and the finite owned graph writes.
	 *
	 * @param string $sql SQL.
	 * @return int
	 * @throws RuntimeException When fixture routing or injected behavior rejects the operation.
	 */
	public function query( $sql ) {
		if ( "SHOW COLUMNS FROM `wp_free_library_items` WHERE Field = 'youtube_id'" === $sql ) {
			$this->read( $sql );
			$this->last_result = array( (object) array( 'Field' => 'youtube_id' ) );
			return 1;
		}
		if ( str_starts_with( $sql, 'SELECT id, youtube_id' ) ) {
			$sql = $this->read( $sql );
			preg_match( '/WHERE id = (\d+)/', $sql, $match );
			$row               = $this->items[ (int) $match[1] ] ?? null;
			$this->last_result = $row ? array(
				(object) array(
					'id'         => $row['id'],
					'youtube_id' => $row['youtube_id'],
				),
			) : array();
			return count( $this->last_result );
		}
		if ( str_starts_with( $sql, 'SELECT' ) && str_contains( $sql, 'FOR UPDATE' ) ) {
			if ( str_contains( $sql, 'item_versions' ) ) {
				$rows = $this->get_results( $sql, ARRAY_A );
			} elseif ( str_contains( $sql, 'id IN' ) ) {
				$rows = array_map( fn( $id ) => array( 'id' => $id ), $this->get_col( $sql ) );
			} else {
				$row  = $this->get_row( $sql, ARRAY_A );
				$rows = null === $row ? array() : array( $row );
			}
			$this->last_result = is_array( $rows ) ? array_map( fn( $row ) => is_array( $row ) ? (object) $row : $row, $rows ) : $rows;
			return is_array( $rows ) ? count( $rows ) : false;
		}
		$this->last_error = '';
		$this->log[]      = $sql;
		if ( preg_match( '/^(?:SAVEPOINT|RELEASE SAVEPOINT) free_library_command_guard_[a-f0-9]{32}$/D', $sql ) ) {
			return 0; }
		if ( str_starts_with( str_replace( '`', '', $sql ), 'UPDATE wp_free_library_items SET localization_source_hash' ) ) {
			$this->read( $sql );
			return 1; }
		if ( preg_match( '/^(?:DELETE FROM wp_free_library_(?:term_relationships|item_relations)|INSERT IGNORE INTO wp_free_library_term_relationships)/', $sql ) ) {
			$this->writes[] = $sql;
			return 1; }
		throw new RuntimeException( 'Unknown write or transaction control' );
	}
	/**
	 * Record finite graph inserts.
	 *
	 * @param string $table Table.
	 * @param array  $data Data.
	 * @return int
	 * @throws RuntimeException When fixture routing or injected behavior rejects the operation.
	 */
	public function insert( $table, $data ) {
		if ( ! in_array( $table, array( 'wp_free_library_items', 'wp_free_library_item_versions' ), true ) ) {
			throw new RuntimeException( 'Unknown insert table' ); }
		++$this->insert_id;
		if ( 'wp_free_library_items' === $table ) {
			$this->items[ $this->insert_id ] = $data + array(
				'id'         => $this->insert_id,
				'youtube_id' => null,
			);
		}
		$this->writes[] = array(
			'table' => $table,
			'data'  => $data,
			'id'    => $this->insert_id,
		);
		return 1;
	}
	/**
	 * Record finite graph updates.
	 *
	 * @param string $table Table.
	 * @param array  $data Data.
	 * @param array  $where Guard.
	 * @return int
	 * @throws RuntimeException When fixture routing or injected behavior rejects the operation.
	 */
	public function update( $table, $data, $where ) {
		if ( ! in_array( $table, array( 'wp_free_library_items', 'wp_free_library_lms_projection_revisions' ), true ) ) {
			throw new RuntimeException( 'Unknown update table' ); }
		if ( 'wp_free_library_items' === $table && isset( $this->items[ (int) $where['id'] ] ) ) {
			$this->items[ (int) $where['id'] ] = array_merge( $this->items[ (int) $where['id'] ], $data );
		}
		$this->writes[] = array(
			'table' => $table,
			'data'  => $data,
			'where' => $where,
		);
		return 1;
	}
}

/** Fail immediately on any provider use. */
class FL_Version_Admission_Provider {
	/**
	 * Invocation count.
	 *
	 * @var int
	 */
	public $calls = 0;
	/**
	 * Reject every provider operation.
	 *
	 * @param string $name Method.
	 * @param array  $args Arguments.
	 * @return void
	 * @throws RuntimeException When fixture routing or injected behavior rejects the operation.
	 */
	public function __call( $name, $args ) {
		++$this->calls;
		throw new RuntimeException( 'Unexpected provider I/O' ); }
}
/** Local fixture storage with reference-specific physical VTT paths. */
class FL_Version_Admission_Storage {
	/**
	 * Accessed references.
	 *
	 * @var array
	 */
	public $calls = array();
	/**
	 * Physical path mapping.
	 *
	 * @var array
	 */
	public $paths = array();
	/**
	 * Return a private fixture file only.
	 *
	 * @param string $reference Reference.
	 * @return string
	 */
	public function get_path( $reference ) {
		$this->calls[] = $reference;
		return $this->paths[ $reference ] ?? ''; }
}

if ( ! function_exists( 'free_library_product_name' ) ) {
	/**
	 * Provide the product name for the isolated fixture.
	 *
	 * @return string
	 */
	function free_library_product_name() {
		return 'Carlina Library';
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-transaction-state.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-adapter.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-localization-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-lms-projection-service.php';

/**
 * Fail one behavioral acceptance assertion.
 *
 * @param bool   $condition Condition.
 * @param string $message Description.
 * @return void
 * @throws RuntimeException When a behavioral assertion fails.
 */
function admission_assert( $condition, $message ) {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Static test assertion messages go only to the CLI error stream.
		throw new RuntimeException( $message ); } }
/**
 * Require an exact error identity/status and no DML or transaction controls.
 *
 * @param mixed                   $result Service result.
 * @param string                  $code Expected identity.
 * @param int                     $status Expected status.
 * @param FL_Version_Admission_DB $db Fixture database.
 * @return void
 */
function admission_error( $result, $code, $status, $db ) {
	admission_assert( is_wp_error( $result ) && $code === $result->get_error_code() && $status === $result->get_error_data()['status'], $code . ' must retain exact error/status' );
	admission_assert( array() === $db->writes, $code . ' must precede every DML write' );
	admission_assert(
		! array_filter(
			$db->log,
			function ( $sql ) {
				return preg_match( '/^(?:BEGIN|START TRANSACTION|COMMIT|ROLLBACK)\b/', $sql );
			}
		),
		'Promotion must preserve caller transaction ownership'
	);
}
/**
 * Create a linked candidate and an old consistent snapshot.
 *
 * @param array $tracks Media tracks.
 * @param array $versions Canonical versions.
 * @return FL_Version_Admission_DB
 */
function admission_fixture( $tracks = array(), $versions = array() ) {
	global $wpdb;
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Replace the runtime database principal with an isolated test double.
	$wpdb           = new FL_Version_Admission_DB();
	$payload        = array(
		'schema'       => 1,
		'course'       => array(
			'id'                => 9,
			'title'             => 'Fixture course',
			'status'            => 'published',
			'source_language'   => 'en',
			'library_sync_mode' => 'linked',
			'library_item_id'   => 70,
		),
		'media_tracks' => $tracks,
	);
	$json           = wp_json_encode( $payload );
	$wpdb->stage    = array(
		'id'                          => 1,
		'lms_course_id'               => 9,
		'lms_revision_id'             => 11,
		'projection_state'            => 'staged',
		'payload'                     => $json,
		'checksum'                    => hash( 'sha256', $json ),
		'expected_active_revision_id' => 0,
	);
	$wpdb->snapshot = $versions;
	$wpdb->current  = $versions;
	return $wpdb;
}
/**
 * Build a ready track with intentionally unsorted source identities.
 *
 * @param int    $id Track identity.
 * @param string $role Role.
 * @param array  $ids Version identities.
 * @return array
 */
function admission_track( $id, $role, $ids ) {
	return array(
		'id'               => $id,
		'role'             => $role,
		'entity_type'      => 'course',
		'entity_id'        => 9,
		'language_code'    => 'en',
		'timeline_group'   => 'original',
		'readiness_status' => 'ready',
		'sources'          => array_map(
			function ( $version_id ) {
				return array(
					'library_version_id' => $version_id,
					'provider'           => 'library',
					'readiness_status'   => 'ready',
				);
			},
			$ids
		),
	);
}
/**
 * Get only canonical candidate-version SQL from a fixture log.
 *
 * @param FL_Version_Admission_DB $db Database.
 * @return array
 */
function admission_version_queries( $db ) {
	return array_values(
		array_filter(
			$db->log,
			function ( $sql ) {
				return str_starts_with( $sql, 'SELECT * FROM `wp_free_library_item_versions` WHERE id IN' );
			}
		)
	); }

$provider = new FL_Version_Admission_Provider();
$storage  = new FL_Version_Admission_Storage();
$service  = new Free_Library_LMS_Projection_Service(
	array(
		'youtube_api'      => $provider,
		'google_drive_api' => $provider,
		'local_storage'    => $storage,
	)
);
$video    = array(
	'id'               => 101,
	'item_id'          => 70,
	'source_type'      => 'youtube',
	'source_value'     => 'current-video',
	'version_role'     => 'main',
	'readiness_status' => 'ready',
);
$native   = array(
	'id'                  => 111,
	'item_id'             => 70,
	'source_type'         => 'local_file',
	'source_value'        => 'current-native',
	'version_role'        => 'main',
	'readiness_status'    => 'ready',
	'playback_compatible' => 1,
	'file_type'           => 'video/mp4',
	'is_encrypted'        => 0,
);
$tracks   = array( admission_track( 41, 'main', array( 111, 101, 111 ) ) );
$versions = array(
	111 => $native,
	101 => $video,
);

$db = admission_fixture();
admission_assert( true === $service->validate_projection( 9, json_decode( $db->stage['payload'], true ) ), 'Public reference-free validation returns exact true' );
admission_assert( array() === admission_version_queries( $db ), 'Reference-free validation does not query versions' );
admission_assert( ! str_contains( implode( '\n', $db->log ), 'SHOW TABLE STATUS' ), 'Reference-free validation does not probe engines' );
$result = $service->promote_projection( 9, 11 );
admission_assert( ! is_wp_error( $result ) && 'linked_validate' === $result['projection_mode'], 'Public reference-free promotion succeeds' );
admission_assert( array() === admission_version_queries( $db ), 'Reference-free promotion takes no version locks' );
admission_assert( ! str_contains( implode( '\n', $db->log ), 'SHOW TABLE STATUS' ), 'Reference-free promotion does not probe engines' );

$db = admission_fixture( $tracks, $versions );
admission_assert( true === $service->validate_projection( 9, json_decode( $db->stage['payload'], true ) ), 'Public nonempty validation returns exact true' );
admission_assert( ! str_contains( implode( '\n', $db->log ), 'FOR UPDATE' ), 'Public validation remains lock-free' );
admission_assert( ! str_contains( implode( '\n', $db->log ), 'SHOW TABLE STATUS' ), 'Ordinary validation does not probe engines' );
$db->log = array();
$result  = $service->promote_projection( 9, 11 );
admission_assert( ! is_wp_error( $result ), 'Healthy public promotion succeeds' );
admission_assert( array( 'SELECT * FROM `wp_free_library_item_versions` WHERE id IN (101,111) ORDER BY id ASC FOR UPDATE' ) === admission_version_queries( $db ), 'Promotion deduplicates/sorts/retains versions once and never rereads candidate versions plainly' );

$no_id_tracks = $tracks;
unset( $no_id_tracks[0]['sources'][0]['library_version_id'] );
$db = admission_fixture( $no_id_tracks, $versions );
admission_error( $service->promote_projection( 9, 11 ), 'library_projection_version_required', 409, $db );

foreach ( array(
	'readiness' => 'library_projection_version_not_ready',
	'role'      => 'library_projection_version_role_mismatch',
	'deleted'   => 'library_projection_version_missing',
) as $scenario => $code ) {
	$db = admission_fixture( $tracks, $versions );
	if ( 'readiness' === $scenario ) {
		$db->current[101]['readiness_status'] = 'draft'; }
	if ( 'role' === $scenario ) {
		$db->current[101]['version_role'] = 'subtitle'; }
	if ( 'deleted' === $scenario ) {
		unset( $db->current[101] ); }
	admission_error( $service->promote_projection( 9, 11 ), $code, 409, $db );
}
foreach ( array(
	false,
	null,
	array(),
	array(
		'Name'   => 'wrong_table',
		'Engine' => 'InnoDB',
	),
	array( 'Name' => 'wp_free_library_item_versions' ),
	array(
		'Name'   => 'wp_free_library_item_versions',
		'Engine' => 'MyISAM',
	),
) as $bad_engine ) {
	$db         = admission_fixture( $tracks, $versions );
	$db->engine = $bad_engine;
	admission_error( $service->promote_projection( 9, 11 ), 'library_projection_version_read_failed', 500, $db );
	admission_assert( array() === admission_version_queries( $db ), 'Invalid engine evidence precedes the version SELECT' );
}
foreach ( array( 'engine_throw', 'engine_dirty' ) as $engine_fault ) {
	$db        = admission_fixture( $tracks, $versions );
	$db->fault = $engine_fault;
	admission_error( $service->promote_projection( 9, 11 ), 'library_projection_version_read_failed', 500, $db );
	admission_assert( array() === admission_version_queries( $db ), 'Failed engine evidence precedes the version SELECT' );
}

foreach ( array( 'throw', 'prepare_throw', 'dirty' ) as $fault ) {
	$db        = admission_fixture( $tracks, $versions );
	$db->fault = $fault;
	admission_error( $service->promote_projection( 9, 11 ), 'library_projection_version_read_failed', 500, $db );
}
foreach ( array( false, null, array( 'key' => $video ), array( false ), array( array() ), array( $video, $video ), array( array_merge( $video, array( 'id' => 999 ) ) ), array( array_merge( $video, array( 'id' => '0101' ) ) ), array( array_merge( $video, array( 'id' => 0 ) ) ), array( array_merge( $video, array( 'id' => 101.0 ) ) ) ) as $malformed ) {
	$db             = admission_fixture( $tracks, $versions );
	$db->fault      = 'rows';
	$db->fault_rows = $malformed;
	admission_error( $service->promote_projection( 9, 11 ), 'library_projection_version_read_failed', 500, $db );
}
$db          = admission_fixture( $tracks, $versions );
$db->current = array();
admission_error( $service->promote_projection( 9, 11 ), 'library_projection_version_missing', 409, $db );

// Canonical metadata consumers see retained current facts even when both the
// ordinary stage and ordinary version reads describe an older snapshot.
$vtt                               = "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nCurrent\n";
$digest                            = hash( 'sha256', $vtt );
$subtitle                          = array(
	'id'               => 201,
	'item_id'          => 70,
	'source_type'      => 'local_file',
	'source_value'     => 'current-vtt',
	'version_role'     => 'subtitle',
	'readiness_status' => 'ready',
	'file_type'        => 'text/vtt',
	'language_code'    => 'en',
	'timeline_group'   => 'original',
	'source_hash'      => $digest,
);
$caption_tracks                    = array( admission_track( 41, 'main', array( 101, 111 ) ), admission_track( 43, 'subtitle', array( 201 ) ) );
$caption_versions                  = $versions + array( 201 => $subtitle );
$db                                = admission_fixture( $caption_tracks, $caption_versions );
$db->snapshot[201]['source_hash']  = str_repeat( 'b', 64 );
$db->snapshot[201]['source_value'] = 'old-vtt';
$db->bindings['101:201']           = array(
	'id'                       => 2,
	'youtube_video_version_id' => 101,
	'subtitle_version_id'      => 201,
	'youtube_caption_id'       => 'managed-caption',
	'sync_status'              => 'synced',
	'source_hash'              => $digest,
);
$db->snapshot_stage                = array_merge(
	$db->stage,
	array(
		'payload'  => '{}',
		'checksum' => hash( 'sha256', '{}' ),
	)
);
$result                            = $service->promote_projection( 9, 11 );
admission_assert( ! is_wp_error( $result ), 'Strict caption readiness uses retained current subtitle digest and locked stage' );
admission_assert( 1 === count( admission_version_queries( $db ) ), 'Strict captions do not reread candidate versions' );
foreach ( $db->items as $stored_item ) {
	$stored_extra = json_decode( (string) ( $stored_item['extra_data'] ?? '' ), true );
	if ( is_array( $stored_extra ) && 'course' === ( $stored_extra['lms_entity_type'] ?? '' ) ) {
		admission_assert( ! isset( $stored_extra['lms_edit_url'], $stored_extra['lms_course_edit_url'], $stored_extra['source_edit_url'] ), 'Without an integration-supplied editor URL the projection stores no LMS edit link' );
	}
}

// A physical fixture lives only in the authorized private receipt directory.
$private_dir = getenv( 'FREE_LIBRARY_ADMISSION_TEST_DIR' );
$private_dir = $private_dir ? $private_dir : sys_get_temp_dir();
$vtt_path    = $private_dir . '/free-library-version-admission-' . bin2hex( random_bytes( 8 ) ) . '.vtt';
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Local disposable fixture, no WordPress runtime/filesystem API.
file_put_contents( $vtt_path, $vtt );
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Restrict private disposable fixture permissions.
chmod( $vtt_path, 0600 );
$storage->paths['current-vtt']    = $vtt_path;
$db                               = admission_fixture( $caption_tracks, $caption_versions );
$db->snapshot[111]['file_type']   = 'text/plain';
$db->snapshot[201]['source_type'] = 'url';
$db->snapshot[201]['source_hash'] = str_repeat( 'a', 64 );
$db->snapshot_stage               = array_merge(
	$db->stage,
	array(
		'payload'  => '{}',
		'checksum' => hash( 'sha256', '{}' ),
	)
);
$result                           = $service->promote_projection( 9, 11, array( 'defer_captions' => true ) );
admission_assert( ! is_wp_error( $result ) && true === $result['captions_deferred'], 'Deferred native/VTT proof uses current map and locked payload' );
admission_assert( array( 'current-vtt' ) === $storage->calls, 'Physical VTT consumer uses current reference' );
admission_assert(
	! array_filter(
		$db->writes,
		function ( $write ) {
			return is_array( $write ) && str_contains( $write['table'], 'caption' );
		}
	),
	'Deferred promotion never writes bindings'
);
admission_assert( 1 === count( admission_version_queries( $db ) ), 'Deferred proof does not reread candidate versions' );

$db                            = admission_fixture( $caption_tracks, $caption_versions );
$db->current[111]['file_type'] = 'text/plain';
admission_error( $service->promote_projection( 9, 11, array( 'defer_captions' => true ) ), 'library_projection_deferred_delivery_unavailable', 409, $db );
$db                              = admission_fixture( $caption_tracks, $caption_versions );
$db->current[201]['source_hash'] = str_repeat( 'c', 64 );
admission_error( $service->promote_projection( 9, 11, array( 'defer_captions' => true ) ), 'library_projection_deferred_delivery_unavailable', 409, $db );

$db                                     = admission_fixture( array( admission_track( 41, 'main', array( 111 ) ) ), array( 111 => $native ) );
$payload                                = json_decode( $db->stage['payload'], true );
$payload['course']['library_sync_mode'] = 'owned';
unset( $payload['course']['library_item_id'] );
$db->stage['payload']              = wp_json_encode( $payload );
$db->stage['checksum']             = hash( 'sha256', $db->stage['payload'] );
$db->current[111]                 += array(
	'author_id'         => 17,
	'original_filename' => 'current.mp4',
	'source_metadata'   => '{"current":true}',
	'source_hash'       => str_repeat( 'd', 64 ),
);
$db->snapshot[111]['source_value'] = 'old-native';
$db->snapshot[111]['file_type']    = 'old/type';
$GLOBALS['lms_course_edit_url_filter'] = 'https://editor.invalid/course';
$result                            = $service->promote_projection( 9, 11 );
unset( $GLOBALS['lms_course_edit_url_filter'] );
admission_assert( ! is_wp_error( $result ) && 'owned' === $result['projection_mode'], 'Actual public owned graph promotion succeeds' );
$root_extra = array();
foreach ( $db->items as $stored_item ) {
	$stored_extra = json_decode( (string) ( $stored_item['extra_data'] ?? '' ), true );
	if ( is_array( $stored_extra ) && 'course' === ( $stored_extra['lms_entity_type'] ?? '' ) ) {
		$root_extra = $stored_extra;
	}
}
admission_assert( 'https://editor.invalid/course' === ( $root_extra['lms_edit_url'] ?? null ) && ! isset( $root_extra['lms_course_edit_url'], $root_extra['source_edit_url'] ), 'An integration-supplied editor URL is stored once under the canonical key' );
$copies = array_values(
	array_filter(
		$db->writes,
		function ( $write ) {
			return is_array( $write ) && 'wp_free_library_item_versions' === $write['table'];
		}
	)
);
admission_assert( 1 === count( $copies ) && 'current-native' === $copies[0]['data']['source_value'] && 'video/mp4' === $copies[0]['data']['file_type'] && 17 === $copies[0]['data']['author_id'] && str_repeat( 'd', 64 ) === $copies[0]['data']['source_hash'], 'Owned copy uses current fields and source hash' );
admission_assert( true === json_decode( $copies[0]['data']['source_metadata'], true )['current'], 'Owned copy preserves current source metadata' );
admission_assert( 1 === count( admission_version_queries( $db ) ), 'Owned copy never rereads canonical candidate versions' );

// Saga-owned historical removal must replace old join metadata; the candidate
// record wins when the historical video is also part of the current candidate.
$db               = admission_fixture( array( admission_track( 41, 'main', array( 101 ) ) ), array( 101 => $video ) );
$db->joined       = array(
	array(
		'id'                       => 5,
		'youtube_video_version_id' => 101,
		'subtitle_version_id'      => 301,
		'youtube_caption_id'       => 'old-managed',
		'sync_status'              => 'synced',
		'source_hash'              => $digest,
		'youtube_video_id'         => 'stale-video',
		'subtitle_source_type'     => 'url',
		'subtitle_source_value'    => 'stale-vtt',
		'timeline_group'           => 'stale',
		'language_code'            => 'fr',
	),
);
$db->current[301] = array_merge(
	$subtitle,
	array(
		'id'             => 301,
		'source_value'   => 'current-history',
		'language_code'  => 'de',
		'timeline_group' => 'alternate',
	)
);
$result           = $service->promote_projection( 9, 11 );
admission_error( $result, 'library_projection_captions_pending', 409, $db );
$removal = $result->get_error_data()['pending_requirements'][0];
admission_assert( 'current-video' === $removal['youtube_video_id'] && 'current-history' === $removal['subtitle_source_value'] && 'local_file' === $removal['subtitle_source_type'] && 'alternate' === $removal['timeline_group'] && 'de' === $removal['language_code'], 'Historical removal consumers discard stale joined facts' );
admission_assert( array( 'SELECT * FROM `wp_free_library_item_versions` WHERE id IN (101) ORDER BY id ASC FOR UPDATE', 'SELECT * FROM `wp_free_library_item_versions` WHERE id IN (301) ORDER BY id ASC FOR UPDATE' ) === admission_version_queries( $db ), 'Historical versions receive checked ordered retained reads without rereading candidates' );

$db                      = admission_fixture();
$previous_payload        = array( 'media_tracks' => array( admission_track( 41, 'main', array( 101 ) ), admission_track( 43, 'subtitle', array( 301 ) ) ) );
$db->previous            = array( 'payload' => wp_json_encode( $previous_payload ) );
$db->bindings['101:301'] = array(
	'id'                       => 6,
	'youtube_video_version_id' => 101,
	'subtitle_version_id'      => 301,
	'youtube_caption_id'       => 'legacy-managed',
	'sync_status'              => 'synced',
	'source_hash'              => $digest,
);
$result                  = $service->promote_projection( 9, 11 );
admission_error( $result, 'library_projection_captions_pending', 409, $db );
$removal = $result->get_error_data()['pending_requirements'][0];
admission_assert( '' === $removal['youtube_video_id'] && '' === $removal['subtitle_source_value'] && 'original' === $removal['timeline_group'] && 'en' === $removal['language_code'], 'Missing historical versions retain previous-pair fallback and managed removal intent' );
admission_assert( array( 'SELECT * FROM `wp_free_library_item_versions` WHERE id IN (101,301) ORDER BY id ASC FOR UPDATE' ) === admission_version_queries( $db ), 'Missing historical facts remain clean retained absence' );
admission_assert( 0 === $provider->calls, 'No admission or consumer case calls a provider' );

// The editor link: payload, then filter, then the integration adapter; a
// stored value is never dropped merely because nothing was supplied.
/**
 * Declare the optional host gateway only in the cases that need it.
 *
 * @return void
 */
function admission_declare_gateway(): void {
	if ( ! class_exists( 'IARF_LMS_Library_Gateway' ) ) {
		class IARF_LMS_Library_Gateway {
			const CONTRACT_VERSION = 1;
		}
	}
}
$edit_url_method = ( new ReflectionClass( 'Free_Library_LMS_Projection_Service' ) )->getMethod( 'with_course_edit_url' );
$edit_extra      = static function ( array $extra, array $course ) use ( $edit_url_method, $service ): array {
	return $edit_url_method->invoke( $service, $extra, $course, 9 );
};
$course_link     = array(
	'id'   => 9,
	'slug' => 'history-101',
);
$neutral         = $edit_extra( array( 'kept' => 1 ), $course_link );
admission_assert( array( 'kept' => 1 ) === $neutral, 'A neutral install stores no LMS editor link.' );
$stored = $edit_extra(
	array(
		'lms_edit_url'        => 'https://kept.invalid/course',
		'lms_course_edit_url' => 'https://kept.invalid/course',
	),
	$course_link
);
admission_assert( 'https://kept.invalid/course' === ( $stored['lms_edit_url'] ?? null ), 'An existing stored editor link survives a re-projection without a supplied URL.' );
$GLOBALS['lms_course_edit_url_filter'] = 'https://filter.invalid/course';
$from_payload = $edit_extra( array(), array_merge( $course_link, array( 'edit_url' => 'https://payload.invalid/course' ) ) );
admission_assert( 'https://payload.invalid/course' === ( $from_payload['lms_edit_url'] ?? null ), 'The projection payload editor URL wins over the filter.' );
$from_filter = $edit_extra( array(), $course_link );
admission_assert( 'https://filter.invalid/course' === ( $from_filter['lms_edit_url'] ?? null ) && ! isset( $from_filter['lms_course_edit_url'], $from_filter['source_edit_url'] ), 'The filter supplies one canonical editor key.' );
unset( $GLOBALS['lms_course_edit_url_filter'] );
admission_declare_gateway();
$from_adapter         = $edit_extra( array(), $course_link );
$expected_adapter_url = add_query_arg( 'workspace', 'translations', home_url( '/network/courses/history-101/edit/' ) );
admission_assert( $expected_adapter_url === ( $from_adapter['lms_edit_url'] ?? null ), 'The adapter supplies the Network course translations route when the integration is active.' );
$from_slugless         = $edit_extra( array(), array( 'id' => 9 ) );
$expected_slugless_url = add_query_arg( 'workspace', 'translations', home_url( '/network/courses/9/edit/' ) );
admission_assert( $expected_slugless_url === ( $from_slugless['lms_edit_url'] ?? null ), 'A slugless course keeps its editor link by falling back to the course id.' );

// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove the exact private disposable VTT fixture.
unlink( $vtt_path );
echo "LMS canonical version admission: passed\n";

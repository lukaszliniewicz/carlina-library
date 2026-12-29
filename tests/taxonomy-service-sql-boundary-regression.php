<?php

declare( strict_types=1 );

/**
 * Taxonomy service SQL status and caller preflight regression.
 *
 * This harness uses the production taxonomy, item-write, structure, and media
 * services with a query-specific wpdb double. It deliberately keeps provider
 * and persistence behavior bounded so failures can prove ordering without a
 * live WordPress installation.
 */

define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );
define( 'ARRAY_A', 'ARRAY_A' );

require_once __DIR__ . '/fixtures/taxonomy/class-free-library-local-storage.php';

$GLOBALS['taxonomy_service_assertions'] = 0;
$GLOBALS['taxonomy_service_cache_bumps'] = 0;
$GLOBALS['taxonomy_service_local_calls'] = array();

final class WP_Error {
	private $code;
	private $message;
	private $data;

	public function __construct( $code, $message = '', $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}

	public function get_error_data() {
		return $this->data;
	}

	/**
	 * Replace the latest metadata for this fixture's single error code.
	 *
	 * @param mixed  $data Original and finite recovery metadata.
	 * @param string $code Fixture code, or empty for its default code.
	 * @return void
	 */
	public function add_data( $data, $code = '' ): void {
		if ( '' === $code || $this->code === $code ) {
			$this->data = $data;
		}
	}
}

function is_multisite() { return false; }
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

function __( $value, $domain = null ) {
	unset( $domain );
	return (string) $value;
}

function free_library_decode_input( $value ) {
	return $value;
}

function free_library_assert_item_library_writable( $item ) {
	unset( $item );
	return true;
}

function free_library_get_item_for_permissions( $item_id ) {
	return (object) array(
		'id'                  => (int) $item_id,
		'lms_mode'            => 0,
		'extra_data'          => null,
		'visibility'          => 'public',
		'access_level'        => 'default',
		'content_revision'    => 1,
		'thumbnail_id'        => 0,
		'thumbnail_gdrive_id' => null,
		'thumbnail_path'      => null,
		'og_thumbnail_id'     => 0,
	);
}

/**
 * Isolated per-child edit authority for hierarchy completion cases.
 *
 * @param mixed $item Item or identity.
 * @param array $params Unused request parameters.
 * @param int   $user_id Unused explicit principal.
 * @return bool Always authorised in this behavioural fixture.
 */
function free_library_user_can_edit_item( $item, $params = array(), $user_id = 0 ) {
	unset( $item, $params, $user_id );
	return true;
}

function free_library_localization_migration_ready() {
	return true;
}

function free_library_bump_public_cache_version() {
	$GLOBALS['taxonomy_service_cache_bumps']++;
	return true;
}

function free_library_item_allows_public_activity() {
	return false;
}

function free_library_schedule_subtitle_sync() {
	return true;
}

function free_library_is_editor_or_admin() {
	return true;
}

function get_current_user_id() {
	return 7;
}

function current_time( $type = 'mysql' ) {
	unset( $type );
	return '2026-08-21 12:00:00';
}

function get_option( $name, $default = false ) {
	return 'free_library_google_drive_folder_id' === $name ? 'drive-root' : $default;
}

function sanitize_text_field( $value ) {
	return trim( (string) $value );
}

function sanitize_textarea_field( $value ) {
	return trim( (string) $value );
}

function sanitize_key( $value ) {
	return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) );
}

function sanitize_title( $value ) {
	return trim( preg_replace( '/[^a-z0-9-]+/i', '-', strtolower( (string) $value ) ), '-' );
}

function wp_generate_password( $length = 12, $special = true ) {
	unset( $special );
	return str_repeat( 'x', (int) $length );
}

function wp_unslash( $value ) {
	return $value;
}

function wp_kses_post( $value ) {
	return (string) $value;
}

function wp_json_encode( $value, $flags = 0 ) {
	return json_encode( $value, $flags );
}

function free_library_normalize_language_code( $value, $fallback = 'und' ) {
	$value = strtolower( trim( (string) $value ) );
	return '' === $value ? $fallback : $value;
}

function free_library_parse_date_for_sql( $value ) {
	return (string) $value;
}

function absint( $value ) {
	return abs( (int) $value );
}

final class Free_Library_Database {
	public static function instance() {
		return new self();
	}

	public function get_table_name( $name ) {
		return 'wp_free_library_' . $name;
	}
}

final class Free_Library_Type_Registry {
	public static function is_container( $archetype ) {
		return in_array( $archetype, array( 'container' ), true );
	}
}

final class Free_Library_Localization_Service {
	public function get_source_hash( $item ) {
		return sha1( wp_json_encode( $item ) );
	}

	/**
	 * Return the healthy native stale-marker result.
	 *
	 * @return int Number of fixture rows changed.
	 */
	public function mark_item_localizations_stale() {
		return 1;
	}

	/**
	 * Report the healthy stored item source hash.
	 *
	 * @param array $item Item as stored.
	 * @return bool Always true for this fixture.
	 */
	public function write_item_source_hash( $item ) {
		unset( $item );
		return true;
	}
}

final class Free_Library_Cover_Derivatives {
	public static function build_fallback_paths( $path ) {
		return array( 'thumbnail_path' => $path, 'og_image_path' => $path );
	}

	public static function queue_item_cover() {
		return true;
	}
}

final class Free_Library_External_Media_Cleanup {}

final class Free_Library_Media_Storage_Migration {
	public static function acquire_item_storage_lock() {
		return true;
	}

	public static function release_item_storage_lock() {}

	public static function assert_version_private_storage_safe() {
		return true;
	}

	public static function assert_private_transition_safe() {
		return true;
	}
}

final class Free_Library_Author_Service {}

final class Free_Library_LMS_Authoring_Adapter {
	public static function inspect_library_reference_deletion( $version_ids, $item_ids ) {
		return array(
			'decision'                 => 'allow',
			'reason'                   => empty( $version_ids ) && empty( $item_ids ) ? 'no_references_requested' : 'no_references',
			'library_version_ids'      => array(),
			'library_item_ids'         => array(),
			'working_media_source_ids' => array(),
			'working_media_track_ids'  => array(),
			'published_revision_ids'   => array(),
			'published_course_ids'     => array(),
			'contract_version'         => 1,
			'source'                   => 'none',
		);
	}
}

final class Free_Library_Google_Drive_API {
	public static $instances = 0;
	public static $find_calls = 0;
	public static $create_calls = 0;
	public static $authorized = true;

	public static function instance() {
		self::$instances++;
		return new self();
	}

	public function is_authorized() {
		return self::$authorized;
	}

	public function find_item_subfolder_by_id() {
		self::$find_calls++;
		return false;
	}

	public function create_folder() {
		self::$create_calls++;
		return 'created-folder';
	}
}

final class Taxonomy_Service_SQL_Test_DB {
	public $usermeta = 'wp_usermeta';
	public $prefix          = 'wp_';
	public $last_error      = '';
    public $last_result     = array();
    public $items           = array();
    private $savepoints     = array();
	public $prepare_history = array();

	/**
	 * Scalar read controls for the fixed taxonomy lookup queries.
	 *
	 * @var array<string, mixed>
	 */
	public $taxonomy_scalar_controls = array();
	/**
	 * Diagnostic observed when scalar prepare is entered.
	 *
	 * @var mixed
	 */
	public $prepare_entry_last_error = null;
	/**
	 * Whether scalar prepare had a diagnostic property.
	 *
	 * @var bool
	 */
	public $prepare_entry_has_last_error = false;
	/**
	 * Queries passed to get_var().
	 *
	 * @var array<int, string>
	 */
	public $get_var_history = array();
	/**
	 * Diagnostic observed when scalar get_var is entered.
	 *
	 * @var mixed
	 */
	public $get_var_entry_last_error = null;
	/**
	 * Whether scalar get_var had a diagnostic property.
	 *
	 * @var bool
	 */
	public $get_var_entry_has_last_error = false;
	/**
	 * Queries passed to query().
	 *
	 * @var array<int, string>
	 */
	public $query_history = array();

	public $taxonomy_queues = array();
	public $writes = array();
	public $rows = array();
	public $insert_id = 0;
	public $item_type_join_failure = false;
	public $item_type_join_strict_false = false;
	public $child_parent_id = 0;
	public $transaction_active = false;

	/**
	 * Calls made to the fake suppression control.
	 *
	 * @var array<int, array<int, bool>>
	 */
	public $suppression_history = array();

	private $errors_suppressed = false;

	/**
	 * Identify one of the six public scalar taxonomy lookup query shapes.
	 *
	 * @param mixed $query Candidate SQL query.
	 * @return bool Whether the query is one of the scalar lookups.
	 */
	private function is_taxonomy_scalar_query( $query ) {
		$query = str_replace( '`', '', (string) $query );
		$query = str_replace( 'FROM %i', 'FROM wp_free_library_terms', $query );
		return 0 === strpos( $query, 'SELECT logical_archetype FROM wp_free_library_terms WHERE term_id' )
			|| 0 === strpos( $query, 'SELECT term_id FROM wp_free_library_terms WHERE slug' )
			|| 0 === strpos( $query, 'SELECT term_id FROM wp_free_library_terms WHERE term_id' )
			|| 0 === strpos( $query, 'SELECT term_id FROM wp_free_library_terms WHERE taxonomy' );
	}

	/**
	 * Replace the global driver at one selected scalar lookup boundary.
	 *
	 * @param string $stage Query stage at which to replace the driver.
	 */
	private function replace_scalar_driver( $stage ) {
		if ( ( $this->taxonomy_scalar_controls['replace_at'] ?? '' ) !== $stage || ! isset( $this->taxonomy_scalar_controls['replacement'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulate replacement of the captured wpdb owner in the controlled fixture.
		$GLOBALS['wpdb'] = $this->taxonomy_scalar_controls['replacement'];
	}

	public function prepare( $query, ...$args ) {
		$query          = (string) $query;
		$is_scalar_read = $this->is_taxonomy_scalar_query( $query );

		$this->prepare_history[] = array( 'query' => (string) $query, 'args' => $args );
		if ( $is_scalar_read ) {
			$entry_properties                   = get_object_vars( $this );
			$this->prepare_entry_has_last_error = array_key_exists( 'last_error', $entry_properties );
			$this->prepare_entry_last_error     = $this->prepare_entry_has_last_error ? $entry_properties['last_error'] : null;
			if ( 'prepare' === ( $this->taxonomy_scalar_controls['throw_at'] ?? '' ) ) {
				if ( 'error' === ( $this->taxonomy_scalar_controls['throw_type'] ?? '' ) ) {
					throw new Error( 'Synthetic taxonomy prepare failure.' );
				}
				throw new RuntimeException( 'Synthetic taxonomy prepare failure.' );
			}
		}
		foreach ( $args as $arg ) {
			$query = preg_replace_callback( '/%[dis]/', static function ( $match ) use ( $arg ) {
				if ( '%d' === $match[0] ) return (string) (int) $arg;
				if ( '%i' === $match[0] ) return '`' . str_replace( '`', '``', (string) $arg ) . '`';
				return "'" . addslashes( (string) $arg ) . "'";
			}, $query, 1 );
		}
		if ( $is_scalar_read ) {
			if ( ! empty( $this->taxonomy_scalar_controls['prepare_error_missing'] ) ) {
				unset( $this->last_error );
			} elseif ( array_key_exists( 'prepare_error', $this->taxonomy_scalar_controls ) ) {
				$this->last_error = $this->taxonomy_scalar_controls['prepare_error'];
			}
			$this->replace_scalar_driver( 'prepare' );
			if ( array_key_exists( 'prepare_result', $this->taxonomy_scalar_controls ) ) {
				return $this->taxonomy_scalar_controls['prepare_result'];
			}
		}
		return (string) $query;
	}

	public function queue_taxonomy( $column, $value, $error = '' ) {
		$this->taxonomy_queues[ $column ][] = array( 'value' => $value, 'error' => $error );
	}

	public function get_var( $query ) {
		$query = (string) $query;

		$this->get_var_history[] = $query;
		if ( $this->is_taxonomy_scalar_query( $query ) && ! empty( $this->taxonomy_scalar_controls ) ) {
			$entry_properties                   = get_object_vars( $this );
			$this->get_var_entry_has_last_error = array_key_exists( 'last_error', $entry_properties );
			$this->get_var_entry_last_error     = $this->get_var_entry_has_last_error ? $entry_properties['last_error'] : null;
			if ( 'get_var' === ( $this->taxonomy_scalar_controls['throw_at'] ?? '' ) ) {
				if ( 'error' === ( $this->taxonomy_scalar_controls['throw_type'] ?? '' ) ) {
					throw new Error( 'Synthetic taxonomy read failure.' );
				}
				throw new RuntimeException( 'Synthetic taxonomy read failure.' );
			}
			if ( ! empty( $this->taxonomy_scalar_controls['read_error_missing'] ) ) {
				unset( $this->last_error );
			} elseif ( array_key_exists( 'read_error', $this->taxonomy_scalar_controls ) ) {
				$this->last_error = $this->taxonomy_scalar_controls['read_error'];
			} else {
				$this->last_error = '';
			}
			$read_value = $this->taxonomy_scalar_controls['read_value'] ?? null;
			if ( array_key_exists( 'read_value', $this->taxonomy_scalar_controls ) ) {
				$read_value = $this->taxonomy_scalar_controls['read_value'];
			}
			$this->replace_scalar_driver( 'get_var' );
			return $read_value;
		}
		$this->last_error = '';
		$query = str_replace( '`', '', (string) $query );
		if ( false !== strpos( $query, 'information_schema.TABLES' ) ) return 'InnoDB';
		if ( false !== strpos( $query, 'SELECT id FROM wp_free_library_items' ) && false !== strpos( $query, 'FOR UPDATE' ) ) return $this->insert_id ?: 501;
		if ( false !== strpos( $query, 'SELECT t.slug' ) ) {
			if ( $this->item_type_join_failure ) {
				if ( $this->item_type_join_strict_false ) return false;
				$this->last_error = 'secret post-save taxonomy SQL';
			}
			return null;
		}
		if ( false !== strpos( $query, 'SELECT parent_id FROM wp_free_library_items' ) ) return $this->child_parent_id;
		$column = null;
		foreach ( array( 'logical_archetype', 'term_id' ) as $candidate ) {
			if ( false !== strpos( $query, 'SELECT ' . $candidate ) ) {
				$column = $candidate;
				break;
			}
		}
		if ( null !== $column && ! empty( $this->taxonomy_queues[ $column ] ) ) {
			$next             = array_shift( $this->taxonomy_queues[ $column ] );
			$this->last_error = (string) ( $next['error'] ?? '' );
			return $next['value'];
		}
		if ( false !== strpos( $query, 'SELECT id FROM wp_free_library_items WHERE slug' ) ) return null;
		if ( false !== strpos( $query, 'SELECT source_value FROM wp_free_library_item_versions' ) ) return null;
		return null;
	}

	public function get_row( $query, $output = null ) {
		$this->last_error = '';
		$query = str_replace( '`', '', (string) $query );
		if ( 'SHOW ERRORS LIMIT 1' === $query ) return array( 'Code' => 1305 );
		if ( false !== strpos( $query, 'SELECT title, item_author' ) ) {
			return (object) array( 'title' => 'Item', 'item_author' => '' );
		}
		if ( false !== strpos( $query, 'SELECT language_code, status, visibility, access_level, id' ) ) {
			preg_match( '/WHERE id = (\d+)/', $query, $match );
			return (object) array(
				'id'            => (int) $match[1],
				'language_code' => 'en',
				'status'        => 'publish',
				'visibility'    => 'public',
				'access_level'  => 'default',
			);
		}
		if ( false !== strpos( $query, 'SELECT id, parent_id' ) ) {
			preg_match( '/WHERE id = (\d+)/', $query, $match );
			$row = array_merge(
				array(
					'id'         => (int) $match[1],
					'parent_id'  => $this->child_parent_id,
					'menu_order' => 0,
					'extra_data' => null,
				),
				$this->items[ (int) $match[1] ] ?? array()
			);
			return (object) $row;
		}
		if ( false !== strpos( $query, 'SELECT id, lms_mode, extra_data' ) ) {
			preg_match( '/WHERE id = (\d+)/', $query, $match );
			return (object) array( 'id' => (int) $match[1], 'lms_mode' => 0, 'extra_data' => null );
		}
		if ( false !== strpos( $query, 'SELECT * FROM wp_free_library_items' ) ) {
			preg_match( '/WHERE id = (\d+)/', $query, $match );
			$row = array(
				'id'                  => (int) ( $match[1] ?? 501 ),
				'title'               => 'Item',
				'item_author'         => '',
				'parent_id'           => 0,
				'content_revision'    => 1,
				'visibility'          => 'public',
				'access_level'        => 'default',
				'status'              => 'publish',
				'post_to_activity'    => 0,
				'is_recommendation'   => 0,
				'is_unlisted'         => 0,
				'lms_mode'            => 0,
				'sharing_token'       => '',
				'thumbnail_id'        => 0,
				'thumbnail_gdrive_id' => '',
				'thumbnail_path'      => '',
				'og_thumbnail_id'     => 0,
				'youtube_id'          => null,
				'language_code'       => 'en',
				'description'         => '',
				'date_display'        => '',
				'extra_data'          => null,
			);
			if ( ARRAY_A === $output ) {
				$row['parent_id'] = $this->child_parent_id;
				return array_merge( $row, $this->items[ $row['id'] ] ?? array() );
			}
			return (object) $row;
		}
		return null;
	}

	public function get_col( $query ) {
		unset( $query );
		$this->last_error = '';
		return array();
	}

	public function get_results( $query, $output = null ) {
		unset( $query, $output );
		$this->last_error = '';
		return array();
	}

	public function insert( $table, $data ) {
		$this->writes[] = array( 'operation' => 'insert', 'table' => $table, 'data' => $data );
		$this->insert_id = 501;
        if ( 'wp_free_library_items' === $table ) $this->items[501] = array_merge( array( 'id' => 501, 'youtube_id' => null ), $data );
		return 1;
	}

	public function update( $table, $data, $where, $formats = array(), $where_formats = array() ) {
		unset( $formats, $where_formats );
		$this->writes[] = array( 'operation' => 'update', 'table' => $table, 'data' => $data, 'where' => $where );
        if ( 'wp_free_library_items' === $table ) $this->items[ (int) $where['id'] ] = array_merge( $this->items[ (int) $where['id'] ] ?? array( 'id' => (int) $where['id'], 'youtube_id' => null ), $data );
		return 1;
	}

	public function delete( $table, $where ) {
		$this->writes[] = array( 'operation' => 'delete', 'table' => $table, 'where' => $where );
		return 1;
	}

	public function suppress_errors( $suppress ) {
		$previous = $this->errors_suppressed;
		$this->errors_suppressed = (bool) $suppress;

		$this->suppression_history[] = array( (bool) $suppress, $previous );
		return $previous;
	}

	/** Return the current fake error-suppression state.
	 *
	 * @return bool Whether errors are suppressed.
	 */
	public function errors_are_suppressed() {
		return $this->errors_suppressed;
	}

    public function query( $query ) {
		$this->query_history[] = (string) $query;

        $this->last_error = '';
        $query = str_replace( '`', '', $query );
        if ( str_starts_with( $query, 'SELECT id, item_id, source_type, source_value, version_role' ) ) { $this->last_result = array(); return 0; }
        if ( str_starts_with( $query, 'SELECT id, youtube_id FROM ' ) ) {
            preg_match( '/WHERE id = (\d+)/', $query, $match );
            $row = $this->items[ (int) $match[1] ] ?? null;
            $this->last_result = $row ? array( (object) array( 'id' => $row['id'], 'youtube_id' => $row['youtube_id'] ) ) : array();
            return count( $this->last_result );
        }
		if ( str_starts_with( $query, 'UPDATE wp_free_library_items SET parent_id = 0, menu_order = 0' ) ) {
			preg_match( '/WHERE id = (\d+) AND parent_id = (\d+)/', $query, $match );
			return $this->update(
				'wp_free_library_items',
				array(
					'parent_id'  => 0,
					'menu_order' => 0,
				),
				array(
					'id'        => (int) $match[1],
					'parent_id' => (int) $match[2],
				)
			);
		}
        if ( 'START TRANSACTION' === $query ) $this->transaction_active = true;
        if ( str_starts_with( $query, 'COMMIT' ) || str_starts_with( $query, 'ROLLBACK AND' ) ) { $this->transaction_active = false; $this->savepoints = array(); }
        if ( str_starts_with( $query, 'SAVEPOINT ' ) ) {
            if ( $this->transaction_active ) $this->savepoints[ substr( $query, 10 ) ] = true;
            return 1;
        }
        if ( str_starts_with( $query, 'RELEASE SAVEPOINT ' ) ) {
            $name = substr( $query, 18 );
            if ( ! isset( $this->savepoints[ $name ] ) ) { $this->last_error = 'fixture savepoint absent in autocommit'; return false; }
            unset( $this->savepoints[ $name ] );
        }
        return 1;
    }
}

final class Taxonomy_Service_Structure_Write_Fake {
	public $create_calls = 0;
	public $payloads = array();
	public $contexts = array();
	public $structure_service = null;
	public $recursive_structure = false;

	public function create_item( $payload, $internal_context = null ) {
		$this->create_calls++;
		$this->payloads[] = $payload;
		$this->contexts[] = $internal_context;
		if ( $this->recursive_structure && $this->structure_service && is_array( $internal_context ) && isset( $internal_context['taxonomy_resolution'] ) ) {
			$children = array();
			foreach ( array( 'structure', 'auxiliary', 'related_materials', 'children' ) as $group ) {
				if ( ! isset( $payload[ $group ] ) || ! is_array( $payload[ $group ] ) ) continue;
				foreach ( $payload[ $group ] as $child ) {
					if ( is_array( $child ) ) $children[] = $child;
				}
			}
			if ( $children ) {
				$resolution = $internal_context['taxonomy_resolution'];
				$result = $this->structure_service->update_structure( 501, array( 'children' => $children ), array(
					'write_service' => $this,
					'taxonomy_resolution' => array(
						'version' => 1,
						'path' => $resolution['path'],
						'children' => $resolution['children'],
					),
				) );
				if ( is_wp_error( $result ) ) return $result;
			}
		}
		return 501;
	}

	public function update_item( $item_id = 0, $payload = array(), $internal_context = null ) {
		$this->create_calls++;
		$this->payloads[] = $payload;
		$this->contexts[] = $internal_context;
		return (int) $item_id;
	}

	public function delete_item() {
		$this->create_calls++;
		return true;
	}
}

function taxonomy_service_assert( $condition, $message ) {
	$GLOBALS['taxonomy_service_assertions']++;
	if ( $condition ) return;
	fwrite( STDERR, "Taxonomy service boundary regression failed: {$message}\n" );
	exit( 1 );
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-taxonomy-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-media-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-structure-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-write-service.php';

$GLOBALS['wpdb'] = new Taxonomy_Service_SQL_Test_DB();
$taxonomy_service = new Free_Library_Taxonomy_Service();
taxonomy_service_assert( ! method_exists( $taxonomy_service, 'get_term_config_result' ) && ! method_exists( $taxonomy_service, 'get_term_slug_result' ), 'unused scalar configuration and slug readers remain retired' );
taxonomy_service_assert( method_exists( $taxonomy_service, 'get_term_id_result' ) && method_exists( $taxonomy_service, 'get_term_id_by_slug_excluding_result' ) && method_exists( $taxonomy_service, 'get_term_id_by_name_result' ), 'the three selected scalar lookup facades are public' );

$GLOBALS['wpdb']->queue_taxonomy( 'logical_archetype', 'unit' );
foreach ( array( '17', 17, '18', '19', 20 ) as $term_id_value ) {
	$GLOBALS['wpdb']->queue_taxonomy( 'term_id', $term_id_value );
}
$scalar_success_results = array(
	$taxonomy_service->get_term_archetype_result( 17 ),
	$taxonomy_service->get_term_id_by_slug_result( 'course', 'type' ),
	$taxonomy_service->get_term_id_result( 17, 'type' ),
	$taxonomy_service->get_term_id_by_slug_excluding_result( 'course', 'type', 99 ),
	$taxonomy_service->get_term_id_by_name_result( 'Parent Name', 'content_category', 0 ),
	$taxonomy_service->get_term_id_by_name_result( 'Fallback Name', 'content_category' ),
);
foreach ( $scalar_success_results as $result ) {
	taxonomy_service_assert( array( 'value', 'found', 'query_failed' ) === array_keys( $result ) && $result['found'] && ! $result['query_failed'], 'each scalar facade preserves the shared raw-value/status envelope' );
}
taxonomy_service_assert( 'unit' === $scalar_success_results[0]['value'] && '17' === $scalar_success_results[1]['value'] && 17 === $scalar_success_results[2]['value'] && '18' === $scalar_success_results[3]['value'] && '19' === $scalar_success_results[4]['value'] && 20 === $scalar_success_results[5]['value'], 'all six scalar query shapes retain their admitted raw values' );
$expected_queries = array(
	'SELECT logical_archetype FROM %i WHERE term_id = %d',
	'SELECT term_id FROM %i WHERE slug = %s AND taxonomy = %s',
	'SELECT term_id FROM %i WHERE term_id = %d AND taxonomy = %s',
	'SELECT term_id FROM %i WHERE taxonomy = %s AND slug = %s AND term_id != %d',
	'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s AND parent = %d',
	'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s LIMIT 1',
);
$expected_args = array(
	array( 'wp_free_library_terms', 17 ),
	array( 'wp_free_library_terms', 'course', 'type' ),
	array( 'wp_free_library_terms', 17, 'type' ),
	array( 'wp_free_library_terms', 'type', 'course', 99 ),
	array( 'wp_free_library_terms', 'content_category', 'Parent Name', 0 ),
	array( 'wp_free_library_terms', 'content_category', 'Fallback Name' ),
);
foreach ( $expected_queries as $index => $query ) {
	taxonomy_service_assert( $query === $GLOBALS['wpdb']->prepare_history[ $index ]['query'], "taxonomy query {$index} uses the canonical table and fixed predicate" );
	taxonomy_service_assert( $expected_args[ $index ] === $GLOBALS['wpdb']->prepare_history[ $index ]['args'], "taxonomy query {$index} preserves prepared argument order" );
}

foreach ( array( 'logical_archetype', 'term_id' ) as $column ) {
	$GLOBALS['wpdb']->queue_taxonomy( $column, null );
}
$absence = array(
	$taxonomy_service->get_term_archetype_result( 404 ),
	$taxonomy_service->get_term_id_by_slug_result( 'missing', 'type' ),
);
foreach ( $absence as $index => $result ) {
	taxonomy_service_assert( ! $result['found'] && ! $result['query_failed'], "clean absence {$index} is not a query failure" );
}

$GLOBALS['wpdb']->queue_taxonomy( 'logical_archetype', null, 'secret taxonomy SQL' );
$failed_archetype = $taxonomy_service->get_term_archetype_result( 17 );
taxonomy_service_assert( $failed_archetype['query_failed'] && ! $failed_archetype['found'], 'nonempty last_error marks an archetype read failed' );
$GLOBALS['wpdb']->queue_taxonomy( 'term_id', false );
$failed_id = $taxonomy_service->get_term_id_by_slug_result( 'course', 'type' );
taxonomy_service_assert( $failed_id['query_failed'] && false === $failed_id['value'], 'strict false marks a slug-to-ID read failed' );

$scalar_read_entries     = array(
	'archetype'         => array(
		'arguments'      => array( 17 ),
		'prepared_args'  => array( 'wp_free_library_terms', 17 ),
		'queue_column'   => 'logical_archetype',
		'template'       => 'SELECT logical_archetype FROM %i WHERE term_id = %d',
		'prepared_query' => 'SELECT logical_archetype FROM `wp_free_library_terms` WHERE term_id = 17',
	),
	'id_by_slug'        => array(
		'arguments'      => array( 'course', 'type' ),
		'prepared_args'  => array( 'wp_free_library_terms', 'course', 'type' ),
		'queue_column'   => 'term_id',
		'template'       => 'SELECT term_id FROM %i WHERE slug = %s AND taxonomy = %s',
		'prepared_query' => "SELECT term_id FROM `wp_free_library_terms` WHERE slug = 'course' AND taxonomy = 'type'",
	),
	'identity'          => array(
		'arguments'      => array( 17, 'type' ),
		'prepared_args'  => array( 'wp_free_library_terms', 17, 'type' ),
		'queue_column'   => 'term_id',
		'template'       => 'SELECT term_id FROM %i WHERE term_id = %d AND taxonomy = %s',
		'prepared_query' => "SELECT term_id FROM `wp_free_library_terms` WHERE term_id = 17 AND taxonomy = 'type'",
	),
	'slug_exclusion'    => array(
		'arguments'      => array( 'course', 'type', 99 ),
		'prepared_args'  => array( 'wp_free_library_terms', 'type', 'course', 99 ),
		'queue_column'   => 'term_id',
		'template'       => 'SELECT term_id FROM %i WHERE taxonomy = %s AND slug = %s AND term_id != %d',
		'prepared_query' => "SELECT term_id FROM `wp_free_library_terms` WHERE taxonomy = 'type' AND slug = 'course' AND term_id != 99",
	),
	'exact_parent_name' => array(
		'arguments'      => array( 'Parent Name', 'content_category', 0 ),
		'prepared_args'  => array( 'wp_free_library_terms', 'content_category', 'Parent Name', 0 ),
		'queue_column'   => 'term_id',
		'template'       => 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s AND parent = %d',
		'prepared_query' => "SELECT term_id FROM `wp_free_library_terms` WHERE taxonomy = 'content_category' AND name = 'Parent Name' AND parent = 0",
	),
	'fallback_name'     => array(
		'arguments'      => array( 'Fallback Name', 'content_category', null ),
		'prepared_args'  => array( 'wp_free_library_terms', 'content_category', 'Fallback Name' ),
		'queue_column'   => 'term_id',
		'template'       => 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s LIMIT 1',
		'prepared_query' => "SELECT term_id FROM `wp_free_library_terms` WHERE taxonomy = 'content_category' AND name = 'Fallback Name' LIMIT 1",
	),
);
$scalar_read_cases       = array(
	array( 'read/string/archetype', 'archetype', 'read_value', 'unit' ),
	array( 'read/integer/id-by-slug', 'id_by_slug', 'read_value', 17 ),
	array( 'read/integer-zero/identity', 'identity', 'read_value', 0 ),
	array( 'read/string-zero/slug-exclusion', 'slug_exclusion', 'read_value', '0' ),
	array( 'read/empty-string/exact-parent-name', 'exact_parent_name', 'read_value', '' ),
	array( 'read/null/fallback-name', 'fallback_name', 'read_value', null ),
	array( 'read/false/archetype', 'archetype', 'read_value', false ),
	array( 'read/true/id-by-slug', 'id_by_slug', 'read_value', true ),
	array( 'read/float/identity', 'identity', 'read_value', 1.5 ),
	array( 'read/array/slug-exclusion', 'slug_exclusion', 'read_value', array( 'raw' ) ),
	array( 'read/object/exact-parent-name', 'exact_parent_name', 'read_value', (object) array( 'raw' => 'value' ) ),
	array( 'prepare/false/id-by-slug', 'id_by_slug', 'prepare_result', false ),
	array( 'prepare/true/archetype', 'archetype', 'prepare_result', true ),
	array( 'prepare/integer/identity', 'identity', 'prepare_result', 17 ),
	array( 'prepare/array/slug-exclusion', 'slug_exclusion', 'prepare_result', array( 'bad' ) ),
	array( 'prepare/object/exact-parent-name', 'exact_parent_name', 'prepare_result', (object) array() ),
	array( 'prepare/empty-string/fallback-name', 'fallback_name', 'prepare_result', '' ),
	array( 'prepare/whitespace/archetype', 'archetype', 'prepare_result', '   ' ),
	array( 'prepare/string-zero/identity', 'identity', 'prepare_result', '0' ),
	array( 'prepare/missing-diagnostic/id-by-slug', 'id_by_slug', 'prepare_missing', null ),
	array( 'prepare/malformed-diagnostic/archetype', 'archetype', 'prepare_error', array( 'private' ) ),
	array( 'prepare/nonempty-diagnostic/slug-exclusion', 'slug_exclusion', 'prepare_error', 'private taxonomy diagnostic' ),
	array( 'prepare/string-zero-diagnostic/identity', 'identity', 'prepare_error', '0' ),
	array( 'prepare/throw-runtime/exact-parent-name', 'exact_parent_name', 'prepare_throw', 'runtime' ),
	array( 'prepare/throw-error/fallback-name', 'fallback_name', 'prepare_throw', 'error' ),
	array( 'prepare/owner-replacement/id-by-slug', 'id_by_slug', 'prepare_replace', null ),
	array( 'read/missing-diagnostic/archetype', 'archetype', 'read_missing', 'raw survives missing diagnostic' ),
	array(
		'read/malformed-diagnostic/slug-exclusion',
		'slug_exclusion',
		'read_error',
		array(
			'value' => 'raw survives malformed diagnostic',
			'error' => array( 'private' ),
		),
	),
	array(
		'read/nonempty-diagnostic/exact-parent-name',
		'exact_parent_name',
		'read_error',
		array(
			'value' => 'raw survives diagnostic',
			'error' => 'private taxonomy diagnostic',
		),
	),
	array(
		'read/string-zero-diagnostic/identity',
		'identity',
		'read_error',
		array(
			'value' => 'raw survives zero diagnostic',
			'error' => '0',
		),
	),
	array( 'read/throw-runtime/archetype', 'archetype', 'read_throw', 'runtime' ),
	array( 'read/throw-error/fallback-name', 'fallback_name', 'read_throw', 'error' ),
	array( 'read/owner-replacement/archetype', 'archetype', 'read_replace', 'raw survives owner replacement' ),
);
$scalar_read_original_db = $GLOBALS['wpdb'];
foreach ( $scalar_read_cases as $case_index => $case ) {
	list( $label, $entry_name, $case_mode, $input ) = $case;

	$entry = $scalar_read_entries[ $entry_name ];
	$db    = new Taxonomy_Service_SQL_Test_DB();
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind an isolated database for one scalar-read boundary case.
	$GLOBALS['wpdb'] = $db;

	$db->last_error         = 'stale entry diagnostic';
	$db->transaction_active = 0 === $case_index % 2;
	if ( 0 === $case_index % 3 ) {
		$db->suppress_errors( true );
	}
	$suppression_history_before = $db->suppression_history;
	$suppression_state_before   = $db->errors_are_suppressed();
	$transaction_state_before   = $db->transaction_active;

	$controls           = array();
	$replacement        = null;
	$replacement_before = null;
	if ( 'prepare_result' === $case_mode ) {
		$controls['prepare_result'] = $input;
	} elseif ( 'prepare_error' === $case_mode ) {
		$controls['prepare_error'] = $input;
	} elseif ( 'prepare_missing' === $case_mode ) {
		$controls['prepare_error_missing'] = true;
	} elseif ( 'prepare_throw' === $case_mode || 'read_throw' === $case_mode ) {
		$controls['throw_at']   = 'prepare_throw' === $case_mode ? 'prepare' : 'get_var';
		$controls['throw_type'] = $input;
	} elseif ( 'prepare_replace' === $case_mode || 'read_replace' === $case_mode ) {
		$replacement = new Taxonomy_Service_SQL_Test_DB();

		$replacement->last_error         = 'replacement diagnostic sentinel';
		$replacement->transaction_active = true;
		$replacement->suppress_errors( true );
		$replacement->queue_taxonomy( $entry['queue_column'], 'replacement result sentinel', 'replacement queue error sentinel' );
		$controls['replace_at']  = 'prepare_replace' === $case_mode ? 'prepare' : 'get_var';
		$controls['replacement'] = $replacement;
		$replacement_before      = array(
			'prepare_history'     => $replacement->prepare_history,
			'get_var_history'     => $replacement->get_var_history,
			'taxonomy_queues'     => $replacement->taxonomy_queues,
			'last_error'          => $replacement->last_error,
			'transaction_active'  => $replacement->transaction_active,
			'suppression_state'   => $replacement->errors_are_suppressed(),
			'suppression_history' => $replacement->suppression_history,
			'query_history'       => $replacement->query_history,
			'writes'              => $replacement->writes,
		);
		if ( 'read_replace' === $case_mode ) {
			$controls['read_value'] = $input;
		}
	} elseif ( 'read_error' === $case_mode ) {
		$controls['read_value'] = $input['value'];
		$controls['read_error'] = $input['error'];
	} elseif ( 'read_missing' === $case_mode ) {
		$controls['read_value']         = $input;
		$controls['read_error_missing'] = true;
	} elseif ( 'read_value' === $case_mode ) {
		$controls['read_value'] = $input;
	}
	$db->taxonomy_scalar_controls = $controls;

	$result = match ( $entry_name ) {
		'archetype'         => $taxonomy_service->get_term_archetype_result( ...$entry['arguments'] ),
		'id_by_slug'        => $taxonomy_service->get_term_id_by_slug_result( ...$entry['arguments'] ),
		'identity'          => $taxonomy_service->get_term_id_result( ...$entry['arguments'] ),
		'slug_exclusion'    => $taxonomy_service->get_term_id_by_slug_excluding_result( ...$entry['arguments'] ),
		'exact_parent_name' => $taxonomy_service->get_term_id_by_name_result( ...$entry['arguments'] ),
		'fallback_name'     => $taxonomy_service->get_term_id_by_name_result( ...$entry['arguments'] ),
	};
	$read_expected = in_array( $case_mode, array( 'read_value', 'read_error', 'read_missing', 'read_throw', 'read_replace' ), true );
	if ( 'read_value' === $case_mode || 'read_replace' === $case_mode ) {
		$expected_value = $input;
	} elseif ( 'read_error' === $case_mode ) {
		$expected_value = $input['value'];
	} elseif ( 'read_missing' === $case_mode ) {
		$expected_value = $input;
	} else {
		$expected_value = null;
	}

	$expected_found        = null !== $expected_value && false !== $expected_value;
	$raw_value_supported   = is_string( $expected_value ) || is_int( $expected_value ) || null === $expected_value;
	$expected_query_failed = ! $read_expected || 'read_throw' === $case_mode || 'read_error' === $case_mode || 'read_missing' === $case_mode || 'read_replace' === $case_mode || ! $raw_value_supported;

	$expect_replacement  = 'prepare_replace' === $case_mode || 'read_replace' === $case_mode;
	$expect_get_var      = $read_expected;
	$query_count         = count( $db->get_var_history );
	$prepared_details_ok = 1 === count( $db->prepare_history )
		&& array(
			'query' => $entry['template'],
			'args'  => $entry['prepared_args'],
		) === $db->prepare_history[0];

	$read_query_ok         = $expect_get_var
		? 1 === $query_count && array( $entry['prepared_query'] ) === $db->get_var_history
		: 0 === $query_count && array() === $db->get_var_history;
	$prepare_entry_clear   = $db->prepare_entry_has_last_error && '' === $db->prepare_entry_last_error;
	$read_entry_clear      = ! $expect_get_var || ( $db->get_var_entry_has_last_error && '' === $db->get_var_entry_last_error );
	$result_ok             = is_array( $result )
		&& array( 'value', 'found', 'query_failed' ) === array_keys( $result )
		&& $expected_value === $result['value']
		&& $expected_found === $result['found']
		&& $expected_query_failed === $result['query_failed'];
	$replacement_unchanged = null === $replacement;
	if ( null !== $replacement ) {
		$replacement_after     = array(
			'prepare_history'     => $replacement->prepare_history,
			'get_var_history'     => $replacement->get_var_history,
			'taxonomy_queues'     => $replacement->taxonomy_queues,
			'last_error'          => $replacement->last_error,
			'transaction_active'  => $replacement->transaction_active,
			'suppression_state'   => $replacement->errors_are_suppressed(),
			'suppression_history' => $replacement->suppression_history,
			'query_history'       => $replacement->query_history,
			'writes'              => $replacement->writes,
		);
		$replacement_unchanged = $replacement_before === $replacement_after;
	}
	$expected_global = $expect_replacement ? $replacement : $db;

	taxonomy_service_assert( $result_ok, 'Scalar read ' . $label . ' preserves exact raw value, found and query_failed semantics.' );
	taxonomy_service_assert( $prepared_details_ok && $read_query_ok, 'Scalar read ' . $label . ' prepares exact SQL and arguments once, then reads exactly once only when allowed.' );
	taxonomy_service_assert( $prepare_entry_clear && $read_entry_clear, 'Scalar read ' . $label . ' clears captured diagnostics before preparation and read.' );
	taxonomy_service_assert(
		$expected_global === $GLOBALS['wpdb']
			&& $transaction_state_before === $db->transaction_active
			&& $suppression_state_before === $db->errors_are_suppressed()
			&& $suppression_history_before === $db->suppression_history
			&& array() === $db->query_history
			&& array() === $db->writes
			&& $replacement_unchanged,
		'Scalar read ' . $label . ' preserves transaction, suppression, write and replacement-driver state.'
	);
}
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original taxonomy fixture driver after isolated scalar-read cases.
$GLOBALS['wpdb'] = $scalar_read_original_db;

$writer = new Free_Library_Item_Write_Service();
foreach ( array(
	array(
		'title'     => 'Refused PDF-context create',
		'type_slug' => 'book',
	),
	array(
		'thumbnail_path'    => 'free-library/temp/cover.jpg',
		'extra_data'        => array(),
		'expected_revision' => 1,
	),
) as $cover_create_payload ) {
	$GLOBALS['wpdb']->writes                 = array();
	$GLOBALS['wpdb']->prepare_history        = array();
	$GLOBALS['taxonomy_service_cache_bumps'] = 0;

	$cover_create = $writer->create_item(
		$cover_create_payload,
		array(
			'operation'          => 'item_pdf_cover',
			'source_fingerprint' => str_repeat( 'a', 64 ),
			'version_id'         => 1,
		)
	);
	taxonomy_service_assert( is_wp_error( $cover_create ) && 'item_pdf_cover_payload_invalid' === $cover_create->get_error_code(), 'PDF-cover context cannot create an item' );
	taxonomy_service_assert( 500 === ( $cover_create->get_error_data()['status'] ?? 0 ), 'unsupported PDF-context create retains its finite internal failure' );
	taxonomy_service_assert( array() === $GLOBALS['wpdb']->writes && array() === $GLOBALS['wpdb']->prepare_history, 'PDF-context create is refused before taxonomy reads or persistence' );
	taxonomy_service_assert( 0 === $GLOBALS['taxonomy_service_cache_bumps'], 'PDF-context create has no save-completion effects' );
}
$GLOBALS['wpdb']->queue_taxonomy( 'term_id', '7' );
$GLOBALS['wpdb']->queue_taxonomy( 'logical_archetype', 'singular' );
$valid_item = $writer->validate_item_payload( array( 'title' => 'Healthy item', 'type_slug' => 'book' ) );
taxonomy_service_assert( true === $valid_item, 'item validation preserves healthy archetype behavior' );
$GLOBALS['wpdb']->queue_taxonomy( 'term_id', null );
$valid_missing_type = $writer->validate_item_payload( array( 'title' => 'Untyped item', 'type_slug' => 'missing' ) );
taxonomy_service_assert( true === $valid_missing_type, 'item validation preserves clean type absence behavior' );
$GLOBALS['wpdb']->queue_taxonomy( 'term_id', null, 'secret taxonomy SQL' );
$validation_failure = $writer->validate_item_payload( array( 'title' => 'Broken item', 'type_slug' => 'broken' ) );
taxonomy_service_assert( is_wp_error( $validation_failure ) && 'db_error' === $validation_failure->get_error_code(), 'item validation returns the generic taxonomy database error' );
taxonomy_service_assert( 500 === ( $validation_failure->get_error_data()['status'] ?? 0 ), 'item validation taxonomy failure is HTTP 500' );
taxonomy_service_assert( false === strpos( $validation_failure->get_error_message(), 'secret' ), 'item validation does not leak SQL details' );

$GLOBALS['wpdb']->writes = array();
$GLOBALS['wpdb']->prepare_history = array();
$GLOBALS['taxonomy_service_cache_bumps'] = 0;
$GLOBALS['wpdb']->queue_taxonomy( 'term_id', null, 'secret taxonomy SQL' );
$create_failure = $writer->create_item( array( 'title' => 'Should not write', 'type_slug' => 'broken' ) );
taxonomy_service_assert( is_wp_error( $create_failure ) && 'db_error' === $create_failure->get_error_code(), 'item persistence returns the generic taxonomy error' );
taxonomy_service_assert( array() === $GLOBALS['wpdb']->writes, 'item taxonomy failure occurs before item or relationship writes' );
taxonomy_service_assert( 0 === $GLOBALS['taxonomy_service_cache_bumps'], 'item taxonomy failure occurs before cache bumps' );

$GLOBALS['wpdb']->writes = array();
$GLOBALS['taxonomy_service_cache_bumps'] = 0;
$GLOBALS['wpdb']->queue_taxonomy( 'term_id', '7' );
$GLOBALS['wpdb']->prepare_history = array();
$created_item = $writer->create_item( array( 'title' => 'Healthy item', 'type_slug' => 'book' ) );
$relationship_write = null;
foreach ( $GLOBALS['wpdb']->writes as $write ) {
	if ( 'insert' === $write['operation'] && 'wp_free_library_term_relationships' === $write['table'] ) {
		$relationship_write = $write;
	}
}
taxonomy_service_assert( 501 === $created_item, 'healthy item persistence retains the created item ID' );
taxonomy_service_assert( 1 === count( array_filter( $GLOBALS['wpdb']->prepare_history, static function ( $entry ) {
		return 'SELECT term_id FROM %i WHERE slug = %s AND taxonomy = %s' === $entry['query'];
	} ) ), 'healthy item persistence reuses the preflight slug resolution' );
taxonomy_service_assert( is_array( $relationship_write ) && 7 === (int) $relationship_write['data']['term_id'], 'healthy item persistence attaches the preflight-resolved type relationship' );

$GLOBALS['wpdb']->writes = array();
$GLOBALS['wpdb']->prepare_history = array();
$GLOBALS['wpdb']->item_type_join_failure = true;
$GLOBALS['taxonomy_service_cache_bumps'] = 0;
$GLOBALS['taxonomy_service_local_calls'] = array();
Free_Library_Google_Drive_API::$instances = 0;
Free_Library_Google_Drive_API::$find_calls = 0;
Free_Library_Google_Drive_API::$create_calls = 0;
$GLOBALS['wpdb']->queue_taxonomy( 'term_id', '7' );
$post_save_join_failure = $writer->create_item( array( 'title' => 'Post-save failure', 'type_slug' => 'book' ) );
$GLOBALS['wpdb']->item_type_join_failure = false;
taxonomy_service_assert( is_wp_error( $post_save_join_failure ) && 'free_library_taxonomy_resolution_failed' === $post_save_join_failure->get_error_code(), 'post-save type join failure returns the internal taxonomy error' );
taxonomy_service_assert(
	501 === ( $post_save_join_failure->get_error_data()['recovery_item_id'] ?? null )
	&& 'partial_or_unverified' === ( $post_save_join_failure->get_error_data()['save_state'] ?? null )
	&& 'save' === ( $post_save_join_failure->get_error_data()['failed_step'] ?? null ),
	'The post-save taxonomy error retains the form root for review without claiming full completion.'
);
taxonomy_service_assert( false === strpos( $post_save_join_failure->get_error_message(), 'secret' ), 'post-save type join failure does not leak SQL details' );
taxonomy_service_assert( array() === $GLOBALS['taxonomy_service_local_calls'], 'post-save type join failure occurs before local folder side effects' );
taxonomy_service_assert( 0 === Free_Library_Google_Drive_API::$find_calls && 0 === Free_Library_Google_Drive_API::$create_calls, 'post-save type join failure occurs before Drive discovery or creation' );
taxonomy_service_assert( 1 === $GLOBALS['taxonomy_service_cache_bumps'], 'post-save type join failure invalidates earlier metadata once without claiming save completion' );
$GLOBALS['wpdb']->prepare_history = array();
$GLOBALS['wpdb']->item_type_join_failure = true;
$GLOBALS['wpdb']->item_type_join_strict_false = true;
$GLOBALS['taxonomy_service_local_calls'] = array();
$GLOBALS['taxonomy_service_cache_bumps'] = 0;
Free_Library_Google_Drive_API::$find_calls = 0;
Free_Library_Google_Drive_API::$create_calls = 0;
$GLOBALS['wpdb']->queue_taxonomy( 'term_id', '7' );
$post_save_strict_false = $writer->create_item( array( 'title' => 'Strict false failure', 'type_slug' => 'book' ) );
$GLOBALS['wpdb']->item_type_join_failure = false;
$GLOBALS['wpdb']->item_type_join_strict_false = false;
taxonomy_service_assert( is_wp_error( $post_save_strict_false ) && 'free_library_taxonomy_resolution_failed' === $post_save_strict_false->get_error_code(), 'strict false post-save type join failure returns the internal taxonomy error' );
taxonomy_service_assert( 1 === $GLOBALS['taxonomy_service_cache_bumps'] && 501 === ( $post_save_strict_false->get_error_data()['recovery_item_id'] ?? null ), 'strict false taxonomy failure retains root recovery and attempts cache invalidation once' );
taxonomy_service_assert( array() === $GLOBALS['taxonomy_service_local_calls'] && 0 === Free_Library_Google_Drive_API::$find_calls && 0 === Free_Library_Google_Drive_API::$create_calls, 'strict false post-save type join failure stops local and Drive side effects' );

$preprocess_cycle_child = array( 'title' => 'Preprocess cycle child' );
$preprocess_cycle_child['structure'] = array();
$preprocess_cycle_child['structure'][] =& $preprocess_cycle_child;
$GLOBALS['wpdb']->writes = array();
$GLOBALS['taxonomy_service_cache_bumps'] = 0;
$GLOBALS['taxonomy_service_local_calls'] = array();
Free_Library_Google_Drive_API::$find_calls = 0;
Free_Library_Google_Drive_API::$create_calls = 0;
$create_preprocess_cycle = $writer->create_item( array( 'title' => 'Preprocess cycle', 'structure' => array( $preprocess_cycle_child ) ) );
taxonomy_service_assert( is_wp_error( $create_preprocess_cycle ) && 'rest_structure_depth_exceeded' === $create_preprocess_cycle->get_error_code(), 'create rejects a cyclic structure before recursive media preprocessing' );
taxonomy_service_assert( 409 === ( $create_preprocess_cycle->get_error_data()['status'] ?? 0 ) && array() === $GLOBALS['wpdb']->writes, 'create cycle guard is a controlled 409 before persistence' );
taxonomy_service_assert( 0 === $GLOBALS['taxonomy_service_cache_bumps'] && 0 === Free_Library_Google_Drive_API::$find_calls && 0 === Free_Library_Google_Drive_API::$create_calls, 'create cycle guard reaches no cache or provider side effect' );

$deep_preprocess_payload = array( 'title' => 'Deep leaf' );
for ( $depth = 0; $depth < 260; $depth++ ) {
	$deep_preprocess_payload = array( 'title' => 'Deep node', 'structure' => array( $deep_preprocess_payload ) );
}
$GLOBALS['wpdb']->writes = array();
$GLOBALS['taxonomy_service_cache_bumps'] = 0;
$deep_create = $writer->create_item( array( 'title' => 'Deep structure', 'structure' => array( $deep_preprocess_payload ) ) );
taxonomy_service_assert( is_wp_error( $deep_create ) && 'rest_structure_depth_exceeded' === $deep_create->get_error_code(), 'create rejects a deeply nested structure before preprocessing' );
taxonomy_service_assert( array() === $GLOBALS['wpdb']->writes && 0 === $GLOBALS['taxonomy_service_cache_bumps'], 'deep create guard reaches no persistence or cache side effect' );

$GLOBALS['wpdb']->writes = array();
$GLOBALS['taxonomy_service_cache_bumps'] = 0;
$update_preprocess_cycle = $writer->update_item( 501, array( 'title' => 'Update preprocess cycle', 'structure' => array( $preprocess_cycle_child ) ) );
taxonomy_service_assert( is_wp_error( $update_preprocess_cycle ) && 'rest_structure_depth_exceeded' === $update_preprocess_cycle->get_error_code(), 'update rejects a cyclic structure before recursive media preprocessing' );
taxonomy_service_assert( 409 === ( $update_preprocess_cycle->get_error_data()['status'] ?? 0 ) && array() === $GLOBALS['wpdb']->writes, 'update cycle guard is a controlled 409 before persistence' );
taxonomy_service_assert( 0 === $GLOBALS['taxonomy_service_cache_bumps'], 'update cycle guard reaches no cache side effect' );

$GLOBALS['wpdb']->writes = array();
$GLOBALS['taxonomy_service_cache_bumps'] = 0;
$root_terminal_spoof = $writer->update_item( 501, array( 'title' => 'Root terminal spoof', 'delete' => '1', 'structure' => array( $preprocess_cycle_child ) ) );
taxonomy_service_assert( is_wp_error( $root_terminal_spoof ) && 'rest_structure_depth_exceeded' === $root_terminal_spoof->get_error_code(), 'a root-level terminal-shaped field cannot bypass recursive preprocessing bounds' );
taxonomy_service_assert( array() === $GLOBALS['wpdb']->writes && 0 === $GLOBALS['taxonomy_service_cache_bumps'], 'root-level terminal-shaped input reaches no persistence or cache side effect' );

$stale_terminal_cycle = array( 'title' => 'Stale terminal descendant' );
$stale_terminal_cycle['structure'] = array();
$stale_terminal_cycle['structure'][] =& $stale_terminal_cycle;
$terminal_create_child = array(
	'id' => 777,
	'detach' => '1',
	'type_slug' => 'broken-terminal-create-type',
	'versions' => array( array( 'id' => 9001, 'source_type' => 'google_drive', 'source_value' => 'drive-claim-create' ) ),
	'structure' => array( $stale_terminal_cycle ),
);
$GLOBALS['wpdb']->taxonomy_queues = array();
$GLOBALS['wpdb']->prepare_history = array();
$GLOBALS['wpdb']->writes = array();
$GLOBALS['wpdb']->child_parent_id = 501;

$GLOBALS['wpdb']->items[777] = array(
	'id'         => 777,
	'parent_id'  => 501,
	'menu_order' => 1,
	'extra_data' => null,
);

$GLOBALS['taxonomy_service_cache_bumps'] = 0;
$GLOBALS['taxonomy_service_local_calls'] = array();
Free_Library_Google_Drive_API::$authorized = false;
Free_Library_Google_Drive_API::$find_calls = 0;
Free_Library_Google_Drive_API::$create_calls = 0;
$terminal_create_result = $writer->create_item( array( 'title' => 'Terminal detach parent', 'structure' => array( $terminal_create_child ) ) );
$terminal_create_claim_queries = array_filter( $GLOBALS['wpdb']->prepare_history, static function ( $entry ) {
	return false !== strpos( $entry['query'], 'SELECT * FROM wp_free_library_item_versions WHERE id = %d' );
} );
$terminal_create_taxonomy_queries = array_filter( $GLOBALS['wpdb']->prepare_history, static function ( $entry ) {
	return 'SELECT term_id FROM %i WHERE slug = %s AND taxonomy = %s' === $entry['query'];
} );
$terminal_detach_write = array_filter( $GLOBALS['wpdb']->writes, static function ( $write ) {
	return 'update' === $write['operation'] && isset( $write['data']['parent_id'] ) && 0 === (int) $write['data']['parent_id'];
} );
taxonomy_service_assert( 501 === $terminal_create_result, 'real item create preserves the established terminal detach path' );
taxonomy_service_assert( array() === $terminal_create_claim_queries && array() === $terminal_create_taxonomy_queries, 'terminal create skips provider claims and taxonomy reads for stale descendants' );
taxonomy_service_assert( ! empty( $terminal_detach_write ) && 0 === Free_Library_Google_Drive_API::$find_calls && 0 === Free_Library_Google_Drive_API::$create_calls, 'terminal create reaches detach without Drive discovery or creation' );

$terminal_delete_child = array(
	'item_id' => 778,
	'delete' => '1',
	'type_slug' => 'broken-terminal-update-type',
	'versions' => array( array( 'id' => 9002, 'source_type' => 'google_drive', 'source_value' => 'drive-claim-update' ) ),
	'children' => array( $stale_terminal_cycle ),
);
$GLOBALS['wpdb']->taxonomy_queues = array();
$GLOBALS['wpdb']->prepare_history = array();
$GLOBALS['wpdb']->writes = array();
$GLOBALS['taxonomy_service_cache_bumps'] = 0;
Free_Library_Google_Drive_API::$find_calls = 0;
Free_Library_Google_Drive_API::$create_calls = 0;
$terminal_update_result = $writer->update_item( 501, array( 'title' => 'Terminal delete parent', 'children' => array( $terminal_delete_child ) ) );
$terminal_update_claim_queries = array_filter( $GLOBALS['wpdb']->prepare_history, static function ( $entry ) {
	return false !== strpos( $entry['query'], 'SELECT * FROM wp_free_library_item_versions WHERE id = %d' );
} );
$terminal_update_taxonomy_queries = array_filter( $GLOBALS['wpdb']->prepare_history, static function ( $entry ) {
	return 'SELECT term_id FROM %i WHERE slug = %s AND taxonomy = %s' === $entry['query'];
} );
$terminal_delete_write = array_filter( $GLOBALS['wpdb']->writes, static function ( $write ) {
	return 'delete' === $write['operation'] && 'wp_free_library_items' === $write['table'];
} );
taxonomy_service_assert( 501 === $terminal_update_result, 'real item update preserves the established terminal delete path' );
taxonomy_service_assert( array() === $terminal_update_claim_queries && array() === $terminal_update_taxonomy_queries, 'terminal update skips provider claims and taxonomy reads for stale descendants' );
taxonomy_service_assert( ! empty( $terminal_delete_write ) && 0 === Free_Library_Google_Drive_API::$find_calls && 0 === Free_Library_Google_Drive_API::$create_calls, 'terminal update reaches delete without Drive discovery or creation' );
taxonomy_service_assert( 1 === count( $terminal_delete_write ) && array( 'id' => 778 ) === array_values( $terminal_delete_write )[0]['where'], 'terminal update deletes the exact admitted child identity' );
Free_Library_Google_Drive_API::$authorized = true;

$structure = new Free_Library_Structure_Service();
$structure_writer = new Taxonomy_Service_Structure_Write_Fake();
$GLOBALS['wpdb']->queue_taxonomy( 'term_id', null );
$structure_result = $structure->update_structure( 501, array( 'children' => array( array( 'title' => 'Untyped child', 'type_slug' => 'missing' ) ) ), array( 'write_service' => $structure_writer ) );
taxonomy_service_assert( true === $structure_result && 1 === $structure_writer->create_calls, 'structure clean type absence preserves child processing' );
taxonomy_service_assert( ! array_key_exists( 'item_taxonomies', $structure_writer->payloads[0] ), 'an untyped structure child without supplied taxonomies omits item_taxonomies so existing child terms survive' );
$structure_writer->create_calls = 0;
$structure_writer->payloads    = array();
$structure_taxonomy_result     = $structure->update_structure( 501, array( 'children' => array( array( 'title' => 'Untyped child with category', 'taxonomies' => array( 'free_library_content_category' => array( 31 ) ) ) ) ), array( 'write_service' => $structure_writer ) );
taxonomy_service_assert( true === $structure_taxonomy_result && array( 'free_library_content_category' => array( 31 ) ) === ( $structure_writer->payloads[0]['item_taxonomies'] ?? null ), 'an untyped structure child with supplied taxonomies sends only those families and no zero type key' );
$structure_writer->create_calls = 0;
$structure_writer->payloads    = array();
$GLOBALS['wpdb']->queue_taxonomy( 'term_id', null, 'secret taxonomy SQL' );
$structure_failure = $structure->update_structure( 501, array( 'children' => array( array( 'title' => 'Broken child', 'type_slug' => 'broken' ), array( 'title' => 'Second child', 'type_slug' => 'book' ) ) ), array( 'write_service' => $structure_writer ) );
taxonomy_service_assert( is_wp_error( $structure_failure ) && 'db_error' === $structure_failure->get_error_code(), 'structure taxonomy failure is returned before child processing' );
taxonomy_service_assert( 0 === $structure_writer->create_calls, 'structure taxonomy failure occurs before the first child write' );

$structure_writer->payloads = array();
Free_Library_Google_Drive_API::$find_calls = 0;
Free_Library_Google_Drive_API::$create_calls = 0;
$GLOBALS['wpdb']->queue_taxonomy( 'term_id', '21' );
$GLOBALS['wpdb']->queue_taxonomy( 'term_id', null, 'secret nested taxonomy SQL' );
$nested_structure_failure = $structure->update_structure( 501, array( 'children' => array( array( 'title' => 'Immediate child', 'type_slug' => 'book', 'structure' => array( array( 'title' => 'Nested child', 'type_slug' => 'broken' ) ) ) ) ), array( 'write_service' => $structure_writer ) );
taxonomy_service_assert( is_wp_error( $nested_structure_failure ) && 'db_error' === $nested_structure_failure->get_error_code(), 'nested structure taxonomy failure is returned during recursive preflight' );
taxonomy_service_assert( 0 === $structure_writer->create_calls, 'nested structure taxonomy failure occurs before immediate or nested writes' );
taxonomy_service_assert( 0 === Free_Library_Google_Drive_API::$find_calls && 0 === Free_Library_Google_Drive_API::$create_calls, 'nested structure taxonomy failure reaches no provider action' );

$structure_writer->create_calls = 0;
$structure_writer->payloads = array();
$nested_groups = array(
	'structure'         => array( array( 'title' => 'Nested structure', 'type_slug' => 'missing-structure' ) ),
	'auxiliary'         => array( array( 'title' => 'Nested auxiliary', 'type_slug' => 'missing-auxiliary' ) ),
	'related_materials' => array( array( 'title' => 'Nested related', 'type_slug' => 'missing-related' ) ),
	'children'          => array( array( 'title' => 'Nested alias', 'type_slug' => 'missing-alias' ) ),
);
$GLOBALS['wpdb']->queue_taxonomy( 'term_id', null );
foreach ( $nested_groups as $unused_group ) {
	$GLOBALS['wpdb']->queue_taxonomy( 'term_id', null );
}
$nested_structure_success = $structure->update_structure( 501, array( 'children' => array( array_merge( array( 'title' => 'Immediate child', 'type_slug' => 'missing-immediate' ), $nested_groups ) ) ), array( 'write_service' => $structure_writer ) );
taxonomy_service_assert( true === $nested_structure_success && 1 === $structure_writer->create_calls, 'healthy nested structure preflight preserves immediate child processing' );
$preserved_nested_groups = array_intersect_key( $structure_writer->payloads[0], $nested_groups );
ksort( $preserved_nested_groups );
ksort( $nested_groups );
taxonomy_service_assert( $nested_groups === $preserved_nested_groups, 'healthy nested structure processing preserves all supported nested groups and aliases' );

// Existing detach/delete records are terminal structure operations. Their
// stale nested payloads must not become taxonomy or proof dependencies.
$GLOBALS['wpdb']->taxonomy_queues = array();
$GLOBALS['wpdb']->prepare_history = array();
$GLOBALS['wpdb']->writes = array();
$GLOBALS['wpdb']->child_parent_id = 501;

$GLOBALS['wpdb']->items[777] = array(
	'id'         => 777,
	'parent_id'  => 501,
	'menu_order' => 1,
	'extra_data' => null,
);

$terminal_detach_writer = new Taxonomy_Service_Structure_Write_Fake();
$terminal_detach = $structure->update_structure( 501, array( 'children' => array(
	array(
		'id' => 777,
		'detach' => '1',
		'type_slug' => 'broken-terminal-type',
		'structure' => array( array( 'title' => 'Stale broken nested type', 'type_slug' => 'broken-nested-type' ) ),
	),
) ), array( 'write_service' => $terminal_detach_writer ) );
$terminal_taxonomy_queries = array_filter( $GLOBALS['wpdb']->prepare_history, static function ( $entry ) {
	return 'SELECT term_id FROM %i WHERE slug = %s AND taxonomy = %s' === $entry['query'];
} );
taxonomy_service_assert( true === $terminal_detach && 0 === count( $terminal_taxonomy_queries ), 'valid detach records remain terminal despite stale nested taxonomy data' );
taxonomy_service_assert( 0 === $terminal_detach_writer->create_calls && ! empty( $GLOBALS['wpdb']->writes ), 'valid detach reaches its established database branch without child-write recursion' );

$GLOBALS['wpdb']->taxonomy_queues = array();
$GLOBALS['wpdb']->prepare_history = array();
$terminal_delete_writer = new Taxonomy_Service_Structure_Write_Fake();
$terminal_delete = $structure->update_structure( 501, array( 'children' => array(
	array(
		'item_id' => 778,
		'delete' => '1',
		'type_slug' => 'broken-delete-type',
		'children' => array( array( 'title' => 'Stale broken delete child', 'type_slug' => 'broken-delete-nested' ) ),
	),
) ), array( 'write_service' => $terminal_delete_writer ) );
$terminal_delete_taxonomy_queries = array_filter( $GLOBALS['wpdb']->prepare_history, static function ( $entry ) {
	return 'SELECT term_id FROM %i WHERE slug = %s AND taxonomy = %s' === $entry['query'];
} );
taxonomy_service_assert( true === $terminal_delete && 0 === count( $terminal_delete_taxonomy_queries ), 'valid delete records remain terminal despite stale nested taxonomy data' );
taxonomy_service_assert( 1 === $terminal_delete_writer->create_calls, 'valid delete reaches the established writer delete branch without taxonomy resolution' );

// A structure proof is handed through the private write context and consumed
// by the recursive call without re-querying any supplied slug. The queued
// failure is the would-be second nested lookup that the proof must avoid.
$GLOBALS['wpdb']->taxonomy_queues = array();
$GLOBALS['wpdb']->prepare_history = array();
$GLOBALS['wpdb']->queue_taxonomy( 'term_id', '31' );
$GLOBALS['wpdb']->queue_taxonomy( 'term_id', '32' );
$GLOBALS['wpdb']->queue_taxonomy( 'term_id', null, 'would-be second nested taxonomy query' );
$proof_writer = new Taxonomy_Service_Structure_Write_Fake();
$proof_writer->structure_service = $structure;
$proof_writer->recursive_structure = true;
$proof_result = $structure->update_structure( 501, array( 'children' => array(
	array(
		'title' => 'Proof immediate',
		'type_slug' => 'proof-immediate',
		'structure' => array( array( 'title' => 'Proof nested', 'type_slug' => 'proof-nested' ) ),
	),
) ), array( 'write_service' => $proof_writer ) );
$proof_slug_queries = array_filter( $GLOBALS['wpdb']->prepare_history, static function ( $entry ) {
	return 'SELECT term_id FROM %i WHERE slug = %s AND taxonomy = %s' === $entry['query'];
} );
taxonomy_service_assert( true === $proof_result && 2 === $proof_writer->create_calls, 'recursive structure writing succeeds under the carried taxonomy proof' );
taxonomy_service_assert( 2 === count( $proof_slug_queries ), 'recursive structure proof performs exactly one query per supplied slug/path' );
taxonomy_service_assert( count( $proof_writer->contexts ) === 2 && is_array( $proof_writer->contexts[0] ) && is_array( $proof_writer->contexts[1] ), 'recursive structure writes receive private contexts at both levels' );
taxonomy_service_assert( 31 === (int) $proof_writer->payloads[0]['item_taxonomies'][ FREE_LIBRARY_PREFIX . '_type' ] && 32 === (int) $proof_writer->payloads[1]['item_taxonomies'][ FREE_LIBRARY_PREFIX . '_type' ], 'recursive structure proof supplies each direct resolved term to the item payload' );
taxonomy_service_assert( false === array_key_exists( 'taxonomy_resolution', $proof_writer->payloads[0] ) && false === array_key_exists( 'taxonomy_resolution', $proof_writer->payloads[1] ), 'taxonomy proof never enters item payloads or provider-facing data' );

$mismatched_context_writer = new Taxonomy_Service_Structure_Write_Fake();
$mismatched_context = array(
	'version' => 1,
	'path' => array(),
	'children' => array(
		array(
			'version' => 1,
			'path' => array( 9 ),
			'index' => 9,
			'input_signature' => 'slug:proof-immediate',
			'term_id' => 31,
			'output_signature' => 'term:31',
			'children' => array(),
		),
	),
);
$mismatched_result = $structure->update_structure( 501, array( 'children' => array( array( 'title' => 'Mismatched proof', 'type_slug' => 'proof-immediate' ) ) ), array(
	'write_service' => $mismatched_context_writer,
	'taxonomy_resolution' => $mismatched_context,
) );
taxonomy_service_assert( is_wp_error( $mismatched_result ) && 'db_error' === $mismatched_result->get_error_code(), 'mismatched internal taxonomy proof returns a generic error' );
taxonomy_service_assert( 0 === $mismatched_context_writer->create_calls, 'mismatched internal taxonomy proof stops before nested or immediate writes' );
taxonomy_service_assert( false === strpos( $mismatched_result->get_error_message(), 'taxonomy' ), 'mismatched internal taxonomy proof does not expose implementation details' );

$GLOBALS['wpdb']->writes = array();
$invalid_writer_context = array(
	'taxonomy_resolution' => array(
		'version' => 1,
		'path' => array( 0 ),
		'index' => 0,
		'input_signature' => 'slug:proof-immediate',
		'term_id' => 999,
		'output_signature' => 'term:999',
		'children' => array(),
	),
);
$invalid_writer_result = $writer->create_item( array( 'title' => 'Invalid private proof', 'item_taxonomies' => array( FREE_LIBRARY_PREFIX . '_type' => 31 ) ), $invalid_writer_context );
taxonomy_service_assert( is_wp_error( $invalid_writer_result ) && 'db_error' === $invalid_writer_result->get_error_code(), 'item writer rejects an invalid private taxonomy proof generically' );
taxonomy_service_assert( array() === $GLOBALS['wpdb']->writes, 'invalid item proof stops before item persistence' );

// A terminal child nested under a retained structure child is proven as
// terminal by the structure service; the real writer must accept that proof
// and detach the linked child rather than fail with db_error.
$GLOBALS['wpdb']->taxonomy_queues  = array();
$GLOBALS['wpdb']->prepare_history = array();
$GLOBALS['wpdb']->writes          = array();
$GLOBALS['wpdb']->child_parent_id = 501;
$GLOBALS['wpdb']->items[778]      = array(
	'id'         => 778,
	'parent_id'  => 501,
	'menu_order' => 1,
	'extra_data' => null,
);
$GLOBALS['wpdb']->queue_taxonomy( 'term_id', '7' );
$nested_terminal_result = $structure->update_structure(
	501,
	array(
		'children' => array(
			array(
				'title'     => 'Retained structure child',
				'type_slug' => 'book',
				'structure' => array(
					array(
						'item_id' => 778,
						'detach'  => '1',
					),
				),
			),
		),
	),
	array( 'write_service' => $writer )
);
$nested_terminal_detach = array_filter(
	$GLOBALS['wpdb']->writes,
	static function ( $write ) {
		return 'update' === $write['operation'] && isset( $write['data']['parent_id'] ) && 0 === (int) $write['data']['parent_id'] && isset( $write['where']['id'] ) && 778 === (int) $write['where']['id'];
	}
);
taxonomy_service_assert( true === $nested_terminal_result, 'nested terminal detach under a retained child succeeds through the real writer proof' );
taxonomy_service_assert( ! empty( $nested_terminal_detach ), 'nested terminal detach reaches the established database detach branch' );

$cyclic_child = array();
$cyclic_child['structure'] =& $cyclic_child;
$cycle_writer = new Taxonomy_Service_Structure_Write_Fake();
$cycle_result = $structure->update_structure( 501, array( 'children' => array( $cyclic_child ) ), array( 'write_service' => $cycle_writer ) );
taxonomy_service_assert( is_wp_error( $cycle_result ) && 'rest_structure_depth_exceeded' === $cycle_result->get_error_code(), 'self-referential structure input stops at the bounded preflight depth' );
taxonomy_service_assert( 0 === $cycle_writer->create_calls, 'self-referential structure input reaches no child write' );

$media = new Free_Library_Media_Service();
Free_Library_Google_Drive_API::$instances = 0;
Free_Library_Google_Drive_API::$find_calls = 0;
Free_Library_Google_Drive_API::$create_calls = 0;
$GLOBALS['wpdb']->taxonomy_queues = array();
$GLOBALS['wpdb']->queue_taxonomy( 'term_id', null, 'secret taxonomy SQL' );
$media_failure = $media->resolve_item_folder( 501, 'Broken item', 'broken', 0 );
taxonomy_service_assert( is_wp_error( $media_failure ) && 'free_library_taxonomy_resolution_failed' === $media_failure->get_error_code(), 'media returns a distinctive internal taxonomy error' );
taxonomy_service_assert( 0 === Free_Library_Google_Drive_API::$find_calls && 0 === Free_Library_Google_Drive_API::$create_calls, 'media taxonomy failure occurs before Drive discovery or creation' );
taxonomy_service_assert( false === strpos( $media_failure->get_error_message(), 'secret' ), 'media taxonomy failure does not leak SQL details' );
$GLOBALS['wpdb']->queue_taxonomy( 'term_id', null );
$media_missing = $media->resolve_item_folder( 501, 'Missing type item', 'missing', 0 );
taxonomy_service_assert( 'created-folder' === $media_missing, 'media clean type absence retains the singular folder fallback' );
taxonomy_service_assert( 1 === Free_Library_Google_Drive_API::$create_calls, 'media clean absence reaches the established Drive folder behavior' );

fwrite( STDOUT, "Taxonomy service SQL boundary regression: {$GLOBALS['taxonomy_service_assertions']} assertions\n" );

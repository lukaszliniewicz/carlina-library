<?php

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'FREE_LIBRARY_PLUGIN_DIR', dirname( __DIR__ ) . '/free-library/' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );

class WP_Error {
    private $code;
    private $message;
    private $data;
    public function __construct( $code, $message, $data = [] ) { $this->code = $code; $this->message = $message; $this->data = $data; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
	/**
	 * Preserve finite supplemental failure evidence like the real error class.
	 *
	 * @param array $data Finite failure evidence.
	 * @return void
	 */
	public function add_data( $data ) {
		$this->data = $data; }
}

function is_multisite() { return false; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $value ) { return $value; }
/**
 * Sanitize a synthetic finite error code.
 *
 * @param string $value Error code.
 * @return string Sanitized code.
 */
function sanitize_key( $value ) {
	return preg_replace( '/[^a-z0-9_-]/', '', strtolower( $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function current_time() { return '2026-08-03 12:00:00'; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function get_current_user_id() { return 7; }
/**
 * Read a synthetic option.
 *
 * @param string $name    Option name.
 * @param mixed  $default Default value.
 * @return mixed Stored or default value.
 */
function get_option( $name, $default = false ) {
	return $GLOBALS['deletion_options'][ (string) $name ] ?? $default;
}
/**
 * Record a synthetic option write.
 *
 * @param string $name    Option name.
 * @param mixed  $value   New value.
 * @param mixed  $autoload Autoload flag.
 * @return bool Whether the value changed.
 */
function update_option( $name, $value, $autoload = null ) {
	unset( $autoload );
	$changed                          = ( $GLOBALS['deletion_options'][ (string) $name ] ?? null ) !== $value;
	$GLOBALS['deletion_options'][ (string) $name ] = $value;
	return $changed;
}
function free_library_assert_item_library_writable( $item = null ) {
    $GLOBALS['deletion_writable_calls'][] = $item;
    if ( ! empty( $GLOBALS['deletion_seed_last_error_on_writable'] ) && isset( $GLOBALS['wpdb'] ) ) {
        $GLOBALS['wpdb']->last_error = 'stale error before current media enumeration';
    }
    if ( ! empty( $GLOBALS['deletion_writable_failures'] ) ) return array_shift( $GLOBALS['deletion_writable_failures'] );
    return true;
}
function free_library_localization_migration_ready() { return $GLOBALS['deletion_schema_ready'] ?? true; }
/**
 * Record one cache attempt or its fixed hook failure.
 *
 * @return void
 * @throws RuntimeException Selected cache failure.
 */
function free_library_bump_public_cache_version() {
	if ( isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) ) {
		$GLOBALS['wpdb']->operations[] = array( 'cache_bump' );
		if ( ! empty( $GLOBALS['deletion_cache_throw'] ) ) {
			throw new RuntimeException( 'Fixed deletion cache failure.' );
		}
	}
}
/**
 * Probe the synthetic scheduler without a real event write.
 *
 * @return bool Whether the event already exists.
 * @throws RuntimeException Selected dedup hook failure.
 */
function wp_next_scheduled() {
	if ( 'dedup' === ( $GLOBALS['cleanup_schedule_fault'] ?? '' ) ) {
		throw new RuntimeException( 'PRIVATE_MEDIA_SENTINEL' );
	} return false; }
/**
 * Record the existing synthetic retry intent.
 *
 * @return bool Event accepted.
 * @throws RuntimeException Selected scheduling hook failure.
 */
function wp_schedule_single_event() {
	if ( 'schedule' === ( $GLOBALS['cleanup_schedule_fault'] ?? '' ) ) {
		throw new RuntimeException( 'PRIVATE_MEDIA_SENTINEL' );
	} $GLOBALS['cleanup_scheduled'] = true;
	return true; }
/** Return only the synthetic activity table used by the real adapter proof. */
function buddypress() {
	return (object) array( 'activity' => (object) array( 'table_name' => 'wp_deletion_activity' ) );
}

/**
 * Exercise exact synthetic host removal and selected raw provider outcomes.
 *
 * @param array $args Exact criteria.
 * @return mixed Selected host result.
 * @throws RuntimeException Selected host failure.
 */
function bp_activity_delete( $args ) {
	deletion_assert( array( 'component', 'item_id' ) === array_keys( $args ) && FREE_LIBRARY_PREFIX === $args['component'] && is_int( $args['item_id'] ), 'The real adapter forwards only exact component/item criteria.' );
	$GLOBALS['deleted_buddypress_calls'][]      = $args;
	$GLOBALS['deleted_buddypress_activities'][] = (int) $args['item_id'];
	$GLOBALS['wpdb']->operations[]              = array( 'bp_activity_delete', (int) $args['item_id'] );
	$mode                                       = $GLOBALS['bp_activity_delete_mode'] ?? 'true';
	if ( 'exception' === $mode || ( 'exception_after_1' === $mode && count( $GLOBALS['deleted_buddypress_calls'] ) > 1 ) ) {
		throw new RuntimeException( 'Simulated BuddyPress cleanup failure.' );
	}
	$GLOBALS['deletion_activity_absent'][] = $args['item_id'];
	if ( 'false' === $mode ) {
		return false;
	}
	if ( 'zero' === $mode ) {
		return 0;
	}
	if ( 'null' === $mode ) {
		return null;
	}
	if ( 'wp_error' === $mode ) {
		return new WP_Error( 'activity_cleanup_failed', 'Simulated BuddyPress cleanup failure.' );
	}
	return true;
}

class Free_Library_Database {
    public static function instance() { return new self(); }
    public function get_table_name( $name ) { return 'translations' === $name ? null : 'wp_free_library_' . $name; }
}

class Free_Library_LMS_Authoring_Adapter {
    public static function inspect_library_reference_deletion( $version_ids, $item_ids = [] ) {
        unset( $version_ids, $item_ids );
        return [
            'decision' => 'allow',
            'reason' => 'no_references',
            'library_version_ids' => [],
            'library_item_ids' => [],
            'working_media_source_ids' => [],
            'working_media_track_ids' => [],
            'published_revision_ids' => [],
            'published_course_ids' => [],
            'contract_version' => 1,
            'source' => 'none',
        ];
    }
}

class FL_Deletion_DB {
    public $prefix = 'wp_';
    public $last_error = '';
    public $transaction_active = false;
    public $transaction_probe_unknown = false;
    private $transaction_savepoints = [];
    private $transaction_error_code = null;

    public $insert_id = 0;
    public $last_result = [];
    public $suppress_errors = false;
    public function suppress_errors( $value = true ) { $previous = $this->suppress_errors; $this->suppress_errors = $value; return $previous; }
    public $versions = [];
	/**
	 * Exact synthetic caption bindings.
	 *
	 * @var array
	 */
	public $caption_bindings = array();
	/**
	 * Selected caption lookup fault.
	 *
	 * @var string
	 */
	public $caption_lookup_failure     = '';
    public $items = [];
    public $reading_progress = [];
    public $reading_annotations = [];
	/**
	 * Seeded shared-access grant IDs keyed by item ID.
	 *
	 * @var array<int,array<int,int>>
	 */
	public $shared_access_grants = [];
    public $operations = [];
    public $fail_commit = false;
    public $control_failures = [];
    public $lookup_failure = '';
    public $item_lock_lookup_failure = '';
    public $children_lookup_failure = '';
    public $preflight_item_failure = '';
    public $preflight_children_failure = '';
    public $preflight_versions_failure = '';
    public $preflight_missing_item_ids = [];
    public $preflight_children = [];
    public $current_children = [];
    public $advisory_acquire_failures = [];
    public $advisory_release_failures = [];
    public $held_advisory_locks = [];
    public $lookup_last_error_before = [];
	/**
	 * Number of forbidden legacy translation-table queries.
	 *
	 * @var int
	 */
	public $unexpected_retired_translation_queries = 0;
	/**
	 * Whether the canonical deletion tombstone update should fail.
	 *
	 * @var bool
	 */
	public $tombstone_stage_failure = false;
    private $transaction_snapshot = null;


    public function esc_like( $value ) { return $value; }

	/**
	 * Reject retired translation-table reads and writes.
	 *
	 * @param string $query_or_table SQL statement or table name to inspect.
	 * @return void
	 * @throws RuntimeException When a retired translation table is referenced.
	 */
	private function reject_retired_translation_query( $query_or_table ) {
		$query_or_table = (string) $query_or_table;
		if ( false !== strpos( $query_or_table, 'wp_free_library_item_translations' ) || false !== strpos( $query_or_table, 'wp_free_library_translations' ) ) {
			++$this->unexpected_retired_translation_queries;
			throw new RuntimeException( 'Unexpected retired translation-table query.' );
		}
	}

    public function prepare( $query, ...$args ) {
		$this->reject_retired_translation_query( $query );
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
        foreach ( $args as $arg ) {
            $query = preg_replace_callback( '/%[ids]/', static function( $match ) use ( $arg ) {
                if ( '%i' === $match[0] ) return '`' . str_replace( '`', '``', $arg ) . '`';
                return '%d' === $match[0] ? (string) (int) $arg : "'" . addslashes( (string) $arg ) . "'";
            }, $query, 1 );
        }
        return $query;
    }

    public function get_var( $query ) {
		$this->reject_retired_translation_query( $query );
        if ( preg_match( "/SELECT GET_LOCK\('free_library_item_storage_(\d+)', (\d+)\)/", $query, $match ) ) {
            $id = (int) $match[1];
            $this->operations[] = [ 'storage_lock_acquire', $id, (int) $match[2], $this->transaction_active ];
            $failure = $this->advisory_acquire_failures[$id] ?? '';
            if ( 'throw' === $failure ) throw new RuntimeException( 'Simulated advisory acquisition failure.' );
            if ( 'busy' === $failure ) return '0';
            if ( 'error' === $failure ) { $this->last_error = 'Simulated advisory acquisition error.'; return null; }
            $this->held_advisory_locks[$id] = true;
            return '1';
        }
        if ( preg_match( "/SELECT RELEASE_LOCK\('free_library_item_storage_(\d+)'\)/", $query, $match ) ) {
            $id = (int) $match[1];
            $this->operations[] = [ 'storage_lock_release', $id, $this->transaction_active ];
            if ( 'throw' === ( $this->advisory_release_failures[$id] ?? '' ) ) throw new RuntimeException( 'Simulated advisory release failure.' );
            unset( $this->held_advisory_locks[$id] );
            return '1';
        }
        if ( false !== strpos( $query, 'SHOW TABLES LIKE' ) ) return null;
        return null;
    }

    public function get_row( $query, $output = null ) {
		$this->reject_retired_translation_query( $query );
        if ( 'SHOW ERRORS LIMIT 1' === $query ) return null === $this->transaction_error_code ? null : [ 'Code' => $this->transaction_error_code ];
        if ( false !== strpos( $query, 'wp_free_library_item_versions' ) && preg_match( '/WHERE id = (\d+)/', $query, $match ) ) {
            $version_id = (int) $match[1];
            return isset( $this->versions[ $version_id ] ) ? (object) $this->versions[ $version_id ] : null;
        }
        if ( false !== strpos( $query, 'wp_free_library_items' ) && preg_match( '/WHERE id = (\d+)/', $query, $match ) ) {
            $this->operations[] = [ 'item_row_lookup', $query, $this->transaction_active ];
            if ( false === strpos( $query, 'FOR UPDATE' ) ) {
                if ( 'throw' === $this->preflight_item_failure ) throw new RuntimeException( 'Simulated preflight item failure.' );
                if ( 'false' === $this->preflight_item_failure ) return false;
                if ( 'last_error' === $this->preflight_item_failure ) { $this->last_error = 'Simulated preflight item error.'; return null; }
                if ( 'malformed' === $this->preflight_item_failure ) return 'not-an-item-row';
                if ( 'missing' === $this->preflight_item_failure || in_array( (int) $match[1], $this->preflight_missing_item_ids, true ) ) return null;
            }
            if ( false !== strpos( $query, 'SELECT *' ) && false !== strpos( $query, 'FOR UPDATE' ) ) {
                if ( 'throw' === $this->item_lock_lookup_failure ) throw new RuntimeException( 'Simulated item lock lookup failure.' );
                if ( 'false' === $this->item_lock_lookup_failure ) return false;
                if ( 'last_error' === $this->item_lock_lookup_failure ) { $this->last_error = 'Simulated item lock lookup error.'; return null; }
                if ( 'malformed' === $this->item_lock_lookup_failure ) return 'not-an-item-row';
                if ( 'missing' === $this->item_lock_lookup_failure ) return null;
            }
            $item_id = (int) $match[1];
            return isset( $this->items[ $item_id ] ) ? (object) $this->items[ $item_id ] : null;
        }
        return null;
    }

    public function get_col( $query ) {
		$this->reject_retired_translation_query( $query );
        $this->lookup_last_error_before[] = $this->last_error;
        $this->last_error = '';
        $this->operations[] = [ 'lookup', $query, $this->transaction_active ];
		if ( false !== strpos( $query, 'wp_free_library_shared_access' ) && preg_match( "/entity_type = 'item' AND entity_id = (\d+)/", $query, $match ) ) {
			return array_map( 'intval', $this->shared_access_grants[ (int) $match[1] ] ?? array() );
		}
        if ( false !== strpos( $query, 'item_versions' ) ) {
            if ( false === strpos( $query, 'FOR UPDATE' ) && false !== strpos( $query, 'item_id IN' ) ) {
                if ( 'throw' === $this->preflight_versions_failure ) throw new RuntimeException( 'Simulated preflight version failure.' );
                if ( 'false' === $this->preflight_versions_failure ) return false;
                if ( 'last_error' === $this->preflight_versions_failure ) { $this->last_error = 'Simulated preflight version error.'; return []; }
                if ( 'malformed' === $this->preflight_versions_failure ) return 'not-a-version-list';
                if ( 'invalid_id' === $this->preflight_versions_failure ) return [ [] ];
                if ( 'null' === $this->preflight_versions_failure ) return null;
            }
            if ( false !== strpos( $query, 'FOR UPDATE' ) ) {
                if ( 'throw' === $this->lookup_failure ) throw new RuntimeException( 'Simulated lookup failure.' );
                if ( 'false' === $this->lookup_failure ) return false;
                if ( 'last_error' === $this->lookup_failure ) { $this->last_error = 'Simulated lookup error.'; return []; }
                if ( 'malformed' === $this->lookup_failure ) return 'not-an-id-list';
            }
            if ( preg_match( '/item_id IN \(([^)]+)\)/', $query, $match ) ) {
                $item_ids = array_map( 'intval', explode( ',', $match[1] ) );
                return array_column( array_values( array_filter( $this->versions, static function ( $row ) use ( $item_ids ) { return in_array( (int) $row['item_id'], $item_ids, true ); } ) ), 'id' );
            }
            if ( preg_match( '/item_id = (\d+)/', $query, $match ) ) {
                return array_column( array_values( array_filter( $this->versions, static function( $row ) use ( $match ) { return (int) $row['item_id'] === (int) $match[1]; } ) ), 'id' );
            }
        }
        if ( false !== strpos( $query, 'wp_free_library_items' ) && preg_match( '/parent_id = (\d+)/', $query, $match ) ) {
            if ( false !== strpos( $query, 'FOR UPDATE' ) ) {
                if ( 'throw' === $this->children_lookup_failure ) throw new RuntimeException( 'Simulated child lookup failure.' );
                if ( 'false' === $this->children_lookup_failure ) return false;
                if ( 'last_error' === $this->children_lookup_failure ) { $this->last_error = 'Simulated child lookup error.'; return []; }
                if ( 'malformed' === $this->children_lookup_failure ) return 'not-a-child-id-list';
            }
            $parent_id = (int) $match[1];
            if ( false === strpos( $query, 'FOR UPDATE' ) ) {
                if ( 'throw' === $this->preflight_children_failure ) throw new RuntimeException( 'Simulated preflight child failure.' );
                if ( 'false' === $this->preflight_children_failure ) return false;
                if ( 'last_error' === $this->preflight_children_failure ) { $this->last_error = 'Simulated preflight child error.'; return []; }
                if ( 'malformed' === $this->preflight_children_failure ) return 'not-a-child-list';
                if ( 'invalid_id' === $this->preflight_children_failure ) return [ [] ];
                if ( 'null' === $this->preflight_children_failure ) return null;
                if ( array_key_exists( $parent_id, $this->preflight_children ) ) return $this->preflight_children[$parent_id];
            } elseif ( array_key_exists( $parent_id, $this->current_children ) ) {
                return $this->current_children[$parent_id];
            }
            $child_ids = [];
            foreach ( $this->items as $item ) {
                if ( $parent_id === (int) ( $item['parent_id'] ?? 0 ) ) $child_ids[] = (int) $item['id'];
            }
            sort( $child_ids, SORT_NUMERIC );
            return $child_ids;
        }
        return [];
    }

    public function get_results( $query, $output = null ) {
		$this->reject_retired_translation_query( $query );
		if ( false !== strpos( $query, 'free_library_youtube_caption_bindings' ) ) {
			$this->operations[] = array( 'binding_lookup', $query );
			if ( 'throw' === $this->caption_lookup_failure ) {
				throw new RuntimeException( 'PRIVATE_MEDIA_SENTINEL' );
			}
			if ( 'false' === $this->caption_lookup_failure ) {
				return false;
			}
			if ( 'last_error' === $this->caption_lookup_failure ) {
				$this->last_error = 'PRIVATE_MEDIA_SENTINEL';
				return array();
			}
			preg_match_all( '/(?:youtube_video_version_id|subtitle_version_id) = (\d+)/', $query, $matches );
			$version_ids = array_map( 'intval', $matches[1] ?? array() );
			$bindings    = array_values(
				array_filter(
					$this->caption_bindings,
					static function ( $binding ) use ( $version_ids ) {
						return in_array( (int) ( $binding['youtube_video_version_id'] ?? 0 ), $version_ids, true )
							|| in_array( (int) ( $binding['subtitle_version_id'] ?? 0 ), $version_ids, true );
					}
				)
			);
			if ( ARRAY_A === $output ) {
				return $bindings;
			}
			return array_map(
				static function ( $binding ) {
					return (object) $binding;
				},
				$bindings
			);
		}
        if ( false !== strpos( $query, 'iarf_lms_' ) ) return [];
        if ( false === strpos( $query, 'free_library_item_versions' ) ) return [];

        $rows = array_values( $this->versions );
        if ( preg_match( '/source_version_id IN \(([^)]+)\)/', $query, $match ) ) {
            $ids = array_map( 'intval', explode( ',', $match[1] ) );
            $rows = array_values( array_filter( $rows, static function( $row ) use ( $ids ) {
                return in_array( (int) ( $row['source_version_id'] ?? 0 ), $ids, true );
            } ) );
        } elseif ( preg_match( '/source_version_id = (\d+)/', $query, $match ) ) {
            $source_id = (int) $match[1];
            $rows = array_values( array_filter( $rows, static function( $row ) use ( $source_id ) {
                return (int) ( $row['source_version_id'] ?? 0 ) === $source_id;
            } ) );
        } elseif ( preg_match( '/id IN \(([^)]+)\)/', $query, $match ) ) {
            $ids = array_map( 'intval', explode( ',', $match[1] ) );
            $rows = array_values( array_filter( $rows, static function( $row ) use ( $ids ) {
                return in_array( (int) $row['id'], $ids, true );
            } ) );
        }
        if ( false !== strpos( $query, "readiness_status = 'pending_delete'" ) ) {
            $rows = array_values( array_filter( $rows, static function( $row ) {
                return 0 === (int) $row['item_id'] && 'pending_delete' === ( $row['readiness_status'] ?? '' );
            } ) );
        }
        if ( preg_match( '/AND id > (\d+)/', $query, $cursor_match ) ) {
            $cursor = (int) $cursor_match[1];
            $rows   = array_values( array_filter( $rows, static function( $row ) use ( $cursor ) {
                return (int) $row['id'] > $cursor;
            } ) );
        }
        usort( $rows, static function( $a, $b ) { return (int) $a['id'] <=> (int) $b['id']; } );
        if ( preg_match( '/LIMIT (\d+)\s*$/', $query, $limit_match ) ) {
            $rows = array_slice( $rows, 0, (int) $limit_match[1] );
        }
        return ARRAY_A === $output ? $rows : array_map( static function( $row ) { return (object) $row; }, $rows );
    }

    public function update( $table, $data, $where ) {
		$this->reject_retired_translation_query( $table );
        $id = (int) ( $where['id'] ?? 0 );
		if ( $this->tombstone_stage_failure && false !== strpos( $table, 'item_versions' ) && 'pending_delete' === ( $data['readiness_status'] ?? '' ) ) {
			$this->operations[] = array( 'tombstone_stage_failure', $id );
			return false;
		}
        if ( false === strpos( $table, 'item_versions' ) || ! isset( $this->versions[$id] ) ) return 0;
        if ( isset( $where['readiness_status'] ) && ( $this->versions[$id]['readiness_status'] ?? '' ) !== $where['readiness_status'] ) return 0;
        $this->versions[$id] = array_merge( $this->versions[$id], $data );
        $this->operations[] = [ 'update', $id, $data ];
        return 1;
    }

    public function delete( $table, $where ) {
		$this->reject_retired_translation_query( $table );
		if ( false !== strpos( $table, 'youtube_caption_bindings' ) ) {
			$id = (int) ( $where['id'] ?? 0 );
			unset( $this->caption_bindings[ $id ] );
			$this->operations[] = array( 'binding_delete', $id );
			return 1;
		}
        if ( false !== strpos( $table, 'reading_progress' ) || false !== strpos( $table, 'reading_annotations' ) ) {
            $kind     = false !== strpos( $table, 'reading_progress' ) ? 'reading_progress' : 'reading_annotations';
            $item_id  = (int) ( $where['item_id'] ?? 0 );
            $property = $kind;
            $this->operations[] = [ 'delete_' . $kind, $item_id, $this->transaction_active ];
            $this->{$property}   = array_values( array_filter( $this->{$property}, static function ( $row ) use ( $item_id ) { return (int) ( $row['item_id'] ?? 0 ) !== $item_id; } ) );
            return 1;
        }
        if ( 1 === preg_match( '/_(item_localizations|item_localization_versions|item_localization_suggestions|shared_access)\z/', $table, $dependent ) ) {
            $this->operations[] = [ 'delete_dependent', $dependent[1], $where, $this->transaction_active ];
            return 0;
        }
        if ( false !== strpos( $table, 'items' ) ) {
            $id = (int) ( $where['id'] ?? 0 );
            unset( $this->items[ $id ] );
            $this->operations[] = [ 'delete_item', $id ];
            return 1;
        }
        if ( false !== strpos( $table, 'item_versions' ) ) {
            $id = (int) ( $where['id'] ?? 0 );
            unset( $this->versions[$id] );
            $this->operations[] = [ 'delete', $id ];
        }
        return 1;
    }

	/**
	 * Execute bounded synthetic controls and exact activity absence reads.
	 *
	 * @param string $query Synthetic SQL.
	 * @return mixed Fixed result or configured failure.
	 * @throws RuntimeException Selected query failure.
	 */
	public function query( $query ) {
		$this->reject_retired_translation_query( $query );
		$this->operations[] = array( 'query', $query );
		$this->last_error   = '';
		if ( str_contains( $query, 'wp_deletion_activity' ) ) {
			deletion_assert( 1 === preg_match( "/^SELECT id FROM `wp_deletion_activity` WHERE component = 'free_library' AND `item_id` = ([1-9][0-9]*) LIMIT 1 FOR UPDATE$/D", $query, $match ), 'Activity proof uses the exact synthetic table/component/item predicates.' );
			$item_id = (int) $match[1];
			return in_array( $item_id, $GLOBALS['deletion_activity_absent'], true ) ? 0 : 1;
		}
		if ( preg_match( '/^DELETE FROM `wp_free_library_share_notifications` WHERE id IN \(([0-9,]+)\)$/', $query, $match ) ) {
			$ids                = array_map( 'intval', explode( ',', $match[1] ) );
			$this->operations[] = array( 'delete_share_notifications', $ids, $this->transaction_active );
			return count( $ids );
		}

		if ( str_starts_with( $query, 'SAVEPOINT ' ) ) {
			if ( $this->transaction_probe_unknown ) {
				$this->last_error = 'fixture unavailable';
				return false; }
			if ( $this->transaction_active ) {
				$this->transaction_savepoints[ substr( $query, 10 ) ] = true;
			}
			return 1;
		}
		if ( str_starts_with( $query, 'RELEASE SAVEPOINT ' ) ) {
			$name = substr( $query, 18 );
			if ( ! isset( $this->transaction_savepoints[ $name ] ) ) {
				$this->last_error             = 'fixture missing savepoint';
				$this->transaction_error_code = 1305;
				return false; }
			unset( $this->transaction_savepoints[ $name ] );
			return 1;
		}
		$control = str_starts_with( $query, 'COMMIT' ) ? 'commit' : ( str_starts_with( $query, 'ROLLBACK' ) ? 'rollback' : ( 'START TRANSACTION' === $query ? 'start' : '' ) );
		$failure = $this->control_failures[ $control ] ?? ( 'commit' === $control && $this->fail_commit ? 'false' : '' );
		if ( 'throw' === $failure ) {
			throw new RuntimeException( 'Simulated transaction control failure.' );
		}
		if ( 'false' === $failure ) {
			return false;
		}
		if ( 'last_error' === $failure ) {
			$this->last_error = 'Simulated transaction control error.';
			return 1; }
		if ( 'start' === $control ) {
			$this->transaction_snapshot = array( $this->items, $this->versions );
			$this->transaction_active   = true; }
		if ( 'rollback' === $control && null !== $this->transaction_snapshot ) {
			[ $this->items, $this->versions ] = $this->transaction_snapshot;
		}
		if ( 'rollback' === $control || 'commit' === $control ) {
			$this->transaction_active     = false;
			$this->transaction_savepoints = array();
			$this->transaction_snapshot   = null; }
		if ( 0 === strpos( $query, 'SELECT ' ) ) {
			$this->last_error = '';
			$row              = $this->get_row( $query );
			if ( $row && false !== strpos( $query, 'item_versions' ) ) {
				$row = (object) array_merge(
					array(
						'is_encrypted'        => 0,
						'original_filename'   => null,
						'language_code'       => null,
						'variant_label'       => null,
						'version_role'        => 'main',
						'timeline_group'      => 'original',
						'playback_compatible' => 0,
						'source_hash'         => null,
					),
					(array) $row
				);
			}
			$this->last_result = $row ? array( $row ) : array();
			return count( $this->last_result );
		}
		if ( 'COMMIT' === $query && $this->fail_commit ) {
			return false;
		}
		return 1;
	}
}

class FL_Deletion_Storage {
    public $fail = true;
    public $deleted = [];
    public $operations;
    public function __construct( &$operations ) { $this->operations =& $operations; }
    public function delete_file( $reference ) {
        $this->operations[] = [ 'provider_delete', $reference ];
        if ( $this->fail ) return new WP_Error( 'storage_delete_failed', 'Simulated provider failure.' );
        $this->deleted[] = $reference;
        return true;
    }
}

class Free_Library_Google_Drive_API {
    public static $instance;
    public $authorized = false;
    public $deleted = [];
	/**
	 * Selected authorization result fault.
	 *
	 * @var string
	 */
	public $authorization_fault = '';
	/**
	 * Selected delete result fault.
	 *
	 * @var string
	 */
	public $delete_fault = '';
	/**
	 * Number of authorization checks.
	 *
	 * @var int
	 */
	public $authorization_calls = 0;
	/**
	 * Number of delete calls.
	 *
	 * @var int
	 */
	public $delete_calls = 0;
	/**
	 * Return the shared synthetic Drive API instance.
	 *
	 * @return self Synthetic API double.
	 */
	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}
	/**
	 * Report the configured authorization state and count the read.
	 *
	 * @return bool Configured authorization state.
	 * @throws RuntimeException For a selected throwing fault.
	 */
	public function is_authorized() {
		++$this->authorization_calls;
		if ( 'throw' === $this->authorization_fault ) {
			throw new RuntimeException( 'PRIVATE_MEDIA_SENTINEL' );
		}
		return $this->authorized;
	}
	/**
	 * Simulate deletion of one managed Drive file.
	 *
	 * @param string $reference Exact synthetic file reference.
	 * @return bool|WP_Error Simulated deletion outcome.
	 * @throws RuntimeException For a selected throwing fault.
	 */
	public function delete_file( $reference ) {
		++$this->delete_calls;
		$GLOBALS['wpdb']->operations[] = array( 'drive_delete', $reference );
		if ( 'throw' === $this->delete_fault ) {
			throw new RuntimeException( 'PRIVATE_MEDIA_SENTINEL' );
		}
		if ( 'false' === $this->delete_fault ) {
			return false;
		}
		if ( 'error' === $this->delete_fault ) {
			return new WP_Error( 'drive_delete_failed', 'PRIVATE_MEDIA_SENTINEL' );
		}
        if ( ! $this->authorized ) return new WP_Error( 'gdrive_not_authorized', 'Simulated unavailable Drive cleanup.' );
        $this->deleted[] = $reference;
        return true;
    }
}

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- The shared lifecycle fixture needs an API double to prove caption calls stay inert.
/**
 * Synthetic YouTube API double for finalizer side-effect assertions.
 */
class Free_Library_YouTube_API {
	/**
	 * Singleton fixture instance.
	 *
	 * @var self|null
	 */
	public static $instance;
	/**
	 * Configured authorization state.
	 *
	 * @var bool
	 */
	public $authorized = false;
	/**
	 * Number of authorization checks.
	 *
	 * @var int
	 */
	public $authorization_calls = 0;
	/**
	 * Number of caption deletion calls.
	 *
	 * @var int
	 */
	public $delete_calls = 0;
	/**
	 * Selected authorization result fault.
	 *
	 * @var string
	 */
	public $authorization_fault = '';
	/**
	 * Selected deletion result fault.
	 *
	 * @var string
	 */
	public $delete_fault = '';

	/**
	 * Return the shared synthetic YouTube API instance.
	 *
	 * @return self Synthetic API double.
	 */
	public static function instance() {
		if ( ! self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}
	/**
	 * Report the configured authorization state and count the read.
	 *
	 * @return bool Configured authorization state.
	 * @throws RuntimeException For a selected throwing fault.
	 */
	public function is_authorized() {
		++$this->authorization_calls;
		if ( 'throw' === $this->authorization_fault ) {
			throw new RuntimeException( 'PRIVATE_MEDIA_SENTINEL' );
		}
		return $this->authorized;
	}
	/**
	 * Simulate deletion of one remote caption track.
	 *
	 * @param string $caption_id Exact synthetic caption identity.
	 * @return bool Simulated deletion result.
	 * @throws RuntimeException For a selected throwing fault.
	 */
	public function delete_subtitle_track_by_id( $caption_id ) {
		++$this->delete_calls;
		$GLOBALS['wpdb']->operations[] = array( 'caption_delete', $caption_id );
		if ( 'throw' === $this->delete_fault ) {
			throw new RuntimeException( 'PRIVATE_MEDIA_SENTINEL' );
		}
		if ( 'false' === $this->delete_fault ) {
			return false;
		}
		return true;
	}
}
// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound

/**
 * Simulate an attachment lookup for managed-source cleanup tests.
 *
 * @param int $attachment_id Attachment identity.
 * @return object Synthetic attachment.
 * @throws RuntimeException For a selected throwing fault.
 */
function get_post( $attachment_id ) {
	$GLOBALS['wpdb']->operations[] = array( 'attachment_lookup', (int) $attachment_id );
	if ( 'throw' === ( $GLOBALS['attachment_lookup_fault'] ?? '' ) ) {
		throw new RuntimeException( 'PRIVATE_MEDIA_SENTINEL' );
	}
	return (object) array( 'ID' => (int) $attachment_id );
}

/**
 * Simulate attachment deletion for managed-source cleanup tests.
 *
 * @param int  $attachment_id Attachment identity.
 * @param bool $force_delete Whether deletion is permanent.
 * @return object|false Synthetic attachment or configured failure.
 * @throws RuntimeException For a selected throwing fault.
 */
function wp_delete_attachment( $attachment_id, $force_delete = false ) {
	$GLOBALS['wpdb']->operations[] = array( 'attachment_delete', (int) $attachment_id, (bool) $force_delete );
	if ( 'throw' === ( $GLOBALS['attachment_delete_fault'] ?? '' ) ) {
		throw new RuntimeException( 'PRIVATE_MEDIA_SENTINEL' );
	}
	if ( 'false' === ( $GLOBALS['attachment_delete_fault'] ?? '' ) ) {
		return false;
	}
	return (object) array( 'ID' => (int) $attachment_id );
}

class Free_Library_Periodical_Cover_Collage {
    public static function deleted_item_references( $item ) { return [ (int) $item->id ]; }
	/**
	 * Record each independent parent dispatch and expose its finite fault.
	 *
	 * @param int    $id Parent identity.
	 * @param string $reason Existing queue reason.
	 * @return bool|WP_Error Selected queue result.
	 * @throws RuntimeException Selected queue failure.
	 */
	public static function queue_parent( $id, $reason ) {
		$GLOBALS['wpdb']->operations[] = array( 'periodical_queue', $id, $reason, $GLOBALS['wpdb']->transaction_active );
		if ( ( $GLOBALS['deletion_queue_throw_id'] ?? null ) === $id ) {
			throw new RuntimeException( 'Fixed parent queue failure.' );
		}
		return $GLOBALS['deletion_queue_result'] ?? true;
	}
	/**
	 * Record generated cleanup and expose independent failure controls.
	 *
	 * @param array $references Synthetic references.
	 * @return void
	 * @throws RuntimeException Selected cleanup failure.
	 */
	public static function cleanup_deleted_item_references( $references ) {
		$GLOBALS['wpdb']->operations[] = array( 'cover_cleanup', $references, $GLOBALS['wpdb']->transaction_active );
		if ( ! empty( $GLOBALS['deletion_generated_throw'] ) ) {
			throw new RuntimeException( 'Fixed generated cleanup failure.' );
		}
	}
}

class FL_Item_Deletion_Media_Service {
    public $operations = [];

    public function set_operations( &$operations ) { $this->operations =& $operations; }
    public $preflight_result = true;
    public function assert_versions_deletable( $version_ids, $item_ids ) { return $this->preflight_result; }
    public $staging_result = null;
	/**
	 * Whether the configured media result is returned exactly, including null.
	 *
	 * @var bool Enables an explicit staging result override.
	 */
	public $staging_result_override = false;
	/**
	 * Configured managed-attachment staging result.
	 *
	 * @var mixed Synthetic staging outcome.
	 */
	public $attachment_staging_result = array();
    public function delete_all_media_for_item( $item_id, $defer_physical_cleanup = false ) {
        $this->operations[] = [ 'media_stage', $item_id, $GLOBALS['wpdb']->transaction_active ];
        if ( 'throw' === $this->staging_result ) throw new RuntimeException( 'Simulated staging failure.' );
        if ( $this->staging_result_override || null !== $this->staging_result ) return $this->staging_result;
        return [ 1000 + (int) $item_id ];
    }
	/**
	 * Return the configured managed-attachment staging result.
	 *
	 * @param array $attachment_ids Synthetic attachment identities.
	 * @param int   $item_id Current item identity.
	 * @return mixed Configured staging result.
	 */
	public function stage_managed_attachment_deletions( $attachment_ids, $item_id = 0 ) {
		return $this->attachment_staging_result;
	}
	/**
	 * Record one writer-level media finalizer attempt.
	 *
	 * @param array $version_ids Synthetic cleanup identities.
	 * @return bool|WP_Error Configured finalizer result.
	 * @throws RuntimeException Selected finalizer failure.
	 */
	public function finalize_pending_deletions( $version_ids = array() ) {
		$this->operations[] = array( 'media_finalize', $version_ids );
		if ( ! empty( $GLOBALS['deletion_media_throw'] ) ) {
			throw new RuntimeException( 'Fixed media finalizer failure.' );
		}
		return $GLOBALS['deletion_media_result'] ?? true;
	}
}

function deletion_assert( $condition, $message ) {
    if ( ! $condition ) { fwrite( STDERR, "FAIL: {$message}\n" ); exit( 1 ); }
}

$media_service_file = dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-media-service.php';
foreach ( array_slice( $argv, 1 ) as $fixture_argument ) {
	if ( ! str_starts_with( $fixture_argument, '--media-service=' ) ) {
		throw new InvalidArgumentException( 'Unknown media lifecycle fixture argument.' );
	}
	$media_service_file = substr( $fixture_argument, strlen( '--media-service=' ) );
	if ( ! str_starts_with( $media_service_file, '/' ) || ! is_file( $media_service_file ) ) {
		throw new InvalidArgumentException( 'The selected media service must be an absolute regular file.' );
	}
}
require_once $media_service_file;
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-write-service.php';
if ( ! class_exists( 'Free_Library_Media_Storage_Migration' ) ) {
	require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-media-storage-migration.php';
}
if ( ! class_exists( 'Free_Library_Version_TOC_Service' ) ) {
	// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- The shared lifecycle fixture tracks version-owned TOC deletion.
	/** Synthetic TOC service for finalizer side-effect assertions. */
	class Free_Library_Version_TOC_Service {
		/**
		 * Record one exact synthetic TOC deletion.
		 *
		 * @param int $version_id Exact version identity.
		 * @return bool Selected clean fixture result.
		 */
		public function delete( $version_id ) {
			$GLOBALS['wpdb']->operations[] = array( 'toc_delete', (int) $version_id );
			unset( $GLOBALS['media_tocs'][ (int) $version_id ] );
			return true;
		}
	}
	// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
}

$db = new FL_Deletion_DB();
$db->versions = [
    1 => [
        'id'=>1, 'item_id'=>10, 'author_id'=>7, 'file_type'=>'application/pdf', 'source_type'=>'local_file',
        'source_value'=>'canonical.pdf', 'provider_managed'=>1, 'source_version_id'=>null, 'source_metadata'=>null,
        'readiness_status'=>'ready', 'is_primary'=>1,
    ],
    2 => [
        'id'=>2, 'item_id'=>11, 'author_id'=>7, 'file_type'=>'application/pdf', 'source_type'=>'local_file',
        'source_value'=>'canonical.pdf', 'provider_managed'=>0, 'source_version_id'=>1, 'source_metadata'=>null,
        'readiness_status'=>'ready', 'is_primary'=>1,
    ],
    3 => [
        'id'=>3, 'item_id'=>10, 'author_id'=>7, 'file_type'=>'application/pdf', 'source_type'=>'local_file',
        'source_value'=>'translated-pl.pdf', 'provider_managed'=>1, 'source_version_id'=>1, 'source_metadata'=>null,
        'readiness_status'=>'ready', 'version_role'=>'translated_document', 'is_primary'=>0,
    ],
];
$GLOBALS['wpdb'] = $db;
$reflection = new ReflectionClass( 'Free_Library_Media_Service' );
$media = $reflection->newInstanceWithoutConstructor();
$storage = new FL_Deletion_Storage( $db->operations );
$storage_property = $reflection->getProperty( 'local_storage' );
$storage_property->setValue( $media, $storage );

$db->versions[1]['readiness_status'] = 'trashed';
$trash_claim = $media->assert_private_version_claims_safe( 10, [ [ 'id' => 1 ] ] );
deletion_assert( is_wp_error( $trash_claim ) && 'media_version_trashed' === $trash_claim->get_error_code(), 'Full-form private claims cannot resurrect a trashed version.' );
$db->versions[1]['readiness_status'] = 'ready';

$blocked = $media->assert_versions_deletable( [1], [] );
deletion_assert( is_wp_error( $blocked ) && 'library_media_has_derived_versions' === $blocked->get_error_code(), 'A translated document must block deletion of its canonical lineage source.' );
deletion_assert( true === $media->assert_versions_deletable( [1,3], [] ), 'Deleting a source and its translated derivative together should remain possible.' );

$GLOBALS['cleanup_scheduled']      = false;
$GLOBALS['cleanup_schedule_fault'] = '';
$deleted = $media->delete_versions( [1,3], 10 );
deletion_assert( true === $deleted, 'Logical deletion should succeed even when physical cleanup is deferred.' );
deletion_assert( ! $GLOBALS['cleanup_scheduled'], 'A managed-provider coordination deferral does not create an automatic retry loop.' );
deletion_assert( isset( $db->versions[2] ) && 1 === (int) $db->versions[2]['provider_managed'] && empty( $db->versions[2]['source_version_id'] ), 'Only the same-asset reference may inherit provider ownership.' );
deletion_assert( ! isset( $db->versions[1] ), 'The transferred canonical tombstone should be removed without deleting the shared provider asset.' );
deletion_assert( isset( $db->versions[3] ) && 'pending_delete' === $db->versions[3]['readiness_status'] && 0 === (int) $db->versions[3]['item_id'], 'A failed translated-asset cleanup must retain a durable tombstone.' );
deletion_assert( ! in_array( 'canonical.pdf', array_column( array_filter( $db->operations, static function( $row ) { return 'provider_delete' === $row[0]; } ), 1 ), true ), 'Ownership transfer must not physically delete the shared canonical provider asset.' );

$commit_index = null;
$tombstone_delete_index = null;
foreach ( $db->operations as $index => $operation ) {
	if ( 'query' === $operation[0] && 'COMMIT AND NO CHAIN NO RELEASE' === $operation[1] ) {
		$commit_index = $index;
	}
	if ( 'delete' === $operation[0] && 1 === (int) ( $operation[1] ?? 0 ) ) {
		$tombstone_delete_index = $index;
	}
}
deletion_assert( null !== $commit_index && null !== $tombstone_delete_index && $commit_index < $tombstone_delete_index, 'Version tombstone deletion must happen only after the staging transaction commits.' );

$storage->fail = false;
$deferred_cleanup = $media->finalize_pending_deletions( array( 3 ) );
deletion_assert( is_wp_error( $deferred_cleanup ) && 'library_media_cleanup_pending' === $deferred_cleanup->get_error_code() && false === $deferred_cleanup->get_error_data()['retryable'], 'A retry remains deferred while reference writes are uncoordinated.' );
deletion_assert( isset( $db->versions[3] ) && 'reference_write_coordination_required' === json_decode( $db->versions[3]['source_metadata'], true )['delete_pending']['last_error'] && array() === $storage->deleted, 'The managed provider asset and tombstone remain retained with no physical delete.' );

$db->versions[4] = [
    'id'=>4, 'item_id'=>0, 'author_id'=>7, 'file_type'=>'application/pdf', 'source_type'=>'local_file',
    'source_value'=>'unrelated-pending.pdf', 'provider_managed'=>1, 'source_version_id'=>null, 'source_metadata'=>null,
    'readiness_status'=>'pending_delete', 'is_primary'=>0,
];
$provider_calls_before = count( array_filter( $db->operations, static function( $row ) { return 'provider_delete' === $row[0]; } ) );
deletion_assert( true === $media->delete_versions( [999], 10 ), 'Deleting an already-missing version should be idempotent.' );
$provider_calls_after = count( array_filter( $db->operations, static function( $row ) { return 'provider_delete' === $row[0]; } ) );
deletion_assert( isset( $db->versions[4] ) && $provider_calls_before === $provider_calls_after, 'An empty deletion batch must not finalize unrelated provider tombstones.' );

// An early upload cancellation must lock the precise staged row, preserve the
// normal tombstone lifecycle, and never act on attached or foreign versions.
$db->versions = [
    5 => [
        'id'=>5, 'item_id'=>0, 'author_id'=>7, 'file_type'=>'application/epub+zip', 'source_type'=>'local_file',
        'source_value'=>'free-library/temp/staged-book.epub', 'provider_managed'=>1, 'source_version_id'=>null,
        'source_metadata'=>json_encode( [ 'staged_preview_path'=>'free-library/temp/u7-AbCdEf123456-epub-cover.jpg' ] ),
        'readiness_status'=>'ready', 'is_primary'=>0,
    ],
    6 => [
        'id'=>6, 'item_id'=>42, 'author_id'=>7, 'file_type'=>'application/epub+zip', 'source_type'=>'local_file',
        'source_value'=>'free-library/temp/attached-book.epub', 'provider_managed'=>1, 'source_version_id'=>null, 'source_metadata'=>null,
        'readiness_status'=>'ready', 'is_primary'=>0,
    ],
    7 => [
        'id'=>7, 'item_id'=>0, 'author_id'=>8, 'file_type'=>'application/epub+zip', 'source_type'=>'local_file',
        'source_value'=>'free-library/temp/foreign-book.epub', 'provider_managed'=>1, 'source_version_id'=>null,
        'source_metadata'=>json_encode( [ 'staged_preview_path'=>'free-library/temp/u8-ZyXwVu654321-epub-cover.png' ] ),
        'readiness_status'=>'ready', 'is_primary'=>0,
    ],
    8 => [
        'id'=>8, 'item_id'=>0, 'author_id'=>7, 'file_type'=>'application/epub+zip', 'source_type'=>'google_drive',
        'source_value'=>'drive-file-8', 'provider_managed'=>1, 'source_version_id'=>null,
        'source_metadata'=>json_encode( [ 'staged_preview_path'=>'free-library/temp/u7-QwErTy987654-epub-cover.webp' ] ),
        'readiness_status'=>'ready', 'is_primary'=>0,
    ],
    9 => [
        'id'=>9, 'item_id'=>0, 'author_id'=>7, 'file_type'=>'application/epub+zip', 'source_type'=>'local_file',
        'source_value'=>'free-library/temp/referenced-book.epub', 'provider_managed'=>1, 'source_version_id'=>null, 'source_metadata'=>null,
        'readiness_status'=>'ready', 'is_primary'=>0,
    ],
    10 => [
        'id'=>10, 'item_id'=>43, 'author_id'=>7, 'file_type'=>'application/epub+zip', 'source_type'=>'local_file',
        'source_value'=>'free-library/temp/referenced-book.epub', 'provider_managed'=>0, 'source_version_id'=>9, 'source_metadata'=>null,
        'readiness_status'=>'ready', 'is_primary'=>0,
    ],
];
$db->operations = [];
$storage->fail = false;
$GLOBALS['cleanup_scheduled'] = false;
$cancelled = $media->cancel_staged_upload( 5, 7, false );
deletion_assert( is_array( $cancelled ) && true === $cancelled['deleted'] && 5 === $cancelled['file_id'], 'An owned staged local upload should cancel with the stable deletion response.' );
deletion_assert( isset( $db->versions[5] ) && 'pending_delete' === $db->versions[5]['readiness_status'], 'Staged local cancellation reports logical success while retaining its committed tombstone.' );
deletion_assert( ! in_array( 'free-library/temp/staged-book.epub', $storage->deleted, true ) && ! in_array( 'free-library/temp/u7-AbCdEf123456-epub-cover.jpg', $storage->deleted, true ), 'Staged local cancellation retains the managed upload and attributed temp cover.' );
deletion_assert( ! $GLOBALS['cleanup_scheduled'], 'A coordination-only cancellation does not schedule a retry loop.' );
deletion_assert( in_array( array( 'query', 'START TRANSACTION' ), $db->operations, true ) && in_array( array( 'query', 'COMMIT AND NO CHAIN NO RELEASE' ), $db->operations, true ), 'Staged cancellation must run inside a database transaction.' );

$replayed_cancel = $media->cancel_staged_upload( 5, 7, false );
deletion_assert( is_array( $replayed_cancel ) && true === $replayed_cancel['deleted'] && 5 === $replayed_cancel['file_id'], 'Cancellation of an already-deleted exact staged ID should be idempotent.' );
$attached_cancel = $media->cancel_staged_upload( 6, 7, false );
deletion_assert( is_wp_error( $attached_cancel ) && 'staged_version_attached' === $attached_cancel->get_error_code() && isset( $db->versions[6] ), 'An attached version must never be deleted through staged cancellation.' );
$foreign_cancel = $media->cancel_staged_upload( 7, 7, false );
deletion_assert( is_wp_error( $foreign_cancel ) && 'rest_forbidden_staged_version' === $foreign_cancel->get_error_code() && isset( $db->versions[7] ), 'A foreign staged version must never be deleted through staged cancellation.' );
$manager_cancel = $media->cancel_staged_upload( 7, 7, true );
deletion_assert( is_array( $manager_cancel ) && true === $manager_cancel['deleted'] && isset( $db->versions[7] ) && 'pending_delete' === $db->versions[7]['readiness_status'], 'An editor/admin may logically cancel another user’s otherwise-safe staged upload while its tombstone remains.' );
deletion_assert( ! in_array( 'free-library/temp/u8-ZyXwVu654321-epub-cover.png', $storage->deleted, true ), 'Manager cancellation retains the temp cover attributed to the staged uploader.' );
$referenced_cancel = $media->cancel_staged_upload( 9, 7, false );
deletion_assert( is_wp_error( $referenced_cancel ) && 'staged_version_referenced' === $referenced_cancel->get_error_code() && isset( $db->versions[9] ) && isset( $db->versions[10] ), 'A staged version with a surviving Library reference must never be cancelled or have ownership transferred.' );
$drive_cancel = $media->cancel_staged_upload( 8, 7, false );
deletion_assert( is_array( $drive_cancel ) && true === $drive_cancel['deleted'] && isset( $db->versions[8] ) && 'pending_delete' === $db->versions[8]['readiness_status'], 'A managed Google Drive staged upload should be durably tombstoned after logical cancellation.' );
deletion_assert( ! in_array( 'free-library/temp/u7-QwErTy987654-epub-cover.webp', $storage->deleted, true ), 'A Drive cancellation must retain its temp cover until provider cleanup can finish durably.' );
$drive = Free_Library_Google_Drive_API::instance();
$drive->authorized = true;

$drive_cleanup = $media->finalize_pending_deletions( array( 8 ) );
deletion_assert( is_wp_error( $drive_cleanup ) && 'library_media_cleanup_pending' === $drive_cleanup->get_error_code() && false === $drive_cleanup->get_error_data()['retryable'], 'A later Drive retry remains a non-retryable coordination deferral.' );
deletion_assert( isset( $db->versions[8] ) && empty( $drive->deleted ) && ! in_array( 'free-library/temp/u7-QwErTy987654-epub-cover.webp', $storage->deleted, true ), 'Drive authorization does not remove the managed object, temp preview or tombstone.' );
deletion_assert( ! $GLOBALS['cleanup_scheduled'], 'Direct Drive retries do not schedule another coordination-only event.' );

// Retire syntax-based provider-list checks only with actual cancellation refusals.
$cancel_admission_preimage = get_object_vars( $db );
$cancel_local_preimage     = $storage->deleted;
$cancel_drive_preimage     = $drive->deleted;
foreach ( array(
	array( 'url', 1, 'https://example.invalid/not-a-managed-file' ),
	array( 'media_library_id', 1, '91' ),
	array( 'unknown', 1, 'opaque-reference' ),
	array( 'local_file', 0, 'free-library/temp/unmanaged.epub' ),
	array( 'google_drive', 0, 'drive-unmanaged-91' ),
) as list( $cancel_source_type, $cancel_managed, $cancel_source_value ) ) {
	$db->versions   = array(
		91 => array(
			'id'                => 91,
			'item_id'           => 0,
			'author_id'         => 7,
			'file_type'         => 'application/epub+zip',
			'source_type'       => $cancel_source_type,
			'source_value'      => $cancel_source_value,
			'provider_managed'  => $cancel_managed,
			'source_version_id' => null,
			'source_metadata'   => null,
			'readiness_status'  => 'ready',
			'is_primary'        => 0,
		),
	);
	$db->operations = array();
	$cancel_before  = $db->versions;
	$cancel_result  = $media->cancel_staged_upload( 91, 7, false );
	deletion_assert( is_wp_error( $cancel_result ) && 'staged_source_not_cancellable' === $cancel_result->get_error_code() && array( 'status' => 409 ) === $cancel_result->get_error_data(), 'Unsupported or unmanaged source cancellation returns its exact finite refusal.' );
	deletion_assert( $cancel_before === $db->versions && ! $db->transaction_active, 'Source refusal retains the staged row and closes its owned transaction.' );
	deletion_assert( ! array_intersect( array( 'insert', 'update', 'delete' ), array_column( $db->operations, 0 ) ), 'Source refusal performs no media write.' );
	deletion_assert( $cancel_local_preimage === $storage->deleted && $cancel_drive_preimage === $drive->deleted, 'Source refusal performs no local or provider deletion.' );
}
foreach ( $cancel_admission_preimage as $cancel_property => $cancel_value ) {
	$db->$cancel_property = $cancel_value;
}

/**
 * Reset the bounded synthetic tree and callback fault controls.
 *
 * @param object $db Synthetic database.
 * @param int    $root_id Root identity.
 * @param array  $child_ids Synthetic child identities.
 * @return void
 */
function media_test_prepare_item_tree( $db, $root_id, array $child_ids = array() ) {
	$db->reading_progress                            = array();
	$db->reading_annotations                         = array();
	$db->versions                                    = array();
	$db->fail_commit                                 = false;
	$db->control_failures                            = array();
	$db->lookup_failure                              = '';
	$db->item_lock_lookup_failure                    = '';
	$db->children_lookup_failure                     = '';
	$db->preflight_item_failure                      = '';
	$db->preflight_children_failure                  = '';
	$db->preflight_versions_failure                  = '';
	$db->preflight_missing_item_ids                  = array();
	$db->preflight_children                          = array();
	$db->current_children                            = array();
	$db->advisory_acquire_failures                   = array();
	$db->advisory_release_failures                   = array();
	$db->held_advisory_locks                         = array();
	$db->lookup_last_error_before                    = array();
	$db->shared_access_grants                        = array();
	$db->tombstone_stage_failure                     = false;
	$db->transaction_active                          = false;
	$db->transaction_probe_unknown                   = false;
	$db->operations                                  = array();
	$GLOBALS['deletion_schema_ready']                = true;
	$GLOBALS['deletion_writable_calls']              = array();
	$GLOBALS['deletion_writable_failures']           = array();
	$GLOBALS['deletion_seed_last_error_on_writable'] = false;
	$db->items                                       = array(
		$root_id => array(
			'id'              => $root_id,
			'parent_id'       => 0,
			'thumbnail_id'    => 0,
			'og_thumbnail_id' => 0,
			'lms_mode'        => '',
			'extra_data'      => '',
		),
	);
	foreach ( $child_ids as $child_id ) {
		$db->items[ $child_id ] = array(
			'id'              => $child_id,
			'parent_id'       => $root_id,
			'thumbnail_id'    => 0,
			'og_thumbnail_id' => 0,
			'lms_mode'        => '',
			'extra_data'      => '',
		);
	}
	$GLOBALS['deleted_buddypress_activities'] = array();
	$GLOBALS['deleted_buddypress_calls']      = array();
	$GLOBALS['bp_activity_delete_mode']       = 'true';
	$GLOBALS['deletion_activity_absent']      = array();
	$GLOBALS['deletion_cache_throw']          = false;
	$GLOBALS['deletion_queue_throw_id']       = null;
	$GLOBALS['deletion_queue_result']         = true;
	$GLOBALS['deletion_generated_throw']      = false;
	$GLOBALS['deletion_media_throw']          = false;
	$GLOBALS['deletion_media_result']         = true;
}

$item_write_reflection = new ReflectionClass( 'Free_Library_Item_Write_Service' );
$item_write_service = $item_write_reflection->newInstanceWithoutConstructor();
$item_write_media_property = $item_write_reflection->getProperty( 'media_service' );
$item_write_media = new FL_Item_Deletion_Media_Service();
$item_write_media->set_operations( $db->operations );
$item_write_media_property->setValue( $item_write_service, $item_write_media );

// Exercise the real shared helper, including sorted nonwaiting admission and
// its reentrant reference counts. The fake records SQL and lifecycle ordering;
// actual cross-session exclusion requires the separate native test protocol.
function deletion_storage_operations( $db, $kind ) {
    return array_values( array_filter( $db->operations, static function ( $operation ) use ( $kind ) { return $kind === $operation[0]; } ) );
}
function deletion_assert_storage_released( $db, array $ids, $control ) {
    $releases = deletion_storage_operations( $db, 'storage_lock_release' );
    deletion_assert( array_reverse( $ids ) === array_column( $releases, 1 ), 'Every admitted storage lock releases exactly once in reverse order.' );
    $control_at = array_search( [ 'query', $control ], $db->operations, true );
    foreach ( $releases as $release ) {
        deletion_assert( $control_at < array_search( $release, $db->operations, true ), 'Storage locks remain held through the final transaction control.' );
    }
    deletion_assert( [] === $db->held_advisory_locks, 'Successful releases leave no fixture storage lock held.' );
}
media_test_prepare_item_tree( $db, 85, [ 89, 83 ] );
deletion_assert( true === $item_write_service->delete_item( 85 ), 'Sorted subtree admission succeeds.' );
$storage_acquisitions = deletion_storage_operations( $db, 'storage_lock_acquire' );
deletion_assert( [ [ 'storage_lock_acquire', 83, 0, false ], [ 'storage_lock_acquire', 85, 0, false ], [ 'storage_lock_acquire', 89, 0, false ] ] === $storage_acquisitions, 'The complete admitted tree uses sorted GET_LOCK calls with timeout zero before START.' );
$storage_start = array_search( [ 'query', 'START TRANSACTION' ], $db->operations, true );
deletion_assert( array_search( $storage_acquisitions[2], $db->operations, true ) < $storage_start, 'All advisory admission completes before any owned transaction.' );
deletion_assert_storage_released( $db, [83,85,89], 'COMMIT AND NO CHAIN NO RELEASE' );
$last_release = array_search( [ 'storage_lock_release', 83, false ], $db->operations, true );
foreach ( $db->operations as $index => $operation ) {
    if ( in_array( $operation[0], [ 'cache_bump', 'bp_activity_delete', 'periodical_queue', 'cover_cleanup', 'media_finalize' ], true ) ) deletion_assert( $last_release < $index, 'All storage releases precede every post-commit followup.' );
}
media_test_prepare_item_tree( $db, 85, [ 89, 83 ] );
$db->shared_access_grants = array(
    83 => array( 73 ),
    85 => array( 71, 72 ),
    89 => array( 74, 75 ),
);
$db->reading_progress = array(
    array( 'id' => 1, 'user_id' => 7, 'item_id' => 85 ),
    array( 'id' => 2, 'user_id' => 7, 'item_id' => 83 ),
    array( 'id' => 3, 'user_id' => 8, 'item_id' => 89 ),
    array( 'id' => 4, 'user_id' => 7, 'item_id' => 999 ),
);
$db->reading_annotations = array(
    array( 'id' => 1, 'user_id' => 7, 'item_id' => 85 ),
    array( 'id' => 2, 'user_id' => 7, 'item_id' => 83 ),
    array( 'id' => 3, 'user_id' => 8, 'item_id' => 89 ),
    array( 'id' => 4, 'user_id' => 7, 'item_id' => 999 ),
);
deletion_assert( true === $item_write_service->delete_item( 85 ), 'Item tree with reading rows deletes.' );
deletion_assert( [ 4 ] === array_column( $db->reading_progress, 'id' ) && [ 4 ] === array_column( $db->reading_annotations, 'id' ), 'Item deletion removes reading progress and annotations for the item and its children and nothing else.' );
$reading_delete_ids = static function ( $kind ) use ( $db ) {
    $ids = array_column( deletion_storage_operations( $db, $kind ), 1 );
    sort( $ids, SORT_NUMERIC );
    return $ids;
};
deletion_assert( [ 83, 85, 89 ] === $reading_delete_ids( 'delete_reading_progress' ) && [ 83, 85, 89 ] === $reading_delete_ids( 'delete_reading_annotations' ), 'Reading-row deletes run once per deleted item.' );
foreach ( array_merge( deletion_storage_operations( $db, 'delete_reading_progress' ), deletion_storage_operations( $db, 'delete_reading_annotations' ) ) as $reading_operation ) {
    deletion_assert( true === $reading_operation[2], 'Reading-row deletes run inside the owned item-deletion transaction.' );
}
// Localization rows precede their versions, as in the localization writers'
// own lock order, so a concurrent translation write waits instead of deadlocking.
$dependent_deletes = deletion_storage_operations( $db, 'delete_dependent' );
$expected_dependents = array();
foreach ( array_column( deletion_storage_operations( $db, 'delete_item' ), 1 ) as $deleted_item ) {
    foreach ( [ 'item_localizations', 'item_localization_versions', 'item_localization_suggestions' ] as $dependent_table ) {
        $expected_dependents[] = [ 'delete_dependent', $dependent_table, [ 'item_id' => $deleted_item ], true ];
    }
    $expected_dependents[] = [ 'delete_dependent', 'shared_access', [ 'entity_type' => 'item', 'entity_id' => $deleted_item ], true ];
}
deletion_assert( 12 === count( $expected_dependents ) && $expected_dependents === $dependent_deletes, 'Each deleted item removes its localizations before their versions and suggestions, then its item grants, inside the owned transaction.' );
foreach ( $dependent_deletes as $dependent_index => $dependent_delete ) {
    $item_delete_at = array_search( [ 'delete_item', $dependent_delete[2]['item_id'] ?? $dependent_delete[2]['entity_id'] ], $db->operations, true );
    deletion_assert( false !== $item_delete_at && $item_delete_at < array_search( $dependent_delete, $db->operations, true ), 'Dependent rows are deleted only after their locked item row.' );
}
// The sharing outbox is keyed by grant incarnation, so it is cleared before
// the grants, inside the same transaction, and for no unrelated item.
$notification_deletes = deletion_storage_operations( $db, 'delete_share_notifications' );
deletion_assert(
	array(
		array( 'delete_share_notifications', array( 73 ), true ),
		array( 'delete_share_notifications', array( 74, 75 ), true ),
		array( 'delete_share_notifications', array( 71, 72 ), true ),
	) === $notification_deletes,
	'Each deleted item removes its sharing outbox rows by exact grant incarnation inside the owned transaction.'
);
foreach ( $db->shared_access_grants as $grant_item => $grant_ids ) {
	$notification_at = array_search( array( 'delete_share_notifications', $grant_ids, true ), $db->operations, true );
	$grant_at        = array_search( array( 'delete_dependent', 'shared_access', array( 'entity_type' => 'item', 'entity_id' => $grant_item ), true ), $db->operations, true );
	deletion_assert( false !== $notification_at && false !== $grant_at && $notification_at < $grant_at, 'The sharing outbox rows are deleted before the grants that name them.' );
}
foreach ( [ 'busy', 'error', 'throw' ] as $failure ) {
    media_test_prepare_item_tree( $db, 85, [ 89, 83 ] );
    $db->advisory_acquire_failures[85] = $failure;
    $caught = null;
    try { $result = $item_write_service->delete_item( 85 ); } catch ( Throwable $error ) { $caught = $error; }
    deletion_assert( 'throw' === $failure ? $caught instanceof RuntimeException : ( is_wp_error( $result ) && 'free_library_item_storage_busy' === $result->get_error_code() && 85 === $result->get_error_data()['item_id'] ), 'Failed advisory admission preserves the helper error or exception.' );
    deletion_assert( [ [ 'storage_lock_release', 83, false ] ] === deletion_storage_operations( $db, 'storage_lock_release' ) && [] === $db->held_advisory_locks, 'Failed advisory admission releases its acquired prefix.' );
    deletion_assert( [] === array_values( array_filter( $db->operations, static function ( $operation ) { return ( 'query' === $operation[0] && 'START TRANSACTION' === $operation[1] ) || in_array( $operation[0], [ 'media_stage', 'delete_item', 'media_finalize' ], true ); } ) ), 'Busy, unavailable or throwing storage admission cannot start, stage or finalize.' );
}
foreach ( [ 'item', 'children', 'versions' ] as $scope ) {
    foreach ( [ 'false', 'last_error', 'throw', 'malformed', 'invalid_id', 'null' ] as $failure ) {
        if ( 'item' === $scope && in_array( $failure, [ 'invalid_id', 'null' ], true ) ) continue;
        media_test_prepare_item_tree( $db, 85 );
        $property = 'preflight_' . $scope . '_failure';
        $db->$property = $failure;
        $caught = null;
        try { $result = $item_write_service->delete_item( 85 ); } catch ( Throwable $error ) { $caught = $error; }
        deletion_assert( null === $caught && is_wp_error( $result ) && ( 'versions' === $scope ? 'library_item_delete_preflight_failed' : 'library_item_delete_lookup_failed' ) === $result->get_error_code() && 503 === $result->get_error_data()['status'], 'Every unavailable or malformed preflight read fails closed with its bounded error.' );
        deletion_assert( [] === deletion_storage_operations( $db, 'storage_lock_acquire' ) && isset( $db->items[85] ), 'Failed preflight never acquires advisory locks or changes rows.' );
    }
}
media_test_prepare_item_tree( $db, 85 );
$GLOBALS['deletion_schema_ready'] = false;
$schema_result = $item_write_service->delete_item( 85 );
deletion_assert( is_wp_error( $schema_result ) && 'free_library_migration_required' === $schema_result->get_error_code() && [] === deletion_storage_operations( $db, 'storage_lock_acquire' ), 'The root schema gate precedes all storage admission.' );
media_test_prepare_item_tree( $db, 85 );
$db->preflight_item_failure = 'missing';
deletion_assert( false === $item_write_service->delete_item( 85 ) && [] === deletion_storage_operations( $db, 'storage_lock_acquire' ), 'A clean absent preflight root retains false before admission.' );
media_test_prepare_item_tree( $db, 85, [83] );
$db->preflight_missing_item_ids = [83];
$preflight_missing_child = $item_write_service->delete_item( 85 );
deletion_assert( is_wp_error( $preflight_missing_child ) && 'library_item_tree_changed' === $preflight_missing_child->get_error_code() && 409 === $preflight_missing_child->get_error_data()['status'] && [] === deletion_storage_operations( $db, 'storage_lock_acquire' ), 'A clean absent preflight descendant retains the existing tree conflict before admission.' );
foreach ( [ false, new WP_Error( 'preflight_read_only', 'Read only.' ) ] as $writable_result ) {
    media_test_prepare_item_tree( $db, 85 );
    $GLOBALS['deletion_writable_failures'] = [ $writable_result ];
    deletion_assert( $writable_result === $item_write_service->delete_item( 85 ) && [] === deletion_storage_operations( $db, 'storage_lock_acquire' ), 'Only an exact writable preflight success permits storage admission.' );
}
media_test_prepare_item_tree( $db, 85, [83] );
$db->preflight_children[85] = ['83',83];
deletion_assert( true === $item_write_service->delete_item( 85 ) && [83,85] === array_column( deletion_storage_operations( $db, 'storage_lock_acquire' ), 1 ), 'Native decimal-string child IDs normalize to a sorted unique admitted tree.' );
media_test_prepare_item_tree( $db, 85, [83] );
$db->items[85]['parent_id'] = 83;
$cycle_result = $item_write_service->delete_item( 85 );
deletion_assert( is_wp_error( $cycle_result ) && 'library_item_cycle_detected' === $cycle_result->get_error_code() && 409 === $cycle_result->get_error_data()['status'], 'An admitted cycle retains the existing hierarchy-cycle conflict.' );
deletion_assert_storage_released( $db, [83,85], 'ROLLBACK AND NO CHAIN NO RELEASE' );
foreach ( [ false, new WP_Error( 'preflight_blocked', 'Blocked.' ) ] as $preflight_result ) {
    media_test_prepare_item_tree( $db, 85 );
    $item_write_media->preflight_result = $preflight_result;
    deletion_assert( $preflight_result === $item_write_service->delete_item( 85 ) && [] === deletion_storage_operations( $db, 'storage_lock_acquire' ), 'Reference preflight false/error precedes admission and preserves its result.' );
}
$item_write_media->preflight_result = true;
foreach ( [ 'growth', 'shrink' ] as $drift ) {
    media_test_prepare_item_tree( $db, 85, [83,89] );
    $db->current_children[85] = 'growth' === $drift ? [83,89,90] : [83];
    $before_items = $db->items;
    $result = $item_write_service->delete_item( 85 );
    deletion_assert( is_wp_error( $result ) && 'library_item_tree_changed' === $result->get_error_code() && 409 === $result->get_error_data()['status'] && 'The item hierarchy changed during deletion. Please retry.' === $result->get_error_message(), 'Current tree growth and shrink refuse with the exact retry error.' );
    deletion_assert( $before_items === $db->items && ! $db->transaction_active && [] === deletion_storage_operations( $db, 'media_finalize' ), 'Tree drift rolls back owned changes and skips physical finalization.' );
    deletion_assert_storage_released( $db, [83,85,89], 'ROLLBACK AND NO CHAIN NO RELEASE' );
    deletion_assert( [] === array_values( array_filter( $db->operations, static function ( $operation ) { return ( 'item_row_lookup' === $operation[0] && false !== strpos( $operation[1], 'id = 90' ) ) || ( 'media_stage' === $operation[0] && 90 === $operation[1] ); } ) ), 'A new child is refused before its row read or stage.' );
}
media_test_prepare_item_tree( $db, 85, [83] );
deletion_assert( true === Free_Library_Media_Storage_Migration::acquire_item_storage_lock( 85, 0 ), 'The caller can own the shared parent advisory.' );
$db->operations = [];
deletion_assert( true === $item_write_service->delete_item( 85 ) && isset( $db->held_advisory_locks[85] ), 'Deletion preserves a caller-owned reentrant parent advisory.' );
deletion_assert( [ [ 'storage_lock_release', 83, false ] ] === deletion_storage_operations( $db, 'storage_lock_release' ), 'Reentrant parent release decrements only the delete admission reference.' );
Free_Library_Media_Storage_Migration::release_item_storage_lock( 85 );
deletion_assert( [] === $db->held_advisory_locks, 'The final caller release drops the parent advisory exactly once.' );

// A release exception must not mask the original outcome or skip another
// release. The fixture deliberately retains the failed database lock; the
// shared helper exposes no SQL-release result, so success is not claimed.
foreach ( [ 'success', 'stage_error', 'stage_throw', 'busy_prefix' ] as $release_case ) {
    media_test_prepare_item_tree( $db, 85, [83,89] );
    $original_stage_error = new WP_Error( 'release_stage_failed', 'Stage blocked.' );
    $item_write_media->staging_result = 'stage_error' === $release_case ? $original_stage_error : ( 'stage_throw' === $release_case ? 'throw' : null );
    $failed_release_id = 'busy_prefix' === $release_case ? 85 : 89;
    $db->advisory_release_failures[$failed_release_id] = 'throw';
    if ( 'busy_prefix' === $release_case ) $db->advisory_acquire_failures[89] = 'busy';
    $caught = null;
    $diagnostic_file = tempnam( sys_get_temp_dir(), 'fl-delete-lock-' );
    $previous_error_log = ini_set( 'error_log', $diagnostic_file );
    try { $result = $item_write_service->delete_item( 85 ); } catch ( Throwable $error ) { $caught = $error; }
    ini_set( 'error_log', $previous_error_log );
    $release_diagnostics = file_get_contents( $diagnostic_file );
    unlink( $diagnostic_file );
    deletion_assert( 1 === substr_count( $release_diagnostics, 'Free Library item deletion storage lock release failed.' ) && false === strpos( $release_diagnostics, 'Simulated advisory release failure.' ), 'A throwing release records one generic diagnostic without the thrown detail.' );
    if ( 'success' === $release_case ) deletion_assert( true === $result, 'Release failure preserves the original successful deletion.' );
    if ( 'stage_error' === $release_case ) deletion_assert( $original_stage_error === $result, 'Release failure preserves the exact original staging error.' );
    deletion_assert( 'stage_throw' === $release_case ? ( $caught instanceof RuntimeException && 'Simulated staging failure.' === $caught->getMessage() ) : null === $caught, 'Release failure never replaces the staging exception or adds a new exception.' );
    if ( 'busy_prefix' === $release_case ) deletion_assert( is_wp_error( $result ) && 'free_library_item_storage_busy' === $result->get_error_code(), 'Prefix release failure preserves the original busy error.' );
    deletion_assert( ( 'busy_prefix' === $release_case ? [85,83] : [89,85,83] ) === array_column( deletion_storage_operations( $db, 'storage_lock_release' ), 1 ) && [$failed_release_id] === array_keys( $db->held_advisory_locks ), 'One throwing release does not skip the remaining reverse-order release attempts or claim the failed SQL lock released.' );
}
$item_write_media->staging_result            = null;
$item_write_media->staging_result_override   = false;
$item_write_media->attachment_staging_result = array();

// The real writer must preserve descendant-first IDs and the exact post-commit
// order. Fake rollback snapshots exercise caller control flow; native database
// rollback and session semantics require separate integration evidence.
media_test_prepare_item_tree( $db, 10, [ 11, 12 ] );
$item_delete_result = $item_write_service->delete_item( 10 );
deletion_assert( true === $item_delete_result, 'Deleting an item tree should succeed when the transaction commits.' );
$current_item_reads = array_values( array_filter( $db->operations, static function ( $operation ) {
    return 'item_row_lookup' === $operation[0] && false !== strpos( $operation[1], 'SELECT *' );
} ) );
deletion_assert( 3 === count( $current_item_reads ) && 3 === count( array_filter( $current_item_reads, static function ( $operation ) {
    return true === $operation[2] && false !== strpos( $operation[1], 'FOR UPDATE' );
} ) ), 'Each current root/child row is read under the active deletion transaction lock.' );
$current_child_reads = array_values( array_filter( $db->operations, static function ( $operation ) {
    return 'lookup' === $operation[0] && true === $operation[2] && false !== strpos( $operation[1], 'wp_free_library_items' ) && false !== strpos( $operation[1], 'parent_id' );
} ) );
deletion_assert( 3 === count( $current_child_reads ) && 3 === count( array_filter( $current_child_reads, static function ( $operation ) {
    return true === $operation[2] && false !== strpos( $operation[1], 'ORDER BY id ASC FOR UPDATE' );
} ) ), 'Each current child set is read in stable order under the active deletion transaction lock.' );
deletion_assert( [ 11, 12, 10 ] === $GLOBALS['deleted_buddypress_activities'], 'Activity cleanup must retain descendant-first child IDs followed by the root.' );
deletion_assert(
    [
        [ 'component' => 'free_library', 'item_id' => 11 ],
        [ 'component' => 'free_library', 'item_id' => 12 ],
        [ 'component' => 'free_library', 'item_id' => 10 ],
    ] === $GLOBALS['deleted_buddypress_calls'],
    'Deleted-item activity cleanup must forward exact component and item_id criteria for every tree row.'
);

$item_commit_index = null;
$item_cache_index = null;
$first_activity_cleanup_index = null;
$media_finalize_index = null;
foreach ( $db->operations as $index => $operation ) {
    if ( 'query' === $operation[0] && 'COMMIT AND NO CHAIN NO RELEASE' === $operation[1] ) $item_commit_index = $index;
    if ( 'cache_bump' === $operation[0] ) $item_cache_index = $index;
    if ( 'bp_activity_delete' === $operation[0] && null === $first_activity_cleanup_index ) $first_activity_cleanup_index = $index;
    if ( 'media_finalize' === $operation[0] ) $media_finalize_index = $index;
}
deletion_assert( null !== $item_commit_index && null !== $item_cache_index && null !== $first_activity_cleanup_index && null !== $media_finalize_index, 'The real writer harness must observe commit, cache, activity, and media lifecycle operations.' );
deletion_assert( $item_commit_index < $item_cache_index && $item_cache_index < $first_activity_cleanup_index && $first_activity_cleanup_index < $media_finalize_index, 'Post-commit cleanup must occur in commit, cache bump, activity cleanup, then media finalization order.' );
deletion_assert( [ 'media_finalize', [ 1011, 1012, 1010 ] ] === $db->operations[ $media_finalize_index ], 'Media finalization must receive the descendant-first cleanup IDs after activity cleanup.' );

// Boolean completion and empty cleanup receipts both delete the item without
// forwarding any cleanup IDs to the post-commit finalizer.
foreach (
	array(
		'A true completion acknowledgement' => true,
		'An empty cleanup ID list'          => array(),
	) as $acknowledgement_description => $media_acknowledgement
) {
	media_test_prepare_item_tree( $db, 90 );
	$item_write_media->staging_result            = $media_acknowledgement;
	$item_write_media->attachment_staging_result = array();
	$item_result                                 = $item_write_service->delete_item( 90 );
	deletion_assert( true === $item_result && array() === $db->items, "{$acknowledgement_description} commits the item deletion." );
	deletion_assert( array( array( 'delete_item', 90 ) ) === deletion_storage_operations( $db, 'delete_item' ), "{$acknowledgement_description} reaches the primary row deletion once." );
	deletion_assert( array() === deletion_storage_operations( $db, 'media_finalize' ), "{$acknowledgement_description} makes no media finalizer call." );
	deletion_assert_storage_released( $db, array( 90 ), 'COMMIT AND NO CHAIN NO RELEASE' );
}
$item_write_media->staging_result = null;

// Invalid override results refuse before the primary row deletion and roll back.
foreach ( array( array( true ), null ) as $invalid_media_result ) {
	media_test_prepare_item_tree( $db, 91 );
	$item_write_media->staging_result            = $invalid_media_result;
	$item_write_media->staging_result_override   = null === $invalid_media_result;
	$item_write_media->attachment_staging_result = array();
	$item_result                                 = $item_write_service->delete_item( 91 );
	deletion_assert(
		is_wp_error( $item_result ) && 'library_item_delete_cleanup_invalid' === $item_result->get_error_code() && array( 'status' => 500 ) === $item_result->get_error_data(),
		'An invalid media cleanup result returns the finite cleanup refusal.'
	);
	deletion_assert( isset( $db->items[91] ) && array() === deletion_storage_operations( $db, 'delete_item' ), 'An invalid media cleanup result precedes primary row deletion.' );
	deletion_assert( in_array( array( 'query', 'ROLLBACK AND NO CHAIN NO RELEASE' ), $db->operations, true ) && array() === deletion_storage_operations( $db, 'media_finalize' ), 'An invalid media cleanup result rolls back without finalizing media.' );
	deletion_assert_storage_released( $db, array( 91 ), 'ROLLBACK AND NO CHAIN NO RELEASE' );
}
$item_write_media->staging_result          = null;
$item_write_media->staging_result_override = false;

media_test_prepare_item_tree( $db, 92 );
$item_write_media->staging_result            = null;
$item_write_media->attachment_staging_result = true;
$item_result                                 = $item_write_service->delete_item( 92 );
deletion_assert(
	is_wp_error( $item_result ) && 'library_item_delete_cleanup_invalid' === $item_result->get_error_code() && array( 'status' => 500 ) === $item_result->get_error_data(),
	'A malformed managed-attachment staging result returns the finite cleanup refusal.'
);
deletion_assert( isset( $db->items[92] ) && array() === deletion_storage_operations( $db, 'delete_item' ), 'A malformed attachment staging result precedes primary row deletion.' );
deletion_assert( in_array( array( 'query', 'ROLLBACK AND NO CHAIN NO RELEASE' ), $db->operations, true ) && array() === deletion_storage_operations( $db, 'media_finalize' ), 'A malformed attachment staging result rolls back without finalizing media.' );
deletion_assert_storage_released( $db, array( 92 ), 'ROLLBACK AND NO CHAIN NO RELEASE' );
$item_write_media->attachment_staging_result = array();

// The real checked adapter accepts boolean deletion only with current absence.
foreach ( array( 'false', 'zero', 'null', 'wp_error' ) as $activity_result_mode ) {
	media_test_prepare_item_tree( $db, 30, array( 31 ) );
	$GLOBALS['bp_activity_delete_mode'] = $activity_result_mode;
	$item_result                        = $item_write_service->delete_item( 30 );
	if ( 'false' === $activity_result_mode ) {
		deletion_assert( true === $item_result, 'A boolean false host result with proved absence retains successful deletion.' );
	} else {
		deletion_assert(
			is_wp_error( $item_result ) && 'item_activity_cleanup_failed' === $item_result->get_error_code() && array(
				'status'            => 500,
				'item_id'           => 30,
				'catalogue_deleted' => true,
				'activity_item_ids' => array( 31, 30 ),
			) === $item_result->get_error_data(),
			'Malformed host deletion results retain the exact required activity error.'
		);
	}
	deletion_assert( array( 31, 30 ) === $GLOBALS['deleted_buddypress_activities'], "A {$activity_result_mode} result must not skip later cleanup IDs." );
	deletion_assert( array( array( 'media_finalize', array( 1031, 1030 ) ) ) === deletion_storage_operations( $db, 'media_finalize' ), "A {$activity_result_mode} result must not skip media finalization." );
}

// Throwing host cleanup is a required finite error after commit, with every
// descendant and optional finalizer still attempted.
media_test_prepare_item_tree( $db, 40, array( 41, 42 ) );
$GLOBALS['bp_activity_delete_mode'] = 'exception_after_1';
$item_result                        = $item_write_service->delete_item( 40 );
deletion_assert(
	is_wp_error( $item_result ) && 'item_activity_cleanup_failed' === $item_result->get_error_code() && 'Items were deleted, but public activity removal could not be verified.' === $item_result->get_error_message() && array(
		'status'            => 500,
		'item_id'           => 40,
		'catalogue_deleted' => true,
		'activity_item_ids' => array( 42, 40 ),
	) === $item_result->get_error_data(),
	'A deleted-item host exception retains exact failed IDs in the finite committed activity error.'
);
deletion_assert( array( 41, 42, 40 ) === $GLOBALS['deleted_buddypress_activities'], 'A failed host cleanup does not skip the remaining root identity.' );
deletion_assert( false !== array_search( array( 'query', 'COMMIT AND NO CHAIN NO RELEASE' ), $db->operations, true ) && false === array_search( array( 'query', 'ROLLBACK AND NO CHAIN NO RELEASE' ), $db->operations, true ), 'A postcommit activity failure never rolls back committed work.' );
deletion_assert( array( array( 'media_finalize', array( 1041, 1042, 1040 ) ) ) === deletion_storage_operations( $db, 'media_finalize' ), 'Activity failure still reaches media finalization.' );
deletion_assert_storage_released( $db, array( 40, 41, 42 ), 'COMMIT AND NO CHAIN NO RELEASE' );

// Synthetic admitted/current rows expose two surviving parent references. This
// fixed input tests the independent callback loop, not hierarchy repair.
foreach ( array( 'queue', 'queue-error', 'generated', 'media', 'media-error', 'activity-media', 'cache', 'activity-cache' ) as $followup_case ) {
	media_test_prepare_item_tree( $db, 60, array( 61, 62 ) );
	$db->items[60]['parent_id']           = 100;
	$db->items[61]['parent_id']           = 101;
	$db->preflight_children[60]           = array( 61, 62 );
	$db->current_children[60]             = array( 61, 62 );
	$GLOBALS['deletion_queue_throw_id']   = 'queue' === $followup_case ? 100 : null;
	$GLOBALS['deletion_queue_result']     = 'queue-error' === $followup_case ? new WP_Error( 'queue_deferred', 'Sensitive queue details.' ) : true;
	$GLOBALS['deletion_generated_throw']  = 'generated' === $followup_case;
	$GLOBALS['deletion_media_throw']      = in_array( $followup_case, array( 'media', 'activity-media' ), true );
	$GLOBALS['deletion_media_result']     = 'media-error' === $followup_case ? new WP_Error( 'media_deferred', 'Sensitive media details.' ) : true;
	$GLOBALS['deletion_cache_throw']      = in_array( $followup_case, array( 'cache', 'activity-cache' ), true );
	$activity_failed                      = in_array( $followup_case, array( 'activity-media', 'activity-cache' ), true );
	$GLOBALS['bp_activity_delete_mode']   = $activity_failed ? 'exception_after_1' : 'true';
	$item_result                          = $item_write_service->delete_item( 60 );
	deletion_assert( array() === $db->items && false === $db->transaction_active && array( 61, 62, 60 ) === $GLOBALS['deleted_buddypress_activities'] && array( 100, 101 ) === array_column( deletion_storage_operations( $db, 'periodical_queue' ), 1 ) && 1 === count( deletion_storage_operations( $db, 'cover_cleanup' ) ) && array( array( 'media_finalize', array( 1061, 1062, 1060 ) ) ) === deletion_storage_operations( $db, 'media_finalize' ), $followup_case . ' preserves committed rows and attempts all descendants/parents/generated/media callbacks' );
	$events = array_values(
		array_filter(
			$db->operations,
			static function ( $operation ) {
				return in_array( $operation[0], array( 'cache_bump', 'bp_activity_delete', 'periodical_queue', 'cover_cleanup', 'media_finalize' ), true );
			}
		)
	);
	deletion_assert( array( 'cache_bump', 'bp_activity_delete', 'bp_activity_delete', 'bp_activity_delete', 'periodical_queue', 'periodical_queue', 'cover_cleanup', 'media_finalize' ) === array_column( $events, 0 ), $followup_case . ' preserves postcommit callback order despite faults' );
	deletion_assert( false === array_search( array( 'query', 'ROLLBACK AND NO CHAIN NO RELEASE' ), $db->operations, true ), $followup_case . ' optional postcommit failure never invokes rollback' );
	if ( $activity_failed ) {
		$expected = array(
			'status'            => 500,
			'item_id'           => 60,
			'catalogue_deleted' => true,
			'activity_item_ids' => array( 62, 60 ),
		);
		if ( 'activity-cache' === $followup_case ) {
			$expected['cache_invalidation'] = 'unverified';
		}
		deletion_assert( is_wp_error( $item_result ) && 'item_activity_cleanup_failed' === $item_result->get_error_code() && $expected === $item_result->get_error_data(), $followup_case . ' preserves required activity error and appends only cache uncertainty' );
	} elseif ( 'cache' === $followup_case ) {
		deletion_assert(
			is_wp_error( $item_result ) && 'item_cache_invalidation_failed' === $item_result->get_error_code() && 'Public cache invalidation could not be completed.' === $item_result->get_error_message() && array(
				'status'             => 500,
				'item_id'            => 60,
				'catalogue_deleted'  => true,
				'cache_invalidation' => 'unverified',
			) === $item_result->get_error_data(),
			'Cache-only deletion failure returns exact finite committed uncertainty.'
		);
	} else {
		deletion_assert( true === $item_result, $followup_case . ' optional failure retains committed success' );
	}
	deletion_assert_storage_released( $db, array( 60, 61, 62 ), 'COMMIT AND NO CHAIN NO RELEASE' );
}

// A failed transaction commit must retain the writer error shape and skip all
// post-commit host/media operations.
media_test_prepare_item_tree( $db, 20, [ 21 ] );
$db->fail_commit = true;
$item_delete_failure = $item_write_service->delete_item( 20 );
deletion_assert( is_wp_error( $item_delete_failure ) && 'rest_item_delete_commit_failed' === $item_delete_failure->get_error_code(), 'A failed item deletion commit must preserve its existing error semantics.' );
deletion_assert( [] === $GLOBALS['deleted_buddypress_activities'], 'A failed item deletion commit must not clean up BuddyPress activity.' );
deletion_assert( in_array( [ 'query', 'ROLLBACK AND NO CHAIN NO RELEASE' ], $db->operations, true ), 'A failed item deletion commit must roll back the transaction.' );
deletion_assert( [] === array_values( array_filter( $db->operations, static function ( $operation ) { return 'media_finalize' === $operation[0]; } ) ), 'A failed item deletion commit must skip media finalization.' );

// Independently committed internal child calls retain their own cache/activity
// follow-ups and owned transaction before media finalization.
media_test_prepare_item_tree( $db, 50 );
$item_child_result = $item_write_service->delete_item( 50, true );
deletion_assert( true === $item_child_result, 'An internal child deletion should retain its result semantics.' );
deletion_assert( array( 50 ) === $GLOBALS['deleted_buddypress_activities'], 'An independently committed child deletion cleans up its exact activity identity.' );
deletion_assert( in_array( array( 'cache_bump' ), $db->operations, true ) && in_array( array( 'query', 'COMMIT AND NO CHAIN NO RELEASE' ), $db->operations, true ), 'An independently committed child deletion invalidates cache after its owned transaction.' );

// Ownership covers both historical root and internal child entry paths.
function deletion_controls( $db ) {
    return array_values( array_filter( $db->operations, static function( $op ) {
        return 'query' === $op[0] && ( 'START TRANSACTION' === $op[1] || str_starts_with( $op[1], 'COMMIT' ) || str_starts_with( $op[1], 'ROLLBACK' ) );
    } ) );
}
foreach ( [ false, true ] as $is_child ) {
    foreach ( [ 'active', 'unknown' ] as $guard_mode ) {
        media_test_prepare_item_tree( $db, 70 );
        $db->transaction_active = 'active' === $guard_mode;
        $db->transaction_probe_unknown = 'unknown' === $guard_mode;
        $before_items = $db->items;
        $result = $item_write_service->delete_item( 70, $is_child );
        deletion_assert( is_wp_error( $result ) && 'rest_item_delete_transaction_failed' === $result->get_error_code() && 500 === $result->get_error_data()['status'], 'Root and child item deletion refuse active/unknown caller transactions.' );
        deletion_assert( [] === deletion_controls( $db ) && $before_items === $db->items && ( 'active' === $guard_mode ) === $db->transaction_active, 'Item refusal preserves caller sentinel and transaction state without controls or row mutation.' );
        deletion_assert( [] === array_values( array_filter( $db->operations, static function( $op ) { return 'query' !== $op[0]; } ) ), 'Item ownership refusal precedes preflight and all mutation/followups.' );
    }
    foreach ( [ 'start', 'commit' ] as $control ) {
        foreach ( [ 'false', 'last_error', 'throw' ] as $failure ) {
            media_test_prepare_item_tree( $db, 70 );
            $db->control_failures[$control] = $failure;
            $result = $item_write_service->delete_item( 70, $is_child );
            deletion_assert( is_wp_error( $result ) && ( 'start' === $control ? 'rest_item_delete_transaction_failed' : 'rest_item_delete_commit_failed' ) === $result->get_error_code(), 'Item false/error/throw transaction controls preserve established errors on both paths.' );
            $controls = deletion_controls( $db );
            deletion_assert( ( 'start' === $control ? 1 : 3 ) === count( $controls ) && ! $db->transaction_active && isset( $db->items[70] ), 'Item control failure cannot clean up or retain staged row loss after successful rollback.' );
            deletion_assert( [] === array_values( array_filter( $db->operations, static function( $op ) { return in_array( $op[0], [ 'cache_bump', 'bp_activity_delete', 'media_finalize', 'periodical_queue', 'cover_cleanup' ], true ); } ) ), 'Item control failure skips every followup.' );
            deletion_assert_storage_released( $db, [70], 'start' === $control ? 'START TRANSACTION' : 'ROLLBACK AND NO CHAIN NO RELEASE' );
        }
    }
    foreach ( [ false, new WP_Error( 'stage_failed', 'Blocked.' ), 'throw' ] as $staging_failure ) {
        media_test_prepare_item_tree( $db, 70 );
        $item_write_media->staging_result = $staging_failure;
        $caught = null;
        try { $result = $item_write_service->delete_item( 70, $is_child ); } catch ( Throwable $error ) { $caught = $error; }
        deletion_assert( ( 'throw' === $staging_failure ? $caught instanceof RuntimeException : $result === $staging_failure ) && 2 === count( deletion_controls( $db ) ) && ! $db->transaction_active, 'Item staging false/error/throw attempts owned rollback and preserves its original outcome.' );
        deletion_assert_storage_released( $db, [70], 'ROLLBACK AND NO CHAIN NO RELEASE' );
    }
	$item_write_media->staging_result            = null;
	$item_write_media->staging_result_override   = false;
	$item_write_media->attachment_staging_result = array();
    media_test_prepare_item_tree( $db, 70 );
    $db->items[70]['parent_id'] = 99;
    deletion_assert( true === $item_write_service->delete_item( 70, $is_child ), 'Root/child item deletion succeeds from idle.' );
    $commit_at = array_search( [ 'query', 'COMMIT AND NO CHAIN NO RELEASE' ], $db->operations, true );
    $finalize_at = array_search( [ 'media_finalize', [1070] ], $db->operations, true );
    deletion_assert( false !== $commit_at && false !== $finalize_at && $commit_at < $finalize_at && in_array( [ 'media_stage', 70, true ], $db->operations, true ), 'Root/child staging runs active and commits before physical cleanup.' );
    $queue_at = array_search( [ 'periodical_queue', 99, 'issue_deleted', false ], $db->operations, true );
    $cover_at = array_search( [ 'cover_cleanup', [70], false ], $db->operations, true );
    deletion_assert( false !== $queue_at && false !== $cover_at && $commit_at < $queue_at && $queue_at < $cover_at && $cover_at < $finalize_at, 'Root/child periodical followups retain postcommit order before media finalization.' );
}

// Preflight must pass before the current locked row gets its own writability
// decision; stale preflight permission alone cannot authorize staging.
media_test_prepare_item_tree( $db, 70 );
$current_writability_error = new WP_Error( 'library_item_read_only', 'The current item row is read-only.' );
$GLOBALS['deletion_writable_failures'] = [ true, $current_writability_error ];
$current_writability_result = $item_write_service->delete_item( 70 );
deletion_assert( $current_writability_result === $current_writability_error && 2 === count( $GLOBALS['deletion_writable_calls'] ), 'Deletion rechecks the current item after the preflight writable check.' );
deletion_assert( is_object( $GLOBALS['deletion_writable_calls'][1] ) && 70 === (int) $GLOBALS['deletion_writable_calls'][1]->id, 'The in-transaction writable recheck receives the current locked row.' );
deletion_assert( [ [ 'query', 'START TRANSACTION' ], [ 'query', 'ROLLBACK AND NO CHAIN NO RELEASE' ] ] === deletion_controls( $db ) && ! $db->transaction_active, 'A current-row writable denial rolls back the owned item transaction.' );
deletion_assert( [] === array_values( array_filter( $db->operations, static function ( $operation ) {
    return in_array( $operation[0], [ 'media_stage', 'media_finalize', 'delete_item', 'periodical_queue', 'cover_cleanup' ], true ) || ( 'lookup' === $operation[0] && true === $operation[2] && false !== strpos( $operation[1], 'parent_id' ) );
} ) ), 'A current-row writable denial occurs before child enumeration, cover/media staging, and followups.' );

foreach ( [ 'false', 'last_error', 'throw', 'malformed' ] as $failure ) {
    media_test_prepare_item_tree( $db, 70 );
    $db->item_lock_lookup_failure = $failure;
    $caught = null;
    try { $result = $item_write_service->delete_item( 70 ); } catch ( Throwable $error ) { $caught = $error; }
    deletion_assert( null === $caught && is_wp_error( $result ) && 'library_item_delete_lookup_failed' === $result->get_error_code() && 503 === $result->get_error_data()['status'] && 'The item hierarchy could not be checked before deletion.' === $result->get_error_message(), "A {$failure} current item read fails closed with the bounded hierarchy lookup error." );
    deletion_assert( [ [ 'query', 'START TRANSACTION' ], [ 'query', 'ROLLBACK AND NO CHAIN NO RELEASE' ] ] === deletion_controls( $db ) && ! $db->transaction_active && isset( $db->items[70] ), "A {$failure} current item read rolls back the owned transaction without deleting the item." );
    deletion_assert( [] === array_values( array_filter( $db->operations, static function ( $operation ) {
        return in_array( $operation[0], [ 'media_stage', 'media_finalize', 'delete_item', 'periodical_queue', 'cover_cleanup' ], true );
    } ) ), "A {$failure} current item read skips every stage and post-commit followup." );
    deletion_assert_storage_released( $db, [70], 'ROLLBACK AND NO CHAIN NO RELEASE' );
}

// A clean null still means that a row disappeared after preflight; preserve
// the existing false return so the owning delete path rolls back cleanly.
media_test_prepare_item_tree( $db, 70 );
$db->item_lock_lookup_failure = 'missing';
$missing_current_item = $item_write_service->delete_item( 70 );
deletion_assert( false === $missing_current_item && [ [ 'query', 'START TRANSACTION' ], [ 'query', 'ROLLBACK AND NO CHAIN NO RELEASE' ] ] === deletion_controls( $db ), 'A clean current-item miss preserves the false result and rolls back owned work.' );
deletion_assert_storage_released( $db, [70], 'ROLLBACK AND NO CHAIN NO RELEASE' );
deletion_assert( [] === array_values( array_filter( $db->operations, static function ( $operation ) { return in_array( $operation[0], [ 'media_stage', 'media_finalize', 'delete_item' ], true ); } ) ), 'A clean current-item miss performs no stage or finalization.' );

foreach ( [ 'false', 'last_error', 'throw', 'malformed' ] as $failure ) {
    media_test_prepare_item_tree( $db, 70 );
    $db->children_lookup_failure = $failure;
    $caught = null;
    try { $result = $item_write_service->delete_item( 70 ); } catch ( Throwable $error ) { $caught = $error; }
    deletion_assert( null === $caught && is_wp_error( $result ) && 'library_item_delete_lookup_failed' === $result->get_error_code() && 503 === $result->get_error_data()['status'], "A {$failure} current child query fails closed with the hierarchy lookup error." );
    deletion_assert( [ [ 'query', 'START TRANSACTION' ], [ 'query', 'ROLLBACK AND NO CHAIN NO RELEASE' ] ] === deletion_controls( $db ) && ! $db->transaction_active && isset( $db->items[70] ), "A {$failure} current child query rolls back before item deletion." );
    deletion_assert( [] === array_values( array_filter( $db->operations, static function ( $operation ) { return in_array( $operation[0], [ 'media_stage', 'media_finalize', 'delete_item', 'periodical_queue', 'cover_cleanup' ], true ); } ) ), "A {$failure} current child query skips media staging and all followups." );
    deletion_assert_storage_released( $db, [70], 'ROLLBACK AND NO CHAIN NO RELEASE' );
}

// Isolate this method's ownership without changing delete_versions' deferred API.
class FL_All_Media_Ownership_Service extends Free_Library_Media_Service {
    public $staging_result = [900];
    public $reference_result = true;
    public $finalize_throw = false;
    public function assert_versions_deletable( $ids, $items = [] ) {
        $GLOBALS['wpdb']->operations[] = [ 'reference_check', $GLOBALS['wpdb']->transaction_active ];
        if ( 'throw' === $this->reference_result ) throw new RuntimeException( 'Simulated reference failure.' );
        return $this->reference_result;
    }
    public function delete_versions( $ids, $item_id = 0, $defer = false ) {
        $GLOBALS['wpdb']->operations[] = [ 'all_media_stage', $GLOBALS['wpdb']->transaction_active, $defer ];
        if ( 'throw' === $this->staging_result ) throw new RuntimeException( 'Simulated all-media staging failure.' );
        return $this->staging_result;
    }
    public function finalize_pending_deletions( $ids = [] ) {
        $GLOBALS['wpdb']->operations[] = [ 'all_media_finalize', $ids, $GLOBALS['wpdb']->transaction_active ];
        if ( $this->finalize_throw ) throw new RuntimeException( 'Simulated all-media followup failure.' );
        return true;
    }
}
$all_media = ( new ReflectionClass( 'FL_All_Media_Ownership_Service' ) )->newInstanceWithoutConstructor();
foreach ( [ false, true ] as $defer ) {
    foreach ( [ 'active', 'idle', 'unknown' ] as $guard_mode ) {
        media_test_prepare_item_tree( $db, 70 );
        $db->versions = [ 900 => [ 'id' => 900, 'item_id' => 70 ] ];
        $db->transaction_active = 'active' === $guard_mode;
        $db->transaction_probe_unknown = 'unknown' === $guard_mode;
        $result = $all_media->delete_all_media_for_item( 70, $defer );
        $allowed = $defer ? 'active' === $guard_mode : 'idle' === $guard_mode;
        if ( ! $allowed ) {
            deletion_assert( is_wp_error( $result ) && 'library_media_delete_transaction_failed' === $result->get_error_code() && 500 === $result->get_error_data()['status'], 'All-media ownership/defer states fail closed.' );
            deletion_assert( [] === deletion_controls( $db ) && [] === array_values( array_filter( $db->operations, static function( $op ) { return 'query' !== $op[0]; } ) ) && ( 'active' === $guard_mode ) === $db->transaction_active, 'Refused all-media calls leave incoming work untouched before enumeration.' );
        } else {
            deletion_assert( ( $defer ? [900] : true ) === $result && $defer === $db->transaction_active, 'Owned/deferred all-media results and caller state are preserved.' );
            $lookups = array_values( array_filter( $db->operations, static function( $op ) { return 'lookup' === $op[0]; } ) );
            deletion_assert( 1 === count( $lookups ) && true === $lookups[0][2] && in_array( [ 'reference_check', true ], $db->operations, true ) && in_array( [ 'all_media_stage', true, true ], $db->operations, true ), 'Enumeration, passive references and staging run inside the required active transaction.' );
            deletion_assert( false !== strpos( $lookups[0][1], 'SELECT id FROM wp_free_library_item_versions WHERE item_id = 70 ORDER BY id ASC FOR UPDATE' ), 'All-media enumeration uses the current ordered row-locking query.' );
            deletion_assert( $defer ? [] === deletion_controls( $db ) : [ [ 'query', 'START TRANSACTION' ], [ 'query', 'COMMIT AND NO CHAIN NO RELEASE' ] ] === deletion_controls( $db ), 'Deferred all-media never controls caller transaction; owned call commits explicitly.' );
            deletion_assert( $defer ? ! in_array( [ 'all_media_finalize', [900], true ], $db->operations, true ) : in_array( [ 'all_media_finalize', [900], false ], $db->operations, true ), 'Only successfully committed ownership runs physical finalization.' );
        }
    }
}

// Clean empty sets remain successful for both transaction owners while still
// exercising the exact current ordered enumeration query.
foreach ( [ false, true ] as $defer ) {
    media_test_prepare_item_tree( $db, 70 );
    $db->transaction_active = $defer;
    $GLOBALS['deletion_seed_last_error_on_writable'] = $defer;
    $result = $all_media->delete_all_media_for_item( 70, $defer );
    deletion_assert( ( $defer ? [] : true ) === $result && $defer === $db->transaction_active, 'A clean empty media enumeration succeeds without changing caller ownership.' );
    $media_lookups = array_values( array_filter( $db->operations, static function ( $operation ) { return 'lookup' === $operation[0] && false !== strpos( $operation[1], 'item_versions' ); } ) );
    deletion_assert( 1 === count( $media_lookups ) && true === $media_lookups[0][2] && false !== strpos( $media_lookups[0][1], 'ORDER BY id ASC FOR UPDATE' ), 'An empty media set still comes from the active ordered locking read.' );
    deletion_assert( 1 === count( $db->lookup_last_error_before ) && '' === $db->lookup_last_error_before[0], 'Media enumeration clears stale database diagnostics before its current read.' );
    deletion_assert( [] === array_values( array_filter( $db->operations, static function ( $operation ) { return in_array( $operation[0], [ 'all_media_stage', 'all_media_finalize' ], true ); } ) ), 'An empty media set performs no staging or physical finalization.' );
    deletion_assert( $defer ? [] === deletion_controls( $db ) : [ [ 'query', 'START TRANSACTION' ], [ 'query', 'COMMIT AND NO CHAIN NO RELEASE' ] ] === deletion_controls( $db ), 'An empty media result commits only the owned transaction.' );
}

// Owned enumeration failures roll back before reference or tombstone work,
// while preserving the established exception behavior for thrown reads.
foreach ( [ 'false', 'last_error', 'throw', 'malformed' ] as $failure ) {
    media_test_prepare_item_tree( $db, 70 );
    $db->versions = [ 900 => [ 'id' => 900, 'item_id' => 70 ] ];
    $db->lookup_failure = $failure;
    $caught = null;
    try { $result = $all_media->delete_all_media_for_item( 70 ); } catch ( Throwable $error ) { $caught = $error; }
    deletion_assert( 'throw' === $failure ? $caught instanceof RuntimeException : ( null === $caught && is_wp_error( $result ) && 'library_version_lookup_failed' === $result->get_error_code() && 503 === $result->get_error_data()['status'] ), "An owned {$failure} media read fails closed with the bounded lookup error and existing exception convention." );
    deletion_assert( ! $db->transaction_active && [ [ 'query', 'START TRANSACTION' ], [ 'query', 'ROLLBACK AND NO CHAIN NO RELEASE' ] ] === deletion_controls( $db ), "An owned {$failure} media read rolls back before any media mutation." );
    deletion_assert( [] === array_values( array_filter( $db->operations, static function ( $operation ) { return in_array( $operation[0], [ 'reference_check', 'all_media_stage', 'all_media_finalize' ], true ); } ) ), "An owned {$failure} media read skips reference checks, staging, and finalization." );
}

// A borrowed transaction retains ownership after every malformed or failed
// current media-set read, with no reference check or tombstone staging.
foreach ( [ 'false', 'last_error', 'throw', 'malformed' ] as $failure ) {
    media_test_prepare_item_tree( $db, 70 );
    $db->transaction_active = true;
    $db->versions = [ 900 => [ 'id' => 900, 'item_id' => 70 ] ];
    $db->lookup_failure = $failure;
    $caught = null;
    try { $result = $all_media->delete_all_media_for_item( 70, true ); } catch ( Throwable $error ) { $caught = $error; }
    deletion_assert( 'throw' === $failure ? $caught instanceof RuntimeException : ( null === $caught && is_wp_error( $result ) && 'library_version_lookup_failed' === $result->get_error_code() && 503 === $result->get_error_data()['status'] ), "A borrowed {$failure} media read fails closed while preserving its original exception convention." );
    deletion_assert( $db->transaction_active && [] === deletion_controls( $db ), "A borrowed {$failure} media read leaves transaction ownership with its caller." );
    deletion_assert( [] === array_values( array_filter( $db->operations, static function ( $operation ) { return in_array( $operation[0], [ 'reference_check', 'all_media_stage', 'all_media_finalize' ], true ); } ) ), "A borrowed {$failure} media read stops before reference checks, staging, and finalization." );
}

foreach ( [ false, new WP_Error( 'stage_failed', 'Blocked.' ), 'throw' ] as $failure ) {
    media_test_prepare_item_tree( $db, 70 );
    $db->transaction_active = true;
    $db->versions = [ 900 => [ 'id' => 900, 'item_id' => 70 ] ];
    $all_media->staging_result = $failure;
    $caught = null;
    try { $result = $all_media->delete_all_media_for_item( 70, true ); } catch ( Throwable $error ) { $caught = $error; }
    deletion_assert( ( 'throw' === $failure ? $caught instanceof RuntimeException : $result === $failure ) && $db->transaction_active && [] === deletion_controls( $db ), 'Deferred staging failures retain caller transaction and original outcomes.' );
}
$all_media->staging_result = [900];
foreach ( array( 'start', 'commit', 'lookup', 'staging', 'reference' ) as $phase ) {
    foreach ( [ 'false', 'last_error', 'throw' ] as $failure ) {
        if ( in_array( $phase, [ 'staging', 'reference' ], true ) && 'last_error' === $failure ) continue;
        media_test_prepare_item_tree( $db, 70 );
        $db->versions = [ 900 => [ 'id' => 900, 'item_id' => 70 ] ];
        $db->lookup_failure = 'lookup' === $phase ? $failure : '';
        $all_media->staging_result = 'staging' === $phase ? ( 'throw' === $failure ? 'throw' : false ) : [900];
        $all_media->reference_result = 'reference' === $phase ? ( 'throw' === $failure ? 'throw' : new WP_Error( 'reference_failed', 'Blocked.' ) ) : true;
        if ( in_array( $phase, [ 'start', 'commit' ], true ) ) $db->control_failures[$phase] = $failure;
        $caught = null;
        try { $result = $all_media->delete_all_media_for_item( 70 ); } catch ( Throwable $error ) { $caught = $error; }
        deletion_assert( ( is_wp_error( $result ) || false === $result || $caught instanceof RuntimeException ) && ! $db->transaction_active && ( 'start' === $phase ? 1 : ( 'commit' === $phase ? 3 : 2 ) ) === count( deletion_controls( $db ) ), 'All-media false/error/throw failures attempt only owned rollback after successful start.' );
        deletion_assert( [] === array_values( array_filter( $db->operations, static function( $op ) { return 'all_media_finalize' === $op[0]; } ) ), 'Failed all-media phases never finalize.' );
    }
}
deletion_assert( 0 === $db->unexpected_retired_translation_queries, 'All-media deletion never queries either physical translation-table name.' );

// The real deferred path stages only the canonical item-version tombstone and
// must not probe the relational translation table.
$stageable_version = array(
	'id'                => 900,
	'item_id'           => 70,
	'provider_managed'  => 1,
	'readiness_status'  => 'ready',
	'source_metadata'   => null,
	'source_type'       => 'local_file',
	'source_value'      => 'owned-document.pdf',
	'source_version_id' => null,
);
media_test_prepare_item_tree( $db, 70 );
$db->transaction_active = true;
$db->versions           = array( 900 => $stageable_version );
$actual_media_result    = $media->delete_all_media_for_item( 70, true );
deletion_assert(
	array( 900 ) === $actual_media_result
	&& $db->transaction_active
	&& 'pending_delete' === $db->versions[900]['readiness_status']
	&& 0 === $db->unexpected_retired_translation_queries
	&& array() === deletion_controls( $db ),
	'The real deferred all-media path writes the item-version tombstone without querying translations or controlling its caller transaction.'
);

// A failed canonical tombstone write must roll back the item-version mutation
// within the owned all-media transaction.
media_test_prepare_item_tree( $db, 70 );
$db->versions                = array( 900 => $stageable_version );
$db->tombstone_stage_failure = true;
$original_versions           = $db->versions;
$tombstone_failure           = $media->delete_all_media_for_item( 70 );

$tombstone_failure_operations = array_values(
	array_filter(
		$db->operations,
		static function ( $operation ) {
			return 'tombstone_stage_failure' === $operation[0];
		}
	)
);
deletion_assert(
	is_wp_error( $tombstone_failure )
	&& 'library_version_delete_stage_failed' === $tombstone_failure->get_error_code()
	&& ! $db->transaction_active
	&& $original_versions === $db->versions
	&& array( array( 'query', 'START TRANSACTION' ), array( 'query', 'ROLLBACK AND NO CHAIN NO RELEASE' ) ) === deletion_controls( $db )
	&& array( array( 'tombstone_stage_failure', 900 ) ) === $tombstone_failure_operations
	&& 0 === $db->unexpected_retired_translation_queries,
	'A canonical item-version tombstone failure rolls back the owned transaction without translation-table access.'
);
$db->lookup_failure          = '';
$all_media->staging_result = [900];
$all_media->reference_result = true;
media_test_prepare_item_tree( $db, 70 );
$db->versions = [ 900 => [ 'id' => 900, 'item_id' => 70 ] ];
$all_media->finalize_throw = true;
$caught = null;
try {
	$result = $all_media->delete_all_media_for_item( 70 );
} catch ( Throwable $error ) {
	$caught = $error;
}
deletion_assert( null === $caught && true === $result && 2 === count( deletion_controls( $db ) ) && ! $db->transaction_active, 'All-media postcommit exception preserves logical success without rollback.' );
$all_media->finalize_throw = false;
foreach ( [ 'false', 'last_error', 'throw' ] as $failure ) {
    media_test_prepare_item_tree( $db, 70 );
    $db->versions = [ 900 => [ 'id' => 900, 'item_id' => 70 ] ];
    $db->control_failures['commit'] = 'false';
    $db->control_failures['rollback'] = $failure;
    $result = $all_media->delete_all_media_for_item( 70 );
    deletion_assert( is_wp_error( $result ) && 'library_media_delete_commit_failed' === $result->get_error_code() && 3 === count( deletion_controls( $db ) ) && $db->transaction_active, 'Rollback false/error/throw preserves commit failure without claiming rollback success or retrying cleanup.' );
    media_test_prepare_item_tree( $db, 70 );
    $db->control_failures['commit'] = 'false';
    $db->control_failures['rollback'] = $failure;
    $result = $item_write_service->delete_item( 70 );
    deletion_assert( is_wp_error( $result ) && 'rest_item_delete_commit_failed' === $result->get_error_code() && 3 === count( deletion_controls( $db ) ) && $db->transaction_active, 'Item rollback false/error/throw preserves commit failure and avoids further cleanup.' );
    deletion_assert_storage_released( $db, [70], 'ROLLBACK AND NO CHAIN NO RELEASE' );
}
media_test_prepare_item_tree( $db, 70 );

// Exercise the real native savepoint transaction probe, rather than a probe stub.
$guard_previous_db = $GLOBALS['wpdb'];

foreach ( [ 'active', 'unknown' ] as $guard_mode ) {
    $guard_db = new FL_Deletion_DB();
    $GLOBALS['wpdb'] = $guard_db;
    $guard_db->transaction_active = 'active' === $guard_mode;
    $guard_db->transaction_probe_unknown = 'unknown' === $guard_mode;
    $guard_result = $media->delete_versions( [999], 10 );
    deletion_assert( is_wp_error( $guard_result ) && 'library_media_delete_transaction_failed' === $guard_result->get_error_code() && 500 === $guard_result->get_error_data()['status'], 'An active or unknown caller transaction refuses owned media deletion.' );
    $guard_queries = array_column( array_filter( $guard_db->operations, static function( $op ) { return 'query' === $op[0]; } ), 1 );
    deletion_assert( [] === array_values( array_filter( $guard_queries, static function( $sql ) { return in_array( $sql, [ 'START TRANSACTION', 'COMMIT', 'ROLLBACK', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ], true ); } ) ), 'Transaction refusal never starts, commits or rolls back caller work.' );
    deletion_assert( ( 'active' === $guard_mode ) === $guard_db->transaction_active, 'Transaction refusal preserves caller ownership.' );
    deletion_assert( [] === $guard_db->versions && [] === array_values( array_filter( $guard_db->operations, static function( $op ) { return 'query' !== $op[0]; } ) ), 'Transaction refusal performs no media/provider mutation.' );
    $guard_before_empty = count( array_column( array_filter( $guard_db->operations, static function( $op ) { return 'query' === $op[0]; } ), 1 ) );
    deletion_assert( true === $media->delete_versions( [], 10 ) && [] === $media->delete_versions( [], 10, true ) && $guard_before_empty === count( array_column( array_filter( $guard_db->operations, static function( $op ) { return 'query' === $op[0]; } ), 1 ) ), 'Empty normalized IDs retain original result without transaction probing.' );
}
$guard_db = new FL_Deletion_DB();
$GLOBALS['wpdb'] = $guard_db;
$guard_db->transaction_active = true;
$guard_result = $media->delete_versions( [999], 10, true );
deletion_assert( [] === $guard_result && $guard_db->transaction_active && [] === array_column( array_filter( $guard_db->operations, static function( $op ) { return 'query' === $op[0]; } ), 1 ), 'Explicit deferred deletion retains caller-owned staging without automatic transaction work.' );
$guard_db = new FL_Deletion_DB();
$GLOBALS['wpdb'] = $guard_db;
deletion_assert( true === $media->delete_versions( [999], 10 ) && ! $guard_db->transaction_active, 'Clean autocommit still permits normal owned deletion.' );
deletion_assert(
	in_array(
		'START TRANSACTION',
		array_column(
			array_filter(
				$guard_db->operations,
				static function ( $op ) {
					return 'query' === $op[0];
				}
			),
			1
		),
		true
	) && in_array(
		'COMMIT AND NO CHAIN NO RELEASE',
		array_column(
			array_filter(
				$guard_db->operations,
				static function ( $op ) {
					return 'query' === $op[0];
				}
			),
			1
		),
		true
	),
	'Autocommit deletion owns its established start/commit sequence after a real savepoint absence proof.'
);
$GLOBALS['wpdb'] = $guard_previous_db;

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- The isolated CLI fixture keeps its finite cancellation observer beside the shared database double.
/** Observe only the admitted cancellation guard protocol in these cases. */
final class FL_Staged_Cancellation_Guard_DB extends FL_Deletion_DB {
	// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound

	/**
	 * Whether the probe throws before any native state change.
	 *
	 * @var bool
	 */
	public bool $throw_probe = false;
	/**
	 * Whether an idle missing-row control may read its exact row.
	 *
	 * @var bool
	 */
	public bool $allow_missing_lookup = false;

	/**
	 * Reject unexpected SQL rather than allowing an unmodeled success.
	 *
	 * @param string $query SQL statement.
	 * @return int|bool Modeled native result.
	 * @throws RuntimeException For unexpected SQL or the selected probe fault.
	 */
	public function query( $query ) {
		$is_probe = str_starts_with( $query, 'SAVEPOINT free_library_command_guard_' )
			|| str_starts_with( $query, 'RELEASE SAVEPOINT free_library_command_guard_' );
		if ( ! $is_probe && ! ( $this->allow_missing_lookup && in_array( $query, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ), true ) ) ) {
			throw new RuntimeException( 'Unexpected cancellation guard SQL.' );
		}
		if ( $this->throw_probe && str_starts_with( $query, 'SAVEPOINT ' ) ) {
			$this->operations[] = array( 'query', $query );
			throw new RuntimeException( 'Synthetic cancellation probe failure.' );
		}
		return parent::query( $query );
	}

	/**
	 * Permit diagnostics or the single healthy missing-row lookup.
	 *
	 * @param string      $query SQL statement.
	 * @param string|null $output Row format.
	 * @return object|array|null Modeled row.
	 * @throws RuntimeException For an unexpected row lookup.
	 */
	public function get_row( $query, $output = null ) {
		if ( 'SHOW ERRORS LIMIT 1' !== $query ) {
			if ( ! $this->allow_missing_lookup || 'SELECT * FROM wp_free_library_item_versions WHERE id = 999 FOR UPDATE' !== $query ) {
				throw new RuntimeException( 'Unexpected cancellation guard lookup.' );
			}
			$this->operations[] = array( 'staged_row_lookup', 999 );
		}
		return parent::get_row( $query, $output );
	}
}

$cancel_previous_db = $GLOBALS['wpdb'];
$cancel_guard_cases = 0;
foreach ( array( 'active', 'unknown_idle', 'unknown_active', 'throw_idle', 'throw_active' ) as $cancel_mode ) {
	foreach ( array( 5, 999 ) as $cancel_version_id ) {
		$cancel_db                            = new FL_Staged_Cancellation_Guard_DB();
		$cancel_db->transaction_active        = in_array( $cancel_mode, array( 'active', 'unknown_active', 'throw_active' ), true );
		$cancel_db->transaction_probe_unknown = str_starts_with( $cancel_mode, 'unknown_' );
		$cancel_db->throw_probe               = str_starts_with( $cancel_mode, 'throw_' );
		$cancel_db->suppress_errors           = true;
		$cancel_db->items                     = array(
			70 => array(
				'id'    => 70,
				'title' => 'Caller sentinel',
			),
		);
		$cancel_db->versions                  = array(
			5 => array(
				'id'               => 5,
				'item_id'          => 0,
				'author_id'        => 7,
				'readiness_status' => 'ready',
			),
		);
		$cancel_items                         = $cancel_db->items;
		$cancel_versions                      = $cancel_db->versions;
		$cancel_active                        = $cancel_db->transaction_active;
		$GLOBALS['wpdb']                      = $cancel_db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind or restore only the isolated fixture database double.
		$cancel_result                        = $media->cancel_staged_upload( $cancel_version_id, 7 );
		deletion_assert( is_wp_error( $cancel_result ) && 'library_media_delete_transaction_failed' === $cancel_result->get_error_code() && array( 'status' => 500 ) === $cancel_result->get_error_data(), 'Active, unavailable or throwing cancellation probes return the finite transaction failure.' );
		deletion_assert( $cancel_items === $cancel_db->items && $cancel_versions === $cancel_db->versions && $cancel_active === $cancel_db->transaction_active && $cancel_db->suppress_errors, 'Cancellation refusal preserves caller rows, ownership and suppression state.' );
		deletion_assert(
			array() === deletion_controls( $cancel_db ) && array() === array_values(
				array_filter(
					$cancel_db->operations,
					static function ( $operation ) {
						return 'query' !== $operation[0];
					}
				)
			),
			'Cancellation refusal performs only the passive probe, before row reads or provider work.'
		);
		++$cancel_guard_cases;
	}
}

foreach ( array( array( 0, 7 ), array( 5, 0 ) ) as $invalid_cancel ) {
	$cancel_db                            = new FL_Staged_Cancellation_Guard_DB();
	$cancel_db->transaction_active        = true;
	$cancel_db->transaction_probe_unknown = true;
	$GLOBALS['wpdb']                      = $cancel_db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind or restore only the isolated fixture database double.
	$cancel_result                        = $media->cancel_staged_upload( $invalid_cancel[0], $invalid_cancel[1] );
	deletion_assert( is_wp_error( $cancel_result ) && 'invalid_staged_version' === $cancel_result->get_error_code() && array( 'status' => 400 ) === $cancel_result->get_error_data() && array() === $cancel_db->operations, 'Invalid cancellation retains its original 400 without a transaction probe.' );
	++$cancel_guard_cases;
}

$cancel_db                       = new FL_Staged_Cancellation_Guard_DB();
$cancel_db->allow_missing_lookup = true;
$cancel_db->versions             = array(
	4 => array(
		'id'               => 4,
		'item_id'          => 0,
		'readiness_status' => 'pending_delete',
	),
);
$cancel_versions                 = $cancel_db->versions;
$GLOBALS['wpdb']                 = $cancel_db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind or restore only the isolated fixture database double.
$cancel_result                   = $media->cancel_staged_upload( 999, 7 );
deletion_assert(
	array(
		'deleted' => true,
		'file_id' => 999,
	) === $cancel_result && $cancel_versions === $cancel_db->versions && ! $cancel_db->transaction_active && ! $cancel_db->suppress_errors,
	'Idle missing cancellation remains idempotent and leaves unrelated tombstones untouched.'
);
deletion_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === array_column( deletion_controls( $cancel_db ), 1 ), 'Idle cancellation owns exactly its existing start and commit.' );
deletion_assert(
	1 === count(
		array_filter(
			$cancel_db->operations,
			static function ( $operation ) {
				return 'staged_row_lookup' === $operation[0];
			}
		)
	),
	'The healthy control reads only its exact missing staged row.'
);
++$cancel_guard_cases;
deletion_assert( 13 === $cancel_guard_cases, 'The cancellation guard family executes exactly thirteen cases.' );
$GLOBALS['wpdb'] = $cancel_previous_db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind or restore only the isolated fixture database double.

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Finite shared lifecycle doubles remain in this isolated CLI fixture.
/** Inject only the selected physical-cleanup and fixed-control fault. */
class FL_Media_Finalizer_Fault_DB extends FL_Deletion_DB {
	/**
	 * Pending lookup envelope fault.
	 *
	 * @var string
	 */
	public $pending_fault = '';
	/**
	 * Failure checkpoint fault.
	 *
	 * @var string
	 */
	public $checkpoint_fault = '';
	/**
	 * First tombstone delete fault.
	 *
	 * @var bool
	 */
	public $tombstone_throw = false;
	/**
	 * Cancellation row read fault.
	 *
	 * @var bool
	 */
	public $row_throw = false;
	/**
	 * Borrowed or owned staging read fault.
	 *
	 * @var bool
	 */
	public $staging_throw = false;
	/**
	 * Fixed transaction control faults.
	 *
	 * @var array
	 */
	public $control_faults = array();

	/**
	 * Prepare the same statement, with one selected lookup fault.
	 *
	 * @param string $query SQL template.
	 * @param mixed  ...$args Template values.
	 * @return string Prepared SQL.
	 * @throws RuntimeException Selected pending preparation failure.
	 */
	public function prepare( $query, ...$args ) {
		if ( 'prepare_throw' === $this->pending_fault && str_contains( $query, 'readiness_status = %s ORDER BY id ASC' ) ) {
			throw new RuntimeException( 'PRIVATE_MEDIA_SENTINEL' );
		}
		return parent::prepare( $query, ...$args );
	}

	/**
	 * Read the normal rows or a finite malformed pending envelope.
	 *
	 * @param string $query SQL statement.
	 * @param mixed  $output Row shape.
	 * @return mixed Normal rows or selected fault.
	 * @throws RuntimeException Selected lookup failure.
	 */
	public function get_results( $query, $output = null ) {
		if ( $this->staging_throw && str_contains( $query, 'item_versions' ) && str_contains( $query, 'FOR UPDATE' ) ) {
			throw new RuntimeException( 'PRIVATE_MEDIA_SENTINEL' );
		}
		if ( str_contains( $query, "readiness_status = 'pending_delete' ORDER BY id ASC" ) ) {
			$this->operations[] = array( 'pending_lookup', $this->transaction_active );
			if ( 'throw' === $this->pending_fault ) {
				throw new RuntimeException( 'PRIVATE_MEDIA_SENTINEL' );
			}
			if ( 'diagnostic' === $this->pending_fault ) {
				$this->last_error = 'PRIVATE_MEDIA_SENTINEL';
				return array();
			}
			if ( in_array( $this->pending_fault, array( 'false', 'null', 'string' ), true ) ) {
				return 'false' === $this->pending_fault ? false : ( 'null' === $this->pending_fault ? null : 'PRIVATE_MEDIA_SENTINEL' );
			}
			$rows = parent::get_results( $query, $output );
			if ( 'duplicate' === $this->pending_fault ) {
				$rows[] = clone $rows[0];
			} elseif ( 'foreign' === $this->pending_fault ) {
				$rows[0]->id = 999;
			} elseif ( 'invalid_id' === $this->pending_fault ) {
				$rows[0]->id = '01';
			} elseif ( 'attached' === $this->pending_fault ) {
				$rows[0]->item_id = 1;
			} elseif ( 'ready' === $this->pending_fault ) {
				$rows[0]->readiness_status = 'ready';
			} elseif ( 'source' === $this->pending_fault ) {
				$rows[0]->source_value = null;
			} elseif ( 'row' === $this->pending_fault ) {
				$rows[0] = array( 'id' => 1 );
			}
			return $rows;
		}
		return parent::get_results( $query, $output );
	}

	/**
	 * Keep the normal exact row read or throw before staging.
	 *
	 * @param string $query SQL statement.
	 * @param mixed  $output Row shape.
	 * @return mixed Exact row.
	 * @throws RuntimeException Selected cancellation read failure.
	 */
	public function get_row( $query, $output = null ) {
		if ( $this->row_throw && str_contains( $query, 'item_versions' ) ) {
			throw new RuntimeException( 'PRIVATE_MEDIA_SENTINEL' );
		}
		return parent::get_row( $query, $output );
	}

	/**
	 * Contain a selected first-row failure checkpoint independently.
	 *
	 * @param string $table Exact synthetic table.
	 * @param array  $data Changes.
	 * @param array  $where Exact row criteria.
	 * @return int|false Native update count or failure.
	 * @throws RuntimeException Selected checkpoint failure.
	 */
	public function update( $table, $data, $where ) {
		if ( 1 === (int) ( $where['id'] ?? 0 ) && isset( $where['readiness_status'] ) ) {
			$this->operations[] = array( 'failure_checkpoint', 1 );
			if ( 'throw' === $this->checkpoint_fault ) {
				throw new RuntimeException( 'PRIVATE_MEDIA_SENTINEL' );
			}
			if ( 'diagnostic' === $this->checkpoint_fault ) {
				$this->last_error = 'PRIVATE_MEDIA_SENTINEL';
				return false;
			}
		}
		return parent::update( $table, $data, $where );
	}

	/**
	 * Fail only the first final tombstone delete before mutation.
	 *
	 * @param string $table Synthetic table.
	 * @param array  $where Exact row.
	 * @return int Native deletion count.
	 * @throws RuntimeException Selected tombstone failure.
	 */
	public function delete( $table, $where ) {
		if ( $this->tombstone_throw && str_contains( $table, 'item_versions' ) && 1 === (int) $where['id'] ) {
			throw new RuntimeException( 'PRIVATE_MEDIA_SENTINEL' );
		}
		return parent::delete( $table, $where );
	}

	/**
	 * Apply a fixed control with selected result/diagnostic/state uncertainty.
	 *
	 * @param string $query Fixed SQL statement.
	 * @return mixed Native result or selected malformed value.
	 * @throws RuntimeException Selected applied-control failure.
	 */
	public function query( $query ) {
		$phase  = 'START TRANSACTION' === $query ? 'start' : ( str_starts_with( $query, 'COMMIT' ) ? 'commit' : ( str_starts_with( $query, 'ROLLBACK' ) ? 'rollback' : '' ) );
		$fault  = $this->control_faults[ $phase ] ?? '';
		$result = parent::query( $query );
		if ( '' === $fault ) {
			return $result;
		}
		if ( 'unknown' === $fault ) {
			$this->transaction_probe_unknown = true;
		}
		if ( 'active' === $fault ) {
			$this->transaction_active = true;
		}
		if ( 'idle' === $fault ) {
			$this->transaction_active = false;
		}
		if ( 'throw_applied' === $fault ) {
			throw new RuntimeException( 'PRIVATE_MEDIA_SENTINEL' );
		}
		if ( 'diagnostic_applied' === $fault ) {
			$this->last_error = 'PRIVATE_MEDIA_SENTINEL';
		}
		return match ( $fault ) {
			'false_applied' => false,
			'bool' => true,
			'string' => '1',
			'count' => 2,
			default => $result,
		};
	}
}

/** Provide deterministic local cleanup without filesystem operations. */
class FL_Media_Finalizer_Storage {
	/**
	 * First managed provider fault.
	 *
	 * @var string
	 */
	public $fault = '';
	/**
	 * Shared synthetic operation observer.
	 *
	 * @var array
	 */
	public $operations;

	/**
	 * Bind the isolated operation observer.
	 *
	 * @param array $operations Shared observer.
	 */
	public function __construct( &$operations ) {
		$this->operations =& $operations;
	}

	/**
	 * Complete the second provider after a selected first provider failure.
	 *
	 * @param string $reference Synthetic managed reference.
	 * @return bool|WP_Error Selected provider result.
	 * @throws RuntimeException Selected provider failure.
	 */
	public function delete_file( $reference ) {
		$this->operations[] = array( 'provider_delete', $reference );
		if ( 'free-library/1.pdf' === $reference && '' !== $this->fault ) {
			if ( 'throw' === $this->fault ) {
				throw new RuntimeException( 'PRIVATE_MEDIA_SENTINEL' );
			}
			if ( 'false' === $this->fault ) {
				return false;
			}
			return new WP_Error( 'known_provider_failure', 'PRIVATE_MEDIA_SENTINEL' );
		}
		return true;
	}
}

/** Select first-row guard faults without changing reference policy. */
class FL_Media_Finalizer_Guard_Service extends Free_Library_Media_Service {
	/**
	 * First row reference guard fault.
	 *
	 * @var string
	 */
	public $guard_fault = '';
	/**
	 * Direct postcommit callback fault.
	 *
	 * @var bool
	 */
	public $finalizer_throw = false;
	/**
	 * Optional fixed postcommit result.
	 *
	 * @var mixed
	 */
	public $finalizer_result = null;
	/**
	 * Whether the optional postcommit result is explicitly set, including null.
	 *
	 * @var bool
	 */
	public $finalizer_result_set = false;

	/**
	 * Preserve the normal guard except for the selected synthetic row.
	 *
	 * @param array $ids Exact version IDs.
	 * @param array $items Item IDs.
	 * @return mixed Existing guard or finite fault.
	 * @throws RuntimeException Selected guard failure.
	 */
	public function assert_versions_deletable( $ids, $items = array() ) {
		if ( array( 1 ) === $ids && '' !== $this->guard_fault ) {
			if ( 'throw' === $this->guard_fault ) {
				throw new RuntimeException( 'PRIVATE_MEDIA_SENTINEL' );
			}
			return 'error' === $this->guard_fault ? new WP_Error( 'known_reference_failure', 'PRIVATE_MEDIA_SENTINEL' ) : null;
		}
		return parent::assert_versions_deletable( $ids, $items );
	}

	/**
	 * Expose a direct caller's unexpected postcommit finalizer failure.
	 *
	 * @param array $ids Exact committed IDs.
	 * @return bool|WP_Error Existing result.
	 * @throws RuntimeException Selected finalizer failure.
	 */
	public function finalize_pending_deletions( $ids = array() ) {
		$GLOBALS['wpdb']->operations[] = array( 'direct_finalize', $ids, $GLOBALS['wpdb']->transaction_active );
		if ( $this->finalizer_throw ) {
			throw new RuntimeException( 'PRIVATE_MEDIA_SENTINEL' );
		}
		if ( $this->finalizer_result_set ) {
			return $this->finalizer_result;
		}
		return parent::finalize_pending_deletions( $ids );
	}
}
// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound

/**
 * Prepare a finite shared pair of independent tombstones.
 *
 * @param bool $pending Whether rows are already committed tombstones.
 * @return array Database/service pair.
 */
function media_finalizer_pair( $pending = true ) {
	$db = new FL_Media_Finalizer_Fault_DB();
	foreach ( array( 1, 2 ) as $id ) {
		$db->versions[ $id ] = array(
			'id'                => $id,
			'item_id'           => 0,
			'author_id'         => 7,
			'source_type'       => 'youtube',
			'source_value'      => 'video-' . $id,
			'provider_managed'  => 1,
			'source_metadata'   => '{}',
			'readiness_status'  => $pending ? 'pending_delete' : 'ready',
			'source_version_id' => null,
		);
	}
	$GLOBALS['wpdb']                   = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind the isolated fixture double only.
	$GLOBALS['cleanup_scheduled']      = false;
	$GLOBALS['cleanup_schedule_fault'] = '';
	$service                           = ( new ReflectionClass( 'FL_Media_Finalizer_Guard_Service' ) )->newInstanceWithoutConstructor();
	$storage                           = new FL_Media_Finalizer_Storage( $db->operations );
	( new ReflectionProperty( 'Free_Library_Media_Service', 'local_storage' ) )->setValue( $service, $storage );
	return array( $db, $service, $storage );
}

// Managed physical sources and staged previews remain inert before any
// caption, TOC or tombstone mutation, even when their providers are ready or
// configured to return false/throw. A separate canonical alias models a
// reference writer that does not participate in deletion lineage.
list( $coord_db, $coord_service, $coord_storage ) = media_finalizer_pair();
$coord_source_metadata                            = array(
	'original_provider_metadata' => array(
		'provider'  => 'synthetic',
		'reference' => 'original-reference-1',
	),
	'original_source_type'       => 'google_drive',
	'original_source_value'      => 'synthetic-original-id-1',
	'staged_preview_path'        => 'free-library/temp/u7-AbCdEf123456-cover.jpg',
	'delete_pending'             => array(
		'requested_item_id' => 42,
		'attempts'          => 2,
		'last_error'        => 'library_provider_delete_exception',
	),
);
$coord_db->versions                               = array(
	1 => array(
		'id'                => 1,
		'item_id'           => 0,
		'author_id'         => 7,
		'file_type'         => 'application/pdf',
		'source_type'       => 'local_file',
		'source_value'      => 'free-library/1.pdf',
		'provider_managed'  => 1,
		'source_version_id' => null,
		'source_metadata'   => wp_json_encode( $coord_source_metadata ),
		'source_hash'       => 'synthetic-local-hash',
		'readiness_status'  => 'pending_delete',
	),
	2 => array(
		'id'                => 2,
		'item_id'           => 0,
		'author_id'         => 7,
		'file_type'         => 'application/pdf',
		'source_type'       => 'google_drive',
		'source_value'      => 'synthetic-drive-id-2',
		'provider_managed'  => 1,
		'source_version_id' => null,
		'source_metadata'   => wp_json_encode( array( 'original_provider_metadata' => array( 'reference' => 'original-reference-2' ) ) ),
		'source_hash'       => 'synthetic-drive-hash',
		'readiness_status'  => 'pending_delete',
	),
	3 => array(
		'id'                => 3,
		'item_id'           => 0,
		'author_id'         => 7,
		'file_type'         => 'image',
		'source_type'       => 'media_library_id',
		'source_value'      => '501',
		'provider_managed'  => 1,
		'source_version_id' => null,
		'source_metadata'   => wp_json_encode( array( 'original_provider_metadata' => array( 'reference' => 'original-reference-3' ) ) ),
		'source_hash'       => 'synthetic-attachment-hash',
		'readiness_status'  => 'pending_delete',
	),
	4 => array(
		'id'                => 4,
		'item_id'           => 44,
		'author_id'         => 7,
		'file_type'         => 'application/pdf',
		'source_type'       => 'local_file',
		'source_value'      => 'free-library/1.pdf',
		'provider_managed'  => 0,
		'source_version_id' => null,
		'source_metadata'   => wp_json_encode( array( 'original_provider_metadata' => array( 'reference' => 'alias-original-reference' ) ) ),
		'source_hash'       => 'synthetic-alias-hash',
		'readiness_status'  => 'ready',
	),
);
$coord_alias_before                               = $coord_db->versions[4];
$coord_db->caption_bindings                       = array(
	51 => array(
		'id'                       => 51,
		'youtube_video_version_id' => 1,
		'subtitle_version_id'      => null,
		'youtube_caption_id'       => 'caption-retained-51',
		'sync_status'              => 'ready',
	),
);
$GLOBALS['media_tocs']                            = array(
	1 => array( 'page_count' => 12 ),
	2 => array( 'page_count' => 14 ),
	3 => array( 'page_count' => 1 ),
);
$coord_storage->fault                             = 'throw';
$coord_drive                                      = Free_Library_Google_Drive_API::instance();
$coord_drive->authorized                          = false;
$coord_drive->authorization_fault                 = 'throw';
$coord_drive->delete_fault                        = 'false';
$coord_drive->authorization_calls                 = 0;
$coord_drive->delete_calls                        = 0;
$coord_youtube                                    = Free_Library_YouTube_API::instance();
$coord_youtube->authorized                        = false;
$coord_youtube->authorization_fault               = 'throw';
$coord_youtube->delete_fault                      = 'throw';
$coord_youtube->authorization_calls               = 0;
$coord_youtube->delete_calls                      = 0;
$GLOBALS['attachment_lookup_fault']               = 'throw';
$GLOBALS['attachment_delete_fault']               = 'throw';
$GLOBALS['cleanup_scheduled']                     = false;
$coord_result                                     = $coord_service->finalize_pending_deletions( array( 1, 2, 3 ) );
deletion_assert( is_wp_error( $coord_result ) && 'library_media_cleanup_pending' === $coord_result->get_error_code() && false === $coord_result->get_error_data()['retryable'], 'Managed local, Drive and attachment tombstones aggregate as coordination-only deferrals.' );
deletion_assert( array( 'reference_write_coordination_required', 'reference_write_coordination_required', 'reference_write_coordination_required' ) === array_column( $coord_result->get_error_data()['failures'], 'code' ), 'Every physical managed source receives the finite coordination failure.' );
foreach ( array(
	1 => 'local_file',
	2 => 'google_drive',
	3 => 'media_library_id',
) as $coord_id => $expected_source_type ) {
	$coord_row = $coord_db->versions[ $coord_id ];
	deletion_assert( 'pending_delete' === $coord_row['readiness_status'] && $expected_source_type === $coord_row['source_type'] && 1 === (int) $coord_row['provider_managed'], 'A physical managed tombstone retains readiness, source type and provider ownership.' );
	$coord_metadata = json_decode( $coord_row['source_metadata'], true );
	deletion_assert( 'reference_write_coordination_required' === $coord_metadata['delete_pending']['last_error'], 'The coordination checkpoint is stored as a finite sanitized code.' );
}
$coord_local_metadata = json_decode( $coord_db->versions[1]['source_metadata'], true );
deletion_assert( $coord_source_metadata['original_provider_metadata'] === $coord_local_metadata['original_provider_metadata'] && $coord_source_metadata['original_source_type'] === $coord_local_metadata['original_source_type'] && $coord_source_metadata['original_source_value'] === $coord_local_metadata['original_source_value'] && $coord_source_metadata['staged_preview_path'] === $coord_local_metadata['staged_preview_path'], 'Original provider metadata and the staged preview remain intact around the finite failure checkpoint.' );
deletion_assert( $coord_alias_before === $coord_db->versions[4], 'An unrelated non-lineage canonical alias remains unchanged during managed cleanup deferral.' );
deletion_assert( 'caption-retained-51' === $coord_db->caption_bindings[51]['youtube_caption_id'] && isset( $GLOBALS['media_tocs'][1], $GLOBALS['media_tocs'][2], $GLOBALS['media_tocs'][3] ), 'Caption IDs and every version TOC remain attached to deferred tombstones.' );
deletion_assert( array() === deletion_storage_operations( $coord_db, 'provider_delete' ) && array() === deletion_storage_operations( $coord_db, 'drive_delete' ) && array() === deletion_storage_operations( $coord_db, 'attachment_lookup' ) && array() === deletion_storage_operations( $coord_db, 'attachment_delete' ), 'The local filesystem, Drive and attachment cleanup paths receive no calls.' );
deletion_assert( 0 === $coord_drive->authorization_calls && 0 === $coord_drive->delete_calls && 0 === $coord_youtube->authorization_calls && 0 === $coord_youtube->delete_calls, 'Provider readiness and deletion outcomes are not consulted for a contained physical source.' );
deletion_assert( array() === deletion_storage_operations( $coord_db, 'binding_lookup' ) && array() === deletion_storage_operations( $coord_db, 'binding_delete' ) && array() === deletion_storage_operations( $coord_db, 'toc_delete' ) && array() === deletion_storage_operations( $coord_db, 'delete' ), 'Deferral happens before any binding, TOC or tombstone database deletion.' );
deletion_assert( ! $GLOBALS['cleanup_scheduled'], 'A deliberately deferred physical batch does not schedule a retry.' );
$coord_metadata_before_replay       = array_column(
	array_map(
		static function ( $row ) {
			return json_decode( $row['source_metadata'], true );
		},
		array_slice( $coord_db->versions, 0, 3, true )
	),
	'delete_pending'
);
$coord_updates_before_replay        = count( deletion_storage_operations( $coord_db, 'update' ) );
$coord_storage->fault               = 'false';
$coord_drive->authorized            = true;
$coord_drive->authorization_fault   = '';
$coord_drive->delete_fault          = 'throw';
$GLOBALS['attachment_lookup_fault'] = '';
$GLOBALS['attachment_delete_fault'] = 'false';
$coord_replay                       = $coord_service->finalize_pending_deletions( array( 1, 2, 3 ) );
$coord_metadata_after_replay        = array_column(
	array_map(
		static function ( $row ) {
			return json_decode( $row['source_metadata'], true );
		},
		array_slice( $coord_db->versions, 0, 3, true )
	),
	'delete_pending'
);
deletion_assert( is_wp_error( $coord_replay ) && false === $coord_replay->get_error_data()['retryable'] && $coord_metadata_before_replay === $coord_metadata_after_replay && count( deletion_storage_operations( $coord_db, 'update' ) ) === $coord_updates_before_replay, 'Repeated coordination retries do not rewrite attempts or timestamps.' );
deletion_assert( array() === deletion_storage_operations( $coord_db, 'provider_delete' ) && array() === deletion_storage_operations( $coord_db, 'drive_delete' ) && array() === deletion_storage_operations( $coord_db, 'attachment_delete' ) && ! $GLOBALS['cleanup_scheduled'], 'Changed provider false/throw settings still leave replay inert and unscheduled.' );

// A caption ID later in the lookup result must be found before any earlier
// empty-ID binding can be removed. All bindings, the TOC and tombstone stay.
list( $caption_db, $caption_service ) = media_finalizer_pair();
$caption_db->versions                 = array(
	1 => array(
		'id'                => 1,
		'item_id'           => 0,
		'author_id'         => 7,
		'source_type'       => 'youtube',
		'source_value'      => 'video-caption-1',
		'provider_managed'  => 1,
		'source_version_id' => null,
		'source_metadata'   => wp_json_encode(
			array(
				'delete_pending' => array(
					'requested_item_id' => 31,
					'attempts'          => 0,
					'last_error'        => '',
				),
			)
		),
		'readiness_status'  => 'pending_delete',
	),
);
$caption_db->caption_bindings         = array(
	61 => array(
		'id'                       => 61,
		'youtube_video_version_id' => 1,
		'subtitle_version_id'      => null,
		'youtube_caption_id'       => '',
		'sync_status'              => 'ready',
	),
	62 => array(
		'id'                       => 62,
		'youtube_video_version_id' => 1,
		'subtitle_version_id'      => null,
		'youtube_caption_id'       => 'caption-retained-62',
		'sync_status'              => 'ready',
	),
);
$caption_bindings_before              = $caption_db->caption_bindings;
$GLOBALS['media_tocs']                = array( 1 => array( 'page_count' => 9 ) );
$caption_youtube                      = Free_Library_YouTube_API::instance();
$caption_youtube->authorized          = false;
$caption_youtube->authorization_fault = 'throw';
$caption_youtube->delete_fault        = 'throw';
$caption_youtube->authorization_calls = 0;
$caption_youtube->delete_calls        = 0;
$GLOBALS['cleanup_scheduled']         = false;
$caption_result                       = $caption_service->finalize_pending_deletions( array( 1 ) );
deletion_assert( is_wp_error( $caption_result ) && false === $caption_result->get_error_data()['retryable'], 'A reference-only remote caption produces the same deliberate coordination deferral.' );
deletion_assert( $caption_bindings_before === $caption_db->caption_bindings && 'caption-retained-62' === $caption_db->caption_bindings[62]['youtube_caption_id'], 'The earlier empty-ID binding is not deleted before the later remote caption defers the row.' );
deletion_assert( 1 === count( deletion_storage_operations( $caption_db, 'binding_lookup' ) ) && array() === deletion_storage_operations( $caption_db, 'binding_delete' ) && array() === deletion_storage_operations( $caption_db, 'caption_delete' ), 'The caption binding batch is read once with no remote caption deletion or partial binding mutation.' );
deletion_assert( 0 === $caption_youtube->authorization_calls && 0 === $caption_youtube->delete_calls && isset( $caption_db->versions[1], $GLOBALS['media_tocs'][1] ) && ! $GLOBALS['cleanup_scheduled'], 'A deferred caption retains its TOC and tombstone without provider checks or a retry loop.' );

// A true staged cancellation with no physical managed source still defers
// before deleting its retained preview. Exercise both absent and zero item IDs.
list( $preview_db, $preview_service ) = media_finalizer_pair();
$preview_db->versions                 = array(
	1 => array(
		'id'                => 1,
		'item_id'           => 0,
		'author_id'         => 7,
		'source_type'       => 'local_file',
		'source_value'      => 'free-library/temp/staged-preview-only-1.epub',
		'provider_managed'  => 0,
		'source_version_id' => null,
		'source_metadata'   => wp_json_encode(
			array(
				'delete_pending'      => array(
					'attempts'   => 1,
					'last_error' => '',
				),
				'staged_preview_path' => 'free-library/temp/u7-AbCdEf123456-preview-1.jpg',
			)
		),
		'readiness_status'  => 'pending_delete',
	),
	2 => array(
		'id'                => 2,
		'item_id'           => 0,
		'author_id'         => 7,
		'source_type'       => 'local_file',
		'source_value'      => 'free-library/temp/staged-preview-only-2.epub',
		'provider_managed'  => 0,
		'source_version_id' => null,
		'source_metadata'   => wp_json_encode(
			array(
				'delete_pending'      => array(
					'requested_item_id' => 0,
					'attempts'          => 1,
					'last_error'        => '',
				),
				'staged_preview_path' => 'free-library/temp/u7-AbCdEf123456-preview-2.jpg',
			)
		),
		'readiness_status'  => 'pending_delete',
	),
);
$GLOBALS['cleanup_scheduled']         = false;
$preview_result                       = $preview_service->finalize_pending_deletions( array( 1, 2 ) );
deletion_assert( is_wp_error( $preview_result ) && false === $preview_result->get_error_data()['retryable'] && array( 'reference_write_coordination_required', 'reference_write_coordination_required' ) === array_column( $preview_result->get_error_data()['failures'], 'code' ), 'Staged-preview-only cancellations receive deliberate coordination deferrals for both absent and zero requested item IDs.' );
foreach ( array( 1, 2 ) as $preview_id ) {
	$preview_row      = $preview_db->versions[ $preview_id ];
	$preview_metadata = json_decode( $preview_row['source_metadata'], true );
	deletion_assert( 'pending_delete' === $preview_row['readiness_status'] && 'free-library/temp/u7-AbCdEf123456-preview-' . $preview_id . '.jpg' === $preview_metadata['staged_preview_path'] && 'reference_write_coordination_required' === $preview_metadata['delete_pending']['last_error'], 'The staged preview and tombstone remain after a finite sanitized checkpoint.' );
}
deletion_assert( array() === deletion_storage_operations( $preview_db, 'provider_delete' ) && array() === deletion_storage_operations( $preview_db, 'binding_lookup' ) && array() === deletion_storage_operations( $preview_db, 'binding_delete' ) && array() === deletion_storage_operations( $preview_db, 'toc_delete' ) && array() === deletion_storage_operations( $preview_db, 'delete' ) && ! $GLOBALS['cleanup_scheduled'], 'Preview-only deferral performs no physical or database deletion and schedules no retry.' );

// Reference-only legacy source types can still finish when no physical
// caption or staged-preview reference remains.
list( $clean_db, $clean_service ) = media_finalizer_pair();
$clean_db->versions               = array();
foreach ( array(
	1 => 'youtube',
	2 => 'url',
	3 => '',
) as $clean_id => $clean_source_type ) {
	$clean_db->versions[ $clean_id ] = array(
		'id'                => $clean_id,
		'item_id'           => 0,
		'author_id'         => 7,
		'source_type'       => $clean_source_type,
		'source_value'      => 'reference-' . $clean_id,
		'provider_managed'  => 1,
		'source_version_id' => null,
		'source_metadata'   => '{}',
		'readiness_status'  => 'pending_delete',
	);
}
$clean_db->caption_bindings   = array(
	71 => array(
		'id'                       => 71,
		'youtube_video_version_id' => 1,
		'subtitle_version_id'      => null,
		'youtube_caption_id'       => null,
		'sync_status'              => 'ready',
	),
	72 => array(
		'id'                       => 72,
		'youtube_video_version_id' => 1,
		'subtitle_version_id'      => null,
		'youtube_caption_id'       => '',
		'sync_status'              => 'ready',
	),
);
$GLOBALS['media_tocs']        = array(
	1 => array( 'page_count' => 6 ),
	2 => array( 'page_count' => 4 ),
	3 => array( 'page_count' => 2 ),
);
$GLOBALS['cleanup_scheduled'] = false;
deletion_assert( true === $clean_service->finalize_pending_deletions( array( 1, 2, 3 ) ), 'Clean reference-only legacy source types still finalize.' );
deletion_assert( array() === $clean_db->versions && array() === $clean_db->caption_bindings && array() === $GLOBALS['media_tocs'], 'Empty-caption bindings, TOCs and clean reference-only tombstones are removed normally.' );
deletion_assert( array() === deletion_storage_operations( $clean_db, 'provider_delete' ) && array() === deletion_storage_operations( $clean_db, 'drive_delete' ) && array() === deletion_storage_operations( $clean_db, 'attachment_delete' ) && array() === deletion_storage_operations( $clean_db, 'caption_delete' ) && ! $GLOBALS['cleanup_scheduled'], 'Reference-only completion has no physical provider effect or scheduled retry.' );

// Unknown managed source types stay unsupported and never reach deletion.
list( $unsupported_db, $unsupported_service ) = media_finalizer_pair();
$unsupported_db->versions[1]['source_type']   = 'unsupported_managed_source';
$unsupported_db->versions[1]['source_value']  = 'synthetic-unsupported-reference';
$unsupported_result                           = $unsupported_service->finalize_pending_deletions( array( 1, 2 ) );
deletion_assert( is_wp_error( $unsupported_result ) && true === $unsupported_result->get_error_data()['retryable'] && 'library_provider_delete_unsupported' === $unsupported_result->get_error_data()['failures'][0]['code'] && isset( $unsupported_db->versions[1] ) && ! isset( $unsupported_db->versions[2] ), 'An unknown managed type retains its row as unsupported while the independent reference-only row completes.' );
$unsupported_binding_lookups = deletion_storage_operations( $unsupported_db, 'binding_lookup' );
deletion_assert( array() === deletion_storage_operations( $unsupported_db, 'provider_delete' ) && 1 === count( $unsupported_binding_lookups ) && false !== strpos( $unsupported_binding_lookups[0][1], 'youtube_video_version_id = 2' ) && $GLOBALS['cleanup_scheduled'], 'The unsupported row enters no binding/provider cleanup, while the independent row and established retry path continue.' );

// Mixed transient and coordination failures remain retryable as a batch.
list( $mixed_db, $mixed_service )      = media_finalizer_pair();
$mixed_db->versions[1]['source_type']  = 'local_file';
$mixed_db->versions[1]['source_value'] = 'free-library/1.pdf';
$mixed_db->caption_lookup_failure      = 'false';
$GLOBALS['cleanup_scheduled']          = false;
$mixed_result                          = $mixed_service->finalize_pending_deletions( array( 1, 2 ) );
deletion_assert( is_wp_error( $mixed_result ) && true === $mixed_result->get_error_data()['retryable'] && array( 'reference_write_coordination_required', 'library_caption_cleanup_lookup_failed' ) === array_column( $mixed_result->get_error_data()['failures'], 'code' ), 'A transient caption lookup failure makes a mixed coordination batch retryable.' );
deletion_assert( isset( $mixed_db->versions[1], $mixed_db->versions[2] ) && $GLOBALS['cleanup_scheduled'], 'Mixed failures retain both rows and schedule the existing retry.' );

list( $direct_mixed_db, $direct_mixed_service ) = media_finalizer_pair( false );
$direct_mixed_db->versions[1]['source_type']    = 'local_file';
$direct_mixed_db->versions[1]['source_value']   = 'free-library/1.pdf';
$direct_mixed_db->caption_lookup_failure        = 'false';
$GLOBALS['cleanup_scheduled']                   = false;
deletion_assert( true === $direct_mixed_service->delete_versions( array( 1, 2 ), 0 ) && isset( $direct_mixed_db->versions[1], $direct_mixed_db->versions[2] ) && $GLOBALS['cleanup_scheduled'], 'The postcommit delete_versions caller schedules a mixed coordination and transient batch.' );

foreach ( array(
	'exact_coordination_deferral' => array( new WP_Error( 'library_media_cleanup_pending', 'PRIVATE_MEDIA_SENTINEL', array( 'retryable' => false ) ), false ),
	'wrong_retry_type'            => array( new WP_Error( 'library_media_cleanup_pending', 'PRIVATE_MEDIA_SENTINEL', array( 'retryable' => 'false' ) ), true ),
	'missing_retry_data'          => array( new WP_Error( 'library_media_cleanup_pending', 'PRIVATE_MEDIA_SENTINEL' ), true ),
	'unknown_error'               => array( new WP_Error( 'unknown_cleanup_error', 'PRIVATE_MEDIA_SENTINEL', array( 'retryable' => false ) ), true ),
	'malformed_false'             => array( false, true ),
	'malformed_string'            => array( 'invalid cleanup result', true ),
	'malformed_null'              => array( null, true ),
) as $result_case => $expected ) {
	foreach ( array( 'cancel', 'delete' ) as $caller ) {
		list( $caller_db, $caller_service ) = media_finalizer_pair( false );
		if ( 'cancel' === $caller ) {
			$caller_db->versions[1]['source_type']  = 'local_file';
			$caller_db->versions[1]['source_value'] = 'free-library/1.pdf';
		}
		$caller_service->finalizer_result     = $expected[0];
		$caller_service->finalizer_result_set = true;
		$GLOBALS['cleanup_scheduled']         = false;
		$caller_result                        = 'cancel' === $caller
			? $caller_service->cancel_staged_upload( 1, 7 )
			: $caller_service->delete_versions( array( 1 ), 0 );
		deletion_assert( ( 'cancel' === $caller ? is_array( $caller_result ) && true === $caller_result['deleted'] : true === $caller_result ) && $expected[1] === $GLOBALS['cleanup_scheduled'], 'Direct ' . $caller . ' caller handles ' . $result_case . ' with the exact retry scheduling rule.' );
	}
}
$media_previous_db  = $GLOBALS['wpdb'];
$media_log          = tempnam( sys_get_temp_dir(), 'fl-media-cleanup-' );
$media_previous_log = ini_get( 'error_log' );
ini_set( 'error_log', $media_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Keep synthetic diagnostics private for the CLI assertion.
foreach ( array( 'provider_throw', 'provider_error', 'provider_false', 'guard_throw', 'guard_error', 'guard_null', 'tombstone', 'checkpoint_throw', 'checkpoint_diagnostic', 'schedule_throw', 'dedup_throw' ) as $fault ) {
	list( $fault_db, $fault_service, $fault_storage ) = media_finalizer_pair();
	$fault_storage->fault                             = str_starts_with( $fault, 'provider_' ) ? substr( $fault, 9 ) : '';
	if ( str_starts_with( $fault, 'provider_' ) ) {
		$fault_db->versions[1]['source_type']  = 'local_file';
		$fault_db->versions[1]['source_value'] = 'free-library/1.pdf';
	}
	$fault_service->guard_fault        = str_starts_with( $fault, 'guard_' ) ? substr( $fault, 6 ) : ( 'tombstone' === $fault || str_starts_with( $fault, 'provider_' ) ? '' : 'error' );
	$fault_db->tombstone_throw         = 'tombstone' === $fault;
	$fault_db->checkpoint_fault        = str_starts_with( $fault, 'checkpoint_' ) ? substr( $fault, 11 ) : '';
	$GLOBALS['cleanup_schedule_fault'] = 'schedule_throw' === $fault ? 'schedule' : ( 'dedup_throw' === $fault ? 'dedup' : '' );
	$fault_result                      = $fault_service->finalize_pending_deletions( array( 1, 2 ) );
	deletion_assert( is_wp_error( $fault_result ) && 'library_media_cleanup_pending' === $fault_result->get_error_code() && isset( $fault_db->versions[1] ) && ! isset( $fault_db->versions[2] ), $fault . ' retains the failed row and completes the independent second row.' );
	$failure = $fault_result->get_error_data()['failures'][0];
	deletion_assert( 1 === $failure['version_id'] && 'Physical media cleanup could not be completed.' === $failure['message'] && ! str_contains( wp_json_encode( array( $fault_result->get_error_data(), $fault_db->versions ) ), 'PRIVATE_MEDIA_SENTINEL' ), 'Failure payload and retained metadata contain fixed diagnostics only.' );
	$is_provider_deferral = str_starts_with( $fault, 'provider_' );
	deletion_assert( ( 'reference_write_coordination_required' === $failure['code'] ) === $is_provider_deferral && ( false === $fault_result->get_error_data()['retryable'] ) === $is_provider_deferral, 'Physical provider faults are suppressed into non-retryable coordination deferrals while other failures stay retryable.' );
	if ( $is_provider_deferral ) {
		deletion_assert( array() === deletion_storage_operations( $fault_db, 'provider_delete' ) && ! $GLOBALS['cleanup_scheduled'], 'False/error/throw provider settings are never reached and do not schedule a repeat deferral.' );
	}
	if ( '' === $fault_db->checkpoint_fault ) {
		$metadata = json_decode( $fault_db->versions[1]['source_metadata'], true );
		deletion_assert( $failure['code'] === $metadata['delete_pending']['last_error'], 'The failure checkpoint stores the sanitized code rather than a provider message.' );
	}
}
foreach ( array( 'prepare_throw', 'throw', 'diagnostic', 'false', 'null', 'string', 'duplicate', 'foreign', 'invalid_id', 'attached', 'ready', 'source', 'row' ) as $fault ) {
	list( $fault_db, $fault_service ) = media_finalizer_pair();
	$fault_db->pending_fault          = $fault;
	$fault_rows                       = $fault_db->versions;
	$fault_result                     = $fault_service->finalize_pending_deletions( array( 1, 2 ) );
	deletion_assert( is_wp_error( $fault_result ) && 'library_pending_delete_lookup_failed' === $fault_result->get_error_code() && $fault_rows === $fault_db->versions && $GLOBALS['cleanup_scheduled'], $fault . ' rejects the whole malformed lookup before any row mutation and attempts retry scheduling.' );
	deletion_assert( array() === deletion_storage_operations( $fault_db, 'failure_checkpoint' ) && array() === deletion_storage_operations( $fault_db, 'delete' ), 'Malformed batches never begin finalization.' );
}
foreach ( array( 'active', 'unknown' ) as $fault ) {
	list( $fault_db, $fault_service )    = media_finalizer_pair();
	$fault_db->transaction_active        = true;
	$fault_db->transaction_probe_unknown = 'unknown' === $fault;
	$fault_rows                          = $fault_db->versions;
	$fault_result                        = $fault_service->finalize_pending_deletions( array( 1, 2 ) );
	deletion_assert( is_wp_error( $fault_result ) && 'library_media_cleanup_transaction_unready' === $fault_result->get_error_code() && $fault_db->transaction_active && $fault_rows === $fault_db->versions && ! $GLOBALS['cleanup_scheduled'] && array() === deletion_controls( $fault_db ) && array() === deletion_storage_operations( $fault_db, 'pending_lookup' ), 'Active or unknown cleanup preserves incoming rows and caller transaction without lookup, control or scheduling.' );
}
foreach ( array( 'delete', 'cancel', 'all' ) as $caller ) {
	list( $fault_db, $fault_service )          = media_finalizer_pair( false );
	$fault_db->versions[1]['provider_managed'] = 1;
	if ( 'cancel' === $caller ) {
		$fault_db->versions[1]['source_type']  = 'local_file';
		$fault_db->versions[1]['source_value'] = 'free-library/1.pdf';
	}
	$fault_service->finalizer_throw = true;
	$fault_result                   = 'cancel' === $caller ? $fault_service->cancel_staged_upload( 1, 7 ) : ( 'all' === $caller ? $fault_service->delete_all_media_for_item( 0 ) : $fault_service->delete_versions( array( 1 ), 0 ) );
	deletion_assert(
		( 'cancel' === $caller ? array(
			'deleted' => true,
			'file_id' => 1,
		) : true ) === $fault_result && ! $fault_db->transaction_active && 'pending_delete' === $fault_db->versions[1]['readiness_status'] && $GLOBALS['cleanup_scheduled'] && 2 === count( deletion_controls( $fault_db ) ),
		'Every direct caller keeps committed logical success and its tombstone after a finalizer exception.'
	);
}
// One shared control matrix proves both owned media-deletion closures.
foreach ( array( 'versions', 'all' ) as $control_caller ) {
	foreach ( array( 'start', 'commit' ) as $phase ) {
		foreach ( array( 'false_applied', 'diagnostic_applied', 'bool', 'string', 'count', 'throw_applied', 'unknown', 'active', 'idle' ) as $fault ) {
			if ( ( 'start' === $phase && 'active' === $fault ) || ( 'commit' === $phase && 'idle' === $fault ) ) {
				continue;
			}
			list( $fault_db, $fault_service )   = media_finalizer_pair( false );
			$fault_db->control_faults[ $phase ] = $fault;
			$fault_db->suppress_errors          = true;
			$fault_result                       = 'all' === $control_caller ? $fault_service->delete_all_media_for_item( 0 ) : $fault_service->delete_versions( array( 1 ), 0 );
			deletion_assert( is_wp_error( $fault_result ) && ( 'commit' === $phase ? 'library_media_delete_commit_failed' : 'library_media_delete_transaction_failed' ) === $fault_result->get_error_code() && $fault_db->suppress_errors && array() === deletion_storage_operations( $fault_db, 'direct_finalize' ), 'Malformed/applied controls never finalize and restore the prior suppression state.' );
			if ( 'commit' === $phase || 'unknown' === $fault ) {
				deletion_assert( 'unverified' === $fault_result->get_error_data()['transaction_outcome'], 'An uncertain commit or unknown closure explicitly marks transaction outcome unverified.' );
			}
			$expected_controls = 'start' === $phase ? 1 : 2;
			if ( 'unknown' !== $fault && ( 'start' === $phase ? 'idle' !== $fault : 'active' === $fault ) ) {
				++$expected_controls;
			}
			deletion_assert( count( deletion_controls( $fault_db ) ) === $expected_controls, 'Closure attempts at most one rollback and only for currently proved active owned work.' );
		}
	}
}
foreach ( array( 'cancel', 'all' ) as $caller ) {
	list( $fault_db, $fault_service )          = media_finalizer_pair( false );
	$fault_db->versions[1]['provider_managed'] = 1;
	if ( 'cancel' === $caller ) {
		$fault_db->versions[1]['source_type']  = 'local_file';
		$fault_db->versions[1]['source_value'] = 'free-library/1.pdf';
	}
	$fault_db->control_faults['commit'] = 'false_applied';
	$fault_result                       = 'cancel' === $caller ? $fault_service->cancel_staged_upload( 1, 7 ) : $fault_service->delete_all_media_for_item( 0 );
	deletion_assert( is_wp_error( $fault_result ) && 'library_media_delete_commit_failed' === $fault_result->get_error_code() && 'unverified' === $fault_result->get_error_data()['transaction_outcome'] && ! $fault_db->transaction_active && 2 === count( deletion_controls( $fault_db ) ) && array() === deletion_storage_operations( $fault_db, 'direct_finalize' ), 'Every direct caller refuses physical cleanup after an applied but unverified commit.' );
}
foreach ( array( 'cancel', 'owned', 'borrowed' ) as $caller ) {
	list( $fault_db, $fault_service ) = media_finalizer_pair( false );
	$fault_db->row_throw              = 'cancel' === $caller;
	$fault_db->staging_throw          = 'cancel' !== $caller;
	$fault_db->transaction_active     = 'borrowed' === $caller;
	$caught                           = null;
	try {
		if ( 'cancel' === $caller ) {
			$fault_service->cancel_staged_upload( 1, 7 );
		} else {
			$fault_service->delete_versions( array( 1 ), 0, 'borrowed' === $caller );
		}
	} catch ( Throwable $error ) {
		$caught = $error;
	}
	deletion_assert( $caught instanceof RuntimeException && 'PRIVATE_MEDIA_SENTINEL' === $caught->getMessage() && ( 'borrowed' === $caller ) === $fault_db->transaction_active && ( 'borrowed' === $caller ? 0 : 2 ) === count( deletion_controls( $fault_db ) ), 'Unexpected precommit exceptions preserve their original convention after only owned safe rollback.' );
}
// Clean default batches finish without manufacturing a retry failure.
list( $fault_db, $fault_service )  = media_finalizer_pair();
$GLOBALS['cleanup_schedule_fault'] = 'schedule';
$fault_result                      = $fault_service->finalize_pending_deletions();
deletion_assert( true === $fault_result && array() === $fault_db->versions && ! $GLOBALS['cleanup_scheduled'], 'A completed default batch stays successful even when the retry hook would throw.' );

// A full window of permanently deferred managed tombstones must not starve
// later finalizable rows: the default batch continues after the previous
// window and wraps once a short batch reaches the end.
list( $starvation_db, $starvation_service ) = media_finalizer_pair();
$GLOBALS['deletion_options']                = array();
$starvation_db->versions                   = array();
for ( $id = 1; $id <= 100; $id++ ) {
	$starvation_db->versions[ $id ] = array(
		'id'                => $id,
		'item_id'           => 0,
		'author_id'         => 7,
		'source_type'       => 'local_file',
		'source_value'      => 'free-library/' . $id . '.pdf',
		'provider_managed'  => 1,
		'source_metadata'   => '{}',
		'readiness_status'  => 'pending_delete',
		'source_version_id' => null,
	);
}
$starvation_db->versions[101] = array(
	'id'                => 101,
	'item_id'           => 0,
	'author_id'         => 7,
	'source_type'       => 'youtube',
	'source_value'      => 'video-101',
	'provider_managed'  => 1,
	'source_metadata'   => '{}',
	'readiness_status'  => 'pending_delete',
	'source_version_id' => null,
);
$starvation_first = $starvation_service->finalize_pending_deletions();
deletion_assert(
	is_wp_error( $starvation_first ) && 'library_media_cleanup_pending' === $starvation_first->get_error_code()
		&& isset( $starvation_db->versions[101] )
		&& 100 === (int) ( $GLOBALS['deletion_options'][ 'free_library_media_finalizer_cursor' ] ?? 0 ),
	'One full window of permanently deferred tombstones is processed and the cursor advances past it.'
);
$starvation_second = $starvation_service->finalize_pending_deletions();
deletion_assert(
	true === $starvation_second
		&& ! isset( $starvation_db->versions[101] )
		&& 0 === (int) ( $GLOBALS['deletion_options'][ 'free_library_media_finalizer_cursor' ] ?? -1 ),
	'The next default batch reaches the finalizable row after the deferred window and wraps the cursor.'
);
foreach ( array( 'false', 'last_error', 'throw', 'unknown' ) as $fault ) {
	list( $fault_db, $fault_service )     = media_finalizer_pair( false );
	$fault_db->control_failures['commit'] = 'false';
	if ( 'unknown' === $fault ) {
		$fault_db->control_faults['commit'] = 'unknown';
	} else {
		$fault_db->control_failures['rollback'] = $fault;
	}
	$fault_result = $fault_service->delete_versions( array( 1 ), 0 );
	deletion_assert( is_wp_error( $fault_result ) && 'library_media_delete_commit_failed' === $fault_result->get_error_code() && 'unverified' === $fault_result->get_error_data()['transaction_outcome'] && $fault_db->transaction_active && isset( $fault_db->versions[1] ) && array() === deletion_storage_operations( $fault_db, 'provider_delete' ), 'Failed or unknown owned closure retains rows and assets with finite unverified outcome.' );
}
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read only the private synthetic diagnostic file.
deletion_assert( ! str_contains( file_get_contents( $media_log ), 'PRIVATE_MEDIA_SENTINEL' ), 'Cleanup logs contain no injected provider or database diagnostics.' );
ini_set( 'error_log', $media_previous_log ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- Restore the CLI diagnostic destination.
unlink( $media_log ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove the private synthetic diagnostic file.
$GLOBALS['wpdb'] = $media_previous_db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the isolated fixture double only.

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- One further double for the source-link tables.
/** A site with the source link tables installed. */
class Deletion_Link_DB extends FL_Deletion_DB {
	/** @var bool Whether the link delete fails. */
	public $link_delete_fails = false;

	public function get_results( $query, $output = null ) {
		return str_starts_with( $query, 'SHOW TABLES LIKE' ) ? array( array( 'table' => 'links' ) ) : parent::get_results( $query, $output );
	}

	public function query( $query ) {
		if ( str_starts_with( $query, 'DELETE FROM wp_free_library_source_link' ) ) {
			$this->operations[] = array( 'link_delete', $query, $this->transaction_active );
			$this->last_error   = $this->link_delete_fails ? 'failed' : '';
			return $this->link_delete_fails ? false : 1;
		}
		return parent::query( $query );
	}
}
// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
$linked_previous_db                                                 = $GLOBALS['wpdb'];
$GLOBALS['deletion_options']['free_library_source_boundary_schema'] = array( 'ready' );
foreach ( array( false, true ) as $link_delete_fails ) {
	$link_db                    = new Deletion_Link_DB();
	$link_db->link_delete_fails = $link_delete_fails;
	$link_db->versions          = array(
		1 => array(
			'id'                => 1,
			'item_id'           => 10,
			'author_id'         => 7,
			'file_type'         => 'application/pdf',
			'source_type'       => 'source_object',
			'source_value'      => '00000000-0000-4000-8000-000000000001',
			'provider_managed'  => 0,
			'source_version_id' => null,
			'source_metadata'   => null,
			'readiness_status'  => 'ready',
			'is_primary'        => 1,
		),
	);
	$GLOBALS['wpdb']            = $link_db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolated fixture double.
	$link_result                = $media->delete_versions( array( 1 ), 10 );
	$link_deletes               = array_values( array_filter( $link_db->operations, static fn( $row ) => 'link_delete' === $row[0] ) );
	if ( $link_delete_fails ) {
		deletion_assert( is_wp_error( $link_result ) && 'library_version_link_delete_failed' === $link_result->get_error_code() && isset( $link_db->versions[1] ) && 'ready' === $link_db->versions[1]['readiness_status'], 'A link that cannot be removed keeps its version.' );
		continue;
	}
	deletion_assert( true === $link_result && ! isset( $link_db->versions[1] ), 'A linked version is deleted like any other.' );
	deletion_assert( 2 === count( $link_deletes ) && str_contains( $link_deletes[0][1], 'source_link_events' ) && str_starts_with( $link_deletes[1][1], 'DELETE FROM wp_free_library_source_links ' ) && true === $link_deletes[0][2] && true === $link_deletes[1][2], 'Its link and history go inside the deletion transaction.' );
}
$GLOBALS['wpdb'] = $linked_previous_db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the fixture double.
unset( $GLOBALS['deletion_options']['free_library_source_boundary_schema'] );

fwrite( STDOUT, "Media deletion lifecycle tests passed.\n" );

<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'DAY_IN_SECONDS', 86400 );

$GLOBALS['reading_workspace_assertions'] = 0;
$GLOBALS['reading_workspace_routes'] = array();
$GLOBALS['reading_workspace_logged_in'] = true;
$GLOBALS['reading_workspace_user_id'] = 7;
$GLOBALS['reading_workspace_access_allowed'] = true;
$GLOBALS['reading_workspace_access_calls'] = array();
$GLOBALS['reading_workspace_principal_reads'] = 0;
$GLOBALS['reading_workspace_schema_reads']      = 0;
$GLOBALS['reading_workspace_manage_collection'] = false;
$GLOBALS['reading_workspace_slug_permalink_calls'] = 0;
$GLOBALS['reading_workspace_id_permalink_calls']   = 0;
$GLOBALS['reading_workspace_timezone']          = 'UTC';
$GLOBALS['reading_workspace_schema'] = array(
    'progress_table' => true,
    'annotations_table' => true,
    'tags_column' => true,
    'sort_key_column' => true,
    'item_location_index' => true,
    'ready' => true,
);

final class WP_Error {
    private $code;
    private $message;
    private $data;

    public function __construct( $code, $message = '', $data = array() ) {
        $this->code = $code;
        $this->message = $message;
        $this->data = $data;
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
}

final class WP_REST_Response {
    public $data;
    public $status;
    public $headers = array();

    public function __construct( $data, $status = 200 ) {
        $this->data = $data;
        $this->status = (int) $status;
    }

    public function header( $key, $value ) {
        $this->headers[ $key ] = $value;
    }

    public function get_header( $key ) {
        return $this->headers[ $key ] ?? null;
    }
}

final class WP_REST_Server {
    const READABLE = 'READABLE';
    const EDITABLE = 'EDITABLE';
    const CREATABLE = 'CREATABLE';
    const DELETABLE = 'DELETABLE';
}

final class Reading_Workspace_Request implements ArrayAccess {
    private $params;

    public function __construct( array $params = array() ) {
        $this->params = $params;
    }

    public function get_param( $name ) {
        return $this->params[ $name ] ?? null;
    }

    public function get_params() {
        return $this->params;
    }

    #[\ReturnTypeWillChange]
    public function offsetExists( $offset ) {
        return array_key_exists( $offset, $this->params );
    }

    #[\ReturnTypeWillChange]
    public function offsetGet( $offset ) {
        return $this->params[ $offset ] ?? null;
    }

    #[\ReturnTypeWillChange]
    public function offsetSet( $offset, $value ) {
        $this->params[ $offset ] = $value;
    }

    #[\ReturnTypeWillChange]
    public function offsetUnset( $offset ) {
        unset( $this->params[ $offset ] );
    }
}

final class Free_Library_REST_API {
    public static function instance() {
        return new self();
    }

    public function get_namespace() {
        return 'free-library/v1';
    }
}

final class Free_Library_Database {
    public static function instance() {
        return new self();
    }

    public function get_table_name( $name ) {
        return 'wp_free_library_' . $name;
    }

    public function reading_workspace_schema_status() {
		++$GLOBALS['reading_workspace_schema_reads'];
        return $GLOBALS['reading_workspace_schema'];
    }
}

final class Reading_Workspace_WPDB {
    public $insert_id = 0;
    public $last_error = '';
    public $last_query = '';
    public $last_args = array();
    public $insert_calls = array();
    public $update_calls = array();
    public $delete_calls = array();
    public $schema_writes = array();
	/**
	 * Recorded database calls.
	 *
	 * @var array<int,array<string,string>>
	 */
	public $database_calls = array();
    public $version;
    public $item;
    public $annotation;
    public $progress;
	/**
	 * Stored progress rows used by list-read fixtures.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public $progress_list   = array();
    public $annotation_list = array();

	/**
	 * Controlled annotation insert result.
	 *
	 * @var mixed
	 */
	public $annotation_insert_result = 1;
	/**
	 * Controlled annotation insert ID.
	 *
	 * @var mixed
	 */
	public $annotation_insert_id = 501;
	/**
	 * Controlled annotation insert error.
	 *
	 * @var string
	 */
	public $annotation_insert_last_error = '';
	/**
	 * Fields drifted before a created annotation is read back.
	 *
	 * @var array<string,mixed>
	 */
	public $annotation_insert_readback_drift = array();
	/**
	 * Controlled annotation update result.
	 *
	 * @var mixed
	 */
	public $annotation_update_result = 1;
	/**
	 * Controlled annotation update error.
	 *
	 * @var string
	 */
	public $annotation_update_last_error = '';
	/**
	 * Fields drifted after an annotation update.
	 *
	 * @var array<string,mixed>
	 */
	public $annotation_update_readback_drift = array();
	/**
	 * Controlled annotation delete result.
	 *
	 * @var mixed
	 */
	public $annotation_delete_result = 1;
	/**
	 * Controlled annotation delete error.
	 *
	 * @var string
	 */
	public $annotation_delete_last_error = '';
	/**
	 * Row state applied immediately before a delete attempt.
	 *
	 * @var array<string,mixed>|null
	 */
	public $annotation_before_delete = null;
	/**
	 * Whether to apply the pre-delete competitor state.
	 *
	 * @var bool
	 */
	public $annotation_before_delete_enabled = false;
	/**
	 * Row reinserted or moved immediately after a matching delete.
	 *
	 * @var array<string,mixed>|null
	 */
	public $annotation_after_delete = null;
	/**
	 * Whether to apply the post-delete competitor row.
	 *
	 * @var bool
	 */
	public $annotation_after_delete_enabled = false;
	/**
	 * Optional global by-ID readback result override.
	 *
	 * @var mixed
	 */
	public $annotation_global_read_row = null;
	/**
	 * Whether the global by-ID row override is active.
	 *
	 * @var bool
	 */
	public $annotation_global_read_override = false;
	/**
	 * Controlled global by-ID read error.
	 *
	 * @var string
	 */
	public $annotation_global_read_last_error = '';
	/**
	 * Global by-ID query observations.
	 *
	 * @var array<int,array{query:string,args:array<int,mixed>}>
	 */
	public $absence_calls                  = array();
    public $fail_version_row = false;
    public $fail_item_row = false;
    public $fail_annotation_row = false;
    public $fail_annotation_row_on_call = 0;
    public $missing_annotation_row_on_call = 0;
	/**
	 * Whether to return an annotation row despite its requested owner or ID fields.
	 *
	 * @var bool
	 */
	public $annotation_owned_read_override = false;
    public $annotation_row_calls = 0;
    public $fail_progress_row = false;
    public $fail_progress_row_on_call = 0;
    public $missing_progress_row_on_call = 0;
    public $progress_row_calls = 0;
	/**
	 * Controlled progress insert result.
	 *
	 * @var mixed
	 */
	public $progress_insert_result = 1;
	/**
	 * Controlled progress insert ID.
	 *
	 * @var mixed
	 */
	public $progress_insert_id = 501;
	/**
	 * Controlled progress insert error.
	 *
	 * @var string
	 */
	public $progress_insert_last_error = '';
	public $progress_race_row = null;
	public $annotation_count = 0;
	/**
	 * Controlled progress update result.
	 *
	 * @var mixed
	 */
	public $progress_update_result = 1;
	/**
	 * Controlled progress update error.
	 *
	 * @var string
	 */
	public $progress_update_last_error = '';
	/**
	 * Progress row fields to change on readback.
	 *
	 * @var array<string,mixed>
	 */
	public $progress_readback_drift = array();
    public $fail_progress_results = false;
    public $fail_annotation_results = false;
    public $fail_collection_col = false;

    public function __construct() {
        $this->reset();
    }

	/** Resets the mock database to its initial state. */
	public function reset() {
		$this->insert_id  = 0;
		$this->last_error = '';
		$this->last_query = '';
		$this->last_args  = array();

		$this->insert_calls    = array();
		$this->update_calls    = array();
		$this->delete_calls    = array();
		$this->schema_writes   = array();
		$this->database_calls  = array();
		$this->version         = (object) array(
			'id'                => 91,
			'item_id'           => 41,
			'readiness_status'  => 'ready',
			'file_type'         => 'application/pdf',
			'original_filename' => 'research.pdf',
		);
		$this->item            = (object) array(
			'id'         => 41,
			'status'     => 'publish',
			'visibility' => 'private',
			'author_id'  => 3,
		);
		$this->annotation      = null;
		$this->progress        = null;
		$this->progress_list   = array();
		$this->annotation_list = array();

		$this->fail_version_row               = false;
		$this->fail_item_row                  = false;
		$this->fail_annotation_row            = false;
		$this->fail_annotation_row_on_call    = 0;
		$this->missing_annotation_row_on_call = 0;

		$this->annotation_row_calls         = 0;
		$this->fail_progress_row            = false;
		$this->fail_progress_row_on_call    = 0;
		$this->missing_progress_row_on_call = 0;
		$this->progress_row_calls           = 0;
		$this->progress_insert_result       = 1;
		$this->progress_insert_id           = 501;
		$this->progress_insert_last_error   = '';
		$this->progress_race_row         = null;
		$this->annotation_count          = 0;
		$this->progress_update_result       = 1;
		$this->progress_update_last_error   = '';
		$this->progress_readback_drift      = array();
		$this->fail_progress_results        = false;
		$this->fail_annotation_results      = false;
		$this->fail_collection_col          = false;
		$this->reset_annotation_controls();
	}

	/** Resets controlled annotation database outcomes. */
	private function reset_annotation_controls(): void {
		$this->annotation_insert_result          = 1;
		$this->annotation_insert_id              = 501;
		$this->annotation_insert_last_error      = '';
		$this->annotation_insert_readback_drift  = array();
		$this->annotation_update_result          = 1;
		$this->annotation_update_last_error      = '';
		$this->annotation_update_readback_drift  = array();
		$this->annotation_delete_result          = 1;
		$this->annotation_delete_last_error      = '';
		$this->annotation_before_delete          = null;
		$this->annotation_before_delete_enabled  = false;
		$this->annotation_after_delete           = null;
		$this->annotation_after_delete_enabled   = false;
		$this->annotation_global_read_row        = null;
		$this->annotation_global_read_override   = false;
		$this->annotation_global_read_last_error = '';
		$this->absence_calls                     = array();
		$this->annotation_owned_read_override    = false;
	}

    public function prepare( $query, ...$args ) {
		$this->database_calls[] = array(
			'method' => 'prepare',
			'query'  => (string) $query,
		);
		$this->last_query       = (string) $query;
        $this->last_args = $args;

        return (string) $query;
    }

    public function esc_like( $value ) {
        return addcslashes( (string) $value, '_%\\' );
    }

    public function get_row( $query, $output = null ) {
		$this->database_calls[] = array(
			'method' => 'get_row',
			'query'  => (string) $query,
		);
		$this->last_error       = '';

		if ( 'SELECT id FROM %i WHERE id = %d LIMIT 1' === preg_replace( '/\\s+/', ' ', trim( (string) $query ) ) ) {
			$this->absence_calls[] = array(
				'query' => (string) $query,
				'args'  => $this->last_args,
			);
			if ( '' !== $this->annotation_global_read_last_error ) {
				$this->last_error = $this->annotation_global_read_last_error;
				return null;
			}
			if ( $this->annotation_global_read_override ) {
				return $this->annotation_global_read_row;
			}
			$requested_id = $this->last_args[1] ?? null;
			if ( is_array( $this->annotation ) && array_key_exists( 'id', $this->annotation ) && (string) $this->annotation['id'] === (string) $requested_id ) {
				return array( 'id' => $this->annotation['id'] );
			}
			return null;
		}

        if ( false !== strpos( $query, 'free_library_item_versions' ) ) {
            if ( $this->fail_version_row ) {
                $this->last_error = 'secret version row SQL detail';
                return null;
            }
            return $this->version;
        }
        if ( false !== strpos( $query, 'free_library_items' ) && false === strpos( $query, 'reading_annotations' ) ) {
            if ( $this->fail_item_row ) {
                $this->last_error = 'secret item row SQL detail';
                return null;
            }
            return $this->item;
        }
        if ( false !== strpos( $query, 'AS note_count' ) ) {
            // The counts keep the member scope the list uses, and the items
            // join is a LEFT JOIN: an annotation whose item was removed has no
            // joined title for the search to match.
            $rows = array_values(
                array_filter(
                    $this->annotation_list,
                    function ( $row ) {
                        return (int) ( $row['user_id'] ?? 0 ) === (int) ( $this->last_args[0] ?? 0 );
                    }
                )
            );
            foreach ( $this->last_args as $arg ) {
                if ( ! is_string( $arg ) ) {
                    continue;
                }
                if ( 1 === preg_match( '/^%(.*)%$/s', $arg, $matches ) ) {
                    $needle = trim( $matches[1], '"' );
                    $rows   = array_values(
                        array_filter(
                            $rows,
                            function ( $row ) use ( $needle ) {
                                $joined = (int) ( $row['item_id'] ?? 0 ) === (int) ( $this->item->id ?? 0 )
                                    ? $row
                                    : array_merge( $row, array( 'item_title' => null, 'item_slug' => null ) );
                                $searchable = array(
                                    $joined['item_title'] ?? '',
                                    $joined['annotation_type'] ?? '',
                                    $joined['selected_text'] ?? '',
                                    $joined['note'] ?? '',
                                    $joined['citation_text'] ?? '',
                                    $joined['tags'] ?? '',
                                );
                                return false !== stripos( implode( ' ', $searchable ), $needle );
                            }
                        )
                    );
                }
            }
            $counts         = array( 'note_count' => 0, 'highlight_count' => 0, 'bookmark_count' => 0, 'citation_count' => 0 );
            $displayed_note = static function ( $row ) {
                return '' !== trim( (string) ( $row['selected_text'] ?? '' ) ) && '' !== trim( (string) ( $row['note'] ?? '' ) );
            };
            foreach ( $rows as $row ) {
                $type = $displayed_note( $row ) ? 'note' : (string) ( $row['annotation_type'] ?? '' );
                if ( isset( $counts[ $type . '_count' ] ) ) {
                    $counts[ $type . '_count' ]++;
                }
            }
            return $counts;
        }
        if ( false !== strpos( $query, 'free_library_reading_annotations' ) ) {
            $this->annotation_row_calls++;
            if ( $this->fail_annotation_row || $this->fail_annotation_row_on_call === $this->annotation_row_calls ) {
                $this->last_error = 'secret annotation row SQL detail';
                return null;
            }
            if ( $this->missing_annotation_row_on_call === $this->annotation_row_calls ) {
                return null;
            }
			$requested_annotation_id = $this->last_args[0] ?? null;
			if (
				! is_array( $this->annotation )
				|| ( ! $this->annotation_owned_read_override && (int) $this->annotation['id'] !== (int) $requested_annotation_id )
				|| ( ! $this->annotation_owned_read_override && 0 !== ( (int) $this->annotation['user_id'] <=> get_current_user_id() ) )
			) {
                return null;
            }
			if ( 2 === $this->annotation_row_calls && $this->annotation_update_readback_drift ) {
				$this->annotation = array_merge( $this->annotation, $this->annotation_update_readback_drift );
			}
			if ( 1 === $this->annotation_row_calls && $this->annotation_insert_readback_drift ) {
				$this->annotation = array_merge( $this->annotation, $this->annotation_insert_readback_drift );
			}
            return $this->annotation;
        }
        if ( false !== strpos( $query, 'free_library_reading_progress' ) ) {
            $this->progress_row_calls++;
            if ( $this->fail_progress_row || $this->fail_progress_row_on_call === $this->progress_row_calls ) {
                $this->last_error = 'secret progress row SQL detail';
                return null;
            }
            if ( $this->missing_progress_row_on_call === $this->progress_row_calls ) {
                return null;
            }
			if ( 2 === $this->progress_row_calls && $this->progress_readback_drift ) {
				$this->progress = array_merge( $this->progress, $this->progress_readback_drift );
			}
            if ( ! is_array( $this->progress ) || (int) $this->progress['user_id'] !== get_current_user_id() ) {
                return null;
            }
            return $this->progress;
        }
        return null;
    }

    public function get_var( $query ) {
		$this->database_calls[] = array(
			'method' => 'get_var',
			'query'  => (string) $query,
		);
		$this->last_error       = '';
		// The annotation limit counts a member's rows in one line; list totals
		// below are multi-line and carry the list's filters.
		if ( 1 === preg_match( '/\ASELECT COUNT\(\*\) FROM \S*reading_annotations WHERE user_id = (?:%d|\d+)\z/', trim( (string) $query ) ) ) {
			return (string) $this->annotation_count;
		}
		if ( false !== strpos( (string) $query, 'SELECT COUNT(*)' ) ) {
			$is_annotations = false !== strpos( (string) $query, 'free_library_reading_annotations' );
			$rows           = $is_annotations ? $this->annotation_list_rows( (string) $query ) : $this->progress_list;
			foreach ( $this->last_args as $arg ) {
				if ( ! is_string( $arg ) ) {
					continue;
				}
				if ( 1 === preg_match( '/^%(.*)%$/s', $arg, $matches ) ) {
					$needle = trim( $matches[1], '"' );
					$rows   = array_values( array_filter( $rows, static function ( $row ) use ( $needle ) { return false !== stripos( (string) json_encode( $row ), $needle ); } ) );
				}
			}
			return (string) count( $rows );
		}
        return null;
    }

	/**
	 * Apply the list's displayed-type filter to synthetic annotation rows.
	 *
	 * @param string $query Prepared list SQL.
	 * @return array<int,array<string,mixed>> Filtered rows.
	 */
	private function annotation_list_rows( string $query ): array {
		$rows           = $this->annotation_list;
		$displayed_note = static function ( $row ) {
			return '' !== trim( (string) ( $row['selected_text'] ?? '' ) ) && '' !== trim( (string) ( $row['note'] ?? '' ) );
		};
		if ( false !== strpos( $query, "a.annotation_type = 'note' OR" ) ) {
			return array_values( array_filter( $rows, static function ( $row ) use ( $displayed_note ) { return 'note' === ( $row['annotation_type'] ?? '' ) || $displayed_note( $row ); } ) );
		}
		if ( false !== strpos( $query, 'a.annotation_type = %s AND NOT' ) ) {
			$type = '';
			foreach ( $this->last_args as $arg ) {
				if ( is_string( $arg ) && in_array( $arg, array( 'bookmark', 'citation', 'highlight', 'note' ), true ) ) {
					$type = $arg;
				}
			}
			return array_values( array_filter( $rows, static function ( $row ) use ( $type, $displayed_note ) { return $type === ( $row['annotation_type'] ?? '' ) && ! $displayed_note( $row ); } ) );
		}
		return $rows;
	}

    public function get_results( $query, $output = null ) {
		$this->database_calls[] = array(
			'method' => 'get_results',
			'query'  => (string) $query,
		);
		$this->last_error       = '';
        if ( false !== strpos( $query, 'SHOW COLUMNS' ) ) {
            return array( (object) array( 'Field' => 'tags' ) );
        }
        if ( false !== strpos( $query, 'free_library_reading_annotations' ) ) {
            if ( $this->fail_annotation_results ) {
                $this->last_error = 'secret annotation list SQL detail';
                return array();
            }
            $rows = $this->annotation_list_rows( (string) $query );
            if ( 1 === preg_match( '/LIMIT %d OFFSET %d/', (string) $query ) ) {
                $limit  = (int) ( $this->last_args[ count( $this->last_args ) - 2 ] ?? 0 );
                $offset = (int) ( $this->last_args[ count( $this->last_args ) - 1 ] ?? 0 );
                return array_slice( $rows, $offset, $limit );
            }
            return $rows;
        }
        if ( false !== strpos( $query, 'free_library_reading_progress' ) ) {
            if ( $this->fail_progress_results ) {
                $this->last_error = 'secret progress list SQL detail';
                return array();
            }
            return $this->progress_list;
        }
        return array();
    }

    public function get_col( $query ) {
		$this->database_calls[] = array(
			'method' => 'get_col',
			'query'  => (string) $query,
		);
		$this->last_error       = '';
        if ( $this->fail_collection_col ) {
            $this->last_error = 'secret collection scope SQL detail';
            return array();
        }
        return array();
    }

    public function query( $query ) {
		$this->database_calls[] = array(
			'method' => 'query',
			'query'  => (string) $query,
		);
        $this->last_error = '';
		$this->schema_writes[]  = (string) $query;
        return true;
    }

    public function insert( $table, $data ) {
		$this->database_calls[] = array(
			'method' => 'insert',
			'table'  => (string) $table,
		);
        $this->last_error = '';
		$this->insert_calls[]   = array(
			'table' => $table,
			'data'  => $data,
		);
        if ( false !== strpos( $table, 'reading_progress' ) ) {
			if ( null !== $this->progress_race_row ) {
				$this->progress   = $this->progress_race_row;
				$this->insert_id  = 0;
				$this->last_error = "Duplicate entry '7-41-91' for key 'user_item_version'";
				return false;
			}
			$this->insert_id = $this->progress_insert_id;
			if ( 1 === $this->progress_insert_result && '' === $this->progress_insert_last_error ) {
				$this->progress = array_merge( array( 'id' => $this->insert_id ), $data );
			}
			$this->last_error = $this->progress_insert_last_error;
			return $this->progress_insert_result;
        } else {
			$this->insert_id = $this->annotation_insert_id;
			if ( 1 === $this->annotation_insert_result && '' === $this->annotation_insert_last_error ) {
				$this->annotation = array_merge(
					array(
						'id'         => $this->insert_id,
						'item_title' => 'Research',
						'item_slug'  => 'research',
					),
					$data
				);
			}
			$this->last_error = $this->annotation_insert_last_error;
			return $this->annotation_insert_result;
        }
    }

    public function update( $table, $data, $where, $format = null, $where_format = null ) {
		$this->database_calls[] = array(
			'method' => 'update',
			'table'  => (string) $table,
		);
        $this->last_error = '';
		$this->update_calls[]   = compact( 'table', 'data', 'where', 'format', 'where_format' );
		if ( false !== strpos( $table, 'reading_annotations' ) ) {
			if (
				1 === $this->annotation_update_result
				&& '' === $this->annotation_update_last_error
				&& is_array( $this->annotation )
				&& 0 === ( (int) $this->annotation['id'] <=> (int) ( $where['id'] ?? 0 ) )
				&& 0 === ( (int) $this->annotation['user_id'] <=> (int) ( $where['user_id'] ?? 0 ) )
				&& 0 === ( (int) $this->annotation['item_id'] <=> (int) ( $where['item_id'] ?? 0 ) )
				&& 0 === ( (int) $this->annotation['version_id'] <=> (int) ( $where['version_id'] ?? 0 ) )
			) {
				$this->annotation = array_merge( $this->annotation, $data );
			}
			$this->last_error = $this->annotation_update_last_error;
			return $this->annotation_update_result;
        }
		if ( false !== strpos( $table, 'reading_progress' ) ) {
			if ( 1 === $this->progress_update_result && '' === $this->progress_update_last_error && is_array( $this->progress ) ) {
				$this->progress = array_merge( $this->progress, $data );
			}
			$this->last_error = $this->progress_update_last_error;
			return $this->progress_update_result;
		}
        return 1;
    }

    public function delete( $table, $where, $where_format = null ) {
		$this->database_calls[] = array(
			'method' => 'delete',
			'table'  => (string) $table,
		);
        $this->last_error = '';
		$this->delete_calls[]   = compact( 'table', 'where', 'where_format' );
		if ( false !== strpos( $table, 'reading_annotations' ) ) {
			if ( $this->annotation_before_delete_enabled ) {
				$this->annotation = $this->annotation_before_delete;
			}
			if (
				1 === $this->annotation_delete_result
				&& '' === $this->annotation_delete_last_error
				&& is_array( $this->annotation )
				&& 0 === ( (int) $this->annotation['id'] <=> (int) ( $where['id'] ?? 0 ) )
				&& 0 === ( (int) $this->annotation['user_id'] <=> (int) ( $where['user_id'] ?? 0 ) )
				&& 0 === ( (int) $this->annotation['item_id'] <=> (int) ( $where['item_id'] ?? 0 ) )
				&& 0 === ( (int) $this->annotation['version_id'] <=> (int) ( $where['version_id'] ?? 0 ) )
			) {
				$this->annotation = null;
				if ( $this->annotation_after_delete_enabled ) {
					$this->annotation = $this->annotation_after_delete;
				}
			}
			$this->last_error = $this->annotation_delete_last_error;
			return $this->annotation_delete_result;
		}
		return 1;
    }
}

function get_option( $name, $fallback = false ) { return $fallback; }
function register_rest_route( $namespace, $route, $handlers ) {
    foreach ( $handlers as $handler ) {
        $GLOBALS['reading_workspace_routes'][] = array(
            'namespace' => $namespace,
            'route' => $route,
            'method' => $handler['methods'],
            'callback' => $handler['callback'][1],
            'permission' => $handler['permission_callback'][1],
        );
    }
}

function __( $value, $domain = null ) { return $value; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function is_user_logged_in() { return ! empty( $GLOBALS['reading_workspace_logged_in'] ); }
function get_current_user_id() {
    $GLOBALS['reading_workspace_principal_reads']++;
    return (int) $GLOBALS['reading_workspace_user_id'];
}
function absint( $value ) { return abs( (int) $value ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_textarea_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function wp_unslash( $value ) {
    if ( is_array( $value ) ) return array_map( 'wp_unslash', $value );
    return is_string( $value ) ? stripslashes( $value ) : $value;
}
$GLOBALS['reading_workspace_transients'] = array();
function get_transient( $key ) { return $GLOBALS['reading_workspace_transients'][ $key ] ?? false; }
function set_transient( $key, $value, $expiration = 0 ) { $GLOBALS['reading_workspace_transients'][ $key ] = $value; return true; }
function delete_transient( $key ) { unset( $GLOBALS['reading_workspace_transients'][ $key ] ); return true; }
function wp_json_encode( $value ) { return json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); }
function current_time( $type ) { return 'timestamp' === $type ? 1786579200 : '2026-08-13 00:00:00'; }
/** Returns the configured timezone for reading workspace tests.
 *
 * @return DateTimeZone Test timezone.
 */
function wp_timezone() {
	return new DateTimeZone( $GLOBALS['reading_workspace_timezone'] ?? 'UTC' );
}
function free_library_get_request_share_token( $request ) { return trim( (string) $request->get_param( 'share_token' ) ); }
/**
 * Stand-in for the helpers-loaded reader format resolver.
 *
 * This suite loads the reading controller without the plugin helper
 * bootstrap, so the finite mapping is repeated here for the paths under
 * test; the real helper has its own contract test.
 *
 * @param object $version Version row.
 * @return string Reader format.
 */
function free_library_reader_format_for_version( $version ) {
	$file_type  = strtolower( trim( (string) ( $version->file_type ?? '' ) ) );
	$extension  = strtolower( pathinfo( (string) ( $version->original_filename ?? '' ), PATHINFO_EXTENSION ) );
	$candidates = array_filter( array( $file_type, $extension ) );
	foreach ( $candidates as $candidate ) {
		if ( in_array( $candidate, array( 'pdf', 'application/pdf' ), true ) ) {
			return 'pdf';
		}
		if ( in_array( $candidate, array( 'epub', 'application/epub+zip', 'application/x-epub+zip' ), true ) ) {
			return 'epub';
		}
	}
	return '';
}
function free_library_user_can_read_collection( $collection_id ) { return ! empty( $GLOBALS['reading_workspace_manage_collection'] ); }
function free_library_is_editor_or_admin() {
    $GLOBALS['reading_workspace_access_calls'][] = array( 'item' => 41, 'operation' => 'canonical', 'token' => '' );
    return ! empty( $GLOBALS['reading_workspace_access_allowed'] );
}
function free_library_get_item_permalink_from_slug( $slug ) {
    $GLOBALS['reading_workspace_slug_permalink_calls']++;
    return '' === (string) $slug ? '' : 'https://example.test/item/' . (string) $slug . '/';
}
function free_library_get_item_permalink( $item_id_or_slug ) {
    $GLOBALS['reading_workspace_id_permalink_calls']++;
    if ( isset( $GLOBALS['wpdb'] ) && is_object( $GLOBALS['wpdb'] ) ) {
        $GLOBALS['wpdb']->get_var( 'SELECT slug FROM wp_free_library_items WHERE id = ' . (int) $item_id_or_slug );
    }
    return 'https://example.test/item/legacy-' . (int) $item_id_or_slug . '/';
}
function get_userdata( $user_id ) {
    $user_id = (int) $user_id;
    return $user_id > 0 && $user_id === (int) $GLOBALS['reading_workspace_user_id'] ? (object) array( 'ID' => $user_id ) : false;
}
function free_library_user_can_edit_item( $item, $params = array(), $user_id = 0 ) {
    unset( $item, $params );
    $user_id = (int) $user_id > 0 ? (int) $user_id : (int) $GLOBALS['reading_workspace_user_id'];
    return $user_id > 0 && $user_id === (int) $GLOBALS['reading_workspace_user_id'] && ! empty( $GLOBALS['reading_workspace_access_allowed'] );
}

function reading_workspace_assert( $condition, $label ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL: ' . $label . "\n" );
        exit( 1 );
    }
    $GLOBALS['reading_workspace_assertions']++;
}

function reading_workspace_error_is( $value, $code, $status ) {
    return $value instanceof WP_Error
        && $code === $value->get_error_code()
        && $status === (int) ( $value->get_error_data()['status'] ?? 0 );
}

function reading_workspace_reset() {
    $GLOBALS['wpdb']->reset();
    $GLOBALS['reading_workspace_logged_in'] = true;
    $GLOBALS['reading_workspace_user_id'] = 7;
    $GLOBALS['reading_workspace_access_allowed'] = true;
    $GLOBALS['reading_workspace_manage_collection'] = false;
    $GLOBALS['reading_workspace_access_calls'] = array();
    $GLOBALS['reading_workspace_slug_permalink_calls'] = 0;
    $GLOBALS['reading_workspace_id_permalink_calls']   = 0;
    $GLOBALS['reading_workspace_principal_reads'] = 0;
	$GLOBALS['reading_workspace_schema_reads']      = 0;
    $GLOBALS['reading_workspace_schema'] = array(
        'progress_table' => true,
        'annotations_table' => true,
        'tags_column' => true,
        'sort_key_column' => true,
        'item_location_index' => true,
        'ready' => true,
    );
	$GLOBALS['reading_workspace_timezone']          = 'UTC';
	$GLOBALS['reading_workspace_transients']        = array();
}

$GLOBALS['wpdb'] = new Reading_Workspace_WPDB();

require_once __DIR__ . '/fixtures/audio-format-helper.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-reading-workspace-migration.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-db-result.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-reading-controller.php';

$controller = new Free_Library_REST_Reading_Controller();
$controller->register_routes();

$expected_routes = array(
    array( '/reader/progress', WP_REST_Server::READABLE, 'get_progress' ),
    array( '/reader/progress', WP_REST_Server::EDITABLE, 'update_progress' ),
    array( '/reader/annotations', WP_REST_Server::READABLE, 'get_annotations' ),
    array( '/reader/annotations', WP_REST_Server::CREATABLE, 'create_annotation' ),
    array( '/reader/annotations/(?P<id>[\d]+)', WP_REST_Server::EDITABLE, 'update_annotation' ),
    array( '/reader/annotations/(?P<id>[\d]+)', WP_REST_Server::DELETABLE, 'delete_annotation' ),
);
$actual_routes = array_map( static function( $route ) {
    return array( $route['route'], $route['method'], $route['callback'] );
}, $GLOBALS['reading_workspace_routes'] );
reading_workspace_assert( $expected_routes === $actual_routes, 'reading-workspace-registers-the-exact-six-route-handlers' );
reading_workspace_assert(
    array() === array_values( array_filter( $GLOBALS['reading_workspace_routes'], static function( $route ) {
        return 'check_logged_in' !== $route['permission'];
    } ) ),
    'reading-workspace-routes-require-a-logged-in-principal'
);

$GLOBALS['reading_workspace_logged_in'] = false;
reading_workspace_assert( false === $controller->check_logged_in(), 'reading-workspace-denies-anonymous-principals' );

reading_workspace_reset();
$GLOBALS['wpdb']->version->readiness_status = 'pending';
$response = $controller->update_progress( new Reading_Workspace_Request( array( 'version_id' => 91, 'progress_percent' => 25 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'reader_version_not_found', 404 ), 'reading-workspace-hides-non-ready-versions' );
reading_workspace_assert( array() === $GLOBALS['reading_workspace_access_calls'], 'reading-workspace-rejects-non-ready-version-before-policy-or-mutation' );
reading_workspace_assert( array() === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['wpdb']->update_calls, 'reading-workspace-non-ready-version-never-writes-progress' );

reading_workspace_reset();
$GLOBALS['reading_workspace_access_allowed'] = false;
$response = $controller->create_annotation( new Reading_Workspace_Request( array( 'version_id' => 91 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'rest_forbidden', 403 ), 'reading-workspace-denies-annotation-creation-without-item-download-authority' );
reading_workspace_assert( 'canonical' === $GLOBALS['reading_workspace_access_calls'][0]['operation'], 'reading-workspace-enters-the-canonical-download-policy-evaluator' );
reading_workspace_assert( 1 === count( $GLOBALS['reading_workspace_access_calls'] ), 'reading-workspace-policy-enters-the-canonical-evaluator-once' );
// Once more than the policy asks: whether the refusal has to hide the work from a limited account.
reading_workspace_assert( 4 === $GLOBALS['reading_workspace_principal_reads'], 'reading-workspace-policy-preserves-private-item-principal-read order before its envelope read' );
reading_workspace_assert( array() === $GLOBALS['wpdb']->insert_calls, 'reading-workspace-policy-denial-never-writes-an-annotation' );

reading_workspace_reset();
$GLOBALS['reading_workspace_access_allowed'] = false;
$response = $controller->update_progress( new Reading_Workspace_Request( array( 'version_id' => 91, 'progress_percent' => 25 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'rest_forbidden', 403 ), 'reading-workspace-denies-progress-update-without-item-download-authority' );
reading_workspace_assert( array() === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['wpdb']->update_calls, 'reading-workspace-policy-denial-never-writes-progress' );
reading_workspace_assert( 1 === count( $GLOBALS['reading_workspace_access_calls'] ) && 4 === $GLOBALS['reading_workspace_principal_reads'], 'reading-workspace-progress-denial-enters-the-canonical-evaluator-once' );

reading_workspace_reset();
$GLOBALS['reading_workspace_schema']['ready'] = false;
$response = $controller->create_annotation( new Reading_Workspace_Request( array(
    'version_id'  => 91,
    'share_token' => 'opaque-reading-credential',
) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'free_library_reading_workspace_migration_required', 503 ), 'reading-workspace-policy-allowed-result-keeps-schema-failure-boundary' );
reading_workspace_assert( 1 === count( $GLOBALS['reading_workspace_access_calls'] ), 'reading-workspace-policy-allowed-result-enters-the-canonical-evaluator-once' );
reading_workspace_assert( 1 === $GLOBALS['reading_workspace_principal_reads'], 'reading-workspace-policy-allowed-result-adds-its envelope principal read before schema failure' );
reading_workspace_assert( array() === $GLOBALS['wpdb']->insert_calls, 'reading-workspace-schema-failure-remains-before-annotation-write' );

reading_workspace_reset();
$GLOBALS['wpdb']->item->status       = 'draft';
$GLOBALS['wpdb']->item->visibility   = 'public';
$GLOBALS['wpdb']->item->access_level = 'public';
$GLOBALS['reading_workspace_access_allowed'] = false;
$response = $controller->create_annotation( new Reading_Workspace_Request( array( 'version_id' => 91 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'reader_item_not_found', 404 ), 'reading-workspace-unpublished-public-item-is-missing-for-annotation-creation-by-a-member' );
reading_workspace_assert( array() === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['reading_workspace_access_calls'], 'reading-workspace-unpublished-annotation-refusal-precedes-policy-and-writes' );

reading_workspace_reset();
$GLOBALS['wpdb']->item->status       = 'draft';
$GLOBALS['wpdb']->item->visibility   = 'public';
$GLOBALS['wpdb']->item->access_level = 'public';
$GLOBALS['reading_workspace_access_allowed'] = false;
$response = $controller->update_progress( new Reading_Workspace_Request( array( 'version_id' => 91, 'progress_percent' => 25 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'reader_item_not_found', 404 ), 'reading-workspace-unpublished-public-item-is-missing-for-progress-by-a-member' );
reading_workspace_assert( array() === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['wpdb']->update_calls, 'reading-workspace-unpublished-progress-refusal-never-writes' );

reading_workspace_reset();
$GLOBALS['wpdb']->item->status       = 'draft';
$GLOBALS['wpdb']->item->visibility   = 'public';
$GLOBALS['wpdb']->item->access_level = 'public';
$response = $controller->create_annotation( new Reading_Workspace_Request( array(
    'version_id' => 91,
    'annotation_type' => 'highlight',
    'locator' => array( 'page' => 7 ),
    'selected_text' => 'selected text',
) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'reading-workspace-editor-still-creates-an-annotation-on-an-unpublished-public-item' );

reading_workspace_reset();
$GLOBALS['wpdb']->item->status       = 'draft';
$GLOBALS['wpdb']->item->visibility   = 'public';
$GLOBALS['wpdb']->item->access_level = 'public';
$response = $controller->update_progress( new Reading_Workspace_Request( array(
    'version_id' => 91,
	'expected_user_id' => 7,
    'progress_percent' => 25,
    'locator' => array( 'page' => 9 ),
) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'reading-workspace-editor-still-saves-progress-on-an-unpublished-public-item' );

reading_workspace_reset();
$response = $controller->update_progress( new Reading_Workspace_Request( array(
    'version_id' => 91,
	'expected_user_id' => 7,
    'progress_percent' => 125,
    'locator' => array( 'page' => 9 ),
) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'reading-workspace-creates-current-user-progress' );
reading_workspace_assert( 7 === $response->data['user_id'] && 41 === $response->data['item_id'] && 91 === $response->data['version_id'], 'reading-workspace-progress-is-user-item-version-scoped' );
reading_workspace_assert( 100.0 === $response->data['progress_percent'] && array( 'page' => 9 ) === $response->data['locator'], 'reading-workspace-normalizes-progress-and-locator' );
reading_workspace_assert( ! array_key_exists( 'expected_user_id', $GLOBALS['wpdb']->insert_calls[0]['data'] ), 'reading-workspace-expected-user-id-is-not-persisted' );

$progress_update_preimage = array(
	'id'               => 77,
	'user_id'          => 7,
	'item_id'          => 41,
	'version_id'       => 91,
	'format'           => 'pdf',
	'locator_json'     => '{"prior":"progress"}',
	'progress_percent' => 25.0,
	'last_read_at'     => '2026-08-12 00:00:00',
	'created_at'       => '2026-08-11 00:00:00',
	'updated_at'       => '2026-08-12 00:00:00',
);

reading_workspace_reset();
$GLOBALS['wpdb']->progress               = $progress_update_preimage;
$GLOBALS['wpdb']->progress_update_result = 0;
$response                                = $controller->update_progress(
	new Reading_Workspace_Request(
		array(
			'version_id'       => 91,
			'progress_percent' => 80,
			'locator'          => array( 'page' => 3 ),
		)
	)
);
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'progress-zero-row-update-with-wrong-intent-is-a-database-error' );
reading_workspace_assert( 'Could not load the saved reading progress.' === $response->get_error_message(), 'progress-zero-row-update-uses-the-saved-progress-error' );
reading_workspace_assert(
	array(
		'id'         => 77,
		'user_id'    => 7,
		'item_id'    => 41,
		'version_id' => 91,
	) === $GLOBALS['wpdb']->update_calls[0]['where'],
	'progress-update-predicate-is-scoped-to-the-exact-row-owner-item-and-version'
);
reading_workspace_assert( $progress_update_preimage === $GLOBALS['wpdb']->progress, 'progress-zero-row-update-does-not-report-unapplied-intent-as-success' );

reading_workspace_reset();
$already_current_progress                = array_merge(
	$progress_update_preimage,
	array(
		'progress_percent' => '25.00',
		'last_read_at'     => '2026-08-13 00:00:00',
		'updated_at'       => '2026-08-13 00:00:00',
	)
);
$GLOBALS['wpdb']->progress               = $already_current_progress;
$GLOBALS['wpdb']->progress_update_result = 0;
$response                                = $controller->update_progress(
	new Reading_Workspace_Request(
		array(
			'version_id'       => 91,
			'progress_percent' => 25,
		)
	)
);
reading_workspace_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'progress-zero-row-update-succeeds-when-the-intent-already-exists' );
reading_workspace_assert( '{"prior":"progress"}' === $GLOBALS['wpdb']->progress['locator_json'], 'progress-zero-row-update-preserves-an-omitted-locator' );

$invalid_progress_update_results = array(
	array( 'false', false ),
	array( 'two', 2 ),
	array( 'boolean-one', true ),
	array( 'string-zero', '0' ),
);
foreach ( $invalid_progress_update_results as $invalid_result_case ) {
	reading_workspace_reset();
	$GLOBALS['wpdb']->progress               = $progress_update_preimage;
	$GLOBALS['wpdb']->progress_update_result = $invalid_result_case[1];
	$response                                = $controller->update_progress(
		new Reading_Workspace_Request(
			array(
				'version_id'       => 91,
				'progress_percent' => 80,
			)
		)
	);
	reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'progress-update-rejects-invalid-result-' . $invalid_result_case[0] );
	reading_workspace_assert( 'Could not update reading progress.' === $response->get_error_message(), 'progress-update-invalid-result-keeps-the-existing-error-' . $invalid_result_case[0] );
	reading_workspace_assert( $progress_update_preimage === $GLOBALS['wpdb']->progress, 'progress-update-invalid-result-preserves-the-row-' . $invalid_result_case[0] );
}

reading_workspace_reset();
$GLOBALS['wpdb']->progress                   = $progress_update_preimage;
$GLOBALS['wpdb']->progress_update_last_error = 'synthetic update error';
$response                                    = $controller->update_progress(
	new Reading_Workspace_Request(
		array(
			'version_id'       => 91,
			'progress_percent' => 80,
		)
	)
);
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'progress-update-rejects-a-result-with-a-database-error' );
reading_workspace_assert( 'Could not update reading progress.' === $response->get_error_message(), 'progress-update-database-error-keeps-the-existing-error' );

$invalid_progress_insert_results = array(
	array( 'false', false ),
	array( 'zero', 0 ),
	array( 'two', 2 ),
	array( 'boolean-one', true ),
	array( 'string-one', '1' ),
);
foreach ( $invalid_progress_insert_results as $invalid_result_case ) {
	reading_workspace_reset();
	$GLOBALS['wpdb']->progress_insert_result = $invalid_result_case[1];
	$response                                = $controller->update_progress(
		new Reading_Workspace_Request(
			array(
				'version_id'       => 91,
				'progress_percent' => 50,
			)
		)
	);
	reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'progress-insert-rejects-invalid-result-' . $invalid_result_case[0] );
	reading_workspace_assert( 'Could not save reading progress.' === $response->get_error_message(), 'progress-insert-invalid-result-keeps-the-existing-error-' . $invalid_result_case[0] );
	reading_workspace_assert( 1 === count( $GLOBALS['wpdb']->insert_calls ) && array() === $GLOBALS['wpdb']->delete_calls, 'progress-insert-invalid-result-does-not-compensate-' . $invalid_result_case[0] );
}

reading_workspace_reset();
$GLOBALS['wpdb']->progress_insert_last_error = 'synthetic insert error';
$response                                    = $controller->update_progress(
	new Reading_Workspace_Request(
		array(
			'version_id'       => 91,
			'progress_percent' => 50,
		)
	)
);
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'progress-insert-rejects-a-result-with-a-database-error' );
reading_workspace_assert( 'Could not save reading progress.' === $response->get_error_message(), 'progress-insert-database-error-keeps-the-existing-error' );

$invalid_progress_insert_ids = array(
	array( 'missing', 0 ),
	array( 'string', '501' ),
	array( 'boolean', true ),
);
foreach ( $invalid_progress_insert_ids as $invalid_id_case ) {
	reading_workspace_reset();
	$GLOBALS['wpdb']->progress_insert_id = $invalid_id_case[1];
	$response                            = $controller->update_progress(
		new Reading_Workspace_Request(
			array(
				'version_id'       => 91,
				'progress_percent' => 50,
			)
		)
	);
	reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'progress-insert-rejects-invalid-insert-id-' . $invalid_id_case[0] );
	reading_workspace_assert( 'Could not save reading progress.' === $response->get_error_message(), 'progress-insert-invalid-id-keeps-the-existing-error-' . $invalid_id_case[0] );
	reading_workspace_assert( 1 === count( $GLOBALS['wpdb']->insert_calls ) && array() === $GLOBALS['wpdb']->delete_calls, 'progress-insert-invalid-id-does-not-compensate-' . $invalid_id_case[0] );
}

$progress_precision_cases = array(
	array( 'half-cent', 1.005, '1.01' ),
	array( 'midpoint', 12.345, '12.35' ),
	array( 'near-ceiling', 99.999, '100.00' ),
	array( 'negative-clamp', -0.01, '0.00' ),
);
foreach ( $progress_precision_cases as $precision_case ) {
	reading_workspace_reset();
	$GLOBALS['wpdb']->progress = $progress_update_preimage;
	$response                  = $controller->update_progress(
		new Reading_Workspace_Request(
			array(
				'version_id'       => 91,
				'progress_percent' => $precision_case[1],
			)
		)
	);
	reading_workspace_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'progress-rounded-update-succeeds-' . $precision_case[0] );
	reading_workspace_assert( $precision_case[2] === $GLOBALS['wpdb']->progress['progress_percent'], 'progress-rounded-value-is-written-as-a-two-decimal-string-' . $precision_case[0] );
	reading_workspace_assert( (float) $precision_case[2] === $response->data['progress_percent'], 'progress-rounded-response-remains-a-float-' . $precision_case[0] );
}

reading_workspace_reset();
$response = $controller->update_progress(
	new Reading_Workspace_Request(
		array(
			'item_id'          => 41,
			'progress_percent' => 12.345,
		)
	)
);
reading_workspace_assert( $response instanceof WP_REST_Response && 201 === $response->status && 0 === $response->data['version_id'], 'progress-postimage-keeps-item-only-version-zero-admission' );
reading_workspace_assert( '12.35' === $GLOBALS['wpdb']->progress['progress_percent'], 'progress-version-zero-write-uses-the-two-decimal-storage-value' );

$progress_preimage_faults = array(
	array( 'missing-id', 'remove', 'id' ),
	array( 'padded-id', 'id', '077' ),
	array( 'float-id', 'id', 77.0 ),
	array( 'wrong-item', 'item_id', 42 ),
	array( 'wrong-version', 'version_id', 90 ),
	array( 'missing-created-at', 'remove', 'created_at' ),
	array( 'nonstr-created-at', 'created_at', null ),
	array( 'missing-locator', 'remove', 'locator_json' ),
	array( 'object-locator', 'locator_json', (object) array( 'page' => 2 ) ),
	array( 'missing-retained-progress', 'remove', 'progress_percent' ),
	array( 'nonfinite-retained-progress', 'progress_percent', NAN ),
	array( 'out-of-range-retained-progress', 'progress_percent', 101 ),
	array( 'nonnumeric-retained-progress', 'progress_percent', 'not-a-number' ),
);
foreach ( $progress_preimage_faults as $preimage_fault ) {
	reading_workspace_reset();
	$faulted_preimage = $progress_update_preimage;
	if ( 'remove' === $preimage_fault[1] ) {
		unset( $faulted_preimage[ $preimage_fault[2] ] );
	} else {
		$faulted_preimage[ $preimage_fault[1] ] = $preimage_fault[2];
	}
	$GLOBALS['wpdb']->progress = $faulted_preimage;
	$response                  = $controller->update_progress(
		new Reading_Workspace_Request( array( 'version_id' => 91 ) )
	);
	reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'progress-malformed-preimage-is-a-database-error-' . $preimage_fault[0] );
	reading_workspace_assert( 'Could not inspect reading progress.' === $response->get_error_message(), 'progress-malformed-preimage-keeps-the-inspection-error-' . $preimage_fault[0] );
	reading_workspace_assert( array() === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['wpdb']->update_calls && array() === $GLOBALS['wpdb']->delete_calls, 'progress-malformed-preimage-causes-no-writes-' . $preimage_fault[0] );
}

reading_workspace_reset();
$string_identity_preimage                     = $progress_update_preimage;
$string_identity_preimage['id']               = '77';
$string_identity_preimage['user_id']          = '7';
$string_identity_preimage['item_id']          = '41';
$string_identity_preimage['version_id']       = '91';
$string_identity_preimage['progress_percent'] = '25.00';
$GLOBALS['wpdb']->progress                    = $string_identity_preimage;
$response                                     = $controller->update_progress(
	new Reading_Workspace_Request(
		array(
			'version_id'       => 91,
			'progress_percent' => 30,
		)
	)
);
reading_workspace_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'progress-postimage-accepts-canonical-decimal-string-identities' );

$progress_readback_drift_cases = array(
	array( 'id', 78 ),
	array( 'user_id', 8 ),
	array( 'item_id', 42 ),
	array( 'version_id', 90 ),
	array( 'format', 'epub' ),
	array( 'progress_percent', '26.00' ),
	array( 'locator_json', '{"page":4}' ),
	array( 'created_at', '2026-08-10 00:00:00' ),
	array( 'last_read_at', '2026-08-12 00:00:00' ),
	array( 'updated_at', '2026-08-12 00:00:00' ),
);
foreach ( $progress_readback_drift_cases as $drift_case ) {
	reading_workspace_reset();
	$GLOBALS['wpdb']->progress                = $progress_update_preimage;
	$GLOBALS['wpdb']->progress_readback_drift = array( $drift_case[0] => $drift_case[1] );
	$response                                 = $controller->update_progress(
		new Reading_Workspace_Request(
			array(
				'version_id'       => 91,
				'progress_percent' => 50,
				'locator'          => array( 'page' => 3 ),
			)
		)
	);
	reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'progress-postimage-rejects-field-drift-' . $drift_case[0] );
	reading_workspace_assert( 'Could not load the saved reading progress.' === $response->get_error_message(), 'progress-postimage-drift-keeps-the-saved-progress-error-' . $drift_case[0] );
	reading_workspace_assert( 1 === count( $GLOBALS['wpdb']->update_calls ) && array() === $GLOBALS['wpdb']->delete_calls, 'progress-postimage-drift-does-not-retry-or-compensate-' . $drift_case[0] );
}

$omitted_locator_values = array(
	array( 'null', null ),
	array( 'empty', '' ),
	array( 'zero', '0' ),
	array( 'false', 'false' ),
	array( 'opaque-object-bytes', '{ "opaque" : {"bytes":"preserved"} }' ),
);
foreach ( $omitted_locator_values as $locator_case ) {
	reading_workspace_reset();
	$locator_preimage                 = $progress_update_preimage;
	$locator_preimage['locator_json'] = $locator_case[1];
	$GLOBALS['wpdb']->progress        = $locator_preimage;
	$response                         = $controller->update_progress(
		new Reading_Workspace_Request(
			array(
				'version_id'       => 91,
				'progress_percent' => 50,
			)
		)
	);
	reading_workspace_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'progress-omitted-locator-update-succeeds-' . $locator_case[0] );
	reading_workspace_assert( $locator_case[1] === $GLOBALS['wpdb']->progress['locator_json'], 'progress-omitted-locator-preserves-exact-preimage-' . $locator_case[0] );
}

$expected_user_id_rejection_cases = array(
	array( 'mismatch', 8, 7 ),
	array( 'string', '7', 7 ),
	array( 'zero', 0, 7 ),
	array( 'negative', -1, 7 ),
	array( 'null', null, 7 ),
	array( 'false', false, 7 ),
	array( 'true', true, 7 ),
	array( 'float', 7.0, 7 ),
	array( 'array', array( 7 ), 7 ),
	array( 'object', (object) array( 'id' => 7 ), 7 ),
	array( 'principal-changed', 7, 8 ),
);

foreach ( $expected_user_id_rejection_cases as $expected_user_id_rejection_case ) {
	foreach ( array( 'update_progress', 'create_annotation', 'update_annotation', 'delete_annotation' ) as $expected_principal_method ) {
		reading_workspace_reset();
		$GLOBALS['reading_workspace_user_id'] = $expected_user_id_rejection_case[2];
		$prior_progress                       = array(
			'id'               => 77,
			'user_id'          => 7,
			'item_id'          => 41,
			'version_id'       => 91,
			'format'           => 'pdf',
			'locator_json'     => '{"prior":"progress"}',
			'progress_percent' => 25.0,
			'last_read_at'     => '2026-08-12 00:00:00',
			'created_at'       => '2026-08-12 00:00:00',
			'updated_at'       => '2026-08-12 00:00:00',
		);
		$prior_annotation                     = array(
			'id'              => 55,
			'user_id'         => 7,
			'item_id'         => 41,
			'version_id'      => 91,
			'format'          => 'pdf',
			'annotation_type' => 'note',
			'locator_json'    => '{}',
			'selected_text'   => '',
			'note'            => 'prior annotation',
			'color'           => '',
			'citation_text'   => '',
			'tags'            => '[]',
			'visibility'      => 'private',
			'sort_key'        => '',
			'created_at'      => '2026-08-12 00:00:00',
			'updated_at'      => '2026-08-12 00:00:00',
			'item_title'      => 'Research',
			'item_slug'       => 'research',
		);
		$GLOBALS['wpdb']->progress            = $prior_progress;
		$GLOBALS['wpdb']->annotation          = $prior_annotation;
		$expected_principal_params            = array( 'expected_user_id' => $expected_user_id_rejection_case[1] );
		if ( 'update_progress' === $expected_principal_method ) {
			$expected_principal_params = array_merge(
				$expected_principal_params,
				array(
					'version_id'       => 91,
					'progress_percent' => 80,
					'locator'          => array( 'page' => 99 ),
				)
			);
		} elseif ( 'create_annotation' === $expected_principal_method ) {
			$expected_principal_params = array_merge(
				$expected_principal_params,
				array(
					'version_id'      => 91,
					'annotation_type' => 'note',
					'note'            => 'attempted annotation',
				)
			);
		} else {
			$expected_principal_params['id'] = 55;
			if ( 'update_annotation' === $expected_principal_method ) {
				$expected_principal_params['note'] = 'attempted annotation update';
			}
		}
		$response               = $controller->$expected_principal_method( new Reading_Workspace_Request( $expected_principal_params ) );
		$case_label             = $expected_principal_method . '-' . $expected_user_id_rejection_case[0];
		$expected_error_message = 'update_progress' === $expected_principal_method
			? 'The reading session has changed. Reload the reader before saving progress.'
			: 'The reading session has changed. Reload the reader before changing saved items.';

		reading_workspace_assert( reading_workspace_error_is( $response, 'reader_principal_changed', 403 ), 'reading-workspace-rejects-invalid-expected-user-id-' . $case_label );
		reading_workspace_assert( $expected_error_message === $response->get_error_message(), 'reading-workspace-expected-user-id-error-message-is-fixed-' . $case_label );
		reading_workspace_assert( array() === $GLOBALS['wpdb']->database_calls && '' === $GLOBALS['wpdb']->last_query && array() === $GLOBALS['wpdb']->last_args, 'reading-workspace-expected-user-id-guard-precedes-every-database-call-' . $case_label );
		reading_workspace_assert( array() === $GLOBALS['reading_workspace_access_calls'] && 0 === $GLOBALS['reading_workspace_schema_reads'], 'reading-workspace-expected-user-id-guard-precedes-policy-and-schema-reads-' . $case_label );
		reading_workspace_assert( array() === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['wpdb']->update_calls && array() === $GLOBALS['wpdb']->delete_calls && array() === $GLOBALS['wpdb']->schema_writes, 'reading-workspace-rejected-expected-user-id-causes-no-writes-' . $case_label );
		reading_workspace_assert( $prior_progress === $GLOBALS['wpdb']->progress && $prior_annotation === $GLOBALS['wpdb']->annotation, 'reading-workspace-rejected-expected-user-id-preserves-saved-records-' . $case_label );
		reading_workspace_assert( $expected_user_id_rejection_case[2] === $GLOBALS['reading_workspace_user_id'], 'reading-workspace-expected-user-id-check-does-not-change-current-principal-' . $case_label );
	}
}

$matched_expected_annotation = array(
	'id'              => 55,
	'user_id'         => 7,
	'item_id'         => 41,
	'version_id'      => 91,
	'format'          => 'pdf',
	'annotation_type' => 'note',
	'locator_json'    => '{}',
	'selected_text'   => '',
	'note'            => 'before matched update',
	'color'           => '',
	'citation_text'   => '',
	'tags'            => '[]',
	'visibility'      => 'private',
	'sort_key'        => '',
	'created_at'      => '2026-08-12 00:00:00',
	'updated_at'      => '2026-08-12 00:00:00',
	'item_title'      => 'Research',
	'item_slug'       => 'research',
);

reading_workspace_reset();
$response = $controller->create_annotation(
	new Reading_Workspace_Request(
		array(
			'version_id'       => 91,
			'expected_user_id' => 7,
			'annotation_type'  => 'note',
			'note'             => 'matched expected principal',
		)
	)
);
reading_workspace_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'reading-workspace-matched-native-expected-principal-creates-annotation' );
reading_workspace_assert( 7 === $GLOBALS['wpdb']->annotation['user_id'] && ! array_key_exists( 'expected_user_id', $GLOBALS['wpdb']->insert_calls[0]['data'] ), 'reading-workspace-annotation-create-keeps-expected-principal-transient' );

reading_workspace_reset();
$GLOBALS['wpdb']->annotation = $matched_expected_annotation;
$response                    = $controller->update_annotation(
	new Reading_Workspace_Request(
		array(
			'id'               => 55,
			'expected_user_id' => 7,
			'note'             => 'matched expected principal update',
		)
	)
);
reading_workspace_assert( $response instanceof WP_REST_Response && 200 === $response->status && 'matched expected principal update' === $response->data['note'], 'reading-workspace-matched-native-expected-principal-updates-annotation' );
reading_workspace_assert( 1 === count( $GLOBALS['wpdb']->update_calls ) && 'matched expected principal update' === $GLOBALS['wpdb']->annotation['note'], 'reading-workspace-matched-annotation-update-persists' );

reading_workspace_reset();
$GLOBALS['wpdb']->annotation = $matched_expected_annotation;
$response                    = $controller->delete_annotation(
	new Reading_Workspace_Request(
		array(
			'id'               => 55,
			'expected_user_id' => 7,
		)
	)
);
reading_workspace_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'reading-workspace-matched-native-expected-principal-deletes-annotation' );
reading_workspace_assert( 1 === count( $GLOBALS['wpdb']->delete_calls ), 'reading-workspace-matched-annotation-delete-persists' );

$progress_timestamp_cases = array(
	array( 'UTC', '2026-07-15 12:34:56', 1784118896, 'utc' ),
	array( 'Europe/Warsaw', '2026-07-15 12:34:56', 1784111696, 'warsaw-summer' ),
	array( 'Europe/Warsaw', '2026-01-15 12:34:56', 1768476896, 'warsaw-winter' ),
	array( 'America/New_York', '2026-07-15 12:34:56', 1784133296, 'new-york' ),
	array( 'Asia/Kolkata', '2026-07-15 12:34:56', 1784099096, 'kolkata' ),
	array( 'UTC', '0000-00-00 00:00:00', null, 'zero-date' ),
	array( 'UTC', '2026-02-30 12:34:56', null, 'invalid-date' ),
	array( 'UTC', "2026-07-15 12:34:56\0", null, 'nul-byte' ),
	array( 'UTC', '2026-07-15 12:34:56 trailing', null, 'trailing-input' ),
	array( 'UTC', null, null, 'null-value' ),
	array( 'UTC', 1784118896, null, 'non-string' ),
);

foreach ( $progress_timestamp_cases as $progress_timestamp_case ) {
	reading_workspace_reset();
	$GLOBALS['reading_workspace_timezone'] = $progress_timestamp_case[0];
	$GLOBALS['wpdb']->progress             = array(
		'id'               => 70,
		'user_id'          => 7,
		'item_id'          => 41,
		'version_id'       => 91,
		'format'           => 'pdf',
		'locator_json'     => '{}',
		'progress_percent' => 25,
		'last_read_at'     => '2026-07-15 12:34:56',
		'created_at'       => '2026-07-15 12:34:56',
		'updated_at'       => $progress_timestamp_case[1],
	);
	$response                              = $controller->get_progress( new Reading_Workspace_Request( array( 'version_id' => 91 ) ) );
	reading_workspace_assert( $response instanceof WP_REST_Response, 'progress-epoch-route-returns-a-rest-response-' . $progress_timestamp_case[3] );
	reading_workspace_assert( $progress_timestamp_case[2] === $response->data['updated_at_epoch'], 'progress-epoch-respects-site-timezone-' . $progress_timestamp_case[3] );
	reading_workspace_assert( $progress_timestamp_case[1] === $response->data['updated_at'], 'progress-epoch-preserves-raw-updated-at-' . $progress_timestamp_case[3] );
}

reading_workspace_reset();
$response = $controller->create_annotation( new Reading_Workspace_Request( array(
    'version_id' => 91,
    'annotation_type' => 'highlight',
    'locator' => array( 'page' => 7 ),
    'selected_text' => '  selected text  ',
    'tags' => array( '#Theory', 'theory', ' Evidence ' ),
    'visibility' => 'public',
) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'reading-workspace-creates-an-authorized-annotation' );
reading_workspace_assert( 'private' === $response->data['visibility'], 'reading-workspace-keeps-annotation-visibility-private' );
reading_workspace_assert( array( 'Theory', 'Evidence' ) === $response->data['tags'], 'reading-workspace-normalizes-and-deduplicates-tags' );
reading_workspace_assert( 'pdf:00000007' === $response->data['sort_key'], 'reading-workspace-derives-a-stable-pdf-location-sort-key' );
reading_workspace_assert( array() === $GLOBALS['wpdb']->schema_writes, 'reading-workspace-current-schema-does-not-run-request-time-ddl' );

reading_workspace_reset();
$request_backslashes = array(
	'note'          => 'Switch to C:\\Users\\Ada and keep \\LaTeX{} escapes',
	'selected_text' => 'path\\to\\passage',
	'citation_text' => 'Smith, 2020 \\ "A title"',
);
$response = $controller->create_annotation( new Reading_Workspace_Request( array(
	'version_id'      => 91,
	'annotation_type' => 'highlight',
	'locator'         => wp_json_encode( array( 'format' => 'epub', 'cfi' => 'epubcfi(/6/4[a\\b])' ) ),
	'selected_text'   => $request_backslashes['selected_text'],
	'note'            => $request_backslashes['note'],
	'citation_text'   => $request_backslashes['citation_text'],
	'color'           => '#a\\b',
	'sort_key'        => 'custom\\key',
	'tags'            => array( '#C\\sharp', 'win\\path' ),
) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'reading-workspace-create-keeps-backslash-values-successful' );
reading_workspace_assert( $request_backslashes['note'] === $response->data['note'], 'reading-workspace-note-keeps-backslashes' );
reading_workspace_assert( $request_backslashes['selected_text'] === $response->data['selected_text'], 'reading-workspace-selected-text-keeps-backslashes' );
reading_workspace_assert( $request_backslashes['citation_text'] === $response->data['citation_text'], 'reading-workspace-citation-keeps-backslashes' );
reading_workspace_assert( array( 'C\\sharp', 'win\\path' ) === $response->data['tags'], 'reading-workspace-tags-keep-backslashes' );
reading_workspace_assert( '#a\\b' === $response->data['color'] && 'custom\\key' === $response->data['sort_key'], 'reading-workspace-short-text-keeps-backslashes' );
reading_workspace_assert( 'epubcfi(/6/4[a\\b])' === $response->data['locator']['cfi'], 'reading-workspace-locator-json-keeps-backslashes' );
reading_workspace_assert( array( 'C\\sharp', 'win\\path' ) === json_decode( $GLOBALS['wpdb']->annotation['tags'], true ), 'reading-workspace-stored-tags-keep-backslashes' );

reading_workspace_reset();
$GLOBALS['wpdb']->annotation = array_merge(
	array(
		'id'              => 55,
		'user_id'         => 7,
		'item_id'         => 41,
		'version_id'      => 91,
		'format'          => 'pdf',
		'annotation_type' => 'note',
		'locator_json'    => '{"format":"pdf","page":7}',
		'selected_text'   => '',
		'note'            => 'before',
		'color'           => '',
		'citation_text'   => '',
		'tags'            => '[]',
		'visibility'      => 'private',
		'sort_key'        => 'pdf:00000007',
		'created_at'      => '2026-08-12 00:00:00',
		'updated_at'      => '2026-08-12 00:00:00',
		'item_title'      => 'Research',
		'item_slug'       => 'research',
	),
	array( 'item_title' => 'Research', 'item_slug' => 'research' )
);
$response = $controller->update_annotation( new Reading_Workspace_Request( array(
	'id'   => 55,
	'note' => 'keep \\n literal and a\\\\b',
	'tags' => array( 'a\\b' ),
) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'reading-workspace-update-keeps-backslash-values-successful' );
reading_workspace_assert( 'keep \\n literal and a\\\\b' === $response->data['note'], 'reading-workspace-updated-note-keeps-backslashes' );
reading_workspace_assert( array( 'a\\b' ) === $response->data['tags'], 'reading-workspace-updated-tags-keep-backslashes' );

reading_workspace_reset();
$GLOBALS['wpdb']->annotation_list = array();
$controller->get_annotations( new Reading_Workspace_Request( array( 'search' => 'C:\\temp' ) ) );
reading_workspace_assert(
	in_array( '%' . $GLOBALS['wpdb']->esc_like( 'C:\\temp' ) . '%', $GLOBALS['wpdb']->last_args, true ),
	'reading-workspace-search-keeps-backslashes'
);
$controller->get_annotations( new Reading_Workspace_Request( array( 'tag' => 'C\\sharp' ) ) );
reading_workspace_assert(
	in_array( '%' . $GLOBALS['wpdb']->esc_like( wp_json_encode( 'C\\sharp' ) ) . '%', $GLOBALS['wpdb']->last_args, true ),
	'reading-workspace-tag-filter-keeps-backslashes'
);

reading_workspace_reset();
$multibyte_search = str_repeat( '漢', 300 );
$controller->get_annotations( new Reading_Workspace_Request( array( 'search' => $multibyte_search ) ) );
$search_like = isset( $GLOBALS['wpdb']->last_args[1] ) ? (string) $GLOBALS['wpdb']->last_args[1] : '';
reading_workspace_assert( mb_check_encoding( $search_like, 'UTF-8' ), 'reading-workspace-search-truncation-keeps-valid-utf-8' );
reading_workspace_assert( 202 === mb_strlen( $search_like ), 'reading-workspace-search-truncates-to-200-characters-not-bytes' );

reading_workspace_reset();
$multibyte_sort_key = str_repeat( '書', 200 );
$response           = $controller->create_annotation( new Reading_Workspace_Request( array(
	'version_id'      => 91,
	'annotation_type' => 'bookmark',
	'locator'         => array( 'page' => 3 ),
	'sort_key'        => $multibyte_sort_key,
	'color'           => str_repeat( '色', 30 ),
) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'reading-workspace-multibyte-short-values-save' );
$stored_sort_key = (string) $GLOBALS['wpdb']->annotation['sort_key'];
$stored_color    = (string) $GLOBALS['wpdb']->annotation['color'];
reading_workspace_assert( mb_check_encoding( $stored_sort_key, 'UTF-8' ) && 191 === mb_strlen( $stored_sort_key ), 'reading-workspace-sort-key-truncation-keeps-valid-utf-8' );
reading_workspace_assert( mb_check_encoding( $stored_color, 'UTF-8' ) && 20 === mb_strlen( $stored_color ), 'reading-workspace-color-truncation-keeps-valid-utf-8' );

$unencodable_locator_inputs = array(
	array(
		'native-nonfinite-array',
		array(
			'nan'      => NAN,
			'infinity' => INF,
		),
	),
	array( 'decoded-nonfinite-number', '1e400' ),
);

$encode_failure_methods = array(
	'create_annotation' => array( 'version_id' => 91 ),
	'update_annotation' => array( 'id' => 55 ),
	'update_progress'   => array(
		'version_id'       => 91,
		'progress_percent' => 50,
	),
);

$prior_annotation_locator = '{"prior":"annotation"}';
$prior_progress_locator   = '{"prior":"progress"}';

$prior_annotation = array(
	'id'              => 55,
	'user_id'         => 7,
	'item_id'         => 41,
	'version_id'      => 91,
	'format'          => 'pdf',
	'annotation_type' => 'note',
	'locator_json'    => $prior_annotation_locator,
	'selected_text'   => '',
	'note'            => 'before',
	'color'           => '',
	'citation_text'   => '',
	'tags'            => '[]',
	'visibility'      => 'private',
	'sort_key'        => '',
	'created_at'      => '2026-08-12 00:00:00',
	'updated_at'      => '2026-08-12 00:00:00',
	'item_title'      => 'Research',
	'item_slug'       => 'research',
);

$prior_progress = array(
	'id'               => 77,
	'user_id'          => 7,
	'item_id'          => 41,
	'version_id'       => 91,
	'format'           => 'pdf',
	'locator_json'     => $prior_progress_locator,
	'progress_percent' => 25.0,
	'last_read_at'     => '2026-08-12 00:00:00',
	'created_at'       => '2026-08-12 00:00:00',
	'updated_at'       => '2026-08-12 00:00:00',
);
foreach ( $encode_failure_methods as $method => $base_params ) {
	foreach ( $unencodable_locator_inputs as $invalid_locator ) {
		reading_workspace_reset();
		if ( 'update_annotation' === $method ) {
			$GLOBALS['wpdb']->annotation = $prior_annotation;
		} elseif ( 'update_progress' === $method ) {
			$GLOBALS['wpdb']->progress = $prior_progress;
		}

		$params     = array_merge( $base_params, array( 'locator' => $invalid_locator[1] ) );
		$response   = $controller->{$method}( new Reading_Workspace_Request( $params ) );
		$case_label = 'reading-workspace-' . str_replace( '_', '-', $method ) . '-' . $invalid_locator[0];
		reading_workspace_assert( reading_workspace_error_is( $response, 'bad_request', 400 ), $case_label . '-rejects-unencodable-locator' );
		reading_workspace_assert(
			array() === $GLOBALS['wpdb']->insert_calls
				&& array() === $GLOBALS['wpdb']->update_calls
				&& array() === $GLOBALS['wpdb']->delete_calls
				&& array() === $GLOBALS['wpdb']->schema_writes,
			$case_label . '-performs-no-mutations'
		);
		if ( 'update_annotation' === $method ) {
			reading_workspace_assert( $prior_annotation_locator === $GLOBALS['wpdb']->annotation['locator_json'], $case_label . '-preserves-prior-annotation-bytes' );
		} elseif ( 'update_progress' === $method ) {
			reading_workspace_assert( $prior_progress_locator === $GLOBALS['wpdb']->progress['locator_json'], $case_label . '-preserves-prior-progress-bytes' );
		}
	}
}

$valid_locator_cases = array(
	array( 'native-null', null, '', null ),
	array( 'json-null', 'null', 'null', null ),
	array( 'json-false', 'false', 'false', false ),
	array( 'json-zero', '0', '0', 0 ),
	array( 'json-string', '"opaque locator"', '"opaque locator"', 'opaque locator' ),
	array( 'native-array', array( 'page' => 7 ), '{"page":7}', array( 'page' => 7 ) ),
	array( 'json-array', '[1,true,"opaque"]', '[1,true,"opaque"]', array( 1, true, 'opaque' ) ),
);
foreach ( $valid_locator_cases as $locator_case ) {
	reading_workspace_reset();
	$response   = $controller->update_progress(
		new Reading_Workspace_Request(
			array(
				'version_id'       => 91,
				'progress_percent' => 50,
				'locator'          => $locator_case[1],
			)
		)
	);
	$case_label = 'reading-workspace-' . $locator_case[0];
	reading_workspace_assert( $response instanceof WP_REST_Response && 201 === $response->status, $case_label . '-remains-an-admitted-json-root' );
	reading_workspace_assert( $locator_case[2] === $GLOBALS['wpdb']->progress['locator_json'], $case_label . '-retains-normalized-storage-bytes' );
	reading_workspace_assert( $locator_case[3] === $response->data['locator'], $case_label . '-retains-decoded-response-root' );
}

reading_workspace_reset();
$response = $controller->update_progress(
	new Reading_Workspace_Request(
		array(
			'version_id'       => 91,
			'progress_percent' => 50,
			'locator'          => 0,
		)
	)
);
reading_workspace_assert( reading_workspace_error_is( $response, 'bad_request', 400 ), 'reading-workspace-native-zero-remains-rejected-as-non-json-data' );
reading_workspace_assert( array() === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['wpdb']->update_calls, 'reading-workspace-native-zero-rejection-precedes-progress-mutation' );

reading_workspace_reset();
$GLOBALS['wpdb']->missing_annotation_row_on_call = 1;

$response = $controller->create_annotation(
	new Reading_Workspace_Request(
		array(
			'version_id' => 91,
			'locator'    => array( 'page' => 11 ),
		)
	)
);
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'reading-workspace-created-annotation-missing-readback-is-a-database-error' );
reading_workspace_assert( 'Could not load the reading annotation.' === $response->get_error_message(), 'reading-workspace-created-annotation-missing-readback-reuses-the-safe-message' );
reading_workspace_assert( ! ( $response instanceof WP_REST_Response ), 'reading-workspace-created-annotation-missing-readback-returns-no-success-identity' );
reading_workspace_assert(
	1 === count( $GLOBALS['wpdb']->insert_calls )
		&& 1 === $GLOBALS['wpdb']->annotation_row_calls
		&& 501 === (int) $GLOBALS['wpdb']->annotation['id']
		&& '{"page":11}' === $GLOBALS['wpdb']->annotation['locator_json'],
	'reading-workspace-created-annotation-missing-readback-retains-the-single-insert'
);
reading_workspace_assert(
	array() === $GLOBALS['wpdb']->update_calls
		&& array() === $GLOBALS['wpdb']->delete_calls
		&& array() === $GLOBALS['wpdb']->schema_writes,
	'reading-workspace-created-annotation-missing-readback-does-not-retry-compensate-or-run-ddl'
);

reading_workspace_reset();
$GLOBALS['wpdb']->annotation_list = array(
    array(
        'id' => 56,
        'user_id' => 7,
        'item_id' => 41,
        'version_id' => 91,
        'format' => 'pdf',
        'annotation_type' => 'bookmark',
        'locator_json' => '{"page":4}',
        'selected_text' => '',
        'note' => '',
        'color' => '',
        'citation_text' => '',
        'tags' => '[]',
        'visibility' => 'private',
        'sort_key' => '',
        'created_at' => '2026-08-12 00:00:00',
        'updated_at' => '2026-08-12 00:00:00',
        'item_title' => 'Research',
        'item_slug' => 'research',
    ),
);
$response = $controller->get_annotations( new Reading_Workspace_Request( array( 'item_id' => 41, 'version_id' => 91 ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 'pdf:00000004' === $response->data[0]['sort_key'], 'reading-workspace-derives-blank-sort-key-ephemerally-on-read' );
reading_workspace_assert( array() === $GLOBALS['wpdb']->update_calls && array() === $GLOBALS['wpdb']->schema_writes, 'reading-workspace-get-annotations-performs-no-update-or-ddl' );

reading_workspace_reset();
$GLOBALS['reading_workspace_schema']['annotations_table'] = false;
$GLOBALS['reading_workspace_schema']['ready'] = false;
$response = $controller->get_annotations( new Reading_Workspace_Request( array() ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'free_library_reading_workspace_migration_required', 503 ), 'reading-workspace-missing-annotations-table-is-a-bounded-read-error' );

reading_workspace_reset();
$GLOBALS['reading_workspace_schema']['tags_column'] = false;
$GLOBALS['reading_workspace_schema']['ready'] = false;
$GLOBALS['wpdb']->annotation_list = array(
    array(
        'id' => 57,
        'user_id' => 7,
        'item_id' => 41,
        'version_id' => 91,
        'format' => 'pdf',
        'annotation_type' => 'bookmark',
        'locator_json' => '{}',
        'selected_text' => '',
        'note' => '',
        'color' => '',
        'citation_text' => '',
        'visibility' => 'private',
        'sort_key' => '',
        'created_at' => '2026-08-12 00:00:00',
        'updated_at' => '2026-08-12 00:00:00',
        'item_title' => 'Research',
        'item_slug' => 'research',
    ),
);
$response = $controller->get_annotations( new Reading_Workspace_Request( array() ) );
reading_workspace_assert( $response instanceof WP_REST_Response, 'reading-workspace-legacy-missing-tags-keeps-ordinary-list-reads-available' );
reading_workspace_assert( array() === $response->data[0]['tags'], 'reading-workspace-legacy-missing-tags-serializes-an-empty-tag-list' );
$response = $controller->get_annotations( new Reading_Workspace_Request( array( 'tag' => 'Theory' ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'free_library_reading_workspace_migration_required', 503 ), 'reading-workspace-tag-filter-requires-tags-migration' );
$response = $controller->get_annotations( new Reading_Workspace_Request( array( 'search' => 'Theory' ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'free_library_reading_workspace_migration_required', 503 ), 'reading-workspace-search-requires-tags-migration' );
$response = $controller->create_annotation( new Reading_Workspace_Request( array( 'version_id' => 91 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'free_library_reading_workspace_migration_required', 503 ), 'reading-workspace-create-requires-fully-ready-schema-after-authorization' );
$response = $controller->update_progress( new Reading_Workspace_Request( array( 'version_id' => 91, 'progress_percent' => 15 ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 201 === $response->status && 1 === count( $GLOBALS['wpdb']->insert_calls ), 'reading-workspace-annotation-schema-incompleteness-does-not-block-authorized-progress-writes' );
$GLOBALS['wpdb']->annotation = array_merge( $GLOBALS['wpdb']->annotation_list[0], array( 'id' => 58, 'user_id' => 99 ) );
$response = $controller->update_annotation( new Reading_Workspace_Request( array( 'id' => 58, 'note' => 'must remain hidden' ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'not_found', 404 ), 'reading-workspace-foreign-annotation-404-wins-before-schema-migration-error' );
$GLOBALS['wpdb']->annotation = $GLOBALS['wpdb']->annotation_list[0];
$response = $controller->update_annotation( new Reading_Workspace_Request( array( 'id' => 57, 'note' => 'blocked pending migration' ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'free_library_reading_workspace_migration_required', 503 ) && array() === $GLOBALS['wpdb']->update_calls, 'reading-workspace-owned-annotation-update-requires-schema-after-ownership-lookup' );
$response = $controller->delete_annotation( new Reading_Workspace_Request( array( 'id' => 57 ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 200 === $response->status && 1 === count( $GLOBALS['wpdb']->delete_calls ), 'reading-workspace-delete-remains-available-on-a-legacy-schema' );

reading_workspace_reset();
$GLOBALS['reading_workspace_schema']['sort_key_column'] = false;
$GLOBALS['reading_workspace_schema']['item_location_index'] = false;
$GLOBALS['reading_workspace_schema']['ready'] = false;
$GLOBALS['wpdb']->annotation_list = array();
$controller->get_annotations( new Reading_Workspace_Request( array( 'item_id' => 41, 'version_id' => 91 ) ) );
reading_workspace_assert( false === strpos( $GLOBALS['wpdb']->last_query, 'sort_key' ) && false !== strpos( $GLOBALS['wpdb']->last_query, 'ORDER BY a.created_at ASC, a.id ASC' ), 'reading-workspace-missing-sort-schema-uses-safe-created-order-without-sort-key-sql' );
reading_workspace_assert( array() === $GLOBALS['wpdb']->schema_writes && array() === $GLOBALS['wpdb']->update_calls, 'reading-workspace-legacy-sort-read-remains-zero-write' );

reading_workspace_reset();
$GLOBALS['wpdb']->annotation = array(
    'id' => 55,
    'user_id' => 99,
    'item_id' => 41,
    'version_id' => 91,
    'format' => 'pdf',
    'annotation_type' => 'note',
    'locator_json' => '{}',
    'selected_text' => '',
    'note' => 'not ours',
    'color' => '',
    'citation_text' => '',
    'tags' => '[]',
    'visibility' => 'private',
    'sort_key' => '',
    'created_at' => '2026-08-12 00:00:00',
    'updated_at' => '2026-08-12 00:00:00',
);
$response = $controller->update_annotation( new Reading_Workspace_Request( array( 'id' => 55, 'note' => 'overwrite' ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'not_found', 404 ), 'reading-workspace-does-not-enumerate-another-users-annotation' );
reading_workspace_assert( array() === $GLOBALS['wpdb']->update_calls, 'reading-workspace-never-updates-another-users-annotation' );
reading_workspace_assert( array() === $GLOBALS['reading_workspace_access_calls'], 'reading-workspace-annotation-update-does-not-evaluate-item-policy' );
$response = $controller->delete_annotation( new Reading_Workspace_Request( array( 'id' => 55 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'not_found', 404 ), 'reading-workspace-does-not-delete-another-users-annotation' );
reading_workspace_assert( array() === $GLOBALS['wpdb']->delete_calls, 'reading-workspace-owner-check-precedes-annotation-deletion' );
reading_workspace_assert( array() === $GLOBALS['reading_workspace_access_calls'], 'reading-workspace-annotation-delete-does-not-evaluate-item-policy' );

reading_workspace_reset();
$GLOBALS['wpdb']->progress_list = array();
$controller->get_progress( new Reading_Workspace_Request( array( 'limit' => 10 ) ) );
reading_workspace_assert( false !== strpos( $GLOBALS['wpdb']->last_query, 'p.user_id = %d' ) && 7 === (int) $GLOBALS['wpdb']->last_args[0], 'reading-workspace-progress-list-is-current-user-scoped' );
reading_workspace_assert( array() === $GLOBALS['reading_workspace_access_calls'], 'reading-workspace-no-context-progress-list-does-not-evaluate-item-policy' );
$GLOBALS['wpdb']->annotation_list = array();
$controller->get_annotations( new Reading_Workspace_Request( array( 'limit' => 10 ) ) );
reading_workspace_assert( false !== strpos( $GLOBALS['wpdb']->last_query, 'a.user_id = %d' ) && 7 === (int) $GLOBALS['wpdb']->last_args[0], 'reading-workspace-annotation-list-is-current-user-scoped' );
reading_workspace_assert( array() === $GLOBALS['reading_workspace_access_calls'], 'reading-workspace-no-context-annotation-list-does-not-evaluate-item-policy' );

reading_workspace_reset();
$GLOBALS['wpdb']->annotation_list = array();
$controller->get_annotations( new Reading_Workspace_Request( array( 'limit' => 10 ) ) );
reading_workspace_assert( 1 === $GLOBALS['reading_workspace_schema_reads'], 'reading-workspace-schema-probe-runs-once-per-request' );
$controller->get_annotations( new Reading_Workspace_Request( array( 'limit' => 10 ) ) );
reading_workspace_assert( 1 === $GLOBALS['reading_workspace_schema_reads'], 'reading-workspace-remembered-ready-schema-is-not-probed-again' );
Free_Library_Reading_Workspace_Migration::forget_schema_status();
$controller->get_annotations( new Reading_Workspace_Request( array( 'limit' => 10 ) ) );
reading_workspace_assert( 2 === $GLOBALS['reading_workspace_schema_reads'], 'reading-workspace-forgetting-the-schema-status-probes-again' );

reading_workspace_reset();
$GLOBALS['wpdb']->item->status       = 'draft';
$GLOBALS['wpdb']->item->visibility   = 'public';
$GLOBALS['wpdb']->item->access_level = 'public';
$GLOBALS['reading_workspace_access_allowed'] = false;
$GLOBALS['wpdb']->annotation_list = array();
$response = $controller->get_annotations( new Reading_Workspace_Request( array( 'item_id' => 41, 'version_id' => 91, 'limit' => 10, 'offset' => 0 ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'reading-workspace-annotation-list-with-a-stale-item-filter-remains-readable' );
reading_workspace_assert( array() === $GLOBALS['reading_workspace_access_calls'], 'reading-workspace-annotation-list-with-a-stale-item-filter-does-not-evaluate-item-policy' );
reading_workspace_assert( false !== strpos( $GLOBALS['wpdb']->last_query, 'a.item_id = %d' ) && false !== strpos( $GLOBALS['wpdb']->last_query, 'a.version_id = %d' ) && 41 === (int) $GLOBALS['wpdb']->last_args[1] && 91 === (int) $GLOBALS['wpdb']->last_args[2] && 10 === (int) $GLOBALS['wpdb']->last_args[3] && 0 === (int) $GLOBALS['wpdb']->last_args[4], 'reading-workspace-annotation-list-keeps-the-item-version-limit-and-offset-filters' );

reading_workspace_reset();
$reading_total_row = static function ( $id, $type, $note, $tags, $selected_text = '' ) {
	return array(
		'id' => $id,
		'user_id' => 7,
		'item_id' => 41,
		'version_id' => 91,
		'format' => 'pdf',
		'annotation_type' => $type,
		'locator_json' => '{}',
		'selected_text' => $selected_text,
		'note' => $note,
		'color' => '',
		'citation_text' => '',
		'tags' => $tags,
		'visibility' => 'private',
		'sort_key' => '',
		'created_at' => '2026-08-12 00:00:00',
		'updated_at' => '2026-08-12 00:00:00',
		'item_title' => 'Research',
		'item_slug' => 'research',
	);
};
$GLOBALS['wpdb']->annotation_list = array(
	$reading_total_row( 61, 'note', 'Theory of gardens', '["Theory"]' ),
	$reading_total_row( 62, 'note', 'Other', '[]' ),
	$reading_total_row( 63, 'highlight', '', '[]', 'plain mark' ),
	$reading_total_row( 64, 'highlight', 'Margin note', '[]', 'marked text' ),
	$reading_total_row( 65, 'bookmark', '', '[]' ),
	$reading_total_row( 66, 'bookmark', 'Bookmark note', '[]', 'quoted text' ),
	$reading_total_row( 67, 'citation', 'Citation note', '[]', 'cited passage' ),
	$reading_total_row( 68, 'citation', '', '[]' ),
);
$response = $controller->get_annotations( new Reading_Workspace_Request( array( 'limit' => 10 ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && '8' === $response->get_header( 'X-WP-Total' ), 'reading-workspace-annotation-list-total-counts-every-row-without-filters' );
$response = $controller->get_annotations( new Reading_Workspace_Request( array( 'annotation_type' => 'note' ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && '5' === $response->get_header( 'X-WP-Total' ) && array( 61, 62, 64, 66, 67 ) === array_column( $response->data, 'id' ), 'reading-workspace-note-filter-takes-notes-and-every-row-displayed-as-a-note' );
$counts = json_decode( (string) $response->get_header( 'X-WP-Type-Counts' ), true );
reading_workspace_assert( array( 'bookmark' => 1, 'citation' => 1, 'highlight' => 1, 'note' => 5 ) === $counts, 'reading-workspace-type-counts-keep-every-type-while-one-is-chosen' );
// Another member's row is out of scope, and a removed item leaves no joined
// title for the search to match even though the annotation row remains.
$chip_rows                      = $GLOBALS['wpdb']->annotation_list;
$GLOBALS['wpdb']->annotation_list = array_merge(
	$chip_rows,
	array(
		array_merge( $reading_total_row( 69, 'bookmark', '', '[]' ), array( 'item_id' => 999 ) ),
		array_merge( $reading_total_row( 70, 'note', 'Foreign note', '[]' ), array( 'user_id' => 8 ) ),
	)
);
$response = $controller->get_annotations( new Reading_Workspace_Request( array( 'annotation_type' => 'note', 'search' => 'Research' ) ) );
$counts   = json_decode( (string) $response->get_header( 'X-WP-Type-Counts' ), true );
reading_workspace_assert( array( 'bookmark' => 1, 'citation' => 1, 'highlight' => 1, 'note' => 5 ) === $counts, 'reading-workspace-type-counts-scope-to-the-member-and-ignore-removed-item-placeholders' );
$GLOBALS['wpdb']->annotation_list = $chip_rows;
$response = $controller->get_annotations( new Reading_Workspace_Request( array( 'annotation_type' => 'highlight' ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && '1' === $response->get_header( 'X-WP-Total' ) && array( 63 ) === array_column( $response->data, 'id' ), 'reading-workspace-highlight-filter-excludes-highlights-displayed-as-notes' );
$response = $controller->get_annotations( new Reading_Workspace_Request( array( 'annotation_type' => 'bookmark' ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && '1' === $response->get_header( 'X-WP-Total' ) && array( 65 ) === array_column( $response->data, 'id' ), 'reading-workspace-bookmark-filter-excludes-bookmarks-displayed-as-notes' );
$response = $controller->get_annotations( new Reading_Workspace_Request( array( 'annotation_type' => 'citation' ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && '1' === $response->get_header( 'X-WP-Total' ) && array( 68 ) === array_column( $response->data, 'id' ), 'reading-workspace-citation-filter-excludes-citations-displayed-as-notes' );
$response = $controller->get_annotations( new Reading_Workspace_Request( array( 'annotation_type' => 'note', 'limit' => 2, 'offset' => 2 ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && '5' === $response->get_header( 'X-WP-Total' ) && array( 64, 66 ) === array_column( $response->data, 'id' ), 'reading-workspace-filtered-page-boundary-keeps-the-filtered-total-and-row' );
$response = $controller->get_annotations( new Reading_Workspace_Request( array( 'annotation_type' => 'progress' ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'bad_request', 400 ), 'reading-workspace-annotation-list-refuses-an-unknown-type' );
$response = $controller->get_annotations( new Reading_Workspace_Request( array( 'search' => 'Theory' ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && '1' === $response->get_header( 'X-WP-Total' ), 'reading-workspace-annotation-search-filter-changes-the-total' );
$response = $controller->get_annotations( new Reading_Workspace_Request( array( 'annotation_type' => 'highlight', 'search' => 'Theory' ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && '0' === $response->get_header( 'X-WP-Total' ) && array( 'bookmark' => 0, 'citation' => 0, 'highlight' => 0, 'note' => 1 ) === json_decode( (string) $response->get_header( 'X-WP-Type-Counts' ), true ), 'reading-workspace-type-counts-follow-the-other-filters' );
$response = $controller->get_annotations( new Reading_Workspace_Request( array( 'tag' => 'Theory' ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && '1' === $response->get_header( 'X-WP-Total' ), 'reading-workspace-annotation-tag-filter-changes-the-total' );
$GLOBALS['wpdb']->progress_list = array(
	array( 'id' => 71, 'user_id' => 7, 'item_id' => 41, 'version_id' => 91, 'format' => 'pdf', 'locator_json' => '{}', 'progress_percent' => 10, 'last_read_at' => '2026-08-12 00:00:00', 'created_at' => '2026-08-12 00:00:00', 'updated_at' => '2026-08-12 00:00:00', 'item_title' => 'Theory', 'item_slug' => 'theory', 'version_original_filename' => '', 'version_variant_label' => '', 'version_file_type' => '', 'version_language_code' => '' ),
	array( 'id' => 72, 'user_id' => 7, 'item_id' => 42, 'version_id' => 92, 'format' => 'epub', 'locator_json' => '{}', 'progress_percent' => 20, 'last_read_at' => '2026-08-11 00:00:00', 'created_at' => '2026-08-11 00:00:00', 'updated_at' => '2026-08-11 00:00:00', 'item_title' => 'Other', 'item_slug' => 'other', 'version_original_filename' => '', 'version_variant_label' => '', 'version_file_type' => '', 'version_language_code' => '' ),
);
$response = $controller->get_progress( new Reading_Workspace_Request( array( 'limit' => 10 ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && '2' === $response->get_header( 'X-WP-Total' ), 'reading-workspace-progress-list-total-counts-every-row-without-filters' );
$response = $controller->get_progress( new Reading_Workspace_Request( array( 'limit' => 10, 'search' => 'Theory' ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && '1' === $response->get_header( 'X-WP-Total' ), 'reading-workspace-progress-search-filter-changes-the-total' );

reading_workspace_reset();
$GLOBALS['wpdb']->progress = null;
$response = $controller->get_progress( new Reading_Workspace_Request( array( 'version_id' => 91 ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && null === $response->data, 'reading-workspace-context-progress-keeps-a-genuine-empty-row-as-null' );
reading_workspace_assert( 204 === $response->status, 'reading-workspace-context-progress-without-a-row-is-no-content' );

reading_workspace_reset();
$GLOBALS['wpdb']->fail_progress_row = true;
$response = $controller->get_progress( new Reading_Workspace_Request( array( 'version_id' => 91 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'reading-workspace-context-progress-row-failure-is-generic' );
reading_workspace_assert( false === strpos( $response->get_error_message(), 'secret' ), 'reading-workspace-context-progress-row-failure-does-not-leak-sql-details' );

reading_workspace_reset();
$GLOBALS['wpdb']->fail_progress_row = true;
$response = $controller->update_progress( new Reading_Workspace_Request( array( 'version_id' => 91, 'progress_percent' => 25 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'reading-workspace-progress-existing-row-failure-precedes-mutation' );
reading_workspace_assert( false === strpos( $response->get_error_message(), 'secret' ) && array() === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['wpdb']->update_calls, 'reading-workspace-progress-existing-row-failure-does-not-leak-or-write' );

reading_workspace_reset();
$GLOBALS['wpdb']->progress = array(
    'id' => 70,
    'user_id' => 7,
    'item_id' => 41,
    'version_id' => 91,
    'format' => 'pdf',
    'locator_json' => '{}',
    'progress_percent' => 10,
    'last_read_at' => '2026-08-12 00:00:00',
    'created_at' => '2026-08-12 00:00:00',
    'updated_at' => '2026-08-12 00:00:00',
);
$GLOBALS['wpdb']->fail_progress_row_on_call = 2;
$response = $controller->update_progress( new Reading_Workspace_Request( array( 'version_id' => 91, 'progress_percent' => 25 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ) && 1 === count( $GLOBALS['wpdb']->update_calls ), 'reading-workspace-progress-post-update-read-failure-is-returned-without-a-fatal' );
reading_workspace_assert( false === strpos( $response->get_error_message(), 'secret' ), 'reading-workspace-progress-post-update-read-failure-does-not-leak-sql-details' );

reading_workspace_reset();
$GLOBALS['wpdb']->progress = array(
    'id' => 70,
    'user_id' => 7,
    'item_id' => 41,
    'version_id' => 91,
    'format' => 'pdf',
    'locator_json' => '{}',
    'progress_percent' => 10,
    'last_read_at' => '2026-08-12 00:00:00',
    'created_at' => '2026-08-12 00:00:00',
    'updated_at' => '2026-08-12 00:00:00',
);
$GLOBALS['wpdb']->missing_progress_row_on_call = 2;
$response = $controller->update_progress( new Reading_Workspace_Request( array( 'version_id' => 91, 'progress_percent' => 25 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ) && 1 === count( $GLOBALS['wpdb']->update_calls ), 'reading-workspace-progress-missing-post-update-readback-is-a-bounded-error' );

reading_workspace_reset();
$GLOBALS['wpdb']->fail_progress_results = true;
$response = $controller->get_progress( new Reading_Workspace_Request( array( 'limit' => 10 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'reading-workspace-progress-list-empty-failure-is-generic' );
reading_workspace_assert( false === strpos( $response->get_error_message(), 'secret' ), 'reading-workspace-progress-list-failure-does-not-leak-sql-details' );
reading_workspace_assert( array() === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['wpdb']->update_calls, 'reading-workspace-progress-list-failure-performs-no-writes' );

reading_workspace_reset();
$GLOBALS['wpdb']->fail_annotation_results = true;
$response = $controller->get_annotations( new Reading_Workspace_Request( array( 'limit' => 10 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'reading-workspace-annotation-list-empty-failure-is-generic' );
reading_workspace_assert( false === strpos( $response->get_error_message(), 'secret' ), 'reading-workspace-annotation-list-failure-does-not-leak-sql-details' );
reading_workspace_assert( array() === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['wpdb']->update_calls, 'reading-workspace-annotation-list-failure-performs-no-writes' );

reading_workspace_reset();
$GLOBALS['wpdb']->fail_version_row = true;
$response = $controller->get_annotations( new Reading_Workspace_Request( array( 'version_id' => 91 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'reading-workspace-version-context-row-failure-is-generic' );
reading_workspace_assert( false === strpos( $response->get_error_message(), 'secret' ) && array() === $GLOBALS['reading_workspace_access_calls'], 'reading-workspace-version-context-row-failure-happens-before-policy-without-leakage' );
reading_workspace_assert( array() === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['wpdb']->update_calls, 'reading-workspace-version-context-row-failure-performs-no-writes' );

reading_workspace_reset();
$GLOBALS['wpdb']->fail_item_row = true;
$response = $controller->get_annotations( new Reading_Workspace_Request( array( 'item_id' => 41 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'reading-workspace-item-context-row-failure-is-generic' );
reading_workspace_assert( false === strpos( $response->get_error_message(), 'secret' ) && array() === $GLOBALS['reading_workspace_access_calls'], 'reading-workspace-item-context-row-failure-happens-before-policy-without-leakage' );

reading_workspace_reset();
$GLOBALS['wpdb']->annotation = null;
$response = $controller->update_annotation( new Reading_Workspace_Request( array( 'id' => 55, 'note' => 'missing remains missing' ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'not_found', 404 ), 'reading-workspace-annotation-row-absence-remains-not-found' );

reading_workspace_reset();
$GLOBALS['wpdb']->fail_annotation_row = true;
$response = $controller->update_annotation( new Reading_Workspace_Request( array( 'id' => 55, 'note' => 'must remain unchanged' ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'reading-workspace-annotation-ownership-read-failure-is-generic' );
reading_workspace_assert( false === strpos( $response->get_error_message(), 'secret' ) && array() === $GLOBALS['wpdb']->update_calls, 'reading-workspace-annotation-ownership-read-failure-precedes-update-without-leakage' );
$response = $controller->delete_annotation( new Reading_Workspace_Request( array( 'id' => 55 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ) && array() === $GLOBALS['wpdb']->delete_calls, 'reading-workspace-annotation-ownership-read-failure-precedes-delete' );

reading_workspace_reset();
$GLOBALS['wpdb']->annotation = array(
    'id' => 55,
    'user_id' => 7,
    'item_id' => 41,
    'version_id' => 91,
    'format' => 'pdf',
    'annotation_type' => 'note',
    'locator_json' => '{}',
    'selected_text' => '',
    'note' => 'before',
    'color' => '',
    'citation_text' => '',
    'tags' => '[]',
    'visibility' => 'private',
    'sort_key' => '',
    'created_at' => '2026-08-12 00:00:00',
    'updated_at' => '2026-08-12 00:00:00',
    'item_title' => 'Research',
    'item_slug' => 'research',
);
$GLOBALS['wpdb']->fail_annotation_row_on_call = 2;
$response = $controller->update_annotation( new Reading_Workspace_Request( array( 'id' => 55, 'note' => 'persisted before failed readback' ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ) && 1 === count( $GLOBALS['wpdb']->update_calls ), 'reading-workspace-annotation-post-update-read-failure-is-returned-without-a-fatal' );
reading_workspace_assert( false === strpos( $response->get_error_message(), 'secret' ), 'reading-workspace-annotation-post-update-read-failure-does-not-leak-sql-details' );

reading_workspace_reset();
$GLOBALS['wpdb']->annotation = array(
    'id' => 55,
    'user_id' => 7,
    'item_id' => 41,
    'version_id' => 91,
    'format' => 'pdf',
    'annotation_type' => 'note',
    'locator_json' => '{}',
    'selected_text' => '',
    'note' => 'before',
    'color' => '',
    'citation_text' => '',
    'tags' => '[]',
    'visibility' => 'private',
    'sort_key' => '',
    'created_at' => '2026-08-12 00:00:00',
    'updated_at' => '2026-08-12 00:00:00',
    'item_title' => 'Research',
    'item_slug' => 'research',
);
$GLOBALS['wpdb']->missing_annotation_row_on_call = 2;
$response = $controller->update_annotation( new Reading_Workspace_Request( array( 'id' => 55, 'note' => 'persisted before missing readback' ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ) && 1 === count( $GLOBALS['wpdb']->update_calls ), 'reading-workspace-annotation-missing-post-update-readback-is-a-bounded-error' );

reading_workspace_reset();
$GLOBALS['reading_workspace_manage_collection'] = true;
$GLOBALS['wpdb']->fail_collection_col = true;
$response = $controller->get_progress( new Reading_Workspace_Request( array( 'collection_id' => 9 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'reading-workspace-collection-descendant-empty-failure-is-generic' );
reading_workspace_assert( false === strpos( $response->get_error_message(), 'secret' ) && array() === $GLOBALS['wpdb']->insert_calls, 'reading-workspace-collection-descendant-failure-does-not-leak-or-write' );

reading_workspace_reset();
$GLOBALS['reading_workspace_manage_collection'] = false;
$response = $controller->get_progress( new Reading_Workspace_Request( array( 'collection_id' => 9 ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && array() === $response->data && false !== strpos( $GLOBALS['wpdb']->last_query, '1 = 0' ), 'reading-workspace-inaccessible-collection-keeps-a-successful-empty-scope' );

reading_workspace_reset();
$GLOBALS['reading_workspace_manage_collection'] = true;
$response = $controller->get_progress( new Reading_Workspace_Request( array( 'collection_id' => 9 ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && false !== strpos( $GLOBALS['wpdb']->last_query, 'EXISTS' ), 'reading-workspace-managed-collection-keeps-a-successful-descendant-scope' );

// Request format cannot turn non-reader media into a reader reference.
$admission_cases = array(
	array( 'youtube', 'video', 'ordinary.mp4' ),
	array( 'youtube', 'video', 'spoof.pdf' ),
	array( ' YouTube ', 'pdf', 'spoof.pdf' ),
	array( 'youtube', 'application/epub+zip', 'spoof.epub' ),
	array( 'youtube', '', 'spoof.PDF' ),
	array( 'upload', 'video', 'spoof.epub' ),
	array( 'upload', ' AUDIO ', 'spoof.pdf' ),
	array( 'upload', 'Image', 'spoof.pdf' ),
	array( 'upload', ' VIDEO/MP4 ', 'spoof.pdf' ),
	array( 'upload', ' AuDiO/OgG ', 'spoof.epub' ),
	array( 'upload', ' IMAGE/PNG ', 'spoof.pdf' ),
	array( 'upload', 'application/octet-stream', 'ordinary.bin' ),
	array( 'upload', '', 'ordinary.txt' ),
);
foreach ( array( 'update_progress', 'create_annotation' ) as $admission_method ) {
	foreach ( $admission_cases as $admission_case ) {
		foreach ( array( null, 'pdf', 'epub' ) as $admission_format ) {
			reading_workspace_reset();
			$GLOBALS['wpdb']->version->source_type       = $admission_case[0];
			$GLOBALS['wpdb']->version->file_type         = $admission_case[1];
			$GLOBALS['wpdb']->version->original_filename = $admission_case[2];
			$GLOBALS['wpdb']->version->version_role      = 'main';
			$GLOBALS['wpdb']->version->provider_managed  = 0;
			$admission_params                            = array(
				'version_id'       => 91,
				'progress_percent' => 25,
				'annotation_type'  => 'note',
				'note'             => 'finite note',
			);
			if ( null !== $admission_format ) {
				$admission_params['format'] = $admission_format;
			}
			$response = $controller->$admission_method( new Reading_Workspace_Request( $admission_params ) );
			reading_workspace_assert( reading_workspace_error_is( $response, 'reader_version_unsupported', 400 ), 'new-reader-writer-rejects-nonreader-media-with-any-request-format' );
			reading_workspace_assert( 'Reading progress and annotations require a PDF or EPUB file version.' === $response->get_error_message() && array( 'status' => 400 ) === $response->get_error_data(), 'unsupported-reader-error-is-fixed-and-has-no-source-payload' );
			reading_workspace_assert( array() === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['wpdb']->update_calls && array() === $GLOBALS['wpdb']->delete_calls && array() === $GLOBALS['wpdb']->schema_writes, 'unsupported-reader-media-causes-no-writes' );
			reading_workspace_assert( 1 === count( $GLOBALS['reading_workspace_access_calls'] ), 'unsupported-reader-media-is-rejected-after-existing-policy' );
		}
	}

	foreach ( array(
		array( 'pdf', 'ordinary.bin', 'pdf' ),
		array( ' APPLICATION/PDF ', 'ordinary.bin', 'pdf' ),
		array( 'epub', 'ordinary.bin', 'epub' ),
		array( 'application/epub+zip', 'ordinary.bin', 'epub' ),
		array( ' APPLICATION/X-EPUB+ZIP ', 'ordinary.bin', 'epub' ),
		array( '', 'legacy.PDF', 'pdf' ),
		array( 'application/octet-stream', 'legacy.epub', 'epub' ),
	) as $admission_case ) {
		reading_workspace_reset();
		$GLOBALS['wpdb']->version->source_type       = 'upload';
		$GLOBALS['wpdb']->version->file_type         = $admission_case[0];
		$GLOBALS['wpdb']->version->original_filename = $admission_case[1];
		$response                                    = $controller->$admission_method(
			new Reading_Workspace_Request(
				array(
					'version_id'       => 91,
					'annotation_type'  => 'note',
					'note'             => 'reader note',
					'progress_percent' => 25,
				)
			)
		);
		reading_workspace_assert( $response instanceof WP_REST_Response && 201 === $response->status && $admission_case[2] === $response->data['format'], 'reader-native-alias-and-legacy-filename-admission-preserved' );
	}

	reading_workspace_reset();
	$response = $controller->$admission_method(
		new Reading_Workspace_Request(
			array(
				'item_id'          => 41,
				'annotation_type'  => 'note',
				'note'             => 'item-only note',
				'progress_percent' => 25,
			)
		)
	);
	reading_workspace_assert( $response instanceof WP_REST_Response && 201 === $response->status && 0 === $response->data['version_id'], 'item-only-notes-and-progress-admission-preserved' );

	reading_workspace_reset();
	$response = $controller->$admission_method(
		new Reading_Workspace_Request(
			array(
				'version_id'      => 91,
				'format'          => 'epub',
				'annotation_type' => 'note',
				'note'            => 'existing format semantics',
			)
		)
	);
	reading_workspace_assert( $response instanceof WP_REST_Response && 'epub' === $response->data['format'], 'explicit-reader-format-mismatch-semantics-preserved' );

	foreach ( array( 'forbidden', 'pending' ) as $admission_precedence ) {
		reading_workspace_reset();
		$GLOBALS['wpdb']->version->source_type = 'youtube';
		$GLOBALS['wpdb']->version->file_type   = 'video';
		if ( 'forbidden' === $admission_precedence ) {
			$GLOBALS['reading_workspace_access_allowed'] = false;
		} else {
			$GLOBALS['wpdb']->version->readiness_status = 'pending';
		}
		$response = $controller->$admission_method(
			new Reading_Workspace_Request(
				array(
					'version_id' => 91,
					'format'     => 'pdf',
				)
			)
		);
		reading_workspace_assert( reading_workspace_error_is( $response, 'forbidden' === $admission_precedence ? 'rest_forbidden' : 'reader_version_not_found', 'forbidden' === $admission_precedence ? 403 : 404 ), 'existing-access-and-readiness-precedence-preserved-for-nonreader-media' );
		reading_workspace_assert( array() === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['wpdb']->update_calls && array() === $GLOBALS['wpdb']->delete_calls, 'denied-nonreader-media-causes-no-writes' );
	}
}

// Updating an existing progress record also requires new-writer admission.
reading_workspace_reset();
$GLOBALS['wpdb']->version->source_type = 'youtube';
$GLOBALS['wpdb']->version->file_type   = 'video';
$GLOBALS['wpdb']->progress             = array(
	'id'         => 501,
	'user_id'    => 7,
	'item_id'    => 41,
	'version_id' => 91,
);
$response                              = $controller->update_progress(
	new Reading_Workspace_Request(
		array(
			'version_id'       => 91,
			'progress_percent' => 50,
		)
	)
);
reading_workspace_assert( reading_workspace_error_is( $response, 'reader_version_unsupported', 400 ), 'existing-nonreader-progress-cannot-be-updated' );
reading_workspace_assert( array() === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['wpdb']->update_calls && array() === $GLOBALS['wpdb']->delete_calls, 'existing-nonreader-progress-update-causes-no-writes' );

// Admission follows authority, and precedes schema or payload validation.
foreach ( array( 'update_progress', 'create_annotation' ) as $admission_method ) {
	reading_workspace_reset();
	$GLOBALS['wpdb']->version->source_type        = 'youtube';
	$GLOBALS['wpdb']->version->file_type          = 'video';
	$GLOBALS['reading_workspace_schema']['ready'] = false;
	$response                                     = $controller->$admission_method(
		new Reading_Workspace_Request(
			array(
				'version_id'      => 91,
				'annotation_type' => 'invalid',
				'locator_json'    => '{invalid',
			)
		)
	);
	reading_workspace_assert( reading_workspace_error_is( $response, 'reader_version_unsupported', 400 ), 'nonreader-admission-precedes-schema-and-invalid-parameters' );
	reading_workspace_assert( array() === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['wpdb']->update_calls && array() === $GLOBALS['wpdb']->delete_calls && array() === $GLOBALS['wpdb']->schema_writes, 'nonreader-admission-precedence-causes-no-writes' );
}
// A retained reference remains readable after its version becomes non-reader media.
reading_workspace_reset();
$controller->update_progress(
	new Reading_Workspace_Request(
		array(
			'version_id'       => 91,
			'progress_percent' => 25,
		)
	)
);
$controller->create_annotation(
	new Reading_Workspace_Request(
		array(
			'version_id'      => 91,
			'annotation_type' => 'note',
			'note'            => 'retained history',
		)
	)
);
$GLOBALS['wpdb']->annotation_list            = array( $GLOBALS['wpdb']->annotation );
$GLOBALS['wpdb']->version->source_type       = 'youtube';
$GLOBALS['wpdb']->version->file_type         = 'video';
$GLOBALS['wpdb']->version->original_filename = 'ordinary.mp4';
$GLOBALS['wpdb']->insert_calls               = array();
$GLOBALS['wpdb']->update_calls               = array();
$response                                    = $controller->get_progress( new Reading_Workspace_Request( array( 'version_id' => 91 ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 25.0 === $response->data['progress_percent'], 'retained-nonreader-progress-remains-readable' );
$response = $controller->get_annotations( new Reading_Workspace_Request( array( 'version_id' => 91 ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 1 === count( $response->data ) && 'retained history' === $response->data[0]['note'], 'retained-nonreader-annotations-remain-readable' );
reading_workspace_assert( array() === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['wpdb']->update_calls && array() === $GLOBALS['wpdb']->delete_calls, 'retained-history-reads-cause-no-writes' );
$response = $controller->update_annotation(
	new Reading_Workspace_Request(
		array(
			'id'   => 501,
			'note' => 'retained annotation edit',
		)
	)
);
reading_workspace_assert( $response instanceof WP_REST_Response && 'retained annotation edit' === $response->data['note'], 'existing-annotation-update-behavior-is-unchanged' );
$response = $controller->delete_annotation( new Reading_Workspace_Request( array( 'id' => 501 ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 1 === count( $GLOBALS['wpdb']->delete_calls ), 'existing-annotation-delete-behavior-is-unchanged' );

$reading_workspace_initial_php_timezone = date_default_timezone_get();
$reading_workspace_cutoff_results       = array();
$reading_workspace_cutoff_expectations  = array(
	'today' => '2026-08-13 00:00:00',
	'week'  => '2026-08-06 00:00:00',
	'month' => '2026-07-14 00:00:00',
);

try {
	foreach ( array( 'UTC', 'Pacific/Honolulu' ) as $php_timezone ) {
		date_default_timezone_set( $php_timezone ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.timezone_change_date_default_timezone_set -- Test-only timezone variation verifies site-clock cutoff behavior across host timezones.

		foreach ( $reading_workspace_cutoff_expectations as $date_filter => $expected_cutoff ) {
			reading_workspace_reset();
			$response                           = $controller->get_progress(
				new Reading_Workspace_Request( array( 'date_filter' => $date_filter ) )
			);
			$expected_args                      = array( 7, $expected_cutoff, $expected_cutoff, 50, 0 );
			$reading_workspace_cutoff_results[] = array(
				$response instanceof WP_REST_Response
					&& false !== strpos( $GLOBALS['wpdb']->last_query, '(p.last_read_at >= %s OR p.updated_at >= %s)' )
					&& $expected_args === $GLOBALS['wpdb']->last_args,
				'reading-workspace-site-clock-' . $php_timezone . '-' . $date_filter,
			);
		}
	}
} finally {
	date_default_timezone_set( $reading_workspace_initial_php_timezone ); // phpcs:ignore WordPress.DateTime.RestrictedFunctions.timezone_change_date_default_timezone_set -- Restore the test process timezone before later assertions or fixtures run.
}

foreach ( $reading_workspace_cutoff_results as $reading_workspace_cutoff_result ) {
	reading_workspace_assert( $reading_workspace_cutoff_result[0], $reading_workspace_cutoff_result[1] );
}
reading_workspace_assert(
	date_default_timezone_get() === $reading_workspace_initial_php_timezone,
	'reading-workspace-site-clock-restores-php-timezone'
);

$annotation_postimage_seed = $matched_expected_annotation;

reading_workspace_reset();
$response = $controller->create_annotation(
	new Reading_Workspace_Request(
		array(
			'version_id' => 91,
			'note'       => 'created postimage',
			'locator'    => '0',
		)
	)
);
reading_workspace_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'annotation-create-returns-success-only-for-the-exact-stored-postimage' );
reading_workspace_assert(
	array_merge(
		array(
			'id'         => 501,
			'item_title' => 'Research',
			'item_slug'  => 'research',
		),
		$GLOBALS['wpdb']->insert_calls[0]['data']
	) === $GLOBALS['wpdb']->annotation,
	'annotation-create-postimage-keeps-every-submitted-storage-field'
);
reading_workspace_assert( 0 === $response->data['locator'], 'annotation-create-preserves-json-zero-in-the-decoded-response' );

$annotation_insert_result_cases = array(
	array( 'zero', 0 ),
	array( 'false', false ),
	array( 'string-one', '1' ),
	array( 'true', true ),
	array( 'null', null ),
	array( 'float-one', 1.0 ),
	array( 'two', 2 ),
	array( 'array', array() ),
	array( 'object', (object) array() ),
);
foreach ( $annotation_insert_result_cases as $annotation_insert_result_case ) {
	reading_workspace_reset();
	$GLOBALS['wpdb']->annotation_insert_result = $annotation_insert_result_case[1];
	$response                                  = $controller->create_annotation( new Reading_Workspace_Request( array( 'version_id' => 91 ) ) );
	$case_label                                = 'annotation-create-insert-result-' . $annotation_insert_result_case[0];
	reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), $case_label . '-is-a-finite-error' );
	reading_workspace_assert( 'Could not save annotation.' === $response->get_error_message(), $case_label . '-keeps-the-existing-message' );
	reading_workspace_assert( 1 === count( $GLOBALS['wpdb']->insert_calls ) && 0 === $GLOBALS['wpdb']->annotation_row_calls, $case_label . '-does-not-read-back-or-retry' );
	reading_workspace_assert( array() === $GLOBALS['wpdb']->update_calls && array() === $GLOBALS['wpdb']->delete_calls && array() === $GLOBALS['wpdb']->schema_writes, $case_label . '-does-not-compensate-or-run-ddl' );
}

reading_workspace_reset();
$GLOBALS['wpdb']->annotation_insert_result     = 1;
$GLOBALS['wpdb']->annotation_insert_last_error = 'secret insert driver detail';
$response                                      = $controller->create_annotation( new Reading_Workspace_Request( array( 'version_id' => 91 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'annotation-create-insert-last-error-is-finite' );
reading_workspace_assert( 'Could not save annotation.' === $response->get_error_message(), 'annotation-create-insert-last-error-does-not-leak-driver-text' );
reading_workspace_assert( 0 === $GLOBALS['wpdb']->annotation_row_calls && array() === $GLOBALS['wpdb']->delete_calls, 'annotation-create-insert-error-does-not-read-or-compensate' );

$annotation_insert_id_cases = array(
	array( 'zero', 0 ),
	array( 'negative', -1 ),
	array( 'numeric-string', '501' ),
	array( 'boolean', true ),
	array( 'float', 501.0 ),
	array( 'null', null ),
);
foreach ( $annotation_insert_id_cases as $annotation_insert_id_case ) {
	reading_workspace_reset();
	$GLOBALS['wpdb']->annotation_insert_id = $annotation_insert_id_case[1];
	$response                              = $controller->create_annotation( new Reading_Workspace_Request( array( 'version_id' => 91 ) ) );
	$case_label                            = 'annotation-create-insert-id-' . $annotation_insert_id_case[0];
	reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), $case_label . '-requires-a-native-positive-integer' );
	reading_workspace_assert( 1 === count( $GLOBALS['wpdb']->insert_calls ) && 0 === $GLOBALS['wpdb']->annotation_row_calls, $case_label . '-does-not-retry-or-read-back' );
	reading_workspace_assert( array() === $GLOBALS['wpdb']->delete_calls && array() === $GLOBALS['wpdb']->schema_writes, $case_label . '-does-not-compensate-or-run-ddl' );
}

reading_workspace_reset();
$GLOBALS['wpdb']->annotation_insert_readback_drift = array( 'note' => 'different stored note' );
$response = $controller->create_annotation(
	new Reading_Workspace_Request(
		array(
			'version_id' => 91,
			'note'       => 'intended stored note',
		)
	)
);
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'annotation-create-drifted-postimage-does-not-return-201' );
reading_workspace_assert( 'Could not load the reading annotation.' === $response->get_error_message(), 'annotation-create-postimage-mismatch-keeps-the-existing-safe-read-message' );
reading_workspace_assert( 1 === count( $GLOBALS['wpdb']->insert_calls ) && 1 === $GLOBALS['wpdb']->annotation_row_calls, 'annotation-create-postimage-mismatch-does-not-retry-or-delete' );
reading_workspace_assert( array() === $GLOBALS['wpdb']->delete_calls && array() === $GLOBALS['wpdb']->schema_writes, 'annotation-create-postimage-mismatch-does-not-compensate-or-run-ddl' );

$annotation_update_row                  = $annotation_postimage_seed;
$annotation_update_row['id']            = '55';
$annotation_update_row['user_id']       = '7';
$annotation_update_row['item_id']       = '0';
$annotation_update_row['version_id']    = '0';
$annotation_update_row['format']        = 'legacy-format-bytes';
$annotation_update_row['locator_json']  = '0';
$annotation_update_row['selected_text'] = null;
$annotation_update_row['note']          = 'before update';
$annotation_update_row['color']         = null;
$annotation_update_row['citation_text'] = 'legacy citation bytes';
$annotation_update_row['tags']          = ' legacy tags bytes ';
$annotation_update_row['sort_key']      = 'legacy sort bytes';
$annotation_update_row['created_at']    = 'legacy created bytes';
$annotation_update_row['updated_at']    = 'legacy updated bytes';

reading_workspace_reset();
$GLOBALS['wpdb']->annotation              = $annotation_update_row;
$response                                 = $controller->update_annotation(
	new Reading_Workspace_Request(
		array(
			'id'   => 55,
			'note' => '  updated annotation  ',
		)
	)
);
$annotation_update_fields                 = array(
	'format',
	'annotation_type',
	'visibility',
	'created_at',
	'updated_at',
	'locator_json',
	'selected_text',
	'note',
	'color',
	'citation_text',
	'tags',
	'sort_key',
);
$annotation_update_expected               = $annotation_update_row;
$annotation_update_expected['note']       = 'updated annotation';
$annotation_update_expected['updated_at'] = current_time( 'mysql' );
$annotation_update_stored_fields          = array_fill_keys( $annotation_update_fields, true );
$annotation_update_expected_stored        = array_intersect_key( $annotation_update_expected, $annotation_update_stored_fields );
$annotation_update_actual_stored          = array_intersect_key( $GLOBALS['wpdb']->annotation, $annotation_update_stored_fields );
reading_workspace_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'annotation-update-returns-success-after-exact-postimage-readback' );
reading_workspace_assert( $annotation_update_expected_stored === $annotation_update_actual_stored, 'annotation-update-preserves-all-omitted-raw-nullable-and-legacy-fields' );
reading_workspace_assert( 0 === $response->data['item_id'] && 0 === $response->data['version_id'] && 0 === $response->data['locator'], 'annotation-update-accepts-canonical-string-identities-and-legacy-zero-references' );
reading_workspace_assert(
	array(
		'id'         => 55,
		'user_id'    => 7,
		'item_id'    => 0,
		'version_id' => 0,
	) === $GLOBALS['wpdb']->update_calls[0]['where'],
	'annotation-update-predicate-uses-the-complete-native-identity-tuple'
);
reading_workspace_assert( array( '%d', '%d', '%d', '%d' ) === $GLOBALS['wpdb']->update_calls[0]['where_format'], 'annotation-update-predicate-types-every-identity-as-an-integer' );
reading_workspace_assert(
	array(
		'note'       => 'updated annotation',
		'updated_at' => current_time( 'mysql' ),
	) === $GLOBALS['wpdb']->update_calls[0]['data'],
	'annotation-update-writes-only-supplied-fields-and-updated-time'
);

reading_workspace_reset();
$annotation_noop_row                       = $annotation_postimage_seed;
$annotation_noop_row['note']               = 'already intended';
$annotation_noop_row['updated_at']         = current_time( 'mysql' );
$GLOBALS['wpdb']->annotation               = $annotation_noop_row;
$GLOBALS['wpdb']->annotation_update_result = 0;
$response                                  = $controller->update_annotation(
	new Reading_Workspace_Request(
		array(
			'id'   => 55,
			'note' => 'already intended',
		)
	)
);
reading_workspace_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'annotation-update-zero-row-no-op-succeeds-after-exact-readback' );
reading_workspace_assert( $annotation_noop_row === $GLOBALS['wpdb']->annotation && 1 === count( $GLOBALS['wpdb']->update_calls ), 'annotation-update-zero-row-no-op-does-not-apply-or-retry-a-write' );

reading_workspace_reset();
$GLOBALS['wpdb']->annotation               = $annotation_postimage_seed;
$GLOBALS['wpdb']->annotation_update_result = 0;
$response                                  = $controller->update_annotation(
	new Reading_Workspace_Request(
		array(
			'id'   => 55,
			'note' => 'not applied',
		)
	)
);
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'annotation-update-zero-row-different-postimage-is-a-finite-error' );
reading_workspace_assert( 'Could not load the updated reading annotation.' === $response->get_error_message(), 'annotation-update-zero-row-different-postimage-keeps-the-existing-safe-message' );
reading_workspace_assert( $annotation_postimage_seed === $GLOBALS['wpdb']->annotation && 1 === count( $GLOBALS['wpdb']->update_calls ), 'annotation-update-zero-row-different-postimage-is-not-applied-or-retried' );

$annotation_update_result_cases = array(
	array( 'false', false ),
	array( 'true', true ),
	array( 'string-zero', '0' ),
	array( 'string-one', '1' ),
	array( 'zero-point-zero', 0.0 ),
	array( 'one-point-zero', 1.0 ),
	array( 'negative', -1 ),
	array( 'two', 2 ),
	array( 'null', null ),
	array( 'array', array() ),
	array( 'object', (object) array() ),
);
foreach ( $annotation_update_result_cases as $annotation_update_result_case ) {
	reading_workspace_reset();
	$GLOBALS['wpdb']->annotation               = $annotation_postimage_seed;
	$GLOBALS['wpdb']->annotation_update_result = $annotation_update_result_case[1];
	$response                                  = $controller->update_annotation(
		new Reading_Workspace_Request(
			array(
				'id'   => 55,
				'note' => 'requested',
			)
		)
	);
	$case_label                                = 'annotation-update-result-' . $annotation_update_result_case[0];
	reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), $case_label . '-requires-native-zero-or-one' );
	reading_workspace_assert( 1 === count( $GLOBALS['wpdb']->update_calls ) && 1 === $GLOBALS['wpdb']->annotation_row_calls, $case_label . '-does-not-read-back-or-retry' );
	reading_workspace_assert( $annotation_postimage_seed === $GLOBALS['wpdb']->annotation && array() === $GLOBALS['wpdb']->delete_calls && array() === $GLOBALS['wpdb']->schema_writes, $case_label . '-does-not-apply-compensate-or-run-ddl' );
}

reading_workspace_reset();
$GLOBALS['wpdb']->annotation                   = $annotation_postimage_seed;
$GLOBALS['wpdb']->annotation_update_last_error = 'secret update driver detail';
$response                                      = $controller->update_annotation(
	new Reading_Workspace_Request(
		array(
			'id'   => 55,
			'note' => 'requested',
		)
	)
);
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'annotation-update-last-error-is-finite' );
reading_workspace_assert( 'Could not update annotation.' === $response->get_error_message(), 'annotation-update-last-error-does-not-leak-driver-text' );
reading_workspace_assert( 1 === count( $GLOBALS['wpdb']->update_calls ) && 1 === $GLOBALS['wpdb']->annotation_row_calls, 'annotation-update-last-error-prevents-readback-and-retry' );

reading_workspace_reset();
$GLOBALS['wpdb']->annotation                       = $annotation_postimage_seed;
$GLOBALS['wpdb']->annotation_update_readback_drift = array( 'note' => 'readback drift' );
$response = $controller->update_annotation(
	new Reading_Workspace_Request(
		array(
			'id'   => 55,
			'note' => 'requested',
		)
	)
);
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'annotation-update-drifted-postimage-is-a-finite-error' );
reading_workspace_assert( 'Could not load the updated reading annotation.' === $response->get_error_message(), 'annotation-update-drift-keeps-the-existing-safe-message' );
reading_workspace_assert( 1 === count( $GLOBALS['wpdb']->update_calls ) && 'readback drift' === $GLOBALS['wpdb']->annotation['note'], 'annotation-update-drift-is-not-retried-or-compensated' );

reading_workspace_reset();
$GLOBALS['wpdb']->annotation                     = $annotation_postimage_seed;
$GLOBALS['wpdb']->missing_annotation_row_on_call = 2;
$response                                        = $controller->update_annotation(
	new Reading_Workspace_Request(
		array(
			'id'   => 55,
			'note' => 'requested',
		)
	)
);
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'annotation-update-missing-postimage-is-a-finite-error' );
reading_workspace_assert( 1 === count( $GLOBALS['wpdb']->update_calls ) && 2 === $GLOBALS['wpdb']->annotation_row_calls, 'annotation-update-missing-postimage-does-not-retry-or-compensate' );

reading_workspace_reset();
$GLOBALS['wpdb']->annotation                  = $annotation_postimage_seed;
$GLOBALS['wpdb']->fail_annotation_row_on_call = 2;
$response                                     = $controller->update_annotation(
	new Reading_Workspace_Request(
		array(
			'id'   => 55,
			'note' => 'requested',
		)
	)
);
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'annotation-update-readback-error-is-finite' );
reading_workspace_assert( false === strpos( $response->get_error_message(), 'secret' ) && 1 === count( $GLOBALS['wpdb']->update_calls ), 'annotation-update-readback-error-does-not-leak-or-retry' );

$annotation_invalid_preimage_cases = array(
	array( 'missing-id', 'id', null, true, true ),
	array( 'missing-user-id', 'user_id', null, true, true ),
	array( 'missing-item-id', 'item_id', null, true, true ),
	array( 'missing-version-id', 'version_id', null, true, true ),
	array( 'missing-format', 'format', null, true, false ),
	array( 'invalid-format', 'format', 9, false, false ),
	array( 'missing-tags', 'tags', null, true, false ),
	array( 'missing-sort-key', 'sort_key', null, true, false ),
	array( 'invalid-nullable-field', 'note', false, false, false ),
	array( 'noncanonical-id', 'id', '055', false, true ),
	array( 'noncanonical-user-id', 'user_id', '07', false, true ),
	array( 'boolean-item-id', 'item_id', true, false, true ),
	array( 'float-version-id', 'version_id', 0.0, false, true ),
	array( 'negative-item-id', 'item_id', -1, false, true ),
	array( 'signed-version-id', 'version_id', '+0', false, true ),
	array( 'leading-zero-item-id', 'item_id', '00', false, true ),
	array( 'overflow-version-id', 'version_id', (string) PHP_INT_MAX . '0', false, true ),
	array( 'array-item-id', 'item_id', array(), false, true ),
	array( 'object-version-id', 'version_id', (object) array(), false, true ),
);
foreach ( $annotation_invalid_preimage_cases as $annotation_invalid_preimage_case ) {
	reading_workspace_reset();
	$invalid_annotation_row = $annotation_postimage_seed;
	if ( $annotation_invalid_preimage_case[3] ) {
		unset( $invalid_annotation_row[ $annotation_invalid_preimage_case[1] ] );
	} else {
		$invalid_annotation_row[ $annotation_invalid_preimage_case[1] ] = $annotation_invalid_preimage_case[2];
	}
	$GLOBALS['wpdb']->annotation                     = $invalid_annotation_row;
	$GLOBALS['wpdb']->annotation_owned_read_override = $annotation_invalid_preimage_case[4];
	$params = array( 'id' => 55 );
	if ( 'missing-id' !== $annotation_invalid_preimage_case[0] && 'missing-user-id' !== $annotation_invalid_preimage_case[0] ) {
		$params['note'] = 'must not be written';
	}
	$response   = $controller->update_annotation( new Reading_Workspace_Request( $params ) );
	$case_label = 'annotation-update-invalid-preimage-' . $annotation_invalid_preimage_case[0];
	reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), $case_label . '-is-a-finite-error' );
	reading_workspace_assert( 'Could not update annotation.' === $response->get_error_message(), $case_label . '-keeps-the-existing-update-error-message' );
	reading_workspace_assert( array() === $GLOBALS['wpdb']->update_calls && array() === $GLOBALS['wpdb']->delete_calls, $case_label . '-fails-before-any-mutation' );
}

reading_workspace_reset();
$annotation_zero_locator_row                 = $annotation_postimage_seed;
$annotation_zero_locator_row['locator_json'] = '0';
$GLOBALS['wpdb']->annotation                 = $annotation_zero_locator_row;
$response                                    = $controller->update_annotation( new Reading_Workspace_Request( array( 'id' => 55 ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 200 === $response->status && 0 === $response->data['locator'], 'annotation-empty-patch-decodes-stored-json-zero-as-zero' );
reading_workspace_assert( array() === $GLOBALS['wpdb']->update_calls && '0' === $GLOBALS['wpdb']->annotation['locator_json'], 'annotation-empty-patch-keeps-stored-json-zero-bytes-without-writing' );

$annotation_delete_row               = array_diff_key(
	$annotation_postimage_seed,
	array(
		'tags'     => true,
		'sort_key' => true,
	)
);
$annotation_delete_row['id']         = '55';
$annotation_delete_row['user_id']    = '7';
$annotation_delete_row['item_id']    = '0';
$annotation_delete_row['version_id'] = '0';

reading_workspace_reset();
$GLOBALS['reading_workspace_schema']['annotations_table'] = false;
$GLOBALS['reading_workspace_schema']['tags_column']       = false;
$GLOBALS['reading_workspace_schema']['sort_key_column']   = false;
$GLOBALS['reading_workspace_schema']['ready']             = false;
$GLOBALS['wpdb']->annotation                              = $annotation_delete_row;
$response = $controller->delete_annotation( new Reading_Workspace_Request( array( 'id' => 55 ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 200 === $response->status && true === $response->data['deleted'], 'annotation-delete-proves-absence-without-optional-columns-or-readiness' );
reading_workspace_assert( null === $GLOBALS['wpdb']->annotation && 0 === $GLOBALS['reading_workspace_schema_reads'], 'annotation-delete-removes-the-matched-row-without-schema-reads' );
reading_workspace_assert( 0 === $response->data['annotation']['item_id'] && 0 === $response->data['annotation']['version_id'] && array() === $response->data['annotation']['tags'], 'annotation-delete-response-preserves-legacy-zero-identity-and-optional-tag-default' );
reading_workspace_assert(
	array(
		'id'         => 55,
		'user_id'    => 7,
		'item_id'    => 0,
		'version_id' => 0,
	) === $GLOBALS['wpdb']->delete_calls[0]['where'],
	'annotation-delete-predicate-uses-the-complete-native-identity-tuple'
);
reading_workspace_assert( array( '%d', '%d', '%d', '%d' ) === $GLOBALS['wpdb']->delete_calls[0]['where_format'], 'annotation-delete-predicate-types-every-identity-as-an-integer' );
reading_workspace_assert(
	1 === count( $GLOBALS['wpdb']->absence_calls )
		&& 'SELECT id FROM %i WHERE id = %d LIMIT 1' === $GLOBALS['wpdb']->absence_calls[0]['query']
		&& array( 'wp_free_library_reading_annotations', 55 ) === $GLOBALS['wpdb']->absence_calls[0]['args'],
	'annotation-delete-uses-the-exact-global-canonical-by-id-absence-query'
);

reading_workspace_reset();
$GLOBALS['wpdb']->annotation                       = $annotation_delete_row;
$GLOBALS['wpdb']->annotation_delete_result         = 0;
$GLOBALS['wpdb']->annotation_before_delete_enabled = true;
$GLOBALS['wpdb']->annotation_before_delete         = null;
$response = $controller->delete_annotation( new Reading_Workspace_Request( array( 'id' => 55 ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'annotation-delete-zero-result-succeeds-only-when-global-absence-is-proven' );
reading_workspace_assert( null === $GLOBALS['wpdb']->annotation && 1 === count( $GLOBALS['wpdb']->absence_calls ), 'annotation-delete-zero-result-does-not-apply-a-new-delete' );

reading_workspace_reset();
$GLOBALS['wpdb']->annotation               = $annotation_delete_row;
$GLOBALS['wpdb']->annotation_delete_result = 0;
$response                                  = $controller->delete_annotation( new Reading_Workspace_Request( array( 'id' => 55 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'annotation-delete-zero-result-with-retained-row-is-a-finite-error' );
reading_workspace_assert( 'Could not delete annotation.' === $response->get_error_message(), 'annotation-delete-retained-row-keeps-the-existing-error-message' );
reading_workspace_assert( 55 === (int) $GLOBALS['wpdb']->annotation['id'] && 1 === count( $GLOBALS['wpdb']->absence_calls ), 'annotation-delete-retained-row-is-not-retried-or-hidden-by-owner-filter' );

reading_workspace_reset();
$annotation_moved_before_delete                    = $annotation_delete_row;
$annotation_moved_before_delete['user_id']         = 8;
$GLOBALS['wpdb']->annotation                       = $annotation_delete_row;
$GLOBALS['wpdb']->annotation_delete_result         = 0;
$GLOBALS['wpdb']->annotation_before_delete         = $annotation_moved_before_delete;
$GLOBALS['wpdb']->annotation_before_delete_enabled = true;
$response = $controller->delete_annotation( new Reading_Workspace_Request( array( 'id' => 55 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'annotation-delete-owner-move-keeps-global-id-visible-and-fails' );
reading_workspace_assert( 8 === $GLOBALS['wpdb']->annotation['user_id'] && 1 === count( $GLOBALS['wpdb']->absence_calls ), 'annotation-delete-does-not-hide-a-moved-owner-behind-the-ownership-filter' );

reading_workspace_reset();
$annotation_reinserted_after_delete               = array_merge( $annotation_delete_row, array( 'user_id' => 8 ) );
$GLOBALS['wpdb']->annotation                      = $annotation_delete_row;
$GLOBALS['wpdb']->annotation_after_delete_enabled = true;
$GLOBALS['wpdb']->annotation_after_delete         = $annotation_reinserted_after_delete;
$response = $controller->delete_annotation( new Reading_Workspace_Request( array( 'id' => 55 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'annotation-delete-reinserted-id-fails-the-global-absence-postcondition' );
reading_workspace_assert( 8 === $GLOBALS['wpdb']->annotation['user_id'] && 1 === count( $GLOBALS['wpdb']->delete_calls ), 'annotation-delete-reinserted-id-is-not-retried-or-compensated' );

reading_workspace_reset();
$GLOBALS['wpdb']->annotation                        = $annotation_delete_row;
$GLOBALS['wpdb']->annotation_global_read_last_error = 'secret global read failure';
$response = $controller->delete_annotation( new Reading_Workspace_Request( array( 'id' => 55 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'annotation-delete-absence-query-error-is-finite' );
reading_workspace_assert( 'Could not delete annotation.' === $response->get_error_message(), 'annotation-delete-absence-query-error-does-not-leak-driver-text' );
reading_workspace_assert( null === $GLOBALS['wpdb']->annotation && 1 === count( $GLOBALS['wpdb']->delete_calls ), 'annotation-delete-absence-query-error-does-not-retry-or-restore' );

reading_workspace_reset();
$GLOBALS['wpdb']->annotation                      = $annotation_delete_row;
$GLOBALS['wpdb']->annotation_global_read_override = true;
$GLOBALS['wpdb']->annotation_global_read_row      = array(
	'id'      => 55,
	'user_id' => 8,
);
$response = $controller->delete_annotation( new Reading_Workspace_Request( array( 'id' => 55 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'annotation-delete-non-null-global-row-fails-absence-proof' );
reading_workspace_assert( 1 === count( $GLOBALS['wpdb']->absence_calls ), 'annotation-delete-does-not-repeat-global-absence-reads' );

$annotation_delete_result_cases = array(
	array( 'false', false ),
	array( 'true', true ),
	array( 'string-zero', '0' ),
	array( 'string-one', '1' ),
	array( 'zero-point-zero', 0.0 ),
	array( 'one-point-zero', 1.0 ),
	array( 'negative', -1 ),
	array( 'two', 2 ),
	array( 'null', null ),
	array( 'array', array() ),
	array( 'object', (object) array() ),
);
foreach ( $annotation_delete_result_cases as $annotation_delete_result_case ) {
	reading_workspace_reset();
	$GLOBALS['wpdb']->annotation               = $annotation_delete_row;
	$GLOBALS['wpdb']->annotation_delete_result = $annotation_delete_result_case[1];
	$response                                  = $controller->delete_annotation( new Reading_Workspace_Request( array( 'id' => 55 ) ) );
	$case_label                                = 'annotation-delete-result-' . $annotation_delete_result_case[0];
	reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), $case_label . '-requires-native-zero-or-one' );
	reading_workspace_assert( 1 === count( $GLOBALS['wpdb']->delete_calls ) && 0 === count( $GLOBALS['wpdb']->absence_calls ), $case_label . '-does-not-prove-success-or-retry' );
	reading_workspace_assert( $annotation_delete_row === $GLOBALS['wpdb']->annotation && array() === $GLOBALS['wpdb']->update_calls && array() === $GLOBALS['wpdb']->schema_writes, $case_label . '-does-not-apply-or-compensate' );
}

reading_workspace_reset();
$GLOBALS['wpdb']->annotation                   = $annotation_delete_row;
$GLOBALS['wpdb']->annotation_delete_last_error = 'secret delete driver detail';
$response                                      = $controller->delete_annotation( new Reading_Workspace_Request( array( 'id' => 55 ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), 'annotation-delete-last-error-is-finite' );
reading_workspace_assert( 'Could not delete annotation.' === $response->get_error_message(), 'annotation-delete-last-error-does-not-leak-driver-text' );
reading_workspace_assert( 0 === count( $GLOBALS['wpdb']->absence_calls ) && 55 === (int) $GLOBALS['wpdb']->annotation['id'], 'annotation-delete-last-error-prevents-absence-success-and-retry' );

$annotation_delete_identity_cases = array(
	array( 'missing-item-id', 'item_id', null, true ),
	array( 'missing-version-id', 'version_id', null, true ),
	array( 'noncanonical-id', 'id', '055', false ),
	array( 'noncanonical-user-id', 'user_id', '07', false ),
	array( 'boolean-item-id', 'item_id', true, false ),
	array( 'float-version-id', 'version_id', 0.0, false ),
	array( 'negative-item-id', 'item_id', -1, false ),
	array( 'signed-version-id', 'version_id', '+0', false ),
	array( 'leading-zero-item-id', 'item_id', '00', false ),
	array( 'overflow-version-id', 'version_id', (string) PHP_INT_MAX . '0', false ),
	array( 'array-item-id', 'item_id', array(), false ),
	array( 'object-version-id', 'version_id', (object) array(), false ),
);
foreach ( $annotation_delete_identity_cases as $annotation_delete_identity_case ) {
	reading_workspace_reset();
	$invalid_delete_row = $annotation_delete_row;
	if ( $annotation_delete_identity_case[3] ) {
		unset( $invalid_delete_row[ $annotation_delete_identity_case[1] ] );
	} else {
		$invalid_delete_row[ $annotation_delete_identity_case[1] ] = $annotation_delete_identity_case[2];
	}
	$GLOBALS['wpdb']->annotation                     = $invalid_delete_row;
	$GLOBALS['wpdb']->annotation_owned_read_override = true;
	$response                                        = $controller->delete_annotation( new Reading_Workspace_Request( array( 'id' => 55 ) ) );
	$case_label                                      = 'annotation-delete-invalid-identity-' . $annotation_delete_identity_case[0];
	reading_workspace_assert( reading_workspace_error_is( $response, 'db_error', 500 ), $case_label . '-is-a-finite-error' );
	reading_workspace_assert( array() === $GLOBALS['wpdb']->delete_calls && array() === $GLOBALS['wpdb']->absence_calls, $case_label . '-fails-before-delete-or-absence-read' );
	reading_workspace_assert( 0 === $GLOBALS['reading_workspace_schema_reads'], $case_label . '-does-not-add-readiness-checks' );
}

// Size limits refuse one over the limit and accept one at the limit.
$reading_text_limits = array(
	array( 'note', 20000, 'The annotation note must not exceed 20,000 characters.' ),
	array( 'selected_text', 20000, 'The selected text must not exceed 20,000 characters.' ),
	array( 'citation_text', 4000, 'The citation text must not exceed 4,000 characters.' ),
);
foreach ( $reading_text_limits as $text_limit_case ) {
	reading_workspace_reset();
	$response = $controller->create_annotation( new Reading_Workspace_Request( array( 'version_id' => 91, $text_limit_case[0] => str_repeat( 'a', $text_limit_case[1] ) ) ) );
	reading_workspace_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'annotation-create-accepts-' . $text_limit_case[0] . '-at-limit' );
	reading_workspace_reset();
	$response = $controller->create_annotation( new Reading_Workspace_Request( array( 'version_id' => 91, $text_limit_case[0] => str_repeat( 'a', $text_limit_case[1] + 1 ) ) ) );
	reading_workspace_assert( reading_workspace_error_is( $response, 'bad_request', 400 ) && $text_limit_case[2] === $response->get_error_message(), 'annotation-create-refuses-' . $text_limit_case[0] . '-one-over-limit' );
	reading_workspace_assert( array() === $GLOBALS['wpdb']->insert_calls, 'annotation-create-over-limit-' . $text_limit_case[0] . '-writes-nothing' );
	reading_workspace_reset();
	$GLOBALS['wpdb']->annotation = $annotation_postimage_seed;
	$response                     = $controller->update_annotation( new Reading_Workspace_Request( array( 'id' => 55, $text_limit_case[0] => str_repeat( 'a', $text_limit_case[1] ) ) ) );
	reading_workspace_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'annotation-update-accepts-' . $text_limit_case[0] . '-at-limit' );
	reading_workspace_reset();
	$GLOBALS['wpdb']->annotation = $annotation_postimage_seed;
	$response                     = $controller->update_annotation( new Reading_Workspace_Request( array( 'id' => 55, $text_limit_case[0] => str_repeat( 'a', $text_limit_case[1] + 1 ) ) ) );
	reading_workspace_assert( reading_workspace_error_is( $response, 'bad_request', 400 ) && $text_limit_case[2] === $response->get_error_message(), 'annotation-update-refuses-' . $text_limit_case[0] . '-one-over-limit' );
	reading_workspace_assert( array() === $GLOBALS['wpdb']->update_calls, 'annotation-update-over-limit-' . $text_limit_case[0] . '-writes-nothing' );
}

// Multibyte note text is counted in characters, not bytes.
reading_workspace_reset();
$response = $controller->create_annotation( new Reading_Workspace_Request( array( 'version_id' => 91, 'note' => str_repeat( 'é', 20000 ) ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'annotation-create-accepts-multibyte-note-at-character-limit' );

// Locator JSON is limited by encoded size on progress and annotation writes.
reading_workspace_reset();
$response = $controller->update_progress( new Reading_Workspace_Request( array( 'version_id' => 91, 'progress_percent' => 50, 'locator' => '"' . str_repeat( 'a', 65534 ) . '"' ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'progress-accepts-locator-at-64kb-limit' );
reading_workspace_reset();
$response = $controller->update_progress( new Reading_Workspace_Request( array( 'version_id' => 91, 'progress_percent' => 50, 'locator' => '"' . str_repeat( 'a', 65535 ) . '"' ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'bad_request', 400 ) && 'The locator must not exceed 64 KB.' === $response->get_error_message(), 'progress-refuses-locator-one-byte-over-limit' );
reading_workspace_assert( array() === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['wpdb']->update_calls, 'progress-over-limit-locator-writes-nothing' );
reading_workspace_reset();
$response = $controller->create_annotation( new Reading_Workspace_Request( array( 'version_id' => 91, 'locator' => '"' . str_repeat( 'a', 65535 ) . '"' ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'bad_request', 400 ) && 'The locator must not exceed 64 KB.' === $response->get_error_message() && array() === $GLOBALS['wpdb']->insert_calls, 'annotation-create-refuses-locator-one-byte-over-limit' );

// The per-member annotation count limit applies on creation only.
reading_workspace_reset();
$GLOBALS['wpdb']->annotation_count = 9999;
$response                          = $controller->create_annotation( new Reading_Workspace_Request( array( 'version_id' => 91, 'note' => 'below the count limit' ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'annotation-create-accepts-below-count-limit' );
reading_workspace_reset();
$GLOBALS['wpdb']->annotation_count = 10000;
$response                          = $controller->create_annotation( new Reading_Workspace_Request( array( 'version_id' => 91, 'note' => 'at the count limit' ) ) );
reading_workspace_assert( reading_workspace_error_is( $response, 'annotation_limit_reached', 409 ) && 'You have reached the limit of 10,000 saved items.' === $response->get_error_message(), 'annotation-create-refuses-at-count-limit' );
reading_workspace_assert( array() === $GLOBALS['wpdb']->insert_calls, 'annotation-create-at-count-limit-writes-nothing' );
reading_workspace_reset();
$GLOBALS['wpdb']->annotation_count = 10000;
$GLOBALS['wpdb']->annotation       = $annotation_postimage_seed;
$response                          = $controller->update_annotation( new Reading_Workspace_Request( array( 'id' => 55, 'note' => 'existing annotation edit' ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'annotation-update-is-not-subject-to-count-limit' );

// A concurrent first progress save answers as an ordinary update, not 500.
$progress_race_seed = array(
	'id'               => 88,
	'user_id'          => 7,
	'item_id'          => 41,
	'version_id'       => 91,
	'format'           => 'pdf',
	'locator_json'     => '{"prior":"race"}',
	'progress_percent' => '10.00',
	'last_read_at'     => '2026-08-12 00:00:00',
	'created_at'       => '2026-08-11 00:00:00',
	'updated_at'       => '2026-08-12 00:00:00',
);
reading_workspace_reset();
$GLOBALS['wpdb']->progress_race_row = $progress_race_seed;
$response                           = $controller->update_progress( new Reading_Workspace_Request( array( 'version_id' => 91, 'progress_percent' => 80, 'locator' => array( 'page' => 3 ) ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'progress-duplicate-key-race-answers-as-update' );
reading_workspace_assert( 80.0 === $response->data['progress_percent'] && array( 'page' => 3 ) === $response->data['locator'] && 88 === $response->data['id'], 'progress-duplicate-key-race-applies-the-update-to-the-winning-row' );
reading_workspace_assert( 1 === count( $GLOBALS['wpdb']->insert_calls ) && 1 === count( $GLOBALS['wpdb']->update_calls ), 'progress-duplicate-key-race-inserts-once-and-updates-once' );
reading_workspace_assert( array( 'Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache' ) === $response->headers, 'progress-race-response-is-private-no-store' );
reading_workspace_reset();
$GLOBALS['wpdb']->progress_race_row = array_merge( $progress_race_seed, array( 'progress_percent' => '33.00' ) );
$response                           = $controller->update_progress( new Reading_Workspace_Request( array( 'version_id' => 91, 'locator' => array( 'page' => 5 ) ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 200 === $response->status && 33.0 === $response->data['progress_percent'], 'progress-duplicate-key-race-retains-winning-progress-when-omitted' );

// Reading responses carry private no-store headers on reads and writes.
reading_workspace_reset();
$GLOBALS['wpdb']->progress = $progress_race_seed;
$response                  = $controller->get_progress( new Reading_Workspace_Request( array( 'version_id' => 91 ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && array( 'Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache' ) === $response->headers, 'progress-read-is-private-no-store' );
reading_workspace_reset();
$response = $controller->create_annotation( new Reading_Workspace_Request( array( 'version_id' => 91, 'note' => 'cached nowhere' ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && array( 'Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache' ) === $response->headers, 'annotation-create-is-private-no-store' );
reading_workspace_reset();
$GLOBALS['wpdb']->annotation = $annotation_postimage_seed;
$response                     = $controller->update_annotation( new Reading_Workspace_Request( array( 'id' => 55, 'note' => 'still private' ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && array( 'Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache' ) === $response->headers, 'annotation-update-is-private-no-store' );

// List permalinks come from the joined slug with no per-row slug query.
reading_workspace_reset();
$reading_list_row = static function ( $id, $item_id, $slug ) {
	return array(
		'id'                         => $id,
		'user_id'                    => 7,
		'item_id'                    => $item_id,
		'version_id'                 => 91,
		'format'                     => 'pdf',
		'locator_json'               => '{}',
		'progress_percent'           => 10,
		'last_read_at'               => '2026-08-12 00:00:00',
		'created_at'                 => '2026-08-12 00:00:00',
		'updated_at'                 => '2026-08-12 00:00:00',
		'item_title'                 => 'Title ' . $id,
		'item_slug'                  => $slug,
		'version_original_filename'  => 'research.pdf',
		'version_variant_label'      => 'Main',
		'version_file_type'          => 'pdf',
		'version_language_code'      => 'en',
	);
};
$GLOBALS['wpdb']->progress_list = array(
	$reading_list_row( 70, 41, 'research-guide' ),
	$reading_list_row( 71, 42, '123' ),
	$reading_list_row( 72, 43, '' ),
	$reading_list_row( 73, 44, null ),
);
$response = $controller->get_progress( new Reading_Workspace_Request( array( 'limit' => 10 ) ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 4 === count( $response->data ), 'progress-list-returns-every-row' );
reading_workspace_assert( 0 === $GLOBALS['reading_workspace_id_permalink_calls'] && 2 === $GLOBALS['reading_workspace_slug_permalink_calls'], 'progress-list-builds-permalinks-from-joined-slugs-only' );
$reading_slug_queries = array_values( array_filter( $GLOBALS['wpdb']->database_calls, static function ( $call ) { return 'get_var' === $call['method'] && false !== stripos( $call['query'], 'slug' ); } ) );
reading_workspace_assert( array() === $reading_slug_queries, 'progress-list-runs-no-per-row-slug-query' );
reading_workspace_assert( 'https://example.test/item/research-guide/' === $response->data[0]['item']['permalink'] && 'https://example.test/item/123/' === $response->data[1]['item']['permalink'], 'progress-list-permalinks-match-joined-slugs-including-numeric-slugs' );
reading_workspace_assert( '' === $response->data[2]['item']['permalink'] && '' === $response->data[3]['item']['permalink'], 'progress-list-permalinks-are-empty-for-empty-or-missing-slugs' );
reading_workspace_assert( 'private, no-store, max-age=0' === ( $response->headers['Cache-Control'] ?? null ) && 'no-cache' === ( $response->headers['Pragma'] ?? null ) && isset( $response->headers['X-WP-Total'] ), 'progress-list-is-private-no-store' );
reading_workspace_reset();
$GLOBALS['wpdb']->annotation_list = array( array_merge( $reading_list_row( 74, 45, 'annotation-source' ), array( 'annotation_type' => 'note', 'selected_text' => '', 'note' => 'listed', 'color' => '', 'citation_text' => '', 'tags' => '[]', 'visibility' => 'private', 'sort_key' => '' ) ) );
$response = $controller->get_annotations( new Reading_Workspace_Request( array() ) );
reading_workspace_assert( $response instanceof WP_REST_Response && 'https://example.test/item/annotation-source/' === $response->data[0]['item']['permalink'] && 0 === $GLOBALS['reading_workspace_id_permalink_calls'], 'annotation-list-builds-permalink-from-joined-slug' );
reading_workspace_assert( 'private, no-store, max-age=0' === ( $response->headers['Cache-Control'] ?? null ) && 'no-cache' === ( $response->headers['Pragma'] ?? null ) && isset( $response->headers['X-WP-Total'] ), 'annotation-list-is-private-no-store' );

echo 'Reading workspace regression tests passed (' . (int) $GLOBALS['reading_workspace_assertions'] . " assertions).\n";

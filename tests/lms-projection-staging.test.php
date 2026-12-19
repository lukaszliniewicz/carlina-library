<?php

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

class WP_Error {
    private $code;
    private $message;
    private $data;
    public function __construct( $code, $message, $data = [] ) { $this->code=$code; $this->message=$message; $this->data=$data; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}
// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- The pre-existing standalone test combines faithful WordPress stubs with database doubles.
/**
 * Retain fixed translatable fixture text.
 *
 * @param string $value Copy.
 * @param string $domain Translation domain.
 * @return string
 */
function __( $value, $domain ) {
	projection_assert( 'free-library' === $domain, 'Alias retirement keeps its translation domain.' );
	return $value;
}
/**
 * Build a provider-free fixture URL.
 *
 * @param string $path Path.
 * @return string
 */
function home_url( $path ) {
	return 'https://example.invalid' . $path;
}
/**
 * Add the fixed fixture query argument.
 *
 * @param string $key Key.
 * @param string $value Value.
 * @param string $url Base URL.
 * @return string
 */
function add_query_arg( $key, $value, $url ) {
	return $url . '?' . $key . '=' . $value;
}
// phpcs:enable Universal.Files.SeparateFunctionsFromOO.Mixed
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_title( $value ) { return trim( preg_replace( '/[^a-z0-9\-]+/', '-', strtolower( (string) $value ) ), '-' ); }
function wp_kses_post( $value ) { return (string) $value; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function esc_url_raw( $value ) { return (string) $value; }
function apply_filters( $hook, $value ) { return $value; }
function esc_sql( $value ) { return addslashes( (string) $value ); }
function current_time() { return '2026-07-22 00:00:00'; }
function free_library_localization_migration_ready() { return true; }
function free_library_normalize_language_code( $value, $fallback = 'und' ) { return $value ? strtolower( (string) $value ) : $fallback; }
function wp_get_environment_type() { return 'development'; }
function get_current_blog_id() { return 7; }

class FL_Projection_Test_DB {
    public $prefix = 'wp_';
    public $last_error = '';
	public $insert_id  = 0;

	/**
	 * Captured projected version insert emissions.
	 *
	 * @var list<array<string,mixed>>
	 */
	public $version_inserts = array();
	public $version_updates = array();

    public $in_transaction = 0;
    public $stage = null;
    public $items = [];
	/**
	 * Whether the physical YouTube alias column exists in the fake items table.
	 *
	 * @var bool
	 */
	public $items_youtube_column_exists = true;
	/**
	 * Physical-column schema response mode.
	 *
	 * @var string
	 */
	public $items_youtube_column_schema_mode = 'normal';
	/**
	 * Absent-column item identity response mode.
	 *
	 * @var string
	 */
	public $column_absence_item_id_mode = 'exact';
	/**
	 * Captured item metadata updates.
	 *
	 * @var array
	 */
	public $item_updates = array();
	/**
	 * Captured item inserts.
	 *
	 * @var array
	 */
	public $item_inserts = array();
    public $versions = [];
    public $bindings = [];
    public $sagas = [];
    public $author_ids = [];
    public $author_names = [];
	/**
	 * Inject a joined-read database error.
	 *
	 * @var bool
	 */
	public $projection_fault = false;
	/**
	 * Return the selected malformed raw result.
	 *
	 * @var bool
	 */
	public $projection_override = false;
	/**
	 * Selected joined-read result.
	 *
	 * @var mixed
	 */
	public $projection_result;
    public $author_relationships = [];
	/**
	 * Canonical linked-relation writes.
	 *
	 * @var array
	 */
	public $item_relations              = array();
    public $type_terms = [ 'course' => 1 ];
    public $query_log = [];
    public $read_failures = [];
    public $write_failures = [];
    public $errors_suppressed = false;
    public $transaction_probe_fault = '';
    public $get_col_fault = '';
    public $next_get_col_result_enabled = false;
    public $next_get_col_result = null;
    private $last_query_error_code = null;

	/**
	 * Optional public snapshot independent of current items.
	 *
	 * @var array|null
	 */
	public $snapshot_items;

	/**
	 * Optional public snapshot independent of current versions.
	 *
	 * @var array|null
	 */
	public $snapshot_versions;

	/**
	 * Native row envelope, deliberately faultable.
	 *
	 * @var mixed
	 */
	public $last_result = array();

	/**
	 * Finite native staging fault queues.
	 *
	 * @var array
	 */
	public $faults = array();

	/**
	 * Exact owned rollback snapshot.
	 *
	 * @var array
	 */
	private $transaction_snapshot = array();

	/**
	 * Apply one bounded native fault while preserving the real fake operation.
	 *
	 * @param string   $label Native operation family.
	 * @param callable $normal Faithful normal fake operation.
	 * @return mixed Native result.
	 * @throws RuntimeException Deliberate native fault.
	 */
	private function native_fault( $label, $normal ) {
		$fault = empty( $this->faults[ $label ] ) ? $normal : array_shift( $this->faults[ $label ] );
		if ( is_callable( $fault ) ) {
			return $fault( $this, $normal );
		}
		if ( 'throw' === $fault ) {
			throw new RuntimeException( 'private native fault' );
		}
		if ( 'error' === $fault ) {
			$result           = $normal();
			$this->last_error = 'private native diagnostic';
			return $result;
		}
		return $fault;
	}


    public function fail_read( $needle, $message = 'forced read failure' ) { $this->read_failures[$needle] = $message; }
    public function clear_read_failures() { $this->read_failures = []; }
    public function fail_write( $needle, $message = 'forced write failure' ) { $this->write_failures[$needle] = $message; }
    public function clear_write_failures() { $this->write_failures = []; }
	/**
	 * Apply one finite suppression fault.
	 *
	 * @param bool $suppress Requested suppression.
	 * @return mixed Native result.
	 */
	public function suppress_errors( $suppress = true ) {
		return $this->native_fault( 'suppression', fn() => $this->suppress_normal( $suppress ) );
	}

	/**
	 * Preserve the native suppression acknowledgement.
	 *
	 * @param bool $suppress Requested suppression.
	 * @return mixed Native result.
	 */
	private function suppress_normal( $suppress ) {
		$previous                = $this->errors_suppressed;
		$this->errors_suppressed = (bool) $suppress;
		return $previous;
	}
    private function read_query( $operation, $sql ) {
        $this->last_error = '';
        $this->query_log[] = [ 'operation' => $operation, 'sql' => $sql ];
        foreach ( $this->read_failures as $needle => $message ) {
            if ( false !== strpos( $sql, $needle ) ) {
                $this->last_error = $message;
                return false;
            }
        }
        return true;
    }
    private function write_query( $operation, $sql ) {
        $this->last_error = '';
        $this->query_log[] = [ 'operation' => $operation, 'sql' => $sql ];
        foreach ( $this->write_failures as $needle => $message ) {
            if ( false !== strpos( $sql, $needle ) ) {
                $this->last_error = $message;
                return false;
            }
        }
        return true;
    }
    public function get_var( $sql ) {
        if ( ! $this->read_query( 'get_var', $sql ) ) return null;
        if ( false !== strpos( $sql, 'SHOW TABLES LIKE' ) && preg_match( "/LIKE '([^']+)'/", $sql, $match ) ) return $match[1];
        if ( false !== strpos( $sql, 'SELECT youtube_code' ) ) return 'pl';
        if ( false !== strpos( $sql, 'SELECT term_id' ) && preg_match( "/slug = '([^']+)'/", $sql, $match ) ) return $this->type_terms[ stripslashes( $match[1] ) ] ?? null;
        if ( false !== strpos( $sql, 'COUNT(*) FROM wp_free_library_youtube_caption_bindings' ) && preg_match( "/youtube_caption_id = '([^']+)'/", $sql, $match ) ) {
            return count( array_filter( $this->bindings, function( $row ) use ( $match ) { return ( $row['youtube_caption_id'] ?? '' ) === stripslashes($match[1]) && 'synced' === ( $row['sync_status'] ?? '' ); } ) );
        }
        if ( false !== strpos( $sql, 'COUNT(*) FROM wp_free_library_youtube_caption_sagas' ) && preg_match( "/lms_course_id = (\d+) AND lms_revision_id = (\d+)/", $sql, $match ) ) {
            return count( array_filter( $this->sagas, function( $row ) use ( $match ) { return (int)$row['lms_course_id']===(int)$match[1] && (int)$row['lms_revision_id']===(int)$match[2] && 'committed'===($row['saga_status']??''); } ) );
        }
        return null;
    }
    public function esc_like( $value ) { return $value; }
    public function prepare( $query, ...$args ) {
        if ( 1 === count( $args ) && is_array( $args[0] ) ) $args = $args[0];
        foreach ( $args as $arg ) {
            $query = preg_replace_callback( '/%[idsf]/', function( $placeholder ) use ( $arg ) {
                if ( '%i' === $placeholder[0] ) return '`' . str_replace( '`', '``', (string) $arg ) . '`';
                return '%d' === $placeholder[0] ? (string) (int) $arg : "'" . addslashes( (string) $arg ) . "'";
            }, $query, 1 );
        }
        return $query;
    }
    public function get_row( $sql, $output = null ) {
        if ( ! $this->read_query( 'get_row', $sql ) ) return null;
        if ( 'SHOW ERRORS LIMIT 1' === $sql ) return 1305 === $this->last_query_error_code ? [ 'Code' => 1305 ] : null;
        if ( "SHOW TABLE STATUS WHERE Name = 'wp_free_library_item_versions'" === $sql ) return [ 'Name' => 'wp_free_library_item_versions', 'Engine' => 'InnoDB' ];
        if ( false !== strpos( $sql, "projection_state = 'promoted'" ) ) return null;
        if ( false !== strpos( $sql, 'free_library_lms_projection_revisions' ) ) {
            if ( ! $this->stage ) return null;
            if ( preg_match( '/WHERE id = (\d+)/', $sql, $match ) ) {
                return (int) ( $this->stage['id'] ?? 0 ) === (int) $match[1] ? $this->stage : null;
            }
            if ( preg_match( '/lms_course_id = (\d+) AND lms_revision_id = (\d+)/', $sql, $match ) ) {
                return (int) ( $this->stage['lms_course_id'] ?? 0 ) === (int) $match[1]
                    && (int) ( $this->stage['lms_revision_id'] ?? 0 ) === (int) $match[2]
                    ? $this->stage
                    : null;
            }
            return null;
        }
        if ( false !== strpos( $sql, 'free_library_items' ) && preg_match( '/WHERE id = (\d+)/', $sql, $match ) ) return $this->items[(int)$match[1]] ?? null;
        if ( false !== strpos( $sql, 'free_library_youtube_caption_sagas' ) && preg_match( "/lms_course_id = (\d+) AND lms_revision_id = (\d+) AND requirement_key = '([^']+)'/", $sql, $match ) ) {
            return $this->sagas[$match[1] . ':' . $match[2] . ':' . stripslashes($match[3])] ?? null;
        }
        if ( false !== strpos( $sql, 'free_library_youtube_caption_bindings' ) && preg_match( '/youtube_video_version_id = (\d+) AND subtitle_version_id = (\d+)/', $sql, $match ) ) {
            return $this->bindings[$match[1] . ':' . $match[2]] ?? null;
        }
        if ( false !== strpos( $sql, 'free_library_youtube_caption_bindings' ) && preg_match( '/WHERE id = (\d+)/', $sql, $match ) ) {
            foreach ( $this->bindings as $row ) if ( (int)$row['id'] === (int)$match[1] ) return $row;
        }
        return null;
    }
    public function get_col( $sql = '' ) {
        if ( ! $this->read_query( 'get_col', $sql ) ) return [];
        $fault = $this->get_col_fault;
        $this->get_col_fault = '';
        if ( 'throw' === $fault ) throw new RuntimeException( 'forced get_col exception' );
        if ( 'false' === $fault ) return false;
        if ( 'null' === $fault ) return null;
        if ( $this->next_get_col_result_enabled ) {
            $this->next_get_col_result_enabled = false;
            return $this->next_get_col_result;
        }
		if ( false !== strpos( $sql, 'free_library_items' ) && false !== strpos( $sql, 'WHERE id IN' ) && preg_match( '/id IN \(([^)]+)\)/', $sql, $match ) ) {
			$ids = array_map( 'intval', explode( ',', $match[1] ) );
			return array_values(
				array_filter(
					$ids,
					function ( $id ) use ( $sql ) {
						$records = str_contains( $sql, 'FOR UPDATE' ) ? $this->items : ( $this->snapshot_items ?? $this->items );
						return isset( $records[ $id ] );
					}
				)
			);
		}
        if ( false !== strpos($sql, 'free_library_authors') && false !== strpos($sql, 'WHERE id IN') && preg_match('/id IN \(([^)]+)\)/', $sql, $match) ) {
            $ids = array_map( 'intval', explode( ',', $match[1] ) );
            return array_values( array_intersect( $ids, array_map( 'intval', $this->author_ids ) ) );
        }
        if ( false !== strpos( $sql, 'free_library_terms' ) && false !== strpos( $sql, 'taxonomy' ) ) return array_values( $this->type_terms );

        return [];
    }
    public function get_results( $sql = '' ) {
        if ( ! $this->read_query( 'get_results', $sql ) ) return [];
		if ( false !== strpos( $sql, 'free_library_authors' ) && false !== strpos( $sql, 'free_library_item_author_relationships' ) && preg_match( '/r.item_id = (\d+)/', $sql, $match ) ) {
			if ( $this->projection_fault ) {
				$this->last_error = 'injected projection failure';
				return array(); }
			if ( $this->projection_override ) {
				return $this->projection_result;
			}
			$rows = array_values(
				array_filter(
					$this->author_relationships,
					function ( $row ) use ( $match ) {
						return (int) $row['item_id'] === (int) $match[1];
					}
				)
			);
			usort(
				$rows,
				function ( $a, $b ) {
					$order = (int) $a['sort_order'] <=> (int) $b['sort_order'];
					return 0 !== $order ? $order : ( (int) $a['id'] <=> (int) $b['id'] );
				}
			);
			return array_map(
				function ( $row ) {
					return (object) array(
						'name'         => $this->author_names[ $row['author_id'] ] ?? null,
						'display_name' => $row['display_name'],
					);
				},
				$rows
			);
		}
        if ( false !== strpos($sql, 'INNER JOIN wp_free_library_youtube_caption_sagas owner') && preg_match('/owner.lms_course_id = (\d+)/', $sql, $match) ) {
            $course_id=(int)$match[1];
            $rows=[];
            foreach($this->bindings as $binding) {
                if ('synced'!==($binding['sync_status']??'')||empty($binding['youtube_caption_id']))continue;
                $owned=false;
                foreach($this->sagas as $saga) {
                    if ((int)($saga['lms_course_id']??0)!==$course_id||'upsert'!==($saga['operation_type']??'upsert')||!in_array($saga['saga_status']??'', ['committed','finalized'], true))continue;
                    if ((int)($saga['youtube_video_version_id']??0)===(int)$binding['youtube_video_version_id']&&(int)($saga['subtitle_version_id']??0)===(int)$binding['subtitle_version_id']&&($saga['candidate_caption_id']??'')===($binding['youtube_caption_id']??'')){$owned=true;break;}
                }
                if(!$owned)continue;
                $video=$this->versions[(int)$binding['youtube_video_version_id']]??[];
                $subtitle=$this->versions[(int)$binding['subtitle_version_id']]??[];
                $rows[]=array_merge($binding,[
                    'youtube_video_id'=>$video['source_value']??'',
                    'subtitle_source_type'=>$subtitle['source_type']??'',
                    'subtitle_source_value'=>$subtitle['source_value']??'',
                    'timeline_group'=>$subtitle['timeline_group']??'original',
                    'language_code'=>$subtitle['language_code']??'und',
                ]);
            }
            usort($rows,function($a,$b){return(int)$a['id']<=>(int)$b['id'];});
            return$rows;
        }
        if ( false !== strpos($sql, 'FROM wp_free_library_youtube_caption_bindings b') && preg_match('/b.youtube_video_version_id = (\d+)/', $sql, $match) ) {
            $rows=[];
            foreach($this->bindings as $binding) {
                if ((int)($binding['youtube_video_version_id']??0)!==(int)$match[1] || 'synced'!==($binding['sync_status']??'') || empty($binding['youtube_caption_id'])) continue;
                $version=$this->versions[(int)$binding['subtitle_version_id']]??[];
                $rows[]=array_merge($binding,['timeline_group'=>$version['timeline_group']??'original','language_code'=>$version['language_code']??'und']);
            }
            usort($rows,function($a,$b){ return (int)$b['id'] <=> (int)$a['id']; });
            return $rows;
        }
        if ( false !== strpos($sql, 'free_library_youtube_caption_bindings') && preg_match_all('/youtube_video_version_id = (\d+) AND subtitle_version_id = (\d+)/', $sql, $pairs, PREG_SET_ORDER) ) {
            $rows=[];
            foreach($pairs as $pair) {
                $row=$this->bindings[(int)$pair[1].':'.(int)$pair[2]]??null;
                if (null!==$row) $rows[]=$row;
            }
            return$rows;
        }
        if ( false !== strpos($sql, 'free_library_youtube_caption_sagas') && preg_match('/requirement_key IN \(([^)]+)\)/', $sql, $key_match) && preg_match('/lms_course_id = (\d+) AND lms_revision_id = (\d+)/', $sql, $match) ) {
            preg_match_all("/'([^']+)'/", $key_match[1], $requested_keys);
            $rows=[];
            foreach($requested_keys[1] as $key) {
                foreach($this->sagas as $saga) {
                    if ((string)($saga['requirement_key']??'')===$key && (int)($saga['lms_course_id']??0)===(int)$match[1] && (int)($saga['lms_revision_id']??0)===(int)$match[2]) $rows[]=$saga;
                }
            }
            return$rows;
        }
        if ( false !== strpos($sql, 'free_library_youtube_caption_sagas') && preg_match('/lms_course_id = (\d+) AND lms_revision_id = (\d+)/', $sql, $match) ) {
            return array_values(array_filter($this->sagas,function($row)use($match){return(int)$row['lms_course_id']===(int)$match[1]&&(int)$row['lms_revision_id']===(int)$match[2];}));
        }
        if ( false !== strpos( $sql, 'free_library_item_versions' ) ) {
            if ( preg_match( '/ WHERE id IN \(([^)]+)\)/', $sql, $match ) ) {
                $ids = array_map( 'intval', explode( ',', $match[1] ) );
				return array_values(
					array_filter(
						str_contains( $sql, 'FOR UPDATE' ) ? $this->versions : ( $this->snapshot_versions ?? $this->versions ),
						function ( $row ) use ( $ids ) {
							return in_array( (int) ( $row['id'] ?? 0 ), $ids, true );
						}
					)
				);
            }
            if ( false !== strpos( $sql, 'source_metadata IS NOT NULL' ) ) {
                $item_ids = array();
                if ( preg_match( '/item_id IN \(([^)]+)\)/', $sql, $match ) ) $item_ids = array_map( 'intval', explode( ',', $match[1] ) );
                return array_values( array_filter( $this->versions, function( $row ) use ( $item_ids ) { return ! empty( $row['source_metadata'] ) && in_array( (int) ( $row['item_id'] ?? 0 ), $item_ids, true ); } ) );
            }
            return [];
        }
        if ( false !== strpos( $sql, 'free_library_items' ) && false !== strpos( $sql, 'lms_mode = 1' ) ) {
			return array_values(
				array_filter(
					array_map(
						function ( $row ) {
							return array(
								'id'         => $row['id'] ?? 0,
								'parent_id'  => $row['parent_id'] ?? 0,
								'lms_mode'   => $row['lms_mode'] ?? null,
								'extra_data' => $row['extra_data'] ?? null,
							);
						},
						$this->items
					),
					function ( $row ) {
						return ! empty( $row['lms_mode'] ) && null !== ( $row['extra_data'] ?? null );
					}
				)
			);
        }
        return [];
    }
	/**
	 * Route exact native current-row and transaction envelopes.
	 *
	 * @param string $sql Native SQL.
	 * @return mixed Native result.
	 */
	public function query( $sql ) {
		if ( str_starts_with( $sql, 'SHOW COLUMNS FROM' ) || preg_match( '/^SELECT id FROM `?wp_free_library_items`? WHERE id = /', $sql ) ) {
			if ( ! $this->read_query( 'query', $sql ) ) {
				return false;
			}
			$label = str_starts_with( $sql, 'SHOW COLUMNS FROM' ) ? 'column_schema' : 'column_absence_item';
			return $this->native_fault( $label, fn() => $this->alias_schema_read( $sql ) );
		}
		if ( str_starts_with( $sql, 'SELECT id, youtube_id' ) || str_contains( $sql, 'CAST(source_value AS BINARY)' ) ) {
			$label = str_contains( $sql, '__fl_legacy_valid' ) ? 'alias' : ( str_contains( $sql, 'CAST(source_value AS BINARY)' ) ? 'counterpart' : 'retired_readback' );
			return $this->native_fault( $label, fn() => $this->alias_read( $sql ) );
		}
		if ( str_starts_with( $sql, 'SELECT' ) ) {
			$label = str_contains( $sql, 'information_schema.TABLES' ) ? 'engine' : ( str_contains( $sql, 'projection_revisions' ) ? 'stage_read' : ( str_contains( $sql, 'item_versions' ) ? 'version_read' : ( str_contains( $sql, 'id IN' ) ? 'item_read' : 'root_read' ) ) );
			if ( ! $this->read_query( 'query', $sql ) ) {
				return false;
			}
			return $this->native_fault(
				$label,
				function () use ( $sql, $label ) {
					if ( 'engine' === $label && preg_match( "/CAST\\('([^']+)' AS BINARY\\)/", $sql, $match ) ) {
						$rows = array(
							array(
								'table_name' => $match[1],
								'engine'     => 'InnoDB',
							),
						);
					} else {
						$log = $this->query_log;
						if ( 'item_read' === $label ) {
							$ids  = $this->get_col( $sql );
							$rows = is_array( $ids ) ? array_map( fn( $id ) => array( 'id' => $id ), $ids ) : $ids;
						} elseif ( 'version_read' === $label ) {
							$rows = $this->get_results( str_replace( '`', '', $sql ) );
						} else {
							$row  = $this->get_row( str_replace( '`', '', $sql ), ARRAY_A );
							$rows = null === $row ? array() : array( $row );
						}
						$this->query_log = $log;
					}
					$this->last_result = is_array( $rows ) ? array_map( fn( $row ) => is_array( $row ) ? (object) $row : $row, $rows ) : $rows;
					return is_array( $rows ) ? count( $rows ) : false;
				}
			);
		}
		$label = str_starts_with( $sql, 'START' ) ? 'start' : ( str_starts_with( $sql, 'COMMIT' ) ? 'commit' : ( str_starts_with( $sql, 'ROLLBACK' ) ? 'rollback' : 'probe' ) );
		return $this->native_fault( $label, fn() => $this->query_normal( $sql ) );
	}

	/**
	 * Supply the helper's exact native current-row envelope.
	 *
	 * @param string $sql Fixed SQL.
	 * @return int Native row count.
	 * @throws RuntimeException When SQL is outside the exact fixture route.
	 */
	private function alias_read( $sql ) {
		if ( str_starts_with( $sql, 'SELECT id, youtube_id' ) ) {
			$this->last_error  = '';
			$this->query_log[] = array(
				'op'  => 'read',
				'sql' => $sql,
			);
			preg_match( '/WHERE id = (\d+)/', $sql, $match );
			$row               = $this->items[ (int) $match[1] ] ?? null;
			$this->last_result = array();
			if ( $row ) {
				$alias  = $row['youtube_id'] ?? null;
				$fields = array(
					'id'         => $row['id'],
					'youtube_id' => $alias,
				);
				if ( str_contains( $sql, '__fl_legacy_valid' ) ) {
					$fields['__fl_legacy_valid'] = null === $alias ? null : (int) ! in_array( strtolower( trim( $alias ) ), array( '', '0', 'null', 'undefined' ), true );
				}
				$this->last_result[] = (object) $fields;
			}
			return count( $this->last_result );
		}
		if ( str_contains( $sql, 'CAST(source_value AS BINARY)' ) ) {
			$this->last_error = '';
			preg_match( '/item_id = (\d+)/', $sql, $item );
			preg_match( "/CAST\('([^']*)' AS BINARY\)/", $sql, $value );
			$this->last_result = array();
			foreach ( $this->versions as $row ) {
				if ( (int) $row['item_id'] === (int) $item[1] && 'youtube' === $row['source_type'] && 'ready' === $row['readiness_status'] && in_array( $row['version_role'], array( 'main', 'dub' ), true ) && $row['source_value'] === $value[1] ) {
					$this->last_result[] = (object) $row;
					break;
				}
			}
			return count( $this->last_result );
		}
		throw new RuntimeException( 'Unknown alias SQL' );
	}

	/**
	 * Supply the helper's bounded physical-column and absent-column row probes.
	 *
	 * @param string $sql Fixed SQL.
	 * @return int Native row count.
	 */
	private function alias_schema_read( $sql ) {
		$this->last_error  = '';
		$this->last_result = array();
		if ( str_starts_with( $sql, 'SHOW COLUMNS FROM' ) ) {
			if ( $this->items_youtube_column_exists ) {
				$field               = 'wrong_field' === $this->items_youtube_column_schema_mode ? 'Youtube_ID' : 'youtube_id';
				$row                 = (object) array(
					'Field' => $field,
					'Type'  => 'varchar(64)',
				);
				$this->last_result[] = $row;
				if ( 'duplicate' === $this->items_youtube_column_schema_mode ) {
					$this->last_result[] = clone $row;
				} elseif ( 'malformed' === $this->items_youtube_column_schema_mode ) {
					$this->last_result[0] = array( 'Field' => 'youtube_id' );
				}
			}
			return count( $this->last_result );
		}
		if ( ! preg_match( '/WHERE id = (\d+)/', $sql, $match ) ) {
			$this->last_error = 'unexpected absence item query';
			return false;
		}
		$item_id = (int) $match[1];
		if ( 'missing' === $this->column_absence_item_id_mode ) {
			return 0;
		}
		if ( 'duplicate' === $this->column_absence_item_id_mode && isset( $this->items[ $item_id ] ) ) {
			$this->last_result[] = (object) array( 'id' => $item_id );
			$this->last_result[] = (object) array( 'id' => $item_id );
			return 2;
		}
		if ( isset( $this->items[ $item_id ] ) ) {
			$id = $item_id;
			if ( 'wrong' === $this->column_absence_item_id_mode ) {
				++$id;
			} elseif ( 'malformed' === $this->column_absence_item_id_mode ) {
				$id = '77junk';
			}
			$fields = array( 'id' => $id );
			if ( 'extra_field' === $this->column_absence_item_id_mode ) {
				$fields['youtube_id'] = null;
			}
			$this->last_result[] = (object) $fields;
		}
		return count( $this->last_result );
	}

	/**
	 * Execute the finite portable probe and owned controls.
	 *
	 * @param string $sql Native SQL.
	 * @return mixed Native result.
	 * @throws RuntimeException Deliberate portable probe fault.
	 */
	private function query_normal( $sql ) {
		$this->last_query_error_code = null;
		if ( ! $this->write_query( 'query', $sql ) ) {
			return false;
		}
		if ( preg_match( '/^SAVEPOINT free_library_command_guard_[a-f0-9]{32}$/D', $sql ) ) {
			$fault                         = $this->transaction_probe_fault;
			$this->transaction_probe_fault = '';
			if ( 'throw' === $fault ) {
				throw new RuntimeException( 'forced transaction probe exception' );
			}
			if ( 'false' === $fault ) {
				$this->last_error = 'forced transaction probe failure';
				return false;
			}
			return 0;
		}
		if ( preg_match( '/^RELEASE SAVEPOINT free_library_command_guard_[a-f0-9]{32}$/D', $sql ) ) {
			if ( 1 !== (int) $this->in_transaction ) {
				$this->last_query_error_code = 1305;
				$this->last_error            = 'SAVEPOINT does not exist';
				return false;
			}
			return 0;
		}
		if ( preg_match( '/^START TRANSACTION\b/i', $sql ) ) {
			$this->transaction_snapshot = array( $this->stage, $this->items, $this->versions );
			$this->in_transaction       = 1;
			return 0;
		}
		if ( preg_match( '/^COMMIT\b/i', $sql ) || preg_match( '/^ROLLBACK(?:\s+(?:WORK\b|AND\b)|$)/i', $sql ) ) {
			if ( str_starts_with( $sql, 'ROLLBACK' ) ) {
				[ $this->stage, $this->items, $this->versions ] = $this->transaction_snapshot;
			}
			$this->in_transaction = 0;
			return 0;
		}
		return 0;
	}
	/**
	 * Apply one finite immutable-stage write fault.
	 *
	 * @param string $table Canonical table.
	 * @param array  $data Insert fields.
	 * @return mixed Native result.
	 */
	public function insert( $table, $data ) {
		if ( str_contains( $table, 'lms_projection_revisions' ) ) {
			return $this->native_fault( 'insert', fn() => $this->insert_normal( $table, $data ) );
		}
		return $this->insert_normal( $table, $data );
	}

	/**
	 * Persist the existing fake insert behavior.
	 *
	 * @param string $table Canonical table.
	 * @param array  $data Insert fields.
	 * @return mixed Native result.
	 */
	private function insert_normal( $table, $data ) {
		if ( ! $this->write_query( 'insert', $table ) ) {
			return false;
		}
		if ( false !== strpos( $table, 'lms_projection_revisions' ) ) {
			$this->insert_id = max( 1, $this->insert_id + 1 );
			$this->stage     = $data + array(
				'id'            => $this->insert_id,
				'root_item_id'  => 0,
				'date_promoted' => null,
			);
			return 1;
		}
		if ( false !== strpos( $table, 'youtube_caption_sagas' ) ) {
			$key = (int) $data['lms_course_id'] . ':' . (int) $data['lms_revision_id'] . ':' . $data['requirement_key'];
			if ( isset( $this->sagas[ $key ] ) ) {
				return false;
			}
			$this->insert_id     = 100 + count( $this->sagas ) + 1;
			$this->sagas[ $key ] = $data + array( 'id' => $this->insert_id );
			return 1;
		}
		if ( false !== strpos( $table, 'youtube_caption_bindings' ) ) {
			$key = (int) $data['youtube_video_version_id'] . ':' . (int) $data['subtitle_version_id'];
			if ( isset( $this->bindings[ $key ] ) ) {
				return false;
			}
			$this->insert_id        = count( $this->bindings ) + 1;
			$this->bindings[ $key ] = $data + array(
				'id'                 => $this->insert_id,
				'youtube_caption_id' => null,
			);
			return 1;
		}
		if ( false !== strpos( $table, 'item_author_relationships' ) ) {
			$this->insert_id              = count( $this->author_relationships ) + 1;
			$this->author_relationships[] = $data + array( 'id' => $this->insert_id );
			return 1;
		}
		if ( str_contains( $table, 'free_library_item_relations' ) ) {
			$this->item_relations[] = $data;
			return 1;
		}
		$this->insert_id = max( 1, $this->insert_id + 1 );
		if ( str_contains( $table, 'free_library_item_versions' ) ) {
			$this->version_inserts[] = $data;
		}
		if ( str_contains( $table, 'free_library_items' ) ) {
			$this->item_inserts[]            = $data;
			$this->items[ $this->insert_id ] = $data + array( 'id' => $this->insert_id );
			if ( $this->items_youtube_column_exists && ! array_key_exists( 'youtube_id', $this->items[ $this->insert_id ] ) ) {
				$this->items[ $this->insert_id ]['youtube_id'] = null;
			}
		}
		return 1;
	}
    public function update( $table, $data, $where ) {
        if ( ! $this->write_query( 'update', $table ) ) return false;
		if ( false !== strpos( $table, 'free_library_items' ) ) {
			$item_id = (int) $where['id'];
			$this->item_updates[] = array(
				'item_id' => $item_id,
				'data'    => $data,
			);
			if ( isset( $this->items[ $item_id ] ) ) {
				$this->items[ $item_id ] = array_merge( $this->items[ $item_id ], $data );
			}
			return 1;
		}
        if ( false !== strpos( $table, 'youtube_caption_sagas' ) ) {
            foreach($this->sagas as $key=>$row){if((int)$row['id']!==(int)($where['id']??0))continue;$this->sagas[$key]=array_merge($row,$data);return 1;}
            return false;
        }
        if ( false !== strpos( $table, 'free_library_item_versions' ) ) {
            $this->version_updates[] = array( 'data' => $data, 'where' => $where );
            return 1;
        }
        if ( false === strpos( $table, 'youtube_caption_bindings' ) ) return 1;
        foreach ( $this->bindings as $key=>$binding ) {
            if ( (int)$binding['id'] !== (int)($where['id'] ?? 0) ) continue;
            $this->bindings[$key] = array_merge($binding, $data);
            return 1;
        }
        return false;
    }
    public function delete( $table, $where ) {
        if ( ! $this->write_query( 'delete', $table ) ) return false;
        if ( false === strpos($table, 'item_author_relationships') ) return 1;
        $this->author_relationships = array_values(array_filter($this->author_relationships, function($row) use ($where) { return (int)$row['item_id'] !== (int)$where['item_id']; }));
        return 1;
    }
}

class FL_Projection_Test_YouTube {
    public $calls=[];
    public $tracks=[];
    public $next_status='serving';
    public $next_failure_reason='';
    public function is_authorized() { return true; }
    public function list_caption_tracks($video) { $this->calls[]=['op'=>'list','video'=>$video]; return array_values($this->tracks[$video]??[]); }
    public function upload_subtitle_track($video,$path,$language,$name,$is_draft=true) {
        $this->calls[] = compact('video','path','language','name','is_draft') + ['op'=>'upload'];
        $id='caption-'.$video.'-'.(count($this->tracks[$video]??[])+1);
        $this->tracks[$video][$id]=['id'=>$id,'video_id'=>$video,'language'=>$language,'name'=>$name,'is_draft'=>$is_draft,'status'=>$this->next_status,'failure_reason'=>$this->next_failure_reason];
        return $id;
    }
    public function set_subtitle_track_draft($id,$is_draft){$this->calls[]=['op'=>'activate','id'=>$id,'is_draft'=>$is_draft];foreach($this->tracks as &$tracks)if(isset($tracks[$id]))$tracks[$id]['is_draft']=$is_draft;return$id;}
    public function delete_subtitle_track_by_id($id){$this->calls[]=['op'=>'delete','id'=>$id];foreach($this->tracks as &$tracks)unset($tracks[$id]);return true;}
}
$GLOBALS['wpdb'] = new FL_Projection_Test_DB();

class Free_Library_Database {
    private static $instance;
    public static function instance() { return self::$instance ?: ( self::$instance = new self() ); }
    public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}

function projection_assert( $condition, $message ) {
    if ( ! $condition ) { fwrite( STDERR, "FAIL: {$message}\n" ); exit( 1 ); }
}

function projection_assert_existing_ids_failure( $existing_ids, $service, $db, $table, $ids, $fault, $override_enabled, $override_result, $label ) {
    $db->in_transaction = 1;
    $db->errors_suppressed = true;
    $db->get_col_fault = $fault;
    $db->next_get_col_result_enabled = $override_enabled;
    $db->next_get_col_result = $override_result;
    $db->query_log = [];
    $result = $existing_ids->invoke( $service, $table, $ids, false );

    projection_assert( is_wp_error( $result ), $label . ' must fail closed with WP_Error.' );
    projection_assert( 'library_projection_item_read_failed' === $result->get_error_code(), $label . ' must preserve the generic identity-read code.' );
    projection_assert( 'Could not read referenced Library items.' === $result->get_error_message(), $label . ' must not expose database or malformed-row details.' );
    projection_assert( [ 'status' => 500 ] === $result->get_error_data(), $label . ' must expose only the established generic status.' );
    projection_assert( 1 === $db->in_transaction && true === $db->errors_suppressed, $label . ' must preserve caller transaction and error-suppression state.' );
    projection_assert( 0 === projection_persistent_write_count( $db->query_log ), $label . ' must not write persistent data.' );
    projection_assert( 1 === count( $db->query_log ) && 'get_col' === ( $db->query_log[0]['operation'] ?? '' ) && false !== strpos( $db->query_log[0]['sql'] ?? '', 'SELECT id FROM `' . $table . '`' ), $label . ' must log only the attempted identity read, without transaction controls or advisories.' );
}

function projection_guard_log_is_probe_only( $query_log, $expected_query_count, $expected_error_reads ) {
    $savepoints = [];
    $releases = [];
    $query_count = 0;
    $error_read_count = 0;
    foreach ( $query_log as $entry ) {
        $operation = $entry['operation'] ?? '';
        $sql = $entry['sql'] ?? '';
        if ( 'query' === $operation ) {
            $query_count++;
            if ( preg_match( '/^SAVEPOINT (free_library_command_guard_[a-f0-9]{32})$/D', $sql, $match ) ) {
                $savepoints[] = $match[1];
                continue;
            }
            if ( preg_match( '/^RELEASE SAVEPOINT (free_library_command_guard_[a-f0-9]{32})$/D', $sql, $match ) ) {
                $releases[] = $match[1];
                continue;
            }
            return false;
        }
        if ( 'get_row' === $operation && 'SHOW ERRORS LIMIT 1' === $sql ) {
            $error_read_count++;
            continue;
        }
        return false;
    }
    return $expected_query_count === $query_count
        && $expected_error_reads === $error_read_count
        && 1 === count( $savepoints )
        && ( 1 === count( $releases ) ? $savepoints === $releases : 0 === count( $releases ) );
}

function projection_persistent_write_count( $query_log ) {
	$savepoints = array();
	$releases   = array();
	foreach ( $query_log as $index => $entry ) {
		if ( 'query' !== ( $entry['operation'] ?? '' ) ) {
			continue;
		}
		$sql = $entry['sql'] ?? '';
		if ( preg_match( '/^SAVEPOINT (free_library_command_guard_[a-f0-9]{32})$/D', $sql, $match ) ) {
			$savepoints[ $match[1] ][] = $index;
		}
		if ( preg_match( '/^RELEASE SAVEPOINT (free_library_command_guard_[a-f0-9]{32})$/D', $sql, $match ) ) {
			$releases[ $match[1] ][] = $index;
		}
	}
	$transient_pair_indices = array();
	foreach ( $savepoints as $name => $indices ) {
		$release_indices = $releases[ $name ] ?? array();
		if ( 1 !== count( $indices ) || 1 !== count( $release_indices ) || $indices[0] >= $release_indices[0] ) {
			continue;
		}
		$transient_pair_indices[ $indices[0] ]         = true;
		$transient_pair_indices[ $release_indices[0] ] = true;
	}
	return count(
		array_filter(
			$query_log,
			function ( $entry, $index ) use ( $transient_pair_indices ) {
				$operation = $entry['operation'] ?? '';
				if ( ! in_array( $operation, array( 'insert', 'update', 'delete', 'query' ), true ) ) {
					return false;
				}
				if ( 'query' !== $operation ) {
					return true;
				}
				if ( preg_match( '/^(?:SELECT|SHOW COLUMNS|START TRANSACTION|COMMIT|ROLLBACK)\b/i', $entry['sql'] ?? '' ) ) {
					return false;
				}
				// Only a matched same-name core SAVEPOINT/RELEASE pair is transient and never changes caller work.
				return ! isset( $transient_pair_indices[ $index ] );
			},
			ARRAY_FILTER_USE_BOTH
		)
	);
}

function projection_log_has_no_transaction_or_advisory_commands( $query_log ) {
    foreach ( $query_log as $entry ) {
        if ( preg_match( '/^(?:START\s+TRANSACTION|COMMIT|ROLLBACK|GET_LOCK|RELEASE_LOCK)\b/i', trim( $entry['sql'] ?? '' ) ) ) return false;
    }
    return true;
}

function projection_assert_guard_outcome( $guard, $service, $db, $initial_transaction, $initial_suppression, $probe_fault, $expected, $expected_query_count, $expected_error_reads, $label ) {
    $db->in_transaction = $initial_transaction;
    $db->errors_suppressed = $initial_suppression;
    $db->transaction_probe_fault = $probe_fault;
    $db->query_log = [];
    $result = $guard->invoke( $service );

    if ( true === $expected ) {
        projection_assert( true === $result, $label . ' must return strict true.' );
    } else {
        projection_assert( is_wp_error( $result ), $label . ' must return WP_Error.' );
        projection_assert( $expected['code'] === $result->get_error_code(), $label . ' must preserve the exact public error code.' );
        projection_assert( $expected['message'] === $result->get_error_message(), $label . ' must preserve the exact public error message without database diagnostics.' );
        projection_assert( [ 'status' => 500 ] === $result->get_error_data(), $label . ' must expose only the established status.' );
    }
    projection_assert( $initial_transaction === $db->in_transaction, $label . ' must leave caller transaction state unchanged.' );
    projection_assert( $initial_suppression === $db->errors_suppressed, $label . ' must restore the prior database error-suppression state.' );
    projection_assert( projection_guard_log_is_probe_only( $db->query_log, $expected_query_count, $expected_error_reads ), $label . ' must issue only the transient transaction probe and its native idle diagnostic read.' );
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

require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-transaction-state.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-projection-classifier.php';
require_once dirname(__DIR__) . '/free-library/includes/services/class-free-library-localization-service.php';
require_once dirname(__DIR__) . '/free-library/includes/services/class-free-library-lms-projection-service.php';

$service = new Free_Library_LMS_Projection_Service();
$identifier_prepared = $GLOBALS['wpdb']->prepare( 'SELECT * FROM %i WHERE id = %d AND label = %s', 'wp`items', 7, 'sample' );
$identifier_prepared_array = $GLOBALS['wpdb']->prepare( 'SELECT * FROM %i WHERE id = %d AND label = %s', [ 'wp`items', 7, 'sample' ] );
projection_assert( "SELECT * FROM `wp``items` WHERE id = 7 AND label = 'sample'" === $identifier_prepared && $identifier_prepared === $identifier_prepared_array, 'The fixture must quote and escape %i identifiers and preserve typed-placeholder equivalence across variadic and array prepare signatures.' );
$source_hash = str_repeat( 'a', 64 );
$valid = [
    'schema' => 1,
    'course' => [ 'id'=>9, 'title'=>'Course', 'source_language'=>'en', 'status'=>'published', 'library_sync_mode'=>'owned', 'show_in_library'=>1 ],
    'syllabus' => [
        [ 'id'=>20, 'parent_id'=>0, 'sort_order'=>0, 'title'=>'First', 'library_sync_mode'=>'owned' ],
        [ 'id'=>21, 'parent_id'=>20, 'sort_order'=>0, 'title'=>'Occurrence', 'library_sync_mode'=>'owned' ],
    ],
    'attachments' => [ [ 'id'=>30, 'syllabus_id'=>20, 'sort_order'=>0, 'custom_title'=>'Reader', 'library_sync_mode'=>'owned' ] ],
    'languages' => [
        [ 'language'=>'en', 'status'=>'published', 'source'=>true ],
        [ 'language'=>'pl', 'status'=>'published', 'source'=>false ],
    ],
    'localizations' => [
        [ 'entity_type'=>'course', 'entity_id'=>9, 'language_code'=>'pl', 'title'=>'Kurs', 'description'=>'', 'workflow_status'=>'published', 'source_hash'=>$source_hash, 'is_stale'=>0 ],
    ],
    'media_tracks' => [],
];
projection_assert( true === $service->validate_projection( 9, $valid ), 'A complete immutable projection should validate.' );

$stage_insert_count = count( array_filter( $GLOBALS['wpdb']->query_log, function( $entry ) {
    return 'insert' === ( $entry['operation'] ?? '' ) && false !== strpos( $entry['sql'] ?? '', 'lms_projection_revisions' );
} ) );
$staged = $service->stage_projection( 9, 99, $valid );
projection_assert( ! is_wp_error( $staged ) && 99 === (int) $staged['lms_revision_id'] && (int) $staged['id'] === (int) $GLOBALS['wpdb']->stage['id'], 'A successful projection insert must be read back by its persisted stage ID.' );
$retried = $service->stage_projection( 9, 99, $valid );
$stage_retry_insert_count = count( array_filter( $GLOBALS['wpdb']->query_log, function( $entry ) {
    return 'insert' === ( $entry['operation'] ?? '' ) && false !== strpos( $entry['sql'] ?? '', 'lms_projection_revisions' );
} ) );
projection_assert( ! is_wp_error( $retried ) && (int) $staged['id'] === (int) $retried['id'] && $stage_insert_count + 1 === $stage_retry_insert_count, 'An identical stage retry must return the existing immutable row without a second insert.' );
$GLOBALS['wpdb']->stage = null;

$draft = $valid;
$draft['localizations'][0]['workflow_status'] = 'in_review';
$error = $service->validate_projection( 9, $draft );
projection_assert( is_wp_error($error) && 'library_projection_localization_not_published' === $error->get_error_code(), 'Working translations must be rejected from a public projection.' );

$bad_parent = $valid;
$bad_parent['syllabus'][1]['parent_id'] = 999;
$error = $service->validate_projection( 9, $bad_parent );
projection_assert( is_wp_error($error) && 'library_projection_parent_invalid' === $error->get_error_code(), 'Foreign syllabus parents must be rejected.' );

$linked = $valid;
$linked['attachments'][0]['library_sync_mode'] = 'linked';
$error = $service->validate_projection( 9, $linked );
projection_assert( is_wp_error($error) && 'library_projection_link_required' === $error->get_error_code(), 'Linked resources must carry a stable Library ID.' );

$GLOBALS['wpdb']->items[77] = [ 'id'=>77, 'lms_mode'=>0, 'extra_data'=>json_encode([ 'lms_course_id'=>9, 'lms_sync_mode'=>'linked' ]) ];
$linked_root = $valid;
$linked_root['course']['library_sync_mode'] = 'linked';
$linked_root['course']['library_item_id'] = 77;
projection_assert( true === $service->validate_projection( 9, $linked_root ), 'A standalone canonical Library item should remain a valid linked course root.' );
$GLOBALS['wpdb']->items[77] = [ 'id'=>77, 'lms_mode'=>1, 'extra_data'=>json_encode([ 'lms_course_id'=>9, 'lms_sync_mode'=>'owned' ]) ];
$error = $service->validate_projection( 9, $linked_root );
projection_assert( is_wp_error($error) && 'library_projection_root_mode_transition' === $error->get_error_code(), 'An LMS-owned root must not silently transition to linked mode and leave its projected graph behind.' );
$GLOBALS['wpdb']->items = [];

$direct_provider = $valid;
$direct_provider['media_tracks'][] = [
    'id'=>40, 'entity_type'=>'course', 'entity_id'=>9, 'role'=>'main',
    'language_code'=>'en', 'timeline_group'=>'original', 'readiness_status'=>'ready',
    'sources'=>[ [ 'provider'=>'youtube', 'provider_ref'=>'abc123', 'readiness_status'=>'ready' ] ],
];
$error = $service->validate_projection( 9, $direct_provider );
projection_assert( is_wp_error($error) && 'library_projection_version_required' === $error->get_error_code(), 'Publishing must reference Library-owned provider versions instead of accepting direct provider mutation input.' );

// Source-language handouts deliberately use the canonical `main` role in the
// shared LMS/Library contract. Unlike a course or syllabus `main` track, a
// handout is a downloadable document and must not be forced through the video
// playback-compatibility gate.
$GLOBALS['wpdb']->versions = [
    301 => [
        'id'=>301, 'item_id'=>80, 'file_type'=>'application/pdf',
        'source_type'=>'google_drive', 'source_value'=>'document-provider-id',
        'version_role'=>'main', 'readiness_status'=>'ready',
        'playback_compatible'=>0,
    ],
];
$document_source = $valid;
$document_source['media_tracks'][] = [
    'id'=>41, 'entity_type'=>'attachment', 'entity_id'=>30, 'role'=>'main',
    'language_code'=>'en', 'timeline_group'=>'course-9-attachment-30', 'readiness_status'=>'ready',
    'sources'=>[ [ 'library_version_id'=>301, 'provider'=>'library', 'readiness_status'=>'ready' ] ],
];
projection_assert( true === $service->validate_projection( 9, $document_source ), 'A canonical source handout must not be rejected as non-playable video.' );
$nonplayable_video = $document_source;
$nonplayable_video['media_tracks'][0]['entity_type'] = 'syllabus';
$nonplayable_video['media_tracks'][0]['entity_id'] = 20;
$error = $service->validate_projection( 9, $nonplayable_video );
projection_assert( is_wp_error($error) && 'library_projection_source_not_playable' === $error->get_error_code(), 'Non-attachment main tracks must still require browser-playable media.' );
$GLOBALS['wpdb']->versions = [];

$identity_collision = $valid;
$identity_collision['course']['library_item_id'] = 77;
$identity_collision['syllabus'][0]['library_item_id'] = 77;
$error = $service->validate_projection( 9, $identity_collision );
projection_assert( is_wp_error($error) && 'library_projection_item_identity_collision' === $error->get_error_code(), 'Two LMS-owned graph identities must never take over the same stable Library item.' );

$GLOBALS['wpdb']->author_ids = [301,302];
$GLOBALS['wpdb']->author_names = [301=>'Teacher',302=>'Organiser'];
$relationship_projection = $valid;
$relationship_projection['course_relationships'] = [
    'organisers'=>[ [ 'library_author_id'=>302, 'role'=>'organiser', 'display_name'=>'Host', 'sort_order'=>0 ] ],
    'contributors'=>[ [ 'library_author_id'=>301, 'role'=>'instructor', 'display_name'=>'', 'sort_order'=>1 ] ],
];
$relationship_projection['syllabus_relationships'] = [
    '20'=>[ [ 'library_author_id'=>301, 'role'=>'speaker', 'display_name'=>'Teacher', 'sort_order'=>5 ] ],
    '21'=>[ [ 'library_author_id'=>302, 'role'=>'host', 'display_name'=>'', 'sort_order'=>0 ] ],
];
projection_assert( true === $service->validate_projection(9, $relationship_projection), 'Immutable course and syllabus relationship maps with canonical Library authors should validate.' );
$apply_relationships = (new ReflectionClass('Free_Library_LMS_Projection_Service'))->getMethod('apply_author_relationships');
$entities = [ 'course'=>['9'=>100], 'syllabus'=>['20'=>200,'21'=>900], 'attachment'=>[] ];
$owned = [100=>true,200=>true];
projection_assert( true === $apply_relationships->invoke($service, $relationship_projection, $entities, $owned), 'Promotion must apply contributor relationships inside its local transaction.' );
projection_assert( 3 === count($GLOBALS['wpdb']->author_relationships), 'Owned course/session relationships should be replaced while a linked syllabus item remains untouched.' );
projection_assert( [] === array_values(array_filter($GLOBALS['wpdb']->author_relationships, function($row) { return 900 === (int)$row['item_id']; })), 'Contributor projection must never mutate a linked Library item.' );
$course_roles = array_values(array_map(function($row) { return $row['author_role']; }, array_filter($GLOBALS['wpdb']->author_relationships, function($row) { return 100 === (int)$row['item_id']; })));
projection_assert( ['organiser','instructor'] === $course_roles, 'Course contributor group order and roles must survive projection.' );


$credit_previous_db      = $GLOBALS['wpdb'];
$credit_db               = new FL_Projection_Test_DB();
$GLOBALS['wpdb']         = $credit_db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate the real projection helper's database dependency for this finite fixture.
$credit_db->author_names = array(
	1 => 'Canonical',
	2 => 'Old Two',
	3 => 'Canonical',
	4 => '<b></b>',
);
$credit_db->items[501]   = array(
	'id'          => 501,
	'item_author' => 'Before',
);
$credits                 = array(
	array(
		'author_id'    => 1,
		'role'         => 'author',
		'display_name' => 'Printed',
		'sort_order'   => 0,
	),
	array(
		'author_id'    => 2,
		'role'         => 'editor',
		'display_name' => null,
		'sort_order'   => 1,
	),
	array(
		'author_id'    => 3,
		'role'         => 'author',
		'display_name' => '0',
		'sort_order'   => 1,
	),
	array(
		'author_id'    => 4,
		'role'         => 'author',
		'display_name' => null,
		'sort_order'   => 2,
	),
	array(
		'author_id'    => 1,
		'role'         => 'editor',
		'display_name' => 'Printed',
		'sort_order'   => 3,
	),
	array(
		'author_id'    => 2,
		'role'         => 'translator',
		'display_name' => '   ',
		'sort_order'   => 4,
	),
	array(
		'author_id'    => 3,
		'role'         => 'translator',
		'display_name' => 'A\\B',
		'sort_order'   => 5,
	),
);
// Reverse insertion order to distinguish persisted sort order from relation IDs.
$credit_payload = array( 'course_relationships' => array( 'contributors' => array_reverse( $credits ) ) );
$credit_names   = $credit_db->author_names;
projection_assert( true === $apply_relationships->invoke( $service, $credit_payload, array( 'course' => array( 501 ) ), array( 501 => true ) ), 'Canonical author projection must apply through the actual LMS relationship method.' );
projection_assert( 'Printed, 0, Old Two, Printed, Old Two, A\\B' === $credit_db->items[501]['item_author'], 'LMS projection must preserve printed, fallback, zero, repeated-role and backslash credits in sort order with ID ties.' );
projection_assert( $credit_names === $credit_db->author_names && count( $credits ) === count( $credit_db->author_relationships ), 'LMS credit projection preserves canonical names and every distinct role relation.' );
foreach ( array(
	null,
	false,
	(object) array(),
	array( array() ),
	array(
		1 => (object) array(
			'name'         => 'Name',
			'display_name' => null,
		),
	),
	array( (object) array() ),
	array(
		(object) array(
			'name'         => 1,
			'display_name' => null,
		),
	),
	array(
		(object) array(
			'name'         => 'Name',
			'display_name' => false,
		),
	),
) as $shape ) {
	$credit_db->projection_override       = true;
	$credit_db->projection_result         = $shape;
	$credit_db->items[501]['item_author'] = 'Before';
	$credit_db->in_transaction            = 1;
	$credit_db->query_log                 = array();
	$result                               = $apply_relationships->invoke( $service, $credit_payload, array( 'course' => array( 501 ) ), array( 501 => true ) );
	projection_assert( is_wp_error( $result ) && 'library_projection_author_read_failed' === $result->get_error_code() && 'Before' === $credit_db->items[501]['item_author'], 'Malformed joined LMS author reads must fail without refreshing the projection.' );
	projection_assert(
		1 === $credit_db->in_transaction && array() === array_values(
			array_filter(
				$credit_db->query_log,
				static function ( $entry ) {
					return 'query' === $entry['operation'];
				}
			)
		),
		'LMS author projection failure must leave transaction control to its caller.'
	);
}
$credit_db->projection_fault = true;
$result                      = $apply_relationships->invoke( $service, $credit_payload, array( 'course' => array( 501 ) ), array( 501 => true ) );
projection_assert( is_wp_error( $result ) && 'library_projection_author_read_failed' === $result->get_error_code() && 'Before' === $credit_db->items[501]['item_author'] && 1 === $credit_db->in_transaction, 'Failed LMS joined reads must retain the caller-owned transaction and previous projection.' );
$GLOBALS['wpdb'] = $credit_previous_db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the preceding fixture's database dependency after the isolated credit cases.

$caption_bytes     = "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nTest\n";
$caption_old_bytes = "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nOld test\n";
$source_hash       = hash( 'sha256', $caption_bytes );
$caption_payload   = $valid;

$caption_payload['media_tracks'] = [
    [ 'id'=>41, 'entity_type'=>'course', 'entity_id'=>9, 'role'=>'main', 'language_code'=>'en', 'timeline_group'=>'original', 'readiness_status'=>'ready', 'sources'=>[
        [ 'library_version_id'=>101, 'provider'=>'library', 'readiness_status'=>'ready' ],
    ] ],
    [ 'id'=>42, 'entity_type'=>'course', 'entity_id'=>9, 'role'=>'dub', 'language_code'=>'pl', 'timeline_group'=>'original', 'readiness_status'=>'ready', 'sources'=>[
        [ 'library_version_id'=>102, 'provider'=>'library', 'readiness_status'=>'ready' ],
    ] ],
    [ 'id'=>43, 'entity_type'=>'course', 'entity_id'=>9, 'role'=>'subtitle', 'language_code'=>'pl', 'timeline_group'=>'original', 'readiness_status'=>'ready', 'source_hash'=>$source_hash, 'sources'=>[
        [ 'library_version_id'=>202, 'provider'=>'library', 'readiness_status'=>'ready', 'source_hash'=>$source_hash, 'is_default'=>1, 'sort_order'=>0 ],
        [ 'library_version_id'=>201, 'provider'=>'library', 'readiness_status'=>'ready', 'sort_order'=>1 ],
    ] ],
];
$caption_json = json_encode( $caption_payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
$GLOBALS['wpdb']->stage = [
    'lms_course_id'=>9, 'lms_revision_id'=>5, 'projection_state'=>'staged',
    'payload'=>$caption_json, 'checksum'=>hash('sha256', $caption_json),
];
$GLOBALS['wpdb']->versions = [
    101=>[ 'id'=>101, 'item_id'=>70, 'source_type'=>'youtube', 'source_value'=>'video-main', 'version_role'=>'main', 'timeline_group'=>'original', 'readiness_status'=>'ready' ],
    102=>[ 'id'=>102, 'item_id'=>70, 'source_type'=>'youtube', 'source_value'=>'video-dub', 'version_role'=>'dub', 'timeline_group'=>'original', 'readiness_status'=>'ready' ],
	201 => array(
		'id'               => 201,
		'item_id'          => 70,
		'source_type'      => 'local_file',
		'source_value'     => 'captions-pl.vtt',
		'source_hash'      => hash( 'sha256', $caption_old_bytes ),
		'version_role'     => 'subtitle',
		'language_code'    => 'pl',
		'timeline_group'   => 'original',
		'readiness_status' => 'ready',
	),
	202 => array(
		'id'               => 202,
		'item_id'          => 70,
		'source_type'      => 'local_file',
		'source_value'     => 'captions-pl-copy.vtt',
		'source_hash'      => $source_hash,
		'version_role'     => 'subtitle',
		'language_code'    => 'pl',
		'timeline_group'   => 'original',
		'readiness_status' => 'ready',
	),
];
$requirements = $service->get_staged_caption_requirements( 9, 5 );
projection_assert( !is_wp_error($requirements) && 2 === count($requirements['requirements']), 'One canonical subtitle source must fan out to both same-timeline YouTube videos.' );
projection_assert( [202] === array_values(array_unique(array_column($requirements['requirements'], 'subtitle_version_id'))), 'The explicit default VTT must be the canonical caption source.' );
projection_assert( ['pl'] === array_values(array_unique(array_column($requirements['requirements'], 'youtube_code'))), 'Caption jobs must use the registry YouTube language code.' );
projection_assert( false === $requirements['complete'] && false === $requirements['activated'], 'A staged revision must not borrow completeness from an unrelated active binding.' );
foreach($requirements['requirements'] as $row) projection_assert(strlen($row['candidate_name'])<=150 && false!==strpos($row['candidate_name'],'development site-7 revision-5') && false!==strpos($row['candidate_name'],substr($source_hash,0,24)), 'Draft caption names must deterministically include environment, site, revision, requirement, and source hash.' );
// The contract's version read stays the service's reader: losing the staging
// scope during that read is refused with the finite transaction error.
$contract_reflection  = new ReflectionClass( 'Free_Library_LMS_Projection_Service' );
$staging_scope_prop   = $contract_reflection->getProperty( 'staging_scope' );
$staging_lost_prop    = $contract_reflection->getProperty( 'staging_scope_lost' );
$staging_scope_prop->setValue( $service, true );
$GLOBALS['wpdb']->in_transaction = 0;
$lost_scope_contract   = $service->get_staged_caption_requirements( 9, 5 );
$staging_scope_prop->setValue( $service, false );
$staging_lost_prop->setValue( $service, false );
projection_assert( is_wp_error( $lost_scope_contract ) && 'library_projection_stage_transaction_failed' === $lost_scope_contract->get_error_code() && 'unknown' === ( $lost_scope_contract->get_error_data()['outcome'] ?? '' ), 'A caption contract read that loses the staging scope refuses without claiming rollback.' );

/**
 * Allocate the private canonical-reader upload fixture file.
 *
 * @param string $name WordPress temporary filename prefix.
 * @return string|false Private file path.
 */
function wp_tempnam( $name = '' ) {
	return tempnam( sys_get_temp_dir(), sanitize_key( $name ) . '-' );
}
$caption_reader        = new class() {
	/**
	 * Exact canonical VTT bytes.
	 *
	 * @var array<int,string>
	 */
	public $bytes = array();
	/**
	 * Reader invocations.
	 *
	 * @var int
	 */
	public $calls = 0;
	/**
	 * Read the exact fixture version.
	 *
	 * @param array $version Canonical version row.
	 * @return string|WP_Error Canonical bytes or finite failure.
	 */
	public function read_canonical_subtitle_contents( $version ) {
		++$this->calls;
		return $this->bytes[ (int) $version['id'] ] ?? new WP_Error( 'subtitle_canonical_unavailable', 'missing', array( 'status' => 404 ) );
	}
};
$caption_reader->bytes = array(
	201 => $caption_old_bytes,
	202 => $caption_bytes,
);

$GLOBALS['wpdb']->bindings = [
    '101:201'=>[ 'id'=>1, 'item_id'=>70, 'youtube_video_version_id'=>101, 'subtitle_version_id'=>201, 'youtube_caption_id'=>'caption-old', 'source_hash'=>str_repeat('b',64), 'sync_status'=>'synced', 'attempts'=>1 ],
];
$youtube = new FL_Projection_Test_YouTube();

$worker = new Free_Library_LMS_Projection_Service(
	array(
		'youtube_api'            => $youtube,
		'media_subtitle_service' => $caption_reader,
		'local_storage'          => null,
		'google_drive_api'       => null,
	)
);
// The actual public worker refuses pre-digest versions before provider work.
$canonical_subtitle = $GLOBALS['wpdb']->versions[202];
foreach ( array( null, 'malformed' ) as $invalid_stored_digest ) {
	$GLOBALS['wpdb']->versions[202]['source_hash'] = $invalid_stored_digest;
	$missing_digest                                = $worker->publish_staged_captions( 9, 5 );
	projection_assert( is_wp_error( $missing_digest ) && 'library_projection_caption_version_legacy' === $missing_digest->get_error_code() && 'The subtitle version predates canonical digest storage.' === $missing_digest->get_error_message() && 409 === $missing_digest->get_error_data()['status'], 'A missing or malformed stored digest must refuse the public caption worker.' );
	projection_assert( array() === $youtube->calls && 0 === $caption_reader->calls, 'Pre-digest refusal must not reach the reader or provider.' );
}
$GLOBALS['wpdb']->versions[202] = $canonical_subtitle;
projection_assert( true === $worker->publish_staged_captions( 9, 5 ), 'The provider worker must publish every pending fan-out pair and then pass staged-caption validation.' );
$uploads = array_values(array_filter($youtube->calls,function($call){return'upload'===($call['op']??'');}));
projection_assert( 2 === count($uploads), 'The provider worker must upload one draft for each pending video/subtitle pair.' );
projection_assert( [] === array_values(array_filter($uploads,function($call){return empty($call['is_draft'])||'pl'!==$call['language'];})), 'Staged YouTube captions must be deterministic drafts in the registry language.' );
projection_assert( ['101:201'] === array_keys($GLOBALS['wpdb']->bindings) && 'caption-old' === $GLOBALS['wpdb']->bindings['101:201']['youtube_caption_id'], 'Draft preparation must not alter the committed active binding table.' );
$main_saga=$GLOBALS['wpdb']->sagas['9:5:101:202'];
projection_assert( 1 === (int)$main_saga['predecessor_binding_id'] && 201 === (int)$main_saga['predecessor_subtitle_version_id'] && 'caption-old' === $main_saga['predecessor_caption_id'], 'A replacement must capture the logical predecessor across subtitle version 201 to 202.' );
projection_assert( true === $worker->validate_staged_captions(9,5) && is_wp_error($worker->validate_staged_caption_activation(9,5)), 'Serving drafts are prepared but not activated.' );
$upload_count=count($uploads);
projection_assert(true===$worker->publish_staged_captions(9,5),'A prepared saga retry must be idempotent.');
$uploads=array_values(array_filter($youtube->calls,function($call){return'upload'===($call['op']??'');}));
projection_assert($upload_count===count($uploads),'A prepared saga retry must poll/reuse, never reupload.');

$activated=$worker->activate_staged_captions(9,5);
projection_assert(!is_wp_error($activated)&&2===$activated['activated']&&true===$worker->validate_staged_caption_activation(9,5),'Activation must make only the tracked candidate IDs non-draft.');
projection_assert('caption-old'===$GLOBALS['wpdb']->bindings['101:201']['youtube_caption_id'],'Activation must still leave the predecessor active until database promotion commits.');

$reflection = new ReflectionClass( 'Free_Library_LMS_Projection_Service' );
$commit_captions=$reflection->getMethod('commit_staged_caption_bindings');
$GLOBALS['wpdb']->in_transaction=1;
$committed=$commit_captions->invoke($worker,9,5);
projection_assert(!is_wp_error($committed)&&2===$committed['committed'],'Promotion must commit all candidate bindings in the caller-owned transaction.');
projection_assert('caption-video-main-1'===$GLOBALS['wpdb']->bindings['101:202']['youtube_caption_id']&&'synced'===$GLOBALS['wpdb']->bindings['101:202']['sync_status'],'The candidate must become the active binding atomically.');
projection_assert(null===$GLOBALS['wpdb']->bindings['101:201']['youtube_caption_id']&&'superseded'===$GLOBALS['wpdb']->bindings['101:201']['sync_status'],'The captured predecessor DB pointer must be superseded in the same transaction.');
$GLOBALS['wpdb']->in_transaction=0;
$GLOBALS['wpdb']->stage['projection_state']='promoted';
$finalized=$worker->finalize_staged_captions(9,5);
projection_assert(!is_wp_error($finalized)&&2===$finalized['finalized'],'Post-commit cleanup must finalize each saga retryably.');
$deletes=array_values(array_filter($youtube->calls,function($call){return'delete'===($call['op']??'');}));
projection_assert([ 'caption-old' ]===array_values(array_column($deletes,'id')),'Finalization may delete only the captured predecessor, never a manual or candidate caption.');

$stage_caption_revision = function ( $revision, $text ) use ( $caption_payload, $caption_reader ) {
	$bytes                      = "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\n" . $text . "\n";
	$hash                       = hash( 'sha256', $bytes );
	$caption_reader->bytes[202] = $bytes;
	$GLOBALS['wpdb']->versions[202]['source_hash'] = $hash;
	$payload                                       = $caption_payload;
	$payload['media_tracks'][2]['sources'][0]['source_hash'] = $hash;
	$json                   = wp_json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	$GLOBALS['wpdb']->stage = array(
		'lms_course_id'    => 9,
		'lms_revision_id'  => $revision,
		'projection_state' => 'staged',
		'payload'          => $json,
		'checksum'         => hash( 'sha256', $json ),
	);
};
// YouTube processing is polled by candidate ID; a syncing retry must not upload
// another track, and compensation must leave the committed revision untouched.
$stage_caption_revision( 6, 'Revision 6' );
$youtube->next_status='syncing';
$youtube->next_failure_reason='';
$uploads_before=count(array_filter($youtube->calls,function($call){return'upload'===($call['op']??'');}));
$syncing=$worker->publish_staged_captions(9,6);
projection_assert(is_wp_error($syncing),'A syncing YouTube candidate must keep the required job pending.');
$uploads_after_first=count(array_filter($youtube->calls,function($call){return'upload'===($call['op']??'');}));
projection_assert($uploads_before+2===$uploads_after_first,'The first syncing attempt should upload one candidate per video.');
$still_syncing=$worker->publish_staged_captions(9,6);
$uploads_after_poll=count(array_filter($youtube->calls,function($call){return'upload'===($call['op']??'');}));
projection_assert(is_wp_error($still_syncing)&&$uploads_after_first===$uploads_after_poll,'A syncing retry must poll persisted IDs without reuploading.');
foreach($youtube->tracks as &$video_tracks)foreach($video_tracks as &$track)if('syncing'===$track['status'])$track['status']='serving';
unset($track,$video_tracks);
projection_assert(true===$worker->publish_staged_captions(9,6),'A later serving status should complete without another upload.');
$first_activation=$worker->activate_staged_captions(9,6);
projection_assert(!is_wp_error($first_activation)&&2===$first_activation['activated'],'The candidate may be activated before a later projection CAS/commit failure.');
$active_before_compensation=$GLOBALS['wpdb']->bindings['101:202']['youtube_caption_id'];
$first_candidate_name=$GLOBALS['wpdb']->sagas['9:6:101:202']['candidate_name'];
$compensated=$worker->compensate_staged_captions(9,6);
projection_assert(!is_wp_error($compensated)&&2===$compensated['compensated'],'Compensation must remove each uncommitted saga candidate.');
projection_assert($active_before_compensation===$GLOBALS['wpdb']->bindings['101:202']['youtube_caption_id'],'Compensation must not mutate or delete the active predecessor binding.');
$reset_saga=$GLOBALS['wpdb']->sagas['9:6:101:202'];
projection_assert('pending'===$reset_saga['saga_status']&&empty($reset_saga['candidate_caption_id'])&&''===$reset_saga['provider_status'],'Compensation after an activated candidate must reopen the immutable saga and clear provider/activation state.');
projection_assert(2===(int)$reset_saga['candidate_generation']&&$first_candidate_name!==$reset_saga['candidate_name']&&false!==strpos($reset_saga['candidate_name'],'retry-2'),'A compensated retry must use a fresh deterministic candidate generation.');
projection_assert('caption-video-main-1'===$reset_saga['predecessor_caption_id'],'Compensation must preserve the captured active predecessor identity.');

// The LMS automatically retries the same immutable revision after the failed
// promotion. It must upload the new generation, activate it, and remain
// compensatable if that promotion attempt also fails.
$youtube->next_status='serving';
$automatic_uploads_before=count(array_filter($youtube->calls,function($call){return'upload'===($call['op']??'');}));
projection_assert(true===$worker->publish_staged_captions(9,6),'The same revision must re-enter successfully after compensation.');
$automatic_uploads=array_values(array_filter($youtube->calls,function($call)use($automatic_uploads_before){return'upload'===($call['op']??'');}));
projection_assert($automatic_uploads_before+2===count($automatic_uploads),'Automatic retry must upload exactly one fresh candidate per requirement.');
$retry_uploads=array_slice($automatic_uploads,-2);
projection_assert([]===array_values(array_filter($retry_uploads,function($call){return false===strpos($call['name'],'retry-2');})),'Automatic retry uploads must use the persisted second-generation names.');
projection_assert(!is_wp_error($worker->activate_staged_captions(9,6)),'The reopened same-revision candidates must activate normally.');
projection_assert(!is_wp_error($worker->compensate_staged_captions(9,6)),'A second failed promotion must remain compensatable.');
foreach($GLOBALS['wpdb']->sagas as &$dead_letter_saga)if(9===(int)$dead_letter_saga['lms_course_id']&&6===(int)$dead_letter_saga['lms_revision_id'])$dead_letter_saga['attempts']=99;
unset($dead_letter_saga);
$manual_uploads_before=count(array_filter($youtube->calls,function($call){return'upload'===($call['op']??'');}));
projection_assert(true===$worker->publish_staged_captions(9,6),'A dead-letter manual retry must use the same safe same-revision re-entry path.');
$manual_uploads=array_values(array_filter($youtube->calls,function($call){return'upload'===($call['op']??'');}));
projection_assert($manual_uploads_before+2===count($manual_uploads)&&[]===array_values(array_filter(array_slice($manual_uploads,-2),function($call){return false===strpos($call['name'],'retry-3');})),'Manual retry must upload only the deterministic third generation.');

// Provider failures retain their candidate identity and surface YouTube's reason
// on every retry instead of creating duplicate uploads.
$stage_caption_revision( 7, 'Revision 7' );
$youtube->next_status='failed';
$youtube->next_failure_reason='invalidFormat';
$failed=$worker->publish_staged_captions(9,7);
$failed_uploads=count(array_filter($youtube->calls,function($call){return'upload'===($call['op']??'');}));
projection_assert(is_wp_error($failed)&&false!==strpos(json_encode($failed->get_error_data()),'invalidFormat'),'A failed provider status must retain and surface its failure reason.');
$failed_retry=$worker->publish_staged_captions(9,7);
projection_assert(is_wp_error($failed_retry)&&$failed_uploads===count(array_filter($youtube->calls,function($call){return'upload'===($call['op']??'');})),'A failed candidate retry must inspect the same IDs, not reupload.');
projection_assert(!is_wp_error($worker->compensate_staged_captions(9,7)),'Failed draft candidates must remain safely compensatable.');
foreach($GLOBALS['wpdb']->sagas as &$legacy_compensated)if(9===(int)$legacy_compensated['lms_course_id']&&7===(int)$legacy_compensated['lms_revision_id']){$legacy_compensated['saga_status']='compensated';$legacy_compensated['attempts']=99;}
unset($legacy_compensated);
$youtube->next_status='serving';
$youtube->next_failure_reason='';
projection_assert(true===$worker->publish_staged_captions(9,7),'A manual retry must reopen legacy compensated/closed saga rows from an earlier deployment.');
projection_assert(3===(int)$GLOBALS['wpdb']->sagas['9:7:101:202']['candidate_generation']&&false!==strpos($GLOBALS['wpdb']->sagas['9:7:101:202']['candidate_name'],'retry-3'),'Legacy compensated rows must advance to a fresh deterministic generation before upload.');
projection_assert(!is_wp_error($worker->compensate_staged_captions(9,7)),'The reopened legacy manual retry must remain compensatable.');

// If upload succeeded before its ID was persisted, exact deterministic naming
// permits adoption on retry without touching a same-language manual caption.
$stage_caption_revision( 8, 'Revision 8' );
$youtube->next_status='serving';
$youtube->next_failure_reason='';
$adoption_contract=$worker->get_staged_caption_requirements(9,8);
foreach($adoption_contract['requirements'] as $row){
    $video=$row['youtube_video_id'];$id='adopt-'.$video;
    $youtube->tracks[$video]['manual-'.$video]=['id'=>'manual-'.$video,'video_id'=>$video,'language'=>$row['youtube_code'],'name'=>'Manual Polish','is_draft'=>false,'status'=>'serving','failure_reason'=>''];
    $youtube->tracks[$video][$id]=['id'=>$id,'video_id'=>$video,'language'=>$row['youtube_code'],'name'=>$row['candidate_name'],'is_draft'=>true,'status'=>'serving','failure_reason'=>''];
}
$adopt_uploads=count(array_filter($youtube->calls,function($call){return'upload'===($call['op']??'');}));
projection_assert(true===$worker->publish_staged_captions(9,8),'A retry must adopt an exact deterministic provider candidate.');
projection_assert($adopt_uploads===count(array_filter($youtube->calls,function($call){return'upload'===($call['op']??'');})),'Exact adoption must not reupload.');
projection_assert('adopt-video-main'===$GLOBALS['wpdb']->sagas['9:8:101:202']['candidate_caption_id'],'The adopted provider ID must be persisted in the revision saga.');
projection_assert(!is_wp_error($worker->compensate_staged_captions(9,8))&&isset($youtube->tracks['video-main']['manual-video-main']),'Compensation must delete only adopted saga candidates, preserving same-language manual captions.');

$GLOBALS['wpdb']->versions[202]['source_hash'] = $source_hash;
$caption_reader->bytes[202]                    = $caption_bytes;

$seed_managed_bindings=function($course_id,$owner_revision,$main_caption,$dub_caption)use($source_hash,$youtube){
    $GLOBALS['wpdb']->bindings=[
        '101:202'=>[ 'id'=>501, 'item_id'=>70, 'youtube_video_version_id'=>101, 'subtitle_version_id'=>202, 'youtube_caption_id'=>$main_caption, 'source_hash'=>$source_hash, 'sync_status'=>'synced', 'attempts'=>1 ],
        '102:202'=>[ 'id'=>502, 'item_id'=>70, 'youtube_video_version_id'=>102, 'subtitle_version_id'=>202, 'youtube_caption_id'=>$dub_caption, 'source_hash'=>$source_hash, 'sync_status'=>'synced', 'attempts'=>1 ],
    ];
    $GLOBALS['wpdb']->sagas=[];
    foreach([101=>$main_caption,102=>$dub_caption]as$video_version_id=>$caption_id){
        $key=$course_id.':'.$owner_revision.':'.$video_version_id.':202';
        $GLOBALS['wpdb']->sagas[$key]=[
            'id'=>600+$video_version_id, 'lms_course_id'=>$course_id, 'lms_revision_id'=>$owner_revision,
            'requirement_key'=>$video_version_id.':202', 'operation_type'=>'upsert', 'item_id'=>70,
            'youtube_video_version_id'=>$video_version_id, 'youtube_video_id'=>101===$video_version_id?'video-main':'video-dub',
            'subtitle_version_id'=>202, 'timeline_group'=>'original', 'language_code'=>'pl', 'youtube_code'=>'pl',
            'source_hash'=>$source_hash, 'candidate_name'=>'prior-owned-'.$video_version_id, 'candidate_generation'=>1,
            'candidate_caption_id'=>$caption_id, 'predecessor_binding_id'=>null, 'predecessor_caption_id'=>null,
            'saga_status'=>'finalized', 'provider_status'=>'serving', 'attempts'=>1,
        ];
    }
    $youtube->tracks=[
        'video-main'=>[
            $main_caption=>[ 'id'=>$main_caption, 'video_id'=>'video-main', 'language'=>'pl', 'name'=>'Managed main', 'is_draft'=>false, 'status'=>'serving', 'failure_reason'=>'' ],
            'manual-main'=>[ 'id'=>'manual-main', 'video_id'=>'video-main', 'language'=>'pl', 'name'=>'Manual main', 'is_draft'=>false, 'status'=>'serving', 'failure_reason'=>'' ],
        ],
        'video-dub'=>[
            $dub_caption=>[ 'id'=>$dub_caption, 'video_id'=>'video-dub', 'language'=>'pl', 'name'=>'Managed dub', 'is_draft'=>false, 'status'=>'serving', 'failure_reason'=>'' ],
            'manual-dub'=>[ 'id'=>'manual-dub', 'video_id'=>'video-dub', 'language'=>'pl', 'name'=>'Manual dub', 'is_draft'=>false, 'status'=>'serving', 'failure_reason'=>'' ],
        ],
    ];
};
$stage_removal_revision=function($course_id,$revision_id,array$payload){
    $payload['course']['id']=$course_id;
    foreach($payload['media_tracks']as&$track)if('course'===($track['entity_type']??''))$track['entity_id']=$course_id;
    unset($track);
    $json=json_encode($payload,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
    $GLOBALS['wpdb']->stage=['id'=>$revision_id,'lms_course_id'=>$course_id,'lms_revision_id'=>$revision_id,'projection_state'=>'staged','payload'=>$json,'checksum'=>hash('sha256',$json)];
};

// Removing the subtitle eliminates every fan-out pair. Promotion first
// supersedes only saga-owned binding pointers; provider deletion is post-commit.
$seed_managed_bindings(10,50,'owned-main-remove-subtitle','owned-dub-remove-subtitle');
$subtitle_removed=$caption_payload;
$subtitle_removed['media_tracks']=array_values(array_filter($subtitle_removed['media_tracks'],function($track){return'subtitle'!==($track['role']??'');}));
$stage_removal_revision(10,51,$subtitle_removed);
$subtitle_removals=$worker->get_staged_caption_requirements(10,51);
$subtitle_removal_rows=array_values(array_filter($subtitle_removals['requirements'],function($row){return'remove'===($row['operation_type']??'');}));
projection_assert(2===count($subtitle_removal_rows)&&false===$subtitle_removals['complete'],'Removing a subtitle must create one pending removal intent for every active same-timeline video binding.');
$removal_uploads_before=count(array_filter($youtube->calls,function($call){return'upload'===($call['op']??'');}));
projection_assert(true===$worker->publish_staged_captions(10,51)&&true===$worker->validate_staged_caption_activation(10,51),'Removal intents require no replacement upload or activation.');
projection_assert($removal_uploads_before===count(array_filter($youtube->calls,function($call){return'upload'===($call['op']??'');})),'Preparing caption removals must not call the upload API.');
$GLOBALS['wpdb']->in_transaction=1;
$subtitle_removal_commit=$commit_captions->invoke($worker,10,51);
$GLOBALS['wpdb']->in_transaction=0;
projection_assert(!is_wp_error($subtitle_removal_commit)&&2===$subtitle_removal_commit['committed'],'Subtitle removal bindings must commit atomically.');
projection_assert('superseded'===$GLOBALS['wpdb']->bindings['101:202']['sync_status']&&empty($GLOBALS['wpdb']->bindings['101:202']['youtube_caption_id'])&&'superseded'===$GLOBALS['wpdb']->bindings['102:202']['sync_status'],'Promotion must clear both removed managed binding pointers before provider cleanup.');
$GLOBALS['wpdb']->stage['projection_state']='promoted';
$subtitle_removal_finalized=$worker->finalize_staged_captions(10,51);
projection_assert(!is_wp_error($subtitle_removal_finalized)&&2===$subtitle_removal_finalized['finalized'],'Subtitle removals must finalize retryably after commit.');
projection_assert(isset($youtube->tracks['video-main']['manual-main'])&&isset($youtube->tracks['video-dub']['manual-dub'])&&!isset($youtube->tracks['video-main']['owned-main-remove-subtitle'])&&!isset($youtube->tracks['video-dub']['owned-dub-remove-subtitle']),'Subtitle removal may delete captured managed IDs only; manual captions must survive.');

// Removing one dubbed video keeps the main pair active and creates exactly one
// removal intent for the absent video/subtitle binding.
$seed_managed_bindings(11,60,'owned-main-keep','owned-dub-remove-video');
$video_removed=$caption_payload;
$video_removed['media_tracks']=array_values(array_filter($video_removed['media_tracks'],function($track){return'dub'!==($track['role']??'');}));
$stage_removal_revision(11,61,$video_removed);
$video_removals=$worker->get_staged_caption_requirements(11,61);
$video_removal_rows=array_values(array_filter($video_removals['requirements'],function($row){return'remove'===($row['operation_type']??'');}));
projection_assert(1===count($video_removal_rows)&&102===(int)$video_removal_rows[0]['youtube_video_version_id'],'Removing a dubbed video must target only that video\'s active managed caption binding.');
projection_assert(true===$worker->publish_staged_captions(11,61)&&true===$worker->validate_staged_caption_activation(11,61),'A mixed retained/removal caption contract must prepare without replacing the retained active pair.');
$GLOBALS['wpdb']->in_transaction=1;
$video_removal_commit=$commit_captions->invoke($worker,11,61);
$GLOBALS['wpdb']->in_transaction=0;
projection_assert(!is_wp_error($video_removal_commit)&&1===$video_removal_commit['committed'],'Video removal must commit exactly one removal binding.');
projection_assert('synced'===$GLOBALS['wpdb']->bindings['101:202']['sync_status']&&'owned-main-keep'===$GLOBALS['wpdb']->bindings['101:202']['youtube_caption_id'],'The retained main-video binding must stay active.');
projection_assert('superseded'===$GLOBALS['wpdb']->bindings['102:202']['sync_status']&&empty($GLOBALS['wpdb']->bindings['102:202']['youtube_caption_id']),'The removed video binding must be superseded locally.');
$GLOBALS['wpdb']->stage['projection_state']='promoted';
$video_removal_finalized=$worker->finalize_staged_captions(11,61);
projection_assert(!is_wp_error($video_removal_finalized)&&1===$video_removal_finalized['finalized'],'Video removal cleanup must finalize after commit.');
projection_assert(isset($youtube->tracks['video-main']['owned-main-keep'])&&isset($youtube->tracks['video-main']['manual-main'])&&isset($youtube->tracks['video-dub']['manual-dub'])&&!isset($youtube->tracks['video-dub']['owned-dub-remove-video']),'Video removal must delete only the captured managed caption on the removed video.');

// Caption lifecycle reads must fail closed. A database error is not an empty
// result: compensation/finalization must never turn an unproven pointer into a
// provider deletion, and promotion must not publish an incompletely read saga.
$db = $GLOBALS['wpdb'];
$db->in_transaction = 0;
$db->stage = [ 'id'=>12, 'lms_course_id'=>12, 'lms_revision_id'=>12, 'projection_state'=>'promoted', 'payload'=>'{}', 'checksum'=>hash('sha256','{}') ];
$db->bindings = [];
$db->sagas = [ '12:12:101:202' => [
    'id'=>912, 'lms_course_id'=>12, 'lms_revision_id'=>12, 'requirement_key'=>'101:202', 'operation_type'=>'upsert',
    'item_id'=>70, 'youtube_video_version_id'=>101, 'youtube_video_id'=>'video-main', 'subtitle_version_id'=>202,
    'timeline_group'=>'original', 'language_code'=>'pl', 'youtube_code'=>'pl', 'source_hash'=>$source_hash,
    'candidate_name'=>'candidate-zero', 'candidate_generation'=>1, 'candidate_caption_id'=>'candidate-zero',
    'predecessor_binding_id'=>0, 'predecessor_caption_id'=>'predecessor-zero', 'saga_status'=>'activated', 'provider_status'=>'serving', 'attempts'=>1,
] ];
$youtube->tracks = [ 'video-main' => [
    'candidate-zero'=>[ 'id'=>'candidate-zero', 'video_id'=>'video-main', 'language'=>'pl', 'name'=>'candidate-zero', 'is_draft'=>true, 'status'=>'serving', 'failure_reason'=>'' ],
] ];
$delete_count = count(array_filter($youtube->calls,function($call){return'delete'===($call['op']??'');}));
$db->fail_read('COUNT(*) FROM wp_free_library_youtube_caption_bindings', 'forced active-binding read failure');
$compensation_read_failure = $worker->compensate_staged_captions(12,12);
projection_assert(is_wp_error($compensation_read_failure) && $delete_count === count(array_filter($youtube->calls,function($call){return'delete'===($call['op']??'');})), 'Compensation must fail closed when active-binding proof fails and must not delete a candidate.');
$db->clear_read_failures();
projection_assert(!is_wp_error($worker->compensate_staged_captions(12,12)) && !isset($youtube->tracks['video-main']['candidate-zero']), 'A successful zero active-binding count must delete the intended candidate.');
$db->sagas['12:12:101:202']['saga_status'] = 'activated';
$db->sagas['12:12:101:202']['candidate_caption_id'] = 'candidate-positive';
$youtube->tracks['video-main']['candidate-positive'] = [ 'id'=>'candidate-positive', 'video_id'=>'video-main', 'language'=>'pl', 'name'=>'candidate-positive', 'is_draft'=>true, 'status'=>'serving', 'failure_reason'=>'' ];
$db->bindings['101:202'] = [ 'id'=>913, 'item_id'=>70, 'youtube_video_version_id'=>101, 'subtitle_version_id'=>202, 'youtube_caption_id'=>'candidate-positive', 'sync_status'=>'synced' ];
$delete_count = count(array_filter($youtube->calls,function($call){return'delete'===($call['op']??'');}));
$compensation_active = $worker->compensate_staged_captions(12,12);
projection_assert(is_wp_error($compensation_active) && $delete_count === count(array_filter($youtube->calls,function($call){return'delete'===($call['op']??'');})) && isset($youtube->tracks['video-main']['candidate-positive']), 'A positive active-binding count must skip candidate deletion and report compensation failure.');

// A saga-list failure is distinct from a successful empty list for both
// cleanup paths. The locked saga read also guards promotion before its stage
// update, while a promoted replay must propagate a pending-count failure.
$db->bindings = [];
$db->sagas = [];
$db->fail_read('ORDER BY id ASC', 'forced saga-list read failure');
$saga_compensation_failure = $worker->compensate_staged_captions(12,12);
projection_assert(is_wp_error($saga_compensation_failure), 'Compensation must propagate a failed saga-list read.');
$saga_finalization_failure = $worker->finalize_staged_captions(12,12);
projection_assert(is_wp_error($saga_finalization_failure), 'Finalization must propagate a failed saga-list read.');
$db->clear_read_failures();

$promotion_payload = $valid;
$promotion_payload['course']['library_sync_mode'] = 'linked';
$promotion_payload['course']['library_item_id'] = 77;
$db->items[77] = [ 'id'=>77, 'lms_mode'=>0, 'extra_data'=>json_encode([ 'lms_course_id'=>12, 'lms_sync_mode'=>'linked' ]) ];
$promotion_json = json_encode($promotion_payload, JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE);
$db->stage = [ 'id'=>13, 'lms_course_id'=>12, 'lms_revision_id'=>13, 'expected_active_revision_id'=>0, 'projection_state'=>'staged', 'payload'=>$promotion_json, 'checksum'=>hash('sha256',$promotion_json), 'result_map'=>null ];
$db->fail_read('ORDER BY id ASC FOR UPDATE', 'forced locked saga-list read failure');
$db->in_transaction = 1;
$promotion_read_failure = $worker->promote_projection(12,13);
projection_assert(is_wp_error($promotion_read_failure) && 'staged' === $db->stage['projection_state'], 'Promotion must fail before marking a stage promoted when its locked saga list cannot be read.');
$db->in_transaction = 0;
$db->clear_read_failures();
$db->stage = [ 'id'=>14, 'lms_course_id'=>12, 'lms_revision_id'=>14, 'expected_active_revision_id'=>0, 'projection_state'=>'promoted', 'payload'=>$promotion_json, 'checksum'=>hash('sha256',$promotion_json), 'result_map'=>'{}' ];
$db->fail_read('COUNT(*) FROM wp_free_library_youtube_caption_sagas', 'forced pending-count read failure');
$db->in_transaction = 1;
$pending_count_failure = $worker->promote_projection(12,14);
projection_assert(is_wp_error($pending_count_failure), 'Promoted replay must propagate pending finalization-count failure instead of returning zero.');
$db->in_transaction = 0;
$db->clear_read_failures();

// Finalization proves the captured predecessor is still unreferenced before
// provider deletion. Both a failed proof and a positive proof must suppress
// the provider call; a successful zero proof retains the existing deletion.
$db->stage = [ 'id'=>15, 'lms_course_id'=>12, 'lms_revision_id'=>15, 'projection_state'=>'promoted', 'payload'=>'{}', 'checksum'=>hash('sha256','{}') ];
$db->bindings = [ '101:202'=>[ 'id'=>915, 'item_id'=>70, 'youtube_video_version_id'=>101, 'subtitle_version_id'=>202, 'youtube_caption_id'=>'candidate-final', 'sync_status'=>'synced' ] ];
$db->sagas = [ '12:15:101:202'=>[
    'id'=>915, 'lms_course_id'=>12, 'lms_revision_id'=>15, 'requirement_key'=>'101:202', 'operation_type'=>'upsert',
    'item_id'=>70, 'youtube_video_version_id'=>101, 'youtube_video_id'=>'video-main', 'subtitle_version_id'=>202,
    'timeline_group'=>'original', 'language_code'=>'pl', 'youtube_code'=>'pl', 'source_hash'=>$source_hash,
    'candidate_name'=>'candidate-final', 'candidate_generation'=>1, 'candidate_caption_id'=>'candidate-final',
    'predecessor_binding_id'=>1, 'predecessor_caption_id'=>'predecessor-final', 'saga_status'=>'committed', 'provider_status'=>'serving', 'attempts'=>1,
] ];
$youtube->tracks = [ 'video-main' => [
    'candidate-final'=>[ 'id'=>'candidate-final', 'video_id'=>'video-main', 'language'=>'pl', 'name'=>'candidate-final', 'is_draft'=>false, 'status'=>'serving', 'failure_reason'=>'' ],
    'predecessor-final'=>[ 'id'=>'predecessor-final', 'video_id'=>'video-main', 'language'=>'pl', 'name'=>'predecessor-final', 'is_draft'=>false, 'status'=>'serving', 'failure_reason'=>'' ],
] ];
$delete_count = count(array_filter($youtube->calls,function($call){return'delete'===($call['op']??'');}));
$db->fail_read('COUNT(*) FROM wp_free_library_youtube_caption_bindings', 'forced predecessor proof read failure');
$finalization_read_failure = $worker->finalize_staged_captions(12,15);
projection_assert(is_wp_error($finalization_read_failure) && $delete_count === count(array_filter($youtube->calls,function($call){return'delete'===($call['op']??'');})), 'Finalization must fail closed when predecessor active-binding proof fails and must not delete a predecessor.');
$db->clear_read_failures();
$db->bindings['99:88'] = [ 'id'=>916, 'item_id'=>70, 'youtube_video_version_id'=>99, 'subtitle_version_id'=>88, 'youtube_caption_id'=>'predecessor-final', 'sync_status'=>'synced' ];
$finalization_active = $worker->finalize_staged_captions(12,15);
projection_assert(is_wp_error($finalization_active) && $delete_count === count(array_filter($youtube->calls,function($call){return'delete'===($call['op']??'');})) && isset($youtube->tracks['video-main']['predecessor-final']), 'A positive predecessor active-binding count must skip provider deletion.');
unset($db->bindings['99:88']);
$finalization_zero = $worker->finalize_staged_captions(12,15);
projection_assert(!is_wp_error($finalization_zero) && !isset($youtube->tracks['video-main']['predecessor-final']), 'A successful zero predecessor active-binding count must delete the intended predecessor.');

// Non-caption projection reads must also distinguish a successful absence from
// a database failure before stage, validation, or graph writes can proceed.
$db->clear_read_failures();
$db->clear_write_failures();
$db->stage = null;
$db->fail_read( 'lms_course_id = 9 AND lms_revision_id = 18', 'forced projection stage read failure' );
$stage_read_failure = $service->stage_projection( 9, 18, $valid );
projection_assert( is_wp_error( $stage_read_failure ) && 500 === (int) ( $stage_read_failure->get_error_data()['status'] ?? 0 ), 'A failed stage existence read must return a generic database error instead of inserting a stage.' );
$db->clear_read_failures();
$db->fail_read( 'lms_course_id = 9 AND lms_revision_id = 18', 'forced projection lookup failure' );
$projection_read_failure = $service->get_projection( 9, 18 );
projection_assert( is_wp_error( $projection_read_failure ) && 500 === (int) ( $projection_read_failure->get_error_data()['status'] ?? 0 ), 'A failed projection lookup must not masquerade as a 404 absence.' );
$db->clear_read_failures();

$linked_probe = $valid;
$linked_probe['course']['library_sync_mode'] = 'linked';
$linked_probe['course']['library_item_id'] = 77;
$db->items[77] = [ 'id'=>77, 'lms_mode'=>0, 'extra_data'=>json_encode([ 'lms_course_id'=>9, 'lms_sync_mode'=>'linked' ]) ];
$db->fail_read( 'SELECT id FROM `wp_free_library_items` WHERE id IN', 'forced existing-item read failure' );
$existing_item_read_failure = $service->validate_projection( 9, $linked_probe );
projection_assert( is_wp_error( $existing_item_read_failure ) && 500 === (int) ( $existing_item_read_failure->get_error_data()['status'] ?? 0 ), 'A failed existing-item set read must stop validation rather than report a missing item.' );
$db->clear_read_failures();
projection_assert( true === $service->validate_projection( 9, $linked_probe ), 'A successful empty/complete item read remains a valid linked projection control.' );

// A failed current-projection scan must stop promotion before the first graph
// write, while the host caller-owned transaction remains untouched.
$owned_probe_json = json_encode( $valid, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
$db->stage = [ 'id'=>18, 'lms_course_id'=>9, 'lms_revision_id'=>18, 'expected_active_revision_id'=>0, 'projection_state'=>'staged', 'payload'=>$owned_probe_json, 'checksum'=>hash('sha256',$owned_probe_json), 'result_map'=>null ];
$db->sagas = [];
$db->in_transaction = 1;
$writes_before_projection_scan = projection_persistent_write_count( $db->query_log );
$db->fail_read( 'lms_mode = 1 AND extra_data IS NOT NULL', 'forced projection-item scan failure' );
$projection_scan_failure = $service->promote_projection( 9, 18 );
$writes_after_projection_scan = projection_persistent_write_count( $db->query_log );
projection_assert( is_wp_error( $projection_scan_failure ) && 'staged' === $db->stage['projection_state'] && $writes_before_projection_scan === $writes_after_projection_scan && 1 === (int) $db->in_transaction, 'A failed LMS-owned projection scan must stop promotion before graph writes and preserve the caller transaction.' );
$db->clear_read_failures();
$db->in_transaction = 0;

$upsert = $reflection->getMethod( 'upsert_owned_item' );
$db->fail_read( 'SELECT * FROM wp_free_library_items WHERE id = 77 FOR UPDATE', 'forced item lock failure' );
$upsert_read_failure = $upsert->invoke( $service, 77, 0, 0, 'course', 9, 9, 18, $valid['course'], $valid['course'], 'course' );
projection_assert( is_wp_error( $upsert_read_failure ) && 500 === (int) ( $upsert_read_failure->get_error_data()['status'] ?? 0 ), 'A failed owned-item lock read must return a generic database error before item writes.' );
$db->clear_read_failures();
$set_type = $reflection->getMethod( 'set_item_type' );
$db->fail_read( 'SELECT term_id FROM wp_free_library_terms', 'forced type lookup failure' );
$type_read_failure = $set_type->invoke( $service, 77, 'course' );
projection_assert( is_wp_error( $type_read_failure ) && 500 === (int) ( $type_read_failure->get_error_data()['status'] ?? 0 ), 'A failed type lookup must not be converted into a misleading missing-type response.' );
$db->clear_read_failures();
projection_assert( true === $set_type->invoke( $service, 77, 'course' ), 'A successful type lookup and empty relation clear remain valid controls.' );
$db->fail_write( 'wp_free_library_term_relationships', 'forced type relation write failure' );
$type_write_failure = $set_type->invoke( $service, 77, 'course' );
projection_assert( is_wp_error( $type_write_failure ), 'A failed type relation write must stop graph application.' );
$db->clear_write_failures();

$apply_localizations = $reflection->getMethod( 'apply_localizations' );
$localization_entities = [ 'course'=>[ '9'=>77 ], 'syllabus'=>[], 'attachment'=>[] ];
$db->fail_read( 'FROM wp_free_library_item_localizations WHERE item_id = 77', 'forced localization read failure' );
$localization_read_failure = $apply_localizations->invoke( $service, 9, 18, $valid, $localization_entities, [ 77=>true ] );
projection_assert( is_wp_error( $localization_read_failure ) && 500 === (int) ( $localization_read_failure->get_error_data()['status'] ?? 0 ), 'A failed localization read must stop before localization persistence.' );
$db->clear_read_failures();
$db->fail_write( 'wp_free_library_item_localizations', 'forced localization write failure' );
$localization_write_failure = $apply_localizations->invoke( $service, 9, 18, $valid, $localization_entities, [ 77=>true ] );
projection_assert( is_wp_error( $localization_write_failure ), 'A failed localization write must not report graph success.' );
$db->clear_write_failures();

$db->author_ids = [ 301, 302 ];
$db->fail_read( 'SELECT id FROM `wp_free_library_authors` WHERE id IN', 'forced author set read failure' );
$author_read_failure = $service->validate_projection( 9, $relationship_projection );
projection_assert( is_wp_error( $author_read_failure ) && 500 === (int) ( $author_read_failure->get_error_data()['status'] ?? 0 ), 'A failed author identity read must stop projection validation.' );
$db->clear_read_failures();
$apply_media = $reflection->getMethod( 'apply_media_tracks' );
$db->fail_read( 'source_metadata IS NOT NULL', 'forced projected-version scan failure' );
$media_read_failure = $apply_media->invoke( $service, 9, 18, $valid, $localization_entities, [ 77=>true ], [], [ 77 ] );
projection_assert( is_wp_error( $media_read_failure ) && 500 === (int) ( $media_read_failure->get_error_data()['status'] ?? 0 ), 'A failed projected-version scan must stop media application.' );
$db->clear_read_failures();
projection_assert( [] === $apply_media->invoke( $service, 9, 18, $valid, $localization_entities, [ 77=>true ], [], [ 77 ] ), 'A successful empty projected-version scan remains a valid media control.' );

// A detached item is no longer in the used set, but its projected version
// still belongs to the course and must be retired.
$db->versions = array(
	9501 => array( 'id' => 9501, 'item_id' => 950, 'source_metadata' => wp_json_encode( array( 'lms_projection' => true, 'lms_course_id' => 9, 'lms_source_key' => 'detached:1' ) ), 'readiness_status' => 'ready', 'is_primary' => 1 ),
);
$db->version_updates = array();
$detached_retire = $apply_media->invoke( $service, 9, 18, $valid, $localization_entities, array( 77 => true ), array(), array( 77, 950 ) );
projection_assert(
	! is_wp_error( $detached_retire )
		&& array( array( 'data' => array( 'readiness_status' => 'draft', 'is_primary' => 0 ), 'where' => array( 'id' => 9501 ) ) ) === $db->version_updates,
	'A detached item version is still retired when its item is outside the used set.'
);
$db->versions = array();
$db->version_updates = array();

// Inspect the real projection producer's insert emission, without provider I/O.
$ownership_db       = new FL_Projection_Test_DB();
$GLOBALS['wpdb']    = $ownership_db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate the actual projection producer and restore its prior host below.
$ownership_upstream = array(
	901 => array(
		'source_type'      => 'youtube',
		'source_value'     => 'retained-video',
		'source_hash'      => str_repeat( 'c', 64 ),
		'provider_managed' => 1,
	),
);
$ownership_preimage = $ownership_upstream;
$ownership_payload  = array(
	'media_tracks' => array(
		array(
			'id'             => 801,
			'entity_type'    => 'course',
			'entity_id'      => 9,
			'role'           => 'main',
			'timeline_group' => 'original',
			'sources'        => array(
				array(
					'id'                 => 701,
					'library_version_id' => 901,
				),
			),
		),
	),
);
try {
	$ownership_result = $apply_media->invoke( $service, 9, 18, $ownership_payload, $localization_entities, array( 77 => true ), $ownership_upstream, array( 77 ) );
	projection_assert( ! is_wp_error( $ownership_result ) && 1 === count( $ownership_db->version_inserts ), 'An owned projection emits exactly one version from its admitted upstream source.' );
	$ownership_emission = $ownership_db->version_inserts[0];
	projection_assert( 0 === $ownership_emission['provider_managed'] && 901 === $ownership_emission['source_version_id'] && 'youtube' === $ownership_emission['source_type'] && 'retained-video' === $ownership_emission['source_value'] && 77 === $ownership_emission['item_id'], 'Projected versions retain upstream identity without claiming provider ownership.' );
	projection_assert( str_repeat( 'c', 64 ) === $ownership_emission['source_hash'], 'A missing track hash inherits the canonical upstream provider identity hash.' );
	foreach ( array( null, '', str_repeat( 'd', 64 ), 'malformed-retained-hash' ) as $track_hash ) {
		$ownership_payload['media_tracks'][0]['source_hash'] = $track_hash;
		$hash_result = $apply_media->invoke( $service, 9, 18, $ownership_payload, $localization_entities, array( 77 => true ), $ownership_upstream, array( 77 ) );
		$hash_emission = $ownership_db->version_inserts[ count( $ownership_db->version_inserts ) - 1 ];
		projection_assert( ! is_wp_error( $hash_result ) && str_repeat( 'c', 64 ) === $hash_emission['source_hash'], 'Every main-track projection retains the admitted Library file hash even when the track hash describes a different translation basis.' );
	}
	projection_assert( $ownership_preimage === $ownership_upstream, 'Projection construction must preserve the provider-owned upstream record.' );
} finally {
	$GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the fixture's existing database host.
}
// WordPress returns an empty array, not null, when get_results() fails. The
// retained last_error must therefore be checked on every changed result read.
$db->stage = [ 'id'=>17, 'lms_course_id'=>9, 'lms_revision_id'=>17, 'projection_state'=>'staged', 'payload'=>$caption_json, 'checksum'=>hash('sha256',$caption_json) ];
$db->versions = [
    101=>[ 'id'=>101, 'item_id'=>70, 'source_type'=>'youtube', 'source_value'=>'video-main', 'version_role'=>'main', 'timeline_group'=>'original', 'readiness_status'=>'ready' ],
    102=>[ 'id'=>102, 'item_id'=>70, 'source_type'=>'youtube', 'source_value'=>'video-dub', 'version_role'=>'dub', 'timeline_group'=>'original', 'readiness_status'=>'ready' ],
    202=>[ 'id'=>202, 'item_id'=>70, 'source_type'=>'local_file', 'source_value'=>'captions-pl-copy.vtt', 'version_role'=>'subtitle', 'language_code'=>'pl', 'timeline_group'=>'original', 'readiness_status'=>'ready' ],
];
$db->fail_read('SELECT * FROM `wp_free_library_item_versions` WHERE id IN', 'forced version result read failure');
$version_read_failure = $worker->get_staged_caption_requirements(9,17);
projection_assert(is_wp_error($version_read_failure), 'A failed empty-array version read must stop the caption requirement view before any success result.');
$db->clear_read_failures();
$db->bindings = [];
$db->sagas = [];
$db->fail_read('INNER JOIN wp_free_library_youtube_caption_sagas owner', 'forced removal result read failure');
$removal_read_failure = $worker->get_staged_caption_requirements(9,17);
projection_assert(is_wp_error($removal_read_failure), 'A failed empty-array managed-removal read must stop the caption requirement view before provider work.');
$db->clear_read_failures();

// A failed logical predecessor lookup must stop before provider upload or saga
// insertion, preserving the identity needed for safe replacement.
$prepare_saga = $reflection->getMethod('prepare_caption_saga');
$db->sagas = [];
$db->bindings = [];
$predecessor_requirement = [
    'requirement_key'=>'101:202', 'operation_type'=>'upsert', 'item_id'=>70,
    'youtube_video_version_id'=>101, 'youtube_video_id'=>'video-main', 'subtitle_version_id'=>202,
    'timeline_group'=>'original', 'language_code'=>'pl', 'youtube_code'=>'pl', 'source_hash'=>$source_hash,
    'candidate_name'=>'candidate-predecessor-failure', 'candidate_generation'=>1,
];
$upload_count = count(array_filter($youtube->calls,function($call){return'upload'===($call['op']??'');}));
$db->fail_read('FROM wp_free_library_youtube_caption_bindings b', 'forced predecessor lookup failure');
$predecessor_read_failure = $prepare_saga->invoke($worker,12,16,$predecessor_requirement);
projection_assert(is_wp_error($predecessor_read_failure) && [] === $db->sagas && $upload_count === count(array_filter($youtube->calls,function($call){return'upload'===($call['op']??'');})), 'A failed predecessor lookup must stop before provider upload or saga intent creation.');
$db->clear_read_failures();


$normalize = $reflection->getMethod( 'normalize_payload' );
$json = json_encode( $valid, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
$normalized = $normalize->invoke( $service, $json, hash('sha256', $json) );
projection_assert( !is_wp_error($normalized) && hash('sha256', $json) === $normalized['checksum'], 'Exact immutable JSON checksums must round-trip.' );
$error = $normalize->invoke( $service, $json, str_repeat('b', 64) );
projection_assert( is_wp_error($error) && 'library_projection_checksum_mismatch' === $error->get_error_code(), 'Checksum mismatches must fail closed.' );

$transaction = $reflection->getMethod( 'require_caller_transaction' );
$no_transaction = $reflection->getMethod( 'require_no_caller_transaction' );
$transaction_required = [
    'code' => 'library_projection_transaction_required',
    'message' => "Promotion must run inside the LMS publisher's existing database transaction.",
];
$provider_transaction_forbidden = [
    'code' => 'library_projection_provider_transaction_forbidden',
    'message' => 'YouTube provider calls must run outside the publication database transaction.',
];
$transaction_check_failed = [
    'code' => 'library_projection_transaction_check_failed',
    'message' => 'Could not verify the caller transaction.',
];
projection_assert_guard_outcome( $transaction, $service, $GLOBALS['wpdb'], 0, false, '', $transaction_required, 2, 1, 'Idle caller-transaction guard' );
projection_assert_guard_outcome( $transaction, $service, $GLOBALS['wpdb'], 1, true, '', true, 2, 0, 'Active caller-transaction guard' );
projection_assert_guard_outcome( $no_transaction, $service, $GLOBALS['wpdb'], 0, true, '', true, 2, 1, 'Idle provider-transaction guard' );
projection_assert_guard_outcome( $no_transaction, $service, $GLOBALS['wpdb'], 1, false, '', $provider_transaction_forbidden, 2, 0, 'Active provider-transaction guard' );
foreach ( [ 'false', 'throw' ] as $probe_fault ) {
    projection_assert_guard_outcome( $transaction, $service, $GLOBALS['wpdb'], 1, true, $probe_fault, $transaction_check_failed, 1, 0, 'Unknown caller-transaction guard (' . $probe_fault . ')' );
    projection_assert_guard_outcome( $no_transaction, $service, $GLOBALS['wpdb'], 0, false, $probe_fault, $transaction_check_failed, 1, 0, 'Unknown provider-transaction guard (' . $probe_fault . ')' );
}

$db = $GLOBALS['wpdb'];
$items_table = 'wp_free_library_items';
$identity_payload = $valid;
$identity_payload['course']['library_sync_mode'] = 'linked';
$identity_payload['course']['library_item_id'] = 8101;
$identity_json = json_encode( $identity_payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
$db->items = [ 8101 => [ 'id' => 8101, 'lms_mode' => 0, 'extra_data' => json_encode( [ 'lms_course_id' => 9, 'lms_sync_mode' => 'linked' ] ) ] ];
$db->in_transaction = 0;
$db->errors_suppressed = false;
$db->query_log = [];
$public_identity_validation = $service->validate_projection( 9, $identity_payload );
$public_identity_reads = array_values( array_filter( $db->query_log, function( $entry ) use ( $items_table ) {
    return 'get_col' === ( $entry['operation'] ?? '' ) && false !== strpos( $entry['sql'] ?? '', 'SELECT id FROM `' . $items_table . '`' );
} ) );
projection_assert( true === $public_identity_validation && 1 === count( $public_identity_reads ), 'Public validation must discover its linked Library identity through the real read path.' );
projection_assert( false === strpos( $public_identity_reads[0]['sql'], 'FOR UPDATE' ) && 0 === projection_persistent_write_count( $db->query_log ) && projection_log_has_no_transaction_or_advisory_commands( $db->query_log ) && 0 === $db->in_transaction && false === $db->errors_suppressed, 'Public validation must remain read-only, lock-free and outside transaction ownership.' );
projection_assert( false === strpos( implode( "\n", array_column( $db->query_log, 'sql' ) ), 'FOR UPDATE' ), 'Public validation must not add row locks to any read.' );

$db->query_log = [];
$stage_writes_before = projection_persistent_write_count( $db->query_log );
$identity_stage = $service->stage_projection( 9, 8391, $identity_payload );
$stage_writes_after = projection_persistent_write_count( $db->query_log );
$stage_identity_reads = array_values( array_filter( $db->query_log, function( $entry ) use ( $items_table ) {
	return 'query' === ( $entry['operation'] ?? '' ) && false !== strpos( $entry['sql'] ?? '', 'SELECT id FROM `' . $items_table . '`' );
} ) );
$stage_inserts = array_values( array_filter( $db->query_log, function( $entry ) { return 'insert' === ( $entry['operation'] ?? '' ); } ) );
projection_assert( ! is_wp_error( $identity_stage ) && 1 === count( $stage_identity_reads ) && 1 === count( $stage_inserts ), 'Staging retains referenced identities before its one immutable insert.' );
projection_assert( str_contains( $stage_identity_reads[0]['sql'], 'FOR UPDATE' ) && 1 === $stage_writes_after - $stage_writes_before && 0 === $db->in_transaction && false === $db->errors_suppressed, 'Owned staging locks current references, commits its short transaction and restores suppression.' );

$db->stage = [
    'id' => 8392,
    'lms_course_id' => 9,
    'lms_revision_id' => 8392,
    'expected_active_revision_id' => 0,
    'projection_state' => 'staged',
    'payload' => $identity_json,
    'checksum' => hash( 'sha256', $identity_json ),
    'result_map' => null,
];
$db->query_log = [];
$db->in_transaction = 1;
$db->errors_suppressed = true;
$db->next_get_col_result_enabled = true;
$db->next_get_col_result = [];
$missing_identity = $service->promote_projection( 9, 8392 );
$missing_identity_reads = array_values( array_filter( $db->query_log, function( $entry ) use ( $items_table ) {
	return 'query' === ( $entry['operation'] ?? '' ) && false !== strpos( $entry['sql'] ?? '', 'SELECT id FROM `' . $items_table . '`' );
} ) );
projection_assert( is_wp_error( $missing_identity ) && 'library_projection_item_missing' === $missing_identity->get_error_code() && 409 === (int) ( $missing_identity->get_error_data()['status'] ?? 0 ) && 'Referenced Library item 8101 does not exist.' === $missing_identity->get_error_message(), 'A stale identity discovery must retain the established missing-item conflict.' );
projection_assert( 1 === count( $missing_identity_reads ) && false !== strpos( $missing_identity_reads[0]['sql'], 'ORDER BY id ASC FOR UPDATE' ) && 'staged' === $db->stage['projection_state'], 'Promotion must lock identities in sorted order and stop before changing its staged row when one is absent.' );
projection_assert( 0 === projection_persistent_write_count( $db->query_log ) && projection_log_has_no_transaction_or_advisory_commands( $db->query_log ) && 1 === $db->in_transaction && true === $db->errors_suppressed, 'A stale missing identity must not write, end caller work or alter suppression state.' );

$db->items[8101]['lms_mode'] = 1;
$db->items[8101]['extra_data'] = json_encode( [ 'lms_course_id' => 9, 'lms_sync_mode' => 'owned' ] );
$db->stage = [
    'id' => 8393,
    'lms_course_id' => 9,
    'lms_revision_id' => 8393,
    'expected_active_revision_id' => 0,
    'projection_state' => 'staged',
    'payload' => $identity_json,
    'checksum' => hash( 'sha256', $identity_json ),
    'result_map' => null,
];
$db->query_log = [];
$db->in_transaction = 1;
$db->errors_suppressed = false;
$owned_root_promotion = $service->promote_projection( 9, 8393 );
$locked_root_reads = array_values( array_filter( $db->query_log, function( $entry ) use ( $items_table ) {
	return 'query' === ( $entry['operation'] ?? '' ) && false !== strpos( $entry['sql'] ?? '', 'SELECT id, lms_mode, extra_data FROM `' . $items_table . '` WHERE id = 8101 FOR UPDATE' );
} ) );
projection_assert( is_wp_error( $owned_root_promotion ) && 'library_projection_root_mode_transition' === $owned_root_promotion->get_error_code() && 409 === (int) ( $owned_root_promotion->get_error_data()['status'] ?? 0 ), 'Promotion must keep the established refusal when a linked root has become LMS-owned.' );
projection_assert( 'Library item 8101 is an LMS-owned projection and cannot become a linked course root implicitly.' === $owned_root_promotion->get_error_message() && [ 'status' => 409, 'library_item_id' => 8101 ] === $owned_root_promotion->get_error_data() && 1 === count( $locked_root_reads ), 'The linked-root refusal must preserve its public error and lock the canonical root identity.' );
projection_assert( 'staged' === $db->stage['projection_state'] && 0 === projection_persistent_write_count( $db->query_log ) && projection_log_has_no_transaction_or_advisory_commands( $db->query_log ) && 1 === $db->in_transaction && false === $db->errors_suppressed, 'The linked-root refusal must leave the stage, caller transaction and suppression state unchanged.' );

$existing_ids = $reflection->getMethod( 'existing_ids' );
$db->items = [ 8101 => [ 'id' => 8101 ], 8102 => [ 'id' => 8102 ] ];
$db->in_transaction = 1;
$db->errors_suppressed = true;
$db->query_log = [];
$empty_ids = $existing_ids->invoke( $service, $items_table, [], false );
projection_assert( [] === $empty_ids && [] === $db->query_log && 1 === $db->in_transaction && true === $db->errors_suppressed, 'An empty normalized identity set must remain a no-query success and preserve caller state.' );

$db->items = [ 8102 => [ 'id' => 8102 ] ];
$db->query_log = [];
$partial_ids = $existing_ids->invoke( $service, $items_table, [ 8102, 8101, 8102 ], false );
projection_assert( [ 8102 => true ] === $partial_ids && 1 === count( $db->query_log ) && 'get_col' === ( $db->query_log[0]['operation'] ?? '' ), 'A partial canonical identity list must retain the real missing-item decision for its caller.' );
projection_assert( "SELECT id FROM `wp_free_library_items` WHERE id IN (8101,8102)" === $db->query_log[0]['sql'] && 0 === projection_persistent_write_count( $db->query_log ) && 1 === $db->in_transaction && true === $db->errors_suppressed, 'Unlocked identity discovery must sort and deduplicate requested IDs without writing or changing caller state.' );

$db->next_get_col_result_enabled = true;
$db->next_get_col_result = [];
$db->query_log = [];
$empty_found_ids = $existing_ids->invoke( $service, $items_table, [ 8101, 8102 ], false );
projection_assert( [] === $empty_found_ids && 1 === count( $db->query_log ) && 'get_col' === ( $db->query_log[0]['operation'] ?? '' ) && 0 === projection_persistent_write_count( $db->query_log ) && 1 === $db->in_transaction && true === $db->errors_suppressed, 'A genuine empty identity read must remain a clean absence result rather than a read failure.' );

$db->items = [ 8101 => [ 'id' => 8101 ], 8102 => [ 'id' => 8102 ] ];
$db->next_get_col_result_enabled = true;
$db->next_get_col_result = [ '8101', '8102' ];
$db->query_log = [];
$healthy_ids = $existing_ids->invoke( $service, $items_table, [ 8102, 8101, 8102 ], false );
projection_assert( [ 8101 => true, 8102 => true ] === $healthy_ids && 1 === count( $db->query_log ) && 'get_col' === ( $db->query_log[0]['operation'] ?? '' ) && "SELECT id FROM `wp_free_library_items` WHERE id IN (8101,8102)" === $db->query_log[0]['sql'] && projection_log_has_no_transaction_or_advisory_commands( $db->query_log ), 'Positive canonical decimal strings must normalize to the exact requested set through one sorted read.' );
projection_assert( 1 === $db->in_transaction && true === $db->errors_suppressed && 0 === projection_persistent_write_count( $db->query_log ), 'A healthy identity read must preserve caller state and perform no persistent writes.' );
$db->query_log = [];
$locked_ids = $existing_ids->invoke( $service, $items_table, [ 8102, 8101 ], true );
projection_assert(
	array(
		8101 => true,
		8102 => true,
	) === $locked_ids && 1 === count( $db->query_log ) && 'query' === ( $db->query_log[0]['operation'] ?? '' ) && 'SELECT id FROM `wp_free_library_items` WHERE id IN (8101,8102) ORDER BY id ASC FOR UPDATE' === $db->query_log[0]['sql'] && projection_log_has_no_transaction_or_advisory_commands( $db->query_log ),
	'Locked identity discovery must sort IDs and use one ordered FOR UPDATE read.'
);
projection_assert( 1 === $db->in_transaction && true === $db->errors_suppressed && 0 === projection_persistent_write_count( $db->query_log ), 'Successful identity reads must preserve caller transaction and suppression state without writes.' );

foreach ( [ '8101', 8101, [ '08101' ], [ 0 ], [ -1 ], [ true ], [ 8101.0 ], [ null ], [ new stdClass() ], [ 8101, 8101 ], [ 8103 ], [ 'id' => 8101 ] ] as $invalid_rows ) {
    projection_assert_existing_ids_failure( $existing_ids, $service, $db, $items_table, [ 8101, 8102 ], '', true, $invalid_rows, 'Malformed identity result ' . json_encode( $invalid_rows ) );
}
foreach ( [ 'false', 'null', 'throw' ] as $read_fault ) {
    projection_assert_existing_ids_failure( $existing_ids, $service, $db, $items_table, [ 8101, 8102 ], $read_fault, false, null, 'Identity read ' . $read_fault . ' failure' );
}
$db->fail_read( 'SELECT id FROM `wp_free_library_items`', 'private fixture read diagnostic' );
projection_assert_existing_ids_failure( $existing_ids, $service, $db, $items_table, [ 8101, 8102 ], '', false, null, 'Identity read with a database diagnostic' );
$db->clear_read_failures();


// One finite staging matrix covers owned and borrowed scopes with native facts.
$stage_payload                                   = $valid;
$stage_payload['course']['library_sync_mode']    = 'linked';
$stage_payload['course']['library_item_id']      = 8101;
$stage_payload['syllabus'][0]['library_item_id'] = 8102;
$stage_payload['media_tracks']                   = array(
	array(
		'id'               => 101,
		'entity_type'      => 'course',
		'entity_id'        => 9,
		'role'             => 'main',
		'readiness_status' => 'ready',
		'language_code'    => 'en',
		'timeline_group'   => 'original',
		'sources'          => array(
			array(
				'provider'           => 'youtube',
				'library_version_id' => 101,
				'readiness_status'   => 'ready',
			),
		),
	),
);
$stage_seed                                      = function ( $borrowed = false, $suppressed = false ) {
	$db    = $GLOBALS['wpdb'];
	$fresh = new FL_Projection_Test_DB();
	foreach ( get_object_vars( $fresh ) as $field => $value ) {
		$db->$field = $value; }
	$db->items             = array(
		8101 => array(
			'id'         => 8101,
			'lms_mode'   => 0,
			'extra_data' => null,
		),
		8102 => array(
			'id'         => 8102,
			'lms_mode'   => 1,
			'extra_data' => null,
		),
		9999 => array(
			'id'               => 9999,
			'operator_pending' => true,
		),
	);
	$db->versions          = array(
		101 => array(
			'id'               => 101,
			'source_type'      => 'youtube',
			'version_role'     => 'main',
			'readiness_status' => 'ready',
		),
	);
	$db->in_transaction    = $borrowed ? 1 : 0;
	$db->errors_suppressed = $suppressed;
	return $db;
};
$stage_checks                                    = 0;
$stage_check                                     = function ( $condition, $message ) use ( &$stage_checks ) {
	++$stage_checks;
	projection_assert( $condition, $message );
};
$controls                                        = function ( $db ) {
	return array_values( array_filter( array_column( $db->query_log, 'sql' ), fn( $sql ) => preg_match( '/^(?:START|COMMIT|ROLLBACK)\b/', $sql ) ) );
};
foreach ( array( false, true ) as $borrowed ) {
	foreach ( array( false, true ) as $suppressed ) {
		$db     = $stage_seed( $borrowed, $suppressed );
		$result = $service->stage_projection( 9, 9001, $stage_payload );
		$stage_check( ! is_wp_error( $result ) && 9001 === $result['lms_revision_id'], 'Healthy owned/borrowed staging returns the exact persisted stage.' );
		$stage_check( ( $borrowed ? 1 : 0 ) === $db->in_transaction && $db->errors_suppressed === $suppressed && true === $db->items[9999]['operator_pending'], 'Staging preserves the caller pending sentinel and original suppression.' );
		$stage_check( $borrowed ? array() === $controls( $db ) : 2 === count( $controls( $db ) ), 'Only an owned stage starts and commits its short scope.' );
		$writes = projection_persistent_write_count( $db->query_log );
		$first  = $db->stage;
		$result = $service->stage_projection( 9, 9001, $stage_payload );
		$stage_check( ! is_wp_error( $result ) && $first === $db->stage && projection_persistent_write_count( $db->query_log ) === $writes, 'Exact retry revalidates current references and reuses the same immutable stage.' );
		$locked = array_values( array_filter( array_column( $db->query_log, 'sql' ), fn( $sql ) => str_contains( $sql, 'FOR UPDATE' ) ) );
		$stage_check( str_contains( $locked[0], 'id IN (8101,8102)' ) && str_contains( $locked[2], 'item_versions' ), 'Current item identities precede retained versions in sorted order.' );
	}
	foreach ( array( 'item', 'version' ) as $missing ) {
		$db                    = $stage_seed( $borrowed );
		$db->snapshot_items    = $db->items;
		$db->snapshot_versions = $db->versions;
		if ( 'item' === $missing ) {
			unset( $db->items[8102] );
		} else {
			unset( $db->versions[101] ); }
		$stage_check( true === $service->validate_projection( 9, $stage_payload ), 'Public snapshot validation remains independent and lock-free.' );
		$db->query_log = array();
		$result        = $service->stage_projection( 9, 9001, $stage_payload );
		$stage_check( is_wp_error( $result ) && 'library_projection_' . $missing . '_missing' === $result->get_error_code() && null === $db->stage, 'Staging refuses a disappeared current reference even when its public snapshot still exists.' );
		$stage_check( $borrowed ? array() === $controls( $db ) : 2 === count( $controls( $db ) ), 'Reference refusal rolls back only owned scope.' );
	}
	$db                                    = $stage_seed( $borrowed );
	$db->versions[101]['readiness_status'] = 'draft';
	$result                                = $service->stage_projection( 9, 9001, $stage_payload );
	$stage_check( is_wp_error( $result ) && 'library_projection_version_not_ready' === $result->get_error_code() && null === $db->stage, 'Staging revalidates current version readiness before insert.' );

	foreach ( array( 'engine', 'item_read', 'root_read', 'version_read', 'stage_read', 'insert' ) as $label ) {
		foreach ( array( false, 0, true, 1.0, null, 'error', 'throw' ) as $fault ) {
			if ( 'stage_read' === $label && 0 === $fault ) {
				continue; }
			$db                   = $stage_seed( $borrowed, true );
			$db->faults[ $label ] = array( $fault );
			$result               = $service->stage_projection( 9, 9001, $stage_payload );
			$stage_check( is_wp_error( $result ) && ( 0 === $fault && 'insert' !== $label ? in_array( $result->get_error_data()['status'] ?? null, array( 409, 503 ), true ) : 500 === ( $result->get_error_data()['status'] ?? null ) ), 'Native count/diagnostic/exception refusal: ' . $label . ':' . get_debug_type( $fault ) );
			$stage_check( true === $db->errors_suppressed && ( $borrowed ? 1 : 0 ) === $db->in_transaction && ( ! $borrowed || array() === $controls( $db ) ), 'Native failure preserves suppression and borrowed ownership.' );
			$stage_check( $borrowed || null === $db->stage, 'Owned failures restore the exact preinsert stage snapshot.' );
		}
	}
	foreach ( array( 'engine', 'item_read', 'root_read', 'version_read', 'stage_read' ) as $label ) {
		foreach ( array( 'count', 'associative', 'array_row', 'subclass', 'extra', 'identity', 'duplicate' ) as $shape ) {
			$db = $stage_seed( $borrowed );
			if ( 'stage_read' === $label ) {
				$service->stage_projection( 9, 9001, $stage_payload );
				$db->query_log = array();
			}
			$db->faults[ $label ] = array(
				function ( $db, $normal ) use ( $shape ) {
					$count = $normal();
					if ( 'count' === $shape ) {
						return $count + 1; }
					if ( 'associative' === $shape ) {
						$db->last_result = array( 1 => $db->last_result[0] ); }
					if ( 'array_row' === $shape ) {
						$db->last_result[0] = (array) $db->last_result[0]; }
					if ( 'subclass' === $shape ) {
						$row = new class() extends stdClass {};
						foreach ( get_object_vars( $db->last_result[0] ) as $key => $value ) {
							$row->$key = $value;
						} $db->last_result[0] = $row; }
					if ( 'extra' === $shape ) {
						$db->last_result[] = (object) array( 'id' => 8888 );
						++$count; }
					if ( 'identity' === $shape ) {
						$db->last_result[0]->id = '01';
						$db->last_result[0]->table_name = 'wrong_table'; }
					if ( 'duplicate' === $shape ) {
						$db->last_result[] = clone $db->last_result[0];
						++$count; }
					return $count;
				},
			);
			$result               = $service->stage_projection( 9, 9001, $stage_payload );
			$stage_check( is_wp_error( $result ) && 500 === ( $result->get_error_data()['status'] ?? null ), 'Native malformed envelope is refused: ' . $label . ':' . $shape );
		}
	}
	foreach ( array( 'item_read', 'root_read', 'version_read', 'stage_read', 'insert' ) as $label ) {
		foreach ( array( 'idle', 'unknown' ) as $loss ) {
			$db                   = $stage_seed( $borrowed );
			$db->faults[ $label ] = array(
				function ( $db, $normal ) use ( $loss ) {
					$count = $normal();
					if ( 'idle' === $loss ) {
						$db->in_transaction = 0;
					} else {
						$db->transaction_probe_fault = 'false'; }
					return $count;
				},
			);
			$result               = $service->stage_projection( 9, 9001, $stage_payload );
			$stage_check( is_wp_error( $result ) && 'library_projection_stage_transaction_failed' === $result->get_error_code() && 'unknown' === $result->get_error_data()['outcome'], 'Lost scope is refused without claiming rollback: ' . $label . ':' . $loss );
			$stage_check( ! preg_grep( '/^(?:COMMIT|ROLLBACK)\b/', $controls( $db ) ), 'Lost ownership never commits or rolls back a scope it cannot prove.' );
		}
	}
}
foreach ( array( 'start', 'commit', 'rollback' ) as $label ) {
	foreach ( array( false, true, 1, 'error', 'throw' ) as $fault ) {
		$db                   = $stage_seed();
		$db->faults[ $label ] = array( $fault );
		if ( 'rollback' === $label ) {
			$db->faults['insert'] = array( false ); }
		$result = $service->stage_projection( 9, 9001, $stage_payload );
		$stage_check( is_wp_error( $result ) && 'library_projection_stage_transaction_failed' === $result->get_error_code(), 'Owned control uncertainty uses the finite transaction error.' );
		$stage_check( 'start' === $label || 'unknown' === $result->get_error_data()['outcome'], 'COMMIT or ROLLBACK uncertainty never claims safe noncommit.' );
		$stage_check( false === $db->errors_suppressed, 'Owned control failures restore suppression.' );
	}
}
foreach ( array( false, true ) as $borrowed ) {
	$db                          = $stage_seed( $borrowed );
	$db->transaction_probe_fault = 'false';
	$result                      = $service->stage_projection( 9, 9001, $stage_payload );
	$stage_check( is_wp_error( $result ) && 'library_projection_transaction_check_failed' === $result->get_error_code() && null === $db->stage && array() === $controls( $db ) && ( $borrowed ? 1 : 0 ) === $db->in_transaction, 'Unknown initial admission refuses without transaction control or persistent writes.' );
	$db = $stage_seed( $borrowed );
	$service->stage_projection( 9, 9001, $stage_payload );
	$first                      = $db->stage;
	$changed                    = $stage_payload;
	$changed['course']['title'] = 'Different';
	$result                     = $service->stage_projection( 9, 9001, $changed );
	$stage_check( is_wp_error( $result ) && 'library_projection_revision_conflict' === $result->get_error_code() && $first === $db->stage, 'Immutable byte conflict retains the original stage.' );
	$result = $service->stage_projection( 9, 9001, $stage_payload, '', 9000 );
	$stage_check( is_wp_error( $result ) && 'library_projection_predecessor_conflict' === $result->get_error_code() && $first === $db->stage, 'Predecessor conflict retains the original stage.' );
	unset( $db->items[8102] );
	$result = $service->stage_projection( 9, 9001, $stage_payload );
	$stage_check( is_wp_error( $result ) && 'library_projection_item_missing' === $result->get_error_code(), 'Identical retry still revalidates every current reference.' );
}
foreach ( array( 'id', 'lms_course_id', 'lms_revision_id', 'expected_active_revision_id', 'root_item_id', 'projection_state', 'payload', 'checksum', 'date_created', 'date_validated', 'date_modified', 'date_promoted', 'result_map', 'error_code', 'error_message' ) as $field ) {
	$db = $stage_seed();
	$service->stage_projection( 9, 9001, $stage_payload );
	$db->faults['stage_read'] = array(
		function ( $db, $normal ) use ( $field ) {
			$count = $normal();
			$db->last_result[0]->$field = array();
			return $count;
		},
	);
	$result                   = $service->stage_projection( 9, 9001, $stage_payload );
	$stage_check( is_wp_error( $result ) && 'library_projection_stage_read_failed' === $result->get_error_code(), 'Formatter rejects malformed fixed stage field: ' . $field );
}
foreach ( array( 'id', 'root_item_id', 'date_promoted', 'projection_state', 'payload', 'checksum', 'date_created', 'result_map', 'error_code', 'error_message', 'expected_active_revision_id' ) as $field ) {
	$db                       = $stage_seed();
	$db->faults['stage_read'] = array(
		fn( $db, $normal ) => $normal(),
		function ( $db, $normal ) use ( $field ) {
			$count = $normal();
			$db->last_result[0]->$field = in_array( $field, array( 'id', 'root_item_id', 'expected_active_revision_id' ), true ) ? 5 : 'changed';
			return $count;
		},
	);
	$result                   = $service->stage_projection( 9, 9001, $stage_payload );
	$stage_check( is_wp_error( $result ) && 'library_projection_stage_read_failed' === $result->get_error_code() && null === $db->stage, 'Exact insert readback refuses immutable/default drift and rolls back: ' . $field );
}

foreach ( array( false, true ) as $borrowed ) {
	foreach ( array( 'entry', 'probe_restore', 'final_restore', 'ownership_restore' ) as $failure ) {
		$db = $stage_seed( $borrowed );
		if ( 'entry' === $failure ) {
			$db->faults['suppression'] = array( fn( $db, $normal ) => $normal(), fn( $db, $normal ) => $normal(), 'throw' );
		} elseif ( 'probe_restore' === $failure ) {
			$db->faults['suppression'] = array( fn( $db, $normal ) => $normal(), 'throw' );
		} else {
			$fault                     = function ( $db, $normal ) use ( $failure ) {
				$prior = $db->errors_suppressed;
				$normal();
				if ( null !== $db->stage && ( 'ownership_restore' === $failure || ! $db->errors_suppressed ) ) {
					$db->errors_suppressed = $prior;
					throw new RuntimeException( 'private suppression restoration fault' );
				}
				return $prior;
			};
			$db->faults['suppression'] = array_fill( 0, 100, $fault );
		}
		$result = $service->stage_projection( 9, 9001, $stage_payload );
		$stage_check( is_wp_error( $result ), 'Throwing suppression/probe lifecycle returns a finite failure: ' . $failure );
		$stage_check( ! $borrowed || array() === $controls( $db ), 'Suppression uncertainty never takes over borrowed transaction controls.' );
		if ( in_array( $failure, array( 'final_restore', 'ownership_restore' ), true ) ) {
			$stage_check( 'library_projection_stage_transaction_failed' === $result->get_error_code() && 'unknown' === $result->get_error_data()['outcome'], 'Restoration uncertainty after stage facts stays unknown.' );
		} else {
			$stage_check( null === $db->stage && array() === $controls( $db ), 'Entry refusal performs no stage write or transaction control.' );
		}
	}
	$db                      = $stage_seed( $borrowed );
	$db->faults['item_read'] = array(
		function ( $db, $normal ) {
			$count = $normal();
			$db->last_result[0]->extra = 'unrequested';
			return $count;
		},
	);
	$result                  = $service->stage_projection( 9, 9001, $stage_payload );
	$stage_check( is_wp_error( $result ) && 'library_projection_item_read_failed' === $result->get_error_code(), 'SELECT id admission rejects extra fields in the native identity row.' );
	$db                   = $stage_seed( $borrowed );
	$db->faults['engine'] = array(
		function ( $db, $normal ) {
			$count = $normal();
			$db->last_result[0]->engine = 'MyISAM';
			return $count;
		},
	);
	$result               = $service->stage_projection( 9, 9001, $stage_payload );
	$stage_check( is_wp_error( $result ) && 'library_projection_schema_read_failed' === $result->get_error_code(), 'Exact first-party engine admission refuses nontransactional tables before stage controls.' );
}
$db                   = $stage_seed();
$db->faults['commit'] = array(
	function ( $db, $normal ) {
		$normal();
		return false;
	},
);
$result               = $service->stage_projection( 9, 9001, $stage_payload );
$stage_check( is_wp_error( $result ) && 'unknown' === $result->get_error_data()['outcome'] && null !== $db->stage && 0 === $db->in_transaction, 'A real commit with lost acknowledgement retains the persisted stage and unknown completion.' );
$first  = $db->stage;
$result = $service->stage_projection( 9, 9001, $stage_payload );
$stage_check( ! is_wp_error( $result ) && $first === $db->stage && 1 === count( array_filter( $db->query_log, fn( $entry ) => 'insert' === $entry['operation'] ) ), 'Retry after lost COMMIT response proves the unique row without inserting again.' );
$stage_check( array() === $db->bindings && array() === $db->sagas, 'Staging has no caption/provider graph effects.' );

// Current lookup and retirement admit only exact explicit projection tuples.
$projection_items   = new ReflectionMethod( $service, 'projection_items' );
$resolve_owned      = new ReflectionMethod( $service, 'resolve_owned_item_id' );
$upsert_owned       = new ReflectionMethod( $service, 'upsert_owned_item' );
$archive_owned      = new ReflectionMethod( $service, 'archive_removed_owned_items' );
$identity_marker    = array(
	'lms_course_id'   => 9,
	'lms_sync_mode'   => 'owned',
	'lms_entity_type' => 'syllabus',
	'lms_entity_id'   => 21,
	'lms_source_id'   => 21,
);
$identity_row       = array(
	'id'               => 650,
	'parent_id'        => 99,
	'lms_mode'         => 1,
	'extra_data'       => wp_json_encode( $identity_marker ),
	'youtube_id'       => null,
	'author_id'        => 0,
	'content_revision' => 1,
);
$db                 = new FL_Projection_Test_DB();
$GLOBALS['wpdb']    = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- One disposable current-item fixture.
$db->in_transaction = 1;
$db->items[650]     = $identity_row;
$current            = $projection_items->invoke( $service, 9 );
projection_assert( array( 'syllabus:21' => 650 ) === $current['keys'] && 1 === $current['rows'][650]['lms_mode'], 'Canonical explicit identity is retained by the faithful current-row SELECT.' );
projection_assert( 650 === $resolve_owned->invoke( $service, 9, 'syllabus', 21, 0, $current ), 'Canonical lookup resolves the exact owned entity.' );
$db->items[651]     = array_merge( $identity_row, array( 'id' => 651 ) );
$duplicate_identity = $projection_items->invoke( $service, 9 );
projection_assert( is_wp_error( $duplicate_identity ) && 'library_projection_item_ownership_conflict' === $duplicate_identity->get_error_code(), 'Duplicate canonical identities refuse instead of selecting the last row.' );
unset( $db->items[651] );

foreach ( array( 'lms_mode', 'lms_sync_mode', 'lms_entity_type', 'lms_entity_id', 'lms_source_id' ) as $missing ) {
	$row    = $identity_row;
	$marker = $identity_marker;
	if ( 'lms_mode' === $missing ) {
		unset( $row['lms_mode'] );
	} else {
		unset( $marker[ $missing ] );
		$row['extra_data'] = wp_json_encode( $marker );
	}
	$db->items     = array( 650 => $row );
	$db->query_log = array();
	$current       = $projection_items->invoke( $service, 9 );
	projection_assert( array() === $current['keys'] && array() === $current['rows'] && 0 === $resolve_owned->invoke( $service, 9, 'syllabus', 21, 0, $current ), 'Missing ' . $missing . ' never supplies inferred current identity.' );
	projection_assert( true === $archive_owned->invoke( $service, 9, 10, $current, array(), 99 ) && array( 650 => $row ) === $db->items && 0 === projection_persistent_write_count( $db->query_log ), 'Missing ' . $missing . ' is retained without archival.' );
}

$partial_root = array(
	'lms_course_id' => 9,
	'lms_sync_mode' => 'owned',
);
$db->items    = array(
	650 => array_merge(
		$identity_row,
		array(
			'parent_id'  => 0,
			'extra_data' => wp_json_encode( $partial_root ),
		)
	),
);
$current      = $projection_items->invoke( $service, 9 );
projection_assert( array() === $current['keys'] && 650 === $resolve_owned->invoke( $service, 9, 'course', 9, 650, $current ), 'An explicitly owned migration root may omit optional identity keys only through its explicit pointer.' );
$root_as_child = $resolve_owned->invoke( $service, 9, 'syllabus', 9, 650, $current );
projection_assert( is_wp_error( $root_as_child ) && 'library_projection_item_ownership_conflict' === $root_as_child->get_error_code(), 'An explicit partial course root cannot be reused as a syllabus child.' );
$partial_source_root                  = $partial_root;
$partial_source_root['lms_source_id'] = 9;
$db->items[650]['extra_data']         = wp_json_encode( $partial_source_root );
$current                              = $projection_items->invoke( $service, 9 );
projection_assert( array() === $current['keys'] && 650 === $resolve_owned->invoke( $service, 9, 'course', 9, 650, $current ), 'A source equal to the course never infers lookup type or entity identity, while remaining compatible with an explicit partial-root pointer.' );
$partial_upsert = $upsert_owned->invoke( $service, 650, 0, 0, 'course', 9, 9, 10, array( 'title' => 'Migration root' ), array( 'slug' => 'fixture' ), 'course' );
projection_assert( 650 === $partial_upsert && 9 === json_decode( $db->items[650]['extra_data'], true )['lms_source_id'], 'The locked partial course-root update writes the complete canonical identity.' );
$complete_root = json_decode( $db->items[650]['extra_data'], true );
$root_as_child = $resolve_owned->invoke( $service, 9, 'syllabus', 9, 650, array( 'keys' => array() ) );
projection_assert( is_wp_error( $root_as_child ) && 'library_projection_item_ownership_conflict' === $root_as_child->get_error_code(), 'A complete course root cannot be silently reused as a syllabus child either.' );

foreach ( array(
	array( 'lms_entity_type', 'syllabus' ),
	array( 'lms_entity_type', ' Course ' ),
	array( 'lms_entity_id', 21 ),
	array( 'lms_entity_id', true ),
	array( 'lms_entity_id', 9.0 ),
	array( 'lms_entity_id', '9junk' ),
	array( 'lms_source_id', 21 ),
	array( 'lms_source_id', null ),
	array( 'lms_source_id', '09' ),
) as $contradiction ) {
	$marker                      = $partial_root;
	$marker[ $contradiction[0] ] = $contradiction[1];
	$db->items[650]              = array_merge( $identity_row, array( 'extra_data' => wp_json_encode( $marker, JSON_PRESERVE_ZERO_FRACTION ) ) );
	$result                      = $resolve_owned->invoke( $service, 9, 'course', 9, 650, array( 'keys' => array() ) );
	projection_assert( is_wp_error( $result ) && 'library_projection_item_ownership_conflict' === $result->get_error_code(), 'A present contradictory or malformed root identity field refuses.' );
}

foreach ( array(
	array( 'lms_sync_mode', 'linked', 'library_projection_link_ownership_conflict' ),
	array( 'lms_course_id', 10, 'library_projection_item_owned_elsewhere' ),
	array( 'lms_sync_mode', 'unknown', 'library_projection_item_ownership_conflict' ),
	array( 'lms_sync_mode', null, 'library_projection_item_ownership_conflict' ),
	array( 'lms_entity_type', 'attachment', 'library_projection_item_ownership_conflict' ),
	array( 'lms_entity_id', true, 'library_projection_item_ownership_conflict' ),
	array( 'lms_entity_id', 21.0, 'library_projection_item_ownership_conflict' ),
	array( 'lms_source_id', '21junk', 'library_projection_item_ownership_conflict' ),
) as $changed_owner ) {
	$db->items[650] = $identity_row;
	projection_assert( 650 === $resolve_owned->invoke( $service, 9, 'syllabus', 21, 650, array( 'keys' => array() ) ), 'The original explicit pointer resolves before the locked-owner race.' );
	$marker                       = $identity_marker;
	$marker[ $changed_owner[0] ]  = $changed_owner[1];
	$db->items[650]['extra_data'] = wp_json_encode( $marker, JSON_PRESERVE_ZERO_FRACTION );
	$before                       = $db->items;
	$db->query_log                = array();
	$current                      = $projection_items->invoke( $service, 9 );
	projection_assert( ! isset( $current['keys']['syllabus:21'] ), 'Changed linked, foreign, ambiguous or incompatible identity cannot supply the requested canonical lookup.' );
	$result = $resolve_owned->invoke( $service, 9, 'syllabus', 21, 650, array( 'keys' => array() ) );
	projection_assert( is_wp_error( $result ) && $changed_owner[2] === $result->get_error_code(), 'Explicit identity refusal preserves the finite ownership conflict.' );
	$result = $upsert_owned->invoke( $service, 650, 99, 0, 'session', 9, 21, 10, array( 'title' => 'Refused' ), array( 'slug' => 'fixture' ) );
	projection_assert( is_wp_error( $result ) && $changed_owner[2] === $result->get_error_code() && $before === $db->items && 0 === projection_persistent_write_count( $db->query_log ), 'A changed locked owner refuses before item, alias or type writes.' );
}

foreach ( array( 'missing', 'read_failed', 'extra_data', 'parent_id', 'lms_mode', 'owner' ) as $drift ) {
	$db->items     = array( 650 => $identity_row );
	$current       = $projection_items->invoke( $service, 9 );
	$db->query_log = array();
	if ( 'missing' === $drift ) {
		unset( $db->items[650] );
	} elseif ( 'read_failed' === $drift ) {
		$db->fail_read( 'FOR UPDATE' );
	} elseif ( 'extra_data' === $drift ) {
		$db->items[650]['extra_data'] .= ' ';
	} elseif ( 'parent_id' === $drift ) {
		$db->items[650]['parent_id'] = 98;
	} elseif ( 'lms_mode' === $drift ) {
		$db->items[650]['lms_mode'] = 0;
	} else {
		$db->items[650]['extra_data'] = wp_json_encode( array_merge( $identity_marker, array( 'lms_course_id' => 10 ) ) );
	}
	$before = $db->items;
	$result = $archive_owned->invoke( $service, 9, 10, $current, array(), 99 );
	projection_assert( is_wp_error( $result ) && $before === $db->items && 0 === projection_persistent_write_count( $db->query_log ) && 1 === $db->in_transaction, 'Archival ' . $drift . ' refuses without DML or caller transaction controls.' );
	$db->clear_read_failures();
}
$db->items                   = array( 650 => $identity_row );
$current                     = $projection_items->invoke( $service, 9 );
$db->items[650]['id']        = '650';
$db->items[650]['parent_id'] = '99';
$db->items[650]['lms_mode']  = '1';
$result                      = $archive_owned->invoke( $service, 9, 10, $current, array(), 99 );
projection_assert( true === $result && 'draft' === $db->items[650]['status'] && 10 === json_decode( $db->items[650]['extra_data'], true )['lms_projection_detached_revision'], 'Canonical archival accepts equivalent database numeric representations and retains recoverable markers.' );

$replace_links = new ReflectionMethod( $service, 'replace_linked_relations' );
$db->items     = array(
	78 => array(
		'id'         => 78,
		'parent_id'  => 650,
		'lms_mode'   => 1,
		'extra_data' => wp_json_encode(
			array(
				'lms_course_id' => 9,
				'lms_sync_mode' => 'linked',
			)
		),
	),
);
$before        = $db->items;
$db->query_log = array();
$result        = $replace_links->invoke(
	$service,
	array( 650 ),
	array(
		array(
			'parent_item_id' => 650,
			'child_item_id'  => 78,
			'menu_order'     => 2,
		),
	)
);
$link_inserts  = $db->item_relations;
projection_assert( true === $result && $before === $db->items && 1 === count( $link_inserts ) && 'lms_linked' === $link_inserts[0]['relation_type'], 'Canonical linked membership uses relation replacement without physical-parent repair.' );

// Exercise actual alias admission/readback inside owned writes, retaining borrowed SQL.
$upsert_alias  = new ReflectionMethod( $service, 'upsert_owned_item' );
$archive_alias = new ReflectionMethod( $service, 'archive_removed_owned_items' );
foreach ( array( 'upsert', 'archive' ) as $operation ) {
	foreach ( array( 'null', 'sentinel', 'accounted', 'bare', 'readback' ) as $case ) {
		$db                 = new FL_Projection_Test_DB();
		$GLOBALS['wpdb']    = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind the real helper to one disposable caller-owned SQL fixture.
		$db->in_transaction = 1;
		$alias              = 'null' === $case ? null : ( 'sentinel' === $case ? ' NULL ' : 'ExactOld123' );
		$marker             = array(
			'lms_course_id' => 9,
			'lms_sync_mode' => 'owned',
			'lms_entity_type' => 'course',
			'lms_entity_id'   => 9,
			'lms_source_id'   => 9,
		);
		$db->items[77]      = array(
			'id'               => 77,
			'parent_id'        => 0,
			'lms_mode'         => 1,
			'author_id'        => 0,
			'youtube_id'       => $alias,
			'extra_data'       => wp_json_encode( $marker ),
			'content_revision' => 1,
		);
		$db->items[78]      = array(
			'id'         => 78,
			'youtube_id' => 'linked-private-alias',
			'extra_data' => null,
		);
		if ( in_array( $case, array( 'accounted', 'readback' ), true ) ) {
			$db->versions[7] = array(
				'id'               => 7,
				'item_id'          => 77,
				'source_type'      => 'youtube',
				'source_value'     => 'ExactOld123',
				'version_role'     => 'main',
				'readiness_status' => 'ready',
				'is_primary'       => 1,
			);
		}
		if ( 'readback' === $case ) {
			$db->faults['retired_readback'] = array( 'throw' ); }
		$before          = $db->items;
		$versions_before = $db->versions;
		if ( 'upsert' === $operation ) {
			$result = $upsert_alias->invoke(
				$service,
				77,
				0,
				0,
				'course',
				9,
				9,
				10,
				array( 'title' => 'Owned alias repair' ),
				array(
					'slug'            => 'fixture',
					'source_language' => 'en',
				),
				'course'
			);
		} else {
			$current = array(
				'rows' => array(
					77 => array_merge( $db->items[77], array( '_lms_marker' => $marker ) ),
				),
			);
			$result  = $archive_alias->invoke( $service, 9, 10, $current, array(), 99 );
		}
		if ( 'bare' === $case ) {
			projection_assert( is_wp_error( $result ) && 'library_youtube_conversion_required' === $result->get_error_code() && $before === $db->items && 0 === projection_persistent_write_count( $db->query_log ), $operation . ' refuses bare old identity before own DML' );
		} elseif ( 'readback' === $case ) {
			projection_assert( is_wp_error( $result ) && 'library_youtube_retirement_unavailable' === $result->get_error_code() && null === $db->items[77]['youtube_id'], $operation . ' reports uncertain readback without inventing rollback' );
		} else {
			projection_assert( ! is_wp_error( $result ) && null === $db->items[77]['youtube_id'], $operation . ' retires admitted identity in required metadata write' );
		}
		$update               = end( $db->item_updates );
		$expected_alias_write = ! in_array( $case, array( 'null', 'bare' ), true );
		$actual_alias_write   = array_key_exists( 'youtube_id', $update['data'] ?? array() );
		projection_assert( $expected_alias_write === $actual_alias_write, $operation . ' writes youtube_id only for an admitted nonnull existing alias' );
		projection_assert( $before[77]['content_revision'] + ( 'upsert' === $operation && 'bare' !== $case ? 1 : 0 ) === (int) $db->items[77]['content_revision'], $operation . ' preserves canonical content revision behavior' );
		$expected_parent_id = 'archive' === $operation ? $before[77]['parent_id'] : 0;
		projection_assert( $before[77]['lms_mode'] === $db->items[77]['lms_mode'] && $expected_parent_id === $db->items[77]['parent_id'], $operation . ' preserves LMS ownership and canonical parent behavior' );
		projection_assert( $versions_before === $db->versions, $operation . ' never mutates canonical YouTube versions' );
		if ( 'upsert' === $operation && 'bare' !== $case ) {
			$type_writes        = array_filter( $db->query_log, static fn( $entry ) => str_contains( $entry['sql'] ?? '', 'INSERT IGNORE INTO wp_free_library_term_relationships' ) );
			$type_write_indices = array_keys( $type_writes );
			$readback_indices   = array_keys( array_filter( $db->query_log, static fn( $entry ) => str_starts_with( $entry['sql'] ?? '', 'SELECT id, youtube_id FROM' ) ) );
			if ( 'readback' === $case ) {
				projection_assert( 'publish' === $db->items[77]['status'] && empty( $db->faults['retired_readback'] ) && ! $type_writes, 'Failed alias readback stops before type effects while preserving the metadata update' );
			} else {
				projection_assert( 'publish' === $db->items[77]['status'] && $type_writes && 1 === count( $readback_indices ) && $readback_indices[0] < $type_write_indices[0], 'Upsert proves alias retirement before preserving publication metadata and assigning its canonical type' );
			}
		} elseif ( 'archive' === $operation && 'bare' !== $case ) {
			projection_assert( 'draft' === $db->items[77]['status'] && ! array_filter( $db->query_log, static fn( $entry ) => str_contains( $entry['sql'] ?? '', 'INSERT IGNORE INTO wp_free_library_term_relationships' ) ), 'Archival preserves its draft state without changing canonical type' );
		}
		projection_assert( $before[78] === $db->items[78] && 1 === $db->in_transaction, $operation . ' preserves linked item and caller SQL' );
		projection_assert( ! array_filter( $db->query_log, static fn( $entry ) => preg_match( '/^(?:START TRANSACTION|COMMIT|ROLLBACK)/', $entry['sql'] ?? '' ) ), $operation . ' has no borrowed transaction controls' );
	}
}

// A retired physical alias column is admitted only from a fresh absence proof.
foreach ( array( 'present', 'absent' ) as $column_state ) {
	$db                              = new FL_Projection_Test_DB();
	$db->items_youtube_column_exists = 'present' === $column_state;
	$GLOBALS['wpdb']                 = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate the optional-column upsert fixture.
	$db->in_transaction              = 1;
	$optional_row                    = array(
		'id'               => 650,
		'parent_id'        => 99,
		'lms_mode'         => 1,
		'author_id'        => 0,
		'extra_data'       => wp_json_encode( $identity_marker ),
		'content_revision' => 1,
	);
	if ( 'present' === $column_state ) {
		$optional_row['youtube_id'] = null;
	}
	$db->items[650]  = $optional_row;
	$versions_before = $db->versions;
	$result          = $upsert_alias->invoke(
		$service,
		650,
		0,
		0,
		'course',
		9,
		21,
		10,
		array( 'title' => 'Optional alias upsert' ),
		array(
			'slug'            => 'fixture',
			'source_language' => 'en',
		),
		'syllabus'
	);
	$update          = end( $db->item_updates );
	projection_assert( 650 === $result && ! array_key_exists( 'youtube_id', $update['data'] ?? array() ), 'Upsert of a null or physically absent alias omits the alias field from metadata DML' );
	projection_assert( 2 === (int) $db->items[650]['content_revision'] && 1 === (int) $db->items[650]['lms_mode'] && 0 === (int) $db->items[650]['parent_id'] && 'publish' === $db->items[650]['status'], 'Optional-column upsert preserves canonical ownership, revision, parent, and publication fields' );
	projection_assert( 10 === (int) json_decode( $db->items[650]['extra_data'], true )['lms_revision_id'] && $versions_before === $db->versions, 'Optional-column upsert records the current LMS revision without changing canonical versions' );
	$column_probe_indices = array_keys( array_filter( $db->query_log, static fn( $entry ) => str_starts_with( $entry['sql'] ?? '', 'SHOW COLUMNS FROM' ) ) );
	$update_indices       = array_keys( array_filter( $db->query_log, static fn( $entry ) => 'update' === ( $entry['operation'] ?? '' ) && str_contains( $entry['sql'] ?? '', 'free_library_items' ) ) );
	$type_write_indices   = array_keys( array_filter( $db->query_log, static fn( $entry ) => str_contains( $entry['sql'] ?? '', 'INSERT IGNORE INTO wp_free_library_term_relationships' ) ) );
	$column_order_valid   = 1 === count( $update_indices ) && 1 === count( $type_write_indices ) && ( 'absent' === $column_state
		? 2 === count( $column_probe_indices ) && $column_probe_indices[0] < $update_indices[0] && $update_indices[0] < $column_probe_indices[1] && $column_probe_indices[1] < $type_write_indices[0]
		: 1 === count( $column_probe_indices ) && $update_indices[0] < $column_probe_indices[0] && $column_probe_indices[0] < $type_write_indices[0] );
	projection_assert( $column_order_valid && 1 === $db->in_transaction, 'Upsert admits absent schema before metadata DML, verifies retirement before type effects, and leaves transaction control to its caller' );
	if ( 'absent' === $column_state ) {
		$id_probes = array_values( array_filter( $db->query_log, static fn( $entry ) => str_starts_with( $entry['sql'] ?? '', 'SELECT id FROM `' ) ) );
		projection_assert( ! array_key_exists( 'youtube_id', $db->items[650] ) && 2 === count( $id_probes ) && false !== strpos( $id_probes[0]['sql'], 'id = 650 LIMIT 2 FOR UPDATE' ) && false === strpos( $id_probes[0]['sql'], 'youtube_id' ), 'Absent-column upsert proves the exact item ID using the id-only locked read' );
	} else {
		projection_assert( null === $db->items[650]['youtube_id'], 'Present null alias remains null without an alias write' );
	}
}

$db                              = new FL_Projection_Test_DB();
$db->items_youtube_column_exists = false;
$GLOBALS['wpdb']                 = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate absent-column archival.
$db->in_transaction              = 1;
$db->items[650]                  = array(
	'id'               => 650,
	'parent_id'        => 99,
	'lms_mode'         => 1,
	'author_id'        => 0,
	'extra_data'       => wp_json_encode( $identity_marker ),
	'content_revision' => 1,
);
$current                         = array(
	'rows' => array(
		650 => array_merge( $db->items[650], array( '_lms_marker' => $identity_marker ) ),
	),
);
$versions_before                 = $db->versions;
$result                          = $archive_alias->invoke( $service, 9, 10, $current, array(), 99 );
$update                          = end( $db->item_updates );
projection_assert( true === $result && ! array_key_exists( 'youtube_id', $update['data'] ?? array() ) && ! array_key_exists( 'youtube_id', $db->items[650] ), 'Archival of a physically absent alias omits youtube_id from DML and stored row' );
$archived_extra = json_decode( $db->items[650]['extra_data'], true );
projection_assert( 'draft' === $db->items[650]['status'] && 0 === (int) $db->items[650]['parent_id'] && 10 === (int) ( $archived_extra['lms_projection_detached_revision'] ?? 0 ) && 1 === (int) $db->items[650]['content_revision'], 'Absent-column archival preserves recoverable ownership metadata without changing content revision' );
$column_probe_indices = array_keys( array_filter( $db->query_log, static fn( $entry ) => str_starts_with( $entry['sql'] ?? '', 'SHOW COLUMNS FROM' ) ) );
$id_probes            = array_values( array_filter( $db->query_log, static fn( $entry ) => str_starts_with( $entry['sql'] ?? '', 'SELECT id FROM `' ) ) );
$update_indices       = array_keys( array_filter( $db->query_log, static fn( $entry ) => 'update' === ( $entry['operation'] ?? '' ) && str_contains( $entry['sql'] ?? '', 'free_library_items' ) ) );
projection_assert( 2 === count( $column_probe_indices ) && 2 === count( $id_probes ) && 1 === count( $update_indices ) && $column_probe_indices[0] < $update_indices[0] && $update_indices[0] < $column_probe_indices[1] && false !== strpos( $id_probes[0]['sql'], 'id = 650 LIMIT 2 FOR UPDATE' ) && 1 === $db->in_transaction, 'Archival admits the exact absent-column item before metadata and verifies it afterward' );
projection_assert( $versions_before === $db->versions, 'Absent-column archival never mutates canonical versions' );

// A missing SELECT * key is not proof of physical column absence.
$optional_failures = array(
	array( 'present_column_missing_key', true, 'normal', 'exact', false ),
	array( 'malformed_column_name', true, 'wrong_field', 'exact', false ),
	array( 'duplicate_schema_rows', true, 'duplicate', 'exact', false ),
	array( 'malformed_schema_row', true, 'malformed', 'exact', false ),
	array( 'missing_item_id', false, 'normal', 'missing', false ),
	array( 'wrong_item_id', false, 'normal', 'wrong', false ),
	array( 'malformed_item_id', false, 'normal', 'malformed', false ),
	array( 'duplicate_item_id', false, 'normal', 'duplicate', false ),
	array( 'item_row_has_extra_field', false, 'normal', 'extra_field', false ),
	array( 'schema_read_error', false, 'normal', 'exact', true ),
);
foreach ( $optional_failures as $failure ) {
	list( $name, $column_exists, $schema_mode, $item_id_mode, $read_error ) = $failure;
	$db                                   = new FL_Projection_Test_DB();
	$db->items_youtube_column_exists      = $column_exists;
	$db->items_youtube_column_schema_mode = $schema_mode;
	$db->column_absence_item_id_mode      = $item_id_mode;
	$GLOBALS['wpdb']                      = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate each fail-closed schema/identity case.
	$db->in_transaction                   = 1;
	$db->items[650]                       = array(
		'id'               => 650,
		'parent_id'        => 99,
		'lms_mode'         => 1,
		'author_id'        => 0,
		'extra_data'       => wp_json_encode( $identity_marker ),
		'content_revision' => 1,
	);
	if ( $read_error ) {
		$db->fail_read( 'SHOW COLUMNS' );
	}
	$before   = $db->items;
	$versions = $db->versions;
	$result   = $upsert_alias->invoke( $service, 650, 0, 0, 'course', 9, 21, 10, array( 'title' => 'Refused' ), array( 'slug' => 'fixture' ), 'syllabus' );
	projection_assert( is_wp_error( $result ) && 'library_youtube_retirement_unavailable' === $result->get_error_code() && $before === $db->items && array() === $db->item_updates && $versions === $db->versions, 'Upsert refuses ' . $name . ' before any metadata or version write' );
	projection_assert( 1 === $db->in_transaction && 0 === projection_persistent_write_count( $db->query_log ), 'Upsert refusal for ' . $name . ' preserves the caller transaction' );
}

foreach ( array( array( 'wrong_field', 'exact' ), array( 'normal', 'malformed' ) ) as $failure ) {
	$db                                   = new FL_Projection_Test_DB();
	$db->items_youtube_column_exists      = 'exact' === $failure[1];
	$db->items_youtube_column_schema_mode = $failure[0];
	$db->column_absence_item_id_mode      = $failure[1];
	$GLOBALS['wpdb']                      = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate archival admission failures.
	$db->in_transaction                   = 1;
	$db->items[650]                       = array(
		'id'               => 650,
		'parent_id'        => 99,
		'lms_mode'         => 1,
		'extra_data'       => wp_json_encode( $identity_marker ),
		'content_revision' => 1,
	);
	$current                              = array( 'rows' => array( 650 => array_merge( $db->items[650], array( '_lms_marker' => $identity_marker ) ) ) );
	$before                               = $db->items;
	$result                               = $archive_alias->invoke( $service, 9, 10, $current, array(), 99 );
	projection_assert( is_wp_error( $result ) && 'library_youtube_retirement_unavailable' === $result->get_error_code() && $before === $db->items && array() === $db->item_updates, 'Archival refuses malformed optional-column evidence before metadata writes' );
	projection_assert( 1 === $db->in_transaction && 0 === projection_persistent_write_count( $db->query_log ), 'Archival admission refusal preserves the caller transaction' );
}

// Creation omits youtube_id even when the physical column still has its null default.
foreach ( array( true, false ) as $column_exists ) {
	$db                              = new FL_Projection_Test_DB();
	$db->items_youtube_column_exists = $column_exists;
	$GLOBALS['wpdb']                 = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate new-item default/absence behavior.
	$db->in_transaction              = 1;
	$versions_before                 = $db->versions;
	$result                          = $upsert_alias->invoke(
		$service,
		0,
		0,
		0,
		'course',
		9,
		9,
		10,
		array( 'title' => 'New projection item' ),
		array(
			'slug'            => 'fixture',
			'source_language' => 'en',
		),
		'course'
	);
	$item_id                         = (int) $db->insert_id;
	projection_assert( ! is_wp_error( $result ) && $item_id === $result && ! array_key_exists( 'youtube_id', $db->item_inserts[0] ), 'New item insert relies on the schema default and never writes youtube_id' );
	projection_assert( 1 === (int) $db->items[ $item_id ]['content_revision'] && 1 === (int) $db->items[ $item_id ]['lms_mode'] && 'publish' === $db->items[ $item_id ]['status'] && $versions_before === $db->versions, 'New projection retains canonical metadata and leaves versions untouched' );
	projection_assert( $column_exists ? array_key_exists( 'youtube_id', $db->items[ $item_id ] ) && null === $db->items[ $item_id ]['youtube_id'] : ! array_key_exists( 'youtube_id', $db->items[ $item_id ] ), 'New item fake reflects the actual present or removed physical column' );
	projection_assert( 1 === $db->in_transaction && 1 === count( array_filter( $db->query_log, static fn( $entry ) => str_starts_with( $entry['sql'] ?? '', 'SHOW COLUMNS FROM' ) ) ), 'New item readback proves retirement without controlling the borrowed transaction' );
}

$source = file_get_contents( dirname(__DIR__) . '/free-library/includes/services/class-free-library-lms-projection-service.php' );
$migration = file_get_contents( dirname(__DIR__) . '/free-library/includes/core/class-free-library-migration.php' );
$database = file_get_contents( dirname(__DIR__) . '/free-library/includes/class-free-library-database.php' );
$bootstrap = file_get_contents( dirname(__DIR__) . '/free-library/free-library.php' );
$youtube_api_source = file_get_contents( dirname(__DIR__) . '/free-library/includes/class-free-library-youtube-api.php' );
projection_assert( false !== strpos($migration, 'free_library_lms_projection_revisions') && false !== strpos($database, "'lms_projection_revisions'"), 'Both 1.7 schema paths must install the staging table.' );
projection_assert( false !== strpos($migration, 'free_library_youtube_caption_sagas') && false !== strpos($database, "'youtube_caption_sagas'"), 'Both fresh 1.7 schema paths and the table map must install the revision-keyed caption saga.' );
projection_assert( false !== strpos($migration, 'operation_type VARCHAR(20)') && false !== strpos($migration, 'candidate_generation INT(10)') && false !== strpos($database, 'operation_type VARCHAR(20)') && false !== strpos($database, 'candidate_generation INT(10)'), 'Fresh and upgraded caption saga schemas must support removal intents and compensated retry generations.' );
projection_assert( false !== strpos($bootstrap, 'class-free-library-lms-projection-service.php'), 'The direct projection service must load before LMS calls it.' );
projection_assert( false !== strpos($source, 'expected_active_revision_id') && false !== strpos($source, 'FOR UPDATE'), 'Promotion must lock and reject stale revision chains.' );
projection_assert( false !== strpos($source, 'require_caller_transaction'), 'Promotion must require the caller transaction.' );
$promote_source = substr( $source, strpos( $source, 'function promote_projection' ), strpos( $source, 'function apply_owned_graph' ) - strpos( $source, 'function promote_projection' ) );
$stage_source = substr( $source, strpos( $source, 'function stage_projection' ), strpos( $source, 'function get_projection' ) - strpos( $source, 'function stage_projection' ) );
projection_assert( false === strpos( $promote_source, 'START TRANSACTION' ), 'Promotion must retain caller transaction ownership.' );
$locked_commit_source = substr( $source, strpos( $source, 'function commit_published_caption_bindings_locked' ), strpos( $source, 'function commit_staged_caption_bindings' ) - strpos( $source, 'function commit_published_caption_bindings_locked' ) );
// Deferred-caption fault fixtures and native coordination prove transaction
// ownership/completion; exact SQL source spelling is not a behavioral gate.
projection_assert( false === strpos( $locked_commit_source, 'youtube_api' ) && false === strpos( $locked_commit_source, 'upload_' ) && false === strpos( $locked_commit_source, 'wp_remote_' ) && false === strpos( $locked_commit_source, 'rest_do_request(' ), 'No provider call may run inside the binding-commit transaction.' );
projection_assert( false === strpos($source, 'rest_do_request(') && false === strpos($source, 'wp_remote_') && false === strpos($source, 'wp_delete_attachment('), 'Projection application must not call REST or provider/asset mutation APIs.' );
// Linked relations, recoverable archival and provider ownership are proved above.
projection_assert( false !== strpos($source, 'get_staged_caption_requirements') && false !== strpos($source, 'validate_staged_captions'), 'The required caption job must have a revision-keyed read/validation contract.' );
projection_assert( false !== strpos($source, "'main', 'dub', 'subtitle'") && false !== strpos($source, 'youtube_code') && false !== strpos($source, 'youtube_caption_id'), 'Caption requirements must fan same-timeline subtitles to YouTube main/dub versions using managed bindings.' );
projection_assert( false !== strpos($source, 'publish_staged_captions') && false === strpos($source, 'free_library_schedule_subtitle_sync'), 'The provider worker must be invoked and retried exclusively by the LMS outbox.' );
projection_assert( false !== strpos($source,'activate_staged_captions') && false !== strpos($source,'compensate_staged_captions') && false !== strpos($source,'finalize_staged_captions'), 'The Library must expose separate activation, compensation, and post-commit finalization boundaries.' );
// Same-revision compensation re-entry is exercised above; lifecycle fixtures
// prove revision-scoped removals without depending on PHP array formatting.
// The provider quota fixture behaviorally proves opaque upload, defer restoration
// on success/failure and absence of predecessor deletion.
projection_assert( false !== strpos($youtube_api_source,'set_subtitle_track_draft') && false !== strpos($youtube_api_source,"update( 'snippet', \$caption )"), 'Activation must be a separate ID/snippet draft-flag update.' );

// External LMS link attachments become canonical URL versions in the owned
// Library projection, with exact destination identity and no hosted-file pin.
$link_db = new FL_Projection_Test_DB();
$GLOBALS['wpdb'] = $link_db;
$link_project = new ReflectionMethod( $service, 'apply_media_tracks' );
$link_url = 'https://docs.google.com/document/d/e/2PACX-example/pub';
$link_row = array( 'id' => 123, 'library_sync_mode' => 'owned', 'context' => 'link', 'url' => $link_url );
$link_payload = array(
    'course' => array( 'source_language' => 'en' ),
    'attachments' => array( $link_row ),
    'media_tracks' => array(),
);
$link_entities = array( 'attachment' => array( '123' => 951 ) );
$link_owned = array( 951 => true );
$link_result = $link_project->invoke( $service, 77, 8, $link_payload, $link_entities, $link_owned, array(), array( 951 ) );
projection_assert( ! is_wp_error( $link_result ) && array() === $link_result && 1 === count( $link_db->version_inserts ), 'An owned URL-only attachment creates exactly one Library version.' );
$link_version = $link_db->version_inserts[0];
$link_meta = json_decode( $link_version['source_metadata'], true );
projection_assert( 951 === $link_version['item_id'] && 'url' === $link_version['source_type'] && 'url' === $link_version['file_type'] && 'main' === $link_version['version_role'] && 'ready' === $link_version['readiness_status'], 'External link is a ready main-role URL version of the owned Library item.' );
projection_assert( $link_url === $link_version['source_value'] && hash( 'sha256', 'url:' . $link_url ) === $link_version['source_hash'], 'Published external link retains the exact destination and source hash.' );
projection_assert( true === $link_meta['lms_projection'] && 77 === $link_meta['lms_course_id'] && str_starts_with( $link_meta['lms_source_key'], 'attachment-link:123:' ), 'External link has a stable publication-scoped source identity.' );
$link_db->versions[1] = $link_version + array( 'id' => 1 );
$link_repeat = $link_project->invoke( $service, 77, 9, $link_payload, $link_entities, $link_owned, array(), array( 951 ) );
projection_assert( ! is_wp_error( $link_repeat ) && 1 === count( $link_db->version_inserts ), 'Republication of the same URL reuses its Library version.' );
$link_payload['attachments'][0]['url'] = 'https://docs.google.com/document/d/e/2PACX-revised/pub';
$link_update = $link_project->invoke( $service, 77, 10, $link_payload, $link_entities, $link_owned, array(), array( 951 ) );
projection_assert( ! is_wp_error( $link_update ) && 2 === count( $link_db->version_inserts ) && $link_version['source_hash'] !== $link_db->version_inserts[1]['source_hash'], 'Changing the destination creates a fresh version rather than rewriting the old link.' );
foreach ( array(
    array( 'context' => 'resource', 'url' => $link_url, 'library_sync_mode' => 'owned' ),
    array( 'context' => 'link', 'url' => $link_url, 'library_sync_mode' => 'linked' ),
    array( 'context' => 'link', 'url' => 'javascript:alert(1)', 'library_sync_mode' => 'owned' ),
    array( 'context' => 'link', 'url' => 'https://example.test/wp-json/iarf-lms/v1/courses/77/attachments/123/download', 'library_sync_mode' => 'owned' ),
    array( 'context' => 'link', 'url' => 'https://example.test/?rest_route=%2Ffree-library%2Fv1%2Fdownloads%2Fversion%2F1401', 'library_sync_mode' => 'owned' ),
    array( 'context' => 'link', 'url' => 'https://example.test/?rest_route=/iarf-lms/v1/courses/77/attachments/123/download', 'library_sync_mode' => 'owned' ),
    array( 'context' => 'link', 'url' => 'https://someone:secret@example.com/read', 'library_sync_mode' => 'owned' ),
) as $invalid_link ) {
    $before = count( $link_db->version_inserts );
    $link_payload['attachments'] = array( array_merge( array( 'id' => 123 ), $invalid_link ) );
    $no_link = $link_project->invoke( $service, 77, 11, $link_payload, $link_entities, $link_owned, array(), array( 951 ) );
    projection_assert( ! is_wp_error( $no_link ) && $before === count( $link_db->version_inserts ), 'Only explicit owned safe HTTP(S) source links may create Library versions.' );
}
$link_payload['attachments'] = array( $link_row );
$link_payload['media_tracks'] = array( array( 'id' => 23, 'entity_type' => 'attachment', 'entity_id' => 123, 'role' => 'main', 'sources' => array() ) );
$before = count( $link_db->version_inserts );
$with_track = $link_project->invoke( $service, 77, 12, $link_payload, $link_entities, $link_owned, array(), array( 951 ) );
projection_assert( ! is_wp_error( $with_track ) && $before === count( $link_db->version_inserts ), 'A typed main track cannot be shadowed by an external-link version.' );

fwrite( STDOUT, "LMS projection staging tests passed.\n" );

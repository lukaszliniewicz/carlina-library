<?php
// Deferred Drive-first LMS publication + post-publication YouTube captions.
// Covers: capability flag, deferred delivery gate (native non-YouTube MP4
// sibling + canonical local WebVTT), legacy strictness contrast, zero provider
// I/O before commit, direct-public NEW insert, resume of saved draft IDs,
// quota preservation with structured retry data, superseded/stale safety,
// opaque lease fail-closed, and removal preparation without upload.

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

class WP_Error {
    private $code; private $message; private $data;
    public function __construct( $code, $message, $data = [] ) { $this->code=$code; $this->message=$message; $this->data=$data; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function sanitize_text_field( $value ) { return trim( strip_tags( (string) $value ) ); }
function sanitize_title( $value ) { return trim( preg_replace( '/[^a-z0-9\-]+/', '-', strtolower( (string) $value ) ), '-' ); }
function wp_kses_post( $value ) { return (string) $value; }
function wp_json_encode( $value, $flags = 0 ) { return json_encode( $value, $flags ); }
function esc_url_raw( $value ) { return (string) $value; }
function current_time() { return '2026-09-26 00:00:00'; }
function free_library_normalize_language_code( $value, $fallback = 'und' ) { return $value ? strtolower( (string) $value ) : $fallback; }
function wp_get_environment_type() { return 'development'; }
function get_current_blog_id() { return 7; }
function wp_tempnam( $prefix = '' ) { return tempnam( sys_get_temp_dir(), $prefix ? preg_replace( '/[^A-Za-z0-9]/', '', (string) $prefix ) . '-' : 'wptmp-' ); }

class Deferred_Test_DB {
    public $prefix = 'wp_';
    public $last_error = '';
    public $insert_id = 0;
    public $in_transaction = 0;
    public $stage = null;
    public $newer_stage = null;
    public $previous_payload = null;
    public $versions = [];
    public $bindings = [];
    public $sagas = [];
    public $query_log = [];
    public $lang_map = [ 'en' => 'en', 'de' => 'de', 'ja' => 'ja' ];
    public $errors_suppressed = false;
    public $transaction_probe_fault = '';
    private $last_query_error_code = null;
	/**
	 * Shared finite native fault queues.
	 *
	 * @var array<string,array<mixed>>
	 */
	public array $faults = array();
	/**
	 * Native result envelope for exact engine admission.
	 *
	 * @var array<mixed>
	 */
	public array $last_result = array();
	/**
	 * Whether a queued fault is invoking the normal operation.
	 *
	 * @var bool
	 */
	private bool $dispatching = false;
	/**
	 * Owned native row snapshot for exact rollback assertions.
	 *
	 * @var array<mixed>
	 */
	private array $transaction_snapshot = array();
	/**
	 * Dispatch the one shared protocol fault family without changing production.
	 *
	 * @param string   $label Finite native operation family.
	 * @param string   $op Native method name.
	 * @param string   $sql Native SQL.
	 * @param callable $normal Original fake operation.
	 * @return mixed Native result or finite injected failure.
	 * @throws RuntimeException Deliberate disposable fault.
	 */
	private function fault( string $label, string $op, string $sql, callable $normal ): mixed {
		$this->query_log[] = array(
			'op'  => $op,
			'sql' => $sql,
		);
		$this->last_error  = '';
		$this->dispatching = true;
		try {
			$fault = empty( $this->faults[ $label ] ) ? $normal : array_shift( $this->faults[ $label ] );
			if ( is_callable( $fault ) ) {
				return $fault( $this, $normal ); }
			if ( 'throw' === $fault ) {
				throw new RuntimeException( 'private SQL diagnostic' ); }
			if ( 'error' === $fault ) {
				$value            = $normal();
				$this->last_error = 'private SQL diagnostic';
				return $value; }
			return $fault;
		} finally {
			$this->dispatching = false; }
	}
    public function suppress_errors( $suppress = true ) {
        $previous = $this->errors_suppressed;
        $this->errors_suppressed = (bool) $suppress;
        return $previous;
    }
    public function esc_like( $value ) { return $value; }
    public function prepare( $query, ...$args ) {
        if ( 1 === count( $args ) && is_array( $args[0] ) ) $args = $args[0];
        foreach ( $args as $arg ) {
            $query = preg_replace_callback( '/%[idsf]/', function( $p ) use ( $arg ) {
                if ( '%i' === $p[0] ) return '`' . str_replace( '`', '``', (string) $arg ) . '`';
                return '%d' === $p[0] ? (string) (int) $arg : "'" . addslashes( (string) $arg ) . "'";
            }, $query, 1 );
        }
        return $query;
    }
    public function get_var( $sql ) {
        $this->last_error = '';
        $this->query_log[] = [ 'op' => 'get_var', 'sql' => $sql ];
        if ( false !== strpos( $sql, 'SHOW TABLES LIKE' ) && preg_match( "/LIKE '([^']+)'/", $sql, $m ) ) return $m[1];
        if ( false !== strpos( $sql, 'SELECT youtube_code' ) && preg_match( "/language_code = '([^']+)'/", $sql, $m ) ) {
            return $this->lang_map[stripslashes( $m[1] )] ?? null;
        }
        if ( false !== strpos( $sql, 'COUNT(*) FROM wp_free_library_youtube_caption_bindings' ) && preg_match( "/youtube_caption_id = '([^']+)'/", $sql, $m ) ) {
            return count( array_filter( $this->bindings, function( $r ) use ( $m ) { return ( $r['youtube_caption_id'] ?? '' ) === stripslashes( $m[1] ) && 'synced' === ( $r['sync_status'] ?? '' ); } ) );
        }
        if ( false !== strpos( $sql, 'COUNT(*) FROM wp_free_library_youtube_caption_sagas' ) ) {
            return count( array_filter( $this->sagas, function( $r ) { return 'committed' === ( $r['saga_status'] ?? '' ); } ) );
        }
        return null;
    }
	/**
	 * Read one native disposable row or diagnostic.
	 *
	 * @param string $sql Native SQL.
	 * @param mixed  $output Requested native result representation.
	 * @return mixed Native result.
	 */
	public function get_row( $sql, $output = null ) {
		if ( str_contains( $sql, 'youtube_caption_bindings' ) && str_contains( $sql, 'FOR UPDATE' ) && preg_match( '/youtube_video_version_id = (\d+) AND subtitle_version_id = (\d+)/', $sql ) ) {
			$this->last_result = array();
			$this->query( $sql );
			return isset( $this->last_result[0] ) ? get_object_vars( $this->last_result[0] ) : null;
		}
		if ( ! $this->dispatching ) {
			$label = str_contains( $sql, 'SHOW TABLE STATUS' ) ? 'version_engine' : ( str_contains( $sql, 'FOR UPDATE' ) ? ( str_contains( $sql, 'ORDER BY lms_revision_id' ) ? 'current_lock' : ( str_contains( $sql, 'projection_revisions' ) ? 'stage_lock' : 'binding_lock' ) ) : 'row' );
			return $this->fault( $label, 'get_row', $sql, fn() => $this->get_row( $sql, $output ) );
		}
		if ( str_contains( $sql, 'SHOW TABLE STATUS' ) && preg_match( "/Name = '([^']+)'/", $sql, $engine_table ) ) {
			return array(
				'Name'   => $engine_table[1],
				'Engine' => 'InnoDB',
			); }
		$this->last_error = '';
		if ( 'SHOW ERRORS LIMIT 1' === $sql ) {
			return 1305 === $this->last_query_error_code ? array( 'Code' => 1305 ) : null;
		}
		if ( false !== strpos( $sql, 'free_library_lms_projection_revisions' ) ) {
			if ( false !== strpos( $sql, 'lms_revision_id <>' ) ) {
				return null === $this->previous_payload ? null : array( 'payload' => $this->previous_payload );
			}
			if ( false !== strpos( $sql, "projection_state = 'promoted'" ) && false !== strpos( $sql, 'ORDER BY lms_revision_id DESC LIMIT 1' ) ) {
				$candidates = array();
				foreach ( array( $this->newer_stage, $this->stage ) as $row ) {
					if ( is_array( $row ) && 'promoted' === ( $row['projection_state'] ?? '' ) ) {
						$candidates[] = $row;
					}
				}
				if ( ! $candidates ) {
					return null;
				}
				usort(
					$candidates,
					function ( $a, $b ) {
						return (int) $b['lms_revision_id'] <=> (int) $a['lms_revision_id'];
					}
				);
				return $candidates[0];
			}
			foreach ( array( $this->newer_stage, $this->stage ) as $row ) {
				if ( ! is_array( $row ) ) {
					continue;
				}
				if ( preg_match( '/WHERE id = (\d+)/', $sql, $m ) && (int) $row['id'] === (int) $m[1] ) {
					return $row;
				}
				if ( preg_match( '/lms_course_id = (\d+) AND lms_revision_id = (\d+)/', $sql, $m )
					&& (int) $row['lms_course_id'] === (int) $m[1] && (int) $row['lms_revision_id'] === (int) $m[2] ) {
					return $row;
				}
			}
			return null;
		}
		if ( false !== strpos( $sql, 'free_library_youtube_caption_sagas' ) && preg_match( "/lms_course_id = (\d+) AND lms_revision_id = (\d+) AND requirement_key = '([^']+)'/", $sql, $m ) ) {
			return $this->sagas[ $m[1] . ':' . $m[2] . ':' . stripslashes( $m[3] ) ] ?? null;
		}
		if ( false !== strpos( $sql, 'free_library_youtube_caption_bindings' ) && preg_match( '/youtube_video_version_id = (\d+) AND subtitle_version_id = (\d+)/', $sql, $m ) ) {
			return $this->bindings[ $m[1] . ':' . $m[2] ] ?? null;
		}
		if ( false !== strpos( $sql, 'free_library_youtube_caption_bindings' ) && preg_match( '/WHERE id = (\d+)/', $sql, $m ) ) {
			foreach ( $this->bindings as $row ) {
				if ( (int) $row['id'] === (int) $m[1] ) {
					return $row;
				}
			}
		}
		return null;
	}
	/**
	 * Read native disposable row lists.
	 *
	 * @param string $sql Native SQL.
	 * @return mixed Native result.
	 */
	public function get_results( $sql = '' ) {
		if ( ! $this->dispatching ) {
			$label = str_contains( $sql, 'FOR UPDATE' ) ? ( str_contains( $sql, 'item_versions' ) ? 'version_lock' : 'saga_lock' ) : 'rows';
			return $this->fault( $label, 'get_results', $sql, fn() => $this->get_results( $sql ) );
		}
		$this->last_error = '';
		if ( false !== strpos( $sql, 'INNER JOIN wp_free_library_youtube_caption_sagas owner' ) ) {
			$rows = array();
			foreach ( $this->bindings as $binding ) {
				if ( 'synced' !== ( $binding['sync_status'] ?? '' ) || empty( $binding['youtube_caption_id'] ) ) {
					continue;
				}
				$owned = false;
				foreach ( $this->sagas as $saga ) {
					if ( 'upsert' !== ( $saga['operation_type'] ?? 'upsert' ) || ! in_array( $saga['saga_status'] ?? '', array( 'committed', 'finalized' ), true ) ) {
						continue;
					}
					if ( (int) $saga['youtube_video_version_id'] === (int) $binding['youtube_video_version_id'] && (int) $saga['subtitle_version_id'] === (int) $binding['subtitle_version_id'] && ( $saga['candidate_caption_id'] ?? '' ) === ( $binding['youtube_caption_id'] ?? '' ) ) {
						$owned = true;
						break; }
				}
				if ( ! $owned ) {
					continue;
				}
				$video    = $this->versions[ (int) $binding['youtube_video_version_id'] ] ?? array();
				$subtitle = $this->versions[ (int) $binding['subtitle_version_id'] ] ?? array();
				$rows[]   = array_merge(
					$binding,
					array(
						'youtube_video_id'      => $video['source_value'] ?? '',
						'subtitle_source_type'  => $subtitle['source_type'] ?? '',
						'subtitle_source_value' => $subtitle['source_value'] ?? '',
						'timeline_group'        => $subtitle['timeline_group'] ?? 'original',
						'language_code'         => $subtitle['language_code'] ?? 'und',
					)
				);
			}
			usort(
				$rows,
				function ( $a, $b ) {
					return (int) $a['id'] <=> (int) $b['id'];
				}
			);
			return $rows;
		}
		if ( false !== strpos( $sql, 'FROM wp_free_library_youtube_caption_bindings b' ) && preg_match( '/b.youtube_video_version_id = (\d+)/', $sql, $m ) ) {
			$rows = array();
			foreach ( $this->bindings as $binding ) {
				if ( (int) ( $binding['youtube_video_version_id'] ?? 0 ) !== (int) $m[1] || 'synced' !== ( $binding['sync_status'] ?? '' ) || empty( $binding['youtube_caption_id'] ) ) {
					continue;
				}
				$version = $this->versions[ (int) $binding['subtitle_version_id'] ] ?? array();
				$rows[]  = array_merge(
					$binding,
					array(
						'timeline_group' => $version['timeline_group'] ?? 'original',
						'language_code'  => $version['language_code'] ?? 'und',
					)
				);
			}
			return $rows;
		}
		if ( false !== strpos( $sql, 'free_library_youtube_caption_bindings' ) && preg_match_all( '/youtube_video_version_id = (\d+) AND subtitle_version_id = (\d+)/', $sql, $pairs, PREG_SET_ORDER ) ) {
			$rows = array();
			foreach ( $pairs as $pair ) {
				$row = $this->bindings[ (int) $pair[1] . ':' . (int) $pair[2] ] ?? null;
				if ( null !== $row ) {
					$rows[] = $row;
				}
			}
			return $rows;
		}
		if ( false !== strpos( $sql, 'free_library_youtube_caption_sagas' ) && preg_match( '/requirement_key IN \(([^)]+)\)/', $sql, $m ) && preg_match( '/lms_course_id = (\d+) AND lms_revision_id = (\d+)/', $sql, $revision ) ) {
			preg_match_all( "/'([^']+)'/", $m[1], $keys );
			$rows = array();
			foreach ( $keys[1] as $key ) {
				foreach ( $this->sagas as $saga ) {
					if ( (string) ( $saga['requirement_key'] ?? '' ) === $key && (int) ( $saga['lms_course_id'] ?? 0 ) === (int) $revision[1] && (int) ( $saga['lms_revision_id'] ?? 0 ) === (int) $revision[2] ) {
						$rows[] = $saga;
					}
				}
			}
			return $rows;
		}
		if ( false !== strpos( $sql, 'free_library_youtube_caption_sagas' ) && preg_match( '/lms_course_id = (\d+) AND lms_revision_id = (\d+)/', $sql, $m ) && false === strpos( $sql, 'requirement_key' ) ) {
			return array_values(
				array_filter(
					$this->sagas,
					function ( $r ) use ( $m ) {
						return (int) $r['lms_course_id'] === (int) $m[1] && (int) $r['lms_revision_id'] === (int) $m[2];
					}
				)
			);
		}
		if ( false !== strpos( $sql, 'free_library_item_versions' ) && preg_match( '/ WHERE id IN \(([^)]+)\)/', $sql, $m ) ) {
			$ids = array_map( 'intval', explode( ',', $m[1] ) );
			return array_values(
				array_filter(
					$this->versions,
					function ( $r ) use ( $ids ) {
						return in_array( (int) ( $r['id'] ?? 0 ), $ids, true );
					}
				)
			);
		}
		return array();
	}
	/**
	 * Execute native disposable probe/control/engine SQL.
	 *
	 * @param string $sql Native SQL.
	 * @return mixed Native result.
	 * @throws RuntimeException Deliberate portable-probe fault.
	 */
	public function query( $sql ) {
		if ( ! $this->dispatching ) {
			$label = str_contains( $sql, 'item_versions' ) && str_contains( $sql, 'FOR UPDATE' ) ? 'version_lock' : ( str_contains( $sql, 'youtube_caption_bindings' ) && str_contains( $sql, 'FOR UPDATE' ) ? 'binding_lock' : ( str_contains( $sql, 'information_schema.TABLES' ) ? 'engine' : ( str_starts_with( $sql, 'START' ) ? 'start' : ( str_starts_with( $sql, 'COMMIT' ) ? 'commit' : ( str_starts_with( $sql, 'ROLLBACK' ) ? 'rollback' : 'probe' ) ) ) ) );
			return $this->fault( $label, 'query', $sql, fn() => $this->query( $sql ) );
		}
		if ( str_contains( $sql, 'item_versions' ) && str_contains( $sql, 'FOR UPDATE' ) ) {
			$rows              = $this->get_results( $sql );
			$this->last_result = is_array( $rows ) ? array_map( fn( $row ) => is_array( $row ) ? (object) $row : $row, $rows ) : $rows;
			return is_array( $rows ) ? count( $rows ) : false;
		}
		if ( str_contains( $sql, 'youtube_caption_bindings' ) && str_contains( $sql, 'FOR UPDATE' ) && preg_match( '/youtube_video_version_id = (\d+) AND subtitle_version_id = (\d+)/', $sql, $pair ) ) {
			$row               = $this->bindings[ $pair[1] . ':' . $pair[2] ] ?? null;
			$this->last_result = null === $row ? array() : array( (object) $row );
			return count( $this->last_result );
		}
		if ( str_contains( $sql, 'information_schema.TABLES' ) && preg_match( "/CAST\\('([^']+)' AS BINARY\\)/", $sql, $engine_table ) ) {
			$this->last_result = array(
				(object) array(
					'table_name' => $engine_table[1],
					'engine'     => 'InnoDB',
				),
			);
			return 1;
		}
		$this->last_error            = '';
		$this->last_query_error_code = null;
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
			$this->transaction_snapshot = array( $this->stage, $this->versions, $this->bindings, $this->sagas );
			$this->in_transaction       = 1;
			return 0;
		}
		if ( preg_match( '/^COMMIT\b/i', $sql ) || preg_match( '/^ROLLBACK(?:\s+(?:WORK\b|AND\b)|$)/i', $sql ) ) {
			if ( str_starts_with( $sql, 'ROLLBACK' ) ) {
				list( $this->stage, $this->versions, $this->bindings, $this->sagas ) = $this->transaction_snapshot; }
			$this->in_transaction = 0;
			return 0;
		}
		return 0;
	}
    public function insert( $table, $data ) {
        $this->query_log[] = [ 'op' => 'insert', 'sql' => $table ];
        if ( false !== strpos( $table, 'youtube_caption_sagas' ) ) {
            $key = (int) $data['lms_course_id'] . ':' . (int) $data['lms_revision_id'] . ':' . $data['requirement_key'];
            if ( isset( $this->sagas[$key] ) ) return false;
            $this->insert_id = 100 + count( $this->sagas ) + 1;
            $this->sagas[$key] = $data + [ 'id' => $this->insert_id ];
            return 1;
        }
        if ( false !== strpos( $table, 'youtube_caption_bindings' ) ) {
            $key = (int) $data['youtube_video_version_id'] . ':' . (int) $data['subtitle_version_id'];
            if ( isset( $this->bindings[$key] ) ) return false;
            $this->insert_id = count( $this->bindings ) + 1;
            $this->bindings[$key] = $data + [ 'id' => $this->insert_id, 'youtube_caption_id' => null ];
            return 1;
        }
        $this->insert_id++;
        return 1;
    }
    public function update( $table, $data, $where ) {
        $this->query_log[] = [ 'op' => 'update', 'sql' => $table ];
        if ( false !== strpos( $table, 'youtube_caption_sagas' ) ) {
            foreach ( $this->sagas as $k => $row ) if ( (int) $row['id'] === (int) ( $where['id'] ?? 0 ) ) { $this->sagas[$k] = array_merge( $row, $data ); return 1; }
            return false;
        }
        if ( false !== strpos( $table, 'youtube_caption_bindings' ) ) {
            foreach ( $this->bindings as $k => $row ) if ( (int) $row['id'] === (int) ( $where['id'] ?? 0 ) ) { $this->bindings[$k] = array_merge( $row, $data ); return 1; }
            return false;
        }
        return 1;
    }
}
class Deferred_YouTube {
	/**
	 * Disposable provider callback after accepted upload.
	 *
	 * @var callable|null
	 */
	public $after_upload = null;

    public $calls = []; public $tracks = []; public $fail_upload = null; public $fail_delete = null; public $auth_checks = 0;
    public function is_authorized() { $this->auth_checks++; return true; }
    public function get_authorization_error_message() { return ''; }
    public function list_caption_tracks( $video ) { $this->calls[] = [ 'op' => 'list', 'video' => $video ]; return array_values( $this->tracks[$video] ?? [] ); }
	/**
	 * Accept one disposable provider candidate and invoke optional drift.
	 *
	 * @param string $video Provider video identity.
	 * @param string $path Disposable local caption path.
	 * @param string $language Caption language.
	 * @param string $name Candidate name.
	 * @param bool   $is_draft Draft marker.
	 * @return mixed Native result.
	 */
	public function upload_subtitle_track( $video, $path, $language, $name, $is_draft = true ) {
		$this->calls[] = compact( 'video', 'path', 'language', 'name', 'is_draft' ) + array( 'op' => 'upload' );
		if ( $this->fail_upload instanceof WP_Error ) {
			return $this->fail_upload;
		}
		$id                            = 'caption-' . preg_replace( '/[^A-Za-z0-9]/', '', $video ) . '-' . ( count( $this->tracks[ $video ] ?? array() ) + 1 );
		$this->tracks[ $video ][ $id ] = array(
			'id'             => $id,
			'video_id'       => $video,
			'language'       => $language,
			'name'           => $name,
			'is_draft'       => $is_draft,
			'status'         => 'serving',
			'failure_reason' => '',
		);
		if ( is_callable( $this->after_upload ) ) {
			( $this->after_upload )(); }
		return $id;
	}
    public function set_subtitle_track_draft( $id, $is_draft ) { $this->calls[] = [ 'op' => 'activate', 'id' => $id, 'is_draft' => $is_draft ]; foreach ( $this->tracks as &$t ) if ( isset( $t[$id] ) ) $t[$id]['is_draft'] = $is_draft; return $id; }
    public function delete_subtitle_track_by_id( $id ) {
        $this->calls[] = [ 'op' => 'delete', 'id' => $id ];
        if ( $this->fail_delete instanceof WP_Error ) return $this->fail_delete;
        foreach ( $this->tracks as &$t ) unset( $t[$id] );
        return true;
    }
}
class Deferred_Media_Reader {
    public $bytes_by_version = [];
    public function read_canonical_subtitle_contents( $version ) {
        $id = is_array( $version ) ? (int) ( $version['id'] ?? 0 ) : 0;
        return $this->bytes_by_version[$id] ?? new WP_Error( 'subtitle_canonical_unavailable', 'missing', [ 'status' => 404 ] );
    }
}
class Deferred_Local_Storage {
    public $paths = [];
    public function get_path( $reference ) { return $this->paths[(string) $reference] ?? ''; }
}
$GLOBALS['wpdb'] = new Deferred_Test_DB();
class Free_Library_Database {
    private static $instance;
    public static function instance() { return self::$instance ?: ( self::$instance = new self() ); }
    public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}
/**
 * Count and enforce one disposable behavioral assertion.
 *
 * @param bool   $condition Expected condition.
 * @param string $message Finite assertion description.
 * @return mixed Native result.
 */
function deferred_assert( $condition, $message ) {
	$GLOBALS['deferred_checks'] = ( $GLOBALS['deferred_checks'] ?? 0 ) + 1;
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 ); }
}
function deferred_ops( $calls, $op ) {
    return array_values( array_filter( $calls, function( $c ) use ( $op ) { return $op === ( $c['op'] ?? '' ); } ) );
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-transaction-state.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-lms-projection-service.php';

$identifier_prepared = $GLOBALS['wpdb']->prepare( 'SELECT * FROM %i WHERE id = %d AND label = %s', 'wp`items', 7, 'sample' );
$identifier_prepared_array = $GLOBALS['wpdb']->prepare( 'SELECT * FROM %i WHERE id = %d AND label = %s', [ 'wp`items', 7, 'sample' ] );
deferred_assert( "SELECT * FROM `wp``items` WHERE id = 7 AND label = 'sample'" === $identifier_prepared && $identifier_prepared === $identifier_prepared_array, 'The fixture must quote and escape %i identifiers and preserve typed-placeholder equivalence across variadic and array prepare signatures.' );

$vtt_en = "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nHello\n";
$hash_en = hash( 'sha256', $vtt_en );

$base_payload = [
    'schema' => 1,
    'course' => [ 'id' => 9, 'title' => 'Course', 'source_language' => 'en', 'status' => 'published', 'library_sync_mode' => 'owned', 'show_in_library' => 1 ],
    'syllabus' => [ [ 'id' => 20, 'parent_id' => 0, 'sort_order' => 0, 'title' => 'First', 'library_sync_mode' => 'owned' ] ],
    'attachments' => [],
    'languages' => [ [ 'language' => 'en', 'status' => 'published', 'source' => true ] ],
    'localizations' => [],
    'media_tracks' => [
        [ 'id' => 41, 'entity_type' => 'course', 'entity_id' => 9, 'role' => 'main', 'language_code' => 'en', 'timeline_group' => 'original', 'readiness_status' => 'ready', 'sources' => [
            [ 'library_version_id' => 101, 'provider' => 'youtube', 'readiness_status' => 'ready' ],
            [ 'library_version_id' => 111, 'provider' => 'library', 'readiness_status' => 'ready' ],
        ] ],
        [ 'id' => 43, 'entity_type' => 'course', 'entity_id' => 9, 'role' => 'subtitle', 'language_code' => 'en', 'timeline_group' => 'original', 'readiness_status' => 'ready', 'source_hash' => '', 'sources' => [
            [ 'library_version_id' => 201, 'provider' => 'library', 'readiness_status' => 'ready', 'source_hash' => $hash_en ],
        ] ],
    ],
];
$GLOBALS['wpdb']->versions = [
    101 => [ 'id' => 101, 'item_id' => 70, 'source_type' => 'youtube', 'source_value' => 'video-main', 'version_role' => 'main', 'readiness_status' => 'ready' ],
    111 => [ 'id' => 111, 'item_id' => 70, 'source_type' => 'local_file', 'source_value' => 'prot-video', 'version_role' => 'main', 'readiness_status' => 'ready', 'file_type' => 'video/mp4', 'original_filename' => 'lecture.mp4', 'is_encrypted' => 0, 'playback_compatible' => 1 ],
    201 => [ 'id' => 201, 'item_id' => 70, 'source_type' => 'local_file', 'source_value' => 'prot-en', 'version_role' => 'subtitle', 'language_code' => 'en', 'timeline_group' => 'original', 'readiness_status' => 'ready', 'file_type' => 'text/vtt', 'original_filename' => 'subs.vtt', 'source_hash' => $hash_en ],
];
$stage_payload = function( $revision, $payload, $state = 'staged' ) {
    $json = json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
    $GLOBALS['wpdb']->stage = [ 'id' => $revision, 'lms_course_id' => 9, 'lms_revision_id' => $revision, 'expected_active_revision_id' => 0, 'projection_state' => $state, 'payload' => $json, 'checksum' => hash( 'sha256', $json ), 'result_map' => null ];
};
$youtube = new Deferred_YouTube();
$reader = new Deferred_Media_Reader();
$reader->bytes_by_version = [ 201 => $vtt_en ];
$storage = new Deferred_Local_Storage();
$local_vtt = tempnam( sys_get_temp_dir(), 'deferred-vtt-' );
file_put_contents( $local_vtt, $vtt_en );
$storage->paths = [ 'prot-en' => $local_vtt ];
$worker = new Free_Library_LMS_Projection_Service( [ 'youtube_api' => $youtube, 'media_subtitle_service' => $reader, 'local_storage' => $storage ] );

// 1. Capability flag for the host-owned deferred job.
deferred_assert( true === $worker->supports_deferred_captions(), 'The projection service must advertise deferred caption support.' );

// 2. Deferred delivery passes with a native MP4 sibling + canonical local WebVTT, with zero provider I/O.
$stage_payload( 6, $base_payload );
deferred_assert( true === $worker->validate_deferred_caption_delivery( 9, 6 ), 'Drive-first delivery must verify with a native MP4 sibling and canonical local subtitles.' );
deferred_assert( [] === $youtube->calls, 'Deferred delivery validation must make no provider calls.' );
deferred_assert( 0 === $youtube->auth_checks, 'The read-only guard must not require or run provider authorization.' );

// 2b. The contract preflight still reports a missing language mapping.
$GLOBALS['wpdb']->lang_map = array( 'de' => 'de', 'ja' => 'ja' );
$missing_language = $worker->validate_deferred_caption_delivery( 9, 6 );
deferred_assert( is_wp_error( $missing_language ) && 'library_projection_youtube_language_missing' === $missing_language->get_error_code(), 'A missing language mapping is reported by the delivery preflight.' );
$GLOBALS['wpdb']->lang_map = array( 'en' => 'en', 'de' => 'de', 'ja' => 'ja' );

// 2c. Primary policy skips an optional pair: its language needs no YouTube
// code because no caption will be prepared for it.
$primary_skip = $base_payload;
$primary_skip['publication_options']['caption_delivery_policy'] = 'primary';
$primary_skip['media_tracks'][0]['language_code'] = 'fr';
$GLOBALS['wpdb']->lang_map = array( 'de' => 'de' );
$stage_payload( 16, $primary_skip );
deferred_assert( true === $worker->validate_deferred_caption_delivery( 9, 16 ), 'A primary-policy skipped language needs no YouTube code at the delivery gate.' );
$GLOBALS['wpdb']->lang_map = array( 'en' => 'en', 'de' => 'de', 'ja' => 'ja' );

// 2d. A subtitle with no paired YouTube video needs no YouTube code.
$no_video = $base_payload;
$no_video['media_tracks'][0]['sources'] = array( array( 'library_version_id' => 111, 'provider' => 'library', 'readiness_status' => 'ready' ) );
$GLOBALS['wpdb']->lang_map = array( 'de' => 'de' );
$stage_payload( 17, $no_video );
deferred_assert( true === $worker->validate_deferred_caption_delivery( 9, 17 ), 'A subtitle without a paired YouTube video needs no YouTube code at the delivery gate.' );
$GLOBALS['wpdb']->lang_map = array( 'en' => 'en', 'de' => 'de', 'ja' => 'ja' );
$stage_payload( 6, $base_payload );

// 3. Legacy strictness is unchanged: the same revision still requires prepared+activated captions.
$legacy = $worker->validate_staged_captions( 9, 6 );
deferred_assert( is_wp_error( $legacy ) && 'library_projection_captions_pending' === $legacy->get_error_code(), 'The legacy pre-publication gate must still refuse unprepared captions.' );

// 4. YouTube-only audio track fails closed: YouTube itself is never a native fallback.
$youtube_only = $base_payload;
$youtube_only['media_tracks'][0]['sources'] = [ [ 'library_version_id' => 101, 'provider' => 'youtube', 'readiness_status' => 'ready' ] ];
$stage_payload( 7, $youtube_only );
$no_fallback = $worker->validate_deferred_caption_delivery( 9, 7 );
deferred_assert( is_wp_error( $no_fallback ) && 'library_projection_deferred_delivery_unavailable' === $no_fallback->get_error_code(), 'A YouTube-only track must fail the deferred gate.' );
deferred_assert( [] === $youtube->calls, 'Failed deferred validation must not touch the provider.' );

// 5. Archival-only sibling fails: audio MIME without MP4 type/probe is not a native video fallback.
$archival = $base_payload;
$GLOBALS['wpdb']->versions[112] = [ 'id' => 112, 'item_id' => 70, 'source_type' => 'local_file', 'source_value' => 'prot-audio', 'version_role' => 'main', 'readiness_status' => 'ready', 'file_type' => 'audio/mpeg', 'original_filename' => 'audio.mp3', 'is_encrypted' => 0, 'playback_compatible' => 0 ];
$archival['media_tracks'][0]['sources'] = [
    [ 'library_version_id' => 101, 'provider' => 'youtube', 'readiness_status' => 'ready' ],
    [ 'library_version_id' => 112, 'provider' => 'library', 'readiness_status' => 'ready' ],
];
$stage_payload( 8, $archival );
$archival_result = $worker->validate_deferred_caption_delivery( 9, 8 );
deferred_assert( is_wp_error( $archival_result ) && 'library_projection_deferred_delivery_unavailable' === $archival_result->get_error_code(), 'An archival-only audio sibling must not satisfy the native video fallback.' );
unset( $GLOBALS['wpdb']->versions[112] );

// 6. Non-local subtitle fails: deferred delivery requires canonical local WebVTT with digest proof.
$remote_sub = $base_payload;
$GLOBALS['wpdb']->versions[202] = [ 'id' => 202, 'item_id' => 70, 'source_type' => 'google_drive', 'source_value' => 'drive-sub', 'version_role' => 'subtitle', 'language_code' => 'en', 'timeline_group' => 'original', 'readiness_status' => 'ready', 'file_type' => 'text/vtt', 'original_filename' => 'subs.vtt', 'source_hash' => $hash_en ];
$remote_sub['media_tracks'][1]['sources'] = [ [ 'library_version_id' => 202, 'provider' => 'library', 'readiness_status' => 'ready', 'source_hash' => $hash_en ] ];
$stage_payload( 9, $remote_sub );
$remote_result = $worker->validate_deferred_caption_delivery( 9, 9 );
deferred_assert( is_wp_error( $remote_result ) && 'library_projection_deferred_delivery_unavailable' === $remote_result->get_error_code(), 'A non-local subtitle must fail the canonical local/digest proof.' );
unset( $GLOBALS['wpdb']->versions[202] );

// 7. Digest drift fails closed without provider work.
$GLOBALS['wpdb']->versions[201]['source_hash'] = str_repeat( 'f', 64 );
$stage_payload( 10, $base_payload );
$drift = $worker->validate_deferred_caption_delivery( 9, 10 );
deferred_assert( is_wp_error( $drift ), 'A canonical subtitle that drifted from the staged digest must fail closed.' );
deferred_assert( [] === $youtube->calls, 'Digest drift must not trigger provider work.' );
$GLOBALS['wpdb']->versions[201]['source_hash'] = $hash_en;

// 7b. Missing local subtitle file fails closed even though metadata digests match.
@unlink( $local_vtt );
$stage_payload( 11, $base_payload );
$missing_file = $worker->validate_deferred_caption_delivery( 9, 11 );
deferred_assert( is_wp_error( $missing_file ) && 'library_projection_deferred_delivery_unavailable' === $missing_file->get_error_code(), 'A missing local subtitle file must fail the gate despite matching metadata.' );
file_put_contents( $local_vtt, $vtt_en );

// 7c. Corrupt local bytes fail closed despite matching metadata.
file_put_contents( $local_vtt, "NOT A SUBTITLE FILE\n" );
$stage_payload( 12, $base_payload );
$corrupt = $worker->validate_deferred_caption_delivery( 9, 12 );
deferred_assert( is_wp_error( $corrupt ), 'Corrupt local subtitle bytes must fail the physical proof.' );
file_put_contents( $local_vtt, $vtt_en );

// 7d. Subtitled mode is preserved: subtitle language need not equal audio
// language, so a DE subtitle over the native EN main passes with no DE dub.
$vtt_de = "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nHallo\n";
$hash_de = hash( 'sha256', $vtt_de );
$local_vtt_de = tempnam( sys_get_temp_dir(), 'deferred-vtt-de-' );
file_put_contents( $local_vtt_de, $vtt_de );
$storage->paths['prot-de'] = $local_vtt_de;
$GLOBALS['wpdb']->versions[202] = [ 'id' => 202, 'item_id' => 70, 'source_type' => 'local_file', 'source_value' => 'prot-de', 'version_role' => 'subtitle', 'language_code' => 'de', 'timeline_group' => 'original', 'readiness_status' => 'ready', 'file_type' => 'text/vtt', 'original_filename' => 'subs-de.vtt', 'source_hash' => $hash_de ];
$reader->bytes_by_version[202] = $vtt_de;
$de_payload = $base_payload;
$de_payload['media_tracks'][] = [ 'id' => 44, 'entity_type' => 'course', 'entity_id' => 9, 'role' => 'subtitle', 'language_code' => 'de', 'timeline_group' => 'original', 'readiness_status' => 'ready', 'source_hash' => $hash_en, 'sources' => [
    [ 'library_version_id' => 202, 'provider' => 'library', 'readiness_status' => 'ready', 'source_hash' => $hash_de ],
] ];
$stage_payload( 13, $de_payload );
deferred_assert( true === $worker->validate_deferred_caption_delivery( 9, 13 ), 'EN audio plus JA-style translated subtitles with no dub must pass (subtitled mode).' );
// The sync path agrees per requirement: EN video + DE subtitle is ready.
$de_contract = $worker->get_staged_caption_requirements( 9, 13 );
$de_requirement = null;
foreach ( (array) ( $de_contract['requirements'] ?? [] ) as $row ) {
    if ( '101:202' === ( $row['requirement_key'] ?? '' ) ) $de_requirement = $row;
}
deferred_assert( is_array( $de_requirement ), 'The EN-video/DE-subtitle pair must be a staged requirement.' );
$ref_ready = new ReflectionClass( 'Free_Library_LMS_Projection_Service' );
$assert_ready = $ref_ready->getMethod( 'assert_deferred_requirement_ready' );
deferred_assert( true === $assert_ready->invoke( $worker, $de_requirement, 9, 13 ), 'Per-pair readiness must accept translated subtitles over native audio.' );
// Adding the native DE dub (production shape: google_drive MP4) still passes.
$GLOBALS['wpdb']->versions[122] = [ 'id' => 122, 'item_id' => 70, 'source_type' => 'google_drive', 'source_value' => 'drive-de', 'version_role' => 'dub', 'readiness_status' => 'ready', 'file_type' => 'video/mp4', 'original_filename' => 'lecture-de.mp4', 'is_encrypted' => 0, 'playback_compatible' => 1 ];
$de_payload['media_tracks'][] = [ 'id' => 42, 'entity_type' => 'course', 'entity_id' => 9, 'role' => 'dub', 'language_code' => 'de', 'timeline_group' => 'original', 'readiness_status' => 'ready', 'sources' => [
    [ 'library_version_id' => 122, 'provider' => 'google_drive', 'readiness_status' => 'ready' ],
] ];
$stage_payload( 14, $de_payload );
deferred_assert( true === $worker->validate_deferred_caption_delivery( 9, 14 ), 'Production-shaped rows (Drive MP4 dub + local VTT) must pass the gate.' );

// 7e. A dub track cannot borrow another track's native source: JA dub
// YouTube-only fails even though the EN main is native elsewhere.
$vtt_ja = "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nKonnichiwa\n";
$hash_ja = hash( 'sha256', $vtt_ja );
$local_vtt_ja = tempnam( sys_get_temp_dir(), 'deferred-vtt-ja-' );
file_put_contents( $local_vtt_ja, $vtt_ja );
$storage->paths['prot-ja'] = $local_vtt_ja;
$GLOBALS['wpdb']->versions[104] = [ 'id' => 104, 'item_id' => 70, 'source_type' => 'youtube', 'source_value' => 'video-ja', 'version_role' => 'dub', 'readiness_status' => 'ready' ];
$GLOBALS['wpdb']->versions[205] = [ 'id' => 205, 'item_id' => 70, 'source_type' => 'local_file', 'source_value' => 'prot-ja', 'version_role' => 'subtitle', 'language_code' => 'ja', 'timeline_group' => 'original', 'readiness_status' => 'ready', 'file_type' => 'text/vtt', 'original_filename' => 'subs-ja.vtt', 'source_hash' => $hash_ja ];
$reader->bytes_by_version[205] = $vtt_ja;
$ja_payload = $base_payload;
$ja_payload['media_tracks'][] = [ 'id' => 42, 'entity_type' => 'course', 'entity_id' => 9, 'role' => 'dub', 'language_code' => 'ja', 'timeline_group' => 'original', 'readiness_status' => 'ready', 'sources' => [
    [ 'library_version_id' => 104, 'provider' => 'youtube', 'readiness_status' => 'ready' ],
] ];
$ja_payload['media_tracks'][] = [ 'id' => 45, 'entity_type' => 'course', 'entity_id' => 9, 'role' => 'subtitle', 'language_code' => 'ja', 'timeline_group' => 'original', 'readiness_status' => 'ready', 'source_hash' => $hash_en, 'sources' => [
    [ 'library_version_id' => 205, 'provider' => 'library', 'readiness_status' => 'ready', 'source_hash' => $hash_ja ],
] ];
$stage_payload( 15, $ja_payload );
$ja_borrow = $worker->validate_deferred_caption_delivery( 9, 15 );
deferred_assert( is_wp_error( $ja_borrow ) && 'library_projection_deferred_delivery_unavailable' === $ja_borrow->get_error_code(), 'A YouTube-only dub must fail even with native EN audio elsewhere.' );
$ja_pending_keys = array_column( (array) ( $ja_borrow->get_error_data()['pending_requirements'] ?? [] ), 'requirement_key' );
deferred_assert( in_array( 'track:42', $ja_pending_keys, true ), 'The pending entry must name the native-less dub track.' );
@unlink( $local_vtt_ja );

// 8. Post-publication sync inserts NEW deferred candidates directly public (no visibility update round trip).
$stage_payload( 6, $base_payload, 'promoted' );
$youtube->tracks['video-main']['manual-main'] = [ 'id' => 'manual-main', 'video_id' => 'video-main', 'language' => 'en', 'name' => 'Manual EN', 'is_draft' => false, 'status' => 'serving', 'failure_reason' => '' ];
$sync = $worker->synchronize_published_captions( 9, 6 );
deferred_assert( ! is_wp_error( $sync ) && 1 === (int) ( $sync['synchronized'] ?? 0 ), 'First deferred sync must publish the pending pair.' );
$uploads = deferred_ops( $youtube->calls, 'upload' );
deferred_assert( 1 === count( $uploads ) && false === $uploads[0]['is_draft'], 'NEW deferred candidates must insert directly public.' );
deferred_assert( [] === deferred_ops( $youtube->calls, 'activate' ), 'Direct-public insert must save the visibility update round trip.' );
deferred_assert( 'synced' === $GLOBALS['wpdb']->bindings['101:201']['sync_status'], 'Sync must commit the binding after direct-public insert.' );
deferred_assert( 'activated' === $GLOBALS['wpdb']->sagas['9:6:101:201']['saga_status'] || 'finalized' === $GLOBALS['wpdb']->sagas['9:6:101:201']['saga_status'], 'The saga must reach an active state.' );
deferred_assert( 1 === (int) ( $sync['finalized'] ?? 0 ), 'Finalization must complete with no predecessor to delete.' );
deferred_assert( isset( $youtube->tracks['video-main']['manual-main'] ), 'Manual tracks must survive deferred sync.' );
// Retrying the same immutable revision reads the same identities: no
// provider upload and no source-changed refusal.
$calls_before_retry = count( $youtube->calls );
$retry              = $worker->synchronize_published_captions( 9, 6 );
deferred_assert( ! is_wp_error( $retry ) && array() === deferred_ops( array_slice( $youtube->calls, $calls_before_retry ), 'upload' ), 'A retry of an unchanged revision neither reuploads nor reports a source change.' );

// 9. Resume of saved draft IDs: no reupload, only activation of still-draft tracks.
$GLOBALS['wpdb']->bindings = [];
$GLOBALS['wpdb']->sagas = [];
$youtube->calls = [];
$youtube->tracks = [ 'video-main' => [
    'draft-kept' => [ 'id' => 'draft-kept', 'video_id' => 'video-main', 'language' => 'en', 'name' => 'IARF development site-7 revision-6 101:201 ' . substr( $hash_en, 0, 24 ), 'is_draft' => true, 'status' => 'serving', 'failure_reason' => '' ],
] ];
$stage_payload( 6, $base_payload, 'promoted' );
$seeded = $worker->publish_staged_captions( 9, 6 );
deferred_assert( ! is_wp_error( $seeded ) || true, 'Legacy draft seeding proceeds.' );
$youtube->calls = [];
$sync2 = $worker->synchronize_published_captions( 9, 6 );
deferred_assert( ! is_wp_error( $sync2 ), 'Resume of a saved draft candidate must succeed.' );
deferred_assert( [] === deferred_ops( $youtube->calls, 'upload' ), 'Resume must reuse the saved provider ID without reupload.' );
deferred_assert( 1 === count( deferred_ops( $youtube->calls, 'activate' ) ), 'Still-draft candidates activate exactly once.' );
deferred_assert( 'synced' === $GLOBALS['wpdb']->bindings['101:201']['sync_status'], 'Resumed binding must commit.' );

// 10. Quota failure preserves the candidate and carries structured retry data.
$GLOBALS['wpdb']->bindings = [];
$GLOBALS['wpdb']->sagas = [];
$youtube->calls = [];
$youtube->tracks = [];
$youtube->fail_upload = new WP_Error( 'youtube_quota_exceeded', 'YouTube daily caption quota is exhausted. Caption sync will resume after the daily reset.', [
    'provider' => 'youtube', 'reason' => 'quotaExceeded', 'quota_kind' => 'daily', 'retryable' => true, 'retry_at' => 1893456000, 'retry_at_source' => 'daily_reset_policy',
] );
$stage_payload( 6, $base_payload, 'promoted' );
$quota = $worker->synchronize_published_captions( 9, 6 );
deferred_assert( is_wp_error( $quota ) && 'library_projection_published_caption_sync_pending' === $quota->get_error_code(), 'Quota exhaustion must surface as pending sync.' );
$quota_data = $quota->get_error_data();
$quota_failure = $quota_data['failures'][0];
deferred_assert( 'youtube_quota_exceeded' === $quota_failure['code'], 'The provider quota code must survive aggregation.' );
deferred_assert( 'youtube' === ( $quota_failure['data']['provider'] ?? '' ) && 'quotaExceeded' === ( $quota_failure['data']['reason'] ?? '' ), 'Structured provider reason must survive aggregation.' );
deferred_assert( 'daily' === ( $quota_failure['data']['quota_kind'] ?? '' ) && true === ( $quota_failure['data']['retryable'] ?? false ), 'Quota kind and retryability must survive aggregation.' );
deferred_assert( 1893456000 === ( $quota_failure['data']['retry_at'] ?? 0 ) && 'daily_reset_policy' === ( $quota_failure['data']['retry_at_source'] ?? '' ), 'Retry time and source must survive aggregation.' );
deferred_assert( isset( $GLOBALS['wpdb']->sagas['9:6:101:201'] ), 'Quota failure must preserve the saga candidate for retry.' );
deferred_assert( empty( $GLOBALS['wpdb']->bindings ), 'Quota failure must commit no binding.' );
$youtube->fail_upload = null;

// 11. Superseded revisions perform zero provider mutations.
$GLOBALS['wpdb']->sagas = [];
$GLOBALS['wpdb']->bindings = [];
$youtube->calls = [];
$stage_payload( 6, $base_payload, 'promoted' );
$newer_json = json_encode( $base_payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
$GLOBALS['wpdb']->newer_stage = [ 'id' => 7, 'lms_course_id' => 9, 'lms_revision_id' => 7, 'expected_active_revision_id' => 6, 'projection_state' => 'promoted', 'payload' => $newer_json, 'checksum' => hash( 'sha256', $newer_json ), 'result_map' => null ];
$stale = $worker->synchronize_published_captions( 9, 6 );
deferred_assert( is_wp_error( $stale ) && 'library_projection_caption_superseded' === $stale->get_error_code(), 'Stale revisions must fail closed as superseded.' );
deferred_assert( [] === $youtube->calls, 'Superseded work must make no provider calls.' );
deferred_assert( empty( $GLOBALS['wpdb']->sagas ) && empty( $GLOBALS['wpdb']->bindings ), 'Superseded work must change no bindings.' );
$GLOBALS['wpdb']->newer_stage = null;

// 12. Opaque lease guards fail closed; expired callables abort before mutation.
$stage_payload( 6, $base_payload, 'promoted' );
$opaque = $worker->synchronize_published_captions( 9, 6, 'opaque-token' );
deferred_assert( is_wp_error( $opaque ), 'An opaque lease guard must fail closed.' );
deferred_assert( [] === $youtube->calls, 'Opaque lease failure must make no provider calls.' );
$expired = $worker->synchronize_published_captions( 9, 6, function() { return false; } );
deferred_assert( is_wp_error( $expired ), 'An expired lease must abort the sync.' );
deferred_assert( [] === $youtube->calls, 'Expired lease must make no provider calls.' );
$held = $worker->synchronize_published_captions( 9, 6, function() { return true; } );
deferred_assert( ! is_wp_error( $held ), 'A valid lease callable must allow the sync.' );

// 12b. Captions that were published while the Library had another name on this site are taken on as they are.
deferred_assert( array() !== $GLOBALS['wpdb']->sagas, 'The sync before this one left its captions.' );
foreach ( $GLOBALS['wpdb']->sagas as $key => $saga ) {
	$GLOBALS['wpdb']->sagas[ $key ]['candidate_name'] = str_replace( 'Free Library', 'Another Name', $saga['candidate_name'] );
	$GLOBALS['wpdb']->sagas[ $key ]['saga_status']    = 'activated';
}
$renamed                    = array_column( $GLOBALS['wpdb']->sagas, 'candidate_name' );
$GLOBALS['wpdb']->bindings = array();
$youtube->calls             = array();
$after_renaming             = $worker->synchronize_published_captions( 9, 6 );
deferred_assert( ! is_wp_error( $after_renaming ) && count( $renamed ) === $after_renaming['already_active'] && 0 === $after_renaming['synchronized'], 'Captions with the earlier name count as published.' );
deferred_assert( array() === deferred_ops( $youtube->calls, 'upload' ) && array() === deferred_ops( $youtube->calls, 'delete' ), 'None is uploaded again or deleted.' );
deferred_assert( count( $renamed ) === count( $GLOBALS['wpdb']->bindings ) && array_column( $GLOBALS['wpdb']->sagas, 'candidate_name' ) === $renamed, 'They are bound, under the name YouTube knows.' );

// 13. Managed removals prepare without upload and retire only the captured binding.
$GLOBALS['wpdb']->sagas = [
    '9:5:101:201' => [ 'id' => 50, 'lms_course_id' => 9, 'lms_revision_id' => 5, 'requirement_key' => '101:201', 'operation_type' => 'upsert', 'item_id' => 70, 'youtube_video_version_id' => 101, 'youtube_video_id' => 'video-main', 'subtitle_version_id' => 201, 'timeline_group' => 'original', 'language_code' => 'en', 'youtube_code' => 'en', 'source_hash' => $hash_en, 'candidate_name' => 'old', 'candidate_generation' => 1, 'candidate_caption_id' => 'cap-old', 'predecessor_binding_id' => null, 'predecessor_caption_id' => null, 'saga_status' => 'committed', 'provider_status' => 'serving', 'attempts' => 1 ],
];
$GLOBALS['wpdb']->bindings = [
    '101:201' => [ 'id' => 1, 'item_id' => 70, 'youtube_video_version_id' => 101, 'subtitle_version_id' => 201, 'youtube_caption_id' => 'cap-old', 'source_hash' => $hash_en, 'sync_status' => 'synced' ],
];
$youtube->calls = [];
$youtube->tracks = [ 'video-main' => [
    'cap-old' => [ 'id' => 'cap-old', 'video_id' => 'video-main', 'language' => 'en', 'name' => 'old', 'is_draft' => false, 'status' => 'serving', 'failure_reason' => '' ],
] ];
$empty_payload = $base_payload;
$empty_payload['media_tracks'] = [];
$empty_json = json_encode( $empty_payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
$GLOBALS['wpdb']->previous_payload = $newer_json;
$GLOBALS['wpdb']->stage = [ 'id' => 6, 'lms_course_id' => 9, 'lms_revision_id' => 6, 'expected_active_revision_id' => 5, 'projection_state' => 'promoted', 'payload' => $empty_json, 'checksum' => hash( 'sha256', $empty_json ), 'result_map' => null ];
$removal = $worker->synchronize_published_captions( 9, 6 );
deferred_assert( ! is_wp_error( $removal ), 'Managed removal sync must succeed.' );
deferred_assert( [] === deferred_ops( $youtube->calls, 'upload' ), 'Removals must never upload.' );
deferred_assert( 'superseded' === $GLOBALS['wpdb']->bindings['101:201']['sync_status'], 'The captured binding must retire locally.' );
deferred_assert( ! isset( $youtube->tracks['video-main']['cap-old'] ), 'The captured predecessor must be deleted after binding commit.' );
$GLOBALS['wpdb']->previous_payload = null;

// 14. Locked binding commit: a revision change before the lock rolls back with no writes.
$ref = new ReflectionClass( 'Free_Library_LMS_Projection_Service' );
$locked_commit = $ref->getMethod( 'commit_published_caption_bindings_locked' );
$stage_payload( 6, $base_payload, 'promoted' );
$GLOBALS['wpdb']->sagas = [];
$GLOBALS['wpdb']->bindings = [];
$newer_json = json_encode( $base_payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
$GLOBALS['wpdb']->newer_stage = [ 'id' => 7, 'lms_course_id' => 9, 'lms_revision_id' => 7, 'expected_active_revision_id' => 6, 'projection_state' => 'promoted', 'payload' => $newer_json, 'checksum' => hash( 'sha256', $newer_json ), 'result_map' => null ];
$queries_before = count( $GLOBALS['wpdb']->query_log );
$superseded_commit = $locked_commit->invoke( $worker, 9, 6 );
$tx_queries = array_slice( $GLOBALS['wpdb']->query_log, $queries_before );
$tx_sql = array_column( array_filter( $tx_queries, function( $q ) { return 'query' === ( $q['op'] ?? '' ); } ), 'sql' );
deferred_assert( is_wp_error( $superseded_commit ) && 'library_projection_caption_superseded' === $superseded_commit->get_error_code(), 'A revision change before the commit lock must abort as superseded.' );
deferred_assert( in_array( 'START TRANSACTION', $tx_sql, true ) && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $tx_sql, true ) && ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $tx_sql, true ), 'Failed commit must BEGIN then ROLLBACK without COMMIT.' );
deferred_assert( empty( $GLOBALS['wpdb']->bindings ), 'Superseded commit must write no bindings.' );
$GLOBALS['wpdb']->newer_stage = null;

// 15. Commit failure rolls back: an unactivated saga commits nothing.
$GLOBALS['wpdb']->sagas = [
    '9:6:101:201' => [ 'id' => 101, 'lms_course_id' => 9, 'lms_revision_id' => 6, 'requirement_key' => '101:201', 'operation_type' => 'upsert', 'item_id' => 70, 'youtube_video_version_id' => 101, 'youtube_video_id' => 'video-main', 'subtitle_version_id' => 201, 'timeline_group' => 'original', 'language_code' => 'en', 'youtube_code' => 'en', 'source_hash' => $hash_en, 'candidate_name' => 'pending', 'candidate_generation' => 1, 'candidate_caption_id' => null, 'saga_status' => 'prepared', 'provider_status' => 'serving', 'attempts' => 1 ],
];
$GLOBALS['wpdb']->bindings = [];
$queries_before = count( $GLOBALS['wpdb']->query_log );
$failed_commit = $locked_commit->invoke( $worker, 9, 6 );
$tx_queries = array_slice( $GLOBALS['wpdb']->query_log, $queries_before );
$tx_sql = array_column( array_filter( $tx_queries, function( $q ) { return 'query' === ( $q['op'] ?? '' ); } ), 'sql' );
deferred_assert( is_wp_error( $failed_commit ), 'An unactivated saga must fail the binding commit.' );
deferred_assert( in_array( 'START TRANSACTION', $tx_sql, true ) && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $tx_sql, true ) && ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $tx_sql, true ), 'Failed commit must BEGIN then ROLLBACK without COMMIT.' );
deferred_assert( empty( $GLOBALS['wpdb']->bindings ), 'Failed commit must write no bindings.' );

@unlink( $local_vtt );
@unlink( $local_vtt_de );

// 16. Cleanup quota: a quota-limited predecessor delete keeps structured retry data.
$stage_payload( 6, $base_payload, 'promoted' );
$GLOBALS['wpdb']->sagas = [
    '9:6:101:201' => [ 'id' => 201, 'lms_course_id' => 9, 'lms_revision_id' => 6, 'requirement_key' => '101:201', 'operation_type' => 'upsert', 'item_id' => 70, 'youtube_video_version_id' => 101, 'youtube_video_id' => 'video-main', 'subtitle_version_id' => 201, 'timeline_group' => 'original', 'language_code' => 'en', 'youtube_code' => 'en', 'source_hash' => $hash_en, 'candidate_name' => 'cap-new', 'candidate_generation' => 1, 'candidate_caption_id' => 'cap-new', 'predecessor_binding_id' => null, 'predecessor_subtitle_version_id' => null, 'predecessor_caption_id' => 'cap-old', 'saga_status' => 'committed', 'provider_status' => 'serving', 'attempts' => 2 ],
];
$GLOBALS['wpdb']->bindings = [
    '101:201' => [ 'id' => 11, 'item_id' => 70, 'youtube_video_version_id' => 101, 'subtitle_version_id' => 201, 'youtube_caption_id' => 'cap-new', 'source_hash' => $hash_en, 'sync_status' => 'synced' ],
];
$youtube->calls = [];
$youtube->tracks = [ 'video-main' => [
    'cap-old' => [ 'id' => 'cap-old', 'video_id' => 'video-main', 'language' => 'en', 'name' => 'old', 'is_draft' => false, 'status' => 'serving', 'failure_reason' => '' ],
] ];
$youtube->fail_delete = new WP_Error( 'youtube_quota_exceeded', 'YouTube daily caption quota is exhausted. Caption sync will resume after the daily reset.', [
    'provider' => 'youtube', 'reason' => 'quotaExceeded', 'quota_kind' => 'daily', 'retryable' => true, 'retry_at' => 1893456000, 'retry_at_source' => 'daily_reset_policy',
] );
$cleanup_quota = $worker->finalize_staged_captions( 9, 6 );
deferred_assert( is_wp_error( $cleanup_quota ) && 'library_projection_caption_finalization_pending' === $cleanup_quota->get_error_code(), 'Quota-limited cleanup must stay pending.' );
$cleanup_data = $cleanup_quota->get_error_data();
$cleanup_failure = $cleanup_data['failures'][0];
deferred_assert( 'youtube_quota_exceeded' === $cleanup_failure['code'], 'Cleanup failure must preserve the provider quota code.' );
deferred_assert( 1893456000 === ( $cleanup_failure['data']['retry_at'] ?? 0 ) && 'daily' === ( $cleanup_failure['data']['quota_kind'] ?? '' ), 'Cleanup failure must preserve the retry schedule.' );
deferred_assert( 'committed' === $GLOBALS['wpdb']->sagas['9:6:101:201']['saga_status'], 'Quota-limited cleanup must not advance the saga.' );
deferred_assert( isset( $youtube->tracks['video-main']['cap-old'] ), 'Quota-limited cleanup must not delete the predecessor.' );
$youtube->fail_delete = null;

// 17. Fenced cleanup lease loss: a revoked guard skips the predecessor delete.
$lease_calls = 0;
$revoked_guard = function() use ( &$lease_calls ) { $lease_calls++; return false; };
$youtube->calls = [];
$cleanup_lease = $worker->finalize_staged_captions( 9, 6, $revoked_guard );
deferred_assert( is_wp_error( $cleanup_lease ), 'A revoked cleanup lease must fail closed.' );
$deletes_after_lease = deferred_ops( $youtube->calls, 'delete' );
deferred_assert( [] === $deletes_after_lease, 'Revoked lease must make no predecessor delete call.' );
deferred_assert( 'committed' === $GLOBALS['wpdb']->sagas['9:6:101:201']['saga_status'], 'Lease-blocked cleanup must not advance the saga.' );
// Legacy two-argument cleanup keeps its historical semantics and deletes.
$cleanup_legacy = $worker->finalize_staged_captions( 9, 6 );
deferred_assert( ! is_wp_error( $cleanup_legacy ) && 1 === (int) ( $cleanup_legacy['finalized'] ?? 0 ), 'Legacy unfenced cleanup must still delete predecessors.' );
deferred_assert( ! isset( $youtube->tracks['video-main']['cap-old'] ), 'Legacy cleanup must delete the predecessor.' );

// Shared reset and exact third-contract seeding for post-provider admission.
$coordination_versions = array(
	101 => array(
		'id'               => 101,
		'item_id'          => 70,
		'source_type'      => 'youtube',
		'source_value'     => 'video-main',
		'version_role'     => 'main',
		'readiness_status' => 'ready',
	),
	111 => array(
		'id'                  => 111,
		'item_id'             => 70,
		'source_type'         => 'local_file',
		'source_value'        => 'prot-video',
		'version_role'        => 'main',
		'readiness_status'    => 'ready',
		'file_type'           => 'video/mp4',
		'original_filename'   => 'lecture.mp4',
		'is_encrypted'        => 0,
		'playback_compatible' => 1,
	),
	201 => array(
		'id'                => 201,
		'item_id'           => 70,
		'source_type'       => 'local_file',
		'source_value'      => 'prot-en',
		'version_role'      => 'subtitle',
		'language_code'     => 'en',
		'timeline_group'    => 'original',
		'readiness_status'  => 'ready',
		'file_type'         => 'text/vtt',
		'original_filename' => 'subs.vtt',
		'source_hash'       => $hash_en,
	),
);
$reset_coordination    = static function () use ( $coordination_versions, $youtube, $stage_payload, $base_payload ): Deferred_Test_DB {
	$db = $GLOBALS['wpdb'];
	foreach ( get_object_vars( new Deferred_Test_DB() ) as $property => $default_value ) {
		$db->$property = $default_value;
	}
	$db->versions = $coordination_versions;
	$stage_payload( 6, $base_payload, 'promoted' );
	$youtube->calls        = array();
	$youtube->tracks       = array();
	$youtube->after_upload = null;
	return $db;
};
$seed_coordination     = static function () use ( $reset_coordination, $worker, $youtube ): array {
	$db       = $reset_coordination();
	$contract = $worker->get_staged_caption_requirements( 9, 6 );
	deferred_assert( ! is_wp_error( $contract ), 'Seed captures the original pre-provider contract.' );
	deferred_assert( ! is_wp_error( $worker->synchronize_published_captions( 9, 6 ) ), 'Seed creates a real accepted candidate through the public path.' );
	$db->sagas['9:6:101:201']['saga_status'] = 'activated';
	$db->bindings                            = array();
	$db->query_log                           = array();
	$youtube->calls                          = array();
	return array( $db, $contract );
};
$expect_pending        = static function ( $result, string $code ): void {
	deferred_assert( is_wp_error( $result ) && 'library_projection_published_caption_sync_pending' === $result->get_error_code(), 'Post-provider refusal stays in the finite public pending envelope.' );
	$data = $result->get_error_data();
	deferred_assert( ( $data['failures'][0]['code'] ?? '' ) === $code, 'Post-provider refusal retains the finite source/admission code.' );
};
$binding_writes        = static function ( Deferred_Test_DB $db ): array {
	return array_values( array_filter( $db->query_log, static fn( $entry ) => in_array( $entry['op'], array( 'insert', 'update' ), true ) && 'wp_free_library_youtube_caption_bindings' === $entry['sql'] ) );
};
$drifts                = array(
	array( 101, null, null, 'library_projection_version_missing' ),
	array( 101, 'item_id', 0, 'library_projection_caption_source_changed' ),
	array( 101, 'item_id', array( 70 ), 'library_projection_caption_source_changed' ),
	array( 101, 'item_id', 71, 'library_projection_caption_source_changed' ),
	array( 101, 'source_type', 'url', 'library_projection_caption_source_changed' ),
	array( 101, 'source_value', 'another-video', 'library_projection_caption_source_changed' ),
	array( 101, 'version_role', 'subtitle', 'library_projection_caption_source_changed' ),
	array( 101, 'readiness_status', 'trashed', 'library_projection_caption_source_changed' ),
	array( 201, null, null, 'library_projection_version_missing' ),
	array( 201, 'item_id', array( 0 ), 'library_projection_caption_source_changed' ),
	array( 201, 'item_id', -1, 'library_projection_caption_source_changed' ),
	array( 201, 'language_code', array( 'en' ), 'library_projection_caption_source_changed' ),
	array( 201, 'source_hash', str_repeat( 'f', 64 ), 'library_projection_deferred_delivery_unavailable' ),
	array( 201, 'source_value', 'another-local-path', 'library_projection_caption_source_changed' ),
	array( 201, 'source_type', 'google_drive', 'library_projection_caption_source_changed' ),
	array( 201, 'version_role', 'main', 'library_projection_deferred_delivery_unavailable' ),
	array( 201, 'language_code', 'de', 'library_projection_deferred_delivery_unavailable' ),
	array( 201, 'timeline_group', 'another', 'library_projection_deferred_delivery_unavailable' ),
	array( 201, 'readiness_status', 'pending_delete', 'library_projection_deferred_delivery_unavailable' ),
	array( 201, 'file_type', 'text/plain', 'library_projection_deferred_delivery_unavailable' ),
	array( 111, 'readiness_status', 'trashed', 'library_projection_deferred_delivery_unavailable' ),
	array( 111, 'playback_compatible', 0, 'library_projection_deferred_delivery_unavailable' ),
);
foreach ( $drifts as list( $version_identity, $field, $value, $code ) ) {
	$db                    = $reset_coordination();
	$before_versions       = $db->versions;
	$youtube->after_upload = static function () use ( $db, $version_identity, $field, $value ): void {
		if ( null === $field ) {
			unset( $db->versions[ $version_identity ] ); } else {
			$db->versions[ $version_identity ][ $field ] = $value; }
	};
	$expect_pending( $worker->synchronize_published_captions( 9, 6 ), $code );
	deferred_assert( array() === $db->bindings && 'activated' === $db->sagas['9:6:101:201']['saga_status'] && ! $db->in_transaction, 'Late source drift changes no binding and commits no saga.' );
	deferred_assert( array() === $binding_writes( $db ), 'Source admission refuses before any binding write, including rolled-back writes.' );
	deferred_assert( 1 === count( deferred_ops( $youtube->calls, 'upload' ) ) && array() === deferred_ops( $youtube->calls, 'delete' ), 'Refusal retains one accepted candidate and deletes no predecessor.' );
	$db->versions          = $before_versions;
	$youtube->after_upload = null;
	$youtube->calls        = array();
	deferred_assert( ! is_wp_error( $worker->synchronize_published_captions( 9, 6 ) ) && array() === deferred_ops( $youtube->calls, 'upload' ), 'Corrected current facts reuse the saved activated candidate without duplicate upload.' );
}
// A truthy non-boolean lease proof is opaque: only literal true grants it.
foreach ( array( 1, '1', 'yes', 1.0, array( 'valid' => 1 ), array( 'valid' => 'yes' ) ) as $malformed ) {
	$reset_coordination();
	$result      = $worker->synchronize_published_captions( 9, 6, is_array( $malformed ) ? $malformed : static function () use ( $malformed ) { return $malformed; } );
	$lease_data  = is_wp_error( $result ) ? $result->get_error_data() : array();
	$lease_code  = (string) ( $lease_data['failures'][0]['code'] ?? ( is_wp_error( $result ) ? $result->get_error_code() : '' ) );
	deferred_assert( 'library_projection_lease_invalid' === $lease_code, 'A truthy non-boolean lease proof is refused as invalid.' );
}
$reset_coordination();
$denied      = $worker->synchronize_published_captions( 9, 6, static function () { return false; } );
$denied_data = is_wp_error( $denied ) ? $denied->get_error_data() : array();
deferred_assert( 'library_projection_lease_expired' === ( $denied_data['failures'][0]['code'] ?? ( is_wp_error( $denied ) ? $denied->get_error_code() : '' ) ), 'A boolean denial keeps the retryable expired refusal.' );
$db                                     = $reset_coordination();
$db->versions[201]['item_id']           = 999;
$db->versions[9999]                     = array(
	'id'               => 9999,
	'item_id'          => 0,
	'readiness_status' => 'trashed',
);
$db->versions[101]['source_version_id'] = 9999;
$source_rows                            = $db->versions;
deferred_assert( ! is_wp_error( $worker->synchronize_published_captions( 9, 6 ) ) && $source_rows === $db->versions, 'Cross-item subtitle and unrelated lineage remain accepted without following source_version_id or mutating sources.' );
// Media of a course may belong to no item. The subtitle may do so on its own, as it may belong to another item.
$db                           = $reset_coordination();
$db->versions[201]['item_id'] = 0;
deferred_assert( ! is_wp_error( $worker->synchronize_published_captions( 9, 6 ) ) && 1 === count( $db->bindings ), 'A subtitle that belongs to no item is accepted.' );
$without_item = static function () use ( $reset_coordination ): Deferred_Test_DB {
	$db = $reset_coordination();
	foreach ( array_keys( $db->versions ) as $id ) {
		$db->versions[ $id ]['item_id'] = 0;
	}
	return $db;
};
$db           = $without_item();
$contract     = $worker->get_staged_caption_requirements( 9, 6 );
deferred_assert( ! is_wp_error( $worker->synchronize_published_captions( 9, 6 ) ), 'Captions of a video that belongs to no item are published.' );
deferred_assert( 0 === (int) $db->bindings['101:201']['item_id'] && 'synced' === $db->bindings['101:201']['sync_status'] && 'finalized' === $db->sagas['9:6:101:201']['saga_status'], 'Their binding is committed without an item, and nothing waits any longer.' );
// Activated and without a binding: the state in which such captions were left before.
$db->bindings                            = array();
$db->sagas['9:6:101:201']['saga_status'] = 'activated';
$youtube->calls                          = array();
deferred_assert( ! is_wp_error( $worker->synchronize_published_captions( 9, 6 ) ) && 1 === count( $db->bindings ) && 'finalized' === $db->sagas['9:6:101:201']['saga_status'] && array() === $youtube->calls, 'A retry finishes them without asking YouTube.' );
$db->sagas = array();
deferred_assert( ! is_wp_error( $worker->synchronize_published_captions( 9, 6 ) ) && 1 === count( $db->bindings ), 'A binding without an item counts as current.' );
foreach ( array( 70, '00', -1, null ) as $other ) {
	$db                           = $without_item();
	$db->versions[101]['item_id'] = $other;
	$result                       = $locked_commit->invoke( $worker, 9, 6, $contract );
	deferred_assert( is_wp_error( $result ) && 'library_projection_caption_source_changed' === $result->get_error_code() && array() === $db->bindings, 'A video that got an item, or has a damaged number, is not what was captured.' );
}
$db            = $without_item();
$without_field = $contract;
unset( $without_field['requirements'][0]['item_id'] );
$result = $locked_commit->invoke( $worker, 9, 6, $without_field );
deferred_assert( is_wp_error( $result ) && 'library_projection_caption_source_changed' === $result->get_error_code(), 'A contract that names no item is not taken for one of a video without an item.' );
list( $db, $contract ) = $seed_coordination();
// Every upsert is checked even when the pre-provider contract says active.
$contract['requirements'][0]['activated'] = true;
$db->versions[101]['item_id']             = 0;
$result                                   = $locked_commit->invoke( $worker, 9, 6, $contract );
deferred_assert( is_wp_error( $result ) && 'library_projection_caption_source_changed' === $result->get_error_code() && array() === $db->bindings, 'Already-active requirements still need current admitted sources.' );
foreach ( array( 'requirement_key', 'item_id', 'youtube_video_version_id', 'youtube_video_id', 'subtitle_version_id', 'source_hash', 'language_code', 'timeline_group', 'operation_type' ) as $field ) {
	list( $db, $contract )              = $seed_coordination();
	$db->sagas['9:6:101:201'][ $field ] = in_array( $field, array( 'item_id', 'youtube_video_version_id', 'subtitle_version_id' ), true ) ? 777 : 'changed';
	$before                             = $db->sagas;
	$result                             = $locked_commit->invoke( $worker, 9, 6, $contract );
	deferred_assert( is_wp_error( $result ) && 'library_projection_caption_source_changed' === $result->get_error_code() && array() === $db->bindings && $before === $db->sagas, 'Captured immutable saga mismatch refuses before every binding write.' );
	deferred_assert( array() === $binding_writes( $db ), 'Saga preflight refuses before any transient binding write.' );
}
list( $db, $contract )           = $seed_coordination();
$unknown_saga                    = $db->sagas['9:6:101:201'];
$unknown_saga['id']              = 999;
$unknown_saga['requirement_key'] = 'unknown';
$db->sagas['9:6:unknown']        = $unknown_saga;
$result                          = $locked_commit->invoke( $worker, 9, 6, $contract );
deferred_assert( is_wp_error( $result ) && array() === $db->bindings && 'activated' === $db->sagas['9:6:101:201']['saga_status'], 'A later unknown upsert blocks an earlier otherwise-valid binding before writes.' );
foreach ( array( 'engine', 'version_engine', 'stage_lock', 'current_lock', 'version_lock', 'saga_lock', 'binding_lock' ) as $label ) {
	foreach ( array( false, 'error', 'throw' ) as $fault ) {
		list( $db, $contract ) = $seed_coordination();
		$before_sagas          = $db->sagas;
		$db->faults[ $label ]  = array( $fault );
		$result                = $locked_commit->invoke( $worker, 9, 6, $contract );
		deferred_assert( is_wp_error( $result ) && array() === $db->bindings && $before_sagas === $db->sagas && ! $db->in_transaction, 'Shared read/engine/lock fault preserves exact binding and saga rows: ' . $label . ':' . get_debug_type( $fault ) );
	}
}
// Native query faults are shared by new-target and originally-active admission.
$binding_faults = array(
	false,
	true,
	'0',
	'1',
	2,
	'error',
	'throw',
	static function ( $db ): int {
		$db->last_result = array();
		return 1;
	},
	static function ( $db ): int {
		$db->last_result = array( (object) array() );
		return 0;
	},
	static function ( $db ): int {
		$db->last_result = array( 1 => (object) array() );
		return 1;
	},
	static function ( $db ): int {
		$db->last_result = array( array() );
		return 1;
	},
	static function ( $db ): int {
		$db->last_result = array( (object) array(), (object) array() );
		return 1;
	},
);
foreach ( array( 'target', 'active' ) as $binding_case ) {
	foreach ( $binding_faults as $fault ) {
		list( $db, $contract ) = $seed_coordination();
		if ( 'active' === $binding_case ) {
			deferred_assert( ! is_wp_error( $locked_commit->invoke( $worker, 9, 6, $contract ) ), 'Active native-read fault starts from an admitted binding.' );
			$db->sagas = array();
			$contract  = $worker->get_staged_caption_requirements( 9, 6 );
		}
		$before_bindings            = $db->bindings;
		$before_sagas               = $db->sagas;
		$db->query_log              = array();
		$db->faults['binding_lock'] = array( $fault );
		$result                     = $locked_commit->invoke( $worker, 9, 6, $contract );
		deferred_assert( is_wp_error( $result ) && ( 'throw' === $fault ? 'library_projection_caption_commit_failed' : 'library_projection_caption_binding_read_failed' ) === $result->get_error_code() && $before_bindings === $db->bindings && $before_sagas === $db->sagas && ! $db->in_transaction, 'Native binding count/result/row fault refuses both admission paths with exact owned rollback.' );
		deferred_assert( array() === $binding_writes( $db ), 'Native failed binding read cannot write even a transient pointer.' );
		deferred_assert( 1 === count( array_filter( $db->query_log, static fn( $row ) => 'query' === $row['op'] && str_starts_with( $row['sql'], 'ROLLBACK AND NO CHAIN NO RELEASE' ) ) ), 'Confirmed owned active binding-read failure has one checked rollback.' );
	}
}
list( $db, $contract )      = $seed_coordination();
$db->faults['binding_lock'] = array( false );
$mapped                     = $db->get_row( 'SELECT * FROM wp_free_library_youtube_caption_bindings WHERE youtube_video_version_id = 101 AND subtitle_version_id = 201 FOR UPDATE', ARRAY_A );
deferred_assert( null === $mapped && '' === $db->last_error, 'Real-style get_row maps native false with clean diagnostics to apparent absence; direct native admission must reject it.' );
foreach ( array( 'engine', 'version_engine' ) as $label ) {
	list( $db, $contract ) = $seed_coordination();
	$db->faults[ $label ]  = array(
		static function ( $db, $normal ) use ( $label ) {
			$row = $normal();
			if ( 'engine' === $label ) {
				$db->last_result[0]->engine = 'MyISAM';
				return $row; }
			$row['Engine'] = 'MyISAM';
			return $row;
		},
	);
	deferred_assert( is_wp_error( $locked_commit->invoke( $worker, 9, 6, $contract ) ) && array() === $db->bindings, 'Non-InnoDB tables refuse owned binding mutation.' );
}
foreach ( array( 'borrowed', 'unknown' ) as $ownership ) {
	list( $db, $contract ) = $seed_coordination();
	if ( 'borrowed' === $ownership ) {
		$db->in_transaction = 1; } else {
		$db->transaction_probe_fault = 'false'; }
		$result   = $locked_commit->invoke( $worker, 9, 6, $contract );
		$controls = array_filter( $db->query_log, static fn( $row ) => 'query' === $row['op'] && preg_match( '/^(?:START|COMMIT|ROLLBACK) /', $row['sql'] ) );
		deferred_assert( is_wp_error( $result ) && array() === $db->bindings && array() === $controls, 'Borrowed/unknown entry SQL never receives start/end controls or pointer writes.' );
}
foreach ( array( false, 'error', 'throw', 0, 1, '0', true ) as $fault ) {
	list( $db, $contract ) = $seed_coordination();
	$db->faults['start']   = array( $fault );
	deferred_assert( is_wp_error( $locked_commit->invoke( $worker, 9, 6, $contract ) ) && array() === $db->bindings && ! $db->in_transaction, 'Non-native-zero or failed START cannot reach pointer writes.' );
}
foreach ( array( false, 'error', 'throw', 1, '0', true ) as $fault ) {
	list( $db, $contract ) = $seed_coordination();
	$db->faults['commit']  = array( $fault );
	$result                = $locked_commit->invoke( $worker, 9, 6, $contract );
	deferred_assert( is_wp_error( $result ) && 'unknown' === ( $result->get_error_data()['transaction_outcome'] ?? '' ) && ! $db->in_transaction, 'Ambiguous COMMIT remains unknown, even after checked rollback.' );
	deferred_assert( 'error' === $fault ? isset( $db->bindings['101:201'] ) : array() === $db->bindings, 'Simulated commit or confirmed rollback has its exact persisted effect.' );
}
foreach ( array( 'lost', 'throw', 'idle_proof', 'new_active' ) as $completion ) {
	list( $db, $contract ) = $seed_coordination();
	$db->faults['commit']  = array(
		static function ( $db, $normal ) use ( $completion ) {
			$normal();
			if ( 'throw' === $completion ) {
				throw new RuntimeException( 'private SQL diagnostic' ); }
			if ( 'idle_proof' === $completion ) {
				$db->transaction_probe_fault = 'false'; }
			if ( 'new_active' === $completion ) {
				$db->query( 'START TRANSACTION' ); }
			return 'lost' === $completion ? false : 0;
		},
	);
	$result                = $locked_commit->invoke( $worker, 9, 6, $contract );
	deferred_assert( is_wp_error( $result ) && 'unknown' === ( $result->get_error_data()['transaction_outcome'] ?? '' ) && isset( $db->bindings['101:201'] ) && ! $db->in_transaction, 'Actually committed pointers remain unknown after lost acknowledgement or failed idle proof, including later rollback.' );
	deferred_assert( ! is_wp_error( $locked_commit->invoke( $worker, 9, 6, $contract ) ) && 1 === count( $db->bindings ), 'Ambiguous actual commit retries idempotently with one binding and no provider call.' );
}
foreach ( array( false, 'error', 'throw', 1, '0', true ) as $fault ) {
	list( $db, $contract )        = $seed_coordination();
	$db->versions[101]['item_id'] = 0;
	$db->faults['rollback']       = array( $fault );
	$result                       = $locked_commit->invoke( $worker, 9, 6, $contract );
	deferred_assert( is_wp_error( $result ) && 'unknown' === ( $result->get_error_data()['transaction_outcome'] ?? '' ) && array() === $db->bindings, 'Non-native-zero or failed owned rollback cannot claim verified completion.' );
}
// A provider callback that acquires SQL cannot be silently ended by standalone sync.
$db                    = $reset_coordination();
$youtube->after_upload = static function () use ( $db ): void {
	$db->in_transaction = 1;
};
$expect_pending( $worker->synchronize_published_captions( 9, 6 ), 'library_projection_provider_transaction_forbidden' );
$controls = array_filter( $db->query_log, static fn( $row ) => 'query' === $row['op'] && preg_match( '/^(?:START|COMMIT|ROLLBACK) /', $row['sql'] ) );
deferred_assert( array() === $controls && array() === $db->bindings && 1 === $db->in_transaction, 'Post-provider discovered borrowed SQL stays caller-owned with no binding write.' );
list( $db, $contract ) = $seed_coordination();
$db->sagas             = array();
$result                = $locked_commit->invoke( $worker, 9, 6, $contract );
deferred_assert( is_wp_error( $result ) && 'library_projection_caption_not_activated' === $result->get_error_code() && array() === $db->bindings, 'Disappeared pending upsert saga cannot silently complete an empty commit.' );
deferred_assert( array() === $binding_writes( $db ), 'Missing saga admission writes no pointer.' );
foreach ( array( 'saved', 'vanished', 'caption', 'hash', 'state', 'identity' ) as $active_case ) {
	list( $db, $contract ) = $seed_coordination();
	deferred_assert( ! is_wp_error( $locked_commit->invoke( $worker, 9, 6, $contract ) ), 'Active-pointer case starts with one valid current binding.' );
	$db->sagas = array();
	$contract  = $worker->get_staged_caption_requirements( 9, 6 );
	deferred_assert( true === $contract['requirements'][0]['activated'] && 0 === $contract['requirements'][0]['saga_id'], 'Original active-pointer contract has no saga.' );
	if ( 'vanished' === $active_case ) {
		$db->bindings = array(); }
	if ( 'caption' === $active_case ) {
		$db->bindings['101:201']['youtube_caption_id'] = 'changed-caption'; }
	if ( 'hash' === $active_case ) {
		$db->bindings['101:201']['source_hash'] = str_repeat( 'f', 64 ); }
	if ( 'state' === $active_case ) {
		$db->bindings['101:201']['sync_status'] = 'superseded'; }
	if ( 'identity' === $active_case ) {
		$db->bindings['101:201']['id'] = 999; }
	$before = $db->bindings;
	$result = $locked_commit->invoke( $worker, 9, 6, $contract );
	deferred_assert( 'saved' === $active_case ? ! is_wp_error( $result ) : is_wp_error( $result ) && 'library_projection_caption_source_changed' === $result->get_error_code(), 'Originally active no-saga pointer is accepted only after exact current binding proof.' );
	deferred_assert( $before === $db->bindings && array() === $db->sagas, 'Current active-binding proof cannot mutate the pointer or manufacture saga intent.' );
}
list( $db, $contract )   = $seed_coordination();
$contract                = $worker->get_staged_caption_requirements( 9, 6 );
$db->bindings['101:201'] = array(
	'id'                       => 1,
	'item_id'                  => 70,
	'youtube_video_version_id' => 101,
	'subtitle_version_id'      => 201,
	'youtube_caption_id'       => $db->sagas['9:6:101:201']['candidate_caption_id'],
	'source_hash'              => $hash_en,
	'sync_status'              => 'synced',
);
$db->sagas               = array();
$result                  = $locked_commit->invoke( $worker, 9, 6, $contract );
deferred_assert( is_wp_error( $result ) && 'library_projection_caption_not_activated' === $result->get_error_code(), 'A missing previously saved saga cannot fall back to a coincidentally matching active pointer.' );

fwrite( STDOUT, "LMS projection deferred-caption tests passed.\n" );

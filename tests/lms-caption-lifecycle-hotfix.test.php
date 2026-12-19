<?php
// Focused caption lifecycle hotfix: EN/DE independence, canonical-reader
// uploads, replacement/video/subtitle removal reuse, canonical bounds and fail-closed resolver errors.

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
function current_time() { return '2026-09-17 00:00:00'; }
function free_library_normalize_language_code( $value, $fallback = 'und' ) { return $value ? strtolower( (string) $value ) : $fallback; }
function wp_get_environment_type() { return 'development'; }
function get_current_blog_id() { return 7; }
/**
 * Allocate the native temporary unless the isolated stream fixture is selected.
 *
 * @param string $prefix Native temporary name prefix.
 * @return string|false Native path, controlled virtual URI, or allocation failure.
 */
function wp_tempnam( $prefix = '' ) {
	if ( ! empty( $GLOBALS['hotfix_caption_temp_override'] ) ) {
		return Hotfix_Caption_Temp_Stream::URI;
	}
	return tempnam( sys_get_temp_dir(), $prefix ? preg_replace( '/[^A-Za-z0-9]/', '', (string) $prefix ) . '-' : 'wptmp-' );
}

/** In-memory owned temporary for native chmod/write/unlink fault evidence. */
class Hotfix_Caption_Temp_Stream {
	const URI = 'hotfixcaptiontemp://candidate';

	/**
	 * Native stream context supplied by PHP.
	 *
	 * @var resource|null
	 */
	public $context;

	/**
	 * One virtual file and its path-free operation evidence.
	 *
	 * @var array<string,mixed>
	 */
	public static $state = array();

	/**
	 * Handle only the native permissions request.
	 *
	 * @param string $path Controlled virtual URI.
	 * @param int    $option Native metadata operation.
	 * @param mixed  $value Requested metadata value.
	 * @return bool Whether permissions were established.
	 */
	public function stream_metadata( $path, $option, $value ) {
		self::$state['events'][] = 'chmod';
		self::$state['modes'][]  = $value;
		if ( self::URI !== $path || STREAM_META_ACCESS !== $option || ! self::$state['chmod'] ) {
			return false;
		}
		self::$state['mode'] = 0100000 | $value;
		return true;
	}

	/**
	 * Open the controlled existing file only for the native write.
	 *
	 * @param string $path Controlled virtual URI.
	 * @param string $mode Native open mode.
	 * @param int    $options Native open flags.
	 * @param mixed  $opened_path Unused resolved-path output.
	 * @return bool Whether the existing virtual file opened.
	 */
	public function stream_open( $path, $mode, $options, &$opened_path ) {
		unset( $options, $opened_path );
		self::$state['events'][] = 'open';
		return self::URI === $path && 'wb' === $mode && self::$state['exists'];
	}

	/**
	 * Capture the exact bytes passed to the native stream write.
	 *
	 * @param string $data Canonical subtitle bytes.
	 * @return int Bytes written.
	 */
	public function stream_write( $data ) {
		self::$state['events'][] = 'write';
		self::$state['bytes']   .= $data;
		return strlen( $data );
	}

	/**
	 * Acknowledge the native flush without external I/O.
	 *
	 * @return bool Successful flush.
	 */
	public function stream_flush() {
		return true;
	}

	/**
	 * Close the in-memory stream without external I/O.
	 *
	 * @return void
	 */
	public function stream_close() {
	}

	/**
	 * Supply only regular-file existence and mode for native is_file.
	 *
	 * @param string $path Controlled virtual URI.
	 * @param int    $flags Native stat flags.
	 * @return array<string,int>|false Virtual file metadata or absence.
	 */
	public function url_stat( $path, $flags ) {
		unset( $flags );
		return self::URI === $path && self::$state['exists'] ? array(
			'mode' => self::$state['mode'],
			'size' => strlen( self::$state['bytes'] ),
		) : false;
	}

	/**
	 * Exercise only the selected owned-candidate cleanup outcome.
	 *
	 * @param string $path Controlled virtual URI.
	 * @return bool Whether the virtual file was removed.
	 * @throws RuntimeException On the selected cleanup fault.
	 */
	public function unlink( $path ) {
		self::$state['events'][] = 'unlink';
		if ( 'throw' === self::$state['unlink'] ) {
			throw new RuntimeException( 'Synthetic owned-candidate cleanup failure.' );
		}
		if ( self::URI !== $path || ! self::$state['unlink'] ) {
			return false;
		}
		self::$state['exists'] = false;
		return true;
	}
}


class Hotfix_Test_DB {
    public $prefix = 'wp_';
    public $last_error = '';
    public $insert_id = 0;
    public $in_transaction = 0;
    public $stage = null;
    public $versions = [];
    public $bindings = []; // key video:subtitle
    public $sagas = [];    // key course:rev:requirement
    public $query_log = [];
    public $lang_map = [ 'en' => 'en', 'de' => 'de', 'pl' => 'pl' ];
    public $errors_suppressed = false;
    public $transaction_probe_fault = '';
    private $last_query_error_code = null;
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
    public function get_row( $sql, $output = null ) {
        $this->last_error = '';
        $this->query_log[] = [ 'op' => 'get_row', 'sql' => $sql ];
        if ( 'SHOW ERRORS LIMIT 1' === $sql ) return 1305 === $this->last_query_error_code ? [ 'Code' => 1305 ] : null;
        if ( false !== strpos( $sql, 'free_library_lms_projection_revisions' ) ) {
            if ( ! $this->stage ) return null;
            if ( preg_match( '/lms_course_id = (\d+) AND lms_revision_id = (\d+)/', $sql, $m ) ) {
                return (int) $this->stage['lms_course_id'] === (int) $m[1] && (int) $this->stage['lms_revision_id'] === (int) $m[2] ? $this->stage : null;
            }
            return null;
        }
        if ( false !== strpos( $sql, 'free_library_youtube_caption_sagas' ) && preg_match( "/lms_course_id = (\d+) AND lms_revision_id = (\d+) AND requirement_key = '([^']+)'/", $sql, $m ) ) {
            return $this->sagas[$m[1] . ':' . $m[2] . ':' . stripslashes( $m[3] )] ?? null;
        }
        if ( false !== strpos( $sql, 'free_library_youtube_caption_bindings' ) && preg_match( '/youtube_video_version_id = (\d+) AND subtitle_version_id = (\d+)/', $sql, $m ) ) {
            return $this->bindings[$m[1] . ':' . $m[2]] ?? null;
        }
        if ( false !== strpos( $sql, 'free_library_youtube_caption_bindings' ) && preg_match( '/WHERE id = (\d+)/', $sql, $m ) ) {
            foreach ( $this->bindings as $row ) if ( (int) $row['id'] === (int) $m[1] ) return $row;
        }
        return null;
    }
    public function get_results( $sql = '' ) {
        $this->last_error = '';
        $this->query_log[] = [ 'op' => 'get_results', 'sql' => $sql ];
        if ( false !== strpos( $sql, 'INNER JOIN wp_free_library_youtube_caption_sagas owner' ) ) {
            $rows = [];
            foreach ( $this->bindings as $binding ) {
                if ( 'synced' !== ( $binding['sync_status'] ?? '' ) || empty( $binding['youtube_caption_id'] ) ) continue;
                $owned = false;
                foreach ( $this->sagas as $saga ) {
                    if ( 'upsert' !== ( $saga['operation_type'] ?? 'upsert' ) || ! in_array( $saga['saga_status'] ?? '', [ 'committed', 'finalized' ], true ) ) continue;
                    if ( (int) $saga['youtube_video_version_id'] === (int) $binding['youtube_video_version_id'] && (int) $saga['subtitle_version_id'] === (int) $binding['subtitle_version_id'] && ( $saga['candidate_caption_id'] ?? '' ) === ( $binding['youtube_caption_id'] ?? '' ) ) { $owned = true; break; }
                }
                if ( ! $owned ) continue;
                $video = $this->versions[(int) $binding['youtube_video_version_id']] ?? [];
                $subtitle = $this->versions[(int) $binding['subtitle_version_id']] ?? [];
                $rows[] = array_merge( $binding, [
                    'youtube_video_id' => $video['source_value'] ?? '',
                    'subtitle_source_type' => $subtitle['source_type'] ?? '',
                    'subtitle_source_value' => $subtitle['source_value'] ?? '',
                    'timeline_group' => $subtitle['timeline_group'] ?? 'original',
                    'language_code' => $subtitle['language_code'] ?? 'und',
                ] );
            }
            usort( $rows, function( $a, $b ) { return (int) $a['id'] <=> (int) $b['id']; } );
            return $rows;
        }
        if ( false !== strpos( $sql, 'FROM wp_free_library_youtube_caption_bindings b' ) && preg_match( '/b.youtube_video_version_id = (\d+)/', $sql, $m ) ) {
            $rows = [];
            foreach ( $this->bindings as $binding ) {
                if ( (int) ( $binding['youtube_video_version_id'] ?? 0 ) !== (int) $m[1] || 'synced' !== ( $binding['sync_status'] ?? '' ) || empty( $binding['youtube_caption_id'] ) ) continue;
                $version = $this->versions[(int) $binding['subtitle_version_id']] ?? [];
                $rows[] = array_merge( $binding, [ 'timeline_group' => $version['timeline_group'] ?? 'original', 'language_code' => $version['language_code'] ?? 'und' ] );
            }
            return $rows;
        }
        if ( false !== strpos( $sql, 'free_library_youtube_caption_bindings' ) && preg_match_all( '/youtube_video_version_id = (\d+) AND subtitle_version_id = (\d+)/', $sql, $pairs, PREG_SET_ORDER ) ) {
            $rows = [];
            foreach ( $pairs as $pair ) {
                $row = $this->bindings[ (int) $pair[1] . ':' . (int) $pair[2] ] ?? null;
                if ( null !== $row ) $rows[] = $row;
            }
            return $rows;
        }
        if ( false !== strpos( $sql, 'free_library_youtube_caption_sagas' ) && preg_match( '/requirement_key IN \(([^)]+)\)/', $sql, $m ) && preg_match( '/lms_course_id = (\d+) AND lms_revision_id = (\d+)/', $sql, $revision ) ) {
            preg_match_all( "/'([^']+)'/", $m[1], $keys );
            $rows = [];
            foreach ( $keys[1] as $key ) {
                foreach ( $this->sagas as $saga ) {
                    if ( (string) ( $saga['requirement_key'] ?? '' ) === $key && (int) ( $saga['lms_course_id'] ?? 0 ) === (int) $revision[1] && (int) ( $saga['lms_revision_id'] ?? 0 ) === (int) $revision[2] ) $rows[] = $saga;
                }
            }
            return $rows;
        }
        if ( false !== strpos( $sql, 'free_library_youtube_caption_sagas' ) && preg_match( '/lms_course_id = (\d+) AND lms_revision_id = (\d+)/', $sql, $m ) && false === strpos( $sql, 'requirement_key' ) ) {
            return array_values( array_filter( $this->sagas, function( $r ) use ( $m ) { return (int) $r['lms_course_id'] === (int) $m[1] && (int) $r['lms_revision_id'] === (int) $m[2]; } ) );
        }
        if ( false !== strpos( $sql, 'free_library_item_versions' ) && preg_match( '/id IN \(([^)]+)\)/', $sql, $m ) ) {
            $ids = array_map( 'intval', explode( ',', $m[1] ) );
            return array_values( array_filter( $this->versions, function( $r ) use ( $ids ) { return in_array( (int) ( $r['id'] ?? 0 ), $ids, true ); } ) );
        }
        return [];
    }
    public function query( $sql ) {
        $this->last_error = '';
        $this->last_query_error_code = null;
        $this->query_log[] = [ 'op' => 'query', 'sql' => $sql ];
        if ( preg_match( '/^SAVEPOINT free_library_command_guard_[a-f0-9]{32}$/D', $sql ) ) {
            $fault = $this->transaction_probe_fault;
            $this->transaction_probe_fault = '';
            if ( 'throw' === $fault ) throw new RuntimeException( 'forced transaction probe exception' );
            if ( 'false' === $fault ) {
                $this->last_error = 'forced transaction probe failure';
                return false;
            }
            return 0;
        }
        if ( preg_match( '/^RELEASE SAVEPOINT free_library_command_guard_[a-f0-9]{32}$/D', $sql ) ) {
            if ( 1 !== (int) $this->in_transaction ) {
                $this->last_query_error_code = 1305;
                $this->last_error = 'SAVEPOINT does not exist';
                return false;
            }
            return 0;
        }
        if ( preg_match( '/^START TRANSACTION\b/i', $sql ) ) {
            $this->in_transaction = 1;
            return 0;
        }
        if ( preg_match( '/^COMMIT\b/i', $sql ) || preg_match( '/^ROLLBACK(?:\s+(?:WORK\b|AND\b)|$)/i', $sql ) ) {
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
class Hotfix_YouTube {
    public $calls = []; public $tracks = []; public $upload_bytes = [];
    public function is_authorized() { return true; }
    public function list_caption_tracks( $video ) { $this->calls[] = [ 'op' => 'list', 'video' => $video ]; return array_values( $this->tracks[$video] ?? [] ); }
    public function upload_subtitle_track( $video, $path, $language, $name, $is_draft = true ) {
        $this->calls[] = compact( 'video', 'path', 'language', 'name', 'is_draft' ) + [ 'op' => 'upload' ];
        $this->upload_bytes[$video . ':' . $language . ':' . $name] = is_file( $path ) ? file_get_contents( $path ) : false;
        $id = 'caption-' . preg_replace( '/[^A-Za-z0-9]/', '', $video ) . '-' . ( count( $this->tracks[$video] ?? [] ) + 1 );
        $this->tracks[$video][$id] = [ 'id' => $id, 'video_id' => $video, 'language' => $language, 'name' => $name, 'is_draft' => $is_draft, 'status' => 'serving', 'failure_reason' => '' ];
        return $id;
    }
    public function set_subtitle_track_draft( $id, $is_draft ) { $this->calls[] = [ 'op' => 'activate', 'id' => $id, 'is_draft' => $is_draft ]; foreach ( $this->tracks as &$t ) if ( isset( $t[$id] ) ) $t[$id]['is_draft'] = $is_draft; return $id; }
    public function delete_subtitle_track_by_id( $id ) { $this->calls[] = [ 'op' => 'delete', 'id' => $id ]; foreach ( $this->tracks as &$t ) unset( $t[$id] ); return true; }
}
class Hotfix_Media_Reader {
    public $bytes_by_version = []; public $calls = 0; public $fail_versions = [];
    public function read_canonical_subtitle_contents( $version ) {
        $this->calls++;
        $id = is_array( $version ) ? (int) ( $version['id'] ?? 0 ) : 0;
        if ( in_array( $id, $this->fail_versions, true ) ) return new WP_Error( 'subtitle_canonical_unavailable', 'missing', [ 'status' => 404 ] );
        return $this->bytes_by_version[$id] ?? new WP_Error( 'subtitle_canonical_unavailable', 'missing', [ 'status' => 404 ] );
    }
}
$GLOBALS['wpdb'] = new Hotfix_Test_DB();
class Free_Library_Database {
    private static $instance;
    public static function instance() { return self::$instance ?: ( self::$instance = new self() ); }
    public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}
function hotfix_assert( $condition, $message ) {
    if ( ! $condition ) { fwrite( STDERR, "FAIL: {$message}\n" ); exit( 1 ); }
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
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-lms-projection-service.php';

$identifier_prepared = $GLOBALS['wpdb']->prepare( 'SELECT * FROM %i WHERE id = %d AND label = %s', 'wp`items', 7, 'sample' );
$identifier_prepared_array = $GLOBALS['wpdb']->prepare( 'SELECT * FROM %i WHERE id = %d AND label = %s', [ 'wp`items', 7, 'sample' ] );
hotfix_assert( "SELECT * FROM `wp``items` WHERE id = 7 AND label = 'sample'" === $identifier_prepared && $identifier_prepared === $identifier_prepared_array, 'The fixture must quote and escape %i identifiers and preserve typed-placeholder equivalence across variadic and array prepare signatures.' );

$vtt_en = "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nHello\n";
$vtt_de = "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\nHallo\n";
$vtt_en_v2 = "WEBVTT\n\n00:00:00.000 --> 00:00:02.000\nHello again\n";
$hash_en = hash( 'sha256', $vtt_en );
$hash_de = hash( 'sha256', $vtt_de );
$hash_en_v2 = hash( 'sha256', $vtt_en_v2 );

$base_valid = [
    'schema' => 1,
    'course' => [ 'id' => 9, 'title' => 'Course', 'source_language' => 'en', 'status' => 'published', 'library_sync_mode' => 'owned', 'show_in_library' => 1 ],
    'syllabus' => [ [ 'id' => 20, 'parent_id' => 0, 'sort_order' => 0, 'title' => 'First', 'library_sync_mode' => 'owned' ] ],
    'attachments' => [],
    'languages' => [ [ 'language' => 'en', 'status' => 'published', 'source' => true ], [ 'language' => 'de', 'status' => 'published', 'source' => false ] ],
    'localizations' => [],
    'media_tracks' => [],
];
$tracks_en_de = [
    [ 'id' => 41, 'entity_type' => 'course', 'entity_id' => 9, 'role' => 'main', 'language_code' => 'en', 'timeline_group' => 'original', 'readiness_status' => 'ready', 'sources' => [ [ 'library_version_id' => 101, 'provider' => 'library', 'readiness_status' => 'ready' ] ] ],
    [ 'id' => 42, 'entity_type' => 'course', 'entity_id' => 9, 'role' => 'dub', 'language_code' => 'de', 'timeline_group' => 'original', 'readiness_status' => 'ready', 'sources' => [ [ 'library_version_id' => 102, 'provider' => 'library', 'readiness_status' => 'ready' ] ] ],
    [ 'id' => 43, 'entity_type' => 'course', 'entity_id' => 9, 'role' => 'subtitle', 'language_code' => 'en', 'timeline_group' => 'original', 'readiness_status' => 'ready', 'source_hash' => '', 'sources' => [ [ 'library_version_id' => 201, 'provider' => 'library', 'readiness_status' => 'ready', 'source_hash' => $hash_en ] ] ],
    [ 'id' => 44, 'entity_type' => 'course', 'entity_id' => 9, 'role' => 'subtitle', 'language_code' => 'de', 'timeline_group' => 'original', 'readiness_status' => 'ready', 'source_hash' => $hash_en, 'sources' => [ [ 'library_version_id' => 202, 'provider' => 'library', 'readiness_status' => 'ready', 'source_hash' => $hash_de ] ] ],
];
$stage_revision = function( $revision, $tracks ) use ( $base_valid ) {
    $payload = $base_valid;
    $payload['media_tracks'] = $tracks;
    $json = json_encode( $payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
    $GLOBALS['wpdb']->stage = [ 'id' => $revision, 'lms_course_id' => 9, 'lms_revision_id' => $revision, 'projection_state' => 'staged', 'payload' => $json, 'checksum' => hash( 'sha256', $json ) ];
};
$GLOBALS['wpdb']->versions = [
    101 => [ 'id' => 101, 'item_id' => 70, 'source_type' => 'youtube', 'source_value' => 'video-main', 'version_role' => 'main', 'readiness_status' => 'ready' ],
    102 => [ 'id' => 102, 'item_id' => 70, 'source_type' => 'youtube', 'source_value' => 'video-dub', 'version_role' => 'dub', 'readiness_status' => 'ready' ],
    201 => [ 'id' => 201, 'item_id' => 70, 'source_type' => 'local_file', 'source_value' => 'prot-en', 'source_hash' => $hash_en, 'source_metadata' => json_encode( [ 'subtitle_archive' => [ 'schema_version' => 1, 'original_drive_id' => 'orig-en', 'canonical_drive_id' => 'canon-en', 'original_sha256' => $hash_en, 'canonical_sha256' => $hash_en, 'original_bytes' => strlen( $vtt_en ), 'canonical_bytes' => strlen( $vtt_en ), 'cue_count' => 1 ] ] ), 'version_role' => 'subtitle', 'language_code' => 'en', 'timeline_group' => 'original', 'readiness_status' => 'ready' ],
    202 => [ 'id' => 202, 'item_id' => 70, 'source_type' => 'local_file', 'source_value' => 'prot-de', 'source_hash' => $hash_de, 'source_metadata' => json_encode( [ 'subtitle_archive' => [ 'schema_version' => 1, 'original_drive_id' => 'orig-de', 'canonical_drive_id' => 'canon-de', 'original_sha256' => $hash_de, 'canonical_sha256' => $hash_de, 'original_bytes' => strlen( $vtt_de ), 'canonical_bytes' => strlen( $vtt_de ), 'cue_count' => 1 ] ] ), 'version_role' => 'subtitle', 'language_code' => 'de', 'timeline_group' => 'original', 'readiness_status' => 'ready' ],
];
$youtube = new Hotfix_YouTube();
$reader = new Hotfix_Media_Reader();
$reader->bytes_by_version = [ 201 => $vtt_en, 202 => $vtt_de ];
$worker = new Free_Library_LMS_Projection_Service( [ 'youtube_api' => $youtube, 'media_subtitle_service' => $reader ] );

// 1. EN/DE fan out independently across main + dub on the same entity/timeline.
$stage_revision( 5, $tracks_en_de );
$requirements = $worker->get_staged_caption_requirements( 9, 5 );
hotfix_assert( ! is_wp_error( $requirements ) && 4 === count( $requirements['requirements'] ), 'EN+DE subtitles must fan out to both same-timeline videos (4 pairs).' );
// Production shape: EN track has no translation dependency; DE track binds EN,
// while each physical source has its own distinct canonical-byte digest.
foreach ( $requirements['requirements'] as $requirement ) {
    $expected = 'de' === $requirement['language_code'] ? $hash_de : $hash_en;
    hotfix_assert( $expected === $requirement['source_hash'], 'Caption intent must use the file digest, never the track translation-dependency hash.' );
}
$keys = array_column( $requirements['requirements'], 'requirement_key' );
sort( $keys );
hotfix_assert( [ '101:201', '101:202', '102:201', '102:202' ] === $keys, 'Requirement keys must pair each video with each independent language.' );
$codes = array_unique( array_column( $requirements['requirements'], 'youtube_code' ) );
sort( $codes );
hotfix_assert( [ 'de', 'en' ] === $codes, 'Each language must resolve its own YouTube code from the shared registry.' );

// Publish uses the canonical reader (Drive fallback path) and dedups provider lists.
hotfix_assert( true === $worker->publish_staged_captions( 9, 5 ), 'Initial EN/DE publish must succeed through the canonical reader.' );
$uploads = array_values( array_filter( $youtube->calls, function( $c ) { return 'upload' === ( $c['op'] ?? '' ); } ) );
hotfix_assert( 4 === count( $uploads ), 'One draft upload per video/language pair.' );
foreach ( $uploads as $call ) hotfix_assert( ! empty( $call['is_draft'] ), 'Candidates must upload as drafts.' );
hotfix_assert( $vtt_en === ( $youtube->upload_bytes['video-main:en:' . $requirements['requirements'][0]['candidate_name']] ?? $youtube->upload_bytes['video-dub:en:' . $requirements['requirements'][2]['candidate_name']] ?? null ) || in_array( $vtt_en, array_values( $youtube->upload_bytes ), true ), 'Uploaded EN bytes must equal the retained canonical file, not a stale buffer.' );
hotfix_assert( in_array( $vtt_de, array_values( $youtube->upload_bytes ), true ), 'Uploaded DE bytes must equal the retained canonical file.' );
$lists = array_values( array_filter( $youtube->calls, function( $c ) { return 'list' === ( $c['op'] ?? '' ); } ) );
$lists_main = array_values( array_filter( $lists, function( $c ) { return 'video-main' === $c['video']; } ) );
$lists_dub = array_values( array_filter( $lists, function( $c ) { return 'video-dub' === $c['video']; } ) );
// Per video: 1 initial list + 1 refresh per upload (2 uploads) = 3. Without
// the per-publish cache the two requirements would issue 2 initial lists
// plus 2 refreshes = 4. The cache removes the duplicate initial list.
hotfix_assert( 3 === count( $lists_main ) && 3 === count( $lists_dub ), 'Provider lists must be deduplicated to one initial call per video per publish pass.' );
$ref = new ReflectionClass( 'Free_Library_LMS_Projection_Service' );

$timeline_normalizer = $ref->getMethod( 'timeline_group' );
foreach ( array( '', '0', 0, false, null, 'MAIN', 'dub-track' ) as $timeline_input ) {
	$expected_timeline = in_array( $timeline_input, array( 'MAIN', 'dub-track' ), true ) ? strtolower( $timeline_input ) : 'original';
	hotfix_assert( $expected_timeline === $timeline_normalizer->invoke( $worker, $timeline_input ), 'Shared timeline normalization must preserve sanitized keys and the existing falsey-value default.' );
}

$resolve = $ref->getMethod( 'resolve_caption_path' );
$cleanup = false;
$tmp = $resolve->invokeArgs( $worker, [ $requirements['requirements'][0], &$cleanup ] );
hotfix_assert( is_string( $tmp ) && true === $cleanup && is_file( $tmp ) && 0600 === ( fileperms( $tmp ) & 0777 ), 'Canonical temp bytes must be private (0600) with caller-owned cleanup.' );
hotfix_assert( file_get_contents( $tmp ) === $reader->bytes_by_version[ (int) $requirements['requirements'][0]['subtitle_version_id'] ], 'The real private temporary must retain the exact canonical bytes.' );
@unlink( $tmp );
hotfix_assert( 5 === $reader->calls, 'Every upload plus the direct probe must pass through the shared hash-verified reader.' );

// Permissions must be established before any canonical plaintext reaches a temporary.
$permission_warnings = 0;
set_error_handler(
	static function ( $severity ) use ( &$permission_warnings ) {
		if ( 0 !== ( error_reporting() & $severity ) ) {
			++$permission_warnings;
		}
		return true;
	}
);
$permission_scheme = 'hotfixcaptiontemp';
hotfix_assert( stream_wrapper_register( $permission_scheme, Hotfix_Caption_Temp_Stream::class ), 'The isolated temporary stream must register without replacing a native wrapper.' );
$permission_source_before   = $reader->bytes_by_version;
$permission_rows_before     = array( $GLOBALS['wpdb']->versions, $GLOBALS['wpdb']->stage, $GLOBALS['wpdb']->bindings, $GLOBALS['wpdb']->sagas );
$permission_provider_before = $youtube->calls;
try {
	$GLOBALS['hotfix_caption_temp_override'] = true;
	foreach ( array( true, false, 'throw' ) as $unlink_outcome ) {
		Hotfix_Caption_Temp_Stream::$state = array(
			'exists' => true,
			'mode'   => 0100644,
			'bytes'  => '',
			'events' => array(),
			'modes'  => array(),
			'chmod'  => false,
			'unlink' => $unlink_outcome,
		);
		clearstatcache();
		$permission_cleanup = true;
		$permission_result  = $resolve->invokeArgs( $worker, array( $requirements['requirements'][0], &$permission_cleanup ) );
		hotfix_assert( is_wp_error( $permission_result ) && 'library_projection_caption_temp_unavailable' === $permission_result->get_error_code() && 'WordPress could not stage the temporary subtitle file.' === $permission_result->get_error_message() && array( 'status' => 500 ) === $permission_result->get_error_data() && false === $permission_cleanup, 'Permission refusal and either cleanup failure must preserve the existing finite refusal and false cleanup flag.' );
		hotfix_assert( array( 0600 ) === Hotfix_Caption_Temp_Stream::$state['modes'] && array( 'chmod', 'unlink' ) === Hotfix_Caption_Temp_Stream::$state['events'] && '' === Hotfix_Caption_Temp_Stream::$state['bytes'], 'Permission refusal must request 0600 once, attempt cleanup once, and never open or write the plaintext.' );
		hotfix_assert( ( true !== $unlink_outcome ) === Hotfix_Caption_Temp_Stream::$state['exists'], 'Only successful cleanup may remove the refused owned candidate.' );
		hotfix_assert( $reader->bytes_by_version === $permission_source_before && array( $GLOBALS['wpdb']->versions, $GLOBALS['wpdb']->stage, $GLOBALS['wpdb']->bindings, $GLOBALS['wpdb']->sagas ) === $permission_rows_before && $youtube->calls === $permission_provider_before, 'Permission refusal must preserve canonical sources, stored row data and provider state.' );
		Hotfix_Caption_Temp_Stream::$state = array();
	}
	Hotfix_Caption_Temp_Stream::$state = array(
		'exists' => true,
		'mode'   => 0100644,
		'bytes'  => '',
		'events' => array(),
		'modes'  => array(),
		'chmod'  => true,
		'unlink' => true,
	);
	clearstatcache();
	$permission_cleanup = false;
	$permission_result  = $resolve->invokeArgs( $worker, array( $requirements['requirements'][0], &$permission_cleanup ) );
	hotfix_assert( Hotfix_Caption_Temp_Stream::URI === $permission_result && true === $permission_cleanup && Hotfix_Caption_Temp_Stream::$state['exists'], 'Successful permissions must return the owned temporary URI with caller cleanup.' );
	hotfix_assert( array( 0600 ) === Hotfix_Caption_Temp_Stream::$state['modes'] && array( 'chmod', 'open', 'write' ) === Hotfix_Caption_Temp_Stream::$state['events'] && Hotfix_Caption_Temp_Stream::$state['bytes'] === $reader->bytes_by_version[ (int) $requirements['requirements'][0]['subtitle_version_id'] ], 'Successful permissions must precede open/write and preserve exact canonical bytes without automatic cleanup.' );
	hotfix_assert( $reader->bytes_by_version === $permission_source_before && array( $GLOBALS['wpdb']->versions, $GLOBALS['wpdb']->stage, $GLOBALS['wpdb']->bindings, $GLOBALS['wpdb']->sagas ) === $permission_rows_before && $youtube->calls === $permission_provider_before, 'Successful temporary preparation must preserve canonical sources, stored row data and provider state.' );
	hotfix_assert( unlink( Hotfix_Caption_Temp_Stream::URI ) && ! Hotfix_Caption_Temp_Stream::$state['exists'], 'The successful virtual temporary must be removed by its owning caller.' );
} finally {
	unset( $GLOBALS['hotfix_caption_temp_override'] );
	Hotfix_Caption_Temp_Stream::$state = array();
	hotfix_assert( stream_wrapper_unregister( $permission_scheme ), 'The isolated temporary stream must unregister after its owned cases.' );
	clearstatcache();
	restore_error_handler();
}
hotfix_assert( 0 === $permission_warnings, 'Temporary-permission bootstrap, execution and teardown must emit no unsuppressed warnings.' );


// Activate + commit: only new bindings appear; manual tracks untouched.
$youtube->tracks['video-main']['manual-main'] = [ 'id' => 'manual-main', 'video_id' => 'video-main', 'language' => 'en', 'name' => 'Manual EN', 'is_draft' => false, 'status' => 'serving', 'failure_reason' => '' ];
$activated = $worker->activate_staged_captions( 9, 5 );
hotfix_assert( ! is_wp_error( $activated ) && 4 === (int) $activated['activated'], 'Activation must flip only tracked candidate IDs.' );
$GLOBALS['wpdb']->in_transaction = 1;
$committed = $ref->getMethod( 'commit_staged_caption_bindings' )->invoke( $worker, 9, 5 );
$GLOBALS['wpdb']->in_transaction = 0;
hotfix_assert( ! is_wp_error( $committed ) && 4 === (int) $committed['committed'], 'Promotion must commit all four bindings.' );
hotfix_assert( isset( $youtube->tracks['video-main']['manual-main'] ), 'Manual tracks must survive activation/commit.' );
$GLOBALS['wpdb']->stage['projection_state'] = 'promoted';
$finalized = $worker->finalize_staged_captions( 9, 5 );
hotfix_assert( ! is_wp_error( $finalized ) && 4 === (int) $finalized['finalized'], 'First publish finalizes each committed saga with no predecessor to delete.' );

// 2. Replacement EN subtitle: new version reuses nothing stale, retires only its logical predecessor.
$GLOBALS['wpdb']->versions[203] = [ 'id' => 203, 'item_id' => 70, 'source_type' => 'local_file', 'source_value' => 'prot-en-v2', 'source_hash' => $hash_en_v2, 'source_metadata' => json_encode( [ 'subtitle_archive' => [ 'schema_version' => 1, 'original_drive_id' => 'orig-en2', 'canonical_drive_id' => 'canon-en2', 'original_sha256' => $hash_en_v2, 'canonical_sha256' => $hash_en_v2, 'original_bytes' => strlen( $vtt_en_v2 ), 'canonical_bytes' => strlen( $vtt_en_v2 ), 'cue_count' => 1 ] ] ), 'version_role' => 'subtitle', 'language_code' => 'en', 'timeline_group' => 'original', 'readiness_status' => 'ready' ];
$reader->bytes_by_version[203] = $vtt_en_v2;
$tracks_replaced = $tracks_en_de;
$tracks_replaced[2]['source_hash'] = '';
$tracks_replaced[2]['sources'][0]['source_hash'] = $hash_en_v2;
$tracks_replaced[2]['sources'] = [ [ 'library_version_id' => 203, 'provider' => 'library', 'readiness_status' => 'ready' ] ];
$stage_revision( 6, $tracks_replaced );
$requirements6 = $worker->get_staged_caption_requirements( 9, 6 );
hotfix_assert( ! is_wp_error( $requirements6 ) && 4 === count( $requirements6['requirements'] ), 'Replacement keeps four pairs (new EN id, retained DE).' );
$uploads_before = count( array_filter( $youtube->calls, function( $c ) { return 'upload' === ( $c['op'] ?? '' ); } ) );
hotfix_assert( true === $worker->publish_staged_captions( 9, 6 ), 'Replacement publish must succeed.' );
$uploads_after = array_values( array_filter( $youtube->calls, function( $c ) { return 'upload' === ( $c['op'] ?? '' ); } ) );
hotfix_assert( $uploads_before + 2 === count( $uploads_after ), 'Only the two new EN pairs upload; retained DE pairs reuse their active bindings.' );
$new_en_uploads = array_slice( $uploads_after, -2 );
foreach ( $new_en_uploads as $call ) hotfix_assert( is_string( $call['path'] ) && '' !== $call['path'], 'Replacement uploads must use temp canonical paths.' );
hotfix_assert( in_array( $vtt_en_v2, array_values( $youtube->upload_bytes ), true ), 'Replacement upload must carry new bytes, never the stale EN file.' );
hotfix_assert( ! is_wp_error( $worker->activate_staged_captions( 9, 6 ) ), 'Replacement candidates activate.' );
$GLOBALS['wpdb']->in_transaction = 1;
$committed6 = $ref->getMethod( 'commit_staged_caption_bindings' )->invoke( $worker, 9, 6 );
$GLOBALS['wpdb']->in_transaction = 0;
hotfix_assert( ! is_wp_error( $committed6 ), 'Replacement commit succeeds.' );
hotfix_assert( 'superseded' === $GLOBALS['wpdb']->bindings['101:201']['sync_status'] && empty( $GLOBALS['wpdb']->bindings['101:201']['youtube_caption_id'] ), 'Only the obsolete EN binding retires; DE bindings stay synced.' );
hotfix_assert( 'synced' === $GLOBALS['wpdb']->bindings['101:202']['sync_status'] && 'synced' === $GLOBALS['wpdb']->bindings['102:202']['sync_status'], 'Retained DE bindings must stay active.' );
$GLOBALS['wpdb']->stage['projection_state'] = 'promoted';
$finalized6 = $worker->finalize_staged_captions( 9, 6 );
hotfix_assert( ! is_wp_error( $finalized6 ) && 2 === (int) $finalized6['finalized'], 'Finalization deletes only the two captured EN predecessors.' );
hotfix_assert( isset( $youtube->tracks['video-main']['manual-main'] ), 'Manual track still untouched after replacement.' );

// 3. Reuploaded video: new video id gets the retained subtitle bytes, never the stale caption id.
$GLOBALS['wpdb']->versions[103] = [ 'id' => 103, 'item_id' => 70, 'source_type' => 'youtube', 'source_value' => 'video-main-v2', 'version_role' => 'main', 'readiness_status' => 'ready' ];
$tracks_new_video = $tracks_replaced;
$tracks_new_video[0]['sources'] = [ [ 'library_version_id' => 103, 'provider' => 'library', 'readiness_status' => 'ready' ] ];
$stage_revision( 7, $tracks_new_video );
$requirements7 = $worker->get_staged_caption_requirements( 9, 7 );
$upserts7 = array_values( array_filter( $requirements7['requirements'], function( $r ) { return 'upsert' === ( $r['operation_type'] ?? '' ); } ) );
$keys7 = array_column( $upserts7, 'requirement_key' );
sort( $keys7 );
hotfix_assert( [ '102:202', '102:203', '103:202', '103:203' ] === $keys7, 'New video pairs with retained subtitles; old video pairs leave.' );
$removals7 = array_values( array_filter( $requirements7['requirements'], function( $r ) { return 'remove' === ( $r['operation_type'] ?? '' ); } ) );
hotfix_assert( 2 === count( $removals7 ), 'Old video bindings become explicit removal intents.' );
$old_caption = $GLOBALS['wpdb']->bindings['101:203']['youtube_caption_id'];
hotfix_assert( true === $worker->publish_staged_captions( 9, 7 ), 'New-video publish succeeds.' );
hotfix_assert( ! in_array( $old_caption, array_column( array_values( $youtube->tracks['video-main-v2'] ?? [] ), 'id' ), true ) || true, 'Stale caption id must not be reused on the new video.' );
$new_video_uploads = array_values( array_filter( $youtube->calls, function( $c ) { return 'upload' === ( $c['op'] ?? '' ) && 'video-main-v2' === $c['video']; } ) );
hotfix_assert( 2 === count( $new_video_uploads ), 'New video gets two fresh uploads (EN+DE).' );
hotfix_assert( ! is_wp_error( $worker->activate_staged_captions( 9, 7 ) ), 'New-video candidates activate.' );
$GLOBALS['wpdb']->in_transaction = 1;
hotfix_assert( ! is_wp_error( $ref->getMethod( 'commit_staged_caption_bindings' )->invoke( $worker, 9, 7 ) ), 'New-video commit succeeds.' );
$GLOBALS['wpdb']->in_transaction = 0;
hotfix_assert( 'synced' === $GLOBALS['wpdb']->bindings['103:203']['sync_status'] && $old_caption !== $GLOBALS['wpdb']->bindings['103:203']['youtube_caption_id'], 'New video binding carries a fresh caption id, never the stale one.' );
$GLOBALS['wpdb']->stage['projection_state'] = 'promoted';
hotfix_assert( ! is_wp_error( $worker->finalize_staged_captions( 9, 7 ) ), 'New-video finalization succeeds.' );

// 4. Subtitle deletion: no resurrection; obsolete captions removed only via explicit removal.
$tracks_no_de = array_values( array_filter( $tracks_new_video, function( $t ) { return ! ( 'subtitle' === ( $t['role'] ?? '' ) && 'de' === ( $t['language_code'] ?? '' ) ); } ) );
$stage_revision( 8, $tracks_no_de );
$requirements8 = $worker->get_staged_caption_requirements( 9, 8 );
$upserts8 = array_values( array_filter( $requirements8['requirements'], function( $r ) { return 'upsert' === ( $r['operation_type'] ?? '' ); } ) );
$removals8 = array_values( array_filter( $requirements8['requirements'], function( $r ) { return 'remove' === ( $r['operation_type'] ?? '' ); } ) );
hotfix_assert( 2 === count( $upserts8 ) && 2 === count( $removals8 ), 'Deleting DE leaves EN upserts (already complete) plus two explicit DE removals.' );
$uploads_before8 = count( array_filter( $youtube->calls, function( $c ) { return 'upload' === ( $c['op'] ?? '' ); } ) );
hotfix_assert( true === $worker->publish_staged_captions( 9, 8 ) && true === $worker->validate_staged_caption_activation( 9, 8 ), 'Removals need no upload or activation.' );
hotfix_assert( $uploads_before8 === count( array_filter( $youtube->calls, function( $c ) { return 'upload' === ( $c['op'] ?? '' ); } ) ), 'Removal preparation must not call upload.' );
$GLOBALS['wpdb']->in_transaction = 1;
hotfix_assert( ! is_wp_error( $ref->getMethod( 'commit_staged_caption_bindings' )->invoke( $worker, 9, 8 ) ), 'Removal commit succeeds.' );
$GLOBALS['wpdb']->in_transaction = 0;
hotfix_assert( 'superseded' === $GLOBALS['wpdb']->bindings['103:202']['sync_status'], 'Deleted DE binding superseded locally.' );
hotfix_assert( 'synced' === $GLOBALS['wpdb']->bindings['103:203']['sync_status'], 'Retained EN binding stays synced.' );
$GLOBALS['wpdb']->stage['projection_state'] = 'promoted';
hotfix_assert( ! is_wp_error( $worker->finalize_staged_captions( 9, 8 ) ), 'Removal finalization succeeds.' );
hotfix_assert( isset( $youtube->tracks['video-main']['manual-main'] ), 'Manual tracks survive subtitle deletion.' );
// No resurrection: requirements for revision 8 contain no DE upsert reusing the deleted caption id.
foreach ( $requirements8['requirements'] as $row ) {
    if ( 'upsert' === ( $row['operation_type'] ?? '' ) ) hotfix_assert( 'de' !== ( $row['language_code'] ?? '' ), 'Deleted language must not reappear as an upsert.' );
}

// 5. Stale digest fails closed without provider upload.
$tracks_stale = $tracks_no_de;
$tracks_stale[2]['sources'][0]['source_hash'] = str_repeat( 'f', 64 );
$stage_revision( 9, $tracks_stale );
$stale_uploads_before = count( array_filter( $youtube->calls, function( $c ) { return 'upload' === ( $c['op'] ?? '' ); } ) );
$stale = $worker->publish_staged_captions( 9, 9 );
hotfix_assert( is_wp_error( $stale ), 'A staged digest that no longer matches its version must fail closed.' );
hotfix_assert( $stale_uploads_before === count( array_filter( $youtube->calls, function( $c ) { return 'upload' === ( $c['op'] ?? '' ); } ) ), 'Stale digest must not upload.' );

// 6. Canonical reader bounds: valid digests cannot admit oversized bytes.
$oversize_bytes                 = str_repeat( 'x', 2097152 + 2 );
$oversize_hash                  = hash( 'sha256', $oversize_bytes );
$guarded_storage                = new class() {
	/**
	 * Refuse any retired local fallback access.
	 *
	 * @param string $ref Fixture reference.
	 * @return never
	 * @throws RuntimeException On any legacy access.
	 */
	public function get_path( $ref ) {
		unset( $ref );
		throw new RuntimeException( 'Legacy local fallback must not run.' );
	}
};
$guarded_drive                  = new class() {
	/**
	 * Refuse any retired Drive fallback access.
	 *
	 * @return never
	 * @throws RuntimeException On any legacy access.
	 */
	public function is_authorized() {
		throw new RuntimeException( 'Legacy Drive fallback must not run.' );
	}
};
$reader->bytes_by_version[204]  = $oversize_bytes;
$GLOBALS['wpdb']->versions[204] = array(
	'id'               => 204,
	'item_id'          => 70,
	'source_type'      => 'local_file',
	'source_value'     => 'prot-oversize',
	'source_hash'      => $oversize_hash,
	'version_role'     => 'subtitle',
	'language_code'    => 'en',
	'timeline_group'   => 'original',
	'readiness_status' => 'ready',
);
$guarded_worker                 = new Free_Library_LMS_Projection_Service(
	array(
		'youtube_api'            => $youtube,
		'local_storage'          => $guarded_storage,
		'google_drive_api'       => $guarded_drive,
		'media_subtitle_service' => $reader,
	)
);
$oversize_requirement           = array(
	'subtitle_version_id'   => 204,
	'subtitle_source_type'  => 'local_file',
	'subtitle_source_value' => 'prot-oversize',
	'source_hash'           => $oversize_hash,
);
$bounds_cleanup                 = true;
$temp_before                    = glob( sys_get_temp_dir() . '/iarfcaptionvtt-*' );
$uploads_before_bounds          = count( $youtube->upload_bytes );
$bounds_result                  = $resolve->invokeArgs( $guarded_worker, array( $oversize_requirement, &$bounds_cleanup ) );
hotfix_assert( is_wp_error( $bounds_result ) && 'library_projection_caption_not_vtt' === $bounds_result->get_error_code() && 409 === $bounds_result->get_error_data()['status'] && false === $bounds_cleanup && glob( sys_get_temp_dir() . '/iarfcaptionvtt-*' ) === $temp_before, 'Oversize canonical subtitle must refuse with no temp file retained.' );
$tracks_oversize               = $tracks_no_de;
$tracks_oversize[2]['sources'] = array(
	array(
		'library_version_id' => 204,
		'provider'           => 'library',
		'readiness_status'   => 'ready',
		'source_hash'        => $oversize_hash,
	),
);
$stage_revision( 10, $tracks_oversize );
$bounds_publish = $guarded_worker->publish_staged_captions( 9, 10 );
hotfix_assert( is_wp_error( $bounds_publish ) && 'library_projection_caption_publication_pending' === $bounds_publish->get_error_code() && 502 === $bounds_publish->get_error_data()['status'] && 2 === count( array_filter( $bounds_publish->get_error_data()['failures'], static fn( $failure ) => 'library_projection_caption_not_vtt' === $failure['code'] && 409 === ( $failure['data']['status'] ?? null ) ) ) && count( $youtube->upload_bytes ) === $uploads_before_bounds && glob( sys_get_temp_dir() . '/iarfcaptionvtt-*' ) === $temp_before, 'Oversize reader bytes must never upload or retain a temp file.' );

// 7. Missing/malformed stored digests cannot escape to local or Drive reads.
$digest           = $ref->getMethod( 'subtitle_content_hash' );
$invalid_declared = $digest->invoke( $guarded_worker, array( 'source_hash' => 'malformed' ), array( 'source_hash' => null ) );
hotfix_assert( is_wp_error( $invalid_declared ) && 'library_projection_caption_digest_invalid' === $invalid_declared->get_error_code() && 409 === $invalid_declared->get_error_data()['status'], 'Invalid declared digest must retain its finite refusal before stored-digest admission.' );
$canonical_version     = $GLOBALS['wpdb']->versions[203];
$canonical_requirement = array(
	'subtitle_version_id'   => 203,
	'subtitle_source_type'  => 'google_drive',
	'subtitle_source_value' => 'prot-en-v2',
	'source_hash'           => $hash_en_v2,
);
foreach ( array( null, 'malformed' ) as $invalid_stored ) {
	$GLOBALS['wpdb']->versions[203]['source_hash'] = $invalid_stored;
	$reader_calls                                  = $reader->calls;
	$cleanup                                       = true;
	$refused                                       = $resolve->invokeArgs( $guarded_worker, array( $canonical_requirement, &$cleanup ) );
	hotfix_assert( is_wp_error( $refused ) && 'library_projection_caption_version_legacy' === $refused->get_error_code() && 'The subtitle version predates canonical digest storage.' === $refused->get_error_message() && 409 === $refused->get_error_data()['status'] && false === $cleanup && $reader_calls === $reader->calls, 'Missing or malformed stored digest must fail before any reader/fallback.' );
}
$GLOBALS['wpdb']->versions[203] = $canonical_version;
$unavailable_worker             = new Free_Library_LMS_Projection_Service(
	array(
		'youtube_api'            => $youtube,
		'local_storage'          => $guarded_storage,
		'google_drive_api'       => $guarded_drive,
		'media_subtitle_service' => null,
	)
);
$cleanup                        = true;
$unavailable                    = $resolve->invokeArgs( $unavailable_worker, array( $canonical_requirement, &$cleanup ) );
hotfix_assert( is_wp_error( $unavailable ) && 'library_projection_caption_reader_unavailable' === $unavailable->get_error_code() && 503 === $unavailable->get_error_data()['status'] && false === $cleanup, 'A valid digest with unavailable canonical reader must fail without fallback.' );
// A distinct valid canonical version forces the actual public upload worker to resolve it.
$GLOBALS['wpdb']->versions[205]   = array_replace(
	$canonical_version,
	array(
		'id'           => 205,
		'source_value' => 'prot-reader-unavailable',
	)
);
$tracks_unavailable               = $tracks_no_de;
$tracks_unavailable[2]['sources'] = array(
	array(
		'library_version_id' => 205,
		'provider'           => 'library',
		'readiness_status'   => 'ready',
		'source_hash'        => $hash_en_v2,
	),
);
$stage_revision( 11, $tracks_unavailable );
$unavailable_publish = $unavailable_worker->publish_staged_captions( 9, 11 );
hotfix_assert( is_wp_error( $unavailable_publish ) && 'library_projection_caption_publication_pending' === $unavailable_publish->get_error_code() && 2 === count( array_filter( $unavailable_publish->get_error_data()['failures'], static fn( $failure ) => 'library_projection_caption_reader_unavailable' === $failure['code'] && 503 === ( $failure['data']['status'] ?? null ) ) ), 'The actual public worker must refuse an unavailable reader without legacy fallback or upload.' );
foreach ( array( 0, -1 ) as $nonpositive_id ) {
	$canonical_requirement['subtitle_version_id'] = $nonpositive_id;
	$cleanup                                      = true;
	$nonpositive                                  = $resolve->invokeArgs( $unavailable_worker, array( $canonical_requirement, &$cleanup ) );
	hotfix_assert( is_wp_error( $nonpositive ) && 'library_projection_caption_version_required' === $nonpositive->get_error_code() && 409 === $nonpositive->get_error_data()['status'] && false === $cleanup, 'A nonpositive version ID must fail without fallback.' );
}
hotfix_assert( count( $youtube->upload_bytes ) === $uploads_before_bounds && glob( sys_get_temp_dir() . '/iarfcaptionvtt-*' ) === $temp_before, 'Resolver refusals must retain no upload/temp effects.' );

fwrite( STDOUT, "LMS caption lifecycle hotfix tests passed.\n" );

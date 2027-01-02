<?php

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

class WP_Error {
    private $code;
    private $message;
    private $data;
    public function __construct( $code, $message, $data = array() ) { $this->code=$code; $this->message=$message; $this->data=$data; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}
function get_option( $name, $fallback = false ) { return $fallback; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function sanitize_text_field( $value ) { return trim( (string)$value ); }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string)$value ) ); }
function wp_unslash( $value ) { return $value; }
function __( $value ) { return $value; }
function free_library_normalize_language_code( $value, $fallback = 'und' ) {
    $value = strtolower( trim( (string) $value ) );
    return preg_match( '/^[a-z]{2,8}(?:-[a-z0-9]{1,8})*$/', $value ) ? $value : $fallback;
}
function get_current_user_id() { return 7; }
function free_library_is_editor_or_admin() { return ! empty( $GLOBALS['fl_media_test_editor'] ); }
function current_time() { return '2026-07-22 12:00:00'; }

class Free_Library_Local_Storage {
    public static function is_protected_reference( $reference ) {
        return is_string( $reference ) && 0 === strpos( $reference, 'protected-local://' );
    }
}

class Free_Library_Database {
    public static function instance() { return new self(); }
    public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Controlled dependency doubles intentionally share this standalone fixture.
/**
 * Controlled unit envelope; the independent native rehearsal proves real policy.
 */
class Free_Library_Policy_Service {
	/**
	 * Admit only this fixture's explicit public source.
	 *
	 * @param object $item Current full source item row.
	 * @return array Controlled canonical-shaped content decision.
	 */
	public static function decide_item_content_read( object $item ): array {
		return array(
			'schema_version' => 1,
			'operation'      => 'content.read',
			'subject'        => array(
				'kind' => 'item',
				'id'   => (int) $item->id,
			),
			'principal'      => array( 'kind' => 'wp_user' ),
			'authority'      => 'canonical_policy_service.item_access',
			'allowed'        => 1 === (int) $item->id && 'public' === $item->visibility,
		);
	}
}
// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound

class FL_Test_WPDB {
	/**
	 * Native-shaped transaction state for reference admission.
	 *
	 * @var bool
	 */
	public bool $transaction_open = false;
	public $inserted              = array();
	public $updates               = array();
	public $target_visibility     = 'public';
	public $target_language       = 'en';
	public $version               = null;
	public $last_error            = '';
	public $last_result           = array();
	public $insert_id             = 0;
	public $suppress_errors       = false;
	public $persisted             = array();
	public function suppress_errors( $value = true ) {
		$previous              = $this->suppress_errors;
		$this->suppress_errors = $value;
		return $previous; }
	public function prepare( $query, ...$args ) {
		foreach ( $args as $arg ) {
			$query = preg_replace_callback(
				'/%[ids]/',
				static function ( $match ) use ( $arg ) {
					if ( '%i' === $match[0] ) {
						return '`' . str_replace( '`', '``', $arg ) . '`';
					}
					return '%d' === $match[0] ? (string) (int) $arg : "'" . addslashes( (string) $arg ) . "'";
				},
				$query,
				1
			);
		}
		return $query;
	}
	public function get_var( $query ) {
		if ( false !== strpos( $query, 'GET_LOCK(' ) || false !== strpos( $query, 'RELEASE_LOCK(' ) ) {
			return 1;
		}
		return null;
	}
	public function get_results( $query, $output = null ) {
		return array();
	}
	/** No recording here has several files. */
	public function get_col( $query ) {
		return array();
	}
	/**
	 * Return the native row shape required by the actual state probe.
	 *
	 * @param string      $query Fixture SQL.
	 * @param string|null $output Requested row shape.
	 * @return array|object|null Native-shaped diagnostic or business row.
	 */
	public function get_row( $query, $output = null ) {
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			return array( 'Code' => 1305 );
		}
		$this->query( $query );
		$row = $this->last_result[0] ?? null;
		return ARRAY_A === $output && is_object( $row ) ? get_object_vars( $row ) : $row;
	}
	public function query( $query ) {
		$this->last_error  = '';
		$this->last_result = array();
		if ( str_starts_with( $query, 'SAVEPOINT free_library_command_guard_' ) ) {
			return 0;
		}
		if ( str_starts_with( $query, 'RELEASE SAVEPOINT free_library_command_guard_' ) ) {
			if ( $this->transaction_open ) {
				return 0;
			}
			$this->last_error = 'Fixture savepoint absent in autocommit.';
			return false;
		}
		if ( in_array( $query, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) {
			$this->transaction_open = 'START TRANSACTION' === $query;
			return 0;
		}
		if ( str_contains( $query, 'information_schema.TABLES' ) ) {
			foreach ( array( 'wp_free_library_items', 'wp_free_library_item_versions' ) as $table ) {
				if ( str_contains( $query, "CAST('" . $table . "' AS BINARY)" ) ) {
					$this->last_result = array(
						(object) array(
							'table_name' => $table,
							'engine'     => 'InnoDB',
						),
					);
					return 1;
				}
			}
			return 0;
		}
		if ( false !== strpos( $query, 'SELECT id,item_id,version_role,language_code,source_type,source_value,source_metadata' ) ) {
			$this->last_result = array(
				(object) array(
					'id'              => 99,
					'item_id'         => 136,
					'version_role'    => 'subtitle',
					'language_code'   => 'de',
					'source_type'     => 'local_file',
					'source_value'    => 'protected-local://items/item_136/subtitles/de-original.vtt',
					'source_metadata' => '{"original_source_type":"google_drive","original_source_value":"legacy-drive-id","legacy_translation":{"id":13}}',
				),
			);
			return 1;
		}
        if ( false !== strpos( $query, 'wp_free_library_items' ) ) {
			if ( str_contains( $query, 'WHERE id = 1 LOCK IN SHARE MODE' ) ) {
				$this->last_result[] = (object) array(
					'id'            => 1,
					'author_id'     => 4,
					'visibility'    => 'public',
					'access_level'  => 'public',
					'sharing_token' => null,
					'extra_data'    => null,
					'lms_mode'      => null,
				);
			}
            if ( preg_match( '/WHERE id = 2(?: |$)/', $query ) ) $this->last_result[] = (object) array( 'id' => 2, 'visibility' => $this->target_visibility, 'language_code' => $this->target_language, 'is_recommendation' => 0 );
            return count( $this->last_result );
        }
        $default = array(
            'id'=>7, 'item_id'=>1, 'author_id'=>4, 'file_type'=>'application/pdf',
            'source_type'=>'google_drive', 'source_value'=>'drive-object', 'is_encrypted'=>0,
            'original_filename'=>'source.pdf', 'language_code'=>'en', 'variant_label'=>'Source',
            'version_role'=>'translated_document', 'is_primary'=>0, 'timeline_group'=>'original',
            'source_version_id'=>null, 'source_metadata'=>null, 'readiness_status'=>'ready',
            'playback_compatible'=>0, 'provider_managed'=>1, 'source_hash'=>'source-hash',
        );
        $rows = $this->persisted;
        $candidate = $this->version ? (array) $this->version : $default;
        $rows[ (int) $candidate['id'] ] = $candidate;
        $where = substr( $query, strpos( $query, 'WHERE' ) );
        preg_match_all( '/\b(id|item_id|source_version_id|source_type|source_value|version_role|language_code|timeline_group|readiness_status)\s*(=|<>)\s*(\d+|\'(?:\\\\.|[^\'])*\')/', $where, $conditions, PREG_SET_ORDER );
        foreach ( $rows as $row ) {
            $matches = true;
            foreach ( $conditions as $condition ) {
                $value = "'" === $condition[3][0] ? stripslashes( substr( $condition[3], 1, -1 ) ) : (int) $condition[3];
                $same = isset( $row[ $condition[1] ] ) && (string) $row[ $condition[1] ] === (string) $value;
                if ( ( '=' === $condition[2] && ! $same ) || ( '<>' === $condition[2] && $same ) ) $matches = false;
            }
            if ( $matches ) $this->last_result[] = (object) $row;
        }
        if ( false !== strpos( $query, 'LIMIT 1' ) ) $this->last_result = array_slice( $this->last_result, 0, 1 );
        return count( $this->last_result );
    }
    public function insert( $table, $data ) {
        $this->inserted[] = array( $table, $data );
        $this->insert_id = 100 + count( $this->inserted );
        $this->persisted[ $this->insert_id ] = array_merge( array( 'id' => $this->insert_id ), $data );
        return 1;
    }
    public function update( $table, $data, $where ) {
        $this->updates[] = array( $table, $data, $where );
        $id = (int) $where['id'];
        if ( $this->version && (int) $this->version->id === $id ) {
            $before = (array) $this->version;
            $this->version = (object) array_merge( $before, $data );
            return $before === (array) $this->version ? 0 : 1;
        }
        if ( ! isset( $this->persisted[ $id ] ) ) return 0;
        $before = $this->persisted[ $id ];
        $this->persisted[ $id ] = array_merge( $before, $data );
        return $before === $this->persisted[ $id ] ? 0 : 1;
    }
}

function fl_assert( $condition, $message ) {
    if ( !$condition ) { fwrite( STDERR, "FAIL: {$message}\n" ); exit( 1 ); }
}

require_once dirname(__DIR__) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php';
require_once dirname(__DIR__) . '/free-library/includes/services/class-free-library-localization-service.php';
/** No file here was made by machine, so none needs the item's statement of rights. */
final class Free_Library_Bibliography_Service {
	public static function rights_cover( $version, $raw ) {
		return array() === Free_Library_Derived_Editions::of_files( array( $version ) );
	}
}
require_once dirname(__DIR__) . '/free-library/includes/services/class-free-library-media-service.php';

$uploads_ref = new ReflectionClass( 'Free_Library_REST_Uploads_Controller' );
$uploads = $uploads_ref->newInstanceWithoutConstructor();
$parse = $uploads_ref->getMethod( 'parse_single_range' );

$full = $parse->invoke( $uploads, '', 100 );
fl_assert( $full === array('start'=>0,'end'=>99,'status'=>200), 'GET without Range must return the full representation.' );
$open = $parse->invoke( $uploads, 'bytes=10-', 100 );
fl_assert( $open === array('start'=>10,'end'=>99,'status'=>206), 'Open byte ranges must resolve through EOF.' );
$suffix = $parse->invoke( $uploads, 'bytes=-15', 100 );
fl_assert( $suffix === array('start'=>85,'end'=>99,'status'=>206), 'Suffix byte ranges must resolve from EOF.' );
fl_assert( is_wp_error($parse->invoke($uploads, 'bytes=0-1,5-6', 100)), 'Multiple ranges must return 416.' );
fl_assert( is_wp_error($parse->invoke($uploads, 'bytes=100-', 100)), 'Unsatisfiable ranges must return 416.' );

class FL_Test_Stream { public function read($length){ return ''; } public function eof(){ return true; } }
class FL_Test_Drive {
    public $content_range = '';
    public function open_file_stream($file_id, $start = null, $end = null){
        return array( 'status'=>206, 'content_length'=>10, 'content_range'=>$this->content_range, 'stream'=>new FL_Test_Stream() );
    }
}
require_once dirname(__DIR__) . '/free-library/includes/services/class-free-library-open-drive-file.php';
$drive = new FL_Test_Drive();
$drive->content_range = 'bytes 10-19/100';
fl_assert( null === ( new Free_Library_Open_Drive_File( $drive, 'file', 100, false ) )->ready( 10, 10 ), 'Matching provider status and Content-Range must be accepted.' );
$drive->content_range = 'bytes 11-20/100';
$invalid = ( new Free_Library_Open_Drive_File( $drive, 'file', 100, false ) )->ready( 10, 10 );
fl_assert( is_wp_error($invalid) && 'gdrive_content_range_mismatch' === $invalid->get_error_code(), 'Mismatched provider Content-Range must be rejected.' );

$controller_source = file_get_contents( dirname(__DIR__) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php' );
fl_assert( false !== strpos($controller_source, "'methods'             => 'GET, HEAD'"), 'Delivery route must support GET and HEAD.' );
$downloads_controller_source = file_get_contents( dirname(__DIR__) . '/free-library/includes/rest-api/class-free-library-rest-downloads-controller.php' );
$drive_method = file_get_contents( dirname(__DIR__) . '/free-library/includes/services/class-free-library-open-drive-file.php' );
fl_assert( false !== strpos($drive_method, 'open_file_stream'), 'Drive delivery must use the direct authenticated stream.' );
fl_assert( false === strpos($drive_method, 'wp_tempnam'), 'Drive playback must not duplicate the response in a temporary file.' );

$localization_ref = new ReflectionClass( 'Free_Library_Localization_Service' );
$localization = $localization_ref->newInstanceWithoutConstructor();
$public_format = $localization_ref->getMethod( 'format_public_localization' );
$public = $public_format->invoke($localization, array(
    'id'=>1, 'item_id'=>2, 'language_code'=>'pl', 'title'=>'working draft', 'description'=>'draft body',
    'source_hash'=>'draft-hash', 'workflow_status'=>'draft', 'content_revision'=>8,
    'published_title'=>'published title', 'published_description'=>'published body',
    'published_source_hash'=>'published-hash', 'published_revision'=>5,
));
fl_assert( 'published title' === $public['title'] && 'published body' === $public['description'], 'Public reads must use last-known-good localized text.' );
fl_assert( 5 === $public['content_revision'] && 'published' === $public['workflow_status'], 'Public reads must expose the published snapshot revision/status.' );

$public_tracks = $localization->build_media_tracks( array(
    array( 'id'=>10, 'version_role'=>'subtitle', 'language_code'=>'pl', 'timeline_group'=>'original', 'readiness_status'=>'pending', 'source_type'=>'local_file', 'source_value'=>'pending.vtt' ),
    array( 'id'=>11, 'version_role'=>'subtitle', 'language_code'=>'de', 'timeline_group'=>'original', 'readiness_status'=>'ready', 'source_type'=>'local_file', 'source_value'=>'ready.vtt' ),
) );
fl_assert( 1 === count($public_tracks) && 'de' === $public_tracks[0]['language'], 'Public media tracks must exclude every unready role.' );
$edit_tracks = $localization->build_media_tracks( array(
    array( 'id'=>10, 'version_role'=>'subtitle', 'language_code'=>'pl', 'timeline_group'=>'original', 'readiness_status'=>'pending', 'source_type'=>'local_file', 'source_value'=>'pending.vtt' ),
    array( 'id'=>12, 'version_role'=>'main', 'language_code'=>'pl', 'timeline_group'=>'original', 'readiness_status'=>'pending', 'source_type'=>'local_file', 'source_value'=>'pending.mp4' ),
), true );
fl_assert( 2 === count($edit_tracks) && 'pending' === $edit_tracks[0]['status'], 'Edit-context media tracks may include unready sources, including an unready main track.' );
$historical_media_versions          = array(
	array(
		'id'               => 401,
		'version_role'     => 'main',
		'language_code'    => 'en',
		'timeline_group'   => 'original',
		'readiness_status' => 'ready',
		'source_type'      => 'youtube',
		'source_value'     => 'AbCdEfGhI_1',
		'is_primary'       => 1,
		'superseded_by'    => 402,
	),
	array(
		'id'               => 402,
		'version_role'     => 'main',
		'language_code'    => 'en',
		'timeline_group'   => 'original',
		'readiness_status' => 'ready',
		'source_type'      => 'youtube',
		'source_value'     => 'JkLmNoPqR_2',
		'is_primary'       => 0,
	),
);
$original_historical_media_versions = $historical_media_versions;
$ordinary_historical_tracks         = $localization->build_media_tracks( $historical_media_versions );
fl_assert(
	1 === count( $ordinary_historical_tracks )
		&& 1 === count( $ordinary_historical_tracks[0]['sources'] )
		&& 402 === $ordinary_historical_tracks[0]['sources'][0]['version_id']
		&& false === $ordinary_historical_tracks[0]['is_primary'],
	'Ordinary tracks must omit superseded versions and their primary marker.'
);
fl_assert(
	$original_historical_media_versions === $historical_media_versions,
	'Building ordinary tracks must preserve the original version history.'
);
$edit_historical_tracks = $localization->build_media_tracks( $historical_media_versions, true );
fl_assert(
	1 === count( $edit_historical_tracks )
		&& 1 === count( $edit_historical_tracks[0]['sources'] )
		&& 402 === $edit_historical_tracks[0]['sources'][0]['version_id']
		&& false === $edit_historical_tracks[0]['is_primary'],
	'Edit-context tracks must omit superseded versions and their primary marker.'
);
fl_assert(
	$original_historical_media_versions === $historical_media_versions,
	'Building edit-context tracks must preserve the original version history.'
);
$role_tracks = $localization->build_media_tracks(
	array(
		array(
			'id'               => 12,
			'version_role'     => 'translated_document',
			'language_code'    => 'de',
			'timeline_group'   => 'original',
			'readiness_status' => 'ready',
			'source_type'      => 'local_file',
			'source_value'     => 'translated.pdf',
		),
		array(
			'id'               => 13,
			'version_role'     => 'translation',
			'language_code'    => 'fr',
			'timeline_group'   => 'original',
			'readiness_status' => 'ready',
			'source_type'      => 'local_file',
			'source_value'     => 'legacy-translation.pdf',
		),
	)
);
fl_assert(
	1 === count( $role_tracks )
		&& 'translated_document' === $role_tracks[0]['role']
		&& 12 === $role_tracks[0]['sources'][0]['version_id'],
	'Localization keeps canonical translated documents and skips the retired translation role.'
);

$available_languages_method = $localization_ref->getMethod( 'build_available_languages' );
$coverage = $available_languages_method->invoke( $localization, 'en', array(), array(
    array( 'role'=>'main', 'language'=>'en', 'timeline_group'=>'original', 'status'=>'ready', 'sources'=>array() ),
    array( 'role'=>'subtitle', 'language'=>'de', 'timeline_group'=>'original', 'status'=>'ready', 'sources'=>array() ),
    array( 'role'=>'dub', 'language'=>'pl', 'timeline_group'=>'original', 'status'=>'ready', 'sources'=>array() ),
) );
$coverage_by_language = array_column( $coverage, null, 'language' );
fl_assert( true === $coverage_by_language['en']['audio'] && 'text' === $coverage_by_language['en']['delivery_level'], 'A source/main audio track must not be advertised as dubbed.' );
fl_assert( true === $coverage_by_language['de']['subtitles'] && 'subtitled' === $coverage_by_language['de']['delivery_level'], 'Subtitle-only coverage must remain subtitled.' );
fl_assert( true === $coverage_by_language['pl']['audio'] && 'dubbed' === $coverage_by_language['pl']['delivery_level'], 'Only an actual dub track may advertise dubbed delivery.' );

$GLOBALS['fl_media_test_editor'] = true;
$GLOBALS['wpdb'] = new FL_Test_WPDB();
$media_ref = new ReflectionClass( 'Free_Library_Media_Service' );
$media = $media_ref->newInstanceWithoutConstructor();
$linked = $media->save_versions( 2, array( array( 'id'=>7 ) ) );
fl_assert( true === $linked && 1 === count($GLOBALS['wpdb']->inserted), 'Cross-item assignment must create one target reference row.' );
$linked_row = $GLOBALS['wpdb']->inserted[0][1];
fl_assert( 2 === $linked_row['item_id'] && 7 === $linked_row['source_version_id'] && 0 === $linked_row['provider_managed'], 'The target reference must retain source identity without taking provider ownership.' );
fl_assert( 'en' === $linked_row['language_code'], 'A cross-item reference with an omitted language must retain the existing canonical version language.' );
fl_assert( empty($GLOBALS['wpdb']->updates), 'Cross-item assignment must never move or rewrite the canonical source row.' );
fl_assert( false === $GLOBALS['wpdb']->transaction_open, 'Cross-item reference must close its owned transaction.' );

$GLOBALS['wpdb']->target_visibility = 'private';
$GLOBALS['fl_media_test_editor'] = false;
$GLOBALS['wpdb']->version = (object) array(
    'id'=>8, 'item_id'=>900, 'author_id'=>8, 'file_type'=>'application/pdf',
    'source_type'=>'local_file', 'source_value'=>'items/item_900/public.pdf', 'is_encrypted'=>0,
    'original_filename'=>'public.pdf', 'language_code'=>'en', 'variant_label'=>'Foreign',
    'version_role'=>'main', 'is_primary'=>1, 'timeline_group'=>'original', 'source_version_id'=>null,
    'source_metadata'=>null, 'readiness_status'=>'ready', 'playback_compatible'=>1,
    'provider_managed'=>1, 'source_hash'=>'foreign-source',
);
$foreign_private = $media->save_versions( 2, array( array( 'id'=>8 ) ) );
fl_assert( is_wp_error( $foreign_private ) && 'rest_forbidden_version_reference' === $foreign_private->get_error_code(), 'A foreign version must retain its authorization error before private-storage classification.' );

$GLOBALS['wpdb']->version = clone $GLOBALS['wpdb']->version;
$GLOBALS['wpdb']->version->id = 9;
$GLOBALS['wpdb']->version->item_id = 0;
$GLOBALS['wpdb']->version->author_id = 7;
$staged_public = $media->save_versions( 2, array( array( 'id'=>9 ) ) );
fl_assert( is_wp_error( $staged_public ) && 'free_library_private_storage_transition_required' === $staged_public->get_error_code(), 'An authorized public-backed staged version must not attach to a private item.' );

$GLOBALS['wpdb']->version = clone $GLOBALS['wpdb']->version;
$GLOBALS['wpdb']->version->id = 10;
$GLOBALS['wpdb']->version->source_value = 'protected-local://items/staging/private.pdf';
$GLOBALS['wpdb']->target_language = 'pl';
$staged_private = $media->save_versions( 2, array( array( 'id'=>10 ) ) );
fl_assert( true === $staged_private, 'An authorized protected staged version may attach to a private item under the shared storage lock.' );
fl_assert( 'pl' === $GLOBALS['wpdb']->updates[ count( $GLOBALS['wpdb']->updates ) - 1 ][1]['language_code'], 'A staged version with no language inherits the normalized target item language.' );

$GLOBALS['wpdb']->version = clone $GLOBALS['wpdb']->version;
$GLOBALS['wpdb']->version->id = 11;
$GLOBALS['wpdb']->version->source_value = 'protected-local://items/staging/explicit-language.pdf';
$explicit_language = $media->save_versions( 2, array( array( 'id' => 11, 'language_code' => 'DE' ) ) );
fl_assert( true === $explicit_language && 'de' === $GLOBALS['wpdb']->updates[ count( $GLOBALS['wpdb']->updates ) - 1 ][1]['language_code'], 'An explicitly supplied language keeps the existing normalization path.' );

$GLOBALS['wpdb']->version = clone $GLOBALS['wpdb']->version;
$GLOBALS['wpdb']->version->id = 12;
$GLOBALS['wpdb']->version->item_id      = 0;
$GLOBALS['wpdb']->version->source_value = 'protected-local://items/staging/unknown-language.pdf';
$GLOBALS['wpdb']->target_language = 'not a valid language';
$invalid_item_language = $media->save_versions( 2, array( array( 'id' => 12 ) ) );
fl_assert( true === $invalid_item_language && 'und' === $GLOBALS['wpdb']->updates[ count( $GLOBALS['wpdb']->updates ) - 1 ][1]['language_code'], 'An absent or invalid target item language falls back to und.' );

require_once dirname(__DIR__) . '/free-library/includes/services/class-free-library-reconciliation.php';
$legacy_lookup = new ReflectionMethod( 'Free_Library_Reconciliation', 'find_legacy_version_id' );
$existing_legacy_version = $legacy_lookup->invoke( null, 'wp_free_library_item_versions', array(
    'id' => 13,
    'item_id' => 136,
    'source_type' => 'google_drive',
    'source_value' => 'legacy-drive-id',
), 'subtitle', 'de' );
fl_assert( 99 === $existing_legacy_version, 'A canonicalized legacy subtitle must be recognized by its retained source lineage on repeat apply.' );

$localization_routes = file_get_contents( dirname(__DIR__) . '/free-library/includes/rest-api/class-free-library-rest-localizations-controller.php' );
fl_assert( false !== strpos($localization_routes, '/unpublish'), 'Unpublish must have a distinct endpoint.' );
fl_assert( false !== strpos($localization_routes, 'publish_localization_permissions_check'), 'Unpublish must use manager-level permission checking.' );
fl_assert( false !== strpos($localization_routes, 'require_localization_feature') && false !== strpos($localization_routes, 'read_item_permissions_check'), 'Localization routes must enforce rollout and parent-item access gates.' );
$read_permission_start = strpos( $localization_routes, 'private function read_item_permissions_check' );
$read_permission_end = false !== $read_permission_start
    ? strpos( $localization_routes, 'private function require_migration', $read_permission_start )
    : false;
$read_permission_source = false !== $read_permission_start && false !== $read_permission_end
    ? substr( $localization_routes, $read_permission_start, $read_permission_end - $read_permission_start )
    : '';
fl_assert( false !== strpos( $read_permission_source, 'Free_Library_Policy_Service::decide_item_metadata_view' ), 'Public localization access must consume the canonical metadata policy service.' );
fl_assert( false === strpos( $read_permission_source, 'free_library_can_user_access_item' ), 'Public localization access must not bypass the canonical metadata policy service.' );

$media_source = file_get_contents( dirname(__DIR__) . '/free-library/includes/services/class-free-library-media-service.php' );
$cron_source = file_get_contents( dirname(__DIR__) . '/free-library/free-library.php' );
$migration_source = file_get_contents( dirname(__DIR__) . '/free-library/includes/core/class-free-library-migration.php' );
$read_source = file_get_contents( dirname(__DIR__) . '/free-library/includes/services/class-free-library-item-read-service.php' );
$uploads_source = file_get_contents( dirname(__DIR__) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php' );
$reconciliation_source = file_get_contents( dirname(__DIR__) . '/free-library/includes/services/class-free-library-reconciliation.php' );
$helpers_source = file_get_contents( dirname(__DIR__) . '/free-library/includes/free-library-helpers.php' );
fl_assert(
	1 === preg_match( '/delete_subtitle_track_by_id\(\s*\$binding\[\s*\'youtube_caption_id\'\s*\]\s*\)/', $cron_source ),
	'Deletes may target only the stored managed caption ID.'
);
fl_assert(
	1 === preg_match( "/'sync_status'\s*=>\s*\\\$retry_count\s*>=\s*4\s*\?\s*'delete_failed'\s*:\s*'pending_delete'/", $cron_source ),
	'Failed managed-caption deletion must remain retryable.'
);
fl_assert( false === strpos(substr($media_source, strpos($media_source, 'public function delete_versions'), strpos($media_source, 'public function delete_all_media_for_item') - strpos($media_source, 'public function delete_versions')), 'delete_subtitle_track('), 'Version deletion must never delete captions by language.' );
fl_assert( false !== strpos($media_source, 'enforce_canonical_subtitle'), 'Subtitle writes must supersede duplicate logical tracks.' );
fl_assert( false !== strpos($uploads_source, "'original_source_hash'") && false !== strpos($uploads_source, "'original_format'") && false !== strpos($uploads_source, "'canonical_source_hash'"), 'SRT/VTT canonicalization must retain the uploaded timed-text lineage and canonical hash.' );
fl_assert( false !== strpos($media_source, '$successor_id') && false !== strpos($media_source, '$provider_managed = 0;') && false !== strpos($media_source, 'is_same_asset_reference'), 'Deleting a canonical version must preserve provider assets still used by same-asset references without transferring translated-asset ownership.' );
fl_assert( false !== strpos($cron_source, '$seen_subtitles'), 'Caption fan-out must select one canonical subtitle per language/timeline.' );
fl_assert(
	false !== strpos( $cron_source, 'SHOW COLUMNS FROM %i LIKE %s' )
		&& false !== strpos( $cron_source, 'delete_versions' )
		&& false !== strpos( $cron_source, 'finalize_pending_deletions' ),
	'Staged garbage collection must delegate ownership-aware deletion to the durable media lifecycle.'
);
fl_assert( false !== strpos($media_source, 'if ( ! $is_private )'), 'Private Drive uploads must not receive anyone:reader permission.' );
fl_assert( false === strpos($migration_source, 'substr($item->book_language'), 'Legacy migration must preserve full BCP 47 tags.' );
fl_assert( false !== strpos($read_source, "readiness_status = 'ready'") && false !== strpos($read_source, "status = 'publish'"), 'Public child and version reads must filter publication/readiness state.' );
fl_assert( false !== strpos( $downloads_controller_source, '\'publish\' !== $item->status' ), 'Ordinary download authorization retains its parent-publication guard.' );
// Version readiness is covered behaviorally by lms-download-permissions.test.php
// and the native item-read-sql-rehearsal.php permission/resolver cases.
// Import quarantine and subtitle conversion are exercised by reconciliation-youtube-regression.php.
fl_assert( false !== strpos($reconciliation_source, 'find_legacy_version_id') && false !== strpos($reconciliation_source, "'legacy_translation'"), 'Legacy translation backfill lacks a stable idempotency marker and canonical-source lookup.' );
fl_assert( false !== strpos($reconciliation_source, '$drive_failed') && false !== strpos($reconciliation_source, 'lms_projection_revisions'), 'Verification must fail for provider audit errors or missing projection schema.' );
fl_assert( false !== strpos($reconciliation_source, 'drive_versions_quarantined') && false !== strpos($reconciliation_source, "'provider_managed' => 0") && false !== strpos($reconciliation_source, 'no remote asset was deleted'), 'Provider-aware apply must quarantine missing Drive versions without taking ownership or deleting remote assets.' );
fl_assert( false === strpos($media_source, "mb_convert_encoding( \$content, 'UTF-8', 'auto' )"), 'Subtitle conversion must not emit auto-detection warnings for invalid legacy bytes.' );
fl_assert(
	false !== strpos( $reconciliation_source, "'free_library_localization_migration_pending' => 'no'" )
	&& false !== strpos( $reconciliation_source, 'self::promote_reconciliation_option( $name, $value )' )
	&& 1 === preg_match( '/get_option\s*\(\s*\'free_library_localization_migration_pending\'\s*,\s*\'no\'\s*\)/', $helpers_source ),
	'A successful controlled verification must open the migration gate explicitly.'
);

fwrite( STDOUT, "Localization/media regression tests passed.\n" );

<?php

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_PLUGIN_DIR', dirname( __DIR__ ) . '/free-library/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'DAY_IN_SECONDS', 86400 );
define( 'GB_IN_BYTES', 1024 * 1024 * 1024 );

final class WP_Error {
    private $code;
    private $message;
    private $data;

    public function __construct( $code, $message = '', $data = array() ) {
        $this->code = $code;
        $this->message = $message;
        $this->data = $data;
    }

    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
    public function get_error_data() { return $this->data; }
}

final class WP_REST_Response {
    public $data;
    public $status;

    public function __construct( $data, $status = 200 ) {
        $this->data = $data;
        $this->status = (int) $status;
    }
}

final class GDrive_Adoption_Request {
    private $params;

	/**
	 * Recorded request mutations, in the order they were attempted.
	 *
	 * @var array<int,array{0:mixed,1:mixed}>
	 */
	public $set_params = array();

	/**
	 * Parameter name whose mutation should throw, when configured.
	 *
	 * @var string|null
	 */
	public $throw_on_set_param = null;

    public function __construct( array $params ) { $this->params = $params; }
    public function get_param( $name ) { return $this->params[ $name ] ?? null; }
	/**
	 * Return ordinary request parameters, excluding file data.
	 *
	 * @return array<string,mixed> Request parameters.
	 */
	public function get_params() {
		return $this->params;
	}
	public function set_param( $name, $value ) {
		$this->set_params[] = array( $name, $value );
		if ( $name === $this->throw_on_set_param ) {
			throw new RuntimeException( 'private preparation exception' );
		}
		$this->params[ $name ] = $value;
	}
}

final class Free_Library_REST_API {
    public static function instance() { return new self(); }
    public function get_namespace() { return 'free-library/v1'; }
}

final class Free_Library_Database {
    public static function instance() { return new self(); }
    public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}

final class GDrive_Adoption_Details {
    private $id;
    private $name;
    private $mime;
    private $size;
    private $trashed;
    private $parents;

    public function __construct( $id, $name, $mime, $size, array $parents, $trashed = false ) {
        $this->id = $id;
        $this->name = $name;
        $this->mime = $mime;
        $this->size = $size;
        $this->parents = $parents;
        $this->trashed = $trashed;
    }

    public function getId() { return $this->id; }
    public function getName() { return $this->name; }
    public function getMimeType() { return $this->mime; }
    public function getSize() { return $this->size; }
    public function getTrashed() { return $this->trashed; }
    public function getParents() { return $this->parents; }
}

final class Free_Library_Google_Drive_API {
	public static $instance;
	public $details       = array();
	public $calls         = array();
	public $deleted       = array();
	public $authorized    = true;
	public $details_error = null;
	/**
	 * One-shot provider-return drift hook.
	 *
	 * @var callable|null
	 */
	public $after_details = null;

	public static function instance() {
		return self::$instance; }
	public function is_authorized() {
		return $this->authorized; }
	public function get_file_details( $id, $fields ) {
		$this->calls[] = array( (string) $id, (string) $fields );
		if ( $this->details_error instanceof WP_Error ) {
			return $this->details_error;
		}
		$result = $this->details[ (string) $id ] ?? new WP_Error( 'provider_failed', 'private provider detail' );
		if ( 'drive-file' === $id && is_callable( $this->after_details ) ) {
			$hook                = $this->after_details;
			$this->after_details = null;
			$hook();
		}
		return $result;
	}
	public function delete_file( $id ) {
		$this->deleted[] = (string) $id;
		return true; }
}

final class Free_Library_LMS_Authoring_Adapter {
	public static $context;

	public static function preflight_media_upload( $course_id, $entity_type, $entity_id, $role, $language, $timeline, $revision, $user_id ) {
		return self::$context;
	}
}

final class GDrive_Adoption_WPDB {
	/**
	 * Successful original named-lock acquisitions.
	 *
	 * @var int
	 */
	public $lock_calls             = 0;
	public $prepared_args          = array();
	public $suppress_errors        = false;
	public $rows                   = array();
	public $insert_id              = 0;
	public $last_error             = '';
	public $lock_result            = '1';
	public $cleanup_query_failure  = false;
	public $capacity_query_failure = false;
	/**
	 * Whether the capacity query should throw.
	 *
	 * @var bool
	 */
	public $throw_capacity = false;
	public $capacity_count = null;
	public $capacity_limit = 10;
	public $insert_calls   = 0;
	public $capacity_calls = 0;
	public $release_calls  = 0;
	public $queries        = array();

	/**
	 * Preserve the caller suppression state.
	 *
	 * @param bool $value Requested suppression.
	 * @return bool Prior suppression.
	 */
	public function suppress_errors( $value = true ) {
		$previous              = $this->suppress_errors;
		$this->suppress_errors = $value;
		return $previous;
	}

	public function prepare( $query, ...$args ) {
		$this->queries[]                        = array( 'prepare', (string) $query, $args );
		$this->prepared_args[ (string) $query ] = $args;
		return (string) $query;
	}

	public function get_var( $query ) {
		$sql              = (string) $query;
		$args             = $this->prepared_args[ $sql ] ?? array();
		$this->last_error = '';
		$this->queries[]  = array( 'get_var', $sql, $args );
		if ( false !== strpos( $sql, '@@SESSION.autocommit' ) ) {
			return '1';
		}
		if ( false !== strpos( $sql, 'GET_LOCK' ) ) {
			if ( '1' === $this->lock_result ) {
				++$this->lock_calls;
			}
			return $this->lock_result;
		}
		if ( false !== strpos( $sql, 'RELEASE_LOCK' ) ) {
			++$this->release_calls;
			return 1;
		}
		if ( false !== strpos( $sql, 'COUNT(*)' ) ) {
			++$this->capacity_calls;
			if ( $this->throw_capacity ) {
				throw new RuntimeException( 'synthetic capacity exception' );
			}
			if ( $this->capacity_query_failure ) {
				$this->last_error = 'synthetic capacity failure';
				return false;
			}
			if ( null !== $this->capacity_count ) {
				return (int) $this->capacity_count;
			}
			$user_id   = (int) ( $args[0] ?? 0 );
			$threshold = (string) ( $args[1] ?? '' );
			return count(
				array_filter(
					$this->rows,
					static function ( $row ) use ( $user_id, $threshold ) {
						return 0 === (int) ( $row['item_id'] ?? -1 )
						&& $user_id === (int) ( $row['author_id'] ?? 0 )
						&& (string) ( $row['date_created'] ?? '' ) >= $threshold;
					}
				)
			);
		}
		return null;
	}

	public function get_results( $query, $output = null ) {
		$sql              = (string) $query;
		$args             = $this->prepared_args[ $sql ] ?? array();
		$this->last_error = '';
		$this->queries[]  = array( 'get_results', $sql, $args );
		if ( false === strpos( $sql, "source_type = 'google_drive'" ) || false === strpos( $sql, 'source_value = %s' ) ) {
			return array();
		}
		$source_value = (string) ( $args[0] ?? '' );
		return array_slice(
			array_values(
				array_filter(
					$this->rows,
					static function ( $row ) use ( $source_value ) {
						return 'google_drive' === (string) ( $row['source_type'] ?? '' )
						&& $source_value === (string) ( $row['source_value'] ?? '' );
					}
				)
			),
			0,
			2
		);
	}

	public function insert( $table, $data ) {
		$this->queries[] = array( 'insert', (string) $table, $data );
		++$this->insert_calls;
		$ids             = array_map(
			static function ( $row ) {
				return (int) ( $row['id'] ?? 0 );
			},
			$this->rows
		);
		$this->insert_id = $ids ? max( $ids ) + 1 : 1;
		$data['id']      = $this->insert_id;
		$this->rows[]    = array_merge(
			array(
				'variant_label' => null,
				'is_primary'    => 0,
			),
			$data
		);
		return 1;
	}

	public function query( $query ) {
		$sql              = (string) $query;
		$args             = $this->prepared_args[ $sql ] ?? array();
		$this->last_error = '';
		$this->queries[]  = array( 'query', $sql, $args );
		if ( 0 === strpos( $sql, 'SAVEPOINT ' ) ) {
			return 0;
		}
		if ( 0 === strpos( $sql, 'RELEASE SAVEPOINT ' ) ) {
			$this->last_error = 'Synthetic idle session discarded the savepoint.';
			return false;
		}
		if ( $this->cleanup_query_failure ) {
			$this->last_error = 'synthetic cleanup failure';
			return false;
		}
		$this->rows = array_values(
			array_filter(
				$this->rows,
				static function ( $row ) use ( $args ) {
					$matches = (int) ( $row['id'] ?? -1 ) === (int) ( $args[0] ?? 0 )
					&& 0 === (int) ( $row['item_id'] ?? -1 )
					&& (int) ( $row['author_id'] ?? 0 ) === (int) ( $args[1] ?? 0 )
					&& 'google_drive' === (string) ( $row['source_type'] ?? '' )
					&& (string) ( $row['source_value'] ?? '' ) === (string) ( $args[2] ?? '' )
					&& 0 === (int) ( $row['provider_managed'] ?? -1 )
					&& 'pending' === (string) ( $row['readiness_status'] ?? '' );
					return ! $matches;
				}
			)
		);
		return 1;
	}

	public function get_row( $query, $output = null ) {
		$sql              = (string) $query;
		$args             = $this->prepared_args[ $sql ] ?? array();
		$this->last_error = '';
		$this->queries[]  = array( 'get_row', $sql, $args );
		if ( 'SHOW ERRORS LIMIT 1' === $sql ) {
			return array( 'Code' => 1305 );
		}
		if ( str_starts_with( $sql, 'SELECT id, item_id, author_id,' ) ) {
			$row = array_values(
				array_filter(
					$this->rows,
					static function ( $row ) use ( $args ) {
						return (int) $row['id'] === (int) $args[1];
					}
				)
			)[0] ?? null;
			if ( null === $row ) {
				return null;
			}
			if ( preg_match( '/^SELECT (.+?) FROM /s', $sql, $projection ) && '*' !== trim( $projection[1] ) ) {
				$columns = array_map(
					static function ( $column ) {
						return trim( $column, " `\t\r\n" );
					},
					explode( ',', $projection[1] )
				);
				$row     = array_intersect_key( $row, array_flip( $columns ) );
			}
			return ARRAY_A === $output ? $row : (object) $row;
		}
		return array_values(
			array_filter(
				$this->rows,
				static function ( $row ) use ( $args ) {
					return (int) ( $row['id'] ?? -1 ) === (int) ( $args[0] ?? 0 )
					&& 0 === (int) ( $row['item_id'] ?? -1 )
					&& (int) ( $row['author_id'] ?? 0 ) === (int) ( $args[1] ?? 0 )
					&& 'google_drive' === (string) ( $row['source_type'] ?? '' )
					&& (string) ( $row['source_value'] ?? '' ) === (string) ( $args[2] ?? '' )
					&& 0 === (int) ( $row['provider_managed'] ?? -1 )
					&& 'pending' === (string) ( $row['readiness_status'] ?? '' );
				}
			)
		)[0] ?? null;
	}
}

function is_wp_error( $value ) {
	return $value instanceof WP_Error; }
function __( $value, $domain = null ) {
	return $value; }
function get_current_user_id() {
	return $GLOBALS['gdrive_adoption_actor'] ?? 9; }
function free_library_is_editor_or_admin() {
	return false; }
function free_library_localization_migration_ready() {
	return true; }
function sanitize_text_field( $value ) {
	return trim( strip_tags( (string) $value ) ); }
function sanitize_file_name( $value ) {
	return preg_replace( '/[^A-Za-z0-9._-]/', '-', (string) $value ); }
function current_time( $type ) {
	return 'timestamp' === $type ? time() : '2026-08-23 12:00:00'; }
function wp_date( $format, $timestamp ) {
	return gmdate( $format, $timestamp ); }
function wp_json_encode( $value, $flags = 0 ) {
	return json_encode( $value, $flags ); }
function apply_filters( $hook, $value, ...$args ) {
    if ( 'free_library_max_provider_upload_bytes' === $hook ) return $GLOBALS['gdrive_adoption_max_size'] ?? $value;
    if ( 'free_library_daily_staged_upload_limit' === $hook ) return $GLOBALS['gdrive_adoption_stage_limit'] ?? $value;
    return $value;
}
function get_option( $key, $default = false ) {
	if ( ! empty( $GLOBALS['gdrive_adoption_context_lost'] ) ) {
		++$GLOBALS['gdrive_adoption_lost_context_option_reads'];
	}
	return $GLOBALS['gdrive_adoption_options'][ $key ] ?? $default;
}
function sanitize_key( $value ) { return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $value ) ); }

function gdrive_adoption_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL: ' . $message . "\n" );
        exit( 1 );
    }
}

function gdrive_adoption_context() {
    return array(
        'decision' => 'allow',
        'course_id' => 41,
        'entity_type' => 'attachment',
        'entity_id' => 31,
        'role' => 'main',
        'language_code' => 'en',
        'timeline_group' => 'original',
        'expected_revision' => 7,
        'source_version_id' => null,
    );
}

function gdrive_adoption_metadata() {
    return json_encode( array( 'provider' => 'google_drive', 'ingest_mode' => 'adopt_existing', 'upload_state' => 'pending', 'lms_upload_claim' => array(
        'course_id' => 41,
        'entity_type' => 'attachment',
        'entity_id' => 31,
        'role' => 'main',
        'language_code' => 'en',
        'timeline_group' => 'original',
        'source_version_id' => 0,
        'expected_revision' => 7,
    ) ) );
}

function gdrive_adoption_reset( $parent = 'root-folder' ) {
	$GLOBALS['gdrive_adoption_actor']                 = 9;
	$GLOBALS['wpdb']                                  = new GDrive_Adoption_WPDB();
	$GLOBALS['gdrive_adoption_options']               = array( 'free_library_google_drive_folder_id' => 'root-folder' );
	$GLOBALS['gdrive_adoption_max_size']              = 2 * GB_IN_BYTES;
	$GLOBALS['gdrive_adoption_stage_limit']           = 10;
	Free_Library_Google_Drive_API::$instance          = new Free_Library_Google_Drive_API();
	Free_Library_Google_Drive_API::$instance->details = array(
		'drive-file'    => new GDrive_Adoption_Details( 'drive-file', 'paper.pdf', 'application/pdf', 8, array( $parent ) ),
		'root-folder'   => new GDrive_Adoption_Details( 'root-folder', 'Library', 'application/vnd.google-apps.folder', null, array() ),
		'shared-folder' => new GDrive_Adoption_Details( 'shared-folder', 'Shared', 'application/vnd.google-apps.folder', null, array() ),
	);
	Free_Library_LMS_Authoring_Adapter::$context      = gdrive_adoption_context();
}

require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php';

class GDrive_Adoption_Controller extends Free_Library_REST_Uploads_Controller {
	public $process_result;
	public $process_calls = 0;
	/**
	 * One-shot callback-return drift hook after existing processor assertions.
	 *
	 * @var callable|null
	 */
	public $after_process = null;

    public function process_gdrive_file( $request ) {
		$pending = array_column( $GLOBALS['wpdb']->rows, null, 'id' )[ (int) $request->get_param( 'staged_file_id' ) ] ?? null;
		$claim   = is_array( $pending ) ? json_decode( $pending['source_metadata'] ?? '', true ) : null;
		gdrive_adoption_assert( is_array( $pending ) && 0 === (int) $pending['provider_managed'] && 'pending' === $pending['readiness_status'] && is_array( $claim ) && 'adopt_existing' === ( $claim['ingest_mode'] ?? null ), 'Before canonical processing, an adopted source remains an unmanaged pending reservation.' );
		gdrive_adoption_assert( 'private' === $request->get_param( 'visibility' ) && false === $request->get_param( 'auto_select_cover' ) && $request->get_param( 'gdrive_id' ) === $pending['source_value'], 'Canonical adoption processing receives the exact source with private visibility and no automatic public cover.' );
		++$this->process_calls;
		if ( is_callable( $this->after_process ) ) {
			$hook                = $this->after_process;
			$this->after_process = null;
			$hook();
		}
		if ( $this->process_result instanceof Throwable ) {
			throw $this->process_result;
		}
		return $this->process_result;
	}
}

function gdrive_adoption_request() {
    return new GDrive_Adoption_Request( array(
        'gdrive_id' => 'drive-file',
        'lms_course_id' => 41,
        'lms_entity_type' => 'attachment',
        'lms_entity_id' => 31,
        'version_role' => 'main',
        'language_code' => 'en',
        'timeline_group' => 'original',
        'expected_revision' => 7,
    ) );
}

gdrive_adoption_reset();
$controller                 = new GDrive_Adoption_Controller();
$success_response           = new WP_REST_Response( array( 'ok' => true ), 200 );
$controller->process_result = $success_response;
$success_request            = gdrive_adoption_request();
$success                    = $controller->adopt_gdrive_file( $success_request );
gdrive_adoption_assert( $success_response === $success && $success instanceof WP_REST_Response && 200 === $success->status, 'An in-root binary Drive file should preserve the exact processor response.' );
gdrive_adoption_assert( 1 === $controller->process_calls && 1 === $GLOBALS['wpdb']->insert_calls, 'A first adoption should reserve and process exactly one pending row.' );
gdrive_adoption_assert( 1 === $GLOBALS['wpdb']->release_calls, 'A successful adoption must release its acquired named lock exactly once.' );
gdrive_adoption_assert(
	array(
		array( 'staged_file_id', $GLOBALS['wpdb']->rows[0]['id'] ),
		array( 'gdrive_id', 'drive-file' ),
		array( 'visibility', 'private' ),
		array( 'auto_select_cover', false ),
	) === $success_request->set_params,
	'Canonical processing receives exactly the persisted staged ID and the four expected request mutations in order.'
);
$admission_events = array();
foreach ( $GLOBALS['wpdb']->queries as $event ) {
	if ( 'get_var' === $event[0] && false !== strpos( $event[1], 'GET_LOCK' ) ) {
		$admission_events[] = 'lock';
	}
	if ( 'get_results' === $event[0] ) {
		$admission_events[] = 'lookup';
	}
	if ( 'get_var' === $event[0] && false !== strpos( $event[1], 'COUNT(*)' ) ) {
		$admission_events[] = 'capacity';
	}
	if ( 'insert' === $event[0] ) {
		$admission_events[] = 'insert';
	}
	if ( 'get_row' === $event[0] && false !== strpos( $event[1], 'SELECT id, item_id, author_id,' ) ) {
		$admission_events[] = 'proof';
	}
}
gdrive_adoption_assert( array( 'lock', 'lookup', 'capacity', 'insert', 'proof' ) === $admission_events, 'Locked adoption inspects existing rows and capacity before inserting and proving its canonical reservation.' );
$source_queries = array_values(
	array_filter(
		$GLOBALS['wpdb']->queries,
		static function ( $query ) {
			return 'get_results' === $query[0];
		}
	)
);
gdrive_adoption_assert( $source_queries && 'drive-file' === $source_queries[0][2][0] && false !== strpos( $source_queries[0][1], 'source_value = %s' ), 'The fake database must preserve prepared source arguments instead of interpolating them.' );
gdrive_adoption_assert( array() === Free_Library_Google_Drive_API::$instance->deleted, 'Adoption must never delete provider data.' );
$healthy_adoption_rows = $GLOBALS['wpdb']->rows;

gdrive_adoption_reset();
$controller                              = new GDrive_Adoption_Controller();
$controller->process_result              = new WP_REST_Response( array( 'ok' => true ), 200 );
$preparation_request                     = gdrive_adoption_request();
$preparation_request->throw_on_set_param = 'visibility';
$preparation_failure                     = $controller->adopt_gdrive_file( $preparation_request );
gdrive_adoption_assert(
	is_wp_error( $preparation_failure )
	&& 'gdrive_adoption_unavailable' === $preparation_failure->get_error_code()
	&& 503 === $preparation_failure->get_error_data()['status']
	&& 'The existing Drive file could not be adopted at this time. Please retry.' === $preparation_failure->get_error_message()
	&& false === strpos( $preparation_failure->get_error_message(), 'private preparation exception' ),
	'A request preparation exception returns only the established generic unavailable error.'
);
gdrive_adoption_assert(
	array( 'staged_file_id', 'gdrive_id', 'visibility' ) === array_column( $preparation_request->set_params, 0 )
	&& 0 === $controller->process_calls
	&& array() === $GLOBALS['wpdb']->rows
	&& 1 === $GLOBALS['wpdb']->release_calls
	&& array() === Free_Library_Google_Drive_API::$instance->deleted,
	'A preparation failure stops processing, cleans the pending reservation, releases its original lock once, and retains provider data.'
);

$malformed_response         = new stdClass();
$malformed_response->data   = 'private raw result detail';
$malformed_response->status = 418;
foreach ( array(
	'null'     => null,
	'false'    => false,
	'array'    => array( 'ok' => true ),
	'stdClass' => $malformed_response,
) as $malformed_case => $malformed_result ) {
	gdrive_adoption_reset();
	$controller                 = new GDrive_Adoption_Controller();
	$controller->process_result = $malformed_result;
	$processing_failure         = $controller->adopt_gdrive_file( gdrive_adoption_request() );
	gdrive_adoption_assert(
		is_wp_error( $processing_failure )
		&& 'gdrive_adoption_processing_failed' === $processing_failure->get_error_code()
		&& 502 === $processing_failure->get_error_data()['status']
		&& false === strpos( $processing_failure->get_error_message(), 'private raw result detail' ),
		'A malformed ' . $malformed_case . ' processor result maps to the finite generic processing failure.'
	);
	gdrive_adoption_assert(
		1 === $controller->process_calls
		&& array() === $GLOBALS['wpdb']->rows
		&& 1 === $GLOBALS['wpdb']->release_calls
		&& array() === Free_Library_Google_Drive_API::$instance->deleted,
		'A malformed ' . $malformed_case . ' processor result cleans its reservation, releases the original lock once, and retains provider data.'
	);
}

gdrive_adoption_reset();
$GLOBALS['wpdb']->rows[] = array( 'id' => 12, 'item_id' => 0, 'author_id' => 9, 'source_type' => 'google_drive', 'source_value' => 'drive-file', 'provider_managed' => 0, 'readiness_status' => 'pending', 'source_metadata' => gdrive_adoption_metadata() );
$controller = new GDrive_Adoption_Controller();
$controller->process_result = new WP_REST_Response( array( 'ok' => true ), 200 );
$replay = $controller->adopt_gdrive_file( gdrive_adoption_request() );
gdrive_adoption_assert( $replay instanceof WP_REST_Response && 0 === $GLOBALS['wpdb']->insert_calls && 1 === $controller->process_calls, 'An exact pending replay should reuse its existing reservation.' );
gdrive_adoption_assert( 0 === $GLOBALS['wpdb']->capacity_calls && 1 === $GLOBALS['wpdb']->release_calls, 'An exact replay must bypass quota and release its acquired named lock exactly once.' );

gdrive_adoption_reset();
$GLOBALS['wpdb']->rows[] = array( 'id' => 13, 'item_id' => 77, 'author_id' => 9, 'source_type' => 'google_drive', 'source_value' => 'drive-file', 'provider_managed' => 1, 'readiness_status' => 'ready', 'source_metadata' => gdrive_adoption_metadata() );
$controller = new GDrive_Adoption_Controller();
$controller->process_result = new WP_REST_Response( array( 'ok' => true ), 200 );
$duplicate = $controller->adopt_gdrive_file( gdrive_adoption_request() );
gdrive_adoption_assert( is_wp_error( $duplicate ) && 409 === $duplicate->get_error_data()['status'] && 0 === $controller->process_calls && 1 === $GLOBALS['wpdb']->release_calls, 'A ready managed row must deny duplicate adoption and release its acquired named lock.' );

gdrive_adoption_reset();
$GLOBALS['wpdb']->rows[] = array( 'id' => 14, 'item_id' => 0, 'author_id' => 9, 'source_type' => 'google_drive', 'source_value' => 'drive-file', 'provider_managed' => 0, 'readiness_status' => 'pending', 'source_metadata' => gdrive_adoption_metadata() );
$GLOBALS['wpdb']->rows[] = array( 'id' => 15, 'item_id' => 0, 'author_id' => 9, 'source_type' => 'google_drive', 'source_value' => 'drive-file', 'provider_managed' => 0, 'readiness_status' => 'pending', 'source_metadata' => gdrive_adoption_metadata() );
$controller = new GDrive_Adoption_Controller();
$controller->process_result = new WP_REST_Response( array( 'ok' => true ), 200 );
$duplicate_rows = $controller->adopt_gdrive_file( gdrive_adoption_request() );
gdrive_adoption_assert( is_wp_error( $duplicate_rows ) && 409 === $duplicate_rows->get_error_data()['status'] && 0 === $controller->process_calls && 1 === $GLOBALS['wpdb']->release_calls, 'Two exact Drive rows must deny adoption rather than selecting one duplicate.' );

gdrive_adoption_reset();
$GLOBALS['wpdb']->lock_result = '0';
$controller = new GDrive_Adoption_Controller();
$controller->process_result = new WP_REST_Response( array( 'ok' => true ), 200 );
$busy = $controller->adopt_gdrive_file( gdrive_adoption_request() );
gdrive_adoption_assert( is_wp_error( $busy ) && 503 === $busy->get_error_data()['status'] && 0 === $controller->process_calls, 'A concurrent reservation must fail closed without staging.' );
gdrive_adoption_assert( 0 === $GLOBALS['wpdb']->release_calls, 'A request that did not acquire the named lock must never release another request\'s lock.' );

gdrive_adoption_reset( 'shared-folder' );
$controller = new GDrive_Adoption_Controller();
$controller->process_result = new WP_REST_Response( array( 'ok' => true ), 200 );
$outside = $controller->adopt_gdrive_file( gdrive_adoption_request() );
gdrive_adoption_assert( is_wp_error( $outside ) && 403 === $outside->get_error_data()['status'] && 0 === $GLOBALS['wpdb']->insert_calls && 1 === $GLOBALS['wpdb']->release_calls, 'A file outside the configured root must not be staged and must release its acquired named lock.' );

gdrive_adoption_reset();
Free_Library_Google_Drive_API::$instance->details_error = new WP_Error( 'provider_failed', 'private provider detail' );
$controller = new GDrive_Adoption_Controller();
$controller->process_result = new WP_REST_Response( array( 'ok' => true ), 200 );
$provider_failure = $controller->adopt_gdrive_file( gdrive_adoption_request() );
gdrive_adoption_assert( is_wp_error( $provider_failure ) && false === strpos( $provider_failure->get_error_message(), 'private provider detail' ) && 1 === $GLOBALS['wpdb']->release_calls, 'Provider failures must not expose provider detail and must release their acquired named lock.' );

foreach ( array( 'application/vnd.google-apps.document', 'application/vnd.google-apps.shortcut' ) as $native_mime ) {
    gdrive_adoption_reset();
    Free_Library_Google_Drive_API::$instance->details['drive-file'] = new GDrive_Adoption_Details( 'drive-file', 'native', $native_mime, null, array( 'root-folder' ) );
    $controller = new GDrive_Adoption_Controller();
    $controller->process_result = new WP_REST_Response( array( 'ok' => true ), 200 );
    $native = $controller->adopt_gdrive_file( gdrive_adoption_request() );
    gdrive_adoption_assert( is_wp_error( $native ) && 422 === $native->get_error_data()['status'] && 0 === $GLOBALS['wpdb']->insert_calls && 1 === $GLOBALS['wpdb']->release_calls, 'Native Google objects require an explicit export workflow and must release their acquired named lock.' );
}

gdrive_adoption_reset();
Free_Library_Google_Drive_API::$instance->details['drive-file'] = new GDrive_Adoption_Details( 'drive-file', 'empty.pdf', 'application/pdf', 0, array( 'root-folder' ) );
$controller = new GDrive_Adoption_Controller();
$controller->process_result = new WP_REST_Response( array( 'ok' => true ), 200 );
$zero_size = $controller->adopt_gdrive_file( gdrive_adoption_request() );
gdrive_adoption_assert( is_wp_error( $zero_size ) && 422 === $zero_size->get_error_data()['status'] && 1 === $GLOBALS['wpdb']->release_calls, 'Zero-byte files must be rejected and release their acquired named lock.' );

gdrive_adoption_reset();
$GLOBALS['gdrive_adoption_max_size'] = 4;
$controller = new GDrive_Adoption_Controller();
$controller->process_result = new WP_REST_Response( array( 'ok' => true ), 200 );
$oversize = $controller->adopt_gdrive_file( gdrive_adoption_request() );
gdrive_adoption_assert( is_wp_error( $oversize ) && 413 === $oversize->get_error_data()['status'] && 1 === $GLOBALS['wpdb']->release_calls, 'The existing provider upload limit must apply to adoption and release its acquired named lock.' );

gdrive_adoption_reset();
$GLOBALS['wpdb']->capacity_count = 10;
$controller = new GDrive_Adoption_Controller();
$controller->process_result = new WP_REST_Response( array( 'ok' => true ), 200 );
$capacity_new = $controller->adopt_gdrive_file( gdrive_adoption_request() );
gdrive_adoption_assert( is_wp_error( $capacity_new ) && 429 === $capacity_new->get_error_data()['status'] && 0 === $GLOBALS['wpdb']->insert_calls && 0 === $controller->process_calls && 1 === $GLOBALS['wpdb']->capacity_calls && 1 === $GLOBALS['wpdb']->release_calls, 'A quota-exhausted new Drive adoption must not insert/process and must release its acquired named lock.' );

gdrive_adoption_reset();
$GLOBALS['wpdb']->capacity_query_failure = true;
$controller = new GDrive_Adoption_Controller();
$controller->process_result = new WP_REST_Response( array( 'ok' => true ), 200 );
$capacity_error = $controller->adopt_gdrive_file( gdrive_adoption_request() );
gdrive_adoption_assert( is_wp_error( $capacity_error ) && 503 === $capacity_error->get_error_data()['status'] && 0 === $GLOBALS['wpdb']->insert_calls && 0 === $controller->process_calls && 1 === $GLOBALS['wpdb']->release_calls && false === strpos( $capacity_error->get_error_message(), 'synthetic capacity failure' ), 'A capacity database error must fail generically without insert/process and release its acquired named lock.' );

gdrive_adoption_reset();
$GLOBALS['wpdb']->throw_capacity = true;

$controller                 = new GDrive_Adoption_Controller();
$controller->process_result = new WP_REST_Response( array( 'ok' => true ), 200 );
$capacity_exception         = $controller->adopt_gdrive_file( gdrive_adoption_request() );
gdrive_adoption_assert(
	is_wp_error( $capacity_exception )
	&& 'gdrive_adoption_unavailable' === $capacity_exception->get_error_code()
	&& 503 === $capacity_exception->get_error_data()['status']
	&& 'The existing Drive file could not be adopted at this time. Please retry.' === $capacity_exception->get_error_message()
	&& '' === $GLOBALS['wpdb']->last_error,
	'A thrown capacity read maps to the established generic adoption-unavailable error without a database diagnostic.'
);
gdrive_adoption_assert( 1 === $GLOBALS['wpdb']->capacity_calls && 0 === $GLOBALS['wpdb']->insert_calls && 0 === $controller->process_calls && 1 === $GLOBALS['wpdb']->release_calls, 'A thrown capacity read performs no staging or processing and releases its acquired lock.' );

gdrive_adoption_reset();
$GLOBALS['wpdb']->capacity_count = 10;
$GLOBALS['wpdb']->rows[] = array( 'id' => 16, 'item_id' => 0, 'author_id' => 9, 'source_type' => 'google_drive', 'source_value' => 'drive-file', 'provider_managed' => 0, 'readiness_status' => 'pending', 'source_metadata' => gdrive_adoption_metadata() );
$controller = new GDrive_Adoption_Controller();
$controller->process_result = new WP_REST_Response( array( 'ok' => true ), 200 );
$capacity_replay = $controller->adopt_gdrive_file( gdrive_adoption_request() );
gdrive_adoption_assert( $capacity_replay instanceof WP_REST_Response && 0 === $GLOBALS['wpdb']->capacity_calls && 0 === $GLOBALS['wpdb']->insert_calls && 1 === $controller->process_calls && 1 === $GLOBALS['wpdb']->release_calls, 'A quota-exhausted exact pending replay must remain possible without a new reservation.' );

gdrive_adoption_reset();
$GLOBALS['wpdb']->rows[] = array( 'id' => 17, 'item_id' => 0, 'author_id' => 9, 'source_type' => 'google_drive', 'source_value' => 'unrelated-drive', 'provider_managed' => 0, 'readiness_status' => 'pending', 'source_metadata' => gdrive_adoption_metadata() );
$controller = new GDrive_Adoption_Controller();
$controller->process_result = new WP_Error( 'provider_failed', 'private processing detail' );
$failed = $controller->adopt_gdrive_file( gdrive_adoption_request() );
gdrive_adoption_assert( is_wp_error( $failed ) && false === strpos( $failed->get_error_message(), 'private processing detail' ) && 1 === count( $GLOBALS['wpdb']->rows ) && 'unrelated-drive' === $GLOBALS['wpdb']->rows[0]['source_value'], 'Processing failure must generically fail and remove only the exact pending row while retaining an unrelated sibling.' );
gdrive_adoption_assert( 1 === $GLOBALS['wpdb']->release_calls, 'Processing WP_Error must release its acquired named lock exactly once.' );
gdrive_adoption_assert( array() === Free_Library_Google_Drive_API::$instance->deleted, 'Processing failure must never delete the provider object.' );

gdrive_adoption_reset();
$GLOBALS['wpdb']->cleanup_query_failure = true;
$controller                             = new GDrive_Adoption_Controller();
$controller->process_result             = new RuntimeException( 'private processing exception' );
$cleanup_failure                        = $controller->adopt_gdrive_file( gdrive_adoption_request() );
gdrive_adoption_assert( is_wp_error( $cleanup_failure ) && false === strpos( $cleanup_failure->get_error_message(), 'private processing exception' ) && count( $GLOBALS['wpdb']->rows ) === 1, 'Cleanup failure must remain a generic retryable failure and retain the row.' );
gdrive_adoption_assert( 1 === $GLOBALS['wpdb']->release_calls, 'Cleanup failure must release its acquired named lock exactly once.' );

// Replays cannot borrow a successor driver's or principal's authority across I/O.
foreach ( array( 'provider', 'processor' ) as $drift_point ) {
	foreach ( array( 'driver', 'principal' ) as $drift_kind ) {
		gdrive_adoption_reset();
		$original                                = $GLOBALS['wpdb'];
		$original->rows                          = $healthy_adoption_rows;
		$canary                                  = new GDrive_Adoption_WPDB();
		$canary->rows                            = $healthy_adoption_rows;
		$canary->last_error                      = 'Successor diagnostic must remain untouched.';
		$canary->suppress_errors                 = true;
		$canary_before                           = get_object_vars( $canary );
		$GLOBALS['gdrive_adoption_context_lost'] = false;
		$GLOBALS['gdrive_adoption_lost_context_option_reads'] = 0;
		$drift_queries                                        = null;
		$drift_calls                = 0;
		$inject_drift               = static function () use ( $original, $canary, $drift_kind, &$drift_queries, &$drift_calls ) {
			gdrive_adoption_assert( 1 === $original->lock_calls && 0 === $original->release_calls, 'The selected drift occurs only after acquiring the original named lock.' );
			++$drift_calls;
			$GLOBALS['gdrive_adoption_context_lost'] = true;
			$drift_queries                           = count( $original->queries );
			if ( 'driver' === $drift_kind ) {
                // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Select a successor canary solely in this disposable fault case.
				$GLOBALS['wpdb'] = $canary;
			} else {
				$GLOBALS['gdrive_adoption_actor'] = 19;
			}
		};
		$controller                 = new GDrive_Adoption_Controller();
		$controller->process_result = new WP_Error( 'provider_failed', 'private processing detail' );
		if ( 'provider' === $drift_point ) {
			Free_Library_Google_Drive_API::$instance->after_details = $inject_drift;
		} else {
			$controller->after_process = $inject_drift;
		}
		$drift_result       = $controller->adopt_gdrive_file( gdrive_adoption_request() );
		$post_drift_queries = array_slice( $original->queries, (int) $drift_queries );
		gdrive_adoption_assert( 0 === $GLOBALS['gdrive_adoption_lost_context_option_reads'], 'Context loss must stop option reads before a native cache miss could reach the successor database.' );
		$GLOBALS['gdrive_adoption_context_lost'] = false;
		gdrive_adoption_assert( 1 === $drift_calls && is_wp_error( $drift_result ) && 'gdrive_adoption_unavailable' === $drift_result->get_error_code() && 503 === $drift_result->get_error_data()['status'] && 'The existing Drive file could not be adopted at this time. Please retry.' === $drift_result->get_error_message(), 'Every provider/processor driver/principal drift returns the existing finite unavailable 503.' );
		gdrive_adoption_assert( $healthy_adoption_rows === $original->rows && 0 === $original->insert_calls && 1 === $original->release_calls && 0 === $canary->release_calls, 'Drift preserves the exact pending replay row and releases only the original lock once.' );
		gdrive_adoption_assert( ( 'provider' === $drift_point && 0 === $controller->process_calls ) || ( 'processor' === $drift_point && 1 === $controller->process_calls ), 'Provider drift stops dispatch; processor drift preserves only the callback that already ran.' );
		gdrive_adoption_assert( 2 === count( $post_drift_queries ) && 'prepare' === $post_drift_queries[0][0] && 'get_var' === $post_drift_queries[1][0] && str_contains( $post_drift_queries[0][1], 'RELEASE_LOCK' ) && str_contains( $post_drift_queries[1][1], 'RELEASE_LOCK' ), 'Only owned lock release may touch the original database after drift; no cleanup DELETE runs.' );
		gdrive_adoption_assert( get_object_vars( $canary ) === $canary_before && array() === Free_Library_Google_Drive_API::$instance->deleted, 'The successor row, diagnostic, suppression and query/DML counters remain untouched, and provider data is retained.' );
        // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the fixture's original database after the selected canary case.
		$GLOBALS['wpdb']                  = $original;
		$GLOBALS['gdrive_adoption_actor'] = 9;
	}
}

echo "Google Drive adoption runtime regression passed.\n";

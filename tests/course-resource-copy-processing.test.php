<?php
/** Offline regression: generic Drive processing cannot promote a course copy. */
declare( strict_types=1 );
define( 'ABSPATH', __DIR__ . '/' );

final class WP_Error {
    public function __construct( private string $code, private string $message = '', private array $data = array() ) {}
    public function get_error_code(): string { return $this->code; }
    public function get_error_message(): string { return $this->message; }
    public function get_error_data(): array { return $this->data; }
}
function is_wp_error( $value ): bool { return $value instanceof WP_Error; }
function free_library_localization_migration_ready(): bool { return true; }
function sanitize_text_field( $value ): string { return trim( strip_tags( (string) $value ) ); }
function sanitize_key( $value ): string { return strtolower( preg_replace( '/[^a-z0-9_-]/', '', (string) $value ) ); }
function rest_sanitize_boolean( $value ): bool { return (bool) $value; }
function get_current_user_id(): int { return $GLOBALS['copy_processing_actor']; }
function free_library_is_editor_or_admin(): bool { return $GLOBALS['copy_processing_admin']; }
final class Free_Library_Item_File_Service {}
final class Free_Library_LMS_Document_Upload_Service {}
final class Free_Library_Database {
    public static function instance(): self { return new self(); }
    public function get_table_name( $name ): string { return 'wp_free_library_' . $name; }
}
final class Free_Library_LMS_Authoring_Adapter {
    public static int $calls = 0;
    public static bool $manager = true;
    public static function preflight_media_upload( $course, $entity_type, $entity_id, $role, $language, $timeline, $revision, $actor ): array {
        self::$calls++;
        if ( ! self::$manager ) return array( 'decision'=>'deny', 'reason'=>'policy_denied' );
        return array( 'decision'=>'allow', 'course_id'=>$course, 'entity_type'=>$entity_type, 'entity_id'=>$entity_id, 'role'=>$role, 'language_code'=>$language, 'timeline_group'=>$timeline, 'expected_revision'=>$revision, 'source_version_id'=>0 );
    }
}
final class Free_Library_Media_Service {
    public static int $constructions = 0;
    public static int $provider_calls = 0;
    public function __construct() { self::$constructions++; }
    public function process_gdrive_file( $id, $cover, $private, $encrypted ): WP_Error {
        self::$provider_calls++;
        return new WP_Error( 'fixture_provider_reached', 'Offline provider sentinel.', array( 'status'=>502 ) );
    }
}
final class Copy_Processing_DB {
    public int $updates = 0;
    public int $inserts = 0;
    public string $last_error = '';
    public function __construct( public object $version ) {}
    public function prepare( $query, ...$args ): string { return $query; }
    public function get_row( $query ): object { return clone $this->version; }
    public function update( $table, $data, $where ): int { $this->updates++; return 1; }
    public function insert( $table, $data ): int { $this->inserts++; return 1; }
}
final class Copy_Processing_Request {
    public function __construct( private array $params ) {}
    public function get_params(): array { return $this->params; }
    public function get_param( $key ) { return $this->params[ $key ] ?? null; }
}
require_once __DIR__ . '/fixtures/upload-processing-memory-host.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php';
function processing_check( bool $condition, string $message ): void {
    $GLOBALS['copy_processing_checks']++;
    if ( ! $condition ) { fwrite( STDERR, 'FAIL: ' . $message . "\n" ); exit( 1 ); }
}
$GLOBALS['copy_processing_checks'] = 0;
$controller = ( new ReflectionClass( Free_Library_REST_Uploads_Controller::class ) )->newInstanceWithoutConstructor();
$claim = array( 'contract_version'=>1, 'course_id'=>9, 'resource_id'=>90, 'source_item_id'=>1, 'source_version_id'=>10, 'actor_id'=>4, 'source_fingerprint'=>str_repeat( 'a',64 ) );
$context = array( 'lms_course_id'=>9, 'lms_entity_type'=>'attachment', 'lms_entity_id'=>90, 'version_role'=>'main', 'language_code'=>'en', 'timeline_group'=>'original', 'expected_revision'=>2 );
foreach ( array(
    array( 'copier', 4, false, array(), $claim ),
    array( 'former manager with no LMS context', 4, false, array(), $claim ),
    array( 'administrator', 5, true, array(), $claim ),
    array( 'current attachment context', 4, false, $context, $claim ),
    array( 'subtitle context', 4, false, array_merge( $context, array( 'version_role'=>'subtitle' ) ), $claim ),
    array( 'null claim key', 4, false, array(), null ),
    array( 'empty claim key', 4, false, array(), array() ),
) as list( $case, $actor, $admin, $params, $stored_claim ) ) {
    Free_Library_LMS_Authoring_Adapter::$calls = 0;
    Free_Library_LMS_Authoring_Adapter::$manager = 'former manager with no LMS context' !== $case;
    $GLOBALS['copy_processing_actor'] = $actor;
    $GLOBALS['copy_processing_admin'] = $admin;
    $metadata = array( 'lms_resource_copy_claim'=>$stored_claim );
    if ( 'current attachment context' === $case ) $metadata['lms_document_upload'] = array();
    $version = (object) array( 'id'=>101, 'item_id'=>0, 'author_id'=>4, 'source_type'=>'google_drive', 'source_value'=>'offline-private-drive-object', 'readiness_status'=>'ready', 'provider_managed'=>0, 'source_version_id'=>10, 'source_metadata'=>json_encode( $metadata ) );
    $wpdb = new Copy_Processing_DB( $version );
    Free_Library_Media_Service::$constructions = 0;
    Free_Library_Media_Service::$provider_calls = 0;
    $request = new Copy_Processing_Request( array_merge( array( 'gdrive_id'=>'offline-private-drive-object', 'staged_file_id'=>101, 'visibility'=>'private' ), $params ) );
    $result = $controller->process_gdrive_file( $request );
    processing_check( is_wp_error( $result ) && 'staged_version_forbidden' === $result->get_error_code() && 403 === ( $result->get_error_data()['status'] ?? null ), $case . ' receives the redacted upload refusal.' );
    processing_check( 0 === Free_Library_Media_Service::$constructions && 0 === Free_Library_Media_Service::$provider_calls, $case . ' reaches no provider or media processing.' );
    processing_check( 0 === $wpdb->updates && 0 === $wpdb->inserts && $wpdb->version === $version, $case . ' leaves the canonical version and copy claim untouched.' );
    processing_check( false === strpos( $result->get_error_message(), 'offline-private-drive-object' ), $case . ' does not disclose the source locator.' );
    if ( array() === $params ) processing_check( 0 === Free_Library_LMS_Authoring_Adapter::$calls, $case . ' cannot use omitted LMS context to remove the copy guard.' );
}
$wpdb->version->source_metadata = '{}';
$GLOBALS['copy_processing_actor'] = 4;
$GLOBALS['copy_processing_admin'] = false;
$ordinary = $controller->process_gdrive_file( new Copy_Processing_Request( array( 'gdrive_id'=>'offline-private-drive-object', 'staged_file_id'=>101, 'visibility'=>'private' ) ) );
processing_check( is_wp_error( $ordinary ) && 'fixture_provider_reached' === $ordinary->get_error_code() && 1 === Free_Library_Media_Service::$provider_calls, 'An ordinary actor-owned Drive upload still reaches its existing processor.' );
fwrite( STDOUT, 'Course copy processing: ' . $GLOBALS['copy_processing_checks'] . " checks passed.\n" );

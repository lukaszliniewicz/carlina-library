<?php // phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Standalone controller fixture path is fixed by the PHP contract runner.
/**
 * A staged LMS claim must never complete through generic Drive processing when
 * the request omits its LMS context, and subtitle routing must follow the
 * stored claim.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');
define('OBJECT', 'OBJECT');

final class WP_Error
{
    public function __construct(private string $code, private string $message = '', private array $data = array())
    {
    }

    public function get_error_code(): string
    {
        return $this->code;
    }

    public function get_error_message(): string
    {
        return $this->message;
    }

    public function get_error_data(): array
    {
        return $this->data;
    }
}

function is_wp_error($value): bool
{
    return $value instanceof WP_Error;
}

function __($text, $domain = null): string
{
    unset($domain);
    return (string) $text;
}

function sanitize_text_field($value): string
{
    return trim(strip_tags((string) $value));
}

function sanitize_key($value): string
{
    return strtolower((string) preg_replace('/[^a-z0-9_-]/', '', (string) $value));
}

function rest_sanitize_boolean($value): bool
{
    return (bool) $value;
}

function get_current_user_id(): int
{
    return $GLOBALS['routing_actor'];
}

function free_library_is_editor_or_admin(): bool
{
    return false;
}

function free_library_localization_migration_ready(): bool
{
    return true;
}

function wp_json_encode($value): string
{
    return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

function apply_filters($hook, $value)
{
    unset($hook);
    return $value;
}

final class Free_Library_REST_API
{
    public static function instance(): self
    {
        return new self();
    }

    public function get_namespace(): string
    {
        return 'free-library/v1';
    }
}

final class Free_Library_Database
{
    public static function instance(): self
    {
        return new self();
    }

    public function get_table_name(string $name): string
    {
        return 'wp_free_library_' . $name;
    }
}

final class Free_Library_Upload_Version_Persistence
{
    public function __construct(private $database, private int $principal)
    {
    }

    public function is_current(): bool
    {
        return true;
    }
}

final class Free_Library_Media_Service
{
    public static int $constructions = 0;
    public static int $processing_calls = 0;

    public function __construct()
    {
        ++self::$constructions;
    }

    public function process_gdrive_file($gdrive_id, $auto_select_cover = false, $is_private = false, $force_encryption = false, $lms_document_options = null, $private_pdf_processing_filename = null)
    {
        unset($gdrive_id, $auto_select_cover, $is_private, $force_encryption, $lms_document_options, $private_pdf_processing_filename);
        ++self::$processing_calls;
        return new WP_Error('fixture_provider_reached', 'Synthetic generic processing sentinel.');
    }
}

final class Free_Library_LMS_Subtitle_Upload_Service
{
    public static int $completions = 0;
    public static int $starts = 0;

    public function __construct(private array $callbacks)
    {
    }

    public function start(array $declaration, $context, $staging)
    {
        unset($declaration, $context, $staging);
        ++self::$starts;
        return new WP_Error('fixture_subtitle_started', 'Synthetic subtitle start.');
    }

    public function complete($existing_staged, $lms_context, $gdrive_id, $staging)
    {
        unset($existing_staged, $lms_context, $gdrive_id, $staging);
        ++self::$completions;
        return new WP_Error('fixture_subtitle_routed', 'Synthetic subtitle completion sentinel.');
    }
}

final class Free_Library_Item_File_Service {}
final class Free_Library_Download_Read_Context {}
final class Free_Library_LMS_Document_Upload_Service {}
final class Free_Library_GDrive_Adoption_Service {}
final class Free_Library_YouTube_Upload_Claim_Service {}

final class Free_Library_LMS_Authoring_Adapter
{
    public static array $calls = array();

    public static function preflight_media_upload($course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, $user_id = null): array
    {
        self::$calls[] = array($course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, $user_id);
        return $GLOBALS['routing_preflight'];
    }

    public static function revalidate_media_upload(...$arguments): array
    {
        unset($arguments);
        return $GLOBALS['routing_preflight'];
    }
}

final class Routing_DB
{
    public $last_error = '';
    public int $updates = 0;
    public int $inserts = 0;
    public $row;

    public function __construct(object $row)
    {
        $this->row = $row;
    }

    public function prepare($query, ...$args): string
    {
        unset($args);
        return (string) $query;
    }

    public function get_row($query): object
    {
        unset($query);
        return clone $this->row;
    }

    public function update($table, $data, $where): int
    {
        unset($table, $data, $where);
        ++$this->updates;
        return 1;
    }

    public function insert($table, $data): int
    {
        unset($table, $data);
        ++$this->inserts;
        return 1;
    }
}

final class Routing_Request
{
    public function __construct(private array $params)
    {
    }

    public function get_params(): array
    {
        return $this->params;
    }

    public function get_param(string $key)
    {
        return $this->params[$key] ?? null;
    }
}

require_once __DIR__ . '/fixtures/upload-processing-memory-host.php';
require_once dirname(__DIR__) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php';

function routing_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function routing_claim(string $role, array $extra = array()): array
{
    return array_merge(
        array(
            'lms_upload_claim' => array(
                'course_id'          => 41,
                'entity_type'        => 'attachment',
                'entity_id'          => 31,
                'role'               => $role,
                'language_code'      => 'en',
                'timeline_group'     => 'original',
                'source_version_id'  => 0,
                'expected_revision'  => 9,
                'claimed_by_user_id' => 4,
                'claimed_at_gmt'     => '2026-12-17 00:00:00',
            ),
        ),
        $extra
    );
}

function routing_row(array $metadata, string $versionRole = 'main', array $overrides = array()): object
{
    return (object) array_merge(
        array(
            'id'                  => 101,
            'item_id'             => 0,
            'author_id'           => 4,
            'file_type'           => 'subtitle' === $versionRole ? 'srt' : 'pdf',
            'source_type'         => 'google_drive',
            'source_value'        => 'drive-101',
            'is_encrypted'        => 0,
            'original_filename'   => 'subtitle' === $versionRole ? 'talk.srt' : 'paper.pdf',
            'readiness_status'    => 'pending',
            'provider_managed'    => 1,
            'source_hash'         => hash('sha256', 'google_drive:drive-101'),
            'date_created'        => '2026-12-17 00:00:00',
            'version_role'        => $versionRole,
            'language_code'       => 'en',
            'timeline_group'      => 'original',
            'source_version_id'   => null,
            'playback_compatible' => 0,
            'source_metadata'     => wp_json_encode($metadata),
        ),
        $overrides
    );
}

function routing_request(array $overrides = array()): Routing_Request
{
    return new Routing_Request(
        array_merge(
            array(
                'gdrive_id'         => 'drive-101',
                'staged_file_id'    => 101,
                'visibility'        => 'private',
                'auto_select_cover' => false,
            ),
            $overrides
        )
    );
}

function routing_lms_request(string $role = 'main'): array
{
    return array(
        'lms_course_id'     => 41,
        'lms_entity_type'   => 'attachment',
        'lms_entity_id'     => 31,
        'version_role'      => $role,
        'language_code'     => 'en',
        'timeline_group'    => 'original',
        'expected_revision' => 9,
    );
}

function routing_preflight(string $role = 'main'): array
{
    return array(
        'decision'          => 'allow',
        'reason'            => 'policy_allowed',
        'course_id'         => 41,
        'entity_type'       => 'attachment',
        'entity_id'         => 31,
        'role'              => $role,
        'language_code'     => 'en',
        'timeline_group'    => 'original',
        'expected_revision' => 9,
        'source_version_id' => 0,
        'current_revision'  => 9,
        'contract_version'  => 1,
        'source'            => 'gateway',
    );
}

$GLOBALS['routing_actor']     = 4;
$GLOBALS['routing_preflight'] = routing_preflight();
$controller                   = new Free_Library_REST_Uploads_Controller();

$without_context_cases = array(
    'subtitle_claim_with_subtitle_upload' => array(
        routing_row(routing_claim('subtitle', array('subtitle_upload' => array('declared_size' => 58))), 'subtitle'),
        routing_request(),
    ),
    'generic_lms_claim'                   => array(
        routing_row(routing_claim('main')),
        routing_request(),
    ),
    'subtitle_upload_without_claim'       => array(
        routing_row(array('subtitle_upload' => array('declared_size' => 58)), 'main'),
        routing_request(),
    ),
    'subtitle_version_role_without_claim' => array(
        routing_row(array(), 'subtitle'),
        routing_request(),
    ),
);

foreach ($without_context_cases as $case => [$row, $request]) {
    $db                          = new Routing_DB($row);
    $GLOBALS['wpdb']             = $db;
    $GLOBALS['routing_preflight'] = routing_preflight();
    Free_Library_Media_Service::$constructions  = 0;
    Free_Library_Media_Service::$processing_calls = 0;
    Free_Library_LMS_Subtitle_Upload_Service::$completions = 0;
    $before                      = clone $row;

    $result = $controller->process_gdrive_file($request);

    routing_assert(
        is_wp_error($result)
        && 'lms_upload_context_required' === $result->get_error_code()
        && 400 === ($result->get_error_data()['status'] ?? null),
        "{$case}: omitting LMS context must refuse with lms_upload_context_required 400"
    );
    routing_assert(0 === Free_Library_Media_Service::$constructions, "{$case}: generic media processing must not be constructed");
    routing_assert(0 === Free_Library_Media_Service::$processing_calls, "{$case}: generic provider processing must not run");
    routing_assert(0 === Free_Library_LMS_Subtitle_Upload_Service::$completions, "{$case}: subtitle completion must not run without context");
    routing_assert(0 === $db->updates && 0 === $db->inserts, "{$case}: no database write is attempted");
    routing_assert($before == $db->row, "{$case}: the staged row remains unchanged");
}

// A stored subtitle claim with a matching LMS context still routes to the
// validated subtitle completion, never to the generic processor.
$db                          = new Routing_DB(routing_row(routing_claim('subtitle', array('subtitle_upload' => array('declared_size' => 58))), 'subtitle'));
$GLOBALS['wpdb']             = $db;
$GLOBALS['routing_preflight'] = routing_preflight('subtitle');
Free_Library_Media_Service::$constructions  = 0;
Free_Library_Media_Service::$processing_calls = 0;
Free_Library_LMS_Subtitle_Upload_Service::$completions = 0;
$result = $controller->process_gdrive_file(routing_request(routing_lms_request('subtitle')));
routing_assert(is_wp_error($result) && 'fixture_subtitle_routed' === $result->get_error_code(), 'a stored subtitle claim with matching context must route to subtitle completion');
routing_assert(1 === Free_Library_LMS_Subtitle_Upload_Service::$completions, 'subtitle completion must be invoked once');
routing_assert(0 === Free_Library_Media_Service::$constructions && 0 === Free_Library_Media_Service::$processing_calls, 'stored subtitle completion must never reach generic provider processing');

// A stored generic LMS claim with matching context still reaches generic
// processing and keeps the claim metadata path.
$db                          = new Routing_DB(routing_row(routing_claim('main')));
$GLOBALS['wpdb']             = $db;
$GLOBALS['routing_preflight'] = routing_preflight('main');
Free_Library_Media_Service::$constructions  = 0;
Free_Library_Media_Service::$processing_calls = 0;
Free_Library_LMS_Subtitle_Upload_Service::$completions = 0;
$result = $controller->process_gdrive_file(routing_request(routing_lms_request('main')));
routing_assert(is_wp_error($result) && 'fixture_provider_reached' === $result->get_error_code(), 'a stored generic LMS claim with matching context must still reach generic processing');
routing_assert(1 === Free_Library_Media_Service::$processing_calls, 'generic processing must run once for a matching LMS context');
routing_assert(0 === Free_Library_LMS_Subtitle_Upload_Service::$completions, 'a generic LMS claim must not route to subtitle completion');

// An ordinary staged upload without LMS metadata still reaches generic
// processing unchanged.
$db                          = new Routing_DB(routing_row(array(), 'main'));
$GLOBALS['wpdb']             = $db;
Free_Library_Media_Service::$constructions  = 0;
Free_Library_Media_Service::$processing_calls = 0;
$result = $controller->process_gdrive_file(routing_request());
routing_assert(is_wp_error($result) && 'fixture_provider_reached' === $result->get_error_code(), 'an ordinary actor-owned Drive upload must retain generic processing');
routing_assert(1 === Free_Library_Media_Service::$processing_calls, 'ordinary generic processing must still run once');

fwrite(STDOUT, "Upload LMS claim routing regression passed.\n");

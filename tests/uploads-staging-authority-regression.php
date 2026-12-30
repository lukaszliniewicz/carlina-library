<?php // phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Standalone controller fixture path is fixed by the PHP contract runner.
/**
 * Upload staging must require an approved principal with an authoring
 * authority that can later attach the staged file.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/');
define('DAY_IN_SECONDS', 86400);
define('MB_IN_BYTES', 1048576);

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

function sanitize_key($value): string
{
    return strtolower((string) preg_replace('/[^a-z0-9_-]/', '', (string) $value));
}

function sanitize_text_field($value): string
{
    return trim(strip_tags((string) $value));
}

function sanitize_file_name($value): string
{
    return (string) preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $value);
}

function rest_sanitize_boolean($value): bool
{
    return (bool) $value;
}

function wp_json_encode($value): string
{
    return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}

function wp_unslash($value)
{
    return $value;
}

function trailingslashit($path): string
{
    return rtrim((string) $path, '/\\') . '/';
}

function wp_normalize_path($path): string
{
    return str_replace('\\', '/', (string) $path);
}

function current_time($type = 'mysql')
{
    return 'timestamp' === $type ? time() : date('Y-m-d H:i:s');
}

function wp_date($format, $timestamp): string
{
    return date((string) $format, (int) $timestamp);
}

function apply_filters($hook, $value)
{
    unset($hook);
    return $value;
}

function get_option($name, $default = false)
{
    return $GLOBALS['staging_options'][$name] ?? $default;
}

function is_user_logged_in(): bool
{
    return !empty($GLOBALS['staging_logged_in']);
}

function get_current_user_id(): int
{
    return (int) $GLOBALS['staging_actor'];
}

function iarf_user_is_approved($user_id): bool
{
    return in_array((int) $user_id, $GLOBALS['staging_approved_users'], true);
}

function groups_get_user_groups($user_id): array
{
    return array('groups' => $GLOBALS['staging_groups_by_user'][(int) $user_id] ?? array());
}

function groups_is_user_member($user_id, $group_id): bool
{
    return in_array((int) $group_id, $GLOBALS['staging_groups_by_user'][(int) $user_id] ?? array(), true);
}

function groups_is_user_admin($user_id, $group_id): bool
{
    unset($user_id, $group_id);
    return false;
}

function free_library_is_editor_or_admin(): bool
{
    return (int) $GLOBALS['staging_actor'] === (int) $GLOBALS['staging_editor'];
}

function free_library_localization_migration_ready(): bool
{
    return true;
}

function wp_convert_hr_to_bytes($value): int
{
    unset($value);
    return 512 * MB_IN_BYTES;
}

function add_filter($hook, $callback, $priority = 10, $accepted_args = 1): bool
{
    unset($hook, $callback, $priority, $accepted_args);
    return true;
}

function remove_filter($hook, $callback, $priority = 10): bool
{
    unset($hook, $callback, $priority);
    return true;
}

function wp_raise_memory_limit($context = 'admin'): bool
{
    unset($context);
    return true;
}

function free_library_should_encrypt($mime_type, $size, $name): bool
{
    unset($mime_type, $size, $name);
    return false;
}

function wp_max_upload_size(): int
{
    return 100 * MB_IN_BYTES;
}

final class WP_REST_Response
{
    public function __construct(private array $data, private int $status = 200)
    {
    }

    public function get_data(): array
    {
        return $this->data;
    }

    public function get_status(): int
    {
        return $this->status;
    }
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

final class Staging_Authority_DB
{
    public $last_error = '';
    public int $staged_count = 0;
    public int $reads = 0;
    /** @var array<int,int> */
    public array $collection_groups = array();
    /** @var array<int,array{query:string,args:array<int,mixed>}> */
    public array $prepared_queries = array();
    public bool $fail_collection_query = false;

    public function prepare($query, ...$args): string
    {
        $index = 0;
        $prepared = preg_replace_callback(
            '/%[id]/',
            static function ($match) use ($args, &$index): string {
                $value = $args[$index] ?? null;
                ++$index;
                if ('%i' === $match[0]) {
                    return '`' . str_replace('`', '``', (string) $value) . '`';
                }
                return (string) (int) $value;
            },
            (string) $query
        );
        $this->prepared_queries[] = array('query' => (string) $prepared, 'args' => $args);
        return (string) $prepared;
    }

    public function get_var($query)
    {
        $probe = (string) $query;
        if (str_contains($probe, 'bp_group_id IN')) {
            if ($this->fail_collection_query) {
                $this->last_error = 'Synthetic collection query failure.';
                return null;
            }
            $this->last_error = '';
            if (preg_match('/bp_group_id IN \(([^)]*)\)/', $probe, $match)) {
                foreach (array_filter(array_map('trim', explode(',', $match[1])), 'strlen') as $raw_id) {
                    if (in_array((int) $raw_id, $this->collection_groups, true)) {
                        return '1';
                    }
                }
            }
            return null;
        }
        $this->last_error = '';
        ++$this->reads;
        return $this->staged_count;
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

    public function insert($data): ?array
    {
        unset($data);
        return null;
    }
}

final class Free_Library_Item_File_Service {}
/** Person 13 may add books of their own (ADR-0226). */
final class Free_Library_Own_Works
{
    public static function may_add(?int $user = null): bool
    {
        return 13 === $user;
    }
}
final class Free_Library_Download_Read_Context {}
final class Free_Library_LMS_Subtitle_Upload_Service {}

final class Free_Library_LMS_Document_Upload_Service
{
    public static function is_candidate($context, $rawName, $rawMime): bool
    {
        unset($context, $rawName, $rawMime);
        return false;
    }
}
final class Free_Library_GDrive_Adoption_Service {}
final class Free_Library_YouTube_Upload_Claim_Service {}

final class Free_Library_Local_Storage {
    public static array $calls = array();
    public static bool $private_folder = true;

    public function protected_root_status(): array
    {
        return array('path' => '/fixture', 'ready' => self::$private_folder, 'reason' => self::$private_folder ? 'ready' : 'parent_not_writable');
    }

    public static function allowed_extensions(): array
    {
        return array('pdf', 'epub', 'txt', 'vtt');
    }

    public function upload_file($file, $relative_folder = null, $filename = null, $visibility = 'public')
    {
        self::$calls[] = array($file, $relative_folder, $filename, $visibility);
        return $GLOBALS['staging_upload_result'] ?? new WP_Error('security_error', 'File type not allowed for security reasons.');
    }
}

final class Free_Library_LMS_Authoring_Adapter
{
    public static int $calls = 0;

    public static function preflight_media_upload($course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, $user_id = null): array
    {
        ++self::$calls;
        return array(
            'decision'          => 'allow',
            'reason'            => 'policy_allowed',
            'course_id'         => (int) $course_id,
            'entity_type'       => (string) $entity_type,
            'entity_id'         => (int) $entity_id,
            'role'              => (string) $role,
            'language_code'     => (string) $language_code,
            'timeline_group'    => (string) $timeline_group,
            'expected_revision' => (int) $expected_revision,
            'source_version_id' => 0,
            'current_revision'  => (int) $expected_revision,
            'contract_version'  => 1,
            'source'            => 'gateway',
            'user_id'           => $user_id,
        );
    }

    public static function revalidate_media_upload(...$arguments): array
    {
        unset($arguments);
        return self::preflight_media_upload(41, 'attachment', 31, 'main', 'en', 'original', 9, 8);
    }
}

final class Staging_Authority_Request
{
    public function __construct(private array $params, private array $files = array(), private string $route = '')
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

    public function get_file_params(): array
    {
        return $this->files;
    }

    public function get_route(): string
    {
        return $this->route;
    }
}

require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-membership-adapter.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-group-adapter.php';
require_once dirname(__DIR__) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php';

function staging_authority_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function staging_authority_set_person(string $person): void
{
    $people = array(
        'anonymous'         => array(false, 0, false, array(), 0),
        'signed_in_nonmember' => array(true, 4, false, array(), 0),
        'approved_member'   => array(true, 5, true, array(), 0),
        'group_member'      => array(true, 6, true, array(301), 0),
        'group_without_collection' => array(true, 10, true, array(302), 0),
        'group_with_collection' => array(true, 11, true, array(301), 0),
        'high_group_member' => array(true, 12, true, array(1000), 0),
        'editor'            => array(true, 7, true, array(), 7),
        'lms_writer'        => array(true, 8, true, array(), 0),
        'unapproved_lms_writer' => array(true, 9, false, array(), 0),
        'adds_own_books'    => array(true, 13, true, array(), 0),
    );
    [$loggedIn, $actor, $approved, $groups, $editor] = $people[$person];
    $GLOBALS['staging_logged_in']   = $loggedIn;
    $GLOBALS['staging_actor']       = $actor;
    $GLOBALS['staging_approved_users'] = $approved ? array($actor) : array();
    $GLOBALS['staging_groups_by_user'] = array($actor => $groups);
    $GLOBALS['staging_editor']      = $editor;
}

function staging_authority_lms_params(): array
{
    return array(
        'lms_course_id'     => 41,
        'lms_entity_type'   => 'attachment',
        'lms_entity_id'     => 31,
        'version_role'      => 'main',
        'language_code'     => 'en',
        'timeline_group'    => 'original',
        'expected_revision' => 9,
    );
}

$GLOBALS['staging_groups_by_user'] = array();
$GLOBALS['staging_approved_users'] = array();
$GLOBALS['staging_editor']         = 0;
$GLOBALS['staging_logged_in']      = false;
$GLOBALS['staging_actor']          = 0;
$GLOBALS['wpdb']                    = new Staging_Authority_DB();
$GLOBALS['wpdb']->collection_groups = array_merge(range(1, 100), array(301, 1000));
$controller                         = new Free_Library_REST_Uploads_Controller();

$staging_route = '/free-library/v1/uploads/file';
$expected_route_allow = array(
    'anonymous'              => false,
    'signed_in_nonmember'    => false,
    'approved_member'        => false,
    'group_member'           => true,
    'editor'                 => true,
    'lms_writer'             => true,
    'unapproved_lms_writer'  => false,
);
foreach ($expected_route_allow as $person => $expected) {
    staging_authority_set_person($person);
    $params = in_array($person, array('lms_writer', 'unapproved_lms_writer'), true) ? staging_authority_lms_params() : array();
    $allowed = $controller->check_logged_in(new Staging_Authority_Request($params, array(), $staging_route));
    staging_authority_assert($expected === $allowed, "{$person}: staging route permission must be " . ($expected ? 'allowed' : 'denied'));
}

// Non-staging upload routes still require at least an approved principal.
staging_authority_set_person('approved_member');
staging_authority_assert(true === $controller->check_logged_in(new Staging_Authority_Request(array(), array(), '/free-library/v1/uploads/process-gdrive-file')), 'approved member can reach non-staging upload processing to be checked against the staged row');
staging_authority_set_person('signed_in_nonmember');
staging_authority_assert(false === $controller->check_logged_in(new Staging_Authority_Request(array(), array(), '/free-library/v1/uploads/process-gdrive-file')), 'unapproved principal is denied non-staging upload routes');

// Group members need a group that currently has at least one collection.
staging_authority_set_person('group_without_collection');
staging_authority_assert(false === $controller->check_logged_in(new Staging_Authority_Request(array(), array(), $staging_route)), 'member of a group with no collection is refused');
staging_authority_set_person('group_with_collection');
staging_authority_assert(true === $controller->check_logged_in(new Staging_Authority_Request(array(), array(), $staging_route)), 'member of a group whose collection exists is admitted');
$GLOBALS['wpdb']->prepared_queries = array();
staging_authority_set_person('high_group_member');
staging_authority_assert(true === $controller->check_logged_in(new Staging_Authority_Request(array(), array(), $staging_route)), 'member of a high-numbered group beyond 100 collection groups is admitted');
$prepared = end($GLOBALS['wpdb']->prepared_queries);
staging_authority_assert(is_array($prepared) && false !== strpos($prepared['query'], 'SELECT 1 FROM `wp_free_library_collections` WHERE bp_group_id IN (1000) LIMIT 1'), 'high-numbered group admission uses the exact collected group id query');
$GLOBALS['wpdb']->fail_collection_query = true;
staging_authority_set_person('group_with_collection');
staging_authority_assert(false === $controller->check_logged_in(new Staging_Authority_Request(array(), array(), $staging_route)), 'a collection query database error refuses staging');
$GLOBALS['wpdb']->fail_collection_query = false;
$GLOBALS['wpdb']->last_error = '';

$staging_methods = array(
    'native_file' => static function (object $controller, array $params) {
        return $controller->smart_upload_file(new Staging_Authority_Request($params, array(), '/free-library/v1/uploads/file'));
    },
    'drive_url'   => static function (object $controller, array $params) {
        return $controller->get_gdrive_upload_url(new Staging_Authority_Request($params, array(), '/free-library/v1/uploads/gdrive-url'));
    },
);

foreach ($staging_methods as $label => $call) {
    foreach (array('signed_in_nonmember', 'approved_member', 'unapproved_lms_writer') as $person) {
        staging_authority_set_person($person);
        $params = 'unapproved_lms_writer' === $person ? staging_authority_lms_params() : array();
        Free_Library_LMS_Authoring_Adapter::$calls = 0;
        $GLOBALS['wpdb']->reads = 0;
        $result = $call($controller, $params);
        staging_authority_assert(
            is_wp_error($result)
            && 'upload_staging_forbidden' === $result->get_error_code()
            && 403 === ($result->get_error_data()['status'] ?? null),
            "{$label} {$person}: staging must be refused with 403"
        );
        staging_authority_assert(0 === $GLOBALS['wpdb']->reads, "{$label} {$person}: unauthorized staging performs no quota read");
        if ('unapproved_lms_writer' === $person) {
            staging_authority_assert(0 === Free_Library_LMS_Authoring_Adapter::$calls, "{$label} unapproved LMS writer: approval is checked before gateway preflight");
        }
    }

    foreach (array('group_member', 'editor', 'lms_writer', 'adds_own_books') as $person) {
        staging_authority_set_person($person);
        $params = 'lms_writer' === $person ? staging_authority_lms_params() : array();
        $GLOBALS['wpdb']->staged_count = 0;
        $result = $call($controller, $params);
        $expected_code = 'drive_url' === $label ? 'bad_request' : 'no_file';
        staging_authority_assert(
            is_wp_error($result) && $expected_code === $result->get_error_code(),
            "{$label} {$person}: authorized staging reaches the missing file-detail refusal"
        );
    }

    // The daily quota remains a second limit for authorized principals.
    staging_authority_set_person('group_member');
    $GLOBALS['wpdb']->staged_count = 10;
    $result = $call($controller, array());
    staging_authority_assert(
        is_wp_error($result)
        && 'staged_upload_limit' === $result->get_error_code()
        && 429 === ($result->get_error_data()['status'] ?? null),
        "{$label} group_member: authorized staging still respects the daily quota"
    );

    staging_authority_set_person('approved_member');
    $GLOBALS['wpdb']->staged_count = 10;
    $result = $call($controller, array());
    staging_authority_assert(
        is_wp_error($result) && 'upload_staging_forbidden' === $result->get_error_code(),
        "{$label} approved_member: authority refusal precedes the quota limit"
    );
    $GLOBALS['wpdb']->staged_count = 0;
}

// A local driver extension refusal is reported as an unsupported upload type,
// not as an opaque storage failure that invites client retries.
staging_authority_set_person('editor');
$GLOBALS['staging_upload_result'] = new WP_Error('security_error', 'File type not allowed for security reasons.');
Free_Library_Local_Storage::$calls = array();
$unsupported_source = tempnam(sys_get_temp_dir(), 'fl-unsupported-upload-');
file_put_contents($unsupported_source, 'synthetic unsupported upload bytes');
try {
    $unsupported = $controller->smart_upload_file(
        new Staging_Authority_Request(
            array('visibility' => 'public', 'storage_provider' => 'local'),
            array('file' => array('name' => 'sample.mobi', 'tmp_name' => $unsupported_source, 'type' => 'application/octet-stream')),
            '/free-library/v1/uploads/file'
        )
    );
    staging_authority_assert(is_wp_error($unsupported), 'local type refusal returns a WordPress error');
    staging_authority_assert('unsupported_file_type' === $unsupported->get_error_code(), 'local type refusal has a distinct finite error code');
    staging_authority_assert(415 === ($unsupported->get_error_data()['status'] ?? null), 'local type refusal returns HTTP 415');
    $accepted = $unsupported->get_error_data()['accepted_extensions'] ?? array();
    staging_authority_assert(is_array($accepted) && in_array('pdf', $accepted, true) && ! in_array('mobi', $accepted, true), 'local type refusal reports the accepted extensions');

    // Real storage failures keep their existing opaque retry envelope.
    $GLOBALS['staging_upload_result'] = new WP_Error('fixture_storage_stop', 'Fixture stops before persistence.');
    $storage_failure = $controller->smart_upload_file(
        new Staging_Authority_Request(
            array('visibility' => 'public', 'storage_provider' => 'local'),
            array('file' => array('name' => 'sample.txt', 'tmp_name' => $unsupported_source, 'type' => 'text/plain')),
            '/free-library/v1/uploads/file'
        )
    );
    staging_authority_assert(is_wp_error($storage_failure) && 'upload_failed' === $storage_failure->get_error_code() && 500 === ($storage_failure->get_error_data()['status'] ?? null), 'real local storage failure keeps the bounded 500 upload_failed envelope');

    // Who may read the item is settled after the upload, so its file is private. Only a library that
    // visitors may read goes on without a private folder, and never for a private item.
    $privacy_cases = array(
        'a private folder'                          => array(true, 'public', array(), 'private'),
        'no private folder, for visitors'           => array(false, 'public', array(), 'public'),
        'no private folder, a private item'         => array(false, 'private', array(), 'private'),
        'no private folder, reading for members'    => array(false, 'public', array('free_library_access_visibility' => 'members'), 'private'),
        'no private folder, catalogue for members'  => array(false, 'public', array('free_library_catalogue_visibility' => 'members'), 'private'),
    );
    foreach ($privacy_cases as $label => list($folder, $asked, $options, $expected)) {
        Free_Library_Local_Storage::$private_folder = $folder;
        Free_Library_Local_Storage::$calls          = array();
        $GLOBALS['staging_options']                 = $options;
        $controller->smart_upload_file(
            new Staging_Authority_Request(
                array('visibility' => $asked, 'storage_provider' => 'local'),
                array('file' => array('name' => 'sample.txt', 'tmp_name' => $unsupported_source, 'type' => 'text/plain')),
                '/free-library/v1/uploads/file'
            )
        );
        staging_authority_assert(array($expected) === array_column(Free_Library_Local_Storage::$calls, 3), "an upload with {$label} is stored as {$expected}");
    }
    $GLOBALS['staging_options'] = array();
    Free_Library_Local_Storage::$private_folder = true;
} finally {
    @unlink($unsupported_source);
}

fwrite(STDOUT, "Upload staging authority regression passed.\n");

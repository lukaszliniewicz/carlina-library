<?php // phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Standalone controller fixture path is fixed by the PHP contract runner.
/**
 * LMS subtitle upload paths must load WordPress's file helpers before calling
 * wp_tempnam(), because REST requests do not include wp-admin/includes/file.php.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

function subtitle_temp_load_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function subtitle_temp_load_cleanup(string $root): void
{
    if (!is_dir($root)) {
        return;
    }
    $iterator = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($iterator as $item) {
        if ($item->isDir()) {
            @rmdir($item->getPathname());
        } else {
            @unlink($item->getPathname());
        }
    }
    @rmdir($root);
}

function subtitle_temp_load_run_child(string $mode): int
{
    $root = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'fl-subtitle-temp-load-' . $mode . '-' . bin2hex(random_bytes(6));
    if (!mkdir($root . '/public/wp-admin/includes', 0700, true) && !is_dir($root . '/public/wp-admin/includes')) {
        fwrite(STDERR, "fixture root unavailable\n");
        return 2;
    }
    register_shutdown_function('subtitle_temp_load_cleanup', $root);
    define('ABSPATH', $root . '/public/');
    define('DAY_IN_SECONDS', 86400);
    define('MB_IN_BYTES', 1048576);
    file_put_contents(
        ABSPATH . 'wp-admin/includes/file.php',
        <<<'PHP'
<?php
$GLOBALS['subtitle_temp_file_loaded'] = ($GLOBALS['subtitle_temp_file_loaded'] ?? 0) + 1;
if (!function_exists('wp_tempnam')) {
    function wp_tempnam($filename = '')
    {
        $GLOBALS['subtitle_tempnam_calls'][] = $filename;
        return tempnam(sys_get_temp_dir(), 'fl-subtitle-temp-load-');
    }
}
PHP
    );

    $GLOBALS['subtitle_temp_file_loaded'] = 0;
    $GLOBALS['subtitle_tempnam_calls']    = array();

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

    function apply_filters($hook, $value)
    {
        unset($hook);
        return $value;
    }

    function sanitize_key($value): string
    {
        return preg_replace('/[^a-z0-9_-]/', '', strtolower((string) $value));
    }

    function sanitize_text_field($value): string
    {
        return trim(strip_tags((string) $value));
    }

    function sanitize_file_name($value): string
    {
        return preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $value);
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

    function wp_normalize_path($value): string
    {
        return str_replace('\\', '/', (string) $value);
    }

    function trailingslashit($value): string
    {
        return rtrim((string) $value, '/\\') . '/';
    }

    function current_time($type = 'mysql')
    {
        return 'timestamp' === $type ? time() : date('Y-m-d H:i:s');
    }

    function wp_date($format, $timestamp): string
    {
        return date((string) $format, (int) $timestamp);
    }

    function get_current_user_id(): int
    {
        return 19;
    }

    function free_library_is_editor_or_admin(): bool
    {
        return 'controller' === $GLOBALS['subtitle_temp_mode'];
    }

    function free_library_localization_migration_ready(): bool
    {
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

    function get_option($name, $default = false)
    {
        unset($name);
        return $default;
    }

    function wp_upload_dir(): array
    {
        return array('basedir' => ABSPATH . 'uploads', 'baseurl' => 'https://example.test/uploads', 'error' => false);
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

    $GLOBALS['subtitle_temp_mode'] = $mode;

    if ('service' === $mode) {
        final class Free_Library_Upload_Version_Persistence
        {
            public function __construct(private $db = null, private int $actor = 0)
            {
            }
        }

        final class Subtitle_Temp_Service_Media
        {
            public static function subtitle_drive_archive_state()
            {
                return 'ready';
            }

            public static function extract_subtitle_archive($metadata): ?array
            {
                unset($metadata);
                return null;
            }
        }

        class_alias('Subtitle_Temp_Service_Media', 'Free_Library_Media_Service');

        final class Free_Library_Google_Drive_API
        {
            public static function instance(): self
            {
                return new self();
            }

            public function is_authorized(): bool
            {
                return true;
            }

            public function get_file_details($id, $fields = ''): object
            {
                unset($id, $fields);
                return new class () {
                    public function getId(): string
                    {
                        return 'drive-sub-1';
                    }

                    public function getMimeType(): string
                    {
                        return 'application/x-subrip';
                    }

                    public function getSize(): string
                    {
                        return '58';
                    }

                    public function getTrashed(): bool
                    {
                        return false;
                    }
                };
            }

            public function download_file_to_path_bounded($id, $path, $limit)
            {
                unset($id, $path, $limit);
                return new WP_Error('fixture_download_stop', 'Synthetic stop after temporary allocation.');
            }
        }

        require_once dirname(__DIR__) . '/free-library/includes/services/class-free-library-lms-subtitle-upload-service.php';

        $service  = new Free_Library_LMS_Subtitle_Upload_Service(
            array(
                'lms_version_fields'        => static fn($context) => array(),
                'lms_claim_metadata'        => static fn($context, $extra) => wp_json_encode(array_merge($extra, array('lms_upload_claim' => array('claimed_by_user_id' => 19)))),
                'assert_staged_lms_claim'   => static fn($version, $context, $source) => true,
                'canonical_version_payload' => static fn($version) => array(),
            )
        );
        $staging  = new Free_Library_Upload_Version_Persistence();
        $staged   = (object) array(
            'id'               => 701,
            'item_id'          => 0,
            'author_id'        => 19,
            'source_type'      => 'google_drive',
            'source_value'     => 'drive-sub-1',
            'readiness_status' => 'pending',
            'version_role'     => 'subtitle',
            'language_code'    => 'en',
            'timeline_group'   => 'original',
            'source_metadata'  => wp_json_encode(
                array(
                    'upload_state'      => 'pending',
                    'provider'          => 'google_drive',
                    'lms_upload_claim'  => array(
                        'course_id'          => 41,
                        'entity_type'        => 'attachment',
                        'entity_id'          => 31,
                        'role'               => 'subtitle',
                        'language_code'      => 'en',
                        'timeline_group'     => 'original',
                        'source_version_id'  => 0,
                        'expected_revision'  => 9,
                        'claimed_by_user_id' => 19,
                    ),
                    'subtitle_upload'   => array('declared_size' => 58),
                )
            ),
        );
        $lms      = array(
            'course_id'         => 41,
            'entity_type'       => 'attachment',
            'entity_id'         => 31,
            'role'              => 'subtitle',
            'language_code'     => 'en',
            'timeline_group'    => 'original',
            'expected_revision' => 9,
            'source_version_id' => 0,
        );
        $result   = $service->complete($staged, $lms, 'drive-sub-1', $staging);
        subtitle_temp_load_assert(is_wp_error($result) && 'fixture_download_stop' === $result->get_error_code(), 'service completion must reach the download after loading wp_tempnam');
        subtitle_temp_load_assert(1 === $GLOBALS['subtitle_temp_file_loaded'], 'subtitle service completion must load wp-admin/includes/file.php once');
        subtitle_temp_load_assert(array('lms-subtitle-drive.vtt') === $GLOBALS['subtitle_tempnam_calls'], 'subtitle service must allocate its download temp through the loaded helper');
        fwrite(STDOUT, "PASS service\n");
        return 0;
    }

    if ('controller' === $mode) {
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
            public function __construct(private $db = null, private int $actor = 0)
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
        final class Free_Library_Download_Read_Context {}
        final class Free_Library_LMS_Document_Upload_Service {}
        final class Free_Library_LMS_Subtitle_Upload_Service {}
        final class Free_Library_GDrive_Adoption_Service {}
        final class Free_Library_YouTube_Upload_Claim_Service {}

        final class Free_Library_Media_Service
        {
            public function convert_timed_text_to_vtt($bytes)
            {
                unset($bytes);
                return "WEBVTT\n\n1\n00:00:00.000 --> 00:00:01.000\nHello\n";
            }

            public function count_canonical_subtitle_cues($vtt): int
            {
                unset($vtt);
                return 1;
            }

            public static function subtitle_drive_archive_state()
            {
                return new WP_Error('fixture_archive_stop', 'Synthetic stop after canonical temp staging.');
            }
        }

        final class Free_Library_Local_Storage
        {
            public function upload_file($file, $time = null, $name = null, $visibility = 'public'): string
            {
                unset($file, $time, $name, $visibility);
                return 'protected-local://fixture/subtitle.vtt';
            }

            public function delete_file($reference): bool
            {
                unset($reference);
                return true;
            }
        }

        final class Free_Library_LMS_Authoring_Adapter
        {
            public static function preflight_media_upload($course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, $user_id = null): array
            {
                return array(
                    'decision'           => 'allow',
                    'reason'             => 'policy_allowed',
                    'course_id'          => (int) $course_id,
                    'entity_type'        => (string) $entity_type,
                    'entity_id'          => (int) $entity_id,
                    'role'               => (string) $role,
                    'language_code'      => (string) $language_code,
                    'timeline_group'     => (string) $timeline_group,
                    'expected_revision'  => (int) $expected_revision,
                    'source_version_id'  => 0,
                    'current_revision'   => (int) $expected_revision,
                    'contract_version'   => 1,
                    'source'             => 'gateway',
                    'user_id'            => $user_id,
                );
            }
        }

        final class Subtitle_Temp_Controller_Request
        {
            public function __construct(private array $params, private array $files)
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
        }

        require_once dirname(__DIR__) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php';

        $source = ABSPATH . 'direct-subtitle.srt';
        file_put_contents($source, "1\n00:00:00,000 --> 00:00:01,000\nHello\n");
        $GLOBALS['wpdb'] = new class () {
            public $last_error = '';
        };
        $controller = new Free_Library_REST_Uploads_Controller();
        $result     = $controller->smart_upload_file(
            new Subtitle_Temp_Controller_Request(
                array(
                    'lms_course_id'     => 41,
                    'lms_entity_type'   => 'attachment',
                    'lms_entity_id'     => 31,
                    'version_role'      => 'subtitle',
                    'language_code'     => 'en',
                    'timeline_group'    => 'original',
                    'expected_revision' => 9,
                    'storage_provider'  => 'local',
                    'visibility'        => 'private',
                ),
                array(
                    'file' => array(
                        'name'     => 'direct-subtitle.srt',
                        'tmp_name' => $source,
                        'type'     => 'text/plain',
                    ),
                )
            )
        );
        subtitle_temp_load_assert(is_wp_error($result) && 'fixture_archive_stop' === $result->get_error_code(), 'direct subtitle upload must reach archive staging after loading wp_tempnam');
        subtitle_temp_load_assert(1 === $GLOBALS['subtitle_temp_file_loaded'], 'direct subtitle upload must load wp-admin/includes/file.php once');
        subtitle_temp_load_assert(array('lms-subtitle.vtt') === $GLOBALS['subtitle_tempnam_calls'], 'direct subtitle upload must allocate its canonical temp through the loaded helper');
        fwrite(STDOUT, "PASS controller\n");
        return 0;
    }

    fwrite(STDERR, "Unknown mode.\n");
    return 2;
}

if (isset($argv[1]) && '--child' === $argv[1]) {
    exit(subtitle_temp_load_run_child((string) ($argv[2] ?? '')));
}

/**
 * Run one isolated child because wp_tempnam() is global function state.
 *
 * @return array{exit:int,stdout:string,stderr:string}
 */
function subtitle_temp_load_spawn(string $mode): array
{
    $process = proc_open(
        array(PHP_BINARY, __FILE__, '--child', $mode),
        array(
            0 => array('pipe', 'r'),
            1 => array('pipe', 'w'),
            2 => array('pipe', 'w'),
        ),
        $pipes,
        null,
        null,
        array('bypass_shell' => true)
    );
    subtitle_temp_load_assert(is_resource($process), "{$mode}: child process could not start");
    fclose($pipes[0]);
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    return array('exit' => proc_close($process), 'stdout' => (string) $stdout, 'stderr' => (string) $stderr);
}

foreach (array('service', 'controller') as $mode) {
    $outcome = subtitle_temp_load_spawn($mode);
    $failure = '';
    if (0 !== $outcome['exit']) {
        $failure = "{$mode} child exited {$outcome['exit']}: {$outcome['stderr']}{$outcome['stdout']}";
    } elseif (false === strpos($outcome['stdout'], "PASS {$mode}")) {
        $failure = "{$mode} child did not report its pass: {$outcome['stdout']}";
    }
    if ('' !== $failure) {
        fwrite(STDERR, $failure . "\n");
        exit(1);
    }
}

// The canonical temp writes must prove their exact byte count: a short write
// is not distinguishable from success by a false-only check.
$subtitle_service_source   = file_get_contents(dirname(__DIR__) . '/free-library/includes/services/class-free-library-lms-subtitle-upload-service.php');
$uploads_controller_source = file_get_contents(dirname(__DIR__) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php');
subtitle_temp_load_assert(2 === substr_count((string) $subtitle_service_source, 'Free_Library_Files::write_exact(') && false === strpos((string) $subtitle_service_source, 'file_put_contents('), 'subtitle service canonical temp writes prove their exact byte count');
subtitle_temp_load_assert(false !== strpos((string) $uploads_controller_source, 'Free_Library_Files::write_exact( $canonical_subtitle_tmp, $canonical_vtt )'), 'direct subtitle canonical temp write proves its exact byte count');

fwrite(STDOUT, "Upload subtitle temp-load regression passed.\n");

<?php // phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Standalone controller fixture path is fixed by the PHP contract runner.
/**
 * Drive PDF previews must allocate their temporary download under the
 * WordPress temporary directory, never relative to the process working
 * directory.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

$preview_temp_dir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'fl-preview-path-' . bin2hex(random_bytes(6));
if (!mkdir($preview_temp_dir, 0700, true) && !is_dir($preview_temp_dir)) {
    fwrite(STDERR, "FAIL: preview fixture temp directory unavailable.\n");
    exit(1);
}
define('ABSPATH', $preview_temp_dir . '/public/');
define('MB_IN_BYTES', 1048576);
mkdir(ABSPATH . 'wp-admin/includes', 0700, true);
file_put_contents(ABSPATH . 'wp-admin/includes/file.php', "<?php\n");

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

function wp_normalize_path($path): string
{
    return str_replace('\\', '/', (string) $path);
}

function trailingslashit($path): string
{
    return rtrim((string) $path, '/\\') . '/';
}

function get_temp_dir(): string
{
    return $GLOBALS['preview_temp_dir'];
}

/**
 * Emulate WordPress wp_tempnam() argument handling for the isolated fixture.
 */
function wp_tempnam($filename = '', $dir = '')
{
    $GLOBALS['preview_tempnam_calls'][] = array($filename, $dir);
    if ('' === $dir) {
        $dir = get_temp_dir();
    }
    $filename = basename((string) $filename);
    $filename = preg_replace('/[^a-z0-9-_.]/i', '', $filename);
    return trailingslashit($dir) . $filename . '-' . bin2hex(random_bytes(4)) . '.tmp';
}

function get_current_user_id(): int
{
    return 5;
}

function free_library_is_editor_or_admin(): bool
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

final class Preview_Path_DB
{
    public $last_error = '';

    public function __construct(private object $row)
    {
    }

    public function prepare($query, ...$args): string
    {
        unset($args);
        return (string) $query;
    }

    public function get_row($query): object
    {
        unset($query);
        return $this->row;
    }
}

final class Preview_Path_Details
{
    public function getSize(): int
    {
        return 16;
    }

    public function getMimeType(): string
    {
        return 'application/pdf';
    }

    public function getName(): string
    {
        return 'preview.pdf';
    }
}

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

    public function get_file_details($id, $fields = ''): Preview_Path_Details
    {
        unset($id, $fields);
        return new Preview_Path_Details();
    }

    public function download_file_to_path($id, $path)
    {
        unset($id);
        $GLOBALS['preview_download_paths'][] = $path;
        $bytes = "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n";
        return false === file_put_contents($path, $bytes) ? new WP_Error('download_failed', 'write failed') : true;
    }
}

function free_library_generate_pdf_covers($path, $base, $max_pages = 3): array
{
    unset($path, $base, $max_pages);
    return array();
}

final class Free_Library_Item_File_Service {}
final class Free_Library_Upload_Version_Persistence {}
final class Free_Library_Download_Read_Context {}
final class Free_Library_LMS_Document_Upload_Service {}
final class Free_Library_LMS_Subtitle_Upload_Service {}
final class Free_Library_GDrive_Adoption_Service {}
final class Free_Library_YouTube_Upload_Claim_Service {}

final class Preview_Path_Request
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

$GLOBALS['preview_temp_dir']       = $preview_temp_dir;
$GLOBALS['preview_tempnam_calls']  = array();
$GLOBALS['preview_download_paths'] = array();
$GLOBALS['wpdb']                   = new Preview_Path_DB(
    (object) array(
        'id'           => 501,
        'item_id'      => 0,
        'author_id'    => 5,
        'source_type'  => 'google_drive',
        'source_value' => 'drive-preview-501',
    )
);

require_once dirname(__DIR__) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php';

$controller = new Free_Library_REST_Uploads_Controller();
$result     = $controller->generate_previews(
    new Preview_Path_Request(
        array(
            'gdrive_id'      => 'drive-preview-501',
            'staged_file_id' => 501,
        )
    )
);

$failures = array();
if (!($result instanceof WP_REST_Response) || 200 !== $result->get_status()) {
    $failures[] = 'authorized staged Drive preview must complete without error';
}
if (1 !== count($GLOBALS['preview_tempnam_calls'])) {
    $failures[] = 'wp_tempnam must be called exactly once';
} else {
    [$filename_hint, $directory] = $GLOBALS['preview_tempnam_calls'][0];
    if ('fl_pdf_' !== $filename_hint) {
        $failures[] = 'wp_tempnam must receive the filename hint fl_pdf_, got ' . var_export($filename_hint, true);
    }
    if (!is_string($directory) || '' !== $directory) {
        $failures[] = 'wp_tempnam must use get_temp_dir() as its directory, got ' . var_export($directory, true);
    }
}
if (1 !== count($GLOBALS['preview_download_paths'])) {
    $failures[] = 'the Drive PDF must be downloaded exactly once';
} else {
    $downloaded = $GLOBALS['preview_download_paths'][0];
    $prefix     = trailingslashit(wp_normalize_path(get_temp_dir()));
    if (!str_starts_with(wp_normalize_path($downloaded), $prefix)) {
        $failures[] = 'downloaded preview path must be inside get_temp_dir(), got ' . $downloaded;
    }
}

// Remove the fixture's disposable temporary root.
foreach (array('file.php') as $fixture_file) {
    $fixture_path = ABSPATH . 'wp-admin/includes/' . $fixture_file;
    if (is_file($fixture_path)) {
        unlink($fixture_path);
    }
}
@rmdir(ABSPATH . 'wp-admin/includes');
@rmdir(ABSPATH . 'wp-admin');
@rmdir(rtrim(ABSPATH, '/'));
@rmdir($preview_temp_dir);

if (array() !== $failures) {
    fwrite(STDERR, 'FAIL: ' . implode('; ', $failures) . "\n");
    exit(1);
}
fwrite(STDOUT, "Upload preview temp path regression passed.\n");

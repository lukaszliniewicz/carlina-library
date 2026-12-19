<?php

declare(strict_types=1);

$root = sys_get_temp_dir() . '/free-library-media-' . bin2hex(random_bytes(5));
define('ABSPATH', $root . '/public/');
define('FREE_LIBRARY_PRIVATE_MEDIA_DIR', $root . '/private');

class WP_Error {
    private $code;
    private $message;
    public function __construct($code = '', $message = '') { $this->code = $code; $this->message = $message; }
    public function get_error_code() { return $this->code; }
    public function get_error_message() { return $this->message; }
}

function is_wp_error($value) { return $value instanceof WP_Error; }
function __($text, $domain = '') { return $text; }
function trailingslashit($path) { return rtrim($path, '/\\') . '/'; }
function wp_normalize_path($path) { return str_replace('\\', '/', $path); }
function wp_unslash($value) { return $value; }
function apply_filters($hook, $value) {
    if ('free_library_private_media_root' === $hook && isset($GLOBALS['media_storage_private_root'])) {
        return $GLOBALS['media_storage_private_root'];
    }
    return $value;
}
function wp_mkdir_p($path) { return is_dir($path) || mkdir($path, 0777, true); }
function sanitize_file_name($name) { return preg_replace('/[^a-zA-Z0-9._-]/', '-', $name); }
if (!function_exists('mime_content_type')) {
    function mime_content_type($path) {
        $image = @getimagesize($path);
        return is_array($image) && !empty($image['mime']) ? $image['mime'] : false;
    }
}
function wp_unique_filename($directory, $filename) {
    if (!file_exists(trailingslashit($directory) . $filename)) return $filename;
    $info = pathinfo($filename);
    return $info['filename'] . '-2' . (isset($info['extension']) ? '.' . $info['extension'] : '');
}
function wp_upload_dir($time = null, $create_dir = true) {
    if ($create_dir && !is_dir(ABSPATH . 'uploads')) mkdir(ABSPATH . 'uploads', 0777, true);
    return array('basedir' => ABSPATH . 'uploads', 'baseurl' => 'https://example.test/uploads', 'error' => false);
}
function fail_storage_test($message) { fwrite(STDERR, "FAIL: {$message}\n"); exit(1); }
function remove_test_tree($path) {
    if (!is_dir($path)) return;
    foreach (array_diff(scandir($path), array('.', '..')) as $entry) {
        $target = $path . '/' . $entry;
        is_link($target) || !is_dir($target) ? @unlink($target) : remove_test_tree($target);
    }
    @rmdir($path);
}

mkdir(ABSPATH, 0777, true);
require_once __DIR__ . '/../free-library/includes/services/class-free-library-local-storage.php';

$read_only_storage = new Free_Library_Local_Storage(false);
$read_only_storage->get_path('protected-local://items/missing/cover.png');
if (is_dir(ABSPATH . 'uploads') || is_dir(ABSPATH . 'uploads/free-library') || is_dir(FREE_LIBRARY_PRIVATE_MEDIA_DIR)) fail_storage_test('Read-only storage resolution must not create the uploads, public Library, or protected roots.');

$source = $root . '/source.png';
file_put_contents(
    $source,
    base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAusB9WlRjk8AAAAASUVORK5CYII=', true)
);

$symlink_target = $root . '/outside-private';
$public_symlink = ABSPATH . 'private-link';
mkdir($symlink_target, 0777, true);
if (!symlink($symlink_target, $public_symlink)) fail_storage_test('The storage containment regression requires a local directory symlink.');
$GLOBALS['media_storage_private_root'] = $public_symlink;
$_SERVER['DOCUMENT_ROOT'] = ABSPATH;
$symlink_storage = new Free_Library_Local_Storage(false);
$symlink_private = $symlink_storage->upload_file(array('name' => 'source.png', 'tmp_name' => $source, 'type' => 'image/png'), 'items/item_2/', 'cover.png', 'private');
if (!is_wp_error($symlink_private) || 'free_library_private_root_public' !== $symlink_private->get_error_code()) fail_storage_test('Protected storage must reject a public document-root symlink even when its canonical target is outside the web root.');

$sibling = $root . '/sibling';
mkdir($sibling, 0777, true);
$GLOBALS['media_storage_private_root'] = $sibling . '/../public/private-link';
$dot_segment_storage = new Free_Library_Local_Storage(false);
$dot_segment_private = $dot_segment_storage->upload_file(array('name' => 'source.png', 'tmp_name' => $source, 'type' => 'image/png'), 'items/item_2/', 'cover.png', 'private');
if (!is_wp_error($dot_segment_private) || 'free_library_private_root_invalid' !== $dot_segment_private->get_error_code()) fail_storage_test('Protected storage must reject dot-segment aliases before public-path symlink containment checks.');
unset($GLOBALS['media_storage_private_root'], $_SERVER['DOCUMENT_ROOT']);

$storage = new Free_Library_Local_Storage();
$_SERVER['DOCUMENT_ROOT'] = $root;
$document_root_private = $storage->upload_file(array('name' => 'source.png', 'tmp_name' => $source, 'type' => 'image/png'), 'items/item_3/', 'cover.png', 'private');
if (!is_wp_error($document_root_private) || 'free_library_private_root_public' !== $document_root_private->get_error_code()) fail_storage_test('Protected storage must reject a canonical path inside the web server document root.');
unset($_SERVER['DOCUMENT_ROOT']);

$private = $storage->upload_file(array('name' => 'source.png', 'tmp_name' => $source, 'type' => 'image/png'), 'items/item_4/', 'cover.png', 'private');
if (is_wp_error($private)) fail_storage_test('Private upload failed: ' . $private->get_error_code() . ' — ' . $private->get_error_message());
if (!Free_Library_Local_Storage::is_protected_reference($private)) fail_storage_test('Private uploads must return opaque references.');
if ($storage->get_url($private) !== '') fail_storage_test('Protected references must not produce direct URLs.');
$private_path = $storage->get_path($private);
if (!$private_path || hash_file('sha256', $source) !== hash_file('sha256', $private_path)) fail_storage_test('Private uploads must resolve to verified files.');
if ($storage->get_path('protected-local://../public/file.jpg') !== '') fail_storage_test('Protected storage must reject traversal references.');

$public = $storage->upload_file(array('name' => 'source.png', 'tmp_name' => $source, 'type' => 'image/png'), 'items/item_5/', 'cover.png', 'public');
if (is_wp_error($public) || Free_Library_Local_Storage::is_protected_reference($public)) fail_storage_test('Public uploads must retain public references.');
if (strpos($storage->get_url($public), 'https://example.test/uploads/') !== 0) fail_storage_test('Public references must retain direct URLs.');
if (true !== $storage->delete_file($public) || file_exists($storage->get_path($public))) fail_storage_test('Local deletion must report success and remove the physical file.');
if (true !== $storage->delete_file($public)) fail_storage_test('Local deletion retries must treat an already-missing file as success.');
if (!is_wp_error($storage->delete_file('../outside.txt'))) fail_storage_test('Traversal references must fail closed during deletion.');

remove_test_tree($root);
fwrite(STDOUT, "PASS: Free Library media storage regression checks\n");

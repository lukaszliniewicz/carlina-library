<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/fake-wordpress/');

final class WP_Error {
    public function __construct(public string $code, public string $message = '', public array $data = array()) {}
}
final class WP_REST_Server {
    const READABLE = 'GET';
    const CREATABLE = 'POST';
    const EDITABLE = 'POST, PUT, PATCH';
    const DELETABLE = 'DELETE';
}
class WP_REST_Controller {}
final class WP_REST_Response {
    public array $headers = array();
    public function __construct(public mixed $data = null, public int $status = 200) {}
    public function set_status(int $status): void {
        $this->status = $status;
    }
    public function header(string $name, string $value): void {
        $this->headers[$name] = $value;
    }
}
final class WP_REST_Request implements ArrayAccess {
    public function __construct(private string $route, private array $params) {}
    public function get_route(): string {
        return $this->route;
    }
    public function get_file_params(): array {
        return $this->params['files'] ?? array();
    }
    public function get_body(): string {
        return $this->params['body'] ?? '';
    }
    public function get_param(string $key): mixed {
        return $this->params[$key] ?? null;
    }
    public function offsetExists(mixed $offset): bool {
        return isset($this->params[$offset]);
    }
    public function offsetGet(mixed $offset): mixed {
        return $this->params[$offset] ?? null;
    }
    public function offsetSet(mixed $offset, mixed $value): void {}
    public function offsetUnset(mixed $offset): void {}
}
final class Free_Library_REST_API {
    public static function instance(): self {
        return new self();
    }
    public function get_namespace(): string {
        return 'free-library/v1';
    }
}

$GLOBALS['routes'] = array();
$GLOBALS['filters'] = array();
$GLOBALS['actor'] = 'signed_out';
const SOURCES_REST_ACTORS = array(
    'signed_out' => array(0, array()),
    'reader' => array(5, array('read')),
    'source_manager' => array(6, array('free_library_manage_sources')),
    'administrator' => array(7, array('manage_options')),
    'contributor' => array(8, array('edit_posts')),
);

function __(string $text, string $domain = ''): string {
    return $text;
}
function register_rest_route(string $namespace, string $route, array $definitions): void {
    $GLOBALS['routes']['/' . $namespace . $route] = $definitions;
}
function wp_json_encode(mixed $value): string|false {
    return json_encode($value);
}
function wp_max_upload_size(): int {
    return 2097152;
}
function wp_delete_file(string $path): bool {
    return !is_file($path) || unlink($path);
}
function add_filter(string $hook, callable $callback, int $priority = 10, int $args = 1): void {
    $GLOBALS['filters'][$hook] = $callback;
}
function is_multisite(): bool {
    return false;
}
function get_transient(string $key): mixed {
    return false;
}
function get_current_user_id(): int {
    return SOURCES_REST_ACTORS[$GLOBALS['actor']][0];
}
function is_user_logged_in(): bool {
    return get_current_user_id() > 0;
}
function user_can(int $user_id, string $capability): bool {
    foreach (SOURCES_REST_ACTORS as list($id, $capabilities)) {
        if ($id === $user_id) {
            if (in_array('manage_options', $capabilities, true) && in_array($capability, array('edit_posts', 'edit_others_posts'), true)) {
                return true;
            }
            return in_array($capability, $capabilities, true);
        }
    }
    return false;
}
function current_user_can(string $capability): bool {
    return user_can(get_current_user_id(), $capability);
}
$GLOBALS['sources_rest_options'] = array();
$GLOBALS['sources_rest_users']   = array(5 => 'Reader', 6 => 'Librarian', 7 => 'Administrator', 8 => 'Contributor');
function get_option(string $name, mixed $fallback = false): mixed {
    return array_key_exists($name, $GLOBALS['sources_rest_options']) ? $GLOBALS['sources_rest_options'][$name] : $fallback;
}
function update_option(string $name, mixed $value, mixed $autoload = null): bool {
    $GLOBALS['sources_rest_options'][$name] = $value;
    return true;
}
function delete_option(string $name): bool {
    unset($GLOBALS['sources_rest_options'][$name]);
    return true;
}
function get_userdata(int $user): object|false {
    return isset($GLOBALS['sources_rest_users'][$user]) ? (object) array('ID' => $user, 'display_name' => $GLOBALS['sources_rest_users'][$user]) : false;
}
function wp_roles(): object {
    return (object) array('roles' => array(
        'administrator' => array('capabilities' => array('manage_options' => true, 'edit_posts' => true)),
        'contributor'   => array('capabilities' => array('edit_posts' => true)),
        'subscriber'    => array('capabilities' => array()),
    ));
}
function get_users(array $args): array {
    $capabilities = array();
    foreach ((array) ($args['role__in'] ?? array()) as $role) {
        foreach (array_keys((array) (wp_roles()->roles[$role]['capabilities'] ?? array())) as $capability) {
            $capabilities[$capability] = true;
        }
    }
    $users = array();
    foreach ($GLOBALS['sources_rest_users'] as $id => $name) {
        foreach (array_keys($capabilities) as $capability) {
            if (user_can((int) $id, $capability)) {
                $users[] = (object) array('ID' => $id, 'display_name' => $name);
                break;
            }
        }
    }
    usort($users, static fn(object $a, object $b): int => strcmp($a->display_name, $b->display_name));
    return array_slice($users, 0, (int) $args['number']);
}

require_once __DIR__ . '/fixtures/source-service-fakes.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-membership-adapter.php';
require_once dirname(__DIR__) . '/free-library/includes/free-library-permissions.php';
require_once dirname(__DIR__) . '/free-library/includes/rest-api/class-free-library-rest-sources-controller.php';

function sources_rest_assert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

$temp = sys_get_temp_dir() . '/free-library-sources-rest-' . bin2hex(random_bytes(8));
sources_rest_assert(mkdir($temp . '/Books', 0700, true) && mkdir($temp . '/Music', 0700), 'Fixture folders must be created.');

$registry = new Source_Fake_Registry();
$scans = new Source_Fake_Scan_Store();
$jobs = new Source_Fake_Job_Store();
$lock = new Source_Fake_Lock();
$ready = true;
$applied = 0;
$service_removals = new Source_Fake_Removal_Store($registry);
$service = new Free_Library_Source_Service(array(
    'removal_store' => $service_removals,
    'roots_reader' => new Free_Library_Source_Roots_Reader(array('library' => $temp), array('abspath' => ABSPATH)),
    'source_registry' => $registry,
    'scan_store' => $scans,
    'job_store' => $jobs,
    'analysis_store' => new Source_Fake_Analysis_Store(),
    'proposal_store' => new Source_Fake_Proposal_Store(),
    'reconciliation_store' => new Source_Fake_Reconciliation_Store(),
    'lookup_store' => new Source_Fake_Lookup_Store(),
    'lock' => $lock,
    'wake' => static function (): void {},
    'sleeper' => static function (): void {},
    'schema_verify' => static function () use (&$ready): array {
        return array('verified' => $ready);
    },
    'schema_preflight' => static fn(): array => array('status' => 'not_applied'),
    'schema_apply' => static function () use (&$applied, &$ready): array {
        ++$applied;
        $ready = true;
        return array('status' => 'applied');
    },
    'arm_worker' => static function (): void {},
));
$temp_imports = sys_get_temp_dir() . '/free-library-imports-rest-' . bin2hex(random_bytes(8));
mkdir($temp_imports, 0700, true);
$imported = new class() {
    public int $read = 0;
    public function read_count(string $source): ?int {
        return $this->read;
    }
};
$uploads = new Free_Library_Catalogue_Uploads(new class($temp_imports) {
    public function __construct(private string $root) {}
    public function protected_folder(string $name, bool $create): ?string {
        return is_dir($this->root . '/' . $name) || ($create && mkdir($this->root . '/' . $name, 0700)) ? $this->root . '/' . $name . '/' : null;
    }
}, static fn(string $from, string $to): bool => rename($from, $to));
$proposals = new Source_Fake_Proposal_Store();
$import_ports = array(
    'uploads' => $uploads,
    'source_registry' => $registry,
    'import_store' => $imported,
    'job_store' => $jobs,
    'lock' => $lock,
    'wake' => static function (): void {},
);
$imports = new Free_Library_Catalogue_Import_Service($import_ports);
$catalogue = new Free_Library_Source_Service(array(
    'roots_reader' => new Free_Library_Source_Roots_Reader(array('library' => $temp), array('abspath' => ABSPATH)),
    'analysis_store' => new Source_Fake_Analysis_Store(),
    'reconciliation_store' => new Source_Fake_Reconciliation_Store(),
    'lookup_store' => new Source_Fake_Lookup_Store(),
    'source_registry' => $registry,
    'scan_store' => $scans,
    'job_store' => $jobs,
    'proposal_store' => $proposals,
    'import_store' => $imported,
    'uploads' => $uploads,
    'removal_store' => $removals = new Source_Fake_Removal_Store($registry),
    'lock' => $lock,
    'wake' => static function (): void {},
    'schema_verify' => static fn(): array => array('verified' => true),
));
(new Free_Library_REST_Sources_Controller($service, null, $imports))->register_routes();

/** Dispatch one request as WordPress does, refusals included. */
$answers = array();
$call = static function (string $actor, string $method, string $path, array $params = array()) use (&$answers): WP_REST_Response {
    $GLOBALS['actor'] = $actor;
    $route = '/free-library/v1' . $path;
    foreach ($GLOBALS['routes'] as $pattern => $definitions) {
        if (1 !== preg_match('~^' . $pattern . '$~', $route, $matches)) {
            continue;
        }
        foreach ($definitions as $definition) {
            if (!in_array($method, array_map('trim', explode(',', (string) $definition['methods'])), true)) {
                continue;
            }
            $request = new WP_REST_Request($route, $params + array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY));
            $result = $definition['permission_callback']($request);
            if (true === $result) {
                $result = $definition['callback']($request);
            }
            if ($result instanceof WP_Error) {
                $result = new WP_REST_Response(array('code' => $result->code, 'message' => $result->message), $result->data['status']);
            }
            $response = $GLOBALS['filters']['rest_post_dispatch']($result, null, $request);
            sources_rest_assert('private, no-store' === ($response->headers['Cache-Control'] ?? null), "Every answer is private: {$method} {$path} as {$actor}");
            $answers[] = $response->data;
            return $response;
        }
    }
    sources_rest_assert(false, "No route: {$method} {$path}");
};

$other = new WP_REST_Response(array(), 200);
sources_rest_assert(array() === $GLOBALS['filters']['rest_post_dispatch']($other, null, new WP_REST_Request('/free-library/v1/sources-other', array()))->headers, 'Other routes are left alone.');

// Adding, folders and setup need an administrator; the rest a source manager.
$unknown = '123e4567-e89b-42d3-a456-999999999999';
$cases = array(
    array('GET', '/sources', false),
    array('POST', '/sources', true),
    array('POST', '/sources/setup', true),
    array('GET', '/sources/folders', true),
    array('POST', "/sources/{$unknown}/scan", false),
    array('POST', "/sources/{$unknown}/cancel", false),
    array('POST', "/sources/{$unknown}/pause", false),
    array('POST', "/sources/{$unknown}/resume", false),
    array('POST', "/sources/{$unknown}/lookups", false),
    array('PUT', "/sources/{$unknown}/owner", true),
    array('POST', "/sources/{$unknown}/schedule", false),
    array('POST', "/sources/{$unknown}/confirm-absent", false),
    array('POST', "/sources/{$unknown}/reconnect", true),
    array('POST', '/sources/connections', true),
    array('GET', '/sources/connections/' . str_repeat('0', 32), true),
    array('DELETE', '/sources/connections/' . str_repeat('0', 32), true),
    array('GET', '/sources/connections/' . str_repeat('0', 32) . '/folders', true),
    array('POST', '/sources/imports/files', true),
    array('POST', '/sources/imports/files/' . str_repeat('0', 32), true),
    array('DELETE', '/sources/imports/files/' . str_repeat('0', 32), true),
    array('POST', '/sources/imports', true),
    array('POST', '/sources/uploads', true),
    array('GET', "/sources/{$unknown}/upload", true),
    array('PUT', "/sources/{$unknown}/upload", true),
    array('POST', "/sources/{$unknown}/upload", true),
    array('DELETE', "/sources/{$unknown}", true),
    array('GET', "/sources/{$unknown}/removal", true),
    array('GET', "/sources/{$unknown}/copying", true),
    array('POST', "/sources/{$unknown}/copying", true),
    array('DELETE', "/sources/{$unknown}/copying", true),
);
sources_rest_assert(23 === count($GLOBALS['routes']), 'Twenty-three route templates are registered.');
foreach ($cases as [$method, $path, $admin_only]) {
    sources_rest_assert(401 === $call('signed_out', $method, $path)->status, "Signed out must be refused: {$method} {$path}");
    sources_rest_assert(403 === $call('reader', $method, $path)->status, "A reader must be refused: {$method} {$path}");
    $manager = $call('source_manager', $method, $path)->status;
    sources_rest_assert($admin_only ? 403 === $manager : 403 !== $manager, "Source manager: {$method} {$path} gave {$manager}");
    sources_rest_assert(!in_array($call('administrator', $method, $path)->status, array(401, 403), true), "Administrator: {$method} {$path}");
}

// Setup.
$ready = false;
$empty = $call('source_manager', 'GET', '/sources');
sources_rest_assert(200 === $empty->status && array('setup' => 'needs_setup', 'can_add' => false, 'roots' => array(), 'refused' => array(), 'sources' => array(), 'without_source' => 0, 'connect' => array('ready' => false, 'reason' => 'no_key')) === $empty->data, 'Without tables the lists are empty.');
$blocked = $call('administrator', 'POST', '/sources', array('alias' => 'library', 'folder' => 'Books', 'label' => 'Books'));
sources_rest_assert(503 === $blocked->status && 'source_not_ready' === $blocked->data['code'] && array() === $registry->sources, 'Nothing is added without tables.');
sources_rest_assert(400 === $call('administrator', 'POST', '/sources/setup')->status && 400 === $call('administrator', 'POST', '/sources/setup', array('confirm' => 'yes'))->status && 0 === $applied, 'Setup must be confirmed with true.');
$set = $call('administrator', 'POST', '/sources/setup', array('confirm' => true));
sources_rest_assert(200 === $set->status && 'ready' === $set->data['setup'] && 1 === $applied, 'Confirmed setup applies the tables.');

// The journey.
$folders = $call('administrator', 'GET', '/sources/folders', array('alias' => 'library', 'folder' => ''));
sources_rest_assert(200 === $folders->status && array('alias', 'folder', 'blocked', 'parent', 'folders', 'more') === array_keys($folders->data) && array('Books', 'Music') === array_column($folders->data['folders'], 'name'), 'Folders answer in the fixed shape.');
sources_rest_assert(400 === $call('administrator', 'GET', '/sources/folders', array('alias' => array('library')))->status && 404 === $call('administrator', 'GET', '/sources/folders', array('alias' => 'library', 'folder' => 'nowhere'))->status, 'Folder refusals.');
$added = $call('administrator', 'POST', '/sources', array('alias' => 'library', 'folder' => 'Books', 'label' => ' Books '));
sources_rest_assert(200 === $added->status && 'Books' === $added->data['label'] && 'never_scanned' === $added->data['activity']['state'], 'Adding answers with the entry.');
$id = $added->data['source_id'];
$overlap = $call('administrator', 'POST', '/sources', array('alias' => 'library', 'label' => 'All'));
sources_rest_assert(409 === $overlap->status && 'source_overlap' === $overlap->data['code'] && false !== strpos($overlap->data['message'], 'Books'), 'An overlap names the source.');
sources_rest_assert(400 === $call('administrator', 'POST', '/sources', array('alias' => 'library'))->status, 'A missing name is refused.');
$scanned = $call('source_manager', 'POST', "/sources/{$id}/scan");
sources_rest_assert(200 === $scanned->status && 'scanning' === $scanned->data['activity']['state'] && $id === $scanned->data['source_id'], 'Scan answers with the entry.');
$overview = $call('source_manager', 'GET', '/sources');
sources_rest_assert(false === $overview->data['can_add'] && array($scanned->data) === $overview->data['sources'] && 0 === $overview->data['without_source'] && 'library' === $overview->data['roots'][0]['alias'], 'The overview lists the source.');
sources_rest_assert(200 === $call('source_manager', 'POST', "/sources/{$id}/cancel")->status && 'failed' === $scans->sessions[0]['lifecycle_state'], 'Cancel ends the scan.');
$paused = $call('source_manager', 'POST', "/sources/{$id}/pause");
sources_rest_assert(200 === $paused->status && false === $paused->data['enabled'], 'Pause answers with the entry.');
$refused = $call('source_manager', 'POST', "/sources/{$id}/scan");
sources_rest_assert(409 === $refused->status && 'source_disabled' === $refused->data['code'], 'A paused source is not scanned.');
sources_rest_assert(true === $call('source_manager', 'POST', "/sources/{$id}/resume")->data['enabled'], 'Resume answers with the entry.');
$off = $call('source_manager', 'GET', '/sources')->data['sources'][0]['lookups'];
$on = $call('source_manager', 'POST', "/sources/{$id}/lookups", array('enabled' => true));
sources_rest_assert(false === $off && 200 === $on->status && true === $on->data['lookups'], 'Lookups are off until turned on, and the answer is the entry.');
sources_rest_assert(false === $call('source_manager', 'POST', "/sources/{$id}/lookups", array('enabled' => false))->data['lookups'], 'And can be turned off.');
$refused_switch = $call('source_manager', 'POST', "/sources/{$id}/lookups", array('enabled' => 'yes'));
sources_rest_assert(400 === $refused_switch->status && false === $call('source_manager', 'GET', '/sources')->data['sources'][0]['lookups'], 'Only true or false turns the switch.');
$daily = $call('source_manager', 'POST', "/sources/{$id}/schedule", array('every' => 'daily'));
sources_rest_assert(200 === $daily->status && 'daily' === $daily->data['every'] && is_string($daily->data['next_scan']), 'A timed scan is switched on, and the answer is the entry.');
foreach (array('hourly', 1, true, array('daily')) as $wrong) {
    $refused_every = $call('source_manager', 'POST', "/sources/{$id}/schedule", array('every' => $wrong));
    sources_rest_assert(400 === $refused_every->status && 'source_invalid_request' === $refused_every->data['code'], 'Only off, daily or weekly: ' . json_encode($wrong));
}
sources_rest_assert(400 === $call('source_manager', 'POST', "/sources/{$id}/schedule")->status && 'daily' === $call('source_manager', 'GET', '/sources')->data['sources'][0]['every'], 'A refusal changes nothing.');
$switched_off = $call('source_manager', 'POST', "/sources/{$id}/schedule", array('every' => 'off'))->data;
sources_rest_assert('off' === $switched_off['every'] && null === $switched_off['next_scan'], 'And it is switched off.');
foreach (array('scan', 'cancel', 'pause', 'resume') as $action) {
    sources_rest_assert(404 === $call('source_manager', 'POST', "/sources/{$unknown}/{$action}")->status && 400 === $call('source_manager', 'POST', "/sources/abc/{$action}")->status, "Unknown and malformed sources: {$action}");
}
$lock->refuse = true;
sources_rest_assert(409 === $call('source_manager', 'POST', "/sources/{$id}/scan")->status, 'A busy lock is 409.');
$registry->broken = true;
$broken = $call('source_manager', 'GET', '/sources');
sources_rest_assert(503 === $broken->status && 'source_list_unreadable' === $broken->data['code'] && false === strpos($broken->data['message'], 'database_unavailable'), 'Store failures are 503 without database words.');

// A catalogue file, from upload to discard. The import routes answer with the entry of the sources service.
$ready = true;
$registry->broken = false;
$lock->refuse = false;
$jobs->pending = array();
// Sources that belong to somebody: the owners list, adding with an owner, changing it, refusing a fixed one.
$GLOBALS['sources_rest_options'] = array();
$without_owners = $call('administrator', 'GET', '/sources');
sources_rest_assert(200 === $without_owners->status && !array_key_exists('owners', $without_owners->data), 'The owners list is missing while own books are switched off.');
$GLOBALS['sources_rest_options']['free_library_own_works'] = 'on';
$admins_owners = $call('administrator', 'GET', '/sources');
sources_rest_assert(200 === $admins_owners->status && array(array('id' => 7, 'name' => 'Administrator'), array('id' => 8, 'name' => 'Contributor')) === $admins_owners->data['owners'], 'An administrator sees who may own, by name, while own books are kept.');
$managers_sources = $call('source_manager', 'GET', '/sources');
sources_rest_assert(200 === $managers_sources->status && !array_key_exists('owners', $managers_sources->data), 'A source manager does not get the owners list.');
$bad_owner = $call('administrator', 'POST', '/sources', array('alias' => 'library', 'folder' => 'Music', 'label' => 'Music', 'owner' => 5));
sources_rest_assert(400 === $bad_owner->status && 'source_owner' === $bad_owner->data['code'], 'An account that may not own one is refused with 400.');
$bad_type = $call('administrator', 'POST', '/sources', array('alias' => 'library', 'folder' => 'Music', 'label' => 'Music', 'owner' => 'x'));
sources_rest_assert(400 === $bad_type->status && 'source_invalid_request' === $bad_type->data['code'], 'An owner that is no number is refused.');
$with_owner = $call('administrator', 'POST', '/sources', array('alias' => 'library', 'folder' => 'Music', 'label' => 'Music', 'owner' => 8));
$music_id = $with_owner->data['source_id'] ?? '';
sources_rest_assert(200 === $with_owner->status && array('id' => 8, 'name' => 'Contributor') === ($with_owner->data['owner'] ?? null), 'Adding with an owner answers with the entry carrying the owner.');
sources_rest_assert(403 === $call('source_manager', 'GET', '/sources')->status, 'While a source belongs to somebody a source manager no longer looks after sources.');
sources_rest_assert(403 === $call('source_manager', 'PUT', "/sources/{$music_id}/owner", array('owner' => 7))->status, 'Only an administrator changes an owner.');
$service_removals->has_work = true;
$fixed = $call('administrator', 'PUT', "/sources/{$music_id}/owner", array('owner' => 7));
sources_rest_assert(409 === $fixed->status && 'source_owner_fixed' === $fixed->data['code'], 'After a work has come the owner is fixed with 409.');
$service_removals->has_work = false;
$changed_owner = $call('administrator', 'PUT', "/sources/{$music_id}/owner", array('owner' => 7));
sources_rest_assert(200 === $changed_owner->status && array('id' => 7, 'name' => 'Administrator') === $changed_owner->data['owner'], 'Changing an owner answers with the entry.');
unset($GLOBALS['sources_rest_users'][7]);
$service_removals->has_work = true;
$new_owner = $call('administrator', 'PUT', "/sources/{$music_id}/owner", array('owner' => 8));
sources_rest_assert(200 === $new_owner->status && array('id' => 8, 'name' => 'Contributor') === $new_owner->data['owner'], 'When the owner account is gone the owner can be set anew despite works.');
$GLOBALS['sources_rest_users'][7] = 'Administrator';
$service_removals->has_work = false;
$back = $call('administrator', 'PUT', "/sources/{$music_id}/owner", array('owner' => 0));
sources_rest_assert(200 === $back->status && null === $back->data['owner'] && 200 === $call('source_manager', 'GET', '/sources')->status, 'Owner 0 makes it everybody\'s again and a source manager may look after sources.');
$GLOBALS['sources_rest_options'] = array();
unset($registry->sources[$music_id]);

$GLOBALS['routes'] = array();
(new Free_Library_REST_Sources_Controller($catalogue, null, $imports))->register_routes();
$csv = static function (string $content) use ($temp_imports): array {
    $path = $temp_imports . '/tmp' . bin2hex(random_bytes(4));
    file_put_contents($path, $content);
    return array('files' => array('file' => array('name' => 'list.csv', 'tmp_name' => $path, 'error' => 0)));
};
$missing = $call('administrator', 'POST', '/sources/imports/files');
sources_rest_assert(400 === $missing->status && 'source_file_missing' === $missing->data['code'], 'No file is said.');
$sheet = $call('administrator', 'POST', '/sources/imports/files', $csv("PK\x03\x04"));
sources_rest_assert(400 === $sheet->status && 'source_spreadsheet_file' === $sheet->data['code'], 'A spreadsheet is said.');
$uploaded = $call('administrator', 'POST', '/sources/imports/files', $csv("Name,Writer\nOne,Ann Example\nTwo,Bo Example\n"));
sources_rest_assert(201 === $uploaded->status && array('upload', 'name', 'size_bytes', 'before', 'format', 'encoding', 'layout', 'records', 'left_out', 'examples') === array_keys($uploaded->data), 'An upload answers with a reading.');
$upload = $uploaded->data['upload'];
$chosen = array('encoding' => 'utf-8', 'delimiter' => ',', 'has_heading' => true, 'fields' => array('title', 'authors'));
$reread = $call('administrator', 'POST', "/sources/imports/files/{$upload}", array('fields' => $chosen['fields']));
sources_rest_assert(200 === $reread->status && 2 === $reread->data['records'] && $chosen['fields'] === array_column($reread->data['layout']['columns'], 'field'), 'Other choices give another reading.');
$none = $call('administrator', 'POST', '/sources/imports', array('upload' => $upload, 'label' => 'List') + array('fields' => array('nothing', 'authors')) + $chosen);
sources_rest_assert(400 === $none->status && 'source_no_works' === $none->data['code'], 'No titles, no import.');
$GLOBALS['sources_rest_options']['free_library_own_works'] = 'on';
$bad_import_owner = $call('administrator', 'POST', '/sources/imports', array('upload' => $upload, 'label' => 'List', 'owner' => 5) + $chosen);
sources_rest_assert(400 === $bad_import_owner->status && 'source_owner' === $bad_import_owner->data['code'], 'An import refuses an owner who may not own.');
$made = $call('administrator', 'POST', '/sources/imports', array('upload' => $upload, 'label' => ' List ', 'owner' => 8) + $chosen);
sources_rest_assert(201 === $made->status && 'catalogue_file' === $made->data['kind'] && 'List' === $made->data['label'] && array('id' => 8, 'name' => 'Contributor') === ($made->data['owner'] ?? null), 'An import answers with the entry, its owner too: ' . json_encode($made->data));
$source = $made->data['source_id'];
$clear_import_owner = $call('administrator', 'PUT', "/sources/{$source}/owner", array('owner' => 0));
sources_rest_assert(200 === $clear_import_owner->status && null === $clear_import_owner->data['owner'], 'The owner of an imported list can be taken away immediately.');
$GLOBALS['sources_rest_options'] = array();
sources_rest_assert(array('name' => 'list.csv', 'format' => 'csv', 'records' => 2, 'read' => 0, 'left_out' => 0) === $made->data['import'] && array('state' => 'importing', 'found' => 0, 'reason' => null) === $made->data['activity'], 'It is being imported.');
sources_rest_assert(null === $made->data['place'] && null === $made->data['last_scan'] && null === $made->data['lookups'] && true === $made->data['reachable'] && array(0) === array_values(array_unique($made->data['files'])) && array(0) === array_values(array_unique($made->data['links'])), 'It has no folder, scan or files.');
$jobs->pending = array();
sources_rest_assert(array('state' => 'failed', 'found' => 0, 'reason' => 'import_stopped') === $call('source_manager', 'GET', '/sources')->data['sources'][1]['activity'], 'Without a job it has stopped.');
$queued = count($jobs->enqueued);
$gone_on = $call('source_manager', 'POST', "/sources/{$source}/scan");
sources_rest_assert(200 === $gone_on->status && count($jobs->enqueued) === $queued + 1 && 'importing' === $gone_on->data['activity']['state'], 'Scan goes on with it.');
foreach (array('pause', 'resume', 'cancel', 'lookups', 'schedule', 'confirm-absent') as $action) {
    $unsupported = $call('source_manager', 'POST', "/sources/{$source}/{$action}", array('enabled' => true, 'every' => 'daily', 'scan_ref' => 'scan_v1_fake00000000'));
    sources_rest_assert(409 === $unsupported->status && 'source_unsupported_type' === $unsupported->data['code'], "A catalogue file is not scanned: {$action}");
}
// Its file is swept while a chosen work waits: the work is still made.
$jobs->pending = array();
$proposals->counts[$source] = array('accepted' => 1);
$bytes = file_get_contents($temp_imports . '/imports/' . $upload);
unlink($temp_imports . '/imports/' . $upload);
$queued = count($jobs->enqueued);
$swept = $call('source_manager', 'POST', "/sources/{$source}/scan");
sources_rest_assert(404 === $swept->status && 'source_upload_gone' === $swept->data['code'] && count($jobs->enqueued) === $queued + 1 && 'source_apply' === end($jobs->enqueued)['kind'], 'Chosen works do not wait for the file: ' . json_encode(array($swept, end($jobs->enqueued))));
file_put_contents($temp_imports . '/imports/' . $upload, $bytes);
$jobs->pending = array();
$imported->read = 2;
sources_rest_assert(array('state' => 'failed', 'found' => null, 'reason' => 'stalled') === $call('source_manager', 'GET', '/sources')->data['sources'][1]['activity'], 'A chosen work without its job waits for somebody.');
foreach (array('GET', 'POST', 'DELETE') as $method) {
    $unsupported = $call('administrator', $method, "/sources/{$source}/copying");
    sources_rest_assert(409 === $unsupported->status && 'source_unsupported_type' === $unsupported->data['code'], "A catalogue file has nothing to copy: {$method}");
    $missing = $call('administrator', $method, "/sources/{$unknown}/copying");
    sources_rest_assert(404 === $missing->status && 'source_not_found' === $missing->data['code'], "No such source: {$method}");
}
$folders = new class() {
    public string $start = 'ok';
    public array $overview = array('state' => 'idle', 'files' => 2);
    public array $asked = array();
    public function field(string $source): ?array {
        return null;
    }
    public function overview(string $source): array {
        return $this->overview;
    }
    public function start(string $source, int $actor): string {
        $this->asked[] = 'start';
        return $this->start;
    }
    public function stop(string $source): void {
        $this->asked[] = 'stop';
    }
    public function forget(string $source): void {}
};
$folder_registry = new Source_Fake_Registry();
$folder_source = $folder_registry->create(array('source_type' => 'local_mount', 'label' => 'Shelf', 'enabled' => true, 'actor' => 1, 'configuration' => array('mount_alias' => 'library', 'folder' => 'Books'), 'credential' => null))['source']['source_id'];
$catalogue_routes = $GLOBALS['routes'];
(new Free_Library_REST_Sources_Controller(new Free_Library_Source_Service(array('source_registry' => $folder_registry, 'lock' => $lock, 'copying' => $folders, 'schema_verify' => static fn(): array => array('verified' => true))), null, $imports))->register_routes();
$read = $call('administrator', 'GET', "/sources/{$folder_source}/copying");
sources_rest_assert(200 === $read->status && $folders->overview === $read->data, 'What there is to copy is answered as it is: ' . json_encode($read));
$started = $call('administrator', 'POST', "/sources/{$folder_source}/copying");
sources_rest_assert(202 === $started->status && $folders->overview === $started->data && array('start') === $folders->asked, 'Starting answers 202 with the same.');
sources_rest_assert(200 === $call('administrator', 'DELETE', "/sources/{$folder_source}/copying")->status && array('start', 'stop') === $folders->asked, 'Stopping answers 200.');
$folders->start = 'no_space';
$full = $call('administrator', 'POST', "/sources/{$folder_source}/copying");
sources_rest_assert(409 === $full->status && 'source_copy_no_space' === $full->data['code'] && false !== strpos($full->data['message'], 'free space'), 'What does not fit is refused with a sentence: ' . json_encode($full));

// A folder from somebody's computer (ADR-0233).
$sent_storage = new class($temp_imports) {
    public function __construct(private string $root) {}
    public function protected_folder(string $name, bool $create): ?string {
        $path = $this->root . '/' . $name;
        return is_dir($path) || ($create && mkdir($path, 0700, true)) ? $path . '/' : null;
    }
};
$sent_registry = new Source_Fake_Registry();
(new Free_Library_REST_Sources_Controller(new Free_Library_Source_Service(array(
    'roots_reader' => new Free_Library_Source_Roots_Reader(array('library' => $temp), array('abspath' => ABSPATH), array(), $temp_imports . '/uploaded-folders'),
    'source_registry' => $sent_registry,
    'scan_store' => new Source_Fake_Scan_Store(),
    'job_store' => new Source_Fake_Job_Store(),
    'analysis_store' => new Source_Fake_Analysis_Store(),
    'proposal_store' => new Source_Fake_Proposal_Store(),
    'reconciliation_store' => new Source_Fake_Reconciliation_Store(),
    'lookup_store' => new Source_Fake_Lookup_Store(),
    'uploaded_folders' => new Free_Library_Uploaded_Folders($sent_storage),
    'lock' => $lock,
    'wake' => static function (): void {},
    'sleeper' => static function (): void {},
    'arm_worker' => static function (): void {},
    'schema_verify' => static fn(): array => array('verified' => true),
)), null, $imports))->register_routes();
$none = $call('administrator', 'POST', '/sources/uploads', array('label' => 'Shelf', 'files' => 60000, 'bytes' => 6));
sources_rest_assert(400 === $none->status && 'source_upload_empty' === $none->data['code'] && array() === $sent_registry->sources, 'More files than one folder may bring are refused: ' . json_encode($none));
$sent = $call('administrator', 'POST', '/sources/uploads', array('label' => ' Shelf ', 'files' => 2, 'bytes' => 6));
sources_rest_assert(201 === $sent->status && 'Shelf' === $sent->data['label'] && array('open' => true, 'files' => 2, 'bytes' => 6, 'here' => array('files' => 0, 'bytes' => 0)) === $sent->data['upload'], 'An upload answers with the source: ' . json_encode($sent));
$way = "/sources/{$sent->data['source_id']}/upload";
$early = $call('administrator', 'POST', $way);
sources_rest_assert(400 === $early->status && 'source_upload_empty' === $early->data['code'], 'Nothing has come yet.');
$half = $call('administrator', 'PUT', $way, array('path' => 'Sagas/one.epub', 'size' => 4, 'from' => 0, 'sender' => str_repeat('a', 32), 'body' => 'ab'));
sources_rest_assert(200 === $half->status && array('received' => 2, 'complete' => false) === $half->data, 'A piece is taken: ' . json_encode($half));
$whole = $call('administrator', 'PUT', $way, array('path' => 'Sagas/one.epub', 'size' => 4, 'from' => 2, 'sender' => str_repeat('a', 32), 'body' => 'cd'));
sources_rest_assert(array('received' => 4, 'complete' => true) === $whole->data, 'The last one makes the file.');
$odd = $call('administrator', 'PUT', $way, array('path' => '../one.epub', 'size' => 2, 'from' => 0, 'sender' => str_repeat('a', 32), 'body' => 'ab'));
sources_rest_assert(400 === $odd->status && 'source_upload_name' === $odd->data['code'], 'A path that leads out is refused: ' . json_encode($odd));
$here = $call('administrator', 'GET', $way);
sources_rest_assert(200 === $here->status && true === $here->data['open'] && array(array('path' => 'Sagas/one.epub', 'size' => 4)) === $here->data['files'] && 2097152 === $here->data['maximum_piece_bytes'], 'What is there is listed: ' . json_encode($here));
$ended = $call('administrator', 'POST', $way);
sources_rest_assert(200 === $ended->status && false === $ended->data['upload']['open'] && 'scanning' === $ended->data['activity']['state'], 'Then it is scanned: ' . json_encode($ended));
$late = $call('administrator', 'PUT', $way, array('path' => 'two.epub', 'size' => 2, 'from' => 0, 'sender' => str_repeat('a', 32), 'body' => 'ab'));
sources_rest_assert(409 === $late->status && 'source_upload_closed' === $late->data['code'], 'And takes nothing more.');
$GLOBALS['routes'] = $catalogue_routes;
$numbers = $call('administrator', 'GET', "/sources/{$source}/removal");
sources_rest_assert(200 === $numbers->status && array('waiting' => 40, 'drafts' => 0, 'published' => 12, 'others' => 3) === $numbers->data, 'What removing takes and leaves: ' . json_encode($numbers));
sources_rest_assert(400 === $call('administrator', 'DELETE', "/sources/{$source}")->status && 400 === $call('administrator', 'DELETE', "/sources/{$source}", array('stay' => 'all'))->status, 'The number seen is needed.');
$changed = $call('administrator', 'DELETE', "/sources/{$source}", array('stay' => '14'));
sources_rest_assert(409 === $changed->status && 'source_removal_changed' === $changed->data['code'] && array() === $removals->marked, 'Another number now.');
$gone = $call('administrator', 'DELETE', "/sources/{$source}", array('stay' => '15'));
sources_rest_assert(200 === $gone->status && null === $gone->data['app_password'] && 'removing' === $gone->data['source']['activity']['state'] && array() === $uploads->waiting(), 'Removing starts, and the file goes: ' . json_encode($gone));
$kept = $call('source_manager', 'POST', "/sources/{$source}/scan");
sources_rest_assert(409 === $kept->status && 'source_being_removed' === $kept->data['code'], 'A source that is being removed is not scanned.');
sources_rest_assert(400 === $call('administrator', 'DELETE', '/sources/abc')->status, 'What names no source is refused.');
sources_rest_assert(array('deleted' => true) === $call('administrator', 'DELETE', "/sources/imports/files/{$upload}")->data, 'A file that is gone is deleted already.');
exec('rm -rf ' . escapeshellarg($temp_imports));

sources_rest_assert(false === strpos((string) json_encode($answers), $temp), 'No answer may carry a server path.');
rmdir($temp . '/Books');
rmdir($temp . '/Music');
rmdir($temp);
fwrite(STDOUT, "PASS: sources REST routes\n");

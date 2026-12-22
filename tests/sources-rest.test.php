<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/fake-wordpress/');

final class WP_Error {
    public function __construct(public string $code, public string $message = '', public array $data = array()) {}
}
final class WP_REST_Server {
    const READABLE = 'GET';
    const CREATABLE = 'POST';
    const DELETABLE = 'DELETE';
}
class WP_REST_Controller {}
final class WP_REST_Response {
    public array $headers = array();
    public function __construct(public mixed $data = null, public int $status = 200) {}
    public function header(string $name, string $value): void {
        $this->headers[$name] = $value;
    }
}
final class WP_REST_Request implements ArrayAccess {
    public function __construct(private string $route, private array $params) {}
    public function get_route(): string {
        return $this->route;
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
);

function __(string $text, string $domain = ''): string {
    return $text;
}
function register_rest_route(string $namespace, string $route, array $definitions): void {
    $GLOBALS['routes']['/' . $namespace . $route] = $definitions;
}
function add_filter(string $hook, callable $callback, int $priority = 10, int $args = 1): void {
    $GLOBALS['filters'][$hook] = $callback;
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
            return in_array($capability, $capabilities, true);
        }
    }
    return false;
}
function current_user_can(string $capability): bool {
    return user_can(get_current_user_id(), $capability);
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
$service = new Free_Library_Source_Service(array(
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
(new Free_Library_REST_Sources_Controller($service))->register_routes();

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
            if ($definition['methods'] !== $method) {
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
    array('POST', "/sources/{$unknown}/schedule", false),
    array('POST', "/sources/{$unknown}/confirm-absent", false),
    array('POST', "/sources/{$unknown}/reconnect", true),
    array('POST', '/sources/connections', true),
    array('GET', '/sources/connections/' . str_repeat('0', 32), true),
    array('DELETE', '/sources/connections/' . str_repeat('0', 32), true),
    array('GET', '/sources/connections/' . str_repeat('0', 32) . '/folders', true),
);
sources_rest_assert(14 === count($GLOBALS['routes']), 'Fourteen route templates are registered.');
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
sources_rest_assert(200 === $empty->status && array('setup' => 'needs_setup', 'can_add' => false, 'roots' => array(), 'refused' => array(), 'sources' => array(), 'connect' => array('ready' => false, 'reason' => 'no_key')) === $empty->data, 'Without tables the lists are empty.');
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
sources_rest_assert(false === $overview->data['can_add'] && array($scanned->data) === $overview->data['sources'] && 'library' === $overview->data['roots'][0]['alias'], 'The overview lists the source.');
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

sources_rest_assert(false === strpos((string) json_encode($answers), $temp), 'No answer may carry a server path.');
rmdir($temp . '/Books');
rmdir($temp . '/Music');
rmdir($temp);
fwrite(STDOUT, "PASS: sources REST routes\n");

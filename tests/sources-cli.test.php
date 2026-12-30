<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/fake-wordpress/');
define('ARRAY_A', 'ARRAY_A');

require_once __DIR__ . '/fixtures/source-scan-store-fake-wpdb.php';

/**
 * Test-only exception raised by the WP-CLI error stand-in.
 */
final class Sources_CLI_Test_Error extends RuntimeException {}

/**
 * Test-only WP-CLI output stand-in.
 */
final class WP_CLI {
    /** @var array<int,string> */
    public static array $lines = array();
    /** @var array<int,string> */
    public static array $errors = array();

    /** @var array<int,string> */
    public static array $questions = array();

    public static function line(string $message): void {
        self::$lines[] = $message;
    }

    /** As WP-CLI: --yes answers, and here nobody else does. */
    public static function confirm(string $question, array $assoc_args = array()): void {
        self::$questions[] = $question;
        if (empty($assoc_args['yes'])) {
            self::error('Not confirmed.');
        }
    }

    public static function error(string $message): void {
        self::$errors[] = $message;
        throw new Sources_CLI_Test_Error($message);
    }
}

$GLOBALS['sources_cli_user_id'] = 7;
$GLOBALS['sources_cli_manage_options'] = true;

function get_current_user_id(): int {
    return (int) $GLOBALS['sources_cli_user_id'];
}

function current_user_can(string $capability): bool {
    return user_can(get_current_user_id(), $capability);
}

/** Everyone here looks after sources; whether they are an administrator is up to the test. */
function user_can(int $user_id, string $capability): bool {
    return $user_id > 0 && ('free_library_manage_sources' === $capability || ('manage_options' === $capability && true === $GLOBALS['sources_cli_manage_options']) || ('edit_posts' === $capability && 7 === $user_id) || ('edit_posts' === $capability && 6 === $user_id));
}
$GLOBALS['sources_cli_options'] = array();
$GLOBALS['sources_cli_users']   = array(6 => (object) array('ID' => 6, 'display_name' => 'Contributor'), 7 => (object) array('ID' => 7, 'display_name' => 'Administrator'));
function get_option(string $name, mixed $fallback = false): mixed {
    return array_key_exists($name, $GLOBALS['sources_cli_options']) ? $GLOBALS['sources_cli_options'][$name] : $fallback;
}
function update_option(string $name, mixed $value, mixed $autoload = null): bool {
    $GLOBALS['sources_cli_options'][$name] = $value;
    return true;
}
function delete_option(string $name): bool {
    unset($GLOBALS['sources_cli_options'][$name]);
    return true;
}
function get_userdata(int $user): object|false {
    return $GLOBALS['sources_cli_users'][$user] ?? false;
}
function get_user_by(string $field, mixed $value): object|false {
    if ('id' === $field) {
        return $GLOBALS['sources_cli_users'][(int) $value] ?? false;
    }
    foreach ($GLOBALS['sources_cli_users'] as $user) {
        if (('login' === $field && 'user' . $user->ID === $value) || ('email' === $field && 'user' . $user->ID . '@example.test' === $value)) {
            return $user;
        }
    }
    return false;
}

function wp_json_encode($value, int $flags = 0): string|false {
    return json_encode($value, $flags);
}

final class Sources_CLI_Test_Trigger {
    public static bool $schema_ready = true;
    public static function source_schema_ready(): bool {
        return self::$schema_ready;
    }
}
class_alias('Sources_CLI_Test_Trigger', 'Free_Library_Durable_Job_Runner_Trigger');

/**
 * Assert one CLI expectation.
 *
 * @param bool   $condition Candidate condition.
 * @param string $message   Failure description.
 * @return void
 */
function sources_cli_assert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

/**
 * Remove one disposable test tree.
 *
 * @param string $root Directory to remove.
 * @return void
 */
function sources_cli_remove_tree(string $root): void {
    if (!is_dir($root)) {
        return;
    }
    $items = scandir($root);
    if (is_array($items)) {
        foreach ($items as $item) {
            if ('.' === $item || '..' === $item) {
                continue;
            }
            $path = $root . '/' . $item;
            if (is_dir($path) && !is_link($path)) {
                sources_cli_remove_tree($path);
            } else {
                unlink($path);
            }
        }
    }
    rmdir($root);
}

final class Sources_CLI_Test_Registry {
    public array $sources = array();
    public array $created_commands = array();
    public int $list_calls = 0;
    public int $unrelated = 0;

    public function create(array $command): array {
        $this->created_commands[] = $command;
        $id = sprintf('123e4567-e89b-42d3-a456-%012d', count($this->created_commands));
        $configuration = $command['configuration'] ?? array();
        $this->sources[$id] = array(
            'source' => array(
                'schema_version' => 1,
                'source_id' => $id,
                'source_type' => $command['source_type'],
                'label' => $command['label'],
                'enabled' => $command['enabled'],
                'configuration_generation' => 1,
                'capabilities' => array(),
                'readiness' => array('schema_version' => 1, 'state' => 'unavailable', 'reason_code' => 'not_ready', 'configuration_generation' => 1, 'checked_at' => null),
            ),
            'configuration' => $configuration,
        );
        return array('schema_version' => 1, 'operation' => 'create', 'state' => 'ok', 'reason_code' => 'accepted', 'revision' => 1, 'source' => $this->sources[$id]['source']);
    }

    public function list_sources(array $command): array {
        ++$this->list_calls;
        sources_cli_assert(array('schema_version' => 1) === $command, 'list_sources must receive only schema_version.');
        $sources = array();
        foreach ($this->sources as $entry) {
            $sources[] = $entry['source'];
        }
        for ($index = 0; $index < $this->unrelated; ++$index) {
            $sources[] = array('source_id' => 'other-' . $index, 'source_type' => 'other');
        }
        return array('schema_version' => 1, 'operation' => 'list', 'state' => 'ok', 'reason_code' => 'accepted', 'sources' => $sources);
    }

    public function read_configuration(array $command): array {
        sources_cli_assert(array('schema_version', 'source_id') === array_keys($command), 'read_configuration must receive only schema_version and source_id.');
        $id = $command['source_id'] ?? '';
        if (!isset($this->sources[$id])) {
            return array('schema_version' => 1, 'operation' => 'read_configuration', 'state' => 'failed', 'reason_code' => 'source_not_found', 'revision' => null, 'source' => null);
        }
        return array(
            'schema_version' => 1,
            'operation' => 'read_configuration',
            'state' => 'ok',
            'reason_code' => 'accepted',
            'revision' => 1,
            'source' => $this->sources[$id]['source'],
            'configuration' => $this->sources[$id]['configuration'],
        );
    }
}

final class Sources_CLI_Test_Scan_Store {
    public array $open_result = array('schema_version' => 1, 'state' => 'ok', 'sessions' => array(), 'reason_code' => 'accepted');
    public array $history_result = array('schema_version' => 1, 'state' => 'ok', 'sessions' => array(), 'latest_completed_at' => null, 'reason_code' => 'accepted');
    public array $create_requests = array();
    public int $create_calls = 0;

    public function open_sessions(array $request): array {
        return $this->open_result;
    }

    public function source_sessions(array $request): array {
        return $this->history_result;
    }

    public function create_session(array $request): array {
        ++$this->create_calls;
        $this->create_requests[] = $request;
        return array(
            'schema_version' => 1,
            'state' => 'ok',
            'session' => array(
                'scan_ref' => $request['scan_ref'],
                'source_uuid' => $request['source_uuid'],
                'source_configuration_generation' => $request['source_configuration_generation'],
                'traversal_contract_version' => $request['traversal_contract_version'],
                'traversal_policy_fingerprint' => $request['traversal_policy_fingerprint'],
                'lifecycle_state' => 'prepared',
                'revision' => 1,
                'cursor_fingerprint' => 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa',
                'counts' => array('examined_count' => 0, 'observed_count' => 0, 'finding_count' => 0),
                'created_by' => $request['actor'],
                'updated_by' => $request['actor'],
                'created_at' => '2026-12-22 12:00:00',
                'updated_at' => '2026-12-22 12:00:00',
                'completed_at' => null,
            ),
            'reason_code' => 'accepted',
        );
    }
}

final class Sources_CLI_Test_Analysis_Store {
    public array $result = array('schema_version' => 1, 'state' => 'ok', 'analysis' => null, 'counts' => array('waiting' => 3, 'analysed' => 2, 'unsupported' => 1, 'failed' => 0), 'reason_code' => 'accepted');
    public array $requests = array();

    public function counts(array $request): array {
        $this->requests[] = $request;
        return $this->result;
    }
}

final class Sources_CLI_Test_Proposal_Store {
    public array $result = array('schema_version' => 1, 'state' => 'ok', 'counts' => array('new_work' => 4, 'known_work' => 1, 'new_version' => 0, 'duplicate_file' => 2, 'other_format' => 0, 'deferred' => 0, 'folders_waiting' => 1), 'reason_code' => 'accepted');
    public array $requests = array();

    public function counts(array $request): array {
        $this->requests[] = $request;
        return $this->result;
    }
}

final class Sources_CLI_Test_Job_Store {
    public array $enqueued = array();
    public bool $pending = true;
    public array $pending_requests = array();

    public function earliest_pending(array $request): array {
        $this->pending_requests[] = $request;
        return array('schema_version' => 1, 'state' => 'ok', 'available_at' => $this->pending ? '2026-12-22 12:00:00' : null, 'reason_code' => $this->pending ? 'accepted' : 'not_found');
    }

    public function enqueue(array $command): array {
        $this->enqueued[] = $command;
        return array('schema_version' => 1, 'state' => 'ok', 'job_envelope' => array('command' => $command), 'reason_code' => 'accepted');
    }
}

require_once __DIR__ . '/fixtures/wp-cron-fake.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-membership-adapter.php';
require_once dirname(__DIR__) . '/free-library/includes/free-library-permissions.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-source-canonical-json.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-source-roots-reader.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-local-mount-allowlist.php';
require_once dirname(__DIR__) . '/free-library/includes/core/interface-free-library-catalogue-source.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-local-mount-source.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-local-mount-scan-enumerator.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-source-scan-store.php';
require_once dirname(__DIR__) . '/free-library/includes/core/interface-free-library-durable-job-handler.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-source-discovery-job-handler.php';
require_once dirname(__DIR__) . '/free-library/includes/class-free-library-sources-cli.php';
require_once __DIR__ . '/fixtures/source-local-opener.php';

$temp = sys_get_temp_dir() . '/free-library-sources-cli-' . bin2hex(random_bytes(8));
sources_cli_assert(mkdir($temp, 0700), 'The CLI fixture root must be created.');
sources_cli_assert(mkdir($temp . '/books', 0700), 'The CLI fixture folder must be created.');
sources_cli_assert(mkdir($temp . '/marked', 0700), 'The refused fixture root must be created.');
sources_cli_assert(false !== file_put_contents($temp . '/marked/.ncdata', 'marker'), 'The refused fixture marker must be created.');
$roots = new Free_Library_Source_Roots_Reader(
    array('library' => $temp, 'marked' => $temp . '/marked'),
    array('abspath' => __DIR__ . '/fake-wordpress/')
);
$registry = new Sources_CLI_Test_Registry();
$scanStore = new Sources_CLI_Test_Scan_Store();
$jobStore = new Sources_CLI_Test_Job_Store();
$sleeps = array();
$wakes = 0;
$now = (int) strtotime('2026-12-22 12:00:00 UTC');
$clock = static function () use (&$now): int {
    return $now;
};
$sleeper = static function (int $seconds) use (&$sleeps, &$now): void {
    $sleeps[] = $seconds;
    $now += $seconds;
};
$wake = static function () use (&$wakes): void {
    ++$wakes;
};
$analysisStore = new Sources_CLI_Test_Analysis_Store();
$proposalStore = new Sources_CLI_Test_Proposal_Store();
$lock = static fn(): callable => static function (): void {};
$lostStore = new class() {
    public array $links = array('gone' => 0, 'changed' => 0, 'unseen' => 0);

    public function unlinked_items(): array {
        return array('state' => 'ok', 'reason_code' => 'accepted', 'items' => 0);
    }

    public function summary(string $source): array {
        return array('state' => 'ok', 'reason_code' => 'accepted', 'links' => $this->links);
    }
};
$cli = new Free_Library_Sources_CLI($roots, $registry, $scanStore, $jobStore, $clock, $sleeper, $wake, $analysisStore, $lock, $proposalStore, $lostStore);

// Schema refusal covers every command and points at source-schema apply --yes.
Sources_CLI_Test_Trigger::$schema_ready = false;
foreach (array(
    array('add_folder', array(), array('alias' => 'library', 'folder' => 'books', 'label' => 'Library')),
    array('list', array(), array()),
    array('scan', array('123e4567-e89b-42d3-a456-426614174000'), array()),
    array('status', array('123e4567-e89b-42d3-a456-426614174000'), array()),
    array('cancel', array('123e4567-e89b-42d3-a456-426614174000'), array()),
    array('schedule', array('123e4567-e89b-42d3-a456-426614174000', 'daily'), array()),
) as $case) {
    WP_CLI::$errors = array();
    $threw = false;
    try {
        $cli->{$case[0]}($case[1], $case[2]);
    } catch (Sources_CLI_Test_Error $error) {
        $threw = true;
    }
    sources_cli_assert($threw && 1 === count(WP_CLI::$errors) && false !== strpos(WP_CLI::$errors[0], 'source-schema apply --yes'), 'Every sources command must refuse without schema 13 and point to source-schema apply --yes.');
}
Sources_CLI_Test_Trigger::$schema_ready = true;

// add-folder requires a user with manage_options.
$GLOBALS['sources_cli_user_id'] = 0;
WP_CLI::$errors = array();
$threw = false;
try {
    $cli->add_folder(array(), array('alias' => 'library', 'folder' => 'books', 'label' => 'Library'));
} catch (Sources_CLI_Test_Error $error) {
    $threw = true;
}
sources_cli_assert($threw && false !== strpos(WP_CLI::$errors[0], '--user') && array() === $registry->created_commands, 'add-folder must require --user.');
$GLOBALS['sources_cli_user_id'] = 7;
$GLOBALS['sources_cli_manage_options'] = false;
WP_CLI::$errors = array();
$threw = false;
try {
    $cli->add_folder(array(), array('alias' => 'library', 'folder' => 'books', 'label' => 'Library'));
} catch (Sources_CLI_Test_Error $error) {
    $threw = true;
}
sources_cli_assert($threw && false !== strpos(WP_CLI::$errors[0], 'manage_options') && array() === $registry->created_commands, 'add-folder must require manage_options.');
$GLOBALS['sources_cli_manage_options'] = true;

// add-folder creates generation 1 with the folder configuration and prints the source id.
WP_CLI::$lines = array();
WP_CLI::$errors = array();
$cli->add_folder(array(), array('alias' => 'library', 'folder' => 'books', 'label' => 'Library'));
sources_cli_assert(1 === count($registry->created_commands) && 1 === count(WP_CLI::$lines), 'add-folder must create one source and print one id.');
$createdCommand = $registry->created_commands[0];
sources_cli_assert('local_mount' === $createdCommand['source_type'] && true === $createdCommand['enabled'] && 7 === $createdCommand['actor'] && null === $createdCommand['credential'], 'add-folder must create an enabled local_mount source as the acting user.');
sources_cli_assert(array('mount_alias' => 'library', 'folder' => 'books') === $createdCommand['configuration'], 'add-folder must store the alias and folder configuration.');
$sourceId = trim(WP_CLI::$lines[0]);
sources_cli_assert(1 === preg_match('/^[0-9a-f-]{36}$/D', $sourceId), 'add-folder must print the created source id.');

// Whole-root add-folder keeps the canonical alias-only configuration.
$wholeRegistry = new Sources_CLI_Test_Registry();
$wholeCli = new Free_Library_Sources_CLI($roots, $wholeRegistry, $scanStore, $jobStore, null, null, null, null, $lock);
$wholeCli->add_folder(array(), array('alias' => 'library', 'label' => 'Whole root'));
sources_cli_assert(array('mount_alias' => 'library') === $wholeRegistry->created_commands[0]['configuration'], 'Whole-root add-folder must keep the alias-only configuration.');

// Two sources may not overlap: the same folder, one inside it, one around it, or one that is gone for now.
$refuseAdd = static function (Free_Library_Sources_CLI $addCli, ?string $folder): string {
    WP_CLI::$errors = array();
    try {
        $addCli->add_folder(array(), array('alias' => 'library', 'label' => 'Overlap') + (null === $folder ? array() : array('folder' => $folder)));
    } catch (Sources_CLI_Test_Error $error) {
        return WP_CLI::$errors[0];
    }
    return '';
};
sources_cli_assert(mkdir($temp . '/books/shelf', 0700) && mkdir($temp . '/books-new', 0700), 'The overlap fixture folders must be created.');
foreach (array('books', 'books/shelf', null) as $overlapping) {
    sources_cli_assert(false !== strpos($refuseAdd($cli, $overlapping), 'overlaps the source ' . $sourceId), 'add-folder must refuse an overlapping folder and name its source.');
}
sources_cli_assert(false !== strpos($refuseAdd($wholeCli, 'books'), 'overlaps the source'), 'add-folder must refuse a folder inside a whole-root source.');
sources_cli_assert(rename($temp . '/books', $temp . '/books-away'), 'The registered folder must be moved away.');
sources_cli_assert(false !== strpos($refuseAdd($cli, null), 'overlaps the source ' . $sourceId), 'add-folder must refuse a folder around a registered one that is gone for now.');
sources_cli_assert(rename($temp . '/books-away', $temp . '/books') && rmdir($temp . '/books/shelf'), 'The registered folder must be moved back.');
sources_cli_assert(1 === count($registry->created_commands), 'A refused overlap must create nothing.');

// A folder beside it is fine, also when its name starts the same way.
$cli->add_folder(array(), array('alias' => 'library', 'folder' => 'books-new', 'label' => 'New books'));
sources_cli_assert(2 === count($registry->created_commands), 'add-folder must accept a folder beside another source.');

// A list cut short at the registry's maximum cannot rule an overlap out.
sources_cli_assert(mkdir($temp . '/beside', 0700), 'The folder for the full-list case must be created.');
$registry->unrelated = Free_Library_Source_Registry::MAX_LIST_SOURCES - 2;
sources_cli_assert(false !== strpos($refuseAdd($cli, 'beside'), 'overlap cannot be ruled out') && 2 === count($registry->created_commands), 'add-folder must refuse when the source list is full.');
$registry->unrelated = Free_Library_Source_Registry::MAX_LIST_SOURCES - 3;
$fullRegistry = clone $registry;
(new Free_Library_Sources_CLI($roots, $fullRegistry, $scanStore, $jobStore, null, null, null, null, $lock))->add_folder(array(), array('alias' => 'library', 'folder' => 'beside', 'label' => 'Beside'));
sources_cli_assert(3 === count($fullRegistry->created_commands), 'add-folder must accept a folder while the list is not full.');
$registry->unrelated = 0;
sources_cli_assert(rmdir($temp . '/beside'), 'The folder for the full-list case must be removed.');

// A folder with a link component is refused during resolution.
sources_cli_assert(symlink($temp . '/books', $temp . '/linked-books'), 'The CLI fixture folder symlink must be created.');
WP_CLI::$errors = array();
$threw = false;
try {
    $cli->add_folder(array(), array('alias' => 'library', 'folder' => 'linked-books', 'label' => 'Linked'));
} catch (Sources_CLI_Test_Error $error) {
    $threw = true;
}
sources_cli_assert($threw && false !== strpos(WP_CLI::$errors[0], 'could not be resolved') && 2 === count($registry->created_commands), 'add-folder must refuse a folder reached through a symlink component.');

// A folder below a Nextcloud marker is refused, although its root is accepted.
sources_cli_assert(mkdir($temp . '/marked/files', 0700), 'The folder below the marker must be created.');
WP_CLI::$errors = array();
$threw = false;
try {
    $cli->add_folder(array(), array('alias' => 'library', 'folder' => 'marked/files', 'label' => 'Nextcloud files'));
} catch (Sources_CLI_Test_Error $error) {
    $threw = true;
}
sources_cli_assert($threw && false !== strpos(WP_CLI::$errors[0], 'nextcloud_data_directory') && 2 === count($registry->created_commands), 'add-folder must refuse a folder inside a Nextcloud data directory.');

// add-folder refuses an unknown or refused alias and an absent roots configuration.
WP_CLI::$errors = array();
$threw = false;
try {
    $cli->add_folder(array(), array('alias' => 'marked', 'label' => 'Marked'));
} catch (Sources_CLI_Test_Error $error) {
    $threw = true;
}
sources_cli_assert($threw && false !== strpos(WP_CLI::$errors[0], 'nextcloud_data_directory'), 'add-folder must report a refused root reason.');
$refusedCli = new Free_Library_Sources_CLI(new Free_Library_Source_Roots_Reader(array('marked' => $temp . '/marked')), $registry, $scanStore, $jobStore, null, null, null, null, $lock);
WP_CLI::$errors = array();
$threw = false;
try {
    $refusedCli->add_folder(array(), array('alias' => 'marked', 'label' => 'Marked'));
} catch (Sources_CLI_Test_Error $error) {
    $threw = true;
}
sources_cli_assert($threw && false !== strpos(WP_CLI::$errors[0], 'nextcloud_data_directory'), 'add-folder must give the refusal reason when the only configured root is refused.');
$emptyCli = new Free_Library_Sources_CLI(new Free_Library_Source_Roots_Reader(array(), array()), $registry, $scanStore, $jobStore, null, null, null, null, $lock);
WP_CLI::$errors = array();
$threw = false;
try {
    $emptyCli->add_folder(array(), array('alias' => 'library', 'label' => 'Library'));
} catch (Sources_CLI_Test_Error $error) {
    $threw = true;
}
sources_cli_assert($threw && false !== strpos(WP_CLI::$errors[0], 'CARLINA_LIBRARY_SOURCE_ROOTS'), 'add-folder must refuse plainly when no roots are configured.');

// list prints roots (with refusals and reasons) and sources.
WP_CLI::$lines = array();
WP_CLI::$errors = array();
$cli->list(array(), array());
$listOutput = json_decode(WP_CLI::$lines[0], true, 512, JSON_THROW_ON_ERROR);
sources_cli_assert(is_array($listOutput) && is_array($listOutput['roots']), 'list must return JSON roots.');
sources_cli_assert(2 === count($listOutput['sources']) && $sourceId === $listOutput['sources'][0]['source_id'], 'list must include registered sources with their ids.');
sources_cli_assert('ready' === $listOutput['sources'][0]['readiness']['state'], 'list must check a server folder now, since the stored readiness is never refreshed.');
sources_cli_assert(rename($temp . '/books', $temp . '/books-away'), 'The listed folder must be moved away.');
WP_CLI::$lines = array();
$cli->list(array(), array());
$awayOutput = json_decode(WP_CLI::$lines[0], true, 512, JSON_THROW_ON_ERROR);
sources_cli_assert('unavailable' === $awayOutput['sources'][0]['readiness']['state'] && 'ready' === $awayOutput['sources'][1]['readiness']['state'], 'list must report a folder that has gone.');
sources_cli_assert(rename($temp . '/books-away', $temp . '/books'), 'The listed folder must be moved back.');
$listRoots = $listOutput['roots'];
sources_cli_assert(2 === count($listRoots) && 'accepted' === $listRoots[0]['status'] && 'refused' === $listRoots[1]['status'] && 'nextcloud_data_directory' === $listRoots[1]['reason'], 'list must include accepted roots and refused roots with reasons.');
sources_cli_assert(false === strpos(WP_CLI::$lines[0], $temp), 'list must not expose configured root paths.');

// scan requires --user and creates a session, enqueues the first slice and wakes.
$GLOBALS['sources_cli_user_id'] = 0;
WP_CLI::$errors = array();
$threw = false;
try {
    $cli->scan(array($sourceId), array());
} catch (Sources_CLI_Test_Error $error) {
    $threw = true;
}
sources_cli_assert($threw && false !== strpos(WP_CLI::$errors[0], '--user') && 0 === $scanStore->create_calls && array() === $jobStore->enqueued, 'scan must require --user.');
$GLOBALS['sources_cli_user_id'] = 7;
$now = (int) strtotime('2026-12-22 12:00:00 UTC');
$scanStore->history_result = array('schema_version' => 1, 'state' => 'ok', 'sessions' => array(), 'latest_completed_at' => '2026-12-22 12:00:00', 'reason_code' => 'accepted');
WP_CLI::$lines = array();
WP_CLI::$errors = array();
$cli->scan(array($sourceId), array());
sources_cli_assert(1 === $scanStore->create_calls && 1 === count($jobStore->enqueued) && 1 === $wakes && 1 === count(WP_CLI::$lines), 'scan must create one session, enqueue one first slice and wake once.');
sources_cli_assert(array(1) === $sleeps, 'scan must wait at most one second when the last session ended in the current second.');
$sessionRequest = $scanStore->create_requests[0];
sources_cli_assert(2 === $sessionRequest['traversal_contract_version'] && array(array('directory' => 'books', 'after_name_b64url' => null)) === $sessionRequest['initial_cursor']['frames'], 'scan must create a v2 folder cursor session.');
sources_cli_assert(Free_Library_Local_Mount_Scan_Enumerator::traversal_policy_fingerprint('books') === $sessionRequest['traversal_policy_fingerprint'], 'scan must bind the folder traversal policy fingerprint.');
$firstSlice = $jobStore->enqueued[0];
sources_cli_assert('source_discovery' === $firstSlice['kind'] && 5 === $firstSlice['max_attempts'] && 1 === $firstSlice['payload']['schema_version'] && 100 === $firstSlice['payload']['batch_limit'], 'scan must enqueue one first source_discovery slice.');
sources_cli_assert(null === $firstSlice['payload']['cursor_id'] && null === $firstSlice['payload']['cursor_fingerprint'] && $firstSlice['payload']['scan_id'] === trim(WP_CLI::$lines[0]), 'The first slice payload must carry the scan reference and null cursor pair.');

// status prints the latest sessions with lifecycle, revision, counts and timestamps.
$scanStore->history_result = array(
    'schema_version' => 1,
    'state' => 'ok',
    'sessions' => array(
        array('scan_ref' => 'scan_v1_one', 'source_configuration_generation' => 1, 'lifecycle_state' => 'completed', 'revision' => 4, 'counts' => array('examined_count' => 2, 'observed_count' => 1, 'finding_count' => 1), 'created_at' => '2026-12-22 12:00:00', 'updated_at' => '2026-12-22 12:00:02', 'completed_at' => '2026-12-22 12:00:02'),
    ),
    'latest_completed_at' => '2026-12-22 12:00:02',
    'reason_code' => 'accepted',
);
WP_CLI::$lines = array();
$cli->status(array($sourceId), array());
$statusOutput = json_decode(WP_CLI::$lines[0], true, 512, JSON_THROW_ON_ERROR);
sources_cli_assert('scan_v1_one' === $statusOutput['sessions'][0]['scan_ref'] && 'completed' === $statusOutput['sessions'][0]['lifecycle_state'] && 4 === $statusOutput['sessions'][0]['revision'] && 2 === $statusOutput['sessions'][0]['counts']['examined_count'] && '2026-12-22 12:00:02' === $statusOutput['sessions'][0]['completed_at'], 'status must print latest session lifecycle, revision, counts and timestamps.');
sources_cli_assert(array('waiting' => 3, 'analysed' => 2, 'unsupported' => 1, 'failed' => 0) === $statusOutput['analysis'] && array('schema_version' => 1, 'source_uuid' => $sourceId) === $analysisStore->requests[0], 'status must print the analysis counts of the source.');
sources_cli_assert($proposalStore->result['counts'] === $statusOutput['proposals'] && array('schema_version' => 1, 'source_uuid' => $sourceId) === $proposalStore->requests[0], 'status must print the proposal counts of the source.');
// confirm-absent asks, and queues a reconciliation in the name of the user.
$confirm = static function (array $assoc) use ($cli, $sourceId): string {
    WP_CLI::$lines = array();
    WP_CLI::$errors = array();
    try {
        $cli->confirm_absent(array($sourceId), $assoc);
    } catch (Sources_CLI_Test_Error $error) {
        return 'error: ' . WP_CLI::$errors[0];
    }
    return implode("\n", WP_CLI::$lines);
};
$pendingBefore = $jobStore->pending;
$historyBefore = $scanStore->history_result;
$scanStore->history_result['sessions'][0]['scan_ref'] = 'scan_v1_confirmed0001';
$jobStore->pending = false;
$queued = count($jobStore->enqueued);
sources_cli_assert('No files are waiting to be confirmed.' === $confirm(array()) && $queued === count($jobStore->enqueued) && array() === WP_CLI::$questions, 'confirm-absent must say when nothing waits.');
$lostStore->links['unseen'] = 3;
sources_cli_assert('error: Not confirmed.' === $confirm(array()) && $queued === count($jobStore->enqueued) && false !== strpos(WP_CLI::$questions[0], '3 files'), 'confirm-absent must ask first.');
$said = $confirm(array('yes' => true));
$last = $jobStore->enqueued[count($jobStore->enqueued) - 1];
sources_cli_assert('Queued. The background worker marks the files.' === $said && $queued + 1 === count($jobStore->enqueued) && 'source_reconciliation' === $last['kind'] && 'user_7' === $last['payload']['confirmed_by'] && 'scan_v1_confirmed0001' === $last['payload']['scan_id'], 'confirm-absent --yes must queue the reconciliation: ' . $said);
$lostStore->links['unseen'] = 0;
$jobStore->pending = $pendingBefore;
$scanStore->history_result = $historyBefore;
array_splice($jobStore->enqueued, $queued);
$analysisStore->result = array('schema_version' => 1, 'state' => 'unavailable', 'analysis' => null, 'reason_code' => 'not_ready');
WP_CLI::$errors = array();
$threw = false;
try {
    $cli->status(array($sourceId), array());
} catch (Sources_CLI_Test_Error $error) {
    $threw = true;
}
sources_cli_assert($threw && false !== strpos(WP_CLI::$errors[0], 'analysis counts could not be read (not_ready)'), 'status must say when the analysis counts cannot be read.');
$analysisStore->result = array('schema_version' => 1, 'state' => 'ok', 'analysis' => null, 'counts' => array('waiting' => 0, 'analysed' => 0, 'unsupported' => 0, 'failed' => 0), 'reason_code' => 'accepted');
$counted = $proposalStore->result;
$proposalStore->result = array('schema_version' => 1, 'state' => 'unavailable', 'reason_code' => 'not_ready');
WP_CLI::$errors = array();
$threw = false;
try {
    $cli->status(array($sourceId), array());
} catch (Sources_CLI_Test_Error $error) {
    $threw = true;
}
sources_cli_assert($threw && false !== strpos(WP_CLI::$errors[0], 'proposal counts could not be read (not_ready)'), 'status must say when the proposal counts cannot be read.');
$proposalStore->result = $counted;

// schedule switches timed scans, and list and status say it.
$schedule = static function (array $args) use ($cli): string {
    WP_CLI::$lines = array();
    WP_CLI::$errors = array();
    try {
        $cli->schedule($args, array());
    } catch (Sources_CLI_Test_Error $error) {
        return 'error: ' . WP_CLI::$errors[0];
    }
    return WP_CLI::$lines[0];
};
sources_cli_assert(str_starts_with($schedule(array($sourceId, 'hourly')), 'error: Usage:') && str_starts_with($schedule(array($sourceId)), 'error: Usage:') && array() === Cron_Fake::$events, 'schedule takes off, daily or weekly.');
$GLOBALS['sources_cli_user_id'] = 0;
sources_cli_assert(false !== strpos($schedule(array($sourceId, 'daily')), '--user') && array() === Cron_Fake::$events, 'schedule must require --user.');
$GLOBALS['sources_cli_user_id'] = 7;
sources_cli_assert('This source is scanned weekly.' === $schedule(array($sourceId, 'weekly')) && 1 === count(Cron_Fake::$events), 'schedule switches it on.');
WP_CLI::$lines = array();
$cli->status(array($sourceId), array());
$cli->list(array(), array());
$said_status = json_decode(WP_CLI::$lines[0], true, 512, JSON_THROW_ON_ERROR);
$said_list = json_decode(WP_CLI::$lines[1], true, 512, JSON_THROW_ON_ERROR)['sources'][0];
sources_cli_assert('weekly' === $said_status['every'] && is_string($said_status['next_scan']) && 'weekly' === $said_list['every'] && $said_status['next_scan'] === $said_list['next_scan'], 'status and list say it.');
sources_cli_assert('Timed scans are off.' === $schedule(array($sourceId, 'off')) && array() === Cron_Fake::$events, 'schedule switches it off.');

// scan, status and cancel against the real scan store.
$realDb = new Source_Scan_Store_Fake_WPDB();
$realDb->seed_source($sourceId);
$realUuid = 0;
$realStore = new Free_Library_Source_Scan_Store(
    $realDb,
    'wp_',
    static fn(): array => array('verified' => true, 'phase' => 'verify', 'schema_version' => 14, 'target_schema_version' => 14, 'status' => 'verified', 'phase_state' => 'verified', 'schema_state' => 'ready', 'marker_state' => 'valid', 'marker_status' => 'ready', 'marker_schema_version' => 14, 'writes' => array('tables' => array(), 'options' => array()), 'errors' => array()),
    static function () use (&$realUuid): string {
        return sprintf('88888888-8888-4888-8888-%012x', ++$realUuid);
    },
    static function () use (&$now): string {
        return gmdate('Y-m-d H:i:s', $now);
    }
);
$realJobs = new Sources_CLI_Test_Job_Store();
$realCli = new Free_Library_Sources_CLI($roots, $registry, $realStore, $realJobs, $clock, $sleeper, $wake, $analysisStore, $lock, $proposalStore, $lostStore);
$run = static function (string $command) use ($realCli, $sourceId): string {
    WP_CLI::$lines = array();
    WP_CLI::$errors = array();
    try {
        $realCli->{$command}(array($sourceId), array());
    } catch (Sources_CLI_Test_Error $error) {
        return 'error: ' . WP_CLI::$errors[0];
    }
    return implode("\n", WP_CLI::$lines);
};
$wakes = 0;
sources_cli_assert('No open scan.' === $run('cancel'), 'cancel must say when nothing is open.');
$realRef = $run('scan');
sources_cli_assert(1 === preg_match('/^scan_v1_[A-Za-z0-9_-]+$/D', $realRef) && 1 === $wakes, 'scan must create a session in the real store: ' . $realRef);

// A second scan before the first slice ran joins the prepared session without another job.
sources_cli_assert($realRef === $run('scan') && 1 === count($realDb->sessions) && 1 === count($realJobs->enqueued) && 2 === $wakes, 'scan must join a prepared session.');
sources_cli_assert(array('schema_version' => 1, 'kinds' => array('source_discovery'), 'source_id' => $sourceId) === $realJobs->pending_requests[0], 'scan must look for a discovery job of this source.');

// An active session is joined without another job, and the runner is woken.
$handler = new Free_Library_Source_Discovery_Job_Handler(source_local_opener(static fn(): Free_Library_Source_Roots_Reader => $roots), $registry, $realStore, static fn(array $command): array => $realJobs->enqueue($command), static function (): float {
    static $calls = 0;
    return 20.0 * $calls++;
});
$sliceCommand = $realJobs->enqueued[0];
$sliceCommand['payload']['batch_limit'] = 1;
sources_cli_assert(false !== file_put_contents($temp . '/books/a.txt', 'a') && false !== file_put_contents($temp . '/books/b.txt', 'b'), 'The scanned files must be created.');
sources_cli_assert('complete' === $handler->handle(array('command' => $sliceCommand))['outcome'], 'The first slice must run.');
$jobsBefore = count($realJobs->enqueued);
sources_cli_assert($realRef === $run('scan') && 1 === count($realDb->sessions) && $jobsBefore === count($realJobs->enqueued) && 3 === $wakes, 'scan must join an active session and wake the runner.');
$realStatus = json_decode($run('status'), true, 512, JSON_THROW_ON_ERROR);
sources_cli_assert(1 === count($realStatus['sessions']) && $realRef === $realStatus['sessions'][0]['scan_ref'] && 'active' === $realStatus['sessions'][0]['lifecycle_state'] && 1 === $realStatus['sessions'][0]['counts']['observed_count'], 'status must read the real session.');

// An open scan that no job will continue is ended, and a new one takes its place.
$realJobs->pending = false;
$lostRef = $realRef;
$realRef = $run('scan');
sources_cli_assert($realRef !== $lostRef && 0 === strpos($realRef, 'scan_v1_') && 'failed' === $realDb->sessions[1]['lifecycle_state'] && 'prepared' === $realDb->sessions[2]['lifecycle_state'] && $realRef === $realDb->sessions[2]['scan_ref'] && 4 === $wakes, 'scan must replace a scan whose job is gone: ' . $realRef);
$realJobs->pending = true;
$sliceCommand = $realJobs->enqueued[count($realJobs->enqueued) - 1];
$sliceCommand['payload']['batch_limit'] = 1;
sources_cli_assert('complete' === $handler->handle(array('command' => $sliceCommand))['outcome'] && 'active' === $realDb->sessions[2]['lifecycle_state'], 'The replacement scan must run.');

// cancel needs a user, ends every open session and frees the source.
$GLOBALS['sources_cli_user_id'] = 0;
sources_cli_assert(false !== strpos($run('cancel'), '--user') && 'active' === $realDb->sessions[2]['lifecycle_state'], 'cancel must require --user.');
$GLOBALS['sources_cli_user_id'] = 7;
sources_cli_assert($realRef === $run('cancel') && 'failed' === $realDb->sessions[2]['lifecycle_state'] && null === $realDb->sessions[2]['active_source_id'], 'cancel must fail the open session and print it.');
$nextRef = $run('scan');
sources_cli_assert($nextRef !== $realRef && 3 === count($realDb->sessions) && 'prepared' === $realDb->sessions[3]['lifecycle_state'], 'A new scan must start after a cancel.');
sources_cli_assert($nextRef === $run('cancel') && 'failed' === $realDb->sessions[3]['lifecycle_state'], 'cancel must also end a prepared session.');

// A slice that keeps moving the session is outrun: success on the last attempt is a success.
$movingStore = new class() {
    public int $conflicts = 2;
    public bool $open = true;
    public function open_sessions(array $request): array {
        $session = array('scan_ref' => 'scan_v1_moving', 'lifecycle_state' => 'active', 'revision' => 2, 'cursor_fingerprint' => str_repeat('a', 64), 'source_configuration_generation' => 1);
        return array('schema_version' => 1, 'state' => 'ok', 'sessions' => $this->open ? array($session) : array(), 'reason_code' => 'accepted');
    }
    public function fail_session(array $request): array {
        if ($this->conflicts-- > 0) {
            return array('schema_version' => 1, 'state' => 'conflict', 'session' => null, 'reason_code' => 'conflict');
        }
        $this->open = false;
        return array('schema_version' => 1, 'state' => 'ok', 'session' => null, 'reason_code' => 'accepted');
    }
};
$movingCli = new Free_Library_Sources_CLI($roots, $registry, $movingStore, $realJobs, $clock, $sleeper, $wake, null, $lock, null, $lostStore);
WP_CLI::$lines = array();
WP_CLI::$errors = array();
$threw = false;
try {
    $movingCli->cancel(array($sourceId), array());
} catch (Sources_CLI_Test_Error $error) {
    $threw = true;
}
sources_cli_assert(!$threw && array('scan_v1_moving') === WP_CLI::$lines, 'cancel must report a scan it ended on its last attempt.');
$movingStore->open = true;
$movingStore->conflicts = 100;
$threw = false;
try {
    $movingCli->cancel(array($sourceId), array());
} catch (Sources_CLI_Test_Error $error) {
    $threw = true;
}
sources_cli_assert($threw && false !== strpos(WP_CLI::$errors[0], 'still open'), 'cancel must say when a scan stays open.');

// lookups turns the switch of one source, and says which way it stands.
$switches = new class() {
    public array $on = array();
    public function source(string $uuid): ?array {
        return array('id' => 1, 'lookups' => $this->on[$uuid] ?? false);
    }
    public function set_lookups(string $uuid, bool $on): bool {
        $this->on[$uuid] = $on;
        return true;
    }
};
$lookupCli = new Free_Library_Sources_CLI($roots, $registry, $scanStore, $jobStore, $clock, $sleeper, $wake, $analysisStore, $lock, $proposalStore, $lostStore, null, $switches);
$switch = static function (array $args) use ($lookupCli): string {
    WP_CLI::$lines = array();
    WP_CLI::$errors = array();
    try {
        $lookupCli->lookups($args, array());
    } catch (Sources_CLI_Test_Error $error) {
        return 'error: ' . WP_CLI::$errors[0];
    }
    return implode("\n", WP_CLI::$lines);
};
sources_cli_assert(0 === strpos($switch(array($sourceId, 'maybe')), 'error: Usage') && array() === $switches->on, 'lookups takes on or off.');
$turned = $switch(array($sourceId, 'on'));
sources_cli_assert('Lookups are on.' === $turned && true === $switches->on[$sourceId], 'lookups on turns the switch: ' . $turned);
sources_cli_assert('Lookups are off.' === $switch(array($sourceId, 'off')) && false === $switches->on[$sourceId], 'lookups off turns it back.');

// remove prints what goes and what stays, and asks.
$removals = new class() {
    public array $marked = array();
    public function counts(string $source, bool $import): ?array {
        return array('waiting' => 4, 'drafts' => 2, 'published' => 1, 'others' => 3);
    }
    public function mark(string $source, int $actor): string {
        $this->marked[] = array($source, $actor);
        return 'ok';
    }
};
$removeCli = new Free_Library_Sources_CLI($roots, $registry, $scanStore, $jobStore, $clock, $sleeper, $wake, $analysisStore, $lock, $proposalStore, $lostStore, null, $switches, $removals);
$remove = static function (array $assoc) use ($removeCli, $sourceId): string {
    WP_CLI::$lines = array();
    WP_CLI::$errors = array();
    try {
        $removeCli->remove(array($sourceId), $assoc);
    } catch (Sources_CLI_Test_Error $error) {
        return 'error: ' . WP_CLI::$errors[0];
    }
    return implode("\n", WP_CLI::$lines);
};
WP_CLI::$questions = array();
$queued = count($jobStore->enqueued);
sources_cli_assert('error: Not confirmed.' === $remove(array()) && array() === $removals->marked && 1 === count(WP_CLI::$questions) && array('Works waiting in the review: 4', 'Unedited drafts that go: 2', 'Published items that stay: 1', 'Other items that stay: 3') === WP_CLI::$lines, 'remove must print the numbers and ask first: ' . json_encode(array(WP_CLI::$lines, WP_CLI::$errors)));
$said = $remove(array('yes' => true));
$last = $jobStore->enqueued[count($jobStore->enqueued) - 1] ?? array();
sources_cli_assert(array(array($sourceId, 7)) === $removals->marked && $queued + 1 === count($jobStore->enqueued) && 'source_removal' === $last['kind'] && str_ends_with($said, 'The source is being removed in the background.'), 'remove --yes must mark the source and queue the job: ' . $said);
foreach ($registry->sources as &$leaving) {
    $leaving['source']['readiness']['state'] = 'quarantined';
}
unset($leaving);
$jobStore->pending = false;
$said = $remove(array('yes' => true));
sources_cli_assert('error: The source is marked, but its removal could not be started. Run the command again.' === $said, 'remove must not promise a job that is not there: ' . $said);
$jobStore->pending = true;

// copy-files starts or stops a run and prints what there is.
$copying = new class() {
    public array $asked = array();
    public string $state = 'copying';
    public function field(string $source): ?array {
        return null;
    }
    public function overview(string $source): array {
        return array('state' => $this->state, 'files' => 3, 'bytes' => 900, 'copied' => 2, 'waiting' => 1, 'left_out' => 4, 'failed' => array(array('reason' => 'The file is no longer at its source.', 'files' => 1)));
    }
    public function start(string $source, int $actor): string {
        $this->asked[] = "start {$actor}";
        return 'ok';
    }
    public function stop(string $source): void {
        $this->asked[] = 'stop';
        $this->state = 'stopped';
    }
};
foreach ($registry->sources as &$leaving) {
    $leaving['source']['readiness'] = array();
}
unset($leaving);
$copyCli = new Free_Library_Sources_CLI($roots, $registry, $scanStore, $jobStore, $clock, $sleeper, $wake, $analysisStore, $lock, $proposalStore, $lostStore, null, $switches, $removals, $copying);
$copy = static function (array $args, array $assoc) use ($copyCli): string {
    WP_CLI::$lines = array();
    WP_CLI::$errors = array();
    try {
        $copyCli->copy_files($args, $assoc);
    } catch (Sources_CLI_Test_Error $error) {
        return 'error: ' . WP_CLI::$errors[0];
    }
    return implode("\n", WP_CLI::$lines);
};
sources_cli_assert("Files still to copy: 3 (900 bytes)\nFiles copied: 2\nFiles waiting for review: 1\nUnedited drafts left out: 4\nNot copied: 1. The file is no longer at its source.\nThe files are being copied in the background." === $copy(array($sourceId), array()) && array('start 7') === $copying->asked, 'copy-files starts and prints: ' . implode("\n", WP_CLI::$lines) . implode(WP_CLI::$errors));
sources_cli_assert(str_ends_with($copy(array($sourceId), array('stop' => true)), 'No run goes on.') && array('start 7', 'stop') === $copying->asked, 'copy-files --stop stops.');
sources_cli_assert(0 === strpos($copy(array('x'), array()), 'error: The source id') && 0 === strpos($copy(array($sourceId), array('force' => true)), 'error: Usage'), 'copy-files refuses what it does not understand.');
$GLOBALS['sources_cli_user_id'] = 0;
sources_cli_assert(false !== strpos($copy(array($sourceId), array()), '--user'), 'copy-files needs a user.');
$GLOBALS['sources_cli_user_id'] = 7;

// Sources that belong to an account: --owner on adding and the owner command.
sources_cli_assert(mkdir($temp . '/owned', 0700), 'The owned-source fixture folder must be created.');
$cliRemovals = new class() {
    public bool $has_work = false;
    public function has_work(string $source): ?bool {
        return $this->has_work;
    }
};
$ownerCli = new Free_Library_Sources_CLI($roots, $registry, $scanStore, $jobStore, null, null, null, null, $lock, $proposalStore, $lostStore, null, $switches, $cliRemovals);
$ownerRun = static function (callable $run): string {
    WP_CLI::$lines = array();
    WP_CLI::$errors = array();
    try {
        $run();
    } catch (Sources_CLI_Test_Error $error) {
        return 'error: ' . WP_CLI::$errors[0];
    }
    return implode("\n", WP_CLI::$lines);
};
$before = count($registry->created_commands);
sources_cli_assert(str_contains($ownerRun(static fn() => $ownerCli->add_folder(array(), array('alias' => 'library', 'folder' => 'owned', 'label' => 'Owned', 'owner' => '6'))), 'keep books of its own') && $before === count($registry->created_commands), 'add-folder refuses an owner while own books are switched off.');
sources_cli_assert(str_contains($ownerRun(static fn() => $ownerCli->owner(array($sourceId, '6'), array())), 'keep books of its own'), 'owner refuses an owner while own books are switched off.');
$GLOBALS['sources_cli_options']['free_library_own_works'] = 'on';
$added = $ownerRun(static fn() => $ownerCli->add_folder(array(), array('alias' => 'library', 'folder' => 'owned', 'label' => 'Owned', 'owner' => 'user6')));
sources_cli_assert(1 === preg_match('/^[0-9a-f-]{36}$/D', $added) && 6 === $GLOBALS['sources_cli_options']['free_library_source_owners'][$added], 'add-folder --owner names the account whose books lie there: ' . $added);
sources_cli_assert(str_starts_with($ownerRun(static fn() => $ownerCli->owner(array($added), array())), 'error: Usage'), 'owner needs a source and a user.');
sources_cli_assert(str_starts_with($ownerRun(static fn() => $ownerCli->owner(array('not-a-uuid', '6'), array())), 'error: The source id'), 'owner checks the source id.');
sources_cli_assert(str_contains($ownerRun(static fn() => $ownerCli->owner(array($added, '999'), array())), 'There is no such user.'), 'owner says when no such account exists.');
sources_cli_assert('The source is everybody\'s.' === $ownerRun(static fn() => $ownerCli->owner(array($added, 'nobody'), array())) && !isset($GLOBALS['sources_cli_options']['free_library_source_owners'][$added]), 'owner nobody takes the owner away.');
sources_cli_assert('The source belongs to account 6.' === $ownerRun(static fn() => $ownerCli->owner(array($added, 'user6@example.test'), array())) && 6 === $GLOBALS['sources_cli_options']['free_library_source_owners'][$added], 'owner finds an account by email and sets it.');
$cliRemovals->has_work = true;
sources_cli_assert(str_contains($ownerRun(static fn() => $ownerCli->owner(array($added, '7'), array())), 'already has works') && 6 === $GLOBALS['sources_cli_options']['free_library_source_owners'][$added], 'owner says when works fix the owner.');
$cliRemovals->has_work = false;
$GLOBALS['sources_cli_options'] = array();

sources_cli_remove_tree($temp);
fwrite(STDOUT, "PASS: sources WP-CLI contract\n");

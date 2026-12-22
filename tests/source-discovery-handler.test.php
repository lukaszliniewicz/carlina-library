<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/fake-wordpress/');
define('ARRAY_A', 'ARRAY_A');

require_once __DIR__ . '/fixtures/source-scan-store-fake-wpdb.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-source-canonical-json.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-source-roots-reader.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-local-mount-allowlist.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-local-mount-source.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-local-mount-scan-enumerator.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-source-scan-store.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-source-discovery-job-handler.php';
require_once __DIR__ . '/fixtures/source-local-opener.php';

/**
 * Assert one discovery-handler expectation.
 *
 * @param bool   $condition Candidate condition.
 * @param string $message   Failure description.
 * @return void
 */
function discovery_handler_assert(bool $condition, string $message): void
{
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
function discovery_handler_remove_tree(string $root): void
{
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
                discovery_handler_remove_tree($path);
            } else {
                unlink($path);
            }
        }
    }
    rmdir($root);
}

final class Discovery_Test_Source_Registry
{
    /** @var array<string,array<string,mixed>> */
    public array $sources = array();
    public int $reads = 0;

    public function read_configuration(array $command): array
    {
        ++$this->reads;
        $id = $command['source_id'] ?? '';
        if (!is_string($id) || !isset($this->sources[$id])) {
            return array('schema_version' => 1, 'operation' => 'read_configuration', 'state' => 'failed', 'reason_code' => 'source_not_found', 'revision' => null, 'source' => null);
        }
        if (array('schema_version', 'source_id') !== array_keys($command) || 1 !== $command['schema_version']) {
            return array('schema_version' => 1, 'operation' => 'read_configuration', 'state' => 'failed', 'reason_code' => 'invalid_command', 'revision' => null, 'source' => null);
        }
        $entry = $this->sources[$id];
        $generation = $entry['generation'];
        return array(
            'schema_version' => 1,
            'operation' => 'read_configuration',
            'state' => 'ok',
            'reason_code' => 'accepted',
            'revision' => 1,
            'source' => array(
                'schema_version' => 1,
                'source_id' => $id,
                'source_type' => 'local_mount',
                'label' => 'Discovery Test',
                'enabled' => $entry['enabled'],
                'configuration_generation' => $generation,
                'capabilities' => array(),
                'readiness' => array('schema_version' => 1, 'state' => 'unavailable', 'reason_code' => 'not_ready', 'configuration_generation' => $generation, 'checked_at' => null),
            ),
            'configuration' => $entry['configuration'],
        );
    }
}

final class Discovery_Test_Conflict_Store
{
    public $inner;
    public int $apply_calls = 0;
    public string $mode = 'advance_once';

    public function __construct($inner)
    {
        $this->inner = $inner;
    }

    public function inspect_session(array $request): array
    {
        return $this->inner->inspect_session($request);
    }

    public function load_cursor(array $request): array
    {
        return $this->inner->load_cursor($request);
    }

    public function apply_discovery_page(array $request): array
    {
        ++$this->apply_calls;
        if ('advance_once' === $this->mode && 1 === $this->apply_calls) {
            $this->inner->apply_discovery_page($request);
            return array('schema_version' => 1, 'state' => 'conflict', 'session' => null, 'active_scan_ref' => null, 'reason_code' => 'conflict');
        }
        if ('unavailable' === $this->mode) {
            return array('schema_version' => 1, 'state' => 'unavailable', 'session' => null, 'active_scan_ref' => null, 'reason_code' => 'transient_failure');
        }
        if ('always_conflict' === $this->mode && $this->apply_calls <= 2) {
            return array('schema_version' => 1, 'state' => 'conflict', 'session' => null, 'active_scan_ref' => null, 'reason_code' => 'conflict');
        }
        if ('stale' === $this->mode) {
            return array('schema_version' => 1, 'state' => 'conflict', 'session' => null, 'active_scan_ref' => null, 'reason_code' => 'stale_session');
        }
        return $this->inner->apply_discovery_page($request);
    }

    public function complete_session(array $request): array
    {
        return $this->inner->complete_session($request);
    }

    public function fail_session(array $request): array
    {
        return $this->inner->fail_session($request);
    }
}

/**
 * Create one durable-job handler fixture.
 *
 * @param Free_Library_Source_Roots_Reader $roots      Roots reader.
 * @param object                           $registry   Registry fake.
 * @param object                           $store      Scan store or decorator.
 * @param callable                         $enqueue    Enqueue port.
 * @param callable                         $clock      Clock.
 * @return Free_Library_Source_Discovery_Job_Handler
 */
function discovery_handler_make(Free_Library_Source_Roots_Reader $roots, object $registry, object $store, callable $enqueue, callable $clock): Free_Library_Source_Discovery_Job_Handler
{
    return new Free_Library_Source_Discovery_Job_Handler(source_local_opener(static fn(): Free_Library_Source_Roots_Reader => $roots), $registry, $store, $enqueue, $clock);
}

/**
 * Build a clock returning a fixed sequence of Unix seconds.
 *
 * @param array<int,float> $values Values to return.
 * @return callable
 */
function discovery_handler_clock(array $values): callable
{
    $index = 0;
    return static function () use (&$index, $values): float {
        $value = $values[min($index, count($values) - 1)];
        ++$index;
        return $value;
    };
}

$source_uuid = '123e4567-e89b-42d3-a456-426614174000';
$temp = sys_get_temp_dir() . '/free-library-discovery-handler-' . bin2hex(random_bytes(8));
discovery_handler_assert(mkdir($temp, 0700), 'The discovery handler fixture root must be created.');
discovery_handler_assert(mkdir($temp . '/books', 0700), 'The selected folder must be created.');
discovery_handler_assert(mkdir($temp . '/books/nested', 0700), 'The nested folder must be created.');
foreach (array('books/a.txt', 'books/b.txt', 'books/nested/c.txt', 'books/nested/d.txt') as $file) {
    discovery_handler_assert(false !== file_put_contents($temp . '/' . $file, $file), 'The discovery fixture file must be created.');
}

$roots = new Free_Library_Source_Roots_Reader(array('library' => $temp), array('abspath' => __DIR__ . '/fake-wordpress/'));
$registry = new Discovery_Test_Source_Registry();
$registry->sources[$source_uuid] = array('generation' => 1, 'enabled' => true, 'configuration' => array('mount_alias' => 'library', 'folder' => 'books'));
$policy = Free_Library_Local_Mount_Scan_Enumerator::traversal_policy_fingerprint('books');
$initial = Free_Library_Local_Mount_Scan_Enumerator::initial_cursor('books');

$make_db = static function () use ($source_uuid): Source_Scan_Store_Fake_WPDB {
    $db = new Source_Scan_Store_Fake_WPDB();
    $db->seed_source($source_uuid);
    return $db;
};
$make_store = static function (Source_Scan_Store_Fake_WPDB $db): Free_Library_Source_Scan_Store {
    $counter = 0;
    $tick = 0;
    $base = strtotime('2026-12-22 12:00:00 UTC');
    return new Free_Library_Source_Scan_Store(
        $db,
        'wp_',
        static function (): array {
            return array('verified' => true, 'phase' => 'verify', 'schema_version' => 14, 'target_schema_version' => 14, 'status' => 'verified', 'phase_state' => 'verified', 'schema_state' => 'ready', 'marker_state' => 'valid', 'marker_status' => 'ready', 'marker_schema_version' => 14, 'writes' => array('tables' => array(), 'options' => array()), 'errors' => array());
        },
        static function () use (&$counter): string {
            ++$counter;
            return sprintf('22222222-2222-4222-8222-%012x', $counter);
        },
        static function () use (&$tick, $base): string {
            return gmdate('Y-m-d H:i:s', $base + $tick++);
        }
    );
};
$create_scan = static function (Free_Library_Source_Scan_Store $store, string $ref) use ($source_uuid, $policy, $initial): array {
    return $store->create_session(array(
        'schema_version' => 1,
        'scan_ref' => $ref,
        'source_uuid' => $source_uuid,
        'source_configuration_generation' => 1,
        'traversal_contract_version' => 2,
        'traversal_policy_fingerprint' => $policy,
        'initial_cursor' => $initial,
        'actor' => 7,
    ));
};
$jobs = array();
$enqueue = static function (array $command) use (&$jobs): array {
    $fingerprint = $command['idempotency_fingerprint'];
    if (!isset($jobs[$fingerprint])) {
        $jobs[$fingerprint] = $command;
    }
    return array('schema_version' => 1, 'state' => 'ok', 'job_envelope' => array('command' => $command), 'reason_code' => 'accepted');
};

// A scan spanning several slices completes with every file seen once.
$db = $make_db();
$store = $make_store($db);
$ref = 'scan_v1_handler_multi_slice';
$created = $create_scan($store, $ref);
discovery_handler_assert('ok' === $created['state'], 'The multi-slice scan session must be created.');
$first_command = Free_Library_Source_Discovery_Job_Handler::build_command($source_uuid, 1, $ref, null, null, 1);
$first_handler = discovery_handler_make($roots, $registry, $store, $enqueue, discovery_handler_clock(array(0.0, 20.0)));
$first_result = $first_handler->handle(array('command' => $first_command));
discovery_handler_assert('complete' === $first_result['outcome'] && 'accepted' === $first_result['reason_code'], 'A budget-ended slice must return complete after enqueuing its continuation.');
discovery_handler_assert(1 === count($jobs), 'A budget-ended slice must enqueue exactly one continuation job.');
$continuation = array_values($jobs)[0];
discovery_handler_assert('source_discovery' === $continuation['kind'] && 1 === $continuation['payload']['schema_version'] && 5 === $continuation['max_attempts'], 'The continuation must be one source_discovery slice with five attempts.');
discovery_handler_assert(is_string($continuation['payload']['cursor_id']) && null !== $continuation['payload']['cursor_fingerprint'] && 64 === strlen($continuation['payload']['cursor_fingerprint']), 'The continuation payload must name the session cursor at the slice end.');
$session_after_first = $store->inspect_session(array('schema_version' => 1, 'scan_ref' => $ref));
discovery_handler_assert('active' === $session_after_first['session']['lifecycle_state'] && 2 === $session_after_first['session']['revision'], 'The first slice must leave an active advanced session.');
discovery_handler_assert($continuation['payload']['cursor_fingerprint'] === $session_after_first['session']['cursor_fingerprint'], 'The continuation cursor fingerprint must match the session end.');

$second_handler = discovery_handler_make($roots, $registry, $store, $enqueue, discovery_handler_clock(array(0.0)));
$second_result = $second_handler->handle(array('command' => $continuation));
discovery_handler_assert('complete' === $second_result['outcome'] && 'accepted' === $second_result['reason_code'], 'The continuation slice must complete the scan.');
$completed = $store->inspect_session(array('schema_version' => 1, 'scan_ref' => $ref));
discovery_handler_assert('completed' === $completed['session']['lifecycle_state'] && 4 === $completed['session']['counts']['observed_count'] && 0 === $completed['session']['counts']['finding_count'], 'The completed scan must see every file once and nothing else.');
$seen = array();
foreach ($db->objects as $object) {
    $seen[] = $object['locator_ref'];
}
sort($seen, SORT_STRING);
discovery_handler_assert(array('books/a.txt', 'books/b.txt', 'books/nested/c.txt', 'books/nested/d.txt') === $seen, 'Only files under the selected folder must be persisted once.');
discovery_handler_assert(4 === count($db->entries), 'Every newly seen file must have exactly one entry row.');
$analysis = Free_Library_Source_Analysis_Job_Handler::build_command($source_uuid, 1, $ref, null, 1);
discovery_handler_assert(2 === count($jobs) && $analysis === array_values($jobs)[1], 'Completing a scan must enqueue the first analysis slice.');

// A retried first-slice payload continues from the session cursor, not from its stale payload.
$db_retry = $make_db();
$store_retry = $make_store($db_retry);
$ref_retry = 'scan_v1_handler_retry';
$create_scan($store_retry, $ref_retry);
$retry_jobs = array();
$retry_enqueue = static function (array $command) use (&$retry_jobs): array {
    $retry_jobs[$command['idempotency_fingerprint']] = $command;
    return array('schema_version' => 1, 'state' => 'ok', 'job_envelope' => array('command' => $command), 'reason_code' => 'accepted');
};
$retry_command = Free_Library_Source_Discovery_Job_Handler::build_command($source_uuid, 1, $ref_retry, null, null, 1);
$retry_handler_one = discovery_handler_make($roots, $registry, $store_retry, $retry_enqueue, discovery_handler_clock(array(0.0, 20.0)));
$retry_handler_one->handle(array('command' => $retry_command));
discovery_handler_assert(1 === count($retry_jobs), 'The retried-slice setup must advance the session once.');
$retry_handler_two = discovery_handler_make($roots, $registry, $store_retry, $retry_enqueue, discovery_handler_clock(array(0.0)));
$retry_result = $retry_handler_two->handle(array('command' => $retry_command));
discovery_handler_assert('complete' === $retry_result['outcome'] && 'completed' === $store_retry->inspect_session(array('schema_version' => 1, 'scan_ref' => $ref_retry))['session']['lifecycle_state'], 'A retried slice with a stale payload cursor must continue from the session cursor and complete.');
discovery_handler_assert(4 === count($db_retry->entries) && 4 === $store_retry->inspect_session(array('schema_version' => 1, 'scan_ref' => $ref_retry))['session']['counts']['observed_count'], 'The retried slice must not rewind or duplicate observations.');

// Two slices ending at the same position produce one idempotency fingerprint and one job.
$db_a = $make_db();
$store_a = $make_store($db_a);
$ref_dedup = 'scan_v1_handler_dedup';
$create_scan($store_a, $ref_dedup);
$db_b = clone $db_a;
$store_b = $make_store($db_b);
$dedup_jobs = array();
$dedup_enqueue = static function (array $command) use (&$dedup_jobs): array {
    $fingerprint = $command['idempotency_fingerprint'];
    if (!isset($dedup_jobs[$fingerprint])) {
        $dedup_jobs[$fingerprint] = $command;
    }
    return array('schema_version' => 1, 'state' => 'ok', 'job_envelope' => array('command' => $command), 'reason_code' => 'accepted');
};
$dedup_command = Free_Library_Source_Discovery_Job_Handler::build_command($source_uuid, 1, $ref_dedup, null, null, 1);
$handler_a = discovery_handler_make($roots, $registry, $store_a, $dedup_enqueue, discovery_handler_clock(array(0.0, 20.0)));
$handler_b = discovery_handler_make($roots, $registry, $store_b, $dedup_enqueue, discovery_handler_clock(array(0.0, 20.0)));
$handler_a->handle(array('command' => $dedup_command));
$handler_b->handle(array('command' => $dedup_command));
discovery_handler_assert(1 === count($dedup_jobs), 'Two slices ending at the same position must enqueue one job.');

// A slice for a completed session does nothing.
$before_noop = $db->sessions;
$reads_before_noop = $registry->reads;
$noop_enqueues = 0;
$noop_handler = discovery_handler_make($roots, $registry, $store, static function (array $command) use (&$noop_enqueues): array {
    unset($command);
    ++$noop_enqueues;
    return array('schema_version' => 1, 'state' => 'ok', 'job_envelope' => null, 'reason_code' => 'accepted');
}, discovery_handler_clock(array(0.0)));
$noop_result = $noop_handler->handle(array('command' => $continuation));
discovery_handler_assert('complete' === $noop_result['outcome'] && 'accepted' === $noop_result['reason_code'] && 1 === $noop_enqueues, 'A slice for a completed session must only see to its analysis.');
discovery_handler_assert($before_noop === $db->sessions, 'A slice for a completed session must not write the session.');
discovery_handler_assert($reads_before_noop === $registry->reads, 'A slice for a completed session must not read the source configuration.');

// A failed analysis enqueue is a retry, and the retried slice, which finds the session completed, enqueues it.
foreach (array(
    'refused' => static fn(): array => array('schema_version' => 1, 'state' => 'unavailable', 'job_envelope' => null, 'reason_code' => 'transient_failure'),
    'thrown' => static function (): array {
        throw new RuntimeException('unavailable');
    },
) as $label => $failing) {
    $db_analysis = $make_db();
    $store_analysis = $make_store($db_analysis);
    $ref_analysis = 'scan_v1_handler_analysis_' . $label;
    $create_scan($store_analysis, $ref_analysis);
    $analysis_command = Free_Library_Source_Discovery_Job_Handler::build_command($source_uuid, 1, $ref_analysis, null, null, 100);
    $failed_enqueue = discovery_handler_make($roots, $registry, $store_analysis, $failing, discovery_handler_clock(array(0.0)))->handle(array('command' => $analysis_command));
    discovery_handler_assert('retry' === $failed_enqueue['outcome'] && 'completed' === $store_analysis->inspect_session(array('schema_version' => 1, 'scan_ref' => $ref_analysis))['session']['lifecycle_state'], "A {$label} analysis enqueue must retry a completed scan.");
    $jobs = array();
    $again = discovery_handler_make($roots, $registry, $store_analysis, $enqueue, discovery_handler_clock(array(0.0)))->handle(array('command' => $analysis_command));
    discovery_handler_assert('complete' === $again['outcome'] && array(Free_Library_Source_Analysis_Job_Handler::build_command($source_uuid, 1, $ref_analysis, null, 100)) === array_values($jobs), "The retry after a {$label} enqueue must enqueue the analysis.");
}

// A failed session is followed by no analysis.
$db_failed = $make_db();
$store_failed = $make_store($db_failed);
$ref_failed = 'scan_v1_handler_failed_session';
$prepared = $create_scan($store_failed, $ref_failed);
$store_failed->fail_session(array('schema_version' => 1, 'scan_ref' => $ref_failed, 'expected_revision' => $prepared['session']['revision'], 'expected_cursor_fingerprint' => $prepared['session']['cursor_fingerprint'], 'actor' => 7));
$jobs = array();
$failed_session = discovery_handler_make($roots, $registry, $store_failed, $enqueue, discovery_handler_clock(array(0.0)))->handle(array('command' => Free_Library_Source_Discovery_Job_Handler::build_command($source_uuid, 1, $ref_failed, null, null, 100)));
discovery_handler_assert('complete' === $failed_session['outcome'] && array() === $jobs, 'A failed session must enqueue nothing.');

// A CAS conflict is retried once by reloading the session and continuing.
$db_conflict = $make_db();
$store_conflict = $make_store($db_conflict);
$ref_conflict = 'scan_v1_handler_conflict';
$create_scan($store_conflict, $ref_conflict);
$conflict_store = new Discovery_Test_Conflict_Store($store_conflict);
$conflict_store->mode = 'advance_once';
$conflict_jobs = array();
$conflict_handler = discovery_handler_make($roots, $registry, $conflict_store, static function (array $command) use (&$conflict_jobs): array {
    $conflict_jobs[$command['idempotency_fingerprint']] = $command;
    return array('schema_version' => 1, 'state' => 'ok', 'job_envelope' => array('command' => $command), 'reason_code' => 'accepted');
}, discovery_handler_clock(array(0.0)));
$conflict_result = $conflict_handler->handle(array('command' => Free_Library_Source_Discovery_Job_Handler::build_command($source_uuid, 1, $ref_conflict, null, null, 1)));
discovery_handler_assert('complete' === $conflict_result['outcome'] && 'completed' === $store_conflict->inspect_session(array('schema_version' => 1, 'scan_ref' => $ref_conflict))['session']['lifecycle_state'], 'One CAS conflict must be recovered by reloading and continuing.');
discovery_handler_assert($conflict_store->apply_calls >= 2, 'The conflict path must reload the session and execute the next enumerator page.');

$db_conflict_two = $make_db();
$store_conflict_two = $make_store($db_conflict_two);
$ref_conflict_two = 'scan_v1_handler_conflict_two';
$create_scan($store_conflict_two, $ref_conflict_two);
$conflict_store_two = new Discovery_Test_Conflict_Store($store_conflict_two);
$conflict_store_two->mode = 'always_conflict';
$conflict_two_handler = discovery_handler_make($roots, $registry, $conflict_store_two, static function (array $command): array {
    unset($command);
    return array('schema_version' => 1, 'state' => 'ok', 'job_envelope' => null, 'reason_code' => 'accepted');
}, discovery_handler_clock(array(0.0)));
$conflict_two_result = $conflict_two_handler->handle(array('command' => Free_Library_Source_Discovery_Job_Handler::build_command($source_uuid, 1, $ref_conflict_two, null, null, 1)));
discovery_handler_assert('retry' === $conflict_two_result['outcome'] && 'transient_failure' === $conflict_two_result['reason_code'] && is_int($conflict_two_result['retry_delay_seconds']) && $conflict_two_result['retry_delay_seconds'] >= 1, 'A second CAS conflict must return retry with a delay.');

// A stale_session on the first page ends the job, so it ends the prepared session too.
$db_stale = $make_db();
$store_stale = $make_store($db_stale);
$ref_stale = 'scan_v1_handler_stale';
$create_scan($store_stale, $ref_stale);
$stale_store = new Discovery_Test_Conflict_Store($store_stale);
$stale_store->mode = 'stale';
$stale_handler = discovery_handler_make($roots, $registry, $stale_store, static function (array $command): array {
    unset($command);
    return array('schema_version' => 1, 'state' => 'ok', 'job_envelope' => null, 'reason_code' => 'accepted');
}, discovery_handler_clock(array(0.0)));
$stale_result = $stale_handler->handle(array('command' => Free_Library_Source_Discovery_Job_Handler::build_command($source_uuid, 1, $ref_stale, null, null, 1)));
$stale_session = $store_stale->inspect_session(array('schema_version' => 1, 'scan_ref' => $ref_stale));
discovery_handler_assert('fail' === $stale_result['outcome'] && 'permanent_failure' === $stale_result['reason_code'], 'A stale_session on the first page must return fail.');
discovery_handler_assert('failed' === $stale_session['session']['lifecycle_state'] && 2 === $stale_session['session']['revision'], 'A stale first page must fail the prepared session.');

// A retry keeps the scan open; the last attempt ends the job, so it ends the scan too.
$db_last = $make_db();
$store_last = $make_store($db_last);
$ref_last = 'scan_v1_handler_last_attempt';
$create_scan($store_last, $ref_last);
$last_command = Free_Library_Source_Discovery_Job_Handler::build_command($source_uuid, 1, $ref_last, null, null, 1);
$last_store = new Discovery_Test_Conflict_Store($store_last);
$last_store->mode = 'pass';
$last_jobs = array();
$last_enqueue = static function (array $command) use (&$last_jobs): array {
    $last_jobs[] = $command;
    return array('schema_version' => 1, 'state' => 'ok', 'job_envelope' => null, 'reason_code' => 'accepted');
};
discovery_handler_make($roots, $registry, $last_store, $last_enqueue, discovery_handler_clock(array(0.0, 20.0)))->handle(array('command' => $last_command, 'attempt' => 1, 'max_attempts' => 5));
$last_store->mode = 'unavailable';
$last_handler = discovery_handler_make($roots, $registry, $last_store, $last_enqueue, discovery_handler_clock(array(0.0)));
$fourth = $last_handler->handle(array('command' => $last_jobs[0], 'attempt' => 4, 'max_attempts' => 5));
discovery_handler_assert('retry' === $fourth['outcome'] && 'active' === $store_last->inspect_session(array('schema_version' => 1, 'scan_ref' => $ref_last))['session']['lifecycle_state'], 'A retry before the last attempt must keep the scan open.');
$fifth = $last_handler->handle(array('command' => $last_jobs[0], 'attempt' => 5, 'max_attempts' => 5));
discovery_handler_assert('fail' === $fifth['outcome'] && 'permanent_failure' === $fifth['reason_code'], 'A retry on the last attempt must be a failure.');
discovery_handler_assert('failed' === $store_last->inspect_session(array('schema_version' => 1, 'scan_ref' => $ref_last))['session']['lifecycle_state'] && null === $store_last->active_session(array('schema_version' => 1, 'source_id' => 1))['session'], 'The last attempt must not leave the source claimed by an active scan.');

// A slice applies at least one page even when the worker is over the memory budget from the start.
$db_memory = $make_db();
$store_memory = $make_store($db_memory);
$ref_memory = 'scan_v1_handler_memory';
$create_scan($store_memory, $ref_memory);
$memory_jobs = array();
$memory_handler = new Free_Library_Source_Discovery_Job_Handler(source_local_opener(static fn(): Free_Library_Source_Roots_Reader => $roots), $registry, $store_memory, static function (array $command) use (&$memory_jobs): array {
    if ('source_discovery' === $command['kind']) {
        $memory_jobs[$command['idempotency_fingerprint']] = $command;
    }
    return array('schema_version' => 1, 'state' => 'ok', 'job_envelope' => null, 'reason_code' => 'accepted');
}, discovery_handler_clock(array(0.0)), static fn(): int => 2, 1);
$memory_command = Free_Library_Source_Discovery_Job_Handler::build_command($source_uuid, 1, $ref_memory, null, null, 1);
for ($slice = 0; $slice < 20 && null !== $memory_command; ++$slice) {
    $memory_jobs = array();
    discovery_handler_assert('complete' === $memory_handler->handle(array('command' => $memory_command))['outcome'], 'A slice over its memory budget must still succeed.');
    $memory_command = array_values($memory_jobs)[0] ?? null;
}
discovery_handler_assert('completed' === $store_memory->inspect_session(array('schema_version' => 1, 'scan_ref' => $ref_memory))['session']['lifecycle_state'] && $slice > 1, 'A scan must complete one page per slice when memory is always over budget.');

// Composing the handler does not touch the source folders: only a slice reads the roots, and a failure to read them is retried.
$root_reads = 0;
$lazy_handler = new Free_Library_Source_Discovery_Job_Handler(source_local_opener(static function () use (&$root_reads): Free_Library_Source_Roots_Reader {
    ++$root_reads;
    throw new RuntimeException('unavailable');
}), $registry, $store_last, $last_enqueue, discovery_handler_clock(array(0.0)));
discovery_handler_assert(0 === $root_reads && 'source_discovery' === $lazy_handler->job_kind(), 'Composing the handler must not read the source roots.');
$db_lazy = $make_db();
$store_lazy = $make_store($db_lazy);
$create_scan($store_lazy, 'scan_v1_handler_lazy');
$lazy_handler = new Free_Library_Source_Discovery_Job_Handler(source_local_opener(static function () use (&$root_reads): Free_Library_Source_Roots_Reader {
    ++$root_reads;
    throw new RuntimeException('unavailable');
}), $registry, $store_lazy, $last_enqueue, discovery_handler_clock(array(0.0)));
discovery_handler_assert('retry' === $lazy_handler->handle(array('command' => Free_Library_Source_Discovery_Job_Handler::build_command($source_uuid, 1, 'scan_v1_handler_lazy', null, null, 1)))['outcome'] && 1 === $root_reads, 'A slice must read the roots and retry when they cannot be read.');

// Root not ready fails the session.
$missing_root = sys_get_temp_dir() . '/free-library-discovery-missing-' . bin2hex(random_bytes(8));
discovery_handler_assert(mkdir($missing_root, 0700), 'The removable root must be created.');
$missing_roots = new Free_Library_Source_Roots_Reader(array('library' => $missing_root), array());
discovery_handler_assert(rmdir($missing_root), 'The removable root must be removed before the slice.');
$missing_registry = new Discovery_Test_Source_Registry();
$missing_registry->sources[$source_uuid] = array('generation' => 1, 'enabled' => true, 'configuration' => array('mount_alias' => 'library'));
$missing_db = $make_db();
$missing_store = $make_store($missing_db);
$missing_ref = 'scan_v1_handler_missing_root';
$missing_store->create_session(array('schema_version' => 1, 'scan_ref' => $missing_ref, 'source_uuid' => $source_uuid, 'source_configuration_generation' => 1, 'traversal_contract_version' => 2, 'traversal_policy_fingerprint' => Free_Library_Local_Mount_Scan_Enumerator::traversal_policy_fingerprint(), 'initial_cursor' => Free_Library_Local_Mount_Scan_Enumerator::initial_cursor(), 'actor' => 7));
$missing_handler = discovery_handler_make($missing_roots, $missing_registry, $missing_store, static function (array $command): array {
    unset($command);
    return array('schema_version' => 1, 'state' => 'ok', 'job_envelope' => null, 'reason_code' => 'accepted');
}, discovery_handler_clock(array(0.0)));
$missing_result = $missing_handler->handle(array('command' => Free_Library_Source_Discovery_Job_Handler::build_command($source_uuid, 1, $missing_ref, null, null, 1)));
discovery_handler_assert('fail' === $missing_result['outcome'] && 'permanent_failure' === $missing_result['reason_code'], 'A root that is not ready must fail the slice.');
discovery_handler_assert('failed' === $missing_store->inspect_session(array('schema_version' => 1, 'scan_ref' => $missing_ref))['session']['lifecycle_state'], 'A root that is not ready must fail the session.');

// Generation change fails the session.
$gen_db = $make_db();
$gen_store = $make_store($gen_db);
$gen_ref = 'scan_v1_handler_generation';
$create_scan($gen_store, $gen_ref);
$gen_registry = new Discovery_Test_Source_Registry();
$gen_registry->sources[$source_uuid] = array('generation' => 2, 'enabled' => true, 'configuration' => array('mount_alias' => 'library', 'folder' => 'books'));
$gen_handler = discovery_handler_make($roots, $gen_registry, $gen_store, static function (array $command): array {
    unset($command);
    return array('schema_version' => 1, 'state' => 'ok', 'job_envelope' => null, 'reason_code' => 'accepted');
}, discovery_handler_clock(array(0.0)));
$gen_result = $gen_handler->handle(array('command' => Free_Library_Source_Discovery_Job_Handler::build_command($source_uuid, 1, $gen_ref, null, null, 1)));
discovery_handler_assert('fail' === $gen_result['outcome'] && 'failed' === $gen_store->inspect_session(array('schema_version' => 1, 'scan_ref' => $gen_ref))['session']['lifecycle_state'], 'A source generation change must fail the session and slice.');

// With no roots defined the handler fails the session with a plain reason.
$no_roots_reader = new Free_Library_Source_Roots_Reader(array(), array());
$no_roots_db = $make_db();
$no_roots_store = $make_store($no_roots_db);
$no_roots_ref = 'scan_v1_handler_no_roots';
$create_scan($no_roots_store, $no_roots_ref);
$no_roots_handler = discovery_handler_make($no_roots_reader, $registry, $no_roots_store, static function (array $command): array {
    unset($command);
    return array('schema_version' => 1, 'state' => 'ok', 'job_envelope' => null, 'reason_code' => 'accepted');
}, discovery_handler_clock(array(0.0)));
$no_roots_result = $no_roots_handler->handle(array('command' => Free_Library_Source_Discovery_Job_Handler::build_command($source_uuid, 1, $no_roots_ref, null, null, 1)));
discovery_handler_assert('fail' === $no_roots_result['outcome'] && 'failed' === $no_roots_store->inspect_session(array('schema_version' => 1, 'scan_ref' => $no_roots_ref))['session']['lifecycle_state'], 'No configured roots must still fail queued sessions with a plain reason.');

discovery_handler_remove_tree($temp);
fwrite(STDOUT, "PASS: source discovery job handler contract\n");

<?php
/**
 * Contract coverage for the source analysis job handler.
 *
 * Real files in a temporary root go through the real reader, format and
 * metadata classes. The store is a double that keeps state, and the EPUB
 * package parser is a counting stand-in, so that a test can tell whether
 * metadata was extracted at all.
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/fake-wordpress/');

/** Stand-in for the package parser the OPF path uses. */
final class Free_Library_EPUB_Extractor
{
    const MAX_XML_BYTES = 2097152;
    public static int $calls = 0;
    public static ?Closure $meanwhile = null;

    public static function read_package(string $xml): ?array
    {
        ++self::$calls;
        if (null !== self::$meanwhile) {
            (self::$meanwhile)();
        }
        if (!preg_match('#<dc:title>([^<]*)</dc:title>#', $xml, $match)) {
            return null;
        }
        return array('metadata' => array('title' => $match[1]), 'series' => '', 'series_index' => '', 'subjects' => array());
    }
}

require_once dirname(__DIR__) . '/free-library/includes/free-library-language-normalization.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-source-analysis-job-handler.php';
require_once __DIR__ . '/fixtures/source-local-opener.php';

/**
 * Assert one analysis-handler expectation.
 *
 * @param bool   $condition Candidate condition.
 * @param string $message   Failure description.
 * @return void
 */
function analysis_handler_assert(bool $condition, string $message): void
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
function analysis_handler_remove_tree(string $root): void
{
    if (!is_dir($root)) {
        return;
    }
    foreach ((array) scandir($root) as $item) {
        if ('.' === $item || '..' === $item) {
            continue;
        }
        $path = $root . '/' . $item;
        if (is_dir($path) && !is_link($path)) {
            analysis_handler_remove_tree($path);
        } else {
            unlink($path);
        }
    }
    rmdir($root);
}

final class Analysis_Test_Registry
{
    public int $generation = 1;
    public bool $enabled = true;
    public bool $gone = false;
    public bool $broken = false;
    public array $configuration = array('mount_alias' => 'library');

    public function read_configuration(array $command): array
    {
        if ($this->broken) {
            throw new RuntimeException('unavailable');
        }
        if ($this->gone) {
            return array('state' => 'failed', 'reason_code' => 'source_not_found', 'source' => null);
        }
        return array(
            'state' => 'ok',
            'reason_code' => 'accepted',
            'source' => array('source_type' => 'local_mount', 'label' => 'Analysis Test', 'enabled' => $this->enabled, 'configuration_generation' => $this->generation),
            'configuration' => $this->configuration,
        );
    }
}

/** The analysis store's rules, in memory. */
final class Analysis_Test_Store
{
    /** @var array<int,array<string,mixed>> Objects by id. */
    public array $objects = array();
    /** @var array<int,array<string,mixed>> Analysis rows by object id. */
    public array $rows = array();
    /** @var array<int,string> */
    public array $log = array();
    /** @var array<string,int> Operations that answer unavailable. */
    public array $unavailable = array();
    /** @var array<string,array<int,int>> Operations that answer conflict, by object id. */
    public array $conflicts = array();
    public string $superseded = '';
    public int $scan_id = 1;

    public function pending(array $request): array
    {
        $this->log[] = 'pending:' . $request['after_id'];
        if (isset($this->unavailable['pending'])) {
            return array('state' => 'unavailable', 'reason_code' => 'transient_failure');
        }
        if ('' !== $this->superseded) {
            return array('state' => 'conflict', 'reason_code' => $this->superseded);
        }
        ksort($this->objects);
        $objects = array();
        foreach ($this->objects as $id => $object) {
            $row = $this->rows[$id] ?? null;
            $waits = null === $row || $row['observation_revision'] !== $object['observation_revision'] || Free_Library_Source_Object_Analysis_Store::ANALYSER_VERSION !== $row['analyser_version'] || 'started' === $row['state']
                || ('failed' === $row['state'] && in_array($row['reason_code'], array('read_failed', 'timed_out'), true) && $row['attempts'] < 3 && $row['scan_id'] !== $this->scan_id);
            if ($id > $request['after_id'] && $waits && count($objects) < $request['limit']) {
                $objects[] = $object + array('previous' => $row);
            }
        }
        return array('state' => 'ok', 'reason_code' => 'accepted', 'objects' => $objects);
    }

    public function start(array $request): array
    {
        $id = $request['object_id'];
        $this->log[] = 'start:' . $id;
        $refusal = $this->refusal('start', $id);
        if (null !== $refusal) {
            return $refusal;
        }
        $row = $this->rows[$id] ?? array();
        $same = ($row['observation_revision'] ?? 0) === $request['observation_revision'] && Free_Library_Source_Object_Analysis_Store::ANALYSER_VERSION === ($row['analyser_version'] ?? 0);
        $this->rows[$id] = array_merge(
            array('size_bytes' => null, 'sample_fingerprint' => null, 'full_hash' => null, 'format' => null, 'metadata' => null),
            $row,
            array('state' => 'started', 'reason_code' => null, 'attempts' => $same ? $row['attempts'] + 1 : 1, 'observation_revision' => $request['observation_revision'], 'analyser_version' => Free_Library_Source_Object_Analysis_Store::ANALYSER_VERSION, 'scan_id' => $this->scan_id)
        );
        return array('state' => 'ok', 'reason_code' => 'accepted');
    }

    public function finish(array $request): array
    {
        $id = $request['object_id'];
        $this->log[] = 'finish:' . $id;
        $refusal = $this->refusal('finish', $id);
        if (null !== $refusal) {
            return $refusal;
        }
        if ('started' !== ($this->rows[$id]['state'] ?? null)) {
            return array('state' => 'conflict', 'reason_code' => 'state_conflict');
        }
        $outcome = $request['outcome'];
        $keys = array_keys($outcome);
        sort($keys);
        analysis_handler_assert(array('format', 'full_hash', 'metadata', 'reason_code', 'sample_fingerprint', 'size_bytes', 'state') === $keys, 'finish() must receive exactly the outcome fields of the store.');
        if ('keep' === $outcome['metadata']) {
            $outcome['metadata'] = $this->rows[$id]['metadata'];
            $this->log[] = 'keep:' . $id;
        }
        $this->rows[$id] = array_merge($this->rows[$id], $outcome, array('scan_id' => $this->scan_id));
        return array('state' => 'ok', 'reason_code' => 'accepted');
    }

    public function defer(array $request): array
    {
        $this->log[] = 'defer:' . $request['object_id'];
        $this->rows[$request['object_id']]['reason_code'] = 'deferred';
        return array('state' => 'ok', 'reason_code' => 'accepted');
    }

    private function refusal(string $operation, int $id): ?array
    {
        if (isset($this->unavailable[$operation])) {
            return array('state' => 'unavailable', 'reason_code' => 'transient_failure');
        }
        if (in_array($id, $this->conflicts[$operation] ?? array(), true)) {
            return array('state' => 'conflict', 'reason_code' => 'observation_conflict');
        }
        return null;
    }
}

$source_uuid = '123e4567-e89b-42d3-a456-426614174000';
$scan_ref = 'scan_v1_analysis_handler';
$temp = realpath(sys_get_temp_dir()) . '/free-library-analysis-handler-' . bin2hex(random_bytes(8));
analysis_handler_assert(mkdir($temp . '/books', 0700, true) && mkdir($temp . '/elsewhere', 0700), 'The fixture folders must be created.');
register_shutdown_function(static function () use ($temp): void {
    analysis_handler_remove_tree($temp);
});

$roots = new Free_Library_Source_Roots_Reader(array('library' => $temp), array('abspath' => __DIR__ . '/fake-wordpress/'));
$opf = static fn(string $title): string => "<?xml version=\"1.0\"?>\n<package><dc:title>{$title}</dc:title></package>";

// Observe a file as a scan would.
$observe = static function (int $id, string $locator, int $revision = 1) use ($temp): array {
    clearstatcache();
    $stat = lstat($temp . '/' . $locator);
    return array(
        'object_id' => $id,
        'locator_ref' => $locator,
        'size_bytes' => $stat['size'],
        'stat_fingerprint' => Free_Library_Local_Mount_Scan_Enumerator::stat_fingerprint($stat),
        'observation_revision' => $revision,
    );
};
$write = static function (string $locator, string $content) use ($temp): void {
    analysis_handler_assert(false !== file_put_contents($temp . '/' . $locator, $content), 'A fixture file must be written.');
};
$make_store = static function (array $files) use ($write, $observe): Analysis_Test_Store {
    $store = new Analysis_Test_Store();
    $id = 0;
    foreach ($files as $locator => $content) {
        $write($locator, $content);
        $store->objects[++$id] = $observe($id, $locator);
    }
    return $store;
};
$jobs = array();
$enqueue = static function (array $command) use (&$jobs): array {
    $jobs[$command['idempotency_fingerprint']] = $command;
    return array('state' => 'ok', 'reason_code' => 'accepted');
};
// A clock that advances by the given step at every reading.
$clock = static function (float $step = 0.0): callable {
    $now = 0.0;
    return static function () use (&$now, $step): float {
        $value = $now;
        $now += $step;
        return $value;
    };
};
$registry = new Analysis_Test_Registry();
$make = static function (object $store, ?callable $time = null, ?callable $queue = null, ?object $sources = null, ?Free_Library_Source_Roots_Reader $reader = null) use ($roots, $registry, $enqueue, $clock): Free_Library_Source_Analysis_Job_Handler {
    return new Free_Library_Source_Analysis_Job_Handler(source_local_opener(static fn(): Free_Library_Source_Roots_Reader => $reader ?? $roots), $sources ?? $registry, $store, $queue ?? $enqueue, $time ?? $clock());
};
$command = static fn(?int $after = null, int $limit = 100): ?array => Free_Library_Source_Analysis_Job_Handler::build_command($source_uuid, 1, $scan_ref, $after, $limit);
$run = static function (Free_Library_Source_Analysis_Job_Handler $handler, array $slice) use (&$jobs): array {
    $jobs = array();
    return $handler->handle(array('command' => $slice));
};

// The command carries the last object passed, and only that.
analysis_handler_assert(null === $command()['payload']['cursor_id'] && 'object_7' === $command(7)['payload']['cursor_id'] && 'source_analysis' === $command()['kind'] && 5 === $command()['max_attempts'], 'The command must name the job and its cursor.');
analysis_handler_assert($command(7)['idempotency_fingerprint'] === $command(7)['idempotency_fingerprint'] && $command(7)['idempotency_fingerprint'] !== $command(8)['idempotency_fingerprint'], 'The idempotency fingerprint must follow the cursor.');
analysis_handler_assert(null === $command(0) && null === $command(null, 101), 'An invalid cursor or limit must build no command.');
$bad = $command(7);
$bad['payload']['cursor_id'] = 'object_x';
analysis_handler_assert('fail' === $make(new Analysis_Test_Store())->handle(array('command' => $bad))['outcome'], 'A cursor that names no object must be refused.');

// Every format is read and recorded, the store's waiting list page by page.
$store = $make_store(array(
    'books/a.opf' => $opf('First'),
    'books/b.txt' => 'plain text',
    'books/c.bin' => "\0\1\2",
    'books/d.opf' => '<package></package>',
));
$result = $run($make($store), $command(null, 1));
$next = Free_Library_Source_Reconciliation_Job_Handler::build_command($source_uuid, 1, $scan_ref, null, true);
analysis_handler_assert('complete' === $result['outcome'] && array($next) === array_values($jobs), 'A slice with time to spare must finish the chain and start reconciliation.');
analysis_handler_assert(array('analysed', 'opf', 'First') === array($store->rows[1]['state'], $store->rows[1]['format'], $store->rows[1]['metadata']['title']), 'An OPF must be analysed with its metadata.');
analysis_handler_assert(32 === strlen($store->rows[1]['full_hash']) && 32 === strlen($store->rows[1]['sample_fingerprint']) && filesize($temp . '/books/a.opf') === $store->rows[1]['size_bytes'], 'The size and both hashes must be recorded.');
analysis_handler_assert(array('analysed', 'text') === array($store->rows[2]['state'], $store->rows[2]['format']), 'A text file must be analysed.');
analysis_handler_assert(array('unsupported', 'unsupported_format', null) === array($store->rows[3]['state'], $store->rows[3]['reason_code'], $store->rows[3]['format']) && 3 === $store->rows[3]['size_bytes'] && null !== $store->rows[3]['full_hash'], 'An unsupported file must still carry what was read.');
analysis_handler_assert(array('failed', 'invalid_file', 'opf') === array($store->rows[4]['state'], $store->rows[4]['reason_code'], $store->rows[4]['format']) && null !== $store->rows[4]['sample_fingerprint'], 'A file that cannot be parsed must keep its format and hashes.');
analysis_handler_assert(array('pending:0', 'start:1', 'finish:1', 'pending:1', 'start:2', 'finish:2', 'pending:2', 'start:3', 'finish:3', 'pending:3', 'start:4', 'finish:4', 'pending:4') === $store->log, 'Each file must be started before it is finished, and the next page asked after it.');

// A touched file is not parsed again.
touch($temp . '/books/a.opf', time() + 30);
$store->objects[1] = $observe(1, 'books/a.opf', 2);
$calls = Free_Library_EPUB_Extractor::$calls;
$store->log = array();
$run($make($store), $command());
analysis_handler_assert(in_array('keep:1', $store->log, true) && $calls === Free_Library_EPUB_Extractor::$calls, 'A touched, unchanged file must keep its metadata without extracting it.');
analysis_handler_assert(array('analysed', 'opf', 'First', 2) === array($store->rows[1]['state'], $store->rows[1]['format'], $store->rows[1]['metadata']['title'], $store->rows[1]['observation_revision']), 'A touch must move the revision on.');
// Changed content is parsed, also when the size stays the same; so is a row that has a reason or another analyser.
foreach (array(
    'changed content' => static function () use ($write, $opf): void { $write('books/a.opf', $opf('Third')); },
    'a reason code' => static function () use ($store): void { $store->rows[1]['reason_code'] = 'pdf_tools_unavailable'; },
    'another analyser version' => static function () use ($store): void { $store->rows[1]['analyser_version'] = 0; },
    'a different full hash' => static function () use ($store): void { $store->rows[1]['full_hash'] = str_repeat('0', 32); },
) as $label => $change) {
    $change();
    $revision = $store->objects[1]['observation_revision'] + 1;
    $store->objects[1] = $observe(1, 'books/a.opf', $revision);
    $calls = Free_Library_EPUB_Extractor::$calls;
    $store->log = array();
    $run($make($store), $command());
    analysis_handler_assert(!in_array('keep:1', $store->log, true) && $calls + 1 === Free_Library_EPUB_Extractor::$calls, "A file with {$label} must be parsed again.");
}

// A file that was started twice for this observation is recorded as crashed, unopened.
$started = static fn(int $attempts, int $revision = 1, int $version = Free_Library_Source_Object_Analysis_Store::ANALYSER_VERSION): array => array('state' => 'started', 'reason_code' => null, 'attempts' => $attempts, 'observation_revision' => $revision, 'analyser_version' => $version, 'size_bytes' => null, 'sample_fingerprint' => null, 'full_hash' => null, 'format' => null, 'metadata' => null, 'scan_id' => 1);
$store = $make_store(array('books/a.opf' => $opf('Crash'), 'books/b.txt' => 'after'));
$store->rows[1] = $started(2);
$calls = Free_Library_EPUB_Extractor::$calls;
$result = $run($make($store), $command());
analysis_handler_assert(array('failed', 'crashed', null) === array($store->rows[1]['state'], $store->rows[1]['reason_code'], $store->rows[1]['full_hash']) && !in_array('start:1', $store->log, true) && $calls === Free_Library_EPUB_Extractor::$calls, 'A file started twice must be recorded as crashed without being opened or started.');
analysis_handler_assert('complete' === $result['outcome'] && 1 === count($jobs) && 'object_1' === array_values($jobs)[0]['payload']['cursor_id'] && !isset($store->rows[2]), 'The slice must end after it and enqueue the next one.');

// A file started once is tried again, and the slice ends after it too, whatever happens.
$store = $make_store(array('books/a.opf' => $opf('Once'), 'books/b.txt' => 'after'));
$store->rows[1] = $started(1);
$run($make($store), $command());
analysis_handler_assert('analysed' === $store->rows[1]['state'] && 2 === $store->rows[1]['attempts'] && !isset($store->rows[2]) && 1 === count($jobs), 'A file started once must be read again and end its slice.');
$store->rows[1] = $started(1);
$store->conflicts = array('start' => array(1));
$run($make($store), $command());
analysis_handler_assert(1 === count($jobs) && !isset($store->rows[2]), 'The slice must end after a started file even when it moved on.');

// A started row of an earlier revision or another analyser is an ordinary new start.
foreach (array($started(2, 1), $started(2, 2, 0)) as $row) {
    $store = $make_store(array('books/a.opf' => $opf('Again'), 'books/b.txt' => 'after'));
    $store->objects[1] = $observe(1, 'books/a.opf', 2);
    $store->rows[1] = $row;
    $run($make($store), $command());
    analysis_handler_assert('analysed' === $store->rows[1]['state'] && in_array('start:1', $store->log, true) && isset($store->rows[2]) && array($next) === array_values($jobs), 'An older started row must neither mark the file crashed nor end the slice.');
}

// A vanished, changed or unreadable file, and one without a size or fingerprint, fail as read_failed.
$store = $make_store(array('books/a.opf' => $opf('Gone'), 'books/b.txt' => 'short', 'books/c.txt' => 'linked', 'books/d.txt' => 'unsized', 'books/e.txt' => 'unprinted'));
unlink($temp . '/books/a.opf');
$write('books/b.txt', 'much longer than it was');
rename($temp . '/books/c.txt', $temp . '/books/c-target.txt');
symlink($temp . '/books/c-target.txt', $temp . '/books/c.txt');
$store->objects[4]['size_bytes'] = null;
$store->objects[5]['stat_fingerprint'] = null;
$run($make($store), $command());
foreach ($store->objects as $id => $object) {
    analysis_handler_assert(array('failed', 'read_failed', null, null) === array($store->rows[$id]['state'], $store->rows[$id]['reason_code'], $store->rows[$id]['format'], $store->rows[$id]['full_hash']) && in_array('start:' . $id, $store->log, true), "Object {$id} must be started and fail as read_failed.");
}
unlink($temp . '/books/c.txt');

// A file that changes, or goes, while its metadata is extracted fails as read_failed.
foreach (array(
    'rewritten' => static function () use ($write, $opf): void { $write('books/a.opf', $opf('A longer title than before')); },
    'removed' => static function () use ($temp): void { unlink($temp . '/books/a.opf'); },
) as $label => $meanwhile) {
    $store = $make_store(array('books/a.opf' => $opf('Before')));
    Free_Library_EPUB_Extractor::$meanwhile = Closure::fromCallable($meanwhile);
    $run($make($store), $command());
    Free_Library_EPUB_Extractor::$meanwhile = null;
    analysis_handler_assert(array('failed', 'read_failed', null, null) === array($store->rows[1]['state'], $store->rows[1]['reason_code'], $store->rows[1]['metadata'], $store->rows[1]['full_hash']), "A file {$label} during extraction must fail as read_failed.");
}

// A conflict from start or finish skips the object and goes on.
$store = $make_store(array('books/a.txt' => 'a', 'books/b.txt' => 'b', 'books/f.txt' => 'f'));
$store->conflicts = array('start' => array(1), 'finish' => array(2));
$result = $run($make($store), $command());
analysis_handler_assert('complete' === $result['outcome'] && !in_array('finish:1', $store->log, true) && 'analysed' === $store->rows[3]['state'], 'A conflict must skip the object and analyse the rest.');

// An unavailable store is a retry of the slice, whichever operation meets it.
foreach (array('pending', 'start', 'finish') as $operation) {
    $store = $make_store(array('books/a.txt' => 'a'));
    $store->unavailable = array($operation => 1);
    $result = $run($make($store), $command());
    analysis_handler_assert('retry' === $result['outcome'] && array() === $jobs && $result['retry_delay_seconds'] >= 1, "An unavailable {$operation} must be a retry.");
}

// The time budget ends a slice after at least one file, and the chain visits every object once.
$files = array();
foreach (range('a', 'e') as $name) {
    $files["books/{$name}.txt"] = $name;
}
$store = $make_store($files);
$store->conflicts = array('start' => array(2));
$slice = $command(null, 2);
$cursors = array();
for ($index = 0; $index < 10 && null !== $slice; ++$index) {
    analysis_handler_assert('complete' === $run($make($store, $clock(20.0)), $slice)['outcome'], 'A budget-ended slice must complete.');
    $slice = array_values($jobs)[0] ?? null;
    if ('source_analysis' !== ($slice['kind'] ?? null)) {
        $slice = null;
    }
    $cursors[] = $slice['payload']['cursor_id'] ?? null;
}
analysis_handler_assert(array($next) === array_values($jobs), 'The chain must end by starting reconciliation.');
analysis_handler_assert(array('object_1', 'object_2', 'object_3', 'object_4', 'object_5', null) === $cursors, 'Each slice over its time must pass one object and name it as the cursor.');
analysis_handler_assert(array('start:1', 'start:2', 'start:3', 'start:4', 'start:5') === array_values(preg_grep('/^start:/', $store->log)), 'The chain must visit every object exactly once.');
$store = $make_store($files);
$run($make($store, $clock(5.0)), $command());
analysis_handler_assert(3 === count($store->rows) && 'object_3' === array_values($jobs)[0]['payload']['cursor_id'], 'The slice must stop when its fifteen seconds are used.');

// So does the memory budget.
$store = $make_store($files);
$jobs = array();
(new Free_Library_Source_Analysis_Job_Handler(source_local_opener(static fn(): Free_Library_Source_Roots_Reader => $roots), $registry, $store, $enqueue, $clock(), static fn(): int => 2, 1))->handle(array('command' => $command()));
analysis_handler_assert(1 === count($store->rows) && 1 === count($jobs), 'A slice over its memory budget must pass one file and enqueue the next.');

// A retry after a failed enqueue goes on from the cursor without repeating work.
$store = $make_store($files);
foreach (array(
    static fn(array $next): array => array('state' => 'unavailable', 'reason_code' => 'transient_failure'),
    static function (array $next): array { throw new RuntimeException('unavailable'); },
) as $refusing) {
    $result = $run($make($store, $clock(20.0), $refusing), $command());
    analysis_handler_assert('retry' === $result['outcome'], 'A failed enqueue must be a retry.');
}
$result = $run($make($store), $command());
analysis_handler_assert('complete' === $result['outcome'] && 5 === count($store->rows) && 5 === count(preg_grep('/^finish:/', $store->log)), 'The retried job must analyse only what still waits.');

// A next job that cannot be enqueued is a retry, also once nothing is left to analyse.
foreach (array(
    static fn(array $next): array => array('state' => 'unavailable', 'reason_code' => 'transient_failure'),
    static function (array $next): array { throw new RuntimeException('unavailable'); },
) as $refusing) {
    analysis_handler_assert('retry' === $run($make($store, null, $refusing), $command())['outcome'], 'A failed reconciliation enqueue must be a retry.');
}

// A folder-limited source never opens a file outside its folder.
$limited = new Analysis_Test_Registry();
$limited->configuration = array('mount_alias' => 'library', 'folder' => 'books');
$store = $make_store(array('books/in.txt' => 'in', 'elsewhere/out.txt' => 'out'));
$run($make($store, null, null, $limited), $command());
analysis_handler_assert('analysed' === $store->rows[1]['state'] && array('failed', 'read_failed', null) === array($store->rows[2]['state'], $store->rows[2]['reason_code'], $store->rows[2]['full_hash']), 'Only files inside the source folder may be read.');

// A source that is gone, disabled or of a newer generation ends the chain.
foreach (array('gone' => true, 'enabled' => false, 'generation' => 2) as $property => $value) {
    $sources = new Analysis_Test_Registry();
    $sources->{$property} = $value;
    $store = $make_store(array('books/a.txt' => 'a'));
    $result = $run($make($store, null, null, $sources), $command());
    analysis_handler_assert('fail' === $result['outcome'] && array() === $store->log && array() === $jobs, "A source with {$property} changed must end the chain without reading.");
}
$store = $make_store(array('books/a.txt' => 'a'));
$store->superseded = 'superseded';
analysis_handler_assert('fail' === $run($make($store), $command())['outcome'], 'A superseded scan must end the chain.');

// A root or folder that cannot be reached, or an unreadable registry, is a retry that records nothing.
$broken = new Analysis_Test_Registry();
$broken->broken = true;
$away = new Analysis_Test_Registry();
$away->configuration = array('mount_alias' => 'library', 'folder' => 'not-there');
$away_roots = new Free_Library_Source_Roots_Reader(array('library' => $temp . '/not-mounted'), array());
foreach (array(
    'registry' => array($broken, null),
    'folder' => array($away, null),
    'root' => array(null, $away_roots),
    'roots' => array(null, new Free_Library_Source_Roots_Reader(array(), array())),
) as $label => $case) {
    $store = $make_store(array('books/a.txt' => 'a'));
    $result = $run($make($store, null, null, $case[0], $case[1]), $command());
    analysis_handler_assert('retry' === $result['outcome'] && array() === $store->log, "An unreachable {$label} must be a retry that records nothing.");
}

fwrite(STDOUT, "PASS: source analysis job handler contract\n");

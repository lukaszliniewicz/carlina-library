<?php
/**
 * Contract coverage for the source matching job handler.
 *
 * The grouper is real. The store is a double that keeps state and answers in
 * the shapes of the proposal store, and the matcher is a recording stand-in.
 */

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/fake-wordpress/');

$GLOBALS['matching_handler_options'] = array();
function get_option(string $name, mixed $fallback = false): mixed
{
    return array_key_exists($name, $GLOBALS['matching_handler_options']) ? $GLOBALS['matching_handler_options'][$name] : $fallback;
}

require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-source-matching-job-handler.php';

/**
 * Assert one matching-handler expectation.
 *
 * @param bool   $condition Candidate condition.
 * @param string $message   Failure description.
 * @return void
 */
function matching_handler_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

final class Matching_Test_Registry
{
    public int $generation = 1;
    public bool $enabled = true;
    public bool $gone = false;
    public bool $broken = false;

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
            // No root is configured for this alias: the job must not care.
            'source' => array('source_type' => 'local_mount', 'label' => 'Matching Test', 'enabled' => $this->enabled, 'configuration_generation' => $this->generation),
            'configuration' => array('mount_alias' => 'not_mounted'),
        );
    }
}

/** The proposal store's rules that the job relies on, in memory. */
final class Matching_Test_Store
{
    /** @var array<string,array<string,mixed>> Folders by fingerprint. */
    public array $folders = array();
    /** @var array<int,string> */
    public array $log = array();
    /** @var array<string,array<int,array{0:string,1:string}>> Answers to give instead, by operation, in turn. */
    public array $answers = array();

    public function add(int $first_object_id, array $names, array $folder = array()): string
    {
        $fingerprint = hash('sha256', 'folder-' . $first_object_id);
        $files = array();
        foreach ($names as $offset => $name) {
            $files[] = matching_handler_file($first_object_id + $offset, $name);
        }
        $this->folders[$fingerprint] = $folder + array('folder' => 'f' . $first_object_id, 'first_object_id' => $first_object_id, 'files' => $files, 'fixed_groups' => array(), 'linked_items' => array(), 'version' => 1, 'flagged' => true, 'works' => null);
        return $fingerprint;
    }

    private function answer(string $operation): ?array
    {
        if (empty($this->answers[$operation])) {
            return null;
        }
        $next = array_shift($this->answers[$operation]);
        return null === $next ? null : array('schema_version' => 1, 'state' => $next[0], 'reason_code' => $next[1]);
    }

    public function flag_stale_folders(array $request): array
    {
        matching_handler_assert(array('schema_version', 'scan_ref') === array_keys($request), 'flag_stale_folders takes exactly its keys.');
        $this->log[] = 'flag';
        return $this->answer('flag_stale_folders') ?? array('schema_version' => 1, 'state' => 'ok', 'reason_code' => 'accepted', 'folders' => 0);
    }

    public function folders_to_group(array $request): array
    {
        matching_handler_assert(array('schema_version', 'scan_ref', 'after_id', 'limit') === array_keys($request), 'folders_to_group takes exactly its keys.');
        $this->log[] = 'folders:' . $request['after_id'];
        $answer = $this->answer('folders_to_group');
        if (null !== $answer) {
            return $answer;
        }
        $folders = array();
        foreach ($this->folders as $fingerprint => $folder) {
            if ($folder['flagged'] && $folder['first_object_id'] > $request['after_id']) {
                $folders[] = array('folder_fingerprint' => $fingerprint, 'first_object_id' => $folder['first_object_id']);
            }
        }
        usort($folders, static fn(array $a, array $b): int => $a['first_object_id'] <=> $b['first_object_id']);
        return array('schema_version' => 1, 'state' => 'ok', 'reason_code' => 'accepted', 'folders' => array_slice($folders, 0, $request['limit']));
    }

    public function load_folder(array $request): array
    {
        matching_handler_assert(array('schema_version', 'scan_ref', 'folder_fingerprint') === array_keys($request), 'load_folder takes exactly its keys.');
        $folder = $this->folders[$request['folder_fingerprint']];
        $this->log[] = 'load:' . $folder['first_object_id'];
        return $this->answer('load_folder') ?? array('schema_version' => 1, 'state' => 'ok', 'reason_code' => 'accepted', 'folder' => $folder['folder'], 'token' => 'token-' . $folder['version'], 'files' => $folder['files'], 'fixed_groups' => $folder['fixed_groups'], 'linked_items' => $folder['linked_items']);
    }

    public function save_folder(array $request): array
    {
        matching_handler_assert(array('schema_version', 'scan_ref', 'folder_fingerprint', 'token', 'works') === array_keys($request), 'save_folder takes exactly its keys.');
        $folder = &$this->folders[$request['folder_fingerprint']];
        $this->log[] = 'save:' . $folder['first_object_id'];
        $answer = $this->answer('save_folder');
        if (null !== $answer) {
            if ('folder_changed' === $answer['reason_code']) {
                ++$folder['version'];
            }
            return $answer;
        }
        matching_handler_assert('token-' . $folder['version'] === $request['token'], 'A save must carry the token of the latest load.');
        $folder['flagged'] = false;
        $folder['works'] = $request['works'];
        return array('schema_version' => 1, 'state' => 'ok', 'reason_code' => 'accepted', 'counts' => array('created' => count($request['works']), 'updated' => 0, 'unchanged' => 0, 'superseded' => 0));
    }
}

/** Records each call and matches the titles it was told about. */
final class Matching_Test_Matcher
{
    /** @var array<int,int> Works per call. */
    public array $calls = array();
    /** @var array<int,?int> Owner of each call. */
    public array $owners = array();
    /** @var array<string,array<int,array<string,mixed>>> Matches by title. */
    public array $known = array();
    public string $failure = '';

    public function match(array $works, ?int $owner = null): ?array
    {
        $this->calls[] = count($works);
        $this->owners[] = $owner;
        if ('throw' === $this->failure) {
            throw new RuntimeException('unavailable');
        }
        if ('null' === $this->failure) {
            return null;
        }
        return array_map(fn(array $work): array => $this->known[$work['fields']['title']] ?? array(), $works);
    }
}

/** One file as load_folder lists it. */
function matching_handler_file(int $id, string $name, array $changes = array()): array
{
    $format = pathinfo($name, PATHINFO_EXTENSION);
    return $changes + array('object_id' => $id, 'object_uuid' => sprintf('00000000-0000-4000-8000-%012d', $id), 'name' => $name, 'state' => 'analysed', 'reason_code' => null, 'format' => $format, 'size_bytes' => 100, 'metadata' => null, 'duplicate_of' => null);
}

$source_uuid = '11111111-1111-4111-8111-111111111111';
$scan_ref = 'scan_v1_matching_0001';
$jobs = array();
$enqueue = static function (array $command) use (&$jobs): array {
    $jobs[] = $command;
    return array('state' => 'ok', 'reason_code' => 'accepted');
};
$clock = static function (float $step = 0.0): callable {
    $now = 0.0;
    return static function () use (&$now, $step): float {
        $value = $now;
        $now += $step;
        return $value;
    };
};
$command = static fn(?int $after = null, int $limit = 20): ?array => Free_Library_Source_Matching_Job_Handler::build_command($source_uuid, 1, $scan_ref, $after, $limit);
$run = static function (Matching_Test_Store $store, ?array $slice = null, ?Matching_Test_Matcher $matcher = null, ?callable $time = null, ?callable $queue = null, ?object $registry = null) use (&$jobs, $command, $enqueue, $clock): array {
    $jobs = array();
    $handler = new Free_Library_Source_Matching_Job_Handler($registry ?? new Matching_Test_Registry(), $store, $matcher ?? new Matching_Test_Matcher(), $queue ?? $enqueue, $time ?? $clock());
    return $handler->handle(array('command' => $slice ?? $command()));
};
$flagged = static fn(Matching_Test_Store $store): array => array_values(array_map(static fn(array $f): int => $f['first_object_id'], array_filter($store->folders, static fn(array $f): bool => $f['flagged'])));

// The command and the envelope.
matching_handler_assert('source_matching' === $command()['kind'] && null === $command()['payload']['cursor_id'] && 'object_7' === $command(7)['payload']['cursor_id'] && 5 === $command()['max_attempts'], 'The command must name the job and its cursor.');
matching_handler_assert($command(7)['idempotency_fingerprint'] !== $command(8)['idempotency_fingerprint'] && null === $command(0) && null === $command(null, 101), 'The fingerprint follows the cursor and invalid input builds nothing.');
$bad = $command(7);
$bad['payload']['cursor_id'] = 'object_x';
matching_handler_assert('fail' === $run(new Matching_Test_Store(), $bad)['outcome'], 'A cursor that names no object must be refused.');

// A page is loaded, matched with one call and saved, and then the next is asked.
$store = new Matching_Test_Store();
$store->add(10, array('Alpha.epub', 'Alpha.pdf'));
$store->add(20, array('Beta.pdf'));
$store->add(30, array('Gamma.pdf'));
$matcher = new Matching_Test_Matcher();
$matcher->known = array('Beta' => array(array('item_id' => 5, 'reason' => 'isbn')));
$result = $run($store, $command(null, 2), $matcher);
matching_handler_assert('complete' === $result['outcome'] && array() === $jobs && array() === $flagged($store), 'Every folder must be saved and the chain ended.');
matching_handler_assert(array('flag', 'folders:0', 'load:10', 'load:20', 'save:10', 'save:20', 'folders:20', 'load:30', 'save:30', 'folders:30') === $store->log, 'Pages must be loaded before they are saved, and the next page asked after the last first object.');
matching_handler_assert(array(2, 1) === $matcher->calls, 'Each page must be matched with one call.');

// The payload of a proposal.
$works = array_column($store->folders, 'works', 'first_object_id');
$alpha = $works[10][0];
matching_handler_assert(array('schema', 'folder', 'arrangement', 'item_id', 'item_type', 'fields', 'origins', 'file_title', 'files', 'metadata_files', 'cover', 'matches', 'duplicate_of', 'needs_check', 'kind') === array_keys($alpha), 'A work must be a whole payload without edits, with its kind.');
matching_handler_assert(array(1, 'f10', 'automatic', null, 'new_work', null, true) === array($alpha['schema'], $alpha['folder'], $alpha['arrangement'], $alpha['item_id'], $alpha['kind'], $alpha['duplicate_of'], $alpha['needs_check']), 'A title from the file name needs a check.');
matching_handler_assert(array(array('object_uuid', 'name', 'format', 'size_bytes', 'reason_code'), 'Alpha.epub') === array(array_keys($alpha['files'][0]), $alpha['files'][0]['name']), 'Each file must carry its name.');
matching_handler_assert('known_work' === $works[20][0]['kind'] && array(array('item_id' => 5, 'reason' => 'isbn')) === $works[20][0]['matches'] && array() === $works[30][0]['matches'], 'A matched work is a known work, and matches stay with their work.');

// Kinds, duplicates and what needs a check.
$good = array('title' => 'Known', 'authors' => array(array('name' => 'Ann Smith')), 'origins' => array('title' => 'epub', 'authors' => 'epub'));
$copy = static fn(int $id, ?int $item): array => array('object_uuid' => sprintf('00000000-0000-4000-9000-%012d', $id), 'item_id' => $item);
$one = static function (array $files, array $folder = array()) use ($run): array {
    $store = new Matching_Test_Store();
    $store->add(1, array(), array('files' => $files) + $folder);
    $matcher = new Matching_Test_Matcher();
    $matcher->known = array('Known' => array(array('item_id' => 5, 'reason' => 'title_author')), 'Perhaps' => array(array('item_id' => 6, 'reason' => 'title')));
    $run($store, null, $matcher);
    return array_values($store->folders)[0]['works'];
};
$work = $one(array(matching_handler_file(1, 'a.epub', array('metadata' => array('title' => 'Fresh') + $good))))[0];
matching_handler_assert('new_work' === $work['kind'] && false === $work['needs_check'], 'A work with a title and an author needs no check.');
$work = $one(array(matching_handler_file(1, 'a.epub', array('metadata' => array('title' => 'Perhaps') + $good))))[0];
matching_handler_assert('new_work' === $work['kind'] && true === $work['needs_check'] && 6 === $work['matches'][0]['item_id'], 'A title alone does not make a known work, but it asks for a look.');
$work = $one(array(matching_handler_file(1, 'a.epub', array('metadata' => array('title' => 'Fresh', 'origins' => array('title' => 'epub'))))))[0];
matching_handler_assert(true === $work['needs_check'], 'A work without an author needs a check.');
$work = $one(array(matching_handler_file(1, 'a.pdf', array('metadata' => $good, 'reason_code' => 'pdf_tools_unavailable'))))[0];
matching_handler_assert(true === $work['needs_check'], 'A file with a reason code needs a check.');
$work = $one(array(
    matching_handler_file(1, 'a.epub', array('metadata' => $good, 'duplicate_of' => $copy(7, null))),
    matching_handler_file(2, 'a.pdf', array('metadata' => $good, 'duplicate_of' => $copy(8, 44))),
))[0];
matching_handler_assert('duplicate_file' === $work['kind'] && $copy(8, 44) === $work['duplicate_of'], 'A work of nothing but copies is a duplicate, and names a linked copy.');
$work = $one(array(
    matching_handler_file(1, 'a.epub', array('metadata' => $good, 'duplicate_of' => $copy(7, 44))),
    matching_handler_file(2, 'a.pdf', array('metadata' => $good)),
))[0];
matching_handler_assert('known_work' === $work['kind'] && null === $work['duplicate_of'], 'One copy among new files makes no duplicate.');
$linked = array(matching_handler_file(1, 'a.epub', array('metadata' => $good)), matching_handler_file(2, 'a.pdf', array('metadata' => $good)));
$work = $one($linked, array('linked_items' => array($linked[0]['object_uuid'] => 9)))[0];
matching_handler_assert('new_version' === $work['kind'] && 9 === $work['item_id'], 'A new file beside a linked one is a new version, also when the catalogue matches.');
$loose = array(matching_handler_file(1, 'a.epub'), matching_handler_file(2, 'b.pdf'));
$work = $one($loose, array('fixed_groups' => array(array($loose[0]['object_uuid'], $loose[1]['object_uuid']))));
matching_handler_assert(1 === count($work) && 'manual' === $work[0]['arrangement'], 'A person\'s arrangement must reach the grouper.');

// What does not fit is the store's to leave out, as only it knows a person's edits.
$work = $one(array(matching_handler_file(1, 'a.epub', array('metadata' => array('description' => str_repeat('d', 70000), 'origins' => $good['origins'] + array('description' => 'epub')) + $good))))[0];
matching_handler_assert(70000 === strlen($work['fields']['description']), 'The job hands the payload over whole.');

// A folder with nothing new is saved all the same, so that old proposals are superseded.
$store = new Matching_Test_Store();
$store->add(1, array(), array('files' => array()));
$run($store);
matching_handler_assert(array() === array_values($store->folders)[0]['works'] && array() === $flagged($store), 'A folder without works must still be saved.');

// More works than one call takes are matched in parts.
$store = new Matching_Test_Store();
$names = array();
for ($index = 0; $index < 201; ++$index) {
    $names[] = "Book {$index}.pdf";
}
$store->add(1, $names);
$matcher = new Matching_Test_Matcher();
$run($store, null, $matcher);
matching_handler_assert(array(200, 1) === $matcher->calls && 201 === count(array_values($store->folders)[0]['works']), 'Works over 200 must be matched in a second call.');

// A folder that changed is loaded and grouped once more, then left flagged.
$make_two = static function (): Matching_Test_Store {
    $store = new Matching_Test_Store();
    $store->add(10, array('a.pdf'));
    $store->add(20, array('b.pdf'));
    return $store;
};
$store = $make_two();
$store->answers = array('save_folder' => array(array('conflict', 'folder_changed')));
$matcher = new Matching_Test_Matcher();
$result = $run($store, null, $matcher);
matching_handler_assert('complete' === $result['outcome'] && array() === $flagged($store) && array('flag', 'folders:0', 'load:10', 'load:20', 'save:10', 'save:20', 'load:10', 'save:10', 'folders:20') === $store->log && array(2, 1) === $matcher->calls, 'A changed folder must be loaded, matched and saved once more.');
$store = $make_two();
$store->answers = array('save_folder' => array(array('conflict', 'folder_changed'), null, array('conflict', 'folder_changed')));
$result = $run($store);
matching_handler_assert('complete' === $result['outcome'] && array(10) === $flagged($store) && 2 === count(preg_grep('/^load:10$/', $store->log)) && in_array('folders:20', $store->log, true), 'A folder that changes again stays flagged and the chain goes on behind it.');

// A folder whose grouping throws is skipped and stays flagged.
$store = $make_two();
$store->folders[array_key_first($store->folders)]['fixed_groups'] = array('not a group');
$store->add(30, array('c.pdf'));
$result = $run($store, $command(null, 1));
matching_handler_assert('complete' === $result['outcome'] && array(10) === $flagged($store) && !in_array('save:10', $store->log, true), 'A folder that cannot be grouped must be skipped without holding up the rest.');

// So is one the store refuses to load or save.
foreach (array('load_folder', 'save_folder') as $operation) {
    $store = $make_two();
    $store->answers = array($operation => array(array('failed', 'invalid_request')));
    $result = $run($store);
    matching_handler_assert('complete' === $result['outcome'] && array(10) === $flagged($store), "A folder that {$operation} refuses must be skipped.");
}

// Stale folders are looked for once, when the chain starts.
$store = $make_two();
$run($store, $command(5));
matching_handler_assert(!in_array('flag', $store->log, true), 'A later slice must not look for stale folders.');
foreach (array(array('unavailable', 'retry'), array('conflict', 'fail'), array('failed', 'fail')) as list($state, $outcome)) {
    $store = $make_two();
    $store->answers = array('flag_stale_folders' => array(array($state, 'transient_failure')));
    matching_handler_assert($outcome === $run($store)['outcome'] && array('flag') === $store->log, "Stale folders answered {$state} must end in {$outcome} before any folder.");
}

// A folder with files still to be analysed is passed over, once, and stays flagged.
foreach (array('load_folder', 'save_folder') as $operation) {
    $store = $make_two();
    $store->answers = array($operation => array(array('conflict', 'folder_waiting')));
    $result = $run($store);
    matching_handler_assert('complete' === $result['outcome'] && array(10) === $flagged($store) && 1 === count(preg_grep('/^load:10$/', $store->log)), "A waiting folder at {$operation} must be passed over.");
}

// An unavailable store is a retry; a superseded scan ends the chain.
foreach (array('folders_to_group', 'load_folder', 'save_folder') as $operation) {
    $store = $make_two();
    $store->answers = array($operation => array(array('unavailable', 'transient_failure')));
    $result = $run($store);
    matching_handler_assert('retry' === $result['outcome'] && array() === $jobs && $result['retry_delay_seconds'] >= 1, "An unavailable {$operation} must be a retry.");
    $store = $make_two();
    $store->answers = array($operation => array(array('conflict', 'superseded')));
    matching_handler_assert('fail' === $run($store)['outcome'] && array() === $jobs && array(10, 20) === $flagged($store), "A superseded scan at {$operation} must end the chain.");
}
$store = new class() {
    public function flag_stale_folders(array $request): array
    {
        return array('state' => 'ok', 'reason_code' => 'accepted', 'folders' => 0);
    }
    public function folders_to_group(array $request): array
    {
        throw new RuntimeException('unavailable');
    }
    public function load_folder(array $request): array
    {
        return array();
    }
    public function save_folder(array $request): array
    {
        return array();
    }
};
$handler = new Free_Library_Source_Matching_Job_Handler(new Matching_Test_Registry(), $store, new Matching_Test_Matcher(), $enqueue);
matching_handler_assert('retry' === $handler->handle(array('command' => $command()))['outcome'], 'A store that throws must be a retry.');

// A matcher that fails is a retry that saves nothing.
foreach (array('null', 'throw') as $failure) {
    $store = $make_two();
    $matcher = new Matching_Test_Matcher();
    $matcher->failure = $failure;
    matching_handler_assert('retry' === $run($store, null, $matcher)['outcome'] && array(10, 20) === $flagged($store), "A matcher that answers {$failure} must be a retry that saves nothing.");
}

// The time budget ends a slice after at least one page, and the chain visits every folder once.
$make_five = static function (): Matching_Test_Store {
    $store = new Matching_Test_Store();
    foreach (array(10, 20, 30, 40, 50) as $id) {
        $store->add($id, array('a.pdf'));
    }
    return $store;
};
$store = $make_five();
$slice = $command(null, 2);
$cursors = array();
for ($index = 0; $index < 10 && null !== $slice; ++$index) {
    matching_handler_assert('complete' === $run($store, $slice, null, $clock(20.0))['outcome'], 'A budget-ended slice must complete.');
    $slice = $jobs[0] ?? null;
    $cursors[] = $slice['payload']['cursor_id'] ?? null;
}
matching_handler_assert(array('object_20', 'object_40', 'object_50', null) === $cursors && array() === $flagged($store), 'Each slice over its time must pass one page and name its last folder.');
matching_handler_assert(5 === count(preg_grep('/^save:/', $store->log)), 'Every folder must be saved exactly once.');
$store = $make_five();
$run($store, $command(null, 1), null, $clock(5.0));
matching_handler_assert(array(40, 50) === $flagged($store) && 'object_30' === $jobs[0]['payload']['cursor_id'], 'The slice must stop when its fifteen seconds are used.');
$store = $make_five();
$jobs = array();
(new Free_Library_Source_Matching_Job_Handler(new Matching_Test_Registry(), $store, new Matching_Test_Matcher(), $enqueue, $clock(), static fn(): int => 2, 1))->handle(array('command' => $command(null, 2)));
matching_handler_assert(array(30, 40, 50) === $flagged($store) && 1 === count($jobs), 'A slice over its memory budget must pass one page and enqueue the next.');

// A failed enqueue is a retry.
foreach (array(
    static fn(array $next): array => array('state' => 'unavailable', 'reason_code' => 'transient_failure'),
    static function (array $next): array { throw new RuntimeException('unavailable'); },
) as $refusing) {
    matching_handler_assert('retry' === $run($make_five(), $command(null, 1), null, $clock(20.0), $refusing)['outcome'], 'A failed enqueue must be a retry.');
}

// A source that is gone, disabled or of a newer generation ends the chain; an unreadable one is tried again.
foreach (array('gone' => array(true, 'fail'), 'enabled' => array(false, 'fail'), 'generation' => array(2, 'fail'), 'broken' => array(true, 'retry')) as $property => list($value, $outcome)) {
    $registry = new Matching_Test_Registry();
    $registry->{$property} = $value;
    $store = $make_two();
    matching_handler_assert($outcome === $run($store, null, null, null, null, $registry)['outcome'] && array() === $store->log && array() === $jobs, "A source with {$property} must end in {$outcome} without asking the store.");
}

// The owner of the source is passed to the matcher only while books of one's own are kept.
$store = new Matching_Test_Store();
$store->add(10, array('Alpha.epub'));
$matcher = new Matching_Test_Matcher();
$run($store, null, $matcher);
matching_handler_assert(array(null) === $matcher->owners, 'Without own books the matcher is told nothing of an owner.');
$GLOBALS['matching_handler_options'] = array('free_library_own_works' => 'on');
$store = new Matching_Test_Store();
$store->add(10, array('Alpha.epub'));
$matcher = new Matching_Test_Matcher();
$run($store, null, $matcher);
matching_handler_assert(array(0) === $matcher->owners, 'With own books an everybody\'s source passes owner 0.');
$GLOBALS['matching_handler_options']['free_library_source_owners'] = array($source_uuid => 9);
$store = new Matching_Test_Store();
$store->add(10, array('Alpha.epub'));
$matcher = new Matching_Test_Matcher();
$run($store, null, $matcher);
matching_handler_assert(array(9) === $matcher->owners, 'With own books an owned source passes its owner.');
$GLOBALS['matching_handler_options'] = array('free_library_source_owners' => array($source_uuid => 9));
$store = new Matching_Test_Store();
$store->add(10, array('Alpha.epub'));
$matcher = new Matching_Test_Matcher();
$run($store, null, $matcher);
matching_handler_assert(array(null) === $matcher->owners, 'With own books switched off the source owner is not passed.');
$GLOBALS['matching_handler_options'] = array();

fwrite(STDOUT, "PASS: source matching job handler contract\n");

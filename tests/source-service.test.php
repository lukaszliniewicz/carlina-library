<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/fake-wordpress/');

require_once __DIR__ . '/fixtures/source-service-fakes.php';

function source_service_assert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function get_transient(string $key): mixed {
    return false;
}

$GLOBALS['source_service_options'] = array();
$GLOBALS['source_service_users']   = array(7 => (object) array('ID' => 7, 'display_name' => 'Administrator'), 6 => (object) array('ID' => 6, 'display_name' => 'Contributor'), 5 => (object) array('ID' => 5, 'display_name' => 'Reader'));
function get_option(string $name, mixed $fallback = false): mixed {
    return array_key_exists($name, $GLOBALS['source_service_options']) ? $GLOBALS['source_service_options'][$name] : $fallback;
}
function update_option(string $name, mixed $value, mixed $autoload = null): bool {
    if (($GLOBALS['source_service_option_refuse'] ?? false) && 'free_library_source_owners' === $name) {
        return false;
    }
    $GLOBALS['source_service_options'][$name] = $value;
    return true;
}
function delete_option(string $name): bool {
    unset($GLOBALS['source_service_options'][$name]);
    return true;
}
function get_userdata(int $user): object|false {
    return $GLOBALS['source_service_users'][$user] ?? false;
}
function is_multisite(): bool {
    return false;
}
function wp_json_encode(mixed $value): string|false {
    return json_encode($value);
}
function wp_delete_file(string $path): void {
    is_file($path) && unlink($path);
}
function user_can(int $user, string $capability): bool {
    if (isset($GLOBALS['source_service_caps'][$user])) {
        return in_array($capability, $GLOBALS['source_service_caps'][$user], true);
    }
    return 7 === $user && in_array($capability, array('manage_options', 'free_library_manage_sources', 'edit_posts', 'edit_others_posts'), true);
}
$GLOBALS['source_service_caps'] = array(6 => array('edit_posts'));

function source_service_remove_tree(string $path): void {
    if (is_dir($path) && !is_link($path)) {
        chmod($path, 0700);
        foreach (array_diff(scandir($path), array('.', '..')) as $item) {
            source_service_remove_tree($path . '/' . $item);
        }
        rmdir($path);
    } else {
        unlink($path);
    }
}

$temp = sys_get_temp_dir() . '/free-library-source-service-' . bin2hex(random_bytes(8));
$root = $temp . '/root';
$make = static function (string ...$folders) use ($root): void {
    foreach ($folders as $folder) {
        source_service_assert(mkdir($root . '/' . $folder, 0700, true), 'A fixture folder must be created: ' . $folder);
    }
};
mkdir($temp, 0700);
mkdir($temp . '/outside', 0700);
$make('Books/shelf', 'Books 2', 'books 10', 'Music', 'Cloud/files', 'Many', 'Quo"te\'s', "line\nbreak", "bad\xff", 'closed', 'alpha/only-files', 'Holder/inner/deeper');
file_put_contents($root . '/Cloud/.ncdata', '');
file_put_contents($root . '/a-file.epub', '');
file_put_contents($root . '/alpha/only-files/book.epub', '');
symlink($temp . '/outside', $root . '/out');
symlink($root . '/Books', $root . '/inside-link');
for ($i = 1; $i <= 501; ++$i) {
    mkdir($root . '/Many/' . $i, 0700);
}
chmod($root . '/closed', 0000);

$roots = new Free_Library_Source_Roots_Reader(
    array('library' => $root, 'marked' => $root . '/Cloud', 'gone' => $temp . '/gone', '/srv/oops' => 'books'),
    array('abspath' => ABSPATH)
);
$lock = new Source_Fake_Lock();
$registry = new Source_Fake_Registry();
$scans = new Source_Fake_Scan_Store();
$jobs = new Source_Fake_Job_Store();
$analysis = new Source_Fake_Analysis_Store();
$proposals = new Source_Fake_Proposal_Store();
$lost = new Source_Fake_Reconciliation_Store();
$wakes = 0;
$ports = array(
    'roots_reader' => $roots,
    'source_registry' => $registry,
    'scan_store' => $scans,
    'job_store' => $jobs,
    'analysis_store' => $analysis,
    'proposal_store' => $proposals,
    'reconciliation_store' => $lost,
    'lock' => $lock,
    'wake' => static function () use (&$wakes): void {
        ++$wakes;
    },
    'sleeper' => static function (): void {},
    // 7 is an administrator, 6 looks after sources.
    'may' => static fn(int $actor, bool $administrator): bool => 7 === $actor || (6 === $actor && !$administrator),
);
$service = new Free_Library_Source_Service($ports);

// Roots: aliases and reasons only, and nothing path-shaped as an alias.
$listed = $service->roots();
source_service_assert(array(array('alias' => 'library', 'ready' => true)) === $listed['roots'], 'Accepted roots must be listed with their readiness.');
source_service_assert(array(array('alias' => 'marked', 'reason' => 'nextcloud_data_directory'), array('alias' => 'gone', 'reason' => 'root_unavailable'), array('alias' => '', 'reason' => 'invalid_alias')) === $listed['refused'], 'Refused roots must carry the reader reasons and no path.');

// add(): refusals.
$code = static fn(array $result): string => $result['code'] ?? $result['state'];
source_service_assert('invalid_request' === $code($service->add(7, 'library', 'Books', ' Books ')), 'An untrimmed label must be refused.');
source_service_assert('invalid_request' === $code($service->add(0, 'library', 'Books', 'Books')), 'An absent actor must be refused.');
source_service_assert('root_refused' === $code($service->add(7, 'marked', null, 'x')), 'A refused root must be refused.');
source_service_assert('root_unknown' === $code($service->add(7, 'other', null, 'x')), 'An unknown root must be refused.');
source_service_assert('folder_unresolved' === $code($service->add(7, 'library', 'out', 'x')), 'A link out of the root must be refused.');
source_service_assert('nextcloud_data' === $code($service->add(7, 'library', 'Cloud/files', 'x')), 'Nextcloud data must be refused.');
$lock->refuse = true;
source_service_assert('busy' === $code($service->add(7, 'library', 'Books', 'Books')) && array() === $registry->sources, 'Without the lock nothing may be added.');
$lock->refuse = false;

// Two adds at once: the second waits, then finds the first.
$run_two = static function (string $point, callable $first, callable $second): array {
    $GLOBALS['source_fake_yield_at'] = $point;
    $a = new Fiber($first);
    $b = new Fiber($second);
    $a->start();
    $b->start();
    source_service_assert($a->isSuspended() && !$b->isTerminated(), 'The second caller must wait while the first holds the lock.');
    $a->resume();
    $b->isSuspended() && $b->resume();
    return array($a->getReturn(), $b->getReturn());
};
[$first, $second] = $run_two(
    'create',
    static fn(): array => $service->add(7, 'library', 'Holder/inner', 'Inner books'),
    static fn(): array => $service->add(7, 'library', 'Holder', 'Holder')
);
source_service_assert('ok' === $first['state'] && 'overlap' === $code($second) && $first['source_id'] === $second['source_id'] && 'Inner books' === $second['label'] && 1 === count($registry->sources), 'The second of two adds must find the first.');
source_service_assert(!$lock->held, 'The lock must be released.');
$inner = $first['source_id'];

// folders(): what is listed, in which order and why something is blocked.
$level = $service->folders('library');
source_service_assert('ok' === $level['state'] && 'library' === $level['alias'] && null === $level['folder'] && null === $level['parent'] && false === $level['more'], 'The root level must describe itself.');
source_service_assert(array('alpha', 'Books', 'Books 2', 'books 10', 'Cloud', 'Holder', 'Many', 'Music', 'Quo"te\'s') === array_column($level['folders'], 'name'), 'Folders must be natural order, no case, without links, unreadable folders or unusable names: ' . json_encode(array_column($level['folders'], 'name')));
source_service_assert(array('reason' => 'contains_source', 'label' => 'Inner books') === $level['blocked'], 'The root holds a source.');
$by_name = array_column($level['folders'], null, 'name');
source_service_assert(true === $by_name['Books']['has_children'] && false === $by_name['Music']['has_children'] && true === $by_name['Holder']['has_children'] && null === $by_name['Music']['blocked'], 'has_children must say whether there is a subfolder.');
source_service_assert(array('reason' => 'contains_source', 'label' => 'Inner books') === $by_name['Holder']['blocked'], 'A folder above a source is blocked.');
source_service_assert(array('reason' => 'nextcloud_data', 'label' => null) === $by_name['Cloud']['blocked'], 'A Nextcloud data directory is blocked.');
$cloud = $service->folders('library', 'Cloud');
source_service_assert(false === $by_name['Cloud']['has_children'] && array() === $cloud['folders'] && 'nextcloud_data' === $cloud['blocked']['reason'], 'And nothing in it is listed.');
$holder = $service->folders('library', 'Holder');
source_service_assert('Holder' === $holder['folder'] && null === $holder['parent'] && array('reason' => 'is_source', 'label' => 'Inner books') === $holder['folders'][0]['blocked'] && 'Holder/inner' === $holder['folders'][0]['folder'], 'The source folder itself is blocked as a source.');
$below = $service->folders('library', 'Holder/inner');
source_service_assert('Holder' === $below['parent'] && 'is_source' === $below['blocked']['reason'] && array('reason' => 'inside_source', 'label' => 'Inner books') === $below['folders'][0]['blocked'], 'A folder below a source is inside it.');
$many = $service->folders('library', 'Many');
source_service_assert(500 === count($many['folders']) && true === $many['more'] && '1' === $many['folders'][0]['name'] && '2' === $many['folders'][1]['name'] && '500' === $many['folders'][499]['name'], '501 folders must give 500 and say there are more.');
source_service_assert(false === $service->folders('library', 'alpha')['folders'][0]['has_children'], 'Files are not subfolders.');
source_service_assert('folder_unresolved' === $code($service->folders('library', 'out')) && 'folder_unresolved' === $code($service->folders('library', 'closed')) && 'invalid_request' === $code($service->folders('library', '../outside')), 'Listing goes through the allowlist.');
$registry->broken = true;
source_service_assert('sources_unreadable' === $code($service->folders('library')) && 'sources_unreadable' === $code($service->add(7, 'library', 'Music', 'Music')), 'Unreadable sources rule nothing out.');
$registry->broken = false;
$registry->unreadable = $inner;
source_service_assert('sources_unreadable' === $code($service->folders('library')) && 'sources_unreadable' === $code($service->add(7, 'library', 'Music', 'Music')) && 1 === count($registry->sources), 'One source that cannot be read rules nothing out.');
$registry->unreadable = '';
source_service_assert(false === strpos((string) json_encode(array($listed, $level, $second)), $temp), 'No answer may carry a server path.');

// Two scans at once: the second waits, then joins the first.
[$first, $second] = $run_two(
    'create_session',
    static fn(): array => $service->scan(7, $inner),
    static fn(): array => $service->scan(7, $inner)
);
source_service_assert('ok' === $first['state'] && $first === $second && 1 === count($scans->sessions) && 1 === count($jobs->enqueued), 'The second of two scans must join the first.');
$lock->refuse = true;
source_service_assert('busy' === $code($service->scan(7, $inner)), 'Without the lock nothing may be scanned.');
$lock->refuse = false;
source_service_assert('not_found' === $code($service->scan(7, '123e4567-e89b-42d3-a456-999999999999')), 'An unknown source must be said to be unknown.');

// The entry and its activity.
$activity = static function () use ($service, $inner): array {
    return $service->source($inner)['source']['activity'];
};
$is = static fn(string $state, ?int $found = null, ?string $reason = null): array => array('state' => $state, 'found' => $found, 'reason' => $reason);
$scans->sessions[0]['lifecycle_state'] = 'active';
$scans->sessions[0]['counts']['observed_count'] = 1240;
source_service_assert($is('scanning', 1240) === $activity(), 'An open scan with a job is scanning.');
$jobs->pending = array();
source_service_assert($is('failed', null, 'stalled') === $activity(), 'An open scan without a job is stalled.');
$joined = $service->scan(7, $inner);
source_service_assert('failed' === $scans->sessions[0]['lifecycle_state'] && $joined['scan_ref'] === $scans->sessions[1]['scan_ref'], 'scan must start a stalled source again.');

$jobs->pending = array();
$scans->sessions = array();
source_service_assert($is('never_scanned') === $activity(), 'No session is never scanned.');
$scans->add($inner, 'completed', array('examined_count' => 2649, 'observed_count' => 2593, 'finding_count' => 56));
$entry = $service->source($inner)['source'];
source_service_assert(
    array('source_id', 'label', 'owner', 'kind', 'place', 'enabled', 'reachable', 'answer', 'service', 'lookups', 'activity', 'last_scan', 'files', 'proposals', 'links', 'import', 'upload', 'every', 'next_scan', 'copying') === array_keys($entry)
    && null === $entry['owner']
    && null === $entry['copying']
    && null === $entry['import']
    && null === $entry['upload']
    && 'local_mount' === $entry['kind'] && 'ready' === $entry['answer'] && null === $entry['service'] && array('alias' => 'library', 'folder' => 'Holder/inner') === $entry['place'] && true === $entry['reachable']
    && array('scan_ref' => $scans->sessions[0]['scan_ref'], 'finished_at' => '2026-12-22T06:15:00Z', 'files' => 2593, 'problems' => 56) === $entry['last_scan'] && $is('idle') === $entry['activity'],
    'The entry must hold what the screen needs: ' . json_encode($entry)
);
source_service_assert(array($entry) === $service->sources()['sources'], 'sources() lists the same entry.');
$kept = $scans->sessions;
for ($i = 0; $i < 12; ++$i) {
    $scans->add($inner, 'failed');
}
source_service_assert($entry['last_scan'] === $service->source($inner)['source']['last_scan'], 'The last scan that ended is found behind a dozen that failed.');
$scans->sessions = $kept;
$analysis->counts[$inner] = array('waiting' => 5, 'analysed' => 1, 'unsupported' => 0, 'failed' => 0);
source_service_assert($is('failed', null, 'stalled') === $activity(), 'Waiting files without a job are stalled.');
$analysis->once = $analysis->counts;
$left = $analysis->counts[$inner];
$analysis->counts[$inner]['waiting'] = 0;
source_service_assert($is('idle') === $activity(), 'Files that were read while the state was put together are not stalled.');
$analysis->counts[$inner] = $left;
$jobs->pending['source_analysis|' . $inner] = true;
source_service_assert($is('analysing') === $activity(), 'Waiting files with a job are being analysed.');
$jobs->pending = array('source_discovery|' . $inner => true);
source_service_assert($is('analysing') === $activity(), 'A completed scan whose job is still to hand over is analysing.');
$analysis->counts[$inner] = array('waiting' => 0, 'analysed' => 6, 'unsupported' => 0, 'failed' => 0);
$proposals->counts[$inner] = array('new_work' => 2, 'folders_waiting' => 1);
$jobs->pending = array('source_matching|' . $inner => true);
source_service_assert($is('grouping') === $activity(), 'Folders that wait with a job are being grouped.');
source_service_assert(2 === $service->source($inner)['source']['proposals']['new_work'], 'The entry counts what waits for review.');
$proposals->counts[$inner]['folders_waiting'] = 0;
source_service_assert($is('idle') === $activity(), 'Nothing left to group is idle.');
$jobs->pending = array('source_reconciliation|' . $inner => true);
source_service_assert($is('grouping') === $activity(), 'Unless reconciliation is still at the links of files it has marked.');
$jobs->pending = array();
$scans->add($inner, 'failed');
source_service_assert($is('failed', null, 'scan_stopped') === $activity() && null !== $service->source($inner)['source']['last_scan'], 'A scan that did not finish is said so, and the last finished one stays.');
rename($root . '/Holder/inner', $root . '/Holder/away');
source_service_assert(false === $service->source($inner)['source']['reachable'] && 'unreachable' === $service->source($inner)['source']['answer'], 'A folder that has gone is not reachable.');
rename($root . '/Holder/away', $root . '/Holder/inner');

// Accepted works without a draft yet.
$kept = array($scans->sessions, $proposals->counts[$inner]);
$scans->sessions = array();
$scans->add($inner, 'completed');
$proposals->counts[$inner] = array('accepted' => 3, 'applied' => 2);
$jobs->pending = array('source_apply|' . $inner => true);
source_service_assert($is('creating', 3) === $activity(), 'Accepted works with a job are being created, and found counts what is left.');
source_service_assert(array(3, 2) === array($service->source($inner)['source']['proposals']['accepted'], $service->source($inner)['source']['proposals']['applied']), 'The entry counts accepted and added works.');
$jobs->pending = array();
source_service_assert($is('failed', null, 'stalled') === $activity(), 'Accepted works without a job are stalled.');
$proposals->counts[$inner] = array('accepted' => 0, 'applied' => 2, 'withdrawing' => 2);
source_service_assert($is('failed', null, 'stalled') === $activity(), 'So are works to be taken back.');
$registry->sources[$inner]['source']['enabled'] = false;
source_service_assert($is('failed', null, 'stalled') === $activity(), 'Pausing does not hide that they wait.');
$registry->sources[$inner]['source']['enabled'] = true;
$jobs->pending = array('source_apply|' . $inner => true);
source_service_assert($is('taking_back', 2) === $activity(), 'With a job they are being taken back.');
$jobs->pending = array();
$proposals->counts[$inner] = array('accepted' => 3, 'applied' => 2);
$queued = static function () use ($jobs, $inner): int {
    return count(array_filter($jobs->enqueued, static fn(array $command): bool => 'source_apply' === $command['kind'] && $inner === $command['source_id']));
};
$before = $queued();
source_service_assert('ok' === $service->scan(7, $inner)['state'] && $before + 1 === $queued(), 'A scan queues the job of accepted works again.');
$service->pause(7, $inner);
source_service_assert($before + 2 === $queued(), 'So does a pause, whose new generation sets the waiting job aside.');
$service->resume(7, $inner);
$last = $jobs->enqueued[count($jobs->enqueued) - 1];
source_service_assert($before + 3 === $queued() && $registry->sources[$inner]['source']['configuration_generation'] === $last['source_configuration_generation'], 'And a resume, for the generation the source now has.');
source_service_assert('ok' === $service->queue_apply($inner)['state'] && 'ok' === $service->queue_apply($inner)['state'] && $jobs->enqueued[count($jobs->enqueued) - 1]['idempotency_fingerprint'] !== $jobs->enqueued[count($jobs->enqueued) - 2]['idempotency_fingerprint'], 'Each command is a new job, so one that has ended does not stand in its way.');
source_service_assert('not_found' === $code($service->queue_apply('123e4567-e89b-42d3-a456-999999999999')), 'An unknown source has no job.');
list($scans->sessions, $proposals->counts[$inner]) = $kept;
$jobs->pending = array();

// pause and resume.
$scans->add($inner, 'active');
$paused = $service->pause(7, $inner);
source_service_assert('ok' === $paused['state'] && 1 === count($paused['ended']) && false === $registry->sources[$inner]['source']['enabled'] && array('action' => 'preserve') === $registry->updates[2]['configuration_change'], 'pause disables the source and ends its open scan.');
source_service_assert($is('idle') === $activity(), 'A paused source is not at fault.');
source_service_assert('disabled' === $code($service->scan(7, $inner)), 'A paused source is not scanned.');
source_service_assert('ok' === $service->resume(7, $inner)['state'] && true === $registry->sources[$inner]['source']['enabled'] && 'ok' === $service->resume(7, $inner)['state'] && 4 === count($registry->updates), 'resume enables it once.');
source_service_assert('ok' === $service->scan(7, $inner)['state'], 'A resumed source is scanned again.');
source_service_assert(1 === count($service->cancel(7, $inner)['ended']) && array() === $service->cancel(7, $inner)['ended'], 'cancel ends what is open.');

// Whoever is not allowed is refused by the service itself, before it reads or changes anything.
foreach (array('scan', 'cancel', 'pause', 'resume') as $action) {
    source_service_assert('forbidden' === $code($service->$action(5, $inner)), "A reader may not {$action}.");
    source_service_assert('ok' === $service->$action(6, $inner)['state'], "Someone who looks after sources may {$action}.");
}
source_service_assert('forbidden' === $code($service->add(6, 'library', 'Music', 'Music')) && 'forbidden' === $code($service->add(5, 'library', 'Music', 'Music')), 'Only an administrator adds a folder.');

// A pause and what it ends are one change: a scan cannot start between the two.
$scans->add($inner, 'active');
$lock->refuse = true;
source_service_assert('busy' === $code($service->pause(7, $inner)) && true === $registry->sources[$inner]['source']['enabled'], 'A pause waits for the lock.');
source_service_assert('busy' === $code($service->resume(7, $inner)), 'A resume waits for the lock.');
$lock->refuse = false;
source_service_assert(1 === count($service->cancel(7, $inner)['ended']), 'The scan was left alone.');

// What a scan left: counted on the entry, grouping while a job looks, and confirmed by a person.
$jobs->pending = array();
$scans->sessions = array();
$seen_scan = $scans->add($inner, 'completed', array('observed_count' => 3))['scan_ref'];
$lost->links[$inner] = array('gone' => 2, 'changed' => 1, 'unseen' => 4);
$entry = $service->source($inner)['source'];
source_service_assert(array('gone' => 2, 'changed' => 1, 'unseen' => 4) === $entry['links'] && $seen_scan === $entry['last_scan']['scan_ref'] && 'idle' === $entry['activity']['state'], 'Files that wait for a person neither stall a source nor hide: ' . json_encode($entry));
source_service_assert($entry['links'] === $service->status($inner)['links'], 'The status counts them too.');
$lost->unlinked = 3;
source_service_assert(3 === $service->sources()['without_source'], 'The list says how many items have a file whose source was removed.');
$lost->unlinked = -1;
source_service_assert('link_store_unavailable' === $code($service->sources()), 'A number that cannot be read is no number.');
$lost->unlinked = 0;
$jobs->pending = array('source_reconciliation|' . $inner => true);
$entry = $service->source($inner)['source'];
source_service_assert(0 === $entry['links']['unseen'] && 2 === $entry['links']['gone'] && $is('grouping') === $entry['activity'], 'While reconciliation waits, nothing is asked of anybody.');
$jobs->pending = array('source_discovery|' . $inner => true);
source_service_assert(0 === $service->source($inner)['source']['links']['unseen'], 'Nor while a scan waits.');
$jobs->pending = array();
$jobs->enqueued = array();
source_service_assert('forbidden' === $code($service->confirm_absent(5, $inner, $seen_scan)) && 'scan_changed' === $code($service->confirm_absent(6, $inner, 'scan_v1_fake_older_one')) && array() === $jobs->enqueued, 'Only a source manager confirms, and only the newest completed scan.');
$open = $scans->add($inner, 'active')['scan_ref'];
source_service_assert('scanning' === $code($service->confirm_absent(6, $inner, $seen_scan)), 'Nothing is confirmed during a scan.');
$service->cancel(6, $inner);
$service->pause(6, $inner);
source_service_assert('disabled' === $code($service->confirm_absent(6, $inner, $seen_scan)), 'A paused source is not looked at.');
$service->resume(6, $inner);
$jobs->enqueued = array();
source_service_assert('ok' === $service->confirm_absent(6, $inner, $seen_scan)['state'] && 1 === count($jobs->enqueued) && 'source_reconciliation' === $jobs->enqueued[0]['kind'] && 'user_6' === $jobs->enqueued[0]['payload']['confirmed_by'] && $seen_scan === $jobs->enqueued[0]['payload']['scan_id'], 'A confirmation queues a reconciliation in the name of who confirmed.');

// Setup.
$status = 'not_applied';
$armed = 0;
$setup = new Free_Library_Source_Service(array(
    'schema_verify' => static fn(): array => array('verified' => false),
    'schema_preflight' => static function () use (&$status): array {
        return array('status' => $status);
    },
    'schema_apply' => static function (bool $confirmed) use (&$status): array {
        source_service_assert(true === $confirmed, 'apply is confirmed.');
        return array('status' => $status);
    },
    'arm_worker' => static function () use (&$armed): void {
        ++$armed;
    },
    'may' => $ports['may'],
));
foreach (array('not_applied' => 'needs_setup', 'upgrade_available' => 'needs_upgrade', 'repair_required' => 'unavailable', 'unavailable' => 'unavailable') as $preflight => $expected) {
    $status = $preflight;
    source_service_assert($expected === $setup->setup()['setup'], 'setup state for ' . $preflight);
}
$status = 'lock_busy';
source_service_assert('busy' === $code($setup->apply_setup(7)) && 0 === $armed, 'A busy migration is busy.');
$status = 'repair_required';
source_service_assert('setup_failed' === $code($setup->apply_setup(7)) && 0 === $armed, 'A failed migration books nothing.');
$status = 'applied';
source_service_assert('forbidden' === $code($setup->apply_setup(6)) && 0 === $armed, 'Only an administrator sets up the tables.');
source_service_assert('ok' === $setup->apply_setup(7)['state'] && 1 === $armed, 'An applied migration books one worker pass.');

// The production lock is taken by name, for this site, and released.
$GLOBALS['wpdb'] = new class() {
    public string $prefix = 'wp_';
    public array $queries = array();
    public string $answer = '1';
    public function prepare(string $sql, ...$args): string {
        return vsprintf(str_replace('%s', "'%s'", $sql), $args);
    }
    public function get_var(string $sql): string {
        $this->queries[] = $sql;
        return $this->answer;
    }
};
// The switch for online lookups, and the job that turning it on starts.
$switches = new Source_Fake_Lookup_Store();
$looking = new Free_Library_Source_Service($ports + array('lookup_store' => $switches));
$scans->sessions = array();
$jobs->enqueued = array();
source_service_assert(false === $looking->source($inner)['source']['lookups'], 'Off until somebody turns it on.');
source_service_assert('forbidden' === $code($looking->set_lookups(5, $inner, true)) && 'invalid_request' === $code($looking->set_lookups(6, 'x', true)) && array() === $switches->on, 'Only a source manager turns the switch.');
source_service_assert('ok' === $looking->set_lookups(6, $inner, true)['state'] && true === $looking->source($inner)['source']['lookups'] && array() === $jobs->enqueued, 'Without a finished scan nothing is started.');
$done = $scans->add($inner, 'completed')['scan_ref'];
source_service_assert('ok' === $looking->set_lookups(6, $inner, true)['state'] && 1 === count($jobs->enqueued) && 'source_enrichment' === $jobs->enqueued[0]['kind'] && $done === $jobs->enqueued[0]['payload']['scan_id'], 'With one, the waiting works are looked up.');
$jobs->enqueued = array();
source_service_assert('ok' === $looking->set_lookups(6, $inner, false)['state'] && false === $looking->source($inner)['source']['lookups'] && array() === $jobs->enqueued, 'Off starts nothing.');
$scans->add($inner, 'active');
source_service_assert('ok' === $looking->set_lookups(6, $inner, true)['state'] && array() === $jobs->enqueued, 'A scan in progress starts the lookups when it ends.');

// Timed scans: one recurring event per source, which is the setting.
$now = (int) strtotime('2026-12-22 06:00:00 UTC');
$ready = true;
$timed = new Free_Library_Source_Service(array(
    'clock' => static function () use (&$now): int {
        return $now;
    },
    'schema_verify' => static function () use (&$ready): array {
        return array('verified' => $ready);
    },
    'schema_preflight' => static fn(): array => array('status' => 'not_applied'),
    'lookup_store' => new Source_Fake_Lookup_Store(),
) + $ports);
$other = '123e4567-e89b-42d3-a456-999999999999';
$registry->sources[$other] = $registry->sources[$inner];
$event = static fn(string $id): ?array => Cron_Fake::find('free_library_scan_source', array($id));
$says = static function (string $id) use ($timed): array {
    $entry = $timed->source($id)['source'];
    return array($entry['every'], $entry['next_scan']);
};
$off = array('off', null);
source_service_assert($off === $says($inner), 'No event is off.');
foreach (array('', 'hourly', 'Daily', 'on') as $wrong) {
    source_service_assert('invalid_request' === $code($timed->set_schedule(6, $inner, $wrong)), 'Only off, daily or weekly: ' . $wrong);
}
source_service_assert('forbidden' === $code($timed->set_schedule(5, $inner, 'daily')) && 'invalid_request' === $code($timed->set_schedule(6, 'x', 'daily')) && 'not_found' === $code($timed->set_schedule(6, '123e4567-e89b-42d3-a456-888888888888', 'daily')) && array() === Cron_Fake::$events, 'Only a source manager sets it, for a source that is there.');
source_service_assert('ok' === $timed->set_schedule(6, $inner, 'daily')['state'] && 'ok' === $timed->set_schedule(6, $other, 'daily')['state'], 'A source manager switches it on.');
$first = $event($inner)['timestamp'];
$spread = $first - $now - 86400;
source_service_assert('daily' === $event($inner)['schedule'] && $spread >= 0 && $spread < 3600 && 0 === $spread % 60, 'The first run is one day away, at a minute within the hour after.');
source_service_assert($event($other)['timestamp'] !== $first, 'Two sources switched on together do not start together.');
source_service_assert(array('daily', gmdate('Y-m-d\\TH:i:s\\Z', $first)) === $says($inner), 'The entry says how often and when next.');
source_service_assert(array('daily', gmdate('Y-m-d\\TH:i:s\\Z', $first)) === array($timed->status($inner)['every'], $timed->status($inner)['next_scan']), 'So does the status.');
$now += 1000;
$timed->set_schedule(6, $inner, 'daily');
source_service_assert($first === $event($inner)['timestamp'] && 2 === count(Cron_Fake::$events), 'The same value again changes nothing.');
$timed->set_schedule(6, $inner, 'weekly');
source_service_assert('weekly' === $event($inner)['schedule'] && $now + 604800 + $spread === $event($inner)['timestamp'] && 2 === count(Cron_Fake::$events), 'A change starts anew, one week away.');
$now += 1000;
$timed->set_schedule(6, $inner, 'daily');
source_service_assert($now + 86400 + $spread === $event($inner)['timestamp'] && 2 === count(Cron_Fake::$events), 'So does the way back.');
source_service_assert('ok' === $timed->set_schedule(6, $inner, 'off')['state'] && null === $event($inner) && $off === $says($inner) && null !== $event($other), 'Off removes the event of this source only.');
wp_schedule_event($now + 60, 'hourly', 'free_library_scan_source', array($inner));
source_service_assert($off === $says($inner), 'An event with another recurrence reads as off.');
$timed->set_schedule(6, $inner, 'weekly');
source_service_assert('weekly' === $event($inner)['schedule'] && 2 === count(Cron_Fake::$events), 'And is replaced on the next change.');
$timed->set_schedule(6, $inner, 'off');
wp_schedule_event($now + 60, 'hourly', 'free_library_scan_source', array($inner));
$timed->set_schedule(6, $inner, 'off');
source_service_assert(null === $event($inner), 'Off removes such an event too.');
Cron_Fake::$refuse_add = true;
source_service_assert('update_failed' === $code($timed->set_schedule(6, $inner, 'daily')), 'An event that cannot be added is said.');
Cron_Fake::$refuse_add = false;
$before = $event($other);
Cron_Fake::$refuse_schedule = 'weekly';
source_service_assert('daily' === $before['schedule'] && 'update_failed' === $code($timed->set_schedule(6, $other, 'weekly')) && $before === $event($other), 'A change that fails leaves what was set before.');
Cron_Fake::$refuse_schedule = '';
Cron_Fake::$refuse_remove = true;
source_service_assert('update_failed' === $code($timed->set_schedule(6, $other, 'off')), 'So is one that cannot be removed.');
Cron_Fake::$refuse_remove = false;
$lock->refuse = true;
source_service_assert('busy' === $code($timed->set_schedule(6, $inner, 'daily')) && null === $event($inner), 'Without the lock nothing is changed.');
$lock->refuse = false;
$timed->pause(6, $inner);
source_service_assert('ok' === $timed->set_schedule(6, $inner, 'daily')['state'] && 'daily' === $says($inner)[0], 'A paused source may be set.');

// What the event does. The creator of the source is not asked for a right.
$scans->sessions = array();
$scans->created = array();
$jobs->pending = array();
$wakes = 0;
$timed->scan_on_schedule($inner);
source_service_assert(array() === $scans->sessions && null !== $event($inner), 'A paused source is left alone and keeps its event.');
$timed->resume(6, $inner);
$registry->sources[$inner]['created_by'] = 5;
$timed->scan_on_schedule($inner);
source_service_assert(1 === count($scans->sessions) && 5 === $scans->created[0]['actor'] && 1 === $wakes, 'The event starts a scan in the name of the creator of the source, and wakes the runner.');
$timed->scan_on_schedule($inner);
source_service_assert(1 === count($scans->sessions) && 2 === $wakes, 'An open scan is joined.');
$scans->sessions = array();
$jobs->pending = array();
$ready = false;
$timed->scan_on_schedule($inner);
$timed->scan_on_schedule($other);
source_service_assert(array() === $scans->sessions && 2 === count(Cron_Fake::$events), 'Without the tables nothing is done and nothing is removed.');
$ready = true;
$registry->down = $inner;
$timed->scan_on_schedule($inner);
source_service_assert(array() === $scans->sessions && null !== $event($inner), 'A source that cannot be read just now keeps its event.');
$registry->down = '';
unset($registry->sources[$other]);
$timed->scan_on_schedule($other);
source_service_assert(null === $event($other) && null !== $event($inner), 'A source that is gone loses its own event and no other.');
wp_schedule_event($now + 60, 'daily', 'free_library_scan_source', array('nonsense'));
$timed->scan_on_schedule('nonsense');
source_service_assert(null === $event('nonsense') && null !== $event($inner) && array() === $scans->sessions, 'So does an argument that names no source.');
Cron_Fake::$events = array();

$unlocked = $ports;
unset($unlocked['lock']);
(new Free_Library_Source_Service($unlocked))->add(7, 'library', 'Music', 'Music');
$queries = $GLOBALS['wpdb']->queries;
source_service_assert(2 === count($queries) && 1 === preg_match("/^SELECT GET_LOCK\('free_library_sources_[0-9a-f]{24}', 10\)$/", $queries[0]) && str_replace(array('GET_LOCK', ', 10'), array('RELEASE_LOCK', ''), $queries[0]) === $queries[1], 'The named lock must be taken for 10 seconds and released: ' . json_encode($queries));
$GLOBALS['wpdb']->answer = '0';
source_service_assert('busy' === $code((new Free_Library_Source_Service($unlocked))->add(7, 'library', 'alpha', 'Alpha')), 'A lock that is not obtained is busy.');

// Removing a source: counted, compared, marked, and the rest left to the job.
require_once dirname(__DIR__) . '/free-library/includes/core/interface-free-library-source-http-port.php';
require_once dirname(__DIR__) . '/free-library/includes/services/class-free-library-source-connections.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-webdav-configuration-handler.php';

$nextcloud = new class() implements Free_Library_Source_HTTP_Port {
    public array $asked = array();
    public string $status = 'ok';
    public function request(string $method, string $url, array $options = array()): array {
        $this->asked[] = $method . ' ' . $url;
        return array('state' => 'answered', 'status' => 200, 'headers' => array(), 'body' => json_encode(array('ocs' => array('meta' => array('status' => $this->status)))));
    }
};
$registry = new Source_Fake_Registry();
$scans = new Source_Fake_Scan_Store();
$jobs = new Source_Fake_Job_Store();
$removals = new Source_Fake_Removal_Store($registry);
$removing = new Free_Library_Source_Service(array(
    'source_registry' => $registry,
    'scan_store' => $scans,
    'job_store' => $jobs,
    'removal_store' => $removals,
    'lookup_store' => new Source_Fake_Lookup_Store(),
    'connections' => new Free_Library_Source_Connections(array('http' => $nextcloud)),
) + $ports);
$account = static function (string $label, string $login, ?string $password, string $kind = 'nextcloud') use ($registry): string {
    return $registry->create(array(
        'source_type' => 'webdav',
        'label' => $label,
        'enabled' => true,
        'actor' => 7,
        'configuration' => array('root' => "https://cloud.example/remote.php/dav/files/{$login}/", 'login' => $login, 'service' => $kind, 'folder' => $label),
        'credential' => null === $password ? null : array('plaintext' => $password),
    ))['source']['source_id'];
};
$books = $account('Books', 'ann', 'app-pass');
$papers = $account('Papers', 'ann', 'app-pass');
$scans->add($books, 'active');
wp_schedule_event(time() + 3600, 'daily', 'free_library_scan_source', array($books));

source_service_assert('forbidden' === $code($removing->remove(6, $books, 15)) && 'forbidden' === $code($removing->removal(6, $books)), 'Removing needs an administrator.');
source_service_assert(array('state' => 'ok') + $removals->counts === $removing->removal(7, $books), 'The numbers are those of the store.');
source_service_assert('invalid_request' === $code($removing->remove(7, $books)) && 'removal_changed' === $code($removing->remove(7, $books, 14)) && array() === $removals->marked, 'Without the number seen, or with another, nothing is marked.');
$removals->mark = 'failed';
source_service_assert('update_failed' === $code($removing->remove(7, $books, 15)) && null !== $event($books) && array() === $jobs->enqueued && isset($registry->credentials[$books]), 'A mark that fails changes nothing.');
$removals->mark = 'ok';
$removed = $removing->remove(7, $books, 15);
source_service_assert('ok' === $removed['state'] && null === $removed['app_password'] && array() === $nextcloud->asked, 'A password that another source uses is not withdrawn: ' . json_encode($removed));
source_service_assert(array(array($books, 7)) === $removals->marked && null === $event($books) && 'failed' === $scans->sessions[0]['lifecycle_state'], 'Marked, without timetable and open scan.');
source_service_assert(1 === count($jobs->enqueued) && 'source_removal' === $jobs->enqueued[0]['kind'] && null === $jobs->enqueued[0]['source_id'], 'The job is queued.');
source_service_assert(array('state' => 'removing', 'found' => null, 'reason' => null) === $removed['source']['activity'] && 'off' === $removed['source']['every'] && null === $removed['source']['next_scan'], 'The entry says that it is being removed: ' . json_encode($removed['source']));
foreach (array(
    $removing->scan(7, $books), $removing->cancel(7, $books), $removing->pause(7, $books), $removing->resume(7, $books),
    $removing->confirm_absent(7, $books, 'scan_v1_fake00000000'), $removing->set_lookups(7, $books, true), $removing->set_schedule(7, $books, 'daily'),
    $removing->reconnect(7, $books, str_repeat('0', 32)), $removing->queue_apply($books), $removing->removal(7, $books),
) as $refused) {
    source_service_assert('being_removed' === $code($refused), 'Every other action is refused: ' . json_encode($refused));
}
$jobs->pending = array();
$entry = $removing->source($books);
source_service_assert(array('state' => 'failed', 'found' => null, 'reason' => 'removal_stopped') === $entry['source']['activity'] && $books === $removing->sources()['sources'][0]['source_id'], 'Without a job the removal is said to have stopped, and the source is still listed.');
$again = $removing->remove(7, $books);
source_service_assert('ok' === $again['state'] && null === $again['app_password'] && 2 === count($jobs->enqueued) && 1 === count($removals->marked), 'Asked again, only the job is woken.');

$nextcloud->status = 'failure';
source_service_assert('left' === $removing->remove(7, $papers, 15)['app_password'], 'A Nextcloud that does not confirm is said.');
$nextcloud->status = 'ok';
$last = $account('Last', 'bo', 'other-pass');
source_service_assert('withdrawn' === $removing->remove(7, $last, 15)['app_password'] && 'DELETE https://cloud.example/ocs/v2.php/core/apppassword' === end($nextcloud->asked), 'The last one using it withdraws it.');
$asked = count($nextcloud->asked);
$plain = $account('Plain', 'cy', 'dav-pass', 'webdav');
source_service_assert(null === $removing->remove(7, $plain, 15)['app_password'] && $asked === count($nextcloud->asked), 'A WebDAV password is only forgotten.');

// Settings that cannot be read do not keep a source.
$broken = $account('Broken', 'ed', 'broken-pass');
$registry->down = $broken;
source_service_assert('source_unreadable' === $code($removing->pause(7, $broken)) && array('state' => 'ok') + $removals->counts === $removing->removal(7, $broken), 'A source with damaged settings can be asked about.');
$asked = count($nextcloud->asked);
$removed = $removing->remove(7, $broken, 15);
source_service_assert('ok' === $removed['state'] && 'removing' === $removed['source']['activity']['state'] && null === $removed['source']['place'] && 'left' === $removed['app_password'] && $asked === count($nextcloud->asked), 'And be removed: ' . json_encode($removed));
source_service_assert('being_removed' === $code($removing->removal(7, $broken)), 'Once.');
source_service_assert($removing->any_removing(array($broken)), 'Nothing in its review can be changed any more either.');
$registry->down = '';

// The runner may finish a small source as soon as it is woken, so the entry is read before.
$quick = $account('Quick', 'di', 'quick-pass');
$finishing = new Free_Library_Source_Service(array(
    'source_registry' => $registry,
    'scan_store' => $scans,
    'job_store' => $jobs,
    'removal_store' => $removals,
    'lookup_store' => new Source_Fake_Lookup_Store(),
    'connections' => new Free_Library_Source_Connections(array('http' => $nextcloud)),
    'wake' => static function () use ($registry, $quick): void {
        unset($registry->sources[$quick]);
    },
) + $ports);
$done = $finishing->remove(7, $quick, 15);
source_service_assert('ok' === $done['state'] && $quick === $done['source']['source_id'] && !isset($registry->sources[$quick]), 'A removal that is done at once still answers with the source: ' . json_encode($done));
source_service_assert('not_found' === $code($finishing->remove(7, $quick)), 'Asked again when it is gone, there is no such source.');

// Copying the files of a source: who may, and what an entry says of it.
require_once dirname(__DIR__) . '/free-library/includes/services/class-free-library-source-copying.php';
$copying = new class() {
    public array $asked = array();
    public array $fields = array();
    public string $start = 'ok';
    public function field(string $source): mixed {
        $this->asked[] = "field {$source}";
        return $this->fields[$source] ?? null;
    }
    public function overview(string $source): ?array {
        return array('state' => 'idle');
    }
    public function start(string $source, int $actor, bool $clears = false): string {
        $this->asked[] = "start {$source} {$actor}" . ($clears ? ' and clear' : '');
        return $this->start;
    }
    public function stop(string $source): void {
        $this->asked[] = "stop {$source}";
    }
    public function forget(string $source): void {
        $this->asked[] = "forget {$source}";
    }
};
$registry = new Source_Fake_Registry();
$scans = new Source_Fake_Scan_Store();
$jobs = new Source_Fake_Job_Store();
$copies = new Free_Library_Source_Service(array(
    'source_registry' => $registry,
    'scan_store' => $scans,
    'job_store' => $jobs,
    'removal_store' => new Source_Fake_Removal_Store($registry),
    'lookup_store' => new Source_Fake_Lookup_Store(),
    'copying' => $copying,
) + $ports);
$added = $copies->add(7, 'library', 'Music', 'Music');
$folder = $added['source_id'];
$gone = '123e4567-e89b-42d3-a456-888888888888';
source_service_assert('forbidden' === $code($copies->copying(6, $folder)) && 'forbidden' === $code($copies->copy_files(6, $folder)) && 'forbidden' === $code($copies->stop_copying(5, $folder)), 'Copying a source needs an administrator.');
source_service_assert('invalid_request' === $code($copies->copy_files(7, 'x')) && 'not_found' === $code($copies->copy_files(7, $gone)), 'For a source that is there.');
$copying->asked = array();
source_service_assert(array('state' => 'ok', 'copying' => array('state' => 'idle')) === $copies->copy_files(7, $folder) && in_array("start {$folder} 7", $copying->asked, true), 'It is started as the person who asked.');
$copying->start = 'no_space';
source_service_assert('copy_no_space' === $code($copies->copy_files(7, $folder)), 'What does not fit is refused.');
source_service_assert('ok' === $copies->stop_copying(7, $folder)['state'] && in_array("stop {$folder}", $copying->asked, true), 'And stopped.');
$told = array('state' => 'stopped', 'files' => 3, 'reason' => null);
$copying->fields[$folder] = $told;
source_service_assert($told === $copies->source($folder)['source']['copying'] && $told === $copies->sources()['sources'][0]['copying'], 'Every answer that describes a source says it.');
$copying->fields[$folder] = null;
source_service_assert(null === $copies->sources()['sources'][0]['copying'] && array_key_exists('copying', $copies->source($folder)['source']), 'Null when there is nothing to say.');
$copying->fields[$folder] = false;
source_service_assert('sources_unreadable' === $code($copies->source($folder)), 'What cannot be read is not passed off as nothing.');
$copying->fields[$folder] = null;
$copying->asked = array();
source_service_assert('ok' === $copies->remove(7, $folder, 15)['state'] && in_array("forget {$folder}", $copying->asked, true), 'Marking a source for removal ends its run.');
source_service_assert(null === $copies->source($folder)['source']['copying'] && 'being_removed' === $code($copies->copy_files(7, $folder)) && 'being_removed' === $code($copies->stop_copying(7, $folder)), 'A leaving source copies nothing.');

// A folder that is uploaded: a source like any other, whose root nobody else can name (ADR-0233).
$private = new class($temp . '/private') {
    public function __construct(private string $base) {}
    public function protected_folder(string $name, bool $create): ?string {
        $path = $this->base . '/' . $name;
        return is_dir($path) || ($create && mkdir($path, 0700, true)) ? $path . '/' : null;
    }
};
$uploads = new Free_Library_Uploaded_Folders($private);
mkdir($temp . '/private/uploaded-folders', 0700, true);
$registry = new Source_Fake_Registry();
$scans = new Source_Fake_Scan_Store();
$jobs = new Source_Fake_Job_Store();
$copying->asked = array();
$leaving = new Source_Fake_Removal_Store($registry);
$sender = new Free_Library_Source_Service(array(
    'roots_reader' => new Free_Library_Source_Roots_Reader(array('library' => $root), array('protected_storage' => $temp . '/private'), array(), $temp . '/private/uploaded-folders'),
    'source_registry' => $registry,
    'scan_store' => $scans,
    'job_store' => $jobs,
    'removal_store' => $leaving,
    'lookup_store' => new Source_Fake_Lookup_Store(),
    'copying' => $copying,
    'uploaded_folders' => $uploads,
) + $ports);
$root_name = Free_Library_Uploaded_Folders::ALIAS;
source_service_assert(array('library') === array_column($sender->roots()['roots'], 'alias') && array('library') === array_column($sender->listing()['roots'], 'alias'), 'The root of uploaded folders is not offered.');
source_service_assert('root_unknown' === $code($sender->folders($root_name)) && 'root_unknown' === $code($sender->add(7, $root_name, null, 'Mine')), 'Nor can it be listed or added by its name.');
source_service_assert('forbidden' === $code($sender->add_uploaded(6, 'My books', 2, 6)) && 'invalid_request' === $code($sender->add_uploaded(7, ' My books', 2, 6)) && 'upload_empty' === $code($sender->add_uploaded(7, 'My books', 0, 0)) && 'owner' === $code($sender->add_uploaded(7, 'My books', 2, 6, 5)), 'An upload needs an administrator, a name, something to bring and an owner that may own.');
$lock->refuse = true;
source_service_assert('busy' === $code($sender->add_uploaded(7, 'My books', 2, 6)) && array('.', '..') === scandir($temp . '/private/uploaded-folders'), 'What cannot be registered leaves no folder.');
$lock->refuse = false;
$GLOBALS['source_service_options']['free_library_own_works'] = 'on';
$sent = $sender->add_uploaded(7, 'My books', 2, 6, 6)['source_id'];
$entry = $sender->source($sent)['source'];
source_service_assert('local_mount' === $entry['kind'] && true === $entry['reachable'] && 6 === $entry['owner']['id'] && array('open' => true, 'files' => 2, 'bytes' => 6, 'here' => array('files' => 0, 'bytes' => 0)) === $entry['upload'], 'The entry says that files are awaited: ' . json_encode($entry));
source_service_assert('upload_open' === $code($sender->scan(7, $sent)) && 'upload_empty' === $code($sender->finish_uploaded(7, $sent)), 'It is not scanned before it is whole, nor finished empty.');
source_service_assert('unsupported_type' === $code($sender->set_schedule(7, $sent, 'daily')), 'Nothing new will come there by itself, so there is no timetable.');
source_service_assert('forbidden' === $code($sender->take_uploaded(6, $sent, 'a.epub', 3, 0, 'abc', str_repeat('a', 32))) && 'forbidden' === $code($sender->uploaded(6, $sent)) && 'forbidden' === $code($sender->finish_uploaded(6, $sent)), 'Only an administrator sends files.');
$other = $sender->add(7, 'library', 'Music', 'Music')['source_id'];
source_service_assert('unsupported_type' === $code($sender->take_uploaded(7, $other, 'a.epub', 3, 0, 'abc', str_repeat('a', 32))) && !is_file($root . '/Music/a.epub') && 'unsupported_type' === $code($sender->uploaded(7, $other)) && 'unsupported_type' === $code($sender->finish_uploaded(7, $other)), 'Nothing is ever written into a folder of the server.');
source_service_assert(array('state' => 'ok', 'received' => 3, 'complete' => true) === $sender->take_uploaded(7, $sent, 'Series/a.epub', 3, 0, 'abc', str_repeat('a', 32)), 'A file is taken.');
source_service_assert(array('state' => 'ok', 'open' => true, 'files' => array('Series/a.epub' => 3)) === $sender->uploaded(7, $sent) && array('files' => 1, 'bytes' => 3) === $sender->source($sent)['source']['upload']['here'], 'What has come is known, so that an upload can go on.');
$jobs->enqueued = array();
source_service_assert('ok' === $sender->finish_uploaded(7, $sent)['state'] && array('source_discovery') === array_column($jobs->enqueued, 'kind') && false === $sender->source($sent)['source']['upload']['open'], 'The whole folder is scanned at once, even when less came than was announced.');
source_service_assert('ok' === $sender->finish_uploaded(7, $sent)['state'] && 1 === count($scans->sessions), 'Said twice, it joins the scan.');
source_service_assert('upload_closed' === $code($sender->take_uploaded(7, $sent, 'Series/b.epub', 3, 0, 'abc', str_repeat('a', 32))), 'And nothing more is taken.');

// What was added from it is copied by itself, and the folder goes with its source.
$sender->keep_uploaded($other);
source_service_assert(array() === array_filter($copying->asked, static fn(string $asked): bool => str_starts_with($asked, 'start')), 'No other source is copied by itself.');
$sender->keep_uploaded();
source_service_assert(array("start {$sent} 7 and clear") === array_values(array_filter($copying->asked, static fn(string $asked): bool => str_starts_with($asked, 'start'))), 'An uploaded one is, as whoever sent it.');
source_service_assert('upload_in_use' === $code($sender->remove(7, $sent, 15)) && is_dir($temp . '/private/uploaded-folders/' . $registry->sources[$sent]['configuration']['folder']), 'While works read their files there, it cannot be removed.');
$registry->down = $sent;
$leaving->folder = $registry->sources[$sent]['configuration']['folder'];
source_service_assert('upload_in_use' === $code($sender->remove(7, $sent, 15)) && array() === $leaving->marked, 'Nor when its settings cannot be read, for the files that works read lie in an uploaded folder.');
$leaving->folder = null;
source_service_assert('sources_unreadable' === $code($sender->remove(7, $sent, 15)) && array() === $leaving->marked, 'Nor when nobody can say where they lie.');
$registry->down = $other;
$leaving->folder = 'Music';
source_service_assert('ok' === $sender->remove(7, $other, 15)['state'], 'A folder of the server is no uploaded one, and its source can go.');
$registry->down = '';
$other = $sender->add(7, 'library', 'Music', 'Music')['source_id'];
$leaving->counts['published'] = $leaving->counts['others'] = 0;
$left_over = $uploads->make(7, 1, 1)['id'];
touch($temp . '/private/uploaded-folders/' . $left_over, 1);
touch($temp . '/private/uploaded-folders/' . $left_over . '.json', 1);
$sender->sweep_uploaded();
source_service_assert(!is_dir($temp . '/private/uploaded-folders/' . $left_over) && 1 === count($uploads->files($registry->sources[$sent]['configuration']['folder'])), 'The daily work deletes what no source reads, and only that.');
source_service_assert('ok' === $sender->remove(7, $sent, 0)['state'] && is_dir($temp . '/private/uploaded-folders/' . $registry->sources[$sent]['configuration']['folder']), 'Removing begins, and the folder waits for the job, which looks once more.');
$leaving->counts['published'] = 12;
source_service_assert('ok' === $sender->remove(7, $other, 12)['state'] && is_dir($root . '/Music'), 'And never a folder of the server.');
$GLOBALS['source_service_options'] = array();

// Sources that belong to an account: who may have one, who may change it, and what the entry says.
$owner_registry = new Source_Fake_Registry();
$owner_removals = new Source_Fake_Removal_Store($owner_registry);
$owned = new Free_Library_Source_Service(array(
    'roots_reader' => $roots,
    'source_registry' => $owner_registry,
    'scan_store' => new Source_Fake_Scan_Store(),
    'job_store' => new Source_Fake_Job_Store(),
    'analysis_store' => new Source_Fake_Analysis_Store(),
    'proposal_store' => new Source_Fake_Proposal_Store(),
    'reconciliation_store' => new Source_Fake_Reconciliation_Store(),
    'removal_store' => $owner_removals,
    'lookup_store' => new Source_Fake_Lookup_Store(),
    'lock' => $lock,
    'may' => $ports['may'],
    'wake' => static function (): void {},
    'sleeper' => static function (): void {},
));
$GLOBALS['source_service_options'] = array();
source_service_assert('owner' === $code($owned->add(7, 'library', 'Music', 'Music', 6)) && array() === $owner_registry->sources, 'A source cannot belong to somebody while own books are switched off.');
$GLOBALS['source_service_options']['free_library_own_works'] = 'on';
source_service_assert('owner' === $code($owned->add(7, 'library', 'Music', 'Music', 5)) && 'owner' === $code($owned->add(7, 'library', 'Music', 'Music', 99)) && array() === $owner_registry->sources, 'A reader and a missing account may not own a source.');
$made = $owned->add(7, 'library', 'Music', 'Music', 6);
$owned_id = $made['source_id'] ?? '';
source_service_assert('ok' === ($made['state'] ?? null) && array(6) === array(($GLOBALS['source_service_options']['free_library_source_owners'][$owned_id] ?? null)) && array('id' => 6, 'name' => 'Contributor') === $owned->source($owned_id)['source']['owner'] && array('id' => 6, 'name' => 'Contributor') === $owned->sources()['sources'][0]['owner'], 'Adding a source with an owner keeps it in the option and gives the owner in the entry.');
source_service_assert('forbidden' === $code($owned->set_owner(6, $owned_id, 7)) && 'invalid_request' === $code($owned->set_owner(7, 'x', 7)) && 'invalid_request' === $code($owned->set_owner(7, $owned_id, -1)) && 'not_found' === $code($owned->set_owner(7, '123e4567-e89b-42d3-a456-999999999999', 7)), 'Only an administrator sets an owner, on an existing source, to a number that is no account.');
source_service_assert('owner' === $code($owned->set_owner(7, $owned_id, 5)) && 'owner' === $code($owned->set_owner(7, $owned_id, 99)) && 6 === $GLOBALS['source_service_options']['free_library_source_owners'][$owned_id], 'The new owner must be an account that may own.');
source_service_assert('ok' === $owned->set_owner(7, $owned_id, 6)['state'] && 'ok' === $owned->set_owner(7, $owned_id, 7)['state'] && 7 === $owned->source($owned_id)['source']['owner']['id'] && 'ok' === $owned->set_owner(7, $owned_id, 6)['state'], 'An owner can be set and set back, and the same owner changes nothing.');
$owner_removals->has_work = true;
source_service_assert('owner_fixed' === $code($owned->set_owner(7, $owned_id, 7)) && 'owner_fixed' === $code($owned->set_owner(7, $owned_id, 0)) && 6 === $GLOBALS['source_service_options']['free_library_source_owners'][$owned_id], 'After a work has come the owner stays.');
unset($GLOBALS['source_service_users'][6]);
source_service_assert(array('id' => 6, 'name' => '') === $owned->source($owned_id)['source']['owner'] && 'ok' === $owned->set_owner(7, $owned_id, 7)['state'] && 7 === $owned->source($owned_id)['source']['owner']['id'], 'When the owner account is gone the entry says so and the owner can be set anew.');
$GLOBALS['source_service_users'][6] = (object) array('ID' => 6, 'display_name' => 'Contributor');
$owner_removals->has_work = false;
$GLOBALS['source_service_option_refuse'] = true;
source_service_assert(array('state' => 'error', 'code' => 'update_failed', 'reason' => 'owner') === $owned->set_owner(7, $owned_id, 6) && 7 === $GLOBALS['source_service_options']['free_library_source_owners'][$owned_id], 'An option that cannot be written leaves the owner as it was.');
$count = count($owner_registry->sources);
$failed = $owned->add(7, 'library', 'Books', 'Owned fail', 6);
source_service_assert('create_failed' === $code($failed) && 'owner' === ($failed['reason'] ?? null) && $count === count($owner_registry->sources) && array(array(end($owner_removals->discarded)[0], 7)) === array_slice($owner_removals->discarded, -1) && !isset($GLOBALS['source_service_options']['free_library_source_owners'][end($owner_removals->discarded)[0]]), 'A source whose owner cannot be kept is thrown away, not left as everybody\'s.');
$GLOBALS['source_service_option_refuse'] = false;
source_service_assert('ok' === $owned->set_owner(7, $owned_id, 0)['state'] && null === $owned->source($owned_id)['source']['owner'] && !isset($GLOBALS['source_service_options']['free_library_source_owners'][$owned_id]), 'Owner 0 makes the source everybody\'s again.');
$GLOBALS['source_service_options'] = array();

source_service_remove_tree($temp);
fwrite(STDOUT, "PASS: source service\n");

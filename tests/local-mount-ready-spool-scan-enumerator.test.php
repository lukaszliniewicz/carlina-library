<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/fake-wordpress/');

require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-source-canonical-json.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-local-mount-allowlist.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-local-mount-spool-binding.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-source-scan-spool-store.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-local-mount-ready-spool-scan-enumerator.php';

function ready_spool_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function ready_spool_cursor_fingerprint(array $cursor): string
{
    $encoded = Free_Library_Source_Canonical_JSON::encode($cursor);
    ready_spool_assert('accepted' === $encoded['state'], 'The test cursor must be canonical.');
    return $encoded['fingerprint'];
}

final class Ready_Spool_Fake_Scan_Store
{
    public array $session;
    public array $cursor;
    public array $applied = array();
    public int $apply_calls = 0;
    public int $mutations = 0;
    public ?array $inspect_override = null;
    public ?array $apply_override = null;
    public bool $apply_commits_then_unavailable_once = false;

    public function __construct(string $scanRef, string $sourceUuid, int $generation, array $cursor)
    {
        $this->cursor = $cursor;
        $this->session = array(
            'scan_ref' => $scanRef,
            'source_uuid' => $sourceUuid,
            'source_configuration_generation' => $generation,
            'traversal_contract_version' => 3,
            'traversal_policy_fingerprint' => Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator::traversal_policy_fingerprint(),
            'lifecycle_state' => 'prepared',
            'revision' => 1,
            'cursor_fingerprint' => ready_spool_cursor_fingerprint($cursor),
            'counts' => array('examined_count' => 0, 'observed_count' => 0, 'finding_count' => 0),
            'created_by' => 7,
            'updated_by' => 7,
            'created_at' => '2026-08-26 00:00:00',
            'updated_at' => '2026-08-26 00:00:00',
            'completed_at' => null,
        );
    }

    public function inspect_session(array $request): array
    {
        if (null !== $this->inspect_override) {
            return $this->inspect_override;
        }
        return $this->result();
    }

    public function apply_ready_spool_discovery_page(array $request): array
    {
        ready_spool_assert(array_keys($request) === array('schema_version', 'scan_ref', 'expected_revision', 'expected_cursor_fingerprint', 'expected_counts', 'next_cursor', 'observations', 'findings', 'actor', 'spool_authority'), 'The exact ready-spool mixed-page shape must cross the scan boundary.');
        ready_spool_assert(array_keys($request['spool_authority']) === array('spool_ref', 'revision', 'manifest_fingerprint', 'expected_entry_count', 'expected_byte_count', 'directory_fingerprint', 'directory_identity_fingerprint', 'producer_kind', 'producer_contract_version'), 'The exact ready-spool authority shape must cross the scan boundary.');
        ready_spool_assert('linux_sqlite_find' === $request['spool_authority']['producer_kind'] && 1 === $request['spool_authority']['producer_contract_version'], 'The producer authority must remain exact.');
        ++$this->apply_calls;
        $this->applied[] = $request;

        $nextFingerprint = ready_spool_cursor_fingerprint($request['next_cursor']);
        $nextCounts = array(
            'examined_count' => $request['expected_counts']['examined_count'] + count($request['observations']) + count($request['findings']),
            'observed_count' => $request['expected_counts']['observed_count'] + count($request['observations']),
            'finding_count' => $request['expected_counts']['finding_count'] + count($request['findings']),
        );
        if ($this->session['revision'] === $request['expected_revision'] + 1) {
            ready_spool_assert($this->session['cursor_fingerprint'] === $nextFingerprint && $this->session['counts'] === $nextCounts && $this->session['updated_by'] === $request['actor'], 'An ambiguous replay must prove the exact committed page postcondition.');
            return $this->result();
        }

        ready_spool_assert($request['expected_revision'] === $this->session['revision'], 'The exact prior revision must cross the scan boundary.');
        ready_spool_assert($request['expected_cursor_fingerprint'] === $this->session['cursor_fingerprint'], 'The exact prior cursor fingerprint must cross the scan boundary.');
        ready_spool_assert($request['expected_counts'] === $this->session['counts'], 'The exact prior counts must cross the scan boundary.');
        $this->cursor = $request['next_cursor'];
        $this->session['cursor_fingerprint'] = $nextFingerprint;
        ++$this->session['revision'];
        ++$this->mutations;
        $this->session['lifecycle_state'] = 'active';
        $this->session['updated_by'] = $request['actor'];
        $this->session['counts'] = $nextCounts;
        if ($this->apply_commits_then_unavailable_once) {
            $this->apply_commits_then_unavailable_once = false;
            return array('schema_version' => 1, 'state' => 'unavailable', 'session' => null, 'active_scan_ref' => null, 'reason_code' => 'transient_failure');
        }
        return null !== $this->apply_override ? $this->apply_override : $this->result();
    }

    private function result(): array
    {
        return array('schema_version' => 1, 'state' => 'ok', 'session' => $this->session, 'reason_code' => 'accepted');
    }
}

final class Ready_Spool_Fake_Spool_Store
{
    public array $descriptor;
    public array $entries;
    public int $load_calls = 0;
    public ?array $response_override = null;

    public function __construct(string $spoolRef, string $directoryFingerprint, string $directoryIdentityFingerprint, array $entries)
    {
        $this->entries = array_values($entries);
        $bytes = array_sum(array_map('strlen', $this->entries));
        $this->descriptor = array(
            'spool_ref' => $spoolRef,
            'directory_fingerprint' => $directoryFingerprint,
            'directory_identity_fingerprint' => $directoryIdentityFingerprint,
            'producer_kind' => 'linux_sqlite_find',
            'producer_contract_version' => 1,
            'lifecycle_state' => 'ready',
            'revision' => 3,
            'entry_quota' => max(1, count($this->entries)),
            'byte_quota' => max(1, $bytes),
            'expected_entry_count' => count($this->entries),
            'expected_byte_count' => $bytes,
            'manifest_fingerprint' => str_repeat('a', 64),
            'sequence_fingerprint' => str_repeat('b', 64),
            'persisted_entry_count' => count($this->entries),
            'persisted_byte_count' => $bytes,
            'created_by' => 7,
            'updated_by' => 7,
            'created_at' => '2026-08-26 00:00:00',
            'updated_at' => '2026-08-26 00:00:00',
            'ready_at' => '2026-08-26 00:00:00',
            'terminal_at' => null,
        );
        $uuid = substr($spoolRef, 9);
        foreach ($this->entries as $index => $name) {
            $this->entries[$index] = array(
                'ordinal' => $index + 1,
                'entry_name' => $name,
                'entry_fingerprint' => hash('sha256', Free_Library_Source_Scan_Spool_Store::ENTRY_DOMAIN . "\0" . $uuid . "\0" . strlen($name) . "\0" . $name),
            );
        }
    }

    public function load_page(array $request): array
    {
        ++$this->load_calls;
        if (null !== $this->response_override) {
            return $this->response_override;
        }
        $start = $request['after_ordinal'];
        $length = min($request['limit'], count($this->entries) - $start);
        $entries = $length > 0 ? array_slice($this->entries, $start, $length) : array();
        return array(
            'schema_version' => 1,
            'state' => 'ok',
            'spool' => $this->descriptor,
            'page' => array(
                'after_ordinal' => $start,
                'next_after_ordinal' => $start + count($entries),
                'complete' => $start + count($entries) === count($this->entries),
                'entries' => $entries,
            ),
            'reason_code' => 'accepted',
        );
    }
}

/**
 * Build a fresh detached consumer fixture. Each negative case gets a new
 * prepared session so a prior successful CAS cannot mask the condition under
 * test.
 *
 * @return array<string,mixed>
 */
function ready_spool_fixture(Free_Library_Local_Mount_Allowlist $allowlist, string $sourceUuid, string $scanRef, string $mountAlias, ?string $locator, array $names, string $spoolRef): array
{
    $names = array_values($names);
    usort($names, 'strcmp');
    $resolved = $allowlist->resolve_directory($mountAlias, $locator);
    ready_spool_assert('ok' === ($resolved['state'] ?? null), 'The fixture directory must resolve.');
    $binding = Free_Library_Local_Mount_Spool_Binding::derive($sourceUuid, 1, $mountAlias, $locator, $resolved);
    ready_spool_assert(is_array($binding), 'The fixture binding must derive.');
    $scan = new Ready_Spool_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator::initial_cursor($locator));
    $spool = new Ready_Spool_Fake_Spool_Store($spoolRef, $binding['fingerprint'], $binding['identity_fingerprint'], $names);
    $enumerator = new Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator($sourceUuid, 1, $mountAlias, $allowlist, $scan, $spool);
    $request = array(
        'schema_version' => 1,
        'scan_ref' => $scanRef,
        'expected_revision' => 1,
        'expected_cursor_fingerprint' => $scan->session['cursor_fingerprint'],
        'expected_counts' => $scan->session['counts'],
        'expected_cursor' => $scan->cursor,
        'spool_ref' => $spoolRef,
        'spool_revision' => $spool->descriptor['revision'],
        'manifest_fingerprint' => $spool->descriptor['manifest_fingerprint'],
        'expected_entry_count' => count($names),
        'expected_byte_count' => array_sum(array_map('strlen', $names)),
        'actor' => 7,
        'limit' => 100,
    );
    return compact('scan', 'spool', 'enumerator', 'request', 'binding');
}

/** @param mixed $result */
function ready_spool_assert_redacted($result, string $root, array $rawValues = array()): void
{
    $encoded = json_encode($result, JSON_THROW_ON_ERROR);
    ready_spool_assert(false === strpos($encoded, $root), 'A detached result must not expose a local path.');
    foreach ($rawValues as $rawValue) {
        ready_spool_assert(false === strpos($encoded, $rawValue), 'A detached result must not expose a raw name or locator.');
    }
}

/**
 * Exercise a forged or stale spool response through the consumer's finite
 * validation boundary.
 */
function ready_spool_spool_case(Free_Library_Local_Mount_Allowlist $allowlist, string $sourceUuid, string $scanRef, string $mountAlias, string $spoolRef, callable $mutator, string $expectedState, string $expectedReason, string $root): void
{
    $fixture = ready_spool_fixture($allowlist, $sourceUuid, $scanRef, $mountAlias, null, array('normal.txt'), $spoolRef);
    $response = $fixture['spool']->load_page(array('after_ordinal' => 0, 'limit' => 100));
    $mutator($response);
    $fixture['spool']->response_override = $response;
    $result = $fixture['enumerator']->enumerate_page($fixture['request']);
    ready_spool_assert($expectedState === $result['state'] && $expectedReason === $result['reason_code'], 'The malformed spool response must fail with its finite reason.');
    ready_spool_assert_redacted($result, $root, array('normal.txt'));
}

$root = sys_get_temp_dir() . '/free-library-ready-spool-' . bin2hex(random_bytes(6));
ready_spool_assert(mkdir($root, 0700), 'The disposable ready-spool root must exist.');
ready_spool_assert(mkdir($root . '/nested', 0700), 'The nested directory must exist.');
ready_spool_assert(false !== file_put_contents($root . '/normal.txt', 'normal'), 'The regular file must exist.');
ready_spool_assert(false !== file_put_contents($root . '/space name.txt', 'space'), 'The space-named file must exist.');
ready_spool_assert(false !== file_put_contents($root . '/-leading-dash.txt', 'dash'), 'The leading-dash file must exist.');
ready_spool_assert(false !== file_put_contents($root . "/\xC3\x28", 'invalid'), 'The invalid UTF-8 file must exist.');
ready_spool_assert(symlink($root . '/normal.txt', $root . '/link'), 'The symlink must exist.');

$sourceUuid = '9b6d3a2b-7072-4f2a-9dd6-1fb9ddd7ec93';
$scanRef = 'scan_v1_abcdefgh';
$spoolRef = 'spool_v1_11111111-1111-4111-8111-111111111111';
$allowlist = new Free_Library_Local_Mount_Allowlist(array('library' => $root));
$resolved = $allowlist->resolve_directory('library', null);
$binding = Free_Library_Local_Mount_Spool_Binding::derive($sourceUuid, 1, 'library', null, $resolved);
ready_spool_assert(is_array($binding), 'The shared helper must derive a path-free binding.');
$expectedDirectory = Free_Library_Source_Canonical_JSON::encode(array('domain' => 'free-library/linux-sqlite-find-directory/v1', 'source_uuid' => $sourceUuid, 'configuration_generation' => 1, 'mount_alias' => 'library', 'directory_locator' => null));
ready_spool_assert($binding['fingerprint'] === $expectedDirectory['fingerprint'], 'The directory fingerprint domain must remain exact.');
$expectedIdentity = hash('sha256', 'free-library/linux-sqlite-find-directory-identity/v1' . "\0" . $expectedDirectory['fingerprint'] . "\0" . $resolved['root_stat']['dev'] . "\0" . $resolved['root_stat']['ino'] . "\0" . $resolved['root_stat']['mode'] . "\0" . $resolved['directory_stat']['dev'] . "\0" . $resolved['directory_stat']['ino'] . "\0" . $resolved['directory_stat']['mode']);
ready_spool_assert($binding['identity_fingerprint'] === $expectedIdentity, 'The helper must preserve the exact producer identity fingerprint domain.');
ready_spool_assert(array_keys(Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator::initial_cursor()) === array('schema_version', 'ordering', 'directory_locator', 'spool_ref', 'spool_revision', 'manifest_fingerprint', 'expected_entry_count', 'expected_byte_count', 'after_ordinal', 'complete'), 'The initial cursor must have the exact ordered shape.');
ready_spool_assert(is_string(Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator::traversal_policy_fingerprint()) && 64 === strlen(Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator::traversal_policy_fingerprint()), 'The traversal policy must be a canonical SHA-256 fingerprint.');

$names = array('normal.txt', 'space name.txt', '-leading-dash.txt', "\xC3\x28", 'link', 'nested');
usort($names, 'strcmp');
$scan = new Ready_Spool_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator::initial_cursor());
$spool = new Ready_Spool_Fake_Spool_Store($spoolRef, $binding['fingerprint'], $binding['identity_fingerprint'], $names);
$enumerator = new Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator($sourceUuid, 1, 'library', $allowlist, $scan, $spool);
$request = array(
    'schema_version' => 1,
    'scan_ref' => $scanRef,
    'expected_revision' => 1,
    'expected_cursor_fingerprint' => $scan->session['cursor_fingerprint'],
    'expected_counts' => $scan->session['counts'],
    'expected_cursor' => $scan->cursor,
    'spool_ref' => $spoolRef,
    'spool_revision' => 3,
    'manifest_fingerprint' => str_repeat('a', 64),
    'expected_entry_count' => count($names),
    'expected_byte_count' => array_sum(array_map('strlen', $names)),
    'actor' => 7,
    'limit' => 100,
);
$result = $enumerator->enumerate_page($request);
ready_spool_assert('ok' === $result['state'], 'The exact ready spool page must be accepted.');
ready_spool_assert(1 === count($scan->applied), 'One mixed page must create one scan-store checkpoint.');
$findingReasons = array_column($scan->applied[0]['findings'], 'reason_code');
sort($findingReasons);
ready_spool_assert(array('invalid_utf8', 'not_regular_file', 'symlink') === $findingReasons, 'Invalid UTF-8, symlink, and directory precedence must be preserved.');
ready_spool_assert(3 === count($scan->applied[0]['observations']), 'Regular files with spaces and leading dashes must become stat-only observations.');
ready_spool_assert(true === $scan->cursor['complete'] && count($names) === $scan->cursor['after_ordinal'], 'The final page must bind and complete the cursor.');
ready_spool_assert(false === strpos(json_encode($result, JSON_THROW_ON_ERROR), $root), 'The redacted result must not expose a local path.');
ready_spool_assert(false === strpos(json_encode($result, JSON_THROW_ON_ERROR), 'normal.txt'), 'The redacted result must not expose a source name.');

$pagedNames = array('normal.txt', 'space name.txt', '-leading-dash.txt');
usort($pagedNames, 'strcmp');
$pagedScan = new Ready_Spool_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator::initial_cursor());
$pagedSpool = new Ready_Spool_Fake_Spool_Store('spool_v1_33333333-3333-4333-8333-333333333333', $binding['fingerprint'], $binding['identity_fingerprint'], $pagedNames);
$pagedEnumerator = new Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator($sourceUuid, 1, 'library', $allowlist, $pagedScan, $pagedSpool);
$pagedRequest = $request;
$pagedRequest['expected_cursor_fingerprint'] = $pagedScan->session['cursor_fingerprint'];
$pagedRequest['expected_counts'] = $pagedScan->session['counts'];
$pagedRequest['expected_cursor'] = $pagedScan->cursor;
$pagedRequest['spool_ref'] = $pagedSpool->descriptor['spool_ref'];
$pagedRequest['expected_entry_count'] = count($pagedNames);
$pagedRequest['expected_byte_count'] = array_sum(array_map('strlen', $pagedNames));
$pagedRequest['limit'] = 2;
$pagedFirst = $pagedEnumerator->enumerate_page($pagedRequest);
ready_spool_assert('ok' === $pagedFirst['state'] && 2 === $pagedScan->cursor['after_ordinal'] && false === $pagedScan->cursor['complete'], 'The first bounded page must bind the spool without completing it.');
$pagedRequest['expected_revision'] = $pagedScan->session['revision'];
$pagedRequest['expected_cursor_fingerprint'] = $pagedScan->session['cursor_fingerprint'];
$pagedRequest['expected_counts'] = $pagedScan->session['counts'];
$pagedRequest['expected_cursor'] = $pagedScan->cursor;
$pagedRequest['limit'] = 2;
$pagedSecond = $pagedEnumerator->enumerate_page($pagedRequest);
ready_spool_assert('ok' === $pagedSecond['state'] && 3 === $pagedScan->cursor['after_ordinal'] && true === $pagedScan->cursor['complete'], 'A bound subsequent page must advance only its exact ordinal range and complete.');

$nestedResolved = $allowlist->resolve_directory('library', 'nested');
$nestedBinding = Free_Library_Local_Mount_Spool_Binding::derive($sourceUuid, 1, 'library', 'nested', $nestedResolved);
ready_spool_assert(is_array($nestedBinding), 'A nested directory binding must be accepted.');
$zeroScan = new Ready_Spool_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator::initial_cursor('nested'));
$zeroSpool = new Ready_Spool_Fake_Spool_Store('spool_v1_22222222-2222-4222-8222-222222222222', $nestedBinding['fingerprint'], $nestedBinding['identity_fingerprint'], array());
$zeroEnumerator = new Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator($sourceUuid, 1, 'library', $allowlist, $zeroScan, $zeroSpool);
$zeroRequest = $request;
$zeroRequest['expected_revision'] = 1;
$zeroRequest['expected_cursor_fingerprint'] = $zeroScan->session['cursor_fingerprint'];
$zeroRequest['expected_counts'] = $zeroScan->session['counts'];
$zeroRequest['expected_cursor'] = $zeroScan->cursor;
$zeroRequest['spool_ref'] = $zeroSpool->descriptor['spool_ref'];
$zeroRequest['manifest_fingerprint'] = $zeroSpool->descriptor['manifest_fingerprint'];
$zeroRequest['expected_entry_count'] = 0;
$zeroRequest['expected_byte_count'] = 0;
$zeroResult = $zeroEnumerator->enumerate_page($zeroRequest);
ready_spool_assert('ok' === $zeroResult['state'] && true === $zeroScan->cursor['complete'] && 1 === count($zeroScan->applied), 'A zero-entry spool must bind and complete through a changed zero-delta page.');

$badRequest = $request;
$badRequest['manifest_fingerprint'] = str_repeat('c', 64);
$conflict = $enumerator->enumerate_page($badRequest);
ready_spool_assert('conflict' === $conflict['state'] && 'conflict' === $conflict['reason_code'], 'A mismatched ready-spool tuple must fail as a conflict.');

// Every finding reason is exercised independently. The two overlong cases
// use bounded producer entries/allowlist seams: POSIX cannot create a
// component longer than 255 bytes, but the consumer still has to classify a
// bounded spool value without exposing it or attempting a directory listing.
$componentName = str_repeat('c', 256);
$componentFixture = ready_spool_fixture($allowlist, $sourceUuid, $scanRef, 'library', null, array($componentName), 'spool_v1_44444444-4444-4444-8444-444444444444');
$componentResult = $componentFixture['enumerator']->enumerate_page($componentFixture['request']);
ready_spool_assert('ok' === $componentResult['state'] && 'component_too_long' === $componentFixture['scan']->applied[0]['findings'][0]['reason_code'], 'An overlong component must be a bounded finding.');
ready_spool_assert_redacted($componentResult, $root, array($componentName));
$invalidLongName = str_repeat("\xFF", 256);
$invalidLongFixture = ready_spool_fixture($allowlist, $sourceUuid, $scanRef, 'library', null, array($invalidLongName), 'spool_v1_30303030-3030-4030-8030-303030303030');
$invalidLongResult = $invalidLongFixture['enumerator']->enumerate_page($invalidLongFixture['request']);
ready_spool_assert('ok' === $invalidLongResult['state'] && 'invalid_utf8' === $invalidLongFixture['scan']->applied[0]['findings'][0]['reason_code'], 'Invalid UTF-8 must take precedence over an overlong component.');
ready_spool_assert_redacted($invalidLongResult, $root, array($invalidLongName));

$longParts = array_fill(0, 16, str_repeat('l', 255));
$longLocator = implode('/', $longParts);
$longAllowlist = new Free_Library_Local_Mount_Allowlist(
    array('library' => '/'),
    array(
        'clearstatcache' => static function (bool $clear, string $path): void {},
        'lstat' => static function (string $path): array {
            return array('dev' => 1, 'ino' => 1, 'mode' => 0040755);
        },
        'realpath' => static function (string $path): string {
            return preg_replace('#/+#', '/', $path);
        },
        'is_readable' => static function (string $path): bool {
            return true;
        },
    )
);
$locatorFixture = ready_spool_fixture($longAllowlist, $sourceUuid, $scanRef, 'library', $longLocator, array('x'), 'spool_v1_55555555-5555-4555-8555-555555555555');
$locatorResult = $locatorFixture['enumerator']->enumerate_page($locatorFixture['request']);
ready_spool_assert('ok' === $locatorResult['state'] && 'locator_too_long' === $locatorFixture['scan']->applied[0]['findings'][0]['reason_code'], 'An overlong child locator must be a bounded finding.');
ready_spool_assert_redacted($locatorResult, $longLocator, array($longLocator . '/x'));

$unsafeName = "unsafe\nname";
$unsafeFixture = ready_spool_fixture($allowlist, $sourceUuid, $scanRef, 'library', null, array($unsafeName), 'spool_v1_66666666-6666-4666-8666-666666666666');
$unsafeResult = $unsafeFixture['enumerator']->enumerate_page($unsafeFixture['request']);
ready_spool_assert('ok' === $unsafeResult['state'] && 'unsafe_locator' === $unsafeFixture['scan']->applied[0]['findings'][0]['reason_code'], 'A control character must be classified as an unsafe locator.');
ready_spool_assert_redacted($unsafeResult, $root, array($unsafeName));

$vanishedName = 'vanished.txt';
$vanishedFixture = ready_spool_fixture($allowlist, $sourceUuid, $scanRef, 'library', null, array($vanishedName), 'spool_v1_77777777-7777-4777-8777-777777777777');
$vanishedResult = $vanishedFixture['enumerator']->enumerate_page($vanishedFixture['request']);
ready_spool_assert('ok' === $vanishedResult['state'] && 'vanished' === $vanishedFixture['scan']->applied[0]['findings'][0]['reason_code'], 'A missing direct child must be classified as vanished.');
ready_spool_assert_redacted($vanishedResult, $root, array($vanishedName));

$unreadablePath = $root . '/unreadable.txt';
ready_spool_assert(false !== file_put_contents($unreadablePath, 'secret'), 'The unreadable fixture file must exist.');
$unreadableAllowlist = new Free_Library_Local_Mount_Allowlist(
    array('library' => $root),
    array(
        'is_readable' => static function (string $path) use ($unreadablePath): bool {
            return $path !== $unreadablePath;
        },
    )
);
$unreadableFixture = ready_spool_fixture($unreadableAllowlist, $sourceUuid, $scanRef, 'library', null, array('unreadable.txt'), 'spool_v1_88888888-8888-4888-8888-888888888888');
$unreadableResult = $unreadableFixture['enumerator']->enumerate_page($unreadableFixture['request']);
ready_spool_assert('ok' === $unreadableResult['state'] && 'unreadable' === $unreadableFixture['scan']->applied[0]['findings'][0]['reason_code'], 'A regular child rejected by the allowlist must be unreadable.');
ready_spool_assert_redacted($unreadableResult, $root, array('unreadable.txt'));

// Session identity, policy, and generation are independently checked before a
// spool is consulted.
$sessionCases = array(
    'source' => static function (array &$session): void {
        $session['source_uuid'] = 'aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa';
    },
    'generation' => static function (array &$session): void {
        $session['source_configuration_generation'] = 2;
    },
    'policy' => static function (array &$session): void {
        $session['traversal_policy_fingerprint'] = str_repeat('c', 64);
    },
);
foreach ($sessionCases as $label => $mutator) {
    $sessionFixture = ready_spool_fixture($allowlist, $sourceUuid, $scanRef, 'library', null, array('normal.txt'), 'spool_v1_99999999-9999-4999-8999-999999999999');
    $mutator($sessionFixture['scan']->session);
    $sessionResult = $sessionFixture['enumerator']->enumerate_page($sessionFixture['request']);
    ready_spool_assert('conflict' === $sessionResult['state'] && 'conflict' === $sessionResult['reason_code'], "A stale {$label} session must fail closed (" . json_encode($sessionResult, JSON_THROW_ON_ERROR) . ').');
    ready_spool_assert(0 === $sessionFixture['spool']->load_calls && 0 === $sessionFixture['scan']->apply_calls, "A stale {$label} session must not reach the spool or apply boundary.");
}

// Revision + 1 is reserved for a possible exact ambiguous replay. A different
// page postcondition must still conflict before the scan-store apply boundary.
$revisionFixture = ready_spool_fixture($allowlist, $sourceUuid, $scanRef, 'library', null, array('normal.txt'), 'spool_v1_91919191-9191-4191-8191-919191919191');
$revisionFixture['scan']->session['revision'] = 2;
$revisionFixture['scan']->session['lifecycle_state'] = 'active';
$revisionResult = $revisionFixture['enumerator']->enumerate_page($revisionFixture['request']);
ready_spool_assert('conflict' === $revisionResult['state'] && 'conflict' === $revisionResult['reason_code'], 'A next-revision session without the exact applied page must conflict.');
ready_spool_assert(1 === $revisionFixture['spool']->load_calls && 0 === $revisionFixture['scan']->apply_calls, 'A possible replay may classify its spool page but must reject a false postcondition before apply.');

// A malformed or fingerprint-mismatched private expected cursor is invalid
// input; no store is allowed to make it trustworthy.
$malformedCursorFixture = ready_spool_fixture($allowlist, $sourceUuid, $scanRef, 'library', null, array('normal.txt'), 'spool_v1_aaaaaaaa-aaaa-4aaa-8aaa-aaaaaaaaaaaa');
$malformedCursorFixture['request']['expected_cursor'] = array('schema_version' => 3);
$malformedCursorResult = $malformedCursorFixture['enumerator']->enumerate_page($malformedCursorFixture['request']);
ready_spool_assert('failed' === $malformedCursorResult['state'] && 'invalid_request' === $malformedCursorResult['reason_code'] && 0 === $malformedCursorFixture['spool']->load_calls && 0 === $malformedCursorFixture['scan']->apply_calls, 'A malformed expected cursor must be rejected before store I/O.');
ready_spool_assert_redacted($malformedCursorResult, $root, array('normal.txt'));

$mismatchCursorFixture = ready_spool_fixture($allowlist, $sourceUuid, $scanRef, 'library', null, array('normal.txt'), 'spool_v1_bbbbbbbb-bbbb-4bbb-8bbb-bbbbbbbbbbbb');
$mismatchCursorFixture['request']['expected_cursor']['directory_locator'] = 'nested';
$mismatchCursorResult = $mismatchCursorFixture['enumerator']->enumerate_page($mismatchCursorFixture['request']);
ready_spool_assert('failed' === $mismatchCursorResult['state'] && 'invalid_request' === $mismatchCursorResult['reason_code'] && 0 === $mismatchCursorFixture['spool']->load_calls && 0 === $mismatchCursorFixture['scan']->apply_calls, 'A cursor fingerprint/content mismatch must be rejected before store I/O.');
ready_spool_assert_redacted($mismatchCursorResult, $root, array('normal.txt'));

// If the page commit succeeds but its response is lost, the identical private
// request must prove and return that exact commit without a second mutation.
$ambiguousFixture = ready_spool_fixture($allowlist, $sourceUuid, $scanRef, 'library', null, array('normal.txt'), 'spool_v1_abababab-abab-4bab-8bab-abababababab');
$ambiguousFixture['scan']->apply_commits_then_unavailable_once = true;
$ambiguousFirst = $ambiguousFixture['enumerator']->enumerate_page($ambiguousFixture['request']);
ready_spool_assert('unavailable' === $ambiguousFirst['state'] && 'transient_failure' === $ambiguousFirst['reason_code'] && 2 === $ambiguousFixture['scan']->session['revision'] && 1 === $ambiguousFixture['scan']->mutations, 'A lost response must retain the one committed page.');
$ambiguousRetry = $ambiguousFixture['enumerator']->enumerate_page($ambiguousFixture['request']);
ready_spool_assert('ok' === $ambiguousRetry['state'] && 2 === $ambiguousFixture['scan']->session['revision'] && 1 === $ambiguousFixture['scan']->mutations && 2 === $ambiguousFixture['scan']->apply_calls, 'An identical ambiguous retry must return the exact commit without another mutation.');
ready_spool_assert_redacted($ambiguousRetry, $root, array('normal.txt'));

// The ready association checks producer identity, lifecycle, references,
// revisions, manifest, totals, quotas, ordinals, entry fingerprints, and
// completion independently; every malformed response remains finite and
// path-free.
ready_spool_spool_case($allowlist, $sourceUuid, $scanRef, 'library', 'spool_v1_cccccccc-cccc-4ccc-8ccc-cccccccccccc', static function (array &$response): void {
    $response['spool']['producer_kind'] = 'spoofed';
}, 'unavailable', 'transient_failure', $root);
ready_spool_spool_case($allowlist, $sourceUuid, $scanRef, 'library', 'spool_v1_dddddddd-dddd-4ddd-8ddd-dddddddddddd', static function (array &$response): void {
    $response['spool']['lifecycle_state'] = 'ingesting';
}, 'conflict', 'conflict', $root);
ready_spool_spool_case($allowlist, $sourceUuid, $scanRef, 'library', 'spool_v1_eeeeeeee-eeee-4eee-8eee-eeeeeeeeeeee', static function (array &$response): void {
    $response['spool']['lifecycle_state'] = 'purged';
}, 'conflict', 'conflict', $root);
ready_spool_spool_case($allowlist, $sourceUuid, $scanRef, 'library', 'spool_v1_ffffffff-ffff-4fff-8fff-ffffffffffff', static function (array &$response): void {
    $response['spool']['spool_ref'] = 'spool_v1_12121212-1212-4121-8121-121212121212';
}, 'conflict', 'conflict', $root);
ready_spool_spool_case($allowlist, $sourceUuid, $scanRef, 'library', 'spool_v1_13131313-1313-4313-8313-131313131313', static function (array &$response): void {
    $response['spool']['revision'] = 4;
}, 'conflict', 'conflict', $root);
ready_spool_spool_case($allowlist, $sourceUuid, $scanRef, 'library', 'spool_v1_14141414-1414-4414-8414-141414141414', static function (array &$response): void {
    $response['spool']['manifest_fingerprint'] = str_repeat('c', 64);
}, 'conflict', 'conflict', $root);
ready_spool_spool_case($allowlist, $sourceUuid, $scanRef, 'library', 'spool_v1_15151515-1515-4515-8515-151515151515', static function (array &$response): void {
    $response['spool']['expected_entry_count'] = 2;
    $response['spool']['persisted_entry_count'] = 2;
}, 'conflict', 'conflict', $root);
ready_spool_spool_case($allowlist, $sourceUuid, $scanRef, 'library', 'spool_v1_16161616-1616-4616-8616-161616161616', static function (array &$response): void {
    $response['spool']['entry_quota'] = 0;
}, 'unavailable', 'transient_failure', $root);
ready_spool_spool_case($allowlist, $sourceUuid, $scanRef, 'library', 'spool_v1_17171717-1717-4717-8717-171717171717', static function (array &$response): void {
    $response['spool']['entry_quota'] = 1;
    $response['spool']['expected_entry_count'] = 2;
    $response['spool']['persisted_entry_count'] = 2;
    $response['spool']['expected_byte_count'] = 12;
    $response['spool']['persisted_byte_count'] = 12;
}, 'conflict', 'conflict', $root);
ready_spool_spool_case($allowlist, $sourceUuid, $scanRef, 'library', 'spool_v1_27272727-2727-4727-8727-272727272727', static function (array &$response): void {
    $response['spool']['byte_quota'] = 1;
}, 'conflict', 'conflict', $root);
ready_spool_spool_case($allowlist, $sourceUuid, $scanRef, 'library', 'spool_v1_28282828-2828-4828-8828-282828282828', static function (array &$response): void {
    $response['spool']['created_at'] = '2026-08-26 00:00:01';
}, 'conflict', 'conflict', $root);
ready_spool_spool_case($allowlist, $sourceUuid, $scanRef, 'library', 'spool_v1_29292929-2929-4929-8929-292929292929', static function (array &$response): void {
    $response['spool']['updated_at'] = '2026-08-26 00:00:01';
}, 'conflict', 'conflict', $root);
ready_spool_spool_case($allowlist, $sourceUuid, $scanRef, 'library', 'spool_v1_18181818-1818-4818-8818-181818181818', static function (array &$response): void {
    $response['page']['entries'][0]['ordinal'] = 2;
}, 'conflict', 'conflict', $root);
ready_spool_spool_case($allowlist, $sourceUuid, $scanRef, 'library', 'spool_v1_19191919-1919-4919-8919-191919191919', static function (array &$response): void {
    $response['page']['entries'][0]['entry_fingerprint'] = str_repeat('c', 64);
}, 'conflict', 'conflict', $root);
ready_spool_spool_case($allowlist, $sourceUuid, $scanRef, 'library', 'spool_v1_20202020-2020-4020-8020-202020202020', static function (array &$response): void {
    $response['page']['complete'] = false;
}, 'conflict', 'conflict', $root);
ready_spool_spool_case($allowlist, $sourceUuid, $scanRef, 'library', 'spool_v1_21212121-2121-4121-8121-212121212121', static function (array &$response): void {
    $response = array('schema_version' => 1, 'state' => 'unavailable', 'spool' => null, 'page' => null, 'reason_code' => 'transient_failure');
}, 'unavailable', 'transient_failure', $root);

// The final directory proof runs after node proofs so a root identity change
// during the last lstat cannot race the atomic apply. A file change is also
// detected at that final node proof.
$directoryDriftFixture = ready_spool_fixture($allowlist, $sourceUuid, $scanRef, 'library', null, array('normal.txt'), 'spool_v1_23232323-2323-4323-8323-232323232323');
$directoryDriftCalls = 0;
$directoryDriftEnumerator = new Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator(
    $sourceUuid,
    1,
    'library',
    $allowlist,
    $directoryDriftFixture['scan'],
    $directoryDriftFixture['spool'],
    array(
        'lstat' => static function (string $path) use (&$directoryDriftCalls, $root): array {
            $stat = @lstat($path);
            if ($path === $root . '/normal.txt') {
                ++$directoryDriftCalls;
                if (2 === $directoryDriftCalls) {
                    chmod($root, 0701);
                }
            }
            return $stat;
        },
    )
);
$directoryDriftResult = $directoryDriftEnumerator->enumerate_page($directoryDriftFixture['request']);
chmod($root, 0700);
ready_spool_assert('conflict' === $directoryDriftResult['state'] && 0 === $directoryDriftFixture['scan']->apply_calls, 'A directory identity drift immediately before apply must conflict.');
ready_spool_assert_redacted($directoryDriftResult, $root, array('normal.txt'));

$nodeDriftFixture = ready_spool_fixture($allowlist, $sourceUuid, $scanRef, 'library', null, array('normal.txt'), 'spool_v1_24242424-2424-4424-8424-242424242424');
$nodeDriftCalls = 0;
$nodeDriftEnumerator = new Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator(
    $sourceUuid,
    1,
    'library',
    $allowlist,
    $nodeDriftFixture['scan'],
    $nodeDriftFixture['spool'],
    array(
        'lstat' => static function (string $path) use (&$nodeDriftCalls, $root): array {
            if ($path === $root . '/normal.txt') {
                ++$nodeDriftCalls;
                if (2 === $nodeDriftCalls) {
                    file_put_contents($path, 'changed-node');
                }
            }
            return @lstat($path);
        },
    )
);
$nodeDriftResult = $nodeDriftEnumerator->enumerate_page($nodeDriftFixture['request']);
ready_spool_assert('conflict' === $nodeDriftResult['state'] && 0 === $nodeDriftFixture['scan']->apply_calls, 'A node identity drift immediately before apply must conflict.');
ready_spool_assert_redacted($nodeDriftResult, $root, array('normal.txt'));

$postconditionFixture = ready_spool_fixture($allowlist, $sourceUuid, $scanRef, 'library', null, array('normal.txt'), 'spool_v1_25252525-2525-4525-8525-252525252525');
$badAppliedSession = $postconditionFixture['scan']->session;
$badAppliedSession['lifecycle_state'] = 'active';
$badAppliedSession['revision'] = 2;
$badAppliedSession['counts'] = array('examined_count' => 0, 'observed_count' => 0, 'finding_count' => 0);
$postconditionFixture['scan']->apply_override = array('schema_version' => 1, 'state' => 'ok', 'session' => $badAppliedSession, 'reason_code' => 'accepted');
$postconditionResult = $postconditionFixture['enumerator']->enumerate_page($postconditionFixture['request']);
ready_spool_assert('unavailable' === $postconditionResult['state'] && 'transient_failure' === $postconditionResult['reason_code'] && 1 === $postconditionFixture['scan']->apply_calls, 'An apply postcondition mismatch must be unavailable after exactly one CAS call.');
ready_spool_assert_redacted($postconditionResult, $root, array('normal.txt'));

foreach (array(0, 101, '1') as $invalidLimit) {
    $limitFixture = ready_spool_fixture($allowlist, $sourceUuid, $scanRef, 'library', null, array('normal.txt'), 'spool_v1_26262626-2626-4626-8626-262626262626');
    $limitFixture['request']['limit'] = $invalidLimit;
    $limitResult = $limitFixture['enumerator']->enumerate_page($limitFixture['request']);
    ready_spool_assert('failed' === $limitResult['state'] && 'invalid_request' === $limitResult['reason_code'] && 0 === $limitFixture['spool']->load_calls, 'Invalid page limits must be rejected before any store call.');
}

$maxRevisionFixture = ready_spool_fixture($allowlist, $sourceUuid, $scanRef, 'library', null, array('normal.txt'), 'spool_v1_31313131-3131-4131-8131-313131313131');
$maxRevisionFixture['request']['expected_revision'] = 9007199254740991;
$maxRevisionResult = $maxRevisionFixture['enumerator']->enumerate_page($maxRevisionFixture['request']);
ready_spool_assert('failed' === $maxRevisionResult['state'] && 'invalid_request' === $maxRevisionResult['reason_code'] && 0 === $maxRevisionFixture['spool']->load_calls, 'A revision with no representable replay successor must be rejected before store I/O.');

$clearCalls = 0;
$nativeCalls = 0;
$purityAllowlist = new Free_Library_Local_Mount_Allowlist(
    array('library' => $root),
    array(
        'clearstatcache' => static function () use (&$clearCalls): void {
            ++$clearCalls;
        },
        'lstat' => static function (string $path) use (&$nativeCalls): array {
            ++$nativeCalls;
            return @lstat($path);
        },
    )
);
$purityScan = new Ready_Spool_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator::initial_cursor());
$puritySpool = new Ready_Spool_Fake_Spool_Store($spoolRef, $binding['fingerprint'], $binding['identity_fingerprint'], array('normal.txt'));
new Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator($sourceUuid, 1, 'library', $purityAllowlist, $purityScan, $puritySpool, array('clearstatcache' => static function (): void {}, 'lstat' => static function (): bool { return false; }));
ready_spool_assert(0 === $clearCalls && 0 === $nativeCalls, 'Constructor dependency validation must perform no filesystem I/O.');
$enumeratorSource = file_get_contents(dirname(__DIR__) . '/free-library/includes/core/class-free-library-local-mount-ready-spool-scan-enumerator.php');
foreach (array('opendir(', 'readdir(', 'fopen(', 'file_get_contents(', 'readfile(') as $forbiddenCall) {
    ready_spool_assert(false === strpos($enumeratorSource, $forbiddenCall), 'The detached enumerator must not list directories or open file bytes.');
}

try {
    new Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator($sourceUuid, 1, 'library', $allowlist, $scan, $spool, array('opendir' => static function (): void {}));
    ready_spool_assert(false, 'Directory listing seams must not be accepted by the cursor-v3 constructor.');
} catch (InvalidArgumentException $expected) {
}

$busyFixture = ready_spool_fixture($allowlist, $sourceUuid, $scanRef, 'library', null, array('normal.txt'), 'spool_v1_cdcdcdcd-cdcd-4dcd-8dcd-cdcdcdcdcdcd');
$busyFixture['scan']->apply_override = array('schema_version' => 1, 'state' => 'conflict', 'session' => null, 'active_scan_ref' => 'scan_v1_activeholder', 'reason_code' => 'scan_in_progress');
$busyResult = $busyFixture['enumerator']->enumerate_page($busyFixture['request']);
ready_spool_assert('conflict' === $busyResult['state'] && 'scan_in_progress' === $busyResult['reason_code'] && 'scan_v1_activeholder' === ($busyResult['active_scan_ref'] ?? null) && null === $busyResult['session'], 'A store scan_in_progress failure reaches the caller with its state, reason and active_scan_ref.');
$staleFixture = ready_spool_fixture($allowlist, $sourceUuid, $scanRef, 'library', null, array('normal.txt'), 'spool_v1_cececece-cece-4ece-8ece-cececececece');
$staleFixture['scan']->apply_override = array('schema_version' => 1, 'state' => 'conflict', 'session' => null, 'active_scan_ref' => null, 'reason_code' => 'stale_session');
$staleResult = $staleFixture['enumerator']->enumerate_page($staleFixture['request']);
ready_spool_assert('conflict' === $staleResult['state'] && 'stale_session' === $staleResult['reason_code'] && array_key_exists('active_scan_ref', $staleResult) && null === $staleResult['active_scan_ref'], 'A store stale_session failure reaches the caller with its state and reason.');

$failedFixture = ready_spool_fixture($allowlist, $sourceUuid, $scanRef, 'library', null, array('normal.txt'), 'spool_v1_cfcfcfcf-cfcf-4fcf-8fcf-cfcfcfcfcfcf');
$failedFixture['scan']->session['lifecycle_state'] = 'failed';
$failedFixture['scan']->session['revision'] = 3;
$failedFixture['scan']->session['updated_at'] = '2026-08-26 00:00:01';
$failedFixture['scan']->session['completed_at'] = '2026-08-26 00:00:01';
$failedResult = $failedFixture['enumerator']->enumerate_page($failedFixture['request']);
ready_spool_assert('conflict' === $failedResult['state'] && 'conflict' === $failedResult['reason_code'] && null === $failedResult['session'] && 0 === $failedFixture['scan']->apply_calls, 'A failed session descriptor is rejected as a conflict rather than a transient failure.');

unlink($root . '/link');
unlink($root . '/normal.txt');
unlink($root . '/space name.txt');
unlink($root . '/-leading-dash.txt');
unlink($root . "/\xC3\x28");
unlink($unreadablePath);
rmdir($root . '/nested');
rmdir($root);
fwrite(STDOUT, "Ready-spool cursor-v3 acceptance tests passed.\n");

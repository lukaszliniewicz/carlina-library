<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/fake-wordpress/');

require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-source-canonical-json.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-local-mount-allowlist.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-local-mount-scan-enumerator.php';

function local_enumerator_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function local_enumerator_cursor_fingerprint(array $cursor): string
{
    $encoded = Free_Library_Source_Canonical_JSON::encode($cursor);
    local_enumerator_assert('accepted' === $encoded['state'], 'The disposable cursor must be canonical.');
    return $encoded['fingerprint'];
}

function local_enumerator_remove_tree(string $root): void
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
                local_enumerator_remove_tree($path);
            } else {
                unlink($path);
            }
        }
    }
    rmdir($root);
}

final class Local_Enumerator_Fake_Scan_Store
{
    public array $session;
    public array $cursor;
    public array $applied = array();
    public int $apply_calls = 0;
	public ?array $inspect_override = null;
	public ?array $apply_override = null;

    public function __construct(string $scanRef, string $sourceUuid, int $generation, array $cursor)
    {
        $this->cursor = $cursor;
        $this->session = array(
            'scan_ref' => $scanRef,
            'source_uuid' => $sourceUuid,
            'source_configuration_generation' => $generation,
            'traversal_contract_version' => 2,
            'traversal_policy_fingerprint' => Free_Library_Local_Mount_Scan_Enumerator::traversal_policy_fingerprint(),
            'lifecycle_state' => 'prepared',
            'revision' => 1,
            'cursor_fingerprint' => local_enumerator_cursor_fingerprint($cursor),
            'counts' => array('examined_count' => 0, 'observed_count' => 0, 'finding_count' => 0),
            'created_by' => 7,
            'updated_by' => 7,
            'created_at' => '2026-08-25 00:00:00',
            'updated_at' => '2026-08-25 00:00:00',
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

    public function load_cursor(array $request): array
    {
        if ($request['revision'] !== $this->session['revision'] || $request['cursor_fingerprint'] !== $this->session['cursor_fingerprint']) {
            return array('schema_version' => 1, 'state' => 'conflict', 'session' => null, 'active_scan_ref' => null, 'reason_code' => 'conflict');
        }
        return array('schema_version' => 1, 'state' => 'ok', 'cursor' => $this->cursor, 'cursor_fingerprint' => $this->session['cursor_fingerprint'], 'reason_code' => 'accepted');
    }

    public function apply_discovery_page(array $request): array
    {
        ++$this->apply_calls;
        local_enumerator_assert(9 === count($request), 'The enumerator must submit the exact mixed-page command shape.');
        local_enumerator_assert($request['expected_revision'] === $this->session['revision'], 'The enumerator must retain the exact session revision.');
        local_enumerator_assert($request['expected_cursor_fingerprint'] === $this->session['cursor_fingerprint'], 'The enumerator must retain the exact cursor fingerprint.');
        local_enumerator_assert($request['expected_counts'] === $this->session['counts'], 'The enumerator must retain exact counters.');
        local_enumerator_assert(count($request['observations']) + count($request['findings']) <= 100, 'The enumerator must respect the mixed-page bound.');
        $this->applied[] = $request;
        $this->cursor = $request['next_cursor'];
        $this->session['cursor_fingerprint'] = local_enumerator_cursor_fingerprint($this->cursor);
        ++$this->session['revision'];
        $this->session['lifecycle_state'] = 'active';
        $this->session['updated_by'] = $request['actor'];
        $this->session['counts']['examined_count'] += count($request['observations']) + count($request['findings']);
        $this->session['counts']['observed_count'] += count($request['observations']);
        $this->session['counts']['finding_count'] += count($request['findings']);
		if (null !== $this->apply_override) {
			return $this->apply_override;
		}
        return $this->result();
    }

    private function result(): array
    {
        return array('schema_version' => 1, 'state' => 'ok', 'session' => $this->session, 'reason_code' => 'accepted');
    }
}

$root = sys_get_temp_dir() . '/free-library-local-enumerator-' . bin2hex(random_bytes(8));
local_enumerator_assert(mkdir($root, 0700), 'The disposable scan root must be created.');
local_enumerator_assert(mkdir($root . '/nested', 0700), 'The nested disposable directory must be created.');
local_enumerator_assert(false !== file_put_contents($root . '/b.txt', 'b'), 'The second root file must be created.');
local_enumerator_assert(false !== file_put_contents($root . '/a.txt', 'a'), 'The first root file must be created.');
local_enumerator_assert(false !== file_put_contents($root . '/nested/z.txt', 'z'), 'The nested file must be created.');
local_enumerator_assert(symlink($root . '/a.txt', $root . '/link'), 'The disposable symlink must be created.');

$sourceUuid = '9b6d3a2b-7072-4f2a-9dd6-1fb9ddd7ec93';
$scanRef = 'scan_v1_abcdefgh';
$allowlist = new Free_Library_Local_Mount_Allowlist(array('library' => $root));
$store = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor());
$enumerator = new Free_Library_Local_Mount_Scan_Enumerator($sourceUuid, 1, 'library', $allowlist, $store);

for ($page = 0; $page < 8 && array() !== $store->cursor['frames']; ++$page) {
    $result = $enumerator->enumerate_page(array(
        'schema_version' => 1,
        'scan_ref' => $scanRef,
        'expected_revision' => $store->session['revision'],
        'expected_cursor_fingerprint' => $store->session['cursor_fingerprint'],
        'actor' => 7,
        'limit' => 1,
    ));
    local_enumerator_assert('ok' === $result['state'], 'A bounded page over a disposable mount must be accepted.');
}
local_enumerator_assert(array() === $store->cursor['frames'], 'DFS enumeration must reach the exact completed cursor.');
$submitted = array();
foreach ($store->applied as $request) {
    foreach ($request['observations'] as $observation) {
        $submitted[] = $observation['source_locator'];
        local_enumerator_assert('application/octet-stream' === $observation['media_type'] && is_int($observation['size_bytes']) && null === $observation['checksum_fingerprint'], 'Regular files must produce stat-only octet-stream observations.');
    }
}
local_enumerator_assert(array('a.txt', 'b.txt', 'nested/z.txt') === $submitted, 'Enumeration must use bytewise DFS order across root and nested files.');
$findingReasons = array();
foreach ($store->applied as $request) {
    foreach ($request['findings'] as $finding) {
        $findingReasons[] = $finding['reason_code'];
        local_enumerator_assert(64 === strlen($finding['entry_fingerprint']) && 64 === strlen($finding['evidence_fingerprint']), 'Findings must expose only opaque exact fingerprints.');
        $serialized = json_encode($finding, JSON_THROW_ON_ERROR);
		local_enumerator_assert(false === strpos($serialized, $root), 'Findings must never expose a local path.');
    }
}
local_enumerator_assert(array('symlink') === $findingReasons, 'Symlinks must become non-reversible findings rather than observations.');

$replayCalls = $store->apply_calls;
$completed = $enumerator->enumerate_page(array(
    'schema_version' => 1,
    'scan_ref' => $scanRef,
    'expected_revision' => $store->session['revision'],
    'expected_cursor_fingerprint' => $store->session['cursor_fingerprint'],
    'actor' => 7,
    'limit' => 1,
));
local_enumerator_assert('conflict' === $completed['state'] && $replayCalls === $store->apply_calls, 'An already completed cursor must not create a zero-progress page.');

$hostileStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor());
$hostileStore->inspect_override = array('schema_version' => 1, 'state' => 'ok', 'session' => array('configured_path' => $root), 'reason_code' => 'accepted');
$hostileEnumerator = new Free_Library_Local_Mount_Scan_Enumerator($sourceUuid, 1, 'library', $allowlist, $hostileStore);
$hostileResult = $hostileEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $hostileStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1));
local_enumerator_assert('unavailable' === $hostileResult['state'] && null === $hostileResult['session'] && 'transient_failure' === $hostileResult['reason_code'] && 0 === $hostileStore->apply_calls && false === strpos(json_encode($hostileResult, JSON_THROW_ON_ERROR), $root), 'A malformed successful store descriptor must become one redacted finite failure before traversal.');
$hostileStore->inspect_override = array('schema_version' => 1, 'state' => 'conflict', 'session' => array('configured_path' => $root), 'active_scan_ref' => null, 'reason_code' => 'conflict');
$hostileNonOk = $hostileEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $hostileStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1));
local_enumerator_assert('unavailable' === $hostileNonOk['state'] && null === $hostileNonOk['session'] && false === strpos(json_encode($hostileNonOk, JSON_THROW_ON_ERROR), $root), 'A non-ok store result carrying a session must be rejected rather than reflected.');

$foreignContractStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor());
$foreignContractStore->session['traversal_contract_version'] = 1;
$foreignContractEnumerator = new Free_Library_Local_Mount_Scan_Enumerator($sourceUuid, 1, 'library', $allowlist, $foreignContractStore);
$foreignContractResult = $foreignContractEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $foreignContractStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1));
local_enumerator_assert('conflict' === $foreignContractResult['state'] && 'conflict' === $foreignContractResult['reason_code'] && null === $foreignContractResult['session'] && 0 === $foreignContractStore->apply_calls, 'A structurally valid v1 traversal session must remain a zero-write foreign-contract conflict.');

$foreignPolicyStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor());
$foreignPolicyStore->session['traversal_policy_fingerprint'] = hash('sha256', 'foreign-policy');
$foreignPolicyEnumerator = new Free_Library_Local_Mount_Scan_Enumerator($sourceUuid, 1, 'library', $allowlist, $foreignPolicyStore);
$foreignPolicyResult = $foreignPolicyEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $foreignPolicyStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1));
local_enumerator_assert('conflict' === $foreignPolicyResult['state'] && 'conflict' === $foreignPolicyResult['reason_code'] && null === $foreignPolicyResult['session'] && 0 === $foreignPolicyStore->apply_calls, 'A structurally valid foreign-policy session must remain a zero-write conflict.');

$unrelatedStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor());
$unrelatedSession = $unrelatedStore->session;
$unrelatedSession['lifecycle_state'] = 'active';
$unrelatedSession['revision'] = 2;
$unrelatedSession['counts'] = array('examined_count' => 1, 'observed_count' => 1, 'finding_count' => 0);
$unrelatedStore->apply_override = array('schema_version' => 1, 'state' => 'ok', 'session' => $unrelatedSession, 'reason_code' => 'accepted');
$unrelatedEnumerator = new Free_Library_Local_Mount_Scan_Enumerator($sourceUuid, 1, 'library', $allowlist, $unrelatedStore);
$unrelatedResult = $unrelatedEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $unrelatedStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1));
local_enumerator_assert('unavailable' === $unrelatedResult['state'] && null === $unrelatedResult['session'] && 'transient_failure' === $unrelatedResult['reason_code'], 'A structurally valid store success must match the exact submitted page postcondition.');

$componentStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor());
$componentName = str_repeat('c', 256);
$componentRead = false;
$componentEnumerator = new Free_Library_Local_Mount_Scan_Enumerator(
    $sourceUuid,
    1,
    'library',
    $allowlist,
    $componentStore,
    array(
        'opendir' => static function (): object { return new stdClass(); },
        'readdir' => static function () use (&$componentRead, $componentName) {
            if (!$componentRead) {
                $componentRead = true;
                return $componentName;
            }
            return false;
        },
        'closedir' => static function (): void {},
    )
);
$componentResult = $componentEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $componentStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1));
local_enumerator_assert('ok' === $componentResult['state'] && 'component_too_long' === $componentStore->applied[0]['findings'][0]['reason_code'] && 256 === strlen(base64_decode(strtr($componentStore->cursor['frames'][0]['after_name_b64url'] . '==', '-_', '+/'), true)), 'Cursor v2 must advance deterministically through a 256-byte component finding.');

$invalidRoot = sys_get_temp_dir() . '/free-library-local-enumerator-invalid-' . bin2hex(random_bytes(8));
local_enumerator_assert(mkdir($invalidRoot, 0700), 'The invalid-name disposable root must be created.');
local_enumerator_assert(false !== file_put_contents($invalidRoot . "/\xC3\x28", 'x'), 'The invalid UTF-8 filename must be created.');
$invalidAllowlist = new Free_Library_Local_Mount_Allowlist(array('library' => $invalidRoot));
$invalidStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor());
$invalidEnumerator = new Free_Library_Local_Mount_Scan_Enumerator($sourceUuid, 1, 'library', $invalidAllowlist, $invalidStore);
$invalidResult = $invalidEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $invalidStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1));
local_enumerator_assert('ok' === $invalidResult['state'] && 1 === count($invalidStore->applied[0]['findings']) && 'invalid_utf8' === $invalidStore->applied[0]['findings'][0]['reason_code'], 'Invalid UTF-8 must take precedence as a path-free finding.');

$boundRoot = sys_get_temp_dir() . '/free-library-local-enumerator-bound-' . bin2hex(random_bytes(8));
local_enumerator_assert(mkdir($boundRoot, 0700), 'The resource-bound disposable root must be created.');
$boundAllowlist = new Free_Library_Local_Mount_Allowlist(array('library' => $boundRoot));
$directoryLimitStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor());
$directoryNames = array();
for ($i = 0; $i <= Free_Library_Local_Mount_Scan_Enumerator::MAX_DIRECTORY_ENTRIES; ++$i) {
    $directoryNames[] = 'n' . str_pad((string) $i, 6, '0', STR_PAD_LEFT);
}
$directoryPosition = 0;
$directoryLimitEnumerator = new Free_Library_Local_Mount_Scan_Enumerator(
    $sourceUuid,
    1,
    'library',
    $boundAllowlist,
    $directoryLimitStore,
    array(
        'opendir' => static function (): object { return new stdClass(); },
        'readdir' => static function () use (&$directoryNames, &$directoryPosition) {
            return $directoryPosition < count($directoryNames) ? $directoryNames[$directoryPosition++] : false;
        },
        'closedir' => static function (): void {},
    )
);
$directoryLimit = $directoryLimitEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $directoryLimitStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1));
local_enumerator_assert('failed' === $directoryLimit['state'] && 'directory_limit' === $directoryLimit['reason_code'] && 0 === $directoryLimitStore->apply_calls, 'An over-limit directory must make no checkpoint write.');

// A folder above is listed once for a page, unless both listings together would hold too many names.
local_enumerator_assert(mkdir($boundRoot . '/a', 0700) && false !== file_put_contents($boundRoot . '/a/one', 'x'), 'The nested disposable folder must be created.');
$rootListings = static function (int $more) use ($boundRoot, $boundAllowlist, $scanRef, $sourceUuid): array {
    $store = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor());
    $names = array_merge(array('a'), array_map(static fn(int $n): string => 'n' . str_pad((string) $n, 6, '0', STR_PAD_LEFT), 0 < $more ? range(1, $more) : array()));
    $opened = 0;
    $enumerator = new Free_Library_Local_Mount_Scan_Enumerator($sourceUuid, 1, 'library', $boundAllowlist, $store, array(
        'opendir' => static function (string $path) use ($boundRoot, $names, &$opened): object {
            $root = $path === realpath($boundRoot);
            $opened += $root ? 1 : 0;
            return new ArrayIterator($root ? $names : array('one'));
        },
        'readdir' => static function (object $handle) {
            $name = $handle->valid() ? $handle->current() : false;
            $handle->next();
            return $name;
        },
        'closedir' => static function (): void {},
    ));
    $result = $enumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $store->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 2));
    return array($result['state'], count($store->applied[0]['observations']), count($store->applied[0]['findings']), $opened);
};
local_enumerator_assert(array('ok', 1, 1, 1) === $rootListings(3), 'The listing of the folder above serves the page.');
local_enumerator_assert(array('ok', 1, 1, 2) === $rootListings(Free_Library_Local_Mount_Scan_Enumerator::MAX_DIRECTORY_ENTRIES - 1), 'Too many names together: the folder above is listed again, and the page is the same.');
unlink($boundRoot . '/a/one');
rmdir($boundRoot . '/a');

$entryLimitStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor());
$entryLimitName = str_repeat('x', 4097);
$entryLimitRead = false;
$entryLimitEnumerator = new Free_Library_Local_Mount_Scan_Enumerator(
    $sourceUuid,
    1,
    'library',
    $boundAllowlist,
    $entryLimitStore,
    array(
        'opendir' => static function (): object { return new stdClass(); },
        'readdir' => static function () use (&$entryLimitRead, $entryLimitName) {
            if (!$entryLimitRead) {
                $entryLimitRead = true;
                return $entryLimitName;
            }
            return false;
        },
        'closedir' => static function (): void {},
    )
);
$entryLimit = $entryLimitEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $entryLimitStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1));
local_enumerator_assert('failed' === $entryLimit['state'] && 'entry_name_limit' === $entryLimit['reason_code'] && 0 === $entryLimitStore->apply_calls, 'An unrepresentable entry name must make no checkpoint write.');

$specialStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor());
$specialRead = false;
$specialEnumerator = new Free_Library_Local_Mount_Scan_Enumerator(
    $sourceUuid,
    1,
    'library',
    $boundAllowlist,
    $specialStore,
    array(
        'opendir' => static function (): object { return new stdClass(); },
        'readdir' => static function () use (&$specialRead) {
            if (!$specialRead) {
                $specialRead = true;
                return 'device-like';
            }
            return false;
        },
        'closedir' => static function (): void {},
        'lstat' => static function (string $path): array {
            return array('dev' => 1, 'ino' => 99, 'mode' => 0010000, 'size' => 0, 'mtime' => 1);
        },
    )
);
$specialResult = $specialEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $specialStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1));
local_enumerator_assert('ok' === $specialResult['state'] && 'not_regular_file' === $specialStore->applied[0]['findings'][0]['reason_code'], 'A stable non-regular child must become the finite not-regular-file finding.');

$unsafeStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor());
$unsafeRead = false;
$unsafeEnumerator = new Free_Library_Local_Mount_Scan_Enumerator(
    $sourceUuid,
    1,
    'library',
    $boundAllowlist,
    $unsafeStore,
    array(
        'opendir' => static function (): object { return new stdClass(); },
        'readdir' => static function () use (&$unsafeRead) {
            if (!$unsafeRead) {
                $unsafeRead = true;
                return "\x01unsafe";
            }
            return false;
        },
        'closedir' => static function (): void {},
    )
);
$unsafeResult = $unsafeEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $unsafeStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1));
local_enumerator_assert('ok' === $unsafeResult['state'] && 'unsafe_locator' === $unsafeStore->applied[0]['findings'][0]['reason_code'] && false === strpos(json_encode($unsafeResult, JSON_THROW_ON_ERROR), "\x01unsafe"), 'A valid-UTF-8 unsafe child name must be a path-free unsafe-locator finding.');

$unreadableRoot = sys_get_temp_dir() . '/free-library-local-enumerator-unreadable-' . bin2hex(random_bytes(8));
local_enumerator_assert(mkdir($unreadableRoot, 0700), 'The unreadable disposable root must be created.');
local_enumerator_assert(false !== file_put_contents($unreadableRoot . '/locked.txt', 'locked'), 'The unreadable disposable file must be created.');
$unreadableAllowlist = new Free_Library_Local_Mount_Allowlist(
    array('library' => $unreadableRoot),
    array(
        'is_readable' => static function (string $path) use ($unreadableRoot): bool {
            return $path !== $unreadableRoot . '/locked.txt' && is_readable($path);
        },
    )
);
$unreadableStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor());
$unreadableEnumerator = new Free_Library_Local_Mount_Scan_Enumerator($sourceUuid, 1, 'library', $unreadableAllowlist, $unreadableStore);
$unreadableResult = $unreadableEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $unreadableStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1));
local_enumerator_assert('ok' === $unreadableResult['state'] && 'unreadable' === $unreadableStore->applied[0]['findings'][0]['reason_code'], 'A stable regular file rejected by the containment readability seam must become unreadable.');

$driftRoot = sys_get_temp_dir() . '/free-library-local-enumerator-drift-' . bin2hex(random_bytes(8));
local_enumerator_assert(mkdir($driftRoot, 0700), 'The identity-drift disposable root must be created.');
local_enumerator_assert(false !== file_put_contents($driftRoot . '/drift.txt', 'drift'), 'The identity-drift disposable file must be created.');
$driftAllowlist = new Free_Library_Local_Mount_Allowlist(array('library' => $driftRoot));
$driftStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor());
$driftChecks = 0;
$driftEnumerator = new Free_Library_Local_Mount_Scan_Enumerator(
    $sourceUuid,
    1,
    'library',
    $driftAllowlist,
    $driftStore,
    array(
        'lstat' => static function (string $path) use ($driftRoot, &$driftChecks) {
            $stat = lstat($path);
            if ($path === $driftRoot . '/drift.txt') {
                ++$driftChecks;
                if (2 === $driftChecks && is_array($stat)) {
                    ++$stat['ino'];
                }
            }
            return $stat;
        },
    )
);
$driftResult = $driftEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $driftStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1));
local_enumerator_assert('conflict' === $driftResult['state'] && 'conflict' === $driftResult['reason_code'] && null === $driftResult['session'] && 0 === $driftStore->apply_calls, 'A node identity drift discovered in the final pre-write proof must abort the whole page.');

$preflight = new ReflectionMethod(Free_Library_Local_Mount_Scan_Enumerator::class, 'preflight_finding');
$overlongLocator = str_repeat('l', Free_Library_Local_Mount_Allowlist::MAX_LOCATOR_BYTES + 1);
local_enumerator_assert('locator_too_long' === $preflight->invoke(null, 'leaf', $overlongLocator), 'The pure classifier must identify a locator beyond the durable limit.');
local_enumerator_assert('component_too_long' === $preflight->invoke(null, str_repeat('c', Free_Library_Local_Mount_Allowlist::MAX_COMPONENT_BYTES + 1), $overlongLocator), 'Component length must take precedence over an overlong locator.');
local_enumerator_assert('invalid_utf8' === $preflight->invoke(null, "\xC3\x28", $overlongLocator), 'Invalid UTF-8 must take precedence over all later locator classifications.');

$depthRoot = sys_get_temp_dir() . '/free-library-local-enumerator-depth-' . bin2hex(random_bytes(8));
local_enumerator_assert(mkdir($depthRoot, 0700), 'The depth-bound disposable root must be created.');
$depthCursor = Free_Library_Local_Mount_Scan_Enumerator::initial_cursor();
$depthPath = '';
for ($i = 1; $i <= 63; ++$i) {
    $depthPath .= ('' === $depthPath ? '' : '/') . 'd' . $i;
    local_enumerator_assert(mkdir($depthRoot . '/' . $depthPath, 0700), 'Each disposable depth directory must be created.');
    $depthCursor['frames'][] = array('directory' => $depthPath, 'after_name_b64url' => null);
}
local_enumerator_assert(mkdir($depthRoot . '/' . $depthPath . '/next', 0700), 'The depth-overflow child directory must be created.');
$depthAllowlist = new Free_Library_Local_Mount_Allowlist(array('library' => $depthRoot));
$depthStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, $depthCursor);
$depthEnumerator = new Free_Library_Local_Mount_Scan_Enumerator($sourceUuid, 1, 'library', $depthAllowlist, $depthStore);
$depthResult = $depthEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $depthStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1));
local_enumerator_assert('failed' === $depthResult['state'] && 'traversal_depth_limit' === $depthResult['reason_code'] && 0 === $depthStore->apply_calls, 'A 65th traversal frame must make no checkpoint write.');

$visitRoot = sys_get_temp_dir() . '/free-library-local-enumerator-visits-' . bin2hex(random_bytes(8));
local_enumerator_assert(mkdir($visitRoot, 0700), 'The visit-bound disposable root must be created.');
$visitCursor = Free_Library_Local_Mount_Scan_Enumerator::initial_cursor();
$visitPath = '';
for ($i = 1; $i <= 33; ++$i) {
    $visitPath .= ('' === $visitPath ? '' : '/') . 'v' . $i;
    local_enumerator_assert(mkdir($visitRoot . '/' . $visitPath, 0700), 'Each disposable visit directory must be created.');
	$visitCursor['frames'][count($visitCursor['frames']) - 1]['after_name_b64url'] = rtrim(strtr(base64_encode('v' . $i), '+/', '-_'), '=');
    $visitCursor['frames'][] = array('directory' => $visitPath, 'after_name_b64url' => null);
}
$visitAllowlist = new Free_Library_Local_Mount_Allowlist(array('library' => $visitRoot));
$visitStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, $visitCursor);
$visitEnumerator = new Free_Library_Local_Mount_Scan_Enumerator($sourceUuid, 1, 'library', $visitAllowlist, $visitStore);
$visitResult = $visitEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $visitStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1));
local_enumerator_assert('ok' === $visitResult['state'] && 1 === $visitStore->apply_calls && 0 === count($visitStore->applied[0]['observations']) && 0 === count($visitStore->applied[0]['findings']) && 2 === count($visitStore->cursor['frames']), 'Thirty-two empty directory visits must checkpoint exact cursor-only progress.');

$raceStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor());
$raceCalls = 0;
$raceEnumerator = new Free_Library_Local_Mount_Scan_Enumerator(
    $sourceUuid,
    1,
    'library',
    $allowlist,
    $raceStore,
    array(
        'lstat' => static function (string $path) use (&$raceCalls) {
            ++$raceCalls;
            if (str_ends_with($path, '/a.txt')) {
                return false;
            }
            return lstat($path);
        },
    )
);
$raceResult = $raceEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $raceStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1));
local_enumerator_assert('ok' === $raceResult['state'] && 'vanished' === $raceStore->applied[0]['findings'][0]['reason_code'], 'A vanished child with a stable parent must become the finite vanished finding.');

// The root cursor and the policy fingerprint are stored with each session: a change here refuses open scans.
local_enumerator_assert(array('schema_version' => 2, 'ordering' => 'bytewise-v1', 'frames' => array(array('directory' => null, 'after_name_b64url' => null))) === Free_Library_Local_Mount_Scan_Enumerator::initial_cursor(), 'Root-only initial cursor must stay unchanged.');
local_enumerator_assert('32c1a601bf43771f705b7ac1e8471c9af61cd2f5dd6ad6f71457d2bd84a65c0f' === Free_Library_Local_Mount_Scan_Enumerator::traversal_policy_fingerprint(), 'The root traversal policy fingerprint must change only with the policy.');

$folderTree = sys_get_temp_dir() . '/free-library-local-enumerator-folder-' . bin2hex(random_bytes(8));
local_enumerator_assert(mkdir($folderTree, 0700), 'The folder enumeration root must be created.');
local_enumerator_assert(mkdir($folderTree . '/books', 0700), 'The selected folder must be created.');
local_enumerator_assert(mkdir($folderTree . '/books/nested', 0700), 'The nested selected folder must be created.');
local_enumerator_assert(mkdir($folderTree . '/books/secret', 0700), 'The marker directory must be created.');
local_enumerator_assert(mkdir($folderTree . '/other', 0700), 'The unselected folder must be created.');
local_enumerator_assert(false !== file_put_contents($folderTree . '/books/a.txt', 'a'), 'The selected file must be created.');
local_enumerator_assert(false !== file_put_contents($folderTree . '/books/nested/b.txt', 'b'), 'The nested selected file must be created.');
local_enumerator_assert(false !== file_put_contents($folderTree . '/books/secret/!a.txt', 'a'), 'The marker sibling that sorts first must be created.');
local_enumerator_assert(false !== file_put_contents($folderTree . '/books/secret/.ncdata', 'marker'), 'The marker file must be created.');
local_enumerator_assert(false !== file_put_contents($folderTree . '/other/c.txt', 'c'), 'The unselected file must be created.');
local_enumerator_assert(false !== file_put_contents($folderTree . '/top.txt', 't'), 'The root file must be created.');

$folderAllowlist = new Free_Library_Local_Mount_Allowlist(array('library' => $folderTree));
$folderCursor = Free_Library_Local_Mount_Scan_Enumerator::initial_cursor('books');
local_enumerator_assert(array('books') === array_column($folderCursor['frames'], 'directory'), 'A folder cursor must start at the selected folder.');
local_enumerator_assert(Free_Library_Local_Mount_Scan_Enumerator::traversal_policy_fingerprint('books') !== Free_Library_Local_Mount_Scan_Enumerator::traversal_policy_fingerprint(), 'The selected folder must change the traversal policy fingerprint.');
local_enumerator_assert(Free_Library_Local_Mount_Scan_Enumerator::traversal_policy_fingerprint('books') !== Free_Library_Local_Mount_Scan_Enumerator::traversal_policy_fingerprint('other'), 'Different folders must have different traversal policy fingerprints.');
$folderStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, $folderCursor);
$folderStore->session['traversal_policy_fingerprint'] = Free_Library_Local_Mount_Scan_Enumerator::traversal_policy_fingerprint('books');
$folderEnumerator = new Free_Library_Local_Mount_Scan_Enumerator($sourceUuid, 1, 'library', $folderAllowlist, $folderStore, array(), 'books');
for ($page = 0; $page < 16 && array() !== $folderStore->cursor['frames']; ++$page) {
    $pageResult = $folderEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => $folderStore->session['revision'], 'expected_cursor_fingerprint' => $folderStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1));
    local_enumerator_assert('ok' === $pageResult['state'], 'A bounded page over a folder source must be accepted.');
}
local_enumerator_assert(array() === $folderStore->cursor['frames'], 'Folder enumeration must reach a completed cursor.');
$folderObserved = array();
$folderFindings = array();
foreach ($folderStore->applied as $request) {
    foreach ($request['observations'] as $observation) {
        $folderObserved[] = $observation['source_locator'];
        local_enumerator_assert(0 === strpos($observation['source_locator'], 'books/'), 'Every folder-source locator must lie under the selected folder.');
    }
    foreach ($request['findings'] as $finding) {
        $folderFindings[] = $finding['reason_code'];
    }
}
local_enumerator_assert(array('books/a.txt', 'books/nested/b.txt') === $folderObserved, 'Folder enumeration must emit only selected-folder files in bytewise DFS order.');
local_enumerator_assert(array('nextcloud_data_directory') === $folderFindings, 'A marker directory must be skipped with exactly one nextcloud_data_directory finding.');

$wrongFolderStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor('other'));
$wrongFolderStore->session['traversal_policy_fingerprint'] = Free_Library_Local_Mount_Scan_Enumerator::traversal_policy_fingerprint('other');
$wrongFolderEnumerator = new Free_Library_Local_Mount_Scan_Enumerator($sourceUuid, 1, 'library', $folderAllowlist, $wrongFolderStore, array(), 'books');
$wrongFolderResult = $wrongFolderEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $wrongFolderStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1));
local_enumerator_assert('conflict' === $wrongFolderResult['state'] && 0 === $wrongFolderStore->apply_calls, 'A session created for another folder must not be continued.');

$rootMarkerStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor());
$rootMarkerAllowlist = new Free_Library_Local_Mount_Allowlist(array('library' => $folderTree . '/books/secret'));
$rootMarkerEnumerator = new Free_Library_Local_Mount_Scan_Enumerator($sourceUuid, 1, 'library', $rootMarkerAllowlist, $rootMarkerStore);
$rootMarkerResult = $rootMarkerEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $rootMarkerStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 10));
local_enumerator_assert('ok' === $rootMarkerResult['state'] && 0 === count($rootMarkerStore->applied[0]['observations']) && array('nextcloud_data_directory') === array_column($rootMarkerStore->applied[0]['findings'], 'reason_code'), 'A root holding a marker must emit nothing and record one finding even when a sibling sorts before the marker.');

// A folder replaced while it is listed is a conflict, even when the listing held a marker.
$swapStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor('secret'));
$swapStore->session['traversal_policy_fingerprint'] = Free_Library_Local_Mount_Scan_Enumerator::traversal_policy_fingerprint('secret');
$swapFolder = $folderTree . '/books/secret';
local_enumerator_assert(unlink($swapFolder . '/.ncdata'), 'The marker must be absent when the page starts.');
$swapEnumerator = new Free_Library_Local_Mount_Scan_Enumerator($sourceUuid, 1, 'library', new Free_Library_Local_Mount_Allowlist(array('library' => $folderTree . '/books')), $swapStore, array(
    'opendir' => static function (string $path) use ($swapFolder) {
        touch($swapFolder . '/.ncdata');
        return opendir($path);
    },
    'closedir' => static function ($handle) use ($swapFolder): void {
        closedir($handle);
        rename($swapFolder, $swapFolder . '-old');
        mkdir($swapFolder, 0700);
    },
), 'secret');
$swapResult = $swapEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $swapStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 10));
local_enumerator_assert('conflict' === $swapResult['state'] && is_dir($swapFolder . '-old') && 0 === $swapStore->apply_calls, 'A marked folder replaced during its listing must not be recorded.');

// A saved position below a directory marked since is left, with one finding for the marked directory.
$laterRoot = $folderTree . '/later';
local_enumerator_assert(mkdir($laterRoot . '/cloud/deep', 0700, true), 'The later fixture folders must be created.');
foreach (array('a.txt', 'cloud/deep/1.txt', 'cloud/deep/2.txt', 'z.txt') as $laterFile) {
    local_enumerator_assert(false !== file_put_contents($laterRoot . '/' . $laterFile, 'x'), 'The later fixture files must be created.');
}
$laterStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor());
$laterEnumerator = new Free_Library_Local_Mount_Scan_Enumerator($sourceUuid, 1, 'library', new Free_Library_Local_Mount_Allowlist(array('library' => $laterRoot)), $laterStore);
for ($page = 0; $page < 12 && array() !== $laterStore->cursor['frames']; ++$page) {
    local_enumerator_assert('ok' === $laterEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => $laterStore->session['revision'], 'expected_cursor_fingerprint' => $laterStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1))['state'], 'Each page of the later fixture must be accepted.');
    if (array('a.txt', 'cloud/deep/1.txt') === array_column(array_merge(...array_column($laterStore->applied, 'observations')), 'source_locator')) {
        touch($laterRoot . '/cloud/.ncdata');
    }
}
local_enumerator_assert(array('a.txt', 'cloud/deep/1.txt', 'z.txt') === array_column(array_merge(...array_column($laterStore->applied, 'observations')), 'source_locator'), 'A page must not go on below a directory marked since the last page.');
local_enumerator_assert(array('nextcloud_data_directory') === array_column(array_merge(...array_column($laterStore->applied, 'findings')), 'reason_code'), 'A directory marked during the scan must be recorded once.');
local_enumerator_remove_tree($folderTree);

// One page lists each directory once, however many of its entries it takes.
$listingRoot = sys_get_temp_dir() . '/free-library-local-enumerator-listing-' . bin2hex(random_bytes(8));
local_enumerator_assert(mkdir($listingRoot, 0700) && mkdir($listingRoot . '/m', 0700), 'The listing fixture directories must be created.');
for ($i = 0; $i < 50; ++$i) {
    local_enumerator_assert(false !== file_put_contents($listingRoot . '/' . ($i < 25 ? 'a' : 'z') . $i . '.txt', 'x'), 'Each listing fixture file must be created.');
}
local_enumerator_assert(false !== file_put_contents($listingRoot . '/m/inner.txt', 'x'), 'The nested listing fixture file must be created.');
$listingStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor());
$listed = array();
$listingEnumerator = new Free_Library_Local_Mount_Scan_Enumerator($sourceUuid, 1, 'library', new Free_Library_Local_Mount_Allowlist(array('library' => $listingRoot)), $listingStore, array(
    'opendir' => static function (string $path) use (&$listed) {
        $listed[] = $path;
        return opendir($path);
    },
));
$listingResult = $listingEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $listingStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 100));
local_enumerator_assert('ok' === $listingResult['state'] && 51 === count($listingStore->applied[0]['observations']) && array() === $listingStore->cursor['frames'], 'One page must take every entry of a small tree.');
local_enumerator_assert(array($listingRoot, $listingRoot . '/m') === $listed, 'One page must list each directory exactly once.');
local_enumerator_remove_tree($listingRoot);

foreach (array(
    'free-library/includes/core/class-free-library-local-mount-scan-enumerator.php',
    'free-library/includes/core/class-free-library-local-mount-allowlist.php',
) as $relativePath) {
    $source = file_get_contents(dirname(__DIR__) . '/' . $relativePath);
    local_enumerator_assert(false !== $source, "Expected {$relativePath} to be readable.");
    foreach (array('add_action(', 'add_filter(', '$wpdb', 'fopen(', 'file_get_contents(', 'wp_remote_', 'RecursiveDirectoryIterator') as $forbidden) {
        local_enumerator_assert(false === strpos($source, $forbidden), "{$relativePath} must remain detached from {$forbidden}.");
    }
}

local_enumerator_remove_tree($invalidRoot);
local_enumerator_remove_tree($boundRoot);
local_enumerator_remove_tree($depthRoot);
local_enumerator_remove_tree($visitRoot);
local_enumerator_remove_tree($unreadableRoot);
local_enumerator_remove_tree($driftRoot);
$busyStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor());
$busyStore->apply_override = array('schema_version' => 1, 'state' => 'conflict', 'session' => null, 'active_scan_ref' => 'scan_v1_activeholder', 'reason_code' => 'scan_in_progress');
$busyEnumerator = new Free_Library_Local_Mount_Scan_Enumerator($sourceUuid, 1, 'library', $allowlist, $busyStore);
$busyResult = $busyEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $busyStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1));
local_enumerator_assert('conflict' === $busyResult['state'] && 'scan_in_progress' === $busyResult['reason_code'] && 'scan_v1_activeholder' === ($busyResult['active_scan_ref'] ?? null) && null === $busyResult['session'], 'A store scan_in_progress failure reaches the caller with its state, reason and active_scan_ref.');
$staleStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor());
$staleStore->apply_override = array('schema_version' => 1, 'state' => 'conflict', 'session' => null, 'active_scan_ref' => null, 'reason_code' => 'stale_session');
$staleEnumerator = new Free_Library_Local_Mount_Scan_Enumerator($sourceUuid, 1, 'library', $allowlist, $staleStore);
$staleResult = $staleEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 1, 'expected_cursor_fingerprint' => $staleStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1));
local_enumerator_assert('conflict' === $staleResult['state'] && 'stale_session' === $staleResult['reason_code'] && array_key_exists('active_scan_ref', $staleResult) && null === $staleResult['active_scan_ref'], 'A store stale_session failure reaches the caller with its state and reason.');

$failedStore = new Local_Enumerator_Fake_Scan_Store($scanRef, $sourceUuid, 1, Free_Library_Local_Mount_Scan_Enumerator::initial_cursor());
$failedStore->session['lifecycle_state'] = 'failed';
$failedStore->session['revision'] = 3;
$failedStore->session['updated_at'] = '2026-08-25 00:00:01';
$failedStore->session['completed_at'] = '2026-08-25 00:00:01';
$failedEnumerator = new Free_Library_Local_Mount_Scan_Enumerator($sourceUuid, 1, 'library', $allowlist, $failedStore);
$failedResult = $failedEnumerator->enumerate_page(array('schema_version' => 1, 'scan_ref' => $scanRef, 'expected_revision' => 3, 'expected_cursor_fingerprint' => $failedStore->session['cursor_fingerprint'], 'actor' => 7, 'limit' => 1));
local_enumerator_assert('conflict' === $failedResult['state'] && 'conflict' === $failedResult['reason_code'] && null === $failedResult['session'] && 0 === $failedStore->apply_calls, 'A failed session descriptor is rejected as a conflict rather than a transient failure.');

local_enumerator_remove_tree($root);
fwrite(STDOUT, "PASS: local mount scan enumerator contract\n");

<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/fake-wordpress/');

require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-source-canonical-json.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-source-analysis-evidence-contract.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-local-mount-allowlist.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-local-mount-import-reader.php';

function local_mount_import_reader_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function local_mount_import_reader_uuid(int $seed = 0): string
{
    return 0 === $seed
        ? '123e4567-e89b-42d3-a456-426614174000'
        : sprintf('123e4567-e89b-42d3-a456-426614174%03d', $seed);
}

function local_mount_import_reader_stat_fingerprint(array $stat): string
{
    $canonical = array(
        'dev' => $stat['dev'],
        'ino' => $stat['ino'],
        'mode' => $stat['mode'],
        'size' => $stat['size'],
        'mtime' => $stat['mtime'],
    );
    $encoded = Free_Library_Source_Canonical_JSON::encode($canonical);
    local_mount_import_reader_assert('accepted' === $encoded['state'], 'The test stat must canonicalize.');
    return hash('sha256', (string) $encoded['payload']);
}

function local_mount_import_reader_target(string $root, string $sourceId, string $scanRef, string $entryFingerprint, string $locator = 'book.pdf'): array
{
    $path = $root . '/' . $locator;
    $stat = lstat($path);
    local_mount_import_reader_assert(is_array($stat), 'The target fixture must exist.');
    $identity = Free_Library_Source_Canonical_JSON::encode(array(
        'identity_kind' => 'source_locator',
        'locator_ref' => $locator,
        'schema_version' => 1,
        'source_id' => $sourceId,
    ));
    local_mount_import_reader_assert('accepted' === $identity['state'], 'The target identity must canonicalize.');
    return array(
        'schema_version' => 1,
        'scan_ref' => $scanRef,
        'source_id' => $sourceId,
        'source_configuration_generation' => 3,
        'entry_fingerprint' => $entryFingerprint,
        'entry_evidence_fingerprint' => hash('sha256', 'entry-evidence'),
        'source_object_uuid' => local_mount_import_reader_uuid(1),
        'source_object_ref' => array(
            'schema_version' => 1,
            'source_id' => $sourceId,
            'source_configuration_generation' => 3,
            'identity_kind' => 'source_locator',
            'identity_fingerprint' => (string) $identity['fingerprint'],
            'locator_ref' => $locator,
            'locator_fingerprint' => hash('sha256', $locator),
            'observation_revision' => 1,
        ),
        'size_bytes' => $stat['size'],
        'etag_fingerprint' => local_mount_import_reader_stat_fingerprint($stat),
    );
}

final class Local_Mount_Import_Reader_Fake_Store
{
    public int $calls = 0;
    public ?array $target = null;
    public ?array $override = null;

    public function load_local_analysis_target(array $request): array
    {
        ++$this->calls;
        local_mount_import_reader_assert(array('schema_version', 'scan_ref', 'entry_fingerprint') === array_keys($request), 'Target loading must receive only its exact path-free request.');
        if (null !== $this->override) {
            return $this->override;
        }
        return array('schema_version' => 1, 'state' => 'ok', 'target' => $this->target, 'reason_code' => 'accepted');
    }
}

function local_mount_import_reader_remove_tree(string $root): void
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
                local_mount_import_reader_remove_tree($path);
            } else {
                unlink($path);
            }
        }
    }
    rmdir($root);
}

function local_mount_import_reader_ack(string $bytes, string $integrity): array
{
    return array(
        'schema_version' => 1,
        'state' => 'ok',
        'consumed_bytes' => strlen($bytes),
        'integrity' => $integrity,
        'reason_code' => 'accepted',
    );
}

$root = sys_get_temp_dir() . '/free-library-local-import-reader-' . bin2hex(random_bytes(8));
local_mount_import_reader_assert(mkdir($root, 0700), 'The reader fixture root must be created.');
$path = $root . '/book.pdf';
$bytes = "%PDF-1.7\nreader fixture\n";
local_mount_import_reader_assert(false !== file_put_contents($path, $bytes), 'The reader fixture must be written.');

$sourceId = local_mount_import_reader_uuid();
$scanRef = 'scan_v1_abcdefgh';
$entryFingerprint = hash('sha256', 'entry');
$store = new Local_Mount_Import_Reader_Fake_Store();
$store->target = local_mount_import_reader_target($root, $sourceId, $scanRef, $entryFingerprint);
$allowlist = new Free_Library_Local_Mount_Allowlist(array('library' => $root));
$clockValue = 0;
$filesystemCalls = 0;
$reader = new Free_Library_Local_Mount_Import_Reader(
    $sourceId,
    3,
    'library',
    $allowlist,
    $store,
    array('fopen' => static function (...$args) use (&$filesystemCalls) { ++$filesystemCalls; return fopen(...$args); }),
    static function () use (&$clockValue): float { return (float) ++$clockValue; },
    static function (): string { return str_repeat('a', 64); }
);

// Construction and malformed commands are I/O-free and path-free.
local_mount_import_reader_assert(0 === $store->calls && 0 === $filesystemCalls, 'Reader construction must not access the store or filesystem.');
$invalid = $reader->prehash(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint, 'locator' => 'book.pdf'));
local_mount_import_reader_assert('failed' === $invalid['state'] && 'invalid_request' === $invalid['reason_code'] && 0 === $store->calls, 'The caller cannot add a path or trigger target loading.');

// Pass one returns only a short-lived opaque receipt with a raw blob-store integrity input.
$prehash = $reader->prehash(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint));
local_mount_import_reader_assert('ok' === $prehash['state'] && 'accepted' === $prehash['reason_code'], 'Prehash must accept the protected local target.');
$receipt = $prehash['prehash'];
local_mount_import_reader_assert(array('schema_version', 'receipt_ref', 'size_bytes', 'media_type', 'integrity') === array_keys($receipt), 'The receipt must have only bounded in-process fields.');
local_mount_import_reader_assert($receipt['size_bytes'] === strlen($bytes) && null === $receipt['media_type'] && hash('sha256', $bytes) === $receipt['integrity'], 'The receipt must expose exact size and raw SHA-256 storage integrity.');
local_mount_import_reader_assert(false === isset($receipt['idempotency_fingerprint']) && false === strpos(serialize($receipt), $root), 'The reader must not derive idempotency or expose a path.');

$callbackArguments = array();
$callbackSawResource = false;
$success = $reader->stream($receipt, static function ($handle, array $metadata) use (&$callbackArguments, &$callbackSawResource, $bytes, $receipt): array {
    $callbackArguments = array($handle, $metadata);
    $callbackSawResource = is_resource($handle);
    $read = '';
    while (!feof($handle)) {
        $part = fread($handle, 65536);
        local_mount_import_reader_assert(false !== $part, 'The successful consumer must be able to read every byte.');
        $read .= $part;
    }
    return local_mount_import_reader_ack($read, $receipt['integrity']);
});
local_mount_import_reader_assert('ok' === $success['state'] && 'accepted' === $success['reason_code'] && $success['consumed_bytes'] === strlen($bytes), 'The second pass must accept a complete trusted consumer stream.');
local_mount_import_reader_assert(array('schema_version', 'state', 'consumed_bytes', 'reason_code') === array_keys($success), 'The reader must not project a provider result or source authority.');
local_mount_import_reader_assert($callbackSawResource && array('schema_version', 'size_bytes', 'media_type', 'integrity') === array_keys($callbackArguments[1]) && $callbackArguments[1]['size_bytes'] === strlen($bytes) && $callbackArguments[1]['integrity'] === $receipt['integrity'], 'The consumer must receive only the handle and immutable receipt metadata.');

// A partial consumer, closed handle, or exception cannot produce success, and a
// failed receipt remains retryable.
$failureReader = new Free_Library_Local_Mount_Import_Reader(
    $sourceId,
    3,
    'library',
    $allowlist,
    $store,
    array(),
    static function (): float { return 1.0; }
);
$failurePrehash = $failureReader->prehash(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint));
local_mount_import_reader_assert('ok' === $failurePrehash['state'], 'The failure callback cases need a valid receipt.');
$failureReceipt = $failurePrehash['prehash'];
$partial = $failureReader->stream($failureReceipt, static function ($handle, array $metadata) use ($failureReceipt): array {
    $part = fread($handle, 1);
    return local_mount_import_reader_ack((string) $part, hash('sha256', (string) $part));
});
local_mount_import_reader_assert('failed' === $partial['state'] && 'invalid_request' === $partial['reason_code'], 'Partial consumer acknowledgement must fail closed.');
$closed = $failureReader->stream($failureReceipt, static function ($handle, array $metadata) use ($failureReceipt): array {
    fclose($handle);
    return local_mount_import_reader_ack('', $failureReceipt['integrity']);
});
local_mount_import_reader_assert('failed' === $closed['state'] && 'invalid_request' === $closed['reason_code'], 'A consumer that closes the handle must fail closed.');
$thrown = $failureReader->stream($failureReceipt, static function ($handle, array $metadata): array {
    throw new RuntimeException('consumer failure');
});
local_mount_import_reader_assert('failed' === $thrown['state'] && 'transient_failure' === $thrown['reason_code'], 'A throwing consumer must fail closed.');
$failureRetry = $failureReader->stream($failureReceipt, static function ($handle, array $metadata) use ($bytes, $failureReceipt): array {
    $read = stream_get_contents($handle);
    local_mount_import_reader_assert(false !== $read, 'The failed receipt must remain readable for retry.');
    return local_mount_import_reader_ack($read, $failureReceipt['integrity']);
});
local_mount_import_reader_assert('ok' === $failureRetry['state'], 'A failed stream must leave its receipt retryable.');

// A successful receipt is one-use; an invalid external receipt is rejected.
$reused = $reader->stream($receipt, static function ($handle, array $metadata): array {
    return array('not' => 'an acknowledgement');
});
local_mount_import_reader_assert('failed' === $reused['state'] && 'invalid_request' === $reused['reason_code'], 'A successful receipt cannot be replayed.');
$invalidReceipt = $receipt;
$invalidReceipt['integrity'] = str_repeat('b', 64);
$invalidReceiptResult = $reader->stream($invalidReceipt, static function (): array { return array(); });
local_mount_import_reader_assert('failed' === $invalidReceiptResult['state'] && 'invalid_request' === $invalidReceiptResult['reason_code'], 'A tampered receipt must fail closed.');

// Read failures and non-monotonic/deadline clocks remain bounded and redacted.
$readFailureStore = new Local_Mount_Import_Reader_Fake_Store();
$readFailureStore->target = $store->target;
$readFailureReader = new Free_Library_Local_Mount_Import_Reader($sourceId, 3, 'library', $allowlist, $readFailureStore, array('fread' => static function () { return false; }), static function (): float { return 1.0; });
$readFailure = $readFailureReader->prehash(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint));
local_mount_import_reader_assert('failed' === $readFailure['state'] && 'transient_failure' === $readFailure['reason_code'], 'A source read failure must be finite.');
$clockCalls = 0;
$deadlineReader = new Free_Library_Local_Mount_Import_Reader($sourceId, 3, 'library', $allowlist, $readFailureStore, array(), static function () use (&$clockCalls): float { ++$clockCalls; return 1 === $clockCalls ? 1.0 : 1000.0; });
$deadline = $deadlineReader->prehash(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint));
local_mount_import_reader_assert('unavailable' === $deadline['state'] && 'transient_failure' === $deadline['reason_code'], 'A cooperative deadline breach must be finite.');
$nonFiniteCalls = 0;
$nonFiniteReader = new Free_Library_Local_Mount_Import_Reader($sourceId, 3, 'library', $allowlist, $readFailureStore, array(), static function () use (&$nonFiniteCalls): float { ++$nonFiniteCalls; return 1 === $nonFiniteCalls ? 1.0 : INF; });
$nonFinite = $nonFiniteReader->prehash(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint));
local_mount_import_reader_assert('unavailable' === $nonFinite['state'] && 'transient_failure' === $nonFinite['reason_code'], 'A non-finite later clock sample must not bypass the cooperative deadline.');

// Preserve inode, size, mode, and mtime while changing bytes: consumer integrity evidence must reject it.
$retry = $failureReader->prehash(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint));
local_mount_import_reader_assert('ok' === $retry['state'], 'A completed receipt may be replaced by a fresh prehash.');
$changedReceipt = $retry['prehash'];
$originalStat = lstat($path);
local_mount_import_reader_assert(is_array($originalStat), 'The original stat must be readable.');
$changedBytes = str_repeat('X', strlen($bytes));
$altered = $failureReader->stream($changedReceipt, static function ($handle, array $metadata) use ($path, $changedBytes, $originalStat, $changedReceipt): array {
    $read = '';
    while (!feof($handle)) {
        $part = fread($handle, 65536);
        local_mount_import_reader_assert(false !== $part, 'The altered consumer must still consume the complete old stream.');
        $read .= $part;
    }
    local_mount_import_reader_assert(false !== file_put_contents($path, $changedBytes), 'The test must alter the second-pass bytes.');
    touch($path, $originalStat['mtime']);
    return local_mount_import_reader_ack($read, hash('sha256', $changedBytes));
});
local_mount_import_reader_assert('failed' === $altered['state'] && 'invalid_request' === $altered['reason_code'], 'Changed second-pass bytes must fail when consumer integrity evidence differs.');
local_mount_import_reader_assert(false !== file_put_contents($path, $bytes) && touch($path, $originalStat['mtime']), 'The altered fixture must be restored.');
$restored = $failureReader->stream($changedReceipt, static function ($handle, array $metadata) use ($bytes, $changedReceipt): array {
    $read = stream_get_contents($handle);
    local_mount_import_reader_assert(false !== $read, 'The restored retry must read the source.');
    return local_mount_import_reader_ack($read, $changedReceipt['integrity']);
});
local_mount_import_reader_assert('ok' === $restored['state'], 'A failed receipt remains retryable after source restoration.');
$oneUse = $failureReader->stream($changedReceipt, static function (): array { return array(); });
local_mount_import_reader_assert('failed' === $oneUse['state'] && 'invalid_request' === $oneUse['reason_code'], 'A successful receipt cannot be replayed.');

// Abandoned privileged receipts are bounded in count and lifetime.
$receiptCounter = 0;
$boundedReader = new Free_Library_Local_Mount_Import_Reader(
    $sourceId,
    3,
    'library',
    $allowlist,
    $store,
    array(),
    static function (): float { return 1.0; },
    static function () use (&$receiptCounter): string { return hash('sha256', 'bounded-receipt-' . ++$receiptCounter); }
);
for ($receiptIndex = 0; $receiptIndex < Free_Library_Local_Mount_Import_Reader::MAX_ACTIVE_RECEIPTS; ++$receiptIndex) {
    $bounded = $boundedReader->prehash(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint));
    local_mount_import_reader_assert('ok' === $bounded['state'], 'The bounded reader must issue receipts up to its exact active limit.');
}
$overLimit = $boundedReader->prehash(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint));
local_mount_import_reader_assert('unavailable' === $overLimit['state'] && 'not_ready' === $overLimit['reason_code'], 'The reader must not retain more than its exact active receipt limit.');

$ttlClock = 1.0;
$ttlReader = new Free_Library_Local_Mount_Import_Reader($sourceId, 3, 'library', $allowlist, $store, array(), static function () use (&$ttlClock): float { return $ttlClock; });
$ttlPrehash = $ttlReader->prehash(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint));
local_mount_import_reader_assert('ok' === $ttlPrehash['state'], 'The expiry case needs one valid receipt.');
$ttlClock += Free_Library_Local_Mount_Import_Reader::RECEIPT_TTL_SECONDS + 1.0;
$expired = $ttlReader->stream($ttlPrehash['prehash'], static function (): array { throw new RuntimeException('expired receipt must not reach the consumer'); });
local_mount_import_reader_assert('failed' === $expired['state'] && 'invalid_request' === $expired['reason_code'], 'An expired privileged receipt must be purged before use.');
$afterExpiry = $ttlReader->prehash(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint));
local_mount_import_reader_assert('ok' === $afterExpiry['state'], 'Purging an expired receipt must make bounded capacity available again.');

$extraPrehash = $reader->prehash(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint));
local_mount_import_reader_assert('ok' === $extraPrehash['state'], 'The extra-byte case needs a valid receipt.');
$extra = $reader->stream($extraPrehash['prehash'], static function ($handle, array $metadata) use ($path, $bytes, $extraPrehash): array {
    $read = stream_get_contents($handle);
    local_mount_import_reader_assert(false !== $read, 'The extra-byte consumer must read the source first.');
    local_mount_import_reader_assert(false !== file_put_contents($path, $bytes . 'X'), 'The test must append an extra source byte.');
    return local_mount_import_reader_ack($read, $extraPrehash['prehash']['integrity']);
});
local_mount_import_reader_assert('conflict' === $extra['state'] && 'conflict' === $extra['reason_code'], 'An extra source byte must fail the second-pass identity proof.');
local_mount_import_reader_assert(false !== file_put_contents($path, $bytes) && touch($path, $originalStat['mtime']), 'The extra-byte fixture must be restored.');

$statStore = new Local_Mount_Import_Reader_Fake_Store();
$statStore->target = local_mount_import_reader_target($root, $sourceId, $scanRef, $entryFingerprint);
$statReader = new Free_Library_Local_Mount_Import_Reader($sourceId, 3, 'library', $allowlist, $statStore, array(), static function (): float { return 1.0; });
$statDriftPrehash = $statReader->prehash(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint));
local_mount_import_reader_assert('ok' === $statDriftPrehash['state'], 'The stat-drift case needs a valid receipt.');
$driftStat = lstat($path);
local_mount_import_reader_assert(is_array($driftStat) && touch($path, $driftStat['mtime'] + 1), 'The test must change the source stat.');
$statDrift = $statReader->stream($statDriftPrehash['prehash'], static function ($handle, array $metadata): array { return array(); });
local_mount_import_reader_assert('conflict' === $statDrift['state'] && 'conflict' === $statDrift['reason_code'], 'A changed source stat must fail before the consumer runs.');
local_mount_import_reader_assert(false !== file_put_contents($path, $bytes) && touch($path, $originalStat['mtime']), 'The stat-drift fixture must be restored.');

// Malformed protected targets and failures never reflect their source path or locator.
$malformedStore = new Local_Mount_Import_Reader_Fake_Store();
$malformedStore->override = array('schema_version' => 1, 'state' => 'ok', 'target' => array('path' => $root . '/secret'), 'reason_code' => 'accepted');
$malformedReader = new Free_Library_Local_Mount_Import_Reader($sourceId, 3, 'library', $allowlist, $malformedStore);
$malformed = $malformedReader->prehash(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint));
local_mount_import_reader_assert('unavailable' === $malformed['state'] && 'transient_failure' === $malformed['reason_code'] && false === strpos(serialize($malformed), $root) && false === strpos(serialize($malformed), 'secret'), 'Malformed target failures must be redacted.');
$malformedStore->override = array('schema_version' => 99, 'state' => 'ok', 'target' => null, 'reason_code' => 'accepted');
$malformedStoreResult = $malformedReader->prehash(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint));
local_mount_import_reader_assert('unavailable' === $malformedStoreResult['state'] && 'transient_failure' === $malformedStoreResult['reason_code'] && false === strpos(serialize($malformedStoreResult), $root) && false === strpos(serialize($malformedStoreResult), hash('sha256', $bytes)), 'Malformed store failures must be redacted.');

// The declaration is loaded in normal bootstrap and the release/contract lists own it, but runtime does not construct it.
$bootstrap = file_get_contents(dirname(__DIR__) . '/free-library/free-library.php');
$archiveScript = file_get_contents(dirname(__DIR__) . '/scripts/build-release-archive.sh');
$contractScript = file_get_contents(dirname(__DIR__) . '/scripts/run-php-contracts.sh');
local_mount_import_reader_assert(is_string($bootstrap) && 1 === substr_count($bootstrap, 'class-free-library-local-mount-import-reader.php') && false === strpos($bootstrap, 'new Free_Library_Local_Mount_Import_Reader'), 'Bootstrap must require but not instantiate the reader.');
local_mount_import_reader_assert(is_string($archiveScript) && false !== strpos($archiveScript, 'class-free-library-local-mount-import-reader.php'), 'The release archive must include the reader declaration.');
local_mount_import_reader_assert(is_string($contractScript) && false !== strpos($contractScript, 'tests/local-mount-import-reader.test.php'), 'The focused reader contract must run in the PHP contract suite.');

local_mount_import_reader_remove_tree($root);
echo "PASS: local mount import reader contract\n";

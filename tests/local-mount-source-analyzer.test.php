<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/fake-wordpress/');

require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-source-canonical-json.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-source-analysis-evidence-contract.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-local-mount-allowlist.php';
require_once dirname(__DIR__) . '/free-library/includes/core/interface-free-library-source-analysis-content-key-provider.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-local-mount-source-analyzer.php';

function source_analyzer_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function source_analyzer_uuid(int $seed = 1): string
{
    return sprintf('9b6d3a2b-7072-4f2a-9dd6-1fb9ddd7ec%02d', $seed);
}

function source_analyzer_stat_fingerprint(array $stat): string
{
    // The device number changes at each mount, so the fingerprint leaves it out.
    $stat = array('ino' => $stat['ino'], 'mode' => $stat['mode'], 'size' => $stat['size'], 'mtime' => $stat['mtime']);
    $encoded = Free_Library_Source_Canonical_JSON::encode($stat);
    source_analyzer_assert('accepted' === $encoded['state'], 'The filesystem stat must be canonical.');
    return hash('sha256', (string) $encoded['payload']);
}

function source_analyzer_target(string $root, string $sourceUuid, string $scanRef, string $entryFingerprint, string $locator = 'book.pdf', ?int $sizeOverride = null, ?string $etagOverride = null): array
{
    $path = $root . '/' . $locator;
    $stat = lstat($path);
    source_analyzer_assert(is_array($stat), 'The target fixture must exist.');
    $identity = Free_Library_Source_Canonical_JSON::encode(array(
        'identity_kind' => 'source_locator',
        'locator_ref' => $locator,
        'schema_version' => 1,
        'source_id' => $sourceUuid,
    ));
    source_analyzer_assert('accepted' === $identity['state'], 'The target identity must be canonical.');
    $reference = array(
        'schema_version' => 1,
        'source_id' => $sourceUuid,
        'source_configuration_generation' => 3,
        'identity_kind' => 'source_locator',
        'identity_fingerprint' => (string) $identity['fingerprint'],
        'locator_ref' => $locator,
        'locator_fingerprint' => hash('sha256', $locator),
        'observation_revision' => 1,
    );
    return array(
        'schema_version' => 1,
        'scan_ref' => $scanRef,
        'source_id' => $sourceUuid,
        'source_configuration_generation' => 3,
        'entry_fingerprint' => $entryFingerprint,
        'entry_evidence_fingerprint' => hash('sha256', 'entry-evidence'),
        'source_object_uuid' => source_analyzer_uuid(2),
        'source_object_ref' => $reference,
        'size_bytes' => null === $sizeOverride ? $stat['size'] : $sizeOverride,
        'etag_fingerprint' => null === $etagOverride ? source_analyzer_stat_fingerprint($stat) : $etagOverride,
    );
}

final class Source_Analyzer_Fake_Key_Provider implements Free_Library_Source_Analysis_Content_Key_Provider
{
    public int $calls = 0;
    public array $result;

    public function __construct(array $result)
    {
        $this->result = $result;
    }

    public function active_key(): array
    {
        ++$this->calls;
        return $this->result;
    }
}

final class Source_Analyzer_Fake_Store
{
    public int $inspectCalls = 0;
    public int $targetCalls = 0;
    public int $recordCalls = 0;
    public ?array $inspectOverride = null;
    public ?array $targetOverride = null;
    public array $recorded = array();

    public function inspect(array $request): array
    {
        ++$this->inspectCalls;
        if (null !== $this->inspectOverride) {
            return $this->inspectOverride;
        }
        return array('schema_version' => 1, 'state' => 'failed', 'analysis' => null, 'reason_code' => 'not_found');
    }

    public function load_local_analysis_target(array $request): array
    {
        ++$this->targetCalls;
        source_analyzer_assert(array('schema_version', 'scan_ref', 'entry_fingerprint') === array_keys($request), 'Target loading must receive its exact request.');
        source_analyzer_assert(!isset($request['locator']), 'Target loading must not receive a caller path.');
        source_analyzer_assert(null !== $this->targetOverride, 'The fake target must be configured.');
        return array('schema_version' => 1, 'state' => 'ok', 'target' => $this->targetOverride, 'reason_code' => 'accepted');
    }

    public function record(array $request): array
    {
        ++$this->recordCalls;
        $this->recorded[] = $request;
        $analysis = $request['analysis'];
        $descriptor = array(
            'analysis_ref' => 'analysis_v1_' . source_analyzer_uuid(3),
            'analysis_contract_version' => 1,
            'analysis_policy_fingerprint' => $request['analysis_policy_fingerprint'],
            'analysis_state' => $analysis['analysis_state'],
            'reason_code' => $analysis['reason_code'],
            'detected_media_type' => $analysis['detected_media_type'],
            'classifier_kind' => $analysis['classifier_kind'],
            'classifier_version' => $analysis['classifier_version'],
            'sniffed_bytes' => $analysis['sniffed_bytes'],
            'hashed_bytes' => $analysis['hashed_bytes'],
            'metadata_status' => $analysis['metadata_status'],
            'content_fingerprint_present' => null !== $analysis['content_fingerprint'],
            'evidence_fingerprint' => hash('sha256', 'recorded-evidence'),
            'actor' => $request['actor'],
            'created_at' => '2026-08-26 00:00:00',
        );
        return array('schema_version' => 1, 'state' => 'ok', 'analysis' => $descriptor, 'reason_code' => 'accepted');
    }
}

function source_analyzer_key(int $version = 4): array
{
    return array('status' => 'ok', 'kind' => 'hmac_sha256_installation_v1', 'key_version' => $version, 'key' => str_repeat("\x0b", 32));
}

function source_analyzer_failure(string $reason = 'not_found'): array
{
    return array('schema_version' => 1, 'state' => 'failed', 'analysis' => null, 'reason_code' => $reason);
}

function source_analyzer_remove_tree(string $root): void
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
                source_analyzer_remove_tree($path);
            } else {
                unlink($path);
            }
        }
    }
    rmdir($root);
}

$root = sys_get_temp_dir() . '/free-library-source-analyzer-' . bin2hex(random_bytes(8));
source_analyzer_assert(mkdir($root, 0700), 'The analyzer fixture root must be created.');
$sourceUuid = source_analyzer_uuid();
$scanRef = 'scan_v1_abcdefgh';
$entryFingerprint = hash('sha256', 'entry');
$pdfBytes = "%PDF-1.7\nexample\n";
source_analyzer_assert(false !== file_put_contents($root . '/book.pdf', $pdfBytes), 'The PDF fixture must be written.');
$allowlist = new Free_Library_Local_Mount_Allowlist(array('library' => $root));

// Construction and malformed opaque commands must perform no dependency I/O.
$constructorStore = new Source_Analyzer_Fake_Store();
$constructorProvider = new Source_Analyzer_Fake_Key_Provider(source_analyzer_key());
$constructorClockCalls = 0;
$constructorFsCalls = 0;
$constructorAnalyzer = new Free_Library_Local_Mount_Source_Analyzer(
    $sourceUuid,
    3,
    'library',
    $allowlist,
    $constructorStore,
    $constructorProvider,
    array('fopen' => static function () use (&$constructorFsCalls) { ++$constructorFsCalls; return false; }),
    static function () use (&$constructorClockCalls): float { ++$constructorClockCalls; return 1.0; }
);
source_analyzer_assert(0 === $constructorProvider->calls && 0 === $constructorStore->inspectCalls && 0 === $constructorClockCalls && 0 === $constructorFsCalls, 'Analyzer construction must be I/O-free.');
$invalid = $constructorAnalyzer->analyze(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint, 'actor' => 7, 'locator' => 'book.pdf'));
source_analyzer_assert('failed' === $invalid['state'] && 'invalid_request' === $invalid['reason_code'] && 0 === $constructorStore->inspectCalls && 0 === $constructorProvider->calls, 'The caller cannot select a path or add command fields.');

// Provider failures and malformed target/store responses are no-write outcomes.
$providerFailure = new Source_Analyzer_Fake_Key_Provider(array('status' => 'unavailable', 'reason_code' => 'not_ready'));
$providerFailureStore = new Source_Analyzer_Fake_Store();
$providerFailureAnalyzer = new Free_Library_Local_Mount_Source_Analyzer($sourceUuid, 3, 'library', $allowlist, $providerFailureStore, $providerFailure, array(), static function (): float { return 1.0; });
$providerFailureResult = $providerFailureAnalyzer->analyze(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint, 'actor' => 7));
source_analyzer_assert('unavailable' === $providerFailureResult['state'] && 'not_ready' === $providerFailureResult['reason_code'] && 0 === $providerFailureStore->inspectCalls, 'A provider failure must not start store or filesystem work.');
$malformedStore = new Source_Analyzer_Fake_Store();
$malformedStore->inspectOverride = array('schema_version' => 1, 'state' => 'ok', 'analysis' => array('path' => $root), 'reason_code' => 'accepted');
$malformedAnalyzer = new Free_Library_Local_Mount_Source_Analyzer($sourceUuid, 3, 'library', $allowlist, $malformedStore, null, array(), static function (): float { return 1.0; });
$malformedResult = $malformedAnalyzer->analyze(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint, 'actor' => 7));
source_analyzer_assert('unavailable' === $malformedResult['state'] && 'transient_failure' === $malformedResult['reason_code'] && 0 === $malformedStore->targetCalls, 'Malformed store output must fail closed without a target read.');

// An accepted immutable replay must stop before target loading or bytes.
$replayStore = new Source_Analyzer_Fake_Store();
$replayPolicy = Free_Library_Local_Mount_Source_Analyzer::analysis_policy_fingerprint(null, null);
$replayStore->inspectOverride = array('schema_version' => 1, 'state' => 'ok', 'analysis' => array(
    'analysis_ref' => 'analysis_v1_' . source_analyzer_uuid(4), 'analysis_contract_version' => 1, 'analysis_policy_fingerprint' => $replayPolicy,
    'analysis_state' => 'partial', 'reason_code' => 'hash_deferred', 'detected_media_type' => 'application/pdf', 'classifier_kind' => 'signature', 'classifier_version' => 1,
    'sniffed_bytes' => 8, 'hashed_bytes' => 0, 'metadata_status' => 'not_attempted', 'content_fingerprint_present' => false,
    'evidence_fingerprint' => hash('sha256', 'replay'), 'actor' => 7, 'created_at' => '2026-08-26 00:00:00',
), 'reason_code' => 'accepted');
$replayAnalyzer = new Free_Library_Local_Mount_Source_Analyzer($sourceUuid, 3, 'library', $allowlist, $replayStore, null, array('fopen' => static function () { throw new RuntimeException('must not open'); }));
$replay = $replayAnalyzer->analyze(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint, 'actor' => 7));
source_analyzer_assert('ok' === $replay['state'] && 0 === $replayStore->targetCalls && 0 === $replayStore->recordCalls, 'Accepted replay must short-circuit before target and filesystem work.');

// HMAC vector, policy rotation, and no-provider/oversize PDF paths.
$keyProvider = new Source_Analyzer_Fake_Key_Provider(source_analyzer_key(4));
$hmacStore = new Source_Analyzer_Fake_Store();
$hmacStore->targetOverride = source_analyzer_target($root, $sourceUuid, $scanRef, $entryFingerprint);
$hmacClock = 0;
$hmacAnalyzer = new Free_Library_Local_Mount_Source_Analyzer($sourceUuid, 3, 'library', $allowlist, $hmacStore, $keyProvider, array(), static function () use (&$hmacClock): float { return (float) ++$hmacClock; });
$hmacResult = $hmacAnalyzer->analyze(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint, 'actor' => 7));
$expectedHmac = hash_hmac('sha256', Free_Library_Local_Mount_Source_Analyzer::HMAC_DOMAIN . $pdfBytes, source_analyzer_key(4)['key']);
source_analyzer_assert('ok' === $hmacResult['state'] && 'complete' === $hmacStore->recorded[0]['analysis']['analysis_state'] && $expectedHmac === $hmacStore->recorded[0]['analysis']['content_fingerprint'] && strlen(serialize($hmacResult)) < 2000 && false === strpos(serialize($hmacResult), source_analyzer_key(4)['key']), 'The PDF HMAC must use the exact domain and never expose its key.');
source_analyzer_assert(Free_Library_Local_Mount_Source_Analyzer::analysis_policy_fingerprint(null, null) !== Free_Library_Local_Mount_Source_Analyzer::analysis_policy_fingerprint('hmac_sha256_installation_v1', 4), 'Key activation must change the policy fingerprint.');
$partialStore = new Source_Analyzer_Fake_Store();
$partialStore->targetOverride = source_analyzer_target($root, $sourceUuid, $scanRef, $entryFingerprint);
$partialAnalyzer = new Free_Library_Local_Mount_Source_Analyzer($sourceUuid, 3, 'library', $allowlist, $partialStore, null, array(), static function (): float { return 1.0; });
$partialAnalyzer->analyze(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint, 'actor' => 7));
source_analyzer_assert('partial' === $partialStore->recorded[0]['analysis']['analysis_state'] && 'hash_deferred' === $partialStore->recorded[0]['analysis']['reason_code'] && 0 === $partialStore->recorded[0]['analysis']['hashed_bytes'], 'A PDF without a key must defer hashing.');
$largeHandle = fopen($root . '/large.pdf', 'wb');
source_analyzer_assert(is_resource($largeHandle), 'The sparse oversized PDF fixture must open.');
source_analyzer_assert(fwrite($largeHandle, '%PDF-1.7') === 8 && ftruncate($largeHandle, Free_Library_Local_Mount_Source_Analyzer::HASH_CEILING_BYTES + 1), 'The sparse oversized PDF fixture must be created.');
fclose($largeHandle);
$largeStore = new Source_Analyzer_Fake_Store();
$largeStore->targetOverride = source_analyzer_target($root, $sourceUuid, $scanRef, hash('sha256', 'large'), 'large.pdf');
$largeAnalyzer = new Free_Library_Local_Mount_Source_Analyzer($sourceUuid, 3, 'library', $allowlist, $largeStore, null, array(), static function (): float { return 1.0; });
$largeAnalyzer->analyze(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => hash('sha256', 'large'), 'actor' => 7));
source_analyzer_assert('partial' === $largeStore->recorded[0]['analysis']['analysis_state'] && Free_Library_Local_Mount_Source_Analyzer::SNIFF_CEILING_BYTES === $largeStore->recorded[0]['analysis']['sniffed_bytes'] && 0 === $largeStore->recorded[0]['analysis']['hashed_bytes'], 'An oversized PDF must read only the bounded prefix and defer hashing.');

// Signature boundaries are byte-prefix-only and independent of filenames.
$signatureCases = array(
    'short.pdf' => array('x', 'unsupported', 'unsupported_media_type', 'application/octet-stream'),
    'false.pdf' => array('%PDF-1x', 'unsupported', 'unsupported_media_type', 'application/octet-stream'),
    'empty.bin' => array('', 'unsupported', 'unsupported_media_type', 'application/octet-stream'),
    'fake.docx' => array('plain text', 'unsupported', 'unsupported_media_type', 'application/octet-stream'),
    'archive.zip' => array("PK\x03\x04" . str_repeat('x', 26), 'unsupported', 'archive_inspection_deferred', 'application/zip'),
);
foreach ($signatureCases as $filename => $case) {
    file_put_contents($root . '/' . $filename, $case[0]);
    $store = new Source_Analyzer_Fake_Store();
    $store->targetOverride = source_analyzer_target($root, $sourceUuid, $scanRef, hash('sha256', $filename), $filename);
    $analyzer = new Free_Library_Local_Mount_Source_Analyzer($sourceUuid, 3, 'library', $allowlist, $store, null, array(), static function (): float { return 1.0; });
    $analyzer->analyze(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => hash('sha256', $filename), 'actor' => 7));
    source_analyzer_assert($case[1] === $store->recorded[0]['analysis']['analysis_state'] && $case[2] === $store->recorded[0]['analysis']['reason_code'] && $case[3] === $store->recorded[0]['analysis']['detected_media_type'], "Signature classification must not use {$filename}.");
}
$epub = "PK\x03\x04" . "\0\0\0\0" . str_repeat("\0", 18) . pack('v', 8) . pack('v', 0) . 'mimetype' . 'application/epub+zip';
file_put_contents($root . '/book.epub', $epub);
$epubStore = new Source_Analyzer_Fake_Store();
$epubStore->targetOverride = source_analyzer_target($root, $sourceUuid, $scanRef, hash('sha256', 'epub'), 'book.epub');
$epubAnalyzer = new Free_Library_Local_Mount_Source_Analyzer($sourceUuid, 3, 'library', $allowlist, $epubStore, null, array(), static function (): float { return 1.0; });
$epubAnalyzer->analyze(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => hash('sha256', 'epub'), 'actor' => 7));
source_analyzer_assert('application/epub+zip' === $epubStore->recorded[0]['analysis']['detected_media_type'], 'The exact EPUB OCF prefix must be recognized.');

// Read, observation, timeout, and symlink failures are all no-write outcomes.
$failingStore = new Source_Analyzer_Fake_Store();
$failingStore->targetOverride = source_analyzer_target($root, $sourceUuid, $scanRef, $entryFingerprint);
$failingAnalyzer = new Free_Library_Local_Mount_Source_Analyzer($sourceUuid, 3, 'library', $allowlist, $failingStore, null, array('fread' => static function () { return false; }), static function (): float { return 1.0; });
$failingResult = $failingAnalyzer->analyze(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint, 'actor' => 7));
source_analyzer_assert('unavailable' === $failingResult['state'] && 0 === $failingStore->recordCalls, 'A false read must not be recorded.');
$timeoutStore = new Source_Analyzer_Fake_Store();
$timeoutStore->targetOverride = source_analyzer_target($root, $sourceUuid, $scanRef, $entryFingerprint);
$timeoutClock = 0;
$timeoutAnalyzer = new Free_Library_Local_Mount_Source_Analyzer($sourceUuid, 3, 'library', $allowlist, $timeoutStore, null, array(), static function () use (&$timeoutClock): float { return (float) ($timeoutClock += 121); });
$timeoutResult = $timeoutAnalyzer->analyze(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint, 'actor' => 7));
source_analyzer_assert('unavailable' === $timeoutResult['state'] && 0 === $timeoutStore->recordCalls, 'A cooperative monotonic budget overrun must not be recorded.');
$mismatchStore = new Source_Analyzer_Fake_Store();
$mismatchStore->targetOverride = source_analyzer_target($root, $sourceUuid, $scanRef, $entryFingerprint, 'book.pdf', null, str_repeat('a', 64));
$mismatchAnalyzer = new Free_Library_Local_Mount_Source_Analyzer($sourceUuid, 3, 'library', $allowlist, $mismatchStore, null, array(), static function (): float { return 1.0; });
$mismatchResult = $mismatchAnalyzer->analyze(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => $entryFingerprint, 'actor' => 7));
source_analyzer_assert('conflict' === $mismatchResult['state'] && 0 === $mismatchStore->recordCalls, 'An initial observation mismatch must not be recorded.');
$beforeReplacementPath = $root . '/before-replacement.pdf';
file_put_contents($beforeReplacementPath, "%PDF-1.7\nold\n");
$beforeReplacementStore = new Source_Analyzer_Fake_Store();
$beforeReplacementStore->targetOverride = source_analyzer_target($root, $sourceUuid, $scanRef, hash('sha256', 'before-replacement'), 'before-replacement.pdf');
$beforeReplacementDone = false;
$beforeReplacementAnalyzer = new Free_Library_Local_Mount_Source_Analyzer($sourceUuid, 3, 'library', $allowlist, $beforeReplacementStore, null, array(
    'fopen' => static function (string $path, string $mode) use (&$beforeReplacementDone): mixed {
        if (!$beforeReplacementDone) {
            rename($path, $path . '.old');
            file_put_contents($path, "%PDF-1.7\nnew\n");
            $beforeReplacementDone = true;
        }
        return fopen($path, $mode);
    },
), static function (): float { return 1.0; });
$beforeReplacementResult = $beforeReplacementAnalyzer->analyze(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => hash('sha256', 'before-replacement'), 'actor' => 7));
source_analyzer_assert('conflict' === $beforeReplacementResult['state'] && 0 === $beforeReplacementStore->recordCalls, 'A replacement before descriptor proof must not be recorded.');
unlink($beforeReplacementPath . '.old');
$afterReplacementPath = $root . '/after-replacement.pdf';
file_put_contents($afterReplacementPath, "%PDF-1.7\nold\n");
$afterReplacementStore = new Source_Analyzer_Fake_Store();
$afterReplacementStore->targetOverride = source_analyzer_target($root, $sourceUuid, $scanRef, hash('sha256', 'after-replacement'), 'after-replacement.pdf');
$afterReplacementDone = false;
$afterReplacementAnalyzer = new Free_Library_Local_Mount_Source_Analyzer($sourceUuid, 3, 'library', $allowlist, $afterReplacementStore, null, array(
    'fread' => static function ($handle, int $length) use (&$afterReplacementDone, $afterReplacementPath): mixed {
        $part = fread($handle, $length);
        if (!$afterReplacementDone) {
            rename($afterReplacementPath, $afterReplacementPath . '.old');
            file_put_contents($afterReplacementPath, "%PDF-1.7\nnew\n");
            $afterReplacementDone = true;
        }
        return $part;
    },
), static function (): float { return 1.0; });
$afterReplacementResult = $afterReplacementAnalyzer->analyze(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => hash('sha256', 'after-replacement'), 'actor' => 7));
source_analyzer_assert('conflict' === $afterReplacementResult['state'] && 0 === $afterReplacementStore->recordCalls, 'A replacement after reading must not be recorded.');
unlink($afterReplacementPath . '.old');
$symlink = $root . '/escape.pdf';
source_analyzer_assert(symlink($root . '/book.pdf', $symlink), 'The symlink fixture must be created.');
$symlinkStore = new Source_Analyzer_Fake_Store();
$symlinkStore->targetOverride = source_analyzer_target($root, $sourceUuid, $scanRef, hash('sha256', 'symlink'), 'escape.pdf');
$symlinkAnalyzer = new Free_Library_Local_Mount_Source_Analyzer($sourceUuid, 3, 'library', $allowlist, $symlinkStore, null, array(), static function (): float { return 1.0; });
$symlinkResult = $symlinkAnalyzer->analyze(array('schema_version' => 1, 'scan_ref' => $scanRef, 'entry_fingerprint' => hash('sha256', 'symlink'), 'actor' => 7));
source_analyzer_assert('unavailable' === $symlinkResult['state'] && 0 === $symlinkStore->recordCalls, 'The allowlist must reject symlink targets.');

source_analyzer_remove_tree($root);
echo "OK\n";

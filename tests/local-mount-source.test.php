<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/fake-wordpress/');

require_once dirname(__DIR__) . '/free-library/includes/core/interface-free-library-catalogue-source.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-source-canonical-json.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-local-mount-allowlist.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-local-mount-source.php';

function local_mount_source_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function local_mount_source_throws(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (InvalidArgumentException $exception) {
        return;
    }
    local_mount_source_assert(false, $message);
}

function local_mount_source_reference(string $sourceId, int $generation, string $locator, int $revision = 1): array
{
    $identity = Free_Library_Source_Canonical_JSON::encode(array(
        'identity_kind' => 'source_locator',
        'locator_ref' => $locator,
        'schema_version' => 1,
        'source_id' => $sourceId,
    ));
    local_mount_source_assert('accepted' === $identity['state'], 'The test identity must canonicalize.');
    return array(
        'schema_version' => 1,
        'source_id' => $sourceId,
        'source_configuration_generation' => $generation,
        'identity_kind' => 'source_locator',
        'identity_fingerprint' => hash('sha256', $identity['payload']),
        'locator_ref' => $locator,
        'locator_fingerprint' => hash('sha256', $locator),
        'observation_revision' => $revision,
    );
}

function local_mount_source_context(int $generation): array
{
    return array(
        'schema_version' => 1,
        'operation' => 'content.read',
        'subject_kind' => 'item',
        'subject_id' => 41,
        'asset_binding_fingerprint' => str_repeat('a', 64),
        'source_configuration_generation' => $generation,
        'authorization_decision_fingerprint' => str_repeat('b', 64),
        'request_id' => 'request-41',
        'range' => null,
        'issued_at' => '2026-08-25 12:00:00',
    );
}

$temporaryRoot = sys_get_temp_dir() . '/free-library-local-source-' . bin2hex(random_bytes(8));
$nestedRoot = $temporaryRoot . '/nested';
$filePath = $nestedRoot . '/reader.txt';
local_mount_source_assert(mkdir($temporaryRoot, 0700), 'The source test root must be created.');
local_mount_source_assert(mkdir($nestedRoot, 0700), 'The source test nested root must be created.');
local_mount_source_assert(false !== file_put_contents($filePath, 'source bytes'), 'The source test file must be created.');

$sourceId = '123e4567-e89b-42d3-a456-426614174000';
$allowlist = new Free_Library_Local_Mount_Allowlist(array('library' => $temporaryRoot));
$source = new Free_Library_Local_Mount_Source(
    $sourceId,
    'Research Library',
    true,
    7,
    'library',
    $allowlist,
    static function (): string {
        return '2026-08-25 12:00:00';
    }
);

local_mount_source_throws(static function () use ($allowlist): void {
    new Free_Library_Local_Mount_Source('not-a-uuid', 'Library', true, 1, 'library', $allowlist);
}, 'Malformed source descriptors must be rejected without filesystem work.');
local_mount_source_throws(static function () use ($sourceId, $allowlist): void {
    new Free_Library_Local_Mount_Source($sourceId, ' Library', true, 1, 'library', $allowlist);
}, 'Malformed source labels must be rejected.');
local_mount_source_throws(static function () use ($sourceId, $allowlist): void {
    new Free_Library_Local_Mount_Source($sourceId, 'Library', true, 0, 'library', $allowlist);
}, 'Non-positive source generations must be rejected.');

$capabilities = $source->capabilities();
local_mount_source_assert(array('schema_version', 'values') === array_keys($capabilities) && array('stat', 'read') === $capabilities['values'], 'The source must advertise only stat/read.');
$readiness = $source->readiness();
local_mount_source_assert('ready' === $readiness['state'] && 'accepted' === $readiness['reason_code'] && 7 === $readiness['configuration_generation'], 'A valid mount must be ready in memory.');
$descriptor = $source->descriptor();
local_mount_source_assert(array('schema_version', 'source_id', 'source_type', 'label', 'enabled', 'configuration_generation', 'capabilities', 'readiness') === array_keys($descriptor), 'The source descriptor must use the exact redacted envelope.');
$descriptorJson = json_encode($descriptor, JSON_THROW_ON_ERROR);
local_mount_source_assert(false === strpos($descriptorJson, $temporaryRoot) && false === strpos($descriptorJson, 'library'), 'The descriptor must not expose the alias or root.');

$disabled = new Free_Library_Local_Mount_Source($sourceId, 'Library', false, 7, 'missing_alias', $allowlist, static fn(): string => '2026-08-25 12:00:00');
local_mount_source_assert('disabled' === $disabled->readiness()['state'], 'A disabled source must not require a resolvable alias.');
$badClock = new Free_Library_Local_Mount_Source($sourceId, 'Library', true, 7, 'library', $allowlist, static fn(): string => 'not-a-time');
local_mount_source_assert('unavailable' === $badClock->readiness()['state'] && null === $badClock->readiness()['checked_at'], 'A malformed clock must fail readiness closed.');

$noDiscoveryIo = 0;
$noDiscoveryAllowlist = new Free_Library_Local_Mount_Allowlist(array('library' => $temporaryRoot), array(
    'clearstatcache' => static function () use (&$noDiscoveryIo): void {
        ++$noDiscoveryIo;
    },
    'lstat' => static function () use (&$noDiscoveryIo): bool {
        ++$noDiscoveryIo;
        return false;
    },
));
$noDiscoverySource = new Free_Library_Local_Mount_Source($sourceId, 'Library', true, 7, 'library', $noDiscoveryAllowlist);
$initialCursor = array(
    'schema_version' => 1,
    'cursor_ref' => null,
    'cursor_fingerprint' => null,
);
$page = $noDiscoverySource->discover($initialCursor, 100);
local_mount_source_assert(array('schema_version', 'observations', 'next_cursor_ref', 'next_cursor_fingerprint', 'complete', 'observed_at') === array_keys($page), 'Deferred discovery must retain the exact page envelope.');
local_mount_source_assert(array() === $page['observations'] && false === $page['complete'] && null === $page['next_cursor_ref'] && null === $page['observed_at'] && 0 === $noDiscoveryIo, 'Deferred discovery must be non-complete and perform no enumeration.');
foreach (array(
    array(array(), 100),
    array(array('schema_version' => 1, 'cursor_ref' => 'next', 'cursor_fingerprint' => str_repeat('a', 64)), 100),
    array($initialCursor, 0),
    array($initialCursor, 101),
) as $invalidDiscovery) {
    local_mount_source_throws(static function () use ($noDiscoverySource, $invalidDiscovery): void {
        $noDiscoverySource->discover($invalidDiscovery[0], $invalidDiscovery[1]);
    }, 'Malformed discovery cursors and out-of-range limits must be rejected.');
}
local_mount_source_assert(0 === $noDiscoveryIo, 'Invalid discovery requests must fail before filesystem access.');

$reference = local_mount_source_reference($sourceId, 7, 'nested/reader.txt');
$observation = $source->stat($reference);
local_mount_source_assert('ok' === $observation['state'] && 'accepted' === $observation['reason_code'], 'A valid source reference must stat.');
local_mount_source_assert('reader.txt' === $observation['observation']['display_name'] && strlen('source bytes') === $observation['observation']['size_bytes'], 'The observation must expose bounded file metadata.');
local_mount_source_assert('application/octet-stream' === $observation['observation']['media_type'] && 64 === strlen($observation['observation']['etag_fingerprint']), 'The observation must use a neutral media type and fingerprint.');
local_mount_source_assert(false === strpos(json_encode($observation, JSON_THROW_ON_ERROR), $temporaryRoot), 'Stat results must not expose the absolute root.');

$staleReference = $reference;
$staleReference['source_configuration_generation'] = 6;
$stale = $source->stat($staleReference);
local_mount_source_assert('conflict' === $stale['state'] && 'stale_generation' === $stale['reason_code'], 'Stale references must fail before filesystem access.');
$forgedReference = $reference;
$forgedReference['locator_fingerprint'] = str_repeat('c', 64);
local_mount_source_assert('denied' === $source->stat($forgedReference)['state'], 'Forged locator fingerprints must be denied.');
$otherReference = $reference;
$otherReference['source_id'] = '123e4567-e89b-42d3-a456-426614174001';
local_mount_source_assert('denied' === $source->stat($otherReference)['state'], 'A reference for another source must be denied.');
$missingReference = local_mount_source_reference($sourceId, 7, 'nested/missing.txt');
$missing = $source->stat($missingReference);
local_mount_source_assert('not_found' === $missing['reason_code'] && null === $missing['observation'], 'Missing files must remain finite and path-free.');

$context = local_mount_source_context(7);
$read = $source->open_read($reference, $context);
local_mount_source_assert('ok' === $read['state'] && is_resource($read['read_handle']), 'A structurally authorized delivery context must open a server-only handle.');
local_mount_source_assert('source bytes' === stream_get_contents($read['read_handle']), 'The returned handle must reference the expected file bytes.');
fclose($read['read_handle']);
unset($read['read_handle']);
local_mount_source_assert(false === strpos(json_encode($read, JSON_THROW_ON_ERROR), $temporaryRoot), 'Read metadata must not expose the absolute root.');

$rangeContext = $context;
$rangeContext['range'] = array('start' => 0, 'end' => 3);
local_mount_source_assert('invalid_request' === $source->open_read($reference, $rangeContext)['reason_code'], 'Ranges must remain closed until delivery migration.');
$staleContext = $context;
$staleContext['source_configuration_generation'] = 8;
local_mount_source_assert('stale_generation' === $source->open_read($reference, $staleContext)['reason_code'], 'Delivery context generation drift must fail closed.');
$badContext = $context;
$badContext['issued_at'] = '2026-02-30 12:00:00';
local_mount_source_assert('invalid_request' === $source->open_read($reference, $badContext)['reason_code'], 'Impossible delivery timestamps must fail closed.');

$raceSource = new Free_Library_Local_Mount_Source(
    $sourceId,
    'Library',
    true,
    7,
    'library',
    $allowlist,
    static fn(): string => '2026-08-25 12:00:00',
    array(
        'fstat' => static function ($handle): array {
            $stat = fstat($handle);
            $stat['ino'] = (int) $stat['ino'] + 1;
            return $stat;
        },
    )
);
$race = $raceSource->open_read($reference, $context);
local_mount_source_assert('conflict' === $race['state'] && null === $race['read_handle'], 'An open-time identity change must close the handle and fail closed.');

$replacementPath = $nestedRoot . '/replacement.txt';
$originalPath    = $nestedRoot . '/reader-original.txt';
$sourceCacheClears = 0;
local_mount_source_assert(false !== file_put_contents($replacementPath, 'replacement bytes'), 'The replacement source file must be created.');
$replacementSource = new Free_Library_Local_Mount_Source(
    $sourceId,
    'Library',
    true,
    7,
    'library',
    $allowlist,
    static fn(): string => '2026-08-25 12:00:00',
    array(
        'clearstatcache' => static function (bool $clearRealpath, string $path) use (&$sourceCacheClears): void {
            ++$sourceCacheClears;
            clearstatcache($clearRealpath, $path);
        },
        'fopen' => static function (string $path, string $mode) use ($filePath, $replacementPath, $originalPath) {
            local_mount_source_assert($filePath === $path, 'The replacement seam may alter only the resolved source file.');
            local_mount_source_assert(rename($filePath, $originalPath), 'The original source file must be atomically moved before open.');
            local_mount_source_assert(rename($replacementPath, $filePath), 'The replacement source file must be atomically installed before open.');
            return fopen($path, $mode);
        },
    )
);
$replacementRace = $replacementSource->open_read($reference, $context);
local_mount_source_assert($sourceCacheClears > 0, 'Open must clear PHP filesystem caches for the exact path before reading.');
local_mount_source_assert('conflict' === $replacementRace['state'] && null === $replacementRace['read_handle'], 'A real atomic leaf replacement before open must close the handle and fail closed.');
local_mount_source_assert(unlink($filePath), 'The replacement source file must be removed after the race test.');
local_mount_source_assert(rename($originalPath, $filePath), 'The original source file must be restored after the race test.');

$folderRoot = $temporaryRoot . '/books';
local_mount_source_assert(mkdir($folderRoot, 0700), 'The folder source directory must be created.');
local_mount_source_assert(false !== file_put_contents($folderRoot . '/inside.txt', 'inside bytes'), 'The inside folder file must be created.');
$folderSource = new Free_Library_Local_Mount_Source($sourceId, 'Library', true, 7, 'library', $allowlist, static fn(): string => '2026-08-25 12:00:00', array(), 'books');
local_mount_source_assert('ready' === $folderSource->readiness()['state'], 'A present folder under a ready root must be ready.');
$insideReference = local_mount_source_reference($sourceId, 7, 'books/inside.txt');
$insideStat = $folderSource->stat($insideReference);
local_mount_source_assert('ok' === $insideStat['state'] && 'inside.txt' === $insideStat['observation']['display_name'], 'A folder source must stat a file under its folder.');
$outsideReference = local_mount_source_reference($sourceId, 7, 'nested/reader.txt');
$outsideStat = $folderSource->stat($outsideReference);
local_mount_source_assert('denied' === $outsideStat['state'] && 'forbidden' === $outsideStat['reason_code'] && null === $outsideStat['observation'], 'A folder source must refuse stat outside its folder.');
$prefixOutsideReference = local_mount_source_reference($sourceId, 7, 'books-other/inside.txt');
local_mount_source_assert('denied' === $folderSource->stat($prefixOutsideReference)['state'], 'A folder prefix must end at a component boundary.');
$outsideRead = $folderSource->open_read($outsideReference, $context);
local_mount_source_assert('denied' === $outsideRead['state'] && 'forbidden' === $outsideRead['reason_code'] && null === $outsideRead['read_handle'], 'A folder source must refuse open_read outside its folder.');
$insideRead = $folderSource->open_read($insideReference, $context);
local_mount_source_assert('ok' === $insideRead['state'] && 'inside bytes' === stream_get_contents($insideRead['read_handle']), 'A folder source must read inside its folder.');
fclose($insideRead['read_handle']);

$linkDirectory = $temporaryRoot . '/linked-books';
local_mount_source_assert(symlink($folderRoot, $linkDirectory), 'The disposable folder symlink must be created.');
$linkedFolderSource = new Free_Library_Local_Mount_Source($sourceId, 'Library', true, 7, 'library', $allowlist, static fn(): string => '2026-08-25 12:00:00', array(), 'linked-books');
local_mount_source_assert('ready' !== $linkedFolderSource->readiness()['state'], 'A folder reached through a symlink component must not be ready.');

// A Nextcloud marker at, above or below the folder: files under it are read through WebDAV only.
local_mount_source_assert(mkdir($folderRoot . '/shelf', 0700) && false !== file_put_contents($folderRoot . '/shelf/deep.txt', 'deep bytes'), 'The nested folder fixture must be created.');
$shelfSource = new Free_Library_Local_Mount_Source($sourceId, 'Library', true, 7, 'library', $allowlist, static fn(): string => '2026-08-25 12:00:00', array(), 'books/shelf');
$deepReference = local_mount_source_reference($sourceId, 7, 'books/shelf/deep.txt');
local_mount_source_assert('ready' === $shelfSource->readiness()['state'] && 'ok' === $shelfSource->stat($deepReference)['state'], 'A nested folder without a marker must be ready.');
foreach (array('.ncdata', '.ocdata') as $marker) {
    local_mount_source_assert(false !== file_put_contents($folderRoot . '/' . $marker, ''), 'The marker must be created.');
    foreach (array($folderSource, $shelfSource) as $markedSource) {
        $markedReadiness = $markedSource->readiness();
        local_mount_source_assert('incompatible' === $markedReadiness['state'] && 'forbidden' === $markedReadiness['reason_code'], 'A folder in or below a marked directory must not be ready.');
    }
    $markedStat = $shelfSource->stat($deepReference);
    $markedRead = $shelfSource->open_read($deepReference, $context);
    local_mount_source_assert('denied' === $markedStat['state'] && 'denied' === $markedRead['state'] && null === $markedRead['read_handle'], 'A file below a marked directory must not be read.');
    local_mount_source_assert(unlink($folderRoot . '/' . $marker), 'The marker must be removed.');
}
local_mount_source_assert(false !== file_put_contents($folderRoot . '/shelf/.ncdata', ''), 'The lower marker must be created.');
local_mount_source_assert('ready' === $folderSource->readiness()['state'] && 'ok' === $folderSource->stat($insideReference)['state'] && 'denied' === $folderSource->stat($deepReference)['state'], 'A marker below the folder must refuse only the files under it.');
$deepRoot = new Free_Library_Local_Mount_Source($sourceId, 'Library', true, 7, 'deep', new Free_Library_Local_Mount_Allowlist(array('deep' => $folderRoot)), static fn(): string => '2026-08-25 12:00:00');
local_mount_source_assert('ready' === $deepRoot->readiness()['state'], 'A root without a marker above it must be ready.');
local_mount_source_assert(false !== file_put_contents($temporaryRoot . '/.ncdata', ''), 'The marker above the root must be created.');
local_mount_source_assert('incompatible' === $deepRoot->readiness()['state'], 'A root must be refused when a directory above it became a Nextcloud data directory.');
local_mount_source_assert(unlink($temporaryRoot . '/.ncdata'), 'The marker above the root must be removed.');
local_mount_source_assert(unlink($folderRoot . '/shelf/.ncdata') && unlink($folderRoot . '/shelf/deep.txt') && rmdir($folderRoot . '/shelf'), 'The nested folder fixture must be removed.');

local_mount_source_assert(unlink($folderRoot . '/inside.txt'), 'The inside folder file must be removed.');
local_mount_source_assert(rmdir($folderRoot), 'The folder source directory must be removed.');
local_mount_source_assert('ready' !== $folderSource->readiness()['state'], 'Readiness must fail when the configured folder vanished.');
local_mount_source_assert(unlink($linkDirectory), 'The disposable folder symlink must be removed.');

$sourceCode = file_get_contents(dirname(__DIR__) . '/free-library/includes/core/class-free-library-local-mount-source.php');
local_mount_source_assert(false !== $sourceCode, 'The local-mount source must be readable for source checks.');
foreach (array('add_action(', 'add_filter(', 'register_rest_route(', '$wpdb', 'get_option(', 'update_option(', 'wp_remote_', 'RecursiveDirectoryIterator', 'Free_Library_Policy_Service', 'Free_Library_Local_Storage') as $forbidden) {
    local_mount_source_assert(false === strpos($sourceCode, $forbidden), "The detached source must not use {$forbidden}.");
}

unlink($filePath);
rmdir($nestedRoot);
rmdir($temporaryRoot);
fwrite(STDOUT, "PASS: local mount source contract\n");

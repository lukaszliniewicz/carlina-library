<?php

declare(strict_types=1);

define('ABSPATH', __DIR__ . '/fake-wordpress/');

require_once dirname(__DIR__) . '/free-library/includes/core/interface-free-library-source-configuration-handler.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-source-canonical-json.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-local-mount-configuration-handler.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-local-mount-allowlist.php';

function local_mount_assert(bool $condition, string $message): void
{
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
}

function local_mount_throws(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (InvalidArgumentException $exception) {
        return;
    }
    local_mount_assert(false, $message);
}

function local_mount_remove_tree(array $files, array $directories): void
{
    foreach ($files as $file) {
        if (is_link($file) || is_file($file) || file_exists($file)) {
            unlink($file);
        }
    }
    foreach (array_reverse($directories) as $directory) {
        if (is_dir($directory)) {
            rmdir($directory);
        }
    }
}

$handler = new Free_Library_Local_Mount_Configuration_Handler();
local_mount_assert('local_mount' === $handler->source_type(), 'The local-mount handler must expose its finite source type.');
local_mount_assert(1 === $handler->schema_version(), 'The local-mount handler must expose schema version 1.');
$normalized = $handler->normalize(array('mount_alias' => 'library'));
local_mount_assert(array('state', 'reason', 'payload') === array_keys($normalized), 'Accepted configuration must have the exact handler result shape.');
local_mount_assert('accepted' === $normalized['state'] && 'accepted' === $normalized['reason'], 'A valid alias must be accepted.');
local_mount_assert('{"mount_alias":"library"}' === $normalized['payload'], 'Accepted configuration must use canonical JSON.');
$wholeRootFingerprint = Free_Library_Source_Canonical_JSON::encode(array('mount_alias' => 'library'));
local_mount_assert('accepted' === $wholeRootFingerprint['state'] && hash('sha256', '{"mount_alias":"library"}') === $wholeRootFingerprint['fingerprint'], 'The whole-root canonical form and fingerprint must stay unchanged.');

$folderNormalized = $handler->normalize(array('mount_alias' => 'library', 'folder' => 'nested/books'));
local_mount_assert('accepted' === $folderNormalized['state'] && '{"folder":"nested/books","mount_alias":"library"}' === $folderNormalized['payload'], 'A valid folder must be accepted and canonicalized.');
$folderReordered = $handler->normalize(array('folder' => 'nested/books', 'mount_alias' => 'library'));
local_mount_assert('accepted' === $folderReordered['state'] && $folderNormalized['payload'] === $folderReordered['payload'], 'Folder configuration key order must normalize identically.');
foreach (array(
    '',
    '../books',
    'nested/../books',
    '/books',
    'books//nested',
    'books/',
    'books/.',
    'books/..',
    'books\\nested',
    "books/\nested",
    "books\0nested",
    'php://filter/books',
    str_repeat('a', 256) . '/books',
    array('books'),
    1,
) as $invalidFolder) {
    $rejected = $handler->normalize(array('mount_alias' => 'library', 'folder' => $invalidFolder));
    local_mount_assert(array('state', 'reason') === array_keys($rejected) && 'rejected' === $rejected['state'] && 'invalid_configuration' === $rejected['reason'], 'Bad folders must be refused as invalid configuration.');
}

foreach (array(
    array(),
    array('mount_alias' => ''),
    array('mount_alias' => 'Library'),
    array('mount_alias' => '1library'),
    array('mount_alias' => str_repeat('a', 64)),
    array('mount_alias' => 'library', 'path' => '/srv/library'),
    array('mount_alias' => 'library', 'url' => 'file:///srv/library'),
    array('mount_alias' => 'library', 'credential' => 'secret'),
    array('mount_alias' => array('library')),
) as $candidate) {
    $rejected = $handler->normalize($candidate);
    local_mount_assert(array('state', 'reason') === array_keys($rejected), 'Rejected configuration must be a finite redacted result.');
    local_mount_assert('rejected' === $rejected['state'] && 'invalid_configuration' === $rejected['reason'], 'Invalid configuration must fail closed.');
}

$temporaryRoot = sys_get_temp_dir() . '/free-library-local-mount-' . bin2hex(random_bytes(8));
$nestedRoot    = $temporaryRoot . '/nested';
$filePath      = $nestedRoot . '/reader.txt';
$linkDirectory = $temporaryRoot . '/linked-directory';
$linkFile      = $temporaryRoot . '/linked-file';
$rootLink      = $temporaryRoot . '-root-link';
$fifoPath      = $temporaryRoot . '/pipe';
$createdFiles  = array($filePath, $linkDirectory, $linkFile, $rootLink, $fifoPath);
$createdDirs   = array($temporaryRoot, $nestedRoot);

local_mount_assert(mkdir($temporaryRoot, 0700), 'The disposable test root must be created.');
local_mount_assert(mkdir($nestedRoot, 0700), 'The disposable nested directory must be created.');
local_mount_assert(false !== file_put_contents($filePath, 'local source test'), 'The disposable test file must be created.');

$callbackCalls = 0;
$noIoAllowlist = new Free_Library_Local_Mount_Allowlist(
    array('library' => $temporaryRoot),
    array(
        'lstat' => static function () use (&$callbackCalls): array {
            ++$callbackCalls;
            throw new RuntimeException('constructor performed filesystem I/O');
        },
    )
);
local_mount_assert(0 === $callbackCalls, 'Allowlist construction must not perform filesystem I/O.');
local_mount_assert('unavailable' === $noIoAllowlist->probe('library')['state'], 'A probe failure must remain finite when its injected filesystem fails.');

foreach (array(
    array('LIBRARY' => $temporaryRoot),
    array('library' => 'relative/path'),
    array('library' => '/tmp/../library'),
    array('library' => '/tmp//library'),
    array('library' => '/tmp/library/'),
    array('library' => 'php://memory'),
    array('library' => "\0/tmp/library"),
    array('library' => "/tmp/lib\\rary"),
    array('library' => "/tmp/lib\nary"),
    array('library' => "/tmp/" . "\xC3\x28"),
) as $invalidMap) {
    local_mount_throws(static function () use ($invalidMap): void {
        new Free_Library_Local_Mount_Allowlist($invalidMap);
    }, 'Malformed deployment paths must be rejected lexically without probing the host.');
}

$allowlist = new Free_Library_Local_Mount_Allowlist(array('library' => $temporaryRoot));
$probe     = $allowlist->probe('library');
local_mount_assert('ok' === $probe['state'] && 'accepted' === $probe['reason_code'], 'A readable disposable root must probe successfully.');
local_mount_assert($temporaryRoot === $probe['root_path'], 'Accepted probe results may carry the internal canonical root.');
local_mount_assert(is_array($probe['root_stat']), 'Accepted probe results must carry root identity metadata.');

foreach (array('', '../reader.txt', 'nested/../reader.txt', '/nested/reader.txt', 'nested//reader.txt', 'nested/.', 'nested/..', 'php://filter/resource=reader.txt', "nested/reader\n.txt", "nested/reader\\.txt", "nested/\0reader.txt", str_repeat('a', 256) . '/reader.txt') as $invalidLocator) {
    local_mount_assert(false === Free_Library_Local_Mount_Allowlist::valid_locator($invalidLocator), 'Unsafe locators must be rejected before filesystem access.');
    $rejected = $allowlist->resolve_file('library', $invalidLocator);
    local_mount_assert(in_array($rejected['state'], array('failed', 'unavailable', 'conflict'), true), 'Invalid locators must return a finite failure state.');
    $serialized = json_encode($rejected, JSON_THROW_ON_ERROR);
    local_mount_assert(false === strpos($serialized, $temporaryRoot) && false === strpos($serialized, 'library'), 'Failure results must not disclose aliases or paths.');
}

$resolved = $allowlist->resolve_file('library', 'nested/reader.txt');
local_mount_assert('ok' === $resolved['state'] && 'accepted' === $resolved['reason_code'], 'A regular readable file must resolve.');
local_mount_assert($filePath === $resolved['path'], 'The accepted internal resolution must identify the canonical file.');
local_mount_assert(is_array($resolved['root_stat']) && is_array($resolved['leaf_stat']), 'Accepted resolution must carry root and leaf identity metadata.');
$resolvedRootDirectory = $allowlist->resolve_directory('library', null);
local_mount_assert('ok' === $resolvedRootDirectory['state'] && $temporaryRoot === $resolvedRootDirectory['path'], 'The trusted directory resolver must accept the canonical mount root.');
$resolvedDirectory = $allowlist->resolve_directory('library', 'nested');
local_mount_assert('ok' === $resolvedDirectory['state'] && $nestedRoot === $resolvedDirectory['path'] && is_array($resolvedDirectory['directory_stat']), 'The trusted directory resolver must retain the checked directory identity.');
$directoryAsFile = $allowlist->resolve_directory('library', 'nested/reader.txt');
local_mount_assert('unavailable' === $directoryAsFile['state'] && 'not_found' === $directoryAsFile['reason_code'], 'Regular files must not resolve as traversal directories.');

foreach (array('unknown', 'Library', '') as $alias) {
    $failure = $allowlist->probe($alias);
    local_mount_assert(in_array($failure['state'], array('failed', 'unavailable', 'conflict'), true), 'Unknown aliases must fail closed.');
    $serialized = json_encode($failure, JSON_THROW_ON_ERROR);
    local_mount_assert(false === strpos($serialized, $temporaryRoot) && ('' === $alias || false === strpos($serialized, $alias)), 'Unknown-alias failures must be redacted.');
}
$missing = $allowlist->resolve_file('library', 'nested/missing.txt');
local_mount_assert('unavailable' === $missing['state'] && 'not_found' === $missing['reason_code'], 'Missing files must return a finite not-found result.');
$missingDirectory = $allowlist->resolve_directory('library', 'nested/missing');
local_mount_assert('unavailable' === $missingDirectory['state'] && 'not_found' === $missingDirectory['reason_code'], 'Missing traversal directories must return a finite not-found result.');
$directory = $allowlist->resolve_file('library', 'nested');
local_mount_assert('unavailable' === $directory['state'] && 'not_found' === $directory['reason_code'], 'Directories must not resolve as regular files.');

local_mount_assert(symlink($nestedRoot, $linkDirectory), 'The disposable intermediate symlink must be created.');
local_mount_assert(symlink($filePath, $linkFile), 'The disposable leaf symlink must be created.');
local_mount_assert(symlink($temporaryRoot, $rootLink), 'The disposable root symlink must be created.');
local_mount_assert('unavailable' === $allowlist->resolve_file('library', 'linked-directory/reader.txt')['state'], 'Intermediate symlinks must fail closed.');
local_mount_assert('unavailable' === $allowlist->resolve_file('library', 'linked-file')['state'], 'Leaf symlinks must fail closed.');
$symlinkRoot = new Free_Library_Local_Mount_Allowlist(array('library' => $rootLink));
local_mount_assert('unavailable' === $symlinkRoot->probe('library')['state'], 'Root symlinks must fail closed.');

if (function_exists('posix_mkfifo')) {
    local_mount_assert(posix_mkfifo($fifoPath, 0600), 'The disposable FIFO must be created.');
    $fifo = $allowlist->resolve_file('library', 'pipe');
    local_mount_assert('unavailable' === $fifo['state'] && 'not_found' === $fifo['reason_code'], 'FIFOs must not resolve as regular files.');
}

$missingRoot = new Free_Library_Local_Mount_Allowlist(array('library' => $temporaryRoot . '-missing'));
local_mount_assert('unavailable' === $missingRoot->probe('library')['state'], 'Missing roots must fail closed.');

$rootChecks     = 0;
$cacheClears    = 0;
$replacement    = $temporaryRoot . '-replacement';
$originalRoot   = $temporaryRoot . '-original';
$rootWasSwapped = false;
local_mount_assert(mkdir($replacement, 0700), 'The disposable replacement root must be created.');
$raceAllowlist = new Free_Library_Local_Mount_Allowlist(
    array('library' => $temporaryRoot),
    array(
        'clearstatcache' => static function (bool $clearRealpath, string $path) use (&$cacheClears): void {
            ++$cacheClears;
            clearstatcache($clearRealpath, $path);
        },
        'lstat' => static function (string $path) use (&$rootChecks, &$rootWasSwapped, $temporaryRoot, $replacement, $originalRoot) {
            if ($path === $temporaryRoot) {
                ++$rootChecks;
                if (3 === $rootChecks) {
                    local_mount_assert(rename($temporaryRoot, $originalRoot), 'The original root must be atomically moved for the replacement test.');
                    local_mount_assert(rename($replacement, $temporaryRoot), 'The replacement root must be atomically installed for the replacement test.');
                    $rootWasSwapped = true;
                }
            }
            $stat = lstat($path);
            return $stat;
        },
    )
);
$race = $raceAllowlist->resolve_file('library', 'nested/reader.txt');
local_mount_assert($rootWasSwapped && $cacheClears > 0, 'The root replacement test must exercise fresh native filesystem probes.');
local_mount_assert('conflict' === $race['state'] && 'conflict' === $race['reason_code'], 'A real atomic root replacement must fail closed.');
local_mount_assert(rmdir($temporaryRoot), 'The empty replacement root must be removed after the replacement test.');
local_mount_assert(rename($originalRoot, $temporaryRoot), 'The original root must be restored after the replacement test.');

foreach (array(
    'free-library/includes/core/class-free-library-local-mount-configuration-handler.php',
    'free-library/includes/core/class-free-library-local-mount-allowlist.php',
) as $relativePath) {
    $source = file_get_contents(dirname(__DIR__) . '/' . $relativePath);
    local_mount_assert(false !== $source, "Expected {$relativePath} to be readable.");
    foreach (array('add_action(', 'add_filter(', '$wpdb', 'curl_exec(', 'wp_remote_', 'RecursiveDirectoryIterator', 'file_put_contents(', 'fopen(') as $forbidden) {
        local_mount_assert(false === strpos($source, $forbidden), "{$relativePath} must remain detached from {$forbidden}.");
    }
}

local_mount_remove_tree($createdFiles, $createdDirs);
fwrite(STDOUT, "PASS: local mount configuration and allowlist contract\n");

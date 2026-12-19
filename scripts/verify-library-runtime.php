<?php

declare(strict_types=1);

function fail_runtime_verification(string $message): void
{
    fwrite(STDERR, "Composer runtime verification failed: {$message}\n");
    exit(1);
}

function read_json_file(string $path): array
{
    if (!is_file($path) || !is_readable($path)) {
        fail_runtime_verification("missing or unreadable file: {$path}");
    }

    try {
        $decoded = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
    } catch (Throwable $error) {
        fail_runtime_verification("invalid JSON in {$path}: {$error->getMessage()}");
    }

    if (!is_array($decoded)) {
        fail_runtime_verification("expected a JSON object in {$path}");
    }

    return $decoded;
}

function package_reference(array $package): string
{
    $reference = $package['dist']['reference'] ?? $package['source']['reference'] ?? '';
    return is_string($reference) ? $reference : '';
}

function index_packages(array $packages, string $source): array
{
    $indexed = [];
    foreach ($packages as $package) {
        if (!is_array($package) || !isset($package['name'], $package['version'])) {
            fail_runtime_verification("malformed package record in {$source}");
        }

        $name = $package['name'];
        $version = $package['version'];
        if (!is_string($name) || $name === '' || !is_string($version) || $version === '') {
            fail_runtime_verification("malformed package identity in {$source}");
        }
        if (isset($indexed[$name])) {
            fail_runtime_verification("duplicate package {$name} in {$source}");
        }

        $indexed[$name] = [
            'version' => $version,
            'reference' => package_reference($package),
        ];
    }

    ksort($indexed);
    return $indexed;
}

if ($argc !== 2) {
    fail_runtime_verification('usage: php verify-library-runtime.php <plugin-root>');
}

$root = realpath($argv[1]);
if ($root === false || !is_dir($root)) {
    fail_runtime_verification('plugin root does not exist');
}

$composerJsonPath = $root . DIRECTORY_SEPARATOR . 'composer.json';
$composerLockPath = $root . DIRECTORY_SEPARATOR . 'composer.lock';
$vendorPath = $root . DIRECTORY_SEPARATOR . 'vendor';
$autoloadPath = $vendorPath . DIRECTORY_SEPARATOR . 'autoload.php';
$installedPath = $vendorPath . DIRECTORY_SEPARATOR . 'composer' . DIRECTORY_SEPARATOR . 'installed.json';

if (is_link($vendorPath)) {
    fail_runtime_verification('vendor must not be a symbolic link');
}
foreach ([$composerJsonPath, $composerLockPath, $autoloadPath, $installedPath] as $requiredPath) {
    if (!is_file($requiredPath) || !is_readable($requiredPath)) {
        fail_runtime_verification("missing or unreadable file: {$requiredPath}");
    }
}

$composerJson = read_json_file($composerJsonPath);
$lock = read_json_file($composerLockPath);
$installed = read_json_file($installedPath);

$requirements = $composerJson['require'] ?? null;
if (!is_array($requirements)
    || ($requirements['google/apiclient'] ?? null) !== '^2.15'
    || ($requirements['guzzlehttp/guzzle'] ?? null) !== '^7.9'
    || ($requirements['psr/cache'] ?? null) !== '^2.0 || ^3.0'
) {
    fail_runtime_verification('composer.json does not declare the reviewed production requirements');
}

$lockedPackages = index_packages($lock['packages'] ?? [], 'composer.lock');
$installedPackages = index_packages($installed['packages'] ?? $installed, 'vendor/composer/installed.json');

if (array_keys($lockedPackages) !== array_keys($installedPackages)) {
    $missing = array_diff(array_keys($lockedPackages), array_keys($installedPackages));
    $unexpected = array_diff(array_keys($installedPackages), array_keys($lockedPackages));
    fail_runtime_verification(
        'installed package set differs from the lock'
        . ($missing ? '; missing: ' . implode(', ', $missing) : '')
        . ($unexpected ? '; unexpected: ' . implode(', ', $unexpected) : '')
    );
}

foreach ($lockedPackages as $name => $lockedPackage) {
    $installedPackage = $installedPackages[$name];
    if ($installedPackage['version'] !== $lockedPackage['version']) {
        fail_runtime_verification(
            "{$name} version {$installedPackage['version']} does not match locked {$lockedPackage['version']}"
        );
    }
    if ($lockedPackage['reference'] === '' || $installedPackage['reference'] !== $lockedPackage['reference']) {
        fail_runtime_verification("{$name} source/dist reference does not match the lock");
    }
}

require $autoloadPath;

$requiredClasses = [
    'Google_Client',
    'Google_Http_MediaFileUpload',
    'Google_Service_Drive',
    'Google_Service_Drive_DriveFile',
    'Google_Service_Drive_Permission',
    'Google_Service_YouTube',
    'Google_Service_YouTube_Caption',
];
foreach ($requiredClasses as $className) {
    if (!class_exists($className)) {
        fail_runtime_verification("required class {$className} does not autoload");
    }
}

$servicesPath = $vendorPath . DIRECTORY_SEPARATOR . 'google' . DIRECTORY_SEPARATOR
    . 'apiclient-services' . DIRECTORY_SEPARATOR . 'src';
$serviceDirectories = [];
foreach (new DirectoryIterator($servicesPath) as $entry) {
    if (!$entry->isDot() && $entry->isDir()) {
        $serviceDirectories[] = $entry->getFilename();
    }
}
sort($serviceDirectories);
if ($serviceDirectories !== ['Drive', 'YouTube']) {
    fail_runtime_verification(
        'Google service cleanup must retain exactly Drive and YouTube; found: '
        . implode(', ', $serviceDirectories)
    );
}

$googleVersion = $installedPackages['google/apiclient']['version'] ?? 'unknown';
fwrite(STDOUT, "Verified locked Composer runtime ({$googleVersion}; " . count($installedPackages) . " packages).\n");

import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { readFile } from 'node:fs/promises';
import { dirname, resolve } from 'node:path';
import process from 'node:process';
import { fileURLToPath } from 'node:url';
import {
    hasSensitiveJsonKey,
    withoutTranslationKeys,
    isForbiddenTrackedPath,
    redactedPathId,
} from './open-source-audit-policy.mjs';

const projectRoot = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const releaseMode = process.argv[2] === '--release';
if (process.argv.length > (releaseMode ? 3 : 2) || (process.argv[2] && !releaseMode)) {
    throw new Error('Usage: node scripts/audit-open-source-readiness.mjs [--release]');
}

const read = (relativePath) => readFile(resolve(projectRoot, relativePath), 'utf8');
const sha256 = (source) => createHash('sha256').update(source).digest('hex');

const [
    rootLicense,
    pluginLicense,
    packageSource,
    composerSource,
    pluginSource,
    translationTemplate,
    notices,
    readinessSource,
    installScriptPolicySource,
    packageLockSource,
] = await Promise.all([
    read('LICENSE'),
    read('free-library/LICENSE'),
    read('package.json'),
    read('free-library/composer.json'),
    read('free-library/free-library.php'),
    read('free-library/languages/free-library.pot'),
    read('free-library/THIRD_PARTY_NOTICES.md'),
    read('docs/inventory/open-source-readiness.v1.json'),
    read('docs/inventory/npm-install-scripts.v1.json'),
    read('package-lock.json'),
]);

assert.equal(rootLicense, pluginLicense, 'repository and packaged GPL texts must remain identical');
assert.match(rootLicense, /GNU GENERAL PUBLIC LICENSE\s+Version 2/);

const packageJson = JSON.parse(packageSource);
const composerJson = JSON.parse(composerSource);
const readiness = JSON.parse(readinessSource);
const installScriptPolicy = JSON.parse(installScriptPolicySource);
const packageLock = JSON.parse(packageLockSource);
assert.equal(packageJson.license, 'GPL-2.0-or-later');
for (const lifecycle of ['preinstall', 'install', 'postinstall']) {
    assert.equal(
        Object.hasOwn(packageJson.scripts ?? {}, lifecycle),
        false,
        `root npm ${lifecycle} requires an explicit install-script policy`,
    );
}
assert.equal(composerJson.license, 'GPL-2.0-or-later');
assert.match(pluginSource, /License:\s+GPLv2 or later/);
assert.doesNotMatch(pluginSource, /www\.example\.com|Free Religion Institute|\[fri_library\]/);
assert.doesNotMatch(
    translationTemplate,
    /Your Name|you@example\.com|Your Language Team|team@example\.com|www\.example\.com|Free Religion Institute|\[fri_library\]/,
);

for (const dependency of Object.keys(packageJson.dependencies ?? {})) {
    assert.ok(
        notices.includes(`\`${dependency}\``),
        `THIRD_PARTY_NOTICES.md omits direct runtime dependency ${dependency}`,
    );
}

for (const [installedLicense, packagedLicense] of [
    ['node_modules/pdfjs-dist/LICENSE', 'free-library/licenses/pdfjs-dist-Apache-2.0.txt'],
    ['node_modules/lucide-react/LICENSE', 'free-library/licenses/lucide-react-ISC-MIT.txt'],
    ['node_modules/tailwindcss/LICENSE', 'free-library/licenses/tailwindcss-MIT.txt'],
    ['node_modules/djvu-rs/LICENSE', 'free-library/licenses/djvu-rs-MIT.txt'],
    ['node_modules/djvu-rs/THIRD_PARTY_NOTICES', 'free-library/licenses/djvu-rs-notices.txt'],
    ['src/vendor/foliate-js/LICENSE', 'free-library/licenses/foliate-js-MIT.txt'],
    ['src/vendor/tinyasr/LICENSE', 'free-library/licenses/tinyasr-Apache-2.0.txt'],
]) {
    const [installed, packaged] = await Promise.all([
        read(installedLicense),
        read(packagedLicense),
    ]);
    assert.equal(
        sha256(installed),
        sha256(packaged),
        `${packagedLicense} drifted from the locked installed package`,
    );
}

execFileSync(
    process.execPath,
    [resolve(projectRoot, 'scripts/generate-third-party-inventory.mjs'), '--check'],
    { cwd: projectRoot, stdio: 'inherit' },
);

execFileSync(process.execPath, [resolve(projectRoot, 'scripts/audit-public-documentation.mjs')], {
    cwd: projectRoot,
    stdio: 'inherit',
});

assert.equal(installScriptPolicy.schema_version, 1);
const lockedInstallScripts = Object.entries(packageLock.packages ?? {})
    .filter(([, metadata]) => metadata.hasInstallScript === true)
    .map(([packagePath, metadata]) => ({
        path: packagePath,
        version: metadata.version,
        integrity: metadata.integrity,
    }))
    .sort((left, right) => left.path.localeCompare(right.path));
const reviewedInstallScripts = [...installScriptPolicy.entries].sort((left, right) =>
    left.path.localeCompare(right.path),
);
assert.deepEqual(
    lockedInstallScripts,
    reviewedInstallScripts.map((entry) => ({
        path: entry.path,
        version: entry.version,
        integrity: entry.integrity,
    })),
    'package install-script set drifted from the reviewed policy',
);
for (const entry of reviewedInstallScripts) {
    assert.equal(entry.decision, 'allow-locked');
    assert.ok(entry.reason.length > 40);
    try {
        const installedMetadata = JSON.parse(await read(`${entry.path}/package.json`));
        assert.equal(installedMetadata.version, entry.version);
        assert.equal(
            installedMetadata.scripts?.[entry.lifecycle],
            entry.command,
            `${entry.path} lifecycle command drifted from review`,
        );
    } catch (error) {
        if (error?.code !== 'ENOENT' || !entry.scope.includes('optional')) {
            throw error;
        }
    }
}

const trackedPaths = execFileSync('git', ['ls-files', '-z'], {
    cwd: projectRoot,
    encoding: 'utf8',
})
    .split('\0')
    .filter(Boolean);
const forbiddenTrackedPaths = trackedPaths.filter(isForbiddenTrackedPath);
if (forbiddenTrackedPaths.length > 0) {
    throw new Error(
        `Tracked secret-bearing or database paths require explicit audit: ${forbiddenTrackedPaths
            .map((path) => redactedPathId('path', path))
            .join(', ')}`,
    );
}

const sensitiveJsonPaths = [];
for (const trackedPath of trackedPaths.filter((path) => /\.(?:json|lock)$/i.test(path))) {
    try {
        const parsed = JSON.parse(await read(trackedPath));
        if (hasSensitiveJsonKey(withoutTranslationKeys(trackedPath, parsed))) {
            sensitiveJsonPaths.push(trackedPath);
        }
    } catch (error) {
        if (error instanceof SyntaxError) {
            continue;
        }
        throw error;
    }
}
if (sensitiveJsonPaths.length > 0) {
    throw new Error(
        `Structured credential keys require explicit audit: ${sensitiveJsonPaths
            .map((path) => redactedPathId('json', path))
            .join(', ')}`,
    );
}

assert.equal(readiness.schema_version, 1);
assert.equal(typeof readiness.release_ready, 'boolean');
assert.ok(
    Array.isArray(readiness.blockers) && readiness.blockers.length > 0,
    'public-release status must remain false while blockers are recorded',
);
for (const blocker of readiness.blockers) {
    assert.match(blocker.id, /^[A-Z]+-[0-9]{3}$/);
    assert.equal(typeof blocker.owner_action, 'string');
    assert.ok(blocker.owner_action.length > 20);
    assert.ok(['open', 'closed'].includes(blocker.state));
    if (blocker.state === 'closed') {
        assert.equal(typeof blocker.closure_evidence, 'string');
        assert.ok(
            blocker.closure_evidence.length > 20,
            `closed blocker ${blocker.id} requires closure evidence`,
        );
    }
}

const openBlockers = readiness.blockers.filter((blocker) => blocker.state === 'open');
if (openBlockers.length > 0) {
    assert.equal(
        readiness.release_ready,
        false,
        'public release cannot be marked ready while an open blocker remains',
    );
} else {
    assert.equal(
        readiness.release_ready,
        true,
        'public release must be marked ready when every recorded blocker is closed',
    );
}

if (releaseMode) {
    if (openBlockers.length > 0) {
        console.error(
            `Public release is blocked: ${openBlockers.map((blocker) => blocker.id).join(', ')}.`,
        );
        process.exitCode = 1;
    } else {
        console.log('Public release readiness has no open blockers.');
    }
} else {
    console.log(
        `Open-source audit contracts pass; public release has ${openBlockers.length} open and ${readiness.blockers.length - openBlockers.length} closed recorded decisions.`,
    );
}

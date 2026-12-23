import assert from 'node:assert/strict';
import { execFile as execFileCallback } from 'node:child_process';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { promisify } from 'node:util';
import {
    collectHistoricalZipObjects,
    hasSensitiveJsonKey,
    isForbiddenTrackedPath,
    parseZipListing,
    parseZipSummary,
    redactedPathId,
    withoutTranslationKeys,
} from '../scripts/open-source-audit-policy.mjs';

const root = new URL('../', import.meta.url);
const execFile = promisify(execFileCallback);

test('open-source contracts are current and the public release gate has no open blocker', async () => {
    const projectRoot = fileURLToPath(root);
    const [rootLicense, pluginLicense, inventorySource, readinessSource] = await Promise.all([
        readFile(new URL('LICENSE', root), 'utf8'),
        readFile(new URL('free-library/LICENSE', root), 'utf8'),
        readFile(new URL('free-library/third-party-components.json', root), 'utf8'),
        readFile(new URL('docs/inventory/open-source-readiness.v1.json', root), 'utf8'),
    ]);
    const inventory = JSON.parse(inventorySource);
    const readiness = JSON.parse(readinessSource);
    const packageJson = JSON.parse(await readFile(new URL('package.json', root), 'utf8'));

    assert.equal(rootLicense, pluginLicense);
    assert.match(rootLicense, /GNU GENERAL PUBLIC LICENSE\s+Version 2/);
    assert.equal(inventory.schema_version, 2);
    assert.equal(
        inventory.source_hashes,
        undefined,
        'the inventory records shipped components only',
    );
    assert.equal(inventory.npm.component_count, inventory.npm.components.length);
    assert.equal(inventory.composer.component_count, inventory.composer.components.length);
    assert.ok(inventory.npm.components.every((entry) => entry.license));
    assert.ok(inventory.composer.components.every((entry) => entry.license));
    assert.equal(readiness.release_ready, true);
    assert.ok(readiness.blockers.length > 0);
    const openBlockers = readiness.blockers.filter((blocker) => blocker.state === 'open');
    assert.equal(openBlockers.length, 0);
    for (const blocker of readiness.blockers) {
        assert.ok(['open', 'closed'].includes(blocker.state));
        if (blocker.state === 'closed') {
            assert.equal(typeof blocker.closure_evidence, 'string');
            assert.ok(blocker.closure_evidence.length > 20);
        }
    }
    for (const lifecycle of ['preinstall', 'install', 'postinstall']) {
        assert.equal(Object.hasOwn(packageJson.scripts, lifecycle), false);
    }

    const { stdout } = await execFile(
        process.execPath,
        [fileURLToPath(new URL('scripts/audit-open-source-readiness.mjs', root))],
        { cwd: projectRoot },
    );
    assert.match(stdout, /Open-source audit contracts pass/);

    const { stdout: releaseOutput } = await execFile(
        process.execPath,
        [fileURLToPath(new URL('scripts/audit-open-source-readiness.mjs', root)), '--release'],
        { cwd: projectRoot },
    );
    assert.match(releaseOutput, /Public release readiness has no open blockers/);
});

test('audit policy catches credential JSON and redacts path-shaped evidence', () => {
    assert.equal(isForbiddenTrackedPath('private/credentials.json'), true);
    assert.equal(isForbiddenTrackedPath('private/google-service_account-prod.json'), true);
    assert.equal(isForbiddenTrackedPath('docs/example.json'), false);
    assert.equal(hasSensitiveJsonKey({ oauth: { client_secret: 'ordinary-secret' } }), true);
    assert.equal(hasSensitiveJsonKey({ service: { apiKey: 'ordinary-secret' } }), true);
    assert.equal(hasSensitiveJsonKey({ request: { authorization: 'Bearer value' } }), true);
    assert.equal(hasSensitiveJsonKey({ oauth: { client_id: 'public-identifier' } }), false);

    const language = 'free-library/languages/free-library-pl_PL-free-library-react.json';
    const catalogue = { locale_data: { messages: { Password: ['Haslo'] } } };
    const flagged = (path, value) => hasSensitiveJsonKey(withoutTranslationKeys(path, value));
    assert.equal(flagged(language, catalogue), false);
    assert.equal(flagged(language, { ...catalogue, password: 'ordinary-secret' }), true);
    assert.equal(flagged('config/settings.json', catalogue), true);
    const nested = { locale_data: { messages: { Hello: { password: 'ordinary-secret' } } } };
    assert.equal(flagged(language, nested), true);

    const secretBearingPath = ['credentials-AK', 'IAABCDEFGHIJKLMNOP-production.json'].join('');
    const redacted = redactedPathId('path', secretBearingPath);
    assert.doesNotMatch(redacted, /AKIA|credentials|production/);
    assert.match(redacted, /^path#[0-9a-f]{12}$/);
});

test('historical archive discovery does not depend on Git representative paths', () => {
    const reusedBlob = 'e69de29bb2d1d6434b8b29ae775ad8c2e48c5391';
    const rawHistory = [
        `:000000 100644 ${'0'.repeat(40)} ${reusedBlob} A`,
        'releases/release bundle.zip',
        `:000000 100644 ${'0'.repeat(40)} ${reusedBlob} A`,
        'releases/tab\tbundle.zip',
        `:000000 100644 ${'0'.repeat(40)} ${reusedBlob} A`,
        'releases/new\nline.zip',
        `:000000 100644 ${'0'.repeat(40)} ${reusedBlob} A`,
        'diff-fenced',
    ].join('\0');
    const archives = collectHistoricalZipObjects(rawHistory);
    assert.equal(archives.size, 1);
    assert.deepEqual(
        [...archives.get(reusedBlob)],
        ['releases/release bundle.zip', 'releases/tab\tbundle.zip', 'releases/new\nline.zip'],
    );

    assert.deepEqual(
        parseZipSummary('2 files, 128 bytes uncompressed, 64 bytes compressed: 50.0%'),
        { entryCount: 2, uncompressedBytes: 128, compressedBytes: 64 },
    );
    assert.deepEqual(
        parseZipListing(
            '-rw-------  3.0 unx      128 tx       64 defN 26-Aug-20 00:00 folder/file with spaces.txt',
        ),
        [
            {
                mode: '-rw-------',
                uncompressedBytes: 128,
                compressedBytes: 64,
                path: 'folder/file with spaces.txt',
            },
        ],
    );
});

test('history scanner covers reachable patches and nested ZIP contents without printing values', async () => {
    const source = await readFile(new URL('scripts/audit-git-history.mjs', root), 'utf8');
    assert.match(source, /git[\s\S]*log[\s\S]*--all/);
    assert.match(source, /ls-files[\s\S]*--others[\s\S]*--exclude-standard/);
    assert.match(source, /--raw[\s\S]*-z[\s\S]*--no-renames[\s\S]*--diff-filter=AM/);
    assert.match(source, /unzip[\s\S]*-Z[\s\S]*-t/);
    assert.match(source, /unzip[\s\S]*-Z[\s\S]*-l/);
    assert.match(source, /unzip[\s\S]*-p/);
    assert.match(source, /historical ZIP entry could not be read/);
    assert.match(source, /values were intentionally redacted/);
    assert.doesNotMatch(source, /console\.error\(\s*text/);
    // Working-tree containment must be separator-neutral (Windows too).
    assert.match(source, /relative\(\s*projectRoot,\s*absolutePath\s*\)/);
    assert.doesNotMatch(source, /\$\{ projectRoot \}\//);
});

import test from 'node:test';
import assert from 'node:assert/strict';
import { execFile as execFileCallback } from 'node:child_process';
import { createHash } from 'node:crypto';
import { mkdir, mkdtemp, readFile, rm, symlink, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { promisify } from 'node:util';
import { checkFormat } from '../check-format.mjs';
import {
    GENERIC_FAILING_CHECKS,
    MANIFEST_NAME,
    checkTree,
    compileChecks,
    exportTree,
    findMissingScriptPaths,
    isClassificationExcluded,
    matchesAny,
    matchesPattern,
    parseAllowlist,
    parsePatterns,
    rewritePackageScripts,
    scanText,
    scanTree,
    validateReplacementProjection,
} from './export.mjs';

const execFile = promisify(execFileCallback);

async function git(cwd, ...args) {
    const { stdout } = await execFile('git', args, { cwd });
    return stdout;
}

async function tempDir(t) {
    const dir = await mkdtemp(path.join(tmpdir(), 'public-tree-test-'));
    t.after(() => rm(dir, { recursive: true, force: true }));
    return dir;
}

const FIXTURE_CLASSIFICATION = {
    schema_version: 1,
    rules: [
        {
            id: 'root-agents',
            match: 'AGENTS.md',
            match_type: 'exact',
            classification: 'private_operator',
        },
        { id: 'root-readme', match: 'README.md', match_type: 'exact', classification: 'public' },
        {
            id: 'root-ledger',
            match: 'IMPLEMENTATION_LEDGER.md',
            match_type: 'exact',
            classification: 'mixed_requires_projection',
        },
        {
            id: 'archive',
            match: 'docs/archive/',
            match_type: 'prefix',
            classification: 'private_historical',
        },
        { id: 'adr', match: 'docs/adr/', match_type: 'prefix', classification: 'public' },
        {
            id: 'runtime-document',
            match: 'free-library/MCP.md',
            match_type: 'exact',
            classification: 'public_runtime_document',
        },
    ],
    replacements: [{ source: 'AGENTS.md', target: 'README.md', policy_id: 'DOCS-004' }],
};

async function createFixtureRepo(t, { classification = FIXTURE_CLASSIFICATION } = {}) {
    const repo = await tempDir(t);
    await git(repo, 'init', '--quiet');
    await git(repo, 'config', 'user.email', 'fixture@example.invalid');
    await git(repo, 'config', 'user.name', 'Fixture');
    if (classification) {
        await execFile('mkdir', ['-p', path.join(repo, 'docs', 'inventory')]);
        await writeFile(
            path.join(repo, 'docs', 'inventory', 'public-source-boundary.v1.json'),
            `${JSON.stringify(classification, null, 4)}\n`,
        );
    }
    await writeFile(path.join(repo, 'README.md'), 'committed readme\n');
    await writeFile(path.join(repo, 'AGENTS.md'), 'private agents\n');
    await execFile('mkdir', ['-p', path.join(repo, 'docs', 'archive')]);
    await writeFile(path.join(repo, 'docs', 'archive', 'old.md'), 'historical evidence\n');
    await execFile('mkdir', ['-p', path.join(repo, 'docs', 'adr')]);
    await writeFile(path.join(repo, 'docs', 'adr', '0001-example.md'), '# Example\n');
    await git(repo, 'add', '-A');
    await git(repo, 'commit', '--quiet', '-m', 'fixture');
    return repo;
}

test('path patterns follow the documented syntax', () => {
    assert.ok(matchesPattern('AGENTS.md', 'AGENTS.md'));
    assert.ok(
        matchesPattern('AGENTS.md', 'nested/AGENTS.md'),
        'a basename pattern matches at any depth',
    );
    assert.ok(matchesPattern('docs/archive/', 'docs/archive/deep/file.md'));
    assert.ok(!matchesPattern('docs/archive/', 'docs/archive-extra/file.md'));
    assert.ok(
        matchesPattern(
            'tests/integration/network-*',
            'tests/integration/network-reference-deletion-rehearsal.php',
        ),
    );
    assert.ok(
        !matchesPattern('tests/integration/network-*', 'tools/phpstan/network-search-hosts.stub'),
    );
    assert.ok(
        matchesPattern(
            'free-library/build/pdf.worker.*.js',
            'free-library/build/pdf.worker.abc.js',
        ),
    );
    assert.ok(matchesPattern('**/private.json', 'a/b/private.json'));
});

test('lists parse comments, blanks and exemption marks', () => {
    assert.deepEqual(parsePatterns('# comment\n\ndocs/archive/\n!kept/\n'), [
        'docs/archive/',
        'kept/',
    ]);
    const allowlist = parseAllowlist(
        '!scripts/public-tree/**\t# checker\ntests/fixture.php\t# synthetic\n',
    );
    assert.deepEqual(allowlist.all, ['scripts/public-tree/**', 'tests/fixture.php']);
    assert.deepEqual(allowlist.fullyExempt, ['scripts/public-tree/**']);
});

test('the classification decides private, mixed and public paths', () => {
    assert.ok(isClassificationExcluded(FIXTURE_CLASSIFICATION, 'AGENTS.md'));
    assert.ok(isClassificationExcluded(FIXTURE_CLASSIFICATION, 'IMPLEMENTATION_LEDGER.md'));
    assert.ok(isClassificationExcluded(FIXTURE_CLASSIFICATION, 'docs/archive/2026/old.md'));
    assert.ok(!isClassificationExcluded(FIXTURE_CLASSIFICATION, 'README.md'));
    assert.ok(!isClassificationExcluded(FIXTURE_CLASSIFICATION, 'docs/adr/0001-example.md'));
    assert.ok(!isClassificationExcluded(FIXTURE_CLASSIFICATION, 'free-library/MCP.md'));
    assert.ok(!isClassificationExcluded(FIXTURE_CLASSIFICATION, 'src/index.tsx'));
});

test('replacement sources are excluded and public targets are present', () => {
    assert.deepEqual(
        validateReplacementProjection(FIXTURE_CLASSIFICATION, [
            'README.md',
            'docs/adr/0001-example.md',
        ]),
        [],
    );
    assert.match(
        validateReplacementProjection(FIXTURE_CLASSIFICATION, ['AGENTS.md']).join('\n'),
        /source AGENTS\.md is present[\s\S]*target README\.md is missing/,
    );
});

test('home paths, email addresses and private patterns are guarded', () => {
    const homeFailures = (text) => scanText('notes.txt', text).map((failure) => failure.kind);
    assert.deepEqual(homeFailures('Install under /home/operator/library.'), ['/home/ path']);
    assert.deepEqual(homeFailures('Restore from C:\\Users\\operator\\library.sql.'), [
        'Windows home path',
    ]);
    assert.deepEqual(homeFailures('The copy lives in /Users/operator/library.'), [
        'macOS home path',
    ]);
    assert.deepEqual(homeFailures('Switch to ~operator/library and back.'), ['tilde home path']);
    assert.deepEqual(homeFailures('A container path /var/www/html is not a home.'), []);
    assert.deepEqual(homeFailures('A bare ~/.local/share path names no one.'), []);

    const emailFailures = (text, options = {}, relPath = 'notes.txt') =>
        scanText(relPath, text, options).filter((failure) => failure.kind === 'email address');
    assert.equal(emailFailures('Write to reader@example.test.').length, 0);
    assert.equal(emailFailures('Write to someone@gmail.com.').length, 1);
    assert.equal(
        emailFailures('Write to someone@gmail.com.', {
            allowedEmails: new Set(['someone@gmail.com']),
        }).length,
        0,
    );
    assert.equal(
        emailFailures('See https://user@accounts.google.com/o/oauth2.', {}).length,
        0,
        'URL userinfo is not a contact',
    );
    assert.equal(
        emailFailures('Maintained by upstream@example.org.', {}, 'composer.lock').length,
        0,
        'lockfiles reproduce upstream contacts',
    );
    assert.equal(
        emailFailures('Copyright upstream@example.org.', {}, 'free-library/licenses/thing-MIT.txt')
            .length,
        0,
    );
    assert.equal(
        emailFailures(
            'Copyright upstream@example.org.',
            {},
            'src/assets/reader-fonts/opendyslexic-LICENSE.txt',
        ).length,
        0,
    );

    const privateChecks = compileChecks([
        { id: 'dev-host', kind: 'IARF development host', source: '\\bdev\\.private\\.test\\b' },
        {
            id: 'ssh-path',
            kind: 'SSH alias',
            source: '(?:^|[\\s\'"`:=])iarf(?:-dev)?:(?!//)(?=[/~])',
        },
    ]);
    const privateFailures = scanText('notes.txt', 'Deploy to dev.private.test.', {
        checks: [...GENERIC_FAILING_CHECKS, ...privateChecks],
    });
    assert.deepEqual(
        privateFailures.map((failure) => failure.kind),
        ['IARF development host'],
    );
    assert.deepEqual(
        scanText('notes.txt', 'The iarf_network identifier is a compatibility name.', {
            checks: [...GENERIC_FAILING_CHECKS, ...privateChecks],
        }),
        [],
    );
    assert.deepEqual(
        scanText('notes.txt', 'Read `iarf://site-translation-work/guidance` first.', {
            checks: [...GENERIC_FAILING_CHECKS, ...privateChecks],
        }),
        [],
        'an iarf:// resource URI is a compatibility name, not an SSH path',
    );
    assert.deepEqual(
        scanText('notes.txt', "addEventListener('iarf:branding-change:v1', update)", {
            checks: [...GENERIC_FAILING_CHECKS, ...privateChecks],
        }),
        [],
        'an iarf: event name is a compatibility name, not an SSH path',
    );
    assert.deepEqual(
        scanText('notes.txt', 'Copy to iarf:/var/www/plugin.', {
            checks: [...GENERIC_FAILING_CHECKS, ...privateChecks],
        }).map((failure) => failure.kind),
        ['SSH alias'],
    );
    assert.deepEqual(scanText('notes.txt', '/home/operator', { fullyExempt: true }), []);
});

test('symlinks are refused when absolute or escaping the tree', async (t) => {
    const root = await tempDir(t);
    await execFile('mkdir', ['-p', path.join(root, 'sub')]);
    await writeFile(path.join(root, 'sub', 'target.txt'), 'inside\n');
    await writeFile(path.join(root, 'excluded.txt'), 'excluded\n');
    await symlink('sub/target.txt', path.join(root, 'good-link'));
    await symlink('../outside.txt', path.join(root, 'escape-link'));
    await symlink('/etc/hostname', path.join(root, 'absolute-link'));

    const report = await scanTree(
        root,
        ['good-link', 'escape-link', 'absolute-link', 'excluded.txt'],
        { isExcluded: (relPath) => relPath === 'excluded.txt' },
    );
    const kinds = report.failures.map((failure) => `${failure.path}: ${failure.kind}`);
    assert.ok(!kinds.some((kind) => kind.startsWith('good-link:')));
    assert.ok(kinds.some((kind) => kind.startsWith('escape-link: symlink escapes tree')));
    assert.ok(kinds.some((kind) => kind.startsWith('absolute-link: absolute symlink')));
    assert.ok(kinds.includes('excluded.txt: excluded path present'));
});

test('the export reads the commit, never the working tree, and writes a manifest', async (t) => {
    const repo = await createFixtureRepo(t);
    const scratch = await tempDir(t);
    const dest = path.join(scratch, 'public-tree');

    // Uncommitted working-tree changes and untracked files must not leak.
    await writeFile(path.join(repo, 'README.md'), 'working tree readme\n');
    await writeFile(path.join(repo, 'untracked.txt'), 'untracked\n');
    await writeFile(path.join(repo, 'docs', 'archive', 'new.md'), 'uncommitted evidence\n');

    const result = await exportTree({ repoRoot: repo, ref: 'HEAD', destDir: dest });

    assert.equal(await readFile(path.join(dest, 'README.md'), 'utf8'), 'committed readme\n');
    await assert.rejects(readFile(path.join(dest, 'untracked.txt')));
    await assert.rejects(readFile(path.join(dest, 'AGENTS.md')));
    await assert.rejects(readFile(path.join(dest, 'docs', 'archive', 'old.md')));
    await assert.rejects(readFile(path.join(dest, 'docs', 'archive', 'new.md')));
    assert.ok(result.excludedPaths.includes('AGENTS.md'));

    const manifest = JSON.parse(await readFile(path.join(dest, MANIFEST_NAME), 'utf8'));
    assert.equal(manifest.source_commit, (await git(repo, 'rev-parse', 'HEAD')).trim());
    assert.ok(
        manifest.files.some(
            (entry) => entry.path === 'README.md' && /^[0-9a-f]{64}$/.test(entry.sha256),
        ),
    );

    const clean = await checkTree({ rootDir: dest });
    assert.deepEqual(clean.failures, []);

    await writeFile(path.join(dest, 'README.md'), 'tampered\n');
    const tampered = await checkTree({ rootDir: dest });
    assert.ok(
        tampered.failures.some(
            (failure) => failure.kind === 'content disagrees with the export manifest',
        ),
    );
});

test('the export refuses a non-empty destination, a destination inside the repository, and a ref without the classification', async (t) => {
    const repo = await createFixtureRepo(t);
    const scratch = await tempDir(t);
    const nonEmpty = path.join(scratch, 'non-empty');
    await execFile('mkdir', ['-p', nonEmpty]);
    await writeFile(path.join(nonEmpty, 'keep.txt'), 'keep\n');
    await assert.rejects(
        exportTree({ repoRoot: repo, destDir: nonEmpty }),
        /Destination is not empty/,
    );

    await assert.rejects(
        exportTree({ repoRoot: repo, destDir: path.join(repo, 'export') }),
        /Refusing to export inside the working tree/,
    );

    const bare = await createFixtureRepo(t, { classification: null });
    await assert.rejects(
        exportTree({ repoRoot: bare, destDir: path.join(scratch, 'bare') }),
        /document classification/,
    );
});

test('the tooling list keeps the exporter and excludes the private patterns', async () => {
    const patterns = parsePatterns(
        await readFile(new URL('./exclude.txt', import.meta.url), 'utf8'),
    );
    assert.ok(matchesAny(patterns, 'scripts/public-tree/private-patterns.json'));
    assert.ok(!matchesAny(patterns, 'scripts/public-tree/export.mjs'));
    assert.ok(!matchesAny(patterns, 'scripts/public-tree/README.md'));
});

test('package.json scripts naming excluded paths are rewritten', () => {
    const pkg = {
        scripts: {
            a: 'node tests/a.test.mjs',
            b: 'node tests/private.test.mjs',
            c: 'npm run b',
            d: 'npm run c && node scripts/ships.mjs',
            e: 'node scripts/private.mjs --flag',
            f: 'tools/phpstan/vendor/bin/phpstan analyse --configuration=tools/phpstan/phpstan.neon',
            g: 'scripts/private.mjs analyse --configuration=tools/phpstan/phpstan.neon',
        },
    };
    const relFiles = [
        'tests/a.test.mjs',
        'scripts/ships.mjs',
        'tools/phpstan/phpstan.neon',
        'package.json',
    ];
    const excluded = (relPath) =>
        relPath.startsWith('tests/private') ||
        relPath === 'scripts/private.mjs' ||
        relPath.startsWith('tools/phpstan/vendor/');

    const missing = findMissingScriptPaths(pkg, relFiles).map((failure) => failure.kind);
    assert.ok(
        missing.some((kind) =>
            kind.includes('script "b" names missing path tests/private.test.mjs'),
        ),
    );
    assert.ok(
        missing.some((kind) => kind.includes('script "e" names missing path scripts/private.mjs')),
    );

    const rewritten = rewritePackageScripts(pkg, excluded);
    assert.equal('b' in rewritten.scripts, false);
    assert.equal(
        'c' in rewritten.scripts,
        false,
        'a script that only calls a removed script goes too',
    );
    assert.equal(rewritten.scripts.d, 'node scripts/ships.mjs');
    assert.equal(rewritten.scripts.e, undefined);
    assert.equal(
        rewritten.scripts.f,
        pkg.scripts.f,
        'a binary that Composer installs under vendor/ is kept: the documented npm run check:phpstan must work',
    );
    assert.ok(
        !missing.some((kind) => kind.includes('script "f"')),
        'an installed-dependency path is not reported as missing',
    );
    assert.equal(
        'g' in rewritten.scripts,
        false,
        'a segment whose executable was removed is not kept as bare arguments',
    );
    assert.equal(rewritten.scripts.a, 'node tests/a.test.mjs');
});

test('the exported third-party inventory records the rewritten package.json', async (t) => {
    const repo = await createFixtureRepo(t);
    await writeFile(
        path.join(repo, 'package.json'),
        `${JSON.stringify(
            {
                name: 'fixture',
                scripts: { paired: 'php tests/private.test.php' },
            },
            null,
            4,
        )}\n`,
    );
    await execFile('mkdir', ['-p', path.join(repo, 'free-library')]);
    await writeFile(
        path.join(repo, 'free-library', 'third-party-components.json'),
        `${JSON.stringify(
            { schema_version: 1, source_hashes: { package_json_sha256: '0'.repeat(64) } },
            null,
            2,
        )}\n`,
    );
    await git(repo, 'add', '-A');
    await git(repo, 'commit', '--quiet', '-m', 'inventory fixture');

    const scratch = await tempDir(t);
    const dest = path.join(scratch, 'public-tree');
    await exportTree({
        repoRoot: repo,
        ref: 'HEAD',
        destDir: dest,
        excludePatterns: ['tests/private.test.php'],
    });
    const exportedPackage = await readFile(path.join(dest, 'package.json'));
    const inventory = JSON.parse(
        await readFile(path.join(dest, 'free-library', 'third-party-components.json'), 'utf8'),
    );
    assert.equal(
        inventory.source_hashes.package_json_sha256,
        createHash('sha256').update(exportedPackage).digest('hex'),
    );
    assert.equal('paired' in JSON.parse(exportedPackage).scripts, false);
});

test('the export refuses to rewrite a symlinked third-party inventory', async (t) => {
    const repo = await createFixtureRepo(t);
    await writeFile(
        path.join(repo, 'package.json'),
        `${JSON.stringify(
            {
                name: 'fixture',
                scripts: { paired: 'php tests/private.test.php' },
            },
            null,
            4,
        )}\n`,
    );
    await mkdir(path.join(repo, 'free-library'), { recursive: true });
    const inventoryTarget = path.join(repo, 'free-library', 'inventory-target.json');
    const inventory = {
        schema_version: 1,
        source_hashes: { package_json_sha256: '0'.repeat(64) },
    };
    await writeFile(inventoryTarget, `${JSON.stringify(inventory, null, 2)}\n`);
    await symlink(
        'inventory-target.json',
        path.join(repo, 'free-library', 'third-party-components.json'),
    );
    await git(repo, 'add', '-A');
    await git(repo, 'commit', '--quiet', '-m', 'symlinked inventory fixture');

    const scratch = await tempDir(t);
    const dest = path.join(scratch, 'public-tree');
    await assert.rejects(
        exportTree({
            repoRoot: repo,
            ref: 'HEAD',
            destDir: dest,
            excludePatterns: ['tests/private.test.php'],
        }),
        /third-party-components\.json: it is a symlink/,
    );
    // The tree is written before the refusal, so the exported link's target is
    // the file a write-through would change, not the fixture in the source repo.
    const exportedTarget = path.join(dest, 'free-library', 'inventory-target.json');
    assert.deepEqual(JSON.parse(await readFile(exportedTarget, 'utf8')), inventory);
});

test('an exported package.json and manifest pass the format gate', async (t) => {
    const repo = await createFixtureRepo(t);
    const repoRoot = fileURLToPath(new URL('../..', import.meta.url));
    await writeFile(
        path.join(repo, 'package.json'),
        `${JSON.stringify(
            {
                name: 'fixture',
                version: '1.0.0',
                scripts: {
                    keep: 'node scripts/keep.mjs',
                    drop: 'node scripts/drop.mjs',
                },
            },
            null,
            4,
        )}\n`,
    );
    for (const filename of ['.prettierrc.json', '.format-policy.json']) {
        await writeFile(path.join(repo, filename), await readFile(path.join(repoRoot, filename)));
    }
    await git(repo, 'add', '-A');
    await git(repo, 'commit', '--quiet', '-m', 'format fixture');

    const scratch = await tempDir(t);
    const dest = path.join(scratch, 'public-tree');
    await exportTree({ repoRoot: repo, ref: 'HEAD', destDir: dest });
    // The exported tree becomes a checkout-like Git repository for the gate.
    await git(dest, 'init', '--quiet');
    await git(dest, 'add', '-A');

    const result = await checkFormat({ cwd: dest });
    assert.deepEqual(result.diagnostics, []);
    assert.equal(result.failures, 0);
    assert.ok(result.checked >= 2);
});

test('the command line answers --help and refuses unknown options instead of exporting to them', async () => {
    const execFile = promisify(execFileCallback);
    const script = fileURLToPath(new URL('./export.mjs', import.meta.url));
    for (const flag of ['--help', '-h']) {
        const { stdout } = await execFile(process.execPath, [script, flag]);
        assert.match(stdout, /^Usage:/);
        assert.match(stdout, /--check <dir>/);
    }
    await assert.rejects(execFile(process.execPath, [script, '--dry-run']), (error) => {
        assert.equal(error.code, 2);
        assert.match(error.stderr, /Unknown option --dry-run/);
        return true;
    });
});

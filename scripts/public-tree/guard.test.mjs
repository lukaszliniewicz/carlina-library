import test from 'node:test';
import assert from 'node:assert/strict';
import { execFile as execFileCallback, spawn } from 'node:child_process';
import { mkdir, mkdtemp, readFile, rm, symlink, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { promisify } from 'node:util';
import { parseAddedLines, ruleOfKind } from './guard.mjs';
import {
    GENERIC_FAILING_CHECKS,
    compileChecks,
    emailHitLines,
    matchesPattern,
    parseAllowlist,
    parsePrivatePatterns,
    scanText,
    scanTree,
} from './scan.mjs';

const execFile = promisify(execFileCallback);
const guardScript = fileURLToPath(new URL('./guard.mjs', import.meta.url));
const installScript = fileURLToPath(new URL('../hooks/install.mjs', import.meta.url));
const repositoryRoot = fileURLToPath(new URL('../..', import.meta.url));
const ZERO_SHA = '0'.repeat(40);
const FIXTURE_HOST = 'guard-fixture.internal';
// Git fixtures must not see the developer's global or system configuration:
// a global core.hooksPath would surface as soon as a fixture removes its
// local override.
const ISOLATED_GIT_CONFIG = {
    GIT_CONFIG_GLOBAL: '/dev/null',
    GIT_CONFIG_NOSYSTEM: '1',
};

async function git(cwd, ...args) {
    const { stdout } = await execFile('git', args, {
        cwd,
        env: { ...process.env, ...ISOLATED_GIT_CONFIG },
    });
    return stdout;
}

async function tempDir(t) {
    const dir = await mkdtemp(path.join(tmpdir(), 'public-tree-guard-test-'));
    t.after(() => rm(dir, { recursive: true, force: true }));
    return dir;
}

async function createRepo(t, { email = 'noreply@github.com', parent = null } = {}) {
    let repo;
    if (parent) {
        repo = path.join(parent, 'repo');
        await mkdir(repo, { recursive: true });
    } else {
        repo = await tempDir(t);
    }
    await git(repo, 'init', '--quiet', '--initial-branch=main');
    await git(repo, 'config', 'user.name', 'Fixture');
    await git(repo, 'config', 'user.email', email);
    // Neutralise a global hooks path so fixture commits run no hooks.
    await git(repo, 'config', 'core.hooksPath', '.git/hooks');
    return repo;
}

async function commit(repo, message, { files = {}, env = {} } = {}) {
    for (const [name, content] of Object.entries(files)) {
        await mkdir(path.dirname(path.join(repo, name)), { recursive: true });
        await writeFile(path.join(repo, name), content);
    }
    await git(repo, 'add', '-A');
    await execFile(
        'git',
        ['-c', 'commit.gpgsign=false', 'commit', '--quiet', '--allow-empty', '-m', message],
        { cwd: repo, env: { ...process.env, ...env } },
    );
    return (await git(repo, 'rev-parse', 'HEAD')).trim();
}

// The patterns document has the private-patterns.json shape; the tests never
// read the real file.
async function writePatterns(t, checks) {
    const dir = await tempDir(t);
    const file = path.join(dir, 'private-patterns.json');
    await writeFile(file, `${JSON.stringify({ checks }, null, 4)}\n`);
    return file;
}

const FIXTURE_CHECKS = [
    {
        id: 'fixture-host',
        kind: 'Fixture private host',
        source: '\\bguard-fixture\\.internal\\b',
    },
];

async function runGuard(cwd, args, env = {}) {
    try {
        const { stdout, stderr } = await execFile(process.execPath, [guardScript, ...args], {
            cwd,
            env: { ...process.env, ...env },
        });
        return { code: 0, stdout, stderr };
    } catch (error) {
        return { code: error.code, stdout: error.stdout ?? '', stderr: error.stderr ?? '' };
    }
}

async function runInstaller(cwd) {
    try {
        const { stdout, stderr } = await execFile(process.execPath, [installScript], {
            cwd,
            env: { ...process.env, ...ISOLATED_GIT_CONFIG },
        });
        return { code: 0, stdout, stderr };
    } catch (error) {
        return { code: error.code, stdout: error.stdout ?? '', stderr: error.stderr ?? '' };
    }
}

function runHook(cwd, stdin, env, hook = 'scripts/hooks/pre-push') {
    return new Promise((resolve) => {
        const child = spawn('sh', [hook], { cwd, env });
        let stdout = '';
        let stderr = '';
        child.stdout.on('data', (chunk) => {
            stdout += chunk;
        });
        child.stderr.on('data', (chunk) => {
            stderr += chunk;
        });
        child.on('close', (code) => resolve({ code, stdout, stderr }));
        child.stdin.end(stdin);
    });
}

test('a private-pattern document needs a checks array', () => {
    assert.deepEqual(parsePrivatePatterns('{"checks":[]}'), []);
    for (const text of ['null', '{}', '{"checks":null}', '{"checks":{}}', '[]']) {
        assert.throws(() => parsePrivatePatterns(text), /checks array/, text);
    }
});

test('added content that looks like a diff header is still an added line', () => {
    const patch = [
        'diff --git a/notes.txt b/notes.txt',
        '--- a/notes.txt',
        '+++ b/notes.txt',
        '@@ -1,2 +1,3 @@',
        ' first',
        '+++ not a header',
        '+@@ also not a header',
        '-removed',
    ].join('\n');

    const { added } = parseAddedLines(patch);

    assert.deepEqual(
        added.map(({ path: relPath, line, text }) => [relPath, line, text]),
        [
            ['notes.txt', 2, '++ not a header'],
            ['notes.txt', 3, '@@ also not a header'],
        ],
    );
});

test('a private pattern in a commit message is refused and never echoed', async (t) => {
    const repo = await createRepo(t);
    await commit(repo, 'base', { files: { 'README.md': '# Fixture\n' } });
    await commit(repo, `Rotate ${FIXTURE_HOST} credentials`);
    const patterns = await writePatterns(t, FIXTURE_CHECKS);

    const result = await runGuard(repo, ['--range', 'HEAD^..HEAD', '--patterns', patterns]);

    assert.equal(result.code, 1);
    const output = `${result.stdout}${result.stderr}`;
    assert.match(output, /message line 1/);
    assert.match(output, /Fixture private host/);
    assert.ok(!output.includes(FIXTURE_HOST), 'the matched value must never be echoed');
    assert.match(output, /\*/);
});

test('an AI attribution excerpt masks a private pattern too', async (t) => {
    const repo = await createRepo(t);
    await commit(repo, 'base');
    await commit(repo, `Generated with AI on ${FIXTURE_HOST}`);
    const patterns = await writePatterns(t, FIXTURE_CHECKS);

    const result = await runGuard(repo, [
        '--range',
        'HEAD^..HEAD',
        '--identity',
        '--patterns',
        patterns,
    ]);

    assert.equal(result.code, 1);
    const output = `${result.stdout}${result.stderr}`;
    assert.match(output, /AI attribution \(generated-with trailer\)/);
    assert.ok(!output.includes(FIXTURE_HOST), 'the private value must be masked in the AI excerpt');
});

test('a personal author address is refused only with --identity', async (t) => {
    const repo = await createRepo(t);
    await commit(repo, 'base');
    await commit(repo, 'personal author', {
        env: {
            GIT_AUTHOR_NAME: 'Private Person',
            GIT_AUTHOR_EMAIL: 'person@example.invalid',
            GIT_COMMITTER_NAME: 'Private Person',
            GIT_COMMITTER_EMAIL: 'person@example.invalid',
        },
    });

    const without = await runGuard(repo, ['--range', 'HEAD^..HEAD']);
    assert.equal(without.code, 0, without.stdout + without.stderr);

    const withIdentity = await runGuard(repo, ['--range', 'HEAD^..HEAD', '--identity']);
    assert.equal(withIdentity.code, 1);
    const output = `${withIdentity.stdout}${withIdentity.stderr}`;
    assert.match(output, /identity not allowed/);
    assert.ok(!output.includes('person@example.invalid'), 'the rejected address is not echoed');
    assert.ok(!output.includes('Private Person'), 'the rejected name is not echoed');
});

test('an AI Co-Authored-By trailer is refused with --identity', async (t) => {
    const repo = await createRepo(t);
    await commit(repo, 'base');
    await commit(repo, 'feat: add thing\n\nCo-Authored-By: Claude <noreply@anthropic.com>');

    const result = await runGuard(repo, ['--range', 'HEAD^..HEAD', '--identity']);

    assert.equal(result.code, 1);
    assert.match(result.stdout, /AI attribution \(Co-Authored-By trailer\)/);
});

test('a value added in one commit and removed in the next is still refused by --range', async (t) => {
    const repo = await createRepo(t);
    const base = await commit(repo, 'base');
    await commit(repo, 'add', { files: { 'notes.txt': 'Write to /home/operator/secret\n' } });
    await commit(repo, 'remove', { files: { 'notes.txt': 'Write to nobody\n' } });

    const full = await runGuard(repo, ['--range', `${base}..HEAD`]);
    assert.equal(full.code, 1);
    assert.match(full.stdout, /notes\.txt line 1/);
    assert.match(full.stdout, /\/home\/ path/);
    assert.ok(!`${full.stdout}${full.stderr}`.includes('/home/operator'));

    // The tip commit alone no longer shows the value; the range still does.
    const tip = await runGuard(repo, ['--range', 'HEAD^..HEAD']);
    assert.equal(tip.code, 0);
});

test('the report masks a disallowed email address', async (t) => {
    const repo = await createRepo(t);
    await commit(repo, 'base');
    await commit(repo, 'contact', {
        files: { 'notes.txt': `Mail someone@${FIXTURE_HOST}\n` },
    });

    const result = await runGuard(repo, ['--range', 'HEAD^..HEAD']);

    assert.equal(result.code, 1);
    const output = `${result.stdout}${result.stderr}`;
    assert.match(output, /email address/);
    assert.ok(!output.includes(`someone@${FIXTURE_HOST}`));
});

test("a Dependabot commit's sign-off address passes", async (t) => {
    const repo = await createRepo(t);
    await commit(repo, 'base');
    await commit(
        repo,
        'Build(deps): bump a package\n\nSigned-off-by: dependabot[bot] <support@github.com>',
        { files: { 'notes.txt': 'bumped\n' } },
    );

    const result = await runGuard(repo, ['--range', 'HEAD^..HEAD']);

    assert.equal(result.code, 0, result.stdout + result.stderr);
});

test('an allowed address is accepted only as a whole address', () => {
    const allowed = new Set(['support@github.com']);
    assert.deepEqual(
        emailHitLines(
            [
                'Signed-off-by: dependabot[bot] <support@github.com>',
                'support@github.com',
                "contact: 'support@github.com'",
                'see `support@github.com`',
            ],
            'notes.txt',
            allowed,
        ),
        [],
    );
    assert.deepEqual(
        emailHitLines(['private!support@github.com', 'a/support@github.com'], 'notes.txt', allowed),
        [1, 2],
    );
});

test('a clean tree and range pass', async (t) => {
    const repo = await createRepo(t);
    await commit(repo, 'base', {
        files: { 'README.md': '# Fixture\n', 'src/a.mjs': 'export const a = 1;\n' },
    });
    await commit(repo, 'second', { files: { 'src/b.mjs': 'export const b = 2;\n' } });

    const result = await runGuard(repo, ['--tree', '--range', 'HEAD^..HEAD', '--identity']);

    assert.equal(result.code, 0, result.stdout + result.stderr);
    assert.match(result.stdout, /Public tree guard passed/);
});

test('--tree checks tracked files only', async (t) => {
    const repo = await createRepo(t);
    await commit(repo, 'base', { files: { 'README.md': '# Fixture\n' } });
    await writeFile(path.join(repo, 'notes.txt'), `Contact reader@${FIXTURE_HOST}\n`);

    const untracked = await runGuard(repo, ['--tree']);
    assert.equal(untracked.code, 0, untracked.stdout + untracked.stderr);

    await git(repo, 'add', '-A');
    const tracked = await runGuard(repo, ['--tree']);
    assert.equal(tracked.code, 1);
    assert.match(tracked.stdout, /notes\.txt line 1/);
});

test('an empty range passes', async (t) => {
    const repo = await createRepo(t);
    await commit(repo, 'base');

    const result = await runGuard(repo, ['--range', 'HEAD..HEAD']);

    assert.equal(result.code, 0, result.stdout + result.stderr);
    assert.match(result.stdout, /0 commit\(s\)/);
});

test('a zero base checks the commits no remote reaches', async (t) => {
    const repo = await createRepo(t);
    await commit(repo, 'base', { files: { 'README.md': '# Fixture\n' } });
    await commit(repo, 'leak', { files: { 'notes.txt': 'Deploy to /home/operator/secret\n' } });

    const result = await runGuard(repo, ['--range', `${ZERO_SHA}..HEAD`]);

    assert.equal(result.code, 1);
    assert.match(result.stdout, /notes\.txt line 1/);
});

test('a zero base does not treat a remote-tracking ref at the pushed head as published', async (t) => {
    const repo = await createRepo(t);
    await commit(repo, 'base', { files: { 'README.md': '# Fixture\n' } });
    await commit(repo, 'leak', { files: { 'notes.txt': 'Deploy to /home/operator/secret\n' } });
    await commit(repo, 'remove', { files: { 'notes.txt': 'Deploy to nobody\n' } });
    // actions/checkout with fetch-depth: 0 leaves origin/main at the pushed head.
    await git(repo, 'update-ref', 'refs/remotes/origin/main', 'HEAD');

    const result = await runGuard(repo, ['--range', `${ZERO_SHA}..HEAD`]);

    assert.equal(result.code, 1);
    assert.match(result.stdout, /notes\.txt line 1/);
    assert.match(result.stdout, /\/home\/ path/);
});

test('a zero base still skips history another remote ref publishes', async (t) => {
    const repo = await createRepo(t);
    const base = await commit(repo, 'base', {
        files: { 'notes.txt': 'Deploy to /home/operator/secret\n' },
    });
    // Published on another branch: its history is already public.
    await git(repo, 'update-ref', 'refs/remotes/origin/main', base);
    await commit(repo, 'later', { files: { 'README.md': '# Fixture\n' } });

    const result = await runGuard(repo, ['--range', `${ZERO_SHA}..HEAD`]);

    assert.equal(result.code, 0, result.stdout + result.stderr);
});

test('a UTF-16 file added and removed in the range is decoded before scanning', async (t) => {
    const repo = await createRepo(t);
    const base = await commit(repo, 'base', { files: { 'README.md': '# Fixture\n' } });
    await commit(repo, 'add', {
        files: {
            'notes.txt': Buffer.from('\uFEFFDeploy to /home/operator/secret\n', 'utf16le'),
        },
    });
    await commit(repo, 'remove', { files: { 'notes.txt': '' } });

    const result = await runGuard(repo, ['--range', `${base}..HEAD`]);

    assert.equal(result.code, 1);
    assert.match(result.stdout, /notes\.txt line 1/);
    assert.match(result.stdout, /\/home\/ path/);
    assert.ok(!`${result.stdout}${result.stderr}`.includes('/home/operator'));
});

test('a UTF-16 file that replaces a directory is scanned against no previous content', async (t) => {
    const repo = await createRepo(t);
    const base = await commit(repo, 'base', { files: { 'notes.txt/child': 'plain\n' } });
    await rm(path.join(repo, 'notes.txt'), { recursive: true });
    await commit(repo, 'replace the directory', {
        files: {
            'notes.txt': Buffer.from('\uFEFFDeploy to /home/operator/secret\n', 'utf16le'),
        },
    });

    const result = await runGuard(repo, ['--range', `${base}..HEAD`]);

    assert.equal(result.code, 1, result.stdout + result.stderr);
    assert.match(result.stdout, /notes\.txt line 1/);
    assert.ok(!`${result.stdout}${result.stderr}`.includes('/home/operator'));
});

test('a binary rename is not retried at /dev/null', async (t) => {
    const repo = await createRepo(t);
    const base = await commit(repo, 'base', { files: { 'old.custom': 'a\0b\0c' } });
    await git(repo, 'mv', 'old.custom', 'new.custom');
    await commit(repo, 'rename the binary');

    const result = await runGuard(repo, ['--range', `${base}..HEAD`]);

    assert.equal(result.code, 0, result.stdout + result.stderr);
});

test('a file renamed out of an exempt directory is checked at its destination', async (t) => {
    const repo = await createRepo(t);
    const base = await commit(repo, 'base', {
        files: { 'scripts/public-tree/fixture.txt': 'Deploy to /home/operator/secret\n' },
    });
    await mkdir(path.join(repo, 'src'), { recursive: true });
    await git(repo, 'mv', 'scripts/public-tree/fixture.txt', 'src/notes.txt');
    await commit(repo, 'move out of the exempt checker directory');

    const result = await runGuard(repo, ['--range', `${base}..HEAD`]);

    assert.equal(result.code, 1);
    assert.match(result.stdout, /src\/notes\.txt line 1/);
});

test('a multiline symlink target is stripped from the rule', () => {
    assert.equal(
        ruleOfKind('absolute symlink (/srv/private\n/home/operator/secret)'),
        'absolute symlink',
    );
    assert.equal(ruleOfKind('symlink escapes tree (../outside.txt)'), 'symlink escapes tree');
    assert.equal(ruleOfKind('email address'), 'email address');
});

test('a multiline symlink target is never echoed through the rule', async (t) => {
    const repo = await createRepo(t);
    const base = await commit(repo, 'base', { files: { 'README.md': '# Fixture\n' } });
    await symlink('/srv/private\n/home/operator/secret', path.join(repo, 'link'));
    await commit(repo, 'a link with a multiline target');

    for (const args of [['--tree'], ['--range', `${base}..HEAD`]]) {
        const result = await runGuard(repo, args);
        assert.equal(result.code, 1, result.stdout + result.stderr);
        const output = `${result.stdout}${result.stderr}`;
        assert.match(output, /absolute symlink/);
        assert.ok(!output.includes('/home/operator'), `the target must not be echoed: ${output}`);
    }
});

test('a symlink added and removed in the range is checked like the tree', async (t) => {
    const repo = await createRepo(t);
    const base = await commit(repo, 'base', { files: { 'README.md': '# Fixture\n' } });
    await symlink('/etc/hostname', path.join(repo, 'absolute-link'));
    await symlink('../outside.txt', path.join(repo, 'escape-link'));
    await symlink('README.md', path.join(repo, 'good-link'));
    await commit(repo, 'add links');
    for (const name of ['absolute-link', 'escape-link', 'good-link']) {
        await rm(path.join(repo, name));
    }
    await commit(repo, 'remove links');

    const result = await runGuard(repo, ['--range', `${base}..HEAD`]);

    assert.equal(result.code, 1);
    assert.match(result.stdout, /absolute symlink/);
    assert.match(result.stdout, /symlink escapes tree/);
    assert.doesNotMatch(result.stdout, /good-link/);
});

test('the pre-push hook fails closed when the ops checkout exists but its patterns file is unusable', async (t) => {
    const base = await tempDir(t);
    const repo = await createRepo(t, { parent: base });
    await commit(repo, 'base', { files: { 'README.md': '# Fixture\n' } });

    // The checkout carries the hook and the guard it runs.
    for (const relative of [
        'scripts/hooks/pre-push',
        'scripts/public-tree/guard.mjs',
        'scripts/public-tree/scan.mjs',
        'scripts/public-tree/allowlist.txt',
        'scripts/public-tree/allowed-emails.txt',
        'scripts/public-tree/allowed-identities.txt',
    ]) {
        const target = path.join(repo, relative);
        await mkdir(path.dirname(target), { recursive: true });
        await writeFile(target, await readFile(path.join(repositoryRoot, relative)));
    }
    // The sibling ops checkout exists, but its patterns file does not.
    await mkdir(path.join(base, 'free_library_ops'));

    const head = (await git(repo, 'rev-parse', 'HEAD')).trim();
    const env = { ...process.env };
    delete env.CARLINA_PRIVATE_PATTERNS;
    const result = await runHook(
        repo,
        `refs/heads/main ${head} refs/heads/main ${ZERO_SHA}\n`,
        env,
    );

    assert.notEqual(result.code, 0, 'the hook must refuse the push');
    assert.match(`${result.stdout}${result.stderr}`, /unreadable/);
});

test('a pre-push hook copied into another hooks directory still finds the guard', async (t) => {
    const repo = await createRepo(t);
    await commit(repo, 'base', { files: { 'README.md': '# Fixture\n' } });
    for (const relative of [
        'scripts/public-tree/guard.mjs',
        'scripts/public-tree/scan.mjs',
        'scripts/public-tree/allowlist.txt',
        'scripts/public-tree/allowed-emails.txt',
    ]) {
        const target = path.join(repo, relative);
        await mkdir(path.dirname(target), { recursive: true });
        await writeFile(target, await readFile(path.join(repositoryRoot, relative)));
    }
    const copied = path.join(repo, '.git', 'hooks', 'pre-push');
    await writeFile(copied, await readFile(path.join(repositoryRoot, 'scripts/hooks/pre-push')));

    const head = (await git(repo, 'rev-parse', 'HEAD')).trim();
    const env = { ...process.env };
    delete env.CARLINA_PRIVATE_PATTERNS;
    const result = await runHook(
        repo,
        `refs/heads/main ${head} refs/heads/main ${ZERO_SHA}\n`,
        env,
        copied,
    );

    assert.equal(result.code, 0, `${result.stdout}${result.stderr}`);
});

test('hooks:install sets the hooks path when nothing would be shadowed', async (t) => {
    const repo = await createRepo(t);
    await git(repo, 'config', '--unset', 'core.hooksPath');

    const installed = await runInstaller(repo);
    assert.equal(installed.code, 0, installed.stderr);
    assert.equal((await git(repo, 'config', '--get', 'core.hooksPath')).trim(), 'scripts/hooks');

    const again = await runInstaller(repo);
    assert.equal(again.code, 0, again.stderr);
    assert.match(again.stdout, /already installed/);
});

test('hooks:install leaves existing hooks and a custom hooks path unchanged', async (t) => {
    const repo = await createRepo(t);
    await git(repo, 'config', '--unset', 'core.hooksPath');
    await writeFile(path.join(repo, '.git', 'hooks', 'pre-commit'), '#!/bin/sh\nexit 0\n');

    const shadowed = await runInstaller(repo);
    assert.equal(shadowed.code, 1);
    assert.match(shadowed.stderr, /pre-commit/);
    assert.match(shadowed.stderr, /chain the guard/);
    await assert.rejects(git(repo, 'config', '--get', 'core.hooksPath'));

    const custom = await createRepo(t);
    await git(custom, 'config', 'core.hooksPath', '.husky');

    const conflict = await runInstaller(custom);
    assert.equal(conflict.code, 1);
    assert.match(conflict.stderr, /\.husky/);
    assert.equal((await git(custom, 'config', '--get', 'core.hooksPath')).trim(), '.husky');
});

test('the allowlist parses comments, blanks and exemption marks', () => {
    const allowlist = parseAllowlist(
        '!scripts/public-tree/**\t# checker\ntests/fixture.php\t# synthetic\n',
    );
    assert.deepEqual(allowlist.all, ['scripts/public-tree/**', 'tests/fixture.php']);
    assert.deepEqual(allowlist.fullyExempt, ['scripts/public-tree/**']);
});

test('path patterns follow the documented syntax', () => {
    assert.ok(matchesPattern('notes.md', 'notes.md'));
    assert.ok(
        matchesPattern('notes.md', 'nested/notes.md'),
        'a basename pattern matches at any depth',
    );
    assert.ok(matchesPattern('docs/archive/', 'docs/archive/deep/file.md'));
    assert.ok(!matchesPattern('docs/archive/', 'docs/archive-extra/file.md'));
    assert.ok(
        matchesPattern('tests/integration/runner-*', 'tests/integration/runner-migration.sh'),
    );
    assert.ok(
        !matchesPattern('tests/integration/runner-*', 'tools/phpstan/runner-search-hosts.stub'),
    );
    assert.ok(
        matchesPattern(
            'free-library/build/pdf.worker.*.js',
            'free-library/build/pdf.worker.abc.js',
        ),
    );
    assert.ok(matchesPattern('**/fixture.json', 'a/b/fixture.json'));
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

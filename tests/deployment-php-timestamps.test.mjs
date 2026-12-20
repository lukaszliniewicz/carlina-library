import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import {
    chmod,
    lstat,
    mkdir,
    mkdtemp,
    readdir,
    readFile,
    readlink,
    rm,
    stat,
    symlink,
    utimes,
    writeFile,
} from 'node:fs/promises';
import { tmpdir } from 'node:os';
import path from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { readOperationsFile } from './lib-public-tree.mjs';

const repositoryRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const deployers = [
    { file: 'deploy.ps1', heredoc: '$RemoteSwap = @"' },
    { file: 'deploy-dev.ps1', heredoc: '$remoteScript = @"' },
];
const expectedEscapedCommand = `find "\`$staging" -type f -name '*.php' -exec touch -m -- {} +`;
const expectedCommand = expectedEscapedCommand.replaceAll('`$', '$');

function run(command, args, options = {}) {
    const result = spawnSync(command, args, { encoding: 'utf8', ...options });
    assert.equal(
        result.status,
        0,
        `${command} ${args.join(' ')} failed (${result.status}): ${result.stderr || result.error || ''}`,
    );
    return result;
}

function commandAndBlock(source, deployer) {
    const start = source.indexOf(deployer.heredoc);
    assert.notEqual(start, -1, `${deployer.file} remote Bash heredoc was not found`);
    const end = source.indexOf('\n"@', start);
    assert.notEqual(end, -1, `${deployer.file} remote Bash heredoc was not terminated`);
    const block = source.slice(start, end);
    const commandLines = block
        .split(/\r?\n/)
        .map((line) => line.trim())
        .filter((line) => line === expectedEscapedCommand);
    assert.equal(
        commandLines.length,
        1,
        `${deployer.file} must contain one exact PHP timestamp command`,
    );

    const extraction = block.indexOf('tar -xzf "`$package" -C "`$staging"');
    const vendorGuard = block.indexOf(
        'if find "`$staging/vendor" -type l -print -quit | grep -q .; then',
    );
    const vendorGuardEnd = block.indexOf('\nfi', vendorGuard);
    const firstStagingAssert = block.indexOf('assert_release "`$staging"');
    const stagingSwap = block.indexOf('mv -- "`$staging" "`$plugin"');
    const command = commandLines[0].replaceAll('`$', '$');
    const commandIndex = block.indexOf(commandLines[0]);

    assert.notEqual(extraction, -1, `${deployer.file} extraction command was not found`);
    assert.notEqual(vendorGuard, -1, `${deployer.file} vendor symlink guard was not found`);
    assert.notEqual(vendorGuardEnd, -1, `${deployer.file} vendor symlink guard was not closed`);
    assert.notEqual(firstStagingAssert, -1, `${deployer.file} staging assertion was not found`);
    assert.notEqual(stagingSwap, -1, `${deployer.file} staging swap was not found`);
    assert.ok(commandIndex > extraction, `${deployer.file} normalization must follow extraction`);
    assert.ok(
        commandIndex > vendorGuardEnd,
        `${deployer.file} normalization must follow the vendor symlink guard`,
    );
    assert.ok(
        commandIndex < firstStagingAssert,
        `${deployer.file} normalization must precede staging validation`,
    );
    assert.ok(
        commandIndex < stagingSwap,
        `${deployer.file} normalization must precede the live swap`,
    );
    assert.equal(command, expectedCommand);

    return command;
}

function sha256(bytes) {
    return createHash('sha256').update(bytes).digest('hex');
}

async function listRegularFiles(directory, relativeDirectory = '') {
    const files = [];
    for (const entry of await readdir(directory, { withFileTypes: true })) {
        const relativePath = path.join(relativeDirectory, entry.name);
        const absolutePath = path.join(directory, entry.name);
        if (entry.isDirectory()) {
            files.push(...(await listRegularFiles(absolutePath, relativePath)));
        } else if (entry.isFile()) {
            files.push({ absolutePath, relativePath });
        }
    }
    return files;
}

async function fileSnapshot(files) {
    const entries = [];
    for (const file of files) {
        const [bytes, info] = await Promise.all([
            readFile(file.absolutePath),
            stat(file.absolutePath),
        ]);
        entries.push({
            ...file,
            hash: sha256(bytes),
            mode: info.mode & 0o7777,
            mtimeMs: info.mtimeMs,
        });
    }
    return entries;
}

async function createArchiveFixture(directory) {
    const source = path.join(directory, 'archive input');
    const staging = path.join(directory, 'extracted staging');
    const archive = path.join(directory, 'candidate.tgz');
    const externalTarget = path.join(directory, 'external.php');
    const zeroPhp = path.join(source, 'root file.php');
    const reusedPhp = path.join(source, 'vendor', 'nested', 'Composer Vendor.php');
    const futurePhp = path.join(source, 'vendor', 'future.php');
    const javascript = path.join(source, 'assets', 'app bundle.js');
    const text = path.join(source, 'notes.txt');
    const externalLink = path.join(source, 'links', 'nested', 'outside.php');

    await Promise.all([
        mkdir(path.dirname(zeroPhp), { recursive: true }),
        mkdir(path.dirname(reusedPhp), { recursive: true }),
        mkdir(path.dirname(javascript), { recursive: true }),
        mkdir(path.dirname(externalLink), { recursive: true }),
        mkdir(staging, { recursive: true }),
    ]);

    const entries = [
        { file: zeroPhp, content: '<?php return "root";\n', mode: 0o640 },
        { file: reusedPhp, content: '<?php return "vendor-reused";\n', mode: 0o600 },
        { file: futurePhp, content: '<?php return "vendor-future";\n', mode: 0o644 },
        { file: javascript, content: 'export const bundle = true;\n', mode: 0o751 },
        { file: text, content: 'timestamp fixture\n', mode: 0o604 },
    ];
    for (const entry of entries) {
        await writeFile(entry.file, entry.content);
        await chmod(entry.file, entry.mode);
        await utimes(entry.file, new Date(0), new Date(0));
    }

    await writeFile(externalTarget, '<?php return "outside";\n');
    await chmod(externalTarget, 0o640);
    await utimes(externalTarget, new Date(0), new Date(0));
    await symlink('../../../external.php', externalLink);

    run('tar', ['-czf', archive, '--format=pax', '--mtime=@0', '-C', source, '.']);
    run('tar', ['-xzf', archive, '-C', staging]);

    const extractedLink = path.join(staging, 'links', 'nested', 'outside.php');
    assert.equal(await readlink(extractedLink), '../../../external.php');
    assert.equal((await stat(externalTarget)).mtimeMs, 0);

    const extractedZeroPhp = path.join(staging, 'root file.php');
    const extractedReusedPhp = path.join(staging, 'vendor', 'nested', 'Composer Vendor.php');
    const extractedFuturePhp = path.join(staging, 'vendor', 'future.php');
    await Promise.all([
        utimes(extractedReusedPhp, new Date(Date.UTC(2001, 0, 1)), new Date(Date.UTC(2001, 0, 1))),
        utimes(extractedFuturePhp, new Date(Date.UTC(2099, 0, 1)), new Date(Date.UTC(2099, 0, 1))),
    ]);

    assert.equal(
        (await stat(extractedZeroPhp)).mtimeMs,
        0,
        'fixture must contain an extracted epoch-zero PHP file',
    );
    assert.ok(
        (await stat(extractedReusedPhp)).mtimeMs > 0,
        'fixture must contain a reused positive PHP timestamp',
    );
    assert.ok(
        (await stat(extractedFuturePhp)).mtimeMs > Date.now(),
        'fixture must contain a future PHP timestamp',
    );

    return {
        archive,
        externalTarget,
        externalLink: extractedLink,
        staging,
    };
}

for (const deployer of deployers) {
    test(`${deployer.file} refreshes every staged regular PHP mtime without changing file bytes or modes`, async (t) => {
        const source = await readOperationsFile(deployer.file, repositoryRoot);
        if (source === null) {
            t.skip(`${deployer.file} is not present in this checkout or the operations checkout`);
            return;
        }
        const command = commandAndBlock(source, deployer);
        const temporaryRoot = await mkdtemp(path.join(tmpdir(), 'free-library-php-timestamps-'));

        try {
            const fixture = await createArchiveFixture(temporaryRoot);
            const archiveHash = sha256(await readFile(fixture.archive));
            const filesBefore = await fileSnapshot(await listRegularFiles(fixture.staging));
            const phpBefore = filesBefore.filter((file) => file.relativePath.endsWith('.php'));
            const nonPhpBefore = filesBefore.filter((file) => !file.relativePath.endsWith('.php'));
            assert.equal(
                phpBefore.length,
                3,
                'all root and nested vendor PHP files must be regular files',
            );

            const linkBefore = await lstat(fixture.externalLink);
            const targetBefore = await stat(fixture.externalTarget);
            const normalizationStartedAt = Date.now();
            run('bash', ['-c', command], {
                env: { ...process.env, staging: fixture.staging },
            });
            const normalizationFinishedAt = Date.now();

            const filesAfter = await fileSnapshot(await listRegularFiles(fixture.staging));
            assert.equal(filesAfter.length, filesBefore.length);
            for (const before of filesBefore) {
                const after = filesAfter.find((file) => file.relativePath === before.relativePath);
                assert.ok(after, `${before.relativePath} must remain in staging`);
                assert.equal(
                    after.hash,
                    before.hash,
                    `${before.relativePath} content hash must remain unchanged`,
                );
                assert.equal(
                    after.mode,
                    before.mode,
                    `${before.relativePath} mode must remain unchanged`,
                );
                if (!before.relativePath.endsWith('.php')) {
                    assert.equal(
                        after.mtimeMs,
                        before.mtimeMs,
                        `${before.relativePath} mtime must remain unchanged`,
                    );
                } else {
                    assert.ok(after.mtimeMs > 0, `${before.relativePath} mtime must be positive`);
                    assert.ok(
                        after.mtimeMs >= normalizationStartedAt - 2_000 &&
                            after.mtimeMs <= normalizationFinishedAt + 2_000,
                        `${before.relativePath} mtime must be fresh after normalization`,
                    );
                }
            }

            assert.equal(nonPhpBefore.length, 2);
            assert.equal(
                (await lstat(fixture.externalLink)).mtimeMs,
                linkBefore.mtimeMs,
                'PHP symlink mtime must remain unchanged',
            );
            assert.equal(
                (await stat(fixture.externalTarget)).mtimeMs,
                targetBefore.mtimeMs,
                'external symlink target mtime must remain unchanged',
            );
            assert.equal(
                sha256(await readFile(fixture.archive)),
                archiveHash,
                'retained archive hash must remain unchanged',
            );
        } finally {
            await rm(temporaryRoot, { recursive: true, force: true });
        }
    });
}

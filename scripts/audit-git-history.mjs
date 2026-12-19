import { execFile, spawn } from 'node:child_process';
import { lstat, mkdtemp, readFile, rm, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { dirname, isAbsolute, join, relative, resolve, sep } from 'node:path';
import process from 'node:process';
import { createInterface } from 'node:readline';
import { promisify } from 'node:util';
import { fileURLToPath } from 'node:url';
import {
    collectHistoricalZipObjects,
    parseZipListing,
    parseZipSummary,
    redactedPathId,
} from './open-source-audit-policy.mjs';

const projectRoot = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const execFilePromise = promisify(execFile);
const HISTORY_MARKER = '__FREE_LIBRARY_AUDIT_COMMIT__';
const MAX_ARCHIVE_BYTES = 64 * 1024 * 1024;
const MAX_ARCHIVE_ENTRY_BYTES = 32 * 1024 * 1024;
const MAX_ARCHIVE_ENTRIES = 5000;
const MAX_ARCHIVE_UNCOMPRESSED_BYTES = 256 * 1024 * 1024;
const MAX_ARCHIVE_EXPANSION_RATIO = 200;
const COMMAND_TIMEOUT_MS = 30_000;
const HISTORY_TIMEOUT_MS = 120_000;

if (process.argv.length !== 2) {
    throw new Error('Usage: node scripts/audit-git-history.mjs');
}

const joinPattern = (...parts) => new RegExp(parts.join(''));
const signatures = [
    {
        label: 'PEM private key',
        pattern: joinPattern('-{5}BEGIN ', '(?:(?:RSA|EC|DSA|OPENSSH) )?', 'PRIVATE KEY-{5}'),
    },
    {
        label: 'AWS access key',
        pattern: joinPattern('\\b(?:AK', 'IA|AS', 'IA)[A-Z0-9]{16}\\b'),
    },
    {
        label: 'GitHub token',
        pattern: joinPattern('\\bgh', '[pousr]_', '[A-Za-z0-9]{30,}\\b'),
    },
    {
        label: 'Google API key',
        pattern: joinPattern('\\bAI', 'za[0-9A-Za-z_-]{35}\\b'),
    },
    {
        label: 'Slack token',
        pattern: joinPattern('\\bxox', '[baprs]-', '[A-Za-z0-9-]{20,}\\b'),
    },
    {
        label: 'Stripe live secret',
        pattern: joinPattern('\\b(?:sk|rk)_', 'live_', '[A-Za-z0-9]{16,}\\b'),
    },
];

const findings = [];
const addFindings = (source, text) => {
    for (const signature of signatures) {
        if (signature.pattern.test(text)) {
            findings.push({ source, signature: signature.label });
        }
    }
};

const scanWorkingTree = async () => {
    const { stdout } = await execFilePromise(
        'git',
        ['ls-files', '-z', '--cached', '--others', '--exclude-standard'],
        {
            cwd: projectRoot,
            encoding: 'buffer',
            maxBuffer: 64 * 1024 * 1024,
            timeout: COMMAND_TIMEOUT_MS,
        },
    );
    const paths = stdout.toString('utf8').split('\0').filter(Boolean);
    for (const relativePath of paths) {
        const pathId = redactedPathId('working-path', relativePath);
        const absolutePath = resolve(projectRoot, relativePath);
        const relativeToRoot = relative(projectRoot, absolutePath);
        if (
            relativeToRoot === '..' ||
            relativeToRoot.startsWith(`..${sep}`) ||
            isAbsolute(relativeToRoot)
        ) {
            throw new Error(`working-tree path escaped repository: ${pathId}`);
        }
        let status;
        try {
            status = await lstat(absolutePath);
        } catch {
            throw new Error(`working-tree path became unreadable: ${pathId}`);
        }
        if (status.isSymbolicLink()) {
            throw new Error(`working-tree symbolic link requires explicit review: ${pathId}`);
        }
        if (!status.isFile()) {
            continue;
        }
        if (status.size > MAX_ARCHIVE_BYTES) {
            throw new Error(
                `working-tree file requires manual size review: ${pathId} (${status.size})`,
            );
        }
        const content = await readFile(absolutePath);
        addFindings(`working tree ${pathId}`, content.toString('latin1'));
    }
    return paths.length;
};

const scanReachablePatches = async () => {
    const git = spawn(
        'git',
        [
            'log',
            '--all',
            `--format=${HISTORY_MARKER}%H`,
            '--no-ext-diff',
            '--text',
            '-p',
            '--',
            '.',
        ],
        { cwd: projectRoot, stdio: ['ignore', 'pipe', 'pipe'] },
    );
    git.stderr.resume();
    const lines = createInterface({ input: git.stdout, crlfDelay: Infinity });
    let commit = 'unknown';
    let path = 'unknown';
    const historyTimeout = setTimeout(() => {
        git.kill('SIGKILL');
    }, HISTORY_TIMEOUT_MS);
    for await (const line of lines) {
        if (line.startsWith(HISTORY_MARKER)) {
            commit = line.slice(HISTORY_MARKER.length);
            path = 'unknown';
            continue;
        }
        if (line.startsWith('diff --git a/')) {
            const match = /^diff --git a\/(.+?) b\/(.+)$/.exec(line);
            path = match?.[2] ?? 'unknown';
            continue;
        }
        if (!line.startsWith('+') && !line.startsWith('-')) {
            continue;
        }
        addFindings(`commit ${commit.slice(0, 12)} ${redactedPathId('path', path)}`, line);
    }

    const exitCode = await new Promise((resolveExit, reject) => {
        git.once('error', reject);
        git.once('close', resolveExit);
    });
    clearTimeout(historyTimeout);
    if (exitCode !== 0) {
        throw new Error(`git history scan failed (${exitCode})`);
    }
};

const scanReachableArchives = async () => {
    const { stdout: rawHistory } = await execFilePromise(
        'git',
        [
            'log',
            '--all',
            '--format=',
            '--raw',
            '-z',
            '--no-abbrev',
            '--no-renames',
            '--diff-filter=AM',
            '--',
            '*.zip',
        ],
        {
            cwd: projectRoot,
            maxBuffer: 64 * 1024 * 1024,
            timeout: COMMAND_TIMEOUT_MS,
        },
    );
    const archiveObjects = collectHistoricalZipObjects(rawHistory);

    const temporaryDirectory = await mkdtemp(join(tmpdir(), 'free-library-history-audit.'));
    let entryCount = 0;
    let validArchiveCount = 0;
    let emptyPlaceholderCount = 0;
    try {
        for (const [objectId, historicalPaths] of archiveObjects) {
            const archiveId = redactedPathId(
                'archive-paths',
                [...historicalPaths].sort().join('\0'),
            );
            const { stdout: type } = await execFilePromise('git', ['cat-file', '-t', objectId], {
                cwd: projectRoot,
                timeout: COMMAND_TIMEOUT_MS,
            });
            if (type.trim() !== 'blob') {
                throw new Error(`historical ZIP object is not a blob: ${objectId}`);
            }
            const { stdout: sizeOutput } = await execFilePromise(
                'git',
                ['cat-file', '-s', objectId],
                { cwd: projectRoot, timeout: COMMAND_TIMEOUT_MS },
            );
            const size = Number.parseInt(sizeOutput.trim(), 10);
            if (!Number.isSafeInteger(size) || size > MAX_ARCHIVE_BYTES) {
                throw new Error(
                    `historical ZIP requires manual size review: ${archiveId} (${sizeOutput.trim()})`,
                );
            }
            if (size === 0) {
                emptyPlaceholderCount += 1;
                continue;
            }
            validArchiveCount += 1;

            const { stdout: archive } = await execFilePromise(
                'git',
                ['cat-file', 'blob', objectId],
                {
                    cwd: projectRoot,
                    encoding: 'buffer',
                    maxBuffer: MAX_ARCHIVE_BYTES,
                    timeout: COMMAND_TIMEOUT_MS,
                },
            );
            const archivePath = join(temporaryDirectory, `${objectId}.zip`);
            await writeFile(archivePath, archive, { mode: 0o600 });
            const { stdout: summaryOutput } = await execFilePromise(
                'unzip',
                ['-Z', '-t', archivePath],
                {
                    maxBuffer: 1024 * 1024,
                    timeout: COMMAND_TIMEOUT_MS,
                },
            );
            const summary = parseZipSummary(summaryOutput);
            if (
                summary.entryCount > MAX_ARCHIVE_ENTRIES ||
                summary.uncompressedBytes > MAX_ARCHIVE_UNCOMPRESSED_BYTES ||
                summary.compressedBytes > MAX_ARCHIVE_BYTES ||
                (summary.compressedBytes > 0 &&
                    summary.uncompressedBytes / summary.compressedBytes >
                        MAX_ARCHIVE_EXPANSION_RATIO)
            ) {
                throw new Error(`historical ZIP exceeds aggregate safety budget: ${archiveId}`);
            }
            const { stdout: listingOutput } = await execFilePromise(
                'unzip',
                ['-Z', '-l', archivePath],
                {
                    maxBuffer: 16 * 1024 * 1024,
                    timeout: COMMAND_TIMEOUT_MS,
                },
            );
            const entries = parseZipListing(listingOutput);
            if (entries.length !== summary.entryCount) {
                throw new Error(`historical ZIP listing count is ambiguous: ${archiveId}`);
            }
            for (const entry of entries) {
                const entryId = redactedPathId('entry', entry.path);
                if (
                    entry.mode.startsWith('l') ||
                    entry.path.startsWith('-') ||
                    entry.path.startsWith('/') ||
                    entry.path.split('/').includes('..')
                ) {
                    throw new Error(`unsafe historical ZIP entry: ${archiveId} ${entryId}`);
                }
                if (entry.uncompressedBytes > MAX_ARCHIVE_ENTRY_BYTES) {
                    throw new Error(
                        `historical ZIP entry exceeds safety budget: ${archiveId} ${entryId}`,
                    );
                }
                if (entry.mode.startsWith('d') || entry.path.endsWith('/')) {
                    continue;
                }
                entryCount += 1;
                let content;
                try {
                    ({ stdout: content } = await execFilePromise(
                        'unzip',
                        ['-p', archivePath, entry.path],
                        {
                            encoding: 'buffer',
                            maxBuffer: MAX_ARCHIVE_ENTRY_BYTES,
                            timeout: COMMAND_TIMEOUT_MS,
                        },
                    ));
                } catch {
                    throw new Error(
                        `historical ZIP entry could not be read: ${archiveId} ${entryId}`,
                    );
                }
                addFindings(
                    `archive ${objectId.slice(0, 12)} ${archiveId} ${entryId}`,
                    content.toString('latin1'),
                );
            }
        }
    } finally {
        await rm(temporaryDirectory, { recursive: true, force: true });
    }

    return {
        archiveObjectCount: archiveObjects.size,
        validArchiveCount,
        emptyPlaceholderCount,
        entryCount,
    };
};

const workingTreeCount = await scanWorkingTree();
await scanReachablePatches();
const { archiveObjectCount, validArchiveCount, emptyPlaceholderCount, entryCount } =
    await scanReachableArchives();

if (findings.length > 0) {
    for (const finding of findings) {
        console.error(`${finding.signature}: ${finding.source}`);
    }
    throw new Error(
        `Found ${findings.length} high-confidence secret signature(s); values were intentionally redacted.`,
    );
}

const { stdout: commitCount } = await execFilePromise('git', ['rev-list', '--count', '--all'], {
    cwd: projectRoot,
    timeout: COMMAND_TIMEOUT_MS,
});
console.log(
    `Working-tree/reachable-history audit passed (${workingTreeCount} candidate files; ${commitCount.trim()} commits; ${validArchiveCount} valid ZIP blobs; ${emptyPlaceholderCount} empty .zip placeholder; ${archiveObjectCount} total .zip-path blobs; ${entryCount} ZIP entries).`,
);

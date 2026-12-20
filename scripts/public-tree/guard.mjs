#!/usr/bin/env node
// Guards the public tree on every push: working-tree content and the commits
// a push adds, including their messages, against personal home paths,
// non-allowed email addresses and (when given) private content patterns.
//
//   node scripts/public-tree/guard.mjs --tree [<dir>] \
//       [--range <base>..<head>] [--identity] [--patterns <file>]
//
// --tree checks a working tree: tracked files only inside a Git work tree
// (git ls-files), every file in a plain directory. --range checks every
// commit in the range: its message and the lines it adds, so a value added
// and removed in the same push is still caught. A base of forty zeros (a new
// branch) checks the commits no remote-tracking ref reaches, except a ref at
// the pushed head itself (a checkout of the push has one), or the whole
// history when nothing else is published.
//
// --identity additionally requires author and committer emails to be in
// allowed-identities.txt and the message to carry no AI attribution.
// --patterns applies the checks of a private-patterns.json document; an
// unreadable or invalid file is a failure, never a silent skip.
//
// The report names the commit, file/line or message line and the rule, and
// masks the matched value so a CI log does not republish the leak.
// Exit 0 is clean, 1 is a finding or unusable input, 2 is a usage error.
import { execFile } from 'node:child_process';
import { lstat, readFile, readlink } from 'node:fs/promises';
import path from 'node:path';
import process from 'node:process';
import { fileURLToPath } from 'node:url';
import { promisify } from 'node:util';
import {
    BINARY_EXTENSIONS,
    GENERIC_FAILING_CHECKS,
    decodeText,
    loadPrivatePatterns,
    matchesAny,
    parseAllowlist,
    parseEmailAllowlist,
    scanText,
    scanTree,
    symlinkTargetFailures,
    walkFiles,
} from './scan.mjs';

const execFileAsync = promisify(execFile);
const scriptDir = path.dirname(fileURLToPath(import.meta.url));
const ZERO_SHA = '0'.repeat(40);
const EMPTY_TREE = '4b825dc642cb6eb9a060e54bf8d69288fbee4904';

const EMAIL_LIKE = /[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,}/g;
const AI_MARKERS =
    /\b(anthropic|claude|openai|chatgpt|copilot|gemini|gpt|llm|ai)\b|noreply@anthropic\.com/i;
const AI_TOOL_MARKERS =
    /\b(anthropic|claude|openai|chatgpt|copilot|gemini|codex|cursor|windsurf|gpt|llm|ai)\b/i;

async function git(repoRoot, args, { encoding = 'utf8', maxBuffer = 256 * 1024 * 1024 } = {}) {
    const { stdout } = await execFileAsync('git', ['-C', repoRoot, ...args], {
        maxBuffer,
        encoding,
    });
    return stdout;
}

function globalRegex(regex) {
    return new RegExp(regex.source, regex.flags.includes('g') ? regex.flags : `${regex.flags}g`);
}

// Mask every alphanumeric run except its first character: enough shape to
// recognise the line, never the value itself.
export function maskValue(value) {
    return String(value).replace(/[A-Za-z0-9]+/g, (word) => word[0] + '*'.repeat(word.length - 1));
}

// A readable excerpt of a line with the matched values (and every email-like
// token) masked.
export function maskExcerpt(line, checks = []) {
    let masked = String(line).trim();
    for (const check of checks) {
        masked = masked.replace(globalRegex(check.regex), (match) => maskValue(match));
    }
    masked = masked.replace(EMAIL_LIKE, (match) => maskValue(match));
    return masked.slice(0, 160);
}

// ---------------------------------------------------------------------------
// Tooling
// ---------------------------------------------------------------------------

async function readOptional(name) {
    try {
        return await readFile(path.join(scriptDir, name), 'utf8');
    } catch (error) {
        if (error.code === 'ENOENT') {
            return null;
        }
        throw new Error(`Tooling file ${name} is unreadable: ${error.message}`);
    }
}

async function loadTooling() {
    const allowText = (await readOptional('allowlist.txt')) ?? '';
    const emailText = (await readOptional('allowed-emails.txt')) ?? '';
    const allowlist = parseAllowlist(allowText);
    return {
        allowPatterns: allowlist.all,
        fullyExemptPatterns: allowlist.fullyExempt,
        allowedEmails: parseEmailAllowlist(emailText),
    };
}

export async function loadIdentityAllowList(
    filePath = path.join(scriptDir, 'allowed-identities.txt'),
) {
    let text;
    try {
        text = await readFile(filePath, 'utf8');
    } catch (error) {
        throw new Error(`Identity allow-list ${filePath} is unreadable: ${error.message}`);
    }
    return new Set(
        text
            .split('\n')
            .map((line) => line.split('#')[0].trim().toLowerCase())
            .filter(Boolean),
    );
}

// ---------------------------------------------------------------------------
// Working tree
// ---------------------------------------------------------------------------

async function existingPaths(rootDir, relFiles) {
    const existing = [];
    for (const relPath of relFiles) {
        try {
            await lstat(path.join(rootDir, relPath));
            existing.push(relPath);
        } catch (error) {
            if (error.code !== 'ENOENT' && error.code !== 'ENOTDIR') {
                throw error;
            }
            // A tracked file deleted locally has no content to scan; the
            // commit range checks what the push actually contains.
        }
    }
    return existing;
}

// Tracked files of the Git work tree containing rootDir, or every file when
// rootDir is a plain directory such as an exported tree.
export async function listWorkingTreeFiles(rootDir) {
    const resolved = path.resolve(rootDir);
    let topLevel;
    try {
        topLevel = (await git(resolved, ['rev-parse', '--show-toplevel'])).trim();
    } catch {
        return { files: await walkFiles(resolved), tracked: false };
    }
    const prefix = path.relative(path.resolve(topLevel), resolved).split(path.sep).join('/');
    const raw = await git(topLevel, ['ls-files', '-z']);
    const files = raw
        .split('\0')
        .filter(Boolean)
        .filter((file) => !prefix || file === prefix || file.startsWith(`${prefix}/`))
        .map((file) => (prefix ? file.slice(prefix.length + 1) : file));
    return { files: await existingPaths(resolved, files), tracked: true };
}

// A symlink failure kind carries its target in parentheses after the rule
// ("absolute symlink (/srv/...)"). The report never echoes the target,
// whatever characters it holds: a newline is part of the target too.
export function ruleOfKind(kind) {
    const target = kind.indexOf(' (');
    return target < 0 ? kind : kind.slice(0, target);
}

async function describeTreeFailure(rootDir, failure, checks) {
    const absolute = path.join(rootDir, failure.path);
    let lines = [];
    try {
        const info = await lstat(absolute);
        if (info.isSymbolicLink()) {
            lines = [await readlink(absolute)];
        } else if (info.isFile()) {
            lines = decodeText(await readFile(absolute)).split('\n');
        }
    } catch {
        // The path may have disappeared between listing and reporting.
    }
    // Symlink kinds carry the target in parentheses; the excerpt masks it.
    const rule = ruleOfKind(failure.kind);
    if (failure.lines.length) {
        return failure.lines.map((number) => ({
            where: `${failure.path} line ${number}`,
            rule,
            excerpt: maskExcerpt(lines[number - 1] ?? '', checks),
        }));
    }
    const excerpt = lines.length ? maskExcerpt(lines[0], checks) : '';
    return [{ where: failure.path, rule, excerpt }];
}

export async function checkWorkingTree({
    rootDir,
    checks = GENERIC_FAILING_CHECKS,
    allowedEmails = new Set(),
    allowPatterns = [],
    fullyExemptPatterns = [],
} = {}) {
    const resolved = path.resolve(rootDir);
    const listing = await listWorkingTreeFiles(resolved);
    const report = await scanTree(resolved, listing.files, {
        isAllowed: (relPath) => matchesAny(allowPatterns, relPath),
        isFullyExempt: (relPath) => matchesAny(fullyExemptPatterns, relPath),
        checks,
        allowedEmails,
    });
    const failures = [];
    for (const failure of report.failures) {
        failures.push(...(await describeTreeFailure(resolved, failure, checks)));
    }
    return { files: listing.files.length, scanned: report.scanned, failures };
}

// ---------------------------------------------------------------------------
// Commit range
// ---------------------------------------------------------------------------

export function parseRange(value) {
    const text = String(value ?? '').trim();
    if (text.includes('...')) {
        throw new Error(`Range "${text}" uses merge-base syntax; use <base>..<head>.`);
    }
    const separator = text.indexOf('..');
    if (separator < 0) {
        throw new Error(`Range "${text}" is not <base>..<head>.`);
    }
    return { base: text.slice(0, separator), head: text.slice(separator + 2) };
}

// The commits a range introduces, oldest first. A zero or empty base is a new
// branch: check what no remote-tracking ref reaches, then everything reachable
// from the head. A remote-tracking ref at the pushed head itself is not a
// published boundary: a checkout of the push has one for the branch just
// pushed, and excluding it would hide every commit the push introduces.
export async function resolveRangeCommits(repoRoot, range) {
    const { base, head } = parseRange(range);
    const headCommit = (
        await git(repoRoot, [
            'rev-parse',
            '--verify',
            '--end-of-options',
            `${head || 'HEAD'}^{commit}`,
        ])
    ).trim();
    const list = async (args) =>
        (await git(repoRoot, ['rev-list', '--reverse', ...args])).split('\n').filter(Boolean);
    if (!base || /^0+$/.test(base)) {
        const remoteRefs = (
            await git(repoRoot, [
                'for-each-ref',
                '--format=%(refname) %(objectname)',
                'refs/remotes',
            ])
        )
            .split('\n')
            .filter(Boolean)
            .map((line) => {
                const [ref, object] = line.split(' ');
                return { ref, object };
            })
            .filter((entry) => entry.object !== headCommit)
            .map((entry) => entry.ref);
        return list(remoteRefs.length ? [headCommit, '--not', ...remoteRefs] : [headCommit]);
    }
    const baseCommit = (
        await git(repoRoot, ['rev-parse', '--verify', '--end-of-options', `${base}^{commit}`])
    ).trim();
    return list([`${baseCommit}..${headCommit}`]);
}

// Added lines of a unified patch with their new-file line numbers, plus paths
// whose content Git reported as binary.
export function parseAddedLines(patch) {
    const added = [];
    const binaryPaths = [];
    let currentPath = null;
    let newLine = 0;
    let oldRemaining = 0;
    let newRemaining = 0;
    let inHunk = false;
    for (const line of String(patch).split('\n')) {
        if (inHunk) {
            // The hunk header's line counts decide where the hunk ends, so
            // added content that itself starts with "++" is never mistaken
            // for a file header.
            if (line.startsWith('\\')) {
                // "\ No newline at end of file" consumes no line.
                continue;
            }
            if (line.startsWith('+')) {
                added.push({ path: currentPath, line: newLine, text: line.slice(1) });
                newLine += 1;
                newRemaining = Math.max(0, newRemaining - 1);
            } else if (line.startsWith('-')) {
                oldRemaining = Math.max(0, oldRemaining - 1);
            } else {
                newLine += 1;
                oldRemaining = Math.max(0, oldRemaining - 1);
                newRemaining = Math.max(0, newRemaining - 1);
            }
            if (oldRemaining === 0 && newRemaining === 0) {
                inHunk = false;
            }
            continue;
        }
        if (line.startsWith('diff --git ')) {
            currentPath = null;
        } else if (line.startsWith('+++ ')) {
            const target = line.slice(4);
            if (target === '/dev/null') {
                currentPath = null;
            } else {
                let value = target;
                if (value.startsWith('b/')) {
                    value = value.slice(2);
                }
                const tab = value.indexOf('\t');
                currentPath = tab >= 0 ? value.slice(0, tab) : value;
            }
        } else if (line.startsWith('@@ ')) {
            const match = /^@@ -\d+(?:,(\d+))? \+(\d+)(?:,(\d+))? @@/.exec(line);
            if (match) {
                oldRemaining = match[1] === undefined ? 1 : Number(match[1]);
                newLine = Number(match[2]);
                newRemaining = match[3] === undefined ? 1 : Number(match[3]);
                inHunk = true;
            }
        } else {
            const binary = /^Binary files (.+) and (.+) differ$/.exec(line);
            // A deleted or renamed-away file names /dev/null as its target;
            // there is nothing to read or retry there.
            if (binary && binary[2] !== '/dev/null') {
                binaryPaths.push(binary[2].startsWith('b/') ? binary[2].slice(2) : binary[2]);
            }
        }
    }
    return { added, binaryPaths };
}

// A UTF-16 text file is only recognisable by its byte-order mark; without
// one it is scanned as UTF-8 (or skipped) like any other file.
export function hasUtf16Bom(buffer) {
    return (
        buffer.length >= 2 &&
        ((buffer[0] === 0xff && buffer[1] === 0xfe) || (buffer[0] === 0xfe && buffer[1] === 0xff))
    );
}

// Lines of the child text that the parent does not account for, matched as a
// multiset so unchanged lines (and duplicates) keep their number. This is a
// line comparison for decoded text whose patch Git cannot represent, not an
// alignment: a line moved within the file is not reported as added.
export function addedTextLines(parentText, childText) {
    const remaining = new Map();
    for (const line of parentText.split('\n')) {
        remaining.set(line, (remaining.get(line) ?? 0) + 1);
    }
    const added = [];
    childText.split('\n').forEach((text, index) => {
        const count = remaining.get(text) ?? 0;
        if (count > 0) {
            remaining.set(text, count - 1);
        } else {
            added.push({ line: index + 1, text });
        }
    });
    return added;
}

async function blobAt(repoRoot, commit, relPath) {
    if (commit === EMPTY_TREE) {
        return Buffer.alloc(0);
    }
    // A path absent on that side (a new or deleted file) has no lines. Any other
    // failure, such as a blob over the read limit, must stop the check rather
    // than pass it off as an empty file.
    // A directory or submodule at that path (a file that replaces one) has no
    // previous file content either.
    const entry = await git(repoRoot, ['ls-tree', '-z', commit, '--', relPath]);
    if ('' === entry || entry.split(' ')[1] !== 'blob') {
        return Buffer.alloc(0);
    }
    return await git(repoRoot, ['cat-file', 'blob', `${commit}:${relPath}`], {
        encoding: 'buffer',
    });
}

// Paths whose committed entry is a symlink after this commit, from the raw
// diff (the patch would only show the target as text). Rename detection is
// off, as for the patch, so a moved link is an addition at its destination.
async function changedSymlinks(repoRoot, parent, commit) {
    const raw = await git(repoRoot, [
        'diff-tree',
        '--no-commit-id',
        '--raw',
        '-r',
        '-z',
        '--no-renames',
        parent,
        commit,
    ]);
    const fields = raw.split('\0');
    const symlinks = [];
    for (let index = 0; index + 1 < fields.length; index += 2) {
        const meta = fields[index];
        if (!meta.startsWith(':')) {
            continue;
        }
        const newMode = meta.slice(1).split(' ')[1];
        if (newMode === '120000') {
            symlinks.push(fields[index + 1]);
        }
    }
    return symlinks;
}

async function addedLinesForCommit(repoRoot, commit) {
    let parent;
    try {
        parent = (
            await git(repoRoot, [
                'rev-parse',
                '--verify',
                '--end-of-options',
                `${commit}^1^{commit}`,
            ])
        ).trim();
    } catch {
        parent = EMPTY_TREE;
    }
    const diffArgs = [
        '-c',
        'core.quotePath=false',
        'diff',
        '--no-ext-diff',
        '--no-textconv',
        '--no-color',
        // A rename shows no added lines, but a file moved out of an exempt
        // path must be checked under its destination's rules.
        '--no-renames',
        '--src-prefix=a/',
        '--dst-prefix=b/',
        '-U0',
    ];
    const patch = await git(repoRoot, [...diffArgs, parent, commit]);
    const parsed = parseAddedLines(patch);
    const added = [...parsed.added];
    // Git may call a file binary by content or .gitattributes. The export
    // skips known binary extensions and scans every other file as text, so
    // retry those as text rather than silently missing their lines.
    for (const relPath of new Set(parsed.binaryPaths)) {
        const extension = path.extname(relPath).slice(1).toLowerCase();
        if (BINARY_EXTENSIONS.has(extension)) {
            continue;
        }
        // --text does not transcode: a UTF-16 file's added lines keep their
        // NUL bytes and the checks miss them. Decode both sides first.
        const [parentBlob, childBlob] = [
            await blobAt(repoRoot, parent, relPath),
            await blobAt(repoRoot, commit, relPath),
        ];
        if (hasUtf16Bom(parentBlob) || hasUtf16Bom(childBlob)) {
            for (const { line, text } of addedTextLines(
                decodeText(parentBlob),
                decodeText(childBlob),
            )) {
                added.push({ path: relPath, line, text });
            }
            continue;
        }
        const retried = await git(repoRoot, [...diffArgs, '--text', parent, commit, '--', relPath]);
        added.push(...parseAddedLines(retried).added);
    }
    const symlinks = [];
    for (const relPath of await changedSymlinks(repoRoot, parent, commit)) {
        symlinks.push({
            path: relPath,
            target: decodeText(await blobAt(repoRoot, commit, relPath)),
        });
    }
    return { added, symlinks };
}

function textFailures(wherePrefix, relPath, text, options) {
    const { checks, allowedEmails, allowPatterns, fullyExemptPatterns } = options;
    const lines = text.split('\n');
    const failures = scanText(relPath, text, {
        allowListed: matchesAny(allowPatterns, relPath),
        fullyExempt: matchesAny(fullyExemptPatterns, relPath),
        checks,
        allowedEmails,
    });
    return failures.flatMap((failure) =>
        failure.lines.map((number) => ({
            where: `${wherePrefix} line ${number}`,
            rule: failure.kind,
            excerpt: maskExcerpt(lines[number - 1] ?? '', checks),
        })),
    );
}

export function aiAttributionFailures(shortCommit, message, checks = []) {
    const failures = [];
    message.split('\n').forEach((line, index) => {
        const number = index + 1;
        const add = (rule) =>
            failures.push({
                where: `commit ${shortCommit} message line ${number}`,
                rule,
                // Same masking as the ordinary message diagnostic: a private
                // value is never echoed, whichever check reports the line.
                excerpt: maskExcerpt(line, checks),
            });
        if (/\u{1F916}/u.test(line)) {
            add('AI attribution (robot emoji)');
        }
        if (/claude\.(?:ai|com)/i.test(line)) {
            add('AI attribution (Claude link)');
        }
        if (/^\s*co-authored-by\s*:/i.test(line) && AI_MARKERS.test(line)) {
            add('AI attribution (Co-Authored-By trailer)');
        }
        if (/generated\s+(?:with|by)/i.test(line) && AI_TOOL_MARKERS.test(line)) {
            add('AI attribution (generated-with trailer)');
        }
    });
    return failures;
}

export async function checkCommitRange(
    repoRoot,
    range,
    {
        identity = false,
        identityAllowList = new Set(),
        checks = GENERIC_FAILING_CHECKS,
        allowedEmails = new Set(),
        allowPatterns = [],
        fullyExemptPatterns = [],
    } = {},
) {
    const commits = await resolveRangeCommits(repoRoot, range);
    const failures = [];
    const options = { checks, allowedEmails, allowPatterns, fullyExemptPatterns };
    for (const commit of commits) {
        const shortCommit = commit.slice(0, 7);
        const message = await git(repoRoot, ['show', '-s', '--format=%B', commit]);
        failures.push(
            ...textFailures(`commit ${shortCommit} message`, 'COMMIT_MESSAGE', message, options),
        );
        if (identity) {
            const raw = (
                await git(repoRoot, ['show', '-s', '--format=%an%x00%ae%x00%cn%x00%ce', commit])
            ).replace(/\n$/, '');
            const [, authorEmail, , committerEmail] = raw.split('\0');
            for (const [role, email] of [
                ['author', authorEmail],
                ['committer', committerEmail],
            ]) {
                if (!identityAllowList.has(String(email).toLowerCase())) {
                    failures.push({
                        where: `commit ${shortCommit} ${role}`,
                        rule: 'identity not allowed',
                        // Neither the name nor the address is repeated: the
                        // report may end up in a public CI log.
                        excerpt: 'not listed in allowed-identities.txt',
                    });
                }
            }
            failures.push(...aiAttributionFailures(shortCommit, message, checks));
        }
        const { added, symlinks } = await addedLinesForCommit(repoRoot, commit);
        for (const { path: relPath, line, text } of added) {
            if (!relPath) {
                continue;
            }
            failures.push(
                ...textFailures(`commit ${shortCommit} ${relPath}`, relPath, text, options).map(
                    (failure) => ({
                        ...failure,
                        where: `commit ${shortCommit} ${relPath} line ${line}`,
                    }),
                ),
            );
        }
        for (const { path: relPath, target } of symlinks) {
            for (const failure of symlinkTargetFailures(repoRoot, relPath, target)) {
                failures.push({
                    where: `commit ${shortCommit} ${relPath}`,
                    rule: ruleOfKind(failure.kind),
                    excerpt: maskExcerpt(target, checks),
                });
            }
        }
    }
    return { commits: commits.length, failures };
}

// ---------------------------------------------------------------------------
// Report and command line
// ---------------------------------------------------------------------------

export function formatGuardReport(
    failures,
    { files = 0, commits = 0, privatePatterns = false } = {},
) {
    if (failures.length) {
        const lines = [`Public tree guard FAILED (${failures.length} finding(s)):`];
        for (const failure of failures) {
            lines.push(`  ${failure.where}: ${failure.rule}: ${failure.excerpt}`);
        }
        return lines.join('\n');
    }
    const summary = [
        `${commits} commit(s)`,
        `${files} file(s)`,
        privatePatterns ? 'private patterns checked' : 'private patterns not checked',
    ];
    return `Public tree guard passed: ${summary.join(', ')}.`;
}

const USAGE = `Usage:
  node scripts/public-tree/guard.mjs --tree [<dir>] [--range <base>..<head>] [--identity] [--patterns <file>]
      --tree [<dir>]       check a working tree (default: this repository; tracked files only in a Git work tree)
      --range <a>..<b>     check every commit in the range: message and added lines
      --identity           also check author/committer identities and AI attribution
      --patterns <file>    also apply private content patterns from a JSON file
      --help               show this help`;

class UsageError extends Error {}

function parseArguments(argv) {
    const options = { tree: null, range: null, identity: false, patternsFile: null };
    for (let index = 0; index < argv.length; index++) {
        const argument = argv[index];
        if (argument === '--help' || argument === '-h') {
            options.help = true;
        } else if (argument === '--tree') {
            options.tree = '.';
            const next = argv[index + 1];
            if (next !== undefined && !next.startsWith('-')) {
                options.tree = next;
                index += 1;
            }
        } else if (argument === '--range') {
            const value = argv[index + 1];
            if (value === undefined) {
                throw new UsageError('--range needs <base>..<head>.');
            }
            options.range = value;
            index += 1;
        } else if (argument === '--identity') {
            options.identity = true;
        } else if (argument === '--patterns') {
            const value = argv[index + 1];
            if (value === undefined) {
                throw new UsageError('--patterns needs a file.');
            }
            options.patternsFile = value;
            index += 1;
        } else {
            throw new UsageError(`Unknown option ${argument}.`);
        }
    }
    return options;
}

export async function runGuard(argv, { cwd = process.cwd() } = {}) {
    const options = parseArguments(argv);
    if (options.help) {
        return { help: true };
    }
    if (options.tree === null && options.range === null) {
        throw new UsageError('Choose --tree, --range or both.');
    }

    const privateChecks = options.patternsFile
        ? await loadPrivatePatterns(options.patternsFile)
        : [];
    const checks = [...GENERIC_FAILING_CHECKS, ...privateChecks];
    const identityAllowList = options.identity ? await loadIdentityAllowList() : new Set();
    const tooling = await loadTooling();

    let rootDir = cwd;
    if (options.tree !== null) {
        rootDir = path.resolve(cwd, options.tree);
        if (options.tree === '.') {
            // The default is the repository root, not the current subdirectory.
            try {
                rootDir = (await git(cwd, ['rev-parse', '--show-toplevel'])).trim();
            } catch {
                // Not in a Git work tree: the current directory is the root.
            }
        }
    }

    const failures = [];
    let files = 0;
    let commits = 0;
    if (options.tree !== null) {
        const result = await checkWorkingTree({ rootDir, checks, ...tooling });
        failures.push(...result.failures);
        files = result.files;
    }
    if (options.range !== null) {
        const result = await checkCommitRange(cwd, options.range, {
            identity: options.identity,
            identityAllowList,
            checks,
            ...tooling,
        });
        failures.push(...result.failures);
        commits = result.commits;
    }

    console.log(
        formatGuardReport(failures, { files, commits, privatePatterns: privateChecks.length > 0 }),
    );
    return { failures: failures.length, files, commits };
}

async function main() {
    const argv = process.argv.slice(2);
    if (argv.includes('--help') || argv.includes('-h')) {
        console.log(USAGE);
        return;
    }
    try {
        const result = await runGuard(argv);
        process.exitCode = result.failures ? 1 : 0;
    } catch (error) {
        if (error instanceof UsageError) {
            console.error(`${error.message}\n${USAGE}`);
            process.exitCode = 2;
        } else {
            console.error(`public-tree guard: ${error.message}`);
            process.exitCode = 1;
        }
    }
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    await main();
}

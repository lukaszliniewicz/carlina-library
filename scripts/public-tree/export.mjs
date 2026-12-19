#!/usr/bin/env node
// Builds the public source tree from a committed ref, never from the
// working tree, into a directory given on the command line.
//
//   node scripts/public-tree/export.mjs <dest-dir> [ref]
//
// The ref defaults to HEAD. Content comes from git ls-tree and git
// cat-file at that ref; only this tooling (exclude.txt, allowlist.txt,
// the optional private-patterns.json and allowed-emails.txt beside this
// script) is read from disk, so the tooling can bootstrap itself in the
// commit that introduces it.
//
// Two things decide what is left out:
//
// - The document classification, read from the ref at
//   docs/inventory/public-source-boundary.v1.json (ADR-0024). Every path
//   whose classification is private_operator, private_historical or
//   mixed_requires_projection is excluded, and the replacement
//   relationships are checked: each private source is excluded and each
//   public target is present.
// - exclude.txt, for material the classification does not cover:
//   internal agent instructions, assistant state, built or packaged
//   artefacts, and rehearsal fixtures that bind a private host
//   sibling checkout.
//
// After writing the tree the script checks it and fails (exit 1) on: an
// excluded path present; a personal home path (/home/, Windows, macOS or
// a named tilde-user form); an email address that is not reserved for
// documentation, URL userinfo, gettext plumbing, explicitly allow-listed
// or in a file that reproduces upstream licence contacts; an absolute
// symlink or one resolving outside the tree; or a hit from
// private-patterns.json (SSH aliases, the development host, the host
// storage path). When private-patterns.json is absent (the exported
// tree) the script says so on one line and runs the generic checks only.
//
// Finally it writes PUBLIC-TREE-MANIFEST.json into the export: the source
// commit and every exported file with its mode, size and SHA-256 (symlinks
// with their target). The manifest does not list itself.
//
//   node scripts/public-tree/export.mjs --check <dir>
//
// re-runs the checks against an already exported tree and verifies its
// manifest when one is present. --check expects an exported tree, not the
// private working tree: the classification's private paths are absent
// there by design.
import { execFile, spawn } from 'node:child_process';
import { createHash } from 'node:crypto';
import {
    chmod,
    lstat,
    mkdir,
    readdir,
    readFile,
    readlink,
    symlink,
    writeFile,
} from 'node:fs/promises';
import path from 'node:path';
import process from 'node:process';
import { fileURLToPath } from 'node:url';
import { promisify } from 'node:util';

const execFileAsync = promisify(execFile);
const scriptDir = path.dirname(fileURLToPath(import.meta.url));
const defaultRepoRoot = path.resolve(scriptDir, '..', '..');

export const MANIFEST_NAME = 'PUBLIC-TREE-MANIFEST.json';
export const CLASSIFICATION_PATH = 'docs/inventory/public-source-boundary.v1.json';

const PRIVATE_CLASSIFICATIONS = new Set([
    'private_operator',
    'private_historical',
    'mixed_requires_projection',
]);
const PUBLIC_CLASSIFICATIONS = new Set(['public', 'public_runtime_document', 'public_template']);

// ---------------------------------------------------------------------------
// Path patterns
// ---------------------------------------------------------------------------

// One pattern per line; blank lines and lines starting with # are ignored.
// A pattern without a slash matches the basename at any depth. A trailing
// slash matches a directory. * and ? match within one path segment, and a
// ** segment matches across segments. Patterns with a slash match from the
// repository root.
export function parsePatterns(text) {
    return text
        .split('\n')
        .map((line) => line.split('#')[0].trim().replace(/^!/, ''))
        .filter(Boolean);
}

// Allow-list lines starting with ! exempt a path from every content check
// (only for the checker itself and its detection fixtures, which must name
// the forbidden patterns to work). Other allow-listed paths are exempt
// only from checks marked allowListedPaths.
export function parseAllowlist(text) {
    const all = [];
    const fullyExempt = [];
    for (const raw of text.split('\n')) {
        const line = raw.split('#')[0].trim();
        if (!line) {
            continue;
        }
        if (line.startsWith('!')) {
            fullyExempt.push(line.slice(1));
            all.push(line.slice(1));
        } else {
            all.push(line);
        }
    }
    return { all, fullyExempt };
}

function segmentToRegExpSource(segment) {
    let source = '';
    for (const char of segment) {
        if (char === '*') {
            source += '[^/]*';
        } else if (char === '?') {
            source += '[^/]';
        } else {
            source += char.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        }
    }
    return source;
}

export function matchesPattern(pattern, relPath) {
    const dirOnly = pattern.endsWith('/');
    const body = dirOnly ? pattern.slice(0, -1) : pattern;
    if (!body.includes('/')) {
        const regex = new RegExp(`^${segmentToRegExpSource(body)}$`);
        const segments = relPath.split('/');
        // A directory pattern matches any directory segment; any other
        // pattern matches the basename.
        const candidates = dirOnly ? segments.slice(0, -1) : [segments[segments.length - 1]];
        return candidates.some((segment) => regex.test(segment));
    }
    const source = body
        .split('/')
        .map((segment) => (segment === '**' ? '.*' : segmentToRegExpSource(segment)))
        .join('/');
    const regex = new RegExp(`^${source}${dirOnly ? '(?:/.*)?$' : '$'}`);
    return regex.test(relPath);
}

export function matchesAny(patterns, relPath) {
    return patterns.some((pattern) => matchesPattern(pattern, relPath));
}

// ---------------------------------------------------------------------------
// Document classification (ADR-0024)
// ---------------------------------------------------------------------------

// Returns every rule that matches the path. The classification audit
// already proves that documentation surfaces match exactly one rule;
// matching all of them here keeps the export fail-closed for any path.
export function matchingClassificationRules(manifest, relPath) {
    const rules = Array.isArray(manifest?.rules) ? manifest.rules : [];
    return rules.filter((rule) =>
        rule.match_type === 'exact' ? relPath === rule.match : relPath.startsWith(rule.match),
    );
}

export function isClassificationExcluded(manifest, relPath) {
    return matchingClassificationRules(manifest, relPath).some((rule) =>
        PRIVATE_CLASSIFICATIONS.has(rule.classification),
    );
}

function assertClassificationShape(manifest) {
    if (
        !manifest ||
        manifest.schema_version !== 1 ||
        !Array.isArray(manifest.rules) ||
        !Array.isArray(manifest.replacements)
    ) {
        throw new Error(
            `${CLASSIFICATION_PATH} is not a schema-version 1 classification inventory.`,
        );
    }
}

// The replacement relationships are part of the classification's meaning:
// a private source must not be exported, and its neutral public template
// must be. A mismatch means exclude.txt or the classification has drifted.
export function validateReplacementProjection(manifest, includedPaths) {
    const included = new Set(includedPaths);
    const failures = [];
    for (const replacement of manifest.replacements ?? []) {
        if (included.has(replacement.source)) {
            failures.push(`replacement source ${replacement.source} is present in the export`);
        }
        if (!included.has(replacement.target)) {
            failures.push(`replacement target ${replacement.target} is missing from the export`);
        }
    }
    return failures;
}

// ---------------------------------------------------------------------------
// Content checks
// ---------------------------------------------------------------------------

const EMAIL_TOKEN_SOURCE = '[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\\.[A-Za-z]{2,}';
export const RESERVED_EMAIL_DOMAINS = Object.freeze(['example.com', 'example.org', 'example.net']);
export const RESERVED_EMAIL_SUFFIXES = Object.freeze([
    '.test',
    '.invalid',
    '.example',
    '.localhost',
    '.local',
]);
const FILE_EXTENSION_TLDS = new Set([
    'png',
    'jpg',
    'jpeg',
    'gif',
    'svg',
    'webp',
    'ico',
    'css',
    'js',
    'mjs',
    'ts',
    'json',
    'md',
    'txt',
    'html',
    'htm',
    'pdf',
    'zip',
    'gz',
    'woff',
    'woff2',
    'ttf',
    'eot',
]);

// Generic checks run in every tree, including the exported one. The home-path
// checks honour allowlist.txt: generated wasm glue and checker fixtures name
// these forms on purpose, and a reviewed allowlist entry is the only way to
// pass them.
export const GENERIC_FAILING_CHECKS = Object.freeze([
    { kind: '/home/ path', regex: /\/home\/[A-Za-z0-9._-]+/, allowListedPaths: true },
    {
        kind: 'Windows home path',
        regex: /\b[A-Za-z]:[\\/]Users[\\/][A-Za-z0-9._-]+/,
        allowListedPaths: true,
    },
    { kind: 'macOS home path', regex: /\/Users\/[A-Za-z0-9._-]+/, allowListedPaths: true },
    // A named user's tilde path (~someone/...). A bare ~/ names no one.
    {
        kind: 'tilde home path',
        regex: /(?:^|[\s'":=])~[A-Za-z][A-Za-z0-9._-]*\//,
        allowListedPaths: true,
    },
]);

export function isReservedEmailDomain(domain) {
    const lowered = domain.toLowerCase();
    return (
        RESERVED_EMAIL_DOMAINS.some(
            (reserved) => lowered === reserved || lowered.endsWith(`.${reserved}`),
        ) || RESERVED_EMAIL_SUFFIXES.some((suffix) => lowered.endsWith(suffix))
    );
}

export function isEmailExemptPath(relPath) {
    const segments = relPath.split('/');
    const base = segments[segments.length - 1];
    if (base === 'composer.lock' || base === 'package-lock.json') {
        return true;
    }
    // Notices files reproduce upstream licence texts verbatim, including
    // their authors' published licence contact addresses.
    if (/(?:^|[-_.])LICENSE\.txt$/i.test(base) || /^THIRD[-_]PARTY/i.test(base)) {
        return true;
    }
    return segments.some((segment) => segment.toLowerCase() === 'licenses');
}

export function emailHitLines(lines, relPath = '', allowedEmails = new Set()) {
    const tokenPattern = new RegExp(EMAIL_TOKEN_SOURCE, 'g');
    const hits = [];
    lines.forEach((line, index) => {
        tokenPattern.lastIndex = 0;
        for (const match of line.matchAll(tokenPattern)) {
            const token = match[0];
            // URL userinfo (https://user@host/...) is not a contact address.
            if (line.slice(Math.max(0, match.index - 2), match.index) === '//') {
                continue;
            }
            // Image density names (128x128@2x.png and friends) are file
            // names, not addresses.
            if (/@\d+x/i.test(token)) {
                continue;
            }
            // Gettext header placeholders in catalogues are not contact addresses.
            if (
                /\.(?:pot|po)$/i.test(relPath) &&
                ((token === 'LL@li.org' && /Language-Team:\s*LANGUAGE\s*<LL@li\.org>/.test(line)) ||
                    (token === 'EMAIL@ADDRESS' &&
                        /Last-Translator:\s*FULL NAME\s*<EMAIL@ADDRESS>/.test(line)))
            ) {
                continue;
            }
            const domain = token.slice(token.indexOf('@') + 1).toLowerCase();
            const tld = domain.slice(domain.lastIndexOf('.') + 1);
            if (FILE_EXTENSION_TLDS.has(tld)) {
                continue;
            }
            if (allowedEmails.has(token.toLowerCase())) {
                continue;
            }
            if (!isReservedEmailDomain(domain)) {
                hits.push(index + 1);
                break;
            }
        }
    });
    return hits;
}

export function compileChecks(entries, label = 'checks') {
    if (!Array.isArray(entries)) {
        throw new Error(`Private content-pattern field "${label}" must be an array.`);
    }
    return entries.map((check) => {
        if (!check || typeof check.kind !== 'string' || typeof check.source !== 'string') {
            throw new Error(
                `Every entry in private content-pattern field "${label}" needs a kind and source.`,
            );
        }
        try {
            return { ...check, regex: new RegExp(check.source, check.flags ?? '') };
        } catch (error) {
            throw new Error(
                `Private content-pattern "${check.id ?? check.kind}" is not a valid regular expression: ${error.message}`,
            );
        }
    });
}

export function scanText(
    relPath,
    text,
    {
        allowListed = false,
        fullyExempt = false,
        checks = GENERIC_FAILING_CHECKS,
        allowedEmails = new Set(),
    } = {},
) {
    if (fullyExempt) {
        return [];
    }
    const failures = [];
    const lines = text.split('\n');
    for (const check of checks) {
        if (check.allowListedPaths && allowListed) {
            continue;
        }
        const hits = [];
        lines.forEach((line, index) => {
            check.regex.lastIndex = 0;
            if (check.regex.test(line)) {
                hits.push(index + 1);
            }
        });
        if (hits.length) {
            failures.push({ path: relPath, kind: check.kind, lines: hits });
        }
    }
    if (!isEmailExemptPath(relPath)) {
        const hits = emailHitLines(lines, relPath, allowedEmails);
        if (hits.length) {
            failures.push({ path: relPath, kind: 'email address', lines: hits });
        }
    }
    return failures;
}

// Extensions whose bytes are never scanned as text. Every other file is
// decoded (UTF-16 BOM files included) and scanned.
export const BINARY_EXTENSIONS = new Set([
    'bin',
    'eot',
    'gif',
    'gz',
    'ico',
    'icns',
    'jpeg',
    'jpg',
    'mo',
    'mp3',
    'mp4',
    'otf',
    'pdf',
    'png',
    'tgz',
    'ttf',
    'wav',
    'wasm',
    'webp',
    'woff',
    'woff2',
    'zip',
]);

export function decodeText(buffer) {
    if (buffer.length >= 2 && buffer[0] === 0xff && buffer[1] === 0xfe) {
        return new TextDecoder('utf-16le').decode(buffer);
    }
    if (buffer.length >= 2 && buffer[0] === 0xfe && buffer[1] === 0xff) {
        return new TextDecoder('utf-16be').decode(buffer);
    }
    return buffer.toString('utf8');
}

export async function scanTree(
    rootDir,
    relFiles,
    {
        isExcluded = () => false,
        isAllowed = () => false,
        isFullyExempt = () => false,
        checks = GENERIC_FAILING_CHECKS,
        allowedEmails = new Set(),
    } = {},
) {
    const failures = [];
    let scanned = 0;
    for (const relPath of [...relFiles].sort()) {
        const absolute = path.join(rootDir, relPath);
        if (isExcluded(relPath)) {
            failures.push({ path: relPath, kind: 'excluded path present', lines: [] });
            continue;
        }
        const info = await lstat(absolute);
        const allowListed = isAllowed(relPath);
        const fullyExempt = isFullyExempt(relPath);
        if (info.isSymbolicLink()) {
            // Refuse absolute targets and targets that resolve outside the
            // tree; scan the target string itself, which is what would be
            // published, and never follow the link to read another file.
            const target = await readlink(absolute);
            if (path.isAbsolute(target)) {
                failures.push({ path: relPath, kind: `absolute symlink (${target})`, lines: [] });
            } else {
                const resolved = path.resolve(rootDir, path.dirname(relPath), target);
                const relative = path.relative(path.resolve(rootDir), resolved);
                if (
                    relative === '..' ||
                    relative.startsWith(`..${path.sep}`) ||
                    path.isAbsolute(relative)
                ) {
                    failures.push({
                        path: relPath,
                        kind: `symlink escapes tree (${target})`,
                        lines: [],
                    });
                }
            }
            failures.push(
                ...scanText(relPath, target, { allowListed, fullyExempt, checks, allowedEmails }),
            );
            continue;
        }
        if (!info.isFile()) {
            continue;
        }
        const extension = path.extname(relPath).slice(1).toLowerCase();
        if (BINARY_EXTENSIONS.has(extension)) {
            continue;
        }
        const text = decodeText(await readFile(absolute));
        failures.push(
            ...scanText(relPath, text, { allowListed, fullyExempt, checks, allowedEmails }),
        );
        scanned += 1;
    }
    return { failures, scanned };
}

// ---------------------------------------------------------------------------
// package.json scripts
// ---------------------------------------------------------------------------

// Source-tree prefixes whose paths in package.json scripts must exist in the
// export. Generated outputs (dist/, free-library.zip) deliberately do not use
// these prefixes, so they are never mistaken for missing inputs.
const SOURCE_PREFIXES = ['free-library/', 'scripts/', 'src/', 'tests/', 'tools/'];

function cleanScriptToken(token) {
    return token
        .replace(/^['"`]+/, '')
        .replace(/['"`]+$/, '')
        .replace(/^\.\//, '');
}

function splitScriptSegments(text) {
    const parts = String(text).split(/(\|\||&&|;)/);
    const segments = [];
    for (let index = 0; index < parts.length; index += 2) {
        segments.push({ text: parts[index].trim(), separator: parts[index + 1] || '' });
    }
    return segments;
}

function segmentTokens(segmentText) {
    return segmentText.split(/\s+/).filter(Boolean);
}

// A path inside an installed dependency tree (Composer's vendor/, npm's
// node_modules/) is created by an install in either tree and never tracked, so
// it is neither a private source to strip nor a missing file to report.
const INSTALLED_DEPENDENCY_SEGMENT = /(^|\/)(vendor|node_modules)\//;

function isSourcePathToken(token) {
    const clean = cleanScriptToken(token);
    return (
        SOURCE_PREFIXES.some((prefix) => clean.startsWith(prefix)) &&
        !INSTALLED_DEPENDENCY_SEGMENT.test(clean)
    );
}

function npmRunTarget(tokens) {
    for (let index = 0; index < tokens.length; index++) {
        if (tokens[index] !== 'npm') {
            continue;
        }
        if (tokens[index + 1] === 'test') {
            return 'test';
        }
        let next = index + 1;
        while (tokens[next] && tokens[next] === '-s') {
            next++;
        }
        if (tokens[next] === 'run' && tokens[next + 1]) {
            return tokens[next + 1];
        }
    }
    return null;
}

export function findMissingScriptPaths(pkg, relFiles) {
    const failures = [];
    const scripts = pkg && typeof pkg === 'object' ? (pkg.scripts ?? {}) : {};
    const fileSet = new Set(relFiles);
    const exists = (clean) => {
        if (clean.includes('*')) {
            return relFiles.some((file) => matchesPattern(clean, file));
        }
        const dirPrefix = clean.endsWith('/') ? clean : `${clean}/`;
        return fileSet.has(clean) || relFiles.some((file) => file.startsWith(dirPrefix));
    };
    for (const [name, text] of Object.entries(scripts)) {
        if (typeof text !== 'string') {
            continue;
        }
        for (const segment of splitScriptSegments(text)) {
            const tokens = segmentTokens(segment.text);
            const target = npmRunTarget(tokens);
            if (target && !(target in scripts)) {
                failures.push({
                    path: 'package.json',
                    kind: `package.json script "${name}" runs missing npm script "${target}"`,
                    lines: [],
                });
            }
            for (const token of tokens) {
                if (!isSourcePathToken(token)) {
                    continue;
                }
                const clean = cleanScriptToken(token);
                if (!exists(clean)) {
                    failures.push({
                        path: 'package.json',
                        kind: `package.json script "${name}" names missing path ${clean}`,
                        lines: [],
                    });
                }
            }
        }
    }
    return failures;
}

const SCRIPT_RUNNERS = new Set(['bash', 'node', 'php', 'sh', 'python3']);

function segmentIsOnlyRunner(tokens) {
    const rest = tokens.filter((token) => !/^[A-Za-z_][A-Za-z0-9_]*=/.test(token));
    return (
        rest.length > 0 &&
        rest.every((token) => SCRIPT_RUNNERS.has(cleanScriptToken(token)) || token.startsWith('-'))
    );
}

// Drops script arguments that name an excluded source path, then scripts left
// with nothing to run and scripts that only call a removed script, until
// stable. The exported npm test therefore cannot name private files.
export function rewritePackageScripts(pkg, isExcludedPath) {
    const rewritten = JSON.parse(JSON.stringify(pkg ?? {}));
    if (!rewritten.scripts || typeof rewritten.scripts !== 'object') {
        return rewritten;
    }
    const isExcludedSourceToken = (token) =>
        isSourcePathToken(token) && isExcludedPath(cleanScriptToken(token));
    for (const [name, text] of Object.entries(rewritten.scripts)) {
        if (typeof text !== 'string') {
            continue;
        }
        const kept = [];
        for (const segment of splitScriptSegments(text)) {
            const rawTokens = segmentTokens(segment.text);
            const commandToken = rawTokens.find((token) => !/^[A-Za-z_][A-Za-z0-9_]*=/.test(token));
            // If the command itself is excluded, its arguments are not a
            // runnable script: `analyse ...` without the phpstan binary would
            // even look like a dependency to knip.
            if (commandToken !== undefined && isExcludedSourceToken(commandToken)) {
                continue;
            }
            const tokens = rawTokens.filter((token) => !isExcludedSourceToken(token));
            if (!tokens.length || segmentIsOnlyRunner(tokens)) {
                continue;
            }
            kept.push({ text: tokens.join(' '), separator: segment.separator || '&&' });
        }
        if (!kept.length) {
            delete rewritten.scripts[name];
            continue;
        }
        rewritten.scripts[name] = kept
            .map((segment, index) =>
                index < kept.length - 1
                    ? `${segment.text} ${segment.separator === ';' ? ';' : segment.separator}`
                    : segment.text,
            )
            .join(' ');
    }
    let changed = true;
    while (changed) {
        changed = false;
        for (const [name, text] of Object.entries(rewritten.scripts)) {
            const kept = [];
            for (const segment of splitScriptSegments(text)) {
                const target = npmRunTarget(segmentTokens(segment.text));
                if (target && !(target in rewritten.scripts)) {
                    changed = true;
                    continue;
                }
                kept.push({ text: segment.text, separator: segment.separator || '&&' });
            }
            if (!kept.length) {
                delete rewritten.scripts[name];
                changed = true;
                continue;
            }
            rewritten.scripts[name] = kept
                .map((segment, index) =>
                    index < kept.length - 1
                        ? `${segment.text} ${segment.separator === ';' ? ';' : segment.separator}`
                        : segment.text,
                )
                .join(' ');
        }
    }
    return rewritten;
}

// ---------------------------------------------------------------------------
// Manifest
// ---------------------------------------------------------------------------

const sha256 = (buffer) => createHash('sha256').update(buffer).digest('hex');

export async function writeManifest(destDir, { ref, commit, relFiles }) {
    const entries = [];
    for (const relPath of [...relFiles].sort()) {
        const absolute = path.join(destDir, relPath);
        const info = await lstat(absolute);
        if (info.isSymbolicLink()) {
            entries.push({ path: relPath, type: 'symlink', target: await readlink(absolute) });
        } else if (info.isFile()) {
            entries.push({
                path: relPath,
                type: 'file',
                mode: (info.mode & 0o777).toString(8).padStart(4, '0'),
                size: info.size,
                sha256: sha256(await readFile(absolute)),
            });
        }
    }
    const manifest = {
        schema_version: 1,
        source_ref: ref,
        source_commit: commit,
        files: entries,
    };
    // Four-space indentation is what the repository's Prettier configuration
    // (tabWidth 4) expects from JSON, so the exported tree passes format:check.
    await writeFile(path.join(destDir, MANIFEST_NAME), `${JSON.stringify(manifest, null, 4)}\n`);
    return manifest;
}

export async function verifyManifest(rootDir, relFiles) {
    const manifestPath = path.join(rootDir, MANIFEST_NAME);
    let manifest;
    try {
        manifest = JSON.parse(await readFile(manifestPath, 'utf8'));
    } catch (error) {
        if (error.code === 'ENOENT') {
            return { present: false, failures: [] };
        }
        return {
            present: true,
            failures: [
                {
                    path: MANIFEST_NAME,
                    kind: `manifest is unreadable (${error.message})`,
                    lines: [],
                },
            ],
        };
    }
    const failures = [];
    if (
        manifest.schema_version !== 1 ||
        typeof manifest.source_commit !== 'string' ||
        !Array.isArray(manifest.files)
    ) {
        return {
            present: true,
            failures: [
                {
                    path: MANIFEST_NAME,
                    kind: 'manifest does not have the schema-version 1 shape',
                    lines: [],
                },
            ],
        };
    }
    const listed = new Map(manifest.files.map((entry) => [entry.path, entry]));
    const actual = relFiles.filter((relPath) => relPath !== MANIFEST_NAME);
    const actualSet = new Set(actual);
    for (const relPath of actual) {
        if (!listed.has(relPath)) {
            failures.push({ path: relPath, kind: 'file is not in the export manifest', lines: [] });
        }
    }
    for (const relPath of listed.keys()) {
        if (!actualSet.has(relPath)) {
            failures.push({
                path: relPath,
                kind: 'manifest names a file missing from the tree',
                lines: [],
            });
        }
    }
    for (const relPath of actual) {
        const entry = listed.get(relPath);
        if (!entry) {
            continue;
        }
        const absolute = path.join(rootDir, relPath);
        const info = await lstat(absolute);
        if (info.isSymbolicLink()) {
            if (entry.type !== 'symlink' || entry.target !== (await readlink(absolute))) {
                failures.push({
                    path: relPath,
                    kind: 'symlink disagrees with the export manifest',
                    lines: [],
                });
            }
            continue;
        }
        if (
            entry.type !== 'file' ||
            entry.size !== info.size ||
            entry.sha256 !== sha256(await readFile(absolute))
        ) {
            failures.push({
                path: relPath,
                kind: 'content disagrees with the export manifest',
                lines: [],
            });
        }
    }
    return { present: true, manifest, failures };
}

// ---------------------------------------------------------------------------
// Git access (the ref only; the working tree is never read)
// ---------------------------------------------------------------------------

async function git(repoRoot, args, { encoding = 'utf8', maxBuffer = 256 * 1024 * 1024 } = {}) {
    const { stdout } = await execFileAsync('git', ['-C', repoRoot, ...args], {
        maxBuffer,
        encoding,
    });
    return stdout;
}

export async function resolveCommit(repoRoot, ref = 'HEAD') {
    return (await git(repoRoot, ['rev-parse', '--verify', `${ref}^{commit}`])).trim();
}

export async function listRefFiles(repoRoot, commit) {
    const raw = await git(repoRoot, ['ls-tree', '-r', '-z', commit], { encoding: 'buffer' });
    return raw
        .toString('utf8')
        .split('\0')
        .filter(Boolean)
        .map((entry) => {
            const tab = entry.indexOf('\t');
            const [mode, type, oid] = entry.slice(0, tab).split(' ');
            return { mode, type, oid, path: entry.slice(tab + 1) };
        })
        .filter((entry) => entry.type === 'blob');
}

export async function readRefFile(repoRoot, commit, relPath) {
    return git(repoRoot, ['show', `${commit}:${relPath}`], { encoding: 'buffer' });
}

export async function readClassificationFromRef(repoRoot, commit) {
    let text;
    try {
        text = (await readRefFile(repoRoot, commit, CLASSIFICATION_PATH)).toString('utf8');
    } catch (error) {
        throw new Error(
            `The document classification ${CLASSIFICATION_PATH} is missing or unreadable at ${commit.slice(0, 12)}: ${String(error.message).split('\n')[0]}`,
        );
    }
    const manifest = JSON.parse(text);
    assertClassificationShape(manifest);
    return manifest;
}

// Writes the kept blobs, in bounded batches, from one git cat-file --batch
// process per batch. Only kept paths are ever written: excluded material is
// never unpacked to disk.
const WRITE_BATCH_SIZE = 64;

async function writeRefEntries(repoRoot, entries, destDir) {
    for (let start = 0; start < entries.length; start += WRITE_BATCH_SIZE) {
        const batch = entries.slice(start, start + WRITE_BATCH_SIZE);
        const child = spawn('git', ['-C', repoRoot, 'cat-file', '--batch'], {
            stdio: ['pipe', 'pipe', 'inherit'],
        });
        const chunks = [];
        child.stdout.on('data', (chunk) => chunks.push(chunk));
        const closed = new Promise((resolve, reject) => {
            child.on('error', reject);
            child.on('close', (code) =>
                code === 0
                    ? resolve()
                    : reject(new Error(`git cat-file exited with status ${code}`)),
            );
        });
        for (const entry of batch) {
            child.stdin.write(`${entry.oid}\n`);
        }
        child.stdin.end();
        await closed;
        const buffer = Buffer.concat(chunks);
        let offset = 0;
        for (const entry of batch) {
            const headerEnd = buffer.indexOf(10, offset);
            if (headerEnd < 0) {
                throw new Error(`git cat-file returned a truncated header for ${entry.path}`);
            }
            const header = buffer.subarray(offset, headerEnd).toString('utf8').split(' ');
            const size = Number.parseInt(header[2], 10);
            if (!Number.isFinite(size)) {
                throw new Error(`git cat-file could not read ${entry.path}: ${header.join(' ')}`);
            }
            const content = buffer.subarray(headerEnd + 1, headerEnd + 1 + size);
            offset = headerEnd + 1 + size + 1;
            const target = path.join(destDir, entry.path);
            await mkdir(path.dirname(target), { recursive: true });
            if (entry.mode === '120000') {
                await symlink(content.toString('utf8'), target);
            } else {
                await writeFile(target, content);
                await chmod(target, entry.mode === '100755' ? 0o755 : 0o644);
            }
        }
    }
}

export async function walkFiles(dir, prefix = '') {
    const entries = await readdir(dir, { withFileTypes: true });
    const files = [];
    for (const entry of entries.sort((left, right) => left.name.localeCompare(right.name))) {
        if (entry.name === '.git') {
            continue;
        }
        const rel = prefix ? `${prefix}/${entry.name}` : entry.name;
        if (entry.isDirectory()) {
            files.push(...(await walkFiles(path.join(dir, entry.name), rel)));
        } else if (entry.isFile() || entry.isSymbolicLink()) {
            files.push(rel);
        }
    }
    return files;
}

// ---------------------------------------------------------------------------
// Export and check
// ---------------------------------------------------------------------------

export async function exportTree({
    repoRoot = defaultRepoRoot,
    ref = 'HEAD',
    destDir,
    excludePatterns = [],
    allowPatterns = [],
    fullyExemptPatterns = [],
    checks = GENERIC_FAILING_CHECKS,
    allowedEmails = new Set(),
} = {}) {
    if (!destDir) {
        throw new Error('A destination directory is required.');
    }
    const resolvedRoot = path.resolve(repoRoot);
    const resolvedDest = path.resolve(destDir);
    if (resolvedDest === resolvedRoot || resolvedDest.startsWith(resolvedRoot + path.sep)) {
        throw new Error(`Refusing to export inside the working tree: ${resolvedDest}`);
    }
    const existing = await readdir(resolvedDest).catch(() => null);
    if (existing && existing.length) {
        throw new Error(`Destination is not empty: ${resolvedDest}`);
    }

    const commit = await resolveCommit(resolvedRoot, ref);
    const classification = await readClassificationFromRef(resolvedRoot, commit);
    const entries = await listRefFiles(resolvedRoot, commit);

    const isExcludedPath = (relPath) =>
        matchesAny(excludePatterns, relPath) || isClassificationExcluded(classification, relPath);

    const kept = entries.filter((entry) => !isExcludedPath(entry.path));
    const excluded = entries.filter((entry) => isExcludedPath(entry.path));
    const keptPaths = new Set(kept.map((entry) => entry.path));

    // A path the classification calls public must not be dropped by
    // exclude.txt: that would silently contradict the source of truth.
    const publicExcluded = entries.filter(
        (entry) =>
            matchesAny(excludePatterns, entry.path) &&
            matchingClassificationRules(classification, entry.path).some((rule) =>
                PUBLIC_CLASSIFICATIONS.has(rule.classification),
            ),
    );
    if (publicExcluded.length) {
        throw new Error(
            `exclude.txt excludes path(s) the classification marks public: ${publicExcluded.map((entry) => entry.path).join(', ')}`,
        );
    }
    const replacementFailures = validateReplacementProjection(classification, keptPaths);
    if (replacementFailures.length) {
        throw new Error(
            `The replacement projection is inconsistent: ${replacementFailures.join('; ')}`,
        );
    }

    await mkdir(resolvedDest, { recursive: true });
    await writeRefEntries(resolvedRoot, kept, resolvedDest);

    // The exported package.json must not name a source path the export left
    // out, so rewrite it before the checks read it.
    const packagePath = path.join(resolvedDest, 'package.json');
    if (keptPaths.has('package.json')) {
        const pkg = JSON.parse(await readFile(packagePath, 'utf8'));
        const rewritten = rewritePackageScripts(pkg, isExcludedPath);
        // Keep the repository's four-space JSON style after rewriting scripts.
        await writeFile(packagePath, `${JSON.stringify(rewritten, null, 4)}\n`);

        // The third-party inventory records a hash of package.json. Only
        // scripts changed, so the component list is unchanged, but the
        // recorded hash must describe the exported file or its check is stale.
        const inventoryPath = path.join(
            resolvedDest,
            'free-library',
            'third-party-components.json',
        );
        if (keptPaths.has('free-library/third-party-components.json')) {
            // writeRefEntries preserves committed symlinks, so rewriting the
            // inventory through one would modify its target instead.
            const inventoryStat = await lstat(inventoryPath);
            if (inventoryStat.isSymbolicLink()) {
                throw new Error(
                    'Refusing to rewrite free-library/third-party-components.json: it is a symlink in the exported tree.',
                );
            }
            if (!inventoryStat.isFile()) {
                throw new Error(
                    'Refusing to rewrite free-library/third-party-components.json: it is not a regular file.',
                );
            }
            const inventory = JSON.parse(await readFile(inventoryPath, 'utf8'));
            if (
                inventory.source_hashes &&
                typeof inventory.source_hashes.package_json_sha256 === 'string'
            ) {
                inventory.source_hashes.package_json_sha256 = sha256(await readFile(packagePath));
                await writeFile(inventoryPath, `${JSON.stringify(inventory, null, 2)}\n`);
            }
        }
    }

    const finalFiles = await walkFiles(resolvedDest);
    const report = await scanTree(resolvedDest, finalFiles, {
        isExcluded: isExcludedPath,
        isAllowed: (relPath) => matchesAny(allowPatterns, relPath),
        isFullyExempt: (relPath) => matchesAny(fullyExemptPatterns, relPath),
        checks,
        allowedEmails,
    });
    if (report.failures.length) {
        const error = new Error(`Export checks failed with ${report.failures.length} finding(s).`);
        error.report = report;
        throw error;
    }

    await writeManifest(resolvedDest, { ref, commit, relFiles: finalFiles });
    return {
        commit,
        destDir: resolvedDest,
        exported: kept.length,
        excluded: excluded.length,
        excludedPaths: excluded.map((entry) => entry.path),
        report,
    };
}

export async function checkTree({
    rootDir,
    excludePatterns = [],
    allowPatterns = [],
    fullyExemptPatterns = [],
    checks = GENERIC_FAILING_CHECKS,
    allowedEmails = new Set(),
    checkManifest = true,
} = {}) {
    const resolved = path.resolve(rootDir);
    const classificationPath = path.join(resolved, CLASSIFICATION_PATH);
    let classification;
    try {
        classification = JSON.parse(await readFile(classificationPath, 'utf8'));
    } catch (error) {
        throw new Error(
            `The document classification ${CLASSIFICATION_PATH} is missing or unreadable in ${resolved}: ${error.message}`,
        );
    }
    assertClassificationShape(classification);
    const files = await walkFiles(resolved);
    const report = await scanTree(resolved, files, {
        isExcluded: (relPath) =>
            matchesAny(excludePatterns, relPath) ||
            isClassificationExcluded(classification, relPath),
        isAllowed: (relPath) => matchesAny(allowPatterns, relPath),
        isFullyExempt: (relPath) => matchesAny(fullyExemptPatterns, relPath),
        checks,
        allowedEmails,
    });
    let manifest = { present: false, failures: [] };
    if (checkManifest) {
        manifest = await verifyManifest(resolved, files);
        report.failures.push(...manifest.failures);
    }
    return { ...report, classification, manifestPresent: manifest.present };
}

export function formatReport({ failures, scanned }, { privatePatternsAvailable = true } = {}) {
    const lines = [];
    if (failures.length) {
        lines.push(`Export checks FAILED (${failures.length} finding(s)):`);
        for (const failure of failures) {
            const where = failure.lines.length ? ` (lines ${failure.lines.join(', ')})` : '';
            lines.push(`  ${failure.path}: ${failure.kind}${where}`);
        }
    } else {
        const checked = [
            'no excluded paths',
            'home paths (POSIX, Windows, macOS, named tilde)',
            'email addresses',
            'absolute or escaping symlinks',
            ...(privatePatternsAvailable ? ['private hostnames and internal paths'] : []),
        ];
        lines.push(`Export checks passed: ${checked.join(', ')}; ${scanned} text file(s) scanned.`);
    }
    return lines.join('\n');
}

// ---------------------------------------------------------------------------
// Command line
// ---------------------------------------------------------------------------

async function loadTooling() {
    const readOptional = async (name) => {
        try {
            return await readFile(path.join(scriptDir, name), 'utf8');
        } catch (error) {
            if (error.code === 'ENOENT') {
                return null;
            }
            throw new Error(`Tooling file ${name} is unreadable: ${error.message}`);
        }
    };
    const excludeText = await readOptional('exclude.txt');
    if (excludeText === null) {
        throw new Error('exclude.txt is missing beside export.mjs.');
    }
    const allowText = (await readOptional('allowlist.txt')) ?? '';
    const privateText = await readOptional('private-patterns.json');
    const emailText = (await readOptional('allowed-emails.txt')) ?? '';
    const allowlist = parseAllowlist(allowText);
    let privateChecks = [];
    if (privateText !== null) {
        let parsed;
        try {
            parsed = JSON.parse(privateText);
        } catch (error) {
            throw new Error(`private-patterns.json is not valid JSON: ${error.message}`);
        }
        privateChecks = compileChecks(parsed.checks ?? [], 'checks');
    }
    const allowedEmails = new Set(
        emailText
            .split('\n')
            .map((line) => line.split('#')[0].trim().toLowerCase())
            .filter(Boolean),
    );
    return {
        excludePatterns: parsePatterns(excludeText),
        allowPatterns: allowlist.all,
        fullyExemptPatterns: allowlist.fullyExempt,
        checks: [...GENERIC_FAILING_CHECKS, ...privateChecks],
        allowedEmails,
        privatePatternsAvailable: privateText !== null,
    };
}

const USAGE = `Usage:
  node scripts/public-tree/export.mjs <dest-dir> [ref]   export a committed ref (default HEAD) to an empty directory outside the repository
  node scripts/public-tree/export.mjs --check <dir>      run the public-tree checks on an exported tree
  node scripts/public-tree/export.mjs --help             show this help`;

async function main() {
    const args = process.argv.slice(2);
    if (args[0] === '--help' || args[0] === '-h') {
        console.log(USAGE);
        return;
    }
    if (args[0] && args[0].startsWith('-') && args[0] !== '--check') {
        console.error(`Unknown option ${args[0]}.\n${USAGE}`);
        process.exitCode = 2;
        return;
    }
    const tooling = await loadTooling();
    if (!tooling.privatePatternsAvailable) {
        console.log(
            'Private content-pattern file scripts/public-tree/private-patterns.json is not present; running generic public-tree checks only.',
        );
    }

    if (args[0] === '--check') {
        if (!args[1]) {
            console.error(USAGE);
            process.exitCode = 2;
            return;
        }
        try {
            const result = await checkTree({ rootDir: args[1], ...tooling });
            console.log(formatReport(result, tooling));
            if (!result.manifestPresent) {
                console.log(
                    `No ${MANIFEST_NAME} in the checked tree; manifest verification skipped.`,
                );
            }
            process.exitCode = result.failures.length ? 1 : 0;
        } catch (error) {
            console.error(`public-tree check: ${error.message}`);
            process.exitCode = 1;
        }
        return;
    }

    const [destArg, ref = 'HEAD'] = args;
    if (!destArg) {
        console.error(USAGE);
        process.exitCode = 2;
        return;
    }
    try {
        const result = await exportTree({
            repoRoot: defaultRepoRoot,
            ref,
            destDir: destArg,
            ...tooling,
        });
        console.log(
            `Exported ${result.exported} file(s) from ${ref} (${result.commit.slice(0, 12)}) to ${result.destDir}; excluded ${result.excluded} file(s).`,
        );
        console.log(`Wrote ${MANIFEST_NAME}.`);
        console.log(formatReport(result.report, tooling));
    } catch (error) {
        console.error(`public-tree export: ${error.message}`);
        if (error.report) {
            console.log(formatReport(error.report, tooling));
        }
        process.exitCode = 1;
    }
}

if (process.argv[1] && path.resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    await main();
}

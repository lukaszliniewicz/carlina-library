// Shared scanning for the public-tree guard.
//
// guard.mjs uses these checks on a working tree and on the commits a push
// adds. The helpers stay in their own module so the guard's tests can exercise
// them directly.
//
// A finding names the path, the rule ("kind") and the line numbers it hit. It
// never carries the matched text: the guard masks the value before printing.
import { lstat, readFile, readdir, readlink } from 'node:fs/promises';
import path from 'node:path';

// ---------------------------------------------------------------------------
// Path patterns
// ---------------------------------------------------------------------------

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

// A pattern without a slash matches the basename at any depth. A trailing
// slash matches a directory. * and ? match within one path segment, and a
// ** segment matches across segments. Patterns with a slash match from the
// repository root.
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

const ALLOWED_EMAIL_LEFT_BOUNDARY = /^$|^[\s<([{"'`,;:=]$/;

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
            // An allowed address counts only as a whole address: the token
            // pattern stops at characters such as ! or / that an address may
            // still contain, so private!support@github.com yields the token
            // support@github.com. The allow-list applies only after a delimiter.
            const before = match.index === 0 ? '' : line[match.index - 1];
            if (
                allowedEmails.has(token.toLowerCase()) &&
                ALLOWED_EMAIL_LEFT_BOUNDARY.test(before)
            ) {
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

// Absolute or escaping symlink targets are refused wherever the link would
// be published. The kind names the target so tree diagnostics can show it
// masked; callers that print it themselves mask it too.
export function symlinkTargetFailures(rootDir, relPath, target) {
    if (path.isAbsolute(target)) {
        return [{ path: relPath, kind: `absolute symlink (${target})`, lines: [] }];
    }
    const resolved = path.resolve(rootDir, path.dirname(relPath), target);
    const relative = path.relative(path.resolve(rootDir), resolved);
    if (relative === '..' || relative.startsWith(`..${path.sep}`) || path.isAbsolute(relative)) {
        return [{ path: relPath, kind: `symlink escapes tree (${target})`, lines: [] }];
    }
    return [];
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
            failures.push(...symlinkTargetFailures(rootDir, relPath, target));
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
// Tooling lists
// ---------------------------------------------------------------------------

// One address per line; blank lines and # comments are ignored.
export function parseEmailAllowlist(text) {
    return new Set(
        text
            .split('\n')
            .map((line) => line.split('#')[0].trim().toLowerCase())
            .filter(Boolean),
    );
}

// The private content checks are {"checks": [{id, kind, source, flags?}]}.
// An invalid document is an error, never an empty check list.
export function parsePrivatePatterns(text, label = 'private patterns') {
    let parsed;
    try {
        parsed = JSON.parse(text);
    } catch (error) {
        throw new Error(`${label} is not valid JSON: ${error.message}`);
    }
    if (parsed === null || typeof parsed !== 'object' || !Array.isArray(parsed.checks)) {
        throw new Error(`${label} must be a JSON object with a checks array.`);
    }
    return compileChecks(parsed.checks, 'checks');
}

export async function loadPrivatePatterns(filePath) {
    let text;
    try {
        text = await readFile(filePath, 'utf8');
    } catch (error) {
        throw new Error(`Private content patterns ${filePath} are unreadable: ${error.message}`);
    }
    return parsePrivatePatterns(text, `Private content patterns ${filePath}`);
}

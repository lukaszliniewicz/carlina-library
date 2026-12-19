import assert from 'node:assert/strict';
import { readdir, readFile } from 'node:fs/promises';
import { join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { matchesAny, parsePatterns } from '../scripts/public-tree/export.mjs';

const root = new URL('../', import.meta.url);
const rootPath = fileURLToPath(root);

const read = (path) => readFile(new URL(path, root), 'utf8');

const PRIVATE_CLASSIFICATIONS = new Set([
    'private_operator',
    'private_historical',
    'mixed_requires_projection',
]);

// Directories that never hold source documentation worth scanning.
const SKIPPED_DIRECTORIES = new Set(['.git', 'node_modules', 'vendor']);

async function markdownFiles(directory = rootPath, prefix = '') {
    const found = [];
    for (const entry of await readdir(directory, { withFileTypes: true })) {
        const relPath = prefix ? `${prefix}/${entry.name}` : entry.name;
        if (entry.isDirectory()) {
            if (!SKIPPED_DIRECTORIES.has(entry.name)) {
                found.push(...(await markdownFiles(join(directory, entry.name), relPath)));
            }
        } else if (entry.isFile() && entry.name.endsWith('.md')) {
            found.push(relPath);
        }
    }
    return found;
}

const matchingRules = (manifest, path) =>
    manifest.rules.filter((rule) =>
        rule.match_type === 'exact' ? path === rule.match : path.startsWith(rule.match),
    );

// The prose of a Markdown file, one string per line so reported line numbers
// stay exact: fenced blocks and inline code spans are dropped. Code spans hold
// identifiers, and identifiers kept for compatibility are not prose.
function proseLines(text) {
    let fence = null;
    return text.split('\n').map((line) => {
        const marker = /^\s*(`{3,}|~{3,})/.exec(line);
        if (fence) {
            if (marker && marker[1][0] === fence[0] && marker[1].length >= fence.length) {
                fence = null;
            }
            return '';
        }
        if (marker) {
            fence = marker[1];
            return '';
        }
        return line.replace(/`[^`\n]*`/g, '');
    });
}

// The only permitted mention in a README: the origins credit the maintainer
// writes. Everything else in the README is checked like any other document.
const ORIGINS_CREDIT = /^Carlina Library was originally (built|developed) for /;

// The review contract's own document is vendored with the contract it
// describes, even though no manifest lists Markdown files.
const VENDORED_MARKDOWN = ['docs/contracts/review-v1.md'];

// The Markdown files inside a vendor directory come from another repository
// and must stay byte-identical to their source. The vendor directories are
// read from the same configuration the vendor checks use.
const VENDOR_CONFIGS = [
    ['review.config.json', ''],
    ['free-library/review.config.json', 'free-library'],
    ['appearance.config.json', ''],
];

async function vendorDirectories() {
    const directories = [];
    for (const [configPath, base] of VENDOR_CONFIGS) {
        let config;
        try {
            config = JSON.parse(await read(configPath));
        } catch {
            continue;
        }
        if (typeof config.vendorDir === 'string' && config.vendorDir) {
            directories.push(base ? `${base}/${config.vendorDir}` : config.vendorDir);
        }
    }
    return directories;
}

// Every organisation-naming line a README may carry: at most one, and it must be
// the origins credit the maintainer writes. Everything else is checked
// like any other document.
function readmeViolations(mentions) {
    if (mentions.length > 1) {
        return mentions.map((m) => `README.md:${m.number}: ${m.line}`);
    }
    if (mentions.length === 1 && !ORIGINS_CREDIT.test(mentions[0].line)) {
        return [`README.md:${mentions[0].number}: ${mentions[0].line}`];
    }
    return [];
}

// The prose of every public Markdown file that matches the pattern, with
// vendored copies, private documents and the README allowance applied.
async function publicMarkdownViolations(pattern) {
    const manifest = JSON.parse(await read('docs/inventory/public-source-boundary.v1.json'));
    const excludePatterns = parsePatterns(await read('scripts/public-tree/exclude.txt'));
    const vendorDirs = await vendorDirectories();
    const isVendored = (path) =>
        VENDORED_MARKDOWN.includes(path) ||
        vendorDirs.some((directory) => path === directory || path.startsWith(`${directory}/`));

    const violations = [];
    for (const path of (await markdownFiles()).sort()) {
        if (matchesAny(excludePatterns, path)) {
            continue;
        }
        if (
            matchingRules(manifest, path).some((rule) =>
                PRIVATE_CLASSIFICATIONS.has(rule.classification),
            )
        ) {
            continue;
        }
        if (isVendored(path)) {
            continue;
        }
        const mentions = proseLines(await read(path))
            .map((line, index) => ({ line: line.trim(), number: index + 1 }))
            .filter(({ line }) => pattern.test(line));
        if (path === 'README.md') {
            violations.push(...readmeViolations(mentions));
            continue;
        }
        violations.push(...mentions.map((m) => `${path}:${m.number}: ${m.line}`));
    }
    return violations;
}

test('public Markdown outside the vendored contracts does not name the organisation', async () => {
    const violations = await publicMarkdownViolations(/\biarf\b/i);
    assert.deepEqual(
        violations,
        [],
        `Public Markdown must not name the organisation:\n${violations.join('\n')}`,
    );
});

test('public Markdown outside the vendored contracts does not name the host ecosystem', async () => {
    const violations = await publicMarkdownViolations(
        /\b(?:the|IARF) Network\b|\bNetwork plugin\b|\bSite Platform\b|\biarf\.net\b/,
    );
    assert.deepEqual(
        violations,
        [],
        `Public Markdown must not name the host ecosystem:\n${violations.join('\n')}`,
    );
});

test('public architecture does not carry the operator storage topology', async () => {
    const architecture = await read('ARCHITECTURE.md');
    assert.doesNotMatch(architecture, /\bZFS\b/i);
    assert.doesNotMatch(architecture, /\bp9share\b|\bubuntu-vm\b/);
});

test('public records leave out private account and internal process detail', async () => {
    const closure = await read('docs/PHASE0_CLOSURE.md');
    assert.doesNotMatch(closure, /\bbilling\b|\bspending state\b/i);
    const contract = await read('docs/RESOURCE_TRANSLATION_IMPLEMENTATION_CONTRACT.md');
    assert.doesNotMatch(contract, /\bCarlina\b/);
    assert.doesNotMatch(contract, /\bfrontend agent\b/i);
});

test('public runbooks do not name organisation-specific commands or hosts', async () => {
    assert.doesNotMatch(await read('VIDEO_STORAGE_MIGRATION.md'), /\biarf-lms\b/);
});

test('the README and support matrix state the supported database minimum', async () => {
    for (const path of ['README.md', 'docs/SUPPORT_MATRIX.md']) {
        assert.match(await read(path), /MySQL 8\.0[^\n]*MariaDB 10\.6/);
    }
});

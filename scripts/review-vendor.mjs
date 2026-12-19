#!/usr/bin/env node
/**
 * Vendors the translation review contract into a product.
 *
 * `manifest` writes manifest.json in this canonical directory, reading the
 * contract revision from the helper's REVISION constant. Products keep a
 * review.config.json selecting the groups they use; `check` verifies their
 * copies against the vendored manifest (and, with --source, the canonical
 * directory) and fails on a missing, changed, extra or stale file, and
 * `sync --source` copies the selected files and removes the extra ones.
 */
import { createHash } from 'node:crypto';
import {
    copyFile,
    lstat,
    mkdir,
    readdir,
    readFile,
    realpath,
    stat,
    unlink,
    writeFile,
} from 'node:fs/promises';
import { dirname, isAbsolute, join, relative, resolve, sep } from 'node:path';
import { fileURLToPath } from 'node:url';

const CONTRACT = '1';
const HELPER = 'class-translation-review-v1.php';

export const GROUPS = {
    php: ['class-translation-review-v1.php'],
    ui: [
        'ui/review.css',
        'ui/passage-editor.js',
        'ui/review.pot',
        'ui/languages/review-pl_PL.po',
        'ui/languages/review-de_DE_formal.po',
        'ui/languages/review-nl_NL.po',
        'ui/languages/review-hu_HU.po',
        'ui/languages/review-ja.po',
        'ui/languages/review-hi_IN.po',
    ],
    conformance: [
        'schemas/review-v1.schema.json',
        'conformance/class-translation-review-conformance-v1.php',
        'conformance/validator.mjs',
        'fixtures/grants-cases.json',
        'fixtures/conformance-cases.json',
        'examples/scope.json',
        'examples/grant_entry.json',
        'examples/grants_list.json',
        'examples/grant_request.json',
        'examples/grant_response.json',
        'examples/withdraw_response.json',
        'examples/people_response.json',
        'examples/provider.json',
        'examples/summary.json',
        'examples/item_row.json',
        'examples/items_response.json',
        'examples/passage.json',
        'examples/item.json',
        'examples/intent_request.json',
        'examples/intent_response.json',
        'examples/history_list.json',
        'examples/history_version.json',
        'examples/version_response.json',
        'examples/restore_request.json',
        'examples/suggestion.json',
        'examples/suggestion.decided.json',
        'examples/suggestion_request.json',
        'examples/suggestion_response.json',
        'examples/suggestion_passages.json',
        'examples/suggestion_passage.json',
        'examples/suggestions_list.json',
        'examples/suggestion_decision.json',
        'examples/error.passage_changed.json',
        'examples/error.passage_live_changed.json',
        'examples/error.suggestion_decided.json',
        'examples/refused_passage.json',
        'examples/error.json',
        'examples/assignment_item.json',
        'examples/assignment.json',
        'examples/assignment_list.json',
        'examples/assignment_create.json',
        'examples/assignment_take.json',
        'examples/assignment_give.json',
        'examples/assignment_extend.json',
        'examples/assignment_note.json',
        'examples/assignment_revision.json',
        'examples/assignment_response.json',
        'examples/assignment_held_response.json',
        'examples/offer_again_response.json',
        'examples/glossary_response.json',
        'examples/item_changed.json',
        'examples/assignment_changed.json',
        'examples/assignment_due.json',
        'examples/machine_check.json',
        'examples/confirm_request.json',
        'examples/confirm_response.json',
        'examples/mcp_arguments.json',
        'examples/intent_request.check.json',
        'examples/intent_request.discard.json',
        'examples/intent_request.withdraw.json',
        'examples/intent_response.discarded.json',
        'examples/error.rest_cookie_invalid_nonce.json',
        'examples/error.person_version_present.json',
        'examples/item.handed_in.json',
        'examples/mcp_arguments.item.json',
        'examples/mcp_arguments.check.json',
        'examples/mcp_arguments.discard.json',
        'examples/mcp_arguments.confirm.json',
        'examples/mcp_arguments.grant.json',
        'examples/mcp_arguments.withdraw_grant.json',
        'examples/mcp_arguments.suggestions.json',
        'examples/mcp_arguments.decide_suggestion.json',
        'examples/passage.subtitle.json',
        'examples/item.subtitle.json',
        'examples/item.waiting.json',
        'examples/item.waiting_sending.json',
        'examples/item_row.waiting.json',
        'examples/intent_request.take_back.json',
        'examples/intent_response.queued.json',
        'examples/intent_response.partial.json',
        'examples/error.not_waiting.json',
        'examples/error.being_applied.json',
        'examples/refused_passage.live_changed.json',
        'examples/mcp_arguments.take_back.json',
        'examples/error.waiting.json',
        'examples/item.waiting_submitted.json',
        'examples/intent_response.partial_accepted.json',
        'examples/item_row.unsupported.json',
        'examples/error.unsupported.json',
    ],
};

export const FILES = Object.values(GROUPS).flat();
const CANONICAL = dirname(fileURLToPath(import.meta.url));

function fail(message) {
    throw new Error(message);
}

async function noSymlinks(path, allowMissing = false) {
    const absolute = resolve(path);
    const parts = absolute.split(sep).filter(Boolean);
    let cursor = sep;
    for (const part of parts) {
        cursor = join(cursor, part);
        try {
            if ((await lstat(cursor)).isSymbolicLink()) fail(`symlink path rejected: ${cursor}`);
        } catch (error) {
            if (error.code !== 'ENOENT' || !allowMissing) throw error;
        }
    }
    return absolute;
}

async function inside(root, value, allowMissing = false) {
    if (
        typeof value !== 'string' ||
        !value ||
        isAbsolute(value) ||
        value.split(/[\\/]/).includes('..')
    )
        fail(`invalid relative path: ${value}`);
    const path = resolve(root, value);
    const rel = relative(root, path);
    if (!rel || rel === '..' || rel.startsWith(`..${sep}`) || isAbsolute(rel))
        fail(`path escapes config root: ${value}`);
    await noSymlinks(path, allowMissing);
    if (!allowMissing) {
        const actual = await realpath(path);
        const realRoot = await realpath(root);
        const actualRel = relative(realRoot, actual);
        if (actualRel === '..' || actualRel.startsWith(`..${sep}`) || isAbsolute(actualRel))
            fail(`path escapes config root: ${value}`);
    }
    return path;
}

/** The contract revision a helper declares: `const REVISION = N;`. */
function helperRevision(bytes, where) {
    const match = /^\s*const\s+REVISION\s*=\s*([1-9][0-9]*)\s*;/m.exec(bytes.toString('utf8'));
    if (!match) fail(`no REVISION constant in ${where}`);
    return Number(match[1]);
}

function sha256(bytes) {
    return createHash('sha256').update(bytes).digest('hex');
}

function sourceRevision(files) {
    const lines = Object.keys(files)
        .sort()
        .map((file) => `${file}:${files[file]}`);
    return `sha256:${sha256(Buffer.from(lines.join('\n'), 'utf8'))}`;
}

function validManifest(value) {
    if (!value || typeof value !== 'object' || Array.isArray(value))
        fail('invalid review manifest');
    if (value.contract !== CONTRACT || !Number.isInteger(value.revision) || value.revision < 1)
        fail('invalid review manifest contract/revision');
    if (!value.files || typeof value.files !== 'object' || Array.isArray(value.files))
        fail('review manifest has no files object');
    const listed = Object.keys(value.files).sort();
    if (listed.join('\n') !== [...FILES].sort().join('\n'))
        fail('review manifest must list every contract file');
    for (const file of FILES)
        if (typeof value.files[file] !== 'string' || !/^[a-f0-9]{64}$/.test(value.files[file]))
            fail(`invalid sha256 for ${file}`);
    if (value.sourceRevision !== sourceRevision(value.files))
        fail('manifest sourceRevision does not match its files');
    return value;
}

async function readManifest(dir) {
    const path = join(dir, 'manifest.json');
    await noSymlinks(path, true);
    try {
        await stat(path);
    } catch {
        fail(`missing manifest: ${path}`);
    }
    const bytes = await readFile(path);
    let manifest;
    try {
        manifest = validManifest(JSON.parse(bytes.toString('utf8')));
    } catch (error) {
        fail(`invalid ${path}: ${error.message}`);
    }
    return { bytes, manifest };
}

async function verifiedSource(dir, files = FILES) {
    await noSymlinks(dir);
    if (!(await stat(dir)).isDirectory()) fail(`not a source directory: ${dir}`);
    const { bytes: manifestBytes, manifest } = await readManifest(dir);
    const bytes = new Map();
    for (const file of files) {
        const path = join(dir, file);
        await noSymlinks(path, true);
        let info;
        try {
            info = await stat(path);
        } catch {
            fail(`missing source file: ${path}`);
        }
        if (!info.isFile()) fail(`missing source file: ${path}`);
        const content = await readFile(path);
        if (sha256(content) !== manifest.files[file]) fail(`sha256 mismatch: ${path}`);
        bytes.set(file, content);
    }
    return { manifestBytes, manifest, bytes };
}

/** Every file under a directory, as slash-separated paths relative to it. A symlink is refused. */
async function listFiles(dir, base = dir) {
    const found = [];
    for (const entry of await readdir(dir, { withFileTypes: true })) {
        const path = join(dir, entry.name);
        if (entry.isSymbolicLink()) fail(`symlink path rejected: ${path}`);
        if (entry.isDirectory()) found.push(...(await listFiles(path, base)));
        else found.push(relative(base, path).split(sep).join('/'));
    }
    return found;
}

/** The files in a vendor directory that its selected groups and manifest do not name. */
async function extraFiles(vendorDir, files) {
    const known = new Set([...files, 'manifest.json']);
    return (await listFiles(vendorDir)).filter((file) => !known.has(file)).sort();
}

function selectedFiles(groups) {
    const files = [];
    for (const group of groups) files.push(...GROUPS[group]);
    return files;
}

async function loadConfig(path) {
    await noSymlinks(path);
    const root = dirname(path);
    let config;
    try {
        config = JSON.parse(await readFile(path, 'utf8'));
    } catch (error) {
        fail(`invalid ${path}: ${error.message}`);
    }
    if (!config || typeof config !== 'object' || Array.isArray(config))
        fail('invalid review vendor config');
    const keys = Object.keys(config).sort().join('\n');
    if (keys !== ['groups', 'vendorDir', 'version'].join('\n'))
        fail('invalid review vendor config keys');
    if (config.version !== 1 || typeof config.vendorDir !== 'string')
        fail('invalid review vendor config');
    if (
        !Array.isArray(config.groups) ||
        config.groups.length === 0 ||
        new Set(config.groups).size !== config.groups.length ||
        config.groups.some((group) => !Object.hasOwn(GROUPS, group))
    )
        fail('invalid review vendor config groups');
    return { root, config };
}

async function manifestMode() {
    const files = {};
    for (const file of FILES) {
        const path = join(CANONICAL, file);
        await noSymlinks(path, true);
        let info;
        try {
            info = await stat(path);
        } catch {
            fail(`missing canonical file: ${path}`);
        }
        if (!info.isFile()) fail(`missing canonical file: ${path}`);
        files[file] = sha256(await readFile(path));
    }
    const manifest = {
        contract: CONTRACT,
        revision: helperRevision(await readFile(join(CANONICAL, HELPER)), join(CANONICAL, HELPER)),
        sourceRevision: sourceRevision(files),
        files,
    };
    const path = join(CANONICAL, 'manifest.json');
    await noSymlinks(path, true);
    await writeFile(path, `${JSON.stringify(manifest, null, 4)}\n`);
    console.log(`review manifest ok: ${path}`);
}

async function checkMode(options) {
    const configPath = await noSymlinks(resolve(options.config));
    const { root, config } = await loadConfig(configPath);
    const vendorDir = await inside(root, config.vendorDir);
    if (!(await stat(vendorDir)).isDirectory()) fail(`not a vendor directory: ${vendorDir}`);
    const files = selectedFiles(config.groups);
    const local = await verifiedSource(vendorDir, files);
    const localManifestBytes = local.manifestBytes;
    const extra = await extraFiles(vendorDir, files);
    if (extra.length > 0) fail(`extra files in the vendor copy: ${extra.join(', ')}`);
    if (config.groups.includes('php')) {
        const declared = helperRevision(local.bytes.get(HELPER), HELPER);
        if (declared !== local.manifest.revision)
            fail(
                `stale vendor copy: the manifest says revision ${local.manifest.revision}, the helper declares ${declared}`,
            );
    }
    if (options.source) {
        const source = await verifiedSource(resolve(options.source));
        if (!localManifestBytes.equals(source.manifestBytes))
            fail(
                `stale vendor copy: its manifest (revision ${local.manifest.revision}) differs from the canonical source (revision ${source.manifest.revision})`,
            );
        for (const file of files)
            if (!local.bytes.get(file).equals(source.bytes.get(file)))
                fail(`vendor file differs from canonical source: ${file}`);
    }
    console.log(`review vendor check ok: ${vendorDir} (${config.groups.join(', ')})`);
}

async function syncMode(options) {
    if (!options.source) fail('sync requires explicit --source');
    if (!isAbsolute(options.source)) fail('--source must be an explicit absolute path');
    const source = await verifiedSource(resolve(options.source));
    const configPath = await noSymlinks(resolve(options.config));
    const { root, config } = await loadConfig(configPath);
    const vendorDir = await inside(root, config.vendorDir, true);
    const files = selectedFiles(config.groups);
    for (const file of [...files, 'manifest.json']) await noSymlinks(join(vendorDir, file), true);
    await mkdir(vendorDir, { recursive: true });
    for (const file of files) {
        await mkdir(dirname(join(vendorDir, file)), { recursive: true });
        await copyFile(join(options.source, file), join(vendorDir, file));
    }
    await copyFile(join(options.source, 'manifest.json'), join(vendorDir, 'manifest.json'));
    for (const file of files)
        if (sha256(await readFile(join(vendorDir, file))) !== source.manifest.files[file])
            fail(`copied file differs: ${file}`);
    // The vendor directory is generated: a file the selection no longer names is stale.
    for (const file of await extraFiles(vendorDir, files)) await unlink(join(vendorDir, file));
    await checkMode(options);
    console.log(`review vendor sync ok: ${vendorDir} (${config.groups.join(', ')})`);
}

async function main() {
    const [mode, ...args] = process.argv.slice(2);
    if (!['manifest', 'check', 'sync'].includes(mode))
        fail(
            'usage: vendor.mjs manifest | check --config PATH [--source ABS] | sync --config PATH --source ABS',
        );
    if (mode === 'manifest') {
        if (args.length) fail('manifest takes no options');
        await manifestMode();
        return;
    }
    const options = {};
    for (let i = 0; i < args.length; i++) {
        if (!['--config', '--source'].includes(args[i]) || !args[i + 1] || options[args[i]])
            fail(`unknown, duplicate or incomplete option: ${args[i]}`);
        options[args[i].slice(2)] = args[++i];
    }
    if (!options.config) fail('--config is required');
    if (options.source && !isAbsolute(options.source))
        fail('--source must be an explicit absolute path');
    if (mode === 'sync') await syncMode(options);
    else await checkMode(options);
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    main().catch((error) => {
        console.error(`review vendor: ${error.message}`);
        process.exitCode = 1;
    });
}

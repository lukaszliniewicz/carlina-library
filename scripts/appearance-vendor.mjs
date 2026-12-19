#!/usr/bin/env node
import { createHash } from 'node:crypto';
import { copyFile, lstat, mkdir, readFile, readdir, realpath, stat } from 'node:fs/promises';
import { dirname, isAbsolute, join, relative, resolve, sep } from 'node:path';
import { fileURLToPath } from 'node:url';

const CONTRACT = '1.0.0';
const FILES = ['bootstrap.js', 'provider.php', 'locale.php', 'tokens.css', 'boundary.ts'];

function fail(message) {
    throw new Error(message);
}

// Checks one path component. Ancestors above the caller's trusted root are
// deliberately not inspected: a linked /tmp or home directory is the
// environment, not something the vendored files control.
export async function assertNotSymlink(path, allowMissing = false) {
    try {
        if ((await lstat(path)).isSymbolicLink()) fail(`symlink path rejected: ${path}`);
    } catch (error) {
        if (error.code !== 'ENOENT' || !allowMissing) throw error;
    }
    return path;
}

// Walks only the components below root, which is both the security boundary
// and the reason a Windows drive or UNC root needs no special casing.
export async function noSymlinksBelow(root, path, allowMissing = false) {
    let cursor = resolve(root);
    for (const part of relative(cursor, path).split(sep).filter(Boolean)) {
        cursor = join(cursor, part);
        await assertNotSymlink(cursor, allowMissing);
    }
    return path;
}

export async function inside(root, value, allowMissing = false) {
    if (
        typeof value !== 'string' ||
        !value ||
        isAbsolute(value) ||
        value.split(/[\\/]/).includes('..')
    ) {
        fail(`invalid relative path: ${value}`);
    }
    const path = resolve(root, value);
    const rel = relative(root, path);
    if (!rel || rel === '..' || rel.startsWith(`..${sep}`) || isAbsolute(rel))
        fail(`path escapes config root: ${value}`);
    await noSymlinksBelow(root, path, allowMissing);
    if (!allowMissing) {
        const actual = await realpath(path);
        const realRoot = await realpath(root);
        const actualRel = relative(realRoot, actual);
        if (actualRel === '..' || actualRel.startsWith(`..${sep}`) || isAbsolute(actualRel))
            fail(`path escapes config root: ${value}`);
    }
    return path;
}

function validManifest(value) {
    if (
        !value ||
        typeof value !== 'object' ||
        Array.isArray(value) ||
        value.contract !== CONTRACT ||
        typeof value.sourceRevision !== 'string' ||
        !value.sourceRevision.trim()
    )
        fail('invalid appearance manifest contract/sourceRevision');
    if (
        !value.files ||
        typeof value.files !== 'object' ||
        Array.isArray(value.files) ||
        Object.keys(value.files).sort().join('\n') !== [...FILES].sort().join('\n')
    )
        fail('appearance manifest must list exactly five source files');
    for (const file of FILES)
        if (typeof value.files[file] !== 'string' || !/^[a-f0-9]{64}$/.test(value.files[file]))
            fail(`invalid sha256 for ${file}`);
    return value;
}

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

async function verifiedSource(dir) {
    await assertNotSymlink(dir);
    if (!(await stat(dir)).isDirectory()) fail(`not a source directory: ${dir}`);
    const manifestPath = join(dir, 'manifest.json');
    await assertNotSymlink(manifestPath);
    const manifestBytes = await readFile(manifestPath);
    let manifest;
    try {
        manifest = validManifest(JSON.parse(manifestBytes.toString('utf8')));
    } catch (error) {
        fail(`invalid ${manifestPath}: ${error.message}`);
    }
    const bytes = new Map();
    for (const file of FILES) {
        const path = join(dir, file);
        await assertNotSymlink(path);
        if (!(await stat(path)).isFile()) fail(`missing source file: ${path}`);
        const content = await readFile(path);
        const actual = createHash('sha256').update(content).digest('hex');
        if (actual !== manifest.files[file]) fail(`sha256 mismatch: ${path}`);
        bytes.set(file, content);
    }
    return { manifestBytes, bytes };
}

async function main() {
    const [mode, ...args] = process.argv.slice(2);
    if (mode !== 'check' && mode !== 'sync')
        fail('usage: vendor.mjs <check|sync> --config PATH [--source ABSOLUTE_PATH]');
    const options = {};
    for (let i = 0; i < args.length; i++) {
        if (!['--config', '--source'].includes(args[i]) || !args[i + 1] || options[args[i]])
            fail(`unknown, duplicate or incomplete option: ${args[i]}`);
        options[args[i].slice(2)] = args[++i];
    }
    if (!options.config) fail('--config is required');
    if (mode === 'sync' && !options.source) fail('sync requires explicit --source');
    if (options.source && !isAbsolute(options.source))
        fail('--source must be an explicit absolute path');
    const configPath = await assertNotSymlink(resolve(options.config));
    const root = dirname(configPath);
    const config = JSON.parse(await readFile(configPath, 'utf8'));
    if (
        config.version !== 1 ||
        typeof config.vendorDir !== 'string' ||
        !(config.boundary === null || typeof config.boundary === 'string')
    )
        fail('invalid appearance vendor config');
    const vendorDir = await inside(root, config.vendorDir, mode === 'sync');
    const boundary =
        config.boundary === null ? null : await inside(root, config.boundary, mode === 'sync');
    const source = options.source ? await verifiedSource(resolve(options.source)) : null;
    if (mode === 'sync') {
        for (const file of [...FILES, 'manifest.json'])
            await assertNotSymlink(join(vendorDir, file), true);
        if (boundary) await assertNotSymlink(boundary, true);
        await mkdir(vendorDir, { recursive: true });
        for (const file of FILES) await copyFile(join(options.source, file), join(vendorDir, file));
        await copyFile(join(options.source, 'manifest.json'), join(vendorDir, 'manifest.json'));
        if (boundary) {
            await mkdir(dirname(boundary), { recursive: true });
            await copyFile(join(options.source, 'boundary.ts'), boundary);
        }
    }
    const local = await verifiedSource(vendorDir);
    const extra = (await listFiles(vendorDir)).filter(
        (file) => file !== 'manifest.json' && !FILES.includes(file),
    );
    if (extra.length) fail(`extra files in the vendor copy: ${extra.join(', ')}`);
    if (boundary) {
        await assertNotSymlink(boundary);
        if (!(await readFile(boundary)).equals(local.bytes.get('boundary.ts')))
            fail(`boundary copy differs: ${boundary}`);
    }
    if (source) {
        if (!local.manifestBytes.equals(source.manifestBytes))
            fail('vendor manifest differs from canonical source');
        for (const file of FILES)
            if (!local.bytes.get(file).equals(source.bytes.get(file)))
                fail(`vendor file differs from canonical source: ${file}`);
    }
    console.log(`appearance vendor ${mode} ok: ${vendorDir}`);
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    main().catch((error) => {
        console.error(`appearance vendor: ${error.message}`);
        process.exitCode = 1;
    });
}

import { createHash } from 'node:crypto';
import { execFileSync } from 'node:child_process';
import { lstat, readFile, realpath } from 'node:fs/promises';
import path from 'node:path';
import { pathToFileURL } from 'node:url';

const POLICY_FILENAME = '.format-policy.json';
const PRETTIER_CONFIG_FILENAME = '.prettierrc.json';
const SHA256_PATTERN = /^[a-f0-9]{64}$/;

function ownKeysEqual(value, expectedKeys) {
    const keys = Object.keys(value).sort();
    return (
        keys.length === expectedKeys.length &&
        keys.every((key, index) => key === expectedKeys[index])
    );
}

function validateRelativePath(relativePath, label = 'path') {
    if (typeof relativePath !== 'string' || relativePath.length === 0) {
        throw new Error(`${label} must be a non-empty relative path`);
    }
    if (
        relativePath.includes('\0') ||
        path.posix.isAbsolute(relativePath) ||
        path.win32.isAbsolute(relativePath) ||
        path.win32.parse(relativePath).root !== ''
    ) {
        throw new Error(`${label} must stay inside the package root: ${relativePath}`);
    }

    const segments = relativePath.split('/');
    if (segments.some((segment) => segment === '' || segment === '.' || segment === '..')) {
        throw new Error(`${label} contains an unsafe path segment: ${relativePath}`);
    }
    return segments;
}

export function resolveFilePath(root, relativePath) {
    const segments = validateRelativePath(relativePath, 'Git path');
    const absoluteRoot = path.resolve(root);
    const absoluteFile = path.resolve(absoluteRoot, ...segments);
    const relativeFromRoot = path.relative(absoluteRoot, absoluteFile);

    if (
        relativeFromRoot === '' ||
        relativeFromRoot === '..' ||
        relativeFromRoot.startsWith(`..${path.sep}`) ||
        path.isAbsolute(relativeFromRoot)
    ) {
        throw new Error(`Git path escapes the package root: ${relativePath}`);
    }
    return absoluteFile;
}

export function validatePolicy(value) {
    if (value === null || typeof value !== 'object' || Array.isArray(value)) {
        throw new Error(`${POLICY_FILENAME} must contain a JSON object`);
    }
    if (!ownKeysEqual(value, ['baseline', 'paths', 'schemaVersion'])) {
        throw new Error(`${POLICY_FILENAME} must contain only schemaVersion, paths, and baseline`);
    }
    if (value.schemaVersion !== 1) {
        throw new Error(`${POLICY_FILENAME} schemaVersion must be 1`);
    }
    if (!Array.isArray(value.paths) || value.paths.length === 0) {
        throw new Error(
            `${POLICY_FILENAME} paths must be a non-empty array of Git pathspec strings`,
        );
    }
    for (const pathspec of value.paths) {
        if (typeof pathspec !== 'string' || pathspec.length === 0 || pathspec.includes('\0')) {
            throw new Error(`${POLICY_FILENAME} paths must contain non-empty Git pathspec strings`);
        }
    }
    if (
        value.baseline === null ||
        typeof value.baseline !== 'object' ||
        Array.isArray(value.baseline)
    ) {
        throw new Error(`${POLICY_FILENAME} baseline must map relative paths to SHA-256 hashes`);
    }

    const baseline = Object.create(null);
    for (const [relativePath, digest] of Object.entries(value.baseline)) {
        validateRelativePath(relativePath, 'Baseline path');
        if (typeof digest !== 'string' || !SHA256_PATTERN.test(digest)) {
            throw new Error(`Baseline hash for ${relativePath} must be a lowercase SHA-256 digest`);
        }
        baseline[relativePath] = digest;
    }

    return { schemaVersion: 1, paths: [...value.paths], baseline };
}

export function classifyFormatResult({ formatted, contentHash, baselineHash }) {
    if (formatted) return 'formatted';
    if (baselineHash !== undefined && contentHash === baselineHash) return 'legacy';
    return 'unformatted';
}

function errorMessage(error) {
    return error instanceof Error ? error.message : String(error);
}

function sha256(buffer) {
    return createHash('sha256').update(buffer).digest('hex');
}

function decodeGitPaths(output) {
    const paths = [];
    let start = 0;
    for (let end = 0; end < output.length; end += 1) {
        if (output[end] !== 0) continue;
        const entry = output.subarray(start, end);
        start = end + 1;
        if (entry.length === 0) continue;
        const decoded = entry.toString('utf8');
        if (!Buffer.from(decoded, 'utf8').equals(entry)) {
            throw new Error('git ls-files returned a path that is not valid UTF-8');
        }
        paths.push(decoded);
    }
    if (start < output.length) {
        throw new Error('git ls-files returned a path without a NUL terminator');
    }
    return [...new Set(paths)].sort();
}

function listRepositoryFiles(root, pathspecs) {
    let output;
    try {
        output = execFileSync(
            'git',
            ['ls-files', '--cached', '--others', '--exclude-standard', '-z', '--', ...pathspecs],
            { cwd: root, encoding: 'buffer', stdio: ['ignore', 'pipe', 'pipe'] },
        );
    } catch (error) {
        const stderr = Buffer.isBuffer(error?.stderr) ? error.stderr.toString('utf8').trim() : '';
        throw new Error(`git ls-files failed${stderr ? `: ${stderr}` : ''}`);
    }
    return decodeGitPaths(output);
}

async function readRegularFileWithoutSymlinks(root, relativePath) {
    const absoluteFile = resolveFilePath(root, relativePath);
    const segments = validateRelativePath(relativePath, 'Git path');
    let current = root;

    for (let index = 0; index < segments.length; index += 1) {
        current = path.join(current, segments[index]);
        let info;
        try {
            info = await lstat(current);
        } catch (error) {
            if (error?.code === 'ENOENT' || error?.code === 'ENOTDIR') return null;
            throw error;
        }
        if (info.isSymbolicLink()) {
            throw new Error(`refusing symlink in source path: ${relativePath}`);
        }
        if (index < segments.length - 1 && !info.isDirectory()) {
            throw new Error(`source path has a non-directory parent: ${relativePath}`);
        }
    }

    const finalInfo = await lstat(absoluteFile);
    if (!finalInfo.isFile()) {
        throw new Error(`source path is not a regular file: ${relativePath}`);
    }
    return readFile(absoluteFile);
}

async function readPolicy(root) {
    let source;
    try {
        source = await readFile(path.join(root, POLICY_FILENAME), 'utf8');
    } catch (error) {
        throw new Error(`cannot read ${POLICY_FILENAME}: ${errorMessage(error)}`);
    }

    let parsed;
    try {
        parsed = JSON.parse(source);
    } catch (error) {
        throw new Error(`cannot parse ${POLICY_FILENAME}: ${errorMessage(error)}`);
    }
    return validatePolicy(parsed);
}

async function validateRootPrettierConfig(root) {
    let source;
    try {
        source = await readFile(path.join(root, PRETTIER_CONFIG_FILENAME), 'utf8');
    } catch (error) {
        throw new Error(`cannot read ${PRETTIER_CONFIG_FILENAME}: ${errorMessage(error)}`);
    }

    let parsed;
    try {
        parsed = JSON.parse(source);
    } catch (error) {
        throw new Error(`cannot parse ${PRETTIER_CONFIG_FILENAME}: ${errorMessage(error)}`);
    }
    if (parsed === null || typeof parsed !== 'object' || Array.isArray(parsed)) {
        throw new Error(`${PRETTIER_CONFIG_FILENAME} must contain a JSON object`);
    }
}

export async function checkFormat({ cwd = process.cwd(), prettierApi } = {}) {
    const result = { checked: 0, legacy: 0, failures: 0, diagnostics: [] };
    let root;
    let policy;
    let prettier;
    let files;

    try {
        root = await realpath(cwd);
        policy = await readPolicy(root);
        await validateRootPrettierConfig(root);
        prettier = prettierApi ?? (await import('prettier'));
        if (
            typeof prettier.getFileInfo !== 'function' ||
            typeof prettier.resolveConfig !== 'function' ||
            typeof prettier.check !== 'function'
        ) {
            throw new Error('Prettier must expose getFileInfo, resolveConfig, and check');
        }
        files = listRepositoryFiles(root, policy.paths);
    } catch (error) {
        result.failures += 1;
        result.diagnostics.push(errorMessage(error));
        return result;
    }

    for (const relativePath of files) {
        try {
            const content = await readRegularFileWithoutSymlinks(root, relativePath);
            if (content === null) continue;

            const absoluteFile = resolveFilePath(root, relativePath);
            const fileInfo = await prettier.getFileInfo(absoluteFile);
            if (fileInfo.ignored || !fileInfo.inferredParser) continue;

            result.checked += 1;
            const options = await prettier.resolveConfig(absoluteFile);
            if (options !== null && (typeof options !== 'object' || Array.isArray(options))) {
                throw new Error('Prettier resolved a non-object configuration');
            }
            const formatted = await prettier.check(content.toString('utf8'), {
                ...(options ?? {}),
                filepath: absoluteFile,
            });
            if (typeof formatted !== 'boolean') {
                throw new Error('Prettier check returned a non-boolean result');
            }

            const status = classifyFormatResult({
                formatted,
                contentHash: sha256(content),
                baselineHash: policy.baseline[relativePath],
            });
            if (status === 'legacy') result.legacy += 1;
            if (status === 'unformatted') {
                result.failures += 1;
                result.diagnostics.push(`unformatted: ${relativePath}`);
            }
        } catch (error) {
            result.failures += 1;
            result.diagnostics.push(`${relativePath}: ${errorMessage(error)}`);
        }
    }

    if (result.checked === 0 && result.failures === 0) {
        result.failures++;
        result.diagnostics.push('format policy selected no supported files');
    }
    return result;
}

async function main() {
    const result = await checkFormat();
    console.log(
        `format gate: checked ${result.checked}, frozen legacy ${result.legacy}, failures ${result.failures}`,
    );
    for (const diagnostic of result.diagnostics) {
        console.error(`format gate: ${diagnostic}`);
    }
    if (result.failures > 0) process.exitCode = 1;
}

if (process.argv[1] && pathToFileURL(path.resolve(process.argv[1])).href === import.meta.url) {
    await main();
}

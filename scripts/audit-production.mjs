import { spawnSync } from 'node:child_process';
import { existsSync, readFileSync, readdirSync } from 'node:fs';
import { dirname, extname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const projectRoot = dirname(dirname(fileURLToPath(import.meta.url)));
const manifest = JSON.parse(readFileSync(join(projectRoot, 'package.json'), 'utf8'));
const allowedAdvisories = new Set(['https://github.com/advisories/GHSA-qwww-vcr4-c8h2']);
const forbiddenRscPatterns = [
    /\b(?:RSCStaticRouter|ServerRouter|createRequestHandler|unstable_RSC)\b/,
    /from\s+['"]@react-router\/(?:node|serve|dev)['"]/,
];

function readSourceTree(directory) {
    if (!existsSync(directory)) return '';

    return readdirSync(directory, { withFileTypes: true })
        .map((entry) => {
            const path = join(directory, entry.name);
            if (entry.isDirectory()) return readSourceTree(path);
            return ['.js', '.jsx', '.ts', '.tsx'].includes(extname(entry.name))
                ? readFileSync(path, 'utf8')
                : '';
        })
        .join('\n');
}

if (manifest.dependencies?.['react-router-dom'] !== '7.18.8') {
    throw new Error('react-router-dom must remain pinned to the reviewed 7.18.8 release.');
}

const source = readSourceTree(join(projectRoot, 'src'));
for (const pattern of forbiddenRscPatterns) {
    if (pattern.test(source)) {
        throw new Error(
            `The RSC-only audit exception is invalid because source matched ${pattern}.`,
        );
    }
}

const npmExecPath = process.env.npm_execpath;
if (!npmExecPath) {
    throw new Error(
        'Run this gate through `npm run audit:production` so the npm executable is known.',
    );
}

const audit = spawnSync(process.execPath, [npmExecPath, 'audit', '--omit=dev', '--json'], {
    cwd: projectRoot,
    encoding: 'utf8',
});

const stderr = typeof audit.stderr === 'string' ? audit.stderr.trim() : '';
const isObject = (value) => value !== null && typeof value === 'object' && !Array.isArray(value);
const withStderr = (message) => (stderr ? `${message}\n${stderr}` : message);
const describeOutput = () => {
    const parts = [];
    if (typeof audit.stdout === 'string' && audit.stdout.trim() !== '') {
        parts.push(audit.stdout.trim());
    }
    if (stderr) parts.push(stderr);
    return parts.join('\n') || 'empty output';
};

if (audit.error) {
    throw new Error(withStderr(`Unable to run npm audit: ${audit.error.message ?? audit.error}`));
}
if (audit.signal) {
    throw new Error(withStderr(`npm audit was terminated by signal ${audit.signal}.`));
}

let report;
try {
    report = JSON.parse(audit.stdout);
} catch {
    throw new Error(`Unable to parse npm audit output: ${describeOutput()}`);
}

if (!isObject(report)) {
    throw new Error(
        withStderr('npm audit did not return a genuine audit report: expected a JSON object.'),
    );
}

if (report.error !== undefined && report.error !== null) {
    const error = report.error;
    const detail = isObject(error)
        ? [error.code, error.summary ?? error.message ?? error.detail]
              .filter((part) => typeof part === 'string' && part.length > 0)
              .join(': ')
        : String(error);
    throw new Error(withStderr(`npm audit failed: ${detail || JSON.stringify(error)}`));
}

const hasAuditMetadata = report.auditReportVersion !== undefined || isObject(report.metadata);
const hasVulnerabilities = isObject(report.vulnerabilities);
if (!hasAuditMetadata && !hasVulnerabilities) {
    throw new Error(
        withStderr(
            'npm audit did not return a genuine audit report: missing auditReportVersion, metadata, and vulnerabilities.',
        ),
    );
}

const vulnerabilities = hasVulnerabilities ? report.vulnerabilities : {};
const allowedCache = new Map();

function isAllowed(name, seen = new Set()) {
    if (allowedCache.has(name)) return allowedCache.get(name);
    if (seen.has(name) || !vulnerabilities[name]) return false;

    seen.add(name);
    const result = vulnerabilities[name].via.every((cause) =>
        typeof cause === 'string' ? isAllowed(cause, seen) : allowedAdvisories.has(cause.url),
    );
    allowedCache.set(name, result);
    return result;
}

const unexpected = Object.keys(vulnerabilities).filter((name) => !isAllowed(name));
if (unexpected.length > 0) {
    throw new Error(`Unexpected production advisories: ${unexpected.join(', ')}`);
}

console.log(
    'Production dependency audit passed; the sole allowed advisory is RSC-only and this browser-only client contains no RSC/server APIs.',
);

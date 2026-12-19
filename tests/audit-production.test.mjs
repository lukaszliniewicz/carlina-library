import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const projectRoot = fileURLToPath(new URL('..', import.meta.url));
const scriptPath = join(projectRoot, 'scripts/audit-production.mjs');
const fixtureSource = `process.stdout.write(process.env.FL_AUDIT_TEST_STDOUT ?? '');
process.stderr.write(process.env.FL_AUDIT_TEST_STDERR ?? '');
process.exitCode = Number.parseInt(process.env.FL_AUDIT_TEST_STATUS ?? '0', 10);
`;

function runAudit({ stdout = '', stderr = '', status = 0 }) {
    const directory = mkdtempSync(join(tmpdir(), 'free-library-audit-production-'));
    const fixture = join(directory, 'fake-npm.mjs');
    writeFileSync(fixture, fixtureSource);

    try {
        return spawnSync(process.execPath, [scriptPath], {
            cwd: projectRoot,
            encoding: 'utf8',
            env: {
                ...process.env,
                npm_execpath: fixture,
                FL_AUDIT_TEST_STDOUT: stdout,
                FL_AUDIT_TEST_STDERR: stderr,
                FL_AUDIT_TEST_STATUS: String(status),
            },
        });
    } finally {
        rmSync(directory, { recursive: true, force: true });
    }
}

function genuineReport(vulnerabilities = {}) {
    return JSON.stringify({
        auditReportVersion: 2,
        vulnerabilities,
        metadata: {
            vulnerabilities: { info: 0, low: 0, moderate: 0, high: 0, critical: 0, total: 0 },
        },
    });
}

function allowedAdvisoryReport() {
    return genuineReport({
        'react-router-dom': {
            name: 'react-router-dom',
            severity: 'high',
            via: [
                {
                    source: 1,
                    name: 'react-router-dom',
                    dependency: 'react-router-dom',
                    title: 'RSC-only advisory',
                    url: 'https://github.com/advisories/GHSA-qwww-vcr4-c8h2',
                    severity: 'high',
                    range: '*',
                },
            ],
        },
    });
}

function unexpectedAdvisoryReport() {
    return genuineReport({
        'left-pad': {
            name: 'left-pad',
            severity: 'high',
            via: [
                {
                    source: 2,
                    name: 'left-pad',
                    dependency: 'left-pad',
                    title: 'Unexpected advisory',
                    url: 'https://github.com/advisories/GHSA-0000-0000-0000',
                    severity: 'high',
                    range: '*',
                },
            ],
        },
    });
}

test('accepts a genuine audit report with no vulnerabilities', () => {
    const result = runAudit({ stdout: genuineReport(), status: 0 });

    assert.equal(result.status, 0, result.stderr);
    assert.match(result.stdout, /Production dependency audit passed/);
});

test('accepts a non-zero exit only when a genuine report has the sole allowed advisory', () => {
    const result = runAudit({ stdout: allowedAdvisoryReport(), status: 1 });

    assert.equal(result.status, 0, result.stderr);
    assert.match(result.stdout, /Production dependency audit passed/);
});

test('rejects a genuine non-zero report with another advisory', () => {
    const result = runAudit({ stdout: unexpectedAdvisoryReport(), status: 1 });

    assert.notEqual(result.status, 0);
    assert.match(result.stderr, /Unexpected production advisories: left-pad/);
    assert.doesNotMatch(result.stdout, /Production dependency audit passed/);
});

test('fails when npm audit returns an error report with a non-zero exit', () => {
    const result = runAudit({
        stdout: JSON.stringify({
            error: { code: 'E404', summary: 'Registry unreachable for the audit endpoint' },
        }),
        status: 1,
    });

    assert.notEqual(result.status, 0);
    assert.match(result.stderr, /E404/);
    assert.match(result.stderr, /Registry unreachable/);
    assert.doesNotMatch(result.stdout, /Production dependency audit passed/);
});

test('fails when an error report accompanies a vulnerabilities object', () => {
    const result = runAudit({
        stdout: JSON.stringify({
            error: { code: 'ENOLOCK', summary: 'No package-lock.json found' },
            vulnerabilities: {},
        }),
        status: 1,
    });

    assert.notEqual(result.status, 0);
    assert.match(result.stderr, /ENOLOCK/);
    assert.doesNotMatch(result.stdout, /Production dependency audit passed/);
});

test('rejects an object that is not a genuine audit report', () => {
    const result = runAudit({ stdout: '{}', status: 0 });

    assert.notEqual(result.status, 0);
    assert.match(result.stderr, /genuine audit report/i);
    assert.doesNotMatch(result.stdout, /Production dependency audit passed/);
});

test('surfaces stderr when npm audit emits non-JSON output', () => {
    const result = runAudit({
        stdout: '',
        stderr: 'npm error code ECONNREFUSED\nnpm error network request failed\n',
        status: 1,
    });

    assert.notEqual(result.status, 0);
    assert.match(result.stderr, /ECONNREFUSED/);
    assert.doesNotMatch(result.stdout, /Production dependency audit passed/);
});

test('accepts a report with only a vulnerabilities object', () => {
    const result = runAudit({
        stdout: JSON.stringify({ vulnerabilities: {} }),
        status: 0,
    });

    assert.equal(result.status, 0, result.stderr);
    assert.match(result.stdout, /Production dependency audit passed/);
});

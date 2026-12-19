import assert from 'node:assert/strict';
import test from 'node:test';

import { classifyFormatResult, resolveFilePath, validatePolicy } from './check-format.mjs';

const oldHash = 'a'.repeat(64);
const changedHash = 'b'.repeat(64);

test('an unchanged unformatted baseline entry is allowed as frozen legacy', () => {
    assert.equal(
        classifyFormatResult({
            formatted: false,
            contentHash: oldHash,
            baselineHash: oldHash,
        }),
        'legacy',
    );
});

test('a changed unformatted file fails even when the same path has a baseline', () => {
    assert.equal(
        classifyFormatResult({
            formatted: false,
            contentHash: changedHash,
            baselineHash: oldHash,
        }),
        'unformatted',
    );
});

test('a new unformatted file without a baseline fails', () => {
    assert.equal(
        classifyFormatResult({ formatted: false, contentHash: changedHash }),
        'unformatted',
    );
});

test('a formatted file passes regardless of its prior baseline', () => {
    assert.equal(
        classifyFormatResult({
            formatted: true,
            contentHash: changedHash,
            baselineHash: oldHash,
        }),
        'formatted',
    );
});

test('policy validation accepts the versioned path and digest mapping', () => {
    const policy = validatePolicy({
        schemaVersion: 1,
        paths: ['src/**/*.js'],
        baseline: { 'src/legacy.js': oldHash },
    });

    assert.equal(policy.schemaVersion, 1);
    assert.deepEqual(policy.paths, ['src/**/*.js']);
    assert.equal(policy.baseline['src/legacy.js'], oldHash);
});

test('policy validation rejects malformed baseline digests', () => {
    assert.throws(
        () =>
            validatePolicy({
                schemaVersion: 1,
                paths: ['src/**/*.js'],
                baseline: { 'src/legacy.js': 'not-a-sha256' },
            }),
        /lowercase SHA-256 digest/,
    );
});

test('path resolution rejects traversal and absolute paths', () => {
    assert.throws(() => resolveFilePath('/repo', '../outside.js'), /unsafe path segment/);
    assert.throws(() => resolveFilePath('/repo', '/outside.js'), /stay inside the package root/);
    assert.throws(() => resolveFilePath('/repo', 'C:\\outside.js'), /stay inside the package root/);
});

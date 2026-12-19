import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import {
    buildPhpcsBaseline,
    comparePhpcsBaseline,
    summarizePhpcsResults,
} from '../scripts/check-phpcs-baseline.mjs';

const root = fileURLToPath(new URL('../', import.meta.url));
const script = fileURLToPath(new URL('../scripts/check-phpcs-baseline.mjs', import.meta.url));
const inventory = fileURLToPath(
    new URL('../docs/inventory/phpcs-security-baseline.v1.json', import.meta.url),
);

const reportFrom = (files, totals = undefined) => ({
    totals: totals ?? {
        errors: files.reduce((total, file) => total + file.errors, 0),
        warnings: files.reduce((total, file) => total + file.warnings, 0),
        fixable: 0,
    },
    files: Object.fromEntries(
        files.map(({ path, errors, warnings, messages }) => [path, { errors, warnings, messages }]),
    ),
});

const errorMessage = (source, line = 1) => ({
    message: 'private diagnostic text must not survive',
    source,
    type: 'ERROR',
    severity: 5,
    fixable: false,
    line,
    column: 12,
});

const warningMessage = (source, line = 1) => ({
    message: 'private warning text must not survive',
    source,
    type: 'WARNING',
    severity: 5,
    fixable: false,
    line,
    column: 12,
});

const baselineFrom = (report) => buildPhpcsBaseline(summarizePhpcsResults(report, root));

test('summarization is deterministic and retains only sorted count data', () => {
    const report = reportFrom([
        {
            path: 'free-library/includes/z.php',
            errors: 1,
            warnings: 1,
            messages: [
                warningMessage('WordPress.Security.ZRule', 20),
                errorMessage('WordPress.DB.ARule', 4),
            ],
        },
        {
            path: `${root}/free-library/includes/a.php`,
            errors: 0,
            warnings: 2,
            messages: [
                warningMessage('WordPress.Security.ARule', 6),
                warningMessage('WordPress.Security.ARule', 7),
            ],
        },
    ]);
    const summary = summarizePhpcsResults(report, root);
    assert.deepEqual(summary, {
        errors: 1,
        warnings: 3,
        sources: [
            { source: 'WordPress.DB.ARule', errors: 1, warnings: 0 },
            { source: 'WordPress.Security.ARule', errors: 0, warnings: 2 },
            { source: 'WordPress.Security.ZRule', errors: 0, warnings: 1 },
        ],
        files: [
            {
                path: 'free-library/includes/a.php',
                errors: 0,
                warnings: 2,
                sources: [{ source: 'WordPress.Security.ARule', errors: 0, warnings: 2 }],
            },
            {
                path: 'free-library/includes/z.php',
                errors: 1,
                warnings: 1,
                sources: [
                    { source: 'WordPress.DB.ARule', errors: 1, warnings: 0 },
                    { source: 'WordPress.Security.ZRule', errors: 0, warnings: 1 },
                ],
            },
        ],
    });
    const serialized = JSON.stringify(summary);
    assert.doesNotMatch(
        serialized,
        /private diagnostic|private warning|fixable|severity|line|column|absolute/,
    );
});

test('malformed and inconsistent PHPCS reports are rejected', () => {
    assert.throws(() => summarizePhpcsResults(null, root), /must be an object/);
    assert.throws(
        () =>
            summarizePhpcsResults(
                reportFrom(
                    [
                        {
                            path: 'free-library/includes/a.php',
                            errors: 1,
                            warnings: 0,
                            messages: [],
                        },
                    ],
                    { errors: 1, warnings: 0, fixable: 0 },
                ),
                root,
            ),
        /counts did not match its messages/,
    );
    assert.throws(
        () =>
            summarizePhpcsResults(
                reportFrom(
                    [
                        {
                            path: 'free-library/includes/a.php',
                            errors: 0,
                            warnings: 1,
                            messages: [
                                {
                                    message: 'invalid type',
                                    source: 'rule',
                                    severity: 5,
                                    fixable: false,
                                    type: 'NOTICE',
                                    line: 1,
                                    column: 1,
                                },
                            ],
                        },
                    ],
                    { errors: 0, warnings: 1, fixable: 0 },
                ),
                root,
            ),
        /invalid type/,
    );
    assert.throws(
        () =>
            summarizePhpcsResults(
                reportFrom(
                    [
                        {
                            path: 'free-library/includes/a.php',
                            errors: 0,
                            warnings: 1,
                            messages: [warningMessage('rule')],
                        },
                    ],
                    { errors: 1, warnings: 1, fixable: 0 },
                ),
                root,
            ),
        /totals did not match/,
    );
});

test('outside-root and non-POSIX paths are rejected', () => {
    const outside = reportFrom([
        {
            path: '../outside.php',
            errors: 1,
            warnings: 0,
            messages: [errorMessage('rule')],
        },
    ]);
    assert.throws(() => summarizePhpcsResults(outside, root), /outside the project root/);
    const absoluteOutside = reportFrom([
        {
            path: '/tmp/private.php',
            errors: 1,
            warnings: 0,
            messages: [errorMessage('rule')],
        },
    ]);
    assert.throws(() => summarizePhpcsResults(absoluteOutside, root), /outside the project root/);
    const windowsPath = reportFrom([
        {
            path: 'free-library\\includes\\private.php',
            errors: 1,
            warnings: 0,
            messages: [errorMessage('rule')],
        },
    ]);
    assert.throws(() => summarizePhpcsResults(windowsPath, root), /non-POSIX/);
});

test('increases, new rules, and new files are rejected', () => {
    const original = reportFrom([
        {
            path: 'free-library/includes/existing.php',
            errors: 0,
            warnings: 1,
            messages: [warningMessage('WordPress.Security.OldRule')],
        },
    ]);
    const current = reportFrom([
        {
            path: 'free-library/includes/existing.php',
            errors: 1,
            warnings: 1,
            messages: [
                warningMessage('WordPress.Security.OldRule'),
                errorMessage('WordPress.Security.NewRule'),
            ],
        },
        {
            path: 'free-library/includes/new.php',
            errors: 0,
            warnings: 1,
            messages: [warningMessage('WordPress.Security.NewRule')],
        },
    ]);
    const mismatches = comparePhpcsBaseline(
        summarizePhpcsResults(current, root),
        baselineFrom(original),
    );
    assert.ok(
        mismatches.some((mismatch) => /source WordPress\.Security\.NewRule is new/.test(mismatch)),
    );
    assert.ok(
        mismatches.some((mismatch) =>
            /file free-library\/includes\/new\.php is new/.test(mismatch),
        ),
    );
    assert.ok(mismatches.some((mismatch) => /overall errors changed/.test(mismatch)));
});

test('decreases and stale metadata require an intentional write', () => {
    const original = reportFrom([
        {
            path: 'free-library/includes/existing.php',
            errors: 0,
            warnings: 2,
            messages: [
                warningMessage('WordPress.Security.OldRule'),
                warningMessage('WordPress.Security.OldRule'),
            ],
        },
    ]);
    const reduced = reportFrom([
        {
            path: 'free-library/includes/existing.php',
            errors: 0,
            warnings: 1,
            messages: [warningMessage('WordPress.Security.OldRule')],
        },
    ]);
    const stale = { ...baselineFrom(original), as_of: '2026-08-19' };
    const mismatches = comparePhpcsBaseline(summarizePhpcsResults(reduced, root), stale);
    assert.ok(mismatches.some((mismatch) => /baseline as_of is stale/.test(mismatch)));
    assert.ok(mismatches.some((mismatch) => /warnings changed/.test(mismatch)));
});

test('malformed baselines fail closed with bounded, non-leaking mismatches', () => {
    const report = reportFrom([
        {
            path: 'free-library/includes/a.php',
            errors: 1,
            warnings: 1,
            messages: [
                errorMessage('WordPress.DB.Rule'),
                warningMessage('WordPress.Security.Rule'),
            ],
        },
        {
            path: 'free-library/includes/b.php',
            errors: 0,
            warnings: 1,
            messages: [warningMessage('WordPress.Security.Rule')],
        },
    ]);
    const summary = summarizePhpcsResults(report, root);
    const baseline = baselineFrom(report);
    const malformed = [
        [
            'non-string source',
            () => ({
                ...structuredClone(baseline),
                sources: [{ ...baseline.sources[0], source: 42 }, baseline.sources[1]],
            }),
        ],
        [
            'duplicate global source',
            () => ({
                ...structuredClone(baseline),
                sources: [baseline.sources[0], baseline.sources[0], baseline.sources[1]],
            }),
        ],
        [
            'duplicate file path',
            () => ({
                ...structuredClone(baseline),
                files: [baseline.files[0], baseline.files[0], baseline.files[1]],
            }),
        ],
        [
            'duplicate nested source',
            () => ({
                ...structuredClone(baseline),
                files: [
                    {
                        ...baseline.files[0],
                        sources: [baseline.files[0].sources[0], baseline.files[0].sources[0]],
                    },
                    baseline.files[1],
                ],
            }),
        ],
        [
            'unsorted sources',
            () => ({
                ...structuredClone(baseline),
                sources: [...baseline.sources].reverse(),
            }),
        ],
        [
            'unsorted files',
            () => ({
                ...structuredClone(baseline),
                files: [...baseline.files].reverse(),
            }),
        ],
        [
            'extra field',
            () => ({
                ...structuredClone(baseline),
                private_message: 'must not be accepted',
            }),
        ],
        [
            'non-string path',
            () => ({
                ...structuredClone(baseline),
                files: [{ ...baseline.files[0], path: 7 }, baseline.files[1]],
            }),
        ],
        [
            'absolute path',
            () => ({
                ...structuredClone(baseline),
                files: [{ ...baseline.files[0], path: '/secret/private.php' }, baseline.files[1]],
            }),
        ],
        ['missing sources array', () => ({ ...structuredClone(baseline), sources: {} })],
        [
            'nested/source reconciliation',
            () => ({
                ...structuredClone(baseline),
                files: [
                    {
                        ...baseline.files[0],
                        sources: [
                            { ...baseline.files[0].sources[0], errors: 0 },
                            baseline.files[0].sources[1],
                        ],
                    },
                    baseline.files[1],
                ],
            }),
        ],
        [
            'file/overall reconciliation',
            () => ({
                ...structuredClone(baseline),
                files: [{ ...baseline.files[0], errors: 2 }, baseline.files[1]],
            }),
        ],
        ['source/overall reconciliation', () => ({ ...structuredClone(baseline), errors: 9 })],
    ];
    for (const [label, makeMalformed] of malformed) {
        const mismatches = comparePhpcsBaseline(summary, makeMalformed());
        assert.deepEqual(mismatches, ['baseline schema is invalid'], label);
    }
    const leaked = comparePhpcsBaseline(summary, malformed[8][1]());
    assert.doesNotMatch(leaked.join(';'), /secret|private/);
});

test('an exact baseline manifest passes', () => {
    const report = reportFrom([
        {
            path: 'free-library/includes/existing.php',
            errors: 1,
            warnings: 1,
            messages: [
                errorMessage('WordPress.DB.Rule'),
                warningMessage('WordPress.Security.Rule'),
            ],
        },
    ]);
    assert.deepEqual(
        comparePhpcsBaseline(summarizePhpcsResults(report, root), baselineFrom(report)),
        [],
    );
});

test('the runner uses the installed PHPCS executable without shell or npx', async () => {
    const source = await readFile(script, 'utf8');
    assert.match(source, /spawnSync\(phpcsPath, args/);
    assert.match(source, /tools\/phpcs\/vendor\/bin\/phpcs/);
    assert.match(
        source,
        /--standard=tools\/phpcs\/free-library-security\.xml.*--report=json.*--basepath=\./s,
    );
    assert.doesNotMatch(source, /shell\s*:\s*true|npx|exec\(/);
});

test('the checked-in inventory contains only the privacy-safe baseline shape', async () => {
    const baseline = JSON.parse(await readFile(inventory, 'utf8'));
    assert.ok(Number.isSafeInteger(baseline.errors) && baseline.errors >= 0);
    assert.equal(baseline.warnings, 0);
    assert.equal(
        baseline.errors,
        baseline.sources.reduce((total, source) => total + source.errors, 0),
    );
    assert.equal(
        baseline.errors,
        baseline.files.reduce((total, file) => total + file.errors, 0),
    );
    assert.doesNotMatch(JSON.stringify(baseline), /message|fixable|severity|line|column/);
    for (const file of baseline.files) {
        assert.match(file.path, /^[^/].*\.php$/);
        assert.doesNotMatch(file.path, /\\|\.\.\//);
    }
});

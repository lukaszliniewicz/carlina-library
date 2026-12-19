import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import {
    buildEslintBaseline,
    compareEslintBaseline,
    summarizeEslintResults,
} from '../scripts/check-eslint-baseline.mjs';

const root = fileURLToPath(new URL('../', import.meta.url));
const script = fileURLToPath(new URL('../scripts/check-eslint-baseline.mjs', import.meta.url));

const baselineFrom = (results) => buildEslintBaseline(summarizeEslintResults(results, root));

test('summarization is deterministic and retains only sorted count data', () => {
    const results = [
        {
            filePath: `${root}/src/z.tsx`,
            messages: [
                {
                    severity: 1,
                    ruleId: 'z-rule',
                    message: 'private source text must not survive',
                    source: 'const privateSource = true;',
                },
                {
                    severity: 2,
                    ruleId: 'a-rule',
                    message: 'another private message',
                },
            ],
        },
        {
            filePath: `${root}/src/a.tsx`,
            messages: [
                { severity: 1, ruleId: 'a-rule', message: 'warning' },
                { severity: 1, ruleId: 'a-rule', message: 'warning' },
            ],
        },
    ];
    const summary = summarizeEslintResults(results, root);
    assert.deepEqual(summary, {
        errors: 1,
        warnings: 3,
        rules: [
            { rule: 'a-rule', errors: 1, warnings: 2 },
            { rule: 'z-rule', errors: 0, warnings: 1 },
        ],
        files: [
            {
                path: 'src/a.tsx',
                errors: 0,
                warnings: 2,
                rules: [{ rule: 'a-rule', errors: 0, warnings: 2 }],
            },
            {
                path: 'src/z.tsx',
                errors: 1,
                warnings: 1,
                rules: [
                    { rule: 'a-rule', errors: 1, warnings: 0 },
                    { rule: 'z-rule', errors: 0, warnings: 1 },
                ],
            },
        ],
    });
    const serialized = JSON.stringify(summary);
    assert.doesNotMatch(serialized, /private source text|privateSource|another private/);
});

test('errors are represented and cannot be hidden by a baseline', () => {
    const summary = summarizeEslintResults([
        {
            filePath: `${root}/src/error.tsx`,
            messages: [{ severity: 2, ruleId: 'parse-error', message: 'source' }],
        },
    ]);
    const baseline = baselineFrom([]);
    const mismatches = compareEslintBaseline(summary, baseline);
    assert.equal(summary.errors, 1);
    assert.ok(mismatches.some((mismatch) => /errors are never budgeted/.test(mismatch)));
    assert.ok(mismatches.some((mismatch) => /overall errors/.test(mismatch)));
    const tampered = { ...baseline, errors: 1 };
    assert.ok(
        compareEslintBaseline(summary, tampered).some((mismatch) =>
            /errors are never budgeted/.test(mismatch),
        ),
    );
    const countOnlyError = summarizeEslintResults([
        {
            filePath: `${root}/src/count-only.tsx`,
            messages: [],
            errorCount: 1,
            warningCount: 0,
        },
    ]);
    assert.equal(countOnlyError.errors, 1);
    assert.throws(
        () =>
            summarizeEslintResults([
                {
                    filePath: `${root}/src/inconsistent.tsx`,
                    messages: [{ severity: 1, ruleId: 'rule' }],
                    errorCount: 1,
                    warningCount: 0,
                },
            ]),
        /ESLint file counts did not match/,
    );
});

test('new files, new rules, and increased counts are rejected', () => {
    const baseline = baselineFrom([
        {
            filePath: `${root}/src/existing.tsx`,
            messages: [{ severity: 1, ruleId: 'old-rule' }],
        },
    ]);
    const current = summarizeEslintResults([
        {
            filePath: `${root}/src/existing.tsx`,
            messages: [
                { severity: 1, ruleId: 'old-rule' },
                { severity: 1, ruleId: 'new-rule' },
            ],
        },
        {
            filePath: `${root}/src/new.tsx`,
            messages: [{ severity: 1, ruleId: 'new-rule' }],
        },
    ]);
    const mismatches = compareEslintBaseline(current, baseline);
    assert.ok(mismatches.some((mismatch) => /rule new-rule is new/.test(mismatch)));
    assert.ok(mismatches.some((mismatch) => /file src\/new\.tsx is new/.test(mismatch)));
    assert.ok(mismatches.some((mismatch) => /warnings changed/.test(mismatch)));
});

test('decreases and stale metadata require an intentional write', () => {
    const baseline = baselineFrom([
        {
            filePath: `${root}/src/existing.tsx`,
            messages: [
                { severity: 1, ruleId: 'old-rule' },
                { severity: 1, ruleId: 'old-rule' },
            ],
        },
    ]);
    const reduced = summarizeEslintResults([
        {
            filePath: `${root}/src/existing.tsx`,
            messages: [{ severity: 1, ruleId: 'old-rule' }],
        },
    ]);
    const stale = { ...baseline, as_of: '2026-08-19' };
    const mismatches = compareEslintBaseline(reduced, stale);
    assert.ok(mismatches.some((mismatch) => /baseline as_of is stale/.test(mismatch)));
    assert.ok(mismatches.some((mismatch) => /warnings changed/.test(mismatch)));
    assert.ok(mismatches.some((mismatch) => /missing\/decreased/.test(mismatch)) === false);
});

test('an exact baseline manifest passes', () => {
    const results = [
        {
            filePath: `${root}/src/existing.tsx`,
            messages: [{ severity: 1, ruleId: 'old-rule' }],
        },
    ];
    const summary = summarizeEslintResults(results);
    assert.deepEqual(compareEslintBaseline(summary, baselineFrom(results)), []);
});

test('the runner uses the installed wp-scripts executable without shell interpolation', async () => {
    const source = await readFile(script, 'utf8');
    assert.match(source, /spawnSync\(\s*process\.execPath/);
    assert.match(source, /@wordpress\/scripts\/bin\/wp-scripts\.js/);
    assert.match(
        source,
        /["']lint-js["'],\s*["']src["'],\s*["']--format["'],\s*["']json["'],\s*["']--no-cache["']/,
    );
    assert.doesNotMatch(source, /exec\(|shell:\s*true|npx/);
    const packageJson = JSON.parse(
        await readFile(new URL('../package.json', import.meta.url), 'utf8'),
    );
    assert.equal(packageJson.scripts.lint, 'node scripts/check-eslint-baseline.mjs --check');
    assert.ok(packageJson.scripts.quality.split(' && ').includes('npm run lint'));
});

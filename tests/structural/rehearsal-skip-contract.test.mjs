/* eslint-disable prettier/prettier -- The repository Prettier config uses four spaces; the inherited default expects tabs. */
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../..', import.meta.url));
const helper = join(root, 'tests/integration/lib-rehearsal-skip.sh');

function run(families, allow = '') {
    const script = [
        'set -u',
        `source ${JSON.stringify(helper)}`,
        `families=(${families.map((family) => JSON.stringify(family)).join(' ')})`,
        'for family in "${families[@]}"; do rehearsal_skip_warn "$family" "test reason"; done',
        'rehearsal_skip_exit "${families[@]}"',
    ].join('\n');
    const result = spawnSync('bash', ['-c', script], {
        env: { ...process.env, FL_REHEARSAL_ALLOW_SKIP: allow },
        encoding: 'utf8',
    });
    return { status: result.status, stderr: result.stderr };
}

test('no skipped family exits zero without a warning', () => {
    assert.deepEqual(run([]), { status: 0, stderr: '' });
});

test('an unallowed skip warns and fails', () => {
    const result = run(['translation-run']);
    assert.equal(result.status, 1);
    assert.match(result.stderr, /^WARNING: skipped translation-run/m);
    assert.match(result.stderr, /ERROR: skipped translation-run/);
});

test('a skip is allowed only by its exact loud name', () => {
    assert.equal(run(['translation-run'], 'translation-run').status, 0);
    assert.equal(run(['translation-run'], 'lms-subtitle-race').status, 1);
    assert.equal(run(['translation-run'], 'translation-run,lms-subtitle-race').status, 0);
});

test('fixture family names are announced under their loud name', () => {
    const allowed = run(['lms_subtitle_revision'], 'lms-subtitle-race');
    assert.equal(allowed.status, 0);
    assert.match(allowed.stderr, /^WARNING: skipped lms-subtitle-race/m);
    assert.equal(run(['lms_subtitle_revision'], 'lms_subtitle_revision').status, 1);
});

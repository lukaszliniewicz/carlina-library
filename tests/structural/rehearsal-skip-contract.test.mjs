/* eslint-disable prettier/prettier -- The repository Prettier config uses four spaces; the inherited default expects tabs. */
import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdtempSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('../..', import.meta.url));
const helper = join(root, 'tests/integration/lib-rehearsal-skip.sh');

function runScript(script, env = {}) {
    return spawnSync('bash', ['-c', script], {
        env: { ...process.env, ...env },
        encoding: 'utf8',
    });
}

function run(families, allow = '') {
    const script = [
        'set -u',
        `source ${JSON.stringify(helper)}`,
        `families=(${families.map((family) => JSON.stringify(family)).join(' ')})`,
        'for family in "${families[@]}"; do rehearsal_skip_warn "$family" "test reason"; done',
        'rehearsal_skip_exit "${families[@]}"',
    ].join('\n');
    const result = runScript(script, { FL_REHEARSAL_ALLOW_SKIP: allow });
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

test('the scenario directory defaults to the repository tests/integration', () => {
    const result = runScript(
        `source ${JSON.stringify(helper)}; rehearsal_scenario_path network-example.php`,
        { FL_REHEARSAL_SCENARIO_DIR: '' },
    );
    assert.equal(result.status, 0);
    assert.equal(result.stdout.trim(), join(root, 'tests/integration/network-example.php'));
});

test('a relative scenario directory resolves against the Library root', () => {
    const result = runScript(
        `source ${JSON.stringify(helper)}; rehearsal_scenario_path network-example.php`,
        { FL_REHEARSAL_SCENARIO_DIR: 'private/scenarios' },
    );
    assert.equal(result.status, 0);
    assert.equal(result.stdout.trim(), join(root, 'private/scenarios/network-example.php'));
});

test('an absolute scenario directory is used as it is', () => {
    const absolute = join(root, 'absolute-scenarios');
    const result = runScript(
        `source ${JSON.stringify(helper)}; rehearsal_scenario_path network-example.php`,
        { FL_REHEARSAL_SCENARIO_DIR: absolute },
    );
    assert.equal(result.status, 0);
    assert.equal(result.stdout.trim(), join(absolute, 'network-example.php'));
});

test('a scenario is found through FL_REHEARSAL_SCENARIO_DIR only when present', () => {
    const scenarioDir = mkdtempSync(join(tmpdir(), 'fl-scenario-'));
    try {
        const env = { FL_REHEARSAL_SCENARIO_DIR: scenarioDir };
        writeFileSync(join(scenarioDir, 'network-example.php'), '<?php\n');
        assert.equal(
            runScript(
                `source ${JSON.stringify(helper)}; rehearsal_scenarios_available network-example.php`,
                env,
            ).status,
            0,
        );
        assert.equal(
            runScript(
                `source ${JSON.stringify(helper)}; rehearsal_scenarios_available network-missing.php`,
                env,
            ).status,
            1,
        );
    } finally {
        rmSync(scenarioDir, { recursive: true, force: true });
    }
});

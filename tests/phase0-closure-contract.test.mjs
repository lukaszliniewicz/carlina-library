import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import { join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

const root = fileURLToPath(new URL('..', import.meta.url));
const read = (path) => readFile(join(root, path), 'utf8');

const [manifestText, plan, adrIndex, adr, closure, readinessText, packageText] = await Promise.all([
    read('docs/inventory/phase0-closure.v1.json'),
    read('IMPLEMENTATION_PLAN.md'),
    read('docs/adr/README.md'),
    read('docs/adr/0007-source-storage-delivery-boundaries.md'),
    read('docs/PHASE0_CLOSURE.md'),
    read('docs/inventory/open-source-readiness.v1.json'),
    read('package.json'),
]);

const manifest = JSON.parse(manifestText);
const readiness = JSON.parse(readinessText);
const packageJson = JSON.parse(packageText);

test('Phase 0 closure manifest exactly covers every work item and exit gate', () => {
    assert.equal(manifest.schema_version, 1);
    assert.equal(manifest.state, 'complete_locally_not_deployed');
    assert.deepEqual(
        manifest.work_items,
        Array.from({ length: 10 }, (_, index) => ({
            id: `P0-${String(index + 1).padStart(2, '0')}`,
            state: 'complete',
        })),
    );
    assert.deepEqual(
        manifest.exit_gate.map(({ id }) => id),
        [
            'iarf_compatibility_matrix',
            'neutral_optional_integrations_absent',
            'accepted_ownership_and_authorization_semantics',
            'protected_route_observability',
            'public_release_blockers_known',
            'static_analysis_debt_ratcheted',
        ],
    );
    assert.ok(manifest.exit_gate.every(({ state }) => state.startsWith('satisfied')));
});

test('the active plan records Phase 0 as done and links its closure record', () => {
    assert.match(plan, /\| 0\. Semantics and compatibility harness\s+\| Done\s+\|/);
    assert.match(plan, /docs\/PHASE0_CLOSURE\.md/);
    assert.match(closure, /Phase 0 established a safe baseline/);
    assert.match(closure, /not deployed/i);
});

test('the accepted source, blob, and delivery boundary remains explicit and inert', () => {
    assert.match(adrIndex, /0007-source-storage-delivery-boundaries\.md/);
    assert.match(adr, /### Catalogue source/);
    assert.match(adr, /### Managed blob store/);
    assert.match(adr, /### Delivery service/);
    assert.match(adr, /adds no runtime class, route, option, table, job, role, capability/);
    assert.match(adr, /not by scanning or mutating its raw data directory/);
});

test('Phase 0 closure stays local evidence while the readiness decisions are closed', () => {
    assert.equal(readiness.release_ready, true);
    assert.deepEqual(
        readiness.blockers.map(({ id, state }) => ({ id, state })),
        [
            { id: 'RIGHTS-001', state: 'closed' },
            { id: 'NOTICE-002', state: 'closed' },
            { id: 'DOCS-004', state: 'closed' },
            { id: 'GOV-005', state: 'closed' },
            { id: 'RELEASE-006', state: 'closed' },
        ],
    );
    assert.ok(readiness.blockers.find(({ id }) => id === 'DOCS-004').closure_evidence.length > 20);
    assert.deepEqual(
        manifest.carried_constraints.map(({ id }) => id),
        [
            'remote_retained_artifact',
            'production_derived_fixture',
            'public_release_decisions',
            'production_lms_migration',
        ],
    );
    assert.match(closure, /Owned LMS\s+projections remain fail closed/);
});

test('the closure contract is part of the normal Node aggregate', () => {
    assert.equal(
        packageJson.scripts['test:phase0-closure'],
        'node --test tests/phase0-closure-contract.test.mjs',
    );
    assert.match(packageJson.scripts['test:node-contracts'], /npm run test:phase0-closure/);
});

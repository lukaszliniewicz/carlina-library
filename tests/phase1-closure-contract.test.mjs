import assert from 'node:assert/strict';
import { execFileSync } from 'node:child_process';
import { access, readFile } from 'node:fs/promises';
import { join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { readOperationsFile } from './lib-public-tree.mjs';

const root = fileURLToPath(new URL('..', import.meta.url));
const read = (path) => readFile(join(root, path), 'utf8');

const [manifestText, plan, ledger, closure, readinessText, packageText, restApiSource, mcpSource] =
    await Promise.all([
        read('docs/inventory/phase1-closure.v1.json'),
        read('IMPLEMENTATION_PLAN.md'),
        readOperationsFile('IMPLEMENTATION_LEDGER.md', root),
        read('docs/PHASE1_CLOSURE.md'),
        read('docs/inventory/open-source-readiness.v1.json'),
        read('package.json'),
        read('free-library/includes/class-free-library-rest-api.php'),
        read('free-library/includes/class-free-library-mcp-server.php'),
    ]);

const manifest = JSON.parse(manifestText);
const readiness = JSON.parse(readinessText);
const packageJson = JSON.parse(packageText);

test('Phase 1 closure exactly covers its work items and exit gate', () => {
    assert.equal(manifest.schema_version, 1);
    assert.equal(manifest.state, 'complete_locally_not_deployed');
    assert.deepEqual(
        manifest.work_items,
        Array.from({ length: 8 }, (_, index) => ({
            id: `P1-${String(index + 1).padStart(2, '0')}`,
            state: 'complete',
        })),
    );
    assert.deepEqual(
        manifest.exit_gate.map(({ id }) => id),
        [
            'one_artifact_neutral_and_iarf_gateway_matrix',
            'wordpress_user_ownership_preserved',
            'identity_creator_and_permissions_separated',
            'canonical_public_and_protected_delivery_policy',
            'optional_authorities_fail_closed_and_adapter_owned',
            'additive_existing_install_upgrade',
        ],
    );
    assert.ok(manifest.exit_gate.every(({ state }) => state.startsWith('satisfied')));
});

test('the active plan records Phase 1 as done and links its closure record', () => {
    assert.match(plan, /\| 1\. Identity, capabilities, and policy\s+\| Done\s+\|/);
    assert.match(plan, /docs\/PHASE1_CLOSURE\.md/);
    if (ledger !== null) {
        assert.match(
            ledger,
            /Phases 0 and 1 are closed locally; Phase 3 is active while Phase 2 release\/governance work remains open/,
        );
    }
    assert.match(closure, /not deployed/i);
});

test('the delivery and authority evidence named by closure remains present', async () => {
    const evidence = manifest.exit_gate.flatMap(({ evidence: paths }) => paths);
    for (const path of evidence) {
        await access(join(root, path));
    }
    for (const external of manifest.external_evidence) {
        assert.match(external.source_commit, /^[0-9a-f]{40}$/);
        const repository = join(root, external.repository);
        try {
            await access(join(repository, '.git'));
        } catch {
            continue;
        }
        for (const path of external.paths) {
            execFileSync(
                'git',
                ['-C', repository, 'cat-file', '-e', `${external.source_commit}:${path}`],
                { stdio: 'pipe' },
            );
        }
    }
    assert.deepEqual(
        manifest.authority_boundaries.map(({ id }) => id),
        [
            'canonical_item_policy',
            'lms_projection_gateway',
            'lms_authoring_gateway',
            'optional_host_adapters',
            'legacy_mcp_rest_bridge',
        ],
    );
    const optionalAdapters = manifest.authority_boundaries.find(
        ({ id }) => id === 'optional_host_adapters',
    );
    assert.ok(!Object.hasOwn(optionalAdapters, 'contract_version'));
    const mcpBridge = manifest.authority_boundaries.find(
        ({ id }) => id === 'legacy_mcp_rest_bridge',
    );
    assert.equal(mcpBridge.rest_namespace, 'free-library/v1');
    assert.equal(mcpBridge.mcp_latest_protocol_version, '2025-11-25');
    assert.match(restApiSource, /return 'free-library\/v1';/);
    assert.match(mcpSource, /const LATEST_PROTOCOL_VERSION = '2026-07-28';/);
    assert.match(mcpSource, /private \$legacy_protocol_versions = array\([\s\S]*?'2025-11-25'/);
    assert.match(closure, /not a full host activation/i);
    if (ledger !== null) {
        assert.doesNotMatch(ledger, /^\| DEBT-[^\n]*\|[^\n]*Phase 1[^\n]*$/m);
    }
});

test('Phase 1 closure stays local evidence while the readiness decisions are closed', () => {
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
            'protected_setup_and_identity_writes',
            'durable_jobs_sources_and_provider_reconciliation',
            'native_collaboration_and_mutation_redesign',
            'typed_commands_abilities_and_mcp_refactor',
            'production_lms_migration_and_readiness',
            'public_release_decisions',
        ],
    );
    assert.match(closure, /backup-gated\s+LMS migration/);
});

test('the checked closure joins Node contracts while the Docker matrix stays opt in', () => {
    assert.equal(
        packageJson.scripts['test:phase1-closure'],
        'node --test tests/phase1-closure-contract.test.mjs',
    );
    const aggregateCommands = packageJson.scripts['test:node-contracts'].split(' && ');
    assert.ok(aggregateCommands.includes('npm run test:phase1-closure'));
    assert.ok(aggregateCommands.includes('npm run test:packaged-installation-matrix-contract'));
    assert.ok(!aggregateCommands.includes('npm run test:packaged-installation-matrix'));
});

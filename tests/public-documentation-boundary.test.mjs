import assert from 'node:assert/strict';
import { readFile } from 'node:fs/promises';
import test from 'node:test';
import {
    auditProject,
    scanPublicText,
    validateManifest,
    validatePublicLinks,
} from '../scripts/audit-public-documentation.mjs';

const root = new URL('../', import.meta.url);

const readManifest = async () =>
    JSON.parse(
        await readFile(new URL('docs/inventory/public-source-boundary.v1.json', root), 'utf8'),
    );

const minimalTrackedPaths = (manifest) => [
    ...manifest.rules.filter((rule) => rule.match_type === 'exact').map((rule) => rule.match),
    ...manifest.rules
        .filter((rule) => rule.match_type === 'prefix')
        .map((rule) => `${rule.match}fixture.md`),
];

const expectPolicyFailure = (content, policy, value, path = 'docs/fixture.md') => {
    assert.throws(
        () => scanPublicText(content, { path }),
        (error) => {
            assert.match(
                error.message,
                new RegExp(`${policy} ${path.replaceAll(/[.*+?^${}()|[\]\\]/g, '\\$&')}`),
            );
            assert.doesNotMatch(
                error.message,
                new RegExp(value.replaceAll(/[.*+?^${}()|[\]\\]/g, '\\$&')),
            );
            return true;
        },
    );
};

test('the checked-in documentation boundary passes its complete tracked inventory', async () => {
    const result = await auditProject();
    assert.ok(result.trackedSurfaceCount > 0);
    assert.ok(result.publicSurfaceCount > 0);
});

test('the synthetic reader fixture guide is classified for public documentation', async () => {
    const manifest = await readManifest();
    const rule = manifest.rules.find(
        (entry) => entry.match === 'tests/fixtures/reader-editions/README.md',
    );
    assert.equal(rule?.classification, 'public');
});

test('the retained deployment helper and its contract stay operator-private', async () => {
    const manifest = await readManifest();
    const helper = manifest.rules.find((entry) => entry.match === 'scripts/retained-artifact.ps1');
    assert.equal(helper?.classification, 'private_operator');
    assert.equal(helper?.match_type, 'exact');
    const contract = manifest.rules.find(
        (entry) => entry.match === 'tests/retained-artifact-contract.ps1',
    );
    assert.equal(contract?.classification, 'private_operator');
    assert.equal(contract?.match_type, 'exact');
});

test('infrastructure fingerprints fail with policy and path but redact matched values', () => {
    expectPolicyFailure(
        'Use https://private-library.org/wp-json/free-library/v1/mcp for the service.',
        'DOCS-004-URL',
        'https://private-library.org/wp-json/free-library/v1/mcp',
    );
    expectPolicyFailure(
        'Use https://library-live.org/wp-json/free-library/v1/mcp for the service.',
        'DOCS-004-URL',
        'https://library-live.org/wp-json/free-library/v1/mcp',
    );
    expectPolicyFailure(
        'Use https://host-prod.net/wp-json/free-library/v1/mcp for the service.',
        'DOCS-004-URL',
        'https://host-prod.net/wp-json/free-library/v1/mcp',
    );
    expectPolicyFailure(
        'Use https://my-library.org/wp-json/free-library/v1/mcp for the service.',
        'DOCS-004-URL',
        'https://my-library.org/wp-json/free-library/v1/mcp',
    );
    expectPolicyFailure(
        'Use https://private-library.org/.../mcp for the abbreviated endpoint.',
        'DOCS-004-URL',
        'https://private-library.org/.../mcp',
    );
    expectPolicyFailure(
        'Install the application under /home/operator/library.',
        'DOCS-004-PATH',
        '/home/operator/library',
    );
    expectPolicyFailure(
        'Set HOME=/home/operator before restoring.',
        'DOCS-004-PATH',
        '/home/operator',
    );
    expectPolicyFailure(
        'Keep the dump at file:///home/operator/library.sql.gz.',
        'DOCS-004-PATH',
        '/home/operator/library.sql.gz',
    );
    expectPolicyFailure(
        'The workstation copy lives in /Users/operator/library.',
        'DOCS-004-PATH',
        '/Users/operator/library',
    );
    expectPolicyFailure(
        'Restore from C:/Users/operator/library.sql.gz.',
        'DOCS-004-WINPATH',
        'C:/Users/operator/library.sql.gz',
    );
    expectPolicyFailure(
        'Use C:\\\\backups\\\\library.sql.gz when restoring.',
        'DOCS-004-WINPATH',
        'C:\\\\backups\\\\library.sql.gz',
    );
    expectPolicyFailure(
        'Run `ssh proxmox` before the maintenance operation.',
        'DOCS-004-SSH',
        'ssh proxmox',
    );
    expectPolicyFailure(
        'Run ssh private-host before the maintenance operation.',
        'DOCS-004-SSH',
        'ssh private-host',
    );
    expectPolicyFailure(
        'Use scp private-host:archive.zip ./archive.zip during deployment.',
        'DOCS-004-SSH',
        'scp private-host:archive.zip',
    );
    expectPolicyFailure(
        'Keep release-evidence/library-backup-20260824.sql.gz nearby.',
        'DOCS-004-BACKUP',
        'release-evidence/library-backup-20260824.sql.gz',
    );
    expectPolicyFailure(
        'Export IARF_MCP_AUTH before starting the client.',
        'DOCS-004-MCP',
        'IARF_MCP_AUTH',
        'free-library/MCP.md',
    );
});

test('reserved examples, reference links, placeholders, product discussion, and metadata namespace pass', () => {
    assert.equal(
        scanPublicText(
            [
                'React lifecycle guidance: https://react.dev/reference/react/useEffect',
                'Publication metadata reference: https://schema.org/datePublished',
                'Creation metadata reference: https://schema.org/dateCreated',
                'MySQL isolation reference: https://dev.mysql.com/doc/refman/8.0/en/innodb-transaction-isolation-levels.html',
                'MariaDB locking reference: https://mariadb.com/docs/server/server-usage/storage-engines/innodb/innodb-lock-modes',
                'Endpoint: https://library.example.org/wp-json/free-library/v1/mcp',
                'A URL path that merely contains a guarded word is not a host path: https://library.example.org/home/guide',
                'A REST route is not a workstation path: `PUT /users/me/bookmarks/{item_id}`.',
                'Reference: https://developer.wordpress.org/rest-api/',
                'POSIX reference: https://pubs.opengroup.org/onlinepubs/7908799/xsh/readdir.html',
                'Linux man-pages reference: https://man7.org/linux/man-pages/man3/telldir.3.html',
                'PDF reference: https://opensource.adobe.com/dc-acrobat-sdk-docs/pdfstandards/pdfreference1.7old.pdf',
                'Bibliographic model: https://www.ifla.org/wp-content/uploads/2019/05/assets/cataloguing/frbr-lrm/ifla-lrm-august-2017_rev201712.pdf',
                'Cataloguing guidance: https://www.loc.gov/aba/rda/mgd/mg-basicCatalogingDecisions.pdf',
                'ZIP reference: https://pkware.cachefly.net/webdocs/casestudies/APPNOTE.TXT',
                'Connect with `ssh <host>` using a placeholder only.',
                'IARF Network remains an optional integration.',
                'Patch support is published under `net.iarf.free-library/patch-support`.',
            ].join('\n'),
            { path: 'docs/fixture.md' },
        ),
        true,
    );
});

test('public documentation cannot link to private or unclassified documentation', async () => {
    const manifest = await readManifest();
    assert.throws(
        () =>
            validatePublicLinks('[private history](../IMPLEMENTATION_LEDGER.md)', {
                path: 'docs/public.md',
                manifest,
            }),
        (error) => {
            assert.match(error.message, /DOCS-004-LINK docs\/public\.md/);
            assert.doesNotMatch(error.message, /IMPLEMENTATION_LEDGER/);
            return true;
        },
    );
    assert.throws(
        () =>
            validatePublicLinks('[missing](new-public-guide.md)', {
                path: 'docs/public.md',
                manifest,
            }),
        /DOCS-004-LINK docs\/public\.md: public document links to an unclassified documentation surface/,
    );
    assert.equal(
        validatePublicLinks(
            '[architecture](../ARCHITECTURE.md) and [reference](https://wordpress.org/)',
            { path: 'docs/public.md', manifest },
        ),
        true,
    );
});

test('classification rules reject unclassified surfaces and overlaps', async () => {
    const manifest = await readManifest();
    const trackedPaths = minimalTrackedPaths(manifest);
    assert.throws(
        () => validateManifest(manifest, [...trackedPaths, 'new-guide.md']),
        /DOCS-004 new-guide\.md: tracked documentation surface is unclassified/,
    );

    const overlapping = structuredClone(manifest);
    overlapping.rules.push({
        id: 'overlap',
        match: 'docs/adr/extra/',
        match_type: 'prefix',
        classification: 'public',
    });
    assert.throws(
        () => validateManifest(overlapping, trackedPaths),
        /DOCS-004 docs\/inventory\/public-source-boundary\.v1\.json: overlapping classification rules/,
    );
});

test('the manifest cannot disable scans or collapse to an empty contract', async () => {
    const manifest = await readManifest();
    const trackedPaths = minimalTrackedPaths(manifest);
    const disabled = structuredClone(manifest);
    disabled.rules[0].scan = false;
    assert.throws(
        () => validateManifest(disabled, trackedPaths),
        /DOCS-004 docs\/inventory\/public-source-boundary\.v1\.json: malformed classification rule/,
    );

    const empty = structuredClone(manifest);
    empty.surface_extensions = [];
    empty.rules = [];
    empty.replacements = [];
    empty.runtime_documents = [];
    empty.policy_ids = {};
    assert.throws(
        () => validateManifest(empty, []),
        /DOCS-004 docs\/inventory\/public-source-boundary\.v1\.json: unexpected surface extension contract/,
    );
});

test('an exported public tree may omit private classified paths only', async () => {
    const manifest = await readManifest();
    const publicOnly = minimalTrackedPaths(manifest).filter((path) => {
        const rule = manifest.rules.find((entry) =>
            entry.match_type === 'exact' ? path === entry.match : path.startsWith(entry.match),
        );
        return (
            rule &&
            ['public', 'public_runtime_document', 'public_template'].includes(rule.classification)
        );
    });
    for (const replacement of manifest.replacements) {
        publicOnly.push(replacement.target);
    }
    assert.ok(!publicOnly.includes('AGENTS.md'));
    assert.ok(!publicOnly.some((path) => path.startsWith('docs/archive/')));

    // The private repository keeps its strict inventory.
    assert.throws(
        () => validateManifest(manifest, publicOnly),
        /DOCS-004 AGENTS\.md: classification claims a path that is not tracked/,
    );
    // An exported public tree is marked by the exporter's manifest.
    assert.doesNotThrow(() =>
        validateManifest(manifest, [...publicOnly, 'PUBLIC-TREE-MANIFEST.json'], {
            publicTree: true,
        }),
    );
    // A public surface stays required even in the exported tree.
    assert.throws(
        () =>
            validateManifest(
                manifest,
                [...publicOnly.filter((path) => path !== 'README.md'), 'PUBLIC-TREE-MANIFEST.json'],
                { publicTree: true },
            ),
        /DOCS-004 README\.md: classification claims a path that is not tracked/,
    );
    // A public replacement target stays required too.
    assert.throws(
        () =>
            validateManifest(
                manifest,
                [
                    ...publicOnly.filter(
                        (path) => path !== 'docs/templates/ENVIRONMENT.md.example',
                    ),
                    'PUBLIC-TREE-MANIFEST.json',
                ],
                { publicTree: true },
            ),
        /DOCS-004 docs\/templates\/ENVIRONMENT\.md\.example: replacement target is not tracked/,
    );
});

test('replacement links must point to tracked public material', async () => {
    const manifest = await readManifest();
    const trackedPaths = minimalTrackedPaths(manifest);
    assert.throws(
        () =>
            validateManifest(
                manifest,
                trackedPaths.filter((path) => path !== 'AGENTS.md'),
            ),
        /DOCS-004 AGENTS\.md: classification claims a path that is not tracked/,
    );
    assert.throws(
        () =>
            validateManifest(
                manifest,
                trackedPaths.filter((path) => path !== 'docs/templates/ENVIRONMENT.md.example'),
            ),
        /DOCS-004 docs\/templates\/ENVIRONMENT\.md\.example: replacement target is not tracked/,
    );
});

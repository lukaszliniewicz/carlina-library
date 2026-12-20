import assert from 'node:assert/strict';
import { createRequire } from 'node:module';
import { execFileSync } from 'node:child_process';
import { readFile, readdir } from 'node:fs/promises';
import test from 'node:test';
import { matchesAny, parsePatterns } from '../scripts/public-tree/scan.mjs';

const root = new URL('../', import.meta.url);
const require = createRequire(import.meta.url);

const phpSources = async (directory) => {
    const sources = [];
    for (const entry of await readdir(directory, { withFileTypes: true })) {
        const target = new URL(entry.name + (entry.isDirectory() ? '/' : ''), directory);
        if (entry.isDirectory()) sources.push(...(await phpSources(target)));
        else if (entry.isFile() && entry.name.endsWith('.php')) {
            sources.push({
                path: target.pathname.slice(root.pathname.length),
                source: await readFile(target, 'utf8'),
            });
        }
    }
    return sources;
};

const runtimePhpSources = async () => [
    ...(await phpSources(new URL('free-library/includes/', root))),
    ...(await phpSources(new URL('free-library/bin/', root))),
    {
        path: 'free-library/free-library.php',
        source: await readFile(new URL('free-library/free-library.php', root), 'utf8'),
    },
    {
        path: 'free-library/uninstall.php',
        source: await readFile(new URL('free-library/uninstall.php', root), 'utf8'),
    },
];

const parsePoField = (block, field) => {
    const lines = block.split('\n');
    const start = lines.findIndex((line) => line.startsWith(`${field} `));
    if (start === -1) {
        return null;
    }

    let value = JSON.parse(lines[start].slice(field.length + 1));
    for (let index = start + 1; index < lines.length; index += 1) {
        if (!lines[index].startsWith('"')) {
            break;
        }
        value += JSON.parse(lines[index]);
    }
    return value;
};

test('TypeScript and ESLint retain the Phase 0 correctness boundary', async () => {
    const tsconfig = JSON.parse(await readFile(new URL('tsconfig.json', root), 'utf8'));
    for (const option of [
        'strict',
        'noUncheckedIndexedAccess',
        'exactOptionalPropertyTypes',
        'noFallthroughCasesInSwitch',
        'noImplicitReturns',
        'noUnusedLocals',
        'noUnusedParameters',
    ]) {
        assert.equal(tsconfig.compilerOptions[option], true, option);
    }

    const eslintConfig = require('../eslint.config.cjs');
    const sourceRules = eslintConfig.find((entry) => entry.files?.includes('src/**/*.tsx'))?.rules;
    assert.equal(sourceRules?.['jsx-a11y/label-has-associated-control'], 'warn');
    assert.equal(sourceRules?.['@typescript-eslint/no-shadow'], 'warn');
    assert.equal(sourceRules?.['no-alert'], 'warn');

    const jestConfig = require('../jest.config.cjs');
    assert.ok(jestConfig.modulePathIgnorePatterns.includes('<rootDir>/.cache/'));
});

test('the gettext template contains one definition per context and message', async () => {
    const template = await readFile(
        new URL('free-library/languages/free-library.pot', root),
        'utf8',
    );
    const definitions = [];
    for (const block of template.split(/\n{2,}/)) {
        const message = parsePoField(block, 'msgid');
        if (!message) {
            continue;
        }
        const context = parsePoField(block, 'msgctxt') ?? '';
        definitions.push(`${context}\0${message}`);
    }
    assert.equal(
        new Set(definitions).size,
        definitions.length,
        'duplicate gettext definitions must be merged before packaging',
    );
});

test('the PHP CI lane audits dependencies and runs bounded PHPStan', async () => {
    const [
        workflow,
        policy,
        phpstanComposer,
        phpstanLock,
        phpstanConfig,
        phpstanStrictConfig,
        knipConfig,
    ] = await Promise.all([
        readFile(new URL('.github/workflows/quality.yml', root), 'utf8'),
        readFile(new URL('docs/STATIC_ANALYSIS.md', root), 'utf8'),
        readFile(new URL('tools/phpstan/composer.json', root), 'utf8'),
        readFile(new URL('tools/phpstan/composer.lock', root), 'utf8'),
        readFile(new URL('tools/phpstan/phpstan.neon', root), 'utf8'),
        readFile(new URL('tools/phpstan/phpstan-strict.neon', root), 'utf8'),
        readFile(new URL('knip.json', root), 'utf8'),
    ]);
    assert.match(workflow, /composer --working-dir=free-library audit --locked --no-dev/);
    assert.match(workflow, /composer --working-dir=tools\/phpstan audit --locked/);
    assert.match(
        workflow,
        /phpstan analyse --configuration=tools\/phpstan\/phpstan\.neon --memory-limit=768M --no-progress/,
    );
    assert.match(
        workflow,
        /phpstan analyse --configuration=tools\/phpstan\/phpstan-strict\.neon --memory-limit=768M --no-progress/,
    );
    assert.match(phpstanConfig, /phpVersion:\s*80200/);
    assert.match(phpstanStrictConfig, /phpVersion:\s*80200/);
    const requiredTools = JSON.parse(phpstanComposer)['require-dev'];
    assert.deepEqual(requiredTools, {
        'php-stubs/wordpress-stubs': '7.1.0',
        'phpstan/phpstan': '2.3.1',
        'szepeviktor/phpstan-wordpress': '2.0.4',
    });
    const lockedTools = Object.fromEntries(
        JSON.parse(phpstanLock)['packages-dev'].map((dependency) => [
            dependency.name,
            dependency.version.replace(/^v/, ''),
        ]),
    );
    assert.deepEqual(lockedTools, requiredTools);
    assert.match(phpstanConfig, /level:\s+5/);
    assert.match(phpstanStrictConfig, /level:\s+6/);
    assert.doesNotMatch(phpstanConfig, /baseline/i);
    assert.doesNotMatch(phpstanStrictConfig, /baseline/i);
    assert.match(
        phpstanConfig,
        /\.\.\/\.\.\/free-library\/includes\/core\/class-free-library-privacy-service\.php/,
    );
    const fileSection = (config, section) => {
        const block =
            config.match(new RegExp(`^\\t${section}:\\n((?:\\t\\t- .*\\n)+)`, 'm'))?.[1] ?? '';
        return [...block.matchAll(/\.\.\/\.\.\/(free-library\/[^\s]+)/g)].map(([, path]) => path);
    };
    const normalPaths = fileSection(phpstanConfig, 'paths');
    const strictPaths = fileSection(phpstanStrictConfig, 'paths');
    const runtimePaths = (await runtimePhpSources()).map(({ path }) => path);
    assert.deepEqual(
        [...normalPaths].sort(),
        runtimePaths.sort(),
        'every first-party runtime body must retain normal continuous analysis',
    );
    assert.deepEqual(
        [...strictPaths].sort(),
        [...runtimePaths].sort(),
        'every first-party runtime body must retain strict continuous analysis',
    );
    const documentedCoverage = policy.match(
        /(\d+) level-5 paths,\s*(\d+) level-6 paths;\s*union (\d+) production files/,
    );
    assert.deepEqual(
        documentedCoverage?.slice(1).map(Number),
        [
            new Set(normalPaths).size,
            new Set(strictPaths).size,
            new Set([...normalPaths, ...strictPaths]).size,
        ],
        'documented continuous coverage must match the configured paths, excluding scan-only files',
    );
    for (const paths of [normalPaths, strictPaths]) {
        assert.ok(
            paths.includes('free-library/includes/class-free-library-settings.php'),
            'the retained settings entry must have actual-body coverage',
        );
        assert.ok(
            paths.includes('free-library/includes/core/class-free-library-router.php'),
            'the current virtual router must have actual-body coverage',
        );
    }
    for (const config of [phpstanConfig, phpstanStrictConfig]) {
        assert.match(config, /stubFiles:\n\t\t- wordpress-runtime-overrides\.stub\n/);
        assert.match(config, /scanFiles:\n\t\t- class-wp-cli\.php\n/);
        assert.match(config, /^\t\t- network-search-hosts\.stub$/m);
        for (const dependency of [
            'free-library/free-library.php',
            'free-library/includes/class-free-library-settings.php',
            'free-library/includes/core/class-free-library-router.php',
            'free-library/includes/core/class-free-library-migration.php',
            'free-library/includes/services/class-free-library-catalogue-seed-service.php',
            'free-library/includes/services/class-free-library-reading-workspace-migration.php',
            'free-library/includes/class-free-library-google-drive-api.php',
            'free-library/includes/class-free-library-youtube-api.php',
            'free-library/includes/services/class-free-library-cover-derivatives.php',
            'free-library/includes/services/class-free-library-item-read-service.php',
            'free-library/includes/services/class-free-library-item-file-service.php',
            'free-library/includes/services/class-free-library-media-service.php',
            'free-library/includes/services/class-free-library-mcp-private-pdf-import-service.php',
        ]) {
            assert.ok(
                fileSection(config, 'scanFiles').includes(dependency) ||
                    fileSection(config, 'paths').includes(dependency),
                'a real dependency must remain discovered when promoted to analyzed coverage',
            );
        }
        assert.ok(
            fileSection(config, 'bootstrapFiles').includes('free-library/vendor/autoload.php'),
        );
    }
    for (const path of [
        'free-library/free-library.php',
        'free-library/includes/class-free-library-rest-api.php',
        'free-library/includes/class-free-library-sitemap-provider.php',
        'free-library/includes/services/class-free-library-network-search-provider.php',
        'free-library/includes/rest-api/class-free-library-rest-taxonomies-controller.php',
        'free-library/includes/rest-api/class-free-library-rest-setup-controller.php',
        'free-library/includes/core/class-free-library-public-presentation.php',
        'free-library/includes/services/class-free-library-highlight-service.php',
        'free-library/includes/rest-api/class-free-library-rest-highlights-controller.php',
        'free-library/includes/class-free-library-google-drive-api.php',
        'free-library/includes/class-free-library-youtube-api.php',
        'free-library/includes/services/class-free-library-catalogue-seed-service.php',
        'free-library/includes/class-free-library-shortcode.php',
        'free-library/includes/class-free-library-frontend-assets.php',
        'free-library/includes/services/class-free-library-comment-read-service.php',
        'free-library/includes/free-library-public-fallback.php',
        'free-library/includes/free-library-language-normalization.php',
        'free-library/includes/free-library-permissions.php',
        'free-library/includes/free-library-language-registry.php',
        'free-library/includes/services/class-free-library-localization-service.php',
        'free-library/includes/free-library-public-cache.php',
        'free-library/includes/core/class-free-library-search-query.php',
        'free-library/includes/rest-api/class-free-library-rest-searches-controller.php',
        'free-library/includes/rest-api/class-free-library-rest-digest-controller.php',
        'free-library/includes/services/class-free-library-book-metadata-service.php',
        'free-library/includes/services/class-free-library-media-capability.php',
        'free-library/includes/services/class-free-library-poppler-pdf-renderer.php',
        'free-library/includes/rest-api/class-free-library-rest-reading-controller.php',
        'free-library/includes/rest-api/class-free-library-rest-reader-controller.php',
        'free-library/includes/core/class-free-library-item-input.php',
        'free-library/includes/services/class-free-library-media-storage-migration.php',
        'free-library/includes/services/class-free-library-reconciliation.php',
        'free-library/includes/core/class-free-library-migration.php',
        'free-library/includes/class-free-library-cli.php',
        'free-library/includes/class-free-library-database.php',
        'free-library/includes/services/class-free-library-structure-service.php',
        'free-library/includes/services/class-free-library-taxonomy-service.php',
        'free-library/includes/services/class-free-library-taxonomy-write-service.php',
        'free-library/includes/core/class-free-library-activity-cleanup-proof.php',
        'free-library/includes/core/class-free-library-item-row-projection.php',
        'free-library/includes/core/class-free-library-author-response-projection.php',
        'free-library/includes/core/class-free-library-youtube-alias-retirement.php',
        'free-library/includes/class-free-library-youtube-conversion-cli.php',
        'free-library/includes/class-free-library-translation-retirement-cli.php',
        'free-library/includes/services/class-free-library-translation-retirement.php',
        'free-library/includes/services/class-free-library-private-maintenance-manifest-file.php',
        'free-library/includes/services/class-free-library-lms-projection-service.php',
        'free-library/includes/services/class-free-library-lms-projection-withdrawal.php',
        'free-library/includes/services/class-free-library-youtube-conversion-plan.php',
        'free-library/includes/services/class-free-library-youtube-conversion-apply.php',
        'free-library/includes/services/class-free-library-public-cache-completion.php',
        'free-library/includes/services/class-free-library-quick-filter-service.php',
        'free-library/includes/rest-api/class-free-library-rest-quick-filters-controller.php',
        'free-library/includes/services/class-free-library-youtube-conversion-command.php',
        'free-library/includes/services/class-free-library-youtube-link-staging.php',
        'free-library/includes/services/class-free-library-upload-version-persistence.php',
        'free-library/includes/class-free-library-appearance.php',
        'free-library/includes/class-free-library-localisation.php',
    ]) {
        assert.ok(normalPaths.includes(path), `${path} must be in PHPStan paths`);
        assert.ok(strictPaths.includes(path), `${path} must be in strict PHPStan paths`);
    }
    assert.ok(
        normalPaths.includes('free-library/includes/class-free-library-bp-integration.php'),
        'the optional BuddyPress integration must retain actual-body coverage',
    );
    assert.ok(
        normalPaths.includes(
            'free-library/includes/rest-api/class-free-library-rest-collections-controller.php',
        ),
    );
    assert.ok(
        normalPaths.includes(
            'free-library/includes/services/class-free-library-structure-service.php',
        ),
        'the repaired hierarchy service must retain continuous level-5 coverage',
    );
    assert.ok(
        normalPaths.includes(
            'free-library/includes/rest-api/class-free-library-rest-items-controller.php',
        ),
        'the admitted item REST boundary must retain continuous level-5 coverage',
    );
    assert.ok(
        normalPaths.includes(
            'free-library/includes/services/class-free-library-item-write-service.php',
        ),
        'the admitted item writer must retain continuous level-5 coverage',
    );
    assert.ok(
        normalPaths.includes(
            'free-library/includes/rest-api/class-free-library-rest-media-controller.php',
        ),
        'the admitted media cover controller must retain continuous level-5 coverage',
    );
    assert.ok(
        normalPaths.includes(
            'free-library/includes/rest-api/class-free-library-rest-localizations-controller.php',
        ),
        'the admitted localization REST boundary must retain continuous level-5 coverage',
    );
    assert.ok(
        normalPaths.includes(
            'free-library/includes/services/class-free-library-localization-service.php',
        ),
        'the admitted localization service must retain continuous level-5 coverage',
    );
    assert.ok(
        strictPaths.includes(
            'free-library/includes/services/class-free-library-mcp-private-pdf-import-service.php',
        ),
        'the admitted private PDF import service must retain continuous level-6 coverage',
    );
    assert.ok(
        strictPaths.includes(
            'free-library/includes/services/class-free-library-network-author-service.php',
        ),
        'the admitted user-backed author identity resolver must retain continuous level-6 coverage',
    );
    assert.ok(
        strictPaths.includes(
            'free-library/includes/services/class-free-library-item-activity-command.php',
        ),
        'the admitted explicit activity command must retain continuous level-6 coverage',
    );
    assert.ok(
        normalPaths.includes('free-library/includes/class-free-library-mcp-server.php'),
        'the admitted MCP server must retain continuous level-5 coverage',
    );
    assert.ok(
        normalPaths.includes('free-library/includes/class-free-library-rest-api.php'),
        'the admitted REST registration facade must retain continuous level-5 coverage',
    );
    assert.ok(
        normalPaths.includes(
            'free-library/includes/rest-api/class-free-library-rest-item-files-controller.php',
        ),
        'the admitted file-command REST boundary must retain continuous level-5 coverage',
    );
    assert.ok(
        normalPaths.includes(
            'free-library/includes/rest-api/class-free-library-rest-tocs-controller.php',
        ),
        'the admitted version-TOC REST boundary must retain continuous level-5 coverage',
    );
    assert.ok(
        normalPaths.includes(
            'free-library/includes/rest-api/class-free-library-rest-document-resource-controller.php',
        ),
        'the admitted document-resource REST boundary must retain continuous level-5 coverage',
    );
    assert.ok(
        normalPaths.includes(
            'free-library/includes/services/class-free-library-document-resource-service.php',
        ),
        'the admitted document-resource read service must retain continuous level-5 coverage',
    );
    assert.ok(
        normalPaths.includes(
            'free-library/includes/services/class-free-library-bibliography-service.php',
        ),
        'the admitted bibliography service must retain continuous level-5 coverage',
    );
    for (const path of [
        'free-library/includes/core/class-free-library-lms-projection-classifier.php',
        'free-library/includes/core/class-free-library-lms-adapter.php',
    ]) {
        assert.ok(normalPaths.includes(path), `${path} must retain continuous level-5 coverage`);
    }
    assert.ok(
        normalPaths.includes(
            'free-library/includes/rest-api/class-free-library-rest-authors-controller.php',
        ),
        'the admitted author REST boundary must retain continuous level-5 coverage',
    );
    assert.ok(
        strictPaths.includes(
            'free-library/includes/rest-api/class-free-library-rest-authors-controller.php',
        ),
        'the admitted author REST body must retain continuous level-6 coverage',
    );
    assert.ok(
        strictPaths.includes(
            'free-library/includes/services/class-free-library-author-service.php',
        ),
        'the admitted author save service must retain continuous level-6 coverage',
    );
    const optionalAdapterPaths = [
        'free-library/includes/core/class-free-library-membership-adapter.php',
        'free-library/includes/core/class-free-library-comment-events-adapter.php',
        'free-library/includes/core/class-free-library-creator-presentation-adapter.php',
        'free-library/includes/core/class-free-library-directory-adapter.php',
        'free-library/includes/core/class-free-library-item-activity-adapter.php',
    ];
    for (const path of optionalAdapterPaths) {
        assert.ok(normalPaths.includes(path), `${path} must retain continuous level-5 coverage`);
    }
    const commentConsumerPaths = [
        'free-library/includes/rest-api/class-free-library-rest-comments-controller.php',
        'free-library/includes/rest-api/class-free-library-rest-moderation-controller.php',
    ];
    for (const path of commentConsumerPaths) {
        assert.ok(normalPaths.includes(path), `${path} must retain continuous level-5 coverage`);
    }
    for (const paths of [normalPaths, strictPaths]) {
        for (const path of [
            'free-library/includes/services/class-free-library-media-service.php',
            'free-library/includes/rest-api/class-free-library-rest-uploads-controller.php',
        ]) {
            assert.ok(
                paths.includes(path),
                `${path} must retain actual-body coverage in both lanes`,
            );
        }
    }
    assert.ok(
        normalPaths.includes(
            'free-library/includes/services/class-free-library-author-service.php',
        ),
        'the admitted author service must retain continuous level-5 coverage',
    );
    for (const paths of [normalPaths, strictPaths]) {
        assert.ok(
            paths.includes(
                'free-library/includes/services/class-free-library-item-read-service.php',
            ),
            'the item read service must retain actual-body coverage in both lanes',
        );
        assert.ok(
            paths.includes(
                'free-library/includes/services/class-free-library-item-file-service.php',
            ),
            'the attached-file service must retain actual-body coverage in both lanes',
        );
        assert.ok(
            paths.includes(
                'free-library/includes/services/class-free-library-item-pdf-cover-service.php',
            ),
            'the admitted PDF-cover service must retain actual-body coverage in both lanes',
        );
    }
    assert.ok(
        normalPaths.includes(
            'free-library/includes/services/class-free-library-cover-derivatives.php',
        ),
        'the admitted cover derivative service must retain continuous level-5 coverage',
    );
    for (const paths of [normalPaths, strictPaths]) {
        assert.ok(
            paths.includes(
                'free-library/includes/services/class-free-library-periodical-cover-collage.php',
            ),
            'the periodical collage service must retain actual-body coverage in both lanes',
        );
    }
    for (const paths of [normalPaths, strictPaths]) {
        assert.ok(
            paths.includes(
                'free-library/includes/services/class-free-library-version-toc-service.php',
            ),
            'the version TOC service must retain actual-body coverage in both lanes',
        );
        assert.ok(
            paths.includes('free-library/includes/services/class-free-library-epub-extractor.php'),
            'the EPUB extractor must retain actual-body coverage in both lanes',
        );
        assert.ok(
            paths.includes('free-library/includes/services/class-free-library-epub-validator.php'),
            'the EPUB validator must retain actual-body coverage in both lanes',
        );
    }
    assert.ok(
        normalPaths.includes(
            'free-library/includes/core/class-free-library-image-marker-schema.php',
        ),
        'the fixed image-marker schema proof must retain continuous level-5 coverage',
    );
    for (const path of [
        'free-library/includes/core/class-free-library-collection-preview.php',
        'free-library/includes/services/class-free-library-collection-preview-read-service.php',
        'free-library/includes/core/class-free-library-recommendations.php',
        'free-library/includes/class-free-library-google-token-coordinator.php',
        'free-library/includes/core/class-free-library-settings-lock.php',
        'free-library/includes/class-free-library-google-oauth-credentials.php',
    ]) {
        assert.ok(normalPaths.includes(path), `${path} must retain continuous level-5 coverage`);
    }
    assert.ok(
        normalPaths.includes(
            'free-library/includes/core/class-free-library-capability-adoption-plan.php',
        ),
        'the passive metadata owner must retain continuous level-5 coverage',
    );
    assert.ok(
        normalPaths.includes(
            'free-library/includes/core/class-free-library-policy-observability.php',
        ),
        'the passive metadata owner must retain continuous level-5 coverage',
    );
    for (const paths of [normalPaths, strictPaths]) {
        for (const helper of [
            'free-library/includes/services/class-free-library-reading-workspace-migration.php',
            'free-library/includes/services/class-free-library-external-media-cleanup.php',
            'free-library/includes/core/class-free-library-migration-storage.php',
            'free-library/includes/core/class-free-library-source-scan-store.php',
            'free-library/includes/core/class-free-library-source-scan-spool-store.php',
            'free-library/includes/core/class-free-library-local-mount-scan-enumerator.php',
            'free-library/includes/core/class-free-library-managed-copy-job-child-composer.php',
            'free-library/bin/managed-copy-job-child.php',
            'free-library/includes/core/class-free-library-managed-blob-cleanup-request-contract.php',
            'free-library/includes/core/class-free-library-managed-blob-cleanup-request-journal.php',
        ]) {
            assert.ok(
                paths.includes(helper),
                `${helper} must retain actual body coverage in both lanes`,
            );
        }
    }
    // The filesystem census above owns the exact runtime set for both lanes.
    // Keep that check authoritative instead of maintaining a second path copy.
    assert.deepEqual(JSON.parse(knipConfig).ignoreBinaries, [
        'actionlint',
        'composer',
        'msgfmt',
        'php',
        'shellcheck',
    ]);
    assert.match(policy, /Do not raise a warning budget to make CI green\./);
});

test('the local shell command covers every tracked shell script', async () => {
    const [packageSource, workflow, publicTreeExclusions] = await Promise.all([
        readFile(new URL('package.json', root), 'utf8'),
        readFile(new URL('.github/workflows/quality.yml', root), 'utf8'),
        readFile(new URL('scripts/public-tree/exclude.txt', root), 'utf8'),
    ]);
    // The workflow runs in the public repository, which has no private scripts; the
    // exporter strips them from package.json, so check:shell may name them.
    const privatePatterns = parsePatterns(publicTreeExclusions);
    const packageJson = JSON.parse(packageSource);
    const trackedScripts = execFileSync('git', ['ls-files', '*.sh'], {
        cwd: new URL('.', root),
        encoding: 'utf8',
    })
        .trim()
        .split('\n')
        .filter(Boolean);
    const shellCommand = packageJson.scripts['check:shell'];

    assert.ok(trackedScripts.length > 0, 'tracked shell scripts must be discovered');
    assert.ok(
        trackedScripts.includes('tests/integration/run-direct-source-rehearsal.sh'),
        'the packaged direct-source rehearsal runner must be tracked',
    );
    assert.ok(
        trackedScripts.includes('tests/integration/run-managed-copy-reconciliation-rehearsal.sh'),
        'the packaged managed-copy reconciliation runner must be tracked',
    );
    assert.ok(
        trackedScripts.includes('tests/integration/run-source-retention-rehearsal.sh'),
        'the packaged source-retention rehearsal runner must be tracked',
    );
    assert.ok(
        trackedScripts.includes('tests/integration/run-managed-copy-job-rehearsal.sh'),
        'the packaged managed-copy durable-job rehearsal runner must be tracked',
    );
    for (const script of trackedScripts) {
        assert.match(shellCommand, new RegExp(`(?:^| )${script}(?: |$)`));
        if (!matchesAny(privatePatterns, script)) {
            assert.match(workflow, new RegExp(`(?:^|\\s)${script}(?:\\s|$)`));
        }
    }
    assert.equal(packageJson.scripts['check:workflows'], 'actionlint -no-color');
});

test('the direct-source rehearsal remains an explicit opt-in evidence lane', async () => {
    const [directRunner, packageSource, workflow] = await Promise.all([
        readFile(new URL('tests/integration/run-direct-source-rehearsal.sh', root), 'utf8'),
        readFile(new URL('package.json', root), 'utf8'),
        readFile(new URL('.github/workflows/quality.yml', root), 'utf8'),
    ]);
    const packageJson = JSON.parse(packageSource);
    const directRehearsal = packageJson.scripts['test:direct-source-rehearsal'];
    const directMariaDbRehearsal = packageJson.scripts['test:direct-source-rehearsal:mariadb'];

    assert.equal(directRehearsal, 'bash tests/integration/run-direct-source-rehearsal.sh');
    assert.equal(
        directMariaDbRehearsal,
        'FL_DIRECT_SOURCE_REHEARSAL_DATABASE=mariadb10.11 bash tests/integration/run-direct-source-rehearsal.sh',
    );
    assert.match(directRunner, /^#!\/usr\/bin\/env bash/m);
    assert.match(directRunner, /set -Eeuo pipefail/);
    assert.match(directRunner, /intentionally opt-in/);
    assert.match(directRunner, /build-release-archive\.sh/);
    assert.match(directRunner, /free-library\.zip/);
    assert.match(directRunner, /plugin install/);
    assert.match(directRunner, /FL_DIRECT_SOURCE_REHEARSAL_DATABASE/);
    assert.match(directRunner, /migration-rehearsal\.compose\.yml/);
    assert.match(directRunner, /direct-source-rehearsal\.compose\.yml/);
    assert.match(directRunner, /down --volumes --remove-orphans --rmi local/);
    assert.doesNotMatch(
        packageJson.scripts.test,
        /direct-source-rehearsal/,
        'the ordinary npm test aggregate must not start Docker',
    );
    assert.doesNotMatch(
        packageJson.scripts['test:node-contracts'],
        /direct-source-rehearsal/,
        'the Node contract aggregate must not start Docker',
    );
    assert.doesNotMatch(
        packageJson.scripts['test:php-contracts'],
        /direct-source-rehearsal/,
        'the PHP contract aggregate must not start Docker',
    );
    assert.doesNotMatch(
        workflow,
        /npm run test:direct-source-rehearsal/,
        'CI must not silently run the opt-in Docker rehearsal',
    );
});

test('the managed-copy reconciliation rehearsal remains an explicit opt-in evidence lane', async () => {
    const [runnerSource, packageSource, workflow] = await Promise.all([
        readFile(
            new URL('tests/integration/run-managed-copy-reconciliation-rehearsal.sh', root),
            'utf8',
        ),
        readFile(new URL('package.json', root), 'utf8'),
        readFile(new URL('.github/workflows/quality.yml', root), 'utf8'),
    ]);
    const packageJson = JSON.parse(packageSource);
    assert.equal(
        packageJson.scripts['test:managed-copy-reconciliation-rehearsal'],
        'bash tests/integration/run-managed-copy-reconciliation-rehearsal.sh',
    );
    assert.equal(
        packageJson.scripts['test:managed-copy-reconciliation-rehearsal:mariadb'],
        'FL_MANAGED_COPY_RECONCILIATION_DATABASE=mariadb10.11 bash tests/integration/run-managed-copy-reconciliation-rehearsal.sh',
    );
    assert.match(runnerSource, /^#!\/usr\/bin\/env bash/m);
    assert.match(runnerSource, /set -Eeuo pipefail/);
    assert.match(runnerSource, /intentionally opt-in/);
    assert.match(runnerSource, /build-release-archive\.sh/);
    assert.match(runnerSource, /free-library\.zip/);
    assert.match(runnerSource, /plugin install/);
    assert.match(runnerSource, /FL_MANAGED_COPY_RECONCILIATION_DATABASE/);
    assert.match(runnerSource, /migration-rehearsal\.compose\.yml/);
    assert.match(runnerSource, /migration-rehearsal\.mariadb\.compose\.yml/);
    assert.match(runnerSource, /managed-copy-reconciliation-rehearsal\.compose\.yml/);
    assert.match(runnerSource, /down --volumes --remove-orphans --rmi local/);
    assert.doesNotMatch(packageJson.scripts.test, /managed-copy-reconciliation-rehearsal/);
    assert.doesNotMatch(
        packageJson.scripts['test:node-contracts'],
        /managed-copy-reconciliation-rehearsal/,
    );
    assert.doesNotMatch(
        packageJson.scripts['test:php-contracts'],
        /managed-copy-reconciliation-rehearsal/,
    );
    assert.doesNotMatch(workflow, /npm run test:managed-copy-reconciliation-rehearsal/);
});

test('the source-retention rehearsal remains an explicit opt-in evidence lane', async () => {
    const [runnerSource, packageSource, workflow] = await Promise.all([
        readFile(new URL('tests/integration/run-source-retention-rehearsal.sh', root), 'utf8'),
        readFile(new URL('package.json', root), 'utf8'),
        readFile(new URL('.github/workflows/quality.yml', root), 'utf8'),
    ]);
    const packageJson = JSON.parse(packageSource);
    assert.equal(
        packageJson.scripts['test:source-retention-rehearsal'],
        'bash tests/integration/run-source-retention-rehearsal.sh',
    );
    assert.equal(
        packageJson.scripts['test:source-retention-rehearsal:mariadb'],
        'FL_SOURCE_RETENTION_REHEARSAL_DATABASE=mariadb10.11 bash tests/integration/run-source-retention-rehearsal.sh',
    );
    assert.match(runnerSource, /^#!\/usr\/bin\/env bash/m);
    assert.match(runnerSource, /set -Eeuo pipefail/);
    assert.match(runnerSource, /intentionally opt-in/);
    assert.match(runnerSource, /build-release-archive\.sh/);
    assert.match(runnerSource, /free-library\.zip/);
    assert.match(runnerSource, /plugin install/);
    assert.match(runnerSource, /FL_SOURCE_RETENTION_REHEARSAL_DATABASE/);
    assert.match(runnerSource, /migration-rehearsal\.compose\.yml/);
    assert.match(runnerSource, /migration-rehearsal\.mariadb\.compose\.yml/);
    assert.match(runnerSource, /source-retention-rehearsal\.compose\.yml/);
    assert.match(runnerSource, /down --volumes --remove-orphans --rmi local/);
    assert.doesNotMatch(packageJson.scripts.test, /source-retention-rehearsal/);
    assert.doesNotMatch(packageJson.scripts['test:node-contracts'], /source-retention-rehearsal/);
    assert.doesNotMatch(packageJson.scripts['test:php-contracts'], /source-retention-rehearsal/);
    assert.doesNotMatch(workflow, /npm run test:source-retention-rehearsal/);
});

test('the WordPress security lane is isolated, pinned, and count-ratcheted', async () => {
    const [workflow, policy, composerSource, lockSource, ruleset, iconSource] = await Promise.all([
        readFile(new URL('.github/workflows/quality.yml', root), 'utf8'),
        readFile(new URL('docs/STATIC_ANALYSIS.md', root), 'utf8'),
        readFile(new URL('tools/phpcs/composer.json', root), 'utf8'),
        readFile(new URL('tools/phpcs/composer.lock', root), 'utf8'),
        readFile(new URL('tools/phpcs/free-library-security.xml', root), 'utf8'),
        readFile(
            new URL('free-library/includes/free-library-activity-presentation.php', root),
            'utf8',
        ),
    ]);
    const composer = JSON.parse(composerSource);
    assert.deepEqual(composer['require-dev'], {
        'dealerdirect/phpcodesniffer-composer-installer': '1.2.1',
        'squizlabs/php_codesniffer': '3.13.6',
        'wp-coding-standards/wpcs': '3.4.1',
    });
    assert.deepEqual(composer.config['allow-plugins'], {
        'dealerdirect/phpcodesniffer-composer-installer': true,
    });
    const locked = Object.fromEntries(
        JSON.parse(lockSource)['packages-dev'].map((dependency) => [
            dependency.name,
            dependency.version.replace(/^v/, ''),
        ]),
    );
    assert.deepEqual(locked, {
        'dealerdirect/phpcodesniffer-composer-installer': '1.2.1',
        'phpcsstandards/phpcsextra': '1.5.1',
        'phpcsstandards/phpcsutils': '1.2.3',
        'squizlabs/php_codesniffer': '3.13.6',
        'wp-coding-standards/wpcs': '3.4.1',
    });
    assert.deepEqual(
        [...ruleset.matchAll(/<rule ref="([^"]+)"/g)].map(([, rule]) => rule),
        [
            'WordPress.Security.NonceVerification',
            'WordPress.Security.ValidatedSanitizedInput',
            'WordPress.Security.EscapeOutput',
            'WordPress.DB.PreparedSQL',
            'WordPress.DB.PreparedSQLPlaceholders',
        ],
    );
    assert.equal(
        [...ruleset.matchAll(/<element value="([^"]+)"\s*\/>/g)].length,
        1,
        'the security ruleset must have exactly one custom auto-escaped function',
    );
    assert.match(
        ruleset,
        /<property name="customAutoEscapedFunctions" type="array">\s*<element value="free_library_render_lucide_icon"\s*\/>\s*<\/property>/,
    );
    assert.match(iconSource, /function free_library_render_lucide_icon\s*\(/);
    assert.doesNotMatch(
        iconSource,
        /function_exists\(\s*['"]free_library_render_lucide_icon['"]\s*\)/,
    );
    assert.match(ruleset, /<file>\.\.\/\.\.\/free-library\/includes<\/file>/);
    assert.match(workflow, /composer --working-dir=tools\/phpcs audit --locked/);
    assert.match(workflow, /node scripts\/check-phpcs-baseline\.mjs --check/);
    assert.match(policy, /exact count-only security ratchet/i);
});

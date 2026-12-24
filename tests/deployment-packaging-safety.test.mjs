import assert from 'node:assert/strict';
import { execFile as execFileCallback } from 'node:child_process';
import { createHash } from 'node:crypto';
import { mkdir, mkdtemp, readFile, rm, rmdir, symlink, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import { promisify } from 'node:util';
import { findBuildPortabilityViolations } from '../scripts/build-portability-policy.mjs';
import {
    normalizeAssetPhpWhitespace,
    normalizeCssEof,
} from '../scripts/normalize-build-output.mjs';
import { readOperationsFile } from './lib-public-tree.mjs';
import './deployment-php-timestamps.test.mjs';

const root = new URL('../', import.meta.url);
const scripts = ['deploy-dev.ps1', 'deploy.ps1'];
const execFile = promisify(execFileCallback);

test('release archive permissions are normalized and verified on the final archive', async () => {
    await execFile(
        'python3',
        [fileURLToPath(new URL('tests/release-archive-permissions.test.py', root))],
        { cwd: fileURLToPath(root) },
    );
});

test('plugin and Composer packaging share the PHP 8.2 runtime minimum', async () => {
    const [plugin, composerSource, lockSource] = await Promise.all([
        readFile(new URL('free-library/free-library.php', root), 'utf8'),
        readFile(new URL('free-library/composer.json', root), 'utf8'),
        readFile(new URL('free-library/composer.lock', root), 'utf8'),
    ]);
    assert.match(plugin, /^ \* Requires PHP:\s+8\.2\s*$/m);
    assert.equal(JSON.parse(composerSource).require.php, '>=8.2');
    assert.equal(JSON.parse(lockSource).platform.php, '>=8.2');
});

test('production builds normalize generated CSS and PHP metadata deterministically', async () => {
    const packageJson = JSON.parse(await readFile(new URL('package.json', root), 'utf8'));
    assert.equal(
        packageJson.scripts.build,
        'wp-scripts build && npm run normalize:build-output && npm run check:portability',
    );
    assert.equal(
        packageJson.scripts['normalize:build-output'],
        'node scripts/normalize-build-output.mjs',
    );
    assert.equal(
        packageJson.scripts['audit:public-documentation'],
        'node scripts/audit-public-documentation.mjs',
    );
    assert.equal(
        packageJson.scripts['test:public-documentation-boundary'],
        'node --test tests/public-documentation-boundary.test.mjs tests/public-documentation-neutrality.test.mjs',
    );
    assert.equal(normalizeCssEof('a { color: red; }\n\n'), 'a { color: red; }\n');
    assert.equal(normalizeCssEof('a { color: red; }\r\n\t '), 'a { color: red; }\n');
    const php =
        "<?php return array(\n\t'dependencies' => array(\n\t\t\n\t),\n\t'version' => 'abc123'\n);\n";
    const normalized = php.replace('\n\t\t\n', '\n\n');
    assert.equal(normalizeAssetPhpWhitespace(php), normalized);
    assert.equal(normalizeAssetPhpWhitespace(normalized), normalized);
});

test('the packaged reader carries its pinned PDF.js JPEG2000 runtime', async () => {
    const packageJson = JSON.parse(await readFile(new URL('package.json', root), 'utf8'));
    const webpackConfig = await readFile(new URL('webpack.config.js', root), 'utf8');
    const assets = await readFile(
        new URL('free-library/includes/class-free-library-frontend-assets.php', root),
        'utf8',
    );
    const archiveBuilder = await readFile(
        new URL('scripts/build-release-archive.sh', root),
        'utf8',
    );

    assert.equal(packageJson.devDependencies['copy-webpack-plugin'], '^10.2.4');
    assert.match(webpackConfig, /require\('copy-webpack-plugin'\)/);
    assert.match(webpackConfig, /require\.resolve\('pdfjs-dist\/package\.json'\)/);
    assert.match(webpackConfig, /from: pdfjsWasmPath,[\s\S]*to: 'pdfjs-wasm'/);
    assert.match(
        assets,
        /'pdfjs_wasm_url'\s*=>\s*FREE_LIBRARY_PLUGIN_URL \. 'build\/pdfjs-wasm\/'/,
    );
    for (const runtimeEntry of [
        'LICENSE_OPENJPEG',
        'LICENSE_PDFJS_OPENJPEG',
        'LICENSE_PDFJS_QCMS',
        'LICENSE_QCMS',
        'openjpeg.wasm',
        'openjpeg_nowasm_fallback.js',
        'qcms_bg.wasm',
    ]) {
        assert.ok(
            archiveBuilder.includes(`'free-library/build/pdfjs-wasm/${runtimeEntry}'`),
            `release archive does not require ${runtimeEntry}`,
        );
    }
});

test('installation, policy, LMS, and packaging contracts are bootstrapped and packaged', async () => {
    const plugin = await readFile(new URL('free-library/free-library.php', root), 'utf8');
    const frontendAssets = await readFile(
        new URL('free-library/includes/class-free-library-frontend-assets.php', root),
        'utf8',
    );
    const context = await readFile(
        new URL('free-library/includes/core/class-free-library-installation-context.php', root),
        'utf8',
    );
    const setupState = await readFile(
        new URL('free-library/includes/core/class-free-library-setup-state.php', root),
        'utf8',
    );
    const setupController = await readFile(
        new URL(
            'free-library/includes/rest-api/class-free-library-rest-setup-controller.php',
            root,
        ),
        'utf8',
    );
    const capabilityContract = await readFile(
        new URL('free-library/includes/core/class-free-library-capability-contract.php', root),
        'utf8',
    );
    const capabilityAdoptionPlan = await readFile(
        new URL('free-library/includes/core/class-free-library-capability-adoption-plan.php', root),
        'utf8',
    );
    const membershipAdapter = await readFile(
        new URL('free-library/includes/core/class-free-library-membership-adapter.php', root),
        'utf8',
    );
    const groupAdapter = await readFile(
        new URL('free-library/includes/core/class-free-library-group-adapter.php', root),
        'utf8',
    );
    const directoryAdapter = await readFile(
        new URL('free-library/includes/core/class-free-library-directory-adapter.php', root),
        'utf8',
    );
    const featureRegistry = await readFile(
        new URL('free-library/includes/core/class-free-library-feature-registry.php', root),
        'utf8',
    );
    const policyContract = await readFile(
        new URL('free-library/includes/core/class-free-library-policy-contract.php', root),
        'utf8',
    );
    const durableJobExecutor = await readFile(
        new URL('free-library/includes/core/class-free-library-durable-job-executor.php', root),
        'utf8',
    );
    const durableJobExecutionContract = await readFile(
        new URL(
            'free-library/includes/core/class-free-library-durable-job-execution-contract.php',
            root,
        ),
        'utf8',
    );
    const policyService = await readFile(
        new URL('free-library/includes/core/class-free-library-policy-service.php', root),
        'utf8',
    );
    const anonymousIndexQuerySpec = await readFile(
        new URL(
            'free-library/includes/core/class-free-library-anonymous-index-query-spec.php',
            root,
        ),
        'utf8',
    );
    const collectionDiscoveryScope = await readFile(
        new URL(
            'free-library/includes/core/class-free-library-collection-discovery-scope.php',
            root,
        ),
        'utf8',
    );
    const policyObservability = await readFile(
        new URL('free-library/includes/core/class-free-library-policy-observability.php', root),
        'utf8',
    );
    const configurationContract = await readFile(
        new URL('free-library/includes/core/class-free-library-configuration-contract.php', root),
        'utf8',
    );
    const lmsClassifier = await readFile(
        new URL(
            'free-library/includes/core/class-free-library-lms-projection-classifier.php',
            root,
        ),
        'utf8',
    );
    const lmsAdapter = await readFile(
        new URL('free-library/includes/core/class-free-library-lms-adapter.php', root),
        'utf8',
    );
    const lmsAuthoringAdapter = await readFile(
        new URL('free-library/includes/core/class-free-library-lms-authoring-adapter.php', root),
        'utf8',
    );
    const externalMediaCleanup = await readFile(
        new URL(
            'free-library/includes/services/class-free-library-external-media-cleanup.php',
            root,
        ),
        'utf8',
    );
    const archiveBuilder = await readFile(
        new URL('scripts/build-release-archive.sh', root),
        'utf8',
    );
    const packageJson = JSON.parse(await readFile(new URL('package.json', root), 'utf8'));
    assert.equal(
        packageJson.scripts.zip,
        'npm run check:appearance && npm run i18n:compile && npm run build && bash scripts/build-release-archive.sh dist/free-library.zip --replace',
        'the release command must use the shared verified archive builder',
    );
    assert.equal(
        packageJson.scripts['test:capability-adoption-plan'],
        'php tests/capability-adoption-plan-contract.test.php',
        'the capability-adoption planner must retain a focused contract command',
    );
    assert.equal(
        packageJson.scripts['test:membership-adapter'],
        'php tests/membership-adapter-contract.test.php',
        'the membership adapter must retain a focused contract command',
    );
    assert.equal(
        packageJson.scripts['test:group-adapter'],
        'php tests/group-adapter-contract.test.php',
        'the group adapter must retain a focused contract command',
    );
    assert.equal(
        packageJson.scripts['test:directory-adapter'],
        'php tests/directory-adapter-contract.test.php',
        'the directory adapter must retain a focused contract command',
    );
    assert.equal(
        packageJson.scripts['test:policy-observability'],
        'php tests/policy-observability-contract.test.php',
        'the policy-observability summarizer must retain a focused contract command',
    );
    assert.equal(
        packageJson.scripts['test:lms-authoring-adapter'],
        'php tests/lms-authoring-adapter-contract.test.php',
        'the LMS authoring adapter must retain a focused contract command',
    );
    assert.match(archiveBuilder, /readonly ZIP_EXCLUDES=\(/);
    for (const exclusion of [
        "'*.git*'",
        "'*/node_modules/*'",
        "'*/.serena/*'",
        "'free-library/src/*'",
        "'free-library/graphify-out/*'",
        "'*/vendor/composer/tmp-*'",
        "'*/.env*'",
        "'*.map'",
        "'*.pem'",
        "'*.key'",
        "'*.p12'",
        "'*.pfx'",
        "'*.crt'",
        "'*.sql'",
        "'*.sql.gz'",
        "'*.sqlite'",
        "'*.db'",
    ]) {
        assert.ok(
            archiveBuilder.includes(exclusion),
            `missing shared package exclusion: ${exclusion}`,
        );
    }
    assert.match(archiveBuilder, /zip -q -r -y /, 'symlinks must be stored, not followed');
    assert.match(
        archiveBuilder,
        /\(pem\|key\|p12\|pfx\|crt\|sql\|sqlite\|db\)/,
        'the forbidden-entry guard must reject key, certificate and database entries',
    );
    assert.match(archiveBuilder, /unzip -tqq/);
    assert.match(archiveBuilder, /verify-library-runtime\.php/);
    assert.match(archiveBuilder, /command -v node/);
    assert.match(archiveBuilder, /process\.versions\.node/);
    assert.equal(
        (archiveBuilder.match(/audit-public-documentation\.mjs/g) ?? []).length,
        2,
        'the source and extracted archive must both pass the public documentation audit',
    );
    assert.match(archiveBuilder, /Refusing to overwrite existing release archive/);

    assert.match(plugin, /class-free-library-installation-context\.php/);
    assert.match(plugin, /class-free-library-setup-state\.php/);
    assert.match(plugin, /class-free-library-rest-setup-controller\.php/);
    assert.match(plugin, /class-free-library-capability-contract\.php/);
    assert.match(plugin, /class-free-library-capability-adoption-plan\.php/);
    assert.match(plugin, /class-free-library-membership-adapter\.php/);
    assert.match(plugin, /class-free-library-group-adapter\.php/);
    assert.match(plugin, /class-free-library-directory-adapter\.php/);
    assert.match(plugin, /class-free-library-feature-registry\.php/);
    assert.match(plugin, /class-free-library-policy-contract\.php/);
    assert.match(plugin, /class-free-library-durable-job-execution-contract\.php/);
    assert.match(plugin, /class-free-library-durable-job-executor\.php/);
    assert.doesNotMatch(plugin, /new\s+Free_Library_Managed_Copy_Job_Child_Composer\s*\(/);
    assert.match(
        durableJobExecutionContract,
        /final class Free_Library_Durable_Job_Execution_Contract/,
    );
    assert.match(durableJobExecutor, /final class Free_Library_Durable_Job_Executor/);
    assert.doesNotMatch(
        plugin,
        /new\s+Free_Library_Durable_Job_Executor\s*\(/,
        'the job executor must not be constructed by normal bootstrap',
    );
    assert.match(plugin, /class-free-library-policy-service\.php/);
    assert.match(
        plugin,
        /class-free-library-policy-service\.php[\s\S]*includes\/free-library-helpers\.php/,
        'the policy service must load before compatibility helpers',
    );
    assert.match(plugin, /class-free-library-configuration-contract\.php/);
    assert.match(plugin, /class-free-library-lms-projection-classifier\.php/);
    assert.match(plugin, /class-free-library-lms-adapter\.php/);
    assert.match(plugin, /class-free-library-lms-authoring-adapter\.php/);
    assert.match(plugin, /class-free-library-external-media-cleanup\.php/);
    assert.doesNotMatch(
        plugin,
        /Free_Library_Feature_Registry::get_diagnostic_snapshot\(\)/,
        'the diagnostic snapshot must not be called by normal bootstrap or localized runtime state',
    );
    assert.match(
        frontendAssets,
        /'installation'\s*=>\s*Free_Library_Installation_Context::get_public_runtime\(\)/,
    );
    assert.match(
        frontendAssets,
        /wp_add_inline_script\(\s*'free-library-react',[\s\S]*?'var freeLibrarySettings = '/,
    );
    assert.doesNotMatch(
        frontendAssets,
        /wp_localize_script\(\s*'free-library-react',\s*'freeLibrarySettings'/,
    );
    assert.match(context, /final class Free_Library_Installation_Context/);
    assert.match(setupState, /final class Free_Library_Setup_State/);
    assert.match(setupState, /const\s+OPTION_NAME\s*=\s*'free_library_installation_context'\s*;/);
    assert.match(setupState, /public static function replace\(/);
    assert.match(setupController, /class Free_Library_REST_Setup_Controller/);
    assert.match(setupController, /'\/setup\/state'/);
    assert.match(setupController, /manage_options/);
    assert.match(context, /const\s+OPTION_NAME\s*=\s*'free_library_installation_context'\s*;/);
    assert.match(capabilityContract, /final class Free_Library_Capability_Contract/);
    assert.match(capabilityContract, /const\s+SCHEMA_VERSION\s*=\s*1\s*;/);
    assert.match(capabilityContract, /public static function get_schema\(\)/);
    assert.match(capabilityAdoptionPlan, /final class Free_Library_Capability_Adoption_Plan/);
    assert.match(capabilityAdoptionPlan, /const\s+SCHEMA_VERSION\s*=\s*1\s*;/);
    assert.match(capabilityAdoptionPlan, /public static function preview\(/);
    assert.match(membershipAdapter, /final class Free_Library_Membership_Adapter/);
    assert.match(membershipAdapter, /public static function current_user_has_member_access\(\)/);
    assert.match(groupAdapter, /final class Free_Library_Group_Adapter/);
    assert.match(groupAdapter, /public static function user_group_ids\(/);
    assert.match(membershipAdapter, /public static function is_approved_principal\(/);
    assert.match(directoryAdapter, /final class Free_Library_Directory_Adapter/);
    assert.match(directoryAdapter, /public static function preferred_avatar_url\(/);
    assert.match(featureRegistry, /final class Free_Library_Feature_Registry/);
    assert.match(featureRegistry, /const\s+SCHEMA_VERSION\s*=\s*1\s*;/);
    assert.match(featureRegistry, /public static function get_diagnostic_snapshot\(\)/);
    assert.match(policyContract, /final class Free_Library_Policy_Contract/);
    assert.match(policyService, /final class Free_Library_Policy_Service/);
    assert.match(policyService, /public static function begin_anonymous_index_query/);
    assert.match(policyService, /public static function begin_collection_discovery/);
    assert.match(policyService, /public static function decide_collection_metadata_view/);
    assert.match(anonymousIndexQuerySpec, /final class Free_Library_Anonymous_Index_Query_Spec/);
    assert.match(anonymousIndexQuerySpec, /const\s+MAX_MARKER_ROWS\s*=\s*10000\s*;/);
    assert.doesNotMatch(
        anonymousIndexQuerySpec,
        /get_current_user_id|current_user_can|IARF_LMS_Library_Gateway/,
    );
    assert.match(collectionDiscoveryScope, /final class Free_Library_Collection_Discovery_Scope/);
    assert.match(collectionDiscoveryScope, /public function initial_predicates\(\)/);
    assert.doesNotMatch(collectionDiscoveryScope, /sharing_token|share_token/);
    assert.match(policyService, /public static function allows_legacy_item_access\(/);
    assert.match(policyService, /private static function evaluate_legacy_item_access\(/);
    assert.doesNotMatch(policyService, /free_library_can_user_access_item\s*\(/);
    assert.match(policyObservability, /final class Free_Library_Policy_Observability/);
    assert.match(policyObservability, /const\s+SCHEMA_VERSION\s*=\s*1\s*;/);
    assert.match(policyObservability, /public static function summarize\(/);
    assert.match(policyService, /public static function decide_item_metadata_view/);
    assert.match(policyContract, /const\s+SCHEMA_VERSION\s*=\s*1\s*;/);
    assert.match(configurationContract, /final class Free_Library_Configuration_Contract/);
    assert.match(configurationContract, /const\s+SCHEMA_VERSION\s*=\s*1\s*;/);
    assert.match(lmsClassifier, /final class Free_Library_LMS_Projection_Classifier/);
    assert.match(lmsAdapter, /final class Free_Library_LMS_Adapter/);
    assert.match(lmsAdapter, /const\s+CONTRACT_VERSION\s*=\s*1\s*;/);
    assert.match(lmsAuthoringAdapter, /final class Free_Library_LMS_Authoring_Adapter/);
    assert.match(lmsAuthoringAdapter, /const\s+CONTRACT_VERSION\s*=\s*1\s*;/);
    assert.match(externalMediaCleanup, /final class Free_Library_External_Media_Cleanup/);
    assert.doesNotMatch(plugin, /Free_Library_Policy_Contract::/);
    assert.doesNotMatch(plugin, /Free_Library_Policy_Service::/);
    assert.doesNotMatch(plugin, /Free_Library_Configuration_Contract::/);
    assert.doesNotMatch(plugin, /Free_Library_Capability_Adoption_Plan::/);
    assert.doesNotMatch(plugin, /Free_Library_Policy_Observability::/);

    const temporaryRoot = await mkdtemp(join(tmpdir(), 'free-library-package-'));
    const archivePath = join(temporaryRoot, 'free-library.zip');
    const pluginRoot = fileURLToPath(new URL('free-library/', root));
    const ignoredAssistantStateDirectory = join(pluginRoot, '.serena');
    const ignoredAssistantStateMarker = join(
        ignoredAssistantStateDirectory,
        `packaging-regression-${process.pid}.txt`,
    );
    // Sensitive-looking files the exclusion contract must keep out.
    const excludedSensitiveMarkers = ['pem', 'sql', 'sqlite'].map((extension) =>
        join(pluginRoot, `packaging-regression-${process.pid}.${extension}`),
    );
    const excludedEnvironmentMarker = join(pluginRoot, `.env.packaging-regression-${process.pid}`);
    const packagingSymlink = join(pluginRoot, `packaging-regression-${process.pid}.link`);
    await mkdir(ignoredAssistantStateDirectory, { recursive: true, mode: 0o700 });
    await writeFile(ignoredAssistantStateMarker, 'ignored assistant state must never ship\n', {
        mode: 0o600,
    });
    for (const marker of [...excludedSensitiveMarkers, excludedEnvironmentMarker]) {
        await writeFile(marker, 'synthetic packaging exclusion fixture\n', { mode: 0o600 });
    }
    try {
        const builderPath = fileURLToPath(new URL('scripts/build-release-archive.sh', root));
        const { stdout: buildOutput } = await execFile('bash', [builderPath, archivePath], {
            cwd: fileURLToPath(root),
            env: { ...process.env, ZIPOPT: '-D' },
        });
        assert.match(buildOutput, /Verified Carlina Library release archive:/);
        await assert.rejects(
            execFile('bash', [builderPath, archivePath], { cwd: fileURLToPath(root) }),
            (error) => /Refusing to overwrite existing release archive/.test(error.stderr),
            'the shared builder must not overwrite an archive unless explicitly requested',
        );
        await symlink('free-library.php', packagingSymlink);
        await assert.rejects(
            execFile('bash', [builderPath, archivePath, '--replace'], {
                cwd: fileURLToPath(root),
            }),
            (error) =>
                /Release archive normalization failed|Release archive contains a symlink/.test(
                    error.stderr,
                ),
            'a symlink in the source tree must fail the build instead of being followed',
        );
        await rm(packagingSymlink, { force: true });

        const { stdout: archiveListing } = await execFile('unzip', ['-Z1', archivePath]);
        assert.match(
            archiveListing,
            /^free-library\/includes\/core\/class-free-library-installation-context\.php$/m,
        );
        assert.match(
            archiveListing,
            /^free-library\/includes\/core\/class-free-library-capability-contract\.php$/m,
        );
        assert.match(
            archiveListing,
            /^free-library\/includes\/core\/class-free-library-capability-adoption-plan\.php$/m,
        );
        assert.match(
            archiveListing,
            /^free-library\/includes\/core\/class-free-library-membership-adapter\.php$/m,
        );
        assert.match(
            archiveListing,
            /^free-library\/includes\/core\/class-free-library-group-adapter\.php$/m,
        );
        assert.match(
            archiveListing,
            /^free-library\/includes\/core\/class-free-library-directory-adapter\.php$/m,
        );
        assert.match(
            archiveListing,
            /^free-library\/includes\/core\/class-free-library-feature-registry\.php$/m,
        );
        assert.match(
            archiveListing,
            /^free-library\/includes\/core\/class-free-library-policy-contract\.php$/m,
        );
        assert.match(
            archiveListing,
            /^free-library\/includes\/core\/class-free-library-durable-job-execution-contract\.php$/m,
        );
        assert.match(
            archiveListing,
            /^free-library\/includes\/core\/class-free-library-durable-job-executor\.php$/m,
        );
        assert.match(
            archiveListing,
            /^free-library\/includes\/core\/class-free-library-policy-service\.php$/m,
        );
        assert.match(
            archiveListing,
            /^free-library\/includes\/core\/class-free-library-anonymous-index-query-spec\.php$/m,
        );
        assert.match(
            archiveListing,
            /^free-library\/includes\/core\/class-free-library-collection-discovery-scope\.php$/m,
        );
        assert.match(
            archiveListing,
            /^free-library\/includes\/core\/class-free-library-policy-observability\.php$/m,
        );
        assert.match(
            archiveListing,
            /^free-library\/includes\/core\/class-free-library-configuration-contract\.php$/m,
        );
        assert.match(
            archiveListing,
            /^free-library\/includes\/core\/class-free-library-lms-projection-classifier\.php$/m,
        );
        assert.match(
            archiveListing,
            /^free-library\/includes\/core\/class-free-library-lms-adapter\.php$/m,
        );
        assert.match(
            archiveListing,
            /^free-library\/includes\/core\/class-free-library-lms-authoring-adapter\.php$/m,
        );
        assert.match(
            archiveListing,
            /^free-library\/includes\/services\/class-free-library-external-media-cleanup\.php$/m,
        );
        for (const publicReleaseEntry of [
            'free-library/LICENSE',
            'free-library/THIRD_PARTY_NOTICES.md',
            'free-library/third-party-components.json',
            'free-library/licenses/pdfjs-dist-Apache-2.0.txt',
            'free-library/licenses/lucide-react-ISC-MIT.txt',
            'free-library/licenses/tailwindcss-MIT.txt',
            'free-library/build/reader-fonts/manifest.json',
            'free-library/build/reader-fonts/literata-LICENSE.txt',
            'free-library/build/reader-fonts/source-serif-4-LICENSE.txt',
            'free-library/build/reader-fonts/atkinson-hyperlegible-LICENSE.txt',
            'free-library/build/reader-fonts/lexend-LICENSE.txt',
            'free-library/build/reader-fonts/opendyslexic-LICENSE.txt',
        ]) {
            assert.ok(
                archiveListing.split('\n').includes(publicReleaseEntry),
                `release archive omitted ${publicReleaseEntry}`,
            );
        }
        assert.match(
            archiveListing,
            /^free-library\/vendor\/ralouphie\/getallheaders\/src\/getallheaders\.php$/m,
            'development-source exclusions must not remove Composer package source trees',
        );
        assert.doesNotMatch(archiveListing, /^free-library\/src(?:\/|$)/m);
        assert.doesNotMatch(archiveListing, /(?:^|\/)graphify-out(?:\/|$)/m);
        assert.doesNotMatch(archiveListing, /(?:^|\/)vendor\/composer\/tmp-[^/]*$/m);
        assert.doesNotMatch(archiveListing, /(?:^|\/)\.env(?:\.[^/]*)?$/m);
        assert.doesNotMatch(archiveListing, /(?:^|\/)\.serena(?:\/|$)/m);
        assert.doesNotMatch(archiveListing, /packaging-regression-/m);

        const { stdout: archivedContext } = await execFile('unzip', [
            '-p',
            archivePath,
            'free-library/includes/core/class-free-library-installation-context.php',
        ]);
        assert.match(archivedContext, /final class Free_Library_Installation_Context/);

        const { stdout: archivedCapabilityContract } = await execFile('unzip', [
            '-p',
            archivePath,
            'free-library/includes/core/class-free-library-capability-contract.php',
        ]);
        assert.match(archivedCapabilityContract, /final class Free_Library_Capability_Contract/);

        const { stdout: archivedCapabilityAdoptionPlan } = await execFile('unzip', [
            '-p',
            archivePath,
            'free-library/includes/core/class-free-library-capability-adoption-plan.php',
        ]);
        assert.match(
            archivedCapabilityAdoptionPlan,
            /final class Free_Library_Capability_Adoption_Plan/,
        );

        const { stdout: archivedMembershipAdapter } = await execFile('unzip', [
            '-p',
            archivePath,
            'free-library/includes/core/class-free-library-membership-adapter.php',
        ]);
        assert.match(archivedMembershipAdapter, /final class Free_Library_Membership_Adapter/);

        const { stdout: archivedGroupAdapter } = await execFile('unzip', [
            '-p',
            archivePath,
            'free-library/includes/core/class-free-library-group-adapter.php',
        ]);
        assert.match(archivedGroupAdapter, /final class Free_Library_Group_Adapter/);

        const { stdout: archivedDirectoryAdapter } = await execFile('unzip', [
            '-p',
            archivePath,
            'free-library/includes/core/class-free-library-directory-adapter.php',
        ]);
        assert.match(archivedDirectoryAdapter, /final class Free_Library_Directory_Adapter/);

        const { stdout: archivedFeatureRegistry } = await execFile('unzip', [
            '-p',
            archivePath,
            'free-library/includes/core/class-free-library-feature-registry.php',
        ]);
        assert.match(archivedFeatureRegistry, /final class Free_Library_Feature_Registry/);

        const { stdout: archivedPolicyContract } = await execFile('unzip', [
            '-p',
            archivePath,
            'free-library/includes/core/class-free-library-policy-contract.php',
        ]);
        assert.match(archivedPolicyContract, /final class Free_Library_Policy_Contract/);



        const { stdout: archivedDurableJobExecutor } = await execFile('unzip', [
            '-p',
            archivePath,
            'free-library/includes/core/class-free-library-durable-job-executor.php',
        ]);
        assert.match(archivedDurableJobExecutor, /final class Free_Library_Durable_Job_Executor/);

        const { stdout: archivedDurableJobExecutionContract } = await execFile('unzip', [
            '-p',
            archivePath,
            'free-library/includes/core/class-free-library-durable-job-execution-contract.php',
        ]);
        assert.match(
            archivedDurableJobExecutionContract,
            /final class Free_Library_Durable_Job_Execution_Contract/,
        );
























        const { stdout: archivedPolicyService } = await execFile('unzip', [
            '-p',
            archivePath,
            'free-library/includes/core/class-free-library-policy-service.php',
        ]);
        assert.match(archivedPolicyService, /final class Free_Library_Policy_Service/);

        const { stdout: archivedAnonymousIndexQuerySpec } = await execFile('unzip', [
            '-p',
            archivePath,
            'free-library/includes/core/class-free-library-anonymous-index-query-spec.php',
        ]);
        assert.match(
            archivedAnonymousIndexQuerySpec,
            /final class Free_Library_Anonymous_Index_Query_Spec/,
        );

        const { stdout: archivedCollectionDiscoveryScope } = await execFile('unzip', [
            '-p',
            archivePath,
            'free-library/includes/core/class-free-library-collection-discovery-scope.php',
        ]);
        assert.match(
            archivedCollectionDiscoveryScope,
            /final class Free_Library_Collection_Discovery_Scope/,
        );

        const { stdout: archivedConfigurationContract } = await execFile('unzip', [
            '-p',
            archivePath,
            'free-library/includes/core/class-free-library-configuration-contract.php',
        ]);
        assert.match(
            archivedConfigurationContract,
            /final class Free_Library_Configuration_Contract/,
        );

        const { stdout: archivedLmsClassifier } = await execFile('unzip', [
            '-p',
            archivePath,
            'free-library/includes/core/class-free-library-lms-projection-classifier.php',
        ]);
        assert.match(archivedLmsClassifier, /final class Free_Library_LMS_Projection_Classifier/);

        const { stdout: archivedLmsAdapter } = await execFile('unzip', [
            '-p',
            archivePath,
            'free-library/includes/core/class-free-library-lms-adapter.php',
        ]);
        assert.match(archivedLmsAdapter, /final class Free_Library_LMS_Adapter/);

        const { stdout: archivedExternalMediaCleanup } = await execFile('unzip', [
            '-p',
            archivePath,
            'free-library/includes/services/class-free-library-external-media-cleanup.php',
        ]);
        assert.match(
            archivedExternalMediaCleanup,
            /final class Free_Library_External_Media_Cleanup/,
        );
    } finally {
        await rm(ignoredAssistantStateMarker, { force: true });
        await rmdir(ignoredAssistantStateDirectory).catch(() => {});
        for (const marker of [...excludedSensitiveMarkers, excludedEnvironmentMarker]) {
            await rm(marker, { force: true });
        }
        await rm(packagingSymlink, { force: true });
        await rm(temporaryRoot, { recursive: true, force: true });
    }
});

test('packaged migration rehearsal pins and verifies WordPress, PHP, and database rows', async () => {
    const compose = await readFile(
        new URL('tests/integration/migration-rehearsal.compose.yml', root),
        'utf8',
    );
    const php85Compose = await readFile(
        new URL('tests/integration/migration-rehearsal.php85.compose.yml', root),
        'utf8',
    );
    const mariaDbCompose = await readFile(
        new URL('tests/integration/migration-rehearsal.mariadb.compose.yml', root),
        'utf8',
    );
    const wp69Compose = await readFile(
        new URL('tests/integration/migration-rehearsal.wp69.compose.yml', root),
        'utf8',
    );
    const browserCompose = await readFile(
        new URL('tests/integration/migration-rehearsal.browser.compose.yml', root),
        'utf8',
    );
    const wp69Dockerfile = await readFile(
        new URL('tests/integration/wordpress-6.9.6.Dockerfile', root),
        'utf8',
    );
    const runner = await readFile(
        new URL('tests/integration/run-migration-rehearsal.sh', root),
        'utf8',
    );
    const currentSchemaFixtures = await Promise.all(
        [
            'source-registry-rehearsal.php',
        ].map((fixture) => readFile(new URL(`tests/fixtures/migration/${fixture}`, root), 'utf8')),
    );
    const browserRunner = await readFile(
        new URL('tests/integration/run-browser-smoke.mjs', root),
        'utf8',
    );
    const browserFixture = await readFile(
        new URL('tests/fixtures/browser/browser-smoke-fixture.php', root),
        'utf8',
    );
    const applicationCss = await readFile(new URL('src/index.css', root), 'utf8');
    const packageJson = JSON.parse(await readFile(new URL('package.json', root), 'utf8'));

    assert.match(
        compose,
        /wordpress:7\.1\.3-php8\.2-apache@sha256:ebfc4b47343dec0494d947b87ff5fb557645552f1831bece71cb73ac3789b03e/,
    );
    assert.match(
        compose,
        /wordpress:cli-2\.12\.0-php8\.2@sha256:837d55d02196b5f4c92d236317c6d089ab1471348b31d1708888d444a0390979/,
    );
    assert.match(
        php85Compose,
        /wordpress:7\.1\.3-php8\.5-apache@sha256:c12bed9c5af9d76261221c2af3a6216a074dd80b4fc2459588b3cbf2dd8e1798/,
    );
    assert.match(
        php85Compose,
        /wordpress:cli-2\.12\.0-php8\.5@sha256:c2685291859c333b38afdbf882c5b9abdc0423703f3a8c6539bfd5ee3e7e2656/,
    );
    assert.match(
        mariaDbCompose,
        /mariadb:10\.11\.18-jammy@sha256:8020e05c4c498d06c87f0a1db010eb79bd6f8fb30e9b763d4690c34ce1e61008/,
    );
    assert.doesNotMatch(compose, /image: \$\{/);
    assert.doesNotMatch(php85Compose, /image: \$\{/);
    assert.doesNotMatch(mariaDbCompose, /image: \$\{/);
    assert.doesNotMatch(browserCompose, /image:/);
    assert.doesNotMatch(compose, /\.\.\/\.\.\/free-library:/);
    assert.doesNotMatch(php85Compose, /\.\.\/\.\.\/free-library:/);
    assert.doesNotMatch(mariaDbCompose, /\.\.\/\.\.\/free-library:/);
    assert.doesNotMatch(browserCompose, /\.\.\/\.\.\/free-library:/);
    assert.match(wp69Compose, /image: !reset null/);
    assert.match(wp69Compose, /pull_policy: build/);
    assert.match(wp69Compose, /dockerfile: wordpress-6\.9\.6\.Dockerfile/);
    assert.doesNotMatch(wp69Compose, /ports:/);
    assert.match(
        wp69Dockerfile,
        /FROM wordpress:6\.9-php8\.2-apache@sha256:29a3af5db27d8c1716367575280bbf449cd231ced707daf8ce411895c042ed76/,
    );
    assert.match(
        wp69Dockerfile,
        /ADD --checksum=sha256:9324ca095ff3e51b4a9ab11c01d6fc94fb6eb65a010a3387092153370142187f/,
    );
    assert.match(wp69Dockerfile, /https:\/\/wordpress\.org\/wordpress-6\.9\.6\.tar\.gz/);
    assert.match(wp69Dockerfile, /"6\.9\.6" === \$wp_version/);
    assert.match(wp69Dockerfile, /wp-config-docker\.php/);
    assert.match(wp69Dockerfile, /wordpress\.htaccess/);
    assert.doesNotMatch(wp69Dockerfile, /\b(?:COPY|curl|wget)\b/);
    assert.match(runner, /migration-rehearsal\.php85\.compose\.yml/);
    assert.match(runner, /migration-rehearsal\.mariadb\.compose\.yml/);
    assert.match(runner, /migration-rehearsal\.wp69\.compose\.yml/);
    assert.match(runner, /migration-rehearsal\.browser\.compose\.yml/);
    assert.match(runner, /compose_args\+=\(--file "\$\{compose_override_file\}"\)/);
    assert.match(runner, /verify_php_runtime_pair/);
    assert.match(runner, /verify_database_runtime/);
    assert.match(runner, /verify_wordpress_runtime/);
    assert.match(runner, /FL_MIGRATION_REHEARSAL_WORDPRESS:-wp7\.1/);
    assert.match(runner, /WORDPRESS_VERSION='7\.1\.3'/);
    assert.match(runner, /class_exists\("Free_Library"\)/);
    assert.match(runner, /DB_DUMP_CLIENT='mariadb-dump'/);
    assert.match(runner, /cat \/proc\/1\/comm/);
    assert.match(runner, /mysqld\|mariadbd/);
    assert.match(runner, /label=com\.docker\.compose\.project=\$\{PROJECT\}/);
    assert.match(runner, /docker image ls --quiet "\$\{PROJECT\}-wordpress"/);
    assert.match(runner, /for attempt in 1 2 3/);
    assert.match(runner, /down --volumes --remove-orphans --rmi local/);
    for (const fixture of currentSchemaFixtures) {
        assert.match(fixture, /14 === .*schema_version/s);
        assert.match(fixture, /30 === count\( \$tables \)/);
        assert.doesNotMatch(fixture, /requires .*schema-v(?:9|10|11|12)/i);
    }
    assert.match(browserCompose, /host_ip: 127\.0\.0\.1/);
    assert.match(browserCompose, /published: (["'])0\1/);
    assert.doesNotMatch(browserCompose, /(?:^|\n)\s*db:\s*\n[\s\S]*?ports:/);
    assert.match(runner, /FL_MIGRATION_REHEARSAL_BROWSER:-none/);
    assert.match(runner, /none\|chromium/);
    assert.match(runner, /FL_MIGRATION_REHEARSAL_SCOPE:-full/);
    assert.match(runner, /full\|editor-save/);
    assert.match(runner, /The editor-save scope requires the packaged Chromium journey/);
    assert.match(
        runner,
        /if \[ "\$\{REHEARSAL_SCOPE\}" = 'full' \]; then\s+if ! rehearse_source_registry/,
    );
    assert.match(
        packageJson.scripts['test:editor-save:browser'],
        /FL_MIGRATION_REHEARSAL_SCOPE=editor-save/,
    );
    assert.match(runner, /compose port wordpress 80/);
    assert.match(runner, /\^127\\\.0\\\.0\\\.1:\[0-9\]\+\$/);
    assert.match(runner, /--url="\$\{SITE_URL\}"/);
    assert.match(runner, /get_permalink\( \(int\) get_option\( "free_library_page_id"/);
    assert.match(runner, /curl --fail --silent --show-error "\$\{SITE_URL\}\/wp-json\/"/);
    assert.match(runner, /node "\$\{BROWSER_RUNNER\}" "\$\{catalogue_url\}"/);
    assert.match(browserRunner, /catalogueUrl\.hostname,\s*['"]127\.0\.0\.1['"]/);
    assert.match(browserRunner, /context\.route\(\s*['"]\*\*\/\*['"]/);
    assert.match(browserRunner, /unexpectedExternalRequests/);
    assert.match(browserRunner, /context\.tracing\.start/);
    assert.match(browserRunner, /failure\.png/);
    assert.match(browserRunner, /trace\.zip/);
    assert.match(browserRunner, /chmod\(\s*artifactDirectory,\s*0o700\s*\)/);
    assert.match(browserRunner, /#free-library-app-root/);
    assert.match(browserRunner, /EXPECTED_CATALOGUE_NAME\s*=\s*'Carlina Library'/);
    assert.match(browserRunner, /name: EXPECTED_CATALOGUE_NAME, level: 1, exact: true/);
    assert.match(browserRunner, /freeLibraryInitialState/);
    assert.match(browserRunner, /freeLibrarySettings/);
    assert.match(browserFixture, /Browser smoke catalogue item/);
    assert.match(browserFixture, /update_option\( 'free_library_page_id'/);
    assert.match(browserFixture, /'access_level'\s*=>\s*'public'/);
    assert.match(browserFixture, /'lms_mode'\s*=>\s*0/);
    assert.match(browserFixture, /'slug'\s*=>\s*'browser-smoke-book'/);
    assert.match(browserFixture, /'is_subsidiary'\s*=>\s*0/);
    assert.match(browserFixture, /'show_in_catalogue'\s*=>\s*1/);
    assert.match(browserFixture, /term_relationships/);
    assert.match(browserFixture, /Free_Library_Item_Read_Service/);
    assert.match(browserFixture, /free_library_bump_public_cache_version\(\)/);
    assert.doesNotMatch(browserFixture, /https?:\/\//);
    assert.doesNotMatch(applicationCss, /@import\s+url\(\s*['"]?https?:\/\//i);
    assert.equal(packageJson.devDependencies['@playwright/test'], '1.66.0');
    assert.equal(
        packageJson.scripts['test:browser-smoke'],
        'playwright install chromium && FL_MIGRATION_REHEARSAL_BROWSER=chromium bash tests/integration/run-migration-rehearsal.sh',
    );
    assert.equal(
        packageJson.scripts['test:migration-rehearsal:php85'],
        'FL_MIGRATION_REHEARSAL_RUNTIME=php8.5 bash tests/integration/run-migration-rehearsal.sh',
    );
    assert.equal(
        packageJson.scripts['test:migration-rehearsal:mariadb'],
        'FL_MIGRATION_REHEARSAL_DATABASE=mariadb10.11 bash tests/integration/run-migration-rehearsal.sh',
    );
    assert.equal(
        packageJson.scripts['test:migration-rehearsal:wp69'],
        'FL_MIGRATION_REHEARSAL_WORDPRESS=wp6.9 bash tests/integration/run-migration-rehearsal.sh',
    );
});

test('build portability policy rejects workstation paths without flagging a bare virtual home', () => {
    const forbiddenFixtures = [
        'file:///tmp/project/module.js',
        '/home/release',
        '/home/web_user',
        '/home/release/',
        '/home/web_user/',
        '/home/web_user/project/module.js',
        '/home/release/Projects/library/module.js',
        '/root/project/module.js',
        '/Users/release/project/module.js',
        'C:\\Users\\release\\project\\module.js',
        'notHOME:"/home/web_user"',
        'myHOME:"/home/web_user"',
        'obj.HOME=/home/web_user',
    ];

    for (const fixture of forbiddenFixtures) {
        assert.ok(
            findBuildPortabilityViolations(fixture).length > 0,
            `expected workstation path to be rejected: ${fixture}`,
        );
    }

    assert.deepEqual(findBuildPortabilityViolations('HOME=/home/web_user'), []);
    assert.deepEqual(findBuildPortabilityViolations('env={HOME:"/home/web_user"}'), []);
    assert.ok(findBuildPortabilityViolations('HOME=/home/web_user/project').length > 0);
    assert.ok(findBuildPortabilityViolations('env={HOME:"/home/web_user/project"}').length > 0);
});

test('Composer metadata pins the reviewed production-compatible dependency graph', async () => {
    const composerJsonSource = await readFile(new URL('free-library/composer.json', root), 'utf8');
    const composerLockSource = await readFile(new URL('free-library/composer.lock', root), 'utf8');
    const composerJson = JSON.parse(composerJsonSource);
    const composerLock = JSON.parse(composerLockSource);

    assert.equal(composerJson.name, 'lukaszliniewicz/carlina-library');
    assert.equal(composerJson.type, 'wordpress-plugin');
    assert.match(composerJson.description, /Carlina Library WordPress plugin/);
    assert.deepEqual(composerJson.require, {
        php: '>=8.2',
        'google/apiclient': '^2.15',
        'guzzlehttp/guzzle': '^7.9',
        'psr/cache': '^2.0 || ^3.0',
    });
    assert.deepEqual(composerJson.scripts, {
        'pre-autoload-dump': 'Google\\Task\\Composer::cleanup',
    });
    assert.deepEqual(composerJson.extra['google/apiclient-services'], ['Drive', 'YouTube']);
    assert.equal(composerLock['content-hash'], 'f5500e5a780f57fbb61605e6700d7d3c');
    assert.equal(
        createHash('sha256').update(composerLockSource).digest('hex'),
        'c9b8bc492f0eea93f50608029fab0f606e50d9725b390a72d3bc4172b4a2b076',
        'the reviewed lock must not drift without updating the dependency contract',
    );

    const expectedVersions = {
        'firebase/php-jwt': 'v7.3.1',
        'google/apiclient': 'v2.20.3',
        'google/apiclient-services': 'v0.470.0',
        'google/auth': 'v1.56.1',
        'guzzlehttp/guzzle': '7.19.1',
        'guzzlehttp/promises': '2.6.2',
        'guzzlehttp/psr7': '2.13.8',
        'monolog/monolog': '3.14.0',
        'psr/cache': '3.0.0',
        'psr/http-client': '1.0.3',
        'psr/http-factory': '1.1.0',
        'psr/http-message': '2.0',
        'psr/log': '3.0.2',
        'ralouphie/getallheaders': '3.0.3',
        'symfony/deprecation-contracts': 'v3.8.1',
        'symfony/polyfill-php80': 'v1.43.0',
    };
    const lockedVersions = Object.fromEntries(
        composerLock.packages.map((entry) => [entry.name, entry.version]),
    );
    assert.deepEqual(lockedVersions, expectedVersions);

    const googleClient = composerLock.packages.find((entry) => entry.name === 'google/apiclient');
    assert.equal(googleClient.require.php, '^8.1');
    assert.equal(googleClient.dist.reference, '11f6b845bc044f44b5ffff3c03e008afcf3829af');
});

for (const script of scripts) {
    test(`${script} builds and verifies an immutable Composer runtime`, async (t) => {
        const source = await readOperationsFile(script, fileURLToPath(root));
        if (source === null) {
            t.skip(`${script} is not present in this checkout or the operations checkout`);
            return;
        }

        assert.match(source, /Where-Object \{ \$_\.Name -cne 'vendor' \}/);
        assert.match(
            source,
            /composerCommand\.Source[^\r\n]+install[^\r\n]+--working-dir=\$[Pp]ackageRoot/,
        );
        assert.match(source, /--no-dev/);
        assert.match(source, /--no-plugins/);
        assert.match(source, /COMPOSER_PROCESS_TIMEOUT\s*=\s*'900'/);
        assert.match(source, /Remove-Item Env:\\COMPOSER_PROCESS_TIMEOUT/);
        assert.doesNotMatch(source, /install[^\r\n]+--no-scripts/);
        assert.match(source, /verify-library-runtime\.php/);
        assert.match(
            source,
            /composerCommand\.Source[^\r\n]+audit[^\r\n]+--locked[^\r\n]+--no-dev/,
        );
        assert.match(source, /check-platform-reqs/);
        assert.match(source, /Get-FileHash[^\r\n]+SHA256/);
        assert.match(source, /sha256sum --check --status/);
        assert.match(source, /test -r "`\$root\/composer\.lock"/);
        assert.match(source, /test -r "`\$root\/vendor\/composer\/installed\.json"/);
        assert.match(source, /class_exists\('Google_Client'\)/);

        assert.doesNotMatch(source, /cp -a -- .*vendor/);
        assert.doesNotMatch(source, /verified live vendor runtime/);
        assert.doesNotMatch(source, /Composer dependencies are intentionally excluded/);

        const dryRunBoundary = source.indexOf('if ($DryRun)');
        const uploadBoundary = source.indexOf(
            script === 'deploy.ps1' ? 'scp $PackagePath' : 'scp $packagePath',
        );
        assert.ok(
            dryRunBoundary >= 0 && dryRunBoundary < uploadBoundary,
            'dry-run must return before the first remote upload',
        );
        assert.match(source.slice(dryRunBoundary, uploadBoundary), /\breturn\b/);

        const localRuntimeVerification =
            source.indexOf('$RuntimeVerifier') >= 0
                ? source.indexOf('& $phpCommand.Source $RuntimeVerifier $PackageRoot')
                : source.indexOf('& $phpCommand.Source $runtimeVerifier $packageRoot');
        const archiveCreation = source.indexOf('tar -czf');
        const releaseManifestVerification = source.indexOf('Assert-FreeLibraryReleaseManifest');
        assert.ok(localRuntimeVerification >= 0, 'the candidate PHP runtime must be verified');
        if (releaseManifestVerification >= 0) {
            assert.ok(
                releaseManifestVerification < localRuntimeVerification,
                'the release manifest checksum must be verified before the candidate PHP runtime runs',
            );
        } else {
            assert.ok(
                localRuntimeVerification < archiveCreation,
                'the locked runtime must be verified before archive creation',
            );
        }

        const stagingVerification = source.indexOf('assert_release "`$staging"');
        const liveMove = source.indexOf('mv -- "`$plugin" "`$previous"');
        const candidateMove = source.indexOf('mv -- "`$staging" "`$plugin"');
        const liveVerification = source.lastIndexOf('assert_release "`$plugin"');
        const rollbackRemoval = source.lastIndexOf('rm -rf -- "`$previous"');

        assert.ok(
            stagingVerification >= 0 && stagingVerification < liveMove,
            'the complete staged release must be verified before the live runtime is moved',
        );
        assert.ok(
            liveMove < candidateMove,
            'the old runtime must be retained as the rollback tree',
        );
        assert.ok(
            candidateMove < liveVerification,
            'the installed candidate must be verified after the atomic rename',
        );
        assert.ok(
            liveVerification < rollbackRemoval,
            'the rollback runtime must not be removed until the installed candidate is verified',
        );
    });
}

test('production dry run keeps the verified package it reports', async (t) => {
    const production = await readOperationsFile('deploy.ps1', fileURLToPath(root));
    if (production === null) {
        t.skip('deploy.ps1 is not present in this checkout or the operations checkout');
        return;
    }
    const dryRunBranch = production.slice(
        production.indexOf('if ($DryRun) {', production.indexOf('$PackageSha256 =')),
        production.indexOf("$RemotePluginsPath = $RemotePluginsPath.TrimEnd('/')"),
    );
    assert.match(
        dryRunBranch,
        /verified package retained/,
        'the dry-run branch reports a retained package',
    );
    assert.doesNotMatch(dryRunBranch, /Remove-TempRoot/);

    const finallyBlock = production.slice(production.lastIndexOf('} finally {'));
    assert.match(
        finallyBlock,
        /elseif \(\$DryRun -and \(Test-Path \$PackagePath\)\)/,
        'the finally block must keep the package a dry run reported',
    );
});

test('production promotion uses the neutral retained-artifact manifest', async (t) => {
    const production = await readOperationsFile('deploy.ps1', fileURLToPath(root));
    if (production === null) {
        t.skip('deploy.ps1 is not present in this checkout or the operations checkout');
        return;
    }
    const manifestHelper = await readFile(
        new URL('scripts/free-library-release-manifest.ps1', root),
        'utf8',
    );

    assert.match(production, /\[string\] \$CandidateArtifactPath/);
    assert.match(production, /\[string\] \$CandidateReleaseManifestPath/);
    assert.match(production, /GetFullPath\(\$CandidateArtifactPath\)/);
    assert.match(production, /CandidateArtifactPath must be deployed with -SkipBuild/);
    assert.match(production, /Get-FreeLibraryReleaseManifestPath -ArtifactPath \$PackagePath/);
    assert.match(
        production,
        /Read-FreeLibraryReleaseManifest -ManifestPath \$CandidateReleaseManifestPath/,
    );
    assert.match(production, /Assert-FreeLibraryReleaseManifest/);
    assert.doesNotMatch(
        production,
        /iarf_network|Assert-IarfProductionReleaseGate|Complete-IarfProductionReleaseGate/,
    );
    assert.match(production, /if \(\$UsingCandidateArtifact\) \{\s*Remove-TempRoot/);
    assert.match(
        production,
        /if \(-not \$UsingCandidateArtifact\) \{[\s\S]*composerCommand\.Source[^\r\n]+audit/,
    );
    assert.match(
        production,
        /if \(-not \$UsingCandidateArtifact\) \{[\s\S]*composerCommand\.Source[^\r\n]+check-platform-reqs/,
    );
    assert.match(
        production,
        /if \(\$DryRun\) \{\s*Assert-VerifiedProductionBackup\s*\} else \{\s*Assert-VerifiedProductionBackup -Required/,
    );
    assert.match(production, /Production deployment requires -VerifiedDatabaseBackup/);
    assert.match(
        production,
        /if \(\[string\]::IsNullOrWhiteSpace\(\$VerifiedDatabaseBackup\)\) \{[\s\S]*if \(\$Required\) \{/,
    );
    assert.doesNotMatch(production, /Assert-VerifiedProductionBackup\s*\n\s*if \(-not \$DryRun\)/);

    assert.match(manifestHelper, /schema_version = 1/);
    assert.match(manifestHelper, /component = 'free-library'/);
    assert.match(manifestHelper, /environment = 'dev'/);
    assert.match(manifestHelper, /git status --porcelain --untracked-files=all/);
    assert.match(manifestHelper, /-not \[string\]::IsNullOrWhiteSpace\(\$gitStatus\)/);
    assert.match(manifestHelper, /artifact = \[System\.IO\.Path\]::GetFileName/);
    assert.match(manifestHelper, /sha256 = \$Sha256\.ToLowerInvariant\(\)/);
    assert.match(manifestHelper, /source_commit = \$SourceCommit/);
    assert.match(manifestHelper, /source_commit must be lowercase 40-hex or unknown/);
    assert.match(manifestHelper, /deployed_at = \$DeployedAt/);
    assert.match(manifestHelper, /Release manifest checksum does not match/);

    const gateVerification = production.indexOf('Assert-IarfProductionReleaseGate');
    const upload = production.indexOf('scp $PackagePath');
    const remoteVerification = production.indexOf('Remote verification failed');
    assert.equal(gateVerification, -1, 'production must not depend on the sibling schema-2 gate');
    assert.ok(
        remoteVerification >= 0 && remoteVerification < production.length,
        'the exact artifact must be verified after the production swap',
    );
    assert.ok(upload >= 0, 'the retained artifact must still be uploaded');
});

test('development deployment writes a factual sidecar only after exact remote verification', async (t) => {
    const development = await readOperationsFile('deploy-dev.ps1', fileURLToPath(root));
    if (development === null) {
        t.skip('deploy-dev.ps1 is not present in this checkout or the operations checkout');
        return;
    }

    assert.match(development, /Write-FreeLibraryReleaseManifest/);
    assert.match(development, /Get-FreeLibrarySourceCommit/);
    assert.match(development, /free-library-release-manifest\.ps1/);
    assert.match(development, /\$KeepPackage/);
    assert.match(development, /Release manifest written to \$releaseManifestPath/);

    const remoteVerification = development.indexOf('Deployed dev verification failed.');
    const manifestWrite = development.indexOf('Write-FreeLibraryReleaseManifest');
    assert.ok(
        remoteVerification >= 0 && manifestWrite > remoteVerification,
        'the sidecar must be written only after the exact remote runtime check',
    );
});

test('source commit provenance is emitted only for a clean worktree', async () => {
    const temporaryRoot = await mkdtemp(join(tmpdir(), 'free-library-source-commit-'));
    const helperPath = fileURLToPath(new URL('scripts/free-library-release-manifest.ps1', root));
    const quotePowerShell = (value) => `'${value.replaceAll("'", "''")}'`;
    const git = (...args) => execFile('git', args, { cwd: temporaryRoot });

    try {
        await git('init', '--quiet');
        await git('config', 'user.email', 'free-library-test@example.invalid');
        await git('config', 'user.name', 'Free Library Test');
        await writeFile(join(temporaryRoot, 'tracked.txt'), 'clean\n');
        await git('add', 'tracked.txt');
        await git('commit', '--quiet', '-m', 'fixture');

        const { stdout } = await execFile(
            'pwsh',
            [
                '-NoProfile',
                '-Command',
                [
                    '$ErrorActionPreference = "Stop"',
                    `. ${quotePowerShell(helperPath)}`,
                    `$trackedPath = ${quotePowerShell(join(temporaryRoot, 'tracked.txt'))}`,
                    `$untrackedPath = ${quotePowerShell(join(temporaryRoot, 'untracked.txt'))}`,
                    '$clean = Get-FreeLibrarySourceCommit',
                    'Set-Content -LiteralPath $untrackedPath -Value "untracked" -NoNewline',
                    '$untracked = Get-FreeLibrarySourceCommit',
                    'Remove-Item -LiteralPath $untrackedPath -Force',
                    'Set-Content -LiteralPath $trackedPath -Value "modified" -NoNewline',
                    '$tracked = Get-FreeLibrarySourceCommit',
                    '[ordered]@{ clean = $clean; untracked = $untracked; tracked = $tracked } | ConvertTo-Json -Compress',
                ].join('; '),
            ],
            { cwd: temporaryRoot },
        );
        const observations = JSON.parse(stdout.trim());
        const { stdout: fixtureHead } = await git('rev-parse', '--verify', 'HEAD');

        assert.match(
            observations.clean,
            /^[0-9a-f]{40}$/,
            'a clean worktree should expose its lowercase commit provenance',
        );
        assert.equal(
            observations.clean,
            fixtureHead.trim(),
            'clean provenance must match the actual fixture HEAD',
        );
        assert.equal(
            observations.untracked,
            'unknown',
            'an untracked change must suppress commit provenance',
        );
        assert.equal(
            observations.tracked,
            'unknown',
            'a tracked change must suppress commit provenance',
        );
    } finally {
        await rm(temporaryRoot, { recursive: true, force: true });
    }
});

test('source commit provenance is unknown when git cannot run', async () => {
    const emptyPath = await mkdtemp(join(tmpdir(), 'free-library-no-git-'));
    const helperPath = fileURLToPath(new URL('scripts/free-library-release-manifest.ps1', root));
    const quotePowerShell = (value) => `'${value.replaceAll("'", "''")}'`;
    try {
        const { stdout } = await execFile('pwsh', [
            '-NoProfile',
            '-Command',
            [
                '$ErrorActionPreference = "Stop"',
                `. ${quotePowerShell(helperPath)}`,
                `$env:PATH = ${quotePowerShell(emptyPath)}`,
                'Get-FreeLibrarySourceCommit',
            ].join('; '),
        ]);
        assert.equal(
            stdout.trim(),
            'unknown',
            'a missing git executable must not fail the deployment that asks for provenance',
        );
    } finally {
        await rm(emptyPath, { recursive: true, force: true });
    }
});

test('PowerShell release manifest helper generates and rejects tampered metadata', async () => {
    const temporaryRoot = await mkdtemp(join(tmpdir(), 'free-library-release-manifest-'));
    const manifestPath = join(temporaryRoot, 'free-library.tgz.release.json');
    const helperPath = fileURLToPath(new URL('scripts/free-library-release-manifest.ps1', root));
    const quotePowerShell = (value) => `'${value.replaceAll("'", "''")}'`;
    const digest = 'a'.repeat(64);
    const artifactPath = join(temporaryRoot, 'free-library.tgz');

    try {
        const { stdout } = await execFile(
            'pwsh',
            [
                '-NoProfile',
                '-Command',
                [
                    '$ErrorActionPreference = "Stop"',
                    `. ${quotePowerShell(helperPath)}`,
                    `$manifestPath = ${quotePowerShell(manifestPath)}`,
                    `$artifactPath = ${quotePowerShell(artifactPath)}`,
                    `$digest = ${quotePowerShell(digest)}`,
                    "$version = '1.7.21'",
                    "$deployedAt = '2026-08-23T00:00:00.0000000Z'",
                    "Write-FreeLibraryReleaseManifest -ManifestPath $manifestPath -ArtifactPath $artifactPath -Version $version -Sha256 $digest -SourceCommit ('b'.PadLeft(40, 'b')) -DeployedAt $deployedAt | Out-Null",
                    '$originalJson = [System.IO.File]::ReadAllText($manifestPath)',
                    '$manifest = Read-FreeLibraryReleaseManifest -ManifestPath $manifestPath',
                    'Assert-FreeLibraryReleaseManifest -Manifest $manifest -ArtifactPath $artifactPath -Version $version -Sha256 $digest | Out-Null',
                    "$manifest.source_commit = 'unknown'",
                    '[System.IO.File]::WriteAllText($manifestPath, ($manifest | ConvertTo-Json -Depth 4) + [Environment]::NewLine, [System.Text.UTF8Encoding]::new($false))',
                    '$unknownManifest = Read-FreeLibraryReleaseManifest -ManifestPath $manifestPath',
                    'Assert-FreeLibraryReleaseManifest -Manifest $unknownManifest -ArtifactPath $artifactPath -Version $version -Sha256 $digest | Out-Null',
                    "$manifest.source_commit = 'B'.PadLeft(40, 'B')",
                    '[System.IO.File]::WriteAllText($manifestPath, ($manifest | ConvertTo-Json -Depth 4) + [Environment]::NewLine, [System.Text.UTF8Encoding]::new($false))',
                    '$uppercaseManifest = Read-FreeLibraryReleaseManifest -ManifestPath $manifestPath',
                    '$uppercaseMessage = $null',
                    'try { Assert-FreeLibraryReleaseManifest -Manifest $uppercaseManifest -ArtifactPath $artifactPath -Version $version -Sha256 $digest | Out-Null } catch { $uppercaseMessage = $_.Exception.Message }',
                    "$manifest.source_commit = 'b'.PadLeft(40, 'b')",
                    "$manifest.sha256 = 'c'.PadLeft(64, 'c')",
                    '[System.IO.File]::WriteAllText($manifestPath, ($manifest | ConvertTo-Json -Depth 4) + [Environment]::NewLine, [System.Text.UTF8Encoding]::new($false))',
                    '$checksumManifest = Read-FreeLibraryReleaseManifest -ManifestPath $manifestPath',
                    '$checksumMessage = $null',
                    'try { Assert-FreeLibraryReleaseManifest -Manifest $checksumManifest -ArtifactPath $artifactPath -Version $version -Sha256 $digest | Out-Null } catch { $checksumMessage = $_.Exception.Message }',
                    '[ordered]@{ original_json = $originalJson; unknown_source_commit = $unknownManifest.source_commit; uppercase_error = $uppercaseMessage; checksum_error = $checksumMessage } | ConvertTo-Json -Compress -Depth 4',
                ].join('; '),
            ],
            { cwd: fileURLToPath(root) },
        );

        const observations = JSON.parse(stdout.trim());
        const manifest = JSON.parse(observations.original_json);
        assert.deepEqual(manifest, {
            schema_version: 1,
            component: 'free-library',
            environment: 'dev',
            artifact: 'free-library.tgz',
            version: '1.7.21',
            sha256: digest,
            source_commit: 'b'.repeat(40),
            deployed_at: '2026-08-23T00:00:00.0000000Z',
        });
        assert.equal(
            observations.unknown_source_commit,
            'unknown',
            'the helper must read and accept unknown source provenance',
        );

        assert.ok(observations.uppercase_error, 'uppercase provenance must be rejected');
        assert.match(
            observations.uppercase_error,
            /source_commit|lowercase 40-hex|provenance/i,
            'uppercase source commit provenance must be rejected',
        );
        assert.ok(observations.checksum_error, 'checksum tampering must be rejected');
        assert.match(
            observations.checksum_error,
            /tamper|checksum|exit code|Release manifest checksum/i,
            'tampering with the sidecar checksum must be rejected',
        );
    } finally {
        await rm(temporaryRoot, { recursive: true, force: true });
    }
});

import assert from 'node:assert/strict';
import { access, readFile } from 'node:fs/promises';
import { constants } from 'node:fs';
import path from 'node:path';
import test from 'node:test';

const root = process.cwd();
const read = (relativePath) => readFile(path.join(root, relativePath), 'utf8');

test('setup assistant is shared with protected frontend management', async () => {
    const webpack = await read('webpack.config.js');
    const settings = await read('free-library/includes/class-free-library-settings.php');
    const setupAssistant = [
        await read('src/setup/SetupAssistant.tsx'),
        await read('src/setup/AdoptionPanel.tsx'),
    ].join('\n');
    const adoptionWorkflow = await read('src/setup/useAdoptionWorkflow.ts');
    const setupTypes = [
        await read('src/setup/types.ts'),
        await read('src/setup/client.ts'),
        await read('src/setup/validators.ts'),
        await read('src/setup/errors.ts'),
    ].join('\n');
    const managementSession = await read('src/utils/managementSession.ts');
    const publicEntry = await read('src/index.tsx');
    const management = await read('src/components/manage/InstallationSetup.tsx');
    const displayFixture = await read('tests/fixtures/eink/entry.tsx');
    const assets = await read('free-library/includes/class-free-library-frontend-assets.php');
    const packageJson = JSON.parse(await read('package.json'));

    assert.match(
        webpack,
        /setup:\s*path\.resolve\(\s*process\.cwd\(\),\s*'src',\s*'setup\.css'\s*\)/,
    );
    assert.match(webpack, /filename:\s*'\[name\]\.js'/);
    assert.match(settings, /<main id="free-library-app-root"/);
    assert.match(settings, /function render_frontend_management/);
    assert.doesNotMatch(settings, /freeLibrarySetupSettings|free-library-setup-root|options\.php/);
    assert.match(management, /<SetupAssistant client=\{client\}/);
    assert.match(management, /settings\.setup_css_url/);
    assert.match(management, /captureManagementOwner/);
    assert.match(assets, /FREE_LIBRARY_PLUGIN_URL \. 'build\/setup\.css'/);
    assert.match(displayFixture, /<InstallationSetup\s*\/>/);
    assert.doesNotMatch(displayFixture, /StandaloneSetup/);
    assert.doesNotMatch(publicEntry, /freeLibrarySetupSettings/);
    assert.doesNotMatch(management, /apiFetch\.use|createNonceMiddleware|options\.path|\/wp\/v2/);
    assert.doesNotMatch(setupTypes, /apiFetch\.use|createNonceMiddleware|options\.path|\/wp\/v2/);
    assert.match(setupTypes, /["']X-WP-Nonce["']/);
    assert.match(setupTypes, /validateManagementBootstrap/);
    assert.match(managementSession, /https?:/);
    assert.match(publicEntry, /NotificationsProvider/);
    assert.match(setupTypes, /installation_context\.replace/);
    assert.match(setupTypes, /setup\/adoption/);
    assert.match(setupTypes, /catalogue-page-candidates/);
    assert.match(setupTypes, /prepare-catalogue-page/);
    assert.match(setupTypes, /apply-catalogue-page/);
    assert.match(setupTypes, /rollback-catalogue-page/);
    assert.match(setupTypes, /resume-catalogue-page/);
    assert.match(setupTypes, /installation_adoption\.preview/);
    assert.match(setupTypes, /installation_adoption\.confirm/);
    assert.match(setupTypes, /installation_adoption\.apply_visibility/);
    assert.match(setupTypes, /installation_adoption\.rollback_visibility/);
    assert.match(setupTypes, /installation_adoption\.archive_drifted/);
    assert.match(setupTypes, /installation_adoption\.finalize/);
    assert.match(setupTypes, /installation_adoption\.resume_visibility/);
    assert.match(setupTypes, /getAdoptionStatus/);
    assert.match(setupTypes, /previewAdoption/);
    assert.match(setupTypes, /confirmAdoption/);
    assert.match(setupTypes, /applyAdoptionVisibility/);
    assert.match(setupTypes, /rollbackAdoptionVisibility/);
    assert.match(setupTypes, /archiveDriftedAdoption/);
    assert.match(setupTypes, /finalizeAdoption/);
    assert.match(setupTypes, /resumeAdoptionVisibility/);
    assert.match(setupTypes, /getCataloguePageCandidates/);
    assert.match(setupTypes, /prepareAdoptionCataloguePage/);
    assert.match(setupTypes, /applyAdoptionCataloguePage/);
    assert.match(setupTypes, /rollbackAdoptionCataloguePage/);
    assert.match(setupTypes, /resumeAdoptionCataloguePage/);
    assert.match(setupTypes, /setup_status: ["']configured["']/);
    assert.match(setupTypes, /validateAdoptionConfirmation/);
    assert.match(setupTypes, /validateAdoptionArchiveResult/);
    assert.match(setupTypes, /validateAdoptionFinalizeResult/);
    assert.match(setupAssistant, /status === ["']conflict["']/);
    assert.match(setupAssistant, /aria-live/);
    assert.match(setupAssistant, /Create adoption preview/);
    assert.match(setupAssistant, /Refresh adoption status/);
    assert.match(setupAssistant, /useAdoptionWorkflow/);
    assert.match(adoptionWorkflow, /exposure_choices/);
    assert.match(adoptionWorkflow, /expected_setup_revision/);
    assert.match(adoptionWorkflow, /confirmation_token/);
    assert.match(adoptionWorkflow, /applyAdoptionVisibility/);
    assert.match(adoptionWorkflow, /rollbackAdoptionVisibility/);
    assert.match(setupAssistant, /Prepare one-time visibility confirmation/);
    assert.match(setupAssistant, /Apply visibility settings/);
    assert.match(setupAssistant, /Catalogue page/);
    assert.match(setupAssistant, /Prepare catalogue page choice/);
    assert.match(setupAssistant, /Apply catalogue page change/);
    assert.match(setupAssistant, /Resume interrupted catalogue-page change/);
    assert.match(setupAssistant, /Archive drifted preview|Check and archive stale preview/);
    assert.match(setupAssistant, /Complete adoption/);
    assert.match(setupAssistant, /Close rolled-back adoption/);
    assert.match(adoptionWorkflow, /future rollback and recovery authority/);
    assert.doesNotMatch(setupAssistant, /window\.localStorage|window\.sessionStorage/);
    assert.doesNotMatch(setupAssistant, /\b(alert|confirm|prompt)\s*\(/);
    assert.doesNotMatch(adoptionWorkflow, /window\.localStorage|window\.sessionStorage/);
    assert.doesNotMatch(adoptionWorkflow, /\b(alert|confirm|prompt)\s*\(/);
    assert.doesNotMatch(setupAssistant, /presets\.presets\[presetId\].*label/);
    assert.doesNotMatch(
        setupAssistant,
        /card\.dimension\.replace|<span>\{card\.deferred_reason\}<\/span>/,
    );
    assert.equal(
        packageJson.scripts['test:setup-assistant-ui'],
        'npm run test:unit -- --runTestsByPath src/setup/__tests__/SetupAssistant.test.tsx',
    );

    for (const artifact of [
        'free-library/build/setup.css',
        'free-library/build/setup-rtl.css',
        'free-library/build/index.js',
        'free-library/build/index.asset.php',
    ]) {
        await access(path.join(root, artifact), constants.F_OK);
    }
});

test('setup assistant panel follows appearance tokens in dark and light modes', async () => {
    const setupCss = await read('src/setup.css');
    assert.match(
        setupCss,
        /\.free-library-setup-assistant\s*\{[^}]*border:\s*1px solid var\(--iarf-appearance-border,\s*#dcdcde\)/,
    );
    assert.match(
        setupCss,
        /\.free-library-setup-assistant\s*\{[^}]*background:\s*var\(--iarf-appearance-surface,\s*#fff\)/,
    );
    assert.match(
        setupCss,
        /\.free-library-setup-assistant\s*\{[^}]*color:\s*var\(--iarf-appearance-text,\s*#1d2327\)/,
    );
    assert.match(
        setupCss,
        /\.free-library-setup-assistant\s+:is\(h2, h3, h4, h5, h6\)\s*\{[^}]*color:\s*var\(--iarf-appearance-text,\s*#1d2327\)/,
    );
    assert.match(
        setupCss,
        /\.free-library-setup-help,\s*\.free-library-setup-revision\s*\{[^}]*color:\s*var\(--iarf-appearance-muted,\s*#50575e\)/,
    );
    assert.match(
        setupCss,
        /\.free-library-setup-adoption-recovery\s*\{[^}]*background:\s*var\(--iarf-appearance-warning-surface,\s*#fff8e5\)/,
    );
    assert.doesNotMatch(setupCss, /\bbackground:\s*#(?:fff|f6f7f7|fff8e5)\s*;/);
});

test('setup assistant choice select stays inside its indented block', async () => {
    const setupCss = await read('src/setup.css');
    assert.match(
        setupCss,
        /\.free-library-setup-choice select\s*\{[^}]*width:\s*calc\(100% - 24px\)/,
    );
    assert.match(
        setupCss,
        /\.free-library-setup-choice select\s*\{[^}]*min-width:\s*min\(calc\(100% - 24px\),\s*360px\)/,
    );
});

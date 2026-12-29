import test from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync, readdirSync } from 'node:fs';

const read = (relativePath) => readFileSync(new URL(`../${relativePath}`, import.meta.url), 'utf8');

test('advanced catalogue text editing stays separate from translated editions', () => {
    const panel = read('src/components/form/ItemLocalizationPanel.tsx');
    // Mounted native-envelope cases qualify lazy reads, current source/revisions,
    // workflow acknowledgements, draft recovery and retained accordion state.
    assert.match(panel, /aria-expanded=\{open\}/);
    assert.match(panel, /Side-by-side|grid-cols-1 gap-5 lg:grid-cols-2/);
    assert.match(panel, /Catalogue text translations/);
    assert.match(panel, /This does not translate its files or create another edition/);
    assert.doesNotMatch(panel, /Create translated edition|Open media & content/);
    const bibliography = read('src/components/translation/TranslationBibliographyPanel.tsx');
    assert.match(bibliography, /Translations, editions and rights/);
    assert.match(bibliography, /translation_of=\$\{encodeURIComponent\(String\(itemId\)\)\}/);
    assert.match(bibliography, /Create translated edition/);
    const form = read('src/components/ItemForm.tsx');
    assert.ok(form.indexOf('<ItemLocalizationPanel') > form.indexOf('<WizardProgress'));
    assert.match(form, /Advanced options/);
});

test('ordinary item metadata retains current LMS ownership presentation', () => {
    const readService = read(
        'free-library/includes/services/class-free-library-item-read-service.php',
    );
    // Localization edit rows use their native managed_by field and checked workspace URLs;
    // public/ordinary item ownership fields remain a distinct producer contract.
    assert.match(readService, /\$data\['lms_managed'\]\s*=\s*in_array/);
    assert.match(readService, /'owned', 'ambiguous'/);
});

test('only the choice helper touches the shared content language key', () => {
    const helper = 'components/item-view/contentLanguageChoice.ts';
    const sources = readdirSync(new URL('../src/', import.meta.url), { recursive: true })
        .map((entry) => String(entry).split('\\').join('/'))
        .filter((entry) => /\.(?:ts|tsx|js|jsx)$/.test(entry))
        .filter((entry) => !/(?:^|\/)__tests__\//.test(entry) && entry !== helper);
    assert.ok(sources.length > 50, 'the scan reads the whole source tree');
    const offenders = sources.filter((entry) => {
        const source = read(`src/${entry}`);
        return (
            source.includes('iarf-content-language') ||
            /localStorage\.(?:get|set|remove)Item\(\s*CONTENT_LANGUAGE_KEY/.test(source)
        );
    });
    assert.deepEqual(offenders, []);
});

// Player locale mapping, shared SDK loading, instance ownership, tracks and
// caption policy have behavioral coverage in the item-view Jest fixtures.

test('catalogue and item reads hydrate and correct saved locale state', () => {
    const browse = read('src/components/Browse.tsx');
    const item = read('src/components/ItemView.tsx');
    // Every catalogue read of the shared choice is consent-gated and the theme
    // API wins when it exists; nothing is written on a passive load.
    assert.match(browse, /readContentLanguageChoice\(\)/);
    assert.match(browse, /writeContentLanguageChoice\(/);
    assert.doesNotMatch(browse, /localStorage\.(?:get|set)Item\(\s*'iarf-content-language'/);
    // Catalogue model/formatter and mounted Browse fixtures own locale admission,
    // native labels, current registry lifetimes and optional storage behavior.
    // Mounted item-detail hook tests cover bootstrap identity and locale admission.
    assert.match(item, /availableLanguages\.length > 1 &&/);
    assert.match(item, /Choose the language for this resource\./);
    assert.doesNotMatch(item, /Language fallback:/);
    assert.doesNotMatch(item, /not available in the requested language/);
});

test('standalone video editor exposes separate dub uploads and recut timelines', () => {
    const formats = read('src/components/form/FileFormats.tsx');
    const content = read('src/components/wizard/ContentStep.tsx');
    assert.match(formats, /videoVariantsOnly/);
    assert.match(formats, /Different edit\/timing/);
    assert.match(formats, /version_role: videoVariantsOnly \? 'dub' : 'main'/);
    assert.match(content, /format\.version_role === 'dub'/);
    assert.match(content, /variantPlayerEnabled/);
});

test('administrators can safely enable localization after the controlled migration', () => {
    const settings = read('src/components/manage/LibrarySettings.tsx');
    const offered = read('src/components/manage/WhatIsOffered.tsx');
    const service = read('free-library/includes/services/class-free-library-settings-service.php');
    const assets = read('free-library/includes/class-free-library-frontend-assets.php');
    assert.match(settings, /localizationReady=\{snapshot\.status\.localization_ready\}/);
    assert.match(offered, /!localizationReady && !draft\.localization_enabled/);
    assert.match(offered, /!localizationReady && !draft\.variant_player_enabled/);
    assert.match(service, /free_library_localization_migration_ready/);
    assert.match(service, /'localization_not_ready'/);
    assert.match(
        assets,
        /'localization_ready'\s*=>\s*free_library_localization_migration_ready\(\)/,
    );
    assert.match(assets, /'can_manage_settings'\s*=>\s*current_user_can\( 'manage_options' \)/);
});

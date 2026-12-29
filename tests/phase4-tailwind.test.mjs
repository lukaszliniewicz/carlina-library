import test from 'node:test';
import assert from 'node:assert/strict';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const repoRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const read = (file) => fs.readFileSync(path.join(repoRoot, file), 'utf8');
const packageJson = JSON.parse(read('package.json'));

function readTsxFiles(dir) {
    return fs.readdirSync(path.join(repoRoot, dir), { withFileTypes: true }).flatMap((entry) => {
        const relative = path.join(dir, entry.name);
        if (entry.isDirectory()) {
            return readTsxFiles(relative);
        }
        return entry.isFile() && entry.name.endsWith('.tsx') ? [read(relative)] : [];
    });
}

test('Free Library uses Tailwind 4 with the PostCSS integration', () => {
    assert.match(packageJson.devDependencies.tailwindcss, /^\^?4\./);
    assert.match(packageJson.devDependencies['@tailwindcss/postcss'], /^\^?4\./);

    const postcss = read('postcss.config.js');
    assert.match(postcss, /@tailwindcss\/postcss/);
    assert.doesNotMatch(postcss, /tailwindcss\s*:/);
});

test('Free Library Tailwind CSS imports theme and utilities without Preflight', () => {
    const css = read('src/index.css');

    assert.match(css, /@layer\s+free-library-display,\s*theme,\s*base,\s*components,\s*utilities;/);
    assert.match(css, /@import\s+["']tailwindcss\/theme\.css["']\s+layer\(theme\)/);
    assert.match(
        css,
        /@import\s+["']tailwindcss\/utilities\.css["']\s+layer\(utilities\)\s+source\(none\)/,
    );
    assert.match(css, /@source\s+["']\.\/["']/);
    assert.match(css, /@config\s+["']..\/tailwind\.config\.js["']/);
    assert.doesNotMatch(css, /@tailwind\s+(base|components|utilities)/);
    assert.doesNotMatch(css, /tailwindcss\/preflight|tailwindcss\/base/);
});

test('Free Library app resets are layered below utilities', () => {
    const css = read('src/index.css');
    const baseLayerStart = css.indexOf('@layer base');
    const utilitiesLayerStart = css.indexOf('@layer utilities');
    const componentsLayerStart = css.indexOf('@layer components');
    const boxSizingReset = css.indexOf('.free-library-app-scope *');
    const imageReset = css.indexOf(':where(.free-library-app-scope) img');
    const buttonReset = css.indexOf(':where(.free-library-app-scope) button');
    const buttonComponent = css.indexOf('.free-library-app-scope .button,');

    assert.ok(baseLayerStart >= 0, 'base layer must be present');
    assert.ok(utilitiesLayerStart >= 0, 'utilities layer must be present');
    assert.ok(componentsLayerStart >= 0, 'components layer must be present');
    assert.ok(baseLayerStart < boxSizingReset, 'box-sizing reset must be inside the base layer');
    assert.ok(
        boxSizingReset < utilitiesLayerStart,
        'base reset must close before custom utilities',
    );
    assert.ok(
        baseLayerStart < imageReset && imageReset < utilitiesLayerStart,
        'image reset must be in the base layer so h-full/object utilities can win',
    );
    assert.ok(
        componentsLayerStart < buttonReset,
        'button reset must be inside the components layer',
    );
    assert.ok(
        componentsLayerStart < buttonComponent,
        'button component classes must be inside the components layer',
    );
});

test('Free Library has removed the Tailwind 3 Preflight override config', () => {
    const config = read('tailwind.config.js');

    assert.doesNotMatch(config, /corePlugins/);
});

test('Tailwind candidate extraction is limited to presentation source', () => {
    const css = read('src/index.css');

    assert.match(css, /source\(none\)/);
    assert.match(css, /@source\s+"\.\/"/);
    assert.match(css, /@source\s+not\s+"\.\/\*\*\/__tests__\/\*\*"/);
    assert.match(css, /@source\s+not\s+"\.\/\*\*\/test-fixtures\/\*\*"/);
    assert.match(css, /@source\s+not\s+"\.\/\*\*\/\*TestFixture\.\*"/);
    assert.doesNotMatch(css, /@source[^;]*(free-library\/includes|tests\/)/);
});

test('Free Library search fields use a centered icon slot', () => {
    const searchField = read('src/components/ui/SearchField.tsx');
    const browse = read('src/components/Browse.tsx');
    const catalogueBar = read('src/components/browse/CatalogueBar.tsx');
    const authors = read('src/components/AuthorsList.tsx');
    const authorManager = read('src/components/manage/AuthorManager.tsx');
    const authorPicker = read('src/components/modals/AuthorPickerModal.tsx');
    const savedReadingTab = read('src/components/my-library/SavedReadingTab.tsx');
    const savedBooksTab = read('src/components/my-library/SavedBooksTab.tsx');
    const collectionsTab = read('src/components/my-library/CollectionsTab.tsx');
    const workspaceToolbar = read('src/components/my-library/WorkspaceToolbar.tsx');
    const editCollection = read('src/components/modals/EditCollectionModal.tsx');
    const componentSource = readTsxFiles('src/components').join('\n');

    assert.match(searchField, /absolute\s+inset-y-0\s+(left|start)-0/);
    assert.match(searchField, /flex\s+w-10\s+items-center\s+justify-center/);
    assert.match(searchField, /block\s+w-full\s+!(pl|ps)-10/);
    assert.match(catalogueBar, /import\s+SearchField\s+from\s+['"]\.\.\/ui\/SearchField['"]/);
    assert.match(authors, /import\s+SearchField\s+from\s+['"]\.\/ui\/SearchField['"]/);
    assert.match(authorManager, /import\s+SearchField\s+from\s+['"]\.\.\/ui\/SearchField['"]/);
    assert.match(authorPicker, /import\s+SearchField\s+from\s+['"]\.\.\/ui\/SearchField['"]/);
    assert.match(catalogueBar, /<SearchField[\s\S]*Search library/);
    assert.match(authors, /<SearchField[\s\S]*Find an author/);
    assert.match(authorManager, /<SearchField[\s\S]*Search authors/);
    assert.match(authorPicker, /<SearchField[\s\S]*Search by name/);
    // My Library's lists search through one toolbar, which owns the SearchField.
    assert.match(workspaceToolbar, /import\s+SearchField\s+from\s+['"]\.\.\/ui\/SearchField['"]/);
    assert.match(workspaceToolbar, /<SearchField/);
    assert.match(savedReadingTab, /<WorkspaceToolbar[\s\S]*Search notes & highlights/);
    assert.match(savedBooksTab, /<WorkspaceToolbar[\s\S]*Search My Books/);
    assert.match(collectionsTab, /<WorkspaceToolbar[\s\S]*Search collections/);
    assert.match(editCollection, /<SearchField[\s\S]*Search resources to add/);
    assert.doesNotMatch(browse, /Icon\s+name="search"[\s\S]*absolute\s+left-3/);
    assert.doesNotMatch(authors, /Icon\s+name="search"[\s\S]*absolute\s+left-3/);
    assert.doesNotMatch(authorManager, /Icon\s+name="search"[\s\S]*absolute\s+left-3/);
    assert.doesNotMatch(authorPicker, /Icon\s+name="search"[\s\S]*absolute\s+left-3/);
    assert.doesNotMatch(componentSource, /Icon\s+name="search"[^>]*absolute/);
});

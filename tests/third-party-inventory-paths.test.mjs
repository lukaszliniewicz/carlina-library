import assert from 'node:assert/strict';
import test from 'node:test';
import {
    buildImportantBundledAttribution,
    discoverPdfjsShippedPaths,
} from '../scripts/generate-third-party-inventory.mjs';

test('important bundled attribution paths are derived from current build output and exist', async () => {
    const pdfjs = await discoverPdfjsShippedPaths();
    assert.ok(pdfjs.worker.length > 0, 'pdfjs worker path must be derived from build output');
    assert.ok(
        pdfjs.stylesheets.length > 0,
        'pdfjs stylesheet paths must be derived from build output',
    );
    for (const path of [...pdfjs.worker, ...pdfjs.stylesheets]) {
        assert.match(path, /^build\/(?:pdf\.worker\.[A-Za-z0-9]+\.js|\d+(?:-rtl)?\.css)$/);
    }

    const attribution = await buildImportantBundledAttribution();
    const pdfjsEntry = attribution.find((entry) => entry.component === 'pdfjs-dist');
    assert.ok(pdfjsEntry, 'pdfjs attribution entry must exist');
    assert.deepEqual(pdfjsEntry.shipped_paths, [...pdfjs.worker, ...pdfjs.stylesheets]);
    // The numbers change with every build; both directions of the stylesheet ship.
    assert.ok(pdfjsEntry.shipped_paths.some((path) => /^build\/\d+\.css$/.test(path)));
    assert.ok(pdfjsEntry.shipped_paths.some((path) => /^build\/\d+-rtl\.css$/.test(path)));

    const lucideEntry = attribution.find((entry) => entry.component === 'lucide-react');
    assert.ok(lucideEntry, 'lucide attribution entry must exist');
    assert.ok(
        lucideEntry.shipped_paths.includes('includes/free-library-activity-presentation.php'),
    );
    assert.ok(!lucideEntry.shipped_paths.includes('includes/free-library-helpers.php'));
});

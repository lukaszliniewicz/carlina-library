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
    assert.ok(pdfjsEntry.shipped_paths.includes('build/pdf.worker.1d04ddfc4bfeb5016e76.js'));
    assert.ok(pdfjsEntry.shipped_paths.includes('build/726.css'));
    assert.ok(pdfjsEntry.shipped_paths.includes('build/726-rtl.css'));
    assert.ok(
        !pdfjsEntry.shipped_paths.some(
            (path) => path.includes('86fda56f8fe08cb10bdf') || path.includes('723'),
        ),
    );

    const lucideEntry = attribution.find((entry) => entry.component === 'lucide-react');
    assert.ok(lucideEntry, 'lucide attribution entry must exist');
    assert.ok(
        lucideEntry.shipped_paths.includes('includes/free-library-activity-presentation.php'),
    );
    assert.ok(!lucideEntry.shipped_paths.includes('includes/free-library-helpers.php'));
});

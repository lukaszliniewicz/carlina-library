import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { join, dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const read = (name) => readFileSync(join(root, name), 'utf8');

const shortcode = read('free-library/includes/class-free-library-shortcode.php');
const seedService = read(
    'free-library/includes/services/class-free-library-catalogue-seed-service.php',
);

test('catalogue bootstrap seeds anonymous first-page data without touching failure paths', () => {
    assert.match(shortcode, /catalogue_page_seed\(\)/, 'shortcode computes a catalogue seed');
    assert.match(
        shortcode,
        /Free_Library_Catalogue_Seed_Service::read\(/,
        'seed comes from the anonymous seed service',
    );
    assert.match(
        shortcode,
        /\$context\['filtered'\]/,
        'filtered catalogue requests keep the fetch path',
    );
    assert.match(seedService, /get_current_user_id\(\)/, 'seed declines signed-in principals');
    assert.match(
        seedService,
        /free_library_catalogue_visibility/,
        'seed declines non-public catalogues',
    );
    assert.match(seedService, /'per_page' *=> *10/, 'seed page size matches the client list');
    assert.match(
        seedService,
        /is_recommendation.*=> *0/,
        'seed excludes recommendations like the public catalogue query',
    );
    assert.match(seedService, /fresh_until/, 'seed carries a freshness envelope');
    assert.match(seedService, /seed_version.*=> *2/, 'seed carries the current envelope version');
});

test('signed display URLs bound freshness instead of persisting in page cache', () => {
    assert.match(seedService, /media_cap=/, 'seed inspects capability URLs');
    assert.match(seedService, /FRESH_MARGIN/, 'seed keeps a safety margin below token expiry');
    assert.doesNotMatch(seedService, /DONOTCACHEPAGE/, 'seed never disables page caching');
});

// Client seed, route, language, credential and first-paint behavior is exercised
// in catalogueNavigation/cataloguePageRead, useCatalogueRead and BrowseReads Jest fixtures.

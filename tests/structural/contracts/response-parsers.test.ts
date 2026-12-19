/* eslint-disable prettier/prettier -- The repository Prettier config uses four spaces; the inherited default expects tabs. */
import { readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, test } from '@jest/globals';
import { readEditorItemEnvelope } from '../../../src/components/form/editorItemEnvelope';
import { readLibraryItemPage } from '../../../src/utils/itemListRecords';
import { readCatalogueFacets } from '../../../src/services/catalogueFacets';
import { readDirectoryAuthors } from '../../../src/components/authors-list/records';
import { readCollectionRecord } from '../../../src/components/collection-view/records';

const fixture = (name: string): unknown =>
    JSON.parse(
        readFileSync(
            join(__dirname, '..', '..', 'fixtures', 'contracts', 'responses', `${name}.json`),
            'utf8',
        ),
    );

// The native rehearsal writes these from real registered-route responses, so a
// renamed or retyped server field fails here instead of only in a stub test.
describe('app response contracts', () => {
    test('item read feeds the editor envelope', () => {
        const envelope = readEditorItemEnvelope(fixture('item-read'), 1);
        // The committed shape is read after the sparse visibility patch, so
        // the item is at revision 2.
        expect(envelope.revision).toBe(2);
        expect(envelope.typeId).toBe('9005');
        expect(envelope.categories).toEqual(expect.arrayContaining([9003, 9004]));
        expect(envelope.authors.length).toBeGreaterThan(0);
    });

    test('items list feeds the catalogue page parser', () => {
        const items = readLibraryItemPage(fixture('items-list'));
        expect(items.length).toBeGreaterThan(0);
        expect(items[0]?.id).toBe(1);
    });

    test('facets feed the catalogue facet parser', () => {
        const facets = readCatalogueFacets(fixture('facets'));
        expect(facets.type.map((row) => row.value)).toContain('contract-type');
    });

    test('authors list feeds the author directory parser', () => {
        const authors = readDirectoryAuthors(fixture('authors-list'));
        expect(authors.map((author) => author.id)).toContain(2);
    });

    test('collection read feeds the collection record parser', () => {
        const collection = readCollectionRecord(fixture('collection-read'));
        expect(collection.id).toBe(1);
        expect(collection.title).toBe('Contract Collection');
        expect(collection.visibility).toBe('public');
    });
});

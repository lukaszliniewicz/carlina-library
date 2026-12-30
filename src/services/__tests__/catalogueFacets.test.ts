import { describe, expect, test } from '@jest/globals';
import {
    catalogueDiscoveryParams,
    chosenAuthors,
    facetChoices,
    isCatalogueFacets,
    readCatalogueFacets,
} from '../catalogueFacets';

describe('catalogue facet request and response boundary', () => {
    test('copies only consumed values and counts without retaining mutable response aliases', () => {
        const row = { value: 'book', count: 3, private_extra: 'ignored' };
        const value = {
            type: [row],
            content_category: [],
            language: [],
            author: [{ value: '7', name: 'Ada', count: 0, private_extra: 'ignored' }],
        };
        const model = readCatalogueFacets(value);
        row.count = 99;
        expect(model).toEqual({
            type: [{ value: 'book', count: 3 }],
            content_category: [],
            language: [],
            author: [{ value: '7', name: 'Ada', count: 0 }],
        });
        expect(() => readCatalogueFacets({ type: [] })).toThrow('Invalid catalogue facets');
    });
    test('shares search, recommendation and language semantics without pagination', () => {
        const filters = {
            searchIn: 'title',
            category: 'history',
            type: 'book',
            language: 'de',
            authors: '',
            contentLanguage: 'en',
            includeRecommendations: false,
            drafts: '' as const,
            whose: '' as const,
        };
        expect(
            Object.fromEntries(catalogueDiscoveryParams(filters, 'belief', true, false)),
        ).toEqual({
            search: 'belief',
            search_mode: 'terms',
            search_in: 'title',
            content_category: 'history',
            type: 'book',
            available_in: 'de',
            lang: 'en',
            is_recommendation: '0',
        });
        expect(catalogueDiscoveryParams(filters, '', false, true).get('is_recommendation')).toBe(
            '1',
        );
        expect(catalogueDiscoveryParams(filters, '', false, true).get('available_in')).toBe('de');
        expect(
            catalogueDiscoveryParams(
                { ...filters, includeRecommendations: true },
                '',
                true,
                false,
            ).has('is_recommendation'),
        ).toBe(false);
        expect(
            catalogueDiscoveryParams({ ...filters, authors: '7,12' }, '', true, false).getAll(
                'bibliographic_author_ids[]',
            ),
        ).toEqual(['7', '12']);
        expect(
            catalogueDiscoveryParams({ ...filters, whose: 'shared' }, '', true, false).get('whose'),
        ).toBe('shared');
        expect(catalogueDiscoveryParams(filters, '', true, false).has('whose')).toBe(false);
        const status = (drafts: '' | 'with' | 'only') =>
            catalogueDiscoveryParams({ ...filters, drafts }, '', true, false).get('status');
        expect([status(''), status('with'), status('only')]).toEqual([
            null,
            'with_drafts',
            'draft',
        ]);
    });
    test('does not interpret malformed or failed responses as authoritative empty availability', () => {
        const none = { type: [], content_category: [], language: [], author: [] };
        expect(isCatalogueFacets(none)).toBe(true);
        expect(isCatalogueFacets({ type: [], content_category: [], language: [] })).toBe(false);
        for (const value of [
            null,
            [],
            {},
            { type: [] },
            { ...none, type: [{ value: 'book', count: -1 }] },
            { ...none, type: [{ value: 'book', count: '1' }] },
            { ...none, type: [{ value: 'book', count: 0 }] },
            { ...none, author: [{ value: '7', count: 1 }] },
            { ...none, author: [{ value: '7', name: 'Ada', count: -1 }] },
        ]) {
            expect(isCatalogueFacets(value)).toBe(false);
        }
    });
    test('asks for the people chosen, each once and only by their numbers', () => {
        expect(chosenAuthors('7,12,7,0,-3,x,,1e3, 9')).toEqual(['7', '12']);
        expect(chosenAuthors('')).toEqual([]);
        expect(chosenAuthors(Array.from({ length: 120 }, (_, i) => i + 1).join(','))).toHaveLength(
            100,
        );
    });
    test('selected unavailable and missing vocabulary values remain removable', () => {
        expect(facetChoices([{ value: 'book', count: 3 }], 'book,missing')).toEqual([
            'book',
            'missing',
        ]);
        expect(facetChoices(undefined, 'missing')).toEqual(['missing']);
    });
});

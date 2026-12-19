import { describe, it, expect } from '@jest/globals';
import {
    cataloguePage,
    cataloguePageNumbers,
    catalogueReturnPath,
    normalizeContentLanguage,
    isCatalogueSeed,
    isCatalogueSeedFresh,
} from '../catalogueNavigation';

describe('catalogue navigation URLs', () => {
    it('visits only the visible page links and gap-marker candidates', () => {
        expect(cataloguePageNumbers(1, 1)).toEqual([1]);
        expect(cataloguePageNumbers(8, 1)).toEqual([1, 2, 3, 4, 8]);
        expect(cataloguePageNumbers(12, 6)).toEqual([1, 3, 4, 5, 6, 7, 8, 9, 12]);
        expect(cataloguePageNumbers(1000000, 999998)).toEqual([
            1, 999995, 999996, 999997, 999998, 999999, 1000000,
        ]);
        expect(cataloguePageNumbers(8, 10)).toEqual([1, 7, 8]);
    });

    it('reads only finite positive page numbers', () => {
        expect(cataloguePage('3')).toBe(3);
        for (const value of [null, '', '0', '-2', '1.5', '3abc', '1e3', 'Infinity', '1000000000']) {
            expect(cataloguePage(value)).toBe(1);
        }
    });

    it('preserves catalogue pages and filters without accepting external return destinations', () => {
        expect(catalogueReturnPath('/?fl_page=3&q=freedom&type=book')).toBe(
            '/?fl_page=3&q=freedom&type=book',
        );
        expect(catalogueReturnPath('/recommendations?fl_page=2')).toBe(
            '/recommendations?fl_page=2',
        );
        for (const value of [
            undefined,
            {},
            '//other.test',
            '/\\other.test',
            'https://other.test',
            '/item/private',
            '/?q=x#share_token=secret',
        ]) {
            expect(catalogueReturnPath(value)).toBe('/');
        }
    });
});

describe('catalogue initial data', () => {
    const now = 1790000000;
    const seed = {
        seed_version: 2,
        items: [{ id: 1, title: 'Example' }],
        page: 1,
        pages: 3,
        total: 25,
        lang: 'en',
        fresh_until: now + 60,
    };
    it('normalizes browser languages before the first request', () => {
        expect(normalizeContentLanguage('en-US', ['en', 'de'])).toBe('en');
        expect(normalizeContentLanguage('pt_BR', ['pt', 'pt-BR'])).toBe('pt-BR');
        expect(normalizeContentLanguage('ja-JP', ['en'])).toBe('ja-JP');
    });
    it('accepts only valid page-size-bounded seed records', () => {
        expect(isCatalogueSeed(seed)).toBe(true);
        for (const invalid of [
            { ...seed, seed_version: 1 },
            { ...seed, items: [null] },
            { ...seed, items: Array(11).fill(seed.items[0]) },
            { ...seed, page: 0 },
            { ...seed, items: [{ id: 1 }] },
            { ...seed, total: 1e20 },
        ]) {
            expect(isCatalogueSeed(invalid)).toBe(false);
        }
    });
    it('rejects expired and implausibly future-dated seed data', () => {
        expect(isCatalogueSeedFresh(seed, now)).toBe(true);
        expect(isCatalogueSeedFresh(seed, now + 60)).toBe(false);
        expect(isCatalogueSeedFresh({ fresh_until: now + 7200 }, now)).toBe(false);
        expect(isCatalogueSeedFresh(seed, NaN)).toBe(false);
    });
});

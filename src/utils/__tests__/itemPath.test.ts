import { afterEach, describe, expect, it, jest } from '@jest/globals';
import { matchPath } from 'react-router-dom';
import {
    isItemPath,
    itemLinkLanguage,
    itemPath,
    itemSourceLanguage,
    slugSegment,
} from '../itemPath';

const STORED = '%e8%87%aa%e7%94%b1%e2%80%90%e5%ae%97%e6%95%99';
const settings = (value: Record<string, unknown> | undefined) => {
    (window as unknown as { freeLibrarySettings?: unknown }).freeLibrarySettings = value;
};

afterEach(() => settings(undefined));

describe('itemPath', () => {
    it('keeps a plain slug as it is', () => {
        expect(itemPath('saved-book')).toBe('/item/saved-book');
    });

    it('ends in a slash only where the site permalinks do', () => {
        settings({ permalink_trailing_slash: true });
        expect(itemPath('saved-book')).toBe('/item/saved-book/');
        expect(itemPath('saved-book', 'de')).toBe('/item/saved-book/?lang=de');
        settings({ permalink_trailing_slash: '1' });
        expect(itemPath('saved-book')).toBe('/item/saved-book');
    });

    it('does not encode a stored percent-encoded slug a second time', () => {
        expect(itemPath(STORED)).toBe(`/item/${STORED}`);
        expect(itemPath(STORED)).not.toContain('%25');
    });

    it('gives a raw and an upper-case slug the permalink escaping', () => {
        expect(itemPath(decodeURIComponent(STORED))).toBe(`/item/${STORED}`);
        expect(itemPath(STORED.toUpperCase())).toBe(`/item/${STORED}`);
    });

    it('treats a stray percent sign as text', () => {
        expect(itemPath('100%-proof')).toBe('/item/100%25-proof');
    });

    it('encodes the language and returns nothing without a slug', () => {
        expect(itemPath('saved-book', 'zh-Hant')).toBe('/item/saved-book?lang=zh-Hant');
        expect(itemPath('saved-book', 'a&b')).toBe('/item/saved-book?lang=a%26b');
        expect(itemPath('')).toBe('');
        expect(itemPath('  ')).toBe('');
        expect(itemPath(null)).toBe('');
        expect(itemPath(undefined)).toBe('');
    });
});

describe('isItemPath', () => {
    it('matches the page whatever the escaping or trailing slash', () => {
        expect(isItemPath(`/item/${STORED}`, STORED)).toBe(true);
        expect(isItemPath(`/item/${STORED}/`, STORED)).toBe(true);
        expect(isItemPath(`/item/${STORED.toUpperCase()}/`, STORED)).toBe(true);
        expect(isItemPath(`/item/${decodeURIComponent(STORED)}`, STORED)).toBe(true);
        settings({ permalink_trailing_slash: true });
        expect(isItemPath('/item/saved-book', 'saved-book')).toBe(true);
    });

    it('rejects another page and a missing slug', () => {
        expect(isItemPath('/item/other-book/', 'saved-book')).toBe(false);
        expect(isItemPath('/item/saved-book/extra', 'saved-book')).toBe(false);
        expect(isItemPath('/item/', '')).toBe(false);
        // An escaped slash is part of the slug, not a trailing slash.
        expect(isItemPath('/item/saved-book%2f', 'saved-book')).toBe(false);
        expect(isItemPath('/item/100%DEsign/', '100%design')).toBe(true);
    });
});

describe('itemLinkLanguage', () => {
    it('drops the source language for a signed-out visitor', () => {
        expect(itemLinkLanguage('en', 'en', false)).toBe('');
        expect(itemLinkLanguage('EN', ' en ', false)).toBe('');
        expect(itemLinkLanguage('ja', 'ja', false)).toBe('');
    });

    it('keeps another language, and any language when the source is unknown', () => {
        expect(itemLinkLanguage('de', 'en', false)).toBe('de');
        // A regional variant can have a translation of its own: only the same tag is the source.
        expect(itemLinkLanguage('zh-Hant', 'zh-Hans', false)).toBe('zh-Hant');
        expect(itemLinkLanguage('en', 'en-GB', false)).toBe('en');
        expect(itemLinkLanguage('en', '', false)).toBe('en');
        expect(itemLinkLanguage('en', undefined, false)).toBe('en');
    });

    it('keeps the browsing language for a signed-in reader', () => {
        expect(itemLinkLanguage('en', 'en', true)).toBe('en');
    });

    it('keeps the source language for a visitor whose stored choice is another language', () => {
        // A bare address would forward that visitor to their stored language.
        expect(itemLinkLanguage('en', 'en', false, 'de')).toBe('en');
        expect(itemLinkLanguage('en', 'en', false, 'EN')).toBe('');
        expect(itemLinkLanguage('en', 'en', false, '')).toBe('');
        expect(itemLinkLanguage('en', 'en', false, null)).toBe('');
    });

    it('adds nothing when no language was asked for', () => {
        expect(itemLinkLanguage('', 'en', false)).toBe('');
        expect(itemLinkLanguage(undefined, 'en', true)).toBe('');
    });
});

describe('an item address through the router', () => {
    it('comes back as the slug WordPress stores, whatever the slug holds', () => {
        // React Router warns once when it cannot decode a parameter; the raw text is what we want.
        const warn = jest.spyOn(console, 'warn').mockImplementation(() => undefined);
        for (const trailing of [true, false]) {
            settings({ permalink_trailing_slash: trailing });
            for (const stored of [STORED, 'saved-book', 'one%2fname', '100%design']) {
                const address = itemPath(stored);
                const parameter = matchPath('/item/:slug', address)?.params.slug ?? '';
                expect(slugSegment(parameter)).toBe(stored);
                expect(isItemPath(address, stored)).toBe(true);
            }
        }
        warn.mockRestore();
    });
});

describe('slugSegment', () => {
    it('escapes a stored slug once, in lower case, for any entity path', () => {
        expect(slugSegment('plain-name')).toBe('plain-name');
        expect(slugSegment(STORED)).toBe(STORED);
        expect(slugSegment('one/name')).toBe('one%2fname');
        expect(slugSegment('100%')).toBe('100%25');
        expect(slugSegment('%E8%87%AA')).toBe('%e8%87%aa');
        expect(slugSegment('自')).toBe('%e8%87%aa');
        // WordPress keeps any %XX of a title in the slug, valid UTF-8 or not.
        expect(slugSegment('100%design')).toBe('100%design');
        expect(itemPath('100%design')).toBe('/item/100%design');
    });
});

describe('itemSourceLanguage', () => {
    it('reads the reported source language only', () => {
        expect(itemSourceLanguage({ source_language: 'ja' })).toBe('ja');
        expect(itemSourceLanguage({ source_language: 7 })).toBe('');
        expect(itemSourceLanguage({})).toBe('');
        expect(itemSourceLanguage(null)).toBe('');
    });
});

import { describe, expect, it } from '@jest/globals';
import { readItemPreload } from '../itemPreload';

const NOW = 1_800_000_000;
const item = { id: 5, slug: '%e8%87%aa', title: 'Book' };
const state = () => ({
    route: 'item',
    params: { slug: '自' },
    item_read: { requested_language: '', fresh_until: NOW + 600 },
    data: { ...item },
});
const request: Parameters<typeof readItemPreload>[1] = {
    slug: '自',
    requestedLanguage: '',
    signedIn: false,
    shareToken: '',
    now: NOW,
};

describe('readItemPreload', () => {
    it('returns the server read for an anonymous first view of the same page', () => {
        expect(readItemPreload(state(), request)).toEqual(item);
    });

    it('compares slugs in the form WordPress stores them', () => {
        expect(readItemPreload(state(), { ...request, slug: '%E8%87%AA' })).toEqual(item);
    });

    it('is used once', () => {
        const held = state();
        expect(readItemPreload(held, request)).toEqual(item);
        expect(readItemPreload(held, request)).toBeNull();
    });

    it.each<[string, Partial<Parameters<typeof readItemPreload>[1]>]>([
        ['another slug', { slug: 'other' }],
        ['another language', { requestedLanguage: 'de' }],
        ['a signed-in reader', { signedIn: true }],
        ['a share credential', { shareToken: 'token' }],
        ['expired links', { now: NOW + 601 }],
        ['no slug', { slug: undefined }],
    ])('is refused for %s', (_name, change) => {
        expect(readItemPreload(state(), { ...request, ...change })).toBeNull();
    });

    it.each([
        ['another route', { ...state(), route: 'catalogue' }],
        ['no read record', { ...state(), item_read: undefined }],
        [
            'a freshness bound beyond an hour',
            { ...state(), item_read: { requested_language: '', fresh_until: NOW + 99999 } },
        ],
        ['a payload of another slug', { ...state(), data: { id: 5, slug: 'x' } }],
        ['a missing payload', { ...state(), data: undefined }],
        ['no state', null],
    ])('is refused for %s', (_name, held) => {
        expect(readItemPreload(held, request)).toBeNull();
    });
});

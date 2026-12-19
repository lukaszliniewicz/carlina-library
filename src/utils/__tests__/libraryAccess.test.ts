import { afterEach, describe, expect, it } from '@jest/globals';
import { canReadLibraryItemContent, getLibraryUrl, getLoginUrl } from '../libraryAccess';
import { shareTokenHeaders } from '../../hooks/useShareToken';

describe('current content-read presentation', () => {
    it('accepts the server decision independently of visibility and membership hints', () => {
        expect(
            canReadLibraryItemContent({
                visibility: 'private',
                access_level: 'members_only',
                capabilities: { read_content: true },
            }),
        ).toBe(true);
    });
    it.each([false, undefined, null, 'true', '1', 1, [], {}])(
        'does not grant from a non-true flag %s',
        (value) => {
            expect(
                canReadLibraryItemContent({
                    capabilities: { read_content: value },
                    visibility: 'public',
                    access_level: 'public',
                    content_summary: { readable: true, watchable: true, downloadable: true },
                    assets: [{ url: '/available-looking-file' }],
                }),
            ).toBe(false);
        },
    );
    it.each([
        undefined,
        null,
        [],
        true,
        { capabilities: null },
        { capabilities: [] },
        { can_read: true },
    ])('contains an absent or malformed response context', (value) => {
        expect(canReadLibraryItemContent(value)).toBe(false);
    });
});

describe('share credential headers', () => {
    it('keeps absent credentials empty and the item and collection header families separate', () => {
        expect(shareTokenHeaders('')).toEqual({});
        expect(shareTokenHeaders('', true)).toEqual({});
        expect(shareTokenHeaders('synthetic-item-token')).toEqual({
            'X-Free-Library-Share-Token': 'synthetic-item-token',
        });
        expect(shareTokenHeaders('synthetic-collection-token', true)).toEqual({
            'X-Free-Library-Collection-Share-Token': 'synthetic-collection-token',
        });
    });
});

describe('getLibraryUrl', () => {
    it('does not invent a catalogue path when no page is configured', () => {
        expect(getLibraryUrl({}, '/item/example')).toBe('');
        expect(getLibraryUrl({ library_page_url: '   ' }, '/reader/42')).toBe('');
    });

    it('resolves internal paths against a configured catalogue page', () => {
        expect(
            getLibraryUrl({ library_page_url: 'https://example.test/library/' }, '/item/example'),
        ).toBe('https://example.test/library/item/example');
        expect(
            getLibraryUrl({ library_page_url: 'https://example.test/library' }, 'reader/42'),
        ).toBe('https://example.test/library/reader/42');
    });
});

describe('getLoginUrl', () => {
    const initialLocation = window.location.href;
    afterEach(() => window.history.replaceState(null, '', initialLocation));

    const returnLocation = (destination?: string, login = '/wp-login.php') =>
        new URL(getLoginUrl(login, destination), window.location.origin).searchParams.get(
            'redirect_to',
        );

    it('preserves ordinary reader locations and the configured login query', () => {
        const destination =
            'https://library.example.test/library/reader/42?toc=chapter-two#watch-section';
        const login = new URL(getLoginUrl('/login?provider=example', destination));
        expect(login.searchParams.get('provider')).toBe('example');
        expect(login.searchParams.get('redirect_to')).toBe(destination);
        expect(returnLocation('/library/item/example#download-section')).toBe(
            '/library/item/example#download-section',
        );
    });

    it.each([
        [
            '?share_token=synthetic-secret&toc=chapter-two#watch-section',
            '?toc=chapter-two#watch-section',
        ],
        ['?toc=chapter-two#share_token=synthetic-secret', '?toc=chapter-two'],
        ['#share_token=synthetic-secret&reader_page=9', '#reader_page=9'],
        ['?share_token=one&share%5Ftoken=two#share_token=three', ''],
    ])('keeps bearer tokens out of encoded return locations (%s)', (suffix, expected) => {
        const path = 'https://library.example.test/library/reader/42';
        expect(returnLocation(path + suffix)).toBe(path + expected);
    });

    it('scrubs the current location before effects have removed its share token', () => {
        window.history.replaceState(
            null,
            '',
            '/library/item/example?toc=chapter-two#share_token=synthetic-secret',
        );
        const destination = returnLocation();
        expect(destination).toBe(window.location.origin + '/library/item/example?toc=chapter-two');
        expect(window.location.hash).toBe('#share_token=synthetic-secret');
    });

    it('does not encode a malformed destination into a login link', () => {
        expect(getLoginUrl('/login', 'https://[invalid/#share_token=synthetic-secret')).toBe(
            '/login',
        );
    });

    it('keeps the legacy invalid-login-base fallback free of bearer tokens too', () => {
        const link = getLoginUrl(
            'https://[invalid',
            'https://library.example.test/reader/42#share_token=synthetic-secret',
        );
        expect(link).toBe(
            'https://[invalid?redirect_to=' +
                encodeURIComponent('https://library.example.test/reader/42'),
        );
    });
});

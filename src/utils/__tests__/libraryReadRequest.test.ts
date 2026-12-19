import { libraryRestTransport } from '../libraryRestTransport';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import {
    libraryReadRequest,
    libraryReadResponse,
    type LibraryReadOptions,
} from '../libraryReadRequest';

const originalFetch = Object.getOwnPropertyDescriptor(globalThis, 'fetch');
const mockFetch = jest.fn<
    (...args: Parameters<typeof fetch>) => Promise<
        Pick<Response, 'ok' | 'status' | 'json'> & {
            headers?: Readonly<Pick<Headers, 'get'>>;
        }
    >
>();
const options = (overrides: Partial<LibraryReadOptions> = {}): LibraryReadOptions => ({
    restUrl: `${window.location.origin}/wp-json/free-library/v1/`,
    path: 'collections?page=2&per_page=100',
    headers: { 'X-WP-Nonce': 'synthetic-owner', 'X-Free-Library-Share-Token': 'synthetic-link' },
    signal: new AbortController().signal,
    ...overrides,
});
beforeEach(() => {
    mockFetch.mockReset();
    mockFetch.mockResolvedValue({ ok: true, status: 200, json: async () => [] });
    Object.defineProperty(globalThis, 'fetch', { configurable: true, value: mockFetch });
});
afterEach(() => {
    if (originalFetch) Object.defineProperty(globalThis, 'fetch', originalFetch);
    else Reflect.deleteProperty(globalThis, 'fetch');
});

describe('captured Library GET transport', () => {
    test('read options cannot become a writer through extra method or body fields', async () => {
        const request = Object.assign(options(), {
            method: 'POST',
            data: { content: 'Synthetic write' },
        });
        await expect(libraryReadRequest(request)).rejects.toThrow();
        expect(mockFetch).not.toHaveBeenCalled();
    });
    test('returns current body and native count headers through the same transport', async () => {
        const headers = { get: (name: string) => (name === 'X-WP-Total' ? '50' : null) };
        mockFetch.mockResolvedValue({ ok: true, status: 200, json: async () => [], headers });
        const result = await libraryReadResponse(options());
        expect(result.data).toEqual([]);
        expect(result.headers).toBe(headers);
        expect(result.headers.get('X-WP-Total')).toBe('50');
        expect(mockFetch).toHaveBeenCalledTimes(1);
    });
    test('the installed WordPress nonce middleware overwrites a different explicit nonce; owned reads preserve it', async () => {
        const next = jest.fn(async (request: Parameters<typeof apiFetch>[0]) => request);
        await apiFetch.createNonceMiddleware('synthetic-bootstrap')(
            {
                path: 'collections',
                headers: { 'X-WP-Nonce': 'synthetic-owner' },
            },
            next,
        );
        expect(next.mock.calls[0]?.[0].headers).toEqual({ 'X-WP-Nonce': 'synthetic-bootstrap' });

        const request = options();
        await expect(libraryReadRequest(request)).resolves.toEqual([]);
        expect(mockFetch).toHaveBeenCalledWith(
            `${window.location.origin}/wp-json/free-library/v1/collections?page=2&per_page=100`,
            {
                method: 'GET',
                credentials: 'same-origin',
                redirect: 'error',
                headers: { Accept: 'application/json', ...request.headers },
                signal: request.signal,
            },
        );
    });

    test('plain-permalink roots preserve rest_route and append endpoint query fields separately', async () => {
        await libraryReadRequest(
            options({
                restUrl: `${window.location.origin}/cms/?rest_route=/free-library/v1/&context=public`,
                path: 'items?include=3,1&per_page=100&collection_id=11',
            }),
        );
        const url = new URL(String(mockFetch.mock.calls[0]?.[0]));
        expect(url.pathname).toBe('/cms/');
        expect(Object.fromEntries(url.searchParams)).toEqual({
            rest_route: '/free-library/v1/items',
            context: 'public',
            include: '3,1',
            per_page: '100',
            collection_id: '11',
        });
        expect(url.toString()).not.toContain('synthetic-link');
    });

    test('nonce refusal is finite and never refreshes or resends with different credentials', async () => {
        mockFetch.mockResolvedValue({
            ok: false,
            status: 403,
            json: async () => ({
                code: 'rest_cookie_invalid_nonce',
                message: 'Synthetic private diagnostic',
                data: { status: 403 },
            }),
        });
        await expect(libraryReadRequest(options())).rejects.toMatchObject({
            message: 'The library response could not be loaded.',
            code: 'rest_cookie_invalid_nonce',
            data: { status: 403 },
        });
        expect(mockFetch).toHaveBeenCalledTimes(1);
    });

    test.each([
        {
            restUrl: `${window.location.origin}/wp-json/free-library/v1/?exclude[]=99&context=edit`,
            pathname: '/wp-json/free-library/v1/searches/items',
            restRoute: null,
        },
        {
            restUrl: `${window.location.origin}/cms/?rest_route=/free-library/v1/&exclude[]=99&context=edit`,
            pathname: '/cms/',
            restRoute: '/free-library/v1/searches/items',
        },
    ])(
        'retains every repeated exclusion and replaces endpoint defaults ($restUrl)',
        async ({ restUrl, pathname, restRoute }) => {
            await libraryReadRequest(
                options({ restUrl, path: 'searches/items?term=Title&exclude[]=7&exclude[]=8' }),
            );
            const url = new URL(String(mockFetch.mock.calls[0]?.[0]));
            expect(url.searchParams.getAll('exclude[]')).toEqual(['7', '8']);
            expect(url.searchParams.get('context')).toBe('edit');
            expect(url.searchParams.get('term')).toBe('Title');
            expect(url.searchParams.get('rest_route')).toBe(restRoute);
            expect(url.pathname).toBe(pathname);
        },
    );

    test('clean HTTP/REST absence is retained while mismatched status is not absence', async () => {
        mockFetch
            .mockResolvedValueOnce({
                ok: false,
                status: 404,
                json: async () => ({
                    code: 'rest_collection_not_found',
                    data: { status: 404 },
                }),
            })
            .mockResolvedValueOnce({
                ok: false,
                status: 404,
                json: async () => ({
                    code: 'rest_collection_not_found',
                    data: { status: 500 },
                }),
            });
        await expect(libraryReadRequest(options())).rejects.toMatchObject({
            code: 'rest_collection_not_found',
            data: { status: 404 },
        });
        await expect(libraryReadRequest(options())).rejects.not.toHaveProperty('code');
    });

    test.each([
        { restUrl: 'https://external.invalid/wp-json/' },
        { restUrl: `${window.location.origin}/wp-json/#fragment` },
        { restUrl: `${window.location.protocol}//user:synthetic@${window.location.host}/wp-json/` },
        { path: 'https://external.invalid/collections' },
    ])(
        'refuses unsafe endpoint configuration before sending headers ($restUrl $path)',
        async (override) => {
            await expect(libraryReadRequest(options(override))).rejects.toThrow();
            expect(mockFetch).not.toHaveBeenCalled();
        },
    );
});

describe('captured Library PATCH transport', () => {
    test('preserves method, JSON body, endpoint and explicit owner without nonce refresh', async () => {
        const request = options({ path: 'items/11/bibliography' });
        const data = { expected_revision: 5, relations: [], provenance: {}, language_codes: [] };
        mockFetch.mockResolvedValue({
            ok: true,
            status: 200,
            json: async () => ({ item_id: 11, expected_revision: 6 }),
        });
        const result = await libraryRestTransport({ ...request, method: 'PATCH', data });
        expect(result.data).toEqual({ item_id: 11, expected_revision: 6 });
        expect(mockFetch).toHaveBeenCalledWith(
            `${window.location.origin}/wp-json/free-library/v1/items/11/bibliography`,
            {
                method: 'PATCH',
                credentials: 'same-origin',
                redirect: 'error',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    ...request.headers,
                },
                signal: request.signal,
                body: JSON.stringify(data),
            },
        );
        expect(mockFetch).toHaveBeenCalledTimes(1);
    });
    test('retains failure status and payload without automatically replaying a mutation', async () => {
        const data = { code: 'bibliography_revision_conflict', data: { status: 409 } };
        mockFetch.mockResolvedValue({ ok: false, status: 409, json: async () => data });
        const result = await libraryRestTransport({
            ...options({ path: 'items/11/bibliography' }),
            method: 'PATCH',
            data: { expected_revision: 5 },
        });
        expect(result).toMatchObject({ ok: false, status: 409, data });
        expect(mockFetch).toHaveBeenCalledTimes(1);
    });
});

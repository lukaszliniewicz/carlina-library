import { act, type AnchorHTMLAttributes, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { libraryReadRequest, type LibraryReadOptions } from '../../../utils/libraryReadRequest';
import ItemOutline from '../ItemOutline';
import type { ItemOutlineRequest } from '../itemOutline';

jest.mock('../../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../../utils/libraryReadRequest')>(
        '../../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
}));
jest.mock('react-router-dom', () => ({
    Link: ({
        to,
        children,
        ...props
    }: { to: string; children?: ReactNode } & AnchorHTMLAttributes<HTMLAnchorElement>) => (
        <a href={to} {...props}>
            {children}
        </a>
    ),
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

interface PendingRead {
    options: LibraryReadOptions;
    resolve: (value: unknown) => void;
    reject: (error: unknown) => void;
}
let host: HTMLDivElement;
let root: Root;
let pending: PendingRead[];
const refused = jest.fn<() => void>();
const fetchMock =
    jest.mocked<(options: LibraryReadOptions) => Promise<unknown>>(libraryReadRequest);
const request = (fields: Partial<ItemOutlineRequest> = {}): ItemOutlineRequest => ({
    id: 90,
    language: 'fr',
    shareToken: 'synthetic-outline-token',
    restUrl: `${window.location.origin}/wp-json/free-library/v1/`,
    session: { isLoggedIn: true, userId: 7, nonce: 'synthetic-outline-nonce' },
    current: () => true,
    refuseSession: refused,
    ...fields,
});
const node = (id: number, title: string) => ({
    id,
    title,
    slug: `part-${id}`,
    type_name: 'Unit',
    type_slug: 'unit',
    kind: 'structure',
    hierarchy_included: false,
});
const page = (items: unknown[], nextCursor: string | null = null, parentId = 90) => ({
    schema: 'free-library.item-outline.v1',
    parent_id: parentId,
    items,
    next_cursor: nextCursor,
});
function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing outline fixture value.');
    return value;
}
const readAt = (index: number) => required(pending[index]);
const button = (label: string) =>
    required(
        Array.from(host.querySelectorAll('button')).find((entry) => entry.textContent === label),
    );
const render = (value: ItemOutlineRequest) =>
    act(() => root.render(<ItemOutline request={value} />));
const settle = async (action: () => void) => {
    await act(async () => {
        action();
        await Promise.resolve();
    });
};
const params = (index: number) =>
    new URL(readAt(index).options.path, window.location.origin).searchParams;

beforeEach(() => {
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
    pending = [];
    fetchMock.mockImplementation(
        (options) =>
            new Promise((resolve, reject) => {
                pending.push({ options, resolve, reject });
            }),
    );
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    jest.clearAllMocks();
});

test('captures credentials, retains one page and preserves navigation focus', async () => {
    render(request());
    expect(readAt(0).options.path).toBe('items/90/outline?per_page=25&lang=fr');
    expect(readAt(0).options.headers).toEqual({
        'X-WP-Nonce': 'synthetic-outline-nonce',
        'X-Free-Library-Share-Token': 'synthetic-outline-token',
    });
    expect(readAt(0).options.path).not.toContain('synthetic-outline-token');
    expect(button('Next page').disabled).toBe(true);
    await settle(() => readAt(0).resolve(page([node(1, '<b>Literal title</b>')], 'opaque-next')));
    expect(host.querySelector('b')).toBeNull();
    expect(host.querySelector('a')?.getAttribute('href')).toBe(
        '/item/part-1#share_token=synthetic-outline-token',
    );
    const next = button('Next page');
    next.focus();
    act(() => next.click());
    expect(next.ownerDocument.activeElement).toBe(next);
    expect(host.textContent).not.toContain('Literal title');
    expect(params(1).get('cursor')).toBe('opaque-next');
    await settle(() => readAt(1).resolve(page([node(2, 'Second page')])));
    expect(host.textContent).toContain('Second page');
    expect(host.textContent).not.toContain('Literal title');
    expect(button('Next page').disabled).toBe(true);
    act(() => button('Start over').click());
    expect(params(2).has('cursor')).toBe(false);
    expect(host.textContent).not.toContain('Second page');
});

test('allows an empty visible page to continue manually and clears a denied next page', async () => {
    render(request());
    await settle(() => readAt(0).resolve(page([], 'opaque-next')));
    expect(host.textContent).toContain('Nothing to show on this page.');
    expect(pending).toHaveLength(1);
    act(() => button('Next page').click());
    await settle(() =>
        readAt(1).reject({
            code: 'rest_forbidden',
            data: { status: 403 },
            message: 'unconsumed-private-diagnostic',
        }),
    );
    expect(host.querySelector('ul')).toBeNull();
    expect(host.textContent).toContain('Contents could not be loaded.');
    expect(host.textContent).not.toContain('unconsumed-private-diagnostic');
    expect(button('Next page').disabled).toBe(true);
    act(() => button('Start over').click());
    expect(params(2).has('cursor')).toBe(false);
});

test('gives empty or whitespace-only titles an accessible link name', async () => {
    render(request());
    await settle(() => readAt(0).resolve(page([node(1, ''), node(2, '  ')])));
    expect(Array.from(host.querySelectorAll('a')).map((link) => link.textContent)).toEqual([
        'Untitled item',
        'Untitled item',
    ]);
});

test('abandons a replaced scope even when transport ignores abort', async () => {
    render(request());
    const first = readAt(0);
    render(request({ id: 91, language: 'de', shareToken: 'synthetic-next-token' }));
    expect(first.options.signal.aborted).toBe(true);
    expect(readAt(1).options.path).toBe('items/91/outline?per_page=25&lang=de');
    expect(readAt(1).options.headers['X-Free-Library-Share-Token']).toBe('synthetic-next-token');
    await settle(() => readAt(1).resolve(page([node(2, 'Current result')], null, 91)));
    await settle(() => first.resolve({ malformed: 'stale body' }));
    expect(host.textContent).toContain('Current result');
    expect(host.textContent).not.toContain('could not be loaded');
});

test('refuses a lost parent session locally and notifies the root owner', async () => {
    render(request());
    await settle(() =>
        readAt(0).reject({ code: 'rest_cookie_invalid_nonce', data: { status: 403 } }),
    );
    expect(refused).toHaveBeenCalledTimes(1);
    expect(host.textContent).toBe('');
    expect(pending).toHaveLength(1);
});

test('tries a one-entry page once after an output refusal, without a retry loop', async () => {
    render(request());
    await settle(() => readAt(0).reject({ code: 'catalogue_output_limit', data: { status: 413 } }));
    expect(params(1).get('per_page')).toBe('1');
    await settle(() => readAt(1).resolve(page([node(1, 'Large entry')], 'opaque-next')));
    act(() => button('Next page').click());
    expect(params(2).get('per_page')).toBe('1');
    expect(params(2).get('cursor')).toBe('opaque-next');
    await settle(() => readAt(2).reject({ code: 'catalogue_output_limit', data: { status: 413 } }));
    expect(pending).toHaveLength(3);
    expect(host.textContent).toContain('Contents could not be loaded.');
    expect(host.textContent).not.toContain('Large entry');
});

test('refuses a repeated continuation and keeps start-over available', async () => {
    render(request());
    await settle(() => readAt(0).resolve(page([node(1, 'First')], 'opaque-next')));
    act(() => button('Next page').click());
    await settle(() =>
        readAt(1).resolve(page([node(2, 'Untrustworthy continuation')], 'opaque-next')),
    );
    expect(host.textContent).toContain('Contents could not be loaded.');
    expect(host.textContent).not.toContain('Untrustworthy continuation');
    act(() => button('Start over').click());
    expect(params(2).has('cursor')).toBe(false);
});

test('drops malformed current data instead of displaying a partial page', async () => {
    render(request());
    await settle(() =>
        readAt(0).resolve(
            page([node(1, 'First'), { ...node(2, 'Bad'), hierarchy_included: true }]),
        ),
    );
    expect(host.querySelector('a')).toBeNull();
    expect(host.textContent).toContain('Contents could not be loaded.');
});

test('hides a result as soon as the parent read is no longer current', async () => {
    let current = true;
    const owner = request({ current: () => current });
    render(owner);
    await settle(() => readAt(0).resolve(page([node(1, 'Previously visible')])));
    current = false;
    render(owner);
    expect(host.textContent).toBe('');
});

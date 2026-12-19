import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { beforeEach, afterEach, expect, jest, test } from '@jest/globals';
import { ItemCover } from '../HeroSection';
import { readItemCover } from '../itemCover';
import { readItemHeader } from '../itemHeader';

jest.mock('react-router-dom', () => ({ Link: () => null }));

jest.mock('../ItemSidebarActions', () => ({
    __esModule: true,
    default: () => <button type="button">Current actions</button>,
}));
const item = (fields: Record<string, unknown> = {}) => ({
    id: 9,
    title: 'Current jacket',
    date_display: '1983',
    item_author: 'Stored fallback',
    authors_full: [
        { id: '7', name: 'Actual author', display_name: 'Printed author', role: 'author' },
    ],
    terms: { type: [{ name: 'Book', slug: 'book' }] },
    ...fields,
});
const read = (value: unknown) => readItemCover(value, readItemHeader(value));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
let root: Root;
let host: HTMLDivElement;
beforeEach(() => {
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

test('jacket uses admitted actual author/date/type fields, preserving safe artwork URLs', () => {
    const raw = item({
        cover_url: '/current-cover?value=synthetic%2Bvalue',
        author_id: 999,
        submitter: { name: 'Operator' },
        book_publication_date: '1999',
    });
    const model = read(raw);
    expect(model.artwork).toBe('/current-cover?value=synthetic%2Bvalue');
    expect(model.typeName).toBe('Book');
    act(() => root.render(<ItemCover cover={read({ ...raw, cover_url: null })} />));
    expect(host.textContent).toContain('Printed author');
    expect(host.textContent).toContain('1983');
    expect(host.textContent).not.toContain('Operator');
    expect(host.textContent).not.toContain('1999');
    expect(host.textContent).not.toContain('Stored fallback');
});

test('safe thumbnail remains available when cover URL is unsafe; malformed consumed types fail', () => {
    expect(
        read(item({ cover_url: 'javascript:invalid()', thumbnail_url: '/current-thumbnail' }))
            .artwork,
    ).toBe('/current-thumbnail');
    for (const fields of [
        { cover_url: {} },
        { thumbnail_url: {} },
        { terms: { type: {} } },
        { terms: { type: [{ name: {} }] } },
        { date_display: {} },
    ])
        expect(() => read(item(fields))).toThrow();
    expect(
        read(item({ date_display: null, terms: [], thumbnail_url: false })).jacket.date_display,
    ).toBe('');
});

test('failed artwork belongs to one model and a fresh read retries the same URL', () => {
    const raw = item({ cover_url: '/current-cover' });
    const model = read(raw);
    act(() => root.render(<ItemCover cover={model} />));
    const oldImage = host.querySelector('img');
    if (!oldImage) throw new Error('Missing current cover image.');
    act(() => oldImage.dispatchEvent(new Event('error')));
    expect(host.querySelector('img')).toBeNull();
    expect(host.querySelector('.fl-faux-cover')).not.toBeNull();
    act(() => root.render(<ItemCover cover={read(raw)} />));
    expect(host.querySelector('img')?.getAttribute('src')).toBe('/current-cover');
    act(() => oldImage.dispatchEvent(new Event('error')));
    expect(host.querySelector('img')?.getAttribute('src')).toBe('/current-cover');
});

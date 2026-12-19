import { afterEach, expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom';
import ItemNotFound, { slugSearchTerms } from '../ItemNotFound';

jest.mock('react-router-dom', () => {
    const { TextEncoder } = jest.requireActual<typeof import('node:util')>('node:util');
    Object.assign(globalThis, { TextEncoder });
    return jest.requireActual('react-router-dom');
});
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let root: Root | null = null;
let host: HTMLDivElement | null = null;
const Catalogue = () => <p data-testid="catalogue">{useLocation().search}</p>;

afterEach(() => {
    act(() => root?.unmount());
    host?.remove();
    root = null;
    host = null;
});

const render = (slug: string) => {
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
    act(() =>
        root?.render(
            <MemoryRouter initialEntries={[`/item/${slug}`]}>
                <Routes>
                    <Route path="/item/:slug" element={<ItemNotFound slug={slug} />} />
                    <Route path="/" element={<Catalogue />} />
                </Routes>
            </MemoryRouter>,
        ),
    );
    return host;
};

test('an address becomes plain search words', () => {
    expect(slugSearchTerms('the-quest-for-liberl_religion')).toBe('the quest for liberl religion');
    expect(slugSearchTerms('%e8%87%aa%e7%94%b1')).toBe('自由');
    expect(slugSearchTerms('%E0%A4%A')).toBe('%E0%A4%A');
    expect(slugSearchTerms(undefined)).toBe('');
});

test('the not-found view says so and searches the catalogue from the address', () => {
    const view = render('the-quest-for-liberl-religion');
    expect(view.querySelector('h1')?.textContent).toBe('Item not found');
    const input = view.querySelector<HTMLInputElement>('input[type="search"]');
    expect(input?.value).toBe('the quest for liberl religion');
    expect(view.querySelector('a[href="/"]')?.textContent).toBe('Return to Catalogue');
    act(() => view.querySelector('form')?.requestSubmit());
    expect(view.querySelector('[data-testid="catalogue"]')?.textContent).toBe(
        '?q=the%20quest%20for%20liberl%20religion',
    );
});

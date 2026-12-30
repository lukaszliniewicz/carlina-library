import { expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { MemoryRouter } from 'react-router-dom';
import PresentedPerson from '../PresentedPerson';
import LibraryName from '../LibraryName';
import Navigation from '../Navigation';

jest.mock('react-router-dom', () => {
    const { TextEncoder } = jest.requireActual<typeof import('node:util')>('node:util');
    Object.assign(globalThis, { TextEncoder });
    return jest.requireActual('react-router-dom');
});
const PERSON = {
    id: 3,
    name: 'Mara Lind',
    slug: 'mara-lind',
    photo: 'https://books.example.org/mara.jpg',
    lines: 'She wrote about rivers.',
    page: true,
    alone: true,
    photo_credit: {
        by: 'P. Holm',
        licence: 'CC BY-SA 4.0',
        licence_url: 'https://creativecommons.org/licenses/by-sa/4.0/',
        page: 'https://commons.wikimedia.org/wiki/File:Mara.jpg',
    },
    bio_credit: null,
};
let mockPerson: Record<string, unknown> | null = null;
jest.mock('../../contexts/SettingsContext', () => ({
    useSettings: () => ({
        is_logged_in: false,
        name_in_bar: true,
        presentation: { catalogue_name: 'Example shelf', catalogue_summary: 'Books.' },
        presented_person: mockPerson,
    }),
    useChangeSettings: () => () => undefined,
}));
jest.mock('../appearance/AppearanceControl', () => ({ __esModule: true, default: () => null }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

function drawn(person: Record<string, unknown> | null, page: React.ReactNode): HTMLElement {
    mockPerson = person;
    const host = document.createElement('div');
    const root = createRoot(host);
    act(() => root.render(<MemoryRouter>{page}</MemoryRouter>));
    const kept = host.cloneNode(true) as HTMLElement;
    act(() => root.unmount());
    return kept;
}

test('the start page shows whose work it is, with the way to their page and the credit', () => {
    const page = drawn(PERSON, <PresentedPerson />);
    expect(page.querySelector('h2')?.textContent).toBe('Mara Lind');
    expect(page.querySelector('img')?.getAttribute('src')).toBe(PERSON.photo);
    expect(page.textContent).toContain('She wrote about rivers.');
    expect(page.querySelector('a[href="/author/mara-lind"]')?.textContent).toBe(
        'More about Mara Lind',
    );
    expect(page.textContent).toContain('P. Holm');
    expect(page.querySelector(`a[href="${PERSON.photo_credit.licence_url}"]`)).not.toBeNull();
});

test('nothing is shown for nobody, or for a name without a photograph and text', () => {
    expect(drawn(null, <PresentedPerson />).innerHTML).toBe('');
    expect(drawn({ ...PERSON, photo: '', lines: '' }, <PresentedPerson />).innerHTML).toBe('');
});

test('without a work that can be found there is no page to lead to', () => {
    const page = drawn({ ...PERSON, page: false }, <PresentedPerson />);
    expect(page.querySelector('a[href="/author/mara-lind"]')).toBeNull();
    expect(page.textContent).toContain('Mara Lind');
});

test("the photograph stands beside the library's name, and is not read out twice", () => {
    const bar = drawn(PERSON, <LibraryName />);
    expect(bar.querySelector('a')?.textContent).toBe('Example shelf');
    expect(bar.querySelector('img')?.getAttribute('alt')).toBe('');
    // The name leads to the page with the links. Until then the picture says whose it is.
    expect(bar.querySelector('img')?.title).toBe(
        `Photograph: ${PERSON.photo_credit.by}, ${PERSON.photo_credit.licence}`,
    );
    expect(drawn(null, <LibraryName />).querySelector('img')).toBeNull();
});

test.each([
    [{ ...PERSON }, 'About', '/author/mara-lind'],
    [{ ...PERSON, alone: false }, 'Authors', '/authors'],
    [{ ...PERSON, page: false }, 'Authors', '/authors'],
    [null, 'Authors', '/authors'],
])('the menu says "About" only while nobody else is in the catalogue: %#', (person, label, to) => {
    const menu = drawn(person, <Navigation />);
    const found = [...menu.querySelectorAll('nav a')].filter((link) =>
        ['About', 'Authors'].includes(link.textContent ?? ''),
    );
    expect(found.map((link) => [link.textContent, link.getAttribute('href')])).toEqual([
        [label, to],
    ]);
});

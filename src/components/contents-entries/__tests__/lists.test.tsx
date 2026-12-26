import { act, useRef } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import { MemoryRouter } from 'react-router-dom';
import AuthorContributions from '../AuthorContributions';
import ContentsSearchResults from '../ContentsSearchResults';
import { useContentsEntries } from '../useContentsEntries';
import { libraryReadResponse } from '../../../utils/libraryReadRequest';
import type { FreeLibrarySettings } from '../../../types';
import { entryFixture, pageFixture } from '../entryTestFixture';

let mockSettings: FreeLibrarySettings;
jest.mock('react-router-dom', () => {
    const { TextEncoder } = jest.requireActual<typeof import('node:util')>('node:util');
    Object.assign(globalThis, { TextEncoder });
    return jest.requireActual('react-router-dom');
});
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../../utils/libraryReadRequest')>(
        '../../../utils/libraryReadRequest',
    ),
    libraryReadResponse: jest.fn(),
}));
const read = jest.mocked(libraryReadResponse);
const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
const originalSettings = window.freeLibrarySettings;
const originalAct = controls.IS_REACT_ACT_ENVIRONMENT;
let host: HTMLDivElement;
let root: Root;

const Search = ({ question, perPage }: { question: string; perPage: number }) => {
    const heading = useRef<HTMLHeadingElement>(null);
    return (
        <ContentsSearchResults
            read={useContentsEntries(question, perPage)}
            terms={['paper']}
            headingId="papers"
            headingRef={heading}
        />
    );
};
const Person = () => (
    <AuthorContributions
        read={useContentsEntries('author_id=5', 50)}
        person={{ id: 5, name: 'Ann Example' }}
    />
);
const answer = (value: unknown) =>
    read.mockResolvedValueOnce({ data: value, headers: { get: () => null } });
const show = (view: React.ReactNode) =>
    act(async () => {
        root.render(<MemoryRouter>{view}</MemoryRouter>);
        await Promise.resolve();
    });
const rows = () => [...host.querySelectorAll('li')];
const press = (text: string) =>
    act(async () => {
        const button = [...host.querySelectorAll('button')].find(
            (node) => node.textContent?.trim() === text,
        );
        if (!button) throw new Error(`Missing button: ${text}`);
        button.click();
        await Promise.resolve();
    });
const more = 'Show more papers and chapters';
const several = (from: number, to: number) =>
    Array.from({ length: to - from + 1 }, (_, index) => entryFixture(from + index));

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    mockSettings = {
        rest_url: `${window.location.origin}/wp-json/free-library/v1/`,
        rest_nonce: 'synthetic-anonymous-bootstrap',
        is_logged_in: false,
        user_id: 0,
        pdfjs_wasm_url: '',
        library_page_url: '/library/',
        login_url: '',
        access_visibility: 'public',
        gdrive_only_uploads: '',
        gdrive_enabled: false,
        youtube_enabled: false,
        video_stream_provider: 'original_file',
        video_archive_provider: 'local',
    };
    window.freeLibrarySettings = mockSettings;
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    read.mockReset();
    window.freeLibrarySettings = originalSettings;
    if (originalAct === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = originalAct;
});

it('links the entry, the person and the volume separately and marks the words found', async () => {
    answer(pageFixture([entryFixture(1), entryFixture(2, { reader_path: undefined })]));
    await show(<Search question="search=paper" perPage={20} />);
    const links = [...(rows()[0]?.querySelectorAll('a') ?? [])].map((link) => [
        link.textContent,
        link.getAttribute('href'),
    ]);
    expect(links).toEqual([
        ['Paper 1', '/reader/12?toc=toc_000000000000000000000001'],
        ['A. Example', '/author/ann-example'],
        ['Proceedings', '/item/proceedings'],
    ]);
    expect(host.querySelector('mark')?.textContent).toBe('Paper');
    expect(rows()[0]?.textContent).toContain('p. 41');
    // Without the right to read, the title leads to the volume.
    expect(rows()[1]?.querySelector('a')?.getAttribute('href')).toBe('/item/proceedings');
});

it('shows five, then all that came, then asks for the next page and moves the keyboard along', async () => {
    answer(pageFixture(several(1, 7), { total: 9, pages: 2 }));
    await show(<Search question="search=paper" perPage={7} />);
    expect(rows()).toHaveLength(5);
    await press(more);
    expect(read).toHaveBeenCalledTimes(1);
    expect(rows()).toHaveLength(7);
    expect(host.ownerDocument.activeElement?.textContent).toBe('Paper 6');
    answer(pageFixture(several(7, 9), { total: 9, pages: 2 }));
    await press(more);
    expect(read.mock.calls[1]?.[0].path).toBe('tocs/entries?search=paper&per_page=7&page=2');
    expect(rows()).toHaveLength(9);
    expect(host.ownerDocument.activeElement?.textContent).toBe('Paper 8');
    expect(host.querySelector('button')).toBeNull();
    // Another question starts afresh.
    answer(pageFixture(several(1, 7), { total: 7 }));
    await show(<Search question="search=papers" perPage={7} />);
    expect(rows()).toHaveLength(5);
});

it('keeps the rows when a further page fails, and lets the reader try again', async () => {
    answer(pageFixture(several(1, 2), { total: 3, pages: 2 }));
    await show(<Search question="search=paper" perPage={2} />);
    read.mockRejectedValueOnce(new Error('offline'));
    await press(more);
    expect(rows()).toHaveLength(2);
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('Could not load more');
    answer(pageFixture(several(3, 3), { total: 3, pages: 2 }));
    await press(more);
    expect(rows()).toHaveLength(3);
    expect(host.querySelector('[role="alert"]')).toBeNull();
});

it('says that the search of contents lists failed, and shows nothing when nothing is found', async () => {
    read.mockRejectedValueOnce(new Error('offline'));
    await show(<Search question="search=paper" perPage={20} />);
    expect(host.textContent).toContain('Tables of contents could not be searched.');
    answer(pageFixture([]));
    await press('Retry');
    expect(host.textContent).toBe('');
});

it('asks for a reload when the sign-in is no longer accepted, for the first page and for further ones', async () => {
    const refusal = Object.assign(new Error('Cookie check failed'), {
        code: 'rest_cookie_invalid_nonce',
        data: { status: 403 },
    });
    answer(pageFixture(several(1, 2), { total: 3, pages: 2 }));
    await show(<Search question="search=paper" perPage={2} />);
    read.mockRejectedValueOnce(refusal);
    await press(more);
    expect(rows()).toHaveLength(2);
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('Reload this page');
    expect(host.querySelector('button')).toBeNull();
    read.mockRejectedValueOnce(refusal);
    await show(<Search question="search=papers" perPage={2} />);
    expect(rows()).toHaveLength(0);
    expect(host.textContent).toContain('Reload this page');
});

it('shows a failure in place of rows that an earlier question left', async () => {
    answer(pageFixture(several(1, 2)));
    await show(<Search question="search=paper" perPage={20} />);
    read.mockReturnValueOnce(new Promise(() => undefined));
    await show(<Search question="search=papers" perPage={20} />);
    read.mockRejectedValueOnce(new Error('offline'));
    await show(<Search question="search=paper" perPage={20} />);
    expect(rows()).toHaveLength(0);
    expect(host.textContent).toContain('Tables of contents could not be searched.');
});

it('names every part a person had in one entry', async () => {
    const own = { name: 'Ann Example', author_id: 5, author_name: 'Ann Example' };
    answer(
        pageFixture([
            entryFixture(1, {
                contributors: [
                    { ...own, role: 'author' },
                    { ...own, role: 'translator' },
                ],
            }),
        ]),
    );
    await show(<Person />);
    expect(host.querySelector('ol ol li')?.textContent).toBe('Paper 1Author · Translatorp. 41');
});

it('groups a person’s entries by volume with the printed name, the role and the others', async () => {
    const other = { name: 'B. Other', role: 'translator', author_id: 6, author_slug: 'b-other' };
    const own = { name: 'Ann Example', role: 'editor', author_id: 5, author_name: 'Ann Example' };
    answer(
        pageFixture([
            entryFixture(1),
            entryFixture(2, { contributors: [own, other] }),
            entryFixture(3, {
                item: { id: 11, title: 'Essays', slug: 'essays', date_display: '1912' },
            }),
        ]),
    );
    await show(<Person />);
    const volumes = [...host.querySelectorAll('section > ol > li')];
    expect(volumes.map((volume) => volume.querySelector('p')?.textContent)).toEqual([
        '1910',
        '1912',
    ]);
    expect(volumes[0]?.querySelectorAll('li')).toHaveLength(2);
    expect(volumes[0]?.textContent).toContain('Printed as A. Example');
    expect(volumes[0]?.querySelectorAll('li')[1]?.textContent).toBe(
        'Paper 2Editor · With: B. Other (Translator)p. 42',
    );
});

it('says what an entry is and where else the same work is printed', async () => {
    const { contributors: _, ...german } = entryFixture(8, {
        version_id: 14,
        label: 'Freiheit',
        reader_path: '/reader/14?toc=toc_8',
        item: {
            id: 10,
            title: 'Verhandlungen',
            slug: 'verhandlungen',
            date_display: '1911',
            language_code: 'de',
        },
    });
    const item = { ...entryFixture(1).item, language_code: 'en' };
    const sameLanguage = { ...german, id: 'toc_9', reader_path: undefined, item };
    const page = pageFixture([
        entryFixture(1, { genre: 'address', also_in: [german, sameLanguage], item }),
        entryFixture(2, { genre: 'section', contributors: [] }),
    ]);
    answer(page);
    await show(<Search question="search=paper" perPage={20} />);
    expect(rows()[0]?.textContent).toContain('Address · A. Example');
    expect(rows()[0]?.textContent).toContain(
        'Also in: Verhandlungen (1911, German); Proceedings (1910)',
    );
    expect(
        [...(rows()[0]?.querySelectorAll('a') ?? [])].map((link) => link.getAttribute('href')),
    ).toEqual(expect.arrayContaining(['/reader/14?toc=toc_8', '/item/proceedings']));
    expect(rows()[1]?.textContent).not.toContain('Section');
    answer(page);
    await show(<Person />);
    expect(host.textContent).toContain('Address · Printed as A. Example');
    expect(host.textContent).toContain('Also in: Verhandlungen (1911, German)');
});

import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import ItemReadPanel from '../ItemReadPanel';
import type { ItemReaderState } from '../useItemReaderState';

const mockRetry = jest.fn();
const readerState = (
    state: Partial<Omit<ItemReaderState, 'retry'>> & Pick<ItemReaderState, 'status'>,
): ItemReaderState => ({
    progress: null,
    saved: null,
    progressFailed: false,
    savedFailed: false,
    ...state,
    retry: mockRetry,
});
let mockAuth = { isLoggedIn: true, userId: 5 };
let mockReader: ItemReaderState = readerState({ status: 'ready', progress: null, saved: false });
let mockSaved: boolean | null = false;
const mockChange = jest.fn(async () => undefined);
const mockBookmarkArgs: unknown[] = [];
const mockReaderArgs: unknown[][] = [];

jest.mock('react-router-dom', () => ({
    Link: ({
        to,
        children,
        className,
    }: {
        to: string;
        children: ReactNode;
        className?: string;
    }) => (
        <a href={to} className={className}>
            {children}
        </a>
    ),
}));
jest.mock('../../../hooks/useAuth', () => ({ __esModule: true, default: () => mockAuth }));
jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => ({ login_url: '/wp-login.php', rest_nonce: 'nonce', features: {} }),
}));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: jest.fn() }),
}));
jest.mock('../../../hooks/useShareToken', () => ({
    __esModule: true,
    default: () => null,
    withShareTokenFragment: (path: string) => path,
}));
jest.mock('../../../hooks/useBookmarkState', () => ({
    useBookmarkState: (args: unknown) => {
        mockBookmarkArgs.push(args);
        return { isBookmarked: mockSaved, isPending: false, change: mockChange };
    },
}));
jest.mock('../useItemReaderState', () => ({
    useItemReaderState: (...args: unknown[]) => {
        mockReaderArgs.push(args);
        return mockReader;
    },
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));

const asset = (id: number, type: 'pdf' | 'epub', overrides: Record<string, unknown> = {}) => ({
    id,
    version_role: 'main',
    source_type: 'local_file',
    file_type: type,
    language_code: null,
    url: `/delivery/${id}`,
    ...overrides,
});
const book = (overrides: Record<string, unknown> = {}) => ({
    id: 9,
    title: 'Quest',
    language_code: 'en',
    assets: [asset(41, 'pdf'), asset(44, 'epub')],
    capabilities: { read_content: true },
    ...overrides,
});

let host: HTMLDivElement;
let root: Root;
let priorAct: boolean | undefined;
const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
beforeEach(() => {
    priorAct = controls.IS_REACT_ACT_ENVIRONMENT;
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
    mockAuth = { isLoggedIn: true, userId: 5 };
    mockReader = readerState({ status: 'ready', progress: null, saved: false });
    mockSaved = false;
    mockChange.mockClear();
    mockRetry.mockClear();
    mockBookmarkArgs.length = 0;
    mockReaderArgs.length = 0;
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    if (priorAct === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = priorAct;
});
const render = (item: unknown = book()) =>
    act(() =>
        root.render(
            <ItemReadPanel item={item} itemId={9} itemLanguage="en" permalink="/item/quest#x" />,
        ),
    );
const hrefs = () => Array.from(host.querySelectorAll('a')).map((a) => a.getAttribute('href'));
const button = (text: string) =>
    Array.from(host.querySelectorAll<HTMLButtonElement>('button')).find((node) =>
        node.textContent?.includes(text),
    ) ?? null;

it('offers two equal Read tiles, EPUB first, each opening its own copy', () => {
    render();
    const tiles = Array.from(host.querySelectorAll('a[href^="/reader/"]'));
    expect(tiles.map((tile) => tile.getAttribute('href'))).toEqual(['/reader/44', '/reader/41']);
    expect(tiles.map((tile) => tile.className)).toEqual([tiles[0]?.className, tiles[0]?.className]);
    expect(tiles[0]?.textContent).toContain('Read EPUB');
    expect(tiles[1]?.textContent).toContain('Read PDF');
    expect(host.textContent).not.toContain('Continue reading');
});

it('offers the recording beside the text, with its own way in and its note', () => {
    render(
        book({
            assets: [
                asset(41, 'pdf'),
                asset(50, 'pdf', { file_type: 'mp3', language_code: 'de' }),
                asset(51, 'pdf', {
                    file_type: 'audio/mp4',
                    original_filename: 'quest.m4b',
                    edition: { kind: 'audio', source_format: 'epub' },
                }),
            ],
        }),
    );
    expect(hrefs()).toEqual(['/reader/41', '/listen/51']);
    const tile = host.querySelector('a[href="/listen/51"]');
    expect(tile?.textContent).toContain('Listen');
    expect(tile?.textContent).toContain('Read by a synthetic voice from the EPUB.');
    act(() => button('Download')?.click());
    expect(hrefs()).toContain('/delivery/51');
    expect(host.textContent).toContain('M4B');
});

it('does not offer a recording that the player cannot open', () => {
    render(
        book({
            assets: [
                asset(41, 'pdf'),
                asset(50, 'pdf', { file_type: 'mp3', is_encrypted: '1' }),
                asset(51, 'pdf', { file_type: 'mp3', source_type: 'url' }),
            ],
        }),
    );
    expect(hrefs()).toEqual(['/reader/41']);
});

it('goes on listening where the last place was in the recording', () => {
    mockReader = readerState({
        status: 'ready',
        saved: true,
        progress: {
            id: 1,
            item_id: 9,
            version_id: 51,
            format: 'audio',
            locator: { format: 'audio', seconds: 3725, duration: 7450 },
            progress_percent: 50,
            last_read_at: '',
            created_at: '',
            updated_at: '',
        },
    });
    render(
        book({
            assets: [asset(41, 'pdf'), asset(44, 'epub'), asset(51, 'pdf', { file_type: 'm4b' })],
        }),
    );
    const resume = host.querySelector('a[href="/listen/51"]');
    expect(resume?.textContent).toBe('Continue listening1:02:05');
    expect(hrefs()).toEqual(['/listen/51', '/reader/44', '/reader/41']);
});

it('says of the recording one is in the middle of, not of the usual one, how it was made', () => {
    mockReader = readerState({
        status: 'ready',
        saved: true,
        progress: {
            id: 1,
            item_id: 9,
            version_id: 52,
            format: 'audio',
            locator: { format: 'audio', seconds: 10, duration: 100 },
            progress_percent: 10,
            last_read_at: '',
            created_at: '',
            updated_at: '',
        },
    });
    render(
        book({
            assets: [
                asset(44, 'epub'),
                asset(51, 'pdf', { file_type: 'm4b', is_primary: true }),
                asset(52, 'pdf', {
                    file_type: 'm4b',
                    edition: { kind: 'audio', source_format: 'epub' },
                }),
            ],
        }),
    );
    expect(hrefs()[0]).toBe('/listen/52');
    expect(host.textContent).toContain('Read by a synthetic voice from the EPUB.');
});

it('names the format inside a single tile', () => {
    render(book({ assets: [asset(41, 'pdf')] }));
    const tile = host.querySelector('a[href="/reader/41"]');
    expect(tile?.textContent).toContain('Read');
    expect(tile?.textContent).toContain('PDF: The printed pages, as published.');
});

it('turns a saved place into Continue reading with the other format one step away', () => {
    mockReader = readerState({
        status: 'ready',
        saved: true,
        progress: {
            id: 1,
            item_id: 9,
            version_id: 41,
            format: 'pdf',
            locator: { type: 'pdf', page: 112 },
            progress_percent: 37,
            last_read_at: '',
            created_at: '',
            updated_at: '',
        },
    });
    render();
    const resume = host.querySelector('a[href="/reader/41"]');
    expect(resume?.textContent).toContain('Continue reading');
    expect(resume?.textContent).toContain('PDF · Page 112');
    expect(resume?.querySelector<HTMLElement>('[style]')?.style.width).toBe('37%');
    expect(host.querySelector('a[href="/reader/44"]')?.textContent).toBe('Read the EPUB instead');
});

it('waits for the saved state before offering Save, then toggles through the shared hook', () => {
    mockReader = readerState({ status: 'loading', progress: null, saved: null });
    render();
    expect(button('Save to My Books')?.disabled).toBe(true);
    mockReader = readerState({ status: 'ready', progress: null, saved: true });
    mockSaved = true;
    render();
    const saved = button('Remove from My Books');
    expect(saved?.disabled).toBe(false);
    expect(saved?.getAttribute('aria-pressed')).toBe('true');
    expect(mockBookmarkArgs.at(-1)).toMatchObject({ itemId: 9, initialIsBookmarked: true });
    act(() => saved?.click());
    expect(mockChange).toHaveBeenCalledTimes(1);
});

it('lists only the tile copies under Download and closes on Escape', () => {
    render(book({ assets: [asset(41, 'pdf'), asset(42, 'pdf'), asset(44, 'epub')] }));
    const toggle = button('Download');
    act(() => toggle?.click());
    const menu = host.querySelector('ul');
    expect(Array.from(menu?.querySelectorAll('a') ?? []).map((a) => a.textContent)).toEqual([
        'PDF',
        'EPUB',
    ]);
    expect(toggle?.getAttribute('aria-expanded')).toBe('true');
    expect(toggle?.getAttribute('aria-controls')).toBe(menu?.id);
    act(() => menu?.querySelector('a')?.focus());
    act(() => {
        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
    });
    expect(host.querySelector('ul')).toBeNull();
    // Escape from a menu link returns focus to the toggle, which no longer names a missing menu.
    expect(host.ownerDocument.activeElement).toBe(toggle);
    expect(toggle?.hasAttribute('aria-controls')).toBe(false);
});

it('closes the Download menu when focus leaves it', () => {
    render(book({ assets: [asset(41, 'pdf'), asset(44, 'epub')] }));
    const toggle = button('Download');
    act(() => toggle?.click());
    act(() => host.querySelector<HTMLAnchorElement>('ul a')?.focus());
    act(() => button('Save to My Books')?.focus());
    expect(host.querySelector('ul')).toBeNull();
    // Safari focuses nothing on a click: a blur to nowhere must not drop the menu mid-click.
    act(() => toggle?.click());
    act(() => toggle?.focus());
    act(() => toggle?.blur());
    expect(host.querySelector('ul')).not.toBeNull();
});

it('offers a status check when a save could not be confirmed', () => {
    mockReader = readerState({ status: 'ready', progress: null, saved: false });
    mockSaved = null;
    render();
    const check = button('Check saved status');
    expect(check?.disabled).toBe(false);
    expect(check?.hasAttribute('aria-pressed')).toBe(false);
});

it('keeps the bookmark toggle and offers a progress retry when only the progress read failed', () => {
    mockReader = readerState({
        status: 'error',
        progress: null,
        saved: true,
        progressFailed: true,
    });
    mockSaved = true;
    render();
    const saved = button('Remove from My Books');
    expect(saved?.disabled).toBe(false);
    const retry = button('Try again');
    expect(retry?.disabled).toBe(false);
    act(() => retry?.click());
    expect(mockRetry).toHaveBeenCalledTimes(1);
    expect(mockChange).not.toHaveBeenCalled();
});

it('offers a status check when the saved state could not be read', () => {
    mockReader = readerState({
        status: 'error',
        progress: null,
        saved: null,
        savedFailed: true,
    });
    mockSaved = null;
    render();
    expect(mockBookmarkArgs.at(-1)).toMatchObject({ initialIsBookmarked: null });
    const check = button('Check saved status');
    expect(check?.disabled).toBe(false);
    expect(button('Try again')).toBeNull();
    act(() => check?.click());
    expect(mockChange).toHaveBeenCalledTimes(1);
});

it('asks a signed-out visitor to log in rather than showing tiles behind a denial', () => {
    mockAuth = { isLoggedIn: false, userId: 0 };
    render(
        book({
            assets: [],
            capabilities: { read_content: false },
            content_summary: { readable: true },
        }),
    );
    expect(host.textContent).toContain('Log in to read this book.');
    expect(hrefs()).toHaveLength(1);
    expect(hrefs()[0]).toContain('/wp-login.php');
    expect(hrefs()[0]).toContain(encodeURIComponent('/item/quest'));
    expect(hrefs()[0]).not.toContain('%23x');
    expect(mockReaderArgs.at(-1)?.[2]).toBe(false);
});

it('renders nothing when the current response denies reading to a signed-in member', () => {
    render(book({ capabilities: { read_content: false } }));
    expect(host.textContent).toBe('');
});

it('sends a signed-out reader of an open book to log in to save', () => {
    mockAuth = { isLoggedIn: false, userId: 0 };
    render();
    expect(host.querySelectorAll('a[href^="/reader/"]')).toHaveLength(2);
    expect(button('Save to My Books')).toBeNull();
    const save = Array.from(host.querySelectorAll('a')).find((a) =>
        a.textContent?.includes('Save to My Books'),
    );
    expect(save?.getAttribute('href')).toContain('/wp-login.php');
    expect(mockReaderArgs.at(-1)?.[2]).toBe(false);
});

it('says beside the copy that a program made it, and beside no other', () => {
    const edition = { kind: 'text', source_format: 'pdf', source_version_id: 41 };
    const note = 'Made by machine from the PDF. It may contain mistakes.';
    render(book({ assets: [asset(41, 'pdf'), asset(44, 'epub', { edition })] }));
    const copies = [...host.querySelectorAll('a[href^="/reader/"]')];
    expect(copies.map((each) => each.textContent?.includes(note))).toEqual([true, false]);

    // Also for somebody who goes on reading, whichever copy that was.
    mockReader = readerState({
        status: 'ready',
        saved: false,
        progress: {
            id: 1,
            item_id: 9,
            version_id: 44,
            format: 'epub',
            locator: { type: 'epub', progression: 0.4 } as never,
            progress_percent: 40,
            last_read_at: '2026-12-01 10:00:00',
            created_at: '2026-12-01 10:00:00',
            updated_at: '2026-12-01 10:00:00',
        },
    });
    render(book({ assets: [asset(41, 'pdf'), asset(44, 'epub', { edition })] }));
    expect(host.textContent).toContain('Continue reading');
    expect(host.textContent).toContain(`EPUB: ${note}`);
});

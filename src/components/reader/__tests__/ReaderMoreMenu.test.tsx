import { act, type AnchorHTMLAttributes, type ComponentProps, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { libraryReadRequest } from '../../../utils/libraryReadRequest';
import { readBookmarkState } from '../../../services/bookmarks';
import { editionDescriptor, editionRecord } from '../../../translation/relatedEditionTestFixture';
import { commentSettingsFixture } from '../../comments/commentTestFixture';
import { ReaderMoreMenu } from '../ReaderMoreMenu';

const mockSettings = commentSettingsFixture();
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../../utils/libraryReadRequest')>(
        '../../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
}));
jest.mock('../../../services/bookmarks', () => ({
    ...jest.requireActual<typeof import('../../../services/bookmarks')>(
        '../../../services/bookmarks',
    ),
    readBookmarkState: jest.fn(),
    setBookmarkState: jest.fn(),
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
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const readMock = jest.mocked(libraryReadRequest);
const bookmarkRead = jest.mocked(readBookmarkState);
let root: Root;
let mount: HTMLDivElement;
const priorSettings = window.freeLibrarySettings;

type Props = ComponentProps<typeof ReaderMoreMenu>;
const signedOut = { isLoggedIn: false, userId: 0, nonce: '' };
const callbacks = () => ({
    onClose: jest.fn(),
    onCopyCitation: jest.fn(),
    onOpenFile: jest.fn(),
    onShare: jest.fn(),
    onShowShortcuts: jest.fn(),
});
const render = async (overrides: Partial<Props> = {}, fns = callbacks()) => {
    const props: Props = {
        open: true,
        sheet: false,
        onClose: fns.onClose,
        triggerRef: { current: null },
        itemId: 10,
        itemSlug: 'translation',
        itemTitle: 'Translation',
        session: signedOut,
        loginUrl: '/login',
        onCopyCitation: fns.onCopyCitation,
        onOpenFile: fns.onOpenFile,
        openingFile: false,
        ...overrides,
    };
    await act(async () => root.render(<ReaderMoreMenu {...props} />));
    return fns;
};
const rows = () => Array.from(mount.querySelectorAll('button'));
const row = (label: string) =>
    rows().find((candidate) => candidate.textContent?.startsWith(label)) as
        HTMLButtonElement | undefined;
const rowLabels = () => rows().map((candidate) => candidate.textContent ?? '');
const dialog = () =>
    Array.from(document.body.children)
        .map((element) => element.shadowRoot?.querySelector('[role="dialog"]'))
        .find(Boolean);
const alsoIn = () =>
    Array.from(mount.querySelectorAll<HTMLAnchorElement>('a[lang]')).map((link) => ({
        text: link.textContent,
        lang: link.getAttribute('lang'),
        href: link.getAttribute('href'),
    }));

beforeEach(() => {
    readMock.mockReset();
    bookmarkRead.mockReset();
    window.freeLibrarySettings = mockSettings;
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
    window.freeLibrarySettings = priorSettings;
});

test('reads related editions once per item, also while the menu is closed', async () => {
    readMock.mockResolvedValue(editionDescriptor());
    await render({ open: false });
    expect(readMock).toHaveBeenCalledTimes(1);
    expect(mount.querySelector('button')).toBeNull();
    await render({ open: true });
    expect(readMock).toHaveBeenCalledTimes(1);
});

test('a note on this page stands here where the bar has no room for it', async () => {
    readMock.mockResolvedValue(editionDescriptor());
    const onNote = jest.fn();
    const fns = await render({ onNote });
    await act(async () => row('Add a note here')?.click());
    expect(onNote).toHaveBeenCalledTimes(1);
    expect(fns.onClose).toHaveBeenCalledTimes(1);
    await render({ onNote, noteDisabled: true }, fns);
    expect(row('Add a note here')).toHaveProperty('disabled', true);
    await render({ onNote: undefined }, fns);
    expect(row('Add a note here')).toBeUndefined();
});

test('the editions row closes the menu, opens a linked dialog and Escape closes it', async () => {
    readMock.mockResolvedValue(editionDescriptor());
    const fns = await render();
    expect(dialog()).toBeUndefined();
    await act(async () => row('Languages and editions')?.click());
    expect(fns.onClose).toHaveBeenCalledTimes(1);
    // The parent answers onClose by closing the menu; the dialog outlives it.
    await render({ open: false }, fns);
    expect(dialog()?.getAttribute('aria-label')).toBe('Languages and editions');
    expect(dialog()?.querySelector('a')?.getAttribute('href')).toBe('/item/source-edition');
    act(() => document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' })));
    expect(dialog()).toBeUndefined();
});

test('an open editions dialog expires when the item changes and does not revive after a later read', async () => {
    readMock
        .mockResolvedValueOnce(editionDescriptor())
        .mockResolvedValueOnce(editionDescriptor(11))
        .mockResolvedValueOnce(editionDescriptor());
    await render();
    await act(async () => row('Languages and editions')?.click());
    expect(dialog()).toBeTruthy();
    await render({ itemId: 11 });
    expect(dialog()).toBeUndefined();
    // Back to the first item: the earlier dialog stays closed.
    await render({ itemId: 10 });
    expect(dialog()).toBeUndefined();
    expect(readMock).toHaveBeenCalledTimes(3);
});

test('Also in names each other language in that language and links to its record', async () => {
    readMock.mockResolvedValue(
        editionDescriptor(10, {
            related_items: [
                editionRecord(),
                editionRecord({ item_id: 12, slug: 'hungarian', language_codes: ['hu'] }),
            ],
        }),
    );
    await render();
    expect(mount.textContent).toContain('Also in');
    expect(alsoIn()).toEqual([
        { text: 'Deutsch', lang: 'de', href: '/item/source-edition' },
        { text: 'Magyar', lang: 'hu', href: '/item/hungarian' },
    ]);
});

test('Also in leaves out the current language, repeats and records without a path', async () => {
    readMock.mockResolvedValue(
        editionDescriptor(10, {
            related_items: [
                editionRecord({ item_id: 12, slug: 'french-again', language_codes: ['fr'] }),
                editionRecord({ item_id: 13, slug: '', language_codes: ['es'] }),
                editionRecord({ item_id: 14, slug: 'german-a', language_codes: ['de'] }),
                editionRecord({ item_id: 15, slug: 'german-b', language_codes: ['de'] }),
                // The first language not already shown is the one offered.
                editionRecord({ item_id: 16, slug: 'multi', language_codes: ['fr', 'it'] }),
                editionRecord({ item_id: 17, slug: 'undetermined', language_codes: ['und'] }),
            ],
        }),
    );
    await render();
    expect(alsoIn().map((link) => link.lang)).toEqual(['de', 'it']);
    expect(alsoIn().find((link) => link.lang === 'de')?.href).toBe('/item/german-a');
});

test('a read that fails offers a retry that reads again', async () => {
    readMock
        .mockRejectedValueOnce(new Error('synthetic connection'))
        .mockResolvedValueOnce(editionDescriptor());
    await render();
    expect(row('Languages and editions')).toBeUndefined();
    await act(async () => row('Retry loading related editions')?.click());
    expect(readMock).toHaveBeenCalledTimes(2);
    expect(row('Languages and editions')).toBeDefined();
});

test('a signed-out reader gets a Save to My Books link to the login page', async () => {
    readMock.mockResolvedValue(editionDescriptor());
    await render();
    const link = Array.from(mount.querySelectorAll('a')).find(
        (candidate) => candidate.textContent === 'Save to My Books',
    );
    expect(link?.getAttribute('href')).toBe('/login');
    expect(bookmarkRead).not.toHaveBeenCalled();
});

test.each([
    [false, 'Save to My Books'],
    [true, 'Remove from My Books'],
])(
    'a signed-in reader sees Checking My Books until the state is read (saved: %s)',
    async (saved, label) => {
        readMock.mockResolvedValue(editionDescriptor());
        let resolve!: (value: boolean) => void;
        bookmarkRead.mockReturnValue(new Promise<boolean>((yes) => (resolve = yes)));
        await render({ session: { isLoggedIn: true, userId: 5, nonce: 'n' } });
        expect(bookmarkRead).toHaveBeenCalledWith(5, 10, expect.any(AbortSignal));
        expect(row('Checking My Books…')?.disabled).toBe(true);
        await act(async () => resolve(saved));
        expect(row('Checking My Books…')).toBeUndefined();
        expect(row(label)?.disabled).toBe(false);
        expect(rowLabels()).not.toContain(saved ? 'Save to My Books' : 'Remove from My Books');
    },
);

test('a failed saved-state read offers to check again, and checking reads it again', async () => {
    readMock.mockResolvedValue(editionDescriptor());
    bookmarkRead.mockRejectedValueOnce(new Error('offline')).mockResolvedValueOnce(true);
    await render({ session: { isLoggedIn: true, userId: 5, nonce: 'n' } });
    await act(async () => undefined);
    expect(row('Check saved status')?.disabled).toBe(false);
    await act(async () => row('Check saved status')?.click());
    await act(async () => undefined);
    expect(bookmarkRead).toHaveBeenCalledTimes(2);
    expect(row('Remove from My Books')?.disabled).toBe(false);
});

test('the saved state is not read while the menu is closed', async () => {
    readMock.mockResolvedValue(editionDescriptor());
    bookmarkRead.mockResolvedValue(false);
    await render({ open: false, session: { isLoggedIn: true, userId: 5, nonce: 'n' } });
    expect(bookmarkRead).not.toHaveBeenCalled();
});

test('phones get the same menu entries and wording as wider screens', async () => {
    readMock.mockResolvedValue(editionDescriptor());
    const select = jest.fn();
    const fns = await render({
        sheet: true,
        onShare: callbacks().onShare,
        onShowShortcuts: callbacks().onShowShortcuts,
        formatSwitches: [{ id: 7, label: 'Read the EPUB instead', onSelect: select }],
    });
    expect(row('Share this place')).toBeDefined();
    expect(row('Read the EPUB instead')).toBeDefined();
    expect(row('Open the file')).toBeDefined();
    expect(rowLabels().some((label) => label.includes('in a new tab'))).toBe(false);
    expect(row('Full screen')).toBeUndefined();
    expect(row('Keyboard shortcuts')).toBeDefined();
    await act(async () => row('Read the EPUB instead')?.click());
    expect(fns.onClose).toHaveBeenCalledTimes(1);
    expect(select).toHaveBeenCalledTimes(1);
});

test('wider screens get the same menu entries and wording as phones', async () => {
    readMock.mockResolvedValue(editionDescriptor());
    await render({ onShowShortcuts: () => undefined, onShare: () => undefined });
    expect(row('Keyboard shortcuts')).toBeDefined();
    expect(row('Open the file')).toBeDefined();
    expect(rowLabels().some((label) => label.includes('in a new tab'))).toBe(false);
    expect(row('Share this place')).toBeDefined();
    expect(row('Full screen')).toBeUndefined();
    expect(row('Leave full screen')).toBeUndefined();
});

test('every action closes the menu before it runs', async () => {
    readMock.mockResolvedValue(editionDescriptor());
    const order: string[] = [];
    const fns = {
        onClose: jest.fn(() => order.push('close')),
        onCopyCitation: jest.fn(() => order.push('citation')),
        onOpenFile: jest.fn(() => order.push('file')),
        onShare: jest.fn(() => order.push('share')),
        onShowShortcuts: jest.fn(() => order.push('shortcuts')),
    };
    await render({ onShare: fns.onShare, onShowShortcuts: fns.onShowShortcuts }, fns);
    for (const [label, name] of [
        ['Share this place', 'share'],
        ['Copy citation', 'citation'],
        ['Open the file', 'file'],
        ['Keyboard shortcuts', 'shortcuts'],
    ]) {
        order.length = 0;
        await act(async () => row(label as string)?.click());
        expect(order).toEqual(['close', name]);
    }
});

test('Open the file is disabled and says so while the file is opening', async () => {
    readMock.mockResolvedValue(editionDescriptor());
    await render({ openingFile: true });
    expect(row('Opening the file…')?.disabled).toBe(true);
});

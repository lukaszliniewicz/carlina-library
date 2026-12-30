import { act, useState } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import {
    ReaderNotesPanel,
    useReaderNotesDraft,
    type ReaderNotesPanelProps,
} from '../ReaderNotesPanel';
import type { ReaderAnnotation } from '../readerAnnotations';
import type { ReaderContentEntry, ReaderLocationState } from '../readerNavigationTypes';
import type { ReaderAnnotationFilter } from '../readerAnnotationPresentation';
import { readerAnnotation, readerPayload } from '../__fixtures__/readerState';

jest.mock('../readerNoteField');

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

const entry = (label: string, page: number): ReaderContentEntry => ({
    id: label,
    label,
    locator: { format: 'pdf', page },
    children: [],
});
// Two chapters: "Beginnings" from page 1 and "Endings" from page 10.
const contents = [entry('Beginnings', 1), entry('Endings', 10)];

const saved = (
    id: number,
    page: number,
    overrides: Partial<ReaderAnnotation> = {},
): ReaderAnnotation => ({
    ...readerAnnotation(id),
    locator: { format: 'pdf', page, page_count: 40 },
    ...overrides,
});
// Deliberately out of book order: the panel, not the caller, does the ordering.
const bookmarks = [
    saved(1, 12, { annotation_type: 'bookmark' }),
    saved(4, 11, { annotation_type: 'bookmark' }),
];
const selections = [
    saved(5, 14, {
        annotation_type: 'highlight',
        selected_text: 'a closing sentence',
        note: 'Remember this ending',
        tags: ['theme', 'Other'],
    }),
    saved(2, 3, {
        annotation_type: 'highlight',
        selected_text: 'an opening sentence',
        tags: ['Theme'],
    }),
    saved(3, 2, { annotation_type: 'note', note: 'Early thoughts' }),
];

const base = (overrides: Partial<ReaderNotesPanelProps> = {}): ReaderNotesPanelProps => ({
    payload: readerPayload(),
    owner: null,
    contents,
    currentLocation: null,
    bookmarks,
    selectionAnnotations: selections,
    focusedAnnotationId: null,
    annotationFilter: 'all',
    annotationTagFilter: '',
    pendingLocationNoteLocation: null,
    isReadingStateLoading: false,
    readingStateError: '',
    isSavingLocationNote: false,
    busyAnnotationIds: [],
    noteEditRequest: null,
    onAnnotationShare: jest.fn(),
    onAnnotationFilterChange: jest.fn(),
    onAnnotationTagFilterChange: jest.fn(),
    onBookmarkSelect: jest.fn(),
    onCreateLocationNote: jest.fn(async () => true),
    onCancelPendingLocationNote: jest.fn(),
    onUpdateBookmarkNote: jest.fn(async () => true),
    onUpdateBookmarkCitation: jest.fn(async () => true),
    onUpdateBookmarkTags: jest.fn(async () => true),
    onDeleteBookmark: jest.fn(),
    ...overrides,
});

const render = async (props: ReaderNotesPanelProps, compact = false) => {
    await act(async () => root.render(<ReaderNotesPanel {...props} compact={compact} />));
};
/** The filters live in the parent in the reader; this keeps them in state and still reports calls. */
const renderStateful = async (props: ReaderNotesPanelProps, compact = false) => {
    const Harness = () => {
        const [filter, setFilter] = useState<ReaderAnnotationFilter>('all');
        const [tag, setTag] = useState('');
        return (
            <ReaderNotesPanel
                {...props}
                compact={compact}
                annotationFilter={filter}
                annotationTagFilter={tag}
                onAnnotationFilterChange={(next) => {
                    props.onAnnotationFilterChange(next);
                    setFilter(next);
                }}
                onAnnotationTagFilterChange={(next) => {
                    props.onAnnotationTagFilterChange(next);
                    setTag(next);
                }}
            />
        );
    };
    await act(async () => root.render(<Harness />));
};

const headings = () => Array.from(host.querySelectorAll('h3')).map((h) => h.textContent);
const cardIds = () =>
    Array.from(host.querySelectorAll('[data-reader-annotation-id]')).map((card) =>
        Number(card.getAttribute('data-reader-annotation-id')),
    );
const button = (label: string, scope: ParentNode = document) =>
    Array.from(scope.querySelectorAll('button')).find(
        (candidate) =>
            candidate.textContent?.trim() === label ||
            candidate.getAttribute('aria-label') === label,
    );
const click = async (element: Element | undefined) => {
    if (!element) throw new Error('Missing element to click.');
    await act(async () => (element as HTMLElement).click());
};
const card = (id: number) =>
    host.querySelector(`[data-reader-annotation-id="${id}"]`) as HTMLElement;
const openMenu = async (id: number) =>
    click(card(id).querySelector('button[aria-label^="Actions for this"]') ?? undefined);
const type = async (element: HTMLInputElement | HTMLTextAreaElement, value: string) => {
    const prototype =
        element instanceof HTMLTextAreaElement ? HTMLTextAreaElement : HTMLInputElement;
    await act(async () => {
        Object.getOwnPropertyDescriptor(prototype.prototype, 'value')?.set?.call(element, value);
        element.dispatchEvent(new Event('input', { bubbles: true }));
    });
};

test('cards are grouped under chapter headings in book order and sorted by position within', async () => {
    await render(base());
    expect(headings()).toEqual(['Beginnings', 'Endings']);
    expect(cardIds()).toEqual([3, 2, 4, 1, 5]);
    const sections = Array.from(host.querySelectorAll('section'));
    expect(
        sections.map((section) =>
            Array.from(section.querySelectorAll('[data-reader-annotation-id]')).map((c) =>
                c.getAttribute('data-reader-annotation-id'),
            ),
        ),
    ).toEqual([
        ['3', '2'],
        ['4', '1', '5'],
    ]);
});

test('a saved chapter on the locator wins, and chapters follow the position of their first card', async () => {
    const early = saved(6, 30, { annotation_type: 'bookmark' });
    const late = saved(7, 31, { annotation_type: 'bookmark' });
    const both = [late, early].map((annotation) => ({
        ...annotation,
        locator: { ...(annotation.locator as object), chapter: 'Appendix' },
    }));
    await render(
        base({ bookmarks: both, selectionAnnotations: [selections[1] as ReaderAnnotation] }),
    );
    expect(headings()).toEqual(['Beginnings', 'Appendix']);
    expect(cardIds()).toEqual([2, 6, 7]);
});

test('without chapters there are no headings at all', async () => {
    await render(base({ contents: [] }));
    expect(headings()).toEqual([]);
    expect(cardIds()).toEqual([3, 2, 4, 1, 5]);
});

test('the Filter control narrows by type', async () => {
    const props = base();
    await renderStateful(props);
    await click(button('Filter'));
    const dialog = document.querySelector('[role="dialog"][aria-label="Filter"]');
    expect(dialog).not.toBeNull();
    await click(button('Highlights2', dialog ?? document));
    expect(props.onAnnotationFilterChange).toHaveBeenCalledWith('highlight');
    expect(cardIds()).toEqual([2, 5]);
    expect(host.textContent).toContain('2 of 5 items');
    // Narrowing closes the control; the chip above the list undoes it.
    expect(document.querySelector('[role="dialog"][aria-label="Filter"]')).toBeNull();
    await click(button('Stop showing only Highlights'));
    expect(props.onAnnotationFilterChange).toHaveBeenLastCalledWith('all');
    expect(cardIds()).toEqual([3, 2, 4, 1, 5]);
});

test('the filter offers only the types that exist, with their counts', async () => {
    await render(base({ selectionAnnotations: [selections[1] as ReaderAnnotation] }));
    await click(button('Filter'));
    const dialog = document.querySelector('[role="dialog"][aria-label="Filter"]') as HTMLElement;
    const labels = Array.from(dialog.querySelectorAll('button[aria-pressed]')).map(
        (candidate) => candidate.textContent,
    );
    expect(labels).toEqual(['All3', 'Bookmarks2', 'Highlights1', '#Theme1']);
});

test('the Filter control narrows by tag, ignoring case, and the tag chip undoes it', async () => {
    const props = base();
    await renderStateful(props);
    await click(button('Filter'));
    const dialog = document.querySelector('[role="dialog"][aria-label="Filter"]') ?? document;
    await click(button('#theme2', dialog));
    expect(props.onAnnotationTagFilterChange).toHaveBeenCalledWith('theme');
    expect(cardIds()).toEqual([2, 5]);
    await click(button('Stop filtering by #theme'));
    expect(props.onAnnotationTagFilterChange).toHaveBeenLastCalledWith('');
    expect(cardIds()).toEqual([3, 2, 4, 1, 5]);
});

test('search filters by text, note, chapter and tag', async () => {
    await render(base());
    const search = host.querySelector('input[type="search"]') as HTMLInputElement;
    await type(search, 'opening');
    expect(cardIds()).toEqual([2]);
    await type(search, 'REMEMBER');
    expect(cardIds()).toEqual([5]);
    await type(search, 'other');
    expect(cardIds()).toEqual([5]);
    // A chapter name finds every card in it.
    await type(search, 'endings');
    expect(cardIds()).toEqual([4, 1, 5]);
    expect(host.textContent).toContain('3 of 5 items');
});

test('a card that somebody is writing on stays, whatever is searched for', async () => {
    await render(base());
    await openMenu(5);
    await click(button('Edit note'));
    const input = card(5).querySelector('textarea');
    await type(host.querySelector('input[type="search"]') as HTMLInputElement, 'opening');
    expect(cardIds()).toEqual([2, 5]);
    expect(card(5).querySelector('textarea')).toBe(input);
});

test('nothing matching offers Show everything, which clears search and filters', async () => {
    const props = base();
    await renderStateful(props);
    const search = host.querySelector('input[type="search"]') as HTMLInputElement;
    await type(search, 'zebra');
    expect(cardIds()).toEqual([]);
    expect(host.textContent).toContain('Nothing matches.');
    await click(button('Show everything'));
    expect(props.onAnnotationFilterChange).toHaveBeenCalledWith('all');
    expect(props.onAnnotationTagFilterChange).toHaveBeenCalledWith('');
    expect((host.querySelector('input[type="search"]') as HTMLInputElement).value).toBe('');
    expect(cardIds()).toEqual([3, 2, 4, 1, 5]);
    expect(host.textContent).not.toContain('Nothing matches.');
});

test('a filter that leaves nothing also offers Show everything', async () => {
    const props = base({ annotationFilter: 'citation' });
    await render(props);
    expect(cardIds()).toEqual([]);
    expect(host.textContent).toContain('Nothing matches.');
    await click(button('Show everything'));
    expect(props.onAnnotationFilterChange).toHaveBeenCalledWith('all');
});

test('the actions menu ends with Delete, which deletes at once with no confirmation', async () => {
    const props = base();
    await render(props);
    await openMenu(2);
    const menu = document.querySelector('[role="menu"]') as HTMLElement;
    expect(menu).not.toBeNull();
    const items = Array.from(menu.querySelectorAll('[role="menuitem"]')).map((item) =>
        item.textContent?.trim(),
    );
    expect(items[items.length - 1]).toBe('Delete');
    await click(button('Delete', menu));
    expect(props.onDeleteBookmark).toHaveBeenCalledTimes(1);
    expect(props.onDeleteBookmark).toHaveBeenCalledWith(2);
    expect(document.querySelector('[role="menu"]')).toBeNull();
    expect(document.querySelector('[role="alertdialog"]')).toBeNull();
});

test('Edit note opens the composer with the note, and saving updates it', async () => {
    const props = base();
    await render(props);
    await openMenu(5);
    await click(button('Edit note'));
    const input = card(5).querySelector('textarea') as HTMLTextAreaElement;
    expect(input.value).toBe('Remember this ending');
    await type(input, 'Remember this ending, twice');
    await click(button('Save note', card(5)));
    expect(props.onUpdateBookmarkNote).toHaveBeenCalledWith(
        5,
        'Remember this ending, twice',
        expect.any(Function),
    );
    // A saved edit closes the composer.
    expect(card(5).querySelector('textarea')).toBeNull();
});

test('a bookmark that carries citation text can still copy and edit it', async () => {
    await render(
        base({
            bookmarks: [
                saved(1, 12, {
                    annotation_type: 'bookmark',
                    citation_text: 'Author, A. (2020). <em>Title</em>.',
                }),
            ],
            selectionAnnotations: [],
        }),
    );
    await openMenu(1);
    const menu = document.querySelector('[role="menu"]') as HTMLElement;
    const items = Array.from(menu.querySelectorAll('[role="menuitem"]')).map((item) =>
        item.textContent?.trim(),
    );
    expect(items).toEqual(expect.arrayContaining(['Copy citation', 'Edit citation']));
    await click(button('Edit citation', menu));
    expect((card(1).querySelector('textarea') as HTMLTextAreaElement).value).toBe(
        'Author, A. (2020). Title.',
    );
});

test('a row without citation text offers no citation actions', async () => {
    await render(base());
    await openMenu(5);
    const menu = document.querySelector('[role="menu"]') as HTMLElement;
    const items = Array.from(menu.querySelectorAll('[role="menuitem"]')).map((item) =>
        item.textContent?.trim(),
    );
    expect(items).not.toContain('Edit citation');
    expect(items).not.toContain('Copy citation');
});

test("the reader's draft outlives the panel: a closed and reopened panel keeps the typing", async () => {
    let setShown: (shown: boolean) => void = () => undefined;
    const props = base();
    const Harness = () => {
        const [shown, show] = useState(true);
        setShown = show;
        const notesDraft = useReaderNotesDraft(1);
        return shown ? (
            <ReaderNotesPanel {...props} notesDraft={notesDraft} compact={false} />
        ) : null;
    };
    await act(async () => root.render(<Harness />));
    await openMenu(5);
    await click(button('Edit note'));
    await type(card(5).querySelector('textarea') as HTMLTextAreaElement, 'Half a thought');
    const search = host.querySelector('input[type="search"]') as HTMLInputElement;
    await type(search, 'ending');
    await act(async () => setShown(false));
    await act(async () => setShown(true));
    expect((card(5).querySelector('textarea') as HTMLTextAreaElement).value).toBe('Half a thought');
    expect((host.querySelector('input[type="search"]') as HTMLInputElement).value).toBe('ending');
});

test('a card without a note offers Add a note', async () => {
    await render(base());
    await openMenu(2);
    expect(button('Add a note')).toBeDefined();
    expect(button('Edit note')).toBeUndefined();
});

test('a failed save keeps the composer open', async () => {
    const props = base({ onUpdateBookmarkNote: jest.fn(async () => false) });
    await render(props);
    await openMenu(5);
    await click(button('Edit note'));
    await click(button('Save note', card(5)));
    expect(card(5).querySelector('textarea')).not.toBeNull();
});

test('starting an edit on another card asks before discarding a dirty inline edit', async () => {
    const props = base();
    await render(props);
    await openMenu(5);
    await click(button('Edit note'));
    const firstEditor = card(5).querySelector('textarea') as HTMLTextAreaElement;
    await type(firstEditor, 'Unsaved thought for five');

    await openMenu(2);
    await click(button('Add a note'));
    expect(card(5).querySelector('textarea')?.value).toBe('Unsaved thought for five');
    expect(card(2).querySelector('textarea')).toBeNull();
    expect(host.textContent).toContain('Discard your changes?');

    await click(button('Keep editing'));
    expect(card(5).querySelector('textarea')?.value).toBe('Unsaved thought for five');
    expect(card(2).querySelector('textarea')).toBeNull();
    expect(host.textContent).not.toContain('Discard your changes?');

    await openMenu(2);
    await click(button('Add a note'));
    expect(host.textContent).toContain('Discard your changes?');
    await click(button('Discard'));
    expect(card(5).querySelector('textarea')).toBeNull();
    expect(card(2).querySelector('textarea')?.value).toBe('');
});

test('a new noteEditRequest opens the composer for that annotation, once per request', async () => {
    const handled = jest.fn();
    const props = base({ onNoteEditRequestHandled: handled });
    await render(props);
    expect(host.querySelector('textarea')).toBeNull();
    await render({ ...props, noteEditRequest: { id: 1, annotationId: 2 } });
    expect(card(2).querySelector('textarea')).not.toBeNull();
    expect(handled).toHaveBeenCalledTimes(1);
    // Cancelling and re-rendering with the same request does not reopen it.
    await click(button('Cancel', card(2)));
    await render({ ...props, noteEditRequest: { id: 1, annotationId: 2 } });
    expect(card(2).querySelector('textarea')).toBeNull();
    // A new request does.
    await render({ ...props, noteEditRequest: { id: 2, annotationId: 2 } });
    expect(card(2).querySelector('textarea')).not.toBeNull();
});

test('a request for an annotation that is not listed opens nothing', async () => {
    const handled = jest.fn();
    await render(
        base({ noteEditRequest: { id: 1, annotationId: 999 }, onNoteEditRequestHandled: handled }),
    );
    expect(host.querySelector('textarea')).toBeNull();
    expect(handled).not.toHaveBeenCalled();
});

test('compact screens get the actions as a sheet dialog, not a menu', async () => {
    const props = base();
    await render(props, true);
    await openMenu(2);
    expect(document.querySelector('[role="menu"]')).toBeNull();
    expect(
        card(2).querySelector('button[aria-label^="Actions"]')?.getAttribute('aria-haspopup'),
    ).toBe('dialog');
    const sheet = document.querySelector(
        '[role="dialog"][data-reader-overlay-panel]',
    ) as HTMLElement;
    expect(sheet).not.toBeNull();
    expect(sheet.querySelector('[role="menuitem"]')).toBeNull();
    const labels = Array.from(sheet.querySelectorAll('button')).map((b) => b.textContent?.trim());
    expect(labels).toEqual(expect.arrayContaining(['Add a note', 'Share', 'Delete']));
    await click(button('Delete', sheet));
    expect(props.onDeleteBookmark).toHaveBeenCalledWith(2);
});

test('wider screens give the card button a menu popup', async () => {
    await render(base());
    expect(
        card(2).querySelector('button[aria-label^="Actions"]')?.getAttribute('aria-haspopup'),
    ).toBe('menu');
});

test("clicking a card's heading button selects that annotation", async () => {
    const props = base();
    await render(props);
    const heading = card(2).querySelector('button') as HTMLButtonElement;
    expect(heading.textContent).toContain('Highlight');
    expect(heading.textContent).toContain('Page 3 of 40');
    await click(heading);
    expect(props.onBookmarkSelect).toHaveBeenCalledTimes(1);
    expect(props.onBookmarkSelect).toHaveBeenCalledWith(selections[1] as ReaderAnnotation);
});

test('a place note typed at one place survives starting another', async () => {
    const props = base();
    let showPlace: (value: ReaderLocationState | null) => void = () => undefined;
    const Harness = () => {
        const notesDraft = useReaderNotesDraft(1);
        const [pending, setPending] = useState<ReaderLocationState | null>(null);
        showPlace = setPending;
        return (
            <ReaderNotesPanel
                {...props}
                notesDraft={notesDraft}
                pendingLocationNoteLocation={pending}
                compact={false}
            />
        );
    };
    await act(async () => root.render(<Harness />));
    const place = (key: string, page: number): ReaderLocationState => ({
        format: 'pdf',
        locator: { format: 'pdf', page },
        progress_percent: 10,
        label: `Page ${page}`,
        key,
        observed_at: 0,
    });
    await act(async () => showPlace(place('first', 1)));
    await type(host.querySelector('textarea')!, 'First thought');
    const first = host.querySelector('textarea');
    await act(async () => showPlace(place('second', 2)));
    // A field of its own, so what is being said about the first place cannot come out here.
    expect(host.querySelector('textarea')).not.toBe(first);
    await type(host.querySelector('textarea')!, 'Second thought');
    // Back at the first place its own unsaved text is still there.
    await act(async () => showPlace(place('first', 1)));
    expect((host.querySelector('textarea') as HTMLTextAreaElement).value).toBe('First thought');
    await act(async () => showPlace(place('second', 2)));
    expect((host.querySelector('textarea') as HTMLTextAreaElement).value).toBe('Second thought');
});

test('a restored place-note draft is not treated as saved when Cancel is pressed', async () => {
    const props = base({
        pendingLocationNoteLocation: {
            format: 'pdf',
            locator: { format: 'pdf', page: 1 },
            progress_percent: 10,
            label: 'Page 1',
            key: 'restored',
            observed_at: 0,
        },
        notesDraft: {
            search: '',
            setSearch: jest.fn(),
            editing: null,
            setEditing: jest.fn(),
            pendingNotes: { restored: 'Restored text' },
            setPendingNote: jest.fn(),
        },
    });
    await render(props);
    await click(button('Cancel'));
    expect(props.onCancelPendingLocationNote).not.toHaveBeenCalled();
    expect(host.textContent).toContain('Discard your changes?');
});

test('Escape in the tag or citation editor cancels it like its Cancel button', async () => {
    const props = base();
    await render(props);
    await openMenu(5);
    await click(button('Edit tags'));
    const input = card(5).querySelector('input[aria-label="Tags"]') as HTMLInputElement;
    await type(input, 'new tag');
    await act(async () => {
        input.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }),
        );
    });
    expect(card(5).querySelector('input[aria-label="Tags"]')).toBeNull();
    expect(props.onUpdateBookmarkTags).not.toHaveBeenCalled();
});

test('the filter menu is capped to the room it has and scrolls', async () => {
    await render(base());
    await click(button('Filter'));
    const menu = document.querySelector('[role="dialog"][aria-label="Filter"]') as HTMLElement;
    expect(menu).not.toBeNull();
    expect(menu.className).toContain('overflow-y-auto');
    const maxHeight = Number.parseInt(menu.style.maxHeight, 10);
    expect(Number.isFinite(maxHeight)).toBe(true);
    expect(maxHeight).toBeGreaterThan(0);
    expect(maxHeight).toBeLessThanOrEqual(window.innerHeight);
});

test('an open menu leaves arrow keys to fields outside it', async () => {
    await render(base());
    await click(button('Filter'));
    const search = host.querySelector('input[type="search"]') as HTMLInputElement;
    act(() => search.focus());
    const event = new KeyboardEvent('keydown', {
        key: 'ArrowDown',
        bubbles: true,
        cancelable: true,
    });
    act(() => search.dispatchEvent(event));
    expect(event.defaultPrevented).toBe(false);
    expect(search.ownerDocument.activeElement).toBe(search);
});

test('empty and loading states', async () => {
    await render(base({ bookmarks: [], selectionAnnotations: [] }));
    expect(host.textContent).toContain('Nothing saved in this book yet.');
    expect(host.querySelector('input[type="search"]')).toBeNull();
    await render(base({ isReadingStateLoading: true }));
    expect(host.textContent).toContain('Loading your notes…');
    expect(cardIds()).toEqual([]);
});

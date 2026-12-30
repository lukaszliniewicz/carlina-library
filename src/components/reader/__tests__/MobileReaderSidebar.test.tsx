import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { MobileReaderSidebar, type ReaderSidebarProps } from '../ReaderWorkspaceSidebar';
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

const place = {
    format: 'pdf' as const,
    locator: { format: 'pdf', page: 3, page_count: 40 },
    progress_percent: 7,
    label: 'Page 3 of 40',
    key: 'pdf:3',
    observed_at: 1,
};

const props = (overrides: Partial<ReaderSidebarProps> = {}): ReaderSidebarProps => ({
    activeTab: 'annotations',
    sidebarWidth: 320,
    onTabChange: jest.fn(),
    onContentSelect: jest.fn(),
    onContentShare: jest.fn(),
    onResizeStart: jest.fn(),
    onResizeChange: jest.fn(),
    payload: readerPayload(),
    owner: null,
    contents: [],
    currentLocation: place,
    bookmarks: [],
    selectionAnnotations: [
        { ...readerAnnotation(5), annotation_type: 'note', note: 'Early thoughts' },
    ],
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

const drawer = () => host.querySelector('[data-reader-workspace-drawer]') as HTMLElement | null;
const escape = (target: Element) =>
    act(async () => {
        target.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }),
        );
    });
const typeInto = (textarea: HTMLTextAreaElement, value: string) => {
    const setter = Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype, 'value')?.set;
    setter?.call(textarea, value);
    textarea.dispatchEvent(new Event('input', { bubbles: true }));
};

test('the keys that open the drawer close it from within, and no others do', async () => {
    const onClose = jest.fn();
    const press = async (activeTab: 'contents' | 'annotations', key: string) => {
        await act(async () =>
            root.render(<MobileReaderSidebar {...props({ activeTab })} isOpen onClose={onClose} />),
        );
        onClose.mockClear();
        const event = new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true });
        await act(async () => drawer()?.dispatchEvent(event));
        // Handled here, so the reader does not open it again.
        expect(event.defaultPrevented).toBe(onClose.mock.calls.length === 1);
        return onClose.mock.calls.length;
    };
    expect([await press('contents', 'c'), await press('contents', 's')]).toEqual([1, 1]);
    expect([await press('contents', 'm'), await press('contents', 'd')]).toEqual([0, 0]);
    expect([await press('annotations', 'm'), await press('annotations', 'c')]).toEqual([1, 0]);
});

test('a new note opened with the drawer keeps the focus; Escape in it cancels the note only', async () => {
    const onClose = jest.fn();
    const onCancel = jest.fn();
    await act(async () =>
        root.render(
            <MobileReaderSidebar
                {...props({
                    pendingLocationNoteLocation: place,
                    onCancelPendingLocationNote: onCancel,
                })}
                isOpen
                onClose={onClose}
            />,
        ),
    );
    const composer = host.querySelector('textarea') as HTMLTextAreaElement;
    expect(composer).not.toBeNull();
    expect(host.ownerDocument.activeElement).toBe(composer);
    await escape(composer);
    expect(onCancel).toHaveBeenCalledTimes(1);
    expect(onClose).not.toHaveBeenCalled();
});

test('dismissing the drawer with a dirty note asks first, and clean notes close at once', async () => {
    const onClose = jest.fn();
    const onCancel = jest.fn();
    await act(async () =>
        root.render(
            <MobileReaderSidebar
                {...props({
                    pendingLocationNoteLocation: place,
                    onCancelPendingLocationNote: onCancel,
                })}
                isOpen
                onClose={onClose}
            />,
        ),
    );
    const textarea = host.querySelector('textarea')!;
    await act(async () => typeInto(textarea, 'Unsaved location note'));
    // Escape outside the textarea would close the drawer; with a dirty draft it asks inline.
    await escape(drawer() as HTMLElement);
    expect(host.textContent).toContain('Discard your changes?');
    expect(onClose).not.toHaveBeenCalled();
    act(() =>
        [...host.querySelectorAll('button')]
            .find((button) => button.textContent === 'Keep editing')!
            .click(),
    );
    expect(host.textContent).not.toContain('Discard your changes?');
    expect(textarea.value).toBe('Unsaved location note');
    // The Done control takes the same path.
    act(() =>
        [...host.querySelectorAll('button')]
            .find((button) => button.textContent === 'Done')!
            .click(),
    );
    expect(host.textContent).toContain('Discard your changes?');
    expect(onClose).not.toHaveBeenCalled();
    act(() =>
        [...host.querySelectorAll('button')]
            .find((button) => button.textContent === 'Discard')!
            .click(),
    );
    expect(onCancel).toHaveBeenCalledTimes(1);
    expect(onClose).toHaveBeenCalledTimes(1);
});

test('Escape elsewhere in the drawer closes it, and the drawer takes focus when nothing has it', async () => {
    const onClose = jest.fn();
    await act(async () =>
        root.render(<MobileReaderSidebar {...props()} isOpen onClose={onClose} />),
    );
    expect(host.ownerDocument.activeElement).toBe(drawer());
    await escape(drawer() as HTMLElement);
    expect(onClose).toHaveBeenCalledTimes(1);
});

test('the phone drawer inerts the rest of the reader while open and restores it after', async () => {
    const shellHost = document.createElement('div');
    shellHost.dataset.freeLibraryReaderShell = 'true';
    host.replaceChildren(shellHost);
    const innerRoot = createRoot(shellHost);
    try {
        await act(async () =>
            innerRoot.render(
                <>
                    <header data-testid="chrome">Reader chrome</header>
                    <MobileReaderSidebar {...props()} isOpen onClose={jest.fn()} />
                </>,
            ),
        );
        const chrome = shellHost.querySelector('[data-testid="chrome"]')!;
        expect(chrome.hasAttribute('inert')).toBe(true);
        await act(async () => innerRoot.unmount());
        expect(chrome.hasAttribute('inert')).toBe(false);
    } catch (error) {
        await act(async () => innerRoot.unmount());
        throw error;
    }
});

test('full screen on a wide screen puts the drawer at the side, not over the whole book', async () => {
    await act(async () =>
        root.render(<MobileReaderSidebar {...props()} isOpen onClose={jest.fn()} layout="side" />),
    );
    expect(drawer()?.className).toContain('left-0');
    expect(drawer()?.className).not.toContain('inset-0');
});

test('the contents say that a program made the book, and that readers do not see it yet', async () => {
    const edition = { kind: 'text', source_format: 'pdf', source_version_id: 4 };
    const show = (version: Partial<ReaderSidebarProps['payload']['version']>) =>
        act(async () =>
            root.render(
                <MobileReaderSidebar
                    {...props({
                        activeTab: 'contents',
                        payload: {
                            ...readerPayload(),
                            version: { ...readerPayload().version, ...version },
                        },
                    })}
                    isOpen
                    onClose={jest.fn()}
                />,
            ),
        );
    await show({ edition, readiness_status: 'waiting' });
    expect(host.textContent).toContain('Readers do not see this file yet');
    expect(host.textContent).toContain('Made by machine from the PDF. It may contain mistakes.');
    await show({ edition });
    expect(host.textContent).not.toContain('Readers do not see this file yet');
    expect(host.textContent).toContain('Made by machine from the PDF.');
    await show({ edition: null });
    expect(host.textContent).not.toContain('Made by machine');
});

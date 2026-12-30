import {
    useCallback,
    useEffect,
    useId,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import type { KeyboardEvent as ReactKeyboardEvent, ReactNode, RefObject } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import Icon from '../Icon';
import type { ReaderPayload } from './readerPayload';
import type { ReaderAnnotation } from './readerAnnotations';
import type { ReaderLoadOwner } from './useReaderPayload';
import type { ReaderContentEntry, ReaderLocationState } from './readerNavigationTypes';
import { useReaderAnnotationDraft, type ReaderDraftIsCurrent } from './useReaderAnnotationDraft';
import { useCopyFeedback } from '../../hooks/useCopyFeedback';
import { citationHtmlToText } from '../../utils/citationText';
import { ReaderNoteComposer, ReaderNoteContent } from './ReaderNote';
import { getReaderNotePlainText } from './readerNoteText';
import { ReaderOverlayPanel } from './ReaderOverlayPanel';
import { useReaderDismissal } from './useReaderDismissal';
import { ReaderNoteDismissContext, useReaderNoteDismissGuard } from './ReaderNoteDismiss';
import { readerChapterFor, readerPlaceDetail } from './readerPlace';
import {
    formatDateLabel,
    getAnnotationFilterIcon,
    getAnnotationFilterLabel,
    getAnnotationTags,
    getBookmarkSortValue,
    getReaderAnnotationCategory,
    getReaderAnnotationCopyText,
    getReaderAnnotationTypeLabel,
    normalizeAnnotationTag,
    parseAnnotationTagsInput,
    type ReaderAnnotationFilter,
} from './readerAnnotationPresentation';

export interface ReaderNotesPanelProps {
    payload: ReaderPayload;
    owner: ReaderLoadOwner | null;
    contents: ReaderContentEntry[];
    currentLocation: ReaderLocationState | null;
    bookmarks: ReaderAnnotation[];
    selectionAnnotations: ReaderAnnotation[];
    focusedAnnotationId: number | null;
    annotationFilter: ReaderAnnotationFilter;
    annotationTagFilter: string;
    pendingLocationNoteLocation: ReaderLocationState | null;
    isReadingStateLoading: boolean;
    readingStateError: string;
    isSavingLocationNote: boolean;
    busyAnnotationIds: number[];
    noteEditRequest: { id: number; annotationId: number } | null;
    /** Unsaved text, kept by the reader; a panel without one keeps its own. */
    notesDraft?: ReaderNotesDraft;
    /** Called once a note edit request has opened its composer, so a remount does not repeat it. */
    onNoteEditRequestHandled?: () => void;
    onAnnotationShare: (annotation: ReaderAnnotation) => void;
    onAnnotationFilterChange: (filter: ReaderAnnotationFilter) => void;
    onAnnotationTagFilterChange: (tag: string) => void;
    onBookmarkSelect: (annotation: ReaderAnnotation) => void;
    onCreateLocationNote: (note: string, isDraftCurrent: ReaderDraftIsCurrent) => Promise<boolean>;
    onCancelPendingLocationNote: () => void;
    onUpdateBookmarkNote: (
        annotationId: number,
        note: string,
        isDraftCurrent: ReaderDraftIsCurrent,
    ) => Promise<boolean>;
    onUpdateBookmarkCitation: (
        annotationId: number,
        citationText: string,
        isDraftCurrent: ReaderDraftIsCurrent,
    ) => Promise<boolean>;
    onUpdateBookmarkTags: (
        annotationId: number,
        tags: string[],
        isDraftCurrent: ReaderDraftIsCurrent,
    ) => Promise<boolean>;
    onDeleteBookmark: (annotationId: number) => void;
}

const FILTERS: readonly ReaderAnnotationFilter[] = [
    'all',
    'bookmark',
    'highlight',
    'note',
    'citation',
];

interface MenuAction {
    icon: string;
    label: string;
    onSelect: () => void;
    danger?: boolean;
}

/**
 * A small menu under its button on wider screens. It is fixed to the window so the
 * scrolling list cannot clip it, and closes on Escape, a press outside or a scroll.
 */
const FloatingMenu = ({
    open,
    anchorRef,
    onClose,
    label,
    role = 'menu',
    children,
}: {
    open: boolean;
    anchorRef: RefObject<HTMLElement | null>;
    onClose: () => void;
    label: string;
    role?: 'menu' | 'dialog';
    children: ReactNode;
}) => {
    const menuRef = useRef<HTMLDivElement | null>(null);
    const closeRef = useRef(onClose);
    closeRef.current = onClose;
    const [position, setPosition] = useState<{
        right: number;
        top?: number;
        bottom?: number;
        maxHeight: number;
    } | null>(null);

    useLayoutEffect(() => {
        if (!open) {
            setPosition(null);
            return undefined;
        }
        const anchor = anchorRef.current;
        if (!anchor) return undefined;
        const box = anchor.getBoundingClientRect();
        const right = Math.max(8, window.innerWidth - box.right);
        // Room on each side, less the gap and a small window margin.
        const roomBelow = window.innerHeight - box.bottom - 8;
        const roomAbove = box.top - 8;
        const openBelow = roomBelow >= 300 || roomBelow >= roomAbove;
        const maxHeight = Math.max(0, openBelow ? roomBelow : roomAbove);
        setPosition(
            openBelow
                ? { right, top: box.bottom + 4, maxHeight }
                : { right, bottom: window.innerHeight - box.top + 4, maxHeight },
        );
        const restore = anchor;
        return () => {
            const root = restore.getRootNode() as Document | ShadowRoot;
            // By now the menu is gone, so focus inside it has fallen to nothing.
            const active = root.activeElement;
            if (!active || active === document.body) restore.focus({ preventScroll: true });
        };
    }, [open, anchorRef]);

    useEffect(() => {
        if (!open || !position) return undefined;
        menuRef.current?.querySelector<HTMLElement>('button')?.focus({ preventScroll: true });
        const root = (menuRef.current?.getRootNode() || document) as Document | ShadowRoot;
        // Escape and presses outside (including in the book's frame) go through the reader's
        // dismissal hook below; this listener only moves between the items.
        const onKey = (event: Event) => {
            if (!(event instanceof KeyboardEvent)) return;
            if (event.key !== 'ArrowDown' && event.key !== 'ArrowUp') return;
            // Only while the menu has focus: elsewhere the arrows belong to the
            // field or the book the member is actually in.
            const target = event.target instanceof Node ? event.target : null;
            const active = root.activeElement;
            const inMenu = (node: Node | null | undefined) =>
                Boolean(node && menuRef.current?.contains(node));
            if (!inMenu(target) && !inMenu(active)) return;
            const items = [
                ...(menuRef.current?.querySelectorAll<HTMLElement>('button:not(:disabled)') ?? []),
            ];
            if (!items.length) return;
            event.preventDefault();
            const index = items.indexOf(root.activeElement as HTMLElement);
            const step = event.key === 'ArrowDown' ? 1 : -1;
            items[(index + step + items.length) % items.length]?.focus();
        };
        const onScroll = (event: Event) => {
            if (menuRef.current && event.composedPath().includes(menuRef.current)) return;
            closeRef.current();
        };
        root.addEventListener('keydown', onKey, true);
        root.addEventListener('scroll', onScroll, true);
        window.addEventListener('resize', onScroll);
        return () => {
            root.removeEventListener('keydown', onKey, true);
            root.removeEventListener('scroll', onScroll, true);
            window.removeEventListener('resize', onScroll);
        };
    }, [open, position]);
    const shellRef = useRef<HTMLElement | null>(null);
    useLayoutEffect(() => {
        shellRef.current = open
            ? (anchorRef.current?.closest<HTMLElement>('[data-free-library-reader-shell]') ?? null)
            : null;
    }, [open, anchorRef]);
    useReaderDismissal(menuRef, onClose, open && position !== null, {
        extraRefs: [anchorRef],
        rootRef: shellRef,
    });

    if (!open || !position) return null;
    return (
        <div
            ref={menuRef}
            role={role}
            aria-label={label}
            data-reader-overlay-panel=""
            className="fixed z-[80] min-w-52 max-w-[min(20rem,calc(100vw-1rem))] overflow-y-auto overscroll-contain rounded-xl border fl-border-border fl-bg-surface py-1.5 shadow-2xl"
            style={position}
        >
            {children}
        </div>
    );
};

const MenuItems = ({
    actions,
    onDone,
    sheet,
}: {
    actions: readonly MenuAction[];
    onDone: () => void;
    sheet: boolean;
}) => (
    <>
        {actions.map((action, index) => (
            <div key={action.label} role={sheet ? undefined : 'none'}>
                {action.danger && index > 0 && (
                    <hr className="m-0 my-1 border-0 border-t fl-border-border" />
                )}
                <button
                    type="button"
                    role={sheet ? undefined : 'menuitem'}
                    onClick={() => {
                        onDone();
                        action.onSelect();
                    }}
                    className={`flex w-full items-center gap-3 px-4 text-left hover:fl-bg-sunken ${
                        sheet ? 'min-h-[3.25rem] text-base' : 'min-h-9 text-sm'
                    } ${action.danger ? 'font-semibold fl-text-danger' : 'fl-text-text'}`}
                >
                    <Icon
                        name={action.icon}
                        className={`h-4 w-4 shrink-0 ${action.danger ? '' : 'fl-text-muted'}`}
                    />
                    {action.label}
                </button>
            </div>
        ))}
    </>
);

type Editing = { id: number; kind: 'note' | 'tags' | 'citation'; value: string };

/**
 * What a reader has typed in My notes and not saved: the new note for a place, an open edit
 * and the search. The reader keeps it, not the panel, so closing the panel or crossing the
 * phone layout's width (which swaps one panel for another) does not throw it away.
 */
export interface ReaderNotesDraft {
    search: string;
    setSearch: (value: string) => void;
    editing: Editing | null;
    setEditing: (value: Editing | null) => void;
    /** Unsaved new-note text by place key: each place keeps its own. */
    pendingNotes: Record<string, string>;
    setPendingNote: (key: string, text: string) => void;
}

/** `book` starts a fresh draft when another book or copy opens in the same reader. */
export function useReaderNotesDraft(book: number | string = ''): ReaderNotesDraft {
    const [search, setSearch] = useState('');
    const [editing, setEditing] = useState<Editing | null>(null);
    const [pendingNotes, setPendingNotes] = useState<Record<string, string>>({});
    useEffect(() => {
        setSearch('');
        setEditing(null);
        setPendingNotes({});
    }, [book]);
    const setPendingNote = useCallback((key: string, text: string) => {
        if (!key) return;
        setPendingNotes((notes) => {
            if ((notes[key] ?? '') === text) return notes;
            const next = { ...notes };
            if (text) next[key] = text;
            else delete next[key];
            return next;
        });
    }, []);
    return useMemo(
        () => ({ search, setSearch, editing, setEditing, pendingNotes, setPendingNote }),
        [search, editing, pendingNotes, setPendingNote],
    );
}

const typeColour = (annotation: ReaderAnnotation) => {
    switch (getReaderAnnotationCategory(annotation)) {
        case 'highlight':
            return 'fl-text-warning';
        case 'note':
            return 'fl-text-info';
        case 'citation':
            return 'fl-text-success';
        default:
            return 'fl-text-link';
    }
};

/** My notes: everything saved in this book, by chapter in book order. */
export const ReaderNotesPanel = ({
    payload,
    owner,
    contents,
    currentLocation,
    bookmarks,
    selectionAnnotations,
    focusedAnnotationId,
    annotationFilter,
    annotationTagFilter,
    pendingLocationNoteLocation,
    isReadingStateLoading,
    readingStateError,
    isSavingLocationNote,
    busyAnnotationIds,
    noteEditRequest,
    onNoteEditRequestHandled,
    notesDraft,
    compact,
    onAnnotationShare,
    onAnnotationFilterChange,
    onAnnotationTagFilterChange,
    onBookmarkSelect,
    onCreateLocationNote,
    onCancelPendingLocationNote,
    onUpdateBookmarkNote,
    onUpdateBookmarkCitation,
    onUpdateBookmarkTags,
    onDeleteBookmark,
}: ReaderNotesPanelProps & { compact: boolean }) => {
    const listRef = useRef<HTMLDivElement | null>(null);
    const filterButtonRef = useRef<HTMLButtonElement | null>(null);
    const menuButtonRefs = useRef(new Map<number, HTMLButtonElement>());
    const menuAnchorRef = useRef<HTMLElement | null>(null);
    const headingId = useId();
    const { changed: markDraftChanged, capture: captureDraft } = useReaderAnnotationDraft();
    const { register: registerNoteEditorDismiss, dismiss: dismissNoteEditor } =
        useReaderNoteDismissGuard();
    const ownDraft = useReaderNotesDraft();
    const draft = notesDraft ?? ownDraft;
    const { search, setSearch, editing, setEditing } = draft;
    const pendingKey = pendingLocationNoteLocation?.key ?? '';
    // Each place keeps its own unsaved note: starting one elsewhere neither
    // shows nor overwrites the earlier text.
    const pendingNote = draft.pendingNotes[pendingKey] ?? '';
    const setPendingNote = (text: string) => draft.setPendingNote(pendingKey, text);
    const [filterOpen, setFilterOpen] = useState(false);
    const [menuFor, setMenuFor] = useState<number | null>(null);
    const copyScope = useMemo(
        () => ({ payload, bookmarks, selectionAnnotations }),
        [payload, bookmarks, selectionAnnotations],
    );
    const { copy, copiedKey } = useCopyFeedback(owner, copyScope);
    const all = useMemo(
        () => [...bookmarks, ...selectionAnnotations],
        [bookmarks, selectionAnnotations],
    );
    const spine = currentLocation?.spine;
    const format = payload.format;

    const counts = useMemo(() => {
        const result: Record<ReaderAnnotationFilter, number> = {
            all: all.length,
            bookmark: 0,
            highlight: 0,
            note: 0,
            citation: 0,
        };
        for (const annotation of all) result[getReaderAnnotationCategory(annotation)] += 1;
        return result;
    }, [all]);
    const activeTag = normalizeAnnotationTag(annotationTagFilter).toLowerCase();
    const tagSummaries = useMemo(() => {
        const tags = new Map<string, { tag: string; count: number }>();
        for (const annotation of all)
            for (const tag of getAnnotationTags(annotation)) {
                const entry = tags.get(tag.toLowerCase()) ?? { tag, count: 0 };
                entry.count += 1;
                tags.set(tag.toLowerCase(), entry);
            }
        return [...tags.values()].sort(
            (left, right) => right.count - left.count || left.tag.localeCompare(right.tag),
        );
    }, [all]);
    const query = search.trim().toLocaleLowerCase();
    const editedId = editing?.id;

    const groups = useMemo(() => {
        const shown = all.filter((annotation) => {
            // What somebody is writing on stays, whatever is being looked for.
            if (annotation.id === editedId) return true;
            if (
                annotationFilter !== 'all' &&
                getReaderAnnotationCategory(annotation) !== annotationFilter
            )
                return false;
            if (
                activeTag &&
                !getAnnotationTags(annotation).some((tag) => tag.toLowerCase() === activeTag)
            )
                return false;
            if (!query) return true;
            return [
                annotation.selected_text,
                getReaderNotePlainText(annotation.note),
                citationHtmlToText(annotation.citation_text || ''),
                readerChapterFor(format, annotation.locator, contents, spine),
                ...getAnnotationTags(annotation),
            ]
                .filter(Boolean)
                .join(' ')
                .toLocaleLowerCase()
                .includes(query);
        });
        const byChapter = new Map<
            string,
            { chapter: string; first: number; rows: ReaderAnnotation[] }
        >();
        for (const annotation of shown) {
            const chapter = readerChapterFor(format, annotation.locator, contents, spine);
            const order = getBookmarkSortValue(annotation);
            const group = byChapter.get(chapter) ?? { chapter, first: order, rows: [] };
            group.first = Math.min(group.first, order);
            group.rows.push(annotation);
            byChapter.set(chapter, group);
        }
        return [...byChapter.values()]
            .map((group) => ({
                ...group,
                rows: group.rows.sort(
                    (left, right) =>
                        getBookmarkSortValue(left) - getBookmarkSortValue(right) ||
                        left.id - right.id,
                ),
            }))
            .sort((left, right) => left.first - right.first);
    }, [all, editedId, annotationFilter, activeTag, query, format, contents, spine]);
    const shownCount = groups.reduce((total, group) => total + group.rows.length, 0);
    const named = groups.some((group) => group.chapter);
    const filtered = annotationFilter !== 'all' || Boolean(activeTag) || Boolean(query);

    // Moving to another place shows that place's own draft, unchanged from before.
    useLayoutEffect(() => {
        markDraftChanged();
    }, [pendingLocationNoteLocation?.key, markDraftChanged]);

    const beginEdit = (annotation: ReaderAnnotation, kind: Editing['kind']) => {
        const startEdit = () => {
            markDraftChanged();
            setEditing({
                id: annotation.id,
                kind,
                value:
                    kind === 'note'
                        ? annotation.note || ''
                        : kind === 'tags'
                          ? getAnnotationTags(annotation).join(', ')
                          : citationHtmlToText(annotation.citation_text || ''),
            });
        };
        // An open dirty editor is only replaced after its own discard prompt.
        if (editing) {
            dismissNoteEditor(startEdit);
            return;
        }
        startEdit();
    };
    const stopEdit = () => {
        markDraftChanged();
        setEditing(null);
    };
    // A short field cancels like its own Cancel button; Escape must not reach a
    // drawer behind it and close the whole panel.
    const cancelOnEscape = (event: ReactKeyboardEvent<HTMLInputElement | HTMLTextAreaElement>) => {
        if (event.key !== 'Escape') return;
        event.preventDefault();
        event.stopPropagation();
        stopEdit();
    };
    const saveEdit = () => {
        if (!editing) return;
        const { id, kind, value } = editing;
        const isDraftCurrent = captureDraft();
        const request =
            kind === 'note'
                ? onUpdateBookmarkNote(id, value, isDraftCurrent)
                : kind === 'tags'
                  ? onUpdateBookmarkTags(id, parseAnnotationTagsInput(value), isDraftCurrent)
                  : onUpdateBookmarkCitation(id, value, isDraftCurrent);
        request
            .then((saved) => {
                if (saved && isDraftCurrent()) stopEdit();
            })
            .catch(() => undefined);
    };

    // "Add a note" from the bookmark toast opens that bookmark's note here.
    const requestId = noteEditRequest?.id;
    useEffect(() => {
        if (!noteEditRequest) return;
        const annotation = all.find((row) => row.id === noteEditRequest.annotationId);
        if (!annotation) return;
        beginEdit(annotation, 'note');
        onNoteEditRequestHandled?.();
        // Only a new request starts an edit; later list changes keep the reader's draft.
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [requestId]);

    useEffect(() => {
        if (!focusedAnnotationId) return;
        listRef.current
            ?.querySelector<HTMLElement>(`[data-reader-annotation-id="${focusedAnnotationId}"]`)
            ?.scrollIntoView({ block: 'nearest' });
    }, [focusedAnnotationId, shownCount]);

    const menuAnnotation = menuFor === null ? null : all.find((row) => row.id === menuFor);
    menuAnchorRef.current = menuFor === null ? null : (menuButtonRefs.current.get(menuFor) ?? null);
    const closeMenu = () => setMenuFor(null);
    const actionsFor = (annotation: ReaderAnnotation): MenuAction[] => {
        const isCitation = annotation.annotation_type === 'citation';
        const citationText = citationHtmlToText(annotation.citation_text || '');
        const copyText = getReaderAnnotationCopyText(annotation);
        return [
            {
                icon: 'edit-page',
                label: annotation.note
                    ? __('Edit note', 'free-library')
                    : __('Add a note', 'free-library'),
                onSelect: () => beginEdit(annotation, 'note'),
            },
            {
                icon: 'tag',
                label: getAnnotationTags(annotation).length
                    ? __('Edit tags', 'free-library')
                    : __('Add tags', 'free-library'),
                onSelect: () => beginEdit(annotation, 'tags'),
            },
            ...(!isCitation && copyText
                ? [
                      {
                          icon: 'clipboard',
                          label: __('Copy text', 'free-library'),
                          onSelect: () => void copy(copyText, String(annotation.id)),
                      },
                  ]
                : []),
            ...(citationText
                ? [
                      {
                          icon: 'editor-quote',
                          label: __('Copy citation', 'free-library'),
                          onSelect: () => void copy(citationText, String(annotation.id)),
                      },
                  ]
                : []),
            // Any row with citation text keeps it editable, as before 2D.
            ...(isCitation || citationText
                ? [
                      {
                          icon: 'edit',
                          label: __('Edit citation', 'free-library'),
                          onSelect: () => beginEdit(annotation, 'citation'),
                      },
                  ]
                : []),
            {
                icon: 'share',
                label: __('Share', 'free-library'),
                onSelect: () => onAnnotationShare(annotation),
            },
            {
                icon: 'trash',
                label: __('Delete', 'free-library'),
                danger: true,
                onSelect: () => {
                    if (editing?.id === annotation.id) stopEdit();
                    onDeleteBookmark(annotation.id);
                },
            },
        ];
    };

    const pendingChapter = pendingLocationNoteLocation
        ? readerChapterFor(format, pendingLocationNoteLocation.locator, contents, spine)
        : '';
    const pendingPlace = pendingLocationNoteLocation
        ? [
              pendingChapter,
              readerPlaceDetail(format, pendingLocationNoteLocation.locator, {
                  sentenceStart: !pendingChapter,
              }),
          ]
              .filter(Boolean)
              .join(' · ')
        : '';

    const renderEditor = (annotation: ReaderAnnotation) => {
        if (editing?.id !== annotation.id) return null;
        const busy = busyAnnotationIds.includes(annotation.id);
        if (editing.kind === 'note')
            return (
                <ReaderNoteDismissContext.Provider value={registerNoteEditorDismiss}>
                    <ReaderNoteComposer
                        className="relative z-10 mt-3"
                        value={editing.value}
                        savedValue={annotation.note || ''}
                        onChange={(value) => {
                            markDraftChanged();
                            setEditing({ ...editing, value });
                        }}
                        onSubmit={saveEdit}
                        onCancel={stopEdit}
                        isSaving={busy}
                        allowEmpty
                        focusOnMount
                        placeholder={__('Write a note', 'free-library')}
                        ariaLabel={__('Note', 'free-library')}
                        submitLabel={__('Save note', 'free-library')}
                    />
                </ReaderNoteDismissContext.Provider>
            );
        const field =
            editing.kind === 'tags' ? (
                <input
                    type="text"
                    // eslint-disable-next-line jsx-a11y/no-autofocus
                    autoFocus
                    value={editing.value}
                    aria-label={__('Tags', 'free-library')}
                    onChange={(event) => {
                        markDraftChanged();
                        setEditing({ ...editing, value: event.target.value });
                    }}
                    onKeyDown={cancelOnEscape}
                    className="h-10 w-full rounded-lg border fl-border-control-border fl-bg-surface px-3 text-sm fl-text-text"
                    placeholder={__('Tags, separated by commas', 'free-library')}
                />
            ) : (
                <textarea
                    // eslint-disable-next-line jsx-a11y/no-autofocus
                    autoFocus
                    value={editing.value}
                    aria-label={__('Citation', 'free-library')}
                    onChange={(event) => {
                        markDraftChanged();
                        setEditing({ ...editing, value: event.target.value });
                    }}
                    onKeyDown={cancelOnEscape}
                    className="min-h-24 w-full resize-y rounded-lg border fl-border-control-border fl-bg-surface p-2.5 text-sm fl-text-text"
                />
            );
        return (
            <div className="relative z-10 mt-3 flex flex-col gap-2">
                {field}
                <div className="flex justify-end gap-2">
                    <button
                        type="button"
                        onClick={stopEdit}
                        className="inline-flex min-h-9 items-center rounded-lg px-3 text-sm font-medium fl-text-text hover:fl-bg-sunken pointer-coarse:min-h-11"
                    >
                        {__('Cancel', 'free-library')}
                    </button>
                    <button
                        type="button"
                        onClick={saveEdit}
                        disabled={busy}
                        className="inline-flex min-h-9 items-center rounded-lg px-3 text-sm font-semibold fl-bg-action fl-text-on-action disabled:cursor-wait disabled:opacity-60 pointer-coarse:min-h-11"
                    >
                        {busy
                            ? __('Saving…', 'free-library')
                            : editing.kind === 'tags'
                              ? __('Save tags', 'free-library')
                              : __('Save citation', 'free-library')}
                    </button>
                </div>
            </div>
        );
    };

    const renderCard = (annotation: ReaderAnnotation) => {
        const focused = focusedAnnotationId === annotation.id;
        const detail = readerPlaceDetail(format, annotation.locator, { sentenceStart: true });
        const date = formatDateLabel(annotation.created_at);
        const typeLabel = getReaderAnnotationTypeLabel(annotation);
        const tags = getAnnotationTags(annotation);
        const editingNote = editing?.id === annotation.id && editing.kind === 'note';
        const editingCitation = editing?.id === annotation.id && editing.kind === 'citation';
        const actionsLabel = sprintf(
            /* translators: %s: the kind of saved item, such as "Highlight". */
            __('Actions for this %s', 'free-library'),
            typeLabel.toLocaleLowerCase(),
        );
        return (
            <li
                key={annotation.id}
                data-reader-annotation-id={annotation.id}
                className={`relative rounded-lg border p-3 transition-colors ${
                    focused
                        ? 'fl-border-action fl-bg-selection'
                        : 'fl-border-border fl-bg-surface hover:fl-border-control-border'
                }`}
            >
                <button
                    type="button"
                    onClick={() => onBookmarkSelect(annotation)}
                    aria-current={focused ? 'true' : undefined}
                    className="flex w-full min-w-0 items-center gap-1.5 rounded pr-9 text-left text-xs leading-5 fl-text-muted after:absolute after:inset-0 after:rounded-lg pointer-coarse:pr-12"
                >
                    <Icon
                        name={getAnnotationFilterIcon(getReaderAnnotationCategory(annotation))}
                        className={`h-3.5 w-3.5 shrink-0 ${typeColour(annotation)}`}
                    />
                    <span className="font-semibold fl-text-text">{typeLabel}</span>
                    {detail && <span className="truncate">· {detail}</span>}
                    {date && <span className="shrink-0">· {date}</span>}
                    {copiedKey === String(annotation.id) && (
                        <span
                            role="status"
                            className="ml-auto shrink-0 font-semibold fl-text-success"
                        >
                            {__('Copied', 'free-library')}
                        </span>
                    )}
                </button>
                {annotation.selected_text && (
                    <blockquote
                        data-reader-note-quote=""
                        className="m-0 mt-2 border-l-[3px] pl-2.5 text-sm leading-relaxed fl-text-text line-clamp-5"
                        style={{ borderColor: annotation.color || '#e9c84a' }}
                    >
                        {annotation.selected_text}
                    </blockquote>
                )}
                {annotation.citation_text && !editingCitation && (
                    <p className="m-0 mt-2 text-sm leading-relaxed fl-text-text line-clamp-4">
                        {citationHtmlToText(annotation.citation_text)}
                    </p>
                )}
                {annotation.note && !editingNote && (
                    <ReaderNoteContent
                        value={annotation.note}
                        className={`mt-2 text-sm leading-relaxed fl-text-text ${annotation.selected_text ? 'rounded-md fl-bg-sunken px-2.5 py-1.5' : ''}`}
                    />
                )}
                {tags.length > 0 && !(editing?.id === annotation.id && editing.kind === 'tags') && (
                    <p className="m-0 mt-2 flex flex-wrap gap-x-2 gap-y-1 text-xs font-medium fl-text-muted">
                        {tags.slice(0, 8).map((tag) => (
                            <span key={tag.toLowerCase()}>#{tag}</span>
                        ))}
                        {tags.length > 8 && <span>+{tags.length - 8}</span>}
                    </p>
                )}
                {renderEditor(annotation)}
                <button
                    ref={(element) => {
                        if (element) menuButtonRefs.current.set(annotation.id, element);
                        else menuButtonRefs.current.delete(annotation.id);
                    }}
                    type="button"
                    onClick={() =>
                        setMenuFor((current) => (current === annotation.id ? null : annotation.id))
                    }
                    aria-haspopup={compact ? 'dialog' : 'menu'}
                    aria-expanded={menuFor === annotation.id}
                    aria-label={actionsLabel}
                    title={actionsLabel}
                    className="absolute right-1.5 top-1.5 z-10 inline-flex h-8 w-8 items-center justify-center rounded-md fl-text-muted hover:fl-bg-sunken hover:fl-text-text pointer-coarse:h-11 pointer-coarse:w-11"
                >
                    <Icon name="ellipsis" className="h-4 w-4" />
                </button>
            </li>
        );
    };

    const filterLabel = __('Filter', 'free-library');
    const filterContent = (
        <div className={compact ? 'px-1 pb-3' : 'py-0.5'}>
            <p className="m-0 px-4 pb-1 pt-1.5 text-xs font-semibold fl-text-muted">
                {__('Show', 'free-library')}
            </p>
            {FILTERS.filter(
                (filter) => filter === 'all' || counts[filter] > 0 || annotationFilter === filter,
            ).map((filter) => (
                <button
                    key={filter}
                    type="button"
                    aria-pressed={annotationFilter === filter}
                    onClick={() => {
                        onAnnotationFilterChange(filter);
                        setFilterOpen(false);
                    }}
                    className={`flex w-full items-center gap-3 px-4 text-left hover:fl-bg-sunken ${
                        compact ? 'min-h-[3.25rem] text-base' : 'min-h-9 text-sm'
                    } ${annotationFilter === filter ? 'font-semibold fl-text-link' : 'fl-text-text'}`}
                >
                    <Icon name={getAnnotationFilterIcon(filter)} className="h-4 w-4 shrink-0" />
                    <span className="flex-1">{getAnnotationFilterLabel(filter)}</span>
                    <span className="tabular-nums fl-text-muted">{counts[filter]}</span>
                </button>
            ))}
            {tagSummaries.length > 0 && (
                <>
                    <p className="m-0 mt-1 border-t fl-border-border px-4 pb-1 pt-2.5 text-xs font-semibold fl-text-muted">
                        {__('Tags', 'free-library')}
                    </p>
                    <div className="flex flex-wrap gap-1.5 px-4 pb-2">
                        {tagSummaries.map((summary) => {
                            const active = summary.tag.toLowerCase() === activeTag;
                            return (
                                <button
                                    key={summary.tag.toLowerCase()}
                                    type="button"
                                    aria-pressed={active}
                                    onClick={() => {
                                        onAnnotationTagFilterChange(active ? '' : summary.tag);
                                        setFilterOpen(false);
                                    }}
                                    className={`inline-flex min-h-8 items-center rounded-full border px-2.5 text-xs font-medium leading-none pointer-coarse:min-h-10 ${
                                        active
                                            ? 'fl-border-action fl-bg-selection fl-text-link'
                                            : 'fl-border-border fl-text-text hover:fl-bg-sunken'
                                    }`}
                                >
                                    #{summary.tag}
                                    <span className="ml-1 fl-text-muted">{summary.count}</span>
                                </button>
                            );
                        })}
                    </div>
                </>
            )}
        </div>
    );

    return (
        <div ref={listRef} className="flex flex-col gap-3 p-3">
            {pendingLocationNoteLocation && (
                <section
                    aria-labelledby={headingId}
                    className="rounded-lg border fl-border-action fl-bg-surface p-3"
                >
                    <h3 id={headingId} className="m-0 mb-2 text-sm font-semibold fl-text-text">
                        {__('New note', 'free-library')}
                        {pendingPlace && (
                            <span className="font-normal fl-text-muted"> · {pendingPlace}</span>
                        )}
                    </h3>
                    <ReaderNoteComposer
                        // Each place has a note of its own, and so has whatever is being said about it.
                        key={pendingLocationNoteLocation.key}
                        value={pendingNote}
                        savedValue=""
                        onChange={(value) => {
                            markDraftChanged();
                            setPendingNote(value);
                        }}
                        onSubmit={() => {
                            const isDraftCurrent = captureDraft();
                            onCreateLocationNote(pendingNote, isDraftCurrent)
                                .then((saved) => {
                                    if (!saved || !isDraftCurrent()) return;
                                    markDraftChanged();
                                    setPendingNote('');
                                })
                                .catch(() => undefined);
                        }}
                        onCancel={() => {
                            markDraftChanged();
                            setPendingNote('');
                            onCancelPendingLocationNote();
                        }}
                        isSaving={isSavingLocationNote}
                        focusOnMount
                        placeholder={__('Write a note for this place', 'free-library')}
                        ariaLabel={__('Page note', 'free-library')}
                        submitLabel={__('Save note', 'free-library')}
                    />
                </section>
            )}
            {counts.all > 0 && (
                <div className="flex items-center gap-2">
                    <div className="relative min-w-0 flex-1">
                        <label htmlFor="free-library-reader-saved-search" className="sr-only">
                            {__('Search my notes', 'free-library')}
                        </label>
                        <span className="pointer-events-none absolute inset-y-0 left-0 flex w-9 items-center justify-center fl-text-muted">
                            <Icon name="search" className="h-4 w-4" />
                        </span>
                        <input
                            id="free-library-reader-saved-search"
                            type="search"
                            value={search}
                            onChange={(event) => setSearch(event.target.value)}
                            placeholder={__('Search my notes', 'free-library')}
                            className="h-9 w-full rounded-lg border fl-border-control-border fl-bg-surface pl-9 pr-2 text-sm fl-text-text pointer-coarse:h-11 pointer-coarse:text-base"
                        />
                    </div>
                    <button
                        ref={filterButtonRef}
                        type="button"
                        onClick={() => setFilterOpen((open) => !open)}
                        aria-haspopup="dialog"
                        aria-expanded={filterOpen}
                        className={`inline-flex h-9 shrink-0 items-center gap-1.5 rounded-lg border px-3 text-sm font-medium pointer-coarse:h-11 ${
                            annotationFilter !== 'all' || activeTag
                                ? 'fl-border-action fl-bg-selection fl-text-link'
                                : 'fl-border-control-border fl-text-text hover:fl-bg-sunken'
                        }`}
                    >
                        <Icon name="filter" className="h-4 w-4" />
                        {filterLabel}
                    </button>
                </div>
            )}
            {(annotationFilter !== 'all' || activeTag) && (
                <div className="flex flex-wrap gap-1.5">
                    {annotationFilter !== 'all' && (
                        <button
                            type="button"
                            onClick={() => onAnnotationFilterChange('all')}
                            className="inline-flex min-h-8 items-center gap-1 rounded-full fl-bg-selection px-2.5 text-xs font-semibold fl-text-link pointer-coarse:min-h-10"
                            aria-label={sprintf(
                                /* translators: %s: a kind of saved item, such as "Highlights". */
                                __('Stop showing only %s', 'free-library'),
                                getAnnotationFilterLabel(annotationFilter),
                            )}
                        >
                            {getAnnotationFilterLabel(annotationFilter)}
                            <Icon name="no-alt" className="h-3 w-3" />
                        </button>
                    )}
                    {activeTag && (
                        <button
                            type="button"
                            onClick={() => onAnnotationTagFilterChange('')}
                            className="inline-flex min-h-8 items-center gap-1 rounded-full fl-bg-selection px-2.5 text-xs font-semibold fl-text-link pointer-coarse:min-h-10"
                            aria-label={sprintf(
                                /* translators: %s: a tag. */
                                __('Stop filtering by #%s', 'free-library'),
                                annotationTagFilter,
                            )}
                        >
                            #{annotationTagFilter}
                            <Icon name="no-alt" className="h-3 w-3" />
                        </button>
                    )}
                </div>
            )}
            {isReadingStateLoading && (
                <p className="m-0 text-sm fl-text-muted">
                    {__('Loading your notes…', 'free-library')}
                </p>
            )}
            {!isReadingStateLoading && counts.all === 0 && !pendingLocationNoteLocation && (
                <p className="m-0 text-sm leading-relaxed fl-text-muted">
                    {__(
                        'Nothing saved in this book yet. Select text to highlight it, or use Bookmark and Note.',
                        'free-library',
                    )}
                </p>
            )}
            {!isReadingStateLoading && counts.all > 0 && shownCount === 0 && (
                <p className="m-0 text-sm fl-text-muted">
                    {__('Nothing matches.', 'free-library')}{' '}
                    {filtered && (
                        <button
                            type="button"
                            onClick={() => {
                                setSearch('');
                                onAnnotationFilterChange('all');
                                onAnnotationTagFilterChange('');
                            }}
                            className="font-semibold fl-text-link underline-offset-2 hover:underline"
                        >
                            {__('Show everything', 'free-library')}
                        </button>
                    )}
                </p>
            )}
            {!isReadingStateLoading && shownCount > 0 && filtered && (
                <p className="m-0 text-xs fl-text-muted" aria-live="polite">
                    {sprintf(
                        /* translators: 1: items shown, 2: items saved in this book. */
                        _n('%1$s of %2$s item', '%1$s of %2$s items', counts.all, 'free-library'),
                        String(shownCount),
                        String(counts.all),
                    )}
                </p>
            )}
            {!isReadingStateLoading &&
                groups.map((group) => (
                    <section key={group.chapter || '-'} className="flex flex-col gap-2">
                        {named && (
                            <h3 className="m-0 mt-1 text-xs font-semibold leading-snug fl-text-muted">
                                {group.chapter || __('Other places', 'free-library')}
                            </h3>
                        )}
                        <ul className="m-0 flex list-none flex-col gap-2 p-0">
                            {group.rows.map(renderCard)}
                        </ul>
                    </section>
                ))}
            {readingStateError && (
                <p role="alert" className="m-0 text-xs fl-text-danger">
                    {readingStateError}
                </p>
            )}
            {compact ? (
                <>
                    <ReaderOverlayPanel
                        open={filterOpen}
                        sheet
                        title={filterLabel}
                        onClose={() => setFilterOpen(false)}
                        triggerRef={filterButtonRef}
                    >
                        {filterContent}
                    </ReaderOverlayPanel>
                    <ReaderOverlayPanel
                        open={Boolean(menuAnnotation)}
                        sheet
                        title={menuAnnotation ? getReaderAnnotationTypeLabel(menuAnnotation) : ''}
                        onClose={closeMenu}
                        triggerRef={menuAnchorRef}
                    >
                        <div className="pb-3">
                            {menuAnnotation && (
                                <MenuItems
                                    actions={actionsFor(menuAnnotation)}
                                    onDone={closeMenu}
                                    sheet
                                />
                            )}
                        </div>
                    </ReaderOverlayPanel>
                </>
            ) : (
                <>
                    <FloatingMenu
                        open={filterOpen}
                        anchorRef={filterButtonRef}
                        onClose={() => setFilterOpen(false)}
                        label={filterLabel}
                        role="dialog"
                    >
                        {filterContent}
                    </FloatingMenu>
                    <FloatingMenu
                        open={Boolean(menuAnnotation)}
                        anchorRef={menuAnchorRef}
                        onClose={closeMenu}
                        label={menuAnnotation ? getReaderAnnotationTypeLabel(menuAnnotation) : ''}
                    >
                        {menuAnnotation && (
                            <MenuItems
                                actions={actionsFor(menuAnnotation)}
                                onDone={closeMenu}
                                sheet={false}
                            />
                        )}
                    </FloatingMenu>
                </>
            )}
        </div>
    );
};

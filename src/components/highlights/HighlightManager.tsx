import { useEffect, useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { LoadingStatus } from '../ui/LoadingStatus';
import { useDebounce } from '../../hooks/useDebounce';
import { useNotifications } from '../../contexts/NotificationsContext';
import { useChangeSettings } from '../../contexts/SettingsContext';
import {
    announceHighlightChange,
    DEFAULT_HIGHLIGHT_SETTINGS,
    getHighlights,
    HIGHLIGHTS_CHANGED,
    type HighlightChange,
    type HighlightSettings,
    saveHighlightSettings,
} from '../../services/highlights';
import { readHighlightSearchResults, type HighlightItem } from '../../utils/highlightRecords';
import { isLibraryReadSessionError, libraryReadRequest } from '../../utils/libraryReadRequest';
import { useHighlightOwner } from './useHighlightOwner';
import Modal from '../Modal';
import Icon from '../Icon';
import HighlightButton from './HighlightButton';

interface HighlightManagerProps {
    onClose: () => void;
}

const SEARCH_PAGE_SIZE = 12;

export default function HighlightManager({ onClose }: HighlightManagerProps) {
    const { notify } = useNotifications();
    const tellThePage = useChangeSettings();
    const { context, current, refuse, valid } = useHighlightOwner();
    const [settings, setSettings] = useState<HighlightSettings>(DEFAULT_HIGHLIGHT_SETTINGS);
    const [items, setItems] = useState<HighlightItem[]>([]);
    const [loading, setLoading] = useState(true);
    const [error, setError] = useState('');
    const [revision, setRevision] = useState(0);
    const [saving, setSaving] = useState(false);
    const [dirty, setDirty] = useState(false);
    const [discardPrompt, setDiscardPrompt] = useState(false);
    const enabledRef = useRef<HTMLInputElement>(null);
    const keepEditingRef = useRef<HTMLButtonElement>(null);
    useEffect(() => {
        if (discardPrompt) keepEditingRef.current?.focus();
    }, [discardPrompt]);
    const requestClose = () => {
        if (saving) return;
        if (dirty) setDiscardPrompt(true);
        else onClose();
    };
    const dirtyRef = useRef(false);
    const [query, setQuery] = useState('');
    const term = useDebounce(query.trim(), 350);
    const [searchPage, setSearchPage] = useState<{
        term: string;
        items: HighlightItem[];
        page: number;
        hasMore: boolean;
    }>({ term: '', items: [], page: 1, hasMore: false });
    const results = searchPage.term === term ? searchPage.items : [];
    const [searching, setSearching] = useState(false);
    const [loadingMore, setLoadingMore] = useState(false);
    const [searchError, setSearchError] = useState('');
    const [searchRevision, setSearchRevision] = useState(0);
    const activeMore = useRef<AbortController | null>(null);
    const activeSave = useRef<AbortController | null>(null);
    const activeRead = useRef<AbortController | null>(null);
    useLayoutEffect(
        () => () => {
            activeSave.current?.abort();
            activeSave.current = null;
            activeMore.current?.abort();
            activeMore.current = null;
        },
        [],
    );

    useEffect(() => {
        const onChange = (event: Event) => {
            if (!current()) return;
            activeRead.current?.abort();
            const change = (event as CustomEvent<HighlightChange>).detail;
            if (change?.id && change.is_highlighted === false) {
                setItems((previous) => previous.filter((item) => item.id !== change.id));
            }
            setRevision((value) => value + 1);
        };
        window.addEventListener(HIGHLIGHTS_CHANGED, onChange);
        return () => window.removeEventListener(HIGHLIGHTS_CHANGED, onChange);
    }, [current]);
    useEffect(() => {
        const controller = new AbortController();
        activeRead.current = controller;
        setError('');
        if (!current() || !context.isEditor) {
            setLoading(false);
            return () => controller.abort();
        }
        getHighlights({ ...context.request, signal: controller.signal }, true)
            .then((data) => {
                if (controller.signal.aborted || !current()) return;
                setItems(data.items);
                if (!dirtyRef.current) setSettings(data.settings);
            })
            .catch((failure: unknown) => {
                if (controller.signal.aborted) return;
                if (isLibraryReadSessionError(failure)) refuse();
                setError(__('Could not load highlights.', 'free-library'));
            })
            .finally(() => {
                if (!controller.signal.aborted) setLoading(false);
            });
        return () => controller.abort();
    }, [revision, context, current, refuse]);
    useEffect(() => {
        const controller = new AbortController();
        activeMore.current?.abort();
        activeMore.current = null;
        setLoadingMore(false);
        setSearchPage({ term, items: [], page: 1, hasMore: false });
        setSearchError('');
        if (term.length < 2) {
            setSearching(false);
            return () => controller.abort();
        }
        if (!current() || !context.isEditor) return () => controller.abort();
        setSearching(true);
        const params = new URLSearchParams({
            search: term,
            per_page: String(SEARCH_PAGE_SIZE),
            page: '1',
            orderby: 'title',
            order: 'asc',
        });
        libraryReadRequest({
            ...context.request,
            path: `items?${params}`,
            signal: controller.signal,
        })
            .then((data) => {
                if (!controller.signal.aborted && current()) {
                    const hints = readHighlightSearchResults(data);
                    setSearchPage({
                        term,
                        items: hints,
                        page: 1,
                        hasMore: hints.length === SEARCH_PAGE_SIZE,
                    });
                }
            })
            .catch((failure: unknown) => {
                if (controller.signal.aborted) return;
                if (isLibraryReadSessionError(failure)) refuse();
                setSearchError(__('Search failed. Please try again.', 'free-library'));
            })
            .finally(() => {
                if (!controller.signal.aborted) setSearching(false);
            });
        return () => controller.abort();
    }, [term, searchRevision, context, current, refuse]);

    const loadMoreSearch = () => {
        if (
            searching ||
            loadingMore ||
            !searchPage.hasMore ||
            searchPage.term !== term ||
            !current()
        )
            return;
        const controller = new AbortController();
        activeMore.current?.abort();
        activeMore.current = controller;
        const nextPage = searchPage.page + 1;
        const params = new URLSearchParams({
            search: term,
            per_page: String(SEARCH_PAGE_SIZE),
            page: String(nextPage),
            orderby: 'title',
            order: 'asc',
        });
        setLoadingMore(true);
        libraryReadRequest({
            ...context.request,
            path: `items?${params}`,
            signal: controller.signal,
        })
            .then((data) => {
                if (controller.signal.aborted || !current()) return;
                const page = readHighlightSearchResults(data);
                setSearchPage((previous) => {
                    if (previous.term !== term) return previous;
                    const existing = new Set(previous.items.map((item) => item.id));
                    return {
                        term,
                        items: [
                            ...previous.items,
                            ...page.filter((item) => !existing.has(item.id)),
                        ],
                        page: nextPage,
                        hasMore: page.length === SEARCH_PAGE_SIZE,
                    };
                });
            })
            .catch((failure: unknown) => {
                if (controller.signal.aborted) return;
                if (isLibraryReadSessionError(failure)) refuse();
                setSearchError(__('Search failed. Please try again.', 'free-library'));
            })
            .finally(() => {
                if (!controller.signal.aborted) setLoadingMore(false);
            });
    };

    const changeSettings = (next: Partial<HighlightSettings>) => {
        dirtyRef.current = true;
        setDirty(true);
        setSettings((previous) => ({ ...previous, ...next }));
    };
    const save = async () => {
        if (
            activeSave.current ||
            !current() ||
            !context.isEditor ||
            !Number.isInteger(settings.limit) ||
            settings.limit < 1 ||
            settings.limit > 24
        )
            return;
        const controller = new AbortController();
        activeSave.current = controller;
        const desired = { ...settings };
        setSaving(true);
        try {
            await saveHighlightSettings(desired, { ...context.request, signal: controller.signal });
            if (activeSave.current !== controller || !current()) return;
            dirtyRef.current = false;
            setDirty(false);
            setDiscardPrompt(false);
            tellThePage({ highlight_settings: desired });
            announceHighlightChange();
            if (activeSave.current !== controller || !current()) return;
            notify(__('Highlight settings saved.', 'free-library'), 'success');
        } catch (failure: unknown) {
            if (activeSave.current !== controller) return;
            if (isLibraryReadSessionError(failure)) refuse();
            if (!current()) return;
            notify(
                __(
                    'Could not save highlight settings. Your changes are still here.',
                    'free-library',
                ),
                'error',
            );
        } finally {
            if (activeSave.current === controller) {
                activeSave.current = null;
                setSaving(false);
            }
        }
    };
    const selected = new Set(items.map((item) => item.id));
    const row = (item: HighlightItem, searchResult = false) => (
        <li
            key={item.id}
            className="fl-highlight-manager-row flex min-w-0 items-center gap-2 py-3 sm:gap-3"
        >
            <div className="flex h-12 w-8 shrink-0 sm:h-14 sm:w-10 items-center justify-center overflow-hidden rounded border fl-border-border fl-bg-sunken">
                {item.thumbnail_url ? (
                    <img
                        src={item.thumbnail_url}
                        alt=""
                        loading="lazy"
                        decoding="async"
                        className="h-full w-full object-contain"
                    />
                ) : (
                    <Icon name="book" className="fl-text-muted" />
                )}
            </div>
            <div className="min-w-0 flex-1">
                <p className="break-words text-sm font-semibold leading-snug fl-text-text">
                    {item.title}
                </p>
                {item.highlight_unavailable && (
                    <p className="mt-1 text-xs fl-text-muted">
                        {__(
                            'Not currently available. You can remove this selection.',
                            'free-library',
                        )}
                    </p>
                )}
                {item.item_author && (
                    <p className="mt-1 truncate text-xs fl-text-muted">{item.item_author}</p>
                )}
            </div>
            <HighlightButton
                item={{ ...item, is_highlighted: selected.has(item.id) }}
                variant={searchResult ? 'icon' : 'remove'}
            />
        </li>
    );

    if (!valid || !context.isEditor)
        return (
            <Modal title={__('Manage highlights', 'free-library')} isOpen onClose={onClose}>
                <p role="alert">
                    {__('The session changed. Reload before managing highlights.', 'free-library')}
                </p>
            </Modal>
        );

    return (
        <Modal
            title={__('Manage highlights', 'free-library')}
            isOpen
            onClose={requestClose}
            trapFocus
            stickyHeader
            className="fl-highlight-manager"
        >
            <div className="space-y-6">
                {discardPrompt && (
                    <div
                        role="alert"
                        className="space-y-3 rounded-lg border fl-border-border fl-bg-warning-surface p-3 text-sm fl-text-warning"
                    >
                        <p>
                            {__(
                                'You have unsaved display settings. Item selections have already been saved.',
                                'free-library',
                            )}
                        </p>
                        <div className="flex flex-wrap gap-2">
                            <button
                                type="button"
                                ref={keepEditingRef}
                                onClick={() => {
                                    setDiscardPrompt(false);
                                    enabledRef.current?.focus();
                                }}
                                className="rounded-md border fl-border-control-border fl-bg-surface px-3 py-2 font-medium"
                            >
                                {__('Keep editing', 'free-library')}
                            </button>
                            <button
                                type="button"
                                onClick={onClose}
                                className="rounded-md px-3 py-2 font-medium underline"
                            >
                                {__('Discard display changes', 'free-library')}
                            </button>
                        </div>
                    </div>
                )}
                <p className="text-sm leading-relaxed fl-text-muted">
                    {__(
                        'Choose a small selection for the library home page. Highlighting never changes an item’s access or its position in the catalogue.',
                        'free-library',
                    )}
                </p>
                {error && (
                    <div
                        role="alert"
                        className="rounded-lg border fl-border-danger fl-bg-danger-surface p-3 text-sm fl-text-danger"
                    >
                        {error}{' '}
                        <button
                            type="button"
                            className="underline"
                            onClick={() => setRevision((value) => value + 1)}
                        >
                            {__('Retry', 'free-library')}
                        </button>
                    </div>
                )}
                {loading ? (
                    <LoadingStatus label={__('Loading highlights…', 'free-library')} />
                ) : (
                    <>
                        <fieldset
                            className="space-y-4 rounded-xl border fl-border-border fl-bg-sunken p-4"
                            disabled={saving || Boolean(error)}
                        >
                            <legend className="px-1 text-sm font-semibold fl-text-text">
                                {__('Home page display', 'free-library')}
                            </legend>
                            <label
                                htmlFor="fl-highlight-enabled"
                                className="flex items-center gap-2 text-sm font-medium fl-text-text"
                            >
                                <input
                                    ref={enabledRef}
                                    id="fl-highlight-enabled"
                                    type="checkbox"
                                    checked={settings.enabled}
                                    onChange={(event) =>
                                        changeSettings({ enabled: event.target.checked })
                                    }
                                />
                                {__('Show highlights on the home page', 'free-library')}
                            </label>
                            <div className="grid gap-4 sm:grid-cols-2">
                                <label
                                    htmlFor="fl-highlight-default-mode"
                                    className="space-y-1 text-sm fl-text-text"
                                >
                                    <span className="block font-medium">
                                        {__('Default view', 'free-library')}
                                    </span>
                                    <select
                                        id="fl-highlight-default-mode"
                                        value={settings.mode}
                                        onChange={(event) =>
                                            changeSettings({
                                                mode: event.target
                                                    .value as HighlightSettings['mode'],
                                            })
                                        }
                                        className="w-full rounded-md border fl-border-control-border fl-bg-surface px-3 py-2"
                                    >
                                        <option value="carousel">
                                            {__('Carousel', 'free-library')}
                                        </option>
                                        <option value="cards">
                                            {__('Regular cards', 'free-library')}
                                        </option>
                                    </select>
                                </label>
                                <label
                                    htmlFor="fl-highlight-limit"
                                    className="space-y-1 text-sm fl-text-text"
                                >
                                    <span className="block font-medium">
                                        {__('Maximum displayed', 'free-library')}
                                    </span>
                                    <input
                                        id="fl-highlight-limit"
                                        type="number"
                                        min={1}
                                        max={24}
                                        step={1}
                                        value={Number.isNaN(settings.limit) ? '' : settings.limit}
                                        onChange={(event) =>
                                            changeSettings({ limit: event.target.valueAsNumber })
                                        }
                                        className="w-full rounded-md border fl-border-control-border fl-bg-surface px-3 py-2"
                                        aria-describedby="fl-highlight-limit-help"
                                    />
                                </label>
                            </div>
                            <p
                                id="fl-highlight-limit-help"
                                className="text-xs leading-relaxed fl-text-muted"
                            >
                                {__(
                                    '1–24 items, newest highlights first. Extra selections are kept. Visitors can switch views or collapse the section.',
                                    'free-library',
                                )}
                            </p>
                            <button
                                type="button"
                                onClick={save}
                                disabled={
                                    !dirty ||
                                    saving ||
                                    !Number.isInteger(settings.limit) ||
                                    settings.limit < 1 ||
                                    settings.limit > 24
                                }
                                className="rounded-lg fl-bg-action px-4 py-2 text-sm font-semibold fl-text-on-action hover:fl-bg-action-hover disabled:cursor-not-allowed disabled:opacity-50"
                            >
                                {saving
                                    ? __('Saving…', 'free-library')
                                    : __('Save display settings', 'free-library')}
                            </button>
                        </fieldset>
                        <section aria-labelledby="fl-highlight-add-title">
                            <h3
                                id="fl-highlight-add-title"
                                className="mb-2 text-base font-semibold fl-text-text"
                            >
                                {__('Add highlights', 'free-library')}
                            </h3>
                            <label htmlFor="fl-highlight-search" className="sr-only">
                                {__('Search items to highlight', 'free-library')}
                            </label>
                            <input
                                id="fl-highlight-search"
                                type="search"
                                value={query}
                                onChange={(event) => setQuery(event.target.value)}
                                placeholder={__(
                                    'Search by title, author or keyword…',
                                    'free-library',
                                )}
                                className="w-full rounded-lg border fl-border-control-border fl-bg-surface px-3 py-2.5 text-sm"
                                autoComplete="off"
                            />
                            <p className="mt-2 text-xs fl-text-muted">
                                {__(
                                    'Type at least 2 characters. Only published, public catalogue items can be added.',
                                    'free-library',
                                )}
                            </p>
                            <div
                                aria-live="polite"
                                aria-atomic="true"
                                className="mt-2 text-sm fl-text-muted"
                            >
                                {searching || query.trim() !== term ? (
                                    __('Searching…', 'free-library')
                                ) : searchError ? (
                                    <>
                                        {searchError}{' '}
                                        <button
                                            type="button"
                                            className="underline"
                                            onClick={() => setSearchRevision((value) => value + 1)}
                                        >
                                            {__('Retry', 'free-library')}
                                        </button>
                                    </>
                                ) : term.length >= 2 && !results.length ? (
                                    __(
                                        'No matching items. Try another title or author.',
                                        'free-library',
                                    )
                                ) : (
                                    ''
                                )}
                            </div>
                            {results.length > 0 && query.trim() === term && (
                                <ul
                                    className="mt-2 max-h-72 divide-y divide-fl-border-border overflow-y-auto rounded-lg border fl-border-border px-3"
                                    aria-label={__('Search results', 'free-library')}
                                >
                                    {results.map((item) => row(item, true))}
                                </ul>
                            )}
                            {results.length > 0 && query.trim() === term && searchPage.hasMore && (
                                <button
                                    type="button"
                                    onClick={loadMoreSearch}
                                    disabled={searching || loadingMore}
                                    className="mt-2 rounded-lg border fl-border-control-border fl-bg-surface px-3 py-1.5 text-sm font-medium fl-text-text hover:fl-bg-sunken disabled:opacity-50"
                                >
                                    {loadingMore
                                        ? __('Loading…', 'free-library')
                                        : __('Load more matches', 'free-library')}
                                </button>
                            )}
                        </section>
                        <section aria-labelledby="fl-highlight-selected-title">
                            <div className="flex flex-wrap items-baseline justify-between gap-2">
                                <h3
                                    id="fl-highlight-selected-title"
                                    className="text-base font-semibold fl-text-text"
                                >
                                    {__('Selected highlights', 'free-library')}
                                </h3>
                                <span className="text-xs fl-text-muted">
                                    {sprintf(
                                        /* translators: %d: selected item count. */ __(
                                            '%d / 100 selected',
                                            'free-library',
                                        ),
                                        items.length,
                                    )}
                                </span>
                            </div>
                            <p className="mt-1 text-xs fl-text-muted">
                                {__(
                                    'Adding and removing items is saved immediately.',
                                    'free-library',
                                )}
                            </p>
                            {items.length ? (
                                <ul
                                    className="mt-2 max-h-80 divide-y divide-fl-border-border overflow-y-auto"
                                    aria-label={__('Selected highlights', 'free-library')}
                                >
                                    {items.map((item) => row(item))}
                                </ul>
                            ) : (
                                <p className="mt-3 rounded-lg border border-dashed fl-border-control-border p-4 text-sm fl-text-muted">
                                    {__(
                                        'No highlights yet. Search above, or use the Highlight action on an item.',
                                        'free-library',
                                    )}
                                </p>
                            )}
                        </section>
                    </>
                )}
                <div className="fl-highlight-manager-footer flex justify-end border-t fl-border-border">
                    <button
                        type="button"
                        onClick={requestClose}
                        disabled={saving}
                        className="rounded-lg border fl-border-control-border fl-bg-surface px-4 py-2 text-sm font-medium fl-text-text hover:fl-bg-sunken disabled:opacity-50"
                    >
                        {__('Done', 'free-library')}
                    </button>
                </div>
            </div>
        </Modal>
    );
}

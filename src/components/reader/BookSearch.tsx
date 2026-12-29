import { createPortal, useCallback, useEffect, useRef, useState } from '@wordpress/element';
import type { ReactNode, RefObject } from 'react';
import { __, _n, sprintf } from '@wordpress/i18n';
import Icon from '../Icon';
import { HighlightedText } from '../../utils/searchText';
import type {
    BookSearchLocator,
    BookSearchResult,
    BookSearchHighlights,
    SearchBook,
} from './bookSearchTypes';
import { activeSearchHitBox } from './bookSearchHighlights';
import { useReaderActionKeys } from './readerKeyboard';
import { isApplePlatform } from '../../utils/platform';
import {
    otherSearchPanelBox,
    placeSearchPanel,
    type SearchPanelPlacement,
} from './bookSearchPlacement';

type SearchPhase = 'idle' | 'searching' | 'done' | 'stopped' | 'failed';
type SearchProgress = { scanned: number; total: number; textless: number };

const MAX_RESULTS = 200;
// Engines paint the active match after moving to it, sometimes with a smooth
// scroll, so its place is checked a few times before the panel settles.
const PLACEMENT_CHECKS = 12;
const PLACEMENT_INTERVAL_MS = 150;

// Blank pages in a typeset PDF have no text either; the notice is for books
// where pages without text are common enough to be scans.
const hasUnsearchableScans = (progress: SearchProgress | null) =>
    Boolean(progress && progress.textless > 0 && progress.textless * 10 >= progress.scanned);

export function BookSearch({
    search,
    navigate,
    onHighlights,
    panelContainer,
    onClose,
    renderTrigger,
}: {
    search: SearchBook | null;
    navigate: (locator: BookSearchLocator) => void;
    onHighlights: (highlights: BookSearchHighlights) => void;
    panelContainer?: () => HTMLElement | null;
    onClose?: () => void;
    /** The reader draws its own Search button: in the header, or in the phone's bottom bar. */
    renderTrigger?: (trigger: {
        ref: RefObject<HTMLButtonElement>;
        open: boolean;
        label: string;
        onClick: () => void;
    }) => ReactNode;
}) {
    const [open, setOpen] = useState(false);
    const [query, setQuery] = useState('');
    const [results, setResults] = useState<BookSearchResult[]>([]);
    const [phase, setPhase] = useState<SearchPhase>('idle');
    const [progress, setProgress] = useState<SearchProgress | null>(null);
    const busy = phase === 'searching';
    const [activeIndex, setActiveIndex] = useState(-1);
    const [collapsed, setCollapsed] = useState(false);
    const [placement, setPlacement] = useState<SearchPanelPlacement>('default');
    const controller = useRef<AbortController | null>(null);
    const input = useRef<HTMLInputElement | null>(null);
    const button = useRef<HTMLButtonElement | null>(null);
    const panelRef = useRef<HTMLElement | null>(null);
    const autoFoldedRef = useRef('');
    const panelContainerRef = useRef(panelContainer);
    panelContainerRef.current = panelContainer;
    const reset = useCallback(() => {
        controller.current?.abort();
        setResults([]);
        setActiveIndex(-1);
        setPhase('idle');
        setProgress(null);
    }, []);
    const close = useCallback(() => {
        reset();
        setOpen(false);
        setPlacement('default');
        onHighlights({ results: [], activeIndex: -1 });
        onClose?.();
        button.current?.focus();
    }, [reset, onHighlights, onClose]);
    useEffect(() => {
        reset();
        onHighlights({ results: [], activeIndex: -1 });
        return () => controller.current?.abort();
    }, [search, onHighlights, reset]);
    // Never leave the active match under the floating panel.
    useEffect(() => {
        if (!open || activeIndex < 0) {
            autoFoldedRef.current = '';
            return;
        }
        const foldKey = `${activeIndex}:${placement}`;
        let checks = 0;
        const check = () => {
            const panel = panelRef.current;
            if (!panel) return;
            const box = panel.getBoundingClientRect();
            const wide = window.matchMedia?.('(min-width: 640px)').matches ?? true;
            const viewport = { width: window.innerWidth, height: window.innerHeight };
            const decision = placeSearchPanel(
                activeSearchHitBox(panelContainerRef.current?.() || document),
                box,
                otherSearchPanelBox(box, placement, wide, viewport),
            );
            if (decision === 'move')
                setPlacement(placement === 'default' ? 'alternate' : 'default');
            else if (decision === 'fold' && autoFoldedRef.current !== foldKey) {
                // Fold once for this match and place; showing the list again is the reader's choice.
                autoFoldedRef.current = foldKey;
                setCollapsed(true);
            }
        };
        check();
        const timer = window.setInterval(() => {
            check();
            if (++checks >= PLACEMENT_CHECKS) window.clearInterval(timer);
        }, PLACEMENT_INTERVAL_MS);
        return () => window.clearInterval(timer);
    }, [open, activeIndex, placement, collapsed]);
    useEffect(() => {
        onHighlights({ results, activeIndex });
    }, [results, activeIndex, onHighlights]);
    useEffect(() => {
        if (open) input.current?.focus();
    }, [open]);
    const select = (index: number) => {
        if (!results[index]) return;
        setActiveIndex(index);
        navigate(results[index].locator);
        if (window.matchMedia?.('(max-width: 640px)').matches) setCollapsed(true);
    };
    useEffect(() => {
        const key = (event: KeyboardEvent) => {
            if (event.key === 'Escape' && open) {
                event.preventDefault();
                close();
            }
            // The find shortcut is Command on Apple platforms and Control elsewhere;
            // the other modifier stays with the browser and the text field.
            const modifier = isApplePlatform() ? event.metaKey : event.ctrlKey;
            if (modifier && event.key.toLowerCase() === 'f' && !event.altKey) {
                event.preventDefault();
                setOpen(true);
            }
        };
        window.addEventListener('keydown', key);
        return () => window.removeEventListener('keydown', key);
    }, [open, close]);
    useReaderActionKeys((key) => {
        if (key !== '/') return false;
        setOpen(true);
        input.current?.focus();
        return true;
    });
    const run = async () => {
        if (!search || query.trim().length < 2) return;
        controller.current?.abort();
        const request = new AbortController();
        controller.current = request;
        setPhase('searching');
        setProgress(null);
        setResults([]);
        setActiveIndex(-1);
        setCollapsed(false);
        try {
            await search(query.trim(), request.signal, (found, scanned, total, textless = 0) => {
                if (request.signal.aborted) return;
                setResults([...found]);
                setProgress({ scanned, total, textless });
            });
            if (!request.signal.aborted) setPhase('done');
        } catch {
            if (!request.signal.aborted) setPhase('failed');
        }
    };
    // The match count shows once, beside Previous and Next. This line carries
    // the progress while the search runs and anything else worth saying.
    let status = '';
    if (!search) status = __('Waiting for the book to open…', 'free-library');
    else if (phase === 'failed') status = __('Search failed. Please try again.', 'free-library');
    else if (phase === 'stopped') status = __('Search stopped.', 'free-library');
    else if (results.length >= MAX_RESULTS)
        status = __(
            'Showing the first 200 matches. Refine your search for more specific results.',
            'free-library',
        );
    else if (phase === 'searching')
        status = progress
            ? sprintf(
                  /* translators: %1$d: pages or sections searched so far; %2$d: all pages or sections. */
                  _n(
                      '%1$d of %2$d searched',
                      '%1$d of %2$d searched',
                      progress.total,
                      'free-library',
                  ),
                  progress.scanned,
                  progress.total,
              )
            : __('Searching…', 'free-library');
    else if (phase === 'done' && !results.length) status = __('No matches found.', 'free-library');
    const panel = open ? (
        <section
            ref={panelRef}
            role="search"
            aria-label={__('Search book text', 'free-library')}
            data-search-panel-placement={placement}
            className={`fixed z-50 flex max-h-[60dvh] w-96 max-w-[calc(100vw-1rem)] flex-col gap-2 overflow-hidden rounded-lg border fl-border-border fl-bg-surface p-3 shadow-xl ${
                placement === 'default'
                    ? 'right-2 bottom-[calc(7.25rem+env(safe-area-inset-bottom))] sm:bottom-auto sm:top-14'
                    : 'right-2 top-14 sm:left-2 sm:right-auto'
            }`}
        >
            <form
                className="flex gap-2"
                onSubmit={(event) => {
                    event.preventDefault();
                    void run();
                }}
            >
                <input
                    ref={input}
                    aria-label={__('Search book text', 'free-library')}
                    value={query}
                    maxLength={200}
                    minLength={2}
                    onChange={(event) => {
                        reset();
                        setQuery(event.target.value);
                    }}
                    onKeyDown={(event) => {
                        if (event.key === 'Enter' && results.length && !busy) {
                            event.preventDefault();
                            select(
                                activeIndex < 0
                                    ? event.shiftKey
                                        ? results.length - 1
                                        : 0
                                    : (activeIndex + (event.shiftKey ? -1 : 1) + results.length) %
                                          results.length,
                            );
                        }
                    }}
                    className="min-w-0 flex-1 rounded border fl-border-control-border fl-bg-surface p-2 fl-text-text pointer-coarse:min-h-11 pointer-coarse:text-base"
                />
                <button
                    disabled={!search || query.trim().length < 2}
                    className="inline-flex min-h-9 items-center rounded border fl-border-control-border px-2 disabled:opacity-50 pointer-coarse:min-h-11 pointer-coarse:min-w-11"
                >
                    {__('Find', 'free-library')}
                </button>
                <button
                    type="button"
                    onClick={close}
                    aria-label={__('Close book search', 'free-library')}
                    className="inline-flex min-h-9 min-w-9 items-center justify-center px-1 pointer-coarse:min-h-11 pointer-coarse:min-w-11"
                >
                    ×
                </button>
            </form>
            <p role="status" className="m-0 text-xs fl-text-muted">
                {status}
            </p>
            {busy && (
                <button
                    type="button"
                    onClick={() => {
                        controller.current?.abort();
                        setPhase('stopped');
                    }}
                    className="text-left text-xs fl-text-link pointer-coarse:min-h-11"
                >
                    {__('Stop searching', 'free-library')}
                </button>
            )}
            {results.length > 0 && (
                <div className="flex items-center justify-between gap-2 text-sm">
                    <button
                        type="button"
                        className="rounded border fl-border-control-border px-2 py-1 pointer-coarse:min-h-11 pointer-coarse:min-w-11"
                        aria-label={__('Previous match', 'free-library')}
                        onClick={() =>
                            select(
                                activeIndex < 0
                                    ? results.length - 1
                                    : (activeIndex - 1 + results.length) % results.length,
                            )
                        }
                    >
                        {__('Previous', 'free-library')}
                    </button>
                    <span role="status">
                        {activeIndex < 0
                            ? sprintf(
                                  /* translators: %d: number of matches. */
                                  _n('%d match', '%d matches', results.length, 'free-library'),
                                  results.length,
                              )
                            : sprintf(
                                  /* translators: %1$d: active match; %2$d: match count. */
                                  __('%1$d of %2$d', 'free-library'),
                                  activeIndex + 1,
                                  results.length,
                              )}
                    </span>
                    <button
                        type="button"
                        className="rounded border fl-border-control-border px-2 py-1 pointer-coarse:min-h-11 pointer-coarse:min-w-11"
                        aria-label={__('Next match', 'free-library')}
                        onClick={() => select((activeIndex + 1) % results.length)}
                    >
                        {__('Next', 'free-library')}
                    </button>
                </div>
            )}
            {results.length > 0 && (
                <button
                    type="button"
                    className="text-left text-xs fl-text-link pointer-coarse:min-h-11"
                    aria-expanded={!collapsed}
                    onClick={() => setCollapsed(!collapsed)}
                >
                    {collapsed
                        ? __('Show results', 'free-library')
                        : __('Hide results', 'free-library')}
                </button>
            )}
            <ol hidden={collapsed} className="m-0 list-none overflow-y-auto p-0">
                {results.map((result, index) => (
                    <li key={index}>
                        <button
                            type="button"
                            onClick={() => {
                                select(index);
                            }}
                            aria-current={activeIndex === index ? 'true' : undefined}
                            className={`w-full rounded p-2 text-left text-sm hover:fl-bg-sunken ${activeIndex === index ? 'fl-bg-sunken ring-2 ring-inset ring-blue-500' : ''}`}
                        >
                            <span className="block font-semibold">{result.label}</span>
                            <span>
                                <HighlightedText text={result.excerpt} terms={[query.trim()]} />
                            </span>
                        </button>
                    </li>
                ))}
            </ol>
            {hasUnsearchableScans(progress) && (
                <p className="m-0 text-xs fl-text-muted">
                    {__('Scanned pages need a text layer to be searchable.', 'free-library')}
                </p>
            )}
        </section>
    ) : null;
    const container = panelContainer?.();
    const toggle = () => (open ? close() : setOpen(true));
    return (
        <>
            {renderTrigger ? (
                renderTrigger({
                    ref: button,
                    open,
                    label: __('Search book', 'free-library'),
                    onClick: toggle,
                })
            ) : (
                <button
                    ref={button}
                    type="button"
                    aria-label={__('Search book', 'free-library')}
                    title={__('Search book', 'free-library')}
                    aria-expanded={open}
                    onClick={toggle}
                    className="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded border fl-border-control-border fl-bg-surface fl-text-text sm:h-9 sm:w-9 pointer-coarse:h-11 pointer-coarse:w-11"
                >
                    <Icon name="search" className="h-4 w-4" />
                </button>
            )}
            {panel && container ? createPortal(panel, container) : panel}
        </>
    );
}

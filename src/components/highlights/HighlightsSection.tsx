import {
    lazy,
    Suspense,
    useCallback,
    useEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import { __, sprintf } from '@wordpress/i18n';
import { useSettings } from '../../contexts/SettingsContext';
import {
    DEFAULT_HIGHLIGHT_SETTINGS,
    getHighlights,
    HIGHLIGHTS_CHANGED,
    readHighlightPreference,
    writeHighlightPreference,
    type HighlightMode,
    type HighlightsResponse,
} from '../../services/highlights';
import ItemCard from '../ItemCard';
import Icon from '../Icon';
import { HighlightsSkeleton } from '../ui/Skeleton';
import HighlightButton from './HighlightButton';
import { CAROUSEL_DRAGGABLE_CLASS, useCarouselDrag } from '../../hooks/useCarouselDrag';
import { useDisplayPolicy, useDisplayVariant } from '../../display/useLibraryDisplay';
import { readHighlightSettings } from '../../utils/highlightRecords';
import { isLibraryReadSessionError } from '../../utils/libraryReadRequest';
import { useHighlightOwner } from './useHighlightOwner';

const HighlightManager = lazy(() => import('./HighlightManager'));
interface HighlightsSectionProps {
    contentLanguage?: string | undefined;
    /** What the server preloaded for an anonymous first view in `contentLanguage`; read once. */
    preloaded?: HighlightsResponse | null;
    /** Prefix language of the prefixed listing the strip is on, if any. */
    prefixLanguage?: string | undefined;
}

export default function HighlightsSection({
    contentLanguage,
    preloaded,
    prefixLanguage,
}: HighlightsSectionProps) {
    const displayPolicy = useDisplayPolicy();
    const siteSettings = useSettings();
    const { context, current, refuse, valid } = useHighlightOwner();
    const canManage = context.isEditor && valid;
    const bootstrapSettings = useMemo(() => {
        try {
            return readHighlightSettings(siteSettings.highlight_settings);
        } catch {
            return undefined;
        }
    }, [siteSettings.highlight_settings]);
    const [read, setRead] = useState<{
        language: string | undefined;
        data: HighlightsResponse;
    } | null>(() =>
        preloaded && !siteSettings.is_logged_in
            ? { language: contentLanguage, data: preloaded }
            : null,
    );
    const preloadedRead = useRef(read !== null);
    const data = read?.language === contentLanguage ? (read?.data ?? null) : null;
    const [error, setError] = useState(false);
    const [revision, setRevision] = useState(0);
    const [manageOpen, setManageOpen] = useState(false);
    const [collapsed, setCollapsed] = useState(() => readHighlightPreference('collapsed') === '1');
    const [standardPreferredMode, setStandardPreferredMode] = useState<HighlightMode | null>(() => {
        const stored = readHighlightPreference('mode');
        return stored === 'carousel' || stored === 'cards' ? stored : null;
    });
    const [preferredMode, setPreferredMode] = useDisplayVariant<HighlightMode | null>(
        standardPreferredMode,
        setStandardPreferredMode,
        'cards',
    );
    const settings = data?.settings || bootstrapSettings || DEFAULT_HIGHLIGHT_SETTINGS;
    const mode: HighlightMode = preferredMode || settings.mode;
    const items = data?.items || [];
    const { ref: trackRef, events: carouselDragEvents } = useCarouselDrag<HTMLUListElement>();
    const [position, setPosition] = useState({ start: true, end: true, first: 1, last: 1 });
    const updatePosition = useCallback(() => {
        const track = trackRef.current;
        if (!track) return;
        const viewport = track.getBoundingClientRect();
        const visible = Array.from(track.children)
            .map((child, index) => ({ bounds: child.getBoundingClientRect(), index }))
            .filter(
                ({ bounds }) =>
                    bounds.right > viewport.left + 8 && bounds.left < viewport.right - 8,
            );
        const firstChild = track.firstElementChild?.getBoundingClientRect();
        const lastChild = track.lastElementChild?.getBoundingClientRect();
        const rtl = window.getComputedStyle(track).direction === 'rtl';
        const next = {
            start:
                !firstChild ||
                (rtl
                    ? firstChild.right <= viewport.right + 2
                    : firstChild.left >= viewport.left - 2),
            end:
                !lastChild ||
                (rtl ? lastChild.left >= viewport.left - 2 : lastChild.right <= viewport.right + 2),
            first: (visible[0]?.index ?? 0) + 1,
            last: (visible[visible.length - 1]?.index ?? 0) + 1,
        };
        // Scroll fires far more often than the visible range changes; an equal
        // object would still re-render the section and every card.
        setPosition((previous) =>
            previous.start === next.start &&
            previous.end === next.end &&
            previous.first === next.first &&
            previous.last === next.last
                ? previous
                : next,
        );
    }, [trackRef]);
    useEffect(() => {
        const onChange = (event: Event) => {
            if (!current()) return;
            const change = (event as CustomEvent<{ id?: number; is_highlighted?: boolean }>).detail;
            if (change?.id && change.is_highlighted === false) {
                setRead((previous) =>
                    previous
                        ? {
                              ...previous,
                              data: {
                                  ...previous.data,
                                  items: previous.data.items.filter(
                                      (item) => item.id !== change.id,
                                  ),
                              },
                          }
                        : previous,
                );
            }
            setRevision((value) => value + 1);
        };
        window.addEventListener(HIGHLIGHTS_CHANGED, onChange);
        return () => window.removeEventListener(HIGHLIGHTS_CHANGED, onChange);
    }, [current]);
    useEffect(() => {
        if (!canManage && bootstrapSettings?.enabled === false && revision === 0) return undefined;
        if (preloadedRead.current) {
            // The first view starts from the preload; later changes read again.
            preloadedRead.current = false;
            return undefined;
        }
        const controller = new AbortController();
        setError(false);
        if (!current()) {
            setError(true);
            return () => controller.abort();
        }
        getHighlights({ ...context.request, signal: controller.signal }, false, contentLanguage)
            .then((response) => {
                if (controller.signal.aborted) return;
                if (!current()) {
                    setError(true);
                    return;
                }
                setRead({ language: contentLanguage, data: response });
            })
            .catch((failure: unknown) => {
                if (controller.signal.aborted) return;
                if (isLibraryReadSessionError(failure)) refuse();
                setError(true);
            });
        return () => controller.abort();
    }, [
        canManage,
        bootstrapSettings?.enabled,
        contentLanguage,
        revision,
        context,
        current,
        refuse,
    ]);
    useEffect(() => {
        const track = trackRef.current;
        if (!track) return undefined;
        updatePosition();
        const observer =
            typeof ResizeObserver === 'undefined' ? null : new ResizeObserver(updatePosition);
        observer?.observe(track);
        track.addEventListener('scroll', updatePosition, { passive: true });
        window.addEventListener('resize', updatePosition);
        return () => {
            observer?.disconnect();
            track.removeEventListener('scroll', updatePosition);
            window.removeEventListener('resize', updatePosition);
        };
    }, [collapsed, mode, items.length, trackRef, updatePosition]);

    const changeMode = (next: HighlightMode) => {
        setPreferredMode(next);
        if (displayPolicy.profile === 'standard') writeHighlightPreference('mode', next);
    };
    const move = (direction: number) => {
        const track = trackRef.current;
        if (!track) return;
        const child = track.firstElementChild as HTMLElement | null;
        const gap = parseFloat(window.getComputedStyle(track).columnGap) || 16;
        const step = (child?.getBoundingClientRect().width || track.clientWidth) + gap;
        const page = Math.max(1, Math.floor((track.clientWidth + gap) / step));
        const rtl = window.getComputedStyle(track).direction === 'rtl';
        track.scrollBy({
            left: direction * (rtl ? -1 : 1) * step * page,
            behavior: displayPolicy.instantNavigation ? 'auto' : 'smooth',
        });
    };
    const manage = (
        <button
            type="button"
            onClick={() => setManageOpen(true)}
            className="inline-flex min-h-9 items-center gap-1.5 rounded-lg border fl-border-border fl-bg-surface px-3 py-1.5 text-sm font-medium fl-text-muted hover:fl-border-control-border hover:fl-text-link-hover"
        >
            <Icon name="plus-alt2" />
            {__('Manage highlights', 'free-library')}
        </button>
    );
    const manager = manageOpen && (
        <Suspense
            fallback={
                <p role="status" className="text-sm fl-text-muted">
                    {__('Opening highlight manager…', 'free-library')}
                </p>
            }
        >
            <HighlightManager onClose={() => setManageOpen(false)} />
        </Suspense>
    );

    if (!valid || ((!settings.enabled || (data && !items.length)) && !canManage)) return null;
    if (!settings.enabled || (data && !items.length))
        return (
            <>
                <div className="fl-highlights-setup mb-6 flex flex-wrap items-center justify-between gap-3 rounded-xl border border-dashed fl-border-border px-4 py-3">
                    <p className="text-sm fl-text-muted">
                        {!settings.enabled
                            ? __('Home page highlights are off.', 'free-library')
                            : __('No highlighted items yet.', 'free-library')}
                    </p>
                    {canManage && manage}
                </div>
                {manager}
            </>
        );
    return (
        <>
            <section className="fl-highlights mb-7 min-w-0" aria-labelledby="fl-highlights-title">
                <div className="fl-highlights-header mb-3 flex flex-wrap items-center justify-between gap-3">
                    <div className="flex min-w-0 items-center gap-2">
                        <h2 id="fl-highlights-title" className="m-0 text-xl font-bold fl-text-text">
                            <button
                                type="button"
                                onClick={() => {
                                    setCollapsed(!collapsed);
                                    writeHighlightPreference('collapsed', collapsed ? '0' : '1');
                                }}
                                aria-expanded={!collapsed}
                                aria-controls="fl-highlights-content"
                                className="inline-flex min-h-10 items-center gap-2 rounded-md text-left hover:fl-text-link-hover"
                            >
                                <Icon name="pin" className="fl-text-muted" />
                                {__('Highlights', 'free-library')}
                                <Icon
                                    name={collapsed ? 'arrow-down-alt2' : 'arrow-up-alt2'}
                                    className="text-sm fl-text-muted"
                                />
                            </button>
                        </h2>
                        {items.length > 0 && (
                            <span className="rounded-full fl-bg-sunken px-2 py-0.5 text-xs font-medium fl-text-muted">
                                {items.length}
                            </span>
                        )}
                    </div>
                    <div className="flex flex-wrap items-center gap-2">
                        {!collapsed && (
                            <div
                                className="inline-flex rounded-lg border fl-border-border fl-bg-surface p-0.5"
                                role="group"
                                data-display-segmented=""
                                aria-label={__('Highlights view', 'free-library')}
                            >
                                {(['carousel', 'cards'] as const).map((view) => (
                                    <button
                                        type="button"
                                        key={view}
                                        aria-pressed={mode === view}
                                        onClick={() => changeMode(view)}
                                        className={`min-h-8 rounded-md px-3 py-1 text-sm font-medium ${mode === view ? 'fl-bg-sunken fl-text-link' : 'fl-text-muted hover:fl-bg-sunken'}`}
                                    >
                                        {view === 'carousel'
                                            ? __('Carousel', 'free-library')
                                            : __('Cards', 'free-library')}
                                    </button>
                                ))}
                            </div>
                        )}
                        {canManage && manage}
                    </div>
                </div>
                <div id="fl-highlights-content" hidden={collapsed}>
                    {error ? (
                        <div
                            role="status"
                            className="rounded-lg border fl-border-border fl-bg-sunken p-3 text-sm fl-text-muted"
                        >
                            {__(
                                'Highlights could not be loaded. You can still browse the catalogue below.',
                                'free-library',
                            )}{' '}
                            <button
                                type="button"
                                onClick={() => setRevision((value) => value + 1)}
                                className="font-medium fl-text-link underline"
                            >
                                {__('Retry', 'free-library')}
                            </button>
                        </div>
                    ) : !data ? (
                        <HighlightsSkeleton
                            label={__('Loading highlights…', 'free-library')}
                            mode={mode}
                        />
                    ) : (
                        <>
                            <ul
                                ref={mode === 'carousel' ? trackRef : undefined}
                                className={
                                    mode === 'carousel'
                                        ? `fl-highlights-track ${CAROUSEL_DRAGGABLE_CLASS}`
                                        : 'fl-highlights-cards'
                                }
                                aria-label={__('Highlighted library items', 'free-library')}
                                {...(mode === 'carousel' ? carouselDragEvents : {})}
                            >
                                {items.map((item) => (
                                    <li key={item.id} className="fl-highlight-item min-w-0">
                                        {canManage && (
                                            <div className="flex items-center justify-end pb-1">
                                                <HighlightButton item={item} variant="remove" />
                                            </div>
                                        )}
                                        <ItemCard
                                            item={item}
                                            hideHighlightAction
                                            actionLayout={mode === 'carousel' ? 'col' : 'row'}
                                            layout={mode === 'carousel' ? 'vertical' : 'horizontal'}
                                            contentLanguage={contentLanguage}
                                            prefixLanguage={prefixLanguage}
                                            showLanguageCoverage={Boolean(contentLanguage)}
                                        />
                                    </li>
                                ))}
                            </ul>
                            {mode === 'carousel' && (
                                <div className="mt-2 flex items-center justify-between gap-3">
                                    <p
                                        className="text-xs fl-text-muted"
                                        aria-live="polite"
                                        aria-atomic="true"
                                    >
                                        {sprintf(
                                            /* translators: 1: first visible item, 2: last visible item, 3: item count. */ __(
                                                '%1$d–%2$d of %3$d',
                                                'free-library',
                                            ),
                                            position.first,
                                            position.last,
                                            items.length,
                                        )}
                                    </p>
                                    <div className="flex items-center gap-2">
                                        <button
                                            type="button"
                                            onClick={() => move(-1)}
                                            disabled={position.start}
                                            aria-label={__('Previous highlights', 'free-library')}
                                            className="inline-flex h-10 w-10 items-center justify-center rounded-full border fl-border-border fl-bg-surface fl-text-muted hover:fl-border-control-border hover:fl-text-link-hover disabled:cursor-not-allowed disabled:opacity-30"
                                        >
                                            <Icon name="arrow-left-alt2" />
                                        </button>
                                        <button
                                            type="button"
                                            onClick={() => move(1)}
                                            disabled={position.end}
                                            aria-label={__('Next highlights', 'free-library')}
                                            className="inline-flex h-10 w-10 items-center justify-center rounded-full border fl-border-border fl-bg-surface fl-text-muted hover:fl-border-control-border hover:fl-text-link-hover disabled:cursor-not-allowed disabled:opacity-30"
                                        >
                                            <Icon name="arrow-right-alt2" />
                                        </button>
                                    </div>
                                </div>
                            )}
                        </>
                    )}
                </div>
            </section>
            {manager}
        </>
    );
}

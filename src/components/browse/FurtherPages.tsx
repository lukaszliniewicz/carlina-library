/** The catalogue as one long list: the pages after and before the one that the address names. */
import { __, sprintf } from '@wordpress/i18n';
import type { ReactNode } from 'react';
import { useCallback, useEffect, useLayoutEffect, useRef, useState } from '@wordpress/element';
import { useNavigationType } from 'react-router-dom';
import { useCatalogueRead } from '../../hooks/useCatalogueRead';
import { readCataloguePage, type CataloguePageModel } from '../../utils/cataloguePageRead';
import CataloguePageLink from '../CataloguePageLink';
import { secondaryButtonClass } from '../ui/buttonStyles';

type Works = CataloguePageModel['items'];

/** After so many pages the list waits, so that what stands below it can be reached. */
const PAGES_AT_ONCE = 5;
/** The next page is asked for before the end of the list comes into sight. */
const AHEAD = '800px 0px';

/** Where the work last opened from such a list stands, to come back to it. */
let opened: { address: string; place: number } | null = null;

/** The address names the page in sight. The router is not told: for it nothing has changed. */
const keepPage = (number: string) => {
    const address = new URL(window.location.href);
    if (number === '1') address.searchParams.delete('fl_page');
    else address.searchParams.set('fl_page', number);
    if (address.href !== window.location.href)
        window.history.replaceState(window.history.state, '', address);
};

interface LongList {
    on: boolean;
    /** The address in the browser is this list's own. */
    keepsAddress: boolean;
    /** What was asked for; another question starts another list. */
    question: string;
    page: number;
    pages: number;
    ready: boolean;
    /** Whether the next page comes by itself, or only when asked for. */
    byItself: boolean;
}

/** Which pages of a list are shown around the first one. */
export function useLongList({
    on,
    keepsAddress,
    question,
    page,
    pages,
    ready,
    byItself,
}: LongList) {
    const key = `${question}#${page}`;
    const start = { key, before: 0, after: 0, read: 0, left: PAGES_AT_ONCE };
    const [state, setState] = useState(start);
    const now = state.key === key ? state : start;
    const list = useRef<HTMLDivElement>(null);
    const end = useRef<HTMLDivElement>(null);
    const focus = useRef(0);
    const first = page - now.before;
    const last = page + now.after;
    // The next page is asked for once the one before it is there.
    const settled = on && ready && now.read === now.after;
    const goesOn = settled && last < pages;
    const change = (part: (list: typeof start) => Partial<typeof start>) =>
        setState((stored) => {
            const present = stored.key === key ? stored : start;
            return { ...present, ...part(present) };
        });
    const latest = useRef({ change, page });
    latest.current = { change, page };

    const onRead = useCallback((number: number, box: HTMLElement) => {
        const { change: tell, page: from } = latest.current;
        tell(({ read }) => ({ read: Math.max(read, number - from) }));
        if (focus.current !== number) return;
        focus.current = 0;
        box.querySelector<HTMLElement>('a[href], button')?.focus();
    }, []);

    // Watched anew after each page, because a list that is still too short does not leave the sight.
    const waits = byItself && goesOn && now.left > 0;
    useEffect(() => {
        if (!waits || !end.current || typeof IntersectionObserver === 'undefined') return;
        const observer = new IntersectionObserver(
            (seen) => {
                if (!seen.some(({ isIntersecting }) => isIntersecting)) return;
                observer.disconnect();
                latest.current.change(({ after, left }) => ({
                    after: after + 1,
                    left: left - 1,
                }));
            },
            { rootMargin: AHEAD },
        );
        observer.observe(end.current);
        return () => observer.disconnect();
    }, [waits, last]);

    const watched = on && keepsAddress;
    useEffect(() => {
        if (!watched) return;
        let frame = 0;
        const look = () => {
            frame = 0;
            const shown = [...(list.current?.querySelectorAll<HTMLElement>('[data-page]') ?? [])];
            const reached = shown
                .filter((box) => {
                    const top = box.firstElementChild?.getBoundingClientRect().top;
                    return top !== undefined && top <= window.innerHeight / 2;
                })
                .at(-1);
            const number = (reached ?? shown[0])?.dataset.page;
            if (number) keepPage(number);
        };
        const scrolled = () => {
            frame ||= window.requestAnimationFrame(look);
        };
        window.addEventListener('scroll', scrolled, { passive: true });
        return () => {
            window.removeEventListener('scroll', scrolled);
            window.cancelAnimationFrame(frame);
        };
    }, [watched]);

    // Coming back from a work, one is where one left.
    const back = useNavigationType() === 'POP';
    useLayoutEffect(() => {
        if (!watched || !ready || !opened) return;
        const { address, place } = opened;
        opened = null;
        if (back && address === window.location.href)
            list.current
                ?.querySelector(`[data-page="${page}"]`)
                ?.children[place]?.scrollIntoView({ block: 'center' });
    }, [watched, ready, back, page]);

    return {
        on,
        list,
        end,
        before: Array.from({ length: now.before }, (_, index) => first + index),
        after: Array.from({ length: now.after }, (_, index) => page + 1 + index),
        first,
        last,
        settled,
        goesOn,
        onRead,
        more: (byKeyboard: boolean) => {
            if (!goesOn) return;
            if (byKeyboard) focus.current = last + 1;
            change(({ after }) => ({ after: after + 1, left: PAGES_AT_ONCE }));
        },
        earlier: () => change(({ before }) => ({ before: before + 1 })),
        opens: (target: EventTarget) => {
            const box =
                watched && target instanceof Element
                    ? target.closest<HTMLElement>('[data-page]')
                    : null;
            if (!box?.dataset.page || !(target instanceof Element)) return;
            keepPage(box.dataset.page);
            opened = {
                address: window.location.href,
                place: [...box.children].findIndex((work) => work.contains(target)),
            };
        },
    };
}

/** One further page. It reads itself and stands in the grid of the whole list. */
export function FurtherPage({
    page,
    query,
    onRead,
    waiting,
    children,
}: {
    page: number;
    query: string;
    onRead: (page: number, box: HTMLElement) => void;
    waiting: ReactNode;
    children: (works: Works, query: string) => ReactNode;
}) {
    const read = useCatalogueRead('items', query, readCataloguePage);
    const box = useRef<HTMLDivElement>(null);
    const ready = read.status === 'ready';
    useEffect(() => {
        if (ready && box.current) onRead(page, box.current);
    }, [ready, page, onRead]);
    return (
        <div ref={box} data-page={page} className="fl-catalogue-page">
            {read.model && children(read.model.items, read.modelQuery)}
            {read.status === 'loading' && !read.model && waiting}
            {(read.status === 'error' || read.status === 'session') && (
                <p role="alert" className="fl-catalogue-whole m-0 fl-text-danger">
                    {read.status === 'session'
                        ? __(
                              'Your sign-in changed. Reload this page to load results.',
                              'free-library',
                          )
                        : __('Could not load results. Please try again.', 'free-library')}{' '}
                    {read.status === 'error' && (
                        <button type="button" className="underline" onClick={read.retry}>
                            {__('Retry', 'free-library')}
                        </button>
                    )}
                </p>
            )}
        </div>
    );
}

/** How far the list goes, and the way on for whoever does not scroll. */
export function LongListEnd({
    list,
    total,
    size,
    prefix,
    search,
}: {
    list: ReturnType<typeof useLongList>;
    total: number;
    size: number;
    prefix: string;
    search: (page: number) => string;
}) {
    return (
        <div ref={list.end} className="mt-8 flex flex-col items-center gap-3">
            <p role="status" className="m-0 text-sm fl-text-muted">
                {list.settled
                    ? sprintf(
                          /* translators: 1: number of the first work shown, 2: number of the last, 3: number of all results. */
                          __('%1$s to %2$s of %3$s', 'free-library'),
                          ((list.first - 1) * size + 1).toLocaleString(),
                          Math.min(list.last * size, total).toLocaleString(),
                          total.toLocaleString(),
                      )
                    : __('Loading...', 'free-library')}
            </p>
            {list.goesOn && (
                <CataloguePageLink
                    prefix={prefix}
                    search={search(list.last + 1)}
                    className={secondaryButtonClass}
                    onClick={(event) => {
                        if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey)
                            return;
                        event.preventDefault();
                        list.more(event.detail === 0);
                    }}
                >
                    {__('Show more', 'free-library')}
                </CataloguePageLink>
            )}
        </div>
    );
}

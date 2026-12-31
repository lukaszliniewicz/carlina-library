import { useEffect, useState } from '@wordpress/element';
import { __, _n, sprintf } from '@wordpress/i18n';
import { Highlighter } from 'lucide-react';
import Icon from '../Icon';
import type { ReaderLocationState } from './readerNavigationTypes';
import type { useReaderMarker } from './useReaderMarker';

const NEWS_MS = 8000;

type Marker = ReturnType<typeof useReaderMarker>;

/** A note on a page itself: the one the reader names as its place, or another that is in view. */
type PageNote = (on: ReaderLocationState | null) => void;

/** What there is to say, and what can be done about it. */
const messageOf = ({ news, trouble, retry, undo, addNote }: Marker, onNote?: PageNote) => {
    const what = news?.news;
    const tryAgain = (onClick: () => void) => ({
        label: __('Try again', 'free-library'),
        onClick,
    });
    if (what?.is === 'saved')
        return {
            text: __('Highlighted', 'free-library'),
            actions: [
                {
                    label: __('Add note', 'free-library'),
                    onClick: () => addNote(what.annotation),
                },
                { label: __('Undo', 'free-library'), onClick: () => undo(what.annotation) },
            ],
        };
    if (what?.is === 'kept')
        return {
            text: __('Could not remove the highlight.', 'free-library'),
            actions: [tryAgain(() => undo(what.annotation))],
        };
    if (trouble) {
        const { waiting, refused } = trouble;
        return {
            text: refused.count
                ? refused.reason || __("Couldn't save your highlight.", 'free-library')
                : sprintf(
                      /* translators: %d: number of highlights that wait for a connection. */
                      _n(
                          '%d highlight is not saved yet',
                          '%d highlights are not saved yet',
                          waiting,
                          'free-library',
                      ),
                      waiting,
                  ),
            actions: [tryAgain(retry)],
        };
    }
    if (what?.is === 'known')
        return { text: __('Already highlighted', 'free-library'), actions: [] };
    if (what?.is === 'loading')
        return { text: __('This page is still loading', 'free-library'), actions: [] };
    if (what?.is === 'no-text')
        return {
            text: __('This page has no text to highlight', 'free-library'),
            // What is left to do on a scan. On phones its button is in the More menu.
            actions: onNote
                ? [{ label: __('Add note', 'free-library'), onClick: () => onNote(what.on) }]
                : [],
        };
    if (what) return { text: __('There is no text in this box', 'free-library'), actions: [] };
    return { text: __('Draw a box over a passage', 'free-library'), actions: [] };
};

/** The same words for those who listen. It is always there, because a message that comes with its element is not read out. */
export const ReaderMarkerStatus = ({ marker }: { marker: Marker }) => (
    <p role="status" className="sr-only" data-reader-marker-status="">
        {marker.isOn || marker.trouble ? messageOf(marker).text : ''}
    </p>
);

/**
 * One line in one place while the marker is on: what became of the last box, and the way out. On phones it stands
 * where the bar names the page, so that nothing moves and nothing is covered; elsewhere it floats at the lower edge.
 */
export const ReaderMarkerStrip = ({
    marker,
    floating,
    onNote,
    onLeave,
}: {
    marker: Marker;
    floating: boolean;
    onNote: PageNote;
    /** The button that was pressed is gone, and the keyboard needs another place. */
    onLeave: () => void;
}) => {
    const { isOn, news, quiet, turnOff } = marker;
    const [isPointedAt, setIsPointedAt] = useState(false);
    const [isFocused, setIsFocused] = useState(false);
    const held = isPointedAt || isFocused;
    const id = news?.id;
    useEffect(() => {
        if (id === undefined || held) return undefined;
        const timer = setTimeout(quiet, NEWS_MS);
        return () => clearTimeout(timer);
    }, [id, held, quiet]);
    const { text, actions } = messageOf(marker, onNote);

    const off = isOn ? __('Turn the marker off', 'free-library') : __('Dismiss', 'free-library');
    return (
        <div
            data-reader-marker-strip=""
            data-reader-keep-active=""
            onPointerEnter={() => setIsPointedAt(true)}
            onPointerLeave={() => setIsPointedAt(false)}
            onFocus={() => setIsFocused(true)}
            onBlur={(event) => {
                if (!event.currentTarget.contains(event.relatedTarget)) setIsFocused(false);
            }}
            className={`flex items-center gap-1 ps-3 text-sm fl-text-text ${
                floating
                    ? 'absolute bottom-[calc(0.25rem+env(safe-area-inset-bottom))] left-1/2 z-40 w-max max-w-[calc(100%-1rem)] -translate-x-1/2 rounded-full border fl-border-border fl-bg-elevated pe-1 shadow-sm'
                    : 'min-h-11 min-w-0 flex-1'
            }`}
        >
            <Icon name={Highlighter} className="h-4 w-4 shrink-0 fl-text-link" />
            <span
                className={`min-w-0 flex-1 px-1.5 leading-snug ${floating ? '' : 'line-clamp-2'}`}
            >
                {text}
            </span>
            {actions.map(({ label, onClick }) => (
                <button
                    key={label}
                    type="button"
                    onClick={() => {
                        // The browser says nothing when a focused button is taken away.
                        setIsFocused(false);
                        onClick();
                        onLeave();
                    }}
                    className="inline-flex min-h-9 shrink-0 items-center whitespace-nowrap rounded-lg px-2.5 font-semibold fl-text-link hover:fl-bg-sunken pointer-coarse:min-h-11"
                >
                    {label}
                </button>
            ))}
            <button
                type="button"
                onClick={() => {
                    turnOff();
                    onLeave();
                }}
                aria-label={off}
                title={off}
                className="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full fl-text-muted hover:fl-text-text pointer-coarse:h-11 pointer-coarse:w-11"
            >
                <Icon name="no-alt" className="h-4 w-4" />
            </button>
        </div>
    );
};

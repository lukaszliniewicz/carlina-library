/**
 * Quick highlights on their way to the server. Each goes out at once, also when the book is closed behind it. What did not
 * arrive waits in this tab, as the reading position does, and goes out when the connection is back or the book is opened again.
 */
import apiFetch from '@wordpress/api-fetch';
import { shareTokenHeaders } from '../../hooks/useShareToken';
import { getEpubCfiFromLocator } from './locatorUtils';
import { getPdfHighlightRectsFromLocator } from './readerPdfPassage';
import {
    admitReaderAnnotation,
    readReaderAnnotations,
    type ReaderAnnotation,
} from './readerAnnotations';
import { isReaderProgressSessionCurrent } from './readerProgress';

interface QuickHighlight {
    locator: Record<string, unknown>;
    selected_text: string;
    color: string;
}

export interface OutboxContext {
    userId: number;
    itemId: number;
    versionId: number;
    format: 'pdf' | 'epub';
    nonce: string;
    shareToken: string;
}

export interface OutboxState {
    /** They could not be sent, and go out by themselves. */
    waiting: number;
    /** The server said no, and why. They go out again only when somebody says so. */
    refused: { count: number; reason: string };
}

interface Entry {
    highlight: QuickHighlight;
    state: 'sending' | 'waiting' | 'refused';
    /** It may have arrived although no answer came. */
    inDoubt: boolean;
    reason: string;
    settled: () => void;
}

interface Listener {
    saved: (annotation: ReaderAnnotation) => void;
    changed: (state: OutboxState) => void;
}

export interface HighlightOutbox {
    /** Settles when the server has it. */
    add: (highlight: QuickHighlight) => Promise<void>;
    retry: () => void;
    /** Lets go of what the server refused. */
    dismiss: () => void;
    holds: (locator: unknown) => boolean;
    listen: (listener: Listener) => () => void;
}

/** A browser takes no more than 64 KiB for a request that may outlive its page. */
const LONGEST_KEPT_ALIVE = 20_000;

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

const markOf = (locator: unknown): string => {
    const mark = isRecord(locator) ? locator.mark : '';
    return typeof mark === 'string' ? mark : '';
};

/** A share of the page, less than half a letter. The same words come out a hair apart at another zoom. */
const SAME_PLACE = 0.004;

/** What is further apart on one line are the cells of a table, or two columns. */
const WIDEST_SPACE = 0.03;

type Rect = ReturnType<typeof getPdfHighlightRectsFromLocator>[number];

/** A selection has an area for each run of a line, and a box has one for the line. */
const joinRuns = (rects: Rect[]) => {
    const lines: Rect[] = [];
    for (const rect of rects) {
        const last = lines[lines.length - 1];
        const top = Math.max(last?.y ?? 0, rect.y);
        const bottom = Math.min((last?.y ?? 0) + (last?.height ?? 0), rect.y + rect.height);
        const gap =
            Math.max(last?.x ?? 0, rect.x) -
            Math.min((last?.x ?? 0) + (last?.width ?? 0), rect.x + rect.width);
        const isBeside =
            last?.page === rect.page &&
            bottom - top > Math.min(last.height, rect.height) / 2 &&
            gap > -SAME_PLACE &&
            gap < WIDEST_SPACE;
        if (!last || !isBeside) {
            lines.push({ ...rect });
            continue;
        }
        const right = Math.max(last.x + last.width, rect.x + rect.width);
        const end = Math.max(last.y + last.height, rect.y + rect.height);
        last.x = Math.min(last.x, rect.x);
        last.y = Math.min(last.y, rect.y);
        last.width = right - last.x;
        last.height = end - last.y;
    }
    return lines;
};

/** Whether two highlights lie on exactly the same words. */
export const isSamePassage = (some: unknown, other: unknown): boolean => {
    const cfi = getEpubCfiFromLocator(some);
    if (cfi) return cfi === getEpubCfiFromLocator(other);
    const rects = joinRuns(getPdfHighlightRectsFromLocator(some));
    const others = joinRuns(getPdfHighlightRectsFromLocator(other));
    return (
        rects.length > 0 &&
        rects.length === others.length &&
        rects.every((rect, index) => {
            const { page, x, y, width, height } = others[index] ?? rect;
            return (
                page === rect.page &&
                // A page may be so wide or so long that a figure or a line is next to nothing of it.
                [x - rect.x, width - rect.width].every(
                    (apart) => Math.abs(apart) < Math.min(SAME_PLACE, rect.width / 2),
                ) &&
                [y - rect.y, height - rect.height].every(
                    (apart) => Math.abs(apart) < Math.min(SAME_PLACE, rect.height / 2),
                )
            );
        })
    );
};

const newMark = () =>
    // Older Safari, and pages without https, have no randomUUID.
    globalThis.crypto?.randomUUID?.() ??
    `${Date.now().toString(36)}-${Math.random().toString(36).slice(2, 12)}`;

const storageKey = ({ userId, itemId, versionId }: OutboxContext) =>
    `free-library-reader-highlights:${userId}:${itemId}:${versionId}`;

const readStored = (key: string): QuickHighlight[] => {
    try {
        const stored: unknown = JSON.parse(sessionStorage.getItem(key) ?? '[]');
        return (Array.isArray(stored) ? stored : []).flatMap((value: unknown) =>
            isRecord(value) &&
            markOf(value.locator) &&
            isRecord(value.locator) &&
            typeof value.selected_text === 'string' &&
            typeof value.color === 'string'
                ? [
                      {
                          locator: value.locator,
                          selected_text: value.selected_text,
                          color: value.color,
                      },
                  ]
                : [],
        );
    } catch {
        return [];
    }
};

const refusalOf = (error: unknown): string | null => {
    // The page has been open for too long. It goes out after the next loading.
    if (isRecord(error) && error.code === 'rest_cookie_invalid_nonce') return null;
    const data = isRecord(error) ? error.data : null;
    const status = isRecord(data) ? Number(data.status) : 0;
    // Too busy, or too slow: that passes. Everything else from 400 on is an answer.
    if (!(status >= 400 && status < 500) || status === 408 || status === 429) return null;
    return isRecord(error) && typeof error.message === 'string' ? error.message : '';
};

const createOutbox = (first: OutboxContext, key: string, forget: () => void) => {
    let context = first;
    const entries = new Map<string, Entry>();
    const listeners = new Set<Listener>();

    const tell = () => {
        const all = [...entries.values()];
        const refused = all.filter(({ state }) => state === 'refused');
        const state: OutboxState = {
            waiting: all.filter((entry) => entry.state === 'waiting').length,
            refused: { count: refused.length, reason: refused[0]?.reason ?? '' },
        };
        listeners.forEach((listener) => listener.changed(state));
    };
    const keep = () => {
        try {
            if (entries.size)
                sessionStorage.setItem(
                    key,
                    JSON.stringify([...entries.values()].map(({ highlight }) => highlight)),
                );
            else sessionStorage.removeItem(key);
        } catch {
            // Without storage they are only as safe as this page.
        }
    };

    const find = async (mark: string) => {
        const { userId, itemId, versionId, nonce, shareToken } = context;
        const rows = await readReaderAnnotations({
            userId,
            itemId,
            versionId,
            shareToken,
            nonce,
            isCurrent: () => isReaderProgressSessionCurrent(userId, nonce),
            signal: new AbortController().signal,
        });
        return rows.find(({ locator }) => markOf(locator) === mark);
    };
    const post = async ({ highlight }: Entry) => {
        const { userId, itemId, versionId, format, nonce, shareToken } = context;
        const data = {
            ...highlight,
            annotation_type: 'highlight',
            note: '',
            item_id: itemId,
            version_id: versionId,
            format,
            expected_user_id: userId,
        };
        const row = await apiFetch<unknown>({
            path: 'reader/annotations',
            method: 'POST',
            headers: { ...shareTokenHeaders(shareToken), 'X-WP-Nonce': nonce },
            data,
            keepalive: JSON.stringify(data).length < LONGEST_KEPT_ALIVE,
        });
        return admitReaderAnnotation(row, { userId, itemId, versionId, format });
    };

    /** How often the connection has come back. */
    let returns = 0;
    const send = async (mark: string, entry: Entry): Promise<'saved' | 'waiting' | 'refused'> => {
        // Signed out, or somebody else: it waits for its own person.
        if (!isReaderProgressSessionCurrent(context.userId, context.nonce)) {
            entry.state = 'waiting';
            tell();
            return entry.state;
        }
        entry.state = 'sending';
        const returnsBefore = returns;
        tell();
        try {
            const saved = (entry.inDoubt && (await find(mark))) || (await post(entry));
            entries.delete(mark);
            keep();
            listeners.forEach((listener) => listener.saved(saved));
            entry.settled();
            tell();
            return 'saved';
        } catch (error: unknown) {
            const refusal = refusalOf(error);
            entry.state = refusal === null ? 'waiting' : 'refused';
            // Once in doubt it stays so: a refusal may have come from the list that was to settle it.
            entry.inDoubt ||= refusal === null;
            entry.reason = refusal ?? '';
            tell();
            const outcome = entry.state;
            // The connection came back while this one was on its way in vain, and nobody would say so again.
            if (outcome === 'waiting' && returns !== returnsBefore) void flush();
            return outcome;
        }
    };

    /** One after the other. Without a way through it ends at the first; one that is refused stands in nobody's way. */
    const flush = async () => {
        let hasSent = false;
        for (const [mark, entry] of [...entries]) {
            if (entry.state !== 'waiting') continue;
            if ((await send(mark, entry)) === 'waiting') return;
            hasSent = true;
        }
        // One that is new and still empty waits for its reader.
        if (hasSent) leaveWhenEmpty();
    };
    const online = () => {
        returns += 1;
        void flush();
    };
    window.addEventListener('online', online);
    const leaveWhenEmpty = () => {
        if (entries.size || listeners.size) return;
        window.removeEventListener('online', online);
        forget();
    };

    const enter = (highlight: QuickHighlight, inDoubt: boolean) => {
        const mark = markOf(highlight.locator);
        let settled = () => undefined as void;
        const arrival = new Promise<void>((resolve) => {
            settled = resolve;
        });
        const entry: Entry = { highlight, state: 'waiting', inDoubt, reason: '', settled };
        entries.set(mark, entry);
        return { mark, entry, arrival };
    };
    // From an earlier visit in this tab. Nobody knows whether they arrived.
    readStored(key).forEach((highlight) => enter(highlight, true));

    const outbox: HighlightOutbox = {
        add: (highlight) => {
            const { mark, entry, arrival } = enter(
                { ...highlight, locator: { ...highlight.locator, made: 'box', mark: newMark() } },
                false,
            );
            keep();
            // One that gets through shows that the way is free for those that wait.
            void send(mark, entry).then(async (outcome) => {
                if (outcome !== 'saved') return;
                await flush();
                leaveWhenEmpty();
            });
            return arrival;
        },
        retry: () => {
            entries.forEach((entry) => {
                if (entry.state === 'refused') entry.state = 'waiting';
            });
            void flush();
        },
        dismiss: () => {
            if (![...entries.values()].some(({ state }) => state === 'refused')) return;
            entries.forEach((entry, mark) => {
                if (entry.state !== 'refused') return;
                entries.delete(mark);
                entry.settled();
            });
            keep();
            tell();
            void flush();
        },
        holds: (locator) =>
            [...entries.values()].some(({ highlight }) =>
                isSamePassage(highlight.locator, locator),
            ),
        listen: (listener) => {
            listeners.add(listener);
            tell();
            return () => {
                listeners.delete(listener);
                leaveWhenEmpty();
            };
        },
    };
    return {
        outbox,
        renew: (next: OutboxContext) => {
            context = next;
            void flush();
        },
    };
};

const outboxes = new Map<string, ReturnType<typeof createOutbox>>();

/** The one outbox of this person for this file. It outlives the reader, and takes the credentials of the newest visit. */
export const highlightOutbox = (context: OutboxContext): HighlightOutbox => {
    const key = storageKey(context);
    let known = outboxes.get(key);
    if (!known) {
        known = createOutbox(context, key, () => outboxes.delete(key));
        outboxes.set(key, known);
    }
    known.renew(context);
    return known.outbox;
};

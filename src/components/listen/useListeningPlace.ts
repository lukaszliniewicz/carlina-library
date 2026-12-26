import { useCallback, useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { shareTokenHeaders } from '../../hooks/useShareToken';
import { isReaderProgressSessionCurrent, useProgressWriter } from '../reader/readerProgress';
import { readReaderProgressResponse, recoverReaderProgress } from '../reader/readerProgressRecords';
import type { ReaderLoadOwner, readReaderSession } from '../reader/useReaderPayload';
import {
    keepVisitorPlace,
    listeningLocator,
    listeningPercent,
    readVisitorPlace,
    savedSeconds,
    startFrom,
} from './listeningPlace';

interface Options {
    owner: ReaderLoadOwner | null;
    payload: { item: { id: number }; version: { id: number } } | null;
    session: ReturnType<typeof readReaderSession>;
    shareToken: string;
}

interface Loaded {
    owner: ReaderLoadOwner;
    start: number;
    failed: boolean;
}

/** A question to the account, with what played on until it was answered. */
interface Question {
    played: { seconds: number; duration: number } | null;
}

/** Why the place is kept: the recording played on, somebody moved it, or the page is being left. */
export type Keeping = 'played' | 'moved' | 'leaving';

/** The place on the account, or in the browser of somebody who has none. */
export function useListeningPlace({ owner, payload, session, shareToken }: Options) {
    const { userId, nonce, isLoggedIn } = session;
    const itemId = payload?.item.id ?? 0;
    const versionId = payload?.version.id ?? 0;
    const onAccount = isLoggedIn && userId > 0 && nonce !== '';
    const [loaded, setLoaded] = useState<Loaded | null>(null);
    const [saveFailed, setSaveFailed] = useState(false);
    /** The place this page last read or kept. */
    const known = useRef(0);
    /** The account's place could not be read, so it must not be written over unasked. */
    const unread = useRef(false);
    /** Counts what was kept here: an answer that was on its way meanwhile is out of date. */
    const changes = useRef(0);
    const asking = useRef<Question | null>(null);

    const read = useCallback(
        async (signal?: AbortSignal): Promise<unknown> => {
            if (!onAccount) return readVisitorPlace(versionId);
            const query = new URLSearchParams({
                item_id: String(itemId),
                version_id: String(versionId),
            });
            const context = { userId, itemId, versionId };
            const value = await apiFetch<unknown>({
                path: `reader/progress?${query}`,
                headers: { ...shareTokenHeaders(shareToken), 'X-WP-Nonce': nonce },
                ...(signal && { signal }),
            });
            const saved = readReaderProgressResponse(value, context);
            // Somebody who began before signing in goes on from there.
            return recoverReaderProgress(context, saved)?.locator ?? readVisitorPlace(versionId);
        },
        [onAccount, userId, itemId, versionId, nonce, shareToken],
    );

    useEffect(() => {
        setSaveFailed(false);
        asking.current = null;
        if (!owner || !itemId || !versionId) return undefined;
        const request = new AbortController();
        const settle = (locator: unknown, failed: boolean) => {
            if (request.signal.aborted || !owner.isCurrent()) return;
            known.current = savedSeconds(locator) ?? 0;
            unread.current = failed;
            setLoaded({ owner, start: startFrom(locator), failed });
        };
        read(request.signal)
            .then((locator) => settle(locator, false))
            .catch(() =>
                settle(recoverReaderProgress({ userId, itemId, versionId }, null)?.locator, true),
            );
        return () => request.abort();
    }, [owner, itemId, versionId, userId, read]);

    const write = useProgressWriter({
        item: itemId,
        version: versionId,
        enabled: onAccount && isReaderProgressSessionCurrent(userId, nonce),
        shareToken,
        userId,
        nonce,
        onError: setSaveFailed,
    });

    const found = useCallback(() => {
        if (!unread.current) return;
        unread.current = false;
        setLoaded((value) => value && { ...value, failed: false });
    }, []);

    /** False when the place was not kept because the saved one is not known yet. */
    const keep = useCallback(
        (seconds: number, duration: number, why: Keeping): boolean => {
            if (why !== 'moved') {
                if (asking.current) {
                    asking.current.played = { seconds, duration };
                    return true;
                }
                if (unread.current) return false;
            }
            found();
            changes.current += 1;
            const locator = listeningLocator(seconds, duration);
            known.current = locator.seconds;
            if (onAccount)
                write(
                    {
                        format: 'audio',
                        locator,
                        progress_percent: listeningPercent(seconds, duration),
                        observed_at: Date.now(),
                    },
                    why === 'leaving',
                );
            else keepVisitorPlace(versionId, locator);
            return true;
        },
        [onAccount, versionId, write, found],
    );

    /** Where the person has gone on since, on another device or page; null when nowhere. */
    const elsewhere = useCallback(async (): Promise<number | null> => {
        if (asking.current) return null;
        const question: Question = { played: null };
        const before = changes.current;
        asking.current = question;
        let locator: unknown;
        let failed = false;
        try {
            locator = await read();
        } catch {
            failed = true;
        }
        // Another recording was opened meanwhile.
        if (asking.current !== question) return null;
        asking.current = null;
        // A place that was chosen here meanwhile is later than the answer.
        if (!owner?.isCurrent() || changes.current !== before) return null;
        if (failed) {
            unread.current = true;
            return null;
        }
        found();
        const seconds = savedSeconds(locator);
        if (seconds === null || Math.abs(seconds - known.current) < 1) {
            const { played } = question;
            if (played) keep(played.seconds, played.duration, 'played');
            return null;
        }
        known.current = seconds;
        return seconds;
    }, [owner, read, found, keep]);

    const ready = loaded !== null && loaded.owner === owner;
    return {
        /** Null until it is known where to go on. */
        start: ready ? loaded.start : null,
        /** The account's place could not be read: the recording begins at the beginning. */
        unread: ready && loaded.failed,
        saveFailed,
        keep,
        elsewhere,
    };
}

import { useCallback, useLayoutEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { shareTokenHeaders } from '../../hooks/useShareToken';
import { readReaderPayload, type ReaderPayload } from './readerPayload';
import { readerMetadataPath } from './readerRequestPath';
import type { ReaderLoadOwner } from './useReaderPayload';

interface Options {
    owner: ReaderLoadOwner | null;
    payload: ReaderPayload | null;
    shareToken: string;
    nonce: string;
}

interface PendingWindow {
    owner: ReaderLoadOwner;
    controller: AbortController;
    fileWindow: Window | null;
}

export function useReaderAssetWindow({ owner, payload, shareToken, nonce }: Options) {
    const pending = useRef<PendingWindow | null>(null);
    const [snapshot, setSnapshot] = useState<{
        owner: ReaderLoadOwner | null;
        opening: boolean;
        error: string;
    }>({ owner: null, opening: false, error: '' });

    useLayoutEffect(
        () => () => {
            const operation = pending.current;
            if (operation?.owner === owner) {
                operation.controller.abort();
                operation.fileWindow?.close();
                pending.current = null;
            }
        },
        [owner],
    );

    const openAsset = useCallback(() => {
        if (!owner || !payload || !owner.isCurrent() || pending.current?.owner === owner) return;
        const operation: PendingWindow = {
            owner,
            controller: new AbortController(),
            fileWindow: null,
        };
        pending.current = operation;
        const current = () =>
            pending.current === operation &&
            !operation.controller.signal.aborted &&
            owner.isCurrent();
        setSnapshot({ owner, opening: true, error: '' });
        const load = async () => {
            try {
                // Open synchronously in the click handler so the browser can admit the window.
                operation.fileWindow = window.open('about:blank', '_blank');
                if (!operation.fileWindow) throw new Error('reader_asset_window_blocked');
                operation.fileWindow.opener = null;
                const response = await apiFetch<unknown>({
                    path: readerMetadataPath(payload.version.id, {
                        assetRefresh: Date.now(),
                        courseId: payload.reading_context?.course_id,
                    }),
                    headers: { ...shareTokenHeaders(shareToken), 'X-WP-Nonce': nonce },
                    signal: operation.controller.signal,
                });
                if (!current()) return;
                const fresh = readReaderPayload(
                    response,
                    payload.version.id,
                    payload.reading_context?.course_id,
                );
                if (fresh.item.id !== payload.item.id || operation.fileWindow.closed)
                    throw new Error('reader_asset_window_unavailable');
                operation.fileWindow.location.replace(fresh.asset_url);
                // A delivered document is no longer the pending blank window we own.
                operation.fileWindow = null;
            } catch {
                if (current())
                    setSnapshot({
                        owner,
                        opening: false,
                        error: __(
                            'The file could not be opened. Please allow pop-ups and try again.',
                            'free-library',
                        ),
                    });
            } finally {
                operation.fileWindow?.close();
                if (current())
                    setSnapshot((previous) =>
                        previous.owner === owner ? { ...previous, opening: false } : previous,
                    );
                if (pending.current === operation) pending.current = null;
            }
        };
        void load();
    }, [owner, payload, nonce, shareToken]);

    return {
        openAsset,
        isOpeningAsset: snapshot.owner === owner && snapshot.opening,
        assetOpenError: snapshot.owner === owner ? snapshot.error : '',
    };
}

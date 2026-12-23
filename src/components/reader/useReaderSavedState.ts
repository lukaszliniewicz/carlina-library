import { useCallback, useEffect, useLayoutEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { shareTokenHeaders } from '../../hooks/useShareToken';
import {
    readReaderProgressResponse,
    recoverReaderProgress,
    type ReaderProgress,
} from './readerProgressRecords';
import {
    readReaderAnnotations,
    ReaderAnnotationsLimitError,
    type ReaderAnnotation,
} from './readerAnnotations';
import { isReaderProgressSessionCurrent } from './readerProgress';
import { splitAppPlace, type ReaderAppPlace } from './readerAppPlace';
import type { ReaderLoadOwner, readReaderSession } from './useReaderPayload';
import type { ReaderPayload } from './readerPayload';

interface Snapshot {
    owner: ReaderLoadOwner | null;
    initialProgress: ReaderProgress | null;
    /** A reading app's later place, until the reader has answered the offer to go there. */
    appPlace: ReaderAppPlace | null;
    /** An app's place was offered in this visit, whatever the answer was. */
    appPlaceOffered: boolean;
    bookmarks: ReaderAnnotation[];
    selections: ReaderAnnotation[];
    progressLoading: boolean;
    annotationsLoading: boolean;
    progressReadFailed: boolean;
    error: string;
}

interface Options {
    owner: ReaderLoadOwner | null;
    payload: ReaderPayload | null;
    session: ReturnType<typeof readReaderSession>;
    shareToken: string;
    sortAnnotations: (rows: ReaderAnnotation[]) => ReaderAnnotation[];
}

type AnnotationUpdate = ReaderAnnotation[] | ((rows: ReaderAnnotation[]) => ReaderAnnotation[]);
type ErrorUpdate = string | ((value: string) => string);
const emptyAnnotations: ReaderAnnotation[] = [];
const emptySnapshot = (owner: ReaderLoadOwner | null): Snapshot => ({
    owner,
    initialProgress: null,
    appPlace: null,
    appPlaceOffered: false,
    bookmarks: [],
    selections: [],
    progressLoading: false,
    annotationsLoading: false,
    progressReadFailed: false,
    error: '',
});

export function useReaderSavedState({
    owner,
    payload,
    session,
    shareToken,
    sortAnnotations,
}: Options) {
    const [snapshot, setSnapshot] = useState<Snapshot>(() => emptySnapshot(null));
    const readyAt = useRef(0);
    const controller = useRef<AbortController | null>(null);
    const itemId = payload?.item.id;
    const versionId = payload?.version.id;
    const { userId, nonce, isLoggedIn } = session;
    const canPersist = isLoggedIn && userId > 0 && nonce !== '' && !payload?.reading_context;

    useLayoutEffect(() => {
        readyAt.current = 0;
        return () => {
            readyAt.current = 0;
            controller.current?.abort();
        };
    }, [owner]);

    useEffect(() => {
        if (!owner || !itemId || !versionId) return;
        const request = new AbortController();
        controller.current = request;
        const current = () =>
            !request.signal.aborted &&
            owner.isCurrent() &&
            isReaderProgressSessionCurrent(userId, nonce);
        setSnapshot(emptySnapshot(owner));
        if (!canPersist || !current()) {
            readyAt.current = Date.now();
            return () => request.abort();
        }

        const context = { userId, itemId, versionId };
        const query = new URLSearchParams({
            item_id: String(itemId),
            version_id: String(versionId),
        });
        setSnapshot({ ...emptySnapshot(owner), progressLoading: true, annotationsLoading: true });
        const loadProgress = async () => {
            try {
                const data = await apiFetch<unknown>({
                    path: `reader/progress?${query}&with_app_position=1`,
                    headers: { ...shareTokenHeaders(shareToken), 'X-WP-Nonce': nonce },
                    signal: request.signal,
                });
                if (!current()) return;
                const { saved, appPlace } = splitAppPlace(data);
                const progress = recoverReaderProgress(
                    context,
                    readReaderProgressResponse(saved, context),
                );
                setSnapshot((previous) =>
                    current() && previous.owner === owner
                        ? {
                              ...previous,
                              initialProgress: progress,
                              appPlace,
                              appPlaceOffered: appPlace !== null,
                              progressReadFailed: false,
                          }
                        : previous,
                );
            } catch {
                if (!current()) return;
                const progress = recoverReaderProgress(context, null);
                setSnapshot((previous) =>
                    current() && previous.owner === owner
                        ? {
                              ...previous,
                              initialProgress: progress,
                              progressReadFailed: true,
                              error: __('Could not load saved reading progress.', 'free-library'),
                          }
                        : previous,
                );
            } finally {
                if (current()) {
                    readyAt.current = Date.now();
                    setSnapshot((previous) =>
                        current() && previous.owner === owner
                            ? { ...previous, progressLoading: false }
                            : previous,
                    );
                }
            }
        };
        const loadAnnotations = async () => {
            try {
                const rows = await readReaderAnnotations({
                    userId,
                    itemId,
                    versionId,
                    shareToken,
                    nonce,
                    isCurrent: current,
                    signal: request.signal,
                });
                if (!current()) return;
                const bookmarks = sortAnnotations(
                    rows.filter((row) => row.annotation_type === 'bookmark'),
                );
                const selections = sortAnnotations(
                    rows.filter((row) => row.annotation_type !== 'bookmark'),
                );
                setSnapshot((previous) =>
                    current() && previous.owner === owner
                        ? { ...previous, bookmarks, selections }
                        : previous,
                );
            } catch (error: unknown) {
                if (current())
                    setSnapshot((previous) =>
                        current() && previous.owner === owner
                            ? {
                                  ...previous,
                                  error:
                                      error instanceof ReaderAnnotationsLimitError
                                          ? __(
                                                'This reader has too many saved items to load at once. You can review them in My Library.',
                                                'free-library',
                                            )
                                          : __('Could not load saved annotations.', 'free-library'),
                              }
                            : previous,
                    );
            } finally {
                if (current())
                    setSnapshot((previous) =>
                        current() && previous.owner === owner
                            ? { ...previous, annotationsLoading: false }
                            : previous,
                    );
            }
        };
        void loadProgress();
        void loadAnnotations();
        return () => request.abort();
    }, [owner, itemId, versionId, userId, nonce, canPersist, shareToken, sortAnnotations]);

    const setBookmarks = useCallback(
        (update: AnnotationUpdate) => {
            setSnapshot((previous) =>
                owner?.isCurrent() && previous.owner === owner
                    ? {
                          ...previous,
                          bookmarks:
                              typeof update === 'function' ? update(previous.bookmarks) : update,
                      }
                    : previous,
            );
        },
        [owner],
    );
    const setSelectionAnnotations = useCallback(
        (update: AnnotationUpdate) => {
            setSnapshot((previous) =>
                owner?.isCurrent() && previous.owner === owner
                    ? {
                          ...previous,
                          selections:
                              typeof update === 'function' ? update(previous.selections) : update,
                      }
                    : previous,
            );
        },
        [owner],
    );
    const setReadingStateError = useCallback(
        (update: ErrorUpdate) => {
            setSnapshot((previous) =>
                owner?.isCurrent() && previous.owner === owner
                    ? {
                          ...previous,
                          error: typeof update === 'function' ? update(previous.error) : update,
                      }
                    : previous,
            );
        },
        [owner],
    );
    const clearAppPlace = useCallback(() => {
        setSnapshot((previous) =>
            previous.owner === owner ? { ...previous, appPlace: null } : previous,
        );
    }, [owner]);
    const visible = snapshot.owner === owner;
    return {
        initialProgress: visible ? snapshot.initialProgress : null,
        appPlace: visible ? snapshot.appPlace : null,
        appPlaceOffered: visible && snapshot.appPlaceOffered,
        clearAppPlace,
        bookmarks: visible ? snapshot.bookmarks : emptyAnnotations,
        selectionAnnotations: visible ? snapshot.selections : emptyAnnotations,
        readingStateError: visible ? snapshot.error : '',
        isProgressStateLoading:
            owner !== null && canPersist && (!visible || snapshot.progressLoading),
        progressReadFailed: visible && snapshot.progressReadFailed,
        isAnnotationsLoading:
            owner !== null && canPersist && (!visible || snapshot.annotationsLoading),
        readyAt,
        canPersistReadingState: canPersist,
        setBookmarks,
        setSelectionAnnotations,
        setReadingStateError,
    };
}

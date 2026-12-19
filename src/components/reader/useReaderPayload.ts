import {
    useCallback,
    useEffect,
    useLayoutEffect,
    useMemo,
    useRef,
    useState,
} from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { __ } from '@wordpress/i18n';
import { shareTokenHeaders } from '../../hooks/useShareToken';
import { readReaderPayload, ReaderPayloadError, type ReaderPayload } from './readerPayload';
import { readerMetadataPath } from './readerRequestPath';

export const readReaderSession = () => {
    const settings = typeof window === 'undefined' ? undefined : window.freeLibrarySettings;
    const userId = settings?.user_id;
    return {
        isLoggedIn: settings?.is_logged_in === true,
        userId:
            typeof userId === 'number' && Number.isSafeInteger(userId) && userId > 0 ? userId : 0,
        nonce: typeof settings?.rest_nonce === 'string' ? settings.rest_nonce : '',
    };
};

export interface ReaderLoadOwner {
    isCurrent: () => boolean;
}

interface Options {
    versionId: string | undefined;
    shareToken: string;
    retryAttempt: number;
    session: ReturnType<typeof readReaderSession>;
    previewCourseId?: number | undefined;
}

type Snapshot =
    | { owner: object; status: 'loading' }
    | { owner: object; status: 'error'; error: string }
    | { owner: object; status: 'ready'; payload: ReaderPayload };

const failureMessage = () => __('Unable to open this reader.', 'free-library');
const readFailure = (error: unknown) =>
    !(error instanceof ReaderPayloadError) &&
    error !== null &&
    typeof error === 'object' &&
    'message' in error &&
    typeof error.message === 'string' &&
    error.message
        ? error.message
        : failureMessage();

export function useReaderPayload({
    versionId,
    shareToken,
    retryAttempt,
    session,
    previewCourseId,
}: Options) {
    const { userId, isLoggedIn, nonce } = session;
    const committed = useRef<object | null>(null);
    const owner = useMemo(
        () => ({ versionId, shareToken, retryAttempt, userId, isLoggedIn, nonce, previewCourseId }),
        [versionId, shareToken, retryAttempt, userId, isLoggedIn, nonce, previewCourseId],
    );
    const [snapshot, setSnapshot] = useState<Snapshot>({ owner, status: 'loading' });
    const controller = useRef<{ owner: object; controller: AbortController } | null>(null);
    const isCurrent = useCallback(() => {
        const fresh = readReaderSession();
        return (
            committed.current === owner &&
            fresh.userId === userId &&
            fresh.isLoggedIn === isLoggedIn &&
            fresh.nonce === nonce
        );
    }, [owner, userId, isLoggedIn, nonce]);
    const loadOwner = useMemo<ReaderLoadOwner>(() => ({ isCurrent }), [isCurrent]);
    const nativeVersionId = versionId && /^[0-9]+$/.test(versionId) ? Number(versionId) : 0;
    const validVersion = Number.isSafeInteger(nativeVersionId) && nativeVersionId > 0;

    useLayoutEffect(() => {
        committed.current = owner;
        return () => {
            if (committed.current === owner) committed.current = null;
            if (controller.current?.owner === owner) controller.current.controller.abort();
        };
    }, [owner]);

    useEffect(() => {
        if (!isCurrent()) return;
        if (!validVersion) {
            setSnapshot({ owner, status: 'error', error: failureMessage() });
            return;
        }
        const request = new AbortController();
        controller.current = { owner, controller: request };
        const current = () => !request.signal.aborted && isCurrent();
        setSnapshot({ owner, status: 'loading' });
        const load = async () => {
            try {
                const data = await apiFetch<unknown>({
                    path: readerMetadataPath(nativeVersionId, {
                        retry: retryAttempt,
                        courseId: previewCourseId,
                    }),
                    headers: { ...shareTokenHeaders(shareToken), 'X-WP-Nonce': nonce },
                    signal: request.signal,
                });
                if (current())
                    setSnapshot({
                        owner,
                        status: 'ready',
                        payload: readReaderPayload(data, nativeVersionId, previewCourseId),
                    });
            } catch (error: unknown) {
                if (current()) setSnapshot({ owner, status: 'error', error: readFailure(error) });
            }
        };
        void load();
        return () => request.abort();
    }, [
        owner,
        validVersion,
        nativeVersionId,
        retryAttempt,
        shareToken,
        nonce,
        isCurrent,
        previewCourseId,
    ]);

    const updatePayload = useCallback(
        (update: (value: ReaderPayload) => ReaderPayload) => {
            setSnapshot((previous) =>
                isCurrent() && previous.owner === owner && previous.status === 'ready'
                    ? { ...previous, payload: update(previous.payload) }
                    : previous,
            );
        },
        [owner, isCurrent],
    );

    const ready = snapshot.owner === owner && snapshot.status === 'ready';
    return {
        payload: ready ? snapshot.payload : null,
        owner: ready ? loadOwner : null,
        isLoading: validVersion && (snapshot.owner !== owner || snapshot.status === 'loading'),
        error: !validVersion
            ? failureMessage()
            : snapshot.owner === owner && snapshot.status === 'error'
              ? snapshot.error
              : '',
        updatePayload,
        isCurrent,
    };
}

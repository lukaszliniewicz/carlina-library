import { useCallback, useLayoutEffect, useMemo, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import { useSettings } from '../contexts/SettingsContext';
import {
    isCurrentEditorSession,
    readEditorSession,
    type EditorSession,
} from '../utils/editorSession';

type UploadFailure = 'busy' | 'stale' | 'session' | 'unconfirmed' | 'configuration' | 'application';
export class UploadCommandError extends Error {
    constructor(
        public readonly kind: UploadFailure,
        message: string,
    ) {
        super(message);
    }
}
export const uploadCommandError = (kind: UploadFailure): UploadCommandError => {
    switch (kind) {
        case 'busy':
            return new UploadCommandError(
                kind,
                __('An upload is already in progress.', 'free-library'),
            );
        case 'stale':
            return new UploadCommandError(
                kind,
                __('This upload is no longer current.', 'free-library'),
            );
        case 'session':
            return new UploadCommandError(
                kind,
                __('The session changed. Reload before uploading.', 'free-library'),
            );
        case 'configuration':
            return new UploadCommandError(
                kind,
                __('Google Drive is not configured for original-file storage.', 'free-library'),
            );
        case 'application':
            return new UploadCommandError(
                kind,
                __(
                    'The file was uploaded, but it could not be applied. Check this draft before trying again.',
                    'free-library',
                ),
            );
        default:
            return new UploadCommandError(
                kind,
                __(
                    'The upload could not be confirmed. Check your files before trying again.',
                    'free-library',
                ),
            );
    }
};
export const isSilentUploadStop = (value: unknown): boolean =>
    value instanceof UploadCommandError && (value.kind === 'busy' || value.kind === 'stale');
const isPrincipalRefusal = (value: unknown): boolean => {
    if (!value || typeof value !== 'object' || !('code' in value) || !('data' in value))
        return false;
    const data = value.data;
    return (
        value.code === 'rest_upload_principal_changed' &&
        Boolean(data && typeof data === 'object' && 'status' in data && data.status === 403)
    );
};

export interface UploadRun {
    userId: number;
    nonce: string;
    owned: () => boolean;
    current: () => boolean;
    assertCurrent: () => void;
    progress: (percent: number) => void;
    abortWith: (abort: (() => void) | null) => void;
    fail: (failure: unknown) => UploadCommandError;
    finish: () => void;
}
interface ActiveUpload {
    owner: UploadOwner;
    abort: (() => void) | null;
}
interface UploadOwner extends EditorSession {
    restUrl: string | undefined;
}
const isCurrentUploadOwner = (owner: UploadOwner): boolean =>
    isCurrentEditorSession(owner) && window.freeLibrarySettings?.rest_url === owner.restUrl;

/** One mounted upload command owns its endpoint, principal, busy state and transport. */
export const useUploadCommand = () => {
    const settings = useSettings();
    const { isLoggedIn, userId, nonce } = readEditorSession(settings);
    const restUrl = settings?.rest_url;
    const owner = useMemo(
        () => ({ isLoggedIn, userId, nonce, restUrl }),
        [isLoggedIn, userId, nonce, restUrl],
    );
    const committedOwner = useRef(owner);
    const refusedOwner = useRef<UploadOwner | null>(null);
    const mounted = useRef(false);
    const active = useRef<ActiveUpload | null>(null);
    const [progress, setProgress] = useState(0);
    const [isUploading, setIsUploading] = useState(false);
    const [error, setError] = useState<string | null>(null);

    useLayoutEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
            const previous = active.current;
            active.current = null;
            previous?.abort?.();
        };
    }, []);
    useLayoutEffect(() => {
        const changed = committedOwner.current !== owner;
        committedOwner.current = owner;
        if (changed) {
            const previous = active.current;
            active.current = null;
            previous?.abort?.();
            setIsUploading(false);
            setProgress(0);
            setError(null);
        }
    }, [owner]);

    const current = useCallback(
        () =>
            mounted.current &&
            committedOwner.current === owner &&
            refusedOwner.current !== owner &&
            isCurrentUploadOwner(owner),
        [owner],
    );
    const cancel = useCallback(() => {
        const previous = active.current;
        if (!previous || previous.owner !== owner) return;
        active.current = null;
        previous.abort?.();
        if (mounted.current && committedOwner.current === owner) {
            setIsUploading(false);
            setProgress(0);
        }
    }, [owner]);

    const begin = useCallback((): UploadRun => {
        if (
            !mounted.current ||
            committedOwner.current !== owner ||
            refusedOwner.current === owner ||
            !isCurrentUploadOwner(owner)
        ) {
            const failure = uploadCommandError('session');
            if (mounted.current && committedOwner.current === owner) setError(failure.message);
            throw failure;
        }
        if (active.current) throw uploadCommandError('busy');
        const operation: ActiveUpload = { owner, abort: null };
        active.current = operation;
        setProgress(0);
        setIsUploading(true);
        setError(null);
        const owned = () =>
            mounted.current && active.current === operation && committedOwner.current === owner;
        const runCurrent = () =>
            owned() && refusedOwner.current !== owner && isCurrentUploadOwner(owner);
        return {
            userId: owner.userId,
            nonce: owner.nonce,
            owned,
            current: runCurrent,
            assertCurrent: () => {
                if (!owned()) throw uploadCommandError('stale');
                if (!runCurrent()) throw uploadCommandError('session');
            },
            progress: (percent) => {
                if (runCurrent() && Number.isFinite(percent))
                    setProgress(Math.max(0, Math.min(100, Math.round(percent))));
            },
            abortWith: (abort) => {
                if (abort === null || runCurrent()) operation.abort = abort;
                else abort?.();
            },
            fail: (raw) => {
                if (!owned()) return uploadCommandError('stale');
                const failure =
                    !isCurrentUploadOwner(owner) || isPrincipalRefusal(raw)
                        ? uploadCommandError('session')
                        : raw instanceof UploadCommandError
                          ? raw
                          : uploadCommandError('unconfirmed');
                if (failure.kind === 'session') refusedOwner.current = owner;
                if (!isSilentUploadStop(failure)) setError(failure.message);
                return failure;
            },
            finish: () => {
                if (active.current !== operation) return;
                operation.abort = null;
                active.current = null;
                if (mounted.current) setIsUploading(false);
            },
        };
    }, [owner]);

    return {
        begin,
        current,
        cancel,
        progress,
        isUploading,
        error,
        available: refusedOwner.current !== owner && isCurrentUploadOwner(owner),
    };
};

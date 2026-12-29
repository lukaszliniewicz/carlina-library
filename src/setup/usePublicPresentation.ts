import { useCallback, useEffect, useLayoutEffect, useRef, useState } from '@wordpress/element';
import { __ } from '@wordpress/i18n';
import {
    isPublicPresentationConflict,
    publicPresentationCommandFromDraft,
    publicPresentationDraftFromState,
    publicPresentationErrorMessage,
    validatePublicPresentationDraft,
    validatePublicPresentationState,
    type PublicPresentationDraft,
    type PublicPresentationState,
    type SetupApiClient,
} from './types';

type Status = 'loading' | 'load-error' | 'editing' | 'saving' | 'saved' | 'conflict' | 'save-error';
type Notice = (message: string, options: { kind: 'error' | 'success' }) => void;

/** Public-copy commands retain their own snapshot, draft, conflict reload and mounted owner. */
export function usePublicPresentation(
    client: SetupApiClient | null,
    current: () => boolean,
    notify?: Notice,
) {
    const [state, setState] = useState<PublicPresentationState | null>(null);
    const [draft, setDraft] = useState<PublicPresentationDraft>({
        catalogueName: '',
        catalogueSummary: '',
    });
    const [status, setStatus] = useState<Status>('loading');
    const [errors, setErrors] = useState<Partial<Record<keyof PublicPresentationDraft, string>>>(
        {},
    );
    const [errorText, setErrorText] = useState('');
    const mounted = useRef(false);
    const generation = useRef(0);
    const saving = useRef(false);
    useLayoutEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
            generation.current += 1;
        };
    }, []);
    const owns = useCallback(() => mounted.current && current(), [current]);
    const load = useCallback(async () => {
        if (!client || !owns() || saving.current) return;
        const token = ++generation.current;
        setStatus('loading');
        setErrorText('');
        try {
            const next = validatePublicPresentationState(await client.getPresentation());
            if (!owns() || token !== generation.current) return;
            if (!next) throw { code: 'free_library_setup_invalid_response' };
            setState(next);
            setDraft(publicPresentationDraftFromState(next));
            setErrors({});
            setStatus('editing');
        } catch (error) {
            if (!owns() || token !== generation.current) return;
            const message = publicPresentationErrorMessage(error, 'load');
            setState(null);
            setStatus('load-error');
            setErrorText(message);
            notify?.(message, { kind: 'error' });
        }
    }, [client, owns, notify]);
    useEffect(() => {
        void load();
    }, [load]);
    const update = (patch: Partial<PublicPresentationDraft>) => {
        if (!owns() || saving.current) return;
        setDraft((previous) => ({ ...previous, ...patch }));
        setErrors({});
        setStatus('editing');
        setErrorText('');
    };
    const save = async (): Promise<PublicPresentationState | null> => {
        if (!client || !state || !owns() || saving.current) return null;
        const invalid = validatePublicPresentationDraft(draft);
        if (Object.keys(invalid).length) {
            setErrors(invalid);
            setStatus('editing');
            setErrorText(__('Review the public catalogue fields before saving.', 'free-library'));
            return null;
        }
        saving.current = true;
        const token = ++generation.current;
        setStatus('saving');
        setErrorText('');
        try {
            const next = validatePublicPresentationState(
                await client.replacePresentation(publicPresentationCommandFromDraft(state, draft)),
            );
            if (!owns() || token !== generation.current) return null;
            if (!next) throw { code: 'free_library_setup_invalid_response' };
            setState(next);
            setDraft(publicPresentationDraftFromState(next));
            setErrors({});
            setStatus('saved');
            notify?.(__('Heading and description saved.', 'free-library'), { kind: 'success' });
            return owns() ? next : null;
        } catch (error) {
            if (!owns() || token !== generation.current) return null;
            const message = publicPresentationErrorMessage(error, 'save');
            if (isPublicPresentationConflict(error)) {
                try {
                    const next = validatePublicPresentationState(await client.getPresentation());
                    if (!owns() || token !== generation.current) return null;
                    if (!next) throw { code: 'free_library_setup_invalid_response' };
                    setState(next);
                    setStatus('conflict');
                    setErrorText(message);
                    notify?.(message, { kind: 'error' });
                } catch (reloadError) {
                    if (!owns() || token !== generation.current) return null;
                    const failure = publicPresentationErrorMessage(reloadError, 'load');
                    setStatus('save-error');
                    setErrorText(failure);
                    notify?.(failure, { kind: 'error' });
                }
            } else {
                setStatus('save-error');
                setErrorText(message);
                notify?.(message, { kind: 'error' });
            }
            return null;
        } finally {
            if (token === generation.current) saving.current = false;
        }
    };
    return { state, draft, status, errors, errorText, load, update, save };
}

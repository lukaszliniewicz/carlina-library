import { useCallback, useLayoutEffect, useRef, useState } from '@wordpress/element';
import { useSettings } from '../../contexts/SettingsContext';
import {
    isCurrentReadSession,
    readEditorSession,
    readSessionHeaders,
} from '../../utils/editorSession';

/** One mounted highlight surface keeps its original identity and credentials. */
export function useHighlightOwner() {
    const settings = useSettings();
    const observed = readEditorSession(settings);
    const isEditor = settings.is_editor_or_admin === true;
    const restUrl = settings.rest_url;
    const [context] = useState(() => {
        const session = readEditorSession(settings);
        return {
            session,
            isEditor: isEditor && session.isLoggedIn && session.userId > 0,
            request: { restUrl, headers: readSessionHeaders(session) },
        };
    });
    const mounted = useRef(false);
    const refused = useRef(false);
    const sameContext = useCallback(
        () =>
            observed.isLoggedIn === context.session.isLoggedIn &&
            observed.userId === context.session.userId &&
            observed.nonce === context.session.nonce &&
            isEditor === context.isEditor &&
            restUrl === context.request.restUrl &&
            isCurrentReadSession(context.session) &&
            window.freeLibrarySettings?.rest_url === context.request.restUrl &&
            (window.freeLibrarySettings?.is_editor_or_admin === true) === context.isEditor,
        [context, observed.isLoggedIn, observed.userId, observed.nonce, isEditor, restUrl],
    );
    useLayoutEffect(() => {
        mounted.current = true;
        return () => {
            mounted.current = false;
        };
    }, []);
    useLayoutEffect(() => {
        if (!sameContext()) refused.current = true;
    });
    const current = useCallback(() => {
        if (!sameContext()) refused.current = true;
        return mounted.current && !refused.current;
    }, [sameContext]);
    const refuse = useCallback(() => {
        refused.current = true;
    }, []);
    return { context, current, refuse, valid: !refused.current && sameContext() };
}

import type { FreeLibrarySettings } from '../types';

export interface EditorSession {
    isLoggedIn: boolean;
    userId: number;
    nonce: string;
}

/** Anonymous reads carry no cookie nonce; logged-in reads preserve the captured value. */
export const readSessionHeaders = (
    session: Readonly<Pick<EditorSession, 'isLoggedIn' | 'nonce'>>,
): Readonly<Record<string, string>> => (session.isLoggedIn ? { 'X-WP-Nonce': session.nonce } : {});

export const readEditorSession = (
    settings: Pick<FreeLibrarySettings, 'is_logged_in' | 'user_id' | 'rest_nonce'> | undefined,
): EditorSession => ({
    isLoggedIn: settings?.is_logged_in === true,
    userId:
        typeof settings?.user_id === 'number' &&
        Number.isSafeInteger(settings.user_id) &&
        settings.user_id > 0
            ? settings.user_id
            : 0,
    nonce: typeof settings?.rest_nonce === 'string' ? settings.rest_nonce : '',
});

export const isCurrentEditorSession = (expected: EditorSession): boolean => {
    const current = readEditorSession(
        typeof window === 'undefined' ? undefined : window.freeLibrarySettings,
    );
    return (
        expected.isLoggedIn &&
        expected.userId > 0 &&
        expected.nonce.trim() !== '' &&
        current.isLoggedIn === expected.isLoggedIn &&
        current.userId === expected.userId &&
        current.nonce === expected.nonce
    );
};

/** Read owners also support an anonymous session without granting editor authority. */
export const isCurrentReadSession = (expected: Readonly<EditorSession>): boolean => {
    if (expected.isLoggedIn) return isCurrentEditorSession(expected);
    const current = readEditorSession(
        typeof window === 'undefined' ? undefined : window.freeLibrarySettings,
    );
    return (
        current.isLoggedIn === expected.isLoggedIn &&
        current.userId === expected.userId &&
        current.nonce === expected.nonce
    );
};

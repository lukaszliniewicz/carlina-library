import type { FreeLibrarySettings } from '../types';
import { isCurrentEditorSession, readEditorSession } from './editorSession';

export interface ManagementBootstrap {
    rest_url: string;
    rest_nonce: string;
}

const MANAGEMENT_BOOTSTRAP_KEYS = ['rest_nonce', 'rest_url'];
type ManagementHints = Pick<
    FreeLibrarySettings,
    'rest_url' | 'rest_nonce' | 'user_id' | 'is_logged_in' | 'can_manage_settings'
>;

export const validateManagementBootstrap = (value: unknown): ManagementBootstrap | null => {
    if (!value || typeof value !== 'object' || Array.isArray(value)) return null;

    const candidate = value as Record<string, unknown>;
    const keys = Object.keys(candidate).sort();
    if (
        keys.length !== MANAGEMENT_BOOTSTRAP_KEYS.length ||
        keys.some((key, index) => key !== MANAGEMENT_BOOTSTRAP_KEYS[index])
    ) {
        return null;
    }
    if (
        typeof candidate.rest_url !== 'string' ||
        typeof candidate.rest_nonce !== 'string' ||
        '' === candidate.rest_url.trim() ||
        '' === candidate.rest_nonce.trim()
    ) {
        return null;
    }
    if (
        candidate.rest_nonce !== candidate.rest_nonce.trim() ||
        /[\r\n]/.test(candidate.rest_nonce)
    ) {
        return null;
    }

    try {
        const url = new URL(candidate.rest_url);
        if (
            !['http:', 'https:'].includes(url.protocol) ||
            '' !== url.username ||
            '' !== url.password ||
            '' !== url.hash ||
            candidate.rest_url.includes('#')
        ) {
            return null;
        }
        return {
            rest_url: url.toString(),
            rest_nonce: candidate.rest_nonce,
        };
    } catch {
        return null;
    }
};

/** Principal, management hint and bootstrap are lifetime evidence, never server authority. */
export function captureManagementOwner(
    bootstrap: Readonly<ManagementBootstrap>,
    settings: ManagementHints | undefined = window.freeLibrarySettings,
): () => boolean {
    const session = readEditorSession(settings);
    const manageable = settings?.can_manage_settings === true;
    const restUrl = bootstrap.rest_url;
    const nonce = bootstrap.rest_nonce;
    const initial = validateManagementBootstrap({
        rest_url: settings?.rest_url,
        rest_nonce: settings?.rest_nonce,
    });
    const bound = initial?.rest_url === restUrl && initial.rest_nonce === nonce;
    return () => {
        const current = window.freeLibrarySettings;
        const endpoint = validateManagementBootstrap({
            rest_url: current?.rest_url,
            rest_nonce: current?.rest_nonce,
        });
        return (
            bound &&
            manageable &&
            isCurrentEditorSession(session) &&
            current?.can_manage_settings === true &&
            endpoint?.rest_url === restUrl &&
            endpoint.rest_nonce === nonce
        );
    };
}

import { __ } from '@wordpress/i18n';
import type {
    GoogleService,
    LibrarySettingsSnapshot,
    SettingsSecret,
} from './librarySettingsTypes';
import {
    captureManagementOwner,
    validateManagementBootstrap,
    type ManagementBootstrap,
} from '../utils/managementSession';
import { isLibraryReadSessionError } from '../utils/libraryReadRequest';
import { libraryRestTransport } from '../utils/libraryRestTransport';
import { isRecord } from '../utils/records';
import {
    invalidLibrarySettingsResponse,
    readDisplayEncryptionKey,
    readGoogleAuthorizationUrl,
    readLibrarySettingsSnapshot,
} from '../utils/librarySettingsRecords';

interface LibrarySettingsCommand {
    expected_revision: string;
    changes: Readonly<Record<string, unknown>>;
    clear_secrets: readonly SettingsSecret[];
}
export interface LibrarySettingsClient {
    isCurrent: () => boolean;
    getSnapshot: (signal?: AbortSignal) => Promise<LibrarySettingsSnapshot>;
    save: (command: LibrarySettingsCommand) => Promise<LibrarySettingsSnapshot>;
    connectGoogle: (service: GoogleService) => Promise<string>;
    disconnectGoogle: (service: GoogleService) => Promise<LibrarySettingsSnapshot>;
    migrateGoogle: (service: GoogleService) => Promise<LibrarySettingsSnapshot>;
    generateKey: () => Promise<LibrarySettingsSnapshot>;
    revealKey: () => Promise<string>;
}
const safeErrorCodes = new Set([
    'invalid_google_action',
    'invalid_google_callback',
    'invalid_encryption_action',
    'invalid_settings_request',
    'invalid_settings_field',
    'invalid_library_page',
    'rest_not_logged_in',
    'rest_forbidden',
    'rest_cookie_invalid_nonce',
    'settings_revision_conflict',
    'settings_state_changed',
    'encryption_key_unavailable',
    'encryption_key_invalid',
    'localization_not_ready',
    'settings_busy',
    'settings_unavailable',
    'settings_update_failed',
    'google_migration_failed',
    'google_disconnect_failed',
    'google_action_failed',
    'google_callback_failed',
    'encryption_key_failed',
    'google_oauth_token_cleanup_failed',
    'settings_write_unverified',
    'google_unavailable',
    'settings_lock_unavailable',
]);
export const librarySettingsErrorMessage = (error: unknown): string =>
    error instanceof Error &&
    error.message &&
    (!isRecord(error) || error.code !== 'free_library_settings_invalid_response')
        ? error.message
        : __(
              'The request could not be verified. Your unsaved changes are still here; reload settings to review the saved values before retrying.',
              'free-library',
          );

/** Operation-specific client; the server retains current policy, revisions and partial-write truth. */
export function createLibrarySettingsClient(
    bootstrap: ManagementBootstrap,
    owner?: () => boolean,
): LibrarySettingsClient {
    const captured = validateManagementBootstrap(bootstrap);
    if (!captured) return invalidLibrarySettingsResponse();
    const matches = owner ?? captureManagementOwner(captured);
    let refused = false;
    const isCurrent = () => {
        if (!matches()) refused = true;
        return !refused;
    };
    const request = async (
        path: 'settings' | 'settings/google' | 'settings/encryption-key',
        method: 'GET' | 'POST',
        data?: unknown,
        signal?: AbortSignal,
    ): Promise<unknown> => {
        if (!isCurrent())
            throw new Error(
                __('The session changed. Reload before managing settings.', 'free-library'),
            );
        try {
            const result = await libraryRestTransport({
                restUrl: captured.rest_url,
                path,
                method,
                headers: { 'X-WP-Nonce': captured.rest_nonce },
                ...(data === undefined ? {} : { data }),
                ...(signal === undefined ? {} : { signal }),
            });
            if (!isCurrent())
                throw new Error(
                    __('The session changed. Reload before managing settings.', 'free-library'),
                );
            if (!result.ok) {
                const raw = result.data;
                const code = isRecord(raw) && typeof raw.code === 'string' ? raw.code : '';
                const message =
                    isRecord(raw) &&
                    safeErrorCodes.has(code) &&
                    typeof raw.message === 'string' &&
                    raw.message.length <= 2048
                        ? raw.message
                        : librarySettingsErrorMessage(null);
                throw Object.assign(new Error(message), {
                    code,
                    status: result.status,
                    data: { status: result.status },
                });
            }
            return result.data;
        } catch (error) {
            if (isLibraryReadSessionError(error)) refused = true;
            if (isRecord(error) && typeof error.status === 'number') throw error;
            throw new Error(librarySettingsErrorMessage(null));
        }
    };
    return {
        isCurrent,
        getSnapshot: async (signal) =>
            readLibrarySettingsSnapshot(await request('settings', 'GET', undefined, signal)),
        save: async (command) => {
            if (!/^[a-f0-9]{64}$/.test(command.expected_revision))
                return invalidLibrarySettingsResponse();
            return readLibrarySettingsSnapshot(await request('settings', 'POST', command));
        },
        connectGoogle: async (service) =>
            readGoogleAuthorizationUrl(
                await request('settings/google', 'POST', { service, action: 'connect' }),
            ),
        disconnectGoogle: async (service) =>
            readLibrarySettingsSnapshot(
                await request('settings/google', 'POST', { service, action: 'disconnect' }),
            ),
        migrateGoogle: async (service) =>
            readLibrarySettingsSnapshot(
                await request('settings/google', 'POST', { service, action: 'migrate' }),
            ),
        generateKey: async () => {
            const snapshot = readLibrarySettingsSnapshot(
                await request('settings/encryption-key', 'POST', { action: 'generate' }),
            );
            if (!snapshot.secrets.encryption_key) return invalidLibrarySettingsResponse();
            return snapshot;
        },
        revealKey: async () =>
            readDisplayEncryptionKey(
                await request('settings/encryption-key', 'POST', { action: 'reveal' }),
            ),
    };
}

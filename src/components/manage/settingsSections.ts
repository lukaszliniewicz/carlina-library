/** The parts of the settings screen, which Manage lists in its sidebar. */
import { __ } from '@wordpress/i18n';

export const settingsSections = (): ReadonlyArray<readonly [id: string, label: string]> => [
    ['general', __('General', 'free-library')],
    ['presentation', __('Catalogue presentation', 'free-library')],
    ['google', __('Storage & Google', 'free-library')],
    ['encryption', __('Encryption', 'free-library')],
    ['assistant', __('Assistants', 'free-library')],
    ['setup', __('Installation setup', 'free-library')],
];

export type SettingsNotice = Record<string, unknown> | undefined;

/** Whether somebody has just come back from Google, and how that went. */
export const googleAnswer = (notice: SettingsNotice = {}): 'failed' | 'done' | null => {
    if (notice.auth_error || notice.yt_auth_error || notice.google_oauth_migration_error)
        return 'failed';
    return notice.auth_success ||
        notice.yt_auth_success ||
        notice.deauth_success ||
        notice.deauth_yt_success ||
        notice.google_oauth_migrated
        ? 'done'
        : null;
};

/** Where the settings open. */
export const openingSection = (notice: SettingsNotice, toSetup: boolean): string =>
    googleAnswer(notice) ? 'google' : toSetup ? 'setup' : 'general';

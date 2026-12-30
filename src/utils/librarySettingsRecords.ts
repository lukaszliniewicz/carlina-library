import type {
    GoogleCredentialSource,
    LibrarySettingsSnapshot,
    LibrarySettingsValues,
} from '../services/librarySettingsTypes';
import { isRecord } from './records';

export const invalidLibrarySettingsResponse = (): never => {
    throw Object.assign(new Error('The library settings response could not be verified.'), {
        code: 'free_library_settings_invalid_response',
    });
};
const record = (value: unknown): Record<string, unknown> =>
    isRecord(value) ? value : invalidLibrarySettingsResponse();
const text = (value: unknown): string =>
    typeof value === 'string' ? value : invalidLibrarySettingsResponse();
const flag = (value: unknown): boolean =>
    typeof value === 'boolean' ? value : invalidLibrarySettingsResponse();
const integer = (value: unknown): number =>
    typeof value === 'number' && Number.isSafeInteger(value)
        ? value
        : invalidLibrarySettingsResponse();
const credentialSource = (value: unknown): GoogleCredentialSource =>
    value === 'shared' || value === 'drive' || value === 'youtube' || value === 'incomplete'
        ? value
        : invalidLibrarySettingsResponse();
const provider = (value: unknown): LibrarySettingsSnapshot['status']['drive'] => {
    const row = record(value);
    return {
        configured: flag(row.configured),
        connected: flag(row.connected),
        expires_at: integer(row.expires_at),
        credential_source: credentialSource(row.credential_source),
    };
};

/** Snapshot reads are casts, not write validation: preserve repairable legacy numbers and strings. */
function values(value: unknown): LibrarySettingsValues {
    const row = record(value);
    const recommendation = record(row.recommendation_settings);
    const presented = record(row.presented_person);
    return {
        page_id: integer(row.page_id),
        catalogue_visibility: text(row.catalogue_visibility),
        access_visibility: text(row.access_visibility),
        comments: text(row.comments),
        catalogue_paging: text(row.catalogue_paging),
        personal_ratings: text(row.personal_ratings),
        people_lookup: text(row.people_lookup),
        presented_person: { id: integer(presented.id), name: text(presented.name) },
        ...(row.accounts_here === undefined ? {} : { accounts_here: text(row.accounts_here) }),
        ...(row.own_works === undefined ? {} : { own_works: text(row.own_works) }),
        ...(row.invitations_enabled === undefined
            ? {}
            : { invitations_enabled: flag(row.invitations_enabled) }),
        reading_apps_enabled: flag(row.reading_apps_enabled),
        hide_catalogue_intro: flag(row.hide_catalogue_intro),
        localization_enabled: flag(row.localization_enabled),
        variant_player_enabled: flag(row.variant_player_enabled),
        video_stream_provider: text(row.video_stream_provider),
        video_archive_provider: text(row.video_archive_provider),
        google_oauth_client_id: text(row.google_oauth_client_id),
        google_drive_client_id: text(row.google_drive_client_id),
        youtube_client_id: text(row.youtube_client_id),
        google_drive_folder_id: text(row.google_drive_folder_id),
        gdrive_only_uploads: flag(row.gdrive_only_uploads),
        direct_upload_threshold: integer(row.direct_upload_threshold),
        bp_bio_field_name: text(row.bp_bio_field_name),
        encryption_enable: flag(row.encryption_enable),
        encryption_mimetypes: text(row.encryption_mimetypes),
        recommendation_settings: {
            used: flag(recommendation.used),
            enabled: flag(recommendation.enabled),
            label: text(recommendation.label),
            curator_name: text(recommendation.curator_name),
            show_note: flag(recommendation.show_note),
        },
    };
}

/** Return only the finite redacted projection; extra secret/token properties never enter the view. */
export function readLibrarySettingsSnapshot(value: unknown): LibrarySettingsSnapshot {
    const row = record(value),
        secrets = record(row.secrets),
        status = record(row.status);
    const revision = text(row.revision);
    if (!/^[a-f0-9]{64}$/.test(revision) || !Array.isArray(row.pages) || row.pages.length > 201)
        return invalidLibrarySettingsResponse();
    const ids = new Set<number>();
    const pages: LibrarySettingsSnapshot['pages'] = [];
    for (const valuePage of row.pages) {
        const page = record(valuePage),
            id = integer(page.id);
        if (id <= 0 || ids.has(id)) return invalidLibrarySettingsResponse();
        ids.add(id);
        pages.push({ id, title: text(page.title) });
    }
    return {
        revision,
        values: values(row.values),
        pages,
        secrets: {
            google_api_key: flag(secrets.google_api_key),
            google_oauth_client_secret: flag(secrets.google_oauth_client_secret),
            google_drive_client_secret: flag(secrets.google_drive_client_secret),
            youtube_client_secret: flag(secrets.youtube_client_secret),
            encryption_key: flag(secrets.encryption_key),
        },
        status: {
            localization_ready: flag(status.localization_ready),
            imagick_available: flag(status.imagick_available),
            google_client_available: flag(status.google_client_available),
            oauth_redirect_uri: text(status.oauth_redirect_uri),
            drive: provider(status.drive),
            youtube: provider(status.youtube),
        },
        settings_url: text(row.settings_url),
    };
}

export function readGoogleAuthorizationUrl(value: unknown): string {
    const raw = text(record(value).authorization_url);
    let url: URL;
    try {
        url = new URL(raw);
    } catch {
        return invalidLibrarySettingsResponse();
    }
    if (
        url.origin !== 'https://accounts.google.com' ||
        url.username ||
        url.password ||
        url.pathname !== '/o/oauth2/v2/auth' ||
        raw.includes('#') ||
        /[\r\n]/.test(raw)
    )
        return invalidLibrarySettingsResponse();
    return url.href;
}

/** PHP measures bytes. The backup input must preserve those bytes without line/NUL loss. */
export function readDisplayEncryptionKey(value: unknown): string {
    const key = text(record(value).key);
    if (/[\0\r\n]/.test(key) || new TextEncoder().encode(key).byteLength !== 32)
        return invalidLibrarySettingsResponse();
    for (const point of key) {
        const code = point.codePointAt(0);
        if (code !== undefined && code >= 0xd800 && code <= 0xdfff)
            return invalidLibrarySettingsResponse();
    }
    return key;
}

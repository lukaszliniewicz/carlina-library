import { afterEach, beforeEach, expect, test } from '@jest/globals';
import { TextEncoder } from 'node:util';
import { librarySettingsFixture } from '../../components/manage/test-fixtures/librarySettingsFixtures';
import {
    readDisplayEncryptionKey,
    readGoogleAuthorizationUrl,
    readLibrarySettingsSnapshot,
} from '../librarySettingsRecords';

const originalEncoder = Object.getOwnPropertyDescriptor(globalThis, 'TextEncoder');
beforeEach(() => {
    Object.defineProperty(globalThis, 'TextEncoder', { configurable: true, value: TextEncoder });
});
afterEach(() => {
    if (originalEncoder) Object.defineProperty(globalThis, 'TextEncoder', originalEncoder);
    else Reflect.deleteProperty(globalThis, 'TextEncoder');
});

test('the redacted snapshot is detached and drops unconsumed secret/token properties', () => {
    const source = librarySettingsFixture();
    const reply = {
        ...source,
        encryption_key: 'not-a-public-field',
        token: 'not-a-public-field',
        secrets: { ...source.secrets, raw: 'not-a-public-field' },
    };
    const result = readLibrarySettingsSnapshot(reply);
    expect(result).toEqual(source);
    source.values.recommendation_settings.label = 'Changed later';
    source.status.drive.connected = false;
    expect(result.values.recommendation_settings.label).toBe('Editorial selection');
    expect(result.status.drive.connected).toBe(true);
});

test('read casts preserve repairable legacy values instead of applying write enums or ranges', () => {
    const source = librarySettingsFixture();
    source.values.page_id = -2;
    source.values.direct_upload_threshold = 200000;
    source.values.catalogue_visibility = 'legacy-visibility';
    source.values.video_archive_provider = 'legacy-provider';
    source.status.drive.expires_at = -1;
    expect(readLibrarySettingsSnapshot(source)).toEqual(source);
});

test('the retired items_per_page value is ignored when a legacy reply includes it', () => {
    const source = librarySettingsFixture();
    const result = readLibrarySettingsSnapshot({
        ...source,
        values: { ...source.values, items_per_page: 24 },
    });
    expect(result).toEqual(source);
    expect(result.values).not.toHaveProperty('items_per_page');
});

test.each(['revision', 'boolean', 'number', 'provider', 'pages', 'duplicate-page', 'sparse-page'])(
    'malformed %s refuses the complete snapshot',
    (kind) => {
        const source: Record<string, unknown> = { ...librarySettingsFixture() };
        const original = librarySettingsFixture();
        if (kind === 'revision') source.revision = 'A'.repeat(64);
        if (kind === 'boolean') source.secrets = { ...original.secrets, encryption_key: '1' };
        if (kind === 'number') source.values = { ...original.values, page_id: 1.5 };
        if (kind === 'provider')
            source.status = {
                ...original.status,
                drive: { ...original.status.drive, credential_source: 'custom' },
            };
        if (kind === 'pages')
            source.pages = Array.from({ length: 202 }, (_, index) => ({
                id: index + 1,
                title: 'Synthetic page',
            }));
        if (kind === 'duplicate-page')
            source.pages = [
                { id: 7, title: 'First' },
                { id: 7, title: 'Again' },
            ];
        if (kind === 'sparse-page') source.pages = new Array(1);
        expect(() => readLibrarySettingsSnapshot(source)).toThrow();
    },
);

test('the published-page selection can include the 201st currently selected page', () => {
    const source = librarySettingsFixture();
    source.pages = Array.from({ length: 201 }, (_, index) => ({
        id: index + 1,
        title: `Page ${index}`,
    }));
    expect(readLibrarySettingsSnapshot(source).pages).toHaveLength(201);
});

test.each(['T'.repeat(32), 'é'.repeat(16)])(
    'backup keys preserve their exact UTF-8 bytes',
    (key) => {
        expect(readDisplayEncryptionKey({ key })).toBe(key);
    },
);
test.each([
    'T'.repeat(31),
    'T'.repeat(33),
    `${'T'.repeat(31)}\n`,
    `${'T'.repeat(31)}\0`,
    `${'T'.repeat(29)}\ud800`,
])('unrepresentable or incorrectly sized backup keys are refused', (key) => {
    expect(() => readDisplayEncryptionKey({ key })).toThrow();
});

test('authorization navigation admits the configured SDK endpoint without interpreting OAuth state', () => {
    const authorizationUrl =
        'https://accounts.google.com/o/oauth2/v2/auth?state=opaque&scope=opaque';
    expect(readGoogleAuthorizationUrl({ authorization_url: authorizationUrl })).toBe(
        authorizationUrl,
    );
});
test.each([
    'https://example.com/o/oauth2/v2/auth',
    'https://accounts.google.com.example.com/o/oauth2/v2/auth',
    'https://user@accounts.google.com/o/oauth2/v2/auth',
    'https://accounts.google.com/another-path',
    'https://accounts.google.com/o/oauth2/v2/auth#fragment',
    'javascript:alert(1)',
])('an unrelated navigation target is refused', (authorizationUrl) => {
    expect(() => readGoogleAuthorizationUrl({ authorization_url: authorizationUrl })).toThrow();
});

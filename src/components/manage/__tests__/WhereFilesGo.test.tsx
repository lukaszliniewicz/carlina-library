import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { MemoryRouter } from 'react-router-dom';
import { SettingsProvider, useSettings } from '../../../contexts/SettingsContext';
import type { FreeLibrarySettings } from '../../../types';
import FilesManager from '../FilesManager';
import type { StorageAnswer } from '../files/storageClient';
import StorageSettings from '../files/StorageSettings';

interface Call {
    method: string;
    path: string;
    data?: Record<string, unknown>;
}
type Answer = { status?: number; data: unknown };

const settings = {
    rest_url: 'https://library.test/wp-json/fl/v1/',
    rest_nonce: 'nonce',
    upload_storage: 'server',
    gdrive_enabled: true,
    direct_upload_threshold_bytes: 100 * 1024 * 1024,
} as FreeLibrarySettings;
const mockNotify = jest.fn();
const mockCalls: Call[] = [];
let mockAnswer: (call: Call) => Answer;

jest.mock('../../../contexts/NotificationsContext', () => {
    const value = { notify: (...values: unknown[]) => mockNotify(...values) };
    return { useNotifications: () => value };
});
jest.mock('../../../utils/libraryRestTransport', () => ({
    libraryRestTransport: async ({ method, path, data: sent }: Call) => {
        const call = { method, path, ...(sent ? { data: sent } : {}) };
        mockCalls.push(call);
        const { status = 200, data } = mockAnswer(call);
        return { ok: status < 400, status, data, headers: { get: () => null } };
    },
}));

const none = { files: 0, bytes: 0 };
const summary = {
    look: { state: 'never', started_at: null, finished_at: null, files: 0, problems: [] },
    places: [],
    lists: Object.fromEntries(
        ['used', 'unused', 'trash', 'missing', 'working', 'aside', 'deleted'].map((list) => [
            list,
            none,
        ]),
    ),
    linked: 0,
    deletion: { state: 'idle', files: 0, deleted: 0, kept: [] },
    moving: { state: 'idle', to: null, files: 0, moved: 0, kept: [] },
};
const bucket = {
    address: 'https://s3.storage.test',
    region: 'eu-1',
    bucket: 'books',
    folder: 'library',
    access_key: 'KEY',
    files: 0,
    bytes: 0,
};
const storage = (changes: Partial<StorageAnswer> = {}): StorageAnswer => ({
    destination: 'server',
    choices: [
        { id: 'server', usable: true, why_not: null },
        { id: 'google_drive', usable: true, why_not: null },
        { id: 'bucket', usable: false, why_not: 'Connect a bucket first.' },
        { id: 'nextcloud', usable: false, why_not: 'No Nextcloud is connected.' },
    ],
    bucket: null,
    nextcloud: null,
    connect: { ready: true, reason: null },
    ...changes,
});
const connected = (changes: Partial<StorageAnswer> = {}) =>
    storage({
        choices: storage().choices.map((choice) => ({ ...choice, usable: true, why_not: null })),
        bucket,
        ...changes,
    });

const nextcloud = {
    service: 'nextcloud' as const,
    address: 'https://cloud.example.org/remote.php/dav/files/ann/',
    login: 'ann',
    folder: 'Books/Carlina Library',
    files: 0,
    bytes: 0,
};
const inNextcloud = (changes: Partial<StorageAnswer> = {}) =>
    storage({
        choices: storage().choices.map((choice) =>
            choice.id === 'bucket'
                ? { ...choice, why_not: 'One place at a time.' }
                : { ...choice, usable: true, why_not: null },
        ),
        nextcloud,
        ...changes,
    });

const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
let host: HTMLDivElement;
let root: Root;

const settle = () =>
    act(async () => {
        for (let turn = 0; turn < 12; turn += 1) await Promise.resolve();
    });
/** What a form that uploads is told, elsewhere on the page. */
let told: Partial<FreeLibrarySettings> = {};
const Elsewhere = () => {
    told = useSettings();
    return null;
};
const show = async (search = '&storage=1') => {
    await act(async () =>
        root.render(
            <SettingsProvider settings={settings}>
                <MemoryRouter initialEntries={[`/manage?tab=files${search}`]}>
                    <FilesManager />
                </MemoryRouter>
                <Elsewhere />
            </SettingsProvider>,
        ),
    );
    await settle();
};
const button = (name: string) =>
    [...host.querySelectorAll('button')].find((each) => each.textContent?.trim() === name);
const press = async (name: string) => {
    const found = button(name);
    if (!found) throw new Error(`No button "${name}" in: ${host.textContent}`);
    await act(async () => found.click());
    await settle();
};
const input = (id: string) => host.querySelector<HTMLInputElement>(`#${id}`);
/** The card of the place where new files go. */
const current = () => host.querySelector('[aria-current="true"] :is(h3, h4)')?.textContent;
const fill = async (values: Record<string, string>) => {
    const set = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!;
    await act(async () => {
        for (const [name, value] of Object.entries(values)) {
            const line = input(`fl-connect-${name}`)!;
            set.call(line, value);
            line.dispatchEvent(new Event('input', { bubbles: true }));
        }
    });
};
const said = () => host.textContent ?? '';
const sent = () => mockCalls.filter(({ method }) => method !== 'GET');

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    mockCalls.length = 0;
    mockNotify.mockClear();
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(async () => {
    await act(async () => root.unmount());
    host.remove();
});

/** Answers for the two addresses that every test reads. */
const answers = (read: StorageAnswer, change?: (call: Call) => Answer, more = {}) => {
    mockAnswer = (call) => {
        if (call.path === 'stored-files/summary') return { data: { ...summary, ...more } };
        if (call.method === 'GET') return { data: read };
        if (!change) throw new Error(`${call.method} ${call.path}`);
        return change(call);
    };
};

test('the Files tab says where new files go and leads to the choice and back', async () => {
    answers(storage());
    await show('&list=unused');
    expect(said()).toContain('New files are stored on this server.');
    const link = [...host.querySelectorAll('a')].find(
        ({ textContent }) => textContent === 'Change',
    );
    await act(async () => link!.click());
    await settle();
    expect(host.ownerDocument.activeElement?.textContent).toBe('Where new files are stored');
    expect(current()).toBe('On this server');
    expect(button('Put new files here: In Google Drive')).toBeDefined();
    expect(button('Put new files here: In an S3 bucket')).toBeUndefined();
    expect(said()).toContain('Connect a bucket first.');
    await press('Back to the files');
    expect(said()).toContain('New files are stored on this server.');
});

test('a chosen place that cannot be used is said on the Files tab', async () => {
    answers(storage(), undefined, { upload_fallback: 'bucket' });
    await show('');
    expect(said()).toContain('They are stored on this server instead.');
    expect(said()).not.toContain('New files are stored on this server.');
});

test('a choice counts at once, for the rest of the page too', async () => {
    answers(storage(), () => ({ data: storage({ destination: 'google_drive' }) }));
    await show();
    expect(sent()).toEqual([]);
    act(() => button('Put new files here: In Google Drive')!.focus());
    await press('Put new files here: In Google Drive');
    expect(sent()).toEqual([
        { method: 'POST', path: 'storage', data: { destination: 'google_drive' } },
    ]);
    expect(mockNotify).toHaveBeenCalledWith('New files are stored in Google Drive.', 'success');
    expect(current()).toBe('In Google Drive');
    // The button is gone with the choice; the card of the place has the focus.
    expect(host.ownerDocument.activeElement?.textContent).toBe('In Google Drive');
    // The forms that upload know it without the page being loaded again.
    expect(told).toMatchObject({ upload_storage: 'google_drive', gdrive_only_uploads: '1' });
    await press('Back to the files');
    expect(said()).toContain('New files are stored in Google Drive.');
});

test('while files go to this server, the way of large ones is said', async () => {
    const large = 'Files over 100 MB go from the browser straight to Google Drive.';
    answers(connected(), () => ({ data: connected({ destination: 'bucket' }) }));
    await show();
    expect(said()).toContain(large);
    await press('Put new files here: In an S3 bucket');
    expect(said()).not.toContain(large);
});

test('files of which no size is known are not said to be empty', async () => {
    answers(connected(), undefined, {
        places: [
            {
                place: 'google_drive',
                files: 1,
                bytes: 0,
                unsized: 1,
                movable: { files: 1, bytes: 0 },
            },
        ],
    });
    await show();
    expect(said()).toContain('Google Drive: 1 fileMove');
    await press('Move… Google Drive');
    expect(said()).not.toContain('0 kB');
});

test('a refused choice says why and changes nothing', async () => {
    answers(storage(), () => ({
        status: 409,
        data: { code: 'storage_not_usable', message: 'Google Drive is not connected any more.' },
    }));
    await show();
    await press('Put new files here: In Google Drive');
    expect(host.querySelector('[role="alert"]')?.textContent).toBe(
        'Google Drive is not connected any more.',
    );
    expect(current()).toBe('On this server');
});

test('a bucket is tried, connected and offered, not chosen by itself', async () => {
    let refuse = true;
    answers(storage(), ({ path }) => {
        if (path === 'storage') return { data: connected({ destination: 'bucket' }) };
        if (!refuse) return { data: connected() };
        refuse = false;
        return { status: 422, data: { code: 'bucket_open', message: 'Strangers can read it.' } };
    });
    await show();
    await press('Connect a bucket');
    expect(host.ownerDocument.activeElement?.textContent).toBe('Connect a bucket');
    await fill({
        address: ' s3.storage.test ',
        bucket: 'books',
        folder: 'library',
        'access-key': 'KEY',
        secret: 'SECRET',
    });
    await press('Connect');
    expect(host.querySelector('[role="alert"]')?.textContent).toBe('Strangers can read it.');
    expect(input('fl-connect-secret')?.type).toBe('password');
    await press('Connect');
    expect(sent()[1]).toEqual({
        method: 'POST',
        path: 'storage/bucket',
        data: {
            address: 's3.storage.test',
            bucket: 'books',
            folder: 'library',
            region: '',
            access_key: 'KEY',
            secret: 'SECRET',
        },
    });
    expect(said()).toContain('library in the bucket books on s3.storage.test');
    expect(said()).not.toContain('SECRET');
    expect(host.ownerDocument.activeElement?.textContent).toBe('In an S3 bucket');
    expect(current()).toBe('On this server');
    expect(sent()).toHaveLength(2);
    await press('Put new files here: In an S3 bucket');
    expect(sent()[2]?.data).toEqual({ destination: 'bucket' });
});

test('the key of a connected bucket is changed without asking for its address', async () => {
    answers(connected({ destination: 'bucket' }), () => ({
        data: connected({ destination: 'bucket' }),
    }));
    await show();
    await press('Change the key');
    expect(input('fl-connect-address')).toBeNull();
    await fill({ 'access-key': 'NEW', secret: 'OTHER' });
    await press('Change the key');
    expect(sent()[0]?.data).toEqual({
        address: 'https://s3.storage.test',
        bucket: 'books',
        folder: 'library',
        region: 'eu-1',
        access_key: 'NEW',
        secret: 'OTHER',
    });
    expect(mockNotify).toHaveBeenCalledWith('The key is changed.', 'success');
    expect(current()).toBe('In an S3 bucket');
});

test('a bucket with files cannot be disconnected and leads to them', async () => {
    answers(connected({ bucket: { ...bucket, files: 12, bytes: 5_000_000 } }));
    await show();
    expect(button('Disconnect')).toBeUndefined();
    const link = [...host.querySelectorAll('a')].find(
        ({ textContent }) => textContent === '12 files',
    );
    expect(link?.getAttribute('href')).toBe('/manage?tab=files&place=bucket');
    expect(said()).toContain('The bucket can be disconnected when no files are left in it.');
});

test('an empty bucket is disconnected', async () => {
    answers(connected(), () => ({ data: storage() }));
    await show();
    await press('Disconnect');
    expect(sent()).toEqual([{ method: 'DELETE', path: 'storage/bucket' }]);
    expect(button('Connect a bucket')).toBeDefined();
});

test('a Nextcloud is connected on its own page, and the Library gets a folder there', async () => {
    jest.useFakeTimers();
    let refuse = true;
    const waiting = { id: 'c1', state: 'waiting', login_url: 'https://cloud.example.org/login' };
    const granted = { id: 'c1', state: 'connected', server: 'cloud.example.org' };
    mockAnswer = ({ method, path }) => {
        if (path === 'stored-files/summary') return { data: summary };
        if (path === 'sources/connections') return { data: waiting };
        if (path === 'sources/connections/c1') return { data: granted };
        if (path.startsWith('sources/connections/c1/folders'))
            return {
                data: {
                    folder: null,
                    // The Library's folder lies beside that source, so the root can be chosen.
                    blocked: { reason: 'contains_source', label: 'My scans' },
                    folders: [
                        { name: 'Books', folder: 'Books', blocked: null },
                        {
                            name: 'Scans',
                            folder: 'Scans',
                            blocked: { reason: 'is_source', label: 'My scans' },
                        },
                    ],
                    more: false,
                },
            };
        if (method === 'GET') return { data: storage() };
        if (!refuse) return { data: inNextcloud() };
        refuse = false;
        return { status: 409, data: { code: 'bucket_full', message: 'There is no room left.' } };
    };
    await show();
    await press('Connect a Nextcloud');
    expect(host.ownerDocument.activeElement?.textContent).toBe('Connect a Nextcloud');
    await fill({ address: 'cloud.example.org' });
    await press('Connect');
    expect(host.querySelector('a[target="_blank"]')?.getAttribute('href')).toBe(
        'https://cloud.example.org/login',
    );
    await act(async () => jest.advanceTimersByTime(3000));
    await settle();
    expect(said()).toContain('Choose a folder on cloud.example.org');
    // It is not a source: it gets no name, and is not scanned.
    expect(input('fl-source-name')).toBeNull();
    expect(said()).not.toContain('scan it');
    expect(said()).not.toContain('Contains My scans');
    expect(said()).toContain('Already added as My scans.');
    await press('Use this folder');
    expect(host.querySelector('[role="alert"]')?.textContent).toContain('There is no room left.');
    await press('Use this folder');
    expect(sent().at(-1)).toEqual({
        method: 'POST',
        path: 'storage/nextcloud',
        data: { connection: 'c1', folder: '' },
    });
    expect(said()).toContain('Books/Carlina Library on cloud.example.org, as ann');
    expect(host.ownerDocument.activeElement?.textContent).toBe('In a Nextcloud');
    // The connection is used up: nothing gives it up, which would withdraw its password.
    expect(sent().filter(({ method }) => method === 'DELETE')).toEqual([]);
    // One place outside this server at a time.
    expect(button('Connect a bucket')).toBeUndefined();
    expect(said()).toContain('One place at a time.');
    jest.useRealTimers();
});

test('a connected Nextcloud gets a new password and keeps its folder', async () => {
    answers(inNextcloud({ destination: 'nextcloud' }), ({ path }) =>
        path === 'sources/connections'
            ? { data: { id: 'c2', state: 'connected', server: 'cloud.example.org' } }
            : { data: inNextcloud({ destination: 'nextcloud' }) },
    );
    await show();
    expect(current()).toBe('In a Nextcloud');
    await press('Connect again');
    expect(host.ownerDocument.activeElement?.textContent).toBe('Connect the Nextcloud again');
    expect(input('fl-connect-address')?.value).toBe('https://cloud.example.org/');
    await press('Connect');
    expect(sent()[1]).toEqual({
        method: 'POST',
        path: 'storage/nextcloud',
        data: { connection: 'c2' },
    });
    expect(mockNotify).toHaveBeenCalledWith('The Nextcloud is connected.', 'success');
});

test('a Nextcloud with files leads to them, and an empty one is let go', async () => {
    answers(inNextcloud({ nextcloud: { ...nextcloud, files: 3, bytes: 9_000_000 } }));
    await show();
    expect(button('Disconnect')).toBeUndefined();
    const link = [...host.querySelectorAll('a')].find(
        ({ textContent }) => textContent === '3 files',
    );
    expect(link?.getAttribute('href')).toBe('/manage?tab=files&place=nextcloud');
    answers(inNextcloud(), () => ({ data: storage() }));
    await act(async () => root.unmount());
    root = createRoot(host);
    await show();
    await press('Disconnect');
    expect(sent()).toEqual([{ method: 'DELETE', path: 'storage/nextcloud' }]);
    expect(button('Connect a Nextcloud')).toBeDefined();
    expect(mockNotify).toHaveBeenCalledTimes(1);
});

test('somebody is told when the Nextcloud did not take back the app password', async () => {
    answers(inNextcloud(), () => ({ data: storage({ app_password: 'left' }) }));
    await show();
    await press('Disconnect');
    expect(mockNotify).toHaveBeenCalledWith(
        expect.stringMatching(/^cloud\.example\.org did not confirm .* Delete it there/),
        'error',
    );
    expect(mockNotify).toHaveBeenCalledWith('The Nextcloud is disconnected.', 'success');
});

test('without a key in wp-config.php the page says what to add', async () => {
    answers(storage({ connect: { ready: false, reason: 'no_key' } }));
    await show();
    await press('Connect a bucket');
    expect(said()).toContain('CARLINA_LIBRARY_SECRETS_KEY');
    await press('Back');
    expect(host.ownerDocument.activeElement?.textContent).toBe('In an S3 bucket');
});

test('the settings show the same places and lead to where Google Drive is connected', async () => {
    answers(
        storage({
            choices: storage().choices.map((choice) =>
                choice.id === 'google_drive'
                    ? { ...choice, usable: false, why_not: 'Google Drive is not connected.' }
                    : choice,
            ),
        }),
    );
    const connect = jest.fn();
    const changed = jest.fn();
    await act(async () =>
        root.render(
            <SettingsProvider
                settings={{ ...settings, gdrive_enabled: false, can_manage_sources: true }}
            >
                <MemoryRouter initialEntries={['/manage?tab=settings']}>
                    <StorageSettings onConnectDrive={connect} onChanged={changed} />
                </MemoryRouter>
            </SettingsProvider>,
        ),
    );
    await settle();
    expect(current()).toBe('On this server');
    expect(said()).toContain('Google Drive is not connected.');
    await press('Connect Google Drive');
    expect(connect).toHaveBeenCalled();
    expect([...host.querySelectorAll('a')].map((link) => link.getAttribute('href'))).toEqual([
        '/manage?tab=files&storage=1',
        '/manage?tab=sources',
    ]);
});

import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import { readRootDownloads } from '../rootDownloads';
import DownloadSection from '../DownloadSection';
import type { ItemViewFixture } from '../testFixture';

jest.mock('react-router-dom', () => ({
    Link: ({ to, children }: { to: string; children: ReactNode }) => <a href={to}>{children}</a>,
}));
jest.mock('../../../hooks/useAuth', () => ({
    __esModule: true,
    default: () => ({ isLoggedIn: false }),
}));
jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => ({ login_url: '/wp-login.php' }),
}));
jest.mock('../../../hooks/useShareToken', () => ({
    __esModule: true,
    default: () => 'synthetic-root-token',
    withShareTokenFragment: (path: string) => `${path}#share_token=synthetic-root-token`,
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));

const file = (overrides: Record<string, unknown> = {}) => ({
    id: 41,
    version_role: 'main',
    source_type: 'local_file',
    file_type: 'pdf',
    language_code: null,
    url: '/delivery/41?media_cap=synthetic%2Bcap',
    ...overrides,
});
const fixture = (overrides: Partial<ItemViewFixture> = {}): ItemViewFixture => ({
    id: 9,
    title: 'Resource',
    description: '',
    media_type: 'document',
    permalink: '/item/resource',
    is_recommendation: false,
    language_code: 'en',
    assets: [],
    capabilities: { read_content: true },
    ...overrides,
});

it('groups only active root files and preserves effective language, exact URL, deduplication and format ordinals', () => {
    const result = readRootDownloads({
        language_code: 'en',
        assets: [
            file(),
            file({ id: 42 }),
            file({ id: 43, url: '/copy-two' }),
            file({ id: 44, file_type: 'epub', url: '/epub' }),
            file({ id: 45, source_type: 'url', url: 'https://provider.example/book.pdf' }),
        ],
        translations: [
            file({ id: 46, version_role: 'translated_document', language_code: 'fr', url: '/fr' }),
        ],
    });
    expect(result.unavailable).toBe(false);
    expect(
        result.groups.map((group) => [
            group.language,
            group.rows.map((row) => [row.id, row.occurrence, row.formatTotal, row.readerFormat]),
        ]),
    ).toEqual([
        [
            '',
            [
                [41, 1, 2, 'PDF'],
                [43, 2, 2, 'PDF'],
                [44, 1, 1, 'EPUB'],
                [45, 1, 1, ''],
            ],
        ],
        ['fr', [[46, 1, 1, 'PDF']]],
    ]);
    expect(result.groups[0]?.rows[0]?.url).toBe(file().url);
});
it('uses a safe map for language groups and deduplicates separately in each language', () => {
    const result = readRootDownloads({
        assets: [
            file({ language_code: '__proto__' }),
            file({ id: 42, language_code: 'constructor' }),
        ],
    });
    expect(result.groups.map((group) => group.language)).toEqual(['__proto__', 'constructor']);
    expect(result.groups.flatMap((group) => group.rows)).toHaveLength(2);
});
it.each([
    null,
    [],
    { assets: {} },
    { language_code: {} },
    { assets: [file(), file({ id: 0 })] },
    { assets: [file(), file({ id: 42, file_type: {} })] },
    { translations: [file({ version_role: 'translation' })] },
])('holds malformed consumed root data without a partial file list', (value) => {
    expect(readRootDownloads(value)).toEqual({ groups: [], unavailable: true });
});
it('keeps valid files when another active delivery is unavailable and ignores unconsumed aliases and buckets', () => {
    const result = readRootDownloads({
        assets: [
            file(),
            file({ id: 42, url: 'javascript:evil' }),
            file({ id: 43, readiness_status: 'processing' }),
        ],
        versions: [file({ id: 44, url: '/history' })],
        download_url: '/old',
        subtitles: {},
        transcripts: false,
    });
    expect(result.unavailable).toBe(true);
    expect(result.groups.flatMap((group) => group.rows.map((row) => row.id))).toEqual([41]);
    expect(
        readRootDownloads({ versions: [file()], files: [file()], download_url: '/old' }),
    ).toEqual({ groups: [], unavailable: false });
});

let mount: HTMLDivElement;
let root: Root;
let priorAct: boolean | undefined;
const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
beforeEach(() => {
    priorAct = controls.IS_REACT_ACT_ENVIRONMENT;
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
    if (priorAct === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = priorAct;
});
const render = (item: unknown) => act(() => root.render(<DownloadSection item={item} />));

it.each([true, 'yes', [], { downloadable: 'true' }, { downloadable: 1 }])(
    'does not turn a malformed discovery hint into a download or access control: %p',
    (contentSummary) => {
        render({ ...fixture(), content_summary: contentSummary });
        expect(mount.querySelector('#download-section')).toBeNull();
        expect(mount.querySelector('a')).toBeNull();
    },
);

it('renders translated-only downloads and reader paths without a main-download gate', () => {
    render(
        fixture({
            translations: [
                file({
                    id: 51,
                    version_role: 'translated_document',
                    language_code: 'fr',
                    language_label: 'French',
                }),
            ],
        }),
    );
    expect(mount.textContent).toContain('Downloads & Resources');
    expect(mount.textContent).toContain('French');
    expect(mount.querySelector(`a[href="${file().url}"]`)).not.toBeNull();
    expect(
        mount.querySelector('a[href="/reader/51#share_token=synthetic-root-token"]'),
    ).not.toBeNull();
    expect(mount.querySelector('#download-section')).not.toBeNull();
});
it('does not expose filenames, invent a reader ID, or display an empty section', () => {
    render(
        fixture({
            assets: [
                file({ original_filename: '/private/opaque.pdf', variant_label: 'opaque.pdf' }),
            ],
        }),
    );
    expect(mount.textContent).not.toContain('opaque');
    expect(mount.querySelector('a[href*="/reader/41"]')).not.toBeNull();
    render(fixture({ assets: [file({ id: false })] }));
    expect(mount.textContent).toContain('Some files are unavailable.');
    expect(mount.querySelector('a')).toBeNull();
    render(fixture());
    expect(mount.textContent).toBe('');
});
it('withholds all file actions under the current denial even when a discovery hint is true', () => {
    render(
        fixture({
            assets: [file()],
            capabilities: { read_content: false },
            content_summary: { readable: true, watchable: false, downloadable: true },
        }),
    );
    expect(mount.querySelector(`a[href="${file().url}"]`)).toBeNull();
    expect(mount.querySelector('a[href*="/reader/"]')).toBeNull();
    expect(mount.textContent).toContain('Log in to view');
});

it('folds the copies a book page already offers out of the list and keeps the rest one step away', () => {
    const item = fixture({
        assets: [
            file(),
            file({ id: 42, url: '/second' }),
            file({ id: 44, file_type: 'epub', url: '/epub' }),
        ],
    });
    act(() => root.render(<DownloadSection item={item} exclude={new Set([41, 44])} />));
    const details = mount.querySelector('details');
    expect(details).not.toBeNull();
    expect(details?.open).toBe(false);
    expect(details?.querySelector('summary')?.textContent).toContain('Other versions and files');
    expect(details?.querySelector('summary')?.textContent).toContain('1 file');
    expect(mount.querySelector('a[href="/second"]')).not.toBeNull();
    expect(mount.querySelector(`a[href="${file().url}"]`)).toBeNull();
    expect(mount.querySelector('a[href="/epub"]')).toBeNull();
    act(() => root.render(<DownloadSection item={item} exclude={new Set([41, 42, 44])} />));
    expect(mount.textContent).toBe('');
});

it('still says some files are unavailable when every listed copy is already shown', () => {
    const item = fixture({ assets: [file(), file({ id: false })] });
    act(() => root.render(<DownloadSection item={item} exclude={new Set([41])} />));
    expect(mount.textContent).toContain('Some files are unavailable.');
});

it('offers a recording of several files for listening only, with its length', () => {
    const recording = (id: number, files: number) =>
        file({
            id,
            file_type: 'mp3',
            url: `/delivery/${id}`,
            recording: { files, duration: 43470 },
        });
    render(fixture({ assets: [recording(51, 45), recording(52, 1)] }));
    const links = [...mount.querySelectorAll('a')].map((link) => link.getAttribute('href'));
    expect(links).toEqual([
        '/listen/51#share_token=synthetic-root-token',
        '/listen/52#share_token=synthetic-root-token',
        '/delivery/52',
    ]);
    expect(mount.textContent).toContain('MP3 · 12 h 5 min · 45 files');
    expect(mount.textContent).not.toContain('1 file');
});

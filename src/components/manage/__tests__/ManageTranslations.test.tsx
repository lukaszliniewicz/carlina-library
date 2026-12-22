import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { MemoryRouter } from 'react-router-dom';
import Manage from '../../Manage';
import type { FreeLibrarySettings } from '../../../types';
import { FIXTURE_PEOPLE, createReviewFixture } from '../translations/reviewTestFixture';

let mockSettings: FreeLibrarySettings;
const mockConfirm = jest.fn<(options: unknown) => Promise<boolean>>().mockResolvedValue(true);
const mockFixture = createReviewFixture();
const mockPeople = FIXTURE_PEOPLE;
// The Translations tab reads the Library's provider; here it answers from the fixture.
jest.mock('../../../utils/libraryRestTransport', () => ({
    libraryRestTransport: async (options: { path: string; method?: string; data?: unknown }) => {
        const answer = mockFixture.handle({
            method: options.method ?? 'GET',
            path: options.path,
            body: options.data,
            userId: mockSettings.is_editor_or_admin ? mockPeople.staff.id : mockPeople.reviewer.id,
        });
        return {
            ok: answer.status < 400,
            status: answer.status,
            data: answer.data,
            headers: { get: () => null },
        };
    },
}));
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ confirm: mockConfirm }),
}));
jest.mock('../ModerationQueue', () => ({
    __esModule: true,
    default: () => <p>Moderation panel</p>,
}));
jest.mock('../SourcesManager', () => ({
    __esModule: true,
    default: () => <p>Sources panel</p>,
}));
jest.mock('../TypeManager', () => ({
    __esModule: true,
    default: () => <p>Type panel</p>,
}));
jest.mock('../CategoryManager', () => ({
    __esModule: true,
    default: () => <p>Category panel</p>,
}));
jest.mock('../CollectionManager', () => ({
    __esModule: true,
    default: () => <p>Collection panel</p>,
}));
jest.mock('../AuthorManager', () => ({
    __esModule: true,
    default: () => <p>Author panel</p>,
}));
jest.mock('../QuickFiltersManager', () => ({
    __esModule: true,
    default: () => <p>Quick Filters panel</p>,
}));
jest.mock('../LibrarySettings', () => ({
    __esModule: true,
    default: () => <p>Settings panel</p>,
}));

const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
const originalAct = controls.IS_REACT_ACT_ENVIRONMENT;
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;

const translationReview = (access: boolean) => ({
    access,
    rest_base: 'free-library/v1/translation-review',
    user_id: 9,
    today: '2026-12-12',
    time_zone: 'Europe/Warsaw',
});

const settings = (patch: Partial<FreeLibrarySettings> = {}): FreeLibrarySettings => ({
    rest_url: 'https://library.example/wp-json/free-library/v1/',
    rest_nonce: 'synthetic-nonce',
    pdfjs_wasm_url: '',
    is_logged_in: true,
    user_id: 9,
    access_visibility: 'public',
    library_page_url: '/library/',
    login_url: '',
    gdrive_only_uploads: '',
    gdrive_enabled: false,
    youtube_enabled: false,
    video_stream_provider: 'original_file',
    video_archive_provider: 'local',
    ...patch,
});

const tabLabels = () =>
    [...host.querySelectorAll('nav[aria-label="Tabs"] button')].map((button) =>
        button.textContent?.trim(),
    );
const tabStripHidden = () =>
    host.querySelector('nav[aria-label="Tabs"]')?.parentElement?.hidden ?? true;
const heading = (level: 'h1' | 'h2') => host.querySelector(level)?.textContent;

const mount = async (entry: string) => {
    await act(async () => {
        root.render(
            <MemoryRouter initialEntries={[entry]}>
                <Manage />
            </MemoryRouter>,
        );
    });
    // The Translations panel is lazy, then reads its summary: let both settle inside act.
    for (let round = 0; round < 5; round++)
        await act(async () => {
            await new Promise((resolve) => setTimeout(resolve, 0));
        });
};

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    if (!('ResizeObserver' in globalThis))
        Object.defineProperty(globalThis, 'ResizeObserver', {
            configurable: true,
            value: class {
                observe() {}
                disconnect() {}
            },
        });
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
    mockSettings = settings();
});

afterEach(async () => {
    await act(async () => {
        root.unmount();
    });
    host.remove();
    if (originalAct === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = originalAct;
});

test('a review holder who is not an editor sees one Translations screen', async () => {
    mockSettings = settings({
        is_editor_or_admin: false,
        can_manage_settings: false,
        translation_review: translationReview(true),
    });
    await mount('/manage');
    // Named for what it is, with no strip holding a single tab.
    expect(heading('h1')).toBe('Translations');
    expect(host.textContent).not.toContain('Library Management');
    expect(tabLabels()).toEqual(['Translations']);
    expect(tabStripHidden()).toBe(true);
    expect(heading('h2')).toBe('Everything in Polish');
    expect(host.textContent).not.toContain('Moderation panel');
    expect(host.querySelector('[role="alert"]')).toBeNull();
});

test('a review holder cannot reach another tab by its address', async () => {
    mockSettings = settings({
        is_editor_or_admin: false,
        can_manage_settings: false,
        translation_review: translationReview(true),
    });
    await mount('/manage?tab=moderation');
    expect(tabLabels()).toEqual(['Translations']);
    expect(heading('h1')).toBe('Translations');
    expect(heading('h2')).toBe('Everything in Polish');
    expect(host.textContent).not.toContain('Moderation panel');
});

test('a person with no review access and no editor role is refused as before', async () => {
    mockSettings = settings({
        is_editor_or_admin: false,
        can_manage_settings: false,
        translation_review: translationReview(false),
    });
    await mount('/manage?tab=translations');
    expect(tabLabels()).toEqual([]);
    expect(heading('h1')).toBeUndefined();
    expect(host.querySelector('[role="alert"]')?.textContent).toContain(
        'You do not have permission to manage this Library.',
    );
});

test('a person who only looks after sources sees that screen and no other', async () => {
    mockSettings = settings({
        is_editor_or_admin: false,
        can_manage_settings: false,
        can_manage_sources: true,
        translation_review: translationReview(false),
    });
    await mount('/manage?tab=moderation');
    expect(tabLabels()).toEqual(['Sources']);
    expect(heading('h1')).toBe('Sources');
    expect(host.textContent).toContain('Sources panel');
    expect(host.textContent).not.toContain('Moderation panel');
});

test('sources and translations without any other right are two tabs', async () => {
    mockSettings = settings({
        is_editor_or_admin: false,
        can_manage_settings: false,
        can_manage_sources: true,
        translation_review: translationReview(true),
    });
    await mount('/manage?tab=translations');
    expect(tabLabels()).toEqual(['Sources', 'Translations']);
    expect(heading('h1')).toBe('Library Management');
    expect(heading('h2')).toBe('Everything in Polish');
});

test('staff with review access see every tab, Translations included', async () => {
    mockSettings = settings({
        is_editor_or_admin: true,
        can_manage_settings: false,
        translation_review: translationReview(true),
    });
    await mount('/manage?tab=translations');
    expect(tabLabels()).toContain('Moderation');
    expect(tabLabels()).toContain('Translations');
    expect(tabStripHidden()).toBe(false);
    expect(heading('h1')).toBe('Library Management');
    expect(heading('h2')).toBe('Everything in Polish');
    expect(host.textContent).toContain('As staff, you can do everything an editor can.');
});

test('changing tab with unsaved corrections asks first', async () => {
    mockSettings = settings({
        is_editor_or_admin: true,
        can_manage_settings: false,
        translation_review: translationReview(true),
    });
    if (!('ResizeObserver' in globalThis))
        Object.defineProperty(globalThis, 'ResizeObserver', {
            configurable: true,
            value: class {
                observe() {}
                disconnect() {}
            },
        });
    await mount('/manage?tab=translations&language=pl&ref=item.12');
    const title = host.querySelector<HTMLTextAreaElement>(
        '.iarf-review-passage__target textarea.iarf-review-field',
    )!;
    await act(async () => {
        title.value = 'Mój tytuł';
        title.dispatchEvent(new Event('input', { bubbles: true }));
    });
    const moderation = [
        ...host.querySelectorAll<HTMLButtonElement>('nav[aria-label="Tabs"] button'),
    ].find((button) => button.textContent?.includes('Moderation'))!;
    mockConfirm.mockResolvedValueOnce(false);
    await act(async () => {
        moderation.click();
    });
    expect(mockConfirm).toHaveBeenCalledWith(
        expect.objectContaining({ message: 'Leave without saving your changes?' }),
    );
    expect(host.textContent).not.toContain('Moderation panel');
    await act(async () => {
        moderation.click();
    });
    for (let round = 0; round < 3; round++)
        await act(async () => {
            await new Promise((resolve) => setTimeout(resolve, 0));
        });
    expect(host.textContent).toContain('Moderation panel');
});

test('Back from the translations tab asks once only when corrections are unsaved', async () => {
    mockSettings = settings({
        is_editor_or_admin: true,
        can_manage_settings: false,
        translation_review: translationReview(true),
    });
    await mount('/manage?tab=translations&language=pl&ref=item.12');
    window.history.replaceState({ idx: 1 }, '', '/manage?tab=translations');
    mockConfirm.mockClear();

    // Nothing edited: a Back move is not guarded.
    await act(async () => {
        window.history.pushState(
            { idx: 2 },
            '',
            '/manage?tab=translations&language=pl&ref=item.12',
        );
        window.dispatchEvent(new PopStateEvent('popstate', { state: { idx: 2 } }));
    });
    expect(mockConfirm).not.toHaveBeenCalled();

    const title = host.querySelector<HTMLTextAreaElement>(
        '.iarf-review-passage__target textarea.iarf-review-field',
    )!;
    await act(async () => {
        title.value = 'Mój tytuł';
        title.dispatchEvent(new Event('input', { bubbles: true }));
    });
    mockConfirm.mockResolvedValueOnce(false);
    await act(async () => {
        window.history.pushState(
            { idx: 3 },
            '',
            '/manage?tab=translations&language=pl&ref=item.12',
        );
        window.dispatchEvent(new PopStateEvent('popstate', { state: { idx: 3 } }));
    });
    expect(mockConfirm).toHaveBeenCalledTimes(1);
    expect(mockConfirm).toHaveBeenCalledWith(
        expect.objectContaining({ message: 'Leave without saving your changes?' }),
    );
});

test('staff without review access get no Translations tab', async () => {
    mockSettings = settings({
        is_editor_or_admin: true,
        can_manage_settings: false,
        translation_review: translationReview(false),
    });
    await mount('/manage?tab=translations');
    expect(tabLabels()).not.toContain('Translations');
    expect(host.textContent).toContain('Moderation panel');
});

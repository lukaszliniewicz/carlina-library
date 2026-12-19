import { act, type AnchorHTMLAttributes, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import VideoPlayer from '../VideoPlayer';
import ItemSidebarActions from '../ItemSidebarActions';
import ItemCardActions from '../../ItemCardActions';
import DownloadSection from '../DownloadSection';
import Curriculum from '../CourseCurriculum';
import { readItemStructure } from '../itemStructure';
import ItemResourceList from '../ItemResourceList';
import { readItemResources } from '../itemResources';
import type { ItemViewFixture } from '../testFixture';

type Controls = typeof globalThis & {
    IS_REACT_ACT_ENVIRONMENT?: boolean;
    freeLibraryContextLoggedIn?: boolean;
};
const controls = globalThis as Controls;
const CourseCurriculum = ({ item }: { item: unknown }) => (
    <Curriculum model={readItemStructure(item)} />
);

jest.mock('../../../hooks/useAuth', () => ({
    __esModule: true,
    default: () => ({
        isLoggedIn: (globalThis as Controls).freeLibraryContextLoggedIn === true,
        userId: (globalThis as Controls).freeLibraryContextLoggedIn ? 5 : 0,
    }),
}));
jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => ({
        access_visibility: 'public',
        library_page_url: 'https://library.example/library/',
        login_url: '/wp-login.php',
        rest_url: 'http://localhost/api/',
        is_logged_in: false,
        user_id: 0,
        rest_nonce: 'synthetic',
        features: {},
    }),
}));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: jest.fn(), confirm: jest.fn() }),
}));
jest.mock('../../../hooks/useShareToken', () => ({
    __esModule: true,
    default: () => 'synthetic-parent-token',
    withShareTokenFragment: (path: string) => `${path}#share_token=synthetic-parent-token`,
}));
jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn(async () => []) }));
jest.mock('react-router-dom', () => ({
    Link: ({
        to,
        children,
        ...props
    }: { to: string; children?: ReactNode } & AnchorHTMLAttributes<HTMLAnchorElement>) => (
        <a href={to} {...props}>
            {children}
        </a>
    ),
    useNavigate: () => jest.fn(),
    useLocation: () => ({ pathname: '/', search: '', state: null }),
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../../modals/ShareModal', () => ({ __esModule: true, default: () => null }));
const pdf = {
    id: 41,
    version_role: 'main',
    source_type: 'local_file',
    source_value: '',
    file_type: 'pdf',
    url: '/synthetic-pdf/41?media_cap=synthetic',
    is_primary: true,
};
const video = {
    ...pdf,
    id: 42,
    file_type: 'mp4',
    url: '/synthetic-video/42?media_cap=synthetic',
    playback_compatible: true,
    is_encrypted: false,
};
const fixture = (overrides: Partial<ItemViewFixture> = {}): ItemViewFixture => ({
    id: 9,
    title: 'Shared item',
    description: '',
    media_type: 'video',
    permalink: 'https://library.example/library/item/shared/',
    visibility: 'private',
    access_level: 'members_only',
    is_recommendation: false,
    assets: [pdf, video],
    capabilities: { read_content: true },
    content_summary: { readable: true, watchable: true, downloadable: true },
    ...overrides,
});
let mount: HTMLDivElement;
let root: Root;
let priorAct: boolean | undefined;
let location: string;
let priorSettings: typeof window.freeLibrarySettings;
beforeEach(() => {
    priorAct = controls.IS_REACT_ACT_ENVIRONMENT;
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    controls.freeLibraryContextLoggedIn = false;
    priorSettings = window.freeLibrarySettings;
    Object.assign(window, {
        freeLibrarySettings: {
            ...priorSettings,
            rest_url: 'http://localhost/api/',
            is_logged_in: false,
            user_id: 0,
            rest_nonce: 'synthetic',
        },
    });
    location = window.location.href;
    window.history.replaceState(
        null,
        '',
        '/library/item/shared#share_token=synthetic-parent-token',
    );
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
    window.history.replaceState(null, '', location);
    if (priorAct === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
    else controls.IS_REACT_ACT_ENVIRONMENT = priorAct;
    delete controls.freeLibraryContextLoggedIn;
    window.freeLibrarySettings = priorSettings;
});
const render = async (view: ReactNode) => {
    await act(async () => {
        root.render(view);
    });
};
const views = [
    ['player', (item: ItemViewFixture) => <VideoPlayer item={item} />],
    ['sidebar', (item: ItemViewFixture) => <ItemSidebarActions item={item} />],
    ['card', (item: ItemViewFixture) => <ItemCardActions item={item} />],
    ['downloads', (item: ItemViewFixture) => <DownloadSection item={item} />],
] as const;
for (const [name, view] of views) {
    it(`${name} presents an anonymous private member-only share using the server decision`, async () => {
        await render(view(fixture()));
        const selector =
            name === 'player'
                ? `video[src="${video.url}"]`
                : name === 'card'
                  ? 'a[href*="/reader/41"]'
                  : `a[href="${pdf.url}"]`;
        expect(mount.querySelector(selector)).not.toBeNull();
        expect(mount.textContent).not.toContain('Log in to');
    });
    it.each([false, true])(
        `${name} does not turn a token, media hint or signed-in state into access (logged in=%s)`,
        async (loggedIn) => {
            controls.freeLibraryContextLoggedIn = loggedIn;
            for (const capabilities of [{ read_content: false }, {}]) {
                await render(view(fixture({ capabilities })));
                expect(mount.querySelector('video')).toBeNull();
                expect(mount.querySelector(`a[href="${pdf.url}"]`)).toBeNull();
                expect(mount.querySelector('a[href*="/reader/41"]')).toBeNull();
                const loggedInText = loggedIn ? mount.textContent : '';
                expect(loggedInText).not.toContain('Log in to');
                const loginDestinations = Array.from(mount.querySelectorAll<HTMLAnchorElement>('a'))
                    .filter((link) => link.href.includes('wp-login.php'))
                    .map((link) => new URL(link.href).searchParams.get('redirect_to') || '');
                expect(loginDestinations.join('')).not.toContain('synthetic-parent-token');
            }
        },
    );
    it(`${name} responds to a new denied read of the same item`, async () => {
        await render(view(fixture()));
        await render(view(fixture({ capabilities: { read_content: false }, assets: [] })));
        expect(mount.querySelector('video')).toBeNull();
        expect(mount.querySelector(`a[href="${pdf.url}"]`)).toBeNull();
        expect(mount.querySelector('a[href*="/reader/41"]')).toBeNull();
    });
}
it.each([
    ['card', ItemCardActions],
    ['sidebar', ItemSidebarActions],
] as const)(
    '%s holds malformed summary hints instead of coercing a login action',
    async (_name, View) => {
        const value = {
            ...fixture({ assets: [], capabilities: { read_content: false } }),
            content_summary: { readable: false, watchable: 'false', downloadable: false },
        };
        await render(<View item={value} />);
        expect(mount.textContent).toContain('Some item actions are unavailable.');
        expect(mount.querySelector('a')).toBeNull();
    },
);

it('retains an independently readable descendant below a denied parent outline', async () => {
    const child = fixture({
        id: 2,
        title: 'Denied unit',
        assets: [pdf],
        capabilities: { read_content: false },
        structure: [
            fixture({
                id: 3,
                title: 'Permitted meeting',
                assets: [{ ...pdf, id: 55, url: '/independent-child/55' }],
            }),
        ],
    });
    await render(
        <CourseCurriculum
            item={fixture({ capabilities: { read_content: false }, structure: [child] })}
        />,
    );
    const opener = mount.querySelector('button');
    if (!opener) throw new Error('Missing outline button.');
    await act(async () => {
        opener.click();
    });
    expect(mount.textContent).toContain('Denied unit');
    expect(mount.textContent).toContain('Permitted meeting');
    expect(mount.querySelector(`a[href="${pdf.url}"]`)).toBeNull();
    expect(mount.querySelector('a[href*="/reader/41"]')).toBeNull();
    expect(mount.querySelector('a[href="/independent-child/55"]')).not.toBeNull();
    await render(
        <CourseCurriculum
            item={fixture({
                structure: [
                    {
                        ...child,
                        structure: [
                            fixture({
                                id: 3,
                                title: 'Permitted meeting',
                                capabilities: { read_content: false },
                            }),
                        ],
                    },
                ],
            })}
        />,
    );
    expect(mount.querySelector('a[href="/independent-child/55"]')).toBeNull();
});
it('checks each resource independently rather than inheriting the surrounding share', async () => {
    await render(
        <ItemResourceList
            model={readItemResources([fixture({ capabilities: { read_content: false } })])}
        />,
    );
    expect(mount.querySelector(`a[href="${pdf.url}"]`)).toBeNull();
    expect(mount.querySelector('a[href*="/reader/41"]')).toBeNull();
    await render(<ItemResourceList model={readItemResources([fixture()])} />);
    expect(mount.querySelector(`a[href="${pdf.url}"]`)).not.toBeNull();
});

for (const [name, Component] of [
    ['sidebar', ItemSidebarActions],
    ['card', ItemCardActions],
] as const) {
    it(`${name} expires a live reader choice across response and account changes without reopening it`, async () => {
        const item = fixture({
            assets: [pdf, { ...pdf, id: 43, file_type: 'epub', url: '/synthetic-epub/43' }],
        });
        await render(<Component item={item} />);
        const opener = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent?.trim() === 'Read',
        );
        if (!opener) throw new Error('Missing reader choice button.');
        await act(async () => {
            opener.click();
        });
        const dialog = () =>
            Array.from(document.body.children)
                .map((node) => node.shadowRoot?.querySelector('[role="dialog"]'))
                .find(Boolean);
        expect(dialog()).toBeTruthy();
        expect(dialog()?.querySelector('a[href*="/reader/41"]')).not.toBeNull();
        await render(<Component item={{ ...item, capabilities: { read_content: false } }} />);
        expect(dialog()).toBeUndefined();
        const restored = { ...item, capabilities: { read_content: true } };
        await render(<Component item={restored} />);
        expect(dialog()).toBeUndefined();
        const freshOpener = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent?.trim() === 'Read',
        );
        if (!freshOpener) throw new Error('Missing restored reader choice button.');
        await act(async () => freshOpener.click());
        expect(dialog()).toBeTruthy();
        controls.freeLibraryContextLoggedIn = true;
        await render(<Component item={restored} />);
        expect(dialog()).toBeUndefined();
        controls.freeLibraryContextLoggedIn = false;
        await render(<Component item={restored} />);
        expect(dialog()).toBeUndefined();
    });
}

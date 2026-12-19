import { act, type AnchorHTMLAttributes, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import ItemSidebarActions from '../ItemSidebarActions';
import ItemCardActions from '../../ItemCardActions';
import type { ItemViewFixture } from '../testFixture';

jest.mock('../../../hooks/useAuth', () => ({
    __esModule: true,
    default: () => ({ isLoggedIn: false, userId: 0 }),
}));
jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => ({
        library_page_url: 'https://library.example/library/',
        is_editor_or_admin: false,
    }),
}));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: jest.fn(), confirm: jest.fn() }),
}));
jest.mock('../../../hooks/useShareToken', () => ({
    __esModule: true,
    default: () => '',
    withShareTokenFragment: (path: string) => path,
}));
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
jest.mock('../../reader/ReaderFormatChooser', () => ({ __esModule: true, default: () => null }));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
let root: Root;
let mount: HTMLDivElement;
const primary: NonNullable<ItemViewFixture['versions']>[number] = {
    id: 42,
    file_type: 'url',
    source_type: 'url',
    version_role: 'main',
    readiness_status: 'ready',
    is_primary: true,
    url: 'https://provider.example/course',
};
const fixture = (overrides: Partial<ItemViewFixture> = {}): ItemViewFixture => ({
    id: 7,
    title: 'External course',
    description: '',
    media_type: 'document',
    permalink: 'https://library.example/library/item/course/',
    visibility: 'public',
    access_level: 'public',
    capabilities: { read_content: true },
    is_recommendation: true,
    terms: { type: [{ slug: 'course' }] },
    assets: [primary],
    ...overrides,
});

beforeEach(() => {
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
});

for (const [name, Component] of [
    ['sidebar', ItemSidebarActions],
    ['card', ItemCardActions],
] as const) {
    describe(`${name} recommendation handoff`, () => {
        it('links to the primary resource instead of the first resource and identifies the external handoff', () => {
            act(() =>
                root.render(
                    <Component
                        item={fixture({
                            assets: [
                                {
                                    ...primary,
                                    id: 41,
                                    is_primary: false,
                                    url: 'https://provider.example/alternate',
                                },
                                primary,
                            ],
                        })}
                    />,
                ),
            );
            const link = Array.from(mount.querySelectorAll('a')).find((anchor) =>
                anchor.textContent?.includes('Continue to provider'),
            );
            expect(link?.href).toBe(primary.url);
            expect(link?.target).toBe('_blank');
            expect(link?.rel).toContain('noopener');
            expect(link?.rel).toContain('noreferrer');
            expect(mount.textContent).not.toContain('Download File');
        });

        it('does not bypass Library content access even if a restricted response incorrectly contains versions', () => {
            act(() =>
                root.render(
                    <Component
                        item={fixture({
                            access_level: 'members_only',
                            capabilities: { read_content: false },
                        })}
                    />,
                ),
            );
            expect(mount.querySelector(`a[href="${primary.url}"]`)).toBeNull();
        });

        it('does not fall back to raw source locators after URL redaction', () => {
            act(() =>
                root.render(
                    <Component
                        item={fixture({
                            assets: [{ ...primary, url: '', source_value: primary.url }],
                        })}
                    />,
                ),
            );
            expect(mount.textContent).not.toContain('Continue to provider');
        });

        it('does not choose between two primary main resources', () => {
            act(() =>
                root.render(
                    <Component item={fixture({ assets: [primary, { ...primary, id: 43 }] })} />,
                ),
            );
            expect(mount.textContent).not.toContain('Continue to provider');
        });

        it('keeps the ordinary recommendation label for non-course resources', () => {
            act(() =>
                root.render(<Component item={fixture({ terms: { type: [{ slug: 'book' }] } })} />),
            );
            expect(mount.querySelector(`a[href="${primary.url}"]`)?.textContent).toContain(
                'View Resource',
            );
        });

        it('uses the course handoff label only for courses', () => {
            act(() =>
                root.render(
                    <Component
                        item={{
                            ...fixture({ terms: { type: [{ slug: 'book' }] } }),
                            recommendation_kind: 'editorial',
                            recommendation: { kind: 'editorial', provider_name: 'Curator' },
                        }}
                    />,
                ),
            );
            const link = Array.from(mount.querySelectorAll('a')).find((anchor) =>
                anchor.href.includes('provider.example'),
            );
            expect(link?.textContent).toContain('View Resource');
            expect(mount.textContent).not.toContain('Continue to provider');
        });
    });
}

it('explains the provider-controlled registration and pricing rules on the About-page sidebar', () => {
    act(() => root.render(<ItemSidebarActions item={fixture()} />));
    expect(mount.textContent).toContain('provider.example');
    expect(mount.textContent).toContain('This course is hosted externally.');
    expect(mount.textContent).toContain('registration and pricing rules apply.');
});

it('gives an editorial recommendation that is not a course neutral external wording', () => {
    act(() =>
        root.render(
            <ItemSidebarActions
                item={{
                    ...fixture({
                        title: 'Recommended book',
                        terms: { type: [{ slug: 'book' }] },
                    }),
                    recommendation_kind: 'editorial',
                    recommendation: { kind: 'editorial', provider_name: 'Curator' },
                }}
            />,
        ),
    );
    expect(mount.textContent).toContain('This resource is hosted externally.');
    expect(mount.textContent).not.toContain('This course is hosted externally.');
    expect(mount.textContent).not.toContain('Continue to provider');
});

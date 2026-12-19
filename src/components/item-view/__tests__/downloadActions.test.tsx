import { act, type AnchorHTMLAttributes, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import ItemSidebarActions from '../ItemSidebarActions';
import DownloadSection from '../DownloadSection';
import type { ItemViewFixture } from '../testFixture';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing downloadActions fixture value.');
    return value;
}

jest.mock('../../../hooks/useAuth', () => ({
    __esModule: true,
    default: () => {
        const loggedIn =
            (globalThis as typeof globalThis & { freeLibraryTestLoggedIn?: boolean })
                .freeLibraryTestLoggedIn !== false;
        return { isLoggedIn: loggedIn, userId: loggedIn ? 5 : 0 };
    },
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

const pdfAsset = {
    version_role: 'main',
    id: 101,
    file_type: 'application/pdf',
    source_type: 'local_file',
    url: 'https://files.example/two-format-book.pdf',
    original_filename: 'two-format-book.pdf',
    variant_label: 'PDF',
    is_primary: true,
};
const epubAsset = {
    version_role: 'main',
    id: 102,
    file_type: 'application/epub+zip',
    source_type: 'local_file',
    url: 'https://files.example/two-format-book.epub',
    original_filename: 'two-format-book.epub',
    variant_label: 'EPUB',
};

const fixture = (overrides: Partial<ItemViewFixture> = {}): ItemViewFixture => ({
    id: 9,
    title: 'Two-format book',
    description: '',
    media_type: 'document',
    permalink: 'https://library.example/library/item/two-format-book/',
    visibility: 'public',
    access_level: 'public',
    capabilities: { read_content: true },
    is_recommendation: false,
    assets: [pdfAsset, epubAsset],
    ...overrides,
});

const downloadLinks = () =>
    Array.from(mount.querySelectorAll('a')).filter(
        (anchor) =>
            anchor.textContent?.includes('Download') && !anchor.textContent?.includes('Log in'),
    );

beforeEach(() => {
    (
        globalThis as typeof globalThis & { freeLibraryTestLoggedIn?: boolean }
    ).freeLibraryTestLoggedIn = true;
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});

afterEach(() => {
    act(() => root.unmount());
    mount.remove();
    (
        globalThis as typeof globalThis & { freeLibraryTestLoggedIn?: boolean }
    ).freeLibraryTestLoggedIn = true;
});

describe('sidebar download group', () => {
    it('renders one labelled Download group with explicit EPUB/PDF links and a single Read action', () => {
        act(() => root.render(<ItemSidebarActions item={fixture()} />));

        const groups = mount.querySelectorAll('[role="group"][aria-label="Download"]');
        expect(groups).toHaveLength(1);
        expect(downloadLinks().map((link) => link.textContent)).toEqual([
            'Download PDF',
            'Download EPUB',
        ]);
        expect(mount.textContent).not.toContain('Download File');

        const readButtons = Array.from(mount.querySelectorAll('button')).filter(
            (button) => button.textContent === 'Read',
        );
        expect(readButtons).toHaveLength(1);
    });

    it('keeps the direct default-format Read link when only one format exists', () => {
        act(() => root.render(<ItemSidebarActions item={fixture({ assets: [pdfAsset] })} />));

        const readLink = Array.from(mount.querySelectorAll('a')).find(
            (anchor) => anchor.textContent === 'Read',
        );
        expect(readLink?.getAttribute('href')).toBe('/reader/101');
        expect(downloadLinks().map((link) => link.textContent)).toEqual(['Download PDF']);
    });

    it('collapses exact-duplicate URLs instead of rendering duplicate labels', () => {
        act(() =>
            root.render(
                <ItemSidebarActions
                    item={fixture({ assets: [pdfAsset, epubAsset, { ...epubAsset, id: 103 }] })}
                />,
            ),
        );

        expect(downloadLinks().map((link) => link.textContent)).toEqual([
            'Download PDF',
            'Download EPUB',
        ]);
    });

    it('numbers multiple distinct URLs that share one format', () => {
        const secondPdf = {
            ...pdfAsset,
            id: 104,
            url: 'https://files.example/two-format-book-print.pdf',
        };
        act(() =>
            root.render(
                <ItemSidebarActions item={fixture({ assets: [pdfAsset, secondPdf, epubAsset] })} />,
            ),
        );

        const labels = downloadLinks().map((link) => link.textContent);
        expect(labels).toHaveLength(3);
        expect(new Set(labels).size).toBe(3);
        expect(labels[0]).toContain('PDF');
        expect(labels[1]).toContain('PDF');
        expect(labels[2]).toBe('Download EPUB');
    });

    it('never surfaces technical role names and never duplicates the format in labels', () => {
        const rolePdf = {
            ...pdfAsset,
            id: 106,
            url: 'https://files.example/role-book.pdf',
            variant_label: 'main',
            original_filename: 'role-book.pdf',
        };
        const repeatEpub = {
            ...epubAsset,
            id: 107,
            url: 'https://files.example/repeat-book.epub',
            variant_label: 'EPUB',
            original_filename: 'repeat-book.epub',
        };
        act(() =>
            root.render(<ItemSidebarActions item={fixture({ assets: [rolePdf, repeatEpub] })} />),
        );

        const links = downloadLinks();
        expect(links.map((link) => link.textContent)).toEqual(['Download PDF', 'Download EPUB']);
        expect(mount.textContent).not.toContain('main');
        const labelled = Array.from(mount.querySelectorAll('a')).filter((anchor) =>
            (anchor.getAttribute('aria-label') || '').startsWith('Download'),
        );
        expect(labelled.map((anchor) => anchor.getAttribute('aria-label'))).toEqual([
            'Download PDF',
            'Download EPUB',
        ]);
    });

    it('keeps a meaningful custom variant as secondary text without changing the canonical button', () => {
        const customPdf = {
            ...pdfAsset,
            id: 108,
            url: 'https://files.example/large-print.pdf',
            variant_label: 'Large print edition',
        };
        act(() => root.render(<ItemSidebarActions item={fixture({ assets: [customPdf] })} />));

        const links = downloadLinks();
        expect(links.map((link) => link.textContent)).toEqual(['Download PDF']);
        expect(required(links[0]).getAttribute('aria-label')).toBe(
            'Download PDF - Large print edition',
        );
        const caption = mount.querySelector('.fl-download-caption');
        expect(caption?.textContent).toBe('Large print edition');
    });

    it('numbers repeated formats without exposing filenames', () => {
        const printPdf = {
            ...pdfAsset,
            id: 109,
            url: 'https://files.example/two-format-book-print.pdf',
            variant_label: 'main',
            original_filename: 'two-format-book-print.pdf',
        };
        act(() =>
            root.render(<ItemSidebarActions item={fixture({ assets: [pdfAsset, printPdf] })} />),
        );

        const links = downloadLinks();
        expect(links.map((link) => link.textContent)).toEqual([
            'Download PDF (1)',
            'Download PDF (2)',
        ]);
        const captions = Array.from(mount.querySelectorAll('.fl-download-caption')).map(
            (node) => node.textContent,
        );
        expect(captions).toEqual([]);
        expect(mount.textContent).not.toContain('two-format-book.pdf');
        expect(mount.textContent).not.toContain('two-format-book-print.pdf');
    });

    it('renders no visible caption for plain single-format files', () => {
        act(() => root.render(<ItemSidebarActions item={fixture()} />));

        expect(downloadLinks().map((link) => link.textContent)).toEqual([
            'Download PDF',
            'Download EPUB',
        ]);
        expect(mount.querySelector('.fl-download-caption')).toBeNull();
    });

    it('keeps restricted downloads behind login without enumerating per-file links', () => {
        (
            globalThis as typeof globalThis & { freeLibraryTestLoggedIn?: boolean }
        ).freeLibraryTestLoggedIn = false;
        act(() =>
            root.render(
                <ItemSidebarActions
                    item={fixture({
                        access_level: 'members_only',
                        capabilities: { read_content: false },
                    })}
                />,
            ),
        );

        expect(downloadLinks()).toHaveLength(0);
        expect(mount.textContent).toContain('Log in to Download');
        expect(mount.textContent).not.toContain('Download PDF');
    });
});

describe('download section rows', () => {
    it('labels each row download with its format and keeps external Visit links generic', () => {
        const item = fixture();
        act(() =>
            root.render(
                <DownloadSection
                    item={{
                        ...item,
                        assets: [
                            pdfAsset,
                            epubAsset,
                            {
                                id: 105,
                                version_role: 'main',
                                file_type: 'url',
                                source_type: 'url',
                                url: 'https://provider.example/extra',
                            },
                        ],
                    }}
                />,
            ),
        );

        const labels = downloadLinks().map((link) => link.textContent);
        const visitLinks = Array.from(mount.querySelectorAll('a')).filter(
            (anchor) => anchor.textContent === 'Visit',
        );
        expect(labels).toEqual(['Download PDF', 'Download EPUB']);
        expect(visitLinks).toHaveLength(1);
        expect(mount.querySelectorAll('a[aria-label*="Download PDF"]').length).toBeGreaterThan(0);
        expect(mount.querySelectorAll('a[aria-label*="Download EPUB"]').length).toBeGreaterThan(0);
    });

    it('uses the format for a single copy without exposing its filename', () => {
        const item = fixture();
        act(() =>
            root.render(
                <DownloadSection
                    item={{
                        ...item,
                        assets: [
                            {
                                ...pdfAsset,
                                id: 109,
                                variant_label: 'main',
                                original_filename: 'role-book.pdf',
                            },
                        ],
                    }}
                />,
            ),
        );

        expect(mount.querySelector('h5')?.textContent).toBe('PDF');
        expect(mount.textContent).not.toContain('role-book.pdf');
        expect(mount.textContent).not.toContain('main');
        const link = required(downloadLinks()[0]);
        expect(link.textContent).toBe('Download PDF');
        expect(link.getAttribute('aria-label')).toBe('Download PDF');
    });

    it('falls back to the format instead of a bare internal filename', () => {
        const item = fixture();
        act(() =>
            root.render(
                <DownloadSection
                    item={{
                        ...item,
                        assets: [
                            {
                                ...pdfAsset,
                                id: 110,
                                variant_label: 'main',
                                original_filename: 'main.pdf',
                            },
                        ],
                    }}
                />,
            ),
        );

        expect(mount.textContent).not.toContain('main.pdf');
        const link = required(downloadLinks()[0]);
        expect(link.textContent).toBe('Download PDF');
        expect(link.getAttribute('aria-label')).toBe('Download PDF');
    });
});

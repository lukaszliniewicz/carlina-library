import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import { MemoryRouter } from 'react-router-dom';
import ItemFileLinks from '../ItemFileLinks';
import Curriculum from '../CourseCurriculum';
import { readItemStructure } from '../itemStructure';
import { readItemFileLinks } from '../itemFileLinks';
import ItemResourceList from '../ItemResourceList';
import { readItemResources } from '../itemResources';
import type { ItemViewFixture } from '../testFixture';

const CourseCurriculum = ({ item }: { item: unknown }) => (
    <Curriculum model={readItemStructure(item)} />
);

jest.mock('../../../hooks/useAuth', () => ({
    __esModule: true,
    default: () => ({ isLoggedIn: false }),
}));
jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => ({ access_visibility: 'public' }),
}));
jest.mock('../VideoPlayer', () => ({ __esModule: true, default: () => null }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const item = (overrides: Partial<ItemViewFixture> = {}): ItemViewFixture => ({
    id: 1,
    title: 'Container',
    description: '',
    media_type: 'document',
    access_level: 'public',
    capabilities: { read_content: true },
    is_recommendation: false,
    permalink: '/item/container',
    ...overrides,
});
const file = (overrides: Record<string, unknown> = {}) => ({
    id: 21,
    version_role: 'main',
    source_type: 'local_file',
    file_type: 'application/pdf',
    readiness_status: 'ready',
    url: '/wp-json/free-library/v1/download/21?media_cap=synthetic%2Bcap',
    ...overrides,
});
let root: Root;
let mount: HTMLDivElement;
beforeEach(() => {
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
});
const render = (view: ReactNode) => act(() => root.render(view));
const expand = () => {
    const opener = mount.querySelector('button');
    if (!opener) throw new Error('No curriculum opener rendered.');
    act(() => opener.click());
};

it('offers a recording of several files to be heard, as there is no one file to give', () => {
    const recording = (files: number) =>
        file({
            id: 20 + files,
            file_type: 'mp3',
            language_label: 'English',
            recording: { files, duration: 5400 },
        });
    render(
        <MemoryRouter>
            <ItemFileLinks
                downloads={readItemFileLinks({ assets: [recording(1), recording(3)] })}
            />
        </MemoryRouter>,
    );
    expect(
        [...mount.querySelectorAll('a')].map((link) => [
            link.textContent,
            link.getAttribute('href')?.replace(/\?.*/, ''),
        ]),
    ).toEqual([
        ['Download MP3 - English', '/wp-json/free-library/v1/download/21'],
        ['Listen - English', '/listen/23'],
    ]);
});

it('labels safe emitted links with formats, variants and effective languages', () => {
    const row = file({ variant_label: 'Revised edition', language_label: 'English' });
    render(
        <ItemFileLinks
            downloads={readItemFileLinks({
                assets: [row, file({ id: 22, source_type: 'url', language_code: 'de' })],
                subtitles: [file({ id: 23, version_role: 'subtitle', file_type: 'text/vtt' })],
            })}
        />,
    );
    const links = Array.from(mount.querySelectorAll('a'));
    expect(links.map((link) => link.textContent)).toEqual([
        'Download PDF - Revised edition - English',
        'View PDF - German',
        'Subtitles (VTT)',
    ]);
    expect(links[0]?.getAttribute('href')).toBe(row.url);
    expect(
        links.every((link) => link.target === '_blank' && link.rel === 'noopener noreferrer'),
    ).toBe(true);
});

it('shows a finite unavailable result beside valid links and hides a known empty projection', () => {
    render(
        <ItemFileLinks
            downloads={readItemFileLinks({ assets: [file(), file({ id: 22, url: null })] })}
        />,
    );
    expect(mount.querySelectorAll('a')).toHaveLength(1);
    expect(mount.querySelector('[role="status"]')?.textContent).toBe('Some files are unavailable.');
    render(<ItemFileLinks downloads={readItemFileLinks({ assets: [] })} />);
    expect(mount.textContent).toBe('');
});

it('offers active unit and sub-unit files after expansion', () => {
    render(
        <CourseCurriculum
            item={item({
                structure: [
                    item({
                        id: 2,
                        title: 'Unit',
                        assets: [file()],
                        structure: [
                            item({
                                id: 3,
                                title: 'Meeting',
                                assets: [file({ id: 22, file_type: 'epub' })],
                            }),
                        ],
                    }),
                ],
            })}
        />,
    );
    expect(mount.querySelector('a')).toBeNull();
    expand();
    expect(Array.from(mount.querySelectorAll('a')).map((link) => link.textContent)).toEqual([
        'Download PDF',
        'Download EPUB',
    ]);
});

it('does not offer flat alias downloads when the active canonical buckets are empty', () => {
    const unit = {
        ...item({ id: 2, title: 'Unit', assets: [], subtitles: [] }),
        download_url: 'https://example.test/obsolete.pdf',
        subtitle_source_type: 'google_drive',
        subtitle_source_value: 'obsolete-subtitle-id',
        subtitle_file_type: 'vtt',
    };
    render(<CourseCurriculum item={item({ structure: [unit] })} />);
    expand();
    expect(mount.querySelector('a')).toBeNull();
    expect(mount.textContent).not.toContain('obsolete');
});

it('keeps the current anonymous content gate ahead of download presentation', () => {
    render(
        <CourseCurriculum
            item={item({
                capabilities: { read_content: true },
                structure: [
                    item({ id: 2, capabilities: { read_content: false }, assets: [file()] }),
                ],
            })}
        />,
    );
    expand();
    expect(mount.textContent).toContain('Log in to view');
    expect(mount.textContent).not.toContain('Download PDF');
    expect(mount.querySelector('a')?.getAttribute('href')).not.toContain('/download/21');
});

it('presents checked resource files, translated text and transcripts without alias links', () => {
    render(
        <ItemResourceList
            model={readItemResources([
                {
                    id: 2,
                    title: 'Companion readings',
                    capabilities: { read_content: true },
                    description: 'For this session',
                    assets: [file()],
                    translations: [
                        file({
                            id: 22,
                            version_role: 'translated_document',
                            language_label: 'French',
                        }),
                        file({
                            id: 23,
                            version_role: 'transcript',
                            file_type: 'text/plain',
                            language_label: 'English',
                        }),
                    ],
                    download_url: '/obsolete',
                },
            ])}
        />,
    );
    expect(mount.textContent).toContain('Companion readings');
    expect(mount.textContent).toContain('For this session');
    expect(Array.from(mount.querySelectorAll('a')).map((link) => link.textContent)).toEqual([
        'Download PDF',
        'Translated text (PDF) - French',
        'Transcript (TXT) - English',
    ]);
    expect(mount.innerHTML).not.toContain('/obsolete');
});

it('distinguishes an empty outline from unavailable resource or file projections', () => {
    render(
        <ItemResourceList
            model={readItemResources([
                { id: 2, title: 'Outline', capabilities: { read_content: true }, assets: [] },
            ])}
        />,
    );
    expect(mount.textContent).toContain('No downloads available.');
    expect(mount.querySelector('a')).toBeNull();
    render(
        <ItemResourceList
            model={readItemResources([
                { id: 2, title: 'Outline', capabilities: { read_content: true }, assets: null },
            ])}
        />,
    );
    expect(mount.textContent).toContain('Some files are unavailable.');
    expect(mount.textContent).not.toContain('No downloads available.');
    render(<ItemResourceList model={readItemResources(null)} />);
    expect(mount.textContent).toBe('Some resources are unavailable.');
});

it('uses canonical resource buckets at both nested curriculum levels', () => {
    const resource = {
        id: 4,
        title: 'Reading',
        capabilities: { read_content: true },
        assets: [file()],
    };
    const unit = {
        ...item({ id: 2, title: 'Unit' }),
        resources: [resource],
        structure: [{ ...item({ id: 3, title: 'Meeting' }), resources: [{ ...resource, id: 5 }] }],
    };
    render(<CourseCurriculum item={item({ structure: [unit] })} />);
    expect(mount.textContent).not.toContain('Reading');
    expand();
    // Each nested level labels its materials once; the label is not a heading (LIB-R-278).
    expect(mount.querySelectorAll('h6')).toHaveLength(0);
    expect(
        Array.from(mount.querySelectorAll('p')).filter(
            (label) => label.textContent === 'Materials & Downloads',
        ),
    ).toHaveLength(2);
    expect(Array.from(mount.querySelectorAll('a')).map((link) => link.textContent)).toEqual([
        'Download PDF',
        'Download PDF',
    ]);
});

it('does not revive a child auxiliary mirror when canonical resources are absent', () => {
    const unit = {
        ...item({ id: 2, title: 'Unit' }),
        auxiliary: [{ id: 4, title: 'Obsolete resource', download_url: '/obsolete' }],
    };
    render(<CourseCurriculum item={item({ structure: [unit] })} />);
    expand();
    expect(mount.textContent).not.toContain('Obsolete resource');
    expect(mount.querySelector('a')).toBeNull();
});

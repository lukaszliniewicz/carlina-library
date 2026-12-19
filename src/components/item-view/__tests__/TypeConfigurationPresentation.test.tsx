import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import DynamicMetadataRenderer from '../DynamicMetadataRenderer';
import Curriculum from '../CourseCurriculum';
import { readItemStructure } from '../itemStructure';
import Archive from '../PeriodicalArchive';
import Structure from '../StructureRenderer';
import type { ItemViewFixture } from '../testFixture';

const CourseCurriculum = ({ item }: { item: unknown }) => (
    <Curriculum model={readItemStructure(item)} />
);
const PeriodicalArchive = ({ issues, parentTitle }: { issues: unknown[]; parentTitle: string }) => (
    <Archive
        issues={readItemStructure({ id: 7000, title: parentTitle, structure: issues }).nodes}
        parentTitle={parentTitle}
    />
);
const StructureRenderer = ({ item }: { item: unknown }) => (
    <Structure model={readItemStructure(item)} />
);

jest.mock('react-router-dom', () => ({
    Link: ({ children, to }: { children: ReactNode; to: string }) => <a href={to}>{children}</a>,
}));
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

it.each<[string | null | undefined, string]>([
    ['1983', '1983'],
    ['Spring 1983', 'Spring 1983'],
    ['2026-05-12', 'May 12, 2026'],
    ['', ''],
    [null, ''],
    [undefined, ''],
])('renders canonical occurrence date %s with its supplied precision', (date, expected) => {
    const previous = window.freeLibrarySettings;
    window.freeLibrarySettings = { ...previous, locale: 'en-US' };
    try {
        const occurrence = {
            ...item({
                id: 77,
                title: 'Occurrence',
                ...(date === undefined ? {} : { date_display: date }),
            }),
            book_publication_date: '1999-05-06',
        };
        render(<CourseCurriculum item={item({ structure: [occurrence] })} />);
        const text = mount.textContent || '';
        expect(text).toContain('Occurrence');
        const withDate = expect.stringContaining(expected);
        const withoutDate = expect.not.stringContaining('May');
        expect(text).toEqual(expected ? withDate : withoutDate);
        expect(text).not.toContain('1999');
    } finally {
        window.freeLibrarySettings = previous;
    }
});

it('contains malformed root JSON without crashing the metadata grid', () => {
    expect(() =>
        render(
            <DynamicMetadataRenderer
                item={item({ type_config: '{broken', publisher: 'Current imprint' })}
            />,
        ),
    ).not.toThrow();
    expect(mount.textContent).toContain('Current imprint');
});

it('withholds malformed optional metadata without coercing objects into labels', () => {
    const poison = {
        toString: () => {
            throw new Error('Unexpected object coercion.');
        },
    };
    render(
        <DynamicMetadataRenderer
            item={{
                publisher: 'Current imprint',
                language: poison,
                terms: { content_category: [{ name: poison }] },
                extra_data: poison,
            }}
        />,
    );
    expect(mount.textContent).toContain('Current imprint');
    expect(mount.textContent).not.toContain('Subject');
    expect(mount.textContent).not.toContain('Language');
    for (const value of [null, [], true, 'metadata']) {
        render(<DynamicMetadataRenderer item={value} />);
        expect(mount.textContent).toBe('');
    }
});

it('adds default view fields without mutating a frozen response object', () => {
    const config = Object.freeze({});
    expect(() =>
        render(
            <DynamicMetadataRenderer
                item={item({ type_config: config, publisher: 'Current imprint' })}
            />,
        ),
    ).not.toThrow();
    expect(mount.textContent).toContain('Publisher');
    expect(config).not.toHaveProperty('fields');
});

it('uses canonical root configuration and ignores an unproduced term-config alias', () => {
    render(
        <DynamicMetadataRenderer
            item={item({
                publisher: 'Current imprint',
                terms: {
                    type: [
                        {
                            type_config: {
                                fields: { publisher: { label: 'Legacy imprint', type: 'text' } },
                            },
                        },
                    ],
                },
            })}
        />,
    );
    expect(mount.textContent).toContain('Publisher');
    expect(mount.textContent).not.toContain('Legacy imprint');
    render(
        <DynamicMetadataRenderer
            item={item({
                publisher: 'Current imprint',
                type_config: {
                    fields: { publisher: { label: 'Canonical imprint', type: 'text' } },
                },
            })}
        />,
    );
    expect(mount.textContent).toContain('Canonical imprint');
});

it('does not reveal default metadata after invalid configured descriptors are omitted', () => {
    render(
        <DynamicMetadataRenderer
            item={item({
                publisher: 'Hidden by its configured view',
                type_config: { fields: { publisher: null } },
            })}
        />,
    );
    expect(mount.querySelector('dl')).toBeNull();
    expect(mount.textContent).not.toContain('Hidden by its configured view');
});

it('keeps single-item display independent from an explicit parent placement', () => {
    const child = item({
        id: 2,
        title: 'Issue',
        slug: 'issue',
        publisher: 'Placed imprint',
        type_config: {
            fields: {
                publisher: {
                    label: 'Imprint',
                    type: 'text',
                    is_public: false,
                    show_in_parent: 'primary',
                    parent_label: '',
                },
            },
        },
    });
    render(<DynamicMetadataRenderer item={child} />);
    expect(mount.textContent).not.toContain('Placed imprint');
    render(<PeriodicalArchive issues={[child]} parentTitle="Archive" />);
    expect(mount.textContent).toContain('Placed imprint');
    expect(mount.textContent).not.toContain('Imprint:');
});

it('takes the curriculum sub-unit label from canonical root configuration', () => {
    const parent = item({
        type_config: { sub_unit_label: 'Meetings' },
        structure: [
            item({ id: 2, title: 'Unit', structure: [item({ id: 3, title: 'Sub-unit' })] }),
        ],
    });
    render(<CourseCurriculum item={parent} />);
    const opener = mount.querySelector('button');
    if (!opener) throw new Error('No curriculum opener rendered.');
    act(() => opener.click());
    expect(mount.textContent).toContain('Meetings');
    expect(mount.textContent).not.toContain('Occurrences');
});

it('preserves canonical grid configuration and chronological selectors', () => {
    render(
        <StructureRenderer
            item={item({
                type_config: {
                    display_style: 'grid',
                    child_sort_field: 'chronology',
                    child_sort_order: 'asc',
                },
                structure: [
                    item({ id: 2, title: 'Later issue', slug: 'later', date_display: '2024' }),
                    item({ id: 3, title: 'Earlier issue', slug: 'earlier', date_display: '2022' }),
                ],
            })}
        />,
    );
    expect(Array.from(mount.querySelectorAll('h4')).map((node) => node.textContent)).toEqual([
        'Earlier issue',
        'Later issue',
    ]);
    expect(mount.querySelector('select')).not.toBeNull();
});

it('omits malformed dynamic values instead of passing objects or arrays to React', () => {
    const value = item({
        extra_data: { note: { invalid: true }, zero: '0' },
        type_config: {
            custom_fields: [
                { key: 'note', label: 'Malformed' },
                { key: 'zero', label: 'Retained zero' },
            ],
        },
    });
    expect(() => render(<DynamicMetadataRenderer item={value} />)).not.toThrow();
    expect(mount.textContent).not.toContain('Malformed');
    expect(mount.textContent).toContain('Retained zero');
    expect(mount.querySelector('dd')?.textContent).toBe('0');
});

it('shows canonical subject names while omitting an inconsistent optional subject list', () => {
    render(
        <DynamicMetadataRenderer
            item={item({
                terms: { content_category: [{ name: 'History' }, { name: 'Religion' }] },
            })}
        />,
    );
    expect(mount.textContent).toContain('History, Religion');
    render(
        <DynamicMetadataRenderer
            item={item({
                terms: { content_category: [{ name: 'History' }, { name: { invalid: true } }] },
            })}
        />,
    );
    expect(mount.textContent).not.toContain('History');
    expect(mount.textContent).not.toContain('[object Object]');
});

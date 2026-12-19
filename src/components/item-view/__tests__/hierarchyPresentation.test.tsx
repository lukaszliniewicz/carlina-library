import { act, type AnchorHTMLAttributes, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { readItemStructure, readOmittedItemStructure } from '../itemStructure';
import CourseCurriculum from '../CourseCurriculum';
import StructureRenderer from '../StructureRenderer';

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
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../VideoPlayer', () => ({ __esModule: true, default: () => null }));
jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => ({ access_visibility: 'public' }),
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const node = (id: number | string, title: string, fields: Record<string, unknown> = {}) => ({
    id,
    title,
    slug: `node-${id}`,
    capabilities: { read_content: true },
    ...fields,
});
const item = (fields: Record<string, unknown> = {}) => ({
    id: 90,
    title: 'Current container',
    ...fields,
});
let host: HTMLDivElement;
let root: Root;
beforeEach(() => {
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});
const render = (view: ReactNode) => act(() => root.render(view));

test('keeps omitted root context separate from a complete empty hierarchy', () => {
    const value = item({
        hierarchy_included: false,
        parent_title: 'Parent',
        parent_slug: 'parent',
    });
    const context = readOmittedItemStructure(value);
    expect(context).toMatchObject({
        id: 90,
        title: 'Current container',
        hierarchyIncluded: false,
        parent: { title: 'Parent', target: '/item/parent' },
    });
    expect(context).not.toHaveProperty('nodes');
    expect(() => readItemStructure(value)).toThrow('Invalid item structure response.');
});

test.each([
    {},
    { hierarchy_included: true },
    { hierarchy_included: 'false' },
    { hierarchy_included: false, structure: [] },
    { hierarchy_included: false, auxiliary: [] },
])('refuses incomplete or contradictory omitted root context: %p', (fields) => {
    expect(() => readOmittedItemStructure(item(fields))).toThrow();
});

test('admits the complete partial child family, retains four levels and has no invented count cap', () => {
    const leaf = node('4', 'Fourth level', { authors_full: { unused_root_only_field: true } });
    const model = readItemStructure(
        item({
            structure: [
                node('1', 'First', {
                    structure: [
                        node(2, 'Second', { structure: [node(3, 'Third', { structure: [leaf] })] }),
                    ],
                }),
            ],
            references: [{ id: 999, title: 'Separate reference' }],
            auxiliary: [{ id: 998, title: 'Separate resource' }],
        }),
    );
    expect(model.nodes[0]?.children[0]?.children[0]?.children[0]?.id).toBe(4);
    expect(model.nodes).toHaveLength(1);
    expect(model.nodes[0]).not.toHaveProperty('authors_full');
    const many = Array.from({ length: 125 }, (_, index) => node(index + 1, `Child ${index}`));
    expect(
        readItemStructure(item({ id: 900, structure: many })).nodes.map((row) => row.id),
    ).toEqual(many.map((row) => row.id));
});

test('keeps a denied outline and independently readable descendants without consuming denied content', () => {
    const model = readItemStructure(
        item({
            structure: [
                node(1, 'Denied outline', {
                    capabilities: { read_content: false },
                    description: { unconsumed: true },
                    resources: {},
                    structure: [
                        node(2, 'Readable descendant', { description: 'Current description' }),
                    ],
                }),
            ],
        }),
    );
    const outline = model.nodes[0];
    expect(outline).toMatchObject({ readContent: false, description: '', resources: undefined });
    expect(outline?.children[0]).toMatchObject({
        readContent: true,
        description: 'Current description',
    });
    render(<CourseCurriculum model={model} />);
    const opener = host.querySelector('button');
    if (!opener) throw new Error('Missing outline opener.');
    act(() => opener.click());
    expect(host.textContent).toContain('Readable descendant');
    expect(host.textContent).not.toContain('[object Object]');
});

test.each([
    { hierarchy_included: false },
    { hierarchy_included: false, structure: [] },
    { hierarchy_included: 'false', structure: [] },
    { structure: [node(1, 'Omitted child', { hierarchy_included: false })] },
    { structure: {} },
    { structure: null },
    { structure: [node('01', 'Noncanonical ID')] },
    { structure: [node(1, 'One'), node(1, 'Duplicate')] },
    { structure: [node(90, 'Root cycle')] },
    { structure: [node(1, 'Parent', { structure: [node(1, 'Ancestral cycle')] })] },
    { structure: [node(1, 'Parent', { description: {} })] },
    { structure: [node(1, 'Parent', { thumbnail_url: {} })] },
    { parent_title: {} },
])(
    'refuses malformed consumed hierarchy fields before publishing a partial model: %p',
    (fields) => {
        expect(() => readItemStructure(item(fields))).toThrow();
    },
);

test('refuses overdeep nonempty output instead of silently truncating it', () => {
    let tree: Record<string, unknown>[] = [node(5, 'Fifth level')];
    for (let depth = 4; depth >= 1; depth--)
        tree = [node(depth, `Level ${depth}`, { structure: tree })];
    expect(() => readItemStructure(item({ structure: tree }))).toThrow();
});

test('uses checked parent summaries and encoded paths without manufacturing missing parents', () => {
    expect(readItemStructure(item({ parent_title: null, parent_slug: null })).parent).toBeNull();
    expect(
        readItemStructure(item({ parent_title: 'Parent', parent_slug: 'A/parent?x=1#part' }))
            .parent,
    ).toEqual({ title: 'Parent', target: '/item/A%2fparent%3fx%3d1%23part' });
});

test('unit expansion follows stable identity through reorder and expires with a fresh model', () => {
    const raw = item({ structure: [node(1, 'First unit'), node(2, 'Second unit')] });
    const model = readItemStructure(raw);
    render(<CourseCurriculum model={model} />);
    const first = host.querySelector('button');
    if (!first) throw new Error('Missing unit opener.');
    act(() => first.click());
    expect(first.getAttribute('aria-expanded')).toBe('true');
    render(<CourseCurriculum model={model} units={[...model.nodes].reverse()} />);
    const buttons = [...host.querySelectorAll('button')];
    expect(
        buttons
            .find((button) => button.textContent?.includes('First unit'))
            ?.getAttribute('aria-expanded'),
    ).toBe('true');
    expect(
        buttons
            .find((button) => button.textContent?.includes('Second unit'))
            ?.getAttribute('aria-expanded'),
    ).toBe('false');
    render(<CourseCurriculum model={readItemStructure(raw)} />);
    expect(
        [...host.querySelectorAll('button')].every(
            (button) => button.getAttribute('aria-expanded') === 'false',
        ),
    ).toBe(true);
});

test('archive order belongs to the current model; encoded links and metadata-only cards remain distinct', () => {
    const raw = item({
        type_config: { display_style: 'grid' },
        structure: [
            node(1, 'Later issue', { slug: 'issue/one', date_display: '2026' }),
            node(2, 'Earlier issue', { slug: '', date_display: '2024' }),
        ],
    });
    render(<StructureRenderer model={readItemStructure(raw)} />);
    const select = host.querySelector('select');
    if (!select) throw new Error('Missing archive order.');
    expect(host.querySelector('a')?.getAttribute('href')).toBe('/item/issue%2fone');
    expect(host.querySelectorAll('a')).toHaveLength(1);
    act(() => {
        select.value = 'oldest';
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });
    expect([...host.querySelectorAll('h4')].map((heading) => heading.textContent)).toEqual([
        'Earlier issue',
        'Later issue',
    ]);
    render(<StructureRenderer model={readItemStructure(raw)} />);
    expect(host.querySelector('select')?.value).toBe('default');
    expect([...host.querySelectorAll('h4')].map((heading) => heading.textContent)).toEqual([
        'Later issue',
        'Earlier issue',
    ]);
});

test('parts keep their existing share-fragment links and metadata-only absence behavior', () => {
    render(
        <StructureRenderer
            model={readItemStructure(
                item({
                    type_config: { display_style: 'parts' },
                    structure: [
                        node(1, 'Linked part', { slug: 'part/one', part_detail_1: 'Chapter 1' }),
                        node(2, 'Catalogue part', { slug: null }),
                    ],
                }),
            )}
            shareToken="synthetic-current-share"
        />,
    );
    expect(host.querySelector('a')?.getAttribute('href')).toBe(
        '/item/part%2fone#share_token=synthetic-current-share',
    );
    expect(host.querySelectorAll('a')).toHaveLength(1);
    expect(host.textContent).toContain('Catalogue details only');
});

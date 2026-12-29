import { expect, test } from '@jest/globals';
import { readItemActionFiles } from '../../components/item-view/itemActionFiles';
import { getRecommendationDestination } from '../recommendations';
import { itemFixture, mediaFixture } from '../../components/my-library/itemTestFixture';
import { readLibraryItemPage } from '../itemListRecords';

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing item list fixture value.');
    return value;
}

const firstItem = (value: unknown) => required(readLibraryItemPage(value)[0]);

test('copies canonical card fields and drops unrelated storage and provider metadata', () => {
    const raw = {
        ...itemFixture(),
        assets: [{ ...mediaFixture(), source_metadata: { private_detail: 'synthetic-private' } }],
        versions: [mediaFixture()],
        authors_full: [
            {
                id: '17',
                name: 'Author',
                display_name: 'Display author',
                role: 'author',
                permalink: '',
                private_detail: 'synthetic-private',
            },
        ],
        thumbnail_image: {
            src: 'https://example.test/cover.jpg',
            width: 320,
            height: 480,
            sizes: '64px',
            private_detail: 'synthetic-private',
        },
        sharing_token: 'synthetic-private',
        extra_data: { private_detail: 'synthetic-private' },
    };
    const item = firstItem([raw]);
    expect(item.authors_full).toEqual([
        { id: 17, name: 'Author', display_name: 'Display author', role: 'author', permalink: '' },
    ]);
    expect(item.thumbnail_image).toEqual({
        src: 'https://example.test/cover.jpg',
        width: 320,
        height: 480,
        sizes: '64px',
    });
    expect(item.assets).not.toBe(raw.assets);
    expect(required(item.assets[0])).not.toBe(raw.assets[0]);
    expect(item.content_summary).not.toBe(raw.content_summary);
    expect(JSON.stringify(item)).not.toContain('synthetic-private');
});

test('allows empty PHP terms, nullable database metadata and deliberately redacted delivery', () => {
    const item = firstItem([
        {
            ...itemFixture(),
            terms: [],
            visibility: null,
            media_type: null,
            date_created: null,
            thumbnail_image: undefined,
            thumbnail_url: undefined,
            cover_url: undefined,
            youtube_id: undefined,
            content_summary: { readable: true, watchable: true, downloadable: true },
            image_url: 'https://example.test/retired-cover.jpg',
        },
    ]);
    expect(item.terms).toEqual({ type: [] });
    expect(item.visibility).toBeNull();
    expect(item.media_type).toBe('document');
    expect(item.thumbnail_url).toBeNull();
    expect(item.thumbnail_image).toBeNull();
    expect(item.assets).toEqual([]);
    expect(item).not.toHaveProperty('versions');
    expect(item).not.toHaveProperty('youtube_id');
    expect(item.content_summary.readable).toBe(true);
});

test('says that a work is a draft only where the answer does', () => {
    expect(firstItem([itemFixture({ status: 'draft' })]).status).toBe('draft');
    const silent = itemFixture();
    delete silent.status;
    expect(firstItem([silent])).not.toHaveProperty('status');
});

test('preserves raw access-level text without inventing an enum or normalizing authority', () => {
    const item = firstItem([itemFixture({ access_level: 'members' })]);
    expect(item.access_level).toBe('members');
    expect(item.capabilities).toEqual({
        read_content: true,
        edit: false,
        delete: false,
        share: false,
    });
});

test('keeps active assets separate from master history and other media roles', () => {
    const main = { ...mediaFixture(), id: 11 };
    const item = firstItem([
        {
            ...itemFixture(),
            assets: [main],
            versions: [
                { ...mediaFixture(), superseded_by: 11 },
                main,
                { ...mediaFixture(), id: 12, version_role: 'subtitle' },
            ],
        },
    ]);
    expect(item).not.toHaveProperty('versions');
    expect(readItemActionFiles(item, false).readable.map(({ id }) => id)).toEqual([11]);
});

test('preserves nullable active labels and ignores master-only labels without coercing flags', () => {
    const item = firstItem([
        {
            ...itemFixture(),
            assets: [
                {
                    ...mediaFixture(),
                    source_type: null,
                    original_filename: null,
                    language_code: null,
                    variant_label: null,
                },
            ],
            versions: [{ ...mediaFixture(), language_label: 'English' }],
        },
    ]);
    expect(required(item.assets[0])).toMatchObject({
        source_type: '',
        original_filename: '',
        language_code: '',
        variant_label: '',
    });
    expect(required(item.assets[0]).language_label).toBeUndefined();
    expect(item).not.toHaveProperty('versions');
});

test('canonical course recommendation handoff uses the active primary resource', () => {
    const version = {
        ...mediaFixture(),
        file_type: 'url',
        source_type: 'url',
        url: 'https://provider.example/course',
    };
    const item = firstItem([
        {
            ...itemFixture(),
            is_recommendation: true,
            recommendation_kind: 'editorial',
            recommendation: { kind: 'editorial', label: 'Selection', provider_name: 'Provider' },
            terms: { type: [{ name: 'Course', slug: 'course' }] },
            assets: [version],
            versions: [version],
        },
    ]);
    expect(getRecommendationDestination(item)).toMatchObject({
        url: version.url,
        isCourse: true,
        isEditorial: true,
    });
    expect(item.recommendation?.provider_name).toBe('Provider');
});

test.each([
    { id: '1' },
    { title: {} },
    { description: null },
    { slug: null },
    { permalink: [] },
    { library_permalink: null },
    { visibility: 'unexpected' },
    { access_level: {} },
    { media_type: [] },
    { date_display: 2026 },
    { date_created: {} },
    { date_created: undefined },
    { date_modified: undefined },
    { item_author: false },
    { is_recommendation: '0' },
    { thumbnail_image: { src: {} } },
    { thumbnail_image: { src: '', width: '320' } },
    { terms: { type: [{ name: {}, slug: 'book' }] } },
    { authors_full: [{ id: '01', name: '', display_name: '', role: '', permalink: '' }] },
    { content_summary: { readable: '1', watchable: false, downloadable: false } },
    { capabilities: { edit: '0', delete: false, share: false } },
    { capabilities: undefined, can_edit: true },
    { is_highlighted: '0' },
    { assets: undefined },
    { assets: [{ ...mediaFixture(), version_role: 'subtitle' }] },
    { assets: [mediaFixture(), mediaFixture()] },
    { assets: [{ ...mediaFixture(), is_primary: '1' }] },
    {
        is_recommendation: true,
        recommendation_kind: 'editorial',
        recommendation: { kind: 'community' },
    },
    {
        is_recommendation: true,
        recommendation_kind: 'editorial',
        recommendation: { kind: 'editorial', provider_name: {} },
    },
])('rejects malformed consumed fields before cards or actions can use them: %j', (patch) => {
    expect(() => readLibraryItemPage([{ ...itemFixture(), ...patch }])).toThrow(
        'Invalid library item response.',
    );
});

test('requires a unique bounded item page and discards absent canonical aliases', () => {
    const page = Array.from({ length: 100 }, (_, index) => itemFixture({ id: index + 1 }));
    expect(readLibraryItemPage(page)).toHaveLength(100);
    expect(() => readLibraryItemPage([...page, itemFixture({ id: 101 })])).toThrow();
    expect(() => readLibraryItemPage([itemFixture(), itemFixture()])).toThrow();
    const item = firstItem([
        {
            ...itemFixture(),
            author_name: 'Retired',
            excerpt: 'Retired',
            updated_at: '2099-01-01',
            created_at: '2099-01-01',
            image_url: 'https://example.test/retired.jpg',
        },
    ]);
    for (const key of ['author_name', 'excerpt', 'updated_at', 'created_at', 'image_url'])
        expect(item).not.toHaveProperty(key);
});

test('retains an exact content-read verdict and treats its absence as unavailable', () => {
    const item = itemFixture();
    for (const flag of [true, false]) {
        const result = firstItem([
            { ...item, capabilities: { ...item.capabilities, read_content: flag } },
        ]);
        expect(result.capabilities.read_content).toBe(flag);
    }
    const capabilities = { edit: false, delete: false, share: false };
    expect(firstItem([{ ...item, capabilities }]).capabilities.read_content).toBe(false);
    for (const flag of ['true', 1, null, {}]) {
        expect(() =>
            firstItem([{ ...item, capabilities: { ...capabilities, read_content: flag } }]),
        ).toThrow();
    }
});

test('retains current playback fields and valid nullable delivery without copying unused locators or history', () => {
    const row = mediaFixture();
    const item = firstItem([
        {
            ...itemFixture(),
            assets: [
                {
                    ...row,
                    source_value: { unused: 'opaque-provider-data' },
                    url: null,
                    playback_compatible: true,
                    timeline_group: 'alternate',
                },
            ],
            versions: false,
            youtube_id: { unused: true },
        },
    ]);
    expect(item.assets[0]).toMatchObject({
        source_value: '',
        url: null,
        playback_compatible: true,
        timeline_group: 'alternate',
    });
    expect(item).not.toHaveProperty('versions');
    expect(item).not.toHaveProperty('youtube_id');
    expect(readItemActionFiles(item, false)).toMatchObject({ readable: [], unavailable: true });
});

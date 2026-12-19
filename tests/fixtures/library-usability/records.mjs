import { readerAnnotationFixture, readerProgressFixture } from '../reader/records.mjs';

export const title = 'A Library of Ideas: Reading Across Languages, Traditions and Generations';
export const excerpt =
    'A saved passage should appear once, in the place where the reader first encounters it. '
        .repeat(9)
        .trim();
const origin = 'http://127.0.0.1:4189';
export const copies = ['epub', 'pdf'].map((format, index) => ({
    id: index + 1,
    item_id: 1,
    format,
    file_type: format,
    source_type: 'local_file',
    source_value: '',
    url: `${origin}/book.${format}`,
    is_encrypted: false,
    original_filename: `internal-storage-name.${format}`,
    language_code: 'en',
    variant_label: '',
    version_role: 'main',
    is_primary: index === 0,
    readiness_status: 'ready',
}));
export const item = {
    id: 1,
    title,
    slug: 'library-of-ideas',
    description: '<p>A synthetic book for local interface acceptance.</p>',
    permalink: `${origin}/item/library-of-ideas`,
    library_permalink: `${origin}/item/library-of-ideas`,
    visibility: 'private',
    access_level: 'default',
    media_type: 'document',
    language_code: 'en',
    date_display: '2026',
    date_created: '2026-10-20 09:00:00',
    date_modified: null,
    item_author: 'Alex Reader',
    is_recommendation: false,
    thumbnail_url: null,
    cover_url: null,
    thumbnail_image: null,
    terms: { type: [{ slug: 'book', name: 'Book' }] },
    authors_full: [
        {
            id: 1,
            name: 'Alex Reader',
            display_name: 'Alex Reader',
            role: 'author',
            permalink: `${origin}/author/alex-reader`,
            bio: '<p>Alex Reader writes about books, shared learning, and the history of ideas. A longer biography belongs in a full-width editorial row, with enough room to read several sentences comfortably. The profile continues with research into traditions, communities, and the people who keep libraries alive.</p>',
        },
    ],
    sibling_translations: [
        ['de', 'Deutsch', 'Eine Bibliothek der Ideen', 'bibliothek-der-ideen'],
        ['hu', 'Magyar', 'Az eszmék könyvtára', 'az-eszmek-konyvtara'],
        ['ja', '日本語', '思想の図書館', 'shiso-no-toshokan'],
    ].map(([language_code, language_label, editionTitle, slug], index) => ({
        id: index + 2,
        slug,
        title: editionTitle,
        language_code,
        language_label,
        permalink: `${origin}/item/${slug}`,
    })),
    assets: copies,
    versions: copies,
    youtube_id: null,
    content_summary: { readable: true, watchable: false, downloadable: true },
    capabilities: { edit: false, delete: false, share: true, read_content: true },
};
const readingItem = { id: 1, title, slug: item.slug, permalink: item.permalink };
export const annotation = readerAnnotationFixture({
    id: 1,
    item_id: 1,
    version_id: 1,
    format: 'epub',
    annotation_type: 'highlight',
    locator: { format: 'epub', href: 'text.xhtml#p2', progress_percent: 21 },
    selected_text: excerpt,
    item: readingItem,
});
export const progress = readerProgressFixture({
    item_id: 1,
    version_id: 1,
    format: 'epub',
    locator: { format: 'epub', progress_percent: 21 },
    progress_percent: 21,
    item: readingItem,
});
export const contents = [
    {
        id: 'level-1',
        label: 'The journey',
        target: { type: 'epub', href: 'text.xhtml' },
        children: [
            {
                id: 'level-2',
                label: 'The wider world',
                target: { type: 'epub', href: 'text.xhtml#p2' },
                children: [
                    {
                        id: 'level-3',
                        label: 'A closer look',
                        target: { type: 'epub', href: 'text.xhtml#p3' },
                        children: [
                            {
                                id: 'level-4',
                                label: 'A deeper heading',
                                target: { type: 'epub', href: 'text.xhtml#p4' },
                                children: [],
                            },
                        ],
                    },
                ],
            },
        ],
    },
];

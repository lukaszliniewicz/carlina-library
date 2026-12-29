import { itemFixture, mediaFixture } from '../../../src/components/my-library/itemTestFixture';

const titles = [
    'Freedom of Belief in Everyday Life',
    'Listening Across Differences',
    'A Longer Title About Religious Freedom, Human Dignity and the Communities We Build Together',
    'World News',
    'The Art of Community',
    'New Perspectives on Religious Freedom',
];
const cover = (index: number) =>
    `data:image/svg+xml,${encodeURIComponent(`<svg xmlns="http://www.w3.org/2000/svg" width="240" height="320"><rect width="240" height="320" fill="${['#14334a', '#eadcc8', '#37635a', '#743f46', '#433c66', '#b37540'][index]}"/><path d="M20 38h200M20 282h200" stroke="white" opacity=".45"/><text x="24" y="83" fill="white" font-family="serif" font-size="25">${['FREEDOM', 'LISTENING', 'HUMAN', 'WORLD', 'THE ART', 'NEW'][index]}</text><text x="24" y="117" fill="white" font-family="serif" font-size="21">${['OF BELIEF', 'ACROSS', 'DIGNITY', 'NEWS', 'OF COMMUNITY', 'PERSPECTIVES'][index]}</text><circle cx="120" cy="208" r="48" stroke="white" fill="none" opacity=".5"/><text x="24" y="303" fill="white" font-family="sans-serif" font-size="10">SYNTHETIC TEST COVER</text></svg>`)}`;
const readableFile = {
    ...mediaFixture(),
    id: 101,
    file_type: 'application/pdf',
    source_type: 'media_library_id',
    source_value: '101',
    url: 'https://example.invalid/test.pdf',
    variant_label: 'PDF',
};
export const fixture = {
    settings: { enabled: true, mode: 'carousel', limit: 5 },
    selected: [1, 2, 3, 4, 5],
    editor: true,
    failNext: false,
    requests: [] as Array<{ path: string; method?: string; data?: unknown }>,
    items: titles.map((title, index) =>
        itemFixture({
            id: index + 1,
            title,
            slug: `item-${index + 1}`,
            description:
                '<p>An introduction to ideas, people and shared questions, with readings and practical examples for further exploration.</p>',
            item_author: [
                'Alex Example',
                'Mira Sample',
                'Robin Example',
                'Editorial team',
                'Sam Example',
                'Taylor Sample',
            ][index],
            thumbnail_url: index === 2 ? null : cover(index),
            cover_url: null,
            permalink: `/item/item-${index + 1}`,
            library_permalink: `/item/item-${index + 1}`,
            access_level: 'public',
            visibility: 'public',
            is_recommendation: false,
            date_display: String(2026 - index),
            media_type: index === 4 ? 'video' : 'document',
            content_summary: {
                readable: index === 0,
                watchable: index === 4,
                downloadable: index === 0,
            },
            terms: {
                type: [
                    {
                        name: index === 3 ? 'Periodical' : index === 4 ? 'Video' : 'Book',
                        slug: index === 3 ? 'periodical' : 'book',
                    },
                ],
            },
            capabilities: { read_content: true, edit: true, delete: true, share: true, highlight: true },
            assets: index === 0 ? [readableFile] : [],
            versions: index === 0 ? [readableFile] : [],
        }),
    ),
};
(window as any).__highlightsFixture = fixture;
export const project = (item: any) => ({
    ...item,
    is_highlighted: fixture.selected.includes(item.id),
    capabilities: Object.fromEntries(
        Object.keys(item.capabilities).map((key) => [key, fixture.editor]),
    ),
});
Object.assign(window, {
    __highlightsReadItem: (slug: string) => {
        const item = fixture.items.find((candidate) => candidate.slug === slug);
        return item ? project(item) : null;
    },
});
let presentationState = {
    schema_version: 1,
    command_version: 1,
    configured: false,
    revision: 0,
    presentation: null as any,
};
export default async function apiFetch(options: {
    path?: string;
    url?: string;
    method?: string;
    data?: any;
    signal?: AbortSignal;
    parse?: boolean;
}): Promise<any> {
    const requestPath = options.path || new URL(options.url!).pathname.replace('/api/', '/');
    fixture.requests.push({ path: requestPath, method: options.method, data: options.data });
    await new Promise((resolve) => setTimeout(resolve, 15));
    if (options.signal?.aborted) throw new DOMException('Aborted', 'AbortError');
    if (fixture.failNext) {
        fixture.failNext = false;
        throw new Error('Synthetic request failure');
    }
    const url = new URL(requestPath, 'http://fixture/');
    if (url.pathname === '/users/1/bookmarks') {
        if (new URLSearchParams(location.search).has('slow'))
            await new Promise((resolve) => setTimeout(resolve, 2000));
        return fixture.items.map((item) => item.id);
    }
    if (url.pathname === '/users/me/settings')
        return { profile_visibility: 'public', profile_sharing_token: '' };
    if (url.pathname === '/taxonomies/content_category/terms')
        return [
            { term_id: 1, slug: 'religion', name: 'Religion and belief', parent: 0 },
            {
                term_id: 2,
                slug: 'liberal',
                name: 'Liberal religious traditions and communities',
                parent: 1,
            },
            { term_id: 3, slug: 'history', name: 'History of religious freedom', parent: 0 },
        ];
    if (url.pathname === '/items/facets' && new URLSearchParams(location.search).has('filters'))
        return {
            type: ['article', 'book', 'course', 'video', 'periodical'].map((value) => ({
                value,
                count: 6,
            })),
            content_category: ['religion', 'liberal', 'history'].map((value) => ({
                value,
                count: 3,
            })),
            language: [{ value: 'en', count: 6 }],
            author: [],
        };
    if (url.pathname === '/setup/presentation') {
        if (options.method === 'PUT') {
            if (options.data.expected_revision !== presentationState.revision)
                throw new Error('Revision conflict');
            presentationState = {
                ...presentationState,
                configured: true,
                revision: presentationState.revision + 1,
                presentation: options.data.presentation,
            };
        }
        return presentationState;
    }
    if (url.pathname === '/highlights/settings') {
        Object.assign(fixture.settings, options.data);
        return fixture.settings;
    }
    const mutation = url.pathname.match(/^\/items\/(\d+)\/highlight$/);
    if (mutation) {
        const id = Number(mutation[1]);
        fixture.selected = fixture.selected.filter((value) => value !== id);
        if (options.data.highlighted) fixture.selected.unshift(id);
        return { id, is_highlighted: Boolean(options.data.highlighted) };
    }
    if (url.pathname === '/highlights') {
        const editing = url.searchParams.get('context') === 'edit';
        const ids = editing
            ? fixture.selected
            : fixture.settings.enabled
              ? fixture.selected
                    .filter((id) => fixture.items.some((item) => item.id === id))
                    .slice(0, fixture.settings.limit)
              : [];
        return {
            settings: { ...fixture.settings },
            items: ids.map((id) => {
                const item = fixture.items.find((item) => item.id === id);
                return item
                    ? project(item)
                    : {
                          id,
                          title: 'Unavailable selection',
                          is_highlighted: true,
                          highlight_unavailable: true,
                          capabilities: { highlight: true },
                      };
            }),
        };
    }
    if (url.pathname === '/items/facets')
        return {
            type: [{ value: 'book', count: 6 }],
            content_category: [],
            language: [
                { value: 'en', count: 6 },
                { value: 'pl', count: 2 },
            ],
            author: [],
        };
    if (url.pathname === '/languages')
        return [
            { code: 'en', native_name: 'English' },
            { code: 'pl', native_name: 'Polski' },
        ];
    if (url.pathname === '/items') {
        const term = url.searchParams.get('search')?.toLowerCase() || '';
        const items = fixture.items
            .filter((item) => !term || item.title.toLowerCase().includes(term))
            .map(project);
        return options.parse === false
            ? new Response(JSON.stringify(items), { headers: { 'X-WP-TotalPages': '1' } })
            : items;
    }
    if (url.pathname === '/quick-filters') return [];
    return [];
}

const fixtureJson = (
    data: unknown,
    headers: Record<string, string> = {},
    status = 200,
): Response =>
    new Response(JSON.stringify(data), {
        status,
        headers: { 'Content-Type': 'application/json', ...headers },
    });
const fixtureWait = (milliseconds: number, signal?: AbortSignal | null) =>
    new Promise<void>((resolve, reject) => {
        if (signal?.aborted) {
            reject(new DOMException('Aborted', 'AbortError'));
            return;
        }
        const abort = () => {
            clearTimeout(timer);
            reject(new DOMException('Aborted', 'AbortError'));
        };
        const timer = setTimeout(() => {
            signal?.removeEventListener('abort', abort);
            resolve();
        }, milliseconds);
        signal?.addEventListener('abort', abort, { once: true });
    });
const typeRow = (slug: string, name: string) => ({
    slug,
    name,
    media_type: 'document',
    logical_archetype: null,
    is_subsidiary: 0,
    show_in_catalogue: 1,
    type_config: null,
});
const nativeFetch = window.fetch.bind(window);
window.fetch = async (input: RequestInfo | URL, init: RequestInit = {}) => {
    const rawUrl =
        typeof input === 'string' ? input : input instanceof URL ? input.toString() : input.url;
    const url = new URL(rawUrl, location.origin);
    if (!url.pathname.startsWith('/api/')) return nativeFetch(input, init);
    // Item detail and comments cross the real fetch protocol for page.route interception.
    if (
        /^\/api\/items\/slug(?:\/|$)/.test(url.pathname) ||
        url.pathname === '/api/comments' ||
        url.pathname.startsWith('/api/comments/')
    )
        return nativeFetch(input, init);
    const relative = url.pathname.slice('/api/'.length) + url.search;
    const method = (
        init.method || (input instanceof Request ? input.method : 'GET')
    ).toUpperCase();
    let data: any;
    if (typeof init.body === 'string') {
        try {
            data = JSON.parse(init.body);
        } catch {
            data = undefined;
        }
    }
    fixture.requests.push({ path: relative, method, data });
    await fixtureWait(15, init.signal);
    if (fixture.failNext) {
        fixture.failNext = false;
        return fixtureJson(
            {
                code: 'synthetic_failure',
                message: 'Synthetic request failure',
                data: { status: 500 },
            },
            {},
            500,
        );
    }
    if (url.pathname === '/api/users/1/bookmarks')
        return fixtureJson(fixture.items.map((item) => item.id));
    if (url.pathname === '/api/users/me/settings')
        return fixtureJson({ profile_visibility: 'public', profile_sharing_token: '' });
    if (url.pathname === '/api/languages')
        return fixtureJson({
            languages: [
                {
                    language_code: 'en',
                    native_name: 'English',
                    english_name: 'English',
                    enabled: true,
                    is_default: true,
                },
                {
                    language_code: 'pl',
                    native_name: 'Polski',
                    english_name: 'Polish',
                    enabled: true,
                    is_default: false,
                },
            ],
        });
    if (url.pathname === '/api/taxonomies/type/terms')
        return fixtureJson([
            typeRow('article', 'Article'),
            typeRow('book', 'Book'),
            typeRow('course', 'Course'),
            typeRow('video', 'Video'),
            typeRow('periodical', 'Periodical'),
        ]);
    if (url.pathname === '/api/taxonomies/content_category/terms')
        return fixtureJson([
            {
                id: 1,
                slug: 'religion',
                name: 'Religion and belief',
                description: null,
                parent: 0,
                item_count: 0,
            },
            {
                id: 2,
                slug: 'liberal',
                name: 'Liberal religious traditions and communities',
                description: null,
                parent: 1,
                item_count: 0,
            },
            {
                id: 3,
                slug: 'history',
                name: 'History of religious freedom',
                description: null,
                parent: 0,
                item_count: 0,
            },
        ]);
    if (url.pathname === '/api/setup/presentation') {
        if (method === 'PUT') {
            if (data?.expected_revision !== presentationState.revision)
                return fixtureJson(
                    {
                        code: 'revision_conflict',
                        message: 'Revision conflict',
                        data: { status: 409, current_revision: presentationState.revision },
                    },
                    {},
                    409,
                );
            presentationState = {
                ...presentationState,
                configured: true,
                revision: presentationState.revision + 1,
                presentation: data.presentation,
            };
        }
        return fixtureJson(presentationState);
    }
    if (url.pathname === '/api/highlights/settings') {
        Object.assign(fixture.settings, data);
        return fixtureJson({ settings: { ...fixture.settings } });
    }
    const mutation = url.pathname.match(/^\/api\/items\/(\d+)\/highlight$/);
    if (mutation) {
        const id = Number(mutation[1]);
        fixture.selected = fixture.selected.filter((value) => value !== id);
        if (data?.highlighted) fixture.selected.unshift(id);
        return fixtureJson({ id, is_highlighted: Boolean(data?.highlighted) });
    }
    if (url.pathname === '/api/highlights') {
        const editing = url.searchParams.get('context') === 'edit';
        const ids = editing
            ? fixture.selected
            : fixture.settings.enabled
              ? fixture.selected
                    .filter((id) => fixture.items.some((item) => item.id === id))
                    .slice(0, fixture.settings.limit)
              : [];
        return fixtureJson({
            settings: { ...fixture.settings },
            items: ids.map((id) => {
                const item = fixture.items.find((item) => item.id === id);
                return item
                    ? project(item)
                    : {
                          id,
                          title: 'Unavailable selection',
                          is_highlighted: true,
                          highlight_unavailable: true,
                          capabilities: { highlight: true },
                      };
            }),
        });
    }
    if (url.pathname === '/api/items/facets') {
        const filteredPage = new URLSearchParams(location.search).has('filters');
        if (filteredPage)
            return fixtureJson({
                type: ['article', 'book', 'course', 'video', 'periodical'].map((value) => ({
                    value,
                    count: 6,
                })),
                content_category: ['religion', 'liberal', 'history'].map((value) => ({
                    value,
                    count: 3,
                })),
                language: [{ value: 'en', count: 6 }],
                author: [],
            });
        return fixtureJson({
            type: [{ value: 'book', count: 6 }],
            content_category: [],
            language: [
                { value: 'en', count: 6 },
                { value: 'pl', count: 2 },
            ],
            author: [],
        });
    }
    if (url.pathname === '/api/items') {
        const term = url.searchParams.get('search')?.toLowerCase() || '';
        const items = fixture.items
            .filter((item) => !term || item.title.toLowerCase().includes(term))
            .map(project);
        return fixtureJson(items, {
            'X-WP-TotalPages': '1',
            'X-WP-Total': String(items.length),
        });
    }
    if (url.pathname === '/api/quick-filters') return fixtureJson([]);
    return fixtureJson([]);
};

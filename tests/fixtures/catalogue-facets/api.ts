const typeRow = (slug: string, name: string) => ({
    slug,
    name,
    media_type: 'document',
    logical_archetype: null,
    is_subsidiary: 0,
    show_in_catalogue: 1,
    type_config: null,
});
const extraTypes = ['audio', 'article', 'periodical', 'audiobook', 'course', 'event', 'image', 'podcast'].map((slug) =>
    typeRow(slug, slug[0].toUpperCase() + slug.slice(1)),
);
/** Twenty people, the first with most works. */
const people = [
    'Ann Example', 'Bertrand Long-Hyphenated-Surname of the Synthetic Institute', 'Clara Sample', 'Dirk Beispiel',
    'Ewa Przykład', 'Farah Mithal', 'Gyula Példa', 'Hana Vzor', 'Iben Eksempel', 'Jun Rei', 'Kiran Udaharan', 'Lena Muster',
    'Milo Ejemplo', 'Nora Esempio', 'Otto Beispiel', 'Pia Exemplo', 'Quentin Exemple', 'Rosa Ornek', 'Sven Exempel', 'Tea Primjer',
].map((name, place) => ({ value: String(place + 1), name, count: 20 - place }));
const fixture = { requests: [] as string[], fail: false, slow: false };
(window as any).facetFixture = fixture;
const json = (data: unknown, headers: Record<string, string> = {}) =>
    new Response(JSON.stringify(data), {
        status: 200,
        headers: { 'Content-Type': 'application/json', ...headers },
    });
const nativeFetch = window.fetch.bind(window);
window.fetch = async (input, init) => {
    const requestUrl =
        typeof input === 'string' ? input : input instanceof URL ? input.toString() : input.url;
    const url = new URL(requestUrl, location.origin);
    if (!url.pathname.startsWith('/api/')) return nativeFetch(input, init);
    const path = url.pathname.slice('/api/'.length) + url.search;
    fixture.requests.push(path);
    const term = url.searchParams.get('search');
    // Deliberately ignore abort to prove stale responses cannot overwrite current state.
    await new Promise((resolve) => setTimeout(resolve, term === 'old' ? 900 : 20));
    if (fixture.fail) throw new Error('Synthetic availability failure');
    if (url.pathname === '/api/languages')
        return json({
            languages: [
                {
                    language_code: 'en',
                    native_name: 'English',
                    english_name: 'English',
                    enabled: true,
                    is_default: true,
                },
                {
                    language_code: 'de',
                    native_name: 'Deutsch',
                    english_name: 'German',
                    enabled: true,
                    is_default: false,
                },
            ],
        });
    if (url.pathname === '/api/taxonomies/type/terms')
        return json([
            ...extraTypes,
            typeRow('book', 'Books'),
            typeRow('long', 'Records of international interfaith collaboration and religious freedom'),
            typeRow('video', 'Videos'),
            typeRow('private-only', 'Private-only resource'),
        ]);
    if (url.pathname === '/api/taxonomies/content_category/terms')
        return json([
            { id: 1, slug: 'ideas', name: 'Ideas', description: null, parent: 0, item_count: 0 },
            { id: 2, slug: 'history', name: 'History', description: null, parent: 1, item_count: 0 },
            {
                id: 4,
                slug: 'long',
                name: 'IntergenerationalCorrespondenceAndReligiousFreedomArchives',
                description: null,
                parent: 0,
                item_count: 0,
            },
            {
                id: 3,
                slug: 'unavailable',
                name: 'Unavailable subject',
                description: null,
                parent: 0,
                item_count: 0,
            },
        ]);
    if (url.pathname === '/api/items/facets') {
        const words = url.searchParams.get('author_search')?.toLowerCase();
        const chosen = url.searchParams.getAll('bibliographic_author_ids[]');
        const author = words
            ? people.filter(({ name }) => name.toLowerCase().includes(words))
            : people.filter(({ value }, place) => place < 12 || chosen.includes(value));
        if (words) return json({ type: [], content_category: [], language: [], author });
        return json({
            type:
                term === 'many'
                    ? [
                          'book',
                          'audio',
                          'article',
                          'video',
                          'periodical',
                          'audiobook',
                          'course',
                          'image',
                          'podcast',
                          'event',
                      ].map((value) => ({ value, count: 2 }))
                    : term === 'none'
                      ? []
                      : [
                            {
                                value: term === 'long' ? 'long' : term === 'old' ? 'video' : 'book',
                                count: 2,
                            },
                        ],
            content_category:
                term === 'none'
                    ? []
                    : [{ value: term === 'long' ? 'long' : 'history', count: 2 }],
            language: term === 'none' ? [] : [{ value: 'en', count: 2 }],
            author: term === 'none' ? [] : author,
        });
    }
    if (url.pathname === '/api/items') {
        const items =
            term === 'long' || term === 'many'
                ? [
                      {
                          id: 1,
                          slug: 'fixture-book',
                          title: 'Collected essays on freedom of belief',
                          description: 'A synthetic catalogue item for responsive layout checks.',
                          item_author: 'Example Author',
                          media_type: 'document',
                          terms: { type: [{ slug: 'book', name: 'Book' }] },
                      },
                      {
                          id: 2,
                          slug: 'fixture-second',
                          title: 'Correspondence across communities',
                          item_author: 'Example Editor',
                          media_type: 'document',
                      },
                  ]
                : [];
        return json(items, {
            'X-WP-TotalPages': term === 'long' ? '3' : '1',
            'X-WP-Total': String(items.length),
        });
    }
    return json([]);
};
/** Legacy alias callers are not part of current catalogue reads; fail clearly if reached. */
export default async function apiFetch(): Promise<never> {
    throw new Error('Catalogue fixtures now mock the native fetch transport.');
}

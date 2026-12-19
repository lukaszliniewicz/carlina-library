const query = new URLSearchParams(location.search);
const title = ['Freedom of Belief', 'A Conversation Across Communities', 'A longer title about the people and ideas that connect our communities', 'Collected essays', 'Listening together'];
const fixture = {
    fail: query.get('fail') === '1', requests: [] as any[], copied: [] as string[],
    items: Array.from({ length: query.has('large') ? 102 : 5 }, (_, index) => ({
        id: index + 1, title: title[index % 5], slug: `resource-${index + 1}`,
        permalink: `${location.origin}/library/item/resource-${index + 1}/`,
        description: '<p>Readings, conversations and practical perspectives from a diverse community.</p>',
        item_author: 'Alex Example', media_type: index % 2 ? 'video' : 'document',
        thumbnail_url: index === 2 ? '/missing-cover.png' : index % 2 ? '/video.svg' : '/book.svg',
        visibility: 'public', access_level: query.has('locked') ? 'members_only' : 'public', date_display: '2026',
        terms: { type: [{ name: index % 2 ? 'Video' : 'Book', slug: index % 2 ? 'video' : 'book' }] },
        versions: index === 0 ? [{ id: 11, file_type: 'application/pdf', source_type: 'media_library_id', version_role: 'main', readiness_status: 'ready', url: '/files/resource-1.pdf' }] : [],
        assets: index === 0 ? [{ id: 11, version_role: 'main', file_type: 'application/pdf', source_type: 'media_library_id', readiness_status: 'ready', url: '/files/resource-1.pdf' }] : [],
        content_summary: { readable: index === 0, watchable: index % 2 === 1, downloadable: index < 2 },
        capabilities: { read_content: index === 0, edit: false, delete: false, share: false },
    })),
};
(window as any).__embedFixture = fixture;
Object.defineProperty(navigator, 'clipboard', { value: { writeText: async (text: string) => { fixture.copied.push(text); } }, configurable: true });
const apiFetch = Object.assign(async (options: any) => {
    fixture.requests.push({ path: options.path, headers: options.headers });
    await new Promise(resolve => setTimeout(resolve, query.has('ssr') ? 500 : 10));
    if (options.signal?.aborted) throw new DOMException('Aborted', 'AbortError');
    const url = new URL(options.path, 'http://fixture/');
    if (url.pathname === '/items/1') return fixture.items[0];
    if (url.pathname === '/collections') return [{ id: 1, title: 'Ideas worth sharing', parent_id: 0, description: '' }];
    if (url.pathname.startsWith('/collections/')) {
        if (query.has('denied')) throw { data: { status: 403 } };
        return { id: 1, title: 'Ideas worth sharing', description: 'Books and conversations selected for this collection.', permalink: `${location.origin}/library/collection/ideas/`,
            display_mode: query.has('children') ? 'subcollections' : 'items',
            subcollections: [{ id: 2, title: 'Conversations', item_count: 5, permalink: '/library/collection/conversations/' }],
            items: query.has('children') || query.has('empty') ? [] : fixture.items.map(({ id, title }) => ({ id, title })),
        };
    }
    if (url.pathname === '/items') {
        if (fixture.fail) { fixture.fail = false; throw new Error('Synthetic failure'); }
        const ids = (url.searchParams.get('include') || '').split(',').map(Number);
        // The server may omit an item that has become inaccessible, and returns a different order.
        return fixture.items.filter(item => ids.includes(item.id) && item.id !== 50).reverse();
    }
    return [];
}, { use: () => {}, createNonceMiddleware: () => () => {} });
export default apiFetch;

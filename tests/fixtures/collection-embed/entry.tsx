import './api';
const query = new URLSearchParams(location.search);
(window as any).freeLibrarySettings = {
    rest_url: '/api/',
    rest_nonce: 'synthetic',
    is_logged_in: query.has('creator'),
    user_id: query.has('creator') ? 7 : 0,
    library_page_url: location.origin + '/library/',
    access_visibility: 'public',
    login_url: '/login',
    features: {},
};
const host = document.getElementById('embed')!;
if (query.has('item')) {
    host.classList.replace('free-library-embedded-collection', 'free-library-embedded-item');
    host.dataset.itemId = '1';
}
host.dataset.collectionId = '1';
host.dataset.display = query.get('display') || 'list';
host.dataset.view = query.get('view') || 'default';
host.dataset.width = query.get('width') || 'content';
host.dataset.limit = query.get('limit') || '';
host.dataset.itemIds = query.get('item_ids') || '';
host.dataset.shareToken = query.has('token') ? 'synthetic-collection-only' : '';
if (query.has('narrow')) host.style.width = '360px';
if (query.has('editorial')) {
    host.parentElement!.style.maxWidth = '720px';
    if (query.has('offset')) host.parentElement!.classList.add('offset-column');
}
if (query.has('creator')) {
    void Promise.all([
        import('@wordpress/element'),
        import('../../../src/components/manage/CollectionManager'),
        import('../../../src/contexts/SettingsContext'),
        import('../../../src/contexts/NotificationsContext'),
    ]).then(
        ([
            { createRoot },
            { default: CollectionManager },
            { SettingsProvider },
            { NotificationsProvider },
        ]) => {
            createRoot(host).render(
                <SettingsProvider settings={(window as any).freeLibrarySettings}>
                    <NotificationsProvider>
                        <CollectionManager />
                    </NotificationsProvider>
                </SettingsProvider>,
            );
        },
    );
} else {
    void import('../../../src/index');
}

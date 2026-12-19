import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, expect, test } from '@jest/globals';
import { MemoryRouter } from 'react-router-dom';
import CollectionCard from '../CollectionCard';
import type { WorkspaceCollection } from '../workspaceCollections';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const collection = (description: string): WorkspaceCollection => ({
    id: 5,
    title: 'Poems',
    slug: 'poems',
    description,
    visibility: 'private',
    display_mode: 'items',
    permalink: 'https://example.test/collection/poems/',
    date_created: null,
    date_modified: null,
    item_count: 2,
    item_ids: [1, 2],
    reading_summary: {
        progress_count: 0,
        saved_count: 0,
        annotation_counts: { bookmark: 0, highlight: 0, note: 0, citation: 0 },
        latest_activity_at: '',
    },
});

const host = document.createElement('div');
const root = createRoot(host);
afterEach(() => act(() => root.unmount()));

test('shows a collection description as text, not as escaped HTML', () => {
    document.body.appendChild(host);
    act(() =>
        root.render(
            <MemoryRouter>
                <CollectionCard
                    collection={collection('<p>A &amp; B</p><p>Second &lt;part&gt;</p>')}
                    viewUrl="https://example.test/collection/poems/"
                    internalUrl="/collection/poems"
                    isDeleting={false}
                    onEdit={() => {}}
                    onShare={null}
                    onDelete={() => {}}
                />
            </MemoryRouter>,
        ),
    );
    const description = [...host.querySelectorAll('p')]
        .map((node) => node.textContent)
        .find((value) => value?.includes('A & B'));
    expect(description).toBe('A & B Second <part>');
    expect(host.textContent).not.toContain('&amp;');
    host.remove();
});

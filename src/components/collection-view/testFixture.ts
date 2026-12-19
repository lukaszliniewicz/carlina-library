import type { ResponsiveImageData } from '../../types';

interface CollectionFixture {
    id: number | string;
    slug: string;
    title: string;
    description: string | null;
    display_mode: string | null;
    visibility: string | null;
    item_count: number;
    items: Array<{ id: number | string; title?: string }>;
    subcollections: Array<{
        id: number | string;
        slug: string;
        title: string;
        description: string | null;
        preview_images?: ResponsiveImageData[];
    }>;
    capabilities: { manage: boolean; share: boolean };
    preview_images: ResponsiveImageData[];
    thumbnail_image: ResponsiveImageData | null;
    thumbnail_url: string | null;
}

/** Synthetic normal detail output, matching the current PHP producer. */
export function collectionFixture(overrides: Partial<CollectionFixture> = {}): CollectionFixture {
    return {
        id: '11',
        slug: 'my-col',
        title: 'A collection',
        description: '',
        display_mode: 'items',
        visibility: 'public',
        item_count: 0,
        items: [],
        subcollections: [],
        capabilities: { manage: false, share: false },
        preview_images: [],
        thumbnail_image: null,
        thumbnail_url: null,
        ...overrides,
    };
}

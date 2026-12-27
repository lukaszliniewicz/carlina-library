/** What a link opens, as the server answers it. */
import apiFetch from '@wordpress/api-fetch';
import { shareTokenHeaders } from '../../hooks/useShareToken';
import type { SharedType } from './shareLinksClient';

export interface Shared {
    type: SharedType;
    ends_at: string | null;
    /** The day of the site on which it ends. */
    last_day: string | null;
    title: string;
    description: string;
    /** For a link to one work. */
    item: { slug: string } | null;
    /** For a collection or a list: the works it opens, as the cards of the catalogue. */
    items: { id: number }[];
    total: number;
}

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

export async function readShared(token: string, page: number): Promise<Shared> {
    const value = await apiFetch<unknown>({
        path: `shared${page > 1 ? `?page=${page}` : ''}`,
        headers: shareTokenHeaders(token),
    });
    if (
        !isRecord(value) ||
        typeof value.title !== 'string' ||
        !['item', 'collection', 'list'].includes(String(value.type)) ||
        (value.type === 'item' && !(isRecord(value.item) && typeof value.item.slug === 'string'))
    )
        throw new Error('Unexpected answer');
    const items = Array.isArray(value.items) ? value.items : [];
    return {
        ...(value as unknown as Shared),
        items: items.filter(
            (each): each is { id: number } => isRecord(each) && typeof each.id === 'number',
        ),
        total: typeof value.total === 'number' ? value.total : items.length,
    };
}

/** The links by which people without an account open one book, one collection or one list. */
import apiFetch from '@wordpress/api-fetch';

export type SharedType = 'item' | 'collection' | 'list';

export interface ShareLink {
    id: string;
    type: SharedType;
    object_id: number;
    title: string;
    name: string;
    by_name: string;
    mine: boolean;
    created_at: string;
    ends_at: string | null;
    /** The day of the site on which it ends. */
    last_day: string | null;
    ended_at: string | null;
    last_used_at: string | null;
    /** `over`: past its day. `resting`: what it opens is not published, or whoever made it may not share it any more. */
    state: 'open' | 'ended' | 'over' | 'resting';
}

/** What one object has. */
export interface ObjectLinks {
    links: ShareLink[];
    /** Whether a link from before links had names and an end still opens it. */
    earlier: boolean;
    may_create: boolean;
    /** Of a collection or a list: how much of it a link would show. */
    visible: { shown: number; of: number } | null;
}

/** Everybody's links, or one's own. */
export interface AllLinks {
    links: ShareLink[];
    total: number;
    page: number;
    per_page: number;
    earlier: { items: number; collections: number; lists: number } | null;
}

export interface NewLink {
    type: SharedType;
    id: number;
    name: string;
    /** The last day, `YYYY-MM-DD`; null for a link without an end. */
    ends_on: string | null;
}

const STATES = ['open', 'ended', 'over', 'resting'];

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

const isLink = (value: unknown): value is ShareLink =>
    isRecord(value) &&
    typeof value.id === 'string' &&
    typeof value.title === 'string' &&
    typeof value.name === 'string' &&
    STATES.includes(String(value.state));

/** The answer when it has the shape that is promised; anything else is a failure like any other. */
function links<T extends { links: ShareLink[] }>(value: unknown): T {
    if (!isRecord(value) || !Array.isArray(value.links) || !value.links.every(isLink))
        throw new Error('Unexpected answer');
    return value as unknown as T;
}

export const shareLinksClient = {
    of: async (type: SharedType, id: number): Promise<ObjectLinks> =>
        links(await apiFetch({ path: `share-links?type=${type}&id=${id}` })),
    all: async (page: number, onlyOpen: boolean): Promise<AllLinks> =>
        links(await apiFetch({ path: `share-links?page=${page}${onlyOpen ? '&state=open' : ''}` })),
    create: async (data: NewLink): Promise<{ link: ShareLink; url: string }> => {
        const answer = await apiFetch<unknown>({ path: 'share-links', method: 'POST', data });
        if (!isRecord(answer) || !isLink(answer.link) || typeof answer.url !== 'string')
            throw new Error('Unexpected answer');
        return { link: answer.link, url: answer.url };
    },
    end: (id: string): Promise<unknown> =>
        apiFetch({ path: `share-links/${id}`, method: 'DELETE' }),
    endEarlier: (type: SharedType, id: number): Promise<unknown> =>
        apiFetch({ path: `share-links/earlier?type=${type}&id=${id}`, method: 'DELETE' }),
};

export type ShareLinksClient = typeof shareLinksClient;

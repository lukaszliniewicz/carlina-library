/** What people keep to themselves, as an administrator may look at it (ADR-0226). */
import apiFetch from '@wordpress/api-fetch';

export interface PrivateWork {
    id: number;
    title: string;
    /** Null when the account is gone. */
    owner: { id: number; name: string } | null;
    /** Date and time in UTC. */
    added: string;
    /** How many people it is shared with by name, and whether a link to it was made. */
    people: number;
    link: boolean;
    mine: boolean;
    /** Not published yet, so nobody but its owner can open it. */
    draft: boolean;
    /** Its address, if whoever asks can open it now. */
    slug: string | null;
}
interface Left {
    works: number;
    collections: number;
}
export interface PrivateWorks {
    works: PrivateWork[];
    total: number;
    per_page: number;
    /** Whoever keeps something private, whatever is being shown. */
    owners: { id: number; name: string; works: number }[];
    /** What belongs to accounts that are gone. */
    without_owner: Left;
}
/** Whose works to list: everybody's, those without an owner, or those of one account. */
export type Whose = 'all' | 'nobody' | number;

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);
const isLeft = (value: unknown): value is Left =>
    isRecord(value) && typeof value.works === 'number' && typeof value.collections === 'number';
const isWork = (value: unknown): value is PrivateWork =>
    isRecord(value) &&
    typeof value.id === 'number' &&
    typeof value.title === 'string' &&
    (value.owner === null || (isRecord(value.owner) && typeof value.owner.name === 'string')) &&
    typeof value.added === 'string' &&
    typeof value.people === 'number' &&
    typeof value.link === 'boolean' &&
    typeof value.mine === 'boolean' &&
    typeof value.draft === 'boolean' &&
    (value.slug === null || typeof value.slug === 'string');
const isPage = (value: unknown): value is PrivateWorks =>
    isRecord(value) &&
    Array.isArray(value.works) &&
    value.works.every(isWork) &&
    typeof value.total === 'number' &&
    typeof value.per_page === 'number' &&
    Array.isArray(value.owners) &&
    value.owners.every(
        (owner) =>
            isRecord(owner) && typeof owner.name === 'string' && typeof owner.works === 'number',
    ) &&
    isLeft(value.without_owner);

const ask = async <T>(
    admit: (value: unknown) => value is T,
    path: string,
    data?: object,
): Promise<T> => {
    const answer = await apiFetch<unknown>({ path, ...(data ? { method: 'POST', data } : {}) });
    if (!admit(answer)) throw new Error('Unexpected answer');
    return answer;
};

export const privateWorksClient = {
    list: (whose: Whose, search: string, page: number) => {
        const query = new URLSearchParams({ page: String(page) });
        if (whose !== 'all') query.set('owner', whose === 'nobody' ? '0' : String(whose));
        if (search) query.set('search', search);
        return ask(isPage, `private-works?${query.toString()}`);
    },
    /** Become one of those whom the work is shared with. Its owner sees that. */
    letIn: (id: number) => ask(isWork, `private-works/${id}/access`, {}),
    /** Give what belongs to accounts that are gone to one that is there. */
    takeOver: (to: number) => ask(isLeft, 'private-works/owner', { to }),
};
export type PrivateWorksClient = typeof privateWorksClient;

import apiFetch from '@wordpress/api-fetch';
import { isWorkspaceRecord } from '../components/my-library/workspaceRecords';

export const COLLECTION_MEMBERSHIP_LIMIT = 200;

export interface CollectionItem {
    id: number;
    title: string;
}

export interface EditableCollection {
    id: number;
    title: string;
    description: string;
    visibility: 'private' | 'public';
    display_mode: 'items' | 'subcollections';
    permalink: string;
    sharing_token: string;
    items: CollectionItem[];
}

export interface MembershipIntent {
    add_item_ids: number[];
    remove_item_ids: number[];
}

export interface MembershipReceipt extends MembershipIntent {
    id: number;
    added_count: number;
    removed_count: number;
    changed: boolean;
}

export class CollectionMembershipFollowupError extends Error {
    constructor(readonly receipt: MembershipReceipt) {
        super('Collection members were saved, but the catalogue refresh is incomplete.');
    }
}

const isId = (value: unknown): value is number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value > 0;
const storedId = (value: unknown): number | null => {
    if (isId(value)) return value;
    if (typeof value === 'string' && /^[1-9]\d*$/.test(value) && isId(Number(value)))
        return Number(value);
    return null;
};
const invalidResponse = () => new Error('Invalid collection response.');

export function readCollectionItems(value: unknown): CollectionItem[] {
    if (!Array.isArray(value)) throw invalidResponse();
    const ids = new Set<number>();
    return value.map((entry) => {
        if (!isWorkspaceRecord(entry)) throw invalidResponse();
        const id = storedId(entry.id);
        if (id === null || ids.has(id) || typeof entry.title !== 'string') throw invalidResponse();
        ids.add(id);
        return { id, title: entry.title };
    });
}

/** A filtered direct projection is editable; ordinary flattened detail is not. */
export function readEditableCollection(value: unknown, id: number): EditableCollection {
    if (
        !isWorkspaceRecord(value) ||
        storedId(value.id) !== id ||
        value.item_scope !== 'direct' ||
        value.can_manage !== true ||
        typeof value.title !== 'string' ||
        typeof value.description !== 'string' ||
        (value.visibility !== 'private' && value.visibility !== 'public') ||
        (value.display_mode !== 'items' && value.display_mode !== 'subcollections') ||
        (value.permalink !== undefined && typeof value.permalink !== 'string') ||
        (value.sharing_token !== undefined &&
            value.sharing_token !== null &&
            typeof value.sharing_token !== 'string')
    )
        throw invalidResponse();
    return {
        id,
        title: value.title,
        description: value.description,
        visibility: value.visibility,
        display_mode: value.display_mode,
        permalink: value.permalink ?? '',
        sharing_token: value.sharing_token ?? '',
        items: readCollectionItems(value.items),
    };
}

export function collectionMembershipIntent(
    initial: readonly CollectionItem[],
    selected: readonly CollectionItem[],
): MembershipIntent {
    const previous = new Set(initial.map((item) => item.id));
    const next = new Set(selected.map((item) => item.id));
    return {
        add_item_ids: [...next].filter((id) => !previous.has(id)).sort((a, b) => a - b),
        remove_item_ids: [...previous].filter((id) => !next.has(id)).sort((a, b) => a - b),
    };
}

/** Submit only explicit pair intents; never reconstruct hidden or descendant membership. */
export async function mutateCollectionMembership(
    id: number,
    intent: MembershipIntent,
    signal: AbortSignal,
): Promise<MembershipReceipt> {
    const add = [...new Set(intent.add_item_ids)].sort((a, b) => a - b);
    const remove = [...new Set(intent.remove_item_ids)].sort((a, b) => a - b);
    if (
        !isId(id) ||
        intent.add_item_ids.length + intent.remove_item_ids.length > COLLECTION_MEMBERSHIP_LIMIT ||
        !add.every(isId) ||
        !remove.every(isId) ||
        add.some((itemId) => remove.includes(itemId))
    )
        throw new Error('Invalid collection membership intent.');
    let result: unknown;
    try {
        result = await apiFetch<unknown>({
            path: `collections/${id}/items`,
            method: 'PATCH',
            data: { add_item_ids: add, remove_item_ids: remove },
            signal,
        });
    } catch (error) {
        if (
            isWorkspaceRecord(error) &&
            error.code === 'collection_membership_committed_cache_failed' &&
            isWorkspaceRecord(error.data) &&
            error.data.membership_committed === true
        ) {
            throw new CollectionMembershipFollowupError(
                readReceipt(error.data.receipt, id, add, remove),
            );
        }
        throw error;
    }
    return readReceipt(result, id, add, remove);
}

function readReceipt(
    result: unknown,
    id: number,
    add: number[],
    remove: number[],
): MembershipReceipt {
    if (
        !isWorkspaceRecord(result) ||
        result.id !== id ||
        !Array.isArray(result.add_item_ids) ||
        !Array.isArray(result.remove_item_ids) ||
        result.add_item_ids.length !== add.length ||
        result.remove_item_ids.length !== remove.length ||
        !result.add_item_ids.every((value, index) => value === add[index]) ||
        !result.remove_item_ids.every((value, index) => value === remove[index]) ||
        typeof result.added_count !== 'number' ||
        !Number.isSafeInteger(result.added_count) ||
        result.added_count < 0 ||
        result.added_count > add.length ||
        typeof result.removed_count !== 'number' ||
        !Number.isSafeInteger(result.removed_count) ||
        result.removed_count < 0 ||
        result.removed_count > remove.length ||
        result.changed !== result.added_count + result.removed_count > 0
    )
        throw invalidResponse();
    return result as unknown as MembershipReceipt;
}

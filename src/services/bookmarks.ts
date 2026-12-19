import apiFetch from '@wordpress/api-fetch';
import { isWorkspaceRecord, readBookmarkIds } from '../components/my-library/workspaceRecords';

export const BOOKMARKS_CHANGED = 'free-library:bookmarks-changed';
export interface BookmarkChange {
    userId: number;
    itemId: number;
    isBookmarked: boolean | null;
}

export function isBookmarkChange(value: unknown): value is BookmarkChange {
    return (
        isWorkspaceRecord(value) &&
        Number.isSafeInteger(value.userId) &&
        Number(value.userId) > 0 &&
        Number.isSafeInteger(value.itemId) &&
        Number(value.itemId) > 0 &&
        (typeof value.isBookmarked === 'boolean' || value.isBookmarked === null)
    );
}

export function announceBookmarkChange(change: BookmarkChange): void {
    window.dispatchEvent(new CustomEvent<BookmarkChange>(BOOKMARKS_CHANGED, { detail: change }));
}

export async function setBookmarkState(
    itemId: number,
    isBookmarked: boolean,
    signal: AbortSignal,
): Promise<boolean> {
    const response = await apiFetch<unknown>({
        path: `users/me/bookmarks/${itemId}`,
        method: 'PUT',
        data: { is_bookmarked: isBookmarked },
        signal,
    });
    if (
        !isWorkspaceRecord(response) ||
        response.item_id !== itemId ||
        response.is_bookmarked !== isBookmarked
    ) {
        throw new Error('Invalid bookmark response.');
    }
    return response.is_bookmarked;
}

export async function readBookmarkState(
    userId: number,
    itemId: number,
    signal: AbortSignal,
): Promise<boolean> {
    return readBookmarkIds(
        await apiFetch<unknown>({ path: `users/${userId}/bookmarks`, signal }),
    ).includes(itemId);
}

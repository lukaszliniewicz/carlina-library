import { isWorkspaceRecord } from '../components/my-library/workspaceRecords';

/** What became of the message that somebody was given access; null when none is known. */
export type Notice = 'sent' | 'waiting' | 'failed' | null;

const readNotice = (value: unknown): Notice =>
    value === 'sent' || value === 'waiting' || value === 'failed' ? value : null;

export interface SharingDetails {
    visibility: string | null;
    sharing_token: string | null;
    shared_users: { id: number; name: string; avatar: string; notice: Notice }[];
}

/** Validate access metadata before it can supply a link or recipient action. */
export function readSharingDetails(
    value: unknown,
    entityType: 'item' | 'collection',
    id: number,
): SharingDetails {
    if (
        !isWorkspaceRecord(value) ||
        value.code !== undefined ||
        (entityType === 'collection' && value.id !== id) ||
        (value.id !== undefined && value.id !== id && value.id !== String(id)) ||
        (value.visibility !== null && typeof value.visibility !== 'string') ||
        (value.sharing_token !== null && typeof value.sharing_token !== 'string') ||
        !Array.isArray(value.shared_users)
    )
        throw new Error('Invalid sharing details.');
    const users: SharingDetails['shared_users'] = [];
    const seen = new Set<number>();
    for (const user of value.shared_users) {
        if (
            !isWorkspaceRecord(user) ||
            typeof user.id !== 'number' ||
            !Number.isSafeInteger(user.id) ||
            user.id <= 0 ||
            seen.has(user.id) ||
            typeof user.name !== 'string' ||
            (user.avatar !== undefined &&
                user.avatar !== null &&
                user.avatar !== false &&
                typeof user.avatar !== 'string')
        )
            throw new Error('Invalid sharing recipient.');
        seen.add(user.id);
        users.push({
            id: user.id,
            name: user.name,
            avatar: typeof user.avatar === 'string' ? user.avatar : '',
            notice: readNotice(user.notice),
        });
    }
    return {
        visibility: value.visibility,
        sharing_token: value.sharing_token,
        shared_users: users,
    };
}

/** Only exact, noncontradictory collection receipts establish a known commit. */
export function isSharingFollowupFailure(error: unknown, id: number, visibility: boolean): boolean {
    if (!isWorkspaceRecord(error) || !isWorkspaceRecord(error.data)) return false;
    const allowed = visibility
        ? (error.code === 'collection_update_committed_cache_failed' ||
              error.code === 'collection_update_committed_read_failed') &&
          error.data.update_committed === true
        : error.code === 'collection_sharing_committed_read_failed' &&
          error.data.sharing_committed === true;
    return (
        allowed &&
        error.data.status === 500 &&
        error.data.id === id &&
        error.data.transaction_outcome === undefined
    );
}

import { useCallback, useEffect, useMemo } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { shareTokenHeaders } from '../../hooks/useShareToken';
import { forgetCachedVersion } from './readerBookCache';
import { readReaderPayload, type ReaderPayload } from './readerPayload';
import { readerMetadataPath } from './readerRequestPath';
import type { ReaderLoadOwner } from './useReaderPayload';

/** What a document engine needs, beyond its link, to load the file well. */
export interface ReaderAssetSource {
    versionId: number;
    contentKey: string | null;
    fileSize: number | null;
    /**
     * A private item, or any book read through a share token, is never stored
     * in the browser or read from it, and this person's earlier copies of the
     * version are removed. Members-only and encrypted books are stored.
     */
    storable: boolean;
    /** A fresh link to the same bytes, asked of the server again; the engine stays mounted. */
    renewAssetUrl: () => Promise<string>;
}

export function useReaderAssetSource({
    owner,
    payload,
    shareToken,
    nonce,
}: {
    owner: ReaderLoadOwner | null;
    payload: ReaderPayload | null;
    shareToken: string;
    nonce: string;
}): ReaderAssetSource | null {
    // Primitive fields only: an unrelated payload update must not reload the book.
    const versionId = payload?.version.id ?? 0;
    const itemId = payload?.item.id ?? 0;
    const courseId = payload?.reading_context?.course_id;
    const contentKey = payload?.version.content_key ?? null;
    const fileSize = payload?.version.file_size ?? null;
    const privateItem = payload?.item.visibility === 'private';
    const storable = !shareToken && !privateItem;

    // A book kept while it was public must not be served once it is private.
    useEffect(() => {
        if (owner && versionId > 0 && !storable) void forgetCachedVersion(versionId);
    }, [owner, versionId, storable]);

    const renewAssetUrl = useCallback(async () => {
        if (!owner?.isCurrent() || versionId < 1) throw new Error('reader_asset_retired');
        const response = await apiFetch<unknown>({
            path: readerMetadataPath(versionId, { assetRefresh: Date.now(), courseId }),
            headers: { ...shareTokenHeaders(shareToken), 'X-WP-Nonce': nonce },
        });
        if (!owner.isCurrent()) throw new Error('reader_asset_retired');
        const fresh = readReaderPayload(response, versionId, courseId);
        // A renewed link must lead to the same bytes; otherwise the reader reopens.
        if (fresh.item.id !== itemId || (fresh.version.content_key ?? null) !== contentKey)
            throw new Error('reader_asset_changed');
        return fresh.asset_url;
    }, [owner, versionId, itemId, courseId, contentKey, shareToken, nonce]);

    return useMemo(
        () =>
            owner && versionId > 0
                ? {
                      versionId,
                      contentKey,
                      fileSize,
                      storable,
                      renewAssetUrl,
                  }
                : null,
        [owner, versionId, contentKey, fileSize, storable, renewAssetUrl],
    );
}

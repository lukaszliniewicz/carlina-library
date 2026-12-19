import { isCatalogueSeedFresh } from './catalogueNavigation';
import { slugSegment } from './itemPath';
import { isRecord } from './records';

interface ItemPreloadRequest {
    slug: string | undefined;
    /** The language the item read will ask for; '' when it asks for none. */
    requestedLanguage: string;
    signedIn: boolean;
    shareToken: string;
    now: number;
}

/**
 * The item read the server made for this page, when it is the read the client
 * is about to make.
 *
 * Only an anonymous first view qualifies: the same slug, the same requested
 * language, no share credential, and a read whose expiring links are still
 * good. Anything else returns null and the client reads the item itself. The
 * preload is used once: a later visit to the page in the same document reads
 * the item again, so it never shows a copy that has gone stale meanwhile.
 */
export function readItemPreload(state: unknown, request: ItemPreloadRequest): unknown {
    if (request.signedIn || request.shareToken !== '' || !request.slug || !isRecord(state))
        return null;
    const { params, item_read: meta, data } = state;
    if (
        state.route !== 'item' ||
        !isRecord(params) ||
        typeof params.slug !== 'string' ||
        slugSegment(params.slug) !== slugSegment(request.slug) ||
        !isRecord(meta) ||
        meta.requested_language !== request.requestedLanguage ||
        !Number.isSafeInteger(meta.fresh_until) ||
        !isCatalogueSeedFresh({ fresh_until: meta.fresh_until as number }, request.now) ||
        !isRecord(data) ||
        typeof data.slug !== 'string' ||
        slugSegment(data.slug) !== slugSegment(request.slug)
    )
        return null;
    Reflect.deleteProperty(state, 'item_read');
    return data;
}

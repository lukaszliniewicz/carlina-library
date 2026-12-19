import { isRecord as record } from '../../utils/records';

/** Coordinator-only display cells. Action hints never grant operation authority. */
export function readItemDetailFields(value: unknown): {
    readonly slug: string;
    readonly description: string;
    readonly visibility: 'public' | 'private' | '';
    readonly canShare: boolean;
    readonly canEdit: boolean;
} {
    const item = record(value) ? value : {};
    const capabilities = record(item.capabilities) ? item.capabilities : null;
    const validCapabilities =
        item.capabilities === undefined || item.capabilities === null || capabilities !== null;
    return {
        slug: typeof item.slug === 'string' ? item.slug : '',
        // The server owns redaction/sanitization; this boundary admits only markup text.
        description: typeof item.description === 'string' ? item.description : '',
        visibility:
            item.visibility === 'public' || item.visibility === 'private' ? item.visibility : '',
        canShare: validCapabilities && (capabilities?.share ?? item.can_share) === true,
        canEdit: validCapabilities && (capabilities?.edit ?? item.can_edit) === true,
    };
}

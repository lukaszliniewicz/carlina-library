import { isRecord as record } from '../../utils/records';
import { readMediaDeliveryUrl } from '../../utils/mediaDeliveryUrl';

interface ContentSummary {
    readonly readable: boolean;
    readonly watchable: boolean;
    readonly downloadable: boolean;
}
export interface ItemActionPresentation {
    readonly id: number;
    readonly title: string;
    readonly slug: string;
    readonly permalink: string;
    readonly language: string;
    readonly summary: ContentSummary;
}
export interface ItemActionState {
    readonly bookmarked: boolean;
    readonly highlighted: boolean;
    readonly visibility: 'public' | 'private' | '';
}
const invalid = (): never => {
    throw new Error('Invalid item action presentation.');
};
const text = (value: unknown): string =>
    value === undefined || value === null ? '' : typeof value === 'string' ? value : invalid();
const optionalFlag = (value: unknown): boolean =>
    value === undefined ? false : typeof value === 'boolean' ? value : invalid();
const noSummary: ContentSummary = Object.freeze({
    readable: false,
    watchable: false,
    downloadable: false,
});

/** Consumed item identity and action hints, independent of file or command authority. */
export function readItemActionPresentation(value: unknown): ItemActionPresentation {
    if (
        !record(value) ||
        typeof value.id !== 'number' ||
        !Number.isSafeInteger(value.id) ||
        value.id <= 0 ||
        typeof value.title !== 'string'
    )
        return invalid();
    const permalink = text(value.permalink);
    if (permalink && !readMediaDeliveryUrl(permalink)) return invalid();
    let summary = noSummary;
    if (value.content_summary !== undefined) {
        const fields = value.content_summary;
        if (
            !record(fields) ||
            typeof fields.readable !== 'boolean' ||
            typeof fields.watchable !== 'boolean' ||
            typeof fields.downloadable !== 'boolean'
        )
            return invalid();
        summary = Object.freeze({
            readable: fields.readable,
            watchable: fields.watchable,
            downloadable: fields.downloadable,
        });
    }
    return Object.freeze({
        id: value.id,
        title: value.title,
        slug: text(value.slug),
        permalink,
        language: typeof value.language_code === 'string' ? value.language_code : '',
        summary,
    });
}

/** Card-only optional state; the sidebar does not consume these fields. */
export function readItemActionState(value: unknown): ItemActionState {
    if (!record(value)) return invalid();
    const visibility = value.visibility;
    if (
        visibility !== undefined &&
        visibility !== null &&
        visibility !== 'public' &&
        visibility !== 'private'
    )
        return invalid();
    return Object.freeze({
        bookmarked: optionalFlag(value.is_bookmarked),
        highlighted: optionalFlag(value.is_highlighted),
        visibility: visibility ?? '',
    });
}

import type { RecommendationPresentation, ResponsiveImageData } from '../types';
import { readLibraryThumbnail } from './itemListRecords';
import { readKeptWork, type KeptWork } from './keptWork';
import { readMediaDeliveryUrl } from './mediaDeliveryUrl';
import { getEditorialRecommendation } from './recommendations';
import { isRecord } from './records';
import { typeLabel as displayTypeLabel } from './typeLabels';

interface CardCredit {
    readonly name: string;
    readonly display_name: string;
    readonly role: string;
}
interface ItemCardPresentation {
    readonly id: number;
    readonly title: string;
    readonly description: string;
    readonly slug: string;
    readonly permalink: string;
    readonly libraryPermalink: string;
    readonly isPrivate: boolean;
    /** Who sees it, where people have books of their own; null where nobody says. */
    readonly kept: KeptWork | null;
    readonly isDraft: boolean;
    readonly mediaType: string;
    readonly author: string;
    readonly date: string;
    readonly typeLabel: string;
    readonly credits: readonly CardCredit[];
    readonly languages: readonly string[];
    readonly thumbnailImage: ResponsiveImageData | null;
    readonly thumbnailUrl: string | null;
    readonly editorial: RecommendationPresentation | null;
}
const invalid = (): never => {
    throw new Error('Invalid item card response.');
};
const text = (value: unknown): string =>
    value === undefined || value === null ? '' : typeof value === 'string' ? value : invalid();
const target = (value: unknown): string => {
    const received = text(value);
    if (!received) return '';
    return readMediaDeliveryUrl(received) ?? invalid();
};

/** View-root cells only; actions/media retain their existing independent readers. */
export function readItemCardPresentation(
    value: unknown,
    showLanguages = false,
): ItemCardPresentation {
    if (
        !isRecord(value) ||
        typeof value.id !== 'number' ||
        !Number.isSafeInteger(value.id) ||
        value.id <= 0 ||
        typeof value.title !== 'string'
    )
        return invalid();
    if (value.is_recommendation !== undefined && typeof value.is_recommendation !== 'boolean')
        return invalid();
    const visibility = value.visibility;
    if (
        visibility !== undefined &&
        visibility !== null &&
        visibility !== 'public' &&
        visibility !== 'private'
    )
        return invalid();
    const editorial = getEditorialRecommendation(value);
    if (value.is_recommendation === true && value.recommendation_kind === 'editorial' && !editorial)
        return invalid();

    const credits: CardCredit[] = [];
    if (value.authors_full !== undefined && value.authors_full !== null) {
        if (!Array.isArray(value.authors_full)) return invalid();
        const rows: readonly unknown[] = value.authors_full;
        for (const row of rows) {
            if (!isRecord(row)) return invalid();
            credits.push({
                name: text(row.name),
                display_name: text(row.display_name),
                role: text(row.role),
            });
        }
    }
    let cardTypeLabel = '';
    const terms = value.terms;
    if (terms !== undefined && terms !== null && !(Array.isArray(terms) && terms.length === 0)) {
        if (!isRecord(terms)) return invalid();
        if (terms.type !== undefined && terms.type !== null) {
            if (!Array.isArray(terms.type)) return invalid();
            const first: unknown = terms.type[0];
            if (first !== undefined) {
                if (!isRecord(first) || typeof first.name !== 'string') return invalid();
                cardTypeLabel = displayTypeLabel({
                    slug: typeof first.slug === 'string' ? first.slug : undefined,
                    name: first.name,
                });
            }
        }
    }
    const languages: string[] = [];
    if (showLanguages && value.resource_languages !== undefined) {
        if (!Array.isArray(value.resource_languages)) return invalid();
        const seen = new Set<string>();
        const rows: readonly unknown[] = value.resource_languages;
        for (const code of rows) {
            if (typeof code !== 'string' || !code || code.trim() !== code || seen.has(code))
                return invalid();
            seen.add(code);
            languages.push(code);
        }
    }
    const receivedImage = readLibraryThumbnail(value.thumbnail_image);
    const thumbnailImage =
        receivedImage && readMediaDeliveryUrl(receivedImage.src) ? receivedImage : null;
    return {
        id: value.id,
        title: value.title,
        description: text(value.description),
        slug: text(value.slug),
        permalink: target(value.permalink),
        libraryPermalink: target(value.library_permalink),
        isPrivate: visibility === 'private',
        kept: readKeptWork(value.kept),
        isDraft: value.status === 'draft',
        mediaType: text(value.media_type) || 'document',
        author: text(value.item_author),
        date: text(value.date_display).trim(),
        typeLabel: cardTypeLabel,
        credits,
        languages,
        thumbnailImage,
        thumbnailUrl: thumbnailImage?.src || readMediaDeliveryUrl(value.thumbnail_url),
        editorial,
    };
}

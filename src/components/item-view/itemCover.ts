import { isRecord as record } from '../../utils/records';
import { readMediaDeliveryUrl } from '../../utils/mediaDeliveryUrl';
import type { ItemHeaderPresentation } from './itemHeader';

export interface ItemCoverPresentation {
    readonly artwork: string | null;
    readonly typeName: string;
    readonly typeSlug: string;
    readonly editorial: boolean;
    readonly jacket: Readonly<{
        id: number;
        title: string;
        item_author: string;
        date_display: string;
        authors_full: readonly Readonly<{ name: string; role: string }>[];
    }>;
}

const invalid = (): never => {
    throw new Error('Invalid item cover response.');
};
const text = (value: unknown): string =>
    value === undefined || value === null ? '' : typeof value === 'string' ? value : invalid();
const image = (value: unknown): string | null => {
    if (value !== undefined && value !== null && value !== false && typeof value !== 'string')
        return invalid();
    return readMediaDeliveryUrl(value);
};

/** Cover presentation shares admitted credits, never WordPress ownership or retired date fields. */
export function readItemCover(
    value: unknown,
    header: ItemHeaderPresentation,
): ItemCoverPresentation {
    if (
        !record(value) ||
        typeof value.id !== 'number' ||
        !Number.isSafeInteger(value.id) ||
        value.id <= 0
    )
        return invalid();
    let type: Record<string, unknown> | undefined;
    if (
        value.terms !== undefined &&
        value.terms !== null &&
        !(Array.isArray(value.terms) && value.terms.length === 0)
    ) {
        if (!record(value.terms)) return invalid();
        if (value.terms.type !== undefined) {
            if (!Array.isArray(value.terms.type)) return invalid();
            const first: unknown = value.terms.type[0];
            if (first !== undefined) {
                if (!record(first)) return invalid();
                type = first;
            }
        }
    }
    return {
        artwork: image(value.cover_url) || image(value.thumbnail_url),
        typeName: text(type?.name),
        typeSlug: text(type?.slug),
        editorial: header.editorial !== null,
        jacket: {
            id: value.id,
            title: header.title,
            item_author: header.fallbackCredit,
            date_display: text(value.date_display),
            authors_full: header.credits.map((credit) => ({
                name: credit.name,
                role: credit.role,
            })),
        },
    };
}

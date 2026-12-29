import { readMediaDeliveryUrl } from './mediaDeliveryUrl';
import { isRecord } from './records';

export type HighlightMode = 'carousel' | 'cards';
export interface HighlightSettings {
    enabled: boolean;
    mode: HighlightMode;
    limit: number;
}

/** Fields consumed by curation; card and file projections keep their own readers. */
export interface HighlightItem extends Record<string, unknown> {
    id: number;
    title: string;
    thumbnail_url: string | null;
    item_author: string;
    is_highlighted: boolean;
    highlight_unavailable: boolean;
    capabilities: { highlight: boolean };
}

export interface HighlightsResponse {
    settings: HighlightSettings;
    items: HighlightItem[];
}

const invalid = (): never => {
    throw new Error('Invalid highlights response.');
};
const flag = (value: unknown): boolean =>
    value === undefined ? false : typeof value === 'boolean' ? value : invalid();

export function readHighlightSettings(value: unknown): HighlightSettings {
    if (
        !isRecord(value) ||
        typeof value.enabled !== 'boolean' ||
        (value.mode !== 'carousel' && value.mode !== 'cards') ||
        typeof value.limit !== 'number' ||
        !Number.isSafeInteger(value.limit) ||
        value.limit < 1 ||
        value.limit > 24
    )
        return invalid();
    return { enabled: value.enabled, mode: value.mode, limit: value.limit };
}

function readItems(value: unknown, maximum: number, allowUnavailable: boolean): HighlightItem[] {
    if (!Array.isArray(value) || value.length > maximum) return invalid();
    const items: HighlightItem[] = [];
    const ids = new Set<number>();
    for (const row of value) {
        if (
            !isRecord(row) ||
            typeof row.id !== 'number' ||
            !Number.isSafeInteger(row.id) ||
            row.id <= 0 ||
            ids.has(row.id) ||
            typeof row.title !== 'string'
        )
            return invalid();
        ids.add(row.id);
        const highlighted = flag(row.is_highlighted);
        const unavailable = flag(row.highlight_unavailable);
        const capabilities = row.capabilities;
        if (capabilities !== undefined && capabilities !== null && !isRecord(capabilities))
            return invalid();
        const highlight = flag(capabilities?.highlight);
        if (unavailable && (!allowUnavailable || !highlighted || !highlight)) return invalid();
        if (
            row.item_author !== undefined &&
            row.item_author !== null &&
            typeof row.item_author !== 'string'
        )
            return invalid();
        const thumbnail = readMediaDeliveryUrl(row.thumbnail_url);
        items.push({
            ...row,
            id: row.id,
            title: row.title,
            thumbnail_url: thumbnail,
            item_author: row.item_author ?? '',
            is_highlighted: highlighted,
            highlight_unavailable: unavailable,
            capabilities: { ...capabilities, highlight },
        });
    }
    return items;
}

/** The server registry is bounded to 100; only edit responses contain placeholders. */
export function readHighlightsResponse(value: unknown, edit = false): HighlightsResponse {
    if (!isRecord(value)) return invalid();
    return {
        settings: readHighlightSettings(value.settings),
        items: readItems(value.items, 100, edit),
    };
}

/** The manager requests one twelve-result search page; only exact hints offer Add. */
export function readHighlightSearchResults(value: unknown): HighlightItem[] {
    return readItems(value, 12, false).filter((item) => item.capabilities.highlight);
}

/** Whether this library shows highlights at all; where it does not, nothing speaks of them. */
export const highlightsAreOn = (settings: unknown): boolean =>
    isRecord(settings) && settings.enabled === true;

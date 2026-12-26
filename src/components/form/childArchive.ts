import { resolveChronologyFields, sortChildItems } from '../../utils/sorting';

export const CHILD_ARCHIVE_PAGE_SIZE = 100;
const invalid = (): never => {
    throw new Error('Invalid child archive response.');
};
const record = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);
const identity = (value: unknown): value is number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value > 0;
const menuOrder = (value: unknown): number => {
    const number =
        typeof value === 'string' && /^(?:0|-[1-9]\d*|[1-9]\d*)$/.test(value)
            ? Number(value)
            : value;
    return typeof number === 'number' &&
        Number.isInteger(number) &&
        number >= -2147483648 &&
        number <= 2147483647
        ? number
        : invalid();
};
const total = (value: string | null): number => {
    if (value === null || !/^(?:0|[1-9]\d*)$/.test(value)) return invalid();
    const number = Number(value);
    return Number.isSafeInteger(number) ? number : invalid();
};

export type ChildArchiveStatus = 'publish' | 'draft' | 'pending';

export interface ChildArchiveItem {
    readonly id: number;
    readonly title: string;
    readonly date: string;
    readonly volume: string;
    readonly number: string;
    readonly menuOrder: number;
    readonly canEdit: boolean;
    readonly status: ChildArchiveStatus;
}
interface ChildArchivePage {
    readonly total: number;
    readonly pages: number;
    readonly items: readonly ChildArchiveItem[];
}

/** Native pages remain incomplete until their exact census and stable ordering agree. */
const childStatus = (value: unknown): ChildArchiveStatus =>
    value === 'publish' || value === 'draft' || value === 'pending' ? value : invalid();

export function readChildArchivePage(
    response: { data: unknown; headers: Readonly<Pick<Headers, 'get'>> },
    parentId: number,
    type: string,
    page: number,
    expectedStatus?: ChildArchiveStatus,
): ChildArchivePage {
    const count = total(response.headers.get('X-WP-Total'));
    const pages = total(response.headers.get('X-WP-TotalPages'));
    if (
        !identity(parentId) ||
        !type.trim() ||
        !Number.isSafeInteger(page) ||
        page < 1 ||
        pages !== Math.ceil(count / CHILD_ARCHIVE_PAGE_SIZE) ||
        page > Math.max(pages, 1) ||
        !Array.isArray(response.data) ||
        response.data.length !==
            Math.min(
                CHILD_ARCHIVE_PAGE_SIZE,
                Math.max(0, count - (page - 1) * CHILD_ARCHIVE_PAGE_SIZE),
            )
    )
        return invalid();
    const ids = new Set<number>();
    const items = response.data.map((row: unknown): ChildArchiveItem => {
        if (
            !record(row) ||
            !identity(row.id) ||
            ids.has(row.id) ||
            row.parent_id !== parentId ||
            typeof row.title !== 'string' ||
            typeof row.date_display !== 'string' ||
            !record(row.capabilities) ||
            typeof row.capabilities.edit !== 'boolean' ||
            !record(row.terms) ||
            !Array.isArray(row.terms.type) ||
            !row.terms.type.every(
                (term: unknown) => record(term) && typeof term.slug === 'string',
            ) ||
            !row.terms.type.some((term: unknown) => record(term) && term.slug === type)
        )
            return invalid();
        const status = childStatus(row.status);
        if (expectedStatus !== undefined && status !== expectedStatus) return invalid();
        ids.add(row.id);
        return Object.freeze({
            id: row.id,
            title: row.title,
            date: row.date_display,
            volume: typeof row.part_detail_1 === 'string' ? row.part_detail_1 : '',
            number: typeof row.part_detail_2 === 'string' ? row.part_detail_2 : '',
            menuOrder: menuOrder(row.menu_order),
            canEdit: row.capabilities.edit,
            status,
        });
    });
    if (items.some((item, index) => index > 0 && !childArchivePrecedes(items[index - 1]!, item)))
        return invalid();
    return Object.freeze({ total: count, pages, items: Object.freeze(items) });
}

/** The current native query uses the item ID as its menu-order tie breaker. */
export function childArchivePrecedes(left: ChildArchiveItem, right: ChildArchiveItem): boolean {
    return (
        left.menuOrder < right.menuOrder ||
        (left.menuOrder === right.menuOrder && left.id < right.id)
    );
}

/** Issues that nobody has put in order stand as readers see them: by year, volume and number. */
export function arrangeChildArchive(
    items: readonly ChildArchiveItem[],
    type: string,
): readonly ChildArchiveItem[] {
    if (
        !['periodical-issue', 'issue'].includes(type) ||
        items.some(({ menuOrder: order }) => order !== items[0]?.menuOrder)
    )
        return items;
    return sortChildItems(items, 'chronology', 'asc', resolveChronologyFields(), (item, key) =>
        key === 'date' ? item.date : key === 'issue' ? item.number : item.volume,
    );
}

/** Only the complete native stored postimage acknowledges the captured order. */
export function readChildArchiveOrder(
    value: unknown,
    parentId: number,
    proposed: readonly ChildArchiveItem[],
): readonly ChildArchiveItem[] {
    if (!record(value) || !Array.isArray(value.items) || value.items.length !== proposed.length)
        return invalid();
    const rows = value.items;
    return Object.freeze(
        proposed.map((item, index) => {
            const row: unknown = rows[index];
            if (
                !record(row) ||
                row.id !== item.id ||
                row.parent_id !== parentId ||
                row.menu_order !== index + 1
            )
                return invalid();
            return Object.freeze({ ...item, menuOrder: row.menu_order });
        }),
    );
}

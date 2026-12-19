import { isRecord as record } from '../../utils/records';
import type { EditorSession } from '../../utils/editorSession';

export interface ItemOutlineRequest {
    readonly id: number;
    readonly language: string;
    readonly shareToken: string;
    readonly restUrl: string;
    readonly session: Readonly<EditorSession>;
    readonly current: () => boolean;
    readonly refuseSession: () => void;
}

interface ItemOutlineNode {
    readonly id: number;
    readonly title: string;
    readonly slug: string;
    readonly typeName: string;
    readonly typeSlug: string;
    readonly kind: 'structure' | 'auxiliary';
}

export interface ItemOutlinePage {
    readonly items: readonly ItemOutlineNode[];
    readonly nextCursor: string | null;
}

const invalid = (): never => {
    throw new Error('Invalid item outline response.');
};
const identity = (value: unknown): value is number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value > 0;

/** Admit one finite metadata page independently from complete item/editor envelopes. */
export function readItemOutlinePage(
    value: unknown,
    parentId: number,
    perPage: number,
): ItemOutlinePage {
    if (
        !record(value) ||
        value.schema !== 'free-library.item-outline.v1' ||
        value.parent_id !== parentId ||
        !identity(parentId) ||
        !Number.isInteger(perPage) ||
        perPage < 1 ||
        perPage > 100 ||
        !Array.isArray(value.items) ||
        value.items.length > perPage ||
        (value.next_cursor !== null &&
            (typeof value.next_cursor !== 'string' ||
                value.next_cursor.length === 0 ||
                value.next_cursor.length > 1024))
    )
        return invalid();
    const seen = new Set<number>();
    const items = value.items.map((row: unknown): ItemOutlineNode => {
        if (
            !record(row) ||
            !identity(row.id) ||
            row.id === parentId ||
            seen.has(row.id) ||
            row.hierarchy_included !== false ||
            typeof row.title !== 'string' ||
            typeof row.slug !== 'string' ||
            typeof row.type_name !== 'string' ||
            typeof row.type_slug !== 'string' ||
            (row.kind !== 'structure' && row.kind !== 'auxiliary')
        )
            return invalid();
        seen.add(row.id);
        return {
            id: row.id,
            title: row.title,
            slug: row.slug,
            typeName: row.type_name,
            typeSlug: row.type_slug,
            kind: row.kind,
        };
    });
    return { items, nextCursor: value.next_cursor };
}

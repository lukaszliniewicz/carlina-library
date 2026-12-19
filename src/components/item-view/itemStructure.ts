import { isRecord as record } from '../../utils/records';
import { itemPath } from '../../utils/itemPath';
import { canReadLibraryItemContent } from '../../utils/libraryAccess';
import { isLmsManagedStructure } from '../../utils/sorting';
import { readMediaDeliveryUrl } from '../../utils/mediaDeliveryUrl';
import { readItemTypeConfiguration } from './typeConfiguration';

export interface StructureNode {
    readonly id: number;
    readonly title: string;
    readonly slug: string;
    readonly description: string;
    readonly typeName: string;
    readonly typeSlug: string;
    readonly partDetail: string;
    readonly thumbnail: string | null;
    readonly readContent: boolean;
    readonly children: readonly StructureNode[];
    /** Only the existing checked metadata, sorting and media readers consume this input. */
    readonly source: unknown;
    readonly resources: unknown;
}

interface ItemStructureContext {
    readonly id: number;
    readonly title: string;
    readonly config: ReturnType<typeof readItemTypeConfiguration>;
    readonly lmsManaged: boolean;
    readonly thumbnail: string | null;
    readonly contentLanguage: string | undefined;
    readonly parent: Readonly<{ title: string; target: string }> | null;
}

export interface ItemStructure extends ItemStructureContext {
    readonly nodes: readonly StructureNode[];
}

export interface ItemOutlineContext extends ItemStructureContext {
    readonly hierarchyIncluded: false;
}

const invalid = (): never => {
    throw new Error('Invalid item structure response.');
};
const includesHierarchy = (value: Record<string, unknown>): boolean =>
    !('hierarchy_included' in value) || value.hierarchy_included === true;
const text = (value: unknown): string =>
    value === undefined || value === null ? '' : typeof value === 'string' ? value : invalid();
const identity = (value: unknown): number => {
    const id = typeof value === 'string' && /^[1-9]\d*$/.test(value) ? Number(value) : value;
    if (
        typeof id !== 'number' ||
        !Number.isSafeInteger(id) ||
        id <= 0 ||
        (typeof value === 'string' && String(id) !== value)
    )
        return invalid();
    return id;
};
const image = (value: unknown): string | null => {
    if (value !== undefined && value !== null && value !== false && typeof value !== 'string')
        return invalid();
    return readMediaDeliveryUrl(value);
};

function readNodes(value: unknown, ancestors: ReadonlySet<number>, depth: number): StructureNode[] {
    if (value === undefined) return [];
    if (!Array.isArray(value) || (depth >= 4 && value.length > 0)) return invalid();
    const siblings = new Set<number>();
    return value.map((row: unknown) => {
        if (!record(row) || typeof row.title !== 'string' || !includesHierarchy(row))
            return invalid();
        const id = identity(row.id);
        if (siblings.has(id) || ancestors.has(id)) return invalid();
        siblings.add(id);
        const branch = new Set(ancestors);
        branch.add(id);
        const readContent = canReadLibraryItemContent(row);
        return {
            id,
            title: row.title,
            slug: text(row.slug),
            description: readContent ? text(row.description) : '',
            typeName: text(row.type_name) || text(row.type_label),
            typeSlug: text(row.type_slug),
            partDetail: text(row.part_detail_1),
            thumbnail: image(row.thumbnail_url),
            readContent,
            children: readNodes(row.structure, branch, depth + 1),
            source: row,
            resources: readContent ? row.resources : undefined,
        };
    });
}

function readStructureContext(value: unknown): ItemStructureContext {
    if (!record(value) || typeof value.id !== 'number' || typeof value.title !== 'string')
        return invalid();
    const id = identity(value.id);
    const parentTitle = text(value.parent_title);
    const parentSlug = text(value.parent_slug);
    return {
        id,
        title: value.title,
        config: readItemTypeConfiguration(value.type_config),
        lmsManaged: isLmsManagedStructure(value),
        thumbnail: image(value.thumbnail_url),
        contentLanguage: text(value.resolved_language) || text(value.source_language) || undefined,
        parent:
            parentTitle && parentSlug ? { title: parentTitle, target: itemPath(parentSlug) } : null,
    };
}

/** Detail children are their own projection, not copies of the root or reference summaries. */
export function readItemStructure(value: unknown): ItemStructure {
    if (!record(value) || !includesHierarchy(value)) return invalid();
    const context = readStructureContext(value);
    return { ...context, nodes: readNodes(value.structure, new Set([context.id]), 0) };
}

/** An omitted root supplies context for a separate page, never a complete empty tree. */
export function readOmittedItemStructure(value: unknown): ItemOutlineContext {
    if (
        !record(value) ||
        value.hierarchy_included !== false ||
        'structure' in value ||
        'auxiliary' in value
    )
        return invalid();
    return { ...readStructureContext(value), hierarchyIncluded: false };
}

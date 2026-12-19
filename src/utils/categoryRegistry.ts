interface CategoryTerm {
    readonly id: number;
    readonly name: string;
    readonly slug: string;
    readonly description: string | null;
    readonly parent: number;
    readonly item_count: number;
}
interface CategoryNode extends CategoryTerm {
    readonly children: readonly CategoryNode[];
}
export interface CategoryRow {
    readonly category: CategoryNode;
    readonly depth: number;
}
export interface CategoryRegistry {
    readonly terms: readonly CategoryTerm[];
    readonly tree: readonly CategoryNode[];
    readonly rows: readonly CategoryRow[];
}
const invalid = () => new Error('Invalid category registry.');
const integer = (value: unknown): number | null => {
    if (typeof value !== 'number' && typeof value !== 'string') return null;
    const number = Number(value);
    return Number.isSafeInteger(number) && String(number) === String(value) ? number : null;
};

/** Current flat native rows only. Orphans remain visible; cycles never become a partial tree. */
export function readCategoryRegistry(value: unknown): CategoryRegistry {
    if (!Array.isArray(value)) throw invalid();
    const byId = new Map<number, CategoryNode & { children: CategoryNode[] }>();
    const slugs = new Set<string>();
    const terms: CategoryTerm[] = value.map((raw: unknown) => {
        if (!raw || typeof raw !== 'object' || Array.isArray(raw)) throw invalid();
        const row = raw as Record<string, unknown>;
        const id = integer(row.id);
        const parent = integer(row.parent);
        const count = integer(row.item_count);
        if (
            id === null ||
            id < 1 ||
            byId.has(id) ||
            parent === null ||
            parent < 0 ||
            count === null ||
            count < 0 ||
            typeof row.name !== 'string' ||
            typeof row.slug !== 'string' ||
            slugs.has(row.slug) ||
            (row.description !== null && typeof row.description !== 'string') ||
            'children' in row
        )
            throw invalid();
        const term: CategoryTerm = {
            id,
            parent,
            item_count: count,
            name: row.name,
            slug: row.slug,
            description: row.description,
        };
        byId.set(id, { ...term, children: [] });
        slugs.add(term.slug);
        return term;
    });
    const visited = new Set<number>();
    for (const term of terms) {
        const path = new Set<number>();
        let current: CategoryNode | undefined = byId.get(term.id);
        while (current && !visited.has(current.id)) {
            if (path.has(current.id)) throw invalid();
            path.add(current.id);
            current = byId.get(current.parent);
        }
        for (const id of path) visited.add(id);
    }
    const tree: CategoryNode[] = [];
    for (const node of byId.values()) {
        const parent = byId.get(node.parent);
        if (parent) parent.children.push(node);
        else tree.push(node);
    }
    const rows: CategoryRow[] = [];
    const stack = tree.map((category) => ({ category, depth: 0 })).reverse();
    while (stack.length) {
        const row = stack.pop();
        if (!row) break;
        rows.push(row);
        for (let index = row.category.children.length - 1; index >= 0; index--) {
            const category = row.category.children[index];
            if (category) stack.push({ category, depth: row.depth + 1 });
        }
    }
    return { terms, tree, rows };
}

/** Preorder rendering without recursive JSX or a depth/output truncation rule. */
export function expandedCategoryRows(
    rows: readonly CategoryRow[],
    expanded: ReadonlySet<number>,
): readonly CategoryRow[] {
    let foldedDepth = Infinity;
    return rows.filter((row) => {
        if (row.depth > foldedDepth) return false;
        foldedDepth =
            row.category.children.length && !expanded.has(row.category.id) ? row.depth : Infinity;
        return true;
    });
}

export interface CategoryChoiceRow {
    readonly slug: string;
    readonly name: string;
    readonly depth: number;
    readonly hasChildren: boolean;
}
/** Missing facet/selected slugs are view-only roots, never invented native term identities. */
export function categoryChoiceRows(
    registry: CategoryRegistry | null,
    choices: ReadonlySet<string>,
): readonly CategoryChoiceRow[] {
    const rows = registry?.rows || [];
    const retained = new Set<number>();
    for (let index = rows.length - 1; index >= 0; index--) {
        const row = rows[index];
        if (row && (choices.has(row.category.slug) || retained.has(row.category.id))) {
            retained.add(row.category.id);
            retained.add(row.category.parent);
        }
    }
    const included = rows.filter((row) => retained.has(row.category.id));
    const result = included.map((row, index) => ({
        slug: row.category.slug,
        name: row.category.name || row.category.slug,
        depth: row.depth,
        hasChildren: (included[index + 1]?.depth ?? 0) > row.depth,
    }));
    const known = new Set(registry?.terms.map((term) => term.slug));
    for (const slug of choices) {
        if (!known.has(slug)) result.push({ slug, name: slug, depth: 0, hasChildren: false });
    }
    return result;
}

export function categoryParentChoices(
    registry: CategoryRegistry,
    editingId: number,
): readonly CategoryRow[] {
    const excluded = new Set<number>();
    for (const row of registry.rows) {
        if (row.category.id === editingId || excluded.has(row.category.parent))
            excluded.add(row.category.id);
    }
    return registry.rows.filter((row) => !excluded.has(row.category.id));
}

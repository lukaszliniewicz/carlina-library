import type { RelatedMaterial } from '../components/form/RelatedMaterials';

type ReferenceAdditions =
    | { readonly ok: true; readonly ids: number[] }
    | { readonly ok: false; readonly reason: 'choice' | 'limit' };

/** Reused-item draft choices are additions, never a snapshot of persisted references. */
export function readEditorReferenceAdditions(
    materials: readonly RelatedMaterial[],
): ReferenceAdditions {
    const ids = new Set<number>();
    let count = 0;
    for (const material of materials) {
        if (material.source_type !== 'library_item') continue;
        if (++count > 500) return { ok: false, reason: 'limit' };
        const raw = material.source_value;
        if (typeof raw !== 'string' || !/^[1-9][0-9]*$/.test(raw))
            return { ok: false, reason: 'choice' };
        const id = Number(raw);
        if (!Number.isSafeInteger(id) || String(id) !== raw) return { ok: false, reason: 'choice' };
        ids.add(id);
    }
    return { ok: true, ids: [...ids] };
}

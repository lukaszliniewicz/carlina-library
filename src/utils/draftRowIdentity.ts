const identities = new WeakMap<object, string>();
let nextIdentity = 0;

/** Local draft identity never becomes a property of a stored or wire record. */
export const draftRowKey = (row: object): string => {
    const existing = identities.get(row);
    if (existing) return existing;
    const key = `draft-row-${++nextIdentity}`;
    identities.set(row, key);
    return key;
};

/** Only an intentional local edit/projection may retain a logical row. */
export const inheritDraftRow = <T extends object>(source: object, next: T): T => {
    identities.set(next, draftRowKey(source));
    return next;
};

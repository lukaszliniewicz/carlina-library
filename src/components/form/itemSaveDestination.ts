export interface CollectionSaveDestination {
    href: string;
    kind: 'group' | 'collection';
}

/** Admit only the authorized collection's same-origin navigation fields. */
export function readCollectionSaveDestination(
    value: unknown,
    collectionId: number,
    origin: string,
): CollectionSaveDestination | null {
    if (!value || typeof value !== 'object' || Array.isArray(value)) return null;
    const record = value as Record<string, unknown>;
    const id = record.id;
    if (
        !Number.isSafeInteger(collectionId) ||
        collectionId <= 0 ||
        !(id === collectionId || (typeof id === 'string' && id === String(collectionId)))
    )
        return null;
    for (const [kind, candidate] of [
        ['group', record.group_library_url],
        ['collection', record.permalink],
    ] as const) {
        if (
            typeof candidate !== 'string' ||
            candidate === '' ||
            candidate.length > 2048 ||
            /[\\\s]/.test(candidate) ||
            Array.from(candidate).some((character) => {
                const code = character.charCodeAt(0);
                return code < 32 || code === 127;
            })
        )
            continue;
        try {
            const url = new URL(candidate, origin);
            if (
                ['http:', 'https:'].includes(url.protocol) &&
                url.origin === origin &&
                !url.username &&
                !url.password
            )
                return { href: url.href, kind };
        } catch {
            // Malformed host navigation may still use the local collection URL.
        }
    }
    return null;
}

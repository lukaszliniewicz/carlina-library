export interface AuthorSearchResult {
    id: number;
    name: string;
    slug: string;
    author_type?: 'custom' | 'network';
    photo_url: string;
    network_user_name: string;
    /** What tells people of one name apart, where it is known. */
    years?: string;
    other_names?: string[];
    note?: string;
}

export type AuthorSelection = AuthorSearchResult | { id: 0; name: string; author_type: 'custom' };

const invalid = (): never => {
    throw new Error('Invalid author response.');
};
const requiredText = (value: unknown) =>
    typeof value === 'string' && value.trim() ? value : invalid();

export const readAuthorPhotoUrl = (value: unknown): string => {
    // Optional avatar providers may legitimately report that no image is available.
    const photo = value === undefined || value === null || value === false ? '' : value;
    if (typeof photo !== 'string') return invalid();
    if (photo) {
        const url = new URL(photo);
        if (
            photo.trim() !== photo ||
            (url.protocol !== 'https:' && url.protocol !== 'http:') ||
            url.username ||
            url.password
        )
            return invalid();
    }
    return photo;
};

const words = (value: unknown) => (typeof value === 'string' ? value.trim() : '');

const readWhatTellsApart = (row: Record<string, unknown>) => {
    const [born, died, note] = [row.date_of_birth, row.date_of_death, row.certainty_note].map(
        words,
    );
    const names = (Array.isArray(row.aliases) ? row.aliases : [])
        .map((alias: unknown) =>
            words(alias && typeof alias === 'object' ? (alias as { name?: unknown }).name : ''),
        )
        .filter(Boolean);
    return {
        ...(born || died ? { years: `${born || '?'}–${died}` } : {}),
        ...(names.length ? { other_names: names } : {}),
        ...(note ? { note } : {}),
    };
};

export const readAuthorSearchResult = (value: unknown): AuthorSearchResult => {
    if (!value || typeof value !== 'object' || Array.isArray(value)) return invalid();
    const row = value as Record<string, unknown>;
    const id =
        typeof row.id === 'string' && row.id.trim() === row.id && /^[1-9][0-9]*$/.test(row.id)
            ? Number(row.id)
            : row.id;
    if (typeof id !== 'number' || !Number.isSafeInteger(id) || id < 1) return invalid();
    // Public collection projections deliberately omit the private profile type.
    const type = row.author_type;
    if (
        type !== undefined &&
        type !== null &&
        type !== '' &&
        type !== 'custom' &&
        type !== 'network'
    )
        return invalid();
    const photo = readAuthorPhotoUrl(row.photo_url);
    const networkName = row.network_user_name ?? '';
    if (typeof networkName !== 'string') return invalid();
    return {
        id,
        name: requiredText(row.name),
        slug: requiredText(row.slug),
        ...(type === 'custom' || type === 'network' ? { author_type: type } : {}),
        photo_url: photo,
        network_user_name: networkName,
        ...readWhatTellsApart(row),
    };
};

export const readAuthorSearchResults = (value: unknown, limit: number): AuthorSearchResult[] => {
    if (!Array.isArray(value) || value.length > limit) return invalid();
    const seen = new Set<number>();
    return Array.from(value, (row: unknown) => {
        const author = readAuthorSearchResult(row);
        if (seen.has(author.id)) return invalid();
        seen.add(author.id);
        return author;
    });
};

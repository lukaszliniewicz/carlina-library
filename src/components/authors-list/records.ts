import {
    readAuthorPhotoUrl,
    readAuthorSearchResult,
    type AuthorSearchResult,
} from '../../utils/authorRecords';

export const AUTHOR_DIRECTORY_PAGE_SIZE = 24;

interface DirectoryAuthor extends Pick<AuthorSearchResult, 'id' | 'name' | 'slug' | 'photo_url'> {
    network_user_avatar: string;
    bio: string;
    entity_type: string;
    /** Works that this reader finds of the person. */
    /** Null when the answer does not say, which is not the same as none. */
    works: number | null;
}

const invalid = (): never => {
    throw new Error('Invalid author directory response.');
};
const text = (value: unknown): string =>
    value === undefined || value === null ? '' : typeof value === 'string' ? value : invalid();

function readAuthor(value: unknown): DirectoryAuthor {
    if (!value || typeof value !== 'object' || Array.isArray(value)) return invalid();
    const row = value as Record<string, unknown>;
    try {
        const author = readAuthorSearchResult({
            id: row.id,
            name: row.name,
            slug: row.slug,
            photo_url: row.photo_url,
        });
        return {
            id: author.id,
            name: author.name,
            slug: author.slug,
            photo_url: author.photo_url,
            network_user_avatar: readAuthorPhotoUrl(row.network_user_avatar),
            bio: text(row.bio),
            entity_type: text(row.entity_type),
            works:
                Number.isSafeInteger(row.works) && Number(row.works) >= 0
                    ? Number(row.works)
                    : null,
        };
    } catch {
        return invalid();
    }
}

export function readDirectoryAuthors(value: unknown): DirectoryAuthor[] {
    if (!Array.isArray(value) || value.length > AUTHOR_DIRECTORY_PAGE_SIZE) return invalid();
    const seen = new Set<number>();
    return Array.from(value, (row: unknown) => {
        const author = readAuthor(row);
        if (seen.has(author.id)) return invalid();
        seen.add(author.id);
        return author;
    });
}

export function readDirectoryTotal(value: unknown, minimum: number): number {
    if (!Number.isSafeInteger(minimum) || minimum < 0) return invalid();
    if (typeof value !== 'string' || !/^(?:0|[1-9][0-9]*)$/.test(value)) return invalid();
    const count = Number(value);
    if (!Number.isSafeInteger(count) || count < minimum) return invalid();
    return count;
}

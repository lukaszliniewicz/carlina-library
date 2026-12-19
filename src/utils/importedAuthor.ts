import type { Author } from '../components/form/AuthorRepeater';
import { readAuthorSearchResults } from './authorRecords';

const invalid = (): never => {
    throw new Error('Invalid imported author response.');
};
const record = (value: unknown): Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value)
        ? (value as Record<string, unknown>)
        : invalid();

// This first page proves only a complete visible candidate set, not global identity.
// The ordinary writer and policy still own identity and save-time concurrency.
export const readImportedAuthor = async (value: unknown, name: string): Promise<Author> => {
    const reply = record(value);
    const headers = record(reply.headers);
    if (
        reply.ok !== true ||
        reply.status !== 200 ||
        typeof reply.json !== 'function' ||
        typeof headers.get !== 'function'
    )
        return invalid();
    const total = headers.get('X-WP-Total');
    const pages = headers.get('X-WP-TotalPages');
    if (typeof total !== 'string' || !/^(?:0|[1-9][0-9]*)$/.test(total) || total.trim() !== total)
        return invalid();
    const count = Number(total);
    if (!Number.isSafeInteger(count) || count > 100 || pages !== (count === 0 ? '0' : '1'))
        return invalid();
    const body: unknown = await reply.json();
    if (!Array.isArray(body) || body.length !== count) return invalid();
    const authors = readAuthorSearchResults(body, 100).map((row): Author => ({
        id: row.id,
        name: row.name,
        role: 'Author',
        ...(row.author_type !== undefined ? { type: row.author_type } : {}),
        slug: row.slug,
        photo_url: row.photo_url,
        network_user_name: row.network_user_name,
    }));
    const matches = authors.filter((author) => author.name.toLowerCase() === name.toLowerCase());
    if (matches.length > 1) return invalid();
    return matches[0] || { name, role: 'Author', type: 'custom' };
};

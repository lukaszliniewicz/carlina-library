import type { Author } from './AuthorRepeater';
import { readAuthorPhotoUrl } from '../../utils/authorRecords';
import { canonicalContributorRole } from '../../translation/resourceTranslation';

const invalid = (): never => {
    throw new Error('Invalid item contributor.');
};
const text = (value: unknown): string => (typeof value === 'string' ? value : invalid());
const optionalText = (value: unknown): string =>
    value === undefined || value === null ? '' : text(value);
const authorId = (value: unknown): number => {
    const id =
        typeof value === 'string' && /^[1-9][0-9]*$/.test(value) && String(Number(value)) === value
            ? Number(value)
            : value;
    return typeof id === 'number' && Number.isSafeInteger(id) && id > 0 ? id : invalid();
};

/** Read existing item credits, never a shared-profile edit or a by-name creation draft. */
export function readEditorAuthors(rows: readonly unknown[]): Author[] {
    return Array.from(rows, (value) => {
        if (value === null || typeof value !== 'object' || Array.isArray(value)) return invalid();
        const row = value as Record<string, unknown>;
        const type = optionalText(row.author_type);
        return {
            id: authorId(row.id),
            name: text(row.name),
            role: text(row.role),
            display_name: row.display_name === null ? null : text(row.display_name),
            ...(type ? { type } : {}),
            slug: optionalText(row.slug),
            photo_url: readAuthorPhotoUrl(row.photo_url),
            network_user_name: optionalText(row.network_user_name),
        };
    });
}

/** Known identities send only relationship fields; new profiles keep their staged inputs. */
export const editorAuthorPayload = (author: Author) => {
    const role = canonicalContributorRole(author.role);
    return author.id !== undefined && author.id !== 0
        ? { author_id: author.id, role, display_name: author.display_name }
        : { ...author, author_id: author.id, role };
};

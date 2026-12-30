import { readAuthorSearchResult, type AuthorSearchResult } from '../../utils/authorRecords';
import { getAuthorCourses, type AuthorCourse } from '../../utils/authorCourses';
import {
    readBioCredit,
    readPhotoCredit,
    type BioCredit,
    type PhotoCredit,
} from '../people-lookup/people';

export interface AuthorProfileRecord extends Pick<
    AuthorSearchResult,
    'id' | 'name' | 'slug' | 'author_type' | 'photo_url'
> {
    bio: string;
    /** Who made what was taken from Wikimedia, and its licence. */
    photo_credit: PhotoCredit | null;
    bio_credit: BioCredit | null;
    network_user_link: string;
    network_profile_url: string;
    /** Where else the person is recorded. Empty until editors have confirmed who it is. */
    identifiers: { scheme: string; url: string }[];
    lms_courses?: AuthorCourse[];
}

const record = (value: unknown): value is Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value);

const invalid = (): never => {
    throw new Error('Invalid author profile response.');
};

const text = (value: unknown): string =>
    value === undefined || value === null ? '' : typeof value === 'string' ? value : invalid();

const link = (value: unknown): string => {
    const result = text(value);
    if (!result) return '';
    try {
        const url = new URL(result);
        if (
            result.trim() !== result ||
            !['https:', 'http:'].includes(url.protocol) ||
            url.username ||
            url.password
        )
            return invalid();
    } catch {
        return invalid();
    }
    return result;
};

/** The answer to an editor's save has them in another form, which this page does not need. */
const readIdentifiers = (value: unknown): AuthorProfileRecord['identifiers'] =>
    Array.isArray(value)
        ? value.map((each) =>
              record(each) ? { scheme: text(each.scheme), url: link(each.url) } : invalid(),
          )
        : [];

export function readAuthorProfileRecord(value: unknown, expectedId?: number): AuthorProfileRecord {
    if (!record(value)) return invalid();
    let identity: AuthorSearchResult;
    try {
        identity = readAuthorSearchResult({
            id: value.id,
            name: value.name,
            slug: value.slug,
            author_type: value.author_type,
            photo_url: value.photo_url,
        });
    } catch {
        return invalid();
    }
    if (expectedId !== undefined && identity.id !== expectedId) return invalid();
    return {
        id: identity.id,
        name: identity.name,
        slug: identity.slug,
        photo_url: identity.photo_url,
        ...(identity.author_type === undefined ? {} : { author_type: identity.author_type }),
        bio: text(value.bio),
        photo_credit: readPhotoCredit(value.photo_credit),
        bio_credit: readBioCredit(value.bio_credit),
        network_user_link: link(value.network_user_link),
        network_profile_url: link(value.network_profile_url),
        identifiers: readIdentifiers(value.identifiers),
        // An omitted historical projection differs from an explicit empty list.
        ...(value.lms_courses === undefined || value.lms_courses === null
            ? {}
            : { lms_courses: getAuthorCourses(value.lms_courses) }),
    };
}

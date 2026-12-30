import type { AuthorAlias, StructuredAuthorData } from '../../utils/authorUtils';
import { readAuthorSearchResult } from '../../utils/authorRecords';
import { readBioCredit, type BioCredit } from '../people-lookup/people';
import { readCertainty, SCHEMES, type Certainty, type Scheme } from '../../utils/authorCertainty';

export interface AuthorProfileDraft {
    identity: { id: number; slug: string } | null;
    entityType: 'person' | 'corporate';
    type: 'custom' | 'network';
    simpleName: string;
    useStructured: boolean;
    struct: StructuredAuthorData;
    aliases: AuthorAlias[];
    networkUserId: number | undefined;
    networkUserName: string;
    bio: string;
    /** The article that the text was taken from, and whether somebody says that it is their own now. */
    bioCredit: BioCredit | null;
    bioIsOwn: boolean;
    overrideBio: boolean;
    photoId: number | string | undefined;
    photoUrl: string | undefined;
    overridePhoto: boolean;
    networkPhotoPreview: string;
    certainty: Certainty;
    certaintyNote: string;
    identifiers: Partial<Record<Scheme, string>>;
}
export type AuthorProfileResult = Record<string, unknown> &
    ReturnType<typeof readAuthorSearchResult>;

const invalid = (): never => {
    throw new Error('Invalid author profile response.');
};
const record = (value: unknown): Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value)
        ? (value as Record<string, unknown>)
        : invalid();
const text = (value: unknown): string => (typeof value === 'string' ? value : invalid());
const boolean = (value: unknown): boolean => (typeof value === 'boolean' ? value : invalid());

export const readAuthorAlias = (value: unknown): AuthorAlias => {
    const alias = record(value);
    return { name: text(alias.name), type: text(alias.type) };
};

export const readAuthorAliases = (value: unknown): AuthorAlias[] =>
    Array.isArray(value) ? Array.from(value, readAuthorAlias) : invalid();

const idValue = (value: unknown): number => {
    const id =
        typeof value === 'string' && value.trim() === value && /^[1-9][0-9]*$/.test(value)
            ? Number(value)
            : value;
    return typeof id === 'number' && Number.isSafeInteger(id) && id > 0 ? id : invalid();
};
const image = (value: unknown): string => {
    if (value === undefined || value === null || value === false || value === '') return '';
    const string = text(value);
    const url = new URL(string);
    return string.trim() === string &&
        ['https:', 'http:'].includes(url.protocol) &&
        !url.username &&
        !url.password
        ? string
        : invalid();
};

export const readProfilePhoto = (id: unknown, url: unknown) => ({
    photoId: typeof id === 'string' && id.trim() ? id : idValue(id),
    photoUrl: image(url) || undefined,
});

export const createAuthorProfileDraft = (name: string): AuthorProfileDraft => ({
    identity: null,
    entityType: 'person',
    type: 'custom',
    simpleName: name,
    useStructured: false,
    struct: {
        honorific_prefix: '',
        first_name: '',
        middle_name: '',
        last_name_prefix: '',
        last_name: '',
        honorific_suffix: '',
        date_of_birth: '',
        date_of_death: '',
    },
    aliases: [],
    networkUserId: undefined,
    networkUserName: '',
    bio: '',
    bioCredit: null,
    bioIsOwn: false,
    overrideBio: false,
    photoId: undefined,
    photoUrl: undefined,
    overridePhoto: false,
    networkPhotoPreview: '',
    certainty: 'printed',
    certaintyNote: '',
    identifiers: {},
});

const readIdentifiers = (value: unknown): AuthorProfileDraft['identifiers'] => {
    if (value === undefined || value === null || Array.isArray(value)) return {};
    const row = record(value);
    return Object.fromEntries(
        SCHEMES.filter((scheme) => row[scheme] !== undefined).map((scheme) => [
            scheme,
            text(row[scheme]),
        ]),
    );
};

export const readAuthorProfileDraft = (
    value: unknown,
    expectedSlug: string,
): AuthorProfileDraft => {
    const row = record(value);
    if (typeof row.id !== 'number' || row.slug !== expectedSlug || !expectedSlug.trim())
        return invalid();
    const id = idValue(row.id);
    if (row.entity_type !== 'person' && row.entity_type !== 'corporate') return invalid();
    if (row.author_type !== 'custom' && row.author_type !== 'network') return invalid();
    if (
        typeof row.network_user_id !== 'number' ||
        !Number.isSafeInteger(row.network_user_id) ||
        row.network_user_id < 0
    )
        return invalid();
    const aliases = readAuthorAliases(row.aliases);
    const path = text(row.photo_path);
    return {
        identity: { id, slug: expectedSlug },
        entityType: row.entity_type,
        type: row.author_type,
        simpleName: text(row.name),
        useStructured: boolean(row.is_structured),
        struct: {
            honorific_prefix: text(row.honorific_prefix),
            first_name: text(row.first_name),
            middle_name: text(row.middle_name),
            last_name_prefix: text(row.last_name_prefix),
            last_name: text(row.last_name),
            honorific_suffix: text(row.honorific_suffix),
            date_of_birth: text(row.date_of_birth),
            date_of_death: text(row.date_of_death),
        },
        aliases,
        networkUserId: row.network_user_id || undefined,
        networkUserName: text(row.network_user_name),
        bio: text(row.bio),
        bioCredit: readBioCredit(row.bio_credit),
        bioIsOwn: false,
        overrideBio: boolean(row.override_bio),
        photoId: path || undefined,
        photoUrl: image(row.photo_url) || undefined,
        overridePhoto: boolean(row.override_photo),
        networkPhotoPreview: image(row.network_user_avatar),
        certainty: readCertainty(row.certainty),
        certaintyNote: typeof row.certainty_note === 'string' ? row.certainty_note : '',
        identifiers: readIdentifiers(row.identifiers),
    };
};

export const readAuthorProfileResult = (
    value: unknown,
    expectedId?: number,
): AuthorProfileResult => {
    const raw = record(value);
    const author = readAuthorSearchResult(raw);
    if (expectedId !== undefined && author.id !== expectedId) return invalid();
    return { ...raw, ...author };
};

export const authorProfilePayload = (draft: AuthorProfileDraft) => ({
    entity_type: draft.entityType,
    type: draft.type,
    is_structured: draft.useStructured,
    name: draft.simpleName,
    aliases: draft.aliases,
    bio: draft.bio,
    ...(draft.bioIsOwn ? { bio_is_own: true } : {}),
    override_bio: draft.overrideBio,
    override_photo: draft.overridePhoto,
    photo_id: typeof draft.photoId === 'number' ? draft.photoId : 0,
    photo_path: typeof draft.photoId === 'string' ? draft.photoId : '',
    ...draft.struct,
    certainty: draft.certainty,
    certainty_note: draft.certaintyNote,
    identifiers: Object.fromEntries(
        Object.entries(draft.identifiers).filter(([, value]) => value.trim() !== ''),
    ),
    ...(draft.type === 'network' ? { network_user_id: draft.networkUserId } : {}),
});

export const isAuthorNameValidationFailure = (value: unknown): boolean => {
    if (
        !value ||
        typeof value !== 'object' ||
        !('code' in value) ||
        value.code !== 'rest_author_name_required' ||
        !('data' in value)
    )
        return false;
    const data = value.data;
    return data !== null && typeof data === 'object' && 'status' in data && data.status === 400;
};

/** A definitive refusal of a type or linked-user change, made before any write. */
export const isAuthorIdentityConflict = (value: unknown): boolean => {
    if (
        !value ||
        typeof value !== 'object' ||
        !('code' in value) ||
        value.code !== 'rest_network_author_identity_conflict' ||
        !('data' in value)
    )
        return false;
    const data = value.data;
    return data !== null && typeof data === 'object' && 'status' in data && data.status === 409;
};

const refusal = (value: unknown, code: string): Record<string, unknown> | null =>
    value !== null &&
    typeof value === 'object' &&
    'code' in value &&
    value.code === code &&
    'data' in value &&
    value.data !== null &&
    typeof value.data === 'object'
        ? (value.data as Record<string, unknown>)
        : null;

/** The register whose number was refused, before anything was written. */
export const refusedIdentifier = (value: unknown): Scheme | null => {
    const scheme = refusal(value, 'author_identifier_invalid')?.scheme;
    return SCHEMES.find((each) => each === scheme) ?? null;
};

/** The people who have this name already, when a new record was asked for. */
export const namesakes = (value: unknown): { name: string; slug: string }[] | null => {
    const people = refusal(value, 'author_name_exists')?.people;
    return Array.isArray(people)
        ? people.flatMap((each) =>
              each !== null &&
              typeof each === 'object' &&
              typeof each.name === 'string' &&
              typeof each.slug === 'string'
                  ? [{ name: each.name as string, slug: each.slug as string }]
                  : [],
          )
        : null;
};

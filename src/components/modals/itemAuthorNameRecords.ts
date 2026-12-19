import { readAuthorAlias, readAuthorAliases, readAuthorProfileResult } from './authorProfileDraft';

const invalid = (): never => {
    throw new Error('Invalid author alias response.');
};
const record = (value: unknown): Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value)
        ? (value as Record<string, unknown>)
        : invalid();

export const readItemAuthorAliases = (value: unknown, expectedId: number, expectedSlug: string) => {
    const author = readAuthorProfileResult(value, expectedId);
    if (!expectedSlug.trim() || author.slug !== expectedSlug) return invalid();
    return readAuthorAliases(author.aliases);
};

export const readAddedAuthorAlias = (value: unknown, expectedId: number) => {
    const response = record(value);
    const author = readAuthorProfileResult(response.author, expectedId);
    const aliases = readAuthorAliases(author.aliases);
    const alias = readAuthorAlias(response.alias);
    if (
        !alias.name.trim() ||
        typeof response.created !== 'boolean' ||
        !aliases.some((candidate) => candidate.name === alias.name && candidate.type === alias.type)
    )
        return invalid();
    return { alias, created: response.created };
};

export const readAuthorAliasFailure = (
    value: unknown,
    status: number,
): 'validation' | 'unavailable' | 'target' | 'session' | 'unconfirmed' => {
    if (value !== null && typeof value === 'object' && !Array.isArray(value) && 'code' in value) {
        const data = 'data' in value ? value.data : null;
        if (
            data !== null &&
            typeof data === 'object' &&
            !Array.isArray(data) &&
            'status' in data &&
            data.status === status
        ) {
            if (value.code === 'rest_author_alias_invalid' && data.status === 400)
                return 'validation';
            if (value.code === 'rest_author_aliases_state_unavailable' && data.status === 503)
                return 'unavailable';
            if (
                (value.code === 'rest_author_alias_principal_changed' ||
                    value.code === 'rest_cookie_invalid_nonce') &&
                data.status === 403
            )
                return 'session';
            if (
                (value.code === 'rest_author_alias_target_changed' && data.status === 409) ||
                (value.code === 'rest_author_alias_identity_required' && data.status === 400)
            )
                return 'target';
        }
    }
    return 'unconfirmed';
};

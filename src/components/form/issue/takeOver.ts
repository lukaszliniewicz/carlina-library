/** A new issue starts with what it shares with its periodical. What somebody typed stays. */
import type { ItemFormState } from '../useItemSave';
import type { IssueRead } from './issueRead';

export type Shared = Pick<
    ItemFormState,
    | 'publisher'
    | 'identifier_1'
    | 'container_title'
    | 'language'
    | 'tags'
    | 'visibility'
    | 'access_level'
    | 'is_unlisted'
> & { languages: readonly string[]; categories: readonly number[] };

/** An empty form, before anything was taken over. */
export const NOTHING: Shared = {
    publisher: '',
    identifier_1: '',
    container_title: '',
    language: '',
    tags: '',
    visibility: 'public',
    access_level: 'default',
    is_unlisted: false,
    languages: [],
    categories: [],
};

export const sharedBy = ({ defaults }: IssueRead): Shared => ({
    publisher: defaults.publisher,
    identifier_1: defaults.identifier_1,
    container_title: defaults.container_title,
    language: defaults.language_code === 'und' ? '' : defaults.language_code,
    tags: defaults.tags.join(', '),
    visibility: defaults.visibility || NOTHING.visibility,
    access_level: defaults.access_level || NOTHING.access_level,
    is_unlisted: defaults.is_unlisted,
    languages: defaults.language_codes,
    categories: defaults.categories,
});

const sameList = (one: readonly unknown[], two: readonly unknown[]) =>
    one.length === two.length && one.every((each) => two.includes(each));

const extraData = (value: unknown): Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value)
        ? (value as Record<string, unknown>)
        : {};

/**
 * Only what is empty, or still as the last periodical had it, gives way.
 *
 * @param form   The form as it is.
 * @param before What was taken over last.
 * @param next   What the periodical has.
 * @param bound  Whether a collection of a group decides who may see the item.
 */
export function takeOver(
    form: ItemFormState,
    before: Shared,
    next: Shared,
    bound: boolean,
): ItemFormState {
    const text = (key: 'publisher' | 'identifier_1' | 'container_title' | 'language' | 'tags') =>
        form[key].trim() === '' || form[key] === before[key] ? next[key] : form[key];
    const access = (key: 'visibility' | 'access_level') =>
        !bound && form[key] === before[key] ? next[key] : form[key];
    const extra = extraData(form.extra_data);
    const codes = extra.bibliography_language_codes;
    const languages = Array.isArray(codes) ? codes : [];
    const visibility = access('visibility');
    const unlisted =
        !bound && form.is_unlisted === before.is_unlisted ? next.is_unlisted : form.is_unlisted;
    return {
        ...form,
        publisher: text('publisher'),
        identifier_1: text('identifier_1'),
        container_title: text('container_title'),
        language: text('language'),
        tags: text('tags'),
        visibility,
        access_level: access('access_level'),
        is_unlisted: unlisted,
        // As when somebody ticks these by hand.
        post_to_activity: form.post_to_activity && !unlisted && visibility !== 'private',
        extra_data:
            sameList(languages, before.languages) && !sameList(languages, next.languages)
                ? { ...extra, bibliography_language_codes: [...next.languages] }
                : form.extra_data,
    };
}

export const takeOverCategories = (chosen: number[], before: Shared, next: Shared): number[] =>
    sameList(chosen, before.categories) ? [...next.categories] : chosen;

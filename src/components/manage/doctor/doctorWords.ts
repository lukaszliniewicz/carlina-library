/** What Library Doctor says about each check and each finding. */
import { __, _n, sprintf } from '@wordpress/i18n';
import { inLocale, count } from '../sources/sourceWords';
import type { Check, Group, ItemRow, PeopleRow } from './doctorClient';

export const GROUPS: Record<Group, () => string> = {
    broken: () => __('What readers run into', 'free-library'),
    odd: () => __('What does not seem to fit', 'free-library'),
    missing: () => __('What is missing', 'free-library'),
};

interface Words {
    /** The findings together, as a heading and in the overview. */
    title: string;
    /** What it means for readers, or what to do. */
    why: string;
}

export const CHECKS: Record<Check, () => Words> = {
    file_gone: () => ({
        title: __('Files that are gone', 'free-library'),
        why: __(
            'The file is not where the Library stored it. Whoever opens it gets an error.',
            'free-library',
        ),
    }),
    no_file: () => ({
        title: __('Items without a file', 'free-library'),
        why: __(
            'There is nothing to read, watch or listen to, and there are no parts either.',
            'free-library',
        ),
    }),
    file_waiting: () => ({
        title: __('Files that never arrived', 'free-library'),
        why: __(
            'An upload stopped more than a day ago. Upload the file again, or take it out.',
            'free-library',
        ),
    }),
    contents_outdated: () => ({
        title: __('Tables of contents that no longer fit their file', 'free-library'),
        why: __(
            'The file has changed since the table was published, so readers do not see it. Check the table and publish it again.',
            'free-library',
        ),
    }),
    file_year: () => ({
        title: __('File names with another year', 'free-library'),
        why: __(
            'The name of the file has a year that the item does not have. Is it the right file, and the right date?',
            'free-library',
        ),
    }),
    same_number: () => ({
        title: __('Issues with the same number', 'free-library'),
        why: __('Issues of one periodical have the same volume, number and year.', 'free-library'),
    }),
    same_person: () => ({
        title: __('People who may be the same', 'free-library'),
        why: __(
            'Their names are alike. If they are one person, merge them under Authors. If not, leave them as they are.',
            'free-library',
        ),
    }),
    odd_name: () => ({
        title: __('People whose name is not one', 'free-library'),
        why: __(
            'A sign, a lost letter or a word such as “Administrator” stands where the name should. Correct it under Authors.',
            'free-library',
        ),
    }),
    no_type: () => ({
        title: __('Items without a type', 'free-library'),
        why: __(
            'The Library cannot tell what they are, so filters leave them out.',
            'free-library',
        ),
    }),
    no_cover: () => ({
        title: __('Items without a cover', 'free-library'),
        why: __('Readers see a plain cover with the title.', 'free-library'),
    }),
    no_description: () => ({
        title: __('Items without a description', 'free-library'),
        why: __('Readers and search engines have only the title to go by.', 'free-library'),
    }),
    no_date: () => ({
        title: __('Items without a date', 'free-library'),
        why: __(
            'Readers cannot see when it was published or recorded, and sorting by date misplaces it.',
            'free-library',
        ),
    }),
    no_language: () => ({
        title: __('Items without a language', 'free-library'),
        why: __('Whoever chooses a language does not find them.', 'free-library'),
    }),
    nobody_named: () => ({
        title: __('Items that name nobody', 'free-library'),
        why: __('No author, editor, speaker or organisation is given.', 'free-library'),
    }),
    no_publisher: () => ({
        title: __('Books and periodicals without a publisher', 'free-library'),
        why: __(
            'An issue is listed only when its periodical has no publisher either.',
            'free-library',
        ),
    }),
    no_number: () => ({
        title: __('Issues without a number', 'free-library'),
        why: __('Neither the volume nor the number is given.', 'free-library'),
    }),
    no_contents: () => ({
        title: __('Books and issues without a table of contents', 'free-library'),
        why: __(
            'The search cannot find their chapters and papers, and readers cannot jump to them.',
            'free-library',
        ),
    }),
    contents_draft: () => ({
        title: __('Tables of contents that were never published', 'free-library'),
        why: __('Only editors see the draft. Check it and publish it.', 'free-library'),
    }),
    contents_names: () => ({
        title: __('Names in tables of contents that lead to nobody', 'free-library'),
        why: __(
            'The name is printed there but not linked to a person, so it has no page.',
            'free-library',
        ),
    }),
    unused_person: () => ({
        title: __('People whom nothing names', 'free-library'),
        why: __('No item and no table of contents names them.', 'free-library'),
    }),
};

const texts = (value: unknown): string[] =>
    Array.isArray(value)
        ? value.flatMap((each) =>
              typeof each === 'string' || typeof each === 'number' ? [String(each)] : [],
          )
        : [];
const number = (value: unknown): number => (typeof value === 'number' ? value : 0);
const listed = (values: string[]): string =>
    inLocale((tag) => new Intl.ListFormat(tag, { type: 'conjunction' }).format(values));

/** The first few by name, and how many more there are. */
const named = (values: string[], total: number): string => {
    const more = total - values.length;
    if (more < 1) return listed(values);
    return sprintf(
        /* translators: 1: names, separated by commas, 2: number of further ones. */
        _n('%1$s and %2$s more', '%1$s and %2$s more', more, 'free-library'),
        values.join(', '),
        count(more),
    );
};

const places: Record<string, () => string> = {
    server: () => __('on the server', 'free-library'),
    google_drive: () => __('in Google Drive', 'free-library'),
    bucket: () => __('in the bucket', 'free-library'),
    nextcloud: () => __('in the Nextcloud', 'free-library'),
    source: () => __('in its source', 'free-library'),
};

/** What was found at one item, beyond what the heading says; empty when that is all. */
export function findingNote(check: Check, { detail }: ItemRow): string {
    if (check === 'file_gone' || check === 'file_waiting') {
        const files = Array.isArray(detail.files) ? detail.files : [];
        const names = files.map((file: { name?: unknown; where?: unknown }) => {
            const name = String(file.name || __('a file without a name', 'free-library'));
            const place = typeof file.where === 'string' ? places[file.where]?.() : undefined;
            return check === 'file_gone' && place ? `${name} (${place})` : name;
        });
        return named(names, number(detail.count));
    }
    if (check === 'file_year')
        return sprintf(
            /* translators: 1: name of a file, 2: years in that name, 3: years given at the item. */
            __('%1$s says %2$s, the item says %3$s', 'free-library'),
            String(detail.file ?? ''),
            listed(texts(detail.file_years)),
            listed(texts(detail.item_years)),
        );
    if (check === 'same_number') {
        const others = (Array.isArray(detail.others) ? detail.others : []).map(
            (other: { title?: unknown }) => String(other.title ?? ''),
        );
        return sprintf(
            /* translators: 1: number of an issue, as "Vol. 2, No. 3", 2: titles of other issues. */
            __('%1$s, as %2$s', 'free-library'),
            String(detail.number ?? ''),
            listed(others),
        );
    }
    if (check === 'contents_names') return named(texts(detail.names), number(detail.count));
    return '';
}

export function sameReason({ detail }: PeopleRow): string {
    if (detail.reason === 'same_identifier')
        return __('They have the same identifier', 'free-library');
    if (detail.reason === 'same_name') return __('The same name', 'free-library');
    if (detail.reason === 'other_name')
        return __('One is given as another name of the other', 'free-library');
    if (detail.reason === 'initials') return __('The initials fit the longer name', 'free-library');
    return '';
}

/** What names a person, as "2 items, 7 papers and chapters". */
export function worksOf({ items, entries, network }: PeopleRow['people'][number]): string {
    return [
        items &&
            sprintf(
                /* translators: %s: number of items that credit a person. */
                _n('%s item', '%s items', items, 'free-library'),
                count(items),
            ),
        entries &&
            sprintf(
                /* translators: %d: number of papers and chapters. */
                _n('%d paper or chapter', '%d papers and chapters', entries, 'free-library'),
                entries,
            ),
        network && __('has an account here', 'free-library'),
    ]
        .filter(Boolean)
        .join(' · ');
}

/** The word that finds all of them under Authors: the longest they share, else the first name. */
export function sharedName(people: PeopleRow['people']): string {
    const words = people.map(({ name }) =>
        name
            .toLocaleLowerCase()
            .split(/[\s,.]+/u)
            .filter(Boolean),
    );
    const shared = (words[0] ?? []).filter((word) => words.every((each) => each.includes(word)));
    const longest = shared.sort((a, b) => b.length - a.length)[0] ?? '';
    return longest.length > 1 ? longest : (people[0]?.name ?? '');
}

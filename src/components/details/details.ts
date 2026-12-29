import { __, sprintf } from '@wordpress/i18n';
import { formatDate } from '../../utils/date';
import { fieldLabel } from '../../utils/fieldLabels';
import { htmlToPlainText } from '../../utils/htmlText';
import { isRecord } from '../../utils/records';
import { readOrigin, type Origin } from '../form/origins';
import { wellspring } from '../form/OriginNotes';
import { getItemLanguageLabel } from '../item-view/languagePresentation';

/** Where one detail came from. `still` is null when it is not known whether it is the same. */
interface DetailOrigin {
    readonly from: string;
    readonly provider: string;
    readonly at: string;
    readonly still: boolean | null;
}

interface Detail {
    readonly field: string;
    readonly value: string | readonly string[];
    /** Goes back with what is replaced, so that nobody's change is overwritten unseen. */
    readonly mark: string;
    readonly origin: DetailOrigin | null;
}

export interface ItemDetails {
    readonly title: string;
    readonly fields: readonly Detail[];
    readonly cover: {
        readonly url: string;
        readonly mark: string;
        readonly origin: DetailOrigin | null;
    };
    /** How the item came into the library, when that was noted. */
    readonly added: Origin | null;
    readonly labels: Readonly<Record<string, unknown>>;
    /** Whether book catalogues on the web know works of this type. */
    readonly books: boolean;
}

interface FoundDetail {
    readonly field: string;
    readonly value: string | readonly string[];
    readonly provider: string;
    readonly same: boolean;
}

export interface FoundBook {
    readonly token: string;
    readonly link: string;
    readonly found: readonly FoundDetail[];
}

const invalid = (): never => {
    throw new Error('Invalid details response.');
};
const text = (value: unknown): string => (typeof value === 'string' ? value : invalid());
const value = (raw: unknown): string | readonly string[] =>
    Array.isArray(raw) ? raw.map(text) : text(raw);
const record = (raw: unknown): Record<string, unknown> => (isRecord(raw) ? raw : invalid());
const list = (raw: unknown): unknown[] => (Array.isArray(raw) ? raw : invalid());

function readDetailOrigin(raw: unknown): DetailOrigin | null {
    if (raw === null) return null;
    const row = record(raw);
    return {
        from: text(row.from),
        provider: text(row.provider),
        at: text(row.at),
        still: typeof row.still === 'boolean' ? row.still : null,
    };
}

export function readDetails(raw: unknown): ItemDetails {
    const row = record(raw);
    const cover = record(row.cover);
    return {
        title: text(row.title),
        fields: list(row.fields).map((each) => {
            const field = record(each);
            return {
                field: text(field.field),
                value: value(field.value),
                mark: text(field.mark),
                origin: readDetailOrigin(field.origin),
            };
        }),
        cover: {
            url: text(cover.url),
            mark: text(cover.mark),
            origin: readDetailOrigin(cover.origin),
        },
        added: readOrigin(row.added),
        labels: isRecord(row.labels) ? row.labels : {},
        books: row.books === true,
    };
}

export function readFound(raw: unknown): FoundBook {
    const row = record(raw);
    const link = text(row.link);
    return {
        token: text(row.token),
        link: /^https?:\/\//i.test(link) ? link : '',
        found: list(row.found).map((each) => {
            const found = record(each);
            return {
                field: text(found.field),
                value: value(found.value),
                provider: text(found.provider),
                same: found.same === true,
            };
        }),
    };
}

/** The name of a detail: the one its type gives it, else the usual one. */
export function detailLabel(field: string, labels: ItemDetails['labels'] = {}): string {
    const own = labels[field];
    if (typeof own === 'string' && own) return fieldLabel(own);
    switch (field) {
        case 'title':
            return __('Title', 'free-library');
        case 'authors':
            return __('Authors', 'free-library');
        case 'published':
            return __('Date', 'free-library');
        case 'publisher':
            return __('Publisher', 'free-library');
        case 'language':
            return __('Language', 'free-library');
        case 'isbn':
            return __('ISBN', 'free-library');
        case 'doi':
            return __('DOI', 'free-library');
        case 'container':
            return __('Part of', 'free-library');
        case 'volume':
            return __('Volume', 'free-library');
        case 'issue':
            return __('Issue', 'free-library');
        case 'pages':
            return __('Pages', 'free-library');
        case 'description':
            return __('Description', 'free-library');
        case 'cover':
            return __('Cover', 'free-library');
        default:
            return field;
    }
}

/** A value as a person reads it. */
export function shown(field: string, raw: string | readonly string[]): string {
    if (typeof raw !== 'string') return raw.join(', ');
    if (field === 'language') return raw ? getItemLanguageLabel(raw) : '';
    return field === 'description' ? htmlToPlainText(raw) : raw;
}

export const providerName = (provider: string): string =>
    ({ google: 'Google Books', openlibrary: 'Open Library', doi: 'doi.org' })[provider] ?? provider;

/** Where a detail came from, in a few words. */
export function originWords(origin: DetailOrigin): string {
    const place =
        origin.from === 'lookup' && origin.provider
            ? [providerName(origin.provider), origin.at && formatDate(origin.at)]
                  .filter(Boolean)
                  .join(', ')
            : wellspring(origin.from);
    if (origin.still === null)
        return sprintf(
            /* translators: %s: where a detail came from, such as "The e-book itself". */
            __('When it was added: %s', 'free-library'),
            place,
        );
    return origin.still
        ? place
        : sprintf(
              /* translators: %s: where the earlier value of a detail came from, such as "The e-book itself". */
              __('Changed since. Before: %s', 'free-library'),
              place,
          );
}

import { isEntryGenre, type EntryGenre } from '../../utils/entryGenres';
import { isRecord } from '../../utils/records';

export interface EntryCredit {
    /** As printed in the volume; the person's own name where the list has none. */
    readonly name: string;
    readonly role: string;
    readonly personId: number;
    readonly personSlug: string;
    readonly personName: string;
}
export interface EntryItem {
    readonly id: number;
    readonly title: string;
    readonly slug: string;
    readonly date: string;
    readonly language: string;
}
/** A place in a volume. */
interface EntryPlace {
    readonly key: string;
    readonly versionId: number;
    readonly entryId: string;
    readonly label: string;
    readonly page: string;
    readonly readerPath: string;
    readonly item: EntryItem;
}
export interface ContentsEntry extends EntryPlace {
    readonly genre: EntryGenre | '';
    readonly credits: readonly EntryCredit[];
    /** Where else the same work is printed. */
    readonly alsoIn: readonly EntryPlace[];
}
export interface ContentsEntriesPage {
    readonly entries: readonly ContentsEntry[];
    readonly total: number;
    readonly pages: number;
    readonly complete: boolean;
}

const invalid = (): never => {
    throw new Error('Invalid contents entries.');
};
const text = (value: unknown): string =>
    value === undefined || value === null
        ? ''
        : typeof value === 'string'
          ? value.trim()
          : invalid();
const count = (value: unknown): number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value >= 0 ? value : invalid();
const id = (value: unknown): number => count(value) || invalid();

const readCredit = (value: unknown): EntryCredit => {
    if (!isRecord(value)) return invalid();
    const personName = text(value.author_name);
    return {
        name: text(value.name) || personName,
        role: text(value.role),
        personId: value.author_id === undefined ? 0 : count(value.author_id),
        personSlug: text(value.author_slug),
        personName,
    };
};

const readItem = (value: unknown): EntryItem => {
    if (!isRecord(value)) return invalid();
    const title = text(value.title);
    // An issue says little without the name of its periodical.
    const whole = isRecord(value.parent) ? text(value.parent.title) : '';
    return {
        id: id(value.id),
        title: whole ? `${whole}: ${title}` : title,
        slug: text(value.slug),
        date: text(value.date_display),
        language: text(value.language_code),
    };
};

const readPlace = (value: unknown): EntryPlace => {
    if (!isRecord(value)) return invalid();
    const readerPath = text(value.reader_path);
    // Only a place in this library's own reader is followed.
    if (readerPath && !/^\/reader\/[1-9]\d*(?:\?|$)/.test(readerPath)) return invalid();
    const page = count(value.page);
    const versionId = id(value.version_id);
    const entryId = text(value.id) || invalid();
    return {
        key: `${versionId}:${entryId}`,
        versionId,
        entryId,
        label: text(value.label),
        page: text(value.page_label) || (page ? String(page) : ''),
        readerPath,
        item: readItem(value.item),
    };
};

const readEntry = (value: unknown): ContentsEntry => {
    if (!isRecord(value) || !Array.isArray(value.contributors)) return invalid();
    const alsoIn = value.also_in ?? [];
    if (!Array.isArray(alsoIn)) return invalid();
    return {
        ...readPlace(value),
        genre: isEntryGenre(value.genre) ? value.genre : '',
        credits: value.contributors.map(readCredit).filter((credit) => credit.name !== ''),
        alsoIn: alsoIn.map(readPlace),
    };
};

export const readContentsEntries = (value: unknown): ContentsEntriesPage => {
    if (!isRecord(value) || !Array.isArray(value.entries)) return invalid();
    return {
        entries: value.entries.map(readEntry),
        total: count(value.total),
        pages: count(value.pages),
        complete: value.complete !== false,
    };
};

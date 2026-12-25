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
}
export interface ContentsEntry {
    readonly key: string;
    readonly label: string;
    readonly page: string;
    readonly readerPath: string;
    readonly credits: readonly EntryCredit[];
    readonly item: EntryItem;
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
    };
};

const readEntry = (value: unknown): ContentsEntry => {
    if (!isRecord(value) || !Array.isArray(value.contributors)) return invalid();
    const readerPath = text(value.reader_path);
    // Only a place in this library's own reader is followed.
    if (readerPath && !/^\/reader\/[1-9]\d*(?:\?|$)/.test(readerPath)) return invalid();
    const page = count(value.page);
    return {
        key: `${id(value.version_id)}:${text(value.id) || invalid()}`,
        label: text(value.label),
        page: text(value.page_label) || (page ? String(page) : ''),
        readerPath,
        credits: value.contributors.map(readCredit).filter((credit) => credit.name !== ''),
        item: readItem(value.item),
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

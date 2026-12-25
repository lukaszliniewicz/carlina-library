/** The route of Library Doctor: the numbers, and one page of the findings of a check. */
import { createSend, isRecord, type SessionSettings } from '../sources/sourcesTransport';

export type Group = 'broken' | 'odd' | 'missing';
export type Check =
    | 'file_gone'
    | 'no_file'
    | 'file_waiting'
    | 'contents_outdated'
    | 'file_year'
    | 'same_number'
    | 'same_person'
    | 'no_type'
    | 'no_cover'
    | 'no_description'
    | 'no_date'
    | 'no_language'
    | 'nobody_named'
    | 'no_publisher'
    | 'no_number'
    | 'no_contents'
    | 'contents_draft'
    | 'contents_names'
    | 'unused_person';

export interface Overview {
    looked_at: { items: number; people: number };
    /** False when the time ran out before everything was looked at. */
    complete: boolean;
    /** When the stored files were last looked through, if ever. */
    files_as_of: string | null;
    checks: { check: Check; group: Group; found: number }[];
}

export interface ItemRow {
    item: {
        id: number;
        title: string;
        type_label: string;
        status: string;
        parent: { id: number; title: string } | null;
        url: string | null;
        edit_url: string | null;
    };
    /** What was found, by check. */
    detail: Record<string, unknown>;
}

export interface PeopleRow {
    people: {
        id: number;
        name: string;
        slug: string;
        /** Somebody with an account on this site. */
        network: boolean;
        items: number;
        entries: number;
    }[];
    detail: Record<string, unknown>;
}

export interface Findings {
    check: Check;
    total: number;
    page: number;
    pages: number;
    complete: boolean;
    files_as_of: string | null;
    rows: (ItemRow | PeopleRow)[];
}

/** What is looked at: everything, or one item with all that is below it. */
export interface Scope {
    item: number;
    drafts: boolean;
}

const isOverview = (value: unknown): value is Overview =>
    isRecord(value) &&
    isRecord(value.looked_at) &&
    typeof value.looked_at.items === 'number' &&
    typeof value.looked_at.people === 'number' &&
    Array.isArray(value.checks) &&
    value.checks.every(
        (each) =>
            isRecord(each) &&
            typeof each.check === 'string' &&
            typeof each.group === 'string' &&
            typeof each.found === 'number',
    );

const isRow = (value: unknown): value is ItemRow | PeopleRow =>
    isRecord(value) &&
    (isRecord(value.item)
        ? typeof value.item.id === 'number' && typeof value.item.title === 'string'
        : Array.isArray(value.people) &&
          value.people.every((each) => isRecord(each) && typeof each.name === 'string'));

const isFindings = (value: unknown): value is Findings =>
    isRecord(value) &&
    typeof value.check === 'string' &&
    typeof value.total === 'number' &&
    typeof value.pages === 'number' &&
    Array.isArray(value.rows) &&
    value.rows.every(isRow);

export function createDoctorClient(settings: SessionSettings) {
    const send = createSend(settings);
    const query = ({ item, drafts }: Scope, more: Record<string, string> = {}) => {
        const params = new URLSearchParams(more);
        if (item) params.set('item', String(item));
        if (drafts) params.set('drafts', '1');
        const text = params.toString();
        return text ? `doctor?${text}` : 'doctor';
    };
    return {
        overview: (scope: Scope) => send('GET', query(scope), isOverview),
        findings: (check: Check, page: number, scope: Scope) =>
            send('GET', query(scope, { check, page: String(page) }), isFindings),
    };
}

export type DoctorClient = ReturnType<typeof createDoctorClient>;

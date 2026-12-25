/** What the server says about an issue of a periodical: what it takes over, and whether its number is there already. */
import { createSend, isRecord, type SessionSettings } from '../../manage/sources/sourcesTransport';

export interface IssueRead {
    periodical: { id: number; title: string };
    defaults: {
        publisher: string;
        identifier_1: string;
        container_title: string;
        language_code: string;
        /** Further languages. */
        language_codes: string[];
        tags: string[];
        categories: number[];
        visibility: string;
        access_level: string;
        is_unlisted: boolean;
    };
    suggested_title: string;
    same_number: {
        total: number;
        issues: { id: number; title: string; status: string; edit_url: string | null }[];
    };
}

export interface IssueQuestion {
    periodical: number;
    volume: string;
    number: string;
    date: string;
    /** The issue being edited, which is not a second one of itself. */
    except: number;
}

const texts = (value: unknown) =>
    Array.isArray(value) && value.every((each) => typeof each === 'string');

const isIssueRead = (value: unknown): value is IssueRead =>
    isRecord(value) &&
    isRecord(value.periodical) &&
    typeof value.periodical.id === 'number' &&
    typeof value.periodical.title === 'string' &&
    isRecord(value.defaults) &&
    [
        value.defaults.publisher,
        value.defaults.identifier_1,
        value.defaults.container_title,
        value.defaults.language_code,
        value.defaults.visibility,
        value.defaults.access_level,
        value.suggested_title,
    ].every((each) => typeof each === 'string') &&
    typeof value.defaults.is_unlisted === 'boolean' &&
    texts(value.defaults.language_codes) &&
    texts(value.defaults.tags) &&
    Array.isArray(value.defaults.categories) &&
    value.defaults.categories.every((each) => typeof each === 'number') &&
    isRecord(value.same_number) &&
    typeof value.same_number.total === 'number' &&
    Array.isArray(value.same_number.issues) &&
    value.same_number.issues.every(
        (each) => isRecord(each) && typeof each.id === 'number' && typeof each.title === 'string',
    );

export function readIssue(settings: SessionSettings, question: IssueQuestion) {
    const params = new URLSearchParams();
    for (const key of ['volume', 'number', 'date'] as const)
        if (question[key].trim()) params.set(key, question[key].trim());
    if (question.except) params.set('except', String(question.except));
    const query = params.toString();
    return createSend(settings)(
        'GET',
        `items/${question.periodical}/issue-defaults${query ? `?${query}` : ''}`,
        isIssueRead,
    );
}

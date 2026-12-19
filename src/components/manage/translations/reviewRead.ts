/**
 * Readers for the provider's answers. Each checks what the screens rely on and
 * throws `MalformedAnswer` otherwise, so a screen never renders half a shape; fields
 * the screens only show are given safe defaults when an older provider leaves them out.
 */
import type {
    ConfirmResult,
    GrantEntry,
    GrantsPage,
    HandedIn,
    IntentResult,
    ItemsPage,
    MachineCheck,
    PassageFormat,
    RefusedPassage,
    Returned,
    ReviewCan,
    ReviewCounts,
    ReviewItem,
    ReviewLive,
    ReviewPassage,
    ReviewPerson,
    ReviewRole,
    ReviewRow,
    ReviewScope,
    ReviewState,
    ReviewSuggestion,
    ReviewSummary,
    ReviewVersion,
    ReviewVersionWithText,
    ReviewVia,
    SummaryKind,
    SummaryLanguage,
} from './reviewTypes';

export class MalformedAnswer extends Error {
    code = 'malformed';
    constructor(what: string) {
        super(`The translation review answer is malformed: ${what}`);
    }
}

type Data = Record<string, unknown>;

const isObject = (value: unknown): value is Data =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

function object(value: unknown, what: string): Data {
    if (!isObject(value)) throw new MalformedAnswer(what);
    return value;
}

function list(value: unknown, what: string): unknown[] {
    if (!Array.isArray(value)) throw new MalformedAnswer(what);
    return value;
}

function text(value: unknown, what: string): string {
    if (typeof value !== 'string') throw new MalformedAnswer(what);
    return value;
}

const textOr = <T>(value: unknown, fallback: T): string | T =>
    typeof value === 'string' ? value : fallback;
const count = (value: unknown): number =>
    typeof value === 'number' && Number.isFinite(value) && value > 0 ? Math.floor(value) : 0;
const via = (value: unknown): ReviewVia => (value === 'agent' ? 'agent' : 'person');

function person(value: unknown): ReviewPerson | null {
    if (!isObject(value) || typeof value.id !== 'number' || typeof value.name !== 'string')
        return null;
    return { id: value.id, name: value.name };
}

function machineCheck(value: unknown): MachineCheck | null {
    if (!isObject(value) || typeof value.at !== 'string') return null;
    return {
        at: value.at,
        by: person(value.by),
        worker: textOr(value.worker, null),
        note: textOr(value.note, ''),
        doubts: Array.isArray(value.doubts)
            ? value.doubts.filter((key): key is string => typeof key === 'string')
            : [],
    };
}

function live(value: unknown): ReviewLive | null {
    if (!isObject(value) || typeof value.published_at !== 'string') return null;
    const reviewedBy = person(value.reviewed_by);
    return {
        mode: value.mode === 'review' ? 'review' : 'model',
        version: count(value.version),
        published_at: value.published_at,
        published_by: person(value.published_by),
        worker: textOr(value.worker, null),
        reviewed_by: reviewedBy,
        reviewed_at: textOr(value.reviewed_at, null),
        reviewed_via: reviewedBy ? via(value.reviewed_via) : null,
    };
}

const STATES: readonly ReviewState[] = ['missing', 'to_review', 'reviewed'];

/** One item row (section 7.2). */
function readRow(value: unknown): ReviewRow {
    const row = object(value, 'item row');
    const state = text(row.state, 'state');
    if (!STATES.includes(state as ReviewState)) throw new MalformedAnswer('state');
    const flags = isObject(row.flags) ? row.flags : {};
    const urls = isObject(row.urls) ? row.urls : {};
    return {
        ref: text(row.ref, 'ref'),
        kind: text(row.kind, 'kind'),
        title: textOr(row.title, null),
        source_title: textOr(row.source_title, ''),
        state: state as ReviewState,
        flags: {
            source_changed: flags.source_changed === true,
            has_draft: flags.has_draft === true,
            submitted: flags.submitted === true,
        },
        suggestion_count: count(row.suggestion_count),
        revision: typeof row.revision === 'number' ? row.revision : 0,
        live: live(row.live),
        machine_checked: machineCheck(row.machine_checked),
        urls: { source: textOr(urls.source, null), translation: textOr(urls.translation, null) },
        within: Array.isArray(row.within)
            ? row.within.filter(isObject).map((entry) => ({
                  ref: textOr(entry.ref, ''),
                  label: textOr(entry.label, textOr(entry.ref, '')),
              }))
            : [],
        opens: row.opens === 'link' ? 'link' : 'editor',
        open_url: textOr(row.open_url, null),
        updated_at: textOr(row.updated_at, null),
    };
}

const FORMATS: readonly PassageFormat[] = ['plain', 'text', 'html'];

function passage(value: unknown): ReviewPassage {
    const entry = object(value, 'passage');
    const format = text(entry.format, 'passage format');
    if (!FORMATS.includes(format as PassageFormat)) throw new MalformedAnswer('passage format');
    return {
        key: text(entry.key, 'passage key'),
        label: textOr(entry.label, ''),
        context: textOr(entry.context, null),
        format: format as PassageFormat,
        line_breaks: typeof entry.line_breaks === 'number' ? entry.line_breaks : null,
        source: textOr(entry.source, ''),
        working: textOr(entry.working, null),
        live: textOr(entry.live, null),
        fingerprint: textOr(entry.fingerprint, ''),
        source_changed: entry.source_changed === true,
    };
}

function suggestion(value: unknown): ReviewSuggestion | null {
    if (!isObject(value) || typeof value.id !== 'number' || typeof value.key !== 'string')
        return null;
    const state = value.state === 'applied' || value.state === 'declined' ? value.state : 'open';
    return {
        id: value.id,
        key: value.key,
        fingerprint: textOr(value.fingerprint, ''),
        text: textOr(value.text, ''),
        note: textOr(value.note, ''),
        state,
        by: person(value.by),
        by_via: via(value.by_via),
        at: textOr(value.at, ''),
        base_text: textOr(value.base_text, null),
    };
}

const CAN_KEYS: readonly (keyof ReviewCan)[] = [
    'view',
    'take',
    'save',
    'confirm',
    'submit',
    'publish',
    'publish_model',
    'check',
    'accept',
    'return',
    'restore',
    'withdraw',
    'discard',
    'suggest',
];

function handedIn(value: unknown): HandedIn | null {
    if (!isObject(value) || typeof value.at !== 'string') return null;
    return {
        by: person(value.by),
        via: via(value.via),
        worker: textOr(value.worker, null),
        at: value.at,
        note: textOr(value.note, ''),
    };
}

function returned(value: unknown): Returned | null {
    const by = isObject(value) ? person(value.by) : null;
    if (!isObject(value) || !by || typeof value.at !== 'string') return null;
    return { by, via: via(value.via), at: value.at, note: textOr(value.note, '') };
}

/** One item in one language (section 7.3); passages may be absent after an intent. */
export function readItem(value: unknown): ReviewItem {
    const item = object(value, 'item');
    const can = object(item.can, 'can');
    const next = isObject(item.next) && typeof item.next.ref === 'string' ? item.next : null;
    return {
        ...readRow(item),
        language: text(item.language, 'language'),
        dir: item.dir === 'rtl' ? 'rtl' : 'ltr',
        source_language: textOr(item.source_language, 'en'),
        source_hash: textOr(item.source_hash, ''),
        passages: Array.isArray(item.passages) ? item.passages.map(passage) : [],
        passages_total: count(item.passages_total),
        written_by: person(item.written_by),
        written_as:
            item.written_as === 'person' || item.written_as === 'model' ? item.written_as : null,
        handed_in: handedIn(item.handed_in),
        returned: returned(item.returned),
        suggestions: Array.isArray(item.suggestions)
            ? item.suggestions
                  .map(suggestion)
                  .filter((entry): entry is ReviewSuggestion => entry !== null)
            : [],
        can: Object.fromEntries(
            CAN_KEYS.map((key) => [key, can[key] === true]),
        ) as unknown as ReviewCan,
        next: next ? { ref: next.ref as string, title: textOr(next.title, null) } : null,
    };
}

const COUNT_KEYS: readonly (keyof ReviewCounts)[] = [
    'missing',
    'to_review',
    'reviewed',
    'source_changed',
    'has_draft',
    'submitted',
    'suggestions',
];
const ROLES: readonly ReviewRole[] = ['staff', 'editor', 'reviewer'];

function summaryKind(value: unknown): SummaryKind {
    const kind = object(value, 'summary kind');
    const counts = isObject(kind.counts) ? kind.counts : {};
    return {
        kind: text(kind.kind, 'summary kind'),
        label: textOr(kind.label, text(kind.kind, 'summary kind')),
        opens: kind.opens === 'link' ? 'link' : 'editor',
        total: count(kind.total),
        counts: Object.fromEntries(
            COUNT_KEYS.map((key) => [key, count(counts[key])]),
        ) as unknown as ReviewCounts,
    };
}

function summaryLanguage(value: unknown): SummaryLanguage {
    const entry = object(value, 'summary language');
    const role = text(entry.role, 'role');
    if (!ROLES.includes(role as ReviewRole)) throw new MalformedAnswer('role');
    return {
        language: text(entry.language, 'language'),
        role: role as ReviewRole,
        kinds: list(entry.kinds, 'summary kinds').map(summaryKind),
    };
}

/** `GET summary` (section 7.1). */
export function readSummary(value: unknown): ReviewSummary {
    const summary = object(value, 'summary');
    return {
        owner: textOr(summary.owner, 'library'),
        label: textOr(summary.label, ''),
        features: Array.isArray(summary.features)
            ? summary.features.filter((entry): entry is string => typeof entry === 'string')
            : [],
        languages: list(summary.languages, 'summary languages').map(summaryLanguage),
    };
}

/** `GET items` (section 7.2). */
export function readItemsPage(value: unknown): ItemsPage {
    const page = object(value, 'items');
    return {
        page: count(page.page) || 1,
        per_page: count(page.per_page) || 25,
        total: count(page.total),
        items: list(page.items, 'items').map(readRow),
    };
}

/** An intent's or a restore's answer (section 7.4): the result and the item without passages. */
export function readIntentAnswer(value: unknown): { result: IntentResult; item: ReviewItem } {
    const answer = object(value, 'intent answer');
    return { result: text(answer.result, 'result') as IntentResult, item: readItem(answer.item) };
}

function version(value: unknown): ReviewVersion {
    const entry = object(value, 'version');
    if (typeof entry.id !== 'number') throw new MalformedAnswer('version id');
    const acceptedBy = person(entry.accepted_by);
    return {
        id: entry.id,
        published_at: text(entry.published_at, 'published_at'),
        mode: entry.mode === 'review' ? 'review' : 'model',
        written_by: person(entry.written_by),
        accepted_by: acceptedBy,
        accepted_via: acceptedBy ? via(entry.accepted_via) : null,
        published_by: person(entry.published_by),
        machine_checked: machineCheck(entry.machine_checked),
        source_hash: textOr(entry.source_hash, ''),
        current: entry.current === true,
    };
}

/** `GET items/{ref}/history` (section 7.5). */
export function readHistory(value: unknown): ReviewVersion[] {
    return list(object(value, 'history').versions, 'versions').map(version);
}

/** `GET items/{ref}/history/{id}` (section 7.5). */
export function readVersion(value: unknown): ReviewVersionWithText {
    const entry = object(object(value, 'version answer').version, 'version');
    return {
        ...version(entry),
        passages: list(entry.passages, 'version passages').map((raw) => {
            const one = object(raw, 'version passage');
            const format = textOr(one.format, 'plain');
            return {
                key: text(one.key, 'version passage key'),
                label: textOr(one.label, ''),
                format: FORMATS.includes(format as PassageFormat)
                    ? (format as PassageFormat)
                    : 'plain',
                text: textOr(one.text, ''),
            };
        }),
    };
}

/** `POST confirm` (section 7.7). */
export function readConfirm(value: unknown): ConfirmResult[] {
    return list(object(value, 'confirm answer').results, 'results').map((raw) => {
        const result = object(raw, 'confirm result');
        const error = isObject(result.error) ? result.error : null;
        return {
            ref: text(result.ref, 'confirm ref'),
            ...(typeof result.result === 'string' ? { result: result.result } : {}),
            ...(error
                ? {
                      error: {
                          code: textOr(error.code, 'unknown'),
                          message: textOr(error.message, ''),
                      },
                  }
                : {}),
        };
    });
}

function scope(value: unknown): ReviewScope {
    if (!isObject(value) || typeof value.owner !== 'string') return {};
    const out: { owner: string; kind?: string; refs?: string[] } = { owner: value.owner };
    if (typeof value.kind === 'string') out.kind = value.kind;
    if (Array.isArray(value.refs))
        out.refs = value.refs.filter((ref): ref is string => typeof ref === 'string');
    return out;
}

function grant(value: unknown): GrantEntry | null {
    if (!isObject(value) || typeof value.id !== 'string') return null;
    return {
        id: value.id,
        language: textOr(value.language, ''),
        role: value.role === 'editor' ? 'editor' : 'reviewer',
        scope: scope(value.scope),
        expires_at: textOr(value.expires_at, null),
        assignment: typeof value.assignment === 'number' ? value.assignment : null,
    };
}

/** `GET grants` (section 11.3): who holds a role in a language. */
export function readGrants(value: unknown): GrantsPage {
    const page = object(value, 'grants');
    return {
        page: count(page.page) || 1,
        per_page: count(page.per_page) || 25,
        total: count(page.total),
        people: list(page.people, 'people').map((raw) => {
            const entry = object(raw, 'person');
            const user = person(entry.user);
            if (!user) throw new MalformedAnswer('person');
            return {
                user,
                grants: list(entry.grants, 'grants')
                    .map(grant)
                    .filter((one): one is GrantEntry => one !== null),
            };
        }),
    };
}

/** The refused passages a refusal carries (section 8), as sent back. */
export function refusedPassages(data: unknown): RefusedPassage[] {
    if (!isObject(data) || !Array.isArray(data.passages)) return [];
    return data.passages.filter(isObject).map((entry) => ({
        key: textOr(entry.key, ''),
        reason: textOr(entry.reason, ''),
        text: textOr(entry.text, null),
        placed: textOr(entry.placed, null),
    }));
}

/** Any answer whose shape the screen ignores (a decision on a suggestion). */
export const readAnything = (value: unknown): unknown => value;

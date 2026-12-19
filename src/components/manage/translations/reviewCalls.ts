/**
 * Every request the Library's Translations screens make, and the bodies they send, built
 * pure (no imports but types), as the theme's calls.js builds them. One function per
 * route; reviewClient.ts sends the result through the Library's REST transport. Query
 * values are strings, and nothing boolean travels in a query.
 *
 * Paths are relative to the Library's REST namespace (`freeLibrarySettings.rest_url`),
 * so the provider's `rest_base` loses its namespace first (reviewRoot).
 */
import type {
    ReviewFilter,
    ReviewItem,
    ReviewRow,
    ReviewScope,
    ReviewSuggestion,
} from './reviewTypes';

/** A review ref: `<kind>.<id>`, as the contract's schema allows. */
export const REF = /^[a-z][a-z0-9_]{0,31}\.[A-Za-z0-9_-]{1,64}$/;

export interface ReviewCall {
    path: string;
    method: 'GET' | 'POST';
    data?: unknown;
}

/** The Library namespace every Library route lives in. */
const NAMESPACE = 'free-library/v1/';

/** The provider's base relative to the Library namespace: `translation-review`. */
export function reviewRoot(restBase: string | undefined): string {
    const base = (restBase || '').replace(/^\/+|\/+$/g, '');
    if (base.startsWith(NAMESPACE)) return base.slice(NAMESPACE.length);
    return 'translation-review';
}

function queryPath(path: string, entries: [string, string | number | null | undefined][]) {
    const params = new URLSearchParams();
    for (const [key, value] of entries)
        if (value !== null && value !== undefined && value !== '') params.set(key, String(value));
    const text = params.toString();
    return text ? `${path}?${text}` : path;
}

/** `GET summary` (section 7.1). */
export function summaryCall(root: string): ReviewCall {
    return { path: `${root}/summary`, method: 'GET' };
}

export interface QueueArgs {
    language: string;
    filter?: ReviewFilter | null;
    kind?: string | null;
    search?: string | null;
    page?: number;
    per_page?: number;
}

/** `GET items` (section 7.2): one page of the queue as filtered. */
export function queueCall(root: string, args: QueueArgs): ReviewCall {
    return {
        path: queryPath(`${root}/items`, [
            ['language', args.language],
            ['filter', args.filter && args.filter !== 'all' ? args.filter : null],
            ['kind', args.kind],
            ['search', args.search],
            ['page', args.page ?? 1],
            ['per_page', args.per_page ?? 25],
        ]),
        method: 'GET',
    };
}

/** `GET items` with `refs`: the rows for these refs, in this order, titles among them. */
export function rowsCall(root: string, language: string, refs: string[]): ReviewCall {
    // The refs join with commas, exactly as the route takes them (never `refs[]=`). Only well-formed refs go:
    // they come from grant scopes, and one carrying `&`, `,` or `/` would otherwise change the request.
    const valid = refs.filter((ref) => REF.test(ref));
    return {
        path:
            `${root}/items?language=${encodeURIComponent(language)}` +
            `&refs=${valid.join(',')}&per_page=${Math.min(50, Math.max(1, valid.length))}`,
        method: 'GET',
    };
}

export interface ItemArgs {
    language: string;
    filter?: ReviewFilter | null;
    kind?: string | null;
    from?: number;
    limit?: number;
}

/** `GET items/{ref}` (section 7.3); `filter` and `kind` decide only `next`. */
export function itemCall(root: string, ref: string, args: ItemArgs): ReviewCall {
    return {
        path: queryPath(`${root}/items/${ref}`, [
            ['language', args.language],
            ['filter', args.filter && args.filter !== 'all' ? args.filter : null],
            ['kind', args.kind],
            ['from', args.from ?? 0],
            ['limit', args.limit ?? 200],
        ]),
        method: 'GET',
    };
}

/** `POST items/{ref}` (section 7.4): one intent. */
export function intentCall(root: string, ref: string, body: IntentBody): ReviewCall {
    return { path: `${root}/items/${ref}`, method: 'POST', data: body };
}

/** `GET items/{ref}/history` (section 7.5). */
export function historyCall(root: string, ref: string, language: string): ReviewCall {
    return {
        path: queryPath(`${root}/items/${ref}/history`, [['language', language]]),
        method: 'GET',
    };
}

/** `GET items/{ref}/history/{id}` (section 7.5). */
export function versionCall(root: string, ref: string, id: number, language: string): ReviewCall {
    return {
        path: queryPath(`${root}/items/${ref}/history/${id}`, [['language', language]]),
        method: 'GET',
    };
}

/** `POST items/{ref}/history/{id}/restore` (section 7.5). */
export function restoreCall(
    root: string,
    ref: string,
    id: number,
    body: { language: string; revision: number },
): ReviewCall {
    return { path: `${root}/items/${ref}/history/${id}/restore`, method: 'POST', data: body };
}

/** `POST confirm` (section 7.7): "Looks right" for several rows. */
export function confirmCall(root: string, body: ConfirmBody): ReviewCall {
    return { path: `${root}/confirm`, method: 'POST', data: body };
}

/** `GET grants` (section 11.3, the Library's staff-only read). */
export function grantsCall(
    root: string,
    args: { language: string; page?: number; per_page?: number },
): ReviewCall {
    return {
        path: queryPath(`${root}/grants`, [
            ['language', args.language],
            ['page', args.page ?? 1],
            ['per_page', args.per_page ?? 25],
        ]),
        method: 'GET',
    };
}

/** `POST suggestions/{id}` (section 7.6): an editor's decision on one suggestion. */
export function decideSuggestionCall(
    root: string,
    id: number,
    body: SuggestionDecisionBody,
): ReviewCall {
    return { path: `${root}/suggestions/${id}`, method: 'POST', data: body };
}

// ------------------------------------------------------------------
// Bodies (section 7.4). A person's acts from a browser: none says `as: model`.
// ------------------------------------------------------------------

export interface SentPassage {
    key: string;
    fingerprint: string;
    text: string;
}

interface IntentBase {
    language: string;
    source_hash: string;
    revision: number;
}

export type IntentBody = IntentBase &
    (
        | { intent: 'save' | 'accept'; passages: SentPassage[] }
        | { intent: 'submit'; passages: SentPassage[]; note: string }
        | { intent: 'publish'; as: 'person'; passages: SentPassage[] }
        | { intent: 'mark_reviewed' | 'withdraw' | 'discard' }
        | { intent: 'return'; note: string }
    );

/** Save corrections for later, staying on the item. */
export function saveIntentBody(base: IntentBase, passages: SentPassage[]): IntentBody {
    return { ...base, intent: 'save', passages };
}

/** Confirm the live text is right, with no corrections. */
export function markReviewedIntentBody(base: IntentBase): IntentBody {
    return { ...base, intent: 'mark_reviewed' };
}

/** Hand in corrections for an editor to read. */
export function submitIntentBody(base: IntentBase, passages: SentPassage[]): IntentBody {
    return { ...base, intent: 'submit', passages, note: '' };
}

/** Publish corrections as a person (an editor, or staff). */
export function publishIntentBody(base: IntentBase, passages: SentPassage[]): IntentBody {
    return { ...base, intent: 'publish', as: 'person', passages };
}

/** Accept what was handed in and publish it, with any corrections made to it. */
export function acceptIntentBody(base: IntentBase, passages: SentPassage[]): IntentBody {
    return { ...base, intent: 'accept', passages };
}

/** Send what was handed in back, with the note saying what should be changed. */
export function returnIntentBody(base: IntentBase, note: string): IntentBody {
    return { ...base, intent: 'return', note: note.trim().slice(0, 2000) };
}

/** Take the translation off the site (staff). */
export function withdrawIntentBody(base: IntentBase): IntentBody {
    return { ...base, intent: 'withdraw' };
}

/** Delete the saved draft; the live text stays. */
export function discardIntentBody(base: IntentBase): IntentBody {
    return { ...base, intent: 'discard' };
}

/** What every intent on this item carries, as it was last read. */
export function intentBase(item: Pick<ReviewItem, 'language' | 'source_hash' | 'revision'>) {
    return { language: item.language, source_hash: item.source_hash, revision: item.revision };
}

export interface ConfirmBody {
    language: string;
    items: { ref: string; revision: number }[];
}

/** "Looks right" for these rows, each at the revision it was read with. */
export function confirmBody(language: string, rows: Pick<ReviewRow, 'ref' | 'revision'>[]) {
    return { language, items: rows.map((row) => ({ ref: row.ref, revision: row.revision })) };
}

export interface SuggestionDecisionBody {
    state: 'applied' | 'declined';
    note?: string;
}

/** A decision on a suggestion, with the note only when one was written. */
export function suggestionDecisionBody(
    state: 'applied' | 'declined',
    note = '',
): SuggestionDecisionBody {
    const written = note.trim().slice(0, 2000);
    return written ? { state, note: written } : { state };
}

/**
 * Whether a refused decision still settled what was asked: `review_suggestion_decided`
 * carrying the suggestion already in the state that was sent counts as done (section 7.6).
 */
export function decisionSettled(
    error: { code?: string; data?: { suggestion?: Partial<ReviewSuggestion> } } | null,
    state: 'applied' | 'declined',
): boolean {
    return error?.code === 'review_suggestion_decided' && error.data?.suggestion?.state === state;
}

// ------------------------------------------------------------------
// What the item offers, from its `can` (section 7.3), never guessed.
// ------------------------------------------------------------------

export type ItemAction =
    'open' | 'accept' | 'return' | 'publish' | 'submit' | 'confirm' | 'save' | 'skip';

export interface OfferedAction {
    action: ItemAction;
    kind: 'primary' | 'default' | 'quiet';
}

/**
 * The action bar's buttons, in order, with at most one filled: the next step.
 * `changed` is whether the person changed a passage in this visit.
 */
export function itemActions(
    item: Pick<ReviewItem, 'can' | 'flags' | 'handed_in' | 'opens' | 'open_url' | 'state' | 'next'>,
    changed: boolean,
): OfferedAction[] {
    const can = item.can;
    const out: OfferedAction[] = [];
    if (item.opens === 'link') {
        if (item.open_url) out.push({ action: 'open', kind: 'primary' });
        return out;
    }
    const draft = item.flags.has_draft;
    if (isReviewing(item)) {
        out.push({ action: 'accept', kind: 'primary' });
        if (can.return) out.push({ action: 'return', kind: 'default' });
    } else {
        // Publishing needs a text to publish: the provider refuses an unchanged one.
        if (can.publish && (changed || draft)) out.push({ action: 'publish', kind: 'primary' });
        else if (!can.publish && can.submit && (changed || draft))
            out.push({ action: 'submit', kind: 'primary' });
        else if (
            can.confirm &&
            !changed &&
            !draft &&
            item.state === 'to_review' &&
            !item.flags.source_changed
        )
            out.push({ action: 'confirm', kind: 'primary' });
        if (can.save && changed) out.push({ action: 'save', kind: 'default' });
    }
    if (item.next) out.push({ action: 'skip', kind: 'quiet' });
    return out;
}

/** Whether the person reads what someone handed in, to accept it or send it back. */
export function isReviewing(item: Pick<ReviewItem, 'can' | 'flags' | 'handed_in'>): boolean {
    return Boolean(item.flags.submitted && item.handed_in && item.can.accept);
}

/** Whether the passages can be changed here. */
export function isEditable(item: Pick<ReviewItem, 'can' | 'flags' | 'handed_in' | 'opens'>) {
    return item.opens !== 'link' && (isReviewing(item) || item.can.save);
}

/** Whether a row may be ticked for "Looks right": live text no one has confirmed, nothing pending. */
export function confirmable(row: Pick<ReviewRow, 'state' | 'opens' | 'flags'>): boolean {
    return (
        row.state === 'to_review' &&
        row.opens === 'editor' &&
        !row.flags.source_changed &&
        !row.flags.has_draft &&
        !row.flags.submitted
    );
}

// ------------------------------------------------------------------
// Scopes, for the read-only list of who holds a role (section 3.2).
// ------------------------------------------------------------------

export type DescribedScope =
    | { type: 'everything' }
    | { type: 'owner'; owner: string }
    | { type: 'kind'; owner: string; kind: string }
    | { type: 'refs'; owner: string; refs: string[] };

/** What a scope says: everything, one owner, one kind of it, or named things of it. */
export function describeScope(scope: ReviewScope | null | undefined): DescribedScope {
    if (!scope || !('owner' in scope) || typeof scope.owner !== 'string')
        return { type: 'everything' };
    if (Array.isArray(scope.refs))
        return { type: 'refs', owner: scope.owner, refs: [...scope.refs] };
    if (typeof scope.kind === 'string')
        return { type: 'kind', owner: scope.owner, kind: scope.kind };
    return { type: 'owner', owner: scope.owner };
}

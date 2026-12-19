/**
 * The review contract's shapes (contract v1, README sections 5, 7 and 11.3) as the
 * Library's Translations screens read them. Only what the screens use is typed; the
 * readers in reviewRead.ts check each answer before a screen sees it.
 */

export type ReviewState = 'missing' | 'to_review' | 'reviewed';
type ReviewFlag = 'source_changed' | 'has_draft' | 'submitted';
export type ReviewFilter = 'all' | ReviewState | ReviewFlag | 'suggestions';
export type ReviewRole = 'staff' | 'editor' | 'reviewer';
export type ReviewVia = 'person' | 'agent';
export type PassageFormat = 'plain' | 'text' | 'html';

export interface ReviewPerson {
    id: number;
    name: string;
}

export interface ReviewLive {
    mode: 'model' | 'review';
    version: number;
    published_at: string;
    published_by: ReviewPerson | null;
    worker: string | null;
    reviewed_by: ReviewPerson | null;
    reviewed_at: string | null;
    reviewed_via: ReviewVia | null;
}

export interface MachineCheck {
    at: string;
    by: ReviewPerson | null;
    worker: string | null;
    note: string;
    doubts: string[];
}

interface ReviewWithin {
    ref: string;
    label: string;
}

/** An item row (section 7.2). */
export interface ReviewRow {
    ref: string;
    kind: string;
    title: string | null;
    source_title: string;
    state: ReviewState;
    flags: Record<ReviewFlag, boolean>;
    suggestion_count: number;
    revision: number;
    live: ReviewLive | null;
    machine_checked: MachineCheck | null;
    urls: { source: string | null; translation: string | null };
    within: ReviewWithin[];
    opens: 'editor' | 'link';
    open_url: string | null;
    updated_at: string | null;
}

/** A passage of one item (section 7.3). */
export interface ReviewPassage {
    key: string;
    label: string;
    context: string | null;
    format: PassageFormat;
    line_breaks: number | null;
    source: string;
    working: string | null;
    live: string | null;
    fingerprint: string;
    source_changed: boolean;
}

/** A reader's suggestion for one passage (section 7.6). */
export interface ReviewSuggestion {
    id: number;
    key: string;
    fingerprint: string;
    text: string;
    note: string;
    state: 'open' | 'applied' | 'declined';
    by: ReviewPerson | null;
    by_via: ReviewVia;
    at: string;
    base_text: string | null;
}

export interface ReviewCan {
    view: boolean;
    take: boolean;
    save: boolean;
    confirm: boolean;
    submit: boolean;
    publish: boolean;
    publish_model: boolean;
    check: boolean;
    accept: boolean;
    return: boolean;
    restore: boolean;
    withdraw: boolean;
    discard: boolean;
    suggest: boolean;
}

export interface HandedIn {
    by: ReviewPerson | null;
    via: ReviewVia;
    worker: string | null;
    at: string;
    note: string;
}

export interface Returned {
    by: ReviewPerson;
    via: ReviewVia;
    at: string;
    note: string;
}

/** One item in one language (section 7.3). */
export interface ReviewItem extends ReviewRow {
    language: string;
    dir: 'ltr' | 'rtl';
    source_language: string;
    source_hash: string;
    passages: ReviewPassage[];
    passages_total: number;
    written_by: ReviewPerson | null;
    written_as: 'person' | 'model' | null;
    handed_in: HandedIn | null;
    returned: Returned | null;
    suggestions: ReviewSuggestion[];
    can: ReviewCan;
    next: { ref: string; title: string | null } | null;
}

export type ReviewCounts = Record<
    | 'missing'
    | 'to_review'
    | 'reviewed'
    | 'source_changed'
    | 'has_draft'
    | 'submitted'
    | 'suggestions',
    number
>;

export interface SummaryKind {
    kind: string;
    label: string;
    opens: 'editor' | 'link';
    total: number;
    counts: ReviewCounts;
}

export interface SummaryLanguage {
    language: string;
    role: ReviewRole;
    kinds: SummaryKind[];
}

/** `GET summary` (section 7.1). */
export interface ReviewSummary {
    owner: string;
    label: string;
    features: string[];
    languages: SummaryLanguage[];
}

export interface ItemsPage {
    page: number;
    per_page: number;
    total: number;
    items: ReviewRow[];
}

/** A published version (section 7.5). */
export interface ReviewVersion {
    id: number;
    published_at: string;
    mode: 'model' | 'review';
    written_by: ReviewPerson | null;
    accepted_by: ReviewPerson | null;
    accepted_via: ReviewVia | null;
    published_by: ReviewPerson | null;
    machine_checked: MachineCheck | null;
    source_hash: string;
    current: boolean;
}

interface VersionPassage {
    key: string;
    label: string;
    format: PassageFormat;
    text: string;
}

export interface ReviewVersionWithText extends ReviewVersion {
    passages: VersionPassage[];
}

export type ReviewScope = Record<string, never> | { owner: string; kind?: string; refs?: string[] };

export interface GrantEntry {
    id: string;
    language: string;
    role: 'reviewer' | 'editor';
    scope: ReviewScope;
    expires_at: string | null;
    assignment: number | null;
}

export interface GrantsPage {
    page: number;
    per_page: number;
    total: number;
    people: { user: ReviewPerson; grants: GrantEntry[] }[];
}

export interface ConfirmResult {
    ref: string;
    result?: string;
    error?: { code: string; message: string };
}

export type IntentResult =
    | 'saved'
    | 'confirmed'
    | 'handed_in'
    | 'published'
    | 'accepted'
    | 'returned'
    | 'withdrawn'
    | 'discarded'
    | 'restored';

/** A refused passage (section 8). */
export interface RefusedPassage {
    key: string;
    reason: string;
    text: string | null;
    placed: string | null;
}

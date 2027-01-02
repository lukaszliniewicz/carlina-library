/** The routes for what the scans propose: works that a person takes, skips or corrects. */
import { libraryRestUrl } from '../../../utils/libraryRestTransport';
import { createChecksClient } from './checksClient';
import type { ReviewFilter, ReviewPlace } from './reviewPlace';
import { createSend, isRecord, type SessionSettings } from './sourcesTransport';

/** An item of the catalogue, or only that there is one, when this person may not see it. */
export type ItemRef = { item_id: number; title: string; url: string } | { hidden: true };
type MatchReason = 'isbn' | 'doi' | 'title_author' | 'title';
export type Match = ItemRef & { reason: MatchReason };

/** What became of a work that was added. */
export interface Draft {
    /** `gone`: somebody has deleted the item since. */
    state: 'creating' | 'made' | 'taking_back' | 'gone';
    item:
        | { item_id: number; title: string; status: string; url: string; edit_url: string }
        | { hidden: true }
        | null;
    /** The item was there before, and only got the files. */
    attached: boolean;
}

export interface ProposalFile {
    name: string;
    format: string;
    size_bytes: number;
    /** Why the file could not be read in full, or null. */
    problem: string | null;
    /** How long a recording is. */
    seconds?: number | null;
}

/** The fields a person can correct. */
export interface ProposalFields {
    title: string;
    authors: string[];
    published: string | null;
    language: string | null;
    isbn: string | null;
    doi: string | null;
    item_type: 'book' | 'article' | 'audiobook' | null;
    publisher: string | null;
    series: string | null;
    series_index: string | null;
}

/** What an agent did about a work that still stands. */
export interface Checked {
    /** The details it corrected, with what stood there before: empty for nothing. */
    was: Partial<Record<keyof ProposalFields, string | string[]>>;
    /** The edits that bring that back: null where no correction stood before. */
    back: ProposalEdits;
    /** What the correction rests on, such as "title page", in the agent's words. */
    why: string;
    /** What it could not settle, in its words. */
    unsure: string;
}

export interface Contributor {
    name: string;
    role: 'editor' | 'translator' | 'narrator' | 'contributor';
}

export interface Proposal extends ProposalFields {
    contributors: Contributor[];
    tags: string[];
    id: string;
    /** Sent back with each decision: one about an older state is refused. */
    revision: number;
    state: 'open' | 'deferred' | 'accepted' | 'applied';
    kind: 'new_work' | 'known_work' | 'new_version' | 'duplicate_file';
    source: { id: string; label: string };
    /** Within the source; null while the settings of the source cannot be read. */
    folder: string | null;
    title_from_file_name: boolean;
    /** Fields whose value an online lookup gave and nobody corrected. */
    looked_up: string[];
    file_title: string;
    /** From a list of books: a work without files. */
    imported: boolean;
    place: string | null;
    edition: string | null;
    container: string | null;
    volume: string | null;
    issue: string | null;
    pages: string | null;
    edited: (keyof ProposalFields)[];
    checked: Checked | null;
    files: ProposalFile[];
    cover: boolean;
    needs_check: boolean;
    ignored: boolean;
    matches: Match[];
    version_of: ItemRef | null;
    copy_of: { name: string; folder: string | null; source?: string } | { item: ItemRef } | null;
    draft: Draft | null;
    /** Why the server did not add it, or did not take it back, after somebody asked for it. */
    returned: string | null;
}

export interface ProposalsPage {
    total: number;
    rows: Proposal[];
    counts: Record<ReviewFilter, number>;
    /** How many works are still being added to the catalogue, or to the drafts. */
    adding: number;
    /** The newest work there was: "all of them" leaves out what a scan adds later. */
    up_to_id: string;
}

export type ProposalAction = 'accept' | 'skip' | 'ignore' | 'restore' | 'take_back' | 'publish';
/** `add`: accepted, and published as soon as the draft is made. */
export type Decision = ProposalAction | 'add';
/** An empty value says that there is none; null takes an earlier correction back. */
export type ProposalEdits = Partial<{
    [Key in keyof ProposalFields]: ProposalFields[Key] | '' | null;
}>;

interface Decided {
    done: number;
    changed_count: number;
    more: boolean;
    /** Works that are published as soon as their drafts are made. */
    waiting: number;
}

export const PER_PAGE = 50;

function isProposal(value: unknown): value is Proposal {
    return (
        isRecord(value) &&
        typeof value.id === 'string' &&
        typeof value.revision === 'number' &&
        typeof value.title === 'string' &&
        (value.folder === null || typeof value.folder === 'string') &&
        Array.isArray(value.authors) &&
        Array.isArray(value.contributors) &&
        Array.isArray(value.tags) &&
        Array.isArray(value.files) &&
        Array.isArray(value.matches) &&
        Array.isArray(value.edited)
    );
}

const isRows = (value: unknown): value is { rows: Proposal[] } =>
    isRecord(value) && Array.isArray(value.rows) && value.rows.every(isProposal);

const isPage = (value: unknown): value is ProposalsPage =>
    isRecord(value) &&
    typeof value.total === 'number' &&
    typeof value.up_to_id === 'string' &&
    typeof value.adding === 'number' &&
    isRecord(value.counts) &&
    isRows(value);

const isDecided = (value: unknown): value is Decided =>
    isRecord(value) &&
    typeof value.done === 'number' &&
    typeof value.changed_count === 'number' &&
    typeof value.waiting === 'number' &&
    typeof value.more === 'boolean';

const command = (action: Decision) =>
    action === 'add' ? { action: 'accept', publish: true } : { action };
const seen = (rows: Proposal[]) => rows.map(({ id, revision }) => ({ id, revision }));

export function createProposalsClient(settings: SessionSettings) {
    const send = createSend(settings);
    return {
        checks: createChecksClient(settings),
        /** The address of a work's cover. An image cannot send a header, so the nonce is in it. */
        coverUrl: ({ id, revision }: Proposal) => {
            const query = new URLSearchParams({
                revision: String(revision),
                _wpnonce: settings.rest_nonce,
            });
            return libraryRestUrl(
                settings.rest_url,
                `source-proposals/${id}/cover?${query.toString()}`,
            );
        },
        page: ({ source, filter, q, page }: ReviewPlace) => {
            const query = new URLSearchParams({
                source,
                filter,
                page: String(page),
                per_page: String(PER_PAGE),
            });
            if (q) query.set('search', q);
            return send('GET', `source-proposals?${query.toString()}`, isPage);
        },
        decide: (action: Decision, rows: Proposal[]) =>
            send('POST', 'source-proposals/decide', isDecided, {
                ...command(action),
                rows: seen(rows),
            }),
        /** Add the files of a work to an item that exists. */
        attach: (row: Proposal, itemId: number) =>
            send('POST', 'source-proposals/decide', isDecided, {
                action: 'attach',
                item_id: itemId,
                rows: seen([row]),
            }),
        /** Everything the list holds, on every page. One request may do a part and say so. */
        decideAll: (action: Decision, { source, filter, q }: ReviewPlace, upToId: string) =>
            send('POST', 'source-proposals/decide', isDecided, {
                ...command(action),
                all: { source, filter, search: q, up_to_id: upToId },
            }),
        edit: ({ id, revision }: Proposal, edits: ProposalEdits) =>
            send('POST', `source-proposals/${id}`, isRows, { revision, edits }),
        merge: (rows: Proposal[]) =>
            send('POST', 'source-proposals/merge', isRows, { rows: seen(rows) }),
        split: ({ id, revision }: Proposal) =>
            send('POST', `source-proposals/${id}/split`, isRows, { revision }),
    };
}

export type ProposalsClient = ReturnType<typeof createProposalsClient>;

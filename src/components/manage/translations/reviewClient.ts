/**
 * The provider's routes, sent through the Library's own REST transport with the
 * person's cookie and REST nonce, so each act is the person's own (contract section
 * 3.6). The transport also handles plain-permalink installs (`?rest_route=`) and keeps
 * a refusal's whole `data`, which the item needs to keep typed text where it belongs.
 */
import { libraryRestTransport } from '../../../utils/libraryRestTransport';
import {
    confirmCall,
    decideSuggestionCall,
    grantsCall,
    historyCall,
    intentCall,
    itemCall,
    queueCall,
    restoreCall,
    reviewRoot,
    rowsCall,
    summaryCall,
    versionCall,
    type ConfirmBody,
    type IntentBody,
    type ItemArgs,
    type QueueArgs,
    type ReviewCall,
    type SuggestionDecisionBody,
} from './reviewCalls';
import {
    MalformedAnswer,
    readAnything,
    readConfirm,
    readGrants,
    readHistory,
    readIntentAnswer,
    readItem,
    readItemsPage,
    readSummary,
    readVersion,
} from './reviewRead';
import type { ReviewItem } from './reviewTypes';

/** A refusal in the contract's shape (section 8), or `offline` / `malformed`. */
export class ReviewRefusal extends Error {
    readonly code: string;
    readonly status: number;
    readonly data: Record<string, unknown>;
    constructor(code: string, message: string, status: number, data: Record<string, unknown>) {
        super(message || code);
        this.code = code;
        this.status = status;
        this.data = data;
    }
}

/** The code of whatever a call threw. */
export function codeOf(error: unknown): string {
    if (error instanceof ReviewRefusal || error instanceof MalformedAnswer) return error.code;
    return 'unknown';
}

export interface ReviewSettings {
    rest_url: string;
    rest_nonce: string;
    rest_base?: string | undefined;
}

export function createReviewClient(settings: ReviewSettings) {
    const root = reviewRoot(settings.rest_base);

    async function send<T>(call: ReviewCall, read: (data: unknown) => T): Promise<T> {
        let response: Awaited<ReturnType<typeof libraryRestTransport>>;
        try {
            response = await libraryRestTransport({
                restUrl: settings.rest_url,
                path: call.path,
                method: call.method,
                headers: { 'X-WP-Nonce': settings.rest_nonce },
                ...(call.data === undefined ? {} : { data: call.data }),
            });
        } catch (error) {
            // A fetch that never answered, or an answer that was not JSON.
            const offline = error instanceof TypeError;
            throw new ReviewRefusal(offline ? 'offline' : 'malformed', '', 0, {});
        }
        if (!response.ok) {
            const body = response.data;
            const refusal =
                typeof body === 'object' && body !== null && !Array.isArray(body)
                    ? (body as Record<string, unknown>)
                    : {};
            const data =
                typeof refusal.data === 'object' && refusal.data !== null
                    ? (refusal.data as Record<string, unknown>)
                    : {};
            throw new ReviewRefusal(
                typeof refusal.code === 'string' ? refusal.code : 'unknown',
                typeof refusal.message === 'string' ? refusal.message : '',
                response.status,
                data,
            );
        }
        return read(response.data);
    }

    return {
        summary: () => send(summaryCall(root), readSummary),
        queue: (args: QueueArgs) => send(queueCall(root, args), readItemsPage),
        rows: (language: string, refs: string[]) =>
            send(rowsCall(root, language, refs), readItemsPage),
        /** The item with every passage, read in pages of 200. */
        async item(ref: string, args: ItemArgs): Promise<ReviewItem> {
            const first = await send(itemCall(root, ref, { ...args, from: 0 }), readItem);
            const passages = [...first.passages];
            while (passages.length < first.passages_total) {
                const next = await send(
                    itemCall(root, ref, { ...args, from: passages.length }),
                    readItem,
                );
                if (!next.passages.length) break;
                passages.push(...next.passages);
            }
            return { ...first, passages };
        },
        /** The item's facts and what the person may do, without its text. */
        head: (ref: string, language: string) =>
            send(itemCall(root, ref, { language, from: 0, limit: 1 }), readItem),
        act: (ref: string, body: IntentBody) => send(intentCall(root, ref, body), readIntentAnswer),
        history: (ref: string, language: string) =>
            send(historyCall(root, ref, language), readHistory),
        version: (ref: string, id: number, language: string) =>
            send(versionCall(root, ref, id, language), readVersion),
        restore: (ref: string, id: number, body: { language: string; revision: number }) =>
            send(restoreCall(root, ref, id, body), readIntentAnswer),
        confirm: (body: ConfirmBody) => send(confirmCall(root, body), readConfirm),
        grants: (args: { language: string; page?: number; per_page?: number }) =>
            send(grantsCall(root, args), readGrants),
        decideSuggestion: (id: number, body: SuggestionDecisionBody) =>
            send(decideSuggestionCall(root, id, body), readAnything),
    };
}

export type ReviewClient = ReturnType<typeof createReviewClient>;

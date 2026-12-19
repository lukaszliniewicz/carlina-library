import { useCallback, useLayoutEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';
import { shareTokenHeaders } from '../../hooks/useShareToken';
import { readReadingAnnotation } from '../../services/readingRecords';
import { isReaderProgressSessionCurrent } from './readerProgress';
import type { ReaderAnnotation } from './readerAnnotations';
import type { ReaderPayload } from './readerPayload';
import type { ReaderLoadOwner, readReaderSession } from './useReaderPayload';

type AnnotationType = ReaderAnnotation['annotation_type'];
interface AnnotationDraft {
    annotation_type: AnnotationType;
    locator: unknown;
    selected_text?: string;
    note?: string;
    color?: string;
    citation_text?: string;
}
type AnnotationEdit = { note: string } | { citation_text: string } | { tags: string[] };
type Mutation =
    | { method: 'POST'; draft: AnnotationDraft }
    | { method: 'PUT'; annotation: ReaderAnnotation; edit: AnnotationEdit }
    | { method: 'DELETE'; annotation: ReaderAnnotation };
type Accepted = (annotation: ReaderAnnotation) => boolean;
interface Options {
    owner: ReaderLoadOwner | null;
    payload: ReaderPayload | null;
    session: ReturnType<typeof readReaderSession>;
    shareToken: string;
    annotationsLoading: boolean;
}
interface Operation {
    owner: ReaderLoadOwner;
    key: string;
    controller: AbortController;
}
interface Snapshot {
    owner: ReaderLoadOwner | null;
    pending: string[];
    feedback: Operation | null;
    error: string;
}
const retired = () => new DOMException('Reader write is no longer current.', 'AbortError');
const invalid = () => new Error('Invalid annotation acknowledgement.');

/** Finite reader writes; accepted callbacks run inside their captured session. */
export function useReaderAnnotationWrites({
    owner,
    payload,
    session,
    shareToken,
    annotationsLoading,
}: Options) {
    const { userId, nonce, isLoggedIn } = session;
    const committed = useRef<ReaderLoadOwner | null>(null);
    const operations = useRef(new Map<string, Operation>());
    const [snapshot, setSnapshot] = useState<Snapshot>({
        owner: null,
        pending: [],
        feedback: null,
        error: '',
    });

    useLayoutEffect(() => {
        committed.current = owner;
        const pending = operations.current;
        return () => {
            if (committed.current === owner) committed.current = null;
            for (const [key, operation] of pending) {
                if (operation.owner !== owner) continue;
                operation.controller.abort();
                pending.delete(key);
            }
        };
    }, [owner]);

    const run = useCallback(
        async (
            mutation: Mutation,
            onAccepted: Accepted,
            errorMessage: string,
        ): Promise<boolean> => {
            if (
                !owner ||
                !payload ||
                !isLoggedIn ||
                annotationsLoading ||
                !Number.isSafeInteger(payload.item.id) ||
                payload.item.id <= 0 ||
                !Number.isSafeInteger(payload.version.id) ||
                payload.version.id <= 0 ||
                payload.version.item_id !== payload.item.id ||
                committed.current !== owner ||
                !owner.isCurrent() ||
                !isReaderProgressSessionCurrent(userId, nonce)
            )
                throw retired();

            const { item, version, format } = payload;
            const expectedFormat = mutation.method === 'POST' ? format : mutation.annotation.format;
            const readAnnotation = (
                value: unknown,
                expectedId?: number,
                expectedType?: AnnotationType,
            ): ReaderAnnotation => {
                const row = readReadingAnnotation(value);
                if (
                    row.user_id !== userId ||
                    row.item_id !== item.id ||
                    row.version_id !== version.id ||
                    row.format !== expectedFormat ||
                    (row.item !== undefined && row.item.id !== item.id) ||
                    (expectedId !== undefined && row.id !== expectedId) ||
                    (expectedType !== undefined && row.annotation_type !== expectedType)
                )
                    throw invalid();
                return { ...row, user_id: row.user_id, item_id: row.item_id };
            };
            if (mutation.method !== 'POST') {
                readAnnotation(mutation.annotation);
            }
            const key =
                mutation.method === 'POST'
                    ? `create:${mutation.draft.annotation_type}`
                    : `annotation:${mutation.annotation.id}`;
            if (operations.current.has(key)) throw retired();
            const operation: Operation = { owner, key, controller: new AbortController() };
            const current = () =>
                !operation.controller.signal.aborted &&
                committed.current === owner &&
                owner.isCurrent() &&
                isReaderProgressSessionCurrent(userId, nonce);
            const pendingKeys = () =>
                [...operations.current.values()]
                    .filter((entry) => entry.owner === owner)
                    .map((entry) => entry.key);
            operations.current.set(key, operation);
            setSnapshot({ owner, pending: pendingKeys(), feedback: operation, error: '' });
            try {
                const response = await apiFetch<unknown>({
                    path:
                        mutation.method === 'POST'
                            ? 'reader/annotations'
                            : `reader/annotations/${mutation.annotation.id}`,
                    method: mutation.method,
                    headers: { ...shareTokenHeaders(shareToken), 'X-WP-Nonce': nonce },
                    signal: operation.controller.signal,
                    data: {
                        ...(mutation.method === 'POST'
                            ? {
                                  ...mutation.draft,
                                  item_id: item.id,
                                  version_id: version.id,
                                  format,
                              }
                            : mutation.method === 'PUT'
                              ? mutation.edit
                              : {}),
                        expected_user_id: userId,
                    },
                });
                if (!current()) throw retired();
                let annotation: ReaderAnnotation;
                if (mutation.method === 'DELETE') {
                    if (
                        response === null ||
                        typeof response !== 'object' ||
                        !('deleted' in response) ||
                        response.deleted !== true ||
                        !('annotation' in response)
                    )
                        throw invalid();
                    annotation = readAnnotation(
                        response.annotation,
                        mutation.annotation.id,
                        mutation.annotation.annotation_type,
                    );
                } else {
                    annotation = readAnnotation(
                        response,
                        mutation.method === 'PUT' ? mutation.annotation.id : undefined,
                        mutation.method === 'POST'
                            ? mutation.draft.annotation_type
                            : mutation.annotation.annotation_type,
                    );
                }
                return onAccepted(annotation);
            } catch (error: unknown) {
                if (!current()) throw retired();
                setSnapshot((previous) =>
                    current() && previous.feedback === operation
                        ? { ...previous, error: errorMessage }
                        : previous,
                );
                throw error;
            } finally {
                if (operations.current.get(key) === operation) operations.current.delete(key);
                if (current())
                    setSnapshot((previous) =>
                        current() && previous.owner === owner
                            ? { ...previous, pending: pendingKeys() }
                            : previous,
                    );
            }
        },
        [owner, payload, isLoggedIn, annotationsLoading, userId, nonce, shareToken],
    );

    const create = useCallback(
        (draft: AnnotationDraft, accepted: Accepted, errorMessage: string) =>
            run({ method: 'POST', draft }, accepted, errorMessage),
        [run],
    );
    const update = useCallback(
        (
            annotation: ReaderAnnotation,
            edit: AnnotationEdit,
            accepted: Accepted,
            errorMessage: string,
        ) => run({ method: 'PUT', annotation, edit }, accepted, errorMessage),
        [run],
    );
    const remove = useCallback(
        (annotation: ReaderAnnotation, accepted: Accepted, errorMessage: string) =>
            run({ method: 'DELETE', annotation }, accepted, errorMessage),
        [run],
    );
    const visible = snapshot.owner === owner && owner?.isCurrent();
    const pending = visible ? snapshot.pending : [];
    return {
        create,
        update,
        remove,
        isBookmarking: pending.includes('create:bookmark'),
        isSavingLocationNote: pending.includes('create:note'),
        isSavingSelection: pending.includes('create:highlight'),
        isSavingCitation: pending.includes('create:citation'),
        busyAnnotationIds: pending
            .filter((key) => key.startsWith('annotation:'))
            .map((key) => Number(key.slice('annotation:'.length))),
        error: visible ? snapshot.error : '',
    };
}

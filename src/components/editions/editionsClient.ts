/** The editions that wait to be looked at, and what an editor decides about them. */
import { type EditionRecord, isEditionRecord } from '../../editions/edition';
import type { Rights, RightsDraft } from '../../editions/rights';
import { createFileCommandKey } from '../../utils/readerWithdrawal';
import { createSend, isRecord, type SessionSettings } from '../manage/sources/sourcesTransport';

export interface Edition extends EditionRecord {
    version_id: number;
    item_id: number;
    state: string;
    file: { name: string; format: string; language_code: string; label: string };
    source: { version_id: number; name: string; there: boolean };
}

export interface WaitingRow {
    item: {
        id: number;
        title: string;
        type_label: string;
        status: string;
        parent: { id: number; title: string } | null;
        url: string | null;
        edit_url: string | null;
        content_revision: number;
        rights: Rights | null;
    };
    edition: Edition;
}

export interface Waiting {
    total: number;
    page: number;
    pages: number;
    rows: WaitingRow[];
}

const isEdition = (value: unknown): value is Edition =>
    isRecord(value) &&
    typeof value.version_id === 'number' &&
    typeof value.state === 'string' &&
    isRecord(value.file) &&
    isRecord(value.source) &&
    isEditionRecord(value);

const isWaiting = (value: unknown): value is Waiting =>
    isRecord(value) &&
    typeof value.total === 'number' &&
    typeof value.pages === 'number' &&
    Array.isArray(value.rows) &&
    value.rows.every(
        (row) =>
            isRecord(row) &&
            isRecord(row.item) &&
            typeof row.item.id === 'number' &&
            typeof row.item.title === 'string' &&
            typeof row.item.content_revision === 'number' &&
            isEdition(row.edition),
    );

interface Published {
    edition: Edition;
    content_revision: number;
}
const isPublished = (value: unknown): value is Published =>
    isRecord(value) &&
    typeof value.content_revision === 'number' &&
    isEdition(value.edition) &&
    value.edition.state === 'published';

/** What the file commands answer; the revision is the one the next command has to name. */
interface Changed {
    version_id: number;
    expected_revision: number;
}
const isChanged = (value: unknown): value is Changed =>
    isRecord(value) &&
    typeof value.version_id === 'number' &&
    typeof value.expected_revision === 'number';

export function createEditionsClient(settings: SessionSettings) {
    const send = createSend(settings);
    const file = (command: 'trash' | 'restore', item: number, version: number, revision: number) =>
        send('POST', `items/${item}/files/${command}`, isChanged, {
            version_id: version,
            expected_revision: revision,
            idempotency_key: createFileCommandKey(),
        });
    return {
        waiting: (page: number) => send('GET', `editions?page=${page}`, isWaiting),
        /** The rights are given only where the item has none yet. */
        publish: (item: number, version: number, rights: RightsDraft | null) =>
            send(
                'POST',
                `items/${item}/editions/${version}/publish`,
                isPublished,
                rights ? { rights } : {},
            ),
        discard: (item: number, version: number, revision: number) =>
            file('trash', item, version, revision),
        bringBack: (item: number, version: number, revision: number) =>
            file('restore', item, version, revision),
    };
}
export type EditionsClient = ReturnType<typeof createEditionsClient>;

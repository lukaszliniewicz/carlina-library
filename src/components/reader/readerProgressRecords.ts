import { readReadingProgressRecord, type ReadingProgress } from '../../services/readingRecords';

export interface ReaderProgressContext {
    userId: number;
    itemId: number;
    versionId: number;
}

export interface PendingReaderProgress {
    item_id: number;
    version_id: number;
    format: 'pdf' | 'epub';
    locator: unknown;
    progress_percent: number;
    observed_at: number;
}

export type ReaderProgress = Pick<
    ReadingProgress,
    | 'id'
    | 'item_id'
    | 'version_id'
    | 'format'
    | 'locator'
    | 'progress_percent'
    | 'last_read_at'
    | 'updated_at'
>;

interface SavedReaderProgress extends ReadingProgress {
    user_id: number;
    updated_at_epoch: number | null | undefined;
}

const positiveId = (value: number) => Number.isSafeInteger(value) && value > 0;
export const validReaderProgressContext = (context: ReaderProgressContext) =>
    positiveId(context.userId) && positiveId(context.itemId) && positiveId(context.versionId);

export const readerProgressStorageKey = (context: ReaderProgressContext) =>
    validReaderProgressContext(context)
        ? `free-library-reader-pending:${context.userId}:${context.itemId}:${context.versionId}`
        : '';

const validPercent = (value: unknown): value is number =>
    typeof value === 'number' && Number.isFinite(value) && value >= 0 && value <= 100;

/** Context reads are a single native row or healthy absence, never a list. */
export function readReaderProgressResponse(
    value: unknown,
    context: ReaderProgressContext,
): SavedReaderProgress | null {
    if (!validReaderProgressContext(context)) throw new Error('Invalid reader progress context.');
    if (value === null) return null;
    const row = readReadingProgressRecord(value);
    const userId: unknown = Reflect.get(row, 'user_id');
    const epoch: unknown = Reflect.get(row, 'updated_at_epoch');
    if (
        userId !== context.userId ||
        row.item_id !== context.itemId ||
        row.version_id !== context.versionId ||
        !validPercent(row.progress_percent) ||
        (epoch !== undefined &&
            epoch !== null &&
            (typeof epoch !== 'number' || !Number.isSafeInteger(epoch)))
    )
        throw new Error('Incoherent reader progress response.');
    return { ...row, user_id: userId, updated_at_epoch: epoch };
}

export const isPendingReaderProgress = (
    value: unknown,
    context: ReaderProgressContext,
): value is PendingReaderProgress => {
    if (value === null || typeof value !== 'object' || Array.isArray(value)) return false;
    return (
        Reflect.get(value, 'item_id') === context.itemId &&
        Reflect.get(value, 'version_id') === context.versionId &&
        (Reflect.get(value, 'format') === 'pdf' || Reflect.get(value, 'format') === 'epub') &&
        'locator' in value &&
        validPercent(Reflect.get(value, 'progress_percent')) &&
        typeof Reflect.get(value, 'observed_at') === 'number' &&
        Number.isSafeInteger(Reflect.get(value, 'observed_at'))
    );
};

/** Recovery is optional and scoped to the captured WordPress principal and version. */
export function recoverReaderProgress(
    context: ReaderProgressContext,
    server: SavedReaderProgress | null,
    now = Date.now(),
): ReaderProgress | null {
    const key = readerProgressStorageKey(context);
    if (!key) return server;
    try {
        const value: unknown = JSON.parse(sessionStorage.getItem(key) || 'null');
        if (!isPendingReaderProgress(value, context)) return server;
        const epoch = server?.updated_at_epoch;
        if (
            value.observed_at <= now &&
            now - value.observed_at < 86400000 &&
            (server === null || (typeof epoch === 'number' && value.observed_at > epoch * 1000))
        ) {
            return {
                id: server?.id || 0,
                item_id: value.item_id,
                version_id: value.version_id,
                format: value.format,
                locator: value.locator,
                progress_percent: value.progress_percent,
                updated_at: '',
                last_read_at: '',
            };
        }
    } catch {
        /* A corrupt or unavailable recovery record must not block reading. */
    }
    return server;
}

/** SQL stores percentages to two decimals; all other consumed fields must agree. */
export function checkReaderProgressAcknowledgement(
    value: unknown,
    context: ReaderProgressContext,
    pending: PendingReaderProgress,
): void {
    if (!isPendingReaderProgress(pending, context))
        throw new Error('Invalid pending reader progress.');
    const row = readReaderProgressResponse(value, context);
    if (
        row === null ||
        row.format !== pending.format ||
        Math.abs(row.progress_percent - pending.progress_percent) > 0.005001 ||
        JSON.stringify(row.locator) !== JSON.stringify(pending.locator)
    )
        throw new Error('Unconfirmed reader progress save.');
}

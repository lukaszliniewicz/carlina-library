/**
 * Client view of the per-version "withdrawn from readers" marker. The server
 * owns the state (`Free_Library_Version_Withdrawal`); the editor only reads it
 * and mirrors a committed change into its draft row.
 */
export const READER_WITHDRAWAL_KEY = 'reader_withdrawal_v1';

/** Decode stored version metadata without throwing; anything else is empty. */
export const readVersionMetadata = (metadata: unknown): Record<string, unknown> => {
    let value = metadata;
    if (typeof value === 'string') {
        try {
            value = value.trim() ? JSON.parse(value) : undefined;
        } catch {
            value = undefined;
        }
    }
    return value && typeof value === 'object' && !Array.isArray(value)
        ? (value as Record<string, unknown>)
        : {};
};

/** Any present marker counts, matching the server: a damaged marker still hides the file. */
export const isWithdrawnFromReaders = (version: { source_metadata?: unknown }): boolean =>
    READER_WITHDRAWAL_KEY in readVersionMetadata(version.source_metadata);

/**
 * Mirror a committed withdraw or reinstate into draft metadata, keeping its
 * stored shape (JSON text stays text). Other markers are left as they were.
 */
export const withReaderWithdrawal = (
    metadata: unknown,
    withdrawnAt: string | null,
): Record<string, unknown> | string => {
    const next = { ...readVersionMetadata(metadata) };
    if (withdrawnAt === null) delete next[READER_WITHDRAWAL_KEY];
    else next[READER_WITHDRAWAL_KEY] = { schema_version: 1, withdrawn_at: withdrawnAt };
    return typeof metadata === 'string' ? JSON.stringify(next) : next;
};

/** Printable ASCII, 16 to 128 characters, as the file commands require. */
export const createFileCommandKey = (): string => {
    if (typeof crypto !== 'undefined' && typeof crypto.getRandomValues === 'function') {
        const bytes = crypto.getRandomValues(new Uint8Array(16));
        return `files-${Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('')}`;
    }
    return `files-${Date.now().toString(16)}-${Math.random().toString(16).slice(2).padEnd(16, '0')}`;
};

/** Where a file or the details of an item came from, as the read for editing tells it. */
export interface Origin {
    readonly route: string;
    readonly place: string;
    readonly name: string;
    /** Empty where nobody is known, or the account is gone. */
    readonly by: string;
    readonly at: string;
    readonly foundLater: boolean;
    readonly size: number | null;
    /** The method and the value, as in `sha256:…`. */
    readonly hash: string;
    readonly folder: string;
    /** When Google Drive got the file, as far as it says. */
    readonly inDriveSince: string;
    readonly fields: Readonly<Record<string, string>>;
    readonly lookups: readonly { readonly provider: string; readonly at: string }[];
}

const record = (value: unknown): Record<string, unknown> =>
    value !== null && typeof value === 'object' && !Array.isArray(value)
        ? (value as Record<string, unknown>)
        : {};
const text = (value: unknown): string => (typeof value === 'string' ? value : '');

/** A note beside the form: whatever is missing or unknown in it is left out, and never stops the form. */
export function readOrigin(value: unknown): Origin | null {
    const row = record(value);
    if (!text(row.at)) return null;
    return {
        route: text(row.route),
        place: text(row.place),
        name: text(row.name),
        by: text(record(row.by).name),
        at: text(row.at),
        foundLater: row.found_later === true,
        size: typeof row.size === 'number' && row.size >= 0 ? row.size : null,
        hash: text(row.content_hash),
        folder: text(row.folder),
        inDriveSince: text(record(row.drive).created),
        fields: Object.fromEntries(
            Object.entries(record(row.fields)).filter(
                (entry): entry is [string, string] => typeof entry[1] === 'string',
            ),
        ),
        lookups: (Array.isArray(row.lookups) ? row.lookups : [])
            .map(record)
            .map((lookup) => ({ provider: text(lookup.provider), at: text(lookup.at) }))
            .filter((lookup) => lookup.provider !== ''),
    };
}

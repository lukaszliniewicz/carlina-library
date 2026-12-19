/** Shared navigation values preserve opaque locators between coordinator and views. */
export interface ReaderLocationState {
    format: 'pdf' | 'epub';
    locator: unknown;
    progress_percent: number;
    label: string;
    detailLabel?: string;
    key: string;
    observed_at: number;
    /** Set when the engine emitted this after the member's own turn or jump. */
    user_initiated?: boolean;
    /** EPUB documents in reading order, for naming the chapter of an unlisted file. */
    spine?: readonly string[];
}

export interface ReaderContentEntry {
    id: string;
    label: string;
    byline?: string;
    locationLabel?: string;
    locator: unknown;
    children: ReaderContentEntry[];
}

export interface ReaderJumpRequest {
    id: number;
    locator: unknown;
    /** The saved item this jump opens, which a view may mark briefly on arrival. */
    annotationId?: number;
}

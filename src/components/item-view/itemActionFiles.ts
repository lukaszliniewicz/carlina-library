import { isRecord as record } from '../../utils/records';
import { readRootDownloads } from './rootDownloads';
import { isInFiles } from './itemFileLinks';
import { readItemPlayback } from './itemPlayback';
import type { MadeByMachine } from '../../editions/edition';
import type { ReadableLibraryFormat } from '../../utils/libraryFiles';

interface ActionCopy {
    readonly id: number;
    readonly variant_label: string;
    readonly language_code: string;
    readonly language_label: string;
    readonly is_primary: boolean;
    /** Set for a copy that a program made of another file. */
    readonly machine: MadeByMachine | null;
}
export interface ActionReadingCopy extends ActionCopy {
    readonly format: ReadableLibraryFormat;
}
/** A recording that opens in the Library's player. */
export interface ActionRecording extends ActionCopy {
    readonly format: string;
    /** How long it is; 0 where nobody measured it. */
    readonly seconds: number;
}
type Download = ReturnType<typeof readRootDownloads>['groups'][number]['rows'][number];
export interface ActionDownload extends Download {
    readonly groupLanguage: string;
}
interface ActionFiles {
    readonly isRecommendation: boolean;
    readonly downloads: readonly ActionDownload[];
    readonly readable: readonly ActionReadingCopy[];
    readonly listenable: readonly ActionRecording[];
    readonly watchable: boolean;
    readonly unavailable: boolean;
}
const invalid = (): never => {
    throw new Error('Invalid item action projection.');
};
const course = (item: Record<string, unknown>): boolean => {
    if (
        item.type_slug !== undefined &&
        item.type_slug !== null &&
        typeof item.type_slug !== 'string'
    )
        return invalid();
    let result = item.type_slug === 'course';
    if (
        item.terms === undefined ||
        item.terms === null ||
        (Array.isArray(item.terms) && item.terms.length === 0)
    )
        return result;
    if (!record(item.terms)) return invalid();
    if (item.terms.type === undefined) return result;
    if (!Array.isArray(item.terms.type)) return invalid();
    for (const type of item.terms.type) {
        if (!record(type) || typeof type.slug !== 'string') return invalid();
        result ||= type.slug === 'course';
    }
    return result;
};

/** Current file presentation only; callers retain the exact response access verdict. */
export function readItemActionFiles(value: unknown, variants: boolean): ActionFiles {
    const empty = {
        isRecommendation: false,
        downloads: [],
        readable: [],
        listenable: [],
        watchable: false,
        unavailable: false,
    } as const;
    try {
        if (!record(value)) return invalid();
        const isRecommendation =
            value.is_recommendation === true ||
            value.is_recommendation === 1 ||
            value.is_recommendation === '1' ||
            value.is_recommendation === 'true';
        if (isRecommendation) return { ...empty, isRecommendation };
        const isCourse = course(value);
        const root = readRootDownloads(value);
        const playback = isCourse ? null : readItemPlayback(value, variants);
        const downloads: ActionDownload[] = [];
        const readable: ActionReadingCopy[] = [];
        const listenable: ActionRecording[] = [];
        for (const group of root.groups) {
            for (const file of group.rows) {
                // A recording of several files is heard, not fetched: there is no one file to give.
                if (!isInFiles(file)) downloads.push({ ...file, groupLanguage: group.language });
                const copy: ActionCopy = {
                    id: file.id,
                    variant_label: file.variant,
                    language_code: file.languageCode,
                    language_label: file.languageLabel,
                    is_primary: file.isPrimary,
                    machine: file.machine,
                };
                if (file.readerFormat) readable.push({ ...copy, format: file.readerFormat });
                if (file.listenable)
                    listenable.push({
                        ...copy,
                        format: file.format,
                        seconds: file.recording?.seconds ?? 0,
                    });
            }
        }
        return {
            isRecommendation,
            downloads,
            readable,
            listenable,
            watchable: (playback?.recordings.length ?? 0) > 0,
            unavailable: root.unavailable || (playback?.unavailable ?? false),
        };
    } catch {
        return { ...empty, unavailable: true };
    }
}

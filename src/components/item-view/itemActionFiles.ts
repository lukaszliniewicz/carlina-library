import { isRecord as record } from '../../utils/records';
import { readRootDownloads } from './rootDownloads';
import { readItemPlayback } from './itemPlayback';
import type { MadeByMachine } from '../../editions/edition';

export interface ActionReadingCopy {
    readonly id: number;
    readonly format: 'PDF' | 'EPUB';
    readonly variant_label: string;
    readonly language_code: string;
    readonly language_label: string;
    readonly is_primary: boolean;
    /** Set for a copy that a program made of another file. */
    readonly machine: MadeByMachine | null;
}
type Download = ReturnType<typeof readRootDownloads>['groups'][number]['rows'][number];
export interface ActionDownload extends Download {
    readonly groupLanguage: string;
}
interface ActionFiles {
    readonly isRecommendation: boolean;
    readonly downloads: readonly ActionDownload[];
    readonly readable: readonly ActionReadingCopy[];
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
        for (const group of root.groups) {
            for (const file of group.rows) {
                downloads.push({ ...file, groupLanguage: group.language });
                if (file.readerFormat)
                    readable.push({
                        id: file.id,
                        format: file.readerFormat,
                        variant_label: file.variant,
                        language_code: file.languageCode,
                        language_label: file.languageLabel,
                        is_primary: file.isPrimary,
                        machine: file.machine,
                    });
            }
        }
        return {
            isRecommendation,
            downloads,
            readable,
            watchable: (playback?.recordings.length ?? 0) > 0,
            unavailable: root.unavailable || (playback?.unavailable ?? false),
        };
    } catch {
        return { ...empty, unavailable: true };
    }
}

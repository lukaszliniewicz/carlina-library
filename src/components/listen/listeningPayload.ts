import { isRecord } from '../../utils/records';
import {
    isAssetUrl,
    isItem,
    isVersionOption,
    ReaderPayloadError,
    type ReaderItem,
    type ReaderVersionOption,
} from '../reader/readerPayload';
import { readChapters, type Chapter } from './chapters';
import { readParts, type Part } from './parts';

export interface RecordingOption {
    id: number;
    language_code: string;
    variant_label: string;
    original_filename: string;
}

export interface ListeningPayload {
    asset_url: string;
    item: ReaderItem;
    version: RecordingOption & {
        /** Made by machine and not published yet; only sent to those who may edit the item. */
        waiting: boolean;
        /** Set for a file that a program made; read with readMadeByMachine(). */
        edition: unknown;
    };
    /** Seconds, or null when only the browser can tell. */
    duration: number | null;
    chapters: readonly Chapter[];
    /** The files of a recording that has several; empty for one file. */
    parts: readonly Part[];
    cover: { url: string; srcset: string } | null;
    /** The same work to read. */
    texts: readonly ReaderVersionOption[];
    /** Every recording this person may open, this one included. */
    recordings: readonly RecordingOption[];
}

const isId = (value: unknown): value is number =>
    typeof value === 'number' && Number.isSafeInteger(value) && value > 0;
const text = (value: unknown): string => (typeof value === 'string' ? value : '');

const readRecording = (value: unknown): RecordingOption | null =>
    isRecord(value) && isId(value.id)
        ? {
              id: value.id,
              language_code: text(value.language_code),
              variant_label: text(value.variant_label),
              original_filename: text(value.original_filename),
          }
        : null;

/** What cannot be read is left out: a recording that is not offered harms nobody. */
export const readRecordings = (value: unknown): RecordingOption[] =>
    Array.isArray(value)
        ? value.flatMap((row) => {
              const recording = readRecording(row);
              return recording ? [recording] : [];
          })
        : [];

/** Admits what the player needs of the reader's answer for a recording. */
export function readListeningPayload(value: unknown, versionId: number): ListeningPayload {
    const version = isRecord(value) ? readRecording(value.version) : null;
    if (
        !isRecord(value) ||
        value.format !== 'audio' ||
        !isRecord(value.audio) ||
        !isAssetUrl(value.asset_url) ||
        !isItem(value.item) ||
        !isRecord(value.version) ||
        version?.id !== versionId ||
        value.version.item_id !== value.item.id
    )
        throw new ReaderPayloadError('Invalid reader response.');
    const { duration, chapters, parts, cover } = value.audio;
    const { item } = value;
    return {
        asset_url: value.asset_url,
        item,
        version: {
            ...version,
            waiting: value.version.readiness_status === 'waiting',
            edition: value.version.edition,
        },
        duration:
            typeof duration === 'number' && Number.isFinite(duration) && duration > 0
                ? duration
                : null,
        chapters: readChapters(chapters),
        parts: readParts(parts),
        cover:
            isRecord(cover) && isAssetUrl(cover.url)
                ? { url: cover.url, srcset: text(cover.srcset) }
                : null,
        texts: Array.isArray(value.available_versions)
            ? value.available_versions.filter(
                  (row: unknown): row is ReaderVersionOption =>
                      isVersionOption(row) && row.item_id === item.id,
              )
            : [],
        recordings: readRecordings(value.recordings),
    };
}

import { __, sprintf } from '@wordpress/i18n';
import type { ReaderToastMessage } from '../ui/ReaderToast';
import { readerChapterFor } from './readerPlace';
import type { ReaderContentEntry, ReaderLocationState } from './readerNavigationTypes';

/** Where a reading app has got to, when that is later than the Library's own place (ADR-0193). */
export interface ReaderAppPlace {
    kind: 'page' | 'chapter';
    /** Page, or document in the EPUB's reading order, counted from 1. */
    number: number;
    percentage: number;
    device: string;
}

const isRecord = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

/**
 * Take the app's place out of a progress answer. What is left is the saved row, or null
 * where the Library has saved nothing itself. A place that makes no sense is no place.
 */
export function splitAppPlace(value: unknown): { saved: unknown; appPlace: ReaderAppPlace | null } {
    if (!isRecord(value) || !('app_position' in value)) return { saved: value, appPlace: null };
    const { app_position: sent, ...row } = value;
    const saved = Object.keys(row).length ? row : null;
    if (!isRecord(sent) || (sent.kind !== 'page' && sent.kind !== 'chapter'))
        return { saved, appPlace: null };
    const number = sent[sent.kind];
    if (
        typeof number !== 'number' ||
        !Number.isSafeInteger(number) ||
        number < 1 ||
        typeof sent.percentage !== 'number' ||
        typeof sent.device !== 'string'
    )
        return { saved, appPlace: null };
    return {
        saved,
        appPlace: {
            kind: sent.kind,
            number,
            percentage: sent.percentage,
            device: sent.device.trim(),
        },
    };
}

/** The offer to go to the app's place, once the open book can say where that is. */
export function appPlaceOffer(
    place: ReaderAppPlace | null,
    location: ReaderLocationState | null,
    contents: readonly ReaderContentEntry[],
    /** Whether somebody has turned a page since the book was opened. */
    readOn: boolean,
    go: (locator: unknown) => void,
): ReaderToastMessage | null {
    if (!place || !location) return null;
    const device = place.device || __('another device', 'free-library');
    let locator: unknown;
    let message: string;
    if (place.kind === 'page' && location.format === 'pdf') {
        locator = { format: 'pdf', page: place.number };
        message = sprintf(
            /* translators: 1: name of a device or app, such as "Kobo". 2: page number. */
            __('On %1$s you stopped at page %2$s.', 'free-library'),
            device,
            String(place.number),
        );
    } else if (place.kind === 'chapter' && location.format === 'epub') {
        const href = location.spine?.[place.number - 1];
        if (!href) return null;
        locator = { format: 'epub', href };
        const chapter = readerChapterFor('epub', locator, contents, location.spine);
        message = chapter
            ? sprintf(
                  /* translators: 1: name of a device or app, such as "Kobo". 2: chapter title. */
                  __('On %1$s you stopped in “%2$s”.', 'free-library'),
                  device,
                  chapter,
              )
            : sprintf(
                  /* translators: 1: name of a device or app, such as "Kobo". 2: percentage, such as "43%". */
                  __('On %1$s you stopped in another chapter, at %2$s.', 'free-library'),
                  device,
                  `${Math.round(place.percentage * 100)}%`,
              );
    } else return null;
    return {
        id: -1,
        message,
        // Once somebody reads on from here, it goes away like any other message.
        stays: !readOn,
        actions: [{ label: __('Go there', 'free-library'), onClick: () => go(locator) }],
    };
}

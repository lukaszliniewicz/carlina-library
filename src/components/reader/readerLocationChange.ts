import type { ReaderLocationState } from './readerNavigationTypes';

/**
 * Whether a location update is an actual move between places. Same-key updates
 * such as PDF printed page labels arriving after the page is shown are not
 * navigation and must not dismiss an open annotation popover.
 */
export const isReaderLocationMove = (
    previous: Pick<ReaderLocationState, 'key'> | null,
    next: Pick<ReaderLocationState, 'key'>,
): boolean => previous !== null && previous.key !== next.key;

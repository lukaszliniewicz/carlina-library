import { expect, test } from '@jest/globals';
import { isReaderLocationMove } from '../readerLocationChange';

const pdfLocation = (page: number, pageLabel?: string) => ({
    key: `pdf:${page}`,
    locator: {
        format: 'pdf' as const,
        page,
        page_count: 30,
        ...(pageLabel ? { page_label: pageLabel } : {}),
    },
});

test('a same-page printed label update is not a reader location move', () => {
    const initial = pdfLocation(12);
    const labelArrived = pdfLocation(12, 'x');
    expect(isReaderLocationMove(null, initial)).toBe(false);
    expect(isReaderLocationMove(initial, labelArrived)).toBe(false);
    // An actual page turn still counts and closes annotation layers.
    expect(isReaderLocationMove(labelArrived, pdfLocation(13, 'xi'))).toBe(true);
});

import { describe, expect, test } from '@jest/globals';
import { resolveReaderControlsMode } from '../readerControlsMode';

describe('reader controls mode', () => {
    test.each([
        [false, true, 'docked'],
        [false, false, 'docked'],
        [true, true, 'overlay'],
        [true, false, 'manual'],
    ] as const)('overlay=%s, autoHide=%s resolves to %s', (overlay, autoHide, mode) => {
        expect(resolveReaderControlsMode(overlay, autoHide)).toBe(mode);
    });
});

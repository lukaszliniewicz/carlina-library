import { expect, test } from '@jest/globals';
import { readerSidebarStartsOpen } from '../readerSidebarSizing';

test.each([
    [390, false],
    [820, false],
    [999, false],
    [1000, true],
    [1180, true],
    [1440, true],
])('a %d px window starts with the sidebar open: %s', (width, open) => {
    expect(readerSidebarStartsOpen(width)).toBe(open);
});

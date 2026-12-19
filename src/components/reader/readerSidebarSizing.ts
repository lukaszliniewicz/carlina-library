export const READER_SIDEBAR_DEFAULT_WIDTH = 320;
export const READER_SIDEBAR_MIN_WIDTH = 260;
export const READER_SIDEBAR_MAX_WIDTH = 560;

export const clampReaderSidebarWidth = (value: number) =>
    Math.min(READER_SIDEBAR_MAX_WIDTH, Math.max(READER_SIDEBAR_MIN_WIDTH, value));

// Narrower windows open the reader with the docked sidebar collapsed, so the
// page keeps its width and the left tap zone stays on the page.
const READER_SIDEBAR_OPEN_MIN_WINDOW_WIDTH = 1000;

export const readerSidebarStartsOpen = (windowWidth: number) =>
    windowWidth >= READER_SIDEBAR_OPEN_MIN_WINDOW_WIDTH;

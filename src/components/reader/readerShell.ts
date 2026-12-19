/**
 * The marks the reader puts on the page while it has the screen. The server
 * sets the same two on a reader address, so the page is laid out for the
 * reader from its first paint.
 */
export const READER_BODY_CLASS = 'free-library-reader-active';
export const READER_HOST_CLASS = 'free-library-reader-host';
export const READER_HOST_ID = 'free-library-app-root';
/**
 * The style element the reader adds when it first runs. The served page's
 * guard script (free_library_reader_shell_guard_script) reads its presence as
 * "the reader has run and owns the marks", so the id is shared with PHP.
 */
export const READER_SHELL_STYLE_ID = 'free-library-reader-shell-styles';

/**
 * Give the page back to the site when the reader will not start. A reader
 * address arrives already marked, and only a running reader clears the marks.
 */
export const releaseReaderShell = (): void => {
    if (typeof document === 'undefined') return;
    document.body.classList.remove(READER_BODY_CLASS);
    document.getElementById(READER_HOST_ID)?.classList.remove(READER_HOST_CLASS);
};

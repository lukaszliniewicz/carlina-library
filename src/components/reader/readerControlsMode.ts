/**
 * How the reader's bars relate to the page while an overlay candidate (full
 * screen, or a phone with "Hide controls while I read") is active.
 *
 * - `overlay`: on phones the bars float over the page and hide after a delay.
 * - `manual`: on wider screens and on E-ink there is no timer. The bars sit in
 *   the layout, so full screen is the same reader with more room, and leave it
 *   altogether when the middle of the page is clicked, until the next click there.
 * - `docked`: no overlay candidate; the bars are part of the layout, always.
 */
export type ReaderControlsMode = 'docked' | 'overlay' | 'manual';

export const resolveReaderControlsMode = (
    overlay: boolean,
    autoHideReaderControls: boolean,
): ReaderControlsMode => {
    if (!overlay) return 'docked';
    return autoHideReaderControls ? 'overlay' : 'manual';
};

/**
 * Whether a key brings hidden bars back. Floating ones come with any key but a page turn.
 * Those in the layout would move the page, so only somebody on the way to them gets them.
 */
export const keyShowsReaderBars = (key: string, floating: boolean): boolean =>
    floating ? key !== 'ArrowLeft' && key !== 'ArrowRight' : key === 'Tab';

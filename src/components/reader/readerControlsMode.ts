/**
 * How the reader's bars relate to the page while an overlay candidate (full
 * screen, or a phone with "Hide controls while I read") is active.
 *
 * - `overlay`: the bars float over the page and auto-hide after a delay, as
 *   they always have when hiding is on.
 * - `manual`: hiding is off (E-ink), so there is no timer: the bars sit in
 *   the layout when shown and leave it altogether when hidden, until the
 *   next centre tap brings them back.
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

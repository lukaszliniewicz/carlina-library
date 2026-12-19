type Box = Pick<DOMRect, 'left' | 'top' | 'right' | 'bottom'>;

/** default: top right on wide screens, above the bottom on narrow ones. alternate: top left, or top. */
export type SearchPanelPlacement = 'default' | 'alternate';

// The panel's offsets in BookSearch: top-14, and above the phone's bottom bar.
const PANEL_TOP = 56;
const PANEL_BOTTOM = 116;

const overlaps = (a: Box, b: Box) =>
    a.left < b.right && b.left < a.right && a.top < b.bottom && b.top < a.bottom;

/** Where the panel would sit in its other place, at its present size. */
export const otherSearchPanelBox = (
    panel: Box,
    placement: SearchPanelPlacement,
    wide: boolean,
    viewport: { width: number; height: number },
): Box => {
    if (wide)
        return {
            left: viewport.width - panel.right,
            right: viewport.width - panel.left,
            top: panel.top,
            bottom: panel.bottom,
        };
    const height = panel.bottom - panel.top;
    const top = placement === 'default' ? PANEL_TOP : viewport.height - PANEL_BOTTOM - height;
    return { left: panel.left, right: panel.right, top, bottom: top + height };
};

/**
 * Keep the active match out from under the floating results panel. The panel
 * stays while the match is clear of it, moves to its other place when that is
 * clear, and otherwise folds its results list away to shrink.
 */
export const placeSearchPanel = (match: Box | null, panel: Box, other: Box) => {
    if (!match || !overlaps(match, panel)) return 'stay';
    return overlaps(match, other) ? 'fold' : 'move';
};

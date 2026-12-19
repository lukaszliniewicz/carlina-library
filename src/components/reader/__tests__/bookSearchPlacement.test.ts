import { expect, test } from '@jest/globals';
import { otherSearchPanelBox, placeSearchPanel } from '../bookSearchPlacement';

const box = (left: number, top: number, width: number, height: number) => ({
    left,
    top,
    right: left + width,
    bottom: top + height,
});
const wide = { width: 1440, height: 900 };
const phone = { width: 390, height: 844 };

test('on a wide screen the other place mirrors the panel to the left', () => {
    expect(otherSearchPanelBox(box(1048, 56, 384, 400), 'default', true, wide)).toEqual(
        box(8, 56, 384, 400),
    );
});

test('on a narrow screen the other place is the top, or back above the bottom bar', () => {
    expect(otherSearchPanelBox(box(8, 618, 374, 110), 'default', false, phone)).toEqual(
        box(8, 56, 374, 110),
    );
    expect(otherSearchPanelBox(box(8, 56, 374, 110), 'alternate', false, phone)).toEqual(
        box(8, 618, 374, 110),
    );
});

test('the panel stays, moves or folds so the current match is not under it', () => {
    const panel = box(1048, 56, 384, 400);
    const other = box(8, 56, 384, 400);
    expect(placeSearchPanel(null, panel, other)).toBe('stay');
    expect(placeSearchPanel(box(600, 200, 80, 18), panel, other)).toBe('stay');
    expect(placeSearchPanel(box(1100, 200, 80, 18), panel, other)).toBe('move');
    // A narrow window where both places cover the match: fold the list away.
    const narrowPanel = box(316, 56, 384, 400);
    expect(placeSearchPanel(box(330, 200, 40, 18), narrowPanel, box(8, 56, 384, 400))).toBe('fold');
});

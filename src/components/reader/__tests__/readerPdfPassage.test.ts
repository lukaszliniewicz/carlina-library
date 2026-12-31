import { expect, test } from '@jest/globals';
import { toPdfHighlightRects } from '../readerPdfPassage';

const page = () => {
    const element = document.createElement('div');
    element.setAttribute('data-page-number', '4');
    element.getBoundingClientRect = () => new DOMRect(100, 50, 200, 1000);
    return element;
};
const line = (top: number, height = 1) => new DOMRect(110, 50 + top, 100, height);

test('areas are shares of their page, and what lies beyond it is cut off', () => {
    expect(toPdfHighlightRects([line(100, 20), new DOMRect(0, 0, 50, 20)], [page()])).toEqual([
        { page: 4, x: 0.05, y: 0.1, width: 0.5, height: 0.02 },
    ]);
    expect(toPdfHighlightRects([new DOMRect(250, 1040, 100, 100)], [page()])).toEqual([
        { page: 4, x: 0.75, y: 0.99, width: 0.25, height: 0.01 },
    ]);
});

test('every line that was lit under a box is painted, also when there are many or one is the whole page', () => {
    const many = Array.from({ length: 600 }, (_, index) => line(index * 1.6, 1));
    expect(toPdfHighlightRects(many, [page()])).toHaveLength(80);
    expect(toPdfHighlightRects(many, [page()], true)).toHaveLength(600);
    const whole = [new DOMRect(105, 60, 190, 900)];
    // From a selection this is a mistake of the browser.
    expect(toPdfHighlightRects(whole, [page()])).toEqual([]);
    expect(toPdfHighlightRects(whole, [page()], true)).toHaveLength(1);
});

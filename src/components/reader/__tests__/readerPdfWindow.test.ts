import { expect, jest, test } from '@jest/globals';
import { createPdfScrollWindow, getPdfPageProgress, getPdfVisiblePages } from '../readerPdfWindow';

const windowFor = (pageCount: number, currentPage = 1, scrolling = true) => {
    const height = jest.fn<() => number>(() => 84);
    return {
        height,
        model: createPdfScrollWindow({
            pageCount,
            currentPage,
            scrolling,
            viewportHeight: 100,
            getPageHeight: height,
        }),
    };
};

test.each([0, 1, 80])('nonvirtual %p-page documents do not calculate row heights', (pageCount) => {
    const { model, height } = windowFor(pageCount);
    expect(height).not.toHaveBeenCalled();
    expect(model.virtualScroll).toBe(false);
    expect(model.windowStart).toBe(1);
    expect(model.windowEnd).toBe(pageCount);
    expect(model.beforeSpacerHeight).toBe(0);
    expect(model.afterSpacerHeight).toBe(0);
    expect(model.pageAtOffset(9999)).toBe(Math.min(pageCount, 1));
});

test('paged large documents retain the full window without calculating scroll rows', () => {
    const { model, height } = windowFor(600, 300, false);
    expect(height).not.toHaveBeenCalled();
    expect(model.virtualScroll).toBe(false);
    expect(model.windowStart).toBe(1);
    expect(model.windowEnd).toBe(600);
});

test('virtual boundaries, overscan and spacers retain their exact pixel arithmetic', () => {
    const { model, height } = windowFor(100, 50);
    expect(height).toHaveBeenCalledTimes(100);
    expect(model.virtualScroll).toBe(true);
    expect(model.windowStart).toBe(48);
    expect(model.windowEnd).toBe(53);
    expect(model.beforeSpacerHeight).toBe(4684);
    expect(model.afterSpacerHeight).toBe(4684);
    expect(model.pageAtOffset(-1)).toBe(1);
    expect(model.pageAtOffset(99)).toBe(1);
    expect(model.pageAtOffset(100)).toBe(2);
    expect(model.pageAtOffset(9999)).toBe(100);
    expect(model.pageAtOffset(10000)).toBe(100);
    expect(model.pageAtOffset(NaN)).toBe(1);
});

test('row heights retain rounding, the one-pixel minimum and the fixed gap', () => {
    const model = createPdfScrollWindow({
        pageCount: 81,
        currentPage: 1,
        scrolling: true,
        viewportHeight: 100,
        getPageHeight: (page) => (page === 1 ? 0.1 : page === 2 ? 10.6 : 84),
    });
    expect(model.virtualScroll).toBe(true);
    expect(model.pageAtOffset(16)).toBe(1);
    expect(model.pageAtOffset(17)).toBe(2);
    expect(model.pageAtOffset(43)).toBe(2);
    expect(model.pageAtOffset(44)).toBe(3);
});

test.each([0, 83, 1.5, NaN])(
    'an unresolved current page %p keeps the first-page window',
    (page) => {
        const { model } = windowFor(81, page);
        expect(model.windowStart).toBe(1);
        expect(model.windowEnd).toBe(1);
        expect(model.beforeSpacerHeight).toBe(0);
        expect(model.afterSpacerHeight).toBe(7984);
    },
);

test('the one-past-end offset sentinel retains an end-of-book window', () => {
    const { model } = windowFor(81, 82);
    expect(model.windowStart).toBe(80);
    expect(model.windowEnd).toBe(81);
    expect(model.beforeSpacerHeight).toBe(7884);
    expect(model.afterSpacerHeight).toBe(0);
});

test('the final virtual page retains no trailing spacer', () => {
    const { model } = windowFor(600, 600);
    expect(model.windowEnd).toBe(600);
    expect(model.afterSpacerHeight).toBe(0);
});

test.each<[number, number, number]>([
    [0, 1, 0],
    [100, 50, 50],
    [100, 51, 51],
    [100, 100, 100],
    [100, 101, 100],
])('progress for %p pages with page %p last in view is %p', (count, page, expected) => {
    expect(getPdfPageProgress(count, page)).toBe(expected);
});

test.each<[number, number, number[]]>([
    [1, 9, [1]],
    [2, 9, [2, 3]],
    [3, 9, [2, 3]],
    [4, 9, [4, 5]],
    [9, 9, [8, 9]],
    [8, 8, [8]],
    [2, 2, [2]],
])('spread pairing as in a printed book: page %p of %p shows %p', (page, count, expected) => {
    expect(getPdfVisiblePages(page, count, 'spread')).toEqual(expected);
});

test('a jump keeps the book pairing and single pages stay single', () => {
    // A search hit on page 3 shows 2-3, never 3-4; turning on keeps the pairs.
    const afterJump = getPdfVisiblePages(3, 30, 'spread');
    const [first = 0, last = 0] = afterJump;
    expect(afterJump).toEqual([2, 3]);
    expect(getPdfVisiblePages(last + 1, 30, 'spread')).toEqual([4, 5]);
    expect(getPdfVisiblePages(first - 1, 30, 'spread')).toEqual([1]);
    expect(getPdfVisiblePages(3, 30, 'single')).toEqual([3]);
});

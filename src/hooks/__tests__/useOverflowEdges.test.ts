import { afterEach, expect, test } from '@jest/globals';
import { readOverflowEdges } from '../useOverflowEdges';

const track = (scrollWidth: number, clientWidth: number, scrollLeft: number, dir = 'ltr') => {
    const element = document.createElement('nav');
    element.style.direction = dir;
    document.body.appendChild(element);
    Object.defineProperty(element, 'scrollWidth', { value: scrollWidth });
    Object.defineProperty(element, 'clientWidth', { value: clientWidth });
    Object.defineProperty(element, 'scrollLeft', { value: scrollLeft });
    return element;
};

afterEach(() => {
    document.body.innerHTML = '';
});

test('a row that fits has no faded edge', () => {
    expect(readOverflowEdges(track(390, 390, 0))).toBe('none');
});

test('a clipped left-to-right row fades the side with more tabs', () => {
    expect(readOverflowEdges(track(700, 390, 0))).toBe('right');
    expect(readOverflowEdges(track(700, 390, 150))).toBe('both');
    expect(readOverflowEdges(track(700, 390, 310))).toBe('left');
});

test('a right-to-left row counts its negative scroll position from the start', () => {
    expect(readOverflowEdges(track(700, 390, 0, 'rtl'))).toBe('left');
    expect(readOverflowEdges(track(700, 390, -150, 'rtl'))).toBe('both');
    expect(readOverflowEdges(track(700, 390, -310, 'rtl'))).toBe('right');
});

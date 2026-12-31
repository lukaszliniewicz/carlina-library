import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { createMarkerGlass, type MarkerPage, type MarkerSource } from '../readerMarkerGlass';

/** Two lines of two words. */
const page: MarkerPage = {
    lines: [
        { left: 0, right: 200, top: 0, bottom: 20 },
        { left: 0, right: 200, top: 30, bottom: 50 },
    ],
    words: [
        { left: 0, right: 90, line: 0, sentence: 0 },
        { left: 110, right: 200, line: 0, sentence: 1, rest: [{ left: 0, right: 20, line: 1 }] },
        { left: 30, right: 90, line: 1, sentence: 1 },
        { left: 110, right: 200, line: 1, sentence: 2 },
    ],
    select: () => null,
};

let glass: HTMLElement;
let made: ReturnType<typeof createMarkerGlass>;
let settle: () => void;
let time = 0;
const source = {
    read: jest.fn<MarkerSource['read']>(),
    mark: jest.fn<MarkerSource['mark']>(),
    miss: jest.fn<MarkerSource['miss']>(),
    tap: jest.fn<MarkerSource['tap']>(),
};
const pointer = (
    type: string,
    x: number,
    y: number,
    { id = 1, pointerType = 'touch', after = 10 } = {},
) => {
    time += after;
    const event = new MouseEvent(type, { clientX: x, clientY: y, bubbles: true, cancelable: true });
    Object.defineProperties(event, {
        pointerId: { value: id },
        pointerType: { value: pointerType },
        timeStamp: { value: time },
    });
    glass.dispatchEvent(event);
    return event;
};
const drag = () => {
    pointer('pointerdown', 10, 5);
    pointer('pointermove', 60, 12);
};
const lights = () => glass.querySelectorAll('[data-reader-marker-light] > i').length;

beforeEach(() => {
    jest.clearAllMocks();
    source.read.mockReturnValue(page);
    source.mark.mockImplementation(
        () =>
            new Promise<void>((resolve) => {
                settle = resolve;
            }),
    );
    glass = document.createElement('div');
    document.body.append(glass);
    made = createMarkerGlass(glass, source);
});
afterEach(() => {
    made.detach();
    glass.remove();
});

test('a drag hands on the words, and their light stays until they are saved', async () => {
    drag();
    pointer('pointerup', 60, 12);
    expect(source.mark).toHaveBeenCalledWith([0], page);
    expect(lights()).toBe(1);
    expect(source.tap).not.toHaveBeenCalled();
    settle();
    await Promise.resolve();
    await Promise.resolve();
    expect(lights()).toBe(0);
});

test('a divided word is lit in both its halves', () => {
    pointer('pointerdown', 120, 5);
    pointer('pointermove', 190, 12);
    pointer('pointerup', 190, 12);
    expect(source.mark).toHaveBeenCalledWith([1], page);
    expect(lights()).toBe(2);
});

test('the page is read when a drag begins, not at every touch', () => {
    pointer('pointerdown', 10, 5);
    pointer('pointermove', 13, 6);
    expect(source.read).not.toHaveBeenCalled();
    pointer('pointermove', 40, 6);
    pointer('pointermove', 60, 6);
    expect(source.read).toHaveBeenCalledTimes(1);
});

test('a tap goes on with the click that follows it, once', () => {
    pointer('pointerdown', 50, 40);
    pointer('pointerup', 51, 40);
    expect(source.tap).not.toHaveBeenCalled();
    pointer('click', 51, 40);
    pointer('click', 51, 40);
    expect(source.tap).toHaveBeenCalledTimes(1);
    expect(source.tap).toHaveBeenCalledWith(
        expect.objectContaining({ x: 51, y: 40, pointerType: 'touch', ctrlKey: false }),
    );
});

test('neither a long press nor the end of a drag is a tap', () => {
    pointer('pointerdown', 50, 40);
    pointer('pointerup', 50, 40, { after: 700 });
    pointer('click', 50, 40);
    drag();
    pointer('pointerup', 60, 12);
    pointer('click', 60, 12);
    expect(source.tap).not.toHaveBeenCalled();
});

test('a second finger ends the box, and nothing is drawn until both are gone', () => {
    drag();
    pointer('pointerdown', 150, 100, { id: 2 });
    pointer('pointermove', 90, 40);
    pointer('pointerup', 90, 40);
    pointer('pointerup', 150, 100, { id: 2 });
    pointer('click', 150, 100);
    expect(source.mark).not.toHaveBeenCalled();
    expect(source.tap).not.toHaveBeenCalled();
    drag();
    pointer('pointerup', 60, 12);
    expect(source.mark).toHaveBeenCalledTimes(1);
});

test('nothing is saved when the browser takes the gesture away, or the page moves', () => {
    drag();
    pointer('pointercancel', 60, 12);
    drag();
    made.drop();
    pointer('pointerup', 60, 12);
    expect(source.mark).not.toHaveBeenCalled();
    expect(lights()).toBe(0);
});

test('a drag with one finger is claimed from the browser, and nothing else is', () => {
    const moved = (fingers: number) => {
        const event = new Event('touchmove', { cancelable: true });
        Object.defineProperty(event, 'touches', { value: { length: fingers } });
        glass.dispatchEvent(event);
        return event.defaultPrevented;
    };
    expect(moved(1)).toBe(false);
    drag();
    expect(moved(1)).toBe(true);
    expect(moved(2)).toBe(false);
});

test('it says why nothing was marked', () => {
    source.read.mockReturnValueOnce('loading').mockReturnValueOnce('no-text');
    for (let turn = 0; turn < 2; turn++) {
        drag();
        pointer('pointerup', 60, 12);
    }
    pointer('pointerdown', 10, 300);
    pointer('pointermove', 60, 400);
    pointer('pointerup', 60, 400);
    expect(source.miss.mock.calls.map(([why]) => why)).toEqual(['loading', 'no-text', 'beside']);
    expect(source.miss.mock.calls[2]?.[1]).toEqual({ x: 10, y: 300 });
});

test('in vertical writing the box is read along the lines', () => {
    source.read.mockReturnValue({ ...page, isVertical: true });
    pointer('pointerdown', 5, 10);
    pointer('pointermove', 12, 60);
    pointer('pointerup', 12, 60);
    expect(source.mark.mock.calls[0]?.[0]).toEqual([0]);
});

test('whatever listens around the page hears nothing of it', () => {
    const heard = jest.fn();
    for (const name of ['pointerdown', 'pointerup', 'click'])
        document.body.addEventListener(name, heard);
    pointer('pointerdown', 50, 40);
    pointer('pointerup', 50, 40);
    pointer('click', 50, 40);
    for (const name of ['pointerdown', 'pointerup', 'click'])
        document.body.removeEventListener(name, heard);
    expect(heard).not.toHaveBeenCalled();
    expect(pointer('contextmenu', 50, 40).defaultPrevented).toBe(true);
});

test('a box that is given up is not saved when it is let go', () => {
    expect(made.giveUp()).toBe(false);
    drag();
    expect(made.giveUp()).toBe(true);
    expect(lights()).toBe(0);
    pointer('pointermove', 70, 14);
    pointer('pointerup', 70, 14);
    pointer('click', 70, 14);
    expect(source.mark).not.toHaveBeenCalled();
    expect(source.miss).not.toHaveBeenCalled();
    expect(source.tap).not.toHaveBeenCalled();
});

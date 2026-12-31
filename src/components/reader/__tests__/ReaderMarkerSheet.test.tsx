import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { ReaderMarkerSheet } from '../ReaderMarkerSheet';

Reflect.set(globalThis, 'IS_REACT_ACT_ENVIRONMENT', true);
let host: HTMLElement;
let root: Root;
let glass: HTMLElement;
let saved: Element | null;

/** The test environment has no such event in any of its windows. */
const givePointerEvents = (view: Window & typeof globalThis) =>
    Reflect.set(view, 'PointerEvent', class extends view.MouseEvent {});

const tap = (x: number, y: number, pointerType = 'touch', keys: MouseEventInit = {}) => {
    for (const type of ['pointerdown', 'pointerup', 'click']) {
        const event = new MouseEvent(type, { clientX: x, clientY: y, bubbles: true, ...keys });
        Object.defineProperties(event, {
            pointerId: { value: 1 },
            pointerType: { value: pointerType },
        });
        glass.dispatchEvent(event);
    }
};
beforeEach(() => {
    givePointerEvents(window);
    saved = null;
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
    act(() =>
        root.render(
            <ReaderMarkerSheet
                read={() => 'no-text'}
                savedAt={() => saved}
                marker={{ save: () => null, miss: () => undefined }}
            />,
        ),
    );
    glass = host.querySelector('[data-reader-marker-glass]') as HTMLElement;
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    Reflect.deleteProperty(document, 'elementsFromPoint');
    Reflect.deleteProperty(window, 'PointerEvent');
});
const under = (...elements: Element[]) =>
    Reflect.set(document, 'elementsFromPoint', () => [glass, ...elements]);

test('it is nothing for those who read with their ears', () => {
    expect(glass.getAttribute('aria-hidden')).toBe('true');
});

test('a tap reaches what lies beneath, as a press and a click', () => {
    const button = document.createElement('button');
    host.append(button);
    const heard: unknown[] = [];
    for (const name of ['pointerdown', 'click'])
        button.addEventListener(name, (event) => {
            const { clientX, clientY, type } = event as PointerEvent;
            heard.push([type, clientX, clientY]);
        });
    under(button);
    tap(30, 40);
    expect(heard).toEqual([
        ['pointerdown', 30, 40],
        ['click', 30, 40],
    ]);
});

test('keys that are held down go along', () => {
    const page = document.createElement('p');
    host.append(page);
    const heard: boolean[] = [];
    page.addEventListener('click', ({ ctrlKey, shiftKey }) => heard.push(ctrlKey, shiftKey));
    under(page);
    tap(30, 40, 'mouse', { ctrlKey: true });
    expect(heard).toEqual([true, false]);
});

test('inside a frame it has the places of the frame, and events of its window', () => {
    const frame = document.createElement('iframe');
    host.append(frame);
    frame.getBoundingClientRect = () => new DOMRect(20, 100, 300, 300);
    const inside = frame.contentDocument as Document;
    const view = frame.contentWindow as Window & typeof globalThis;
    givePointerEvents(view);
    inside.body.innerHTML = '<a href="#note">1</a>';
    const link = inside.querySelector('a') as HTMLElement;
    const find = jest.fn<(x: number, y: number) => Element>(() => link);
    Reflect.set(inside, 'elementFromPoint', find);
    const heard: unknown[] = [];
    inside.addEventListener('click', (event) => {
        event.preventDefault();
        // Named one by one: a whole event would bring its window along when a comparison fails.
        heard.push(
            event.clientX,
            event.clientY,
            event.target === link,
            event instanceof view.MouseEvent,
        );
    });
    under(frame);
    tap(50, 140);
    expect(find).toHaveBeenCalledWith(30, 40);
    expect(heard).toEqual([30, 40, true, true]);
});

test('a finger on plain text stays outside the frame, where Safari can hear it', () => {
    const frame = document.createElement('iframe');
    host.append(frame);
    const inside = frame.contentDocument as Document;
    givePointerEvents(frame.contentWindow as Window & typeof globalThis);
    inside.body.innerHTML = '<p>Text</p>';
    const text = inside.querySelector('p') as HTMLElement;
    Reflect.set(inside, 'elementFromPoint', () => text);
    const heard: string[] = [];
    inside.addEventListener('click', () => heard.push('inside'));
    host.addEventListener('click', () => heard.push('outside'));
    under(frame);
    tap(300, 40);
    expect(heard).toEqual(['outside']);
    // A saved highlight is drawn over the frame, and a mouse asks whether it stands on a word.
    saved = document.createElement('span');
    saved.addEventListener('click', (event) => {
        event.stopPropagation();
        heard.push('highlight');
    });
    host.append(saved);
    tap(300, 40);
    saved = null;
    tap(300, 40, 'mouse');
    expect(heard).toEqual(['outside', 'highlight', 'inside']);
});

test('with nothing beneath, nothing happens', () => {
    under();
    expect(() => tap(5, 5)).not.toThrow();
});

test('Escape gives up the box that is being drawn, and is left alone otherwise', () => {
    const press = () => {
        const event = new KeyboardEvent('keydown', { key: 'Escape', cancelable: true });
        window.dispatchEvent(event);
        return event.defaultPrevented;
    };
    expect(press()).toBe(false);
    const down = new MouseEvent('pointerdown', { clientX: 10, clientY: 10, bubbles: true });
    Object.defineProperties(down, { pointerId: { value: 1 }, pointerType: { value: 'mouse' } });
    glass.dispatchEvent(down);
    expect(press()).toBe(true);
    expect(press()).toBe(false);
});

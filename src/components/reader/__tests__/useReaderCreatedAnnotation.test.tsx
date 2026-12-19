import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, expect, test } from '@jest/globals';
import {
    useReaderCreatedAnnotation,
    type ReaderCreatedAnnotationKeeper,
} from '../useReaderCreatedAnnotation';
import { readerAnnotation } from '../__fixtures__/readerState';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let keeper!: ReaderCreatedAnnotationKeeper;
const mounted: Array<() => void> = [];

const mount = (editor: object | null) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    const Harness = ({ current }: { current: object | null }) => {
        keeper = useReaderCreatedAnnotation(current);
        return null;
    };
    const render = (current: object | null) =>
        act(() => root.render(<Harness current={current} />));
    render(editor);
    const unmount = () => {
        act(() => root.unmount());
        host.remove();
        mounted.splice(mounted.indexOf(unmount), 1);
    };
    mounted.push(unmount);
    return { render, unmount };
};

afterEach(() => {
    for (const unmount of [...mounted]) unmount();
});

test('a record belongs to one open editor and is forgotten when that editor closes', () => {
    const firstEditor = {};
    const { render } = mount(firstEditor);
    const created = { ...readerAnnotation(21), note: 'First save stayed open' };
    act(() => keeper.remember(firstEditor, created));
    expect(keeper.recall(firstEditor)).toBe(created);

    // The editor closes (the place's location object itself may be reused later).
    render(null);
    expect(keeper.recall(firstEditor)).toBeNull();
    // A later editor at the same place must create again, never update the first note.
    render(firstEditor);
    expect(keeper.recall(firstEditor)).toBeNull();
    act(() => keeper.remember(firstEditor, created));
    expect(keeper.recall(firstEditor)).toBe(created);
});

test('only the active editor object can be remembered or recalled, and a new editor clears the old one', () => {
    const firstEditor = {};
    const secondEditor = {};
    const { render } = mount(firstEditor);
    const created = readerAnnotation(22);
    act(() => keeper.remember(firstEditor, created));
    act(() => keeper.remember(secondEditor, created));
    expect(keeper.recall(secondEditor)).toBeNull();
    expect(keeper.recall(firstEditor)).toBe(created);

    // Switching straight to a different editor drops the previous record.
    render(secondEditor);
    expect(keeper.recall(firstEditor)).toBeNull();
    expect(keeper.recall(secondEditor)).toBeNull();

    // A closed editor (null) ignores stray remembers from a non-editing path.
    render(null);
    act(() => keeper.remember(firstEditor, created));
    expect(keeper.recall(firstEditor)).toBeNull();
});

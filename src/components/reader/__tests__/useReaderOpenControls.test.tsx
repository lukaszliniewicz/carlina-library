import { afterEach, expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { READER_OPEN_CONTROLS_MS, useReaderOpenControls } from '../useReaderOpenControls';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

type Props = { book: object | null; shown: boolean; reveal: (hideAfterMs: number) => void };
const Harness = ({ book, shown, reveal }: Props) => {
    useReaderOpenControls(book, shown, reveal);
    return null;
};
let root: Root | null = null;
afterEach(() => {
    act(() => root?.unmount());
    root = null;
});
const render = (props: Props) => {
    root ??= createRoot(document.createElement('div'));
    act(() => root!.render(<Harness {...props} />));
};

test('the controls show for about five seconds each time a book opens', () => {
    const reveal = jest.fn<(hideAfterMs: number) => void>();
    const first = {};
    render({ book: null, shown: false, reveal });
    render({ book: first, shown: false, reveal });
    // Not while the payload loads: only once the first page is there.
    expect(reveal).not.toHaveBeenCalled();
    render({ book: first, shown: true, reveal });
    expect(READER_OPEN_CONTROLS_MS).toBe(5000);
    expect(reveal.mock.calls).toEqual([[READER_OPEN_CONTROLS_MS]]);
    // Page turns and re-renders of the same book leave the auto-hide alone.
    render({ book: first, shown: true, reveal: jest.fn() });
    render({ book: first, shown: true, reveal });
    expect(reveal).toHaveBeenCalledTimes(1);
    // Another format or edition is another opening.
    const second = {};
    render({ book: second, shown: false, reveal });
    render({ book: second, shown: true, reveal });
    expect(reveal.mock.calls).toEqual([[READER_OPEN_CONTROLS_MS], [READER_OPEN_CONTROLS_MS]]);
});

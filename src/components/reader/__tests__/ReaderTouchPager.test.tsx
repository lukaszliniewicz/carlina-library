import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { ReaderTouchPager } from '../ReaderEngineControls';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));

let host: HTMLDivElement, root: Root;
beforeEach(() => {
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});
const render = (props: Partial<Parameters<typeof ReaderTouchPager>[0]> = {}) => {
    const onPrevious = jest.fn();
    const onNext = jest.fn();
    act(() =>
        root.render(
            <ReaderTouchPager
                visible
                indicator="12 / 34"
                onPrevious={onPrevious}
                onNext={onNext}
                {...props}
            />,
        ),
    );
    const buttons = Array.from(host.querySelectorAll('button'));
    return {
        onPrevious,
        onNext,
        buttons,
        labels: buttons.map((b) => b.getAttribute('aria-label')),
    };
};

test('labelled page arrows and the page indicator, only on touch screens', () => {
    const { labels, buttons, onNext } = render();
    expect(labels).toEqual(['Previous page', 'Next page']);
    expect(host.textContent).toBe('12 / 34');
    expect(host.firstElementChild?.className).toContain('hidden');
    expect(host.firstElementChild?.className).toContain('pointer-coarse:flex');
    act(() => buttons[1]?.click());
    expect(onNext).toHaveBeenCalledTimes(1);
});

test('a right-to-left book goes on with the left arrow', () => {
    const { labels, buttons, onNext, onPrevious } = render({ rightToLeft: true });
    expect(labels).toEqual(['Next page', 'Previous page']);
    act(() => buttons[0]?.click());
    expect(onNext).toHaveBeenCalledTimes(1);
    expect(onPrevious).not.toHaveBeenCalled();
    // The sides stay physical in a right-to-left interface.
    expect(host.firstElementChild?.getAttribute('dir')).toBe('ltr');
});

test('nothing shows while the other controls are visible, and ends are disabled', () => {
    render({ visible: false });
    expect(host.childElementCount).toBe(0);
    const { buttons } = render({ canGoPrevious: false });
    expect(buttons[0]?.disabled).toBe(true);
    expect(buttons[1]?.disabled).toBe(false);
});

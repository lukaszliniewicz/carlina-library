import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { MemoryRouter, useNavigate, type NavigateFunction } from 'react-router-dom';
import { useScrollToAnchor } from '../useScrollToAnchor';

Reflect.set(globalThis, 'IS_REACT_ACT_ENVIRONMENT', true);

let root: Root;
let mount: HTMLDivElement;
let navigate: NavigateFunction;
let scrollIntoView: jest.Mock<(options?: ScrollIntoViewOptions) => void>;
let scrollTo: jest.Mock<(options?: ScrollToOptions) => void>;

const Capture = () => {
    navigate = useNavigate();
    useScrollToAnchor();
    return null;
};

const renderAt = (entry: string) =>
    act(() =>
        root.render(
            <MemoryRouter initialEntries={[entry]}>
                <Capture />
            </MemoryRouter>,
        ),
    );

beforeEach(() => {
    jest.useFakeTimers();
    scrollIntoView = jest.fn<(options?: ScrollIntoViewOptions) => void>();
    scrollTo = jest.fn<(options?: ScrollToOptions) => void>();
    Object.defineProperty(Element.prototype, 'scrollIntoView', {
        configurable: true,
        writable: true,
        value: scrollIntoView,
    });
    Object.defineProperty(window, 'scrollTo', {
        configurable: true,
        writable: true,
        value: scrollTo,
    });
    const section = document.createElement('section');
    section.id = 'watch-section';
    document.body.appendChild(section);
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    jest.clearAllTimers();
    jest.useRealTimers();
    mount.remove();
    document.getElementById('watch-section')?.remove();
    Reflect.deleteProperty(Element.prototype, 'scrollIntoView');
});

test('lets scroll-margin-top place the anchor instead of a fixed header offset', () => {
    renderAt('/item/1#watch-section');
    expect(scrollIntoView).toHaveBeenCalledWith(expect.objectContaining({ block: 'start' }));
    expect(scrollTo).not.toHaveBeenCalled();
});

test('a user scroll cancels the delayed retries', () => {
    renderAt('/item/1#watch-section');
    scrollIntoView.mockClear();
    scrollTo.mockClear();
    act(() => {
        window.dispatchEvent(new Event('wheel'));
        jest.advanceTimersByTime(1500);
    });
    expect(scrollIntoView).not.toHaveBeenCalled();
    expect(scrollTo).not.toHaveBeenCalled();
});

test('a second navigation to the same hash scrolls again', () => {
    renderAt('/item/1#watch-section');
    scrollIntoView.mockClear();
    act(() => navigate('#watch-section'));
    expect(scrollIntoView).toHaveBeenCalledTimes(1);
});

test('a scroll key cancels the retries too', () => {
    renderAt('/item/1#watch-section');
    scrollIntoView.mockClear();
    scrollTo.mockClear();
    act(() => {
        window.dispatchEvent(new KeyboardEvent('keydown', { key: 'PageDown' }));
        jest.advanceTimersByTime(1500);
    });
    expect(scrollIntoView).not.toHaveBeenCalled();
    expect(scrollTo).not.toHaveBeenCalled();
});

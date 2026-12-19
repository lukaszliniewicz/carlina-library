import { afterEach, expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import FilterChip from '../FilterChip';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let root: Root | undefined;
let host: HTMLElement | undefined;

const render = (pressed: boolean, onClick: () => void, count?: number) => {
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
    act(() => {
        root?.render(
            <div role="group" aria-label="Show">
                <FilterChip pressed={pressed} count={count} onClick={onClick}>
                    All
                </FilterChip>
            </div>,
        );
    });
    return host.querySelector('button') as HTMLButtonElement;
};

afterEach(() => {
    act(() => root?.unmount());
    host?.remove();
    root = undefined;
    host = undefined;
});

test('a pressed chip carries the selection styling, the coarse-pointer height and a muted count', () => {
    const onClick = jest.fn();
    const button = render(true, onClick, 12);
    expect(button.getAttribute('aria-pressed')).toBe('true');
    expect(button.className).toContain('fl-border-action');
    expect(button.className).toContain('fl-bg-selection');
    expect(button.className).toContain('h-9');
    expect(button.className).toContain('pointer-coarse:h-11');
    expect(button.className).toContain('pb-px');
    const count = button.querySelector('span');
    expect(count?.textContent).toBe(' 12');
    expect(button.textContent).toBe('All 12');
    expect(count?.className).toContain('fl-text-muted');
    expect(count?.className).toContain('tabular-nums');
    act(() => button.click());
    expect(onClick).toHaveBeenCalledTimes(1);
});

test('an unpressed chip without a count renders no count span', () => {
    const button = render(false, () => undefined);
    expect(button.getAttribute('aria-pressed')).toBe('false');
    expect(button.className).not.toContain('fl-bg-selection');
    expect(button.querySelector('span')).toBeNull();
});

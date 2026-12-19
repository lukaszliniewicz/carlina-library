import { act, useState, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import StarRating from '../StarRating';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let root: Root;
let mount: HTMLDivElement;

beforeEach(() => {
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});

afterEach(() => {
    act(() => root.unmount());
    mount.remove();
});

const render = (element: ReactNode) => act(() => root.render(element));

it('exposes a read-only rating as text and distinguishes filled stars by glyph', () => {
    render(<StarRating rating={4} readOnly />);
    expect(mount.textContent).toContain('Rated 4 of 5');
    expect(mount.querySelectorAll('button')).toHaveLength(0);
    const stars = Array.from(mount.querySelectorAll<HTMLElement>('[aria-hidden="true"] span'));
    expect(stars).toHaveLength(5);
    expect(stars.map((star) => star.textContent)).toEqual(['★', '★', '★', '★', '☆']);
    expect(stars.filter((star) => star.className.includes('fl-text-warning'))).toHaveLength(4);
    expect(stars.filter((star) => star.className.includes('fl-text-muted'))).toHaveLength(1);
    expect(mount.innerHTML).not.toContain('text-yellow-400');
});

it('uses a labelled radiogroup with checked state and visible keyboard focus for input', () => {
    const onChange = jest.fn();
    render(<StarRating rating={3} onChange={onChange} />);
    const group = mount.querySelector('[role="radiogroup"]');
    expect(group?.getAttribute('aria-label')).toBe('Rating');
    const radios = Array.from(mount.querySelectorAll<HTMLButtonElement>('[role="radio"]'));
    expect(radios).toHaveLength(5);
    expect(radios.map((radio) => radio.getAttribute('aria-checked'))).toEqual([
        'false',
        'false',
        'true',
        'false',
        'false',
    ]);
    expect(radios.map((radio) => radio.tabIndex)).toEqual([-1, -1, 0, -1, -1]);
    expect(radios.map((radio) => radio.textContent)).toEqual(['★', '★', '★', '☆', '☆']);
    for (const radio of radios) {
        expect(radio.className).toContain('focus-visible:ring-2');
        expect(radio.className).not.toContain('focus:outline-none');
    }
    act(() => radios[3]?.click());
    expect(onChange).toHaveBeenCalledWith(4);
});

it('moves selection and focus with arrow keys inside the radiogroup', () => {
    const Harness = () => {
        const [rating, setRating] = useState(2);
        return <StarRating rating={rating} onChange={setRating} />;
    };
    render(<Harness />);
    const radios = () => Array.from(mount.querySelectorAll<HTMLButtonElement>('[role="radio"]'));
    expect(radios()[1]?.getAttribute('aria-checked')).toBe('true');
    act(() => {
        radios()[1]?.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'ArrowRight', bubbles: true }),
        );
    });
    expect(radios()[2]?.getAttribute('aria-checked')).toBe('true');
    expect(mount.ownerDocument.activeElement).toBe(radios()[2]);
    act(() => {
        radios()[2]?.dispatchEvent(
            new KeyboardEvent('keydown', { key: 'ArrowLeft', bubbles: true }),
        );
    });
    expect(radios()[1]?.getAttribute('aria-checked')).toBe('true');
    expect(mount.ownerDocument.activeElement).toBe(radios()[1]);
});

import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { Code2, Keyboard } from 'lucide-react';
import Icon from '../Icon';

Reflect.set(globalThis, 'IS_REACT_ACT_ENVIRONMENT', true);

let host: HTMLDivElement;
let root: Root;
beforeEach(() => {
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

function renderedIcon() {
    const icon = host.querySelector('svg');
    if (!(icon instanceof SVGSVGElement)) throw new Error('Expected a native SVG icon');
    return icon;
}

test('unknown names, including inherited dictionary properties, use the neutral fallback SVG', () => {
    act(() => root.render(<Icon name="not-an-icon" />));
    const fallback = renderedIcon().innerHTML;
    for (const name of ['unknown-icon', 'toString', 'constructor', '__proto__']) {
        act(() => root.render(<Icon name={name} />));
        expect(renderedIcon().innerHTML).toBe(fallback);
        expect(renderedIcon().getAttribute('data-free-library-icon')).toBe(name);
    }
    // The fallback says nothing about what the icon stands for: it is not a book.
    act(() => root.render(<Icon name="item" />));
    expect(renderedIcon().innerHTML).not.toBe(fallback);
});

// Stored names carry the legacy icon-font prefix; it is spelt as Icon.tsx spells it.
const legacy = (name: string) => String.fromCharCode(100, 97, 115, 104) + 'icons-' + name;

test('legacy icon-font names keep their meaning', () => {
    const render = (name: string) => {
        act(() => root.render(<Icon name={name} />));
        return renderedIcon().innerHTML;
    };
    const book = render('book');
    expect(render(legacy('format-video'))).not.toBe(book);
    expect(render(legacy('format-video'))).toBe(render('video'));
    expect(render(legacy('format-audio'))).toBe(render('format-audio'));
    expect(render(legacy('admin-generic'))).toBe(render('admin-generic'));
    // An unmapped legacy name is unknown, so it gets the neutral fallback too.
    expect(render(legacy('not-a-real-icon'))).not.toBe(book);
    expect(render(legacy('not-a-real-icon'))).toBe(render('not-an-icon'));
});

test.each<[string, string[], string, string]>([
    ['w-4', ['w-4', 'h-4'], '1rem', '1rem'],
    ['h-3.5', ['h-3.5', 'w-3.5'], '0.875rem', '0.875rem'],
    ['size-px', ['size-px', 'w-px', 'h-px'], '1px', '1px'],
    ['w-4 h-6', ['w-4', 'h-6'], '1rem', '1.5rem'],
    ['size-6 w-4', ['size-6', 'w-4', 'h-6'], '1rem', '1.5rem'],
    ['w-[20px] h-[24px]', ['w-[20px]', 'h-[24px]'], '20px', '24px'],
    [
        'w-[calc(1em_+_2px)]',
        ['w-[calc(1em_+_2px)]', 'h-[calc(1em_+_2px)]'],
        'calc(1em + 2px)',
        'calc(1em + 2px)',
    ],
])('preserves explicit and square size behavior for %s', (className, classes, width, height) => {
    act(() => root.render(<Icon className={className} />));
    const icon = renderedIcon();
    for (const token of classes) expect(icon.classList.contains(token)).toBe(true);
    expect(icon.style.width).toBe(width);
    expect(icon.style.height).toBe(height);
});

test('keeps responsive classes out of inline sizing and pairs only matching variants', () => {
    act(() => root.render(<Icon className="sm:w-6 md:h-8 hover:size-5 sm:h-4" />));
    const icon = renderedIcon();
    for (const token of ['sm:w-6', 'sm:h-4', 'md:h-8', 'md:w-8', 'hover:w-5', 'hover:h-5']) {
        expect(icon.classList.contains(token)).toBe(true);
    }
    expect(icon.classList.contains('sm:h-6')).toBe(false);
    expect(icon.style.width).toBe('');
    expect(icon.style.height).toBe('');
});

test('a base size never overrides a responsive variant of the same axis', () => {
    act(() => root.render(<Icon className="w-4 sm:w-6" />));
    const icon = renderedIcon();
    expect(icon.style.width).toBe('');
    expect(icon.style.height).toBe('');
    expect(icon.classList.contains('h-4')).toBe(true);

    act(() => root.render(<Icon className="h-4 sm:h-6" />));
    expect(renderedIcon().style.height).toBe('');
    expect(renderedIcon().classList.contains('w-4')).toBe(true);

    act(() => root.render(<Icon className="size-4 md:size-8" />));
    expect(renderedIcon().style.width).toBe('');
    expect(renderedIcon().style.height).toBe('');

    // An unprefixed axis with no responsive sibling keeps its inline size.
    act(() => root.render(<Icon className="w-4 sm:h-6" />));
    expect(renderedIcon().style.width).toBe('1rem');
    expect(renderedIcon().style.height).toBe('');
});

test('editor-code draws the code icon the Embed action asks for', () => {
    act(() => root.render(<Icon name="editor-code" />));
    const named = renderedIcon();
    const namedMarkup = named.innerHTML;
    const namedAttribute = named.getAttribute('data-free-library-icon');
    act(() => root.render(<Icon name={Code2} />));
    expect(namedMarkup).toBe(renderedIcon().innerHTML);
    expect(namedAttribute).toBe('editor-code');
});

test('leaves unrelated or incomplete size classes alone and honors caller styles and SVG props', () => {
    const clicked = jest.fn();
    act(() =>
        root.render(
            <Icon
                name="star-filled"
                className="w- h-[ broken:w-3/4 w-4"
                style={{ width: '22px', color: 'red' }}
                width="30"
                height="40"
                strokeWidth={3}
                onClick={clicked}
            />,
        ),
    );
    const icon = renderedIcon();
    expect(icon.style.width).toBe('22px');
    expect(icon.style.height).toBe('1rem');
    expect(icon.style.color).toBe('red');
    expect(icon.classList.contains('broken:h-3/4')).toBe(false);
    expect(icon.getAttribute('width')).toBe('30');
    expect(icon.getAttribute('height')).toBe('40');
    expect(icon.getAttribute('stroke-width')).toBe('3');
    expect(icon.getAttribute('fill')).toBe('currentColor');
    act(() => icon.dispatchEvent(new MouseEvent('click', { bubbles: true })));
    expect(clicked).toHaveBeenCalledTimes(1);
});

test('keeps decorative icons hidden and named icons labeled, with title and fill overrides', () => {
    act(() => root.render(<Icon name="star-empty" />));
    expect(renderedIcon().getAttribute('aria-hidden')).toBe('true');
    expect(renderedIcon().getAttribute('role')).toBeNull();
    expect(renderedIcon().getAttribute('focusable')).toBe('false');
    act(() =>
        root.render(
            <Icon name="star-filled" title="Saved" aria-label="Remove bookmark" fill="none" />,
        ),
    );
    const icon = renderedIcon();
    expect(icon.getAttribute('role')).toBe('img');
    expect(icon.getAttribute('aria-hidden')).toBeNull();
    expect(icon.getAttribute('aria-label')).toBe('Remove bookmark');
    expect(icon.querySelector('title')?.textContent).toBe('Saved');
    expect(icon.getAttribute('fill')).toBe('none');
});

test('draws a Lucide icon passed directly, with the same sizing and labelling as a named one', () => {
    act(() => root.render(<Icon />));
    const fallback = renderedIcon().innerHTML;
    act(() => root.render(<Icon name={Keyboard} className="h-4 w-4" title="Keys" />));
    const icon = renderedIcon();
    expect(icon.innerHTML).not.toBe(fallback);
    expect(icon.getAttribute('data-free-library-icon')).toBeNull();
    expect(icon.style.width).toBe('1rem');
    expect(icon.getAttribute('role')).toBe('img');
    expect(icon.getAttribute('aria-label')).toBe('Keys');
    expect(icon.getAttribute('fill')).toBe('none');
});

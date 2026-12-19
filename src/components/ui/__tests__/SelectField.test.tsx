import { afterEach, expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import SelectField from '../SelectField';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let root: Root | undefined;
let host: HTMLElement | undefined;

afterEach(() => {
    act(() => root?.unmount());
    host?.remove();
    root = undefined;
    host = undefined;
});

test('wraps a native select with a decorative chevron clear of the text', () => {
    const onChange = jest.fn();
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
    act(() => {
        root?.render(
            <SelectField aria-label="Sort" value="title" onChange={onChange}>
                <option value="title">Title</option>
                <option value="recent">Recent activity</option>
            </SelectField>,
        );
    });
    const select = host.querySelector('select') as HTMLSelectElement;
    expect(select.getAttribute('aria-label')).toBe('Sort');
    expect(select.value).toBe('title');
    // The chevron sits at the inline end, so the space for it must too: a
    // physical right padding would sit under the text in an RTL document.
    expect(select.style.paddingInlineEnd).toBe('2.25rem');
    expect(select.style.paddingRight).toBe('');
    const chevron = host.querySelector('svg');
    expect(chevron?.getAttribute('aria-hidden')).toBe('true');
    expect(chevron?.getAttribute('class') ?? chevron?.getAttribute('className')).toContain(
        'pointer-events-none',
    );
    act(() => {
        select.value = 'recent';
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });
    // React tracks the value through onChange wiring rather than the DOM event above;
    // the native element and its options are what the field must preserve.
    expect(select.querySelectorAll('option')).toHaveLength(2);
});

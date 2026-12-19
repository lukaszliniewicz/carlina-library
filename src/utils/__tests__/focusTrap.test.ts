import { afterEach, expect, test } from '@jest/globals';
import { getDeepActiveElement, trapFocusWithin } from '../focusTrap';

afterEach(() => {
    document.body.innerHTML = '';
});

test('finds the focused element inside nested shadow roots', () => {
    const host = document.createElement('div');
    document.body.append(host);
    const outer = host.attachShadow({ mode: 'open' });
    const innerHost = document.createElement('div');
    outer.append(innerHost);
    const inner = innerHost.attachShadow({ mode: 'open' });
    const button = document.createElement('button');
    inner.append(button);
    button.focus();

    // The document only sees the outermost host.
    expect(host.ownerDocument.activeElement).toBe(host);
    expect(getDeepActiveElement(host.ownerDocument)).toBe(button);
});

const tab = (target: HTMLElement, shiftKey = false) => {
    const event = new KeyboardEvent('keydown', {
        key: 'Tab',
        shiftKey,
        bubbles: true,
        cancelable: true,
    });
    target.dispatchEvent(event);
    return event;
};

test('wraps from the focused dialog container instead of letting Shift+Tab leave it', () => {
    const container = document.createElement('div');
    container.tabIndex = -1;
    const first = document.createElement('button');
    const last = document.createElement('button');
    container.append(first, last);
    document.body.append(container);
    const detach = trapFocusWithin(container);
    try {
        container.focus();
        expect(container.ownerDocument.activeElement).toBe(container);

        expect(tab(container, true).defaultPrevented).toBe(true);
        expect(container.ownerDocument.activeElement).toBe(last);

        container.focus();
        expect(tab(container).defaultPrevented).toBe(true);
        expect(container.ownerDocument.activeElement).toBe(first);
    } finally {
        detach();
    }
});

test('counts only controls in the tab order and recovers from one that is not', () => {
    const container = document.createElement('div');
    container.tabIndex = -1;
    const first = document.createElement('button');
    const removed = document.createElement('button');
    removed.tabIndex = -1;
    const last = document.createElement('button');
    container.append(first, removed, last);
    document.body.append(container);
    const detach = trapFocusWithin(container);
    try {
        // A tabindex=-1 control is not the last tab stop.
        removed.focus();
        expect(tab(removed).defaultPrevented).toBe(true);
        expect(container.ownerDocument.activeElement).toBe(first);

        removed.focus();
        expect(tab(removed, true).defaultPrevented).toBe(true);
        expect(container.ownerDocument.activeElement).toBe(last);

        // Outside the candidate list, both directions re-enter the dialog.
        last.focus();
        expect(tab(last).defaultPrevented).toBe(true);
        expect(container.ownerDocument.activeElement).toBe(first);
    } finally {
        detach();
    }
});

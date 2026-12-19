import { act } from 'react';
import { createRoot, Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import { NotificationsProvider } from '../../../contexts/NotificationsContext';
import RichTextEditor from '../RichTextEditor';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let root: Root | null = null;

beforeEach(() => {
    document.body.replaceChildren();
});

afterEach(() => {
    act(() => root?.unmount());
    root = null;
    document.body.replaceChildren();
});

describe('RichTextEditor', () => {
    test('pending commands lock the actual editor and toolbar without emitting content changes', () => {
        const host = document.createElement('div');
        document.body.appendChild(host);
        root = createRoot(host);
        const onChange = jest.fn();
        const render = (disabled: boolean, value = '<p>Kept text</p>') =>
            act(() =>
                root?.render(
                    <NotificationsProvider>
                        <RichTextEditor
                            value={value}
                            onChange={onChange}
                            ariaLabel="Description"
                            disabled={disabled}
                        />
                    </NotificationsProvider>,
                ),
            );
        render(false);
        expect(host.querySelector('[contenteditable="true"]')).not.toBeNull();
        render(true);
        expect(host.querySelector('[contenteditable="true"]')).toBeNull();
        expect(host.querySelector('[contenteditable="false"]')?.textContent).toBe('Kept text');
        expect(host.querySelector('[role="textbox"]')?.getAttribute('aria-readonly')).toBe('true');
        expect(host.querySelector('button[title="Bold"]')?.matches(':disabled')).toBe(true);
        render(true, '<p>Canonical saved text</p>');
        render(false, '<p>Canonical saved text</p>');
        expect(host.querySelector('[contenteditable="true"]')?.textContent).toBe(
            'Canonical saved text',
        );
        expect(host.querySelector('[role="textbox"]')?.getAttribute('aria-readonly')).toBe('false');
        expect(onChange).not.toHaveBeenCalled();
    });

    test('uses the StarterKit link once and treats external content changes as synchronization', () => {
        const host = document.createElement('div');
        document.body.appendChild(host);
        root = createRoot(host);
        const onChange = jest.fn();
        const warning = jest.spyOn(console, 'warn').mockImplementation(() => undefined);

        act(() => {
            root?.render(
                <NotificationsProvider>
                    <RichTextEditor
                        value={'<p><a href="https://example.test">First</a></p>'}
                        onChange={onChange}
                        ariaLabel="Description"
                    />
                </NotificationsProvider>,
            );
        });

        expect(host.querySelector('[contenteditable="true"]')?.getAttribute('aria-label')).toBe(
            'Description',
        );
        expect(host.querySelector('a')?.getAttribute('href')).toBe('https://example.test');
        expect(warning).not.toHaveBeenCalledWith(
            expect.stringContaining('Duplicate extension names'),
        );

        act(() => {
            root?.render(
                <NotificationsProvider>
                    <RichTextEditor
                        value="<p>Second</p>"
                        onChange={onChange}
                        ariaLabel="Description"
                    />
                </NotificationsProvider>,
            );
        });

        expect(host.querySelector('[contenteditable="true"]')?.textContent).toBe('Second');
        expect(onChange).not.toHaveBeenCalled();
        warning.mockRestore();
    });
});

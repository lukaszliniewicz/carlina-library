import { act, useState } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import {
    applyReaderNoteFormat,
    getReaderNotePlainText,
    ReaderNoteComposer,
    ReaderNoteContent,
} from '../ReaderNote';

Reflect.set(globalThis, 'IS_REACT_ACT_ENVIRONMENT', true);

let roots: Root[] = [];

beforeEach(() => {
    document.body.replaceChildren();
});

afterEach(() => {
    act(() => roots.forEach((root) => root.unmount()));
    roots = [];
    document.body.replaceChildren();
    jest.restoreAllMocks();
});

const mount = (element: JSX.Element) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    roots.push(root);
    act(() => root.render(element));
    return host;
};

const noteInput = (host: HTMLDivElement) => {
    const textarea = host.querySelector('textarea');
    if (!textarea) throw new Error('Expected a note input');
    return textarea;
};

describe('Reader notes', () => {
    test('renders only the supported rich-text subset without interpreting HTML', () => {
        const host = mount(
            <ReaderNoteContent
                value={'A **bold** and *quiet* note\n\n- first\n- <img src=x onerror=bad()>'}
            />,
        );

        expect(host.querySelector('strong')?.textContent).toBe('bold');
        expect(host.querySelector('em')?.textContent).toBe('quiet');
        expect(Array.from(host.querySelectorAll('li')).map((item) => item.textContent)).toEqual([
            'first',
            '<img src=x onerror=bad()>',
        ]);
        expect(host.querySelector('img')).toBeNull();
    });

    test('a restored draft is dirty against an explicit empty saved value', () => {
        const onCancel = jest.fn();
        const host = mount(
            <ReaderNoteComposer
                value="Restored draft"
                onChange={() => undefined}
                onSubmit={() => undefined}
                onCancel={onCancel}
                savedValue=""
            />,
        );
        const cancel = Array.from(host.querySelectorAll('button')).find(
            (button) => button.textContent?.trim() === 'Cancel',
        );
        act(() => cancel!.click());
        expect(onCancel).not.toHaveBeenCalled();
        expect(host.textContent).toContain('Discard your changes?');
    });

    test('formats selected text and whole selected lines predictably', () => {
        expect(applyReaderNoteFormat('plain text', 6, 10, 'bold')).toEqual({
            value: 'plain **text**',
            selectionStart: 8,
            selectionEnd: 12,
        });
        expect(applyReaderNoteFormat('first\nsecond', 0, 12, 'numbered-list').value).toBe(
            '1. first\n2. second',
        );
        expect(applyReaderNoteFormat('', 0, 0, 'bullet-list')).toEqual({
            value: '- ',
            selectionStart: 2,
            selectionEnd: 2,
        });
        expect(getReaderNotePlainText('**Plan**\n- first\n- *second*')).toBe(
            'Plan\n• first\n• second',
        );
    });

    test('wraps each selected line separately so multi-line emphasis renders', () => {
        expect(applyReaderNoteFormat('first\nsecond', 0, 12, 'bold')).toEqual({
            value: '**first**\n**second**',
            selectionStart: 0,
            selectionEnd: 20,
        });
        const host = mount(<ReaderNoteContent value={'**first**\n**second**'} />);
        expect(Array.from(host.querySelectorAll('strong')).map((node) => node.textContent)).toEqual(
            ['first', 'second'],
        );
    });

    test('keeps the first number of a numbered note list', () => {
        const host = mount(<ReaderNoteContent value={'1984. Great year'} />);
        expect(host.querySelector('ol')?.getAttribute('start')).toBe('1984');
        expect(host.querySelector('li')?.textContent).toBe('Great year');
    });

    test('formats the first empty line without consuming or duplicating the following line', () => {
        expect(applyReaderNoteFormat('\nexisting', 0, 0, 'bullet-list')).toEqual({
            value: '- \nexisting',
            selectionStart: 2,
            selectionEnd: 2,
        });
    });

    test('keeps mixed block boundaries and unrecognized list-like text literal', () => {
        const host = mount(
            <ReaderNoteContent
                value={
                    'Opening\r\ncontinued\r\n\r\n- one\r\n+ **two**\r\n1) numbered\r\n2. <img src=x>\r\nEnding\r\n-\r\n- first\u2028second'
                }
            />,
        );
        expect(Array.from(host.querySelectorAll('p, ul, ol')).map((node) => node.tagName)).toEqual([
            'P',
            'UL',
            'OL',
            'P',
        ]);
        expect(Array.from(host.querySelectorAll('li')).map((node) => node.textContent)).toEqual([
            'one',
            'two',
            'numbered',
            '<img src=x>',
        ]);
        expect(host.querySelector('p')?.textContent).toBe('Openingcontinued');
        expect(host.querySelector('p')?.querySelectorAll('br')).toHaveLength(1);
        expect(host.querySelector('p:last-child')?.textContent).toBe('Ending-- first\u2028second');
        expect(host.querySelector('img')).toBeNull();
    });

    test.each<[string, string, string]>([
        ['\t+ first', '\t+ first\n\t+ ', '\t+ first\n'],
        [' 09) topic', ' 09) topic\n 10) ', ' 09) topic\n'],
        ['2. topic', '2. topic\n3. ', '2. topic\n'],
    ])('continues and terminates the current marker for %s', (initial, continued, ended) => {
        const onSubmit = jest.fn();
        const Harness = () => {
            const [value, setValue] = useState(initial);
            return (
                <ReaderNoteComposer
                    value={value}
                    onChange={setValue}
                    onSubmit={onSubmit}
                    onCancel={() => undefined}
                />
            );
        };
        const textarea = noteInput(mount(<Harness />));
        for (const expected of [continued, ended]) {
            textarea.setSelectionRange(textarea.value.length, textarea.value.length);
            act(() =>
                textarea.dispatchEvent(
                    new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }),
                ),
            );
            expect(textarea.value).toBe(expected);
        }
        expect(onSubmit).not.toHaveBeenCalled();
    });

    test('restores focus and the selected text after formatting', () => {
        const frames: FrameRequestCallback[] = [];
        jest.spyOn(window, 'requestAnimationFrame').mockImplementation((callback) => {
            frames.push(callback);
            return frames.length;
        });
        const Harness = () => {
            const [value, setValue] = useState('plain text');
            return (
                <ReaderNoteComposer
                    value={value}
                    onChange={setValue}
                    onSubmit={() => undefined}
                    onCancel={() => undefined}
                />
            );
        };
        const host = mount(<Harness />);
        const textarea = noteInput(host);
        textarea.focus();
        textarea.setSelectionRange(6, 10);
        const bold = host.querySelector<HTMLButtonElement>('button[aria-label="Bold"]');
        if (!bold) throw new Error('Expected the bold control');
        act(() => bold.click());
        act(() => frames.forEach((callback) => callback(0)));
        expect(textarea.value).toBe('plain **text**');
        expect(textarea.ownerDocument.activeElement).toBe(textarea);
        expect([textarea.selectionStart, textarea.selectionEnd]).toEqual([8, 12]);
    });

    test('Enter starts a new line and continues a list; Ctrl+Enter saves', () => {
        const onSubmit = jest.fn();
        const Harness = () => {
            const [value, setValue] = useState('- first');
            return (
                <ReaderNoteComposer
                    value={value}
                    onChange={setValue}
                    onSubmit={onSubmit}
                    onCancel={() => undefined}
                />
            );
        };
        const host = mount(<Harness />);
        const textarea = noteInput(host);
        textarea.setSelectionRange(textarea.value.length, textarea.value.length);

        act(() =>
            textarea.dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }),
            ),
        );
        expect(textarea.value).toBe('- first\n- ');
        expect(onSubmit).not.toHaveBeenCalled();

        act(() => {
            textarea.setSelectionRange(textarea.value.length, textarea.value.length);
            textarea.dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Enter', bubbles: true, cancelable: true }),
            );
        });
        expect(textarea.value).toBe('- first\n');

        // A plain Enter no longer submits: it is left to the textarea.
        const plainEnter = new KeyboardEvent('keydown', {
            key: 'Enter',
            bubbles: true,
            cancelable: true,
        });
        act(() => textarea.dispatchEvent(plainEnter));
        expect(plainEnter.defaultPrevented).toBe(false);
        expect(onSubmit).not.toHaveBeenCalled();

        act(() =>
            textarea.dispatchEvent(
                new KeyboardEvent('keydown', {
                    key: 'Enter',
                    ctrlKey: true,
                    bubbles: true,
                    cancelable: true,
                }),
            ),
        );
        expect(onSubmit).toHaveBeenCalledTimes(1);
        expect(host.textContent).toMatch(/Enter to save/);
    });

    test('dirty text asks before discarding; unchanged text closes at once', () => {
        const onCancel = jest.fn();
        const Harness = () => {
            const [value, setValue] = useState('Saved words');
            return (
                <ReaderNoteComposer
                    value={value}
                    onChange={setValue}
                    onSubmit={() => undefined}
                    onCancel={onCancel}
                />
            );
        };
        const host = mount(<Harness />);
        const textarea = noteInput(host);
        const cancelButton = () =>
            [...host.querySelectorAll('button')].find((button) => button.textContent === 'Cancel')!;

        // Unchanged: closes immediately, no confirmation.
        act(() => cancelButton().click());
        expect(onCancel).toHaveBeenCalledTimes(1);
        expect(host.textContent).not.toContain('Discard your changes?');
        onCancel.mockClear();

        // Changed: inline confirmation instead of cancelling.
        act(() => {
            textarea.focus();
            // Simulate typing by replacing the value through the controlled harness is
            // awkward here, so drive it through the textarea's own input event path.
            const setter = Object.getOwnPropertyDescriptor(
                Object.getPrototypeOf(textarea),
                'value',
            )?.set;
            setter?.call(textarea, 'Edited words');
            textarea.dispatchEvent(new Event('input', { bubbles: true }));
        });
        act(() => cancelButton().click());
        expect(onCancel).not.toHaveBeenCalled();
        expect(host.textContent).toContain('Discard your changes?');

        act(() =>
            [...host.querySelectorAll('button')]
                .find((button) => button.textContent === 'Keep editing')!
                .click(),
        );
        expect(host.textContent).not.toContain('Discard your changes?');
        expect(textarea.ownerDocument.activeElement).toBe(textarea);

        act(() => cancelButton().click());
        expect(host.textContent).toContain('Discard your changes?');
        act(() =>
            [...host.querySelectorAll('button')]
                .find((button) => button.textContent === 'Discard')!
                .click(),
        );
        expect(onCancel).toHaveBeenCalledTimes(1);
    });

    test('Keep editing leaves the note open and never submits the form', () => {
        const onSubmit = jest.fn();
        const Harness = () => {
            const [value, setValue] = useState('');
            return (
                <ReaderNoteComposer
                    value={value}
                    onChange={setValue}
                    onSubmit={onSubmit}
                    onCancel={() => undefined}
                />
            );
        };
        const host = mount(<Harness />);
        const textarea = noteInput(host);
        act(() => {
            const setter = Object.getOwnPropertyDescriptor(
                HTMLTextAreaElement.prototype,
                'value',
            )?.set;
            setter?.call(textarea, 'Draft');
            textarea.dispatchEvent(new Event('input', { bubbles: true }));
        });
        const findButton = (label: string) =>
            [...host.querySelectorAll('button')].find((button) => button.textContent === label)!;
        act(() => findButton('Cancel').click());
        expect(host.textContent).toContain('Discard your changes?');
        const keep = findButton('Keep editing');
        act(() => keep.click());
        expect(host.textContent).not.toContain('Discard your changes?');
        expect(onSubmit).not.toHaveBeenCalled();
        expect(host.querySelector('textarea')).toBe(textarea);
        // The prompt button is replaced, not reused as the submit button.
        expect(findButton('Save note')).not.toBe(keep);
    });

    test('Escape with unchanged text closes at once', () => {
        const onCancel = jest.fn();
        const Harness = () => {
            const [value, setValue] = useState('');
            return (
                <ReaderNoteComposer
                    value={value}
                    onChange={setValue}
                    onSubmit={() => undefined}
                    onCancel={onCancel}
                />
            );
        };
        const host = mount(<Harness />);
        const textarea = noteInput(host);
        act(() =>
            textarea.dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Escape', bubbles: true, cancelable: true }),
            ),
        );
        expect(onCancel).toHaveBeenCalledTimes(1);
    });

    test('Save is a labelled button that shows Saving… and disables while saving', () => {
        const host = mount(
            <ReaderNoteComposer
                value="Words"
                onChange={() => undefined}
                onSubmit={() => undefined}
                onCancel={() => undefined}
                isSaving
            />,
        );
        const save = [...host.querySelectorAll('button')].find((button) =>
            button.textContent?.includes('Saving'),
        )!;
        expect(save).not.toBeUndefined();
        expect((save as HTMLButtonElement).disabled).toBe(true);
        expect(host.textContent).toContain('Cancel');
    });

    test('leaves Shift+Enter to the textarea for an ordinary line break', () => {
        const onSubmit = jest.fn();
        const host = mount(
            <ReaderNoteComposer
                value="First line"
                onChange={() => undefined}
                onSubmit={onSubmit}
                onCancel={() => undefined}
            />,
        );
        const textarea = noteInput(host);
        const event = new KeyboardEvent('keydown', {
            key: 'Enter',
            shiftKey: true,
            bubbles: true,
            cancelable: true,
        });

        act(() => textarea.dispatchEvent(event));

        expect(event.defaultPrevented).toBe(false);
        expect(onSubmit).not.toHaveBeenCalled();
    });
});

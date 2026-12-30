import { act, createRef, useState, type ComponentProps } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeAll, beforeEach, describe, expect, jest, test } from '@jest/globals';
import type { Editor } from '@tiptap/react';
import { ReaderNoteComposer, ReaderNoteContent } from '../ReaderNote';
import { loadReaderNoteField, type ReaderNoteFieldHandle } from '../readerNoteField';

Reflect.set(globalThis, 'IS_REACT_ACT_ENVIRONMENT', true);

let roots: Root[] = [];

beforeAll(async () => {
    // What a page without a layout does not have, and the field asks for.
    Range.prototype.getClientRects = () => [] as unknown as DOMRectList;
    Range.prototype.getBoundingClientRect = () => new DOMRect();
    await loadReaderNoteField();
});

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
    const field = host.querySelector<HTMLElement & { editor: Editor }>('[contenteditable="true"]');
    if (!field) throw new Error('Expected a note input');
    return field;
};

const press = (field: HTMLElement, key: string, more: KeyboardEventInit = {}) => {
    const event = new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true, ...more });
    act(() => {
        field.dispatchEvent(event);
    });
    return event;
};

const write = (field: ReturnType<typeof noteInput>, text: string) =>
    act(() => {
        field.editor.commands.insertContent(text);
    });

const button = (host: HTMLElement, name: string) => {
    const found = [...host.querySelectorAll('button')].find(
        (one) => (one.getAttribute('aria-label') ?? one.textContent?.trim()) === name,
    );
    if (!found) throw new Error(`Expected the button ${name}`);
    return found;
};

/** A form that keeps its text, and says what it is. */
const mountNote = (
    initial: string,
    props: Partial<ComponentProps<typeof ReaderNoteComposer>> = {},
) => {
    const kept = { value: initial };
    const Harness = () => {
        const [value, setValue] = useState(initial);
        kept.value = value;
        return (
            <ReaderNoteComposer
                value={value}
                onChange={setValue}
                onSubmit={() => undefined}
                onCancel={() => undefined}
                {...props}
            />
        );
    };
    const host = mount(<Harness />);
    return { host, kept, field: noteInput(host) };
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
            (one) => one.textContent?.trim() === 'Cancel',
        );
        act(() => cancel!.click());
        expect(onCancel).not.toHaveBeenCalled();
        expect(host.textContent).toContain('Discard your changes?');
    });

    test('keeps the first number of a numbered note list', () => {
        const host = mount(<ReaderNoteContent value={'1984. Great year'} />);
        expect(host.querySelector('ol')?.getAttribute('start')).toBe('1984');
        expect(host.querySelector('li')?.textContent).toBe('Great year');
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

    test('shows the words as they will look, and no signs', () => {
        const { field } = mountNote(
            'A **bold** and *quiet* note\n\n- first\n- ***second***\n5. five',
        );
        expect(field.querySelector('strong')?.textContent).toBe('bold');
        expect(field.querySelector('em')?.textContent).toBe('quiet');
        expect([...field.querySelectorAll('ul li')].map((item) => item.textContent)).toEqual([
            'first',
            'second',
        ]);
        expect(field.querySelector('ol')?.getAttribute('start')).toBe('5');
        expect(field.textContent).not.toContain('*');
        expect(field.getAttribute('role')).toBe('textbox');
        expect(field.getAttribute('aria-label')).toBe('Note');
    });

    test('opening a note changes nothing, and a change that is taken back is none', () => {
        const onCancel = jest.fn();
        const { host, kept, field } = mountNote('+ one\n1) two ', { onCancel });
        expect(kept.value).toBe('+ one\n1) two ');
        write(field, ' and more');
        expect(kept.value).toContain('and more');
        act(() => {
            field.editor.commands.undo();
        });
        expect(kept.value).toBe('- one\n1. two');
        act(() => button(host, 'Cancel').click());
        expect(onCancel).toHaveBeenCalledTimes(1);
    });

    test('the buttons format what is marked, and say what is on', () => {
        const { host, kept, field } = mountNote('plain text');
        expect(button(host, 'Bold').getAttribute('aria-pressed')).toBe('false');
        act(() => {
            field.editor.commands.setTextSelection({ from: 7, to: 11 });
        });
        act(() => button(host, 'Bold').click());
        expect(kept.value).toBe('plain **text**');
        expect(button(host, 'Bold').getAttribute('aria-pressed')).toBe('true');
        act(() => button(host, 'Italic').click());
        expect(kept.value).toBe('plain ***text***');
        act(() => button(host, 'Bold').click());
        act(() => button(host, 'Numbered list').click());
        expect(kept.value).toBe('1. plain *text*');
        act(() => button(host, 'Bulleted list').click());
        expect(kept.value).toBe('- plain *text*');
        act(() => button(host, 'Bulleted list').click());
        expect(kept.value).toBe('plain *text*');
    });

    test('Enter goes on with a list, and ends it on an empty line; Ctrl+Enter saves', () => {
        const onSubmit = jest.fn();
        const { host, kept, field } = mountNote('2. first', { onSubmit });
        act(() => {
            field.editor.commands.focus('end');
        });
        press(field, 'Enter');
        write(field, 'second');
        expect(kept.value).toBe('2. first\n3. second');
        press(field, 'Enter');
        press(field, 'Enter');
        write(field, 'after');
        expect(kept.value).toBe('2. first\n3. second\nafter');
        press(field, 'Enter');
        write(field, 'next');
        expect(kept.value).toBe('2. first\n3. second\nafter\nnext');
        expect(onSubmit).not.toHaveBeenCalled();
        press(field, 'Enter', { ctrlKey: true });
        expect(onSubmit).toHaveBeenCalledTimes(1);
        expect(host.textContent).toMatch(/Enter to save/);
    });

    test('Shift+Enter begins a line as well', () => {
        const { field, kept } = mountNote('one');
        act(() => {
            field.editor.commands.focus('end');
        });
        press(field, 'Enter', { shiftKey: true });
        write(field, 'two');
        expect(kept.value).toBe('one\ntwo');
    });

    /** Puts the cursor before or behind these words. */
    const goTo = (field: ReturnType<typeof noteInput>, words: string, end = false) =>
        act(() => {
            let at = -1;
            field.editor.state.doc.descendants((node, position) => {
                if (node.isText && node.text === words) at = position;
            });
            field.editor.commands.setTextSelection(at + (end ? words.length : 0));
        });

    test.each<[string, string, string, string[]]>([
        [
            'Backspace',
            '- one\n- two\n- three',
            'two',
            ['- one\ntwo\n- three', '- onetwo\n- three', '- ontwo\n- three'],
        ],
        ['Backspace', '- one\n- two\nafter', 'after', ['- one\n- twoafter']],
        ['Backspace', '4. one\n5. two\n6. three', 'two', ['4. one\ntwo\n6. three']],
        ['Backspace', 'zero\n- one', 'one', ['zero\none', 'zeroone']],
        ['Backspace', '- one', 'one', ['one', 'one']],
    ])(
        '%s at the start of a line in %j takes no more than it should',
        (key, note, words, steps) => {
            const { field, kept } = mountNote(note);
            goTo(field, words);
            const seen = steps.map(() => {
                press(field, key);
                return kept.value;
            });
            // The browser takes single letters away, and there is none here.
            expect(seen.slice(0, 2)).toEqual(steps.slice(0, 2));
        },
    );

    test.each<[string, string, string]>([
        ['- one\n- two\n- three', 'one', '- onetwo\n- three'],
        ['zero\n5. one\n6. two', 'zero', 'zeroone\n6. two'],
        ['zero\n- one', 'zero', 'zeroone'],
        ['- one\nafter\nmore', 'one', '- oneafter\nmore'],
        ['one\ntwo', 'two', 'one\ntwo'],
    ])('Delete at the end of a line in %j brings up the next one', (note, words, after) => {
        const { field, kept } = mountNote(note);
        goTo(field, words, true);
        press(field, 'Delete');
        expect(kept.value).toBe(after);
        write(field, '!');
        expect(kept.value).toContain(`${words}!`);
    });

    test('numbers and steps stay as they are when something else changes', () => {
        const note = '24. Dezember\n31. Dezember\n007. James\n- one\n  - under it';
        const { host, field, kept } = mountNote(`${note}\nend`);
        goTo(field, 'end', true);
        write(field, '!');
        expect(kept.value).toBe(`${note}\nend!`);
        goTo(field, 'one');
        act(() => button(host, 'Bulleted list').click());
        expect(kept.value).toBe('24. Dezember\n31. Dezember\n007. James\none\n  - under it\nend!');
    });

    test('words that are marked stay marked when their line leaves a list', () => {
        const { host, field, kept } = mountNote('- zero\n- one two');
        goTo(field, 'one two', true);
        act(() => {
            const { to } = field.editor.state.selection;
            field.editor.commands.setTextSelection({ from: to - 3, to });
        });
        act(() => button(host, 'Bulleted list').click());
        act(() => button(host, 'Bold').click());
        expect(kept.value).toBe('- zero\none **two**');
    });

    test('Ctrl+Enter saves the letter that was typed just before it', () => {
        const saved: string[] = [];
        const Harness = () => {
            const [value, setValue] = useState('');
            return (
                <ReaderNoteComposer
                    value={value}
                    onChange={setValue}
                    onSubmit={() => saved.push(value)}
                    onCancel={() => undefined}
                />
            );
        };
        const field = noteInput(mount(<Harness />));
        act(() => {
            field.editor.commands.insertContent('one');
            field.editor.commands.insertContent('s');
            field.dispatchEvent(
                new KeyboardEvent('keydown', { key: 'Enter', ctrlKey: true, bubbles: true }),
            );
        });
        expect(saved).toEqual(['ones']);
    });

    test('what is said goes behind the marked words, also into a list', async () => {
        const Field = await loadReaderNoteField();
        const handle = createRef<ReaderNoteFieldHandle>();
        const told: string[] = [];
        const host = mount(
            <Field
                ref={handle}
                value={'- one **two**\n- three.'}
                onChange={(value) => told.push(value)}
                onSubmit={() => undefined}
                onEscape={() => undefined}
                focusOnMount={false}
                placeholder=""
                ariaLabel="Note"
                className=""
            />,
        );
        const field = noteInput(host);
        act(() => {
            field.editor.commands.setTextSelection({ from: 3, to: 6 });
        });
        act(() => handle.current?.speak(' and a half '));
        expect(told.pop()).toBe('- one and a half **two**\n- three.');
        act(() => {
            field.editor.commands.selectAll();
        });
        act(() => handle.current?.speak('Four.\nFive.'));
        expect(told.pop()).toBe('- one and a half **two**\n- three. Four. Five.');
    });

    test('Tab leaves the field, also from a list', () => {
        const { field, kept } = mountNote('- one\n- two');
        act(() => {
            field.editor.commands.focus('end');
        });
        expect(press(field, 'Tab').defaultPrevented).toBe(false);
        expect(kept.value).toBe('- one\n- two');
    });

    test('a word that is still being chosen keeps Escape and Enter for itself', () => {
        const onCancel = jest.fn();
        const onSubmit = jest.fn();
        const { field } = mountNote('', { onCancel, onSubmit });
        press(field, 'Escape', { isComposing: true });
        press(field, 'Enter', { isComposing: true, ctrlKey: true });
        expect(onCancel).not.toHaveBeenCalled();
        expect(onSubmit).not.toHaveBeenCalled();
        press(field, 'Escape');
        expect(onCancel).toHaveBeenCalledTimes(1);
    });

    test('dirty text asks before discarding; Keep editing goes back to the text', () => {
        const onCancel = jest.fn();
        const onSubmit = jest.fn();
        const { host, field } = mountNote('Saved words', { onCancel, onSubmit });
        write(field, 'Edited ');
        act(() => button(host, 'Cancel').click());
        expect(onCancel).not.toHaveBeenCalled();
        expect(host.textContent).toContain('Discard your changes?');

        const keep = button(host, 'Keep editing');
        act(() => keep.click());
        expect(host.textContent).not.toContain('Discard your changes?');
        expect(onSubmit).not.toHaveBeenCalled();
        expect(noteInput(host)).toBe(field);
        // The prompt button is replaced, not reused as the submit button.
        expect(button(host, 'Save note')).not.toBe(keep);

        act(() => button(host, 'Cancel').click());
        act(() => button(host, 'Discard').click());
        expect(onCancel).toHaveBeenCalledTimes(1);
    });

    test('an answer of the form that comes late does not undo what was written since', () => {
        const told: string[] = [];
        const props = {
            onChange: (value: string) => told.push(value),
            onSubmit: () => undefined,
            onCancel: () => undefined,
        };
        const host = mount(<ReaderNoteComposer {...props} value="" />);
        const field = noteInput(host);
        write(field, 'a');
        write(field, 'b');
        expect(told).toEqual(['a', 'ab']);
        act(() => roots[0]?.render(<ReaderNoteComposer {...props} value="a" />));
        expect(field.textContent).toBe('ab');
        act(() => roots[0]?.render(<ReaderNoteComposer {...props} value="ab" />));
        act(() => roots[0]?.render(<ReaderNoteComposer {...props} value="a" />));
        expect(field.textContent).toBe('a');
    });

    test('takes the text that the form gives it later', () => {
        const props = {
            onChange: jest.fn(),
            onSubmit: () => undefined,
            onCancel: () => undefined,
        };
        const host = mount(<ReaderNoteComposer {...props} value="One" />);
        act(() => roots[0]?.render(<ReaderNoteComposer {...props} value="- **Two**" />));
        expect(noteInput(host).querySelector('li strong')?.textContent).toBe('Two');
        expect(props.onChange).not.toHaveBeenCalled();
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
        const save = [...host.querySelectorAll('button')].find((one) =>
            one.textContent?.includes('Saving'),
        )!;
        expect(save).not.toBeUndefined();
        expect((save as HTMLButtonElement).disabled).toBe(true);
        expect(host.textContent).toContain('Cancel');
    });
});

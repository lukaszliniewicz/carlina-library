import { afterEach, expect, test } from '@jest/globals';
import { act, StrictMode, useState } from 'react';
import { createRoot } from 'react-dom/client';
import { useReaderAnnotationDraft } from '../useReaderAnnotationDraft';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const mounted: Array<{ root: ReturnType<typeof createRoot>; host: HTMLElement }> = [];
let editor: { value: string; change: (value: string) => void; save: () => () => void };
const mount = (strict = false) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    const entry = { root, host };
    mounted.push(entry);
    const Editor = () => {
        const [value, setValue] = useState('Submitted');
        const draft = useReaderAnnotationDraft();
        editor = {
            value,
            change: (next) => {
                draft.changed();
                setValue(next);
            },
            save: () => {
                const current = draft.capture();
                return () => {
                    if (!current()) return;
                    draft.changed();
                    setValue('');
                };
            },
        };
        return null;
    };
    act(() =>
        root.render(
            strict ? (
                <StrictMode>
                    <Editor />
                </StrictMode>
            ) : (
                <Editor />
            ),
        ),
    );
    return () => {
        act(() => root.unmount());
        mounted.splice(mounted.indexOf(entry), 1);
        host.remove();
    };
};
afterEach(() =>
    act(() => {
        for (const { root, host } of mounted.splice(0)) {
            root.unmount();
            host.remove();
        }
    }),
);

test.each([false, true])('unchanged submitted draft can close once (StrictMode:%s)', (strict) => {
    mount(strict);
    const finish = editor.save();
    act(finish);
    expect(editor.value).toBe('');
    act(() => editor.change('Replacement'));
    act(finish);
    expect(editor.value).toBe('Replacement');
});
test.each(['More text', 'Submitted', ''])(
    'typing, replacing or cancelling a draft retires its submitted lifetime (%s)',
    (next) => {
        mount();
        const finish = editor.save();
        act(() => editor.change('Changed first'));
        act(() => editor.change(next));
        act(finish);
        expect(editor.value).toBe(next);
    },
);
test('an unmounted editor cannot clear a new editor with the same initial text', () => {
    const unmount = mount(true);
    const finish = editor.save();
    unmount();
    mount(true);
    act(finish);
    expect(editor.value).toBe('Submitted');
});

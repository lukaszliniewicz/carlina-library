import { act, type Dispatch, type SetStateAction } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test } from '@jest/globals';
import DynamicFieldRenderer from '../DynamicFieldRenderer';
import { readEditorTypeConfiguration } from '../editorTypeRegistry';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
let root: Root, mount: HTMLDivElement;
beforeEach(() => {
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
});
const field = (label: string): HTMLInputElement | HTMLTextAreaElement => {
    const node = Array.from(mount.querySelectorAll('label')).find(
        (candidate) => candidate.textContent === label,
    );
    if (!node) throw new Error(`Missing metadata label ${label}`);
    return mount.querySelector(`[id="${node.htmlFor}"]`)!;
};
const fill = (node: HTMLInputElement | HTMLTextAreaElement, value: string) => {
    const prototype =
        node instanceof HTMLTextAreaElement
            ? HTMLTextAreaElement.prototype
            : HTMLInputElement.prototype;
    Object.getOwnPropertyDescriptor(prototype, 'value')!.set!.call(node, value);
    node.dispatchEvent(new Event('input', { bubbles: true }));
};
const config = readEditorTypeConfiguration({
    custom_fields: [
        { key: 'left', label: 'First value', type: 'text' },
        { key: 'right', label: 'Second value', type: 'textarea' },
    ],
});

test('batched custom metadata edits compose before the controlled parent commits', () => {
    const original = {
        title: 'Kept title',
        extra_data: {
            left: 'old left',
            right: 'old right',
            opaque: { keep: [0, false, 'native'] },
        },
    };
    let latest = original;
    const update: Dispatch<SetStateAction<typeof original>> = (change) => {
        latest = typeof change === 'function' ? change(latest) : change;
    };
    act(() =>
        root.render(
            <DynamicFieldRenderer config={config} formData={original} setFormData={update} />,
        ),
    );
    act(() => {
        fill(field('First value'), 'new left');
        fill(field('Second value'), 'new right');
    });
    expect(latest).toEqual({
        title: 'Kept title',
        extra_data: { left: 'new left', right: 'new right', opaque: original.extra_data.opaque },
    });
    expect(latest.extra_data.opaque).toBe(original.extra_data.opaque);
});

test('zero and nullable fields render without eager conversion; unavailable values and extensions survive other edits', () => {
    const original = {
        publisher: 'Original publisher',
        extent: 0,
        date_display: null,
        date_end: null,
        versions: [{ id: 9 }],
        extra_data: { counter: 0, complex: { keep: [0, false] }, flag: false },
    };
    let latest = original;
    const update: Dispatch<SetStateAction<typeof original>> = (change) => {
        latest = typeof change === 'function' ? change(latest) : change;
    };
    const fields = readEditorTypeConfiguration({
        fields: {
            publisher: { label: 'Publisher', type: 'text' },
            extent: { label: 'Pages', type: 'number' },
            date_display: { label: 'Publication date', type: 'date' },
            date_end: { label: 'End date', type: 'date' },
            versions: { label: 'Unsupported mapping', type: 'text' },
        },
        custom_fields: [
            { key: 'counter', label: 'Counter', type: 'text' },
            { key: 'complex', label: 'Complex details', type: 'textarea' },
            { key: 'flag', label: 'Flag', type: 'text' },
        ],
    });
    act(() =>
        root.render(
            <DynamicFieldRenderer config={fields} formData={original} setFormData={update} />,
        ),
    );
    expect(field('Pages').value).toBe('0');
    expect(field('Counter').value).toBe('0');
    expect(field('Publication date').type).toBe('text');
    expect(field('End date').type).toBe('text');
    expect(latest).toBe(original);
    expect(field('Complex details').disabled).toBe(true);
    expect(field('Flag').disabled).toBe(true);
    expect(field('Unsupported mapping').disabled).toBe(true);
    expect(mount.textContent).not.toContain('[object Object]');
    const description = field('Complex details').getAttribute('aria-describedby');
    expect(
        Array.from(mount.querySelectorAll('p')).find((node) => node.id === description)
            ?.textContent,
    ).toBe('This field cannot be edited here.');
    act(() => {
        fill(field('Publisher'), 'New publisher');
        fill(field('Counter'), '12');
    });
    expect(latest).toEqual({
        ...original,
        publisher: 'New publisher',
        extra_data: { ...original.extra_data, counter: '12' },
    });
    expect(latest.versions).toBe(original.versions);
    expect(latest.extra_data.complex).toBe(original.extra_data.complex);
});

test.each(['unavailable', 42, false])(
    'an unavailable extension container is retained through mapped edits (%s)',
    (extraData) => {
        const original = { publisher: 'Publisher', extra_data: extraData };
        let latest = original;
        const update: Dispatch<SetStateAction<typeof original>> = (change) => {
            latest = typeof change === 'function' ? change(latest) : change;
        };
        const fields = readEditorTypeConfiguration({
            fields: { publisher: { label: 'Publisher', type: 'text' } },
            custom_fields: [{ key: 'value', label: 'Unavailable details', type: 'text' }],
        });
        act(() =>
            root.render(
                <DynamicFieldRenderer config={fields} formData={original} setFormData={update} />,
            ),
        );
        expect(field('Unavailable details').disabled).toBe(true);
        act(() => fill(field('Publisher'), 'Edited publisher'));
        expect(latest).toEqual({ publisher: 'Edited publisher', extra_data: extraData });
    },
);

test('native indexed/empty extension arrays preserve their unowned entries', () => {
    const original = { extra_data: [0, { opaque: true }] };
    let latest: { extra_data: unknown } = original;
    const fields = readEditorTypeConfiguration({
        custom_fields: [{ key: '0', label: 'Indexed value', type: 'text' }],
    });
    act(() =>
        root.render(
            <DynamicFieldRenderer
                config={fields}
                formData={latest}
                setFormData={(change) => {
                    latest = typeof change === 'function' ? change(latest) : change;
                }}
            />,
        ),
    );
    expect(field('Indexed value').value).toBe('0');
    act(() => fill(field('Indexed value'), '12'));
    expect(latest.extra_data).toEqual({ 0: '12', 1: original.extra_data[1] });
});

test.each([
    { extra: [], expected: '' },
    { extra: [1, 2], expected: '' },
    { extra: { length: 0 }, expected: '0' },
])('only stored JSON entries supply a custom length field ($expected)', ({ extra, expected }) => {
    const fields = readEditorTypeConfiguration({
        custom_fields: [{ key: 'length', label: 'Stored length', type: 'text' }],
    });
    act(() =>
        root.render(
            <DynamicFieldRenderer
                config={fields}
                formData={{ extra_data: extra }}
                setFormData={() => {}}
            />,
        ),
    );
    expect(field('Stored length').value).toBe(expected);
});

import { readEditorTypeConfiguration } from '../editorTypeRegistry';
import { act, useState } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, test } from '@jest/globals';
import DynamicFieldRenderer from '../DynamicFieldRenderer';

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

function DateFields({ initialDate, endDate = '' }: { initialDate: string; endDate?: string }) {
    const [data, setData] = useState({
        date_display: initialDate,
        publisher: '2026-10-12',
        date_end: endDate,
        extent: 0,
    });
    return (
        <>
            <DynamicFieldRenderer
                config={readEditorTypeConfiguration({
                    fields: {
                        date_display: { label: 'Publication date', type: 'date' },
                        publisher: { label: 'Legacy configured date', type: 'date' },
                        date_end: { label: 'End date', type: 'date' },
                        extent: { label: 'Pages', type: 'number' },
                    },
                })}
                formData={data}
                setFormData={setData}
            />
            <output data-testid="stored-date">{data.date_display}</output>
            <output data-testid="stored-end">{data.date_end}</output>
        </>
    );
}

const field = (label: string): HTMLInputElement => {
    const element = Array.from(mount.querySelectorAll('label')).find(
        (candidate) => candidate.textContent === label,
    );
    expect(element).toBeDefined();
    return mount.querySelector<HTMLInputElement>(`[id="${element!.htmlFor}"]`)!;
};

describe('bibliographic date precision', () => {
    test.each(['1983', '1983-05-12', 'Spring 1983'])(
        'the display-date control renders and retains %s',
        (date) => {
            act(() => root.render(<DateFields initialDate={date} />));
            expect(field('Publication date').type).toBe('text');
            expect(field('Publication date').value).toBe(date);
            expect(mount.querySelector('[data-testid="stored-date"]')?.textContent).toBe(date);
            expect(field('Legacy configured date').type).toBe('date');
            expect(field('Legacy configured date').value).toBe('2026-10-12');
        },
    );

    test.each(['2026-10-12', '2026-10-12 16:45:23'])(
        'the explicit endpoint control preserves %s without truncating its time',
        (date) => {
            act(() => root.render(<DateFields initialDate="1983" endDate={date} />));
            const input = field('End date');
            expect(input.type).toBe('text');
            expect(input.value).toBe(date);
            act(() => {
                Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
                    input,
                    '',
                );
                input.dispatchEvent(new Event('input', { bubbles: true }));
            });
            expect(mount.querySelector('[data-testid="stored-end"]')?.textContent).toBe('');
            expect(field('Publication date').value).toBe('1983');
            expect(field('Legacy configured date').value).toBe('2026-10-12');
        },
    );

    test('editing a year preserves it as a year and numeric zero remains visible', () => {
        act(() => root.render(<DateFields initialDate="1983" />));
        const input = field('Publication date');
        act(() => {
            Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
                input,
                '1984',
            );
            input.dispatchEvent(new Event('input', { bubbles: true }));
        });
        expect(input.value).toBe('1984');
        expect(mount.querySelector('[data-testid="stored-date"]')?.textContent).toBe('1984');
        expect(field('Pages').value).toBe('0');
    });
});

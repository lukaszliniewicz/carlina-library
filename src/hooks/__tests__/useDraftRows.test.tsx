import { act, useState } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { useDraftRows } from '../useDraftRows';
import { draftRowKey, inheritDraftRow } from '../../utils/draftRowIdentity';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
interface Row {
    id?: number;
    title: string;
    file?: number;
}
let root: Root | null;
let host: HTMLDivElement;
let currentRows: Row[];
let writer: ReturnType<typeof useDraftRows<Row>> | undefined;
let replace: ((rows: Row[]) => void) | undefined;
let refuse: boolean;
const published = jest.fn<(rows: Row[]) => void>();
function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing draft fixture value');
    return value;
}
const draft = () => required(writer);
const mount = (initial: Row[]) => {
    const Harness = () => {
        const [rows, setRows] = useState(initial);
        currentRows = rows;
        replace = setRows;
        writer = useDraftRows(rows, (next) => {
            if (refuse) throw new Error('Fixture callback refused');
            published(next);
            setRows(next);
        });
        return (
            <>
                {rows.map((row) => (
                    <input key={draftRowKey(row)} value={row.title} readOnly />
                ))}
            </>
        );
    };
    act(() => root?.render(<Harness />));
};
beforeEach(() => {
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
    writer = undefined;
    replace = undefined;
    refuse = false;
    published.mockReset();
});
afterEach(() => {
    act(() => root?.unmount());
    host.remove();
});

test('unsaved twins and even equal saved IDs retain separate local identities outside JSON', () => {
    const a = { title: '', id: 7 };
    const b = { title: '', id: 7 };
    expect(draftRowKey(a)).not.toBe(draftRowKey(b));
    expect(draftRowKey(a)).toBe(draftRowKey(a));
    const projection = inheritDraftRow(a, { ...a, title: 'Projected' });
    expect(draftRowKey(projection)).toBe(draftRowKey(a));
    expect(JSON.parse(JSON.stringify(projection))).toEqual({ title: 'Projected', id: 7 });
    expect(Object.getOwnPropertySymbols(projection)).toEqual([]);
});

test('batched completions and local edits compose against current logical rows', () => {
    const a = { title: '' };
    const b = { title: '' };
    mount([a, b]);
    const update = draft().update;
    act(() => {
        update(a, { title: 'Edited' });
        update(b, { file: 42 });
        update(a, (row) => ({ title: row.title + ' title', file: 41 }));
    });
    expect(currentRows).toEqual([
        { title: 'Edited title', file: 41 },
        { title: '', file: 42 },
    ]);
    expect(draft().current(a)).toBe(currentRows[0]);
    expect(draft().current(b)).toBe(currentRows[1]);
});

test('reordering preserves native input instances, focus and an old completion target', () => {
    const a = { title: 'A' };
    const b = { title: 'B' };
    mount([a, b]);
    const node = required(host.querySelector<HTMLInputElement>('input') ?? undefined);
    node.focus();
    act(() => {
        draft().move(draftRowKey(a), draftRowKey(b));
    });
    expect(node.ownerDocument.activeElement).toBe(node);
    expect(host.querySelectorAll('input').item(1)).toBe(node);
    act(() => {
        draft().update(a, { file: 41 });
    });
    expect(currentRows).toEqual([{ title: 'B' }, { title: 'A', file: 41 }]);
});

test('removed targets and missing hover keys cannot fabricate or replace another row', () => {
    const a = { title: 'A' };
    const b = { title: 'B' };
    mount([a, b]);
    act(() => {
        draft().remove(a);
    });
    const calls = published.mock.calls.length;
    expect(draft().update(a, { file: 41 })).toBe(false);
    expect(draft().remove(a)).toBe(false);
    expect(draft().move(draftRowKey(b), 'missing')).toBe(false);
    expect(draft().move('missing', draftRowKey(b))).toBe(false);
    expect(currentRows).toEqual([b]);
    expect(published).toHaveBeenCalledTimes(calls);
});

test('an external replacement with the same saved ID invalidates its previous target', () => {
    const a = { id: 7, title: 'A' };
    mount([a]);
    const replacement = { ...a, title: 'Replacement' };
    act(() => required(replace)([replacement]));
    expect(draft().current(a)).toBeUndefined();
    expect(draft().update(a, { file: 41 })).toBe(false);
    expect(currentRows).toEqual([replacement]);
});

test('a refused parent callback restores only local bookkeeping and can be corrected explicitly', () => {
    const a = { title: 'A' };
    mount([a]);
    refuse = true;
    expect(() => draft().update(a, { title: 'Refused' })).toThrow('Fixture callback refused');
    expect(draft().current(a)).toBe(a);
    expect(currentRows).toEqual([a]);
    refuse = false;
    act(() => {
        draft().update(a, { title: 'Accepted' });
    });
    expect(currentRows).toEqual([{ title: 'Accepted' }]);
});

test('unmount closes the old writer without calling its parent', () => {
    const a = { title: 'A' };
    mount([a]);
    const old = draft();
    act(() => root?.unmount());
    root = null;
    expect(old.update(a, { file: 41 })).toBe(false);
    expect(old.append({ title: 'Late' })).toBe(false);
    expect(old.current(a)).toBeUndefined();
    expect(published).not.toHaveBeenCalled();
});

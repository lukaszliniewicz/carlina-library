import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act, useState } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { useDelayedAnnotationDeletion } from '../useDelayedAnnotationDeletion';

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing delayed-deletion fixture value.');
    return value;
}

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

interface Row {
    id: number;
}

const commitDeletion = jest.fn<(item: Row) => Promise<void>>();
const onHide = jest.fn<(item: Row) => void>();
const onRestore = jest.fn<(item: Row) => void>();
const onFailure = jest.fn<(item: Row) => void>();
const onFlushOnLeave = jest.fn<(item: Row) => void>();
let shown: Array<{ message: string; onUndo: () => void; onExpire: () => void }> = [];

let root: Root;
let host: HTMLDivElement;
const mounted: Array<{ root: Root; host: HTMLElement }> = [];

const mount = () => {
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
    mounted.push({ root, host });
    let latest: ReturnType<typeof useDelayedAnnotationDeletion<Row>> | undefined;
    const Harness = () => {
        latest = useDelayedAnnotationDeletion<Row>({
            commitDeletion,
            onHide,
            onRestore,
            onFailure,
            onFlushOnLeave,
            showUndoToast: (message, onUndo, onExpire) => {
                shown = [...shown, { message, onUndo, onExpire }];
            },
            messageFor: (item) => `Deleted ${item.id}`,
        });
        return null;
    };
    act(() => root.render(<Harness />));
    return { latest: () => required(latest) };
};

beforeEach(() => {
    jest.useFakeTimers();
    shown = [];
    commitDeletion.mockReset().mockResolvedValue(undefined);
    onHide.mockClear();
    onRestore.mockClear();
    onFailure.mockClear();
    onFlushOnLeave.mockClear();
});
afterEach(() => {
    for (const entry of mounted.splice(0)) {
        act(() => entry.root.unmount());
        entry.host.remove();
    }
    jest.useRealTimers();
});

test('hides first, and Undo restores without committing', async () => {
    const view = mount();
    const row = { id: 7 };
    act(() => view.latest().deleteWithUndo(row));
    expect(onHide).toHaveBeenCalledWith(row);
    expect(shown).toHaveLength(1);
    expect(required(shown[0]).message).toBe('Deleted 7');
    act(() => required(shown[0]).onUndo());
    expect(onRestore).toHaveBeenCalledWith(row);
    expect(commitDeletion).not.toHaveBeenCalled();
    // Expiry after Undo commits nothing.
    await act(async () => required(shown[0]).onExpire());
    expect(commitDeletion).not.toHaveBeenCalled();
});

test('expiry commits the deletion', async () => {
    const view = mount();
    const row = { id: 8 };
    act(() => view.latest().deleteWithUndo(row));
    await act(async () => required(shown[0]).onExpire());
    expect(commitDeletion).toHaveBeenCalledWith(row);
    expect(onFailure).not.toHaveBeenCalled();
});

test('a failed commit restores through onFailure', async () => {
    commitDeletion.mockRejectedValueOnce(new Error('synthetic failure'));
    const view = mount();
    const row = { id: 9 };
    act(() => view.latest().deleteWithUndo(row));
    await act(async () => required(shown[0]).onExpire());
    expect(onFailure).toHaveBeenCalledWith(row);
    expect(onRestore).not.toHaveBeenCalled();
});

test('starting a second deletion commits the waiting one first', async () => {
    const view = mount();
    const first = { id: 10 };
    const second = { id: 11 };
    act(() => view.latest().deleteWithUndo(first));
    act(() => view.latest().deleteWithUndo(second));
    expect(commitDeletion).toHaveBeenCalledWith(first);
    expect(onHide).toHaveBeenCalledWith(second);
    await act(async () => required(shown[1]).onExpire());
    expect(commitDeletion).toHaveBeenCalledWith(second);
});

test('page hide flushes the waiting deletion without committing through the promise path', async () => {
    const view = mount();
    const row = { id: 12 };
    act(() => view.latest().deleteWithUndo(row));
    act(() => {
        document.dispatchEvent(new Event('visibilitychange'));
    });
    // visibilitychange only flushes when hidden; pagehide always does.
    act(() => {
        window.dispatchEvent(new Event('pagehide'));
    });
    expect(onFlushOnLeave).toHaveBeenCalledWith(row);
    await act(async () => required(shown[0]).onExpire());
    expect(commitDeletion).not.toHaveBeenCalled();
});

test('a session change flushes the waiting deletion with its hide-time handler', async () => {
    const firstFlush = jest.fn<(item: Row) => void>();
    const secondFlush = jest.fn<(item: Row) => void>();
    let setSession: (value: number) => void = () => undefined;
    let deleteWithUndo: ((item: Row) => void) | undefined;
    const Harness = () => {
        const [session, setSessionState] = useState(1);
        setSession = setSessionState;
        deleteWithUndo = useDelayedAnnotationDeletion<Row>({
            commitDeletion,
            onHide,
            onRestore,
            onFailure,
            onFlushOnLeave: session === 1 ? firstFlush : secondFlush,
            showUndoToast: () => undefined,
            messageFor: (item) => `Deleted ${item.id}`,
            sessionKey: session,
        }).deleteWithUndo;
        return null;
    };
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
    mounted.push({ root, host });
    act(() => root.render(<Harness />));
    const row = { id: 21 };
    act(() => required(deleteWithUndo)(row));
    act(() => setSession(2));
    expect(firstFlush).toHaveBeenCalledWith(row);
    expect(secondFlush).not.toHaveBeenCalled();
    expect(commitDeletion).not.toHaveBeenCalled();
});

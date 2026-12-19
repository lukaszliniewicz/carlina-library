import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { BrowserRouter } from 'react-router-dom';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { useEditorLeaveGuard } from '../useEditorLeaveGuard';
import type { ConfirmOptions } from '../../../contexts/NotificationsContext';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let host: HTMLDivElement;
let root: Root;
let confirm: (options: ConfirmOptions) => Promise<boolean>;
let currentScope: { current: string | null };
let guard: ReturnType<typeof useEditorLeaveGuard>;
function Harness() {
    guard = useEditorLeaveGuard({
        confirm,
        editorScope: 'scope-a',
        currentEditorScope: currentScope,
    });
    return null;
}
const render = () =>
    act(async () => {
        root.render(
            <BrowserRouter>
                <Harness />
            </BrowserRouter>,
        );
    });
const beforeUnload = () => {
    const event = new Event('beforeunload', { cancelable: true });
    window.dispatchEvent(event);
    return event;
};
const flush = () =>
    act(async () => {
        for (let round = 0; round < 6; round++)
            await new Promise((resolve) => setTimeout(resolve, 0));
    });
beforeEach(() => {
    confirm = jest.fn(async () => true);
    currentScope = { current: 'scope-a' };
    window.history.replaceState({ idx: 0 }, '', '/library/');
    window.history.pushState({ idx: 1 }, '', '/library/item/1');
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    window.history.replaceState({ idx: 0 }, '', '/');
});

test('a clean draft leaves without confirmation and registers no unload handler', async () => {
    await render();
    const leave = jest.fn();
    await act(async () => guard.leaveEditor(leave));
    expect(leave).toHaveBeenCalledTimes(1);
    expect(confirm).not.toHaveBeenCalled();
    expect(beforeUnload().defaultPrevented).toBe(false);
});

test('dirty drafts prompt before unload, keep on refusal, leave on confirmation and clear after save', async () => {
    await render();
    act(() => guard.markDirty());
    expect(beforeUnload().defaultPrevented).toBe(true);
    confirm = jest.fn(async () => false);
    await render();
    const refused = jest.fn();
    await act(async () => guard.leaveEditor(refused));
    expect(refused).not.toHaveBeenCalled();
    expect(confirm).toHaveBeenCalledWith({
        title: 'Discard unsaved changes?',
        message: 'You have unsaved changes. Leave this item and discard your draft?',
        confirmLabel: 'Discard changes',
        cancelLabel: 'Keep editing',
        destructive: true,
    });
    confirm = jest.fn(async () => true);
    await render();
    const accepted = jest.fn();
    await act(async () => guard.leaveEditor(accepted));
    expect(accepted).toHaveBeenCalledTimes(1);
    act(() => guard.clearDirty());
    expect(beforeUnload().defaultPrevented).toBe(false);
});

test('a missing or failing confirmation and a changed scope fail closed', async () => {
    await render();
    act(() => guard.markDirty());
    confirm = undefined as unknown as typeof confirm;
    await render();
    const first = jest.fn();
    await act(async () => guard.leaveEditor(first));
    expect(first).not.toHaveBeenCalled();

    confirm = jest.fn(async () => {
        throw new Error('dialog unavailable');
    });
    await render();
    const second = jest.fn();
    await act(async () => guard.leaveEditor(second));
    expect(second).not.toHaveBeenCalled();

    confirm = jest.fn(async () => {
        currentScope.current = 'scope-b';
        return true;
    });
    await render();
    const third = jest.fn();
    await act(async () => guard.leaveEditor(third));
    expect(third).not.toHaveBeenCalled();
});

test('browser Back asks once for a dirty draft and keeps the entry on refusal', async () => {
    await render();
    act(() => guard.markDirty());
    confirm = jest.fn(async () => false);
    await render();
    await act(async () => {
        window.history.back();
        await new Promise((resolve) => setTimeout(resolve, 0));
    });
    await flush();
    expect(confirm).toHaveBeenCalledTimes(1);
    expect(window.location.pathname).toBe('/library/item/1');
});

test('browser Back leaves the editor once the person agrees', async () => {
    await render();
    act(() => guard.markDirty());
    confirm = jest.fn(async () => true);
    await render();
    await act(async () => {
        window.history.back();
        await new Promise((resolve) => setTimeout(resolve, 0));
    });
    await flush();
    expect(confirm).toHaveBeenCalledTimes(1);
    expect(window.location.pathname).toBe('/library/');
});

test('a leave consent that led nowhere does not skip the next Back prompt', async () => {
    await render();
    act(() => guard.markDirty());
    confirm = jest.fn(async () => true);
    await render();
    await act(async () => {
        await guard.leaveEditor(() => undefined);
        await new Promise((resolve) => setTimeout(resolve, 300));
    });
    confirm = jest.fn(async () => false);
    await render();
    await act(async () => {
        window.history.back();
        await new Promise((resolve) => setTimeout(resolve, 0));
    });
    await flush();
    expect(confirm).toHaveBeenCalledTimes(1);
    expect(window.location.pathname).toBe('/library/item/1');
});

test('a leave already confirmed by the editor button is not asked about twice', async () => {
    await render();
    act(() => guard.markDirty());
    confirm = jest.fn(async () => true);
    await render();
    await act(async () => {
        await guard.leaveEditor(() => window.history.back());
    });
    await flush();
    expect(confirm).toHaveBeenCalledTimes(1);
    expect(window.location.pathname).toBe('/library/');
});

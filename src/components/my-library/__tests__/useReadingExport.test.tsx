import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { ReadingExportRequest, useReadingExport } from '../useReadingExport';

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing useReadingExport fixture value.');
    return value;
}

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
type Options = Parameters<typeof useReadingExport>[0];
const mounted: Array<{ root: ReturnType<typeof createRoot>; host: HTMLElement }> = [];
let workspaceCurrent = true;
const captureReadGuard = () => () => workspaceCurrent;
const defaults: Options = { contextKey: 'all/recent', enabled: true, captureReadGuard };
beforeEach(() => {
    workspaceCurrent = true;
    jest.useFakeTimers();
});
afterEach(() => {
    for (const { root, host } of mounted.splice(0)) {
        act(() => root.unmount());
        host.remove();
    }
    jest.useRealTimers();
});
const mount = (initial = defaults) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    mounted.push({ root, host });
    let latest: ReturnType<typeof useReadingExport> | undefined;
    const observations: Array<ReturnType<typeof useReadingExport>> = [];
    const Harness = (options: Options) => {
        latest = useReadingExport(options);
        observations.push(latest);
        return <p>{latest.isPreparing ? 'Preparing' : latest.copied ? 'Copied' : 'Ready'}</p>;
    };
    const render = (options: Options) => act(() => root.render(<Harness {...options} />));
    render(initial);
    return { root, host, render, observations, latest: () => required(latest) };
};
const begin = (view: ReturnType<typeof mount>) => {
    const holder: { request: ReadingExportRequest | null } = { request: null };
    act(() => {
        holder.request = view.latest().begin();
    });
    if (!holder.request) throw new Error('Expected an admitted export request.');
    return holder.request;
};

test('only one preparation can run and old completion cannot finish its replacement', () => {
    const view = mount();
    const first = begin(view);
    act(() => expect(view.latest().begin()).toBeNull());
    expect(view.host.textContent).toBe('Preparing');
    act(() => first.finish());
    const second = begin(view);
    expect(first.signal.aborted).toBe(true);
    act(() => {
        first.finish();
        first.markCopied();
    });
    expect(view.host.textContent).toBe('Preparing');
    expect(second.isCurrent()).toBe(true);
});

test.each<Partial<Options>>([
    { contextKey: 'changed-filter/recent' },
    { enabled: false },
    { captureReadGuard: () => () => true },
])('context replacement cancels transport and invalidates old callbacks', (change) => {
    const view = mount();
    const oldBegin = view.latest().begin;
    const request = begin(view);
    view.render({ ...defaults, ...change });
    expect(request.signal.aborted).toBe(true);
    expect(request.isCurrent()).toBe(false);
    act(() => {
        request.finish();
        request.markCopied();
    });
    expect(view.host.textContent).toBe('Ready');
    const current: { request: ReadingExportRequest | null } = { request: null };
    act(() => {
        current.request = view.latest().begin();
    });
    expect(current.request === null).toBe(change.enabled === false);
    act(() => current.request?.finish());
    act(() => expect(oldBegin()).toBeNull());
    expect(current.request?.isCurrent() ?? false).toBe(change.enabled !== false);
});

test('workspace authority invalidation and unmount deny output immediately', () => {
    const view = mount();
    const request = begin(view);
    workspaceCurrent = false;
    expect(request.isCurrent()).toBe(false);
    act(() => request.markCopied());
    expect(view.latest().copied).toBe(false);
    act(() => view.root.unmount());
    expect(request.signal.aborted).toBe(true);
});

test('disabled or unready workspaces cannot start an export', () => {
    const view = mount({ ...defaults, enabled: false });
    expect(view.latest().begin()).toBeNull();
    view.render(defaults);
    workspaceCurrent = false;
    expect(view.latest().begin()).toBeNull();
});

test.each(['preparing', 'copied'])(
    'a new completed-load authority hides old %s feedback on its first render',
    (status) => {
        const view = mount();
        const request = begin(view);
        if (status === 'copied') act(() => request.markCopied());
        const before = view.observations.length;
        view.render({ ...defaults, captureReadGuard: () => () => true });
        expect(required(view.observations[before]).isPreparing).toBe(false);
        expect(required(view.observations[before]).copied).toBe(false);
    },
);

test('copy feedback expires in its own request and timers are cleared on replacement', () => {
    const view = mount();
    const first = begin(view);
    act(() => {
        first.markCopied();
        first.finish();
        jest.advanceTimersByTime(1500);
    });
    expect(view.latest().copied).toBe(true);
    const second = begin(view);
    act(() => {
        second.markCopied();
        second.finish();
        jest.advanceTimersByTime(500);
    });
    expect(view.latest().copied).toBe(true);
    act(() => jest.advanceTimersByTime(1500));
    expect(view.latest().copied).toBe(false);
    view.render({ ...defaults, contextKey: 'new-filter' });
    expect(jest.getTimerCount()).toBe(0);
});

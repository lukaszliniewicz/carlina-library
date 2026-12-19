import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import apiFetch from '@wordpress/api-fetch';
import { ReadingAnnotationChange, useReadingAnnotationSave } from '../useReadingAnnotationSave';
import { ReadingAnnotation } from '../workspaceRecords';

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing useReadingAnnotationSave fixture value.');
    return value;
}

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
type Options = Parameters<typeof useReadingAnnotationSave>[0];
const fetchMock =
    jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
const onUpdated = jest.fn<(annotations: ReadingAnnotation[]) => void>();
const onFailure = jest.fn<() => void>();
const onSaved = jest.fn<() => void>();
const reload = jest.fn<() => Promise<void>>();
let workspaceCurrent = true;
const captureReadGuard = () => () => workspaceCurrent;
const defaults: Options = { enabled: true, captureReadGuard, onUpdated, onFailure, reload };
const annotation: ReadingAnnotation = {
    id: 1,
    item_id: 2,
    version_id: 3,
    format: 'pdf',
    annotation_type: 'note',
    locator: null,
    note: null,
    created_at: '2026-10-16 12:00:00',
    updated_at: '2026-10-16 12:00:00',
};
const mounted: Array<{ root: ReturnType<typeof createRoot>; host: HTMLElement }> = [];
const mount = (initial = defaults) => {
    const host = document.createElement('div');
    document.body.appendChild(host);
    const root = createRoot(host);
    const entry = { root, host };
    mounted.push(entry);
    let latest: ReturnType<typeof useReadingAnnotationSave> | undefined;
    const Harness = (options: Options) => {
        latest = useReadingAnnotationSave(options);
        return <p>{latest.savingId ?? 'ready'}</p>;
    };
    const render = (options: Options) => act(() => root.render(<Harness {...options} />));
    render(initial);
    return {
        render,
        latest: () => required(latest),
        unmount: () => {
            act(() => root.unmount());
            mounted.splice(mounted.indexOf(entry), 1);
            host.remove();
        },
    };
};
beforeEach(() => {
    workspaceCurrent = true;
    fetchMock.mockReset().mockResolvedValue({ ...annotation, note: 'Server value' });
    onUpdated.mockReset();
    onFailure.mockReset();
    onSaved.mockReset();
    reload.mockReset().mockResolvedValue(undefined);
});
afterEach(() => {
    for (const { root, host } of mounted.splice(0)) {
        act(() => root.unmount());
        host.remove();
    }
});

test.each<ReadingAnnotationChange>([
    { field: 'note', value: '' },
    { field: 'citation_text', value: 'Citation' },
    { field: 'tags', value: [] },
])(
    'saves only the admitted field, commits server values, then refreshes paging',
    async (change) => {
        const view = mount();
        await act(async () => view.latest().save(annotation, change, onSaved));
        expect(required(fetchMock.mock.calls[0])[0]).toEqual(
            expect.objectContaining({
                path: 'reader/annotations/1',
                method: 'PUT',
                data: { [change.field]: change.value },
            }),
        );
        expect(onUpdated).toHaveBeenCalledWith([{ ...annotation, note: 'Server value' }]);
        expect(onSaved).toHaveBeenCalledTimes(1);
        expect(reload).toHaveBeenCalledTimes(1);
        expect(required(onUpdated.mock.invocationCallOrder[0])).toBeLessThan(
            required(onSaved.mock.invocationCallOrder[0]),
        );
        expect(required(onSaved.mock.invocationCallOrder[0])).toBeLessThan(
            required(reload.mock.invocationCallOrder[0]),
        );
        expect(view.latest().savingId).toBeNull();
    },
);

test.each([{ id: 99 }, { item_id: 99 }, { version_id: 99 }, { note: {} }])(
    'refuses mismatched or malformed postimages without completing the editor',
    async (change) => {
        fetchMock.mockResolvedValueOnce({ ...annotation, ...change });
        const view = mount();
        await act(async () =>
            view.latest().save(annotation, { field: 'note', value: 'Draft' }, onSaved),
        );
        expect(onUpdated).not.toHaveBeenCalled();
        expect(onSaved).not.toHaveBeenCalled();
        expect(onFailure).toHaveBeenCalledTimes(1);
        expect(reload).toHaveBeenCalledTimes(1);
        expect(view.latest().savingId).toBeNull();
    },
);

test('one save can be pending through server settlement and refresh', async () => {
    let resolveSave: (value: unknown) => void = () => undefined;
    let resolveReload: () => void = () => undefined;
    fetchMock.mockImplementationOnce(() => new Promise((resolve) => (resolveSave = resolve)));
    reload.mockImplementationOnce(() => new Promise((resolve) => (resolveReload = resolve)));
    const view = mount();
    act(() => {
        void view.latest().save(annotation, { field: 'note', value: 'Draft' }, onSaved);
        void view.latest().save(annotation, { field: 'tags', value: ['Other'] }, onSaved);
    });
    expect(fetchMock).toHaveBeenCalledTimes(1);
    await act(async () => resolveSave(annotation));
    expect(view.latest().savingId).toBe(1);
    expect(reload).toHaveBeenCalledTimes(1);
    await act(async () => resolveReload());
    expect(view.latest().savingId).toBeNull();
});

test('workspace replacement aborts and refuses late writes while a newer save is pending', async () => {
    const pending: Array<(value: unknown) => void> = [];
    fetchMock.mockImplementation(() => new Promise((resolve) => pending.push(resolve)));
    const view = mount();
    const oldSave = view.latest().save;
    act(() => void oldSave(annotation, { field: 'note', value: 'Old' }, onSaved));
    const signal = required(fetchMock.mock.calls[0])[0].signal;
    view.render({ ...defaults, captureReadGuard: () => () => true });
    expect(signal?.aborted).toBe(true);
    act(() => {
        void oldSave(annotation, { field: 'note', value: 'Old' }, onSaved);
        void view.latest().save(annotation, { field: 'note', value: 'New' }, onSaved);
    });
    expect(fetchMock).toHaveBeenCalledTimes(2);
    await act(async () => required(pending[0])({ privateDiagnostic: 'Malformed old response' }));
    expect(view.latest().savingId).toBe(1);
    expect(onFailure).not.toHaveBeenCalled();
    expect(onUpdated).not.toHaveBeenCalled();
    expect(reload).not.toHaveBeenCalled();
    await act(async () => required(pending[1])(annotation));
    expect(onUpdated).toHaveBeenCalledTimes(1);
    expect(onSaved).toHaveBeenCalledTimes(1);
});

test('disabled and revoked workspaces cannot save; unmount cancels ignored-abort responses', async () => {
    const view = mount({ ...defaults, enabled: false });
    await act(async () =>
        view.latest().save(annotation, { field: 'note', value: 'Draft' }, onSaved),
    );
    view.render(defaults);
    workspaceCurrent = false;
    await act(async () =>
        view.latest().save(annotation, { field: 'note', value: 'Draft' }, onSaved),
    );
    expect(fetchMock).not.toHaveBeenCalled();
    workspaceCurrent = true;
    let resolveSave: (value: unknown) => void = () => undefined;
    fetchMock.mockImplementationOnce(() => new Promise((resolve) => (resolveSave = resolve)));
    act(() => void view.latest().save(annotation, { field: 'note', value: 'Draft' }, onSaved));
    const signal = required(fetchMock.mock.calls[0])[0].signal;
    view.unmount();
    expect(signal?.aborted).toBe(true);
    await act(async () => resolveSave(annotation));
    expect(onUpdated).not.toHaveBeenCalled();
    expect(onSaved).not.toHaveBeenCalled();
});

test('revoking workspace authority stops queued tag writes and refuses their late effects', async () => {
    const pending: Array<(value: unknown) => void> = [];
    fetchMock.mockImplementation(() => new Promise((resolve) => pending.push(resolve)));
    const view = mount();
    const targets = Array.from({ length: 6 }, (_, index) => ({
        annotation: { ...annotation, id: index + 1 },
        tags: ['topic'],
    }));
    act(() => void view.latest().tagMany(targets, onSaved));
    expect(fetchMock).toHaveBeenCalledTimes(4);
    expect(view.latest().isTagging).toBe(true);
    workspaceCurrent = false;
    await act(async () => pending.forEach((resolve) => resolve({ malformed: true })));
    expect(fetchMock).toHaveBeenCalledTimes(4);
    expect(onUpdated).not.toHaveBeenCalled();
    expect(onSaved).not.toHaveBeenCalled();
    expect(onFailure).not.toHaveBeenCalled();
    expect(reload).not.toHaveBeenCalled();
    // The revoked guard stops the effects, not the release of the editor state.
    expect(view.latest().isTagging).toBe(false);
    view.render({ ...defaults, enabled: false });
    expect(view.latest().isTagging).toBe(false);
});

import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import { useItemReaderState } from '../useItemReaderState';

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const fetchMock =
    jest.mocked<(options: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
type State = ReturnType<typeof useItemReaderState>;
let latest: State | undefined;
const Harness = () => {
    latest = useItemReaderState(9, 7, true);
    return <p>{latest.status}</p>;
};
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;
const progress = {
    id: 1,
    user_id: 7,
    item_id: 9,
    version_id: 41,
    format: 'pdf',
    locator: {},
    progress_percent: 12,
    last_read_at: '',
    created_at: '',
    updated_at: '',
};
beforeEach(() => {
    latest = undefined;
    fetchMock.mockReset();
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

test('a failed read is reported as an error and its retry reads again', async () => {
    let progressReads = 0;
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/progress')) {
            progressReads++;
            if (progressReads === 1) throw new Error('private diagnostic');
            return progress;
        }
        return [9];
    });
    await act(async () => root.render(<Harness />));
    expect(latest?.status).toBe('error');
    expect(latest?.progress).toBeNull();
    expect(latest?.progressFailed).toBe(true);
    expect(latest?.savedFailed).toBe(false);
    act(() => latest?.retry());
    await act(async () => {});
    expect(progressReads).toBe(2);
    expect(latest?.status).toBe('ready');
    expect(latest?.progress).toMatchObject({ id: 1 });
    expect(latest?.saved).toBe(true);
});

test('a failed saved-state read stays unknown instead of guessing false', async () => {
    fetchMock.mockImplementation(async ({ path }) => {
        if (String(path).startsWith('reader/progress')) return null;
        throw new Error('private diagnostic');
    });
    await act(async () => root.render(<Harness />));
    expect(latest?.status).toBe('error');
    expect(latest?.saved).toBeNull();
    expect(latest?.savedFailed).toBe(true);
    expect(latest?.progressFailed).toBe(false);
});

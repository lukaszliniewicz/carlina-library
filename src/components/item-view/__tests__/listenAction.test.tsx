import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { MemoryRouter } from 'react-router-dom';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import type { ActionRecording } from '../itemActionFiles';
import ListenAction from '../ListenAction';

const mockPaths: string[] = [];
const mockHeaders: unknown[] = [];
let mockAnswer: () => Promise<unknown>;
jest.mock('@wordpress/api-fetch', () => ({
    __esModule: true,
    default: ({ path, headers }: { path: string; headers?: unknown }) => {
        mockPaths.push(path);
        mockHeaders.push(headers);
        return mockAnswer();
    },
}));

const recordings = [{ id: 51 }, { id: 52 }] as unknown as ActionRecording[];
const long = { id: 53, seconds: 43470 } as unknown as ActionRecording;
const [usual] = recordings as [ActionRecording];
const place = {
    id: 1,
    user_id: 5,
    item_id: 9,
    version_id: 52,
    format: 'audio',
    locator: { format: 'audio', seconds: 3725, duration: 7450 },
    progress_percent: 50,
    last_read_at: '2026-12-26 10:00:00',
    created_at: '2026-12-26 10:00:00',
    updated_at: '2026-12-26 10:00:00',
};
const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
let host: HTMLDivElement;
let root: Root;
beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    mockPaths.length = 0;
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});
const render = async (userId: number, shareToken = '', recording = usual) => {
    await act(async () => {
        root.render(
            <MemoryRouter>
                <ListenAction
                    itemId={9}
                    recording={recording}
                    recordings={recordings}
                    userId={userId}
                    shareToken={shareToken}
                    beside={false}
                />
            </MemoryRouter>,
        );
        await Promise.resolve();
    });
    const link = host.querySelector('a');
    return [link?.getAttribute('href'), link?.textContent];
};

it('goes on in the recording that somebody was last in', async () => {
    mockAnswer = async () => place;
    expect(await render(5)).toEqual(['/listen/52', 'Continue listening · 1:02:05']);
    expect(mockPaths).toEqual(['reader/progress?item_id=9&with_recordings=1']);
});

it('asks with the permission of a share link', async () => {
    mockAnswer = async () => place;
    expect((await render(5, 'shared'))[1]).toBe('Continue listening · 1:02:05');
    expect(mockHeaders.at(-1)).toEqual({ 'X-Free-Library-Share-Token': 'shared' });
});

it('offers the usual recording without a place, without an answer, and to a visitor', async () => {
    mockAnswer = async () => null;
    expect(await render(5)).toEqual(['/listen/51', 'Listen']);
    mockAnswer = async () => Promise.reject(new Error('no'));
    expect(await render(6)).toEqual(['/listen/51', 'Listen']);
    mockPaths.length = 0;
    expect(await render(0)).toEqual(['/listen/51', 'Listen']);
    expect(mockPaths).toEqual([]);
});

it('says how long a recording is', async () => {
    expect(await render(0, '', long)).toEqual(['/listen/53', 'Listen · 12 h 5 min']);
});

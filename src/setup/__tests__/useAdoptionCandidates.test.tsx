import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { useAdoptionCandidates } from '../useAdoptionCandidates';
import type { SetupApiClient } from '../types';

Reflect.set(globalThis, 'IS_REACT_ACT_ENVIRONMENT', true);

type Candidates = ReturnType<typeof useAdoptionCandidates>;

let root: Root;
let host: HTMLDivElement;
let latest: Candidates | undefined;

const isCurrent = () => true;

const Harness = ({ client }: { client: SetupApiClient }) => {
    latest = useAdoptionCandidates({
        client,
        isCurrent,
        cataloguePageStageAvailable: true,
        roleCapabilityStageAvailable: false,
        currentAdoptionOperation: null,
    });
    return null;
};

const settle = () => act(async () => undefined);

beforeEach(() => {
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
    latest = undefined;
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

test('a failed candidate load can be retried without remounting', async () => {
    const read = jest
        .fn<
            () => Promise<{
                candidates: Array<{ page_id: number; title: string }>;
                truncated: boolean;
            }>
        >()
        .mockRejectedValueOnce(new Error('transient'))
        .mockResolvedValueOnce({
            candidates: [{ page_id: 3, title: 'Library' }],
            truncated: false,
        });
    const client = { getCataloguePageCandidates: read } as unknown as SetupApiClient;
    act(() => root.render(<Harness client={client} />));
    await settle();
    expect(read).toHaveBeenCalledTimes(1);
    expect(latest?.cataloguePageCandidatesStatus).toBe('error');
    act(() => latest?.reloadCataloguePageCandidates());
    await settle();
    expect(read).toHaveBeenCalledTimes(2);
    expect(latest?.cataloguePageCandidatesStatus).toBe('ready');
    expect(latest?.cataloguePageCandidates).toEqual([{ page_id: 3, title: 'Library' }]);
});

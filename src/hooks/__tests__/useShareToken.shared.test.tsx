import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test } from '@jest/globals';
import useShareToken, { keepSharedToken } from '../useShareToken';

(globalThis as any).IS_REACT_ACT_ENVIRONMENT = true;
let root: Root;
let seen = '';
function Probe() {
    seen = useShareToken();
    return null;
}
const read = async (address: string) => {
    window.history.replaceState(null, '', address);
    await act(async () => root.render(<Probe key={address} />));
};
const address = () => `${window.location.pathname}${window.location.search}${window.location.hash}`;

beforeEach(() => {
    window.freeLibrarySettings = { shared: true } as any;
    root = createRoot(document.createElement('div'));
});
afterEach(() => act(() => root.unmount()));

test('the shared page reads both forms of the token and leaves the address alone', async () => {
    await read('/shared/#fl_first');
    expect(seen).toBe('fl_first');
    expect(address()).toBe('/shared/#fl_first');
    await read('/shared/item/a#share_token=fl_second');
    expect(seen).toBe('fl_second');
    expect(address()).toBe('/shared/item/a#share_token=fl_second');
});

test('a view that drops the token gets it back, and keeps its own query', async () => {
    await read('/shared/#fl_kept');
    await read('/shared/reader/4?reader_page=2');
    expect(seen).toBe('fl_kept');
    keepSharedToken();
    expect(address()).toBe('/shared/reader/4?reader_page=2#share_token=fl_kept');
});

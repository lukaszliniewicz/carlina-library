import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test } from '@jest/globals';
import { BrowserRouter, useLocation } from 'react-router-dom';
import useShareToken from '../useShareToken';

Reflect.set(globalThis, 'IS_REACT_ACT_ENVIRONMENT', true);

let host: HTMLDivElement;
let root: Root;
const originalSettings = window.freeLibrarySettings;

beforeEach(() => {
    (window as { freeLibrarySettings?: unknown }).freeLibrarySettings = undefined;
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    window.freeLibrarySettings = originalSettings;
    window.history.replaceState(null, '', '/');
});

const Probe = ({ seen }: { seen: string[] }) => {
    const token = useShareToken();
    const location = useLocation();
    seen.push(`${token}|${location.search}${location.hash}`);
    return null;
};

test('scrubbing a legacy token also updates the router location', () => {
    window.history.replaceState(null, '', '/library/item/1?share_token=legacy-token');
    const seen: string[] = [];
    act(() =>
        root.render(
            <BrowserRouter>
                <Probe seen={seen} />
            </BrowserRouter>,
        ),
    );
    // The token is retained in memory, while the router no longer carries it
    // in its search, so a later setSearchParams cannot copy it back.
    expect(seen[seen.length - 1]).toBe('legacy-token|');
    expect(window.location.search).toBe('');
});

test('a fragment token is scrubbed from the router hash too', () => {
    window.history.replaceState(null, '', '/library/item/1#share_token=legacy-token');
    const seen: string[] = [];
    act(() =>
        root.render(
            <BrowserRouter>
                <Probe seen={seen} />
            </BrowserRouter>,
        ),
    );
    expect(seen[seen.length - 1]).toBe('legacy-token|');
    expect(window.location.hash).toBe('');
});

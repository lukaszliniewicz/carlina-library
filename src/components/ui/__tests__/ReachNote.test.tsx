import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, test } from '@jest/globals';
import { onThisComputerOnly, ReachNote } from '../ReachNote';

let host: HTMLElement;
let root: Root;
beforeEach(() => {
    (globalThis as Record<string, unknown>).IS_REACT_ACT_ENVIRONMENT = true;
    host = document.body.appendChild(document.createElement('div'));
    root = createRoot(host);
});
afterEach(async () => {
    await act(async () => root.unmount());
    host.remove();
});

test('knows the names of this computer', () => {
    for (const name of ['localhost', 'localhost.', 'books.localhost', '127.0.0.1', '[::1]'])
        expect(onThisComputerOnly(name)).toBe(true);
    for (const name of ['library.example', 'localhost.example', '192.168.1.5', 'nas.local'])
        expect(onThisComputerOnly(name)).toBe(false);
});

test('goes by the address that is given away, not by the one of this page', async () => {
    // The page itself is at http://localhost here.
    await act(async () => root.render(<ReachNote url="https://library.example/shared#fl_1" />));
    expect(host.textContent).toBe('');
    await act(async () => root.render(<ReachNote url="http://localhost.:8080/shared#fl_1" />));
    expect(host.textContent).toContain('http://localhost.:8080,');
});

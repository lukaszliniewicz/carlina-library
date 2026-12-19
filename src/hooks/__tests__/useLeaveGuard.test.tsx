import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { Link, MemoryRouter, Route, Routes } from 'react-router-dom';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { useLeaveGuard } from '../useLeaveGuard';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;

const flush = () =>
    act(async () => {
        for (let round = 0; round < 4; round++)
            await new Promise((resolve) => setTimeout(resolve, 0));
    });

function Probe({
    active,
    confirmLeave,
    outsideClicked,
}: {
    active: boolean;
    confirmLeave: () => Promise<boolean>;
    outsideClicked: () => void;
}) {
    useLeaveGuard(confirmLeave, active);
    return (
        <>
            <Link to="/catalogue">Inside catalogue</Link>
            <a
                href="/elsewhere"
                onClick={(event) => {
                    outsideClicked();
                    event.preventDefault();
                }}
            >
                Outside site page
            </a>
            <Routes>
                <Route path="/manage" element={<p>Manage page</p>} />
                <Route path="/catalogue" element={<p>Catalogue page</p>} />
            </Routes>
        </>
    );
}

const mount = async (
    active: boolean,
    confirmLeave: () => Promise<boolean>,
    outsideClicked = jest.fn(),
) => {
    await act(async () => {
        root.render(
            <MemoryRouter basename="/library" initialEntries={['/library/manage?tab=settings']}>
                <Probe
                    active={active}
                    confirmLeave={confirmLeave}
                    outsideClicked={outsideClicked}
                />
            </MemoryRouter>,
        );
    });
    await flush();
    return outsideClicked;
};

const click = async (label: string) => {
    const anchor = Array.from(host.querySelectorAll<HTMLAnchorElement>('a')).find(
        (element) => element.textContent === label,
    );
    if (!anchor) throw new Error(`Missing link ${label}`);
    await act(async () => {
        anchor.dispatchEvent(
            new MouseEvent('click', { bubbles: true, cancelable: true, button: 0, composed: true }),
        );
        for (let round = 0; round < 4; round++)
            await new Promise((resolve) => setTimeout(resolve, 0));
    });
    return anchor;
};

beforeEach(() => {
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});

afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

test('inactive guard leaves links alone', async () => {
    const confirmLeave = jest.fn<() => Promise<boolean>>().mockResolvedValue(true);
    await mount(false, confirmLeave);
    await click('Inside catalogue');
    await flush();
    expect(confirmLeave).not.toHaveBeenCalled();
    expect(host.textContent).toContain('Catalogue page');
});

test('active guard intercepts and replays links under the router basename', async () => {
    const confirmLeave = jest.fn<() => Promise<boolean>>().mockResolvedValueOnce(false);
    await mount(true, confirmLeave);
    const inside = await click('Inside catalogue');
    expect(inside.getAttribute('href')).toBe('/library/catalogue');
    expect(confirmLeave).toHaveBeenCalledTimes(1);
    expect(host.textContent).toContain('Manage page');

    confirmLeave.mockResolvedValueOnce(true);
    await click('Inside catalogue');
    await flush();
    expect(confirmLeave).toHaveBeenCalledTimes(2);
    expect(host.textContent).toContain('Catalogue page');
});

test('an active guard asks before unload while an inactive one stays quiet', async () => {
    const confirmLeave = jest.fn<() => Promise<boolean>>().mockResolvedValue(true);
    await mount(false, confirmLeave);
    const idle = new Event('beforeunload', { cancelable: true });
    window.dispatchEvent(idle);
    expect(idle.defaultPrevented).toBe(false);

    act(() => root.unmount());
    root = createRoot(host);
    await mount(true, confirmLeave);
    const leaving = new Event('beforeunload', { cancelable: true });
    window.dispatchEvent(leaving);
    expect(leaving.defaultPrevented).toBe(true);
});

test('active guard leaves full-page links outside the router basename to beforeunload', async () => {
    const confirmLeave = jest.fn<() => Promise<boolean>>().mockResolvedValue(false);
    const outsideClicked = await mount(true, confirmLeave);
    await click('Outside site page');
    expect(confirmLeave).not.toHaveBeenCalled();
    expect(outsideClicked).toHaveBeenCalledTimes(1);
    expect(host.textContent).toContain('Manage page');
});

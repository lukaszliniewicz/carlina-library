import { afterEach, describe, expect, it, jest } from '@jest/globals';
import {
    capabilityExpiry,
    installFreshDownloadLinks,
    needsFreshDownload,
    readLibraryDownload,
    type LibraryDownload,
} from '../freshDownloadLinks';

const origin = window.location.origin;
const NOW = 1_800_000_000;

const capability = (exp: number) =>
    `${btoa(JSON.stringify({ v: 1, exp }))
        .replace(/\+/g, '-')
        .replace(/\//g, '_')
        .replace(/=+$/, '')}.signature`;
const downloadUrl = (id: number, exp: number | null, type = 'version') =>
    `${origin}/wp-json/free-library/v1/downloads/${type}/${id}?inline=1${exp === null ? '' : `&media_cap=${capability(exp)}`}`;

const flush = () => new Promise((resolve) => setTimeout(resolve, 0));

describe('reading a Library download link', () => {
    it('names the download in a pretty or a plain REST address', () => {
        expect(readLibraryDownload(downloadUrl(1301, NOW), origin)).toEqual({
            type: 'version',
            id: 1301,
        });
        expect(
            readLibraryDownload(
                `${origin}/?rest_route=/free-library/v1/downloads/item/7&media_cap=x`,
                origin,
            ),
        ).toEqual({ type: 'item', id: 7 });
        expect(
            readLibraryDownload(
                'https://elsewhere.example/wp-json/free-library/v1/downloads/version/1',
                origin,
            ),
        ).toBeNull();
        expect(
            readLibraryDownload(
                `${origin}/wp-json/free-library/v1/downloads/version/1/link`,
                origin,
            ),
        ).toBeNull();
        expect(readLibraryDownload(`${origin}/library/item/quest/`, origin)).toBeNull();
    });

    it('reads the capability expiry, and nothing from a missing or broken one', () => {
        expect(capabilityExpiry(downloadUrl(1, NOW + 300), origin)).toBe(NOW + 300);
        expect(capabilityExpiry(downloadUrl(1, null), origin)).toBeNull();
        expect(
            capabilityExpiry(`${downloadUrl(1, null)}&media_cap=%25%25%25.x`, origin),
        ).toBeNull();
    });

    it('asks for a fresh address only when the capability has run out or is about to', () => {
        expect(needsFreshDownload(downloadUrl(1, NOW - 60), origin, NOW)).toEqual({
            type: 'version',
            id: 1,
        });
        expect(needsFreshDownload(downloadUrl(1, NOW + 10), origin, NOW)).toEqual({
            type: 'version',
            id: 1,
        });
        expect(needsFreshDownload(downloadUrl(1, NOW + 120), origin, NOW)).toBeNull();
        expect(needsFreshDownload(downloadUrl(1, null), origin, NOW)).toBeNull();
    });
});

describe('clicking a download link', () => {
    const setup = (
        href: string,
        attributes: Record<string, string> = { target: '_blank' },
        shareToken?: () => string,
    ) => {
        const host = document.createElement('div');
        document.body.appendChild(host);
        const shadow = host.attachShadow({ mode: 'open' });
        const anchor = document.createElement('a');
        anchor.href = href;
        Object.entries(attributes).forEach(([name, value]) => anchor.setAttribute(name, value));
        const label = document.createElement('span');
        label.textContent = 'Download PDF';
        anchor.appendChild(label);
        shadow.appendChild(anchor);
        const tab = { opener: {} as unknown, location: { href: 'about:blank' } };
        const openWindow = jest.fn<(url: string) => Window | null>(() => tab as unknown as Window);
        const assign = jest.fn<(url: string) => void>();
        const requestLink =
            jest.fn<(download: LibraryDownload, shareToken: string) => Promise<unknown>>();
        const remove = installFreshDownloadLinks(shadow, {
            requestLink,
            ...(shareToken ? { shareToken } : {}),
            openWindow,
            assign,
            now: () => NOW,
        });
        const click = (init: MouseEventInit = {}) => {
            const event = new MouseEvent('click', {
                bubbles: true,
                cancelable: true,
                composed: true,
                button: 0,
                ...init,
            });
            label.dispatchEvent(event);
            return event;
        };
        return { host, tab, openWindow, assign, requestLink, remove, click };
    };

    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('opens the tab at once and points it at the fresh address', async () => {
        const stale = downloadUrl(1301, NOW - 5);
        const fresh = downloadUrl(1301, NOW + 300);
        const { tab, openWindow, requestLink, click } = setup(stale);
        requestLink.mockResolvedValue({ url: fresh });
        const event = click();
        expect(event.defaultPrevented).toBe(true);
        expect(openWindow).toHaveBeenCalledWith('about:blank');
        expect(tab.opener).toBeNull();
        expect(requestLink).toHaveBeenCalledWith({ type: 'version', id: 1301 }, '');
        await flush();
        expect(tab.location.href).toBe(fresh);
    });

    it('forwards the page share token with the request for a fresh address', async () => {
        const { requestLink, click } = setup(
            downloadUrl(1301, NOW - 5),
            { target: '_blank' },
            () => 'share-secret',
        );
        requestLink.mockResolvedValue({ url: downloadUrl(1301, NOW + 300) });
        click();
        expect(requestLink).toHaveBeenCalledWith({ type: 'version', id: 1301 }, 'share-secret');
        await flush();
    });

    it('leaves a link with time left to the browser', () => {
        const { openWindow, requestLink, click } = setup(downloadUrl(1301, NOW + 200));
        const event = click();
        expect(event.defaultPrevented).toBe(false);
        expect(requestLink).not.toHaveBeenCalled();
        expect(openWindow).not.toHaveBeenCalled();
    });

    it('opens the original link when no fresh address comes', async () => {
        const stale = downloadUrl(1301, NOW - 5);
        const { tab, requestLink, click } = setup(stale);
        requestLink.mockRejectedValue(new Error('403'));
        click();
        await flush();
        expect(tab.location.href).toBe(stale);
    });

    it('refuses an answer that names a different download', async () => {
        const stale = downloadUrl(1301, NOW - 5);
        const { tab, requestLink, click } = setup(stale);
        requestLink.mockResolvedValue({ url: downloadUrl(9999, NOW + 300) });
        click();
        await flush();
        expect(tab.location.href).toBe(stale);
    });

    it('navigates in place for a link without a new-tab target', async () => {
        const fresh = downloadUrl(5, NOW + 300, 'item');
        const { assign, openWindow, requestLink, click } = setup(
            downloadUrl(5, NOW - 5, 'item'),
            {},
        );
        requestLink.mockResolvedValue({ url: fresh });
        click();
        expect(openWindow).not.toHaveBeenCalled();
        await flush();
        expect(assign).toHaveBeenCalledWith(fresh);
    });

    it('uses this tab when no new tab can be opened', async () => {
        const stale = downloadUrl(1301, NOW - 5);
        const fresh = downloadUrl(1301, NOW + 300);
        const { openWindow, assign, requestLink, click } = setup(stale);
        openWindow.mockReturnValue(null);
        requestLink.mockResolvedValue({ url: fresh });
        expect(click().defaultPrevented).toBe(true);
        await flush();
        expect(openWindow).toHaveBeenCalledTimes(1);
        expect(assign).toHaveBeenCalledWith(fresh);
    });

    it('keeps the browser behaviour for modified clicks, download links and other links', () => {
        const modified = setup(downloadUrl(1, NOW - 5));
        expect(modified.click({ ctrlKey: true }).defaultPrevented).toBe(false);
        expect(modified.requestLink).not.toHaveBeenCalled();

        const saved = setup(downloadUrl(1, NOW - 5), { download: '' });
        expect(saved.click().defaultPrevented).toBe(false);

        const page = setup(`${origin}/library/item/quest/`);
        expect(page.click().defaultPrevented).toBe(false);
        expect(page.requestLink).not.toHaveBeenCalled();
    });

    it('stops watching when removed', () => {
        const { remove, requestLink, click } = setup(downloadUrl(1, NOW - 5));
        remove();
        expect(click().defaultPrevented).toBe(false);
        expect(requestLink).not.toHaveBeenCalled();
    });
});

import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { TextEncoder } from 'node:util';
import type { createRoot } from '@wordpress/element';
import type { FreeLibrarySettings } from '../../types';

const mockRender = jest.fn<ReturnType<typeof createRoot>['render']>();
const mockUnmount = jest.fn<ReturnType<typeof createRoot>['unmount']>();
const mockCreateRoot = jest.fn<typeof createRoot>();
const mockUse = jest.fn();
const mockNonceMiddleware = jest.fn();
const originalSettings = Object.getOwnPropertyDescriptor(window, 'freeLibrarySettings');
const originalMount = Object.getOwnPropertyDescriptor(window, 'mountFreeLibrary');
const originalEncoder = Object.getOwnPropertyDescriptor(globalThis, 'TextEncoder');
let stylesheet: HTMLLinkElement;

const settings: FreeLibrarySettings = {
    rest_url: 'https://library.example/wp-json/free-library/v1/',
    rest_nonce: 'synthetic-bootstrap-nonce',
    pdfjs_wasm_url: 'https://library.example/wasm/',
    is_logged_in: false,
    user_id: 0,
    access_visibility: 'public',
    library_page_url: 'https://library.example/library/',
    login_url: 'https://library.example/login/',
    gdrive_only_uploads: '',
    gdrive_enabled: false,
    youtube_enabled: false,
    video_stream_provider: 'original_file',
    video_archive_provider: 'local',
    localeContext: null,
};

beforeEach(() => {
    Object.defineProperty(globalThis, 'TextEncoder', { configurable: true, value: TextEncoder });
    jest.resetModules();
    mockRender.mockReset();
    mockUnmount.mockReset();
    mockCreateRoot.mockReset().mockReturnValue({ render: mockRender, unmount: mockUnmount });
    mockUse.mockReset();
    mockNonceMiddleware.mockReset();
    jest.doMock('@wordpress/element', () => ({
        ...jest.requireActual<typeof import('@wordpress/element')>('@wordpress/element'),
        createRoot: mockCreateRoot,
    }));
    jest.doMock('@wordpress/api-fetch', () => ({
        __esModule: true,
        default: Object.assign(jest.fn(), {
            use: mockUse,
            createNonceMiddleware: mockNonceMiddleware,
        }),
    }));
    jest.doMock('../layout/CatalogueLayout', () => ({ __esModule: true, default: () => null }));
    jest.spyOn(document, 'readyState', 'get').mockReturnValue('complete');
    document.body.innerHTML =
        '<div id="free-library-app-root"><div class="free-library-loading free-library-boot" role="status"><span class="free-library-boot__label">Loading Library...</span></div></div>';
    stylesheet = document.createElement('link');
    stylesheet.id = 'free-library-react-css';
    stylesheet.href = '/library.css';
    document.head.appendChild(stylesheet);
});

afterEach(async () => {
    document
        .querySelector('#free-library-app-root')
        ?.shadowRoot?.querySelector('link')
        ?.dispatchEvent(new Event('load'));
    await Promise.resolve();
    stylesheet.remove();
    document.body.innerHTML = '';
    jest.restoreAllMocks();
    if (originalSettings) Object.defineProperty(window, 'freeLibrarySettings', originalSettings);
    else Reflect.deleteProperty(window, 'freeLibrarySettings');
    if (originalMount) Object.defineProperty(window, 'mountFreeLibrary', originalMount);
    else Reflect.deleteProperty(window, 'mountFreeLibrary');
    if (originalEncoder) Object.defineProperty(globalThis, 'TextEncoder', originalEncoder);
    else Reflect.deleteProperty(globalThis, 'TextEncoder');
});

test('missing settings keep the host visible with a truthful error and allocate no React root', async () => {
    Reflect.deleteProperty(window, 'freeLibrarySettings');
    await import('../../index');
    const host = document.getElementById('free-library-app-root');
    expect(mockCreateRoot).not.toHaveBeenCalled();
    expect(mockUse).not.toHaveBeenCalled();
    expect(host?.shadowRoot).toBeNull();
    expect(host?.querySelector('[role="alert"]')?.textContent).toBe(
        'The Library could not be loaded. Reload this page to try again.',
    );
    // The failure is its own element; the loading skeleton and its status are gone.
    expect(host?.querySelector('[role="alert"]')?.className).toBe('free-library-boot-error');
    expect(host?.querySelector('.free-library-loading, [role="status"]')).toBeNull();
    expect(host?.getAttribute('aria-busy')).toBe('false');
    expect(host?.classList.contains('mounted')).toBe(false);
    expect(typeof window.mountFreeLibrary).toBe('function');
    window.mountFreeLibrary?.();
    expect(mockCreateRoot).not.toHaveBeenCalled();
});

test('the valid host settings and existing manual mount bridge retain one root', async () => {
    Object.defineProperty(window, 'freeLibrarySettings', { configurable: true, value: settings });
    await import('../../index');
    expect(mockCreateRoot).toHaveBeenCalledTimes(1);
    expect(mockRender).toHaveBeenCalledTimes(1);
    expect(mockRender.mock.calls[0]?.[0]).toMatchObject({ props: { settings } });
    expect(mockNonceMiddleware).toHaveBeenCalledWith(settings.rest_nonce);
    expect(document.getElementById('free-library-app-root')?.shadowRoot).not.toBeNull();
    window.mountFreeLibrary?.();
    expect(mockCreateRoot).toHaveBeenCalledTimes(1);
});

test('the shadow root clones whichever app stylesheet WordPress served, RTL included', async () => {
    Object.defineProperty(window, 'freeLibrarySettings', { configurable: true, value: settings });
    // WordPress swaps in the built RTL sheet for an RTL locale; the clone follows it.
    stylesheet.setAttribute('href', '/library-rtl.css');
    await import('../../index');
    const cloned = document
        .getElementById('free-library-app-root')
        ?.shadowRoot?.querySelector<HTMLLinkElement>('link');
    expect(cloned?.getAttribute('href')).toBe('/library-rtl.css');
});

type ApiFetchMiddleware = (
    options: Record<string, unknown>,
    next: (options: Record<string, unknown>) => unknown,
) => unknown;

const apiFetchMiddleware = () => {
    const middleware = mockUse.mock.calls[1]?.[0] as ApiFetchMiddleware | undefined;
    if (typeof middleware !== 'function') throw new Error('API fetch middleware did not register.');
    return middleware;
};

const componentNames = (node: unknown, names: string[] = []): string[] => {
    if (Array.isArray(node)) {
        node.forEach((child) => componentNames(child, names));
        return names;
    }
    if (!node || typeof node !== 'object' || !('type' in node)) return names;
    const element = node as { type?: unknown; props?: { children?: unknown } };
    if (typeof element.type === 'function' && element.type.name) names.push(element.type.name);
    if (element.props && 'children' in element.props) componentNames(element.props.children, names);
    return names;
};

test('embedded item mounts are wrapped in the app error boundary', async () => {
    Object.defineProperty(window, 'freeLibrarySettings', { configurable: true, value: settings });
    document.body.insertAdjacentHTML(
        'beforeend',
        '<div class="free-library-embedded-item" data-item-id="9" data-share-token=""></div>',
    );
    await import('../../index');
    expect(mockCreateRoot).toHaveBeenCalledTimes(2);
    const embeddedRender = mockRender.mock.calls[1]?.[0];
    expect(embeddedRender).toBeDefined();
    expect(componentNames(embeddedRender)).toContain('ErrorBoundary');
});

test('apiFetch middleware keeps endpoint query fields with a plain-permalink REST root', async () => {
    Object.defineProperty(window, 'freeLibrarySettings', {
        configurable: true,
        value: {
            ...settings,
            rest_url: 'https://library.example/?rest_route=/free-library/v1/',
        },
    });
    await import('../../index');
    const next = jest.fn((options: Record<string, unknown>) => options);
    const result = apiFetchMiddleware()({ path: 'items?include=1,2&per_page=10' }, next);
    const expected =
        'https://library.example/?rest_route=/free-library/v1/items&include=1,2&per_page=10';
    expect(result).toEqual({ url: expected });
    expect(next).toHaveBeenCalledWith({ url: expected });
});

test('apiFetch middleware keeps an ordinary query string with a pretty-permalink REST root', async () => {
    Object.defineProperty(window, 'freeLibrarySettings', {
        configurable: true,
        value: {
            ...settings,
            rest_url: 'https://library.example/wp-json/free-library/v1/',
        },
    });
    await import('../../index');
    const next = jest.fn((options: Record<string, unknown>) => options);
    const result = apiFetchMiddleware()({ path: 'items?include=1,2&per_page=10' }, next);
    const expected =
        'https://library.example/wp-json/free-library/v1/items?include=1,2&per_page=10';
    expect(result).toEqual({ url: expected });
    expect(next).toHaveBeenCalledWith({ url: expected });
});

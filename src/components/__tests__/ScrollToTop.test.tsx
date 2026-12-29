import { act, useState } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import { MemoryRouter, Route, Routes, useNavigate, useSearchParams } from 'react-router-dom';
import ScrollToTop from '../ScrollToTop';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let showLazyHeading: () => void = () => undefined;
let replaceHeading: () => void = () => undefined;
let finishSlowHeading: () => void = () => undefined;

const LazyItem = () => {
    const [title, setTitle] = useState('');
    showLazyHeading = () => setTitle('Async book');
    return (
        <div>
            <textarea aria-label="Draft" />
            {title ? <h1>{title}</h1> : <p role="status">Loading item...</p>}
        </div>
    );
};

const ReplaceableItem = () => {
    const [heading, setHeading] = useState('Loaded book');
    replaceHeading = () => setHeading('Replacement book');
    return <h1 key={heading}>{heading}</h1>;
};

const SlowItem = () => {
    const [title, setTitle] = useState('');
    finishSlowHeading = () => setTitle('Slow book');
    return title ? <h1>{title}</h1> : <p role="status">Loading slowly...</p>;
};

const Folder = () => <h1>{useSearchParams()[0].get('folder') ?? 'Books'}</h1>;

const App = () => {
    const navigate = useNavigate();
    return (
        <>
            <ScrollToTop />
            <button type="button" onClick={() => navigate('/item/42')}>
                Open item
            </button>
            <button type="button" onClick={() => navigate('/item/lazy')}>
                Open lazy item
            </button>
            <button type="button" onClick={() => navigate('/item/replaced')}>
                Open replaced item
            </button>
            <button type="button" onClick={() => navigate('/item/slow')}>
                Open slow item
            </button>
            <button type="button" onClick={() => navigate('/reader/5')}>
                Open reader
            </button>
            <button type="button" onClick={() => navigate('?filter=books')}>
                Filter
            </button>
            <button type="button" onClick={() => navigate('?lang=pl')}>
                In Polish
            </button>
            <button type="button" onClick={() => navigate('/my-library')}>
                Open library
            </button>
            <button type="button" onClick={() => navigate('/folders?source=a&folder=Fiction')}>
                Open folder
            </button>
            <button type="button" onClick={() => navigate('/folders?source=a&folder=History')}>
                Open next folder
            </button>
            <Routes>
                <Route path="/folders" element={<Folder />} />
                <Route
                    path="/"
                    element={
                        <div>
                            <h1>Catalogue</h1>
                        </div>
                    }
                />
                <Route
                    path="/item/:slug"
                    element={
                        <div>
                            <h1>Loaded book</h1>
                        </div>
                    }
                />
                <Route path="/item/lazy" element={<LazyItem />} />
                <Route path="/item/replaced" element={<ReplaceableItem />} />
                <Route path="/item/slow" element={<SlowItem />} />
                <Route
                    path="/reader/:versionId"
                    element={
                        <div>
                            <h1>Reader book</h1>
                        </div>
                    }
                />
                <Route
                    path="/my-library"
                    element={
                        <main>
                            <h2>My Books</h2>
                        </main>
                    }
                />
            </Routes>
        </>
    );
};

let root: Root | null = null;
let host: HTMLDivElement | null = null;
const flush = async () => {
    for (let turn = 0; turn < 8; turn++) await Promise.resolve();
};
const scrollTo = jest.fn();

beforeEach(() => {
    document.title = 'Catalogue – Example Site';
    scrollTo.mockReset();
    Object.defineProperty(window, 'scrollTo', { configurable: true, value: scrollTo });
    host = document.createElement('div');
    document.body.appendChild(host);
    root = null;
});

afterEach(() => {
    if (root) act(() => root?.unmount());
    root = null;
    host?.remove();
    host = null;
    jest.useRealTimers();
    jest.restoreAllMocks();
});

const mount = async (initialEntry = '/', shadow = false) => {
    if (!host) throw new Error('Missing test host.');
    const container = shadow
        ? (() => {
              const shadowRoot = host.attachShadow({ mode: 'open' });
              const app = document.createElement('div');
              app.className = 'free-library-app-scope';
              shadowRoot.appendChild(app);
              return { scope: shadowRoot, target: app };
          })()
        : { scope: host, target: host };
    root = createRoot(container.target);
    await act(async () => {
        root?.render(
            <MemoryRouter initialEntries={[initialEntry]}>
                <App />
            </MemoryRouter>,
        );
        await flush();
    });
    return container.scope;
};

const click = async (scope: Document | ShadowRoot | HTMLElement, label: string) => {
    const button = Array.from(scope.querySelectorAll<HTMLButtonElement>('button')).find(
        (candidate) => candidate.textContent === label,
    );
    expect(button).toBeDefined();
    await act(async () => {
        button?.focus();
        button?.click();
        await flush();
    });
};

it('updates the title from the loaded view and focuses its heading on route changes', async () => {
    await mount();
    expect(document.title).toBe('Catalogue – Example Site');
    expect(host?.ownerDocument.activeElement).toBe(document.body);
    await click(document, 'Open item');
    expect(document.title).toBe('Loaded book – Example Site');
    expect(host?.ownerDocument.activeElement?.tagName).toBe('H1');
    expect(host?.ownerDocument.activeElement?.textContent).toBe('Loaded book');
    expect(scrollTo).toHaveBeenCalledWith(0, 0);
});

it('leaves the page where it is when only the filters change', async () => {
    await mount();
    scrollTo.mockReset();
    await click(document, 'Filter');
    expect(scrollTo).not.toHaveBeenCalled();
    expect(host?.ownerDocument.activeElement?.textContent).toBe('Filter');
});

it('treats each folder as a page of its own', async () => {
    await mount();
    await click(document, 'Open folder');
    expect(document.title).toBe('Fiction – Example Site');
    scrollTo.mockReset();
    await click(document, 'Open next folder');
    expect(document.title).toBe('History – Example Site');
    expect(host?.ownerDocument.activeElement?.textContent).toBe('History');
    expect(scrollTo).toHaveBeenCalledWith(0, 0);
});

it('names an item anew when its language changes, and leaves the page where it is', async () => {
    await mount();
    await click(document, 'Open replaced item');
    expect(document.title).toBe('Loaded book – Example Site');
    scrollTo.mockReset();
    await click(document, 'In Polish');
    expect(document.title).toBe('Loaded book – Example Site');
    await act(async () => {
        replaceHeading();
        await flush();
    });
    expect(document.title).toBe('Replacement book – Example Site');
    expect(scrollTo).not.toHaveBeenCalled();
});

it('waits for an asynchronously loaded heading to set the title and focus it', async () => {
    await mount();
    await click(document, 'Open lazy item');
    expect(document.title).toBe('Item – Example Site');
    expect(host?.ownerDocument.activeElement?.tagName).toBe('BUTTON');
    await act(async () => {
        showLazyHeading();
        await flush();
    });
    expect(document.title).toBe('Async book – Example Site');
    expect(host?.ownerDocument.activeElement?.tagName).toBe('H1');
    expect(host?.ownerDocument.activeElement?.textContent).toBe('Async book');
});

it('does not steal focus when the member has already focused a field', async () => {
    await mount();
    await click(document, 'Open lazy item');
    const field = document.querySelector('textarea');
    if (!field) throw new Error('Missing draft field.');
    act(() => field.focus());
    expect(host?.ownerDocument.activeElement).toBe(field);
    await act(async () => {
        showLazyHeading();
        await flush();
    });
    expect(document.title).toBe('Async book – Example Site');
    expect(host?.ownerDocument.activeElement).toBe(field);
});

it('does not move focus again when the heading is replaced later', async () => {
    await mount();
    await click(document, 'Open replaced item');
    const first = document.querySelector('h1');
    if (!first) throw new Error('Missing initial heading.');
    expect(host?.ownerDocument.activeElement).toBe(first);
    await act(async () => {
        replaceHeading();
        await flush();
    });
    const replacement = document.querySelector('h1');
    expect(replacement).not.toBe(first);
    expect(host?.ownerDocument.activeElement).not.toBe(replacement);
    expect(document.title).toBe('Loaded book – Example Site');
});

it('sets the reader title without moving focus into the reader', async () => {
    await mount();
    await click(document, 'Open reader');
    expect(document.title).toBe('Reader book – Example Site');
    const heading = document.querySelector('h1');
    expect(heading).not.toBeNull();
    expect(host?.ownerDocument.activeElement).not.toBe(heading);
    expect(host?.ownerDocument.activeElement?.textContent).toBe('Open reader');
});

it('disconnects its observer after the heading timeout', async () => {
    jest.useFakeTimers();
    const disconnect = jest.spyOn(MutationObserver.prototype, 'disconnect');
    await mount();
    await click(document, 'Open slow item');
    expect(document.title).toBe('Item – Example Site');
    expect(disconnect).not.toHaveBeenCalled();
    await act(async () => {
        jest.advanceTimersByTime(3000);
        await flush();
    });
    expect(disconnect).toHaveBeenCalled();
    await act(async () => {
        finishSlowHeading();
        await flush();
    });
    expect(document.title).toBe('Item – Example Site');
    expect(host?.ownerDocument.activeElement?.tagName).not.toBe('H1');
});

it('uses the route label and focuses the main wrapper when there is no page heading', async () => {
    await mount();
    await click(document, 'Open library');
    expect(document.title).toBe('My Library – Example Site');
    const main = document.querySelector('main');
    expect(host?.ownerDocument.activeElement).toBe(main);
    expect(main?.getAttribute('tabindex')).toBe('-1');
});

it('updates the title and moves focus inside the app shadow root', async () => {
    const scope = await mount('/', true);
    await click(scope, 'Open item');
    expect(document.title).toBe('Loaded book – Example Site');
    const shadow = scope as ShadowRoot;
    expect(shadow.activeElement?.tagName).toBe('H1');
    expect(shadow.activeElement?.textContent).toBe('Loaded book');
});

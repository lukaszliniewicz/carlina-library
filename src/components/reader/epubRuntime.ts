import ePub, { Contents } from 'epubjs';
import type Section from 'epubjs/types/section';

// 0.3.93 declares a single Contents, while its manager returns an array. Admit
// the actual SDK instances here, inside the lazily loaded EPUB module.
export function readEpubContents(result: unknown): Contents[] {
    if (!Array.isArray(result)) return [];
    const entries: readonly unknown[] = result;
    return entries.filter((entry): entry is Contents => entry instanceof Contents);
}

/** Stored bytes to open instead of the network, and a place to keep a downloaded book. */
export interface EpubBookCache {
    read: () => Promise<ArrayBuffer | null>;
    store: (bytes: ArrayBuffer) => void;
    /** Drop the stored copy when it cannot be opened, so the network can replace it. */
    forget?: () => Promise<void> | void;
}

// Chapter content may load only the book's own resources: relative paths, blob:
// payloads and data: payloads. Inline styles are the book's own CSS.
const EPUB_CONTENT_POLICY =
    "default-src 'self' blob: data:; img-src 'self' blob: data:; media-src 'self' blob: data:; font-src 'self' blob: data:; style-src 'self' blob: data: 'unsafe-inline'; connect-src 'self' blob: data:";

// Resolve only manifest-owned resources used by a loaded chapter. The archive is
// still fetched once; unrelated illustrations/fonts stay compressed until used.
export function createBook(
    assetUrl: string,
    onProgress: (loaded: number, total: number) => void,
    cache?: EpubBookCache,
    /** Makes an EPUB of a book in another format. The file itself is what the cache keeps. */
    toEpub?: (bytes: ArrayBuffer) => Promise<ArrayBuffer>,
) {
    const book = ePub({ openAs: 'epub' });
    // The SDK exposes its deferred as any. Admit the one consumed operation;
    // retain its receiver rather than inventing a declaration for the deferred.
    const opening: unknown = book.opening;
    if (
        !opening ||
        typeof opening !== 'object' ||
        !('reject' in opening) ||
        typeof opening.reject !== 'function'
    ) {
        book.destroy();
        throw new Error('reader_opening_unavailable');
    }
    const reject = opening.reject;
    const rejectOpening = (error: unknown): void => {
        Reflect.apply(reject, opening, [error]);
    };
    const urls = new Map<string, Promise<string>>();
    const ownedUrls = new Set<string>();
    let disposed = false;
    const request = new XMLHttpRequest();
    const origin = 'https://reader.invalid';
    const pathOf = (href: string, base: string) => {
        if (!href || href.startsWith('#') || /^(?:[a-z][\w+.-]*:|\/\/)/i.test(href)) return null;
        const url = new URL(href, new URL(base, origin));
        return url.origin === origin ? url : null;
    };
    // A resource must be local to the book: a relative path, a fragment, or a
    // data:/blob: payload. Padding and backslashes are normalised first because
    // a browser reads ` http://host`, `//host` and `http:\host` all as remote.
    const isLocalResource = (href: string) => {
        const normalized = href.trim().replace(/\\/g, '/');
        if (normalized === '' || normalized.startsWith('#')) return true;
        if (/^(?:data|blob):/i.test(normalized)) return true;
        return !normalized.startsWith('//') && !/^[a-z][\w+.-]*:/i.test(normalized);
    };
    const resolveResource = async (
        href: string,
        base: string,
        ancestors: Set<string>,
    ): Promise<string> => {
        const target = pathOf(href, base);
        if (!target) return isLocalResource(href) ? href : '';
        const entry = Object.values(book.packaging?.manifest || {}).find(
            (item) => new URL(book.resolve(item.href), origin).pathname === target.pathname,
        );
        if (!entry || /(?:xhtml|html)/.test(entry.type)) return href;
        if (ancestors.has(target.pathname)) return '';
        let pending =
            entry.type === 'text/css' && ancestors.size ? undefined : urls.get(target.pathname);
        if (!pending) {
            pending = (async () => {
                const nextAncestors = new Set(ancestors).add(target.pathname);
                let url: string;
                if (entry.type === 'text/css') {
                    const text = await book.archive.getText(target.pathname);
                    const css = await rewriteCss(text, target.pathname, nextAncestors);
                    url = URL.createObjectURL(new Blob([css], { type: 'text/css' }));
                } else url = await book.archive.createUrl(target.pathname, { base64: false });
                if (disposed) {
                    URL.revokeObjectURL(url);
                    throw new Error('reader_disposed');
                }
                ownedUrls.add(url);
                return url;
            })();
            if (entry.type !== 'text/css' || !ancestors.size) urls.set(target.pathname, pending);
            pending.catch(() => urls.delete(target.pathname));
        }
        return (await pending) + target.hash;
    };
    const rewriteCss = async (
        css: string,
        base: string,
        ancestors: Set<string>,
    ): Promise<string> => {
        const pattern = /url\(\s*(['"]?)(.*?)\1\s*\)|@import\s+(['"])(.*?)\3\s*;?/g;
        const matches = Array.from(css.matchAll(pattern));
        const replacements = await Promise.all(
            matches.map(async (match) => {
                const value = await resolveResource(match[2] ?? match[4] ?? '', base, ancestors);
                return {
                    match,
                    replacement: match[0].startsWith('@import')
                        ? value
                            ? `@import "${value}";`
                            : ''
                        : value
                          ? `url("${value}")`
                          : 'none',
                };
            }),
        );
        for (const { match, replacement } of replacements.reverse())
            css =
                css.slice(0, match.index) + replacement + css.slice(match.index + match[0].length);
        return css;
    };
    const prepared = new WeakSet<Document>();
    const prepareSectionResources = async (doc: Document, section: Pick<Section, 'url'>) => {
        if (prepared.has(doc)) return;
        await prepareResources(doc, section);
        prepared.add(doc);
    };
    // Split a source set into candidates. A data: URL runs to the next
    // whitespace, so its own commas never start a new candidate.
    const splitSrcset = (value: string): string[] => {
        const candidates: string[] = [];
        let index = 0;
        while (index < value.length) {
            while (index < value.length && /[\s,]/.test(value[index] ?? '')) index++;
            const start = index;
            const dataUrl = value.startsWith('data:', index);
            while (index < value.length) {
                const character = value[index] ?? '';
                if (/\s/.test(character) || (!dataUrl && character === ',')) break;
                index++;
            }
            // Descriptors follow, up to the comma that starts the next candidate.
            let depth = 0;
            while (index < value.length) {
                const character = value[index] ?? '';
                if (character === '(') depth++;
                else if (character === ')') depth = Math.max(0, depth - 1);
                else if (character === ',' && depth === 0) break;
                index++;
            }
            if (index > start) candidates.push(value.slice(start, index));
        }
        return candidates;
    };
    // Filter a source set candidate by candidate, so one remote entry cannot
    // ride along with a local one.
    const localizeSrcset = async (value: string, base: string): Promise<string> =>
        (
            await Promise.all(
                splitSrcset(value).map(async (candidate) => {
                    const [url = '', ...descriptors] = candidate.trim().split(/\s+/);
                    if (!isLocalResource(url)) return null;
                    return [await resolveResource(url, base, new Set()), ...descriptors].join(' ');
                }),
            )
        )
            .filter((candidate): candidate is string => candidate !== null)
            .join(', ');
    const prepareResources = async (doc: Document, section: Pick<Section, 'url'>) => {
        const base = section.url;
        const work: Promise<unknown>[] = [];
        // Defence in depth for chapter content: only the book's own resources.
        // Inline styles are the book's own CSS, and the frame's sandbox already
        // refuses scripts. A meta refresh is removed below, as CSP cannot stop it.
        if (doc.head && !doc.head.querySelector('meta[http-equiv="content-security-policy" i]')) {
            const policy = doc.createElement('meta');
            policy.setAttribute('http-equiv', 'Content-Security-Policy');
            policy.setAttribute('content', EPUB_CONTENT_POLICY);
            doc.head.prepend(policy);
        }
        for (const element of Array.from(doc.querySelectorAll('*'))) {
            // A chapter could otherwise navigate its own frame to a third party.
            if (
                element.localName === 'meta' &&
                'refresh' === (element.getAttribute('http-equiv') || '').trim().toLowerCase()
            ) {
                element.remove();
                continue;
            }
            const attributes = [
                'src',
                'poster',
                ...(element.localName === 'object' ? ['data'] : []),
                // Any link resource (icon, preload, prefetch, stylesheet) may fetch.
                ...(element.localName === 'link' ? ['href'] : []),
                ...(['image', 'use'].includes(element.localName) ? ['href', 'xlink:href'] : []),
            ];
            for (const attribute of attributes) {
                const value = element.getAttribute(attribute);
                if (value)
                    work.push(
                        resolveResource(value, base, new Set()).then((url) => {
                            // An empty result is a remote or cyclic resource: leave no
                            // attribute behind that the browser could still fetch.
                            if (url) element.setAttribute(attribute, url);
                            else element.removeAttribute(attribute);
                        }),
                    );
            }
            const style = element.getAttribute('style');
            if (style)
                work.push(
                    rewriteCss(style, base, new Set()).then((css) =>
                        element.setAttribute('style', css),
                    ),
                );
            if (element.localName === 'style')
                work.push(
                    rewriteCss(element.textContent || '', base, new Set()).then((css) => {
                        element.textContent = css;
                    }),
                );
            for (const attribute of ['srcset', 'imagesrcset']) {
                const value = element.getAttribute(attribute);
                if (value === null) continue;
                work.push(
                    localizeSrcset(value, base).then((next) => {
                        if (next) element.setAttribute(attribute, next);
                        else element.removeAttribute(attribute);
                    }),
                );
            }
        }
        await Promise.all(work);
    };
    const replacements = async () => {
        try {
            book.spine.hooks.content.register(prepareSectionResources);
            // A display joining an idle prefetch must await the resource hooks too.
            // epub.js otherwise treats section.contents as ready before those finish.
            book.spine.each((section: Section) => {
                const load = section.load.bind(section);
                let pending: Promise<unknown> | null = null;
                const loadPreparedSection = (...args: Parameters<Section['load']>) => {
                    if (!pending)
                        // Installed Section.load declares Document, but returns a
                        // promise of section.contents (an Element). No result fields
                        // are consumed here; keep that result explicitly unknown.
                        pending = Promise.resolve<unknown>(load(...args))
                            .catch((error: unknown) => {
                                section.unload();
                                throw error;
                            })
                            .finally(() => {
                                pending = null;
                            });
                    return pending;
                };
                if (!Reflect.set(section, 'load', loadPreparedSection))
                    throw new Error('reader_section_load_unavailable');
            });
        } catch (error: unknown) {
            // Book.unpack only logs a rejected replacement hook. Settle the
            // actual opening too, so an incompatible SDK cannot hang the reader.
            rejectOpening(error);
            throw error;
        }
    };
    // This existing SDK hook is private in its declarations. Keep the override
    // explicit and checked; do not replace the SDK's types with an application stub.
    if (
        typeof Reflect.get(book, 'replacements') !== 'function' ||
        !Reflect.set(book, 'replacements', replacements)
    ) {
        book.destroy();
        throw new Error('reader_resource_hook_unavailable');
    }
    const destroy = book.destroy.bind(book);
    book.destroy = () => {
        disposed = true;
        request.abort();
        ownedUrls.forEach((url) => URL.revokeObjectURL(url));
        urls.clear();
        destroy();
    };
    // XHR exposes byte progress without retaining a second full response buffer.
    request.open('GET', assetUrl);
    request.responseType = 'arraybuffer';
    request.withCredentials = true;
    request.timeout = 120000;
    request.onprogress = (event) =>
        onProgress(event.loaded, event.lengthComputable ? event.total : 0);
    let requestSent = false;
    const sendRequest = () => {
        if (disposed || requestSent) return;
        requestSent = true;
        request.send();
    };
    const openArchive = (bytes: ArrayBuffer, source: 'network' | 'cache') => {
        let settled = false;
        const opened = toEpub
            ? toEpub(bytes).then((epub) => (disposed ? undefined : book.open(epub, 'binary')))
            : book.open(bytes, 'binary');
        void opened.then(
            () => {
                if (disposed || settled) return;
                settled = true;
                if (source === 'network') cache?.store(bytes);
            },
            (error: unknown) => {
                if (disposed || settled) return;
                settled = true;
                if (source === 'cache') {
                    void Promise.resolve()
                        .then(() => cache?.forget?.())
                        .catch(() => undefined)
                        .then(() => {
                            sendRequest();
                        });
                    return;
                }
                rejectOpening(error);
            },
        );
    };
    request.onload = () => {
        if (disposed) return;
        if (request.status < 200 || request.status >= 300) {
            rejectOpening(new Error('reader_download_failed'));
            return;
        }
        const response: unknown = request.response;
        if (!(response instanceof ArrayBuffer)) {
            rejectOpening(new Error('reader_download_failed'));
            return;
        }
        openArchive(response, 'network');
    };
    request.onerror = request.ontimeout = () => {
        if (!disposed) rejectOpening(new Error('reader_download_failed'));
    };
    if (!cache) sendRequest();
    else
        void cache
            .read()
            .catch(() => null)
            .then((stored) => {
                if (disposed) return;
                if (!stored) {
                    sendRequest();
                    return;
                }
                onProgress(stored.byteLength, stored.byteLength);
                openArchive(stored, 'cache');
            });
    return book;
}

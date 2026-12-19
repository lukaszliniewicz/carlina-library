export type EpubNoteNode = string | { tag: string; children: EpubNoteNode[]; href?: string };
export interface EpubNoteState {
    label: string;
    status: 'loading' | 'ready' | 'error';
    target: string | null;
    content: EpubNoteNode[];
    truncated: boolean;
    opener: HTMLElement;
}
interface Section {
    href: string;
    url?: string;
    document?: Document | undefined;
    // The installed Section declaration says Document; the implementation
    // returns a promise of Element. Admit the consumed result after awaiting it.
    load?: (request: (url: string) => Promise<unknown>) => unknown;
}
export interface EpubNoteBook {
    archived?: boolean;
    archive?: unknown;
    spine?: { spineItems?: Section[]; get?: (index: number) => Section | undefined };
    packaging?: { manifest?: Record<string, { href: string; type?: string }> };
    package?: { manifest?: Record<string, { href: string; type?: string }> };
    load?: (url: string) => Promise<unknown>;
    resolve?: (href: string) => string;
}
interface EpubNoteContents {
    document: Document;
    sectionIndex?: number;
}
const ORIGIN = 'https://epub.invalid';
const tokens = (value: string | null) => (value || '').split(/\s+/);
const epubType = (element: Element) =>
    tokens(
        element.getAttribute('epub:type') ||
            element.getAttributeNS('http://www.idpf.org/2007/ops', 'type'),
    );

// Book.load parses archive XML in this realm. A loaded section's retained native
// document takes precedence, including documents from another frame.
const loadedNoteDocument = (value: unknown): Document | undefined => {
    if (value instanceof Document) return value;
    if (value instanceof Element) return value.ownerDocument;
    return undefined;
};

/** Ordinary chapter links, backlinks and modified clicks retain normal behavior. */
export const isEpubNoteReference = (link: Element): boolean => {
    if (link.localName !== 'a' || !link.getAttribute('href')) return false;
    if (tokens(link.getAttribute('role')).includes('doc-backlink')) return false;
    if (
        epubType(link).includes('noteref') ||
        tokens(link.getAttribute('role')).includes('doc-noteref')
    )
        return true;
    const href = link.getAttribute('href') || '';
    const legacyTarget = /#_?(?:fn|ftn|footnote|endnote|note)(?:[-_:\d]|$)/i.test(href);
    return (
        legacyTarget &&
        (link.parentElement?.localName === 'sup' ||
            /(?:footnote|noteref)/i.test(link.className || '') ||
            /^\s*\[?\d{1,5}\]?\s*$/.test(link.textContent || ''))
    );
};

const internalUrl = (href: string, base = '/') => {
    if (!href || /^[a-z][\w+.-]*:/i.test(href) || href.startsWith('//') || href.includes('\\'))
        return null;
    try {
        const url = new URL(href, new URL(base, ORIGIN));
        return url.origin === ORIGIN && !url.search ? url : null;
    } catch {
        return null;
    }
};

/** A note target must be declared in this book, never a free-form network URL. */
export const resolveEpubNoteTarget = (
    book: EpubNoteBook,
    contents: EpubNoteContents,
    href: string,
) => {
    const source = book.spine?.get?.(contents.sectionIndex || 0);
    if (!source) return null;
    const url = internalUrl(href, '/' + source.href.replace(/^\/+/, ''));
    if (!url?.hash) return null;
    let id: string;
    try {
        id = decodeURIComponent(url.hash.slice(1));
    } catch {
        return null;
    }
    if (!id || id.length > 512) return null;
    const section = book.spine?.spineItems?.find(
        (candidate) => internalUrl(candidate.href)?.pathname === url.pathname,
    );
    const manifest = book.packaging?.manifest || book.package?.manifest || {};
    const resource =
        section ||
        Object.values(manifest).find(
            (candidate) =>
                ['application/xhtml+xml', 'text/html'].includes(candidate.type || '') &&
                internalUrl(candidate.href)?.pathname === url.pathname,
        );
    if (!resource) return null;
    return {
        id,
        href: resource.href + url.hash,
        section,
        resource,
        sameDocument: internalUrl(source.href)?.pathname === url.pathname,
    };
};

/** Convert untrusted note markup to a bounded React-renderable allowlist. */
export const readEpubNoteContent = (
    target: Element,
): { content: EpubNoteNode[]; truncated: boolean } => {
    const allowed = new Set([
        'p',
        'div',
        'span',
        'em',
        'strong',
        'b',
        'i',
        'u',
        's',
        'small',
        'sup',
        'sub',
        'code',
        'pre',
        'blockquote',
        'ul',
        'ol',
        'li',
        'br',
        'a',
    ]);
    const omit = new Set([
        'script',
        'style',
        'iframe',
        'object',
        'embed',
        'svg',
        'math',
        'form',
        'input',
        'button',
        'video',
        'audio',
        'link',
        'meta',
    ]);
    let remainingNodes = 2000,
        remainingText = 20000,
        truncated = false;
    const visit = (node: Node, depth: number): EpubNoteNode[] => {
        if (--remainingNodes < 0 || remainingText <= 0 || depth > 24) {
            truncated = true;
            return [];
        }
        if (node.nodeType === 3) {
            const raw = node.textContent || '';
            const text = raw.slice(0, remainingText);
            remainingText -= text.length;
            if (text.length < raw.length) truncated = true;
            return [text];
        }
        if (node.nodeType !== 1) return [];
        const element = node as Element,
            tag = element.localName.toLowerCase();
        if (
            omit.has(tag) ||
            tokens(element.getAttribute('role')).includes('doc-backlink') ||
            /(?:footnote-backref|footnote-backlink)/i.test(element.getAttribute('class') || '')
        )
            return [];
        if (tag === 'img') {
            const raw = element.getAttribute('alt') || '';
            const text = raw.slice(0, Math.min(1000, remainingText));
            remainingText -= text.length;
            if (text.length < raw.length) truncated = true;
            return text ? [text] : [];
        }
        const children: EpubNoteNode[] = [];
        // Stop traversing once the budget is used, rather than visiting every
        // remaining sibling only to reject it. Do not copy an unbounded NodeList.
        for (let child = element.firstChild; child; child = child.nextSibling) {
            if (remainingNodes <= 0 || remainingText <= 0) {
                truncated = true;
                break;
            }
            children.push(...visit(child, depth + 1));
        }
        if (!allowed.has(tag)) return children;
        let href: string | undefined;
        if (tag === 'a') {
            try {
                const candidate = new URL(element.getAttribute('href') || '');
                if (['https:', 'http:', 'mailto:'].includes(candidate.protocol))
                    href = candidate.href;
            } catch {
                /* Internal links remain text inside the note. */
            }
        }
        return [
            {
                tag:
                    element === target && tag === 'li'
                        ? 'div'
                        : tag === 'a' && !href
                          ? 'span'
                          : tag,
                children,
                ...(href ? { href } : {}),
            },
        ];
    };
    return { content: visit(target, 0), truncated };
};

export const createEpubNoteController = (
    book: EpubNoteBook,
    onChange: (note: EpubNoteState | null) => void,
) => {
    let generation = 0,
        disposed = false;
    const listeners = new Set<() => void>();
    const close = () => {
        generation++;
        if (!disposed) onChange(null);
    };
    const attach = (contents: EpubNoteContents) => {
        const handleClick = (event: MouseEvent) => {
            if (
                event.defaultPrevented ||
                event.button !== 0 ||
                event.ctrlKey ||
                event.metaKey ||
                event.shiftKey ||
                event.altKey
            )
                return;
            const node = event.target as Element | null;
            const link = node?.closest?.('a[href]') as HTMLElement | null;
            if (!link || !isEpubNoteReference(link)) return;
            // Capture before epub.js's per-anchor onclick handler can navigate.
            event.preventDefault();
            event.stopImmediatePropagation();
            const current = ++generation;
            const resolved = resolveEpubNoteTarget(book, contents, link.getAttribute('href') || '');
            const state: EpubNoteState = {
                label: (link.getAttribute('aria-label') || link.textContent || '')
                    .trim()
                    .slice(0, 160),
                status: 'loading',
                target: resolved?.href || null,
                content: [],
                truncated: false,
                opener: link,
            };
            onChange(state);
            const load = async () => {
                if (!resolved || (!book.archived && !book.archive))
                    throw new Error('Note is not an internal EPUB resource');
                let doc: Document | undefined;
                if (resolved.sameDocument) doc = contents.document;
                else if (resolved.section?.document) doc = resolved.section.document;
                else if (resolved.section?.load && book.load) {
                    const loaded = await resolved.section.load(book.load.bind(book));
                    doc = resolved.section.document || loadedNoteDocument(loaded);
                } else if (book.load && book.resolve)
                    doc = loadedNoteDocument(await book.load(book.resolve(resolved.resource.href)));
                if (!doc) throw new Error('Note document unavailable');
                let target = doc.getElementById(resolved.id);
                if (!target) throw new Error('Note anchor unavailable');
                if (target.localName === 'a' && !(target.textContent || '').trim())
                    target = target.closest('p, li, aside, div') || target;
                const data = readEpubNoteContent(target);
                if (!disposed && current === generation)
                    onChange({ ...state, ...data, status: 'ready' });
            };
            void load().catch(() => {
                if (!disposed && current === generation) onChange({ ...state, status: 'error' });
            });
        };
        contents.document.addEventListener('click', handleClick, true);
        const detach = () => {
            contents.document.removeEventListener('click', handleClick, true);
            listeners.delete(detach);
        };
        listeners.add(detach);
        return detach;
    };
    return {
        attach,
        close,
        dispose: () => {
            disposed = true;
            generation++;
            listeners.forEach((detach) => detach());
        },
    };
};

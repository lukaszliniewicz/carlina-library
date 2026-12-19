import type { BookSearchHighlights } from './bookSearchTypes';
import type { Contents, Rendition } from 'epubjs';

const escapeHtml = (text: string) =>
    text.replace(
        /[&<>"']/g,
        (value) =>
            ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[value]!,
    );

/** React-PDF accepts HTML; every source fragment is escaped before adding our marks. */
export function pdfSearchText(
    str: string,
    itemIndex: number,
    page: number,
    highlights: BookSearchHighlights,
) {
    const ranges = highlights.results
        .flatMap((result, index) => {
            const locator = result.locator;
            return locator.format === 'pdf' && locator.page === page
                ? locator.search_ranges
                      .filter((range) => range.index === itemIndex)
                      .map((range) => ({ ...range, active: highlights.activeIndex === index }))
                : [];
        })
        .sort((a, b) => a.start - b.start);
    let end = 0,
        html = '';
    for (const range of ranges) {
        if (range.start < end || range.end > str.length) continue;
        html += escapeHtml(str.slice(end, range.start));
        html += `<mark class="fl-reader-search-hit${range.active ? ' fl-reader-search-hit-active' : ''}">${escapeHtml(str.slice(range.start, range.end))}</mark>`;
        end = range.end;
    }
    return html + escapeHtml(str.slice(end));
}

// Window's declarations omit these optional per-frame globals. Capture only the
// native operations used here, preserving their actual receiver and constructor.
const nativeHighlights = (view: Window) => {
    const css: unknown = Reflect.get(view, 'CSS');
    const registry: unknown =
        css && typeof css === 'object' ? Reflect.get(css, 'highlights') : null;
    const object = registry && typeof registry === 'object' ? registry : null;
    const remove: unknown = object ? Reflect.get(object, 'delete') : null;
    const store: unknown = object ? Reflect.get(object, 'set') : null;
    const construct: unknown = Reflect.get(view, 'Highlight');
    const clear = () => {
        if (typeof remove !== 'function') return;
        try {
            Reflect.apply(remove, object, ['fl-search']);
            Reflect.apply(remove, object, ['fl-search-active']);
        } catch {
            // An unavailable optional browser API must not break the reader.
        }
    };
    return {
        clear,
        paint: (normal: Range[], active: Range[]): boolean => {
            if (typeof store !== 'function' || typeof construct !== 'function') return false;
            try {
                const normalHighlight: unknown = Reflect.construct(construct, normal);
                const activeHighlight: unknown = Reflect.construct(construct, active);
                Reflect.apply(store, object, ['fl-search', normalHighlight]);
                Reflect.apply(store, object, ['fl-search-active', activeHighlight]);
                return true;
            } catch {
                clear();
                return false;
            }
        },
    };
};

// The ranges painted as the active EPUB match through the Highlight API.
const paintedActiveRanges = (view: Window): Pick<Range, 'getClientRects'>[] => {
    const css: unknown = Reflect.get(view, 'CSS');
    const registry: unknown =
        css && typeof css === 'object' ? Reflect.get(css, 'highlights') : null;
    const get: unknown =
        registry && typeof registry === 'object' ? Reflect.get(registry, 'get') : null;
    if (typeof get !== 'function') return [];
    try {
        const active: unknown = Reflect.apply(get, registry, ['fl-search-active']);
        const values: unknown =
            active && typeof active === 'object' ? Reflect.get(active, 'values') : null;
        if (typeof values !== 'function') return [];
        const ranges: unknown = Reflect.apply(values, active, []);
        return Array.from(ranges as Iterable<unknown>).filter(
            (range): range is Pick<Range, 'getClientRects'> =>
                range !== null &&
                typeof range === 'object' &&
                typeof Reflect.get(range, 'getClientRects') === 'function',
        );
    } catch {
        return [];
    }
};

/** The on-screen box of the active match painted under root, if it is in view. */
export function activeSearchHitBox(root: ParentNode) {
    const boxes = Array.from(root.querySelectorAll('.fl-reader-search-hit-active'), (mark) =>
        mark.getBoundingClientRect(),
    );
    root.querySelectorAll('iframe').forEach((frame) => {
        let doc: Document | null = null;
        try {
            doc = frame.contentDocument;
        } catch {
            return;
        }
        const view = doc?.defaultView;
        if (!doc || !view) return;
        const offset = frame.getBoundingClientRect();
        [
            ...paintedActiveRanges(view).flatMap((range) => Array.from(range.getClientRects())),
            ...Array.from(doc.querySelectorAll('[data-fl-search-match="active"]'), (mark) =>
                mark.getBoundingClientRect(),
            ),
        ].forEach((box) =>
            boxes.push(
                new DOMRect(box.left + offset.left, box.top + offset.top, box.width, box.height),
            ),
        );
    });
    const visible = boxes.filter(
        (box) =>
            box.width > 0 &&
            box.height > 0 &&
            box.right > 0 &&
            box.bottom > 0 &&
            box.left < window.innerWidth &&
            box.top < window.innerHeight,
    );
    if (!visible.length) return null;
    const left = Math.min(...visible.map((box) => box.left));
    const top = Math.min(...visible.map((box) => box.top));
    const right = Math.max(...visible.map((box) => box.right));
    const bottom = Math.max(...visible.map((box) => box.bottom));
    return { left, top, right, bottom };
}

/** Paint transient ranges without changing EPUB text nodes or saved annotations. */
export function epubSearchHighlights(
    rendition: Pick<Rendition, 'getRange'>,
    contents: readonly Pick<Contents, 'document'>[],
    highlights: BookSearchHighlights,
) {
    for (const { document: doc } of contents) {
        const view = doc.defaultView;
        if (!view) continue;
        const native = nativeHighlights(view);
        doc.querySelector('[data-fl-search-overlays]')?.remove();
        native.clear();
        if (!highlights.results.length) continue;
        const normal: Range[] = [],
            active: Range[] = [];
        highlights.results.forEach((result, index) => {
            if (result.locator.format !== 'epub') return;
            try {
                const range = rendition.getRange(result.locator.cfi);
                if (range?.startContainer.ownerDocument === doc)
                    (index === highlights.activeIndex ? active : normal).push(range);
            } catch {
                /* A range outside the visible chapter has no painted match. */
            }
        });
        if (native.paint(normal, active)) {
            if (!doc.getElementById('fl-search-styles')) {
                const style = doc.createElement('style');
                style.id = 'fl-search-styles';
                style.textContent =
                    '::highlight(fl-search){background-color:#fde68a;color:#1c1917}::highlight(fl-search-active){background-color:#fb923c;color:#1c1917;text-decoration:underline;text-decoration-thickness:2px}';
                style.textContent +=
                    'html[data-free-library-display="eink"]::highlight(fl-search){background-color:transparent;color:#111;text-decoration:underline;text-decoration-thickness:2px}html[data-free-library-display="eink"]::highlight(fl-search-active){background-color:#111;color:#fff;text-decoration:underline;text-decoration-thickness:2px}';
                doc.head.append(style);
            }
        } else {
            const layer = doc.createElement('div');
            layer.dataset.flSearchOverlays = '';
            layer.setAttribute('aria-hidden', 'true');
            layer.style.cssText = 'position:absolute;inset:0;pointer-events:none;';
            for (const [ranges, selected] of [
                [normal, false],
                [active, true],
            ] as const) {
                for (const range of ranges)
                    for (const rect of Array.from(range.getClientRects())) {
                        const mark = doc.createElement('span');
                        mark.dataset.flSearchMatch = selected ? 'active' : 'other';
                        mark.style.cssText = `position:absolute;pointer-events:none;background:${selected ? '#fb923c' : '#fde68a'};opacity:.45;border-bottom:${selected ? '2px solid #9a3412' : 'none'};left:${rect.left + view.scrollX}px;top:${rect.top + view.scrollY}px;width:${rect.width}px;height:${rect.height}px;`;
                        layer.append(mark);
                    }
            }
            doc.body.append(layer);
        }
    }
}

import { getEpubFontFamily, type EpubFont } from './epubFonts';
import { resolveEpubLayout, type EpubColumnMode, type EpubReadingWidth } from './epubLayout';
import type { DisplayPreference } from '../../display/displayStore';

export type ReaderSurfaceTone = 'neutral' | 'warm' | 'cool' | 'dark';
export interface EpubAppearance {
    surfaceTone: ReaderSurfaceTone;
    appearanceMode?: 'light' | 'dark';
    displayProfile?: DisplayPreference;
    customBackground: string | null;
    fontSize: number;
    font?: EpubFont;
    lineHeight: number;
    pageMargin: number;
    pageMode: EpubColumnMode;
    readingWidth?: EpubReadingWidth;
}
interface Surface {
    background: string;
    color: string;
    link: string;
    selection: string;
}

// The swatches, iframe and uncovered reading surface share these exact colors.
export const EPUB_SURFACE_THEME: Record<ReaderSurfaceTone, Surface> = {
    neutral: {
        background: '#ffffff',
        color: '#111827',
        link: '#2563eb',
        selection: 'rgba(37, 99, 235, 0.22)',
    },
    warm: {
        background: '#f4ead8',
        color: '#1f2937',
        link: '#92400e',
        selection: 'rgba(217, 119, 6, 0.24)',
    },
    cool: {
        background: '#f8fafc',
        color: '#0f172a',
        link: '#1d4ed8',
        selection: 'rgba(59, 130, 246, 0.22)',
    },
    dark: {
        background: '#111827',
        color: '#f9fafb',
        link: '#93c5fd',
        selection: 'rgba(147, 197, 253, 0.28)',
    },
};
export const EPUB_DARK_SURFACE_THEME: Record<ReaderSurfaceTone, Surface> = {
    neutral: {
        background: '#18222d',
        color: '#e4e9ef',
        link: '#a4c8f0',
        selection: 'rgba(147, 197, 253, 0.24)',
    },
    warm: {
        background: '#29241f',
        color: '#eee4d5',
        link: '#e6bd86',
        selection: 'rgba(230, 189, 134, 0.24)',
    },
    cool: {
        background: '#17272b',
        color: '#dce9e9',
        link: '#94cdd7',
        selection: 'rgba(148, 205, 215, 0.24)',
    },
    dark: {
        background: '#101419',
        color: '#dce2e8',
        link: '#a4c8f0',
        selection: 'rgba(147, 197, 253, 0.24)',
    },
};
export const getEpubBackgroundColors = (mode: 'light' | 'dark') =>
    Object.fromEntries(
        Object.entries(mode === 'dark' ? EPUB_DARK_SURFACE_THEME : EPUB_SURFACE_THEME).map(
            ([key, surface]) => [key, surface.background],
        ),
    ) as Record<ReaderSurfaceTone, string>;

export const EPUB_BACKGROUND_COLORS = Object.fromEntries(
    Object.entries(EPUB_SURFACE_THEME).map(([key, surface]) => [key, surface.background]),
) as Record<ReaderSurfaceTone, string>;

export const normalizeReaderColor = (color: string | null): string | null =>
    color && /^#[\da-f]{6}$/i.test(color) ? color.toLowerCase() : null;
const luminance = (hex: string) => {
    const channel = (offset: number) => {
        const value = parseInt(hex.slice(offset, offset + 2), 16) / 255;
        return value <= 0.04045 ? value / 12.92 : ((value + 0.055) / 1.055) ** 2.4;
    };
    return channel(1) * 0.2126 + channel(3) * 0.7152 + channel(5) * 0.0722;
};
const contrast = (first: string, second: string) => {
    const a = luminance(first),
        b = luminance(second);
    return (Math.max(a, b) + 0.05) / (Math.min(a, b) + 0.05);
};
export const getEpubSurface = ({
    surfaceTone,
    customBackground,
    appearanceMode,
    displayProfile,
}: Pick<
    EpubAppearance,
    'surfaceTone' | 'customBackground' | 'appearanceMode' | 'displayProfile'
>): Surface => {
    if (displayProfile === 'eink')
        return { background: '#ffffff', color: '#111111', link: '#111111', selection: '#d9d9d9' };
    const background = normalizeReaderColor(customBackground);
    if (!background)
        return (appearanceMode === 'dark' ? EPUB_DARK_SURFACE_THEME : EPUB_SURFACE_THEME)[
            surfaceTone
        ];
    // Black/white guarantees at least 4.5:1 text contrast for every opaque sRGB color.
    const lightText = contrast(background, '#ffffff') > contrast(background, '#000000');
    const color = lightText ? '#ffffff' : '#000000';
    const candidate = lightText ? '#93c5fd' : '#1d4ed8';
    return {
        background,
        color,
        link: contrast(background, candidate) >= 4.5 ? candidate : color,
        selection: lightText ? 'rgba(147, 197, 253, 0.28)' : 'rgba(37, 99, 235, 0.22)',
    };
};
export const epubGeometryChanged = (previous: EpubAppearance, next: EpubAppearance) =>
    previous.fontSize !== next.fontSize ||
    (previous.font || 'system') !== (next.font || 'system') ||
    previous.lineHeight !== next.lineHeight ||
    previous.pageMargin !== next.pageMargin ||
    previous.pageMode !== next.pageMode ||
    previous.readingWidth !== next.readingWidth;

const LIVE_STYLE_ID = 'free-library-epub-live-reading-theme';
// Install once per chapter. Updating variables does not replace stylesheets or
// append duplicate rules. In particular, a color preview touches no geometry.
const LIVE_CSS = `html{background:var(--fl-epub-background) !important;font-size:16px !important;} body{background:var(--fl-epub-background) !important;color:var(--fl-epub-color) !important;box-sizing:border-box !important;font-family:var(--fl-epub-font-family) !important;font-size:var(--fl-epub-font-size) !important;line-height:var(--fl-epub-line-height) !important;margin:0 !important;max-width:none !important;min-width:0 !important;width:var(--fl-epub-page-width) !important;height:var(--fl-epub-page-height) !important;column-count:var(--fl-epub-columns) !important;column-width:auto !important;column-gap:var(--fl-epub-gap) !important;column-fill:auto !important;padding:var(--fl-epub-vertical-padding) var(--fl-epub-horizontal-padding) !important;} body *{box-sizing:border-box !important;} html[data-fl-reader-font] body :where(p,li,blockquote,div,section,article,main,span,a,em,strong,b,i,u,h1,h2,h3,h4,h5,h6,small,sup,sub,td,th):not(pre *,code *,svg *,math *){font-family:var(--fl-epub-font-family) !important;} body > main,body > section,body > div{max-width:none !important;width:auto !important;margin-left:0 !important;margin-right:0 !important;column-count:auto !important;column-width:auto !important;} p,li,blockquote{line-height:var(--fl-epub-line-height) !important;} a{color:var(--fl-epub-link) !important;} img,svg{height:auto !important;max-width:100% !important;} ::selection{background:var(--fl-epub-selection) !important;} .free-library-epub-highlight{cursor:pointer !important;}`;
const EINK_CSS = `html[data-free-library-display="eink"] *,html[data-free-library-display="eink"] *::before,html[data-free-library-display="eink"] *::after{animation:none !important;transition:none !important;scroll-behavior:auto !important;box-shadow:none !important;text-shadow:none !important;}html[data-free-library-display="eink"] body :where(p,li,blockquote,div,section,article,main,span,a,em,strong,b,i,u,h1,h2,h3,h4,h5,h6,small,sup,sub,td,th,pre,code,kbd,samp,dt,dd,caption,figcaption,table,thead,tbody,tfoot,tr){color:#111 !important;background-color:transparent !important;}html[data-free-library-display="eink"] .fl-reader-search-hit{background:transparent !important;color:#111 !important;text-decoration:underline !important;text-decoration-thickness:2px !important;}html[data-free-library-display="eink"] .fl-reader-search-hit-active{background:#111 !important;color:#fff !important;outline:2px solid #111 !important;}html[data-free-library-display="eink"] [data-fl-search-match]{background:transparent !important;opacity:1 !important;border-bottom:2px dashed #111 !important;}html[data-free-library-display="eink"] [data-fl-search-match="active"]{outline:2px solid #111 !important;border-bottom-style:solid !important;}`;
interface EpubContents {
    document?: Document;
}
const horizontalMargin = (margin: number) => margin;
const setProperty = (style: CSSStyleDeclaration, name: string, value: string, priority = '') => {
    if (style.getPropertyValue(name) !== value || style.getPropertyPriority(name) !== priority) {
        style.setProperty(name, value, priority);
    }
};
export const applyEpubStylesToContents = (contents: EpubContents, settings: EpubAppearance) => {
    const doc = contents?.document;
    if (!doc?.head || !doc.body) return;
    if (!doc.getElementById(LIVE_STYLE_ID)) {
        const style = doc.createElement('style');
        style.id = LIVE_STYLE_ID;
        style.textContent = LIVE_CSS + EINK_CSS;
        doc.head.appendChild(style);
    }
    const surface = getEpubSurface(settings);
    doc.documentElement.dataset.freeLibraryDisplay = settings.displayProfile || 'standard';
    if (settings.font && settings.font !== 'system')
        doc.documentElement.dataset.flReaderFont = settings.font;
    else delete doc.documentElement.dataset.flReaderFont;
    const values: Record<string, string> = {
        background: surface.background,
        color: surface.color,
        link: surface.link,
        selection: surface.selection,
        'font-family': getEpubFontFamily(settings.font),
        'font-size': `${settings.fontSize}%`,
        'line-height': String(settings.lineHeight),
        'vertical-padding': `${Math.round(settings.pageMargin * 16)}px`,
        'horizontal-padding': `${Math.round(horizontalMargin(settings.pageMargin) * 16)}px`,
    };
    for (const [name, value] of Object.entries(values))
        setProperty(doc.documentElement.style, `--fl-epub-${name}`, value);
    // Match the old reader's priority against publisher inline formatting.
    for (const [name, value] of Object.entries({
        background: 'var(--fl-epub-background)',
        color: 'var(--fl-epub-color)',
        'font-family': 'var(--fl-epub-font-family)',
        'font-size': 'var(--fl-epub-font-size)',
        'line-height': 'var(--fl-epub-line-height)',
    }))
        setProperty(doc.body.style, name, value, 'important');
    setProperty(doc.documentElement.style, 'background', 'var(--fl-epub-background)', 'important');
    // Publisher root em/rem sizing must not alter the reader's margin units.
    setProperty(doc.documentElement.style, 'font-size', '16px', 'important');
    const iframe = doc.defaultView?.frameElement as HTMLElement | null;
    if (iframe) setProperty(iframe.style, 'background-color', surface.background);
};

// This small adapter is deliberately specific to the installed epub.js 0.3.93
// default manager. Keep its capability guards and real-engine browser regression
// when upgrading: a same-size rendition.resize() is a no-op; clear()+display()
// destroys the iframe. All writes, expansion and positioning here are synchronous.
interface EpubView {
    contents?: EpubContents;
    offset: () => { left: number; top: number };
    width: () => number;
    locationOf: (cfi: string) => { left: number; top: number };
    pane?: { render: () => void };
    size?: (width: number, height: number) => void;
}
interface EpubManager {
    layout?: {
        name?: string;
        width?: number;
        height?: number;
        divisor?: number;
        gap?: number;
        format?: (contents: EpubContents, ...args: unknown[]) => unknown;
    };
    resize?:
        ((width?: number | string, height?: number | string, cfi?: string) => void) | undefined;
    stage?: {
        size: (
            width?: number | string,
            height?: number | string,
        ) => { width: number; height: number };
    };
    _stageSize?: { width: number; height: number };
    _bounds?: unknown;
    bounds?: () => unknown;
    viewSettings?: { width?: number; height?: number };
    settings: { gap?: number; direction?: string; axis?: string };
    views?: {
        find: (section: unknown) => EpubView | undefined;
        forEach: (callback: (view: EpubView) => void) => void;
    };
    updateLayout?: () => void;
    scrollTo?: (left: number, top: number, silent: boolean) => void;
    moveTo?: (offset: { left: number; top: number }, width: number) => void;
}
interface EpubRendition {
    book?: { spine?: { get: (cfi: string) => unknown } };
    manager?: EpubManager;
    spread?: (spread: string, min: number) => void;
}
export const applyEpubReadingTheme = (
    contents: readonly EpubContents[],
    settings: EpubAppearance,
    container?: HTMLElement | null,
) => {
    const surface = getEpubSurface(settings);
    if (container) setProperty(container.style, 'background-color', surface.background);
    if (container?.parentElement)
        setProperty(container.parentElement.style, 'background-color', surface.background);
    contents.forEach((entry) => applyEpubStylesToContents(entry, settings));
};
export const getEpubPageGap = (margin: number, rootFontSize = 16, vertical = false) =>
    2 * Math.round((vertical ? margin : horizontalMargin(margin)) * rootFontSize);
export const reflowEpubInPlace = (
    rendition: EpubRendition,
    anchor: string,
    settings: EpubAppearance,
    container?: HTMLElement | null,
): boolean => {
    const manager = rendition.manager;
    const section = rendition.book?.spine?.get(anchor);
    const view = section ? manager?.views?.find(section) : undefined;
    if (
        !view ||
        manager?.layout?.name !== 'reflowable' ||
        !manager.settings ||
        !manager.updateLayout ||
        !manager.scrollTo ||
        !manager.moveTo ||
        !rendition.spread ||
        typeof view.locationOf !== 'function' ||
        typeof view.offset !== 'function' ||
        typeof view.width !== 'function'
    )
        return false;
    const available = container?.parentElement?.clientWidth || manager.layout.width || 1280;
    const resolved = resolveEpubLayout(settings, available);
    if (container && manager.stage) {
        // Resize the existing stage, not rendition.resize(), whose default
        // implementation clears every view. Keep all geometry writes in this task.
        container.style.width = `${resolved.width}px`;
        container.style.marginInline = 'auto';
        const size = manager.stage.size(resolved.width, container.clientHeight);
        manager._stageSize = size;
        manager._bounds = manager.bounds?.();
        if (manager.viewSettings) Object.assign(manager.viewSettings, size);
        manager.views?.forEach((current) => current.size?.(size.width, size.height));
    }
    manager.settings.gap = getEpubPageGap(settings.pageMargin);
    rendition.spread(resolved.columns === 2 ? 'always' : 'none', 0);
    const offset = view.offset();
    const width = view.width();
    manager.scrollTo(
        offset.left + (manager.settings.direction === 'rtl' ? width : 0),
        offset.top,
        true,
    );
    manager.moveTo(view.locationOf(anchor), width);
    manager.views?.forEach((current) => current.pane?.render());
    return true;
};

/** Install before the rendition starts displaying its first chapter. */
export const installEpubLayout = (
    rendition: EpubRendition,
    container: HTMLElement,
    getSettings: () => EpubAppearance,
    getAnchor: () => string,
    beforeReflow: (anchor: string) => void,
    afterReflow: () => void,
): (() => void) => {
    const manager = rendition.manager;
    const layout = manager?.layout;
    if (!manager || layout?.name !== 'reflowable' || !layout.format) return () => undefined;
    const originalFormat = layout.format;
    const originalResize = manager.resize;
    let disposed = false;
    const initial = resolveEpubLayout(
        getSettings(),
        container.parentElement?.clientWidth || container.clientWidth,
    );
    container.style.width = `${initial.width}px`;
    container.style.marginInline = 'auto';
    manager.settings.gap = getEpubPageGap(getSettings().pageMargin);
    rendition.spread?.(initial.columns === 2 ? 'always' : 'none', 0);

    layout.format = function (contents, ...args) {
        const settings = getSettings();
        applyEpubStylesToContents(contents, settings);
        const result = originalFormat.call(this, contents, ...args);
        const style = contents.document?.documentElement.style;
        if (style) {
            // column-width alone is a browser hint. Rounding, publisher CSS and
            // initial post-layout hooks could turn a requested spread into one
            // column. Use an explicit count and the same exact stage dimensions.
            for (const [name, value] of Object.entries({
                'page-width': `${layout.width}px`,
                'page-height': `${layout.height}px`,
                columns: String(layout.divisor || 1),
                gap: `${layout.gap || 0}px`,
            }))
                setProperty(style, `--fl-epub-${name}`, value);
        }
        return result;
    };
    const resize = (
        width?: number | string,
        height?: number | string,
        requestedAnchor?: string,
    ) => {
        if (disposed) return;
        const anchor = requestedAnchor || getAnchor();
        if (!anchor) {
            originalResize?.call(manager, width, height, requestedAnchor);
            return;
        }
        beforeReflow(anchor);
        try {
            if (!reflowEpubInPlace(rendition, anchor, getSettings(), container)) {
                originalResize?.call(manager, width, height, requestedAnchor);
            }
        } finally {
            afterReflow();
        }
    };
    manager.resize = resize;
    return () => {
        disposed = true;
        layout.format = originalFormat;
        if (manager.resize === resize) manager.resize = originalResize;
    };
};

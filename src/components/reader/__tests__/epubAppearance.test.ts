import { describe, expect, jest, test } from '@jest/globals';
import {
    applyEpubReadingTheme,
    applyEpubStylesToContents,
    epubGeometryChanged,
    EPUB_BACKGROUND_COLORS,
    EPUB_SURFACE_THEME,
    EPUB_DARK_SURFACE_THEME,
    getEpubBackgroundColors,
    getEpubPageGap,
    getEpubSurface,
    normalizeReaderColor,
    reflowEpubInPlace,
    type EpubAppearance,
} from '../epubAppearance';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing epubAppearance fixture value.');
    return value;
}

const defaults: EpubAppearance = {
    surfaceTone: 'neutral',
    customBackground: null,
    fontSize: 100,
    lineHeight: 1.65,
    pageMargin: 1.25,
    pageMode: 'spread',
};
const newDocument = () => document.implementation.createHTMLDocument('Synthetic chapter');

const contrastRatio = (a: string, b: string) => {
    const luminance = (hex: string) => {
        const rgb = hex
            .slice(1)
            .match(/../g)!
            .map((v) => parseInt(v, 16) / 255);
        const linear = rgb.map((v) => (v <= 0.04045 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4));
        return linear.reduce((sum, v, i) => sum + v * required([0.2126, 0.7152, 0.0722][i]), 0);
    };
    const values = [luminance(a), luminance(b)].sort((x, y) => y - x);
    return (required(values[0]) + 0.05) / (required(values[1]) + 0.05);
};

describe('EPUB appearance', () => {
    test('e-ink derives white paper without changing saved tone, font or geometry', () => {
        const normal = {
            ...defaults,
            surfaceTone: 'warm' as const,
            customBackground: '#abcdef',
            appearanceMode: 'dark' as const,
        };
        const before = JSON.stringify(normal);
        const eink = { ...normal, displayProfile: 'eink' as const };
        expect(getEpubSurface(eink)).toEqual({
            background: '#ffffff',
            color: '#111111',
            link: '#111111',
            selection: '#d9d9d9',
        });
        expect(epubGeometryChanged(normal, eink)).toBe(false);
        const doc = newDocument();
        doc.body.innerHTML = '<p>Retained text.</p><img src="original.png" />';
        const paragraph = doc.querySelector('p');
        applyEpubStylesToContents({ document: doc }, eink);
        expect(doc.documentElement.dataset.freeLibraryDisplay).toBe('eink');
        expect(doc.querySelector('p')).toBe(paragraph);
        expect(doc.querySelector('img')?.getAttribute('src')).toBe('original.png');
        applyEpubStylesToContents({ document: doc }, normal);
        expect(doc.documentElement.dataset.freeLibraryDisplay).toBe('standard');
        expect(doc.documentElement.style.getPropertyValue('--fl-epub-background')).toBe('#abcdef');
        expect(JSON.stringify(normal)).toBe(before);
        expect(doc.head.querySelectorAll('style')).toHaveLength(1);
    });
    test('dark appearance uses matching readable swatches and preserves custom backgrounds', () => {
        const swatches = getEpubBackgroundColors('dark');
        for (const tone of Object.keys(
            EPUB_DARK_SURFACE_THEME,
        ) as EpubAppearance['surfaceTone'][]) {
            const surface = getEpubSurface({
                ...defaults,
                appearanceMode: 'dark',
                surfaceTone: tone,
            });
            expect(surface.background).toBe(swatches[tone]);
            expect(contrastRatio(surface.background, surface.color)).toBeGreaterThanOrEqual(4.5);
            expect(contrastRatio(surface.background, surface.link)).toBeGreaterThanOrEqual(4.5);
        }
        expect(
            getEpubSurface({ ...defaults, appearanceMode: 'dark', customBackground: '#abcdef' })
                .background,
        ).toBe('#abcdef');
    });

    test('preserves the actual EPUB palette rather than the former shell colors', () => {
        expect(EPUB_BACKGROUND_COLORS).toEqual({
            neutral: '#ffffff',
            warm: '#f4ead8',
            cool: '#f8fafc',
            dark: '#111827',
        });
        for (const tone of Object.keys(EPUB_SURFACE_THEME) as EpubAppearance['surfaceTone'][]) {
            expect(getEpubSurface({ ...defaults, surfaceTone: tone }).background).toBe(
                EPUB_BACKGROUND_COLORS[tone],
            );
        }
    });
    test.each([
        'red',
        '#fff',
        '#abcd1234',
        '#123456; color:red',
        'url(example)',
        'var(--external)',
        null,
    ])('rejects non-opaque-hex custom colors: %s', (color) => {
        expect(normalizeReaderColor(color)).toBeNull();
        expect(getEpubSurface({ ...defaults, customBackground: color })).toEqual(
            EPUB_SURFACE_THEME.neutral,
        );
    });
    test('normalizes the native picker value', () =>
        expect(normalizeReaderColor('#AbCdEf')).toBe('#abcdef'));
    test('custom text and links meet 4.5:1 contrast throughout the sRGB cube sample', () => {
        for (const r of [0, 51, 102, 153, 204, 255])
            for (const g of [0, 51, 102, 153, 204, 255])
                for (const b of [0, 51, 102, 153, 204, 255]) {
                    const hex =
                        '#' + [r, g, b].map((n) => n.toString(16).padStart(2, '0')).join('');
                    const surface = getEpubSurface({ ...defaults, customBackground: hex });
                    expect(contrastRatio(hex, surface.color)).toBeGreaterThanOrEqual(4.5);
                    expect(contrastRatio(hex, surface.link)).toBeGreaterThanOrEqual(4.5);
                }
    });
    test('colors do not invalidate pagination', () => {
        expect(epubGeometryChanged(defaults, { ...defaults, surfaceTone: 'dark' })).toBe(false);
        expect(epubGeometryChanged(defaults, { ...defaults, customBackground: '#abcdef' })).toBe(
            false,
        );
        expect(epubGeometryChanged(defaults, defaults)).toBe(false);
    });
    test.each([
        { fontSize: 110 },
        { font: 'literata' as const },
        { lineHeight: 1.8 },
        { pageMargin: 1.6 },
        { pageMode: 'single' as const },
    ])('geometry change is recognized: %j', (change) =>
        expect(epubGeometryChanged(defaults, { ...defaults, ...change })).toBe(true),
    );
    test('updates one persistent stylesheet, without growing CSS rules or replacing text', () => {
        const doc = newDocument();
        doc.body.innerHTML = '<p id="stable">A stable passage.</p>';
        const paragraph = doc.querySelector('p');
        applyEpubStylesToContents({ document: doc }, defaults);
        const stylesheet = doc.head.querySelector('style');
        const css = stylesheet!.textContent;
        for (let i = 0; i < 30; i++)
            applyEpubStylesToContents(
                { document: doc },
                { ...defaults, surfaceTone: i % 2 ? 'dark' : 'warm' },
            );
        expect(doc.head.querySelectorAll('style')).toHaveLength(1);
        expect(doc.head.querySelector('style')).toBe(stylesheet);
        expect(stylesheet!.textContent).toBe(css);
        expect(doc.querySelector('p')).toBe(paragraph);
        expect(doc.documentElement.style.getPropertyValue('--fl-epub-font-size')).toBe('100%');
        expect(doc.documentElement.style.getPropertyValue('--fl-epub-line-height')).toBe('1.65');
        expect(doc.documentElement.style.getPropertyValue('--fl-epub-background')).toBe('#111827');
    });
    test('matches uncovered shell to the chapter and tolerates contents still loading', () => {
        const container = document.createElement('div');
        const doc = newDocument();
        applyEpubReadingTheme(
            [{ document: doc }, {}],
            { ...defaults, surfaceTone: 'warm' },
            container,
        );
        expect(container.style.backgroundColor).toBe('rgb(244, 234, 216)');
        expect(doc.documentElement.style.getPropertyValue('--fl-epub-background')).toBe('#f4ead8');
    });
});

const fakeRendition = () => {
    const order: string[] = [];
    const view = {
        contents: { document: newDocument() },
        offset: () => ({ left: 12, top: 3 }),
        width: () => 12000,
        locationOf: jest.fn<(cfi: string) => { left: number; top: number }>(() => ({
            left: 4321,
            top: 0,
        })),
        pane: {
            render: jest.fn(() => {
                order.push('annotations');
            }),
        },
    };
    const section = { index: 1 };
    const manager = {
        layout: { name: 'reflowable' },
        settings: { gap: 0, direction: 'ltr', axis: 'horizontal' },
        views: {
            find: jest.fn(() => view),
            forEach: (callback: (value: typeof view) => void) => callback(view),
        },
        updateLayout: jest.fn(),
        scrollTo: jest.fn<(left: number, top: number, silent: boolean) => void>(() => {
            order.push('origin');
        }),
        moveTo: jest.fn<(offset: { left: number; top: number }, width: number) => void>(() => {
            order.push('anchor');
        }),
    };
    return {
        manager,
        book: { spine: { get: jest.fn(() => section) } },
        spread: jest.fn<(spread: string, min: number) => void>(() => {
            order.push('layout');
        }),
        clear: jest.fn(),
        display: jest.fn(),
        view,
        order,
    };
};

describe('epub.js in-place reflow adapter', () => {
    test('updates metrics and the anchor before returning, without display or clear', () => {
        const rendition = fakeRendition();
        expect(reflowEpubInPlace(rendition, 'exact-cfi', defaults)).toBe(true);
        expect(rendition.order).toEqual(['layout', 'origin', 'anchor', 'annotations']);
        expect(rendition.spread).toHaveBeenCalledWith('always', 0);
        expect(rendition.view.locationOf).toHaveBeenCalledWith('exact-cfi');
        expect(rendition.manager.moveTo).toHaveBeenCalledWith({ left: 4321, top: 0 }, 12000);
        expect(rendition.manager.settings.gap).toBe(getEpubPageGap(defaults.pageMargin));
        expect(rendition.clear).not.toHaveBeenCalled();
        expect(rendition.display).not.toHaveBeenCalled();
    });
    test('supports single pages and the right-to-left origin convention', () => {
        const rendition = fakeRendition();
        rendition.manager.settings.direction = 'rtl';
        expect(reflowEpubInPlace(rendition, 'exact-cfi', { ...defaults, pageMode: 'single' })).toBe(
            true,
        );
        expect(rendition.spread).toHaveBeenCalledWith('none', 0);
        expect(rendition.manager.scrollTo).toHaveBeenCalledWith(12012, 3, true);
    });
    test('uses vertical spacing for vertical writing', () => {
        const rendition = fakeRendition();
        rendition.manager.settings.axis = 'vertical';
        expect(reflowEpubInPlace(rendition, 'exact-cfi', defaults)).toBe(true);
        expect(rendition.manager.settings.gap).toBe(40);
    });
    test('fixed-layout and unsupported managers return to the guarded public-API path', () => {
        const rendition = fakeRendition();
        rendition.manager.layout.name = 'pre-paginated';
        expect(reflowEpubInPlace(rendition, 'exact-cfi', defaults)).toBe(false);
        expect(rendition.spread).not.toHaveBeenCalled();
        expect(rendition.clear).not.toHaveBeenCalled();
        expect(reflowEpubInPlace({}, 'exact-cfi', defaults)).toBe(false);
    });
});

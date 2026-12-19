import { EPUB_FONT_FACES } from './epubFontFaces';

export type EpubFont = 'system' | keyof typeof EPUB_FONT_FACES;
export const EPUB_FONT_NAMES: Record<EpubFont, string> = {
    system: 'System sans-serif',
    literata: 'Literata',
    'source-serif-4': 'Source Serif 4',
    'atkinson-hyperlegible': 'Atkinson Hyperlegible',
    lexend: 'Lexend',
    opendyslexic: 'OpenDyslexic',
};
export const getEpubFontFamily = (font: EpubFont = 'system') =>
    font === 'system'
        ? 'system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif'
        : `"FreeLibrary-${font}", system-ui, sans-serif`;

const files = new Map<string, Promise<ArrayBuffer>>();
const documents = new WeakMap<Document, Map<EpubFont, Promise<void>>>();
const loadFile = (url: string) => {
    const cached = files.get(url);
    if (cached) return cached;
    const controller = new AbortController();
    const timeout = setTimeout(() => controller.abort(), 8000);
    const request = fetch(url, { signal: controller.signal, cache: 'force-cache' })
        .then((response) => {
            if (!response.ok) throw new Error('reader_font_unavailable');
            return response.arrayBuffer();
        })
        .catch((error) => {
            files.delete(url);
            throw error;
        })
        .finally(() => clearTimeout(timeout));
    files.set(url, request);
    return request;
};

// Fetch only the chosen family. Decoded faces are prepared in each chapter
// before changing its CSS, preventing a fallback-font flash and late page drift.
export const prepareEpubFont = async (font: EpubFont, docs: Document[], baseUrl: string) => {
    if (font === 'system') return;
    const faces = EPUB_FONT_FACES[font];
    const sources = await Promise.all(
        faces.map(async (face) => ({
            face,
            source: await loadFile(new URL(face.file, baseUrl).href),
        })),
    );
    await Promise.all(
        docs.map((doc) => {
            let installed = documents.get(doc);
            if (!installed) {
                installed = new Map();
                documents.set(doc, installed);
            }
            const cached = installed.get(font);
            if (cached) return cached;
            const request = Promise.all(
                sources.map(async ({ face, source }) => {
                    const fontFace = new FontFace(`FreeLibrary-${font}`, source, {
                        weight: face.weight,
                        style: face.style,
                        ...('unicodeRange' in face ? { unicodeRange: face.unicodeRange } : {}),
                    });
                    await fontFace.load();
                    return fontFace;
                }),
            )
                .then((loaded) => {
                    loaded.forEach((face) => doc.fonts.add(face));
                })
                .catch((error) => {
                    installed.delete(font);
                    throw error;
                });
            installed.set(font, request);
            return request;
        }),
    );
};

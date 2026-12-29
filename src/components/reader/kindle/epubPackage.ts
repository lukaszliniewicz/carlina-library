// The file that epub.js takes in as well, so that a reader does not fetch it twice.
import JSZip from 'jszip/dist/jszip';
import type { MobiBook } from '../../../vendor/foliate-js/mobi.js';
import type { ConversionContext, OutputResource, StyleSheetFile } from './kindleResources';
import type { ResolvedTocEntry } from './kindleToc';
import { EPUB_NS, escapeAttribute, escapeText, pad5, XHTML_NS } from './kindleXhtml';

const FIXED_ZIP_DATE = new Date(Date.UTC(1980, 0, 1, 0, 0, 0));
const FIXED_MODIFIED = '2000-01-01T00:00:00Z';

interface EpubOptions {
    identifier: string;
    title: string;
    authors: readonly string[];
    language: string;
    ctx: ConversionContext;
    toc: readonly ResolvedTocEntry[];
    sections: readonly { path: string; text: string }[];
    linear: readonly boolean[];
    coverPath: string | null;
}

export function normalizeLanguage(value: unknown, fallback: string | undefined) {
    const raw = Array.isArray(value)
        ? value.find((item): item is string => typeof item === 'string' && item.trim() !== '')
        : value;
    const candidate = (typeof raw === 'string' && raw.trim()) || (fallback ?? '').trim() || 'und';
    const normalized = candidate.replace(/_/g, '-');
    return /^[A-Za-z]{1,8}(?:-[A-Za-z0-9]{1,8})*$/.test(normalized) ? normalized : 'und';
}

function navEntries(entries: readonly ResolvedTocEntry[]): string {
    return entries
        .map((entry) => {
            const children = entry.subitems ? `\n<ol>\n${navEntries(entry.subitems)}\n</ol>\n` : '';
            const link = entry.href
                ? `<a href="${escapeAttribute(entry.href)}">${escapeText(entry.label)}</a>`
                : escapeText(entry.label);
            return `<li>${link}${children}</li>`;
        })
        .join('\n');
}

function buildNavXhtml(language: string, toc: readonly ResolvedTocEntry[]) {
    const lang = escapeAttribute(language);
    return `<?xml version="1.0" encoding="utf-8"?>
<!DOCTYPE html>
<html xmlns="${XHTML_NS}" xmlns:epub="${EPUB_NS}" xml:lang="${lang}" lang="${lang}">
<head>
<meta charset="utf-8"/>
<title>Contents</title>
</head>
<body>
<nav epub:type="toc" id="toc">
<h1>Contents</h1>
<ol>
${navEntries(toc)}
</ol>
</nav>
</body>
</html>
`;
}

function buildTocNcx(
    uid: string,
    title: string,
    author: string | undefined,
    toc: readonly ResolvedTocEntry[],
) {
    let playOrder = 0;
    let maxDepth = 1;
    const points = (entries: readonly ResolvedTocEntry[], depth: number): string => {
        maxDepth = Math.max(maxDepth, depth);
        return entries
            .map((entry) => {
                const order = ++playOrder;
                const children = entry.subitems ? points(entry.subitems, depth + 1) : '';
                return `<navPoint id="navPoint-${order}" playOrder="${order}">\n<navLabel><text>${escapeText(entry.label)}</text></navLabel>\n<content src="${escapeAttribute(entry.href)}"/>\n${children}</navPoint>`;
            })
            .join('\n');
    };
    const navPoints = points(toc, 1);
    return `<?xml version="1.0" encoding="utf-8"?>
<ncx xmlns="http://www.daisy.org/z3986/2005/ncx/" version="2005-1">
<head>
<meta name="dtb:uid" content="${escapeAttribute(uid)}"/>
<meta name="dtb:depth" content="${maxDepth}"/>
<meta name="dtb:totalPageCount" content="0"/>
<meta name="dtb:maxPageNumber" content="0"/>
</head>
<docTitle><text>${escapeText(title)}</text></docTitle>
${author ? `<docAuthor><text>${escapeText(author)}</text></docAuthor>\n` : ''}<navMap>
${navPoints}
</navMap>
</ncx>
`;
}

function buildContainerXml() {
    return `<?xml version="1.0" encoding="utf-8"?>
<container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container">
<rootfiles>
<rootfile full-path="OEBPS/content.opf" media-type="application/oebps-package+xml"/>
</rootfiles>
</container>
`;
}

/** The size of the pages where the book has fixed ones. */
export function pageSize({ rendition }: MobiBook): string | null {
    const { width, height } = (rendition?.layout === 'pre-paginated' && rendition.viewport) || {};
    return width && height ? `width=${width}, height=${height}` : null;
}

function packageMetadata(options: EpubOptions, resources: readonly OutputResource[]): string[] {
    const cover = resources.find((resource) => resource.path === options.coverPath);
    const viewport = pageSize(options.ctx.book);
    return [
        `<dc:identifier id="book-id">${escapeText(options.identifier)}</dc:identifier>`,
        `<dc:title>${escapeText(options.title)}</dc:title>`,
        ...options.authors.map((author) => `<dc:creator>${escapeText(author)}</dc:creator>`),
        `<dc:language>${escapeText(options.language)}</dc:language>`,
        `<meta property="dcterms:modified">${FIXED_MODIFIED}</meta>`,
        ...(cover ? [`<meta name="cover" content="${escapeAttribute(cover.id)}"/>`] : []),
        ...(options.ctx.book.rendition?.layout === 'pre-paginated'
            ? ['<meta property="rendition:layout">pre-paginated</meta>']
            : []),
        ...(viewport ? [`<meta property="rendition:viewport">${escapeText(viewport)}</meta>`] : []),
    ];
}

function packageManifest(
    options: EpubOptions,
    resources: readonly OutputResource[],
    stylesheets: readonly StyleSheetFile[],
): string[] {
    return [
        '<item id="nav" href="nav.xhtml" media-type="application/xhtml+xml" properties="nav"/>',
        '<item id="ncx" href="toc.ncx" media-type="application/x-dtbncx+xml"/>',
        ...stylesheets.map(
            (sheet) =>
                `<item id="${escapeAttribute(sheet.id)}" href="${escapeAttribute(sheet.path)}" media-type="text/css"/>`,
        ),
        ...resources.map((resource) => {
            const properties =
                resource.path === options.coverPath ? ' properties="cover-image"' : '';
            return `<item id="${escapeAttribute(resource.id)}" href="${escapeAttribute(resource.path)}" media-type="${escapeAttribute(resource.mediaType)}"${properties}/>`;
        }),
        ...options.sections.map((_, index) => {
            const number = pad5(index + 1);
            return `<item id="text-${number}" href="text/${number}.xhtml" media-type="application/xhtml+xml"/>`;
        }),
    ];
}

function buildPackageOpf(
    options: EpubOptions,
    resources: readonly OutputResource[],
    stylesheets: readonly StyleSheetFile[],
) {
    const attributes = ['toc="ncx"'];
    if (options.ctx.book.dir && /^(?:ltr|rtl|default)$/i.test(options.ctx.book.dir)) {
        attributes.push(`page-progression-direction="${options.ctx.book.dir.toLowerCase()}"`);
    }
    const spine = options.sections.map((_, index) => {
        const number = pad5(index + 1);
        const linear = options.linear[index] === false ? ' linear="no"' : '';
        return `<itemref idref="text-${number}"${linear}/>`;
    });
    const lang = escapeAttribute(options.language);
    return `<?xml version="1.0" encoding="utf-8"?>
<package xmlns="http://www.idpf.org/2007/opf" version="3.0" unique-identifier="book-id" xml:lang="${lang}">
<metadata xmlns:dc="http://purl.org/dc/elements/1.1/">
${packageMetadata(options, resources).join('\n')}
</metadata>
<manifest>
${packageManifest(options, resources, stylesheets).join('\n')}
</manifest>
<spine ${attributes.join(' ')}>
${spine.join('\n')}
</spine>
</package>
`;
}

function byPath<T extends { path: string }>(values: readonly T[]): T[] {
    return [...values].sort((a, b) => (a.path < b.path ? -1 : a.path > b.path ? 1 : 0));
}

export async function writeEpub(options: EpubOptions) {
    const resources = byPath([...options.ctx.resources.values()]);
    const stylesheets = byPath([...options.ctx.stylesheets.values()]);
    const zip = new JSZip();
    const add = (name: string, data: string | Uint8Array, compression: 'STORE' | 'DEFLATE') =>
        zip.file(name, data, {
            date: FIXED_ZIP_DATE,
            createFolders: false,
            compression,
            compressionOptions: { level: 6 },
            binary: typeof data !== 'string',
        });
    add('mimetype', 'application/epub+zip', 'STORE');
    const files: [string, string | Uint8Array][] = [
        ['META-INF/container.xml', buildContainerXml()],
        ['OEBPS/content.opf', buildPackageOpf(options, resources, stylesheets)],
        ['OEBPS/nav.xhtml', buildNavXhtml(options.language, options.toc)],
        [
            'OEBPS/toc.ncx',
            buildTocNcx(options.identifier, options.title, options.authors[0], options.toc),
        ],
    ];
    for (const sheet of stylesheets) files.push([`OEBPS/${sheet.path}`, sheet.text]);
    for (const resource of resources) files.push([`OEBPS/${resource.path}`, resource.bytes]);
    for (const section of options.sections) files.push([`OEBPS/${section.path}`, section.text]);
    for (const [name, data] of files) add(name, data, 'DEFLATE');
    const output = await zip.generateAsync({
        type: 'uint8array',
        compression: 'DEFLATE',
        compressionOptions: { level: 6 },
        mimeType: 'application/epub+zip',
        platform: 'DOS',
    });
    const buffer = new ArrayBuffer(output.byteLength);
    new Uint8Array(buffer).set(output);
    return buffer;
}

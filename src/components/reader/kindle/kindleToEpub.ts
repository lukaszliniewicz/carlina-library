import { __ } from '@wordpress/i18n';
import { MOBI } from '../../../vendor/foliate-js/mobi.js';
import type { MobiBook } from '../../../vendor/foliate-js/mobi.js';
import { normalizeLanguage, pageSize, writeEpub } from './epubPackage';
import { failUnreadable, preflightKindle } from './kindleHeader';
import type { ConversionContext } from './kindleResources';
import { loadCover } from './kindleResources';
import { buildSectionFiles, loadDocuments, prepareAnchors, processDocuments } from './kindleText';
import { headingToc, resolveToc } from './kindleToc';
import { collapseWhitespace } from './kindleXhtml';

async function decompressZlib(data: Uint8Array) {
    if (typeof DecompressionStream === 'undefined') failUnreadable();
    const copy = new ArrayBuffer(data.byteLength);
    new Uint8Array(copy).set(data);
    const stream = new Blob([copy]).stream().pipeThrough(new DecompressionStream('deflate'));
    return new Uint8Array(await new Response(stream).arrayBuffer());
}

async function sha256Hex(bytes: ArrayBuffer) {
    const subtle = globalThis.crypto?.subtle;
    if (!subtle) failUnreadable();
    const copy = new Uint8Array(bytes.byteLength);
    copy.set(new Uint8Array(bytes));
    const digest = await subtle.digest('SHA-256', copy.buffer);
    return Array.from(new Uint8Array(digest), (byte) => byte.toString(16).padStart(2, '0')).join(
        '',
    );
}

async function convertBook(mobi: MOBI, book: MobiBook, identifier: string) {
    const ctx: ConversionContext = {
        mobi,
        book,
        isKf8: mobi.headers.mobi.version >= 8,
        resources: new Map(),
        recordResources: new Map(),
        flowResources: new Map(),
        stylesheets: new Map(),
    };
    const metadata = book.metadata;
    const title = collapseWhitespace(metadata.title ?? '') || __('Untitled', 'free-library');
    const authors = (metadata.author ?? [])
        .map((author) => collapseWhitespace(author))
        .filter((author) => author !== '');
    const language = normalizeLanguage(metadata.language, mobi.headers.mobi.language);
    const docs = await loadDocuments(book);
    const targets = await prepareAnchors(ctx, docs, book);
    const brought = resolveToc(ctx, book.toc, docs, targets);
    await processDocuments(ctx, docs, targets);
    // After the cleaning, which may have taken headings away.
    const toc = brought.length ? brought : headingToc(title, docs);
    const coverPath = await loadCover(ctx);
    const sections = buildSectionFiles(docs, book.sections, title, language, pageSize(book));
    return writeEpub({
        identifier,
        title,
        authors,
        language,
        ctx,
        toc,
        sections: sections.files,
        linear: sections.linear,
        coverPath,
    });
}

/** Turn a MOBI or AZW3 (KF8) without copy protection into an EPUB, in memory. */
export async function kindleToEpub(bytes: ArrayBuffer): Promise<ArrayBuffer> {
    try {
        preflightKindle(bytes);
        const identifier = `urn:sha256:${await sha256Hex(bytes)}`;
        const mobi = new MOBI({ unzlib: decompressZlib });
        const book = await mobi.open(new Blob([bytes]));
        return await convertBook(mobi, book, identifier);
    } catch (error) {
        if (
            error instanceof Error &&
            (error.message === 'kindle_protected' || error.message === 'kindle_unreadable')
        ) {
            throw error;
        }
        throw new Error('kindle_unreadable');
    }
}

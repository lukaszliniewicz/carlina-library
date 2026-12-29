import { __, sprintf } from '@wordpress/i18n';
import { isRecord } from './records';

const TECHNICAL_DOWNLOAD_LABELS = new Set(['main', 'default', 'original', 'primary']);

const GENERIC_DOWNLOAD_KINDS = new Set([
    '',
    'document',
    'documents',
    'file',
    'files',
    'resource',
    'resources',
    'url',
    'link',
    'links',
    'generic',
    'binary',
    'application/octet-stream',
    'binary/octet-stream',
    'application/binary',
    'application/document',
    'audio',
    'video',
    'image',
    'images',
    'text',
    'application',
    'book',
    'books',
    'ebook',
    'ebooks',
    'media',
    'attachment',
    'attachments',
    ...TECHNICAL_DOWNLOAD_LABELS,
]);

const MIME_TO_DOWNLOAD_FORMAT: Record<string, string> = {
    'application/pdf': 'PDF',
    'application/epub+zip': 'EPUB',
    'application/epub': 'EPUB',
    'application/x-mobipocket-ebook': 'MOBI',
    'application/x-mobi8-ebook': 'AZW3',
    'application/vnd.amazon.mobi8-ebook': 'AZW3',
    'image/vnd.djvu': 'DjVu',
    'image/x-djvu': 'DjVu',
    'application/msword': 'DOC',
    'application/vnd.openxmlformats-officedocument.wordprocessingml.document': 'DOCX',
    'application/vnd.ms-powerpoint': 'PPT',
    'application/vnd.openxmlformats-officedocument.presentationml.presentation': 'PPTX',
    'application/vnd.oasis.opendocument.text': 'ODT',
    'application/rtf': 'RTF',
    'application/zip': 'ZIP',
    'audio/mpeg': 'MP3',
    'audio/mp3': 'MP3',
    'audio/mp4': 'M4A',
    'audio/x-m4a': 'M4A',
    'audio/m4b': 'M4B',
    'audio/x-m4b': 'M4B',
    'audio/ogg': 'OGG',
    'audio/opus': 'OPUS',
    'audio/wav': 'WAV',
    'audio/x-wav': 'WAV',
    'audio/flac': 'FLAC',
    'video/mp4': 'MP4',
    'video/webm': 'WEBM',
    'video/x-matroska': 'MKV',
    'video/quicktime': 'MOV',
    'video/x-msvideo': 'AVI',
    'video/avi': 'AVI',
    'video/msvideo': 'AVI',
    'image/jpeg': 'JPG',
    'image/png': 'PNG',
    'image/gif': 'GIF',
    'image/webp': 'WEBP',
    'image/tiff': 'TIFF',
    'text/plain': 'TXT',
    'text/html': 'HTML',
    'text/csv': 'CSV',
    'text/markdown': 'MD',
    'text/vtt': 'VTT',
    'application/x-subrip': 'SRT',
};

/** Finite known download extensions with their canonical labels. Anything else is not a format. */
const EXTENSION_TO_DOWNLOAD_FORMAT: Record<string, string> = {
    pdf: 'PDF',
    epub: 'EPUB',
    mobi: 'MOBI',
    azw: 'AZW',
    azw3: 'AZW3',
    fb2: 'FB2',
    djvu: 'DjVu',
    txt: 'TXT',
    md: 'MD',
    html: 'HTML',
    htm: 'HTML',
    doc: 'DOC',
    docx: 'DOCX',
    odt: 'ODT',
    rtf: 'RTF',
    csv: 'CSV',
    mp3: 'MP3',
    m4a: 'M4A',
    m4b: 'M4B',
    ogg: 'OGG',
    oga: 'OGG',
    opus: 'OPUS',
    wav: 'WAV',
    flac: 'FLAC',
    mp4: 'MP4',
    webm: 'WEBM',
    mkv: 'MKV',
    mov: 'MOV',
    avi: 'AVI',
    jpg: 'JPG',
    jpeg: 'JPG',
    png: 'PNG',
    gif: 'GIF',
    webp: 'WEBP',
    tif: 'TIFF',
    tiff: 'TIFF',
    ppt: 'PPT',
    pptx: 'PPTX',
    zip: 'ZIP',
    vtt: 'VTT',
    srt: 'SRT',
};

const text = (value: unknown): string => (typeof value === 'string' ? value : '');
const normalizeFormatToken = (value: unknown) => text(value).trim().toLowerCase();

/** Lowercase type token with any MIME parameters (after ";") stripped. */
const stripMimeParameters = (value: unknown) => normalizeFormatToken(text(value).split(';')[0]);

const getSafeFilenameExtension = (filename: unknown): string => {
    const base = text(filename).trim().split(/[\\/]/).pop() || '';
    const dot = base.lastIndexOf('.');
    if (dot < 0 || dot === base.length - 1) return '';
    const extension = base
        .slice(dot + 1)
        .trim()
        .toLowerCase();
    return /^[a-z0-9]{2,5}$/.test(extension) ? extension : '';
};

/** Technical role names must never surface as download names. */
export const isTechnicalDownloadLabel = (value: unknown): boolean =>
    TECHNICAL_DOWNLOAD_LABELS.has(normalizeFormatToken(value));

/** Recognize filenames copied into edition metadata without ever displaying them. */
const isStoredFilenameLabel = (label: string, file: Readonly<Record<string, unknown>>): boolean => {
    const stored = text(file.original_filename).trim();
    return Boolean(stored && (label === stored || label === stored.split(/[\\/]/).pop()));
};

/**
 * Meaningful human variant name only. Technical role labels (main/default/
 * original/primary), bare format repeats (variant_label "PDF" on a PDF), and
 * "Download PDF" pasted as a label are all suppressed so buttons stay
 * canonical and aria labels do not duplicate the format.
 */
export const getDownloadVariantLabel = (file: unknown, format = ''): string => {
    if (!isRecord(file)) return '';
    const raw = text(file.variant_label ?? file.label).trim();
    if (!raw) return '';
    if (isTechnicalDownloadLabel(raw) || isStoredFilenameLabel(raw, file)) return '';
    const normalizedFormat = normalizeFormatToken(format);
    if (normalizedFormat && normalizeFormatToken(raw) === normalizedFormat) return '';
    if (
        normalizedFormat &&
        normalizeFormatToken(raw.replace(/^download\s+/i, '')) === normalizedFormat
    )
        return '';
    return raw;
};

/** Human edition metadata only; filenames are storage details, never reading labels. */
export const getDownloadSecondaryLabel = (file: unknown, format = ''): string =>
    getDownloadVariantLabel(file, format);

/** Join a visible button label with a secondary name, suppressing exact repeats. */
export const joinDownloadLabel = (visible: string, secondary: string): string => {
    const label = text(visible);
    const clean = text(secondary).trim();
    if (!clean || clean.toLowerCase() === label.trim().toLowerCase()) return label;
    return `${label} - ${clean}`;
};

/** Whether a file's own label already names its language ("English, revised" and "English"). */
export const labelNamesLanguage = (label: string, language: string): boolean => {
    const name = text(language).trim().toLocaleLowerCase();
    return name !== '' && text(label).toLocaleLowerCase().includes(name);
};

/** A file's variant and language for a caption, without saying the language twice. */
export const fileDetailLine = (variant: string, language: string): string =>
    [text(variant).trim(), labelNamesLanguage(variant, language) ? '' : text(language).trim()]
        .filter(Boolean)
        .join(' · ');

/**
 * Formats that the reader opens: text that adjusts to the screen, and fixed pages, the
 * better one of each first. A Kindle book becomes an EPUB in the browser (ADR-0231).
 */
export const FLOWING_FORMATS = ['EPUB', 'AZW3', 'MOBI'] as const;
export const PAGED_FORMATS = ['PDF', 'DjVu'] as const;
export type ReadableLibraryFormat =
    (typeof FLOWING_FORMATS)[number] | (typeof PAGED_FORMATS)[number];

const lookupFormat = (formats: Readonly<Record<string, string>>, key: string): string =>
    Object.prototype.hasOwnProperty.call(formats, key) ? (formats[key] ?? '') : '';

/**
 * Short human-readable download format label (PDF, EPUB, MOBI, MP3, ...).
 * Format comes only from a known MIME type or a finite known extension, so
 * role names, custom labels, generic kinds (audio/video/book/...), and words
 * merely containing "pdf" never become a format. Generic container types
 * fall back to the file extension; anything else returns '' so callers use
 * their generic label instead of truncated MIME fragments.
 */
export const getDownloadFormatLabel = (file: unknown): string => {
    if (!isRecord(file)) return '';
    const candidates = [file.mime_type, file.file_type, file.format]
        .map(stripMimeParameters)
        .filter(Boolean);
    for (const candidate of candidates) {
        if (GENERIC_DOWNLOAD_KINDS.has(candidate)) continue;
        const mapped = lookupFormat(MIME_TO_DOWNLOAD_FORMAT, candidate);
        // An audiobook has the type of any other MPEG-4 sound file; only its name tells.
        if (mapped === 'M4A' && getSafeFilenameExtension(file.original_filename) === 'm4b')
            return 'M4B';
        if (mapped) return mapped;
    }
    for (const candidate of candidates) {
        if (GENERIC_DOWNLOAD_KINDS.has(candidate)) continue;
        const mapped = lookupFormat(EXTENSION_TO_DOWNLOAD_FORMAT, candidate);
        if (mapped) return mapped;
    }
    const extension = getSafeFilenameExtension(file.original_filename);
    return lookupFormat(EXTENSION_TO_DOWNLOAD_FORMAT, extension);
};

const LISTENABLE_FORMATS = new Set(['MP3', 'M4A', 'M4B', 'OGG', 'OPUS', 'WAV', 'FLAC']);

/** Whether the Library's own player opens a file of this format. */
export const isListenableFormat = (format: string): boolean => LISTENABLE_FORMATS.has(format);

/** The format itself when the reader opens it. */
export const asReadableFormat = (format: string): ReadableLibraryFormat | '' =>
    [...FLOWING_FORMATS, ...PAGED_FORMATS].find((each) => each === format) ?? '';

export const getReadableLibraryFormat = (file: unknown): ReadableLibraryFormat | '' =>
    asReadableFormat(getDownloadFormatLabel(file));

export const isFlowingFormat = (format: string): boolean =>
    FLOWING_FORMATS.some((each) => each === format);

/** What a button that opens a copy in the reader says. */
export const readFormatLabel = (format: string): string => {
    if (format === 'EPUB') return __('Read EPUB', 'free-library');
    if (format === 'PDF') return __('Read PDF', 'free-library');
    /* translators: %s: a file format, such as MOBI. */
    return sprintf(__('Read %s', 'free-library'), format);
};

/** The same beside a book that is open already, or that has a saved place. */
export const readInsteadLabel = (format: string): string => {
    if (format === 'EPUB') return __('Read the EPUB instead', 'free-library');
    if (format === 'PDF') return __('Read the PDF instead', 'free-library');
    /* translators: %s: a file format, such as MOBI. */
    return sprintf(__('Read the %s instead', 'free-library'), format);
};

export const getLibraryCopyLabel = (file: unknown, copies: readonly unknown[] = []): string => {
    if (!isRecord(file)) return '';
    const describe = (copy: unknown) => {
        if (!isRecord(copy)) return '';
        const format = getReadableLibraryFormat(copy);
        const language = text(copy.language_label || copy.language_code).trim();
        return [format, getDownloadVariantLabel(copy, format), language === 'und' ? '' : language]
            .filter(Boolean)
            .join(' · ');
    };
    const label = describe(file);
    if (!label) return '';
    const rows: readonly unknown[] = Array.isArray(copies) ? copies : [];
    const matching = rows.filter((copy) => describe(copy) === label);
    const id = typeof file.id === 'string' || typeof file.id === 'number' ? file.id : undefined;
    const index = matching.findIndex(
        (copy) => copy === file || (id !== undefined && isRecord(copy) && copy.id === id),
    );
    return matching.length > 1 && index >= 0 ? `${label} (${index + 1})` : label;
};

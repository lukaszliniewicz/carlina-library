import { describe, expect, it } from '@jest/globals';
import {
    fileDetailLine,
    getDownloadFormatLabel,
    getDownloadSecondaryLabel,
    getDownloadVariantLabel,
    getReadableLibraryFormat,
    isFlowingFormat,
    readFormatLabel,
    readInsteadLabel,
    getLibraryCopyLabel,
    isTechnicalDownloadLabel,
    joinDownloadLabel,
} from '../libraryFiles';

describe('reader file choices', () => {
    it.each(['constructor', '__proto__'])(
        'does not recognize inherited object properties as formats: %s',
        (value) => {
            for (const key of ['mime_type', 'file_type', 'format']) {
                expect(getDownloadFormatLabel({ [key]: value })).toBe('');
                expect(getReadableLibraryFormat({ [key]: value })).toBe('');
                expect(
                    getDownloadFormatLabel({ [key]: value, original_filename: 'book.pdf' }),
                ).toBe('PDF');
            }
        },
    );

    it('omits malformed label cells without executing object stringification', () => {
        const poison = {
            toString: () => {
                throw new Error('Unexpected object coercion.');
            },
        };
        expect(getDownloadVariantLabel({ variant_label: poison, label: 'Legacy label' })).toBe('');
        expect(getDownloadFormatLabel({ mime_type: poison, original_filename: 'book.epub' })).toBe(
            'EPUB',
        );
        expect(getDownloadFormatLabel({ file_type: poison, original_filename: poison })).toBe('');
        expect(isTechnicalDownloadLabel(poison)).toBe(false);
        expect(getLibraryCopyLabel({ file_type: 'pdf', language_label: poison })).toBe('PDF');
    });

    it.each([null, false, 1, 'file', []])('contains non-record file input: %p', (value) => {
        expect(getDownloadVariantLabel(value)).toBe('');
        expect(getDownloadFormatLabel(value)).toBe('');
        expect(getReadableLibraryFormat(value)).toBe('');
        expect(getLibraryCopyLabel(value)).toBe('');
    });

    it('does not invent copy ordinals when all descriptive fields are absent', () => {
        const copies = [{}, {}];
        expect(getLibraryCopyLabel(copies[0], copies)).toBe('');
    });

    it('offers the reader for the formats that it opens, and for no others', () => {
        const formats = ['a.mobi', 'a.azw3', 'a.djvu', 'a.epub', 'a.pdf', 'a.fb2', 'a.cbz'];
        expect(
            formats.map((name) => getReadableLibraryFormat({ original_filename: name })),
        ).toEqual(['MOBI', 'AZW3', 'DjVu', 'EPUB', 'PDF', '', '']);
        expect(['MOBI', 'DjVu'].map(isFlowingFormat)).toEqual([true, false]);
        expect(['PDF', 'MOBI'].map(readFormatLabel)).toEqual(['Read PDF', 'Read MOBI']);
        expect(['EPUB', 'DjVu'].map(readInsteadLabel)).toEqual([
            'Read the EPUB instead',
            'Read the DjVu instead',
        ]);
    });

    it('labels download formats so PDF and EPUB links never share a bare Download label', () => {
        expect(getDownloadFormatLabel({ file_type: 'application/pdf' })).toBe('PDF');
        expect(getDownloadFormatLabel({ file_type: 'application/epub+zip' })).toBe('EPUB');
        expect(getDownloadFormatLabel({ original_filename: 'notes.mobi' })).toBe('MOBI');
        expect(getDownloadFormatLabel({ file_type: 'application/vnd.amazon.mobi8-ebook' })).toBe(
            'AZW3',
        );
        expect(getDownloadFormatLabel({ file_type: 'image/vnd.djvu' })).toBe('DjVu');
        expect(getDownloadFormatLabel({ file_type: 'url', source_type: 'url' })).toBe('');
        expect(getDownloadFormatLabel({})).toBe('');
    });

    // Mirrors the seeded allowed_formats of the item types (database.php).
    it.each([
        'pdf',
        'epub',
        'mobi',
        'docx',
        'txt',
        'ppt',
        'pptx',
        'mp4',
        'mov',
        'avi',
        'mkv',
        'webm',
        'mp3',
        'wav',
        'ogg',
        'm4a',
        'jpg',
        'jpeg',
        'png',
        'webp',
        'tiff',
    ])('a seeded allowed format has a label: %s', (extension) => {
        expect(getDownloadFormatLabel({ original_filename: `file.${extension}` })).not.toBe('');
    });

    it('names presentation and legacy video formats', () => {
        expect(getDownloadFormatLabel({ original_filename: 'slides.ppt' })).toBe('PPT');
        expect(getDownloadFormatLabel({ original_filename: 'slides.pptx' })).toBe('PPTX');
        expect(getDownloadFormatLabel({ original_filename: 'clip.avi' })).toBe('AVI');
        expect(getDownloadFormatLabel({ original_filename: 'scan.tif' })).toBe('TIFF');
        expect(
            getDownloadFormatLabel({
                mime_type:
                    'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            }),
        ).toBe('PPTX');
    });

    it('derives format only from exact types or extensions, never from role, label, or substrings', () => {
        expect(getDownloadFormatLabel({ file_type: 'x-pdf-notes' })).toBe('');
        expect(getDownloadFormatLabel({ original_filename: 'mypdfnotes.txt' })).toBe('TXT');
        expect(getDownloadFormatLabel({ original_filename: 'mypdfnotes' })).toBe('');
        expect(
            getDownloadFormatLabel({ variant_label: 'PDF', file_type: 'application/epub+zip' }),
        ).toBe('EPUB');
        expect(getDownloadFormatLabel({ variant_label: 'main' })).toBe('');
        expect(getDownloadFormatLabel({ file_type: 'application/pdf-extra' })).toBe('');
        expect(getReadableLibraryFormat({ file_type: 'x-epub-notes' })).toBe('');
        expect(getReadableLibraryFormat({ original_filename: 'not-a-pdf.txt' })).toBe('');
    });

    it('falls back to the file extension for generic container types', () => {
        expect(
            getDownloadFormatLabel({
                mime_type: 'application/octet-stream',
                original_filename: 'scan.pdf',
            }),
        ).toBe('PDF');
        expect(
            getDownloadFormatLabel({
                file_type: 'application/octet-stream',
                original_filename: 'book.epub',
            }),
        ).toBe('EPUB');
        expect(getDownloadFormatLabel({ mime_type: 'application/octet-stream' })).toBe('');
        expect(
            getDownloadFormatLabel({ file_type: 'application/vnd.super-long-custom-type-name' }),
        ).toBe('');
    });

    it('treats technical role names as no variant, never as a download name', () => {
        for (const role of ['main', 'Main', 'DEFAULT', 'original', 'Primary']) {
            expect(isTechnicalDownloadLabel(role)).toBe(true);
            expect(getDownloadVariantLabel({ variant_label: role }, 'PDF')).toBe('');
        }
        expect(isTechnicalDownloadLabel('Large print')).toBe(false);
        expect(getDownloadVariantLabel({ variant_label: 'Large print edition' }, 'PDF')).toBe(
            'Large print edition',
        );
        expect(getDownloadVariantLabel({ label: 'Translator’s note' }, 'EPUB')).toBe(
            'Translator’s note',
        );
    });

    it('rejects technical and generic kinds as formats, falling back to the filename', () => {
        for (const kind of [
            'main',
            'default',
            'original',
            'primary',
            'audio',
            'video',
            'image',
            'book',
            'text',
        ]) {
            expect(getDownloadFormatLabel({ file_type: kind })).toBe('');
        }
        expect(getDownloadFormatLabel({ format: 'main', original_filename: 'book.pdf' })).toBe(
            'PDF',
        );
        expect(getDownloadFormatLabel({ file_type: 'audio', original_filename: 'track.mp3' })).toBe(
            'MP3',
        );
        expect(getDownloadFormatLabel({ file_type: 'video', original_filename: 'talk.mp4' })).toBe(
            'MP4',
        );
        expect(getDownloadFormatLabel({ file_type: 'book', original_filename: 'notes.txt' })).toBe(
            'TXT',
        );
        expect(getDownloadFormatLabel({ original_filename: 'archive.xyz' })).toBe('');
    });

    it('strips MIME parameters before mapping', () => {
        expect(getDownloadFormatLabel({ mime_type: 'application/pdf; charset=binary' })).toBe(
            'PDF',
        );
        expect(
            getDownloadFormatLabel({ file_type: 'application/epub+zip; name="book.epub"' }),
        ).toBe('EPUB');
        expect(getDownloadFormatLabel({ mime_type: 'audio/mpeg; bitrate=128' })).toBe('MP3');
    });

    it('uses edition labels without exposing original filenames', () => {
        expect(
            getDownloadSecondaryLabel(
                { variant_label: 'Large print edition', original_filename: 'print.pdf' },
                'PDF',
            ),
        ).toBe('Large print edition');
        for (const filename of [
            'main.pdf',
            'book-print.pdf',
            'a-very-informative-name.epub',
            `${'long-stored-name-'.repeat(8)}.pdf`,
            'legacy/imported/book.epub',
        ]) {
            expect(getDownloadSecondaryLabel({ original_filename: filename }, 'PDF')).toBe('');
            expect(
                getDownloadSecondaryLabel(
                    { original_filename: filename, variant_label: filename },
                    'PDF',
                ),
            ).toBe('');
            expect(
                getDownloadSecondaryLabel(
                    {
                        original_filename: `legacy/imported/${filename}`,
                        variant_label: filename.split('/').pop(),
                    },
                    'PDF',
                ),
            ).toBe('');
        }
    });

    it('distinguishes repeated formats using edition, language and ordinal labels', () => {
        const copies = [
            { id: 1, file_type: 'application/pdf', original_filename: 'one.pdf' },
            { id: 2, file_type: 'application/pdf', original_filename: 'two.pdf' },
            { id: 3, format: 'epub', variant_label: 'Large print', language_code: 'pl' },
        ];
        expect(copies.map((copy) => getLibraryCopyLabel(copy, copies))).toEqual([
            'PDF (1)',
            'PDF (2)',
            'EPUB · Large print · pl',
        ]);
    });

    it('suppresses bare format repeats so names and formats are never duplicated', () => {
        expect(getDownloadVariantLabel({ variant_label: 'PDF' }, 'PDF')).toBe('');
        expect(getDownloadVariantLabel({ variant_label: 'Download PDF' }, 'PDF')).toBe('');
        expect(
            getDownloadSecondaryLabel(
                { variant_label: 'PDF', original_filename: 'book.pdf' },
                'PDF',
            ),
        ).toBe('');
        expect(
            getDownloadSecondaryLabel(
                { variant_label: 'main', original_filename: 'book.pdf' },
                'PDF',
            ),
        ).toBe('');
        expect(getDownloadSecondaryLabel({ original_filename: 'book.pdf' }, 'PDF')).toBe('');
        expect(joinDownloadLabel('Download PDF', 'Download PDF')).toBe('Download PDF');
        expect(joinDownloadLabel('Download PDF', 'Large print')).toBe('Download PDF - Large print');
    });
});

describe('file captions', () => {
    it('says the language once when the label already names it', () => {
        expect(fileDetailLine('English — edit 3 (EPUB)', 'English')).toBe(
            'English — edit 3 (EPUB)',
        );
        expect(fileDetailLine('Revised edition', 'English')).toBe('Revised edition · English');
        expect(fileDetailLine('', 'English')).toBe('English');
        expect(fileDetailLine('Revised edition', '')).toBe('Revised edition');
        expect(fileDetailLine('Deutsch, überarbeitet', 'deutsch')).toBe('Deutsch, überarbeitet');
    });
});

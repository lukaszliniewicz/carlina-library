import { expect, it } from '@jest/globals';
import { readItemFileLinks } from '../itemFileLinks';

const file = (overrides: Record<string, unknown> = {}) => ({
    id: 11,
    version_role: 'main',
    source_type: 'local_file',
    file_type: 'video/mp4',
    readiness_status: 'ready',
    url: '/wp-json/free-library/v1/download/11?inline=1&media_cap=synthetic%2Bcap',
    ...overrides,
});

it('preserves exact emitted delivery URLs while projecting only presentation fields', () => {
    const row = file({
        id: '11',
        variant_label: 'Restored edition',
        original_filename: '/private/opaque-name.mp4',
        source_value: '/private/locator',
        language_code: null,
        language_label: 'English',
    });
    const result = readItemFileLinks({ language_code: 'en', assets: [row] });
    expect(result).toEqual({
        unavailable: false,
        files: [
            {
                id: 11,
                url: row.url,
                kind: 'download',
                format: 'MP4',
                variant: 'Restored edition',
                languageCode: 'en',
                languageLabel: 'English',
                isPrimary: false,
                external: false,
                readerFormat: '',
                listenable: false,
                recording: null,
                machine: null,
            },
        ],
    });
    expect(JSON.stringify(result)).not.toContain('private');
});

it('keeps distinct active variants, short and MIME formats, and canonical subtitles', () => {
    expect(
        readItemFileLinks({
            assets: [
                file({
                    file_type: 'pdf',
                    original_filename: 'opaque.pdf',
                    variant_label: 'opaque.pdf',
                }),
                file({ id: 12, version_role: 'dub', file_type: 'audio/mpeg', language_code: 'de' }),
                file({ id: 13, source_type: 'url', file_type: 'application/pdf' }),
            ],
            subtitles: [
                file({ id: 14, version_role: 'subtitle', file_type: 'vtt' }),
                file({ id: 15, version_role: 'subtitle', file_type: 'application/x-subrip' }),
            ],
        }).files.map(({ id, kind, format, variant }) => ({ id, kind, format, variant })),
    ).toEqual([
        { id: 11, kind: 'download', format: 'PDF', variant: '' },
        { id: 12, kind: 'download', format: 'MP3', variant: '' },
        { id: 13, kind: 'view', format: 'PDF', variant: '' },
        { id: 14, kind: 'subtitle', format: 'VTT', variant: '' },
        { id: 15, kind: 'subtitle', format: 'SRT', variant: '' },
    ]);
});

it('does not use history or flat download, source or subtitle mirrors', () => {
    const legacy = {
        versions: [file()],
        download_url: '/legacy-download',
        source_type: 'google_drive',
        source_value: 'legacy-provider-id',
        subtitle_source_type: 'google_drive',
        subtitle_source_value: 'legacy-subtitle-id',
        subtitle_file_type: 'vtt',
    };
    expect(readItemFileLinks(legacy)).toEqual({ files: [], unavailable: false });
    expect(readItemFileLinks({ ...legacy, assets: [], subtitles: [] })).toEqual({
        files: [],
        unavailable: false,
    });
});

it('does not infer local files or reconstruct a provider locator', () => {
    const result = readItemFileLinks({
        assets: [
            file({ source_type: 'file' }),
            file({ id: 12, source_type: 'google_drive', url: null, source_value: 'provider-id' }),
            file({ id: 13, source_type: 'media_library_id', url: false, source_value: '123' }),
        ],
    });
    expect(result).toEqual({ files: [], unavailable: true });
});

it('retains usable files beside unavailable delivery without making an absence claim', () => {
    const result = readItemFileLinks({
        assets: [
            file(),
            file({ id: 12, readiness_status: 'processing' }),
            file({ id: 13, url: null }),
        ],
    });
    expect(result.files.map(({ id }) => id)).toEqual([11]);
    expect(result.unavailable).toBe(true);
});

it('preserves the child producer readiness default and does not offer YouTube downloads', () => {
    const row = file();
    const { readiness_status: _readiness, ...withoutReadiness } = row;
    expect(readItemFileLinks({ assets: [withoutReadiness] }).files).toHaveLength(1);
    expect(readItemFileLinks({ assets: [file({ source_type: 'youtube', url: null })] })).toEqual({
        files: [],
        unavailable: false,
    });
});

it.each([
    'javascript:alert(1)',
    'data:text/plain,invalid',
    'https://user:password@example.test/a',
    '',
    'null',
    'false',
    '0',
])('holds an unusable emitted URL without a fallback: %s', (url) => {
    expect(readItemFileLinks({ assets: [file({ url, source_value: '/must-not-use' })] })).toEqual({
        files: [],
        unavailable: true,
    });
});

it.each([
    null,
    [],
    { assets: null },
    { assets: {} },
    { assets: [null] },
    { assets: [file({ id: '01' })] },
    { assets: [file({ id: 0 })] },
    { assets: [file(), file()] },
    { assets: [file()], subtitles: [file({ version_role: 'subtitle' })] },
    { assets: [file({ version_role: 'transcript' })] },
    { subtitles: [file()] },
    { assets: [file({ source_type: {} })] },
    { assets: [file({ file_type: null })] },
    { assets: [file({ original_filename: {} })] },
    { assets: [file({ variant_label: [] })] },
    { assets: [file({ language_code: false })] },
    { assets: [file({ language_label: {} })] },
    { assets: [file({ readiness_status: {} })] },
    { assets: [file({ url: true })] },
])('contains malformed structural input without partially offering its files: %p', (value) => {
    expect(readItemFileLinks(value)).toEqual({ files: [], unavailable: true });
});

it('offers a linked file for reading and download like a stored one', () => {
    const result = readItemFileLinks({
        assets: [file({ source_type: 'source_object', file_type: 'application/pdf' })],
    });
    expect(result.unavailable).toBe(false);
    expect(result.files).toEqual([
        expect.objectContaining({ kind: 'download', external: false, readerFormat: 'PDF' }),
    ]);
});

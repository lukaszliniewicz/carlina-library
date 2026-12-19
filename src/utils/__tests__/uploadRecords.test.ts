import { expect, test } from '@jest/globals';
import {
    readProviderUploadResult,
    readResumableStart,
    readSmartUploadResult,
} from '../uploadRecords';

const base = 'https://library.example.invalid/library/';
const url = 'https://upload.example.invalid/session?part=4%2F5';
const upload = (changes: Record<string, unknown> = {}) => ({
    file_id: 17,
    original_filename: 'An original book.epub',
    ...changes,
});
const drive = (changes: Record<string, unknown> = {}) => ({
    upload_url: url,
    gdrive_id: 'drive-fixture',
    staged_file_id: 17,
    ...changes,
});

test.each([17, '17'])('admits the canonical file identity %p without changing metadata', (id) => {
    const extraction = {
        status: 'partial',
        metadata: {
            title: 'Original title',
            authors: [{ name: 'A. Author', role: 'aut' }],
            isbn: '',
            provenance: { source: 'epub-opf' },
        },
        warnings: [{ code: 'metadata_partial', message: 'Synthetic warning' }],
    };
    const result = readSmartUploadResult(
        upload({ file_id: id, extracted_metadata: extraction, is_encrypted: false }),
    );
    expect(result.file_id).toBe(17);
    expect(result.extracted_metadata).toBe(extraction);
    expect(result.is_encrypted).toBe(false);
});

test.each([0, -1, true, 17.1, '017', '17\n', ' 17', '1e1', '17.0', Number.MAX_SAFE_INTEGER + 1])(
    'refuses the coercive or unsafe file identity %p',
    (fileId) => {
        expect(() => readSmartUploadResult(upload({ file_id: fileId }))).toThrow();
    },
);

test('binds completion to every supplied native stage/version identity', () => {
    expect(
        readSmartUploadResult(
            upload({ staged_file_id: '17', library_version_id: 17, library_version: { id: '17' } }),
            17,
        ).file_id,
    ).toBe(17);
    expect(() => readSmartUploadResult(upload(), 18)).toThrow();
    for (const change of [
        { staged_file_id: 18 },
        { library_version_id: 18 },
        { library_version: { id: 18 } },
    ])
        expect(() => readSmartUploadResult(upload(change))).toThrow();
});

test.each([
    { original_filename: null },
    { previews: new Array(1) },
    { previews: [{ id: 'preview', path: 'preview.jpg', url: false }] },
    { thumbnail_path: [] },
    { is_encrypted: 1 },
    { extracted_metadata: { status: { toString: () => 'complete' } } },
    { extracted_metadata: { status: 'complete', metadata: { authors: ['Old string author'] } } },
    { extracted_metadata: { status: 'complete', metadata: { isbn: { canonical: 'isbn' } } } },
    { extracted_metadata: { status: 'complete', warnings: ['Old string warning'] } },
    { extracted_metadata: { status: 'complete', warnings: new Array(1) } },
])('refuses an incomplete upload acknowledgement %p', (change) => {
    expect(() => readSmartUploadResult(upload(change))).toThrow('Invalid upload response.');
});

test('null extraction stays absent and native preview fields survive', () => {
    const previews = [{ id: 'preview', path: 'preview.jpg', url: '/preview.jpg' }];
    expect(readSmartUploadResult(upload({ extracted_metadata: null, previews }))).toEqual({
        file_id: 17,
        original_filename: 'An original book.epub',
        previews,
    });
});

test('retains exact secure upload URL bytes and the native Drive stage', () => {
    expect(readResumableStart(drive({ staged_file_id: '17' }), 'google_drive', base)).toEqual({
        provider: 'google_drive',
        upload_url: url,
        gdrive_id: 'drive-fixture',
        staged_file_id: 17,
    });
});

test('checks a YouTube canonical envelope even when it has no staged file field', () => {
    expect(
        readResumableStart({ upload_url: url, library_version: { id: '17' } }, 'youtube', base),
    ).toEqual({ provider: 'youtube', upload_url: url });
    expect(() =>
        readResumableStart({ upload_url: url, library_version: { id: null } }, 'youtube', base),
    ).toThrow();
    expect(() =>
        readResumableStart(
            { upload_url: url, library_version_id: 17, library_version: { id: 18 } },
            'youtube',
            base,
        ),
    ).toThrow();
});

test.each([
    'javascript:example',
    'data:example',
    'relative-upload',
    '//upload.example.invalid',
    'http://elsewhere.example.invalid/upload',
])('refuses the unsupported upload location %p without echoing it', (uploadUrl) => {
    expect(() =>
        readResumableStart(drive({ upload_url: uploadUrl }), 'google_drive', base),
    ).toThrow('Invalid upload response.');
});

test('permits same-origin local HTTP and root-relative sessions while refusing userinfo', () => {
    for (const uploadUrl of ['/wp-json/upload/session', 'http://library.example.invalid/upload'])
        expect(
            readResumableStart(
                drive({ upload_url: uploadUrl }),
                'google_drive',
                'http://library.example.invalid/',
            ).upload_url,
        ).toBe(uploadUrl);
    const location = new URL(url);
    location.username = 'fixture';
    expect(() =>
        readResumableStart(drive({ upload_url: location.href }), 'google_drive', base),
    ).toThrow();
});

test('Drive completion preserves the preallocated identity and refuses a foreign result', () => {
    const start = readResumableStart(drive(), 'google_drive', base);
    expect(readProviderUploadResult({}, start)).toEqual({
        provider: 'google_drive',
        id: 'drive-fixture',
        staged_file_id: 17,
    });
    expect(() => readProviderUploadResult({ id: 'different-drive-file' }, start)).toThrow();
    expect(() =>
        readResumableStart(drive({ staged_file_id: null }), 'google_drive', base),
    ).toThrow();
});

test('ordinary YouTube initialization needs no invented stage', () => {
    const start = readResumableStart({ upload_url: url }, 'youtube', base);
    expect(start).toEqual({ provider: 'youtube', upload_url: url });
    expect(readProviderUploadResult({ id: 'AbCdEfGh123' }, start)).toEqual({
        provider: 'youtube',
        id: 'AbCdEfGh123',
    });
    for (const id of [null, {}, '', 'short', 'AbCdEfGh123\n'])
        expect(() => readProviderUploadResult({ id }, start)).toThrow();
});

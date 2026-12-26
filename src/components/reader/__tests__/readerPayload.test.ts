import { expect, test } from '@jest/globals';
import { execFileSync } from 'node:child_process';
import { readReaderPayload, ReaderPayloadError } from '../readerPayload';
import type { TocEntry } from '../../toc/types';
import { readerPayload } from '../__fixtures__/readerState';
import { readerMetadataPath, readReaderPreviewCourseId } from '../readerRequestPath';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing readerPayload fixture value.');
    return value;
}

test('admits an explicit private course preview without inventing a Library item', () => {
    const payload = readerPayload(8, 0);
    payload.item.visibility = 'private';
    payload.item.can_share = false;
    payload.item.can_edit = false;
    payload.reading_context = { type: 'lms_working', course_id: 63 };
    expect(readReaderPayload(payload, payload.version.id, 63)).toBe(payload);
    expect(() => readReaderPayload(payload, payload.version.id)).toThrow(ReaderPayloadError);
    expect(() => readReaderPayload(payload, payload.version.id, 64)).toThrow(ReaderPayloadError);
    expect(() => readReaderPayload(readerPayload(), payload.version.id, 63)).toThrow(
        ReaderPayloadError,
    );
    const withoutContext = { ...payload, reading_context: undefined };
    expect(() => readReaderPayload(withoutContext, payload.version.id, 63)).toThrow(
        ReaderPayloadError,
    );
    expect(() =>
        readReaderPayload(
            { ...payload, item: { ...payload.item, can_share: true } },
            payload.version.id,
            63,
        ),
    ).toThrow(ReaderPayloadError);
    expect(() =>
        readReaderPayload(
            {
                ...payload,
                available_versions: [
                    ...payload.available_versions,
                    ...payload.available_versions.map((option) => ({ ...option, id: 999 })),
                ],
            },
            payload.version.id,
            63,
        ),
    ).toThrow(ReaderPayloadError);
});

test('keeps preview identity on initial metadata, retry and protected asset refresh', () => {
    expect(readerMetadataPath(8)).toBe('reader/versions/8');
    expect(readerMetadataPath(8, { retry: 1 })).toBe('reader/versions/8?_reader_retry=1');
    const path = readerMetadataPath(8, { courseId: 63, assetRefresh: 100 });
    const params = new URLSearchParams(path.split('?')[1]);
    expect(params.get('lms_course_id')).toBe('63');
    expect(params.get('view')).toBe('working_draft');
    expect(params.get('_reader_asset_refresh')).toBe('100');
});

test('an invalid preview URL cannot become an ordinary metadata request', () => {
    expect(readReaderPreviewCourseId(new URLSearchParams())).toBeUndefined();
    expect(
        readReaderPreviewCourseId(
            new URLSearchParams({ view: 'working_draft', lms_course_id: '63' }),
        ),
    ).toBe(63);
    for (const raw of [null, '0', 'invalid', '9007199254740992']) {
        const params = new URLSearchParams({ view: 'working_draft' });
        if (raw !== null) params.set('lms_course_id', raw);
        const courseId = readReaderPreviewCourseId(params);
        expect(Number.isNaN(courseId)).toBe(true);
        expect(() => readerMetadataPath(8, { courseId })).toThrow(ReaderPayloadError);
    }
});

test('admits the actual working-preview producer with no standalone item', () => {
    const response: unknown = JSON.parse(
        execFileSync('php', ['tests/lms-reader-preview.test.php', '--emit-payload'], {
            encoding: 'utf8',
        }),
    );
    const payload = readReaderPayload(response, 1, 9);
    expect(payload.item.id).toBe(0);
    expect(payload.reading_context).toEqual({ type: 'lms_working', course_id: 9 });
    expect(payload.item.can_share).toBe(false);
});

test('admits the current PHP controller response without fixture-only aliases', () => {
    const response: unknown = JSON.parse(
        execFileSync('php', ['tests/fixtures/reader/session-metadata.php'], { encoding: 'utf8' }),
    );
    const payload = readReaderPayload(response, 111);
    expect(payload.version.item_id).toBe(payload.item.id);
    expect(payload.item.can_share).toBe(false);
    expect(required(payload.available_versions[0]).id).toBe(111);
    // The controller names the bytes for the browser cache; this fixture's
    // file is outside the uploads folder, so its size is unknown.
    expect(payload.version.content_key).toMatch(/^[a-f0-9]{32}$/);
    expect(payload.version.file_size).toBeNull();
});

test('admits a file identity and size, and their absence in a course preview', () => {
    const payload = readerPayload();
    payload.version.content_key = 'f'.repeat(32);
    payload.version.file_size = 61 * 1024 * 1024;
    expect(readReaderPayload(payload, 8).version.file_size).toBe(61 * 1024 * 1024);
    payload.version.content_key = null;
    payload.version.file_size = null;
    expect(readReaderPayload(payload, 8).version.content_key).toBeNull();
    expect(readReaderPayload(readerPayload(), 8).version.content_key).toBeUndefined();
});

test('admits the actual nullable producer and retains citation metadata and exact signed URL bytes', () => {
    const payload = readerPayload();
    payload.asset_url = 'https://example.test/file?signature=a%2Bb&name=%20';
    const result = readReaderPayload(payload, 8);
    expect(result).toBe(payload);
    expect(result.version.language_code).toBeNull();
    expect(result.item.authors_full[0]).toEqual(payload.item.authors_full[0]);
    expect(result.asset_url).toBe(payload.asset_url);
});

test('admits EPUB metadata, empty options and healthy absent TOC without inventing entries', () => {
    const payload = readerPayload();
    payload.format = payload.version.format = 'epub';
    payload.version.file_type = 'application/epub+zip';
    payload.version.original_filename = null;
    payload.available_versions = [];
    payload.toc = null;
    expect(readReaderPayload(payload, 8)).toBe(payload);
});

test('a file that waits to be published is read, but never in a course preview', () => {
    const waiting = readerPayload();
    waiting.version.readiness_status = 'waiting';
    waiting.version.edition = { kind: 'text', source_format: 'pdf', source_version_id: 4 };
    expect(readReaderPayload(waiting, waiting.version.id).version.edition).toEqual(
        waiting.version.edition,
    );
    const preview = readerPayload(8, 0);
    Object.assign(preview.item, { visibility: 'private', can_share: false, can_edit: false });
    preview.reading_context = { type: 'lms_working', course_id: 63 };
    expect(readReaderPayload(preview, preview.version.id, 63)).toBe(preview);
    preview.version.readiness_status = 'waiting';
    expect(() => readReaderPayload(preview, preview.version.id, 63)).toThrow(ReaderPayloadError);
});

test.each([
    [
        'foreign selected identity',
        { ...readerPayload(), version: { ...readerPayload().version, id: 9 } },
    ],
    [
        'foreign selected item',
        { ...readerPayload(), version: { ...readerPayload().version, item_id: 9 } },
    ],
    ['coerced identity', { ...readerPayload(), item: { ...readerPayload().item, id: '7' } }],
    [
        'unsafe identity',
        { ...readerPayload(), item: { ...readerPayload().item, id: Number.MAX_SAFE_INTEGER + 1 } },
    ],
    ['format disagreement', { ...readerPayload(), format: 'epub' }],
    [
        'malformed content key',
        {
            ...readerPayload(),
            version: { ...readerPayload().version, content_key: 'A'.repeat(32) },
        },
    ],
    [
        'coerced file size',
        { ...readerPayload(), version: { ...readerPayload().version, file_size: '1024' } },
    ],
    [
        'negative file size',
        { ...readerPayload(), version: { ...readerPayload().version, file_size: -1 } },
    ],
    [
        'unready version',
        {
            ...readerPayload(),
            version: { ...readerPayload().version, readiness_status: 'pending' },
        },
    ],
    [
        'coerced share hint',
        { ...readerPayload(), item: { ...readerPayload().item, can_share: 'false' } },
    ],
    [
        'malformed citation name',
        { ...readerPayload(), item: { ...readerPayload().item, authors_full: [{ name: {} }] } },
    ],
    [
        'malformed citation field',
        {
            ...readerPayload(),
            item: { ...readerPayload().item, authors_full: [{ name: 'Name', role: [] }] },
        },
    ],
    [
        'missing selected metadata',
        {
            ...readerPayload(),
            version: { ...readerPayload().version, original_filename: undefined },
        },
    ],
    [
        'foreign option',
        {
            ...readerPayload(),
            available_versions: [{ ...readerPayload().available_versions[0], item_id: 9 }],
        },
    ],
    [
        'duplicate options',
        {
            ...readerPayload(),
            available_versions: [
                ...readerPayload().available_versions,
                ...readerPayload().available_versions,
            ],
        },
    ],
    [
        'non-native option',
        {
            ...readerPayload(),
            available_versions: [{ ...readerPayload().available_versions[0], id: '8' }],
        },
    ],
    ['coerced URL', { ...readerPayload(), asset_url: { toString: () => 'https://example.test/' } }],
    ['script URL', { ...readerPayload(), asset_url: 'javascript:alert(1)' }],
    ['data URL', { ...readerPayload(), asset_url: 'data:text/plain,synthetic' }],
    ['empty URL', { ...readerPayload(), asset_url: ' ' }],
    ['invented TOC envelope', { ...readerPayload(), toc: { entries: [] } }],
    ['incomplete TOC node', { ...readerPayload(), toc: [{ id: 'toc_test', label: 'Chapter' }] }],
    [
        'invalid TOC page',
        {
            ...readerPayload(),
            toc: [
                {
                    id: 'toc_test',
                    label: 'Chapter',
                    target: { type: 'pdf', page: '1' },
                    children: [],
                },
            ],
        },
    ],
    [
        'duplicate TOC identity',
        {
            ...readerPayload(),
            toc: [...(readerPayload().toc || []), ...(readerPayload().toc || [])],
        },
    ],
    [
        'malformed contributor',
        {
            ...readerPayload(),
            toc: [
                {
                    id: 'toc_test',
                    label: 'Chapter',
                    target: null,
                    children: [],
                    contributors: [{ name: 'Name', role: { toString: () => 'author' } }],
                },
            ],
        },
    ],
    [
        'oversized contributor list',
        {
            ...readerPayload(),
            toc: [
                {
                    id: 'toc_test',
                    label: 'Chapter',
                    target: null,
                    children: [],
                    contributors: Array.from({ length: 21 }, () => ({
                        name: 'Name',
                        role: 'author',
                    })),
                },
            ],
        },
    ],
])('rejects %s before the reader consumes it', (_label, response) => {
    expect(() => readReaderPayload(response, 8)).toThrow(ReaderPayloadError);
});

test('accepts the published TOC limits and rejects wider or deeper trees', () => {
    const entry = (id: string, children: TocEntry[] = []): TocEntry => ({
        id,
        label: id,
        target: null,
        children,
    });
    const payload = readerPayload();
    payload.toc = Array.from({ length: 512 }, (_, index) => entry(`toc_${index}`));
    expect(readReaderPayload(payload, 8)).toBe(payload);
    payload.toc.push(entry('toc_extra'));
    expect(() => readReaderPayload(payload, 8)).toThrow(ReaderPayloadError);
    let tree: TocEntry[] = [];
    for (let depth = 8; depth > 0; depth--) tree = [entry(`toc_${depth}`, tree)];
    payload.toc = tree;
    expect(readReaderPayload(payload, 8)).toBe(payload);
    payload.toc = [entry('toc_extra', tree)];
    expect(() => readReaderPayload(payload, 8)).toThrow(ReaderPayloadError);
});

test.each([0, -1, 1.5, NaN, Infinity, Number.MAX_SAFE_INTEGER + 1])(
    'rejects invalid expected version %s',
    (versionId) => {
        expect(() => readReaderPayload(readerPayload(), versionId)).toThrow(ReaderPayloadError);
    },
);

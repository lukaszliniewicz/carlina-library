import { describe, expect, test } from '@jest/globals';
import { readEditorCover, readEditorVersions } from '../editorMediaResponse';
import { nativeEditorItem, nativeEditorVersion } from '../test-fixtures/editorItemFixtures';

describe('editable canonical media admission', () => {
    test('copies the finite consumed cells and preserves history, inherited language and opaque metadata', () => {
        const metadata = { pdf_replacement: { replaced_by: 99 }, language: [0, false, null] };
        const source = nativeEditorVersion({
            id: '41',
            file_type: 'application/pdf',
            source_type: 'unsupported-provider',
            source_value: 'opaque/source',
            original_filename: 'stored.pdf',
            source_media_filename: 'display.pdf',
            source_metadata: metadata,
            version_role: 'unrecognized-history',
            readiness_status: 'superseded',
            future_column: { source_value: 'must not escape' },
            format: 'incorrect fallback',
            file_name: 'incorrect fallback.pdf',
        });
        const before = JSON.stringify(source);
        const history = nativeEditorVersion({ id: 42, language_code: '0', source_metadata: '0' });
        const rows = [source, history];
        const decoded = readEditorVersions(rows);
        expect(decoded).toHaveLength(2);
        expect(decoded[0]).toEqual({
            id: 41,
            format: 'application/pdf',
            file_type: 'application/pdf',
            source_type: 'unsupported-provider',
            source_value: 'opaque/source',
            original_filename: 'stored.pdf',
            file_name: 'display.pdf',
            is_encrypted: false,
            language_code: null,
            variant_label: '',
            version_role: 'unrecognized-history',
            is_primary: 0,
            timeline_group: 'original',
            source_metadata: metadata,
            readiness_status: 'superseded',
            playback_compatible: 0,
            provider_managed: 0,
        });
        expect(decoded[0]?.source_metadata).toBe(metadata);
        expect(decoded[0]).not.toBe(source);
        expect(decoded[1]).toMatchObject({ id: 42, language_code: '0', source_metadata: '0' });
        expect(JSON.stringify(source)).toBe(before);
        expect(rows).toEqual([source, history]);
    });

    test.each([
        ['0', false],
        [0, false],
        [false, false],
        [null, false],
        ['1', true],
        [1, true],
        [true, true],
        ['2', true],
    ] as const)('interprets native flag %j without string truthiness', (value, enabled) => {
        expect(
            readEditorVersions([
                nativeEditorVersion({
                    is_encrypted: value,
                    is_primary: value,
                    playback_compatible: value,
                    provider_managed: value,
                }),
            ])[0],
        ).toMatchObject({
            is_encrypted: enabled,
            is_primary: Number(enabled),
            playback_compatible: Number(enabled),
            provider_managed: Number(enabled),
        });
    });

    test.each([
        null,
        [],
        false,
        'version',
        { id: '41suffix' },
        { source_value: {} },
        { language_code: [] },
        { is_encrypted: 'false' },
        { is_primary: ' 0' },
        { source_media_filename: {} },
    ])('refuses malformed rows or consumed cells %j', (value) =>
        expect(() =>
            readEditorVersions([
                value && typeof value === 'object' && !Array.isArray(value)
                    ? nativeEditorVersion(value)
                    : value,
            ]),
        ).toThrow(),
    );
    test.each([
        'id',
        'file_type',
        'source_type',
        'source_value',
        'is_encrypted',
        'original_filename',
        'language_code',
        'variant_label',
        'version_role',
        'is_primary',
        'timeline_group',
        'source_metadata',
        'readiness_status',
        'playback_compatible',
        'provider_managed',
    ])('does not fabricate an unobserved %s cell', (field) => {
        const source = nativeEditorVersion({});
        delete source[field];
        expect(() => readEditorVersions([source])).toThrow();
    });
});

describe('editable cover admission', () => {
    test('retains the exact path and existing URL preference without attachment inference', () => {
        const source = nativeEditorItem(null, {
            thumbnail_path: 'items/23/cover.jpg',
            image_url: '/image.jpg',
            thumbnail_url: '/thumbnail.jpg',
            item_image_id: 999,
        });
        expect(readEditorCover(source)).toEqual({
            id: 'items/23/cover.jpg',
            path: 'items/23/cover.jpg',
            url: '/image.jpg',
        });
        expect(readEditorCover({ ...source, image_url: '' })?.url).toBe('/thumbnail.jpg');
        expect(readEditorCover(nativeEditorItem(null, {}))).toBeUndefined();
    });
    test.each([{ thumbnail_path: 0 }, { image_url: {} }, { thumbnail_url: false }])(
        'refuses malformed cover cells %j',
        (values) => expect(() => readEditorCover(nativeEditorItem(null, values))).toThrow(),
    );
    test.each(['thumbnail_path', 'image_url', 'thumbnail_url'])(
        'requires the observed %s cell even without a cover',
        (field) => {
            const source = nativeEditorItem(null, {});
            delete source[field];
            expect(() => readEditorCover(source)).toThrow();
        },
    );
});

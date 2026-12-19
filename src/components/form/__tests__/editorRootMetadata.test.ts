import { describe, expect, test } from '@jest/globals';
import { readEditorRootMetadata } from '../editorRootMetadata';
import { nativeEditorItem } from '../test-fixtures/editorItemFixtures';
describe('editable root metadata admission', () => {
    test.each([
        'title',
        'description',
        'tags',
        'is_recommendation',
        'is_unlisted',
        'access_level',
        'visibility',
        'language_code',
        'youtube_id',
        'youtube_privacy',
        'publisher',
        'identifier_1',
        'identifier_2',
        'container_title',
        'part_detail_1',
        'part_detail_2',
        'extent',
        'date_display',
        'date_end',
        'submission_reason',
        'extra_data',
    ])('requires the observed native metadata cell %s', (field) => {
        const source = nativeEditorItem(null, {});
        delete source[field];
        expect(() => readEditorRootMetadata(source)).toThrow('Invalid editable metadata.');
    });
    test.each([
        'recommendation_kind',
        'recommendation_provider_name',
        'recommendation_provider_url',
        'recommendation_editorial_note',
    ])('requires the emitted recommendation detail %s', (field) => {
        const source = nativeEditorItem(null, { is_recommendation: 1 });
        delete source[field];
        expect(() => readEditorRootMetadata(source)).toThrow('Invalid editable metadata.');
    });
    test('accepts the native ordinary-item omission of recommendation detail keys', () => {
        const source = nativeEditorItem(null, {});
        expect(source).not.toHaveProperty('recommendation_kind');
        expect(readEditorRootMetadata(source)).toMatchObject({
            is_recommendation: false,
            recommendation_kind: 'community',
            recommendation_provider_name: '',
            recommendation_provider_url: '',
            recommendation_editorial_note: '',
        });
    });
    test('copies native fields without interpreting opaque extensions or response identities', () => {
        const extra = Object.freeze({ edition: 0, private_extension: { values: [false, null] } });
        const source = Object.freeze({
            id: 23,
            title: 'An actual title',
            description: '<p>Retain the supplied markup.</p>',
            tags: 'first,second',
            is_recommendation: 1,
            recommendation_kind: 'editorial',
            recommendation_provider_name: 'A reviewer',
            recommendation_provider_url: 'https://example.org/review',
            recommendation_editorial_note: '<p>Review</p>',
            is_unlisted: 0,
            access_level: 'members_only',
            visibility: 'private',
            language_code: 'zh-Hant-TW',
            youtube_id: ' a1b2c3d4e5f ',
            youtube_privacy: 'private',
            publisher: 'An imprint',
            identifier_1: '0000123',
            identifier_2: '10.1234/example',
            container_title: 'A series',
            part_detail_1: '0',
            part_detail_2: '2',
            extent: '0',
            date_display: '1984-05',
            date_end: null,
            submission_reason: 'A supplied explanation',
            extra_data: extra,
            references: [88],
            arbitrary_authority: true,
        });
        const result = readEditorRootMetadata(source);
        const metadata = Object.fromEntries(
            Object.entries(source).filter(
                ([key]) =>
                    !['id', 'references', 'arbitrary_authority', 'language_code'].includes(key),
            ),
        );
        expect(result).toEqual({
            ...metadata,
            language: 'zh-Hant-TW',
            is_recommendation: true,
            is_unlisted: false,
            youtube_id: 'a1b2c3d4e5f',
        });
        expect(result.extra_data).toBe(extra);
        expect(source.youtube_id).toBe(' a1b2c3d4e5f ');
    });
    test.each([[], { values: [0, false, null] }, null])(
        'retains the exact nullable/indexed opaque container: %j',
        (extra) =>
            expect(
                readEditorRootMetadata(nativeEditorItem(null, { extra_data: extra })).extra_data,
            ).toBe(extra),
    );
    test('defaults only observed nullable presentation values', () => {
        expect(
            readEditorRootMetadata(
                nativeEditorItem(null, {
                    title: null,
                    is_unlisted: null,
                    access_level: null,
                    visibility: null,
                    language_code: null,
                    youtube_privacy: null,
                }),
            ),
        ).toMatchObject({
            title: '',
            is_unlisted: false,
            access_level: 'default',
            visibility: '',
            language: '',
            youtube_id: '',
            youtube_privacy: 'unlisted',
            recommendation_kind: 'community',
            date_end: null,
            extra_data: [],
        });
    });
    test.each([true, false, 0, 1, -1, 2])(
        'admits native flag %j without truthy coercion',
        (flag) => {
            expect(
                readEditorRootMetadata(nativeEditorItem(null, { is_recommendation: flag }))
                    .is_recommendation,
            ).toBe(Boolean(flag));
        },
    );
    test.each([
        'title',
        'description',
        'tags',
        'recommendation_provider_name',
        'recommendation_provider_url',
        'recommendation_editorial_note',
        'access_level',
        'visibility',
        'language_code',
        'youtube_id',
        'youtube_privacy',
        'publisher',
        'identifier_1',
        'identifier_2',
        'container_title',
        'part_detail_1',
        'part_detail_2',
        'extent',
        'date_display',
        'date_end',
        'submission_reason',
    ])('rejects a nonscalar %s before returning a draft', (field) => {
        expect(() =>
            readEditorRootMetadata(nativeEditorItem(null, { [field]: { text: 'untrusted' } })),
        ).toThrow();
    });
    test.each(['0', '1', 'false', 'true', 0.5, NaN, Infinity, Number.MAX_SAFE_INTEGER + 1, [], {}])(
        'rejects an unsupported flag %j',
        (flag) =>
            expect(() =>
                readEditorRootMetadata(nativeEditorItem(null, { is_unlisted: flag })),
            ).toThrow(),
    );
    test.each(['future-kind', 7, []])('rejects an unsupported recommendation kind %j', (kind) =>
        expect(() =>
            readEditorRootMetadata(nativeEditorItem(null, { recommendation_kind: kind })),
        ).toThrow(),
    );
    test.each(['serialized extensions', 0, false])(
        'rejects a scalar extension envelope %j',
        (bag) =>
            expect(() =>
                readEditorRootMetadata(nativeEditorItem(null, { extra_data: bag })),
            ).toThrow(),
    );
    test.each([null, [], false, 'an item'])('rejects a non-record root %j', (value) =>
        expect(() => readEditorRootMetadata(value)).toThrow(),
    );
    test('retains the existing narrow YouTube projection without using a media row as fallback', () => {
        expect(
            readEditorRootMetadata(
                nativeEditorItem(null, {
                    youtube_id: 'not a YouTube ID',
                    versions: [{ source_type: 'youtube', source_value: 'a1b2c3d4e5f' }],
                }),
            ).youtube_id,
        ).toBe('');
    });
});

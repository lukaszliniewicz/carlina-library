import { expect, it } from '@jest/globals';
import { readItemActionFiles } from '../itemActionFiles';

const file = (overrides: Record<string, unknown> = {}) => ({
    id: 11,
    version_role: 'main',
    file_type: 'pdf',
    source_type: 'local_file',
    source_value: '',
    url: '/delivery/11?media_cap=synthetic%2Bcap',
    is_primary: true,
    ...overrides,
});
it('projects current readable choices and per-language copies without raw filenames or storage values', () => {
    const result = readItemActionFiles(
        {
            language_code: 'en',
            assets: [
                file({ original_filename: '/private/opaque.pdf', variant_label: 'opaque.pdf' }),
            ],
            translations: [
                file({
                    id: 12,
                    version_role: 'translated_document',
                    language_code: 'fr',
                    url: '/fr',
                }),
            ],
        },
        false,
    );
    expect(result.readable).toEqual([
        {
            id: 11,
            format: 'PDF',
            variant_label: '',
            language_code: 'en',
            language_label: '',
            is_primary: true,
            machine: null,
        },
        {
            id: 12,
            format: 'PDF',
            variant_label: '',
            language_code: 'fr',
            language_label: '',
            is_primary: true,
            machine: null,
        },
    ]);
    expect(result.downloads.map((row) => [row.id, row.groupLanguage])).toEqual([
        [11, ''],
        [12, 'fr'],
    ]);
    expect(JSON.stringify(result)).not.toContain('opaque');
    expect(JSON.stringify(result)).not.toContain('private');
});
it('never resurrects history, flat recording IDs, or file mirrors', () => {
    const legacy = {
        versions: [file()],
        files: [file()],
        youtube_id: 'AbCdEfG1234',
        source_type: 'youtube',
        source_value: 'AbCdEfG1234',
    };
    expect(readItemActionFiles(legacy, true)).toMatchObject({
        downloads: [],
        readable: [],
        watchable: false,
    });
});
it('matches current native playback compatibility and source URLs', () => {
    const native = file({ file_type: 'video/mp4', playback_compatible: true, is_encrypted: false });
    expect(readItemActionFiles({ assets: [native] }, false).watchable).toBe(true);
    expect(
        readItemActionFiles({ assets: [{ ...native, playback_compatible: false }] }, false)
            .watchable,
    ).toBe(false);
    expect(
        readItemActionFiles({ assets: [{ ...native, is_encrypted: true }] }, false).watchable,
    ).toBe(false);
    expect(readItemActionFiles({ assets: [{ ...native, url: null }] }, false)).toMatchObject({
        downloads: [],
        watchable: false,
        unavailable: true,
    });
});
it('uses current YouTube IDs and variant settings while suppressing course-root playback', () => {
    const dub = file({
        source_type: 'youtube',
        source_value: 'AbCdEfG1234',
        file_type: 'video',
        version_role: 'dub',
    });
    expect(readItemActionFiles({ assets: [dub] }, false).watchable).toBe(false);
    expect(readItemActionFiles({ assets: [dub] }, true).watchable).toBe(true);
    expect(
        readItemActionFiles(
            { assets: [{ ...dub, source_value: 'https://youtube.example/alias' }] },
            true,
        ).watchable,
    ).toBe(false);
    expect(
        readItemActionFiles(
            { terms: { type: [{ slug: 'course' }] }, assets: [{ ...dub, version_role: 'main' }] },
            true,
        ).watchable,
    ).toBe(false);
});
it('does not turn external links into reader copies and holds malformed current types', () => {
    const external = file({ source_type: 'url', url: 'https://provider.example/book.pdf' });
    expect(readItemActionFiles({ assets: [external] }, false)).toMatchObject({
        readable: [],
        watchable: false,
    });
    expect(readItemActionFiles({ terms: { type: [{}] }, assets: [file()] }, false)).toMatchObject({
        readable: [],
        downloads: [],
        unavailable: true,
    });
});
it('keeps recommendation handoff separate from file and player eligibility', () => {
    expect(readItemActionFiles({ is_recommendation: true, assets: {} }, true)).toEqual({
        isRecommendation: true,
        readable: [],
        listenable: [],
        downloads: [],
        watchable: false,
        unavailable: false,
    });
});

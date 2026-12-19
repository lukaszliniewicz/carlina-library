import { expect, it } from '@jest/globals';
import { readItemPlayback, selectPlaybackSource } from '../itemPlayback';
import { readItemFileLinks } from '../itemFileLinks';

const file = (overrides: Record<string, unknown> = {}) => ({
    id: 11,
    file_type: 'video/mp4',
    source_type: 'local_file',
    url: '/delivery/11?inline=1&media_cap=synthetic%2Bcap',
    version_role: 'main',
    readiness_status: 'ready',
    playback_compatible: '1',
    is_encrypted: '0',
    language_code: 'en',
    timeline_group: 'original',
    ...overrides,
});

it('groups only active sources, preserves exact URLs and applies provider preference', () => {
    const row = file({
        id: '11',
        original_filename: '/private/opaque.mp4',
        variant_label: 'opaque.mp4',
        source_value: '/private/locator',
    });
    const model = readItemPlayback(
        {
            source_language: 'en',
            assets: [
                row,
                file({
                    id: 12,
                    source_type: 'youtube',
                    source_value: 'AbCdEfG1234',
                    is_primary: true,
                }),
            ],
        },
        true,
    );
    expect(model.recordings).toHaveLength(1);
    expect(model.recordings[0]).toMatchObject({
        role: 'main',
        language: 'en',
        timeline: 'original',
        isPrimary: true,
        variant: '',
    });
    expect(selectPlaybackSource(model.recordings[0], true)).toEqual({
        kind: 'file',
        versionId: 11,
        url: row.url,
    });
    expect(selectPlaybackSource(model.recordings[0])).toEqual({
        kind: 'youtube',
        versionId: 12,
        youtubeId: 'AbCdEfG1234',
    });
    expect(JSON.stringify(model)).not.toContain('private');
    expect(JSON.stringify(model)).not.toContain('opaque.mp4');
});

it('does not resurrect historical, derived or flat media when current buckets are empty', () => {
    expect(
        readItemPlayback(
            {
                versions: [file()],
                media_tracks: [{ role: 'main', sources: [file()] }],
                youtube_id: 'AbCdEfG1234',
                source_value: '/obsolete',
                source_url: '/obsolete',
                assets: [],
                subtitles: [],
            },
            true,
        ),
    ).toEqual({ recordings: [], captions: [], language: 'und', unavailable: false });
});

it.each(['https://youtube.com/watch?v=AbCdEfG1234', 'bad', '', '0'])(
    'does not rescue a malformed typed YouTube reference with its URL: %s',
    (sourceValue) => {
        expect(
            readItemPlayback(
                {
                    assets: [
                        file({
                            source_type: 'youtube',
                            source_value: sourceValue,
                            url: 'https://youtube.com/watch?v=AbCdEfG1234',
                        }),
                    ],
                },
                true,
            ).recordings,
        ).toEqual([]);
    },
);

it('keeps external and non-player files in downloads without embedding them', () => {
    const rows = [file({ source_type: 'url' }), file({ id: 12, file_type: 'pdf' })];
    expect(readItemPlayback({ assets: rows }, true)).toMatchObject({
        recordings: [],
        unavailable: false,
    });
    expect(readItemFileLinks({ assets: rows }).files.map(({ kind }) => kind)).toEqual([
        'view',
        'download',
    ]);
});

it('holds encrypted or unknown-source native playback while retaining emitted downloads', () => {
    const row = file({ is_encrypted: true });
    expect(readItemPlayback({ assets: [row] }, true)).toMatchObject({
        recordings: [],
        unavailable: true,
    });
    expect(readItemFileLinks({ assets: [row] }).files).toHaveLength(1);
    expect(readItemPlayback({ assets: [file({ source_type: 'file' })] }, true)).toMatchObject({
        recordings: [],
        unavailable: true,
    });
});

it('admits encrypted VTT through its emitted same-origin full-body endpoint', () => {
    const caption = file({
        id: 12,
        version_role: 'subtitle',
        file_type: 'vtt',
        is_encrypted: true,
    });
    const model = readItemPlayback({ assets: [file()], subtitles: [caption] }, true);
    expect(model.captions[0]?.sources[0]).toEqual({
        kind: 'file',
        versionId: 12,
        url: caption.url,
    });
    expect(model.unavailable).toBe(false);
    const external = readItemPlayback(
        {
            assets: [file()],
            subtitles: [{ ...caption, url: 'https://cdn.example.test/encrypted.vtt' }],
        },
        true,
    );
    expect(external.captions).toEqual([]);
    expect(external.unavailable).toBe(true);
});

it.each(['mp4', 'video/mp4', 'video'])(
    'admits supported MP4 metadata form %s through the emitted endpoint',
    (fileType) => {
        expect(
            readItemPlayback(
                {
                    assets: [
                        file({
                            file_type: fileType,
                            original_filename: 'opaque.MP4',
                            source_type: 'google_drive',
                        }),
                    ],
                },
                false,
            ).recordings,
        ).toHaveLength(1);
    },
);

it.each([
    { source_type: 'google_drive', url: 'https://drive.google.com/uc?id=provider-id' },
    { url: null, source_value: '/must-not-use' },
    { url: 'javascript:alert(1)' },
    { url: 'https://user:password@example.test/media' },
    { playback_compatible: 0 },
    { readiness_status: 'processing' },
])('retains a valid recording beside unavailable delivery without a fallback: %p', (overrides) => {
    const model = readItemPlayback({ assets: [file(), file({ id: 12, ...overrides })] }, true);
    expect(model.recordings[0]?.sources.map(({ versionId }) => versionId)).toEqual([11]);
    expect(model.unavailable).toBe(true);
});

it('keeps variant admission, canonical VTT and timeline membership distinct', () => {
    const value = {
        assets: [
            file(),
            file({ id: 12, version_role: 'dub', language_code: 'de', timeline_group: 'other' }),
        ],
        subtitles: [
            file({ id: 13, version_role: 'subtitle', file_type: 'vtt' }),
            file({ id: 14, version_role: 'subtitle', file_type: 'srt' }),
        ],
    };
    expect(readItemPlayback(value, false).recordings).toHaveLength(1);
    const model = readItemPlayback(value, true);
    expect(model.recordings.map(({ language, timeline }) => [language, timeline])).toEqual([
        ['en', 'original'],
        ['de', 'other'],
    ]);
    expect(model.captions.map(({ role, timeline }) => [role, timeline])).toEqual([
        ['subtitle', 'original'],
    ]);
    expect(model.unavailable).toBe(true);
    expect(readItemPlayback({ assets: [file(), { version_role: 'dub' }] }, false).unavailable).toBe(
        false,
    );
});

it.each([
    null,
    { assets: null },
    { assets: [null] },
    { assets: [file(), file()] },
    { assets: [file({ id: '01' })] },
    { assets: [file({ version_role: undefined })] },
    { assets: [file({ is_primary: {} })] },
    { assets: [file({ playback_compatible: 'false' })] },
    { assets: [file({ language_code: {} })] },
    { assets: [file({ timeline_group: false })] },
    { assets: [file({ url: {} })] },
    { assets: [file({ readiness_status: {} })] },
    { subtitles: [file()] },
])('contains malformed consumed structure before player rendering: %p', (value) => {
    expect(readItemPlayback(value, true)).toEqual({
        recordings: [],
        captions: [],
        language: 'und',
        unavailable: true,
    });
});

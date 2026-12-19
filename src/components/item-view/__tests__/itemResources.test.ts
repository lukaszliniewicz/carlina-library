import { expect, it } from '@jest/globals';
import { readItemResources } from '../itemResources';

const file = (overrides: Record<string, unknown> = {}) => ({
    id: 11,
    version_role: 'main',
    source_type: 'local_file',
    file_type: 'pdf',
    url: '/delivery/11?media_cap=synthetic%2Bcap',
    ...overrides,
});

it('admits canonical resource metadata and active text alternatives without mutating input', () => {
    const row = Object.freeze({
        id: '2',
        title: 'Companion readings',
        capabilities: { read_content: true },
        description: 'For this session',
        language_code: 'en',
        assets: Object.freeze([Object.freeze(file())]),
        translations: Object.freeze([
            Object.freeze(
                file({ id: 12, version_role: 'translated_document', language_code: 'fr' }),
            ),
            Object.freeze(file({ id: 13, version_role: 'transcript', file_type: 'text/plain' })),
        ]),
        download_url: '/obsolete',
    });
    const result = readItemResources([row]);
    expect(result.unavailable).toBe(false);
    expect(result.resources[0]).toMatchObject({
        id: 2,
        title: row.title,
        description: row.description,
    });
    expect(
        result.resources[0]?.downloads.files.map(({ kind, languageCode }) => [kind, languageCode]),
    ).toEqual([
        ['download', 'en'],
        ['translation', 'fr'],
        ['transcript', 'en'],
    ]);
    expect(result.resources[0]).not.toHaveProperty('download_url');
    expect(row).toHaveProperty('download_url', '/obsolete');
});

it('retains outline metadata without inventing files from old aliases or history', () => {
    const result = readItemResources([
        { id: 2, title: 'Outline', versions: [file()], download_url: '/obsolete', url: '/old' },
    ]);
    expect(result).toEqual({
        unavailable: false,
        resources: [
            {
                id: 2,
                title: 'Outline',
                description: '',
                readContent: false,
                downloads: { files: [], unavailable: false },
            },
        ],
    });
    expect(readItemResources(undefined)).toEqual({ resources: [], unavailable: false });
    expect(readItemResources([])).toEqual({ resources: [], unavailable: false });
});

it('holds malformed media while retaining checked resource metadata', () => {
    const result = readItemResources([
        { id: 2, title: 'Companion', capabilities: { read_content: true }, assets: null },
    ]);
    expect(result).toEqual({
        unavailable: false,
        resources: [
            {
                id: 2,
                title: 'Companion',
                description: '',
                readContent: true,
                downloads: { files: [], unavailable: true },
            },
        ],
    });
});

it('rejects missing or retired text roles instead of treating arbitrary links as translations', () => {
    for (const role of [undefined, 'translation', 'main']) {
        const result = readItemResources([
            {
                id: 2,
                title: 'Companion',
                capabilities: { read_content: true },
                translations: [file({ version_role: role })],
            },
        ]);
        expect(result.resources[0]?.downloads).toEqual({ files: [], unavailable: true });
    }
});

it.each([
    null,
    {},
    [null],
    [false],
    [{ id: 0, title: 'Invalid' }],
    [{ id: '02', title: 'Invalid' }],
    [{ id: 2, title: {} }],
    [{ id: 2, title: 'Invalid', description: {} }],
    [
        { id: 2, title: 'First' },
        { id: '2', title: 'Duplicate' },
    ],
    [
        { id: 2, title: 'First' },
        { id: 3, title: [] },
    ],
])('holds an incomplete resource list without returning a partial census: %p', (value) => {
    expect(readItemResources(value)).toEqual({ resources: [], unavailable: true });
});

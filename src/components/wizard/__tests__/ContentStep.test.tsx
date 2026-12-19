import { act, useState, type ComponentProps, type Dispatch, type SetStateAction } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, it, jest } from '@jest/globals';
import ContentStep from '../ContentStep';
import type DualVideoUploader from '../../form/DualVideoUploader';
import type ImageUploader from '../../form/ImageUploader';
import type FileFormats from '../../form/FileFormats';
import type { FileFormat } from '../../form/FileFormats';
import type RelatedMaterials from '../../form/RelatedMaterials';
import { editorType } from '../../form/test-fixtures/editorTypeFixtures';
import { commentSettingsFixture } from '../../comments/commentTestFixture';
import { draftRowKey, inheritDraftRow } from '../../../utils/draftRowIdentity';

const mockSettings = commentSettingsFixture();
const mockVideos: ComponentProps<typeof DualVideoUploader>[] = [];
const mockImages: ComponentProps<typeof ImageUploader>[] = [];
const mockFormats: ComponentProps<typeof FileFormats>[] = [];
const mockRelated: ComponentProps<typeof RelatedMaterials>[] = [];
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('react-router-dom', () => ({ useParams: () => ({}) }));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../../form/ImageUploader', () => ({
    __esModule: true,
    default: (props: ComponentProps<typeof ImageUploader>) => {
        mockImages.push(props);
        return null;
    },
}));
jest.mock('../../form/DualVideoUploader', () => ({
    __esModule: true,
    default: (props: ComponentProps<typeof DualVideoUploader>) => {
        mockVideos.push(props);
        return null;
    },
}));
jest.mock('../../form/FileFormats', () => ({
    __esModule: true,
    default: (props: ComponentProps<typeof FileFormats>) => {
        mockFormats.push(props);
        return null;
    },
}));
jest.mock('../../form/StructureBuilder', () => ({ __esModule: true, default: () => null }));
jest.mock('../../form/RelatedMaterials', () => ({
    __esModule: true,
    default: (props: ComponentProps<typeof RelatedMaterials>) => {
        mockRelated.push(props);
        return null;
    },
}));
jest.mock('../../form/ChildItemManager', () => ({ __esModule: true, default: () => null }));
jest.mock('../../toc/VersionTocEditor', () => ({ __esModule: true, default: () => null }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const types = [
    editorType({
        id: 7,
        slug: 'video',
        media_type: 'video',
        type_config: { allowed_auxiliary_types: ['interview'] },
    }),
    editorType({ id: 8, slug: 'interview', media_type: 'video' }),
    editorType({ id: 9, slug: 'book', media_type: 'document' }),
];
const makeData = () => ({
    title: 'Initial title',
    description: 'Initial description',
    type_term_id: '7',
    language: 'en',
    is_recommendation: false,
    visibility: 'private',
    youtube_id: '',
    youtube_id_edited: false,
    extra_data: { opaque: [0, false, null] },
});
type Draft = ReturnType<typeof makeData>;
const media = (patch: Partial<FileFormat> = {}): FileFormat => ({
    format: 'pdf',
    source_type: 'file',
    source_value: '',
    version_role: 'main',
    language_code: 'en',
    ...patch,
});
const youtube = media({
    id: 10,
    source_type: 'youtube',
    source_value: 'AbCdEf_1-23',
    format: 'video',
    file_type: 'video',
    is_primary: 1,
});
const archive = media({
    id: 20,
    format: 'MP4',
    file_type: 'video',
    original_filename: 'Original.mp4',
});
const subtitle = media({ id: 30, version_role: 'subtitle', format: 'vtt' });
const history = media({
    id: 50,
    source_type: 'url',
    source_value: 'https://example.test/old',
    readiness_status: 'ready',
    source_metadata: { pdf_replacement: { replaced_by: 60 } },
});
const link = media({
    id: 42,
    source_type: 'url',
    source_value: 'https://example.test/current',
    is_primary: 1,
    source_metadata: { keep: [0, false, null] },
});
const originalSettings = window.freeLibrarySettings;
let root: Root;
let mount: HTMLDivElement;
let initialData: Draft;
let initialVersions: FileFormat[];
let snapshot: {
    data: Draft;
    versions: FileFormat[];
    thumbnail: { id: number | string; url: string; path?: string } | undefined;
};
let setData: Dispatch<SetStateAction<Draft>>;
let setVersions: Dispatch<SetStateAction<FileFormat[]>>;
let changeData: Dispatch<SetStateAction<Draft>>;
let defer: boolean;
let queued: SetStateAction<Draft>[];
let occurrences: boolean;
function Fixture() {
    const [data, writeData] = useState(initialData);
    const [versions, writeVersions] = useState(initialVersions);
    const [thumbnail, writeThumbnail] = useState<{
        id: number | string;
        url: string;
        path?: string;
    }>();
    setData = writeData;
    setVersions = writeVersions;
    changeData = (update) => {
        if (defer) queued.push(update);
        else writeData(update);
    };
    snapshot = { data, versions, thumbnail };
    return (
        <ContentStep
            formData={data}
            setFormData={changeData}
            thumbnail={thumbnail}
            setThumbnail={writeThumbnail}
            fileFormats={versions}
            setFileFormats={writeVersions}
            structure={[]}
            setStructure={() => {}}
            auxiliary={[]}
            setAuxiliary={() => {}}
            types={types}
            relatedTypes={[]}
            enableOccurrences={occurrences}
        />
    );
}
const render = () =>
    act(async () => {
        root.render(<Fixture />);
    });
const fill = (label: string, value: string) =>
    act(async () => {
        const name = Array.from(mount.querySelectorAll('label')).find((node) =>
            node.textContent?.trim().startsWith(label),
        );
        if (!name) throw new Error('Missing field ' + label);
        const input = mount.querySelector<HTMLInputElement>(`[id="${name.htmlFor}"]`)!;
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            input,
            value,
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
const field = (label: string) => {
    const name = Array.from(mount.querySelectorAll('label')).find((node) =>
        node.textContent?.trim().startsWith(label),
    );
    return mount.querySelector<HTMLInputElement>(`[id="${name?.htmlFor}"]`)!;
};
beforeEach(() => {
    jest.clearAllMocks();
    mockVideos.length = 0;
    mockImages.length = 0;
    mockFormats.length = 0;
    mockRelated.length = 0;
    window.freeLibrarySettings = { ...mockSettings };
    initialData = makeData();
    initialVersions = [youtube, archive, subtitle, history];
    occurrences = false;
    defer = false;
    queued = [];
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
    window.freeLibrarySettings = originalSettings;
});

it('gives new related-material rows the item language, or und when it is unset', async () => {
    await render();
    expect(mockRelated.length).toBeGreaterThan(0);
    for (const props of mockRelated) expect(props.defaultLanguage).toBe('en');
    mockRelated.length = 0;
    await act(async () => setData((current) => ({ ...current, language: '' })));
    expect(mockRelated.length).toBeGreaterThan(0);
    for (const props of mockRelated) expect(props.defaultLanguage).toBe('und');
});

it('composes manual video fields with pending root edits', async () => {
    await render();
    defer = true;
    changeData((current) => ({ ...current, title: 'Pending title', language: 'fr' }));
    await fill('Manual YouTube ID', 'invalid!');
    await act(async () => {
        defer = false;
        for (const update of queued) setData(update);
    });
    expect(snapshot.data).toMatchObject({
        title: 'Pending title',
        language: 'fr',
        youtube_id: 'invalid!',
        youtube_id_edited: true,
        extra_data: { opaque: [0, false, null] },
    });
    expect(snapshot.versions).toEqual(initialVersions);
});
it('an admitted completion uses current root data and keeps unrelated canonical media', async () => {
    await render();
    const old = mockVideos.at(-1)!;
    await act(async () =>
        setData((current) => ({
            ...current,
            title: 'New title',
            description: 'New description',
            language: 'fr',
        })),
    );
    await act(async () =>
        old.onIdsChange({ youtube_id: 'ZyXwVu_9-87', file_id: 80, file_name: 'Replacement.mp4' }),
    );
    expect(snapshot.data).toMatchObject({
        title: 'New title',
        description: 'New description',
        language: 'fr',
        youtube_id: 'ZyXwVu_9-87',
        youtube_id_edited: false,
    });
    expect(snapshot.versions.find((row) => row.id === 80)?.language_code).toBe('fr');
    expect(snapshot.versions).toContain(subtitle);
    expect(snapshot.versions).toContain(history);
});
it('retains root edits queued before a video completion', async () => {
    await render();
    const job = mockVideos.at(-1)!;
    defer = true;
    changeData((current) => ({ ...current, title: 'Pending title' }));
    await act(async () => job.onIdsChange({ youtube_id: 'ZyXwVu_9-87' }));
    await act(async () => {
        defer = false;
        for (const update of queued) setData(update);
    });
    expect(snapshot.data.title).toBe('Pending title');
});
it.each(['type', 'recommendation', 'occurrences', 'aba'])(
    'retires held root media and cover callbacks after a %s context change',
    async (mode) => {
        await render();
        const video = mockVideos.at(-1)!,
            image = mockImages.at(-1)!;
        if (mode === 'occurrences') {
            occurrences = true;
            await render();
        } else {
            await act(async () =>
                setData((current) => ({
                    ...current,
                    ...(mode === 'recommendation'
                        ? { is_recommendation: true }
                        : { type_term_id: '8' }),
                })),
            );
            if (mode === 'aba')
                await act(async () => setData((current) => ({ ...current, type_term_id: '7' })));
        }
        const before = snapshot;
        await act(async () => {
            video.onIdsChange({ file_id: 80, file_name: 'Late.mp4' });
            video.onSubtitlesChange([{ id: 90, language: 'fr' }]);
            image.onSelect(11, 'https://example.test/late.png');
        });
        expect(snapshot).toEqual(before);
    },
);
it('retires held callbacks when unmounted', async () => {
    await render();
    const video = mockVideos.at(-1)!,
        image = mockImages.at(-1)!;
    await act(async () => root.render(null));
    const before = snapshot;
    await act(async () => {
        video.onIdsChange({ youtube_id: 'ZyXwVu_9-87' });
        image.onSelect(11, 'https://example.test/late.png');
    });
    expect(snapshot).toEqual(before);
});
it('replaces a saved recommendation URL with a fresh source and retains every old row', async () => {
    initialData.is_recommendation = true;
    initialVersions = [subtitle, history, archive, link];
    await render();
    expect(field('Link URL').value).toBe(link.source_value);
    await fill('Link URL', 'https://example.test/revised');
    expect(snapshot.versions.map((row) => row.id)).toEqual([undefined, 30, 50, 20, 42]);
    expect(snapshot.versions.find((row) => row.id === 42)).toMatchObject({
        id: 42,
        source_type: 'url',
        source_value: link.source_value,
        source_metadata: { keep: [0, false, null] },
    });
    expect(snapshot.versions[0]).toMatchObject({
        source_type: 'url',
        source_value: 'https://example.test/revised',
        is_primary: 1,
    });
    expect(snapshot.versions[0]).not.toHaveProperty('id');
    expect(snapshot.versions[0]).not.toHaveProperty('source_metadata');
    expect(draftRowKey(snapshot.versions[4]!)).toBe(draftRowKey(link));
    expect(snapshot.versions[1]).toBe(subtitle);
    expect(snapshot.versions[2]).toBe(history);
});
it('a new recommendation URL never borrows a non-URL or historical identity', async () => {
    initialData.is_recommendation = true;
    initialVersions = [archive, subtitle, history];
    await render();
    expect(field('Link URL').value).toBe('');
    await fill('Link URL', 'https://example.test/new');
    const created = snapshot.versions.find(
        (row) => row.source_value === 'https://example.test/new',
    )!;
    expect(created).toMatchObject({
        source_type: 'url',
        version_role: 'main',
        language_code: 'en',
    });
    expect(created.id).toBeUndefined();
    expect(snapshot.versions.map((row) => row.id)).toEqual([undefined, 20, 30, 50]);
});
it('retains unrelated current metadata when editing a recommendation URL', async () => {
    initialData.is_recommendation = true;
    initialVersions = [link, subtitle];
    await render();
    await act(async () =>
        setVersions((current) =>
            current.map((row) =>
                row.id === link.id
                    ? inheritDraftRow(row, {
                          ...row,
                          language_code: 'de',
                          variant_label: 'Kept label',
                      })
                    : row,
            ),
        ),
    );
    await fill('Link URL', link.source_value);
    expect(snapshot.versions[0]).toMatchObject({
        id: 42,
        language_code: 'de',
        variant_label: 'Kept label',
        source_value: link.source_value,
    });
    expect(snapshot.versions[1]).toBe(subtitle);
});

it('composes one unsaved URL source while typing and can reselect the retained original', async () => {
    initialData.is_recommendation = true;
    initialVersions = [link, subtitle];
    await render();
    await fill('Link URL', 'https://example.test/first');
    const pendingKey = draftRowKey(snapshot.versions[0]!);
    await fill('Link URL', 'https://example.test/second');
    expect(snapshot.versions.filter((row) => !row.id)).toHaveLength(1);
    expect(draftRowKey(snapshot.versions[0]!)).toBe(pendingKey);
    expect(snapshot.versions.find((row) => row.id === link.id)?.source_value).toBe(
        link.source_value,
    );
    await fill('Link URL', link.source_value);
    expect(snapshot.versions.map((row) => row.id)).toEqual([42, 30]);
    expect(snapshot.versions[0]?.is_primary).toBe(1);
    expect(draftRowKey(snapshot.versions[0]!)).toBe(draftRowKey(link));
});

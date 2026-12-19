import { editorType } from '../test-fixtures/editorTypeFixtures';
import { readEditorTypeConfiguration } from '../editorTypeRegistry';
import { act, useState } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import ContentStep from '../../wizard/ContentStep';
import StructureBuilder from '../StructureBuilder';
import RelatedMaterials from '../RelatedMaterials';

function required<T>(value: T | undefined | null): T {
    if (value === undefined || value === null)
        throw new Error('Missing CanonicalMediaEditors fixture value.');
    return value;
}

jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => ({ features: {} }) }));
jest.mock('react-router-dom', () => ({
    useParams: () => ({}),
    Link: ({ children, to }: any) => <a href={to}>{children}</a>,
}));
jest.mock('../ImageUploader', () => ({ __esModule: true, default: () => null }));
jest.mock('../FileFormats', () => ({ __esModule: true, default: () => null }));
jest.mock('../ChildItemManager', () => ({ __esModule: true, default: () => null }));
jest.mock('../../toc/VersionTocEditor', () => ({ __esModule: true, default: () => null }));
jest.mock('../LanguagePicker', () => ({ __esModule: true, default: () => null }));
jest.mock('../ItemAutocomplete', () => ({ __esModule: true, default: () => null }));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../SmartFileUploader', () => ({
    __esModule: true,
    default: ({ currentFilename, onUploadComplete, onRemove }: any) => (
        <>
            <output data-filename>{currentFilename}</output>
            <button onClick={() => onUploadComplete({ file_id: 99, original_filename: 'new.pdf' })}>
                Upload file
            </button>
            <button onClick={onRemove}>Clear file</button>
        </>
    ),
}));
jest.mock('../DualVideoUploader', () => ({
    __esModule: true,
    default: ({
        title,
        currentYoutubeId,
        currentFileId,
        onIdsChange,
        subtitles = [],
        onSubtitlesChange,
        transcripts = [],
        onTranscriptsChange,
    }: any) => (
        <div data-video={title}>
            <output data-stream>{currentYoutubeId}</output>
            <output data-archive>{currentFileId}</output>
            <output data-caption>{subtitles.map((track: any) => track.id).join(',')}</output>
            <button
                onClick={() =>
                    onIdsChange({ youtube_id: 'ZYXWVUTSRQP', file_id: 99, file_name: 'new.mp4' })
                }
            >
                Upload both
            </button>
            <button onClick={() => onIdsChange({ youtube_id: '' })}>Clear stream</button>
            <button onClick={() => onIdsChange({ file_name: '' })}>Clear archive</button>
            <button
                onClick={() =>
                    onSubtitlesChange(subtitles.map((track: any) => ({ ...track, language: 'de' })))
                }
            >
                Change caption language
            </button>
            <button
                onClick={() =>
                    onSubtitlesChange(
                        subtitles.map((track: any) => ({ ...track, id: 99, file_name: 'new.vtt' })),
                    )
                }
            >
                Replace captions
            </button>
            <button
                onClick={() =>
                    onSubtitlesChange(
                        subtitles.map((track: any) => ({ ...track, id: undefined, file_name: '' })),
                    )
                }
            >
                Clear caption file
            </button>
            <button onClick={() => onSubtitlesChange([])}>Remove captions</button>
            <button
                onClick={() =>
                    onTranscriptsChange([
                        ...transcripts,
                        { id: 98, language: 'fr', file_name: 'transcript.pdf' },
                    ])
                }
            >
                Add transcript
            </button>
            <button onClick={() => onTranscriptsChange([])}>Remove transcripts</button>
        </div>
    ),
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const youtube = {
    id: 10,
    format: 'video',
    source_type: 'youtube',
    source_value: 'abcdefghijk',
    version_role: 'main',
    is_primary: 1,
};
const archive = {
    id: 20,
    format: 'MP4',
    file_type: 'MP4',
    source_type: 'google_drive',
    source_value: 'archive',
    version_role: 'main',
};
const subtitle = {
    id: 30,
    format: 'vtt',
    source_type: 'file',
    source_value: 'captions',
    version_role: 'subtitle',
};
const history = { ...archive, id: 40, superseded_by: 20 };
let mount: HTMLDivElement;
let root: Root;
let snapshot: any;
beforeEach(() => {
    snapshot = undefined;
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
});
const click = async (text: string, scope: ParentNode = mount) => {
    const button = Array.from(scope.querySelectorAll('button')).find(
        (candidate) => candidate.textContent === text,
    );
    expect(button).toBeDefined();
    await act(async () => button!.click());
};
const change = (input: HTMLInputElement | HTMLSelectElement, value: string) => {
    act(() => {
        const prototype =
            input.tagName === 'SELECT' ? HTMLSelectElement.prototype : HTMLInputElement.prototype;
        Object.getOwnPropertyDescriptor(prototype, 'value')!.set!.call(input, value);
        input.dispatchEvent(
            new Event(input.tagName === 'SELECT' ? 'change' : 'input', { bubbles: true }),
        );
    });
};
function RootEditor() {
    const [versions, setVersions] = useState<any[]>([youtube, archive, subtitle, history]);
    const [data, setData] = useState({
        title: 'Root',
        description: '',
        visibility: 'public',
        is_recommendation: false,
        type_term_id: 7,
        language: 'en',
        youtube_id: 'staleAlias!',
        youtube_id_edited: false,
    });
    snapshot = { versions, data };
    return (
        <ContentStep
            formData={data}
            setFormData={setData}
            fileFormats={versions}
            setFileFormats={setVersions}
            thumbnail={undefined}
            setThumbnail={() => {}}
            structure={[]}
            setStructure={() => {}}
            auxiliary={[]}
            setAuxiliary={() => {}}
            types={[editorType({ id: 7, slug: 'video', media_type: 'video' })]}
            relatedTypes={[]}
            enableOccurrences={false}
        />
    );
}
function ChildEditor({ nested = false }: { nested?: boolean }) {
    const material = {
        title: nested ? 'Occurrence' : 'Unit',
        type_slug: 'session',
        date_display: 'Spring 1983',
        source_type: 'file',
        source_value: '',
        language: 'en',
        youtube_id: 'staleAlias!',
        savedVersionIds: [10, 20, 30, 40],
        versions: [youtube, archive, subtitle, history],
    };
    const [units, setUnits] = useState<any[]>(
        nested ? [{ ...material, title: 'Unit', versions: [], structure: [material] }] : [material],
    );
    snapshot = nested ? units[0].structure[0] : units[0];
    return (
        <StructureBuilder
            units={units}
            onChange={setUnits}
            allTypes={[editorType({ id: 1, slug: 'session', name: 'Session' })]}
            config={readEditorTypeConfiguration({ media_type: 'video', supports_sub_units: true })}
        />
    );
}
function AuxiliaryEditor() {
    const [materials, setMaterials] = useState<any[]>([
        {
            title: 'Resource',
            source_type: 'google_drive',
            source_value: 'archive',
            file_id: 20,
            savedVersionIds: [20, 30, 40],
            versions: [archive, subtitle, history],
        },
    ]);
    snapshot = materials[0];
    return <RelatedMaterials materials={materials} onChange={setMaterials} availableTypes={[]} />;
}

function DocumentEditor() {
    const [units, setUnits] = useState<any[]>([
        {
            title: 'Document',
            type_slug: 'issue',
            source_type: 'file',
            source_value: '',
            savedVersionIds: [20, 30, 40],
            versions: [
                { ...archive, format: 'pdf', file_type: 'pdf', original_filename: 'old.pdf' },
                subtitle,
                history,
            ],
        },
    ]);
    snapshot = units[0];
    return (
        <StructureBuilder
            units={units}
            onChange={setUnits}
            allTypes={[editorType({ id: 1, slug: 'issue', name: 'Issue' })]}
        />
    );
}

describe('canonical media editor interactions', () => {
    it('nested part fields use canonical keys and an empty designation stays empty', async () => {
        function PartEditor() {
            const [units, setUnits] = useState<any[]>([
                {
                    id: 51,
                    title: 'Part',
                    type_slug: 'part',
                    source_type: 'file',
                    source_value: '',
                    part_detail_1: '',
                    part_detail_2: '0',
                    extent: '20',
                    date_display: 'Spring 1983',
                    date_end: '1983-09-12 16:45:23',
                },
            ]);
            snapshot = units[0];
            return (
                <StructureBuilder
                    units={units}
                    onChange={setUnits}
                    allTypes={[
                        editorType({
                            id: 7,
                            slug: 'part',
                            name: 'Part',
                            type_config: {
                                fields: {
                                    part_detail_1: { label: 'Volume', type: 'text' },
                                    part_detail_2: { label: 'Issue', type: 'text' },
                                    extent: { label: 'Pages', type: 'text' },
                                    date_display: { label: 'Publication date', type: 'date' },
                                    date_end: { label: 'End date', type: 'date' },
                                },
                            },
                        }),
                    ]}
                />
            );
        }
        await act(async () => root.render(<PartEditor />));
        const inputs = ['Volume', 'Issue', 'Pages', 'Publication date', 'End date'].map((name) => {
            const label = Array.from(mount.querySelectorAll('label')).find(
                (candidate) => candidate.textContent === name,
            );
            expect(label).toBeDefined();
            return mount.querySelector<HTMLInputElement>(`[id="${label!.htmlFor}"]`)!;
        });
        expect(inputs.map((input) => input.value)).toEqual([
            '',
            '0',
            '20',
            'Spring 1983',
            '1983-09-12 16:45:23',
        ]);
        expect(required(inputs[3]).type).toBe('text');
        expect(required(inputs[4]).type).toBe('text');
        change(required(inputs[3]), '1984');
        expect(snapshot.date_display).toBe('1984');
        expect(snapshot).not.toHaveProperty('date');
        expect(snapshot).not.toHaveProperty('book_publication_date');
        change(required(inputs[4]), '1984-06-12');
        expect(snapshot.date_end).toBe('1984-06-12');
        change(required(inputs[0]), 'II');
        change(required(inputs[1]), '4');
        change(required(inputs[2]), '21-40');
        expect(snapshot).toMatchObject({
            part_detail_1: 'II',
            part_detail_2: '4',
            extent: '21-40',
        });
        for (const field of ['volume', 'issue', 'pages', 'periodical_volume', 'periodical_issue']) {
            expect(snapshot).not.toHaveProperty(field);
        }
        change(required(inputs[0]), '');
        expect(required(inputs[0]).value).toBe('');
        expect(snapshot.part_detail_1).toBe('');
        expect(snapshot.id).toBe(51);
    });

    it('occurrence date editing preserves labels and writes only the canonical field', async () => {
        await act(async () => root.render(<ChildEditor nested />));
        const label = Array.from(mount.querySelectorAll('label')).find(
            (candidate) => candidate.textContent === 'Occurrence date',
        );
        expect(label).toBeDefined();
        const input = mount.querySelector<HTMLInputElement>(`[id="${label!.htmlFor}"]`)!;
        expect(input.type).toBe('text');
        expect(input.value).toBe('Spring 1983');
        change(input, '1984');
        expect(snapshot.date_display).toBe('1984');
        expect(snapshot).not.toHaveProperty('date');
        expect(snapshot).not.toHaveProperty('book_publication_date');
        change(input, '');
        expect(input.value).toBe('');
        expect(snapshot.date_display).toBe('');
    });

    it.each([false, true])(
        'caption and transcript controls write canonical envelopes (nested=%s)',
        async (nested) => {
            await act(async () => root.render(<ChildEditor nested={nested} />));
            const video = mount.querySelector(`[data-video="${nested ? 'Occurrence' : 'Unit'}"]`)!;
            expect(video.querySelector('[data-caption]')?.textContent).toBe('30');
            await click('Change caption language', video);
            expect(snapshot.versions.find((version: any) => version.id === 30)).toMatchObject({
                source_value: 'captions',
                version_role: 'subtitle',
                language_code: 'de',
            });
            expect(snapshot).not.toHaveProperty('translations');
            await click('Replace captions', video);
            expect(snapshot.versions.find((version: any) => version.id === 99)).toMatchObject({
                source_type: 'file',
                source_value: '',
                version_role: 'subtitle',
                file_type: 'text/vtt',
            });
            expect(snapshot.delete_versions).toEqual([30]);
            await click('Clear caption file', video);
            expect(
                snapshot.versions.find((version: any) => version.version_role === 'subtitle'),
            ).toMatchObject({
                id: undefined,
                source_value: '',
            });
            await click('Remove captions', video);
            await click('Add transcript', video);
            expect(snapshot.versions.find((version: any) => version.id === 98)).toMatchObject({
                version_role: 'transcript',
                file_type: 'pdf',
                language_code: 'fr',
            });
            await click('Remove transcripts', video);
            expect(snapshot.versions).toEqual([youtube, archive, history]);
            expect(snapshot.delete_versions).toEqual([30]);
        },
    );

    it('auxiliary translations use separate records and preserve existing translated files', async () => {
        const legacy = {
            ...archive,
            id: 70,
            version_role: 'translated_document',
            original_filename: 'translated.pdf',
            language_code: 'de',
        };
        function TranslationResource() {
            const [materials, setMaterials] = useState<any[]>([
                {
                    id: 88,
                    title: 'Handout',
                    source_type: 'file',
                    source_value: '',
                    savedVersionIds: [20, 70],
                    versions: [archive, legacy],
                },
            ]);
            snapshot = materials[0];
            return (
                <RelatedMaterials
                    materials={materials}
                    onChange={setMaterials}
                    availableTypes={[]}
                />
            );
        }
        await act(async () => root.render(<TranslationResource />));
        expect(mount.querySelector('a')?.getAttribute('href')).toBe('/add-item?translation_of=88');
        expect(mount.textContent).toContain('translated.pdf');
        expect(mount.textContent).not.toContain('Add Translation');
        await click('Upload file');
        expect(snapshot.versions).toContainEqual(legacy);
        expect(snapshot.delete_versions).toEqual([20]);
        expect(snapshot).not.toHaveProperty('translations');
    });

    it('renders canonical channels and preserves media while a manual ID is incomplete', async () => {
        await act(async () => root.render(<RootEditor />));
        expect(mount.querySelector('[data-stream]')?.textContent).toBe('abcdefghijk');
        expect(mount.querySelector('[data-archive]')?.textContent).toBe('20');
        const manual = mount.querySelector(
            'input[placeholder="e.g. dQw4w9WgXcQ"]',
        ) as HTMLInputElement;
        change(manual, 'abc');
        expect(manual.value).toBe('abc');
        expect(snapshot.data.youtube_id_edited).toBe(true);
        expect(snapshot.versions).toEqual([youtube, archive, subtitle, history]);
        change(manual, 'ZYXWVUTSRQP');
        expect(snapshot.data.youtube_id_edited).toBe(false);
        expect(
            snapshot.versions.find((v: any) => v.source_value === 'ZYXWVUTSRQP').id,
        ).toBeUndefined();
        expect(snapshot.versions.find((v: any) => v.id === 10).source_value).toBe('abcdefghijk');
        await click('Upload both');
        expect(snapshot.versions).toContainEqual(subtitle);
        expect(snapshot.versions).toContainEqual(history);
        expect(mount.querySelector('[data-archive]')?.textContent).toBe('99');
    });

    it.each([false, true])(
        'child clear carries exact item-owned deletion IDs (nested=%s)',
        async (nested) => {
            await act(async () => root.render(<ChildEditor nested={nested} />));
            const video = mount.querySelector(`[data-video="${nested ? 'Occurrence' : 'Unit'}"]`)!;
            expect(video.querySelector('[data-stream]')?.textContent).toBe('abcdefghijk');
            expect(video.querySelector('[data-archive]')?.textContent).toBe('20');
            await click('Clear stream', video);
            expect(snapshot.delete_versions).toEqual([10]);
            expect(snapshot.versions).toEqual(expect.arrayContaining([subtitle, history]));
            await click('Upload both', video);
            expect(snapshot.delete_versions).toEqual([10, 20]);
            await click('Clear archive', video);
            expect(snapshot.delete_versions).toEqual([10, 20]);
            expect(snapshot.versions.some((v: any) => v.id === 99)).toBe(false);
        },
    );

    it('document units replace and clear their selected main without manufacturing video or dropping other roles', async () => {
        await act(async () => root.render(<DocumentEditor />));
        expect(mount.querySelector('[data-filename]')?.textContent).toBe('old.pdf');
        await click('Upload file');
        expect(snapshot.versions.find((v: any) => v.id === 99)).toMatchObject({
            format: 'file',
            source_type: 'file',
        });
        expect(snapshot.delete_versions).toEqual([20]);
        expect(snapshot.versions).toEqual(expect.arrayContaining([subtitle, history]));
        await click('Clear file');
        expect(snapshot.versions).toEqual([subtitle, history]);
        expect(snapshot.delete_versions).toEqual([20]);
        const link = mount.querySelector('input[type="url"]') as HTMLInputElement;
        change(link, 'https://example.test/new.pdf');
        expect(
            snapshot.versions.find((v: any) => v.version_role === 'main' && !v.superseded_by),
        ).toMatchObject({ source_type: 'url', source_value: 'https://example.test/new.pdf' });
        expect(snapshot.versions.find((v: any) => v.source_type === 'url').id).toBeUndefined();
    });

    it('auxiliary source changes create a new identity and preserve unrelated rows', async () => {
        await act(async () => root.render(<AuxiliaryEditor />));
        const source = Array.from(mount.querySelectorAll('select')).find((select) =>
            Array.from(select.options).some((option) => option.value === 'url'),
        )!;
        change(source, 'url');
        const link = mount.querySelector('input[type="url"]') as HTMLInputElement;
        change(link, 'https://example.test/new.pdf');
        expect(snapshot.versions.find((v: any) => v.source_type === 'url').id).toBeUndefined();
        expect(snapshot.delete_versions).toEqual([20]);
        expect(snapshot.versions).toEqual(expect.arrayContaining([subtitle, history]));
    });

    it('auxiliary upload replaces the selected main and preserves history and subtitles when cleared', async () => {
        await act(async () => root.render(<AuxiliaryEditor />));
        await click('Upload file');
        expect(snapshot.versions.find((v: any) => v.id === 99)).toBeDefined();
        expect(snapshot.delete_versions).toEqual([20]);
        expect(snapshot.versions).toEqual(expect.arrayContaining([subtitle, history]));
        await click('Clear file');
        expect(snapshot.versions).toEqual([subtitle, history]);
        expect(snapshot.delete_versions).toEqual([20]);
    });
});

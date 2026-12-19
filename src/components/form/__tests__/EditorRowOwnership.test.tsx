import { editorType } from '../test-fixtures/editorTypeFixtures';
import { readEditorTypeConfiguration } from '../editorTypeRegistry';
import { act, useState, type ComponentProps, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import type { DragEndEvent } from '@dnd-kit/core';
import FileFormats, { type FileFormat } from '../FileFormats';
import RelatedMaterials, { type RelatedMaterial } from '../RelatedMaterials';
import StructureBuilder from '../StructureBuilder';
import ContentStep from '../../wizard/ContentStep';
import type DualVideoUploader from '../DualVideoUploader';
import type SmartFileUploader from '../SmartFileUploader';
import { draftRowKey, inheritDraftRow } from '../../../utils/draftRowIdentity';
import { selectEditorTextTracks } from '../../../utils/editorMedia';
import type { SmartUploadResult } from '../../../utils/uploadRecords';
import apiFetch from '@wordpress/api-fetch';
import type CoverSelectionModal from '../../modals/CoverSelectionModal';
import type { FreeLibrarySettings } from '../../../types';

type CoverProps = ComponentProps<typeof CoverSelectionModal>;
const fetchMock =
    jest.mocked<(request: Parameters<typeof apiFetch>[0]) => Promise<unknown>>(apiFetch);
jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));

type VideoProps = ComponentProps<typeof DualVideoUploader>;
type UploadProps = ComponentProps<typeof SmartFileUploader>;
const mockFileJobs: Array<UploadProps['onUploadComplete']> = [];
const mockVideoJobs: VideoProps[] = [];
const mockItemSelections: Array<(item: { id: number; title: string }) => void> = [];
const mockCoverJobs: CoverProps[] = [];
const mockNotify = jest.fn();
const mockSettings: FreeLibrarySettings = {
    is_logged_in: true,
    user_id: 17,
    rest_nonce: 'row-fixture',
    rest_url: 'https://library.example.invalid/wp-json/free-library/v1/',
    pdfjs_wasm_url: '/pdfjs/wasm/',
    access_visibility: 'public',
    library_page_url: 'https://library.example.invalid/library/',
    login_url: '/wp-login.php',
    gdrive_only_uploads: '',
    gdrive_enabled: false,
    youtube_enabled: false,
    video_stream_provider: 'original_file',
    video_archive_provider: 'local',
    features: { variant_player: true },
};
const originalSettings = window.freeLibrarySettings;
let mockDragEnd: ((event: DragEndEvent) => void) | undefined;
jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => mockSettings,
}));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify }),
}));
jest.mock('react-router-dom', () => ({
    useParams: () => ({}),
    Link: ({ children, to }: { children: ReactNode; to: string }) => <a href={to}>{children}</a>,
}));
jest.mock('../ImageUploader', () => ({ __esModule: true, default: () => null }));
jest.mock('../ChildItemManager', () => ({ __esModule: true, default: () => null }));
jest.mock('../ItemAutocomplete', () => ({
    __esModule: true,
    default: ({
        targetKey,
        onSelect,
    }: {
        targetKey: string | number;
        onSelect: (item: { id: number; title: string }) => void;
    }) => (
        <button
            type="button"
            data-lookup-target={targetKey}
            onClick={() => mockItemSelections.push(onSelect)}
        >
            Begin item lookup
        </button>
    ),
}));
jest.mock('../../toc/VersionTocEditor', () => ({ __esModule: true, default: () => null }));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../../modals/CoverSelectionModal', () => ({
    __esModule: true,
    default: (props: CoverProps) => {
        const { isOpen, previews, onSelect } = props;
        if (isOpen) mockCoverJobs.push(props);
        return isOpen ? (
            <section data-cover-dialog>
                {previews.map((preview) => (
                    <button
                        key={preview.id}
                        data-preview-id={preview.id}
                        onClick={() => onSelect(preview.id)}
                    >
                        {preview.id}
                    </button>
                ))}
            </section>
        ) : null;
    },
}));
jest.mock('../LanguagePicker', () => ({
    __esModule: true,
    default: ({
        value,
        onChange,
    }: {
        value?: string | null;
        onChange: (value: string) => void;
    }) => (
        <input
            aria-label="Fixture language"
            value={value || ''}
            onChange={(event) => onChange(event.target.value)}
        />
    ),
}));
jest.mock('../SmartFileUploader', () => {
    const { useId } = jest.requireActual<typeof import('react')>('react');
    return {
        __esModule: true,
        default: function MockSmartFileUploader({
            onUploadComplete,
            currentFilename,
        }: UploadProps) {
            const id = useId();
            return (
                <div data-upload={id}>
                    <input aria-label="Fixture file" readOnly value={currentFilename || ''} />
                    <button type="button" onClick={() => mockFileJobs.push(onUploadComplete)}>
                        Begin file
                    </button>
                </div>
            );
        },
    };
});
jest.mock('../DualVideoUploader', () => ({
    __esModule: true,
    default: (props: VideoProps) => (
        <section data-video={props.title}>
            <button type="button" onClick={() => mockVideoJobs.push(props)}>
                Begin video
            </button>
        </section>
    ),
}));
jest.mock('@dnd-kit/core', () => {
    const original = jest.requireActual<typeof import('@dnd-kit/core')>('@dnd-kit/core');
    return {
        ...original,
        DndContext: ({
            children,
            onDragEnd,
        }: {
            children: ReactNode;
            onDragEnd?: (event: DragEndEvent) => void;
        }) => {
            mockDragEnd = onDragEnd;
            return <section>{children}</section>;
        },
    };
});
jest.mock('@dnd-kit/sortable', () => {
    const original = jest.requireActual<typeof import('@dnd-kit/sortable')>('@dnd-kit/sortable');
    return {
        ...original,
        SortableContext: ({ children }: { children: ReactNode }) => children,
        useSortable: ({ id }: { id: string | number }) => ({
            attributes: { 'data-row-key': id },
            listeners: {},
            setNodeRef: () => undefined,
            transform: null,
            transition: undefined,
            isDragging: false,
        }),
    };
});
const RealDualVideoUploader =
    jest.requireActual<typeof import('../DualVideoUploader')>('../DualVideoUploader').default;
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
let root: Root | null;
let host: HTMLDivElement;
function required<T>(value: T | null | undefined): T {
    if (value === undefined || value === null) throw new Error('Missing editor-row fixture value');
    return value;
}
const allTypes = [
    {
        id: 1,

        slug: 'issue',
        name: 'Issue',
        logical_archetype: 'unit',
        media_type: 'document',
        type_config: {},
    },
    {
        id: 2,

        slug: 'session',
        name: 'Session',
        logical_archetype: 'unit',
        media_type: 'video',
        type_config: {},
    },
    {
        id: 3,

        slug: 'video',
        name: 'Video',
        logical_archetype: 'singular',
        media_type: 'video',
        type_config: {},
    },
].map(editorType);
const format = (changes: Partial<FileFormat> = {}): FileFormat => ({
    format: 'pdf',
    source_type: 'file',
    source_value: '',
    language_code: 'en',
    ...changes,
});
const material = (changes: Partial<RelatedMaterial> = {}): RelatedMaterial => ({
    title: '',
    source_type: 'file',
    source_value: '',
    versions: [],
    ...changes,
});
const render = (element: ReactNode) => act(() => root?.render(element));
const list = <T,>(
    initial: T[],
    content: (rows: T[], onChange: (rows: T[]) => void) => ReactNode,
) => {
    let latest = initial;
    let replace: ((rows: T[]) => void) | undefined;
    const Harness = () => {
        const [rows, setRows] = useState(initial);
        latest = rows;
        replace = setRows;
        return content(rows, setRows);
    };
    render(<Harness />);
    return { rows: () => latest, replace: (rows: T[]) => act(() => required(replace)(rows)) };
};
const field = (selector: string, scope: ParentNode = host) =>
    required(scope.querySelector<HTMLInputElement>(selector));
const click = (label: string, scope: ParentNode = host) =>
    act(() =>
        required(
            Array.from(scope.querySelectorAll('button')).find(
                (node) => node.textContent?.trim() === label,
            ),
        ).click(),
    );
const type = (node: HTMLInputElement, value: string) =>
    act(() => {
        required(Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set).call(
            node,
            value,
        );
        node.dispatchEvent(new Event('input', { bubbles: true }));
    });
const completeFile = (index: number, id: number, extra: Partial<SmartUploadResult> = {}) =>
    act(async () => {
        await required(mockFileJobs[index])({
            file_id: id,
            original_filename: `file-${id}.pdf`,
            ...extra,
        });
    });
const beginFiles = () => {
    const nodes = Array.from(host.querySelectorAll('[data-upload]'));
    for (const node of nodes) click('Begin file', node);
    return nodes;
};
const config = readEditorTypeConfiguration({
    allowed_child_types: ['issue', 'session'],
    supports_sub_units: true,
});
const structure = (rows: RelatedMaterial[], onChange: (rows: RelatedMaterial[]) => void) => (
    <StructureBuilder units={rows} onChange={onChange} allTypes={allTypes} config={config} />
);
const drag = (activeId: string, overId: string | null) =>
    act(() =>
        required(mockDragEnd)({
            active: {
                id: activeId,
                data: { current: undefined },
                rect: { current: { initial: null, translated: null } },
            },
            over:
                overId === null
                    ? null
                    : {
                          id: overId,
                          data: { current: undefined },
                          disabled: false,
                          rect: { width: 0, height: 0, top: 0, bottom: 0, left: 0, right: 0 },
                      },
            activatorEvent: new Event('pointerup'),
            collisions: [],
            delta: { x: 0, y: 0 },
        }),
    );
beforeEach(() => {
    Object.assign(mockSettings, {
        is_logged_in: true,
        user_id: 17,
        rest_nonce: 'row-fixture',
        rest_url: 'https://library.example.invalid/wp-json/free-library/v1/',
    });
    window.freeLibrarySettings = { ...mockSettings };
    fetchMock.mockReset().mockResolvedValue({ success: true });
    mockNotify.mockReset();
    mockCoverJobs.length = 0;
    mockFileJobs.length = 0;
    mockVideoJobs.length = 0;
    mockItemSelections.length = 0;
    mockDragEnd = undefined;
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root?.unmount());
    host.remove();
    window.freeLibrarySettings = originalSettings;
});

test('file twins preserve their widget and language edits through reorder and batched completions', async () => {
    const a = format();
    const b = format();
    const view = list([a, b], (formats, onChange) => (
        <FileFormats formats={formats} onChange={onChange} />
    ));
    const nodes = beginFiles();
    const firstInput = field('input', required(nodes[0]));
    firstInput.focus();
    const language = field('[aria-label="Fixture language"]');
    type(language, 'de');
    const edited = required(view.rows()[0]);
    const untouched = required(view.rows()[1]);
    view.replace([untouched, edited]);
    expect(host.querySelectorAll('[data-upload]').item(1)).toBe(nodes[0]);
    firstInput.focus();
    expect(firstInput.ownerDocument.activeElement).toBe(firstInput);
    await act(async () => {
        await required(mockFileJobs[0])({ file_id: 41, original_filename: 'A.pdf' });
        await required(mockFileJobs[1])({ file_id: 42, original_filename: 'B.pdf' });
    });
    expect(view.rows().map((row) => [row.id, row.language_code])).toEqual([
        [42, 'en'],
        [41, 'de'],
    ]);
});

test.each(['removed', 'replaced'] as const)(
    'a %s file target cannot overwrite its sibling or open cover work',
    async (change) => {
        const a = format({ id: 7 });
        const b = format();
        const cover = jest.fn();
        const view = list([a, b], (formats, onChange) => (
            <FileFormats formats={formats} onChange={onChange} onCoverSelect={cover} />
        ));
        beginFiles();
        view.replace(change === 'removed' ? [b] : [format({ id: 7 }), b]);
        await completeFile(0, 41, {
            previews: [{ id: 'cover-41', path: 'cover-41.jpg', url: '/cover-41.jpg' }],
            thumbnail_path: 'cover-41.jpg',
        });
        expect(view.rows().some((row) => row.id === 41)).toBe(false);
        expect(host.querySelector('[data-cover-dialog]')).toBeNull();
        expect(cover).not.toHaveBeenCalled();
    },
);

test('finishing an older preview cleanup cannot clear a newer cover dialog', async () => {
    let finish: ((value: unknown) => void) | undefined;
    const pending = new Promise<unknown>((resolve) => {
        finish = resolve;
    });
    fetchMock.mockImplementation(async (request) => {
        const data = request.data as { selected_id?: unknown } | undefined;
        return data?.selected_id === 'cover-A' ? pending : { success: true };
    });
    const cover = jest.fn();
    list([format(), format()], (formats, onChange) => (
        <FileFormats formats={formats} onChange={onChange} onCoverSelect={cover} />
    ));
    beginFiles();
    await completeFile(0, 41, { previews: [{ id: 'cover-A', path: 'A.jpg', url: '/A.jpg' }] });
    await act(async () =>
        required(host.querySelector<HTMLButtonElement>('[data-preview-id="cover-A"]')).click(),
    );
    expect(host.querySelector('[data-cover-dialog]')).toBeNull();
    await completeFile(1, 42, { previews: [{ id: 'cover-B', path: 'B.jpg', url: '/B.jpg' }] });
    await act(async () => required(finish)({ success: true }));
    expect(host.querySelector('[data-preview-id="cover-B"]')).not.toBeNull();
    expect(cover.mock.calls).toEqual([[{ id: 'cover-A', url: '/A.jpg' }]]);
    await act(async () =>
        required(host.querySelector<HTMLButtonElement>('[data-preview-id="cover-B"]')).click(),
    );
    expect(cover.mock.calls).toEqual([
        [{ id: 'cover-A', url: '/A.jpg' }],
        [{ id: 'cover-B', url: '/B.jpg' }],
    ]);
    expect(fetchMock.mock.calls.map(([request]) => request.data)).toEqual([
        { all_ids: ['cover-A'], selected_id: 'cover-A' },
        { all_ids: ['cover-B'], selected_id: 'cover-B' },
    ]);
});

test.each(['removed', 'source', 'principal', 'endpoint'])(
    'a cover choice after %s drift cannot apply or clean up previews',
    async (change) => {
        const cover = jest.fn();
        const view = list([format()], (formats, onChange) => (
            <FileFormats formats={formats} onChange={onChange} onCoverSelect={cover} />
        ));
        beginFiles();
        await completeFile(0, 41, { previews: [{ id: 'cover-A', path: 'A.jpg', url: '/A.jpg' }] });
        const pending = required(mockCoverJobs.at(-1));
        if (change === 'removed') view.replace([]);
        if (change === 'source') {
            const previous = required(view.rows()[0]);
            view.replace([
                inheritDraftRow(previous, { ...previous, source_value: 'replacement-source' }),
            ]);
        }
        if (change === 'principal') {
            const settings = window.freeLibrarySettings;
            if (!settings) throw new Error('Missing cover fixture session.');
            settings.user_id = 18;
        }
        if (change === 'endpoint') {
            mockSettings.rest_url =
                'https://library.example.invalid/other/wp-json/free-library/v1/';
            window.freeLibrarySettings = { ...mockSettings };
            view.replace([...view.rows()]);
        }
        await act(async () => pending.onSelect('cover-A'));
        expect(cover).not.toHaveBeenCalled();
        expect(fetchMock).not.toHaveBeenCalled();
    },
);

test('a captured old cover callback cannot consume a newer dialog or repeat cleanup', async () => {
    const cover = jest.fn();
    list([format(), format()], (formats, onChange) => (
        <FileFormats formats={formats} onChange={onChange} onCoverSelect={cover} />
    ));
    beginFiles();
    await completeFile(0, 41, { previews: [{ id: 'cover-A', path: 'A.jpg', url: '/A.jpg' }] });
    const old = required(mockCoverJobs.at(-1));
    await completeFile(1, 42, { previews: [{ id: 'cover-B', path: 'B.jpg', url: '/B.jpg' }] });
    await act(async () => old.onSelect('cover-A'));
    expect(cover).not.toHaveBeenCalled();
    expect(fetchMock).not.toHaveBeenCalled();
    expect(host.querySelector('[data-preview-id="cover-B"]')).not.toBeNull();
    const current = required(mockCoverJobs.at(-1));
    await act(async () => {
        current.onSelect('cover-B');
        current.onSelect('cover-B');
    });
    expect(cover).toHaveBeenCalledTimes(1);
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(fetchMock).toHaveBeenCalledWith({
        path: 'uploads/previews',
        method: 'DELETE',
        headers: { 'X-WP-Nonce': 'row-fixture' },
        data: { all_ids: ['cover-B'], selected_id: 'cover-B' },
    });
});

test('a failed cover callback retains previews and reports only finite application feedback', async () => {
    list([format()], (formats, onChange) => (
        <FileFormats
            formats={formats}
            onChange={onChange}
            onCoverSelect={() => {
                throw new Error('private callback detail');
            }}
        />
    ));
    beginFiles();
    await completeFile(0, 41, { previews: [{ id: 'cover-A', path: 'A.jpg', url: '/A.jpg' }] });
    await act(async () => required(mockCoverJobs.at(-1)).onSelect('cover-A'));
    expect(fetchMock).not.toHaveBeenCalled();
    expect(mockNotify).toHaveBeenCalledWith(
        'The cover could not be applied. Check this draft before choosing it again.',
        'error',
    );
});

test('cancelling a current cover choice cleans only its own previews with the captured nonce', async () => {
    const cover = jest.fn();
    list([format()], (formats, onChange) => (
        <FileFormats formats={formats} onChange={onChange} onCoverSelect={cover} />
    ));
    beginFiles();
    await completeFile(0, 41, { previews: [{ id: 'cover-A', path: 'A.jpg', url: '/A.jpg' }] });
    await act(async () => required(mockCoverJobs.at(-1)).onClose());
    expect(cover).not.toHaveBeenCalled();
    expect(fetchMock).toHaveBeenCalledWith({
        path: 'uploads/previews',
        method: 'DELETE',
        headers: { 'X-WP-Nonce': 'row-fixture' },
        data: { all_ids: ['cover-A'], selected_id: 0 },
    });
});

test('preview cleanup failure presents finite feedback without replay or provider details', async () => {
    fetchMock.mockRejectedValue({ message: 'private provider detail' });
    list([format()], (formats, onChange) => <FileFormats formats={formats} onChange={onChange} />);
    beginFiles();
    await completeFile(0, 41, { previews: [{ id: 'cover-A', path: 'A.jpg', url: '/A.jpg' }] });
    const pending = required(mockCoverJobs.at(-1));
    await act(async () => pending.onClose());
    await act(async () => pending.onClose());
    expect(fetchMock).toHaveBeenCalledTimes(1);
    expect(mockNotify).toHaveBeenCalledWith('Preview cleanup could not be confirmed.', 'error');
});

test('related-material completions preserve current title, sibling sources and saved deletion references', async () => {
    const a = material({
        savedVersionIds: [10],
        versions: [format({ id: 10, version_role: 'main' })],
    });
    const b = material();
    const view = list([a, b], (materials, onChange) => (
        <RelatedMaterials materials={materials} onChange={onChange} availableTypes={[]} />
    ));
    beginFiles();
    type(field('input[id*="-title-"]'), 'Edited material');
    await act(async () => {
        await required(mockFileJobs[1])({ file_id: 42, original_filename: 'B.pdf' });
        await required(mockFileJobs[0])({ file_id: 41, original_filename: 'A.pdf' });
    });
    expect(view.rows().map((row) => [row.title, row.file_id])).toEqual([
        ['Edited material', 41],
        ['', 42],
    ]);
    expect(required(view.rows()[0]).delete_versions).toEqual([10]);
    expect(required(view.rows()[0]).versions).toEqual([expect.objectContaining({ id: 41 })]);
});

test('a removed related material refuses its old completion after another row moves into its ordinal', async () => {
    const a = material();
    const b = material({ title: 'Keep' });
    const view = list([a, b], (materials, onChange) => (
        <RelatedMaterials materials={materials} onChange={onChange} availableTypes={[]} />
    ));
    beginFiles();
    view.replace([b]);
    await completeFile(0, 41);
    expect(view.rows()).toEqual([b]);
});

test('real subtitle rows retain language edits, independent twins and correct late targets', async () => {
    const a = { language: 'en' };
    const b = { language: 'en' };
    const view = list([a, b], (subtitles, onSubtitlesChange) => (
        <RealDualVideoUploader
            title="Video"
            subtitles={subtitles}
            onSubtitlesChange={onSubtitlesChange}
            onIdsChange={() => undefined}
        />
    ));
    beginFiles();
    type(field('[aria-label="Fixture language"]'), 'de');
    await act(async () => {
        await required(mockFileJobs[1])({ file_id: 42, original_filename: 'B.vtt' });
        await required(mockFileJobs[0])({ file_id: 41, original_filename: 'A.vtt' });
    });
    expect(view.rows()).toEqual([
        { language: 'de', id: 41, file_name: 'A.vtt' },
        { language: 'en', id: 42, file_name: 'B.vtt' },
    ]);
});

test('transcript removal refuses an old callback while its remaining twin stays unchanged', async () => {
    const a = { language: 'en' };
    const b = { language: 'de' };
    const view = list([a, b], (transcripts, onTranscriptsChange) => (
        <RealDualVideoUploader
            title="Video"
            subtitles={[]}
            onSubtitlesChange={() => undefined}
            transcripts={transcripts}
            onTranscriptsChange={onTranscriptsChange}
            onIdsChange={() => undefined}
        />
    ));
    click('Transcripts');
    beginFiles();
    view.replace([b]);
    await completeFile(0, 41);
    expect(view.rows()).toEqual([b]);
});

test('structure DnD uses current keys, preserves a focused widget and refuses missing hover targets', async () => {
    const a = material({ title: 'A', type_slug: 'issue' });
    const b = material({ title: 'B', type_slug: 'issue' });
    const view = list([a, b], structure);
    const widgets = beginFiles();
    const focused = field('input', required(widgets[0]));
    focused.focus();
    drag(draftRowKey(a), null);
    drag(draftRowKey(a), 'missing');
    expect(view.rows()).toEqual([a, b]);
    drag(draftRowKey(a), draftRowKey(b));
    expect(view.rows()).toEqual([b, a]);
    expect(focused.ownerDocument.activeElement).toBe(focused);
    await completeFile(0, 41);
    expect(required(view.rows()[0]).versions).toEqual([]);
    expect(required(view.rows()[1]).versions).toEqual([expect.objectContaining({ id: 41 })]);
});

test('a removed structure unit cannot receive a deferred document result', async () => {
    const a = material({ title: 'A', type_slug: 'issue' });
    const b = material({ title: 'B', type_slug: 'issue' });
    const view = list([a, b], structure);
    beginFiles();
    view.replace([b]);
    await completeFile(0, 41);
    expect(view.rows()).toEqual([b]);
});

test('nested occurrence completions keep the current unit and sibling occurrence changes', async () => {
    const occurrenceA = material({ title: 'Occurrence A', type_slug: 'occurrence' });
    const occurrenceB = material({ title: 'Occurrence B', type_slug: 'occurrence' });
    const unit = material({
        title: 'Unit',
        type_slug: 'session',
        structure: [occurrenceA, occurrenceB],
    });
    const view = list([unit], structure);
    for (const node of host.querySelectorAll('[data-video]')) click('Begin video', node);
    const first = required(mockVideoJobs[0]);
    const second = required(mockVideoJobs[1]);
    await act(async () => {
        first.onIdsChange({ file_id: 41, file_name: 'A.mp4' });
        second.onIdsChange({ file_id: 42, file_name: 'B.mp4' });
    });
    const current = required(view.rows()[0]);
    expect(current.structure?.map((row) => row.versions?.map((version) => version.id))).toEqual([
        [41],
        [42],
    ]);
    const secondOccurrence = required(current.structure?.[1]);
    view.replace([{ ...current, structure: [secondOccurrence] }]);
    await act(async () => first.onIdsChange({ file_id: 99, file_name: 'Late.mp4' }));
    expect(required(view.rows()[0]).structure).toEqual([secondOccurrence]);
});

test('current canonical versions compose simultaneous caption, transcript, video and dub completions', async () => {
    const caption = format({ id: 10, version_role: 'subtitle', format: 'vtt' });
    const transcript = format({ id: 11, version_role: 'transcript' });
    const dub = format({ version_role: 'dub', format: 'MP4' });
    const view = list([caption, transcript, dub], (fileFormats, setFileFormats) => (
        <ContentStep
            formData={{
                title: 'Video',
                description: '',
                type_term_id: 3,
                language: 'en',
                visibility: 'public',
                is_recommendation: false,
                youtube_id: '',
                youtube_id_edited: false,
            }}
            setFormData={() => undefined}
            thumbnail={undefined}
            setThumbnail={() => undefined}
            fileFormats={fileFormats}
            setFileFormats={setFileFormats}
            structure={[]}
            setStructure={() => undefined}
            auxiliary={[]}
            setAuxiliary={() => undefined}
            types={allTypes}
            relatedTypes={[]}
            enableOccurrences={false}
        />
    ));
    click('Begin video');
    beginFiles();
    const video = required(mockVideoJobs[0]);
    await act(async () => {
        video.onSubtitlesChange([{ language: 'de', id: 21, file_name: 'Caption.vtt' }]);
        required(video.onTranscriptsChange)([
            { language: 'fr', id: 22, file_name: 'Transcript.pdf' },
        ]);
        video.onIdsChange({ youtube_id: 'AbCdEf_1-23', file_id: 23, file_name: 'Original.mp4' });
        await required(mockFileJobs[0])({ file_id: 24, original_filename: 'Dub.mp4' });
    });
    expect(
        view
            .rows()
            .map((row) => row.id)
            .filter((id) => id !== undefined)
            .sort(),
    ).toEqual([21, 22, 23, 24]);
    expect(view.rows().filter((row) => row.source_type === 'youtube')).toHaveLength(1);
    expect(selectEditorTextTracks(view.rows(), 'subtitle')).toEqual([
        expect.objectContaining({ id: 21, language: 'de' }),
    ]);
    expect(selectEditorTextTracks(view.rows(), 'transcript')).toEqual([
        expect.objectContaining({ id: 22, language: 'fr' }),
    ]);
});

test('related-material choices publish the canonical native id and slug together', () => {
    const types = [
        editorType({ id: '7', slug: 'handout' }),
        editorType({ id: '8', slug: 'related-reading' }),
    ];
    const view = list(
        [material({ type_term_id: 7, type_slug: 'handout' })],
        (materials, onChange) => (
            <RelatedMaterials materials={materials} onChange={onChange} availableTypes={types} />
        ),
    );
    const select = required(host.querySelector<HTMLSelectElement>('select[id*="-type-"]'));
    expect(select.value).toBe('7');
    act(() => {
        required(Object.getOwnPropertyDescriptor(HTMLSelectElement.prototype, 'value')?.set).call(
            select,
            '8',
        );
        select.dispatchEvent(new Event('change', { bubbles: true }));
    });
    expect(view.rows()[0]).toMatchObject({ type_term_id: 8, type_slug: 'related-reading' });
    click('Add Auxiliary Material');
    expect(view.rows()[1]).toMatchObject({ type_term_id: 7, type_slug: 'handout' });
});

test('linked-material lookup follows its logical row through reorder and independent edits', () => {
    const a = material({ source_type: 'library_item' });
    const b = material({ source_type: 'library_item' });
    const view = list([a, b], (materials, onChange) => (
        <RelatedMaterials materials={materials} onChange={onChange} availableTypes={allTypes} />
    ));
    const nodes = Array.from(host.querySelectorAll('[data-lookup-target]'));
    act(() => required(nodes[0] as HTMLButtonElement | undefined).click());
    view.replace([b, a]);
    expect(host.querySelectorAll('[data-lookup-target]').item(1)).toBe(nodes[0]);
    act(() => required(mockItemSelections[0])({ id: 41, title: 'Selected source' }));
    expect(view.rows().map((row) => [row.source_value, row.title])).toEqual([
        ['', ''],
        ['41', 'Selected source'],
    ]);
    expect(JSON.stringify(view.rows())).not.toContain('draftKey');
});

test.each(['removed', 'replaced', 'changed-source', 'already-selected'] as const)(
    'a %s linked-material target cannot accept an old selection',
    (change) => {
        const a = material({ source_type: 'library_item' });
        const b = material({ source_type: 'library_item' });
        const view = list([a, b], (materials, onChange) => (
            <RelatedMaterials materials={materials} onChange={onChange} availableTypes={allTypes} />
        ));
        click('Begin item lookup');
        if (change === 'changed-source') {
            const source = required(
                Array.from(host.querySelectorAll('select')).find((node) =>
                    node.querySelector('option[value="url"]'),
                ),
            );
            act(() => {
                source.value = 'url';
                source.dispatchEvent(new Event('change', { bubbles: true }));
            });
        } else if (change === 'already-selected') {
            act(() => required(mockItemSelections[0])({ id: 77, title: 'Existing source' }));
        } else
            view.replace(
                change === 'removed' ? [b] : [material({ source_type: 'library_item' }), b],
            );
        const before = JSON.stringify(view.rows());
        act(() => required(mockItemSelections[0])({ id: 41, title: 'Obsolete source' }));
        expect(JSON.stringify(view.rows())).toBe(before);
    },
);

test('batched nested custom metadata edits compose on the current logical unit', () => {
    const a = material({
        type_slug: 'issue',
        title: 'Unit',
        extra_data: { left: 'old', right: 'old', opaque: { keep: true } },
    });
    const metadataTypes = allTypes.map((resourceType) =>
        resourceType.slug === 'issue'
            ? {
                  ...resourceType,
                  type_config: readEditorTypeConfiguration({
                      custom_fields: [
                          { key: 'left', label: 'First unit value', type: 'text' },
                          { key: 'right', label: 'Second unit value', type: 'textarea' },
                      ],
                  }),
              }
            : resourceType,
    );
    let latest = [a];
    render(
        <StructureBuilder
            units={[a]}
            onChange={(rows) => {
                latest = rows;
            }}
            allTypes={metadataTypes}
            config={config}
        />,
    );
    const input = (label: string) => {
        const node = required(
            Array.from(host.querySelectorAll('label')).find(
                (candidate) => candidate.textContent === label,
            ),
        );
        return required(
            host.querySelector<HTMLInputElement | HTMLTextAreaElement>(`[id="${node.htmlFor}"]`),
        );
    };
    act(() => {
        const left = input('First unit value'),
            right = input('Second unit value');
        required(Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')?.set).call(
            left,
            'new left',
        );
        left.dispatchEvent(new Event('input', { bubbles: true }));
        required(Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype, 'value')?.set).call(
            right,
            'new right',
        );
        right.dispatchEvent(new Event('input', { bubbles: true }));
    });
    expect(latest[0]?.extra_data).toEqual({
        left: 'new left',
        right: 'new right',
        opaque: { keep: true },
    });
});

test('nested mapped fields consume canonical dates without the retired date alias and keep opaque fields', () => {
    const a = {
        ...material({ type_slug: 'issue', title: 'Unit', extra_data: { opaque: { keep: true } } }),
        date: '1983',
        date_display: null,
        date_end: null,
        publisher: 'Publisher',
    };
    const metadataTypes = allTypes.map((resourceType) =>
        resourceType.slug === 'issue'
            ? {
                  ...resourceType,
                  type_config: readEditorTypeConfiguration({
                      fields: {
                          date_display: { label: 'Unit date', type: 'date' },
                          date_end: { label: 'Unit endpoint', type: 'date' },
                          publisher: { label: 'Unit publisher', type: 'text' },
                      },
                  }),
              }
            : resourceType,
    );
    const view = list<RelatedMaterial>([a], (units, onChange) => (
        <StructureBuilder
            units={units}
            onChange={onChange}
            allTypes={metadataTypes}
            config={config}
        />
    ));
    const control = (label: string) => {
        const node = required(
            Array.from(host.querySelectorAll('label')).find(
                (candidate) => candidate.textContent === label,
            ),
        );
        return required(host.querySelector<HTMLInputElement>(`[id="${node.htmlFor}"]`));
    };
    expect(control('Unit date').type).toBe('text');
    expect(control('Unit date').value).toBe('');
    expect(control('Unit endpoint').type).toBe('text');
    type(control('Unit publisher'), 'Edited publisher');
    expect(view.rows()[0]).toMatchObject({
        publisher: 'Edited publisher',
        date_display: null,
        date_end: null,
        extra_data: a.extra_data,
    });
});

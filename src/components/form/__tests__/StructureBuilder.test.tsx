import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import StructureBuilder from '../StructureBuilder';
import { readEditorTypeConfiguration } from '../editorTypeRegistry';
import { editorType } from '../test-fixtures/editorTypeFixtures';

jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => ({ features: {} }) }));
jest.mock('react-router-dom', () => ({
    useParams: () => ({}),
    Link: ({ children, to }: { children: React.ReactNode; to: string }) => (
        <a href={to}>{children}</a>
    ),
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../LanguagePicker', () => ({ __esModule: true, default: () => null }));
jest.mock('../ItemAutocomplete', () => ({ __esModule: true, default: () => null }));
jest.mock('../SmartFileUploader', () => ({
    __esModule: true,
    default: ({ currentFilename }: { currentFilename?: string }) => (
        <output data-document-uploader>{currentFilename}</output>
    ),
}));
jest.mock('../DualVideoUploader', () => ({
    __esModule: true,
    default: ({ title }: { title: string }) => <output data-video-uploader>{title}</output>,
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
let mount: HTMLDivElement;
let root: Root;
beforeEach(() => {
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
});

const occurrenceType = editorType({
    id: 12,
    name: 'Occurrence',
    slug: 'occurrence',
    media_type: 'video',
    logical_archetype: 'unit',
});
const sessionType = editorType({
    id: 9,
    name: 'Session',
    slug: 'session',
    media_type: 'video',
    logical_archetype: 'unit',
});
const customVideoType = editorType({
    id: 13,
    name: 'Recording',
    slug: 'recording',
    media_type: 'video',
    logical_archetype: 'unit',
});

describe('StructureBuilder occurrence and media capabilities', () => {
    it('offers the occurrence child type in occurrence mode without an explicit config', async () => {
        await act(async () =>
            root.render(
                <StructureBuilder
                    units={[]}
                    onChange={() => {}}
                    allTypes={[occurrenceType]}
                    mode="occurrence"
                />,
            ),
        );
        const add = Array.from(mount.querySelectorAll('button')).find((button) =>
            button.textContent?.includes('Add Occurrence'),
        );
        expect(add).toBeDefined();
        expect(mount.textContent).not.toContain('No child types configured');
    });

    it('uses the video uploader for an occurrence unit even when the parent config has no video type', async () => {
        const unit = {
            title: 'Morning session',
            type_slug: 'occurrence',
            source_type: 'file',
            source_value: '',
            versions: [
                {
                    id: 20,
                    format: 'MP4',
                    file_type: 'mp4',
                    source_type: 'local_file',
                    source_value: 'protected.mp4',
                    version_role: 'main',
                    is_primary: 1,
                },
            ],
        };
        await act(async () =>
            root.render(
                <StructureBuilder
                    units={[unit]}
                    onChange={() => {}}
                    allTypes={[occurrenceType]}
                    mode="occurrence"
                />,
            ),
        );
        expect(mount.querySelector('[data-video-uploader]')?.textContent).toBe('Morning session');
        expect(mount.querySelector('[data-document-uploader]')).toBeNull();
    });

    it('uses a custom child type media_type for video capability', async () => {
        const unit = {
            title: 'Recording one',
            type_slug: 'recording',
            source_type: 'file',
            source_value: '',
            versions: [],
        };
        await act(async () =>
            root.render(
                <StructureBuilder
                    units={[unit]}
                    onChange={() => {}}
                    allTypes={[sessionType, customVideoType]}
                    config={readEditorTypeConfiguration({
                        allowed_child_types: ['recording'],
                    })}
                />,
            ),
        );
        expect(mount.querySelector('[data-video-uploader]')?.textContent).toBe('Recording one');
        expect(mount.querySelector('[data-document-uploader]')).toBeNull();
    });

    it('does not offer item reuse inside a unit auxiliary material', async () => {
        const unit = {
            title: 'Session one',
            type_slug: 'session',
            source_type: 'file',
            source_value: '',
            versions: [],
            auxiliary: [
                {
                    title: 'Unit handout',
                    type_slug: 'handout',
                    source_type: 'file',
                    source_value: '',
                    versions: [],
                },
            ],
        };
        const handoutType = editorType({
            id: 10,
            name: 'Handout',
            slug: 'handout',
            media_type: 'document',
            logical_archetype: 'auxiliary',
        });
        const unitType = editorType({
            id: 9,
            name: 'Session',
            slug: 'session',
            media_type: 'video',
            logical_archetype: 'unit',
            type_config: { allowed_auxiliary_types: ['handout'] },
        });
        await act(async () =>
            root.render(
                <StructureBuilder
                    units={[unit]}
                    onChange={() => {}}
                    allTypes={[unitType, handoutType]}
                    config={readEditorTypeConfiguration({})}
                />,
            ),
        );
        const sourceSelect = Array.from(mount.querySelectorAll('select')).find((select) =>
            Array.from(select.options).some((option) => option.value === 'url'),
        );
        expect(sourceSelect).toBeDefined();
        expect(Array.from(sourceSelect!.options).map((option) => option.value)).not.toContain(
            'library_item',
        );
    });

    it('names the unit delete button, occurrence delete button and occurrence title input', async () => {
        const unit = {
            title: 'Session one',
            type_slug: 'session',
            source_type: 'file',
            source_value: '',
            versions: [],
            structure: [
                {
                    title: 'First occurrence',
                    type_slug: 'occurrence',
                    source_type: 'media_library_id',
                    source_value: '',
                    versions: [],
                },
            ],
        };
        await act(async () =>
            root.render(
                <StructureBuilder
                    units={[unit]}
                    onChange={() => {}}
                    allTypes={[sessionType, occurrenceType]}
                    config={readEditorTypeConfiguration({
                        media_type: 'video',
                        supports_sub_units: true,
                    })}
                />,
            ),
        );
        const labels = Array.from(mount.querySelectorAll('button')).map((button) =>
            button.getAttribute('aria-label'),
        );
        expect(labels).toEqual(
            expect.arrayContaining([
                expect.stringMatching(/Remove.*Session one/),
                expect.stringMatching(/Remove.*First occurrence/),
            ]),
        );
        const occurrenceTitle = mount.querySelector<HTMLInputElement>(
            'input[placeholder^="Title (e.g."]',
        );
        expect(occurrenceTitle?.getAttribute('aria-label')).toBeTruthy();
    });
});

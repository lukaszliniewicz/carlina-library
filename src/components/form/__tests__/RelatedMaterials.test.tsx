import { act, useState } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import RelatedMaterials, { type RelatedMaterial } from '../RelatedMaterials';

jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => ({ encryption_enabled_globally: false }),
}));
jest.mock('react-router-dom', () => ({
    Link: ({ children, to }: { children: React.ReactNode; to: string }) => (
        <a href={to}>{children}</a>
    ),
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../LanguagePicker', () => ({ __esModule: true, default: () => null }));
jest.mock('../ItemAutocomplete', () => ({ __esModule: true, default: () => null }));
jest.mock('../SmartFileUploader', () => ({
    __esModule: true,
    default: ({
        currentFilename,
        onUploadComplete,
        onRemove,
    }: {
        currentFilename?: string;
        onUploadComplete: (result: { file_id: number; original_filename: string }) => void;
        onRemove: () => void;
    }) => (
        <>
            <output data-file-uploader>{currentFilename}</output>
            <button onClick={() => onUploadComplete({ file_id: 51, original_filename: 'new.txt' })}>
                Upload file
            </button>
            <button onClick={onRemove}>Clear file</button>
        </>
    ),
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
let mount: HTMLDivElement;
let root: Root;
let snapshot: RelatedMaterial[];
beforeEach(() => {
    mount = document.createElement('div');
    document.body.appendChild(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
});

function Fixture({
    initial,
    defaultLanguage,
}: {
    initial: RelatedMaterial[];
    defaultLanguage?: string | undefined;
}) {
    const [rows, setRows] = useState(initial);
    snapshot = rows;
    return (
        <RelatedMaterials
            materials={rows}
            onChange={setRows}
            availableTypes={[]}
            defaultLanguage={defaultLanguage}
        />
    );
}

const localMaterial = (): RelatedMaterial => ({
    id: 31,
    title: 'Local handout',
    source_type: 'local_file',
    source_value: '',
    file_id: 41,
    file_name: 'handout.txt',
    versions: [
        {
            id: 41,
            format: 'txt',
            file_type: 'txt',
            source_type: 'local_file',
            source_value: '',
            original_filename: 'handout.txt',
            version_role: 'main',
            is_primary: 1,
        },
    ],
    savedVersionIds: [41],
});

describe('RelatedMaterials local_file and accessible controls', () => {
    it('renders the file control and current filename for a local_file main version', async () => {
        await act(async () => root.render(<Fixture initial={[localMaterial()]} />));
        expect(mount.querySelector('[data-file-uploader]')?.textContent).toBe('handout.txt');
        expect(mount.querySelector('input[type="url"]')).toBeNull();
    });

    it('keeps a local_file upload as the same source family and replaces its selected main', async () => {
        await act(async () => root.render(<Fixture initial={[localMaterial()]} />));
        const upload = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'Upload file',
        );
        expect(upload).toBeDefined();
        await act(async () => upload!.click());
        expect(snapshot[0]).toMatchObject({
            source_type: 'file',
            file_id: 51,
            delete_versions: [41],
        });
        expect(
            snapshot[0]?.versions?.find(
                (version) => version.version_role === 'main' && !version.superseded_by,
            ),
        ).toMatchObject({ source_type: 'file', id: 51 });
    });

    it.each([
        [undefined, 'und'],
        ['', 'und'],
        ['fr', 'fr'],
    ])(
        'new auxiliary materials start in the parent language (%s -> %s)',
        async (language, expected) => {
            await act(async () => root.render(<Fixture initial={[]} defaultLanguage={language} />));
            const add = Array.from(mount.querySelectorAll('button')).find((button) =>
                button.textContent?.includes('Add Auxiliary Material'),
            );
            expect(add).toBeDefined();
            await act(async () => add!.click());
            expect(snapshot).toHaveLength(1);
            expect(snapshot[0]?.language).toBe(expected);
        },
    );

    it('names the clear linked-item button after its row', async () => {
        const linked: RelatedMaterial = {
            title: 'Linked target',
            source_type: 'library_item',
            source_value: '12',
        };
        await act(async () => root.render(<Fixture initial={[linked]} />));
        const clear = Array.from(mount.querySelectorAll('button')).find((button) =>
            button.getAttribute('aria-label')?.includes('Linked target'),
        );
        expect(clear).toBeDefined();
    });
});

describe('RelatedMaterials linked files', () => {
    it('shows where a linked file is read from instead of the source choice and uploader', async () => {
        const material = localMaterial();
        material.source_type = 'source_object';
        await act(async () => root.render(<Fixture initial={[material]} />));
        expect(mount.textContent).toContain('The Library reads this file from a source.');
        expect(mount.querySelector('[data-file-uploader]')).toBeNull();
        expect(mount.querySelector('select[id*="-source-"]')).toBeNull();
    });
});

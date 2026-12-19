import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import FileFormats from '../FileFormats';

jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => ({ features: { variant_player: true }, gdrive_enabled: false }),
}));
jest.mock('react-router-dom', () => ({
    Link: ({ to, children }: any) => <a href={to}>{children}</a>,
}));
jest.mock('../SmartFileUploader', () => ({ __esModule: true, default: () => null }));
jest.mock('../LanguagePicker', () => ({ __esModule: true, default: () => null }));
jest.mock('../../modals/CoverSelectionModal', () => ({ __esModule: true, default: () => null }));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT = true;

let root: Root | null = null;
let mount: HTMLDivElement | null = null;

beforeEach(() => {
    jest.clearAllMocks();
    mount = document.createElement('div');
    document.body.appendChild(mount);
});

afterEach(() => {
    if (root) act(() => root!.unmount());
    root = null;
    mount?.remove();
    mount = null;
});

const renderFormats = async (props: any) => {
    root = createRoot(mount!);
    await act(async () => {
        root!.render(<FileFormats formats={[]} onChange={() => undefined} {...props} />);
    });
};

const roleOptions = () => Array.from(mount!.querySelectorAll('select[id*="-media-role-"] option')).map(option => (option as HTMLOptionElement).value);

describe('FileFormats translated-document role', () => {
    test('document authoring offers no new translated-document role', async () => {
        await renderFormats({
            allowTranslatedDocumentRole: false,
            formats: [{ format: 'pdf', source_type: 'url', source_value: 'https://example.test/doc.pdf', version_role: 'main' }],
        });

        expect(roleOptions()).toEqual(['main', 'dub', 'subtitle', 'transcript']);
        expect(mount!.textContent).not.toContain('legacy file');
    });

    test('legacy translated-document rows stay readable with a review label and edition link', async () => {
        const onChange = jest.fn();
        root = createRoot(mount!);
        await act(async () => {
            root!.render(
                <FileFormats
                    formats={[{ id: 41, format: 'pdf', source_type: 'file', source_value: '', version_role: 'translated_document' }]}
                    onChange={onChange}
                    allowTranslatedDocumentRole={false}
                    translationSourceItemId={11}
                />
            );
        });

        expect(mount!.textContent).toContain('Translated document (legacy file)');
        expect(mount!.textContent).toContain('source review');
        // The role is locked: no role select for the legacy row.
        expect(mount!.querySelectorAll('select[id*="-media-role-"]')).toHaveLength(0);
        const link = mount!.querySelector('a[href="/add-item?translation_of=11"]');
        expect(link?.textContent).toContain('Create translated edition');
        expect(onChange).not.toHaveBeenCalled();
    });

    test('video authoring keeps the full derivative menu unchanged', async () => {
        await renderFormats({
            formats: [{ format: 'MP4', source_type: 'file', source_value: '', version_role: 'main' }],
        });

        expect(roleOptions()).toEqual(['main', 'dub', 'subtitle', 'transcript', 'translated_document']);
    });

    test('video dub variants keep their existing menu', async () => {
        await renderFormats({
            videoVariantsOnly: true,
            formats: [{ format: 'MP4', source_type: 'file', source_value: '', version_role: 'dub' }],
        });

        expect(roleOptions()).toEqual(['main', 'dub', 'subtitle', 'transcript', 'translated_document']);
    });
});

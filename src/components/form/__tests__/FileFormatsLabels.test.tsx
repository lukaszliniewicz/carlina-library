import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import FileFormats from '../FileFormats';

jest.mock('@wordpress/i18n', () => {
    const actual = jest.requireActual<typeof import('@wordpress/i18n')>('@wordpress/i18n');
    return {
        ...actual,
        __: (text: string) => `fr[${text}]`,
    };
});
jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => ({ features: { variant_player: true }, gdrive_enabled: false }),
}));
jest.mock('react-router-dom', () => ({
    Link: ({ to, children }: { to: string; children: React.ReactNode }) => (
        <a href={to}>{children}</a>
    ),
}));
jest.mock('../SmartFileUploader', () => ({ __esModule: true, default: () => null }));
jest.mock('../LanguagePicker', () => ({ __esModule: true, default: () => null }));
jest.mock('../../modals/CoverSelectionModal', () => ({ __esModule: true, default: () => null }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let host: HTMLDivElement;
let root: Root;
beforeEach(() => {
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});
const renderFormats = async (format: string, videoVariantsOnly = false) => {
    await act(async () => {
        root.render(
            <FileFormats
                formats={[{ format, source_type: 'file', source_value: '', version_role: 'main' }]}
                onChange={() => undefined}
                videoVariantsOnly={videoVariantsOnly}
            />,
        );
    });
};
const formatOptionLabels = () =>
    Array.from(host.querySelectorAll<HTMLOptionElement>('select[id*="-format-"] option')).map(
        (option) => option.textContent,
    );

test('a stored local file shows the file-upload source instead of the first option', async () => {
    await act(async () => {
        root.render(
            <FileFormats
                formats={[
                    {
                        format: 'pdf',
                        source_type: 'local_file',
                        source_value: '',
                        version_role: 'main',
                    },
                ]}
                onChange={() => undefined}
            />,
        );
    });
    const select = host.querySelector<HTMLSelectElement>('select[id*="-source-type-"]');
    expect(select?.value).toBe('local_file');
    expect(select?.selectedOptions[0]?.textContent).toBe('fr[File upload]');
});

test('common format and video variant labels are translated while proper nouns stay unchanged', async () => {
    await renderFormats('audio');
    expect(formatOptionLabels()).toEqual([
        'PDF',
        'EPUB',
        'MOBI',
        'AZW3',
        'DjVu',
        'fr[Audio]',
        'fr[Video]',
        'fr[Other]',
    ]);
    await act(async () => root.unmount());
    root = createRoot(host);
    await renderFormats('MP4', true);
    expect(formatOptionLabels()).toEqual(['fr[MP4 video]']);
});

test('a linked file shows where it is read from instead of the source choice and uploader', async () => {
    await act(async () => {
        root.render(
            <FileFormats
                formats={[
                    {
                        id: 7,
                        format: 'pdf',
                        source_type: 'source_object',
                        source_value: '00000000-0000-4000-8000-0000000000aa',
                        original_filename: 'book.pdf',
                        version_role: 'main',
                    },
                ]}
                onChange={() => undefined}
            />,
        );
    });
    expect(host.textContent).toContain('book.pdffr[The Library reads this file from a source.]');
    expect(host.textContent).not.toContain('00000000-0000-4000-8000-0000000000aa');
    expect(host.querySelector('select[id*="-source-type-"]')).toBeNull();
    expect(host.querySelector('select[id*="-format-"]')).not.toBeNull();
});

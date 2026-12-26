import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import FileFormats, { type FileFormat } from '../FileFormats';
import type { FileReaderOfferContext } from '../useFileReaderOffer';

const mockSession = { is_logged_in: true, user_id: 8, rest_nonce: 'nonce-8' };
const mockNotify = jest.fn();
const mockCalls: { path: string; data?: unknown }[] = [];
const mockAnswers: { status: number; data: unknown }[] = [];

jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => ({
        ...mockSession,
        rest_url: 'https://library.test/wp-json/fl/v1/',
        library_page_url: 'https://library.test/library/',
        features: { variant_player: false },
    }),
}));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify, confirm: jest.fn(), prompt: jest.fn() }),
}));
jest.mock('../../../utils/libraryRestTransport', () => ({
    libraryRestTransport: async ({ path, data }: { path: string; data?: unknown }) => {
        mockCalls.push({ path, data });
        const answer = mockAnswers.shift() ?? { status: 500, data: null };
        return { ok: answer.status < 400, ...answer, headers: { get: () => null } };
    },
}));
jest.mock('../SmartFileUploader', () => ({ __esModule: true, default: () => null }));
jest.mock('../LanguagePicker', () => ({ __esModule: true, default: () => null }));
jest.mock('../../modals/CoverSelectionModal', () => ({ __esModule: true, default: () => null }));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const record = {
    kind: 'text',
    source_format: 'pdf',
    source_version_id: 12,
    made_with: { tool: 'Some Program', version: '1.2', model: '', voice: '' },
    brought: { at: '2026-12-26T10:00:00Z', by: { id: 3, name: 'Alex' }, through: 'person' },
    published: null,
};
const published = {
    ...record,
    published: { at: '2026-12-27T10:00:00Z', by: { id: 3, name: 'Alex' }, through: 'agent' },
};
const scan: FileFormat = {
    id: 12,
    format: 'pdf',
    source_type: 'file',
    source_value: '',
    original_filename: 'scan.pdf',
    readiness_status: 'ready',
    is_primary: 1,
};
const waiting: FileFormat = {
    id: 34,
    format: 'epub',
    source_type: 'file',
    source_value: '',
    readiness_status: 'waiting',
    is_primary: 0,
    edition: record,
};

let root: Root;
let host: HTMLDivElement;
const onPublished = jest.fn();
const render = (formats: FileFormat[], revision: number | null = 7) =>
    act(async () => {
        const context: FileReaderOfferContext = {
            itemId: 955,
            revision,
            savedVersionIds: [12, 34],
            onCommitted: jest.fn(),
            onPublished,
        };
        root.render(
            <FileFormats formats={formats} onChange={() => undefined} readerOffer={context} />,
        );
    });
const button = (text: string) =>
    [...host.querySelectorAll('button')].find((each) => each.textContent?.trim() === text);
const press = (element: HTMLElement | undefined | null) =>
    act(async () => {
        if (!element) throw new Error('Missing control.');
        element.click();
        await new Promise((resolve) => setTimeout(resolve));
    });

beforeEach(() => {
    jest.clearAllMocks();
    mockCalls.length = 0;
    mockAnswers.length = 0;
    window.freeLibrarySettings = { ...mockSession } as typeof window.freeLibrarySettings;
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

test('says that readers do not see a waiting e-book, what it is, and opens it', async () => {
    await render([scan, waiting]);
    expect(host.textContent).toContain('Readers do not see this file yet');
    expect(host.textContent).toContain('E-book made from the PDF “scan.pdf”');
    expect(host.textContent).toContain('Added by Alex on');
    expect(host.querySelector('a')?.href).toBe('https://library.test/library/reader/34');
    expect(button('Withdraw from readers')).toBeUndefined();
});

test('publishes, asking for the rights only when the item has none', async () => {
    mockAnswers.push(
        { status: 409, data: { code: 'edition_rights_missing', message: 'No rights.' } },
        {
            status: 200,
            data: {
                edition: {
                    ...published,
                    version_id: 34,
                    item_id: 955,
                    state: 'published',
                    file: { name: 'book.epub', format: 'epub', language_code: '', label: '' },
                    source: { version_id: 12, name: 'scan.pdf', there: true },
                },
                changed: true,
                content_revision: 8,
            },
        },
    );
    await render([scan, waiting]);
    await press(button('Publish'));
    expect(mockNotify).not.toHaveBeenCalled();
    expect(onPublished).not.toHaveBeenCalled();
    await press(host.querySelector<HTMLInputElement>('input[type="radio"]'));
    await press(button('Publish'));
    expect(mockCalls).toEqual([
        { path: 'items/955/editions/34/publish', data: {} },
        {
            path: 'items/955/editions/34/publish',
            data: { rights: { basis: 'public_domain', from: '', date: '', note: '' } },
        },
    ]);
    expect(onPublished).toHaveBeenCalledWith(
        expect.objectContaining({ versionId: 34, previousRevision: 7, revision: 8 }),
    );
});

test('gives the keyboard back to the button when the question is cancelled', async () => {
    mockAnswers.push({ status: 409, data: { code: 'edition_rights_missing', message: '' } });
    await render([scan, waiting]);
    await press(button('Publish'));
    await press(button('Cancel'));
    expect(host.ownerDocument.activeElement).toBe(button('Publish'));
    expect(mockCalls).toHaveLength(1);
});

test('shows any other refusal, and offers nothing while the item is in conflict', async () => {
    mockAnswers.push({ status: 409, data: { code: 'other', message: 'The file is gone.' } });
    await render([scan, waiting]);
    await press(button('Publish'));
    expect(mockNotify).toHaveBeenCalledWith('The file is gone.', 'error');
    await render([scan, waiting], null);
    expect(button('Publish')?.disabled).toBe(true);
});

test('tells of a published one who published it', async () => {
    await render([scan, { ...waiting, readiness_status: 'ready', edition: published }]);
    expect(host.textContent).not.toContain('Readers do not see this file yet');
    expect(host.textContent).toContain('Published by an agent for Alex on');
    expect(button('Publish')).toBeUndefined();
    expect(button('Withdraw from readers')).toBeDefined();
});

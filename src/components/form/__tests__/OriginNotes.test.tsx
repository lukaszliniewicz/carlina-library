import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import FileFormats, { type FileFormat } from '../FileFormats';
import { DetailsOriginNote, FileOriginNote } from '../OriginNotes';
import { readEditorVersions } from '../editorMediaResponse';
import { editorVersionPayload } from '../editorSavePayload';
import { readOrigin } from '../origins';
import { nativeEditorVersion } from '../test-fixtures/editorItemFixtures';

const mockSettings = { is_logged_in: true, user_id: 8, rest_nonce: 'nonce-8', rest_url: '/v1/' };
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: jest.fn() }),
}));
jest.mock('react-router-dom', () => ({ Link: () => null }));
jest.mock('../LanguagePicker', () => ({ __esModule: true, default: () => null }));
jest.mock('../../modals/CoverSelectionModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../SmartFileUploader', () => ({
    __esModule: true,
    default: ({ onUploadComplete }: { onUploadComplete: (file: object) => void }) => (
        <button onClick={() => onUploadComplete({ file_id: 9, original_filename: 'other.pdf' })}>
            another file
        </button>
    ),
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const uploaded = {
    route: 'upload',
    place: '',
    name: 'scan 12 (final).pdf',
    by: { id: 3, name: 'Ada' },
    at: '2026-12-25T12:00:00Z',
    found_later: false,
    size: 2_500_000,
    content_hash: `sha256:${'ab'.repeat(32)}`,
};

let root: Root;
let mount: HTMLDivElement;
beforeEach(() => {
    mount = document.createElement('div');
    root = createRoot(mount);
});
afterEach(() => act(() => root.unmount()));
const facts = () =>
    Object.fromEntries(
        [...mount.querySelectorAll('dt')].map((name) => [
            name.textContent,
            name.nextElementSibling?.textContent,
        ]),
    );
const sentence = () => mount.querySelector('details p')?.textContent;

describe('where a file came from', () => {
    test('says who brought it, under which name, and what was in it', () => {
        act(() => root.render(<FileOriginNote origin={readOrigin(uploaded)} />));
        expect(sentence()).toBe('Uploaded by Ada on December 25, 2026.');
        expect(facts()).toEqual({
            'Name it came with': 'scan 12 (final).pdf',
            Size: '2.5 MB',
            'Fingerprint (SHA-256)': 'ab'.repeat(32),
        });
    });

    test('does not claim to know who brought a file that was found later', () => {
        const found = {
            ...uploaded,
            route: '',
            by: null,
            found_later: true,
            drive: { created: '2024-03-02T08:00:00.000Z' },
        };
        act(() => root.render(<FileOriginNote origin={readOrigin(found)} />));
        expect(sentence()).toBe(
            'Nothing was noted when this file arrived. What follows was found on December 25, 2026.',
        );
        expect(facts()).toMatchObject({
            'Name at the upload to Google Drive': 'scan 12 (final).pdf',
            'Uploaded to Google Drive': 'March 2, 2024',
        });
    });

    test('leaves the person out when the account is gone', () => {
        const source = { ...uploaded, route: 'source', place: 'Books', by: { id: 3, name: '' } };
        act(() => root.render(<FileOriginNote origin={readOrigin(source)} />));
        expect(sentence()).toBe('Taken from the source “Books” on December 25, 2026.');
    });

    test.each([
        ['another address', 'input[id*="-source-value-"]', 'https://library.test/other.pdf'],
        ['another kind of place', 'select[id*="-source-type-"]', 'media_library_id'],
    ])('goes with %s', (_, field, value) => {
        let rows: FileFormat[] = readEditorVersions([
            nativeEditorVersion({
                id: 7,
                source_type: 'url',
                source_value: 'https://library.test/one.pdf',
                origin: uploaded,
            }),
        ]);
        const render = () =>
            root.render(
                <FileFormats
                    formats={rows}
                    onChange={(next) => {
                        rows = next;
                        render();
                    }}
                />,
            );
        act(render);
        expect(facts()).toHaveProperty('Name it came with');
        const control = mount.querySelector<HTMLInputElement | HTMLSelectElement>(field);
        if (!control) throw new Error('Missing control.');
        act(() => {
            Object.getOwnPropertyDescriptor(Object.getPrototypeOf(control), 'value')?.set?.call(
                control,
                value,
            );
            control.dispatchEvent(
                new Event(control instanceof HTMLSelectElement ? 'change' : 'input', {
                    bubbles: true,
                }),
            );
        });
        expect(facts()).toEqual({});
    });

    test('goes when another file takes the place of the old one, and is never saved', () => {
        const versions = readEditorVersions([nativeEditorVersion({ id: 7, origin: uploaded })]);
        expect(JSON.stringify(versions.map(editorVersionPayload))).not.toContain('scan 12');
        let rows: FileFormat[] = versions;
        const render = () =>
            root.render(
                <FileFormats
                    formats={rows}
                    onChange={(next) => {
                        rows = next;
                        render();
                    }}
                />,
            );
        act(render);
        expect(facts()).toHaveProperty('Name it came with');
        const replace = [...mount.querySelectorAll('button')].find(
            (button) => button.textContent === 'another file',
        );
        act(() => replace?.click());
        expect(rows[0]?.id).toBe(9);
        expect(mount.querySelector('details')).toBeNull();
    });
});

test('groups the details of an item by the place they were read from', () => {
    const origin = readOrigin({
        ...uploaded,
        route: 'source',
        place: 'Books',
        name: '',
        fields: {
            title: 'opf',
            authors: 'opf',
            published: 'lookup',
            tags: 'entered',
            language: 'agent',
        },
        lookups: [{ provider: 'Open Library', at: '2026-12-24T12:00:00Z' }],
    });
    act(() => root.render(<DetailsOriginNote origin={origin} />));
    expect(sentence()).toBe('Taken from the source “Books” by Ada on December 25, 2026.');
    expect(facts()).toEqual({
        'The description beside the file (OPF)': 'title and authors',
        'A library catalogue on the web': 'year (Open Library, December 24, 2026)',
        'Entered by hand': 'tags',
        'An agent, from the first pages': 'language',
    });
});

test('names the list that an item came from', () => {
    const list = { ...uploaded, route: 'list', name: 'books.csv', fields: { title: 'catalogue' } };
    act(() => root.render(<DetailsOriginNote origin={readOrigin(list)} />));
    expect(sentence()).toBe('Taken from the list “books.csv” by Ada on December 25, 2026.');
    expect(facts()).toEqual({ 'The list': 'title' });
});

test.each([null, undefined, 'x', {}, { at: 5 }])('takes %p for no record', (value) => {
    expect(readOrigin(value)).toBeNull();
});

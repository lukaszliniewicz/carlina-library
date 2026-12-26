import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, jest, test } from '@jest/globals';
import TranslationBibliographyPanel from '../TranslationBibliographyPanel';
import { libraryReadRequest } from '../../../utils/libraryReadRequest';
import { libraryRestTransport } from '../../../utils/libraryRestTransport';
import { emptyProvenance, emptyRelation } from '../../../translation/resourceTranslation';
import { noRights } from '../../../editions/rights';
import type { BibliographyRead } from '../../../translation/bibliographyRecords';
import { commentSettingsFixture } from '../../comments/commentTestFixture';

const mockSettings = commentSettingsFixture({
    is_logged_in: true,
    user_id: 7,
    rest_nonce: 'owner-nonce',
    rest_url: '/synthetic-rest/',
});
const mockNotify = jest.fn();
const mockNavigate = jest.fn();
const mockSelections = new Map<string, (item: { id: number; title: string }) => void>();
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify }),
}));
jest.mock('../../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../../utils/libraryReadRequest')>(
        '../../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
}));
jest.mock('../../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
jest.mock('react-router-dom', () => ({
    Link: ({ to, children }: { to: string; children: React.ReactNode }) => (
        <a href={to}>{children}</a>
    ),
    useNavigate: () => mockNavigate,
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../../form/ItemAutocomplete', () => {
    const { useId, useState } = jest.requireActual<typeof import('react')>('react');
    return {
        __esModule: true,
        default: function MockItemAutocomplete({
            onSelect,
        }: {
            onSelect: (item: { id: number; title: string }) => void;
        }) {
            const id = useId();
            const [query, setQuery] = useState('');
            mockSelections.set(id, onSelect);
            return (
                <div>
                    <input
                        aria-label="Source search query"
                        value={query}
                        onChange={(event) => setQuery(event.target.value)}
                    />
                    <button
                        type="button"
                        data-picker-id={id}
                        onClick={() => onSelect({ id: 77, title: 'Source work' })}
                    >
                        Pick source
                    </button>
                </div>
            );
        },
    };
});
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const readMock = jest.mocked(libraryReadRequest);
const patchMock = jest.mocked(libraryRestTransport);
const snapshot = (overrides: Partial<BibliographyRead> = {}): BibliographyRead => ({
    item_id: 11,
    expected_revision: 5,
    language_codes: [],
    relations: [],
    provenance: emptyProvenance(),
    rights: noRights(),
    ...overrides,
});
const versions = (itemId = 77) => ({
    item_id: itemId,
    metadata_only: false,
    versions: [{ id: 5, file_type: 'pdf', label: 'Scan', language_codes: ['de'] }],
});
const response = (data: unknown, status = 200) => ({
    ok: status >= 200 && status < 300,
    status,
    data,
    headers: { get: () => null },
});
let root: Root;
let host: HTMLDivElement;
let props: React.ComponentProps<typeof TranslationBibliographyPanel>;
function required<T>(value: T | null | undefined): T {
    if (value === null || value === undefined)
        throw new Error('Missing bibliography fixture value.');
    return value;
}
function deferred<T>() {
    let finish: ((value: T) => void) | undefined;
    const promise = new Promise<T>((resolve) => {
        finish = resolve;
    });
    return { promise, resolve: (value: T) => required(finish)(value) };
}
const button = (text: string, index = 0) =>
    required(
        Array.from(host.querySelectorAll('button')).filter(
            (candidate) => candidate.textContent === text,
        )[index],
    );
const click = async (text: string, index = 0) => {
    await act(async () => button(text, index).click());
};
const render = async (changes: Partial<typeof props> = {}) => {
    props = { ...props, ...changes };
    await act(async () => root.render(<TranslationBibliographyPanel {...props} />));
    const disclosure = host.querySelector<HTMLButtonElement>('button[aria-expanded="false"]');
    if (disclosure) await act(async () => disclosure.click());
};
const editText = async (element: HTMLInputElement | HTMLTextAreaElement, value: string) => {
    const prototype =
        element instanceof HTMLInputElement
            ? HTMLInputElement.prototype
            : HTMLTextAreaElement.prototype;
    const setter = required(Object.getOwnPropertyDescriptor(prototype, 'value')?.set);
    await act(async () => {
        setter.call(element, value);
        element.dispatchEvent(new Event('input', { bubbles: true }));
    });
};
const citation = (index = 0) =>
    required(host.querySelectorAll<HTMLTextAreaElement>('textarea[id*="-citation-"]')[index]);
const sourceSelect = (index = 0) =>
    required(host.querySelectorAll<HTMLSelectElement>('select[id*="-version-"]')[index]);
const focusSource = async (index = 0) => {
    const select = sourceSelect(index);
    const details = select.closest('details');
    if (details) details.open = true;
    await act(async () => select.focus());
    return select;
};
beforeEach(() => {
    jest.clearAllMocks();
    mockSelections.clear();
    Object.assign(mockSettings, {
        user_id: 7,
        is_logged_in: true,
        rest_nonce: 'owner-nonce',
        rest_url: '/synthetic-rest/',
    });
    Object.assign(window, { freeLibrarySettings: mockSettings });
    props = { itemId: 11, mediaType: 'document' };
    readMock.mockReset();
    patchMock.mockReset();
    readMock.mockImplementation(async ({ path }) => {
        if (path === 'languages')
            return {
                languages: [
                    { language_code: 'en', native_name: 'English', english_name: 'English' },
                ],
            };
        const pathname = path.split('?')[0] ?? path;
        if (pathname.endsWith('/document-resource'))
            return versions(Number(pathname.split('/')[1]));
        if (pathname.endsWith('/bibliography'))
            return snapshot({ item_id: Number(pathname.split('/')[1]) });
        throw new Error(`Unexpected fixture path ${path}`);
    });
    patchMock.mockResolvedValue(response(snapshot({ expected_revision: 6 })));
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

describe('bibliography editor current reads', () => {
    test.each([{ logicalArchetype: 'container' }, { mediaType: 'video' }])(
        'keeps non-editor branches passive: %p',
        async (changes) => {
            await render(changes);
            expect(readMock).not.toHaveBeenCalled();
            expect(patchMock).not.toHaveBeenCalled();
        },
    );
    test('creation explains the source without loading an existing item', async () => {
        props = { mediaType: 'document', translationOfId: '42' };
        await render();
        expect(host.textContent).toContain('#42');
        expect(host.textContent).toContain('Upload its own files');
        expect(readMock).not.toHaveBeenCalled();
    });
    test('requires both current metadata reads and retries initial failure without a write', async () => {
        readMock.mockRejectedValueOnce(new Error('Synthetic read failure.'));
        await render();
        expect(host.querySelector('[role="alert"]')?.textContent).toContain('Could not load');
        expect(host.querySelector('fieldset[hidden]')).not.toBeNull();
        await click('Try again');
        expect(host.querySelector('[role="alert"]')).toBeNull();
        expect(readMock.mock.calls.map(([options]) => options.path)).toEqual([
            'items/11/bibliography?context=edit',
            'languages',
            'items/11/bibliography?context=edit',
            'languages',
        ]);
        expect(
            readMock.mock.calls.every(
                ([options]) =>
                    options.restUrl === '/synthetic-rest/' &&
                    options.headers['X-WP-Nonce'] === 'owner-nonce' &&
                    options.signal instanceof AbortSignal,
            ),
        ).toBe(true);
        expect(patchMock).not.toHaveBeenCalled();
    });
    test('a late old item read and a return to that item cannot replace the current draft', async () => {
        const old = deferred<unknown>();
        readMock.mockReturnValueOnce(old.promise);
        await render();
        const oldRequest = required(readMock.mock.calls[0])[0];
        await render({ itemId: 12 });
        await click('Add related work');
        await editText(citation(), 'Second draft');
        await render({ itemId: 11 });
        await click('Add related work');
        await editText(citation(), 'Current draft');
        await act(async () =>
            old.resolve(
                snapshot({ relations: [{ ...emptyRelation(), source_citation: 'Old response' }] }),
            ),
        );
        expect(citation().value).toBe('Current draft');
        expect(oldRequest.signal.aborted).toBe(true);
        expect(mockNotify).not.toHaveBeenCalled();
    });
    test('rejects a wrong-identity or malformed initial postimage rather than editing defaults', async () => {
        readMock.mockResolvedValueOnce(snapshot({ item_id: 12 }));
        await render();
        expect(host.querySelector('[role="alert"]')?.textContent).toContain('Could not load');
        expect(host.querySelector('fieldset[hidden]')).not.toBeNull();
        expect(patchMock).not.toHaveBeenCalled();
    });
    test('unknown sources require a citation and client row identities never reach PATCH', async () => {
        await render();
        await click('Add related work');
        await click('Save languages & relationships');
        expect(mockNotify).toHaveBeenCalledWith(
            expect.stringContaining('explicit source citation'),
            'error',
        );
        expect(patchMock).not.toHaveBeenCalled();
        await editText(citation(), 'Estate papers');
        await click('Save languages & relationships');
        const input = required(patchMock.mock.calls[0])[0];
        expect(input).toMatchObject({
            path: 'items/11/bibliography?context=edit',
            method: 'PATCH',
            restUrl: '/synthetic-rest/',
            headers: { 'X-WP-Nonce': 'owner-nonce' },
            data: {
                expected_revision: 5,
                relations: [{ ...emptyRelation(), source_citation: 'Estate papers' }],
            },
        });
        const payload = input.data;
        if (!payload || typeof payload !== 'object' || Array.isArray(payload))
            throw new Error('Missing PATCH body.');
        expect(Object.keys(payload)).toEqual([
            'expected_revision',
            'language_codes',
            'relations',
            'provenance',
        ]);
        expect(JSON.stringify(input.data)).not.toContain('draftKey');
    });
    test('row removal preserves the remaining search and rejects a retired row callback', async () => {
        await render();
        await click('Add related work');
        await click('Add another related work');
        const first = button('Pick source');
        const retired = required(mockSelections.get(required(first.dataset.pickerId)));
        const queries = host.querySelectorAll<HTMLInputElement>(
            'input[aria-label="Source search query"]',
        );
        await editText(required(queries[1]), 'Keep this search');
        await click('Remove related work', 0);
        await act(async () => retired({ id: 88, title: 'Retired result' }));
        expect(
            host.querySelector<HTMLInputElement>('input[aria-label="Source search query"]')?.value,
        ).toBe('Keep this search');
        expect(host.querySelectorAll('select[id*="-version-"]')).toHaveLength(0);
        expect(host.querySelectorAll('textarea[id*="-citation-"]')).toHaveLength(1);
    });
});

describe('the rights of the work', () => {
    const reason = (text: string) =>
        required(
            [...host.querySelectorAll('label')]
                .find((label) => label.textContent === text)
                ?.querySelector<HTMLInputElement>('input[type="radio"]'),
        );
    test('are sent when they were changed, and a permission names who gave it', async () => {
        await render();
        expect(reason('Not stated').checked).toBe(true);
        await act(async () => reason('We have permission').click());
        await click('Save languages & relationships');
        expect(patchMock).not.toHaveBeenCalled();
        await editText(
            required(host.querySelector<HTMLInputElement>('input[id$="-from"]')),
            'The estate',
        );
        const rights = {
            basis: 'permission' as const,
            from: 'The estate',
            date: '',
            note: '',
        };
        patchMock.mockResolvedValueOnce(response(snapshot({ expected_revision: 6, rights })));
        await click('Save languages & relationships');
        expect(patchMock.mock.calls[0]?.[0].data).toMatchObject({ rights });

        // Saved once, they do not go along with the next change of something else.
        patchMock.mockResolvedValueOnce(response(snapshot({ expected_revision: 7, rights })));
        await click('Save languages & relationships');
        expect(patchMock.mock.calls[1]?.[0].data).not.toHaveProperty('rights');
    });
});

describe('source-version discovery', () => {
    test('is lazy, admits current fields and preserves selected native identity', async () => {
        await render();
        await click('Add related work');
        await click('Pick source');
        expect(
            readMock.mock.calls.some(([options]) => options.path.endsWith('/document-resource')),
        ).toBe(false);
        const select = await focusSource();
        expect(Array.from(select.options).map((option) => option.textContent)).toEqual([
            'No pinned version',
            '#5 · Scan · de',
        ]);
        await act(async () => {
            select.value = '5';
            select.dispatchEvent(new Event('change', { bubbles: true }));
        });
        patchMock.mockResolvedValueOnce(
            response(
                snapshot({
                    expected_revision: 6,
                    relations: [{ ...emptyRelation(), source_item_id: 77, source_version_id: 5 }],
                }),
            ),
        );
        await click('Save languages & relationships');
        expect(patchMock).toHaveBeenCalledWith(
            expect.objectContaining({
                data: expect.objectContaining({
                    relations: [
                        expect.objectContaining({ source_item_id: 77, source_version_id: 5 }),
                    ],
                }),
            }),
        );
        expect(sourceSelect().value).toBe('5');
        expect(Array.from(sourceSelect().options).map((option) => option.textContent)).toEqual([
            'No pinned version',
            '#5 · Scan · de',
        ]);
        expect(
            readMock.mock.calls.filter(([options]) => options.path.endsWith('/document-resource')),
        ).toHaveLength(1);
    });

    test('distinguishes unavailable discovery from empty and retries without changing a stored pin', async () => {
        readMock.mockResolvedValueOnce(
            snapshot({
                relations: [{ ...emptyRelation(), source_item_id: 77, source_version_id: 9 }],
            }),
        );
        await render();
        readMock.mockRejectedValueOnce(new Error('Unavailable source.'));
        let select = await focusSource();
        expect(host.querySelector('[role="alert"]')?.textContent).toContain(
            'Could not load source files',
        );
        expect(host.textContent).not.toContain('No pinnable files');
        expect(select.value).toBe('9');
        await click('Try again');
        select = sourceSelect();
        expect(host.querySelector('[role="alert"]')).toBeNull();
        expect(select.value).toBe('9');
        expect(Array.from(select.options).map((option) => option.value)).toEqual(['0', '9', '5']);
        expect(patchMock).not.toHaveBeenCalled();
    });
    test('clean metadata-only discovery keeps an existing pin until an explicit change', async () => {
        readMock.mockResolvedValueOnce(
            snapshot({
                relations: [{ ...emptyRelation(), source_item_id: 77, source_version_id: 9 }],
            }),
        );
        await render();
        readMock.mockResolvedValueOnce({ item_id: 77, metadata_only: true, versions: [] });
        const select = await focusSource();
        expect(select.value).toBe('9');
        expect(host.textContent).toContain('No pinnable files');
        expect(host.querySelector('[role="alert"]')).toBeNull();
        expect(patchMock).not.toHaveBeenCalled();
    });
    test('source replacement expires a pending version list even when cancellation is ignored', async () => {
        await render();
        await click('Add related work');
        await click('Pick source');
        const old = deferred<unknown>();
        readMock.mockReturnValueOnce(old.promise);
        await focusSource();
        const request = required(
            readMock.mock.calls.find(([options]) => options.path.endsWith('/document-resource')),
        )[0];
        await click('Change');
        await click('Pick source');
        const select = await focusSource();
        await act(async () =>
            old.resolve({
                ...versions(),
                versions: [{ id: 99, file_type: 'pdf', label: 'Retired file', language_codes: [] }],
            }),
        );
        expect(request.signal.aborted).toBe(true);
        expect(Array.from(select.options).map((option) => option.value)).toEqual(['0', '5']);
        expect(host.textContent).not.toContain('Retired file');
    });
    test('wrong descriptor identity is an error and cannot populate another source', async () => {
        await render();
        await click('Add related work');
        await click('Pick source');
        readMock.mockResolvedValueOnce(versions(88));
        await focusSource();
        expect(host.querySelector('[role="alert"]')?.textContent).toContain(
            'Could not load source files',
        );
        expect(Array.from(sourceSelect().options).map((option) => option.value)).toEqual(['0']);
    });
});

describe('bibliography save ownership and recovery', () => {
    test('reports only an exact next revision and the canonical stored values', async () => {
        const onSaved = jest.fn();
        const provenance = { ...emptyProvenance(), prepared_by: 'A. Editor' };
        patchMock.mockResolvedValue(
            response(snapshot({ expected_revision: 6, provenance, language_codes: ['fr'] })),
        );
        await render({ onSaved });
        await click('Save languages & relationships');
        expect(onSaved).toHaveBeenCalledWith({
            previousRevision: 5,
            expectedRevision: 6,
            provenance,
            languageCodes: ['fr'],
        });
        expect(mockNotify).toHaveBeenCalledWith('Languages and relationships saved.', 'success');
    });
    test('allows only one pending mutation and keeps controls inert until it completes', async () => {
        const pending = deferred<Awaited<ReturnType<typeof libraryRestTransport>>>();
        patchMock.mockReturnValue(pending.promise);
        await render();
        const save = button('Save languages & relationships');
        await act(async () => {
            save.click();
            save.click();
        });
        expect(patchMock).toHaveBeenCalledTimes(1);
        expect(save.disabled).toBe(true);
        await act(async () => pending.resolve(response(snapshot({ expected_revision: 6 }))));
        expect(save.disabled).toBe(false);
    });
    test('conflict refresh preserves edits, fetches a fresh revision and never resubmits automatically', async () => {
        await render();
        await click('Add related work');
        await editText(citation(), 'Keep this citation');
        patchMock.mockResolvedValueOnce(
            response({ code: 'bibliography_revision_conflict', data: { status: 409 } }, 409),
        );
        readMock.mockResolvedValueOnce(snapshot({ expected_revision: 6 }));
        await click('Save languages & relationships');
        expect(citation().value).toBe('Keep this citation');
        expect(patchMock).toHaveBeenCalledTimes(1);
        expect(readMock).toHaveBeenCalledWith(
            expect.objectContaining({ path: 'items/11/bibliography?context=edit' }),
        );
        expect(mockNotify).toHaveBeenCalledWith(
            expect.stringContaining('revision was refreshed'),
            'error',
        );
        patchMock.mockResolvedValueOnce(response(snapshot({ expected_revision: 7 })));
        await click('Save languages & relationships');
        expect(required(patchMock.mock.calls[1])[0].data).toMatchObject({ expected_revision: 6 });
    });
    test.each([
        [400, 'bibliography_source_not_found', 'A selected source item does not exist.'],
        [403, 'bibliography_source_forbidden', 'A selected source item is not available to you.'],
        [
            409,
            'bibliography_source_cycle',
            'The selected source would create a circular bibliographic assertion.',
        ],
        [409, 'bibliography_source_self', 'An item cannot be a bibliographic source of itself.'],
        [
            400,
            'bibliography_source_version_mismatch',
            'A pinned source version does not belong to its source item.',
        ],
    ])(
        'a definite %s %s refusal keeps the draft editable and reports the server message',
        async (status, code, message) => {
            await render();
            await click('Add related work');
            await editText(citation(), 'Keep this draft');
            patchMock.mockResolvedValueOnce(response({ code, message, data: { status } }, status));
            await click('Save languages & relationships');
            expect(mockNotify).toHaveBeenLastCalledWith(message, 'error');
            expect(host.textContent).not.toContain('save could not be confirmed');
            expect(host.querySelector('fieldset[disabled]')).toBeNull();
            expect(citation().value).toBe('Keep this draft');
            expect(button('Save languages & relationships').disabled).toBe(false);
            patchMock.mockResolvedValueOnce(response(snapshot({ expected_revision: 6 })));
            await click('Save languages & relationships');
            expect(patchMock).toHaveBeenCalledTimes(2);
        },
    );
    test('a malformed 4xx refusal without matching status remains uncertain', async () => {
        await render();
        await click('Add related work');
        await editText(citation(), 'Keep this draft');
        patchMock.mockResolvedValueOnce(
            response({ code: 'bibliography_source_not_found', message: 'Refused.' }, 400),
        );
        await click('Save languages & relationships');
        expect(host.textContent).toContain('save could not be confirmed');
        expect(host.querySelector('fieldset[disabled]')).not.toBeNull();
    });
    test.each([
        'malformed',
        'wrong-item',
        'newer-revision',
        'unchanged-revision',
        'failed-response',
        'network',
    ])('requires reopening after an uncertain %s completion', async (mode) => {
        const onSaved = jest.fn();
        await render({ onSaved });
        await click('Add related work');
        await editText(citation(), 'Keep this draft');
        if (mode === 'network') patchMock.mockRejectedValueOnce(new Error('Lost response.'));
        else
            patchMock.mockResolvedValueOnce(
                mode === 'failed-response'
                    ? response({ code: 'bibliography_read_failed', data: { status: 500 } }, 500)
                    : response(
                          mode === 'malformed'
                              ? {}
                              : snapshot({
                                    item_id: mode === 'wrong-item' ? 12 : 11,
                                    expected_revision:
                                        mode === 'newer-revision'
                                            ? 7
                                            : mode === 'unchanged-revision'
                                              ? 5
                                              : 6,
                                }),
                      ),
            );
        await click('Save languages & relationships');
        await click('Save languages & relationships');
        expect(patchMock).toHaveBeenCalledTimes(1);
        expect(onSaved).not.toHaveBeenCalled();
        expect(citation().value).toBe('Keep this draft');
        expect(host.querySelector('[role="alert"]')?.textContent).toContain(
            'save could not be confirmed',
        );
        const comparison = required(host.querySelector<HTMLAnchorElement>('a[target="_blank"]'));
        expect(comparison.href).toBe(window.location.href);
        expect(comparison.rel).toBe('noopener noreferrer');
        await click('Reopen item');
        expect(mockNavigate).toHaveBeenCalledWith(0);
    });
    test.each(['item', 'principal', 'nonce', 'endpoint', 'unmount'])(
        'drops save completion after its %s owner changes',
        async (change) => {
            const pending = deferred<Awaited<ReturnType<typeof libraryRestTransport>>>();
            patchMock.mockReturnValueOnce(pending.promise);
            const onSaved = jest.fn();
            await render({ onSaved });
            await click('Save languages & relationships');
            const request = required(patchMock.mock.calls[0])[0];
            if (change === 'item') await render({ itemId: 12 });
            else if (change === 'endpoint') {
                mockSettings.rest_url = '/another-rest/';
                await render();
            } else if (change === 'unmount') await act(async () => root.render(null));
            else {
                if (change === 'principal') mockSettings.user_id = 8;
                else mockSettings.rest_nonce = 'new-nonce';
                await render();
            }
            await act(async () => pending.resolve(response(snapshot({ expected_revision: 6 }))));
            expect(onSaved).not.toHaveBeenCalled();
            expect(mockNotify).not.toHaveBeenCalled();
            expect(request.signal?.aborted).toBe(true);
        },
    );
    test('an observed credential change cannot revive the old draft when the bootstrap value returns', async () => {
        await render();
        mockSettings.rest_nonce = 'changed-owner';
        await render();
        mockSettings.rest_nonce = 'owner-nonce';
        await render();
        expect(host.textContent).toContain('Reopen editor');
        expect(readMock).toHaveBeenCalledTimes(2);
        expect(patchMock).not.toHaveBeenCalled();
    });
    test('nonce refusal from a source read closes the whole bibliography session', async () => {
        await render();
        await click('Add related work');
        await click('Pick source');
        readMock.mockRejectedValueOnce({
            code: 'rest_cookie_invalid_nonce',
            data: { status: 403 },
        });
        await focusSource();
        expect(host.textContent).toContain('Your sign-in changed');
        expect(host.querySelectorAll('select[id*="-version-"]')).toHaveLength(0);
        expect(patchMock).not.toHaveBeenCalled();
        await click('Reopen editor');
        expect(mockNavigate).toHaveBeenCalledWith(0);
    });
});

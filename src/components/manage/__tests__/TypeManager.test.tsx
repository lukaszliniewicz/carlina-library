import { act, type ReactNode } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import TypeManager from '../TypeManager';
import { typeManagementFixture } from '../test-fixtures/typeManagementFixtures';
import { libraryReadRequest } from '../../../utils/libraryReadRequest';
import { libraryRestTransport } from '../../../utils/libraryRestTransport';

jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => globalThis.window.freeLibrarySettings,
}));
jest.mock('../../../utils/libraryReadRequest', () => ({
    ...jest.requireActual<typeof import('../../../utils/libraryReadRequest')>(
        '../../../utils/libraryReadRequest',
    ),
    libraryReadRequest: jest.fn(),
}));
jest.mock('../../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
jest.mock('../../Modal', () => ({
    __esModule: true,
    default: ({ children }: { children: ReactNode }) => <section role="dialog">{children}</section>,
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
const mockConfirm = jest.fn<() => Promise<boolean>>();
const mockNotify = jest.fn();
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ confirm: mockConfirm, notify: mockNotify }),
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const readMock = jest.mocked(libraryReadRequest);
const writeMock = jest.mocked(libraryRestTransport);
const reply = (data: unknown = { id: '7', message: 'Updated.' }, status = 200) => ({
    ok: status >= 200 && status < 300,
    status,
    data,
    headers: { get: () => null },
});
let root: Root;
let host: HTMLDivElement;
const render = () => act(async () => root.render(<TypeManager />));
const dialog = () => {
    const node = host.querySelector<HTMLElement>('[role="dialog"]');
    if (!node) throw new Error('Missing type dialog.');
    return node;
};
const button = (text: string, scope: ParentNode = host) => {
    const node = Array.from(scope.querySelectorAll<HTMLButtonElement>('button')).find(
        (candidate) => candidate.textContent?.trim() === text,
    );
    if (!node) throw new Error(`Missing type control: ${text}`);
    return node;
};
const namedButton = (name: string) => {
    const node = host.querySelector<HTMLButtonElement>(`button[aria-label="${name}"]`);
    if (!node) throw new Error(`Missing field action: ${name}`);
    return node;
};
const field = <T extends HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement>(
    selector: string,
    scope: ParentNode = host,
): T => {
    const node = scope.querySelector<T>(selector);
    if (!node) throw new Error(`Missing type field: ${selector}`);
    return node;
};
const click = (text: string, scope: ParentNode = host) =>
    act(async () => button(text, scope).click());
const enter = (node: HTMLInputElement | HTMLTextAreaElement | HTMLSelectElement, value: string) =>
    act(async () => {
        const prototype =
            node instanceof HTMLTextAreaElement
                ? HTMLTextAreaElement.prototype
                : node instanceof HTMLSelectElement
                  ? HTMLSelectElement.prototype
                  : HTMLInputElement.prototype;
        Object.getOwnPropertyDescriptor(prototype, 'value')?.set?.call(node, value);
        node.dispatchEvent(
            new Event(node instanceof HTMLSelectElement ? 'change' : 'input', { bubbles: true }),
        );
    });
function deferred<T>() {
    let complete: ((value: T) => void) | undefined;
    return {
        promise: new Promise<T>((resolve) => {
            complete = resolve;
        }),
        resolve: (value: T) => {
            if (!complete) throw new Error('Missing resolver.');
            complete(value);
        },
    };
}
beforeEach(() => {
    readMock.mockReset().mockResolvedValue([typeManagementFixture()]);
    writeMock.mockReset().mockResolvedValue(reply());
    mockConfirm.mockReset().mockResolvedValue(true);
    mockNotify.mockReset();
    Object.assign(window, {
        freeLibrarySettings: {
            is_logged_in: true,
            user_id: 17,
            rest_nonce: 'type-fixture',
            rest_url: 'https://library.example/wp-json/free-library/v1/',
        },
    });
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

test('a failed or malformed registry stays unavailable and supports an explicit fresh retry', async () => {
    readMock.mockResolvedValueOnce([typeManagementFixture({ type_config: { fields: true } })]);
    await render();
    expect(host.textContent).toContain('could not be loaded safely');
    expect(host.textContent).not.toContain('No types defined');
    expect(button('Add').disabled).toBe(true);
    expect(writeMock).not.toHaveBeenCalled();
    await click('Reload and review');
    expect(host.textContent).toContain('Book');
    expect(readMock).toHaveBeenCalledTimes(2);
});

test('MARC inputs stay read-only, so a MARC code cannot create a label-less field', async () => {
    await render();
    await click('Configure');
    const marcInputs = Array.from(
        dialog().querySelectorAll<HTMLInputElement>('input[aria-label$="MARC code"]'),
    );
    expect(marcInputs.length).toBeGreaterThan(0);
    expect(marcInputs.every((input) => input.disabled)).toBe(true);
    // Activating a field through its label does not open MARC entry either.
    const label = field<HTMLInputElement>('input[aria-label$="label"]');
    await enter(label, 'My publisher');
    expect(
        Array.from(
            dialog().querySelectorAll<HTMLInputElement>('input[aria-label$="MARC code"]'),
        ).every((input) => input.disabled),
    ).toBe(true);
});

test('the item count is labelled as the public catalogue count', async () => {
    await render();
    const headers = Array.from(host.querySelectorAll('th'));
    const count = headers.find((node) => node.textContent?.trim() === 'Public items');
    expect(count).toBeDefined();
    expect(count?.getAttribute('title')).toContain('public catalogue');
    expect(headers.map((node) => node.textContent?.trim())).not.toContain('Count');
});

test('create captures canonical input once and clears its draft only after the native201 identity', async () => {
    await render();
    const pending = deferred<Awaited<ReturnType<typeof libraryRestTransport>>>();
    writeMock.mockReturnValueOnce(pending.promise);
    const input = field<HTMLInputElement>('input[id$="type-name"]');
    await enter(input, 'New type');
    act(() => {
        button('Add').click();
        button('Add').click();
    });
    expect(writeMock).toHaveBeenCalledTimes(1);
    expect(writeMock.mock.calls[0]?.[0]).toMatchObject({
        path: 'taxonomies/type/terms',
        method: 'POST',
        data: {
            name: 'New type',
            logical_archetype: 'singular',
            media_type: 'document',
            is_subsidiary: 0,
            show_in_catalogue: 1,
        },
        headers: { 'X-WP-Nonce': 'type-fixture' },
    });
    expect(input.closest('fieldset')?.disabled).toBe(true);
    expect(input.value).toBe('New type');
    await act(async () => pending.resolve(reply({ id: '9', message: 'Created.' }, 201)));
    expect(input.value).toBe('');
    expect(readMock).toHaveBeenCalledTimes(2);
});

test('an uncertain create retains the draft and never replays on reload', async () => {
    await render();
    writeMock.mockResolvedValueOnce(reply({ id: 9, message: 'Unexpected status' }, 200));
    const input = field<HTMLInputElement>('input[id$="type-name"]');
    await enter(input, 'Keep new type');
    await click('Add');
    expect(input.value).toBe('Keep new type');
    expect(button('Add').disabled).toBe(true);
    expect(host.textContent).toContain('could not be confirmed');
    await click('Reload and review');
    expect(writeMock).toHaveBeenCalledTimes(1);
    expect(input.value).toBe('Keep new type');
});

test('a metadata-only edit omits configuration and preserves stored visibility flags', async () => {
    await render();
    await click('Configure');
    await enter(field('input[id$="-name"]', dialog()), 'Renamed book');
    await click('Save Changes', dialog());
    expect(writeMock.mock.calls[0]?.[0]).toMatchObject({
        path: 'taxonomies/type/terms/7',
        method: 'PUT',
        data: { name: 'Renamed book', description: '', is_subsidiary: 0, show_in_catalogue: 0 },
    });
    expect(writeMock.mock.calls[0]?.[0].data).not.toHaveProperty('type_config');
    expect(writeMock.mock.calls[0]?.[0].data).not.toHaveProperty('term_name');
    expect(writeMock.mock.calls[0]?.[0].data).not.toHaveProperty('parent');
    expect(host.querySelector('[role="dialog"]')).toBeNull();
});

test('a wrong update identity keeps its draft across a fresh registry and requires reopening', async () => {
    await render();
    await click('Configure');
    await enter(field('input[id$="-name"]', dialog()), 'Keep edited name');
    writeMock.mockResolvedValueOnce(reply({ id: '99', message: 'Wrong target.' }));
    await click('Save Changes', dialog());
    expect(field<HTMLInputElement>('input[id$="-name"]', dialog()).value).toBe('Keep edited name');
    expect(button('Save Changes', dialog()).disabled).toBe(true);
    await click('Reload and review', dialog());
    expect(button('Save Changes', dialog()).disabled).toBe(true);
    expect(field<HTMLInputElement>('input[id$="-name"]', dialog()).value).toBe('Keep edited name');
    expect(writeMock).toHaveBeenCalledTimes(1);
});

test('configuration edits retain opaque properties and do not mutate incoming custom-field objects', async () => {
    const configuration = {
        icon: 'book',
        capabilities: ['future'],
        child_label: { unexposed: true },
        sub_unit_label: null,
        extension: { emptyObject: {}, emptyList: [] },
        fields: { publisher: { label: 'Publisher', type: 'number', vendor: { empty: {} } } },
        custom_fields: [{ key: 'edition', label: 'Edition', type: 'text', vendor: { empty: [] } }],
    };
    const before = JSON.stringify(configuration);
    readMock.mockResolvedValueOnce([typeManagementFixture({ type_config: configuration })]);
    await render();
    await click('Configure');
    await enter(field('input[id$="-structure-label"]', dialog()), 'Parts');
    await enter(field('input[id$="-custom-0-label"]', dialog()), 'Edition label');
    await enter(field('input[aria-label="Publisher label"]', dialog()), 'Imprint');
    await click('Save Changes', dialog());
    expect(writeMock.mock.calls[0]?.[0].data).toMatchObject({
        type_config: {
            icon: 'book',
            capabilities: ['future'],
            child_label: { unexposed: true },
            sub_unit_label: null,
            extension: { emptyObject: {}, emptyList: [] },
            fields: { publisher: { label: 'Imprint', type: 'number', vendor: { empty: {} } } },
            custom_fields: [
                { key: 'edition', label: 'Edition label', type: 'text', vendor: { empty: [] } },
            ],
        },
    });
    expect(JSON.stringify(configuration)).toBe(before);
});

test('unused title-template and MARC controls are reserved, not working settings', async () => {
    readMock.mockResolvedValueOnce([
        typeManagementFixture({
            type_config: {
                title_template: 'Vol. {volume}',
                marc_leader: 'a',
                fields: { publisher: { label: 'Publisher', type: 'text', marc: '260$b' } },
                custom_fields: [{ key: 'edition', label: 'Edition', type: 'text', marc: '250$a' }],
            },
        }),
    ]);
    await render();
    await click('Configure');
    expect(dialog().querySelector('input[id$="-title-template"]')).toBeNull();
    expect(dialog().querySelector('select[id$="-marc-leader"]')).toBeNull();
    expect(dialog().textContent).toContain('MARC codes are reserved');
    expect(
        dialog().querySelector<HTMLInputElement>('input[aria-label="Publisher MARC code"]')
            ?.disabled,
    ).toBe(true);
    expect(dialog().querySelector<HTMLInputElement>('input[id$="-custom-0-marc"]')?.disabled).toBe(
        true,
    );
    await enter(field('input[id$="-name"]', dialog()), 'Renamed book');
    await enter(field('input[id$="-structure-label"]', dialog()), 'Parts');
    await click('Save Changes', dialog());
    expect(writeMock.mock.calls[0]?.[0].data).toMatchObject({
        type_config: {
            title_template: 'Vol. {volume}',
            marc_leader: 'a',
            fields: { publisher: { label: 'Publisher', type: 'text', marc: '260$b' } },
            custom_fields: [{ key: 'edition', label: 'Edition', type: 'text', marc: '250$a' }],
        },
    });
});

test('field display controls retain their node and focus across controlled parent changes', async () => {
    readMock.mockResolvedValueOnce([
        typeManagementFixture({
            type_config: {
                fields: {
                    publisher: {
                        label: 'Publisher',
                        show_in_parent: 'primary',
                        parent_label: 'Published',
                    },
                },
                custom_fields: [],
            },
        }),
    ]);
    await render();
    await click('Configure');
    await act(async () => namedButton('Display settings for Publisher').click());
    const input = field<HTMLInputElement>('input[id$="-parent-label"]', dialog());
    input.focus();
    await enter(input, 'P');
    expect(input.ownerDocument.activeElement).toBe(input);
    expect(input.isConnected).toBe(true);
    await enter(input, 'Publication');
    expect(field('input[id$="-parent-label"]', dialog())).toBe(input);
});

test('custom row identity survives key edits and removal of an earlier row', async () => {
    readMock.mockResolvedValueOnce([
        typeManagementFixture({
            type_config: {
                fields: {},
                custom_fields: [
                    { key: 'edition', label: 'Edition' },
                    { key: 'origin', label: 'Origin' },
                ],
            },
        }),
    ]);
    await render();
    await click('Configure');
    const key = Array.from(dialog().querySelectorAll<HTMLInputElement>('input[id$="-key"]')).find(
        (node) => node.value === 'origin',
    );
    if (!key) throw new Error('Missing custom row.');
    key.focus();
    await enter(key, 'source_origin');
    expect(key.ownerDocument.activeElement).toBe(key);
    await act(async () => namedButton('Remove custom field Edition').click());
    expect(key.isConnected).toBe(true);
    expect(key.value).toBe('source_origin');
    expect(key.ownerDocument.activeElement).toBe(key);
});

test('an unspecified archetype needs an explicit choice rather than an automatic stored conversion', async () => {
    readMock.mockResolvedValueOnce([typeManagementFixture({ logical_archetype: null })]);
    await render();
    await click('Configure');
    expect(button('Save Changes', dialog()).disabled).toBe(true);
    await enter(field('select[id$="-logical-archetype"]', dialog()), 'unit');
    expect(dialog().querySelectorAll('select[id*="unit-complexity"]')).toHaveLength(1);
    await click('Save Changes', dialog());
    expect(writeMock.mock.calls[0]?.[0].data).toMatchObject({
        logical_archetype: 'unit',
        is_subsidiary: 1,
        show_in_catalogue: 0,
    });
});

test('session drift aborts a captured command and an old success cannot clear its draft', async () => {
    await render();
    const pending = deferred<Awaited<ReturnType<typeof libraryRestTransport>>>();
    writeMock.mockReturnValueOnce(pending.promise);
    const input = field<HTMLInputElement>('input[id$="type-name"]');
    await enter(input, 'Draft before session change');
    await click('Add');
    const request = writeMock.mock.calls[0]?.[0];
    if (!window.freeLibrarySettings || !request) throw new Error('Missing request context.');
    window.freeLibrarySettings.rest_nonce = 'another-session';
    await render();
    expect(request.signal?.aborted).toBe(true);
    await act(async () => pending.resolve(reply({ id: '9', message: 'Old success' }, 201)));
    expect(input.value).toBe('Draft before session change');
    expect(button('Add').disabled).toBe(true);
    expect(readMock).toHaveBeenCalledTimes(1);
});

test('a confirmation cannot dispatch deletion after its endpoint disappears', async () => {
    await render();
    const approval = deferred<boolean>();
    mockConfirm.mockReturnValueOnce(approval.promise);
    await click('Delete');
    if (!window.freeLibrarySettings) throw new Error('Missing settings.');
    window.freeLibrarySettings.rest_url = 'https://other.example/wp-json/free-library/v1/';
    await render();
    await act(async () => approval.resolve(true));
    expect(writeMock).not.toHaveBeenCalled();
});

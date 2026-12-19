import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { libraryRestTransport } from '../../../utils/libraryRestTransport';
import ItemLocalizationPanel from '../ItemLocalizationPanel';
import {
    currentSourceHash,
    localizationFixture as row,
    localizationItemFixture as item,
    localizationLanguagesFixture as registry,
} from '../test-fixtures/catalogueLocalizationFixtures';

let mockSettings = {
    is_logged_in: true,
    user_id: 7,
    rest_nonce: 'synthetic',
    rest_url: 'http://localhost/api/',
    is_editor_or_admin: true,
};
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
const mockConfirm = jest.fn<(options?: unknown) => Promise<boolean>>();
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ confirm: mockConfirm }),
}));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../RichTextEditor', () => ({
    __esModule: true,
    default: ({
        value,
        onChange,
        disabled,
        ariaLabel,
    }: {
        value: string;
        onChange: (value: string) => void;
        disabled: boolean;
        ariaLabel: string;
    }) => (
        <textarea
            aria-label={ariaLabel}
            value={value}
            readOnly={disabled}
            onChange={(event) => onChange(event.target.value)}
        />
    ),
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const transport = jest.mocked(libraryRestTransport);
const response = (data: unknown, status = 200) => ({
    ok: status >= 200 && status < 300,
    status,
    data,
    headers: { get: () => null },
});
type Response = ReturnType<typeof response>;
const deferred = () => {
    let resolve!: (value: Response) => void, reject!: (error: Error) => void;
    const promise = new Promise<Response>((a, b) => {
        resolve = a;
        reject = b;
    });
    return { promise, resolve, reject };
};
const originalSettings = window.freeLibrarySettings;
let root: Root, host: HTMLDivElement, source: ReturnType<typeof item>;
beforeEach(() => {
    mockSettings = {
        is_logged_in: true,
        user_id: 7,
        rest_nonce: 'synthetic',
        rest_url: 'http://localhost/api/',
        is_editor_or_admin: true,
    };
    Object.assign(window, { freeLibrarySettings: { ...originalSettings, ...mockSettings } });
    source = item();
    transport.mockReset().mockImplementation(async ({ path, method }) => {
        if (method !== 'GET') throw new Error('Unexpected synthetic command');
        return response(path === 'languages' ? registry() : source);
    });
    mockConfirm.mockReset().mockResolvedValue(true);
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    window.freeLibrarySettings = originalSettings;
});
const render = (id: number | string = 9) =>
    act(async () => root.render(<ItemLocalizationPanel itemId={id} />));
const button = (label: string) => {
    const el = Array.from(host.querySelectorAll('button')).find(
        (entry) => entry.textContent?.trim() === label,
    );
    if (!el) throw new Error(`Missing localization control: ${label}`);
    return el;
};
const click = (label: string) => act(async () => button(label).click());
const expand = () =>
    act(async () => host.querySelector<HTMLButtonElement>('button[aria-expanded]')!.click());
const target = (code: string) =>
    act(async () => {
        const el = host.querySelector('select')!;
        el.value = code;
        el.dispatchEvent(new Event('change', { bubbles: true }));
    });
const title = () => host.querySelector<HTMLInputElement>('input[id*="translated-title"]')!;
const input = (content: string) =>
    act(async () => {
        const el = title();
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            el,
            content,
        );
        el.dispatchEvent(new Event('input', { bubbles: true }));
    });
const writes = () => transport.mock.calls.filter(([options]) => options.method !== 'GET');
const load = async () => {
    await render();
    await expand();
    await target('de');
};

test('expansion reads two native envelopes with captured credentials; collapse keeps the draft', async () => {
    await render();
    expect(transport).not.toHaveBeenCalled();
    await expand();
    expect(transport.mock.calls.map(([o]) => o.path)).toEqual([
        'items/9?context=edit',
        'languages',
    ]);
    expect(host.textContent).not.toContain('Create translated edition');
    await target('de');
    await input('Unsaved title');
    await expand();
    await expand();
    expect(title().value).toBe('Unsaved title');
    expect(transport).toHaveBeenCalledTimes(2);
    for (const [options] of transport.mock.calls)
        expect(options).toMatchObject({
            restUrl: 'http://localhost/api/',
            headers: { 'X-WP-Nonce': 'synthetic' },
        });
});
test('target changes keep text until the explicit discard decision', async () => {
    await load();
    await input('German draft');
    await target('pl');
    expect(host.querySelector('select')!.value).toBe('de');
    expect(title().value).toBe('German draft');
    await click('Keep editing');
    expect(title().value).toBe('German draft');
    await target('pl');
    await click('Discard edits & switch');
    expect(host.querySelector('select')!.value).toBe('pl');
    expect(title().value).toBe('');
});
test('native managed_by=lms owns read-only presentation and the finite workspace URL', async () => {
    source = item({
        localizations: [row({ managed_by: 'lms' })],
        extra_data: { lms_edit_url: 'https://example.invalid/course/9?other=1#section' },
    });
    await load();
    expect(host.textContent).toContain('Managed in the LMS');
    expect(host.querySelector('input')).toBeNull();
    const url = new URL(host.querySelector('a')!.href);
    expect(url.searchParams.get('workspace')).toBe('translations');
    expect(url.hash).toBe('#section');
    expect(writes()).toHaveLength(0);
});
test('a current-source save acknowledges native identity and revision zero without refetching', async () => {
    source = item({ content_revision: 0 });
    await load();
    await input('New German title');
    transport.mockImplementationOnce(async () =>
        response(row({ title: 'New German title', description: '', content_revision: 1 })),
    );
    await click('Save draft');
    expect(writes()[0]![0]).toMatchObject({
        method: 'POST',
        path: 'items/9/localizations',
        data: {
            language_code: 'de',
            expected_revision: 0,
            source_hash: currentSourceHash,
            provenance: 'manual',
        },
    });
    expect(transport).toHaveBeenCalledTimes(3);
    expect(host.textContent).toContain('Saved');
    expect(title().value).toBe('New German title');
});
test('dirty request-review reserves save and transition as one operation', async () => {
    source = item({ localizations: [row()] });
    await load();
    await input('Reviewed draft');
    await target('pl');
    const pending = deferred();
    transport.mockImplementationOnce(() => pending.promise);
    transport.mockImplementationOnce(async () =>
        response(
            row({ title: 'Reviewed draft', content_revision: 6, workflow_status: 'in_review' }),
        ),
    );
    await click('Request review');
    expect(title().readOnly).toBe(true);
    expect(host.querySelector('textarea')!.readOnly).toBe(true);
    expect(button('Keep editing').disabled).toBe(true);
    expect(button('Discard edits & switch').disabled).toBe(true);
    await click('Request review');
    expect(writes()).toHaveLength(1);
    await act(async () =>
        pending.resolve(response(row({ title: 'Reviewed draft', content_revision: 5 }))),
    );
    expect(writes()).toHaveLength(2);
    expect(writes()[0]![0]).toMatchObject({
        method: 'PATCH',
        data: { expected_revision: 4, source_hash: currentSourceHash },
    });
    expect(writes()[1]![0]).toMatchObject({
        path: 'items/9/localizations/de/transition',
        data: { status: 'in_review', expected_revision: 5 },
    });
    expect(host.textContent).toContain('Awaiting review');
    expect(title().readOnly).toBe(false);
    expect(transport).toHaveBeenCalledTimes(4);
});
test('stale unchanged text can be explicitly saved against the current source', async () => {
    source = item({ localizations: [row({ source_hash: 'b'.repeat(64), is_stale: true })] });
    await load();
    expect(button('Save draft').disabled).toBe(false);
    transport.mockImplementationOnce(async () => response(row({ content_revision: 5 })));
    await click('Save draft');
    expect(writes()[0]![0].data).toMatchObject({
        expected_revision: 4,
        source_hash: currentSourceHash,
    });
    expect(host.textContent).not.toContain('Source changed');
});
test.each(['in_review', 'approved'] as const)(
    'edits to %s text need a draft before approval/publication',
    async (status) => {
        source = item({ localizations: [row({ workflow_status: status })] });
        await load();
        await input('Changed after review');
        const label = status === 'in_review' ? 'Approve' : 'Publish';
        expect(button(label).disabled).toBe(true);
        await click(label);
        expect(writes()).toHaveLength(0);
        expect(host.textContent).toContain('Saving creates a new draft');
    },
);
test('native validation retains editable text and permits correction', async () => {
    await load();
    await input('Needs correction');
    transport.mockImplementationOnce(async () =>
        response(
            {
                code: 'invalid_localization_title',
                message: 'Translated title is required.',
                data: { status: 400 },
            },
            400,
        ),
    );
    await click('Save draft');
    expect(title().value).toBe('Needs correction');
    expect(title().readOnly).toBe(false);
    expect(host.textContent).toContain('Translated title is required.');
    expect(button('Save draft').disabled).toBe(false);
});

test('clean approval and publication use exact next revisions and native snapshot acknowledgements', async () => {
    source = item({ localizations: [row({ workflow_status: 'in_review' })] });
    await load();
    transport.mockImplementationOnce(async () =>
        response(row({ workflow_status: 'approved', content_revision: 5 })),
    );
    await click('Approve');
    transport.mockImplementationOnce(async () =>
        response(row({ workflow_status: 'published', content_revision: 6, published_revision: 6 })),
    );
    await click('Publish');
    expect(writes().map(([options]) => options.data)).toEqual([
        { status: 'approved', expected_revision: 4 },
        { status: 'published', expected_revision: 5 },
    ]);
    expect(transport).toHaveBeenCalledTimes(4);
    expect(host.textContent).toContain('Published');
});

test('published text is unpublished only after a confirmed destructive question', async () => {
    source = item({
        localizations: [row({ workflow_status: 'published', published_revision: 4 })],
    });
    await load();
    expect(button('Unpublish').disabled).toBe(false);
    transport.mockImplementationOnce(async () =>
        response(row({ workflow_status: 'draft', published_revision: 0, content_revision: 5 })),
    );
    await click('Unpublish');
    expect(mockConfirm).toHaveBeenCalledWith(
        expect.objectContaining({ destructive: true, confirmLabel: 'Unpublish' }),
    );
    expect(writes()[0]![0]).toMatchObject({
        method: 'POST',
        path: 'items/9/localizations/de/unpublish',
        data: { expected_revision: 4 },
    });
    expect(host.textContent).toContain('Draft');
    expect(
        Array.from(host.querySelectorAll('button')).some(
            (element) => element.textContent?.trim() === 'Unpublish',
        ),
    ).toBe(false);
});

test('cancelling the unpublish question writes nothing', async () => {
    source = item({
        localizations: [row({ workflow_status: 'published', published_revision: 4 })],
    });
    await load();
    mockConfirm.mockResolvedValueOnce(false);
    await click('Unpublish');
    expect(writes()).toHaveLength(0);
    expect(
        Array.from(host.querySelectorAll('button')).some(
            (element) => element.textContent?.trim() === 'Unpublish',
        ),
    ).toBe(true);
});

test('saving published text retains its public revision and displays server canonicalization', async () => {
    source = item({
        localizations: [row({ workflow_status: 'published', published_revision: 4 })],
    });
    await load();
    await input('New draft title');
    transport.mockImplementationOnce(async () =>
        response(
            row({ title: 'Canonical draft title', content_revision: 5, published_revision: 4 }),
        ),
    );
    await click('Save draft');
    expect(title().value).toBe('Canonical draft title');
    expect(host.textContent).toContain('Draft');
    expect(host.textContent).not.toContain('request could not be confirmed');
});

test('unproduced approval hints cannot replace the current editor presentation flag', async () => {
    mockSettings.is_editor_or_admin = false;
    source = item({
        can_approve_localizations: true,
        capabilities: { edit: true, approve_localizations: true },
        localizations: [row({ workflow_status: 'in_review' })],
    });
    await load();
    expect(
        Array.from(host.querySelectorAll('button')).some(
            (element) => element.textContent === 'Approve',
        ),
    ).toBe(false);
    expect(writes()).toHaveLength(0);
});

test('old reads and command completions cannot overwrite a replacement item', async () => {
    const oldRead = deferred();
    transport.mockImplementationOnce(() => oldRead.promise);
    await render();
    await expand();
    const readSignal = transport.mock.calls[0]![0].signal;
    source = item({ id: 10, title: 'Replacement source' });
    await render(10);
    await act(async () => oldRead.resolve(response(item({ title: 'Retired source' }))));
    expect(readSignal?.aborted).toBe(true);
    expect(host.textContent).toContain('Choose a language above');
    await target('de');
    await input('Replacement draft');
    const oldWrite = deferred();
    transport.mockImplementationOnce(() => oldWrite.promise);
    await click('Save draft');
    const writeSignal = writes()[0]![0].signal;
    source = item({ id: 11, title: 'Next source' });
    await render(11);
    await target('de');
    await act(async () =>
        oldWrite.resolve(
            response(row({ item_id: 10, title: 'Old saved title', content_revision: 9 })),
        ),
    );
    expect(writeSignal?.aborted).toBe(true);
    expect(title().value).toBe('');
    expect(host.textContent).toContain('Next source');
    expect(writes()).toHaveLength(1);
    expect(host.textContent).not.toContain('Saved');
});

test.each([201, 500])(
    'HTTP %s cannot acknowledge a draft even with a row-shaped body',
    async (status) => {
        await load();
        await input('Retained text');
        transport.mockImplementationOnce(async () =>
            response(row({ title: 'Retained text', description: '', content_revision: 9 }), status),
        );
        await click('Save draft');
        expect(title().value).toBe('Retained text');
        expect(host.textContent).toContain('request could not be confirmed');
        expect(button('Save draft').disabled).toBe(true);
    },
);
test.each([
    ['wrong item', row({ item_id: 10, content_revision: 9 })],
    ['wrong language', row({ language_code: 'pl', content_revision: 9 })],
    ['wrong revision', row({ content_revision: 10 })],
    ['wrong status', row({ content_revision: 9, workflow_status: 'published' })],
    ['wrong source', row({ content_revision: 9, source_hash: 'b'.repeat(64) })],
    ['missing acknowledgement', null],
])('%s retains the draft and blocks replay', async (_name, ack) => {
    await load();
    await input('Retained draft');
    transport.mockImplementationOnce(async () => response(ack));
    await click('Save draft');
    expect(title().value).toBe('Retained draft');
    expect(button('Save draft').disabled).toBe(true);
    expect(host.textContent).toContain('request could not be confirmed');
    await click('Save draft');
    expect(writes()).toHaveLength(1);
});
test('a refused write after another change keeps the typed text over the current version', async () => {
    await load();
    await input('Typed while the English changed');
    const newer = 'b'.repeat(64);
    transport.mockImplementationOnce(async () =>
        response(
            {
                code: 'localization_source_changed',
                message: 'The source item changed.',
                data: { status: 409 },
            },
            409,
        ),
    );
    source = item({ title: 'Changed original', source_hash: newer, content_revision: 9 });
    await click('Save draft');
    await act(async () => {});
    expect(host.textContent).toContain('changed after you opened it');
    expect(host.textContent).not.toContain('request could not be confirmed');
    expect(host.textContent).toContain('Changed original');
    expect(title().value).toBe('Typed while the English changed');
    expect(title().readOnly).toBe(false);
    transport.mockImplementationOnce(async () =>
        response(
            row({
                title: 'Typed while the English changed',
                description: '',
                content_revision: 10,
                source_hash: newer,
            }),
        ),
    );
    await click('Save draft');
    expect(writes()).toHaveLength(2);
    expect(writes()[1]![0]).toMatchObject({
        method: 'POST',
        path: 'items/9/localizations',
        data: { source_hash: newer, expected_revision: 9 },
    });
    expect(host.textContent).toContain('Saved');
    expect(host.textContent).not.toContain('changed after you opened it');
});
test('post-write failure can be reloaded without losing the draft or replaying', async () => {
    await load();
    await input('Committed despite failure');
    source = item({
        localizations: [
            row({ title: 'Committed despite failure', description: '', content_revision: 9 }),
        ],
    });
    transport.mockImplementationOnce(async () =>
        response({ code: 'localization_save_failed', data: { status: 500 } }, 500),
    );
    await click('Save draft');
    expect(title().value).toBe('Committed despite failure');
    const pending = deferred();
    transport.mockImplementationOnce(() => pending.promise);
    await click('Reload and review');
    expect(title().value).toBe('Committed despite failure');
    await act(async () => pending.reject(new Error('Reload unavailable')));
    expect(title().value).toBe('Committed despite failure');
    expect(button('Save draft').disabled).toBe(true);
    await click('Try again');
    expect(title().value).toBe('Committed despite failure');
    expect(host.textContent).not.toContain('request could not be confirmed');
    expect(writes()).toHaveLength(1);
});
test('a collapsed current command completes without a second write', async () => {
    await load();
    await input('Pending title');
    const pending = deferred();
    transport.mockImplementationOnce(() => pending.promise);
    await click('Save draft');
    await expand();
    await act(async () =>
        pending.resolve(
            response(row({ title: 'Pending title', description: '', content_revision: 9 })),
        ),
    );
    await expand();
    expect(title().value).toBe('Pending title');
    expect(host.textContent).toContain('Saved');
    expect(writes()).toHaveLength(1);
});
test.each(['principal', 'endpoint', 'native nonce'])(
    '%s replacement refuses revival and stale work',
    async (kind) => {
        const pending = deferred();
        transport.mockImplementationOnce(() => pending.promise);
        await render();
        await expand();
        const request = transport.mock.calls[0]![0];
        if (kind === 'native nonce')
            await act(async () =>
                pending.resolve(
                    response({ code: 'rest_cookie_invalid_nonce', data: { status: 403 } }, 403),
                ),
            );
        else {
            window.freeLibrarySettings = {
                ...window.freeLibrarySettings!,
                ...(kind === 'principal'
                    ? { user_id: 8 }
                    : { rest_url: 'http://localhost/other-api/' }),
            };
            await render();
            await act(async () => pending.resolve(response(source)));
        }
        expect(request.signal?.aborted).toBe(true);
        expect(host.querySelector('select')).toBeNull();
        expect(host.textContent).toContain('Reload the library');
        Object.assign(window, { freeLibrarySettings: { ...originalSettings, ...mockSettings } });
        await render();
        expect(host.querySelector('select')).toBeNull();
        expect(writes()).toHaveLength(0);
    },
);

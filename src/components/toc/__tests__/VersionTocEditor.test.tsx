import { act, StrictMode, useLayoutEffect } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import VersionTocEditor from '../VersionTocEditor';
import { editorState } from '../test-fixtures/editorTocFixtures';
import type { TocEntry, TocVersionLike } from '../types';

let mockSettings: { is_logged_in: boolean; user_id: number; rest_nonce: string; rest_url: string };
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../../modals/AuthorPickerModal', () => ({ __esModule: true, default: () => null }));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const originalFetch = globalThis.fetch;
const originalSettings = window.freeLibrarySettings;
type Reply = { status: number; data: unknown };
interface Request {
    url: URL;
    method: string;
    body: Record<string, unknown> | null;
    nonce: string | null;
    signal: AbortSignal | null;
}
let requests: Request[];
let respond: (request: Request) => Promise<Reply>;
let root: Root, host: HTMLDivElement, closed: boolean;
let versions: TocVersionLike[];
let commits: string[][];
const reply = (data: unknown, status = 200): Reply => ({ data, status });
function deferred() {
    let resolve!: (value: Reply) => void;
    let reject!: (reason: Error) => void;
    return {
        promise: new Promise<Reply>((accept, refuse) => {
            resolve = accept;
            reject = refuse;
        }),
        resolve: (value: Reply) => resolve(value),
        reject: (reason: Error) => reject(reason),
    };
}
const heading = () => {
    const input = host.querySelector<HTMLInputElement>(
        'input[placeholder="Chapter, article, or section title"]',
    );
    if (!input) throw new Error('Missing editable heading');
    return input;
};
const button = (label: string) => {
    const result = Array.from(host.querySelectorAll<HTMLButtonElement>('button')).find(
        (element) => element.textContent?.trim() === label,
    );
    if (!result) throw new Error(`Missing editor control: ${label}`);
    return result;
};
const Owner = () => {
    useLayoutEffect(() => {
        commits.push(
            Array.from(
                host.querySelectorAll<HTMLInputElement>(
                    'input[placeholder="Chapter, article, or section title"]',
                ),
            ).map((input) => input.value),
        );
    });
    return <VersionTocEditor versions={versions} />;
};
const render = () => act(async () => root.render(<Owner />));
const edit = (value: string) =>
    act(async () => {
        const input = heading();
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            input,
            value,
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
const click = (label: string) => act(async () => button(label).click());
const setField = (input: HTMLInputElement, value: string) =>
    act(async () => {
        Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
            input,
            value,
        );
        input.dispatchEvent(new Event('input', { bubbles: true }));
    });
const pageLabel = () => {
    const input = host.querySelector<HTMLInputElement>('input[placeholder="e.g. iii or 27"]');
    if (!input) throw new Error('Missing printed page label');
    return input;
};
const nativeResponse = async (request: Request): Promise<Reply> => {
    const versionId = Number(/\/versions\/(\d+)/.exec(request.url.pathname)?.[1]);
    const state = editorState(versionId);
    if (request.method === 'PUT') {
        const entries = request.body?.entries as TocEntry[];
        state.content_revision = Number(request.body?.expected_revision) + 1;
        state.draft = entries.length
            ? { source_kind: 'manual', content_hash: 'b'.repeat(64), warnings: [], entries }
            : null;
        state.state = state.draft ? 'draft' : 'empty';
        state.can_publish = Boolean(state.draft);
    } else if (request.method === 'POST') {
        state.content_revision = Number(request.body?.expected_revision) + 1;
        state.published = state.draft;
        state.state = 'published';
        state.can_publish = false;
    }
    return reply(state);
};
beforeEach(() => {
    requests = [];
    respond = nativeResponse;
    mockSettings = {
        is_logged_in: true,
        user_id: 17,
        rest_nonce: 'captured-toc-editor',
        rest_url: `${window.location.origin}/api/`,
    };
    Object.assign(window, { freeLibrarySettings: { ...originalSettings, ...mockSettings } });
    globalThis.fetch = jest.fn(async (input: string | URL | RequestInfo, options?: RequestInit) => {
        const request: Request = {
            url: new URL(String(input)),
            method: options?.method || 'GET',
            body:
                typeof options?.body === 'string'
                    ? (JSON.parse(options.body) as Record<string, unknown>)
                    : null,
            nonce: (options?.headers as Record<string, string>)['X-WP-Nonce'] || null,
            signal: options?.signal || null,
        };
        requests.push(request);
        const response = await respond(request);
        return {
            ok: response.status >= 200 && response.status < 300,
            status: response.status,
            json: async () => response.data,
            headers: { get: () => null },
        } as unknown as Response;
    }) as typeof fetch;
    versions = [
        { id: 11, format: 'pdf' },
        { id: 12, format: 'pdf' },
    ];
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
    closed = false;
    commits = [];
});
afterEach(() => {
    if (!closed) act(() => root.unmount());
    host.remove();
    globalThis.fetch = originalFetch;
    window.freeLibrarySettings = originalSettings;
});

test('uses the captured native transport and separate explicit save/publication commands', async () => {
    await render();
    expect(heading().value).toBe('Version 11');
    expect(requests[0]).toMatchObject({ method: 'GET', nonce: 'captured-toc-editor' });
    expect(requests[0]!.url.pathname).toBe('/api/tocs/versions/11');
    expect(requests[0]!.url.searchParams.get('context')).toBe('edit');
    await edit('Reviewed heading');
    await click('Save draft');
    expect(requests[1]).toMatchObject({
        method: 'PUT',
        nonce: 'captured-toc-editor',
        body: {
            expected_revision: 1,
            source_kind: 'manual',
            entries: [{ label: 'Reviewed heading' }],
            warnings: [],
        },
    });
    expect(host.textContent).toContain('Draft saved. The published contents have not changed.');
    await click('Publish draft');
    expect(requests[2]).toMatchObject({
        method: 'POST',
        nonce: 'captured-toc-editor',
        body: { expected_revision: 2 },
    });
    expect(host.textContent).toContain('Table of contents published.');
    expect(button('Publish draft').disabled).toBe(true);
});

test('clearing the optional printed page label drops it from the saved draft', async () => {
    await render();
    await setField(pageLabel(), 'iv');
    await setField(pageLabel(), '');
    await click('Save draft');
    expect((requests[1]!.body?.entries as TocEntry[])[0]!.target).toEqual({
        type: 'pdf',
        page: 1,
    });
});

test('reserves one synchronous command and keeps fields disabled while its reply is pending', async () => {
    const pending = deferred();
    respond = (request) => (request.method === 'PUT' ? pending.promise : nativeResponse(request));
    await render();
    await edit('One request');
    await act(async () => {
        const save = button('Save draft');
        save.click();
        save.click();
    });
    expect(requests.filter((request) => request.method === 'PUT')).toHaveLength(1);
    expect(heading().closest('fieldset')!.disabled).toBe(true);
    const saved = editorState();
    saved.content_revision = 2;
    saved.draft!.entries[0]!.label = 'One request';
    await act(async () => pending.resolve(reply(saved)));
    expect(heading().value).toBe('One request');
    expect(button('Save draft').disabled).toBe(true);
});

test('clears a draft through the native empty state instead of inventing an empty snapshot', async () => {
    await render();
    const remove = host.querySelector<HTMLButtonElement>(
        'button[aria-label="Remove contents entry"]',
    )!;
    await act(async () => remove.click());
    await click('Save draft');
    expect(requests[1]!.body).toMatchObject({ entries: [], expected_revision: 1 });
    expect(host.textContent).toContain('Draft cleared. Any published contents remain unchanged.');
    expect(
        host.querySelector('input[placeholder="Chapter, article, or section title"]'),
    ).toBeNull();
});

test('retains native validation errors and draft input for correction without replay or reload', async () => {
    respond = async (request) =>
        request.method === 'PUT'
            ? reply(
                  {
                      code: 'toc_label_empty',
                      message: 'TOC labels cannot be empty.',
                      data: { status: 400 },
                  },
                  400,
              )
            : nativeResponse(request);
    await render();
    await edit('');
    await click('Save draft');
    expect(heading().value).toBe('');
    expect(host.textContent).toContain('TOC labels cannot be empty.');
    expect(heading().closest('fieldset')!.disabled).toBe(false);
    expect(requests).toHaveLength(2);
    await edit('Corrected title');
    expect(host.textContent).not.toContain('TOC labels cannot be empty.');
    respond = nativeResponse;
    await click('Save draft');
    expect(heading().value).toBe('Corrected title');
    expect(requests).toHaveLength(3);
});

test.each([
    'conflict',
    'unavailable',
    'wrong-version',
    'wrong-item',
    'regressing-revision',
    'wrong-status',
    'empty-acknowledgement',
    'lost-reply',
])('retains the draft and requires explicit reload/review after %s', async (failure) => {
    respond = async (request) => {
        if (request.method === 'GET') return nativeResponse(request);
        if (failure === 'lost-reply') throw new Error('Synthetic connection loss');
        if (failure === 'conflict')
            return reply({ code: 'toc_revision_conflict', data: { status: 409 } }, 409);
        if (failure === 'unavailable') return reply({}, 503);
        const state = editorState();
        if (failure === 'wrong-version') state.version_id = 12;
        if (failure === 'wrong-item') state.item_id = 24;
        if (failure === 'regressing-revision') state.content_revision = 0;
        if (failure === 'empty-acknowledgement') {
            state.state = 'empty';
            state.draft = null;
            state.can_publish = false;
        }
        return reply(state, failure === 'wrong-status' ? 201 : 200);
    };
    await render();
    await edit('Retained unsaved title');
    await click('Save draft');
    expect(heading().value).toBe('Retained unsaved title');
    expect(heading().closest('fieldset')!.disabled).toBe(true);
    expect(host.textContent).toContain('The update could not be confirmed.');
    expect(host.textContent).not.toContain('Draft saved.');
    expect(requests).toHaveLength(2);
    await act(async () => button('Save draft').click());
    expect(requests).toHaveLength(2);
    await click('Reload stored contents');
    expect(heading().value).toBe('Version 11');
    expect(requests.map((request) => request.method)).toEqual(['GET', 'PUT', 'GET']);
    expect(button('Publish draft').disabled).toBe(false);
});

test.each([
    ['Save draft', 'resolve'],
    ['Save draft', 'reject'],
    ['Publish draft', 'resolve'],
    ['Publish draft', 'reject'],
])('retires %s on input replacement and ignores its obsolete %s', async (action, completion) => {
    const pending = deferred();
    respond = (request) => (request.method === 'GET' ? nativeResponse(request) : pending.promise);
    await render();
    if (action === 'Save draft') await edit('Old draft');
    await click(action);
    const old = requests[1]!;
    const initialCommits = commits.length;
    versions = [{ id: 12, format: 'pdf' }];
    await render();
    expect(old.signal?.aborted).toBe(true);
    expect(commits[initialCommits]).toEqual([]);
    expect(heading().value).toBe('Version 12');
    await act(async () => {
        if (completion === 'resolve') pending.resolve(reply(editorState(11)));
        else pending.reject(new Error('Obsolete failure'));
    });
    expect(heading().value).toBe('Version 12');
    expect(host.textContent).not.toContain('Draft saved.');
    expect(host.textContent).not.toContain('Table of contents published.');
    expect(host.textContent).not.toContain('could not be confirmed');
    expect(button('Publish draft').disabled).toBe(false);
});

test('replaces the same version input snapshot before effects and aborts its old read', async () => {
    const pending = deferred();
    respond = () => pending.promise;
    await render();
    const old = requests[0]!;
    respond = nativeResponse;
    versions = versions.map((version) => ({ ...version }));
    await render();
    expect(old.signal?.aborted).toBe(true);
    expect(requests).toHaveLength(2);
    await act(async () => pending.resolve(reply({ ...editorState(), content_revision: 55 })));
    expect(host.textContent).not.toContain('Revision 55');
    expect(heading().value).toBe('Version 11');
});

test('preserves the selected draft when an unrelated copy or wrapper array changes', async () => {
    await render();
    await edit('Keep this draft');
    versions = [
        versions[0]!,
        { ...versions[1]!, variant_label: 'Other copy changed', is_primary: true },
    ];
    await render();
    expect(heading().value).toBe('Keep this draft');
    expect(button('Save draft').disabled).toBe(false);
    expect(requests).toHaveLength(1);
});

test('read failure has explicit retry and does not become an editable empty draft', async () => {
    respond = async () => reply({}, 503);
    await render();
    expect(
        host.querySelector('input[placeholder="Chapter, article, or section title"]'),
    ).toBeNull();
    expect(host.textContent).toContain('The contents could not be loaded safely.');
    expect(host.textContent).not.toContain('No headings have been extracted');
    respond = nativeResponse;
    await click('Reload stored contents');
    expect(heading().value).toBe('Version 11');
    expect(requests).toHaveLength(2);
});

test.each(['read', 'save'])(
    'native nonce refusal during %s requires page reload without refresh/replay',
    async (stage) => {
        const nonceReply = reply({ code: 'rest_cookie_invalid_nonce', data: { status: 403 } }, 403);
        respond = (request) =>
            stage === 'read' || request.method !== 'GET'
                ? Promise.resolve(nonceReply)
                : nativeResponse(request);
        await render();
        if (stage === 'save') {
            await edit('Draft');
            await click('Save draft');
        }
        expect(host.textContent).toContain('Your editing session changed.');
        expect(button('Reload page')).toBeDefined();
        expect(
            host.querySelector('input[placeholder="Chapter, article, or section title"]'),
        ).toBeNull();
        expect(requests).toHaveLength(stage === 'read' ? 1 : 2);
    },
);

test.each(['read', 'save', 'publish'])(
    'an observed account mismatch retires pending %s work and cannot revive when globals revert',
    async (stage) => {
        const pending = deferred();
        respond = (request) =>
            stage === 'read' || request.method !== 'GET'
                ? pending.promise
                : nativeResponse(request);
        await render();
        if (stage !== 'read') {
            if (stage === 'save') await edit('Private draft');
            await click(stage === 'save' ? 'Save draft' : 'Publish draft');
        }
        const old = requests.at(-1)!;
        window.freeLibrarySettings = { ...window.freeLibrarySettings!, user_id: 18 };
        await render();
        expect(old.signal?.aborted).toBe(true);
        window.freeLibrarySettings = { ...window.freeLibrarySettings!, user_id: 17 };
        await render();
        await act(async () => pending.resolve(reply(editorState())));
        expect(host.textContent).toContain('Your editing session changed.');
        expect(requests).toHaveLength(stage === 'read' ? 1 : 2);
    },
);

test.each(['ready', 'save', 'publish'])(
    'endpoint replacement retires %s and hides the old model in its first commit',
    async (stage) => {
        const pending = deferred();
        respond = (request) =>
            request.method === 'GET' ? nativeResponse(request) : pending.promise;
        await render();
        if (stage !== 'ready') {
            if (stage === 'save') await edit('Old endpoint draft');
            await click(stage === 'save' ? 'Save draft' : 'Publish draft');
        }
        const old = requests.at(-1)!;
        const count = commits.length;
        mockSettings = { ...mockSettings, rest_url: `${window.location.origin}/replacement/` };
        window.freeLibrarySettings = {
            ...window.freeLibrarySettings!,
            rest_url: mockSettings.rest_url,
        };
        await render();
        expect(commits[count]).toEqual([]);
        expect(requests.at(-1)!.url.pathname).toBe('/replacement/tocs/versions/11');
        expect(heading().value).toBe('Version 11');
        expect(old.signal?.aborted).toBe(true);
        await act(async () => pending.resolve(reply(editorState())));
        expect(host.textContent).not.toContain('could not be confirmed');
        expect(host.textContent).not.toContain('Draft saved.');
    },
);

test('admits native empty revision zero and permits the first explicit draft save', async () => {
    respond = async (request) =>
        request.method === 'GET'
            ? reply({
                  ...editorState(),
                  content_revision: 0,
                  state: 'empty',
                  draft: null,
                  can_publish: false,
              })
            : nativeResponse(request);
    await render();
    expect(host.textContent).toContain('Revision 0');
    await click('Add top-level entry');
    await edit('New chapter');
    await click('Save draft');
    expect(requests[1]!.body?.expected_revision).toBe(0);
    expect(host.textContent).toContain('Revision 1');
    expect(host.textContent).toContain('Draft saved.');
});

test('StrictMode old mount completion and post-unmount completion cannot alter successor state', async () => {
    const pending = deferred();
    respond = (request) => (requests.length === 1 ? pending.promise : nativeResponse(request));
    await act(async () =>
        root.render(
            <StrictMode>
                <Owner />
            </StrictMode>,
        ),
    );
    expect(requests).toHaveLength(2);
    expect(requests[0]!.signal?.aborted).toBe(true);
    await act(async () => pending.resolve(reply({ ...editorState(), content_revision: 55 })));
    expect(host.textContent).not.toContain('Revision 55');
    const command = deferred();
    respond = (request) => (request.method === 'PUT' ? command.promise : nativeResponse(request));
    await edit('Leaving draft');
    await click('Save draft');
    const active = requests.at(-1)!;
    act(() => root.unmount());
    closed = true;
    expect(active.signal?.aborted).toBe(true);
    await act(async () => command.resolve(reply(editorState())));
    expect(host.textContent).toBe('');
});

test('a credit linked to an author with no typed name shows the author name, and can be cleared', async () => {
    respond = async (request) => {
        const state = editorState(Number(/\/versions\/(\d+)/.exec(request.url.pathname)?.[1]));
        state.draft!.entries[0]!.contributors = [
            { name: '', role: 'author', author_id: 42, author_name: 'Ada Lovelace' },
        ];
        return reply(state);
    };
    await render();
    const name = host.querySelector<HTMLInputElement>('input[aria-label="Contributor name"]');
    expect(name).not.toBeNull();
    expect(name!.value).toBe('Ada Lovelace');
    // The stand-in is display only: an editor can empty the field.
    await setField(name!, '');
    expect(name!.value).toBe('');
});

import { act, type ReactNode } from 'react';
import { createRoot } from 'react-dom/client';
import { beforeEach, afterEach, expect, it, jest } from '@jest/globals';
import apiFetch from '@wordpress/api-fetch';
import { libraryRestTransport } from '../../../utils/libraryRestTransport';
import VersionTocEditor from '../VersionTocEditor';
import type { VersionTocEditState } from '../types';
import { authorRow } from '../../modals/test-fixtures/bookLookupFixtures';

const mockSettings = {
    is_logged_in: true,
    user_id: 17,
    rest_nonce: 'toc-author-session',
    rest_url: 'http://localhost/wp-json/free-library/v1/',
};
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('@wordpress/api-fetch', () => ({ __esModule: true, default: jest.fn() }));
jest.mock('../../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
jest.mock('../../modals/EditAuthorModal', () => ({ __esModule: true, default: () => null }));
jest.mock('../../Modal', () => ({
    __esModule: true,
    default: ({ isOpen, children }: { isOpen: boolean; children: ReactNode }) =>
        isOpen ? <section data-picker>{children}</section> : null,
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const originalSettings = window.freeLibrarySettings;
beforeEach(() => {
    window.freeLibrarySettings = { ...originalSettings, ...mockSettings } as NonNullable<
        typeof originalSettings
    >;
});
afterEach(() => {
    window.freeLibrarySettings = originalSettings;
});
type Call = { path: string; method?: string; signal?: AbortSignal; data?: unknown };
const mockRequests = (respond: (options: Call) => Promise<unknown>) => {
    const api = apiFetch as unknown as jest.Mock<(options: Call) => Promise<unknown>>;
    api.mockReset();
    api.mockImplementation(respond);
    const transport = libraryRestTransport as jest.Mock<typeof libraryRestTransport>;
    transport.mockReset();
    transport.mockImplementation(async (options) => ({
        ok: true,
        status: 200,
        data: await respond(options),
        headers: new Headers(),
    }));
};
const state = (versionId: number): VersionTocEditState => ({
    version_id: versionId,
    item_id: 23,
    content_revision: 1,
    state: 'draft',
    draft: {
        source_kind: 'manual',
        content_hash: 'a'.repeat(64),
        warnings: [],
        entries: [
            {
                id: 'toc_123456789012345678901234',
                label: 'Chapter',
                target: { type: 'pdf', page: 1 },
                children: [],
                contributors: [{ name: '', role: 'author' }],
            },
        ],
    },
    published: null,
    can_publish: true,
    draft_stale: false,
    published_stale: false,
});

it('keeps a pending author search out of a different TOC version, even when entry IDs and revisions coincide', async () => {
    jest.useFakeTimers();
    const original = window.freeLibrarySettings;
    window.freeLibrarySettings = { ...original, ...mockSettings } as NonNullable<typeof original>;
    let resolveOld!: (value: unknown) => void;
    const old = new Promise<unknown>((resolve) => {
        resolveOld = resolve;
    });
    let authorReads = 0;
    const calls: Array<{ path: string; method?: string; signal?: AbortSignal; data?: unknown }> =
        [];
    mockRequests(async (options) => {
        calls.push(options);
        if (options.path.startsWith('authors?')) {
            authorReads += 1;
            return authorReads === 1 ? old : [authorRow('Fresh author', 32)];
        }
        const match = /^tocs\/versions\/(11|12)(?:\?context=edit|\/draft)$/.exec(options.path);
        if (!match) throw new Error('Unexpected synthetic request.');
        return state(Number(match[1]));
    });
    const mount = document.createElement('div');
    document.body.appendChild(mount);
    const root = createRoot(mount);
    const button = (label: string) => {
        const found = Array.from(mount.querySelectorAll('button')).find(
            (node) => node.textContent?.trim() === label,
        );
        if (!found) throw new Error(`Missing button: ${label}`);
        return found;
    };
    const search = async () => {
        await act(async () => button('Link author').click());
        const input = mount.querySelector<HTMLInputElement>('[data-picker] input')!;
        await act(async () => {
            Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
                input,
                'Author',
            );
            input.dispatchEvent(new Event('input', { bubbles: true }));
            jest.advanceTimersByTime(250);
        });
        await act(async () => {
            jest.advanceTimersByTime(250);
        });
    };
    try {
        await act(async () =>
            root.render(
                <VersionTocEditor
                    versions={[
                        { id: 11, format: 'pdf' },
                        { id: 12, format: 'pdf' },
                    ]}
                />,
            ),
        );
        await search();
        const oldRequest = calls.find((call) => call.path.startsWith('authors?'))!;
        const version = mount.querySelector<HTMLSelectElement>('select')!;
        expect(version.value).toBe('11');
        await act(async () => {
            version.value = '12';
            version.dispatchEvent(new Event('change', { bubbles: true }));
        });
        expect(oldRequest.signal?.aborted).toBe(true);
        await act(async () => resolveOld([authorRow('Wrong version author', 31)]));
        expect(mount.querySelector('[data-picker]')).toBeNull();
        expect(mount.textContent).not.toContain('Wrong version author');
        await search();
        const fresh = Array.from(mount.querySelectorAll('button')).find((node) =>
            node.textContent?.startsWith('Fresh author'),
        )!;
        await act(async () => fresh.click());
        await act(async () => button('Save draft').click());
        const saved = calls.find((call) => call.method === 'PUT');
        expect(saved?.path).toBe('tocs/versions/12/draft');
        expect(saved?.data).toMatchObject({
            expected_revision: 1,
            entries: [{ contributors: [{ author_id: 32, name: 'Fresh author' }] }],
        });
    } finally {
        act(() => root.unmount());
        mount.remove();
        window.freeLibrarySettings = original;
        jest.clearAllTimers();
        jest.useRealTimers();
    }
});

it('saves editable nested credits without sending computed author metadata back to the strict draft endpoint', async () => {
    const initial = state(11);
    initial.draft!.entries = [
        {
            id: 'toc_123456789012345678901234',
            label: 'Part',
            kind: 'part',
            target: null,
            reader_path: '/reader/11?toc=part',
            contributors: [
                {
                    name: 'Printed credit',
                    role: 'editor',
                    author_id: 32,
                    display_name: 'Pen name',
                    author_name: 'Canonical author',
                    author_slug: 'canonical-author',
                    author_url: '/authors/canonical-author',
                },
            ],
            children: [
                {
                    id: 'toc_234567890123456789012345',
                    label: 'Chapter',
                    target: { type: 'pdf', page: 7, page_label: 'vii' },
                    reader_path: '/reader/11?toc=chapter',
                    contributors: [
                        {
                            name: '',
                            role: 'author',
                            author_id: 33,
                            author_name: 'Linked identity only',
                            author_slug: 'linked-identity',
                        },
                        { name: 'Display credit', role: 'translator', display_name: '' },
                    ],
                    children: [],
                },
            ],
        },
    ];
    const calls: Array<{ path: string; method?: string; data?: unknown }> = [];
    mockRequests(async (options) => {
        calls.push(options);
        return initial;
    });
    const mount = document.createElement('div');
    document.body.appendChild(mount);
    const root = createRoot(mount);
    try {
        await act(async () =>
            root.render(<VersionTocEditor versions={[{ id: 11, format: 'pdf' }]} />),
        );
        const heading = mount.querySelector<HTMLInputElement>(
            'input[placeholder="Chapter, article, or section title"]',
        )!;
        await act(async () => {
            Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
                heading,
                'Reviewed part',
            );
            heading.dispatchEvent(new Event('input', { bubbles: true }));
        });
        const save = Array.from(mount.querySelectorAll('button')).find(
            (node) => node.textContent?.trim() === 'Save draft',
        )!;
        await act(async () => save.click());
        expect(calls.find((call) => call.method === 'PUT')).toMatchObject({
            path: 'tocs/versions/11/draft',
            method: 'PUT',
            data: {
                expected_revision: 1,
                source_kind: 'manual',
                warnings: [],
                entries: [
                    {
                        id: 'toc_123456789012345678901234',
                        label: 'Reviewed part',
                        kind: 'part',
                        target: null,
                        contributors: [
                            {
                                name: 'Printed credit',
                                role: 'editor',
                                author_id: 32,
                                display_name: 'Pen name',
                            },
                        ],
                        children: [
                            {
                                id: 'toc_234567890123456789012345',
                                label: 'Chapter',
                                target: { type: 'pdf', page: 7, page_label: 'vii' },
                                contributors: [
                                    { name: '', role: 'author', author_id: 33 },
                                    {
                                        name: 'Display credit',
                                        role: 'translator',
                                        display_name: '',
                                    },
                                ],
                                children: [],
                            },
                        ],
                    },
                ],
            },
        });
        expect(initial.draft!.entries[0]!.contributors![0]!.author_name).toBe('Canonical author');
        expect(initial.draft!.entries[0]!.children[0]!.contributors![0]!.author_name).toBe(
            'Linked identity only',
        );
    } finally {
        act(() => root.unmount());
        mount.remove();
    }
});

it.each([
    ['Save draft', 'resolve'],
    ['Save draft', 'reject'],
    ['Publish draft', 'resolve'],
    ['Publish draft', 'reject'],
])(
    'ignores an obsolete %s completion (%s) after the available version changes',
    async (operation, outcome) => {
        let resolveOld!: (value: unknown) => void;
        let rejectOld!: (reason: Error) => void;
        const pending = new Promise<unknown>((resolve, reject) => {
            resolveOld = resolve;
            rejectOld = reject;
        });
        mockRequests(async (options) => {
            if (options.method && options.method !== 'GET') return pending;
            const current = state(options.path.includes('/12?') ? 12 : 11);
            current.draft!.entries[0]!.label = `Version ${current.version_id}`;
            return current;
        });
        const mount = document.createElement('div');
        document.body.appendChild(mount);
        const root = createRoot(mount);
        const heading = () =>
            mount.querySelector<HTMLInputElement>(
                'input[placeholder="Chapter, article, or section title"]',
            )!;
        try {
            await act(async () =>
                root.render(
                    <VersionTocEditor
                        versions={[
                            { id: 11, format: 'pdf' },
                            { id: 12, format: 'pdf' },
                        ]}
                    />,
                ),
            );
            if (operation === 'Save draft') {
                await act(async () => {
                    Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value')!.set!.call(
                        heading(),
                        'Edited old version',
                    );
                    heading().dispatchEvent(new Event('input', { bubbles: true }));
                });
            }
            const action = Array.from(mount.querySelectorAll('button')).find(
                (node) => node.textContent?.trim() === operation,
            )!;
            await act(async () => action.click());
            await act(async () =>
                root.render(<VersionTocEditor versions={[{ id: 12, format: 'pdf' }]} />),
            );
            expect(heading().value).toBe('Version 12');
            await act(async () => {
                if (outcome === 'resolve') resolveOld(state(11));
                else rejectOld(new Error('Obsolete write failed'));
            });
            expect(mount.querySelector('select')!.value).toBe('12');
            expect(heading().value).toBe('Version 12');
            expect(mount.textContent).not.toContain('Obsolete write failed');
            expect(mount.textContent).not.toContain('Draft saved.');
            expect(mount.textContent).not.toContain('Table of contents published.');
            const publish = Array.from(mount.querySelectorAll('button')).find(
                (node) => node.textContent?.trim() === 'Publish draft',
            )!;
            expect(publish.disabled).toBe(false);
        } finally {
            act(() => root.unmount());
            mount.remove();
        }
    },
);

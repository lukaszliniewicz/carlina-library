import { act, type ReactNode, useState } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, describe, expect, it, jest } from '@jest/globals';
import { libraryRestTransport } from '../../../utils/libraryRestTransport';
import MergeAuthorsModal from '../MergeAuthorsModal';
import {
    isAuthorMergeResult,
    isConfirmedAuthorMerge,
    readMergeAuthorId,
} from '../../../utils/authorMergeCompletion';

function required<T>(value: T | undefined): T {
    if (value === undefined) throw new Error('Missing MergeAuthorsModal fixture value.');
    return value;
}

const mockNotify = jest.fn<(message: string, kind: string) => void>();
const mockConfirm = jest.fn<() => Promise<boolean>>();
const mockScope = jest.fn<() => boolean>();
const restUrl = `${window.location.origin}/wp-json/free-library/v1/`;
const mockSettings = {
    is_logged_in: true,
    user_id: 17,
    rest_nonce: 'merge-session',
    rest_url: restUrl,
};
const originalSettings = window.freeLibrarySettings;
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../utils/libraryRestTransport', () => ({ libraryRestTransport: jest.fn() }));
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ notify: mockNotify, confirm: mockConfirm }),
}));
jest.mock('../../Modal', () => ({
    __esModule: true,
    default: ({
        isOpen,
        onClose,
        children,
    }: {
        isOpen: boolean;
        onClose: () => void;
        children: ReactNode;
    }) =>
        isOpen ? (
            <section>
                <button type="button" onClick={onClose}>
                    Close merge
                </button>
                {children}
            </section>
        ) : null,
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
const requestMock =
    jest.fn<(options: Parameters<typeof libraryRestTransport>[0]) => Promise<unknown>>();
const transportMock = jest.mocked(libraryRestTransport);
const httpReply = (data: unknown, status = 200) => ({
    ok: status >= 200 && status < 300,
    status,
    data,
    headers: { get: () => null },
});
const mockTransport = async (options: Parameters<typeof libraryRestTransport>[0]) => {
    try {
        return httpReply(await requestMock(options));
    } catch (error: unknown) {
        if (
            typeof error === 'object' &&
            error !== null &&
            'data' in error &&
            typeof error.data === 'object' &&
            error.data !== null &&
            'status' in error.data &&
            typeof error.data.status === 'number'
        )
            return httpReply(error, error.data.status);
        throw error;
    }
};
const refreshed = jest.fn<() => void>();
const closed = jest.fn<() => void>();
const choices = [
    { id: '11', name: 'Primary', author_type: 'person' },
    { id: '12', name: 'Source one', author_type: 'person' },
    { id: '13', name: 'Source two', author_type: 'person' },
];
let root: Root;
let mount: HTMLDivElement;

const committedError = () => ({
    code: 'author_merge_completion_incomplete',
    data: {
        status: 500,
        authors_merged: true,
        primary_author_id: 11,
        merged_author_ids: [12, 13],
    },
});

function Harness({ authors = choices }: { authors?: typeof choices }) {
    const [open, setOpen] = useState(true);
    return (
        <MergeAuthorsModal
            isOpen={open}
            authorsToMerge={authors}
            onSuccess={refreshed}
            isCurrentScope={mockScope}
            onClose={() => {
                closed();
                setOpen(false);
            }}
        />
    );
}

function render(authors = choices): void {
    act(() => root.render(<Harness authors={authors} />));
    const first = mount.querySelector<HTMLInputElement>('input[type="radio"]');
    if (!first) throw new Error('Missing primary-author choice.');
    act(() => first.click());
}

function mergeButton(): HTMLButtonElement {
    const button = [...mount.querySelectorAll('button')].find((entry) =>
        ['Merge Selected', 'Merging...'].includes(entry.textContent ?? ''),
    );
    if (!button) throw new Error('Missing merge action.');
    return button;
}

const pending = () => {
    let resolve!: (value: unknown) => void;
    const promise = new Promise<unknown>((accept) => {
        resolve = accept;
    });
    return { promise, resolve };
};
const drift = (kind: string) => {
    window.freeLibrarySettings = {
        ...window.freeLibrarySettings!,
        ...(kind === 'principal'
            ? { user_id: 18 }
            : kind === 'endpoint'
              ? { rest_url: `${window.location.origin}/other/wp-json/free-library/v1/` }
              : { rest_nonce: 'replacement-merge-session' }),
    };
};

beforeEach(() => {
    jest.clearAllMocks();
    mockConfirm.mockResolvedValue(true);
    mockScope.mockReset().mockReturnValue(true);
    Object.assign(mockSettings, {
        is_logged_in: true,
        user_id: 17,
        rest_nonce: 'merge-session',
        rest_url: restUrl,
    });
    window.freeLibrarySettings = { ...mockSettings } as NonNullable<
        typeof window.freeLibrarySettings
    >;
    requestMock.mockReset().mockResolvedValue({ primary_author: { id: 11 } });
    transportMock.mockReset().mockImplementation(mockTransport);
    mount = document.createElement('div');
    document.body.append(mount);
    root = createRoot(mount);
});
afterEach(() => {
    act(() => root.unmount());
    mount.remove();
    window.freeLibrarySettings = originalSettings;
});

describe('author merge completion', () => {
    it('reproves caller ownership after confirmation without requiring a rerender', async () => {
        let accept!: (value: boolean) => void;
        mockConfirm.mockReturnValueOnce(
            new Promise<boolean>((resolve) => {
                accept = resolve;
            }),
        );
        render();
        await act(async () => mergeButton().click());
        mockScope.mockReturnValue(false);
        await act(async () => accept(true));
        expect(requestMock).not.toHaveBeenCalled();
        expect(refreshed).not.toHaveBeenCalled();
        expect(closed).not.toHaveBeenCalled();
    });

    it('does not apply a dispatched completion after caller ownership retires', async () => {
        const write = pending();
        requestMock.mockReturnValueOnce(write.promise);
        render();
        await act(async () => mergeButton().click());
        mockScope.mockReturnValue(false);
        await act(async () => write.resolve({ primary_author: { id: 11 } }));
        expect(requestMock).toHaveBeenCalledTimes(1);
        expect(refreshed).not.toHaveBeenCalled();
        expect(closed).not.toHaveBeenCalled();
    });

    it('ignores modal dismissal and disables Cancel while a merge is in flight', async () => {
        const write = pending();
        requestMock.mockReturnValueOnce(write.promise);
        render();
        await act(async () => mergeButton().click());
        const close = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'Close merge',
        );
        const cancel = Array.from(mount.querySelectorAll('button')).find(
            (button) => button.textContent === 'Cancel',
        );
        expect(close).toBeDefined();
        expect(cancel?.disabled).toBe(true);
        await act(async () => close?.click());
        expect(closed).not.toHaveBeenCalled();
        await act(async () => write.resolve({ primary_author: { id: 11 } }));
        expect(closed).toHaveBeenCalledTimes(1);
    });

    it('a throwing caller guard fails closed before confirmation or dispatch', async () => {
        mockScope.mockImplementation(() => {
            throw new Error('Unavailable owner.');
        });
        render();
        await act(async () => mergeButton().click());
        expect(mockConfirm).not.toHaveBeenCalled();
        expect(requestMock).not.toHaveBeenCalled();
        expect(refreshed).not.toHaveBeenCalled();
    });

    it.each(['principal', 'nonce', 'endpoint', 'close'])(
        'does not dispatch an old confirmation after %s changes',
        async (kind) => {
            let accept!: (value: boolean) => void;
            mockConfirm.mockReturnValueOnce(
                new Promise<boolean>((resolve) => {
                    accept = resolve;
                }),
            );
            render();
            await act(async () => mergeButton().click());
            if (kind === 'close') {
                act(() => root.render(null));
                render();
            } else drift(kind);
            await act(async () => accept(true));
            expect(requestMock).not.toHaveBeenCalled();
            expect(refreshed).not.toHaveBeenCalled();
            expect(closed).not.toHaveBeenCalled();
        },
    );

    it.each(['principal', 'nonce', 'endpoint', 'selection', 'close'])(
        'cannot apply a dispatched merge after %s changes',
        async (kind) => {
            const write = pending();
            requestMock.mockReturnValueOnce(write.promise);
            render();
            await act(async () => mergeButton().click());
            expect(requestMock).toHaveBeenCalledTimes(1);
            expect(requestMock.mock.calls[0]?.[0].signal).toBeUndefined();
            if (kind === 'close') {
                act(() => root.render(null));
                render();
            } else if (kind === 'selection')
                render([
                    required(choices[0]),
                    { id: '14', name: 'Replacement', author_type: 'person' },
                ]);
            else drift(kind);
            await act(async () => write.resolve({ primary_author: { id: 11 } }));
            expect(refreshed).not.toHaveBeenCalled();
            expect(closed).not.toHaveBeenCalled();
            expect(mockNotify).not.toHaveBeenCalled();
        },
    );

    it('does not repeat an acknowledged merge when the completion callback fails', async () => {
        refreshed.mockImplementationOnce(() => {
            throw new Error('Private view failure.');
        });
        render();
        await act(async () => mergeButton().click());
        expect(mount.textContent).toContain('the view could not be refreshed');
        expect(mount.textContent).not.toContain('Private view failure');
        await act(async () => mergeButton().click());
        expect(requestMock).toHaveBeenCalledTimes(1);
        expect(closed).not.toHaveBeenCalled();
    });

    it('requires the actual HTTP status to match a committed-incomplete response', async () => {
        transportMock.mockResolvedValueOnce(httpReply(committedError(), 502));
        render();
        await act(async () => mergeButton().click());
        expect(refreshed).not.toHaveBeenCalled();
        expect(closed).not.toHaveBeenCalled();
        expect(mergeButton().disabled).toBe(true);
        expect(mockNotify).not.toHaveBeenCalled();
    });

    it('retires a pending confirmation when the author selection changes', async () => {
        let accept!: (value: boolean) => void;
        mockConfirm.mockReturnValueOnce(
            new Promise<boolean>((resolve) => {
                accept = resolve;
            }),
        );
        render();
        await act(async () => mergeButton().click());
        act(() =>
            root.render(
                <Harness
                    authors={[
                        required(choices[0]),
                        { id: '14', name: 'Replacement', author_type: 'person' },
                    ]}
                />,
            ),
        );
        await act(async () => accept(true));
        expect(requestMock).not.toHaveBeenCalled();
        expect(refreshed).not.toHaveBeenCalled();
        expect(closed).not.toHaveBeenCalled();
    });

    it('blocks a second request after an unconfirmed dispatched merge', async () => {
        requestMock.mockRejectedValueOnce(new Error('Uncertain transport.'));
        render();
        await act(async () => mergeButton().click());
        await act(async () => mergeButton().click());
        expect(requestMock).toHaveBeenCalledTimes(1);
        expect(refreshed).not.toHaveBeenCalled();
        expect(closed).not.toHaveBeenCalled();
    });

    it('does not apply a malformed successful response', async () => {
        requestMock.mockResolvedValueOnce({});
        render();
        await act(async () => mergeButton().click());
        expect(refreshed).not.toHaveBeenCalled();
        expect(closed).not.toHaveBeenCalled();
    });

    it.each([false, true])(
        'refreshes and closes once after confirmed merge (incomplete=%s)',
        async (incomplete) => {
            if (incomplete) requestMock.mockRejectedValueOnce(committedError());
            render();
            await act(async () => mergeButton().click());
            expect(requestMock).toHaveBeenCalledTimes(1);
            expect(requestMock).toHaveBeenCalledWith({
                restUrl,
                headers: { 'X-WP-Nonce': 'merge-session' },
                path: 'authors/merge',
                method: 'POST',
                data: { primary_id: 11, merge_ids: [12, 13], make_pseudonyms: true },
            });
            expect(refreshed).toHaveBeenCalledTimes(1);
            expect(closed).toHaveBeenCalledTimes(1);
            expect(mount.querySelector('input[type="radio"]')).toBeNull();
            const notice = expect.stringContaining('Authors were merged');
            expect(mockNotify.mock.calls).toEqual(incomplete ? [[notice, 'info']] : []);
        },
    );

    it('does not treat a mismatched persisted identity as this merge', async () => {
        requestMock.mockRejectedValueOnce({
            ...committedError(),
            data: { ...committedError().data, primary_author_id: 99 },
        });
        render();
        await act(async () => mergeButton().click());
        expect(refreshed).not.toHaveBeenCalled();
        expect(closed).not.toHaveBeenCalled();
        expect(mount.textContent).toContain('The merge could not be confirmed.');
        expect(requestMock).toHaveBeenCalledTimes(1);
    });

    it('admits only one confirmation and request while confirmation is pending', async () => {
        let accept: (value: boolean) => void = () => {
            throw new Error('Confirmation not armed.');
        };
        mockConfirm.mockImplementationOnce(
            () =>
                new Promise<boolean>((resolve) => {
                    accept = resolve;
                }),
        );
        render();
        await act(async () => {
            mergeButton().click();
            mergeButton().click();
        });
        expect(mockConfirm).toHaveBeenCalledTimes(1);
        expect(requestMock).not.toHaveBeenCalled();
        expect(
            [...mount.querySelectorAll<HTMLInputElement>('input')].every((input) => input.disabled),
        ).toBe(true);
        await act(async () => accept(true));
        expect(requestMock).toHaveBeenCalledTimes(1);
        expect(refreshed).toHaveBeenCalledTimes(1);
    });

    it('does not submit a declined confirmation or invalid selected identity', async () => {
        mockConfirm.mockResolvedValueOnce(false);
        render();
        await act(async () => mergeButton().click());
        expect(requestMock).not.toHaveBeenCalled();
        act(() =>
            root.render(
                <Harness authors={[required(choices[0]), { ...required(choices[1]), id: '0' }]} />,
            ),
        );
        expect(mergeButton().disabled).toBe(true);
        expect(refreshed).not.toHaveBeenCalled();
    });
});

describe('finite committed-merge identity', () => {
    it('requires an exact native primary acknowledgement for an ordinary success', () => {
        expect(
            isAuthorMergeResult({ primary_author: { id: 11 }, external_references: null }, 11),
        ).toBe(true);
        expect(isAuthorMergeResult({ primary_author: { id: '11' } }, 11)).toBe(true);
        for (const value of [
            null,
            [],
            {},
            { primary_author: null },
            { primary_author: { id: '011' } },
            { primary_author: { id: ' 11' } },
            { primary_author: { id: true } },
            { primary_author: { id: 12 } },
        ])
            expect(isAuthorMergeResult(value, 11)).toBe(false);
        expect(isAuthorMergeResult({ primary_author: { id: 0 } }, 0)).toBe(false);
    });

    it('accepts only the exact confirmed primary and complete ordered source set', () => {
        expect(isConfirmedAuthorMerge(committedError(), 11, [12, 13])).toBe(true);
        for (const data of [
            { status: '500' },
            { status: 400 },
            { authors_merged: 1 },
            { authors_merged: false },
            { primary_author_id: '11' },
            { primary_author_id: 99 },
            { merged_author_ids: [12] },
            { merged_author_ids: [12, 12] },
            { merged_author_ids: [13, 12] },
            { merged_author_ids: ['12', '13'] },
            { merged_author_ids: [12, 99] },
            { merged_author_ids: new Array(2) },
            { transaction_outcome: 'unknown' },
        ]) {
            expect(
                isConfirmedAuthorMerge(
                    { ...committedError(), data: { ...committedError().data, ...data } },
                    11,
                    [12, 13],
                ),
            ).toBe(false);
        }
        for (const error of [
            null,
            [],
            { data: committedError().data },
            { ...committedError(), code: 'author_merge_failed' },
            { ...committedError(), data: [] },
        ]) {
            expect(isConfirmedAuthorMerge(error, 11, [12, 13])).toBe(false);
        }
        expect(isConfirmedAuthorMerge(committedError(), 11, [12, 12])).toBe(false);
        expect(isConfirmedAuthorMerge(committedError(), 11, [11, 13])).toBe(false);
        expect(isConfirmedAuthorMerge(committedError(), 11, [])).toBe(false);
        expect(isConfirmedAuthorMerge(committedError(), Number.NaN, [12, 13])).toBe(false);
    });

    it('uses semantic warning surface and text tokens for the pseudonym explanation', () => {
        render();
        const checkbox = mount.querySelector<HTMLInputElement>('#merge-save-pseudonyms');
        expect(checkbox).not.toBeNull();
        const panel = checkbox!.closest('label')!.parentElement!;
        expect(panel.className).toContain('fl-bg-warning-surface');
        expect(panel.className).toContain('fl-border-border');
        expect(panel.className).not.toMatch(/\bbg-yellow-\d+\b/);
        expect(panel.className).not.toMatch(/\bborder-yellow-\d+\b/);
        const texts = Array.from(panel.querySelectorAll('span'));
        expect(texts.length).toBeGreaterThan(0);
        for (const text of texts) {
            expect(text.className).toContain('fl-text-warning');
            expect(text.className).not.toContain('fl-text-text');
            expect(text.className).not.toContain('fl-text-muted');
        }
    });

    it('normalizes native decimal IDs without accepting coercible or unsafe values', () => {
        expect(readMergeAuthorId('11')).toBe(11);
        expect(readMergeAuthorId(11)).toBe(11);
        for (const value of [
            0,
            -1,
            1.5,
            null,
            false,
            '01',
            ' 11',
            '1e1',
            '0x11',
            '9007199254740992',
            {},
            [],
        ]) {
            expect(readMergeAuthorId(value)).toBeNull();
        }
    });
});

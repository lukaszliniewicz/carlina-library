import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { useLibrarySettings } from '../useLibrarySettings';
import type { LibrarySettingsClient } from '../../../services/librarySettings';
import { librarySettingsFixture } from '../test-fixtures/librarySettingsFixtures';

jest.mock('../../../contexts/NotificationsContext', () => {
    const confirm = jest.fn(() => Promise.resolve(true));
    const notify = jest.fn();
    return { useNotifications: () => ({ confirm, notify }), __mock: { confirm, notify } };
});
const notifications = jest.requireMock('../../../contexts/NotificationsContext') as {
    __mock: {
        confirm: jest.Mock<(options?: unknown) => Promise<boolean>>;
        notify: jest.Mock;
    };
};

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let root: Root;
let host: HTMLDivElement;
let latest: ReturnType<typeof useLibrarySettings> | null = null;
let client: LibrarySettingsClient;
const isCurrent = () => true;
const Probe = ({ presentationDirty }: { presentationDirty: boolean }) => {
    latest = useLibrarySettings(client, isCurrent, presentationDirty);
    return null;
};
const render = async (presentationDirty = false) =>
    act(async () => root.render(<Probe presentationDirty={presentationDirty} />));
const flush = async () =>
    act(async () => {
        for (let turn = 0; turn < 8; turn++) await Promise.resolve();
    });
const submit = () =>
    act(async () => {
        void latest!.save({ preventDefault() {} } as React.FormEvent);
        for (let turn = 0; turn < 8; turn++) await Promise.resolve();
    });

beforeEach(async () => {
    notifications.__mock.confirm.mockReset().mockResolvedValue(true);
    notifications.__mock.notify.mockReset();
    client = {
        isCurrent: () => true,
        getSnapshot: jest.fn(async () => librarySettingsFixture()),
        save: jest.fn(async () => librarySettingsFixture()),
        connectGoogle: jest.fn(async () => ''),
        disconnectGoogle: jest.fn(async () => librarySettingsFixture()),
        migrateGoogle: jest.fn(async () => librarySettingsFixture()),
        generateKey: jest.fn(async () => librarySettingsFixture()),
        revealKey: jest.fn(async () => ''),
    };
    latest = null;
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

test.each([
    ['settings_busy', 409],
    ['settings_lock_unavailable', 503],
    ['localization_not_ready', 409],
    ['encryption_key_invalid', 409],
])('a %s refusal keeps the draft retryable without review', async (code, status) => {
    await render();
    act(() => latest!.change('bp_bio_field_name', '17'));
    jest.mocked(client.save).mockRejectedValueOnce(
        Object.assign(new Error(`Refused: ${code}`), { code, status }),
    );
    await submit();
    expect(latest!.reviewRequired).toBe(false);
    expect(latest!.error).toBe(`Refused: ${code}`);
});

test.each(['settings_revision_conflict', 'settings_update_failed'])(
    'a %s answer still requires review before another write',
    async (code) => {
        await render();
        act(() => latest!.change('bp_bio_field_name', '17'));
        jest.mocked(client.save).mockRejectedValueOnce(
            Object.assign(new Error(`Refused: ${code}`), { code, status: 409 }),
        );
        await submit();
        expect(latest!.reviewRequired).toBe(true);
    },
);

test('reload does not ask to discard a presentation-only draft', async () => {
    await render(true);
    notifications.__mock.confirm.mockClear();
    await act(async () => latest!.reload());
    await flush();
    expect(notifications.__mock.confirm).not.toHaveBeenCalled();
    expect(jest.mocked(client.getSnapshot)).toHaveBeenCalledTimes(2);
});

test('reload still asks before discarding a settings draft', async () => {
    await render();
    act(() => latest!.change('bp_bio_field_name', '17'));
    notifications.__mock.confirm.mockClear().mockResolvedValueOnce(false);
    await act(async () => latest!.reload());
    await flush();
    expect(notifications.__mock.confirm).toHaveBeenCalledTimes(1);
    expect(jest.mocked(client.getSnapshot)).toHaveBeenCalledTimes(1);
});

test('what is stored beside the form does not make it out of date, and leaves what was typed', async () => {
    await render();
    act(() => latest!.change('bp_bio_field_name', '17'));
    const now = librarySettingsFixture();
    now.revision = 'a later one';
    now.values.gdrive_only_uploads = !now.values.gdrive_only_uploads;
    jest.mocked(client.getSnapshot).mockResolvedValueOnce(now);
    await act(async () => latest!.catchUp());
    await submit();
    expect(client.save).toHaveBeenCalledWith({
        expected_revision: 'a later one',
        changes: { bp_bio_field_name: '17' },
        clear_secrets: [],
    });
    // Without an answer everything stays as it was.
    jest.mocked(client.getSnapshot).mockRejectedValueOnce(new Error('gone'));
    act(() => latest!.change('bp_bio_field_name', '18'));
    await act(async () => latest!.catchUp());
    expect(latest!.draft?.bp_bio_field_name).toBe('18');
    // It is said, and nothing is sent under a number that is out of date, until it could be read.
    expect(latest!.behind).toBe('failed');
    jest.mocked(client.save).mockClear();
    await submit();
    expect(client.save).not.toHaveBeenCalled();
    jest.mocked(client.getSnapshot).mockResolvedValueOnce({ ...now, revision: 'the latest' });
    await act(async () => latest!.catchUp());
    expect(latest!.behind).toBe('');
    await submit();
    expect(client.save).toHaveBeenCalledWith(
        expect.objectContaining({
            expected_revision: 'the latest',
            changes: { bp_bio_field_name: '18' },
        }),
    );
});

test('of two readings only the later one counts, in whatever order they come back', async () => {
    await render();
    act(() => latest!.change('bp_bio_field_name', '17'));
    const [first, second] = ['first', 'second'].map((revision, index) => {
        const data = librarySettingsFixture();
        data.revision = revision;
        data.values.gdrive_only_uploads = index === 0;
        return data;
    });
    const waiting: ((data: typeof first) => void)[] = [];
    jest.mocked(client.getSnapshot).mockImplementation(
        () => new Promise((resolve) => waiting.push(resolve as (typeof waiting)[number])),
    );
    await act(async () => {
        void latest!.catchUp();
        void latest!.catchUp();
    });
    await act(async () => waiting[1]!(second));
    await act(async () => waiting[0]!(first));
    expect(latest!.snapshot?.revision).toBe('second');
    await submit();
    // What the readings brought is not taken for something that was typed.
    expect(client.save).toHaveBeenCalledWith({
        expected_revision: 'second',
        changes: { bp_bio_field_name: '17' },
        clear_secrets: [],
    });
});

test('a reading waits for a command that is under way', async () => {
    await render();
    act(() => latest!.change('bp_bio_field_name', '17'));
    let answer: (data: ReturnType<typeof librarySettingsFixture>) => void = () => {};
    jest.mocked(client.save).mockImplementationOnce(
        () => new Promise((resolve) => (answer = resolve)),
    );
    await submit();
    const reads = jest.mocked(client.getSnapshot).mock.calls.length;
    await act(async () => latest!.catchUp());
    expect(client.getSnapshot).toHaveBeenCalledTimes(reads);
    const later = { ...librarySettingsFixture(), revision: 'after both' };
    jest.mocked(client.getSnapshot).mockResolvedValueOnce(later);
    await act(async () => answer(librarySettingsFixture()));
    await flush();
    expect(client.getSnapshot).toHaveBeenCalledTimes(reads + 1);
    expect(latest!.snapshot?.revision).toBe('after both');
    expect(latest!.behind).toBe('');
});

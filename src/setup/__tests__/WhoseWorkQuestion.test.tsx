import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import type { Presented } from '../../components/manage/WhoseWork';
import { WhoseWorkQuestion } from '../wizard/WhoseWorkQuestion';

const mockSnapshot = jest.fn<(signal?: AbortSignal) => Promise<unknown>>();
const mockSave = jest.fn<(command: unknown) => Promise<unknown>>();
jest.mock('../../services/librarySettings', () => ({
    createLibrarySettingsClient: () => ({ getSnapshot: mockSnapshot, save: mockSave }),
    librarySettingsErrorMessage: () => 'It could not be read.',
}));
jest.mock('../../contexts/SettingsContext', () => ({
    useSettings: () => ({ rest_url: 'http://localhost/wp-json/free-library/v1/', rest_nonce: 'n' }),
}));
jest.mock('../../utils/managementSession', () => ({ validateManagementBootstrap: () => ({}) }));
jest.mock('../../components/manage/WhoseWork', () => ({
    __esModule: true,
    NOBODY: { id: 0, name: '' },
    default: ({
        value,
        disabled,
        onChange,
    }: {
        value: Presented;
        disabled: boolean;
        onChange: (next: Presented) => void;
    }) => (
        <button disabled={disabled} onClick={() => onChange({ id: 0, name: 'Ben Two' })}>
            {value.name || 'Nobody'}
        </button>
    ),
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let root: Root;
let host: HTMLDivElement;
const settings = (person: Presented) => ({
    revision: 'a'.repeat(64),
    values: { presented_person: person },
});
const field = () => host.querySelector('button')!;
const show = () => act(async () => root.render(<WhoseWorkQuestion />));

beforeEach(() => {
    mockSnapshot.mockReset();
    mockSave.mockReset();
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});

test('whoever was named already is shown, and can be changed', async () => {
    mockSnapshot.mockResolvedValue(settings({ id: 4, name: 'Anna One' }));
    await show();
    expect([field().textContent, field().disabled]).toEqual(['Anna One', false]);
    mockSave.mockResolvedValueOnce(settings({ id: 9, name: 'Ben Two' }));
    await act(async () => field().click());
    expect(mockSave).toHaveBeenCalledWith({
        expected_revision: 'a'.repeat(64),
        changes: { presented_person: { id: 0, name: 'Ben Two' } },
        clear_secrets: [],
    });
    expect(field().textContent).toBe('Ben Two');
});

test('settings that cannot be read are said, and the question stays', async () => {
    mockSnapshot.mockRejectedValueOnce(new Error('offline'));
    await show();
    expect(host.querySelector('[role="alert"]')?.textContent).toBe('It could not be read.');
    expect(field().disabled).toBe(false);
});

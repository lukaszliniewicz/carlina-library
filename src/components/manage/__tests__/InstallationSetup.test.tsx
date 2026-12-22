/** Which of the two setup screens somebody gets first. */
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { keepAnswers, noAnswers } from '../../../setup/wizard/answers';
import InstallationSetup from '../InstallationSetup';

let mockSettings: Record<string, unknown>;
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
const mockConfirm = jest.fn<() => Promise<boolean>>();
jest.mock('../../../contexts/NotificationsContext', () => ({
    useNotifications: () => ({ confirm: () => mockConfirm() }),
}));
jest.mock('../../../setup/SetupAssistant', () => ({
    SetupAssistant: ({ onUnsaved }: { onUnsaved: (unsaved: boolean) => void }) => (
        <button onClick={() => onUnsaved(true)}>Write</button>
    ),
    SetupBootstrapError: () => <p>No connection</p>,
}));
jest.mock('../../../setup/wizard/GuidedSetup', () => ({
    GuidedSetup: ({ onAdvanced }: { onAdvanced: () => void }) => (
        <button onClick={onAdvanced}>Advanced setup</button>
    ),
}));

const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;
const open = async ({ guided = true, offered = false } = {}) => {
    mockSettings = {
        rest_url: `${window.location.origin}/wp-json/free-library/v1/`,
        rest_nonce: 'synthetic-nonce',
        is_logged_in: true,
        user_id: 9,
        can_manage_settings: true,
        setup_offered: offered,
        guided_setup: guided,
        setup_css_url: 'http://localhost/setup.css',
    };
    root = createRoot(host);
    await act(async () => root.render(<InstallationSetup />));
    const shown = [...host.querySelectorAll('button')].map((each) => each.textContent);
    return shown;
};
const close = () => act(async () => root.unmount());

beforeEach(() => {
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    window.sessionStorage.clear();
    mockConfirm.mockReset().mockResolvedValue(true);
    host = document.body.appendChild(document.createElement('div'));
});
afterEach(async () => {
    await close();
    host.remove();
});

test('a new library is guided, and the full screen is one press away and back', async () => {
    expect(await open({ offered: true })).toEqual(['Advanced setup']);
    await act(async () => host.querySelector('button')!.click());
    expect(host.querySelector('button')?.textContent).toBe('Guided setup');
    await act(async () => host.querySelector('button')!.click());
    expect(host.querySelector('button')?.textContent).toBe('Advanced setup');
});

test('a library that is set up opens the full screen, unless a guided setup is under way', async () => {
    expect(await open()).toEqual(['Guided setup']);
    await close();
    keepAnswers({ ...noAnswers(), kind: 'personal_vault' }, 'apply');
    expect(await open()).toEqual(['Advanced setup']);
});

test('where the server does not allow it, nobody is guided', async () => {
    keepAnswers({ ...noAnswers(), kind: 'personal_vault' }, 'apply');
    expect(await open({ guided: false })).toEqual([]);
});

test('text that was not saved is not lost without a question', async () => {
    const press = (name: string) =>
        act(async () =>
            [...host.querySelectorAll('button')].find((each) => each.textContent === name)!.click(),
        );
    await open();
    await act(async () => {
        host.querySelector('link')!.dispatchEvent(new Event('load'));
    });
    await press('Write');
    mockConfirm.mockResolvedValueOnce(false);
    await press('Guided setup');
    expect(host.textContent).toContain('Write');
    await press('Guided setup');
    expect(host.textContent).toBe('Advanced setup');
    expect(mockConfirm).toHaveBeenCalledTimes(2);
});

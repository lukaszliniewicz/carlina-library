/** Which of the two setup screens somebody gets first. */
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import { keepAnswers, noAnswers } from '../../../setup/wizard/answers';
import InstallationSetup from '../InstallationSetup';

let mockSettings: Record<string, unknown>;
jest.mock('../../../contexts/SettingsContext', () => ({ useSettings: () => mockSettings }));
jest.mock('../../../setup/SetupAssistant', () => ({
    SetupAssistant: () => null,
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
const open = async (status: string, profile = 'neutral', offered = false) => {
    mockSettings = {
        rest_url: `${window.location.origin}/wp-json/free-library/v1/`,
        rest_nonce: 'synthetic-nonce',
        is_logged_in: true,
        user_id: 9,
        can_manage_settings: true,
        setup_offered: offered,
        installation: { setup_status: status, compatibility_profile: profile },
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
    host = document.body.appendChild(document.createElement('div'));
});
afterEach(async () => {
    await close();
    host.remove();
});

test('a new library is guided, and the full screen is one press away and back', async () => {
    expect(await open('legacy', 'legacy', true)).toEqual(['Advanced setup']);
    await act(async () => host.querySelector('button')!.click());
    expect(host.querySelector('button')?.textContent).toBe('Guided setup');
    await act(async () => host.querySelector('button')!.click());
    expect(host.querySelector('button')?.textContent).toBe('Advanced setup');
});

test('a library that is set up opens the full screen, unless a guided setup is under way', async () => {
    expect(await open('configured')).toEqual(['Guided setup']);
    await close();
    keepAnswers({ ...noAnswers(), kind: 'personal_vault' }, 'apply');
    expect(await open('configured')).toEqual(['Advanced setup']);
});

test('a library that runs with the settings of its host is never guided', async () => {
    keepAnswers({ ...noAnswers(), kind: 'personal_vault' }, 'apply');
    expect(await open('configured', 'iarf')).toEqual([]);
    await close();
    expect(await open('legacy', 'legacy')).toEqual([]);
});

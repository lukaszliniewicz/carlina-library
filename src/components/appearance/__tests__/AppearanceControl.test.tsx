import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, expect, jest, test } from '@jest/globals';
import AppearanceControl from '../AppearanceControl';

jest.mock('../../../display/DisplayControl', () => ({ __esModule: true, default: () => null }));
jest.mock('../../../display/useLibraryDisplay', () => ({
    useLibraryDisplay: () => ({ preference: {}, setPreference: () => undefined }),
}));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

let host: HTMLDivElement | null = null;

afterEach(() => {
    host?.remove();
    host = null;
    delete window.IARFAppearanceV1;
});

function renderWith(persistence: 'available' | 'consent-required' | 'unavailable' | 'denied') {
    window.IARFAppearanceV1 = {
        version: '1.0.0',
        owner: 'free-library',
        scope: 'products',
        getState: () => ({ preference: 'system', mode: 'light', persistence, revision: 1 }),
        setPreference: () => true,
        subscribe: () => () => undefined,
    };
    host = document.createElement('div');
    document.body.append(host);
    const root = createRoot(host);
    act(() => root.render(<AppearanceControl />));
    return host.querySelector('.iarf-appearance-status')?.textContent ?? '';
}

test('a site that denies storage says so instead of asking for cookies (LIB-R-737)', () => {
    const status = renderWith('denied');
    expect(status).toContain('This site does not keep appearance choices.');
    expect(status).not.toContain('Allow Usability');
});

test('consent-required still asks for the preference cookies', () => {
    expect(renderWith('consent-required')).toContain('Allow Usability & UI Preferences cookies');
});

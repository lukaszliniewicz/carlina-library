import { act } from 'react';
import { createRoot, type Root } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import LanguagePicker from '../LanguagePicker';

let mockLanguages: unknown;
jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => ({ iso_languages: mockLanguages }),
}));
(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;
let host: HTMLDivElement, root: Root;
const change = jest.fn<(value: string) => void>();
beforeEach(() => {
    change.mockReset();
    mockLanguages = { en: 'English', de: 'German' };
    host = document.createElement('div');
    document.body.append(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
});
const render = async (value: string, includeMultilingual = false) => {
    await act(async () =>
        root.render(
            <LanguagePicker
                value={value}
                onChange={change}
                includeMultilingual={includeMultilingual}
            />,
        ),
    );
    const select = host.querySelector('select');
    if (!select) throw new Error('Missing language selector.');
    return select;
};
test.each(['en-GB', 'zh-Hant', 'English', 'unknown-provider-value'])(
    'displays the exact imported/stored %s without changing it or selecting an unrelated language',
    async (value) => {
        const select = await render(value);
        expect(select.value).toBe(value);
        expect(select.selectedOptions[0]?.textContent).toBe(value);
        expect(change).not.toHaveBeenCalled();
        select.value = 'de';
        await act(async () => select.dispatchEvent(new Event('change', { bubbles: true })));
        expect(change).toHaveBeenCalledWith('de');
    },
);
test('uses native labels for known values and retains the multilingual choice', async () => {
    expect((await render('en')).selectedOptions[0]?.textContent).toBe('English');
    expect((await render('mul')).selectedOptions[0]?.textContent).toBe(
        'Multiple languages (listed in document details)',
    );
    const blank = await render('', true);
    expect(blank.value).toBe('');
    expect(Array.from(blank.options).some((option) => option.value === 'mul')).toBe(true);
    expect(change).not.toHaveBeenCalled();
});
test.each([null, [], 'serialized registry', { en: {}, de: 0, fr: '', pl: 'Polish' }])(
    'does not crash or hide the current value for an unavailable registry %j',
    async (registry) => {
        mockLanguages = registry;
        const select = await render('en-US');
        expect(select.value).toBe('en-US');
        expect(select.selectedOptions[0]?.textContent).toBe('en-US');
        expect(change).not.toHaveBeenCalled();
    },
);

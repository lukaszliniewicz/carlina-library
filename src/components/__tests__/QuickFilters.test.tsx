import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { afterEach, beforeEach, expect, jest, test } from '@jest/globals';
import QuickFilters from '../QuickFilters';
import { getCachedApiResponse } from '../../services/apiCache';
import type { CatalogueFilterState } from '../../utils/catalogueMetadata';

jest.mock('../../services/apiCache', () => ({ getCachedApiResponse: jest.fn() }));
jest.mock('../Icon', () => ({ __esModule: true, default: () => null }));

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

const presetState = {
    schema_version: 1,
    revision: 'a'.repeat(64),
    enabled: true,
    filters: [
        { label: 'Books', icon: '', params: { type: 'book' } },
        { label: 'German', icon: '', params: { language: 'de' } },
        { label: 'German books', icon: '', params: { type: 'book', language: 'de' } },
        { label: 'Everything', icon: '', params: {} },
    ],
};
const baseFilters: CatalogueFilterState = {
    keyword: '',
    searchIn: 'all',
    viewMode: 'default',
    sortBy: 'date_created',
    sortOrder: 'desc',
    category: '',
    type: '',
    language: '',
    authors: '',
    contentLanguage: 'en',
    includeRecommendations: false,
    drafts: '',
    whose: '',
};
let host: HTMLDivElement;
let root: ReturnType<typeof createRoot>;
const onApplyParams = jest.fn<(params: Record<string, string> | null) => void>();
const render = async (filters: CatalogueFilterState) =>
    act(async () => {
        root.render(<QuickFilters filters={filters} onApplyParams={onApplyParams} />);
        await Promise.resolve();
    });
const pill = (label: string) => {
    const value = [...host.querySelectorAll('button')].find(
        (node) => node.textContent?.trim() === label,
    );
    if (!value) throw new Error(`Missing quick filter: ${label}`);
    return value;
};

beforeEach(() => {
    jest.mocked(getCachedApiResponse).mockResolvedValue(presetState);
    host = document.createElement('div');
    document.body.appendChild(host);
    root = createRoot(host);
});
afterEach(() => {
    act(() => root.unmount());
    host.remove();
    jest.clearAllMocks();
});

test('a pill is pressed while the catalogue filters match it and released when they change elsewhere', async () => {
    await render({ ...baseFilters, type: 'book' });
    expect(pill('Books').getAttribute('aria-pressed')).toBe('true');
    expect(pill('German').getAttribute('aria-pressed')).toBe('false');

    // Clearing the filters elsewhere (the filter panel, a URL change or Back)
    // releases the pill; it no longer describes the list.
    await render(baseFilters);
    expect(pill('Books').getAttribute('aria-pressed')).toBe('false');
});

test('clicking a pressed pill clears it and an unpressed pill applies its preset', async () => {
    await render({ ...baseFilters, type: 'book' });
    act(() => pill('Books').click());
    expect(onApplyParams).toHaveBeenLastCalledWith(null);

    act(() => pill('German').click());
    expect(onApplyParams).toHaveBeenLastCalledWith({ language: 'de' });
});

test('presses only the most specific matching pill and never an empty preset', async () => {
    await render({ ...baseFilters, type: 'book', language: 'de' });
    expect(pill('German books').getAttribute('aria-pressed')).toBe('true');
    expect(pill('Books').getAttribute('aria-pressed')).toBe('false');
    expect(pill('German').getAttribute('aria-pressed')).toBe('false');

    await render(baseFilters);
    expect(pill('Everything').getAttribute('aria-pressed')).toBe('false');
    expect(
        [...host.querySelectorAll('button')].filter(
            (node) => node.getAttribute('aria-pressed') === 'true',
        ),
    ).toHaveLength(0);
});

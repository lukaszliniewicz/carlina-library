import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { expect, it, jest } from '@jest/globals';
import FilterPanel from '../FilterPanel';

jest.mock('../AuthorFilter', () => ({ __esModule: true, default: () => null }));
jest.mock('../CategoryFilter', () => ({ __esModule: true, default: () => null }));
jest.mock('../TypeFilter', () => ({ __esModule: true, default: () => null }));
jest.mock('../../Icon', () => ({ __esModule: true, default: () => null }));
let mockUsed: boolean | undefined;
jest.mock('../../../contexts/SettingsContext', () => ({
    useSettings: () => ({ recommendation_settings: { used: mockUsed } }),
}));

it('offers resource-language filtering without any catalogue-text languages', async () => {
    const controls = globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT?: boolean };
    const originalAct = controls.IS_REACT_ACT_ENVIRONMENT;
    controls.IS_REACT_ACT_ENVIRONMENT = true;
    const mount = document.createElement('div');
    document.body.appendChild(mount);
    const root = createRoot(mount);
    const onChange = jest.fn();
    try {
        await act(async () =>
            root.render(
                <FilterPanel
                    showHeading={true}
                    types={[]}
                    facets={{
                        type: [],
                        content_category: [],
                        language: [{ value: 'de', count: 1 }],
                        author: [],
                    }}
                    question=""
                    availability="ready"
                    onRetry={jest.fn()}
                    onClear={jest.fn()}
                    metadataStatus="ready"
                    onRetryMetadata={jest.fn()}
                    filters={{
                        type: '',
                        category: '',
                        language: '',
                        authors: '',
                        contentLanguage: 'en',
                        includeRecommendations: false,
                        drafts: '',
                    }}
                    onChange={onChange}
                    isRecommendationView={false}
                />,
            ),
        );
        expect(mount.textContent).toContain('Resource language');
        expect(mount.textContent).not.toContain('Catalogue display');
        const select = mount.querySelector('select') as HTMLSelectElement;
        expect(Array.from(select.options).map((option) => option.value)).toEqual(['', 'de']);
        await act(async () => {
            select.value = 'de';
            select.dispatchEvent(new Event('change', { bubbles: true }));
        });
        expect(onChange).toHaveBeenCalledWith('language', 'de');
        expect(mount.textContent).not.toContain('Drafts');
    } finally {
        act(() => root.unmount());
        mount.remove();
        if (originalAct === undefined) delete controls.IS_REACT_ACT_ENVIRONMENT;
        else controls.IS_REACT_ACT_ENVIRONMENT = originalAct;
    }
});

it('offers recommendations only where the library has them', async () => {
    const { renderToStaticMarkup } = await import('react-dom/server');
    const panel = () =>
        renderToStaticMarkup(
            <FilterPanel
                showHeading={false}
                types={[]}
                facets={null}
                question=""
                availability="ready"
                onRetry={jest.fn()}
                onClear={jest.fn()}
                metadataStatus="ready"
                onRetryMetadata={jest.fn()}
                filters={{
                    type: '',
                    category: '',
                    language: '',
                    authors: '',
                    contentLanguage: 'en',
                    includeRecommendations: false,
                    drafts: '',
                }}
                onChange={jest.fn()}
                isRecommendationView={false}
            />,
        );
    mockUsed = undefined;
    expect(panel()).toContain('Recommendations');
    mockUsed = true;
    expect(panel()).toContain('Recommendations');
    mockUsed = false;
    expect(panel()).not.toContain('Recommendations');
});

it('says that it asks for the filters without taking room for it', async () => {
    const { renderToStaticMarkup } = await import('react-dom/server');
    const status = (availability: 'loading' | 'unavailable') => {
        const mount = document.createElement('div');
        mount.innerHTML = renderToStaticMarkup(
            <FilterPanel
                showHeading={false}
                types={[]}
                facets={null}
                question=""
                availability={availability}
                onRetry={jest.fn()}
                onClear={jest.fn()}
                metadataStatus="ready"
                onRetryMetadata={jest.fn()}
                filters={{
                    type: '',
                    category: '',
                    language: '',
                    authors: '',
                    contentLanguage: 'en',
                    includeRecommendations: false,
                    drafts: '',
                }}
                onChange={jest.fn()}
                isRecommendationView={false}
            />,
        );
        return mount.querySelector('[role="status"]')!;
    };
    expect(status('loading').textContent).toBe('Checking available filters…');
    expect(status('loading').className).toBe('sr-only');
    expect(status('unavailable').className).not.toContain('sr-only');
});

import { expect, test } from '@jest/globals';
import { applyCatalogueQuickFilter } from '../catalogueQuickFilter';
import type { CatalogueFilterState } from '../catalogueMetadata';

const previous: CatalogueFilterState = {
    keyword: 'belief',
    searchIn: 'title',
    viewMode: 'compact',
    sortBy: 'title',
    sortOrder: 'asc',
    category: 'old-category',
    type: 'video',
    language: 'de',
    authors: '7',
    contentLanguage: 'en',
    includeRecommendations: true,
    drafts: '',
    whose: '',
};

test('clearing a quick filter resets structural fields and keeps presentation intent', () => {
    expect(applyCatalogueQuickFilter(previous, null)).toEqual({
        ...previous,
        keyword: '',
        category: '',
        type: '',
        language: '',
        authors: '',
    });
    expect(previous.type).toBe('video');
});

test('admits known string fields without executing or discarding unknown configuration', () => {
    const params: Record<string, string> = JSON.parse(
        '{"type":"book","keyword":"religion","contentLanguage":"de","custom":"kept","__proto__":"kept"}',
    );
    const result = applyCatalogueQuickFilter(previous, params);
    expect(result).toEqual({
        ...previous,
        type: 'book',
        category: '',
        language: '',
        authors: '',
        keyword: 'religion',
        contentLanguage: 'de',
    });
    expect(Object.getPrototypeOf(result)).toBe(Object.prototype);
    expect(params.custom).toBe('kept');
    expect(Object.hasOwn(params, '__proto__')).toBe(true);
});

test.each(['', '0', 'false', 'FALSE', 'False'])(
    'the explicit false string %p does not enable recommendations',
    (value) => {
        expect(
            applyCatalogueQuickFilter(previous, { includeRecommendations: value })
                .includeRecommendations,
        ).toBe(false);
    },
);
test.each(['1', 'true', 'TRUE', 'yes'])(
    'the nonempty true string %p enables recommendations',
    (value) => {
        expect(
            applyCatalogueQuickFilter(
                { ...previous, includeRecommendations: false },
                { includeRecommendations: value },
            ).includeRecommendations,
        ).toBe(true);
    },
);
test.each([
    ['compact', 'compact'],
    ['default', 'default'],
    ['wide', 'default'],
    ['', 'default'],
])('view %p has the finite catalogue value %p', (value, expected) => {
    expect(applyCatalogueQuickFilter(previous, { viewMode: value }).viewMode).toBe(expected);
});

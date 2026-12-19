import { expect, test } from '@jest/globals';
import { getEditorialRecommendation, getRecommendationDestination } from '../recommendations';
const primary = {
    version_role: 'main',
    readiness_status: 'ready',
    is_primary: true,
    source_type: 'url',
    url: 'https://provider.example/course',
};
const course = (assets: unknown) => ({
    is_recommendation: true,
    terms: { type: [{ slug: 'course' }] },
    assets,
});

test('uses the unique current primary instead of earlier alternative or historical sources', () => {
    const item = {
        ...course([
            { ...primary, is_primary: false, url: 'https://provider.example/alternate' },
            primary,
        ]),
        versions: [{ ...primary, url: 'https://provider.example/history', superseded_by: 2 }],
        subtitles: [{ ...primary, version_role: 'subtitle' }],
    };
    expect(getRecommendationDestination(item)).toMatchObject({ url: primary.url, isCourse: true });
});
test.each(
    [
        [],
        [primary, primary],
        [{ ...primary, is_primary: false }],
        [{ ...primary, source_type: 'local_file' }],
        [{ ...primary, version_role: undefined }],
        [{ ...primary, version_role: 'subtitle' }],
        [{ ...primary, readiness_status: 'processing' }],
        [{ ...primary, is_primary: {} }],
    ].map((assets) => ({ assets })),
)('holds absent, ambiguous or malformed course destinations', ({ assets }) => {
    expect(getRecommendationDestination(course(assets))).toBeNull();
});
test.each([
    '',
    'javascript:alert(1)',
    '//provider.example/course',
    '/resource',
    'https://user:pass@provider.example/course',
    'https://provider.example/has space',
    null,
    undefined,
    {},
])('does not repair a missing or unsafe emitted URL', (url) => {
    expect(
        getRecommendationDestination(course([{ ...primary, url, source_value: primary.url }])),
    ).toBeNull();
});
test('never revives history, flat aliases or an attribution URL as the destination', () => {
    const item = {
        ...course([]),
        versions: [primary],
        files: [primary],
        source_url: primary.url,
        recommendation_kind: 'editorial',
        recommendation: { kind: 'editorial', provider_url: primary.url },
    };
    expect(getRecommendationDestination(item)).toBeNull();
    expect(getRecommendationDestination({ ...item, assets: undefined })).toBeNull();
    expect(
        getRecommendationDestination(
            course([
                {
                    role: 'main',
                    readiness: 'ready',
                    is_primary: true,
                    source_type: 'url',
                    url: primary.url,
                },
            ]),
        ),
    ).toBeNull();
});
test.each([false, '0', 'false'])(
    'does not reinterpret an ordinary item as a recommendation',
    (isRecommendation) => {
        expect(
            getRecommendationDestination({
                ...course([primary]),
                is_recommendation: isRecommendation,
            }),
        ).toBeNull();
    },
);
test('retains one ordinary unmarked canonical main and finite native primary markers', () => {
    expect(
        getRecommendationDestination({
            is_recommendation: 1,
            assets: [{ ...primary, is_primary: false }],
        }),
    ).toMatchObject({ url: primary.url, isCourse: false });
    expect(
        getRecommendationDestination(
            course([{ ...primary, is_primary: '1', url: 'http://provider.example/learn' }]),
        ),
    ).toMatchObject({ url: 'http://provider.example/learn' });
});
test('preserves exact emitted signed URI bytes and validates consumed type metadata', () => {
    const url = 'https://provider.example:443/resource?media_cap=synthetic%2Bcap&name=%2f';
    expect(getRecommendationDestination(course([{ ...primary, url }]))?.url).toBe(url);
    for (const terms of [false, { type: false }, { type: [{}] }])
        expect(getRecommendationDestination({ ...course([primary]), terms })).toBeNull();
});
test('contains malformed public attribution and withholds an unsafe provider link', () => {
    const item = {
        is_recommendation: true,
        recommendation_kind: 'editorial',
        recommendation: {
            kind: 'editorial',
            provider_name: 'Publisher',
            provider_url: 'javascript:bad',
        },
    };
    expect(getEditorialRecommendation(item)).toEqual({
        kind: 'editorial',
        provider_name: 'Publisher',
    });
    expect(
        getEditorialRecommendation({
            ...item,
            recommendation: { ...item.recommendation, label: {} },
        }),
    ).toBeNull();
    expect(getEditorialRecommendation(null)).toBeNull();
});

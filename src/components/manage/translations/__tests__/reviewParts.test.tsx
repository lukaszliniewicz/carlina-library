import { expect, test } from '@jest/globals';
import { countWords } from '../reviewParts';
import { hasWork, startLanguage } from '../reviewContext';
import type { ReviewCounts, ReviewSummary } from '../reviewTypes';

const counts = (overrides: Partial<ReviewCounts> = {}): ReviewCounts => ({
    missing: 0,
    to_review: 0,
    reviewed: 0,
    source_changed: 0,
    has_draft: 0,
    submitted: 0,
    suggestions: 0,
    ...overrides,
});

test.each(['to_review', 'missing', 'submitted', 'source_changed'] as const)(
    '%s still counts as work',
    (state) => {
        const waiting = counts({ [state]: 1 });
        expect(hasWork(waiting)).toBe(true);
        expect(countWords(waiting, 1, false)).not.toContain('Nothing left to review.');
    },
);

test('nothing is left only when every waiting state is empty', () => {
    const settled = counts({ reviewed: 4 });
    expect(hasWork(settled)).toBe(false);
    expect(countWords(settled, 4, false)).toContain('Nothing left to review.');
});

test('the start opens a language with only untranslated rows over an idle one', () => {
    const summary = {
        owner: 'library',
        label: 'Library',
        features: [],
        languages: [
            {
                language: 'en',
                role: 'reviewer',
                kinds: [
                    { kind: 'item', label: 'Items', opens: 'editor', total: 0, counts: counts() },
                ],
            },
            {
                language: 'de',
                role: 'reviewer',
                kinds: [
                    {
                        kind: 'item',
                        label: 'Items',
                        opens: 'editor',
                        total: 1,
                        counts: counts({ missing: 1 }),
                    },
                ],
            },
        ],
    } as unknown as ReviewSummary;
    expect(startLanguage(summary, 'pl')).toBe('de');
});

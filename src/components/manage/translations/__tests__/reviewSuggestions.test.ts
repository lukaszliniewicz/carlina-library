import { expect, test } from '@jest/globals';
import { waitingBeyond } from '../reviewSuggestions';

const suggestion = (id: number, key: string, state = 'open') =>
    ({ id, key, state, text: 'Poprawka' }) as never;

test('an open suggestion whose passage is gone is not counted as shown', () => {
    const item = {
        passages: [{ key: 'title' }] as never,
        suggestions: [suggestion(1, 'title'), suggestion(2, 'description')],
        suggestion_count: 2,
    };
    expect(waitingBeyond(item)).toBe(1);
});

test('every open suggestion beside a passage is shown', () => {
    const item = {
        passages: [{ key: 'title' }, { key: 'description' }] as never,
        suggestions: [suggestion(1, 'title'), suggestion(2, 'description')],
        suggestion_count: 2,
    };
    expect(waitingBeyond(item)).toBe(0);
});

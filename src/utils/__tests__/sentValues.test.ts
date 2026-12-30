/* @jest-environment node */
import { expect, test } from '@jest/globals';
import { createSentValues } from '../sentValues';

test('a late answer is no news, and the same value from somewhere else later is', () => {
    const sent = createSentValues();
    for (const value of ['a', 'ab', 'abc']) sent.add(value);
    // The form draws the first two at once, and the last one later.
    expect(sent.isAnswer('ab')).toBe(true);
    expect(sent.isAnswer('a')).toBe(false);
    expect(sent.isAnswer('other')).toBe(false);
    expect(sent.isAnswer('abc')).toBe(true);
    expect(sent.isAnswer('abc')).toBe(false);
});

test('a letter that is typed and taken away again has answers of its own', () => {
    const sent = createSentValues();
    for (const value of ['a', 'ab', 'a']) sent.add(value);
    expect(['a', 'ab', 'a'].map((value) => sent.isAnswer(value))).toEqual([true, true, true]);
    expect(sent.isAnswer('ab')).toBe(false);
});

import { describe, expect, it } from '@jest/globals';
import { joinWords } from '../tinyasr';

describe('joinWords', () => {
    it('puts spaces between words, except where a word belongs to the one before', () => {
        expect(joinWords([{ text: 'Good' }, { text: 'morning.' }])).toBe('Good morning.');
        expect(joinWords([{ text: '私' }, { text: 'は', join: true }])).toBe('私は');
        expect(joinWords([])).toBe('');
    });

    it('takes away the dots of an open end, and no others', () => {
        expect(joinWords([{ text: 'Wait...' }, { text: 'and' }, { text: 'think...' }])).toBe(
            'Wait... and think',
        );
        expect(joinWords([{ text: 'Done.' }])).toBe('Done.');
    });
});

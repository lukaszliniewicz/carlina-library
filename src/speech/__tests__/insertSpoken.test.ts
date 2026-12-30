import { describe, expect, it } from '@jest/globals';
import { spokenPiece } from '../insertSpoken';

const insertSpoken = (value: string, at: number, spoken: string) => {
    const { text, cursor } = spokenPiece(value.slice(0, at), value.slice(at), spoken);
    return { value: `${value.slice(0, at)}${text}${value.slice(at)}`, cursor: at + cursor };
};

describe('spokenPiece', () => {
    it('puts what was said where the cursor is, with the spaces it needs', () => {
        expect(insertSpoken('One three', 3, 'two')).toEqual({ value: 'One two three', cursor: 7 });
        expect(insertSpoken('One  three', 4, 'two')).toEqual({ value: 'One two three', cursor: 7 });
        expect(insertSpoken('', 0, ' Hello. ')).toEqual({ value: 'Hello.', cursor: 6 });
        expect(insertSpoken('First.\n', 7, 'Second.').value).toBe('First.\nSecond.');
    });

    it('leaves no space before a full stop that is there already', () => {
        expect(insertSpoken('I agree.', 7, 'with her').value).toBe('I agree with her.');
    });

    it('goes into brackets and quotation marks without a space, and before them with one', () => {
        expect(insertSpoken('()', 1, 'Hello').value).toBe('(Hello)');
        expect(insertSpoken('Read (chapter two)', 5, 'the note').value).toBe(
            'Read the note (chapter two)',
        );
        expect(insertSpoken('She said “”', 10, 'yes').value).toBe('She said “yes”');
        expect(insertSpoken('Er sagte „“', 10, 'ja').value).toBe('Er sagte „ja“');
        expect(insertSpoken('„Ja“', 4, 'sagte er').value).toBe('„Ja“ sagte er');
        expect(insertSpoken('"He said “hello”"', 16, 'again').value).toBe(
            '"He said “hello” again"',
        );
        expect(insertSpoken('"Er sagte „ja“"', 14, 'dazu').value).toBe('"Er sagte „ja“ dazu"');
        expect(insertSpoken('He said ""', 9, 'no').value).toBe('He said "no"');
        expect(insertSpoken('"No"', 4, 'he said').value).toBe('"No" he said');
        expect(insertSpoken('"No"', 0, 'He said').value).toBe('He said "No"');
    });

    it('writes Japanese without spaces', () => {
        expect(insertSpoken('これは本です。', 3, '私の').value).toBe('これは私の本です。');
    });
});

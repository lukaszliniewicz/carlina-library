import { describe, expect, it } from '@jest/globals';
import { insertSpoken } from '../insertSpoken';

describe('insertSpoken', () => {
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
        expect(insertSpoken('He said ""', 9, 'no').value).toBe('He said "no"');
        expect(insertSpoken('"No"', 4, 'he said').value).toBe('"No" he said');
        expect(insertSpoken('"No"', 0, 'He said').value).toBe('He said "No"');
    });

    it('goes between the marks for bold and italic', () => {
        expect(insertSpoken('This is ****', 10, 'important').value).toBe('This is **important**');
        expect(insertSpoken('**Important**', 13, 'for me').value).toBe('**Important** for me');
        expect(insertSpoken('**Important**', 0, 'Very').value).toBe('Very **Important**');
        expect(insertSpoken('* **one**', 9, 'two').value).toBe('* **one** two');
        for (const note of ['*„Wort"*', '**5" pipe**', '*snake_case*'])
            expect(insertSpoken(note, note.length, 'dann').value).toBe(`${note} dann`);
        expect(insertSpoken('*„Wort"*', 7, 'dann').value).toBe('*„Wort" dann*');
        expect(insertSpoken('„*word"*', 8, 'then').value).toBe('„*word"* then');
        expect(insertSpoken('***one* three**', 7, 'two').value).toBe('***one* two three**');
        expect(insertSpoken('***one*', 6, 'two').value).toBe('***one two*');
        expect(insertSpoken('**one *two***', 13, 'three').value).toBe('**one *two*** three');
        expect(insertSpoken('**one *two', 10, 'three').value).toBe('**one *two three');
        expect(insertSpoken('*one **two** four*', 12, 'three').value).toBe(
            '*one **two** three four*',
        );
    });

    it('writes Japanese without spaces', () => {
        expect(insertSpoken('これは本です。', 3, '私の').value).toBe('これは私の本です。');
    });

    it('stays inside the text when the cursor is not', () => {
        expect(insertSpoken('One', 99, 'two').value).toBe('One two');
        expect(insertSpoken('One', -5, 'Two').value).toBe('Two One');
    });
});

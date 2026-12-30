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

    it('writes Japanese without spaces', () => {
        expect(insertSpoken('これは本です。', 3, '私の').value).toBe('これは私の本です。');
    });

    it('stays inside the text when the cursor is not', () => {
        expect(insertSpoken('One', 99, 'two').value).toBe('One two');
        expect(insertSpoken('One', -5, 'Two').value).toBe('Two One');
    });
});

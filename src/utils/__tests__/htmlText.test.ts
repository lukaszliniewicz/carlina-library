import { expect, test } from '@jest/globals';
import { htmlToPlainText } from '../htmlText';

test('reads member HTML as one line of plain text', () => {
    expect(htmlToPlainText('')).toBe('');
    expect(htmlToPlainText('<p>A &amp; B</p><p>Second</p>')).toBe('A & B Second');
    expect(htmlToPlainText('one<br>two')).toBe('one two');
    expect(htmlToPlainText('<strong>Bold</strong> tail')).toBe('Bold tail');
});

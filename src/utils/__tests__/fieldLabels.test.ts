import { describe, expect, jest, test } from '@jest/globals';

jest.mock('@wordpress/i18n', () => ({
    __: (text: string) => `translated:${text}`,
    _x: (text: string, context: string) => `translated:${text}|${context}`,
}));

import { fieldLabel } from '../fieldLabels';

describe('seeded field labels', () => {
    test('translates a stored label that still matches its seed', () => {
        expect(fieldLabel('ISBN')).toBe('translated:ISBN');
        expect(fieldLabel('Publication Date')).toBe('translated:Publication Date');
        expect(fieldLabel('Organizer/Host')).toBe('translated:Organizer/Host');
        expect(fieldLabel('Curriculum')).toBe('translated:Curriculum');
    });

    test('keeps the venue label apart from a reading position', () => {
        expect(fieldLabel('Location')).toBe('translated:Location|venue of an event or course');
    });

    test('matches the seed after surrounding whitespace only', () => {
        expect(fieldLabel('  Pages \n')).toBe('translated:Pages');
    });

    test('keeps a label an editor renamed, byte for byte', () => {
        expect(fieldLabel('Imprint')).toBe('Imprint');
        expect(fieldLabel('Publisher note')).toBe('Publisher note');
        expect(fieldLabel('')).toBe('');
    });

    test('inherited object members are not seed labels', () => {
        for (const stored of ['constructor', 'toString', '__proto__', 'hasOwnProperty']) {
            expect(fieldLabel(stored)).toBe(stored);
        }
    });
});

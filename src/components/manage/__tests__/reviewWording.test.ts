import { expect, test } from '@jest/globals';
import { PLURAL, SINGLE } from '../reviewWording';

test('every single wording entry asks for its own text', () => {
    expect(Object.keys(SINGLE).length).toBeGreaterThan(200);
    for (const [msgid, wording] of Object.entries(SINGLE)) {
        expect(wording()).toBe(msgid);
    }
    expect(SINGLE.Translations()).toBe('Translations');
    expect(SINGLE['Sign in']()).toBe('Sign in');
});

test('plural wording entries answer in the singular and the plural', () => {
    expect(Object.keys(PLURAL).length).toBeGreaterThan(0);
    expect(PLURAL['%d item'](1)).toBe('%d item');
    expect(PLURAL['%d item'](2)).toBe('%d items');
    expect(PLURAL['%d day late'](1)).toBe('%d day late');
    expect(PLURAL['%d day late'](5)).toBe('%d days late');
    for (const wording of Object.values(PLURAL)) {
        expect(typeof wording(1)).toBe('string');
        expect(typeof wording(2)).toBe('string');
    }
});

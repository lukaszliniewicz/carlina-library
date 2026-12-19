import { afterEach, expect, jest, test } from '@jest/globals';
import { day, languageName, own } from '../reviewWords';

afterEach(() => {
    jest.restoreAllMocks();
});

test('language names and dates reuse one Intl object per locale and options', () => {
    const displays = jest.spyOn(Intl, 'DisplayNames');
    const formats = jest.spyOn(Intl, 'DateTimeFormat');
    expect(languageName('pl')).toBe(languageName('pl'));
    expect(day('2026-12-03')).toBe(day('2026-12-03'));
    expect(displays).toHaveBeenCalledTimes(1);
    expect(formats).toHaveBeenCalledTimes(1);
});

test('the waiting-suggestion line does not promise that hidden suggestions will appear', () => {
    for (const count of [1, 2]) {
        expect(own.moreWaiting(count)).toContain('cannot be shown here');
        expect(own.moreWaiting(count)).not.toContain('will show here');
    }
});

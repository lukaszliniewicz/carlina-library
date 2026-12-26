import { expect, test } from '@jest/globals';
import { chapterAt, readChapters, stretchAt } from '../chapters';
import { listeningLocator, listeningPercent, savedSeconds, startFrom } from '../listeningPlace';
import { clockTime, spokenTime, timeLeft } from '../listeningTime';

const three = readChapters([
    { start: 0, title: 'Opening' },
    { start: 600, title: ' Second ' },
    { start: 1200.5, title: '' },
]);

test('keeps chapters in order and drops what makes no sense', () => {
    expect(three.map(({ title }) => title)).toEqual(['Opening', 'Second', '']);
    expect(
        readChapters([
            { start: 0, title: 'A' },
            { start: 0, title: 'at the same second' },
            { start: -4, title: 'before the beginning' },
            { start: Infinity, title: 'never' },
            { start: '30', title: 'no number' },
            { title: 'no start' },
            null,
            { start: 30, title: 7 },
        ]),
    ).toEqual([
        { start: 0, title: 'A' },
        { start: 30, title: '' },
    ]);
    expect(readChapters({ 0: { start: 0 } })).toEqual([]);
});

test('finds the chapter one is in', () => {
    expect([0, 599, 600, 1200, 1200.4, 5000].map((at) => chapterAt(three, at))).toEqual([
        0, 0, 1, 1, 2, 2,
    ]);
    expect(chapterAt([], 12)).toBe(-1);
    expect(chapterAt([{ start: 30, title: 'Late' }], 12)).toBe(-1);
});

test('the slider covers the chapter, the whole recording, or what comes before the first', () => {
    expect(stretchAt(three, 1, 1800)).toEqual({ start: 600, end: 1200.5 });
    expect(stretchAt(three, 2, 1800)).toEqual({ start: 1200.5, end: 1800 });
    expect(stretchAt([], -1, 1800)).toEqual({ start: 0, end: 1800 });
    expect(stretchAt([{ start: 30, title: '' }], -1, 1800)).toEqual({ start: 0, end: 30 });
    // The length is not known yet: the last chapter has none, and nothing runs backwards.
    expect(stretchAt(three, 2, 0)).toEqual({ start: 1200.5, end: 1200.5 });
});

test('says times as players and as people do', () => {
    expect([0, 65, 3605, NaN, -3].map(clockTime)).toEqual([
        '0:00',
        '1:05',
        '1:00:05',
        '0:00',
        '0:00',
    ]);
    expect(spokenTime(3665)).toBe('1 hour 1 minute 5 seconds');
    expect(spokenTime(0)).toBe('0 seconds');
    expect(timeLeft(8040)).toBe('2 h 14 min left');
    expect(timeLeft(61)).toBe('2 min left');
    expect(timeLeft(0)).toBe('0 min left');
});

test('a place goes to the account rounded, and begins anew after the end', () => {
    expect(listeningLocator(12.3456, 3600.04)).toEqual({
        format: 'audio',
        seconds: 12.3,
        duration: 3600,
    });
    expect(listeningLocator(12, 0).duration).toBeNull();
    expect(listeningPercent(900, 3600)).toBe(25);
    expect(listeningPercent(900, 0)).toBe(0);
    expect(startFrom({ format: 'audio', seconds: 900, duration: 3600 })).toBe(900);
    expect(startFrom({ format: 'audio', seconds: 3595, duration: 3600 })).toBe(0);
    expect(startFrom({ format: 'audio', seconds: 3595, duration: null })).toBe(3595);
    expect(startFrom({ page: 4 })).toBe(0);
    expect(savedSeconds({ seconds: -1 })).toBeNull();
    expect(savedSeconds(null)).toBeNull();
});

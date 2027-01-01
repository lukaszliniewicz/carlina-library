import { expect, test } from '@jest/globals';
import { partAddress, partAt, readParts } from '../parts';

const parts = [
    { start: 0, duration: 60.5 },
    { start: 60.5, duration: 30 },
    { start: 90.5, duration: 10 },
];

test('a moment of the whole lies in one file', () => {
    expect([0, 60.4, 60.5, 90.49, 90.5, 500].map((at) => partAt(parts, at))).toEqual([
        0, 0, 1, 1, 2, 2,
    ]);
    expect(partAt([], 500)).toBe(0);
});

test('an address names the file, and stays as it is for a recording of one', () => {
    expect(partAddress('/assets/8?media_cap=1', parts, 1)).toBe('/assets/8?media_cap=1&part=2');
    expect(partAddress('/assets/8', parts, 0)).toBe('/assets/8?part=1');
    expect(partAddress('/assets/8', [], 0)).toBe('/assets/8');
});

test('files that do not follow one another are not played by', () => {
    expect(readParts(parts)).toEqual(parts);
    expect(readParts([parts[0]])).toEqual([]);
    expect(readParts([parts[0], { start: 200, duration: 1 }])).toEqual([]);
    expect(readParts([parts[0], { start: 'x' }])).toEqual([]);
    expect(readParts(null)).toEqual([]);
});

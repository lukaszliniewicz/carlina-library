import { expect, test } from '@jest/globals';
import { act } from 'react';
import { createRoot } from 'react-dom/client';
import { HighlightedText, queryHighlightTerms, searchableText, searchRanges } from '../searchText';

(globalThis as typeof globalThis & { IS_REACT_ACT_ENVIRONMENT: boolean }).IS_REACT_ACT_ENVIRONMENT =
    true;

test.each<[string, string, string[]]>([
    ['Cafe\u0301', 'CAFE', ['Cafe\u0301']],
    ['ﬃ', 'ffi', ['ﬃ']],
    ['co\u00adoperate', 'cooperate', ['co\u00adoperate']],
    ['ab-\r\n \tcd', 'abcd', ['ab-\r\n \tcd']],
    ['ab-\n 7cd', 'abcd', []],
    ['ab-cd', 'abcd', []],
])('folded search in %s keeps original UTF-16 excerpts', (raw, term, excerpts) => {
    expect(searchRanges(raw, [term]).map(({ start, end }) => raw.slice(start, end))).toEqual(
        excerpts,
    );
});

test('supplementary characters and expanded ligatures keep their source boundaries', () => {
    expect(searchRanges('A 🙂 ﬁ A', ['🙂', 'fi'])).toEqual([
        { start: 2, end: 4 },
        { start: 5, end: 6 },
    ]);
});

test('collapsed whitespace retains the full original span', () => {
    expect(searchableText('A\t \nB')).toEqual({
        text: 'a b',
        starts: [0, 1, 4],
        ends: [1, 4, 5],
    });
    expect(searchRanges('A\t \nB', ['a b'])).toEqual([{ start: 0, end: 5 }]);
});

test.each([
    { text: 'text', starts: [], ends: [1, 2, 3, 4] },
    { text: 'text', starts: [0, 1, 2, 3], ends: [] },
])('a missing source boundary emits no invented hit', (mapping) => {
    expect(searchRanges('text', ['te'], mapping)).toEqual([]);
});

test('a missing early mapping does not hide a later complete hit', () => {
    const ends: number[] = [];
    ends[2] = 3;
    expect(searchRanges('a a', ['a'], { text: 'a a', starts: [0, 1, 2], ends })).toEqual([
        { start: 2, end: 3 },
    ]);
});

test.each<[string, string[]]>([
    ['', []],
    ['plain "two words" café', ['plain', 'two words', 'café']],
    ['-omit -"two words" plain "kept words"', ['plain', 'kept words']],
])('query %s keeps only present positive terms', (query, expected) => {
    expect(queryHighlightTerms(query)).toEqual(expected);
});

test('overlapping search terms highlight once and escape source markup', () => {
    const mount = document.createElement('div');
    document.body.appendChild(mount);
    const root = createRoot(mount);
    try {
        act(() => root.render(<HighlightedText text="<b>café</b>" terms={['cafe', 'caf']} />));
        expect(mount.innerHTML).toBe('&lt;b&gt;<mark class="fl-search-mark">café</mark>&lt;/b&gt;');
    } finally {
        act(() => root.unmount());
        mount.remove();
    }
});

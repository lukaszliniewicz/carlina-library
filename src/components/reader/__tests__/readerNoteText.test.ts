/* @jest-environment node */
import { describe, expect, test } from '@jest/globals';
import { getSchema } from '@tiptap/react';
import {
    documentToReaderNote,
    READER_NOTE_PARTS,
    readerNoteToDocument,
} from '../readerNoteDocument';
import {
    getReaderNotePlainText,
    isSameReaderNote,
    readerNoteLinesToPlainText,
    readReaderNote,
    writeReaderNote,
    type ReaderNoteLine,
    type ReaderNoteRun,
} from '../readerNoteText';

const run = (text: string, looks = ''): ReaderNoteRun => ({
    text,
    bold: looks.includes('b'),
    italic: looks.includes('i'),
});
const line = (...runs: ReaderNoteRun[]): ReaderNoteLine => ({ kind: 'text', runs });
const looks = (value: string) =>
    readReaderNote(value).map(({ runs }) =>
        runs.map(({ text, bold, italic }) => [text, `${bold ? 'b' : ''}${italic ? 'i' : ''}`]),
    );

describe('the text of a note', () => {
    test('reads bold and italic, also both at once and one in the other', () => {
        expect(looks('A **bold** and *quiet* word')).toEqual([
            [
                ['A ', ''],
                ['bold', 'b'],
                [' and ', ''],
                ['quiet', 'i'],
                [' word', ''],
            ],
        ]);
        expect(looks('***both***')).toEqual([[['both', 'bi']]]);
        expect(looks('**one *two* three**')).toEqual([
            [
                ['one ', 'b'],
                ['two', 'bi'],
                [' three', 'b'],
            ],
        ]);
        expect(looks('**word **next')).toEqual([
            [
                ['word ', 'b'],
                ['next', ''],
            ],
        ]);
    });

    test('reads old notes as they were read before', () => {
        expect(looks('**a****b**')).toEqual([[['ab', 'b']]]);
        expect(looks('*a**b*')).toEqual([[['ab', 'i']]]);
        expect(looks('D:\\*')).toEqual([[['D:\\*', '']]]);
        const wild = 'C:\\books\\*.*';
        expect(looks(wild)).toEqual([
            [
                ['C:\\books\\', ''],
                ['.', 'i'],
            ],
        ]);
        expect(looks(writeReaderNote(readReaderNote(wild)))).toEqual(looks(wild));
        expect(looks('**a\\**')).toEqual([[['a\\', 'b']]]);
    });

    test('copies a part of a line with the spaces at its ends', () => {
        const part = [
            { kind: 'text' as const, runs: [{ text: ' one ', bold: true, italic: false }] },
        ];
        expect(readerNoteLinesToPlainText(part)).toBe(' one ');
        expect(getReaderNotePlainText(' **one** ')).toBe('one');
    });

    test('leaves stars that do not pair up as they are', () => {
        for (const value of ['2 * 3', 'a ** b', '****', 'five stars *****', '*'])
            expect(looks(value)).toEqual([[[value, '']]]);
        expect(looks('* and **bold**')).toEqual([
            [
                ['* and ', ''],
                ['bold', 'b'],
            ],
        ]);
    });

    test('reads lines of lists, and keeps the number', () => {
        expect(
            readReaderNote('- one\n+ two\n3) three\nend').map(({ kind, number }) => [kind, number]),
        ).toEqual([
            ['bullet', undefined],
            ['bullet', undefined],
            ['number', 3],
            ['text', undefined],
        ]);
        expect(getReaderNotePlainText('**Plan**\r\n- first\r\n2) *second*')).toBe(
            'Plan\n• first\n2. second',
        );
    });

    test('writes a note that nobody formatted as it was', () => {
        for (const value of [
            '',
            'One line',
            'One\nTwo\n\nThree',
            'a_b and `c` and #tag and [x](y)',
            '2 * 3 = 6',
            'C:\\books\\new and \\\\server\\share',
            '-5 degrees, 1984 was a year, 3.5 of 4',
            '- one\n- two\n\n1. first\n2. **second**',
            '24. Dezember\n31. Dezember\n007. James\n12345678901234567890. Long',
            '- one\n  - under it\n\t1. and this',
            'D:\\*',
        ])
            expect(writeReaderNote(readReaderNote(value))).toBe(value);
    });

    test('keeps what only looks like a sign', () => {
        expect(writeReaderNote([line(run('2 * 3 * 4'))])).toBe('2 \\* 3 \\* 4');
        expect(writeReaderNote([line(run('- not a list'))])).toBe('\\- not a list');
        expect(writeReaderNote([line(run('1984. A good year'))])).toBe('1984\\. A good year');
        expect(getReaderNotePlainText('2 \\* 3 \\* 4\n\\- not a list\n1984\\. A good year')).toBe(
            '2 * 3 * 4\n- not a list\n1984. A good year',
        );
    });

    test('drops empty lines and lines of lists at the end', () => {
        expect(
            writeReaderNote([
                line(run('One')),
                { kind: 'bullet', runs: [] },
                line(),
                line(run('  ')),
            ]),
        ).toBe('One');
        expect(writeReaderNote([{ kind: 'bullet', runs: [] }])).toBe('');
        expect(writeReaderNote([line(run('One')), line(), line(run('Two'))])).toBe('One\n\nTwo');
    });

    test('knows the same note when its signs are written in another way', () => {
        expect(isSameReaderNote('+ one\n1) two', '- one\n1. two')).toBe(true);
        expect(isSameReaderNote('one ', 'one')).toBe(true);
        expect(isSameReaderNote('**one**', 'one')).toBe(false);
    });

    test('reads back whatever it writes, for thousands of odd notes', () => {
        // The same notes at every run: a small generator with a fixed start.
        let seed = 20261230;
        const next = (below: number) => {
            seed = (seed * 48271) % 2147483647;
            return seed % below;
        };
        const parts = ['a', ' ', '*', '**', '\\', '- ', '+ ', '1. ', '12) ', '.', 'é本', '"', '\t'];
        const text = () =>
            Array.from({ length: 1 + next(5) }, () => parts[next(parts.length)]).join('');
        const wrong: string[] = [];
        const schema = getSchema(READER_NOTE_PARTS);
        for (let round = 0; round < 12000; round += 1) {
            const lines = Array.from({ length: 1 + next(3) }, (): ReaderNoteLine => {
                const runs = Array.from({ length: 1 + next(3) }, () =>
                    run(text(), ['', 'b', 'i', 'bi'][next(4)]),
                );
                const kind = (['text', 'text', 'bullet', 'number'] as const)[next(4)] ?? 'text';
                return kind === 'number' ? { kind, runs, number: 1 + next(40) } : { kind, runs };
            });
            const written = writeReaderNote([...lines, line(run('end'))]);
            // Through the document of the field as well.
            const shown = schema.nodeFromJSON(readerNoteToDocument(readReaderNote(written)));
            shown.check();
            const again = writeReaderNote(documentToReaderNote(shown.content));
            const words = (all: ReaderNoteLine[]) =>
                JSON.stringify(
                    all.map((one) => [
                        one.kind,
                        // Every character with its looks. Space at the start of a line in a list is not kept.
                        one.runs
                            .flatMap((some) =>
                                [...some.text].map((sign) => `${sign}${+some.bold}${+some.italic}`),
                            )
                            .join('')
                            .replace(one.kind === 'text' ? /^$/ : /^(?:\s00)+/, ''),
                    ]),
                );
            if (
                again !== written ||
                words(readReaderNote(written)) !== words([...lines, line(run('end'))])
            )
                wrong.push(JSON.stringify([lines, written]));
        }
        expect(wrong.slice(0, 3)).toEqual([]);
    });
});

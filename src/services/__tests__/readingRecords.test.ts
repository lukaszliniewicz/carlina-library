import { describe, expect, test } from '@jest/globals';
import {
    readReadingAnnotation,
    readReadingAnnotations,
    readReadingProgress,
    readReadingProgressRecord,
} from '../readingRecords';

const common = () => ({
    id: 9,
    version_id: 0,
    format: '',
    locator: { extension: [false, null] },
    created_at: '',
    updated_at: '',
});
const annotation = () => ({
    ...common(),
    item_id: 0,
    annotation_type: 'note',
    note: null,
    selected_text: '',
    tags: ['topic'],
});
const progress = () => ({
    ...common(),
    item_id: 0,
    progress_percent: 125,
    last_read_at: '',
});

type RecordReader = (value: unknown) => { id: number };
type ListReader = (value: unknown) => Array<{ id: number }>;
const readers: [string, RecordReader, ListReader, () => Record<string, unknown>][] = [
    ['annotation', readReadingAnnotation, readReadingAnnotations, annotation],
    ['progress', readReadingProgressRecord, readReadingProgress, progress],
];

describe.each(readers)('%s records', (_name, readOne, readList, makeRow) => {
    test('preserves the native row, list identity, opaque locator and neutral sentinels', () => {
        const row = makeRow();
        const list = [row];
        expect(readOne(row)).toBe(row);
        expect(readList(list)).toBe(list);
    });

    test.each<[string, unknown]>([
        ['null', null],
        ['missing', undefined],
        ['false', false],
        ['array', []],
        ['empty record', {}],
    ])('refuses a %s singleton through the same shape boundary as a list', (_label, value) => {
        expect(() => readOne(value)).toThrow('Invalid workspace response.');
        expect(() => readList([value])).toThrow('Invalid workspace response.');
    });

    test.each([{ id: 0 }, { id: '9' }, { user_id: 0 }, { version_id: -1 }])(
        'refuses malformed core fields %p',
        (fields) => {
            const row = { ...makeRow(), ...fields };
            expect(() => readOne(row)).toThrow('Invalid workspace response.');
            expect(() => readList([row])).toThrow('Invalid workspace response.');
        },
    );

    test('requires locator presence while retaining opaque null', () => {
        const row = { ...makeRow(), locator: null };
        expect(readOne(row)).toBe(row);
        Reflect.deleteProperty(row, 'locator');
        expect(() => readOne(row)).toThrow('Invalid workspace response.');
    });

    test('keeps empty-list admission and duplicate-identity refusal', () => {
        const empty: unknown[] = [];
        expect(readList(empty)).toBe(empty);
        expect(() => readList([makeRow(), makeRow()])).toThrow('Invalid workspace response.');
        expect(() => readOne(empty)).toThrow('Invalid workspace response.');
    });
});

test('annotation tags and progress percentages retain their separate shape checks', () => {
    expect(() => readReadingAnnotation({ ...annotation(), tags: [null] })).toThrow();
    expect(() =>
        readReadingProgressRecord({ ...progress(), progress_percent: Infinity }),
    ).toThrow();
    const row = progress();
    expect(readReadingProgressRecord(row).progress_percent).toBe(125);
});

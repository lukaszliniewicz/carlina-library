import { expect, test } from '@jest/globals';
import { resolveChronologyFields, sortChildItems } from '../sorting';
import examples from '../../../tests/fixtures/issue-order.json';

test.each(examples.lists)('$name', ({ issues }) => {
    const rows = issues.map(({ id, title, date, volume, number }) => ({
        id,
        title,
        date_display: date,
        part_detail_1: volume,
        part_detail_2: number,
    }));
    const right = rows.map(({ id }) => id);
    const fields = resolveChronologyFields();
    for (const mixed of [[...rows].reverse(), [...rows].sort((a, b) => a.id - b.id)])
        expect(sortChildItems(mixed, 'chronology', 'asc', fields).map(({ id }) => id)).toEqual(
            right,
        );
});

test('a type can leave the volume out', () => {
    expect(resolveChronologyFields({}).volumeField).toBe('volume');
    expect(resolveChronologyFields({ child_sort_volume_field: '' }).volumeField).toBe('');
});

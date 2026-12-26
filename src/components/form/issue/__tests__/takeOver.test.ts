import { expect, test } from '@jest/globals';
import type { ItemFormState } from '../../useItemSave';
import type { IssueRead } from '../issueRead';
import { NOTHING, sharedBy, takeOver, takeOverCategories } from '../takeOver';

const empty = {
    title: '',
    publisher: '',
    identifier_1: '',
    container_title: '',
    language: '',
    tags: '',
    visibility: 'public',
    access_level: 'default',
    is_unlisted: false,
    post_to_activity: true,
    extra_data: {},
} as ItemFormState;
const periodical = (fields: Partial<IssueRead['defaults']> = {}): IssueRead => ({
    periodical: { id: 3, title: 'The Open Door' },
    defaults: {
        publisher: 'Harbour Press',
        identifier_1: '1234-5679',
        container_title: 'The Open Door',
        language_code: 'en',
        language_codes: ['cy'],
        tags: ['letters', 'harbour'],
        categories: [4, 9],
        visibility: 'public',
        access_level: 'members_only',
        is_unlisted: false,
        ...fields,
    },
    suggested_title: '',
    same_number: { total: 0, issues: [] },
});
const first = sharedBy(periodical());

test('an empty form starts with what the periodical has', () => {
    expect(takeOver(empty, NOTHING, first, false)).toEqual({
        ...empty,
        publisher: 'Harbour Press',
        identifier_1: '1234-5679',
        container_title: 'The Open Door',
        language: 'en',
        tags: 'letters, harbour',
        access_level: 'members_only',
        extra_data: { bibliography_language_codes: ['cy'] },
    });
    expect(takeOverCategories([], NOTHING, first)).toEqual([4, 9]);
});

test('what somebody typed or chose stays', () => {
    const typed = {
        ...empty,
        publisher: 'Another Press',
        tags: 'mine',
        visibility: 'private',
        extra_data: { bibliography_language_codes: ['ga'], other: 1 },
    } as ItemFormState;
    expect(takeOver(typed, NOTHING, first, false)).toEqual({
        ...typed,
        identifier_1: '1234-5679',
        container_title: 'The Open Door',
        language: 'en',
        access_level: 'members_only',
        post_to_activity: false,
    });
    expect(takeOverCategories([7], NOTHING, first)).toEqual([7]);
});

test('another periodical replaces what the last one gave, and nothing else', () => {
    const form = { ...takeOver(empty, NOTHING, first, false), container_title: 'The Open Door II' };
    const other = sharedBy(
        periodical({
            publisher: '',
            identifier_1: '9999-9994',
            container_title: 'The Lamp',
            language_code: 'und',
            language_codes: [],
            tags: [],
            categories: [],
            access_level: 'default',
        }),
    );
    expect(takeOver(form, first, other, false)).toEqual({
        ...empty,
        identifier_1: '9999-9994',
        container_title: 'The Open Door II',
        extra_data: { bibliography_language_codes: [] },
    });
    expect(takeOverCategories([9, 4], first, other)).toEqual([]);
});

test('the periodical decides who may see the issue, unless a group does', () => {
    const hidden = sharedBy(periodical({ visibility: 'private', is_unlisted: true }));
    expect(takeOver(empty, NOTHING, hidden, false)).toMatchObject({
        visibility: 'private',
        is_unlisted: true,
        post_to_activity: false,
    });
    const group = { ...empty, visibility: 'private', is_unlisted: true } as ItemFormState;
    expect(takeOver(group, NOTHING, first, true)).toMatchObject({
        visibility: 'private',
        is_unlisted: true,
        access_level: 'default',
        publisher: 'Harbour Press',
    });
});

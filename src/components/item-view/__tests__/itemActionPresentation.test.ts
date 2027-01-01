import { expect, test } from '@jest/globals';
import { readItemActionPresentation, readItemActionState } from '../itemActionPresentation';

const item = () => ({
    id: 11,
    title: 'Synthetic item',
    slug: 'a/b?c',
    permalink: 'https://library.example/item/11?part=a%2Bb',
    content_summary: { readable: true, watchable: false, downloadable: true },
});

test('copies finite native presentation while retaining emitted URLs and opaque fields', () => {
    const value = { ...item(), extra_data: { unowned: ['retained'] } };
    const model = readItemActionPresentation(value);
    value.content_summary.readable = false;
    expect(model.summary.readable).toBe(true);
    expect(model.permalink).toBe('https://library.example/item/11?part=a%2Bb');
    expect(model.slug).toBe('a/b?c');
    expect(value.extra_data).toEqual({ unowned: ['retained'] });
});

test('absent optional hints provide no action, login, visibility or saved-state inference', () => {
    const value = { id: 11, title: 'Metadata only', visibility: null };
    expect(readItemActionPresentation(value)).toEqual({
        id: 11,
        title: 'Metadata only',
        slug: '',
        permalink: '',
        language: '',
        summary: { readable: false, watchable: false, downloadable: false },
    });
    expect(readItemActionPresentation({ ...value, language_code: 'pl' }).language).toBe('pl');
    expect(readItemActionState(value)).toEqual({
        bookmarked: false,
        highlighted: false,
        visibility: '',
    });
});

test.each([
    { id: '11' },
    { id: 0 },
    { id: 1.5 },
    { title: {} },
    { slug: [] },
    { permalink: false },
    { permalink: 'data:text/plain,not-an-item-address' },
    { permalink: 'https://name:password@library.example/item/11' },
    { content_summary: null },
    { content_summary: { readable: 'false', watchable: false, downloadable: true } },
    { content_summary: { readable: false, downloadable: false } },
])('malformed consumed fields %j are unavailable, without partial hints', (fields) => {
    expect(() => readItemActionPresentation({ ...item(), ...fields })).toThrow();
});

test.each([{ is_bookmarked: 'false' }, { is_highlighted: 1 }, { visibility: 'unknown' }])(
    'card-only malformed state %j does not contaminate sidebar presentation',
    (fields) => {
        const value = { ...item(), ...fields };
        expect(() => readItemActionState(value)).toThrow();
        expect(readItemActionPresentation(value).id).toBe(11);
    },
);

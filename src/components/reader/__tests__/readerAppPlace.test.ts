import { expect, jest, test } from '@jest/globals';
import { appPlaceOffer, splitAppPlace, type ReaderAppPlace } from '../readerAppPlace';
import type { ReaderLocationState } from '../readerNavigationTypes';

const page = { kind: 'page', page: 84, percentage: 0.42, device: ' Kobo ', at: '' };
const at = (format: 'pdf' | 'epub', spine?: string[]): ReaderLocationState => ({
    format,
    locator: {},
    progress_percent: 0,
    label: '',
    key: 'k',
    observed_at: 1,
    ...(spine ? { spine } : {}),
});
const contents = [
    { id: '1', label: 'Low tide', locator: { format: 'epub', href: 'two.xhtml' }, children: [] },
];

test('the app place is taken out of the answer and the saved row stays as it was', () => {
    const row = { id: 5, item_id: 7 };
    expect(splitAppPlace(row)).toEqual({ saved: row, appPlace: null });
    expect(splitAppPlace(null)).toEqual({ saved: null, appPlace: null });
    expect(splitAppPlace({ ...row, app_position: null })).toEqual({ saved: row, appPlace: null });
    expect(splitAppPlace({ ...row, app_position: page })).toEqual({
        saved: row,
        appPlace: { kind: 'page', number: 84, percentage: 0.42, device: 'Kobo' },
    });
});

test('an app place without a saved row leaves no row behind', () => {
    expect(splitAppPlace({ app_position: page }).saved).toBeNull();
});

test.each([
    { ...page, kind: 'verse' },
    { ...page, page: 0 },
    { ...page, page: '84' },
    { ...page, percentage: null },
    { ...page, device: 3 },
    'Kobo',
])('a place that makes no sense is no place: %j', (sent) => {
    expect(splitAppPlace({ id: 5, app_position: sent })).toEqual({
        saved: { id: 5 },
        appPlace: null,
    });
});

test('a PDF offers the page and goes there', () => {
    const go = jest.fn();
    const place: ReaderAppPlace = { kind: 'page', number: 84, percentage: 0.42, device: 'Kobo' };
    const offer = appPlaceOffer(place, at('pdf'), [], go);
    expect(offer?.message).toBe('On Kobo you stopped at page 84.');
    expect(offer?.stays).toBe(true);
    const readOn = appPlaceOffer(place, { ...at('pdf'), user_initiated: true }, [], go);
    expect(readOn?.stays).toBe(false);
    offer?.actions?.[0]?.onClick();
    expect(go).toHaveBeenCalledWith({ format: 'pdf', page: 84 });
});

test('an EPUB names the chapter, or how far it is', () => {
    const go = jest.fn();
    const place: ReaderAppPlace = { kind: 'chapter', number: 2, percentage: 0.426, device: '' };
    const spine = ['one.xhtml', 'two.xhtml'];
    const offer = appPlaceOffer(place, at('epub', spine), contents, go);
    expect(offer?.message).toBe('On another device you stopped in “Low tide”.');
    offer?.actions?.[0]?.onClick();
    expect(go).toHaveBeenCalledWith({ format: 'epub', href: 'two.xhtml' });
    expect(appPlaceOffer(place, at('epub', spine), [], go)?.message).toBe(
        'On another device you stopped in another chapter, at 43%.',
    );
});

test('nothing is offered before the book is open, or for a place it does not have', () => {
    const go = jest.fn();
    const place: ReaderAppPlace = { kind: 'chapter', number: 9, percentage: 1, device: 'Kobo' };
    expect(appPlaceOffer(place, null, [], go)).toBeNull();
    expect(appPlaceOffer(place, at('epub'), [], go)).toBeNull();
    expect(appPlaceOffer(place, at('epub', ['one.xhtml']), [], go)).toBeNull();
    expect(appPlaceOffer(place, at('pdf'), [], go)).toBeNull();
});

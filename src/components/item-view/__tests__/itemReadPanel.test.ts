import { expect, it } from '@jest/globals';
import { selectContinueTarget, selectReadCopies, selectReadingLayout } from '../itemReadPanel';
import type { ActionReadingCopy } from '../itemActionFiles';
import type { ReadingProgress } from '../../../services/readingRecords';

const copy = (id: number, overrides: Partial<ActionReadingCopy> = {}): ActionReadingCopy => ({
    id,
    format: 'PDF',
    variant_label: `Copy ${id}`,
    language_code: 'en',
    language_label: 'English',
    is_primary: false,
    machine: null,
    ...overrides,
});
const progress = (versionId: number, percent: number): ReadingProgress => ({
    id: 1,
    item_id: 9,
    version_id: versionId,
    format: 'pdf',
    locator: { type: 'pdf', page: 12 },
    progress_percent: percent,
    last_read_at: '2026-12-01 10:00:00',
    created_at: '2026-12-01 10:00:00',
    updated_at: '2026-12-01 10:00:00',
});

it('puts EPUB before PDF whatever the input order and keeps one tile per format', () => {
    const result = selectReadCopies(
        [copy(1), copy(2, { format: 'EPUB' }), copy(3), copy(4, { format: 'EPUB' })],
        'en',
    );
    expect(result.tiles.map((tile) => tile.id)).toEqual([2, 1]);
    expect(result.others.map((other) => other.id)).toEqual([3, 4]);
});

it('offers one copy of each kind: an EPUB before a Kindle book, a PDF before a DjVu', () => {
    const kindle = [copy(1, { format: 'MOBI', is_primary: true }), copy(2, { format: 'AZW3' })];
    const tiles = (copies: ActionReadingCopy[]) =>
        selectReadCopies(copies, 'en').tiles.map((tile) => tile.id);
    expect(tiles([...kindle, copy(3, { format: 'DjVu' })])).toEqual([2, 3]);
    expect(tiles([...kindle, copy(3, { format: 'DjVu' }), copy(4)])).toEqual([2, 4]);
    expect(tiles([...kindle, copy(5, { format: 'EPUB' })])).toEqual([5]);
});

it('prefers the primary copy in the item language, then any primary, then the item language', () => {
    expect(
        selectReadCopies(
            [
                copy(1, { language_code: 'fr' }),
                copy(2, { is_primary: true, language_code: 'fr' }),
                copy(3, { is_primary: true, language_code: 'en-GB' }),
            ],
            'en',
        ).tiles.map((tile) => tile.id),
    ).toEqual([3]);
    expect(
        selectReadCopies(
            [copy(1, { language_code: 'en' }), copy(2, { is_primary: true, language_code: 'fr' })],
            'en',
        ).tiles.map((tile) => tile.id),
    ).toEqual([2]);
    expect(
        selectReadCopies(
            [copy(1, { language_code: 'fr' }), copy(2, { language_code: 'en' })],
            'en',
        ).tiles.map((tile) => tile.id),
    ).toEqual([2]);
});

it('treats an unknown or missing language as matching rather than skipping the copy', () => {
    expect(
        selectReadCopies(
            [copy(1, { language_code: 'fr' }), copy(2, { language_code: 'und' })],
            'en',
        ).tiles.map((tile) => tile.id),
    ).toEqual([2]);
    expect(selectReadCopies([copy(1, { language_code: 'fr' })], '').tiles).toHaveLength(1);
    expect(selectReadCopies([], 'en')).toEqual({ tiles: [], others: [] });
});

it('continues in the copy the saved place belongs to, even when it is not on a tile', () => {
    const readable = [copy(1, { is_primary: true }), copy(2)];
    const target = selectContinueTarget(progress(2, 41.5), readable);
    expect(target?.copy.id).toBe(2);
    expect(target?.percent).toBe(41.5);
});

it('offers no Continue for a missing place or a copy the reader can no longer open', () => {
    expect(selectContinueTarget(null, [copy(1)])).toBeNull();
    expect(selectContinueTarget(progress(99, 50), [copy(1)])).toBeNull();
});

it('shows the read layout only when the panel has something to render', () => {
    const state = {
        isLoggedIn: false,
        canRead: true,
        hasReadableFiles: false,
        summaryReadable: true,
    };
    // A readable summary without a readable copy must not suppress the sidebar.
    expect(selectReadingLayout(selectReadCopies([], 'en'), state)).toBe(false);
    expect(
        selectReadingLayout(selectReadCopies([copy(1)], 'en'), {
            ...state,
            hasReadableFiles: true,
        }),
    ).toBe(true);
    // A signed-out visitor who cannot read still gets the login prompt.
    expect(selectReadingLayout(selectReadCopies([], 'en'), { ...state, canRead: false })).toBe(
        true,
    );
    // A signed-in member who cannot read keeps the sidebar actions.
    expect(
        selectReadingLayout(selectReadCopies([copy(1)], 'en'), {
            ...state,
            isLoggedIn: true,
            canRead: false,
            hasReadableFiles: true,
        }),
    ).toBe(false);
});

it('clamps a stored percentage to the bar', () => {
    expect(selectContinueTarget(progress(1, 140), [copy(1)])?.percent).toBe(100);
    expect(selectContinueTarget(progress(1, -5), [copy(1)])?.percent).toBe(0);
    expect(selectContinueTarget(progress(1, Number.NaN), [copy(1)])?.percent).toBe(0);
});

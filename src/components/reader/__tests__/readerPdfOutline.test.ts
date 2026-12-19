import { describe, expect, jest, test } from '@jest/globals';
import { resolvePdfOutlineEntries, type PdfOutlineDocument } from '../readerPdfOutline';

const document = (): PdfOutlineDocument => ({
    getDestination: jest.fn<PdfOutlineDocument['getDestination']>().mockResolvedValue(null),
    getPageIndex: jest.fn<PdfOutlineDocument['getPageIndex']>().mockResolvedValue(1),
});

describe('PDF outline destinations', () => {
    test('keeps zero-based indices including the first and last page without a reference lookup', async () => {
        const pdf = document();
        const entries = await resolvePdfOutlineEntries(
            pdf,
            [{ title: ' First ', dest: [0] }, { dest: [4] }],
            5,
        );
        expect(entries).toEqual([
            {
                id: 'pdf-outline-0',
                label: 'First',
                locator: { format: 'pdf', page: 1, page_count: 5 },
                children: [],
            },
            {
                id: 'pdf-outline-1',
                label: 'Page 5',
                locator: { format: 'pdf', page: 5, page_count: 5 },
                children: [],
            },
        ]);
        expect(pdf.getPageIndex).not.toHaveBeenCalled();
    });

    test('resolves named destinations and real SDK references', async () => {
        const getDestination = jest
            .fn<PdfOutlineDocument['getDestination']>()
            .mockResolvedValueOnce([0])
            .mockResolvedValueOnce([{ num: 8, gen: 0 }]);
        const pdf = { ...document(), getDestination };
        const entries = await resolvePdfOutlineEntries(
            pdf,
            [{ dest: 'start' }, { dest: 'chapter' }],
            5,
        );
        expect(entries.map((entry) => entry.locator)).toEqual([
            { format: 'pdf', page: 1, page_count: 5 },
            { format: 'pdf', page: 2, page_count: 5 },
        ]);
        expect(getDestination.mock.calls).toEqual([['start'], ['chapter']]);
        expect(pdf.getPageIndex).toHaveBeenCalledWith({ num: 8, gen: 0 });
    });

    test.each(
        [
            null,
            undefined,
            [],
            [null],
            [false],
            ['0'],
            [-1],
            [0.5],
            [5],
            [Infinity],
            [{}],
            [{ num: 0, gen: 0 }],
            [{ num: 8, gen: -1 }],
        ].map((dest) => ({ dest })),
    )('omits malformed or out-of-document destination $dest', async ({ dest }) => {
        const pdf = document();
        expect(await resolvePdfOutlineEntries(pdf, [{ dest }], 5)).toEqual([]);
        expect(pdf.getPageIndex).not.toHaveBeenCalled();
    });

    test.each([-1, 0.5, 5, NaN, Infinity])(
        'refuses an invalid resolved page index %p',
        async (index) => {
            const pdf = {
                ...document(),
                getPageIndex: jest
                    .fn<PdfOutlineDocument['getPageIndex']>()
                    .mockResolvedValue(index),
            };
            expect(
                await resolvePdfOutlineEntries(pdf, [{ dest: [{ num: 8, gen: 0 }] }], 5),
            ).toEqual([]);
        },
    );

    test('retains a parent and its first usable child when its own destination is absent', async () => {
        const entries = await resolvePdfOutlineEntries(
            document(),
            [{ items: [null, { title: 'Child', dest: [2] }] }],
            5,
        );
        expect(entries).toEqual([
            {
                id: 'pdf-outline-0',
                label: 'Untitled section',
                locator: { format: 'pdf', page: 3, page_count: 5 },
                children: [
                    {
                        id: 'pdf-outline-0-1',
                        label: 'Child',
                        locator: { format: 'pdf', page: 3, page_count: 5 },
                        children: [],
                    },
                ],
            },
        ]);
    });

    test('lookup failure omits only the unusable destination', async () => {
        const pdf = {
            getDestination: jest
                .fn<PdfOutlineDocument['getDestination']>()
                .mockRejectedValue(new Error('unavailable')),
            getPageIndex: jest
                .fn<PdfOutlineDocument['getPageIndex']>()
                .mockRejectedValue(new Error('invalid ref')),
        };
        const entries = await resolvePdfOutlineEntries(
            pdf,
            [{ dest: 'missing' }, { dest: [{ num: 8, gen: 0 }] }, { dest: [0] }],
            5,
        );
        expect(entries.map((entry) => entry.id)).toEqual(['pdf-outline-2']);
    });

    test('stale named lookup starts no reference lookup and publishes no node', async () => {
        let current = true;
        let resolve!: (value: [{ num: number; gen: number }]) => void;
        const pdf = {
            ...document(),
            getDestination: jest.fn<PdfOutlineDocument['getDestination']>().mockImplementation(
                () =>
                    new Promise((yes) => {
                        resolve = yes;
                    }),
            ),
        };
        const pending = resolvePdfOutlineEntries(
            pdf,
            [{ dest: 'held' }],
            5,
            'pdf-outline',
            () => current,
        );
        await Promise.resolve();
        await Promise.resolve();
        expect(pdf.getDestination).toHaveBeenCalledTimes(1);
        current = false;
        resolve([{ num: 8, gen: 0 }]);
        expect(await pending).toEqual([]);
        expect(pdf.getPageIndex).not.toHaveBeenCalled();
    });

    test('invalid root, invalid count or retired work needs no SDK lookup', async () => {
        const pdf = document();
        for (const count of [0, -1, 0.5, Infinity])
            expect(await resolvePdfOutlineEntries(pdf, [{ dest: 'start' }], count)).toEqual([]);
        expect(await resolvePdfOutlineEntries(pdf, {}, 5)).toEqual([]);
        expect(
            await resolvePdfOutlineEntries(pdf, [{ dest: 'start' }], 5, 'pdf-outline', () => false),
        ).toEqual([]);
        expect(pdf.getDestination).not.toHaveBeenCalled();
        expect(pdf.getPageIndex).not.toHaveBeenCalled();
    });
});

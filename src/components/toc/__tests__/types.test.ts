import { describe, expect, test } from '@jest/globals';
import {
    countTocEntries,
    getTocVersionFormat,
    getTocVersionLabel,
    isPrimaryTocVersion,
    isTocVersion,
    isCurrentTocVersion,
    toTocDraftEntries,
    TocEntry,
} from '../types';

describe('table-of-contents version helpers', () => {
    test('retained old TOCs remain editable but are not current catalogue navigation', () => {
        const oldVersion = {
            id: 41,
            file_type: 'pdf',
            readiness_status: 'ready',
            superseded_by: 42,
        };
        expect(isTocVersion(oldVersion)).toBe(true);
        expect(isCurrentTocVersion(oldVersion)).toBe(false);
        expect(isCurrentTocVersion({ id: 42, file_type: 'pdf', readiness_status: 'ready' })).toBe(
            true,
        );
    });
    test('recognizes PDF and EPUB versions without treating captions as documents', () => {
        expect(getTocVersionFormat({ file_type: 'application/pdf' })).toBe('pdf');
        expect(getTocVersionFormat({ original_filename: 'book.EPUB' })).toBe('epub');
        expect(
            isTocVersion({
                id: 8,
                format: 'PDF',
                readiness_status: 'ready',
                version_role: 'main',
            }),
        ).toBe(true);
        expect(
            isTocVersion({
                id: 9,
                format: 'pdf',
                readiness_status: 'ready',
                version_role: 'subtitle',
            }),
        ).toBe(false);
        expect(isTocVersion({ id: 10, format: 'epub', readiness_status: 'failed' })).toBe(false);
        expect(isTocVersion({ id: 11, format: 'epub', readiness_status: 'READY' })).toBe(true);
        expect(isPrimaryTocVersion({ is_primary: 0 })).toBe(false);
        expect(isPrimaryTocVersion({ is_primary: 1 })).toBe(true);
    });

    test('builds a concise version label and counts the complete nested tree', () => {
        expect(
            getTocVersionLabel({
                format: 'pdf',
                original_filename: 'issue-15.pdf',
                language_code: 'en',
            }),
        ).toBe('PDF · en');

        const entries: TocEntry[] = [
            {
                id: `toc_${'a'.repeat(24)}`,
                label: 'Opening',
                target: { type: 'pdf', page: 1 },
                children: [
                    {
                        id: `toc_${'b'.repeat(24)}`,
                        label: 'Article',
                        target: { type: 'pdf', page: 3 },
                        children: [],
                    },
                ],
            },
        ];

        expect(countTocEntries(entries)).toBe(2);
    });

    test('draft projection preserves EPUB locators and invalid editable values for server validation', () => {
        const entries: TocEntry[] = [
            {
                id: `toc_${'a'.repeat(24)}`,
                label: '',
                target: { type: 'epub', href: '../Text/chapter.xhtml#section' },
                contributors: [{ name: '', role: 'author', author_id: 0, display_name: '' }],
                children: [
                    {
                        id: `toc_${'b'.repeat(24)}`,
                        label: 'Review this page',
                        target: { type: 'pdf', page: 0, page_label: '' },
                        children: [],
                    },
                ],
            },
        ];
        const projected = toTocDraftEntries(entries);
        expect(projected[0]!.label).toBe('');
        expect(projected[0]!.target).toEqual(entries[0]!.target);
        expect(projected[0]!.contributors).toEqual(entries[0]!.contributors);
        expect(projected[0]!.children[0]!.target).toEqual(entries[0]!.children[0]!.target);
        expect(entries[0]!.children[0]!.contributors).toBeUndefined();
    });
});

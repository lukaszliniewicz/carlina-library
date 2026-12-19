import { describe, expect, test } from '@jest/globals';
import type { ReaderContentEntry } from '../readerNavigationTypes';
import { epubTocFragmentAt, epubTocFragmentsByDocument } from '../epubTocAnchor';

const entry = (
    label: string,
    href: string,
    children: ReaderContentEntry[] = [],
): ReaderContentEntry => ({ id: label, label, locator: { href }, children });

describe('epubTocFragmentsByDocument', () => {
    test('groups anchors by file in contents order and skips entries without one', () => {
        const map = epubTocFragmentsByDocument([
            entry('Cover', 'cover.xhtml'),
            entry('One', 'book.xhtml#ch1', [entry('One a', 'book.xhtml#s1')]),
            entry('Two', 'book.xhtml#ch2'),
            entry('Again', 'book.xhtml#ch1'),
        ]);
        expect([...map.keys()]).toEqual(['/book.xhtml']);
        expect(map.get('/book.xhtml')).toEqual(['ch1', 's1', 'ch2']);
    });
});

describe('epubTocFragmentAt', () => {
    const page = () => {
        document.body.innerHTML = `
            <h1 id="ch1">One</h1><p id="p1">First chapter.</p>
            <section id="ch2"><h1>Two</h1><p id="p2">Second chapter.</p>
            <h2 id="s21">Two a</h2><p id="p3">A section.</p></section>
            <h1 id="ch3">Three</h1><p id="p4">Third chapter.</p>`;
        return document;
    };
    const at = (doc: Document, id: string) => {
        const range = doc.createRange();
        const text = doc.getElementById(id)?.firstChild;
        if (!text) throw new Error(`no text in ${id}`);
        range.setStart(text, 2);
        range.setEnd(text, 4);
        return range;
    };

    test('takes the last anchor at or before the place, the deepest when one holds another', () => {
        const doc = page();
        const all = ['ch1', 'ch2', 's21', 'ch3'];
        expect(epubTocFragmentAt(doc, all, at(doc, 'p1'))).toBe('ch1');
        expect(epubTocFragmentAt(doc, all, at(doc, 'p2'))).toBe('ch2');
        expect(epubTocFragmentAt(doc, all, at(doc, 'p3'))).toBe('s21');
        expect(epubTocFragmentAt(doc, all, at(doc, 'p4'))).toBe('ch3');
    });

    test('a place before every anchor, or anchors missing from the file, give none', () => {
        const doc = page();
        expect(epubTocFragmentAt(doc, ['ch2', 'ch3'], at(doc, 'p1'))).toBe('');
        expect(epubTocFragmentAt(doc, ['missing'], at(doc, 'p4'))).toBe('');
    });

    test('a selection spanning anchors belongs to the chapter it starts in', () => {
        const doc = page();
        const from = doc.getElementById('p1')?.firstChild;
        const to = doc.getElementById('p3')?.firstChild;
        if (!from || !to) throw new Error('missing fixture text');
        const range = doc.createRange();
        range.setStart(from, 2);
        range.setEnd(to, 4);
        expect(epubTocFragmentAt(doc, ['ch1', 'ch2', 's21', 'ch3'], range)).toBe('ch1');
    });
});

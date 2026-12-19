import assert from 'node:assert/strict';
import { describe, test } from 'node:test';
import {
    mergeCatalogue,
    missingEntries,
    parseCatalogue,
    render,
    renderPoEntry,
    unreferencedAppends,
} from './review-wording.mjs';

const DA = `
msgid ""
msgstr ""
"Content-Type: text/plain; charset=UTF-8\\n"

#. The page where volunteers review.
msgctxt "translation review"
msgid "Translations"
msgstr ""

#, php-format
msgctxt "translation review"
msgid "%d item"
msgid_plural "%d items"
msgstr[0] ""
msgstr[1] ""
`;

const PL = `
msgid ""
msgstr ""
"Content-Type: text/plain; charset=UTF-8\\n"

#. The page where volunteers review.
msgctxt "translation review"
msgid "Translations"
msgstr "Tlumaczenia"

msgctxt "translation review"
msgid "%d item"
msgid_plural "%d items"
msgstr[0] "%d element"
msgstr[1] "%d elementy"
msgstr[2] "%d elementow"
`;

describe('review wording', () => {
    test('parses context, notes, references, plurals and continuations', () => {
        const entries = parseCatalogue(
            '#: src/components/manage/reviewWording.ts:3\n#. Hello\nmsgctxt "translation review"\nmsgid "One "\n"part"\nmsgid_plural "Many"\nmsgstr[0] "a"\nmsgstr[1] "b"\n',
        );
        assert.equal(entries.length, 1);
        assert.equal(entries[0].msgid, 'One part');
        assert.equal(entries[0].msgidPlural, 'Many');
        assert.deepEqual(entries[0].msgstrs, ['a', 'b']);
        assert.deepEqual(entries[0].comments, ['Hello']);
        assert.deepEqual(entries[0].references, ['src/components/manage/reviewWording.ts:3']);
        assert.match(
            renderPoEntry(entries[0]),
            /^#: src\/components\/manage\/reviewWording\.ts:3\n/,
        );
    });

    test('renders literal calls under the Library domain', () => {
        const source = render(parseCatalogue(DA));
        assert.match(source, /_x\('Translations', 'translation review', 'free-library'\)/);
        assert.match(source, /_nx\(\s*'%d item',\s*'%d items',\s*count,/);
        assert.match(source, /translators: The page where volunteers review\./);
        assert.match(source, /from '@wordpress\/i18n'/);
    });

    test('keeps a literal backslash-u sequence as text when quoting', () => {
        const entry = {
            references: [],
            comments: [],
            msgctxt: 'translation review',
            msgid: 'a\\u0041b',
            msgidPlural: null,
            msgstrs: [''],
        };
        assert.deepEqual(renderPoEntry(entry).split('\n').slice(1), [
            'msgid "a\\\\u0041b"',
            'msgstr ""',
        ]);
    });

    test('refuses an unexpected context and a duplicate entry', () => {
        const other = parseCatalogue('msgctxt "elsewhere"\nmsgid "Translations"\nmsgstr ""\n');
        assert.throws(() => render(other), /unexpected context/);
        const twice = parseCatalogue(
            'msgctxt "translation review"\nmsgid "Same"\nmsgstr ""\n\nmsgctxt "translation review"\nmsgid "Same"\nmsgstr ""\n',
        );
        assert.throws(() => render(twice), /duplicate/);
    });

    test('appends missing entries with their translations, once', () => {
        const existing = 'msgid ""\nmsgstr ""\n\nmsgid "Catalogue"\nmsgstr "Katalog"\n';
        const merged = mergeCatalogue(existing, parseCatalogue(PL));
        assert.equal(merged.added, 2);
        assert.ok(merged.text.startsWith(existing));
        assert.match(merged.text, /msgstr "Tlumaczenia"/);
        assert.match(merged.text, /msgstr\[2\] "%d elementow"/);
        const again = mergeCatalogue(merged.text, parseCatalogue(PL));
        assert.equal(again.added, 0);
        assert.equal(again.text, merged.text);
    });

    test('refuses to overwrite a present translation that differs', () => {
        const existing =
            'msgid ""\nmsgstr ""\n\nmsgctxt "translation review"\nmsgid "Translations"\nmsgstr "Inne"\n';
        assert.throws(() => mergeCatalogue(existing, parseCatalogue(PL)), /conflicting/);
    });

    test('names the entries it would append without a source reference', () => {
        const existing =
            'msgid ""\nmsgstr ""\n\nmsgctxt "translation review"\nmsgid "Translations"\nmsgstr "Tlumaczenia"\n';
        const incoming = parseCatalogue(PL);
        for (const entry of incoming) entry.references = [];
        assert.deepEqual(
            unreferencedAppends(existing, incoming).map((entry) => entry.msgid),
            ['%d item'],
        );
        incoming[1].references = ['src/components/manage/reviewWording.ts:12'];
        assert.deepEqual(unreferencedAppends(existing, incoming), []);
        assert.match(
            renderPoEntry(incoming[1]),
            /^#: src\/components\/manage\/reviewWording\.ts:12$/m,
        );
    });

    test('names the entries a catalogue lacks', () => {
        const existing = 'msgid ""\nmsgstr ""\n';
        const missing = missingEntries(existing, parseCatalogue(PL));
        assert.deepEqual(
            missing.map((entry) => entry.msgid),
            ['Translations', '%d item'],
        );
        assert.match(renderPoEntry(missing[1]), /msgid_plural "%d items"/);
    });
});

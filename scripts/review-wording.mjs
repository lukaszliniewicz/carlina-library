#!/usr/bin/env node
/**
 * Writes src/components/manage/reviewWording.ts from the review contract's shared wording
 * (free-library/includes/review-v1/ui/review.pot, vendored byte for byte): one literal
 * gettext call per entry, with its context and its note for translators, under this
 * product's own text domain. The Library's i18n extraction therefore carries every
 * shared entry into the free-library catalogues, and a screen asks for a string
 * through the generated maps (SINGLE and PLURAL) instead of repeating the context
 * and domain. This adapts the theme's generator, which writes the same maps
 * under the theme's own domain.
 *
 *     node scripts/review-wording.mjs          write the TypeScript module
 *     node scripts/review-wording.mjs --check  fail if the module differs from the POT,
 *                                              or a Library PO lacks a review entry
 *     node scripts/review-wording.mjs --merge-po
 *                                              append entries the Library PO files lack,
 *                                              with the vendored translations
 *
 * The PO merge only appends: an entry already present keeps its Library wording,
 * and a present entry whose translation differs from the vendored one is an
 * error to resolve by hand, never a silent overwrite. Each appended entry takes
 * its source reference from the Library POT, so the POT must already hold it:
 * after re-vendoring, write the module and run `npm run i18n:update` first.
 */
import { readFile, readdir, writeFile } from 'node:fs/promises';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import prettier from 'prettier';

const ROOT = join(dirname(fileURLToPath(import.meta.url)), '..');
const POT = join(ROOT, 'free-library/includes/review-v1/ui/review.pot');
const OUT = join(ROOT, 'src/components/manage/reviewWording.ts');
const VENDORED_LANGUAGES = join(ROOT, 'free-library/includes/review-v1/ui/languages');
const LIBRARY_LANGUAGES = join(ROOT, 'free-library/languages');
const DOMAIN = 'free-library';
const CONTEXT = 'translation review';

/** The entries of a PO or POT file: comments, context, msgid, plural and translations. */
export function parseCatalogue(text) {
    const entries = [];
    const unquote = (line) => JSON.parse(line.slice(line.indexOf('"')));
    for (const block of text.split(/\n\s*\n/)) {
        const entry = {
            comments: [],
            references: [],
            msgctxt: null,
            msgid: null,
            msgidPlural: null,
            msgstrs: [],
        };
        let field = null;
        for (const line of block.split('\n')) {
            if (line.startsWith('#.')) entry.comments.push(line.slice(2).trim());
            else if (line.startsWith('#:'))
                entry.references.push(...line.slice(2).trim().split(/\s+/).filter(Boolean));
            else if (line.startsWith('msgctxt ')) {
                field = 'msgctxt';
                entry.msgctxt = unquote(line);
            } else if (line.startsWith('msgid_plural ')) {
                field = 'msgidPlural';
                entry.msgidPlural = unquote(line);
            } else if (line.startsWith('msgid ')) {
                field = 'msgid';
                entry.msgid = unquote(line);
            } else if (line.startsWith('msgstr[')) {
                const index = Number(line.slice('msgstr['.length, line.indexOf(']')));
                field = index;
                entry.msgstrs[index] = unquote(line);
            } else if (line.startsWith('msgstr')) {
                field = 0;
                entry.msgstrs[0] = unquote(line);
            } else if (line.startsWith('"') && field !== null) {
                const value = unquote(line);
                if (typeof field === 'number') entry.msgstrs[field] += value;
                else entry[field] += value;
            }
        }
        if (entry.msgid) entries.push(entry);
    }
    return entries;
}

const entryKey = (entry) => JSON.stringify([entry.msgctxt, entry.msgid, entry.msgidPlural]);

function poQuoted(value) {
    return `"${value.replace(/[\\"\n\t\r]/g, (ch) => ({ '\\': '\\\\', '"': '\\"', '\n': '\\n', '\t': '\\t', '\r': '\\r' })[ch])}"`;
}

/** One catalogue entry in the Library PO files' unwrapped style. */
export function renderPoEntry(entry) {
    const lines = [];
    if (entry.references?.length) lines.push(`#: ${entry.references.join(' ')}`);
    lines.push(...entry.comments.map((comment) => `#. ${comment}`));
    if (entry.msgctxt !== null) lines.push(`msgctxt ${poQuoted(entry.msgctxt)}`);
    lines.push(`msgid ${poQuoted(entry.msgid)}`);
    if (entry.msgidPlural !== null) {
        lines.push(`msgid_plural ${poQuoted(entry.msgidPlural)}`);
        entry.msgstrs.forEach((value, index) => lines.push(`msgstr[${index}] ${poQuoted(value)}`));
    } else {
        lines.push(`msgstr ${poQuoted(entry.msgstrs[0] ?? '')}`);
    }
    return lines.join('\n');
}

/** The incoming entries a catalogue text does not hold yet, by context, msgid and plural. */
export function missingEntries(existingText, incoming) {
    const present = new Set(parseCatalogue(existingText).map(entryKey));
    return incoming.filter((entry) => !present.has(entryKey(entry)));
}

/**
 * The incoming entries a merge would append without a source reference. The
 * compiled JavaScript catalogues keep only entries whose reference maps to a
 * built file, so such an entry would be appended and then silently dropped.
 */
export function unreferencedAppends(existingText, incoming) {
    return missingEntries(existingText, incoming).filter((entry) => !entry.references?.length);
}

/**
 * Appends the incoming entries a catalogue text lacks. An entry already present
 * with a different translation is refused; present and equal is left alone.
 */
export function mergeCatalogue(existingText, incoming) {
    const known = new Map(
        parseCatalogue(existingText).map((entry) => [entryKey(entry), entry.msgstrs]),
    );
    const added = [];
    for (const entry of incoming) {
        const key = entryKey(entry);
        const held = known.get(key);
        if (held !== undefined) {
            if (JSON.stringify(held) !== JSON.stringify(entry.msgstrs))
                throw new Error(
                    `conflicting translation for ${JSON.stringify(entry.msgid)}; resolve it by hand`,
                );
            continue;
        }
        known.set(key, entry.msgstrs);
        added.push(entry);
    }
    if (added.length === 0) return { text: existingText, added: 0 };
    const head = existingText.endsWith('\n') ? existingText : `${existingText}\n`;
    const separator = head.endsWith('\n\n') ? '' : '\n';
    return {
        text: `${head}${separator}${added.map(renderPoEntry).join('\n\n')}\n`,
        added: added.length,
    };
}

const quote = (value) =>
    `'${value
        .replace(/\\/g, '\\\\')
        .replace(/'/g, "\\'")
        .replace(/\n/g, '\\n')
        .replace(/\r/g, '\\r')
        .replace(/\t/g, '\\t')}'`;

function note(entry) {
    const text = entry.comments.join(' ').replace(/\*\//g, '* /');
    return text ? `        /* translators: ${text} */\n` : '';
}

/** The module's source, before formatting. */
export function render(entries) {
    const single = [];
    const plural = [];
    const seenSingle = new Set();
    const seenPlural = new Set();
    for (const entry of entries) {
        if (entry.msgctxt !== CONTEXT) throw new Error(`unexpected context for ${entry.msgid}`);
        if (entry.msgidPlural) {
            if (seenPlural.has(entry.msgid))
                throw new Error(`duplicate plural entry for ${entry.msgid}`);
            seenPlural.add(entry.msgid);
            plural.push(
                `    ${quote(entry.msgid)}: (count: number) =>\n${note(entry)}        _nx(\n            ${quote(entry.msgid)},\n            ${quote(entry.msgidPlural)},\n            count,\n            '${CONTEXT}',\n            '${DOMAIN}',\n        ),\n`,
            );
        } else {
            if (seenSingle.has(entry.msgid)) throw new Error(`duplicate entry for ${entry.msgid}`);
            seenSingle.add(entry.msgid);
            single.push(
                `    ${quote(entry.msgid)}: () =>\n${note(entry)}        _x(${quote(entry.msgid)}, '${CONTEXT}', '${DOMAIN}'),\n`,
            );
        }
    }
    return [
        '// Generated by scripts/review-wording.mjs from free-library/includes/review-v1/ui/review.pot. Do not edit.\n',
        "import { _nx, _x } from '@wordpress/i18n';\n\n",
        'export const SINGLE = {\n',
        ...single,
        '} as const;\n\n',
        'export const PLURAL = {\n',
        ...plural,
        '} as const;\n',
    ].join('');
}

async function locales() {
    const names = (await readdir(VENDORED_LANGUAGES))
        .map((name) => /^review-(.+)\.po$/.exec(name)?.[1])
        .filter((locale) => locale !== undefined)
        .sort();
    if (names.length === 0)
        throw new Error(`no vendored review catalogues in ${VENDORED_LANGUAGES}`);
    return names;
}

async function formatted(entries) {
    const config = JSON.parse(await readFile(join(ROOT, '.prettierrc.json'), 'utf8'));
    return prettier.format(render(entries), { ...config, parser: 'typescript' });
}

async function main() {
    const flags = process.argv.slice(2);
    const known = new Set(['--check', '--merge-po']);
    if (flags.some((flag) => !known.has(flag)) || new Set(flags).size !== flags.length)
        throw new Error('usage: review-wording.mjs [--check | --merge-po]');
    if (flags.includes('--check') && flags.includes('--merge-po'))
        throw new Error('usage: review-wording.mjs [--check | --merge-po]');
    const entries = parseCatalogue(await readFile(POT, 'utf8'));
    if (flags.includes('--merge-po')) {
        // The vendored catalogues carry no source references; the Library POT
        // does, and the Jed compilation only keeps entries whose references
        // map to a built file. Borrow the references from there.
        const libraryPot = join(LIBRARY_LANGUAGES, `${DOMAIN}.pot`);
        const potReferences = new Map(
            parseCatalogue(await readFile(libraryPot, 'utf8')).map((entry) => [
                entryKey(entry),
                entry.references,
            ]),
        );
        for (const locale of await locales()) {
            const incoming = parseCatalogue(
                await readFile(join(VENDORED_LANGUAGES, `review-${locale}.po`), 'utf8'),
            );
            for (const entry of incoming)
                entry.references = potReferences.get(entryKey(entry)) ?? [];
            const target = join(LIBRARY_LANGUAGES, `${DOMAIN}-${locale}.po`);
            const current = await readFile(target, 'utf8').catch(() => {
                throw new Error(`missing Library catalogue: ${target}`);
            });
            const unreferenced = unreferencedAppends(current, incoming);
            if (unreferenced.length > 0)
                throw new Error(
                    `${libraryPot} lacks ${unreferenced.length} review entries ${locale} would append (first: ${JSON.stringify(unreferenced[0].msgid)}); run node scripts/review-wording.mjs, then npm run i18n:update, then --merge-po`,
                );
            const merged = mergeCatalogue(current, incoming);
            if (merged.added > 0) {
                await writeFile(target, merged.text);
                console.log(`review PO updated: ${locale}: ${merged.added} entries appended`);
            } else {
                console.log(`review PO current: ${locale}`);
            }
        }
        return;
    }
    const source = await formatted(entries);
    if (flags.includes('--check')) {
        const current = await readFile(OUT, 'utf8').catch(() => '');
        if (current !== source) throw new Error(`${OUT} differs from the POT; run the script`);
        for (const locale of await locales()) {
            const incoming = parseCatalogue(
                await readFile(join(VENDORED_LANGUAGES, `review-${locale}.po`), 'utf8'),
            );
            const target = join(LIBRARY_LANGUAGES, `${DOMAIN}-${locale}.po`);
            const existing = await readFile(target, 'utf8').catch(() => {
                throw new Error(`missing Library catalogue: ${target}`);
            });
            const missing = missingEntries(existing, incoming);
            if (missing.length > 0)
                throw new Error(
                    `${target} lacks ${missing.length} review entries (first: ${JSON.stringify(missing[0].msgid)}); run node scripts/review-wording.mjs --merge-po`,
                );
        }
        console.log(`review wording current: ${entries.length} entries`);
        return;
    }
    await writeFile(OUT, source);
    console.log(`review wording written: ${entries.length} entries`);
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url))
    main().catch((error) => {
        console.error(`review-wording: ${error.message}`);
        process.exitCode = 1;
    });

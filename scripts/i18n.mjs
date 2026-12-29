#!/usr/bin/env node
import { createRequire } from 'node:module';
import { fileURLToPath } from 'node:url';
import {
    mkdtemp,
    mkdir,
    readFile,
    readdir,
    realpath,
    copyFile,
    writeFile,
    rename,
    rm,
    stat,
    lstat,
} from 'node:fs/promises';
import { homedir, tmpdir } from 'node:os';
import { dirname, extname, isAbsolute, join, relative, resolve, sep } from 'node:path';
import { spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import {
    buildCatalogueIndex,
    catalogueIndexText,
    correctTranslations,
    entryKey,
    fillTranslations,
    parsePo,
    syncPo,
} from './i18n-catalogue.mjs';

// Where the workstation keeps the WP-CLI 2.12.0 phar that the quality workflow
// pins (checksum-verified when it was put there; see RELEASING.md). Resolution
// is --wp-cli, then FREE_LIBRARY_WP_CLI, then this path. The pre-rename
// IARF_WP_CLI variable and iarf-tools directory stay accepted for maintainers
// who already have them set up. Nothing is ever searched for or downloaded.
const DATA_HOME = process.env.XDG_DATA_HOME || join(homedir(), '.local', 'share');
const PINNED_WP_CLI = join(DATA_HOME, 'free-library-tools', 'wp-cli-2.12.0.phar');
const LEGACY_PINNED_WP_CLI = join(DATA_HOME, 'iarf-tools', 'wp-cli-2.12.0.phar');
// The catalogue index this product ships (a shared
// contracts/catalogue-index/v1): its label as people know it, and the
// plugin header its packaging takes the version from.
const CATALOGUE_INDEX_LABEL = 'Carlina Library';
const CATALOGUE_INDEX_VERSION_FILE = 'free-library/free-library.php';
const DEFAULT_EXCLUDES = [
    'node_modules',
    'vendor',
    'build',
    'dist',
    'archive',
    '_archive',
    'tests',
    '.git',
];
const SOURCE_EXTENSIONS = new Set(['.php', '.js', '.jsx', '.ts', '.tsx']);
const JS_EXTENSIONS = new Set(['.js', '.jsx', '.ts', '.tsx']);
const CALLS = new Map([
    ['__', [0, 1]],
    ['_x', [0, 1, 2]],
    ['_n', [0, 1, 3]],
    ['_nx', [0, 1, 3, 4]],
]);

function fail(message) {
    throw new Error(message);
}
function command(program, args, cwd) {
    const result = spawnSync(program, args, {
        cwd,
        encoding: 'utf8',
        timeout: 120000,
        maxBuffer: 8 * 1024 * 1024,
    });
    if (result.error) fail(`${program}: ${result.error.message}`);
    if (result.status !== 0)
        fail(
            `${program} ${args.slice(0, 3).join(' ')} failed (${result.status}): ${(result.stderr || result.stdout).trim().slice(0, 3000)}`,
        );
    return `${result.stdout}${result.stderr}`;
}
function relPath(root, path) {
    const rel = relative(root, path).split(sep).join('/');
    if (rel === '..' || rel.startsWith('../') || isAbsolute(rel))
        fail(`path escapes config directory: ${path}`);
    return rel || '.';
}
async function safePath(root, input, mustExist = true) {
    if (
        typeof input !== 'string' ||
        !input ||
        isAbsolute(input) ||
        input.split(/[\\/]/).includes('..')
    )
        fail(`invalid relative path: ${input}`);
    const path = resolve(root, input);
    relPath(root, path);
    let cursor = root;
    for (const part of relative(root, path).split(sep)) {
        cursor = join(cursor, part);
        try {
            if ((await lstat(cursor)).isSymbolicLink()) fail(`symlink path rejected: ${cursor}`);
        } catch (error) {
            if (error.code !== 'ENOENT' || mustExist) throw error;
        }
    }
    if (mustExist) relPath(root, await realpath(path));
    return path;
}
function globPattern(value) {
    if (
        typeof value !== 'string' ||
        !value ||
        isAbsolute(value) ||
        value.split(/[\\/]/).includes('..')
    )
        fail(`invalid exclude: ${value}`);
    const escaped = value
        .replace(/[.+^${}()|[\]\\]/g, '\\$&')
        .replace(/\*\*/g, '\u0000')
        .replace(/\*/g, '[^/]*')
        .replace(/\u0000/g, '.*')
        .replace(/\?/g, '[^/]');
    return new RegExp(`^(?:${escaped})(?:/|$)`);
}
function excluded(rel, custom) {
    const parts = rel.split('/');
    return (
        parts.some((part) => DEFAULT_EXCLUDES.includes(part)) || custom.some((re) => re.test(rel))
    );
}
async function collect(root, roots, custom) {
    const found = new Set();
    async function visit(path) {
        const rel = relPath(root, path);
        if (excluded(rel, custom) || /\.d\.(?:ts|mts|cts)$/i.test(rel)) return;
        if ((await lstat(path)).isSymbolicLink()) fail(`symlink source rejected: ${path}`);
        const info = await stat(path);
        if (info.isDirectory()) {
            for (const entry of (await readdir(path)).sort()) await visit(join(path, entry));
        } else if (info.isFile() && SOURCE_EXTENSIONS.has(extname(path))) found.add(path);
    }
    for (const path of roots) await visit(path);
    return [...found].sort();
}
function stringArg(ts, arg) {
    if (arg && (ts.isStringLiteral(arg) || ts.isNoSubstitutionTemplateLiteral(arg)))
        return arg.text;
    return null;
}
function translatorComments(ts, text, node) {
    for (let ancestor = node; ancestor; ancestor = ancestor.parent) {
        const ranges = ts.getLeadingCommentRanges(text, ancestor.getFullStart()) || [];
        const comments = ranges
            .map((range) => text.slice(range.pos, range.end))
            .filter((comment) => /translators\s*:/i.test(comment));
        if (comments.length) return comments;
    }
    return [];
}
function enumerate(ts, text, filename, domain, report) {
    const sf = ts.createSourceFile(
        filename,
        text,
        ts.ScriptTarget.Latest,
        true,
        filename.endsWith('x') ? ts.ScriptKind.TSX : ts.ScriptKind.TS,
    );
    const calls = [];
    function walk(node) {
        if (ts.isCallExpression(node) && ts.isIdentifier(node.expression)) {
            const name = node.expression.text;
            if (name === 't' || name === 'tn')
                report.wrappers.push(
                    `${filename}:${sf.getLineAndCharacterOfPosition(node.getStart(sf)).line + 1} ${name}`,
                );
            const positions = CALLS.get(name);
            if (positions) {
                const values = positions.map((index) => stringArg(ts, node.arguments[index]));
                const line = sf.getLineAndCharacterOfPosition(node.getStart(sf)).line + 1;
                if (values.some((value) => value === null))
                    report.dynamic.push(`${filename}:${line} ${name}`);
                else if (values.at(-1) !== domain)
                    report.foreign.push(`${filename}:${line} ${name} domain=${values.at(-1)}`);
                else
                    calls.push({
                        name,
                        values,
                        line,
                        start: node.getStart(sf),
                        end: node.getEnd(),
                        translatorComments: translatorComments(ts, text, node),
                        key: JSON.stringify([name, values]),
                    });
            }
        }
        ts.forEachChild(node, walk);
    }
    walk(sf);
    return calls;
}
function sourceMappedLine(ts, mappings, emittedText, offset) {
    const before = emittedText.slice(0, offset);
    const lines = before.split('\n');
    const line = lines.length - 1;
    const column = lines.at(-1).length;
    let prior = null;
    let next = null;
    for (const segment of ts.decodeMappings(mappings)) {
        if (
            segment.generatedLine < line ||
            (segment.generatedLine === line && segment.generatedCharacter <= column)
        )
            prior = segment;
        else if (segment.generatedLine === line) {
            next = segment;
            break;
        } else break;
    }
    const selected = prior?.generatedLine === line ? prior : next;
    if (!selected || selected.sourceLine === undefined)
        fail(`missing source-map segment for emitted line ${line + 1}`);
    return selected.sourceLine + 1;
}
export function isolateProjectedCalls(emitted, calls, filename) {
    const ordered = [...calls].sort((a, b) => a.start - b.start);
    let cursor = 0;
    let isolated = '';
    for (const call of ordered) {
        if (call.start < cursor || call.end <= call.start || call.end > emitted.length)
            fail(`nested or invalid projected gettext calls: ${filename}`);
        isolated += emitted.slice(cursor, call.start);
        isolated += `(\n${(call.translatorComments || []).join('\n')}${call.translatorComments?.length ? '\n' : ''}${emitted.slice(call.start, call.end)}\n)`;
        cursor = call.end;
    }
    return isolated + emitted.slice(cursor);
}
export function poQuoted(value) {
    return `"${value.replace(/[\\"\n\t\r]/g, (ch) => ({ '\\': '\\\\', '"': '\\"', '\n': '\\n', '\t': '\\t', '\r': '\\r' })[ch])}"`;
}
function expectedPot(calls) {
    const unique = new Map();
    for (const call of calls) {
        const { name, values } = call;
        const context = name === '_x' ? values[1] : name === '_nx' ? values[2] : null;
        const key = JSON.stringify([
            context,
            values[0],
            name === '_n' || name === '_nx' ? values[1] : null,
        ]);
        unique.set(key, {
            context,
            singular: values[0],
            plural: name === '_n' || name === '_nx' ? values[1] : null,
        });
    }
    return [
        'msgid ""',
        'msgstr ""',
        '"Content-Type: text/plain; charset=UTF-8\\n"',
        '',
        ...[...unique.values()].flatMap(({ context, singular, plural }) => [
            ...(context === null ? [] : [`msgctxt ${poQuoted(context)}`]),
            `msgid ${poQuoted(singular)}`,
            ...(plural === null
                ? ['msgstr ""']
                : [`msgid_plural ${poQuoted(plural)}`, 'msgstr[0] ""', 'msgstr[1] ""']),
            '',
        ]),
    ].join('\n');
}
function normalizePot(text) {
    return text
        .split('\n')
        .map((line) =>
            line
                .replace(/[ \t]+$/g, '')
                .replace(/^"POT-Creation-Date: .*\\n"$/, '"POT-Creation-Date: \\n"'),
        )
        .join('\n');
}
function rewriteReferences(pot, lineMap) {
    return pot.replace(
        /^#: (.+)$/gm,
        (_, refs) =>
            '#: ' +
            refs
                .split(/\s+/)
                .map((ref) => {
                    const match = /^(.*):(\d+)$/.exec(ref);
                    if (!match) return ref;
                    const mapping = lineMap.get(`${match[1]}:${match[2]}`);
                    if (match[1].endsWith('.js') && lineMap.has(`${match[1]}:*`) && !mapping)
                        fail(`unmapped typed source reference: ${ref}`);
                    return mapping || ref;
                })
                .join(' '),
    );
}
function references(pot) {
    const refs = new Set();
    for (const line of pot.split('\n'))
        if (line.startsWith('#: '))
            for (const match of line.matchAll(/([^\s:]+\.(?:jsx|tsx|js|ts))(?::\d+)?/g))
                refs.add(match[1]);
    return refs;
}
function expectedJedEntries(calls) {
    const entries = new Map();
    for (const { name, values } of calls) {
        const context = name === '_x' ? values[1] : name === '_nx' ? values[2] : null;
        entries.set(
            `${context === null ? '' : context + '\u0004'}${values[0]}`,
            name === '_n' || name === '_nx',
        );
    }
    return entries;
}
/**
 * The script that hands one locale's JavaScript catalogue to wp.i18n.
 *
 * WordPress inlines the same call into every page that prints the script. As a
 * file it is fetched once per version and cached; the page links to it.
 *
 * @param {string} domain Text domain.
 * @param {string} jedText Jed JSON produced by `wp i18n make-json`.
 * @returns {string} JavaScript source.
 */
export function translationScript(domain, jedText) {
    const jed = JSON.parse(jedText);
    const data = JSON.stringify({ locale_data: jed.locale_data });
    return `( function( domain, translations ) {
	var localeData = translations.locale_data[ domain ] || translations.locale_data.messages;
	localeData[ "" ].domain = domain;
	wp.i18n.setLocaleData( localeData, domain );
} )( ${JSON.stringify(domain)}, ${data} );
`;
}

// Paths a person passes on the command line are theirs: npm runs the script from the
// package folder, so resolve them from where npm was started.
function userPath(path) {
    return resolve(process.env.INIT_CWD || process.cwd(), path);
}
async function localeFiles(languages, domain) {
    const files = [];
    for (const name of (await readdir(languages)).sort()) {
        if (!name.startsWith(`${domain}-`) || !name.endsWith('.po')) continue;
        const locale = name.slice(domain.length + 1, -3);
        if (!/^[A-Za-z][A-Za-z0-9_@-]*$/.test(locale)) fail(`invalid PO locale filename: ${name}`);
        const path = join(languages, name);
        if ((await lstat(path)).isSymbolicLink()) fail(`symlink PO rejected: ${path}`);
        files.push({ locale, name, path });
    }
    return files;
}
async function catalogueIndexMeta(root, config) {
    const versionFile = await safePath(root, CATALOGUE_INDEX_VERSION_FILE);
    const header = await readFile(versionFile, 'utf8');
    const version = /^\s*\*\s*Version:\s*(\S+)\s*$/m.exec(header)?.[1];
    if (!version) fail(`no Version in the plugin header: ${CATALOGUE_INDEX_VERSION_FILE}`);
    return { product: config.domain, label: CATALOGUE_INDEX_LABEL, version };
}
function catalogueIndexPath(languages, config, locale) {
    return join(languages, `${config.domain}-${locale}.catalogue-index.json`);
}
async function buildCatalogueIndexFor(config, locale, po, meta) {
    return buildCatalogueIndex(await readFile(po), { ...meta, product: config.domain, locale });
}
// Writes one locale's catalogue index beside its PO file and returns its
// entry count. Unlike the host's and its theme's, these indexes are
// committed with the compiled catalogues, so `i18n:check` fails while one
// is out of date.
async function writeCatalogueIndex(languages, config, locale, po, meta) {
    const index = await buildCatalogueIndexFor(config, locale, po, meta);
    await writeFile(catalogueIndexPath(languages, config, locale), catalogueIndexText(index));
    return index.entries.length;
}
async function indexCatalogues({ root, config, languages }) {
    const meta = await catalogueIndexMeta(root, config);
    for (const { locale, path: po } of await localeFiles(languages, config.domain)) {
        const count = await writeCatalogueIndex(languages, config, locale, po, meta);
        console.log(`${locale}: catalogue index, ${count} entries`);
    }
}
async function checkCatalogueIndexes({ root, config, languages }) {
    const meta = await catalogueIndexMeta(root, config);
    for (const { locale, path: po } of await localeFiles(languages, config.domain)) {
        const expected = catalogueIndexText(await buildCatalogueIndexFor(config, locale, po, meta));
        const indexPath = catalogueIndexPath(languages, config, locale);
        const current = await readFile(indexPath, 'utf8').catch(() =>
            fail(`missing catalogue index: ${indexPath}; run npm run i18n:index`),
        );
        if (current !== expected)
            fail(`catalogue index out of date for ${locale}: ${indexPath}; run npm run i18n:index`);
    }
    console.log('catalogue indexes current');
}
// The plural count a catalogue must use: the config's where it gives one, and the PO
// header's only otherwise (the catalogue module applies that fallback).
function configuredPlurals(config, locale) {
    const configured =
        config.plurals && typeof config.plurals === 'object' ? config.plurals[locale] : undefined;
    return Number.isInteger(configured) && configured > 0 ? configured : undefined;
}
// Writes merged language files without leaving a half-set behind: every changed file
// is staged beside its real one first, then all are renamed over. A failure while
// staging leaves every real file as it was, and staged copies are cleaned up.
async function writeMergedFiles(writes) {
    const staged = [];
    try {
        for (const { job, result } of writes) {
            const stage = join(dirname(job.path), `.free-library-i18n-merge-${job.name}`);
            await writeFile(stage, result.text);
            staged.push({ stage, path: job.path });
        }
        for (const { stage, path } of staged) await rename(stage, path);
    } finally {
        for (const { stage } of staged) await rm(stage, { force: true }).catch(() => {});
    }
}
// Brings the language files in step with the template and, given --translations, fills
// untranslated entries from <locale>.json answers. Given --corrections instead, applies
// reviewed wording corrections to already translated entries in the supplied language
// files only, and changes nothing else: a file that syncing would change is refused, so
// a sync never slips in beside a correction unnoticed. Nothing is written if any value
// fails.
// An entry that the application has begun or ceased to use takes the template's places:
// the application's compiled file is made of the entries whose places name its sources.
function followUse(text, template) {
    const inApplication = (entry) => entry.files.some((file) => !file.endsWith('.php'));
    const wanted = new Map(template.entries.map((entry) => [entry.key, entry]));
    // The blocks are taken in their order: one may end like another that has a context besides.
    let next = '';
    let from = 0;
    for (const entry of parsePo(text).entries) {
        const at = text.indexOf(entry.block, from);
        next += text.slice(from, at);
        from = at + entry.block.length;
        const now = wanted.get(entry.key);
        if (!now || inApplication(entry) === inApplication(now)) {
            next += entry.block;
            continue;
        }
        const lines = entry.block.split('\n');
        const place = lines.findIndex((line) => line.startsWith('#:'));
        const rest = lines.filter((line) => !line.startsWith('#:'));
        rest.splice(
            place < 0 ? rest.findIndex((line) => !line.startsWith('#')) : place,
            0,
            ...now.references.map((reference) => `#: ${reference}`),
        );
        next += rest.join('\n');
    }
    return next + text.slice(from);
}

async function merge({ config, languages, options }) {
    const pot = join(languages, `${config.domain}.pot`);
    const locales = await localeFiles(languages, config.domain);
    const correctionsMode = Boolean(options.corrections);
    const errors = [];
    let jobs;
    if (correctionsMode) {
        jobs = [];
        const folder = userPath(options.corrections);
        const supplied = (await readdir(folder)).filter((name) => name.endsWith('.json')).sort();
        if (!supplied.length) fail(`no <locale>.json files in ${folder}`);
        for (const name of supplied) {
            let data;
            try {
                data = JSON.parse(await readFile(join(folder, name), 'utf8'));
            } catch (error) {
                errors.push(`${name}: invalid JSON (${error.message})`);
                continue;
            }
            const locale = name.slice(0, -5);
            const target = locales.find((file) => file.locale === locale);
            if (!target) errors.push(`${name}: no language file for ${locale}`);
            else jobs.push({ ...target, corrections: data });
        }
        if (errors.length) fail(errors.join('\n'));
    } else {
        const byLocale = new Map(
            locales.map((file) => [file.locale, { ...file, translations: {} }]),
        );
        if (options.translations) {
            const folder = userPath(options.translations);
            const supplied = (await readdir(folder))
                .filter((name) => name.endsWith('.json'))
                .sort();
            if (!supplied.length) fail(`no <locale>.json files in ${folder}`);
            for (const name of supplied) {
                let data;
                try {
                    data = JSON.parse(await readFile(join(folder, name), 'utf8'));
                } catch (error) {
                    errors.push(`${name}: invalid JSON (${error.message})`);
                    continue;
                }
                const locale = name.slice(0, -5);
                if (!byLocale.has(locale)) errors.push(`${name}: no language file for ${locale}`);
                else if (data.locale !== undefined && data.locale !== locale)
                    errors.push(`${name}: says it is ${data.locale}`);
                else if (
                    !data.translations ||
                    typeof data.translations !== 'object' ||
                    Array.isArray(data.translations)
                )
                    errors.push(`${name}: no "translations" object`);
                else byLocale.get(locale).translations = data.translations;
            }
            if (errors.length) fail(errors.join('\n'));
        }
        jobs = [...byLocale.values()];
    }
    const template = parsePo(await readFile(pot, 'utf8'));
    if (correctionsMode) {
        const drifted = [];
        const inputs = [];
        for (const job of jobs) {
            const before = await readFile(job.path, 'utf8');
            if (syncPo(before, template).text !== before) drifted.push(job.locale);
            inputs.push({ job, before });
        }
        if (drifted.length)
            fail(
                `language file out of step with the template; run npm run i18n:merge first: ${drifted.join(', ')}`,
            );
        const applied = [];
        for (const { job, before } of inputs) {
            const result = correctTranslations(before, job.corrections, {
                product: config.domain,
                locale: job.locale,
                nplurals: configuredPlurals(config, job.locale),
            });
            for (const warning of result.warnings) console.log(`${job.locale} warning: ${warning}`);
            errors.push(...result.errors.map((error) => `${job.locale} ${error}`));
            applied.push({ job, before, result });
        }
        if (errors.length)
            fail(`nothing written; ${errors.length} problems:\n  ${errors.join('\n  ')}`);
        await writeMergedFiles(applied.filter(({ before, result }) => result.text !== before));
        for (const { job, result } of applied) {
            console.log(
                `${job.locale}: ${result.corrected} corrected, ${result.unchanged} unchanged; ${result.untranslated} untranslated left`,
            );
        }
        return;
    }
    const results = [];
    for (const job of jobs) {
        const synced = syncPo(await readFile(job.path, 'utf8'), template);
        const result = fillTranslations(
            followUse(synced.text, template),
            job.translations,
            configuredPlurals(config, job.locale),
        );
        for (const warning of result.warnings) console.log(`${job.locale} warning: ${warning}`);
        errors.push(...result.errors.map((error) => `${job.locale} ${error}`));
        results.push({ job, synced, result });
    }
    if (errors.length)
        fail(`nothing written; ${errors.length} problems:\n  ${errors.join('\n  ')}`);
    const writes = [];
    for (const { job, result } of results) {
        const before = await readFile(job.path, 'utf8');
        if (result.text !== before) writes.push({ job, result });
    }
    await writeMergedFiles(writes);
    for (const { job, synced, result } of results) {
        console.log(
            `${job.locale}: ${synced.added} added, ${synced.retired} retired removed, ${result.filled} translated; ${result.untranslated} untranslated left`,
        );
    }
}

// The headers a MO catalogue must keep: plural forms decide how many msgstr
// forms a plural entry has, and Language names the locale.
const MO_HEADERS = ['Plural-Forms', 'Language'];

// A MO catalogue's entries and its significant headers, read from the binary
// rather than compared as bytes: gettext versions differ in hash table layout
// and other build details that change no translation.
export function moCatalogue(bytes) {
    if (bytes.length < 28) fail('truncated MO catalogue');
    const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
    const magic = view.getUint32(0, true);
    const little = magic === 0x950412de;
    if (!little && magic !== 0xde120495) fail('not a GNU MO catalogue');
    const word = (offset) => view.getUint32(offset, little);
    const count = word(8);
    const originalTable = word(12);
    const translationTable = word(16);
    const string = (table, index) => {
        const at = table + index * 8;
        if (at + 8 > bytes.length) fail('MO catalogue string table out of bounds');
        const length = word(at);
        const offset = word(at + 4);
        if (offset + length > bytes.length) fail('MO catalogue string out of bounds');
        return bytes.subarray(offset, offset + length).toString('utf8');
    };
    const headers = new Map();
    const entries = new Map();
    for (let index = 0; index < count; index++) {
        const original = string(originalTable, index);
        const translation = string(translationTable, index);
        if (original === '') {
            for (const line of translation.split('\n')) {
                const match = /^([A-Za-z-]+):\s*(.*)$/.exec(line);
                if (match) headers.set(match[1], match[2].trim());
            }
            continue;
        }
        const separator = original.indexOf('\u0004');
        const msgctxt = separator === -1 ? null : original.slice(0, separator);
        const rest = separator === -1 ? original : original.slice(separator + 1);
        const nul = rest.indexOf('\u0000');
        entries.set(entryKey(msgctxt, nul === -1 ? rest : rest.slice(0, nul)), {
            msgidPlural: nul === -1 ? null : rest.slice(nul + 1),
            msgstr: translation.split('\u0000'),
        });
    }
    return { headers, entries };
}

// What differs between two MO catalogues: the significant headers and every
// entry's plural id and msgstr forms. Names the file and the entry.
function compareMoCatalogues(name, expectedBytes, actualBytes) {
    const expected = moCatalogue(expectedBytes);
    const actual = moCatalogue(actualBytes);
    const problems = [];
    for (const header of MO_HEADERS)
        if ((expected.headers.get(header) ?? null) !== (actual.headers.get(header) ?? null))
            problems.push(`${name}: ${header} header differs`);
    for (const [key, entry] of expected.entries) {
        const other = actual.entries.get(key);
        if (!other) problems.push(`${name}: missing entry ${JSON.stringify(key)}`);
        else if (
            entry.msgidPlural !== other.msgidPlural ||
            entry.msgstr.join('\u0000') !== other.msgstr.join('\u0000')
        )
            problems.push(`${name}: entry differs ${JSON.stringify(key)}`);
    }
    for (const key of actual.entries.keys())
        if (!expected.entries.has(key))
            problems.push(`${name}: unexpected entry ${JSON.stringify(key)}`);
    return problems;
}

// Names the compiled catalogues (MO, Jed JSON and JS wrappers) that the committed
// copies lack or hold with different content. MO files are compared entry by
// entry, so a different gettext build does not fail a clean tree; the Jed JSON
// and JS wrappers are written by this script and compared as bytes. Check mode
// compiles into a temporary directory and calls this, so a PO edit cannot pass
// with stale compiled files.
export async function compareCompiledCatalogues(expectedDir, actualDir) {
    const problems = [];
    for (const name of (await readdir(expectedDir)).sort()) {
        const expected = await readFile(join(expectedDir, name));
        const current = await readFile(join(actualDir, name)).catch((error) => {
            if (error.code === 'ENOENT') return null;
            throw error;
        });
        if (current === null) problems.push(`missing ${name}`);
        else if (name.endsWith('.mo'))
            problems.push(...compareMoCatalogues(name, expected, current));
        else if (!expected.equals(current)) problems.push(`outdated ${name}`);
    }
    return problems;
}

// Compiled files in the languages directory whose PO no longer exists: they
// belong to no maintained locale and must not be packaged.
export function orphanedCompiledCatalogues(names, poLocales, { domain, handles }) {
    const known = new Set(poLocales);
    const orphans = [];
    for (const name of names) {
        if (!name.startsWith(`${domain}-`)) continue;
        let locale = null;
        if (name.endsWith('.mo')) locale = name.slice(domain.length + 1, -'.mo'.length);
        else if (name.endsWith('.catalogue-index.json'))
            locale = name.slice(domain.length + 1, -'.catalogue-index.json'.length);
        else
            for (const handle of handles)
                for (const extension of ['.json', '.js']) {
                    const suffix = `-${handle}${extension}`;
                    if (name.endsWith(suffix))
                        locale = name.slice(domain.length + 1, -suffix.length);
                }
        if (locale !== null && locale !== '' && !known.has(locale)) orphans.push(name);
    }
    return orphans.sort();
}

async function main() {
    const [mode, ...args] = process.argv.slice(2);
    if (!['check', 'update', 'compile', 'merge', 'index'].includes(mode))
        fail(
            'usage: i18n.mjs <check|update|compile> --config PATH [--wp-cli PATH]\n' +
                '       i18n.mjs merge --config PATH [(--translations FOLDER | --corrections FOLDER)]\n' +
                '       i18n.mjs index --config PATH',
        );
    const allowed =
        mode === 'merge'
            ? ['--config', '--translations', '--corrections']
            : mode === 'index'
              ? ['--config']
              : ['--config', '--wp-cli'];
    const options = {};
    for (let i = 0; i < args.length; i++) {
        if (!allowed.includes(args[i]) || !args[i + 1])
            fail(`unknown or incomplete option: ${args[i]}`);
        options[args[i].slice(2)] = args[++i];
    }
    if (!options.config) fail('--config is required');
    if (mode === 'merge' && options.translations && options.corrections)
        fail('--translations and --corrections are mutually exclusive; pass only one of them');
    const configFile = resolve(options.config);
    const root = dirname(configFile);
    if ((await lstat(configFile)).isSymbolicLink()) fail('symlink config rejected');
    const config = JSON.parse(await readFile(configFile, 'utf8'));
    if (
        config.version !== 1 ||
        !/^[a-z0-9][a-z0-9-]*$/.test(config.domain) ||
        !Array.isArray(config.sourceRoots) ||
        !config.sourceRoots.length ||
        !Array.isArray(config.exclude) ||
        typeof config.languages !== 'string' ||
        !Array.isArray(config.handles) ||
        !config.handles.length ||
        config.typedProjection !== true ||
        (config.toolchain !== undefined && typeof config.toolchain !== 'string')
    )
        fail('invalid v1 config');
    if (
        config.handles.some(
            (handle) => typeof handle !== 'string' || !/^[a-z0-9][a-z0-9-]*$/.test(handle),
        ) ||
        new Set(config.handles).size !== config.handles.length
    )
        fail('invalid handles');
    // Expected plural-form count per locale. A catalogue's own Plural-Forms header
    // is not trusted: a wrong header with matching arrays would compile cleanly.
    if (
        config.plurals !== undefined &&
        (typeof config.plurals !== 'object' ||
            config.plurals === null ||
            Array.isArray(config.plurals) ||
            Object.entries(config.plurals).some(
                ([locale, count]) =>
                    !/^[A-Za-z][A-Za-z0-9_@-]*$/.test(locale) ||
                    !Number.isInteger(count) ||
                    count < 1,
            ))
    )
        fail('invalid plurals');
    const sourceRoots = await Promise.all(config.sourceRoots.map((path) => safePath(root, path)));
    const languages = await safePath(root, config.languages, false);
    if (mode === 'index') return indexCatalogues({ root, config, languages });
    if (mode === 'merge') return merge({ config, languages, options });
    const files = await collect(root, sourceRoots, config.exclude.map(globPattern));
    if (!files.length) fail('no maintained source files found');
    const toolchain = await safePath(root, config.toolchain ?? '.');
    if (!(await stat(toolchain)).isDirectory()) fail(`toolchain is not a directory: ${toolchain}`);
    const require = createRequire(join(toolchain, 'package.json'));
    const ts = require('typescript');
    // Without a path, use the workstation's copy of the pinned WP-CLI.
    const configuredWpCli =
        options['wp-cli'] || process.env.FREE_LIBRARY_WP_CLI || process.env.IARF_WP_CLI;
    const wpCli = configuredWpCli
        ? resolve(configuredWpCli)
        : (await stat(PINNED_WP_CLI).catch(() => null))?.isFile()
          ? PINNED_WP_CLI
          : LEGACY_PINNED_WP_CLI;
    if (!(await stat(wpCli).catch(() => null))?.isFile())
        fail(`WP-CLI missing: ${wpCli}; pass --wp-cli or set FREE_LIBRARY_WP_CLI`);
    const temp = await mkdtemp(join(tmpdir(), 'free-library-i18n-'));
    const report = { dynamic: [], wrappers: [], foreign: [] };
    try {
        const projection = join(temp, 'projection');
        const lineMap = new Map();
        const allCalls = [];
        const jsFiles = [];
        const occupied = new Set();
        for (const file of files) {
            const rel = relPath(root, file);
            const ext = extname(file);
            const projected =
                ext === '.ts' || ext === '.tsx' ? rel.slice(0, -ext.length) + '.js' : rel;
            if (occupied.has(projected))
                fail(`source projection collision: ${rel} -> ${projected}`);
            occupied.add(projected);
            const output = join(projection, projected);
            await mkdir(dirname(output), { recursive: true });
            const original = await readFile(file, 'utf8');
            if (JS_EXTENSIONS.has(ext)) {
                jsFiles.push(rel);
                const originalCalls = enumerate(ts, original, rel, config.domain, report);
                allCalls.push(...originalCalls);
                if (ext === '.ts' || ext === '.tsx') {
                    const compiled = ts.transpileModule(original, {
                        fileName: rel,
                        compilerOptions: {
                            target: ts.ScriptTarget.ES2022,
                            module: ts.ModuleKind.ESNext,
                            jsx: ts.JsxEmit.ReactJSX,
                            sourceMap: true,
                            removeComments: false,
                        },
                    });
                    const emitted = compiled.outputText.replace(
                        /^\/\/# sourceMappingURL=.*(?:\n|$)/gm,
                        '',
                    );
                    const map = JSON.parse(compiled.sourceMapText);
                    const projectedCalls = enumerate(ts, emitted, projected, config.domain, {
                        dynamic: [],
                        wrappers: [],
                        foreign: [],
                    });
                    if (
                        projectedCalls.length !== originalCalls.length ||
                        projectedCalls.some((call, i) => call.key !== originalCalls[i].key)
                    )
                        fail(`typed projection changed gettext calls: ${rel}`);
                    const sourceLines = projectedCalls.map((call, i) => {
                        const sourceLine = sourceMappedLine(ts, map.mappings, emitted, call.start);
                        if (sourceLine !== originalCalls[i].line)
                            fail(
                                `source-map position mismatch: ${rel}:${originalCalls[i].line} projected as ${projected}:${call.line} -> ${sourceLine}`,
                            );
                        return sourceLine;
                    });
                    const isolated = isolateProjectedCalls(emitted, projectedCalls, projected);
                    const isolatedCalls = enumerate(ts, isolated, projected, config.domain, {
                        dynamic: [],
                        wrappers: [],
                        foreign: [],
                    });
                    if (
                        isolatedCalls.length !== originalCalls.length ||
                        isolatedCalls.some((call, i) => call.key !== originalCalls[i].key)
                    )
                        fail(`isolated projection changed gettext calls: ${rel}`);
                    const generatedLines = new Map();
                    isolatedCalls.forEach((call, i) => {
                        const existing = generatedLines.get(call.line);
                        if (existing && existing !== sourceLines[i])
                            fail(`ambiguous isolated source line: ${projected}:${call.line}`);
                        generatedLines.set(call.line, sourceLines[i]);
                        lineMap.set(`${projected}:${call.line}`, `${rel}:${sourceLines[i]}`);
                    });
                    lineMap.set(`${projected}:*`, rel);
                    await writeFile(output, isolated);
                } else await copyFile(file, output);
            } else await copyFile(file, output);
        }
        const pot = join(temp, `${config.domain}.pot`);
        command(
            'php',
            [
                wpCli,
                'i18n',
                'make-pot',
                projection,
                pot,
                `--domain=${config.domain}`,
                `--slug=${config.domain}`,
                `--package-name=${config.domain}`,
                '--skip-audit',
                '--headers={"POT-Creation-Date":""}',
            ],
            temp,
        );
        let potText = rewriteReferences(normalizePot(await readFile(pot, 'utf8')), lineMap);
        await writeFile(pot, potText);
        const expected = join(temp, 'expected.pot');
        await writeFile(expected, expectedPot(allCalls));
        command('msgcmp', ['--use-untranslated', pot, expected], temp);
        const checkedPot = join(languages, `${config.domain}.pot`);
        if (mode === 'update') {
            await mkdir(languages, { recursive: true });
            await writeFile(checkedPot, potText);
            console.log(`POT updated: ${checkedPot}`);
        } else {
            const current = await readFile(checkedPot, 'utf8').catch(() =>
                fail(`missing checked-in POT: ${checkedPot}`),
            );
            if (normalizePot(current) !== potText)
                fail(`POT drift: ${checkedPot}; run update intentionally`);
            console.log(`POT current: ${config.domain}`);
        }
        for (const [name, list] of Object.entries(report))
            console.log(`${name}: ${list.length}${list.length ? '\n  ' + list.join('\n  ') : ''}`);
        if (mode === 'check') await checkCatalogueIndexes({ root, config, languages });
        if (mode !== 'compile' && mode !== 'check') return;
        const target = `build/${config.domain}.js`;
        let useMap = null;
        if (allCalls.length) {
            const jsProjection = join(temp, 'js');
            for (const rel of jsFiles) {
                const projected = rel.replace(/\.tsx?$/, '.js');
                await mkdir(dirname(join(jsProjection, projected)), {
                    recursive: true,
                });
                await copyFile(join(projection, projected), join(jsProjection, projected));
            }
            const jsPot = join(temp, 'js.pot');
            command(
                'php',
                [
                    wpCli,
                    'i18n',
                    'make-pot',
                    jsProjection,
                    jsPot,
                    `--domain=${config.domain}`,
                    `--slug=${config.domain}`,
                    `--package-name=${config.domain}`,
                    '--skip-audit',
                    '--headers={"POT-Creation-Date":""}',
                ],
                temp,
            );
            const jsPotText = rewriteReferences(
                normalizePot(await readFile(jsPot, 'utf8')),
                lineMap,
            );
            await writeFile(jsPot, jsPotText);
            command('msgcmp', ['--use-untranslated', jsPot, expected], temp);
            const sourceRefs = references(jsPotText);
            const expectedRefs = new Set(jsFiles);
            for (const ref of sourceRefs)
                if (!expectedRefs.has(ref)) fail(`unmapped JS source reference: ${ref}`);
            const mapping = Object.fromEntries([...sourceRefs].map((ref) => [ref, target]));
            if (Object.keys(mapping).length !== sourceRefs.size) fail('incomplete JS use-map');
            useMap = join(temp, 'use-map.json');
            await writeFile(useMap, JSON.stringify(mapping));
        }
        const indexMeta = await catalogueIndexMeta(root, config);
        const localeFiles = (await readdir(languages))
            .filter((name) => name.startsWith(`${config.domain}-`) && name.endsWith('.po'))
            .sort();
        // Check mode compiles beside the sources and compares afterwards; only
        // compile mode writes the committed catalogues.
        const compiled = mode === 'check' ? join(temp, 'compiled') : languages;
        if (mode === 'check') await mkdir(compiled, { recursive: true });
        for (const name of localeFiles) {
            const locale = name.slice(config.domain.length + 1, -3);
            if (!/^[A-Za-z][A-Za-z0-9_@-]*$/.test(locale))
                fail(`invalid PO locale filename: ${name}`);
            const po = join(languages, name);
            if ((await lstat(po)).isSymbolicLink()) fail(`symlink PO rejected: ${po}`);
            const expectedPlurals = Object.hasOwn(config.plurals ?? {}, locale)
                ? config.plurals[locale]
                : undefined;
            if (!Number.isInteger(expectedPlurals))
                fail(`no expected plural count for ${locale}: add it to "plurals" in the config`);
            const poText = await readFile(po, 'utf8');
            const declared = /"Plural-Forms:\s*nplurals\s*=\s*(\d+)\s*;/.exec(poText);
            if (!declared || Number(declared[1]) !== expectedPlurals)
                fail(`${name} must declare nplurals=${expectedPlurals} in Plural-Forms`);
            command('msgcmp', ['--use-untranslated', po, checkedPot], temp);
            const moTemp = join(temp, `${config.domain}-${locale}.mo`);
            const poStatistics = command(
                'msgfmt',
                ['--check', '--check-format', '--statistics', '-o', moTemp, po],
                temp,
            ).trim();
            if (!allCalls.length) {
                await copyFile(moTemp, join(compiled, `${config.domain}-${locale}.mo`));
                if (mode === 'compile') {
                    const indexCount = await writeCatalogueIndex(
                        languages,
                        config,
                        locale,
                        po,
                        indexMeta,
                    );
                    console.log(
                        `${locale}: PHP-only catalogue; catalogue index ${indexCount} entries; PO ${poStatistics || 'no entries'}`,
                    );
                } else
                    console.log(
                        `${locale}: PHP-only catalogue; PO ${poStatistics || 'no entries'}`,
                    );
                continue;
            }
            const jedDir = join(temp, `jed-${locale}`);
            await mkdir(jedDir);
            command(
                'php',
                [
                    wpCli,
                    'i18n',
                    'make-json',
                    po,
                    jedDir,
                    `--domain=${config.domain}`,
                    '--no-purge',
                    `--use-map=${useMap}`,
                ],
                temp,
            );
            const produced = (await readdir(jedDir)).filter((file) => file.endsWith('.json'));
            const hash = createHash('md5').update(target).digest('hex');
            const exact = `${config.domain}-${locale}-${hash}.json`;
            if (produced.length !== 1 || produced[0] !== exact)
                fail(`Jed output mapping mismatch for ${locale}: ${produced.join(', ')}`);
            const jed = JSON.parse(await readFile(join(jedDir, exact), 'utf8'));
            const messages = jed?.locale_data?.messages;
            if (!messages || typeof messages !== 'object') fail(`invalid Jed output: ${locale}`);
            const expectedEntries = expectedJedEntries(allCalls);
            const translated = new Set(
                parsePo(poText)
                    .entries.filter((entry) => entry.translated)
                    .map((entry) => entryKey(entry.msgctxt, entry.msgid)),
            );
            const actualKeys = Object.keys(messages).filter((key) => key !== '');
            const unexpected = actualKeys.filter((key) => !expectedEntries.has(key));
            if (unexpected.length)
                fail(
                    `Jed coverage mismatch for ${locale}: not gettext calls: ${unexpected.join(', ')}`,
                );
            // make-json leaves untranslated entries out (wp.i18n falls back to the
            // English), so only a translated entry may be absent from the Jed file.
            const absent = [...expectedEntries.keys()].filter(
                (key) => !Object.hasOwn(messages, key) && translated.has(key),
            );
            if (absent.length)
                fail(
                    `Jed coverage mismatch for ${locale}: translated but absent: ${absent.join(', ')}`,
                );
            const jedPlurals = Number(
                /nplurals\s*=\s*(\d+)/.exec(messages['']?.['plural-forms'] ?? '')?.[1] ?? 0,
            );
            if (jedPlurals !== expectedPlurals)
                fail(`Jed Plural-Forms for ${locale} must declare nplurals=${expectedPlurals}`);
            for (const [key, plural] of expectedEntries)
                if (
                    Object.hasOwn(messages, key) &&
                    (!Array.isArray(messages[key]) ||
                        (plural &&
                            messages[key].length !== expectedPlurals &&
                            !messages[key].every((form) => form === '')))
                )
                    fail(`Jed context/plural mismatch for ${locale}: ${key}`);
            await copyFile(moTemp, join(compiled, `${config.domain}-${locale}.mo`));
            const jedText = await readFile(join(jedDir, exact), 'utf8');
            for (const handle of config.handles) {
                await copyFile(
                    join(jedDir, exact),
                    join(compiled, `${config.domain}-${locale}-${handle}.json`),
                );
                await writeFile(
                    join(compiled, `${config.domain}-${locale}-${handle}.js`),
                    translationScript(config.domain, jedText),
                );
            }
            if (mode === 'compile') {
                const indexCount = await writeCatalogueIndex(
                    languages,
                    config,
                    locale,
                    po,
                    indexMeta,
                );
                console.log(
                    `${locale}: ${actualKeys.length} JS messages, ${config.handles.length} handles; catalogue index ${indexCount} entries; PO ${poStatistics || 'no entries'}`,
                );
            } else {
                console.log(
                    `${locale}: ${actualKeys.length} JS messages, ${config.handles.length} handles; PO ${poStatistics || 'no entries'}`,
                );
            }
        }
        if (mode === 'check') {
            const stale = await compareCompiledCatalogues(compiled, languages);
            if (stale.length)
                fail(
                    `compiled catalogues out of date; run npm run i18n:compile:\n  ${stale.join('\n  ')}`,
                );
            const orphans = orphanedCompiledCatalogues(
                await readdir(languages),
                localeFiles.map((name) => name.slice(config.domain.length + 1, -'.po'.length)),
                { domain: config.domain, handles: config.handles },
            );
            if (orphans.length)
                fail(
                    `compiled catalogues without a PO: ${orphans.join(', ')}; remove them or restore the language file`,
                );
            console.log('compiled catalogues current');
        }
    } finally {
        await rm(temp, { recursive: true, force: true });
    }
}
if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url))
    main().catch((error) => {
        console.error(`i18n: ${error.message}`);
        process.exitCode = 1;
    });

// The language files beside the template: what they still lack, bringing them in step,
// writing translations into them, and applying reviewed corrections to entries that
// already have one. WP-CLI's `i18n update-po` is not used for this: it
// rewraps every reference and reorders the header of the files, and these catalogues
// keep their layout. Here a file only ever gains entries at its end (untranslated, as the
// template has them) and loses the blocks of retired entries; every other line stays.
// References are not compared: they go stale with every edit above them.
//
// This module is kept byte-identical in the Free Library and Post Library checkouts; a
// test in each pins its SHA-256, so a change must land in both copies together.
// correctTranslations() is ported from the Network's scripts/i18n-catalogue.mjs, which
// is the reference implementation for the corrections file shape.
import { createHash } from 'node:crypto';

const UNESCAPES = { n: '\n', t: '\t', r: '\r', '"': '"', '\\': '\\' };
const FIELD = /^(msgctxt|msgid_plural|msgid|msgstr(?:\[(\d+)\])?)\s+(".*")$/;
const PRINTF = /%(?:(\d+)\$)?([sdfu])/g;
const BRACES = /\{[a-z][A-Za-z0-9_]*\}/g;
const MARKUP = /<\/?[a-z][a-z0-9]*\s*\/?>/g;

function unquote(line) {
    const match = /^"(.*)"$/.exec(line.trim());
    if (!match) throw new Error(`malformed PO string: ${line}`);
    return match[1].replace(/\\(.)/g, (_, ch) => {
        if (!(ch in UNESCAPES)) throw new Error(`unsupported PO escape \\${ch}: ${line}`);
        return UNESCAPES[ch];
    });
}
function quote(value) {
    return `"${value.replace(/[\\"\n\t\r]/g, (ch) => ({ '\\': '\\\\', '"': '\\"', '\n': '\\n', '\t': '\\t', '\r': '\\r' })[ch])}"`;
}
function blocks(text) {
    return text.replace(/\n+$/, '').split(/\n(?:[ \t]*\n)+/);
}

// The key gettext and the Jed catalogues use: the context, if any, then the message.
export function entryKey(msgctxt, msgid) {
    return msgctxt === null ? msgid : `${msgctxt}\u0004${msgid}`;
}
// A short, stable name for an entry in a work file: it survives the template being
// regenerated, because it depends on the context and the message only.
export function entryId(entry) {
    return createHash('sha256')
        .update(entryKey(entry.msgctxt, entry.msgid))
        .digest('hex')
        .slice(0, 10);
}

function parseBlock(block) {
    const lines = [];
    const fields = {};
    const msgstr = [];
    let current = null;
    for (const text of block.split('\n')) {
        if (text.startsWith('#')) {
            lines.push({ text, field: null });
            current = null;
            continue;
        }
        const match = FIELD.exec(text);
        if (match) {
            current = match[1].startsWith('msgstr') ? 'msgstr' : match[1];
            if (current === 'msgstr') msgstr[Number(match[2] ?? 0)] = unquote(match[3]);
            else fields[current] = unquote(match[3]);
            lines.push({ text, field: current, form: Number(match[2] ?? 0) });
            continue;
        }
        if (!text.startsWith('"') || !current) throw new Error(`malformed PO line: ${text}`);
        const form = lines[lines.length - 1].form;
        if (current === 'msgstr') msgstr[form] += unquote(text);
        else fields[current] += unquote(text);
        lines.push({ text, field: current, form });
    }
    if (fields.msgid === undefined) return null;
    const comments = (prefix) =>
        lines
            .filter(({ text }) => text.startsWith(prefix))
            .map(({ text }) => text.slice(prefix.length).trim());
    const flags = comments('#,').flatMap((line) =>
        line
            .split(',')
            .map((flag) => flag.trim())
            .filter(Boolean),
    );
    const references = comments('#:')
        .flatMap((line) => line.split(/\s+/))
        .filter(Boolean);
    return {
        block,
        lines,
        msgctxt: fields.msgctxt ?? null,
        msgid: fields.msgid,
        msgidPlural: fields.msgid_plural ?? null,
        msgstr,
        notes: comments('#.'),
        references,
        files: [...new Set(references.map((reference) => reference.replace(/:\d+$/, '')))],
        flags,
        translated:
            msgstr.length > 0 && msgstr.every((form) => form !== '') && !flags.includes('fuzzy'),
    };
}

export function parsePo(text) {
    let header = null;
    const entries = [];
    for (const block of blocks(text)) {
        const entry = parseBlock(block);
        if (!entry) continue;
        if (entry.msgid === '' && entry.msgctxt === null) {
            header = entry;
            continue;
        }
        entries.push({ ...entry, key: entryKey(entry.msgctxt, entry.msgid) });
    }
    const pluralForms = /^Plural-Forms:\s*(.*)$/m.exec(header?.msgstr[0] ?? '')?.[1].trim() ?? null;
    const nplurals = Number(/nplurals\s*=\s*(\d+)/.exec(pluralForms ?? '')?.[1]);
    return {
        pluralForms,
        nplurals: Number.isInteger(nplurals) && nplurals > 0 ? nplurals : 2,
        entries,
    };
}

// Placeholders and markup a translation must keep: printf conversions (unnumbered ones
// take their position), {names} and the <tags> interpolate() and the PHP strings use.
function signature(text) {
    let position = 0;
    const tokens = [...text.matchAll(PRINTF)].map(
        ([, number, type]) => `%${number ?? ++position}$${type}`,
    );
    tokens.push(...(text.match(BRACES) ?? []));
    tokens.push(...(text.match(MARKUP) ?? []).map((tag) => tag.replace(/\s+/g, '')));
    return tokens.sort().join(' ');
}
function edges(text) {
    return `${/^\s*/.exec(text)[0]}|${/\s*$/.exec(text)[0]}`;
}

// What stops a translation going into the file (errors) and what deserves a second look
// (warnings). A plural entry takes one form per plural form of the language, each of
// which may follow the singular or the plural English.
export function translationProblems(entry, value, nplurals) {
    const plural = entry.msgidPlural !== null;
    const forms = plural ? value : [value];
    if (
        !Array.isArray(forms) ||
        forms.length !== (plural ? nplurals : 1) ||
        forms.some((form) => typeof form !== 'string')
    )
        return {
            errors: [
                plural ? `expected a list of ${nplurals} plural forms` : 'expected one string',
            ],
            warnings: [],
        };
    const allowed = new Set([
        signature(entry.msgid),
        ...(plural ? [signature(entry.msgidPlural)] : []),
    ]);
    const errors = [];
    const warnings = [];
    forms.forEach((form, index) => {
        const label = plural ? `form ${index}: ` : '';
        if (!form.trim()) {
            errors.push(`${label}empty`);
            return;
        }
        if (!allowed.has(signature(form)))
            errors.push(
                `${label}placeholders or markup differ from the English (${signature(form) || 'none'} for ${[...allowed].map((s) => s || 'none').join(' or ')})`,
            );
        if (edges(form) !== edges(entry.msgid))
            errors.push(`${label}leading or trailing space differs from the English`);
        if (form === entry.msgid && /[A-Za-z]{5}/.test(form))
            warnings.push(`${label}same as the English`);
    });
    return { errors, warnings };
}

// Writes translations into the entries of one language file that have none yet. A value
// for an entry that already has the same translation is accepted and left alone; a
// different one is refused, so that a work file cannot overwrite reviewed text.
export function fillTranslations(text, translations, expectedPlurals = null) {
    const catalogue = parsePo(text);
    const nplurals =
        Number.isInteger(expectedPlurals) && expectedPlurals > 0
            ? expectedPlurals
            : catalogue.nplurals;
    const byId = new Map(catalogue.entries.map((entry) => [entryId(entry), entry]));
    const errors = [];
    const warnings = [];
    const replaced = new Map();
    let unchanged = 0;
    for (const [id, value] of Object.entries(translations)) {
        const entry = byId.get(id);
        if (!entry) {
            errors.push(`${id}: not in this language file (the template may have changed)`);
            continue;
        }
        const label = `${id} ${JSON.stringify(entry.msgid.slice(0, 60))}`;
        const problems = translationProblems(entry, value, nplurals);
        for (const warning of problems.warnings) warnings.push(`${label}: ${warning}`);
        if (problems.errors.length) {
            for (const error of problems.errors) errors.push(`${label}: ${error}`);
            continue;
        }
        const forms = entry.msgidPlural === null ? [value] : value;
        if (entry.translated) {
            if (forms.join('\u0000') === entry.msgstr.join('\u0000')) unchanged++;
            else
                errors.push(
                    `${label}: already translated differently; change it in the language file`,
                );
            continue;
        }
        const lines = entry.lines
            .filter(({ field }) => field !== 'msgstr')
            .map(({ text: line }) => {
                if (!line.startsWith('#,')) return line;
                const flags = line
                    .slice(2)
                    .split(',')
                    .map((flag) => flag.trim())
                    .filter((flag) => flag && flag !== 'fuzzy');
                return flags.length ? `#, ${flags.join(', ')}` : null;
            })
            .filter((line) => line !== null);
        lines.push(
            ...(entry.msgidPlural === null
                ? [`msgstr ${quote(forms[0])}`]
                : forms.map((form, index) => `msgstr[${index}] ${quote(form)}`)),
        );
        replaced.set(entry.block, lines.join('\n'));
    }
    const output = `${blocks(text)
        .map((block) => replaced.get(block) ?? block)
        .join('\n\n')}\n`;
    return {
        text: output,
        filled: replaced.size,
        unchanged,
        untranslated: parsePo(output).entries.filter((entry) => !entry.translated).length,
        errors,
        warnings,
    };
}

export const CORRECTIONS_FORMAT = 'iarf-catalogue-corrections/1';

function correctionForms(value, plural, nplurals) {
    if (plural)
        return Array.isArray(value) &&
            value.length === nplurals &&
            value.every((form) => typeof form === 'string')
            ? value
            : null;
    return typeof value === 'string' ? [value] : null;
}
function sameForms(left, right) {
    return (
        left !== null &&
        right !== null &&
        left.length === right.length &&
        left.every((form, index) => form === right[index])
    );
}

// Applies reviewed wording corrections to entries that already have a translation. Ported
// from the Network's scripts/i18n-catalogue.mjs correctTranslations(), which is the
// reference implementation for this file shape. `file` is one parsed corrections file
// and `expected` must give the product (the config's text domain) and the locale (from
// the file name) it has to name; both are required, so a caller cannot lose those checks
// by forgetting them. `expected.nplurals`, when given, replaces the PO header's
// plural count. A correction may only replace the entry's msgstr forms: `expect`
// must be that text exactly, so a correction made against older wording cannot land
// silently, and `replace` must pass the same checks as a merge. Only the msgstr lines
// change; comments, references and flags are kept as they are.
export function correctTranslations(text, file, expected) {
    const { product, locale } = expected ?? {};
    const configuredPlurals = expected?.nplurals;
    const pluralOverride =
        Number.isInteger(configuredPlurals) && configuredPlurals > 0 ? configuredPlurals : null;
    if (!product) throw new Error('correctTranslations requires expected.product');
    if (!locale) throw new Error('correctTranslations requires expected.locale');
    const errors = [];
    const warnings = [];
    const untranslated = (source) =>
        parsePo(source).entries.filter((entry) => !entry.translated).length;
    if (!file || typeof file !== 'object' || Array.isArray(file)) {
        errors.push('corrections file must be an object');
        return {
            text,
            corrected: 0,
            unchanged: 0,
            untranslated: untranslated(text),
            errors,
            warnings,
        };
    }
    if (file.format !== CORRECTIONS_FORMAT) errors.push(`format must be "${CORRECTIONS_FORMAT}"`);
    if (file.product !== product) errors.push(`product must be "${product}"`);
    if (file.locale !== locale) errors.push(`locale must be "${locale}" (from the file name)`);
    if (!Array.isArray(file.corrections)) errors.push('no "corrections" array');
    if (errors.length)
        return {
            text,
            corrected: 0,
            unchanged: 0,
            untranslated: untranslated(text),
            errors,
            warnings,
        };

    const catalogue = parsePo(text);
    const nplurals = pluralOverride ?? catalogue.nplurals;
    const byKey = new Map(catalogue.entries.map((entry) => [entry.key, entry]));
    const replaced = new Map();
    const seen = new Set();
    let unchanged = 0;
    file.corrections.forEach((correction, index) => {
        const fallback = `correction ${index + 1}`;
        if (!correction || typeof correction !== 'object' || Array.isArray(correction)) {
            errors.push(`${fallback}: must be an object`);
            return;
        }
        if (!('msgctxt' in correction)) {
            errors.push(`${fallback}: msgctxt must be present (null or a string)`);
            return;
        }
        if (correction.msgctxt !== null && typeof correction.msgctxt !== 'string') {
            errors.push(`${fallback}: msgctxt must be null or a string`);
            return;
        }
        if (typeof correction.msgid !== 'string') {
            errors.push(`${fallback}: msgid must be a string`);
            return;
        }
        const label = `${entryId(correction)} ${JSON.stringify(correction.msgid.slice(0, 60))}`;
        const entry = byKey.get(entryKey(correction.msgctxt, correction.msgid));
        if (!entry) {
            errors.push(`${label}: not in this language file (the template may have changed)`);
            return;
        }
        if (seen.has(entry.key)) {
            errors.push(`${label}: duplicate correction for this entry`);
            return;
        }
        seen.add(entry.key);
        if ('id' in correction && correction.id !== undefined && correction.id !== entryId(entry)) {
            errors.push(
                `${label}: id ${JSON.stringify(correction.id)} does not match this entry (expected "${entryId(entry)}")`,
            );
            return;
        }
        if (
            'msgid_plural' in correction &&
            correction.msgid_plural !== undefined &&
            correction.msgid_plural !== entry.msgidPlural
        ) {
            errors.push(`${label}: msgid_plural does not match this entry`);
            return;
        }
        if (!entry.translated) {
            const reason = entry.flags.includes('fuzzy')
                ? 'fuzzy'
                : entry.msgstr.every((form) => !form)
                  ? 'empty'
                  : 'partly filled';
            errors.push(
                `${label}: entry is ${reason}; only translated entries can be corrected, so use the normal merge for it`,
            );
            return;
        }
        const plural = entry.msgidPlural !== null;
        if (
            plural &&
            (entry.msgstr.length < nplurals ||
                entry.msgstr.some((form) => typeof form !== 'string'))
        ) {
            errors.push(
                `${label}: entry is partly filled; only translated entries can be corrected, so use the normal merge for it`,
            );
            return;
        }
        const current = plural
            ? correctionForms(entry.msgstr, true, nplurals)
            : correctionForms(entry.msgstr[0], false, nplurals);
        const expect = correctionForms(correction.expect, plural, nplurals);
        if (!sameForms(expect, current)) {
            errors.push(
                `${label}: expect differs from the current translation (changed since the correction was made)`,
            );
            return;
        }
        if (sameForms(correctionForms(correction.replace, plural, nplurals), expect)) {
            unchanged++;
            return;
        }
        const problems = translationProblems(entry, correction.replace, nplurals);
        for (const warning of problems.warnings) warnings.push(`${label}: ${warning}`);
        if (problems.errors.length) {
            for (const error of problems.errors) errors.push(`${label}: ${error}`);
            return;
        }
        const forms = plural ? correction.replace : [correction.replace];
        const lines = entry.lines
            .filter(({ field }) => field !== 'msgstr')
            .map(({ text: line }) => line);
        lines.push(
            ...(plural
                ? forms.map((form, formIndex) => `msgstr[${formIndex}] ${quote(form)}`)
                : [`msgstr ${quote(forms[0])}`]),
        );
        replaced.set(entry.block, lines.join('\n'));
    });
    const output = `${blocks(text)
        .map((block) => replaced.get(block) ?? block)
        .join('\n\n')}\n`;
    return {
        text: output,
        corrected: replaced.size,
        unchanged,
        untranslated: untranslated(output),
        errors,
        warnings,
    };
}

// References are wrapped as the catalogues have them: as many to a line as fit in 78 columns.
function referenceLines(references) {
    const lines = [];
    let line = '#:';
    for (const file of references) {
        if (line !== '#:' && `${line} ${file}`.length > 78) {
            lines.push(line);
            line = '#:';
        }
        line += ` ${file}`;
    }
    if (line !== '#:') lines.push(line);
    return lines;
}

// Brings one language file in step with the template. Entries the file lacks are appended
// in template order, untranslated (one empty msgstr per plural form of the file's own
// header); blocks of entries the template dropped are removed. Nothing else is touched.
export function syncPo(text, template) {
    const catalogue = parsePo(text);
    const wanted = new Set(template.entries.map((entry) => entry.key));
    const held = new Set(catalogue.entries.map((entry) => entry.key));
    const retired = catalogue.entries.filter((entry) => !wanted.has(entry.key));
    const dropped = new Set(retired.map((entry) => entry.block));
    const absent = template.entries.filter((entry) => !held.has(entry.key));
    const appended = absent.map((entry) => {
        const lines = [];
        let referenced = false;
        for (const { text: line, field } of entry.lines) {
            if (field === 'msgstr') continue;
            if (line.startsWith('#:')) {
                if (!referenced) lines.push(...referenceLines(entry.references));
                referenced = true;
                continue;
            }
            lines.push(line);
        }
        lines.push(
            ...(entry.msgidPlural === null
                ? ['msgstr ""']
                : Array.from({ length: catalogue.nplurals }, (_, form) => `msgstr[${form}] ""`)),
        );
        return lines.join('\n');
    });
    const kept = blocks(text).filter((block) => !dropped.has(block));
    return {
        text: `${[...kept, ...appended].join('\n\n')}\n`,
        added: absent.length,
        retired: retired.length,
    };
}

export const CATALOGUE_INDEX_FORMAT = 'iarf-catalogue-index/1';

// The index one product ships beside its compiled catalogues (see Site
// Platform contracts/catalogue-index/v1): its translated, not fuzzy,
// entries, so a reviewer can find a string by the wording they saw and
// propose a correction. `po` is the PO file's bytes (a string is read as
// UTF-8), and `meta` must give the product (the text domain), its label,
// its version and the locale. Entries come out sorted by id, with the
// TR-41 entry id, so the same PO gives byte-identical output.
export function buildCatalogueIndex(po, meta) {
    const { product, label, version, locale } = meta ?? {};
    if (!product) throw new Error('buildCatalogueIndex requires meta.product');
    if (!label) throw new Error('buildCatalogueIndex requires meta.label');
    if (!version) throw new Error('buildCatalogueIndex requires meta.version');
    if (!locale) throw new Error('buildCatalogueIndex requires meta.locale');
    const bytes = typeof po === 'string' ? Buffer.from(po, 'utf8') : po;
    if (!Buffer.isBuffer(bytes))
        throw new Error('buildCatalogueIndex requires the PO bytes or text');
    const catalogue = parsePo(bytes.toString('utf8'));
    const entries = [];
    const seen = new Set();
    for (const entry of catalogue.entries) {
        if (!entry.translated) continue;
        const id = entryId(entry);
        if (seen.has(id))
            throw new Error(
                `duplicate catalogue index id ${id} for ${JSON.stringify(entry.msgid.slice(0, 60))}`,
            );
        seen.add(id);
        const plural = entry.msgidPlural !== null;
        if (plural) {
            if (
                entry.msgstr.length !== catalogue.nplurals ||
                entry.msgstr.some((form) => typeof form !== 'string')
            )
                throw new Error(
                    `${id} ${JSON.stringify(entry.msgid.slice(0, 60))}: plural entry has ${entry.msgstr.length} forms, expected nplurals=${catalogue.nplurals}`,
                );
        } else if (entry.msgstr.length !== 1 || typeof entry.msgstr[0] !== 'string') {
            throw new Error(
                `${id} ${JSON.stringify(entry.msgid.slice(0, 60))}: singular entry does not carry one form`,
            );
        }
        entries.push({
            id,
            msgctxt: entry.msgctxt,
            msgid: entry.msgid,
            msgid_plural: entry.msgidPlural,
            comments: [...entry.notes],
            files: [...entry.files],
            flags: [...entry.flags],
            msgstr: plural ? null : entry.msgstr[0],
            msgstr_plural: plural ? [...entry.msgstr] : null,
        });
    }
    entries.sort((left, right) => (left.id < right.id ? -1 : left.id > right.id ? 1 : 0));
    return {
        format: CATALOGUE_INDEX_FORMAT,
        product,
        label,
        version,
        locale,
        po_sha256: createHash('sha256').update(bytes).digest('hex'),
        nplurals: catalogue.nplurals,
        entries,
    };
}

// The index as it ships: keys in contract order (the order the object
// above is built in), two-space indent, LF endings and one final newline.
export function catalogueIndexText(index) {
    return `${JSON.stringify(index, null, 2)}\n`;
}

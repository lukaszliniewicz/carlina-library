import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { createHash } from 'node:crypto';
import { existsSync, mkdirSync, mkdtempSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

import { correctTranslations, parsePo } from './i18n-catalogue.mjs';

const script = fileURLToPath(new URL('./i18n.mjs', import.meta.url));
const fixtures = fileURLToPath(new URL('../tests/fixtures/i18n-corrections/', import.meta.url));

function runI18n(args, folder) {
    const { INIT_CWD, ...environment } = process.env;
    return spawnSync(
        process.execPath,
        [script, ...args, '--config', join(folder, 'i18n.config.json')],
        { cwd: folder, encoding: 'utf8', env: environment },
    );
}

const byMsgid = (catalogue, msgid) => catalogue.entries.find((entry) => entry.msgid === msgid);

// scripts/i18n-catalogue.mjs is also vendored, byte-identical, in a sibling plugin. This
// pin hashes only this copy: it does not prove the two copies are equal. It reminds
// whoever changes this copy to make the same change in the other and update both pins.
test('the catalogue module is the shared copy also vendored in a sibling plugin', () => {
    const hash = createHash('sha256')
        .update(readFileSync(fileURLToPath(new URL('./i18n-catalogue.mjs', import.meta.url))))
        .digest('hex');
    assert.equal(hash, 'cf295e27006ee32243ac0c54e54a7981f1c46362bb31331d4f4bdffcb95720a8');
});

// The corrections fixtures are the host's, adapted only in product and catalogue
// names (see docs/INTERFACE_TRANSLATION.md in the host for the file shape).
const fixtureText = (path) => readFileSync(join(fixtures, path), 'utf8');
const fixtureJson = (path) => JSON.parse(fixtureText(path));
const correctionsPo = fixtureText('catalogue/free-library-pl_PL.po');
const correctionsExpected = { product: 'free-library', locale: 'pl_PL' };
const nonMsgstrLines = (text, msgid) =>
    text
        .replace(/\n+$/, '')
        .split(/\n[ \t]*\n/)
        .find((block) => block.includes(`msgid "${msgid}"`))
        .split('\n')
        .filter((line) => !line.startsWith('msgstr'));

test('corrections change a singular and a plural entry, and nothing else in them', () => {
    const result = correctTranslations(
        correctionsPo,
        fixtureJson('valid/pl_PL.json'),
        correctionsExpected,
    );
    assert.deepEqual(result.errors, []);
    assert.deepEqual(result.warnings, []);
    assert.equal(result.corrected, 2);
    assert.equal(result.unchanged, 0);
    assert.equal(result.untranslated, 2, 'the empty and fuzzy fixture entries are left alone');
    const corrected = parsePo(result.text);
    assert.equal(byMsgid(corrected, 'Access until').msgstr[0], 'Dostęp ważny do');
    assert.deepEqual(byMsgid(corrected, '%d comment').msgstr, [
        '%d komentarz',
        '%d komentarze',
        '%d komentarzy w wątku',
    ]);
    assert.equal(byMsgid(corrected, 'Save').msgstr[0], 'Zapisz');
    for (const msgid of ['Access until', '%d comment'])
        assert.deepEqual(
            nonMsgstrLines(result.text, msgid),
            nonMsgstrLines(correctionsPo, msgid),
            `${msgid}: comments, references, context and flags are untouched`,
        );
    assert.deepEqual(
        result.text.split('\n').filter((line, index) => line !== correctionsPo.split('\n')[index]),
        ['msgstr "Dostęp ważny do"', 'msgstr[2] "%d komentarzy w wątku"'],
    );
});

test('a correction that replaces the expected text with itself is unchanged, not an error', () => {
    const file = fixtureJson('valid/pl_PL.json');
    for (const correction of file.corrections) correction.replace = correction.expect;
    const result = correctTranslations(correctionsPo, file, correctionsExpected);
    assert.deepEqual(result.errors, []);
    assert.equal(result.corrected, 0);
    assert.equal(result.unchanged, 2);
    assert.equal(result.text, correctionsPo);
});

test('each kind of faulty correction is refused with its own message', () => {
    const result = correctTranslations(
        correctionsPo,
        fixtureJson('invalid/entries/pl_PL.json'),
        correctionsExpected,
    );
    assert.equal(result.corrected, 0);
    assert.equal(result.errors.length, 9);
    const errors = result.errors.join('\n');
    assert.match(errors, /not in this language file/);
    assert.match(errors, /id "0000000000" does not match this entry/);
    assert.match(errors, /msgid_plural does not match this entry/);
    assert.match(
        errors,
        /expect differs from the current translation \(changed since the correction was made\)/,
    );
    assert.match(errors, /entry is fuzzy; .*use the normal merge for it/);
    assert.match(errors, /entry is empty; .*use the normal merge for it/);
    assert.match(errors, /expected a list of 3 plural forms/);
    assert.match(errors, /placeholders or markup differ from the English/);
    assert.match(errors, /leading or trailing space differs from the English/);
});

test('a corrections file that names the wrong format, product or locale is refused whole', () => {
    const cases = [
        ['format', /format must be "iarf-catalogue-corrections\/1"/],
        ['product', /product must be "free-library"/],
        ['locale', /locale must be "pl_PL" \(from the file name\)/],
    ];
    for (const [folder, pattern] of cases) {
        const result = correctTranslations(
            correctionsPo,
            fixtureJson(`invalid/${folder}/pl_PL.json`),
            correctionsExpected,
        );
        assert.equal(result.corrected, 0, folder);
        assert.equal(result.errors.length, 1, folder);
        assert.match(result.errors[0], pattern);
        assert.equal(result.text, correctionsPo, folder);
    }
});

test('corrections also refuse a missing context, a duplicate, a partly filled entry and a misshapen expect', () => {
    const missingContext = fixtureJson('valid/pl_PL.json');
    delete missingContext.corrections[0].msgctxt;
    assert.match(
        correctTranslations(correctionsPo, missingContext, correctionsExpected).errors.join('\n'),
        /msgctxt must be present \(null or a string\)/,
    );

    const duplicate = fixtureJson('valid/pl_PL.json');
    duplicate.corrections = [duplicate.corrections[0], duplicate.corrections[0]];
    assert.match(
        correctTranslations(correctionsPo, duplicate, correctionsExpected).errors.join('\n'),
        /duplicate correction for this entry/,
    );

    const partlyFilled = {
        format: 'iarf-catalogue-corrections/1',
        product: 'free-library',
        locale: 'pl_PL',
        corrections: [
            {
                msgctxt: null,
                msgid: '%d member',
                msgid_plural: '%d members',
                expect: ['%d członek', '', '%d członków'],
                replace: ['%d członek', '%d członkowie', '%d członków'],
            },
        ],
    };
    const partlyFilledPo = correctionsPo.replace('msgstr[1] "%d członkowie"', 'msgstr[1] ""');
    assert.match(
        correctTranslations(partlyFilledPo, partlyFilled, correctionsExpected).errors.join('\n'),
        /entry is partly filled; .*use the normal merge for it/,
    );

    const misshapen = fixtureJson('valid/pl_PL.json');
    misshapen.corrections = [{ ...misshapen.corrections[0], expect: ['Dostęp do'] }];
    assert.match(
        correctTranslations(correctionsPo, misshapen, correctionsExpected).errors.join('\n'),
        /expect differs from the current translation/,
    );
});

test('corrections require the expected product and locale, so the guard cannot be forgotten', () => {
    const file = fixtureJson('valid/pl_PL.json');
    assert.throws(
        () => correctTranslations(correctionsPo, file),
        /correctTranslations requires expected\.product/,
    );
    assert.throws(
        () => correctTranslations(correctionsPo, file, { product: 'free-library' }),
        /correctTranslations requires expected\.locale/,
    );
    assert.throws(
        () => correctTranslations(correctionsPo, file, { locale: 'pl_PL' }),
        /correctTranslations requires expected\.product/,
    );
});

test('a plural entry with fewer forms than the language needs is partly filled, not changed', () => {
    const fewerForms = correctionsPo
        .split('\n')
        .filter((line) => !line.startsWith('msgstr[2] "%d członków"'))
        .join('\n');
    const file = {
        format: 'iarf-catalogue-corrections/1',
        product: 'free-library',
        locale: 'pl_PL',
        corrections: [
            {
                msgctxt: null,
                msgid: '%d member',
                msgid_plural: '%d members',
                expect: ['%d członek', '%d członkowie'],
                replace: ['%d członek', '%d członkowie', '%d członków'],
            },
        ],
    };
    const result = correctTranslations(fewerForms, file, correctionsExpected);
    assert.equal(result.corrected, 0);
    assert.match(result.errors.join('\n'), /entry is partly filled; .*use the normal merge/);
    assert.doesNotMatch(result.errors.join('\n'), /changed since the correction was made/);
});

test('a correction warning stays a warning, as in a merge', () => {
    const file = fixtureJson('valid/pl_PL.json');
    file.corrections = [{ ...file.corrections[0], replace: 'Access until' }];
    const result = correctTranslations(correctionsPo, file, correctionsExpected);
    assert.deepEqual(result.errors, []);
    assert.equal(result.corrected, 1);
    assert.match(result.warnings.join('\n'), /same as the English/);
});

// The fixture catalogue holds a fuzzy entry so that the refusal tests have one to aim
// at. The runs that apply corrections or translations use it without that entry.
const withoutEntry = (text, msgid) =>
    `${text
        .replace(/\n+$/, '')
        .split(/\n[ \t]*\n/)
        .filter((block) => !block.includes(`msgid "${msgid}"`))
        .join('\n\n')}\n`;

function catalogueFolder({ fuzzyEntry = true, plurals = undefined } = {}) {
    const folder = mkdtempSync(join(tmpdir(), 'iarf-library-i18n-corrections-'));
    try {
        mkdirSync(join(folder, 'languages'));
        mkdirSync(join(folder, 'src'));
        writeFileSync(
            join(folder, 'i18n.config.json'),
            `${JSON.stringify(
                {
                    version: 1,
                    domain: 'free-library',
                    sourceRoots: ['src'],
                    exclude: [],
                    languages: 'languages',
                    handles: ['free-library-fixture'],
                    typedProjection: true,
                    ...(plurals === undefined ? {} : { plurals }),
                },
                null,
                4,
            )}\n`,
        );
        for (const name of ['free-library.pot', 'free-library-pl_PL.po']) {
            const text = fixtureText(`catalogue/${name}`);
            writeFileSync(
                join(folder, 'languages', name),
                fuzzyEntry ? text : withoutEntry(text, '%d change'),
            );
        }
        return folder;
    } catch (error) {
        rmSync(folder, { recursive: true, force: true });
        throw error;
    }
}

function inputFolder(files) {
    const folder = mkdtempSync(join(tmpdir(), 'iarf-library-i18n-input-'));
    for (const [name, data] of Object.entries(files))
        writeFileSync(
            join(folder, name),
            typeof data === 'string' ? data : `${JSON.stringify(data, null, 4)}\n`,
        );
    return folder;
}

test('i18n:merge --corrections applies the valid fixture', () => {
    const folder = catalogueFolder({ fuzzyEntry: false });
    try {
        const poPath = join(folder, 'languages', 'free-library-pl_PL.po');
        const before = readFileSync(poPath, 'utf8');
        const merged = runI18n(['merge', '--corrections', join(fixtures, 'valid')], folder);
        assert.equal(merged.status, 0, merged.stderr);
        assert.match(merged.stdout, /pl_PL: 2 corrected, 0 unchanged; 1 untranslated left/);
        const after = readFileSync(poPath, 'utf8');
        const beforeLines = before.split('\n');
        const afterLines = after.split('\n');
        assert.equal(afterLines.length, beforeLines.length, 'no entry was added or removed');
        const changed = beforeLines
            .map((line, index) => [line, afterLines[index]])
            .filter(([oldLine, newLine]) => oldLine !== newLine);
        assert.deepEqual(changed, [
            ['msgstr "Dostęp do"', 'msgstr "Dostęp ważny do"'],
            ['msgstr[2] "%d komentarzy"', 'msgstr[2] "%d komentarzy w wątku"'],
        ]);
    } finally {
        rmSync(folder, { recursive: true, force: true });
    }
});

test('i18n:merge --corrections writes nothing when a corrections file is faulty', () => {
    const cases = [
        ['format', /format must be "iarf-catalogue-corrections\/1"/],
        ['product', /product must be "free-library"/],
        ['locale', /locale must be "pl_PL" \(from the file name\)/],
        ['entries', /expect differs from the current translation/],
    ];
    for (const [folderName, pattern] of cases) {
        const folder = catalogueFolder();
        try {
            const paths = [
                join(folder, 'languages', 'free-library.pot'),
                join(folder, 'languages', 'free-library-pl_PL.po'),
            ];
            const before = paths.map((path) => readFileSync(path));
            const run = runI18n(
                ['merge', '--corrections', join(fixtures, 'invalid', folderName)],
                folder,
            );
            assert.notEqual(run.status, 0, folderName);
            assert.match(run.stderr, /nothing written/, folderName);
            assert.match(run.stderr, pattern, folderName);
            paths.forEach((path, index) =>
                assert.ok(readFileSync(path).equals(before[index]), folderName),
            );
        } finally {
            rmSync(folder, { recursive: true, force: true });
        }
    }
});

test('i18n:merge --corrections refuses a language file out of step with the template', () => {
    const folder = catalogueFolder();
    try {
        const poPath = join(folder, 'languages', 'free-library-pl_PL.po');
        // The template still has the Save entry; the language file no longer does, so
        // syncing it would add an entry beside the corrections.
        writeFileSync(poPath, withoutEntry(readFileSync(poPath, 'utf8'), 'Save'));
        const paths = [join(folder, 'languages', 'free-library.pot'), poPath];
        const before = paths.map((path) => readFileSync(path));
        const run = runI18n(['merge', '--corrections', join(fixtures, 'valid')], folder);
        assert.notEqual(run.status, 0);
        assert.match(
            run.stderr,
            /language file out of step with the template; run npm run i18n:merge first: pl_PL/,
        );
        paths.forEach((path, index) => assert.ok(readFileSync(path).equals(before[index])));
    } finally {
        rmSync(folder, { recursive: true, force: true });
    }
});

test('i18n:merge names a corrections file that is not valid JSON', () => {
    const folder = catalogueFolder();
    const input = inputFolder({ 'pl_PL.json': '{ not json\n' });
    try {
        const paths = [
            join(folder, 'languages', 'free-library.pot'),
            join(folder, 'languages', 'free-library-pl_PL.po'),
        ];
        const before = paths.map((path) => readFileSync(path));
        const run = runI18n(['merge', '--corrections', input], folder);
        assert.notEqual(run.status, 0);
        assert.match(run.stderr, /pl_PL\.json: invalid JSON/);
        paths.forEach((path, index) => assert.ok(readFileSync(path).equals(before[index])));
    } finally {
        rmSync(folder, { recursive: true, force: true });
        rmSync(input, { recursive: true, force: true });
    }
});

test('i18n:merge refuses --translations and --corrections together', () => {
    const folder = catalogueFolder();
    try {
        const run = runI18n(['merge', '--translations', 'x', '--corrections', 'y'], folder);
        assert.notEqual(run.status, 0);
        assert.match(
            run.stderr,
            /--translations and --corrections are mutually exclusive; pass only one of them/,
        );
    } finally {
        rmSync(folder, { recursive: true, force: true });
    }
});

test('i18n:merge --translations fills an untranslated entry', () => {
    const folder = catalogueFolder({ fuzzyEntry: false });
    const input = inputFolder({
        'pl_PL.json': { locale: 'pl_PL', translations: { '18fdd549b2': 'Nowy' } },
    });
    try {
        const poPath = join(folder, 'languages', 'free-library-pl_PL.po');
        const run = runI18n(['merge', '--translations', input], folder);
        assert.equal(run.status, 0, run.stderr);
        assert.match(
            run.stdout,
            /pl_PL: 0 added, 0 retired removed, 1 translated; 0 untranslated left/,
        );
        assert.ok(readFileSync(poPath, 'utf8').includes('msgid "New"\nmsgstr "Nowy"'));
    } finally {
        rmSync(folder, { recursive: true, force: true });
        rmSync(input, { recursive: true, force: true });
    }
});

test('bare i18n:merge brings a language file in step with the template', () => {
    const folder = catalogueFolder({ fuzzyEntry: false });
    try {
        const poPath = join(folder, 'languages', 'free-library-pl_PL.po');
        writeFileSync(poPath, withoutEntry(readFileSync(poPath, 'utf8'), 'Save'));
        const run = runI18n(['merge'], folder);
        assert.equal(run.status, 0, run.stderr);
        assert.match(run.stdout, /pl_PL: 1 added, 0 retired removed, 0 translated/);
        assert.ok(readFileSync(poPath, 'utf8').includes('msgid "Save"\nmsgstr ""'));
    } finally {
        rmSync(folder, { recursive: true, force: true });
    }
});

test('a text that the application no longer uses takes its places from the template', () => {
    const folder = catalogueFolder({ fuzzyEntry: false });
    try {
        const poPath = join(folder, 'languages', 'free-library-pl_PL.po');
        const potPath = join(folder, 'languages', 'free-library.pot');
        const place = (path, msgid, places) => {
            const text = readFileSync(path, 'utf8');
            const entry = byMsgid(parsePo(text), msgid);
            const lines = entry.block.split('\n').filter((line) => !line.startsWith('#:'));
            writeFileSync(
                path,
                text.replace(entry.block, () =>
                    [...places.map((each) => `#: ${each}`), ...lines].join('\n'),
                ),
            );
        };
        const references = (msgid) =>
            byMsgid(parsePo(readFileSync(poPath, 'utf8')), msgid).references;
        place(poPath, 'Save', ['includes/one.php:10', 'src/One.tsx:4']);
        place(potPath, 'Save', ['includes/one.php:12']);
        const before = byMsgid(parsePo(readFileSync(poPath, 'utf8')), 'Save').msgstr;
        assert.equal(runI18n(['merge'], folder).status, 0);
        assert.deepEqual(references('Save'), ['includes/one.php:12']);
        assert.deepEqual(byMsgid(parsePo(readFileSync(poPath, 'utf8')), 'Save').msgstr, before);
        // A line that has moved is no reason to touch the file.
        place(potPath, 'Save', ['includes/one.php:99']);
        assert.equal(runI18n(['merge'], folder).status, 0);
        assert.deepEqual(references('Save'), ['includes/one.php:12']);
    } finally {
        rmSync(folder, { recursive: true, force: true });
    }
});

test('an entry that ends like one with a context keeps its places to itself', () => {
    const folder = catalogueFolder({ fuzzyEntry: false });
    try {
        const poPath = join(folder, 'languages', 'free-library-pl_PL.po');
        const potPath = join(folder, 'languages', 'free-library.pot');
        const pair = (places, word) =>
            `\n${places[0]}msgctxt "verb"\nmsgid "Keep"\nmsgstr "${word}"\n\n${places[1]}msgid "Keep"\nmsgstr "${word}"\n`;
        writeFileSync(
            poPath,
            `${readFileSync(poPath, 'utf8').trimEnd()}\n${pair(['', ''], 'Zachowaj')}`,
        );
        writeFileSync(
            potPath,
            `${readFileSync(potPath, 'utf8').trimEnd()}\n${pair(['#: src/One.tsx:4\n', '#: src/Two.tsx:5\n'], '')}`,
        );
        assert.equal(runI18n(['merge'], folder).status, 0);
        const kept = parsePo(readFileSync(poPath, 'utf8')).entries.filter(
            (entry) => entry.msgid === 'Keep',
        );
        assert.deepEqual(
            kept.map((entry) => entry.references),
            [['src/One.tsx:4'], ['src/Two.tsx:5']],
        );
    } finally {
        rmSync(folder, { recursive: true, force: true });
    }
});

test('a correction round-trips quotes, backslashes, newlines and continuations', () => {
    const po = [
        'msgid ""',
        'msgstr ""',
        '"Language: pl_PL\\n"',
        '"Plural-Forms: nplurals=3; plural=(n==1 ? 0 : n%10>=2 && n%10<=4 ? 1 : 2);\\n"',
        '',
        '#: src/fixture.js',
        'msgid "Say \\"yes\\" \\\\ path\\n"',
        '"second line\\n"',
        'msgstr "Powiedz \\"tak\\" \\\\ ścieżka\\n"',
        '"druga linia\\n"',
        '',
    ].join('\n');
    const file = {
        format: 'iarf-catalogue-corrections/1',
        product: 'free-library',
        locale: 'pl_PL',
        corrections: [
            {
                msgctxt: null,
                msgid: 'Say "yes" \\ path\nsecond line\n',
                expect: 'Powiedz "tak" \\ ścieżka\ndruga linia\n',
                replace: 'Powiedz "nie" \\ droga\ninna linia\n',
            },
        ],
    };
    const result = correctTranslations(po, file, correctionsExpected);
    assert.deepEqual(result.errors, []);
    assert.equal(result.corrected, 1);
    assert.ok(
        result.text.includes('msgstr "Powiedz \\"nie\\" \\\\ droga\\ninna linia\\n"'),
        result.text,
    );
    assert.ok(result.text.includes('msgid "Say \\"yes\\" \\\\ path\\n"\n"second line\\n"'));
    assert.equal(
        byMsgid(parsePo(result.text), 'Say "yes" \\ path\nsecond line\n').msgstr[0],
        'Powiedz "nie" \\ droga\ninna linia\n',
    );
});

test('i18n:merge --corrections uses the plural count in the config over the PO header', () => {
    const folder = catalogueFolder({ plurals: { pl_PL: 3 } });
    const input = inputFolder({
        'pl_PL.json': {
            format: 'iarf-catalogue-corrections/1',
            product: 'free-library',
            locale: 'pl_PL',
            corrections: [
                {
                    msgctxt: 'comments',
                    msgid: '%d comment',
                    msgid_plural: '%d comments',
                    expect: ['%d komentarz', '%d komentarze', '%d komentarzy'],
                    replace: ['%d komentarz', '%d komentarze'],
                },
            ],
        },
    });
    try {
        const poPath = join(folder, 'languages', 'free-library-pl_PL.po');
        // The PO header now declares 2 plural forms; the config above says 3.
        writeFileSync(
            poPath,
            readFileSync(poPath, 'utf8').replace(
                'nplurals=3; plural=(n==1 ? 0 : n%10>=2 && n%10<=4 && (n%100<12 || n%100>14) ? 1 : 2)',
                'nplurals=2; plural=(n != 1)',
            ),
        );
        const before = readFileSync(poPath);
        const run = runI18n(['merge', '--corrections', input], folder);
        assert.notEqual(run.status, 0);
        assert.match(run.stderr, /expected a list of 3 plural forms/);
        assert.ok(readFileSync(poPath).equals(before));
    } finally {
        rmSync(folder, { recursive: true, force: true });
        rmSync(input, { recursive: true, force: true });
    }
});

// A second locale beside the Polish fixture, holding the same wording with a German
// plural header and two plural forms, so staged writes can be exercised.
function addGermanCatalogue(folder) {
    const polish = fixtureText('catalogue/free-library-pl_PL.po');
    const german = polish
        .replace('"Language: pl_PL\\n"', '"Language: de_DE\\n"')
        .replace(
            'nplurals=3; plural=(n==1 ? 0 : n%10>=2 && n%10<=4 && (n%100<12 || n%100>14) ? 1 : 2)',
            'nplurals=2; plural=(n != 1)',
        )
        .split('\n')
        .filter((line) => !line.startsWith('msgstr[2]'))
        .join('\n');
    writeFileSync(join(folder, 'languages', 'free-library-de_DE.po'), german);
}

test('i18n:merge --corrections writes nothing when staging a later file fails', () => {
    const folder = catalogueFolder();
    addGermanCatalogue(folder);
    const polish = fixtureJson('valid/pl_PL.json');
    const german = JSON.parse(JSON.stringify(polish));
    german.locale = 'de_DE';
    german.corrections[1].expect = german.corrections[1].expect.slice(0, 2);
    german.corrections[1].replace = ['%d komentarz', '%d komentarze w wątku'];
    const input = inputFolder({ 'de_DE.json': german, 'pl_PL.json': polish });
    try {
        // Occupy the second locale's staged path with a directory: staging it fails
        // after the first locale has staged, and no real file may change.
        mkdirSync(join(folder, 'languages', '.free-library-i18n-merge-free-library-pl_PL.po'));
        const paths = [
            join(folder, 'languages', 'free-library-de_DE.po'),
            join(folder, 'languages', 'free-library-pl_PL.po'),
        ];
        const before = paths.map((path) => readFileSync(path));
        const run = runI18n(['merge', '--corrections', input], folder);
        assert.notEqual(run.status, 0);
        assert.match(run.stderr, /EISDIR/);
        paths.forEach((path, index) =>
            assert.ok(readFileSync(path).equals(before[index]), `${path} unchanged`),
        );
        assert.equal(
            existsSync(join(folder, 'languages', '.free-library-i18n-merge-free-library-de_DE.po')),
            false,
            'staged copy of the first locale is cleaned up',
        );
    } finally {
        rmSync(folder, { recursive: true, force: true });
        rmSync(input, { recursive: true, force: true });
    }
});

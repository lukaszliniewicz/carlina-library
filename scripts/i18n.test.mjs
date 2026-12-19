import assert from 'node:assert/strict';
import { spawnSync } from 'node:child_process';
import { mkdirSync, mkdtempSync, readdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';
import vm from 'node:vm';

import {
    compareCompiledCatalogues,
    orphanedCompiledCatalogues,
    poQuoted,
    translationScript,
} from './i18n.mjs';

const languages = new URL('../free-library/languages/', import.meta.url).pathname;
const jedFiles = readdirSync(languages).filter((name) => name.endsWith('-free-library-react.json'));

test('the translation script hands the catalogue to wp.i18n under its domain', () => {
    const jed = JSON.stringify({
        locale_data: { messages: { '': { domain: 'messages', lang: 'de' }, Hello: ['Hallo'] } },
    });
    const calls = [];
    const sandbox = {
        wp: { i18n: { setLocaleData: (data, domain) => calls.push({ data, domain }) } },
    };
    vm.runInNewContext(translationScript('free-library', jed), sandbox);
    assert.equal(calls.length, 1);
    assert.equal(calls[0].domain, 'free-library');
    assert.equal(calls[0].data.Hello[0], 'Hallo');
    assert.equal(calls[0].data[''].domain, 'free-library');
});

test('without --wp-cli or IARF_WP_CLI, i18n names the pinned WP-CLI path', () => {
    const dataHome = mkdtempSync(join(tmpdir(), 'iarf-i18n-wp-cli-'));
    try {
        const env = { ...process.env, XDG_DATA_HOME: dataHome };
        delete env.IARF_WP_CLI;
        delete env.FREE_LIBRARY_WP_CLI;
        const script = fileURLToPath(new URL('./i18n.mjs', import.meta.url));
        const config = fileURLToPath(new URL('../i18n.config.json', import.meta.url));
        const run = spawnSync(process.execPath, [script, 'check', '--config', config], {
            encoding: 'utf8',
            env,
        });
        const output = `${run.stdout || ''}${run.stderr || ''}`;
        assert.notEqual(run.status, 0, output);
        const pinned = join(dataHome, 'iarf-tools', 'wp-cli-2.12.0.phar');
        assert.ok(output.includes(pinned), `error must name the pinned path ${pinned}: ${output}`);
        assert.doesNotMatch(output, /--wp-cli or IARF_WP_CLI is required/);
    } finally {
        rmSync(dataHome, { recursive: true, force: true });
    }
});

test('PO quoting escapes a literal backslash-u sequence instead of decoding it', () => {
    assert.equal(poQuoted('a\\u0041b'), '"a\\\\u0041b"');
    assert.equal(poQuoted('line\n"quoted"\ttab'), '"line\\n\\"quoted\\"\\ttab"');
});

test('compiled catalogues are compared by presence and exact bytes', async () => {
    const root = mkdtempSync(join(tmpdir(), 'free-library-i18n-compare-'));
    try {
        const expected = join(root, 'expected');
        const actual = join(root, 'actual');
        mkdirSync(expected);
        mkdirSync(actual);
        writeFileSync(join(expected, 'same.json'), 'same');
        writeFileSync(join(actual, 'same.json'), 'same');
        writeFileSync(join(expected, 'stale.json'), 'new');
        writeFileSync(join(actual, 'stale.json'), 'old');
        writeFileSync(join(expected, 'missing.js'), 'script');
        assert.deepEqual(await compareCompiledCatalogues(expected, actual), [
            'missing missing.js',
            'outdated stale.json',
        ]);
    } finally {
        rmSync(root, { recursive: true, force: true });
    }
});

const MO_PO = `msgid ""
msgstr ""
"Language: xx\\n"
"Plural-Forms: nplurals=2; plural=(n != 1);\\n"

msgid "Hello"
msgstr "Hallo"

msgid "%d item"
msgid_plural "%d items"
msgstr[0] "%d Element"
msgstr[1] "%d Elemente"
`;

const compileMo = (po, mo, text, extra = []) => {
    writeFileSync(po, text);
    const run = spawnSync('msgfmt', [...extra, '-o', mo, po], { encoding: 'utf8' });
    assert.equal(run.status, 0, run.stderr);
};

test('MO catalogues are compared by entries, not by gettext build bytes', async () => {
    const root = mkdtempSync(join(tmpdir(), 'free-library-i18n-mo-'));
    try {
        const expected = join(root, 'expected');
        const actual = join(root, 'actual');
        mkdirSync(expected);
        mkdirSync(actual);
        const expectedMo = join(expected, 'free-library-xx.mo');
        const actualMo = join(actual, 'free-library-xx.mo');
        compileMo(join(root, 'expected.po'), expectedMo, MO_PO);
        compileMo(join(root, 'actual.po'), actualMo, MO_PO, ['--no-hash']);
        assert.ok(
            !readFileSync(expectedMo).equals(readFileSync(actualMo)),
            'the fixture must differ in bytes',
        );
        assert.deepEqual(await compareCompiledCatalogues(expected, actual), []);

        compileMo(join(root, 'actual.po'), actualMo, MO_PO.replace('Hallo', 'Servus'), [
            '--no-hash',
        ]);
        const problems = await compareCompiledCatalogues(expected, actual);
        assert.equal(problems.length, 1);
        assert.match(problems[0], /free-library-xx\.mo: entry differs "Hello"/);
    } finally {
        rmSync(root, { recursive: true, force: true });
    }
});

test('compiled catalogues without a PO are named', () => {
    assert.deepEqual(
        orphanedCompiledCatalogues(
            [
                'free-library.pot',
                'UNTRANSLATED.txt',
                'free-library-de_DE_formal.mo',
                'free-library-de_DE_formal-free-library-react.json',
                'free-library-de_DE_formal-free-library-react.js',
                'free-library-de_DE_formal.catalogue-index.json',
                'free-library-xx.mo',
                'free-library-xx-free-library-react.json',
                'free-library-xx-free-library-react.js',
                'free-library-xx.catalogue-index.json',
            ],
            ['de_DE_formal'],
            { domain: 'free-library', handles: ['free-library-react'] },
        ),
        [
            'free-library-xx-free-library-react.js',
            'free-library-xx-free-library-react.json',
            'free-library-xx.catalogue-index.json',
            'free-library-xx.mo',
        ],
    );
});

test('every compiled JSON catalogue has a script file made from it', () => {
    assert.ok(jedFiles.length > 0, 'no JSON catalogues found');
    for (const name of jedFiles) {
        const script = name.replace(/\.json$/, '.js');
        assert.equal(
            readFileSync(join(languages, script), 'utf8'),
            translationScript('free-library', readFileSync(join(languages, name), 'utf8')),
            `${script} is stale: run npm run i18n:compile`,
        );
    }
});

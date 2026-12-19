import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { readFile } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import test from 'node:test';
import { fileURLToPath } from 'node:url';

import {
    buildCatalogueIndex,
    catalogueIndexText,
    entryId,
    entryKey,
    parsePo,
} from './i18n-catalogue.mjs';
import { validateCatalogueIndex } from '../tests/fixtures/catalogue-index/validate.mjs';

const here = dirname(fileURLToPath(import.meta.url));
const fixtures = join(here, '..', 'tests', 'fixtures', 'catalogue-index');
const readFixture = (name) => readFile(join(fixtures, name));

const meta = {
    product: 'free-library',
    label: 'Carlina Library',
    version: '1.2.3',
    locale: 'pl_PL',
};

test('the vendored schema copy is the pinned contract copy', async () => {
    const schemaBytes = await readFixture('schema.json');
    const pinned = (await readFixture('schema.sha256')).toString('utf8').trim();
    assert.equal(createHash('sha256').update(schemaBytes).digest('hex'), pinned);
    const schema = JSON.parse(schemaBytes.toString('utf8'));
    assert.equal(schema.$id, 'https://iarf.net/contracts/catalogue-index/v1/schema.json');
    assert.match(schema.$comment, /Site Platform contracts\/catalogue-index\/v1/);
});

test('generates the catalogue index byte for byte, excluding fuzzy and untranslated entries', async () => {
    const po = await readFixture('fixture.po');
    const expected = (await readFixture('expected.json')).toString('utf8');
    const index = buildCatalogueIndex(po, meta);
    assert.equal(catalogueIndexText(index), expected);
    assert.equal(index.entries.length, 3);
    const msgids = index.entries.map((entry) => entry.msgid);
    assert.ok(!msgids.includes('Draft'), 'the fuzzy entry is absent');
    assert.ok(!msgids.includes('Untranslated'), 'the untranslated entry is absent');
    assert.ok(!msgids.includes('%d change'), 'the partly filled plural entry is absent');
    const ids = index.entries.map((entry) => entry.id);
    assert.deepEqual(ids, [...ids].sort(), 'entries are sorted by id');
});

test('entry ids are the ones the corrections code computes', async () => {
    const po = (await readFixture('fixture.po')).toString('utf8');
    const index = buildCatalogueIndex(po, meta);
    const byKey = new Map(parsePo(po).entries.map((entry) => [entry.key, entry]));
    for (const entry of index.entries) {
        const source = byKey.get(entryKey(entry.msgctxt, entry.msgid));
        assert.ok(source, `${entry.msgid} comes from the fixture PO`);
        assert.equal(entry.id, entryId(source));
    }
});

test('the generated index validates against the contract schema', async () => {
    const schema = JSON.parse((await readFixture('schema.json')).toString('utf8'));
    const index = buildCatalogueIndex(await readFixture('fixture.po'), meta);
    assert.deepEqual(validateCatalogueIndex(schema, index), []);
});

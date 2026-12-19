// Validate the catalogue export golden fixtures against the published JSON Schema.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { test } from 'node:test';
import { fileURLToPath } from 'node:url';

import Ajv2020 from 'ajv/dist/2020.js';

const root = join(dirname(fileURLToPath(import.meta.url)), '..');
const schemaPath = join(root, 'docs/contracts/catalogue-export-v1.schema.json');
const fixtureRoot = join(root, 'tests/fixtures/catalogue-export');

/**
 * Read and parse one JSON file.
 *
 * @param {string} path File path.
 * @returns {unknown} Parsed value.
 */
function readJson(path) {
    return JSON.parse(readFileSync(path, 'utf8'));
}

const ajv = new Ajv2020({ allErrors: true, strict: true, allowUnionTypes: true });
const validate = ajv.compile(readJson(schemaPath));

test('the manifest golden fixture validates', () => {
    const fixture = readJson(join(fixtureRoot, 'manifest.json'));
    assert.equal(validate(fixture), true, JSON.stringify(validate.errors));
});

for (const name of [
    'page-items.json',
    'page-media.json',
    'page-tocs.json',
    'page-localizations.json',
    'page-localizations-public.json',
]) {
    test(`${name} validates`, () => {
        const fixture = readJson(join(fixtureRoot, name));
        assert.equal(validate(fixture), true, JSON.stringify(validate.errors));
    });
}

test('every streamed NDJSON line validates', () => {
    const lines = readFileSync(join(fixtureRoot, 'stream.ndjson'), 'utf8')
        .split('\n')
        .filter((line) => line.trim() !== '');
    assert.ok(lines.length > 0, 'the stream fixture must not be empty');
    for (const [index, line] of lines.entries()) {
        const parsed = JSON.parse(line);
        assert.equal(
            validate(parsed),
            true,
            `line ${index + 1}: ${JSON.stringify(validate.errors)}`,
        );
    }
});

test('a page with an unknown record field is refused', () => {
    const fixture = readJson(join(fixtureRoot, 'page-items.json'));
    fixture.records[0].sharing_token = 'not-in-the-contract';
    assert.equal(validate(fixture), false);
});

test('a manifest with an unknown section is refused', () => {
    const fixture = readJson(join(fixtureRoot, 'manifest.json'));
    fixture.sections[0].name = 'secrets';
    assert.equal(validate(fixture), false);
});

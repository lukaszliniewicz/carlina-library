import { describe, expect, test } from '@jest/globals';
import { readFileSync } from 'node:fs';
import path from 'node:path';
import { readerSharePath } from '../readerShareLinks';

interface ReaderLinkCase {
    name: string;
    locator: unknown;
    toc_id: string;
    path: string;
}

interface ReaderLinkFixture {
    version_id: number;
    cases: ReaderLinkCase[];
}

const fixture: ReaderLinkFixture = JSON.parse(
    readFileSync(path.join(__dirname, '../../../../tests/fixtures/reader-links.json'), 'utf8'),
);

describe('shared reader link fixture', () => {
    test.each(fixture.cases.map((entry) => [entry.name, entry] as const))(
        'readerSharePath matches %s',
        (_name, entry) => {
            expect(readerSharePath(fixture.version_id, entry.locator, entry.toc_id)).toBe(
                entry.path,
            );
        },
    );
});

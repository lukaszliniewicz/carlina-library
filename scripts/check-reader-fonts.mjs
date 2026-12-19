import assert from 'node:assert/strict';
import { createHash } from 'node:crypto';
import { readFile, readdir } from 'node:fs/promises';
import path from 'node:path';

// Check the actual shipped bytes, including license notices. Keep this bound to
// the build check so a missing font cannot quietly become a release artifact.
export async function checkReaderFonts(root = process.cwd()) {
    const source = path.join(root, 'src/assets/reader-fonts');
    const built = path.join(root, 'free-library/build/reader-fonts');
    const manifestBytes = await readFile(path.join(source, 'manifest.json'));
    const manifest = JSON.parse(manifestBytes);
    assert.deepEqual(await readFile(path.join(built, 'manifest.json')), manifestBytes);
    assert.equal(Object.keys(manifest.families).length, 5);
    const expected = ['manifest.json'];
    let total = 0;
    for (const family of Object.values(manifest.families)) {
        assert.equal(family.license, 'OFL-1.1');
        const entries = [
            { file: family.license_file, sha256: family.license_sha256 },
            ...family.faces,
        ];
        let bytes = 0;
        for (const entry of entries) {
            assert.equal(path.basename(entry.file), entry.file);
            expected.push(entry.file);
            const original = await readFile(path.join(source, entry.file));
            assert.equal(createHash('sha256').update(original).digest('hex'), entry.sha256);
            assert.deepEqual(await readFile(path.join(built, entry.file)), original);
            if (entry.bytes) {
                assert.equal(original.length, entry.bytes);
                assert.equal(original.subarray(0, 4).toString(), 'wOF2');
                bytes += original.length;
            } else assert.match(original.toString(), /SIL OPEN FONT LICENSE Version 1.1/);
        }
        assert.ok(bytes < 450 * 1024, 'A selected family must stay below 450 KiB');
        total += bytes;
    }
    assert.ok(total < 1024 * 1024, 'Total bundled font bytes must stay below 1 MiB');
    assert.deepEqual((await readdir(built)).sort(), expected.sort());
    console.log(
        `Reader font assets verified: five families, ${total} bytes, licenses and hashes intact.`,
    );
}

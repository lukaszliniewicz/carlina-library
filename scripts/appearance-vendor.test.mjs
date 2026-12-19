import assert from 'node:assert/strict';
import { mkdir, mkdtemp, rm, symlink, writeFile } from 'node:fs/promises';
import { tmpdir } from 'node:os';
import { join } from 'node:path';
import test from 'node:test';
import { inside, noSymlinksBelow } from './appearance-vendor.mjs';

test('ancestors above the trusted root may be symlinks', async () => {
    const temporary = await mkdtemp(join(tmpdir(), 'appearance-vendor-'));
    try {
        const real = join(temporary, 'real');
        const linked = join(temporary, 'linked');
        await mkdir(join(real, 'nested'), { recursive: true });
        await writeFile(join(real, 'nested', 'file.txt'), 'content\n');
        await symlink(real, linked);
        // The old component walk started at the filesystem root and rejected
        // `linked` (and /tmp on macOS) before it ever looked at the root.
        assert.equal(
            await noSymlinksBelow(linked, join(linked, 'nested', 'file.txt')),
            join(linked, 'nested', 'file.txt'),
        );
        assert.equal(await inside(linked, 'nested/file.txt'), join(linked, 'nested', 'file.txt'));
    } finally {
        await rm(temporary, { recursive: true, force: true });
    }
});

test('a symlink below the trusted root is still rejected', async () => {
    const temporary = await mkdtemp(join(tmpdir(), 'appearance-vendor-'));
    try {
        const root = join(temporary, 'root');
        const outside = join(temporary, 'outside');
        await mkdir(root);
        await mkdir(outside);
        await writeFile(join(outside, 'file.txt'), 'content\n');
        await symlink(outside, join(root, 'link'));
        await assert.rejects(
            noSymlinksBelow(root, join(root, 'link', 'file.txt')),
            /symlink path rejected/,
        );
        await assert.rejects(inside(root, 'link/file.txt'), /symlink path rejected/);
    } finally {
        await rm(temporary, { recursive: true, force: true });
    }
});

test('inside keeps the root-relative contract', async () => {
    const temporary = await mkdtemp(join(tmpdir(), 'appearance-vendor-'));
    try {
        const root = join(temporary, 'root');
        await mkdir(root);
        await assert.rejects(inside(root, '../escape'), /invalid relative path|escapes/);
        await assert.rejects(inside(root, '/absolute'), /invalid relative path/);
        assert.equal(await inside(root, 'missing/file', true), join(root, 'missing', 'file'));
        await assert.rejects(inside(root, 'missing/file'), /ENOENT/);
    } finally {
        await rm(temporary, { recursive: true, force: true });
    }
});

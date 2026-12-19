import { access, readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

export const repositoryRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

/**
 * Whether this checkout is the exporter's public projection.
 *
 * The exporter writes PUBLIC-TREE-MANIFEST.json at the root of an exported
 * tree, so its presence is the explicit marker for material the projection
 * deliberately leaves out.
 *
 * @param {string} root Repository root.
 * @return {Promise<boolean>} Whether the marker is present.
 */
export async function isExportedPublicTree(root = repositoryRoot) {
    try {
        await access(path.join(root, 'PUBLIC-TREE-MANIFEST.json'));
        return true;
    } catch (error) {
        if (error?.code === 'ENOENT') {
            return false;
        }
        throw error;
    }
}

/**
 * Read a file the public projection may omit, or null when it does.
 *
 * A missing file anywhere else stays an error, so the private repository keeps
 * its strict checks.
 *
 * @param {string} relativePath Repository-relative path.
 * @param {string} root Repository root.
 * @return {Promise<string|null>} File contents, or null when the projection omits it.
 */
export async function readProjectedFile(relativePath, root = repositoryRoot) {
    try {
        return await readFile(path.join(root, relativePath), 'utf8');
    } catch (error) {
        if (error?.code === 'ENOENT' && (await isExportedPublicTree(root))) {
            return null;
        }
        throw error;
    }
}

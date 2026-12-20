import { readFile } from 'node:fs/promises';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

export const repositoryRoot = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');

// The IARF operations material (deployment scripts, the implementation
// ledger) lives in a checkout of the operations repository beside this one;
// this repository is the Library source. The release gate passes its location
// in FL_OPERATIONS_ROOT when it runs in a worktree elsewhere.
const operationsRoot = process.env.FL_OPERATIONS_ROOT
    ? path.resolve(process.env.FL_OPERATIONS_ROOT)
    : path.resolve(repositoryRoot, '..', 'free_library_ops');

/**
 * Read a file that may live in the sibling operations checkout, or null when
 * it is checked out in neither repository.
 *
 * @param {string} relativePath Repository-relative path.
 * @param {string} root Library repository root.
 * @return {Promise<string|null>} File contents, or null when it is not present.
 */
export async function readOperationsFile(relativePath, root = repositoryRoot) {
    for (const base of [root, operationsRoot]) {
        try {
            return await readFile(path.join(base, relativePath), 'utf8');
        } catch (error) {
            if (error?.code !== 'ENOENT') {
                throw error;
            }
        }
    }
    return null;
}

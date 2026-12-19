import { readFile, writeFile } from 'node:fs/promises';
import { resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

const defaultBuildDirectory = fileURLToPath(new URL('../free-library/build/', import.meta.url));

export function normalizeCssEof(source) {
    return `${source.replace(/[\t\r\n ]+$/u, '')}\n`;
}

export function normalizeAssetPhpWhitespace(source) {
    return source.replace(/^[\t ]+$/gm, '');
}

export async function normalizeBuildOutput(buildDirectory = defaultBuildDirectory) {
    // The unminified setup entry is the only wp-scripts output that gains an
    // extra blank line. Keep the normalization surface exact so minified chunks
    // retain their byte-for-byte release format.
    const cssFiles = ['setup-rtl.css', 'setup.css'];
    const changed = [];

    for (const name of cssFiles) {
        const path = resolve(buildDirectory, name);
        const source = await readFile(path, 'utf8');
        const normalized = normalizeCssEof(source);
        if (normalized !== source) {
            await writeFile(path, normalized, 'utf8');
            changed.push(name);
        }
    }

    // Dependency Extraction emits indented empty lines for empty dependency lists.
    // Keep its values and PHP syntax intact while removing generated trailing space.
    for (const name of ['display.asset.php', 'index.asset.php', 'setup.asset.php']) {
        const path = resolve(buildDirectory, name);
        const source = await readFile(path, 'utf8');
        const normalized = normalizeAssetPhpWhitespace(source);
        if (normalized !== source) {
            await writeFile(path, normalized, 'utf8');
            changed.push(name);
        }
    }

    return changed;
}

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    const changed = await normalizeBuildOutput();
    console.log(
        changed.length > 0
            ? `Normalized build output: ${changed.join(', ')}`
            : 'Build output already normalized.',
    );
}

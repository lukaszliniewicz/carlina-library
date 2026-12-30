import assert from 'node:assert/strict';
import { access, readFile, readdir, writeFile } from 'node:fs/promises';
import { dirname, resolve } from 'node:path';
import process from 'node:process';
import { fileURLToPath } from 'node:url';

const projectRoot = resolve(dirname(fileURLToPath(import.meta.url)), '..');
const outputPath = resolve(projectRoot, 'free-library/third-party-components.json');

const readJson = async (relativePath) =>
    JSON.parse(await readFile(resolve(projectRoot, relativePath), 'utf8'));

const packageNameFromLockPath = (packagePath) => {
    const marker = 'node_modules/';
    const markerIndex = packagePath.lastIndexOf(marker);
    assert.notEqual(markerIndex, -1, `unexpected package-lock path: ${packagePath}`);
    const pathParts = packagePath.slice(markerIndex + marker.length).split('/');
    return pathParts[0].startsWith('@') ? pathParts.slice(0, 2).join('/') : pathParts[0];
};

const normalizeLicense = (license, componentId) => {
    const normalized = Array.isArray(license) ? license.filter(Boolean).join(' OR ') : license;
    assert.equal(typeof normalized, 'string', `${componentId} has no lockfile license metadata`);
    assert.notEqual(normalized.trim(), '', `${componentId} has empty lockfile license metadata`);
    return normalized.trim();
};

/**
 * Derive the shipped pdfjs worker and viewer stylesheets from the current
 * webpack output so content-hashed build names never drift in the inventory.
 */
export async function discoverPdfjsShippedPaths() {
    const buildDirectory = resolve(projectRoot, 'free-library/build');
    const entries = await readdir(buildDirectory, { withFileTypes: true });
    const workerPaths = new Set();
    const viewerStylesheets = [];
    for (const entry of entries) {
        if (!entry.isFile()) {
            continue;
        }
        const fullPath = resolve(buildDirectory, entry.name);
        if (entry.name.endsWith('.js')) {
            const source = await readFile(fullPath, 'utf8');
            for (const match of source.matchAll(/pdf\.worker\.[A-Za-z0-9]+\.js/g)) {
                workerPaths.add(`build/${match[0]}`);
            }
        } else if (entry.name.endsWith('.css')) {
            const source = await readFile(fullPath, 'utf8');
            if (source.includes('Copyright 2014 Mozilla Foundation')) {
                viewerStylesheets.push(`build/${entry.name}`);
            }
        }
    }
    assert.ok(workerPaths.size > 0, 'pdfjs worker asset was not found in the build output');
    assert.ok(
        viewerStylesheets.length > 0,
        'pdfjs viewer stylesheet was not found in the build output',
    );
    return {
        worker: [...workerPaths].sort(),
        stylesheets: viewerStylesheets.sort(),
    };
}

/** The programs that draw DjVu pages and write speech down, and the script that reads Kindle files, by their names in the build. */
const discoverReadingFormats = async () => {
    const names = (await readdir(resolve(projectRoot, 'free-library/build'))).sort();
    const djvu = names.filter((name) => name.endsWith('.wasm')).map((name) => `build/${name}`);
    const kindle = [];
    for (const name of names.filter((each) => each.endsWith('.js'))) {
        const source = await readFile(resolve(projectRoot, 'free-library/build', name), 'utf8');
        if (source.includes('Missing FDST record')) kindle.push(`build/${name}`);
    }
    assert.equal(djvu.length, 2, 'djvu-rs ships two WebAssembly files');
    assert.ok(kindle.length > 0, 'the Kindle parser was not found in the build output');
    const speech = (await readdir(resolve(projectRoot, 'free-library/build/speech')))
        .filter((name) => name.endsWith('.wasm'))
        .map((name) => `build/speech/${name}`);
    assert.equal(speech.length, 1, 'TinyASR is one WebAssembly file');
    return { djvu, kindle, speech };
};

const assertShippedPath = async (shippedPath) => {
    assert.match(shippedPath, /^(?:build|includes)\//, `unexpected shipped path: ${shippedPath}`);
    await access(resolve(projectRoot, 'free-library', shippedPath));
};

/**
 * Build the bundled attribution table from build output and source paths.
 */
export async function buildImportantBundledAttribution() {
    const readerFonts = await readJson('src/assets/reader-fonts/manifest.json');
    const pdfjsPaths = await discoverPdfjsShippedPaths();
    const formats = await discoverReadingFormats();
    const attribution = [
        ...Object.entries(readerFonts.families).map(([component, font]) => ({
            component,
            version: font.version,
            source: font.source,
            license: font.license,
            shipped_paths: font.faces.map((face) => `build/reader-fonts/${face.file}`),
            license_file: `build/reader-fonts/${font.license_file}`,
        })),
        {
            component: 'pdfjs-dist',
            license: 'Apache-2.0',
            shipped_paths: [...pdfjsPaths.worker, ...pdfjsPaths.stylesheets],
            license_file: 'licenses/pdfjs-dist-Apache-2.0.txt',
        },
        {
            component: 'lucide-react',
            license: 'ISC AND MIT',
            shipped_paths: ['build/index.js', 'includes/free-library-activity-presentation.php'],
            license_file: 'licenses/lucide-react-ISC-MIT.txt',
        },
        {
            component: 'tailwindcss',
            license: 'MIT',
            shipped_paths: ['build/index.css', 'build/index-rtl.css'],
            license_file: 'licenses/tailwindcss-MIT.txt',
        },
        {
            component: 'djvu-rs',
            license: 'MIT',
            shipped_paths: formats.djvu,
            license_file: 'licenses/djvu-rs-MIT.txt',
            notices_file: 'licenses/djvu-rs-notices.txt',
        },
        {
            component: 'foliate-js mobi.js',
            license: 'MIT',
            shipped_paths: formats.kindle,
            license_file: 'licenses/foliate-js-MIT.txt',
        },
        {
            component: 'TinyASR',
            license: 'Apache-2.0',
            shipped_paths: formats.speech,
            license_file: 'licenses/tinyasr-Apache-2.0.txt',
        },
    ];
    for (const component of attribution) {
        for (const shippedPath of component.shipped_paths) {
            await assertShippedPath(shippedPath);
        }
    }
    return attribution;
}

const buildInventory = async () => {
    const packageJsonSource = await readFile(resolve(projectRoot, 'package.json'), 'utf8');
    const packageLockSource = await readFile(resolve(projectRoot, 'package-lock.json'), 'utf8');
    const composerLockSource = await readFile(
        resolve(projectRoot, 'free-library/composer.lock'),
        'utf8',
    );
    const packageJson = JSON.parse(packageJsonSource);
    const packageLock = JSON.parse(packageLockSource);
    const composerLock = JSON.parse(composerLockSource);

    const directNpmDependencies = new Set(Object.keys(packageJson.dependencies ?? {}));
    const npmComponents = Object.entries(packageLock.packages ?? {})
        .filter(
            ([packagePath, metadata]) =>
                packagePath && metadata.dev !== true && metadata.optional !== true,
        )
        .map(([packagePath, metadata]) => {
            const name = packageNameFromLockPath(packagePath);
            assert.equal(typeof metadata.version, 'string', `${name} has no locked version`);
            return {
                name,
                version: metadata.version,
                license: normalizeLicense(
                    metadata.license ?? metadata.licenses,
                    `${name}@${metadata.version}`,
                ),
                direct: directNpmDependencies.has(name),
                host_provided: name.startsWith('@wordpress/'),
                resolved: metadata.resolved ?? null,
                integrity: metadata.integrity ?? null,
            };
        })
        .sort(
            (left, right) =>
                left.name.localeCompare(right.name) || left.version.localeCompare(right.version),
        );

    assert.equal(
        new Set(npmComponents.map((component) => [component.name, component.version].join('@')))
            .size,
        npmComponents.length,
        'production-capable npm inventory contains duplicate component identities',
    );

    const composerComponents = (composerLock.packages ?? [])
        .map((metadata) => ({
            name: metadata.name,
            version: metadata.version,
            license: normalizeLicense(metadata.license, `${metadata.name}@${metadata.version}`),
            source: metadata.source?.url ?? null,
            reference: metadata.dist?.reference ?? metadata.source?.reference ?? null,
        }))
        .sort((left, right) => left.name.localeCompare(right.name));

    // Only what ships is recorded, so a version bump or a development-only
    // dependency change leaves the inventory current (schema 2 dropped the
    // whole-file hashes of package.json and the two lockfiles for that reason).
    const inventory = {
        schema_version: 2,
        generated_by: 'scripts/generate-third-party-inventory.mjs',
        scope: {
            npm: 'Conservative, platform-independent package-lock entries whose dev and optional flags are not true. This is broader than an exact webpack bundle bill of materials.',
            composer:
                'All locked non-development Composer packages shipped in the plugin vendor tree.',
        },
        important_bundled_attribution: await buildImportantBundledAttribution(),
        npm: {
            component_count: npmComponents.length,
            components: npmComponents,
        },
        composer: {
            component_count: composerComponents.length,
            components: composerComponents,
        },
    };
    return { inventory, npmComponents, composerComponents };
};

const main = async () => {
    const mode = process.argv[2];
    if (!['--check', '--write'].includes(mode) || process.argv.length !== 3) {
        throw new Error('Usage: node scripts/generate-third-party-inventory.mjs --check|--write');
    }
    const { inventory, npmComponents, composerComponents } = await buildInventory();
    const serialized = `${JSON.stringify(inventory, null, 2)}\n`;
    if (mode === '--write') {
        await writeFile(outputPath, serialized, 'utf8');
        console.log(
            `Wrote ${npmComponents.length} npm and ${composerComponents.length} Composer components to ${outputPath}.`,
        );
    } else {
        const current = await readFile(outputPath, 'utf8');
        assert.equal(
            current,
            serialized,
            'third-party component inventory is stale; run npm run inventory:third-party',
        );
        console.log(
            `Third-party inventory is current (${npmComponents.length} npm; ${composerComponents.length} Composer).`,
        );
    }
};

if (process.argv[1] && resolve(process.argv[1]) === fileURLToPath(import.meta.url)) {
    await main();
}

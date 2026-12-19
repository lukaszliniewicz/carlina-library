import { checkReaderFonts } from './check-reader-fonts.mjs';
import { readdir, readFile } from 'node:fs/promises';
import path from 'node:path';
import { findBuildPortabilityViolations } from './build-portability-policy.mjs';

const buildRoot = path.resolve(process.cwd(), 'free-library', 'build');
const artifactNames = await readdir(buildRoot, { recursive: true });
const textArtifactPattern = /\.(?:css|html|js|json|map|php|txt)$/i;
const violations = [];

for (const artifactName of artifactNames) {
    if (!textArtifactPattern.test(artifactName)) {
        continue;
    }

    const artifactPath = path.join(buildRoot, artifactName);
    const source = await readFile(artifactPath, 'utf8');

    for (const label of findBuildPortabilityViolations(source)) {
        violations.push(`${artifactName}: ${label}`);
    }
}

if (violations.length > 0) {
    throw new Error(`Build portability check failed:\n${violations.join('\n')}`);
}

console.log(`Build portability check passed (${artifactNames.length} artifacts inspected).`);

await checkReaderFonts();

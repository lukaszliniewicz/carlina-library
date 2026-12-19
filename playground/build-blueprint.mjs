#!/usr/bin/env node
/**
 * Compose playground/blueprint.json from playground/seed.php and the demo EPUBs.
 *
 * The seed is kept as readable PHP in the repository; this script only embeds
 * it, and the base64 demo files, into the JSON blueprint.
 *
 * Usage:
 *   node playground/build-blueprint.mjs
 *   node playground/build-blueprint.mjs --plugin-url http://127.0.0.1:8791/free-library.zip --output /tmp/blueprint.json
 *   node playground/build-blueprint.mjs --check
 */

import { readFile, writeFile } from 'node:fs/promises';
import { dirname, join, resolve } from 'node:path';
import process from 'node:process';
import { fileURLToPath } from 'node:url';

const here = dirname(fileURLToPath(import.meta.url));
const defaultPluginUrl =
	'https://github.com/lukaszliniewicz/carlina-library/releases/latest/download/free-library.zip';

const argumentsList = process.argv.slice(2);
const option = (name, fallback) => {
	const index = argumentsList.indexOf(name);
	return index >= 0 && index + 1 < argumentsList.length ? argumentsList[index + 1] : fallback;
};

const pluginUrl = option('--plugin-url', defaultPluginUrl);
const output = resolve(option('--output', join(here, 'blueprint.json')));
const checkOnly = argumentsList.includes('--check');

const seedSource = await readFile(join(here, 'seed.php'), 'utf8');
const compatSource = await readFile(join(here, 'playground-compat.php'), 'utf8');
const demoFiles = {
	'%%EPUB_THE_LANTERN_KEEPER%%': 'the-lantern-keeper.epub',
	'%%EPUB_NOTES_FROM_A_LOW_TIDE%%': 'notes-from-a-low-tide.epub',
	'%%EPUB_A_FIELD_GUIDE_TO_QUIET_MACHINES%%': 'a-field-guide-to-quiet-machines.epub',
	'%%EPUB_THE_CARTOGRAPHERS_BREAKFAST%%': 'the-cartographers-breakfast.epub',
	'%%EPUB_ON_KEEPING_A_SMALL_ARCHIVE%%': 'on-keeping-a-small-archive.epub',
	'%%EPUB_THE_SALT_ALMANAC_ISSUE_3%%': 'the-salt-almanac-issue-3.epub',
};

let seed = seedSource;
for (const [placeholder, file] of Object.entries(demoFiles)) {
	const bytes = await readFile(join(here, 'demo', file));
	if (seed.split(placeholder).length !== 2) {
		throw new Error(`seed.php must contain exactly one ${placeholder} placeholder`);
	}
	// split/join keeps PHP dollar signs and backslashes literal.
	seed = seed.split(placeholder).join(bytes.toString('base64'));
}

const blueprint = {
	$schema: 'https://playground.wordpress.net/blueprint-schema.json',
	meta: {
		title: 'Carlina Library demo',
		description:
			'A WordPress library and reader with a small seeded catalogue of six works, covers and one collection.',
		author: 'lukaszliniewicz',
	},
	preferredVersions: {
		php: '8.2',
		wp: '7.1',
	},
	landingPage: '/catalogue/',
	siteOptions: {
		blogname: 'Carlina Library demo',
		permalink_structure: '/%postname%/',
	},
	steps: [
		{
			step: 'defineWpConfigConsts',
			consts: {
				AUTOMATIC_UPDATER_DISABLED: true,
				WP_AUTO_UPDATE_CORE: false,
			},
			method: 'rewrite-wp-config',
		},
		{
			step: 'writeFile',
			path: '/wordpress/wp-content/mu-plugins/carlina-playground-compat.php',
			data: compatSource,
		},
		{
			step: 'installPlugin',
			pluginData: {
				resource: 'url',
				url: pluginUrl,
			},
			options: {
				activate: true,
			},
		},
		{
			step: 'runPHP',
			code: seed,
		},
	],
};

const serialized = `${JSON.stringify(blueprint, null, 4)}\n`;

if (checkOnly) {
	const existing = await readFile(output, 'utf8').catch(() => null);
	if (existing !== serialized) {
		process.stderr.write(`stale: ${output}\n`);
		process.exitCode = 1;
	}
} else {
	await writeFile(output, serialized);
	process.stdout.write(
		`wrote ${output} (${Buffer.byteLength(serialized)} bytes, plugin ${pluginUrl})\n`,
	);
}

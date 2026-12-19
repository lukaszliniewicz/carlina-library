#!/usr/bin/env node
/**
 * Capture the README screenshots from a running local Playground demo.
 *
 * The public views are taken signed out. Only the Installation setup screen
 * uses a signed-in administrator session (admin / password, the Playground
 * default). The script uses the repository's Playwright Chromium in a light
 * colour scheme at 1280x800 with a device scale factor of 2 and writes PNGs to
 * docs/images/. If `oxipng` or `pngquant` is on PATH the PNGs are compressed
 * afterwards.
 *
 * Usage: node playground/capture-screenshots.mjs [base-url]
 */

import { execFileSync } from 'node:child_process';
import { mkdir, stat } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import process from 'node:process';
import { fileURLToPath } from 'node:url';
import { chromium } from '@playwright/test';

const here = dirname(fileURLToPath(import.meta.url));
const root = join(here, '..');
const outputDirectory = join(root, 'docs', 'images');
const base = (process.argv[2] || 'http://127.0.0.1:9400').replace(/\/$/, '');
const DEMO_ITEM = 'The Lantern Keeper';

await mkdir(outputDirectory, { recursive: true });

const browser = await chromium.launch();
const contextOptions = {
	viewport: { width: 1280, height: 800 },
	deviceScaleFactor: 2,
	colorScheme: 'light',
};

const prepare = (page) => {
	page.setDefaultTimeout(240_000);
	page.setDefaultNavigationTimeout(240_000);
};

const hideAdminBar = (page) =>
	page.addStyleTag({
		content: '#wpadminbar{display:none!important}html.wp-toolbar{padding-top:0!important}',
	});

const settle = async (page) => {
	await page.evaluate(() => document.fonts.ready);
	await page.waitForFunction(
		() =>
			Array.from(document.images).every(
				(image) => image.complete && (image.src === '' || image.naturalWidth > 0),
			),
		null,
		{ timeout: 240_000 },
	);
	await page.waitForLoadState('networkidle').catch(() => {});
	await page.waitForTimeout(800);
};

const shot = async (page, name) => {
	const path = join(outputDirectory, name);
	await page.screenshot({ path, type: 'png' });
	const size = (await stat(path)).size;
	process.stdout.write(`${name}: ${size} bytes\n`);
};

const demo = async (page) =>
	page.evaluate(async (title) => {
		const list = await (await fetch('/wp-json/free-library/v1/items?per_page=50')).json();
		const target = list.find((item) => item.title === title) || list[0];
		const item = await (await fetch(`/wp-json/free-library/v1/items/${target.id}`)).json();
		const versions = item.versions || [];
		const primary = versions.find((version) => version.is_primary) || versions[0];
		const collections = await (await fetch('/wp-json/free-library/v1/collections')).json();
		const collection =
			collections.find((entry) => entry.slug === 'short-works') || collections[0];
		return {
			id: item.id,
			title: item.title,
			description: item.description || '',
			permalink: item.permalink,
			versionId: primary ? primary.id : 0,
			collection: collection ? collection.slug : '',
		};
	}, DEMO_ITEM);

try {
	const publicContext = await browser.newContext(contextOptions);
	const page = await publicContext.newPage();
	prepare(page);

	// Catalogue: grid view with covers. A taller viewport shows several cards.
	await page.setViewportSize({ width: 1280, height: 1100 });
	await page.goto(`${base}/catalogue/`, { waitUntil: 'domcontentloaded' });
	await hideAdminBar(page);
	await page.locator('.fl-item-card').first().waitFor();
	await page.waitForTimeout(3000);
	const cardCount = await page.locator('.fl-item-card').count();
	process.stdout.write(`catalogue cards: ${cardCount}\n`);
	if (cardCount < 6) {
		await page.waitForFunction(
			() => document.querySelectorAll('.fl-item-card').length >= 6,
			null,
			{ timeout: 240_000 },
		);
	}
	await page.waitForFunction(
		() =>
			Array.from(document.querySelectorAll('.fl-item-card img')).every(
				(image) => image.complete && image.naturalWidth > 0,
			),
		null,
		{ timeout: 240_000 },
	);
	await settle(page);
	await shot(page, 'catalogue.png');
	await page.setViewportSize({ width: 1280, height: 800 });

	const entry = await demo(page);
	if (!entry.versionId) {
		throw new Error('No reader version was found for the demo item.');
	}

	// Item page. A taller viewport brings the description heading into view.
	await page.setViewportSize({ width: 1280, height: 1100 });
	await page.goto(entry.permalink, { waitUntil: 'domcontentloaded' });
	await hideAdminBar(page);
	await page.getByText(entry.title).first().waitFor();
	await settle(page);
	await shot(page, 'item.png');
	await page.setViewportSize({ width: 1280, height: 800 });

	// Reader, opened on the second chapter with the contents panel visible.
	await page.goto(`${base}/catalogue/reader/${entry.versionId}/`, {
		waitUntil: 'domcontentloaded',
	});
	await hideAdminBar(page);
	const chapterTwo = page.getByText('Chapter Two', { exact: true }).first();
	await chapterTwo.waitFor();
	await chapterTwo.click();
	await page.waitForTimeout(1500);
	await settle(page);
	await shot(page, 'reader.png');

	// Collection page.
	await page.goto(`${base}/catalogue/collection/${entry.collection}/`, {
		waitUntil: 'domcontentloaded',
	});
	await hideAdminBar(page);
	await page.locator('.fl-item-card').first().waitFor();
	await settle(page);
	await shot(page, 'collection.png');

	await publicContext.close();

	// Installation setup, signed in as the administrator.
	const adminContext = await browser.newContext(contextOptions);
	const adminPage = await adminContext.newPage();
	prepare(adminPage);
	await adminPage.goto(`${base}/wp-login.php`, { waitUntil: 'domcontentloaded' });
	await adminPage.fill('#user_login', 'admin');
	await adminPage.fill('#user_pass', 'password');
	await adminPage.click('#wp-submit');
	await adminPage.waitForURL(/wp-admin/, { timeout: 180_000 });
	await adminPage.goto(`${base}/?free_library_manage=1&tab=settings`, {
		waitUntil: 'domcontentloaded',
	});
	const setupButton = adminPage.getByRole('button', { name: 'Installation setup' });
	await setupButton.waitFor();
	await setupButton.click();
	const presetSelect = adminPage.locator('#free-library-setup-preset');
	await presetSelect.waitFor();
	await adminPage.setViewportSize({ width: 1280, height: 1200 });
	await presetSelect.scrollIntoViewIfNeeded();
	await adminPage.waitForTimeout(800);
	await settle(adminPage);
	await shot(adminPage, 'setup.png');
	await adminContext.close();
} finally {
	await browser.close();
}

const compressor = ['oxipng', 'pngquant'].find((tool) => {
	try {
		execFileSync('which', [tool], { stdio: 'ignore' });
		return true;
	} catch {
		return false;
	}
});
if (compressor) {
	for (const name of ['catalogue.png', 'item.png', 'reader.png', 'collection.png', 'setup.png']) {
		const path = join(outputDirectory, name);
		const argumentsList =
			compressor === 'oxipng'
				? ['--opt', 'max', '--strip', 'safe', path]
				: ['--force', '--skip-if-larger', path];
		execFileSync(compressor, argumentsList, { stdio: 'ignore' });
		const size = (await stat(path)).size;
		process.stdout.write(`${name} after ${compressor}: ${size} bytes\n`);
	}
} else {
	process.stdout.write('No oxipng or pngquant on PATH; screenshots were left uncompressed.\n');
}

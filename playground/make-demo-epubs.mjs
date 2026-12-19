#!/usr/bin/env node
/* eslint-disable no-bitwise -- ZIP headers and CRC-32 are defined in terms of bit fields. */
/**
 * Generate the tiny demo EPUBs used by the Playground blueprint.
 *
 * The sample texts and cover designs are original to this repository and
 * released under the plugin licence (GPL-2.0-or-later). Each EPUB is a minimal
 * EPUB 3 package with one chapter, a navigation document, an OPF package
 * document and a rendered 600x900 cover image. Covers are typographic and are
 * rendered to PNG with the Playwright Chromium the repository already uses.
 * Output is deterministic for a given Chromium build.
 *
 * Usage: node playground/make-demo-epubs.mjs [--check]
 */

import { createHash } from 'node:crypto';
import { mkdir, readFile, writeFile } from 'node:fs/promises';
import { dirname, join } from 'node:path';
import process from 'node:process';
import { fileURLToPath } from 'node:url';
import { deflateRawSync } from 'node:zlib';
import { chromium } from '@playwright/test';

const here = dirname(fileURLToPath(import.meta.url));
const outputDirectory = join(here, 'demo');
const checkOnly = process.argv.includes('--check');

const works = [
	{
		file: 'the-lantern-keeper.epub',
		title: 'The Lantern Keeper',
		author: 'Mira Voss',
		year: '2021',
		language: 'en',
		type: 'Book',
		accent: '#7d8b73',
		description:
			'A keeper tends a lamp that has opinions about the weather. When the light fails, a spare wick turns out to be the least of what she has kept.',
		paragraphs: [
			'Every evening, Mira climbed the ninety-eight steps to the lantern room, and every evening the sea pretended not to know her. She trimmed the wick, polished the lens until the horizon doubled, and wrote the weather in a book with a broken spine. Fog: patient. Wind: from the west, carrying the smell of oranges. Ships: one, maybe two.',
			'The keeper had one rule. Light first, questions after. But the sea had a way of asking anyway. On the night the lamp coughed and nearly died, she sat in the dark with her hands full of matches and her heart doing something untidy. Then she remembered the spare wick in her coat pocket, the one she had kept for a year without knowing why.',
			'The light came back slowly, the way a shy person returns to a room. Out on the water, a small boat changed course. Nobody waved. Nobody needed to. Mira added one line to the book: rescued, probably. Then she put the kettle on.',
			'In the morning the inspector came and asked whether she had been frightened. She thought about it honestly. "Yes," she said. "But the lamp was not."',
		],
	},
	{
		file: 'notes-from-a-low-tide.epub',
		title: 'Notes from a Low Tide',
		author: 'Edwin Marchetti',
		year: '2019',
		language: 'en',
		type: 'Book',
		accent: '#78828c',
		description:
			'A walk along the waterline turns up a shoe, three bottles and a crab with boundary issues. An essay about what the tide leaves and what we choose to carry.',
		paragraphs: [
			'The tide went out and left the usual collection: a shoe with no partner, three bottles, a rope that might once have held something important. I walked the line where the water had been and picked up only what seemed to be waiting for me.',
			'At the far end of the beach there was a pool no bigger than a dinner plate, full of tiny lives going about their business with great seriousness. A crab no larger than a fingernail raised one claw at me. I raised one finger back. We understood each other perfectly, or not at all.',
			'On the way home I found a page of a book, soaked and unreadable except for the number 12 at the bottom. I decided it was from a very long poem about the sea, and that the sea had finally got round to editing it.',
			'Low tide is an honest hour. Nothing is hidden, and nothing is promised. You see what the water was carrying, and you can choose to carry some of it home, or leave it for the next high tide to sort out.',
		],
	},
	{
		file: 'a-field-guide-to-quiet-machines.epub',
		title: 'A Field Guide to Quiet Machines',
		author: 'Petra Lindqvist',
		year: '2023',
		language: 'en',
		type: 'Book',
		accent: '#a98f5f',
		description:
			'An affectionate inventory of kettles, clocks and lifts that ask for nothing. None of them are smart, and most of them are better company.',
		paragraphs: [
			'Machines that ask for nothing are rare, and the quiet ones are usually old. A kettle that has learned to stop at the right moment. A clock that loses four minutes a week and has never apologised. A lift in a department store that opens on the wrong floor and waits, politely, for someone to decide.',
			'The guide began as a list of things I could hear from my desk: the fridge, a printer clearing its throat, the building settling. Each entry has a habit, a sound and a small drawing. None of them are smart. Most of them are better company than the ones that are.',
			'If you are very still, you can hear the building thinking. It is not thinking about you. That is the comfort of it.',
		],
	},
	{
		file: 'the-cartographers-breakfast.epub',
		title: "The Cartographer's Breakfast",
		author: 'Irena Bell',
		year: '2017',
		language: 'en',
		type: 'Book',
		accent: '#a8796a',
		description:
			'A mapmaker draws a river one street too far east and puts a bakery in the water. Thirty years of taking sides, one cup of tea at a time.',
		paragraphs: [
			'Every map begins with a mistake and a cup of tea. The mistake is mine: I have drawn the river one street too far east, and now the bakery is in the water. I drink the tea and consider whether the bakery would mind.',
			'Maps are arguments dressed as facts. A coastline is a disagreement between the sea and the person holding the pencil. I have spent thirty years taking sides, and I am no closer to being right.',
			'At breakfast my daughter asks what I do all day. I tell her I make places smaller so people can carry them. She thinks about it, takes my toast, and says that seems fair. I redraw the river. The bakery stays exactly where it is.',
		],
	},
	{
		file: 'on-keeping-a-small-archive.epub',
		title: 'On Keeping a Small Archive',
		author: 'Amos Perrilyn',
		year: '2022',
		language: 'en',
		type: 'Article',
		accent: '#86707f',
		description:
			'Twelve boxes above a garage hold letters, receipts and a cassette with no label. The work is not to keep everything but to keep the right small thing.',
		paragraphs: [
			'An archive is a promise that the future will care, made by someone who cannot know. I keep twelve boxes in a room above a garage: letters, receipts, a cassette with no label, the minutes of a society that has not met since 1988.',
			'The temptation is to keep everything. The work is to keep the right small thing. A receipt tells you what something cost. A letter tells you what it was worth. I keep the letter and photograph the receipt.',
			'On damp days the room smells of paper and old rain. I open one box, write a note, close it. The archive grows by shrinking: every season I give something away, and every season it feels more complete.',
		],
	},
	{
		file: 'the-salt-almanac-issue-3.epub',
		title: 'The Salt Almanac',
		author: 'Junia Sorel',
		year: '2020',
		language: 'en',
		type: 'Periodical Issue',
		accent: '#6f8580',
		description:
			'Contributors describe one hour of their year, as exactly as they can. The pieces are arranged without dates, because a year is only a story we tell in order.',
		paragraphs: [
			'For the third issue we asked contributors to describe one hour of their year, as exactly as they could. What arrived was not a diary but a set of measurements: the hour before a storm, the hour of a hospital corridor, an hour spent waiting for bread to rise.',
			'We have arranged them without dates. A year is a story we tell in order, and these pieces refuse the order politely. Read one in the morning and another at night. The almanac does not mind.',
			'The salt in the title is not a metaphor. It is what remains on the window when the sea has been in the air, and it is a reminder that the ordinary hour is already preserved, whether or not anyone writes it down.',
		],
	},
];

const escapeXml = (value) =>
	String(value)
		.replaceAll('&', '&amp;')
		.replaceAll('<', '&lt;')
		.replaceAll('>', '&gt;')
		.replaceAll('"', '&quot;')
		.replaceAll("'", '&apos;');

const stableIdentifier = (title) =>
	`urn:uuid:${createHash('sha256').update(`carlina-library-playground:${title}`).digest('hex').slice(0, 32)}`;

const coverHtml = (work) => {
	const titleSize = work.title.length > 28 ? 43 : 52;
	return `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<style>
    html, body { margin: 0; width: 600px; height: 900px; }
    body {
        background: #ece7dc;
        color: #2f3733;
        font-family: 'EB Garamond', 'Liberation Serif', Georgia, serif;
        -webkit-font-smoothing: antialiased;
    }
    .cover {
        box-sizing: border-box;
        width: 600px;
        height: 900px;
        padding: 54px 58px 50px;
        display: flex;
        flex-direction: column;
        position: relative;
    }
    .head {
        display: flex;
        justify-content: space-between;
        align-items: baseline;
        padding-bottom: 14px;
        border-bottom: 1px solid ${work.accent};
        font-family: 'Liberation Sans', Arial, sans-serif;
        font-size: 13px;
        letter-spacing: 0.2em;
        text-transform: uppercase;
        color: #5d665f;
    }
    .head .type { color: ${work.accent}; }
    .body {
        flex: 1;
        display: flex;
        flex-direction: column;
        justify-content: center;
        align-items: center;
        text-align: center;
        padding-bottom: 30px;
    }
    h1 {
        margin: 0;
        max-width: 440px;
        font-size: ${titleSize}px;
        line-height: 1.14;
        font-weight: 500;
        letter-spacing: 0.005em;
        text-wrap: balance;
    }
    .author {
        margin: 34px 0 0;
        font-size: 25px;
        font-style: italic;
        color: #4d554f;
    }
    .foot {
        display: flex;
        align-items: center;
        gap: 14px;
        font-family: 'Liberation Sans', Arial, sans-serif;
        font-size: 12px;
        letter-spacing: 0.18em;
        text-transform: uppercase;
        color: #6a726b;
    }
    .foot .bar { width: 54px; height: 3px; background: ${work.accent}; }
</style>
</head>
<body>
    <div class="cover">
        <div class="head"><span class="type">${escapeXml(work.type)}</span><span>${escapeXml(work.year)}</span></div>
        <div class="body">
            <h1>${escapeXml(work.title)}</h1>
            <p class="author">${escapeXml(work.author)}</p>
        </div>
        <div class="foot"><span class="bar"></span><span>${escapeXml(work.language.toUpperCase())}</span></div>
    </div>
</body>
</html>`;
};

const renderCovers = async () => {
	const browser = await chromium.launch();
	const covers = new Map();
	try {
		const page = await browser.newPage({
			viewport: { width: 600, height: 900 },
			deviceScaleFactor: 1,
		});
		for (const work of works) {
			await page.setContent(coverHtml(work), { waitUntil: 'load' });
			await page.evaluate(() => document.fonts.ready);
			covers.set(work.file, await page.screenshot({ type: 'png' }));
		}
	} finally {
		await browser.close();
	}
	return covers;
};

const chapterNames = ['One', 'Two', 'Three'];

const splitParagraphs = (paragraphs) => {
	const groups = [[], [], []];
	const base = Math.floor(paragraphs.length / 3);
	const extra = paragraphs.length % 3;
	let index = 0;
	for (let chapter = 0; chapter < 3; chapter += 1) {
		const count = base + (chapter < extra ? 1 : 0);
		groups[chapter] = paragraphs.slice(index, index + count);
		index += count;
	}
	return groups;
};

const chapterXhtml = (work, chapter, paragraphs) => `<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops" xml:lang="en" lang="en">
<head>
    <meta charset="UTF-8" />
    <title>${escapeXml(work.title)}: Chapter ${chapterNames[chapter - 1]}</title>
</head>
<body>
    <section epub:type="chapter">
        <h2>Chapter ${chapterNames[chapter - 1]}</h2>
${paragraphs.map((paragraph) => `        <p>${escapeXml(paragraph)}</p>`).join('\n')}
    </section>
</body>
</html>
`;

const navXhtml = () => `<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops" xml:lang="en" lang="en">
<head>
    <meta charset="UTF-8" />
    <title>Contents</title>
</head>
<body>
    <nav epub:type="toc" id="toc">
        <h1>Contents</h1>
        <ol>
${chapterNames.map((name, index) => `            <li><a href="chapter-${index + 1}.xhtml">Chapter ${name}</a></li>`).join('\n')}
        </ol>
    </nav>
</body>
</html>
`;

const ncxXml = (work) => `<?xml version="1.0" encoding="UTF-8"?>
<ncx xmlns="http://www.daisy.org/z3986/2005/ncx/" version="2005-1" xml:lang="en">
    <head>
        <meta name="dtb:uid" content="${stableIdentifier(work.title)}" />
        <meta name="dtb:depth" content="1" />
        <meta name="dtb:totalPageCount" content="0" />
        <meta name="dtb:maxPageNumber" content="0" />
    </head>
    <docTitle><text>${escapeXml(work.title)}</text></docTitle>
    <navMap>
${chapterNames
	.map(
		(name, index) => `        <navPoint id="navpoint-${index + 1}" playOrder="${index + 1}">
            <navLabel><text>Chapter ${name}</text></navLabel>
            <content src="chapter-${index + 1}.xhtml" />
        </navPoint>`,
	)
	.join('\n')}
    </navMap>
</ncx>
`;

const coverXhtml = (work) => `<?xml version="1.0" encoding="UTF-8"?>
<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml" xmlns:epub="http://www.idpf.org/2007/ops" xml:lang="en" lang="en">
<head>
    <meta charset="UTF-8" />
    <title>Cover</title>
</head>
<body>
    <section epub:type="cover">
        <img src="cover.png" alt="${escapeXml(work.title)} cover" />
    </section>
</body>
</html>
`;

const packageOpf = (work) => `<?xml version="1.0" encoding="UTF-8"?>
<package xmlns="http://www.idpf.org/2007/opf" version="3.0" unique-identifier="book-id" xml:lang="en">
    <metadata xmlns:dc="http://purl.org/dc/elements/1.1/">
        <dc:identifier id="book-id">${stableIdentifier(work.title)}</dc:identifier>
        <dc:title>${escapeXml(work.title)}</dc:title>
        <dc:language>${escapeXml(work.language)}</dc:language>
        <dc:creator>${escapeXml(work.author)}</dc:creator>
        <dc:date>${escapeXml(work.year)}</dc:date>
        <dc:description>${escapeXml(work.description)}</dc:description>
        <dc:rights>GPL-2.0-or-later</dc:rights>
        <meta property="dcterms:modified">2026-01-01T00:00:00Z</meta>
        <meta name="cover" content="cover-image" />
    </metadata>
    <manifest>
        <item id="nav" href="nav.xhtml" media-type="application/xhtml+xml" properties="nav" />
        <item id="ncx" href="toc.ncx" media-type="application/x-dtbncx+xml" />
        <item id="chapter-1" href="chapter-1.xhtml" media-type="application/xhtml+xml" />
        <item id="chapter-2" href="chapter-2.xhtml" media-type="application/xhtml+xml" />
        <item id="chapter-3" href="chapter-3.xhtml" media-type="application/xhtml+xml" />
        <item id="cover-image" href="cover.png" media-type="image/png" properties="cover-image" />
        <item id="cover" href="cover.xhtml" media-type="application/xhtml+xml" />
    </manifest>
    <spine toc="ncx">
        <itemref idref="chapter-1" />
        <itemref idref="chapter-2" />
        <itemref idref="chapter-3" />
    </spine>
</package>
`;

const containerXml = `<?xml version="1.0" encoding="UTF-8"?>
<container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container">
    <rootfiles>
        <rootfile full-path="OEBPS/content.opf" media-type="application/oebps-package+xml" />
    </rootfiles>
</container>
`;

const crcTable = (() => {
	const table = new Uint32Array(256);
	for (let index = 0; index < 256; index += 1) {
		let value = index;
		for (let bit = 0; bit < 8; bit += 1) {
			value = value & 1 ? 0xedb88320 ^ (value >>> 1) : value >>> 1;
		}
		table[index] = value >>> 0;
	}
	return table;
})();

const crc32 = (buffer) => {
	let value = 0xffffffff;
	for (const byte of buffer) {
		value = crcTable[(value ^ byte) & 0xff] ^ (value >>> 8);
	}
	return (value ^ 0xffffffff) >>> 0;
};

// Fixed DOS timestamp: 1 January 2026, 00:00. Deterministic archives.
const dosTime = 0;
const dosDate = ((2026 - 1980) << 9) | (1 << 5) | 1;

const zipArchive = (entries) => {
	const localParts = [];
	const centralParts = [];
	let offset = 0;

	for (const entry of entries) {
		const name = Buffer.from(entry.name, 'utf8');
		const data = Buffer.isBuffer(entry.data) ? entry.data : Buffer.from(entry.data, 'utf8');
		const method = entry.store ? 0 : 8;
		const compressed = entry.store ? data : deflateRawSync(data, { level: 9 });
		const checksum = crc32(data);

		const local = Buffer.alloc(30);
		local.writeUInt32LE(0x04034b50, 0);
		local.writeUInt16LE(20, 4);
		local.writeUInt16LE(0, 6);
		local.writeUInt16LE(method, 8);
		local.writeUInt16LE(dosTime, 10);
		local.writeUInt16LE(dosDate, 12);
		local.writeUInt32LE(checksum, 14);
		local.writeUInt32LE(compressed.length, 18);
		local.writeUInt32LE(data.length, 22);
		local.writeUInt16LE(name.length, 26);
		local.writeUInt16LE(0, 28);
		localParts.push(local, name, compressed);

		const central = Buffer.alloc(46);
		central.writeUInt32LE(0x02014b50, 0);
		central.writeUInt16LE(0x0314, 4);
		central.writeUInt16LE(20, 6);
		central.writeUInt16LE(0, 8);
		central.writeUInt16LE(method, 10);
		central.writeUInt16LE(dosTime, 12);
		central.writeUInt16LE(dosDate, 14);
		central.writeUInt32LE(checksum, 16);
		central.writeUInt32LE(compressed.length, 20);
		central.writeUInt32LE(data.length, 24);
		central.writeUInt16LE(name.length, 28);
		central.writeUInt16LE(0, 30);
		central.writeUInt16LE(0, 32);
		central.writeUInt16LE(0, 34);
		central.writeUInt16LE(0, 36);
		central.writeUInt32LE((0o100644 << 16) >>> 0, 38);
		central.writeUInt32LE(offset, 42);
		centralParts.push(central, name);

		offset += local.length + name.length + compressed.length;
	}

	const centralDirectory = Buffer.concat(centralParts);
	const end = Buffer.alloc(22);
	end.writeUInt32LE(0x06054b50, 0);
	end.writeUInt16LE(0, 4);
	end.writeUInt16LE(0, 6);
	end.writeUInt16LE(entries.length, 8);
	end.writeUInt16LE(entries.length, 10);
	end.writeUInt32LE(centralDirectory.length, 12);
	end.writeUInt32LE(offset, 16);
	end.writeUInt16LE(0, 20);

	return Buffer.concat([...localParts, centralDirectory, end]);
};

const epubFor = (work, cover) => {
	const chapters = splitParagraphs(work.paragraphs);
	return zipArchive([
		{ name: 'mimetype', data: 'application/epub+zip', store: true },
		{ name: 'META-INF/container.xml', data: containerXml },
		{ name: 'OEBPS/content.opf', data: packageOpf(work) },
		{ name: 'OEBPS/nav.xhtml', data: navXhtml() },
		{ name: 'OEBPS/toc.ncx', data: ncxXml(work) },
		...chapters.map((paragraphs, index) => ({
			name: `OEBPS/chapter-${index + 1}.xhtml`,
			data: chapterXhtml(work, index + 1, paragraphs),
		})),
		{ name: 'OEBPS/cover.xhtml', data: coverXhtml(work) },
		{ name: 'OEBPS/cover.png', data: cover },
	]);
};

await mkdir(outputDirectory, { recursive: true });
const covers = await renderCovers();
let stale = false;
for (const work of works) {
	const path = join(outputDirectory, work.file);
	const generated = epubFor(work, covers.get(work.file));
	if (checkOnly) {
		let existing = null;
		try {
			existing = await readFile(path);
		} catch {
			existing = null;
		}
		if (!existing || !existing.equals(generated)) {
			stale = true;
			process.stderr.write(`stale: ${path}\n`);
		}
	} else {
		await writeFile(path, generated);
		process.stdout.write(`wrote ${path} (${generated.length} bytes)\n`);
	}
}

if (checkOnly && stale) {
	process.exitCode = 1;
}

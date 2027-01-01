import { readdirSync, readFileSync } from 'node:fs';
import { dirname, join, relative, sep } from 'node:path';
import { fileURLToPath } from 'node:url';
import { gzipSync } from 'node:zlib';

const projectRoot = dirname(dirname(fileURLToPath(import.meta.url)));
const buildDirectory = join(projectRoot, 'free-library', 'build');

// Entry ceilings bound initial load; total ceilings include reviewed lazy
// reader/editor workflows and captured administrative command boundaries.
const budgets = {
    // 1.7.177: +0.6 KB raw for the shared focus trap and toast wiring of the reader's sheets
    // (measured 110,627 raw / 37,122 gzip).
    // 1.7.181: +5.4 KB raw for the route title and focus on client navigation (LIB-R-052) and
    // self-dismissing toasts (LIB-R-061), both needed on every route (measured 116,117 / 38,927).
    // 1.7.182: +0.2 KB raw for train B's host settings, consent policy and leave guard (measured 118,136 / 39,732).
    // 1.7.184: no code change. The entry sat at the ceiling, and the chunk hashes it embeds differ with the
    // folder it is built in, which measured 40,001 gzip outside the committing worktree (118,868 raw).
    // Since the next release the lazy chunks are hashed by content ([contenthash]), so the entry is the same in every
    // folder (measured 118,868 raw / 39,978 gzip).
    // The browser title follows an item into another language: needed on every route (measured 120,175 / 40,342).
    // The page of a link, chosen before anything else is loaded (measured 122,636 / 41,001).
    // Settings that change on the page, and whether there are recommendations (measured 124,119 / 41,506).
    'index.js': { raw: 126_000, gzip: 42_000 },
    // TR-31a: the vendored review.css, imported through src/index.css for the
    // Translations screens. Measured at this change: 269,087 raw / 34,510 gzip.
    // 1.7.176: +2.6 KB raw / 0.9 KB gzip for the reader's E-ink rules and docked layout.
    // 1.7.177: +2.6 KB raw / 0.3 KB gzip for the reader's popover and sheets, My Library's
    // shared controls and the review contract's revision 5 styles (measured 278,643 / 36,288).
    // The catalogue's bar for search, order and view, with its small-screen and e-ink forms.
    // The player's slider, whose parts each family of browsers names in its own way (measured 289,614 / 38,122).
    'index.css': { raw: 292_000, gzip: 38_500 },
    // 1.7.145: +3.2 KB raw / 360 B gzip for reader-facing type, role and
    // citation strings, after moving typeLabels into library-ui-shared (it had
    // been copied into eight lazy chunks, about 19 KB).
    // +5.2 KB raw / 1.0 KB gzip for reader-facing item field and structure
    // labels in six languages (one item-view chunk, no cross-chunk copy).
    // +11.2 KB raw / 3.3 KB gzip for loading skeletons, the item-not-found view
    // and the tab-row overflow cue. The skeleton modules live in
    // library-ui-shared (left to webpack they were copied into ten lazy chunks,
    // about 50 KB); the entry grew by 0.5 KB.
    // +1 KiB raw for the preloaded catalogue and item reads: the start-up read
    // helpers and the single-use item preload (gzip stays within its ceiling).
    // Raised on 4 December 2026 to 4,250,000 raw / 1,172,000 gzip (about 1 percent of room
    // each) on Luke's word, to leave room for Phase 2; the per-entry ceilings are unchanged.
    // 1.7.158: the item card's helpers moved into library-ui-shared (they had been copied
    // into seven lazy chunks): about 52 KB raw / 17 KB gzip less in total.
    // TR-31a: review.css in index.css and the generated review wording module
    // in the Manage chunks. Measured at this change: 4,282,923 raw /
    // 1,178,381 gzip in all.
    // TR-31b: the Translations screens, one lazy chunk loaded only in Manage's
    // Translations tab (the screens and the shared passage editor, about 76 KB raw),
    // and their host CSS. Measured at this change: 4,372,156 raw / 1,203,651 gzip
    // in all; index.js is unchanged.
    // 1.7.176: the same E-ink and reader layout work, plus My Library reading every page:
    // measured 4,393,094 raw / 1,209,358 gzip in all.
    // 1.7.177: packets 2 and 3b and the review contract at revision 5: measured
    // 4,421,450 raw / 1,219,926 gzip in all.
    // 1.7.181: train A's 280 findings across the reader, forms, Manage and Translations
    // screens: measured 4,557,892 raw / 1,251,237 gzip in all.
    // 1.7.183: the total now counts nested vendored assets such as the pdfjs-wasm fallback;
    // measured 5,002,253 raw / 1,370,411 gzip.
    // Source folders: the review list, linked files and connecting a server, all in Manage's lazy
    // chunks; measured 5,113,457 raw / 1,401,936 gzip.
    // Reading apps: the page in My Library, a lazy chunk of its own, and the setting; measured
    // 5,171,876 raw / 1,417,298 gzip.
    // Files: the list of stored files, lazy chunks of Manage, after removing sources and importing
    // a catalogue; measured 5,236,759 raw / 1,434,422 gzip.
    // Papers and chapters in the search and on a person's page; measured 5,299,525 raw / 1,450,143 gzip.
    // Where files came from, Library Doctor and new issues of periodicals, in lazy chunks of Manage and
    // of the item form; measured 5,356,809 raw / 1,467,334 gzip.
    // Editions made by machine: the list of those that wait, publishing them and the rights of an item, with
    // their texts; measured 5,430,849 raw / 1,490,674 gzip.
    // Listening: the player, a lazy chunk of its own (42 KB), and Listen on the item page and in My Library;
    // measured 5,491,061 raw / 1,509,703 gzip.
    // Links for people without an account: their page with the parts of the item page it shows, and the list of
    // links in Manage, all in lazy chunks; measured 5,617,335 raw / 1,547,746 gzip.
    // Comments that wait, and invitations with their page; measured 5,643,904 raw / 1,557,448 gzip.
    // What an account sees: the screen People, a lazy chunk of Manage, after connecting assistants and adding all
    // found works at once; measured 5,700,735 raw / 1,575,334 gzip.
    // Details and cover of an item, a lazy chunk of its own, with its texts; measured 5,799,759 raw /
    // 1,604,674 gzip.
    // Lists that go on while scrolling, authors as a filter, the tree of folders, keys of the reader, and the
    // settings in order with their texts; measured 5,898,799 raw / 1,635,835 gzip.
    // Kindle and DjVu books in the reader: their parsers, in lazy chunks that only such a book asks for; measured
    // 5,999,000 raw / 1,668,000 gzip.
    // Accounts that are looked after here: adding somebody, their role and password, and the page of one's own
    // account, in lazy chunks; measured 6,028,000 raw / 1,676,000 gzip.
    // Books of one's own: who sees a work, what others keep private, whose a source is; measured
    // 6,135,000 raw / 1,705,000 gzip.
    // Photographs from Wikimedia, a folder of Google Drive as a source and uploads in a Nextcloud, in lazy chunks;
    // measured 6,236,000 raw / 1,733,000 gzip.
    // The marker, with which a box highlights a passage, and its texts; measured 6,348,000 raw / 1,773,000 gzip.
    total: { raw: 6_430_000, gzip: 1_800_000 },
};

const measured = (path) => {
    const contents = readFileSync(path);
    return { raw: contents.length, gzip: gzipSync(contents).length };
};

const failures = [];
for (const fileName of ['index.js', 'index.css']) {
    const size = measured(join(buildDirectory, fileName));
    const budget = budgets[fileName];
    console.log(`${fileName}: ${size.raw} bytes raw, ${size.gzip} bytes gzip`);
    if (size.raw > budget.raw || size.gzip > budget.gzip) {
        failures.push(`${fileName} exceeds ${budget.raw} raw/${budget.gzip} gzip bytes`);
    }
}

// Every shipped JS/CSS file counts, including vendored payload in build
// subdirectories (for example pdfjs-wasm/openjpeg_nowasm_fallback.js).
const listAssets = (directory, base = buildDirectory) =>
    readdirSync(directory, { withFileTypes: true }).flatMap((entry) => {
        const path = join(directory, entry.name);
        if (entry.isDirectory()) return listAssets(path, base);
        const name = relative(base, path).split(sep).join('/');
        return entry.isFile() &&
            !name.endsWith('-rtl.css') &&
            ['.js', '.css'].some((extension) => name.endsWith(extension))
            ? [path]
            : [];
    });
const total = listAssets(buildDirectory).reduce(
    (sum, path) => {
        const size = measured(path);
        return { raw: sum.raw + size.raw, gzip: sum.gzip + size.gzip };
    },
    { raw: 0, gzip: 0 },
);

console.log(`all production JS/CSS: ${total.raw} bytes raw, ${total.gzip} bytes gzip`);
if (total.raw > budgets.total.raw || total.gzip > budgets.total.gzip) {
    failures.push(
        `production JS/CSS exceeds ${budgets.total.raw} raw/${budgets.total.gzip} gzip bytes`,
    );
}

if (failures.length > 0) {
    throw new Error(failures.join('; '));
}

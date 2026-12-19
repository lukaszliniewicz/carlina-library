# Reader and edition browser fixture

This loopback-only fixture serves synthetic catalogue data and a generated EPUB.
It uses the current source with the last production stylesheet build. No live
account, catalogue or provider is accessed.

```sh
npm run build
fixture_tools=$(mktemp -d)
npm install --prefix "$fixture_tools" esbuild jszip
READER_BROWSER_TOOLCHAIN="$fixture_tools/package.json" node tests/fixtures/reader-editions/serve.mjs
```

Open `http://127.0.0.1:4178/reader/1`. Advance beyond the first spread and change
font size, line height and margins, including several successive changes. The
original passage should remain in the visible spread and columns should align
without a page turn. After several changes, reset settings and verify that the
original spread and passage return exactly; repeating the sequence must not walk
backward through the book. Navigate to another spread and repeat to ensure the
anchor follows navigation. Open the edition dialog, check its link, Escape dismissal
and focus restoration. Check the catalogue panel and dialog at 390px and desktop
widths. The fixture uses numbered paragraphs so location regressions are visible.

The build toolchain lives outside the product dependency lock. Generated bundles
stay under ignored `.cache/reader-editions/`; stop the server after inspection.

`READER_BROWSER_TOOLCHAIN="$fixture_tools/package.json" npm run test:related-editions:browser`
automates phone/desktop edition-dialog links, geometry, Escape and focus checks
with a generated EPUB. It chooses a free loopback port and closes its own server.

For a content-specific regression, set `READER_EPUB_PATH` to an authorized local
EPUB file before starting the server. It stays outside Git and is served only on
loopback; the catalogue fixture remains synthetic. Repeat the same round trip
after navigating to the affected passage in that book.

## Automated settings regression

The finite loopback runner builds the real reader, generates a three-chapter EPUB,
and samples frame state while changing appearance. It records iframe replacement,
blank/intermediate text-layout frames, engine calls, and approximate settling time.
It also checks repeated reset round trips, explicit navigation, custom colors,
mobile menu exclusivity, and appearance on a newly loaded chapter. The browser
comes from the repository's pinned `@playwright/test` development dependency;
`esbuild` and `jszip` use the external fixture toolchain above.

```sh
READER_BROWSER_TOOLCHAIN="$fixture_tools/package.json" npm run test:reader-settings:browser
READER_BROWSER_TOOLCHAIN="$fixture_tools/package.json" READER_BENCH_ENGINE=firefox npm run test:reader-settings:browser
READER_BROWSER_TOOLCHAIN="$fixture_tools/package.json" READER_BENCH_WIDTH=390 npm run test:reader-settings:browser
```

Use `READER_BENCH_LABEL` for a separate evidence directory and optionally set
`READER_BENCH_REF` to a hexadecimal baseline commit. The baseline reader source
is loaded using `git show`; the working tree is not changed. `READER_EPUB_PATH`
selects an authorized local book, as in the interactive fixture. Evidence is
written to ignored `.cache/reader-settings/` directories. Actual-book evidence
must remain private: paragraph identifiers/CFIs and screenshots may identify
content even though the report does not serialize the book's full text.

Each timing row is a small, instrumented, headless sample, not a browser support
claim or a compositor-level guarantee. Mobile timings can include opening its
compact menu. The in-place adapter is specific to the installed epub.js default
manager; rerun these checks when changing that dependency. Fixed-layout books
retain a guarded public-API fallback rather than inheriting the reflowable-book
no-replacement claim. The fixture closes its browser and server on completion.


## Layout, citations, and book-note acceptance

The settings runner now starts with publisher CSS that deliberately narrows the
book's main wrapper. It checks real text width and explicit column count, not
only the renderer's page-count metadata. Use **Page layout** to choose Automatic,
One column, or Two columns independently of Comfortable, Wide, or Full width.
Margins display CSS pixels and must not change the chosen column count. Reset
restores Automatic/Comfortable and the viewport-appropriate starting margin.

Desktop acceptance includes odd widths, 1920/2560-pixel windows, a narrower
window and restoration, immediately after explicit navigation. The same iframe
and anchored passage must remain. At 390 pixels, a requested spread has a truthful
single-column fallback until sufficient reader width becomes available.

The synthetic EPUB includes a cross-chapter note reference. Opening its popout
must preserve both frame identity and reading location; Escape restores focus
to the reference. **Open in book** is the explicit navigation path. The runner
also checks content exclusion for scripts, inline events and media, and saves a
note-popover screenshot. An optional external EPUB must have a `doc-noteref`
reference in its first spine document for this complete note-acceptance run.
Keep external-book screenshots and locator-bearing reports private.

Citation role projection has its own PHP regression; unit tests cover author,
editor, translator and translation-editor separation, display/copy ampersands,
HTML escaping, and one-line plain-text RIS fields. The popout tests additionally
cover keyboard focus, async dismissal, allowed internal resources and bounded
rich-text extraction. These checks do not claim general CSL conformance or
browser acceptance for Safari, vertical-writing or fixed-layout publications.

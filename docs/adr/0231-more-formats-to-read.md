# ADR-0231: Kindle and DjVu files are read as what they resemble

**Status:** Accepted.\
**Date:** 2026-12-29\
**Depends on:** ADR-0210

## Context

The Library takes MOBI, AZW3 and DjVu files, and reads their title, author and cover. The reader opened PDF and EPUB only, so such a book could be downloaded and nothing more. Everything around the reader (saved places, highlights, notes, contents, the keys, the display menu) knows two kinds of place: a page of a PDF and a position in an EPUB.

## Decision

1. **There are still two kinds of text in the reader.** A Kindle book is shown as flowing text and a DjVu page by page. `format` in the answers of the reader keeps the two values `epub` and `pdf`, and so do saved places, notes and highlights. `stored_format` says beside it what the file is, when that is something else. Whatever works in a PDF or an EPUB works in the new formats without knowing them.
2. **The browser does the work.** The server sends the file as it is, with its own media type, under the reader's usual rules. Nothing is converted or stored on the server, which needs no new program, and a download is the file that somebody added.
3. **A Kindle book becomes an EPUB in memory**, and the EPUB reader opens that. The same file must always give the same EPUB, since saved places count elements and characters in it. A change in the conversion that moves them is a change of saved places, and a test compares the result byte for byte.
4. **The parser for Kindle files is that of foliate-js** (MIT), kept in `src/vendor/` at a named commit, since the project publishes no package of its own.
5. **DjVu pages are drawn by djvu-rs** (MIT), compiled to WebAssembly and run in a worker. It is asked for only when a DjVu is opened. DjVu.js can do more, but its licence is GPL 2.0 only, which does not go together with this plugin's.
6. **Of the copies of a book, the item page offers one of each kind**: EPUB before AZW3 before MOBI, and PDF before DjVu. The others stay under the other versions.
7. **A book with copy protection is named as such.** It says that it opens only on a Kindle or in its app, and does not offer to try again.

## Consequences

- Opening a large Kindle book takes a moment longer than an EPUB, once each time it is opened. The file itself is what the browser's cache keeps.
- A site whose security policy forbids WebAssembly cannot show DjVu pages. It needs `'wasm-unsafe-eval'` for scripts.
- Contents lists and searches that the server makes from the text of a file still know PDF and EPUB only. The reader reads the contents from the book itself.
- Reading apps that keep their place with the Library go on doing so for EPUB and PDF only.

## Alternatives considered

- **Converting on the server** with Calibre or DjVuLibre. Many places where WordPress runs have neither, and a second copy of each file would have to be kept, paid for and brought up to date.
- **A second reader** for the new formats, with its own places and notes. Everything that the reader can do would have to be made and maintained twice.

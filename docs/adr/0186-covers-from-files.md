# ADR-0186: Covers from files

**Status:** Accepted.\
**Date:** 2026-12-22\
**Depends on:** ADR-0175, ADR-0182, ADR-0183, ADR-0185

## Context

A work of a source folder has a cover when an image lies beside the book or an EPUB has one inside. A PDF with neither
has none, and in a collection of PDFs that is most works. The cover of an EPUB on another server is taken from the
whole file each time it is shown, because nothing is kept.

## Decision

1. **Analysis makes the cover** while it has the file locally, proven and unchanged: page one of a PDF, drawn by
   Poppler with a limit of 10 seconds, after shorter ones for finding the tools and the page's size, and, for a source on another server, the image inside an EPUB when it is at most
   2 MB. An EPUB of a server folder is read on demand, as before.
2. **It is kept in protected storage,** in `source-covers/<table prefix>/`, named by the content hash of the file, so
   a moved or renamed file keeps it. The directory is per site, since sites of a network share the protected root. It
   is written under a temporary name and renamed. A file without a full hash has no kept cover. Where the protected
   storage is not set up, the covers of server folders still work, drawn or read each time they are shown.
3. **A cover is an extra.** No failure, timeout or missing tool changes what analysis records about the file.
4. **A PDF whose first page could be drawn says `has_cover`,** on another server only once it is kept, so its work names it as it names an EPUB's. For one work the order
   is the image beside the book, then the EPUB, then the PDF.
5. **A kept cover is shown first,** by the hash of the file as last observed and analysed, without opening the source.
   The checks on the proposal's source, the file's availability and the source's folder stay in front of it. Without
   one, an EPUB is read as before, a PDF of a server folder is drawn on demand and then kept, and a PDF on another
   server has none.
   What is kept is validated like any other image before it is given out.
6. **A draft takes its cover the same way,** so the draft of a PDF has its first page.
7. **The daily cleanup removes covers whose hash no analysis names,** at most 300 files a run, those longest unchecked
   first, and none younger than an hour. Removing the plugin with its data removes them with the protected root.
8. **The analyser version is raised,** so that files analysed before get their cover at the next scan.

## Consequences

- The next scan of every source reads all its files again, which on another server costs their download.
- Analysing a PDF takes up to some seconds more. The time budget is still looked at between files.
- The page renderer of ADR-0139 gets a way to draw a page as far as its crop box, which is the part a reader shows. Its
  previews keep the rule that a cropped page is left to Imagick.
- A file over 100 MB on another server has no cover.
- A cover that could not be made is tried again only when the file or the analyser version changes.

## Alternatives considered

- **Drawing a page whenever it is shown** would fetch the whole file from another server each time.
- **A table of covers** would repeat what the analyses already say: which contents there are.

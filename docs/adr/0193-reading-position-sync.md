# ADR-0193: The reading position, kept in step with reading apps

**Status:** Accepted.\
**Date:** 2026-12-23\
**Depends on:** ADR-0192

## Context

KOReader and Readest can send the place a person has reached to a server and ask for it on another device. The protocol is
KOReader's: a document is named by a fingerprint of its content, the place is a page number or a path into the EPUB as
KOReader sees it, and the app decides what to do with an answer. The Library's reader keeps its own place, as a page or an
EPUB CFI. The two ways of naming a place inside a chapter can be converted only by parsing the chapter exactly as KOReader
does; the converters that exist fail on badly made books, and the best one has a licence the Library cannot take.

## Decision

1. **`<catalogue>/sync/` speaks KOReader's protocol**, with the user name and password of a connected app. Accounts cannot be
   made there.
2. **An app's place is stored as it was sent**, one per person and document, with the device's name and the time. Between two
   apps it is therefore exact. The Library's own place is never overwritten by it.
3. **A document is known by its content:** the MD5 of twelve samples of 1,024 bytes. The Library works the same value out
   for its files in the background, and again when a file changes. A place that arrives before that is kept and finds its
   book later. Names of files are not used.
4. **Books that are not in the Library are kept too**, up to 5,000 documents a person, the oldest first to go. A member
   would otherwise need a second server for the rest of their books. They are a fingerprint and a place, without a title.
5. **In the Library's reader** a line offers the place from the app when it is the later one and a different one: the exact page
   of a PDF, the beginning of the chapter of an EPUB. The person decides.
6. **To an app** the Library's place goes only when it is the later one: the page of a PDF, and for an EPUB the chapter, and
   only when it lies after the chapter the app has reached, so that nobody is thrown back to a chapter's beginning.
7. **It is private:** no other person or administrator sees it in the Library. It is in the personal data export and goes with
   the account.

## Consequences

- An encrypted file has to be decrypted once to be recognised, so a large encrypted library takes a while.
- Writing notes into a PDF on the device changes the file and so its fingerprint. The place is then kept as that of another
  book.
- The share read of an EPUB is counted differently by the two sides. It is passed on as each side sent it.

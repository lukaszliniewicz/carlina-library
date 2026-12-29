# ADR-0204: A record of where a file came from

**Status:** Accepted; implementation is recorded separately.\
**Date:** 2026-12-25\
**Depends on:** ADR-0026, ADR-0175, ADR-0177, ADR-0195, ADR-0197, ADR-0202

## Context

The Library keeps one name for a file. Editors may correct it, readers download the file under it, and after a correction the name the
file came with is lost. Who brought the file, by which way, and what exactly was in it is not kept either: `source_hash` is a hash of
the address. For a draft made from a source the Library knows which details came from the book's own data, which from its file
name and which from a library catalogue, but it forgets that when the source is removed. Work done on a file by other programs, such as a derived edition, needs a
fixed point to refer to.

## Decision

1. **A table of its own, written once.** `origins` has one row for each arrival of a file: the version it became, its name as it came, the way it took, the place, who
   brought it, when, its size, a hash of its bytes and what the provider said. Nothing changes a row and no screen, route or tool can. The name that readers see stays
   where it is and can still be corrected.
2. **Written when the file has arrived**, not when its version row is made. An upload to Google Drive has a row long before its bytes, and often never gets them.
3. **The hash is that of the bytes that came**, before the Library encrypts or converts them. It names its method: `sha256:` for uploads and for Google Drive, which
   tells it without a download; `xxh128:` for a file that stays in its source, as the analysis has it (ADR-0177). An encrypted file found later has none.
4. **What was there before is marked as found later.** The Library asks once, in the background, what Google Drive says about each older file, and reads the hash of
   those on the server. Such a row carries the date it was found and says so; the name in it is the one the provider remembers. It never claims to know who brought the file.
5. **A failure to write a record does not stop an upload.** The daily run then finds the file as one without a record, if it is on Google Drive or on this server; it does not look into a bucket. A draft from a source writes its records in its own
   transaction and is tried again as a whole.
6. **Details have an origin too.** (Since ADR-0222 there is a further row each time somebody takes details from a catalogue on the web, and rows keep a mark of what was written.) An item made from a source or from a list keeps one row without a version: which details came from where, the name of the source or
   list, and which catalogue was asked when. Details that somebody corrected before accepting the draft are marked as entered by hand.
7. **Only those who may edit the item see it.** The read of an item for editing carries it, over REST and MCP. No public answer, feed or export does.
8. **A record lives as long as its version or item**, and is swept with the daily housekeeping afterwards.

## Consequences

- A copy of a version for a course or for another item is not an arrival. It gets a record that says "found later", with the same hash as its original.
- Videos on YouTube, links and files of the media library have no record: the Library does not hold them.
- A second arrival for the same version, when a file comes back after its source was removed, adds a row. The newest one is shown.
- The user of a record is the number that the version has as its author; it is treated in the same way when an account goes.

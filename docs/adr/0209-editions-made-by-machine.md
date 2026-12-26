# ADR-0209: Editions made by machine

**Status:** Accepted; implementation is recorded separately.\
**Date:** 2026-12-26\
**Depends on:** ADR-0063, ADR-0070, ADR-0174, ADR-0202, ADR-0204

## Context

A program can make a readable book of a scan, or a recording of a book. Until now its result came back like any upload: readers saw it at once, nothing
said what it had been made from or how, and an answer that got lost could lead to the same file twice. The rule that such an edition needs a stated right and somebody's
decision before it is published existed only on paper.

## Decision

1. **A command of its own for bringing it back.** `POST /items/{id}/editions` takes a file that was uploaded before, the file it was made from with the hash of the
   bytes the program worked on, what made it, and a key chosen by the caller. The Library compares the hash with the original as it is now and refuses when the original has changed.
   It reads the result itself and compares its hash too. The same key answers with the same edition; the same bytes for the same item are refused.
2. **A record of how it was made, kept beside the version.** `derived_editions` has one row for each edition: kind, source version, its format and hash, the hash and size of the
   result, tool, tool version, model, voice, settings, when it was made, who brought it, and who published it. It says what a file was made of; `origins` keeps saying where a file came from (ADR-0204).
   The version's `source_version_id` is not used: it also names the original of a copy, and copying the edition to another item would then point to the scan.
3. **It waits until somebody publishes it.** A waiting edition has the state `waiting` where other files have `ready`. Every list, search, feed, export for the public, course and address asks for a ready file, so for everybody who may not
   edit the item it does not exist, also by its exact address, and a way that is added later is closed by itself. Those who may edit the item can open, read and download it. A save of the whole form, restoring it from the
   trash and making a file the main one never publish it.
4. **Publishing asks why we may.** The item states its rights once: in the public domain, our own work, or by permission of somebody named, with an optional note. Without that statement an edition cannot be published. It can be given in the
   same call. Readers see it. Every later step that offers such a file asks again: reinstating, replacing it with a correction, rolling that back, and linking it to another item, which has to
   state its own rights.
5. **A person's agent may do what the person may.** Handing in, publishing and discarding ask for the same rights by every way in. The record says when an agent acted. No step is reserved for a screen.
6. **Readers are told, next to the file,** that a machine made it and from what. The note comes from the record, so an editor cannot lose it by changing a label.
7. **Discarding is the trash (ADR-0070).** The edition can be brought back for as long as any file, and then waits again.
8. **Only text for now:** an EPUB made from a PDF. Recordings follow with a player. A translated book is an item of its own (ADR-0063).

**26 December 2026: audio came in.** The kind `audio` is one audio file made from a PDF or an EPUB of the item. Its source may be an edition, because an EPUB made from a scan is
the natural thing to read aloud; the record then names the EPUB, and each of the two files carries its own note. The voice has to be named. The file is recognised by its bytes and may be
as large as the way it was uploaded allows. There is no command that replaces a recording in place: a new one is brought back and the old one discarded.

## Consequences

- A record lives as long as its version and is swept with the daily housekeeping afterwards. When the file is deleted but a link on another item keeps it, the record goes to that link.
- A person may delete the original. The edition stays, and its record keeps the original's format and hash.
- When the original is replaced by a better scan, the edition stays and still says what it was made from.
- Where the hash of the original as it came is unknown and the file is encrypted, the Library has to read the file to compare it. A file above that limit is refused with its reason.
- An upload that nobody hands in goes with the daily housekeeping after a day, as before. A program therefore uploads its result when it is finished.

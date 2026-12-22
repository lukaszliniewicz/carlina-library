# ADR-0177: Analysing the files of a scanned source

**Status:** Accepted.\
**Date:** 2026-12-22\
**Depends on:** ADR-0031, ADR-0175, ADR-0176

## Context

A scan records which files a source holds and which of them changed. Before files can be grouped into works and
compared with the catalogue, each one needs a format, a fingerprint and whatever bibliographic metadata it carries.

ADR-0041 to ADR-0043 describe an earlier analysis store. It binds evidence to one entry of one scan, admits content
only as a keyed SHA-256 and has no place for metadata. Scans now write entries only for changes (ADR-0175), and links
compare plain XXH128 hashes.

The design had put parsing in a supervised PHP child. Such a child starts WordPress again for every file, and needs a
command-line PHP that a web request often cannot find.

## Decision

1. **One row per object.** `source_object_analyses` (source schema 13) holds the analysis of each source object's
   current observation: state, reason, attempts, format, size, fingerprint, full hash and metadata. The ADR-0041 store
   is not used for scanned sources and stays as it is until its disposition is decided.
2. **What waits for analysis** is worked out from the rows: an available object without a row for its current
   observation revision and the current analyser version. Raising the analyser version therefore analyses everything
   again, and a scan needs no entry for an unchanged object that is still waiting. PDFs that were read while Poppler was
   missing wait again once it is there.
3. **Fingerprints** are XXH128: one over the size and three 64 KiB samples, one over the whole file. A full hash that
   takes longer than 60 seconds is given up, and the file keeps its sample fingerprint. Hashes identify content for this
   site's own bookkeeping and are no protection against forgery; no route, log or page shows them.
4. **A touched file is not parsed again.** When the size, the fingerprint and the full hash equal those of the last
   successful analysis, only the observation revision moves on.
5. **Parsing runs inside the job, with limits instead of a child process.** XML is at most 2 MiB, without entities or
   network access; an EPUB has at most 10,000 members and its cover is never written; Poppler's tools run as bounded
   commands with their own deadlines. The start of each analysis is committed before the file is opened. A file found
   started a second time ended two runs, so it is recorded as `crashed` and passed over; the next scan tries it once
   more, since a restarted server looks the same. A slice that meets a started file ends after it, so several bad files
   cannot use up one job's attempts.
6. **The signature decides the format.** The file name's extension separates only formats that share a signature.
7. **Without Poppler** a PDF keeps its format and hashes and has no metadata, with the reason recorded.
8. **The job.** `source_analysis` is a durable job kind. Discovery enqueues its first slice when a scan completes; each
   slice analyses files in object order for up to 15 seconds and enqueues the next. A file that cannot be read, or that
   changed since the scan saw it, is tried again by later scans, three times at most until it changes.
9. **What is read from a PDF.** pdfinfo gives the title, authors, subject and page count; the text of the first eight
   pages gives the rest. A title or author that pdfinfo states is dropped when those pages hold at least 500 letters and
   lack it (the longest word of a name, half of the longer words of a title), since it is often left over from a
   template. ISBNs and DOIs are taken from the text. The language follows from the script where that settles it, else
   from the share of common words, and only with a clear lead. The year is the latest one in the lines of copyright and
   publication; a later edition may raise it, reprints and lines with a web address do not count. When the pages settle
   nothing, the field stays empty, since a person notices a gap and overlooks a wrong value.
10. **Names and titles from every source** are tidied the same way. "Last, First" with dates or roles becomes "First
    Last"; what catalogues and shops add to a title is cut; titles that a program left behind are dropped.
11. **The schema check.** Each store verifies the source schema before every operation, close to a hundred queries. A
    worker reuses a verified report for a minute and reads only the schema marker in between, which a migration moves
    before it touches a table.

## Consequences

- An analysis survives scans: unchanged files are never read again.
- A read that hangs inside the operating system, as on a network mount whose server is gone, holds the worker until the
  mount answers or gives up. Discovery has the same limit. A source on a network share should be mounted with a timeout.
- Metadata is read by path, after the checked read. Someone who can write to the folder could swap in a link to another
  file for that moment and put the original back. They would learn nothing: a librarian would see the title of a book
  that the server can read anyway. Closing the gap would mean copying every file first, so it is accepted.
- A file whose result the database keeps refusing is set aside like one that ends the worker. A chain of jobs that broke
  because the database was away continues with the next scan, which reads only what is still waiting.
- A PDF's creation date is not offered as a publication date, and titles or authors that a program left behind (file
  names, escape codes, account names) are dropped, so the file name can take their place.
- A crash costs one repeated file. A file that always crashes PHP costs three runs and is then left alone, listed with
  its reason.
- A file whose permissions are repaired is read again at once when its mode changed, since the mode is part of the stat
  fingerprint. When only its owner changed, three failed attempts leave it alone until it is analysed again on request.
- Installing Poppler does not start a scan. The next one reads the PDFs that were recorded without metadata.
- Remote sources will analyse a downloaded copy through the same readers.

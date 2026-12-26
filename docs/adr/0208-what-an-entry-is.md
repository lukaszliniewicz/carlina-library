# ADR-0208: What a contents entry is, and where else the same work stands

**Status:** Accepted; implementation is recorded separately.\
**Date:** 2026-12-26\
**Depends on:** ADR-0061, ADR-0066, ADR-0203

## Context

A volume of proceedings holds papers, addresses, sermons, reports, hymns and pages of minutes. In the table of contents they all look alike. The English and the German volume of one congress hold many of the same
papers, and nothing says so: whoever finds one does not learn of the other. The stored list cannot take new keys, because an older version of the Library would refuse to read it.

## Decision

1. **Facts stand beside the list.** One small table says for an entry of one list what it is (article, paper, address, report, sermon, editorial, review, poem or hymn, section, other) and to which work it belongs.
   The stored list, its hash and its revision stay as they are.
2. **A work is a number that entries share.** It has no page and no record of its own. It says only that the same work is printed there too. Whether that is a translation or a reprint is seen from the volume and its language,
   so the two are not confused (ADR-0066).
3. **Somebody says it.** Nothing is guessed from titles. An editor sets it in the editor of the table of contents, an agent with one call for a whole list.
4. **It applies at once.** These facts have no draft. They are not part of what is published, they describe it.
5. **Readers see it where entries stand alone:** in the search and on a person's page, with "also in" and the other volume. The other place is named only to those who may find it by searching.
6. **Facts go with their entry.** When a list is published without an entry, its facts are dropped; when a version is deleted, too. A work with one entry left is none.

## Consequences

- Facts belong to the list of one file. When an item shows the list of another file, they have to be given again.
- An agent that sends a changed list back without the ids of its entries makes new entries, and their facts are lost at the next publication. The guidance says so.
- Linking joins whole works. A volume that already shares the work then gains a printing too, also one that the editor who links may not edit. Its list is not touched, and it is named only to those who may find it.
- A search by genre and structured data for search engines can follow, once enough entries have one.

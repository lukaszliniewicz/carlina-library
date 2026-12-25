# ADR-0203: Contents entries in search, and the people they name

**Status:** Accepted; implementation is recorded separately.\
**Date:** 2026-12-25\
**Depends on:** ADR-0059, ADR-0061, ADR-0066, ADR-0072

## Context

A volume of proceedings or an issue of a journal is one item, and its papers are entries of its published contents list. The search
looked at items only, so a reader had to know in which volume a paper is. A person named only in contents lists had no page either,
while the lists themselves linked every such name to one: the link ended at "not found", and a biography written for that person was
seen by nobody but editors.

## Decision

1. **The search answers with entries too, apart from items.** `GET /tocs/entries` returns the title of an entry, the people it names,
   the page and the item it stands in. It looks at the title, at the names as printed, and at the names and aliases of the linked
   people. A word may also match the title or the date of the item, so that a name and a year find a paper in that year's volume, but at
   least one word has to match the entry itself.
2. **An entry is found where its item is found.** The query is the one of the catalogue, with its rules for drafts, private and
   unlisted items, members, groups and languages, and with the same filters. Only items that a course owns are left out, because the
   same entry stands in the original. The link into the reader is given to those who may read the file.
3. **The index is a help, never evidence** (ADR-0061). `version_toc_entries` has one row for each entry of the one list that the page of
   an item shows, and carries the hash of that list. A row counts only while that hash is the one of the list published now, the
   list still fits its file, and the version is ready and offered to readers. What the answer shows is read from the published list
   itself.
4. **The index mends itself.** It is written after a list is published, and once a day, and after an upgrade in the background, for every
   list whose rows are missing or of another hash; the rows of a list that no longer fits its file, or that its item no longer shows,
   are dropped. Nothing that copies, renames or replaces a file has to know of it.
5. **One item gives one hit.** Where a PDF and an EPUB of an item both have a contents list, the entries come from the list that the
   item's page shows.
6. **A person has a page when an entry names them.** The rule for authors of items holds for people of entries as well: the item must be
   one that the present reader finds. The page shows the entries by date, with the name as printed where it differs. The list of
   authors, the sitemap and the export follow the same rule in SQL, which cannot tell which list an item shows or whether it fits its
   file, so they look at the rows of the index as well.
7. **Search engines are told of a person's page when it says something.** A person without an item of their own needs a biography or two
   entries; otherwise the page asks not to be indexed and is not in the sitemap.
8. **An alias finds its person's works.** The search for items, the list of authors and the search of the host look at aliases, and at a
   person's own name where the item prints another.

## Consequences

- An entry has no page and no address of its own. Its link is the reader at that place, or the item.
- The rows are a copy of published lists, also of items that only some may see. Every question goes through the rules for items, so nobody finds more than before. The rows are left out of the export and can be deleted at any time.
- `toc_contributions` in the answer of an author stays as it is. It ends at 50 rows before the rules are asked, so the screens use the
  new route.
- A list that no longer fits its file drops out of the search and off a person's page at once, until somebody publishes it again. Where
  the item has another list, that one takes its place within a day.
  Whoever is named only there has no page for as long; the list of authors and the sitemap follow within a day.
- Until the index is filled after an upgrade, people named only in contents lists are missing from the list of authors. It takes minutes.

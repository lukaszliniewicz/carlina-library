# ADR-0172: Prefixed item, reader and My Library pages

**Status:** Accepted; implementation and deployment are recorded separately.\
**Date:** 2026-12-06\
**Depends on:** ADR-0170, ADR-0171\
**Supersedes:** ADR-0170 in part (an item without a translation is served under
a prefix; a prefixed item without a page redirects instead of a 404) and
ADR-0171 in part (item, reader and My Library moves stay under the prefix; item
cards always link the prefixed item page)

## Decision

A visitor who chose a launched language keeps its interface on every page they
read: the listing (ADR-0171), item pages, the reader and My Library.

- `/<language>/<catalogue-root>/item/<slug>/` serves every item that has a public
  page under ADR-0170's rule (published, not owned by an LMS course, its bare
  URL the Library alias, indexable, a determined source language). With a
  published translation in that language it is the equivalent, as before.
  Without one it shows the item's own text with the interface in the prefix
  language: `noindex`, canonical to the bare URL, hreflang alternates naming
  only real translations, and the item's title and description marked with the
  item's full language tag (`en-GB`), which is also the language its read asks
  for and the server preloads (`item_text_language`).
- A prefixed item address with no such page (an unknown slug, a draft, a
  private, unlisted or LMS-owned item) answers a 302 to the bare address with
  the query less `lang`, the same answer for every case, so it tells no more
  than the bare address does. It sends no-cache headers, but Cloudflare's rule
  for signed-out Library pages may keep it for up to ten minutes. An
  unlaunched language stays a finite 404.
- `/<language>/<catalogue-root>/reader/<id>/` and
  `/<language>/<catalogue-root>/my-library/` are served with the prefix
  language; a decoded prefix or an unlaunched language is a 404. My Library,
  bare or prefixed, is `noindex` with no canonical and no alternates (it keeps
  the catalogue's title), so the theme's language forwarder never sends a
  visitor from it to a listing.
- The theme's language control gets, on an item page, the bare page for the
  item's language (and, under a prefix, for English) and the page under every
  launched prefix; on My Library, My Library under every launched prefix.
  Alternates still come first.

## Frontend

The prefixed document keeps ADR-0170's memory router. A routed move to an item,
a reader or My Library opens that page under the prefix; any other path opens
bare. A move that keeps the path writes its query and hash to the address bar
under the prefix on every prefixed page, not only the listing, and Back and
Forward follow it. The memory entry never holds a share token. On a prefixed
listing every item card is a plain link: the item's prefixed page when the list
read shows it can have one (public, listed, a determined language), and the
bare item otherwise; the server still decides, and redirects a prefixed item
without a page.

My Library's Continue link for a book started from a saved note carries the
note's place and `resume=1`: the reader's own saved place wins once it is read,
and the note's place is used when there is none, so the note's place does not
replace a progress row the list had not loaded. A PDF waits for that read as
an ordinary open does; an EPUB opens at the note's place at once (its engine
applies only a later CFI) and then moves. A reader who moves before the saved
place arrives stays where they moved. A shared place without `resume=1` opens
where it says.

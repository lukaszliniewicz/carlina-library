# ADR-0171: Language-prefixed catalogue listing

**Status:** Accepted; implementation and deployment are recorded separately.\
**Date:** 2026-11-21\
**Depends on:** ADR-0170\
**Supersedes:** ADR-0170 in part (the catalogue is no longer never prefixed;
list responses may carry equivalents on request)

## Decision

The catalogue listing is served at `/<language>/<catalogue-root>/` for every
language in the launch set (ADR-0170), with the same closed prefix set and the
same rewrite prefix pattern as item equivalents. Its interface is translated and
its list and facet reads ask for the prefix language, so translated titles show
and untranslated items fall back to their source text. A language outside the
launch set, or any prefix while localization is off, is the item route's finite
404. A catalogue at the site root has no prefixed listing.

Authors, collections, reading workspaces and application views remain bare.
Every other `/<language>/<catalogue-root>/<path>` that no Library rule serves
redirects with an uncached 302 to `/<catalogue-root>/<path>`, keeping the query
without `lang`; an unlaunched language and a decoded prefix are 404. That rule
is the last of the Library's `top` rules: a `bottom` rule follows core's page
rule and never sees a multi-segment path. Items keep their own rule and 404.

## Equivalent listings and SEO

A prefixed listing is an equivalent of the bare listing when its language has
at least one item with an item equivalent under ADR-0170. That is decided per
language and per request from one grouped read of the published-localization
candidates, then rounds that resolve one candidate per undecided language and
double; the catalogue is never walked.

- The bare listing keeps its canonical. A prefixed listing is its own canonical,
  with the same `fl_page` rule.
- The bare listing and every prefixed one list the bare listing, every
  equivalent prefixed listing and `x-default` (bare), in launch order.
- A prefixed listing that is not an equivalent is still served but is
  `noindex,follow`, is no alternate anywhere and is absent from the sitemap.
- Filtered listings keep their existing `noindex` rule.
- An equivalent prefixed listing names its Open Graph locale and the others,
  as the host catalogue does.
- A `catalogue-translations` sitemap subtype lists the equivalent prefixed
  listings and is absent when there is none.
- `iarf_theme_language_links` gives the theme's language control the bare
  listing and every launched prefixed listing, keeping links already set, so a
  visitor can reach a listing that is not an equivalent.

## List reads and frontend

A list read with `equivalents=1` and a launched `lang` adds each item's
`equivalents` map, decided by the single-item rule. The flag is removed before
the list read and its public cache, so those are unchanged and a list without it
makes no new queries. Which items carry published text in which language comes
from the response's language coverage and the object cache (one day, keyed by
item, public modification stamp and language); a failed read is not cached. The
access part of the rule reads the canonical rows on every call and is never
cached. Only the prefixed listing and its server seed send the flag.

The prefixed listing keeps the memory router of ADR-0170 at the bare path. The
listing's query is mirrored into the address bar under the prefix (a new history
entry when the move added one), Back and Forward move the router with it, and
page links carry prefixed hrefs. Any other routed path is a document navigation:
the catalogue under the page's prefix, everything else bare. Item cards link the
prefixed item page when the list read gave an equivalent and the bare item
otherwise. On a prefixed listing the language control opens that language's
listing, or the bare listing with `?lang` for a language outside the launch set.
Bare pages are unchanged.

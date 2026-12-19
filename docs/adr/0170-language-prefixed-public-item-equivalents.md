# ADR-0170: Language-prefixed public item equivalents

**Status:** Accepted; implementation and deployment are recorded separately.\
**Date:** 2026-11-14\
**Depends on:** ADR-0071, ADR-0128, ADR-0156, ADR-0167

## Decision

A published catalogue-text localization of an item can also be served at a
language-prefixed URL, `/<language>/<catalogue-root>/item/<slug>/`, on the same
model the site uses for translated pages. The bare item URL remains canonical
for the item, and every prefixed URL carries its own canonical and localized
title and description.

Equivalents exist only for item pages. Authors, collections, the catalogue,
reading workspaces and application views are never prefixed. An equivalent for
item `I` in language `L` exists only when all of these hold:

- `L` is in the launch set and in the Library's enabled language registry;
- catalogue-text localization is enabled;
- `I` is published and anonymously indexable, with no failed indexability read;
- `I` is not an LMS `owned` or `ambiguous` projection, and its public URL is the
  Library item URL;
- a published localization exists whose `language_code` is exactly `L` and
  which carries text;
- `L` differs from the item's source language.

Region variants such as `pl-PL` do not create an equivalent in this phase. A
missing equivalent is a 404; no URL is invented. A prefixed page ignores and
never forwards a `share_token`.

The shared contract `IARF_Public_Equivalents_V1` is vendored under
`includes/equivalents-v1/` behind `class_exists` and a minimum `REVISION` of 1.
Below that revision every feature is off: no rules, no alternates, no
equivalents. The helper owns only pure URL, tagging, and printing primitives;
the Library keeps its routes, policy, storage and release lifecycle.

## Launch set and routes

`free_library_public_content_languages()` is the request-local launch set. It
normalises `apply_filters( 'iarf_public_content_languages', get_option(
'free_library_public_content_languages', array() ) )` to the closed prefix set
(`de`, `hi`, `hu`, `ja`, `nl`, `pl`), intersects it with the enabled Library
language registry, and is empty when localization is off. The host filter is
authoritative where a host is present; standalone installs configure the option. There
is no settings screen.

Six static rewrite rules cover every prefix so a launch-set change needs no
flush. A stored rewrite-rule version flushes once on upgrade. The Library also
declares its catalogue page through `iarf_app_route_roots`.

## Request handling

A prefixed request must resolve an existing equivalent before the item shell is
built; every other outcome is a 404, including an unknown slug, a language
outside the launch set, and a logged-in viewer of an unindexable item. The
authorized initial state passes `L` explicitly and re-checks
`resolved_language` and `fallback_used`.

Legacy `?lang` on a bare item request redirects with 301: to the equivalent when
one exists, and to the bare URL when `?lang` is the source language. Only
anonymous GET/HEAD requests without a share credential are redirected. Other
requests render with the SEO rules below.

## SEO and language metadata

For items, the canonical is the bare URL on a bare page and the equivalent URL
on a prefixed page. A `?lang` other than the source language makes the bare page
`noindex` while the canonical stays bare. Open Graph locales come from the
shared language table; alternates are printed only when at least one equivalent
exists, in source, launch-order and `x-default` order. No `?lang` URL is
advertised. The `<html lang>` and the `iarf_content_language` filter report the
prefixed language, and the theme language list uses the same equivalent set.
The neutral printer builds the same document through the theme filter and prints
it with the shared helper; the document title follows `pre_get_document_title`
in that path only.

The WebPage `inLanguage` is the page's text language. A creative work's
`inLanguage` is its resource-language projection per ADR-0071, not the
catalogue-text language.

Every item document, including the LMS-owned, failed-indexability and private
shell branches, sets a title, a `<title> – <site name>` document title and a
description. A Library page never falls back to the bare site name; a missing
entity title uses the catalogue name or `Free Library`.

## Sitemap, REST and frontend

An `item-translations` sitemap subtype emits one URL per existing equivalent for
items admitted by the existing anonymous index specification, with `lastmod`
from the localization publication time when stored. It is absent when the
launch set is empty.

Single-item REST reads expose `equivalents` (`{}` when none) and `bare_url`;
list responses do not. Frontend settings expose `public_content_languages` and
`content_language`. A prefixed page mounts the application with a memory router
at the bare path so links stay bare; the first routed path change leaves it for
the absolute bare URL. Hash-only changes stay native. The item view uses the
prefixed language and ignores `?lang`, the stored preference and the browser
language. On a bare page, a stored explicit preference with a published
equivalent continues to that equivalent once. The language selector is unchanged
in this phase and remains the designer's follow-up.

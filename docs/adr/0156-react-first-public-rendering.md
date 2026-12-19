# ADR-0156: React-first public rendering

**Status:** Accepted

**Date:** 2026-10-24

**Decision scope:** Public page presentation and initial application delivery

## Context

The PHP preview and React application independently render the same pages. Their
different navigation, covers, spacing and responsive layouts cause a conspicuous
page replacement. Maintaining visual parity would preserve two implementations
of the interface. The application uses `createRoot`; it does not hydrate PHP
React markup.

Google can render JavaScript, including visible Shadow DOM content, but rendering
may be queued. Other consumers may not execute JavaScript. Server metadata and
initial JSON alone do not establish that page text has been indexed. These limits
do not justify retaining a second full interface or adding a Node rendering
service. See [Google's JavaScript SEO guidance](https://developers.google.com/search/docs/crawling-indexing/javascript/javascript-seo-basics).

## Decision

React owns the normal visible interface. Until its stylesheet and initial view
are ready, show a small loading message. Remove the duplicate PHP page/card/cover
renderers, their parity styles, their HTML transport global and the unused
competing JavaScript state constant. Preserve the active
`window.freeLibraryInitialState` payload, seed freshness and route/language checks.
A missing or failed application stylesheet shows an explicit reload notice.
React render errors retain the existing error boundary.

WordPress retains routing, authentication, capability checks, HTTP status,
canonical URLs, robots directives, structured metadata and sitemaps. This change
does not introduce crawler-specific responses, user-agent detection or a second
backend.

Keep a small native `noscript` public fallback: bounded catalogue links and
pagination, anonymously indexable canonical item metadata and published TOC
labels, and public author/collection indexes. Reuse existing anonymous query and
item-index decisions. Never derive this projection from actor-formatted data,
working translations, grants or share credentials. Sparse canonical entities,
failed authority and failed reads retain neutral navigation. Author/collection
detail and account/reader/editor routes have only neutral catalogue navigation;
no new detail authorization path is created for the fallback.

The fallback has plain headings, short descriptions, links and a native TOC
disclosure. It has no cover renderer, app menu, account controls or storage
locators. JavaScript-enabled clients do not paint it. Embedded collection
selection, order, display attributes, canonical authorization and private/no-store
behavior remain; its admitted public list is confined to the same `noscript`
boundary. Protected embeds retain neutral fallback navigation.

This supersedes ADR-0021's duplicate anonymous SSR presentation consumer and the
initial visible PHP disclosure described for ADR-0059. Public presentation
configuration, published version-specific TOC ownership and metadata admission
remain in force. Standalone and embedded installations use the same renderer.

## Acceptance and limits

Exercise the actual production JavaScript/CSS/chunks with a controlled delayed
script: only loading content may paint before React, followed by one complete
view. Check desktop/mobile reflow, rendered public text, fresh/expired initial
data, stylesheet failure and JavaScript-disabled public navigation. Keep the
existing anonymous policy and structured-metadata fixtures.

These local checks establish application behavior, not Google/Bing indexing or
an installed outcome. Release acceptance still requires the final artifact and
the applicable installed browser journey. Search Console inspection and actual
indexing observations remain operational evidence rather than a support promise.

# ADR-0219: A closed catalogue keeps its names to itself

**Status:** Accepted.\
**Date:** 2026-12-28\
**Depends on:** ADR-0216

## Context

When the catalogue is for members, a stranger finds no works. The names of public collections and of all subjects were still told: by the REST API, on a collection's page, in the sitemap and in the list for search engines. "Public" on a collection is what it starts with and means "not private", so nobody decided that these names go out. A shelf called after an illness or a court case says enough without its books.

## Decision

1. **Names follow the catalogue.** While it is for members, a stranger is told of a public collection, a subject or a type only when it stands with a work that was made public by itself. A type of collections is told where such a collection has it. Anything else is as if it were private.
2. **Members, editors, named readers and people with a link** see what they saw before. So does everybody while the catalogue is public.
3. **One rule in one place:** `free_library_open_collections_sql()`. The list, a single collection, its page, the sitemap and the list for search engines all ask it.

## Consequences

- Making one work public in a closed library shows the shelves and subjects it stands on, because its page names them anyway.
- An empty public collection in a closed library has no page for strangers. It gets one with the first public work in it.
- With a public catalogue the queries are the same as before.

## Alternatives considered

- **A setting of its own for names.** One more question whose answer nearly everybody expects to be the one about the catalogue.
- **Making collections private when the catalogue closes.** It would change what people chose, and opening the catalogue again could not tell which ones to open.

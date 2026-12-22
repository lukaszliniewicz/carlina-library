# ADR-0187: Online lookups by DOI and ISBN

**Status:** Accepted.\
**Date:** 2026-12-22\
**Depends on:** ADR-0012, ADR-0175, ADR-0178, ADR-0180, ADR-0186

## Context

Many files of a source folder say little about themselves beyond a DOI or an ISBN on their first pages. Public
services know the rest. ADR-0175 allows lookups by those identifiers, off by default and offered per source.

## Decision

1. **A switch per source,** `catalogue_sources.lookups`, off. Turning it changes neither the revision nor the
   configuration generation, so no file is read again. Source managers turn it, on the sources route or with WP-CLI.
2. **Only the identifier is sent.** A DOI goes to `doi.org` as CSL JSON, following at most five redirects, HTTPS only,
   through the guarded requests of ADR-0184. An ISBN goes through the book metadata service to Open Library, and to
   Google Books only where the site has a key and Open Library gave nothing. No cover is fetched.
3. **One answer serves every source,** in `source_lookups`: found, not found or failed. The DOI is asked first and at
   most three ISBNs, since a file may state a whole series list.
4. **A job, `source_enrichment`, follows matching.** It asks for one identifier at a time, at least a second apart per
   service. A service that answers 429 or 503 is left alone as long as it asks, and the job waits with it. A failed
   lookup is tried again after one, two, four and eight days, five times in all.
5. **An answer counts** when its title has the same words as the title in the file or the file name, in any order, a
   subtitle missing on one side. Authors alone count too (the same family name and first initial), unless the file
   states a title of its own that shares no longer word with the answer's.
6. **It fills what is empty** and replaces a title or authors that came only from the file name. What the file says is
   never replaced, the year included. A title that the file name has is kept when only the authors agree. The values
   are marked with the origin `lookup`, and a person's edits stay over them. Accepted works are not touched.
7. **The folders that change are grouped again** by a matching run, which also matches the new values against the
   catalogue. Matching starts enrichment only while an identifier has no answer, and every request leaves one.

## Consequences

- After the switch is off no further identifier is asked for; one that is being asked about is finished. Looked-up values stay in a proposal until its folder is grouped
  again.
- Words are compared as they stand, so "Art of Examples" does not agree with "The Art of Examples" by title alone.
- A failed lookup is retried only when a matching run happens, so a source that is never scanned again keeps it failed.
- Schema 14 adds one column and one table; an installation at 13 upgrades with the same command.

## Alternatives considered

- **Looking up during analysis** would make the first proposals wait for other servers.
- **Asking again for every source** would send the same identifiers many times.
- **Trusting any answer to the identifier** would take another book's name from a series list or a reference.

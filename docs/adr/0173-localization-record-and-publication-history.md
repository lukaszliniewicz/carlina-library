# ADR-0173: Library localization record and publication history

**Status:** Accepted; implementation and deployment are recorded separately.\
**Date:** 2026-12-09\
**Depends on:** ADR-0120 (canonical translation versions), ADR-0170 (language-prefixed item equivalents)

## Decision

`item_localizations` records whose working text it holds (`working_written_as`,
`person` or `model`), the fingerprints of the English that text was made against
(`working_unit_hashes`), and the live published version (`published_mode`,
`published_unit_hashes`, `published_version_id`). The append-only
`item_localization_versions` table keeps every publication with its titles,
field fingerprints, source hash, mode, writer, acceptor, publisher, times,
machine check and worker; `replaced_at` closes the previous live row.

The server decides the record from the authenticated channel. A browser REST
request that passes the review contract's `is_person_request()` is a person's;
the MCP bridge, an application password and a translation run are always a
model's. Provenance is derived the same way: `mcp` for the bridge and runs,
`manual` for REST. A client's provenance value is accepted and ignored.

The Library vendors the review contract's helper byte-identically and loads it
only when `IARF_Translation_Review_V1` is absent, as the translation contract is
loaded. A copy the host already loaded is used when it loaded first.

A model's save over a person's working text, or one that would change a person's
live passage, is refused with `review_person_version_present` (409,
`data.passages`) unless an editor or administrator sends `replace_person_version`;
the same applies to a model's unpublish. A save that changes no field writes
nothing, so it cannot relabel a person's text or advance the revision.
Publication and unpublish keep the version change and the row update in one
transaction. Translation runs refuse a person's text with the conflict outcome
and reason `person_version`; the wider run selection and endings are TR-24b.

Existing rows are filled once on upgrade, only where the columns are NULL, in
bounded batches. Localization readiness requires the five columns and the
versions table, so a failed ALTER or CREATE leaves the layer not ready rather
than serving a schema the code cannot read.

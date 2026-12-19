# ADR-0128: Canonical item language and storage retirement

**Status:** Accepted (source and cutover contract; installed acceptance is separate)

**Date:** 2026-10-15

**Extends:** ADR-0071's resource-language distinction and ADR-0127's finite
metadata-retirement pattern. This retires the `book_language` storage window that
ADR-0127 excluded; its other exclusions and decisions remain unchanged.

## Decision

`items.language_code` is the scalar item-language source. Ordinary edit, detail,
list-related, recursive-child and sibling responses use that canonical value,
normalized with `und` for missing, empty or invalid state. They omit the retired
`book_language` and `item_book_language` scalar aliases. A populated old value
never revives a deliberately empty canonical field. The editor and anonymous
catalogue query consume only the canonical scalar.

Explicit non-null child language wins; an empty child string means `und`.
Otherwise a nonempty canonical parent language is inherited. An empty parent
language does not clear an existing child. NULL version languages continue to
inherit their item language and are never rewritten to `und` by this retirement.
The separate bibliography-language arrays, including explicit unknown state under
ADR-0071, remain authoritative and unchanged. Ordinary reads perform no DDL or
persistent conversion.

Both fresh item-schema builders omit `book_language`; additive upgrades preserve
existing columns and values. Explicit historical reconciliation independently
proves optional-column presence before reading it. A proved absence uses a fixed
NULL projection, while failed or malformed discovery prevents the affected audit
or write. Historical canonical-first conversion remains available for admitted
older schemas; no ordinary request reintroduces that compatibility fallback.

Physical contraction uses one fixed private item-table ALTER, with the existing
administrator, bounded whole-census, exact preimage, independent writer-seal and
idle-connection requirements. Every current scalar code must already be exactly
normalized; otherwise an explicit conversion is required first. Archive every
historical value verbatim and retain a reviewed disposition for populated claims.
Preserve all canonical item, author and version data, including ownership,
revisions, bibliography metadata, provider-original references and NULL languages.

The reviewed text-only author conversion is a separate bounded write stage before
the contraction census. It uses existing canonical identities and the existing
revision-guarded relationship command; printed credits remain explicit. A reviewed
collective-profile classification correction preserves its identity and every
reference. `item_author` remains an intentional derived display/search cache,
never an author-identity input or a WordPress ownership field.

Retire ordinary text-only author search and private-PDF duplicate comparison after
the coordinated conversion. A finite stale-cache refresh uses already explicit
canonical display credits and preserves relationship IDs, revisions and ownership.
Archive the old labels; retain the canonical names and every printed relationship
credit. Cache refresh does not resolve identities or alter attribution.

One coordinated metadata cutover may share a fresh checksummed off-host database
backup and verified isolated restore. Review exact command/preimage manifests and
stop on drift. After irreversible DDL, uncertain or partial results retain the
writer hold for inspection. Recovery uses the full verified backup and prior
artifact; it does not reconstruct retired columns automatically or apply a
pre-contraction row inverse after contraction.

## Acceptance boundary

Prove fresh absence, additive preservation of a deliberately established historical
language witness, canonical read/write and explicit reconciliation after actual
contraction, and no recreation on migration rerun. Exercise conflicting and
unknown language claims without changing bibliography arrays or inherited version
languages. Independently verify the reviewed author relationships/profile and
complete retained data at each installed cutover.

Local focused/native, aggregate, packaged/restore and dev/production evidence stay
separate. Provider mutation, physical media cleanup, public-support expansion and
Maintenance M closure are not implied.

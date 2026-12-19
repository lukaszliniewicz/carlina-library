# ADR-0104: Explicit canonical child media deletion

Status: Accepted for this bounded implementation; verification and deployment are recorded separately.
Date: 2026-10-07
Depends on: ADR-0089, ADR-0096

## Context

The hierarchy mapper drops a child's explicit `delete_versions` list. It also
interprets an empty canonical `versions` array as a flat-media replacement and
infers deletion of existing main/subtitle rows. Root canonical saves treat the
array as upsert inputs; omission from that array alone does not delete a row.

## Decision

A child canonical `versions` array takes precedence over flat main/subtitle
fields, including when empty. Forward it unchanged without reconstructing flat
versions or inferring deletion IDs. Forward an explicitly supplied child
`delete_versions` array unchanged to the existing item writer. Refuse a present
non-array `versions` or `delete_versions` envelope before invoking that child writer;
malformed canonical input must not select destructive flat compatibility behavior.

When no canonical array is supplied, retain the existing checked flat-media
mapping and cleanup. Append any inferred flat deletion IDs to explicit IDs rather
than replacing them. This compatibility branch remains pending caller conversion.

The existing writer and media lifecycle continue to own same-item deletion,
write authority, lineage, subtitle history, LMS references, transactions and
caption cleanup. No new permission, provider operation or deletion lifecycle is
introduced. YouTube video objects remain references, not deletion targets.

## Limits

This repairs transport; it does not retire ordinary-save YouTube alias conversion
or alias-triggered detachment. Child alias forwarding remains until its callers
migrate. The full form remains a partial save: a foreign deletion ID can be
refused after child metadata persists, while all media rows remain intact.
Malformed envelopes stop before that child writer; earlier siblings or parent
effects are not rolled back. UI conversion, wider legacy retirement, supported
upgrade readiness and deployment remain separate work. The separately supplied
`translations` list retains its existing mapping; this decision changes only
canonical media-array transport and flat main/subtitle compatibility.

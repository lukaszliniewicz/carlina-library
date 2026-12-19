# ADR-0106: Selected YouTube upgrade workflow

**Status:** Accepted (source contract; packaged acceptance recorded in the ledger)

**Date:** 2026-10-07

**Supersedes:** ADR-0077's global YouTube backfill/projection passes and
ADR-0099/0100's transport-registration deferral. Their identity, transaction,
receipt, inverse, reference and readiness rules remain in force.

## Decision

Keep explicit localization maintenance for additive schema, language, version,
caption-binding, legacy document/subtitle and other existing normalization.
Remove its all-item YouTube attachment insertion and compatibility projection
write passes. Its read-only census and critical verify gates remain: unresolved
YouTube identity, conflicts or projection drift cannot promote readiness.
Optional Drive checks remain separately opt-in and may refresh credentials.

Register `free-library youtube-conversion apply|restore` only in the existing
WordPress CLI bootstrap, after the root command. Delegate to the existing family
completion and immutable database cores. Require an explicit current administrator,
exact private reviewed manifest, file SHA256 and `--yes`. Registration grants no
automatic conversion, read-path repair, REST/MCP endpoint or scheduled trigger.

Historical upgrades use schema/normalization apply, selected read-only planning,
reviewed apply, then clean localization verify. Keep the original manifest and
immutable receipts for replay or exact inverse. Restoration advances revisions;
a later reconversion needs a fresh reviewed preimage. Other normalization can
legitimately alter version facts, so plan after it and finish it before apply.

LMS-owned items retain ordinary Library edit refusal. A healthy host gateway,
administrator role or matching canonical identity is not owner-specific mutation
authority. Do not use the old global workflow to circumvent that refusal. A
supported owner-authorized conversion and current installed readiness remain
separate coordinated work. The compatibility column and remaining consumers stay
until their asset and operational retirement gates pass.

Source/native proofs, a packaged standalone rehearsal and installed conversion
are distinct. This decision authorizes no deployment, live database mutation,
provider change, physical deletion or expanded support claim.

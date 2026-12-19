# ADR-0157: Frozen primary caption policy and owner-attested staged uploads

**Status:** Accepted for the coordinated LMS workflow tranche. Verification and deployment are separate.

**Date:** 2026-10-25

**Extends:** [ADR-0068](0068-drive-first-deferred-captions.md)

## Context

Deferred caption fan-out can spend quota on optional language combinations before
the primary ones finish. A caller-reported YouTube ID also supplies no evidence
of channel, privacy, processing or duration. Native playback and publication keep
their existing authority and remain independent of deferred YouTube delivery.

## Decision

- Freeze `publication_options.caption_delivery_policy` in each publication.
  `all` retains the existing pair selection; an absent field means `all`, and an
  unknown value fails closed. The coordinated publisher emits `primary` for new
  snapshots. Existing snapshots, saved saga identities and retry schedules keep
  their recorded meaning.
- `primary` prioritizes matching-language pairs and source-language original
  video pairs within the existing timeline groups, with deterministic ID ties.
  An unchanged synced optional binding is retained. A skipped optional replacement
  cannot protect a stale tracked predecessor when its replacement will not run.
- Before a primary insertion, verify the hash-guarded canonical WebVTT cue ends
  against positive owner-duration evidence. Missing or incompatible evidence
  refuses insertion. Caption bytes are preserved; cue bounds establish neither
  audiovisual alignment nor continuous freshness of an external video.
- New staged LMS uploads freeze the authenticated channel, requested privacy
  and the caller's original-file declaration. Claim verification requires exact
  channel/video/privacy, embedding, successful processing and positive duration,
  followed by current principal/gateway/preimage proof and byte-sensitive native
  compare-and-set/readback. A ready claim can repeat its exact identity; it cannot
  be rebound. Old pending claims without usable intent are retained and refused.
- Provider ownership remains `provider_managed=0`. Metadata attestation and a
  declared original digest grant no provider deletion or original-byte proof.
  Metadata responses stay bounded and raw provider errors stay out of responses
  and logs. The optional integration adds no neutral-installation prerequisite.

## Acceptance and limits

Existing publication, transaction, lease, saga, deduplication and cooldown owners
remain authoritative. The new fields need no schema migration or read-time repair.
Focused attestation/primary-policy fixtures and the combined source candidate own
local evidence; current-provider, installed-pair and exact-artifact promotion
require their separate release acceptance.

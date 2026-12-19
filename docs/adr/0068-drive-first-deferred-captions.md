# ADR-0068: Drive-first LMS publication with deferred post-publication YouTube captions

Status: Accepted for this bounded implementation. Verification and deployment are recorded separately.
Date: 2026-09-26
Depends on: ADR-0006, ADR-0009, ADR-0062
Supersedes (narrowly): the blanket "service must never open a transaction" source-text reading for one new method only; caller-owned stage/promote paths are unchanged.

## Context

Pre-publication YouTube caption fan-out couples course publication to provider
quota: a 14-caption revision prepares drafts, then promotion activates each
candidate with a separate visibility update. When quota exhausts mid-flight
(production: 9/14 activated, compensation failed), publication stalls even
though native Drive delivery plus canonical local subtitles already serve
every viewer. The deferred job is owned by the host's existing queue; Library
owns the projection-side contract.

## Decision

1. `promote_projection($course, $revision, $options = [])` gains an additive
   `defer_captions` option. With it set, projection/text/media commit proceeds
   only after `validate_deferred_caption_delivery()` passes; YouTube bindings
   are left untouched and nothing is marked active. Without it, the strict
   legacy prepare+activate gate is byte-identical.
2. The deferred gate is read-only and safe inside the publisher transaction:
   no YouTube call, no provider authorization, no Drive fetch, no binding
   write. It proves two decoupled facts, because subtitle language need not
   equal audio language (subtitled mode: English audio may play Japanese
   subtitles with no Japanese dub): every ready course/syllabus main/dub
   audio track carries its own ready non-YouTube sibling source with static
   native-video proof (local/Drive byte authority, actual MP4 MIME/type,
   stored probe flag; a dub never borrows another track's source), and every
   ready subtitle validates its own language, same timeline, canonical local
   form (local_file, text/vtt, exact staged digest), and physical local
   WebVTT presence, readability, and digest. YouTube itself is never a native
   fallback.
3. New public contract for the host-owned job: `supports_deferred_captions()
   : bool`, `validate_deferred_caption_delivery($course, $revision)` (opt-in
   recheck), and `synchronize_published_captions($course, $revision,
   $lease_guard = null)`. The sync verifies the revision is still the current
   promoted immutable one before any provider byte moves, retries the
   unchanged staged revision as-is (saved saga IDs reused, never restaged or
   renamed), inserts NEW candidates directly public (`is_draft=false`,
   saving the visibility update), resumes EXISTING drafts by saved ID without
   reupload, activates only still-draft tracks, prepares removal intents
   without upload, then commits bindings and finalizes predecessors. It emits
   no publishing events and touches no Zoom/calendar state.
4. Transaction ownership is per method, not blanket: caller-owned
   stage/promote paths never open transactions. Only the standalone sync
   binding commit owns a short checked transaction
   (`commit_published_caption_bindings_locked`: BEGIN, re-lock the promoted
   row in projection-then-saga-then-binding order, reprove currency, commit,
   COMMIT, ROLLBACK on error or Throwable), with no provider call inside. A
   current-read followed by unlocked multi-row writes was judged inadequate
   fencing for this new method.
5. Lease guards fail closed: null skips (revision fencing still applies), a
   callable or `['valid' => bool]` is honored, anything opaque is rejected.
   The guard is proven before every provider mutation and every fenced
   predecessor delete. `finalize_staged_captions()` gains an optional third
   `$lease_guard` parameter: two-argument calls keep exact legacy cleanup
   semantics; three-argument calls fence deletes the same way.
6. Structured provider error data (provider, reason, quota_kind, retryable,
   retry_at, retry_at_source, auth_kind) travels end to end: adapter
   classification (`youtube_quota_exceeded` and kin) passes through
   aggregation untouched, legacy shapes are classified the same way, auth
   failures distinguish permanent (deleted/disabled account) from stale
   (reconnect then retry) credentials, and quota-limited saga candidates and
   predecessor deletes are preserved for the host's retry schedule.

## Consequences

- New unit surface: `tests/lms-projection-deferred-captions.test.php`
  (capability flag, gate pass/fail shapes, same-language proof, physical VTT
  proof, direct-public insert, draft resume, quota preservation, superseded
  and lease safety, removal preparation, locked-commit rollback cases),
  wired into `scripts/run-php-contracts.sh`. Existing staging, hotfix, and
  provider-quota suites are unchanged in behavior.
- No schema migration, no new runtime construction, no free-library.php
  change, no host contract change beyond the agreed read-only plus
  deferred-sync surface. Live provider verification and production promotion
  remain separate, explicitly authorized work.

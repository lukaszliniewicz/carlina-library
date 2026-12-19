# ADR-0095: Writer post-persistence follow-ups

**Status:** Accepted

**Date:** 2026-10-06

**Supersedes:** The propagation of optional writer follow-up exceptions left open
by ADR-0091/0094. Their transaction, activity absence and held-copy proofs remain.

## Decision

Keep each operation's existing authority and ordered effects. After known cover
commit, staged-source cleanup, attachment tombstone finalization and derivative
queue exceptions are deferred diagnostics. They cannot fabricate commit failure,
compensate a committed copy or skip later required catalogue work.

At the ordinary save's final boundary, subtitle scheduling, positive activity and
collage exceptions do not skip cache invalidation or independent follow-ups.
Required ineligible activity absence still returns its established finite error,
after cache/collage attempts. Cache-helper exceptions produce a finite
`item_cache_invalidation_failed` outcome with `cache_invalidation: unverified`;
an earlier required activity error takes precedence and receives that annotation.
This does not establish successful cache-option persistence by readback.

Committed deletion preserves cache → all descendant-first activity IDs → surviving
parent queues → generated-reference cleanup → media finalization. Each independent
optional callback is contained. Required activity and cache failures identify the
already committed deletion; no postcommit callback failure authorizes rollback.
Diagnostics contain fixed text, without provider messages or locators.

Legacy positive publication still clears its marker after any raw nonthrowing
result. A throwing builder skips that marker write. This repair adds no retry,
publication receipt, outbox, generic executor or broader deletion authority.
Shared media/collage inner batches and direct media callers retain separate
maintenance dispositions; writer containment does not prove their completion.

## Acceptance boundary

Focused faults must prove continued independent attempts, required-error
precedence, committed cover retention and held receipt release. Native synthetic
rows distinguish persisted mutation from follow-up failure. Local evidence,
aggregate acceptance, installed providers and deployment remain separate.

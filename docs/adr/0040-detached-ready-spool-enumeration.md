# ADR-0040: Consume a ready ordered spool through an atomic flat-directory cursor

- **Status:** Superseded by ADR-0196
- **Date:** 2026-08-26
- **Plan:** P3-04c.3d
- **Supplements:** ADR-0036, ADR-0037, ADR-0039

## Context

The portable cursor-v2 enumerator owns bounded recursive traversal, but it must
reject a directory with more than 16,384 immediate children. ADR-0037 through
ADR-0039 add a capability-gated producer which can place every direct child name
of one allowlisted directory into a private, bytewise-ordered WordPress spool.
The producer deliberately does not classify names, inspect catalogue ownership,
or advance a scan cursor. A separate PHP consumer must retain those authorities.

The persistence order creates one important constraint: a scan session must
exist before its spool can be created, because the spool is owned by that exact
session. The session's initial cursor therefore cannot contain a generated spool
reference. Treating the reference as mandatory at session creation would form a
cycle; inventing it in advance or placing it in a durable-job document would
weaken the ownership boundary.

A recursive scalable traversal would also need one producer lifecycle per
visited directory, durable coordination between those lifecycles, nested spool
references, recovery rules, and a terminal cleanup policy. That is a separate
orchestration problem rather than a safe extension of this consumer.

## Decision

### Keep cursor-v3 single-directory and require-only

P3-04c.3d adds a detached
`Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator`. It consumes one already
ready `linux_sqlite_find` version-1 spool for exactly one allowlisted directory.
It never opens directory streams, descends into child directories, creates or
advances a producer, releases or purges a spool, imports a catalogue item,
creates a binding, reads file bytes, registers a handler, or exposes a route.

Normal bootstrap and the release archive may require its declaration and the
shared local-mount spool-binding declaration. No runtime path constructs either
class in this checkpoint. The generic cursor-v2 path remains authoritative
unless trusted later composition explicitly chooses and prepares cursor-v3; no
fallback or downgrade is permitted after a version-3 session exists.

### Begin unbound and bind the exact ready spool atomically

The scan store accepts a third traversal contract without changing the exact
cursor-v1 or cursor-v2 grammar. A cursor-v3 document has these ordered keys:

```text
schema_version
ordering
directory_locator
spool_ref
spool_revision
manifest_fingerprint
expected_entry_count
expected_byte_count
after_ordinal
complete
```

`schema_version` is `3`; `ordering` is `bytewise-v1`; and
`directory_locator` is either the mount-root sentinel `null` or one valid
root-relative local-mount locator. The private locator remains only in protected
cursor state and trusted in-process memory. It must never enter a session
descriptor, result, job document, inventory, diagnostic, log, or public surface.

An initial cursor is unbound:

```text
spool_ref              = null
spool_revision         = null
manifest_fingerprint   = null
expected_entry_count   = null
expected_byte_count    = null
after_ordinal          = 0
complete               = false
```

The exact `directory_locator` is chosen before session creation and is immutable
for that session. The enumerator's pure `initial_cursor()` factory is the
authoritative constructor for this shape.

A bound cursor requires an exact `spool_v1_<uuid>` reference, a positive ready
spool revision, a lowercase SHA-256 manifest fingerprint, non-negative
JavaScript-safe expected entry and byte totals, and an ordinal in the closed
`0..expected_entry_count` interval. `complete` is true if and only if
`after_ordinal` equals the expected entry count. All spool fields and the
directory locator become immutable when first bound; only `after_ordinal` and
the derived completion flag advance.

Every enumerate command carries the exact expected scan revision, counts,
private cursor document, and cursor fingerprint plus the intended ready-spool
reference, revision, manifest, and totals. The cursor content and fingerprint
must be an exact canonical pair. They remain protected, trusted in-process
inputs and must not be returned, persisted outside the scan store, logged, or
placed in a durable-job document. On the first command the spool values
authenticate the spool to bind. On later commands they must equal the already
bound cursor. The consumer loads a page with the expected cursor ordinal and a
limit in `1..100`.

The first successful mixed-page transaction writes a bound next cursor together
with its observations and findings. A zero-entry ready spool performs one
zero-entry transaction whose changed cursor binds the spool and marks it
complete. The scan store already permits a zero-delta page only when the cursor
fingerprint changes. The consumer may also accept an inspected session at
exactly the immediately following revision as a provisional ambiguous-replay
candidate. It must reconstruct the same page from the caller's exact protected
preimage, prove the exact resulting revision, counts, cursor fingerprint, actor,
and active lifecycle, and still submit the command to the scan store. The scan
store's newest exact-entry-set proof remains the sole database commit-ambiguity
authority. Any other revision or postcondition is a finite conflict; the
consumer never fabricates a lost private cursor.

### Reuse one path-free directory association

A pure `Free_Library_Local_Mount_Spool_Binding` helper owns the exact existing
directory and identity fingerprint domains. It accepts the pinned source UUID,
configuration generation, mount alias, private locator, and an already resolved
allowlist directory descriptor. It returns only the two path-free fingerprints
or rejects the descriptor.

The producer retains its stronger deployment, read-only-source, public-root,
private-state, and executable readiness checks, then delegates only fingerprint
derivation to this helper. The consumer freshly resolves the same directory and
uses the helper before loading a page and again immediately before committing
it. Neither caller may duplicate or subtly reinterpret the cryptographic domain
strings.

### Keep classification in PHP

For each exact spool entry, the consumer derives the direct-child locator and
uses the cursor-v2 precedence and evidence rules:

```text
invalid_utf8 -> component_too_long -> locator_too_long -> unsafe_locator
             -> vanished -> symlink -> not_regular_file -> unreadable
```

A child directory is a `not_regular_file` finding; cursor-v3 never descends.
A regular file must pass fresh `lstat`, allowlist `resolve_file()`, parent/root
containment, and exact identity reproof before it becomes a stat-only
observation. Its evidence remains `application/octet-stream`, size, UTC mtime,
and a canonical stat fingerprint; no content is opened or hashed.

Every entry name and locator stays within the current stack frame. Findings use
the existing non-reversible source/generation/locator evidence domains, so raw
invalid UTF-8 and overlong values never reach WordPress persistence. Immediately
before the one mixed-page write, the consumer re-resolves the directory, proves
the spool's path-free association again, and reproves every classified node.
Any source, session, directory, spool, or node drift fails closed.

### Validate the complete ready-spool association

The consumer accepts only an exact successful `load_page()` envelope whose
header is `ready`, belongs to `linux_sqlite_find` contract version 1, matches the
requested/cursor reference, revision, manifest, and totals, has matching fresh
directory fingerprints, and contains one consecutive page beginning after the
requested ordinal. Every entry fingerprint is recomputed from the spool UUID
and raw name. Page byte totals, ordinals, and completion must agree with the
header and cursor bounds.

The next scan cursor advances by exactly the loaded entry count. The consumer
then calls only `apply_ready_spool_discovery_page()` with the caller's exact
expected revision, cursor fingerprint, counts, mixed page, and a nested exact
ready-spool authority containing the requested tuple, totals, fresh directory
fingerprints, and producer kind/version. This is a separate operation from the
generic cursor-v1/v2 page command; their existing bytes and behavior remain
unchanged.

The ready-spool page operation first attempts the existing exact immediately
preceding-page replay proof. An exact replay may return the committed scan
descriptor even if the spool was subsequently purged. An ordinary mutation
locks and proves the scan session, current source generation, and exact ready
spool in one transaction before it writes observations, findings, memberships,
or the cursor. The operation must prove that the spool belongs to this session,
is still `ready`, and matches every submitted reference, revision, manifest,
total, directory fingerprint, identity fingerprint, producer kind, and producer
contract version. Its returned descriptor must be the exact one-revision/count/
cursor postcondition. The enumerator returns only the existing redacted
scan-store envelope; it never returns a spool header, cursor, locator, name,
path, observation, or finding.

### Pin a ready spool until the scan session terminates

`terminalize()` and ready-spool page application use a consistent lock order
which locks the owning scan session before its spool. A `prepared` or `active`
cursor-v3 session pins an owned ready spool when its cursor is still unbound or
when it is bound to that exact spool. The pin remains after the cursor's
`complete` flag becomes true: only the separate successful
`complete_session()` transition releases it. A cursor bound to another spool
does not pin this one. Cursor-v1/v2 sessions, building/ingesting spools, and the
existing bounded cleanup rules after non-ready drift retain their established
behavior.

This makes the two race outcomes finite. If terminalization wins, the later
page transaction observes a non-ready spool and writes nothing. If page
application wins, terminalization observes the active cursor-v3 pin and writes
nothing. There is no interval in which an accepted page can bind or advance a
spool that has already begun purge.

Successful final-page consumption only sets the cursor's `complete` flag. A
trusted caller separately invokes the existing `complete_session()` command.
Producer private-state release and WordPress spool terminalization/cleanup are
also separate explicit actions. Scan success never depends on cleanup success,
and the enumerator owns no deletion authority. A ready spool may be
terminalized only after the owning cursor-v3 scan session has completed (or
when the active cursor is bound to a different spool).

## Consequences

Large flat directories can use a bounded, replayable PHP classification path
without trusting a shell process with catalogue semantics or exposing source
names. The initial unbound cursor resolves the real session/spool creation-order
cycle while the first database page binds the exact ready spool atomically.

The cost is deliberate scope: this checkpoint does not make arbitrarily large
recursive trees scalable. Such trees continue to use cursor-v2 within its
finite directory bound, or require a later reviewed multi-spool orchestration
contract. WebDAV/Nextcloud listing likewise remains a separate connector path;
it must not impersonate the Linux producer or inherit local-filesystem identity
semantics.

The stronger atomic authority also makes store composition more explicit: a
generic mixed page cannot claim ready-spool protection, and spool lifecycle
cannot ignore the owning cursor-v3 session. This is intentional coupling at the
database transaction boundary, not runtime construction or a new transport.

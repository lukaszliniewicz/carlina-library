# ADR-0034: Detached source-scan session and valid-observation store

- **Status:** Accepted
- **Date:** 2026-08-25
- **Plan:** P3-04b
- **Supplements:** ADR-0033

## Context

ADR-0033 created protected schema-v3 storage for source-scan sessions and exact
scan-to-observation membership. It deliberately added no writer. P3-04b must now
make that persistence executable without also introducing filesystem
enumeration, job execution, import, catalogue ownership, deletion, or a
transport.

The store must checkpoint a page atomically across three owners:

1. one exact source generation;
2. current source-object observations;
3. one private scan session, its cursor, counts, and membership.

A page cannot survive partially. Replaying an ambiguous commit must not count
the same observations twice, and a completed scan must become stale rather than
silently refreshing if any represented observation later changes.

Schema v3 also exposes a deliberate limit. `source_scan_entries` requires a
non-null `source_object_id`. A rejected or unrepresentable external entry cannot
become a source object, so v3 cannot durably represent the per-entry findings
promised by P3-04c. Aggregate `finding_count` is not an adequate replacement for
reviewable finite finding evidence.

## Decision

### Add one inert transport-free store

Add `Free_Library_Source_Scan_Store` as a require-only, dependency-injected
internal service. Normal bootstrap may load its declaration but must not
construct it. Its first contract owns only:

- `create_session()`;
- redacted `inspect_session()`;
- private `load_cursor()` for a future in-process enumerator;
- atomic `apply_page()` for valid observations;
- explicit `complete_session()`;
- read-only `review_status()`.

The class receives its database port, site table prefix, schema verifier, UUID
factory, and UTC clock explicitly. It reads no option, current principal,
connector configuration, filesystem, provider, policy, catalogue item, binding,
blob, or job document. It registers no route, hook, Cron event, CLI command, job
handler, or browser/MCP surface.

Every request and result has exact keys and schema version 1. Mutation requires
an explicit positive WordPress actor. Results are finite and path-free. Redacted
session descriptors may contain only the opaque scan reference, source UUID,
generation, traversal contract/policy fingerprint, lifecycle, revision, cursor
fingerprint, counts, actors, and server timestamps. They never contain cursor
state, a locator, display name, metadata, configuration reference, source label,
or exception.

`load_cursor()` is the sole intentional private projection of decoded traversal
state. It requires an exact scan reference, revision, and cursor fingerprint and
may be consumed only by trusted in-process scan composition. It must never be
called from REST, MCP, UI, a generic diagnostic, or serialized into a durable-job
payload, checkpoint, or result.

### Use one canonical bounded cursor grammar

Cursor state is canonical JSON with these exact fields:

```json
{
  "schema_version": 1,
  "ordering": "bytewise-v1",
  "frames": [
    {
      "directory": null,
      "after_name_b64url": null
    }
  ]
}
```

Rules:

- the initial cursor is exactly one root frame with both nullable values null;
- zero frames is the sole completed-traversal marker;
- otherwise there are 1–64 frames;
- a non-root `directory` is an ADR-0031 valid UTF-8 root-relative locator of at
  most 4,096 bytes, with 255-byte components;
- `after_name_b64url` is null or the canonical unpadded base64url encoding of
  1–255 exact entry-name bytes, including bytes that are not valid UTF-8;
- absolute paths, mount aliases, credentials, timestamps, provider responses,
  metadata, and arbitrary fields are forbidden;
- canonical encoded state is at most 65,536 bytes and is stored only with its
  exact lowercase SHA-256 fingerprint;
- decode, validate, and re-encode must reproduce byte-identical canonical JSON.

This grammar describes private traversal position, not public source identity.
P3-04c remains responsible for deterministic enumeration semantics.

### Bind sessions to exact current sources

Creation accepts a purpose-specific opaque scan reference with exact grammar
`^scan_v1_[A-Za-z0-9_-]{8,183}$`, source UUID, positive current configuration
generation, traversal-contract version 1, traversal policy fingerprint, exact
initial cursor, and actor. The prefix and restricted alphabet keep locators,
URLs, labels, and arbitrary user text out of the redacted descriptor while
remaining within the 191-byte storage bound. Creation makes a `prepared`
revision-1 session with zero counts through a source-bound `INSERT … SELECT`
that proves the same enabled source UUID and generation at the write.

An identical scan-reference retry is accepted only after every immutable field,
initial cursor fingerprint, zero count, actor, and timestamp-owned row shape is
reproved. Conflicting reuse fails closed. An arbitrary insert failure is never
idempotent success.

The finite lifecycle is:

```text
prepared -> active -> completed
```

The first accepted page moves `prepared` to `active`; later pages retain
`active`. `completed` is terminal. Schema v3 has no failed or cancelled scan
state, so this store does not invent one. Generation drift, a malformed row,
conflict, or database uncertainty preserves the last verified checkpoint.

### Accept only valid observations in P3-04b

Each page contains 0–100 exact valid source-locator observations. P3-04b accepts
only `source_locator` identity, an ADR-0031-valid locator, server-recomputable
locator and source-scoped identity fingerprints, finite metadata, and a
server-recomputable evidence fingerprint. The display name is derived from the
last locator component and is at most 255 bytes. Availability is `available`;
checksum algorithm and fingerprint are either both null or the exact accepted
pair. Caller timestamps and observation revisions are forbidden.

The evidence fingerprint is canonical over every durable observation fact,
including source UUID/generation, identity and locator values/fingerprints,
availability, derived display name, media type, size, modification time, ETag,
and checksum pair. It excludes server observation timestamps.

P3-04b has no finding writer. Therefore its page counts are derived, not caller
selected: examined and observed deltas both equal the number of valid entries,
and finding delta is zero. An empty page may checkpoint only a changed cursor or
the completed-traversal marker. This prevents the v3 aggregate counter from
claiming findings that have no durable evidence.

### Commit one page as one database unit

After complete in-memory validation and exact schema-v3 proof, `apply_page()`:

1. rejects nested or uncertain transaction state before `START TRANSACTION`;
2. locks the exact scan session by fingerprint and verifies lifecycle, revision,
   cursor fingerprint, expected counts, source UUID, and generation;
3. locks and reproves the enabled current source UUID/generation;
4. for each unique source identity, locks the current source object, inserts a
   generated UUID when absent, retains its observation revision when evidence is
   unchanged, or updates the complete observation and increments the revision
   exactly once when evidence or source generation changed;
5. inserts immutable session membership for the exact object observation
   revision and evidence; exact ambiguous-commit replay is proved before any
   write, while a repeated identity in a later page is an explicit zero-write
   conflict rather than a second observation count;
6. compare-and-sets the session to the next canonical cursor, exact derived
   counts, lifecycle, revision plus one, actor, and server time;
7. commits, then rereads the session, every page membership, and represented
   object evidence.

Any validation, query, membership, CAS, or pre-commit readback failure rolls the
whole page back. No source object, membership, counter, lifecycle, or cursor may
survive alone. Commit ambiguity is accepted only when the complete expected
postcondition can be independently proved; otherwise the result is unavailable.
Replaying the exact expected revision may return the already-proven result, but
altered page intent conflicts and may never increment counts again.

Counters are non-negative, monotonic, bounded by JavaScript's exact integer
ceiling, and always satisfy observed/finding less than or equal to examined.

### Complete and review explicitly

Completion is a separate exact CAS. It requires an `active` session at the
expected revision and cursor fingerprint, the zero-frame completed cursor, the
same enabled source generation, and a positive actor. It changes only lifecycle,
revision, completion/update actor, and server timestamps. A prepared empty scan
must first accept an explicit zero-entry page with the completed cursor, so no
implicit state transition is hidden in completion.

`review_status()` is read-only. `current` requires one exact completed session,
the same current source generation, and every membership joined to an existing
source object at the stored observation revision with a recomputed matching
evidence fingerprint. Missing, malformed, drifted, or future finding rows are
stale or invalid; the store never refreshes them and never grants import,
catalogue, binding, delivery, or deletion authority.

### Correct the finding shape before P3-04c

P3-04c may not claim durable per-entry findings on schema v3. Before enumeration
lands, a superseding schema decision must provide a non-reversible
`entry_fingerprint`, allow a finding without a source object, and enforce an
exact observation-or-finding row shape. The likely schema-v4 direction is:

- nullable `source_object_id`;
- `entry_fingerprint CHAR(64) NOT NULL`;
- unique `(scan_id, entry_fingerprint)`;
- exactly one valid observation target or finite finding reason.

The later ADR/migration must decide the exact columns, predecessor upgrade,
review retention, and redaction contract. P3-04b does not pre-empt that decision
or persist a reversible invalid filename.

## Verification requirements

- malformed requests and cursor/evidence fingerprints fail before mutation;
- schema readiness, actor/time/UUID failures, nested transaction state, and
  database uncertainty fail closed;
- exact create/retry/conflicting reuse, opaque-reference grammar, and
  source-generation insert guards;
- cursor bounds, canonical base64url, zero-frame completion, and private-only
  cursor loading;
- source-object insert, unchanged evidence, meaningful revision increment,
  empty-string/null normalization rejection, same-page duplicate rejection,
  and zero-write cross-page membership collision;
- rollback at every object, membership, session-CAS, and commit boundary;
- exact ambiguous-commit/replay proof without double-counting;
- concurrent page loser, stale generation, lifecycle/revision/cursor/count
  conflicts, and completed immutability;
- current/stale/invalid review from every joined source/object/membership drift;
- real MySQL and MariaDB atomic 100-entry page, rollback, duplicate race, and
  generation-drift rehearsal before the store is considered integrated;
- bootstrap/package/inventory proof of require-only declaration, zero
  construction, zero transport/handler registration, and no legacy caller
  migration.

## Consequences

P3-04b gains a crash-resumable, generation-bound observation checkpoint without
adding filesystem traversal or import authority. Its deliberately narrow
valid-observation contract keeps schema v3 honest. P3-04c is now explicitly
blocked on a small schema extension for durable findings rather than being
allowed to hide unsafe names in logs, counters, or fake source objects.

## Amendment (21 December 2026, ADR-0175 step 1)

Discovery pages (`apply_discovery_page`) write membership only for new, changed
and returning objects, and for findings. An unchanged sighting is recorded by
the object's `last_observed_at` and writes no membership row, so `review_status`
becomes stale only through recorded members. Later changes to objects seen
unchanged are found by reconciliation, which compares current observations with
links and proposals (ADR-0175). `apply_page` (observation pages) keeps one entry
per observation.

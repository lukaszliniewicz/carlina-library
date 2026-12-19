# ADR-0036: Enumerate allowlisted local mounts through bounded private pages

- **Status:** Accepted
- **Date:** 2026-08-25
- **Plan:** P3-04c.2
- **Supplements:** ADR-0031, ADR-0033, ADR-0034, ADR-0035

## Context

The source boundary can now persist a private scan cursor, valid observations,
and exact non-reversible finding rows. It still has no component which walks an
allowlisted mount or commits a mixed observation/finding page. The first
enumerator must remain detached from production registration and must not turn
filesystem traversal into import, catalogue ownership, delivery, deletion, or
worker authority.

Portable PHP directory APIs also impose an explicit limit. A resumable
bytewise cursor can re-read and sort a directory, but it cannot simultaneously
guarantee strict work bounds and support an arbitrarily large flat directory
without a durable sorted spool. This checkpoint must report that limit rather
than claim an unbounded scan or silently omit entries.

ADR-0034's first replay proof has a related narrow gap: after an ambiguous
commit it proves that every submitted observation exists in the session, but
does not prove that those observations are exactly the immediately preceding
page. An altered retry with the same count and cursor could otherwise cite an
older membership. P3-04c.2 must close that proof before adding findings.

## Decision

### Land two reviewable checkpoints under one boundary

P3-04c.2 is implemented without another schema change:

1. **P3-04c.2a** extends `Free_Library_Source_Scan_Store` with a protected
   mixed discovery-page command, exact finding persistence/review, and a
   corrected immediately-preceding-page replay proof. It still performs no
   filesystem access.
2. **P3-04c.2b** adds one require-only, dependency-injected local-mount
   enumerator and the directory-resolution primitive it needs. Normal bootstrap
   may load declarations but must not construct them or register a handler,
   route, hook, Cron event, CLI command, or browser/MCP surface.

`Free_Library_Local_Mount_Source::discover()` remains its inert sentinel and
continues to advertise only `stat` and `read`. A later composition checkpoint
may adapt the detached enumerator to the source and durable-job contracts; it
must not be hidden inside this slice.

### Persist one exact mixed discovery page

Add a separate `apply_discovery_page()` command rather than changing the
valid-observation-only meaning of `apply_page()`. Its exact schema-v1 request is:

```text
schema_version
scan_ref
expected_revision
expected_cursor_fingerprint
expected_counts
next_cursor
observations
findings
actor
```

Observations retain ADR-0034's exact shape. Findings contain only these exact
fields:

```text
entry_fingerprint
evidence_fingerprint
reason_code
```

There are zero to 100 combined observations and findings. The store derives
the three deltas: examined is the combined count, observed is the observation
count, and finding is the finding count. Durable counts always satisfy the
strong invariant:

```text
examined_count = observed_count + finding_count
```

An empty page is valid only when it advances the canonical private cursor,
including directory descent, directory pop, or the zero-frame completed
marker. The store accepts only ADR-0035's finite finding reasons and validates
the exact finding evidence fingerprint:

```text
sha256(
  "free-library/source-scan-finding-evidence/v1\0"
  + entry_fingerprint
  + "\0"
  + reason_code
)
```

The entry fingerprint remains opaque to the store because its root-relative
byte input is intentionally absent. It must nevertheless be exact lowercase
SHA-256 and unique within the page and session. Every finding row is immutable
and has `entry_state=finding`, both object fields null, the exact evidence and
reason, and the server-owned creation time. Every mixed row fails closed.

Source-object updates, observation memberships, finding memberships, derived
counts, next cursor, actor, revision, lifecycle, and server time commit in the
same existing transaction. The postcondition rereads the exact session and
every page entry. A failure before commit rolls the entire page back; commit
ambiguity is accepted only after the complete postcondition is independently
proved.

### Bind replay to the immediately preceding page

For a replay candidate, validate every submitted observation/finding as before,
then select the newest exact combined entry count for that scan in descending
internal-ID order. The selected immutable membership IDs and fingerprints must
be exactly the submitted page set. Older entries, a substituted entry, a
different evidence/reason, a different actor/cursor, or a changed count cannot
prove replay. A cursor-only page has an empty immediately-preceding entry set
and remains bound by exact revision, cursor, counts, and actor.

This proof relies only on monotonic entry IDs within one table and filters by
the locked scan session. Interleaved entries belonging to other scans do not
affect it. No page payload, raw path, or new durable column is required.

Completed review accepts both exact row forms. Observation evidence drift or a
current source-generation change makes the scan stale. A malformed observation
or finding row is invalid. Findings are immutable evidence of an encounter and
do not themselves become stale, source objects, imports, deletion evidence, or
public records.

### Traverse one deterministic private page

Add `Free_Library_Local_Mount_Scan_Enumerator`. Its constructor receives one
exact lowercase source UUID, positive configuration generation, deployment
mount alias, allowlist, scan store, and optional native-call seams. It reads no
registry option or current principal and performs no I/O during construction.

Its exact request contains:

```text
schema_version
scan_ref
expected_revision
expected_cursor_fingerprint
actor
limit
```

The limit is 1–100. The enumerator inspects the redacted session, requires its
source UUID, generation, traversal-contract version, and traversal-policy
fingerprint to match the injected implementation, then loads the private cursor
through `load_cursor()`. It returns only the scan store's path-free finite
result. Observations, findings, cursor state, aliases, and filesystem paths are
never returned.

The store preserves ADR-0034's traversal-contract/cursor schema v1 byte-exactly,
including its 255-byte decoded `after_name_b64url` bound. The local enumerator
uses traversal contract 2 and requires cursor schema 2. Schema 2 has the same
exact field, frame, canonical-JSON, 64-frame, and 65,536-byte payload rules but
permits one decoded `after_name_b64url` value of 1–4,096 bytes. Create, load,
page, replay, and completion bind the cursor schema to the session traversal
contract and reject cross-version cursors. This is a compatibility extension,
not an in-place reinterpretation of an existing session.

Traversal uses that schema-v2 cursor as depth-first bytewise lexicographic
state:

- the final frame is the active directory;
- names other than `.` and `..` are compared as exact PHP byte strings with
  `SORT_STRING`, without locale or Unicode normalization;
- a parent frame advances its `after_name_b64url` before a child directory
  frame is pushed;
- an exhausted directory is popped;
- zero frames means traversal is complete;
- directories affect only cursor state, never scan counts;
- a cursor-only page must contain an actual frame change.

The exact traversal policy document and its canonical fingerprint bind
ordering, the 100-entry page maximum, the 64-frame cursor maximum, the directory
entry/pass limits, no symlink following, regular-file-only observations, and
the finite finding contract. A session created for another policy is a
zero-write conflict.

### Make resource bounds explicit

One directory pass reads at most 16,384 non-dot entry names and one enumerator
call visits at most 32 directories. Exceeding the first bound returns the
path-free `directory_limit` outcome; a native entry name longer than the
schema-v2 4,096-byte ordering-token bound returns `entry_name_limit`; reaching
the visit bound checkpoints a changed cursor-only page when possible. Requiring
a 65th cursor frame returns the path-free `traversal_depth_limit` outcome.
Directory/name/depth-limit failures make no scan-store write and do not advance
the cursor.

This is a supported bounded first implementation, not the Phase 3 large-flat-
directory exit gate. P3-04c.3 must choose and verify a scalable traversal path,
such as a private durable sorted-name spool or a constrained native helper,
before Phase 3 claims arbitrary large-directory support.

### Keep filesystem evidence contained

Extend `Free_Library_Local_Mount_Allowlist` with a trusted in-process
`resolve_directory()` primitive. It accepts the deployment alias plus null for
the root or one valid root-relative directory locator. It repeats ADR-0031's
fresh root probe, component-by-component `lstat()`, symlink rejection,
component-boundary `realpath()` containment, directory/readability proof, and
root and directory identity reread. It may return canonical paths and stat
identity only to the detached enumerator; no transport may expose the result.

The enumerator lists only a successfully resolved directory, clears filesystem
caches before probes, and re-resolves the same directory after listing. Root or
active-directory identity drift conflicts the entire in-memory page without a
database write. A valid regular file is re-resolved through the existing
`resolve_file()` boundary before its size, UTC mtime, and canonical stat
fingerprint become an `application/octet-stream` observation. It never opens
file bytes, hashes content, sniffs MIME, reads archives, or performs duplicate
analysis.

Finding entry identity is exactly:

```text
sha256(
  "free-library/source-scan-finding-entry/v1\0"
  + source_uuid
  + "\0"
  + decimal_configuration_generation
  + "\0"
  + decimal_root_relative_byte_length
  + "\0"
  + exact_root_relative_bytes
)
```

The raw byte sequence exists only in request memory and the already accepted
private traversal cursor. It is never sent to the scan store, result, log,
diagnostic, durable job, inventory, browser, or MCP surface.

Classification has deterministic precedence:

```text
invalid_utf8
component_too_long
locator_too_long
unsafe_locator
vanished
symlink
not_regular_file
unreadable
```

`.` and `..` are traversal markers and produce no finding. An invalid directory
name is one finding and is not descended. A child that vanishes may become a
`vanished` finding only after the parent identity is reproved. Root, parent, or
leaf identity conflict fails the whole page instead of becoming a finding.

This retains ADR-0031's explicit residual assumption: the selected mount is
administrator-controlled and mounted read-only. Portable `opendir()`/`readdir()`
cannot provide descriptor-relative `openat2()` containment against a hostile
concurrent filesystem writer.

## Verification requirements

- exact mixed-page validation, derived counts, empty cursor-only progress, and
  observation-only `apply_page()` compatibility;
- exact finding insert/readback/replay/review and rejection of every mixed row;
- same-page and cross-page identity collision, altered older-entry replay, and
  newest-entry-set replay proof;
- rollback at observation, finding, session CAS, commit, and postcondition
  boundaries, plus MySQL and MariaDB mixed-page rehearsal;
- root file, nested file, empty directory, bytewise order, cursor descent/pop,
  completion, crash/retry, page/directory/visit/depth bounds;
- byte-exact cursor-v1 compatibility, v2 session/cursor binding, 256–4,096-byte
  overlong-component advancement, and zero-write names beyond the v2 bound;
- invalid UTF-8, overlong component/locator, unsafe name, symlink, non-regular,
  unreadable, and vanished findings with no reversible path-bearing output;
- root/intermediate/active-directory/leaf replacement and post-list identity
  drift produce no page write;
- no file open/content read, MIME/hash/archive/duplicate analysis, source
  registration, job execution, route/hook/Cron/CLI, import, binding, catalogue,
  deletion, legacy-storage, or public projection;
- bootstrap/package/runtime inventory proves declaration-only loading and zero
  construction.

## Consequences

P3-04c.2 can produce a deterministic, crash-resumable, reviewable local-mount
inventory without retaining rejected names as source objects or exposing paths.
It deliberately refuses directories outside its portable bounded envelope.
P3-04c.3 remains the scalability gate; P3-04d owns media/hash/metadata and
duplicate evidence, P3-05 owns reviewed import, P3-06 owns missing/deletion
policy, and P3-07 owns durable worker execution and production composition.

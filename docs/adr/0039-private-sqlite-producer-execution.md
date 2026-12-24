# ADR-0039: Execute the Linux spool producer through local private state

- **Status:** Superseded by ADR-0196
- **Date:** 2026-08-26
- **Plan:** P3-04c.3c.2
- **Supplements:** ADR-0038

## Context

ADR-0038 accepts the detached `linux_sqlite_find` mechanism and its public
producer protocol. The passive protocol and the WordPress spool store's
read-only manifest preparation now exist, but the concrete implementation still
needs an exact class boundary, private crash model, deployment-configuration
boundary, process contract, and replay behavior.

PHP can observe and reject executable, directory, mount, and permission drift,
but it cannot provide the descriptor-relative `openat2()`/`fexecve()` boundary
needed to eliminate every path replacement race. SQLite rollback-journal
durability also assumes a correctly behaved local filesystem. The supported
implementation must therefore be capability-gated and fail closed without
claiming a hostile-tenant security boundary or a snapshot-consistent scan.

## Decision

### Keep deployment configuration inert and constructor-only

The implementation receives one immutable deployment configuration at explicit
construction. It contains the pinned source UUID/configuration generation/mount
alias, public roots, GNU `find` attestation, service identity, and finite
ceilings. The separately constructed private-state dependency owns the private
root and its ceilings. Neither is a WordPress option, source configuration,
setup preset, environment reader, REST field, or browser value.
P3-04c.3c.2 adds no runtime constructor; the later container/worker composition
boundary owns how trusted deployment values are derived and injected.

Construction validates only bounded lexical shapes and injected dependency
interfaces. It performs no filesystem, process, database, source, option, or
mount I/O, and `descriptor()` remains pure.

The configured private root is itself the pre-existing owner-only spool
namespace. It must be canonical, local, outside the source and public roots,
owned by the service identity, and mode `0700`. The producer may create only
UUID-addressed mode-`0700` children and their exact private files beneath that
root. It must not create or repair the configured root or a deployment-owned
intermediate directory.

### Separate private state, process supervision, and orchestration

The implementation has three concrete declarations:

1. `Free_Library_Private_Sqlite_Spool_State` owns private-root reproof,
   per-spool locking, SQLite schema and transactions, bytewise name pages,
   exact private-state compare-and-swap/readback, and release tombstones. It
   knows no WordPress store, source resolver, process, route, or policy.
2. `Free_Library_Gnu_Find_Listing_Runner` owns one direct argument-array
   `proc_open()` call, concurrent bounded stdout/stderr draining, NUL framing,
   monotonic timeout, termination, reaping, and finite non-text outcomes. It
   never accepts an administrator-selected command or exposes stream text.
3. `Free_Library_Linux_Sqlite_Find_Producer` implements the passive producer
   interface. It owns protocol validation, allowlist and deployment reproof,
   exact stage transitions, WordPress spool-store calls, ambiguity replay, and
   final redaction through the pure producer contract.

Normal bootstrap may require these declarations only. It must not construct,
probe, register, advertise, resume, release, or execute them.

### Use an exact local SQLite scratch boundary

Each spool has this private layout:

```text
<private-root>/<spool-uuid>/        0700
<private-root>/<spool-uuid>/lock    0600 regular file
<private-root>/<spool-uuid>/state.sqlite 0600 regular file
<private-root>/<spool-uuid>/tombstone    0600 regular file after release begins
```

Every generated component is freshly checked for containment, ownership, mode,
regular-file type where applicable, and absence of symlinks. The private state
must be on a proved supported local filesystem. WebDAV, NFS, CIFS/SMB, SSHFS,
9p, FUSE-backed remote storage, or an unknown mount type is unavailable rather
than an optimistic SQLite target. The source may be a separately mounted
read-only filesystem; only the scratch state is local-only.

The database uses rollback journaling, `synchronous=EXTRA`, foreign keys,
zero busy timeout, a fixed application id and user version, and a configured
`max_page_count`. This `EXTRA` rule supersedes ADR-0038's `FULL` detail because
it additionally asks SQLite to sync the containing directory after journal
deletion. The implementation queries and bounds the actual page size; it does
not claim a fixed page size or that `max_page_count` reserves filesystem space
or bounds every temporary file. Supported PDO SQLite builds reset
`max_page_count` when the database is reopened, so every operational connection
reapplies and verifies that execution ceiling only after exact file ownership,
application id, user version, and schema proof. The ceiling is not persisted as
readiness or used to repair an existing database.

Raw non-NUL names are bound and read only as `PDO::PARAM_LOB` values in a
`WITHOUT ROWID` BLOB-primary-key table. Pages use an explicitly BLOB-bound
`WHERE name > ? ORDER BY name LIMIT 100` keyset. Acceptance tests prove
byte-identical round trips and PHP `strcmp()` order for prefixes, invalid UTF-8,
and bytes above `0x7f`. Raw names and raw private cursors never enter canonical
JSON, logs, diagnostics, WordPress persistence, or public results. Private
fingerprints contain only cursor byte lengths and SHA-256 digests.

Listing completion performs the sole whole-listing count, byte-total, storage-
class, length, and filename-integrity proof, streaming rows without retaining
the listing in PHP memory. Later inspect, resume, page, and checkpoint paths do
not repeat a full or prefix scan: they validate at most one 100-name keyset page,
one exact cursor key, or one indexed successor. A checkpoint must equal the last
key of the exact page after its stored cursor and advance the ordinal by that
page's count; terminal proof combines the persisted total with absence of an
indexed successor.

### Make every private transition exact and replayable

The eight ADR-0038 stages remain:

```text
created -> listing -> listed -> sequencing -> manifest_declared
        -> ingesting -> ready -> released
```

The private state binds the immutable scan reference, spool UUID, source UUID
and generation, directory and identity fingerprints, actor id, quotas,
timestamps, rolling sequence, store revision/fingerprint, and private
sequence/ingestion cursors. The exact private SQLite user-version-2 payload
retains both the final listing sequence and the independently advancing current
ingestion sequence. The latter makes an old append command reconstructible
after the WordPress store committed but the private checkpoint response was
lost; it advances atomically only with the corresponding private cursor,
ordinal, and spool revision. Every durable private mutation increments one
private revision, recomputes the redacted fingerprint, and requires exact
readback. The actor id is immutable for the entire producer operation; a future
principal handoff requires a separate reviewed command. Creation rejects an
entry quota above the active deployment ceiling, and every reopen fails closed
if the persisted quota or count exceeds the current ceiling; lowering the
deployment limit cannot silently grandfather a larger in-progress operation.

The state boundary exposes one explicit `inspect_for_producer()` method for
trusted in-process composition. It requires the exact current private CAS and
actor, or the exact immediately preceding revision/fingerprint retained by the
current state solely to recover a committed private CAS whose response was
lost. It may then return the already-validated immutable identity, rolling
fingerprints, and raw private cursors. It is not a transport or public progress
surface; failure and conflict remain redacted, and ordinary `inspect()` and
mutation results retain the exact public progress shape. A state recovered from
an all-null command or predecessor tuple must be returned to the caller before
it can authorize another canonical declaration, append, or ready transition.
This caller-published-CAS rule prevents a second lost response from leaving the
last caller-known tuple two revisions behind. Exact version-1 local scratch is
rejected rather than migrated because no producer/runtime composition existed
when version 2 was introduced.

An initial all-null command is idempotent. The ephemeral directory locator is
supplied again on every advance (`null` is the mount-root sentinel); it is never
persisted or projected, and the producer recomputes the persisted path-free
fingerprints on every resume. If the WordPress spool or matching
private state already exists after a lost response, the producer returns the
current redacted progress. It does not require a resume tuple that the caller
could not yet possess. A stale populated resume tuple returns `conflict` plus
the current redacted spool/progress when those projections are safely
available. `step_limit` never weakens this boundary: every successful private
sequence or ingestion checkpoint returns immediately, and every transition
that would precede a canonical mutation is separately published first.

A runner failure exact-CAS clears and rereads the partial private name set
before returning its finite failure. The caller's published reset tuple then
restarts the one process; partial process output is never completeness
evidence. Sequencing first uses
the zero-write manifest seed, checkpoints bytewise keyset pages, and relies on
the store's exact manifest-declaration replay if its private checkpoint was
lost. Ingestion checkpoints a page only after exact store append or authenticated
append replay. `ready` follows exact store `mark_ready()` success or replay.

Release requires the exact private precondition, matching immutable actor and
spool association, and a current WordPress spool header in `ready` or `purged`.
The private boundary exposes a trusted, non-transport release receipt containing
the exact source/generation, directory, quotas, totals, manifest, sequence,
ready-store revision, actor, and timestamps without names or cursors. The
producer validates that receipt against the canonical ready or purged header
both before and after private release. The state service writes and fsyncs an
exact redacted `prepared` tombstone, removes the SQLite state, fsyncs the UUID
directory where supported, and advances the tombstone to `released` through
exact readback. Retry completes a canonically associated prepared release; an
exact associated released tombstone returns released replay. The UUID directory
and lock may remain, preventing silent recreation, and release never deletes
the WordPress spool.

### Supervise one fixed GNU process without snapshot claims

The runner executes exactly:

```text
<pinned-find> -P . -mindepth 1 -maxdepth 1 -printf %f\0
```

The freshly resolved directory is the working directory. `LC_ALL=C` and
`LANG=C` are fixed; standard input is closed; stdout and stderr are drained
concurrently and nonblocking; wall time and both byte streams are independently
bounded. A live child is suspended and resumed around each trusted bounded
100-name consumer handoff so a finite local SQLite append cannot leave the
child filling either pipe while supervision is paused; the monotonic deadline
is checked immediately before and after every handoff, including the final
partial batch after the child has been reaped. The consumer is fixed by
the later producer composition to its reviewed busy-timeout-zero private-state
append and is not an administrator or extension callback. PHP cannot pre-empt
arbitrary in-process code, so this is not a general callback sandbox. No shell,
pipeline, `PATH` lookup, `-ignore_readdir_race`, or `-type f` is allowed.
Omitting `-type f` is intentional: the separate PHP cursor-v3 consumer must
classify every direct child without treating this producer as observation or
import authority.

Any non-zero or uncertain exit, signal, timeout, malformed frame, quota breach,
or pre/post executable or directory drift discards the whole listing. Timeout
sends termination, waits through a bounded monotonic grace period, then sends
signal 9 if needed, closes pipes, and reaps. The fixed invocation is not
expected to create descendants, but PHP cannot promise general process-group
termination.

Before every WordPress spool mutation, the producer freshly re-resolves the
allowlisted directory and re-proves its stored directory identity. Before and
after the process it also re-proves the absolute GNU executable's components,
regular-file identity, owner, mode, non-writability, and expected SHA-256.
Observed drift fails closed. These checks reduce accidental and same-service
replacement risk; they are not a race-free hostile-tenant boundary. Stronger
guarantees require a later reviewed native helper.

### Land the implementation in bounded checkpoints

P3-04c.3c.2 is divided into:

- **c.2a:** private SQLite state, exact BLOB ordering/paging, CAS, lock, and
  tombstone behavior, with no process or WordPress-store composition;
- **c.2b:** the fixed supervised GNU listing runner, with no executable
  attestation, producer, or WordPress-store composition; and
- **c.2c:** detached producer orchestration and exact spool-store integration.

All three c.2 checkpoints are complete locally. Bootstrap and the release
archive require the concrete producer declaration, but no production path
constructs or calls it. P3-04c.3c.3 completes the independent audit and
disposable read-only-source/private-volume evidence boundary: it installs the
packaged plugin, explicitly applies and verifies schema v5 on pinned MySQL and
MariaDB, and runs the producer as UID/GID 33 in the pinned Debian application
image. The authoritative read-only source bind contains an exact 205-name
binary-safe vector; the owner-only named private volume carries real PDO SQLite
state. The fixture proves three listing batches, every canonical row, ordinal,
entry fingerprint, rolling sequence and manifest association, exact release
and purged replay, lost-private-checkpoint recovery after a committed store
append, immediate clearing and restart after a real nonzero process, and
authoritative read-only source-mount proof plus negative private-filesystem,
owner, mode, and executable-attestation readiness. Alpine WP-CLI remains
setup-only, and no test claims the
absent `sqlite3` CLI binary.

## Consequences

The producer can recover from process and database crash boundaries without
making SQLite a second application backend or exposing raw source names. The
deployment cost is an explicit local-private scratch requirement, a pinned GNU
binary, and a Linux/PHP capability matrix. Generic plugin installations and
unsupported container images remain safely unavailable.

The implementation is honest about its trust envelope: it is appropriate for a
single-operator or trusted-service deployment, including the planned container,
but not an untrusted co-tenant trying to replace paths between PHP checks. The
source scan remains a bounded observation of a mutable directory, never a
filesystem snapshot or deletion authority.

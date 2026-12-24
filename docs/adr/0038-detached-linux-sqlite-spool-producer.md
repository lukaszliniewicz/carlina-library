# ADR-0038: Produce scalable local spools through GNU find and private SQLite

- **Status:** Superseded by ADR-0196
- **Date:** 2026-08-26
- **Plan:** P3-04c.3c
- **Supplements:** ADR-0025, ADR-0029, ADR-0031, ADR-0033, ADR-0034,
  ADR-0036, ADR-0037

## Context

ADR-0037 separates a deployment-provided ordered-name producer from the
WordPress-owned spool store and the then-deferred cursor-v3 consumer. The schema-v5
store is now complete, but a producer cannot yet prove its deployment
capability, preserve private crash state, derive the store-owned sequence, or
feed bounded immutable batches.

The scalable local path needs one concrete supported implementation without
making process execution, SQLite, or Linux a universal plugin dependency. It
must preserve arbitrary non-NUL filename bytes, PHP `strcmp()` ordering,
source/directory identity reproof, private state across crashes, bounded work,
and exact spool-store replay. It may sequence names only. PHP still decides
whether each later name is a directory, symlink, regular-file observation, or
finding.

The available mechanisms have different costs:

- a new bundled native helper would give the strongest descriptor-relative
  process boundary but adds a compiled cross-architecture artifact and an
  external-sort implementation to the release matrix;
- GNU `find | sort` is binary-safe with NUL framing and `LC_ALL=C`, but a shell
  pipeline complicates process ownership, cancellation, stderr privacy, and
  exact exit status;
- GNU `find` can stream one level of names while a private SQLite BLOB primary
  key supplies durable bytewise ordering and keyset pagination without an
  external sort process.

The pinned Debian WordPress 7.0.3/PHP 8.2 application image used by the current
disposable matrix contains GNU findutils 4.10 and PHP's PDO SQLite/SQLite3
extensions, but not the `sqlite3` CLI binary. The separately pinned Alpine
WP-CLI image has the PHP SQLite extensions but exposes BusyBox `find` and
`sort`; it is not compatible and must not accidentally claim readiness. The
producer uses PDO SQLite and does not require the CLI binary. This is deployment
evidence, not a promise about every WordPress image.

SQLite compares BLOB values through their binary bytes and supports an explicit
database page limit. GNU `find -P` can emit one directory level as `%f\0`.
Neither mechanism supplies snapshot semantics while a source is mutating.

## Decision

### Add one passive producer protocol

P3-04c.3c adds `Free_Library_Ordered_Spool_Producer` with four methods:

1. `descriptor()` returns immutable redacted producer kind/version facts and
   performs no I/O;
2. `readiness()` performs bounded read-only deployment proof and returns one
   finite readiness envelope;
3. `advance()` executes one exact trusted in-process command through bounded
   private stages; and
4. `release()` removes only eligible private producer state after exact spool
   proof.

The interface is not a catalogue-source capability and is not added to
`Free_Library_Catalogue_Source::capabilities()`. WebDAV/Nextcloud may later
implement the producer protocol with provider paging, but it does not inherit
local filesystem or process behavior.

Normal bootstrap may require the interface and implementation declarations. It
must not register, construct, probe, execute, recover, release, or advertise a
producer. Product presets and optional-host presence never imply readiness.

Every result is an exact schema-v1 envelope:

```text
schema_version
state                 ready | progress | released | failed | unavailable | conflict
producer              redacted immutable descriptor or null
spool                 existing redacted spool descriptor or null
progress              finite private-state projection or null
reason_code           one finite code
```

The exact reason vocabulary is `accepted`, `invalid_request`, `not_ready`,
`not_found`, `conflict`, `quota_exceeded`, `timeout`, `busy`,
`malformed_state`, `malformed_output`, `process_failed`, `transient_failure`,
and `unsupported_environment`. `ready`, `progress`, and `released` require
`accepted`; `conflict` requires `conflict`; and `failed` and `unavailable` may
never carry `accepted`.

The immutable producer descriptor contains exactly `producer_kind` and
`producer_contract_version`. A non-null spool projection must be the exact
existing 21-field redacted spool-store descriptor. The progress projection
contains exactly `stage`, `revision`, `state_fingerprint`, `entry_count`,
`byte_count`, `next_ordinal`, `spool_revision`, `created_at`, and `updated_at`.
Its stage is one of the eight private stages below; revisions and ordinals are
positive, counts are bounded non-negative integers, and fingerprints and UTC
timestamps use their existing exact grammars. No projection may contain a
mount alias, locator, absolute path, raw name, SQLite filename, command,
stdout, stderr, credential, source response, cursor, message, or extra field.

The passive contract validator owns two exact trusted command shapes. An
`advance` command contains, in order, `schema_version`, `scan_ref`, `spool_ref`,
`producer_revision`, `producer_fingerprint`, `directory_locator`,
`entry_quota`, `byte_quota`, `step_limit`, and `actor_id`. `spool_ref`,
`producer_revision`, and `producer_fingerprint` are either all null for the
initial call or all exact non-null preconditions for a resumed call. A null
directory locator means the mount root; a non-null locator remains ephemeral
and must pass the local allowlist again. Quotas and actor are exact positive
bounded integers and the step limit is 1–10. A `release` command contains, in
order, `schema_version`, `spool_ref`, `producer_revision`,
`producer_fingerprint`, and `actor_id`, all with exact non-null preconditions.
Neither command shape is a transport contract.

### Let the spool store prepare its private manifest seed

The schema-v5 manifest base intentionally includes the store's internal numeric
scan relation, which a producer must not receive. Before declaring a manifest,
the producer therefore calls a new read-only `prepare_manifest` store operation
with the exact building spool revision and feasible expected totals. The store
re-proves the current scan/source authority and quotas, then returns only the
domain-separated initial sequence fingerprint plus the echoed totals. It writes
nothing and exposes no numeric relation.

The producer derives every entry fingerprint from spool UUID, byte length, and
raw name, then advances the public domain-separated ordinal sequence. It sends
only the final sequence to `declare_manifest`; the store remains the sole owner
of the full manifest fingerprint and every durable spool mutation.

### Implement `linux_sqlite_find` as an explicit deployment capability

The first implementation has producer kind `linux_sqlite_find` and contract
version 1. Construction validates injected dependencies only. Exact readiness
requires all of the following:

- Linux and the required `proc_open`, stream, hashing, SQLite, file-locking,
  and fsync primitives;
- a fixed absolute GNU `find` executable whose expected SHA-256, regular-file
  identity, owner, executable mode, and non-writability by the service identity
  are proved before and after every process;
- a pre-existing canonical private root outside public and source roots, owned
  by the service identity, mode `0700`, with no symlinked component;
- a source root that the service identity cannot write; and
- exact configured entry, raw-name-byte, SQLite-disk, per-call-step, wall-time,
  and private-state-age ceilings.

Readiness performs no scratch write and is never sufficient execution
authority. Every `advance()` repeats the relevant proofs and may still return a
finite unavailable/conflict result. BusyBox, an unpinned executable, `PATH`
lookup, a shell string, an administrator-selected arbitrary command, a writable
source, or an unproved private root is incompatible.

The producer invokes one fixed argument-array process, never a shell or
pipeline:

```text
<pinned-find> -P . -mindepth 1 -maxdepth 1 -printf %f\0
```

Its working directory is the freshly resolved allowlisted directory so the
command line carries no source path. `LC_ALL=C` and `LANG=C` are fixed. PHP
drains stdout and stderr concurrently with nonblocking streams, enforces a
monotonic deadline and byte budgets, terminates and then kills on timeout, and
never returns process text. A single process avoids orphaned pipeline members.

### Keep raw names inside one private SQLite database per spool

The producer uses one UUID-addressed private directory and nonblocking lock per
spool. Its SQLite database is mode `0600`, uses an exact private schema,
`journal_mode=DELETE`, `synchronous=FULL`, foreign keys, and a configured
`max_page_count`. Raw names are bound as BLOB values into a `WITHOUT ROWID`
primary-key table. The BLOB key order must match PHP `strcmp()` for prefixes,
invalid UTF-8, and bytes above `0x7f`; parity is an acceptance gate.

Private stages are finite:

```text
created -> listing -> listed -> sequencing -> manifest_declared
        -> ingesting -> ready -> released
```

- `listing` may commit bounded insertion batches, but it is not resumable
  evidence. A crash, timeout, malformed frame, duplicate, process failure, or
  identity drift clears the partial listing before any retry.
- `listed` is valid only after clean process exit, exact entry/byte/disk quotas,
  and fresh root/directory identity reproof.
- `sequencing` first obtains the store-prepared initial sequence, then advances
  at most the configured step bound through SQLite BLOB keyset pages. The
  private transaction checkpoints last name, count, bytes, ordinal, and rolling
  sequence together.
- `manifest_declared` records only the exact returned spool revision,
  fingerprint, totals, and final sequence.
- `ingesting` submits at most 100 ordered names per store append. It checkpoints
  its next BLOB key only after exact store success. If the store commits but the
  private checkpoint is lost, the same old revision/batch is replayed and the
  store proves the ambiguity.
- `ready` requires exact store `mark_ready()` success. Private raw-name state is
  retained until an explicit release.
- `release` requires the current store header to be exactly `ready` or `purged`,
  exact private revision/fingerprint CAS, and the spool UUID association. It
  removes only the SQLite state; a redacted lock/tombstone may remain to prevent
  concurrent recreation.

SQLite is protected scratch coordination, not a second application database.
WordPress/MySQL remains the canonical source, scan, spool, item, user, and
authorization backend.

### Bind directory identity without persisting a locator

`directory_fingerprint` is the canonical SHA-256 of a domain-separated document
containing source UUID, exact configuration generation, mount alias, and the
root-relative locator or root sentinel. Only the fingerprint reaches WordPress
persistence.

`directory_identity_fingerprint` binds that directory fingerprint to exact root
and directory `dev`, `ino`, and directory-mode facts returned by the allowlist.
The locator and paths remain memory-only. The producer resolves and fingerprints
before spool creation, re-proves the same root/path/identity after listing, and
re-proves again before every store mutation. Any drift is conflict evidence;
the spool remains terminalizable through its existing cleanup boundary.

### Bound a call instead of promising arbitrary scale

One `advance()` performs at most one listing process or the configured 1–10
private sequencing/ingestion steps. Each SQLite/store batch is at most 100
names. Inputs outside their exact ranges are rejected rather than clamped.
Entry, byte, page, process-output, stderr, SQLite page, wall-time, and age limits
are independent. ENOSPC, SQLite busy/corruption, timeout, malformed frames,
unsupported tools, or uncertain postconditions return finite redacted outcomes.
There is no automatic cursor-v2 fallback.

### Keep runtime composition deferred

P3-04c.3c adds no route, hook, Cron event, CLI command, MCP tool, browser field,
job handler, worker, source registration, scan-session writer, cursor-v3,
catalogue/import/binding write, policy decision, delivery change, or cleanup of
the WordPress spool. P3-04c.3d owns ready-spool consumption. P3-07 owns worker
execution. Phase 4 owns the supported container image and browser onboarding.

## Verification requirements

The slice is not complete until tests prove:

- exact interface/result/request shapes and load-only bootstrap;
- `prepare_manifest` is zero-write, authority-bound, quota-bound, and exposes no
  numeric relation;
- constructor and descriptor purity;
- incompatible BusyBox/missing/disabled/drifted executable behavior;
- private root/source-root ownership, permission, symlink, and containment
  failures;
- direct argument-array execution, bounded concurrent stream draining,
  timeout/kill, and no orphan process or raw diagnostic projection;
- newline, tab, spaces, leading dash, invalid UTF-8, bytes above `0x7f`, prefix,
  maximum-length, symlink, FIFO, and concurrent-mutation fixtures;
- exact SQLite BLOB/PHP byte-order parity, duplicate rejection, page/disk/count/
  byte quotas, and crash recovery at every private stage;
- store append ambiguity replay and exact ready/release behavior; and
- disposable Linux integration on a proved GNU/SQLite image with a read-only
  source mount and separate private writable volume.

MySQL and MariaDB evidence remains necessary for the WordPress-owned store; the
private SQLite behavior is additional rather than substitutive.

## Consequences

The supported container can scale a large flat directory without making a new
binary part of the first release or weakening generic plugin behavior. The
tradeoff is an explicitly Linux/GNU/SQLite capability, a private scratch schema,
and a process-supervision boundary that must be tested as carefully as database
CAS.

The producer interface leaves room for a later bundled native helper or a
WebDAV/Nextcloud paged producer. Either must use a new producer kind/version and
the same WordPress spool authority; it cannot silently impersonate
`linux_sqlite_find`.

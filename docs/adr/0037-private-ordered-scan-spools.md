# ADR-0037: Scale flat-directory scans through private ordered spools

- **Status:** Superseded in part by ADR-0196
- **Date:** 2026-08-25
- **Plan:** P3-04c.3
- **Implementation:** P3-04c.3a through P3-04c.3d complete locally; runtime
  handler/job composition remains deferred
- **Supplements:** ADR-0025, ADR-0028, ADR-0029, ADR-0030, ADR-0031,
  ADR-0033, ADR-0034, ADR-0035, ADR-0036

## Context

ADR-0036 deliberately rejects a directory containing more than 16,384 entries
without advancing its scan cursor. The detached PHP enumerator must first read
and bytewise-sort a complete directory to know which name follows the cursor.
Increasing that limit or using `scandir()` would make one request's memory and
work proportional to an administrator-controlled directory. Reopening a
directory and skipping an ordinal would make later requests unbounded and would
not supply a stable restart position.

The platform needs a scalable path for supported container/Linux deployments,
but generic WordPress plugin installations must remain useful without process
execution, SQLite, a sidecar, or a private persistent spool volume. The scalable
path must preserve one upstream product, the exact source-generation and scan
authorities, deterministic binary ordering, crash resume, path privacy, and the
existing mixed discovery-page transaction. It must not become a second backend
or grant import, catalogue, delivery, deletion, or policy authority.

The underlying APIs explain the boundary:

- PHP [`readdir()`](https://www.php.net/manual/en/function.readdir.php) returns
  filesystem order, while [`scandir()`](https://www.php.net/manual/en/function.scandir.php)
  returns a materialized sorted array;
- POSIX [`readdir()`](https://pubs.opengroup.org/onlinepubs/7908799/xsh/readdir.html)
  leaves concurrent directory-change visibility unspecified;
- Linux [`telldir()`](https://man7.org/linux/man-pages/man3/telldir.3.html) and
  [`seekdir()`](https://man7.org/linux/man-pages/man3/seekdir.3.html) expose
  opaque positions tied to a directory stream, not portable cross-process
  restart tokens;
- PHP strings and [`strcmp()`](https://www.php.net/manual/en/function.strcmp.php)
  retain the binary, non-locale ordering needed for arbitrary filename bytes.

## Decision

### Keep the bounded PHP path and add an explicit scalable capability

Traversal contract/cursor schema v2 remains owned by the existing PHP
enumerator. A generic plugin installation continues to return the finite
`directory_limit` result above 16,384 entries. It must not silently run an
unbounded fallback.

A future traversal contract/cursor schema v3 may use a protected ordered-spool
producer only when the installation explicitly proves that capability ready.
Absence, loss, drift, or incompatibility of that producer is a finite
unavailable/conflict result, never a downgrade to another traversal contract.
Product presets do not select the capability implicitly.

The scalable path has two authorities:

1. a deployment-provided producer externally sorts one directory's entry names
   through bounded, resumable steps in a private persistent area; and
2. a WordPress-owned protected spool store durably receives the producer's
   immutable globally ordered result in bounded ordinal batches.

The producer only sequences candidate names. PHP must still repeat the existing
allowlist containment, root/directory/parent/node identity, symlink, readability,
and source-generation proofs before an entry becomes an observation or finding.
The producer never opens source-file bytes and owns no source, scan session,
job, policy, import, binding, delivery, catalogue, or deletion decision.

SQLite or GNU `find`/`sort` may implement or accelerate a producer in a
supported container, but neither is a universal plugin dependency. PHP
[`proc_open()`](https://www.php.net/manual/en/function.proc-open.php) supports
an argument array without a shell, GNU `find -P -print0` and `sort -z` preserve
arbitrary names, and `LC_ALL=C` is required for bytewise native sorting. A
native implementation must additionally own fixed executable identity,
descriptor-relative containment where supported, private permissions, drained
bounded protocol streams, timeouts, persistent crash checkpoints, quotas, and
exact ordering parity tests. P3-04c.3c owns that protocol and implementation;
this decision does not run a process.

### Add two protected schema-v5 spool tables

P3-04c.3a advances the explicitly maintained source boundary from nine v4
tables to eleven v5 tables. Exact v1, v2, v3, and v4 descriptors remain
upgrade preimages. The existing nine v4 tables are unchanged.

`source_scan_spools` stores only protected coordination state:

```text
id                              BIGINT UNSIGNED NOT NULL AUTO_INCREMENT
spool_uuid                      CHAR(36) NOT NULL
scan_id                         BIGINT UNSIGNED NOT NULL
directory_fingerprint           CHAR(64) NOT NULL
directory_identity_fingerprint  CHAR(64) NOT NULL
producer_kind                   VARCHAR(32) NOT NULL
producer_contract_version       SMALLINT UNSIGNED NOT NULL DEFAULT 1
producer_state_fingerprint      CHAR(64) NULL
manifest_fingerprint            CHAR(64) NULL
lifecycle_state                 VARCHAR(24) NOT NULL DEFAULT 'building'
revision                        BIGINT UNSIGNED NOT NULL DEFAULT 1
entry_quota                     BIGINT UNSIGNED NOT NULL
byte_quota                      BIGINT UNSIGNED NOT NULL
expected_entry_count            BIGINT UNSIGNED NULL
expected_byte_count             BIGINT UNSIGNED NULL
persisted_entry_count           BIGINT UNSIGNED NOT NULL DEFAULT 0
persisted_byte_count            BIGINT UNSIGNED NOT NULL DEFAULT 0
created_by                      BIGINT UNSIGNED NULL
updated_by                      BIGINT UNSIGNED NULL
created_at                      DATETIME NOT NULL
updated_at                      DATETIME NOT NULL
ready_at                        DATETIME NULL
terminal_at                     DATETIME NULL

PRIMARY KEY id
UNIQUE spool_uuid       (spool_uuid)
UNIQUE scan_directory  (scan_id, directory_fingerprint)
KEY    scan_state       (scan_id, lifecycle_state, id)
KEY    lifecycle_updated(lifecycle_state, updated_at, id)
```

The spool UUID is the opaque producer coordination handle. The table stores no
absolute path, mount root, directory locator, raw producer path, stderr, or
message. Exact entry/byte quotas are immutable inputs to a future create
command; `expected_*` describes a completed producer manifest and
`persisted_*` describes WordPress-owned ordinal ingestion until terminalization
and the remaining retained rows/bytes while purging. Their cross-field state
machine remains P3-04c.3b and no row writer exists in P3-04c.3a.

`source_scan_spool_entries` stores the private ordered sequence:

```text
id                 BIGINT UNSIGNED NOT NULL AUTO_INCREMENT
spool_id           BIGINT UNSIGNED NOT NULL
ordinal            BIGINT UNSIGNED NOT NULL
entry_name         VARBINARY(4096) NOT NULL
entry_fingerprint  CHAR(64) NOT NULL
created_at         DATETIME NOT NULL

PRIMARY KEY id
UNIQUE spool_ordinal (spool_id, ordinal)
UNIQUE spool_entry   (spool_id, entry_fingerprint)
```

The name is a single directory component, not a path, and remains private
filesystem coordination data. It is not indexed because portable MySQL/MariaDB
cannot fully index an adversarial 4,096-byte binary name under the project's
support boundary. Producer-assigned ordinals own ordering; the future store
must validate consecutive ordinals, exact fingerprints, strict `strcmp()`
increase, counts, bytes, quotas, and replay before readiness. A spool must be
fully ready before it can feed a scan page.

### Give the store one finite CAS lifecycle

P3-04c.3b owns a detached, transport-free spool store with these exact command
families: create, inspect, declare manifest, append ordered batch, mark ready,
load page, prepare cleanup, terminalize, and cleanup. It remains require-only in
normal bootstrap and has no route, hook, Cron event, CLI command, MCP tool,
filesystem producer, or runtime construction.

```text
building -> ingesting -> ready -> purging -> purged
```

- `building` has no manifest, sequence state, or expected totals and retains no
  entries;
- `ingesting` fixes the manifest and expected totals, while persisted totals
  increase only through consecutive ordered batches;
- `ready` requires exact expected/persisted equality, the manifest's final
  sequence proof, and a one-time server timestamp;
- `purging` retains `terminal_at` and treats `persisted_*` as the remaining
  protected rows/bytes, decreasing only from the lowest retained ordinal; and
- `purged` has no entries, has zero persisted totals, and is immutable.

Every successful mutation increments the spool revision exactly once and uses
server UTC. `terminalize` is also valid from `building` or `ingesting`, not only
`ready`, so an abandoned or failed partial spool can always enter bounded
cleanup. Source/session generation drift blocks producer ingestion and page
consumption but cannot block terminalization or cleanup of private temporary
data. Inspection remains coordination/audit state rather than execution
authority; every ingest or page command separately re-proves the exact active
or prepared scan and current enabled source generation.

The store uses one finite redacted result envelope. Descriptors may expose
opaque references, revisions, lifecycle, counts, quotas, fingerprints, actors,
and timestamps, but never raw entry names, paths, provider responses, cursors,
messages, or secrets. Only the private bounded page operation returns entry
components to trusted in-process composition.

### Separate the manifest base from its final sequence proof

The manifest hash construction must not be circular. The store first computes a
canonical **manifest-base fingerprint** from immutable spool/scan/directory/
producer/quota facts plus expected entry and byte totals, excluding the final
sequence fingerprint. That base fingerprint seeds a domain-separated rolling
sequence chain. Each accepted entry advances the chain using its exact ordinal
and domain-separated entry fingerprint. The producer-declared final sequence
fingerprint then joins the manifest base to form the full immutable manifest
fingerprint persisted by the header.

Before cleanup, `producer_state_fingerprint` is therefore store-owned rolling
sequence state, not opaque or producer-selected state. Append commands carry
the exact current revision, manifest fingerprint, persisted totals, and
sequence fingerprint as preconditions. They insert 1–100 consecutive immutable
rows before one header CAS, prove raw bytewise name increase within and across
batches, and accept an ambiguous replay only when the exact submitted rows and
complete header postcondition are already present. Entry fingerprints bind the
spool UUID, component byte length, and raw bytes; ordinals remain a separate
ordering proof.

The zero-entry manifest is valid. Readiness still requires the exact full
manifest, equal expected/persisted totals, the declared final chain state, and
the matching final ordinal (or no row for zero entries). No command relies on an
unbounded row count or full-table hash.

### Make cleanup bounded and replayable without retaining receipts

Cleanup is a two-step protected command. `prepare_cleanup` reads at most 100 of
the lowest remaining consecutive rows and returns a redacted plan containing
only their ordinal range, count, byte total, and a domain-separated batch
fingerprint. That fingerprint commits to each ordinal, entry fingerprint, and
raw-name byte length without returning the name. `cleanup` must receive the
exact plan at the exact revision, rederive it from the current lowest rows,
delete only that range, and CAS the remaining totals once. An ambiguous replay
is accepted only when the range is absent, the header reflects the exact count
and byte decrement, and the next retained ordinal is the expected successor or
no row remains. The successful cleanup stores the already verified redacted
batch fingerprint in `producer_state_fingerprint` as its exact replay receipt;
the private descriptor no longer labels that lifecycle-dependent value as a
sequence fingerprint. A retry must match the receipt exactly, so an altered
range, count, byte total, or fingerprint cannot claim the same revision. The
final batch transitions to immutable `purged`.

This prepare/apply split avoids unbounded deletion and a new receipt column by
reusing state whose sequence purpose has ended after terminalization. It never
projects private names. Ordinary reads and session inspection never initiate
cleanup.

### Make the v4-to-v5 migration additive and restart-safe

The confirmed source-schema maintenance command and per-site zero-wait advisory
lock remain the only DDL owner. An exact v4 ready or initializing marker beside
the exact nine-table v4 preimage may advance to v5 `initializing`, append the
two empty tables in canonical order, verify them independently, and promote to
v5 `ready` through exact raw marker CAS/readback.

A v5 initializing upgrade may resume only these ordered surfaces:

```text
exact v3 with its final scan-entry table missing and both spool tables absent
exact v3, or an ADR-0035 finite v3-to-v4 scan-entry stage, with both spool tables absent
exact v4 nine-table preimage
exact v4 + empty source_scan_spools
exact v5 with both new tables empty
```

The marker is durably advanced to v5 `initializing` before any DDL, so a later
process must re-prove and resume those retained v3/v4 stages from exact schema
evidence rather than rely on the predecessor version remembered by the first
process. The sole v3 missing-table checkpoint creates the exact v3 table before
the retained v3-to-v4 transform. The nine predecessor tables may contain valid
production state. A present new table must be exact and empty because
P3-04c.3a has no legitimate writer.
Malformed, populated, non-prefix, missing-predecessor, query-uncertain, or
unknown partial state is repair-required and receives no guessed DDL. A fresh
initialization retains the stricter existing proof that every present table in
an exact current prefix is empty. A v5 ready marker beside any drift remains
write-free post-ready repair work.

Clean v1/v2 upgrades and the populated finite v3-to-v4 backfill path must still
finish at exact v5 without weakening their existing checks. V3 membership
repair reaches exact v4 form before the two v5 tables are appended. Ordinary
activation, update, bootstrap, GET, REST, MCP, setup, and public reads remain
write-free.

### Bound support instead of promising infinity

“Arbitrarily large” is not a support contract. The future producer and spool
store must expose explicit administrator/deployment entry, byte, disk, step,
and age quotas. Exhaustion preserves the last verified checkpoint and returns a
finite path-free outcome. Spool cleanup is an explicit bounded audited command;
neither ordinary reads nor session inspection may opportunistically delete it.

Concurrent source mutation means even a sorted spool is encounter evidence,
not a filesystem snapshot. ADR-0036's final identity reproof and path-free
`vanished`/conflict behavior remain authoritative. A spool can never prove that
an absent source should be deleted.

## Checkpoints

1. **P3-04c.3a:** schema-v5 descriptors and explicit restart-safe persistence;
   no spool writer, producer, process, scan integration, or runtime construction.
2. **P3-04c.3b:** transport-free spool CAS store with bounded create, manifest,
   ordered append, page, terminalization, and cleanup commands.
3. **P3-04c.3c:** require-only producer interface and a capability-gated
   container/Linux implementation with disposable integration evidence.
4. **P3-04c.3d:** a separate detached cursor-v3 enumerator consuming only ready
   spool pages through the existing mixed scan-store boundary.

WebDAV/Nextcloud may later implement the producer interface with its own
provider paging and identity rules. It does not reuse local filesystem handles,
and writable upload/trash authority remains separate.

## Consequences

The broadly compatible plugin remains safely bounded rather than pretending a
shared host can support unbounded deterministic traversal. Supported containers
gain an explicit path to much larger libraries without replacing WordPress or
forking the product. The cost is a protected spool lifecycle, two tables, a
private persistent producer area, quotas, and more packaging evidence. No part
of this decision changes host, host/LMS, Reader, catalogue, import, delivery,
theme, setup, or public behavior.

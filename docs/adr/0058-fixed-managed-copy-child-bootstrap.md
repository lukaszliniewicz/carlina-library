# ADR-0058: Compose managed copy only inside one fixed supervised child

- **Status:** Superseded by ADR-0196
- **Date:** 2026-09-01
- **Plan:** P3-07d
- **Depends on:** ADR-0027, ADR-0031, ADR-0032, ADR-0047, ADR-0055, ADR-0056, ADR-0057

## Implementation status

P3-07d is complete locally. The packaged production child entry point and the
real MySQL/MariaDB database/source/private-store supervised-process rehearsal
described below pass, including exact success/replay and a deliberately stopped
direct child reaching timeout, kill, and reap. Normal runtime registration,
claim loops, lease renewal, WP-Cron and WP-CLI triggers remain later P3-07 work.

## Context

P3-07b supplies a bounded direct-child PHP protocol and supervisor. P3-07c
supplies the application-keyed `blob_import` v2 parent and child adapters. The
existing managed-copy handler already owns the staged source-to-private-blob
operation and its durable application revisions. Those boundaries are packaged
but intentionally disconnected.

A production child cannot receive a path, mount alias, blob-store reference,
policy decision, database identifier, or credential in its job envelope. It
must derive current authority from WordPress and the protected source schema.
Conversely, the normal plugin bootstrap must not construct the reader, store,
journals, handler, runner, registry, executor, or durable-job store merely
because the plugin is active.

The application journal also requires an explicit-principal producer for the
pure `catalogue.import.apply` decision contract. Tests currently inject such a
producer, but production has no canonical evaluator for that operation. Wiring
an always-allow closure into the child would defeat the journal's fresh policy
reproof.

## Decision

### Add one fixed CLI-only packaged child entry point

The release archive contains one fixed managed-copy child script. It runs only
under PHP CLI, reads at most one protocol-v1 request from standard input, writes
at most one request-bound protocol response to standard output, and emits no
path, payload, exception, database, source, store, process, or credential
material. Its exit statuses are finite implementation diagnostics only.

The script loads exactly `wp-load.php` from its current working directory. The
trusted parent runner therefore owns one fixed PHP binary, this fixed packaged
script, and the WordPress root as its fixed working directory. The script does
not search parent directories, accept a bootstrap path in argv or stdin, inherit
deployment secrets through the runner environment, invoke a shell, or create a
descendant. After WordPress loads it verifies that the active plugin's packaged
child path is this exact file before composition continues.

Normal plugin bootstrap requires the passive composer declaration only. It does
not execute the script, construct the composer, register a handler, enqueue or
claim a job, or add a Cron/CLI trigger.

### Keep deployment paths in one strict server-only constant

The child consumes one optional `wp-config.php` array constant named
`FREE_LIBRARY_MANAGED_COPY_CHILD_CONFIGURATION`. Its schema version is 1 and
its exact top-level fields are:

```text
schema_version
mount_roots
blob_stores
```

`mount_roots` is a non-empty alias-to-absolute-POSIX-root map using the existing
local-mount alias and path grammar. `blob_stores` is a non-empty alias map. Each
entry has exactly:

```text
store_id
label
private_root
public_roots
maximum_blob_bytes
```

The values use the existing local-private store bounds. Unknown fields,
duplicate normalized aliases, empty maps, relative/root private paths, malformed
public roots, and out-of-range sizes fail closed. Configuration validation is
lexical and performs no filesystem or database I/O. Paths and aliases remain
server-only and must never enter a protocol document, durable job, checkpoint,
result, log, REST/MCP response, or inventory value.

The plugin defines no default constant and does not persist or expose this
configuration. A missing or malformed constant produces a finite retryable
`not_ready` child result after a valid protocol request; malformed protocol
input produces no response.

### Derive the one current reader from protected source configuration

After authenticating the protocol request and exact `blob_import` v2 envelope,
the child composer performs an exact read-only source/configuration resolution
for the enclosing source UUID and generation. It requires exact schema-v11
readiness, one current enabled and ready `local_mount` source with no credential,
the expected generation, and one matching immutable schema-v1 typed
configuration whose canonical payload contains only `mount_alias`.

The composer then constructs only the one local-mount reader selected by that
server-derived alias and source generation. It constructs the configured local-
private stores, inert blob registry, analysis store, review journal, application
journal, existing managed-copy handler, and existing child adapter. Construction
does not read source bytes or mutate persistent state. Store readiness and every
source/blob/database operation remain owned by the existing downstream
boundaries.

The source/configuration lookup is not execution authority. The existing child
must still perform its lock-scoped application/job preflight, and the existing
managed-copy handler must still re-prove review, source, object, observation,
target, policy, store, and binding authority around byte and blob I/O. Any race
or disagreement fails closed through those existing contracts.

### Add the missing explicit-principal import evaluator

The canonical policy service gains one `catalogue.import.apply` operation that
accepts only a positive WordPress actor and the journal's exact item/version/
projection target. It uses the existing Library item-edit authority with that
explicit actor, including host membership, WordPress editor/administrator,
item ownership/state, LMS projection, and BuddyPress group-management rules.
The helper's editor/administrator check must therefore honor an explicitly
supplied actor rather than consulting only the ambient CLI principal.

For one structurally valid target the evaluator always returns the exact pure
import-policy decision envelope. It grants only when the explicit actor is
approved and may edit the current Library-owned target; missing helpers, absent
users, or failed edit authority deny. A malformed actor/target or an owned or
ambiguous projection cannot be represented truthfully by that exact contract
and therefore returns one fixed contract-invalid empty result; the application
journal already fails that condition closed. The journal continues to validate
the decision and exact target/principal fields itself.

This is not a new capability assignment, browser session, bearer credential, or
serialized authorization receipt.

### Prove the joined path with a dedicated packaged rehearsal

An opt-in P3-07d rehearsal builds the real archive and runs the real WordPress
plugin in the pinned MySQL 8.0.45 and MariaDB 10.11.18 matrix. Its application
process runs as UID/GID 33 with an authoritative read-only source bind and an
owner-only writable private blob volume. The harness collision-checks its
generated Compose project name before creating temporary state or a teardown
trap.

The matrix must exercise the real v2 registry, durable database store, claim,
executor, parent supervised handler, fixed runner, packaged child script,
production child composer and policy evaluator, application journal, local
reader, and local-private store. It proves:

- one queued v2 job is claimed and completes through the child process;
- the application advances through durable copying/blob-ready/applied
  checkpoints and creates exactly one available blob and one active binding;
- exact enqueue/terminal/application replay creates no duplicate state or byte
  object;
- a deliberately stopped in-flight production child reaches the runner's
  timeout, is killed and reaped, does not complete or bind the application,
  and becomes only the existing bounded durable retry transition;
- malformed or absent deployment configuration, source/configuration drift,
  and explicit-principal policy refusal perform no source/blob success; and
- no path, alias, store reference, lease token, protocol payload, stdout/stderr,
  PID, or exception material appears in durable checkpoints or results.

The rehearsal may seed reviewed applications and jobs directly through their
existing public contracts. It does not create a production trigger or claim
loop.

## Consequences

- The first real source-byte durable job is joined end to end without exposing
  deployment paths or activating a worker.
- The application journal no longer depends on a test-only always-allow policy
  closure in production composition.
- Operators must configure child mount/store paths explicitly before a later
  worker can run managed copy.
- A fixed child deadline bounds the direct process, not descendants or kernel
  tasks which remain uninterruptible after `SIGKILL`.
- P3-07d still does not make durable jobs run automatically.

## Rejected alternatives

### Put paths, aliases, or store references in the v2 job

Rejected because deployment material is server-owned and drift-sensitive, and
because ADR-0057 deliberately binds the job to reviewed application authority
instead.

### Inherit mount/store configuration from the process environment

Rejected because ADR-0056 intentionally launches the child with a fixed minimal
environment. Adding secret or path inheritance would enlarge the protocol
surface and complicate redaction.

### Search upward for WordPress or accept a caller-selected bootstrap path

Rejected because the runner already owns a fixed working directory. Search and
caller-selected bootstrap paths create avoidable ambiguity and path authority.

### Trust preflight or the durable lease as import permission

Rejected because lease ownership, application selection, current policy, source
identity, and byte/store integrity are separate authorities. Every existing
reproof remains mandatory.

### Register the production handler now

Rejected because P3-07d is a packaged composition/evidence checkpoint. The
shared bounded worker loop, lease renewal, operational triggers, and runtime
handler lifecycle require a separate decision.

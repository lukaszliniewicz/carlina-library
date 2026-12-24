# ADR-0056: Bound source-byte handler work to one supervised PHP child protocol

- **Status:** Superseded by ADR-0196
- **Date:** 2026-08-31
- **Plan:** P3-07b
- **Depends on:** ADR-0025, ADR-0028, ADR-0029, ADR-0030, ADR-0039, ADR-0043, ADR-0047, ADR-0055

## Implementation status

P3-07b is complete locally. The shared execution validator, canonical child
protocol, bounded direct-child runner, focused native-seam matrix, and packaged
PHP 8.2 FIFO kill/reap evidence are implemented. The declarations remain
require-only and normal runtime constructs nothing. Later P3-07 checkpoints
retain the shared claim loop, lease renewal, WP-Cron and CLI triggers,
operation-specific handler composition, destructive cleanup authority, and
runtime activation.

## Context

The local-mount analyzer and import reader already reprove source identity and
check a cooperative monotonic budget around every native stream operation.
Those checks cannot run while PHP is blocked inside `fopen()`, `fread()`,
`fstat()`, or `fclose()`. A stalled 9p, FUSE, WebDAV, or comparable mount can
therefore keep an in-process worker past its intended budget.

The fixed GNU-find runner established useful Linux process invariants: direct
argument-array invocation, concurrent nonblocking pipe drainage, finite stream
quotas, monotonic deadlines, `SIGTERM`/`SIGKILL` escalation, pipe closure before
`proc_close()`, and capture of the first terminal status. It is deliberately a
specialized directory-listing protocol and must not become an arbitrary PHP
execution facility. Existing tests also do not prove that a child blocked on a
FIFO is killed and reaped without an orphan in the packaged PHP 8.2 runtime.

ADR-0055's executor has the sole exact validators for the durable-job envelope
and `job_handler_result`. Copying those rules into a child protocol would let
the in-process and out-of-process boundaries drift. The raw lease token must
never cross into a handler or child; the already redacted leased envelope is
the maximum authority the protocol may carry.

PHP 8.2 invokes an array-form `proc_open()` command directly on POSIX, but its
pipe reads and writes can be partial, pipe buffers can deadlock a parent which
does not drain concurrently, `proc_terminate()` is asynchronous and addresses
only the direct child, and `proc_close()` waits for termination. PHP execution
time settings are not an external kill deadline. `SIGTERM` may be caught or
ignored; `SIGKILL` may not. No userspace contract can promise immediate return
from an uninterruptible kernel task, so acceptance must distinguish the
supported kill/reap guarantee from an impossible universal kernel guarantee.

## Decision

### Share one exact durable-job execution contract

Extract ADR-0055's pure validation rules into the require-only
`Free_Library_Durable_Job_Execution_Contract`. It owns schema-v1 normalization
for:

- an exact claimed job, including raw-token/fingerprint binding and the
  transient store reference;
- one exact durable-job envelope, with a caller-selected requirement that it
  be leased;
- one exact `job_handler_result`; and
- one finite durable-store result, with optional secret rejection.

The existing executor must consume this contract rather than retaining a
second copy. This is a validation refactor only: claim inspection, active-lease
proof, handler selection, transition mapping, cancellation races, failure
fingerprints, and all public executor results remain unchanged.

### Use a canonical, request-bound, stdin/stdout protocol

Add the pure `Free_Library_Supervised_Php_Child_Protocol`. A request carries
only:

```text
schema_version
job_envelope_payload
job_envelope_fingerprint
```

`job_envelope_payload` is the exact ordered JSON encoding of one valid leased
job envelope. The inner fingerprint is SHA-256 over those exact bytes. The
outer document is encoded with the existing bounded canonical-JSON helper; its
SHA-256 is the request fingerprint. The raw lease token, store reference,
process path, source locator, source bytes, credential, and arbitrary context
are forbidden because none is present in the envelope.

A response carries only:

```text
schema_version
request_fingerprint
handler_result_payload
handler_result_fingerprint
```

The exact ordered inner payload must be one valid `job_handler_result`; its
fingerprint binds those bytes. The response's request fingerprint must match
the exact request received by the child. Canonical outer bytes, exact field
sets, exact inner re-encoding, both fingerprints, and the execution contract
are all mandatory. Duplicate keys, alternate ordering, whitespace, trailing
bytes, a newline after the document, a changed request fingerprint, malformed
UTF-8, numeric coercion, oversized input, or an unknown field fail closed.

Protocol v1 additionally requires `cursor_id` and `cursor_fingerprint` to be
null in every child response. The shared in-process execution contract retains
ADR-0055's broader opaque cursor compatibility, but a generic child cannot be
allowed to project arbitrary text into a durable checkpoint. P3-07c must define
a closed operation-owned cursor grammar and an explicit protocol revision before
any child-supplied cursor string may cross this boundary.

The protocol exposes bounded prepare/accept operations for both directions so
the future reviewed child entry point and the parent use the same rules. It
does not load WordPress, select a handler, inspect a lease, persist a
transition, perform I/O other than pure encoding/decoding, or decide whether a
transport failure is retryable.

### Supervise one constructor-bound PHP script

Add the require-only `Free_Library_Supervised_Php_Child_Runner`. Construction
binds one bounded normalized absolute PHP executable path, one bounded
normalized absolute child-script path, one bounded normalized absolute working
directory, fixed ceilings, and narrow native seams used only by tests. No path
is accepted by `run()` and no filesystem identity is returned. The future
composition owner must supply already trusted fixed paths; P3-07b does not add
a path registry or runtime configuration surface.

`run()` accepts one valid leased job envelope, prepares the protocol request,
and starts exactly this direct command as an argument array without a shell:

```text
<php> -d display_errors=0 -d log_errors=0 -d html_errors=0
      -d max_execution_time=0 -d memory_limit=256M
      -d zend.exception_ignore_args=1 -f <child-script>
```

The child receives the fixed environment `LANG=C` and `LC_ALL=C`; it does not
inherit the parent process environment. No caller-selected environment field is
accepted.

The request is written to stdin and stdin is closed after the last byte. Stdin,
stdout, and stderr are nonblocking. The event loop concurrently handles partial
writes, drains both output streams, uses `stream_select()` only for bounded
waits, polls process state, and checks an overflow-safe monotonic deadline.
Stdout may contain only one bounded canonical response; stderr is independently
bounded and any nonempty stderr makes an otherwise successful exchange fail
closed. Process text is never returned or fingerprinted.

Defaults are a 120-second wall budget, one-second graceful termination budget,
64 KiB each for request, stdout, and stderr, and 8 KiB stream chunks. Hard
constructor maxima are 300 seconds wall time, 30 seconds grace, 1 MiB per
stream, and 64 KiB chunks. Constructor values outside those closed bounds are
rejected before process creation.

The parent records the first complete terminal status because later PHP 8.2
status calls may lose the real exit code. Success requires the entire request
to have been written, stdin closed, both output streams at EOF, an exact zero
exit, empty stderr, completion before the deadline, and an accepted response
bound to the request fingerprint.

### Make timeout cleanup finite and direct-child only

Every failure after process creation enters one cleanup path. It sends
`SIGTERM` to the direct child, polls for the bounded grace interval, then sends
`SIGKILL` if the child is still running. It closes every parent pipe and reaps
the confirmed terminal child exactly once. Failures in status, clock, stream,
signal, close, or reap operations become finite redacted results.

The controlled PHP child contract forbids descendants, daemonization, shell
pipelines, and process-group changes. `proc_terminate()` is not represented as
a process-tree guarantee. A later design that genuinely needs descendants must
add and prove a separate process-group or container boundary before use.

The supported guarantee is a monotonic parent deadline followed by bounded
direct-child escalation and successful reap in the packaged Linux/PHP
environment. The code and documentation must not claim that userspace can
instantly reap a task stuck in an uninterruptible kernel state. A failed
post-kill terminal proof is unavailable and cannot yield a handler result.

### Return only a finite redacted supervision result

The runner result has exact ordered fields:

```text
schema_version
state
reason_code
handler_result
error_fingerprint
```

Success is `ok` / `accepted`, contains the exact validated handler result, and
has a null error fingerprint. Failure contains no handler result and exposes
only `failed` or `unavailable`, one of `invalid_request`,
`unsupported_environment`, `process_failed`, `timeout`, `quota_exceeded`,
`malformed_output`, or `transient_failure`, and a domain-separated fingerprint
of that finite reason. The result never exposes command arguments, executable
or working paths, PID, exit status, signal, request/response bytes, stdout,
stderr, job payload, source identity, or raw lease material.

P3-07b does not map a supervision failure to `retry`, `fail`, or `quarantine`.
That policy belongs to the later operation-specific parent handler and remains
subject to the executor's ordinary exact handler-result validation.

### Prove behavior in unit and packaged Linux evidence

The focused contract suites must cover:

- the shared execution validator without changing ADR-0055 behavior;
- exact request/response preparation, round-trip, request binding, canonical
  byte requirements, inner fingerprints, exact field order, and every
  malformed/oversized/trailing-input refusal, including rejection of every
  child-supplied cursor string;
- exact direct argv and PHP flags, partial stdin writes, concurrent stdout and
  stderr pressure, zero exit, nonzero/silent exit, early child exit, stream and
  clock failures, all quotas, redacted failures, first terminal status, fixed
  minimal environment, ambient-environment isolation, and one cleanup/reap
  path;
- a test seam in which `SIGTERM` does not stop the child, proving ordered
  `SIGTERM` then `SIGKILL`; and
- no bootstrap construction, handler registration, Cron hook, CLI command,
  provider/source/blob I/O, or process output exposure.

A dedicated opt-in rehearsal must build and extract the real release archive,
mount its contents read-only into the pinned Debian WordPress PHP 8.2 image,
and run as UID/GID 33. It verifies the real `/usr/local/bin/php`, a successful
canonical exchange, output-pressure failure, and a child which records its
PID/start time then blocks opening or reading a FIFO. With a short configured
deadline, the parent must return a finite timeout within tolerance and the
original PID/start-time pair must no longer exist. The rehearsal uses no
database, source mount, handler registry, WordPress runtime, or mutable plugin
tree.

## Consequences

- Potentially blocking source-byte work gains one reusable external process
  boundary before runtime activation.
- The child never receives the raw lease token and cannot mutate the durable
  store through this protocol.
- A generic child cannot persist arbitrary cursor text or inherit ambient
  process variables through protocol v1.
- Exact canonical framing and request binding prevent a stale, truncated, or
  cross-request response from becoming a handler instruction.
- A generic command runner, arbitrary environment, descendant process tree,
  source adapter, handler registry, or retry policy is not introduced.
- P3-07c and later work may compose reviewed source-byte child entry points and
  the bounded worker/Cron/CLI loop without reopening the supervision protocol.
- DEBT-050 is contained by the focused and packaged FIFO evidence; it closes
  only when every registered source-byte handler is forced through this
  boundary.

## Alternatives rejected

- **Keep source reads in the worker process:** cooperative PHP checks still
  cannot pre-empt a blocked native stream call.
- **Reuse the GNU-find runner directly:** its fixed command, NUL framing, and
  callback semantics are deliberately narrower and do not define a PHP child
  request/response protocol.
- **Pass the raw lease token to the child:** this would turn source-byte code
  into durable-transition authority and violate ADR-0029/0055.
- **Use a shell command string or arbitrary argv:** shell parsing and command
  selection add an unnecessary injection and authority surface.
- **Treat PHP's execution-time setting as the deadline:** it does not provide
  external interruption of a kernel-blocked call.
- **Promise process-tree or uninterruptible-task termination:** PHP 8.2's
  direct-child process API does not prove either guarantee.
- **Register the first real source handler in this slice:** supervision must be
  independently proved before a handler can make source I/O executable.

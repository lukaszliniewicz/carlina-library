# ADR-0031: Bound local catalogue sources to deployment aliases

**Status:** Accepted\
**Date:** 2026-08-25\
**Target:** Phase 3 P3-02\
**Builds on:** ADR-0007, ADR-0025, ADR-0027, and ADR-0030

## Context

P3-01 provides a private typed source registry, immutable configuration
generations, passive catalogue-source operations, and durable jobs. It does not
yet make the reserved `local_mount` source type usable. The first local source
must work for a container bind mount or another administrator-controlled server
directory without turning setup into a host-filesystem browser or confusing
externally owned source files with Library-owned managed blobs.

A raw filesystem path is unsuitable source configuration. It would disclose
deployment topology through protected transports, let a browser choose PHP's
filesystem authority, and make moving a container between hosts rewrite durable
source identity. PHP path checks also have an unavoidable check/open race when a
hostile process can mutate the mounted tree; application code cannot make an
ordinary string path equivalent to Linux `openat2()` containment.

The existing catalogue-source interface requires discovery, stat, and read
methods, while P3-04 still owns resumable recursive inventory semantics. A local
connector must therefore provide useful containment and low-level read
primitives without inventing an unsafe recursive cursor or implying that an
empty deferred result means a source has no files.

## Decision

### Store only a deployment alias and optional folder

The schema-v1 `local_mount` configuration is either the canonical whole-root
form:

```json
{ "mount_alias": "library" }
```

or the same envelope with one relative `folder` locator beneath that root:

```json
{ "folder": "books", "mount_alias": "library" }
```

`mount_alias` is a case-sensitive ASCII identifier matching
`^[a-z][a-z0-9_-]{0,62}$`. `folder`, when present, follows the same relative
locator component rules as a source object locator: non-empty components of at
most 255 bytes, no `.` or `..`, no leading or trailing slash, and no NUL,
control, backslash or wrapper syntax. The whole-root form omits the `folder`
key so existing fingerprints and readers stay valid. The handler rejects
additional keys, paths, URLs, credentials, write flags, cursors, user content,
non-strings, and non-canonical aliases. Normalisation is pure and returns
canonical JSON; it does not inspect the filesystem or deployment environment.

### Read roots from one deployment constant

At runtime composition, `CARLINA_LIBRARY_SOURCE_ROOTS` in `wp-config.php` is
read once by the roots reader before the allowlist is constructed:

```php
define( 'CARLINA_LIBRARY_SOURCE_ROOTS', array( 'books' => '/path/to/books' ) );
```

The map is server-only deployment configuration and is never returned by a
descriptor, source result, log, inventory, browser response, MCP result, or
durable job. A malformed alias or path is refused with a finite reason. A root
that is, contains or lies inside `ABSPATH`, `WP_CONTENT_DIR`, or the library's
protected storage root (`Free_Library_Local_Storage`), compared by `realpath()`,
is refused. A protected location that does not exist yet is compared through its
deepest existing ancestor. A root with `.ncdata` or `.ocdata` in it or in any ancestor
directory, checked with `lstat()` without following links, is also refused. A
refused root is omitted from the allowlist; the other configured roots remain
usable. An undefined or empty constant yields no roots, and adding a
server-folder source is then refused plainly.

Runtime composition injects the accepted alias-to-root map into the allowlist.
The map is deployment configuration, not WordPress state, and is never
returned by a descriptor, source result, log, inventory, browser response, MCP
result, or durable job. The constant is the sole deployment reader; source
writers and setup forms arrive with their own slices.

### Confine a source to its folder

A new server folder may not be, contain or lie inside the folder of another
source, so one file belongs to one source. The locations are compared, since two
roots can overlap as well.

Locators remain relative to the allowlisted root, so object identity does not
depend on how a folder is spelled. Every locator of a folder source lies under
`folder/`. The source's `stat()` and `open_read()` refuse a locator outside
that folder, and `readiness()` resolves the folder through the allowlist
directory probe. All three also refuse when the root, the folder or any
directory between them and the file holds `.ncdata` or `.ocdata`: those files
belong to Nextcloud and are read through WebDAV only. The scan enumerator accepts an optional base folder whose
locator is the first frame of its initial cursor and is part of the traversal
policy fingerprint, so a session created for one folder cannot be continued for
another. The policy names every finding reason, so adding
`nextcloud_data_directory` changed the root-only fingerprint as well.
Within a scan, when the enumerator lists a directory holding `.ncdata` or
`.ocdata`, it emits and enters nothing from that directory and records one
`nextcloud_data_directory` finding.

One page lists each directory once and takes as many of its entries as the page
allows; the next page lists it again. Every entry still proves its parent, and
every listed directory is proved again before the page is written.

### Resolve and contain at each explicit use

An allowlist entry is accepted only when it is an absolute native POSIX path of
at most 4096 bytes with no NUL/control byte, stream-wrapper syntax, backslash,
empty component, or `.`/`..` component. A use-time probe walks the configured
root with `lstat()`, rejects a symlink at any component, canonicalizes the
existing root with `realpath()`, and requires a readable directory.
Every security-sensitive path probe first clears PHP's per-request stat and
realpath caches for that exact path.

A source-object locator is an exact UTF-8, root-relative, forward-slash path of
1–4096 bytes. Every component is non-empty, at most 255 bytes, not `.` or `..`,
and contains no NUL, ASCII control, DEL, backslash, or wrapper syntax. The
connector does not trim or Unicode-normalize a locator because those operations
could rename a legitimate external object.

For stat or read, the allowlist joins the validated locator beneath the probed
root, walks every child component with `lstat()`, rejects every symlink, and
requires canonical component-boundary containment. The leaf must be a readable
regular file; directories, FIFOs, sockets, and devices are rejected. Root
device/inode identity is rechecked during the operation. Read opens with native
`fopen($path, 'rb')`, then compares `fstat()` with the pre-open and post-open
`lstat()` identity before returning the server-only handle. A mismatch closes
the handle and fails closed.

Bind mounts are allowed. Cross-device traversal is not rejected because that
would also reject the intended deployment. The supported deployment mounts
selected roots read-only and does not grant mount privileges to PHP. The first
connector assumes the mounted tree is not being maliciously rewritten during a
request. A later native `openat2()` helper may strengthen that threat model; it
is not required for this PHP-only checkpoint.

### Bind every object to source identity and generation

The source instance is constructed from one exact lowercase RFC-4122 source
UUID, label, enabled flag, positive configuration generation, `mount_alias`,
allowlist, and injected UTC clock. It never looks up a WordPress principal,
policy, source row, configuration row, or credential.

`locator_fingerprint` is lowercase SHA-256 of the exact locator bytes.
`identity_fingerprint` is SHA-256 of the canonical JSON object with exact fields
`identity_kind`, `locator_ref`, `schema_version`, and `source_id`, where
`identity_kind` is `source_locator` and `schema_version` is 1. Stat and read
require exact envelope keys, source UUID, generation, identity kind, both
fingerprints, and a positive observation revision. Reconfiguration therefore
makes an old reference structurally stale before filesystem access.

Stat returns only the existing source-observation envelope. Read additionally
requires the exact delivery-owned access-context envelope, a matching source
generation, a finite content operation, positive item subject, bounded opaque
request ID, SHA-256 fingerprints, server timestamp, and currently a null range.
The connector performs no authorization: it only verifies that the future
delivery service supplied a structurally valid, generation-bound context.
Failures use finite boundary states and reason codes and never include an alias,
path, exception, PHP warning, or filesystem metadata.

### Keep discovery and readiness persistence separate

P3-02 advertises only `stat` and `read`; it does not advertise `enumerate`.
Until P3-04 defines a protected resumable scan/session cursor, `discover()`
returns one exact non-complete sentinel page: no observations, no next cursor,
and no observation time. A caller must check capabilities and treat that
combination as unavailable, never as an empty completed source. No filesystem
enumeration occurs. Only the exact initial null cursor and a 1–100 limit may
request that sentinel; malformed cursors or out-of-range limits throw one
path-free invalid-argument failure before filesystem access.

`readiness()` performs only an in-memory use-time probe. It may report ready,
disabled, unavailable, or incompatible with a finite reason and injected check
time. It does not write `catalogue_sources`, `checked_at`, a cursor, an
observation, or a job. A durable readiness/observation owner remains part of the
P3-04/P3-05 scan design rather than being smuggled into a descriptor read.

### Remain detached from production paths

Normal bootstrap may require the three declarations so packaged installations
share one artifact, but it must not construct an allowlist, register the handler,
instantiate a source, read the filesystem, add a route/hook/cron event, or alter
legacy media delivery. `Free_Library_Local_Storage` remains the authoritative
compatibility service for existing Library-owned upload bytes and is not reused
as this externally owned source connector.

## Verification requirements

- Configuration tests cover exact shape, alias boundaries, canonical JSON, and
  rejection of paths, URLs, credential-like fields, and filesystem access.
- Allowlist/source tests cover unknown and invalid aliases, missing/unreadable
  roots, component-boundary escape, traversal, absolute/wrapper/control paths,
  root/intermediate/leaf symlinks, directories, FIFOs, source/generation/
  fingerprint mismatches, root replacement, and open-time identity races.
- Successful stat and read use only a disposable test directory. Results expose
  no absolute path; a successful read returns a resource that the test closes.
- Source tests prove no policy evaluation, database or option write, provider
  call, route/hook registration, recursive enumeration, or legacy local-storage
  call.
- Bootstrap and the runtime inventory prove require-only, zero-instantiation
  behavior. Existing host, host/LMS, Reader, upload, and delivery tests remain
  unchanged compatibility controls.

## Consequences

The product gains a concrete, testable local source boundary suitable for a
read-only container bind mount without exposing arbitrary host paths. The
connector can safely underpin future inventory and delivery work, but this
checkpoint does not yet let an administrator create a source in the browser,
scan a directory, import an item, persist positive readiness, or serve source
bytes through Reader/REST/MCP.

## Rejected alternatives

- **Persist an absolute path:** ties source state to one host and creates a path
  disclosure and authority problem.
- **Allow a browser filesystem picker:** the browser is not the deployment
  allowlist authority.
- **Follow symlinks that remain inside the root:** containment can change after
  validation and the initial feature does not need that complexity.
- **Reuse `Free_Library_Local_Storage`:** it owns writable managed upload bytes,
  not externally owned read-only observations.
- **Implement recursive discovery now:** the current cursor envelope cannot yet
  represent a bounded, durable recursive walk safely.
- **Treat Nextcloud's raw data root as a local mount:** supported Nextcloud
  integration remains authenticated WebDAV and never scans its internal data
  directory or the backing ZFS/9p path.

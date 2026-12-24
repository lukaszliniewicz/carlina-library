# ADR-0027: Protect source configuration, secrets, and catalogue-asset bindings

**Status:** Superseded in part by ADR-0196\
**Date:** 2026-08-25\
**Target:** Phase 3 P3-01c\
**Builds on:** ADR-0005, ADR-0007, ADR-0012, ADR-0025, and ADR-0026

## Context

P3-01a defined passive source, blob, delivery, and durable-job contracts.
P3-01b added four empty per-site tables through explicit confirmed maintenance,
but deliberately left their opaque configuration and credential references
unresolved. It also left catalogue ownership out of source observations and
managed-blob metadata.

P3-01c must make those references meaningful before a connector or browser
source form exists. It must do so without moving the current `item_versions`,
Reader, download, upload, Google, LMS, or host paths. In particular, delivery
cannot trust an asset reference supplied beside a valid item policy decision:
the item-to-asset relation must first be resolved from Library-owned server
state.

The existing four-table schema cannot hold that relation without changing its
accepted meaning. `source_objects` records observations of externally owned
objects; `managed_blobs` records Library-owned bytes; neither owns a catalogue
item association. Legacy `item_versions.source_type` and `source_value` remain
the production media authority until a later parity migration and must not be
reinterpreted as the new source registry.

Connector credentials also need a recoverable lifecycle. WordPress salts are
authentication and nonce material, and ordinary WordPress options provide no
encryption-at-rest boundary. An encrypted database value without an external
key identifier, rotation path, or backup/restore rules would only disguise a
plaintext-equivalent design.

## Decision

### Extend the explicitly maintained per-site schema to version 2

Schema version 2 retains the four version-1 tables unchanged and adds three
private tables:

1. `free_library_source_configurations` stores immutable, validated,
   source-type-specific, non-secret configuration envelopes. Each row has an
   opaque `cfg_v1_...` reference, owning source UUID and source type, envelope
   schema version, exact source configuration generation, canonical bounded
   payload, non-reversible payload fingerprint, actor, and UTC creation time.
   The owning `catalogue_sources` row continues to store only the current
   reference and generation.
2. `free_library_source_secrets` stores authenticated-encryption envelopes
   behind opaque `sec_v1_...` references. Each row is bound to one source UUID
   and contains only secret kind, envelope version, algorithm, external key ID,
   nonce, ciphertext, finite lifecycle state, revision, actors, and UTC
   timestamps. It never stores the master key.
3. `free_library_catalogue_asset_bindings` stores the server-authoritative
   relation between one existing item version and either one source-object UUID
   or one managed-blob UUID. It records a stable binding UUID, item and item
   version IDs, exact asset kind, exactly one target UUID, source configuration
   generation when applicable, revision, canonical fingerprint, finite state,
   actors, and UTC timestamps. The resolver, not a database foreign key,
   verifies every relation.

The binding relation is one current row per item version. A later binding writer
may replace its target only through revision compare-and-swap and a newly
computed fingerprint. Historical catalogue/version behavior and retention are
not changed by merely adding an empty binding table.

Schema version 2 remains per-site, InnoDB, portable between the supported MySQL
and MariaDB rehearsal rows, and free of foreign keys, native JSON, enums,
database-generated UUIDs, automatic timestamps, and secrets in indexed
material. Encoded nonce and ciphertext fields use bounded/canonical text
encodings so database inspection and backup behavior are deterministic.

### Upgrade only through the existing explicit maintenance command

`wp free-library source-schema preflight|apply --yes|verify` remains the sole
schema-lifecycle entrypoint. The exact non-autoloaded marker gains a version-2
payload; exact version-1 `initializing` and `ready` payloads remain recognized
legacy states, not malformed data.

Preflight distinguishes a clean version-1 installation that can be upgraded
from an arbitrary partial or drifted schema. Confirmed apply acquires the same
per-site zero-wait advisory lock, rereads after the lock, exact-CASes an accepted
legacy or current marker to version-2 `initializing`, applies the complete
current declarations, verifies all seven tables, and exact-CASes to version-2
`ready`. A partial failure retains the version-2 initializing checkpoint and is
resumable. A malformed/autoloaded marker or database uncertainty remains
fail-closed.

Ordinary activation, update, bootstrap, GET, REST, MCP, cron, Reader, and admin
page loads neither create nor upgrade these tables. A normal organisation production
plugin update therefore remains inert until an operator explicitly chooses the
Phase 3 maintenance command.

### Configuration is typed and private

`Free_Library_Source_Configuration_Store` owns configuration persistence and
exact readback. It accepts only canonical output from a registered
source-type-specific configuration handler. The P3-01c foundation may have no
production handlers; a source type is unusable until its connector slice adds
and tests one. Generic arbitrary arrays, absolute URLs, filesystem paths, or
secret-looking keys are not accepted merely because they can be encoded.

Configuration rows are immutable. Reconfiguration writes a new generation row
inside the same database transaction as the source-row revision CAS. A failed
source CAS does not leave an adopted configuration. No configuration payload,
reference, endpoint, root, path, header, or topology value is included in a
public response, localized JavaScript, MCP result, ordinary diagnostic, or
durable job.

### Secret keys remain outside WordPress persistence

`Free_Library_Source_Secret_Store` depends on an internal key-provider
interface. A provider returns an active key ID and exact 32-byte key material,
and can resolve retained key IDs during rotation. Production providers may read
an external secret manager, a protected container secret file, or deployment
configuration. No key is generated into the database, derived from WordPress
salts, or recovered through a plaintext fallback.

Database fallback encryption uses XChaCha20-Poly1305 with a new random 24-byte
nonce per envelope. HKDF-SHA-256 derives a per-record key with domain-separated
context containing the fixed `free-library/source-secret/v1` purpose, validated
per-site table scope, opaque secret reference, secret kind, and external key ID.
The same canonical fields are authenticated as associated data. Changing a
site's table prefix therefore requires an explicit re-encryption/rebind
maintenance operation; silent cross-site resolution is not supported.

New writes use the provider's active key. Reads select the stored key ID and
fail closed on a missing key, unavailable sodium/HKDF primitive, malformed
encoding, or authentication failure. Rotation is an explicit revision-CAS and
readback operation; it never occurs during GET/bootstrap. Ciphertext may be
persisted only in the private table. Plaintext is request-local and never
appears in REST/MCP/CLI output, logs, exceptions, diagnostics, inventories,
jobs, cache values, or configuration rows.

Database backups therefore contain ciphertext but no usable key. Restoring the
same deployment requires the matching key ring. Moving or cloning the database
requires an explicit key and scope rebind. Destroying an old key also destroys
the ability to decrypt retained backups under that key and must be treated as a
separate operator retention decision.

Legacy Google, YouTube, Drive, LMS, and other provider-specific plaintext
options are neither read nor migrated by this subsystem. Their migration needs
its own reviewed compatibility plan after the new secret boundary is exercised.

### Registry mutations are stale-safe and descriptors are redacted

`Free_Library_Source_Registry` is the sole future create/read/update/CAS owner of
`catalogue_sources`. It requires exact schema-v2 readiness, an explicit positive
WordPress actor, a registered source-type handler, and expected revision for
updates. Every mutation increments source revision. Configuration, credential,
or enabled-state changes also increment configuration generation exactly once.
Readiness, cursors, observations, blobs, and jobs retain separate owners.
Hard deletion is not part of P3-01c; disabling a source preserves its identity
and all observed/catalogue state until P3-06 defines missing/deleted-source
policy.

Protected administrative descriptors expose only the accepted redacted source
descriptor fields. Internal resolution may return opaque references to another
server-only service, but no transport obtains them from a generic serializer.
No REST route, setup form, CLI source writer, or public projection is added in
this decision.

### Resolve catalogue bindings before policy matching or byte access

`Free_Library_Catalogue_Asset_Resolver` accepts only the exact passive
`catalogue_asset_binding_ref` envelope. It loads the binding by stable UUID,
requires exact revision and fingerprint, recomputes the canonical fingerprint,
proves the item-version association, finite active state, and exactly one
kind-conforming target, and then resolves the current source-object or
managed-blob metadata.

A source-object binding additionally proves the owning source exists, is
enabled and schema-ready, and that the binding, observation, and source all
carry the same configuration generation. A managed-blob binding proves the
blob is in a readable lifecycle state. Database uncertainty, missing targets,
stale generation/revision/fingerprint, wrong item/version, malformed kinds, or
ambiguous targets fail closed with finite reason codes.

The resolver returns the exact `resolved_catalogue_asset_binding` envelope with
`resolver_authority = canonical_catalogue_asset_binding`. It does not evaluate
policy, mint media capabilities, instantiate a connector/store, open bytes,
write readiness, or expose itself as a route. Delivery remains unmigrated until
a later slice proves parity from canonical policy decision through binding
resolution to the low-level read.

## Compatibility and verification requirements

- Source schema v1-to-v2 upgrade, fresh v2 apply, retry, idempotence, malformed
  marker, drift, lock, exact verification, and pre-apply backup restore are
  covered in fake-database and packaged MySQL/MariaDB rehearsals.
- The four version-1 tables remain byte-for-byte structurally unchanged.
- Registry/configuration tests cover validation, immutable generations,
  transaction rollback, exact revision conflicts, actor rules, and redacted
  descriptors.
- Secret tests cover external-key absence, wrong/old key, nonce uniqueness,
  AEAD tampering, scope mismatch, explicit rotation, revocation, exact CAS, and
  output/log redaction. Tests use injected keys and never repository secrets.
- Resolver tests cover caller-spliced references, wrong item/version/kind,
  missing or double targets, stale revision/fingerprint/source generation,
  target lifecycle, database uncertainty, and exact valid source-object and
  managed-blob envelopes.
- Characterization continues to prove that existing item-version delivery,
  Reader, upload, media capability, Google, LMS/host, queue, activation, and
  upgrade paths do not call the new owners.

## Consequences

P3-01c gains real protected ownership without pretending that a connector or
delivery migration exists. Local-mount and WebDAV slices can add typed handlers
against one registry, and later delivery can consume a binding that cannot be
chosen by the caller.

The explicit schema advances from four to seven tables before any source rows
are written. This is intentional: configuration, credential, and catalogue
association lifecycles are different and should not be collapsed into one
serialized option or observational table.

## Rejected alternatives

- **Put configuration or credentials directly in `catalogue_sources`:** this
  would mix public descriptors, topology, secrets, rotation, and source CAS in
  one row.
- **Use WordPress salts as an encryption key:** salt rotation and authentication
  semantics are not an application secret-key lifecycle, and backups would
  remain operationally ambiguous.
- **Store only an external secret URI:** useful providers can implement the key
  interface later, but a supported self-hosted/container install still needs a
  documented encrypted database fallback with external key material.
- **Reuse `source_objects` as the catalogue relation:** observations do not own
  catalogue semantics and source disappearance must not delete or reinterpret
  items.
- **Reuse or rewrite `item_versions.source_value`:** that would silently change
  current production delivery and make rollback unsafe.
- **Let a resolver accept a nested asset reference from the caller:** a valid
  decision for one item could then be paired with unrelated bytes.
- **Add a browser form first:** a form is not a registry, secret, egress,
  readiness, or durable-job boundary.

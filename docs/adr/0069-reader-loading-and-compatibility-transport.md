# ADR-0069: Reader loading and compatibility transport

Status: Accepted for this bounded implementation; local verification and deployment are separate.
Date: 2026-09-30
Depends on: ADR-0032, ADR-0059

## Decision and scope

Improve the existing PDF/EPUB reader and its existing asset response. This
supersedes ADR-0032's unchanged-reader compatibility restriction only for this
controller's transport. The detached local-private delivery service remains
inert and retains its original transport restrictions. No routes, policy grants,
provider mutations, schema, encryption formats or background workers are added.

The WordPress metadata/content-read boundary and version-scoped capability
remain authoritative. Asset retries obtain fresh authorized metadata, preserve
the current locator, and attempt automatic recovery once per book before offering
manual retry. Private/no-store, no-referrer and nosniff headers apply to full,
partial and unsatisfiable asset responses.

Unencrypted Drive content uses the existing authorized streaming API. Provider
status, content length and range must match the requested representation before
output; reads are at most 1 MiB and streams close after success, failure or client
abort. Local and Drive delivery accept one closed, open-ended or suffix byte
range. Unsupported/malformed and multi-range syntax is ignored with a full 200
response; a valid unsatisfiable range receives 416. Truncation after output starts
terminates the response; it cannot retroactively change the sent status.

Encrypted local and Drive files retain the configured whole-file buffer cap
(default 128 MiB). Before reading and decrypting, account for current PHP memory,
ciphertext copies, plaintext and bounded overhead. Drive ciphertext reads are
bounded by the checked size and validated response; size drift/truncation fails
before decryption. No persistent plaintext cache is introduced. FLG1's existing
whole-object GCM authentication must succeed before any plaintext is sent.
Legacy CBC compatibility reads remain supported and do not gain an authentication
tag. Byte ranges are sliced only after complete successful decryption, so they
save transfer bytes but do not remove the encrypted-file buffering requirement.
Supporting arbitrarily large encrypted files requires a separate format/migration
decision.

## Browser behavior

Load the PDF and EPUB engines separately on demand. EPUB archives are still
fetched whole, but only loaded chapters resolve their manifest assets. Resolve
relative CSS imports and embedded resource references, break import cycles, and
release owned Blob URLs on teardown. An idle task may prepare one next chapter;
new navigation invalidates stale work, and Save-Data/2G connections skip it.
PDF continuous mode windows long-document containers as well as canvases.

EPUB appearance preferences persist in optional browser storage, with validated
values and fallback defaults. These are device/browser preferences, not new
server profile fields. Font binaries remain locally shipped and fetched only
for the selected family. Whole-book text search is explicit, incremental,
cancellable and capped at 200 results; EPUB search reads text without preparing
illustrations or fonts. Scans require a text layer. Explicit jumps retain a
bounded return-position history.

Saved progress and annotations load independently. Annotation reads paginate the
existing API. Progress updates serialize per principal/book, debounce with a
maximum delay, flush on departure/background, and retry when online. Tab-scoped
recovery stores only the latest unsaved locator for the matching principal,
item and version, with a 24-hour freshness bound. Browser shutdown delivery is
best effort; tab recovery is a fallback, not a server durability guarantee.

## Acceptance boundary

Use synthetic local PDF/EPUB fixtures, browser interaction and cancellation tests,
and fake-provider PHP range/decryption/memory tests. Emulated mobile checks do
not establish physical-device support. No live Drive access or production
promotion is implied by acceptance of this decision.

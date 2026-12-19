# ADR-0151: Private PDF staging privacy

- Status: Accepted for this repair; qualification and deployment are recorded separately.
- Date: 2026-10-21
- Extends: ADR-0150 and the existing private PDF import workflow.

## Context

Private PDF import receives plaintext before native processing encrypts the
canonical replacement. A configured generic Drive folder can confer access on
its children. Encryption after upload cannot protect that staging interval.
The existing subtitle/resource archive helpers exclude public and domain grants
but intentionally allow other users and groups; that is insufficient for a
personal private import.

## Decision

Personal PDF staging uses a separate provider entry point, shared by native MCP
and OAuth. It creates an empty opaque `.pdf` placeholder without a configured
parent and requests `ignoreDefaultVisibility=true`. The provider object name
contains no submitted filename. Before opening a resumable PATCH session, the
application verifies the complete current permission list and accepts exactly
one user owner with no additional grants. Unavailable, malformed, empty,
unbounded or shared permission state refuses the session. No configured folder
or pre-existing sharing permission is changed.

Stage replay rechecks the exact retained object's current owner-only permissions
before returning its encrypted session URI or deriving a new local capability.
This applies to older pending stages too. Existing generic uploads and the
separate subtitle/resource archive contracts retain their current behavior.
The native staged row preserves the submitted filename through processing;
the opaque provider filename remains an implementation detail. Filename-based
processing limits receive the same canonical submitted name used by preflight,
and MIME-declared PDFs retain their PDF type even without a filename suffix.

## Limits

Metadata creation, privacy proof, session initialization and the native stage
write are not atomic. A refusal can retain an empty opaque placeholder. This
repair does not authorize provider deletion, inspect or change live folders,
recall previously issued native provider URLs, or undo bytes already uploaded.
The provider owner can subsequently change provider permissions outside the
application; the issuance proof is not a lock against such external changes.
Physical retirement keeps the existing recovery and reference-coordination gate.

Qualification exercises real application code with controlled provider transport.
Live provider acceptance and any existing-storage review remain separate.

## References

- [Drive permission inheritance](https://developers.google.com/workspace/drive/api/guides/manage-sharing).
- [Drive file creation and default visibility](https://developers.google.com/workspace/drive/api/reference/rest/v3/files/create).

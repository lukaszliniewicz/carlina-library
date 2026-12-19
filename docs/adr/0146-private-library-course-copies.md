# ADR-0146: Explicit course copies of personal private documents

- Status: accepted for implementation; deployment is a separate gate
- Date: 2026-10-19
- Extends: ADR-0143; ADR-0145 independent-link admission is unchanged

## Decision

A course manager may explicitly reuse a ready PDF or EPUB from a private Library
work that they own. This creates a course-owned material with its own canonical
version and navigation. The original private item, file version, ownership,
sharing and standalone access remain unchanged. Administrator, editor, token or
recipient read access to another person's work is insufficient for this action.

The course copy follows the saved course access after publication. The authoring
interface explains its audience before adding the copy to the draft, including
the public audience of a public course. Participants receive no access to the
draft or original private version. Ordinary independent Library references retain
their existing Library permissions and cannot gain access through course context.

Library's `Free_Library_Course_Resource_Copy_Service` owns source admission and
staging. `describe_source(item_id, version_ids)` is a read-only, redacted boundary
requiring actual current ownership, independent private structure and canonical
metadata/content authority. `stage_copy(course_id, resource_id, source_item_id,
source_version_id)` borrows the caller's active transaction. It creates a ready
item-less, non-provider-owning reference to the selected exact stored bytes, with
source lineage and a separate finite `lms_resource_copy_claim`. It allocates no
provider object and changes no source row, ACL or visibility.

Completed personal PDFs imported through MCP are eligible too. The importer owns
the read-only completion predicate: it validates its envelope and authority
receipt, exact item marker, current owner, completed attachment and ready private
PDF state. The copy service also applies its normal source-admission checks.
Unfinished or corrupt imports remain excluded. Import metadata stays on the
original and is never inherited by the course copy.

The copy claim identifies contract version, course, resource, source item/version,
copying actor and original source fingerprint. It cannot masquerade as an upload
claim or be adopted by ordinary unattached-file flows. Generic Drive upload
completion rejects copy claims before constructing media services or calling a
provider, including when LMS context is omitted or the copying actor no longer
manages the course. Draft read and download
require the exact current course/version authoring gateway as well as a valid
copy claim. There is no owner or administrator fallback after course authority
has been removed. A finite `authorize_resource_copy` authoring gateway/adapter
operation proves the newly persisted owned resource and current management
authority; Library independently proves private-source ownership. Missing,
unready, incompatible and malformed dependencies fail closed.

Item-less copy reads use a separate `authorize_resource_copy_read` operation,
which proves current working actor authority and the exact surviving owned
resource/main-source relationship. It echoes course, resource and version. A
remaining orphan media source cannot grant access after its resource is removed.
Attached owned delivery retains the existing projection authority.

Before the first publication commits, a manager may validate the newly projected
delivery through the staged copy. This requires an explicit matching course,
the exact owned attachment identity, an immediate ready item-less copy source,
the same immutable bytes and copy claim, and a fresh attachment-bound working
read decision for that stage. The proof grants no participant or anonymous draft
access and does not consult the original private source. Normal published
delivery continues to use the published snapshot authority. The host records the
exact proven delivery version in that snapshot's selected main source; the
working media rows retain their staging version. An ancestor ID does not grant
access to its descendants.

The staged version owns a canonical snapshot of current navigation when available.
Snapshot writing participates in the caller's transaction, preserves canonical
entry identities and navigation kind, and computes the new version fingerprint.
Native PDF outlines are accepted as a finite snapshot kind; ordinary editorial
writer kinds remain unchanged. Neither the original TOC nor an extracted cache
is a durable substitute for that snapshot: original-row deletion may transfer
storage custody while removing the original TOC. Navigation retains its existing
one-hop lineage limit.

The host owns the transaction, placement, explicit command intent, typed source
pin, revision and idempotency receipt. Its create-only `private_library_item_id`
input is accompanied by an exact version and an owned resource with item ID zero.
After Library stages the copy and host pins it, a selected original chapter
is freshly resolved and rebound to the new version. Normal publication then
rebinds that staged selection to the owned delivery version. No raw reader targets
or guessed chapter positions are accepted.

Source item/version locks precede the course revision fence. Resource, copied
version, navigation, typed pin, reading start, single revision advance and receipt
commit together. Failures roll back all new rows; retry returns the original
receipt. Reference/custody safeguards retain shared storage without deleting the
personal source. Detach and withdrawal revoke course delivery through the existing
gateway. No participant ACL synchronization or general grant framework is added.

## Acceptance

Prove source-owner isolation including a foreign-work administrator, finite claim
and dependency refusal, unchanged source privacy, exact storage identity, borrowed
transaction rollback, receipt replay, PDF/EPUB selection rebinding and independent
TOC survival. Check another course manager, another course, draft participants,
public/member/enrollment audiences and removal/withdrawal. Ordinary linked works
keep their existing tests and access rules. Native database, package, browser and
production evidence remain distinct from focused source fixtures.

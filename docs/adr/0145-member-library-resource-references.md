# ADR-0145: Member-only Library references in course resources

- Status: accepted for implementation; deployment is a separate gate
- Date: 2026-10-19
- Extends: ADR-0143 link admission; all other resource contracts remain in force

## Decision

Course resource pickers may offer independently owned Library works whose files
require Library membership. Linking preserves their identity and access settings.
Course enrollment grants no additional Library right. A public course can include
a member-only reference, with its requirement shown before selection; anonymous
course visitors still cannot read that file.

`Free_Library_Document_Resource_Service::describe_linkable_resource()` is the fresh
link-admission boundary for search, resource writes and publication. It requires a
published, listed, public-visibility standalone or linked item with an eligible
primary catalogue type and the current actor's canonical metadata and content-read
permission. Explicit member-only access and member-only installation defaults are
supported. Private, unlisted, draft and owned or ambiguous LMS items remain
ineligible for new independent references, including for editors.

The existing public-index decision and `describe_public_resource()` retain their
strict public behavior. Shared internal eligibility checks keep their structural
and type rules aligned without granting new public-index access. Unknown policy
configuration and unavailable database or authority fail closed.

Link descriptors add `content_access=public|members_only` as current display
metadata. It is neither a writable access setting nor a stored grant. Existing
version-pin, readiness and redaction rules remain authoritative. Reader, contents
and download operations recheck the actual viewer's Library permission. Supplying
an LMS course ID cannot bypass that permission for a standalone or linked source;
the exact course gateway and source readiness are necessary but insufficient.
Owned projections and item-less working uploads retain their existing explicit
LMS authorities.

The host owns the optional cross-plugin call and result validation in its focused
Library resource admission adapter, shared by its picker, CRUD and publication
services. Library owns eligibility and content policy. A selected file is input as
`library_version_id` and stored once in the host's existing ready/default main
media source. Resource, source, revision and receipt writes are atomic. Library
item/version locks precede the course revision fence; current actor admission is
rechecked inside that transaction. No ACL, course participant
list, provider object, schema migration or global visibility setting changes when
an existing work is linked.

## Acceptance

Verify anonymous, authenticated unapproved, approved member and editor admission;
global defaults and item overrides; strict public-method compatibility; fresh
withdrawal and approval revocation; private and owned-source exclusion; and a
course-allowed viewer denied by Library policy even with an exact course/version
context. Native tests use disposable synthetic records and permission callbacks,
without provider downloads. Source, packaged and production results are recorded
separately in the implementation ledger and release receipt.

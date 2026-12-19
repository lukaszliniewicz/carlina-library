# ADR-0143: Course resource documents and version-specific reading starts

- Status: accepted for local implementation; deployment is a separate gate
- Date: 2026-10-19
- Scope: optional LMS integration; standalone Library remains supported

## Context

A course resource is a placement with teaching metadata. Uploading a course handout
must not require an instructor or agent to create and expose a separate catalogue
record. Linking a public Library work must preserve that independent work. A
reading assignment may also start at a selected contents entry of one exact PDF
or EPUB version.

## Decisions

The host owns course structure, resource placement, course access, working revisions,
publication snapshots and agent workflow orchestration. Library owns file versions,
provider bytes, canonical processing, document navigation and reader delivery.
The existing explicit `owned` projection lineage remains the ownership model;
there is no second course-membership list in Library.

Owned attachment metadata and bytes use the course **content** decision. Course
and syllabus overview metadata retain their existing overview decision. Uploaded
materials inherit the saved course access setting, including fully public courses.
Independent public Library works retain their own policy and ownership. Ordinary
catalogue discovery never promotes an owned course handout into a standalone item.
Missing, ambiguous, malformed or unavailable LMS authority fails closed.

An upload begins as an owned working resource plus a staged canonical version.
Its Library item ID may be zero until normal course publication projects it. Both
raw and canonical document bytes use private provider storage; public course access
is mediated by the authenticated/policy-aware delivery boundary. The document-only
processing branch does not write public cover images. Generic uploads and subtitle
archiving retain their existing owners.

`Free_Library_LMS_Document_Upload_Service` owns the document declaration, staging
claim, exact-byte checks, processing marker and replay/reconciliation decisions.
The REST uploads controller supplies a fixed callback adapter and response mapping.
the host's resource upload service owns the cross-system operation journal, while a
separate operation store owns its non-autoloaded options and bounded advisory lock.
No SQL transaction spans provider I/O. CRUD idempotency receipts and the provider
workflow journal have distinct responsibilities. An unknown provider effect cannot
be retried as a new allocation. Cancellation removes a pending placement/reference;
it never deletes provider bytes or a ready/published version.

`Free_Library_Document_Resource_Service::describe_public_resource()` is the public
link-admission boundary. It proves ordinary anonymous content access and canonical
indexability, including fresh policy, before returning a descriptor. An editor's
catalogue privilege is not public-work eligibility. Its
`resolve_projected_version()` method is the sole new source-to-delivery resolver:
exactly one ready, item-scoped candidate with verified source identity is required.
The host delegates new mapping to this method rather than reading Library tables.

`Free_Library_Version_Navigation_Service` owns exact-version authority, native or
curated contents selection, canonical targets and a source-fingerprinted cache.
`Free_Library_PDF_Outline_Extractor` owns the bounded Poppler process and inert XML
parsing. The existing EPUB extractor remains the EPUB parser. The item-file service
owns temporary materialization and cleanup. Read/resolve operations do not fetch
provider bytes or prepare navigation; explicit preparation may do bounded work.
An empty native outline is an honest empty result, not an invented contents list.

A stored reading start records an exact version, contents entry, TOC revision,
source fingerprint, reviewed label and canonical target. Writable input contains
only the four identifiers; callers cannot supply a URL or arbitrary page/href as
an authority. PDF pages are one-based physical positions; labels are separate.
EPUB targets use the canonical package-relative href rules. Starts apply to their
selected version only; other formats keep their whole-document action.

Publication rebinds a working version to its exact promoted delivery version and
stores that assignment in the immutable snapshot. It does not mutate the working
selection. Every owned resource requires the exact projection receipt, including
resources that already have an older Library ID. Missing or ambiguous promotion
blocks publication. Request-time presentation rechecks authority and source bytes.
A retained canonical target may survive a TOC edit with a review signal; a removed,
retargeted or byte-stale assignment loses its reader link and needs review. Downloads
retain their existing authorization. There is no silent fallback to the beginning.

`Free_Library_LMS_Reader_Preview_Service` owns an explicit course-working payload.
The existing reader controller checks this context and exact working authority;
a preview may honestly carry item ID zero. It is private, non-shareable, non-editable
and contains only the selected version. Saved bookmarks, progress and annotations
remain disabled for the working preview. Ordinary owned reader metadata, assets
and available-version listings also require exact published-snapshot membership.
An asset capability cannot widen that authority.

## Interfaces and storage

- Library navigation: `GET /free-library/v1/navigation/versions/{id}`,
  `POST .../{id}/prepare`, `POST .../{id}/resolve`; optional explicit course context.
  These responses are private/no-store even when the contents happen to be public.
- The host exposes manager-only resource CRUD, public-work search, navigation and
  prepare/inspect/complete/cancel upload operations in its course resource family.
  MCP delegates those same operations. Binary transfer uses the returned temporary
  resumable ticket outside JSON; no local path or base64 document enters MCP.
- Reading starts are additive nullable attachment data, copied into publication
  snapshots. Controlled migration proves the column before marking readiness.
  GET/read operations never run DDL. Empty legacy rows remain readable.
- Navigation caches are source-fingerprinted, non-autoloaded server options.
  Private archive folder options and upload journals are server-side configuration
  or recovery state, never public descriptors. Temporary upload URLs stay out of
  normal resource metadata, publication snapshots and logs.

## Ownership and limits

Transport controllers adapt requests. Services own authority and state transitions.
The host frontend keeps pure DTO/projection helpers separate from API transport,
binary transfer, upload-operation state and resource/contents presentation. The
Library reader keeps request context separate from payload admission and saved state.
New work should extend these owners rather than grow legacy controller methods.

This tranche does not introduce per-resource audience overrides, provider deletion,
a general background worker, OCR-generated contents, or automatic translated-reading
alignment. If provider allocation succeeds but saving its ticket fails, the journal
retains an explicit ambiguous allocation; automatic recovery needs a separately
admitted provider lookup/replay contract. Local tests do not establish live OAuth,
provider CORS, deployed migration readiness or production access outcomes.

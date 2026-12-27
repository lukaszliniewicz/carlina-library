# MCP catalogue, navigation and command guidance

## New issues of a periodical

`library_create resource=periodical_issue` adds an issue to a periodical. The
issue takes over the publisher, ISSN, title of the periodical, languages,
categories, tags and access of its periodical, once, and the answer names them in
`taken_over`. It is a draft unless `data.status` is `publish`.

1. Upload the PDF with `library_upload` (`gdrive_upload_url`, send the bytes to
   the address it gives, then `process_gdrive_file`). `staged_file_id` is the
   `version_id` of the issue. Without it the issue has no file.
2. Take volume, number and date from the issue itself, as printed. Never guess
   them. Give the volume, the number or both.
3. Try with `dry_run: true`. It checks everything and writes nothing.
4. Create the issue without `dry_run`. When an answer is lost, repeat the call
   with the same `key`: when the first call made the issue, the same one is
   returned, with `created: false` and without what it took over. If its `status` is `trash`, somebody has thrown it
   away since: ask before you go on.
5. Set the table of contents with `library_toc`.

A call for an issue with a PDF:

```json
{
    "resource": "periodical_issue",
    "data": {
        "periodical_id": 3,
        "key": "open-door-vol2-no3-a1",
        "volume": "2",
        "number": "3",
        "date": "April 1931",
        "version_id": 41,
        "status": "draft"
    }
}
```

Its answer, shortened:

```json
{
    "created": true,
    "issue": {
        "id": 7,
        "title": "The Open Door, Vol. 2, No. 3",
        "status": "draft",
        "url": "https://library.example/item/the-open-door-vol-2-no-3/",
        "edit_url": "https://library.example/edit-item/7?step=details"
    },
    "version_id": 41,
    "taken_over": { "publisher": "Lantern Press", "language_code": "en" },
    "same_number": { "total": 0, "issues": [] }
}
```

`title`, `description`, `publisher`, `issn` and `language_code` can be given
where this issue differs. An issue with the same volume, number and year is
refused with `issue_number_exists`, which lists what is there; send
`allow_same_number: true` only when a second one is meant. `response.mode=compact`
leaves out `taken_over`.

## Library Doctor

`library_get resource=doctor` asks what is missing or does not fit in the
library. It changes nothing and remembers nothing, so what has been put right is
gone from the next answer. It is for editors, and lists only items the caller may
edit. Items that a course owns are left out.

Without `params.check` it answers the number of findings of each check:

```json
{
    "resource": "doctor"
}
```

With it, one page of findings:

```json
{
    "resource": "doctor",
    "params": { "check": "no_cover", "page": 1, "per_page": 50 }
}
```

`params.item` limits the answer to one item and everything below it, and leaves
out the checks about people. `params.drafts=true` also looks at draft and pending
items. `complete: false` means that time ran out before everything was looked at.
`files_as_of` is the date of the last finished look at the stored files; `null`
means there was none, and `file_gone` then counts only files of sources.

The checks are `file_gone`, `no_file`, `file_waiting`, `contents_outdated`,
`file_year`, `same_number`, `same_person`, `no_type`, `no_cover`,
`no_description`, `no_date`, `no_language`, `nobody_named`, `no_publisher`,
`no_number`, `no_contents`, `contents_draft`, `contents_names` and
`unused_person`.

A finding is a question to look into. Read the item (`resource=item_edit`) and
its source, and correct it with the usual tools only if the source says so. Never
merge people because their names are alike (`same_person`), and never make up a
date, publisher, number, description or cover to clear a finding. Something that
is right as it is stays on the list.

## Homepage highlights

Homepage highlights are a small curated registry for the existing catalogue.
They are separate from reader annotations: highlight writes do not add, edit, or
remove item metadata, access grants, reading progress, or annotations. The
registry is disabled by default, uses `carousel` mode with a display limit of 8,
retains at most 100 selections, and presents selections newest-first. The REST
controller and highlight service remain authoritative for current item
eligibility and administrator/editor authorization.

Read the management projection before curating; MCP defaults this read to
`context=edit`, so it remains useful while public display is disabled:

```json
{
    "resource": "highlights"
}
```

Use `params.context="view"` for the public projection and optionally request a
content language. Unsupported query keys are rejected:

```json
{
    "resource": "highlights",
    "params": { "context": "view", "lang": "pl" }
}
```

Add or remove one item through the existing highlight REST command. The item ID
must be a positive integer and the body is exactly `{ "highlighted": boolean }`:

```json
{
    "resource": "item_highlight",
    "id": 42,
    "data": { "highlighted": true }
}
```

To remove it, repeat the command with `"highlighted": false`. Update one or
more display settings with a nonempty partial body; `limit` is bounded from 1
through 24:

```json
{
    "resource": "highlight_settings",
    "data": { "enabled": true, "mode": "cards", "limit": 12 }
}
```

Read `resource=highlights` again after every write. The MCP endpoint requires an
approved WordPress editor or administrator authenticated with an Application
Password or optional MCP Connect OAuth; the highlight REST boundary performs
the operation-specific editor/admin gate.

For example, `library_list` with these arguments:

```json
{
    "resource": "items",
    "filters": { "bibliographic_author_ids": [42] },
    "response": { "mode": "compact", "fields": ["title", "description"] }
}
```

For structured people, change the name components (`honorific_prefix`,
`first_name`, `middle_name`, `last_name_prefix`, `last_name`, `honorific_suffix`).
Omitted or null components are preserved on update; an empty string clears one.
A conflicting `name`-only change returns `rest_author_name_components_required`
(400). Set `is_structured: false` to use a plain name instead. Component updates
refresh the derived name; metadata-only saves preserve the existing name.

Item and author create/update commands accept a Media Library attachment as a
transient image selection and copy it into managed storage. Direct Drive
cover/photo upload actions are retired. PDF preview generation remains a
separate operation.

`library_upload` publishes two exact Google Drive upload-lifecycle branches.
Staging requires
`data.file_name`, `data.file_type`, and positive `data.file_size`. Processing
requires `data.gdrive_id` plus the positive `data.staged_file_id` returned by
staging. The older response aliases remain accepted for compatibility, but
`staged_file_id` is the REST lifecycle identifier and the dedicated private PDF
tool reports the same row as `staged_version_id`.

It also publishes the separate `generate_item_pdf_cover` action for an already
attached, ready Google Drive PDF. Read the editable item first, then supply exact
positive `item_id`, `version_id`, and current `expected_revision`. The operation
downloads at most 100 MiB, decrypts when needed, renders physical page one,
attaches it through the normal item-cover storage boundary, and queues the
existing derivatives. It never replaces any current thumbnail or Open Graph
cover. An exact retry is idempotent only while the version source, persisted
cover tuple, and cover bytes still match its recorded provenance.

### Direct collection membership

Use `library_update resource=collection_membership id=<collection_id>` with
`data.add_item_ids` and/or `data.remove_item_ids`. Each is a list of positive
integer IDs; the combined supplied length is at most 200, lists must not overlap,
and explicit empty lists are valid no-ops. Preview validates intent only; it does
not prove collection authority or changed counts. A filtered collection read is
never a replacement set. The response echoes normalized intent and reports actual
added/removed counts. A post-commit cache failure explicitly identifies committed
membership and includes its receipt; do not treat it as a rolled-back write.

### Item invitation removal

Use `library_delete resource=item_share` with a positive `data.user_id` to remove
one invitation; a canonical positive `params.user_id` is also accepted. Removing
all item invitations requires explicit JSON `data.all_users=true`. Omitted intent
returns 410; malformed or conflicting fields return 400 before deletion. This
removes invitations only, preserving secret links and item metadata. The shared
checked owner locks and reproves the item before mutation. Bulk removal refuses
more than 200 invitations; named removal remains available. Sharing recipients
require a list of at most 200 supplied positive JSON integers, and link actions
require JSON booleans. Scalar/string coercion is retired with 400. Item link
creation reuses an existing link; revocation wins over rotation and creation.
Only actual link changes advance the locked item revision. Unverified session or
completion returns 500 without identity; rollback is reported only after proof.
A failed sharing refresh returns 500 without partial data and does not undo the
preceding mutation. Read the current sharing state before deciding to retry.
An actual item secret-link change likewise requires checked catalogue-cache
refresh; failure returns 500 before the response read and preserves earlier writes.
Full-form `sharing_token` input is retired with 410, including null and empty
values. Use the item-sharing link actions; ordinary metadata saves preserve links.

### Private collection sharing

Use `library_get resource=collection_sharing id=<collection_id>` to read access
settings. The existing `library_create resource=collection_share` command accepts
`data.rotate_token=true` to create or replace a private collection secret link,
and `data.revoke_token=true` to disable it. Both require the existing collection
share permission; both flags require JSON booleans, and revocation wins if both
are true. Named recipients use `data.user_ids`, a list of at most 200 supplied
positive integer IDs before deduplication. String IDs and scalar recipient lists
are rejected. Remove one recipient with `library_delete resource=collection_share`
and `data.user_id` (a canonical positive `params.user_id` is also accepted).
Removing all invitations requires explicit JSON `data.all_users=true`; omitting
the recipient returns 410, and malformed or conflicting intent returns 400.
All-user removal refuses more than 200 invitations; named removal remains usable.
Revoking a link preserves named grants and collection membership. Ordinary
metadata edits do not silently recreate a revoked link. Collection creation and
updates reject every present raw `data.sharing_token` with 410; use the dedicated
link actions. Existing stored tokens and authorized read projections are retained.

A proved sharing commit followed by failed access-detail hydration returns
`collection_sharing_committed_read_failed`/500 with `sharing_committed: true` and
the exact collection ID. Refresh access details before another change; do not
assume that failure means the mutation was rolled back.

Collection credentials inherit read/download access only to published, top-level
private items held **directly** by the collection and owned by its owner. They do
not grant access to private subcollections, another owner's private files,
group-bound collection content, or LMS-owned projections. Existing public access
and independent item grants remain intact. Membership and credentials are checked
again for item and file access, so removing an item, rotating/revoking a token, or
removing a named grant stops that inherited access on subsequent requests.
Tokens belong in URL fragments and request headers, not public metadata or logs.

### Individual collection deletion

`library_delete resource=collection id=<collection_id>` retains the existing
management permission and refuses collections with subcollections. It removes
only the collection, its direct membership pairs and its collection invitations;
items and their grants remain. A proved deletion followed by failed catalogue
cache completion returns `collection_delete_committed_cache_failed`/500 with
`delete_committed: true` and the exact collection ID. Refresh the collection list
before another action. An unconfirmed result does not establish rollback or
authorize an automatic retry.

## Bibliographic translation sources and document selection

Every independently selectable document translation is an ordinary Library item;
this surface manages its bibliographic records, never translation bytes. There
is no translation-generation, file-conversion, or binary-upload bridge here:
document creation stays on the normal item workflow, learner course choices stay
in the existing host MCP course/syllabus payloads, and LMS-managed items stay
fail-closed for writes.

`library_get` with `resource: "bibliography"` returns the item's typed
directed relations (`translation_of`, `edition_of`, `revision_of`,
`excerpt_of`, `adaptation_of`), each with `source_item_id` (`0` for an unknown
or external source, which then requires `source_citation`), an optional
`source_version_id` Library version pin (always `0` for unknown/external
sources, never a provider hash or checksum), `source_scope`
(`full`/`partial`/`unknown`), `scope_note`, and `toc_citation`, plus the actual
document `language_codes` (`[]` means explicitly unknown, never the interface
or course language), resource `provenance`, the current `expected_revision`,
and the discovery-only `translation_group_id`, which never asserts a
directional source. Its compact default keeps exactly `item_id`,
`expected_revision`, `relations`, `provenance`, `language_codes`, and
`translation_group_id`.

`library_get` with `resource: "document_resource"` returns the translation-aware
descriptor for one item: bibliographic title, actual `language_codes`,
`edition_label`, canonical `contributors`, safe public `provenance`, permalink,
a `metadata_only` flag, the selectable `versions` (each with its Library
version ID, language codes, file type, reader/download/external URLs), and
metadata-authorized `related_items` summaries without a recursive graph. Pass
explicit Library version pins as `params.version_ids` (at most 20 exact
positive integers, never guessed) and optionally `params.context` (`view` or
`edit`); an empty pin list discovers the current ready main-document formats,
and metadata-only callers learn no version IDs, counts, or formats. Its compact
default keeps exactly `item_id`, `title`, `language_codes`, `edition_label`,
`contributors`, `provenance`, `permalink`, `metadata_only`, `versions`, and
`related_items`.

Required item, contributor and related-edition query failures return an error;
they do not become empty or partial summaries. Clean absence and policy-denied
related records remain valid omissions.

`library_update` with `resource: "bibliography"` applies a revision-checked
section patch over `PATCH /items/{id}/bibliography`. Always read the
bibliography first and supply the current positive integer `expected_revision`
plus only the sections being changed: an omitted `relations`, `provenance`, or
`language_codes` section is preserved, a supplied `relations` array replaces
the typed edges (an explicit `[]` clears only typed edges, never `reference`
edges), an explicit `provenance` object replaces its section wholesale, and an
explicit language array (including `[]` for explicit unknown) replaces the
stored codes. A revision-only body reads without writing. The source record is
never modified, nothing is published, and translator credits stay on the
existing canonical contributor relations. LMS-managed items are rejected before
any write, exactly like every other item mutation.

To resolve public attribution from a WordPress/host user, call
`library_ensure` with `{"resource":"network_author","id":1093}`. It returns
the user's existing canonical author or creates one (the user is a user of the
companion host plugin when one is installed), and reports same-name custom
profiles without merging them. This author relationship does
not grant LMS access: use the host user as the course manager for editing,
or enrollment and course access settings for learner access.

## Version tables of contents

For books issued in volumes or booklets, first read
`free-library://catalogue/structure-guidance` ([cataloguing guidance](CATALOGUING_GUIDANCE.md)).
Optional TOC entry `kind: "part"` identifies a reviewed published part; omit it
for ordinary chapters. Existing entries without the marker retain their original
canonical representation. Parts, editions and alternative scans are distinct.

Keep source chapter/part numbering in `label`; never add invented sequence
numbers or strip authentic ones. Unnumbered headings remain unnumbered. The
interface supplies no visible list numbers. PDF pages stay in target fields.

`library_toc` owns one reviewable TOC per PDF or EPUB media version. Its `read`
action returns the authorized editable state, including `content_revision`,
draft and published snapshots, extraction warnings, and stale-source flags.
Read first; every write uses the exact returned revision.

For revision/publication checks, add `"response": { "mode": "compact" }` to
`read`. `replace_draft` and `publish` return compact receipts by default; add
`"response": { "mode": "full" }` when the complete resulting tree is needed.
Compact responses retain the revision, state, stale flags, publication
eligibility, snapshot entry counts and draft review warnings, without copying
the trees or source fingerprints. Read defaults to the full editable state for
compatibility. Dry-run previews and errors retain their existing shape.

For an agent-derived PDF outline, replace the complete draft in one call:

```json
{
    "version_id": 926,
    "action": "replace_draft",
    "expected_revision": 0,
    "data": {
        "source_kind": "pdf_agent",
        "entries": [
            {
                "label": "Articles",
                "target": null,
                "children": [
                    {
                        "label": "Religious freedom and international cooperation",
                        "contributors": [{ "name": "Example Author", "role": "author" }],
                        "target": { "type": "pdf", "page": 3, "page_label": "1" }
                    }
                ]
            }
        ],
        "warnings": [
            { "code": "ocr_uncertain", "message": "Review punctuation in the first heading." }
        ]
    }
}
```

PDF pages are one-based physical pages; `page_label` is optional display text.
Entry contributors are display credits with an optional canonical link: legacy
`{ "name": "Example Author", "role": "author" }` remains accepted, and a
contributor may additionally carry `author_id` (an existing canonical Library
author ID) plus an optional entry-specific `display_name`. Responses resolve
linked authors with `author_slug`, `author_name`, and `author_url` without
changing the stored presentation JSON. Linked references are also kept in a
normalized `version_id` + `toc_entry_id` + `author_id` + `role` relation table
(draft and published row sets) so author pages and discovery can query them;
the TOC JSON remains the presentation/source structure and relations are
resynchronized transactionally on draft replace and publish. Allowed roles are
`author`, `editor`, `translator`, `compiler`, `contributor`, and
`corporate_author`. Preserve the
server-returned `toc_…` IDs on subsequent edits so reader deep links stay
stable. The tree is capped at 512 total nodes, depth 8, and 1 MiB of canonical
JSON; a nonempty tree needs at least one navigable target. For example:

```json
{ "name": "Example Author", "role": "author", "author_id": 42, "display_name": "E. Author" }
```

Publishing is a separate explicit action:

```json
{
    "version_id": 926,
    "action": "publish",
    "expected_revision": 1
}
```

EPUB 3 navigation documents are preferred over EPUB 2 NCX during ingestion.
Extraction initializes or refreshes only an untouched EPUB-derived draft and
never auto-publishes, replaces a manual/agent draft, or overwrites a published
snapshot. Editors can correct either format through the same draft workflow.
The public item TOC and native reader navigation use only a current,
fingerprint-matching published snapshot; the reader keeps its existing runtime
PDF-outline/EPUB-navigation fallback when none is published.

### What the entries are, and where else they are printed

A volume of proceedings holds papers, sermons and reports, and another language
edition often holds many of the same. To record that:

1. `library_toc` `{ "action": "read", "version_id": 7 }` gives the entry ids.
2. Give the genres in one call, of up to 500 entries, first as a trial:
   `{ "action": "describe", "version_id": 7, "dry_run": true, "entries": [{ "id": "toc_…", "genre": "address" }] }`.
   Then the same without `dry_run`.
   A heading that is no work is `section`. Leave out what you are not sure of.
3. Find the other volume by the person, since titles differ between languages:
   `library_search` `{ "resource": "contents_entries", "params": { "author_id": 12 } }`.
4. Link the two with `describe`: `"same_as": { "version_id": 9, "entry_id": "toc_…" }`.
   The target must be published and yours to edit. `null` takes an entry out.
5. Check with `{ "action": "contributions", "version_id": 7 }`. Of each entry up to
   five other printings are named; `same_as_more` counts the rest.

These facts are saved at once. They leave the list, its draft and its revision
alone. If you send a changed list back without the ids of its entries, they
become new entries and their facts are lost at the next publication.

## Patch and replacement semantics

Reading-progress responses retain their site-local date strings and include nullable
`updated_at_epoch` (Unix seconds). A null epoch means the stored date cannot be
converted reliably; clients must not assume its raw date string is UTC.

`patch` here means that omitted fields are safely preserved by the underlying handler. It describes update semantics, not the literal HTTP verb; clients continue to call `library_update`. The update tool publishes the same matrix as machine-readable `_meta` under `free-library/patch-support`; the `net.iarf.free-library/patch-support` key remains as a compatibility alias. Each preview repeats the selected capability in `data.patch`.

| `library_update` resource                  | Patch status           | Semantics and safe usage                                                                                                                                                                                                                                                                                                                                                                                                                                  |
| ------------------------------------------ | ---------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `item_patch`                               | **Supported**          | Closed scalar metadata command. Supply the current `expected_revision`; omitted fields and relations are preserved.                                                                                                                                                                                                                                                                                                                                       |
| `item_relations`                           | Explicit command       | One authors/categories/collections family with replace/add/remove semantics and the current revision.                                                                                                                                                                                                                                                                                                                                                     |
| `bibliography`                             | **Supported**          | Section patch over typed translation-source relations, provenance, and language codes. Supply the current `expected_revision` and only changed sections; omitted sections are preserved, a supplied `relations` array replaces the typed edges (never `reference` edges), and an explicit language array (including `[]`) replaces the stored codes. The source record is never modified and nothing is published.                                        |
| `item_activity`                            | Explicit action        | Publish eligible activity without editing metadata; an uncertain outcome is not automatically retryable.                                                                                                                                                                                                                                                                                                                                                  |
| `localization`                             | **Supported**          | Revision-checked partial update of only supplied localized fields; `source_hash` and `expected_revision` are required and the result returns to draft for review.                                                                                                                                                                                                                                                                                      |
| `localization_transition`                  | Not applicable         | Explicit review-state transition; `status` and `expected_revision` (plus the current `source_hash`) are required.                                                                                                                                                                                                                                                                                                                                       |
| `localization_unpublish`                   | Not applicable         | Explicit manager-only unpublish; `expected_revision` is required and the public snapshot is removed.                                                                                                                                                                                                                                                                                                                                                      |
| `media_variant`                            | **Supported**          | Revision-checked metadata patch; only supplied language, role, timeline, label, or primary metadata changes and `expected_revision` is required.                                                                                                                                                                                                                                                                                                        |
| `item_highlight`                           | Not applicable         | Homepage registry membership action; it changes only one curated selection and never item metadata or access.                                                                                                                                                                                                                                                                                                                                           |
| `highlight_settings`                       | **Supported**          | Supply one or more of `enabled`, `mode`, and `limit`; omitted display settings and all curated selections are preserved.                                                                                                                                                                                                                                                                                                                                 |
| `item`                                     | **Unsupported**        | Mixed/full-form update. Omitted bibliographic fields can be cleared or recalculated. Fetch `library_get` with `resource=item_edit`, merge changes, and submit the complete editable payload.                                                                                                                                                                                                                                                              |
| `author`                                   | **Unsupported**        | Full edit-form update. Fetch the author and submit the complete edit payload, including `name`, `entity_type`, and `is_structured`; omitted structure fields are not safely preserved.                                                                                                                                                                                                                                                                    |
| `collection`                               | **Supported**          | Only supplied metadata changes. Every present `item_ids` replacement or raw `sharing_token` input is retired with 410.                                                                                                                                                                                                                                                                                                                                    |
| `collection_membership`                    | **Supported**          | Explicit `add_item_ids`/`remove_item_ids` change only named direct members; omitted and child membership is preserved. At most 200 supplied IDs combined, before deduplication.                                                                                                                                                                                                                                                                           |
| `term`                                     | **Unsupported**        | Full term update. The name is required and omitted fields can receive defaults; submit the complete term representation.                                                                                                                                                                                                                                                                                                                                  |
| `comment`                                  | **Supported**          | Content-only update; `content` is the only mutable field.                                                                                                                                                                                                                                                                                                                                                                                                 |
| `reading_progress`                         | **Supported (upsert)** | Omitted locator/progress values are preserved on an existing row; progress uses two-decimal storage. Execution sets `last_read_at` and `updated_at` to the current site time. Success requires the stored owner/item/version and intended fields to match, including an unchanged omitted locator. A supplied `data.expected_user_id` must be a native positive integer matching the authenticated user; mismatch returns `reader_principal_changed`/403. |
| `annotation`                               | **Supported**          | Only supplied fields change; execution changes `updated_at` when at least one field is updated.                                                                                                                                                                                                                                                                                                                                                           |
| `user_settings`                            | **Supported**          | Only supplied settings change. A profile-visibility change can create or remove a sharing token.                                                                                                                                                                                                                                                                                                                                                          |
| `quick_filters`                            | **Unsupported**        | Replacement operation. `filters`, native-boolean `enabled` and the current `expected_revision` are required. This replaces the complete set; read `quick_filters` first. Optional native-integer `expected_user_id` binds the current principal. Reads and successful writes return schema version 1, a revision, enabled state and ordered filters with string-valued parameter objects.                                                                                                                                                                                                                                                                                                                                                        |
| `item_order`                               | Not applicable         | Batch ordering action.                                                                                                                                                                                                                                                                                                                                                                                                                                    |
| `author_merge`                             | Not applicable         | Irreversible merge of records of one person. Look first (`dry_run` or `library_preview`), show the person what would change, and merge only what somebody has decided, with the `state` of that look as `expected_state`.                                                                                                                                                                                                                                      |
| `terms_bulk`                               | Not applicable         | Bulk term creation workflow.                                                                                                                                                                                                                                                                                                                                                                                                                              |
| `bookmark`                                 | Not applicable         | Explicit desired saved state, separate from revision-bound item commands. Requires positive `id` and exact boolean `data.is_bookmarked`; no query parameters.                                                                                                                                                                                                                                                                                             |
| `moderation_approve` / `moderation_reject` | Not applicable         | Moderation state transitions.                                                                                                                                                                                                                                                                                                                                                                                                                             |
| `comment_approve`                          | Not applicable         | Approves a waiting comment.                                                                                                                                                                                                                                                                                                                                                                                                                               |

`item_order` keeps the generic batch action: `data.items` contains unique positive
`id` values and signed integer `menu_order` values. Missing orders and coercible
booleans or fractions are rejected. Optional `data.parent_id` and each entry's
`expected_menu_order` bind the current parent and prior order. A successful response
adds ordered native `id`, `parent_id`, and `menu_order` tuples verified from storage.
An error may follow a committed change; reload and review before another action.
The existing editor/administrator and Library-writable checks still apply.

Tool contract version 4 makes compact projections the default for read tools
(except `library_get resource=item_edit`), defaults MCP lists to 10 records,
and bounds the response cap across the complete tool result. Version 3 added
`collection_membership`; version 2 replaced `bookmark_toggle` with `bookmark`.
Refresh discovery after a contract change; existing argument names remain
accepted. `response.mode=full` restores the complete REST-shaped read, except
for `library_list resource=items`: the items list route returns the catalogue
card projection in both modes, so read a full item record with
`library_get resource=item`.

Create, delete, and upload variants also report patch as `not_applicable`. Their previews still show the exact resolved request and never execute it.

## Editorial recommendation metadata

Recommendations retain their normal resource type. An administrator can configure editorial authoring and public curator copy on the Library settings page. For `library_create(resource="item")` and `library_update(resource="item")`, supported typed fields are `recommendation_kind` (`community` or `editorial`), `recommendation_provider_name`, `recommendation_provider_url`, and `recommendation_editorial_note`. An editorial selection must also have `is_recommendation=true`. Preserve the current `expected_revision` on updates and use `library_preview` first; preview validates request mapping, not target business rules.

Never write `extra_data.recommendation_v1` directly. This envelope is reserved for the canonical writer and absent from read projections. Ordinary extra_data updates preserve stored provenance. Legacy records default to community regardless of uploader role. Editorial assignment and maintenance require `manage_options` or `free_library_curate_recommendations`, without bypassing item access or LMS ownership. Turning editorial authoring off prevents new selections but leaves existing ones correctly labelled and editable by curators. Read item/edit projections after a mutation to verify `recommendation_kind`, safe provider metadata and unchanged primary resources.

## Contract discovery and exact command fields

External book search defaults to `params.api="auto"`, with bounded transient
retry and first-page fallback. Keep the returned `data.provider` in `params.api`
when paging, and use the selected book's `provider` as the preferred import
`source`. Provider failures are tool errors with REST status 502/503; they are
not successful empty catalogues. See the book-search contract in
[API_REFERENCE.md](../../API_REFERENCE.md#64-searches--digest).

`initialize` and `free-library://catalogue/status` expose the MCP contract version,
deterministic tool-schema hash, and implemented feature flags. These describe the
interface, not a permission grant. Refetch tool definitions or reconnect when the
contract changes; list-change notifications remain disabled.

Keep cached tool definitions scoped to the installation and authentication
context: OAuth tool availability and advertised scopes may differ.

Internal author/user search uses `term`; external book/article search uses
`query`. Taxonomy create/update uses canonical `name`, `description`, and
`parent`. Legacy `term_name`, `term_description`, and `term_parent` aliases remain
accepted when they do not conflict with canonical values.

For type metadata, `media_type`, `logical_archetype`, and `allowed_roles` accept
strings. `allowed_formats` accepts a comma-separated string or an array of
strings. `is_subsidiary` and `show_in_catalogue` accept booleans, integers, or
canonical signed decimal integer strings. Omitted or null values retain the
existing full-form defaults; these routes are not partial updates. Unsupported
representations return 400 before term reads or writes. `type_config` retains
its existing JSON behavior.

For `terms_bulk`, send `data.terms` as a nonempty ordered array of objects with a
string `name` and nonnegative integer `level`. Canonical decimal strings are also
accepted for `level`. All rows are admitted before term reads or writes; malformed
payloads return 400 without inserting a prefix. A later database failure can
still retain earlier additions.

For the bounded item commands, send the exact JSON body documented in the REST
reference as `data`, with the item ID at the top level. Do not supply query
parameters to override command fields. The scalar command supports `title`,
`description`, `date_display`, `date_end`, `publisher`, `container_title`, `identifier_1`,
`identifier_2`, `part_detail_1`, `part_detail_2`, and `extent`, plus the required
positive integer `expected_revision`.

`date_end` accepts a valid ISO day or an unzoned `YYYY-MM-DD HH:MM:SS` date-time
(years 1000–9999; a `T` separator is accepted). A day stores midnight, and an empty
string clears it to SQL NULL. Omission preserves it; patch null is invalid. Endpoint
edits do not recalculate `date_start` or a host course schedule.

```json
{
    "resource": "item_patch",
    "id": 42,
    "data": { "expected_revision": 7, "publisher": "Example Press" },
    "dry_run": true
}
```

Library author ensure serializes canonical mapping by WordPress user identity.
Namesake custom profiles remain separate; conflicting user mappings return an
error. LMS managers use the host's course-authorized search/ensure actions, which
resolve a Library identity before contributor assignment without granting Library
editor privileges or course access.

# Catalogue export contract v1

Format identifier `carlina-library-catalogue`, schema version 1. This document
is the canonical text for the portable catalogue export produced by the Free
Library and consumed by its importer. The JSON Schema beside it
(`catalogue-export-v1.schema.json`) is the machine-checkable subset; where the
two differ, this document holds.

The export is a read-only projection of the catalogue. It never writes a row,
an option, a file under the catalogue roots, or a cache entry.

## 1. Purpose and authority

The export carries the catalogue's bibliographic content and the configuration
needed to present it, in a form another installation can read without the
source database. It is not a backup: internal processing state, credentials,
personal reading data and provider locators are deliberately absent (section
12).

Only an administrator may request it. The REST routes require
`manage_options` after authentication, and the WP-CLI command requires a
current administrator. Scope `all` is the default and includes private, group
and draft records with their access fields. Scope `public` restricts the
catalogue to what an anonymous visitor may discover.

## 2. Format identity and versioning

- `format` is always `carlina-library-catalogue`.
- `schema_version` is `1`. A consumer must refuse a document whose format or
  schema version it does not know; the version changes only for an
  incompatible shape.
- Additive optional fields do not change the version, but every field a v1
  consumer may meet is described here.
- Records are JSON objects. Documents are UTF-8 JSON, and the streamed form is
  one JSON object per line (NDJSON).

## 3. Scope

`scope` is `all` or `public`.

- `all`: every catalogue record in every section, regardless of publication
  state, visibility or group binding. This is the default.
- `public`: the catalogue an anonymous visitor can discover. Item admission
  uses the policy service's anonymous index predicates
  (`Free_Library_Policy_Service::begin_anonymous_index_query()`), the same
  compiled predicates the public catalogue listing uses. A collection is
  admitted when its visibility is `public`, which is exactly the granting
  branch of `Free_Library_Policy_Service::decide_collection_metadata_view()`
  evaluated with principal 0 and no direct-grant query. Item-owned sections
  admit only rows whose owning item is admitted, and collection membership
  only pairs whose collection and item are both admitted. Languages are
  limited to enabled entries. Authors are limited to those an anonymous
  visitor can reach, meaning at least one anonymously discoverable item is
  attributed to them, the same rule as the public author directory and
  profile. Terms remain complete public directory metadata, as do the
  enabled languages.

## 4. Document forms

### 4.1 Manifest

One object:

```json
{
  "format": "carlina-library-catalogue",
  "schema_version": 1,
  "scope": "all",
  "generated_at": "2026-12-19T10:00:00Z",
  "settings": {},
  "sections": [
    { "name": "languages", "record_count": 3, "watermark": "<64 hex>" }
  ],
  "limits": {
    "per_page_default": 100,
    "per_page_max": 500,
    "record_bytes": 2097152,
    "page_bytes": 4194304
  }
}
```

`record_count` is the exact number of records the section will deliver for the
chosen scope, and `watermark` identifies the source state the count was taken
under (section 8). `generated_at` is UTC. `settings` carries the catalogue's
public presentation configuration; in public scope the homepage highlight
selections are filtered through anonymous item admission, and a selection the
anonymous visitor cannot discover is omitted rather than counted.

### 4.2 Page

One object, delivered by the REST page route:

```json
{
  "format": "carlina-library-catalogue",
  "schema_version": 1,
  "scope": "all",
  "section": "items",
  "watermark": "<64 hex>",
  "cursor": null,
  "next_cursor": "eyJ2IjoxfQ",
  "record_count": 2,
  "records": [],
  "page_sha256": "<64 hex>"
}
```

`cursor` is the cursor the page was requested with (null for the first page).
`next_cursor` is opaque and null on the last page. A page holds at most
`per_page` records, and at most 100 for the enriched `items` and `tocs`
sections because one fetch batch must stay bounded; a record that the scope
excludes is skipped without consuming a slot, so a page may hold fewer
records than requested while `next_cursor` is not null. Clients continue until
`next_cursor` is null.

### 4.3 Stream

The streamed form is a sequence of NDJSON lines, each with a `type`:

| `type` | Fields | Meaning |
| --- | --- | --- |
| `manifest` | `manifest` | The manifest object from 4.1, once, first. |
| `section_start` | `section`, `record_count`, `watermark` | One section begins. |
| `record` | `section`, `record`, `record_sha256` | One record, exactly as a page would carry it. |
| `section_end` | `section`, `record_count`, `section_sha256` | One section ends with its delivered count and digest. |
| `end` | `sections`, `record_count`, `document_sha256` | The stream is complete. |

The stream carries the same records as the page form, in the same section
order and with the same per-section ordering. Its digests are defined in
section 9 and are page-boundary independent, so a consumer may reproduce the
same `section_sha256` and `document_sha256` from REST pages.

## 5. Portable identifiers

Records refer to each other through portable identifiers minted from stable
catalogue identity, never through WordPress user identifiers.

| Entity | Identifier |
| --- | --- |
| Language | `language:<language code>` |
| Term | `term:<taxonomy>:<slug>` |
| Author | `author:<slug>` |
| Collection | `collection:<slug>` |
| Item | `item:<slug>` |
| Version | `version:<item slug>:<16 hex>` |
| Table of contents | `toc:<version identifier>` |
| Localisation | `localization:<item slug>:<language code>` |
| Collection membership | `collection_item:<collection slug>:<item slug>` |
| Item relation | `item_relation:<16 hex>` |
| Media reference | `media:<kind>:<16 hex>` |

The 16 hex digits are the leading 16 hex digits of a SHA-256 digest over a
fixed domain-separated tuple:

- version: `free-library/version/v1`, the item slug and the native version
  identifier;
- item relation: `free-library/item-relation/v1`, the parent slug, the child
  slug, the relation type and the native relation identifier;
- media: `free-library/media/v1`, the media kind, the portable identifier of
  the source record and the raw identity (section 10).

A digest collision with a different source row is resolved by appending
`-2`, then `-3`, in delivery order within one page. The digest inputs are
unique per source row (the owner slug plus the native identifier), so this can
happen only through a cryptographic collision; a collision across a page
boundary is not detected, and a consumer that meets a repeated identifier must
treat the export as invalid. A suffix disambiguates the record identifier
only: references minted in other sections keep the unsuffixed base. Slugs are
unique per table, so the slug-based identifiers need no suffix. Identifiers
are opaque: consumers must not parse them.

## 6. Record envelope

Every record has:

```json
{
  "id": "item:some-book",
  "origin": { "id": 42, "created_at": "2026-01-02T03:04:05Z", "modified_at": null }
}
```

- `origin.id` is the native source row identifier, or for a join row the
  joined native identity as a string. It is never a WordPress user identifier.
- `origin.created_at` and `origin.modified_at` are UTC ISO 8601 timestamps or
  null when the source has no such column, stores a zero date, or the stored
  value cannot be converted.
- Boolean source columns become JSON booleans, integer columns JSON integers,
  and nullable text keeps `null` distinct from `""`.

Fields that a section lists as nullable are present with `null` rather than
omitted, so a consumer never guesses between absence and an empty value.
Extension objects whose source is free-form are the exception: unsupported
keys are dropped (section 11).

## 7. Sections

Sections are delivered in this fixed order: `languages`, `terms`, `authors`,
`collections`, `collection_items`, `items`, `item_versions`, `item_relations`,
`tocs`, `localizations`, `media`.

Each section is ordered by its native key (ascending), and the cursor encodes
the last key read.

### 7.1 `languages`

Source: the shared content-language registry.

`id`, `code`, `english_name`, `native_name`, `text_direction`, `enabled`,
`is_default`, `sort_order`, `youtube_code`, `origin`.

### 7.2 `terms`

Source: the terms table. Ordered by `term_id`.

`id`, `taxonomy`, `name`, `slug`, `description`, `parent` (term identifier or
null), `media_type`, `allowed_formats` (decoded JSON or null),
`allowed_roles` (decoded JSON or null), `is_subsidiary`, `show_in_catalogue`,
`logical_archetype`, `origin`.

`type_config` is editor configuration and is not exported.

### 7.3 `authors`

Source: the authors table, with the alias, identifier and former-address tables
read per page. Ordered by `id`.

`id`, `name`, `slug`, `author_type`, `entity_type`, `is_structured`,
`name_parts` (`honorific_prefix`, `first_name`, `middle_name`,
`last_name_prefix`, `last_name`, `honorific_suffix`), `date_of_birth`,
`date_of_death`, `bio`, `overrides` (`bio`, `photo` booleans), `photo` (media
identifier or null), `og_photo` (media identifier or null), `aliases`
(`name`, `type`, in native order), `origin`.

Optional: `certainty` (`printed`, `probable` or `confirmed`: how sure the
catalogue is who this is), `certainty_note`, `identifiers` (object of `viaf`,
`wikidata`, `isni`, `orcid` to value) and `former_slugs` (addresses of records
merged into this one). Public scope leaves out `certainty`, `certainty_note`
and `former_slugs`, and gives `identifiers` only for confirmed people.

`network_user_id` is a WordPress user identifier and is never exported. In
public scope only authors reachable from an anonymously discoverable item are
delivered (section 3).

### 7.4 `collections`

Source: the collections table, joined per page to its parent collection, its
term and its group binding. Ordered by `id`.

`id`, `title`, `slug`, `description`, `display_mode`, `visibility`, `parent`
(collection identifier or null), `term` (term identifier or null),
`group` (`bound` boolean and `origin_id` integer or null, the opaque
BuddyPress group origin identifier), `shared_access_count` (an aggregate
count of grants, never a principal), `origin`.

`author_id` and `sharing_token` are never exported.

### 7.5 `collection_items`

Source: the collection relationship table, joined to both endpoints.
Ordered by `(collection_id, item_id)`; pairs whose endpoints no longer exist
are not catalogue records and are skipped.

`id`, `collection`, `item`, `origin` (`id` is `"<collection>:<item>"`).

### 7.6 `items`

Source: the items table, joined per page to its parent item for a portable
parent reference. Ordered by `id`.

`id`, `title`, `slug`, `description`, `language_code`, `content_revision`,
`parent` (item identifier or null), `translation_group_id` (verbatim),
`date_display`, `date_start`, `date_end`, `status`, `visibility`,
`access_level`, `is_unlisted`, `is_recommendation`, `post_to_activity`,
`menu_order`, `youtube_privacy`, `tags`, `author_text`, `publisher`,
`container_title`, `identifier_1`, `identifier_2`, `part_detail_1`,
`part_detail_2`, `extent`, `thumbnail` (media identifier or null),
`og_image` (media identifier or null), `contributors` (`author` author
identifier or null, `author_origin_id` only when the author row is missing,
`role`, `display_name`, `sort_order`), `terms` (term identifiers in
taxonomy/slug order), `shared_access_count`, `origin`, `rights`.

`rights` is the item's stated reason why it may be offered (ADR-0209), or null:
`basis` (`public_domain`, `own` or `permission`), `from`, `date`, `note`. The
full scope adds `recorded` (`at` and `through`, without the user who stated it);
the public scope never does.

`author_id`, `sharing_token`, `localization_source_hash` and `extra_data`
are never exported.

### 7.7 `item_versions`

Source: the item-versions table, joined to its owning item. Ordered by
`(item_id, id)`. Rows without an owning item are staging records, not
catalogue records, and are skipped.

`id`, `item`, `file_type`, `source_type`, `source_media` (media identifier or
null), `is_encrypted`, `original_filename`, `language_code`, `variant_label`,
`version_role`, `is_primary`, `timeline_group`, `source_version` (version
identifier or null), `readiness_status`, `playback_compatible`,
`provider_managed`, `origin`.

A version that a program made from another one (ADR-0209), and a copy of it,
also has `edition`: `kind` (`text` or `audio`), `source_format` (`pdf` or
`epub`), `source_version` (version identifier or null). Scope `all` adds
`source_hash`, `content_hash`, `size`, `tool`, `tool_version`, `model`,
`voice`, `settings` (an object, cleaned like other free-form values), `made_at`, `brought_at`, `brought_through`,
`published_at` and `published_through`. Who handed it in and who published it
are accounts and are not exported. A version that nobody has published has the
`readiness_status` `waiting`; scope `public` leaves it, its contents list and
its media reference out.

`author_id` and `source_metadata` are never exported.

### 7.8 `item_relations`

Source: the item-relations table, joined to both endpoints. Ordered by `id`.
Relations whose endpoints no longer exist are skipped.

`id`, `parent`, `child`, `relation_type`, `menu_order`, `origin`.

### 7.9 `tocs`

Source: the version-TOC table, joined to the version's item. Ordered by
`version_id`.

`id`, `version`, `content_revision`, `draft`, `published`, `origin`.

`draft` and `published` are each null when absent, otherwise
`entries`, `source_kind`, `source_fingerprint`, `content_hash` and `stamp`,
the record's own timestamp (the stored draft update time for a draft and the
publication time for a publication). In public scope `draft` is always null:
anonymous TOC reads show only the published snapshot. `entries` is the stored
entry tree projected onto the canonical
keys `id`, `label`, `kind`, `contributors`, `target` and `children`. A
contributor keeps `name`, `role` and `display_name`, and its `author_id` is
replaced by the portable author identifier as `author`. A target keeps `type`,
`page`, `page_label` and `href`. `entries` is null when the stored value is
absent or not decodable. `draft_updated_by` and `published_by` are WordPress
user identifiers and are never exported.

`contributions` is present only where an editor has said something about an
exported entry (ADR-0208): a list of `entry_id`, `genre` when given, and `work`
when at least two exported entries are printings of the same work. A `work`
identifier has no record of its own. In public scope only entries of published
snapshots of exported versions count.

### 7.10 `localizations`

Source: the item-localisation table, joined to its item. Ordered by
`(item_id, id)`.

`id`, `item`, `language_code`, `title`, `description`, `workflow_status`,
`source_hash`, `is_stale`, `provenance`, `managed_by`, `content_revision`,
`published_title`, `published_description`, `published_source_hash`,
`published_revision`, `published_at`, `working` (`written_as`,
`unit_hashes`), `published_mode`, `published_unit_hashes`, `origin`.

In public scope only rows with a published revision are delivered, and the
working projection (`title`, `description`, `workflow_status`, `source_hash`,
`is_stale`, `provenance`, `managed_by`, `content_revision`, `working`) is null:
public translation equivalents use only the published fields. In scope `all`
those fields carry the stored working values.

`translator_id`, `reviewer_id`, `published_by`, `published_version_id`,
`external_source_id`, `handed_in` and `returned` are never exported.

### 7.11 `media`

Media are references, not files. The section scans five fixed families in
order: item thumbnails, item Open Graph images, author photos, author Open
Graph photos, and version sources. Within a family it is ordered by the source
row identifier.

`id`, `kind`, `provider` (`local`, `google_drive`, `youtube`, `url` or
`unknown`), `identity_sha256`, `public` (boolean), `public_path` (a relative
public path or null), `public_url` (an absolute public URL or null),
`content_sha256` (reserved, always null in v1), `source` (the portable
identifier of the record that holds the reference), `origin`.

A stored value is public only when it is already a relative path below the
public uploads root, or an absolute URL on this installation's own origin that
points into its public uploads tree. Anything else, including every
provider-held original and every absolute or protected filesystem path, is
exported as `public: false` with no path or URL.

## 8. Watermarks

A watermark is the SHA-256 of the canonical JSON object

```json
{ "count": 12, "scope": "all", "section": "items", "token": "42:2026-01-02 03:04:05" }
```

(keys sorted, no insignificant whitespace) where `count` and `token` come from
one aggregate query over exactly the rows the section may deliver (`COUNT(*)`
and a deterministic maximum expression of the native key and, where the table
has one, the modification timestamp). A page is served only while the current
aggregate still produces the cursor's watermark; otherwise the service returns
`catalogue_export_changed` (409) and the client starts a new export. The
streamed form re-checks each section watermark and record count after the
section and fails without an `end` line when they changed. The watermark
detects insertions, deletions and changes to the newest key or timestamp, not
every in-place edit; record digests (section 9) prove content. A link between
contents entries that is taken away while an export runs can leave a `work` on
one entry only; whoever imports treats such an entry as having none.

## 9. Integrity

- A record line is the canonical JSON encoding of one record: object keys
  sorted bytewise at every level, no insignificant whitespace,
  `JSON_UNESCAPED_SLASHES` and `JSON_UNESCAPED_UNICODE`.
- `record_sha256` is the SHA-256 of that line.
- `page_sha256` is the SHA-256 of the concatenation of the record digests of
  the page, each followed by a newline.
- `section_sha256` is the SHA-256 of the concatenation of the record digests
  of the whole section in delivery order, each followed by a newline. It is
  independent of page boundaries.
- `document_sha256` is the SHA-256 of the concatenation of
  `"<section>:<section_sha256>\n"` for every delivered section in order.
- `generated_at` and the cursors are outside the hashed record lines.

## 10. Media identity

`identity_sha256` is an HMAC-SHA256, keyed with a key derived from the
installation's `wp_salt( 'auth' )` and the fixed label
`free-library/catalogue-export/media/v1`, over
`"free-library/media-identity/v1\n<provider>\n<raw identity>"`, where the raw
identity is the stored relative path, absolute path, URL or provider object
identifier. Media reference identifiers (section 5) use the same key over
their own tuple. It lets a consumer match identical media across records
without learning a value the export does not publish. The references are
stable within one installation and deliberately not comparable across
installations, because each has its own salt. A consumer without the salt
cannot confirm a guessed short identifier or path; the export remains
administrator-only.

## 11. JSON extension filtering

Free-form JSON values that a section does export (settings, term format and
role lists, decoded unit hashes) pass through one recursive filter that drops
object keys naming credentials, principals, provider locators, paths or LMS
state. Dropped keys are not reported individually; the filter's key list is
part of the service and is exercised by its regression test. Lists keep their
order and scalar values are unchanged.

## 12. Never exported

Regardless of scope, section or option, the export never contains:

- configuration secrets: every option the configuration contract classifies
  `server_only_secret`, and every credential in the source registry;
- sharing tokens for items or collections;
- WordPress user identifiers: item, collection and version `author_id`,
  localisation translator, reviewer and publisher identifiers, TOC draft and
  publication actors, highlight curators, and the author `network_user_id`;
- shared-access grants, comments, reading progress, annotations, bookmarks,
  suggestions, share notifications, translation runs, caption, LMS and
  source-boundary state;
- Google Drive identifiers, and absolute or protected filesystem paths;
- the installation context, the Library page identifier, and attachments.

Homepage highlight selections are catalogue configuration and are exported as
item references. A reader's own highlights are personal annotations and are
never exported.

## 13. Bounds and failures

- `per_page` defaults to 100 and is at most 500.
- One record is at most 2 MiB, measured on its canonical record line
  (`catalogue_export_record_too_large`, 413).
- One page is at most 4 MiB, measured on its REST wire encoding with
  WordPress's default JSON flags (`catalogue_export_page_too_large`, 413).
- A cursor is at most 512 bytes and is bound to its section, scope and
  watermark (`catalogue_export_invalid_cursor`, 400).
- The REST routes allow 120 requests per minute per administrator, filterable
  through `free_library_catalogue_export_rate_limit`; a refusal is
  `catalogue_export_rate_limited` (429) with `Retry-After`.

Every refusal is a `WP_Error` with a finite code from this contract:
`catalogue_export_unavailable` (500), `catalogue_export_query_failed` (500),
`catalogue_export_encoding_failed` (500), `catalogue_export_output_failed`
(500, a stream consumer stopped accepting lines),
`catalogue_export_invalid_scope` (400), `catalogue_export_invalid_section`
(400), `catalogue_export_invalid_cursor` (400),
`catalogue_export_invalid_per_page` (400), `catalogue_export_changed` (409),
`catalogue_export_record_too_large` (413), `catalogue_export_page_too_large`
(413), `catalogue_export_rate_limited` (429). Database diagnostics, table
names, paths and stored values never appear in a refusal message.

## 14. Delivery

- REST: `GET /free-library/v1/catalogue/export` returns the manifest and
  `GET /free-library/v1/catalogue/export/{section}` returns one page
  (`scope`, `per_page`, `cursor` query parameters). Responses are private and
  non-cacheable.
- WP-CLI: `wp free-library catalogue-export [--section=<name>]
  [--scope=<scope>] [--output=<path>]` streams the NDJSON form to standard
  output, or to one new private file when `--output` is an absolute path in an
  existing mode-0700 directory owned by the effective user and outside the
  WordPress installation, the plugin and the uploads root. An existing file,
  symlink, unsafe parent or unprotected path is refused. The path itself is
  never printed.

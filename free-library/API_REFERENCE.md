# Carlina Library API & Integration Guide

> **MCP:** Editors and administrators can also use the stateless Streamable HTTP endpoint at `/wp-json/free-library/v1/mcp`. It authenticates with per-user WordPress Application Passwords and exposes the REST capabilities through annotated MCP tools whose read results are compact by default. Mutations support side-effect-free request preview through `library_preview` or `dry_run: true`; partial-update safety varies by resource and is published as tool metadata. See [MCP.md](MCP.md) for setup, validation limits, and the patch/replacement matrix.

## 1. Introduction & Authentication

- **Base URL & Versioning**: `https://library.example.org/wp-json/free-library/v1/`
- **Authentication Methods**:
    - **Cookie/Nonce**: For frontend React components (internal use) using `X-WP-Nonce`.
    - **Application Passwords**: The recommended method for external scripts, cURL, and Python integrations.
    - **OAuth**: Standard WordPress OAuth1/OAuth2 plugins can be used for external client integrations.
- **Response Standards**:
    - **Pagination**: Collection endpoints return standard WordPress headers: `X-WP-Total` (total items) and `X-WP-TotalPages` (total pages).
    - **Error Handling**: Returns standard WP REST API error JSON (`code`, `message`, `data` with HTTP status).

---

# 2. Core Concepts & Data Architecture

Items use generic bibliographic columns and canonical media versions. Retained
compatibility fields have separate conversion and retirement contracts; normal
and editable projections can differ while those conversions remain open.

## 2.1 The Library Item Model & Generic Metadata

The central entity is the **Item** (`wp_free_library_items` table). To optimize database performance and prevent schema bloat across dozens of resource types, the system uses **Generic Columns**. The semantic meaning of these columns changes based on the Item's configured Type.

Ordinary item responses use generic bibliographic keys. Journal titles use
`container_title` in both normal and edit responses. Full saves reject the
retired `article_journal` and `item_article_journal` keys with
`rest_legacy_journal_input` (400), including active nested item payloads;
the response identifies only the finite `field_path`. Empty canonical journal
titles stay empty. Part and page metadata use `part_detail_1`, `part_detail_2`
and `extent`, including nested structure saves. Full saves reject
`periodical_volume`, `periodical_issue`, `periodical_pages`, `book_page_count`,
their `item_*` forms and old child keys `volume`, `issue`, `pages` with
`rest_legacy_part_extent_input` (400). Empty strings clear canonical values;
null or omission retains existing values. Provider search metadata is converted
before an ordinary save. Other retained bibliographic input aliases keep their
separate conversion windows.

ISBNs and ISSNs use `identifier_1`; DOIs use `identifier_2`. Full saves reject
`periodical_issn` and `item_periodical_issn` with `rest_legacy_issn_input` (400),
including active nested payloads. Empty canonical identifiers never revive an
ISSN alias. Full saves also reject `book_isbn` and `item_book_isbn` with
`rest_legacy_isbn_input` (400), including active nested payloads. ISBN responses,
cards, structured data and exports use only the canonical primary identifier.
RIS exports use `SN` for ISBN/ISSN and `DO` for DOI, including book DOIs;
periodicals and whole issues use the `JFULL` record type.

`date_display` retains the supplied precision, including a year, an ISO day or
a human-readable date label. Editor saves and provider imports do not turn a
year into January 1. The existing derived SQL sorting date is separate.

`date_end` is an explicit endpoint in the existing nullable DATETIME field. Supply
a valid `YYYY-MM-DD` day or `YYYY-MM-DD HH:MM:SS` date-time (a `T` separator is also
accepted), with years 1000–9999 and no zone or fractional seconds. A day stores
midnight. An empty string clears it to SQL NULL; omitted or null full-form values
preserve the endpoint. Invalid input returns `rest_invalid_date_end` (400) before
effects. This field neither computes a course schedule nor changes `date_start`.
Full-form saves retain their existing sorting-date and partial-completion behavior.

Full saves accept null or finite scalar values for `publisher`, `container_title`,
`identifier_1`, `identifier_2`, `part_detail_1`, `part_detail_2`, `extent` and
`date_display`. Arrays, objects and non-finite numbers return
`rest_invalid_catalogue_metadata` (400) before effects, with the exact dotted
`field_path`, including active nested children. Nested saves forward the canonical
publisher, container title and identifiers as well as part/extent metadata;
omitted or null values preserve stored values, empty strings clear them, and zero
is retained. `extra_data` remains separate extension data. These checks do not
make a full-form save atomic.

**Standard Generic Field Mapping:**

| Generic JSON / DB Key | Semantic Meaning (Book)      | Semantic Meaning (Article)   | Semantic Meaning (Periodical/Issue) |
| :-------------------- | :--------------------------- | :--------------------------- | :---------------------------------- |
| `identifier_1`        | ISBN                         | ISSN                         | ISSN (Periodical)                   |
| `identifier_2`        | DOI (optional)               | DOI                          | DOI (optional)                      |
| `publisher`           | Publisher                    | Publisher                    | Publisher                           |
| `container_title`     | (Unused)                     | Journal Name                 | (Unused)                            |
| `part_detail_1`       | (Unused)                     | Volume                       | Volume                              |
| `part_detail_2`       | (Unused)                     | Issue                        | Issue                               |
| `extent`              | Page Count                   | Page Range                   | Page Count                          |
| `date_display`        | Publication Date             | Date                         | Publication Date                    |
| `date_start`          | Derived sorting date         | Derived sorting date         | Derived sorting date                |
| `date_end`            | Explicit end date (optional) | Explicit end date (optional) | Explicit end date (optional)        |
| `extra_data`          | JSON (e.g., Edition)         | JSON                         | JSON                                |

---

Recommendation links use current main URL versions. Saved version IDs keep their
source identity: submit a changed URL without reusing the old ID. The editor sends
only its selected URL upsert and no inferred media deletion. For a recommendation,
the first explicitly primary main URL in a successful upsert batch becomes the
primary URL; other main URL primary flags are cleared after the upserts and the
stored result is checked. Old source/version rows remain, and unrelated media,
references and source metadata are preserved. Ordinary items and batches with no
explicit primary keep their existing behavior. A completion failure can retain an
already saved new URL and returns an error; this is not a whole-form transaction.

## 2.2 Logical Archetypes

Every Item must have a **Type** (assigned via the `type` taxonomy). Every Type is strictly bound to a **Logical Archetype** defined in the `Free_Library_Type_Registry`. This dictates validation rules, frontend display, and hierarchical behavior.

### 1. Singular

- **Definition:** A standalone resource (Book, Video, Podcast, Article).
- **Behavior:** Visible in the main catalogue. Requires at least one media asset in the `versions` table (unless it's a metadata-only record).

### 2. Container

- **Definition:** A wrapper that holds other items (Course, Periodical, Series).
- **Behavior:** Does not typically have a primary file download. Its content is dynamically generated from its child items.

### 3. Unit

- **Definition:** A component part of a Container (Session, Issue, Lesson).
- **Behavior:** `is_subsidiary` is true. **Must** have a valid `parent_id`. `is_unlisted` is not forced by the archetype: a direct `POST /items` takes the payload's value (default `0`, or the existing row's on update), while nested structure children and group-collection contributions are created with `is_unlisted=1`. Top-level listings also hide children by default (see `GET /items`). Files uploaded to Units are automatically nested inside the Parent's folder in Google Drive.

### 4. Auxiliary

- **Definition:** Supporting material (Handout, Transcript, Presentation Slides).
- **Behavior:** `is_subsidiary` is true. Cannot exist alone; attaches to Singular or Unit items and appears in the "Downloads & Resources" section.

---

## 2.3 Media Versioning, Roles & Storage

Items are separated from their files. Media is stored in the unified `wp_free_library_item_versions` table. This allows a single Item to have a local PDF, an encrypted Google Drive EPUB, a direct URL, and a VTT Subtitle file—all attached to the same record.

### The `source_type` System

The current compatibility model accepts five source types on items and media
versions:

1. `media_library_id`: a retained WordPress attachment ID. Media Library
   references remain supported and have not been replaced globally.
2. `local_file`: a plugin-managed local reference. Public files may live under
   the WordPress uploads `free-library/` directory; protected references use
   the `protected-local://` scheme and resolve through a configured private root
   outside the WordPress and web-server document roots.
3. `google_drive`: a Google Drive file ID, with optional server-side encryption
   in the existing provider workflow.
4. `url`: an external URL such as a journal or repository link.
5. `youtube`: a YouTube-backed media reference handled by the optional provider.

These values describe the existing compatibility surface, not the future source
registry planned for Phase 3. Protected content must still be delivered through
the authorized Reader/media/download paths; a source value is not an access
grant.

### Version Roles & API Bucketing

In the database, every file has a `version_role`. When you `GET` an item via the API, the Read Service automatically separates the flat versions array into logical buckets for easier frontend rendering:

- `assets`: Current main/dub files or viewable links (`version_role: 'main'` or `'dub'`).
- `subtitles`: VTT files mapped to video players (`version_role: 'subtitle'`).
- `transcripts`: Document-based transcripts (`version_role: 'transcript'`).
- `translations`: Translated documents (`version_role: 'translated_document'`). Recursive child translations also contain transcript versions.

Root `versions` can retain replacement history marked by `superseded_by`; active
role buckets and optional derived `media_tracks` omit that history. An emitted
URL can be unavailable: consume the supplied URL instead of reconstructing one
from a provider locator. Delivery endpoints retain their current policy checks.

The path-free `content_summary` object contains only `readable`, `watchable`,
and `downloadable` booleans. It remains available when content policy withholds
the version buckets so an authorized metadata response can offer an
authentication action without disclosing a version ID, count, filename,
locator, URL, credential, or provider reference.
These are discovery hints, not read-authorization grants.

Ordinary item responses, including recursively returned children, expose the
native boolean `capabilities.read_content`. Use exact `true` to present that
node's content; a missing or malformed flag is unavailable. The root flag reflects
both existing content-policy checkpoints, while children retain their own verdict
and independently authorized outlines. Login state, a parent share link and
`content_summary` cannot substitute for it. This is a response presentation signal,
not a credential or a delivery/write grant: every file or command request still
reauthorizes its current principal and target. Editing projections retain their
separate contract.

_Note: metadata localizations translate the catalogue title and description on
the same item. A book whose publication itself is translated is a separate
sibling item, linked through `translation_group_id` and returned in the
`sibling_translations` array._

---

## 2.4 The Author Model

Authors are canonical Library records (`wp_free_library_authors`), separate from WordPress-user ownership. Profiles support structured names and item-specific credits.

- **Custom vs. linked profiles:** `author_type` can be `custom` (Library only) or `network` (linked to a WordPress `network_user_id`). BuddyPress presentation is optional; a neutral installation does not require BuddyPress or the host.
- **Structured Data:** Can accept plain string names, OR structured data (`first_name`, `last_name`, `honorific_prefix`) for strict bibliographical sorting.
- **Relationships & Pseudonyms:** The `wp_free_library_item_author_relationships` pivot table links Authors to Items. It supports specific `author_role`s (Author, Editor, Speaker) and an item-specific `display_name` (allowing "J.K. Rowling" to be credited as "Robert Galbraith" on a specific book without creating a second profile).

**A name becomes a person.** An item can be saved with an author given by
`name` and no `author_id`:

- exactly one person has this name: that person;
- several have it: `409 author_name_ambiguous` with `data.name` and
  `data.people` (`id`, `name`, `slug`; empty for anybody who is not an editor),
  before anything is written. Send the
  `author_id` of the one who is meant. Drafts made from sources or lists and
  the private PDF import take the oldest record instead;
- nobody has it and exactly one person is also known by it: that person, with
  the name as given as the printed name of this credit unless a
  `display_name` was sent;
- otherwise a new person.

Editable item reads (`GET /items/{id}?context=edit`) expose each contributor's
canonical Library `id`, relationship `role`, and exact nullable `display_name`.
A null, empty string, `"0"`, or literal backslash is preserved in that edit field;
rendering a default name is a presentation concern. Existing contributors save
through `author_id`, `role`, and `display_name`, without replaying shared-profile
fields. New by-name profiles retain their separate existing admission. The writer
still owns role/text normalization and authorization.

The same read, and only that one, says where the item's files and details came
from (agents get it through `library_get resource=item_edit`). Each version has
`origin` and the item has `details_origin`: a record, or `null` when there is none
or the records cannot be read. Public reads, lists, the trash, exports and the
`version` that `POST /source-links/copy` answers do not carry them. Records cannot
be changed; a save that sends these keys back ignores them.

```json
{
    "route": "upload",
    "place": "",
    "name": "scan 12 (final).pdf",
    "by": { "id": 3, "name": "Ada" },
    "at": "2026-12-25T18:00:00Z",
    "found_later": false,
    "size": 123,
    "content_hash": "sha256:…",
    "drive": { "name": "…", "uploaded_as": "…", "created": "…" },
    "folder": "…",
    "fields": { "title": "opf" },
    "lookups": [{ "provider": "crossref", "at": "…" }]
}
```

- `route` is `upload`, `agent`, `drive`, `source` or `list`, and empty when the record was made later (`found_later`).
- `place` is the label the source had; it is empty for `drive` and `list`.
- `name` is the name the file came with, as it was; for details from a list, the name of the list's file.
- `by` is `null` when nobody is known; its `name` is empty when the account is gone.
- `size`, `content_hash` (`sha256:` or `xxh128:`), `drive`, `folder`, `modified`, `fields`, `lookups` and `stored_hash` appear only when known.
  `fields` says for each detail where it came from (`file_name`, `opf`, `pdf_info`, `catalogue`, `lookup`, `agent` or `entered`).

In editable item reads, a version with `source_type` `source_object` also has
`file_state`: `there`, `gone` (the file is missing or its source was removed) or
`changed` (it waits for a review). Other reads do not have the field.

For item saves, omit `authors` to retain existing relationships or supply an empty
array to clear them. A present family must be an array of contributor objects;
`null`, malformed rows and noncanonical IDs are rejected before persistence.
Member recommendations retain only the allowed identity, plain name, role and
printed credit; shared profile fields remain editor-owned.

---

## 2.5 Hierarchical Structure (Nested Payloads)

The `Free_Library_Structure_Service` allows you to create or update massive hierarchical trees (like an entire Course with Sessions, Videos, and Handouts) in a **single API call**.

When sending data to `POST /items` or `PUT /items/{id}`, you can include child items in specific arrays. The service processes them recursively, assigns parent IDs, and automatically structures the nested folders in Google Drive.

- **`structure` Array:** Used for **Unit** archetypes (e.g., Course -> Sessions).
- **`auxiliary` Array:** Used for **Auxiliary** archetypes (e.g., Session -> Handouts).
- **`references` Array:** Explicitly replaces the complete ordered reference family; `[]` clears it. Other relation families remain separate.
- **`reference_additions` Array:** Ensures selected existing items are referenced without replacing current edges. Supply at most 500 positive integer IDs or canonical decimal strings; duplicates are normalized in first-seen order. Targets already referenced cause no new edge. Other targets append after current reference order, preserving existing row identities, duplicates and opaque metadata.

Reference additions are root-payload only, including a separately edited child's
own item request. Do not combine them with `references` or place them in recursive
child payloads. Invalid, mixed or oversized input returns
`rest_invalid_item_reference_additions` (400) with `field_path` before effects.
Existing member/group hardening and target-existence checks remain unchanged;
linkage grants no read permission.

The edit response does not provide a complete reference family, and ordinary
reference presentation is visibility-filtered. An editor adding reused items
therefore sends only `reference_additions`; an ordinary metadata save omits both
fields. Do not infer an empty replacement from omitted or filtered data.
The addition operation uses the existing transaction/savepoint owner and verifies
its new stored tuples. A repeated target creates no duplicate edge, but full-form
saves may still advance revisions or retain earlier effects; this is no whole-form
transaction or general request-idempotency guarantee.

### Example Hierarchical Payload

```json
{
    "title": "History 101",
    "type_slug": "course",
    "structure": [
        {
            "title": "Week 1: Ancient Greece",
            "type_slug": "session",
            "date_display": "2023-09-01",
            "versions": [
                {
                    "file_type": "mp4",
                    "source_type": "google_drive",
                    "source_value": "1A2B3C...",
                    "version_role": "main",
                    "is_primary": true
                }
            ],
            "auxiliary": [
                {
                    "title": "Plato Reading",
                    "type_slug": "handout",
                    "source_type": "url",
                    "source_value": "https://example.com/plato.pdf"
                }
            ]
        }
    ],
    "references": [105, 204] // IDs of pre-existing standard books required for this course
}
```

### 2.6 Privacy & Sharing

Items and Collections support granular visibility controls to allow for private curation and collaborative sharing.

- **Visibility Types**:
    - `public`: Visible to all users in the main catalogue and search results (subject to `access_level` for file downloads).
    - `private`: Hidden from the main catalogue and search. Only accessible by the owner, explicitly shared users, or via a secret link.
- **Access Methods**:
    - **Ownership**: `author_id` identifies the WordPress-user owner. Ownership remains subject to current workflow and delegated-source authority.
    - **Share links**: a link of its own for one published item, a collection or a bookmark list, with a last day, that can be ended (see [Share links](#share-links)). Its token starts `fl_` and is read from the `X-Free-Library-Share-Token` header only.
    - **Earlier secret links**: Send `X-Free-Library-Share-Token`; the `share_token` query parameter is also accepted. They are made only on request through the `/share` routes, and ordinary reads do not carry them. Exact private-item tokens can permit content access. Public-item membership restrictions and delegated LMS authority still apply. Collection-token inheritance is limited to eligible top-level private items, not nested children.
    - **User Sharing**: Specific users can be granted view access via the sharing endpoints, which stores relationships in the `shared_access` table.
- **Profile Privacy**: Users can set their entire Library Profile to `private` via `/users/me/settings`. When private, their bookmarks and contributions are only visible to themselves or via a profile-level `share_token`.

---

# 3. Data Dictionary

## 3.1 Item Object (Read Response)

The `Item` is the primary resource. The schema below represents the heavily formatted object returned by `GET /items/{id}` via the `Free_Library_Item_Read_Service`.

Use generic metadata and current role buckets. Read-only response mirrors remain
for compatibility; media writes use canonical `versions` rather than flat mirrors.
Sharing tokens are omitted from non-editor projections. Provider locators are not
delivery fallbacks.

```json
{
    "id": 101,
    "parent_id": 0,
    "title": "Moby Dick",
    "description": "<p>Call me Ishmael...</p>",
    "slug": "moby-dick",
    "permalink": "https://library.example.org/library/item/moby-dick",
    "status": "publish",

    // -- Classification --
    "terms": {
        "type": [{ "term_id": 5, "name": "Book", "slug": "book" }],
        "content_category": [{ "term_id": 12, "name": "Fiction", "slug": "fiction" }]
    },
    "tags": "whales, sea, classics",

    // -- Generic Metadata (Mappings vary by Type) --
    "identifier_1": "978-0142437247", // e.g., ISBN or ISSN
    "identifier_2": "", // e.g., DOI
    "publisher": "Harper & Brothers", // Bibliographic publisher
    "container_title": "", // e.g., Journal Name or Conference
    "part_detail_1": "", // e.g., Volume
    "part_detail_2": "", // e.g., Issue
    "extent": "635", // e.g., Pages or Duration
    "date_display": "1851-10-18", // Human-readable date

    // -- Custom / Extended Fields --
    "extra_data": {
        "edition": "First Edition",
        "illustrator": "Rockwell Kent"
    },

    // -- Authorship --
    "item_author": "Herman Melville", // Denormalized string for quick display
    "authors_full": [
        // Relational Author Profiles
        {
            "id": 50,
            "name": "Herman Melville",
            "display_name": "Herman Melville",
            "role": "author",
            "author_type": "custom",
            "is_structured": true,
            "first_name": "Herman",
            "last_name": "Melville",
            "permalink": "https://library.example.org/library/author/herman-melville",
            "photo_url": "https://library.example.org/media/example-author.jpg"
        }
    ],

    // -- Bucketed Media & Files (From unified versions table) --
    "thumbnail_url": "https://library.example.org/media/example-cover.jpg",
    "source_url": "https://library.example.org/media/example.pdf", // Read-only primary-file mirror

    "assets": [
        // Current main/dub files
        {
            "id": 202,
            "version_role": "main",
            "file_type": "pdf",
            "source_type": "media_library_id",
            "source_value": "42", // Storage reference, for someone who can edit the item; "" for other readers (a YouTube id or outside link is kept). An unencrypted Drive or unprotected local file is still delivered by its direct address in `url`
            "url": "https://library.example.org/media/example.pdf", // Calculated direct download/view link
            "language_code": "en",
            "is_primary": true,
            "is_encrypted": false,
            "readiness_status": "ready",
            "playback_compatible": false
        }
    ],
    "subtitles": [], // .vtt files (version_role: subtitle)
    "transcripts": [], // Document transcripts (version_role: transcript)
    "translations": [], // Translated documents (version_role: translated_document)
    "content_summary": {
        // Path-free hints; present even when protected buckets are empty
        "readable": true,
        "watchable": false,
        "downloadable": true
    },

    "capabilities": { "read_content": true, "edit": false, "delete": false, "share": false },

    // -- Sibling Translations --
    "translation_group_id": "550e8400-e29b-41d4-a716-446655440000",
    "sibling_translations": [
        // Links to entirely separate Item records
        {
            "id": 105,
            "slug": "moby-dick-es",
            "title": "Moby Dick (Spanish)",
            "language_code": "es",
            "permalink": "https://library.example.org/library/item/moby-dick-es"
        }
    ],

    // -- Hierarchy & Relationships (Recursive) --
    "structure": [], // Array of Unit/Container Item Objects (e.g. Sessions)
    "auxiliary": [], // Array of Auxiliary Item Objects (e.g. Handouts)
    "references": [], // Array of linked standalone Items (Reading list)

    // -- Settings --
    "is_recommendation": false,
    "is_unlisted": false,
    "access_level": "default",
    "visibility": "public" // 'public' or 'private'
}
```

---

## 3.2 Write Payload & Staged Files (POST/PUT)

When writing data, the `Free_Library_Item_Write_Service` allows you to send data in a single, deeply nested payload.

**Staged Files & Claiming:**
When you upload a file via the API (see Scenario B), the system creates a "Staged" version record (`item_id = 0`). To attach that file to your new item, you simply pass the `id` of the staged version in the `versions` array.

```json
{
    "title": "Introduction to Philosophy",
    "type_slug": "course",
    "description": "Course overview.",
    "status": "publish",
    "date_display": "2024-01-15",
    "date_end": "2024-05-15", // Explicit course endpoint; publisher is independent

    // Tagging
    "item_taxonomies": {
        "free_library_type": 10,
        "free_library_content_category": [14, 15]
    },

    // Claiming a staged media file as the main asset
    "versions": [
        {
            "id": 450, // The ID of the staged file returned from the upload endpoint
            "is_primary": true,
            "version_role": "main"
        },
        {
            // Creating a URL link directly (no staged file required)
            "source_type": "url",
            "source_value": "https://example.com/syllabus",
            "file_type": "url",
            "version_role": "main"
        }
    ],

    // Linking an existing author
    "authors": [{ "author_id": 55, "role": "instructor" }],

    // Creating Hierarchical Children simultaneously
    "structure": [
        {
            "title": "Week 1: Socrates",
            "type_slug": "session",
            "date_display": "2024-01-22",
            "versions": [
                { "id": 451, "is_primary": true } // Claiming a staged video file
            ],
            "auxiliary": [
                {
                    "title": "Socrates Reading Guide",
                    "type_slug": "handout",
                    "versions": [{ "id": 452 }] // Claiming a staged PDF
                }
            ]
        }
    ],

    // Linking pre-existing books in the library as required reading
    "references": [101, 102]
}
```

---

### 3.3: The Author Object (Read & Write)

The `wp_free_library_authors` table supports highly structured bibliographical data, BuddyPress synchronization, and manual overrides.

**Endpoint:** `/authors` (GET, POST), `/authors/{slug}` (GET, PUT),
`/authors/ensure-network-user/{user_id}` (POST)

Author creation, updates, merges, and deletion require a current Library
editor/administrator and repeat that check inside the mutation callback.
Canonical host-user resolution additionally accepts an exact allow from the
versioned LMS author-identity gateway for the current actor and optional
`course_id` (zero for a new course, positive for an existing managed course).
Missing or unhealthy LMS authority grants no fallback. Library editors retain
their normal ensure authority on neutral installations. Public author reads remain limited to profiles attached
to publicly discoverable standalone/linked Library items, as a credit on the
item or as a person named in its published contents list, and expose only
presentation fields. `public_item_count` counts credited items only. The list's
`search` looks at names and aliases. `context=directory` gives fewer fields and adds `works`, the
number of works that the reader finds of each person, by credit or by a chapter; `orderby=works` puts those
with most of them first (`name` is the default). A person without a credited item needs a
biography or two contents entries to be in the sitemap; otherwise their page
asks not to be indexed.

**How sure we are, and identifiers.** Each person has a `certainty`
(`printed`: nobody has looked; `probable`; `confirmed`), an optional
`certainty_note` of at most 2,000 characters and at most one identifier each of
`viaf`, `wikidata`, `isni` and `orcid`.

- Editors get `certainty`, `certainty_note` and `identifiers` (an object,
  scheme to value, `{}` when none) from `GET /authors/{slug}?context=edit` and
  from the list, which also takes `certainty=printed|probable|confirmed`.
- `POST` and `PUT` take the three. Omitted ones stay as they are.
  `identifiers` is the whole set: a scheme left out is removed. Bare values or
  their web addresses are accepted; ISNI and ORCID check digits are verified.
  A wrong value is refused with `author_identifier_invalid` (400, with
  `data.scheme`).
- Everybody else gets `identifiers: [{scheme, value, url}]`, filled only for a
  confirmed person, and never the certainty or note. The same addresses appear
  as `sameAs` in the structured data of the person's page.
- `POST /authors` without `id` or `slug` always makes a new record. When a
  person has that name already it answers 409 `author_name_exists` with
  `data.people` (`id`, `name`, `slug`), unless `allow_same_name` is true.

**Credits.** An author read alone carries `photo_credit` and `bio_credit` for everybody, `null` unless the photograph or
the text was taken from Wikimedia (ADR-0228).

**Former addresses.** After a merge or a corrected name, `GET /authors/{old slug}` answers with the
remaining person, and `/author/{old slug}` redirects permanently. Both follow
the same rules of who may see the person.

Use `POST /authors/ensure-network-user/{user_id}` when starting from a
WordPress/host user. It idempotently resolves or creates that user's
canonical Library author (the user is a user of the companion host plugin
when one is installed) and reports same-name custom authors
without merging them. This controls public attribution only; it does not grant
LMS editing or learner access.

```json
{
    "id": 50,
    "name": "Dr. Jane Goodall", // Fallback/Display string
    "slug": "jane-goodall",
    "author_type": "custom", // 'network' (WP User) or 'custom' (Standalone)

    // -- BuddyPress Sync & Overrides --
    "network_user_id": 12, // WP User ID (Syncs Avatar and xProfile Bio automatically)
    "override_bio": false, // If true, ignores BP Bio and uses the "bio" field below
    "override_photo": true, // If true, ignores BP Avatar and uses the uploaded photo path

    // -- Media & Content --
    "bio": "<p>Primatologist...</p>", // Used if custom or override_bio is true
    "photo_url": "https://library.example.org/media/example-profile.jpg", // From local photo_path or an optional linked-profile avatar
    "photo_path": "free-library/authors/50_jane-goodall/photo.jpg", // New Local Storage path

    // -- Structured Bibliographical Data --
    "entity_type": "person", // 'person' or 'corporate' (e.g., "World Health Organization")
    "is_structured": true, // Tells the frontend/API to use the parsed fields below
    "honorific_prefix": "Dr.",
    "first_name": "Jane",
    "middle_name": "",
    "last_name_prefix": "", // e.g., "van", "de"
    "last_name": "Goodall",
    "honorific_suffix": "DBE",
    "date_of_birth": "1934", // YYYY or YYYY-MM-DD
    "date_of_death": "",

    // -- Aliases (Read/Write) --
    "aliases": [{ "name": "Baroness Jane van Lawick-Goodall", "type": "former_name" }]
}
```

_Agentic Tip for Authors:_ If an AI agent or script is passing author data to the `POST /items` payload, it only strictly requires the `name`. However, passing `"is_structured": true` along with `first_name` and `last_name` ensures correct A-Z sorting in the library catalogue.

---

# 4. Workflows: Order of Operations for Media & Files

Because WordPress servers often have strict PHP upload limits (e.g., 2MB - 50MB) and execution timeouts, this API uses a **"Smart Upload Routing"** system.

Before attaching a file to an Item, you must create a **Staged Version Record** (`file_id`). The sequence to get that `file_id` changes based on your file.

### Workflow A: Small Files & Local Storage (The Standard Route)

_Use for: PDFs, EPUBs, Documents under your server's upload limit._

1.  **Upload to Server:**
    - **Request:** `POST /uploads/file` (Multipart form-data)
    - **Action:** The server receives the file, checks if it should be encrypted, encrypts it via OpenSSL if needed, generates JPG preview covers (if PDF), saves it as a private file where new files are stored (`visibility` matters only on a server without a private folder), and creates a Staged Version.
    - **Response:** Includes `file_id`, `original_filename`, canonical `library_version_id`/`library_version`, and generated previews (`id`, `path`, `url`) when available.
2.  **Attach to Item:**
    - **Request:** `POST /items`
    - **Payload:** Pass the staged ID into the versions array: `"versions": [{ "id": 450, "is_primary": true }]`.

### Workflow B: Large Files (Direct-to-Google Drive)

_Use for: Large PDFs, ZIPs, or when `gdrive_only_uploads` is strictly enforced in settings._

Because the file is too large for the WP server, the client sends the bytes directly to Google, but the WP server still needs to process it (encrypt it, generate covers) afterward.

1.  **Get Google Session URL:**
    - **Request:** `POST /uploads/gdrive-url`
    - **Payload:** `{ "file_name": "large-book.pdf", "file_type": "application/pdf", "file_size": 150000000 }`
    - **Response:** Includes `upload_url`, `gdrive_id`, `staged_file_id`, and the canonical version envelope. Retain the staged ID for completion. The file lies in the Library's closed folder in Drive and is handed out only by the Library; `500` `gdrive_error` if somebody shared that folder.
2.  **Upload Bytes to Google:**
    - **Request:** `PUT {upload_url}` (Direct to Google from client)
    - **Response:** Google returns a JSON object containing the `id` (e.g., `1A2B3C`).
3.  **Process the Staged Version on WP Server:**
    - **Request:** `POST /uploads/process-gdrive-file`
    - **Payload:** `{ "gdrive_id": "1A2B3C", "staged_file_id": 451, "auto_select_cover": true }`
    - **Action:** The server validates the exact staged row and provider reference, processes/encrypts the file when required, generates available covers, and commits the same staged version. Replaced originals remain subject to the durable cleanup/reference policy; processing does not promise physical deletion.
    - **Response:** Includes matching `file_id`/`staged_file_id`, the canonical version envelope, and available preview or thumbnail fields. Generic completion reports `cleanup_pending`; deferred reference coordination reports `true` without scheduling an immediate retry. LMS claim completion uses its own receipt.
4.  **Attach to Item:**
    - **Request:** `POST /items`
    - **Payload:** `"versions": [{ "id": 451 }]`, and optionally `"thumbnail_path": "..."` to claim the generated cover.

### Workflow C: Video Files (Direct-to-YouTube)

_Use for: Event Recordings, Course Sessions, Documentaries._

YouTube streams are canonical video versions. Ordinary item saves use the `versions` array; root `youtube_id` and `item_youtube_id` inputs are retired. Subtitle synchronization rereads canonical video versions.

1.  **Get YouTube Session URL:**
    - **Request:** `POST /uploads/youtube-url`
    - **Payload:** `{ "title": "Session 1", "privacy_status": "unlisted" }`
    - **Response:** `{ "upload_url": "https://googleapis.com/upload/youtube/v3/..." }`
2.  **Upload Bytes to YouTube:**
    - **Request:** `PUT {upload_url}`
    - **Response:** Google returns the YouTube Video ID (e.g., `dQw4w9WgXcQ`).
3.  **Attach the canonical video version:**
    - **Request:** `POST /items` or `PUT /items/{id}` under the operation's current authority and revision rules.
    - **Payload:** Use a canonical `versions` entry with `file_type: "video"`, `source_type: "youtube"`, the exact provider ID in `source_value`, and the intended `version_role`, language and primary selection. Preserve an existing version ID when updating it. LMS working-media uploads retain their separate host preflight and staged completion authority.

### Workflow D: Subtitles & Translations (The Sync Flow)

_Use for: VTT caption files for videos, or PDF translated editions._

An explicit subtitle save with an eligible canonical YouTube stream can trigger the asynchronous Cron Job (`free_library_sync_youtube_subtitles_action`) to push that VTT file directly into the YouTube Player's caption tracks.

1.  **Upload VTT File:**
    - **Request:** `POST /uploads/file` (Small enough to go via local server).
    - **Response:** `{ "file_id": 452 }`
2.  **Attach to Item with Specific Role:**
    - **Request:** `PUT /items/{id}`
    - **Payload:** You must specify `version_role` and `language_code`.
        ```json
        {
            "versions": [
                {
                    "id": 452,
                    "version_role": "subtitle",
                    "language_code": "es"
                }
            ]
        }
        ```
    - **Result:** The Item Write Service retains explicit subtitle triggers and detects canonical primary-source changes independently of the compatibility column; the worker rereads canonical versions.

### Workflow E: Author Photo Selection

Select an image attachment from the WordPress Media Library, or upload one there
with the installation's existing WordPress permissions. Send its positive ID as
transient `photo_id` when creating/updating the author, for example:

```json
{ "name": "Jane Goodall", "photo_id": 123, "override_photo": true }
```

The service validates the attachment and copies it to the owned author folder,
then persists canonical `photo_path`/`og_photo_path`. An existing distinct Open
Graph image is retained. `photo_id` is a new-selection input, not a stored image
marker. Supplied canonical paths retain their ownership guards; an arbitrary
`temp/` substring is not a general upload/claim workflow.

Metadata-only author saves skip image-storage initialization and folder lookup.
Photo, alias or action failures may follow a committed primary update; reread the
profile before retrying an uncertain save.

# 5. Agentic Use: Automation & Function Calling

The agent surface is the MCP endpoint at `/wp-json/free-library/v1/mcp`; see [MCP.md](MCP.md) for its tools, resources and prompts. The server exposes `library_get`, `library_list`, `library_search`, `library_create`, `library_update`, `library_delete`, `library_ensure`, `library_upload`, `library_toc`, `library_shortcode`, `library_preview`, `library_private_pdf_import`, `library_translation_runs` and `library_translation_review`. Each tool takes one flat envelope with a `resource` (or `action`) discriminator plus optional `id`, `slug`, `taxonomy`, `params` and `data`, and delegates to the REST routes in section 6, which remain authoritative for validation, permissions and side effects. The MCP schemas are published by the server itself (`tools/list`); this guide does not restate them.

This section previously sketched per-entity function schemas that the server never exposed. Use the tools above instead; they are the one agent surface.

---

# 6. API Reference (Endpoint Details)

Base path: `/wp-json/free-library/v1`

## Route index

Every route the plugin registers under `free-library/v1`, grouped by area, with
the methods each path accepts and who may call it. The detailed sections that
follow keep the payload and policy notes. `{name}` stands for a named URL
capture; the registered pattern is a regular expression for that segment.
`{type}` on downloads is `item`, `translation` or `version`, `{profile}` is
`thumbnail` or `og`, and `{section}` is one of the catalogue export sections.

"Anyone" means the route has no permission gate of its own; its handler still
applies the item, content or language policy. "Signed-in users" is the route
gate; a handler may require more. Methods are expanded from the WordPress
registration: `EDITABLE` is `POST, PUT, PATCH`.

### Comments and moderation

| Methods                    | Path                                   | Who may call it                                                                    |
| -------------------------- | -------------------------------------- | ---------------------------------------------------------------------------------- |
| `GET, POST`                | `/comments`                            | Anyone the item policy allows (GET); Signed-in users the item policy allows (POST) |
| `POST, PUT, PATCH, DELETE` | `/comments/{id}`                       | The comment owner or an editor/administrator                                       |
| `POST`                     | `/comments/{id}/approve`               | An editor/administrator                                                            |
| `POST`                     | `/moderation/submissions/{id}/approve` | Editors or administrators                                                          |
| `POST`                     | `/moderation/submissions/{id}/reject`  | Editors or administrators                                                          |

### Search and import

| Methods | Path                     | Who may call it |
| ------- | ------------------------ | --------------- |
| `GET`   | `/searches/authors`      | Signed-in users |
| `GET`   | `/searches/users`        | Signed-in users |
| `GET`   | `/searches/items`        | Signed-in users |
| `GET`   | `/searches/books`        | Signed-in users |
| `POST`  | `/searches/books/import` | Signed-in users |
| `GET`   | `/searches/articles`     | Signed-in users |
| `GET`   | `/digest`                | Signed-in users |

### Languages, localizations and media variants

| Methods                 | Path                                              | Who may call it                                                                                               |
| ----------------------- | ------------------------------------------------- | ------------------------------------------------------------------------------------------------------------- |
| `GET, POST`             | `/languages`                                      | Anyone, once the language registry is ready (GET); Administrators, once the language registry is ready (POST) |
| `POST, PUT, PATCH`      | `/languages/{language}`                           | Administrators, once the language registry is ready                                                           |
| `GET, POST`             | `/items/{id}/localizations`                       | Anyone the item policy allows, when enabled (GET); Item editors, when enabled (POST)                          |
| `GET, POST, PUT, PATCH` | `/items/{id}/localizations/{language}`            | Anyone the item policy allows, when enabled (GET); Item editors, when enabled (POST, PUT, PATCH)              |
| `POST`                  | `/items/{id}/localizations/{language}/transition` | Item editors, when enabled                                                                                    |
| `POST`                  | `/items/{id}/localizations/{language}/unpublish`  | Item editors with publish authority                                                                           |
| `GET`                   | `/items/{id}/media-variants`                      | Anyone the item policy allows, when enabled                                                                   |
| `POST, PUT, PATCH`      | `/items/{id}/media-variants/{version_id}`         | Item editors, when enabled                                                                                    |

### Authors and taxonomies

| Methods                         | Path                                     | Who may call it                                                    |
| ------------------------------- | ---------------------------------------- | ------------------------------------------------------------------ |
| `GET, POST`                     | `/authors`                               | Anyone (GET); Editors or administrators (POST)                     |
| `POST`                          | `/authors/merge`                         | Editors or administrators                                          |
| `POST`                          | `/authors/ensure-network-user/{user_id}` | Editors or administrators, or an LMS author-identity allow         |
| `POST`                          | `/authors/{slug}/aliases`                | Editors or administrators                                          |
| `GET, POST, PUT, PATCH, DELETE` | `/authors/{slug}`                        | Anyone (GET); Editors or administrators (POST, PUT, PATCH, DELETE) |
| `POST, DELETE`                  | `/authors/{id}/lookup`                   | Editors or administrators                                          |
| `POST`                          | `/authors/{id}/lookup/take`              | Editors or administrators                                          |
| `GET, POST`                     | `/people-lookup`                         | Editors or administrators (GET); Administrators (POST)              |
| `GET`                           | `/speech-models`                         | Administrators                                                     |
| `POST, DELETE`                  | `/speech-models/{id}`                    | Administrators                                                     |
| `POST`                          | `/speech`                                | Signed in, in a browser                                            |
| `GET, PUT, DELETE`              | `/speech-service`                        | Administrators, in a browser                                       |
| `GET`                           | `/taxonomies`                            | Anyone                                                             |
| `GET, POST`                     | `/taxonomies/{taxonomy}/terms`           | Anyone (GET); Editors or administrators (POST)                     |
| `POST, PUT, PATCH, DELETE`      | `/taxonomies/{taxonomy}/terms/{id}`      | Editors or administrators                                          |
| `POST`                          | `/taxonomies/{taxonomy}/bulk-add`        | Editors or administrators                                          |

### Collections

| Methods                         | Path                          | Who may call it                                                                                                 |
| ------------------------------- | ----------------------------- | --------------------------------------------------------------------------------------------------------------- |
| `GET, POST`                     | `/collections`                | Anyone (GET); Collection managers, or a signed-in user creating a private collection (POST)                     |
| `GET, POST, PUT, PATCH, DELETE` | `/collections/{id}`           | Anyone (GET); Collection managers, or a signed-in user creating a private collection (POST, PUT, PATCH, DELETE) |
| `PATCH`                         | `/collections/{id}/items`     | Signed-in users                                                                                                 |
| `GET, POST, DELETE`             | `/collections/{id}/share`     | Users who may share the collection                                                                              |
| `GET`                           | `/collections/shared-with-me` | Signed-in users                                                                                                 |
| `GET`                           | `/collections/slug/{slug}`    | Anyone                                                                                                          |

### Items

| Methods                         | Path                              | Who may call it                                                                    |
| ------------------------------- | --------------------------------- | ---------------------------------------------------------------------------------- |
| `GET`                           | `/items/{id}/outline`             | Anyone                                                                             |
| `GET, POST`                     | `/items`                          | Anyone (GET); Editors or administrators, or a member allowed by the request (POST) |
| `GET`                           | `/items/facets`                   | Anyone                                                                             |
| `GET, POST, PUT, PATCH, DELETE` | `/items/{id}`                     | Anyone (GET); Item editors (POST, PUT, PATCH, DELETE)                              |
| `GET, PUT`                      | `/items/{id}/audience`            | Whoever may edit the item, where people have books of their own                    |
| `GET, POST, DELETE`             | `/items/{id}/share`               | Users who may share the item                                                       |
| `POST`                          | `/items/bulk-update`              | Editors or administrators                                                          |
| `POST`                          | `/items/reorder`                  | Editors or administrators                                                          |
| `GET, POST`                     | `/items/settings/quick-filters`   | Anyone (GET); Editors or administrators (POST)                                     |
| `GET`                           | `/items/shared-with-me`           | Signed-in users                                                                    |
| `GET`                           | `/items/slug/{slug}`              | Anyone                                                                             |
| `POST`                          | `/items/{id}/relations`           | Item editors                                                                       |
| `POST`                          | `/items/{id}/activity`            | Item editors                                                                       |
| `POST`                          | `/items/{id}/files/rename`        | Item editors                                                                       |
| `POST`                          | `/items/{id}/files/replace-pdf`   | Item editors                                                                       |
| `POST`                          | `/items/{id}/files/rollback-pdf`  | Item editors                                                                       |
| `POST`                          | `/items/{id}/files/attach-epub`   | Item editors                                                                       |
| `GET, POST`                     | `/items/{id}/files/trash`         | Item editors                                                                       |
| `POST`                          | `/items/{id}/files/restore`       | Item editors                                                                       |
| `POST`                          | `/items/{id}/files/purge`         | Item editors                                                                       |
| `POST`                          | `/items/{id}/files/replace-epub`  | Item editors                                                                       |
| `POST`                          | `/items/{id}/files/rollback-epub` | Item editors                                                                       |
| `POST`                          | `/items/{id}/files/withdraw`      | Item editors                                                                       |
| `POST`                          | `/items/{id}/files/reinstate`     | Item editors                                                                       |
| `GET, POST`                     | `/items/{id}/details`             | Item editors                                                                       |
| `POST`                          | `/items/{id}/details/lookup`      | Item editors                                                                       |

### Reader and reading

| Methods                    | Path                       | Who may call it                             |
| -------------------------- | -------------------------- | ------------------------------------------- |
| `GET`                      | `/reader/versions/{id}`    | Anyone                                      |
| `GET`                      | `/reader/assets/{id}`      | Anyone                                      |
| `GET, POST, PUT, PATCH`    | `/reader/progress`         | Signed-in users                             |
| `GET, POST`                | `/reader/annotations`      | Signed-in users                             |
| `POST, PUT, PATCH, DELETE` | `/reader/annotations/{id}` | Signed-in users                             |
| `GET, POST`                | `/reading-apps`            | Approved members, while reading apps are on |
| `DELETE`                   | `/reading-apps/{id}`       | Approved members, their own apps            |

### User profile and bookmarks

| Methods     | Path                            | Who may call it |
| ----------- | ------------------------------- | --------------- |
| `GET`       | `/users/{id}/bookmarks`         | Anyone          |
| `PUT`       | `/users/me/bookmarks/{item_id}` | Signed-in users |
| `GET`       | `/users/me/ratings`             | Signed-in users |
| `PUT`       | `/users/me/ratings/{item_id}`   | Signed-in users |
| `GET, POST` | `/users/me/settings`            | Signed-in users |

### Media, uploads and downloads

| Methods        | Path                                | Who may call it                      |
| -------------- | ----------------------------------- | ------------------------------------ |
| `GET`          | `/downloads/{type}/{id}/link`       | Signed-in users who may download now |
| `GET, HEAD`    | `/downloads/{type}/{id}`            | Anyone with current content access   |
| `POST`         | `/uploads/file`                     | Signed-in users                      |
| `DELETE`       | `/uploads/staged-file/{id}`         | Signed-in users                      |
| `POST`         | `/uploads/gdrive-url`               | Signed-in users                      |
| `POST`         | `/uploads/gdrive-adopt`             | Signed-in users                      |
| `POST`         | `/uploads/youtube-url`              | Signed-in users                      |
| `POST`         | `/uploads/youtube-link`             | Signed-in users                      |
| `POST`         | `/uploads/provider-claim`           | Signed-in users                      |
| `POST, DELETE` | `/uploads/previews`                 | Signed-in users                      |
| `POST`         | `/uploads/process-gdrive-file`      | Signed-in users                      |
| `POST`         | `/uploads/item-pdf-cover`           | Item editors                         |
| `GET`          | `/media/items/{id}/cover/{profile}` | Anyone                               |
| `PUT`          | `/uploads/delegated/{upload_id}`    | A valid delegated-upload capability  |
| `POST`         | `/uploads/sent-files`               | Agents for users who may upload      |
| `PUT`          | `/uploads/sent-files/{id}`          | Whoever has the address              |

### Setup and settings

| Methods     | Path                                         | Who may call it |
| ----------- | -------------------------------------------- | --------------- |
| `GET, PUT`  | `/setup/state`                               | Administrators  |
| `GET, PUT`  | `/setup/presentation`                        | Administrators  |
| `GET`       | `/setup/presets`                             | Administrators  |
| `POST`      | `/setup/exposure-preview`                    | Administrators  |
| `GET`       | `/setup/catalogue-page-candidates`           | Administrators  |
| `GET`       | `/setup/role-capability-candidates`          | Administrators  |
| `GET`       | `/setup/adoption`                            | Administrators  |
| `POST`      | `/setup/adoption/preview`                    | Administrators  |
| `POST`      | `/setup/adoption/confirm`                    | Administrators  |
| `POST`      | `/setup/adoption/apply-visibility`           | Administrators  |
| `POST`      | `/setup/adoption/rollback-visibility`        | Administrators  |
| `POST`      | `/setup/adoption/prepare-catalogue-page`     | Administrators  |
| `POST`      | `/setup/adoption/prepare-role-capabilities`  | Administrators  |
| `POST`      | `/setup/adoption/apply-role-capabilities`    | Administrators  |
| `POST`      | `/setup/adoption/rollback-role-capabilities` | Administrators  |
| `POST`      | `/setup/adoption/abandon`                    | Administrators  |
| `POST`      | `/setup/adoption/apply-catalogue-page`       | Administrators  |
| `POST`      | `/setup/adoption/rollback-catalogue-page`    | Administrators  |
| `POST`      | `/setup/adoption/archive-drifted`            | Administrators  |
| `POST`      | `/setup/adoption/finalize`                   | Administrators  |
| `POST`      | `/setup/adoption/resume-visibility`          | Administrators  |
| `POST`      | `/setup/adoption/resume-catalogue-page`      | Administrators  |
| `POST`      | `/setup/adoption/resume-role-capabilities`   | Administrators  |
| `GET, POST` | `/setup/run`                                 | Administrators  |
| `GET, POST` | `/settings`                                  | Administrators  |
| `POST`      | `/settings/google`                           | Administrators  |
| `POST`      | `/settings/encryption-key`                   | Administrators  |

### Tables of contents and navigation

| Methods                 | Path                                | Who may call it                        |
| ----------------------- | ----------------------------------- | -------------------------------------- |
| `GET`                   | `/tocs/entries`                     | Anyone                                 |
| `GET`                   | `/tocs/versions/{id}`               | Anyone                                 |
| `GET, POST, PUT, PATCH` | `/tocs/versions/{id}/contributions` | Users who may edit the item version    |
| `POST, PUT, PATCH`      | `/tocs/versions/{id}/draft`         | Users who may edit the item version    |
| `POST`                  | `/tocs/versions/{id}/publish`       | Users who may edit the item version    |
| `GET`                   | `/navigation/versions/{id}`         | Callers the version service authorises |
| `POST`                  | `/navigation/versions/{id}/prepare` | Callers the version service authorises |
| `POST`                  | `/navigation/versions/{id}/resolve` | Callers the version service authorises |

### Highlights

| Methods | Path                    | Who may call it                           |
| ------- | ----------------------- | ----------------------------------------- |
| `GET`   | `/highlights`           | Anyone                                    |
| `POST`  | `/highlights/settings`  | Signed-in users who may manage highlights |
| `POST`  | `/items/{id}/highlight` | Signed-in users who may manage highlights |

### Issues of periodicals

| Methods | Path                         | Who may call it                                        |
| ------- | ---------------------------- | ------------------------------------------------------ |
| `GET`   | `/items/{id}/issue-defaults` | Editors and administrators who may edit the periodical |
| `POST`  | `/items/{id}/issues`         | Editors and administrators who may edit the periodical |

A visitor gets 401 `rest_not_logged_in`, and somebody who is not an editor 403 `issue_forbidden`, also for a periodical of their own. An editor who may not edit the periodical is told that there is none (404). An item that takes no issues, or that a course owns, answers 409 `issue_parent_not_periodical`; a failed read is 503. Answers are `private, no-store`.

`GET /items/{id}/issue-defaults` takes `volume`, `number`, `date` and `except`, all optional. It answers with `periodical` (`id`, `title`), `defaults` (`publisher`, `identifier_1`, `container_title`, `language_code`, `language_codes`, `tags`, `categories`, `visibility`, `access_level`, `is_unlisted`), `suggested_title` and `same_number` (`total` and at most five `issues`, each with `id`, `title`, `status`, `url` and `edit_url`; private issues of other people are counted and not named).

`POST /items/{id}/issues` adds an issue once. Its JSON body takes these keys and no others:

| Key                                  | Meaning                                                                                                             |
| ------------------------------------ | ------------------------------------------------------------------------------------------------------------------- |
| `key`                                | Required: 16 to 128 characters of `A-Za-z0-9._:-`. The same key gives the same issue, also after a failure half way |
| `date`                               | Required: the date as printed, such as `April 1931`                                                                 |
| `volume`, `number`                   | At least one                                                                                                        |
| `title`                              | Otherwise the suggested title                                                                                       |
| `description`                        | HTML, as for an item                                                                                                |
| `publisher`, `issn`, `language_code` | Instead of what the periodical has                                                                                  |
| `status`                             | `draft` (default) or `publish`                                                                                      |
| `version_id`                         | An uploaded file that belongs to no item yet (`staged_file_id`)                                                     |
| `allow_same_number`                  | Add the issue although the number is there already                                                                  |
| `dry_run`                            | Check everything and write nothing                                                                                  |

It answers 201 with `created`, `issue`, `version_id`, `taken_over` and `same_number`; 200 with `created: false` and `taken_over: null` where the key made the issue already (`issue.status` is `trash` when somebody has thrown it away since); and 200 with `dry_run: true` for a dry run. It refuses with 409 `issue_number_exists` (with `same_number`) and 409 `issue_key_reused`. 503 `issue_incomplete` names the item that is not complete: repeat the call with the same key.

### Sources

Folders the library reads: on its own server, on a Nextcloud or another WebDAV server, or in a bucket of S3-compatible storage; and imported catalogue files. Answers name a server folder by its root alias and never carry a server path, a password or a token; all of them are `private, no-store`. "Source managers" hold `free_library_manage_sources` or `manage_options`. While any source belongs to somebody, only administrators look after sources; the folders view still serves everybody's sources to source managers and a person's own sources to that person (ADR-0227).

| Methods             | Path                                | Who may call it                                       |
| ------------------- | ----------------------------------- | ----------------------------------------------------- |
| `GET, POST`         | `/sources`                          | Source managers (GET); Administrators (POST)          |
| `POST`              | `/sources/setup`                    | Administrators                                        |
| `GET`               | `/sources/folders`                  | Administrators                                        |
| `POST`              | `/sources/{uuid}/scan`              | Source managers                                       |
| `POST`              | `/sources/{uuid}/cancel`            | Source managers                                       |
| `POST`              | `/sources/{uuid}/pause`             | Source managers                                       |
| `POST`              | `/sources/{uuid}/resume`            | Source managers                                       |
| `POST`              | `/sources/{uuid}/lookups`           | Source managers                                       |
| `PUT`               | `/sources/{uuid}/owner`             | Administrators                                        |
| `POST`              | `/sources/{uuid}/schedule`          | Source managers                                       |
| `POST`              | `/sources/{uuid}/confirm-absent`    | Source managers                                       |
| `POST`              | `/sources/{uuid}/reconnect`         | Administrators                                        |
| `POST`              | `/sources/connections`              | Administrators                                        |
| `GET, DELETE`       | `/sources/connections/{id}`         | Administrators; the person who started the connection |
| `GET`               | `/sources/connections/{id}/folders` | Administrators; the person who started the connection |
| `POST`              | `/sources/imports/files`            | Administrators                                        |
| `POST, DELETE`      | `/sources/imports/files/{upload}`   | Administrators                                        |
| `POST`              | `/sources/uploads`                  | Administrators                                        |
| `GET, PUT, POST`    | `/sources/{uuid}/upload`            | Administrators                                        |
| `POST`              | `/sources/imports`                  | Administrators                                        |
| `DELETE`            | `/sources/{uuid}`                   | Administrators                                        |
| `GET`               | `/sources/{uuid}/removal`           | Administrators                                        |
| `GET, POST, DELETE` | `/sources/{uuid}/copying`           | Administrators                                        |
| `GET`               | `/source-proposals`                 | Source managers                                       |
| `POST`              | `/source-proposals/decide`          | Source managers                                       |
| `POST`              | `/source-proposals/{uuid}`          | Source managers                                       |
| `POST`              | `/source-proposals/merge`           | Source managers                                       |
| `POST`              | `/source-proposals/{uuid}/split`    | Source managers                                       |
| `GET`               | `/source-proposals/{uuid}/cover`    | Source managers                                       |
| `GET`               | `/source-proposals/{uuid}/pages/{page}` | Source managers                                       |
| `GET`               | `/source-folders`                   | Source managers for everybody's sources; owners for their own |
| `GET, POST`         | `/source-checks`                    | Source managers                                       |
| `GET`               | `/source-checks/preview`            | Source managers                                       |
| `GET`               | `/source-checks/{run}`              | Source managers                                       |
| `POST`              | `/source-checks/{run}/claim`        | Source managers                                       |
| `POST`              | `/source-checks/{run}/submit`       | Source managers                                       |
| `POST`              | `/source-checks/{run}/release`      | Source managers                                       |
| `POST`              | `/source-checks/{run}/undo`         | Source managers                                       |
| `GET`               | `/source-links`                     | Source managers                                       |
| `POST`              | `/source-links/accept`              | Source managers                                       |
| `POST`              | `/source-links/copy`                | Whoever may edit the item and its files               |

- `GET /sources` answers `{ setup, can_add, roots, refused, sources, without_source, connect: { ready, reason } }`; when books of one's own are kept, an administrator also gets `owners`: up to 100 accounts that may own, `{ id, name }`, by name. `without_source` is the number of items with a file whose source was removed. `connect.reason` is `null`, or `no_key`, `invalid_key` or `no_curl` when this server cannot connect to another one. `setup` is `ready`, `needs_setup`, `needs_upgrade` or `unavailable`; unless it is `ready`, the lists are empty.
- A source is `{ source_id, label, owner, kind, place, enabled, reachable, answer, service, lookups, every, next_scan, activity: { state, found, reason }, last_scan, files: { waiting, analysed, unsupported, failed }, copying, proposals: { new_work, known_work, new_version, duplicate_file, other_format, deferred, accepted, applied, withdrawing, folders_waiting }, links: { gone, changed, unseen }, import }`. `new_work` and `new_version` leave out works whose files are all in formats the Library does not take; `other_format` counts those. `activity.state` is `never_scanned`, `scanning` (with `found`), `analysing`, `grouping`, `creating` (drafts are being made; `found` is the works left), `taking_back` (likewise), `idle` or `failed` (with `reason`: `stalled` or `scan_stopped`). `last_scan` is `null` or `{ scan_ref, finished_at, files, problems }`. `links.gone` and `links.changed` count the linked files that are missing or wait for a review. `links.unseen` counts files that the last completed scan did not find and that are not marked missing; it is `0` while a scan, analysis or reconciliation of the source is waiting or running. `grouping` also covers reconciliation. Times are ISO 8601 in UTC.
- `owner` is `null` when the source is everybody's, or `{ id, name }` of the account it belongs to, with `name` `""` when the account is gone. `import` is `null` except for a catalogue file (below). `kind` is `local_mount` with `place` `{ alias, folder }`, `webdav` with `place` `{ server, account, folder }`, `s3` with `place` `{ server, bucket, folder }`, or `gdrive` with `place` `{ server, account, folder }`. `place` is `null` for a source whose configuration cannot be read; `reachable` is then `false`. `service` is `nextcloud`, `webdav`, `s3` or `gdrive` for a connected source and `null` for a server folder.
- `answer` says how the source last answered: `ready`, `missing` (the folder is not there), `refused` (the login is not accepted) or `unreachable`. For a connected source it is what the last job found, or `null`; listing sources asks no server anything. `reachable` is `false` only for `missing`, `refused` and `unreachable`.
- `POST /sources/connections` takes `{ url }` to start a Nextcloud login and answers `{ id, state: "waiting", login_url, expires_at }`; the person grants access at `login_url`. With `{ url, login, password }` (a WebDAV address, or a Nextcloud with an app password) the login is tried at once and the answer is `{ id, state: "connected", server, service }`. A connection is kept for twenty minutes, encrypted, for the person who started it.
- For a bucket, `POST /sources/connections` takes `{ url, bucket, access_key, secret, region }` (`region` may be left out) and answers `{ id, state: "connected", server, service: "s3", bucket }`; a status check answers the same. The secret and the access key are never answered. Folders, adding and reconnecting work as below; reconnecting takes another key for the same endpoint and bucket, and the folder chooser says `more` after five pages of a level.
- For Google Drive, `POST /sources/connections` takes `{ service: "gdrive" }` and answers `{ id, state: "connected", server, service: "gdrive", account }`. It uses the connection that the library has for uploads. A folder has to be chosen (`source_whole_drive`), and such a source is not reconnected: its connection is made again in the settings.
- Connecting a bucket can also refuse with `source_connection_` and `bucket_incomplete`, `bucket_address_invalid`, `bucket_name_invalid`, `keys_invalid`, `region_invalid` (400), `no_bucket` (404), `key_unknown`, `secret_wrong`, `list_denied`, `read_denied`, `key_refused`, `wrong_region`, `clock_wrong`, `not_s3`, `bucket_no_ranges` or `other_bucket` (409).
- `GET /sources/connections/{id}` answers `{ id, state }` with `state` `waiting`, `connected` (with `server` and `service`) or `expired` (also for an unknown id). While waiting it asks the Nextcloud at most every two seconds. An error with `source_connection_no_answer` or `source_connection_busy` keeps the connection; ask again.
- `GET /sources/connections/{id}/folders?folder=` answers `{ folder, blocked, parent, folders: [ { name, folder, blocked } ], more }`, at most 1,000 folders. `blocked` is `null` or `{ reason, label }` with `reason` `is_source`, `contains_source`, `inside_source`, `uploads` where the Library keeps its own files or, at the top of a Google Drive, `whole_drive`.
- `DELETE /sources/connections/{id}` forgets a connection, deletes the app password a Nextcloud login made and answers `{ deleted: true }`.
- `POST /sources` with `{ connection, folder, label, owner }` adds a folder of a connection; leave `folder` out for everything the account sees and `owner` out or `0` for everybody's. `owner` must be an account that may keep books of one's own, else it refuses with `400 source_owner`. `POST /sources/{uuid}/reconnect` takes `{ connection }` for the same server and account and replaces the password; what was found and linked stays. Both answer with the source.
- Connecting refuses with `source_connection_` and `incomplete`, `no_key`, `invalid_key`, `no_curl`, `address_invalid`, `not_https`, `private_address`, `no_answer`, `busy`, `not_nextcloud`, `other_address`, `not_webdav`, `credentials_invalid`, `login_refused`, `no_ranges`, `expired` (410), `waiting`, `not_kept`, `folder_missing`, `folder_unreadable`, `other_account`, `drive_off` or `drive_refused`. A scan of a connected source can answer `source_credential_missing` or `source_key_unavailable`. Each message says what to do.
- `POST /sources` takes `{ alias, folder, label, owner }` for a server folder; leave `folder` out for the whole root and `owner` out or `0` for everybody's. `PUT /sources/{uuid}/owner` takes `{ owner }` (an account, or `0` for everybody's) and answers with the source; a source whose works have come cannot change owner (`409 source_owner_fixed`), unless its owner account is gone or the owner stays as it is. It and the five actions answer with the source.
- `POST /sources/setup` takes `{ "confirm": true }`, creates or upgrades the source tables and answers like `GET /sources`.
- `GET /sources/folders?alias=&folder=` answers `{ alias, folder, blocked, parent, folders: [ { name, folder, has_children, blocked } ], more }`, one level, at most 500 folders. `blocked` is `null` or `{ reason, label }` with `reason` `is_source`, `contains_source`, `inside_source` or `nextcloud_data`.
- After a scan, files that are gone are marked missing. A moved file (the same content elsewhere in the source) is followed. Where more than a fifth of a source, more than 50 files or everything would be marked, nothing is, and `unseen` shows the number; up to 5 files are always marked unless that is the whole source. `POST /sources/{uuid}/confirm-absent` takes `{ scan_ref }`, that of the newest completed scan (`409` `source_scan_changed` otherwise, `409` `source_scanning` during a scan), and queues a second look that marks every file still not there.
- `POST /sources/{uuid}/lookups` takes `{ enabled }` (`true` or `false`) and answers with the source. While `lookups` is on, the DOI or ISBN of a waiting work is sent to the services in `docs/EXTERNAL_SERVICES.md` to fill in missing details, in the background.
- `POST /sources/{uuid}/schedule` takes `{ every }` (`off`, `daily` or `weekly`) and answers with the source. `next_scan` is the time of the next timed scan in ISO 8601 UTC, or `null` while `every` is `off`. The first one is a day or a week away, plus up to an hour. WP-Cron runs it; a paused source is skipped until it is resumed.
- `GET /sources/{uuid}/removal` answers `{ waiting, drafts, published, others }`, what removing the source would take and leave: works in the review that were not added, unedited drafts that go (always `0` for a catalogue file), and the items that stay, published ones and others.
- `DELETE /sources/{uuid}?stay=15` removes a source; `stay` is `published + others` as the person saw it (`400` without it, `409` `source_removal_changed` when it is another number now). The source is marked, its password forgotten and its scans and timetable ended at once; a background job takes back the unedited drafts (as the source's owner when it belongs to somebody), deletes what the Library knows of the source, takes away its owner entry and last the source itself. Files at the source are not touched, and the items that stay keep their versions. The answer is `{ source, app_password }`, with `app_password` `withdrawn`, `left` (the Nextcloud did not confirm it) or `null` (there was none, or another source uses the same one). Until it is gone, the source has `activity.state` `removing`, or `failed` with `reason` `removal_stopped` when no removal job waits or runs, and `every` `off`; `DELETE` then needs no `stay` and wakes the job, and every other action answers `409` `source_being_removed`.
- `upload` on a source is `null`, or `{ open, files, bytes, here }` for a folder that was uploaded (ADR-0233). `files` and `bytes` are what was announced; `here` is `{ files, bytes }` of what has come while the upload is `open`, else `null`. Such a source has no timetable, and its files are copied into the Library by themselves.
- `POST /sources/uploads` takes `{ label, files, bytes, owner }` and answers `201` with the source, whose folder is empty. `GET /sources/{uuid}/upload` answers `{ open, files: [ { path, size } ], maximum_piece_bytes }` with the files that are whole.
- `PUT /sources/{uuid}/upload?path=&size=&from=&sender=` takes a piece of a file as its body (`application/octet-stream`) and answers `{ received, complete }`. `path` is the place in the folder with `/` between its parts, `size` that of the whole file, `from` where the piece begins and `sender` 16 to 64 hexadecimal digits that stay the same for all pieces of one upload window; pieces of two senders are kept apart. Taken are EPUB, PDF, DjVu, MOBI and AZW3, metadata files (OPF) and pictures (JPEG, PNG, WebP). When `received` is not what was expected, go on from there. `POST /sources/{uuid}/upload` ends the upload, scans the folder and answers with the source.
- An upload refuses with `source_upload_empty`, `source_upload_name` or `source_upload_piece` (400), `source_upload_busy`, `source_upload_closed`, `source_upload_open` (a scan before its end) or `source_upload_in_use` (removing it while works read files there) (409), `source_upload_no_folder` (503) or `source_upload_no_room` (507).
- `copying` on a source is `null`, or `{ state, files, reason }` about copying its files into the Library. `state` is `copying` while a run goes on, or `stopped` after a run that ended with files left, until another run starts or nothing is left. `files` is what is still to copy, `reason` a sentence when a run ended early, else `null`.
- `GET /sources/{uuid}/copying` answers `{ state, reason, files, bytes, unsized, copied, left_out, waiting, to, free, failed: [{ reason, files }] }`. `state` is `idle`, `copying` or `stopped`, by the rule above. `files` and `bytes` are still to copy, `unsized` of them without a known size; files held for review are in `waiting` instead. `copied` counts the files already copied, `left_out` the drafts nobody has edited, which are not copied. `to` is `server`, `google_drive` or `bucket`, `free` the free bytes where copies go (`null` for Google Drive, a bucket or when unknown), and `failed` says why files of the last run are still not copied.
- `POST /sources/{uuid}/copying` starts copying in the background and answers `202` with the same; while a run goes on it does nothing new. `409` `source_copy_no_space` when the files do not fit. `DELETE` stops after the step at work and answers `200` with the same.
- A copied file is the Library's own: the version keeps its id, name and place, and reads no longer touch the source. In Google Drive a copy is private and only the Library hands it out. `GET /source-links`, the `links` counts of a source and its removal count only files that are still read from the source. Removing a source leaves copied files with their items and never takes back a draft that has one, and such a work cannot be taken back in the review.
- Pausing starts no further work. A step that is running, a few seconds of reading files, still finishes.
- Errors carry a `source_` code with status 400, 403, 404, 409, 410, 413, 500, 502, 503 or 507. Someone who is signed out gets `rest_not_logged_in` (401), and someone without the right `rest_forbidden` (403).
- A catalogue file: `POST /sources/imports/files` (multipart, field `file`) answers `201` with a reading: `{ upload, name, size_bytes, before, format, encoding, layout: { delimiter, has_heading, columns: [ { heading, field, samples } ] }, records, left_out, examples }`. `format` is `csv`, `ris` or `bibtex`, and `layout` is `null` for the last two; `records` counts what has a title, `left_out` what has none; `columns` has at most 200, and further ones of a wider table are not read; `examples` are the fields of the first five works, each with `item_type` and `needs_check`; `before` is `null` or `{ source_id, label, added_at }` of the newest import of the same content. `POST /sources/imports/files/{upload}` with any of `encoding` (`utf-8`, `utf-16le`, `utf-16be`, `windows-1252`, `windows-1250`, `iso-8859-1`), `delimiter` (`,`, `;`, tab, `|`), `has_heading` and `fields` (one per column) answers `200` with a reading made with those choices; what is not sent is guessed. Only the person who uploaded a file can go on with it. `DELETE` on it answers `{ deleted: true }`, also when it was gone. A file nobody went on with is deleted after a day, and so is one that could not be deleted when it was asked for.
- `POST /sources/imports` with `upload`, `label`, optional `owner` and the choices as the last reading had them (all four for `csv`, only `encoding` for the others) answers `201` with the source; `owner` follows the same rule as for `POST /sources` (`400 source_owner`). Its `kind` is `catalogue_file`, `place`, `answer`, `service`, `lookups` and `last_scan` are `null`, `reachable` is `true`, the file and link counts are `0`, and `import` is `{ name, format, records, read, left_out }`. `activity.state` is `importing` (`found` is the works read), then `creating`, `taking_back` or `idle`, or `failed` with `reason` `import_stopped`; `POST /sources/{uuid}/scan` goes on with a stopped import. `pause`, `cancel`, `resume`, `lookups`, `schedule` and `confirm-absent` answer `409` `source_unsupported_type`.
- Refusals of an import carry `source_file_missing`, `source_spreadsheet_file`, `source_format_unknown` (no text, no rows, or no table), `source_no_works` (no record has a title), `source_too_many_works`, `source_invalid_request` (400), `source_upload_gone` (404), `source_busy` (409), `source_file_too_large` (413), `source_no_private_folder` or `source_file_unreadable` (500).
- `GET /source-proposals?source=&filter=&search=&page=&per_page=&up_to_id=` answers `{ total, rows, counts, adding, up_to_id }`; with the `up_to_id` of an earlier answer, later works are left out. `filter` is `to_review` (default; open new works and new versions except those in another format), `other_format` (open new works and new versions whose files are all in formats the Library does not take), `in_library`, `copies`, `check`, `skipped`, `all_open`, `added` (accepted and applied works), `drafts` (those of them that are not published, also while the draft is still being made) or `by_agent` (open works where a check run's correction stands or it was unsure, the run not undone); `counts` has a number for each, and `adding` is how many works are still being made. A row is `{ id, revision, state, kind, source, folder, title, title_from_file_name, file_title, authors, contributors, tags, published, language, isbn, doi, item_type, publisher, series, series_index, container, volume, issue, pages, edition, place, imported, edited, checked, looked_up, files, cover, matches, version_of, copy_of, needs_check, ignored, draft, returned }`; `state` is `open`, `deferred`, `accepted` or `applied`. `edited` lists every corrected field. `checked` is `null`, or `{ was, back, why, unsure }` where a check run's correction stands or it was unsure: `was` maps each such field to what taking the correction back would show (`""` or `[]` for nothing), and `back` to the edit that does it (`null` where none stood before). `contributors` is a list of `{ name, role }` with `role` `editor`, `translator` or `contributor`, and `tags` a list of texts; a correction changes neither. A draft takes both. `looked_up` lists the fields (`title`, `authors`, `published`, `language`, `publisher`) whose value an online lookup gave and nobody has edited. `draft` is `null` unless the work was accepted, else `{ state, item }` with `state` `creating`, `made`, `taking_back` or `gone` (the item was deleted) and `item` `null`, `{ hidden: true }` or `{ item_id, title, url, status, edit_url }`. `returned` is `null` or why a work came back (`actor`, `owner`, `files_changed`, `known_now`, `refused`, `no_usable_file`, `failed`), was not published although that was asked for (`not_published`) or was not taken back (`touched`, `actor`, `owner`, `failed`). `imported` is `true` for a work of a catalogue file, which has no files and cannot be ignored, attached, merged or split. `folder` is the path within the folder of the source, or `null` (also for a catalogue file) while the settings of the source cannot be read. A match is `{ item_id, title, url, reason }`, or `{ hidden: true, reason }` for an item the person may not see. While books of one's own are kept, matching for a source owned by somebody leaves out another person's private work; the owner's own private work counts and is shown only as `{ hidden: true, reason }` to a reviewer who may not see it. `version_of` (for `new_version`) is such an item without the reason; `copy_of` is `{ item }` of that form, or `{ name, folder }` of another file, with `source` when it is in another one.
- `POST /source-proposals/decide` takes `{ action, rows: [{ id, revision }] }` (at most 200) or `{ action, all: { source, filter, search, up_to_id } }`, with `action` `skip`, `ignore`, `restore` (opens a skipped or ignored proposal), `accept` (make a draft item of an open work; with `all`, works the catalogue already has are left out, and a copy is never accepted; with `publish: true` each work is published as soon as its draft is complete), `attach` (rows only, with `item_id`: add the files of an open new or known work to that item), `take_back` (delete the untouched draft, or remove the files that were added, of an applied work) or `publish` (publish the draft item that was made for an applied work, telling nobody; a draft that only got files is left out; it needs the right to edit and publish each item, is done at once without a job, and counts in `changed` what it could not publish; with `all`, those are told only by the answer whose `more` is `false`). `accept`, `attach` and `take_back` also need the right to create items (`403` `source_cannot_create`), and `attach` the right to edit the item (`403` `source_cannot_edit`). A background job does the work of all but `publish`; a work whose draft is still being made is marked, and that job publishes it. The answer is `{ done, changed, changed_count, more, waiting }`, with `waiting` the works that are published once they are made. On `more`, send the same request again.
- `POST /source-proposals/{uuid}` takes `{ revision, edits }` (`title`, `authors`, `published`, `language`, `isbn`, `doi`, `item_type` (`book` or `article`), `publisher`, `series`, `series_index`; `null` takes an edit back, and an empty text or list, except as title, says there is none). `merge` takes `{ rows }` and `split` takes `{ revision }`. All three answer `{ rows }` with the changed rows.
- `GET /source-proposals/{uuid}/cover` answers with the image itself, at most 160 px wide (WebP, or JPEG), and `Cache-Control: private, max-age=86400`. The cover is an image file beside the book or the one inside its EPUB; `404` without one that may be shown, `503` when the folder does not answer. A server without an image editor sends the original when it is under 200 KiB.
- `GET /source-proposals/{uuid}/pages/{n}` (`n` from 1 to 8) answers with a page of the work's PDF as an image at most 1,200 px wide, under the same permission, folder rule and private caching as the cover. An EPUB or an image has its cover as page 1 only.
- Check runs: `POST /source-checks` takes `{ source, filter, again, size }` (`filter` `to_review`, the default and without works in another format, `check` or `all_open`; `size` 1 to 20, default 10) and answers `{ run, resumed, total, instructions, token, until, remaining, works }`. At most 5,000 works go into a run; works of a catalogue file and works that an earlier run answered are left out, the latter unless `again` is `true`; with none left the answer is `404` `source_nothing_to_check`. A work of a packet is `{ id, folder, files, found, from, settled, pages, picture }`, empty values left out: `found` is what the scan holds, `from` where each value comes from, `settled` the fields a person corrected, `pages` an excerpt of the first pages.
- `GET /source-folders?source=&folder=` answers with one folder of a source (ADR-0223): `{ source: { id, name }, folder, folders: [{ name, path, works, folders }], works, total }`. A source that belongs to somebody is visible to its owner and nobody else; everybody's sources are visible to source managers, also while an owned source makes only administrators look after sources. Another person's source answers `404 source_folders_not_found` and is left out of the start. `folder` and `path` are paths within the source, empty for the source itself. `works` of the answer holds the ids of the works that lie there, by title, and those whose own folder is named after them; `works` of a folder and `total` count works there and below. They are the works that the catalogue shows this person, with drafts for editors, and a part counts as its whole. `folders` of a folder says whether there are folders in it. With `deep=1` the answer is `{ works }`, the ids of all works there and below, by title. Without `source` it is the folder of the only source that has works, or `{ sources: [{ id, name, works }], unread }` when there are several or none; `unread` is the number of sources whose settings could not be read. `400` `source_folders_invalid`, `404` `source_folders_not_found`, `503` `source_folders_unavailable`.
- `GET /source-checks/preview?source=&filter=&again=` answers `{ works, resumed }`: how many works a start would hand out, and whether an open run would go on. Nothing is written.
- `POST /source-checks/{run}/claim` takes `{ size, instructions }` and answers `{ token, until, remaining, works }`. A work is out for 30 minutes. `release` takes `{ token }` and answers `{ run, released }`.
- `POST /source-checks/{run}/submit` takes `{ token, answers, next, size }` with exactly one answer for every work of the token: `{ id, ok: true }` or `{ id, set, unsure, why }`. It answers `{ run, checked, changed, left_as_edited, gone, remaining, next }`. One wrong answer is `400` `source_invalid_answers`, whose data names the `id` and the `problem`, and nothing is written.
- `GET /source-checks?source=` answers `{ runs }`, the last 20, each `{ run, date, by, source, filter, state, counts: { checked, changed, unsure, waiting, to_undo } }` (`to_undo`: works that an undo would go through, or has left); `GET /source-checks/{run}` answers one with `counts` per state of its works. `POST /source-checks/{run}/undo` answers `{ run, undone, left_as_edited, left_added, to_undo, more }`; send it again while `more` is `true`. A run is `undone` as soon as this begins, so that nothing more is written; `to_undo` is 0 once it is through. Claim, submit and release are for the person who started the run (`403` `source_not_owner`).
- Until the upgrade has made the two tables of check runs, these routes answer `503` `source_checks_not_ready`.
- `GET /source-links?source=&state=&page=&per_page=` lists the items whose file is gone or waits for a review, by item title. `state` is `gone`, `changed` or empty for both; `source` is a source id or empty for all; `per_page` is at most 200, default 50. It answers `{ total, rows, counts: { gone, changed } }`. A row is `{ id, revision, state, source: { id, label }, folder, file, item, version_id, since, doubt, may_accept }`. `item` is as in `draft.item` above; `folder` is `null` while the settings of the source cannot be read. `doubt` says why a changed file should be looked at first: `format` or `identifiers` when it may be another book, `broken` when it cannot be opened, else `null`. `may_accept` says whether the person may accept the change now.
- `source=removed` lists the files whose source was removed, which the other lists do not include. All are `gone`: `source` is `{ id: "removed", label: "" }`, `folder` and `since` are empty, `file` is the file's name, `id` the link the version had, `revision` `0` and `may_accept` `false`. Files in the trash do not count.
- An item keeps the versions of a removed source. Reading or downloading one answers `404` `library_file_missing`. Attaching a file of the same format to the item gives it to that version, which keeps its place in the item and the readers' notes; taking the work back removes the link again and keeps the version.
- `POST /source-links/accept` takes `{ rows: [{ id, revision }] }` (1 to 200) and accepts the changed content of those files as last read. It answers `{ done, failed: [{ id, reason }] }` with `reason` `changed_since`, `not_yours` (no right to edit the item), `not_read_yet`, `gone` or `unavailable` (try again). After a `503` none is known to have been accepted; read the list again.
- `POST /source-links/copy` takes `{ version_id }` and copies that file into the Library, also for a draft nobody has edited. One request reads for at most 15 seconds; storing a finished copy, in Google Drive above all, can take longer. It answers `{ state, reason, content_revision, version }` with `state` `copied`, `copying` (ask again) or `failed` (with `reason`, a sentence); `version` is the version as `GET /items/{id}?context=edit` gives it, `null` until `copied`. `409` `source_not_linked` for a file that is not read from a source, `source_being_removed` while the source is being removed.

### Share links

A share link lends one published item with its parts, a collection or a bookmark list to someone without an account. It opens reading, listening, covers and downloads of what it names, whatever the item's visibility and access level, and nothing else: no lists, search, comments or related items. A link works while it has not ended, its last day has not passed and its maker may still make it. Editors and administrators may lend any item; others only a private item whose secret link they may issue. A collection is lent by those who manage it (a group's collection by editors), a bookmark list by its owner. A course's own material is never lent.

| Methods     | Path                   | Who may call it                                 |
| ----------- | ---------------------- | ----------------------------------------------- |
| `GET, POST` | `/share-links`         | Approved members, for what they may share       |
| `DELETE`    | `/share-links/{uuid}`  | Maker, editors, or whoever may share the object |
| `DELETE`    | `/share-links/earlier` | Whoever may share the object                    |
| `GET`       | `/shared`              | Anybody who holds a link, in the header         |

All answers are `private, no-store`, and so is every answer to a request whose header holds a link token.

- `GET /share-links?type=item|collection|list&id=` answers `{ links, earlier, may_create, visible }`: `earlier` says whether an older link without end is kept, and `visible` (`{ shown, of }`, collections and lists) how many published members a link of the caller would show. Without `type` and `id` it answers `{ links, total, page, per_page, earlier }`, newest first, 50 a page: a member's own links; editors and administrators get all, with `earlier` counting older links. `state=open` leaves the others out.
- A link is `{ id, type, object_id, title, name, by, by_name, mine, created_at, ends_at, last_day, ended_at, last_used_at, state }`, times in UTC, `last_day` in the site's time zone, and `state` one of `open`, `ended`, `over` (past its day) or `resting` (what it opens is not published, or its maker may not make it now).
- `POST /share-links` takes `{ type, id, name?, ends_on? }`. `ends_on` is the last day, `YYYY-MM-DD` in the site's time zone, from tomorrow to ten years ahead; left out it is a month from today, and `null` never ends. It answers 201 with `{ link, token, url }`, or `409` `share_link_no_page` where the library has no published catalogue page or no readable addresses, because a link would have nothing to open. The token is stored only as a hash and is never answered again.
- `DELETE /share-links/{uuid}` ends a link at once and answers `{ link }`; ending an ended link is not an error. `DELETE /share-links/earlier?type=&id=` removes the older link and answers `{ ended }`.
- `GET /shared` answers `{ type, ends_at, last_day, title, description, item, items, total }`: `item` as `GET /items/{id}?hierarchy=omit` answers this visitor, or `items` as list cards, 200 a `page`. Every link that opens nothing answers `404` `share_link_closed`.

### Invitations

An invitation lets somebody make an account with a link that works once, within seven days. It gives the site's `subscriber` (Reader), `contributor` (Contributor) or `editor` (Librarian) role and never another. It does not exist where BuddyPress is active, where a host takes members in, or on multisite: there the routes answer `404` and the settings carry no `invitations_enabled`. Elsewhere it is off until that setting is on, and while it is off the administrator routes answer `404` `invitation_off` and no token opens anything.

| Methods     | Path                | Who may call it                                   |
| ----------- | ------------------- | ------------------------------------------------- |
| `GET, POST` | `/invitations`      | Administrators (`manage_options`, `create_users`) |
| `DELETE`    | `/invitations/{id}` | Administrators                                    |
| `GET, POST` | `/invitation`       | Somebody without a login who holds the token      |

All answers are `private, no-store` with `Referrer-Policy: no-referrer`.

- `GET /invitations?page=&per_page=` (50 a page, at most 100) answers `{ invitations, total, page, per_page, mail_works }`. An invitation is `{ id, name, email, role, created_at, by_name, ends_at, state, used_at, user_name, mail, reach }`, times in UTC, `state` one of `open`, `used`, `ended`, `over` or `resting` (its maker is no longer an administrator) and `mail` one of `none`, `sent` or `failed`. `reach` is `null` or the chosen collections and categories with their names, in the form of an account's `reach`; a stored value that cannot be read is shown as empty lists. `mail_works` says how the last invitation mail went, `null` when none is known.
- `POST /invitations` takes `{ name, role, email?, reach? }` and answers 201 with the invitation, `token` and `url` (`<library>/invited/#fi_…`). `reach` is optional and, when present, must be in a JSON body: `null` for everything or `{ collections: [ids], categories: [ids] }`. An invitation for a librarian (`editor`) with a non-null `reach` answers `400` `invitation_reach_role`. The token is stored only as a hash and is never answered again. With an address the invitation is mailed; it stands when the mail fails.
- `DELETE /invitations/{id}` ends an invitation and answers it. A used one answers `409` `invitation_used`.
- `GET /invitation`, with the token in `X-Free-Library-Invitation-Token`, answers `{ library, name, email, ends_at }` and uses nothing up. Every token that opens nothing answers `410` `invitation_closed`.
- `POST /invitation`, with the same header, takes `{ login, email, password, display_name? }`, makes the account, applies the invitation's stored reach, sets its login cookie and answers `{ url }`. A `400` `invitation_fields` names every failed rule in `data.fields`. A logged-in caller gets `409` `invitation_logged_in`.

Used and ended invitations are deleted 90 days later, as are those that ran out.

### Accounts

Administrators who may invite people (`manage_options`, `create_users`) and edit users (`edit_users`) can list accounts and limit an account to chosen collections and categories. These routes exist where invitations can exist, whatever the invitation switch says, and do not need invitations to be switched on.

| Methods            | Path                      | Who may call it                                                       |
| ------------------ | ------------------------- | --------------------------------------------------------------------- |
| `GET, POST`        | `/accounts`               | Administrators with `manage_options`, `create_users` and `edit_users` |
| `POST, PUT, PATCH` | `/accounts/{id}/reach`    | The same, and `edit_user` for that account                            |
| `POST, PUT, PATCH` | `/accounts/{id}/role`     | The same                                                              |
| `POST, PUT, PATCH` | `/accounts/{id}/password` | The same                                                              |
| `DELETE`           | `/accounts/{id}`          | The same                                                              |

All answers are `private, no-store`.

- `GET /accounts?page=&per_page=&search=` (page from 1, 50 a page, at most 100) answers `{ accounts, total, page, per_page }`, ordered by display name. `search` looks in login, display name and email. An account is `{ id, name, login, role, role_label, sees_all_by_role, reach, photo, chooses_password, can_be_changed }`: `role` is the first role or empty, `role_label` is Reader, Contributor or Librarian for those roles, Administrator for administrators and the translated role name otherwise, and `sees_all_by_role` is true for librarians and administrators. `reach` is `null` when the account sees everything, otherwise `{ collections: [{ id, name }], categories: [{ id, name }] }`, sorted by name, leaving out what is gone. `photo` is the address of their picture or `null`, `chooses_password` is true while they have a password that somebody else chose, and `can_be_changed` says whether the caller may use the routes below. When the names cannot be read the whole request answers `503` `free_library_reach_unavailable`.
- `PUT /accounts/{id}/reach` takes exactly a JSON object `{ reach: null }` or `{ reach: { collections: [ids], categories: [ids] } }`; anything else answers `400` `invitation_invalid`. An unknown account answers `404` `free_library_account_not_found`. An account that sees everything by its role cannot be limited: a non-null reach answers `409` `free_library_reach_role`, while `null` is allowed. Invalid or gone choices answer `400` `free_library_reach_invalid` or `400` `free_library_reach_gone`; when the choice cannot be read or stored, the answer is `503` `free_library_reach_unavailable`. It answers `200` with the account.

The other routes answer `404` `account_off` unless accounts are looked after in the library: the setting `accounts_here` is `on` or `off`, and until somebody chooses it is on in a closed library of one person. They need a login cookie: with an application password they answer `403` `account_session`. They change accounts with one of the three roles or none and no capability of their own; an administrator's and one's own answer `409` `account_not_ordinary`. The JSON body has exactly the fields named here, or the answer is `400` `account_invalid`.

- `POST /accounts` takes `{ login, display_name, email, password, role, reach, choose }`, where `email` can be empty, and answers `201` with the account. With `choose` the password opens only the page on which its owner chooses another. A `400` `invitation_fields` names every failed rule in `data.fields`.
- `PUT /accounts/{id}/role` takes `{ role }`.
- `PUT /accounts/{id}/password` takes `{ password, choose, disconnect }`, ends all logins of the account and, with `disconnect`, withdraws the passwords of its reading apps and other programs.
- `DELETE /accounts/{id}` deletes the account and answers `{ works, collections }`, how many went to the caller.

### Private works

Where people keep books of their own, an administrator in a browser login can see one list of what is kept private, by title and owner. Other programs with application passwords are refused. All answers are `private, no-store`. The routes exist on every site and answer `409 private_works_off` where people do not keep books of their own, `403 private_works_forbidden` to anyone without `manage_options`, `403 account_session` to a program with an application password, and `503 private_works_unavailable` when the database cannot say.

| Methods | Path                            | Who may call it                                                   |
| ------- | ------------------------------- | ----------------------------------------------------------------- |
| `GET`   | `/private-works`                | Administrators in a login session, where people keep books of their own |
| `POST`  | `/private-works/{id}/access`    | The same                                                          |
| `POST`  | `/private-works/owner`          | The same                                                          |

- `GET /private-works?owner=&search=&page=&per_page=` lists private works that are neither a group's nor parts of a private whole of the same owner, by title, 50 a page and at most 100. `search` looks in the title. `owner` is left out for all, `0` for works whose account is gone or whose `author_id` is 0, or an account id. It answers `{ works, total, per_page, owners, without_owner }`. A work is `{ id, title, item_type, owner, added, people, link, mine, open, draft, slug }`, where `draft` is a work that nobody but its owner can open yet: `item_type` is its type slug or empty, `owner` is `{ id, name }` or `null` when the account is gone, `added` is an ISO date in UTC, `people` is how many accounts it is shared with by name, `link` whether a secret link exists, `mine` whether the caller owns it, and `open` whether the caller can open it now. `slug` is its address while `open`, else `null`. `owners` lists existing accounts that keep private works, `{ id, name, works }`, by name, and `without_owner` is `{ works, collections }`, counting private works whose account is gone or 0 and private collections whose account is gone. Both are given whatever the filter.
- `POST /private-works/{id}/access` lets the caller in by sharing the work with their own account as the owner would, leaving the people it was already shared with. It answers the work as the list does. Refusals are `404 private_works_not_found`, `409 private_works_not_private`, `409 private_works_draft`, `409 private_works_group`, `409 private_works_part` with `data.whole` naming the whole, and `409 private_works_without_owner` when the owner has no account (take it over instead). A work that is already open is answered unchanged.
- `POST /private-works/owner` takes `{ to }`, an account that may keep books of its own, and gives it every private work whose account is gone or 0, with their parts, and every private collection whose account is gone. Lent private shelves are separated from works whose owner changes so that no work opens to people who were not lent it. It answers `{ works, collections }`, how many were moved; an invalid `to` answers `400 private_works_recipient` and a malformed body `400 private_works_invalid`.

### One's own account

For somebody who is logged in with a cookie, under the same setting. All answers are `private, no-store`, and all but refusals are the account as it is then: `{ login, name, email, photo, elsewhere, connections }`, with `elsewhere` the number of other logins and a connection `{ kind, id, name, created, last_used }`, `kind` being `app` for a reading app or `password` for an application password.

| Methods                 | Path                               | What it does                                                              |
| ----------------------- | ---------------------------------- | ------------------------------------------------------------------------- |
| `GET, POST, PUT, PATCH` | `/account`                         | Answers the account, or changes `display_name`, `email` or `new_password` |
| `POST, DELETE`          | `/account/photo`                   | Takes a picture (the file `photo`, up to 10 MB) or none                   |
| `DELETE`                | `/account/logins`                  | Ends every other login                                                    |
| `DELETE`                | `/account/connections/{kind}/{id}` | Withdraws the password of a program                                       |

A new `email` or `new_password` needs the present one in `password`, which is looked at before anything else. After ten wrong ones, or addresses that are refused, the answer is `429` `account_tries` for a quarter of an hour. A new password ends every other login and renews this one, so the nonce of the page is out of date afterwards.

### Stored files

The files the library has stored, on its server, in Google Drive, in a bucket and in the Media Library, with what names each one (ADR-0197), the deletion of those that a person asks for (ADR-0199) and the moving of them to another place (ADR-0201). The list is as old as the last look, which runs daily and on request and changes no file. All routes are for administrators and are `private, no-store`.

| Methods        | Path                    | Who may call it |
| -------------- | ----------------------- | --------------- |
| `GET`          | `/stored-files`         | Administrators  |
| `GET`          | `/stored-files/summary` | Administrators  |
| `POST`         | `/stored-files/look`    | Administrators  |
| `POST`         | `/stored-files/delete`  | Administrators  |
| `POST, DELETE` | `/stored-files/move`    | Administrators  |
| `POST`         | `/stored-files/aside`   | Administrators  |

- `GET /stored-files/summary` answers `{ look, places, lists, deletion, moving, linked }`. `look` is `{ state, started_at, finished_at, files, problems }` with `state` `never`, `looking` or `done`; `finished_at` is that of the last finished look, also while another runs, and each problem is `{ storage, reason }` with `reason` a sentence to show. `places` holds `{ place, files, bytes, unsized, movable }` (`movable` is `{ files, bytes }`, those there that may be moved) for `server_public`, `server_private`, `google_drive`, `media_library` and `bucket`; places that neither hold a file nor should are left out, and a missing file is not counted. `lists` holds `{ files, bytes }` for `used`, `unused`, `trash`, `missing`, `working`, `aside` and `deleted`: `missing` has the files that are missing or in Google Drive's bin, `deleted` those deleted here in the last ninety days, and the others files that are there. A file that waits to be deleted is in none. `deletion` is `{ state, files, deleted, kept }`: `state` is `idle`, `searching` (also while a run waits for a look) or `deleting`, `files` how many wait, `deleted` how many the last or current run removed, and `kept` what it left, as `{ reason, files }` with `reason` a sentence. `moving` is `{ state, to, files, moved, kept }`: `state` is `idle` or `moving`, `to` the destination of what waits (`null` when idle), `files` how many wait, `moved` how many were moved since something was asked for while nothing waited, and `kept` what stayed where it was, as `{ reason, files }`. `linked` counts versions read from sources, which are not stored files. `upload_fallback` is present only while the place chosen for uploads cannot be used and new files go to the server instead; it names the chosen place.
- `GET /stored-files?list=&place=&q=&sort=&order=&page=&per_page=` answers `{ total, bytes, rows }`. `list` is `all` (default; everything but the working folders and the deleted), `used`, `unused`, `trash`, `missing`, `working`, `aside` or `deleted`; `sort` is `size` (default), `name` or `date`; `order` is `desc` (default) or `asc`; `per_page` is at most 100, default 50. `q` searches names, folders and the titles of items that use a file. Other values answer `400`.
- A row is `{ id, name, place, folder, drive_url, size, modified_at, visibility, state, standing, uses_total, uses, origin, can_delete, why_not, kept, can_move, moving, moved, deleted_at, deleted_by }` with `state` `present`, `missing`, `binned`, `going`, `leaving` or `gone`, and `standing` `used`, `unused`, `trash`, `working`, `aside`, `deleted` or `new` (first seen less than a day ago and used by nothing). `uses` names at most five, the live ones first, as `{ role, owner, title, url, edit_url }`: `owner` is `item`, `author`, `course` or `library`, and `role` is `file`, `cover`, `photo`, `subtitle_archive`, `course`, `earlier_cover`, `other`, `original`, `trash`, `leaving` or `upload`.
- `POST /stored-files/look` starts a look unless one is under way, takes a first pass of at most five seconds and answers `202` with the summary; WP-Cron goes on. `wp free-library files look [--start]` runs a look to its end and `wp free-library files summary` prints the summary.
- `origin` is `library` (the Library made the file), `adopted` (it was somebody's and the Library took it on) or empty (not known). `can_delete` says whether the file may be asked for; `why_not` is a sentence when it may not, and `null` otherwise. `kept` is a sentence that says why the file stayed when it was last asked to be deleted, or `null` (also for a file that was moved). `deleted_at` (UTC) and `deleted_by` (display name) are `null` unless the file was deleted. A look does not run while a deletion does: it waits.
- `POST /stored-files/delete { ids }` (1 to 200) asks for files to be deleted for good and answers `202` with `{ accepted, refused: [{ reason, files }], summary }`. Versions of a file that have been in the file trash long enough are purged first. A first pass of at most five seconds runs, WP-Cron goes on, and the whole database is searched before anything is removed. `wp free-library files delete <id>... [--yes]` does the same (`--user` is needed for files in the file trash), and `wp free-library files deletions` runs passes until nothing waits.
- `POST /stored-files/move { ids, to }` (1 to 200) or `{ place, to }` (every file of one of the places above that can be moved), never both, asks for files to be moved to `server`, `google_drive` or `bucket` and answers `202` with `{ accepted, refused: [{ reason, files }], summary }`. Each file is copied, the copy is checked, and every version that named the old file names the new one; the old file stays and is listed as not used. Only a file that is used as the file of versions and as nothing else may be moved. Nothing is carried in the request itself: WP-Cron does it, so some refusals appear only in `moving.kept`. A file that a visitor may not read, because an item that names it is private, not published or for members only, lies in the private folder on the server and is not shared by its link in Drive. `DELETE /stored-files/move` lets go of what waits and answers the summary. A row's `moving` says that it waits (it may not be deleted then), `can_move` whether it may be asked for, and `moved` that it was moved from there. `wp free-library files move <id>... --to=<destination>` (or `--place=<place>`) does the same, and `wp free-library files moves [--stop]` runs passes until nothing waits, or stops.
- `POST /stored-files/aside { ids, aside }` (1 to 200, `aside` true or false) sets unused Drive files aside, or brings them back, and answers `{ changed, summary }`. Nothing in Drive changes. `wp free-library files aside <id>... [--back]` does the same.

### Editions made by machine

A program can make an EPUB from a PDF of an item, or a recording from a PDF or EPUB of it, and bring it back (ADR-0209). The edition waits, unseen by readers, until somebody publishes it. Whoever may edit the item may do all of this, by screen, REST or MCP, themselves or through an agent. Every answer is `private, no-store`.

| Methods | Path                                        | Who may call it                     |
| ------- | ------------------------------------------- | ----------------------------------- |
| `GET`   | `/editions`                                 | Approved editors and administrators |
| `POST`  | `/items/{id}/editions`                      | Item editors                        |
| `POST`  | `/items/{id}/editions/{version_id}/publish` | Item editors                        |

Both commands take `dry_run: true`, which runs every check and writes nothing. An unknown field answers `400` `edition_unknown_field`, a wrong value `400` `edition_invalid_request` with `field`.

#### `POST /items/{id}/editions`

Upload the finished file first (`POST /uploads/file`, an address from `POST /uploads/sent-files`, or Google Drive). An upload that nobody attaches is removed after a day.

`kind` is `text` (an EPUB from a PDF) or `audio` (one audio file, with its chapters inside, from a PDF or an EPUB; the EPUB may itself be a published edition). For `audio`:

- `made_with.voice` is required.
- The upload is an MP3, M4A, M4B, Ogg (also `.oga`, `.opus`), WAV or FLAC file that is not encrypted, and its first bytes, or for MP4 its sound track, have to say so.
- The largest size is that of the way it was uploaded: the resumable Drive upload (4 GiB unless the site says otherwise) or the server's upload limit.
- A recording cannot be replaced in place: the replace commands answer `409 item_file_recording_not_replaceable`. Add the new one and move the old one to the trash.

```json
{
    "kind": "text",
    "source_version_id": 12,
    "source_sha256": "<64 hex: the bytes the program worked on>",
    "staged_version_id": 34,
    "sha256": "<64 hex: the result>",
    "made_with": {
        "tool": "Some Program",
        "version": "1.2",
        "model": "",
        "voice": "",
        "settings": {},
        "made_at": "2026-12-26T10:00:00Z"
    },
    "language_code": "de",
    "label": "",
    "file_name": "book.epub",
    "key": "a key of your own",
    "dry_run": false
}
```

`kind`, `source_version_id`, `source_sha256`, `staged_version_id`, `sha256`, `made_with.tool` and `key` are required. `language_code` defaults to that of the source, `file_name` to that of the upload. `settings` is a flat object of scalars, at most 40 keys and 4 KB as JSON. `key` is 16 to 128 printable ASCII characters.

Success answers `201` `{ edition, replay: false, content_revision }`. The same key with the same source, hashes and kind answers `200` with `replay: true` and the edition as it is now, also after it was published or put in the trash. A dry run answers `200` `{ dry_run: true, replay: false, content_revision }`.

| Answer                                          | When                                                                                                                                                      |
| ----------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `409 edition_key_used`                          | The key stands for another source, hash or kind                                                                                                           |
| `404 edition_source_not_found`                  | The source is no file of this item                                                                                                                        |
| `409 edition_source_unusable`                   | The source is not ready, replaced, in the trash, or its file is gone. For `text`: not a PDF, or itself an edition. For `audio`: neither a PDF nor an EPUB |
| `409 edition_source_changed`                    | Its bytes are not those of `source_sha256`                                                                                                                |
| `503 edition_source_unreadable`                 | The storage did not answer                                                                                                                                |
| `404`, `403`, `409` as for `attach-epub`        | The upload is missing, somebody else's, attached, claimed, or not an EPUB (`library_version_audio_required`: not an audio file)                           |
| `409 edition_upload_public`                     | The upload can be opened by an address of its own, so it would not wait unseen; new uploads never can                                                     |
| `409 edition_exists` with `version_id`, `state` | The same bytes are an edition of this item already, also in the trash                                                                                     |
| `409 edition_hash_mismatch`                     | The upload is not `sha256`                                                                                                                                |
| `4xx item_file_*`                               | The upload is not a sound EPUB, its bytes are not audio (`415 item_file_invalid_audio`), or it is too large                                               |

The original is compared without a copy where the storage can say what it holds: by Google Drive's checksum, or by hashing a file on the server or in the media library. An uploaded recording is hashed the same way, without holding it in memory; one in a bucket is copied to the server first. An encrypted file, and a file in a bucket, is compared by the hash recorded when it arrived; where there is none it is read, decrypted and hashed, within the limits for PDF or EPUB files.

Success changes nothing else of the item. The upload becomes a file of it with the state `waiting`, and `content_revision` goes up by one. There is no activity and no notification.

#### `POST /items/{id}/editions/{version_id}/publish`

`{ "rights": { "basis": "public_domain" | "own" | "permission", "from": "", "date": "", "note": "" }, "dry_run": false }`

`rights` may be left out when the item already states them. Success answers `{ edition, changed: true, content_revision }`; publishing what is published answers `changed: false`. Errors: `404 edition_not_found`, `409 edition_discarded` (in the trash), `409 edition_rights_missing`, and `409 edition_rights_stated` (the item states other rights; change them with the item's details).

Every other way to offer such a file asks for the item's rights too: offering a withdrawn one again, replacing it with a corrected file and rolling that back answer `409 item_file_rights_missing`, and linking it to another item answers `409 media_version_rights_missing` until that item states its own.

Discard an edition with `POST /items/{id}/files/trash`.

#### `GET /editions`

Query: `page` and `per_page` (at most 100, default 50). Editions that wait, newest first, of items the caller may edit and that are not in the trash. A private item counts only for the person it belongs to.

```json
{
    "total": 1,
    "page": 1,
    "pages": 1,
    "rows": [
        {
            "item": {
                "id": 5,
                "title": "…",
                "type": "book",
                "type_label": "Book",
                "status": "publish",
                "parent": null,
                "url": "…",
                "edit_url": "…",
                "content_revision": 8,
                "rights": null
            },
            "edition": {}
        }
    ]
}
```

A failed read answers `503` `editions_unavailable`, never an empty list.

#### The edition

`{ version_id, item_id, state, file: { name, format, language_code, label }, kind, source_format, source_version_id, source_hash, content_hash, size, made_with, made_at, brought, published, source: { version_id, name, there } }`

`state` is `waiting`, `published`, `withdrawn` or `discarded`. `brought` and `published` are `{ at, by: { id, name }, through }`, where `through` is `person` or `agent`; `published` is `null` until somebody publishes.

#### Through MCP

`library_upload` with `action=attach_edition` or `publish_edition` (`data.item_id`, for publishing also `data.version_id`, and the body above), and `library_list` with `resource=editions`. Both commands ask for `data.live_change_authorized: true`, as the other file commands do.

### Library Doctor

What is broken, odd or missing in the Library (ADR-0205). The route looks when it is asked and writes nothing. It is for editors and is `private, no-store`.

| Methods | Path      | Who may call it                     |
| ------- | --------- | ----------------------------------- |
| `GET`   | `/doctor` | Approved editors and administrators |

- Query: `check` (one of the ids below), `item` (this item and everything below it), `drafts` (`true` or `false`, default `false`: also items in `draft` or `pending`), `page` and `per_page` (at most 100, default 50). Other values answer `400`.
- The items looked at are not trashed, are published (or drafts, when asked), are not looked after by a course and may be edited by the person asking. A private item counts only for the person it belongs to, also when an administrator asks: it is no finding, and its title is not given as a parent or as another issue.
- Without `check`: `{ looked_at: { items, people }, complete, files_as_of, checks: [ { check, group, found } ] }`, every check in the order below. With `item`, the checks about people (`same_person`, `odd_name`, `unused_person`) are left out and `people` is `0`; asking for one answers an empty list. An `item` that is not there or may not be edited answers `404` `doctor_item_not_found`.
- With `check`: `{ check, group, total, page, pages, complete, files_as_of, rows }`. `files_as_of` is the end of the last finished look at the stored files, or `null` (then `file_gone` counts only files read from a source). `complete` is `false` when the pass ran out of time, after about 15 seconds.
- A row about an item, ordered by title, is `{ item: { id, title, type, type_label, status, parent: { id, title } | null, url, edit_url }, detail }`. `edit_url` ends in `?step=details`, `content` or `type`. A row about people is `{ people: [ { id, name, slug, network, items, entries } ], detail }`, where `detail` of `same_person` is `{ reason }` with `same_name`, `other_name` or `initials`.
- A failed read answers `503` `doctor_unavailable`, never an empty list.

A file counts when it is offered to readers, ready and has a source.

| Group   | Check               | Found when                                                                                             | `detail`                                                                                                               |
| ------- | ------------------- | ------------------------------------------------------------------------------------------------------ | ---------------------------------------------------------------------------------------------------------------------- |
| broken  | `file_gone`         | A counted file is missing or in the bin, or its source no longer has it                                | `{ files: [ { name, where } ], count }`, at most five named; `where` is `server`, `google_drive`, `bucket` or `source` |
| broken  | `no_file`           | No counted file, no YouTube video and nothing filed under the item; recommendations are left out       | `{}`                                                                                                                   |
| broken  | `file_waiting`      | A file that has been `pending`, `processing` or `failed` for more than a day                           | as `file_gone`, each file with its `state`                                                                             |
| broken  | `contents_outdated` | No published contents list fits its file, or the one that does cannot be verified                      | `{}`                                                                                                                   |
| odd     | `file_year`         | Every year in the name of a PDF or EPUB is more than a year from every year of the item and its parent | `{ file, file_years, item_years }`                                                                                     |
| odd     | `same_number`       | Issues of one periodical with the same number                                                          | `{ number, others: [ { id, title } ] }`                                                                                |
| odd     | `same_person`       | People whose names suggest that they are one                                                           | `{ reason }`                                                                                                           |
| odd     | `odd_name`          | A person without an account whose name is a sign, has a lost letter or is a word such as “Administrator” | `{}`                                                                                                                     |
| odd     | `no_type`           | No type                                                                                                | `{}`                                                                                                                   |
| missing | `no_cover`          | No cover or social image, except auxiliary types                                                       | `{}`                                                                                                                   |
| missing | `no_description`    | A description that says nothing                                                                        | `{}`                                                                                                                   |
| missing | `no_date`           | No date, on a single work or a part                                                                    | `{}`                                                                                                                   |
| missing | `no_language`       | No language, or an undetermined one                                                                    | `{}`                                                                                                                   |
| missing | `nobody_named`      | Nobody credited on a single work                                                                       | `{}`                                                                                                                   |
| missing | `no_publisher`      | A book, periodical or issue without a publisher; an issue may rely on its periodical's                 | `{}`                                                                                                                   |
| missing | `no_number`         | An issue with neither volume nor number                                                                | `{}`                                                                                                                   |
| missing | `no_contents`       | A book or issue with a PDF or EPUB and no contents list                                                | `{}`                                                                                                                   |
| missing | `contents_draft`    | A contents list that was never published                                                               | `{}`                                                                                                                   |
| missing | `contents_names`    | Names in the list shown that lead to no person                                                         | `{ names, count }`, at most five named                                                                                 |
| missing | `unused_person`     | A person without an account whom no item and no contents list names                                    | `{}`                                                                                                                   |

### Storage

Where new uploads go, and the bucket or the Nextcloud that is one of the places (ADR-0200, ADR-0230). All routes are for administrators and are `private, no-store`.

| Methods        | Path                 | Who may call it |
| -------------- | -------------------- | --------------- |
| `GET, POST`    | `/storage`           | Administrators  |
| `POST, DELETE` | `/storage/bucket`    | Administrators  |
| `POST, DELETE` | `/storage/nextcloud` | Administrators  |

- Every answer that is not an error is `{ destination, choices, bucket, nextcloud, connect, app_password }`. `destination` is the place in force now: `server`, `google_drive`, `bucket` or `nextcloud`. `choices` holds `{ id, usable, why_not }` for those four, `why_not` being a sentence or `null`. `bucket` is `null` or `{ address, region, bucket, folder, access_key, files, bytes }`; the secret is never sent. `nextcloud` is `null` or `{ service, address, login, folder, files, bytes }`, with `service` `nextcloud` or `webdav`; the password is never sent. Never are both set. `connect` is `{ ready, reason }` as in `GET /sources`. `app_password` is `null`, or says after a change what became of the app password of a Nextcloud that was let go: `withdrawn`, or `left` when the server did not confirm it, so that somebody has to delete it there.
- `POST /storage { destination }` chooses the place. The setting `gdrive_only_uploads` follows it, and a change of that setting changes it.
- `POST /storage/bucket { address, region, bucket, folder, access_key, secret }` tries the bucket and keeps it. Without `region` the server's own answer decides. `DELETE` disconnects it, and answers `409` `bucket_in_use` while files lie in it.
- `POST /storage/nextcloud { connection, folder }` takes over a connection made with `POST /sources/connections`, makes a folder `Carlina Library` in `folder` (empty for the root of the account), tries it and keeps it. Without `folder` the present place gets the login of the connection. `DELETE` disconnects it as above, and withdraws the app password that was made for it.
- Neither place may be one that a source reads: `409` `bucket_in_source`. A new one may not hold files that this library does not know, which would be those of another library: `409` `bucket_not_empty`.
- An error is `{ code, message }` with `message` a sentence to show; codes begin with `bucket_` or `storage_`.
- A file in the bucket or the Nextcloud has a `source_value` beginning with `bucket://`. It is read only through the Library, as a private file is, and answers `503` `library_file_unavailable` while that place cannot be reached.
- `POST /uploads/smart` also takes `storage_provider=bucket`, for either of them; with `auto` the destination decides. Subtitles stay on the server.

### Bibliography and document resource

| Methods      | Path                            | Who may call it                    |
| ------------ | ------------------------------- | ---------------------------------- |
| `GET`        | `/items/{id}/document-resource` | Anyone                             |
| `GET, PATCH` | `/items/{id}/bibliography`      | Anyone (GET); Item editors (PATCH) |

### Quick filters

| Methods     | Path             | Who may call it                                |
| ----------- | ---------------- | ---------------------------------------------- |
| `GET, POST` | `/quick-filters` | Anyone (GET); Editors or administrators (POST) |

### Translation runs

| Methods  | Path                                              | Who may call it                          |
| -------- | ------------------------------------------------- | ---------------------------------------- |
| `POST`   | `/translation-runs`                               | Signed-in users the run preflight allows |
| `GET`    | `/translation-runs/overview`                      | Signed-in users the run preflight allows |
| `GET`    | `/translation-runs/list`                          | Signed-in users the run preflight allows |
| `GET`    | `/translation-runs/{run}`                         | Signed-in users the run preflight allows |
| `POST`   | `/translation-runs/{run}/claim`                   | Signed-in users the run preflight allows |
| `POST`   | `/translation-runs/{run}/batches/{batch}/packet`  | Signed-in users the run preflight allows |
| `POST`   | `/translation-runs/{run}/batches/{batch}/renew`   | Signed-in users the run preflight allows |
| `POST`   | `/translation-runs/{run}/batches/{batch}/release` | Signed-in users the run preflight allows |
| `POST`   | `/translation-runs/{run}/batches/{batch}/submit`  | Signed-in users the run preflight allows |
| `POST`   | `/translation-runs/{run}/cancel`                  | Signed-in users the run preflight allows |
| `DELETE` | `/translation-runs/{run}/delete`                  | Signed-in users the run preflight allows |

### Catalogue export

| Methods | Path                          | Who may call it |
| ------- | ----------------------------- | --------------- |
| `GET`   | `/catalogue/export`           | Administrators  |
| `GET`   | `/catalogue/export/{section}` | Administrators  |

### Translation review

| Methods     | Path                                                        | Who may call it                    |
| ----------- | ----------------------------------------------------------- | ---------------------------------- |
| `GET`       | `/translation-review/summary`                               | Review staff with a language grant |
| `GET`       | `/translation-review/grants`                                | Signed-in review staff             |
| `GET`       | `/translation-review/items`                                 | Review staff with a language grant |
| `GET, POST` | `/translation-review/items/{ref}`                           | Review staff with a language grant |
| `GET`       | `/translation-review/items/{ref}/history`                   | Review staff with a language grant |
| `GET`       | `/translation-review/items/{ref}/history/{version}`         | Review staff with a language grant |
| `POST`      | `/translation-review/items/{ref}/history/{version}/restore` | Review staff with a language grant |
| `POST`      | `/translation-review/confirm`                               | Review staff with a language grant |
| `GET`       | `/translation-review/suggestions/passages`                  | Signed-in users                    |
| `GET, POST` | `/translation-review/suggestions`                           | Signed-in users                    |
| `POST`      | `/translation-review/suggestions/{id}`                      | Signed-in users                    |

### MCP

| Methods             | Path   | Who may call it                                                          |
| ------------------- | ------ | ------------------------------------------------------------------------ |
| `GET, POST, DELETE` | `/mcp` | Approved editors or administrators with an Application Password or OAuth |

The MCP endpoint is documented in [MCP.md](MCP.md). Agents read the findings of
the Library Doctor with `library_get resource=doctor`, which changes nothing.
The translation review
routes are registered from the review provider's route table; their contract is
the vendored review-v1 document.

## 6.1 Items (`/items`)

### `GET /items`

Retrieve a paginated list of library items.

- **Key Parameters:**
    - `page`, `per_page`
    - `search`, `search_in` (`all`, `title`, `description`, `author`). With `search_mode=terms`, an author is found by the printed name, their own name or an alias; `"…"` asks for a phrase and a leading `-` leaves a word or phrase out. A whole title can be pasted: the first 200 characters are read, up to a whole word, and the first ten words or phrases are asked for.
    - `type` (string): Taxonomy slug (e.g., `book`).
    - `parent_id` (int): Get children of a specific container. When omitted without `include`, `search`, `type`, `author` or `bibliographic_author_ids`, the listing covers top-level items only (`parent_id = 0`); with any of those filters it returns matching items at every level.
    - `include` (string): Comma-separated list of IDs.
    - `status` (string): `publish` (default); for editors also `draft`, `pending`, or `with_drafts` for published items and drafts together. Anybody else gets published items.
    - `orderby` (`date_created`, `title`, `author`, `menu_order`, `search_relevance`, `my_rating`) and `order` (`asc`, `desc`). `my_rating` sorts by the [stars of the current user](#get-usersmeratings), where personal ratings are on; otherwise the newest come first.
    - `author` (string): Exact canonical bibliographic author name.
    - `submitter` (int): Owning WordPress user ID (`items.author_id`), not a bibliographic author ID.
    - `bibliographic_author_ids` (array of 1–100 unique positive integers): Restrict results through the item-author relationship table.
    - `whose` (`mine`, `shared`, `everybody`): Where people have books of their own (ADR-0226), one's private works, those that others share with one, or what is private to nobody. Ignored elsewhere, and for visitors.
    - `content_category`, `tags`, and `is_recommendation` provide the corresponding safe catalogue filters.
    - `available_in` (legacy `language`): Declared resource language, including eligible ready media/subtitle variants. Translated listing text alone does not satisfy this filter.
    - Item responses expose `resource_languages` as canonical language tags for those actual resources. The separate `available_languages` field retains catalogue-text/player compatibility semantics.
    - `lang` (legacy `content_language`): Published catalogue title/description overlay with fallback; it does not filter membership.
- **Response:** Returns an array of Item Objects (bucketed into `assets`, `subtitles`, etc.). Legacy flat source columns are removed.
- **Private works:** Where people have books of their own, a private item carries `kept`: `{ mine, people, link, from }`. `mine` is whether it is the reader's own, `people` with how many others it is shared and `link` whether a secret link opens it, both for the owner only, and `from` the name of who shares it.

### `GET /items/facets`

Returns `{ type, content_category, language, author }` for the present catalogue search. The first three are lists of `{ value, count }`, each counted without its own filter. `author` is a list of `{ value, name, count }` with the author ID as a string, the author's name and the number of matching works credited to that person, counted without `bibliographic_author_ids`. It holds the twelve authors with the most works (ties by name, then ID), followed by any authors chosen in `bibliographic_author_ids` that this reader can see, with count `0` when no present result names them. Passing `author_search` (a trimmed string of at most 100 characters) returns up to fifty authors whose name or alias contains the text, ordered the same way, and returns empty lists for the other three keys; a longer text is refused with `400`.

### `GET /items/shared-with-me`

Retrieve items that have been explicitly shared with the current authenticated user.

### `GET /items/{id}`

Retrieve a single item. Expands all relational data, including `authors_full`, hierarchical `structure`, and `sibling_translations`.

### `GET /items/{id}/audience`

Who sees an item, where people have books of their own (ADR-0226): `{ audience, choices, people, shelves, parts, revision, kept }`. `audience` is `me`, `people`, `library` (everybody with an account) or `internet`. `choices` are those the reader may choose: owners `me` and `people`, and `library` where strangers cannot read the catalogue; librarians `library`, and `internet` where they can. `people` is a list of `{ id, name }`, `shelves` the owner's private collections on which others find the item, as `{ id, title, people, link }`, `parts` the number of parts that go along, `revision` the item's `content_revision`, and `kept` what a list of items says about it. Refusals have codes that begin with `audience_`: `404` for an item that is not there or not the reader's to edit, `409` for a draft, a part, an item of a group, a course or a recommendation, and `409 audience_off` where the switch is off.

### `PUT /items/{id}/audience`

- **Payload:** `{ "audience": "people", "people": [3, 4] }`

Changes who sees an item and the parts that belong to its owner, all at once or not at all, and answers as `GET` does. `people` is read for `people` only and takes the place of the list before; who is new is told by mail, as with `POST /items/{id}/share`. `me` ends the shares by name and the links. Covers, and for a private item its files, are moved out of the open uploads folder first; one that cannot be moved leaves the item as it was, with `409 free_library_private_storage_transition_required`.

### `GET /items/{id}/share`

Retrieve sharing information for an item (visibility, sharing token, list of explicitly shared users, and `can_issue_secret_link`).
`can_issue_secret_link` is a boolean for the current actor; it is `false` when the item belongs to a group collection and the actor is not an editor or administrator.
Malformed replies, unavailable recipient replies and reported read/provider
failures return `500 db_error` without partial sharing data. Healthy item absence remains 404; an empty recipient list
is valid. Deleted WordPress users are omitted, `avatar: false` remains valid, and
stored null/empty tokens are preserved. Each listed person has `notice`: what
became of the mail that told them, `sent`, `waiting`, `failed` or `null` when
none was queued. POST and DELETE use the same response
reader after mutation: a failed refresh does not establish that the write was
rolled back. Read the current sharing state before deciding to retry.

### `POST /items/{id}/share`

Grant view access to specific users.

- **Payload:** `{ "user_ids": [1, 2, 3] }`

Recipients must be a list of at most 200 supplied positive JSON integer IDs before
deduplication. Scalar lists, string IDs and non-boolean link flags return
`400 bad_request`. Use JSON `create_token`, `rotate_token` or `revoke_token`;
revocation takes precedence over rotation and creation. Creation reuses an
existing link, and revoking an absent link preserves item metadata. Requested
link actions require private visibility. Empty action-free sharing remains a read.

Creating or rotating a secret link on an item that belongs to a group collection
is restricted to editors and administrators. Other actors receive `403`
`free_library_group_item_link_forbidden` with the message
`Only editors can create a secret link for an item in a group collection.` A
request combining named users with a refused link action is refused whole without
writing invitations. Revoking a link, sharing with named users, editors and
administrators, items in no group collection, and collection links are unchanged.

Mutations use the matched URL identity, reprove current sharing authority on the
locked item and require checked session, scoped postimages and completion. Actual
link changes advance the locked item revision once. Grant-only changes preserve
the complete item metadata. An unverified completion returns `500 db_error`
without identity or secret; `transaction_outcome=rolled_back` appears only after
rollback is proved. These outcomes do not authorize automatic retries.

Actual secret-link changes also require the existing checked catalogue-cache
refresh. A failed refresh returns `500 db_error` before sharing details are read;
it does not undo the earlier token/grant writes. Unchanged links and invitation-only
changes retain their existing cache behavior. Cache and sharing-detail refresh
are separate follow-up operations after the checked commit.

### `DELETE /items/{id}/share`

Remove named invitations using a positive integer `user_id` (a canonical positive decimal query string is also accepted), or explicitly remove every item invitation with JSON `{ "all_users": true }`. Omitted intent returns `410 item_unshare_intent_required`; malformed or conflicting fields return `400 bad_request` before deletion. Zero, null and boolean/string aliases never mean all users. Secret links and item metadata remain unchanged. The checked owner refuses bulk removal above 200 invitations with `409 item_sharing_scope_too_large`; named removal remains available.

### `POST /items` & `POST /items/{id}` / `PUT /items/{id}`

Create an item or submit the existing complete edit form. Existing-item editors
must retain the `expected_revision` returned by the editable read. A conflict
returns `item_revision_conflict` (409); preserve the draft and reload the current
record before reviewing and resubmitting. Omitted display dates preserve the
existing sort date, but this route does not provide general PATCH semantics.
The `sharing_token` response field is read-only. Any supplied value on an active
item node, including null or an empty string, returns
`item_sharing_token_input_retired` (410) with its `field_path`. Use the dedicated
item-sharing endpoint to create, rotate or revoke a link. Ordinary metadata saves
preserve concurrent link changes; server policy hardening may still remove links.
Failed primary item reads, slug lookups, inserts, updates or metadata readback
return `item_save_failed` (500). A failed create cannot reuse a previous insert
ID. The complete form is not atomic: earlier metadata or provider preparation may
already have persisted when a later stage fails.

When the saved item is ineligible for public activity, the server verifies removal
through the optional activity host. An unavailable, malformed or failed proof
returns `item_activity_cleanup_failed` (500) with `item_id` identifying the saved
record. Public caches are invalidated; earlier metadata can remain persisted.
Reload that record and review the current revision before retrying. This failure
must not be treated as proof that item creation was rolled back. A neutral
installation without an activity host continues normally.

### `PATCH /items/{id}`

Apply one bounded metadata command. The JSON body requires a positive integer
`expected_revision` and accepts only string values for `title`, `description`,
`date_display`, `date_end`, `publisher`, `container_title`, `identifier_1`, `identifier_2`,
`part_detail_1`, `part_detail_2`, `extent`, and `visibility` (`public` or `private`).
Omitted fields are preserved;
empty optional strings clear their field. A title cannot be empty. Explicit
`date_display` changes recalculate `date_start`, including clearing it; omission
preserves it. Explicit `date_end` edits use the endpoint format above and never
change `date_display` or `date_start`; clearing it stores SQL NULL. As with the
other patch fields, null is invalid. A visibility change is authorized by the
same item publication rules as the full edit form; a principal who may only
narrow an item cannot widen it.

```json
{ "expected_revision": 7, "publisher": "Example Press" }
```

Item changes and stale localization marking commit together. A changed command
advances the revision once; an unchanged command writes nothing and retains the
revision. The response includes `id`, `content_revision`, `changed`, `command`,
and `changes`. The command cannot change ownership, media,
recommendation provenance, hierarchy, or LMS-owned items.

### `POST /items/{id}/relations`

Apply one explicit relation-set command using a current `expected_revision`,
`family` (`authors`, `taxonomies`, or `collections`), `mode` (`replace`, `add`, or
`remove`), and a `values` array of at most 500 unique entries. Taxonomy commands
also require `taxonomy: "content_category"`. Category and collection entries
are positive integer IDs. Author entries contain a positive `author_id`, optional
`role` (default `author`, at most 20 ASCII identifier characters), and optional
`display_name` (string of at most 255 characters or null). Removal
identifies an author and role and does not accept a display name.

```json
{
    "expected_revision": 8,
    "family": "authors",
    "mode": "add",
    "values": [{ "author_id": 42, "role": "editor" }]
}
```

Replacement specifies the complete family; add/remove preserve unrelated
memberships. An existing author credit with a different explicit display name
conflicts on add; use replace for an intentional credit change. These commands
do not edit canonical author profiles. All target and collection permissions
must pass before the atomic change; the revision advances once only if changed.

### `GET /items/{id}/details`

What an item says of itself and where that came from (ADR-0222). A recommendation answers editors and administrators only.

- **Response:** `{ title, fields, cover, added, labels, books }`. A field is `{ field, value, mark, origin }`, where `field` is `title`, `authors`, `published`, `publisher`, `language`, `isbn`, `doi`, `container`, `volume`, `issue`, `pages` or `description`, and `value` is a text, or a list of names for `authors`. `cover` is `{ url, mark, origin }`.
- `origin` is `null` when nothing is known, or `{ from, provider, at, by, still }`. `from` is `file_name`, `epub`, `pdf_info`, `pdf_text`, `opf`, `catalogue`, `lookup`, `entered` or `agent`, and for a cover also `pdf_page` or `beside`. `still` is `true` when the value is the one that came from there, `false` when it was changed since, and `null` when that cannot be told.
- `added` says how the item came into the Library, `labels` holds the names that its type gives to details, and `books` whether book catalogues know works of its type.

### `POST /items/{id}/details/lookup`

Ask the book catalogues about one book with `{ "isbn": "9780141439518", "provider": "google" }`; `provider` (`google` or `openlibrary`) is asked first and the other fills gaps.

- **Response:** `{ token, link, found }`. An entry of `found` is `{ field, value, provider, same }`; for the field `cover` the value is an address. The Library keeps the answer for an hour, for this account and item, and a new lookup takes its place.

### `POST /items/{id}/details`

Take over some of what the lookup found: `{ "token": "…", "take": { "publisher": "<mark>", "cover": "<mark>" } }`. The marks are those of `GET /items/{id}/details`. Values are never sent. Only credits with the role of author are replaced. The response is that of the read.

- **Errors:** `410 details_lookup_expired`, `409 details_changed` (one of these details was changed meanwhile, and nothing was saved), `409 author_name_ambiguous`, `400 details_invalid_choice`, and `502 details_cover_unavailable` (nothing was saved).

### `POST /items/{id}/activity`

Publish eligible item activity separately from metadata editing. The exact body
is `{ "expected_revision": 9 }`. The actor must still be able to edit the current
item, and the current public-activity eligibility rules apply. Publication does
not change item metadata or its revision.

`outcome` is `published`, `ineligible`, `unavailable`, or `uncertain`. An uncertain
provider response must not be automatically retried: a later explicit publication
may create a second activity entry. No exactly-once delivery guarantee is made.

### Retired: `POST /items/bulk-update`

The raw text-batch workflow is retired. Approved editors/administrators receive
`item_bulk_workflow_retired` (410), including for an empty body. The callback does
not inspect the payload, dispatch a writer or invalidate catalogue caches.
Ordinary item-edit authority still does not grant access to this route.

Use `POST /items/{id}/relations` for content-category changes. Supply the current
positive integer `expected_revision`, `family: "taxonomies"`, `mode: "add"`,
`taxonomy: "content_category"` and a unique list of existing positive integer term
IDs in `values`. Titles and category names do not identify command targets.
For tags, use the complete item edit form with its current revision; a tag-only
PUT is not a partial update and tags are not accepted by the metadata PATCH command.

This non-mutating response remains for one additive-release transition. Remove
old clients before the release after the first release carrying the retirement.
`POST /items/reorder` remains active and requires approved editor/admin
authority independently of any supplied item ID.
The legacy `POST /items/settings/quick-filters` write is also retired: approved
editors/administrators receive `quick_filter_legacy_write_retired` (410), and the
same path's GET still reads the public quick-filter state. Write through
`POST /quick-filters`, documented below.

### Quick filters (`/quick-filters`)

`GET /quick-filters` is public and returns the current state:
`schema_version`, a `revision` (64 lowercase hexadecimal characters), `enabled`
and `filters`. Each filter is `{ "label": string, "icon": string, "params":
{ "<name>": string } }`; `params` is an object in responses.

`POST /quick-filters` is the approved-editor/administrator command and replaces
the complete state. The body requires `expected_revision` (the 64-hex
`revision` from GET, as a string), `enabled` (boolean) and the complete `filters`
list; optional `expected_user_id` (integer) refuses a changed acting user. A
stale revision returns `409 quick_filters_conflict`, a concurrent update
`409 quick_filters_busy`, a malformed body `400 quick_filters_invalid` or
`400 quick_filters_revision_required`, a changed or unauthorised caller
`403 quick_filters_principal_changed` or `403 quick_filters_forbidden`, and an
unreadable stored filter `503 quick_filters_unavailable`. A committed write
answers with the new state; `500 quick_filters_committed_cache_failed` means the
settings were saved but the catalogue refresh could not be confirmed, so reload
before retrying. `500 quick_filters_unconfirmed` may follow a partial write:
reload before retrying.

---

## 6.2 Collections (`/collections`)

### `GET /collections`

List one policy-filtered page of collections. `type` (a collection-type slug), `page` and
`per_page` (1–200, default 100) are joined by `submitter` (author ID), `bp_group_id`
(BuddyPress group ID) and `include` (one or more collection IDs, as `include[]=23&include[]=17`
or `include=23,17`). `include_item_ids` and `include_reading_summary` add the visible item IDs
and the current user's reading summary to each row. Anonymous requests to public pages are
served from the public read cache.

### `GET /collections/shared-with-me`

Retrieve collections shared explicitly with the current user.

### `GET /collections/{id}/share` | `POST /share` | `DELETE /share`

The collection sharing contract is close to the item one but not identical.
GET returns the current sharing state, with the same `notice` for each person
as an item. POST accepts only `user_ids` (a list of
at most 200 supplied positive JSON integer IDs), `rotate_token` and
`revoke_token` (booleans); other fields are ignored rather than refused.
`rotate_token` creates or replaces the collection link, `revoke_token` removes
it, and there is no `create_token` for collections (it is an item-only action).
DELETE requires `user_id` or `all_users`; an empty intent returns
`410 collection_unshare_intent_required` and a bulk removal above the scope
limit returns `409 collection_sharing_scope_too_large` (the item route uses
`item`-prefixed codes). A committed change whose details cannot be refreshed
returns `500 collection_sharing_committed_read_failed` with
`sharing_committed: true`.

---

## 6.3 Media, Uploads, & Downloads

### `GET /downloads/{type}/{id}`

Download a stored file through the server, which checks the reader on every request. A reader
response's `url` points here for every encrypted or protected file, every playable video, every
file of a private item and every file only members may read (an item whose
`resource_content_access` is not `public`); a public item's unencrypted Drive or uploads file
keeps its direct address, and so does one of a course-owned item, whose course access the route
re-checks for the requesting tab. Encrypted files are decrypted on the way and refuse byte ranges
(`415 encrypted_range_unsupported`); other files accept a single range.

- **Params:** `type` (`item`, `translation`, `version`), `id` (The ID of the version/item), `media_cap` (the capability in the response's address, valid a few minutes), `inline`.
- **Access:** a public file needs nothing; otherwise a valid `media_cap`, a signed-in request with a WP nonce or an application password, or (GET and HEAD, since 1.7.163) the member's browser session alone, as a link, a video or a caption track sends it. Such a request is decided for the member the session cookie names, under the current policy, so an address keeps working for them after its capability has run out; a course-owned file is checked against that member's course access, and an unpublished item against their edit rights. The session counts only for the site's own pages (`Sec-Fetch-Site: same-origin` or `none`) and for a page opened from elsewhere (`Sec-Fetch-Mode: navigate` with `Sec-Fetch-Dest: document`, such as a link in an email), never for another site's script, embed or frame; a browser that sends no fetch metadata is taken at its word. An agent's request keeps its delegation.

### `GET /downloads/{type}/{id}/link`

A fresh address, `{ "url": "…/downloads/{type}/{id}?inline=1&media_cap=…" }`, for a signed-in
reader who may download the file now (the download's own decision, made without a capability).
The application uses it when a download link's capability has run out, since a link opened in
the browser sends no nonce (since 1.7.163 the download itself also accepts the member's session).
Refuses visitors and requests carrying `media_cap` or `lms_course_id`. `Cache-Control: private,
no-store`.

### `POST /uploads/sent-files`

An address for one file that an agent sends (ADR-0232), wherever the library keeps its files. For callers with an application password or an OAuth connection; a browser uses `POST /uploads/file`.

| Key                 | Meaning                                                                   |
| ------------------- | ------------------------------------------------------------------------- |
| `file_name`         | Required, with the ending of a format that the library takes              |
| `file_size`         | Required, bytes                                                           |
| `sha256`            | Of the file; what arrives is compared with it                             |
| `auto_select_cover` | `true` takes the first page of a PDF, or the cover of an EPUB, as a cover |

It answers 201 with `upload_url`, `upload_method` (`PUT`), `upload_headers`, `maximum_piece_bytes`, `expires_at`, `file_name` and `file_size`. An address lasts an hour at most, and with OAuth no longer than the token that asked for it, so ask for one right before sending.

`PUT` the bytes to `upload_url` with `Content-Type: application/octet-stream`, without a login. A file of up to `maximum_piece_bytes` goes in one request. A larger one goes in pieces with `Content-Range: bytes first-last/size`, one after the other. The answers:

- 202 `{complete: false, received_bytes}`: go on from there.
- 201 `{complete: true, file_id, …}`: what `POST /uploads/file` answers.
- 409 `{complete: false, received_bytes}`: the piece left a gap. 409 `free_library_sent_file_busy`: the file is being stored.
- 410 `free_library_sent_file_gone`: ask for a new address. 403 `free_library_sent_file_refused`: the connection was withdrawn.
- 422 `free_library_sent_file_differs`: another `sha256`; begin again.
- What the upload itself refuses, such as 415 `invalid_mime`. After an answer of 500 or more the file is still there.

An empty body with `Content-Range: bytes */size` asks how much has arrived, stores the file if all of it is there, and gets the last answer again. Nobody has to send a file twice because an answer was lost.

### `POST /uploads/file`

Smart local upload. Uploads a file to the custom local storage (`wp-content/uploads/free-library/`), encrypts it if applicable, generates PDF previews, and creates a **Staged Version Record** in the DB.

- **Payload:** `multipart/form-data` with a `file` field.
- **Returns:** `{ "file_id": 450, "previews": [...] }`

### `POST /uploads/gdrive-url`

Get a signed, resumable upload URL for bypassing the server and sending files straight to Google Drive.

- **Payload:** `{ "file_name": "...", "file_type": "...", "file_size": 1024 }`
- **Returns:** `upload_url`, `gdrive_id`, `staged_file_id`, and the canonical version envelope.

### `POST /uploads/process-gdrive-file`

Complete the existing staged version after direct-to-Drive transfer. See [Workflow B](#workflow-b-large-files-direct-to-google-drive) for processing, retention and completion receipts.

- **Payload:** `{ "gdrive_id": "...", "staged_file_id": 451, "auto_select_cover": true }`

Native upload, Drive initiation and processing accept optional `expected_user_id`
(a positive integer or canonical decimal string). A supplied value must match the
current actor before staging effects; mismatch returns
`403 rest_upload_principal_changed`. This binding supplements the existing
operation and LMS authority.

### `DELETE /uploads/staged-file/{id}`

Cancel an owned, unattached Library-managed staged version after reference checks.
Manager authority may act on another owner's stage. A referenced, attached or
uncertain stage is refused. Success is `{ "deleted": true, "file_id": 451 }` for
that exact ID, including an already absent stage. It acknowledges logical
cancellation; provider or preview cleanup may remain deferred. A lost or malformed
receipt does not prove that cancellation failed and must not trigger automatic replay.

### `DELETE /uploads/previews`

Clean up generated temporary covers using JSON `all_ids` and optional
`selected_id`; the selected preview is excluded. Only canonical temporary paths
owned by the current actor (or allowed by manager authority) are eligible. Missing
or empty `all_ids` is a no-op; `files` is not an alias. A nonempty request returns
`{ "message": "Cleanup complete.", "deleted": 2 }` on success. The count includes
idempotently absent paths and does not identify individual removed bytes. Partial
failure returns `500 preview_cleanup_failed` with `deleted` and `failed_ids`;
invalid, foreign and selected paths are skipped.

### `POST /uploads/item-pdf-cover`

Generate and attach a cover from physical page one of an already attached,
ready Google Drive PDF. The caller must be able to edit the item, the item must
remain writable under the Library/LMS boundary, and no thumbnail or Open Graph
cover may already exist. Encrypted PDFs are supported; source downloads are
bounded to 100 MiB.

- **Payload:** `{ "item_id": 709, "version_id": 925, "expected_revision": 12 }`
- **Returns:** a path-free cover state with the resulting item revision.
- **Replay:** an exact retry returns `already_attached` only while source and
  cover provenance still match; there is no force or replacement parameter.

### Search of contents entries (`/tocs/entries`)

`GET /tocs/entries` returns entries of published contents lists, each with the
item it stands in (ADR-0203). Anyone may ask; an entry is found where its item
is found by the same reader, and works that belong to a course are left out.

`search` (words, `"quoted phrases"` and `-excluded` words, parsed as
`search_mode=terms` of `/items`), `author_id` (a person) or `bibliographic_author_ids[]`
(any of up to 100 people) is required.
`search_in` is `all` (default), `title`, `author` or `description`; entries have
no description, so the last gives an empty answer. A word matches the title of
an entry, a name as printed, or the name or an alias of a linked person. It may
also match the title of the item (or, with `all`, its date), as long as one word
matches the entry itself.
`page`, `per_page` (10, at most 50), `content_category`, `type`, `available_in`,
`lang`, `whose` and `is_recommendation` mean what they mean in `/items`; `lang` gives the
item's title in that language and leaves the titles of entries as published.

```json
{
    "entries": [
        {
            "id": "toc_0123456789abcdef01234567",
            "version_id": 12,
            "label": "Religion and liberty",
            "page": 63,
            "page_label": "47",
            "contributors": [{ "name": "J. E. Carter", "role": "author", "author_id": 5 }],
            "reader_path": "/reader/12?toc=toc_0123456789abcdef01234567",
            "item": {
                "id": 9,
                "title": "…",
                "slug": "…",
                "url": "…",
                "date_display": "1910",
                "language_code": "en",
                "parent": null
            },
            "genre": "address",
            "also_in": [
                {
                    "version_id": 31,
                    "id": "toc_89abcdef0123456789abcdef",
                    "label": "Religion und Freiheit",
                    "page": 71,
                    "page_label": "55",
                    "reader_path": "/reader/31?toc=toc_89abcdef0123456789abcdef",
                    "item": {
                        "id": 14,
                        "title": "…",
                        "slug": "…",
                        "url": "…",
                        "date_display": "1911",
                        "language_code": "de",
                        "parent": null
                    }
                }
            ]
        }
    ],
    "total": 14,
    "page": 1,
    "pages": 2,
    "complete": true
}
```

`page` is 0 and `page_label` empty where there is none. `reader_path` is present
only when the reader may read the file and the entry has a place in it. `parent`
is the larger work of a part. `total` is also sent as `X-WP-Total`, with
`X-WP-TotalPages`. `complete` is `false` when more than 2,000 items had a match.
With words, a title equal to the question comes first, then titles that begin
with it or hold it, then the newest; with `author_id` alone, the oldest first.
A question without words or a person is `400 toc_entries_no_question`, a failed
read `503 toc_entries_unavailable`.

`genre` is empty when nobody has said what the entry is. `also_in` names at most
five other printings of the same work (ADR-0208), oldest first and undated ones
last, and only those the same reader could find by searching. Nothing is said
about the others. If these facts cannot be read, the search still answers, with
both fields empty.

### Version tables of contents (`/tocs/versions`)

Each eligible PDF or EPUB version can own one atomically replaced draft and one
separately retained published snapshot under a shared optimistic
`content_revision`.

- `GET /tocs/versions/{id}` returns the current published projection by
  default. Use `?context=edit` with item-edit permission to retrieve draft,
  published snapshot, warnings, stale flags, and the current revision.
- `PUT /tocs/versions/{id}/draft` replaces the complete draft. The body
  requires `expected_revision`, `source_kind` (`manual` or `pdf_agent`), and
  `entries`; `warnings` is optional.
- `POST /tocs/versions/{id}/publish` publishes the current nonempty,
  source-current draft and requires only `expected_revision`.

PDF targets are `{ "type": "pdf", "page": 3, "page_label": "1" }`, with
one-based physical pages. EPUB targets are package-local
`{ "type": "epub", "href": "Text/chapter.xhtml#opening" }`; valid
parent-relative package paths such as `../Text/chapter.xhtml` are retained for
nested package documents, while absolute and scheme-bearing references are
rejected. Targetless
entries may group children. Entry-level contributors are optional display
credits and are not canonical author relationships. Public responses expose
reader paths only when the caller can also read that item content.

Entries may include optional `"kind": "part"` for explicitly reviewed published
volumes or booklets. No other kind value is accepted. Omission preserves the
legacy canonical JSON, IDs and hashes. Top-level marked entries provide an
ordered “Parts in this copy” list; this is not a completeness assertion or a
work identity. See [cataloguing guidance](CATALOGUING_GUIDANCE.md).

#### What entries are, and where else a work stands

`GET /tocs/versions/{id}/contributions` returns what is known about the entries
of a version (ADR-0208), for those who may edit it:

```json
{
    "version_id": 7,
    "entries": [
        {
            "id": "toc_0123456789abcdef01234567",
            "genre": "address",
            "same_as": [
                {
                    "version_id": 9,
                    "entry_id": "toc_89abcdef0123456789abcdef",
                    "label": "…",
                    "item": {
                        "id": 14,
                        "title": "…",
                        "date_display": "1911",
                        "language_code": "de"
                    }
                }
            ],
            "same_as_hidden": 0
        }
    ]
}
```

Only entries about which something is known are listed. Printings in versions
the caller may not edit are counted in `same_as_hidden` and not named.

`PUT /tocs/versions/{id}/contributions` takes `entries` (1 to 500) and optionally
`dry_run`. Each entry has its `id` and may have:

- `genre`: `article`, `paper`, `address`, `report`, `sermon`, `editorial`,
  `review`, `poem` (hymns too), `section` (a heading or an administrative
  section), `other`, or `""` to take it back.
- `same_as`: `{"version_id": 9, "entry_id": "toc_…"}` says that the entry and
  that one are printings of the same work, whether translated or reprinted.
  The two works become one if both had one. `null` takes the entry out; a work
  with one entry left is none. An absent key changes nothing.

The answer is that of `GET`, with `changed` (entries whose facts changed) and
`dry_run`. A trial answers the same and writes nothing. Facts apply at once, also
to the published list; they have no draft and no revision, and the last write
wins. The list, its hash and its revision are not changed. A publication drops
the facts of entries it leaves out, and so does the deletion of a version.

Refusals: `400 toc_contributions_invalid` (with `data.entry`),
`409 toc_contribution_entry_not_found` (the list has changed; with
`data.entry`), `404 toc_contribution_target_not_found` (the other entry is not in
the published list of its version, is the entry itself, or the caller may not
edit that version), `503 toc_contributions_busy` (try again) and
`503 toc_contributions_unavailable`.

EPUB 3 navigation and EPUB 2 NCX extraction create a reviewable draft during
supported ingestion paths; extraction never publishes or overwrites reviewed or
published content. Public item and reader navigation ignore stale snapshots.

---

## 6.3 Authors & Taxonomy

### `POST /authors/merge`

Merge the records of one person into one, or ask first what that would do. A
merge cannot be undone. It takes at most 100 records besides the remaining one,
and either all of it happens or nothing does.

- **Payload:**
    ```json
    {
        "primary_id": 10,
        "merge_ids": [11, 12],
        "make_pseudonyms": true,
        "dry_run": false,
        "expected_state": "the state of a dry run (64 hexadecimal characters)"
    }
    ```
    `make_pseudonyms` (default `false`) keeps the merged names as other names of
    the person and leaves every credit printed as it was. When false, a credit
    that only repeated a merged name shows the remaining person's name.

What the merge does:

- Credits, other names and linked external references move to the remaining
  person. Where both have the same role in an item, one credit remains.
- Draft and published tables of contents that name a merged person are
  rewritten in the same transaction. Only the person's number, the hashes and
  the revision change: the printed names, dates and the link to the file stay,
  a draft stays unpublished and a stale draft stays stale. Somebody who has
  the list open gets the usual revision conflict.
- The remaining record takes over the biography, photograph, dates and note it
  lacks, in the order of `merge_ids`, and their identifiers and former
  addresses. It adopts a linked account when it has none.

**Dry run.** With `dry_run: true` nothing is written and the answer is `200`:

- `state`: fingerprint of everything the answer was worked out from.
- `people`: the remaining person first, each with `certainty`, `aliases`,
  `identifiers`, `has_bio`, `has_photo` and the number of `works` and contents
  `entries`.
- `works` and `contents`: `total`, `hidden` and at most 50 `rows`. A work row
  has `item`, `role` and the printed name `before` and `after`; a contents row
  has `item`, `version_id`, `label`, `printed` and `draft`. `contents.lists`
  counts the lists. Items the caller may not edit, and other members' private
  items, are only counted in `hidden`.
- `together`: items where two of the credits become one.
- `taken` and `lost`: `what`, `from` (the person's number) and `value` (at most
  200 characters; empty for a photograph).
- `against`: any of `different_identifier`, `both_confirmed`, `different_kind`.
- `elsewhere`: what linked parts of the site report.
- `refused`: `null`, or the `code` and `message` the merge would be refused
  with now.

**Refusals.** `409 author_merge_changed` when `expected_state` no longer fits;
`409 author_merge_network_identity_conflict` for two different accounts;
`409 author_merge_toc_unreadable` when a contents list that names one of them
cannot be read (`data.version_id`, and `data.item` if the caller may see it);
`409 author_merge_toc_references` when a list still names a merged person that
the index does not know of; `409 author_merge_failed` when the records are no
longer all there; `503 author_merge_busy` when somebody else is changing the same
records, in which case try again.

`500 author_merge_completion_incomplete` confirms that the database merge
committed, while cache or later processing could not be confirmed. Its data
contains `authors_merged: true`, the integer `primary_author_id` and the complete
ordered integer `merged_author_ids`. Refresh the author list instead of repeating
the merge. An uncertain commit does not receive these confirmation fields.

### `DELETE /authors/{slug}`

Deletes an unreferenced author and its aliases. A confirmed deletion followed by
unavailable final processing returns `500 rest_author_delete_completion_incomplete`
with `author_deleted: true`, integer `author_id` and the original `author_slug`.
Review the refreshed state instead of repeating a confirmed deletion; a generic
failure alone does not establish whether a commit persisted.

### `POST /authors/{id}/lookup`

Ask Wikidata who this author may be, and Wikimedia Commons and Wikipedia for a photograph and the first paragraph (ADR-0228). `409 people_lookup_off` while the setting is off, as for all of these routes. An author whom only private works of other people name is `404 rest_author_not_found` here, and is not among the suggestions.

- **Response:** `{ name, has: { photo, bio, born, died, number }, candidates, seen }`. `has` is what the author has here. A candidate is `{ wikidata, label, description, born, died, occupations, picture, bio, ways }`, where `picture` is `null` or `{ thumb, by, licence, licence_url, page }`, `bio` is `null` or `{ text, page }`, and `ways` says how it was found: `name`, `isbn` or `number`. The Library keeps the answer for an hour, for this account and author.
- `DELETE` puts the suggestion for this author away and answers `{ "dismissed": true }`.

### `POST /authors/{id}/lookup/take`

Take over some of what was found: `{ "wikidata": "Q…", "take": ["photo", "bio", "dates", "number"], "seen": "…" }`. Values are never sent.

- **Response:** `{ taken, state, credits: { photo_credit, bio_credit } }`.
- **Errors:** `410 people_lookup_expired`, `409 people_changed` (the author was changed meanwhile, and nothing was saved), `400 people_invalid_choice`, `people_invalid_number`, `people_nothing_found` or `people_no_photo`, and `502 people_photo_failed` (nothing was saved).

### `GET /people-lookup`

How far the search for all authors is: `{ state, looked_at, taken, waiting, none, left, total, suggestions }`. `state` is `idle`, `running`, `paused`, `stopped`, `done` or `failed`. `suggestions` holds the first authors who wait for somebody to choose, each `{ id, name, slug, candidates }`. `POST` with `{ "action": "start" }` or `{ "action": "stop" }` answers the same.

### `GET /speech-models`

The language packs with which people can speak their notes: `{ packs: [ { id, bytes, languages, here } ] }`. `languages` are the codes of the languages in the pack, and `here` says whether people can use it.

### `POST /speech-models/{id}`

Fetches the next 8 MB of a pack from GitHub, and answers `{ id, complete, received_bytes, total_bytes }`. Ask again until `complete` is `true`; from then on people have the microphone in their notes. After a break it goes on where it was. `DELETE` removes a pack and answers `{ id, removed: true }`.

- **Errors:** `404 speech_model_unknown`, `409 speech_model_busy` (another one is being fetched), `507 speech_model_no_room`, `500 speech_model_no_folder`, `500 speech_model_not_saved`, `500 speech_model_files_left` (the pack is off, but its files are still in the upload folder), and `502 speech_model_not_reached` or `speech_model_wrong` (what came was not the pack, and was thrown away).

### `POST /speech`

Has the server that an administrator named write down a recording, and answers `{ text }`; the text is empty when nothing was understood. The body is the recording itself: WAV with one channel, 16,000 samples a second and 16 bits, two minutes at most, sent as `audio/wav`. `?service=` carries the `id` of the server that this person agreed to, as the page's settings name it. When the settings name another one by now, nothing is sent, and `409 speech_service_changed` tells the new one in `data.service`. The Library passes a recording on and keeps nothing. One at a time for each person, two for the whole library, and an hour a day for each person (filter `free_library_speech_minutes_a_day`).

- **Errors:** `403 speech_service_nobody`, `404 speech_service_off`, `409 speech_service_changed`, `400 speech_service_sound` (not such a recording, or too long), `429 speech_service_busy`, `429 speech_service_spent`, `503 speech_service_server_busy` or `speech_service_key_unreadable`, and `502 speech_service_unreachable`, `speech_service_silent`, `speech_service_refused`, `speech_service_failed` (an error of its own), `speech_service_key_refused`, `speech_service_not_found` or `speech_service_answer`.

### `GET /speech-service`

The server that writes down spoken notes: `{ service: { address, model, has_key, encrypted } }`, or `{ service: null }`. The key is never told.

- `PUT` with `{ address, model, key }` tries a server with a second of silence and keeps it when it answers with a text. `key` is `null` to keep the present one, which goes to the same server only, and empty for a server that wants none. `DELETE` forgets the server and its key. Both answer as `GET` does.
- **Errors:** those of `POST /speech`, and `400 speech_service_address`, `speech_service_plain` (without encryption, and not listed with its port), `speech_service_private`, `speech_service_model`, or `speech_service_key`, and `409 speech_service_no_secret_key` or `speech_service_being_set`.

### `GET /taxonomies/{taxonomy}/terms`

Fetch terms for `type`, `content_category`, or `collection_type`.

- **Note on Types:** If querying the `type` taxonomy, the response will decode the `type_config` JSON blob automatically, returning the frontend mapping configuration.

### Single-term taxonomy writes

`POST /taxonomies/{taxonomy}/terms` returns `201` and the native term ID;
`PUT /taxonomies/{taxonomy}/terms/{id}` returns `200` and the existing ID.
Both require native write acknowledgment and an exact readback of the submitted
fields. A zero-row update succeeds only when the intended fields already match.

`500 db_error` may follow a persisted write whose acknowledgment or readback
could not be proved. It supplies no committed-identity marker. Refresh the term
state before retrying; these endpoints provide no creation-idempotency or
whole-form transaction guarantee. Existing permissions, input aliases, slug
suffixes and type-configuration omission rules remain.

---

## 6.4 Searches & Digest

### `GET /searches/authors`, `/searches/users`, and `/searches/items`

Authenticated autocomplete endpoints returning lightweight `{ "id": 1, "label": "Jane Doe" }` objects. Author results are limited by the requester's item `view` policy. Member-facing user lookup searches public names only; editors and administrators retain login/email-assisted lookup. Item autocomplete is open to every logged-in member and returns only items the requester may discover.

Item lookup accepts `term` (a title substring, sanitized to 100 characters),
optional `archetype` (the exact logical archetype), and scalar or array `exclude`
IDs. It examines at most ten distinct published root candidates, then applies
the canonical item discovery policy, including current LMS authority. Denied or
unavailable candidates are omitted; this bounded window is not an exhaustive
search after policy filtering. Successful rows contain integer `id`, `label` and
the retained `value` title. A clean empty read returns `[]`; an unavailable or
malformed required read returns a generic 500 instead of partial or empty success.

### `GET /searches/books` and `/searches/articles`

Authenticated metadata searches against Google Books, Open Library, or OpenAlex. Query strings are bounded to 200 characters, provider page numbers to 1–1000, and JSON responses to 2 MiB with safe redirect validation.

Book searches accept `query`, `search_by` (`all`, `title`, `author`, `isbn`),
`api` (`auto`, `google`, `openlibrary`), `exact`, and `page`. The default `auto`
uses Google when configured and tries Open Library after a first-page failure
or empty result. Without a Google key it uses Open Library directly. Explicit
provider choices do not fall back. `all` detects formatted ISBNs automatically;
ISBN prefixes, spaces and hyphens are normalized.

Successful responses retain `books` and `pagination` and include `provider` at
the top level and on each book. Use the returned provider as `api` for subsequent
pages of the same search, and as `source` when importing the selected book.
Automatic fallback is confined to page one. Titles retain available subtitles.
Each book row includes `infoLink` when a checksum-valid ISBN is available. Google
Books rows use the Google Books ISBN URL (`books.google.com/books?vid=ISBN` followed by the ISBN),
preferring ISBN-13 and falling back to ISBN-10; Open Library rows use its ISBN
catalogue URL.

Google Books calls use a four-second timeout. Open Library allows eight seconds
for the first attempt and four for a retry. Both make at most one retry after a
transient network/server failure. Authentication/quota failures are not retried.
An unavailable provider returns `503 book_provider_unavailable` (or
`book_provider_unconfigured` for an explicitly selected unconfigured Google
source); malformed provider data returns `502 book_provider_invalid_response`.
When automatic search has no results and a configured provider failed, it
returns the failure, not an empty success. A valid completed search with no
matches returns `200` with an empty `books` array. Article lookup is unchanged.

### `POST /searches/books/import`

Fetch merged book metadata for a well-formed ISBN-10 or ISBN-13, using Google Books or Open Library as the preferred provider.

- **Payload:** `{ "isbn": "9780142437247", "source": "google" }` (or `openlibrary`).
- **Failures:** A genuine ISBN miss returns `404 not_found`. Provider failures remain `502`/`503` even when the other provider has no match. Failed optional enrichment preserves successful primary metadata.
- **`infoLink`:** The response includes a provider-derived catalogue/search link without an extra request. Google primary imports use the Google Books ISBN URL (`books.google.com/books?vid=ISBN` followed by the ISBN). Open Library imports use a strictly validated edition URL when one is returned, otherwise the Open Library ISBN catalogue URL. If Google metadata is enriched from a matched Open Library record, its Open Library `infoLink` is preferred while the primary provider and ISBN remain unchanged.
- **Cover behavior:** A requester with WordPress `upload_files` may sideload the bounded raster cover. Other authenticated users receive the remote preview URL without an attachment write.

### `GET /digest`

Return lightweight recently published items visible under the requester's current item `view` policy. Authentication is required, hidden candidate counts are not exposed, and malformed `after` values return `400`.

- **Params:** `after` (ISO 8601 date-time), `page`, and `per_page` (1–100).
- **Known pagination boundary:** Policy filtering currently occurs after each SQL candidate page; headers describe only the visible rows in that page. A policy-aware cursor/index design is tracked for Phase 1/5.

---

## 6.5 Comments & Reviews (`/comments`)

### `GET /comments?item_id={id}` and `POST /comments`

Read an item's discussion, or add to it. Reads require the normal item `view` policy; creation additionally requires authentication. A reply parent must be approved, belong to the same item, and resolve through a bounded, non-circular thread.

The `comments` setting (`open`, `approval` or `off`, read and written through `/settings`) governs writing. Under `approval`, what somebody who is not an editor or administrator writes is stored and answered with `status: "pending"`; its author, editors and administrators see it, and it does not exist for anybody else. Changing an approved comment makes it wait again, and while it has replies others see it in its place as a removed one. Under `off`, `POST` and `PUT` answer `403 comments_off`; reading and deletion stay.

### `GET /comments?status=pending&page={n}&per_page={n}`

For editors and administrators: what waits for approval on items they may read, oldest first.

```json
{
    "comments": [
        {
            "id": 11,
            "item_id": 41,
            "item_title": "Title",
            "item_slug": "title",
            "user_id": 7,
            "author_name": "Name",
            "content": "<p>Text</p>",
            "type": "comment",
            "rating": 0,
            "parent_id": 0,
            "date_created": "2026-01-05 12:00:00",
            "date_formatted": "5 January 2026",
            "changed": false,
            "version": "5f0c1d2e3a4b5c6d"
        }
    ],
    "total": 1,
    "page": 1,
    "per_page": 20
}
```

`changed` is true when the comment had been approved before. `version` names what it says now.

### `POST /comments/{id}/approve`

For editors and administrators. The body names the `version` that was read; when the comment says something else by now the answer is `409 comment_changed`. Answers `{"id":11,"status":"approved"}`, also when the comment was approved already. Notices go out on the first approval only. A removed or unknown comment answers 404. Refusing one is `DELETE /comments/{id}`.

### `PUT /comments/{id}` and `DELETE /comments/{id}`

Update or delete a comment. The requester must be the comment owner or an editor/administrator and must still pass the underlying item's current `view` policy. Missing and unauthorized comments/items return non-enumerable errors, and callbacks repeat authorization before mutation. A deleted comment that has replies stays in the thread as removed.

## 6.6 User Profile & Settings (`/users`)

### `GET /users/{id}/bookmarks`

Retrieve the normalized bookmark IDs visible to the current requester. Private profiles require the owner, an editor/administrator, or the profile sharing token. Missing or currently undiscoverable items are omitted through the normal item discovery policy; a profile token never becomes an item credential. Failed or malformed profile/bookmark metadata returns unavailable rather than a healthy public or empty profile.

### `PUT /users/me/bookmarks/{item_id}`

Set the current user's saved state with `{ "is_bookmarked": true | false }`.
The response is `{ "item_id": 42, "is_bookmarked": false }` for removal of item 42. The URL supplies identity; the boolean must be explicit. Addition requires the
existing item metadata-view policy. Removal remains possible after access is
revoked. Repeated desired state is safe and preserves other saved IDs. Storage or
completion failures return an error, including explicit uncertainty when completion
cannot be proved. The former toggle route is retired.

### `GET /users/me/ratings`

What the current user has rated for themselves, as stars by item ID: `{ "ratings": { "42": 4 } }`. Nobody else can ask for it, and it is no part of the public reviews. Where personal ratings are switched off the answer is `409 ratings_off`.

### `PUT /users/me/ratings/{item_id}`

Rate an item with `{ "stars": 1 }` to `5`, or take the rating away with `0`. A new rating requires that the user sees the item; taking one away stays possible afterwards. The response repeats `item_id` and `stars`. `GET /items?orderby=my_rating` sorts by these stars.

### `GET /users/me/settings`

Retrieve the current user's profile privacy settings.

- **Returns:** `{ "profile_visibility": "public" | "private", "profile_sharing_token": "" }`. The token is always empty: a bookmark list is lent with a [share link](#share-links).

### `POST /users/me/settings`

Update profile visibility.

- **Payload:** `{ "profile_visibility": "private" }`
- **Action:** `public` removes a sharing token from before share links. `private` makes none; one that exists goes on working with `GET /users/{id}/bookmarks` until it is ended.
- **Validation:** Only `public` and `private` are accepted.

## 6.7 Submission Moderation (`/moderation`)

### `POST /moderation/submissions/{id}/approve` and `/reject`

Atomically transition a pending standalone Library submission to `publish` or `trash`. These endpoints require an editor/administrator, repeat that permission check in the callback, reject LMS-managed projections, and return `409 moderation_transition_conflict` if another moderator wins the pending-state transition. Approval emits public BuddyPress activity only after the status transition succeeds; a failed activity write retains its pending marker.

## 6.8 Languages, Localizations & Media Variants

### `GET /languages`, `POST /languages`, and `PATCH /languages/{language}`

Read or administer the shared BCP 47 content-language registry after the controlled localization migration is ready. Public reads contain enabled languages only; administrators can read disabled entries. Writes require `manage_options`, repeat that check in the callback, and serialize default-language selection in an owned transaction. Disabling a language already in use requires `confirm_disable=true` and never deletes content. Cache or readback failure can follow a persisted save; reread the registry before retrying.

Use JSON booleans for `enabled` and `is_default`. Existing WordPress coercions for scalars and null remain accepted; null means false. Omitted flags preserve existing values or use the new-row defaults (`enabled=true`, `is_default=false`). Arrays and objects return `400 invalid_boolean_value` with the field name before the transaction starts. Selecting a default also enables that language.

### `GET|POST /items/{id}/localizations` and `GET|PATCH /items/{id}/localizations/{language}`

Read published localized snapshots through the parent item's `view` policy, or read/write working rows with `context=edit` and current item-edit authority. Writes require the current `source_hash` and `expected_revision`, always return authored work to `draft`, and reject LMS-owned, legacy-owned, or ambiguous projections. Save, transition and unpublish require an idle connection and an observed target/revision. A committed write answers success even when the public-cache completion step fails: the cache version is bumped and invalidation runs directly and again at shutdown, so it recovers out of band. An error after persistence (for example a failed readback) can leave the new row in place; reread its revision before retrying.

These rows localize the catalogue title and description; they do not represent
a new translated publication. A standalone translated book edition is created
as a separate item linked with `translation_of`/`translation_group_id`. Course
translation remains owned by the LMS workspace, and Library projections stay
read-only.

### `POST /items/{id}/localizations/{language}/transition` and `/unpublish`

Move a revision through `draft → in_review → approved → published`, using compare-and-swap revisions. Approval/publication requires a Library editor or the compatible course-manager authority; explicit unpublish uses the same manager boundary. The callbacks repeat current item, LMS-ownership, and manager authorization before mutation.

### `GET /items/{id}/media-variants` and `PATCH /items/{id}/media-variants/{version_id}`

Read ready media tracks through the parent item's `view` policy; edit context can include unready tracks for current item editors. Metadata patches require `expected_revision`, reject LMS-managed projections, canonicalize subtitle tracks when necessary, and update the item revision transactionally.

Use a JSON boolean for `is_primary`; existing scalar coercions remain accepted. Omitting it or passing null leaves primary selection unchanged. Arrays and objects return `400 invalid_boolean_value` before playback validation, subtitle conversion or transaction start.

## 6.9 Storage maintenance

The legacy browser/MCP storage inspector and batch OpenGraph workflows are retired.
Attachment conversion uses the operator CLI, `wp free-library migrate_storage`.
It inspects by default; explicit `--write` copies verified files and updates checked
references while retaining source attachments. It covers versions and any present
historical item-image or author-photo markers. Review its structured report before
further conversion; successful records may persist when later records fail.

The separate `wp free-library reconcile_media_storage` command performs bounded
visibility reconciliation for items and versions. Its scope does not include
every attachment-conversion family.

## 6.10 MCP endpoint hooks and filters

The MCP endpoint rejects browser requests whose `Origin` does not match the
WordPress site, limits request and response size, returns no-store headers and
keeps no MCP transport sessions. Tool calls are limited per actor to 120 calls
per minute by default, using a transient sliding window keyed by actor.

- Filter `free_library_mcp_max_request_bytes` (default `1048576`) bounds the raw
  POST body before parsing; raising it widens request memory and parsing
  exposure.
- Filter `free_library_mcp_max_response_bytes` (default `524288`) bounds the
  complete serialized tool result, including text and structured content;
  prefer `response.mode=compact` for large reads.
- Filter `free_library_mcp_allowed_origins` (default `[home_url(), site_url()]`)
  receives the allowed-origin array and the current request, extending the
  same-origin browser check. Add only trusted origins: MCP never relies on a
  browser cookie alone.
- Action `free_library_mcp_execution_exception` fires only on unexpected
  failures with the fixed-message `RuntimeException`, the tool name and a
  redacted summary (`tool`, `resource`/`action`, numeric `id`, `error_code`).
  Raw arguments are never passed unless the debug filter below enables them.
- Filter `free_library_mcp_execution_exception_debug_arguments` defaults to
  false; enabling it sends raw tool arguments to the diagnostics listener and
  must stay a trusted debug-only switch.
- Filter `free_library_mcp_rate_limit` receives the per-actor call limit
  (default `120`, `0` disables limiting) and the actor ID; a refused call
  returns HTTP 429 with `Retry-After` and JSON-RPC error `-32000`.

## 6.11 Catalogue export

An administrator can read the whole catalogue as a portable document. The
export is read-only: it writes no row, option, file or cache entry.

### `GET /catalogue/export` and `GET /catalogue/export/{section}`

Both routes require an authenticated administrator (`manage_options`); anyone
else receives 401 when signed out and 403 otherwise. The first returns the
manifest, the second one keyset page of one section.

Query parameters: `scope` (`all`, the default, or `public`), `per_page`
(1 to 500, default 100) and `cursor` (the opaque `next_cursor` of the previous
page). Sections are `languages`, `terms`, `authors`, `collections`,
`collection_items`, `items`, `item_versions`, `item_relations`, `tocs`,
`localizations` and `media`.

`scope=all` includes private, group and draft records with their access
fields. `scope=public` keeps only what an anonymous visitor may discover,
using the same policy predicates as the public catalogue; item-owned sections
follow their item.

Every page carries a per-section watermark, a count and a SHA-256 over its
record lines; the manifest gives the exact record count and watermark of each
section. A cursor from an older catalogue state is refused with
`catalogue_export_changed` (409), and a page over 4 MiB (or a record over
2 MiB) is refused with 413. Responses are private and non-cacheable. Requests
are limited per administrator to 120 per minute (filter
`free_library_catalogue_export_rate_limit`, `0` disables it); a refusal is 429
with `Retry-After`.

The same projection is streamed by `wp free-library catalogue-export` with
`--section`, `--scope` and `--output` (a new private file path; standard output
when omitted).

The document carries bibliographic records, their portable identifiers,
aggregate shared-access counts and catalogue presentation settings. It never
carries configuration secrets, sharing tokens, WordPress user ids, shared
access grants, comments, reading progress, annotations, bookmarks,
suggestions, share notifications, translation runs, caption, LMS or
source-boundary state, Google Drive ids, absolute or protected paths, the
installation context, the Library page id or attachments. Homepage highlight
selections are exported as item references; readers' own highlights are not.

The full field contract and JSON Schema are `docs/contracts/catalogue-export-v1.md`
and `docs/contracts/catalogue-export-v1.schema.json` in the source repository.

Error codes: `catalogue_export_unavailable`, `catalogue_export_query_failed`,
`catalogue_export_encoding_failed`, `catalogue_export_invalid_scope`,
`catalogue_export_invalid_section`, `catalogue_export_invalid_cursor`,
`catalogue_export_invalid_per_page`, `catalogue_export_changed`,
`catalogue_export_record_too_large`, `catalogue_export_page_too_large` and
`catalogue_export_rate_limited`.

## 6.12 Filters and constants

These settings are not in the REST surface. The MCP filters are in section 6.10,
and the catalogue export rate limit is in section 6.11.

### EPUB validation bounds

`Free_Library_EPUB_Validator::validate()` reads four filters before it admits an
uploaded EPUB. Each value is cast to an integer and clamped to the bounds below,
so a filter can lower a limit but never remove it. Validation needs the
`ZipArchive` extension; without it the upload reports
`epub_validation_unavailable` (503).

| Filter                                    | Default             | Minimum           | Maximum             |
| ----------------------------------------- | ------------------- | ----------------- | ------------------- |
| `free_library_epub_max_entries`           | 3000                | 100               | 5000                |
| `free_library_epub_max_expanded_bytes`    | 268435456 (256 MiB) | 16777216 (16 MiB) | 536870912 (512 MiB) |
| `free_library_epub_max_entry_bytes`       | 67108864 (64 MiB)   | 1048576 (1 MiB)   | 134217728 (128 MiB) |
| `free_library_epub_max_compression_ratio` | 200                 | 10                | 500                 |

The first bounds the number of archive entries, the second the total expanded
size, the third one entry, and the fourth the expansion ratio. An archive outside
a limit is refused before anything is extracted, with `epub_entry_limit`,
`epub_entry_size_limit`, `epub_expanded_size_limit` or
`epub_compression_ratio_limit`.

### Cover image conversion

`Free_Library_Cover_Derivatives` chooses its converter from two settings. Each is
read from a PHP constant of that name, otherwise from an environment variable of
the same name. The legacy `IARF_MEDIA_CONVERTER` and `IARF_MEDIA_CWEBP_BIN` names
are read only when the new value is empty. The filter
`free_library_media_config_value` receives the final value and can change it:

```php
add_filter(
    'free_library_media_config_value',
    function ( $value, $key, $legacy_key ) {
        return $value;
    },
    10,
    3
);
```

| Setting                        | Default | Values                                                                                                                                           |
| ------------------------------ | ------- | ------------------------------------------------------------------------------------------------------------------------------------------------ |
| `FREE_LIBRARY_MEDIA_CONVERTER` | `auto`  | `auto`, `wp`, `cwebp`, `cwebp-only`. `wordpress`, `wp_editor` and `wp-image-editor` are aliases for `wp`. An unknown value falls back to `auto`. |
| `FREE_LIBRARY_MEDIA_CWEBP_BIN` | empty   | Path to the `cwebp` executable. When empty or unusable, `/usr/bin/cwebp`, `/usr/local/bin/cwebp` and `cwebp` on `PATH` are tried in that order.  |

In `wp`, only the WordPress image editor is used. In `auto` and `cwebp`, cwebp is
tried for WebP output and the WordPress editor is the fallback. In `cwebp-only`,
a cwebp failure is returned instead of falling back, and a missing cwebp refuses
WebP generation. A candidate binary is used only after `cwebp -version`
succeeds.

### Creator profile field visibility

When a creator's biography comes from their BuddyPress profile, the Library
shows it only to readers who may see that profile field. The public sees it when
its visibility is "Everyone"; a signed-in reader sees it when BuddyPress would
show it to them. If BuddyPress cannot answer, the field stays hidden. A hidden
biography is left out entirely, without falling back to the WordPress user
description.

A visible field that is empty, or a configured field that the profile does not
have, falls back to the WordPress description. BuddyPress's own "Biography" field
edits that same text, so on a site that has one its visibility decides who sees
the description.

Filter `free_library_creator_profile_field_visible` receives the default
decision, the owner's user ID, the field name and the reader's user ID (`0` for
the public), and returns whether the field may be shown. For the WordPress
description it receives the number of BuddyPress's "Biography" field, as text
(`'13'`, say). It is not asked about that description when BuddyPress has no
such field or no profiles, or cannot list its fields.

```php
add_filter(
    'free_library_creator_profile_field_visible',
    function ( $visible, $owner_id, $field_name, $viewer_id ) {
        return $visible;
    },
    10,
    4
);
```

## 6.13 Reading apps (`/reading-apps`)

A password for each reading app a member connects. It opens the catalogue feed
and the reading position, and no other route of the site recognises it. An
administrator turns the feature on with `reading_apps_enabled` in `/settings`
(off by default); while it is off every route here answers 404
`reading_apps_off`. All require a signed-in approved member, and each person
sees only their own apps. Times are ISO 8601 in UTC.

- `GET /reading-apps` answers `{ apps, user_name, limit, addresses, encrypted,
available }`. An app is `{ id, name, created_at, last_used_at, last_used_for }`;
  the last two are `null` until it is used, and `last_used_for` is `catalogue` or
  `position`. `addresses` is `{ catalogue, public, position }`: `catalogue` asks
  for the password, `public` never does and is `null` unless the catalogue is
  public, `position` is the sync address (6.14). `available` is `false`, and all
  addresses `null`, with plain permalinks or without a catalogue page. `encrypted` says whether the site uses HTTPS.
- `POST /reading-apps` with `name` (1 to 80 characters) answers 201
  `{ app, password }`. The password is shown in this answer only. 409 once the
  person has 20 apps.
- `DELETE /reading-apps/{id}` answers 200 `{ deleted: true }`, or 404 for an app
  that is not the caller's. The password stops working at once.

## 6.14 Reading position (`<catalogue>/sync/`)

KOReader's sync protocol, outside the REST API, below the catalogue page. JSON,
always `private, no-store`, and 404 while reading apps are off. The headers
`x-auth-user` and `x-auth-key` (the MD5 of an app password, in hex) sign in.
Wrong passwords are limited as for the feed (429 with `Retry-After`).

| Call                            | Answer                                                                        |
| ------------------------------- | ----------------------------------------------------------------------------- |
| `GET healthcheck`               | 200 `{"state":"OK"}`, no password                                             |
| `POST users/create`             | 402 `{"code":2005,"message"}`: accounts are not made here                     |
| `GET users/auth`                | 200 `{"authorized":"OK"}`, or 401 `{"code":2001,"message":"Unauthorized"}`    |
| `PUT syncs/progress`            | 200 `{document, timestamp}`                                                   |
| `GET syncs/progress/{document}` | 200 `{document, percentage, progress, device, device_id, timestamp}`, or `{}` |

`document` is 32 hexadecimal characters. `progress` is a string of up to 1,000
characters (a PDF page may be sent as a number), `percentage` 0 to 1, `device`
is required and `device_id` optional. A bad field answers 403 with code 2004
(document) or 2003 (the rest), a failed save 502.

When the Library's own reading progress in that file is later than the app's last
word, `GET` answers with it instead: a PDF's page, or for an EPUB the beginning
of its chapter (`/body/DocFragment[N]/body`), only when that chapter lies after
the app's. `device_id` is then `library` and `device` the site's name. The
person's right to read the work is checked first.

## 6.15 The app's place in the reader (`GET /reader/progress`)

The answer for one work or version also carries `app_position`: `null`, or
`{ kind: 'page'|'chapter', page | chapter, percentage, device, at }` when the
place a reading app has sent is later than the saved one and differs from it.
`chapter` counts the EPUB's spine from 1, `percentage` is 0 to 1 and `at` is ISO
8601 in UTC. Without a saved place the answer stays 204, unless the request has
`with_app_position=1` and there is an app's place: then 200
`{ app_position }`.

## 6.16 Listening (`GET /reader/versions/{id}`)

A recording is opened by the reader's two routes and under the reader's rules
(ADR-0210): an MP3, M4A, M4B, Ogg, Opus, WAV or FLAC file that is stored by the
Library, on Drive or in a linked source, and is not encrypted.

- `GET /reader/versions/{id}` answers `format: "audio"` and, beside the keys of a
  text file, `audio: { duration, chapters, cover }`. `duration` is in seconds, or
  `null` when unknown. `chapters` is `[{ start, title }]` in order, `start` in
  seconds and `title` a plain string that may be empty; `[]` when the file has
  none or cannot be read. Chapters are read from the file (MP4 `chpl` or chapter
  track, ID3 `CHAP`). `cover` is `{ url, srcset }` or `null`. `toc` is `null`.
- `available_versions` lists text files only. Their `format` is `pdf` or `epub`: how
  the reader shows them. For a Kindle or DjVu file `stored_format` (`mobi`, `azw3`,
  `djvu`) says beside it what the file is (ADR-0231), and `GET /reader/assets/{id}`
  sends that file with its own media type. `recordings`, in the
  answer for a text file too, lists the item's recordings that the person may
  open, in every language, with the same fields and `format: "audio"`.
- `GET /reader/assets/{id}` streams it. A range without an end (`bytes=N-`) gets
  at most 1 MiB, with its `Content-Range`; a player asks again from there. Other
  ranges and requests without one are answered in full. For somebody signed in
  `asset_url` also carries `_wpnonce`, so that it goes on with their session after
  `media_cap` has run out; a visitor's holds for 15 minutes.
- `POST /reader/progress` takes `format: "audio"` for a recording, with
  `locator_json` `{ "format": "audio", "seconds": 123.4, "duration": 3600 }`
  (`duration` may be `null`) and `progress_percent` by time. Notes are refused.
- `GET /reader/progress` without a `version_id`, for one work or as a list, leaves
  out places in recordings unless the request has `with_recordings=1`: clients that
  know only text files refuse the format. Asked for by its version, a place in a
  recording is always answered.
- The page of a recording is `<catalogue>/listen/{version_id}`.

---

# 7. Configuration & Extending Types (Dynamic Schema)

The Carlina Library system is polymorphic. The API dynamically maps the database's Generic Columns to human-readable UI labels based on a JSON configuration object stored in the `type` taxonomy.

You can create entirely new resource types (e.g., "Thesis", "Map", "Data Set") via the API without altering PHP code.

## 6.17 Setup in one go (`/setup/run`)

Administrators only. It does the whole guided setup from one set of answers, through the same stages and services as the `/setup/adoption` routes. `wp free-library setup` and the MCP tool `library_setup` use the same routine.

`GET` answers `status` (`open`, `begun`, `finished`, `unavailable`, `stuck`), `type`, `name`, `audience` and `page` (`id`, `title`, `url`), each null while not set. While the setup is `open` or `begun` it adds `choices`: `types` (`type`, `audience_fixed`, `audience`), `page` (the one that is taken without an answer, or null for a new one), `pages` (`id`, `title`) and `roles` per type (`assignment`, `suggested`, `roles` with `slug` and `name`).

`POST` takes these fields and no others, and answers like `GET`:

- `type`: `personal_vault`, `private_circle`, `family_library`, `personal_publisher` or `organization_library`.
- `name`: required.
- `summary`: optional for `personal_vault`, `private_circle` and `family_library`, required for the others.
- `audience`: `everyone`, `readers_sign_in` or `members`; required where the type leaves it open.
- `page`: `"new"` or the number of a published page with the catalogue shortcode. Without it: the present catalogue page, else the first such page, else a new one.
- `roles`: assignment to role; without it the suggested ones.

Every answer is checked before the first write. A run that broke off goes on where it stopped when it is asked for again with the same `type`; what was applied cannot be changed by it.

| Code                                | Status | When                                                           |
| ----------------------------------- | ------ | -------------------------------------------------------------- |
| `free_library_setup_finished`       | 409    | The library has been set up.                                   |
| `free_library_setup_unavailable`    | 409    | This installation has no guided setup.                         |
| `free_library_setup_stuck`          | 409    | The unfinished setup has to be settled on the advanced screen. |
| `free_library_setup_invalid_answer` | 400    | An answer is missing or cannot be used; `data.field` names it. |
| `free_library_setup_busy`           | 409    | Another run is under way.                                      |
| `rest_not_logged_in`                | 401    | Nobody is signed in.                                           |
| `rest_forbidden`                    | 403    | The account does not manage the site.                          |

The command and the MCP tool refuse such an account with `free_library_setup_forbidden`. A stage can also fail with the code of the service behind it, such as `free_library_setup_adoption_*`.

## 7.1 The `type_config` Object

When creating or updating a Term in the `type` taxonomy, you can pass a `type_config` JSON blob.

**Endpoint:** `POST /taxonomies/type/terms`

```json
{
    "term_name": "Thesis",
    "media_type": "document",
    "logical_archetype": "singular",
    "allowed_formats": "pdf,docx",
    "type_config": {
        "capabilities": ["openalex_import"],
        "marc_leader": "t",
        "fields": {
            "identifier_2": { "label": "DOI", "type": "text", "marc": "024$a" },
            "publisher": { "label": "University", "type": "text", "marc": "264$b" },
            "date_display": { "label": "Defense Date", "type": "date" },
            "extent": { "label": "Pages", "type": "number", "marc": "300$a" }
        },
        "custom_fields": [
            {
                "key": "degree_level",
                "label": "Degree Level (e.g. PhD)",
                "type": "text"
            }
        ]
    }
}
```

### Key Configuration Directives:

- **`logical_archetype`**: Determines validation behavior (`singular`, `container`, `unit`, `auxiliary`).
- **`fields`**: Maps standard generic columns (`publisher`, `identifier_1`, `extent`, `part_detail_1`) to UI labels. If a column is missing from this array, the frontend will not display an input for it.
- **`custom_fields`**: Defines additional fields that do not fit into the generic columns. These are saved automatically into the item's `extra_data` JSON column.
- **Display settings**: `is_public` controls the single-item metadata grid. `show_in_parent` independently controls list/accordion placement. Authorization and server response projections govern which data is delivered.
- **Hierarchical Settings**:
    - `child_label`: What to call children in the UI (e.g., "Session").
    - `display_style`: `accordion` (curriculum), `grid` (archive cards), or `parts` (book parts). A singular Book may opt into `parts` without LMS behavior; parts always use ascending `menu_order`.
    - `allowed_child_types`: configured child type slugs; the book-parts editor selects one subsidiary unit type and manages its records separately.
    - `supports_sub_units`: container configuration for a 3rd level of depth (Course -> Session -> Sub-session).

---

# 8. Appendix

## 8.1 Standard Error Codes

The API utilizes standard HTTP status codes (200, 201, 400, 403, 404, 500). The JSON response body will always contain a `code` string, which is highly reliable for programmatic error handling.

| Error Code                    | HTTP | Description                                                                                                                      |
| :---------------------------- | :--- | :------------------------------------------------------------------------------------------------------------------------------- |
| `rest_forbidden`              | 403  | User does not have permission (e.g., trying to write without Editor caps).                                                       |
| `rest_item_not_found`         | 404  | The requested Item ID or Slug does not exist in the database.                                                                    |
| `rest_title_required`         | 400  | The payload is missing the required `title` field.                                                                               |
| `rest_parent_required`        | 400  | Attempted to create a `unit` archetype without providing a `parent_id`.                                                          |
| `rest_invalid_structure_type` | 400  | Attempted to nest a Container inside another Container, or placed a non-Unit in the `structure` array.                           |
| `gdrive_error`                | 500  | The Google Drive API is not authorized, or the refresh token expired.                                                            |
| `gdrive_upload_incomplete`    | 409  | The upload was completed before its bytes arrived in Google Drive. Send them, then complete it again.                            |
| `gdrive_upload_failed`        | 500  | File transfer to Google Drive failed mid-stream or hit a quota limit.                                                            |
| `db_error`                    | 500  | Critical database insertion/update failure (often due to foreign key constraints).                                               |
| `imagick_missing`             | 500  | Attempted to generate a PDF preview cover, but neither the PHP Imagick extension nor a usable Poppler installation is available. |

## Recommendation provenance

Item create/update requests accept `recommendation_kind: "community" | "editorial"`, optional `recommendation_provider_name` (190 characters), `recommendation_provider_url` (2048 characters, absolute HTTP/HTTPS without credentials), and `recommendation_editorial_note` (2000 characters). These are independent of the resource type and collection IDs. Editorial status requires recommendation mode, enabled editorial authoring for new selections, and curation permission. Use the current item revision for guarded updates. Raw provenance-envelope writes are rejected.

Recommendation responses add `recommendation_kind` and a safe `recommendation` presentation object. Editorial responses suppress the personal recommender box data, retaining true creator credits and normal content access. Non-recommendation response shapes remain unchanged. The authoring setting does not change published visibility or downgrade existing selections. Default public labels are neutral and translated.

Authenticated members may associate a new recommendation with one or more existing BuddyPress group collections by sending the canonical `collections: [id]` field with `is_recommendation: true`. Every selected collection must be a group collection and the submitting WordPress user must belong to each group; invalid, non-group, non-member, or mixed selections return `403`. A group recommendation is stored as published, private, and unlisted, without activity publication or a sharing token. Recommendations without collections retain the pending/public moderation contract. On updates, an existing group recommendation remains bound to its stored group collections when `collections` is omitted or empty.

Member edits preserve the recommendation library scope selected at creation; an existing public recommendation cannot acquire group collections through the member submission route.

## Document bibliography and resource choices

### `GET|PATCH /items/{id}/bibliography`

GET returns `item_id`, `expected_revision`, actual `language_codes`, directed
`relations`, public `provenance`, `rights` and the discovery-only
`translation_group_id`.
Private source metadata and unviewable source-file references are withheld.
Both methods accept `context` (`view` by default, or `edit`). On GET, `edit`
requires bibliography write authority and keeps relations to unpublished
sources even when the caller cannot edit them; `view` also keeps those the
caller may edit. Read with `context=edit` before
replacing a relations section: a set built from a `view` read can omit
relations the PATCH then removes.
PATCH requires a native positive integer `expected_revision` and current own-item
editing authority. Omitted sections remain unchanged; supplied sections replace
their own content. Existing ordinary `reference` edges are not overwritten.
A source need only be metadata-readable; it is not modified. Schema-pending
writes fail rather than discard relation metadata.

A relation contains `relation_type` (`translation_of`, `edition_of`, `revision_of`,
`excerpt_of`, `adaptation_of`), `source_item_id` (0 for external/unknown source),
optional `source_version_id`, `source_citation`, `source_scope` (`full`, `partial`,
`unknown`), `scope_note`, and `toc_citation`. An external/unknown source requires
a citation. A source-version pin must belong to its identified item.

Provenance contains `prepared_by`, `supplied_by`, `review_scope`, and
`authorisation: {basis, issuer, evidence}`. These are public descriptive fields,
not contributor identities or confidential notes. Translator credits use the
existing canonical author/contributor relation APIs. Multiple independent
translations into one language are separate ordinary items.

`rights` states why the item may be offered, or is null:
`{basis, from, date, note, recorded}`. `basis` is `public_domain`, `own` or
`permission`. `from` names who gave permission (300 characters); it is required
for `permission` and must otherwise be empty. `date` is free text (50) and
`note` 500. A supplied object replaces the statement as a whole, and an empty
`basis` with no other text takes it back. The server writes `recorded`
(`at` in UTC, `by`, `through`: `person` or `agent`), shows it only with
`context=edit`, and refuses it from a client. An invalid statement answers 400
`bibliography_rights_invalid`. While the item offers an edition made by machine,
taking the statement back answers 409 `bibliography_rights_needed`. Saving the
item form keeps the statement and ignores any `rights` in `extra_data`, which
reads never include there. Every full item read carries `rights` without
`recorded` (the edit read with it), as do the document resource and the
catalogue export (`recorded` in the full scope only, without `by`).

The older complete item form also accepts `translation_of`. Its required source
read, owned discovery-group update and directed-edge persistence run as one finite
transaction or caller-owned savepoint. Locking reads use current state even when
the caller already established a database snapshot. Source metadata must still be readable at
that boundary; source edit rights are not required and the source is never changed.
When the source has no discovery group, an existing owned group is retained;
otherwise a new owned group is minted once. Repeating the same source preserves
the group and reuses its directed edge, without removing other existing edges.
Omitted or zero `translation_of` does not unlink existing relations. Use the
bibliography command for deliberate replacement of a relation section.

A required read/write/readback failure returns an error and retains this family's
prior group/edges. Earlier full-form metadata or media effects can remain, and
failed rollback itself is reported rather than described as successful retention.
The finite helper does not bump the item revision independently; it runs within
the full form's existing revision behavior. This is separate from the bibliography
PATCH command's mandatory positive `expected_revision`.

### Complete-form media persistence

A supplied positive media-version ID must exist; clean absence returns
`media_version_not_found` (404). Required database read, write or persisted-state
failure returns `media_version_save_failed` (500), or the retained
`media_reference_save_failed` for a linked reference. Existing claim, private
storage, trash and pending-deletion refusals keep their established errors.
The save requires exact persisted fields, including an unchanged update's
readback. Foreign attachments preserve the canonical source's ownership.
A ready canonical subtitle save also requires retirement of other ready versions
for its exact item/language/timeline.

Earlier complete-form metadata or media rows can remain after an error. Public
catalogue caches are invalidated for a failed media stage; reload and inspect the
item before retrying. This does not make the full form atomic or change provider
folder placement, byte conversion or file-command behavior.
The unused internal `save_subtitles()` wrapper is retired; current attachment and
subtitle operations retain their existing APIs and policy.

### Complete-form YouTube compatibility projection

Primary writes omit `youtube_id`. Ordinary saves later select the current ready
YouTube main/dub version, ordered by primary status then ID, and require the exact
persisted item-field readback. Clean canonical absence projects NULL; failed or
malformed reads return `media_compatibility_save_failed` (500) without clearing
the field. An unchanged zero update is valid only with matching readback.
The internal cover-only path skips this projection stage.

Ordinary root/child saves reject either alias before item creation or metadata,
media, cache and activity writes. Explicit null remains an active retired input;
use canonical version selection and explicit deletion IDs. No omitted or empty
alias infers media detachment. The separate retained flat media compatibility
branch and provider upload APIs keep their own contracts.

Nondeferred media deletion refuses active or unknown caller transactions with
`library_media_delete_transaction_failed` (500) before starting owned work.
Explicit deferred staging retains caller ownership. These guarantees do not make
the full form atomic or complete all provider cleanup. YouTube video objects are
retained, but existing managed caption-track cleanup can still run. The stored compatibility field remains for current projection and audit consumers;
ordinary input aliases are retired. Installation conversion and remaining consumer
retirement are separate gates.

### `GET /items/{id}/document-resource`

The read-only descriptor accepts optional `version_ids[]` and `context=view|edit`.
Version discovery exposes only accessible ready main document files; explicit
pins must be valid exact integer versions of that item and never fall back to
latest. The optional actor is the current policy principal, not an impersonation
mechanism. Metadata and content access are checked separately.

The response includes `item_id`, bibliographic `title`, `language_codes`,
`edition_label`, `contributors`, `provenance`, `rights`, `permalink`, `metadata_only`,
`versions` and non-recursive metadata-permitted `related_items`. Each version
has `id`, `language_codes`, `file_type`, `label`, and permitted `reader_url`,
`download_url` or `external_url`. Reader links target the actual reader UI, not
the JSON reader endpoint. Signed actions are request-local, never storage data.
Catalogue-only and external editions are valid without a hosted download.

Failed required item, contributor or related-edition queries return a generic
`document_resource_unavailable` (500), rather than incomplete contributor or
related-item lists. Clean absence and policy-denied related records remain valid
omissions. The internal public/linkable projections omit related summaries and
skip their queries; failure to read consumed contributors retains their existing
unavailable response (503).

The optional LMS consumes this descriptor through
`Free_Library_Document_Resource_Service::describe()` / `describe_many()` while
owning placement approval, exact pins and language preference. New translations
use ordinary item creation (`translation_of` retains a directed source edge) and
ordinary file controls, not a new binary-generation endpoint.

MCP resources are `library_get: bibliography|document_resource` and
`library_update: bibliography`. Capabilities advertise bibliographic management
and document selection, while `derived_document_operations` remains false.

### Explicit YouTube reconciliation

`localization-migration preflight/verify` remains available, but global
`apply` is retired for installations at Free Library 1.7.0 or later: the CLI
refuses it with 'Historical localization/media apply is retired for Free Library
1.7.0 or later' before any reconciliation runs. Use `youtube-conversion-plan`
and `youtube-conversion apply|restore` (below) for remaining work.

The retained pre-1.7.0 apply path keeps schema and other-family normalization.
Its YouTube census uses checked numeric results, binary opaque identity and
canonical eligibility/projection proof; incomplete schema cannot prove
conversion readiness. Global apply no longer inserts YouTube attachments or
writes item projections. Shared version normalization can still update language,
hash or playback fields, so selected planning follows normalization.

Verify blocks on unresolved identity, conflict, projection drift or incomplete
audit and proves readiness options by exact persisted readback. Earlier option
writes can persist if a later promotion fails. Optional `--check-drive` can refresh
credentials and is not an operational read-only probe.

`wp --user=<administrator> free-library youtube-conversion apply|restore
--manifest=<private-path> --manifest-sha256=<file-SHA256> --yes` delegates to the
reviewed selected family. It requires exact private held bytes and current per-item
authority; LMS-owned ordinary edits remain refused. Catalogue changes and insert-once
private receipts share one owned transaction. Retry proves current postimage and
immutable receipts; the inverse advances revisions and removes only its exact,
unchanged, reference-free created attachment. A later reconversion requires a
fresh reviewed manifest. Fixed cache completion occurs after core cleanup; nonzero
exit can mean committed follow-up work, unknown completion or unreported output,
so do not assume rollback. No provider object is changed by this command.

Normalize, plan and review, explicitly apply, then clean verify. Registration,
packaged standalone proof and installed owner-specific readiness are separate;
a live cutover retains its backup, drift and authorization requirements.

### Selected read-only YouTube conversion planning

`wp free-library youtube-conversion-plan --user=<administrator> --item-ids=<IDs>
--manifest=<absolute-private-path>` accepts 1–25 unique canonical positive item
IDs and no positional arguments. The manifest parent must already exist with
owner-only permissions outside WordPress, the plugin and uploads roots. Existing
files and symlink/noncanonical paths are refused; successful artifacts have mode
0600 and verified contents. These POSIX privacy checks are required for this CLI
operation, not a new operating-system support promise.

The builder checks explicit administrator and current item edit authority, bounds
snapshots to 100 versions and 1 MiB of version text per item, and rereads selected
facts before returning. Owned or ambiguous LMS projections remain denied. Ready
records contain exact opaque IDs, revision/projection preimages and HMAC proofs;
review, missing and denied records contain no preimage or proposal. Missing
existing authentication signing material refuses the operation without creating
secrets. Raw metadata, titles, provider locators and signing material are omitted.

A backfill requires fewer than 100 existing versions and enough remaining text
budget for the exact legacy source-value bytes, so its resulting state stays
within the same proof limits. Insufficient capacity returns review reason
`conversion_version_limit` or `conversion_text_limit` with no actionable preimage
or proposal. Retain and projection-only plans may still use all 100 existing
versions and the full existing text budget.

Success stdout is a JSON summary containing only `schema_version`,
`manifest_sha256`, `selected_count` and `state_counts`. No manifest or local path
is printed. Planning performs no catalogue/option writes, transaction, DDL or
provider I/O; the requested private artifact is its only persistent effect.
The repeated reads detect observed drift but do not freeze later writers.
Selected apply/inverse use the separately registered reviewed command; installed
conversion and remaining compatibility consumer retirement remain operational work. The old global `verify` promotes readiness
options and must not be used as read-only verification for this manifest.
